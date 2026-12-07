<?php
// admin/suppliers.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { 
    header("Location: ../index.php"); 
    exit; 
}
require_once '../conn/conn.php';
$pageTitle = 'Tier-1 Suppliers & Vendors - Ananeo Hub';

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

// Fetch aggregated supplier intelligence
$suppliersQuery = "
    SELECT 
        s.*,
        COALESCE(inv.sku_count, 0) AS sku_count,
        COALESCE(inv.total_units_in_stock, 0) AS total_units_in_stock,
        COALESCE(inv.total_inventory_valuation, 0) AS total_inventory_valuation,
        COALESCE(po_agg.active_pos_count, 0) AS active_pos_count,
        COALESCE(po_agg.total_pos_count, 0) AS total_pos_count,
        COALESCE(po_agg.total_po_spent, 0) AS total_po_spent
    FROM suppliers s
    LEFT JOIN (
        SELECT 
            supplier_id, 
            COUNT(id) AS sku_count, 
            SUM(quantity) AS total_units_in_stock, 
            SUM(quantity * cost) AS total_inventory_valuation
        FROM inventory 
        WHERE supplier_id IS NOT NULL 
        GROUP BY supplier_id
    ) inv ON s.id = inv.supplier_id
    LEFT JOIN (
        SELECT 
            supplier_id, 
            COUNT(CASE WHEN status = 'Pending' THEN 1 END) AS active_pos_count, 
            COUNT(id) AS total_pos_count, 
            SUM(total_amount) AS total_po_spent
        FROM purchase_orders 
        WHERE supplier_id IS NOT NULL 
        GROUP BY supplier_id
    ) po_agg ON s.id = po_agg.supplier_id
    ORDER BY s.id DESC
";

$suppliersResult = $conn->query($suppliersQuery);
$suppliersList = [];
$totalSkusSourced = 0;
$totalWarehouseUnits = 0;
$totalStockValuation = 0.0;
$totalActivePOs = 0;
$totalPoSpent = 0.0;
$tier1Count = 0;
$oemCount = 0;
$distroCount = 0;
$tier1Valuation = 0.0;

if ($suppliersResult) {
    while($row = $suppliersResult->fetch_assoc()) {
        if (empty($row['category'])) $row['category'] = 'Solar PV Modules';
        if (empty($row['tier_status'])) $row['tier_status'] = 'Tier-1 BNEF';
        if (empty($row['payment_terms'])) $row['payment_terms'] = 'Net 30';
        if (empty($row['lead_time'])) $row['lead_time'] = '3-7 Business Days';
        
        $skus = (int)$row['sku_count'];
        $units = (int)$row['total_units_in_stock'];
        $val = (float)$row['total_inventory_valuation'];
        $pos = (int)$row['active_pos_count'];
        $spent = (float)($row['total_po_spent'] ?? 0);

        $totalSkusSourced += $skus;
        $totalWarehouseUnits += $units;
        $totalStockValuation += $val;
        $totalActivePOs += $pos;
        $totalPoSpent += $spent;

        $tierLower = strtolower($row['tier_status']);
        if (strpos($tierLower, 'tier-1') !== false || strpos($tierLower, 'bnef') !== false) {
            $tier1Count++;
            $tier1Valuation += $val;
        } elseif (strpos($tierLower, 'oem') !== false) {
            $oemCount++;
        } else {
            $distroCount++;
        }

        $suppliersList[] = $row;
    }
}

