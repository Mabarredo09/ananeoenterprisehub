<?php
// admin/stock_operations.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); exit;
}
require_once '../conn/conn.php';
$pageTitle = 'Stock Operations';

// 1. Fetch Inventory with Supplier Details
$inventory = $conn->query("
    SELECT i.*, s.name AS supplier_name 
    FROM inventory i 
    LEFT JOIN suppliers s ON i.supplier_id = s.id 
    ORDER BY i.quantity ASC, i.item_name ASC
");
$inventoryData = [];
$lowStockCount = 0;
$outOfStockCount = 0;
$totalUnits = 0;

if ($inventory) {
    while($row = $inventory->fetch_assoc()) {
        $qty = (int)$row['quantity'];
        $totalUnits += $qty;
        if ($qty <= 0) {
            $outOfStockCount++;
        } elseif ($qty <= 10) {
            $lowStockCount++;
        }
        
        $inventoryData[] = [
            'id'            => (int)$row['id'],
            'item_name'     => $row['item_name'],
            'image_path'    => $row['image_path'],
            'barcode'       => $row['barcode'] ?? '',
            'category'      => $row['category'] ?? 'Uncategorized',
            'supplier_id'   => $row['supplier_id'],
            'supplier_name' => $row['supplier_name'] ?? '—',
            'quantity'      => $qty,
            'cost'          => (float)($row['cost'] ?? 0),
            'unit_price'    => (float)($row['unit_price'] ?? 0)
        ];
    }
}

// 2. Fetch Categories for Filter
$categories = [];
$catRes = $conn->query("SELECT * FROM categories ORDER BY name ASC");
if ($catRes) {
    while($c = $catRes->fetch_assoc()) $categories[] = $c;
}

// 3. Compute Today's Inflow / Outflow Telemetry
$todayInflow = 0;
$todayOutflow = 0;
$todayLogsQuery = $conn->query("
    SELECT 
        COALESCE(SUM(CASE WHEN action_type IN ('Stock In', 'PO Received') THEN quantity ELSE 0 END), 0) AS total_in,
        COALESCE(SUM(CASE WHEN action_type = 'Stock Out' AND (is_voided = 0 OR is_voided IS NULL) THEN quantity ELSE 0 END), 0) AS total_out
    FROM inventory_history 
    WHERE DATE(created_at) = CURDATE()
");
if ($todayLogsQuery) {
    $tRow = $todayLogsQuery->fetch_assoc();
    $todayInflow = (int)$tRow['total_in'];
    $todayOutflow = (int)$tRow['total_out'];
}

// 4. Fetch Audit History (Last 200 records)
$historyQuery = $conn->query("
    SELECT h.*, i.item_name, i.barcode, i.category, i.image_path
    FROM inventory_history h 
    LEFT JOIN inventory i ON h.item_id = i.id 
    ORDER BY h.created_at DESC 
    LIMIT 200
");
$historyData = [];
if ($historyQuery) {
    while($h = $historyQuery->fetch_assoc()) {
        $historyData[] = [
            'id'          => (int)$h['id'],
            'item_id'     => (int)$h['item_id'],
            'item_name'   => $h['item_name'] ?? 'System / Deleted Item',
            'barcode'     => $h['barcode'] ?? '',
            'category'    => $h['category'] ?? 'General',
            'action_type' => $h['action_type'],
            'quantity'    => (int)$h['quantity'],
            'recipient'   => $h['recipient'] ?? '—',
            'remarks'     => $h['remarks'] ?? '',
            'is_voided'   => (int)($h['is_voided'] ?? 0),
            'created_at'  => $h['created_at']
        ];
    }
}

$totalSkus = count($inventoryData);
$healthyStockCount = max(0, $totalSkus - $lowStockCount - $outOfStockCount);

require_once 'includes/header.php';
?>

<style>
    .fade-in-up { animation: fadeInUp 0.3s ease-out; }
    @keyframes fadeInUp { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    .flash-green { animation: flashGreen 1.2s ease; }
    @keyframes flashGreen { 0% { background-color: #dcfce7; } 100% { background-color: transparent; } }
    .flash-red { animation: flashRed 1.2s ease; }
    @keyframes flashRed { 0% { background-color: #fee2e2; } 100% { background-color: transparent; } }
    .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: #f8fafc; border-radius: 8px; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>

<!-- ============================================== -->
<!-- 1. PAGE TITLE & ACTION TOOLBAR                 -->
<!-- ============================================== -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
    <div>
        <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
            <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                Dashboard
            </a>
            <span>/</span>
            <span class="text-slate-500">Supply</span>
            <span>/</span>
            <span class="text-[#00c853] font-black uppercase tracking-wider">Stock Operations</span>
        </div>
        <div class="flex items-center gap-3">
            <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Stock Operations</h1>
            <span class="px-2.5 py-0.5 rounded-xl bg-emerald-50 text-[#00c853] text-xs font-extrabold border border-emerald-200 flex items-center gap-1.5 shadow-xs">
                <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                Live Operations
            </span>
        </div>
        <p class="text-slate-500 text-xs sm:text-sm mt-1">
            Record inventory receipts, field dispatches, stock adjustments, and track movement history.
        </p>
    </div>

    <!-- Top Action Buttons -->
    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
        <!-- Back to Inventory Catalog -->
        <a href="inventory.php" class="inline-flex items-center px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-sm hover:border-slate-300 btn-press">
            <svg class="w-4 h-4 mr-2 text-[#0091ea] icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
            Equipment Stock
        </a>
        
        <!-- Open Rapid Barcode Scanner Modal -->
        <button onclick="openScannerModal()" class="inline-flex items-center px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition-all shadow-md hover:shadow-lg flex items-center gap-2 btn-press">
            <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
            <span>Scan Barcode</span>
            <kbd class="hidden sm:inline-block px-1.5 py-0.2 text-[10px] font-mono bg-white/20 text-white rounded">B</kbd>
        </button>

        <!-- Export Audit CSV -->
        <button onclick="exportHistoryCSV()" class="inline-flex items-center px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-sm hover:border-slate-300 btn-press" title="Export Audit Log to CSV">
            <svg class="w-4 h-4 text-slate-500 mr-1.5 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
            Export Log
        </button>
    </div>
</div>

<!-- ============================================== -->
<!-- 2. TELEMETRY METRIC CARDS                      -->
<!-- ============================================== -->
<div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl mb-6"><div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
    
    <!-- CARD 1: Total Stock Units -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Total Stock</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <h3 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono tabular-nums" id="telemetryTotalUnits"><?php echo number_format($totalUnits); ?></h3>
                    <span class="text-xs font-bold text-slate-500">Units</span>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs text-slate-500 font-semibold">
                    <span class="craft-badge-blue font-mono font-bold text-[10px] tabular-nums">
                        <?php echo number_format($totalSkus); ?> Tracked SKUs
                    </span>
                    <span class="text-[11px] text-slate-400">Total Items</span>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center shrink-0 group-hover:bg-[#0091ea] group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
            </div>
        </div>
    </div>

    <!-- CARD 2: Today's Receipts (Stock In) -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Stock In (Today)</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <h3 class="text-2xl sm:text-3xl font-black text-emerald-600 tracking-tight font-mono tabular-nums" id="telemetryTodayIn">+<?php echo number_format($todayInflow); ?></h3>
                    <span class="text-xs font-bold text-emerald-600">Units</span>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs text-emerald-700 font-bold">
                    <span class="craft-badge-emerald font-mono font-bold text-[10px] flex items-center gap-1">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v1m8-8H4" /></svg>
                        Inflow
                    </span>
                    <span class="text-[11px] text-slate-400 font-medium">Received today</span>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center shrink-0 group-hover:bg-[#00c853] group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12" /></svg>
            </div>
        </div>
    </div>

    <!-- CARD 3: Today's Dispatches (Stock Out) -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Stock Out (Today)</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <h3 class="text-2xl sm:text-3xl font-black text-rose-600 tracking-tight font-mono tabular-nums" id="telemetryTodayOut">-<?php echo number_format($todayOutflow); ?></h3>
                    <span class="text-xs font-bold text-rose-500">Units</span>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs text-rose-700 font-bold">
                    <span class="craft-badge-rose font-mono font-bold text-[10px] flex items-center gap-1">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M20 12H4" /></svg>
                        Outflow
                    </span>
                    <span class="text-[11px] text-slate-400 font-medium">Dispatched today</span>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 group-hover:bg-rose-600 group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6" /></svg>
            </div>
        </div>
    </div>

    <!-- CARD 4: Stock Health Alerts -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Stock Health Alerts</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <?php if($lowStockCount + $outOfStockCount > 0): ?>
                        <h3 class="text-2xl sm:text-3xl font-black text-rose-600 tracking-tight font-mono tabular-nums"><?php echo $lowStockCount + $outOfStockCount; ?></h3>
                        <span class="text-xs font-bold text-rose-500">Alerts</span>
                    <?php else: ?>
                        <h3 class="text-2xl sm:text-3xl font-black text-emerald-600 tracking-tight font-mono tabular-nums">100%</h3>
                        <span class="text-xs font-bold text-emerald-600">Healthy</span>
                    <?php endif; ?>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs font-bold">
                    <?php if($lowStockCount + $outOfStockCount > 0): ?>
                        <button onclick="setOperationsHealthFilter('low')" class="btn-press craft-badge-rose hover:bg-rose-100 transition-colors cursor-pointer text-[10px]">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-ping"></span>
                            <?php echo $outOfStockCount; ?> Out of stock &bull; <?php echo $lowStockCount; ?> Low stock
                        </button>
                    <?php else: ?>
                        <span class="craft-badge-emerald text-[10px]">
                            ✓ All items stocked
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl <?php echo ($lowStockCount + $outOfStockCount > 0) ? 'bg-rose-50 text-rose-600 group-hover:bg-rose-600' : 'bg-emerald-50 text-[#00c853] group-hover:bg-[#00c853]'; ?> flex items-center justify-center shrink-0 group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
            </div>
        </div>
    </div>

</div>

<!-- ============================================== -->
</div>
<!-- 3. DUAL-TAB NAVIGATION SEGMENT                  -->
<!-- ============================================== -->
<div class="flex items-center justify-between gap-3 mb-6">
    <div class="flex items-center bg-slate-200/80 p-1 rounded-2xl border border-slate-200 text-xs overflow-x-auto custom-scrollbar">
        <button onclick="switchTab('operations')" id="tab-operations" class="btn-press tab-btn px-5 py-2.5 rounded-xl font-black transition-all bg-white text-slate-900 shadow-sm whitespace-nowrap flex items-center gap-2">
            <span>Stock Adjustments</span>
            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-mono font-extrabold" id="opTabBadge"><?php echo $totalSkus; ?></span>
        </button>
        <button onclick="switchTab('history')" id="tab-history" class="btn-press tab-btn px-5 py-2.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-2">
            <span>Movement History</span>
            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-mono font-extrabold" id="histTabBadge"><?php echo count($historyData); ?></span>
        </button>
    </div>

    <!-- Quick Barcode Field for Handheld Scanners -->
    <div class="hidden lg:flex items-center gap-2 bg-white px-4 py-2 rounded-2xl border border-slate-200/90 shadow-soft-xs">
        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
        <input type="text" id="quickScannerInput" placeholder="Scan barcode & press Enter..." class="w-56 text-xs outline-none font-mono font-semibold text-slate-700 placeholder:text-slate-400 placeholder:font-sans">
        <kbd class="px-1.5 py-0.5 text-[9px] font-mono font-bold bg-slate-100 text-slate-400 rounded border border-slate-200">↵</kbd>
    </div>
</div>

<!-- ============================================== -->
<!-- TAB 1: LIVE OPERATIONS TAB CONTENT             -->
<!-- ============================================== -->
<div id="content-operations" class="tab-content block">
    
    <!-- Filter & Search Toolbar -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl p-4 sm:p-5 mb-6">
        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            
            <!-- Omni-Search Field -->
            <div class="relative flex-1 max-w-md">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </span>
                <input type="text" id="searchInput" placeholder="Search item name, barcode, supplier, or category..." class="w-full pl-10 pr-16 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-[#00c853]/30 focus:border-[#00c853] focus:bg-white outline-none font-medium text-slate-800 transition-all placeholder:text-slate-400">
                <div class="absolute inset-y-0 right-0 flex items-center pr-3 gap-1">
                    <button id="clearSearchBtn" onclick="clearOpSearch()" class="text-slate-400 hover:text-slate-600 hidden p-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                    <kbd class="hidden sm:inline-block px-1.5 py-0.5 text-[10px] font-mono font-bold text-slate-400 bg-slate-100 border border-slate-200 rounded-md shadow-xs">/</kbd>
                </div>
            </div>

            <!-- Health Filter Segmented Tabs -->
            <div class="flex items-center bg-slate-100/90 p-1 rounded-2xl border border-slate-200 overflow-x-auto custom-scrollbar shrink-0 text-xs">
                <button onclick="setOperationsHealthFilter('ALL')" id="op-health-ALL" class="btn-press op-health-tab px-3 py-1.5 rounded-xl font-black transition-all bg-white text-slate-900 shadow-sm whitespace-nowrap">
                    All (<?php echo $totalSkus; ?>)
                </button>
                <button onclick="setOperationsHealthFilter('healthy')" id="op-health-healthy" class="btn-press op-health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                    Healthy (<?php echo $healthyStockCount; ?>)
                </button>
                <button onclick="setOperationsHealthFilter('low')" id="op-health-low" class="btn-press op-health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                    Low Stock (<?php echo $lowStockCount; ?>)
                </button>
                <button onclick="setOperationsHealthFilter('oos')" id="op-health-oos" class="btn-press op-health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    Out of Stock (<?php echo $outOfStockCount; ?>)
                </button>
            </div>

            <!-- Category & Sort Dropdowns -->
            <div class="flex items-center gap-2">
                <select id="opCategoryFilter" onchange="applyOpFilters()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-[#00c853]/30 focus:border-[#00c853] outline-none cursor-pointer">
                    <option value="ALL">📦 All Categories</option>
                    <?php foreach($categories as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['name']); ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="opSortSelect" onchange="applyOpFilters()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-[#00c853]/30 focus:border-[#00c853] outline-none cursor-pointer">
                    <option value="qty_asc">Stock: Lowest First</option>
                    <option value="qty_desc">Stock: Highest First</option>
                    <option value="name_asc">Name: A to Z</option>
                    <option value="name_desc">Name: Z to A</option>
                </select>

                <button id="resetOpFiltersPill" onclick="resetOpFilters()" class="btn-press hidden px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-xl text-xs font-bold transition-all border border-rose-200">
                    ✕ Reset
                </button>
            </div>

        </div>
    </div>

    <!-- Live Stock Adjustments Table -->
    <!-- MOBILE TOP QUICK PAGER (< 640px) -->
    <div class="sm:hidden flex items-center justify-between px-4 py-2.5 bg-white border border-slate-200/90 rounded-2xl shadow-soft-xs mb-4 text-xs">
        <div class="text-slate-500 font-medium">
            Page <span id="mobileOpCurPage" class="font-bold text-slate-900">1</span> of <span id="mobileOpTotalPages" class="font-bold text-slate-900">1</span>
            (<span id="mobileOpTotalCount" class="font-mono font-bold text-slate-800">0</span> items)
        </div>
        <div class="flex items-center gap-1">
            <button id="mobileOpPrevBtn" onclick="changeOpPage(-1)" class="btn-press px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-slate-700 text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed">
                &larr; Prev
            </button>
            <button id="mobileOpNextBtn" onclick="changeOpPage(1)" class="btn-press px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-slate-700 text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed">
                Next &rarr;
            </button>
        </div>
    </div>

    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl mb-6">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-max">
                <thead>
                    <tr class="bg-slate-50/90 text-slate-500 text-[11px] uppercase tracking-wider border-b border-slate-200 font-extrabold">
                        <th class="px-5 py-4 w-16">Item</th>
                        <th class="px-5 py-4">Description</th>
                        <th class="px-5 py-4">Barcode</th>
                        <th class="px-5 py-4">Category</th>
                        <th class="px-5 py-4 text-center">Stock Level</th>
                        <th class="px-5 py-4 text-center w-60">Quick Adjust</th>
                    </tr>
                </thead>
                <tbody id="inventoryTableBody" class="text-xs divide-y divide-slate-100 text-slate-700">
                    <!-- Injected dynamically via JS -->
                </tbody>
            </table>
        </div>

        <!-- Empty State -->
        <div id="noResultsBlock" class="hidden py-16 text-center">
            <div class="w-16 h-16 mx-auto mb-3 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </div>
            <h4 class="text-sm font-extrabold text-slate-800">No items found</h4>
            <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">No inventory items match your current filter or search criteria.</p>
            <button onclick="resetOpFilters()" class="mt-4 px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition-all shadow-md">
                Reset Filters
            </button>
        </div>

        <!-- Operations Pagination -->
        <div class="px-6 py-4 border-t border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="opStart" class="font-bold text-slate-900">0</span> to <span id="opEnd" class="font-bold text-slate-900">0</span> of <span id="opTotal" class="font-bold text-slate-900">0</span> items
            </div>
            <div class="flex items-center gap-1.5">
                <button id="opPrevBtn" onclick="changeOpPage(-1)" class="px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">
                    &larr; Prev
                </button>
                <div id="opPageNumbers" class="flex gap-1"></div>
                <button id="opNextBtn" onclick="changeOpPage(1)" class="px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">
                    Next &rarr;
                </button>
            </div>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- TAB 2: AUDIT MOVEMENT HISTORY CONTENT          -->
<!-- ============================================== -->
<div id="content-history" class="tab-content hidden">
    
    <!-- History Filter Bar -->
    <div class="bg-white rounded-3xl p-5 border border-slate-200 shadow-sm mb-6 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
        <div class="relative flex-1 max-w-md">
            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </span>
            <input type="text" id="histSearchInput" placeholder="Search item, recipient, or reference..." class="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-[#0091ea]/30 focus:border-[#0091ea] focus:bg-white outline-none">
        </div>

        <div class="flex items-center gap-2">
            <select id="histActionFilter" onchange="filterHistoryTable()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none">
                <option value="ALL">All Actions</option>
                <option value="Stock In">Stock In (+)</option>
                <option value="Stock Out">Stock Out (-)</option>
                <option value="PO Received">PO Received</option>
                <option value="Voided">Voided Entries</option>
            </select>

            <button onclick="exportHistoryCSV()" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                Export CSV
            </button>
        </div>
    </div>

    <!-- History Table -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl mb-6">
        <div class="overflow-x-auto max-h-[650px] custom-scrollbar">
            <table class="w-full text-left border-collapse min-w-max">
                <thead class="sticky top-0 bg-slate-50/95 backdrop-blur-sm z-10 border-b border-slate-200">
                    <tr class="text-slate-500 text-[11px] uppercase tracking-wider font-extrabold">
                        <th class="px-5 py-4">Date &amp; Time</th>
                        <th class="px-5 py-4">Description</th>
                        <th class="px-5 py-4">Action</th>
                        <th class="px-5 py-4 text-center">Qty</th>
                        <th class="px-5 py-4">Recipient / Reference</th>
                        <th class="px-5 py-4">Remarks</th>
                        <th class="px-5 py-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody id="historyTableBody" class="text-xs divide-y divide-slate-100 text-slate-700">
                    <!-- Injected dynamically via JS -->
                </tbody>
            </table>
        </div>

        <!-- History Pagination / Load More -->
        <div id="historyPaginationWrapper" class="px-6 py-4 border-t border-slate-200 bg-slate-50/70 flex justify-between items-center">
            <span class="text-xs text-slate-500 font-medium" id="histCountLabel">Showing records</span>
            <button id="loadMoreHistoryBtn" onclick="loadMoreHistory()" class="px-5 py-2 bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs rounded-xl shadow-xs transition-colors">
                Load More Records
            </button>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- 4. STOCK ADJUSTMENT MODAL (IN / OUT)           -->
<!-- ============================================== -->
<div id="stockModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="stockModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div id="modalHeader" class="px-6 py-4.5 border-b border-slate-100 flex justify-between items-center bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <div>
                <span id="modalActionBadge" class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800">STOCK IN</span>
                <h3 id="modalTitle" class="text-base font-black text-slate-900 mt-1">Stock Adjustment</h3>
            </div>
            <button onclick="closeStockModal()" class="text-slate-400 hover:text-red-500 hover:bg-red-50 p-1.5 rounded-full transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        
        <div class="p-6 flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Item Card Details -->
            <div class="bg-slate-50 rounded-2xl p-4 border border-slate-100 mb-4 flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl bg-white border border-slate-200 overflow-hidden flex items-center justify-center shrink-0">
                    <img id="modalItemImg" src="" alt="" class="w-full h-full object-cover hidden">
                    <span id="modalItemImgFallback" class="text-xs font-black text-slate-400">PV</span>
                </div>
                <div class="min-w-0 flex-1">
                    <h4 id="modalItemName" class="font-extrabold text-slate-900 text-xs truncate">Item Name</h4>
                    <div class="flex items-center gap-2 mt-0.5 text-[10px] text-slate-400 font-mono">
                        <span id="modalItemBarcode">#0000000000</span>
                        <span>&bull;</span>
                        <span class="text-slate-600 font-sans font-bold" id="modalCurrentQtyLabel">Current: 0 units</span>
                    </div>
                </div>
            </div>

            <!-- Live Calculation Preview Box -->
            <div id="liveCalcBox" class="p-3.5 rounded-2xl border mb-4 flex items-center justify-between text-xs bg-emerald-50/80 border-emerald-200">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-emerald-800 block" id="calcBoxTitle">Projected Stock</span>
                    <span class="text-slate-500 text-[11px]" id="calcBoxSubtitle">Current 0 &rarr; Adding 0</span>
                </div>
                <div class="text-right">
                    <span id="liveProjectedQty" class="font-black text-emerald-700 text-lg font-mono">0 units</span>
                </div>
            </div>
            
            <!-- Quantity Input & Quick Chips -->
            <div class="mb-4">
                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Quantity <span class="text-red-500">*</span></label>
                <input type="number" id="modalQtyInput" min="1" value="1" oninput="calcProjectedStock()" placeholder="Enter quantity..." class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#00c853] outline-none font-black text-slate-900 text-xl text-center">
                
                <!-- Quick Amount Chips -->
                <div class="flex items-center justify-center gap-1.5 mt-2">
                    <button type="button" onclick="setQuickQty(1)" class="btn-press px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-xs text-slate-700 transition-colors shadow-2xs">+1</button>
                    <button type="button" onclick="setQuickQty(5)" class="btn-press px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-xs text-slate-700 transition-colors shadow-2xs">+5</button>
                    <button type="button" onclick="setQuickQty(10)" class="btn-press px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-xs text-slate-700 transition-colors shadow-2xs">+10</button>
                    <button type="button" onclick="setQuickQty(25)" class="btn-press px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-xs text-slate-700 transition-colors shadow-2xs">+25</button>
                    <button type="button" onclick="setQuickQty(50)" class="btn-press px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-xs text-slate-700 transition-colors shadow-2xs">+50</button>
                </div>
            </div>

            <!-- Recipient / Reference -->
            <div class="mb-5">
                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Recipient / Reference <span class="text-slate-400 text-[10px] font-normal">(Optional)</span></label>
                <input type="text" id="modalRecipientInput" placeholder="e.g. Project Cavite, Crew Team B, Invoice #1029..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#00c853] outline-none text-xs font-semibold text-slate-800">
            </div>

            <input type="hidden" id="modalItemId">
            <input type="hidden" id="modalType">
            <input type="hidden" id="modalCurrentQty">

            <button type="button" id="modalSubmitBtn" onclick="submitStockUpdate()" class="btn-press btn-action-primary w-full py-3 text-white font-extrabold text-xs uppercase tracking-wider rounded-xl shadow-lg transition-all flex justify-center items-center gap-2">
                Confirm Update
            </button>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 5. RAPID BARCODE SCANNER MODAL                 -->
<!-- ============================================== -->
<div id="barcodeScannerModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="scannerModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <div class="px-6 py-4.5 border-b border-slate-100 flex justify-between items-center bg-slate-900 text-white shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-ping"></span>
                <h3 class="text-sm font-black uppercase tracking-wider">Barcode Scanner</h3>
            </div>
            <button onclick="closeScannerModal()" class="text-slate-400 hover:text-white p-1 rounded-lg">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <div class="p-6 text-center flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-emerald-600 mx-auto flex items-center justify-center mb-4">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
            </div>
            <h4 class="text-base font-extrabold text-slate-800 mb-1">Scan Barcode</h4>
            <p class="text-xs text-slate-400 mb-4 max-w-xs mx-auto">Scan with a handheld scanner or enter the barcode number below.</p>

            <input type="text" id="scannerBarcodeField" placeholder="Scan barcode..." class="w-full px-4 py-3 bg-slate-50 border-2 border-dashed border-[#00c853] rounded-2xl text-center font-mono font-bold text-lg text-slate-900 outline-none focus:bg-white focus:border-[#00c853] transition-all">

            <div id="scannerMatchedBox" class="hidden mt-4 p-4 rounded-2xl bg-slate-50 border border-slate-200 text-left">
                <h5 id="scannerMatchedName" class="font-extrabold text-xs text-slate-900 truncate">Item</h5>
                <p id="scannerMatchedStock" class="text-[11px] text-slate-500 font-mono mt-0.5">Stock: 0 units</p>
                
                <div class="flex gap-2 mt-3">
                    <button id="scannerBtnIn" class="btn-press flex-1 py-2 bg-[#00c853] text-white font-bold rounded-xl text-xs hover:bg-[#00a846] transition-colors shadow-2xs">+ Stock In</button>
                    <button id="scannerBtnOut" class="btn-press flex-1 py-2 bg-rose-600 text-white font-bold rounded-xl text-xs hover:bg-rose-700 transition-colors shadow-2xs">- Stock Out</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- JAVASCRIPT: LOGIC & CLIENT-SIDE ENGINE         -->
<!-- ============================================== -->
<script>
    // Master In-Memory Data
    let inventoryData = <?php echo json_encode($inventoryData); ?>;
    let historyData = <?php echo json_encode($historyData); ?>;

    // UI States
    let opCurrentPage = 1;
    const opRowsPerPage = 10;
    let currentHealthFilter = 'ALL';
    let currentCategoryFilter = 'ALL';

    let histItemsPerLoad = 15;
    let histCurrentlyLoaded = 15;

    // Toast Config
    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 2500,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer);
            toast.addEventListener('mouseleave', Swal.resumeTimer);
        }
    });

    // Initialize on load
    document.addEventListener('DOMContentLoaded', () => {
        // Read URL Search Param if redirected from inventory.php
        const urlParams = new URLSearchParams(window.location.search);
        const searchParam = urlParams.get('search');
        if (searchParam) {
            const input = document.getElementById('searchInput');
            input.value = searchParam;
            document.getElementById('clearSearchBtn').classList.remove('hidden');
        }

        applyOpFilters();
        renderHistoryTable();

        // Keyboard Shortcuts: '/' for Search, 'b' for Barcode Scanner
        document.addEventListener('keydown', (e) => {
            if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                e.preventDefault();
                const search = document.getElementById('searchInput');
                if (search) {
                    search.focus();
                    search.select();
                }
            } else if ((e.key === 'b' || e.key === 'B') && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                e.preventDefault();
                openScannerModal();
            }
        });

        // Quick scanner in toolbar enter key
        const toolbarScanner = document.getElementById('quickScannerInput');
        if (toolbarScanner) {
            toolbarScanner.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    handleBarcodeScan(toolbarScanner.value.trim());
                    toolbarScanner.value = '';
                }
            });
        }

        // Scanner modal input enter key
        const modalScanner = document.getElementById('scannerBarcodeField');
        if (modalScanner) {
            modalScanner.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    handleModalBarcodeScan(modalScanner.value.trim());
                }
            });
        }
    });

    // Tab Switching
    function switchTab(tabId) {
        document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
        document.querySelectorAll('.tab-btn').forEach(el => {
            el.className = "tab-btn px-5 py-2.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-2";
        });

        document.getElementById('content-' + tabId).classList.remove('hidden');
        const activeBtn = document.getElementById('tab-' + tabId);
        activeBtn.className = "tab-btn px-5 py-2.5 rounded-xl font-black transition-all bg-white text-slate-900 shadow-sm whitespace-nowrap flex items-center gap-2 ring-1 ring-slate-200/50";
    }

    // Category Badge Helper
    function getCategoryBadge(cat) {
        const c = (cat || '').toLowerCase();
        if (c.includes('panel') || c.includes('pv')) {
            return `<span class="craft-badge-emerald text-[10px] font-bold">☀️ ${cat}</span>`;
        }
        if (c.includes('inverter') || c.includes('hybrid')) {
            return `<span class="craft-badge-blue text-[10px] font-bold">⚡ ${cat}</span>`;
        }
        if (c.includes('battery') || c.includes('storage') || c.includes('lifepo4')) {
            return `<span class="craft-badge-amber text-[10px] font-bold">🔋 ${cat}</span>`;
        }
        if (c.includes('mount') || c.includes('rack')) {
            return `<span class="craft-badge-purple text-[10px] font-bold">🔩 ${cat}</span>`;
        }
        return `<span class="craft-badge-neutral text-[10px] font-bold">${cat}</span>`;
    }

    // Health Filter Segments Handler
    function setOperationsHealthFilter(type) {
        currentHealthFilter = type;

        const tabs = [
            { id: 'op-health-ALL', type: 'ALL' },
            { id: 'op-health-healthy', type: 'healthy' },
            { id: 'op-health-low', type: 'low' },
            { id: 'op-health-oos', type: 'oos' }
        ];

        tabs.forEach(tab => {
            const el = document.getElementById(tab.id);
            if (!el) return;
            if (tab.type === type) {
                el.className = "op-health-tab px-3 py-1.5 rounded-xl font-black transition-all bg-white text-slate-900 shadow-sm whitespace-nowrap flex items-center gap-1.5 ring-1 ring-slate-200/60";
            } else {
                el.className = "op-health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5";
            }
        });

        opCurrentPage = 1;
        applyOpFilters();
    }

    // Reset Operations Filters
    function resetOpFilters() {
        document.getElementById('searchInput').value = '';
        document.getElementById('clearSearchBtn').classList.add('hidden');
        document.getElementById('opCategoryFilter').value = 'ALL';
        document.getElementById('opSortSelect').value = 'qty_asc';
        currentHealthFilter = 'ALL';
        currentCategoryFilter = 'ALL';
        setOperationsHealthFilter('ALL');
    }

    function clearOpSearch() {
        document.getElementById('searchInput').value = '';
        document.getElementById('clearSearchBtn').classList.add('hidden');
        opCurrentPage = 1;
        applyOpFilters();
    }

    document.getElementById('searchInput').addEventListener('input', function() {
        const btn = document.getElementById('clearSearchBtn');
        if (this.value.trim() !== '') btn.classList.remove('hidden');
        else btn.classList.add('hidden');
        opCurrentPage = 1;
        applyOpFilters();
    });

    // Core Filtering, Sorting, & Pagination for Operations Table
    function applyOpFilters() {
        const query = document.getElementById('searchInput').value.trim().toLowerCase();
        const catFilter = document.getElementById('opCategoryFilter').value;
        const sortVal = document.getElementById('opSortSelect').value;

        // Reset pill visibility
        const resetPill = document.getElementById('resetOpFiltersPill');
        const isFiltered = (query !== '' || catFilter !== 'ALL' || sortVal !== 'qty_asc' || currentHealthFilter !== 'ALL');
        if (resetPill) {
            if (isFiltered) resetPill.classList.remove('hidden');
            else resetPill.classList.add('hidden');
        }

        // 1. Filter
        let filtered = inventoryData.filter(item => {
            const matchSearch = (
                item.item_name.toLowerCase().includes(query) ||
                (item.barcode && item.barcode.toLowerCase().includes(query)) ||
                (item.supplier_name && item.supplier_name.toLowerCase().includes(query)) ||
                (item.category && item.category.toLowerCase().includes(query))
            );

            const matchCat = (catFilter === 'ALL' || item.category === catFilter);

            let matchHealth = true;
            if (currentHealthFilter === 'healthy') matchHealth = (item.quantity > 10);
            else if (currentHealthFilter === 'low') matchHealth = (item.quantity > 0 && item.quantity <= 10);
            else if (currentHealthFilter === 'oos') matchHealth = (item.quantity <= 0);

            return matchSearch && matchCat && matchHealth;
        });

        // 2. Sort
        filtered.sort((a, b) => {
            switch(sortVal) {
                case 'qty_asc': return a.quantity - b.quantity;
                case 'qty_desc': return b.quantity - a.quantity;
                case 'name_asc': return a.item_name.localeCompare(b.item_name);
                case 'name_desc': return b.item_name.localeCompare(a.item_name);
                default: return 0;
            }
        });

        // 3. Paginate
        const totalEntries = filtered.length;
        const totalPages = Math.ceil(totalEntries / opRowsPerPage);

        if (opCurrentPage > totalPages && totalPages > 0) opCurrentPage = totalPages;
        if (opCurrentPage < 1) opCurrentPage = 1;

        const startIndex = (opCurrentPage - 1) * opRowsPerPage;
        const endIndex = Math.min(startIndex + opRowsPerPage, totalEntries);
        const pageItems = filtered.slice(startIndex, endIndex);

        renderOperationsTable(pageItems, totalEntries, startIndex, endIndex, totalPages);
    }

    // Render Operations Table
    function renderOperationsTable(items, total, start, end, totalPages) {
        const tbody = document.getElementById('inventoryTableBody');
        const emptyBlock = document.getElementById('noResultsBlock');
        tbody.innerHTML = '';

        if (items.length === 0) {
            emptyBlock.classList.remove('hidden');
        } else {
            emptyBlock.classList.add('hidden');
            items.forEach(item => {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-50/80 transition-colors inv-row group';
                tr.id = `row-${item.id}`;

                // Stock health calculation (benchmark 25 units for 100%)
                const percent = Math.min(100, Math.round((item.quantity / 25) * 100));
                let statusBadge = '';
                let meterColor = '';
                if (item.quantity <= 0) {
                    statusBadge = `<span class="craft-badge-rose text-[10px] font-bold">Out of Stock</span>`;
                    meterColor = 'bg-rose-500';
                } else if (item.quantity <= 10) {
                    statusBadge = `<span class="craft-badge-amber text-[10px] font-bold animate-pulse">Low: ${item.quantity}</span>`;
                    meterColor = 'bg-amber-500';
                } else {
                    statusBadge = `<span class="craft-badge-emerald text-[10px] font-bold">${item.quantity} in Stock</span>`;
                    meterColor = 'bg-[#00c853]';
                }

                tr.innerHTML = `
                    <td class="px-5 py-3.5">
                        <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center shrink-0 shadow-inner group-hover:scale-105 transition-transform duration-300">
                            ${item.image_path 
                                ? `<img src="../${item.image_path}" alt="" class="w-full h-full object-cover">` 
                                : `<span class="text-xs font-black text-slate-400 uppercase tracking-wider">PV</span>`}
                        </div>
                    </td>
                    <td class="px-5 py-3.5">
                        <span class="font-extrabold text-slate-900 block text-xs truncate max-w-xs hover:text-[#0091ea] transition-colors" title="${item.item_name}">${item.item_name}</span>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="text-[10px] text-slate-400 font-mono">SKU #${item.id}</span>
                            <span class="text-slate-300">&bull;</span>
                            <span class="text-[10px] text-slate-500 font-medium truncate max-w-[140px]">${item.supplier_name}</span>
                        </div>
                    </td>
                    <td class="px-5 py-3.5">
                        <div class="inline-flex items-center gap-1.5">
                            <span class="font-mono text-[11px] font-bold text-slate-700 bg-slate-100/90 px-2.5 py-1 rounded-xl border border-slate-200 shadow-xs">
                                ${item.barcode || '—'}
                            </span>
                            ${item.barcode ? `
                                <button onclick="copyBarcode('${item.barcode}')" class="p-1 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 transition-colors" title="Copy Barcode">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
                                </button>
                            ` : ''}
                        </div>
                    </td>
                    <td class="px-5 py-3.5">
                        ${getCategoryBadge(item.category)}
                    </td>
                    <td class="px-5 py-3.5 min-w-[130px]">
                        <div class="flex flex-col items-center">
                            <div id="qty-badge-${item.id}">${statusBadge}</div>
                            <div class="w-20 bg-slate-100 h-1.5 rounded-full overflow-hidden mt-1.5 shadow-inner">
                                <div id="meter-${item.id}" class="${meterColor} h-full rounded-full transition-all duration-500" style="width: ${item.quantity <= 0 ? 0 : Math.max(10, percent)}%"></div>
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-3.5 text-center">
                        <div class="flex items-center justify-center gap-2">
                            <!-- Stock Out (Deduct with Reason) -->
                            <button onclick="openStockModal(${item.id}, '${item.item_name.replace(/'/g, "\\'")}', 'out', ${item.quantity}, '${item.barcode}', '${item.image_path}')" class="btn-press px-3.5 py-1.5 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 rounded-xl text-xs font-bold transition-all shadow-xs flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M20 12H4" /></svg>
                                Stock Out
                            </button>

                            <!-- Stock In (Receipt) -->
                            <button onclick="openStockModal(${item.id}, '${item.item_name.replace(/'/g, "\\'")}', 'in', ${item.quantity}, '${item.barcode}', '${item.image_path}')" class="btn-press px-3.5 py-1.5 bg-emerald-50 hover:bg-[#00c853] text-emerald-700 hover:text-white border border-emerald-200 rounded-xl text-xs font-bold transition-all shadow-xs flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                                Stock In
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Pagination indicators
        document.getElementById('opStart').textContent = total === 0 ? 0 : start + 1;
        document.getElementById('opEnd').textContent = end;
        document.getElementById('opTotal').textContent = total;

        document.getElementById('opPrevBtn').disabled = opCurrentPage === 1;
        document.getElementById('opNextBtn').disabled = opCurrentPage === totalPages || totalPages === 0;

        // Sync Mobile Upper Quick Pager
        const mCur = document.getElementById('mobileOpCurPage');
        const mTot = document.getElementById('mobileOpTotalPages');
        const mCnt = document.getElementById('mobileOpTotalCount');
        const mPrev = document.getElementById('mobileOpPrevBtn');
        const mNext = document.getElementById('mobileOpNextBtn');
        if (mCur) mCur.textContent = opCurrentPage;
        if (mTot) mTot.textContent = Math.max(1, totalPages);
        if (mCnt) mCnt.textContent = total;
        if (mPrev) mPrev.disabled = opCurrentPage === 1;
        if (mNext) mNext.disabled = opCurrentPage === totalPages || totalPages === 0;

        renderOpPageNumbers('opPageNumbers', totalPages);
    }

    function renderOpPageNumbers(containerId, totalPages) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';

        let startPage = Math.max(1, opCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.className = `btn-press w-7 h-7 rounded-lg font-bold text-xs transition-colors ${
                i === opCurrentPage 
                    ? 'bg-[#00c853] text-white border border-[#00c853] shadow-xs' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#00c853]'
            }`;
            btn.onclick = () => {
                opCurrentPage = i;
                applyOpFilters();
            };
            container.appendChild(btn);
        }
    }

    function changeOpPage(direction) {
        opCurrentPage += direction;
        applyOpFilters();
    }

    // ==============================================
    // STOCK MODAL LOGIC (IN / OUT)
    // ==============================================
    function openStockModal(id, name, type, currentQty, barcode, imagePath) {
        document.getElementById('modalItemId').value = id;
        document.getElementById('modalType').value = type;
        document.getElementById('modalCurrentQty').value = currentQty;
        document.getElementById('modalItemName').textContent = name;
        document.getElementById('modalItemBarcode').textContent = barcode ? '#' + barcode : '#SKU-' + id;
        document.getElementById('modalCurrentQtyLabel').textContent = `Current: ${currentQty} units`;

        const imgEl = document.getElementById('modalItemImg');
        const fallback = document.getElementById('modalItemImgFallback');
        if (imagePath) {
            imgEl.src = '../' + imagePath;
            imgEl.classList.remove('hidden');
            fallback.classList.add('hidden');
        } else {
            imgEl.classList.add('hidden');
            fallback.classList.remove('hidden');
        }

        const badge = document.getElementById('modalActionBadge');
        const title = document.getElementById('modalTitle');
        const inputField = document.getElementById('modalQtyInput');
        const recipientField = document.getElementById('modalRecipientInput');
        const submitBtn = document.getElementById('modalSubmitBtn');

        inputField.value = 1;
        recipientField.value = '';

        if (type === 'in') {
            badge.className = "text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800";
            badge.textContent = "STOCK IN";
            title.textContent = "Stock In";
            inputField.className = "w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#00c853] outline-none font-black text-slate-900 text-xl text-center";
            recipientField.placeholder = "Supplier, Invoice #, or PO reference...";
            submitBtn.className = "w-full py-3 bg-[#00c853] hover:bg-[#00a846] text-white font-extrabold text-xs uppercase tracking-wider rounded-xl shadow-lg transition-all flex justify-center items-center gap-2";
            submitBtn.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v1m8-8H4" /></svg> Confirm Stock In`;
        } else {
            badge.className = "text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-md bg-rose-100 text-rose-800";
            badge.textContent = "STOCK OUT";
            title.textContent = "Stock Out";
            inputField.className = "w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-rose-500 outline-none font-black text-slate-900 text-xl text-center";
            recipientField.placeholder = "Project name, installer, or client...";
            submitBtn.className = "w-full py-3 bg-rose-600 hover:bg-rose-700 text-white font-extrabold text-xs uppercase tracking-wider rounded-xl shadow-lg transition-all flex justify-center items-center gap-2";
            submitBtn.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M20 12H4" /></svg> Confirm Stock Out`;
        }

        calcProjectedStock();

        document.getElementById('stockModal').classList.remove('hidden');
        document.getElementById('stockModal').classList.add('flex');
        setTimeout(() => document.getElementById('stockModalContent').classList.remove('scale-95'), 10);
        setTimeout(() => inputField.focus(), 200);
    }

    function closeStockModal() {
        document.getElementById('stockModalContent').classList.add('scale-95');
        setTimeout(() => {
            document.getElementById('stockModal').classList.add('hidden');
            document.getElementById('stockModal').classList.remove('flex');
        }, 200);
    }

    function setQuickQty(amount) {
        document.getElementById('modalQtyInput').value = amount;
        calcProjectedStock();
    }

    // Live Projected Stock Math in Modal
    function calcProjectedStock() {
        const type = document.getElementById('modalType').value;
        const currentQty = parseInt(document.getElementById('modalCurrentQty').value) || 0;
        const adjustAmt = parseInt(document.getElementById('modalQtyInput').value) || 0;

        const box = document.getElementById('liveCalcBox');
        const title = document.getElementById('calcBoxTitle');
        const sub = document.getElementById('calcBoxSubtitle');
        const projected = document.getElementById('liveProjectedQty');

        let newQty = currentQty;
        if (type === 'in') {
            newQty = currentQty + adjustAmt;
            box.className = "p-3.5 rounded-2xl border mb-4 flex items-center justify-between text-xs bg-emerald-50/80 border-emerald-200";
            title.className = "text-[10px] font-black uppercase tracking-wider text-emerald-800 block";
            title.textContent = "Projected Stock";
            sub.textContent = `Current: ${currentQty} → Adding +${adjustAmt}`;
            projected.className = "font-black text-emerald-700 text-lg font-mono";
            projected.textContent = `${newQty} units`;
        } else {
            newQty = currentQty - adjustAmt;
            if (newQty < 0) {
                box.className = "p-3.5 rounded-2xl border mb-4 flex items-center justify-between text-xs bg-rose-50 border-rose-300";
                title.className = "text-[10px] font-black uppercase tracking-wider text-rose-800 block";
                title.textContent = "Warning: Exceeds Available Stock";
                sub.textContent = `Current: ${currentQty} → Deducting -${adjustAmt}`;
                projected.className = "font-black text-rose-600 text-lg font-mono";
                projected.textContent = `${newQty} units (Deficit)`;
            } else {
                box.className = "p-3.5 rounded-2xl border mb-4 flex items-center justify-between text-xs bg-amber-50/80 border-amber-200";
                title.className = "text-[10px] font-black uppercase tracking-wider text-amber-800 block";
                title.textContent = "Projected Stock";
                sub.textContent = `Current: ${currentQty} → Deducting -${adjustAmt}`;
                projected.className = "font-black text-amber-700 text-lg font-mono";
                projected.textContent = `${newQty} units`;
            }
        }
    }

    // Submit Stock In / Out Update
    function submitStockUpdate() {
        const itemId = parseInt(document.getElementById('modalItemId').value);
        const type = document.getElementById('modalType').value;
        const amount = parseInt(document.getElementById('modalQtyInput').value);
        const recipient = document.getElementById('modalRecipientInput').value.trim();
        const btn = document.getElementById('modalSubmitBtn');

        if (!amount || amount <= 0) {
            Swal.fire({ icon: 'warning', title: 'Invalid Quantity', text: 'Enter an amount greater than 0.' });
            return;
        }

        const originalHTML = btn.innerHTML;
        btn.innerHTML = 'Saving...';
        btn.disabled = true;

        executeStockAdjustment(itemId, type, amount, recipient, () => {
            closeStockModal();
            btn.innerHTML = originalHTML;
            btn.disabled = false;
        });
    }

    // Rapid -1 / +1 Micro-Adjustment
    function quickMicroAdjust(itemId, type, amount) {
        const item = inventoryData.find(i => i.id === itemId);
        if (!item) return;

        if (type === 'out' && item.quantity < amount) {
            Toast.fire({ icon: 'warning', title: 'Insufficient stock remaining!' });
            return;
        }

        const recipient = type === 'in' ? 'Quick +1 In' : 'Quick -1 Out';
        executeStockAdjustment(itemId, type, amount, recipient, null);
    }

    // Shared AJAX Execution
    function executeStockAdjustment(itemId, type, amount, recipient, onComplete) {
        const formData = new FormData();
        formData.append('item_id', itemId);
        formData.append('amount', amount);
        formData.append('type', type);
        formData.append('recipient', recipient);

        fetch('api/update_stock.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (onComplete) onComplete();

            if (data.success) {
                // Update In-Memory inventory
                const item = inventoryData.find(i => i.id === itemId);
                if (item) {
                    item.quantity = data.new_quantity;
                }

                // Add to In-Memory historyData
                const newLog = {
                    id: data.log_id,
                    item_id: itemId,
                    item_name: data.item_name,
                    barcode: item ? item.barcode : '',
                    category: item ? item.category : 'General',
                    action_type: type === 'in' ? 'Stock In' : 'Stock Out',
                    quantity: amount,
                    recipient: recipient || '—',
                    remarks: 'Live Stock Update',
                    is_voided: 0,
                    created_at: new Date().toISOString()
                };
                historyData.unshift(newLog);

                // Update Telemetry Counters
                const currentTotal = parseInt(document.getElementById('telemetryTotalUnits').textContent.replace(/,/g, '')) || 0;
                document.getElementById('telemetryTotalUnits').textContent = (type === 'in' ? currentTotal + amount : Math.max(0, currentTotal - amount)).toLocaleString();

                if (type === 'in') {
                    const todayIn = parseInt(document.getElementById('telemetryTodayIn').textContent.replace(/[+,]/g, '')) || 0;
                    document.getElementById('telemetryTodayIn').textContent = '+' + (todayIn + amount).toLocaleString();
                } else {
                    const todayOut = parseInt(document.getElementById('telemetryTodayOut').textContent.replace(/[-,]/g, '')) || 0;
                    document.getElementById('telemetryTodayOut').textContent = '-' + (todayOut + amount).toLocaleString();
                }

                document.getElementById('histTabBadge').textContent = historyData.length;

                // Re-render
                applyOpFilters();
                renderHistoryTable();

                // Flash Row
                const row = document.getElementById(`row-${itemId}`);
                if (row) {
                    row.classList.remove('flash-green', 'flash-red');
                    void row.offsetWidth;
                    row.classList.add(type === 'in' ? 'flash-green' : 'flash-red');
                }

                Toast.fire({
                    icon: 'success',
                    title: `${type === 'in' ? 'Added' : 'Deducted'} ${amount} qty for ${data.item_name}`,
                    iconColor: type === 'in' ? '#00c853' : '#ef4444'
                });
            } else {
                Swal.fire({ icon: 'error', title: 'Failed', text: data.message || 'Operation failed.' });
            }
        })
        .catch(err => {
            if (onComplete) onComplete();
            console.error(err);
            Toast.fire({ icon: 'error', title: 'Connection or server error.' });
        });
    }

    // ==============================================
    // AUDIT HISTORY TABLE RENDERING & VOID LOGIC
    // ==============================================
    function renderHistoryTable() {
        const tbody = document.getElementById('historyTableBody');
        tbody.innerHTML = '';

        const query = (document.getElementById('histSearchInput')?.value || '').trim().toLowerCase();
        const actionFilter = document.getElementById('histActionFilter')?.value || 'ALL';

        let filtered = historyData.filter(log => {
            const matchSearch = (
                log.item_name.toLowerCase().includes(query) ||
                (log.barcode && log.barcode.toLowerCase().includes(query)) ||
                (log.recipient && log.recipient.toLowerCase().includes(query)) ||
                (log.remarks && log.remarks.toLowerCase().includes(query))
            );

            let matchAction = true;
            if (actionFilter === 'Voided') {
                matchAction = (log.is_voided === 1);
            } else if (actionFilter !== 'ALL') {
                matchAction = (log.action_type === actionFilter);
            }

            return matchSearch && matchAction;
        });

        const displayed = filtered.slice(0, histCurrentlyLoaded);

        if (displayed.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="px-6 py-12 text-center text-slate-400 font-medium">No movement records match the current filter.</td></tr>`;
        } else {
            displayed.forEach(log => {
                const tr = document.createElement('tr');
                tr.className = `hover:bg-slate-50 border-b border-slate-100 transition-colors ${log.is_voided ? 'opacity-50 bg-slate-50/50' : ''}`;
                tr.id = `hist-row-${log.id}`;

                let badgeClass = 'craft-badge-neutral text-[10px] font-bold';
                if (log.action_type === 'Stock In') badgeClass = 'craft-badge-emerald text-[10px] font-bold';
                else if (log.action_type === 'Stock Out') badgeClass = 'craft-badge-rose text-[10px] font-bold';
                else if (log.action_type === 'PO Received') badgeClass = 'craft-badge-blue text-[10px] font-bold';

                const d = new Date(log.created_at);
                const dateStr = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) + ' ' + d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

                let voidBtn = '';
                if (log.action_type === 'Stock Out' && !log.is_voided) {
                    voidBtn = `<button onclick="voidStockOut(${log.id}, ${log.item_id}, ${log.quantity})" class="btn-press px-2.5 py-1 bg-slate-100 hover:bg-rose-600 hover:text-white text-slate-600 font-bold rounded-lg text-[11px] transition-colors shadow-xs">Void</button>`;
                } else if (log.is_voided) {
                    voidBtn = `<span class="craft-badge-neutral text-[10px] font-bold">Voided</span>`;
                } else {
                    voidBtn = `<span class="text-slate-300">—</span>`;
                }

                tr.innerHTML = `
                    <td class="px-5 py-3.5 text-slate-500 font-mono text-[11px]">${dateStr}</td>
                    <td class="px-5 py-3.5 font-bold text-slate-900">
                        <span class="block text-xs">${log.item_name}</span>
                        <span class="text-[10px] font-mono text-slate-400">#${log.barcode || 'NO-BARCODE'}</span>
                    </td>
                    <td class="px-5 py-3.5">
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black ${badgeClass}">${log.action_type}</span>
                    </td>
                    <td class="px-5 py-3.5 text-center font-mono font-black text-xs ${log.action_type === 'Stock In' ? 'text-emerald-700' : 'text-rose-600'}">
                        ${log.is_voided ? `<del>${log.quantity}</del>` : (log.action_type === 'Stock In' ? '+' : '-') + log.quantity}
                    </td>
                    <td class="px-5 py-3.5 text-slate-700 font-medium text-xs">${log.recipient || '—'}</td>
                    <td class="px-5 py-3.5 text-slate-500 text-[11px]">${log.remarks || 'Updated via system'}</td>
                    <td class="px-5 py-3.5 text-right">${voidBtn}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Load more button logic
        const loadBtn = document.getElementById('loadMoreHistoryBtn');
        const countLabel = document.getElementById('histCountLabel');
        countLabel.textContent = `Showing ${Math.min(displayed.length, filtered.length)} of ${filtered.length} total records`;

        if (filtered.length > histCurrentlyLoaded) {
            loadBtn.classList.remove('hidden');
            loadBtn.textContent = `Load More (${filtered.length - histCurrentlyLoaded} remaining)`;
        } else {
            loadBtn.classList.add('hidden');
        }
    }

    function filterHistoryTable() {
        histCurrentlyLoaded = histItemsPerLoad;
        renderHistoryTable();
    }

    document.getElementById('histSearchInput').addEventListener('input', () => {
        filterHistoryTable();
    });

    function loadMoreHistory() {
        histCurrentlyLoaded += histItemsPerLoad;
        renderHistoryTable();
    }

    // Void Stock Out Logic
    function voidStockOut(logId, itemId, amount) {
        Swal.fire({
            title: 'Void this Stock Out?',
            text: `This will restore +${amount} units back into active inventory.`,
            input: 'text',
            inputPlaceholder: 'Enter reason for voiding (e.g. Cancelled Dispatch, Returned Item)...',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            confirmButtonText: 'Yes, Void and Return Stock',
            inputValidator: (value) => {
                if (!value) return 'A reason is required to void an audit record!';
            }
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('action', 'void_stock_out');
                formData.append('log_id', logId);
                formData.append('item_id', itemId);
                formData.append('amount', amount);
                formData.append('reason', result.value);

                fetch('api/update_stock.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        // Update In-memory item
                        const item = inventoryData.find(i => i.id === itemId);
                        if (item) item.quantity = data.new_quantity;

                        // Mark in-memory log
                        const log = historyData.find(h => h.id === logId);
                        if (log) {
                            log.is_voided = 1;
                            log.remarks = 'Voided - Reason: ' + result.value;
                        }

                        applyOpFilters();
                        renderHistoryTable();

                        Toast.fire({
                            icon: 'success',
                            title: `Stock Out Voided: +${amount} returned to ${data.item_name}`,
                            iconColor: '#00c853'
                        });
                    } else {
                        Swal.fire({ icon: 'error', title: 'Void Failed', text: data.message || 'Error occurred.' });
                    }
                })
                .catch(err => {
                    console.error(err);
                    Toast.fire({ icon: 'error', title: 'Failed to contact server.' });
                });
            }
        });
    }

    // ==============================================
    // BARCODE SCANNER LOGIC
    // ==============================================
    function openScannerModal() {
        document.getElementById('barcodeScannerModal').classList.remove('hidden');
        document.getElementById('barcodeScannerModal').classList.add('flex');
        const field = document.getElementById('scannerBarcodeField');
        field.value = '';
        document.getElementById('scannerMatchedBox').classList.add('hidden');
        setTimeout(() => document.getElementById('scannerModalContent').classList.remove('scale-95'), 10);
        setTimeout(() => field.focus(), 250);
    }

    function closeScannerModal() {
        document.getElementById('scannerModalContent').classList.add('scale-95');
        setTimeout(() => {
            document.getElementById('barcodeScannerModal').classList.add('hidden');
            document.getElementById('barcodeScannerModal').classList.remove('flex');
        }, 200);
    }

    function handleModalBarcodeScan(barcode) {
        if (!barcode) return;
        const item = inventoryData.find(i => i.barcode === barcode || i.id.toString() === barcode);
        const box = document.getElementById('scannerMatchedBox');

        if (item) {
            document.getElementById('scannerMatchedName').textContent = item.item_name;
            document.getElementById('scannerMatchedStock').textContent = `Stock: ${item.quantity} units • Category: ${item.category}`;
            box.classList.remove('hidden');

            document.getElementById('scannerBtnIn').onclick = () => {
                closeScannerModal();
                openStockModal(item.id, item.item_name, 'in', item.quantity, item.barcode, item.image_path);
            };
            document.getElementById('scannerBtnOut').onclick = () => {
                closeScannerModal();
                openStockModal(item.id, item.item_name, 'out', item.quantity, item.barcode, item.image_path);
            };
        } else {
            box.classList.add('hidden');
            Toast.fire({ icon: 'warning', title: `No item found with barcode #${barcode}` });
        }
    }

    function handleBarcodeScan(barcode) {
        if (!barcode) return;
        const item = inventoryData.find(i => i.barcode === barcode || i.id.toString() === barcode);
        if (item) {
            openStockModal(item.id, item.item_name, 'in', item.quantity, item.barcode, item.image_path);
        } else {
            Toast.fire({ icon: 'warning', title: `Barcode ${barcode} not found in inventory` });
        }
    }

    function copyBarcode(barcode) {
        if (!barcode) return;
        navigator.clipboard.writeText(barcode).then(() => {
            Toast.fire({ icon: 'success', title: `Copied Barcode: ${barcode}`, iconColor: '#00c853' });
        });
    }

    // Export Audit Log to CSV
    function exportHistoryCSV() {
        if (historyData.length === 0) {
            Toast.fire({ icon: 'info', title: 'No history records to export.' });
            return;
        }

        let csv = "Log ID,Date & Time,Description,Barcode,Category,Action,Quantity,Recipient,Remarks,Voided\n";
        historyData.forEach(row => {
            csv += `"${row.id}","${row.created_at}","${row.item_name.replace(/"/g, '""')}","${row.barcode}","${row.category}","${row.action_type}",${row.quantity},"${row.recipient.replace(/"/g, '""')}","${row.remarks.replace(/"/g, '""')}",${row.is_voided ? 'YES' : 'NO'}\n`;
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Ananeo_Stock_History_${new Date().toISOString().slice(0,10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    }
</script>

<?php require_once 'includes/footer.php'; ?>