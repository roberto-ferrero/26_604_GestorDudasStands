<?php
declare(strict_types=1);

$home = getenv('STANDS_HOME') ?: (is_file(dirname(__DIR__) . '/src/api.php')
    ? dirname(__DIR__) : dirname(__DIR__, 4) . '/data/stands_dudas_private');
require $home . '/src/api.php';