$totalSuppliersCount = count($suppliersList);
$tier1Ratio = ($totalStockValuation > 0) 
    ? round(($tier1Valuation / $totalStockValuation) * 100, 1) 
    : (($totalSuppliersCount > 0) ? round(($tier1Count / $totalSuppliersCount) * 100, 1) : 0);

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. HEADER & ACTION TOOLBAR                     -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pb-1">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-500">Supply Chain</span>
                <span class="text-slate-300">/</span>
                <span class="text-[#0091ea] font-bold uppercase tracking-wider text-[11px]">Tier-1 Suppliers</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Tier-1 Suppliers &amp; Vendors</h1>
                <span class="px-2.5 py-1 rounded-xl bg-slate-900 text-white text-xs font-mono font-bold tracking-tight shadow-xs">
                    <?php echo $totalSuppliersCount; ?> Partners
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <span><?php echo $tier1Count; ?> Tier-1 BNEF Certified</span>
                </span>
            </div>
            
            <p class="text-slate-500 text-xs sm:text-sm max-w-3xl font-normal leading-relaxed text-pretty">
                Centralized partner directory for BloombergNEF Tier-1 PV manufacturers, authorized OEM inverter specialists, and warehouse distributors.
            </p>
            
            <!-- Quick Stat Strip -->
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-emerald-600 text-xs">★</span>
                    <span>Tier-1 Stock Ratio: <strong class="text-slate-900 font-mono"><?php echo $tier1Ratio; ?>%</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-blue-500 text-xs">📦</span>
                    <span>Catalog SKUs: <strong class="text-slate-900 font-mono"><?php echo number_format($totalSkusSourced); ?> Items</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-purple-500 text-xs">🏢</span>
                    <span>Warehouse Units: <strong class="text-slate-900 font-mono"><?php echo number_format($totalWarehouseUnits); ?> Units</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-amber-500 text-xs">🚚</span>
                    <span>In-Transit Deliveries: <strong class="text-slate-900 font-mono"><?php echo $totalActivePOs; ?> Pending</strong></span>
                </div>
            </div>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0 self-start lg:self-center">
            <!-- View Mode Switcher -->
            <div class="flex items-center bg-white p-1 rounded-xl border border-slate-200 shadow-xs">
                <button onclick="setViewMode('table')" id="viewModeTableBtn" class="p-2 rounded-lg text-xs font-bold transition-all bg-[#0091ea] text-white shadow-xs btn-press" title="Table View">
                    <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
                </button>
                <button onclick="setViewMode('grid')" id="viewModeGridBtn" class="p-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 btn-press" title="Grid View">
                    <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
                </button>
            </div>

            <!-- Export Button -->
            <button onclick="exportSuppliersCSV()" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press">
                <svg class="w-4 h-4 text-slate-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                <span>Export Directory</span>
            </button>

            <!-- Add Supplier Button -->
            <button onclick="openAddModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white text-xs font-bold rounded-xl shadow-md hover:shadow-lg transition-all btn-press">
                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4" /></svg>
                <span>+ Add Supplier</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. EXECUTIVE KPI BAROMETER                     -->
    <!-- ============================================== -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
            <!-- Stat 1: Active Supply Partners -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Active Supply Partners</span>
                    <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($totalSuppliersCount); ?> Partners</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-emerald-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span><?php echo $tier1Count; ?> Tier-1 BNEF Accredited</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Accreditation</span>
                    <span class="font-mono font-bold text-slate-700"><?php echo $oemCount; ?> OEM · <?php echo $distroCount; ?> Distro</span>
                </div>
            </div>

            <!-- Stat 2: Hardware Catalog Coverage -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Catalog SKUs Sourced</span>
                    <span class="w-8 h-8 rounded-lg bg-emerald-50 text-[#00c853] flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($totalSkusSourced); ?> SKUs</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-blue-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#0091ea]"></span>
                        <span><?php echo number_format($totalWarehouseUnits); ?> Warehouse Units</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Catalog Breadth</span>
                    <span class="font-mono font-bold text-emerald-700">PV, Inverters &amp; ESS</span>
                </div>
            </div>

            <!-- Stat 3: Stock Valuation -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Stock Valuation</span>
                    <span class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-xs shrink-0">
                        ₱
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight">₱<?php echo number_format($totalStockValuation, 2); ?></div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-purple-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                        <span><?php echo $tier1Ratio; ?>% Tier-1 BNEF Stock</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Tier-1 Value</span>
                    <span class="font-mono font-bold text-purple-700">₱<?php echo number_format($tier1Valuation, 0); ?></span>
                </div>
            </div>

            <!-- Stat 4: Active Procurement -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Active POs in Transit</span>
                    <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($totalActivePOs); ?> Shipments</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs <?php echo $totalActivePOs > 0 ? 'text-amber-700' : 'text-slate-400'; ?> font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full <?php echo $totalActivePOs > 0 ? 'bg-amber-500 animate-pulse' : 'bg-slate-300'; ?>"></span>
                        <span><?php echo $totalActivePOs > 0 ? 'Pending Factory Deliveries' : 'All Orders Fulfilled'; ?></span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Total Sourced Volume</span>
                    <span class="font-mono font-bold text-slate-700">₱<?php echo number_format($totalPoSpent, 0); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. SEARCH & DUAL FILTER CONTROL DECK           -->
    <!-- ============================================== -->
    <div class="layer-surface p-4 sm:p-5 border border-slate-200/80 shadow-xs space-y-3.5">
        <!-- Search Bar & Sort Dropdown -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <!-- Search Bar -->
            <div class="relative flex-1 max-w-lg">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                <input type="text" id="searchInput" placeholder="Search partner name, contact, phone, category, tier, or city... (Press '/' to focus)" class="w-full pl-10 pr-9 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] transition-all">
                <button type="button" id="clearSearchBtn" onclick="clearSearch()" class="hidden absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs font-bold">✕</button>
            </div>

            <!-- Sort & Counter Bar -->
            <div class="flex items-center gap-3 self-end md:self-auto">
                <div class="flex items-center gap-1.5 text-xs">
                    <span class="text-slate-400 font-semibold">Sort:</span>
                    <select id="sortSelect" onchange="applyFilters()" class="bg-slate-50 border border-slate-200 text-slate-700 rounded-xl px-2.5 py-1.5 text-xs font-bold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/20">
                        <option value="name_asc">Name (A &rarr; Z)</option>
                        <option value="val_desc">Valuation (Highest)</option>
                        <option value="sku_desc">SKU Count (Highest)</option>
                        <option value="po_desc">Active POs</option>
                    </select>
                </div>
                <div class="text-xs font-bold text-slate-500 flex items-center gap-1.5 border-l border-slate-200 pl-3">
                    <span>Showing:</span>
                    <span id="filteredCountBadge" class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-800 font-mono font-black"><?php echo $totalSuppliersCount; ?></span>
                </div>
            </div>
        </div>

        <!-- Tier Status Filter Tabs -->
        <div class="flex flex-wrap items-center gap-1.5 pt-1 text-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mr-1">Tier:</span>
            <button onclick="setTierFilter('all')" class="tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs btn-press" data-tier="all">
                All Tiers (<?php echo $totalSuppliersCount; ?>)
            </button>
            <button onclick="setTierFilter('Tier-1 BNEF')" class="tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press" data-tier="Tier-1 BNEF">
                ★ Tier-1 BNEF (<?php echo $tier1Count; ?>)
            </button>
            <button onclick="setTierFilter('Authorized OEM')" class="tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press" data-tier="Authorized OEM">
                ✓ Authorized OEM (<?php echo $oemCount; ?>)
            </button>
            <button onclick="setTierFilter('distro')" class="tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press" data-tier="distro">
                🏢 Direct &amp; Distro (<?php echo $distroCount; ?>)
            </button>
            <button onclick="setTierFilter('active_po')" class="tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200/80 btn-press" data-tier="active_po">
                🚚 Pending Deliveries (<?php echo $totalActivePOs; ?>)
            </button>
        </div>

        <!-- Hardware Category Pills -->
        <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-slate-100 text-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mr-1">Category:</span>
            <button onclick="setCategoryFilter('all')" class="cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-[#0091ea] text-white shadow-xs btn-press" data-category="all">
                All Hardware
            </button>
            <button onclick="setCategoryFilter('Solar PV Modules')" class="cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press" data-category="Solar PV Modules">
                ☀️ Solar PV Modules
            </button>
            <button onclick="setCategoryFilter('Inverters & PCS')" class="cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press" data-category="Inverters & PCS">
                ⚡ Inverters &amp; PCS
            </button>
            <button onclick="setCategoryFilter('Energy Storage (ESS)')" class="cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press" data-category="Energy Storage (ESS)">
                🔋 Battery Storage (ESS)
            </button>
            <button onclick="setCategoryFilter('Mounting & BOS')" class="cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press" data-category="Mounting & BOS">
                🔩 Mounting &amp; BOS Hardware
            </button>
            <button onclick="setCategoryFilter('Cables & Accessories')" class="cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press" data-category="Cables & Accessories">
                🔌 Cables &amp; Protection
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4. VIEW 1: ENTERPRISE SPREADSHEET TABLE        -->
    <!-- ============================================== -->
    <div id="tableViewContainer" class="bg-white rounded-3xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1020px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-[11px] uppercase tracking-wider border-b border-slate-200 select-none">
                        <th class="px-6 py-4 font-black">Supplier &amp; Accreditation</th>
                        <th class="px-6 py-4 font-black">Category</th>
                        <th class="px-6 py-4 font-black">Contact Person</th>
                        <th class="px-6 py-4 font-black">Terms &amp; Lead Time</th>
                        <th class="px-6 py-4 font-black">Stock &amp; Valuation</th>
                        <th class="px-6 py-4 font-black">Procurement Status</th>
                        <th class="px-6 py-4 font-black text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="supplierBody" class="text-xs text-slate-700 divide-y divide-slate-100">
                    <!-- Populated via Javascript -->
                </tbody>
            </table>
        </div>

        <!-- Empty State Row -->
        <div id="noResultsState" class="hidden py-16 text-center">
            <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 mx-auto flex items-center justify-center mb-3 border border-slate-200">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
            </div>
            <h4 class="text-base font-bold text-slate-800">No matching suppliers found</h4>
            <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">No suppliers match your current search query or filter selection.</p>
            <div class="mt-4 flex items-center justify-center gap-2">
                <button onclick="clearSearch()" class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition-all btn-press">
                    Reset Filters
                </button>
                <button onclick="openAddModal()" class="px-4 py-1.5 bg-[#0091ea] text-white rounded-xl text-xs font-bold shadow-sm hover:bg-[#007bbd] transition-all btn-press">
                    + Add New Supplier
                </button>
            </div>
        </div>
        
        <!-- PAGINATION CONTROLS -->
        <div id="paginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="pageStart" class="font-bold text-slate-800">0</span> to <span id="pageEnd" class="font-bold text-slate-800">0</span> of <span id="totalEntries" class="font-bold text-slate-800 font-mono">0</span> suppliers
            </div>
            <div class="flex items-center gap-1.5">
                <button id="prevBtn" onclick="changePage(-1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs btn-press">
                    Previous
                </button>
                <div id="pageNumbers" class="flex items-center gap-1"></div>
                <button id="nextBtn" onclick="changePage(1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs btn-press">
                    Next
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 5. VIEW 2: EXECUTIVE DOSSIER CARDS GRID        -->
    <!-- ============================================== -->
    <div id="gridViewContainer" class="hidden grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        <!-- Rendered via Javascript -->
    </div>
</div>

