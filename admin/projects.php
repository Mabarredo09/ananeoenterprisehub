<?php
// admin/projects.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
$pageTitle = 'Active Projects - Ananeo Hub';

// Helper: Compute Relative Schedule Badge
function getInstallDateBadge($dateStr) {
    if (empty($dateStr)) return ['text' => 'TBD', 'class' => 'craft-badge-neutral', 'is_today' => false];
    $target = strtotime($dateStr);
    $today = strtotime('today');
    $diffDays = (int)round(($target - $today) / 86400);

    if ($diffDays < 0) {
        $abs = abs($diffDays);
        return ['text' => ($abs === 1 ? '1 day past' : "{$abs}d past"), 'class' => 'craft-badge-rose', 'is_today' => false];
    } elseif ($diffDays === 0) {
        return ['text' => 'Today', 'class' => 'craft-badge-emerald font-black', 'is_today' => true];
    } elseif ($diffDays === 1) {
        return ['text' => 'Tomorrow', 'class' => 'craft-badge-blue font-bold', 'is_today' => false];
    } elseif ($diffDays <= 7) {
        return ['text' => "In {$diffDays}d", 'class' => 'craft-badge-blue', 'is_today' => false];
    } else {
        return ['text' => date('M j', $target), 'class' => 'craft-badge-neutral', 'is_today' => false];
    }
}

// Helper: Compute EPC Milestone Phase & visual styles
function getEpcPhaseInfo($stageNum) {
    $num = max(1, min(7, (int)$stageNum));
    switch ($num) {
        case 1:
            return ['phase' => 'Phase 1: Survey & Site Prep', 'color' => 'text-sky-700 bg-sky-50 border-sky-200', 'dot' => 'bg-sky-500'];
        case 2:
            return ['phase' => 'Phase 1: Materials Dispatch', 'color' => 'text-indigo-700 bg-indigo-50 border-indigo-200', 'dot' => 'bg-indigo-500'];
        case 3:
            return ['phase' => 'Phase 2: Racking & Mounting', 'color' => 'text-amber-700 bg-amber-50 border-amber-200', 'dot' => 'bg-amber-500'];
        case 4:
            return ['phase' => 'Phase 3: Panels & DC Wiring', 'color' => 'text-blue-700 bg-blue-50 border-blue-200', 'dot' => 'bg-blue-500'];
        case 5:
            return ['phase' => 'Phase 3: Inverter & Storage', 'color' => 'text-purple-700 bg-purple-50 border-purple-200', 'dot' => 'bg-purple-500'];
        case 6:
            return ['phase' => 'Phase 4: Commissioning', 'color' => 'text-teal-700 bg-teal-50 border-teal-200', 'dot' => 'bg-teal-500'];
        case 7:
        default:
            return ['phase' => 'Phase 4: Net-Metering & Handover', 'color' => 'text-emerald-700 bg-emerald-50 border-emerald-200', 'dot' => 'bg-emerald-500'];
    }
}

