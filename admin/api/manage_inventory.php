<?php
// admin/api/manage_inventory.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../conn/conn.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); 
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? 'edit';

// ==========================================================
// 1. GET SINGLE ITEM DETAILS
// ==========================================================
if ($action === 'get_item') {
    $itemId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($itemId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid item ID']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT i.*, s.name AS supplier_name 
        FROM inventory i 
        LEFT JOIN suppliers s ON i.supplier_id = s.id 
        WHERE i.id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $itemId);
    $stmt->execute();
    $res = $stmt->get_result();
    $item = $res->fetch_assoc();
    $stmt->close();

    if (!$item) {
        echo json_encode(['success' => false, 'message' => 'Item not found']);
        exit;
    }

    $cost = (float)($item['cost'] ?? 0);
    $price = (float)($item['unit_price'] ?? 0);
    $item['cost'] = $cost;
    $item['unit_price'] = $price;
    $item['quantity'] = (int)$item['quantity'];
    $item['margin'] = $price - $cost;
    $item['margin_pct'] = $cost > 0 ? round((($price - $cost) / $cost) * 100, 1) : 0;

    echo json_encode(['success' => true, 'item' => $item]);
    exit;
}

// ==========================================================
// 2. EDIT INVENTORY ITEM
// ==========================================================
if ($action === 'edit' || $action === 'edit_inventory') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    $itemId      = (int)($_POST['item_id'] ?? $_POST['id'] ?? 0);
    $itemName    = trim($_POST['item_name'] ?? '');
    $category    = trim($_POST['category'] ?? '');
    $supplierId  = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $quantity    = (int)($_POST['quantity'] ?? 0);
    $cost        = (float)($_POST['cost'] ?? 0);
    $unitPrice   = (float)($_POST['unit_price'] ?? 0);
    $barcode     = trim($_POST['barcode'] ?? '');

    if ($itemId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid item ID']);
        exit;
    }

    if ($itemName === '') {
        echo json_encode(['success' => false, 'message' => 'Item name is required']);
        exit;
    }

    // Check that item exists
    $stmt = $conn->prepare("SELECT * FROM inventory WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $itemId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        echo json_encode(['success' => false, 'message' => 'Item not found in inventory']);
        exit;
    }

    // If barcode provided, ensure uniqueness among OTHER items
    if ($barcode !== '') {
        $bStmt = $conn->prepare("SELECT id FROM inventory WHERE barcode = ? AND id != ? LIMIT 1");
        $bStmt->bind_param("si", $barcode, $itemId);
        $bStmt->execute();
        $bExists = $bStmt->get_result()->num_rows > 0;
        $bStmt->close();

        if ($bExists) {
            echo json_encode(['success' => false, 'message' => "Barcode '$barcode' is already assigned to another item"]);
            exit;
        }
    } else {
        // Keep existing barcode or generate one
        $barcode = $existing['barcode'];
    }

    // Handle Image Upload
    $imagePath = $existing['image_path'];
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $_FILES['image']['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Only JPG, PNG, WEBP, or GIF images allowed']);
            exit;
        }
        if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Image size must be less than 5MB']);
            exit;
        }

        $ext = match($mime) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => 'jpg'
        };

        $dir = __DIR__ . '/../../uploads/inventory';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $filename = 'inv_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $target   = $dir . '/' . $filename;

        if (move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
            $imagePath = 'uploads/inventory/' . $filename;
        }
    }

    // Update Inventory
    $updateStmt = $conn->prepare("
        UPDATE inventory 
        SET item_name = ?, 
            category = ?, 
            supplier_id = ?, 
            quantity = ?, 
            cost = ?, 
            unit_price = ?, 
            barcode = ?, 
            image_path = ? 
        WHERE id = ?
    ");
    $updateStmt->bind_param("ssiiddssi", $itemName, $category, $supplierId, $quantity, $cost, $unitPrice, $barcode, $imagePath, $itemId);
    
    if (!$updateStmt->execute()) {
        echo json_encode(['success' => false, 'message' => 'Database update failed: ' . $conn->error]);
        $updateStmt->close();
        exit;
    }
    $updateStmt->close();

    // Log quantity adjustments in inventory_history if stock count was altered directly
    $oldQty = (int)$existing['quantity'];
    if ($oldQty !== $quantity) {
        $diff = abs($quantity - $oldQty);
        $actionType = $quantity > $oldQty ? 'Stock In' : 'Stock Out';
        $remarks = "Manual adjustment via inventory editor ($oldQty -> $quantity)";
        $recipient = $_SESSION['username'] ?? 'Admin';

        $hStmt = $conn->prepare("INSERT INTO inventory_history (item_id, action_type, quantity, recipient, remarks) VALUES (?, ?, ?, ?, ?)");
        if ($hStmt) {
            $hStmt->bind_param("isiss", $itemId, $actionType, $diff, $recipient, $remarks);
            $hStmt->execute();
            $hStmt->close();
        }
    }

    // Fetch supplier name
    $supplierName = '—';
    if ($supplierId) {
        $sStmt = $conn->prepare("SELECT name FROM suppliers WHERE id = ?");
        $sStmt->bind_param("i", $supplierId);
        $sStmt->execute();
        $sRes = $sStmt->get_result()->fetch_assoc();
        if ($sRes) $supplierName = $sRes['name'];
        $sStmt->close();
    }

    $margin = $unitPrice - $cost;
    $marginPct = $cost > 0 ? round(($margin / $cost) * 100, 1) : 0;

    echo json_encode([
        'success' => true,
        'message' => 'Equipment updated successfully',
        'item' => [
            'id'            => $itemId,
            'item_name'     => $itemName,
            'image_path'    => $imagePath,
            'barcode'       => $barcode,
            'category'      => $category ?: 'Uncategorized',
            'supplier_id'   => $supplierId,
            'supplier_name' => $supplierName,
            'quantity'      => $quantity,
            'cost'          => $cost,
            'unit_price'    => $unitPrice,
            'margin'        => $margin,
            'margin_pct'    => $marginPct
        ]
    ]);
    exit;
}

// ==========================================================
// 3. DELETE INVENTORY ITEM
// ==========================================================
if ($action === 'delete' || $action === 'delete_inventory') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    $itemId = (int)($_POST['id'] ?? $_POST['item_id'] ?? 0);
    if ($itemId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid item ID']);
        exit;
    }

    // Check item exists
    $chkStmt = $conn->prepare("SELECT item_name FROM inventory WHERE id = ? LIMIT 1");
    $chkStmt->bind_param("i", $itemId);
    $chkStmt->execute();
    $itemData = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    if (!$itemData) {
        echo json_encode(['success' => false, 'message' => 'Item not found']);
        exit;
    }

    // Delete history logs for this item to keep integrity
    $delH = $conn->prepare("DELETE FROM inventory_history WHERE item_id = ?");
    if ($delH) {
        $delH->bind_param("i", $itemId);
        $delH->execute();
        $delH->close();
    }

    // Delete item
    $delStmt = $conn->prepare("DELETE FROM inventory WHERE id = ?");
    $delStmt->bind_param("i", $itemId);
    if ($delStmt->execute()) {
        $delStmt->close();
        echo json_encode([
            'success' => true, 
            'message' => "Item '{$itemData['item_name']}' deleted successfully"
        ]);
    } else {
        $delStmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to delete item']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);