<!-- ============================================== -->
<!-- 6. SLIDE-OVER SUPPLIER DETAILS DRAWER          -->
<!-- ============================================== -->
<div id="partnerDrawerBackdrop" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs hidden opacity-0 transition-opacity duration-300">
    <div id="partnerDrawer" class="fixed right-0 top-0 h-full w-full max-w-xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 flex flex-col">
        <!-- Drawer Header -->
        <div class="p-6 border-b border-slate-100 bg-slate-50/90 flex items-start justify-between shrink-0">
            <div class="flex items-center gap-3.5">
                <div id="drawerAvatar" class="w-13 h-13 rounded-2xl bg-gradient-to-br from-[#0091ea] to-[#00c853] text-white font-black text-lg flex items-center justify-center shadow-md ring-2 ring-white">
                    TS
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 id="drawerName" class="text-lg font-black text-slate-900 leading-tight">Supplier Name</h3>
                        <span id="drawerTierBadge">
                            <span class="craft-badge-emerald text-[10px] font-bold">Tier-1 BNEF</span>
                        </span>
                    </div>
                    <div class="flex items-center gap-2 mt-1 text-xs text-slate-500 font-semibold">
                        <span id="drawerCategory">Solar PV Modules</span>
                        <span class="text-slate-300">&bull;</span>
                        <span id="drawerLeadTime" class="text-slate-600 font-mono">3-7 Business Days</span>
                    </div>
                </div>
            </div>
            <button onclick="closePartnerDrawer()" class="p-2 text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 rounded-xl transition-all btn-press" title="Close drawer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Drawer Body (Scrollable) -->
        <div class="flex-1 overflow-y-auto p-6 space-y-6 custom-scrollbar text-xs">
            <!-- Telemetry Barometer Ribbon -->
            <div class="grid grid-cols-4 gap-2 bg-slate-50 p-3 rounded-2xl border border-slate-200/80 text-center">
                <div>
                    <span class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider block">SKUs Sourced</span>
                    <span id="drawerMetaSkus" class="font-black text-slate-900 text-sm font-mono">0</span>
                </div>
                <div>
                    <span class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider block">In Stock</span>
                    <span id="drawerMetaUnits" class="font-black text-emerald-600 text-sm font-mono">0</span>
                </div>
                <div>
                    <span class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider block">Valuation</span>
                    <span id="drawerMetaVal" class="font-black text-slate-900 text-xs font-mono">₱0</span>
                </div>
                <div>
                    <span class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider block">Total POs</span>
                    <span id="drawerMetaPos" class="font-black text-[#0091ea] text-sm font-mono">0</span>
                </div>
            </div>

            <!-- Commercial Details Card -->
            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs space-y-3">
                <h4 class="font-extrabold text-slate-900 uppercase tracking-wider text-[11px] flex items-center justify-between">
                    <span>Commercial &amp; Contact Profile</span>
                    <span class="craft-badge-neutral text-[9px] font-bold">Verified Partner</span>
                </h4>
                <div class="grid grid-cols-2 gap-3.5 pt-1">
                    <div>
                        <span class="text-slate-400 font-bold block text-[10px] uppercase">Contact Person</span>
                        <span id="drawerContact" class="font-bold text-slate-900 text-xs mt-0.5 block">John Doe</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-bold block text-[10px] uppercase">Payment Terms</span>
                        <span id="drawerTerms" class="font-bold text-[#0091ea] text-xs mt-0.5 block">Net 30 Days</span>
                    </div>
                    <div>
                        <span class="text-slate-400 font-bold block text-[10px] uppercase">Phone / Mobile</span>
                        <a id="drawerPhoneLink" href="#" class="font-bold text-slate-800 hover:text-[#0091ea] transition-colors flex items-center gap-1 mt-0.5">
                            <svg class="w-3.5 h-3.5 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                            <span id="drawerPhone" class="font-mono">+63 900 000 0000</span>
                        </a>
                    </div>
                    <div>
                        <span class="text-slate-400 font-bold block text-[10px] uppercase">Email</span>
                        <a id="drawerEmailLink" href="#" class="font-bold text-[#0091ea] hover:underline flex items-center gap-1 mt-0.5 truncate">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                            <span id="drawerEmail" class="truncate">supplier@domain.com</span>
                        </a>
                    </div>
                    <div class="col-span-2">
                        <span class="text-slate-400 font-bold block text-[10px] uppercase">Warehouse &amp; Dispatch Location</span>
                        <span id="drawerAddress" class="font-semibold text-slate-700 mt-0.5 block">Subic Bay Freeport Zone, Philippines</span>
                    </div>
                    <div class="col-span-2" id="drawerWebsiteWrap">
                        <span class="text-slate-400 font-bold block text-[10px] uppercase">Official Website</span>
                        <a id="drawerWebsite" href="#" target="_blank" class="font-semibold text-[#0091ea] hover:underline truncate block mt-0.5 flex items-center gap-1">
                            <span>https://domain.com</span>
                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Sourced Inventory Section -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h4 class="font-extrabold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                        <span>Linked Warehouse Inventory</span>
                    </h4>
                    <span id="drawerInventoryCount" class="px-2 py-0.5 rounded-lg bg-slate-100 font-bold text-slate-700 text-[10px] font-mono">0 SKUs</span>
                </div>
                <div id="drawerInventoryList" class="space-y-2">
                    <div class="py-4 text-center text-slate-400">Loading catalog items...</div>
                </div>
            </div>

            <!-- Recent Purchase Orders Section -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h4 class="font-extrabold text-slate-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                        <span>Procurement &amp; Purchase Orders</span>
                    </h4>
                    <span id="drawerPOCount" class="px-2 py-0.5 rounded-lg bg-slate-100 font-bold text-slate-700 text-[10px] font-mono">0 POs</span>
                </div>
                <div id="drawerPOList" class="space-y-2">
                    <div class="py-4 text-center text-slate-400">Loading PO records...</div>
                </div>
            </div>
        </div>

        <!-- Drawer Footer Actions -->
        <div class="p-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between gap-3 shrink-0">
            <button id="drawerEditBtn" onclick="" class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs transition-colors btn-press">
                Edit Partner Profile
            </button>
            <a id="drawerCreatePOBtn" href="purchase_orders.php" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-bold text-xs shadow-md transition-all flex items-center gap-1.5 btn-press">
                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4" /></svg>
                <span>+ Create Purchase Order</span>
            </a>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 7. ADD / EDIT SUPPLIER MODAL                   -->
