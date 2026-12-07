<?php
// admin/api/manage_receipts.php
// Enterprise Acknowledgement Receipt API - ANANEO Solar Hub
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../conn/conn.php';
require_once __DIR__ . '/solar_workflow_schema.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

global $conn;
ensureSolarAcknowledgementReceiptsSchema($conn);

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Helper to generate next receipt number: format YYYYMMDD-### (e.g. 20261022-001)
function generateNextReceiptNumber($conn, $dateStr) {
    $dateObj = !empty($dateStr) ? strtotime($dateStr) : time();
    $prefix = date('Ymd', $dateObj) . '-';
    
    // Also support checking the day-month format from legacy template e.g. YYYYDDMM-
    $stmt = $conn->prepare("SELECT receipt_number FROM solar_acknowledgement_receipts WHERE receipt_number LIKE CONCAT(?, '%') ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("s", $prefix);
    $stmt->execute();
    $res = $stmt->get_result();
    $last = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    $seq = 1;
    if ($last && !empty($last['receipt_number'])) {
        $parts = explode('-', $last['receipt_number']);
        if (isset($parts[1]) && is_numeric($parts[1])) {
            $seq = (int)$parts[1] + 1;
        }
    }
    return $prefix . str_pad($seq, 3, '0', STR_PAD_LEFT);
}

// -------------------------------------------------------------
// 1. GET NEXT RECEIPT NUMBER
// -------------------------------------------------------------
if ($action === 'get_next_number') {
    $date = trim($_GET['date'] ?? date('Y-m-d'));
    $nextNo = generateNextReceiptNumber($conn, $date);
    echo json_encode(['success' => true, 'receipt_number' => $nextNo]);
    exit;
}

// -------------------------------------------------------------
// 2. CONVERT NUMBER TO WORDS
// -------------------------------------------------------------
if ($action === 'convert_to_words') {
    $amount = (float)($_GET['amount'] ?? $_POST['amount'] ?? 0);
    $words = numberToWordsPesos($amount);
    echo json_encode(['success' => true, 'amount' => $amount, 'words' => $words]);
    exit;
}

// -------------------------------------------------------------
// 3. GET SINGLE RECEIPT
// -------------------------------------------------------------
if ($action === 'get_receipt') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $conn->prepare("SELECT * FROM solar_acknowledgement_receipts WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $receipt = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$receipt) {
        echo json_encode(['success' => false, 'message' => 'Receipt not found.']);
        exit;
    }

    $receipt['formatted_amount'] = number_format((float)$receipt['amount'], 2);
    $receipt['formatted_date'] = date('F j, Y', strtotime($receipt['receipt_date']));

    echo json_encode(['success' => true, 'receipt' => $receipt]);
    exit;
}

