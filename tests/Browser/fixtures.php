<?php

/**
 * Creates or deletes the rows the browser smoke test (sh/e2e/smoke) visits.
 *
 * Usage: php tests/Browser/fixtures.php create|delete <state.json>
 *
 * create writes the login and the page paths to the state file, delete reads them back from it.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Tests\Browser\SmokeFixtures;

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action    = $argv[1] ?? null;
$stateFile = $argv[2] ?? null;

if (!in_array($action, ['create', 'delete'], true) || $stateFile === null) {
    fwrite(STDERR, 'usage: php tests/Browser/fixtures.php create|delete <state.json>' . PHP_EOL);
    exit(2);
}

$fixtures = $app->make(SmokeFixtures::class);

if ($action === 'create') {
    $state = $fixtures->create();
    // The file holds a working admin login
    File::put($stateFile, '');
    File::chmod($stateFile, 0600);
    File::put($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
} else {
    $fixtures->delete(File::json($stateFile, JSON_THROW_ON_ERROR));
    File::delete($stateFile);
}
