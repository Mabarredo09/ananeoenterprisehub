<?php
// admin/dashboard.php
// Executive Overview - ANANEO Solar Hub
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Authentication & Role Check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../staff/dashboard.php");
    exit;
}

// 2. Database Connection & Schema Check
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
ensureSolarWorkflowSchema($conn);

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');

// 3. Page Title
$pageTitle = 'Dashboard';

// -------------------------------------------------------------
// DATA AGGREGATION
// -------------------------------------------------------------

// Greeting based on time
$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

// A. Solar Projects Overview
$projStatsQuery = $conn->query("
    SELECT 
        COUNT(*) as total_projects,
        COALESCE(SUM(CASE WHEN status NOT IN ('Completed', 'Cancelled') THEN 1 ELSE 0 END), 0) as active_projects,
        COALESCE(SUM(CASE WHEN status NOT IN ('Completed', 'Cancelled') THEN system_size_kwp ELSE 0 END), 0) as active_kwp,
        COALESCE(SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END), 0) as completed_projects,
        COALESCE(SUM(CASE WHEN status = 'Completed' THEN system_size_kwp ELSE 0 END), 0) as completed_kwp,
        COALESCE(SUM(contract_amount), 0) as total_pipeline_contract_val,
        COALESCE(SUM(contract_amount - balance_amount), 0) as total_project_collected_val,
        COALESCE(SUM(balance_amount), 0) as total_receivables_val
    FROM solar_projects
");
$projStats = $projStatsQuery ? $projStatsQuery->fetch_assoc() : [
    'total_projects' => 0, 'active_projects' => 0, 'active_kwp' => 0,
    'completed_projects' => 0, 'completed_kwp' => 0,
    'total_pipeline_contract_val' => 0, 'total_project_collected_val' => 0, 'total_receivables_val' => 0
];

// B. 7 EPC Stages Breakdown
$stagesData = [
    1 => ['name' => 'Site Survey', 'count' => 0, 'kwp' => 0.0],
    2 => ['name' => 'BOM Staged', 'count' => 0, 'kwp' => 0.0],
    3 => ['name' => 'Roof Mounting', 'count' => 0, 'kwp' => 0.0],
    4 => ['name' => 'PV Stringing', 'count' => 0, 'kwp' => 0.0],
    5 => ['name' => 'Inverter & Battery', 'count' => 0, 'kwp' => 0.0],
    6 => ['name' => 'Commissioning', 'count' => 0, 'kwp' => 0.0],
    7 => ['name' => 'Net Metering', 'count' => 0, 'kwp' => 0.0]
];

