<?php

require __DIR__ . '/../vendor/autoload.php';

// Keep test output out of logs/poller.log, which the web UI displays.
putenv('SONAR_POLLER_LOG_PATH=' . sys_get_temp_dir() . '/sonar_poller_tests.log');
