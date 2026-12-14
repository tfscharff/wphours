<?php
/**
 * Stub harness: loads the WordPress stubs (tests/stubs.php) and the plugin, then runs
 * tests/cases.php, which ends with the upgrade cases in tests/upgrade.php and runs
 * tests/both-loaded.php in its own process.
 * Run: php tests/run.php
 */

require __DIR__ . '/stubs.php';

require dirname( __DIR__ ) . '/library-hours.php';

require __DIR__ . '/cases.php';