// -------------------------------------------------------------
// 4. CREATE ACKNOWLEDGEMENT RECEIPT
// -------------------------------------------------------------
if ($action === 'create_receipt') {
    $receipt_date = !empty($_POST['receipt_date']) ? $_POST['receipt_date'] : date('Y-m-d');
    $receipt_number = trim($_POST['receipt_number'] ?? '');
    if (empty($receipt_number)) {
        $receipt_number = generateNextReceiptNumber($conn, $receipt_date);
    }

    // Check duplicate receipt number
    $chk = $conn->prepare("SELECT id FROM solar_acknowledgement_receipts WHERE receipt_number = ? LIMIT 1");
    $chk->bind_param("s", $receipt_number);
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($existing) {
        // Regenerate unique
        $receipt_number = generateNextReceiptNumber($conn, $receipt_date) . '-' . rand(10, 99);
    }

    $issuer_name = trim($_POST['issuer_name'] ?? 'John David D. Madrid');
    if (empty($issuer_name)) $issuer_name = 'John David D. Madrid';

    $issuer_phone = trim($_POST['issuer_phone'] ?? '+639512232834');
    if (empty($issuer_phone)) $issuer_phone = '+639512232834';

    $client_name = trim($_POST['client_name'] ?? '');
    if (empty($client_name)) {
        echo json_encode(['success' => false, 'message' => 'Client / Payer name is required.']);
        exit;
    }

    $client_phone = trim($_POST['client_phone'] ?? '');
    $client_address = trim($_POST['client_address'] ?? '');
    $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
    $project_code = trim($_POST['project_code'] ?? '');
    $quotation_id = !empty($_POST['quotation_id']) ? (int)$_POST['quotation_id'] : null;
    $payment_id = !empty($_POST['payment_id']) ? (int)$_POST['payment_id'] : null;

    $amount = (float)($_POST['amount'] ?? 0);
    if ($amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Receipt amount must be greater than zero.']);
        exit;
    }

    $amount_in_words = trim($_POST['amount_in_words'] ?? '');
    if (empty($amount_in_words)) {
        $amount_in_words = numberToWordsPesos($amount);
    }

    $payment_type = trim($_POST['payment_type'] ?? 'full payment');
    $payment_mode = trim($_POST['payment_mode'] ?? 'Cash');
    $reference_number = trim($_POST['reference_number'] ?? '');
    $bank_name = trim($_POST['bank_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if (empty($description)) {
        echo json_encode(['success' => false, 'message' => 'Item or equipment description is required.']);
        exit;
    }

    $notes = trim($_POST['notes'] ?? '');
    $status = in_array($_POST['status'] ?? '', ['Issued', 'Draft', 'Cancelled']) ? $_POST['status'] : 'Issued';
    $created_by = $_SESSION['user_full_name'] ?? $_SESSION['username'] ?? 'Admin';

    $stmt = $conn->prepare("
        INSERT INTO solar_acknowledgement_receipts 
        (receipt_number, receipt_date, issuer_name, issuer_phone, client_name, client_phone, client_address, project_id, project_code, quotation_id, payment_id, amount, amount_in_words, payment_type, payment_mode, reference_number, bank_name, description, notes, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param(
        "sssssssisiddsssssssss",
        $receipt_number,
        $receipt_date,
        $issuer_name,
        $issuer_phone,
        $client_name,
        $client_phone,
        $client_address,
        $project_id,
        $project_code,
        $quotation_id,
        $payment_id,
        $amount,
        $amount_in_words,
        $payment_type,
        $payment_mode,
        $reference_number,
        $bank_name,
        $description,
        $notes,
        $status,
        $created_by
    );

    if ($stmt->execute()) {
        $newId = $conn->insert_id;
        $stmt->close();
        echo json_encode([
            'success' => true,
            'id' => $newId,
            'receipt_number' => $receipt_number,
            'message' => 'Acknowledgement Receipt created successfully!'
        ]);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to save receipt: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------
// 5. UPDATE ACKNOWLEDGEMENT RECEIPT
// -------------------------------------------------------------
if ($action === 'update_receipt') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid receipt ID.']);
        exit;
    }

    $receipt_date = !empty($_POST['receipt_date']) ? $_POST['receipt_date'] : date('Y-m-d');
    $receipt_number = trim($_POST['receipt_number'] ?? '');
    $issuer_name = trim($_POST['issuer_name'] ?? 'John David D. Madrid');
    $issuer_phone = trim($_POST['issuer_phone'] ?? '+639512232834');
    $client_name = trim($_POST['client_name'] ?? '');
    $client_phone = trim($_POST['client_phone'] ?? '');
    $client_address = trim($_POST['client_address'] ?? '');
    $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
    $project_code = trim($_POST['project_code'] ?? '');
    
    $amount = (float)($_POST['amount'] ?? 0);
    $amount_in_words = trim($_POST['amount_in_words'] ?? '');
    if (empty($amount_in_words)) {
        $amount_in_words = numberToWordsPesos($amount);
    }

    $payment_type = trim($_POST['payment_type'] ?? 'full payment');
    $payment_mode = trim($_POST['payment_mode'] ?? 'Cash');
    $reference_number = trim($_POST['reference_number'] ?? '');
    $bank_name = trim($_POST['bank_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $status = in_array($_POST['status'] ?? '', ['Issued', 'Draft', 'Cancelled']) ? $_POST['status'] : 'Issued';

    $stmt = $conn->prepare("
        UPDATE solar_acknowledgement_receipts 
        SET receipt_number = ?, receipt_date = ?, issuer_name = ?, issuer_phone = ?, client_name = ?, client_phone = ?, client_address = ?, project_id = ?, project_code = ?, amount = ?, amount_in_words = ?, payment_type = ?, payment_mode = ?, reference_number = ?, bank_name = ?, description = ?, notes = ?, status = ?
        WHERE id = ?
    ");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param(
        "sssssssisdssssssssi",
        $receipt_number,
        $receipt_date,
        $issuer_name,
        $issuer_phone,
        $client_name,
        $client_phone,
        $client_address,
        $project_id,
        $project_code,
        $amount,
        $amount_in_words,
        $payment_type,
        $payment_mode,
        $reference_number,
        $bank_name,
        $description,
        $notes,
        $status,
        $id
    );

    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode([
            'success' => true,
            'id' => $id,
            'message' => 'Acknowledgement Receipt updated successfully!'
        ]);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------
// 6. VOID / CANCEL RECEIPT
// -------------------------------------------------------------
if ($action === 'void_receipt') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $conn->prepare("UPDATE solar_acknowledgement_receipts SET status = 'Cancelled' WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Receipt marked as Cancelled / Voided.']);
    } else {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to void receipt.']);
    }
    exit;
}

// -------------------------------------------------------------
// 7. DELETE RECEIPT
// -------------------------------------------------------------
if ($action === 'delete_receipt') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM solar_acknowledgement_receipts WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Receipt record deleted permanently.']);
    } else {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Delete failed.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action.']);

