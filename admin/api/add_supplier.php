<?php
session_start();
require_once '../../conn/conn.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit;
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name          = trim($_POST['name'] ?? '');
    $contact       = trim($_POST['contact_person'] ?? '');
    $phone         = trim($_POST['phone'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $category      = trim($_POST['category'] ?? 'Solar PV Modules');
    $tier_status   = trim($_POST['tier_status'] ?? 'Tier-1 BNEF');
    $address       = trim($_POST['address'] ?? '');
    $payment_terms = trim($_POST['payment_terms'] ?? 'Net 30');
    $website       = trim($_POST['website'] ?? '');
    $lead_time     = trim($_POST['lead_time'] ?? '3-7 Business Days');
    
    if ($name === '') {
        echo json_encode(['success' => false, 'message' => 'Company name is required']); exit;
    }

    $stmt = $conn->prepare("INSERT INTO suppliers (name, contact_person, phone, email, category, tier_status, address, payment_terms, website, lead_time) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssssss", $name, $contact, $phone, $email, $category, $tier_status, $address, $payment_terms, $website, $lead_time);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'supplier' => [
                'id' => $conn->insert_id,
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
?>