$stagesQuery = $conn->query("
    SELECT current_stage, COUNT(*) as stage_count, COALESCE(SUM(system_size_kwp), 0) as stage_kwp
    FROM solar_projects 
    WHERE status NOT IN ('Cancelled')
    GROUP BY current_stage
");
if ($stagesQuery) {
    while ($sRow = $stagesQuery->fetch_assoc()) {
        $stgNum = (int)$sRow['current_stage'];
        if (isset($stagesData[$stgNum])) {
            $stagesData[$stgNum]['count'] = (int)$sRow['stage_count'];
            $stagesData[$stgNum]['kwp'] = (float)$sRow['stage_kwp'];
        }
    }
}

// C. Payments Summary
$payStatsQuery = $conn->query("
    SELECT 
        COALESCE(SUM(amount), 0) as total_confirmed_collected,
        COALESCE(SUM(CASE WHEN payment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN amount ELSE 0 END), 0) as collections_last_30d,
        COUNT(*) as total_payment_records
    FROM solar_payments 
    WHERE status = 'Confirmed'
");
$payStats = $payStatsQuery ? $payStatsQuery->fetch_assoc() : [
    'total_confirmed_collected' => 0, 'collections_last_30d' => 0, 'total_payment_records' => 0
];

// D. Inventory Summary
$invStatsQuery = $conn->query("
    SELECT 
        COUNT(*) as total_skus,
        COALESCE(SUM(quantity), 0) as total_units,
        COALESCE(SUM(quantity * cost), 0) as total_cost,
        COALESCE(SUM(quantity * unit_price), 0) as total_retail
    FROM inventory
");
$invStats = $invStatsQuery ? $invStatsQuery->fetch_assoc() : [
    'total_skus' => 0, 'total_units' => 0, 'total_cost' => 0, 'total_retail' => 0
];

// E. Low Stock (<= 10 units)
$lowStockQuery = $conn->query("SELECT COUNT(*) as count FROM inventory WHERE quantity <= 10");
$lowStockCount = $lowStockQuery ? (int)($lowStockQuery->fetch_assoc()['count'] ?? 0) : 0;

$criticalItems = [];
$critQuery = $conn->query("
    SELECT id, item_name, quantity, category, unit_price, cost, barcode 
    FROM inventory 
    WHERE quantity <= 10 
    ORDER BY quantity ASC 
    LIMIT 4
");
if ($critQuery) {
    while ($row = $critQuery->fetch_assoc()) {
        $criticalItems[] = $row;
    }
}

// F. Purchase Orders Summary
$poStatsQuery = $conn->query("
    SELECT 
        COUNT(*) as total_pos,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) as pending_pos,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN total_amount ELSE 0 END), 0) as pending_amount,
        COALESCE(SUM(CASE WHEN status = 'Received' THEN total_amount ELSE 0 END), 0) as received_amount
    FROM purchase_orders
");
$poStats = $poStatsQuery ? $poStatsQuery->fetch_assoc() : [
    'total_pos' => 0, 'pending_pos' => 0, 'pending_amount' => 0, 'received_amount' => 0
];

// G. Crew Attendance Today
$todayDateStr = date('Y-m-d');
$attendQuery = $conn->query("SELECT COUNT(DISTINCT user_id) as count FROM attendance WHERE attendance_date = '{$todayDateStr}'");
$crewTodayCount = $attendQuery ? (int)($attendQuery->fetch_assoc()['count'] ?? 0) : 0;

$staffTotalQuery = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'staff' AND (status = 'active' OR status IS NULL)");
$totalStaffCount = $staffTotalQuery ? (int)($staffTotalQuery->fetch_assoc()['count'] ?? 0) : 0;

// H. Recent Projects
$recentProjects = [];
$rpQuery = $conn->query("
    SELECT 
        p.*,
        COALESCE(p.stage_name, CONCAT('Stage ', p.current_stage)) AS display_stage,
        COALESCE(q.system_type, p.system_type, 'Grid-Tied') AS display_system_type
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ORDER BY (p.status = 'Completed') ASC, p.created_at DESC
    LIMIT 5
");
if ($rpQuery) {
    while ($row = $rpQuery->fetch_assoc()) {
        $recentProjects[] = $row;
    }
}

// I. Recent Stock Movements
$recentLogs = [];
$histQuery = $conn->query("
    SELECT h.*, i.item_name, i.barcode 
    FROM inventory_history h 
    LEFT JOIN inventory i ON h.item_id = i.id 
    ORDER BY h.created_at DESC 
    LIMIT 5
");
if ($histQuery) {
    while ($row = $histQuery->fetch_assoc()) {
        $recentLogs[] = $row;
    }
}

// J. Recent Purchase Orders
$recentPOs = [];
$rpoQuery = $conn->query("
    SELECT po.*, s.name as supplier_name 
    FROM purchase_orders po 
    LEFT JOIN suppliers s ON po.supplier_id = s.id 
    ORDER BY po.created_at DESC 
    LIMIT 4
");
if ($rpoQuery) {
    while ($row = $rpoQuery->fetch_assoc()) {
        $recentPOs[] = $row;
    }
}

// K. Hardware Categories Distribution
$categoriesData = [];
$catQuery = $conn->query("
    SELECT 
        COALESCE(category, 'General Equipment') as cat_name, 
        COUNT(*) as count, 
        COALESCE(SUM(quantity), 0) as total_qty,
        COALESCE(SUM(quantity * cost), 0) as total_cost
    FROM inventory 
    GROUP BY category 
    ORDER BY total_qty DESC 
    LIMIT 5
");
if ($catQuery) {
    while ($row = $catQuery->fetch_assoc()) {
        $categoriesData[] = $row;
    }
}

// L. Monthly Trajectory (Last 6 Months)
$monthLabels = [];
$monthlyKwp = [];
$monthlyRevenue = [];

for ($i = 5; $i >= 0; $i--) {
    $mTime = strtotime("-{$i} month");
    $mKey = date('Y-m', $mTime);
    $monthLabels[] = date('M', $mTime);

    $mProjQuery = $conn->query("SELECT COALESCE(SUM(system_size_kwp), 0) as kwp FROM solar_projects WHERE DATE_FORMAT(created_at, '%Y-%m') = '{$mKey}'");
    $mKwpVal = $mProjQuery ? (float)($mProjQuery->fetch_assoc()['kwp'] ?? 0) : 0;
    
    $mPayQuery = $conn->query("SELECT COALESCE(SUM(amount), 0) as amount FROM solar_payments WHERE status = 'Confirmed' AND DATE_FORMAT(payment_date, '%Y-%m') = '{$mKey}'");
    $mPayVal = $mPayQuery ? (float)($mPayQuery->fetch_assoc()['amount'] ?? 0) : 0;

    $monthlyKwp[] = $mKwpVal;
    $monthlyRevenue[] = $mPayVal;
}

// 4. Include Header
require_once 'includes/header.php';
?>

<!-- Chart.js via CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="space-y-6">

    <!-- ======================================================== -->
    <!-- 1. DASHBOARD-EXCLUSIVE EXECUTIVE HERO                    -->
    <!-- ======================================================== -->
    <div class="relative rounded-2xl bg-gradient-to-br from-[#0b1329] via-[#0f172a] to-[#1e293b] p-6 sm:p-7 text-white shadow-lg border border-slate-800/80 overflow-hidden">
        
        <!-- Subtle Top Ambient Glow Accent -->
        <div class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-[#00c853]/60 to-transparent"></div>
        
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
            
            <!-- Left: Greeting & Operational Status -->
            <div class="space-y-1.5 max-w-xl">
                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-[11px] font-bold">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#00c853]"></span>
                    <span>Ananeo Solar Hub</span>
                    <span class="text-slate-500">&bull;</span>
                    <span class="text-slate-300 font-medium"><?php echo date('l, M j, Y'); ?></span>
                </div>
                
                <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight pt-1">
                    <?php echo $greeting; ?>, <?php echo htmlspecialchars($_SESSION['username']); ?>
                </h1>
                
                <p class="text-xs sm:text-sm text-slate-300 font-medium leading-relaxed">
                    <?php echo $projStats['active_projects']; ?> projects in progress &bull; <?php echo number_format($projStats['active_kwp'], 1); ?> kWp under installation across Central Luzon.
                </p>
            </div>

            <!-- Right: Quick Action Launchpad -->
            <div class="flex items-center gap-2.5 flex-wrap shrink-0">
                <a href="quotations.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:brightness-105 text-white text-xs font-bold transition-all flex items-center gap-2 shadow-md shadow-emerald-500/10 active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                    <span>New Quotation</span>
                </a>
                <a href="payments.php" class="px-3.5 py-2.5 rounded-xl bg-slate-800/90 hover:bg-slate-700/90 text-slate-200 hover:text-white text-xs font-bold transition-all flex items-center gap-2 border border-slate-700/80 active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span>Payments</span>
                </a>
                <a href="stock_operations.php" class="px-3.5 py-2.5 rounded-xl bg-slate-800/90 hover:bg-slate-700/90 text-slate-200 hover:text-white text-xs font-bold transition-all flex items-center gap-2 border border-slate-700/80 active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    <span>Stock Dispatch</span>
                </a>
                <a href="projects.php" class="px-3.5 py-2.5 rounded-xl bg-slate-800/90 hover:bg-slate-700/90 text-slate-200 hover:text-white text-xs font-bold transition-all flex items-center gap-2 border border-slate-700/80 active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span>Projects</span>
                </a>
            </div>

        </div>

        <!-- Inset Metrics Row -->
        <div class="mt-6 pt-5 border-t border-slate-800/80 grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div>
                <div class="text-[11px] font-bold text-slate-400">Active Capacity</div>
                <div class="text-lg sm:text-xl font-black font-mono text-white mt-0.5">
                    <?php echo number_format($projStats['active_kwp'], 1); ?> <span class="text-xs font-semibold text-emerald-400 font-sans">kWp</span>
                </div>
            </div>
            <div>
                <div class="text-[11px] font-bold text-slate-400">Total Collections</div>
                <div class="text-lg sm:text-xl font-black font-mono text-white mt-0.5">
                    ₱<?php echo number_format($payStats['total_confirmed_collected'], 0); ?>
                </div>
            </div>
            <div>
                <div class="text-[11px] font-bold text-slate-400">Hardware Stock</div>
                <div class="text-lg sm:text-xl font-black font-mono text-white mt-0.5">
                    ₱<?php echo number_format($invStats['total_cost'], 0); ?>
                </div>
            </div>
            <div>
                <div class="text-[11px] font-bold text-slate-400">Crew on Duty</div>
                <div class="text-lg sm:text-xl font-black font-mono text-white mt-0.5">
                    <?php echo $crewTodayCount; ?> <span class="text-xs font-semibold text-slate-400 font-sans">/ <?php echo $totalStaffCount; ?> Staff</span>
                </div>
            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- 2. CORE KPI METRICS                                      -->
    <!-- ======================================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- CARD 1: ACTIVE PROJECTS -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500">Active Projects</span>
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
            </div>
            <div>
                <div class="text-2xl font-black text-slate-900 font-mono tracking-tight">
                    <?php echo number_format($projStats['active_projects']); ?>
                    <span class="text-xs font-semibold text-slate-400 font-sans">ongoing</span>
                </div>
                <p class="text-xs text-slate-500 mt-1 font-medium">
                    <?php echo number_format($projStats['active_kwp'], 1); ?> kWp total capacity
                </p>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-400"><?php echo number_format($projStats['completed_projects']); ?> completed</span>
                <a href="projects.php" class="font-bold text-amber-600 hover:text-amber-700">View projects &rarr;</a>
            </div>
        </div>

        <!-- CARD 2: CONFIRMED COLLECTIONS -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500">Total Collections</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div>
                <div class="text-2xl font-black text-slate-900 font-mono tracking-tight">
                    ₱<?php echo number_format($payStats['total_confirmed_collected'], 2); ?>
                </div>
                <p class="text-xs text-slate-500 mt-1 font-medium">
                    +₱<?php echo number_format($payStats['collections_last_30d'], 0); ?> in last 30 days
                </p>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-400">Receivables: ₱<?php echo number_format($projStats['total_receivables_val'], 0); ?></span>
                <a href="payments.php" class="font-bold text-emerald-600 hover:text-emerald-700">Ledger &rarr;</a>
            </div>
        </div>

        <!-- CARD 3: INVENTORY ASSET VALUE -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500">Inventory Value (Cost)</span>
                <span class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </span>
            </div>
            <div>
                <div class="text-2xl font-black text-slate-900 font-mono tracking-tight">
                    ₱<?php echo number_format($invStats['total_cost'], 2); ?>
                </div>
                <p class="text-xs text-slate-500 mt-1 font-medium">
                    <?php echo number_format($invStats['total_units']); ?> units across <?php echo number_format($invStats['total_skus']); ?> SKUs
                </p>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-400">Retail: ₱<?php echo number_format($invStats['total_retail'], 0); ?></span>
                <a href="inventory.php" class="font-bold text-blue-600 hover:text-blue-700">Stock &rarr;</a>
            </div>
        </div>

        <!-- CARD 4: SUPPLY & ALERTS -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-500">Stock Alerts</span>
                <span class="w-8 h-8 rounded-xl <?php echo $lowStockCount > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600'; ?> flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <?php if ($lowStockCount > 0): ?>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        <?php else: ?>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        <?php endif; ?>
                    </svg>
                </span>
            </div>
            <div>
                <div class="text-2xl font-black <?php echo $lowStockCount > 0 ? 'text-rose-600' : 'text-slate-900'; ?> font-mono tracking-tight">
                    <?php echo $lowStockCount; ?>
                    <span class="text-xs font-semibold text-slate-400 font-sans">items low</span>
                </div>
                <p class="text-xs text-slate-500 mt-1 font-medium">
                    <?php echo $poStats['pending_pos']; ?> purchase order(s) pending
                </p>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-400"><?php echo $crewTodayCount; ?> crew clocked in today</span>
                <a href="<?php echo $lowStockCount > 0 ? 'inventory.php' : 'purchase_orders.php'; ?>" class="font-bold <?php echo $lowStockCount > 0 ? 'text-rose-600 hover:text-rose-700' : 'text-slate-600 hover:text-slate-800'; ?>">
                    <?php echo $lowStockCount > 0 ? 'Restock &rarr;' : 'View POs &rarr;'; ?>
                </a>
            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- 3. INSTALLATION PIPELINE STAGES                          -->
    <!-- ======================================================== -->
    <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h2 class="text-sm font-bold text-slate-900">Project Stages</h2>
            <a href="projects.php" class="text-xs font-bold text-blue-600 hover:text-blue-700">
                All projects (<?php echo $projStats['total_projects']; ?>) &rarr;
            </a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
            <?php 
            foreach ($stagesData as $stgId => $stg): 
                $hasProjects = $stg['count'] > 0;
            ?>
            <div class="p-3 rounded-xl border <?php echo $hasProjects ? 'border-slate-300 bg-white' : 'border-slate-100 bg-slate-50/60'; ?> flex flex-col justify-between">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-[10px] font-bold text-slate-400 font-mono">0<?php echo $stgId; ?></span>
                    <?php if ($hasProjects): ?>
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <?php endif; ?>
                </div>
                <div class="text-xs font-semibold text-slate-700 truncate" title="<?php echo htmlspecialchars($stg['name']); ?>">
                    <?php echo htmlspecialchars($stg['name']); ?>
                </div>
                <div class="mt-2 pt-2 border-t border-slate-100 flex items-baseline justify-between">
                    <span class="text-lg font-black font-mono <?php echo $hasProjects ? 'text-slate-900' : 'text-slate-400'; ?>">
                        <?php echo $stg['count']; ?>
                    </span>
                    <span class="text-[10px] font-mono text-slate-400">
                        <?php echo $stg['kwp'] > 0 ? number_format($stg['kwp'], 1) . ' kWp' : '&mdash;'; ?>
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- 4. TRENDS & INVENTORY BREAKDOWN                          -->
    <!-- ======================================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- Left: Trends Chart (2 Cols) -->
        <div class="lg:col-span-2 bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 border-b border-slate-100 gap-2 mb-4">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Installation &amp; Revenue Trends</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Capacity completed vs collections over the last 6 months</p>
                    </div>
                    <div class="flex items-center gap-4 text-xs font-semibold">
                        <span class="inline-flex items-center gap-1.5 text-slate-600">
                            <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span> Collections (₱)
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-slate-600">
                            <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span> Capacity (kWp)
                        </span>
                    </div>
                </div>

                <div class="relative w-full h-64 sm:h-72">
                    <canvas id="solarTrendChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Right: Inventory Doughnut (1 Col) -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                    <h2 class="text-sm font-bold text-slate-900">Inventory by Category</h2>
                    <span class="text-xs font-mono text-slate-500 font-semibold"><?php echo number_format($invStats['total_units']); ?> units</span>
                </div>
                
                <div class="relative h-40 w-full flex items-center justify-center">
                    <canvas id="componentDoughnutChart"></canvas>
                </div>
            </div>

            <div class="mt-4 space-y-2.5">
                <?php if (!empty($categoriesData)): ?>
                    <?php 
                    $totalCatQty = array_sum(array_column($categoriesData, 'total_qty'));
                    $catColors = ['bg-[#00c853]', 'bg-[#0091ea]', 'bg-amber-400', 'bg-purple-500', 'bg-rose-400'];
                    foreach ($categoriesData as $idx => $cat): 
                        $pct = $totalCatQty > 0 ? round(($cat['total_qty'] / $totalCatQty) * 100) : 0;
                        $colorClass = $catColors[$idx % count($catColors)];
                    ?>
                    <div>
                        <div class="flex justify-between items-center text-xs font-semibold text-slate-700 mb-1">
                            <span class="truncate max-w-[150px]"><?php echo htmlspecialchars($cat['cat_name']); ?></span>
                            <span class="font-mono text-slate-500 text-[11px]"><?php echo number_format($cat['total_qty']); ?> (<?php echo $pct; ?>%)</span>
                        </div>
                        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                            <div class="<?php echo $colorClass; ?> h-full rounded-full" style="width: <?php echo $pct; ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-6 text-slate-400 text-xs">No inventory items found.</div>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- 5. RECENT ACTIVITY & OPERATIONS                          -->
    <!-- ======================================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- Left: Tabbed Activity (2 Cols) -->
        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden flex flex-col justify-between">
            <div>
                <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <h2 class="text-sm font-bold text-slate-900">Recent Activity</h2>

                    <div class="inline-flex p-1 rounded-xl bg-slate-100 text-xs font-bold self-start sm:self-auto">
                        <button type="button" id="tabBtnProjects" onclick="switchOperationsTab('projects')" class="px-3 py-1 rounded-lg bg-white text-slate-900 shadow-2xs transition-all cursor-pointer">
                            Active Projects
                        </button>
                        <button type="button" id="tabBtnInventory" onclick="switchOperationsTab('inventory')" class="px-3 py-1 rounded-lg text-slate-500 hover:text-slate-900 transition-all cursor-pointer">
                            Stock Movements
                        </button>
                    </div>
                </div>

                <!-- Projects Tab -->
                <div id="viewOperationsProjects" class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/80 text-slate-400 font-bold border-b border-slate-100 uppercase tracking-wider text-[10px]">
                                <th class="px-5 py-3">Project</th>
                                <th class="px-5 py-3">Capacity</th>
                                <th class="px-5 py-3">Stage</th>
                                <th class="px-5 py-3 text-right">Contract / Bal</th>
                                <th class="px-5 py-3 text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            <?php if (!empty($recentProjects)): ?>
                                <?php foreach ($recentProjects as $proj): 
                                    $stg = (int)$proj['current_stage'];
                                    $pctProgress = min(100, max(14, round(($stg / 7) * 100)));
                                ?>
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="px-5 py-3">
                                        <div class="font-mono font-bold text-slate-900"><?php echo htmlspecialchars($proj['project_code']); ?></div>
                                        <div class="text-[11px] text-slate-500 truncate max-w-[160px]"><?php echo htmlspecialchars($proj['client_name']); ?></div>
                                    </td>
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        <span class="font-mono font-bold text-slate-800"><?php echo number_format((float)$proj['system_size_kwp'], 2); ?> kWp</span>
                                        <div class="text-[10px] text-slate-400"><?php echo htmlspecialchars($proj['display_system_type']); ?></div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="text-[11px] font-semibold text-slate-700 mb-1 truncate max-w-[140px]"><?php echo htmlspecialchars($proj['display_stage']); ?></div>
                                        <div class="w-24 h-1 bg-slate-100 rounded-full overflow-hidden">
                                            <div class="bg-emerald-500 h-full rounded-full" style="width: <?php echo $pctProgress; ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-right font-mono whitespace-nowrap">
                                        <div class="font-bold text-slate-900">₱<?php echo number_format((float)$proj['contract_amount'], 2); ?></div>
                                        <div class="text-[10px] text-slate-400">Bal: ₱<?php echo number_format((float)$proj['balance_amount'], 2); ?></div>
                                    </td>
                                    <td class="px-5 py-3 text-center whitespace-nowrap">
                                        <a href="projects.php" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors">
                                            View
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="px-5 py-8 text-center text-slate-400">No active projects found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Stock Movements Tab -->
                <div id="viewOperationsInventory" class="overflow-x-auto hidden">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/80 text-slate-400 font-bold border-b border-slate-100 uppercase tracking-wider text-[10px]">
                                <th class="px-5 py-3">Type</th>
                                <th class="px-5 py-3">Item</th>
                                <th class="px-5 py-3 text-center">Qty</th>
                                <th class="px-5 py-3">Recipient</th>
                                <th class="px-5 py-3 text-right">Date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            <?php if (!empty($recentLogs)): ?>
                                <?php foreach ($recentLogs as $log): ?>
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        <?php if ($log['is_voided'] == 1): ?>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Voided</span>
                                        <?php elseif ($log['action_type'] === 'Stock In'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">+ In</span>
                                        <?php else: ?>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">- Out</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="font-bold text-slate-900"><?php echo htmlspecialchars($log['item_name'] ?? 'Item #' . $log['item_id']); ?></div>
                                    </td>
                                    <td class="px-5 py-3 text-center font-mono font-bold text-slate-800">
                                        <?php echo number_format($log['quantity']); ?>
                                    </td>
                                    <td class="px-5 py-3 text-slate-500">
                                        <?php echo htmlspecialchars($log['recipient'] ?: 'Internal Warehouse'); ?>
                                    </td>
                                    <td class="px-5 py-3 text-right font-mono text-[11px] text-slate-400 whitespace-nowrap">
                                        <?php echo date('M d, H:i', strtotime($log['created_at'])); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="px-5 py-8 text-center text-slate-400">No stock movements recorded.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="px-5 py-3 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-400">Recent entries</span>
                <a href="projects.php" id="footerLinkAll" class="font-bold text-blue-600 hover:text-blue-700">
                    Full tracker &rarr;
                </a>
            </div>
        </div>

        <!-- Right: Low Stock & POs (1 Col) -->
        <div class="space-y-6">
            
            <!-- Low Stock -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-3">
                    <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Low Stock Watchlist</h2>
                    <a href="inventory.php" class="text-[11px] font-bold text-rose-600 hover:text-rose-700">View all &rarr;</a>
                </div>

                <?php if (!empty($criticalItems)): ?>
                    <div class="space-y-2.5">
                        <?php foreach ($criticalItems as $crit): 
                            $percent = min(100, max(10, round(($crit['quantity'] / 10) * 100)));
                        ?>
                        <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-100">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-slate-800 truncate max-w-[150px]"><?php echo htmlspecialchars($crit['item_name']); ?></span>
                                <span class="text-xs font-black text-rose-600 font-mono"><?php echo $crit['quantity']; ?> left</span>
                            </div>
                            <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-rose-500 h-full rounded-full" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="py-6 text-center text-slate-400 text-xs">All inventory levels are sufficient.</div>
                <?php endif; ?>
            </div>

            <!-- Recent Purchase Orders -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-3">
                    <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Recent Purchase Orders</h2>
                    <a href="purchase_orders.php" class="text-[11px] font-bold text-blue-600 hover:text-blue-700">All POs &rarr;</a>
                </div>

                <?php if (!empty($recentPOs)): ?>
                    <div class="space-y-2">
                        <?php foreach ($recentPOs as $po): ?>
                        <div class="flex items-center justify-between p-2 rounded-xl hover:bg-slate-50 border border-slate-100 transition-colors">
                            <div>
                                <span class="text-xs font-mono font-bold text-blue-600"><?php echo htmlspecialchars($po['po_number']); ?></span>
                                <p class="text-[10px] text-slate-500 truncate max-w-[130px]"><?php echo htmlspecialchars($po['supplier_name'] ?: 'Vendor'); ?></p>
                            </div>
                            <div class="text-right">
                                <span class="text-xs font-bold text-slate-800 font-mono">₱<?php echo number_format($po['total_amount'], 2); ?></span>
                                <div>
                                    <span class="inline-block text-[9px] font-bold px-1.5 py-0.5 rounded <?php echo $po['status'] === 'Received' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'; ?>">
                                        <?php echo htmlspecialchars($po['status']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="py-6 text-center text-slate-400 text-xs">No recent purchase orders.</div>
                <?php endif; ?>
            </div>

            <!-- Active Crew -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-2xs">
                <div class="flex items-center justify-between pb-2 border-b border-slate-100 mb-3">
                    <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Field Attendance</h2>
                    <a href="attendance.php" class="text-[11px] font-bold text-blue-600 hover:text-blue-700">Attendance &rarr;</a>
                </div>
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xl font-black text-slate-900 font-mono">
                            <?php echo $crewTodayCount; ?> <span class="text-xs font-semibold text-slate-400 font-sans">/ <?php echo $totalStaffCount; ?> staff</span>
                        </div>
                        <div class="text-[11px] text-slate-500">Clocked in today</div>
                    </div>
                    <a href="attendance.php" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors">
                        View Log
                    </a>
                </div>
            </div>

        </div>

    </div>

</div>

<!-- Client-side Tab & Chart Scripts -->
<script>
function switchOperationsTab(tab) {
    const btnProj = document.getElementById('tabBtnProjects');
    const btnInv = document.getElementById('tabBtnInventory');
    const viewProj = document.getElementById('viewOperationsProjects');
    const viewInv = document.getElementById('viewOperationsInventory');
    const linkAll = document.getElementById('footerLinkAll');

    if (tab === 'projects') {
        btnProj.className = 'px-3 py-1 rounded-lg bg-white text-slate-900 shadow-2xs transition-all cursor-pointer';
        btnInv.className = 'px-3 py-1 rounded-lg text-slate-500 hover:text-slate-900 transition-all cursor-pointer';
        viewProj.classList.remove('hidden');
        viewInv.classList.add('hidden');
        if (linkAll) {
            linkAll.innerText = 'Full tracker →';
            linkAll.href = 'projects.php';
        }
    } else {
        btnInv.className = 'px-3 py-1 rounded-lg bg-white text-slate-900 shadow-2xs transition-all cursor-pointer';
        btnProj.className = 'px-3 py-1 rounded-lg text-slate-500 hover:text-slate-900 transition-all cursor-pointer';
        viewInv.classList.remove('hidden');
        viewProj.classList.add('hidden');
        if (linkAll) {
            linkAll.innerText = 'Stock operations →';
            linkAll.href = 'stock_operations.php';
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    
    // 1. Installation & Revenue Trend Chart
    const ctxTrend = document.getElementById('solarTrendChart');
    if (ctxTrend) {
        new Chart(ctxTrend, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($monthLabels); ?>,
                datasets: [
                    {
                        type: 'line',
                        label: 'Capacity (kWp)',
                        data: <?php echo json_encode($monthlyKwp); ?>,
                        borderColor: '#00c853',
                        backgroundColor: 'rgba(0, 200, 83, 0.08)',
                        borderWidth: 2.5,
                        pointBackgroundColor: '#00c853',
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2,
                        pointRadius: 3.5,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: true,
                        yAxisID: 'y1'
                    },
                    {
                        type: 'bar',
                        label: 'Revenue (₱)',
                        data: <?php echo json_encode($monthlyRevenue); ?>,
                        backgroundColor: 'rgba(0, 145, 234, 0.75)',
                        hoverBackgroundColor: '#0091ea',
                        borderRadius: 5,
                        barPercentage: 0.45,
                        yAxisID: 'y'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        titleColor: '#ffffff',
                        bodyColor: '#cbd5e1',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: function(context) {
                                if (context.dataset.yAxisID === 'y1') {
                                    return ' Capacity: ' + Number(context.parsed.y).toLocaleString() + ' kWp';
                                }
                                return ' Revenue: ₱' + Number(context.parsed.y).toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { weight: '600', size: 11 }, color: '#64748b' }
                    },
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        grid: { color: '#f1f5f9' },
                        ticks: {
                            callback: function(val) {
                                if (val >= 1000000) return '₱' + (val / 1000000).toFixed(1) + 'M';
                                if (val >= 1000) return '₱' + (val / 1000).toFixed(0) + 'k';
                                return '₱' + val;
                            },
                            font: { size: 10 },
                            color: '#94a3b8'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: {
                            callback: function(val) { return val + ' kWp'; },
                            font: { size: 10 },
                            color: '#00c853'
                        }
                    }
                }
            }
        });
    }

    // 2. Hardware Allocation Doughnut Chart
    const ctxDoughnut = document.getElementById('componentDoughnutChart');
    if (ctxDoughnut) {
        <?php 
        $catLabels = !empty($categoriesData) ? array_column($categoriesData, 'cat_name') : ['Panels', 'Inverters', 'Batteries', 'Mounting', 'BOS'];
        $catValues = !empty($categoriesData) ? array_column($categoriesData, 'total_qty') : [45, 25, 20, 35, 15];
        ?>
        new Chart(ctxDoughnut, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($catLabels); ?>,
                datasets: [{
                    data: <?php echo json_encode($catValues); ?>,
                    backgroundColor: [
                        '#00c853',
                        '#0091ea',
                        '#fbbf24',
                        '#a855f7',
                        '#f43f5e'
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        titleColor: '#ffffff',
                        bodyColor: '#cbd5e1',
                        padding: 10,
                        cornerRadius: 8
                    }
                }
            }
        });
    }

});
</script>

<?php 
// Include Footer
require_once 'includes/footer.php'; 
?>
