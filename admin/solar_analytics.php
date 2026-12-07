<?php
// admin/solar_analytics.php
// Solar Engineering, Generation & Decarbonization Analytics Engine
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once '../conn/conn.php';
global $conn;
require_once __DIR__ . '/api/solar_workflow_schema.php';
ensureSolarWorkflowSchema($conn);

$pageTitle = 'Solar Analytics & Performance Engine';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');

// -------------------------------------------------------------
// 1. DATA AGGREGATION & SOLAR ENGINEERING CALCULATIONS
// -------------------------------------------------------------

// Benchmark constants (Philippine NEECO II / Meralco standard)
$PSH_BENCHMARK = 4.60;          // Peak Sun Hours (Central Luzon)
$SYSTEM_PR = 0.80;              // Performance Ratio (80% derated)
$UTILITY_RATE_DEFAULT = 14.81;  // ₱/kWh Central Luzon benchmark
$GRID_EXPORT_FACTOR = 0.95;     // 95% net metering savings multiplier
$CO2_FACTOR = 0.71;             // kg CO2 avoided per kWh
$COAL_FACTOR = 0.40;            // kg coal saved per kWh over lifetime
$TREE_FACTOR = 21.8;            // kg CO2 absorbed per tree per year

// Fetch active benchmark utility tariff from database
$defRateQ = $conn->query("SELECT provider_name, total_rate_kwh, export_credit_factor FROM solar_utility_rates WHERE status = 'Active' AND is_default = 1 LIMIT 1");
if ($defRateQ && $defR = $defRateQ->fetch_assoc()) {
    $UTILITY_RATE_DEFAULT = (float)$defR['total_rate_kwh'];
    if (!empty($defR['export_credit_factor'])) {
        $GRID_EXPORT_FACTOR = (float)$defR['export_credit_factor'];
    }
}

// Fetch all non-cancelled solar projects
$projectsQuery = "
    SELECT 
        p.*,
        c.client_type,
        c.utility_provider,
        COALESCE(c.monthly_electric_bill, 0) as monthly_electric_bill
    FROM solar_projects p
    LEFT JOIN solar_clients c ON (p.client_name = c.client_name OR p.client_phone = c.client_phone)
    WHERE p.status != 'Cancelled'
    ORDER BY p.id DESC
";
$pResult = $conn->query($projectsQuery);

$projectsList = [];
$totalCapacityKwp = 0.0;
$completedCapacityKwp = 0.0;
$activePipelineKwp = 0.0;
$totalContractValue = 0.0;
$totalCollectedValue = 0.0;

$topologyStats = [
    'Grid-Tied' => ['count' => 0, 'kwp' => 0.0],
    'Hybrid Energy Storage' => ['count' => 0, 'kwp' => 0.0],
    'Off-Grid' => ['count' => 0, 'kwp' => 0.0]
];

$segmentStats = [
    'Commercial' => ['count' => 0, 'kwp' => 0.0],
    'Residential' => ['count' => 0, 'kwp' => 0.0],
    'Agricultural' => ['count' => 0, 'kwp' => 0.0],
    'Industrial' => ['count' => 0, 'kwp' => 0.0]
];

$stagesVelocity = [
    1 => ['name' => 'Site Survey', 'count' => 0, 'kwp' => 0.0],
    2 => ['name' => 'BOM Hardware Staged', 'count' => 0, 'kwp' => 0.0],
    3 => ['name' => 'Roof Racking & Mounting', 'count' => 0, 'kwp' => 0.0],
    4 => ['name' => 'PV Stringing & DC Cabling', 'count' => 0, 'kwp' => 0.0],
    5 => ['name' => 'Inverter, Battery & BOS', 'count' => 0, 'kwp' => 0.0],
    6 => ['name' => 'Testing & Commissioning', 'count' => 0, 'kwp' => 0.0],
    7 => ['name' => 'Net-Metering Turn-On', 'count' => 0, 'kwp' => 0.0]
];

