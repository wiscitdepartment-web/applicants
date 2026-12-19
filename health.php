<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$payload = ['status' => 'ok'];

try {
    require __DIR__ . '/bootstrap.php';
    get_database()->query('SELECT 1');
    $payload['database'] = 'ok';
} catch (Throwable $exception) {
    http_response_code(503);
    $payload = [
        'status' => 'error',
        'database' => 'unavailable',
    ];
}

echo json_encode($payload);
