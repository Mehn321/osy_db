<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This synthetic match seeder is available from the command line only.\n");
}

$options = array_slice($argv, 1);
if (in_array('--help', $options, true)) {
    echo "Usage: php seed_youth_matches.php [--apply --confirm-db=DATABASE_NAME]\n";
    echo "Preview is the default. Match scores use the deterministic local algorithm; no AI or external service is called.\n";
    exit(0);
}

$apply = in_array('--apply', $options, true);
$confirmedDatabase = null;
foreach ($options as $option) {
    if ($option === '--apply') {
        continue;
    }
    if (str_starts_with($option, '--confirm-db=')) {
        $confirmedDatabase = substr($option, strlen('--confirm-db='));
        continue;
    }
    fwrite(STDERR, "Unknown option: {$option}\nUse --help for usage.\n");
    exit(2);
}
if (!$apply && $confirmedDatabase !== null) {
    fwrite(STDERR, "--confirm-db can only be used together with --apply.\n");
    exit(2);
}

require_once __DIR__ . '/config/database.php';

$target = DB_HOST . '/' . DB_NAME;
if (!in_array(strtolower(DB_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Configured database target: {$target}\n");
    fwrite(STDERR, "Refusing to connect: this seeder only supports a local database host.\n");
    exit(3);
}
if ($apply && $confirmedDatabase !== DB_NAME) {
    fwrite(STDERR, "Refusing to apply: pass --confirm-db=" . DB_NAME . " to confirm this local database.\n");
    exit(3);
}

require_once __DIR__ . '/init.php';

const YOUTH_MATCH_EMAIL_PATTERN = 'dummyseeker22+seed-%@gmail.com';

try {
    $profileColumns = array_column($database->fetchAll('SHOW COLUMNS FROM osy_profiles'), 'Field');
    $eligibilityFilter = in_array('eligibility_status', $profileColumns, true)
        ? " AND COALESCE(eligibility_status, 'Eligible') = 'Eligible'"
        : '';
    $profiles = $database->fetchAll(
        "SELECT * FROM osy_profiles
         WHERE email LIKE ? AND verification_status = 'Verified'{$eligibilityFilter}
         ORDER BY id",
        [YOUTH_MATCH_EMAIL_PATTERN],
        's'
    );
    $opportunities = $database->fetchAll(
        "SELECT * FROM opportunities
         WHERE status = 'Open' AND type = 'Job Opening'
         ORDER BY id"
    );

    $matchColumns = array_column($database->fetchAll('SHOW COLUMNS FROM osy_matches'), 'Field');
    $requiredMatchColumns = ['osy_id', 'opportunity_id', 'match_score', 'status'];
    $missingMatchColumns = array_values(array_diff($requiredMatchColumns, $matchColumns));
    if ($missingMatchColumns !== []) {
        throw new RuntimeException('The local osy_matches schema is missing required columns: ' . implode(', ', $missingMatchColumns));
    }

    $existingRows = $database->fetchAll(
        "SELECT m.osy_id, m.opportunity_id
         FROM osy_matches m
         INNER JOIN osy_profiles p ON p.id = m.osy_id
         WHERE p.email LIKE ?",
        [YOUTH_MATCH_EMAIL_PATTERN],
        's'
    );
    $existingMatches = [];
    foreach ($existingRows as $row) {
        $existingMatches[(int) $row['osy_id'] . ':' . (int) $row['opportunity_id']] = true;
    }

    $matching = new Matching($database);
    $skillsByOpportunity = [];
    foreach ($opportunities as $opportunity) {
        $opportunityId = (int) $opportunity['id'];
        $skillsByOpportunity[$opportunityId] = $database->fetchAll(
            'SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?',
            [$opportunityId],
            'i'
        );
    }

    $plannedMatches = [];
    foreach ($profiles as $profile) {
        $profileId = (int) $profile['id'];
        foreach ($opportunities as $opportunity) {
            $opportunityId = (int) $opportunity['id'];
            $key = $profileId . ':' . $opportunityId;
            if (isset($existingMatches[$key])) {
                continue;
            }

            $breakdown = $matching->calculateBreakdown(
                $profile,
                $opportunity,
                $skillsByOpportunity[$opportunityId],
                []
            );
            $score = (int) ($breakdown['score'] ?? -1);
            if ($score < 0 || $score > 100) {
                throw new RuntimeException("Invalid match score for profile {$profileId} and opportunity {$opportunityId}.");
            }
            $plannedMatches[] = [
                'osy_id' => $profileId,
                'opportunity_id' => $opportunityId,
                'score' => $score,
            ];
        }
    }

    $countsByOpportunity = [];
    foreach ($plannedMatches as $plannedMatch) {
        $countsByOpportunity[$plannedMatch['opportunity_id']] =
            ($countsByOpportunity[$plannedMatch['opportunity_id']] ?? 0) + 1;
    }

    echo "Configured database target: {$target}\n";
    echo "Eligible synthetic profiles: " . count($profiles) . "\n";
    echo "Open job opportunities: " . count($opportunities) . "\n";
    echo "Planned pending matches (deterministic scores; no AI calls):\n";
    foreach ($opportunities as $opportunity) {
        $opportunityId = (int) $opportunity['id'];
        printf(
            "- #%d %s: %d to add\n",
            $opportunityId,
            $opportunity['title'],
            $countsByOpportunity[$opportunityId] ?? 0
        );
    }
    echo "Total to add: " . count($plannedMatches) . "\n";

    if (!$apply) {
        echo "Preview only; no match rows were written.\n";
        exit(0);
    }
    if ($plannedMatches === []) {
        echo "All planned matches already exist; no changes made.\n";
        exit(0);
    }

    $insertColumns = ['osy_id', 'opportunity_id', 'match_score', 'status'];
    if (in_array('is_application', $matchColumns, true)) {
        $insertColumns[] = 'is_application';
    }
    if (in_array('created_at', $matchColumns, true)) {
        $insertColumns[] = 'created_at';
    }
    $placeholders = array_fill(0, count($insertColumns), '?');
    if (in_array('created_at', $insertColumns, true)) {
        $placeholders[array_search('created_at', $insertColumns, true)] = 'NOW()';
    }
    $insertQuery = 'INSERT INTO osy_matches (' . implode(', ', $insertColumns) . ')
                    VALUES (' . implode(', ', $placeholders) . ')';

    $database->beginTransaction();
    $transactionStarted = true;
    try {
        foreach ($plannedMatches as $plannedMatch) {
            $values = [
                'osy_id' => $plannedMatch['osy_id'],
                'opportunity_id' => $plannedMatch['opportunity_id'],
                'match_score' => $plannedMatch['score'],
                'status' => 'Pending',
                'is_application' => 0,
            ];
            $params = [];
            $types = '';
            foreach ($insertColumns as $column) {
                if ($column === 'created_at') {
                    continue;
                }
                $value = $values[$column];
                $params[] = $value;
                $types .= is_int($value) ? 'i' : 's';
            }
            $database->execute($insertQuery, $params, $types);
        }
        if (!$database->commit()) {
            throw new RuntimeException('Could not commit the match inserts.');
        }
        $transactionStarted = false;
    } catch (Throwable $e) {
        $database->rollback();
        $transactionStarted = false;
        throw $e;
    }

    $cache = new Cache(60);
    $cache->forgetPrefix('matches_osy_');
    $cache->forgetPrefix('matches_opp_');
    echo "Inserted " . count($plannedMatches) . " pending, non-application matches.\n";
} catch (Throwable $e) {
    if (!empty($transactionStarted)) {
        $database->rollback();
    }
    fwrite(STDERR, "Match seeder failed: " . $e->getMessage() . "\n");
    exit(1);
}
