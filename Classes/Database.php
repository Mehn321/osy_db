<?php

/**
 * Database Class
 * 
 * Handles all database connections and queries
 * Uses MySQLi for secure database operations
 */

class Database
{
    private ?mysqli $conn = null;
    private string $host;
    private string $user;
    private string $pass;
    private string $dbname;
    private int $port;
    private string $charset;
    private ?string $socket;
    private ?string $sslMode;
    private ?string $sslCa;
    private ?string $sslCert;
    private ?string $sslKey;
    private ?bool $sslVerifyServerCert;
    private bool $performanceDiagnosticsEnabled = false;
    private float $connectionTimeMs = 0.0;
    private float $queryTimeMs = 0.0;
    private int $queryCount = 0;
    private bool $inTransaction = false;

    public function __construct($host = null, $user = null, $pass = null, $dbname = null, $port = null, $charset = 'utf8mb4', $socket = null, $sslMode = null, $sslCa = null, $sslCert = null, $sslKey = null, $sslVerifyServerCert = null)
    {
        $this->host = $host ?? DB_HOST;
        $this->user = $user ?? DB_USER;
        $this->pass = $pass ?? DB_PASS;
        $this->dbname = $dbname ?? DB_NAME;
        $this->port = $port ?? DB_PORT;
        $this->charset = $charset;
        $this->socket = $socket ?? DB_SOCKET;
        $this->sslMode = $sslMode ?? DB_SSL_MODE;
        $this->sslCa = $sslCa ?? DB_SSL_CA;
        $this->sslCert = $sslCert ?? DB_SSL_CERT;
        $this->sslKey = $sslKey ?? DB_SSL_KEY;
        $this->sslVerifyServerCert = $sslVerifyServerCert ?? DB_SSL_VERIFY_SERVER_CERT;
        $this->performanceDiagnosticsEnabled = filter_var(
            getenv('PERF_DIAGNOSTICS') ?: 'false',
            FILTER_VALIDATE_BOOLEAN
        );
        $this->connect();
    }

    /**
     * Connect to the database
     */
    private function connect()
    {
        $connectStartedAt = $this->performanceDiagnosticsEnabled ? microtime(true) : null;
        $mysqli = mysqli_init();

        if (!$mysqli) {
            throw new Exception('Failed to initialize MySQLi.');
        }

        $attempts = [];
        $useSsl = !empty($this->sslMode) && $this->sslMode !== 'disable';
        $sslError = null;

        if ($useSsl) {
            $caPath = $this->sslCa;
            if ($caPath && !preg_match('#^(/|[a-zA-Z]:)#', $caPath)) {
                $caPath = dirname(__DIR__) . '/' . $caPath;
            }
            if ($caPath && !file_exists($caPath)) {
                $caPath = null;
            }
            $mysqli->ssl_set($this->sslKey ?: null, $this->sslCert ?: null, $caPath ?: null, null, null);

            if ($this->sslVerifyServerCert === false && defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                $mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            }
        }

        $candidateHosts = [];
        $candidateHosts[] = $this->host;
        if ($this->host === 'db' || $this->host === '127.0.0.1' || $this->host === 'localhost') {
            $candidateHosts[] = '127.0.0.1';
            $candidateHosts[] = 'localhost';
            $candidateHosts[] = 'db';
        }

        $candidatePorts = [];
        $candidatePorts[] = $this->port;
        if ($this->port === 3306 || $this->port === 3307) {
            $candidatePorts[] = 3306;
            $candidatePorts[] = 3307;
        }

        foreach (array_unique($candidateHosts) as $host) {
            foreach (array_unique($candidatePorts) as $port) {
                $attempts[] = ['host' => $host, 'port' => $port, 'ssl' => $useSsl, 'flags' => $useSsl ? MYSQLI_CLIENT_SSL : 0];
                if ($useSsl) {
                    $attempts[] = ['host' => $host, 'port' => $port, 'ssl' => false, 'flags' => 0];
                }
            }
        }

        $lastError = null;
        foreach ($attempts as $attempt) {
            $connected = false;
            try {
                $flags = $attempt['flags'];
                $connectHost = (defined('DB_PERSISTENT') && DB_PERSISTENT) ? ('p:' . $attempt['host']) : $attempt['host'];
                $connected = $this->socket !== ''
                    ? $mysqli->real_connect($connectHost, $this->user, $this->pass, $this->dbname, $attempt['port'], $this->socket, $flags)
                    : $mysqli->real_connect($connectHost, $this->user, $this->pass, $this->dbname, $attempt['port'], null, $flags);

                if ($connected) {
                    $this->host = $attempt['host'];
                    $this->port = $attempt['port'];
                    $this->conn = $mysqli;
                    break;
                }
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }

            if (!$connected) {
                $lastError = $lastError ?: ($mysqli->connect_error ?: $mysqli->error ?: 'Unknown connection error');
                $sslError = $lastError;
                $mysqli = mysqli_init();
                if ($attempt['ssl']) {
                    $mysqli->ssl_set($this->sslKey ?: null, $this->sslCert ?: null, null, null, null);
                }
            }
        }

        if (!isset($this->conn)) {
            $sslSummary = $useSsl ? 'enabled' : 'disabled';
            $detail = $lastError ?: 'No connection error returned';
            if ($useSsl && stripos($detail, 'ssl') !== false) {
                $detail = 'SSL/TLS negotiation failed. ' . $detail;
            }
            throw new Exception(
                "Connection failed to MySQL host '{$this->host}' on port {$this->port} for database '{$this->dbname}'. " .
                    "SSL mode: {$sslSummary}. Last error: " . $detail
            );
        }

        if (!$this->conn->set_charset($this->charset)) {
            throw new Exception("Error loading character set: " . $this->conn->error);
        }

        // Ensure recycled persistent connections never inherit an uncommitted transaction.
        if (defined('DB_PERSISTENT') && DB_PERSISTENT) {
            try {
                @$this->conn->rollback();
                @$this->conn->autocommit(true);
            } catch (Throwable $e) {
                // Ignore cleanup errors on fresh connections
            }
        }

        if ($connectStartedAt !== null) {
            $this->connectionTimeMs = round((microtime(true) - $connectStartedAt) * 1000, 2);
        }
    }

