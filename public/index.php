<?php

require dirname(__DIR__) . '/vendor/autoload.php';

define('DIR', dirname(__DIR__));

(new Core\Application(DIR))->run();
