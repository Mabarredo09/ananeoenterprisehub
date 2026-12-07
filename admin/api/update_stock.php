<?php
// admin/api/update_stock.php
session_start();
require_once '../../conn/conn.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    // ==========================================
    // ACTION: VOID STOCK OUT (Return to Inventory)
    // ==========================================
    if ($action === 'void_stock_out') {
        $log_id = (int)($_POST['log_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        if ($reason === '') $reason = 'No reason provided';

        if ($log_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid data.']); exit;
        }

        $conn->begin_transaction();
        try {
            // 1. Lock and read the original log row (item and qty come from the DB, not the browser)
            $stmtLog = $conn->prepare("SELECT item_id, quantity, action_type, is_voided FROM inventory_history WHERE id = ? FOR UPDATE");
            $stmtLog->bind_param("i", $log_id);
            $stmtLog->execute();
            $log = $stmtLog->get_result()->fetch_assoc();

            if (!$log) throw new Exception('Log entry not found.');
            if ($log['action_type'] !== 'Stock Out') throw new Exception('Only Stock Out entries can be voided.');
            if ((int)$log['is_voided'] === 1) throw new Exception('This entry has already been voided.');

            $item_id = (int)$log['item_id'];
            $amount  = (int)$log['quantity'];

            // 2. Add stock back atomically
            $stmtUpdate = $conn->prepare("UPDATE inventory SET quantity = quantity + ? WHERE id = ?");
            $stmtUpdate->bind_param("ii", $amount, $item_id);
            $stmtUpdate->execute();

            $stmtGet = $conn->prepare("SELECT quantity, item_name FROM inventory WHERE id = ?");
            $stmtGet->bind_param("i", $item_id);
            $stmtGet->execute();
            $inv = $stmtGet->get_result()->fetch_assoc();
            if (!$inv) throw new Exception('Item no longer exists.');

            // 3. Mark the original Stock Out as voided and store the reason on that same row
            $voidRemarks = "Voided - Reason: " . $reason;
            $stmtMark = $conn->prepare("UPDATE inventory_history SET is_voided = 1, remarks = ? WHERE id = ?");
            $stmtMark->bind_param("si", $voidRemarks, $log_id);
            $stmtMark->execute();

            $conn->commit();

            echo json_encode([
                'success' => true,
                'new_quantity' => (int)$inv['quantity'],
                'item_name' => $inv['item_name']
            ]);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // ==========================================
    // ACTION: STANDARD STOCK IN/OUT
    // ==========================================
    $item_id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $amount = isset($_POST['amount']) ? (int)$_POST['amount'] : 0;
    $type = isset($_POST['type']) ? $_POST['type'] : 'in';
    $recipient = isset($_POST['recipient']) ? trim($_POST['recipient']) : '';

    if ($item_id <= 0 || $amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid data provided.']); exit;
    }

    // 1. Get current stock
    $stmt = $conn->prepare("SELECT quantity, item_name FROM inventory WHERE id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Item not found.']); exit;
    }

    $item = $result->fetch_assoc();
    $current_qty = $item['quantity'];
    $new_qty = $current_qty;
    $action_type = '';

    // 2. Perform the math
    if ($type === 'in') {
        $new_qty = $current_qty + $amount;
        $action_type = 'Stock In';
    } elseif ($type === 'out') {
        if ($amount > $current_qty) {
            echo json_encode(['success' => false, 'message' => 'Not enough stock! Only ' . $current_qty . ' remaining.']); exit;
        }
        $new_qty = $current_qty - $amount;
        $action_type = 'Stock Out';
    }

    // 3. Update the Database
    $updateStmt = $conn->prepare("UPDATE inventory SET quantity = ? WHERE id = ?");
    $updateStmt->bind_param("ii", $new_qty, $item_id);
    
    if ($updateStmt->execute()) {
        
        // 4. LOG THE HISTORY
        $remarks = "Updated via Live Operations";
        $logStmt = $conn->prepare("INSERT INTO inventory_history (item_id, action_type, quantity, recipient, remarks) VALUES (?, ?, ?, ?, ?)");
        $logStmt->bind_param("isiss", $item_id, $action_type, $amount, $recipient, $remarks);
        $logStmt->execute();
        
        $log_id = $conn->insert_id;

        echo json_encode([
            'success' => true, 
            'new_quantity' => $new_qty,
            'item_name' => $item['item_name'],
            'log_id' => $log_id
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database update failed.']);
    }

    $updateStmt->close();
    $stmt->close();
}
?>