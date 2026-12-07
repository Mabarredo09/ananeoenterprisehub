<?php
// admin/net_metering.php
// Distribution Utility Net-Metering Coordination & ERC RA 9513 Compliance - ANANEO Solar Hub
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);
$pageTitle = 'Distribution Utility Net-Metering Coordination';

// -------------------------------------------------------------------------
// 1. FETCH SUMMARY KPIS
// -------------------------------------------------------------------------

// Total Net-Metering Applications & Capacity
$sumRes = $conn->query("
    SELECT 
        COUNT(*) AS total_apps,
        COALESCE(SUM(system_size_kwp), 0) AS total_kwp,
        COALESCE(SUM(CASE WHEN current_stage IN (1, 2) THEN 1 ELSE 0 END), 0) AS in_dis_count,
        COALESCE(SUM(CASE WHEN current_stage IN (3, 4, 5) THEN 1 ELSE 0 END), 0) AS in_approval_count,
        COALESCE(SUM(CASE WHEN current_stage = 6 OR status = 'Energized' THEN 1 ELSE 0 END), 0) AS energized_count,
        COALESCE(SUM(CASE WHEN current_stage = 6 OR status = 'Energized' THEN system_size_kwp ELSE 0 END), 0) AS energized_kwp
    FROM solar_net_metering
");
$kpi = $sumRes ? $sumRes->fetch_assoc() : [
    'total_apps' => 0,
    'total_kwp' => 0,
    'in_dis_count' => 0,
    'in_approval_count' => 0,
    'energized_count' => 0,
    'energized_kwp' => 0
];
$totalApps = (int)$kpi['total_apps'];
$totalKwp = (float)$kpi['total_kwp'];
$inDisCount = (int)$kpi['in_dis_count'];
$inApprovalCount = (int)$kpi['in_approval_count'];
$energizedCount = (int)$kpi['energized_count'];
$energizedKwp = (float)$kpi['energized_kwp'];

// -------------------------------------------------------------------------
// 2. FETCH NET-METERING APPLICATIONS
// -------------------------------------------------------------------------
$nmRes = $conn->query("
    SELECT nm.*, p.status AS proj_status, p.current_stage AS proj_stage, p.stage_name AS proj_stage_name
    FROM solar_net_metering nm
    LEFT JOIN solar_projects p ON nm.project_id = p.id
    ORDER BY 
        CASE 
            WHEN nm.status = 'Energized' THEN 4
            WHEN nm.status = 'Approved / In Progress' THEN 1
            WHEN nm.status = 'Under Evaluation' THEN 2
            WHEN nm.status = 'On Hold' THEN 3
            ELSE 5
        END,
        nm.created_at DESC
");
$applications = [];
$distinctUtilities = [];
if ($nmRes) {
    while ($r = $nmRes->fetch_assoc()) {
        $applications[] = $r;
        if (!empty($r['utility_provider']) && !in_array($r['utility_provider'], $distinctUtilities)) {
            $distinctUtilities[] = $r['utility_provider'];
        }
    }
}
sort($distinctUtilities);

// -------------------------------------------------------------------------
// 3. FETCH PROJECTS FOR DROPDOWN IN APPLICATION MODAL
// -------------------------------------------------------------------------
$pRes = $conn->query("
    SELECT id, project_code, client_name, client_phone, client_email, site_address, 
           system_size_kwp, system_type, inverter_model, status, current_stage
    FROM solar_projects 
    ORDER BY created_at DESC
");
$projectsList = [];
if ($pRes) {
    while ($p = $pRes->fetch_assoc()) {
        $projectsList[] = $p;
    }
}

// -------------------------------------------------------------------------
// 4. FETCH USERS / ENGINEERS FOR LIAISON ASSIGNMENT
// -------------------------------------------------------------------------
$uRes = $conn->query("
    SELECT id, username, first_name, last_name, position, role 
    FROM users 
    ORDER BY first_name ASC
");
$engineersList = [];
if ($uRes) {
    while ($u = $uRes->fetch_assoc()) {
        $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
        if (empty($name)) $name = $u['username'];
        $u['display_name'] = $name;
        $engineersList[] = $u;
    }
}

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. BREADCRUMBS & ACTION TOOLBAR                -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-1">
        <div>
            <!-- Breadcrumbs -->
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-500">Field Operations</span>
                <span>/</span>
                <span class="text-[#00c853] font-black uppercase tracking-wider">Net Metering Coordination</span>
            </div>

            <!-- Page Title & Regulatory Badge -->
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                    Distribution Utility Net-Metering Coordination
                </h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-500/10 text-[#00c853] border border-emerald-500/20 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-[#00c853] animate-pulse"></span>
                    ERC RA 9513 Compliant
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-500/10 text-[#0091ea] border border-blue-500/20 hidden sm:inline-flex items-center gap-1">
                    <svg class="w-3 h-3 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                    Bi-Directional Grid Turn-On
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl leading-relaxed">
                Track distribution utility requirements (Meralco, NEECO, PELCO, TARELCO), Distribution Impact Studies (DIS), LGU Certificate of Final Electrical Inspection (CFEI), Net-Metering Agreements (NMA), and bi-directional meter parallel energization.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- View Mode Switcher -->
            <div class="inline-flex p-1 bg-slate-100 rounded-xl border border-slate-200/80 shadow-inner">
                <button type="button" onclick="setViewMode('grid')" id="viewModeGridBtn" class="px-3 py-1.5 rounded-lg text-xs font-black text-slate-900 bg-white shadow-xs border border-slate-200/60 flex items-center gap-1.5 transition-all">
                    <svg class="w-3.5 h-3.5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
                    <span class="hidden sm:inline">Cards</span>
                </button>
                <button type="button" onclick="setViewMode('table')" id="viewModeTableBtn" class="px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center gap-1.5 transition-all">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                    <span class="hidden sm:inline">Table</span>
                </button>
            </div>

            <!-- Export CSV Button -->
            <button onclick="exportNetMeteringCSV()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-xs transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                <span>Export CSV</span>
            </button>

            <!-- Print Summary -->
            <button onclick="window.print()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-xs transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                <span>Print</span>
            </button>

            <!-- Primary Action Button: New Application -->
            <button onclick="openNewAppModal()" class="px-4 py-2.5 bg-gradient-to-r from-[#00c853] via-emerald-500 to-[#0091ea] hover:opacity-95 text-white rounded-xl text-xs font-black shadow-lg shadow-green-500/10 transition-all flex items-center gap-2 hover:-translate-y-0.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ New Application</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. FOUR REGULATORY & GRID INTERCONNECTION KPIS -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- CARD 1: Total Portfolio Capacity -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-emerald-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Net Metering Dossiers</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-black text-sm">
                    ⚡
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono">
                <?php echo number_format($totalApps); ?> <span class="text-xs text-slate-400 font-sans font-bold">Applications</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-emerald-600 font-bold flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                    <?php echo number_format($totalKwp, 2); ?> kWp Total
                </span>
                <span class="text-slate-400 text-[10px] font-bold">Grid Interconnection</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-400 to-[#00c853]"></div>
        </div>

        <!-- CARD 2: Active Under DU Study (DIS) -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-amber-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Under DU Review / DIS</span>
                <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-amber-600 tracking-tight font-mono">
                <?php echo number_format($inDisCount); ?> <span class="text-xs text-slate-400 font-sans font-bold">Pending</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-amber-600 font-bold">Stages 1 & 2: Dossier / DIS</span>
                <span class="text-slate-400 text-[10px] font-bold">Grid Asset Study</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-400 to-amber-600"></div>
        </div>

        <!-- CARD 3: LGU CFI & NMA Execution -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-blue-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">LGU Inspection & Metering</span>
                <div class="w-8 h-8 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-[#0091ea] tracking-tight font-mono">
                <?php echo number_format($inApprovalCount); ?> <span class="text-xs text-slate-400 font-sans font-bold">In Clearance</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-slate-600 font-bold">Stages 3, 4, 5: CFI & NMA</span>
                <span class="text-slate-400 text-[10px] font-bold">Dual Metering</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-[#0091ea] to-indigo-600"></div>
        </div>

        <!-- CARD 4: Commissioned & Grid Energized -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-purple-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Commissioned & Energized</span>
                <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono">
                <?php echo number_format($energizedCount); ?> <span class="text-xs text-[#00c853] font-sans font-bold">Active Grid</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-[#00c853] font-bold"><?php echo number_format($energizedKwp, 2); ?> kWp Parallel Turn-On</span>
                <span class="text-slate-400 text-[10px] font-bold">Export Credits</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 via-[#0091ea] to-purple-600"></div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. STAGE PIPELINE FILTER STEPPER (PILLS)       -->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl p-3 border border-slate-200/80 shadow-sm flex items-center gap-1.5 overflow-x-auto custom-scrollbar text-xs">
        <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 px-2 shrink-0">Stage Filter:</span>
        <button type="button" onclick="filterByStage('ALL')" id="stagePillAll" class="stage-pill px-3 py-1.5 rounded-xl font-black bg-slate-900 text-white shadow-xs transition-all shrink-0">
            All Stages (<?php echo $totalApps; ?>)
        </button>
        <button type="button" onclick="filterByStage(1)" id="stagePill1" class="stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0">
            1. Dossier Submitted
        </button>
        <button type="button" onclick="filterByStage(2)" id="stagePill2" class="stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0">
            2. DIS Impact Study
        </button>
        <button type="button" onclick="filterByStage(3)" id="stagePill3" class="stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0">
            3. LGU CFI Clearance
        </button>
        <button type="button" onclick="filterByStage(4)" id="stagePill4" class="stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0">
            4. NMA Agreement
        </button>
        <button type="button" onclick="filterByStage(5)" id="stagePill5" class="stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0">
            5. Bi-directional Meter
        </button>
        <button type="button" onclick="filterByStage(6)" id="stagePill6" class="stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0">
            6. Energized & Active
        </button>
    </div>

    <!-- ============================================== -->
    <!-- 4. SEARCH & CRITERIA CONTROLS TOOLBAR          -->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl p-4 sm:p-5 border border-slate-200/90 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4 bg-slate-50/50">
        <div class="flex items-center gap-2">
            <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-bold">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-800 tracking-tight">Active Interconnection Pipeline</h3>
                <p class="text-xs text-slate-500">Showing <span id="visibleAppsCount" class="font-bold font-mono text-slate-800"><?php echo count($applications); ?></span> dossiers matching criteria</p>
            </div>
        </div>

        <!-- Controls Group -->
        <div class="flex flex-wrap items-center gap-2.5">
            <!-- Search Input -->
            <div class="relative">
                <input type="text" id="nmSearchInput" onkeyup="applyNetMeteringFilters()" placeholder="Search app #, client, SIN, meter..." class="pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 w-52 sm:w-64">
                <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            </div>

            <!-- Distribution Utility Dropdown Filter -->
            <select id="nmUtilityFilter" onchange="applyNetMeteringFilters()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                <option value="ALL">All Distribution Utilities</option>
                <option value="Meralco">Meralco</option>
                <option value="NEECO II - Area 1">NEECO II - Area 1</option>
                <option value="NEECO II - Area 2">NEECO II - Area 2</option>
                <option value="NEECO I">NEECO I</option>
                <option value="PELCO I">PELCO I</option>
                <option value="PELCO II">PELCO II</option>
                <option value="TARELCO">TARELCO</option>
                <?php foreach ($distinctUtilities as $du): ?>
                    <?php if (!in_array($du, ['Meralco', 'NEECO II - Area 1', 'NEECO II - Area 2', 'NEECO I', 'PELCO I', 'PELCO II', 'TARELCO'])): ?>
                        <option value="<?php echo htmlspecialchars($du); ?>"><?php echo htmlspecialchars($du); ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>

            <!-- Status Filter -->
            <select id="nmStatusFilter" onchange="applyNetMeteringFilters()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                <option value="ALL">All Statuses</option>
                <option value="Under Evaluation">Under Evaluation</option>
                <option value="Approved / In Progress">Approved / In Progress</option>
                <option value="Energized">Energized</option>
                <option value="On Hold">On Hold</option>
                <option value="Rejected">Rejected</option>
            </select>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 5A. CARD GRID VIEW CONTAINER                   -->
    <!-- ============================================== -->
    <div id="gridContainer" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php if (empty($applications)): ?>
            <div class="col-span-full bg-white rounded-2xl p-12 text-center border border-slate-200/90 shadow-sm">
                <div class="w-14 h-14 rounded-2xl bg-emerald-50 text-[#00c853] flex items-center justify-center mx-auto mb-3 text-2xl font-black">⚡</div>
                <h3 class="text-base font-black text-slate-800">No Net-Metering Applications Found</h3>
                <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto">There are currently no active distribution utility dossiers registered. Click &ldquo;+ New Application&rdquo; above to link a project into the net-metering workflow.</p>
                <button onclick="openNewAppModal()" class="mt-4 px-4 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] text-white text-xs font-bold rounded-xl shadow-md">Register Application</button>
            </div>
        <?php else: ?>
            <?php foreach ($applications as $app): 
                $stageNum = (int)($app['current_stage'] ?? 1);
                $pct = round(($stageNum / 6) * 100);
                $docs = !empty($app['checklist_json']) ? json_decode($app['checklist_json'], true) : [];
                $docCount = is_array($docs) ? count(array_filter($docs)) : 0;
                $totalDocs = 8;
                
                // Status badge styling
                $status = $app['status'] ?? 'Under Evaluation';
                if ($status === 'Energized') {
                    $badgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                    $dotClass = 'bg-[#00c853]';
                } elseif ($status === 'Approved / In Progress') {
                    $badgeClass = 'bg-blue-50 text-[#0091ea] border-blue-200';
                    $dotClass = 'bg-[#0091ea]';
                } elseif ($status === 'Under Evaluation') {
                    $badgeClass = 'bg-amber-50 text-amber-700 border-amber-200';
                    $dotClass = 'bg-amber-500';
                } else {
                    $badgeClass = 'bg-slate-100 text-slate-700 border-slate-300';
                    $dotClass = 'bg-slate-400';
                }

                // Utility badge style
                $du = $app['utility_provider'] ?? 'Other DU';
                $duColor = 'bg-slate-100 text-slate-700 border-slate-200';
                if (stripos($du, 'Meralco') !== false) {
                    $duColor = 'bg-orange-50 text-orange-700 border-orange-200';
                } elseif (stripos($du, 'NEECO') !== false) {
                    $duColor = 'bg-blue-50 text-blue-700 border-blue-200';
                } elseif (stripos($du, 'PELCO') !== false) {
                    $duColor = 'bg-purple-50 text-purple-700 border-purple-200';
                }

                $searchCorpus = strtolower(
                    $app['application_number'] . ' ' . 
                    ($app['project_code'] ?? '') . ' ' . 
                    $app['client_name'] . ' ' . 
                    ($app['site_address'] ?? '') . ' ' . 
                    $app['utility_provider'] . ' ' . 
                    ($app['sin_number'] ?? '') . ' ' . 
                    ($app['meter_number'] ?? '') . ' ' . 
                    $app['status']
                );
            ?>
            <div class="nm-card bg-white rounded-2xl border border-slate-200/90 shadow-sm hover:shadow-md transition-all duration-300 flex flex-col justify-between overflow-hidden group hover:border-slate-300"
                 data-id="<?php echo $app['id']; ?>"
                 data-stage="<?php echo $stageNum; ?>"
                 data-utility="<?php echo htmlspecialchars($app['utility_provider']); ?>"
                 data-status="<?php echo htmlspecialchars($app['status']); ?>"
                 data-search="<?php echo htmlspecialchars($searchCorpus); ?>">
                
                <!-- Card Header -->
                <div class="p-5 pb-3 border-b border-slate-100">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <div class="flex items-center gap-2">
                            <span class="font-mono font-black text-xs text-slate-900 bg-slate-100 px-2 py-0.5 rounded-lg border border-slate-200/60">
                                <?php echo htmlspecialchars($app['application_number']); ?>
                            </span>
                            <?php if (!empty($app['project_code'])): ?>
                                <span class="font-mono text-[11px] font-bold text-[#0091ea] bg-blue-50 px-2 py-0.5 rounded-lg border border-blue-100">
                                    <?php echo htmlspecialchars($app['project_code']); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border flex items-center gap-1.5 <?php echo $badgeClass; ?>">
                            <span class="w-1.5 h-1.5 rounded-full <?php echo $dotClass; ?>"></span>
                            <?php echo htmlspecialchars($status); ?>
                        </span>
                    </div>

                    <h4 class="text-sm font-black text-slate-900 tracking-tight line-clamp-1 group-hover:text-[#0091ea] transition-colors">
                        <?php echo htmlspecialchars($app['client_name']); ?>
                    </h4>
                    <p class="text-xs text-slate-500 line-clamp-1 mt-0.5 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                        <span><?php echo htmlspecialchars($app['site_address'] ?: 'Site address not specified'); ?></span>
                    </p>
                </div>

                <!-- Card Body -->
                <div class="p-5 py-3.5 space-y-3.5 text-xs">
                    <!-- Distribution Utility & Account / SIN -->
                    <div class="flex items-center justify-between p-2.5 bg-slate-50/80 rounded-xl border border-slate-200/60">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Distribution Utility</span>
                            <span class="font-black text-xs px-2 py-0.5 rounded-md border inline-block mt-0.5 <?php echo $duColor; ?>">
                                <?php echo htmlspecialchars($app['utility_provider']); ?>
                            </span>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">DU Account / SIN</span>
                            <span class="font-mono font-bold text-slate-800 text-xs">
                                <?php echo htmlspecialchars($app['sin_number'] ?: 'Pending SIN'); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Technical Engineering Specs -->
                    <div class="grid grid-cols-2 gap-2 text-[11px]">
                        <div class="p-2 bg-slate-50 rounded-xl border border-slate-100">
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Capacity & Type</span>
                            <span class="font-black font-mono text-slate-800 text-xs text-[#00c853]">
                                <?php echo number_format((float)$app['system_size_kwp'], 2); ?> kWp
                            </span>
                            <span class="text-[10px] text-slate-500 block truncate"><?php echo htmlspecialchars($app['system_type']); ?></span>
                        </div>
                        <div class="p-2 bg-slate-50 rounded-xl border border-slate-100">
                            <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Inverter Unit</span>
                            <span class="font-bold text-slate-800 text-xs block truncate" title="<?php echo htmlspecialchars($app['inverter_model'] ?: 'Standard Inverter'); ?>">
                                <?php echo htmlspecialchars($app['inverter_model'] ?: 'Standard Model'); ?>
                            </span>
                            <span class="text-[10px] text-slate-400 font-mono block truncate">
                                SN: <?php echo htmlspecialchars($app['inverter_serial'] ?: 'Pending'); ?>
                            </span>
                        </div>
                    </div>

                    <!-- 6-Stage Milestone Progress Bar -->
                    <div>
                        <div class="flex items-center justify-between text-[11px] mb-1">
                            <span class="font-bold text-slate-700 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-[#0091ea]"></span>
                                Stage <?php echo $stageNum; ?>: <span class="font-medium text-slate-600 truncate max-w-[170px]"><?php echo htmlspecialchars($app['stage_name']); ?></span>
                            </span>
                            <span class="font-mono font-black text-xs text-slate-800"><?php echo $pct; ?>%</span>
                        </div>
                        <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden p-0.5 border border-slate-200/60">
                            <div class="h-full rounded-full transition-all duration-500 <?php echo $stageNum === 6 ? 'bg-gradient-to-r from-[#00c853] to-emerald-500' : 'bg-gradient-to-r from-[#0091ea] to-indigo-500'; ?>" style="width: <?php echo $pct; ?>%"></div>
                        </div>
                    </div>

                    <!-- Document Compliance Count & Dates -->
                    <div class="flex items-center justify-between text-[11px] pt-1 text-slate-500 border-t border-slate-100">
                        <span class="flex items-center gap-1 font-bold <?php echo $docCount >= 8 ? 'text-emerald-600' : 'text-slate-600'; ?>">
                            <svg class="w-3.5 h-3.5 <?php echo $docCount >= 8 ? 'text-[#00c853]' : 'text-slate-400'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <?php echo $docCount; ?>/<?php echo $totalDocs; ?> Docs Verified
                        </span>
                        <span>
                            <?php if (!empty($app['energization_date'])): ?>
                                <span class="text-emerald-700 font-bold font-mono">Energized: <?php echo date('M d, Y', strtotime($app['energization_date'])); ?></span>
                            <?php elseif (!empty($app['target_completion_date'])): ?>
                                <span class="text-slate-500 font-mono">Target: <?php echo date('M d, Y', strtotime($app['target_completion_date'])); ?></span>
                            <?php else: ?>
                                <span class="text-slate-400 font-mono">Target: TBD</span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <!-- Card Footer Action Buttons -->
                <div class="px-5 py-3 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between gap-2">
                    <button type="button" onclick="openDetailsModal(<?php echo $app['id']; ?>)" class="px-3 py-1.5 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold rounded-xl border border-slate-200 shadow-2xs transition-colors flex items-center gap-1">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        <span>Audit</span>
                    </button>

                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="openUpdateStageModal(<?php echo $app['id']; ?>)" class="px-3 py-1.5 bg-white hover:bg-emerald-50 hover:text-emerald-800 text-slate-700 text-xs font-bold rounded-xl border border-slate-200 shadow-2xs transition-colors flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                            <span>Stage & Docs</span>
                        </button>
                        <button type="button" onclick="deleteApplication(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($app['application_number']); ?>')" class="w-8 h-8 rounded-xl bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 border border-slate-200 flex items-center justify-center transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- ============================================== -->
    <!-- 5B. DATA TABLE VIEW CONTAINER (HIDDEN INITIALLY)-->
    <!-- ============================================== -->
    <div id="tableContainer" class="hidden bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[10px] font-black uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Application & Project</th>
                        <th class="py-3 px-4">Client & Site Location</th>
                        <th class="py-3 px-4">Distribution Utility / SIN</th>
                        <th class="py-3 px-4">Capacity & Inverter</th>
                        <th class="py-3 px-4">Regulatory Milestone</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Dates</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="nmTableBody" class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php foreach ($applications as $app): 
                        $stageNum = (int)($app['current_stage'] ?? 1);
                        $pct = round(($stageNum / 6) * 100);
                        $status = $app['status'] ?? 'Under Evaluation';
                    ?>
                    <tr class="nm-row hover:bg-slate-50/60 transition-colors"
                        data-id="<?php echo $app['id']; ?>"
                        data-stage="<?php echo $stageNum; ?>"
                        data-utility="<?php echo htmlspecialchars($app['utility_provider']); ?>"
                        data-status="<?php echo htmlspecialchars($app['status']); ?>"
                        data-search="<?php echo htmlspecialchars(strtolower($app['application_number'] . ' ' . ($app['project_code'] ?? '') . ' ' . $app['client_name'] . ' ' . $app['utility_provider'] . ' ' . ($app['sin_number'] ?? ''))); ?>">
                        <td class="py-3.5 px-4">
                            <span class="font-mono font-black text-slate-900 block"><?php echo htmlspecialchars($app['application_number']); ?></span>
                            <?php if (!empty($app['project_code'])): ?>
                                <span class="font-mono text-[10px] font-bold text-[#0091ea]"><?php echo htmlspecialchars($app['project_code']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="font-black text-slate-900 block"><?php echo htmlspecialchars($app['client_name']); ?></span>
                            <span class="text-slate-400 text-[11px] truncate block max-w-xs"><?php echo htmlspecialchars($app['site_address']); ?></span>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="font-bold text-slate-800 block"><?php echo htmlspecialchars($app['utility_provider']); ?></span>
                            <span class="font-mono text-[11px] text-slate-500">SIN: <?php echo htmlspecialchars($app['sin_number'] ?: 'Pending'); ?></span>
                        </td>
                        <td class="py-3.5 px-4 font-mono">
                            <span class="font-bold text-[#00c853] block"><?php echo number_format((float)$app['system_size_kwp'], 2); ?> kWp</span>
                            <span class="text-slate-400 text-[11px] font-sans truncate block max-w-xs"><?php echo htmlspecialchars($app['inverter_model'] ?: 'Standard'); ?></span>
                        </td>
                        <td class="py-3.5 px-4 min-w-[170px]">
                            <div class="flex items-center justify-between text-[11px] mb-1">
                                <span class="font-bold text-slate-800">Stage <?php echo $stageNum; ?>/6</span>
                                <span class="font-mono text-slate-500 font-bold"><?php echo $pct; ?>%</span>
                            </div>
                            <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full <?php echo $stageNum === 6 ? 'bg-[#00c853]' : 'bg-[#0091ea]'; ?>" style="width: <?php echo $pct; ?>%"></div>
                            </div>
                            <span class="text-[10px] text-slate-500 truncate block mt-0.5"><?php echo htmlspecialchars($app['stage_name']); ?></span>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border <?php echo $status === 'Energized' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($status === 'Approved / In Progress' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-amber-50 text-amber-700 border-amber-200'); ?>">
                                <?php echo htmlspecialchars($status); ?>
                            </span>
                        </td>
                        <td class="py-3.5 px-4 font-mono text-[11px] text-slate-600">
                            <?php if (!empty($app['energization_date'])): ?>
                                <span class="text-emerald-700 font-bold block">Energized: <?php echo date('M d, Y', strtotime($app['energization_date'])); ?></span>
                            <?php elseif (!empty($app['target_completion_date'])): ?>
                                <span class="block">Target: <?php echo date('M d, Y', strtotime($app['target_completion_date'])); ?></span>
                            <?php else: ?>
                                <span class="text-slate-400">Target: TBD</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3.5 px-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button type="button" onclick="openDetailsModal(<?php echo $app['id']; ?>)" class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors" title="View Audit Dossier">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                </button>
                                <button type="button" onclick="openUpdateStageModal(<?php echo $app['id']; ?>)" class="p-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 transition-colors" title="Update Stage & Docs">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                </button>
                                <button type="button" onclick="deleteApplication(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($app['application_number']); ?>')" class="p-1.5 rounded-lg bg-slate-100 hover:bg-rose-50 text-slate-400 hover:text-rose-600 transition-colors" title="Delete">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 6. MODAL 1: NEW NET-METERING APPLICATION       -->
<!-- ============================================== -->
<div id="newAppModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] sm:max-h-[88vh] shadow-2xl border border-slate-200 flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <!-- Header (Fixed) -->
        <div class="px-6 py-4 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                    Register Net-Metering Application
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Link a solar installation project to distribution utility grid-interconnection.</p>
            </div>
            <button type="button" onclick="closeNewAppModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <form id="newAppForm" onsubmit="handleNewAppSubmit(event)" class="flex flex-col flex-1 overflow-hidden min-h-0">
            <!-- Scrollable Body -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs">
                <!-- Project Linker Dropdown -->
                <div class="p-4 bg-emerald-50/50 rounded-2xl border border-emerald-100">
                    <label class="block font-black text-emerald-950 uppercase tracking-wider text-[10px] mb-1">
                        Select Active Solar Project (Auto-fills Site & Technical Specs)
                    </label>
                    <select id="modalProjectId" name="project_id" onchange="autoPopulateProjectData()" class="w-full px-3 py-2 bg-white border border-emerald-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]">
                        <option value="">-- Standalone Application (Manual Entry) --</option>
                        <?php foreach ($projectsList as $p): ?>
                            <option value="<?php echo $p['id']; ?>"
                                    data-code="<?php echo htmlspecialchars($p['project_code']); ?>"
                                    data-name="<?php echo htmlspecialchars($p['client_name']); ?>"
                                    data-phone="<?php echo htmlspecialchars($p['client_phone']); ?>"
                                    data-email="<?php echo htmlspecialchars($p['client_email']); ?>"
                                    data-addr="<?php echo htmlspecialchars($p['site_address']); ?>"
                                    data-kwp="<?php echo htmlspecialchars($p['system_size_kwp']); ?>"
                                    data-type="<?php echo htmlspecialchars($p['system_type']); ?>"
                                    data-inverter="<?php echo htmlspecialchars($p['inverter_model']); ?>">
                                <?php echo htmlspecialchars($p['project_code']); ?> &bull; <?php echo htmlspecialchars($p['client_name']); ?> (<?php echo number_format($p['system_size_kwp'], 2); ?> kWp)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" id="modalProjectCode" name="project_code" value="">
                </div>

                <!-- Client & Site Details -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Client Full Name *</label>
                        <input type="text" id="modalClientName" name="client_name" required placeholder="e.g. Atty. Roberto Tan" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Client Phone</label>
                        <input type="text" id="modalClientPhone" name="client_phone" placeholder="0917-xxx-xxxx" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Site Installation Address</label>
                    <input type="text" id="modalSiteAddress" name="site_address" placeholder="Barangay, City, Province" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>

                <!-- Distribution Utility & Account Details -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Distribution Utility (DU) *</label>
                        <select name="utility_provider" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="Meralco">Meralco</option>
                            <option value="NEECO II - Area 1" selected>NEECO II - Area 1</option>
                            <option value="NEECO II - Area 2">NEECO II - Area 2</option>
                            <option value="NEECO I">NEECO I</option>
                            <option value="PELCO I">PELCO I</option>
                            <option value="PELCO II">PELCO II</option>
                            <option value="TARELCO">TARELCO</option>
                            <option value="Davao Light">Davao Light</option>
                            <option value="VECO">VECO</option>
                            <option value="Other DU">Other Utility</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">DU Account / SIN #</label>
                        <input type="text" name="sin_number" placeholder="Service ID / Account #" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Existing Meter Serial</label>
                        <input type="text" name="meter_number" placeholder="Existing kWh Meter #" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                </div>

                <!-- Technical PV Engineering Parameters -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">System Capacity (kWp) *</label>
                        <input type="number" step="0.01" id="modalSystemKwp" name="system_size_kwp" required placeholder="e.g. 10.45" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">System Type</label>
                        <select id="modalSystemType" name="system_type" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="Grid-Tied">Grid-Tied</option>
                            <option value="Hybrid Energy Storage">Hybrid Energy Storage</option>
                            <option value="Grid-Tied Commercial">Grid-Tied Commercial</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Inverter Model</label>
                        <input type="text" id="modalInverterModel" name="inverter_model" placeholder="e.g. Deye 10kW Hybrid" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                </div>

                <!-- Milestone Workflow & Engineer Assignment -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Initial Stage</label>
                        <select name="current_stage" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="1">1. Application Dossier Submitted</option>
                            <option value="2">2. Distribution Impact Study (DIS)</option>
                            <option value="3">3. LGU CFI Clearance</option>
                            <option value="4">4. Net-Metering Agreement (NMA)</option>
                            <option value="5">5. Bi-directional Meter Staged</option>
                            <option value="6">6. Commissioned & Grid Energized</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Assigned Liaison Engineer</label>
                        <select name="assigned_engineer" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="">-- Unassigned --</option>
                            <?php foreach ($engineersList as $eng): ?>
                                <option value="<?php echo htmlspecialchars($eng['display_name']); ?>">
                                    <?php echo htmlspecialchars($eng['display_name']); ?> (<?php echo htmlspecialchars($eng['position'] ?: $eng['role']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Target Energization Date</label>
                        <input type="date" name="target_completion_date" value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                </div>

                <!-- Notes -->
                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Dossier Notes & Directives</label>
                    <textarea name="notes" rows="2" placeholder="e.g. SLD sealed by PEE; awaiting NEECO transformer loading feedback." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30"></textarea>
                </div>
            </div>

            <!-- Modal Fixed Footer -->
            <div class="shrink-0 px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeNewAppModal()" class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 transition-colors">
                    Cancel
                </button>
                <button type="submit" id="submitNewAppBtn" class="px-5 py-2 bg-gradient-to-r from-[#00c853] via-emerald-500 to-[#0091ea] hover:opacity-95 text-white rounded-xl text-xs font-black shadow-lg shadow-green-500/10 transition-all flex items-center gap-1.5">
                    <span>Register Application</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- 7. MODAL 2: UPDATE MILESTONE STAGE & CHECKLIST -->
<!-- ============================================== -->
<div id="updateStageModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] sm:max-h-[88vh] shadow-2xl border border-slate-200 flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <!-- Fixed Header -->
        <div class="px-6 py-4 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                    Update Regulatory Stage & Compliance Checklist
                </h3>
                <p id="updAppSubTitle" class="text-xs text-slate-400 mt-0.5 font-mono">Application: -</p>
            </div>
            <button type="button" onclick="closeUpdateStageModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <form id="updateStageForm" onsubmit="handleUpdateStageSubmit(event)" class="flex flex-col flex-1 overflow-hidden min-h-0">
            <input type="hidden" id="updId" name="id" value="">

            <!-- Scrollable Body -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs">
                <!-- Stage & Overall Status Selector -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-black text-slate-700 uppercase tracking-wider text-[10px] mb-1.5 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-[#0091ea]"></span>
                            Regulatory Milestone Stage *
                        </label>
                        <select id="updCurrentStage" name="current_stage" required onchange="handleStageSelectChange()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="1">Stage 1: Application Dossier Submitted</option>
                            <option value="2">Stage 2: Distribution Impact Study (DIS)</option>
                            <option value="3">Stage 3: LGU Electrical Inspection (CFI/CFEI)</option>
                            <option value="4">Stage 4: Net-Metering Agreement (NMA) Executed</option>
                            <option value="5">Stage 5: Bi-directional Meter Installed</option>
                            <option value="6">Stage 6: Commissioned & Grid Energized</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-black text-slate-700 uppercase tracking-wider text-[10px] mb-1.5 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                            Interconnection Status *
                        </label>
                        <select id="updStatus" name="status" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="Under Evaluation">Under Evaluation</option>
                            <option value="Approved / In Progress">Approved / In Progress</option>
                            <option value="Energized">Energized (Grid Connected)</option>
                            <option value="On Hold">On Hold (Pending Requirements)</option>
                            <option value="Rejected">Rejected</option>
                        </select>
                    </div>
                </div>

                <!-- DIS Study & LGU Inspection Details -->
                <div class="p-4 bg-slate-50/80 rounded-2xl border border-slate-200/80 space-y-3">
                    <span class="text-[10px] font-black uppercase text-slate-500 tracking-wider flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Stages 2 & 3: DIS Grid Study & LGU Electrical Clearance
                    </span>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">DIS Study Fee (₱)</label>
                            <input type="number" step="0.01" id="updDisFee" name="dis_fee" placeholder="0.00" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">DIS Fee Status</label>
                            <select id="updDisFeeStatus" name="dis_fee_status" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                                <option value="Unpaid">Unpaid</option>
                                <option value="Paid">Paid</option>
                                <option value="Waived">Waived</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">DIS Completion Date</label>
                            <input type="date" id="updDisDate" name="dis_completion_date" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">LGU CFI / CFEI Reference #</label>
                            <input type="text" id="updCfiRef" name="cfi_reference" placeholder="e.g. CFI-2026-0412" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">CFI Approval Date</label>
                            <input type="date" id="updCfiDate" name="cfi_approved_date" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                    </div>
                </div>

                <!-- Stages 4, 5, 6: NMA, Metering & Energization -->
                <div class="p-4 bg-slate-50/80 rounded-2xl border border-slate-200/80 space-y-3">
                    <span class="text-[10px] font-black uppercase text-slate-500 tracking-wider flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        Stages 4, 5 & 6: NMA Agreement, Metering & Parallel Energization
                    </span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">NMA Executed Date</label>
                            <input type="date" id="updNmaDate" name="nma_executed_date" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Bi-directional Meter Installed Date</label>
                            <input type="date" id="updMeterDate" name="meter_installed_date" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Bi-directional Meter Serial #</label>
                            <input type="text" id="updMeterNum" name="meter_number" placeholder="e.g. 40928172-BD" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 text-[10px] mb-1">Parallel Energization Turn-On Date</label>
                            <input type="date" id="updEnergizationDate" name="energization_date" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono font-bold text-[#00c853] focus:outline-none focus:ring-2 focus:ring-[#00c853]">
                        </div>
                    </div>
                </div>

                <!-- Document Compliance Checklist (8 Items with interactive cards) -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="font-black text-slate-800 uppercase tracking-wider text-[10px] flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                            <span>Document Compliance Checklist (ERC Standard)</span>
                        </label>
                        <span id="chkCountBadge" class="text-emerald-700 font-mono font-bold bg-emerald-50 px-2 py-0.5 rounded-lg border border-emerald-200">
                            0/8 verified
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                        <!-- Doc 1 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_sld" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">1. Single Line Diagram (SLD)</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">Signed & sealed by Professional Electrical Engineer (PEE)</span>
                            </div>
                        </label>

                        <!-- Doc 2 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_yellow_card" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">2. Service Application / Yellow Card</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">DU Application Form & Service Entrance Yellow Card</span>
                            </div>
                        </label>

                        <!-- Doc 3 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_specs" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">3. PV Module & Inverter Tech Specs</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">Tier-1 manufacturer specification data sheets</span>
                            </div>
                        </label>

                        <!-- Doc 4 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_cert" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">4. Anti-Islanding Certificate</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">Certified for UL 1741 / IEEE 1547 / IEC 62116</span>
                            </div>
                        </label>

                        <!-- Doc 5 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_dis_paid" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">5. Official Receipt for DIS Fee Paid</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">Proof of settlement for Distribution Impact Study</span>
                            </div>
                        </label>

                        <!-- Doc 6 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_cfi" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">6. Final Electrical Inspection (CFEI)</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">LGU CFEI / CFI issued by City Building Official</span>
                            </div>
                        </label>

                        <!-- Doc 7 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_nma_signed" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">7. Net-Metering Agreement (NMA)</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">Signed connection contract between DU & client</span>
                            </div>
                        </label>

                        <!-- Doc 8 -->
                        <label class="doc-chk-card flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:border-emerald-400 transition-all">
                            <input type="checkbox" id="chk_doc_meter_sealed" onchange="updateCheckedDocCount()" class="mt-0.5 w-4 h-4 text-[#00c853] rounded border-slate-300 focus:ring-[#00c853]">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold text-slate-800 block leading-tight">8. Bi-directional Meter Commissioned</span>
                                <span class="text-[10px] text-slate-400 block mt-0.5 leading-tight">4-quadrant import/export meter installed & utility sealed</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Engineer Assignment & Notes -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Assigned Liaison Engineer</label>
                        <select id="updEngineer" name="assigned_engineer" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                            <option value="">-- Unassigned --</option>
                            <?php foreach ($engineersList as $eng): ?>
                                <option value="<?php echo htmlspecialchars($eng['display_name']); ?>">
                                    <?php echo htmlspecialchars($eng['display_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Engineer Remarks & Directives</label>
                        <input type="text" id="updNotes" name="notes" placeholder="Notes for next submission or inspection" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    </div>
                </div>
            </div>

            <!-- Fixed Sticky Footer -->
            <div class="shrink-0 px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500">
                    <span class="w-2 h-2 rounded-full bg-[#00c853]"></span>
                    <span id="chkCountSummary">0 of 8 compliance documents marked complete</span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeUpdateStageModal()" class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 transition-colors">
                        Cancel
                    </button>
                    <button type="submit" id="submitUpdStageBtn" class="px-5 py-2 bg-gradient-to-r from-[#0091ea] to-indigo-600 hover:opacity-95 text-white rounded-xl text-xs font-black shadow-lg shadow-blue-500/10 transition-all flex items-center gap-1.5 hover:-translate-y-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                        <span>Save Stage & Docs</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- 8. MODAL 3: AUDIT DOSSIER INSPECTION VOUCHER   -->
<!-- ============================================== -->
<div id="detailsModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] sm:max-h-[88vh] shadow-2xl border border-slate-200 flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <!-- Header -->
        <div class="px-6 py-4 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                    Net-Metering Dossier Inspection Voucher
                </h3>
                <p id="dtAppNum" class="text-xs font-mono text-slate-400 mt-0.5">Application: -</p>
            </div>
            <button type="button" onclick="closeDetailsModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Scrollable Body -->
        <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs">
            <!-- Voucher Top Banner -->
            <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Client / Site Account</span>
                    <h3 id="dtClientName" class="text-base font-black text-slate-900">--</h3>
                    <p id="dtSiteAddress" class="text-xs text-slate-500 mt-0.5">--</p>
                </div>
                <div class="text-left sm:text-right">
                    <div id="dtStatusBadge"></div>
                    <span id="dtStageBadge" class="text-[11px] font-bold text-slate-600 block mt-1">Stage 1</span>
                </div>
            </div>

            <!-- Interconnection Specifications Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-center">
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Utility Provider</span>
                    <span id="dtUtility" class="font-bold text-slate-800 text-xs block truncate mt-0.5">--</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Account / SIN</span>
                    <span id="dtSin" class="font-mono font-bold text-slate-800 text-xs block truncate mt-0.5">--</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">System Size</span>
                    <span id="dtKwp" class="font-mono font-black text-[#00c853] text-xs block mt-0.5">0.00 kWp</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-black uppercase text-slate-400 tracking-wider block">Bi-dir Meter #</span>
                    <span id="dtMeter" class="font-mono font-bold text-slate-800 text-xs block truncate mt-0.5">--</span>
                </div>
            </div>

            <!-- Hardware Inverter Details -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-slate-700">
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Inverter Model & Topology</span>
                    <span id="dtInverter" class="font-bold text-slate-800 text-xs">--</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Inverter Serial Number</span>
                    <span id="dtSerial" class="font-mono font-bold text-slate-800 text-xs">--</span>
                </div>
            </div>

            <!-- Milestone Dates & Clearance Vouchers -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-slate-700">
                <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-bold uppercase text-slate-400 block">DIS Fee</span>
                    <span id="dtDisFee" class="font-mono font-bold text-slate-800 text-xs block">₱0.00</span>
                    <span id="dtDisStatus" class="text-[10px] font-bold text-slate-500">Unpaid</span>
                </div>
                <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-bold uppercase text-slate-400 block">CFI Reference</span>
                    <span id="dtCfiRef" class="font-mono font-bold text-slate-800 text-xs block truncate">--</span>
                    <span id="dtCfiDate" class="text-[10px] text-slate-400">Date: --</span>
                </div>
                <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-bold uppercase text-slate-400 block">NMA Executed</span>
                    <span id="dtNmaDate" class="font-mono font-bold text-slate-800 text-xs block">--</span>
                    <span class="text-[10px] text-slate-400">DU Contract</span>
                </div>
                <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-[9px] font-bold uppercase text-slate-400 block">Energized Turn-On</span>
                    <span id="dtEnergizedDate" class="font-mono font-black text-[#00c853] text-xs block">--</span>
                    <span class="text-[10px] text-emerald-600 font-bold">Parallel Active</span>
                </div>
            </div>

            <!-- Verified Document Checklist Grid -->
            <div>
                <span class="text-[10px] font-black uppercase text-slate-400 tracking-wider block mb-1.5">Compliance Documentation Status</span>
                <div id="dtDocsGrid" class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                    <!-- Populated dynamically -->
                </div>
            </div>

            <!-- Engineer & Notes -->
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Assigned Liaison Engineer: <span id="dtEngineer" class="font-bold text-slate-700">--</span></span>
                    <span id="dtTiedProject" class="text-[10px] font-bold text-[#0091ea]">Project: --</span>
                </div>
                <p id="dtNotes" class="text-xs text-slate-700 whitespace-pre-wrap font-medium">None provided.</p>
            </div>
        </div>

        <!-- Fixed Sticky Footer -->
        <div class="shrink-0 px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
            <button type="button" onclick="window.print()" class="px-3.5 py-2 bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                <span>Print Dossier Summary</span>
            </button>
            <button type="button" onclick="closeDetailsModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl text-xs font-bold transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 9. JAVASCRIPT LOGIC & EVENT HANDLERS           -->
<!-- ============================================== -->
<script>
// Filter state
let currentStageFilter = 'ALL';
let currentViewMode = 'grid';

// View Mode Toggle
function setViewMode(mode) {
    currentViewMode = mode;
    const gridEl = document.getElementById('gridContainer');
    const tableEl = document.getElementById('tableContainer');
    const gridBtn = document.getElementById('viewModeGridBtn');
    const tableBtn = document.getElementById('viewModeTableBtn');

    if (mode === 'grid') {
        gridEl.classList.remove('hidden');
        tableEl.classList.add('hidden');
        gridBtn.className = 'px-3 py-1.5 rounded-lg text-xs font-black text-slate-900 bg-white shadow-xs border border-slate-200/60 flex items-center gap-1.5 transition-all';
        tableBtn.className = 'px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center gap-1.5 transition-all';
    } else {
        gridEl.classList.add('hidden');
        tableEl.classList.remove('hidden');
        tableBtn.className = 'px-3 py-1.5 rounded-lg text-xs font-black text-slate-900 bg-white shadow-xs border border-slate-200/60 flex items-center gap-1.5 transition-all';
        gridBtn.className = 'px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center gap-1.5 transition-all';
    }
}

// Stage Pill Filter
function filterByStage(stage) {
    currentStageFilter = stage.toString();
    
    // Update pill styles
    document.querySelectorAll('.stage-pill').forEach(btn => {
        btn.className = 'stage-pill px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all shrink-0';
    });
    const activePill = document.getElementById(stage === 'ALL' ? 'stagePillAll' : `stagePill${stage}`);
    if (activePill) {
        activePill.className = 'stage-pill px-3 py-1.5 rounded-xl font-black bg-slate-900 text-white shadow-xs transition-all shrink-0';
    }

    applyNetMeteringFilters();
}

// Combined Filters: Search, Utility, Status, Stage
function applyNetMeteringFilters() {
    const search = (document.getElementById('nmSearchInput')?.value || '').toLowerCase().trim();
    const utility = document.getElementById('nmUtilityFilter')?.value || 'ALL';
    const status = document.getElementById('nmStatusFilter')?.value || 'ALL';

    const cards = document.querySelectorAll('.nm-card');
    const rows = document.querySelectorAll('.nm-row');

    let visibleCount = 0;

    // Filter Cards
    cards.forEach(card => {
        const cardStage = card.getAttribute('data-stage') || '1';
        const cardUtility = card.getAttribute('data-utility') || '';
        const cardStatus = card.getAttribute('data-status') || '';
        const cardSearch = card.getAttribute('data-search') || '';

        const matchStage = (currentStageFilter === 'ALL' || cardStage === currentStageFilter);
        const matchUtility = (utility === 'ALL' || cardUtility === utility);
        const matchStatus = (status === 'ALL' || cardStatus === status);
        const matchSearch = (search === '' || cardSearch.includes(search));

        if (matchStage && matchUtility && matchStatus && matchSearch) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    // Filter Table Rows
    rows.forEach(row => {
        const rowStage = row.getAttribute('data-stage') || '1';
        const rowUtility = row.getAttribute('data-utility') || '';
        const rowStatus = row.getAttribute('data-status') || '';
        const rowSearch = row.getAttribute('data-search') || '';

        const matchStage = (currentStageFilter === 'ALL' || rowStage === currentStageFilter);
        const matchUtility = (utility === 'ALL' || rowUtility === utility);
        const matchStatus = (status === 'ALL' || rowStatus === status);
        const matchSearch = (search === '' || rowSearch.includes(search));

        if (matchStage && matchUtility && matchStatus && matchSearch) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });

    const cntEl = document.getElementById('visibleAppsCount');
    if (cntEl) cntEl.textContent = visibleCount;
}

// Auto Populate Project Info in New Modal
function autoPopulateProjectData() {
    const select = document.getElementById('modalProjectId');
    const opt = select.options[select.selectedIndex];
    if (!opt || !opt.value) {
        document.getElementById('modalProjectCode').value = '';
        return;
    }

    document.getElementById('modalProjectCode').value = opt.getAttribute('data-code') || '';
    document.getElementById('modalClientName').value = opt.getAttribute('data-name') || '';
    document.getElementById('modalClientPhone').value = opt.getAttribute('data-phone') || '';
    document.getElementById('modalSiteAddress').value = opt.getAttribute('data-addr') || '';
    document.getElementById('modalSystemKwp').value = opt.getAttribute('data-kwp') || '';
    
    const type = opt.getAttribute('data-type') || 'Grid-Tied';
    const typeSelect = document.getElementById('modalSystemType');
    if (typeSelect) {
        for (let i = 0; i < typeSelect.options.length; i++) {
            if (typeSelect.options[i].value.toLowerCase().includes(type.toLowerCase())) {
                typeSelect.selectedIndex = i;
                break;
            }
        }
    }

    document.getElementById('modalInverterModel').value = opt.getAttribute('data-inverter') || '';
}

// Modal 1: New Application
function openNewAppModal() {
    document.getElementById('newAppForm').reset();
    document.getElementById('newAppModal').classList.remove('hidden');
    document.getElementById('newAppModal').classList.add('flex');
}

function closeNewAppModal() {
    document.getElementById('newAppModal').classList.add('hidden');
    document.getElementById('newAppModal').classList.remove('flex');
}

async function handleNewAppSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('submitNewAppBtn');
    btn.disabled = true;
    btn.innerHTML = 'Registering...';

    const formData = new FormData(e.target);
    formData.append('action', 'save_net_metering');

    try {
        const res = await fetch('api/manage_project_flow.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            closeNewAppModal();
            AnaneAlert.success({
                title: 'Application Registered',
                message: data.message || 'Net-Metering Application logged successfully.',
                onConfirm: () => window.location.reload()
            });
        } else {
            AnaneAlert.error({
                title: 'Registration Failed',
                message: data.message || 'Unable to register application.'
            });
        }
    } catch (err) {
        console.error(err);
        AnaneAlert.error({ title: 'Network Error', message: 'An error occurred while saving.' });
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<span>Register Application</span>';
    }
}

// Modal 2: Update Stage & Docs
async function openUpdateStageModal(id) {
    try {
        const res = await fetch(`api/manage_project_flow.php?action=get_net_metering_details&id=${id}`);
        const data = await res.json();
        if (!data.success || !data.data) {
            AnaneAlert.error({ title: 'Error', message: 'Could not load application details.' });
            return;
        }

        const app = data.data;
        document.getElementById('updId').value = app.id;
        document.getElementById('updAppSubTitle').textContent = `Application: ${app.application_number} • ${app.client_name}`;
        document.getElementById('updCurrentStage').value = app.current_stage || '1';
        document.getElementById('updStatus').value = app.status || 'Under Evaluation';
        document.getElementById('updDisFee').value = app.dis_fee || '';
        document.getElementById('updDisFeeStatus').value = app.dis_fee_status || 'Unpaid';
        document.getElementById('updDisDate').value = app.dis_completion_date || '';
        document.getElementById('updCfiRef').value = app.cfi_reference || '';
        document.getElementById('updCfiDate').value = app.cfi_approved_date || '';
        document.getElementById('updNmaDate').value = app.nma_executed_date || '';
        document.getElementById('updMeterNum').value = app.meter_number || '';
        document.getElementById('updMeterDate').value = app.meter_installed_date || '';
        document.getElementById('updEnergizationDate').value = app.energization_date || '';
        document.getElementById('updEngineer').value = app.assigned_engineer || '';
        document.getElementById('updNotes').value = app.notes || '';

        // Checkboxes
        let docs = {};
        if (app.checklist_json) {
            try { docs = JSON.parse(app.checklist_json); } catch(e){}
        }
        const docKeys = ['doc_sld', 'doc_yellow_card', 'doc_specs', 'doc_cert', 'doc_dis_paid', 'doc_cfi', 'doc_nma_signed', 'doc_meter_sealed'];
        docKeys.forEach(k => {
            const el = document.getElementById(`chk_${k}`);
            if (el) {
                el.checked = !!docs[k];
            }
        });
        updateCheckedDocCount();

        document.getElementById('updateStageModal').classList.remove('hidden');
        document.getElementById('updateStageModal').classList.add('flex');
    } catch(err) {
        console.error(err);
        AnaneAlert.error({ title: 'Error', message: 'Failed to retrieve application data.' });
    }
}

function updateCheckedDocCount() {
    const docKeys = ['doc_sld', 'doc_yellow_card', 'doc_specs', 'doc_cert', 'doc_dis_paid', 'doc_cfi', 'doc_nma_signed', 'doc_meter_sealed'];
    let checkedCount = 0;
    docKeys.forEach(k => {
        const el = document.getElementById(`chk_${k}`);
        const parentLabel = el ? el.closest('.doc-chk-card') : null;
        if (el && el.checked) {
            checkedCount++;
            if (parentLabel) {
                parentLabel.classList.add('border-emerald-400', 'bg-emerald-50/50');
                parentLabel.classList.remove('border-slate-200/80', 'bg-white');
            }
        } else if (parentLabel) {
            parentLabel.classList.remove('border-emerald-400', 'bg-emerald-50/50');
            parentLabel.classList.add('border-slate-200/80', 'bg-white');
        }
    });

    const badge = document.getElementById('chkCountBadge');
    if (badge) {
        if (checkedCount === 8) {
            badge.className = 'text-[#00c853] font-mono font-black bg-emerald-50 px-2.5 py-0.5 rounded-lg border border-emerald-300 flex items-center gap-1';
            badge.textContent = '✓ All 8 Verified';
        } else {
            badge.className = 'text-emerald-700 font-mono font-bold bg-emerald-50 px-2 py-0.5 rounded-lg border border-emerald-200';
            badge.textContent = `${checkedCount}/8 verified`;
        }
    }
    const summary = document.getElementById('chkCountSummary');
    if (summary) {
        summary.textContent = `${checkedCount} of 8 compliance documents marked complete`;
    }
}

function closeUpdateStageModal() {
    document.getElementById('updateStageModal').classList.add('hidden');
    document.getElementById('updateStageModal').classList.remove('flex');
}

function handleStageSelectChange() {
    const stage = parseInt(document.getElementById('updCurrentStage').value, 10);
    const statusSelect = document.getElementById('updStatus');
    if (stage === 6) {
        statusSelect.value = 'Energized';
        if (!document.getElementById('updEnergizationDate').value) {
            document.getElementById('updEnergizationDate').value = new Date().toISOString().slice(0, 10);
        }
    } else if (stage >= 3) {
        statusSelect.value = 'Approved / In Progress';
    } else {
        statusSelect.value = 'Under Evaluation';
    }
}

async function handleUpdateStageSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('submitUpdStageBtn');
    btn.disabled = true;
    btn.innerHTML = 'Saving...';

    const form = e.target;
    const formData = new FormData(form);
    formData.append('action', 'update_net_metering_stage');

    // Compile checklist JSON
    const docKeys = ['doc_sld', 'doc_yellow_card', 'doc_specs', 'doc_cert', 'doc_dis_paid', 'doc_cfi', 'doc_nma_signed', 'doc_meter_sealed'];
    const docs = {};
    docKeys.forEach(k => {
        const el = document.getElementById(`chk_${k}`);
        docs[k] = el ? el.checked : false;
    });
    formData.append('checklist_json', JSON.stringify(docs));

    try {
        const res = await fetch('api/manage_project_flow.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            closeUpdateStageModal();
            AnaneAlert.success({
                title: 'Stage Updated',
                message: data.message || 'Milestone and checklist updated successfully.',
                onConfirm: () => window.location.reload()
            });
        } else {
            AnaneAlert.error({ title: 'Update Failed', message: data.message || 'Unable to update stage.' });
        }
    } catch (err) {
        console.error(err);
        AnaneAlert.error({ title: 'Network Error', message: 'Error updating workflow stage.' });
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<span>Save Stage & Docs</span>';
    }
}

// Modal 3: Audit Voucher Inspection
async function openDetailsModal(id) {
    try {
        const res = await fetch(`api/manage_project_flow.php?action=get_net_metering_details&id=${id}`);
        const data = await res.json();
        if (!data.success || !data.data) {
            AnaneAlert.error({ title: 'Error', message: 'Could not load details.' });
            return;
        }

        const app = data.data;
        document.getElementById('dtAppNum').textContent = `Application: ${app.application_number} • Reference Voucher`;
        document.getElementById('dtClientName').textContent = app.client_name;
        document.getElementById('dtSiteAddress').textContent = app.site_address || 'Address not specified';
        
        // Status Badge
        const st = app.status || 'Under Evaluation';
        let badgeColor = 'bg-slate-100 text-slate-700 border-slate-200';
        if (st === 'Energized') badgeColor = 'bg-emerald-50 text-emerald-700 border-emerald-200';
        else if (st === 'Approved / In Progress') badgeColor = 'bg-blue-50 text-blue-700 border-blue-200';
        else if (st === 'Under Evaluation') badgeColor = 'bg-amber-50 text-amber-700 border-amber-200';
        document.getElementById('dtStatusBadge').innerHTML = `<span class="px-2.5 py-0.5 rounded-full text-xs font-black border ${badgeColor}">${st}</span>`;
        document.getElementById('dtStageBadge').textContent = `Stage ${app.current_stage || 1}: ${app.stage_name || ''}`;

        document.getElementById('dtUtility').textContent = app.utility_provider;
        document.getElementById('dtSin').textContent = app.sin_number || 'Pending SIN';
        document.getElementById('dtKwp').textContent = `${parseFloat(app.system_size_kwp || 0).toFixed(2)} kWp`;
        document.getElementById('dtMeter').textContent = app.meter_number || 'Pending Meter';

        document.getElementById('dtInverter').textContent = `${app.inverter_model || 'Standard Inverter'} (${app.system_type || 'Grid-Tied'})`;
        document.getElementById('dtSerial').textContent = app.inverter_serial || 'Pending Installation';

        document.getElementById('dtDisFee').textContent = `₱${parseFloat(app.dis_fee || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
        document.getElementById('dtDisStatus').textContent = `Status: ${app.dis_fee_status || 'Unpaid'}`;

        document.getElementById('dtCfiRef').textContent = app.cfi_reference || 'Pending';
        document.getElementById('dtCfiDate').textContent = app.cfi_approved_date ? `Approved: ${app.cfi_approved_date}` : 'Not approved yet';

        document.getElementById('dtNmaDate').textContent = app.nma_executed_date || 'Pending Execution';
        document.getElementById('dtEnergizedDate').textContent = app.energization_date || 'Awaiting Parallel Turn-On';

        document.getElementById('dtEngineer').textContent = app.assigned_engineer || 'Unassigned';
        document.getElementById('dtTiedProject').textContent = app.project_code ? `Project Code: ${app.project_code}` : 'Standalone Application';
        document.getElementById('dtNotes').textContent = app.notes || 'None provided.';

        // Documents Grid
        let docs = {};
        if (app.checklist_json) {
            try { docs = JSON.parse(app.checklist_json); } catch(e){}
        }
        const docLabels = {
            'doc_sld': 'Single Line Diagram (Signed & Sealed PEE)',
            'doc_yellow_card': 'Service Application / Yellow Card',
            'doc_specs': 'PV Module & Inverter Tech Specs',
            'doc_cert': 'Inverter Anti-Islanding UL 1741 Cert',
            'doc_dis_paid': 'Official Receipt for DIS Fee Paid',
            'doc_cfi': 'Certificate of Final Electrical Inspection (CFEI)',
            'doc_nma_signed': 'Net-Metering Agreement (NMA Signed)',
            'doc_meter_sealed': 'Bi-directional Meter Commissioned & Sealed'
        };

        const grid = document.getElementById('dtDocsGrid');
        grid.innerHTML = '';
        Object.entries(docLabels).forEach(([k, label]) => {
            const isVerified = !!docs[k];
            const div = document.createElement('div');
            div.className = `p-2 rounded-xl border flex items-center justify-between gap-1 text-[11px] ${
                isVerified ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-500'
            }`;
            div.innerHTML = `
                <span class="truncate">${label}</span>
                <span class="shrink-0 font-mono text-[10px] px-1.5 py-0.5 rounded ${isVerified ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600'}">
                    ${isVerified ? '✓ Verified' : 'Pending'}
                </span>
            `;
            grid.appendChild(div);
        });

        document.getElementById('detailsModal').classList.remove('hidden');
        document.getElementById('detailsModal').classList.add('flex');
    } catch(err) {
        console.error(err);
        AnaneAlert.error({ title: 'Error', message: 'Failed to inspect voucher details.' });
    }
}

function closeDetailsModal() {
    document.getElementById('detailsModal').classList.add('hidden');
    document.getElementById('detailsModal').classList.remove('flex');
}

// Delete Application
function deleteApplication(id, appNum) {
    AnaneAlert.confirm({
        title: 'Delete Application?',
        message: `Are you sure you want to delete Net-Metering Application #${appNum}? This cannot be undone.`,
        confirmText: 'Yes, Delete',
        confirmColor: 'danger',
        onConfirm: async () => {
            const formData = new FormData();
            formData.append('action', 'delete_net_metering');
            formData.append('id', id);

            try {
                const res = await fetch('api/manage_project_flow.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (data.success) {
                    AnaneAlert.success({
                        title: 'Deleted',
                        message: data.message,
                        onConfirm: () => window.location.reload()
                    });
                } else {
                    AnaneAlert.error({ title: 'Error', message: data.message || 'Could not delete application.' });
                }
            } catch(e) {
                console.error(e);
                AnaneAlert.error({ title: 'Network Error', message: 'Unable to communicate with server.' });
            }
        }
    });
}

// Export CSV
function exportNetMeteringCSV() {
    const cards = document.querySelectorAll('.nm-card');
    if (cards.length === 0) {
        AnaneAlert.info({ title: 'No Data', message: 'No net-metering applications to export.' });
        return;
    }

    let csvContent = "data:text/csv;charset=utf-8,";
    csvContent += "Application #,Project Code,Client Name,Site Address,Distribution Utility,SIN / Account #,Meter Serial,System Size (kWp),System Type,Inverter Model,Milestone Stage,Status,Target Date\r\n";

    cards.forEach(card => {
        if (card.style.display === 'none') return;
        const appNum = card.querySelector('.font-mono.text-xs')?.innerText.trim() || '';
        const projCode = card.querySelector('.font-mono.text-\\[11px\\]')?.innerText.trim() || '';
        const client = card.querySelector('h4')?.innerText.trim() || '';
        const addr = card.querySelector('p.text-xs span')?.innerText.trim() || '';
        const du = card.getAttribute('data-utility') || '';
        const sin = card.querySelector('.text-right .font-mono')?.innerText.trim() || '';
        const kwp = card.querySelector('.text-\\[\\#00c853\\]')?.innerText.trim().replace(' kWp', '') || '';
        const stage = card.getAttribute('data-stage') || '';
        const status = card.getAttribute('data-status') || '';

        const row = [appNum, projCode, client, addr, du, sin, '', kwp, '', '', `Stage ${stage}`, status, ''];
        const sanitized = row.map(v => `"${(v || '').replace(/"/g, '""')}"`);
        csvContent += sanitized.join(',') + "\r\n";
    });

    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", `ananeo_net_metering_${new Date().toISOString().slice(0,10)}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Keyboard ESC listener
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeNewAppModal();
        closeUpdateStageModal();
        closeDetailsModal();
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>

