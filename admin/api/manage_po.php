<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../conn/conn.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']); 
    exit;
}

// Ensure schema columns & items table exist
function ensurePOSchema($conn) {
    $cols = $conn->query("SHOW COLUMNS FROM purchase_orders");
    $fields = [];
    if ($cols) {
        while($r = $cols->fetch_assoc()) $fields[] = $r['Field'];
    }
    if (!in_array('items_json', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN items_json LONGTEXT NULL");
    if (!in_array('delivery_eta', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN delivery_eta DATE NULL");
    if (!in_array('tracking_number', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN tracking_number VARCHAR(100) NULL");
    if (!in_array('shipping_carrier', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN shipping_carrier VARCHAR(100) NULL");
    if (!in_array('payment_terms', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN payment_terms VARCHAR(100) DEFAULT 'Net 30'");
    if (!in_array('notes', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN notes TEXT NULL");
    if (!in_array('received_at', $fields)) $conn->query("ALTER TABLE purchase_orders ADD COLUMN received_at TIMESTAMP NULL DEFAULT NULL");
    
    // Ensure purchase_order_items table
    $conn->query("
        CREATE TABLE IF NOT EXISTS purchase_order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            po_id INT NOT NULL,
            item_id INT NULL,
            item_name VARCHAR(255) NOT NULL,
            sku VARCHAR(100) NULL,
            quantity INT NOT NULL DEFAULT 1,
            unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            received_qty INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(po_id),
            INDEX(item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}
ensurePOSchema($conn);

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ==========================================
// ACTION: GET SUPPLIER ITEMS FOR PO CREATION
// ==========================================
if ($action === 'get_supplier_items') {
    $supplier_id = (int)($_POST['supplier_id'] ?? $_GET['supplier_id'] ?? 0);
    
    if ($supplier_id > 0) {
        $stmt = $conn->prepare("SELECT id, item_name, barcode, category, quantity, cost, unit_price FROM inventory WHERE supplier_id = ? ORDER BY item_name ASC");
        $stmt->bind_param("i", $supplier_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $items = [];
        while ($r = $res->fetch_assoc()) {
            $items[] = $r;
        }
        $stmt->close();
    } else {
        // Return top general inventory items if no supplier selected
        $res = $conn->query("SELECT id, item_name, barcode, category, quantity, cost, unit_price FROM inventory ORDER BY item_name ASC LIMIT 50");
        $items = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) $items[] = $r;
        }
    }
    
    echo json_encode(['success' => true, 'items' => $items]);
    exit;
}

// ==========================================
// ACTION: GET PO DETAILS FOR INSPECTOR & PRINT
// ==========================================
if ($action === 'get_po_details') {
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Purchase Order ID.']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT po.*, 
               s.name AS supplier_name, 
               s.contact_person, 
               s.email AS supplier_email, 
               s.phone AS supplier_phone, 
               s.address AS supplier_address, 
               s.tier_status, 
               s.category AS supplier_category,
               s.website AS supplier_website
        FROM purchase_orders po
        LEFT JOIN suppliers s ON po.supplier_id = s.id
        WHERE po.id = ?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $po = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$po) {
        echo json_encode(['success' => false, 'message' => 'Purchase Order not found.']);
        exit;
    }

    // Fetch line items from purchase_order_items table
    $itemsStmt = $conn->prepare("
        SELECT poi.*, i.barcode, i.category AS item_category 
        FROM purchase_order_items poi 
        LEFT JOIN inventory i ON poi.item_id = i.id 
        WHERE poi.po_id = ? 
        ORDER BY poi.id ASC
    ");
    $itemsStmt->bind_param("i", $id);
    $itemsStmt->execute();
    $itemsRes = $itemsStmt->get_result();
    $items = [];
    while ($item = $itemsRes->fetch_assoc()) {
        $items[] = $item;
    }
    $itemsStmt->close();

    // Fallback if no rows in purchase_order_items table, check items_json
    if (empty($items) && !empty($po['items_json'])) {
        $jsonDecoded = json_decode($po['items_json'], true);
        if (is_array($jsonDecoded)) {
            $items = $jsonDecoded;
        }
    }

    // If still empty (legacy PO), create a generic item representing the PO
    if (empty($items)) {
        $items[] = [
            'item_id' => 0,
            'item_name' => 'Procurement Lot - ' . ($po['supplier_name'] ?? 'General Supplies'),
            'sku' => 'SOLAR-LOT-' . $po['id'],
            'quantity' => 1,
            'unit_cost' => (float)$po['total_amount'],
            'total_cost' => (float)$po['total_amount']
        ];
    }

    echo json_encode([
        'success' => true,
        'po' => $po,
        'items' => $items
    ]);
    exit;
}

// ==========================================
// ACTION: CREATE PURCHASE ORDER (AJAX)
// ==========================================
if ($action === 'add_po_ajax') {
    $supplier_id      = (int)($_POST['supplier_id'] ?? 0);
    $delivery_eta     = !empty($_POST['delivery_eta']) ? $_POST['delivery_eta'] : null;
    $shipping_carrier = trim($_POST['shipping_carrier'] ?? 'Direct Factory Freight');
    $tracking_number  = trim($_POST['tracking_number'] ?? '');
    $payment_terms    = trim($_POST['payment_terms'] ?? 'Net 30');
    $notes            = trim($_POST['notes'] ?? '');
    
    // Parse items
    $rawItems = $_POST['items'] ?? '[]';
    $items = is_array($rawItems) ? $rawItems : json_decode($rawItems, true);
    
    if ($supplier_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please select a valid supplier.']);
        exit;
    }

    // Calculate total amount from items or fallback to input
    $total_amount = 0.00;
    $sanitizedItems = [];
    
    if (!empty($items) && is_array($items)) {
        foreach ($items as $item) {
            $itemName = trim($item['item_name'] ?? '');
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $unitCost = max(0, (float)($item['unit_cost'] ?? 0));
            $itemTotal = $qty * $unitCost;
            $itemId = (int)($item['item_id'] ?? 0);
            $sku = trim($item['sku'] ?? '');

            if (!empty($itemName)) {
                $sanitizedItems[] = [
                    'item_id' => $itemId,
                    'item_name' => $itemName,
                    'sku' => $sku,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $itemTotal
                ];
                $total_amount += $itemTotal;
            }
        }
    }

    // Fallback if no line items provided, check total_amount field
    if ($total_amount <= 0 && isset($_POST['total_amount'])) {
        $total_amount = max(0, (float)$_POST['total_amount']);
        if ($total_amount > 0) {
            $sanitizedItems[] = [
                'item_id' => 0,
                'item_name' => 'Solar Procurement Package',
                'sku' => 'PACKAGE-' . rand(100, 999),
                'quantity' => 1,
                'unit_cost' => $total_amount,
                'total_cost' => $total_amount
            ];
        }
    }

    if ($total_amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please specify valid order items and total amount.']);
        exit;
    }

    // Generate unique PO number
    $po_number = "PO-" . date('Ymd') . "-" . rand(100, 999);
    $items_json = json_encode($sanitizedItems, JSON_UNESCAPED_SLASHES);

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("
            INSERT INTO purchase_orders 
            (po_number, supplier_id, total_amount, status, delivery_eta, tracking_number, shipping_carrier, payment_terms, notes, items_json) 
            VALUES (?, ?, ?, 'Pending', ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("sidssssss", $po_number, $supplier_id, $total_amount, $delivery_eta, $tracking_number, $shipping_carrier, $payment_terms, $notes, $items_json);
        
        if (!$stmt->execute()) {
            throw new Exception("Database error: " . $stmt->error);
        }
        $po_id = $conn->insert_id;
        $stmt->close();

        // Insert into purchase_order_items table
        if (!empty($sanitizedItems)) {
            $itemStmt = $conn->prepare("
                INSERT INTO purchase_order_items 
                (po_id, item_id, item_name, sku, quantity, unit_cost, total_cost) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($sanitizedItems as $si) {
                $itemStmt->bind_param("iissidd", $po_id, $si['item_id'], $si['item_name'], $si['sku'], $si['quantity'], $si['unit_cost'], $si['total_cost']);
                $itemStmt->execute();
            }
            $itemStmt->close();
        }

        $conn->commit();

        // Fetch supplier details for immediate response
        $sStmt = $conn->prepare("SELECT name, category, tier_status FROM suppliers WHERE id = ?");
        $sStmt->bind_param("i", $supplier_id);
        $sStmt->execute();
        $sup = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();

        echo json_encode([
            'success' => true,
            'message' => "Purchase Order {$po_number} created successfully.",
            'po' => [
                'id' => $po_id,
                'po_number' => $po_number,
                'supplier_id' => $supplier_id,
                'supplier_name' => $sup['name'] ?? 'Supplier',
                'supplier_category' => $sup['category'] ?? 'Solar Hardware',
                'tier_status' => $sup['tier_status'] ?? 'Tier-1 BNEF',
                'total_amount' => $total_amount,
                'status' => 'Pending',
                'delivery_eta' => $delivery_eta,
                'tracking_number' => $tracking_number,
                'shipping_carrier' => $shipping_carrier,
                'payment_terms' => $payment_terms,
                'notes' => $notes,
                'items_count' => count($sanitizedItems),
                'total_units' => array_sum(array_column($sanitizedItems, 'quantity')),
                'date' => date('M j, Y')
            ]
        ]);
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ==========================================
// ACTION: RECEIVE PURCHASE ORDER (INBOUND)
// ==========================================
if ($action === 'receive_po_ajax') {
    $po_id = (int)($_POST['po_id'] ?? 0);
    $auto_update_stock = isset($_POST['auto_update_stock']) ? (int)$_POST['auto_update_stock'] : 1;

    if ($po_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Purchase Order ID.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        // Fetch current PO
        $poStmt = $conn->prepare("
            SELECT po.*, s.name AS supplier_name 
            FROM purchase_orders po 
            LEFT JOIN suppliers s ON po.supplier_id = s.id 
            WHERE po.id = ? FOR UPDATE
        ");
        $poStmt->bind_param("i", $po_id);
        $poStmt->execute();
        $po = $poStmt->get_result()->fetch_assoc();
        $poStmt->close();

        if (!$po) throw new Exception('Purchase Order not found.');
        if ($po['status'] === 'Received') throw new Exception('This Purchase Order is already marked as Received.');
        if ($po['status'] === 'Cancelled') throw new Exception('Cannot receive a cancelled Purchase Order.');

        // Update PO status to Received
        $updateStmt = $conn->prepare("UPDATE purchase_orders SET status = 'Received', received_at = NOW() WHERE id = ?");
        $updateStmt->bind_param("i", $po_id);
        $updateStmt->execute();
        $updateStmt->close();

        // If auto-update stock is enabled, sync items with inventory
        $itemsStocked = 0;
        if ($auto_update_stock) {
            $itemsStmt = $conn->prepare("SELECT * FROM purchase_order_items WHERE po_id = ?");
            $itemsStmt->bind_param("i", $po_id);
            $itemsStmt->execute();
            $itemsRes = $itemsStmt->get_result();
            $items = [];
            while ($row = $itemsRes->fetch_assoc()) $items[] = $row;
            $itemsStmt->close();

            // If empty, parse from items_json
            if (empty($items) && !empty($po['items_json'])) {
                $decoded = json_decode($po['items_json'], true);
                if (is_array($decoded)) $items = $decoded;
            }

            foreach ($items as $item) {
                $itemId = (int)($item['item_id'] ?? 0);
                $qty = (int)($item['quantity'] ?? 0);

                if ($itemId > 0 && $qty > 0) {
                    // Update inventory quantity
                    $updInv = $conn->prepare("UPDATE inventory SET quantity = quantity + ? WHERE id = ?");
                    $updInv->bind_param("ii", $qty, $itemId);
                    $updInv->execute();
                    $updInv->close();

                    // Log into inventory_history
                    $remarks = "Inbound Delivery via PO #" . $po['po_number'];
                    $supplierName = $po['supplier_name'] ?? 'Supplier';
                    $logStmt = $conn->prepare("
                        INSERT INTO inventory_history (item_id, action_type, quantity, recipient, remarks) 
                        VALUES (?, 'Stock In', ?, ?, ?)
                    ");
                    $logStmt->bind_param("iiss", $itemId, $qty, $supplierName, $remarks);
                    $logStmt->execute();
                    $logStmt->close();

                    $itemsStocked++;
                }
            }

            // Mark received_qty in purchase_order_items
            $conn->query("UPDATE purchase_order_items SET received_qty = quantity WHERE po_id = {$po_id}");
        }

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "Order #{$po['po_number']} marked as Received." . ($itemsStocked > 0 ? " Stocked {$itemsStocked} hardware items to warehouse inventory." : ""),
            'received_at' => date('M j, Y - g:i A'),
            'po_number' => $po['po_number']
        ]);
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ==========================================
// ACTION: CANCEL PURCHASE ORDER
// ==========================================
if ($action === 'cancel_po_ajax') {
    $po_id = (int)($_POST['po_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? 'Procurement cancelled by admin');

    if ($po_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Purchase Order ID.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT id, po_number, status, notes FROM purchase_orders WHERE id = ? FOR UPDATE");
        $stmt->bind_param("i", $po_id);
        $stmt->execute();
        $po = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$po) throw new Exception('Purchase Order not found.');
        if ($po['status'] === 'Received') throw new Exception('Cannot cancel an order that has already been received.');
        if ($po['status'] === 'Cancelled') throw new Exception('This order is already cancelled.');

        $updatedNotes = trim(($po['notes'] ?? '') . "\n[Cancelled on " . date('Y-m-d H:i') . ": " . $reason . "]");
        $updateStmt = $conn->prepare("UPDATE purchase_orders SET status = 'Cancelled', notes = ? WHERE id = ?");
        $updateStmt->bind_param("si", $updatedNotes, $po_id);
        $updateStmt->execute();
        $updateStmt->close();

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "Purchase Order #{$po['po_number']} has been cancelled.",
            'po_number' => $po['po_number']
        ]);
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

echo json_encode(['success' => false, 'message' => 'Invalid request action.']);
exit;