    /**
     * Disable primary key requirement for DDL/migration sessions (e.g. Aiven MySQL).
     */
    public function disablePrimaryKeyRequirement(): void
    {
        if (!$this->conn) {
            return;
        }
        try {
            @$this->conn->query("SET SESSION sql_require_primary_key = OFF");
        } catch (Throwable $e) {
            // Silently ignore if not supported on this MySQL engine
        }
    }

    /**
     * Get database connection
     */
    public function getConnection()
    {
        return $this->conn;
    }

    public function getPerformanceMetrics(): array
    {
        return [
            'connection_ms' => $this->connectionTimeMs,
            'query_ms' => $this->queryTimeMs,
            'query_count' => $this->queryCount,
        ];
    }

    /**
     * Execute a prepared statement
     */
    public function executeQuery(string $query, array $params = [], string $types = ''): mysqli_stmt
    {
        $queryStartedAt = $this->performanceDiagnosticsEnabled ? microtime(true) : null;
        try {
            $stmt = $this->conn->prepare($query);

            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->conn->error);
            }

            if (!empty($params)) {
                if (empty($types)) {
                    $types = '';
                    foreach ($params as $param) {
                        if (is_int($param)) {
                            $types .= 'i';
                        } elseif (is_float($param) || is_double($param)) {
                            $types .= 'd';
                        } else {
                            $types .= 's';
                        }
                    }
                }
                $bindParams = [$types];
                foreach ($params as &$param) {
                    $bindParams[] = &$param;
                }
                call_user_func_array([$stmt, 'bind_param'], $bindParams);
            }

            if ($stmt->execute()) {
                return $stmt;
            } else {
                throw new Exception("Execute failed: " . $stmt->error);
            }
        } catch (Exception $e) {
            throw new Exception("Query Error: " . $e->getMessage());
        } finally {
            if ($queryStartedAt !== null) {
                $this->queryCount++;
                $this->queryTimeMs += round((microtime(true) - $queryStartedAt) * 1000, 2);
            }
        }
    }

    /**
     * Fetch all results
     */
    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $stmt = $this->executeQuery($query, $params, $types);
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Fetch single row
     */
    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $stmt = $this->executeQuery($query, $params, $types);
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    /**
     * Insert/Update/Delete
     */
    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $stmt = $this->executeQuery($query, $params, $types);
        return $stmt->affected_rows;
    }

    /**
     * Start a database transaction.
     */
    public function beginTransaction()
    {
        $started = $this->conn->begin_transaction();
        if ($started) {
            $this->inTransaction = true;
        }
        return $started;
    }

    /**
     * Commit the current transaction.
     */
    public function commit()
    {
        $committed = $this->conn->commit();
        if ($committed) {
            $this->inTransaction = false;
        }
        return $committed;
    }

    /**
     * Roll back the current transaction.
     */
    public function rollback()
    {
        $rolledBack = $this->conn->rollback();
        $this->inTransaction = false;
        return $rolledBack;
    }

    /**
     * Get last inserted ID
     */
    public function lastInsertId()
    {
        return $this->conn->insert_id;
    }

    /**
     * Close connection
     */
    public function close()
    {
        if ($this->conn) {
            if ($this->inTransaction) {
                try {
                    @$this->conn->rollback();
                    @$this->conn->autocommit(true);
                } catch (Throwable $e) {
                    // Ignore rollback errors during shutdown
                }
                $this->inTransaction = false;
            }
            $this->conn->close();
            $this->conn = null;
        }
    }

    /**
     * Check whether the database already has tables
     */
    public function hasTables()
    {
        $result = $this->conn->query("SHOW TABLES");
        return $result && $result->num_rows > 0;
    }

    /**
     * Import the SQL dump into the current database connection
     */
    public function importSqlFile(string $filePath): void
    {
        if (!file_exists($filePath)) {
            throw new Exception("SQL file not found: " . $filePath);
        }

        $sql = file_get_contents($filePath);
        if ($sql === false) {
            throw new Exception("Unable to read SQL file: " . $filePath);
        }

        if (!$this->conn->multi_query($sql)) {
            throw new Exception("SQL import failed: " . $this->conn->error);
        }

        do {
            if ($result = $this->conn->store_result()) {
                $result->free();
            }
        } while ($this->conn->more_results() && $this->conn->next_result());
    }

    /**
     * Initialize schema from SQL dump if no tables exist
     */
    public function initializeSchema(string $filePath): void
    {
        $lockFile = dirname(__DIR__) . '/.db_initialized';
        if (file_exists($lockFile)) {
            return;
        }

        if (!$this->hasTables()) {
            $this->importSqlFile($filePath);
        }

        file_put_contents($lockFile, '1');
    }

    /**
     * Escape string for security
     */
    public function escape(string $string): string
    {
        return $this->conn->real_escape_string($string);
    }

    /**
     * Destructor - close connection
     */
    public function __destruct()
    {
        $this->close();
    }
}
