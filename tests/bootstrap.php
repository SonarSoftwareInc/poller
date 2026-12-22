<?php

require __DIR__ . '/../vendor/autoload.php';

// Keep test output out of logs/poller.log, which the web UI displays.
putenv('SONAR_POLLER_LOG_PATH=' . sys_get_temp_dir() . '/sonar_poller_tests.log');

// Keep tests away from the poller's real settings database (permanent_config/database). Test
// processes started from this one inherit the path; the process that chose it removes it.
if (getenv('SONAR_POLLER_DATABASE_PATH') === false) {
    $testDatabase = sys_get_temp_dir() . '/sonar_poller_tests_' . getmypid() . '.sqlite';
    putenv('SONAR_POLLER_DATABASE_PATH=' . $testDatabase);
    register_shutdown_function(static function () use ($testDatabase) {
        @unlink($testDatabase);
    });
}