// 1. Fetch All Projects joined with quotations for rich hardware specs & BOM
$projRes = $conn->query("
    SELECT p.*, 
           COALESCE(p.inverter_model, q.inverter_model, '') AS inverter_model,
           COALESCE(p.battery_specs, q.battery_specs, '') AS battery_specs,
           COALESCE(q.panel_model, '') AS panel_model,
           COALESCE(NULLIF(p.bom_json, ''), q.bom_json, '[]') AS bom_json
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ORDER BY p.created_at DESC
");

$projectsList = [];
$totalContractValue = 0.0;
$totalReceivables = 0.0;
$totalKwp = 0.0;
$activeInstallsCount = 0;
$completedCount = 0;
$unassignedCrewCount = 0;
$materialsDeductedCount = 0;
$totalCrewDeployed = 0;

if ($projRes) {
    while ($p = $projRes->fetch_assoc()) {
        $cVal = (float)$p['contract_amount'];
        $bal = (float)$p['balance_amount'];
        $kwp = (float)$p['system_size_kwp'];
        $totalContractValue += $cVal;
        $totalReceivables += $bal;
        $totalKwp += $kwp;

        $crew = json_decode($p['assigned_crew_json'] ?? '[]', true) ?: [];
        $totalCrewDeployed += count($crew);
        if (empty($crew)) {
            $unassignedCrewCount++;
        }

        if ((int)($p['materials_deducted'] ?? 0) === 1) {
            $materialsDeductedCount++;
        }

        $stageNum = max(1, min(7, (int)($p['current_stage'] ?? 1)));
        $isCompleted = ($stageNum >= 7 && ($p['installation_status'] ?? '') === 'Completed') || ($p['status'] ?? '') === 'Completed';
        if ($isCompleted) {
            $completedCount++;
        } else {
            $activeInstallsCount++;
        }

        $projectsList[] = $p;
    }
}
$totalProjectsCount = count($projectsList);
$totalCollected = max(0, $totalContractValue - $totalReceivables);
$collectionRate = ($totalContractValue > 0) ? round(($totalCollected / $totalContractValue) * 100, 1) : 0;

// 2. Fetch Technicians & Engineers for Crew Re-assignment
$crewUsersRes = $conn->query("SELECT id, username, first_name, last_name, position, role FROM users ORDER BY first_name ASC");
$crewUsers = [];
if ($crewUsersRes) {
    while ($u = $crewUsersRes->fetch_assoc()) $crewUsers[] = $u;
}

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. HEADER & ACTIONS                            -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pb-1">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-500">Field Operations</span>
                <span class="text-slate-300">/</span>
                <span class="text-[#0091ea] font-bold uppercase tracking-wider text-[11px]">Projects</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Active Projects</h1>
                <span class="px-2.5 py-1 rounded-xl bg-slate-900 text-white text-xs font-mono font-bold tracking-tight shadow-xs">
                    <?php echo $totalProjectsCount; ?> Projects
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    Operations Active
                </span>
            </div>
            
            <p class="text-slate-500 text-xs sm:text-sm max-w-3xl font-normal leading-relaxed text-pretty">
                Track ongoing solar installations, crew assignments, milestone progress, and project accounts.
            </p>
            
            <!-- Quick Stat Strip -->
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-amber-500 text-xs">⚡</span>
                    <span>Total Capacity: <strong class="text-slate-900 font-mono"><?php echo number_format($totalKwp, 2); ?> kWp</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-blue-500 text-xs">👷</span>
                    <span>Assigned Crew: <strong class="text-slate-900 font-mono"><?php echo $totalCrewDeployed; ?> Techs</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-emerald-500 text-xs">📦</span>
                    <span>Materials Deducted: <strong class="text-slate-900 font-mono"><?php echo $materialsDeductedCount; ?> / <?php echo $totalProjectsCount; ?> Projects</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-purple-500 text-xs">🔧</span>
                    <span>In Progress: <strong class="text-slate-900 font-mono"><?php echo $activeInstallsCount; ?> Sites</strong></span>
                </div>
            </div>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0 self-start lg:self-center">
            <a href="stock_analytics.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press" title="Project Material Demand & Warehouse Stock Balance">
                <svg class="w-4 h-4 text-rose-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                <span>Stock Demand</span>
            </a>

            <a href="calendar.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press">
                <svg class="w-4 h-4 text-[#0091ea] icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span>Calendar</span>
            </a>

            <a href="bookkeeping.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press">
                <svg class="w-4 h-4 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Bookkeeping</span>
            </a>

            <a href="payments.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press">
                <svg class="w-4 h-4 text-[#00c853] icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <span>Payments</span>
            </a>

            <a href="evidence.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press">
                <svg class="w-4 h-4 text-[#0091ea] icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Field Evidence</span>
            </a>

            <a href="quotations.php" class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white text-xs font-bold rounded-xl shadow-md hover:shadow-lg transition-all btn-press">
                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4" /></svg>
                <span>+ Convert from Quote</span>
            </a>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. KEY METRICS                                 -->
    <!-- ============================================== -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
            <!-- Stat 1: Active Installations -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Active Installations</span>
                    <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($activeInstallsCount); ?> Projects</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-blue-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#0091ea]"></span>
                        <span>Ongoing solar sites</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Total Capacity</span>
                    <span class="font-mono font-bold text-slate-700"><?php echo number_format($totalKwp, 2); ?> kWp</span>
                </div>
            </div>

            <!-- Segment 2: Active Contract Portfolio -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Contract Value</span>
                    <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs shrink-0">
                        ₱
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight">₱<?php echo number_format($totalContractValue, 2); ?></div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-emerald-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span>Combined contract sum</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Average Value</span>
                    <span class="font-mono font-bold text-emerald-700">
                        ₱<?php echo $totalProjectsCount > 0 ? number_format($totalContractValue / $totalProjectsCount, 0) : '0'; ?>
                    </span>
                </div>
            </div>

            <!-- Segment 3: Accounts Receivable (AR) -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Outstanding Balance</span>
                    <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight">₱<?php echo number_format($totalReceivables, 2); ?></div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-amber-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                        <span>Uncollected receivables</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Collection Rate</span>
                    <a href="payments.php" class="font-mono font-bold text-emerald-700 hover:text-emerald-800 hover:underline flex items-center gap-1">
                        <span><?php echo $collectionRate; ?>%</span>
                        <span class="text-[10px] text-slate-400">&rarr;</span>
                    </a>
                </div>
            </div>

            <!-- Segment 4: Handover & Commissioned -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Completed Projects</span>
                    <span class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($completedCount); ?> Projects</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-purple-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                        <span>Fully commissioned</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Completion Rate</span>
                    <span class="font-mono font-bold text-purple-700">
                        <?php echo $totalProjectsCount > 0 ? round(($completedCount / $totalProjectsCount) * 100) : 0; ?>%
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. PROJECTS REGISTRY DECK                      -->
    <!-- ============================================== -->
    <div id="projectsRegistryDeck" class="layer-surface border border-slate-200/90 shadow-soft-sm rounded-2xl bg-white relative">
        <!-- Control Deck: Search, Filters & View Mode Controller -->
        <div class="p-4 sm:p-5 border-b border-slate-100 bg-slate-50/50 rounded-t-2xl space-y-4">
            <!-- Row 1: Search + Filters + View Mode Switcher -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3.5">
                <!-- Search Field with Shortcut Indicator & Clear Button -->
                <div class="relative flex-1 max-w-lg">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input type="text" id="projectSearchInput" oninput="applyProjectFilters(true)" placeholder="Search project #, client, address, quote, inverter..." 
                           class="w-full h-10 pl-9 pr-16 bg-white border border-slate-200/90 rounded-xl text-xs sm:text-sm font-semibold text-slate-800 placeholder:text-slate-400 focus:ring-2 focus:ring-[#0091ea]/20 focus:border-[#0091ea] outline-none shadow-2xs transition-all">
                    <div class="absolute inset-y-0 right-0 pr-3 flex items-center gap-1.5">
                        <button type="button" id="projectSearchClearBtn" onclick="clearProjectSearch()" class="hidden text-slate-400 hover:text-slate-600 p-1 rounded-md transition-colors" title="Clear search">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                        <kbd class="hidden sm:inline-block px-1.5 py-0.5 text-[10px] font-mono font-bold text-slate-400 bg-slate-100 rounded border border-slate-200">/</kbd>
                    </div>
                </div>

                <!-- Secondary Filters & View Switcher -->
                <div class="flex flex-wrap items-center gap-3">
                    <!-- Topology Filter -->
                    <div class="relative">
                        <select id="projectTypeFilter" onchange="applyProjectFilters(true)" class="appearance-none h-10 pl-3.5 pr-8 bg-white hover:bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea]/20 focus:border-[#0091ea] cursor-pointer transition-all shadow-2xs">
                            <option value="all">All Topologies</option>
                            <option value="Grid-Tied">Grid-Tied</option>
                            <option value="Hybrid">Hybrid</option>
                            <option value="Off-Grid">Off-Grid</option>
                        </select>
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </div>

                    <!-- Status Filter -->
                    <div class="relative">
                        <select id="projectStatusFilter" onchange="applyProjectFilters(true)" class="appearance-none h-10 pl-3.5 pr-8 bg-white hover:bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea]/20 focus:border-[#0091ea] cursor-pointer transition-all shadow-2xs">
                            <option value="all">All Statuses</option>
                            <option value="Scheduled">Scheduled</option>
                            <option value="In Progress">In Progress</option>
                            <option value="On Hold">On Hold</option>
                            <option value="Completed">Completed</option>
                        </select>
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </div>

                    <!-- Segmented View Mode Switcher (Grid vs Table) -->
                    <div class="flex items-center bg-slate-100/90 p-1 rounded-xl text-xs border border-slate-200/60 h-10 shadow-2xs">
                        <button type="button" onclick="setProjectViewMode('cards')" id="projectModeCardsBtn" class="h-8 px-3.5 rounded-lg font-bold bg-white text-slate-900 shadow-xs inline-flex items-center gap-1.5 transition-all btn-press">
                            <svg class="w-3.5 h-3.5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                            <span>Grid</span>
                        </button>
                        <button type="button" onclick="setProjectViewMode('table')" id="projectModeTableBtn" class="h-8 px-3.5 rounded-lg font-bold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1.5 transition-all btn-press">
                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                            <span>Table</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Row 2: Stage Filter Segmented Buttons & Visible Counter -->
            <div class="pt-3 border-t border-slate-200/60 flex items-center justify-between gap-4 flex-wrap">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 text-xs custom-scrollbar">
                    <button type="button" onclick="setProjectFilterTab('all', this)" class="project-filter-btn h-8 px-3.5 rounded-xl font-bold bg-slate-900 text-white shadow-xs shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                        <span>All Projects</span>
                        <span class="px-2 py-0.5 rounded-md bg-white/20 text-white text-[10px] font-mono tabular-nums leading-none"><?php echo $totalProjectsCount; ?></span>
                    </button>
                    <button type="button" onclick="setProjectFilterTab('active', this)" class="project-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                        <span>Active</span>
                        <span class="px-2 py-0.5 rounded-md bg-blue-100 text-blue-700 text-[10px] font-mono tabular-nums leading-none"><?php echo $activeInstallsCount; ?></span>
                    </button>
                    <button type="button" onclick="setProjectFilterTab('completed', this)" class="project-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                        <span>Completed</span>
                        <span class="px-2 py-0.5 rounded-md bg-purple-100 text-purple-700 text-[10px] font-mono tabular-nums leading-none"><?php echo $completedCount; ?></span>
                    </button>
                    <button type="button" onclick="setProjectFilterTab('unassigned', this)" class="project-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                        <span>Unassigned Crew</span>
                        <?php if ($unassignedCrewCount > 0): ?>
                            <span class="px-2 py-0.5 rounded-md bg-rose-100 text-rose-700 text-[10px] font-mono font-black tabular-nums leading-none"><?php echo $unassignedCrewCount; ?></span>
                        <?php else: ?>
                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-500 text-[10px] font-mono tabular-nums leading-none">0</span>
                        <?php endif; ?>
                    </button>
                </div>

                <div class="text-xs font-semibold text-slate-500 shrink-0">
                    Showing <span id="projectVisibleCount" class="font-mono font-bold text-slate-900 tabular-nums"><?php echo $totalProjectsCount; ?></span> of <span class="font-mono font-bold text-slate-700 tabular-nums"><?php echo $totalProjectsCount; ?></span> projects
                </div>
            </div>
        </div>

        <!-- Mobile Upper Quick Pager (< 640px) -->
        <div id="projectMobileTopPagination" class="px-4 py-2.5 bg-slate-100/90 border-b border-slate-200/80 flex items-center justify-between text-xs sm:hidden">
            <div class="text-slate-600 font-medium text-[11px]">
                Page <span id="projectMobileCurPage" class="font-bold text-slate-900 font-mono">1</span> of <span id="projectMobileTotalPages" class="font-bold text-slate-900 font-mono">1</span>
                <span class="text-slate-400 font-mono text-[10px] ml-1">(<span id="projectMobileTotalCount">0</span> projects)</span>
            </div>
            <div class="flex items-center gap-1.5">
                <button type="button" id="projectMobilePrevBtn" onclick="changeProjectPage(-1)" class="h-8 px-3 rounded-lg border border-slate-200 bg-white text-slate-700 font-bold text-xs disabled:opacity-40 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    &larr; Prev
                </button>
                <button type="button" id="projectMobileNextBtn" onclick="changeProjectPage(1)" class="h-8 px-3 rounded-lg border border-slate-200 bg-white text-slate-700 font-bold text-xs disabled:opacity-40 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    Next &rarr;
                </button>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- VIEW 1: RESPONSIVE CARDS GRID                  -->
        <!-- ============================================== -->
        <div id="projectsGridView" class="p-4 sm:p-5 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <?php if (empty($projectsList)): ?>
                <div class="col-span-full py-16 text-center text-slate-400">
                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                        <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3.5 border border-slate-200">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        </div>
                        <h4 class="font-bold text-slate-800 text-base">No active projects</h4>
                        <p class="text-xs text-slate-400 mt-1">Convert an accepted quotation to begin installation and schedule crew assignments.</p>
                        <a href="quotations.php" class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            View Quotations
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($projectsList as $p):
                    $crew = json_decode($p['assigned_crew_json'] ?? '[]', true) ?: [];
                    $materialsDeducted = (int)($p['materials_deducted'] ?? 0) === 1;
                    $stageNum = max(1, min(7, (int)($p['current_stage'] ?? 1)));
                    $progressPct = min(100, max(14, round(($stageNum / 7) * 100)));
                    $isCompleted = ($stageNum >= 7 && ($p['installation_status'] ?? '') === 'Completed') || ($p['status'] ?? '') === 'Completed';
                    $dateBadge = getInstallDateBadge($p['target_install_date'] ?? '');
                    $epcPhase = getEpcPhaseInfo($stageNum);
                    $bomItems = json_decode($p['bom_json'] ?? '[]', true) ?: [];
                    $stageName = !empty($p['stage_name']) ? $p['stage_name'] : 'Site Survey & Assessment';
                    $instStatus = !empty($p['installation_status']) ? $p['installation_status'] : 'In Progress';
                    $statusBadgeClass = match($instStatus) {
                        'Completed' => 'craft-badge-emerald',
                        'On Hold' => 'craft-badge-amber',
                        'Scheduled' => 'craft-badge-neutral',
                        default => 'craft-badge-blue'
                    };
                ?>
                <div class="project-card layer-surface bg-white rounded-2xl border border-slate-200/90 shadow-soft-sm hover:shadow-soft-md transition-all p-5 flex flex-col justify-between"
                     data-id="<?php echo $p['id']; ?>"
                     data-search="<?php echo htmlspecialchars(strtolower($p['project_code'] . ' ' . $p['client_name'] . ' ' . $p['site_address'] . ' ' . ($p['quote_number'] ?? '') . ' ' . ($p['client_phone'] ?? '') . ' ' . ($p['inverter_model'] ?? ''))); ?>"
                     data-stage="<?php echo $isCompleted ? 'completed' : 'active'; ?>"
                     data-has-crew="<?php echo !empty($crew) ? '1' : '0'; ?>"
                     data-materials="<?php echo $materialsDeducted ? '1' : '0'; ?>"
                     data-type="<?php echo htmlspecialchars($p['system_type'] ?? 'Grid-Tied'); ?>"
                     data-status="<?php echo htmlspecialchars($instStatus); ?>">

                    <!-- Card Header -->
                    <div>
                        <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <button type="button" onclick="copyProjectCode('<?php echo htmlspecialchars($p['project_code']); ?>')" class="font-black text-[#0091ea] font-mono tracking-tight text-xs hover:underline flex items-center gap-1 bg-sky-50 px-2 py-1 rounded-lg border border-sky-100/80 group/btn" title="Click to copy project code">
                                    <span><?php echo htmlspecialchars($p['project_code']); ?></span>
                                    <svg class="w-3 h-3 text-slate-400 group-hover/btn:text-[#0091ea] transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                </button>
                                <?php if (!empty($p['quote_number'])): ?>
                                    <a href="quotations.php?search=<?php echo urlencode($p['quote_number']); ?>" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-purple-50 text-purple-700 text-[10.5px] font-mono font-bold border border-purple-100 hover:bg-purple-100 transition-colors" title="View Linked Quotation">
                                        <svg class="w-2.5 h-2.5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                        <span><?php echo htmlspecialchars($p['quote_number']); ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="<?php echo $dateBadge['class']; ?> text-[10px] inline-flex items-center gap-1">
                                    <?php if (!empty($dateBadge['is_today'])): ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                    <?php endif; ?>
                                    <span><?php echo $dateBadge['text']; ?></span>
                                </span>
                                <span class="<?php echo $statusBadgeClass; ?> text-[10px] font-bold">
                                    <?php echo htmlspecialchars($instStatus); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Client & Site Info -->
                        <?php
                            $cleanClientName = preg_replace('/\s+/', ' ', trim($p['client_name'] ?? ''));
                            $cleanPhone = preg_replace('/\s+/', ' ', trim($p['client_phone'] ?? ''));
                            $cleanAddress = preg_replace('/\s+/', ' ', trim($p['site_address'] ?? ''));
                        ?>
                        <div class="py-3.5 space-y-2">
                            <!-- Client Full Name: Full width so long names have abundant space -->
                            <div class="min-w-0">
                                <h3 class="font-extrabold text-slate-900 text-sm sm:text-base tracking-tight leading-snug break-words" title="<?php echo htmlspecialchars($cleanClientName); ?>">
                                    <?php echo htmlspecialchars($cleanClientName); ?>
                                </h3>
                            </div>

                            <!-- Location & Quick Dial Bar: Address on left, Phone button on right -->
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div class="flex items-center gap-1.5 text-slate-500 min-w-0 flex-1 truncate" title="<?php echo htmlspecialchars($cleanAddress); ?>">
                                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    <span class="truncate"><?php echo htmlspecialchars($cleanAddress ?: 'Site address not specified'); ?></span>
                                </div>

                                <?php if (!empty($cleanPhone)): ?>
                                    <a href="tel:<?php echo htmlspecialchars($cleanPhone); ?>" class="shrink-0 h-7 px-2.5 rounded-lg bg-slate-100 hover:bg-emerald-50 hover:text-emerald-700 text-slate-700 text-xs font-bold transition-all border border-slate-200/80 inline-flex items-center gap-1.5 btn-press shadow-2xs" title="Call <?php echo htmlspecialchars($cleanPhone); ?>">
                                        <svg class="w-3 h-3 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                        <span class="font-mono text-[11px]"><?php echo htmlspecialchars($cleanPhone); ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <!-- Hardware Specs Inset -->
                            <div class="bg-slate-50 border border-slate-200/80 rounded-xl p-3 grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Capacity</span>
                                    <span class="font-black text-slate-900 font-mono text-sm tabular-nums"><?php echo number_format((float)$p['system_size_kwp'], 2); ?> kWp</span>
                                </div>
                                <div>
                                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Topology</span>
                                    <?php if (stripos($p['system_type'], 'hybrid') !== false): ?>
                                        <span class="craft-badge-amber text-[10px] font-bold">Hybrid</span>
                                    <?php elseif (stripos($p['system_type'], 'off-grid') !== false): ?>
                                        <span class="craft-badge-neutral text-[10px] font-bold">Off-Grid</span>
                                    <?php else: ?>
                                        <span class="craft-badge-blue text-[10px] font-bold">Grid-Tied</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($p['inverter_model'])): ?>
                                    <div class="col-span-2 pt-1.5 border-t border-slate-200/60 flex items-center justify-between text-[11px]">
                                        <span class="text-slate-600 font-medium truncate" title="<?php echo htmlspecialchars($p['inverter_model']); ?>">
                                            ⚡ <?php echo htmlspecialchars($p['inverter_model']); ?>
                                        </span>
                                        <?php if (!empty($p['panel_model'])): ?>
                                            <span class="text-slate-400 text-[10px] truncate max-w-[120px]" title="<?php echo htmlspecialchars($p['panel_model']); ?>">
                                                ☀️ <?php echo htmlspecialchars($p['panel_model']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- 7-Stage EPC Milestone Progress Bar -->
                        <div class="py-3 border-t border-slate-100 space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-black text-slate-900 font-mono">Stage <?php echo $stageNum; ?>/7</span>
                                    <span class="text-[10.5px] font-bold px-2 py-0.5 rounded-full border <?php echo $epcPhase['color']; ?>">
                                        <?php echo $epcPhase['phase']; ?>
                                    </span>
                                </div>
                                <span class="font-mono text-xs font-black text-emerald-700 tabular-nums"><?php echo $progressPct; ?>%</span>
                            </div>

                            <div class="text-xs font-semibold text-slate-800 truncate" title="<?php echo htmlspecialchars($stageName); ?>">
                                <?php echo htmlspecialchars($stageName); ?>
                            </div>

                            <!-- 7-Segment Progress Track -->
                            <div class="grid grid-cols-7 gap-1 pt-0.5">
                                <?php for ($s = 1; $s <= 7; $s++): ?>
                                    <div class="h-1.5 rounded-full transition-all <?php echo $s <= $stageNum ? 'bg-gradient-to-r from-[#0091ea] to-[#00c853]' : 'bg-slate-200/80'; ?>" title="Stage <?php echo $s; ?>"></div>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <!-- Crew & Warehouse BOM Section -->
                        <div class="py-3 border-t border-slate-100 flex items-center justify-between gap-3 text-xs">
                            <!-- Crew -->
                            <div class="flex items-center gap-2">
                                <?php if (!empty($crew)): ?>
                                    <div class="flex items-center -space-x-1.5 overflow-hidden">
                                        <?php foreach (array_slice($crew, 0, 3) as $c): ?>
                                            <div class="w-7 h-7 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-[10px] ring-2 ring-white shadow-2xs" title="<?php echo htmlspecialchars($c['name'] . ' (' . ($c['position'] ?? 'Technician') . ')'); ?>">
                                                <?php echo strtoupper(substr($c['name'], 0, 1)); ?>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if (count($crew) > 3): ?>
                                            <div class="w-7 h-7 rounded-full bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-[10px] ring-2 ring-white">
                                                +<?php echo count($crew) - 3; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <span class="text-[11px] font-bold text-slate-700 block"><?php echo count($crew); ?> Techs</span>
                                        <button type="button" onclick="openAssignCrewModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo date('M j, Y', strtotime($p['target_install_date'])); ?>', <?php echo htmlspecialchars(json_encode($crew)); ?>)" class="text-[10px] font-bold text-[#0091ea] hover:underline">
                                            Edit Crew
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div>
                                        <span class="craft-badge-rose text-[9.5px] font-bold block">No Crew</span>
                                        <button type="button" onclick="openAssignCrewModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo date('M j, Y', strtotime($p['target_install_date'])); ?>', [])" class="text-[10.5px] font-bold text-[#0091ea] hover:underline mt-0.5 inline-block">
                                            + Assign Crew
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Warehouse BOM -->
                            <div class="text-right">
                                <?php if ($materialsDeducted): ?>
                                    <span class="craft-badge-emerald text-[9.5px] font-bold">
                                        ✓ Stock Deducted
                                    </span>
                                <?php else: ?>
                                    <span class="craft-badge-amber text-[9.5px] font-bold">
                                        Pending Stock
                                    </span>
                                <?php endif; ?>
                                <div class="mt-0.5">
                                    <button type="button" onclick="openProjectBomModal('<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo htmlspecialchars(addslashes($p['bom_json'])); ?>', <?php echo $materialsDeducted ? 'true' : 'false'; ?>)" class="text-[10.5px] font-bold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1 hover:underline">
                                        <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                        <span>BOM (<?php echo count($bomItems); ?>)</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Financial Summary -->
                        <div class="py-2 px-3 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-between text-xs mt-1">
                            <div>
                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block">Contract Sum</span>
                                <span class="font-mono font-black text-slate-900 text-xs tabular-nums">₱<?php echo number_format((float)$p['contract_amount'], 2); ?></span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block">Balance</span>
                                <?php if ((float)$p['balance_amount'] <= 0): ?>
                                    <span class="craft-badge-emerald text-[9.5px] font-bold">Fully Paid</span>
                                <?php else: ?>
                                    <span class="font-mono font-bold text-amber-700 text-xs tabular-nums">₱<?php echo number_format((float)$p['balance_amount'], 2); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Bottom Action Toolbar -->
                    <div class="mt-4 pt-3.5 border-t border-slate-100 flex items-center justify-between gap-2">
                        <button type="button" onclick="openUpdateStageModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', <?php echo $stageNum; ?>, '<?php echo htmlspecialchars($instStatus); ?>')" class="flex-1 h-9 px-3.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-1.5 btn-press whitespace-nowrap">
                            <svg class="w-3.5 h-3.5 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <span>Update Progress</span>
                        </button>

                        <div class="flex items-center gap-1">
                            <button type="button" onclick="openAssignCrewModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo date('M j, Y', strtotime($p['target_install_date'])); ?>', <?php echo htmlspecialchars(json_encode($crew)); ?>)" class="w-9 h-9 text-slate-500 hover:text-[#0091ea] hover:bg-blue-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="Assign Crew">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            </button>
                            <button type="button" onclick="openContractForProject(<?php echo $p['id']; ?>)" class="w-9 h-9 text-slate-500 hover:text-[#0091ea] hover:bg-blue-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="View Legal Contract">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                            </button>
                            <a href="evidence.php?project_code=<?php echo urlencode($p['project_code']); ?>" class="w-9 h-9 text-slate-500 hover:text-emerald-600 hover:bg-emerald-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="Field Evidence">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            </a>
                            <a href="bookkeeping.php?project_id=<?php echo $p['id']; ?>" class="w-9 h-9 text-slate-500 hover:text-purple-600 hover:bg-purple-50 rounded-xl transition-all border border-slate-200 bg-white flex items-center justify-center btn-press shadow-2xs" title="Project Bookkeeping">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- No matching cards state -->
        <div id="projectNoMatchCards" class="hidden py-16 text-center text-slate-400">
            <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 border border-slate-200">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <h4 class="font-bold text-slate-800 text-sm">No matching projects found</h4>
            <p class="text-xs text-slate-400 mt-0.5">Try adjusting your search terms or filter selections.</p>
            <button type="button" onclick="clearProjectSearch()" class="mt-3 px-3.5 py-1.5 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press">
                Reset Filters
            </button>
        </div>

        <!-- ============================================== -->
        <!-- VIEW 2: HIGH-DENSITY SPREADSHEET TABLE         -->
        <!-- ============================================== -->
        <div id="projectsTableView" class="hidden overflow-x-auto scroll-smooth overscroll-x-contain" style="-webkit-overflow-scrolling: touch; touch-action: pan-x pan-y;">
            <table class="w-full text-left border-collapse min-w-[1020px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-[11px] uppercase tracking-wider border-b border-slate-200/90 font-bold select-none">
                        <th class="px-5 py-3.5">Project # &amp; Quote</th>
                        <th class="px-5 py-3.5">Client &amp; Location</th>
                        <th class="px-5 py-3.5">System Specs</th>
                        <th class="px-5 py-3.5">Installation Date</th>
                        <th class="px-5 py-3.5">Assigned Crew</th>
                        <th class="px-5 py-3.5">Stage Progress</th>
                        <th class="px-5 py-3.5">Materials / BOM</th>
                        <th class="px-5 py-3.5">Contract &amp; Balance</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="projectsTableBody" class="text-sm divide-y divide-slate-100">
                    <?php if (empty($projectsList)): ?>
                    <tr id="noProjectsRow">
                        <td colspan="9" class="px-6 py-16 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3.5 border border-slate-200">
                                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                </div>
                                <h4 class="font-bold text-slate-800 text-base">No active projects</h4>
                                <p class="text-xs text-slate-400 mt-1">Convert an accepted quotation to begin installation and schedule crew assignments.</p>
                                <a href="quotations.php" class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                    View Quotations
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($projectsList as $p): 
                        $crew = json_decode($p['assigned_crew_json'] ?? '[]', true) ?: [];
                        $materialsDeducted = (int)($p['materials_deducted'] ?? 0) === 1;
                        $stageNum = max(1, min(7, (int)($p['current_stage'] ?? 1)));
                        $progressPct = min(100, max(14, round(($stageNum / 7) * 100)));
                        $isCompleted = ($stageNum >= 7 && ($p['installation_status'] ?? '') === 'Completed') || ($p['status'] ?? '') === 'Completed';
                        $dateBadge = getInstallDateBadge($p['target_install_date'] ?? '');
                        $epcPhase = getEpcPhaseInfo($stageNum);
                        $bomItems = json_decode($p['bom_json'] ?? '[]', true) ?: [];
                        $stageName = !empty($p['stage_name']) ? $p['stage_name'] : 'Site Survey & Assessment';
                        $instStatus = !empty($p['installation_status']) ? $p['installation_status'] : 'In Progress';
                        $statusBadgeClass = match($instStatus) {
                            'Completed' => 'craft-badge-emerald',
                            'On Hold' => 'craft-badge-amber',
                            'Scheduled' => 'craft-badge-neutral',
                            default => 'craft-badge-blue'
                        };
                    ?>
                    <tr id="project-row-<?php echo $p['id']; ?>"
                        class="hover:bg-slate-50/70 transition-colors project-row" 
                        data-id="<?php echo $p['id']; ?>"
                        data-search="<?php echo htmlspecialchars(strtolower($p['project_code'] . ' ' . $p['client_name'] . ' ' . $p['site_address'] . ' ' . ($p['quote_number'] ?? '') . ' ' . ($p['client_phone'] ?? '') . ' ' . ($p['inverter_model'] ?? ''))); ?>"
                        data-stage="<?php echo $isCompleted ? 'completed' : 'active'; ?>"
                        data-has-crew="<?php echo !empty($crew) ? '1' : '0'; ?>"
                        data-materials="<?php echo $materialsDeducted ? '1' : '0'; ?>"
                        data-type="<?php echo htmlspecialchars($p['system_type'] ?? 'Grid-Tied'); ?>"
                        data-status="<?php echo htmlspecialchars($instStatus); ?>">
                        
                        <!-- 1. Project Reference & Linked Quote -->
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-1.5">
                                <button type="button" onclick="copyProjectCode('<?php echo htmlspecialchars($p['project_code']); ?>')" class="font-black text-[#0091ea] font-mono tracking-tight text-xs hover:underline flex items-center gap-1 group/btn" title="Click to copy project code">
                                    <span><?php echo htmlspecialchars($p['project_code']); ?></span>
                                    <svg class="w-3 h-3 text-slate-400 group-hover/btn:text-[#0091ea] transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                </button>
                            </div>
                            <?php if (!empty($p['quote_number'])): ?>
                                <a href="quotations.php?search=<?php echo urlencode($p['quote_number']); ?>" class="inline-flex items-center gap-1 text-[11px] text-purple-700 hover:text-purple-900 font-mono font-bold mt-1 hover:underline" title="View Quotation">
                                    <svg class="w-2.5 h-2.5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                    <span><?php echo htmlspecialchars($p['quote_number']); ?></span>
                                </a>
                            <?php endif; ?>
                            <div class="text-[10px] text-slate-400 font-medium mt-0.5">
                                Created <?php echo date('M j, Y', strtotime($p['created_at'])); ?>
                            </div>
                        </td>

                        <!-- 2. Client & Site Location -->
                        <?php
                            $cleanTableClient = preg_replace('/\s+/', ' ', trim($p['client_name'] ?? ''));
                            $cleanTablePhone = preg_replace('/\s+/', ' ', trim($p['client_phone'] ?? ''));
                            $cleanTableAddress = preg_replace('/\s+/', ' ', trim($p['site_address'] ?? ''));
                        ?>
                        <td class="px-5 py-4 max-w-[260px]">
                            <div class="font-extrabold text-slate-900 text-xs break-words leading-tight" title="<?php echo htmlspecialchars($cleanTableClient); ?>">
                                <?php echo htmlspecialchars($cleanTableClient); ?>
                            </div>
                            <?php if (!empty($cleanTablePhone)): ?>
                                <a href="tel:<?php echo htmlspecialchars($cleanTablePhone); ?>" class="text-[11px] font-mono text-slate-500 hover:text-slate-900 block mt-0.5">
                                    <?php echo htmlspecialchars($cleanTablePhone); ?>
                                </a>
                            <?php endif; ?>
                            <div class="text-[11px] text-slate-500 truncate max-w-[210px] flex items-center gap-1 mt-0.5" title="<?php echo htmlspecialchars($cleanTableAddress); ?>">
                                <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span><?php echo htmlspecialchars($cleanTableAddress ?: 'Site address not specified'); ?></span>
                            </div>
                        </td>

                        <!-- 3. PV Engineering & Hardware -->
                        <td class="px-5 py-4">
                            <div class="font-black text-slate-900 font-mono text-xs tabular-nums">
                                <?php echo number_format((float)$p['system_size_kwp'], 2); ?> kWp
                            </div>
                            <div class="mt-1">
                                <?php if (stripos($p['system_type'], 'hybrid') !== false): ?>
                                    <span class="craft-badge-amber text-[10px] font-bold">Hybrid</span>
                                <?php elseif (stripos($p['system_type'], 'off-grid') !== false): ?>
                                    <span class="craft-badge-neutral text-[10px] font-bold">Off-Grid</span>
                                <?php else: ?>
                                    <span class="craft-badge-blue text-[10px] font-bold">Grid-Tied</span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($p['inverter_model'])): ?>
                                <div class="text-[10px] text-slate-400 font-medium truncate max-w-[170px] mt-1" title="<?php echo htmlspecialchars($p['inverter_model']); ?>">
                                    ⚡ <?php echo htmlspecialchars($p['inverter_model']); ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- 4. Target Schedule & Calendar Hub -->
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-1.5 font-bold text-slate-900 text-xs font-mono">
                                <svg class="w-3.5 h-3.5 text-[#0091ea] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <span><?php echo date('M j, Y', strtotime($p['target_install_date'])); ?></span>
                            </div>
                            <div class="flex items-center gap-1.5 mt-1">
                                <span class="<?php echo $dateBadge['class']; ?> text-[10px]">
                                    <?php echo $dateBadge['text']; ?>
                                </span>
                            </div>
                        </td>

                        <!-- 5. Field Crew Deployment -->
                        <td class="px-5 py-4">
                            <?php if (!empty($crew)): ?>
                                <div class="flex items-center -space-x-1.5 overflow-hidden">
                                    <?php foreach (array_slice($crew, 0, 3) as $c): ?>
                                        <div class="w-7 h-7 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-[10px] ring-2 ring-white shadow-2xs" title="<?php echo htmlspecialchars($c['name'] . ' (' . ($c['position'] ?? 'Technician') . ')'); ?>">
                                            <?php echo strtoupper(substr($c['name'], 0, 1)); ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if (count($crew) > 3): ?>
                                        <div class="w-7 h-7 rounded-full bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-[10px] ring-2 ring-white">
                                            +<?php echo count($crew) - 3; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex items-center gap-1.5 mt-1">
                                    <span class="text-[10px] font-bold text-slate-500 font-mono">
                                        <?php echo count($crew); ?> Assigned
                                    </span>
                                    <button type="button" onclick="openAssignCrewModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo date('M j, Y', strtotime($p['target_install_date'])); ?>', <?php echo htmlspecialchars(json_encode($crew)); ?>)" class="text-[10px] font-bold text-[#0091ea] hover:underline">
                                        Edit
                                    </button>
                                </div>
                            <?php else: ?>
                                <div class="space-y-1">
                                    <span class="craft-badge-rose text-[10px] font-bold">
                                        No Crew
                                    </span>
                                    <button type="button" onclick="openAssignCrewModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo date('M j, Y', strtotime($p['target_install_date'])); ?>', [])" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#0091ea] hover:text-blue-700 hover:underline">
                                        <span>+ Assign</span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- 6. Milestone Progress -->
                        <td class="px-5 py-4">
                            <div class="flex items-center justify-between gap-1 mb-1">
                                <span class="font-black text-slate-900 text-xs font-mono">Stage <?php echo $stageNum; ?>/7</span>
                                <span class="<?php echo $statusBadgeClass; ?> text-[10px] font-bold"><?php echo htmlspecialchars($instStatus); ?></span>
                            </div>
                            <div class="text-[11px] font-medium text-slate-700 truncate max-w-[190px]" title="<?php echo htmlspecialchars($stageName); ?>">
                                <?php echo htmlspecialchars($stageName); ?>
                            </div>
                            <div class="mt-1.5 flex items-center gap-2">
                                <div class="flex-1 bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                    <div class="bg-gradient-to-r from-[#0091ea] to-[#00c853] h-full rounded-full transition-all" style="width: <?php echo $progressPct; ?>%"></div>
                                </div>
                                <span class="font-mono text-[10px] font-bold text-slate-500 shrink-0"><?php echo $progressPct; ?>%</span>
                            </div>
                        </td>

                        <!-- 7. Warehouse BOM Hardware Status -->
                        <td class="px-5 py-4">
                            <?php if ($materialsDeducted): ?>
                                <span class="craft-badge-emerald text-[10px] font-bold">
                                    <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    Stock Deducted
                                </span>
                            <?php else: ?>
                                <span class="craft-badge-amber text-[10px] font-bold">
                                    Pending Deduction
                                </span>
                            <?php endif; ?>
                            <div class="mt-1">
                                <button type="button" onclick="openProjectBomModal('<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo htmlspecialchars(addslashes($p['bom_json'])); ?>', <?php echo $materialsDeducted ? 'true' : 'false'; ?>)" class="text-[10px] font-bold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1 hover:underline">
                                    <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                    <span>View BOM (<?php echo count($bomItems); ?>)</span>
                                </button>
                            </div>
                        </td>

                        <!-- 8. Commercial & AR Balance -->
                        <td class="px-5 py-4">
                            <div class="font-black text-slate-900 font-mono text-xs tabular-nums">
                                ₱<?php echo number_format((float)$p['contract_amount'], 2); ?>
                            </div>
                            <div class="mt-1">
                                <?php if ((float)$p['balance_amount'] <= 0): ?>
                                    <span class="craft-badge-emerald text-[10px] font-bold">
                                        Fully Paid
                                    </span>
                                <?php else: ?>
                                    <span class="craft-badge-amber text-[10px] font-mono font-bold">
                                        Bal: ₱<?php echo number_format((float)$p['balance_amount'], 2); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- 9. Actions -->
                        <td class="px-5 py-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <!-- Track & Update Milestone Progress Trigger -->
                                <button type="button" onclick="openUpdateStageModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', <?php echo $stageNum; ?>, '<?php echo htmlspecialchars($instStatus); ?>')" class="h-8 px-2.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200/90 font-bold text-xs inline-flex items-center gap-1 transition-all shadow-2xs btn-press" title="Update Milestone Progress">
                                    <svg class="w-3.5 h-3.5 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    <span>Progress</span>
                                </button>

                                <!-- Assign Crew Modal Trigger -->
                                <button type="button" onclick="openAssignCrewModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($p['client_name'])); ?>', '<?php echo date('M j, Y', strtotime($p['target_install_date'])); ?>', <?php echo htmlspecialchars(json_encode($crew)); ?>)" class="w-8 h-8 rounded-lg text-slate-500 hover:text-[#0091ea] hover:bg-blue-50 border border-slate-200/80 bg-white flex items-center justify-center transition-all shadow-2xs btn-press" title="Assign Crew">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                </button>

                                <!-- Legal Contract Link -->
                                <button type="button" onclick="openContractForProject(<?php echo $p['id']; ?>)" class="w-8 h-8 rounded-lg text-slate-500 hover:text-[#0091ea] hover:bg-blue-50 border border-slate-200/80 bg-white flex items-center justify-center transition-all shadow-2xs btn-press" title="Legal Contract">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                </button>

                                <!-- Field Evidence Link -->
                                <a href="evidence.php?project_code=<?php echo urlencode($p['project_code']); ?>" class="w-8 h-8 rounded-lg text-slate-500 hover:text-emerald-600 hover:bg-emerald-50 border border-slate-200/80 bg-white flex items-center justify-center transition-all shadow-2xs btn-press" title="Field Evidence">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </a>

                                <!-- Project Bookkeeping Link -->
                                <a href="bookkeeping.php?project_id=<?php echo $p['id']; ?>" class="w-8 h-8 rounded-lg text-slate-500 hover:text-purple-600 hover:bg-purple-50 border border-slate-200/80 bg-white flex items-center justify-center transition-all shadow-2xs btn-press" title="Project Bookkeeping">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Projects Pagination Bar (Sticky on Mobile, Static on Desktop) -->
        <div id="projectPaginationBar" class="px-4 py-3 sm:px-6 sm:py-4 border-t border-slate-200/80 bg-white/95 sm:bg-slate-50/50 backdrop-blur-md sticky bottom-0 z-10 sm:static rounded-b-2xl shadow-[0_-4px_16px_rgba(0,0,0,0.06)] sm:shadow-none flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-4 select-none">
            <div class="text-xs text-slate-500 font-medium text-center sm:text-left w-full sm:w-auto">
                Showing <span id="projectPagStart" class="font-bold text-slate-800 font-mono tabular-nums">0</span> to <span id="projectPagEnd" class="font-bold text-slate-800 font-mono tabular-nums">0</span> of <span id="projectPagTotal" class="font-bold text-slate-800 font-mono tabular-nums">0</span> projects
            </div>
            <div class="flex items-center justify-between sm:justify-end gap-1.5 w-full sm:w-auto">
                <button id="projectPagPrevBtn" onclick="changeProjectPage(-1)" class="h-9 px-3.5 sm:h-8 sm:px-3 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    &larr; Prev
                </button>
                <div id="projectPagNumbers" class="flex items-center gap-1"></div>
                <button id="projectPagNextBtn" onclick="changeProjectPage(1)" class="h-9 px-3.5 sm:h-8 sm:px-3 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    Next &rarr;
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: ASSIGN / REASSIGN CREW                  -->
<!-- ============================================== -->
<div id="assignCrewModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-md max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl" id="assignCrewCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-start bg-slate-50/70 shrink-0" style="flex-shrink: 0;">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block font-mono">Crew Assignment</span>
                        <h3 class="text-base font-black text-slate-900 tracking-tight">Assign Crew</h3>
                    </div>
                </div>
            </div>
            
            <button type="button" onclick="closeAssignCrewModal()" class="text-slate-400 hover:text-slate-700 p-2 rounded-xl transition-colors hover:bg-slate-100 btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="assignCrewForm" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <input type="hidden" name="action" value="assign_crew">
            <input type="hidden" name="project_id" id="assignProjectId" value="">

            <!-- Scrollable Body -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <!-- Recessed Project Inset Summary -->
                <div class="layer-inset p-3.5 rounded-2xl grid grid-cols-2 gap-2 text-xs border border-slate-200/80">
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Project Code</span>
                        <span id="assignProjectCode" class="font-bold text-[#0091ea] font-mono text-xs">PRJ-000</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Target Schedule</span>
                        <span id="assignProjectDate" class="font-bold text-slate-800 text-xs">M j, Y</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Client</span>
                        <span id="assignProjectClient" class="font-extrabold text-slate-900 break-words block text-xs leading-snug">Client Name</span>
                    </div>
                </div>

                <!-- Technician Roster Multi-Select -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Select Technicians
                    </label>
                    <div class="max-h-52 overflow-y-auto p-2 bg-slate-50 border border-slate-200 rounded-2xl space-y-1.5 custom-scrollbar">
                        <?php foreach ($crewUsers as $cu): 
                            $fName = trim(($cu['first_name'] ?? '') . ' ' . ($cu['last_name'] ?? ''));
                            if (empty($fName)) $fName = $cu['username'];
                        ?>
                            <label class="flex items-center justify-between p-2.5 rounded-xl bg-white hover:bg-slate-50 transition-colors cursor-pointer border border-slate-200/80 text-xs">
                                <div class="flex items-center gap-3">
                                    <input type="checkbox" name="crew_ids[]" value="<?php echo $cu['id']; ?>" class="crew-checkbox rounded text-[#0091ea] focus:ring-[#0091ea] w-4 h-4">
                                    <div>
                                        <span class="font-bold text-slate-800 block"><?php echo htmlspecialchars($fName); ?></span>
                                        <span class="text-[10px] text-slate-400"><?php echo htmlspecialchars($cu['position'] ?? 'Technician'); ?> &bull; <?php echo htmlspecialchars($cu['role']); ?></span>
                                    </div>
                                </div>
                                <span class="craft-badge-emerald text-[9px] font-bold">Available</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <p class="text-[11px] text-slate-400 leading-relaxed">
                    Assigned technicians will see this project on their dashboard and schedule.
                </p>
            </div>

            <!-- Modal Footer (shrink-0) -->
            <div class="px-7 sm:px-8 py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeAssignCrewModal()" class="h-10 btn-action-secondary rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs transition-colors btn-press shadow-2xs inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Cancel
                </button>
                <button type="submit" id="saveCrewBtn" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Assignment</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: PROJECT BOM HARDWARE INSPECTOR          -->
<!-- ============================================== -->
<div id="projectBomModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl" id="projectBomCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-start bg-slate-50/70 shrink-0" style="flex-shrink: 0;">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block font-mono">Materials List</span>
                        <h3 class="text-base font-black text-slate-900 tracking-tight">Bill of Materials (BOM)</h3>
                    </div>
                </div>
            </div>
            
            <button type="button" onclick="closeProjectBomModal()" class="text-slate-400 hover:text-slate-700 p-2 rounded-xl transition-colors hover:bg-slate-100 btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Scrollable Body -->
        <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Project Inset Overview -->
            <div class="layer-inset p-3.5 rounded-2xl grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs border border-slate-200/80">
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Project Code</span>
                    <span id="bomProjectCode" class="font-bold text-[#0091ea] font-mono text-xs">PRJ-000</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Stock Status</span>
                    <span id="bomStockStatus" class="font-bold text-slate-800 text-xs">Stock Deducted</span>
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Client</span>
                    <span id="bomClientName" class="font-extrabold text-slate-900 break-words block text-xs leading-snug">Client Name</span>
                </div>
            </div>

            <!-- Materials Table -->
            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-200/90 overflow-x-auto">
                <table class="w-full text-left text-xs min-w-[500px]">
                    <thead>
                        <tr class="text-slate-400 uppercase text-[10px] font-bold border-b border-slate-200/70 pb-2">
                            <th class="pb-2">Item Description</th>
                            <th class="pb-2 w-28 font-mono">Barcode / SKU</th>
                            <th class="pb-2 w-16 text-center">Qty</th>
                            <th class="pb-2 w-24 text-right">Unit Cost</th>
                            <th class="pb-2 w-28 text-right">Total (₱)</th>
                        </tr>
                    </thead>
                    <tbody id="projectBomTableBody" class="divide-y divide-slate-200/60 font-medium">
                        <!-- Populated by JS -->
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-200 font-bold text-slate-800">
                            <td colspan="4" class="pt-2 text-right text-[11px] uppercase tracking-wider text-slate-500">Total BOM Cost:</td>
                            <td id="bomTotalCost" class="pt-2 text-right font-mono font-black text-slate-900 text-xs">₱0.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-7 sm:px-8 py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex items-center justify-end shrink-0">
            <button type="button" onclick="closeProjectBomModal()" class="h-10 btn-action-secondary rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs transition-colors btn-press shadow-2xs inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                Close
            </button>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: UPDATE PROJECT MILESTONE PROGRESS       -->
<!-- ============================================== -->
<div id="updateStageModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl" id="updateStageCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-start bg-slate-50/70 shrink-0" style="flex-shrink: 0;">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block font-mono">Project Milestone</span>
                        <h3 class="text-base font-black text-slate-900 tracking-tight">Update Project Progress</h3>
                    </div>
                </div>
            </div>
            
            <button type="button" onclick="closeUpdateStageModal()" class="text-slate-400 hover:text-slate-700 p-2 rounded-xl transition-colors hover:bg-slate-100 btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="updateStageForm" onsubmit="handleUpdateStageSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <input type="hidden" name="action" value="update_project_stage">
            <input type="hidden" name="project_id" id="stageProjectId" value="">

            <!-- Scrollable Body -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <!-- Recessed Project Inset Summary -->
                <div class="layer-inset p-3.5 rounded-2xl grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs border border-slate-200/80">
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Project Code</span>
                        <span id="stageProjectCode" class="font-bold text-[#0091ea] font-mono text-xs">PRJ-000</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Client</span>
                        <span id="stageClientName" class="font-extrabold text-slate-900 break-words block text-xs leading-snug">Client Name</span>
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Current Stage</span>
                        <span id="stageCurrentBadge" class="font-bold text-emerald-700 text-xs">Stage 1 (14%)</span>
                    </div>
                </div>

                <!-- Milestone Stages Selection -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold text-slate-700">
                            Select Stage (1 – 7)
                        </label>
                        <button type="button" onclick="advanceNextStage()" class="text-[11px] font-bold text-[#0091ea] hover:underline flex items-center gap-1">
                            <span>Advance Stage &rarr;</span>
                        </button>
                    </div>

                    <div class="space-y-2 max-h-60 overflow-y-auto p-1 custom-scrollbar" id="milestoneStagesList">
                        <!-- Stage 1 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="1" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 1: Site Survey &amp; Assessment</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">14%</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Roof assessment, irradiance analysis, and service panel check.</p>
                            </div>
                        </label>

                        <!-- Stage 2 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="2" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 2: Materials Dispatched</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">28%</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Panels, mounting rails, inverter, and wiring dispatched from warehouse.</p>
                            </div>
                        </label>

                        <!-- Stage 3 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="3" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 3: Mounting &amp; Racking</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">43%</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Roof anchoring, waterproofing flashings, rails, and grounding installed.</p>
                            </div>
                        </label>

                        <!-- Stage 4 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="4" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 4: Panels &amp; DC Wiring</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">57%</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Solar panels mounted, MC4 connections secured, and DC strings routed.</p>
                            </div>
                        </label>

                        <!-- Stage 5 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="5" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 5: Inverter &amp; Battery Setup</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">71%</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Inverter installation, AC/DC combiner, disconnects, and battery storage connected.</p>
                            </div>
                        </label>

                        <!-- Stage 6 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="6" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 6: Testing &amp; Commissioning</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">86%</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Voltage/current verification, insulation testing, and initial energization.</p>
                            </div>
                        </label>

                        <!-- Stage 7 -->
                        <label class="milestone-option flex items-start gap-3 p-3 rounded-2xl border border-slate-200/90 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="7" onchange="highlightSelectedStage(this)" class="mt-1 text-[#0091ea] focus:ring-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 7: Handover &amp; Net-Metering</span>
                                    <span class="font-mono text-[10px] font-bold text-emerald-600 font-black">100% Complete</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">Net-metering application, app monitoring setup, warranty, and client sign-off.</p>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Installation Status & Work Log -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Installation Status
                        </label>
                        <select name="installation_status" id="stageInstallStatus" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                            <option value="Scheduled">Scheduled</option>
                            <option value="In Progress">In Progress</option>
                            <option value="On Hold">On Hold</option>
                            <option value="Completed">Completed</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Notes / Remarks
                        </label>
                        <input type="text" name="remarks" id="stageRemarks" placeholder="e.g. Wiring verified, initial testing passed" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                    </div>
                </div>

                <!-- Milestone Audit History (Collapsible / Feed) -->
                <div class="pt-2">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono">Progress History</span>
                        <span id="timelineCountBadge" class="text-[10px] font-bold text-slate-500">0 records</span>
                    </div>
                    <div id="stageTimelineContainer" class="max-h-36 overflow-y-auto space-y-1.5 p-2 bg-slate-50 rounded-2xl border border-slate-200/80 text-xs custom-scrollbar">
                        <p class="text-slate-400 text-center py-2 text-[11px]">Loading history...</p>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <!-- Grounded Modal Footer -->
            <div class="px-7 sm:px-8 py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex items-center justify-end gap-3 shrink-0">
                <button type="button" onclick="closeUpdateStageModal()" class="h-10 btn-action-secondary bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Cancel
                </button>
                <button type="submit" id="saveStageBtn" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Progress</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // ==========================================
    // 1. VIEW MODE CONTROLLER (CARDS vs TABLE)
    // ==========================================
    let currentProjectViewMode = 'cards';

    function setProjectViewMode(mode) {
        currentProjectViewMode = mode;
        try {
            localStorage.setItem('ananeo_projects_view_mode', mode);
        } catch(e) {}

        const gridEl = document.getElementById('projectsGridView');
        const tableEl = document.getElementById('projectsTableView');
        const cardsBtn = document.getElementById('projectModeCardsBtn');
        const tableBtn = document.getElementById('projectModeTableBtn');

        if (mode === 'cards') {
            if (gridEl) gridEl.classList.remove('hidden');
            if (tableEl) tableEl.classList.add('hidden');
            if (cardsBtn) {
                cardsBtn.classList.add('bg-white', 'text-slate-900', 'shadow-xs');
                cardsBtn.classList.remove('text-slate-500');
            }
            if (tableBtn) {
                tableBtn.classList.remove('bg-white', 'text-slate-900', 'shadow-xs');
                tableBtn.classList.add('text-slate-500');
            }
        } else {
            if (gridEl) gridEl.classList.add('hidden');
            if (tableEl) tableEl.classList.remove('hidden');
            if (tableBtn) {
                tableBtn.classList.add('bg-white', 'text-slate-900', 'shadow-xs');
                tableBtn.classList.remove('text-slate-500');
            }
            if (cardsBtn) {
                cardsBtn.classList.remove('bg-white', 'text-slate-900', 'shadow-xs');
                cardsBtn.classList.add('text-slate-500');
            }
        }
    }

    // ==========================================
    // 2. FILTERING & PAGINATION ENGINE
    // ==========================================
    let projectCurrentPage = 1;
    const projectRowsPerPage = 9; // 9 cards = clean 3x3 grid on desktop
    let activeProjectFilter = 'all';

    function setProjectFilterTab(filter, btnEl) {
        activeProjectFilter = filter;
        document.querySelectorAll('.project-filter-btn').forEach(btn => {
            btn.classList.remove('bg-slate-900', 'text-white', 'shadow-xs');
            btn.classList.add('text-slate-600', 'hover:text-slate-900', 'hover:bg-slate-100');
            const counter = btn.querySelector('span:last-child');
            if (counter && !counter.classList.contains('bg-rose-100')) {
                counter.classList.remove('bg-white/20', 'text-white');
                counter.classList.add('bg-slate-100', 'text-slate-600');
            }
        });
        if (btnEl) {
            btnEl.classList.remove('text-slate-600', 'hover:text-slate-900', 'hover:bg-slate-100');
            btnEl.classList.add('bg-slate-900', 'text-white', 'shadow-xs');
            const counter = btnEl.querySelector('span:last-child');
            if (counter) {
                counter.classList.remove('bg-slate-100', 'text-slate-600', 'bg-blue-100', 'text-blue-700', 'bg-purple-100', 'text-purple-700');
                counter.classList.add('bg-white/20', 'text-white');
            }
        }
        applyProjectFilters(true);
    }

    function changeProjectPage(direction) {
        projectCurrentPage += direction;
        applyProjectFilters(false);
        const deck = document.getElementById('projectsRegistryDeck');
        if (deck) {
            deck.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function renderProjectPagination(totalPages) {
        const container = document.getElementById('projectPagNumbers');
        if (!container) return;
        container.innerHTML = '';
        if (totalPages <= 1) return;

        let startPage = Math.max(1, projectCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = i;
            btn.className = `w-9 h-9 sm:w-8 sm:h-8 rounded-lg font-bold text-xs transition-all inline-flex items-center justify-center btn-press ${
                i === projectCurrentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs ring-2 ring-[#0091ea]/30' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => {
                projectCurrentPage = i;
                applyProjectFilters(false);
                const deck = document.getElementById('projectsRegistryDeck');
                if (deck) {
                    deck.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            };
            container.appendChild(btn);
        }
    }

    function clearProjectSearch() {
        const input = document.getElementById('projectSearchInput');
        if (input) input.value = '';
        const typeFilter = document.getElementById('projectTypeFilter');
        if (typeFilter) typeFilter.value = 'all';
        const statusFilter = document.getElementById('projectStatusFilter');
        if (statusFilter) statusFilter.value = 'all';
        applyProjectFilters(true);
        if (input) input.focus();
    }

    function applyProjectFilters(resetPage = true) {
        if (resetPage) projectCurrentPage = 1;

        const val = (document.getElementById('projectSearchInput')?.value || '').toLowerCase().trim();
        const typeFilter = (document.getElementById('projectTypeFilter')?.value || 'all');
        const statusFilter = (document.getElementById('projectStatusFilter')?.value || 'all');

        const allCards = Array.from(document.querySelectorAll('#projectsGridView .project-card'));
        const allRows = Array.from(document.querySelectorAll('#projectsTableBody .project-row'));

        const matchingIds = [];

        allCards.forEach(card => {
            const id = card.getAttribute('data-id');
            const searchStr = card.getAttribute('data-search') || '';
            const stage = card.getAttribute('data-stage') || '';
            const hasCrew = card.getAttribute('data-has-crew') === '1';
            const sysType = card.getAttribute('data-type') || '';
            const instStatus = card.getAttribute('data-status') || '';

            const matchQuery = val === '' || searchStr.includes(val);
            
            let matchTab = true;
            if (activeProjectFilter === 'active') {
                matchTab = (stage === 'active');
            } else if (activeProjectFilter === 'completed') {
                matchTab = (stage === 'completed');
            } else if (activeProjectFilter === 'unassigned') {
                matchTab = !hasCrew;
            }

            let matchType = true;
            if (typeFilter !== 'all') {
                matchType = sysType.toLowerCase().includes(typeFilter.toLowerCase());
            }

            let matchStatus = true;
            if (statusFilter !== 'all') {
                matchStatus = (instStatus.toLowerCase() === statusFilter.toLowerCase());
            }

            if (matchQuery && matchTab && matchType && matchStatus) {
                matchingIds.push(id);
            }
        });

        const totalEntries = matchingIds.length;
        const totalPages = Math.ceil(totalEntries / projectRowsPerPage);
        if (projectCurrentPage > totalPages && totalPages > 0) projectCurrentPage = totalPages;
        if (projectCurrentPage < 1) projectCurrentPage = 1;

        const startIndex = (projectCurrentPage - 1) * projectRowsPerPage;
        const endIndex = Math.min(startIndex + projectRowsPerPage, totalEntries);
        const visibleIds = matchingIds.slice(startIndex, endIndex);

        // Toggle Grid Cards
        allCards.forEach(card => {
            const id = card.getAttribute('data-id');
            card.style.display = visibleIds.includes(id) ? '' : 'none';
        });

        // Toggle Table Rows
        allRows.forEach(row => {
            const id = row.getAttribute('data-id');
            row.style.display = visibleIds.includes(id) ? '' : 'none';
        });

        // Toggle Empty / No Match States
        const noMatchCards = document.getElementById('projectNoMatchCards');
        if (noMatchCards) {
            noMatchCards.classList.toggle('hidden', totalEntries > 0 || allCards.length === 0);
        }

        let noMatchRow = document.getElementById('projectNoMatchRow');
        if (allRows.length > 0 && totalEntries === 0) {
            if (!noMatchRow) {
                const tr = document.createElement('tr');
                tr.id = 'projectNoMatchRow';
                tr.innerHTML = `<td colspan="9" class="px-6 py-12 text-center text-slate-400 text-xs font-semibold">No projects match your filter or search criteria.</td>`;
                document.getElementById('projectsTableBody').appendChild(tr);
            } else {
                noMatchRow.style.display = '';
            }
        } else if (noMatchRow) {
            noMatchRow.style.display = 'none';
        }

        // Update Visible Counters
        const visibleCountEl = document.getElementById('projectVisibleCount');
        if (visibleCountEl) visibleCountEl.textContent = totalEntries;

        const clearBtn = document.getElementById('projectSearchClearBtn');
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !val && typeFilter === 'all' && statusFilter === 'all');
        }

        // Update Bottom Pagination Info
        const pagBar = document.getElementById('projectPaginationBar');
        if (pagBar) {
            pagBar.classList.toggle('hidden', totalEntries === 0);
            const startEl = document.getElementById('projectPagStart');
            const endEl = document.getElementById('projectPagEnd');
            const totalEl = document.getElementById('projectPagTotal');
            if (startEl) startEl.textContent = totalEntries === 0 ? 0 : startIndex + 1;
            if (endEl) endEl.textContent = endIndex;
            if (totalEl) totalEl.textContent = totalEntries;

            const prevBtn = document.getElementById('projectPagPrevBtn');
            const nextBtn = document.getElementById('projectPagNextBtn');
            if (prevBtn) prevBtn.disabled = (projectCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (projectCurrentPage === totalPages || totalPages === 0);

            renderProjectPagination(totalPages);
        }

        // Update Mobile Upper Quick Pager
        const mobBar = document.getElementById('projectMobileTopPagination');
        if (mobBar) {
            mobBar.classList.toggle('hidden', totalEntries === 0);
            const mobCur = document.getElementById('projectMobileCurPage');
            const mobTot = document.getElementById('projectMobileTotalPages');
            const mobCount = document.getElementById('projectMobileTotalCount');
            const mobPrev = document.getElementById('projectMobilePrevBtn');
            const mobNext = document.getElementById('projectMobileNextBtn');
            if (mobCur) mobCur.textContent = totalPages === 0 ? 0 : projectCurrentPage;
            if (mobTot) mobTot.textContent = Math.max(1, totalPages);
            if (mobCount) mobCount.textContent = totalEntries;
            if (mobPrev) mobPrev.disabled = (projectCurrentPage === 1 || totalPages === 0);
            if (mobNext) mobNext.disabled = (projectCurrentPage === totalPages || totalPages === 0);
        }
    }

    // ==========================================
    // 3. CLIPBOARD & KEYBOARD SHORTCUTS
    // ==========================================
    function copyProjectCode(code) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(() => {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: `Copied ${code} to clipboard` });
                }
            }).catch(() => fallbackCopy(code));
        } else {
            fallbackCopy(code);
        }
    }

    function fallbackCopy(text) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        if (typeof Toast !== 'undefined') {
            Toast.fire({ icon: 'success', title: `Copied ${text} to clipboard` });
        }
    }

    // ==========================================
    // 3. ASSIGN CREW MODAL
    // ==========================================
    function openAssignCrewModal(projectId, projectCode, clientName, installDate, assignedCrew) {
        document.getElementById('assignProjectId').value = projectId;
        document.getElementById('assignProjectCode').textContent = projectCode;
        document.getElementById('assignProjectClient').textContent = clientName || 'Client';
        document.getElementById('assignProjectDate').textContent = installDate || 'TBD';

        const assignedIds = (assignedCrew || []).map(c => c.user_id);
        document.querySelectorAll('.crew-checkbox').forEach(cb => {
            cb.checked = assignedIds.includes(parseInt(cb.value));
        });

        const modal = document.getElementById('assignCrewModal');
        const card = document.getElementById('assignCrewCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeAssignCrewModal() {
        const modal = document.getElementById('assignCrewModal');
        const card = document.getElementById('assignCrewCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    document.getElementById('assignCrewForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('saveCrewBtn');
        const originalText = btn.innerHTML;
        btn.innerHTML = 'Saving...';
        btn.disabled = true;

        const formData = new FormData(this);

        fetch('api/manage_project_flow.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeAssignCrewModal();
                Toast.fire({ icon: 'success', title: data.message });
                setTimeout(() => window.location.reload(), 900);
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to assign crew' });
            }
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    });

    // ==========================================
    // 4. PROJECT BOM HARDWARE INSPECTOR MODAL
    // ==========================================
    function openProjectBomModal(projectCode, clientName, bomJsonStr, materialsDeducted) {
        document.getElementById('bomProjectCode').textContent = projectCode;
        document.getElementById('bomClientName').textContent = clientName || 'Client';
        
        const statusEl = document.getElementById('bomStockStatus');
        if (materialsDeducted) {
            statusEl.innerHTML = '<span class="text-emerald-700 font-bold">✓ Deducted from stock</span>';
        } else {
            statusEl.innerHTML = '<span class="text-amber-600 font-bold">Pending deduction</span>';
        }

        let bom = [];
        try {
            bom = typeof bomJsonStr === 'object' ? bomJsonStr : JSON.parse(bomJsonStr || '[]');
        } catch(e) {
            bom = [];
        }

        const tbody = document.getElementById('projectBomTableBody');
        tbody.innerHTML = '';
        let totalCost = 0;

        if (bom.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" class="py-6 text-center text-slate-400 italic">No materials configured for this project.</td></tr>`;
        } else {
            bom.forEach(item => {
                const qty = parseInt(item.quantity) || 1;
                const unitCost = parseFloat(item.unit_cost) || 0;
                const rowTotal = qty * unitCost;
                totalCost += rowTotal;

                const tr = document.createElement('tr');
                tr.className = 'py-2';
                tr.innerHTML = `
                    <td class="py-2 text-slate-900 font-bold text-xs">${escapeHtml(item.item_name || 'Item')}</td>
                    <td class="py-2 text-slate-500 font-mono text-[11px]">${escapeHtml(item.barcode || '—')}</td>
                    <td class="py-2 text-center font-bold text-slate-800 text-xs">${qty}</td>
                    <td class="py-2 text-right font-mono text-slate-600 text-xs">₱${unitCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="py-2 text-right font-mono font-bold text-slate-900 text-xs">₱${rowTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        document.getElementById('bomTotalCost').textContent = `₱${totalCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

        const modal = document.getElementById('projectBomModal');
        const card = document.getElementById('projectBomCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeProjectBomModal() {
        const modal = document.getElementById('projectBomModal');
        const card = document.getElementById('projectBomCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ==========================================
    // 5. INITIALIZATION & KEYBOARD LISTENERS
    // ==========================================
    document.addEventListener('DOMContentLoaded', function() {
        const pSearch = document.getElementById('projectSearchInput');
        if (pSearch) {
            pSearch.addEventListener('input', () => applyProjectFilters(true));
        }

        // Initialize View Mode (Grid vs Table)
        try {
            const savedMode = localStorage.getItem('ananeo_projects_view_mode');
            if (savedMode === 'table' || savedMode === 'cards') {
                setProjectViewMode(savedMode);
            } else if (window.innerWidth < 768) {
                setProjectViewMode('cards');
            } else {
                setProjectViewMode('cards');
            }
        } catch(e) {
            setProjectViewMode('cards');
        }

        // Keyboard Shortcut: '/' to focus search, 'Escape' to clear
        document.addEventListener('keydown', function(e) {
            if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                e.preventDefault();
                const pSearch = document.getElementById('projectSearchInput');
                if (pSearch) {
                    pSearch.focus();
                    pSearch.select();
                }
            } else if (e.key === 'Escape') {
                const pSearch = document.getElementById('projectSearchInput');
                if (pSearch && document.activeElement === pSearch) {
                    clearProjectSearch();
                    pSearch.blur();
                }
            }
        });

        applyProjectFilters(true);
    });

    async function openContractForProject(projectId) {
        try {
            const formData = new FormData();
            formData.append('action', 'create_from_project');
            formData.append('project_id', projectId);

            const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.success && data.contract_id) {
                window.location.href = `print_contract.php?id=${data.contract_id}`;
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Contract Error', message: data.message || 'Could not load contract.' });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message || 'Error opening contract.' });
                }
            }
        } catch(e) {
            console.error(e);
        }
    }

    // ==========================================
    // 6. MILESTONE PROGRESS TRACKING & UPDATES
    // ==========================================
    function openUpdateStageModal(projectId, projectCode, clientName, currentStage, installStatus) {
        document.getElementById('stageProjectId').value = projectId;
        document.getElementById('stageProjectCode').textContent = projectCode;
        document.getElementById('stageClientName').textContent = clientName || 'Client';
        
        const stageNum = parseInt(currentStage) || 1;
        const pct = Math.min(100, Math.round((stageNum / 7) * 100));
        document.getElementById('stageCurrentBadge').textContent = `Stage ${stageNum} (${pct}%)`;

        // Select radio
        const radios = document.querySelectorAll('#updateStageModal input[name="current_stage"]');
        radios.forEach(r => {
            r.checked = (parseInt(r.value) === stageNum);
            highlightSelectedStage(r);
        });

        const statusSelect = document.getElementById('stageInstallStatus');
        if (statusSelect) {
            statusSelect.value = installStatus || (stageNum === 7 ? 'Completed' : 'In Progress');
        }

        document.getElementById('stageRemarks').value = '';

        // Fetch timeline history
        loadProjectTimeline(projectId);

        const modal = document.getElementById('updateStageModal');
        const card = document.getElementById('updateStageCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function highlightSelectedStage(radio) {
        const allOptions = document.querySelectorAll('#updateStageModal .milestone-option');
        allOptions.forEach(opt => {
            const r = opt.querySelector('input[type="radio"]');
            if (r && r.checked) {
                opt.classList.add('border-[#0091ea]', 'bg-blue-50/40', 'ring-1', 'ring-[#0091ea]/30');
            } else {
                opt.classList.remove('border-[#0091ea]', 'bg-blue-50/40', 'ring-1', 'ring-[#0091ea]/30');
            }
        });
    }

    function advanceNextStage() {
        const radios = document.querySelectorAll('#updateStageModal input[name="current_stage"]');
        let currentVal = 1;
        radios.forEach(r => { if (r.checked) currentVal = parseInt(r.value); });
        const nextVal = Math.min(7, currentVal + 1);
        radios.forEach(r => {
            r.checked = (parseInt(r.value) === nextVal);
            highlightSelectedStage(r);
        });
        if (nextVal === 7) {
            document.getElementById('stageInstallStatus').value = 'Completed';
        } else {
            document.getElementById('stageInstallStatus').value = 'In Progress';
        }
    }

    async function loadProjectTimeline(projectId) {
        const container = document.getElementById('stageTimelineContainer');
        const countBadge = document.getElementById('timelineCountBadge');
        container.innerHTML = '<p class="text-slate-400 text-center py-2 text-[11px]">Loading history...</p>';

        try {
            const res = await fetch(`api/manage_project_flow.php?action=get_project_timeline&project_id=${projectId}`);
            const data = await res.json();
            if (data.success && data.timeline && data.timeline.length > 0) {
                countBadge.textContent = `${data.timeline.length} records`;
                container.innerHTML = '';
                data.timeline.forEach(t => {
                    const item = document.createElement('div');
                    item.className = 'p-2.5 rounded-xl bg-white border border-slate-200/80 text-[11px]';
                    item.innerHTML = `
                        <div class="flex items-center justify-between font-bold text-slate-800">
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                <span>Stage ${t.to_stage}: ${escapeHtml(t.stage_name)}</span>
                            </span>
                            <span class="text-[10px] text-slate-400 font-mono">${escapeHtml(t.created_at || '')}</span>
                        </div>
                        <div class="text-slate-600 mt-1 text-[11px] leading-relaxed">
                            ${escapeHtml(t.remarks || 'No notes recorded.')}
                        </div>
                        <div class="mt-1 text-[10px] text-slate-400 font-mono flex items-center justify-between border-t border-slate-100 pt-1">
                            <span>Logged by: <strong class="text-slate-700">${escapeHtml(t.updated_by || 'System')}</strong></span>
                            <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-bold">${escapeHtml(t.team_badge || 'Crew')}</span>
                        </div>
                    `;
                    container.appendChild(item);
                });
            } else {
                countBadge.textContent = '0 records';
                container.innerHTML = '<p class="text-slate-400 text-center py-2 text-[11px] italic">No milestone updates recorded yet.</p>';
            }
        } catch (e) {
            container.innerHTML = '<p class="text-rose-400 text-center py-2 text-[11px]">Unable to load history.</p>';
        }
    }

    function closeUpdateStageModal() {
        const modal = document.getElementById('updateStageModal');
        const card = document.getElementById('updateStageCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    async function handleUpdateStageSubmit(e) {
        e.preventDefault();
        const btn = document.getElementById('saveStageBtn');
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="inline-block animate-spin mr-1.5">&circlearrowright;</span> Saving...';

        const formData = new FormData(e.target);

        try {
            const res = await fetch('api/manage_project_flow.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                } else if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success({ title: 'Milestone Updated', message: data.message });
                } else {
                    alert(data.message);
                }
                closeUpdateStageModal();
                setTimeout(() => window.location.reload(), 500);
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Update Failed', message: data.message });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message });
                } else {
                    alert(data.message);
                }
            }
        } catch (err) {
            console.error(err);
            alert('An unexpected network error occurred while updating project stage.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }
</script>

<?php require_once 'includes/footer.php'; ?>