if ($pResult && $pResult->num_rows > 0) {
    while ($row = $pResult->fetch_assoc()) {
        $kwp = (float)($row['system_size_kwp'] ?? 0);
        $totalCapacityKwp += $kwp;

        if ($row['status'] === 'Completed') {
            $completedCapacityKwp += $kwp;
        } else {
            $activePipelineKwp += $kwp;
        }

        $cVal = (float)($row['contract_amount'] ?? 0);
        $bVal = (float)($row['balance_amount'] ?? 0);
        $totalContractValue += $cVal;
        $totalCollectedValue += ($cVal - $bVal);

        // Normalize Topology
        $rawType = trim($row['system_type'] ?? 'Grid-Tied');
        if (stripos($rawType, 'Hybrid') !== false || stripos($rawType, 'Storage') !== false || stripos($rawType, 'Battery') !== false) {
            $normType = 'Hybrid Energy Storage';
        } elseif (stripos($rawType, 'Off') !== false) {
            $normType = 'Off-Grid';
        } else {
            $normType = 'Grid-Tied';
        }
        $row['norm_type'] = $normType;
        if (isset($topologyStats[$normType])) {
            $topologyStats[$normType]['count']++;
            $topologyStats[$normType]['kwp'] += $kwp;
        }

        // Normalize Sector
        $rawClient = $row['client_name'] ?? '';
        $rawSegment = $row['client_type'] ?? '';
        if (stripos($rawSegment, 'Commercial') !== false || stripos($rawClient, 'Inc') !== false || stripos($rawClient, 'Corp') !== false || stripos($rawClient, 'Center') !== false) {
            $normSeg = 'Commercial';
        } elseif (stripos($rawSegment, 'Agri') !== false || stripos($rawClient, 'Farm') !== false || stripos($rawClient, 'Poultry') !== false) {
            $normSeg = 'Agricultural';
        } elseif (stripos($rawSegment, 'Industrial') !== false || stripos($rawClient, 'Warehousing') !== false || stripos($rawClient, 'Plant') !== false) {
            $normSeg = 'Industrial';
        } else {
            $normSeg = 'Residential';
        }
        $row['norm_segment'] = $normSeg;
        if (isset($segmentStats[$normSeg])) {
            $segmentStats[$normSeg]['count']++;
            $segmentStats[$normSeg]['kwp'] += $kwp;
        }

        // Stage velocity
        $stg = (int)($row['current_stage'] ?? 1);
        if ($stg < 1) $stg = 1;
        if ($stg > 7) $stg = 7;
        if (isset($stagesVelocity[$stg])) {
            $stagesVelocity[$stg]['count']++;
            $stagesVelocity[$stg]['kwp'] += $kwp;
        }

        // Compute solar engineering metrics
        $annualMwh = round(($kwp * $PSH_BENCHMARK * 365 * $SYSTEM_PR) / 1000, 2);
        $annualSavings = round($kwp * $PSH_BENCHMARK * 365 * $SYSTEM_PR * $UTILITY_RATE_DEFAULT * $GRID_EXPORT_FACTOR, 2);
        $co2Tons = round(($annualMwh * 1000 * $CO2_FACTOR) / 1000, 1);
        $trees = round(($annualMwh * 1000 * $CO2_FACTOR) / $TREE_FACTOR);
        $coalTons = round(($annualMwh * 1000 * 20 * $COAL_FACTOR) / 1000, 1);

        $row['calc_annual_mwh'] = $annualMwh;
        $row['calc_annual_savings'] = $annualSavings;
        $row['calc_co2_tons'] = $co2Tons;
        $row['calc_trees'] = $trees;
        $row['calc_coal_tons'] = $coalTons;

        $projectsList[] = $row;
    }
}

// Global engineering telemetry
$totalAnnualEnergyMwh = round(($totalCapacityKwp * $PSH_BENCHMARK * 365 * $SYSTEM_PR) / 1000, 2);
$totalAnnualSavingsPhp = round($totalCapacityKwp * $PSH_BENCHMARK * 365 * $SYSTEM_PR * $UTILITY_RATE_DEFAULT * $GRID_EXPORT_FACTOR, 2);
$totalLifetimeCo2Tons = round(($totalAnnualEnergyMwh * 1000 * $CO2_FACTOR * 25) / 1000, 1); // 25-year design lifespan
$totalAnnualCo2Tons = round(($totalAnnualEnergyMwh * 1000 * $CO2_FACTOR) / 1000, 1);
$totalTreesPlanted = round(($totalAnnualEnergyMwh * 1000 * $CO2_FACTOR) / $TREE_FACTOR);
$totalCoalAvoidedTons = round(($totalAnnualEnergyMwh * 1000 * $COAL_FACTOR * 20) / 1000, 1);

// Monthly trajectory calculation (Last 6 Months)
$monthLabels = [];
$monthlyKwpAdded = [];
$monthlyAnnualMwhAdded = [];

