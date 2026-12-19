<?php
declare(strict_types=1);

$localConfig = __DIR__ . '/config.php';
require_once is_file($localConfig) ? $localConfig : __DIR__ . '/config.example.php';
require_once __DIR__ . '/app.php';
