<?php
// admin/api/save_signature_asset.php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$dataUrl = $input['data_url'] ?? '';

if (empty($dataUrl) || strpos($dataUrl, 'data:image/png;base64,') !== 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid data URL']);
    exit;
}

$base64Data = substr($dataUrl, strlen('data:image/png;base64,'));
$decoded = base64_decode($base64Data);

if (!$decoded) {
    echo json_encode(['success' => false, 'message' => 'Base64 decode failed']);
    exit;
}

$targetDir = __DIR__ . '/../../assets/images/signatures';
if (!is_dir($targetDir)) {
    @mkdir($targetDir, 0777, true);
}

$targetPng = $targetDir . '/john_david_madrid_signature.png';
$bytes = @file_put_contents($targetPng, $decoded);

if ($bytes > 0) {
    echo json_encode(['success' => true, 'bytes' => $bytes, 'file' => 'john_david_madrid_signature.png']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to write PNG file']);
}
