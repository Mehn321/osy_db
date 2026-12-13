'use strict';

const { spawn, spawnSync } = require('node:child_process');
const path = require('node:path');
const { setTimeout: delay } = require('node:timers/promises');

const projectRoot = path.resolve(__dirname, '..', '..');
const phpBinary = process.env.TEST_PHP_BINARY || 'php';
const databaseName = process.env.TEST_DATABASE_NAME || '';
const confirmation = process.env.TEST_CONFIRM_DATABASE || '';
const password = process.env.TEST_DEMO_PASSWORD || '';
const portValue = process.env.TEST_PORT || '8098';
const port = Number(portValue);

function fail(message) {
    console.error(`E2E preflight failed: ${message}`);
    process.exit(2);
}

if (!/^[A-Za-z0-9_]+_test$/i.test(databaseName)) {
    fail('TEST_DATABASE_NAME must end in _test.');
}
if (confirmation !== databaseName) {
    fail('TEST_CONFIRM_DATABASE must exactly match TEST_DATABASE_NAME.');
}
if (process.env.TEST_SEED_DEMO !== 'YES') {
    fail('Set TEST_SEED_DEMO=YES to confirm synthetic demo data may be written to the test database.');
}
if (
    password.length < 12
    || !/[A-Z]/.test(password)
    || !/[a-z]/.test(password)
    || !/\d/.test(password)
    || !/[^A-Za-z0-9]/.test(password)
) {
    fail('TEST_DEMO_PASSWORD must satisfy the demo password requirements.');
}
if (!Number.isInteger(port) || port < 1024 || port > 65535) {
    fail('TEST_PORT must be an available local TCP port from 1024 through 65535.');
}

const testEnvironment = {
    ...process.env,
    DB_NAME: databaseName,
    DEMO_SEED_CONFIRM_DATABASE: databaseName,
    DEMO_SEED_PASSWORD: password,
    PANAON_E2E_TEST: '1',
    TEST_DATABASE_NAME: databaseName,
    TEST_CONFIRM_DATABASE: confirmation
};

function runChecked(command, args, label) {
    const result = spawnSync(command, args, {
        cwd: projectRoot,
        env: testEnvironment,
        encoding: 'utf8',
        stdio: 'inherit'
    });
    if (result.error) {
        fail(`${label}: ${result.error.message}`);
    }
    if (result.status !== 0) {
        fail(`${label} exited with status ${result.status}.`);
    }
}

runChecked(phpBinary, [path.join(__dirname, 'preflight.php')], 'Database safety check');
runChecked(phpBinary, [path.join(projectRoot, 'seed_demo_data.php'), '--apply'], 'Synthetic data seeding');

const baseURL = `http://127.0.0.1:${port}`;
const server = spawn(
    phpBinary,
    ['-S', `127.0.0.1:${port}`, '-t', projectRoot, path.join(__dirname, 'router.php')],
    {
        cwd: projectRoot,
        env: testEnvironment,
        stdio: ['ignore', 'pipe', 'pipe']
    }
);

let serverOutput = '';
const appendOutput = chunk => {
    serverOutput = (serverOutput + chunk.toString()).slice(-8000);
};
server.stdout.on('data', appendOutput);
server.stderr.on('data', appendOutput);

async function waitForServer() {
    const deadline = Date.now() + 30000;
    while (Date.now() < deadline) {
        if (server.exitCode !== null) {
            throw new Error(`Local PHP server exited early.\n${serverOutput}`);
        }
        try {
            const response = await fetch(`${baseURL}/`);
            if (response.status < 500) {
                return;
            }
            const body = await response.text();
            throw new Error(`Local app returned HTTP ${response.status}.\n${body.slice(0, 1000)}`);
        } catch (error) {
            if (error.message.startsWith('Local app returned')) {
                throw error;
            }
            await delay(250);
        }
    }
    throw new Error(`Timed out starting the local PHP server.\n${serverOutput}`);
}

async function main() {
    try {
        await waitForServer();
        const playwrightCli = require.resolve('@playwright/test/cli');
        const result = spawnSync(
            process.execPath,
            [playwrightCli, 'test', '--config', path.join(projectRoot, 'playwright.config.js')],
            {
                cwd: projectRoot,
                env: { ...testEnvironment, TEST_BASE_URL: baseURL },
                stdio: 'inherit'
            }
        );
        if (result.error) {
            throw result.error;
        }
        process.exitCode = result.status === null ? 1 : result.status;
    } finally {
        if (server.exitCode === null) {
            server.kill();
        }
    }
}

main().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
    if (server.exitCode === null) {
        server.kill();
    }
});
