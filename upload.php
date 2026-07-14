<?php

require __DIR__ . '/config.php';

// CORS: the page is served by Vite (a different origin), so preflight
// and cross-origin POSTs must be allowed. Tighten the origin in production.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function fail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'POST only');
}

// Require a valid signed upload token, minted by upload-video.php
if (!verify_upload_token($_POST['token'] ?? '')) {
    fail(403, 'Invalid or expired upload token');
}

$uuid = $_POST['uuid'] ?? '';
$path = $_POST['path'] ?? '';

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    fail(400, 'Missing or failed file upload');
}

// UUID must be a single safe path component — no separators, no dots
if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $uuid)) {
    fail(400, 'Invalid uuid');
}

// Relative path of safe segments only; blocks traversal (.., absolute paths)
if (!preg_match('#^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9]+)?(?:/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9]+)?)*$#', $path)) {
    fail(400, 'Invalid path');
}

$baseDir = __DIR__ . '/videos/' . $uuid;
$targetFile = $baseDir . '/' . $path;
$targetDir = dirname($targetFile);

if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
    fail(500, 'Could not create target directory');
}

if (!move_uploaded_file($_FILES['file']['tmp_name'], $targetFile)) {
    fail(500, 'Could not save file');
}

echo json_encode(['success' => true]);
