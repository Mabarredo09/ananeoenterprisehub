<?php
// admin/inventory.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { 
    header("Location: ../index.php"); 
    exit; 
}
require_once '../conn/conn.php';
$pageTitle = 'Solar Equipment Stock';

// Fetch Inventory with Supplier details
$inventory = $conn->query("
    SELECT i.*, s.name AS supplier_name 
    FROM inventory i 
    LEFT JOIN suppliers s ON i.supplier_id = s.id 
    ORDER BY i.quantity ASC
");

$lowStockCount = 0;
$outOfStockCount = 0;
$inventoryData = [];
$totalItems = 0;
$totalCost = 0;
$totalRetail = 0;

if ($inventory) {
    while($row = $inventory->fetch_assoc()) {
        $qty = (int)$row['quantity'];
        $cost = (float)($row['cost'] ?? 0);
        $price = (float)($row['unit_price'] ?? 0);

        if ($qty <= 0) {
            $outOfStockCount++;
        } elseif ($qty <= 10) {
            $lowStockCount++;
        }
        
        $totalItems += $qty;
        $totalCost += ($cost * $qty);
        $totalRetail += ($price * $qty);
        
        $inventoryData[] = [
            'id'            => (int)$row['id'],
            'item_name'     => $row['item_name'],
            'image_path'    => $row['image_path'],
            'barcode'       => $row['barcode'] ?? '',
            'category'      => $row['category'] ?? 'Uncategorized',
            'supplier_id'   => $row['supplier_id'],
            'supplier_name' => $row['supplier_name'] ?? '—',
            'quantity'      => $qty,
            'cost'          => $cost,
            'unit_price'    => $price,
            'margin'        => $price - $cost,
            'margin_pct'    => $cost > 0 ? round((($price - $cost) / $cost) * 100, 1) : 0
        ];
    }
}

// Fetch Categories & Suppliers
$categories = [];
$catRes = $conn->query("SELECT * FROM categories ORDER BY name ASC");
if ($catRes) {
    while($c = $catRes->fetch_assoc()) $categories[] = $c;
}

$suppliers = [];
$supRes = $conn->query("SELECT * FROM suppliers ORDER BY name ASC");
if ($supRes) {
    while($s = $supRes->fetch_assoc()) $suppliers[] = $s;
}

$totalSkus = count($inventoryData);
$totalMarginVal = $totalRetail - $totalCost;
$avgMarginPct = $totalCost > 0 ? round(($totalMarginVal / $totalCost) * 100, 1) : 0;
$healthyStockCount = max(0, $totalSkus - $lowStockCount - $outOfStockCount);
$avgUnitCost = $totalItems > 0 ? ($totalCost / $totalItems) : 0;

require_once 'includes/header.php';
?>

<!-- JsBarcode CDN for Scannable/Printable Barcode Labels -->
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>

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
            <span class="text-[#00c853] font-black uppercase tracking-wider">Equipment Stock</span>
        </div>
        <div class="flex items-center gap-3">
            <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Solar Equipment Stock</h1>
            <span class="px-2.5 py-0.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-mono font-extrabold border border-slate-200 shadow-xs">
                <?php echo number_format($totalSkus); ?> SKUs
            </span>
        </div>
        <p class="text-slate-500 text-xs sm:text-sm mt-1">
            Manage equipment inventory, stock levels, unit pricing, and barcodes.
        </p>
    </div>

    <!-- Action Buttons Toolbar -->
    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
        <!-- Stock Analytics Button -->
        <a href="stock_analytics.php" class="btn-press inline-flex items-center px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200/90 shadow-soft-xs hover:border-slate-300 group" title="Project Material Demand & Shortfall Analysis">
            <svg class="w-4 h-4 mr-2 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
            Stock Analytics
        </a>

        <!-- Stock In / Out Adjustment Button -->
        <a href="stock_operations.php" class="btn-press inline-flex items-center px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200/90 shadow-soft-xs hover:border-slate-300 group">
            <svg class="w-4 h-4 mr-2 text-[#00c853] group-hover:rotate-180 transition-transform duration-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" /></svg>
            Stock In / Out
        </a>
        
        <!-- Categories Manager Button -->
        <button onclick="openModal('categoryModal')" class="btn-press inline-flex items-center px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200/90 shadow-soft-xs hover:border-slate-300">
            <svg class="w-4 h-4 mr-2 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" /></svg>
            Categories
            <span class="ml-1.5 px-1.5 py-0.2 rounded-md bg-slate-100 text-slate-600 text-[10px] font-extrabold"><?php echo count($categories); ?></span>
        </button>
        
        <!-- Export CSV Button -->
        <button onclick="exportCSV()" class="btn-press inline-flex items-center px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200/90 shadow-soft-xs hover:border-slate-300" title="Export to CSV">
            <svg class="w-4 h-4 text-slate-500 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
            Export
        </button>
        
        <!-- Primary Action: Add Equipment -->
        <button onclick="openModal('addInventoryModal')" class="btn-press btn-action-primary inline-flex items-center px-6 py-2.5 bg-gradient-to-r from-[#00c853] via-emerald-500 to-[#0091ea] hover:from-[#00a846] hover:to-[#007bbd] text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg transition-all">
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
            + Add Equipment
        </button>
    </div>
</div>

<!-- ============================================== -->
<!-- 2. HIGH-IMPACT FINANCIAL & STOCK KPI CARDS     -->
<!-- ============================================== -->
<div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl mb-6"><div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
    
    <!-- CARD 1: Total Units in Stock -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Total Stock Units</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <h3 id="kpiTotalItems" class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono tabular-nums"><?php echo number_format($totalItems); ?></h3>
                    <span class="text-xs font-bold text-slate-500">Units</span>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs text-slate-500 font-semibold">
                    <span id="kpiTotalSkus" class="craft-badge-blue font-mono font-bold text-[10px]">
                        <?php echo number_format($totalSkus); ?> Active SKUs
                    </span>
                    <span class="text-[11px] text-slate-400">Total Items</span>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center shrink-0 group-hover:bg-[#0091ea] group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
            </div>
        </div>
    </div>

    <!-- CARD 2: Total Cost Valuation -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Total Cost Valuation</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <h3 id="kpiTotalCost" class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono tabular-nums">₱<?php echo number_format($totalCost, 2); ?></h3>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs text-slate-500 font-semibold">
                    <span id="kpiAvgUnitCost" class="craft-badge-neutral font-mono font-bold text-[10px]">
                        ₱<?php echo number_format($avgUnitCost, 2); ?> avg/unit
                    </span>
                    <span class="text-[11px] text-slate-400">Cost Base</span>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center shrink-0 group-hover:bg-slate-900 group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            </div>
        </div>
    </div>

    <!-- CARD 3: Retail Sales Potential & Margin -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">

        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Total Retail Value</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <h3 id="kpiTotalRetail" class="text-2xl sm:text-3xl font-black text-emerald-600 tracking-tight font-mono tabular-nums">₱<?php echo number_format($totalRetail, 2); ?></h3>
                </div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs text-emerald-700 font-bold">
                    <span id="kpiMarginBadge" class="craft-badge-emerald font-mono font-bold text-[10px] flex items-center gap-1">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" /></svg>
                        +₱<?php echo number_format($totalMarginVal, 2); ?> (+<?php echo $avgMarginPct; ?>%)
                    </span>
                    <span class="text-[11px] text-slate-400 font-medium">Margin</span>
                </div>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center shrink-0 group-hover:bg-[#00c853] group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
            </div>
        </div>
    </div>

    <!-- CARD 4: Stock Health Alerts -->
    <div class="p-5 flex flex-col justify-between relative overflow-hidden group hover:bg-slate-50/50 transition-colors">
        <div id="kpiHealthBar" class="hidden"></div>
        <div class="flex items-start justify-between">
            <div>
                <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Stock Health Alerts</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <?php if($lowStockCount + $outOfStockCount > 0): ?>
                        <h3 id="kpiHealthCount" class="text-2xl sm:text-3xl font-black text-rose-600 tracking-tight font-mono tabular-nums">
                            <?php echo $lowStockCount + $outOfStockCount; ?>
                        </h3>
                        <span id="kpiHealthUnit" class="text-xs font-bold text-rose-500">Alerts</span>
                    <?php else: ?>
                        <h3 id="kpiHealthCount" class="text-2xl sm:text-3xl font-black text-emerald-600 tracking-tight font-mono tabular-nums">100%</h3>
                        <span id="kpiHealthUnit" class="text-xs font-bold text-emerald-600">Healthy</span>
                    <?php endif; ?>
                </div>

                <div id="kpiHealthSub" class="flex items-center gap-1.5 mt-2.5 text-xs font-bold">
                    <?php if($lowStockCount + $outOfStockCount > 0): ?>
                        <button onclick="setHealthFilter('low')" class="btn-press craft-badge-rose hover:bg-rose-100 transition-colors cursor-pointer text-[10px]">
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
            <div id="kpiHealthIconBox" class="w-10 h-10 rounded-xl <?php echo ($lowStockCount + $outOfStockCount > 0) ? 'bg-rose-50 text-rose-600 group-hover:bg-rose-600' : 'bg-emerald-50 text-[#00c853] group-hover:bg-[#00c853]'; ?> flex items-center justify-center shrink-0 group-hover:text-white transition-all shadow-xs">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
            </div>
        </div>
    </div>

</div>

<!-- ============================================== -->
</div>
<!-- 3. SEARCH & INVENTORY FILTER CONTROLS           -->
<!-- ============================================== -->
<div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl p-4 sm:p-5 mb-6">
    <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">
        
        <!-- Left: Search Box with Shortcut Badge -->
        <div class="relative flex-1 max-w-md">
            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </span>
            <input type="text" id="searchInput" placeholder="Search item name, barcode, supplier, or category..." class="w-full pl-10 pr-16 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-[#0091ea]/30 focus:border-[#0091ea] focus:bg-white outline-none font-medium text-slate-800 transition-all placeholder:text-slate-400">
            <div class="absolute inset-y-0 right-0 flex items-center pr-3 gap-1">
                <button id="clearSearchBtn" onclick="clearSearch()" class="text-slate-400 hover:text-slate-600 hidden p-1">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
                <kbd class="hidden sm:inline-block px-1.5 py-0.5 text-[10px] font-mono font-bold text-slate-400 bg-slate-100 border border-slate-200 rounded-md shadow-xs">/</kbd>
            </div>
        </div>

        <!-- Center: Health Quick Segments -->
        <div class="flex items-center bg-slate-100/90 p-1 rounded-2xl border border-slate-200 overflow-x-auto custom-scrollbar shrink-0 text-xs">
            <button onclick="setHealthFilter('ALL')" id="health-tab-ALL" class="btn-press health-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-white text-slate-800 shadow-sm whitespace-nowrap">
                All (<?php echo $totalSkus; ?>)
            </button>
            <button onclick="setHealthFilter('healthy')" id="health-tab-healthy" class="btn-press health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                Healthy (<?php echo $healthyStockCount; ?>)
            </button>
            <button onclick="setHealthFilter('low')" id="health-tab-low" class="btn-press health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                Low Stock (<?php echo $lowStockCount; ?>)
            </button>
            <button onclick="setHealthFilter('oos')" id="health-tab-oos" class="btn-press health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                Out of Stock (<?php echo $outOfStockCount; ?>)
            </button>
        </div>

        <!-- Right: Supplier, Sort, View Switcher -->
        <div class="flex flex-wrap items-center gap-2">
            <!-- Category Filter -->
            <select id="categoryFilter" onchange="onCategorySelectChange(this.value)" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-[#0091ea]/30 focus:border-[#0091ea] outline-none cursor-pointer">
                <option value="ALL">⚡ All Categories</option>
                <?php foreach($categories as $c): ?>
                    <option value="<?php echo htmlspecialchars($c['name']); ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <!-- Supplier Filter -->
            <select id="supplierFilter" onchange="applyFilters()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-[#0091ea]/30 focus:border-[#0091ea] outline-none cursor-pointer">
                <option value="ALL">🏢 All Suppliers</option>
                <?php foreach($suppliers as $s): ?>
                    <option value="<?php echo htmlspecialchars($s['name']); ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                <?php endforeach; ?>
            </select>

            <!-- Sort Select -->
            <select id="sortSelect" onchange="applyFilters()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-[#0091ea]/30 focus:border-[#0091ea] outline-none cursor-pointer">
                <option value="qty_asc">Stock: Low to High</option>
                <option value="qty_desc">Stock: High to Low</option>
                <option value="name_asc">Name: A to Z</option>
                <option value="name_desc">Name: Z to A</option>
                <option value="price_desc">Price: High to Low</option>
                <option value="cost_desc">Cost: High to Low</option>
                <option value="margin_desc">Margin: High to Low</option>
            </select>

            <!-- View Switcher -->
            <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200">
                <button onclick="setViewMode('table')" id="viewModeTableBtn" class="btn-press p-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm" title="Table View">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
                </button>
                <button onclick="setViewMode('grid')" id="viewModeGridBtn" class="btn-press p-1.5 rounded-lg text-xs font-bold transition-all text-slate-400 hover:text-slate-700" title="Card Grid View">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
                </button>
            </div>
            
            <!-- Quick Reset Pill (Hidden by default, shown when filters active) -->
            <button id="resetFiltersPill" onclick="resetAllFilters()" class="btn-press hidden px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-xl text-xs font-bold transition-all border border-rose-200">
                ✕ Reset
            </button>
        </div>

    </div>

</div>

<!-- ============================================== -->
<!-- 4. MAIN CONTENT AREA: TABLE & GRID VIEWS       -->
<!-- ============================================== -->

<!-- TABLE VIEW -->
<!-- MOBILE TOP QUICK PAGER (< 640px) -->
<div class="sm:hidden flex items-center justify-between px-4 py-2.5 bg-white border border-slate-200/90 rounded-2xl shadow-soft-xs mb-4 text-xs">
    <div class="text-slate-500 font-medium">
        Page <span id="mobileCurPage" class="font-bold text-slate-900">1</span> of <span id="mobileTotalPages" class="font-bold text-slate-900">1</span>
        (<span id="mobileTotalCount" class="font-mono font-bold text-slate-800">0</span> items)
    </div>
    <div class="flex items-center gap-1">
        <button id="mobilePrevBtn" onclick="changePage(-1)" class="btn-press px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-slate-700 text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed">
            &larr; Prev
        </button>
        <button id="mobileNextBtn" onclick="changePage(1)" class="btn-press px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-slate-700 text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed">
            Next &rarr;
        </button>
    </div>
</div>

<div id="tableViewContainer" class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl mb-6">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-max">
            <thead>
                <tr class="bg-slate-50/90 text-slate-500 text-[11px] uppercase tracking-wider border-b border-slate-200 font-extrabold">
                    <th class="px-5 py-4 w-16">Item</th>
                    <th class="px-5 py-4">Description</th>
                    <th class="px-5 py-4">Barcode</th>
                    <th class="px-5 py-4">Category</th>
                    <th class="px-5 py-4 text-center">Stock Level</th>
                    <th class="px-5 py-4 text-right">Cost (₱)</th>
                    <th class="px-5 py-4 text-right">Unit Price (₱)</th>
                    <th class="px-5 py-4 text-center w-28">Actions</th>
                </tr>
            </thead>
            <tbody id="inventoryTableBody" class="text-xs divide-y divide-slate-100 text-slate-700">
                <!-- Injected via JavaScript -->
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
        <button onclick="resetAllFilters()" class="btn-press mt-4 px-6 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition-all shadow-md">
            Reset Filters
        </button>
    </div>

    <!-- TABLE PAGINATION -->
    <div class="px-6 py-4 border-t border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row items-center justify-between gap-4">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="pageStart" class="font-bold text-slate-900">0</span> to <span id="pageEnd" class="font-bold text-slate-900">0</span> of <span id="totalEntries" class="font-bold text-slate-900">0</span> items
        </div>
        <div class="flex items-center gap-1.5">
            <button id="prevBtn" onclick="changePage(-1)" class="btn-press px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">
                &larr; Prev
            </button>
            <div id="pageNumbers" class="flex gap-1"></div>
            <button id="nextBtn" onclick="changePage(1)" class="btn-press px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">
                Next &rarr;
            </button>
        </div>
    </div>
</div>

<!-- GRID VIEW -->
<div id="gridViewContainer" class="hidden mb-6">
    <div id="inventoryGridBody" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
        <!-- Injected via JavaScript -->
    </div>
    
    <!-- Grid Empty State -->
    <div id="gridNoResultsBlock" class="hidden py-16 text-center bg-white rounded-3xl border border-slate-200 shadow-sm">
        <div class="w-16 h-16 mx-auto mb-3 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
        </div>
        <h4 class="text-sm font-extrabold text-slate-800">No items found</h4>
        <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">No inventory items match your current filter or search criteria.</p>
        <button onclick="resetAllFilters()" class="btn-press mt-4 px-6 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition-all shadow-md">
            Reset Filters
        </button>
    </div>

    <!-- Grid Pagination -->
    <div class="mt-6 px-6 py-4 layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-4">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="gridPageStart" class="font-bold text-slate-900">0</span> to <span id="gridPageEnd" class="font-bold text-slate-900">0</span> of <span id="gridTotalEntries" class="font-bold text-slate-900">0</span> items
        </div>
        <div class="flex items-center gap-1.5">
            <button id="gridPrevBtn" onclick="changePage(-1)" class="btn-press px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">
                &larr; Prev
            </button>
            <div id="gridPageNumbers" class="flex gap-1"></div>
            <button id="gridNextBtn" onclick="changePage(1)" class="btn-press px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">
                Next &rarr;
            </button>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 5. BARCODE LABEL SCANNER & PRINT MODAL         -->
<!-- ============================================== -->
<div id="barcodePrintModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="barcodePrintModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <div>
                <span class="text-[10px] font-black text-[#00c853] uppercase tracking-wider">Barcode Label</span>
                <h3 class="text-base font-extrabold text-slate-800">Print Barcode Label</h3>
            </div>
            <button onclick="closeModal('barcodePrintModal')" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-full hover:bg-slate-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <div class="p-6 text-center flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Label Preview Card -->
            <div id="printableLabel" class="border-2 border-dashed border-slate-300 p-6 rounded-2xl bg-white shadow-inner flex flex-col items-center justify-center relative">
                <div class="flex items-center gap-2 mb-2">
                    <img src="../assets/logo.png" alt="ANANE Logo" class="h-5 w-auto object-contain">
                    <span class="text-xs font-black uppercase text-slate-900 tracking-wider">ANANEO HUB</span>
                </div>
                <h4 id="labelItemName" class="text-sm font-black text-slate-900 mb-0.5 max-w-[280px] truncate">Item Name</h4>
                <div class="flex items-center gap-2 mb-3">
                    <span id="labelCategory" class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Category</span>
                    <span class="text-slate-300">&bull;</span>
                    <span id="labelDate" class="text-[10px] font-mono text-slate-400"><?php echo date('Y-m-d'); ?></span>
                </div>
                
                <svg id="labelSvg" class="max-w-full my-2"></svg>

                <div class="flex items-center justify-between w-full mt-3 pt-2.5 border-t border-slate-200 text-xs">
                    <span class="font-mono text-[11px] font-bold text-slate-600" id="labelBarcodeText">0000000000</span>
                    <span class="font-black text-[#00c853] text-sm font-mono" id="labelPriceText">₱0.00</span>
                </div>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-between gap-3 shrink-0" style="flex-shrink: 0;">
            <button onclick="copyCurrentBarcode()" class="btn-press px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 font-bold rounded-xl text-xs border border-slate-200 transition-colors flex items-center gap-1.5 shadow-xs">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
                Copy Barcode
            </button>
            <div class="flex gap-2">
                <button onclick="closeModal('barcodePrintModal')" class="btn-press px-4 py-2 text-slate-600 font-bold hover:bg-slate-200 rounded-xl text-xs transition-colors">Close</button>
                <button onclick="printBarcodeLabel()" class="btn-press btn-action-primary px-6 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] text-white font-extrabold rounded-xl text-xs shadow-md transition-all flex items-center gap-2 hover:opacity-95">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                    Print Label
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 6. ADD SOLAR INVENTORY MODAL                   -->
<!-- ============================================== -->
<div id="addInventoryModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-3xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="modalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-white shrink-0">
            <div>
                <span class="text-[10px] font-black text-[#00c853] uppercase tracking-wider">Inventory</span>
                <h3 class="text-xl font-black text-slate-900">Add Equipment</h3>
                <p class="text-xs text-slate-400 mt-0.5">Add equipment details, supplier, pricing, and barcode.</p>
            </div>
            <button onclick="closeModal('addInventoryModal')" class="text-slate-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-full transition-colors">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
        
        <div class="p-6 overflow-y-auto custom-scrollbar flex-1 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <form id="addInventoryForm" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                
                <!-- Left: Hardware Photo Upload & Barcode Generator -->
                <div class="space-y-4">
                    <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Equipment Photo</label>
                    <div class="relative w-full h-48 bg-slate-50 rounded-2xl border-2 border-dashed border-slate-300 flex flex-col items-center justify-center overflow-hidden group hover:border-[#0091ea] transition-colors cursor-pointer" onclick="document.getElementById('imageInput').click()">
                        <img id="imgPreview" src="" class="w-full h-full object-contain hidden p-2">
                        <div id="imgPlaceholder" class="flex flex-col items-center text-slate-400 group-hover:text-[#0091ea]">
                            <svg class="w-10 h-10 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <span class="text-xs font-bold">Upload Image</span>
                            <span class="text-[10px] text-slate-400 mt-1">JPG, PNG, WEBP (Max 5MB)</span>
                        </div>
                        <input type="file" id="imageInput" name="image" accept="image/*" onchange="previewImage(event)" class="hidden">
                    </div>

                    <!-- Live Barcode Preview -->
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Barcode (Code 128)</label>
                            <button type="button" onclick="generateRandomBarcode()" class="text-[10px] font-bold text-[#0091ea] hover:underline flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                Regenerate
                            </button>
                        </div>
                        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 flex flex-col items-center justify-center min-h-[60px]">
                            <svg id="barcodeSvg" class="max-w-full hidden"></svg>
                            <span id="barcodePlaceholder" class="text-xs font-mono text-slate-400">Generating barcode...</span>
                        </div>
                    </div>
                </div>

                <!-- Right: Equipment Fields & Margin Calculator -->
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Item Name <span class="text-red-500">*</span></label>
                        <input type="text" name="item_name" required placeholder="e.g. Deye 8kW Hybrid Inverter SUN-8K-SG01LP1" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold text-slate-800">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <div class="flex justify-between items-center mb-1">
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Category <span class="text-red-500">*</span></label>
                                <button type="button" onclick="openModal('categoryModal')" class="text-[10px] text-[#0091ea] font-bold hover:underline">+ New</button>
                            </div>
                            <select name="category" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold text-slate-800">
                                <option value="">Select Category</option>
                                <?php foreach($categories as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c['name']); ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Supplier</label>
                            <select name="supplier_id" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold text-slate-800">
                                <option value="">Select Supplier</option>
                                <?php foreach($suppliers as $s): ?>
                                    <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Quantity, Cost, Price -->
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Initial Qty <span class="text-red-500">*</span></label>
                            <input type="number" name="quantity" required min="0" value="1" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-black text-slate-800 text-center">
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Cost ₱ <span class="text-red-500">*</span></label>
                            <input type="number" step="0.01" name="cost" id="inputCost" oninput="calcMarginLive()" required placeholder="0.00" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-black text-slate-800 text-center">
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Price ₱ <span class="text-red-500">*</span></label>
                            <input type="number" step="0.01" name="unit_price" id="inputPrice" oninput="calcMarginLive()" required placeholder="0.00" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-black text-slate-800 text-center">
                        </div>
                    </div>

                    <!-- Real-Time Gross Margin Indicator -->
                    <div id="liveMarginBox" class="p-3.5 bg-emerald-50/80 border border-emerald-200 rounded-2xl flex items-center justify-between text-xs transition-all">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-800 block">Gross Margin</span>
                            <span class="text-slate-500 text-[11px]">Retail markup</span>
                        </div>
                        <div class="text-right">
                            <span id="liveMarginAmt" class="font-black text-emerald-700 text-sm font-mono">₱0.00</span>
                            <span id="liveMarginPct" class="text-[10px] font-bold text-emerald-600 block">(0%)</span>
                        </div>
                    </div>

                </div>
            </form>
        </div>
        
        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-3 shrink-0">
            <button onclick="closeModal('addInventoryModal')" class="btn-press px-5 py-2.5 text-slate-600 font-bold hover:bg-slate-200 rounded-xl text-xs transition-colors">Cancel</button>
            <button type="submit" form="addInventoryForm" id="submitBtn" class="btn-press btn-action-primary px-8 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] text-white font-extrabold rounded-xl hover:from-[#00a846] hover:to-[#007bbd] shadow-md hover:shadow-lg transition-all text-xs flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                Save Equipment
            </button>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 6B. EDIT INVENTORY MODAL                        -->
<!-- ============================================== -->
<div id="editInventoryModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-3xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="editModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-white shrink-0">
            <div>
                <span class="text-[10px] font-black text-amber-500 uppercase tracking-wider">Inventory Manager</span>
                <h3 class="text-xl font-black text-slate-900">Edit Equipment</h3>
                <p class="text-xs text-slate-400 mt-0.5">Update equipment specifications, supplier, stock level, pricing, and barcode.</p>
            </div>
            <button onclick="closeModal('editInventoryModal')" class="text-slate-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-full transition-colors">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
        
        <div class="p-6 overflow-y-auto custom-scrollbar flex-1 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <form id="editInventoryForm" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="item_id" id="editItemId" value="">
                
                <!-- Left: Hardware Photo Upload & Barcode Generator -->
                <div class="space-y-4">
                    <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Equipment Photo</label>
                    <div class="relative w-full h-48 bg-slate-50 rounded-2xl border-2 border-dashed border-slate-300 flex flex-col items-center justify-center overflow-hidden group hover:border-[#0091ea] transition-colors cursor-pointer" onclick="document.getElementById('editImageInput').click()">
                        <img id="editImgPreview" src="" class="w-full h-full object-contain hidden p-2">
                        <div id="editImgPlaceholder" class="flex flex-col items-center text-slate-400 group-hover:text-[#0091ea]">
                            <svg class="w-10 h-10 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <span class="text-xs font-bold">Replace Image</span>
                            <span class="text-[10px] text-slate-400 mt-1">Leave empty to keep current photo</span>
                        </div>
                        <input type="file" id="editImageInput" name="image" accept="image/*" onchange="previewEditImage(event)" class="hidden">
                    </div>

                    <!-- Live Barcode -->
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Barcode (Code 128)</label>
                            <button type="button" onclick="generateRandomEditBarcode()" class="text-[10px] font-bold text-[#0091ea] hover:underline flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                Generate New
                            </button>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="barcode" id="editBarcode" oninput="renderEditBarcode(this.value)" placeholder="10-digit barcode" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-mono font-bold text-slate-800">
                        </div>
                        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 flex flex-col items-center justify-center min-h-[60px]">
                            <svg id="editBarcodeSvg" class="max-w-full hidden"></svg>
                            <span id="editBarcodePlaceholder" class="text-xs font-mono text-slate-400">Barcode preview</span>
                        </div>
                    </div>
                </div>

                <!-- Right: Equipment Fields & Margin Calculator -->
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Item Name <span class="text-red-500">*</span></label>
                        <input type="text" name="item_name" id="editItemName" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold text-slate-800">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <div class="flex justify-between items-center mb-1">
                                <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider">Category <span class="text-red-500">*</span></label>
                                <button type="button" onclick="openModal('categoryModal')" class="text-[10px] text-[#0091ea] font-bold hover:underline">+ New</button>
                            </div>
                            <select name="category" id="editCategory" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold text-slate-800">
                                <option value="">Select Category</option>
                                <?php foreach($categories as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c['name']); ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Supplier</label>
                            <select name="supplier_id" id="editSupplierId" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold text-slate-800">
                                <option value="">Select Supplier</option>
                                <?php foreach($suppliers as $s): ?>
                                    <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Quantity, Cost, Price -->
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Stock Level <span class="text-red-500">*</span></label>
                            <input type="number" name="quantity" id="editQuantity" required min="0" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-black text-slate-800 text-center">
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Cost ₱ <span class="text-red-500">*</span></label>
                            <input type="number" step="0.01" name="cost" id="editCost" oninput="calcEditMarginLive()" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-black text-slate-800 text-center">
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Price ₱ <span class="text-red-500">*</span></label>
                            <input type="number" step="0.01" name="unit_price" id="editUnitPrice" oninput="calcEditMarginLive()" required class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-black text-slate-800 text-center">
                        </div>
                    </div>

                    <!-- Real-Time Gross Margin Indicator -->
                    <div id="editLiveMarginBox" class="p-3.5 bg-emerald-50/80 border border-emerald-200 rounded-2xl flex items-center justify-between text-xs transition-all">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-800 block">Gross Margin</span>
                            <span class="text-slate-500 text-[11px]">Retail markup</span>
                        </div>
                        <div class="text-right">
                            <span id="editLiveMarginAmt" class="font-black text-emerald-700 text-sm font-mono">₱0.00</span>
                            <span id="editLiveMarginPct" class="text-[10px] font-bold text-emerald-600 block">(0%)</span>
                        </div>
                    </div>

                </div>
            </form>
        </div>
        
        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between shrink-0">
            <button type="button" onclick="confirmDeleteItem()" class="btn-press px-4 py-2.5 text-rose-600 hover:bg-rose-50 border border-rose-200 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5 shadow-xs">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                Delete Item
            </button>
            <div class="flex items-center gap-2">
                <button onclick="closeModal('editInventoryModal')" class="btn-press px-5 py-2.5 text-slate-600 font-bold hover:bg-slate-200 rounded-xl text-xs transition-colors">Cancel</button>
                <button type="submit" form="editInventoryForm" id="editSubmitBtn" class="btn-press btn-action-primary px-8 py-2.5 bg-gradient-to-r from-amber-500 to-[#0091ea] text-white font-extrabold rounded-xl hover:opacity-95 shadow-md hover:shadow-lg transition-all text-xs flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                    Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 7. MANAGE CATEGORIES MODAL                     -->
<!-- ============================================== -->
<div id="categoryModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="categoryModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white shrink-0" style="flex-shrink: 0;">
            <div>
                <span class="text-[10px] font-black text-[#0091ea] uppercase tracking-wider">Inventory</span>
                <h3 class="text-base font-extrabold text-slate-900">Categories</h3>
            </div>
            <button onclick="closeModal('categoryModal')" class="text-slate-400 hover:text-red-500 hover:bg-red-50 p-1.5 rounded-full transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
        
        <div class="p-6 flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <form id="addCategoryForm" class="flex gap-2 mb-4">
                <input type="text" name="name" placeholder="e.g. Inverters, Panels, Batteries, Racking" required class="flex-1 px-4 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea] outline-none text-xs font-semibold">
                <button type="submit" class="btn-press bg-[#0091ea] hover:bg-[#007bbd] text-white px-5 py-2 rounded-xl font-bold text-xs transition-colors shrink-0 shadow-xs">+ Add</button>
            </form>

            <ul id="categoryList" class="max-h-72 overflow-y-auto divide-y divide-slate-100 custom-scrollbar text-xs">
                <?php foreach($categories as $c): ?>
                    <li class="py-2.5 px-1 flex justify-between items-center group" id="cat-row-<?php echo $c['id']; ?>">
                        <span class="font-bold text-slate-700 cat-text"><?php echo htmlspecialchars($c['name']); ?></span>
                        <div class="flex gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                            <button onclick="editCategory(<?php echo $c['id']; ?>, '<?php echo addslashes($c['name']); ?>')" class="p-1.5 text-slate-400 hover:text-[#0091ea] hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                            </button>
                            <button onclick="deleteCategory(<?php echo $c['id']; ?>)" class="p-1.5 text-slate-400 hover:text-red-500 hover:bg-red-50 rounded-lg transition-colors" title="Delete">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- JAVASCRIPT: LOGIC & CLIENT-SIDE RENDERING      -->
<!-- ============================================== -->
<script>
    // Master data in-memory
    let inventoryData = <?php echo json_encode($inventoryData); ?>;
    
    // UI State
    let currentPage = 1;
    const rowsPerPage = 10;
    let currentCategory = 'ALL';
    let currentHealthFilter = 'ALL'; // 'ALL' or 'low'
    let currentViewMode = 'table'; // 'table' or 'grid'

    // Toast configuration
    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer);
            toast.addEventListener('mouseleave', Swal.resumeTimer);
        }
    });

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', () => {
        applyFilters();
        generateRandomBarcode();
    });

    // View Mode Toggle
    function setViewMode(mode) {
        currentViewMode = mode;
        const tableContainer = document.getElementById('tableViewContainer');
        const gridContainer = document.getElementById('gridViewContainer');
        const tableBtn = document.getElementById('viewModeTableBtn');
        const gridBtn = document.getElementById('viewModeGridBtn');

        if (mode === 'grid') {
            tableContainer.classList.add('hidden');
            gridContainer.classList.remove('hidden');
            gridBtn.className = "p-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm";
            tableBtn.className = "p-1.5 rounded-lg text-xs font-bold transition-all text-slate-400 hover:text-slate-700";
        } else {
            gridContainer.classList.add('hidden');
            tableContainer.classList.remove('hidden');
            tableBtn.className = "p-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm";
            gridBtn.className = "p-1.5 rounded-lg text-xs font-bold transition-all text-slate-400 hover:text-slate-700";
        }
        applyFilters();
    }

    // Keyboard Shortcut '/' for Instant Omni-Search
    document.addEventListener('keydown', (e) => {
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault();
            const search = document.getElementById('searchInput');
            if (search) {
                search.focus();
                search.select();
            }
        }
    });

    // Category Filter Handler
    function onCategorySelectChange(cat) {
        currentCategory = cat || 'ALL';
        currentPage = 1;
        applyFilters();
    }

    function setCategoryFilter(cat) {
        const catEl = document.getElementById('categoryFilter');
        if (catEl) catEl.value = cat || 'ALL';
        currentCategory = cat || 'ALL';
        currentPage = 1;
        applyFilters();
    }

    // Health Quick Filter Handler ('ALL', 'healthy', 'low', 'oos')
    function setHealthFilter(type) {
        currentHealthFilter = type;

        // Update health tab buttons
        const tabs = [
            { id: 'health-tab-ALL', type: 'ALL' },
            { id: 'health-tab-healthy', type: 'healthy' },
            { id: 'health-tab-low', type: 'low' },
            { id: 'health-tab-oos', type: 'oos' }
        ];

        tabs.forEach(tab => {
            const el = document.getElementById(tab.id);
            if (!el) return;
            if (tab.type === type) {
                el.className = "health-tab px-3 py-1.5 rounded-xl font-black transition-all bg-white text-slate-900 shadow-sm whitespace-nowrap flex items-center gap-1.5 ring-1 ring-slate-200/60";
            } else {
                el.className = "health-tab px-3 py-1.5 rounded-xl font-bold transition-all text-slate-600 hover:text-slate-900 whitespace-nowrap flex items-center gap-1.5";
            }
        });

        currentPage = 1;
        applyFilters();
    }

    // Reset All Filters
    function resetAllFilters() {
        document.getElementById('searchInput').value = '';
        document.getElementById('clearSearchBtn').classList.add('hidden');
        document.getElementById('supplierFilter').value = 'ALL';
        document.getElementById('sortSelect').value = 'qty_asc';
        currentHealthFilter = 'ALL';
        setHealthFilter('ALL');
        const catEl = document.getElementById('categoryFilter'); if (catEl) catEl.value = 'ALL';
        setCategoryFilter('ALL');
    }

    // Clear Search Input
    function clearSearch() {
        document.getElementById('searchInput').value = '';
        document.getElementById('clearSearchBtn').classList.add('hidden');
        currentPage = 1;
        applyFilters();
    }

    document.getElementById('searchInput').addEventListener('input', function() {
        const btn = document.getElementById('clearSearchBtn');
        if (this.value.trim() !== '') {
            btn.classList.remove('hidden');
        } else {
            btn.classList.add('hidden');
        }
        currentPage = 1;
        applyFilters();
    });

    // Core Filtering, Sorting & Pagination Pipeline
    function applyFilters() {
        const query = document.getElementById('searchInput').value.trim().toLowerCase();
        const supFilter = document.getElementById('supplierFilter').value;
        const sortVal = document.getElementById('sortSelect').value;

        // Manage Reset Pill Visibility
        const resetPill = document.getElementById('resetFiltersPill');
        const isFiltered = (query !== '' || supFilter !== 'ALL' || sortVal !== 'qty_asc' || currentCategory !== 'ALL' || currentHealthFilter !== 'ALL');
        if (resetPill) {
            if (isFiltered) resetPill.classList.remove('hidden');
            else resetPill.classList.add('hidden');
        }

        // 1. Filter
        let filtered = inventoryData.filter(item => {
            // Search text match
            const matchSearch = (
                item.item_name.toLowerCase().includes(query) ||
                (item.barcode && item.barcode.toLowerCase().includes(query)) ||
                (item.supplier_name && item.supplier_name.toLowerCase().includes(query)) ||
                (item.category && item.category.toLowerCase().includes(query))
            );

            // Category match
            const matchCategory = (currentCategory === 'ALL' || item.category === currentCategory);

            // Supplier match
            const matchSupplier = (supFilter === 'ALL' || item.supplier_name === supFilter);

            // Health filter match
            let matchHealth = true;
            if (currentHealthFilter === 'healthy') {
                matchHealth = (item.quantity > 10);
            } else if (currentHealthFilter === 'low') {
                matchHealth = (item.quantity > 0 && item.quantity <= 10);
            } else if (currentHealthFilter === 'oos') {
                matchHealth = (item.quantity <= 0);
            }

            return matchSearch && matchCategory && matchSupplier && matchHealth;
        });

        // 2. Sort
        filtered.sort((a, b) => {
            switch(sortVal) {
                case 'qty_asc': return a.quantity - b.quantity;
                case 'qty_desc': return b.quantity - a.quantity;
                case 'name_asc': return a.item_name.localeCompare(b.item_name);
                case 'name_desc': return b.item_name.localeCompare(a.item_name);
                case 'price_desc': return b.unit_price - a.unit_price;
                case 'cost_desc': return b.cost - a.cost;
                case 'margin_desc': return b.margin - a.margin;
                default: return 0;
            }
        });

        // 3. Paginate
        const totalEntries = filtered.length;
        const totalPages = Math.ceil(totalEntries / rowsPerPage);

        if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const startIndex = (currentPage - 1) * rowsPerPage;
        const endIndex = Math.min(startIndex + rowsPerPage, totalEntries);
        const pageItems = filtered.slice(startIndex, endIndex);

        // 4. Render Table or Grid View
        if (currentViewMode === 'table') {
            renderTableView(pageItems, totalEntries, startIndex, endIndex, totalPages);
        } else {
            renderGridView(pageItems, totalEntries, startIndex, endIndex, totalPages);
        }
    }

    // Helper: Category Badge Styling
    function getCategoryBadge(cat) {
        const c = (cat || '').toLowerCase();
        if (c.includes('panel') || c.includes('pv')) {
            return `<span class="craft-badge-emerald font-bold text-[10px]">☀️ ${cat}</span>`;
        }
        if (c.includes('inverter') || c.includes('hybrid')) {
            return `<span class="craft-badge-blue font-bold text-[10px]">⚡ ${cat}</span>`;
        }
        if (c.includes('battery') || c.includes('storage') || c.includes('lifepo4')) {
            return `<span class="craft-badge-amber font-bold text-[10px]">🔋 ${cat}</span>`;
        }
        if (c.includes('mount') || c.includes('rack')) {
            return `<span class="craft-badge-neutral font-bold text-[10px]">🔩 ${cat}</span>`;
        }
        return `<span class="craft-badge-neutral font-bold text-[10px]">${cat || 'General'}</span>`;
    }

    // Render Table View
    function renderTableView(items, total, start, end, totalPages) {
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
                
                // Stock buffer calculation (benchmark 25 units for 100% capacity)
                const percent = Math.min(100, Math.round((item.quantity / 25) * 100));
                let statusBadge = '';
                let meterColor = '';
                if (item.quantity <= 0) {
                    statusBadge = `<span class="craft-badge-rose font-bold text-[10px]"><span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Out of Stock</span>`;
                    meterColor = 'bg-rose-500';
                } else if (item.quantity <= 10) {
                    statusBadge = `<span class="craft-badge-amber font-bold text-[10px]"><span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>Low: ${item.quantity} Left</span>`;
                    meterColor = 'bg-amber-500';
                } else {
                    statusBadge = `<span class="craft-badge-emerald font-bold text-[10px]"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>${item.quantity} in Stock</span>`;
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
                        <span onclick="openEditModal(${item.id})" class="font-extrabold text-slate-900 block text-xs truncate max-w-xs hover:text-[#0091ea] cursor-pointer transition-colors" title="Click to edit: ${item.item_name}">${item.item_name}</span>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="text-[10px] text-slate-400 font-mono">SKU #${item.id}</span>
                            <span class="text-slate-300">&bull;</span>
                            <span class="text-[10px] text-slate-500 font-medium truncate max-w-[140px]">${item.supplier_name}</span>
                        </div>
                    </td>
                    <td class="px-5 py-3.5">
                        <div class="inline-flex items-center gap-1.5">
                            <button onclick="openBarcodeModal(${item.id})" class="btn-press inline-flex items-center gap-1 font-mono text-[11px] font-bold text-slate-700 bg-slate-100/90 hover:bg-[#0091ea]/10 hover:text-[#0091ea] px-2.5 py-1 rounded-xl border border-slate-200 hover:border-[#0091ea]/30 transition-all shadow-xs" title="Print Barcode">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
                                ${item.barcode || '—'}
                            </button>
                            ${item.barcode ? `
                                <button onclick="copyBarcode('${item.barcode}')" class="btn-press p-1 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 transition-colors" title="Copy Barcode">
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
                            <div>${statusBadge}</div>
                            <div class="w-20 bg-slate-100 h-1.5 rounded-full overflow-hidden mt-1.5 shadow-inner">
                                <div class="${meterColor} h-full rounded-full transition-all duration-500" style="width: ${item.quantity <= 0 ? 0 : Math.max(10, percent)}%"></div>
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-3.5 text-right font-mono font-bold text-slate-500">
                        ₱${item.cost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
                    </td>
                    <td class="px-5 py-3.5 text-right font-mono font-black text-slate-900">
                        ₱${item.unit_price.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
                    </td>
                    <td class="px-5 py-3.5 text-center">
                        <div class="flex items-center justify-center gap-1.5">
                            <button onclick="openEditModal(${item.id})" class="btn-press p-1.5 rounded-lg text-slate-400 hover:text-amber-500 hover:bg-amber-50 transition-colors" title="Edit Equipment">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                            </button>
                            <a href="stock_operations.php?search=${encodeURIComponent(item.item_name)}" class="btn-press p-1.5 rounded-lg text-slate-400 hover:text-[#00c853] hover:bg-emerald-50 transition-colors" title="Adjust Stock">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" /></svg>
                            </a>
                            <button onclick="openBarcodeModal(${item.id})" class="btn-press p-1.5 rounded-lg text-slate-400 hover:text-[#0091ea] hover:bg-blue-50 transition-colors" title="Print Barcode">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Pagination indicators
        document.getElementById('pageStart').textContent = total === 0 ? 0 : start + 1;
        document.getElementById('pageEnd').textContent = end;
        document.getElementById('totalEntries').textContent = total;

        document.getElementById('prevBtn').disabled = currentPage === 1;
        document.getElementById('nextBtn').disabled = currentPage === totalPages || totalPages === 0;

        renderPaginationNumbers('pageNumbers', totalPages);
        updateMobileQuickPager(total, totalPages);
    }

    // Render Grid View
    function renderGridView(items, total, start, end, totalPages) {
        const gridBody = document.getElementById('inventoryGridBody');
        const emptyBlock = document.getElementById('gridNoResultsBlock');
        gridBody.innerHTML = '';

        if (items.length === 0) {
            emptyBlock.classList.remove('hidden');
        } else {
            emptyBlock.classList.add('hidden');
            items.forEach(item => {
                const card = document.createElement('div');
                card.className = 'layer-surface p-5 border border-slate-200/90 shadow-soft-sm hover:shadow-soft-lg transition-all duration-300 group flex flex-col justify-between hover:-translate-y-1 relative overflow-hidden rounded-2xl bg-white';
                
                const percent = Math.min(100, Math.max(5, (item.quantity / 25) * 100));
                let stockClass = item.quantity <= 10 ? 'bg-rose-500' : 'bg-[#00c853]';
                let stockBadge = item.quantity <= 0 ? 'craft-badge-rose' : (item.quantity <= 10 ? 'craft-badge-amber' : 'craft-badge-emerald');

                card.innerHTML = `
                    <div>
                        <div class="relative w-full h-40 rounded-2xl bg-slate-50 border border-slate-100 overflow-hidden mb-4 flex items-center justify-center">
                            ${item.image_path 
                                ? `<img src="../${item.image_path}" alt="" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">` 
                                : `<div class="text-slate-300 text-3xl font-black">PV</div>`}
                            <div class="absolute top-2.5 left-2.5">
                                ${getCategoryBadge(item.category)}
                            </div>
                            <div class="absolute top-2.5 right-2.5 flex items-center gap-1">
                                <button onclick="openEditModal(${item.id})" class="btn-press p-1.5 rounded-xl bg-white/95 backdrop-blur-md shadow-sm text-slate-600 hover:text-amber-500 transition-colors" title="Edit Equipment">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                </button>
                                <button onclick="openBarcodeModal(${item.id})" class="btn-press p-1.5 rounded-xl bg-white/95 backdrop-blur-md shadow-sm text-slate-600 hover:text-[#0091ea] transition-colors" title="Print Barcode">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
                                </button>
                            </div>
                        </div>

                        <h4 onclick="openEditModal(${item.id})" class="font-extrabold text-slate-900 text-sm mb-1 line-clamp-1 hover:text-[#0091ea] cursor-pointer transition-colors" title="Click to edit: ${item.item_name}">${item.item_name}</h4>
                        <div class="flex items-center justify-between text-[11px] text-slate-400 font-mono mb-3">
                            <span class="inline-flex items-center gap-1 hover:text-slate-700 cursor-pointer" onclick="copyBarcode('${item.barcode}')" title="Click to copy barcode">
                                #${item.barcode || 'NO-BARCODE'}
                            </span>
                            <span class="truncate max-w-[120px] font-sans font-medium text-slate-500">${item.supplier_name}</span>
                        </div>

                        <div class="mb-4 bg-slate-50 p-3 rounded-2xl border border-slate-100">
                            <div class="flex justify-between items-center text-xs font-bold mb-1.5">
                                <span class="text-slate-500 text-[11px]">Stock Level:</span>
                                <span class="${stockBadge} font-bold text-[10px]">${item.quantity <= 0 ? 'Out of Stock' : (item.quantity <= 10 ? 'Low: ' + item.quantity + ' Left' : item.quantity + ' in Stock')}</span>
                            </div>
                            <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                                <div class="${stockClass} h-full rounded-full transition-all duration-500" style="width: ${item.quantity <= 0 ? 0 : percent}%"></div>
                            </div>
                        </div>

                        <!-- Margin Spread Box -->
                        <div class="grid grid-cols-2 gap-2 mb-3 text-xs bg-slate-50/60 p-2.5 rounded-xl border border-slate-100">
                            <div>
                                <span class="text-[10px] text-slate-400 font-bold block uppercase">Cost</span>
                                <span class="font-mono font-bold text-slate-600">₱${item.cost.toLocaleString('en-US', {minimumFractionDigits: 2})}</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] text-emerald-700 font-bold block uppercase">Margin</span>
                                <span class="font-mono font-extrabold text-emerald-700">+₱${item.margin.toLocaleString('en-US', {minimumFractionDigits: 2})}</span>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] uppercase font-black text-slate-400 block">Retail Price</span>
                            <span class="text-base font-black text-slate-900 font-mono">₱${item.unit_price.toLocaleString('en-US', {minimumFractionDigits: 2})}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button onclick="openEditModal(${item.id})" class="btn-press px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-amber-500 hover:text-white text-slate-700 text-xs font-bold transition-all flex items-center gap-1 shadow-xs" title="Edit Equipment">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                Edit
                            </button>
                            <a href="stock_operations.php?search=${encodeURIComponent(item.item_name)}" class="btn-press px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-[#00c853] hover:text-white text-slate-700 text-xs font-bold transition-all flex items-center gap-1 shadow-xs">
                                Stock
                            </a>
                        </div>
                    </div>
                `;
                gridBody.appendChild(card);
            });
        }

        // Pagination indicators for Grid
        document.getElementById('gridPageStart').textContent = total === 0 ? 0 : start + 1;
        document.getElementById('gridPageEnd').textContent = end;
        document.getElementById('gridTotalEntries').textContent = total;

        document.getElementById('gridPrevBtn').disabled = currentPage === 1;
        document.getElementById('gridNextBtn').disabled = currentPage === totalPages || totalPages === 0;

        renderPaginationNumbers('gridPageNumbers', totalPages);
        updateMobileQuickPager(total, totalPages);
    }

    // Pagination numbers generator
    function renderPaginationNumbers(elementId, totalPages) {
        const container = document.getElementById(elementId);
        if (!container) return;
        container.innerHTML = '';

        let startPage = Math.max(1, currentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.className = `btn-press w-7 h-7 rounded-lg font-bold text-xs transition-colors ${
                i === currentPage 
                    ? 'bg-[#0091ea] text-white border border-[#0091ea]' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => {
                currentPage = i;
                applyFilters();
            };
            container.appendChild(btn);
        }
    }

    function updateMobileQuickPager(total, totalPages) {
        const curEl = document.getElementById('mobileCurPage');
        const totEl = document.getElementById('mobileTotalPages');
        const cntEl = document.getElementById('mobileTotalCount');
        const prevBtn = document.getElementById('mobilePrevBtn');
        const nextBtn = document.getElementById('mobileNextBtn');

        if (curEl) curEl.textContent = totalPages > 0 ? currentPage : 0;
        if (totEl) totEl.textContent = totalPages;
        if (cntEl) cntEl.textContent = total.toLocaleString();

        if (prevBtn) prevBtn.disabled = currentPage === 1 || totalPages === 0;
        if (nextBtn) nextBtn.disabled = currentPage === totalPages || totalPages === 0;
    }

    function changePage(direction) {
        currentPage += direction;
        applyFilters();
    }

    // ==============================================
    // MODAL & BARCODE LOGIC
    // ==============================================
    function openModal(id) { 
        document.getElementById(id).classList.remove('hidden'); 
        document.getElementById(id).classList.add('flex'); 
        const inner = id === 'categoryModal' ? 'categoryModalContent' : (id === 'barcodePrintModal' ? 'barcodePrintModalContent' : (id === 'editInventoryModal' ? 'editModalContent' : 'modalContent'));
        setTimeout(() => document.getElementById(inner).classList.remove('scale-95'), 10);
        if (id === 'addInventoryModal') {
            generateRandomBarcode();
        }
    }

    function closeModal(id) { 
        const inner = id === 'categoryModal' ? 'categoryModalContent' : (id === 'barcodePrintModal' ? 'barcodePrintModalContent' : (id === 'editInventoryModal' ? 'editModalContent' : 'modalContent'));
        document.getElementById(inner).classList.add('scale-95');
        setTimeout(() => { 
            document.getElementById(id).classList.add('hidden'); 
            document.getElementById(id).classList.remove('flex'); 
            if(id === 'addInventoryModal') {
                resetImagePreview();
                document.getElementById('barcodeSvg').classList.add('hidden');
                document.getElementById('barcodePlaceholder').classList.remove('hidden');
            } else if (id === 'editInventoryModal') {
                resetEditImagePreview();
                document.getElementById('editBarcodeSvg').classList.add('hidden');
                document.getElementById('editBarcodePlaceholder').classList.remove('hidden');
            }
        }, 250);
    }

    // ==============================================
    // EDIT INVENTORY LOGIC & HELPERS
    // ==============================================
    function openEditModal(itemId) {
        const item = inventoryData.find(i => i.id === itemId);
        if (!item) {
            Toast.fire({ icon: 'error', title: 'Equipment item not found.' });
            return;
        }

        document.getElementById('editItemId').value = item.id;
        document.getElementById('editItemName').value = item.item_name || '';
        document.getElementById('editCategory').value = item.category || '';
        document.getElementById('editSupplierId').value = item.supplier_id || '';
        document.getElementById('editQuantity').value = item.quantity;
        document.getElementById('editCost').value = parseFloat(item.cost || 0).toFixed(2);
        document.getElementById('editUnitPrice').value = parseFloat(item.unit_price || 0).toFixed(2);
        document.getElementById('editBarcode').value = item.barcode || '';

        // Photo Preview
        const preview = document.getElementById('editImgPreview');
        const placeholder = document.getElementById('editImgPlaceholder');
        if (item.image_path) {
            preview.src = '../' + item.image_path;
            preview.classList.remove('hidden');
            placeholder.classList.add('hidden');
        } else {
            preview.src = '';
            preview.classList.add('hidden');
            placeholder.classList.remove('hidden');
        }
        document.getElementById('editImageInput').value = '';

        // Barcode Preview
        renderEditBarcode(item.barcode || '');

        // Margin calculation
        calcEditMarginLive();

        openModal('editInventoryModal');
    }

    function previewEditImage(event) {
        const input = event.target;
        const preview = document.getElementById('editImgPreview');
        const placeholder = document.getElementById('editImgPlaceholder');
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.classList.remove('hidden');
                placeholder.classList.add('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function resetEditImagePreview() {
        document.getElementById('editImgPreview').src = '';
        document.getElementById('editImgPreview').classList.add('hidden');
        document.getElementById('editImgPlaceholder').classList.remove('hidden');
        document.getElementById('editImageInput').value = '';
    }

    function generateRandomEditBarcode() {
        const barcode = Math.floor(1000000000 + Math.random() * 9000000000).toString();
        document.getElementById('editBarcode').value = barcode;
        renderEditBarcode(barcode);
    }

    function renderEditBarcode(value) {
        const svg = document.getElementById('editBarcodeSvg');
        const placeholder = document.getElementById('editBarcodePlaceholder');
        if (!value || !value.trim()) {
            svg.classList.add('hidden');
            placeholder.classList.remove('hidden');
            return;
        }

        try {
            JsBarcode(svg, value.trim(), {
                format: "CODE128",
                lineColor: "#0f172a",
                width: 1.5,
                height: 42,
                displayValue: true,
                fontSize: 12,
                margin: 0
            });
            svg.classList.remove('hidden');
            placeholder.classList.add('hidden');
        } catch (e) {
            svg.classList.add('hidden');
            placeholder.classList.remove('hidden');
        }
    }

    function calcEditMarginLive() {
        const cost = parseFloat(document.getElementById('editCost').value) || 0;
        const price = parseFloat(document.getElementById('editUnitPrice').value) || 0;
        const margin = price - cost;
        const marginPct = cost > 0 ? ((margin / cost) * 100).toFixed(1) : 0;

        const amtEl = document.getElementById('editLiveMarginAmt');
        const pctEl = document.getElementById('editLiveMarginPct');

        if (margin >= 0) {
            amtEl.className = "font-black text-emerald-700 text-sm";
            amtEl.textContent = "₱" + margin.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            pctEl.textContent = `(+${marginPct}%)`;
        } else {
            amtEl.className = "font-black text-rose-600 text-sm";
            amtEl.textContent = "-₱" + Math.abs(margin).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            pctEl.textContent = `(${marginPct}%)`;
        }
    }

    function confirmDeleteItem() {
        const itemId = parseInt(document.getElementById('editItemId').value);
        if (!itemId) return;
        const item = inventoryData.find(i => i.id === itemId);
        const itemName = item ? item.item_name : 'this item';

        AnaneAlert.confirmDelete('Equipment', `Are you sure you want to delete "${itemName}"? This item and its logged history will be removed.`, () => {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', itemId);

            fetch('api/manage_inventory.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    closeModal('editInventoryModal');
                    inventoryData = inventoryData.filter(i => i.id !== itemId);
                    applyFilters();
                    recalcSummaryKPIs();
                    Toast.fire({
                        icon: 'success',
                        title: data.message || 'Equipment deleted successfully',
                        iconColor: '#00c853'
                    });
                } else {
                    Toast.fire({
                        icon: 'error',
                        title: data.message || 'Failed to delete equipment'
                    });
                }
            })
            .catch(err => {
                console.error(err);
                Toast.fire({ icon: 'error', title: 'Network or server error' });
            });
        });
    }

    // Dynamic Recalculation for KPI Barometers
    function recalcSummaryKPIs() {
        let totalItems = 0;
        let totalCost = 0;
        let totalRetail = 0;
        let lowStock = 0;
        let outOfStock = 0;

        inventoryData.forEach(item => {
            const qty = parseInt(item.quantity) || 0;
            const cost = parseFloat(item.cost) || 0;
            const price = parseFloat(item.unit_price) || 0;

            totalItems += qty;
            totalCost += (cost * qty);
            totalRetail += (price * qty);

            if (qty <= 0) {
                outOfStock++;
            } else if (qty <= 10) {
                lowStock++;
            }
        });

        const totalSkus = inventoryData.length;
        const totalMargin = totalRetail - totalCost;
        const avgMarginPct = totalCost > 0 ? ((totalMargin / totalCost) * 100).toFixed(1) : 0;
        const avgUnitCost = totalItems > 0 ? (totalCost / totalItems) : 0;
        const alertsCount = lowStock + outOfStock;

        const kpiItems = document.getElementById('kpiTotalItems');
        if (kpiItems) kpiItems.textContent = totalItems.toLocaleString();

        const kpiSkus = document.getElementById('kpiTotalSkus');
        if (kpiSkus) kpiSkus.textContent = `${totalSkus.toLocaleString()} Active SKUs`;

        const kpiCost = document.getElementById('kpiTotalCost');
        if (kpiCost) kpiCost.textContent = `₱${totalCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

        const kpiAvgCost = document.getElementById('kpiAvgUnitCost');
        if (kpiAvgCost) kpiAvgCost.textContent = `₱${avgUnitCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})} avg/unit`;

        const kpiRetail = document.getElementById('kpiTotalRetail');
        if (kpiRetail) kpiRetail.textContent = `₱${totalRetail.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

        const kpiMargin = document.getElementById('kpiMarginBadge');
        if (kpiMargin) {
            kpiMargin.innerHTML = `
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" /></svg>
                +₱${totalMargin.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})} (+${avgMarginPct}%)
            `;
        }

        const kpiHealthCount = document.getElementById('kpiHealthCount');
        const kpiHealthUnit = document.getElementById('kpiHealthUnit');
        const kpiHealthSub = document.getElementById('kpiHealthSub');
        const kpiHealthBar = document.getElementById('kpiHealthBar');
        const kpiHealthIconBox = document.getElementById('kpiHealthIconBox');

        if (kpiHealthCount) {
            if (alertsCount > 0) {
                kpiHealthCount.textContent = alertsCount;
                kpiHealthCount.className = "text-2xl sm:text-3xl font-black text-rose-600 tracking-tight font-mono tabular-nums";
                if (kpiHealthUnit) {
                    kpiHealthUnit.textContent = "Alerts";
                    kpiHealthUnit.className = "text-xs font-bold text-rose-500";
                }
                if (kpiHealthBar) kpiHealthBar.className = "h-1 bg-gradient-to-r from-rose-500 to-amber-500 absolute top-0 left-0 right-0";
                if (kpiHealthIconBox) kpiHealthIconBox.className = "w-10 h-10 rounded-xl bg-rose-50 text-rose-600 group-hover:bg-rose-600 flex items-center justify-center shrink-0 group-hover:text-white transition-all shadow-xs";
                if (kpiHealthSub) {
                    kpiHealthSub.innerHTML = `
                        <button onclick="setHealthFilter('low')" class="btn-press craft-badge-rose hover:bg-rose-100 transition-colors cursor-pointer text-[10px]">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-ping"></span>
                            ${outOfStock} Out of stock &bull; ${lowStock} Low stock
                        </button>
                    `;
                }
            } else {
                kpiHealthCount.textContent = "100%";
                kpiHealthCount.className = "text-2xl sm:text-3xl font-black text-emerald-600 tracking-tight font-mono tabular-nums";
                if (kpiHealthUnit) {
                    kpiHealthUnit.textContent = "Healthy";
                    kpiHealthUnit.className = "text-xs font-bold text-emerald-600";
                }
                if (kpiHealthBar) kpiHealthBar.className = "h-1 bg-gradient-to-r from-emerald-500 to-teal-400 absolute top-0 left-0 right-0";
                if (kpiHealthIconBox) kpiHealthIconBox.className = "w-10 h-10 rounded-xl bg-emerald-50 text-[#00c853] group-hover:bg-[#00c853] flex items-center justify-center shrink-0 group-hover:text-white transition-all shadow-xs";
                if (kpiHealthSub) {
                    kpiHealthSub.innerHTML = `
                        <span class="craft-badge-emerald text-[10px]">
                            ✓ All items stocked
                        </span>
                    `;
                }
            }
        }
    }

    // Barcode Generation for Add Form
    function generateRandomBarcode() {
        const barcode = Math.floor(1000000000 + Math.random() * 9000000000).toString();
        renderBarcode(barcode);
    }

    function renderBarcode(value) {
        const svg = document.getElementById('barcodeSvg');
        const placeholder = document.getElementById('barcodePlaceholder');
        if (!value) return;

        try {
            JsBarcode(svg, value, {
                format: "CODE128",
                lineColor: "#0f172a",
                width: 1.5,
                height: 42,
                displayValue: true,
                fontSize: 12,
                margin: 0
            });
            svg.classList.remove('hidden');
            placeholder.classList.add('hidden');
        } catch (e) {
            console.error("Barcode generation error", e);
        }
    }

    // Live Margin Calculator in Add Form
    function calcMarginLive() {
        const cost = parseFloat(document.getElementById('inputCost').value) || 0;
        const price = parseFloat(document.getElementById('inputPrice').value) || 0;
        const margin = price - cost;
        const marginPct = cost > 0 ? ((margin / cost) * 100).toFixed(1) : 0;

        const amtEl = document.getElementById('liveMarginAmt');
        const pctEl = document.getElementById('liveMarginPct');

        if (margin >= 0) {
            amtEl.className = "font-black text-emerald-700 text-sm";
            amtEl.textContent = "₱" + margin.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            pctEl.textContent = `(+${marginPct}%)`;
        } else {
            amtEl.className = "font-black text-rose-600 text-sm";
            amtEl.textContent = "-₱" + Math.abs(margin).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            pctEl.textContent = `(${marginPct}%)`;
        }
    }

    // Barcode Clipboard Helpers
    let currentModalBarcode = '';

    function copyBarcode(barcode) {
        if (!barcode || barcode === '—' || barcode === 'N/A') {
            Toast.fire({ icon: 'info', title: 'No barcode to copy' });
            return;
        }
        navigator.clipboard.writeText(barcode).then(() => {
            Toast.fire({
                icon: 'success',
                title: `Copied: ${barcode}`,
                iconColor: '#00c853'
            });
        }).catch(() => {
            const el = document.createElement('textarea');
            el.value = barcode;
            document.body.appendChild(el);
            el.select();
            document.execCommand('copy');
            document.body.removeChild(el);
            Toast.fire({
                icon: 'success',
                title: `Copied: ${barcode}`,
                iconColor: '#00c853'
            });
        });
    }

    function copyCurrentBarcode() {
        if (!currentModalBarcode) {
            Toast.fire({ icon: 'warning', title: 'No barcode available' });
            return;
        }
        copyBarcode(currentModalBarcode);
    }

    // Open Barcode Label Modal
    function openBarcodeModal(itemId) {
        const item = inventoryData.find(i => i.id === itemId);
        if (!item) return;

        currentModalBarcode = item.barcode || '';
        document.getElementById('labelItemName').textContent = item.item_name;
        document.getElementById('labelCategory').textContent = item.category;
        document.getElementById('labelBarcodeText').textContent = item.barcode || 'N/A';
        document.getElementById('labelPriceText').textContent = '₱' + item.unit_price.toLocaleString('en-US', {minimumFractionDigits: 2});

        const svg = document.getElementById('labelSvg');
        if (item.barcode) {
            JsBarcode(svg, item.barcode, {
                format: "CODE128",
                lineColor: "#0f172a",
                width: 2,
                height: 48,
                displayValue: true,
                fontSize: 13,
                margin: 5
            });
            svg.classList.remove('hidden');
        } else {
            svg.classList.add('hidden');
        }

        openModal('barcodePrintModal');
    }

    // Print Barcode Label
    function printBarcodeLabel() {
        const printContent = document.getElementById('printableLabel').innerHTML;
        const printWindow = window.open('', '', 'width=600,height=500');
        printWindow.document.write(`
            <html>
                <head>
                    <title>Print Label - Ananeo Hub</title>
                    <style>
                        body { font-family: sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
                        .label-box { border: 2px dashed #94a3b8; padding: 20px; border-radius: 12px; text-align: center; max-width: 350px; }
                    </style>
                </head>
                <body>
                    <div class="label-box">
                        ${printContent}
                    </div>
                    <script>
                        window.onload = function() { window.print(); window.close(); }
                    <\/script>
                </body>
            </html>
        `);
        printWindow.document.close();
    }

    // Image Upload Preview
    function previewImage(event) {
        const input = event.target;
        const preview = document.getElementById('imgPreview');
        const placeholder = document.getElementById('imgPlaceholder');
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.classList.remove('hidden');
                placeholder.classList.add('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function resetImagePreview() {
        document.getElementById('imgPreview').src = '';
        document.getElementById('imgPreview').classList.add('hidden');
        document.getElementById('imgPlaceholder').classList.remove('hidden');
        document.getElementById('imageInput').value = '';
    }

    // Export Inventory to CSV
    function exportCSV() {
        if (inventoryData.length === 0) {
            Toast.fire({ icon: 'warning', title: 'No data to export.' });
            return;
        }

        let csv = "ID,Item Name,Barcode,Category,Supplier,Quantity,Cost,Unit Price,Gross Margin,Margin %\n";
        inventoryData.forEach(row => {
            csv += `"${row.id}","${row.item_name.replace(/"/g, '""')}","${row.barcode}","${row.category}","${row.supplier_name.replace(/"/g, '""')}",${row.quantity},${row.cost},${row.unit_price},${row.margin},${row.margin_pct}%\n`;
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Ananeo_Inventory_${new Date().toISOString().slice(0,10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    }

    // ---- AJAX Add Inventory ----
    document.getElementById('addInventoryForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('submitBtn');
        const originalBtnHTML = btn.innerHTML;
        btn.innerHTML = 'Saving...';
        btn.disabled = true;

        const formData = new FormData(this);
        fetch('api/add_inventory.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                closeModal('addInventoryModal');
                this.reset();
                resetImagePreview();

                const cost = parseFloat(data.item.cost) || 0;
                const price = parseFloat(data.item.unit_price) || 0;

                // Push to in-memory array
                const newItem = {
                    id: data.item.id,
                    item_name: data.item.item_name,
                    image_path: data.item.image_path,
                    barcode: data.item.barcode,
                    category: data.item.category || 'Uncategorized',
                    supplier_id: null,
                    supplier_name: data.item.supplier_name || '—',
                    quantity: parseInt(data.item.quantity) || 0,
                    cost: cost,
                    unit_price: price,
                    margin: price - cost,
                    margin_pct: cost > 0 ? parseFloat((((price - cost) / cost) * 100).toFixed(1)) : 0
                };

                inventoryData.unshift(newItem);
                currentPage = 1;
                applyFilters();
                recalcSummaryKPIs();

                Toast.fire({
                    icon: 'success',
                    title: 'Equipment added successfully',
                    iconColor: '#00c853'
                });
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to add item' });
            }
        })
        .catch(err => { 
            console.error(err); 
            Toast.fire({ icon: 'error', title: 'Network or server error.' }); 
        })
        .finally(() => { 
            btn.innerHTML = originalBtnHTML; 
            btn.disabled = false; 
        });
    });

    // ---- AJAX Edit Inventory ----
    document.getElementById('editInventoryForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('editSubmitBtn');
        const origHTML = btn.innerHTML;
        btn.innerHTML = `
            <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg> Saving...
        `;
        btn.disabled = true;

        const formData = new FormData(this);
        formData.append('action', 'edit');

        fetch('api/manage_inventory.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success && data.item) {
                closeModal('editInventoryModal');

                // Update in-memory inventoryData item
                const idx = inventoryData.findIndex(i => i.id === data.item.id);
                if (idx !== -1) {
                    inventoryData[idx] = data.item;
                }

                applyFilters();
                recalcSummaryKPIs();

                Toast.fire({
                    icon: 'success',
                    title: data.message || 'Equipment updated successfully',
                    iconColor: '#00c853'
                });
            } else {
                Toast.fire({
                    icon: 'error',
                    title: data.message || 'Failed to update equipment'
                });
            }
        })
        .catch(err => {
            console.error(err);
            Toast.fire({ icon: 'error', title: 'Network or server error.' });
        })
        .finally(() => {
            btn.innerHTML = origHTML;
            btn.disabled = false;
        });
    });

    // ---- AJAX Category Management ----
    document.getElementById('addCategoryForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        fetch('api/add_category.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                const ul = document.getElementById('categoryList');
                const li = document.createElement('li');
                li.className = 'py-2.5 px-1 flex justify-between items-center group';
                li.id = `cat-row-${data.id}`;
                li.innerHTML = `
                    <span class="font-bold text-slate-700 cat-text">${data.name}</span>
                    <div class="flex gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                        <button onclick="editCategory(${data.id}, '${data.name.replace(/'/g, "\\'")}')" class="p-1.5 text-slate-400 hover:text-[#0091ea] hover:bg-blue-50 rounded-lg transition-colors"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg></button>
                        <button onclick="deleteCategory(${data.id})" class="p-1.5 text-slate-400 hover:text-red-500 hover:bg-red-50 rounded-lg transition-colors"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg></button>
                    </div>
                `;
                ul.appendChild(li);

                // Append to Select dropdown
                const select = document.querySelector('#addInventoryForm select[name="category"]');
                const opt = document.createElement('option');
                opt.value = data.name;
                opt.textContent = data.name;
                select.appendChild(opt);

                this.reset();
                Toast.fire({ icon: 'success', title: 'Category added successfully', iconColor: '#00c853' });
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to add.' });
            }
        });
    });

    function editCategory(id, oldName) {
        Swal.fire({
            title: 'Edit Category',
            input: 'text',
            inputValue: oldName,
            showCancelButton: true,
            confirmButtonColor: '#0091ea',
            confirmButtonText: 'Save Changes',
            inputValidator: (value) => { if (!value) return 'Category name cannot be empty!' }
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('action', 'edit');
                formData.append('id', id);
                formData.append('name', result.value);

                fetch('api/manage_category.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        const row = document.getElementById(`cat-row-${id}`);
                        if (row) row.querySelector('.cat-text').innerText = result.value;

                        // Update in-memory items
                        inventoryData.forEach(i => {
                            if (i.category === oldName) i.category = result.value;
                        });
                        applyFilters();

                        // Update Add Form select option
                        const select = document.querySelector('#addInventoryForm select[name="category"]');
                        if (select) {
                            const opt = select.querySelector(`option[value="${oldName}"]`);
                            if (opt) { opt.value = result.value; opt.textContent = result.value; }
                        }

                        Toast.fire({ icon: 'success', title: 'Category updated', iconColor: '#00c853' });
                    }
                });
            }
        });
    }

    function deleteCategory(id) {
        AnaneAlert.confirmDelete('Category', "Items in this category will be reset to Uncategorized.", () => {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);

            fetch('api/manage_category.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    const row = document.getElementById(`cat-row-${id}`);
                    if (row) row.remove();

                    inventoryData.forEach(i => {
                        if (i.category === data.name) i.category = 'Uncategorized';
                    });
                    applyFilters();

                    Toast.fire({ icon: 'success', title: 'Category deleted', iconColor: '#00c853' });
                }
            });
        });
    }
</script>

<style>
    .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: #f8fafc; border-radius: 8px; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>

<?php require_once 'includes/footer.php'; ?>