<!-- ============================================== -->
<div id="supplierModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="modalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50/90 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                </div>
                <div>
                    <h3 id="modalTitle" class="text-base font-extrabold text-slate-900">Add Supplier</h3>
                    <p class="text-[11px] text-slate-400">Configure equipment partner credentials, BNEF tier status, and credit terms.</p>
                </div>
            </div>
            <button onclick="closeModal('supplierModal')" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg transition-colors btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        
        <form id="supplierForm" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <input type="hidden" name="id" id="supplierId">
                
                <!-- Company Name & Category -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Company / Manufacturer Name <span class="text-red-500">*</span></label>
                        <input type="text" name="name" id="supNameInput" required placeholder="e.g. JinkoSolar, Deye, Huawei" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Primary Hardware Category</label>
                        <select name="category" id="supCategoryInput" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                            <option value="Solar PV Modules">☀️ Solar PV Modules</option>
                            <option value="Inverters & PCS">⚡ Inverters &amp; PCS</option>
                            <option value="Energy Storage (ESS)">🔋 Energy Storage (ESS)</option>
                            <option value="Mounting & BOS">🔩 Mounting &amp; BOS Hardware</option>
                            <option value="Cables & Accessories">🔌 Cables &amp; Accessories</option>
                        </select>
                    </div>
                </div>

                <!-- Tier Level & Payment Terms -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Accreditation Tier Status</label>
                        <select name="tier_status" id="supTierInput" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                            <option value="Tier-1 BNEF">★ Tier-1 BNEF Manufacturer</option>
                            <option value="Authorized OEM">✓ Authorized OEM Partner</option>
                            <option value="Direct Manufacturer">🏢 Direct Manufacturer</option>
                            <option value="Local Distributor">📦 Local Distributor / Importer</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Credit &amp; Payment Terms</label>
                        <select name="payment_terms" id="supTermsInput" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                            <option value="Net 30">Net 30 Days</option>
                            <option value="Net 15">Net 15 Days</option>
                            <option value="Net 60">Net 60 Days</option>
                            <option value="COD / Cash">100% COD (Cash on Delivery)</option>
                            <option value="50% Down / 50% BL">50% Advance / 50% Upon BL</option>
                            <option value="Letter of Credit">Letter of Credit (LC at Sight)</option>
                        </select>
                    </div>
                </div>

                <!-- Lead Time & Contact Person -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Estimated Lead Time</label>
                        <select name="lead_time" id="supLeadTimeInput" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                            <option value="Ex-Stock (1-3 Days)">⚡ Ex-Stock Philippines (1-3 Days)</option>
                            <option value="3-7 Business Days">Standard Dispatch (3-7 Days)</option>
                            <option value="2-3 Weeks (Sea Freight)">Indent / Sea Cargo (2-3 Weeks)</option>
                            <option value="4-6 Weeks (Factory Indent)">Factory Indent (4-6 Weeks)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Key Account Person</label>
                        <input type="text" name="contact_person" id="supContactInput" placeholder="e.g. Maria Santos / Sales Rep" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                    </div>
                </div>

                <!-- Phone & Email -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Phone / Mobile</label>
                        <input type="text" name="phone" id="supPhoneInput" placeholder="+63 9XX XXX XXXX" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Official Email</label>
                        <input type="email" name="email" id="supEmailInput" placeholder="sales@partner.com" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                    </div>
                </div>

                <!-- Website & Address -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Website URL</label>
                        <input type="url" name="website" id="supWebsiteInput" placeholder="https://..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Warehouse / City Location</label>
                        <input type="text" name="address" id="supAddressInput" placeholder="Subic, Calamba, Pasig, Manila" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] outline-none font-semibold text-slate-900">
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2.5 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeModal('supplierModal')" class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-100 transition-colors btn-press">
                    Cancel
                </button>
                <button type="submit" id="submitBtn" class="px-6 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-bold rounded-xl shadow-md transition-all btn-press">
                    Save Partner
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // --- SUPPLIER DATA STORE ---
    const allSuppliers = <?php echo json_encode($suppliersList); ?>;
    
    // --- STATE VARIABLES ---
    let currentCategoryFilter = 'all';
    let currentTierFilter = 'all';
    let currentSearch = '';
    let currentSort = 'name_asc';
    let currentPage = 1;
    const rowsPerPage = 10;
    let currentViewMode = 'table'; // 'table' or 'grid'

    // Modal Helpers
    function openModal(id) { 
        const m = document.getElementById(id);
        m.classList.remove('hidden'); 
        m.classList.add('flex'); 
        setTimeout(() => document.getElementById('modalContent').classList.remove('scale-95'), 10);
    }
    function closeModal(id) { 
        document.getElementById('modalContent').classList.add('scale-95');
        setTimeout(() => { 
            const m = document.getElementById(id);
            m.classList.add('hidden'); 
            m.classList.remove('flex'); 
        }, 200);
    }

    // View Mode Toggle
    function setViewMode(mode) {
        currentViewMode = mode;
        const tableBtn = document.getElementById('viewModeTableBtn');
        const gridBtn = document.getElementById('viewModeGridBtn');
        const tableWrap = document.getElementById('tableViewContainer');
        const gridWrap = document.getElementById('gridViewContainer');

        if (mode === 'table') {
            tableBtn.className = 'p-2 rounded-lg text-xs font-bold transition-all bg-[#0091ea] text-white shadow-xs btn-press';
            gridBtn.className = 'p-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 btn-press';
            tableWrap.classList.remove('hidden');
            gridWrap.classList.add('hidden');
        } else {
            gridBtn.className = 'p-2 rounded-lg text-xs font-bold transition-all bg-[#0091ea] text-white shadow-xs btn-press';
            tableBtn.className = 'p-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 btn-press';
            tableWrap.classList.add('hidden');
            gridWrap.classList.remove('hidden');
        }
        renderView();
    }

    // Category Pill Filter
    function setCategoryFilter(category) {
        currentCategoryFilter = category;
        currentPage = 1;

        document.querySelectorAll('.cat-pill').forEach(btn => {
            if (btn.getAttribute('data-category') === category) {
                btn.className = 'cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-[#0091ea] text-white shadow-xs btn-press';
            } else {
                btn.className = 'cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press';
            }
        });

        renderView();
    }

    // Tier Pill Filter
    function setTierFilter(tier) {
        currentTierFilter = tier;
        currentPage = 1;

        document.querySelectorAll('.tier-pill').forEach(btn => {
            if (btn.getAttribute('data-tier') === tier) {
                btn.className = 'tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs btn-press';
            } else {
                btn.className = 'tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press';
            }
        });

        renderView();
    }

    // Search Filter
    const searchInput = document.getElementById('searchInput');
    const clearSearchBtn = document.getElementById('clearSearchBtn');

    searchInput.addEventListener('input', function(e) {
        currentSearch = e.target.value.toLowerCase().trim();
        if (currentSearch.length > 0) {
            clearSearchBtn.classList.remove('hidden');
        } else {
            clearSearchBtn.classList.add('hidden');
        }
        currentPage = 1;
        renderView();
    });

    function clearSearch() {
        searchInput.value = '';
        currentSearch = '';
        clearSearchBtn.classList.add('hidden');
        currentCategoryFilter = 'all';
        currentTierFilter = 'all';
        
        document.querySelectorAll('.cat-pill').forEach(btn => {
            if (btn.getAttribute('data-category') === 'all') {
                btn.className = 'cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-[#0091ea] text-white shadow-xs btn-press';
            } else {
                btn.className = 'cat-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200/60 btn-press';
            }
        });

        document.querySelectorAll('.tier-pill').forEach(btn => {
            if (btn.getAttribute('data-tier') === 'all') {
                btn.className = 'tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs btn-press';
            } else {
                btn.className = 'tier-pill px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press';
            }
        });

        currentPage = 1;
        renderView();
    }

    // Keyboard shortcut '/' to search
    window.addEventListener('keydown', (e) => {
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault();
            searchInput.focus();
        }
    });

    function applyFilters() {
        currentSort = document.getElementById('sortSelect').value;
        renderView();
    }

    // Filter Logic
    function getFilteredSuppliers() {
        let filtered = allSuppliers.filter(s => {
            // Category match
            let matchesCategory = true;
            if (currentCategoryFilter !== 'all') {
                matchesCategory = (s.category || '').toLowerCase().includes(currentCategoryFilter.toLowerCase());
            }

            // Tier match
            let matchesTier = true;
            if (currentTierFilter === 'active_po') {
                matchesTier = parseInt(s.active_pos_count) > 0;
            } else if (currentTierFilter === 'distro') {
                const tl = (s.tier_status || '').toLowerCase();
                matchesTier = tl.includes('distributor') || tl.includes('direct') || tl.includes('local');
            } else if (currentTierFilter !== 'all') {
                matchesTier = (s.tier_status || '').toLowerCase().includes(currentTierFilter.toLowerCase());
            }

            // Search match
            const matchesSearch = !currentSearch || 
                (s.name || '').toLowerCase().includes(currentSearch) ||
                (s.contact_person || '').toLowerCase().includes(currentSearch) ||
                (s.phone || '').toLowerCase().includes(currentSearch) ||
                (s.email || '').toLowerCase().includes(currentSearch) ||
                (s.category || '').toLowerCase().includes(currentSearch) ||
                (s.tier_status || '').toLowerCase().includes(currentSearch) ||
                (s.address || '').toLowerCase().includes(currentSearch) ||
                (s.payment_terms || '').toLowerCase().includes(currentSearch);

            return matchesCategory && matchesTier && matchesSearch;
        });

        // Sorting
        filtered.sort((a, b) => {
            switch(currentSort) {
                case 'val_desc':
                    return (parseFloat(b.total_inventory_valuation) || 0) - (parseFloat(a.total_inventory_valuation) || 0);
                case 'sku_desc':
                    return (parseInt(b.sku_count) || 0) - (parseInt(a.sku_count) || 0);
                case 'po_desc':
                    return (parseInt(b.active_pos_count) || 0) - (parseInt(a.active_pos_count) || 0);
                case 'name_asc':
                default:
                    return (a.name || '').localeCompare(b.name || '');
            }
        });

        return filtered;
    }

    // Accreditation Badge Helper
    function getTierBadgeHTML(tier) {
        const val = (tier || 'Tier-1 BNEF').toLowerCase();
        if (val.includes('tier-1') || val.includes('bnef')) {
            return `<span class="craft-badge-emerald text-[10.5px] font-bold shadow-2xs">
                <span class="text-emerald-600 font-black">★</span>
                <span>Tier-1 BNEF</span>
            </span>`;
        } else if (val.includes('oem')) {
            return `<span class="craft-badge-blue text-[10.5px] font-bold shadow-2xs">
                <span class="text-[#0091ea] font-black">✓</span>
                <span>Authorized OEM</span>
            </span>`;
        } else if (val.includes('distributor') || val.includes('local')) {
            return `<span class="craft-badge-amber text-[10.5px] font-bold shadow-2xs">
                Local Distro
            </span>`;
        }
        return `<span class="craft-badge-neutral text-[10.5px] font-bold shadow-2xs">
            Direct Mfr
        </span>`;
    }

    // Category Badge Helper
    function getCategoryBadgeHTML(cat) {
        const val = (cat || 'Solar PV Modules').toLowerCase();
        if (val.includes('module') || val.includes('panel')) {
            return `<span class="craft-badge-amber text-xs font-bold">
                ☀️ Solar Modules
            </span>`;
        } else if (val.includes('inverter')) {
            return `<span class="craft-badge-blue text-xs font-bold">
                ⚡ Inverters &amp; PCS
            </span>`;
        } else if (val.includes('battery') || val.includes('storage') || val.includes('ess')) {
            return `<span class="craft-badge-emerald text-xs font-bold">
                🔋 Battery ESS
            </span>`;
        } else if (val.includes('mounting')) {
            return `<span class="craft-badge-purple text-xs font-bold">
                🔩 Mounting &amp; BOS
            </span>`;
        }
        return `<span class="craft-badge-neutral text-xs font-bold">
            🔌 Hardware &amp; Cables
        </span>`;
    }

    // Avatar Color Gradient
    function getAvatarGradient(name) {
        const gradients = [
            'from-[#0091ea] to-[#00c853]',
            'from-blue-600 to-indigo-600',
            'from-emerald-600 to-teal-600',
            'from-amber-500 to-orange-600',
            'from-purple-600 to-pink-600'
        ];
        let hash = 0;
        for (let i = 0; i < (name || '').length; i++) hash = name.charCodeAt(i) + ((hash << 5) - hash);
        return gradients[Math.abs(hash) % gradients.length];
    }

    // Render Master View
    function renderView() {
        const filtered = getFilteredSuppliers();
        document.getElementById('filteredCountBadge').textContent = filtered.length;

        if (currentViewMode === 'table') {
            renderTable(filtered);
        } else {
            renderGrid(filtered);
        }
    }

    // 1. Render Table View
    function renderTable(filtered) {
        const tbody = document.getElementById('supplierBody');
        const noResults = document.getElementById('noResultsState');
        const paginationBar = document.getElementById('paginationBar');

        if (filtered.length === 0) {
            tbody.innerHTML = '';
            noResults.classList.remove('hidden');
            paginationBar.classList.add('hidden');
            return;
        }

        noResults.classList.add('hidden');
        paginationBar.classList.remove('hidden');

        // Pagination
        const totalPages = Math.ceil(filtered.length / rowsPerPage);
        if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;
        const start = (currentPage - 1) * rowsPerPage;
        const end = Math.min(start + rowsPerPage, filtered.length);
        const pageItems = filtered.slice(start, end);

        let html = '';
        pageItems.forEach(s => {
            const cleanName = (s.name || '').replace(/\s+/g, ' ').trim();
            const cleanContact = (s.contact_person || 'N/A').replace(/\s+/g, ' ').trim();
            const cleanPhone = (s.phone || '').replace(/\s+/g, ' ').trim();
            const cleanEmail = (s.email || '').replace(/\s+/g, ' ').trim();
            const cleanAddress = (s.address || '').replace(/\s+/g, ' ').trim();
            const cleanLeadTime = (s.lead_time || '3-7 Business Days').replace(/\s+/g, ' ').trim();
            const cleanTerms = (s.payment_terms || 'Net 30').replace(/\s+/g, ' ').trim();

            const initials = cleanName.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase() || 'SP';
            const grad = getAvatarGradient(cleanName);
            const activePos = parseInt(s.active_pos_count) || 0;
            const skuCount = parseInt(s.sku_count) || 0;
            const units = parseInt(s.total_units_in_stock) || 0;
            const val = parseFloat(s.total_inventory_valuation) || 0;

            html += `
                <tr class="hover:bg-slate-50/80 transition-colors group cursor-pointer" onclick="openPartnerDrawer(${s.id})">
                    <!-- Supplier & Tier -->
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-br ${grad} text-white font-black text-xs flex items-center justify-center shrink-0 shadow-2xs ring-1 ring-slate-200/60">
                                ${initials}
                            </div>
                            <div class="min-w-0">
                                <div class="font-extrabold text-slate-900 group-hover:text-[#0091ea] transition-colors flex items-center gap-2">
                                    <span class="truncate">${escapeHtml(cleanName)}</span>
                                    ${s.website ? `<a href="${escapeHtml(s.website)}" target="_blank" onclick="event.stopPropagation()" class="text-slate-300 hover:text-[#0091ea] transition-colors shrink-0" title="Visit website"><svg class="w-3.5 h-3.5 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg></a>` : ''}
                                </div>
                                <div class="flex items-center gap-2 mt-1">
                                    ${getTierBadgeHTML(s.tier_status)}
                                    ${cleanAddress ? `<span class="text-[10.5px] text-slate-400 font-medium truncate max-w-[150px]" title="${escapeHtml(cleanAddress)}">${escapeHtml(cleanAddress)}</span>` : ''}
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Hardware Category -->
                    <td class="px-6 py-4">
                        ${getCategoryBadgeHTML(s.category)}
                    </td>

                    <!-- Primary Contact -->
                    <td class="px-6 py-4">
                        <div class="font-bold text-slate-900 text-xs">${escapeHtml(cleanContact)}</div>
                        <div class="flex items-center gap-3 mt-1 text-[11px] text-slate-500">
                            ${cleanPhone ? `
                                <a href="tel:${escapeHtml(cleanPhone)}" onclick="event.stopPropagation()" class="hover:text-emerald-700 transition-colors flex items-center gap-1 font-mono font-semibold" title="Call">
                                    <svg class="w-3 h-3 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                    <span>${escapeHtml(cleanPhone)}</span>
                                </a>
                            ` : ''}
                            ${cleanEmail ? `
                                <a href="mailto:${escapeHtml(cleanEmail)}" onclick="event.stopPropagation()" class="hover:text-[#0091ea] transition-colors flex items-center gap-1 font-semibold text-[#0091ea] truncate max-w-[140px]" title="Send Email">
                                    <svg class="w-3 h-3 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                    <span class="truncate">${escapeHtml(cleanEmail)}</span>
                                </a>
                            ` : ''}
                        </div>
                    </td>

                    <!-- Terms & Lead Time -->
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="craft-badge-neutral text-[10px] font-bold">
                                ${escapeHtml(cleanTerms)}
                            </span>
                        </div>
                        <div class="mt-1 text-[10.5px] font-semibold text-slate-500 flex items-center gap-1">
                            <span class="text-amber-500">⚡</span>
                            <span>${escapeHtml(cleanLeadTime)}</span>
                        </div>
                    </td>

                    <!-- Inventory & Valuation -->
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-lg bg-slate-100 font-mono font-black text-slate-800 text-[11px]">${skuCount} SKUs</span>
                            <span class="text-slate-500 font-medium font-mono text-[11px]">${units} units</span>
                        </div>
                        <div class="text-[11px] font-mono font-black text-slate-900 mt-1 tabular-nums">
                            ₱${formatMoney(val)}
                        </div>
                    </td>

                    <!-- Procurement Status -->
                    <td class="px-6 py-4">
                        ${activePos > 0 ? `
                            <span class="craft-badge-amber text-[10px] font-bold animate-pulse inline-flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                <span>${activePos} In-Transit PO</span>
                            </span>
                        ` : `
                            <span class="craft-badge-neutral text-[10px] font-medium text-slate-400">
                                Fulfilled / In Stock
                            </span>
                        `}
                        <div class="text-[10px] text-slate-400 font-medium mt-1">
                            ${parseInt(s.total_pos_count) || 0} Total Orders
                        </div>
                    </td>

                    <!-- Actions -->
                    <td class="px-6 py-4 text-right" onclick="event.stopPropagation()">
                        <div class="flex items-center justify-end gap-1">
                            <!-- View Dossier -->
                            <button onclick="openPartnerDrawer(${s.id})" class="w-8 h-8 text-slate-400 hover:text-[#0091ea] hover:bg-blue-50 rounded-xl transition-all flex items-center justify-center btn-press shadow-2xs border border-slate-200/60 bg-white" title="View Partner Dossier">
                                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                            <!-- Create Purchase Order -->
                            <a href="purchase_orders.php?supplier_id=${s.id}" class="w-8 h-8 text-slate-400 hover:text-emerald-700 hover:bg-emerald-50 rounded-xl transition-all flex items-center justify-center btn-press shadow-2xs border border-slate-200/60 bg-white" title="New Purchase Order">
                                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                            </a>
                            <!-- View Linked Inventory -->
                            <a href="inventory.php?search=${encodeURIComponent(cleanName)}" class="w-8 h-8 text-slate-400 hover:text-purple-600 hover:bg-purple-50 rounded-xl transition-all flex items-center justify-center btn-press shadow-2xs border border-slate-200/60 bg-white" title="Browse Sourced SKUs in Inventory">
                                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                            </a>
                            <!-- Edit -->
                            <button onclick="editSupplier(${s.id})" class="w-8 h-8 text-slate-400 hover:text-[#0091ea] hover:bg-blue-50 rounded-xl transition-all flex items-center justify-center btn-press shadow-2xs border border-slate-200/60 bg-white" title="Edit Supplier">
                                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            </button>
                            <!-- Delete -->
                            <button onclick="deleteSupplier(${s.id})" class="w-8 h-8 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-xl transition-all flex items-center justify-center btn-press shadow-2xs border border-slate-200/60 bg-white" title="Delete Supplier">
                                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        });

        tbody.innerHTML = html;

        // Update pagination labels
        document.getElementById('pageStart').textContent = filtered.length === 0 ? 0 : start + 1;
        document.getElementById('pageEnd').textContent = end;
        document.getElementById('totalEntries').textContent = filtered.length;

        document.getElementById('prevBtn').disabled = currentPage === 1;
        document.getElementById('nextBtn').disabled = currentPage === totalPages || totalPages === 0;

        renderPaginationButtons(totalPages);
    }

    // 2. Render Grid View (Cards)
    function renderGrid(filtered) {
        const container = document.getElementById('gridViewContainer');
        const noResults = document.getElementById('noResultsState');

        if (filtered.length === 0) {
            container.innerHTML = '';
            noResults.classList.remove('hidden');
            return;
        }

        noResults.classList.add('hidden');

        let html = '';
        filtered.forEach(s => {
            const cleanName = (s.name || '').replace(/\s+/g, ' ').trim();
            const cleanContact = (s.contact_person || 'N/A').replace(/\s+/g, ' ').trim();
            const cleanPhone = (s.phone || '').replace(/\s+/g, ' ').trim();
            const cleanEmail = (s.email || '').replace(/\s+/g, ' ').trim();
            const cleanAddress = (s.address || '').replace(/\s+/g, ' ').trim();
            const cleanLeadTime = (s.lead_time || '3-7 Business Days').replace(/\s+/g, ' ').trim();
            const cleanTerms = (s.payment_terms || 'Net 30').replace(/\s+/g, ' ').trim();

            const initials = cleanName.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase() || 'SP';
            const grad = getAvatarGradient(cleanName);
            const activePos = parseInt(s.active_pos_count) || 0;
            const skuCount = parseInt(s.sku_count) || 0;
            const units = parseInt(s.total_units_in_stock) || 0;
            const val = parseFloat(s.total_inventory_valuation) || 0;

            html += `
                <div class="layer-surface p-5 border border-slate-200/80 shadow-xs hover:shadow-lg transition-all flex flex-col justify-between group hover:-translate-y-1">
                    <div>
                        <!-- Card Top Bar -->
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br ${grad} text-white font-black text-sm flex items-center justify-center shadow-xs shrink-0 ring-2 ring-white">
                                    ${initials}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-black text-slate-900 group-hover:text-[#0091ea] transition-colors text-sm break-words leading-snug" title="${escapeHtml(cleanName)}">
                                        ${escapeHtml(cleanName)}
                                    </h4>
                                    <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                        ${getTierBadgeHTML(s.tier_status)}
                                        ${s.website ? `<a href="${escapeHtml(s.website)}" target="_blank" onclick="event.stopPropagation()" class="text-slate-400 hover:text-[#0091ea] transition-colors" title="Website"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg></a>` : ''}
                                    </div>
                                </div>
                            </div>
                            <button onclick="openPartnerDrawer(${s.id})" class="p-2 text-slate-400 hover:text-[#0091ea] hover:bg-slate-100 rounded-xl transition-all btn-press" title="View Details">
                                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </button>
                        </div>

                        <!-- Category & Lead Time Pill -->
                        <div class="mb-3.5 flex items-center justify-between gap-2 flex-wrap">
                            ${getCategoryBadgeHTML(s.category)}
                            <span class="text-[10px] font-semibold text-slate-500 font-mono">
                                ⚡ ${escapeHtml(cleanLeadTime)}
                            </span>
                        </div>

                        <!-- Contact Info Card -->
                        <div class="bg-slate-50/80 rounded-2xl p-3 border border-slate-100 space-y-1.5 text-xs">
                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                <span class="truncate">${escapeHtml(cleanContact)}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-0.5">
                                ${cleanPhone ? `
                                    <a href="tel:${escapeHtml(cleanPhone)}" class="h-6 px-2 rounded-lg bg-white border border-slate-200 text-slate-700 hover:text-emerald-700 hover:border-emerald-200 font-mono text-[11px] font-semibold inline-flex items-center gap-1 btn-press">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                        <span>${escapeHtml(cleanPhone)}</span>
                                    </a>
                                ` : '<span class="text-slate-400 text-[10px]">No phone listed</span>'}
                                
                                ${cleanEmail ? `
                                    <a href="mailto:${escapeHtml(cleanEmail)}" class="text-[#0091ea] hover:underline truncate text-[11px] font-semibold flex items-center gap-1" title="${escapeHtml(cleanEmail)}">
                                        <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                        <span class="truncate max-w-[120px]">${escapeHtml(cleanEmail)}</span>
                                    </a>
                                ` : ''}
                            </div>
                        </div>

                        <!-- Live Metrics -->
                        <div class="grid grid-cols-2 gap-2 mt-3.5 pt-3 border-t border-slate-100 text-xs">
                            <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                                <span class="text-slate-400 font-bold text-[10px] uppercase block">Catalog Presence</span>
                                <span class="font-mono font-black text-slate-900 text-xs">${skuCount} SKUs (${units} units)</span>
                            </div>
                            <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                                <span class="text-slate-400 font-bold text-[10px] uppercase block">Stock Valuation</span>
                                <span class="font-mono font-black text-emerald-700 text-xs">₱${formatMoney(val)}</span>
                            </div>
                        </div>

                        <!-- In-Transit Banner if Active PO -->
                        ${activePos > 0 ? `
                            <div class="mt-2.5 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-800 text-[10.5px] font-bold flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                                    <span>${activePos} Active PO Delivery In-Transit</span>
                                </span>
                                <a href="purchase_orders.php" class="text-amber-900 underline hover:text-black">View PO &rarr;</a>
                            </div>
                        ` : ''}
                    </div>

                    <!-- Card Actions -->
                    <div class="mt-5 pt-3.5 border-t border-slate-100 flex items-center justify-between gap-2">
                        <button onclick="openPartnerDrawer(${s.id})" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-colors flex-1 text-center btn-press">
                            View Details
                        </button>
                        <a href="purchase_orders.php?supplier_id=${s.id}" class="w-9 h-9 text-slate-500 hover:text-emerald-700 hover:bg-emerald-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="New Purchase Order">
                            <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                        </a>
                        <button onclick="editSupplier(${s.id})" class="w-9 h-9 text-slate-500 hover:text-[#0091ea] hover:bg-blue-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="Edit Profile">
                            <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                        </button>
                        <button onclick="deleteSupplier(${s.id})" class="w-9 h-9 text-slate-500 hover:text-rose-600 hover:bg-rose-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="Delete">
                            <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;
    }

    // Pagination Number Buttons
    function renderPaginationButtons(totalPages) {
        const container = document.getElementById('pageNumbers');
        container.innerHTML = '';
        if (totalPages <= 1) return;

        let start = Math.max(1, currentPage - 2);
        let end = Math.min(totalPages, start + 4);
        if (end - start < 4) start = Math.max(1, end - 4);

        for (let i = start; i <= end; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.className = `w-7 h-7 rounded-xl font-bold text-xs transition-all btn-press ${
                i === currentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs font-black' 
                    : 'bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] border border-slate-200/80'
            }`;
            btn.onclick = () => { currentPage = i; renderView(); };
            container.appendChild(btn);
        }
    }

    function changePage(delta) {
        currentPage += delta;
        renderView();
    }

    // --- SLIDE-OVER PARTNER DOSSIER LOGIC ---
    function openPartnerDrawer(id) {
        const supplier = allSuppliers.find(s => s.id == id);
        if (!supplier) return;

        const backdrop = document.getElementById('partnerDrawerBackdrop');
        const drawer = document.getElementById('partnerDrawer');

        const cleanName = (supplier.name || '').replace(/\s+/g, ' ').trim();
        const cleanContact = (supplier.contact_person || 'N/A').replace(/\s+/g, ' ').trim();
        const cleanPhone = (supplier.phone || 'N/A').replace(/\s+/g, ' ').trim();
        const cleanEmail = (supplier.email || 'N/A').replace(/\s+/g, ' ').trim();
        const cleanAddress = (supplier.address || '—').replace(/\s+/g, ' ').trim();
        const cleanTerms = (supplier.payment_terms || 'Net 30 Days').replace(/\s+/g, ' ').trim();
        const cleanLeadTime = (supplier.lead_time || '3-7 Business Days').replace(/\s+/g, ' ').trim();

        // Set static properties
        document.getElementById('drawerName').textContent = cleanName;
        document.getElementById('drawerAvatar').textContent = cleanName.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase() || 'SP';
        document.getElementById('drawerTierBadge').innerHTML = getTierBadgeHTML(supplier.tier_status);
        document.getElementById('drawerCategory').textContent = supplier.category || 'Solar PV Modules';
        document.getElementById('drawerLeadTime').textContent = cleanLeadTime;
        document.getElementById('drawerContact').textContent = cleanContact;
        document.getElementById('drawerTerms').textContent = cleanTerms;
        document.getElementById('drawerPhone').textContent = cleanPhone;
        document.getElementById('drawerPhoneLink').href = supplier.phone ? `tel:${cleanPhone}` : '#';
        document.getElementById('drawerEmail').textContent = cleanEmail;
        document.getElementById('drawerEmailLink').href = supplier.email ? `mailto:${cleanEmail}` : '#';
        document.getElementById('drawerAddress').textContent = cleanAddress;

        // Meta Barometer in Drawer
        document.getElementById('drawerMetaSkus').textContent = parseInt(supplier.sku_count) || 0;
        document.getElementById('drawerMetaUnits').textContent = parseInt(supplier.total_units_in_stock) || 0;
        document.getElementById('drawerMetaVal').textContent = '₱' + formatMoney(supplier.total_inventory_valuation);
        document.getElementById('drawerMetaPos').textContent = parseInt(supplier.total_pos_count) || 0;

        const websiteWrap = document.getElementById('drawerWebsiteWrap');
        const websiteLink = document.getElementById('drawerWebsite');
        if (supplier.website) {
            websiteWrap.classList.remove('hidden');
            websiteLink.href = supplier.website;
            websiteLink.textContent = supplier.website;
        } else {
            websiteWrap.classList.add('hidden');
        }

        document.getElementById('drawerEditBtn').onclick = () => {
            closePartnerDrawer();
            editSupplier(id);
        };
        document.getElementById('drawerCreatePOBtn').href = `purchase_orders.php?supplier_id=${id}`;

        // Fetch Live Items & POs via AJAX
        document.getElementById('drawerInventoryList').innerHTML = '<div class="py-4 text-center text-slate-400">Loading catalog items...</div>';
        document.getElementById('drawerPOList').innerHTML = '<div class="py-4 text-center text-slate-400">Loading PO records...</div>';

        const formData = new FormData();
        formData.append('action', 'get_details');
        formData.append('id', id);

        fetch('api/manage_supplier.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                // Render Inventory items
                const items = data.inventory || [];
                document.getElementById('drawerInventoryCount').textContent = `${items.length} SKUs`;
                if (items.length > 0) {
                    let itemsHtml = '<div class="divide-y divide-slate-100 rounded-2xl border border-slate-200/80 overflow-hidden bg-white shadow-2xs">';
                    items.forEach(it => {
                        const qty = parseInt(it.quantity) || 0;
                        const qtyBadge = qty <= 5 
                            ? `<span class="craft-badge-rose text-[9.5px] font-bold">${qty} in stock</span>`
                            : `<span class="craft-badge-emerald text-[9.5px] font-bold">${qty} in stock</span>`;

                        itemsHtml += `
                            <div class="p-3 flex items-center justify-between hover:bg-slate-50 transition-colors">
                                <div class="min-w-0 flex-1 pr-2">
                                    <div class="font-bold text-slate-900 truncate">${escapeHtml(it.item_name || it.name || 'Hardware')}</div>
                                    <div class="text-[10px] text-slate-400 font-mono mt-0.5">
                                        Barcode: ${escapeHtml(it.barcode || it.sku || 'N/A')} &bull; ${escapeHtml(it.category || 'Hardware')}
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    ${qtyBadge}
                                    <div class="text-[11px] font-mono font-bold text-slate-800 mt-1 tabular-nums">₱${formatMoney(it.cost || it.unit_price)}</div>
                                </div>
                            </div>
                        `;
                    });
                    itemsHtml += '</div>';
                    document.getElementById('drawerInventoryList').innerHTML = itemsHtml;
                } else {
                    document.getElementById('drawerInventoryList').innerHTML = '<div class="py-3 px-4 rounded-xl bg-slate-50 text-slate-400 text-center font-medium">No inventory items currently linked to this supplier.</div>';
                }

                // Render POs
                const pos = data.purchase_orders || [];
                document.getElementById('drawerPOCount').textContent = `${pos.length} POs`;
                if (pos.length > 0) {
                    let poHtml = '<div class="divide-y divide-slate-100 rounded-2xl border border-slate-200/80 overflow-hidden bg-white shadow-2xs">';
                    pos.forEach(p => {
                        const isPending = (p.status === 'Pending');
                        const statusBadge = isPending 
                            ? `<span class="craft-badge-amber text-[9.5px] font-bold animate-pulse">Pending Delivery</span>`
                            : `<span class="craft-badge-blue text-[9.5px] font-bold">${escapeHtml(p.status)}</span>`;

                        poHtml += `
                            <div class="p-3 flex items-center justify-between hover:bg-slate-50 transition-colors">
                                <div>
                                    <div class="font-bold text-slate-900 font-mono">${escapeHtml(p.po_number || 'PO-####')}</div>
                                    <div class="text-[10px] text-slate-400 font-semibold mt-0.5">${p.created_at ? new Date(p.created_at).toLocaleDateString() : 'N/A'}</div>
                                </div>
                                <div class="text-right">
                                    ${statusBadge}
                                    <div class="text-[11px] font-mono font-black text-slate-900 mt-1 tabular-nums">₱${formatMoney(p.total_amount)}</div>
                                </div>
                            </div>
                        `;
                    });
                    poHtml += '</div>';
                    document.getElementById('drawerPOList').innerHTML = poHtml;
                } else {
                    document.getElementById('drawerPOList').innerHTML = '<div class="py-3 px-4 rounded-xl bg-slate-50 text-slate-400 text-center font-medium">No purchase orders recorded for this supplier.</div>';
                }
            }
        });

        // Open Drawer Animation
        backdrop.classList.remove('hidden');
        setTimeout(() => {
            backdrop.classList.remove('opacity-0');
            drawer.classList.remove('translate-x-full');
        }, 10);
    }

    function closePartnerDrawer() {
        const backdrop = document.getElementById('partnerDrawerBackdrop');
        const drawer = document.getElementById('partnerDrawer');
        drawer.classList.add('translate-x-full');
        backdrop.classList.add('opacity-0');
        setTimeout(() => {
            backdrop.classList.add('hidden');
        }, 300);
    }

    document.getElementById('partnerDrawerBackdrop').addEventListener('click', function(e) {
        if (e.target === this) closePartnerDrawer();
    });

    // --- ADD / EDIT MODAL CONTROLS ---
    function openAddModal() {
        document.getElementById('modalTitle').textContent = 'Add Supplier';
        document.getElementById('supplierForm').reset();
        document.getElementById('supplierId').value = '';
        document.getElementById('supLeadTimeInput').value = '3-7 Business Days';
        document.getElementById('submitBtn').textContent = 'Save Partner';
        openModal('supplierModal');
    }

    function editSupplier(id) {
        const supplier = allSuppliers.find(s => s.id == id);
        if (!supplier) return;

        document.getElementById('modalTitle').textContent = 'Edit Supplier';
        document.getElementById('supplierId').value = id;
        document.getElementById('supNameInput').value = supplier.name || '';
        document.getElementById('supCategoryInput').value = supplier.category || 'Solar PV Modules';
        document.getElementById('supTierInput').value = supplier.tier_status || 'Tier-1 BNEF';
        document.getElementById('supTermsInput').value = supplier.payment_terms || 'Net 30';
        document.getElementById('supLeadTimeInput').value = supplier.lead_time || '3-7 Business Days';
        document.getElementById('supContactInput').value = supplier.contact_person || '';
        document.getElementById('supPhoneInput').value = supplier.phone || '';
        document.getElementById('supEmailInput').value = supplier.email || '';
        document.getElementById('supWebsiteInput').value = supplier.website || '';
        document.getElementById('supAddressInput').value = supplier.address || '';
        document.getElementById('submitBtn').textContent = 'Update Partner';

        openModal('supplierModal');
    }

    // --- FORM SUBMIT VIA AJAX ---
    document.getElementById('supplierForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('submitBtn');
        const originalText = btn.innerHTML;
        btn.innerHTML = 'Saving...';
        btn.disabled = true;

        const isEdit = document.getElementById('supplierId').value !== '';
        const formData = new FormData(this);
        const url = isEdit ? 'api/manage_supplier.php' : 'api/add_supplier.php';
        if (isEdit) formData.append('action', 'edit');

        fetch(url, { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeModal('supplierModal');
                this.reset();
                
                const s = data.supplier;
                if (isEdit) {
                    const idx = allSuppliers.findIndex(item => item.id == s.id);
                    if (idx !== -1) {
                        allSuppliers[idx] = Object.assign(allSuppliers[idx], s);
                    }
                    AnaneAlert.success('Supplier Updated', 'Partner profile saved successfully.');
                } else {
                    s.sku_count = 0;
                    s.total_units_in_stock = 0;
                    s.total_inventory_valuation = 0;
                    s.active_pos_count = 0;
                    s.total_pos_count = 0;
                    s.total_po_spent = 0;
                    allSuppliers.unshift(s);
                    AnaneAlert.success('Supplier Added', 'New partner added to directory.');
                }

                renderView();
            } else {
                AnaneAlert.error('Operation Failed', data.message || 'Could not save supplier.');
            }
        })
        .catch(err => {
            console.error(err);
            AnaneAlert.error('Error', 'An unexpected network error occurred.');
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    });

    // --- DELETE SUPPLIER (MODERN CONFIRMATION) ---
    function deleteSupplier(id) {
        const supplier = allSuppliers.find(s => s.id == id);
        const name = supplier ? supplier.name : 'this supplier';

        AnaneAlert.confirmDelete(name, "This will remove the supplier record. Any active items will have their supplier reference unlinked.", () => {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);

            fetch('api/manage_supplier.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const idx = allSuppliers.findIndex(s => s.id == id);
                    if (idx !== -1) allSuppliers.splice(idx, 1);
                    renderView();
                    AnaneAlert.success('Supplier Deleted', 'Partner record removed successfully.');
                } else {
                    AnaneAlert.error('Delete Failed', data.message || 'Failed to delete supplier.');
                }
            });
        });
    }

    // --- EXPORT SUPPLIERS TO CSV ---
    function exportSuppliersCSV() {
        const list = getFilteredSuppliers();
        if (list.length === 0) {
            AnaneAlert.toast('No suppliers to export.', 'info');
            return;
        }

        let csv = 'ID,Company Name,Category,Tier Status,Lead Time,Contact Person,Phone,Email,Payment Terms,Address,Website,Catalog SKUs,Warehouse Units,Valuation (PHP),Active POs\n';
        list.forEach(s => {
            csv += [
                s.id,
                `"${(s.name || '').replace(/"/g, '""')}"`,
                `"${(s.category || '').replace(/"/g, '""')}"`,
                `"${(s.tier_status || '').replace(/"/g, '""')}"`,
                `"${(s.lead_time || '').replace(/"/g, '""')}"`,
                `"${(s.contact_person || '').replace(/"/g, '""')}"`,
                `"${(s.phone || '').replace(/"/g, '""')}"`,
                `"${(s.email || '').replace(/"/g, '""')}"`,
                `"${(s.payment_terms || '').replace(/"/g, '""')}"`,
                `"${(s.address || '').replace(/"/g, '""')}"`,
                `"${(s.website || '').replace(/"/g, '""')}"`,
                s.sku_count || 0,
                s.total_units_in_stock || 0,
                s.total_inventory_valuation || 0,
                s.active_pos_count || 0
            ].join(',') + '\n';
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Ananeo_Tier1_Suppliers_${new Date().toISOString().slice(0, 10)}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        AnaneAlert.toast('Suppliers directory exported to CSV', 'success');
    }

    // Helpers
    function escapeHtml(text) {
        if (!text) return '';
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return text.toString().replace(/[&<>"']/g, m => map[m]);
    }

    function formatMoney(amount) {
        return Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Initialize View on Load
    document.addEventListener('DOMContentLoaded', () => {
        renderView();
    });
</script>

<?php require_once 'includes/footer.php'; ?>