for ($i = 5; $i >= 0; $i--) {
    $mTime = strtotime("-{$i} month");
    $mKey = date('Y-m', $mTime);
    $monthLabels[] = date('M Y', $mTime);

    $mQuery = $conn->query("
        SELECT COALESCE(SUM(system_size_kwp), 0) as m_kwp 
        FROM solar_projects 
        WHERE status != 'Cancelled' AND DATE_FORMAT(created_at, '%Y-%m') = '{$mKey}'
    ");
    $valKwp = $mQuery ? (float)($mQuery->fetch_assoc()['m_kwp'] ?? 0) : 0;
    
    $monthlyKwpAdded[] = $valKwp;
    $monthlyAnnualMwhAdded[] = round(($valKwp * $PSH_BENCHMARK * 365 * $SYSTEM_PR) / 1000, 2);
}

require_once 'includes/header.php';
?>

<!-- Chart.js Engine -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="space-y-6 pb-12">

    <!-- ======================================================== -->
    <!-- 1. EXECUTIVE TITLE & TELEMETRY TOOLBAR                   -->
    <!-- ======================================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-2 border-b border-slate-200/80">
        <div>
            <!-- Breadcrumbs -->
            <div class="flex items-center gap-2 text-xs text-slate-400 font-medium mb-1.5">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors">Admin</a>
                <span>/</span>
                <span class="text-slate-500 font-semibold">Reports &amp; Analytics</span>
                <span>/</span>
                <span class="text-[#0091ea] font-extrabold uppercase tracking-wider">Solar Analytics</span>
            </div>

            <!-- Page Title -->
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Solar Analytics &amp; EPC Performance</h1>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-mono font-bold bg-emerald-50 text-[#00c853] border border-emerald-200">
                    <span class="w-2 h-2 rounded-full bg-[#00c853] animate-ping"></span>
                    <span>4.60 PSH Central Luzon Standard</span>
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl leading-relaxed">
                Comprehensive solar photovoltaic generation modeling, cumulative EPC capacity growth (kWp), 7-stage installation velocity, and 25-year lifetime decarbonization offsets.
            </p>
        </div>

        <!-- Right Action Toolbar -->
        <div class="flex items-center gap-2.5 flex-wrap shrink-0 print:hidden">
            <!-- Period Selector Pill Group -->
            <div class="p-1 rounded-xl bg-slate-100 border border-slate-200/80 flex items-center text-xs font-bold text-slate-600">
                <button type="button" onclick="setAnalyticsPeriod('all', this)" class="period-btn px-3 py-1.5 rounded-lg bg-white text-slate-900 shadow-2xs transition-all cursor-pointer">All Time</button>
                <button type="button" onclick="setAnalyticsPeriod('2026', this)" class="period-btn px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-900 transition-all cursor-pointer">2026 YTD</button>
                <button type="button" onclick="setAnalyticsPeriod('6m', this)" class="period-btn px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-900 transition-all cursor-pointer">Last 6 Mos</button>
            </div>

            <!-- Export CSV Button -->
            <button onclick="exportSolarAnalyticsCSV()" class="px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs border border-slate-200 shadow-xs hover:shadow-sm transition-all flex items-center gap-2 btn-press cursor-pointer">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Export Audit (CSV)</span>
            </button>

            <!-- Print Dossier Button -->
            <button onclick="window.print()" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:brightness-105 text-white font-extrabold text-xs shadow-md shadow-emerald-500/15 transition-all flex items-center gap-2 btn-press cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Print Dossier</span>
            </button>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- 2. MASTER SOLAR TELEMETRY BAROMETER (4 CARDS)            -->
    <!-- ======================================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- Card 1: Cumulative Installed Capacity -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Portfolio Capacity</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
            </div>
            <div class="flex items-baseline gap-2">
                <span class="text-2xl sm:text-3xl font-black font-mono text-slate-900 tabular-nums">
                    <?php echo number_format($totalCapacityKwp, 2); ?>
                </span>
                <span class="text-xs font-black text-slate-500 uppercase font-mono">kWp</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs pt-2.5 border-t border-slate-100">
                <span class="text-slate-500 font-medium">Completed: <strong class="text-slate-800 font-mono"><?php echo number_format($completedCapacityKwp, 1); ?> kWp</strong></span>
                <span class="text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md font-mono text-[10px] font-bold border border-emerald-200">
                    <?php echo count($projectsList); ?> Sites
                </span>
            </div>
        </div>

        <!-- Card 2: Annual Projected Solar Generation Yield -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-amber-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Annual Energy Yield</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </span>
            </div>
            <div class="flex items-baseline gap-2">
                <span class="text-2xl sm:text-3xl font-black font-mono text-slate-900 tabular-nums">
                    <?php echo number_format($totalAnnualEnergyMwh, 2); ?>
                </span>
                <span class="text-xs font-black text-amber-600 uppercase font-mono">MWh / Yr</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs pt-2.5 border-t border-slate-100">
                <span class="text-slate-500 font-medium">Daily Avg: <strong class="text-slate-800 font-mono"><?php echo number_format(($totalAnnualEnergyMwh * 1000) / 365, 0); ?> kWh</strong></span>
                <span class="text-amber-700 bg-amber-50 px-2 py-0.5 rounded-md font-mono text-[10px] font-bold border border-amber-200">
                    80% PR Derated
                </span>
            </div>
        </div>

        <!-- Card 3: Annual Client Financial Savings -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-blue-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Annual Utility Savings</span>
                <span class="w-9 h-9 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div class="flex items-baseline gap-1.5">
                <span class="text-slate-400 text-lg font-bold font-mono">₱</span>
                <span class="text-2xl sm:text-3xl font-black font-mono text-slate-900 tabular-nums">
                    <?php echo number_format($totalAnnualSavingsPhp, 2); ?>
                </span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs pt-2.5 border-t border-slate-100">
                <span class="text-slate-500 font-medium">Monthly: <strong class="text-slate-800 font-mono">₱<?php echo number_format($totalAnnualSavingsPhp / 12, 0); ?></strong></span>
                <span class="text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md font-mono text-[10px] font-bold border border-blue-200">
                    ₱14.81/kWh
                </span>
            </div>
        </div>

        <!-- Card 4: 25-Year Decarbonization (ESG Offsets) -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Lifetime CO₂ Avoidance</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div class="flex items-baseline gap-2">
                <span class="text-2xl sm:text-3xl font-black font-mono text-slate-900 tabular-nums">
                    <?php echo number_format($totalLifetimeCo2Tons, 1); ?>
                </span>
                <span class="text-xs font-black text-emerald-600 uppercase font-mono">Tons CO₂</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs pt-2.5 border-t border-slate-100">
                <span class="text-slate-500 font-medium">Equiv: <strong class="text-slate-800 font-mono"><?php echo number_format($totalTreesPlanted); ?> Trees</strong></span>
                <span class="text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md font-mono text-[10px] font-bold border border-emerald-200">
                    25-Year Life
                </span>
            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- 3. INTERACTIVE ANALYTICAL CHARTS (2-COLUMN GRID)        -->
    <!-- ======================================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Chart 1: Capacity & Generation Trajectory (8 cols) -->
        <div class="lg:col-span-8 bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs flex flex-col justify-between">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                        <span>Solar EPC Capacity Trajectory &amp; Projected Output</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">Monthly cumulative solar PV additions and annual electrical generation output.</p>
                </div>
                <div class="flex items-center gap-4 text-xs font-bold text-slate-600">
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-md bg-[#00c853]"></span>
                        <span>Capacity (kWp)</span>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-1 bg-[#0091ea] rounded-full"></span>
                        <span>Yield (MWh/yr)</span>
                    </span>
                </div>
            </div>

            <!-- Canvas Container -->
            <div class="relative h-72 sm:h-80 w-full">
                <canvas id="capacityTrajectoryChart"></canvas>
            </div>
        </div>

        <!-- Chart 2: System Topology & Storage Adoption (4 cols) -->
        <div class="lg:col-span-4 bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs flex flex-col justify-between">
            <div>
                <h2 class="text-base font-extrabold text-slate-900 tracking-tight flex items-center gap-2 mb-1">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                    <span>System Topology Mix</span>
                </h2>
                <p class="text-xs text-slate-400 mb-4">Grid-Tied vs Battery Storage (BESS) vs Off-Grid systems.</p>
                
                <div class="relative h-56 w-full flex items-center justify-center">
                    <canvas id="topologyDonutChart"></canvas>
                </div>
            </div>

            <!-- Topology Breakdown Legend -->
            <div class="pt-4 border-t border-slate-100 space-y-2 text-xs">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2 text-slate-600 font-semibold">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                        <span>Grid-Tied</span>
                    </span>
                    <span class="font-mono font-bold text-slate-900">
                        <?php echo number_format($topologyStats['Grid-Tied']['kwp'], 1); ?> kWp 
                        <span class="text-slate-400 font-normal text-[11px]">(<?php echo $totalCapacityKwp > 0 ? round(($topologyStats['Grid-Tied']['kwp'] / $totalCapacityKwp) * 100) : 0; ?>%)</span>
                    </span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2 text-slate-600 font-semibold">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                        <span>Hybrid (Storage)</span>
                    </span>
                    <span class="font-mono font-bold text-slate-900">
                        <?php echo number_format($topologyStats['Hybrid Energy Storage']['kwp'], 1); ?> kWp 
                        <span class="text-slate-400 font-normal text-[11px]">(<?php echo $totalCapacityKwp > 0 ? round(($topologyStats['Hybrid Energy Storage']['kwp'] / $totalCapacityKwp) * 100) : 0; ?>%)</span>
                    </span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2 text-slate-600 font-semibold">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                        <span>Off-Grid</span>
                    </span>
                    <span class="font-mono font-bold text-slate-900">
                        <?php echo number_format($topologyStats['Off-Grid']['kwp'], 1); ?> kWp 
                        <span class="text-slate-400 font-normal text-[11px]">(<?php echo $totalCapacityKwp > 0 ? round(($topologyStats['Off-Grid']['kwp'] / $totalCapacityKwp) * 100) : 0; ?>%)</span>
                    </span>
                </div>
            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- 4. EPC LIFECYCLE VELOCITY & SECTOR DISTRIBUTION          -->
    <!-- ======================================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- 7-Stage Milestone Velocity (7 cols) -->
        <div class="lg:col-span-7 bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 tracking-tight">7-Stage EPC Installation Pipeline Velocity</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Capacity volume (kWp) distributed across project installation stages.</p>
                </div>
                <span class="px-2.5 py-1 rounded-xl bg-slate-100 text-slate-700 font-mono text-xs font-bold">
                    <?php echo count($projectsList); ?> Total Projects
                </span>
            </div>

            <!-- Stages Progress Bars -->
            <div class="space-y-3.5">
                <?php foreach($stagesVelocity as $sNum => $stg): 
                    $pct = $totalCapacityKwp > 0 ? round(($stg['kwp'] / $totalCapacityKwp) * 100, 1) : 0;
                    $stageColors = [
                        1 => 'bg-slate-400',
                        2 => 'bg-indigo-500',
                        3 => 'bg-sky-500',
                        4 => 'bg-teal-500',
                        5 => 'bg-blue-600',
                        6 => 'bg-amber-500',
                        7 => 'bg-emerald-500'
                    ];
                    $barColor = $stageColors[$sNum] ?? 'bg-emerald-500';
                ?>
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-bold text-slate-700 flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-black"><?php echo $sNum; ?></span>
                                <span><?php echo $stg['name']; ?></span>
                            </span>
                            <span class="font-mono text-slate-600 font-semibold">
                                <strong class="text-slate-900 font-bold"><?php echo number_format($stg['kwp'], 1); ?> kWp</strong> 
                                <span class="text-slate-400 font-normal">(<?php echo $stg['count']; ?> sites &bull; <?php echo $pct; ?>%)</span>
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                            <div class="<?php echo $barColor; ?> h-full rounded-full transition-all duration-500" style="width: <?php echo max(3, $pct); ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Philippine Regional Benchmark Comparator (5 cols) -->
        <div class="lg:col-span-5 bg-gradient-to-br from-[#0b1220] to-[#0f172a] rounded-3xl p-6 text-white shadow-xl relative overflow-hidden flex flex-col justify-between">
            <div class="absolute -top-24 -right-24 w-60 h-60 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
            
            <div>
                <div class="flex items-center justify-between mb-4 pb-3 border-b border-white/10">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                        <h2 class="text-sm font-black uppercase tracking-wider text-slate-200">Philippine Solar Standards</h2>
                    </div>
                    <span class="text-[10px] font-mono font-bold text-emerald-400 bg-emerald-500/10 px-2 py-0.5 rounded-md border border-emerald-500/20">
                        ERC RA 9513 Baseline
                    </span>
                </div>

                <div class="space-y-3.5 text-xs">
                    <div class="p-3 rounded-xl bg-white/[0.04] border border-white/10 flex items-center justify-between">
                        <div>
                            <span class="block text-slate-400 text-[10px] uppercase font-bold tracking-wider">Central Luzon Irradiation</span>
                            <span class="font-bold text-white text-sm">Peak Sun Hours (PSH)</span>
                        </div>
                        <div class="text-right">
                            <span class="font-mono font-black text-emerald-400 text-base">4.60</span>
                            <span class="text-[10px] text-slate-400 block font-mono">hours / day</span>
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-white/[0.04] border border-white/10 flex items-center justify-between">
                        <div>
                            <span class="block text-slate-400 text-[10px] uppercase font-bold tracking-wider">Reference Utility Tariff</span>
                            <span class="font-bold text-white text-sm">NEECO II / Meralco Avg</span>
                        </div>
                        <div class="text-right">
                            <span class="font-mono font-black text-sky-400 text-base">₱14.81</span>
                            <span class="text-[10px] text-slate-400 block font-mono">per kWh</span>
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-white/[0.04] border border-white/10 flex items-center justify-between">
                        <div>
                            <span class="block text-slate-400 text-[10px] uppercase font-bold tracking-wider">IEEE / NREL Derating Factor</span>
                            <span class="font-bold text-white text-sm">System Performance Ratio</span>
                        </div>
                        <div class="text-right">
                            <span class="font-mono font-black text-amber-400 text-base">80.0%</span>
                            <span class="text-[10px] text-slate-400 block font-mono">PR Efficiency</span>
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-white/[0.04] border border-white/10 flex items-center justify-between">
                        <div>
                            <span class="block text-slate-400 text-[10px] uppercase font-bold tracking-wider">Carbon Emission Reduction</span>
                            <span class="font-bold text-white text-sm">Philippine Grid Factor</span>
                        </div>
                        <div class="text-right">
                            <span class="font-mono font-black text-teal-400 text-base">0.71</span>
                            <span class="text-[10px] text-slate-400 block font-mono">kg CO₂ / kWh</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-white/10 flex items-center justify-between text-[11px] text-slate-400">
                <span>Calculations updated in real-time</span>
                <span class="font-mono text-emerald-400">Asia/Manila (PST)</span>
            </div>
        </div>

    </div>

    <!-- ======================================================== -->
    <!-- 5. DETAILED SOLAR INSTALLATION SITES PORTFOLIO           -->
    <!-- ======================================================== -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        
        <!-- Table Top Control Bar -->
        <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                    <span>Solar Installation Portfolio &amp; Site Yield Audit</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-blue-50 text-[#0091ea] font-mono text-xs font-bold border border-blue-200">
                        <?php echo count($projectsList); ?> Recorded Sites
                    </span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">Itemized energy yield (MWh), annual monetary savings (₱), and lifetime decarbonization per installation site.</p>
            </div>

            <!-- Search & Filters -->
            <div class="flex items-center gap-2.5 flex-wrap">
                <!-- Search Input with Keyboard Shortcut '/' -->
                <div class="relative w-full sm:w-64">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 pointer-events-none">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input 
                        type="text" 
                        id="solarSearchInput" 
                        oninput="filterSolarSites()"
                        placeholder="Search client, code, inverter... (/)" 
                        class="w-full pl-9 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:bg-white focus:border-[#0091ea] focus:ring-2 focus:ring-[#0091ea]/15 transition-all">
                    <button type="button" onclick="clearSolarSearch()" id="clearSolarSearchBtn" class="hidden absolute inset-y-0 right-0 flex items-center pr-2.5 text-slate-400 hover:text-slate-600">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Topology Filter -->
                <select id="topologyFilter" onchange="filterSolarSites()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#0091ea]">
                    <option value="all">All Topologies</option>
                    <option value="grid-tied">Grid-Tied</option>
                    <option value="hybrid">Hybrid ESS</option>
                    <option value="off-grid">Off-Grid</option>
                </select>

                <!-- Sector Filter -->
                <select id="sectorFilter" onchange="filterSolarSites()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#0091ea]">
                    <option value="all">All Sectors</option>
                    <option value="commercial">Commercial</option>
                    <option value="residential">Residential</option>
                    <option value="agricultural">Agricultural</option>
                    <option value="industrial">Industrial</option>
                </select>
            </div>
        </div>

        <!-- Table View -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse" id="solarSitesTable">
                <thead>
                    <tr class="bg-slate-50/80 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200/80">
                        <th class="px-6 py-3.5">Site / Client Profile</th>
                        <th class="px-6 py-3.5">System Size</th>
                        <th class="px-6 py-3.5">Topology &amp; Specs</th>
                        <th class="px-6 py-3.5">Annual Yield</th>
                        <th class="px-6 py-3.5">Annual Savings</th>
                        <th class="px-6 py-3.5">Lifetime CO₂</th>
                        <th class="px-6 py-3.5">EPC Stage</th>
                        <th class="px-6 py-3.5 text-right print:hidden">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs text-slate-600">
                    <?php if (count($projectsList) === 0): ?>
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-300 flex items-center justify-center mx-auto mb-2">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                </div>
                                <p class="font-bold text-slate-700 text-sm">No solar projects recorded yet</p>
                                <p class="text-xs text-slate-400 mt-1">Convert proposals from Quotations or create new projects to view live solar analytics.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($projectsList as $p): 
                            $cName = preg_replace('/\s+/', ' ', trim($p['client_name'] ?? ''));
                            $pCode = $p['project_code'] ?? 'PRJ-2026';
                            $kwpVal = (float)($p['system_size_kwp'] ?? 0);
                            $invModel = $p['inverter_model'] ?? 'Standard Inverter';
                            $batSpec = $p['battery_specs'] ?? 'None';
                            $stgName = $p['stage_name'] ?? 'Installation';
                            $stgNum = (int)($p['current_stage'] ?? 1);
                        ?>
                            <tr class="solar-row hover:bg-slate-50/80 transition-colors" 
                                data-search="<?php echo htmlspecialchars(strtolower($cName . ' ' . $pCode . ' ' . $invModel . ' ' . $p['norm_type'] . ' ' . $p['norm_segment'])); ?>"
                                data-topology="<?php echo strtolower($p['norm_type']); ?>"
                                data-sector="<?php echo strtolower($p['norm_segment']); ?>"
                                data-project='<?php echo htmlspecialchars(json_encode([
                                    'id' => $p['id'],
                                    'code' => $pCode,
                                    'client' => $cName,
                                    'size' => $kwpVal,
                                    'type' => $p['norm_type'],
                                    'segment' => $p['norm_segment'],
                                    'inverter' => $invModel,
                                    'battery' => $batSpec,
                                    'mwh' => $p['calc_annual_mwh'],
                                    'savings' => $p['calc_annual_savings'],
                                    'co2' => $p['calc_co2_tons'],
                                    'trees' => $p['calc_trees'],
                                    'stage' => $stgName,
                                    'contract' => (float)($p['contract_amount'] ?? 0)
                                ])); ?>'>
                                
                                <!-- Client & Code -->
                                <td class="px-6 py-4">
                                    <div class="font-extrabold text-slate-900 text-sm"><?php echo htmlspecialchars($cName); ?></div>
                                    <div class="flex items-center gap-2 mt-0.5">
                                        <span class="font-mono text-[11px] text-[#0091ea] font-bold"><?php echo htmlspecialchars($pCode); ?></span>
                                        <span class="text-slate-300">&bull;</span>
                                        <span class="text-[10px] text-slate-400 uppercase font-bold"><?php echo htmlspecialchars($p['norm_segment']); ?></span>
                                    </div>
                                </td>

                                <!-- System Size (kWp) -->
                                <td class="px-6 py-4">
                                    <span class="font-mono font-black text-slate-900 text-sm tabular-nums">
                                        <?php echo number_format($kwpVal, 2); ?>
                                    </span>
                                    <span class="text-[10px] font-bold text-slate-400 font-mono">kWp</span>
                                </td>

                                <!-- Topology & Inverter -->
                                <td class="px-6 py-4">
                                    <?php if ($p['norm_type'] === 'Hybrid Energy Storage'): ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-[#0091ea] border border-blue-200">
                                            <span>🔋</span> Hybrid ESS
                                        </span>
                                    <?php elseif ($p['norm_type'] === 'Off-Grid'): ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            <span>⚡</span> Off-Grid
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-[#00c853] border border-emerald-200">
                                            <span>☀️</span> Grid-Tied
                                        </span>
                                    <?php endif; ?>
                                    <div class="text-[11px] text-slate-400 font-medium truncate max-w-[180px] mt-1" title="<?php echo htmlspecialchars($invModel); ?>">
                                        <?php echo htmlspecialchars($invModel); ?>
                                    </div>
                                </td>

                                <!-- Annual Yield -->
                                <td class="px-6 py-4">
                                    <span class="font-mono font-bold text-slate-800 tabular-nums">
                                        <?php echo number_format($p['calc_annual_mwh'], 2); ?>
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-mono">MWh/yr</span>
                                </td>

                                <!-- Annual Savings -->
                                <td class="px-6 py-4">
                                    <span class="font-mono font-bold text-emerald-600 tabular-nums">
                                        ₱<?php echo number_format($p['calc_annual_savings'], 2); ?>
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-mono block">/ year</span>
                                </td>

                                <!-- Lifetime CO2 Avoided -->
                                <td class="px-6 py-4">
                                    <span class="font-mono font-bold text-slate-800 tabular-nums">
                                        <?php echo number_format($p['calc_co2_tons'] * 25, 1); ?>
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-mono">Tons</span>
                                    <div class="text-[10px] text-emerald-600 font-semibold mt-0.5">
                                        ~<?php echo number_format($p['calc_trees']); ?> trees
                                    </div>
                                </td>

                                <!-- Stage Badge -->
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#00c853]"></span>
                                        <span>Stage <?php echo $stgNum; ?></span>
                                    </span>
                                    <span class="block text-[10px] text-slate-400 mt-1 truncate max-w-[130px]"><?php echo htmlspecialchars($stgName); ?></span>
                                </td>

                                <!-- Action -->
                                <td class="px-6 py-4 text-right print:hidden">
                                    <a href="projects.php?search=<?php echo urlencode($pCode); ?>" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-[#0091ea] text-slate-600 hover:text-white font-bold text-xs transition-all btn-press">
                                        <span>View</span>
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Table Pagination Footer -->
        <div class="p-4 sm:p-5 border-t border-slate-100 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 font-medium">
            <div>
                Showing <span id="filteredSitesCount" class="font-bold text-slate-900"><?php echo count($projectsList); ?></span> of <span class="font-bold text-slate-900"><?php echo count($projectsList); ?></span> total installation sites
            </div>
            <div class="text-[11px] text-slate-400">
                Philippine Standard Time &bull; Asia/Manila (UTC+8)
            </div>
        </div>

    </div>

</div>

<!-- ======================================================== -->
<!-- CLIENT SCRIPTS: CHARTS, FILTERING & CSV EXPORT           -->
<!-- ======================================================== -->
<script>
    // 1. Capacity & Generation Trajectory Chart
    document.addEventListener('DOMContentLoaded', () => {
        const ctxTrajectory = document.getElementById('capacityTrajectoryChart');
        if (ctxTrajectory) {
            new Chart(ctxTrajectory, {
                data: {
                    labels: <?php echo json_encode($monthLabels); ?>,
                    datasets: [
                        {
                            type: 'bar',
                            label: 'Capacity (kWp)',
                            data: <?php echo json_encode($monthlyKwpAdded); ?>,
                            backgroundColor: 'rgba(0, 200, 83, 0.75)',
                            hoverBackgroundColor: '#00c853',
                            borderRadius: 8,
                            barPercentage: 0.45,
                            yAxisID: 'y'
                        },
                        {
                            type: 'line',
                            label: 'Annual Output (MWh)',
                            data: <?php echo json_encode($monthlyAnnualMwhAdded); ?>,
                            borderColor: '#0091ea',
                            backgroundColor: 'rgba(0, 145, 234, 0.08)',
                            borderWidth: 3,
                            pointBackgroundColor: '#0091ea',
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            tension: 0.35,
                            fill: true,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            titleColor: '#ffffff',
                            bodyColor: '#cbd5e1',
                            padding: 12,
                            cornerRadius: 10,
                            callbacks: {
                                label: function(context) {
                                    if (context.dataset.yAxisID === 'y1') {
                                        return ' Projected Output: ' + Number(context.parsed.y).toLocaleString() + ' MWh / yr';
                                    }
                                    return ' Installed Capacity: ' + Number(context.parsed.y).toLocaleString() + ' kWp';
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
                                callback: val => val + ' kWp',
                                font: { size: 10 },
                                color: '#64748b'
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            grid: { display: false },
                            ticks: {
                                callback: val => val + ' MWh',
                                font: { size: 10 },
                                color: '#0091ea'
                            }
                        }
                    }
                }
            });
        }

        // 2. System Topology Donut Chart
        const ctxTopology = document.getElementById('topologyDonutChart');
        if (ctxTopology) {
            new Chart(ctxTopology, {
                type: 'doughnut',
                data: {
                    labels: ['Grid-Tied', 'Hybrid ESS', 'Off-Grid'],
                    datasets: [{
                        data: [
                            <?php echo (float)$topologyStats['Grid-Tied']['kwp']; ?>,
                            <?php echo (float)$topologyStats['Hybrid Energy Storage']['kwp']; ?>,
                            <?php echo (float)$topologyStats['Off-Grid']['kwp']; ?>
                        ],
                        backgroundColor: ['#00c853', '#0091ea', '#f59e0b'],
                        borderWidth: 2,
                        borderColor: '#ffffff',
                        hoverOffset: 6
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
                            cornerRadius: 8,
                            callbacks: {
                                label: ctx => ' ' + ctx.label + ': ' + Number(ctx.parsed).toLocaleString() + ' kWp'
                            }
                        }
                    }
                }
            });
        }
    });

    // 3. Search and Multi-Filtering for Solar Sites
    function filterSolarSites() {
        const query = (document.getElementById('solarSearchInput')?.value || '').toLowerCase().trim();
        const topVal = (document.getElementById('topologyFilter')?.value || 'all').toLowerCase();
        const secVal = (document.getElementById('sectorFilter')?.value || 'all').toLowerCase();
        const clearBtn = document.getElementById('clearSolarSearchBtn');

        if (clearBtn) {
            clearBtn.classList.toggle('hidden', query === '');
        }

        const rows = document.querySelectorAll('.solar-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const searchStr = row.getAttribute('data-search') || '';
            const topStr = row.getAttribute('data-topology') || '';
            const secStr = row.getAttribute('data-sector') || '';

            const matchSearch = (query === '' || searchStr.includes(query));
            const matchTop = (topVal === 'all' || topStr.includes(topVal));
            const matchSec = (secVal === 'all' || secStr.includes(secVal));

            if (matchSearch && matchTop && matchSec) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        const countElem = document.getElementById('filteredSitesCount');
        if (countElem) countElem.textContent = visibleCount;
    }

    function clearSolarSearch() {
        const input = document.getElementById('solarSearchInput');
        if (input) {
            input.value = '';
            filterSolarSites();
            input.focus();
        }
    }

    // Keyboard shortcut '/' to focus search
    document.addEventListener('keydown', (e) => {
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault();
            const input = document.getElementById('solarSearchInput');
            if (input) input.focus();
        }
    });

    // Period Filter Mock
    function setAnalyticsPeriod(period, btn) {
        document.querySelectorAll('.period-btn').forEach(b => {
            b.className = 'period-btn px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-900 transition-all cursor-pointer';
        });
        btn.className = 'period-btn px-3 py-1.5 rounded-lg bg-white text-slate-900 shadow-2xs transition-all cursor-pointer';
        AnaneAlert.toast('Analytics filtered: ' + btn.textContent, 'info');
    }

    // 4. Export Solar Analytics to CSV
    function exportSolarAnalyticsCSV() {
        const rows = Array.from(document.querySelectorAll('.solar-row')).filter(r => r.style.display !== 'none');
        if (rows.length === 0) {
            AnaneAlert.toast('No solar installation records to export.', 'info');
            return;
        }

        let csv = 'Project Code,Client Name,Sector,Capacity (kWp),System Topology,Inverter Specs,Annual Yield (MWh),Annual Savings (PHP),CO2 Offset 25Y (Tons),Equivalent Trees,EPC Stage\n';
        
        rows.forEach(r => {
            try {
                const data = JSON.parse(r.getAttribute('data-project') || '{}');
                csv += [
                    `"${(data.code || '').replace(/"/g, '""')}"`,
                    `"${(data.client || '').replace(/"/g, '""')}"`,
                    `"${(data.segment || '').replace(/"/g, '""')}"`,
                    data.size || 0,
                    `"${(data.type || '').replace(/"/g, '""')}"`,
                    `"${(data.inverter || '').replace(/"/g, '""')}"`,
                    data.mwh || 0,
                    data.savings || 0,
                    (data.co2 ? data.co2 * 25 : 0),
                    data.trees || 0,
                    `"${(data.stage || '').replace(/"/g, '""')}"`
                ].join(',') + '\n';
            } catch(e) {}
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Ananeo_Solar_Analytics_${new Date().toISOString().slice(0, 10)}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        AnaneAlert.toast('Solar analytics audit report exported to CSV', 'success');
    }
</script>

<?php require_once 'includes/footer.php'; ?>

