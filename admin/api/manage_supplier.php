<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../conn/conn.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']); exit;
}

// Ensure schema columns exist
function ensureSupplierColumns($conn) {
    $cols = $conn->query("SHOW COLUMNS FROM suppliers");
    $fields = [];
    if ($cols) {
        while($r = $cols->fetch_assoc()) $fields[] = $r['Field'];
    }
    if (!in_array('category', $fields)) $conn->query("ALTER TABLE suppliers ADD COLUMN category VARCHAR(100) DEFAULT 'Solar PV Modules'");
    if (!in_array('tier_status', $fields)) $conn->query("ALTER TABLE suppliers ADD COLUMN tier_status VARCHAR(50) DEFAULT 'Tier-1 BNEF'");
    if (!in_array('address', $fields)) $conn->query("ALTER TABLE suppliers ADD COLUMN address VARCHAR(255) DEFAULT ''");
    if (!in_array('payment_terms', $fields)) $conn->query("ALTER TABLE suppliers ADD COLUMN payment_terms VARCHAR(100) DEFAULT 'Net 30'");
    if (!in_array('website', $fields)) $conn->query("ALTER TABLE suppliers ADD COLUMN website VARCHAR(255) DEFAULT ''");
    if (!in_array('lead_time', $fields)) $conn->query("ALTER TABLE suppliers ADD COLUMN lead_time VARCHAR(100) DEFAULT '3-7 Business Days'");
}
ensureSupplierColumns($conn);

$action = $_POST['action'] ?? '';
$id     = (int)($_POST['id'] ?? 0);

if ($id === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid ID']); exit;
}

// ==========================================
// ACTION: GET DETAILS & SOURCED INVENTORY
// ==========================================
if ($action === 'get_details') {
    $stmt = $conn->prepare("SELECT * FROM suppliers WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $supplier = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$supplier) {
        echo json_encode(['success' => false, 'message' => 'Supplier not found']); exit;
    }

    // Fetch Sourced Inventory Items
    $itemsStmt = $conn->prepare("SELECT id, item_name, barcode, barcode AS sku, item_name AS name, category, quantity, cost, unit_price FROM inventory WHERE supplier_id = ? ORDER BY quantity DESC");
    $itemsStmt->bind_param("i", $id);
    $itemsStmt->execute();
    $itemsRes = $itemsStmt->get_result();
    $items = [];
    while($item = $itemsRes->fetch_assoc()) {
        $items[] = $item;
    }
    $itemsStmt->close();

    // Fetch Purchase Orders
    $poStmt = $conn->prepare("SELECT id, po_number, total_amount, status, created_at FROM purchase_orders WHERE supplier_id = ? ORDER BY created_at DESC LIMIT 10");
    $poStmt->bind_param("i", $id);
    $poStmt->execute();
    $poRes = $poStmt->get_result();
    $pos = [];
    while($po = $poRes->fetch_assoc()) {
        $pos[] = $po;
    }
    $poStmt->close();

    echo json_encode([
        'success' => true,
        'supplier' => $supplier,
        'inventory' => $items,
        'purchase_orders' => $pos
    ]);
    exit;
}

// ==========================================
// ACTION: EDIT
// ==========================================
if ($action === 'edit') {
    $name         = trim($_POST['name'] ?? '');
    $contact      = trim($_POST['contact_person'] ?? '');
    $phone        = trim($_POST['phone'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $category     = trim($_POST['category'] ?? 'Solar PV Modules');
    $tier_status  = trim($_POST['tier_status'] ?? 'Tier-1 BNEF');
    $address      = trim($_POST['address'] ?? '');
    $payment_terms= trim($_POST['payment_terms'] ?? 'Net 30');
    $website      = trim($_POST['website'] ?? '');
    $lead_time    = trim($_POST['lead_time'] ?? '3-7 Business Days');

    if ($name === '') {
        echo json_encode(['success' => false, 'message' => 'Company name is required']); exit;
    }

    $stmt = $conn->prepare("UPDATE suppliers SET name = ?, contact_person = ?, phone = ?, email = ?, category = ?, tier_status = ?, address = ?, payment_terms = ?, website = ?, lead_time = ? WHERE id = ?");
    $stmt->bind_param("ssssssssssi", $name, $contact, $phone, $email, $category, $tier_status, $address, $payment_terms, $website, $lead_time, $id);

    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'supplier' => [
                'id' => $id,
                'name' => $name,
                'contact_person' => $contact,
                'phone' => $phone,
                'email' => $email,
                'category' => $category,
                'tier_status' => $tier_status,
                'address' => $address,
                'payment_terms' => $payment_terms,
                'website' => $website,
                'lead_time' => $lead_time
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    }
} 

// ==========================================
// ACTION: DELETE
// ==========================================
elseif ($action === 'delete') {
    $stmt = $conn->prepare("DELETE FROM suppliers WHERE id = ?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        // Set inventory items that used this supplier to NULL
        $updateStmt = $conn->prepare("UPDATE inventory SET supplier_id = NULL WHERE supplier_id = ?");
        $updateStmt->bind_param("i", $id);
        $updateStmt->execute();
        $updateStmt->close();

        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
} 

// ==========================================
// INVALID ACTION
// ==========================================
else {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
}