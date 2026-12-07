<?php
// admin/purchase_orders.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
$pageTitle = 'Purchase Orders - Ananeo Hub';

// Ensure database schema columns and table exist
function ensurePOSchemaLocal($conn) {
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
ensurePOSchemaLocal($conn);

// 1. Fetch Suppliers
$suppliersQuery = $conn->query("SELECT * FROM suppliers ORDER BY name ASC");
$suppliersList = [];
if ($suppliersQuery) {
    while($s = $suppliersQuery->fetch_assoc()) {
        $suppliersList[] = $s;
    }
}

// 2. Fetch Inventory Items for the line item builder
$inventoryQuery = $conn->query("
    SELECT id, item_name, barcode, category, supplier_id, quantity, cost, unit_price 
    FROM inventory 
    ORDER BY item_name ASC
");
$inventoryList = [];
if ($inventoryQuery) {
    while($inv = $inventoryQuery->fetch_assoc()) {
        $inventoryList[] = $inv;
    }
}

// 3. Fetch All Purchase Orders with Supplier details and item counts
$poQuery = "
    SELECT 
        po.*, 
        s.name AS supplier_name,
        s.category AS supplier_category,
        s.tier_status AS supplier_tier,
        s.email AS supplier_email,
        s.phone AS supplier_phone,
        COALESCE(poi_agg.line_items_count, 0) AS line_items_count,
        COALESCE(poi_agg.total_units_ordered, 0) AS total_units_ordered
    FROM purchase_orders po 
    LEFT JOIN suppliers s ON po.supplier_id = s.id 
    LEFT JOIN (
        SELECT po_id, COUNT(id) AS line_items_count, SUM(quantity) AS total_units_ordered
        FROM purchase_order_items
        GROUP BY po_id
    ) poi_agg ON po.id = poi_agg.po_id
    ORDER BY po.created_at DESC
";
$poResult = $conn->query($poQuery);
$allOrders = [];

$activeCount = 0;
$receivedCount = 0;
$cancelledCount = 0;
$activeValuation = 0.0;
$receivedValuation = 0.0;

if ($poResult) {
    while($row = $poResult->fetch_assoc()) {
        $status = $row['status'] ?? 'Pending';
        $amount = (float)($row['total_amount'] ?? 0);

        if ($status === 'Pending') {
            $activeCount++;
            $activeValuation += $amount;
        } elseif ($status === 'Received') {
            $receivedCount++;
            $receivedValuation += $amount;
        } elseif ($status === 'Cancelled') {
            $cancelledCount++;
        }

        // If line items count is 0 from items table, check items_json
        if ($row['line_items_count'] == 0 && !empty($row['items_json'])) {
            $parsed = json_decode($row['items_json'], true);
            if (is_array($parsed)) {
                $row['line_items_count'] = count($parsed);
                $row['total_units_ordered'] = array_sum(array_column($parsed, 'quantity'));
            }
        }
        if ($row['line_items_count'] == 0) {
            $row['line_items_count'] = 1;
            $row['total_units_ordered'] = 1;
        }

        $allOrders[] = $row;
    }
}

$totalOrdersCount = count($allOrders);
$fulfillmentRate = $totalOrdersCount > 0 ? round(($receivedCount / $totalOrdersCount) * 100) : 0;
$presetSupplierId = isset($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : (isset($_GET['prefill_supplier']) ? (int)$_GET['prefill_supplier'] : 0);
$prefillItemId = isset($_GET['prefill_item']) ? (int)$_GET['prefill_item'] : (isset($_GET['item_id']) ? (int)$_GET['item_id'] : 0);
$prefillQty = isset($_GET['prefill_qty']) ? max(1, (int)$_GET['prefill_qty']) : (isset($_GET['qty']) ? max(1, (int)$_GET['qty']) : 1);
$prefillCustomName = isset($_GET['prefill_custom_name']) ? trim($_GET['prefill_custom_name']) : '';
$prefillCost = isset($_GET['prefill_cost']) ? (float)$_GET['prefill_cost'] : 0.0;

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. HEADER & ACTION TOOLBAR                     -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-500 font-semibold">Supply</span>
                <span>/</span>
                <span class="text-[#0091ea] font-bold">Purchase Orders</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Purchase Orders</h1>
                <?php if ($activeCount > 0): ?>
                    <span class="px-2.5 py-0.5 rounded-xl bg-amber-50 text-amber-600 text-xs font-mono font-extrabold border border-amber-200 flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                        <?php echo $activeCount; ?> Pending Delivery
                    </span>
                <?php else: ?>
                    <span class="px-2.5 py-0.5 rounded-xl bg-emerald-50 text-emerald-600 text-xs font-mono font-extrabold border border-emerald-200 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        All Orders Received
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-slate-500 text-xs sm:text-sm mt-1 max-w-3xl">
                Manage equipment purchase orders, supplier deliveries, receiving, and order documentation.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Project Stocks to Order Link -->
            <a href="stock_analytics.php?tab=reorder" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold rounded-xl transition-all border border-rose-200 shadow-xs" title="View Project Material Deficits & Reorder Advice">
                <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Project Stocks to Order</span>
            </a>

            <!-- Export CSV -->
            <button onclick="exportOrdersCSV()" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                Export CSV
            </button>

            <!-- Suppliers Link -->
            <a href="suppliers.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                Suppliers
            </a>

            <!-- Create Purchase Order Button -->
            <button onclick="openCreatePOModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-[#0091ea] to-[#007bbd] hover:from-[#0081d4] hover:to-[#006ca6] text-white text-xs font-bold rounded-xl shadow-md hover:shadow-lg transition-all transform hover:-translate-y-0.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                + Create Purchase Order
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. KPI METRIC CARDS                            -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Card 1: Pending Orders -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-amber-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Pending Orders</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900" id="kpiActiveCount"><?php echo number_format($activeCount); ?></div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold <?php echo $activeCount > 0 ? 'text-amber-600' : 'text-slate-400'; ?>">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span><?php echo $activeCount > 0 ? 'Awaiting delivery' : 'No pending shipments'; ?></span>
            </div>
        </div>

        <!-- Card 2: Pending Order Value -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-blue-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Pending Order Value</span>
                <span class="w-9 h-9 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900" id="kpiActiveValuation">₱<?php echo number_format($activeValuation, 2); ?></div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-slate-500">
                <span>Total value of pending orders</span>
            </div>
        </div>

        <!-- Card 3: Received Order Value -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Received Order Value</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900" id="kpiReceivedValuation">₱<?php echo number_format($receivedValuation, 2); ?></div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-emerald-600">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>Total value of received orders</span>
            </div>
        </div>

        <!-- Card 4: Total Orders & Fulfillment Rate -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-purple-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Orders</span>
                <span class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900" id="kpiTotalOrders"><?php echo number_format($totalOrdersCount); ?> Orders</div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-purple-600">
                <span><?php echo $fulfillmentRate; ?>% fulfillment rate</span>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. SEARCH & STATUS PIPELINE TABS               -->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs space-y-4">
        <!-- Top Row: Pipeline Status Tabs -->
        <div class="flex items-center gap-2 border-b border-slate-100 pb-3 overflow-x-auto">
            <button onclick="setStatusTab('all')" id="tabBtn-all" class="status-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 bg-[#0091ea] text-white shadow-xs">
                <span>All Orders</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-white/20 text-white font-mono"><?php echo $totalOrdersCount; ?></span>
            </button>
            <button onclick="setStatusTab('Pending')" id="tabBtn-Pending" class="status-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 text-slate-600 hover:text-slate-900 hover:bg-slate-100">
                <span>Pending</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-amber-100 text-amber-700 font-mono"><?php echo $activeCount; ?></span>
            </button>
            <button onclick="setStatusTab('Received')" id="tabBtn-Received" class="status-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 text-slate-600 hover:text-slate-900 hover:bg-slate-100">
                <span>Received</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-emerald-100 text-emerald-700 font-mono"><?php echo $receivedCount; ?></span>
            </button>
            <button onclick="setStatusTab('Cancelled')" id="tabBtn-Cancelled" class="status-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 text-slate-600 hover:text-slate-900 hover:bg-slate-100">
                <span>Cancelled</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 text-slate-700 font-mono"><?php echo $cancelledCount; ?></span>
            </button>
        </div>

        <!-- Filter Controls Row -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <!-- Search Input -->
            <div class="relative flex-1 max-w-md">
                <input type="text" id="orderSearchInput" placeholder="Search PO #, supplier, carrier, tracking #..." 
                       class="w-full pl-9 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-[#0091ea] focus:bg-white outline-none transition-all placeholder:text-slate-400 font-medium">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </div>

            <!-- Supplier Filter Dropdown -->
            <div class="flex flex-wrap items-center gap-2.5">
                <select id="supplierFilterSelect" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea] cursor-pointer">
                    <option value="">All Suppliers</option>
                    <?php foreach($suppliersList as $s): ?>
                        <option value="<?php echo htmlspecialchars($s['name']); ?>" <?php echo $presetSupplierId == $s['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($s['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="carrierFilterSelect" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea] cursor-pointer">
                    <option value="">All Carriers</option>
                    <option value="Direct Factory Freight">Direct Factory Freight</option>
                    <option value="2GO Logistics">2GO Logistics</option>
                    <option value="DHL Global Forwarding">DHL Global</option>
                    <option value="Sea Freight Cargo">Sea Freight</option>
                    <option value="Local Trucking">Local Trucking</option>
                </select>

                <button onclick="resetFilters()" class="p-2 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-xl transition-all" title="Reset Filters">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4. ORDERS DATA TABLE                           -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200/80 font-bold">
                        <th class="px-6 py-4">PO # & Date</th>
                        <th class="px-6 py-4">Supplier</th>
                        <th class="px-6 py-4">Items Ordered</th>
                        <th class="px-6 py-4">Total Amount</th>
                        <th class="px-6 py-4">Shipping & ETA</th>
                        <th class="px-6 py-4 text-center">Status</th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="poTableBody" class="text-sm divide-y divide-slate-100">
                    <?php foreach($allOrders as $po): 
                        $status = $po['status'] ?? 'Pending';
                        $statusBadgeClass = 'bg-amber-50 text-amber-700 border-amber-200';
                        $statusDot = 'bg-amber-500 animate-pulse';
                        if ($status === 'Received') {
                            $statusBadgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                            $statusDot = 'bg-emerald-500';
                        } elseif ($status === 'Cancelled') {
                            $statusBadgeClass = 'bg-slate-100 text-slate-600 border-slate-200';
                            $statusDot = 'bg-slate-400';
                        }
                    ?>
                    <tr class="hover:bg-slate-50/70 transition-colors po-row" 
                        id="po-row-<?php echo $po['id']; ?>"
                        data-status="<?php echo htmlspecialchars($status); ?>"
                        data-supplier="<?php echo htmlspecialchars($po['supplier_name'] ?? ''); ?>"
                        data-carrier="<?php echo htmlspecialchars($po['shipping_carrier'] ?? ''); ?>"
                        data-po="<?php echo htmlspecialchars($po['po_number']); ?>"
                        data-id="<?php echo $po['id']; ?>">
                        
                        <!-- PO Number & Creation Date -->
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2">
                                <span class="w-8 h-8 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold text-xs shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                </span>
                                <div>
                                    <button onclick="inspectPO(<?php echo $po['id']; ?>)" class="font-extrabold text-[#0091ea] hover:underline text-sm font-mono tracking-tight block text-left">
                                        <?php echo htmlspecialchars($po['po_number']); ?>
                                    </button>
                                    <span class="text-[11px] text-slate-400 font-medium">
                                        Issued <?php echo date('M j, Y', strtotime($po['created_at'])); ?>
                                    </span>
                                </div>
                            </div>
                        </td>

                        <!-- Supplier -->
                        <td class="px-6 py-4">
                            <div class="font-bold text-slate-800 text-sm">
                                <?php echo htmlspecialchars($po['supplier_name'] ?? 'Unassigned Supplier'); ?>
                            </div>
                            <div class="flex items-center gap-1.5 mt-0.5">
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-semibold">
                                    <?php echo htmlspecialchars($po['supplier_tier'] ?? 'Tier-1 BNEF'); ?>
                                </span>
                                <?php if(!empty($po['supplier_category'])): ?>
                                    <span class="text-[10px] text-slate-400">• <?php echo htmlspecialchars($po['supplier_category']); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Items Breakdown -->
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-1.5 font-bold text-slate-700 text-xs">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                <span><?php echo (int)$po['line_items_count']; ?> Items</span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                <?php echo number_format((int)$po['total_units_ordered']); ?> total units
                            </div>
                        </td>

                        <!-- Total Amount -->
                        <td class="px-6 py-4">
                            <div class="font-black text-slate-900 text-sm font-mono">
                                ₱<?php echo number_format($po['total_amount'], 2); ?>
                            </div>
                            <span class="inline-block mt-0.5 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <?php echo htmlspecialchars($po['payment_terms'] ?? 'Net 30'); ?>
                            </span>
                        </td>

                        <!-- Shipping & ETA -->
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0"/></svg>
                                <span><?php echo htmlspecialchars($po['shipping_carrier'] ?: 'Direct Factory Freight'); ?></span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5 font-medium">
                                <?php if ($status === 'Received'): ?>
                                    <span class="text-emerald-600 font-semibold">
                                        Received: <?php echo !empty($po['received_at']) ? date('M j, Y', strtotime($po['received_at'])) : 'Completed'; ?>
                                    </span>
                                <?php elseif(!empty($po['delivery_eta'])): ?>
                                    <span>ETA: <?php echo date('M j, Y', strtotime($po['delivery_eta'])); ?></span>
                                <?php else: ?>
                                    <span>Standard Lead Time</span>
                                <?php endif; ?>
                                <?php if(!empty($po['tracking_number'])): ?>
                                    <span class="font-mono text-slate-500"> • #<?php echo htmlspecialchars($po['tracking_number']); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Status Badge -->
                        <td class="px-6 py-4 text-center">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border <?php echo $statusBadgeClass; ?>">
                                <span class="w-1.5 h-1.5 rounded-full <?php echo $statusDot; ?>"></span>
                                <?php echo htmlspecialchars($status); ?>
                            </span>
                        </td>

                        <!-- Actions -->
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <!-- Inspect Drawer -->
                                <button onclick="inspectPO(<?php echo $po['id']; ?>)" class="p-2 text-slate-400 hover:text-[#0091ea] hover:bg-blue-50 rounded-xl transition-all" title="View Details">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </button>

                                <!-- Print Formal PO -->
                                <button onclick="printPOModal(<?php echo $po['id']; ?>)" class="p-2 text-slate-400 hover:text-purple-600 hover:bg-purple-50 rounded-xl transition-all" title="Print PO">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                </button>

                                <!-- Mark Received (Only for Pending) -->
                                <?php if ($status === 'Pending'): ?>
                                    <button onclick="promptReceivePO(<?php echo $po['id']; ?>, '<?php echo htmlspecialchars($po['po_number']); ?>')" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white rounded-lg text-xs font-bold transition-all shadow-xs flex items-center gap-1">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Receive
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <tr id="noOrdersRow" class="<?php echo $totalOrdersCount > 0 ? 'hidden' : ''; ?>">
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400 font-bold">
                            <div class="flex flex-col items-center justify-center gap-2">
                                <svg class="w-12 h-12 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span class="text-slate-600 text-base font-extrabold">No purchase orders found</span>
                                <span class="text-xs text-slate-400 font-medium">Click "+ Create Purchase Order" to begin procurement.</span>
                            </div>
                        </td>
                    </tr>

                    <tr id="noResultsFilterRow" class="hidden">
                        <td colspan="7" class="px-6 py-10 text-center text-slate-400 font-bold">
                            No orders match your filter criteria.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination Bar -->
        <div class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="pagStart" class="font-bold text-slate-800">0</span> to <span id="pagEnd" class="font-bold text-slate-800">0</span> of <span id="pagTotal" class="font-bold text-slate-800">0</span> orders
            </div>
            <div class="flex items-center gap-1">
                <button id="pagPrevBtn" onclick="changePage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="pagNumbers" class="flex gap-1"></div>
                <button id="pagNextBtn" onclick="changePage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Next
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 5. SLIDE-OVER PO INSPECTOR DRAWER              -->
<!-- ============================================== -->
<div id="inspectorBackdrop" onclick="closeInspector()" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-50 hidden opacity-0 transition-opacity duration-300"></div>

<div id="inspectorDrawer" class="fixed inset-y-0 right-0 z-50 w-full max-w-xl bg-white shadow-2xl transform translate-x-full transition-transform duration-300 flex flex-col overflow-hidden">
    <!-- Drawer Header -->
    <div class="p-6 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
            <span class="w-10 h-10 rounded-2xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </span>
            <div>
                <h3 id="drawerPONumber" class="text-lg font-black text-slate-800 font-mono tracking-tight">PO-000000-00</h3>
                <div class="flex items-center gap-2 mt-0.5">
                    <span id="drawerStatusBadge" class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                        Pending
                    </span>
                    <span id="drawerDateCreated" class="text-xs text-slate-400">Date</span>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-1.5">
            <button onclick="printFromDrawer()" class="p-2 text-slate-400 hover:text-purple-600 hover:bg-purple-50 rounded-xl transition-all" title="Print PO">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
            </button>
            <button onclick="closeInspector()" class="p-2 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-xl transition-all">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    <!-- Drawer Content (Scrollable) -->
    <div class="flex-1 overflow-y-auto p-6 space-y-6">
        <!-- Supplier Information Card -->
        <div class="bg-slate-50/70 rounded-2xl p-4 border border-slate-200/80 space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Supplier Information</span>
                <span id="drawerSupplierTier" class="px-2 py-0.5 rounded-md bg-blue-100 text-[#0091ea] text-[10px] font-bold">Tier-1 BNEF</span>
            </div>
            <div>
                <h4 id="drawerSupplierName" class="text-base font-black text-slate-900">Supplier Name</h4>
                <p id="drawerSupplierCategory" class="text-xs text-slate-500 font-medium">Solar PV Modules</p>
            </div>
            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-200/60 text-xs">
                <div>
                    <span class="text-slate-400 block text-[11px]">Contact Person:</span>
                    <span id="drawerContactPerson" class="font-bold text-slate-700">Contact</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[11px]">Phone:</span>
                    <span id="drawerContactPhone" class="font-bold text-slate-700">Phone</span>
                </div>
                <div class="col-span-2">
                    <span class="text-slate-400 block text-[11px]">Email:</span>
                    <span id="drawerContactEmail" class="font-bold text-[#0091ea]">Email</span>
                </div>
            </div>
        </div>

        <!-- Shipping & Delivery Details -->
        <div class="space-y-3">
            <h5 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Shipping & Delivery</h5>
            <div class="grid grid-cols-2 gap-3 bg-white rounded-2xl p-4 border border-slate-200/80 text-xs">
                <div>
                    <span class="text-slate-400 block text-[11px]">Carrier:</span>
                    <span id="drawerCarrier" class="font-bold text-slate-800">Carrier</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[11px]">Tracking #:</span>
                    <span id="drawerTracking" class="font-bold font-mono text-slate-800">Tracking</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[11px]">Estimated Delivery:</span>
                    <span id="drawerETA" class="font-bold text-slate-800">ETA</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[11px]">Payment Terms:</span>
                    <span id="drawerPaymentTerms" class="font-bold text-slate-800">Net 30</span>
                </div>
                <div class="col-span-2" id="drawerReceivedDateBox">
                    <span class="text-slate-400 block text-[11px]">Received Date:</span>
                    <span id="drawerReceivedDate" class="font-bold text-emerald-600">Pending</span>
                </div>
            </div>
        </div>

        <!-- Ordered Items -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <h5 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Ordered Items</h5>
                <span id="drawerItemCountBadge" class="text-xs font-bold text-slate-500">0 Items</span>
            </div>
            
            <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-xs">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-bold uppercase text-[10px]">
                            <th class="px-3 py-2.5">Item</th>
                            <th class="px-3 py-2.5 text-center">Qty</th>
                            <th class="px-3 py-2.5 text-right">Cost (₱)</th>
                            <th class="px-3 py-2.5 text-right">Total (₱)</th>
                        </tr>
                    </thead>
                    <tbody id="drawerItemsTableBody" class="divide-y divide-slate-100 font-medium">
                        <!-- Populated by JS -->
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Special Notes -->
        <div id="drawerNotesSection" class="space-y-2">
            <h5 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Notes & Instructions</h5>
            <div id="drawerNotes" class="bg-slate-50 rounded-2xl p-4 border border-slate-200/80 text-xs text-slate-700 whitespace-pre-wrap">
                No special handling instructions.
            </div>
        </div>

        <!-- Grand Total Valuation -->
        <div class="bg-slate-900 rounded-2xl p-5 text-white flex items-center justify-between">
            <div>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Total Cost</span>
                <span class="text-xs text-slate-400">Total inclusive of VAT & freight</span>
            </div>
            <div class="text-2xl font-black font-mono tracking-tight" id="drawerGrandTotal">
                ₱0.00
            </div>
        </div>
    </div>

    <!-- Drawer Footer Actions -->
    <div class="p-6 border-t border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3 shrink-0">
        <button onclick="closeInspector()" class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 font-bold text-xs transition-colors">
            Close
        </button>
        <div class="flex items-center gap-2" id="drawerActionButtons">
            <!-- Dynamic Actions (Receive / Cancel) -->
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 6. MODAL: CREATE PURCHASE ORDER                -->
<!-- ============================================== -->
<div id="createPOModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-3xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-300" id="createPOModalCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-gradient-to-r from-slate-50 to-blue-50/30 shrink-0" style="flex-shrink: 0;">
            <div>
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-[#0091ea] text-white flex items-center justify-center font-bold text-xs">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    </span>
                    <h3 class="text-lg font-black text-slate-900">Create Purchase Order</h3>
                </div>
                <p class="text-xs text-slate-500 mt-1">Generate a new purchase order for equipment and inventory sourcing.</p>
            </div>
            <button onclick="closeCreatePOModal()" class="text-slate-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-xl transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="createPOForm" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-5 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- 1. Supplier & Terms Row -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Supplier <span class="text-red-500">*</span>
                    </label>
                    <select id="poFormSupplier" name="supplier_id" required onchange="onSupplierChange()" 
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none cursor-pointer">
                        <option value="">Select supplier...</option>
                        <?php foreach($suppliersList as $sup): ?>
                            <option value="<?php echo $sup['id']; ?>" data-terms="<?php echo htmlspecialchars($sup['payment_terms'] ?? 'Net 30'); ?>" <?php echo $presetSupplierId == $sup['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sup['name']); ?> (<?php echo htmlspecialchars($sup['category'] ?? 'Solar'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Payment Terms</label>
                    <select id="poFormTerms" name="payment_terms" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                        <option value="Net 30">Net 30</option>
                        <option value="Net 15">Net 15</option>
                        <option value="Net 60">Net 60</option>
                        <option value="50% Advance / 50% Delivery">50% Advance / 50% Delivery</option>
                        <option value="Cash on Delivery">Cash on Delivery (COD)</option>
                        <option value="Letter of Credit">Letter of Credit (LC)</option>
                    </select>
                </div>
            </div>

            <!-- 2. Logistics & Carrier Row -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Shipping Carrier</label>
                    <select name="shipping_carrier" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                        <option value="Direct Factory Freight">Direct Factory Freight</option>
                        <option value="2GO Logistics">2GO Logistics</option>
                        <option value="DHL Global Forwarding">DHL Global Forwarding</option>
                        <option value="Sea Freight Cargo">Sea Freight Cargo</option>
                        <option value="Local Trucking">Local Trucking</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Estimated Delivery Date</label>
                    <input type="date" name="delivery_eta" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Tracking Number (Optional)</label>
                    <input type="text" name="tracking_number" placeholder="e.g. 2GO-884920" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                </div>
            </div>

            <!-- 3. Dynamic Multi-Item Hardware Manifest Builder -->
            <div class="space-y-3 pt-2 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <div>
                        <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider">Order Items</h4>
                        <p class="text-[11px] text-slate-400">Add items and specify quantities and unit costs.</p>
                    </div>
                    <button type="button" onclick="addPOLineItemRow()" class="px-3 py-1.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-[#0091ea] text-xs font-bold transition-all flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        + Add Item
                    </button>
                </div>

                <!-- Line Items Table / Container -->
                <div class="bg-slate-50 rounded-2xl p-3 border border-slate-200/80 overflow-x-auto">
                    <table class="w-full text-left text-xs min-w-[550px]">
                        <thead>
                            <tr class="text-slate-400 uppercase font-bold text-[10px] border-b border-slate-200/60 pb-2">
                                <th class="pb-2 w-1/2">Item Description</th>
                                <th class="pb-2 w-20 text-center">Qty</th>
                                <th class="pb-2 w-32 text-right">Unit Cost (₱)</th>
                                <th class="pb-2 w-32 text-right">Subtotal (₱)</th>
                                <th class="pb-2 w-10 text-center"></th>
                            </tr>
                        </thead>
                        <tbody id="poLineItemsContainer" class="divide-y divide-slate-200/40">
                            <!-- Injected dynamically -->
                        </tbody>
                    </table>
                </div>

                <!-- Grand Total Display -->
                <div class="flex items-center justify-between p-4 rounded-2xl bg-slate-100 border border-slate-200">
                    <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Order Total:</span>
                    <div class="text-xl font-black text-slate-900 font-mono" id="formComputedTotal">₱0.00</div>
                    <input type="hidden" name="total_amount" id="formHiddenTotal" value="0.00">
                </div>
            </div>

            <!-- 4. Notes & Logistics Instructions -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Notes / Instructions</label>
                <textarea name="notes" rows="2" placeholder="e.g. Special instructions, receiving requirements..." class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none"></textarea>
            </div>

            </div>
            <!-- Submit Button -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeCreatePOModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors">
                    Cancel
                </button>
                <button type="submit" id="createPOSubmitBtn" class="px-6 py-2.5 bg-gradient-to-r from-[#0091ea] to-[#007bbd] hover:from-[#0081d4] hover:to-[#006ca6] text-white font-bold text-xs rounded-xl shadow-md hover:shadow-lg transition-all flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Create Purchase Order</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- 7. MODAL: INBOUND RECEIVING CONFIRMATION       -->
<!-- ============================================== -->
<div id="receiveModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden transform scale-95 transition-transform duration-300" id="receiveModalCard">
        <div class="p-6 text-center space-y-4">
            <div class="w-16 h-16 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto shadow-inner">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            </div>
            <div>
                <h3 class="text-lg font-black text-slate-900">Receive Purchase Order</h3>
                <p class="text-xs text-slate-500 mt-1">
                    Confirm receipt of items for Purchase Order <span id="receivePONumberText" class="font-bold font-mono text-[#0091ea]">#PO</span>
                </p>
            </div>

            <!-- Auto-increment Stock Toggle -->
            <div class="bg-slate-50 rounded-2xl p-4 border border-slate-200 text-left space-y-2">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" id="autoUpdateStockCheck" checked class="mt-0.5 rounded text-[#0091ea] focus:ring-[#0091ea] w-4 h-4">
                    <div>
                        <span class="text-xs font-bold text-slate-800 block">Update Warehouse Inventory</span>
                        <span class="text-[11px] text-slate-400">Automatically add ordered quantities to inventory stock.</span>
                    </div>
                </label>
            </div>

            <input type="hidden" id="receivePOId" value="">

            <div class="flex items-center justify-center gap-3 pt-2">
                <button onclick="closeReceiveModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors">
                    Cancel
                </button>
                <button onclick="confirmReceivePO()" id="confirmReceiveBtn" class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md transition-all flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Confirm Receipt</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 8. MODAL: FORMAL PRINTABLE PURCHASE ORDER      -->
<!-- ============================================== -->
<div id="printModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-4xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Print Modal Header / Toolbar -->
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between shrink-0 no-print">
            <div class="flex items-center gap-2">
                <span class="w-8 h-8 rounded-xl bg-purple-600 text-white flex items-center justify-center font-bold text-xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                </span>
                <div>
                    <h3 class="text-sm font-black">Purchase Order Preview</h3>
                    <span class="text-xs text-slate-400" id="printHeaderPONumber">PO Preview</span>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="triggerPrint()" class="px-4 py-2 bg-gradient-to-r from-[#0091ea] to-[#007bbd] hover:from-[#0081d4] hover:to-[#006ca6] text-white text-xs font-bold rounded-xl shadow-md transition-all flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print / Save PDF</span>
                </button>
                <button onclick="closePrintModal()" class="p-2 text-slate-400 hover:text-white rounded-xl transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Printable Document Body -->
        <div id="printDocumentArea" class="p-8 sm:p-12 space-y-8 bg-white text-slate-800 flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start gap-6 border-b border-slate-200 pb-8">
                <div>
                    <div class="flex items-center gap-2.5">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-[#0091ea] to-emerald-500 text-white flex items-center justify-center font-black text-lg">
                            A
                        </div>
                        <div>
                            <h2 class="text-xl font-black text-slate-900 tracking-tight">ANANEO ENERGY SOLUTIONS</h2>
                            <p class="text-xs text-slate-500 font-semibold">Solar Energy Solutions & EPC Services</p>
                        </div>
                    </div>
                    <div class="text-xs text-slate-500 mt-3 space-y-0.5">
                        <p>Central Warehouse & Office</p>
                        <p>Metro Manila, Philippines • TIN: 009-842-192-000</p>
                        <p>Contact: logistics@ananeohub.com • (+63) 917-000-0000</p>
                    </div>
                </div>

                <div class="sm:text-right">
                    <span class="px-3 py-1 rounded-md bg-blue-50 text-[#0091ea] text-xs font-black uppercase tracking-wider border border-blue-100">
                        PURCHASE ORDER
                    </span>
                    <h3 id="printPONumber" class="text-2xl font-black text-slate-900 font-mono mt-2">PO-000000-00</h3>
                    <div class="text-xs text-slate-500 mt-2 space-y-1">
                        <p><span class="text-slate-400">Order Date:</span> <strong id="printDate" class="text-slate-800">Date</strong></p>
                        <p><span class="text-slate-400">Delivery Date:</span> <strong id="printETA" class="text-slate-800">ETA</strong></p>
                        <p><span class="text-slate-400">Payment Terms:</span> <strong id="printTerms" class="text-slate-800">Net 30</strong></p>
                    </div>
                </div>
            </div>

            <!-- Vendor & Consignee Address Blocks -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
                <!-- Vendor Box -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1.5">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Supplier</span>
                    <h4 id="printVendorName" class="text-sm font-black text-slate-900">Supplier Name</h4>
                    <p id="printVendorCategory" class="text-slate-500 font-semibold">Solar PV Modules</p>
                    <p id="printVendorAddress" class="text-slate-500">Address line</p>
                    <p id="printVendorContact" class="text-slate-600">Contact Person • Phone</p>
                </div>

                <!-- Consignee / Ship-To Box -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1.5">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Ship To</span>
                    <h4 class="text-sm font-black text-slate-900">ANANEO Hub Central Warehouse</h4>
                    <p class="text-slate-500">Warehouse Receiving</p>
                    <p class="text-slate-500">Metro Manila, Philippines</p>
                    <p id="printCarrierLine" class="text-slate-600">Carrier: Direct Factory Freight</p>
                </div>
            </div>

            <!-- Itemized Table -->
            <div>
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-100 text-slate-600 font-bold uppercase text-[10px] border-b border-slate-200">
                            <th class="px-4 py-3">#</th>
                            <th class="px-4 py-3">Description</th>
                            <th class="px-4 py-3">SKU</th>
                            <th class="px-4 py-3 text-center">Qty</th>
                            <th class="px-4 py-3 text-right">Unit Cost (₱)</th>
                            <th class="px-4 py-3 text-right">Total (₱)</th>
                        </tr>
                    </thead>
                    <tbody id="printItemsTableBody" class="divide-y divide-slate-200">
                        <!-- Populated by JS -->
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-300">
                            <td colspan="5" class="px-4 py-3 text-right font-bold text-slate-600 uppercase">Subtotal:</td>
                            <td class="px-4 py-3 text-right font-black font-mono text-slate-900" id="printSubtotal">₱0.00</td>
                        </tr>
                        <tr>
                            <td colspan="5" class="px-4 py-2 text-right text-xs text-slate-500">Freight & Handling:</td>
                            <td class="px-4 py-2 text-right font-bold font-mono text-slate-700">INCLUDED</td>
                        </tr>
                        <tr class="bg-slate-50">
                            <td colspan="5" class="px-4 py-4 text-right font-black text-slate-900 text-sm uppercase">Grand Total (PHP):</td>
                            <td class="px-4 py-4 text-right font-black font-mono text-slate-900 text-base" id="printGrandTotal">₱0.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Terms & Instructions -->
            <div class="text-[11px] text-slate-500 space-y-2 border-t border-slate-200 pt-6">
                <h5 class="font-bold text-slate-700 uppercase text-[10px]">Terms & Conditions:</h5>
                <ol class="list-decimal pl-4 space-y-1">
                    <li>All equipment supplied under this PO must adhere to specified manufacturer warranties and standards.</li>
                    <li>Delivery must include packing slip, itemized serial numbers, and relevant documentation.</li>
                    <li>Goods are subject to physical inspection and verification upon receipt before final payment settlement.</li>
                </ol>
            </div>

            <!-- Signature Lines -->
            <div class="grid grid-cols-2 gap-12 pt-8 text-xs border-t border-slate-200">
                <div>
                    <div class="border-b border-slate-300 h-12"></div>
                    <p class="font-bold text-slate-800 mt-2">Authorized By</p>
                    <p class="text-slate-400 text-[10px]">Ananeo Energy Solutions</p>
                </div>
                <div>
                    <div class="border-b border-slate-300 h-12"></div>
                    <p class="font-bold text-slate-800 mt-2">Received & Acknowledged By</p>
                    <p class="text-slate-400 text-[10px]">Supplier Representative</p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    body * { visibility: hidden; }
    #printDocumentArea, #printDocumentArea * { visibility: visible; }
    #printDocumentArea {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        margin: 0;
        padding: 20px;
        background: white !important;
    }
    .no-print { display: none !important; }
}
</style>

<!-- Pass inventory catalog and suppliers to JS for instant reactivity -->
<script>
    const inventoryCatalog = <?php echo json_encode($inventoryList); ?>;
    const suppliersCatalog = <?php echo json_encode($suppliersList); ?>;
    let currentInspectorPOId = null;

    // --- PAGINATION & FILTER LOGIC ---
    let currentStatusTab = 'all';
    let currentPage = 1;
    const rowsPerPage = 10;

    function setStatusTab(tab) {
        currentStatusTab = tab;
        document.querySelectorAll('.status-tab-btn').forEach(btn => {
            btn.classList.remove('bg-[#0091ea]', 'text-white', 'shadow-xs');
            btn.classList.add('text-slate-600', 'hover:text-slate-900', 'hover:bg-slate-100');
        });
        const activeBtn = document.getElementById('tabBtn-' + tab);
        if (activeBtn) {
            activeBtn.classList.add('bg-[#0091ea]', 'text-white', 'shadow-xs');
            activeBtn.classList.remove('text-slate-600', 'hover:text-slate-900', 'hover:bg-slate-100');
        }
        currentPage = 1;
        applyFilters();
    }

    function applyFilters() {
        const searchTerm = document.getElementById('orderSearchInput').value.toLowerCase().trim();
        const supplierTerm = document.getElementById('supplierFilterSelect').value.toLowerCase().trim();
        const carrierTerm = document.getElementById('carrierFilterSelect').value.toLowerCase().trim();

        const allRows = Array.from(document.querySelectorAll('#poTableBody .po-row'));
        
        const filteredRows = allRows.filter(row => {
            const status = row.getAttribute('data-status') || '';
            const supplier = (row.getAttribute('data-supplier') || '').toLowerCase();
            const carrier = (row.getAttribute('data-carrier') || '').toLowerCase();
            const text = row.innerText.toLowerCase();

            // Status filter
            if (currentStatusTab !== 'all' && status !== currentStatusTab) {
                return false;
            }
            // Supplier filter
            if (supplierTerm && !supplier.includes(supplierTerm)) {
                return false;
            }
            // Carrier filter
            if (carrierTerm && !carrier.includes(carrierTerm)) {
                return false;
            }
            // Search text
            if (searchTerm && !text.includes(searchTerm)) {
                return false;
            }

            return true;
        });

        const totalEntries = filteredRows.length;
        const totalPages = Math.ceil(totalEntries / rowsPerPage);

        if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const startIndex = (currentPage - 1) * rowsPerPage;
        const endIndex = Math.min(startIndex + rowsPerPage, totalEntries);

        allRows.forEach(r => r.style.display = 'none');
        filteredRows.slice(startIndex, endIndex).forEach(r => r.style.display = '');

        // Results row toggle
        const noResults = document.getElementById('noResultsFilterRow');
        if (noResults) {
            noResults.classList.toggle('hidden', totalEntries > 0 || allRows.length === 0);
        }

        // Pagination info
        document.getElementById('pagStart').textContent = totalEntries === 0 ? 0 : startIndex + 1;
        document.getElementById('pagEnd').textContent = endIndex;
        document.getElementById('pagTotal').textContent = totalEntries;

        document.getElementById('pagPrevBtn').disabled = (currentPage === 1);
        document.getElementById('pagNextBtn').disabled = (currentPage === totalPages || totalPages === 0);

        renderPaginationNumbers(totalPages);
    }

    function renderPaginationNumbers(totalPages) {
        const container = document.getElementById('pagNumbers');
        container.innerHTML = '';
        if (totalPages <= 1) return;

        let startPage = Math.max(1, currentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.className = `w-7 h-7 rounded-lg font-bold text-xs transition-colors ${
                i === currentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => { currentPage = i; applyFilters(); };
            container.appendChild(btn);
        }
    }

    function changePage(direction) {
        currentPage += direction;
        applyFilters();
    }

    function resetFilters() {
        document.getElementById('orderSearchInput').value = '';
        document.getElementById('supplierFilterSelect').value = '';
        document.getElementById('carrierFilterSelect').value = '';
        setStatusTab('all');
    }

    // Event listeners
    document.getElementById('orderSearchInput').addEventListener('input', () => { currentPage = 1; applyFilters(); });
    document.getElementById('supplierFilterSelect').addEventListener('change', () => { currentPage = 1; applyFilters(); });
    document.getElementById('carrierFilterSelect').addEventListener('change', () => { currentPage = 1; applyFilters(); });

    // ==========================================
    // SLIDE-OVER PO INSPECTOR
    // ==========================================
    function inspectPO(id) {
        currentInspectorPOId = id;
        const backdrop = document.getElementById('inspectorBackdrop');
        const drawer = document.getElementById('inspectorDrawer');

        backdrop.classList.remove('hidden');
        setTimeout(() => backdrop.classList.remove('opacity-0'), 10);
        drawer.classList.remove('translate-x-full');

        // Fetch order details via API
        fetch(`api/manage_po.php?action=get_po_details&id=${id}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const po = data.po;
                const items = data.items || [];

                document.getElementById('drawerPONumber').textContent = po.po_number;
                document.getElementById('drawerDateCreated').textContent = 'Created ' + new Date(po.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                
                // Status badge
                const statusBadge = document.getElementById('drawerStatusBadge');
                statusBadge.textContent = po.status;
                if (po.status === 'Received') {
                    statusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200';
                } else if (po.status === 'Cancelled') {
                    statusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200';
                } else {
                    statusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200';
                }

                // Vendor
                document.getElementById('drawerSupplierName').textContent = po.supplier_name || 'Vendor';
                document.getElementById('drawerSupplierCategory').textContent = po.supplier_category || 'Solar PV Hardware';
                document.getElementById('drawerSupplierTier').textContent = po.tier_status || 'Tier-1 BNEF';
                document.getElementById('drawerContactPerson').textContent = po.contact_person || '—';
                document.getElementById('drawerContactPhone').textContent = po.supplier_phone || '—';
                document.getElementById('drawerContactEmail').textContent = po.supplier_email || '—';

                // Logistics
                document.getElementById('drawerCarrier').textContent = po.shipping_carrier || 'Direct Factory Freight';
                document.getElementById('drawerTracking').textContent = po.tracking_number ? `#${po.tracking_number}` : 'N/A';
                document.getElementById('drawerETA').textContent = po.delivery_eta ? new Date(po.delivery_eta).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'Standard Lead';
                document.getElementById('drawerPaymentTerms').textContent = po.payment_terms || 'Net 30';
                
                const recBox = document.getElementById('drawerReceivedDateBox');
                if (po.status === 'Received' && po.received_at) {
                    recBox.classList.remove('hidden');
                    document.getElementById('drawerReceivedDate').textContent = new Date(po.received_at).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
                } else {
                    recBox.classList.add('hidden');
                }

                // Items
                document.getElementById('drawerItemCountBadge').textContent = `${items.length} Line Items`;
                const tbody = document.getElementById('drawerItemsTableBody');
                tbody.innerHTML = '';
                items.forEach(it => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50 transition-colors';
                    tr.innerHTML = `
                        <td class="px-3 py-2.5">
                            <span class="font-bold text-slate-800 block">${it.item_name}</span>
                            <span class="text-[10px] text-slate-400 font-mono">${it.sku || it.barcode || 'SKU'}</span>
                        </td>
                        <td class="px-3 py-2.5 text-center font-bold text-slate-700">${it.quantity}</td>
                        <td class="px-3 py-2.5 text-right font-mono text-slate-600">₱${parseFloat(it.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                        <td class="px-3 py-2.5 text-right font-mono font-bold text-slate-900">₱${parseFloat(it.total_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                    `;
                    tbody.appendChild(tr);
                });

                // Notes
                document.getElementById('drawerNotes').textContent = po.notes || 'No special handling instructions.';

                // Grand total
                document.getElementById('drawerGrandTotal').textContent = `₱${parseFloat(po.total_amount).toLocaleString('en-US', {minimumFractionDigits: 2})}`;

                // Action buttons in footer
                const actionsContainer = document.getElementById('drawerActionButtons');
                actionsContainer.innerHTML = '';
                if (po.status === 'Pending') {
                    actionsContainer.innerHTML = `
                        <button onclick="promptCancelPO(${po.id}, '${po.po_number}')" class="px-3.5 py-2 rounded-xl text-red-600 hover:bg-red-50 font-bold text-xs transition-colors">
                            Void Order
                        </button>
                        <button onclick="promptReceivePO(${po.id}, '${po.po_number}')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Receive Order
                        </button>
                    `;
                }
            }
        });
    }

    function closeInspector() {
        const backdrop = document.getElementById('inspectorBackdrop');
        const drawer = document.getElementById('inspectorDrawer');

        drawer.classList.add('translate-x-full');
        backdrop.classList.add('opacity-0');
        setTimeout(() => backdrop.classList.add('hidden'), 300);
        currentInspectorPOId = null;
    }

    function printFromDrawer() {
        if (currentInspectorPOId) {
            printPOModal(currentInspectorPOId);
        }
    }

    // ==========================================
    // MODAL: CREATE PURCHASE ORDER
    // ==========================================
    let lineItemRowCount = 0;

    function openCreatePOModal() {
        const modal = document.getElementById('createPOModal');
        const card = document.getElementById('createPOModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);

        // Prepopulate first row if empty
        const container = document.getElementById('poLineItemsContainer');
        if (container.children.length === 0) {
            addPOLineItemRow();
        }
    }

    function closeCreatePOModal() {
        const modal = document.getElementById('createPOModal');
        const card = document.getElementById('createPOModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function onSupplierChange() {
        const select = document.getElementById('poFormSupplier');
        const selectedOption = select.options[select.selectedIndex];
        if (!selectedOption || !selectedOption.value) return;

        const terms = selectedOption.getAttribute('data-terms');
        if (terms) {
            document.getElementById('poFormTerms').value = terms;
        }

        // Re-render item dropdowns in rows with this supplier's catalog prioritized
        const supplierId = parseInt(selectedOption.value);
        updateItemDropdownOptions(supplierId);
    }

    function addPOLineItemRow() {
        lineItemRowCount++;
        const rowId = `manifest-item-row-${lineItemRowCount}`;
        const container = document.getElementById('poLineItemsContainer');
        const supplierId = parseInt(document.getElementById('poFormSupplier').value) || 0;

        const tr = document.createElement('tr');
        tr.id = rowId;
        tr.className = 'py-2 manifest-line-row';
        tr.innerHTML = `
            <td class="py-2 pr-2">
                <select class="item-select w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-medium text-slate-800 outline-none focus:ring-1 focus:ring-[#0091ea]" onchange="onRowItemSelect(this)">
                    <option value="">Select item or custom...</option>
                    ${buildItemOptionsHTML(supplierId)}
                </select>
                <input type="text" class="custom-item-name hidden mt-1 w-full px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-xs" placeholder="Enter custom item description...">
            </td>
            <td class="py-2 px-1 text-center">
                <input type="number" min="1" value="1" class="item-qty w-16 text-center px-2 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-800 outline-none" oninput="computeFormTotal()">
            </td>
            <td class="py-2 px-1 text-right">
                <input type="number" step="0.01" min="0" value="0.00" class="item-cost w-24 text-right px-2 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 outline-none" oninput="computeFormTotal()">
            </td>
            <td class="py-2 px-1 text-right font-mono font-bold text-slate-800 item-subtotal text-xs">
                ₱0.00
            </td>
            <td class="py-2 pl-1 text-center">
                <button type="button" onclick="removeLineItemRow(this)" class="p-1 text-slate-400 hover:text-red-500 rounded-md transition-colors" title="Delete Row">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </td>
        `;
        container.appendChild(tr);
        computeFormTotal();
    }

    function removeLineItemRow(btnOrId) {
        let row = null;
        if (typeof btnOrId === 'string') {
            row = document.getElementById(btnOrId);
        } else if (btnOrId && btnOrId.closest) {
            row = btnOrId.closest('tr');
        }
        if (row) {
            row.remove();
            computeFormTotal();
        }
    }

    function buildItemOptionsHTML(supplierId) {
        let html = '<option value="__custom__">+ Custom / Non-Catalog Item</option>';
        html += '<optgroup label="Inventory Items">';
        inventoryCatalog.forEach(it => {
            const isMatch = supplierId > 0 && it.supplier_id == supplierId;
            html += `<option value="${it.id}" data-name="${it.item_name}" data-cost="${it.cost}" data-sku="${it.barcode || ''}" ${isMatch ? 'class="font-bold text-[#0091ea]"' : ''}>
                ${it.item_name} (Cost: ₱${parseFloat(it.cost).toLocaleString()})
            </option>`;
        });
        html += '</optgroup>';
        return html;
    }

    function updateItemDropdownOptions(supplierId) {
        document.querySelectorAll('#poLineItemsContainer .item-select').forEach(sel => {
            const curVal = sel.value;
            sel.innerHTML = `<option value="">Select item or custom...</option>` + buildItemOptionsHTML(supplierId);
            sel.value = curVal;
        });
    }

    function onRowItemSelect(target) {
        const row = typeof target === 'string' ? document.getElementById(target) : target.closest('tr');
        if (!row) return;

        const sel = row.querySelector('.item-select');
        const customInput = row.querySelector('.custom-item-name');
        const costInput = row.querySelector('.item-cost');
        const selectedOpt = sel.options[sel.selectedIndex];

        if (sel.value === '__custom__') {
            customInput.classList.remove('hidden');
            customInput.focus();
        } else {
            customInput.classList.add('hidden');
            if (selectedOpt && selectedOpt.getAttribute('data-cost')) {
                costInput.value = parseFloat(selectedOpt.getAttribute('data-cost')).toFixed(2);
            }
        }
        computeFormTotal();
    }

    function computeFormTotal() {
        let grandTotal = 0.0;
        document.querySelectorAll('#poLineItemsContainer tr').forEach(row => {
            const qty = parseFloat(row.querySelector('.item-qty').value) || 0;
            const cost = parseFloat(row.querySelector('.item-cost').value) || 0;
            const subtotal = qty * cost;
            grandTotal += subtotal;

            const subtotalEl = row.querySelector('.item-subtotal');
            if (subtotalEl) {
                subtotalEl.textContent = `₱${subtotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
            }
        });

        document.getElementById('formComputedTotal').textContent = `₱${grandTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        document.getElementById('formHiddenTotal').value = grandTotal.toFixed(2);
    }

    // Submit Create PO Form
    document.getElementById('createPOForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('createPOSubmitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<span>Issuing Order...</span>';
        submitBtn.disabled = true;

        // Gather line items
        const items = [];
        document.querySelectorAll('#poLineItemsContainer tr').forEach(row => {
            const sel = row.querySelector('.item-select');
            const customInput = row.querySelector('.custom-item-name');
            const qty = parseInt(row.querySelector('.item-qty').value) || 1;
            const unitCost = parseFloat(row.querySelector('.item-cost').value) || 0;

            let itemName = '';
            let itemId = 0;
            let sku = '';

            if (sel.value === '__custom__') {
                itemName = customInput.value.trim() || 'Custom Solar Equipment';
            } else if (sel.value) {
                itemId = parseInt(sel.value);
                const opt = sel.options[sel.selectedIndex];
                itemName = opt.getAttribute('data-name') || opt.text;
                sku = opt.getAttribute('data-sku') || '';
            }

            if (itemName) {
                items.push({
                    item_id: itemId,
                    item_name: itemName,
                    sku: sku,
                    quantity: qty,
                    unit_cost: unitCost,
                    total_cost: qty * unitCost
                });
            }
        });

        if (items.length === 0) {
            Toast.fire({ icon: 'warning', title: 'Please add at least one line item.' });
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
            return;
        }

        const formData = new FormData(this);
        formData.append('action', 'add_po_ajax');
        formData.append('items', JSON.stringify(items));

        fetch('api/manage_po.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeCreatePOModal();
                this.reset();
                document.getElementById('poLineItemsContainer').innerHTML = '';
                
                Toast.fire({ icon: 'success', title: data.message || 'Purchase Order Created Successfully' });

                // Refresh page after short delay to show updated data and live KPI valuations
                setTimeout(() => {
                    window.location.href = 'purchase_orders.php';
                }, 1000);
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to create PO' });
            }
        })
        .catch(err => {
            console.error(err);
            Toast.fire({ icon: 'error', title: 'Server communication error.' });
        })
        .finally(() => {
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        });
    });

    // ==========================================
    // INBOUND RECEIVING
    // ==========================================
    function promptReceivePO(id, poNumber) {
        document.getElementById('receivePOId').value = id;
        document.getElementById('receivePONumberText').textContent = `#${poNumber}`;

        const modal = document.getElementById('receiveModal');
        const card = document.getElementById('receiveModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeReceiveModal() {
        const modal = document.getElementById('receiveModal');
        const card = document.getElementById('receiveModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function confirmReceivePO() {
        const id = document.getElementById('receivePOId').value;
        const autoStock = document.getElementById('autoUpdateStockCheck').checked ? 1 : 0;
        const btn = document.getElementById('confirmReceiveBtn');
        const originalText = btn.innerHTML;
        btn.innerHTML = 'Receiving...';
        btn.disabled = true;

        const formData = new FormData();
        formData.append('action', 'receive_po_ajax');
        formData.append('po_id', id);
        formData.append('auto_update_stock', autoStock);

        fetch('api/manage_po.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeReceiveModal();
                closeInspector();
                Toast.fire({ icon: 'success', title: data.message || 'Order Marked as Received!' });
                setTimeout(() => window.location.reload(), 1200);
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to receive order' });
            }
        })
        .catch(err => {
            console.error(err);
            Toast.fire({ icon: 'error', title: 'Communication error' });
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }

    // ==========================================
    // CANCEL / VOID ORDER
    // ==========================================
    function promptCancelPO(id, poNumber) {
        Swal.fire({
            title: `Cancel Order #${poNumber}?`,
            text: "Are you sure you want to cancel this purchase order? Enter reason for cancellation:",
            input: 'text',
            inputPlaceholder: 'e.g. Out of stock / Project scope adjusted',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Yes, cancel order'
        }).then(result => {
            if (result.isConfirmed) {
                const reason = result.value || 'Cancelled by admin';
                const formData = new FormData();
                formData.append('action', 'cancel_po_ajax');
                formData.append('po_id', id);
                formData.append('reason', reason);

                fetch('api/manage_po.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        closeInspector();
                        Toast.fire({ icon: 'success', title: data.message });
                        setTimeout(() => window.location.reload(), 1000);
                    } else {
                        Toast.fire({ icon: 'error', title: data.message || 'Failed to cancel order' });
                    }
                });
            }
        });
    }

    // ==========================================
    // FORMAL PRINTABLE PURCHASE ORDER
    // ==========================================
    function printPOModal(id) {
        fetch(`api/manage_po.php?action=get_po_details&id=${id}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const po = data.po;
                const items = data.items || [];

                document.getElementById('printHeaderPONumber').textContent = po.po_number;
                document.getElementById('printPONumber').textContent = po.po_number;
                document.getElementById('printDate').textContent = new Date(po.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                document.getElementById('printETA').textContent = po.delivery_eta ? new Date(po.delivery_eta).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'Standard Lead Time';
                document.getElementById('printTerms').textContent = po.payment_terms || 'Net 30';

                // Vendor
                document.getElementById('printVendorName').textContent = po.supplier_name || 'Vendor';
                document.getElementById('printVendorCategory').textContent = po.supplier_category || 'Solar Equipment';
                document.getElementById('printVendorAddress').textContent = po.supplier_address || '—';
                const contacts = [po.contact_person, po.supplier_phone, po.supplier_email].filter(Boolean).join(' • ');
                document.getElementById('printVendorContact').textContent = contacts || '—';

                // Consignee
                document.getElementById('printCarrierLine').textContent = `Carrier: ${po.shipping_carrier || 'Direct Factory Freight'}${po.tracking_number ? ' • Tracking #' + po.tracking_number : ''}`;

                // Items table
                const tbody = document.getElementById('printItemsTableBody');
                tbody.innerHTML = '';
                let subtotal = 0;
                items.forEach((it, idx) => {
                    const rowTotal = parseFloat(it.total_cost);
                    subtotal += rowTotal;
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50';
                    tr.innerHTML = `
                        <td class="px-4 py-3 font-mono text-slate-400 font-bold">${idx + 1}</td>
                        <td class="px-4 py-3 font-bold text-slate-800">${it.item_name}</td>
                        <td class="px-4 py-3 font-mono text-slate-500">${it.sku || it.barcode || '—'}</td>
                        <td class="px-4 py-3 text-center font-bold text-slate-800">${it.quantity}</td>
                        <td class="px-4 py-3 text-right font-mono text-slate-700">₱${parseFloat(it.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                        <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">₱${rowTotal.toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                    `;
                    tbody.appendChild(tr);
                });

                document.getElementById('printSubtotal').textContent = `₱${subtotal.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                document.getElementById('printGrandTotal').textContent = `₱${parseFloat(po.total_amount).toLocaleString('en-US', {minimumFractionDigits: 2})}`;

                const modal = document.getElementById('printModal');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        });
    }

    function closePrintModal() {
        const modal = document.getElementById('printModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function triggerPrint() {
        window.print();
    }

    // ==========================================
    // EXPORT ORDERS CSV
    // ==========================================
    function exportOrdersCSV() {
        const rows = [["PO Reference", "Supplier", "Category", "Status", "Total Amount (PHP)", "Payment Terms", "Date Created", "Delivery ETA", "Date Received", "Carrier", "Tracking Number"]];
        
        document.querySelectorAll('#poTableBody .po-row').forEach(row => {
            const po = row.querySelector('.po-number, button[onclick^="inspectPO"]')?.innerText?.trim() || '';
            const supplier = row.getAttribute('data-supplier') || '';
            const status = row.getAttribute('data-status') || '';
            const amount = row.querySelector('.font-black.font-mono')?.innerText?.replace('₱', '')?.trim() || '';
            const carrier = row.getAttribute('data-carrier') || '';

            rows.push([
                `"${po}"`,
                `"${supplier}"`,
                `"Solar Equipment"`,
                `"${status}"`,
                `"${amount}"`,
                `"Net 30"`,
                `"${new Date().toLocaleDateString()}"`,
                `""`,
                `""`,
                `"${carrier}"`,
                `""`
            ]);
        });

        const csvContent = "data:text/csv;charset=utf-8," + rows.map(e => e.join(",")).join("\n");
        const encodedUri = encodeURI(csvContent);
        const link = document.createElement("a");
        link.setAttribute("href", encodedUri);
        link.setAttribute("download", `Ananeo_Purchase_Orders_${new Date().toISOString().slice(0,10)}.csv`);
        document.body.appendChild(link);
        link.click();
        link.remove();
        Toast.fire({ icon: 'success', title: 'Purchase orders exported to CSV' });
    }

    // Initialize table filters on load
    document.addEventListener('DOMContentLoaded', () => {
        applyFilters();

        // If preset supplier or prefill item exists in query string, auto-open modal and configure line item
        <?php if ($presetSupplierId > 0 || $prefillItemId > 0 || !empty($prefillCustomName)): ?>
            setTimeout(() => {
                openCreatePOModal();
                <?php if ($presetSupplierId > 0): ?>
                    const supSelect = document.getElementById('poFormSupplier');
                    if (supSelect) {
                        supSelect.value = "<?php echo $presetSupplierId; ?>";
                        onSupplierChange();
                    }
                <?php endif; ?>
                
                const firstRow = document.querySelector('#poLineItemsContainer tr');
                if (firstRow) {
                    const sel = firstRow.querySelector('.item-select');
                    const qty = firstRow.querySelector('.item-qty');
                    const cost = firstRow.querySelector('.item-cost');
                    const customInput = firstRow.querySelector('.custom-item-name');

                    <?php if ($prefillItemId > 0): ?>
                        if (sel) {
                            sel.value = "<?php echo $prefillItemId; ?>";
                            onRowItemSelect(sel);
                        }
                    <?php elseif (!empty($prefillCustomName)): ?>
                        if (sel) {
                            sel.value = '__custom__';
                            if (customInput) {
                                customInput.classList.remove('hidden');
                                customInput.value = <?php echo json_encode($prefillCustomName); ?>;
                            }
                            if (cost && <?php echo $prefillCost; ?> > 0) {
                                cost.value = "<?php echo number_format($prefillCost, 2, '.', ''); ?>";
                            }
                        }
                    <?php endif; ?>

                    if (qty) {
                        qty.value = "<?php echo $prefillQty; ?>";
                    }
                    computeFormTotal();
                }
            }, 300);
        <?php endif; ?>
    });
</script>

<?php require_once 'includes/footer.php'; ?>