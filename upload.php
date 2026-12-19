<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
start_app_session();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_upload_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_upload_response(['ok' => false, 'error' => 'method'], 405);
}

if (!csrf_is_valid()) {
    json_upload_response(['ok' => false, 'error' => 'csrf'], 403);
}

$allowed = [
    'photo' => [['jpg', 'jpeg', 'png'], ['image/jpeg', 'image/png']],
    'tor' => [['pdf'], ['application/pdf']],
    'cv' => [['pdf'], ['application/pdf']],
];

$field = isset($_POST['field']) && is_string($_POST['field']) ? $_POST['field'] : '';
if (!isset($allowed[$field])) {
    json_upload_response(['ok' => false, 'error' => 'type'], 400);
}

$uploadId = isset($_POST['upload_id']) && is_string($_POST['upload_id']) ? strtolower(trim($_POST['upload_id'])) : '';
$chunkIndex = filter_var($_POST['chunk_index'] ?? null, FILTER_VALIDATE_INT);
$totalChunks = filter_var($_POST['total_chunks'] ?? null, FILTER_VALIDATE_INT);
$originalName = isset($_POST['original_name']) && is_string($_POST['original_name'])
    ? basename($_POST['original_name'])
    : '';

if ($chunkIndex === false || $totalChunks === false || $originalName === '') {
    json_upload_response(['ok' => false, 'error' => 'upload'], 400);
}

$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if (!in_array($extension, $allowed[$field][0], true)) {
    json_upload_response(['ok' => false, 'error' => 'type'], 400);
}

if (!isset($_FILES['chunk']) || !is_array($_FILES['chunk']) || ($_FILES['chunk']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    json_upload_response(['ok' => false, 'error' => 'upload'], 400);
}

$tmpName = $_FILES['chunk']['tmp_name'] ?? '';
$size = (int) ($_FILES['chunk']['size'] ?? 0);
if (!is_string($tmpName) || $tmpName === '' || !is_uploaded_file($tmpName) || $size <= 0 || $size > INTAKE_CHUNK_MAX_BYTES) {
    json_upload_response(['ok' => false, 'error' => 'size'], 400);
}

$chunk = file_get_contents($tmpName);
if (!is_string($chunk) || $chunk === '') {
    json_upload_response(['ok' => false, 'error' => 'upload'], 400);
}

try {
    $result = store_upload_chunk($field, $uploadId, $chunkIndex, $totalChunks, $originalName, $chunk);
} catch (PDOException $exception) {
    error_log('Chunk upload failed: ' . $exception->getMessage());
    json_upload_response(['ok' => false, 'error' => 'server'], 500);
}

if (!$result['ok']) {
    json_upload_response(['ok' => false, 'error' => $result['error'] ?? 'upload'], 400);
}

if (!empty($result['complete'])) {
    $resolved = resolve_application_file((int) $result['id'], $field, $allowed[$field][0], $allowed[$field][1]);
    if (!$resolved['ok']) {
        json_upload_response(['ok' => false, 'error' => $resolved['error']], 400);
    }
}

json_upload_response([
    'ok' => true,
    'complete' => !empty($result['complete']),
    'file_id' => $result['id'] ?? null,
]);
