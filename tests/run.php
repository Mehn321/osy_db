<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This test runner is CLI-only.\n");
}

$projectRoot = dirname(__DIR__);
$phpFiles = [];
$sourcePaths = array_merge(
    glob($projectRoot . DIRECTORY_SEPARATOR . '*.php') ?: [],
    array_map(
        static fn(string $directory): string => $projectRoot . DIRECTORY_SEPARATOR . $directory,
        ['Classes', 'api', 'config', 'includes', 'libs', 'migrations', 'pages', 'scripts', 'tests']
    )
);

foreach ($sourcePaths as $sourcePath) {
    if (is_file($sourcePath)) {
        $phpFiles[] = $sourcePath;
        continue;
    }

    if (!is_dir($sourcePath)) {
        continue;
    }

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourcePath, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($files as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $phpFiles[] = $file->getPathname();
        }
    }
}
sort($phpFiles);

function runTestCommand(array $command, string $workingDirectory): array
{
    if (!function_exists('exec')) {
        return ['exit_code' => 127, 'output' => 'The PHP exec() function is unavailable.'];
    }

    $escapedCommand = array_map('escapeshellarg', $command);
    $output = [];
    $exitCode = 0;
    exec(
        'cd /d ' . escapeshellarg($workingDirectory) . ' && '
            . implode(' ', $escapedCommand) . ' 2>&1',
        $output,
        $exitCode
    );

    return [
        'exit_code' => $exitCode,
        'output' => implode(PHP_EOL, $output),
    ];
}

function relativeTestPath(string $path, string $root): string
{
    return ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');
}

echo "Panaon Youth Portal automated checks\n";
echo "PHP syntax checks: ";
flush();
$lintFailures = [];
$checkedFiles = 0;
foreach ($phpFiles as $phpFile) {
    try {
        $source = file_get_contents($phpFile);
        if ($source === false) {
            throw new RuntimeException('Unable to read PHP source file.');
        }
        token_get_all($source, TOKEN_PARSE);
    } catch (ParseError | RuntimeException $error) {
        $lintFailures[] = [
            'file' => relativeTestPath($phpFile, $projectRoot),
            'output' => $error->getMessage(),
        ];
    }

    $checkedFiles++;
    if ($checkedFiles % 25 === 0) {
        printf("%d/%d ", $checkedFiles, count($phpFiles));
        flush();
    }
}

printf(
    "%d files checked, %d failed.\n",
    count($phpFiles),
    count($lintFailures)
);
foreach ($lintFailures as $failure) {
    echo "  FAIL {$failure['file']}\n";
    if ($failure['output'] !== '') {
        echo "    {$failure['output']}\n";
    }
}

$testDirectory = __DIR__;
$testFiles = array_merge(
    glob($testDirectory . DIRECTORY_SEPARATOR . '*.php') ?: [],
    glob($testDirectory . DIRECTORY_SEPARATOR . '*.js') ?: []
);
$runnerPath = realpath(__FILE__);
$testFiles = array_values(array_filter(
    $testFiles,
    static fn(string $testFile): bool => realpath($testFile) !== $runnerPath
));
sort($testFiles);

$passedTests = 0;
$failedTests = 0;
$nodeBinary = getenv('NODE_BINARY') ?: 'node';

echo "\nFocused regression tests:\n";
foreach ($testFiles as $testFile) {
    $relativePath = relativeTestPath($testFile, $projectRoot);
    echo "  RUN {$relativePath}\n";
    flush();

    $isPhpTest = strtolower(pathinfo($testFile, PATHINFO_EXTENSION)) === 'php';
    $command = $isPhpTest
        ? [PHP_BINARY, $testFile]
        : [$nodeBinary, $testFile];
    $result = runTestCommand($command, $projectRoot);
    if ($result['exit_code'] === 0) {
        $passedTests++;
        echo "  PASS {$relativePath}\n";
        continue;
    }

    $failedTests++;
    echo "  FAIL {$relativePath} (exit {$result['exit_code']})\n";
    $output = trim($result['output']);
    if ($output !== '') {
        echo "    " . str_replace("\n", "\n    ", $output) . "\n";
    }
}

printf(
    "\nSummary: %d syntax failures; %d/%d focused tests passed.\n",
    count($lintFailures),
    $passedTests,
    count($testFiles)
);

exit(count($lintFailures) === 0 && $failedTests === 0 ? 0 : 1);
