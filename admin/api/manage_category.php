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

$action = $_POST['action'] ?? '';
$id     = (int)($_POST['id'] ?? 0);

if ($id === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid ID']); exit;
}

// Fetch the current category name
$stmt = $conn->prepare("SELECT name FROM categories WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Category not found']); exit;
}
$oldName = $result->fetch_assoc()['name'];
$stmt->close();

// ==========================================
// ACTION: EDIT
// ==========================================
if ($action === 'edit') {
    $newName = trim($_POST['name'] ?? '');
    if ($newName === '') {
        echo json_encode(['success' => false, 'message' => 'Name cannot be empty']); exit;
    }

    $stmt = $conn->prepare("UPDATE categories SET name = ? WHERE id = ?");
    $stmt->bind_param("si", $newName, $id);

    if ($stmt->execute()) {
        // Update inventory items that used the old name
        $stmtUpdate = $conn->prepare("UPDATE inventory SET category = ? WHERE category = ?");
        $stmtUpdate->bind_param("ss", $newName, $oldName);
        $stmtUpdate->execute();

        echo json_encode(['success' => true, 'message' => 'Category updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
} 

// ==========================================
// ACTION: DELETE
// ==========================================
elseif ($action === 'delete') {
    $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        // Clear the category from inventory items so they don't have a ghost category
        $stmtUpdate = $conn->prepare("UPDATE inventory SET category = NULL WHERE category = ?");
        $stmtUpdate->bind_param("s", $oldName);
        $stmtUpdate->execute();

        echo json_encode(['success' => true, 'name' => $oldName]);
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