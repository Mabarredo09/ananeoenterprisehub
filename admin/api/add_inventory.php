<?php
session_start();
require_once '../../conn/conn.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']); exit;
}

$item        = trim($_POST['item_name'] ?? '');
$category    = trim($_POST['category'] ?? '');
$supplier_id = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
$qty         = (int)($_POST['quantity'] ?? 0);
$cost        = (float)($_POST['cost'] ?? 0);
$price       = (float)($_POST['unit_price'] ?? 0);

if ($item === '') {
    echo json_encode(['success' => false, 'message' => 'Item name required']); exit;
}

// Generate unique 10-digit barcode
function generateUniqueBarcode($conn): string {
    do {
        $barcode = (string)random_int(1000000000, 9999999999);
        $stmt = $conn->prepare("SELECT id FROM inventory WHERE barcode = ? LIMIT 1");
        $stmt->bind_param("s", $barcode);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
    } while ($exists);
    return $barcode;
}
$barcode = generateUniqueBarcode($conn);

// Handle image upload
$imagePath = null;
if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $_FILES['image']['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'Only JPG/PNG/WEBP/GIF allowed']); exit;
    }
    if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'Max image size 5MB']); exit;
    }

    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        default      => 'jpg'
    };
    $dir = __DIR__ . '/../../uploads/inventory';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $filename = 'inv_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target   = $dir . '/' . $filename;

    if (!move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
        echo json_encode(['success' => false, 'message' => 'Upload failed']); exit;
    }
    $imagePath = 'uploads/inventory/' . $filename;
}

// Insert (Now includes supplier_id and cost)
$stmt = $conn->prepare("INSERT INTO inventory (item_name, image_path, barcode, category, supplier_id, quantity, cost, unit_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("ssssiidd", $item, $imagePath, $barcode, $category, $supplier_id, $qty, $cost, $price);

if ($stmt->execute()) {
    // Fetch supplier name for the front-end row update
    $supplier_name = null;
    if ($supplier_id) {
        $sStmt = $conn->prepare("SELECT name FROM suppliers WHERE id = ?");
        $sStmt->bind_param("i", $supplier_id);
        $sStmt->execute();
        $supplier_name = $sStmt->get_result()->fetch_assoc()['name'] ?? null;
    }

    echo json_encode([
        'success' => true,
        'item' => [
            'id'            => $conn->insert_id,
            'item_name'     => $item,
            'image_path'    => $imagePath,
            'barcode'       => $barcode,
            'category'      => $category,
            'supplier_name' => $supplier_name,
            'quantity'      => $qty,
            'cost'          => $cost,
            'unit_price'    => $price
        ]
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
}