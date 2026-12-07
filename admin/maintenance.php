<?php
// admin/maintenance.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
$pageTitle = 'Periodic Cleaning & Checks | Maintenance & O&M';

// 1. Fetch Maintenance Records
$maintRes = $conn->query("
    SELECT * 
    FROM solar_maintenance_records 
    ORDER BY 
        CASE 
            WHEN status = 'In Progress' THEN 1 
            WHEN status = 'Scheduled' THEN 2 
            WHEN status = 'Overdue' THEN 3 
            WHEN status = 'Completed' THEN 4 
            ELSE 5 
        END,
        scheduled_date ASC
");
$maintenanceList = [];
$scheduledCount = 0;
$inProgressCount = 0;
$completedCount = 0;
$overdueCount = 0;
$totalRevenue = 0.0;
$totalKwp = 0.0;
$today = date('Y-m-d');

if ($maintRes) {
    while ($m = $maintRes->fetch_assoc()) {
        $isOverdue = ($m['status'] === 'Scheduled' && $m['scheduled_date'] < $today);
        $m['is_overdue'] = $isOverdue;
        if ($isOverdue) {
            $overdueCount++;
        } elseif ($m['status'] === 'Scheduled') {
            $scheduledCount++;
        } elseif ($m['status'] === 'In Progress') {
            $inProgressCount++;
        } elseif ($m['status'] === 'Completed') {
            $completedCount++;
            $totalRevenue += (float)$m['service_fee'];
        }
        $totalKwp += (float)$m['system_size_kwp'];
        $maintenanceList[] = $m;
    }
}
$totalRecordsCount = count($maintenanceList);

// 2. Fetch Projects for Dropdown in Schedule Modal
$projRes = $conn->query("
    SELECT 
        p.id, p.project_code, p.quote_number, p.client_name, p.client_phone, p.client_email, 
        p.site_address, p.system_size_kwp, p.system_type,
        COALESCE(q.inverter_model, '') AS inverter_model,
        COALESCE(q.battery_specs, '') AS battery_specs
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ORDER BY p.created_at DESC
");
$projectsList = [];
if ($projRes) {
    while ($p = $projRes->fetch_assoc()) $projectsList[] = $p;
}

// 3. Fetch Technicians & Engineers for Crew Assignment
$crewUsersRes = $conn->query("SELECT id, username, first_name, last_name, position, role FROM users ORDER BY first_name ASC");
$crewUsers = [];
if ($crewUsersRes) {
    while ($u = $crewUsersRes->fetch_assoc()) $crewUsers[] = $u;
}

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
                <span class="text-slate-600">After-Sales & O&M</span>
                <span>/</span>
                <span class="text-rose-500 font-black uppercase tracking-wider">Periodic Cleaning & Checks</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Solar Maintenance & O&M Operations</h1>
                <span id="statHeaderDossiersCount" class="px-2.5 py-0.5 rounded-xl bg-rose-50 text-rose-600 text-xs font-mono font-extrabold border border-rose-200">
                    <?php echo $totalRecordsCount; ?> Dispatches
                </span>
            </div>
            <p class="text-slate-500 text-xs sm:text-sm mt-1 max-w-3xl">
                Coordinate periodic 6-month panel cleaning, inverter diagnostics, string audits, and battery bank maintenance with real-time field crew dispatch and Calendar Hub sync.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="clients.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300">
                <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span>Clients</span>
            </a>

            <a href="calendar.php" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300">
                <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Calendar Hub
            </a>

            <button onclick="exportMaintenanceCSV()" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                Export CSV
            </button>

            <button onclick="openScheduleModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-rose-500 to-[#0091ea] hover:from-rose-600 hover:to-[#007bbd] text-white text-xs font-bold rounded-xl shadow-md hover:shadow-lg transition-all transform hover:-translate-y-0.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                + Schedule O&M Service
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. EXECUTIVE O&M KPI CARDS                     -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Card 1: Scheduled Visits -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-amber-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Upcoming Scheduled</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div id="statScheduledCount" class="text-2xl font-black text-slate-900"><?php echo number_format($scheduledCount); ?></div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-amber-600">
                <span>Field Dispatches Queued</span>
            </div>
        </div>

        <!-- Card 2: In Progress -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-blue-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">In Progress On-Site</span>
                <span class="w-9 h-9 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
            </div>
            <div id="statInProgressCount" class="text-2xl font-black text-slate-900"><?php echo number_format($inProgressCount); ?></div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-[#0091ea]">
                <span>Active Field Servicing</span>
            </div>
        </div>

        <!-- Card 3: Completed O&M Jobs -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Completed Inspections</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div id="statCompletedCount" class="text-2xl font-black text-slate-900"><?php echo number_format($completedCount); ?> Jobs</div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-emerald-600">
                <span>Certified & Cleaned Systems</span>
            </div>
        </div>

        <!-- Card 4: Maintained Capacity & O&M Revenue -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-rose-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">O&M Service Revenue</span>
                <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <div id="statTotalRevenue" class="text-2xl font-black text-slate-900">₱<?php echo number_format($totalRevenue, 2); ?></div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-rose-600">
                <span id="statTotalKwp">Across <?php echo number_format($totalKwp, 1); ?> kWp Solar Capacity</span>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. TABS & SEARCH CONTROLS                      -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Filter Tabs -->
            <div class="flex flex-wrap items-center gap-1.5 p-1 bg-slate-100 rounded-2xl text-xs font-bold">
                <button type="button" onclick="setMaintFilter('all')" class="tab-btn active px-3.5 py-1.5 rounded-xl transition-all" data-tab="all">
                    All Dispatches (<span id="tabCountAll"><?php echo $totalRecordsCount; ?></span>)
                </button>
                <button type="button" onclick="setMaintFilter('Scheduled')" class="tab-btn px-3.5 py-1.5 rounded-xl transition-all text-slate-500 hover:text-slate-800" data-tab="Scheduled">
                    Scheduled (<span id="tabCountScheduled"><?php echo $scheduledCount; ?></span>)
                </button>
                <button type="button" onclick="setMaintFilter('In Progress')" class="tab-btn px-3.5 py-1.5 rounded-xl transition-all text-slate-500 hover:text-slate-800" data-tab="In Progress">
                    In Progress (<span id="tabCountInProgress"><?php echo $inProgressCount; ?></span>)
                </button>
                <button type="button" onclick="setMaintFilter('Completed')" class="tab-btn px-3.5 py-1.5 rounded-xl transition-all text-slate-500 hover:text-slate-800" data-tab="Completed">
                    Completed (<span id="tabCountCompleted"><?php echo $completedCount; ?></span>)
                </button>
                <button type="button" onclick="setMaintFilter('Overdue')" class="tab-btn px-3.5 py-1.5 rounded-xl transition-all text-slate-500 hover:text-slate-800" data-tab="Overdue">
                    Overdue (<span id="tabCountOverdue"><?php echo $overdueCount; ?></span>)
                </button>
            </div>

            <!-- Search & Service Filter -->
            <div class="flex items-center gap-2.5">
                <select id="maintServiceFilter" onchange="applyMaintFilters()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea]">
                    <option value="">All Service Types</option>
                    <option value="Periodic 6-Month Cleaning">6-Month Cleaning</option>
                    <option value="Annual Comprehensive Audit">Annual Audit</option>
                    <option value="Inverter Diagnostic & Firmware">Inverter Diagnostic</option>
                    <option value="Battery Bank Equalization">Battery Equalization</option>
                    <option value="Emergency Breakdown Repair">Emergency Breakdown</option>
                    <option value="Thermal Drone Inspection">Thermal Inspection</option>
                </select>

                <div class="relative">
                    <input type="text" id="maintSearchInput" placeholder="Search client, ref #, site, equipment..." 
                           class="pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0091ea] outline-none w-64">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- 4. MAINTENANCE DOSSIERS TABLE                  -->
        <!-- ============================================== -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1000px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200 font-bold">
                        <th class="px-6 py-4">Dispatch Ref & Client</th>
                        <th class="px-6 py-4">System Specifications</th>
                        <th class="px-6 py-4">Service Type & Priority</th>
                        <th class="px-6 py-4">Scheduled Visit</th>
                        <th class="px-6 py-4">Assigned Crew</th>
                        <th class="px-6 py-4 text-center">Lifecycle Status</th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="maintTableBody" class="text-sm divide-y divide-slate-100">
                    <?php if (empty($maintenanceList)): ?>
                    <tr id="noMaintRow">
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center">
                                <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-400 flex items-center justify-center mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <p class="font-bold text-slate-700 text-sm">No maintenance dispatches found</p>
                                <p class="text-xs text-slate-400 mt-1 max-w-sm">No solar O&M tasks currently scheduled. Click &ldquo;+ Schedule O&M Service&rdquo; above to dispatch field servicing.</p>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($maintenanceList as $m): 
                        $crew = json_decode($m['assigned_crew_json'] ?? '[]', true) ?: [];
                        $isOverdue = $m['is_overdue'];
                        $statusClass = 'bg-blue-50 text-[#0091ea] border-blue-200';
                        if ($m['status'] === 'Completed') {
                            $statusClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                        } elseif ($m['status'] === 'In Progress') {
                            $statusClass = 'bg-amber-50 text-amber-700 border-amber-200';
                        } elseif ($isOverdue) {
                            $statusClass = 'bg-rose-50 text-rose-700 border-rose-200';
                        }

                        $priorityBadge = 'bg-slate-100 text-slate-700';
                        if ($m['priority'] === 'High') {
                            $priorityBadge = 'bg-amber-100 text-amber-800';
                        } elseif ($m['priority'] === 'Urgent / Critical') {
                            $priorityBadge = 'bg-rose-100 text-rose-800';
                        }
                    ?>
                    <tr id="maint-row-<?php echo $m['id']; ?>" class="hover:bg-slate-50/70 transition-colors maint-row" 
                        data-status="<?php echo htmlspecialchars($m['status']); ?>"
                        data-overdue="<?php echo $isOverdue ? '1' : '0'; ?>"
                        data-service="<?php echo htmlspecialchars($m['service_type']); ?>"
                        data-search="<?php echo htmlspecialchars(strtolower($m['maintenance_code'] . ' ' . $m['client_name'] . ' ' . $m['site_address'] . ' ' . $m['project_code'] . ' ' . $m['inverter_model'])); ?>"
                        data-record="<?php echo htmlspecialchars(json_encode($m), ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <!-- Ref & Client -->
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-bold text-xs shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </span>
                                <div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-extrabold text-rose-600 font-mono tracking-tight text-xs">
                                            <?php echo htmlspecialchars($m['maintenance_code']); ?>
                                        </span>
                                        <?php if (!empty($m['project_code'])): ?>
                                            <span class="text-[10px] font-mono px-1.5 py-0.2 rounded bg-slate-100 text-slate-600">
                                                <?php echo htmlspecialchars($m['project_code']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="font-bold text-slate-800 text-sm mt-0.5">
                                        <?php echo htmlspecialchars($m['client_name']); ?>
                                    </div>
                                    <div class="text-[11px] text-slate-400 flex items-center gap-2 mt-0.5">
                                        <span><?php echo htmlspecialchars($m['client_phone'] ?: 'No Phone'); ?></span>
                                        <span>&bull;</span>
                                        <span class="truncate max-w-xs" title="<?php echo htmlspecialchars($m['site_address']); ?>"><?php echo htmlspecialchars($m['site_address']); ?></span>
                                    </div>
                                </div>
                            </div>
                        </td>

                        <!-- System Specifications -->
                        <td class="px-6 py-4">
                            <div class="font-bold text-slate-800 text-xs">
                                <?php echo number_format((float)$m['system_size_kwp'], 2); ?> kWp Solar
                            </div>
                            <span class="inline-block px-2 py-0.5 rounded-md bg-blue-50 text-[#0091ea] text-[10px] font-semibold mt-0.5">
                                <?php echo htmlspecialchars($m['system_type']); ?>
                            </span>
                            <div class="text-[11px] text-slate-400 mt-1 truncate max-w-xs">
                                <?php echo htmlspecialchars($m['inverter_model'] ?: 'Standard Inverter'); ?>
                            </div>
                        </td>

                        <!-- Service Type & Priority -->
                        <td class="px-6 py-4">
                            <div class="font-bold text-slate-800 text-xs flex items-center gap-1.5">
                                <span><?php echo htmlspecialchars($m['service_type']); ?></span>
                            </div>
                            <div class="flex items-center gap-1.5 mt-1">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?php echo $priorityBadge; ?>">
                                    <?php echo htmlspecialchars($m['priority']); ?>
                                </span>
                                <?php if ((float)$m['service_fee'] > 0): ?>
                                    <span class="text-[10px] font-mono font-bold text-slate-600">
                                        ₱<?php echo number_format((float)$m['service_fee'], 2); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Scheduled Visit Date -->
                        <td class="px-6 py-4">
                            <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <span><?php echo date('M j, Y', strtotime($m['scheduled_date'])); ?></span>
                            </div>
                            <?php if ($m['status'] === 'Completed' && !empty($m['completed_date'])): ?>
                                <span class="text-[10px] font-semibold text-emerald-600 block mt-0.5">
                                    Done: <?php echo date('M j, Y', strtotime($m['completed_date'])); ?>
                                </span>
                            <?php elseif ($isOverdue): ?>
                                <span class="text-[10px] font-bold text-rose-500 block mt-0.5">
                                    Overdue by <?php echo (int)((strtotime($today) - strtotime($m['scheduled_date'])) / 86400); ?> days
                                </span>
                            <?php else: ?>
                                <span class="text-[10px] text-slate-400 block mt-0.5">
                                    Target Dispatch
                                </span>
                            <?php endif; ?>
                        </td>

                        <!-- Assigned Crew -->
                        <td class="px-6 py-4">
                            <?php if (!empty($crew)): ?>
                                <div class="space-y-1">
                                    <?php foreach (array_slice($crew, 0, 2) as $c): ?>
                                        <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            <span><?php echo htmlspecialchars($c['name']); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if (count($crew) > 2): ?>
                                        <span class="text-[10px] text-slate-400 font-bold block">+<?php echo count($crew) - 2; ?> more</span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-xs text-slate-400 italic">Unassigned</span>
                            <?php endif; ?>
                        </td>

                        <!-- Lifecycle Status -->
                        <td class="px-6 py-4 text-center">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold border <?php echo $statusClass; ?>">
                                <?php if ($m['status'] === 'Completed'): ?>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    Completed
                                <?php elseif ($isOverdue): ?>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Overdue
                                <?php elseif ($m['status'] === 'In Progress'): ?>
                                    <svg class="w-3.5 h-3.5 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    In Progress
                                <?php else: ?>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Scheduled
                                <?php endif; ?>
                            </span>
                        </td>

                        <!-- Actions -->
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <!-- Inspection Checklist & Findings -->
                                <button type="button" onclick="openInspectionModalRow(this)" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all shadow-xs" title="Inspection Checklist & Technical Findings">
                                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                                    <span>Audit</span>
                                </button>

                                <!-- Edit / Reschedule -->
                                <button type="button" onclick="editMaintenanceRecordRow(this)" class="inline-flex items-center justify-center p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 transition-all shadow-xs" title="Edit Schedule & Crew">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>

                                <!-- Delete Record (AJAX) -->
                                <button type="button" onclick="confirmDeleteMaintenance(<?php echo $m['id']; ?>, '<?php echo htmlspecialchars(addslashes($m['maintenance_code'])); ?>')" class="inline-flex items-center justify-center p-2 rounded-xl bg-slate-100 hover:bg-rose-50 text-slate-400 hover:text-rose-600 transition-all shadow-xs" title="Delete Maintenance Record">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Maintenance Pagination Bar -->
        <div id="maintPaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="maintPagStart" class="font-bold text-slate-800">0</span> to <span id="maintPagEnd" class="font-bold text-slate-800">0</span> of <span id="maintPagTotal" class="font-bold text-slate-800">0</span> dispatches
            </div>
            <div class="flex items-center gap-1">
                <button id="maintPagPrevBtn" onclick="changeMaintPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="maintPagNumbers" class="flex gap-1"></div>
                <button id="maintPagNextBtn" onclick="changeMaintPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Next
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: SCHEDULE O&M SERVICE VISIT              -->
<!-- ============================================== -->
<div id="scheduleModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden" onclick="if(event.target===this) closeScheduleModal()">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col overflow-hidden min-h-0 transform scale-95 transition-transform duration-200 ease-out border border-slate-200/80" id="scheduleModalCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Pinned Header -->
        <div class="px-6 py-4.5 border-b border-slate-100 flex justify-between items-center bg-gradient-to-r from-rose-50 via-slate-50 to-blue-50/50 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-rose-500 to-[#0091ea] text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                </span>
                <div class="min-w-0">
                    <h3 id="scheduleModalTitle" class="text-base sm:text-lg font-black text-slate-900 truncate">Schedule Solar O&M Service Visit</h3>
                    <p class="text-xs text-slate-500 truncate">Dispatch field technicians for periodic washing, diagnostic audits, and preventive servicing.</p>
                </div>
            </div>
            <button type="button" onclick="closeScheduleModal()" class="text-slate-400 hover:text-slate-700 hover:bg-slate-100 p-2 rounded-xl transition-colors shrink-0 ml-2" title="Close (Esc)">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Form with Scrollable Body and Pinned Footer -->
        <form id="scheduleMaintForm" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <input type="hidden" name="action" value="save_maintenance">
            <input type="hidden" name="id" id="mFormId" value="0">

            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <!-- 1. Quick Project Autofill Link -->
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Select Existing Project (Auto-fills Client & System Data)
                    </label>
                    <select id="mFormProjectSelect" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]" onchange="onMaintProjectSelect(this)">
                        <option value="">-- Or enter new/external client manually below --</option>
                        <?php foreach ($projectsList as $pr): ?>
                            <option value="<?php echo $pr['id']; ?>" 
                                    data-code="<?php echo htmlspecialchars($pr['project_code']); ?>"
                                    data-client="<?php echo htmlspecialchars($pr['client_name']); ?>"
                                    data-phone="<?php echo htmlspecialchars($pr['client_phone']); ?>"
                                    data-email="<?php echo htmlspecialchars($pr['client_email']); ?>"
                                    data-address="<?php echo htmlspecialchars($pr['site_address']); ?>"
                                    data-kwp="<?php echo htmlspecialchars($pr['system_size_kwp']); ?>"
                                    data-type="<?php echo htmlspecialchars($pr['system_type']); ?>"
                                    data-inverter="<?php echo htmlspecialchars($pr['inverter_model']); ?>"
                                    data-battery="<?php echo htmlspecialchars($pr['battery_specs']); ?>">
                                <?php echo htmlspecialchars($pr['project_code'] . ' - ' . $pr['client_name'] . ' (' . $pr['system_size_kwp'] . ' kWp ' . $pr['system_type'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="project_id" id="mFormProjectId" value="">
                    <input type="hidden" name="project_code" id="mFormProjectCode" value="">
                </div>

                <!-- Client & System Info -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Client Name <span class="text-red-500">*</span></label>
                        <input type="text" name="client_name" id="mFormClientName" required placeholder="e.g. Atty. Roberto Tan"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Client Contact Phone</label>
                        <input type="text" name="client_phone" id="mFormClientPhone" placeholder="e.g. 0917-888-2910"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1">Installation Site Address</label>
                        <input type="text" name="site_address" id="mFormSiteAddress" placeholder="e.g. Greenmeadows Ave, Quezon City"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">System Size (kWp)</label>
                        <input type="number" step="0.01" name="system_size_kwp" id="mFormSystemSize" placeholder="10.45"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">System Topology</label>
                        <select name="system_type" id="mFormSystemType" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="Grid-Tied">Grid-Tied</option>
                            <option value="Hybrid Energy Storage">Hybrid Storage</option>
                            <option value="Off-Grid Isolated">Off-Grid</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Inverter Model</label>
                        <input type="text" name="inverter_model" id="mFormInverterModel" placeholder="e.g. Deye 10kW Hybrid"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Battery Storage</label>
                        <input type="text" name="battery_specs" id="mFormBatterySpecs" placeholder="e.g. 10.24kWh LiFePO4"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <!-- Service Type, Priority, Date & Fee -->
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 pt-2 border-t border-slate-100">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1">Service Type <span class="text-red-500">*</span></label>
                        <select name="service_type" id="mFormServiceType" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="Periodic 6-Month Cleaning">Periodic 6-Month Cleaning</option>
                            <option value="Annual Comprehensive Audit">Annual Comprehensive Audit</option>
                            <option value="Inverter Diagnostic & Firmware">Inverter Diagnostic & Firmware</option>
                            <option value="Battery Bank Equalization">Battery Bank Equalization</option>
                            <option value="Emergency Breakdown Repair">Emergency Breakdown Repair</option>
                            <option value="Thermal Drone Inspection">Thermal Drone Inspection</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Priority</label>
                        <select name="priority" id="mFormPriority" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="Routine">Routine</option>
                            <option value="High">High</option>
                            <option value="Urgent / Critical">Urgent / Critical</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Target Visit Date <span class="text-red-500">*</span></label>
                        <input type="date" name="scheduled_date" id="mFormScheduledDate" required value="<?php echo date('Y-m-d', strtotime('+3 days')); ?>"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <!-- Service Fee & Calendar Sync -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Service Fee (₱)</label>
                        <input type="number" step="0.01" name="service_fee" id="mFormServiceFee" placeholder="0.00" value="0.00"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="flex items-center pt-5">
                        <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-slate-700">
                            <input type="checkbox" name="sync_calendar" value="1" checked class="rounded text-[#0091ea] focus:ring-[#0091ea] w-4 h-4">
                            <span>Sync with Calendar Hub & Notify Crew</span>
                        </label>
                    </div>
                </div>

                <!-- Crew Assignment Checkboxes -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Assign Solar Field Technicians</label>
                    <div class="max-h-32 overflow-y-auto p-2.5 bg-slate-50 border border-slate-200 rounded-xl space-y-1.5" id="mCrewContainer">
                        <?php foreach ($crewUsers as $cu): 
                            $fullName = trim(($cu['first_name'] ?? '') . ' ' . ($cu['last_name'] ?? ''));
                            if (empty($fullName)) $fullName = $cu['username'];
                        ?>
                            <label class="flex items-center justify-between p-1.5 rounded-lg hover:bg-white transition-colors cursor-pointer text-xs">
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" name="crew_ids[]" value="<?php echo $cu['id']; ?>" class="m-crew-check rounded text-[#0091ea] focus:ring-[#0091ea] w-3.5 h-3.5">
                                    <span class="font-bold text-slate-800"><?php echo htmlspecialchars($fullName); ?></span>
                                    <span class="text-[10px] text-slate-400">(<?php echo htmlspecialchars($cu['position'] ?? 'Technician'); ?>)</span>
                                </div>
                                <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-blue-50 text-[#0091ea]">Available</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Technician Instructions -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Pre-Visit Instructions & Notes</label>
                    <textarea name="technician_notes" id="mFormNotes" rows="2" placeholder="e.g. Bring deionized water and thermal imaging camera. Client will be on-site."
                              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none"></textarea>
                </div>
            </div>

            <!-- Pinned Footer -->
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeScheduleModal()" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 font-bold text-xs transition-colors">
                    Cancel
                </button>
                <button type="submit" id="saveMaintBtn" class="px-6 py-2.5 bg-gradient-to-r from-rose-500 to-[#0091ea] hover:from-rose-600 hover:to-[#007bbd] text-white font-bold text-xs rounded-xl shadow-md hover:shadow-lg transition-all">
                    Save Dispatch
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: INSPECTION FINDINGS & AUDIT CHECKLIST   -->
<!-- ============================================== -->
<div id="inspectionModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden" onclick="if(event.target===this) closeInspectionModal()">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col overflow-hidden min-h-0 transform scale-95 transition-transform duration-200 ease-out border border-slate-200/80" id="inspectionModalCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Pinned Header -->
        <div class="px-6 py-4.5 border-b border-slate-100 flex justify-between items-center bg-gradient-to-r from-blue-50 via-slate-50 to-emerald-50/50 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-[#0091ea] to-[#00c853] text-white flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <div class="min-w-0">
                    <h3 class="text-base sm:text-lg font-black text-slate-900 truncate">Solar O&M Inspection Audit & Checklist</h3>
                    <p class="text-xs text-slate-500 truncate" id="inspModalSub">Record electrical measurements, inverter diagnostics, and mark service completion.</p>
                </div>
            </div>
            <button type="button" onclick="closeInspectionModal()" class="text-slate-400 hover:text-slate-700 hover:bg-slate-100 p-2 rounded-xl transition-colors shrink-0 ml-2" title="Close (Esc)">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Form with Scrollable Body and Pinned Footer -->
        <form id="inspectionAuditForm" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <input type="hidden" name="action" value="save_inspection_results">
            <input type="hidden" name="id" id="inspFormId" value="0">

            <!-- Scrollable Content Area -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <!-- Site Summary Pill -->
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[10px]">Dispatch Reference:</span>
                        <span id="inspCode" class="font-extrabold font-mono text-rose-600">MNT-000</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px]">Client / Site:</span>
                        <span id="inspClient" class="font-bold text-slate-800 truncate block">Client Name</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px]">Capacity & Inverter:</span>
                        <span id="inspSpecs" class="font-bold text-slate-800">10.45 kWp</span>
                    </div>
                </div>

                <!-- Standard Solar Checklist -->
                <div>
                    <label class="block text-xs font-black text-slate-800 uppercase tracking-wider mb-1.5">
                        Solar Technical Inspection Checklist
                    </label>
                    <div class="p-3 bg-slate-50 border border-slate-200 rounded-2xl space-y-2" id="inspChecklistContainer">
                        <!-- Dynamic Checklist items injected via JS -->
                    </div>
                </div>

                <!-- Inverter Status & Operating Health -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Inverter Operating Condition</label>
                        <select name="inverter_status" id="inspInverterStatus" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="Optimal">Optimal (No Fault Codes, Peak MPPT Yield)</option>
                            <option value="Warning">Warning (Thermal Warning / Minor De-rating)</option>
                            <option value="Faulted">Faulted (Ground Fault / Grid Out of Spec)</option>
                            <option value="Offline">Offline / Communication Lost</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Service Completion Action</label>
                        <div class="pt-2">
                            <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-slate-700">
                                <input type="checkbox" name="mark_completed" id="inspMarkCompleted" value="1" checked class="rounded text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                                <span>Mark this O&M job as COMPLETED today</span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Electrical & Diagnostic Readings -->
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                    <span class="block text-[10px] font-black uppercase tracking-wider text-slate-600">Electrical & Diagnostics (Voc / Isc / AC / Soiling)</span>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 mb-1">Voc String (V)</label>
                            <input type="text" name="voc_reading" id="inspVoc" placeholder="e.g. 480.5" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 focus:ring-1 focus:ring-[#0091ea] outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 mb-1">Isc String (A)</label>
                            <input type="text" name="isc_reading" id="inspIsc" placeholder="e.g. 11.8" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 focus:ring-1 focus:ring-[#0091ea] outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 mb-1">AC Grid (V)</label>
                            <input type="text" name="ac_voltage" id="inspAcVoltage" placeholder="e.g. 230.2" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 focus:ring-1 focus:ring-[#0091ea] outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 mb-1">Array Soiling</label>
                            <select name="soiling_condition" id="inspSoiling" class="w-full px-2 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-800 focus:ring-1 focus:ring-[#0091ea] outline-none">
                                <option value="Clean">Clean</option>
                                <option value="Light Dust">Light Dust</option>
                                <option value="Heavy Soiling">Heavy Soiling</option>
                                <option value="Hotspot Risk">Hotspot Risk</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Proof of Service Photo -->
                <div id="inspPhotoContainer" class="hidden p-3.5 rounded-2xl bg-slate-50 border border-slate-200 items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <img id="inspPhotoPreview" src="" alt="Proof" class="w-12 h-12 rounded-xl object-cover border border-slate-200 shadow-xs">
                        <div>
                            <span class="block text-[10px] font-black uppercase tracking-wider text-slate-500">Service Completion Photo</span>
                            <a id="inspPhotoLink" href="" target="_blank" class="text-xs font-bold text-[#0091ea] hover:underline flex items-center gap-1 mt-0.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                <span>View Full Proof Photo</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Observations & Recommendations -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Technician Field Observations</label>
                    <textarea name="technician_notes" id="inspNotes" rows="2" placeholder="e.g. All Voc string voltages tested within nominal range (380V DC). Panels thoroughly washed with deionized water."
                              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Client Recommendations & Next Maintenance Due</label>
                    <input type="text" name="recommendations" id="inspRecommendations" placeholder="e.g. Next periodic cleaning recommended in 6 months (April 2027)."
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                </div>
            </div>

            <!-- Pinned Footer -->
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeInspectionModal()" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 font-bold text-xs transition-colors">
                    Close
                </button>
                <button type="submit" id="saveInspBtn" class="px-6 py-2.5 bg-gradient-to-r from-[#0091ea] to-[#00c853] hover:from-[#007bbd] hover:to-[#00b548] text-white font-bold text-xs rounded-xl shadow-md hover:shadow-lg transition-all flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Inspection Audit</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let activeFilter = 'all';

    // ==============================================
    // FILTER, SEARCH & PAGINATION ENGINE
    // ==============================================
    let maintCurrentPage = 1;
    const maintRowsPerPage = 10;

    function changeMaintPage(direction) {
        maintCurrentPage += direction;
        applyMaintFilters(false);
    }

    function renderMaintPagination(totalPages) {
        const container = document.getElementById('maintPagNumbers');
        if (!container) return;
        container.innerHTML = '';
        if (totalPages <= 1) return;

        let startPage = Math.max(1, maintCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = i;
            btn.className = `w-7 h-7 rounded-lg font-bold text-xs transition-colors ${
                i === maintCurrentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => {
                maintCurrentPage = i;
                applyMaintFilters(false);
            };
            container.appendChild(btn);
        }
    }

    function setMaintFilter(tab) {
        activeFilter = tab;
        document.querySelectorAll('.tab-btn').forEach(btn => {
            if (btn.getAttribute('data-tab') === tab) {
                btn.className = 'tab-btn active px-3.5 py-1.5 rounded-xl transition-all bg-white text-slate-900 shadow-xs font-bold';
            } else {
                btn.className = 'tab-btn px-3.5 py-1.5 rounded-xl transition-all text-slate-500 hover:text-slate-800 font-bold';
            }
        });
        applyMaintFilters(true);
    }

    function applyMaintFilters(resetPage = true) {
        if (resetPage) maintCurrentPage = 1;

        const query = (document.getElementById('maintSearchInput')?.value || '').toLowerCase().trim();
        const serviceFilter = (document.getElementById('maintServiceFilter')?.value || '').trim();
        const allRows = Array.from(document.querySelectorAll('#maintTableBody .maint-row'));

        const matchingRows = allRows.filter(row => {
            const status = row.getAttribute('data-status') || '';
            const isOverdue = row.getAttribute('data-overdue') === '1';
            const service = row.getAttribute('data-service') || '';
            const searchStr = row.getAttribute('data-search') || '';

            // Tab match
            let tabMatch = false;
            if (activeFilter === 'all') tabMatch = true;
            else if (activeFilter === 'Overdue') tabMatch = isOverdue;
            else if (activeFilter === status && !isOverdue) tabMatch = true;
            else if (activeFilter === status) tabMatch = true;

            // Service filter match
            let serviceMatch = (!serviceFilter || service === serviceFilter);

            // Query match
            let queryMatch = (!query || searchStr.includes(query));

            return tabMatch && serviceMatch && queryMatch;
        });

        const totalEntries = matchingRows.length;
        const totalPages = Math.ceil(totalEntries / maintRowsPerPage);
        if (maintCurrentPage > totalPages && totalPages > 0) maintCurrentPage = totalPages;
        if (maintCurrentPage < 1) maintCurrentPage = 1;

        const startIndex = (maintCurrentPage - 1) * maintRowsPerPage;
        const endIndex = Math.min(startIndex + maintRowsPerPage, totalEntries);

        allRows.forEach(r => r.style.display = 'none');
        matchingRows.slice(startIndex, endIndex).forEach(r => r.style.display = '');

        // Search empty state row
        let searchEmptyRow = document.getElementById('searchEmptyRow');
        if (allRows.length > 0 && totalEntries === 0) {
            if (!searchEmptyRow) {
                const tr = document.createElement('tr');
                tr.id = 'searchEmptyRow';
                tr.innerHTML = `<td colspan="7" class="px-6 py-10 text-center text-slate-400 text-xs font-semibold">No maintenance dispatches matching the selected criteria.</td>`;
                document.getElementById('maintTableBody').appendChild(tr);
            } else {
                searchEmptyRow.style.display = '';
            }
        } else if (searchEmptyRow) {
            searchEmptyRow.style.display = 'none';
        }

        // Update Pagination Info
        const pagBar = document.getElementById('maintPaginationBar');
        if (pagBar) {
            pagBar.classList.toggle('hidden', totalEntries === 0);
            const startEl = document.getElementById('maintPagStart');
            const endEl = document.getElementById('maintPagEnd');
            const totalEl = document.getElementById('maintPagTotal');
            if (startEl) startEl.textContent = totalEntries === 0 ? 0 : startIndex + 1;
            if (endEl) endEl.textContent = endIndex;
            if (totalEl) totalEl.textContent = totalEntries;

            const prevBtn = document.getElementById('maintPagPrevBtn');
            const nextBtn = document.getElementById('maintPagNextBtn');
            if (prevBtn) prevBtn.disabled = (maintCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (maintCurrentPage === totalPages || totalPages === 0);

            renderMaintPagination(totalPages);
        }
    }

    document.getElementById('maintSearchInput')?.addEventListener('input', () => applyMaintFilters(true));
    document.addEventListener('DOMContentLoaded', () => applyMaintFilters(true));

    // ==============================================
    // SCHEDULE MODAL
    // ==============================================
    function openScheduleModal() {
        document.getElementById('scheduleMaintForm').reset();
        document.getElementById('mFormId').value = '0';
        document.getElementById('mFormProjectId').value = '';
        document.getElementById('mFormProjectCode').value = '';
        document.getElementById('scheduleModalTitle').textContent = 'Schedule Solar O&M Service Visit';
        document.querySelectorAll('.m-crew-check').forEach(c => c.checked = false);

        const modal = document.getElementById('scheduleModal');
        const card = document.getElementById('scheduleModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeScheduleModal() {
        const modal = document.getElementById('scheduleModal');
        const card = document.getElementById('scheduleModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function onMaintProjectSelect(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) {
            document.getElementById('mFormProjectId').value = '';
            document.getElementById('mFormProjectCode').value = '';
            return;
        }

        document.getElementById('mFormProjectId').value = opt.value;
        document.getElementById('mFormProjectCode').value = opt.getAttribute('data-code') || '';
        document.getElementById('mFormClientName').value = opt.getAttribute('data-client') || '';
        document.getElementById('mFormClientPhone').value = opt.getAttribute('data-phone') || '';
        document.getElementById('mFormSiteAddress').value = opt.getAttribute('data-address') || '';
        document.getElementById('mFormSystemSize').value = parseFloat(opt.getAttribute('data-kwp') || 0).toFixed(2);
        document.getElementById('mFormSystemType').value = opt.getAttribute('data-type') || 'Grid-Tied';
        document.getElementById('mFormInverterModel').value = opt.getAttribute('data-inverter') || '';
        document.getElementById('mFormBatterySpecs').value = opt.getAttribute('data-battery') || '';
    }

    function editMaintenanceRecordRow(btn) {
        const row = btn.closest('.maint-row');
        if (!row) return;
        try {
            const m = JSON.parse(row.getAttribute('data-record') || '{}');
            editMaintenanceRecord(m);
        } catch (e) {
            console.error('Failed to parse record from row:', e);
        }
    }

    function editMaintenanceRecord(m) {
        openScheduleModal();
        document.getElementById('scheduleModalTitle').textContent = `Edit O&M Dispatch (${m.maintenance_code})`;
        document.getElementById('mFormId').value = m.id;
        document.getElementById('mFormProjectId').value = m.project_id || '';
        document.getElementById('mFormProjectCode').value = m.project_code || '';
        document.getElementById('mFormClientName').value = m.client_name || '';
        document.getElementById('mFormClientPhone').value = m.client_phone || '';
        document.getElementById('mFormSiteAddress').value = m.site_address || '';
        document.getElementById('mFormSystemSize').value = m.system_size_kwp || '';
        document.getElementById('mFormSystemType').value = m.system_type || 'Grid-Tied';
        document.getElementById('mFormInverterModel').value = m.inverter_model || '';
        document.getElementById('mFormBatterySpecs').value = m.battery_specs || '';
        document.getElementById('mFormServiceType').value = m.service_type || 'Periodic 6-Month Cleaning';
        document.getElementById('mFormPriority').value = m.priority || 'Routine';
        document.getElementById('mFormScheduledDate').value = m.scheduled_date || '';
        document.getElementById('mFormServiceFee').value = m.service_fee || '0.00';
        document.getElementById('mFormNotes').value = m.technician_notes || '';

        // Crew Checkboxes
        let crew = [];
        try {
            crew = typeof m.assigned_crew_json === 'string' ? JSON.parse(m.assigned_crew_json || '[]') : (m.assigned_crew_json || []);
        } catch (e) {
            crew = [];
        }
        const crewIds = Array.isArray(crew) ? crew.map(c => parseInt(c.user_id)) : [];
        document.querySelectorAll('.m-crew-check').forEach(chk => {
            chk.checked = crewIds.includes(parseInt(chk.value));
        });
    }

    // Submit Schedule Form (AJAX)
    document.getElementById('scheduleMaintForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('saveMaintBtn');
        const origText = btn.innerHTML;
        btn.innerHTML = 'Saving...';
        btn.disabled = true;

        const formData = new FormData(this);

        fetch('api/manage_maintenance.php', {
            method: 'POST',
            body: formData
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch (err) {
                console.error("Non-JSON API response:", text);
                const cleanMsg = text.replace(/<[^>]*>?/gm, '').trim();
                throw new Error(cleanMsg || 'Invalid server response');
            }
        })
        .then(data => {
            if (data.success) {
                closeScheduleModal();
                Toast.fire({ icon: 'success', title: data.message });
                setTimeout(() => window.location.reload(), 800);
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to save maintenance schedule.' });
            }
        })
        .catch(err => {
            console.error(err);
            Toast.fire({ icon: 'error', title: err.message || 'Network error occurred while saving.' });
        })
        .finally(() => {
            btn.innerHTML = origText;
            btn.disabled = false;
        });
    });

    // ==============================================
    // INSPECTION AUDIT & CHECKLIST MODAL
    // ==============================================
    const standardDefaultChecklist = [
        { task: 'PV Array Surface Wash & Dust Removal', done: false },
        { task: 'Voc & Isc String Voltage/Current Testing', done: false },
        { task: 'Inverter Thermal Fins & Air Filter Cleaning', done: false },
        { task: 'MC4 Connectors & DC Cable Dressing Inspection', done: false },
        { task: 'Grounding Continuity & Surge Arrester (SPD) Check', done: false },
        { task: 'Battery LiFePO4 State of Health (SOH) & Cell Balance', done: false },
        { task: 'AC Circuit Breakers & Isolator Contact Resistance Check', done: false }
    ];

    function openInspectionModalRow(btn) {
        const row = btn.closest('.maint-row');
        if (!row) return;
        try {
            const m = JSON.parse(row.getAttribute('data-record') || '{}');
            openInspectionModal(m);
        } catch (e) {
            console.error('Failed to parse record from row:', e);
        }
    }

    function openInspectionModal(m) {
        document.getElementById('inspFormId').value = m.id;
        document.getElementById('inspCode').textContent = m.maintenance_code;
        document.getElementById('inspClient').textContent = m.client_name;
        document.getElementById('inspSpecs').textContent = `${parseFloat(m.system_size_kwp).toFixed(2)} kWp ${m.system_type}`;
        document.getElementById('inspInverterStatus').value = m.inverter_status || 'Optimal';
        document.getElementById('inspNotes').value = m.technician_notes || '';
        document.getElementById('inspRecommendations').value = m.recommendations || '';

        // Diagnostics
        document.getElementById('inspVoc').value = m.voc_reading || '';
        document.getElementById('inspIsc').value = m.isc_reading || '';
        document.getElementById('inspAcVoltage').value = m.ac_voltage || '';
        document.getElementById('inspSoiling').value = m.soiling_condition || 'Clean';
        document.getElementById('inspMarkCompleted').checked = (m.status === 'Completed');

        // Photo proof preview
        const photoContainer = document.getElementById('inspPhotoContainer');
        const photoPreview = document.getElementById('inspPhotoPreview');
        const photoLink = document.getElementById('inspPhotoLink');
        if (m.completion_photo) {
            photoPreview.src = '../' + m.completion_photo;
            photoLink.href = '../' + m.completion_photo;
            photoContainer.classList.remove('hidden');
            photoContainer.classList.add('flex');
        } else {
            photoContainer.classList.add('hidden');
            photoContainer.classList.remove('flex');
        }

        // Render checklist items
        let checklist = [];
        try {
            checklist = typeof m.checklist_json === 'string' ? JSON.parse(m.checklist_json || '[]') : (m.checklist_json || []);
        } catch (e) {
            checklist = [];
        }
        if (!Array.isArray(checklist) || checklist.length === 0) {
            checklist = standardDefaultChecklist;
        }

        const container = document.getElementById('inspChecklistContainer');
        container.innerHTML = '';
        checklist.forEach((item, index) => {
            const row = document.createElement('label');
            row.className = 'flex items-center justify-between p-2 rounded-xl bg-white border border-slate-200/80 hover:border-slate-300 transition-colors cursor-pointer text-xs';
            row.innerHTML = `
                <div class="flex items-center gap-2.5">
                    <input type="checkbox" name="checklist[${index}][done]" value="1" ${item.done ? 'checked' : ''} class="rounded text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                    <input type="hidden" name="checklist[${index}][task]" value="${item.task}">
                    <span class="font-bold text-slate-800">${item.task}</span>
                </div>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded ${item.done ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-400'}">${item.done ? 'Verified' : 'Pending'}</span>
            `;
            container.appendChild(row);
        });

        const modal = document.getElementById('inspectionModal');
        const card = document.getElementById('inspectionModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeInspectionModal() {
        const modal = document.getElementById('inspectionModal');
        const card = document.getElementById('inspectionModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    // Submit Inspection Findings (AJAX)
    document.getElementById('inspectionAuditForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('saveInspBtn');
        const origText = btn.innerHTML;
        btn.innerHTML = 'Recording...';
        btn.disabled = true;

        const formData = new FormData(this);

        fetch('api/manage_maintenance.php', {
            method: 'POST',
            body: formData
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch (err) {
                console.error("Non-JSON API response:", text);
                const cleanMsg = text.replace(/<[^>]*>?/gm, '').trim();
                throw new Error(cleanMsg || 'Invalid server response');
            }
        })
        .then(data => {
            if (data.success) {
                closeInspectionModal();
                Toast.fire({ icon: 'success', title: data.message });
                setTimeout(() => window.location.reload(), 800);
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to save inspection findings.' });
            }
        })
        .catch(err => {
            console.error(err);
            Toast.fire({ icon: 'error', title: err.message || 'Network error occurred while saving audit.' });
        })
        .finally(() => {
            btn.innerHTML = origText;
            btn.disabled = false;
        });
    });

    // ==============================================
    // DELETE MAINTENANCE RECORD (MODERN CONFIRMATION)
    // ==============================================
    function confirmDeleteMaintenance(id, code) {
        const warningText = `Are you sure you want to delete maintenance dispatch ${code}? This action cannot be undone.`;

        AnaneAlert.confirmDelete(`Maintenance Log ${code}`, warningText, () => {
            executeDeleteMaintenance(id, code);
        });
    }

    function executeDeleteMaintenance(id, code) {
        const row = document.getElementById(`maint-row-${id}`);
        if (row) {
            row.style.pointerEvents = 'none';
            row.style.opacity = '0.4';
        }

        const formData = new FormData();
        formData.append('action', 'delete_maintenance');
        formData.append('id', id);

        fetch('api/manage_maintenance.php', {
            method: 'POST',
            body: formData
        })
        .then(async res => {
            const text = await res.text();
            try {
                return JSON.parse(text);
            } catch (err) {
                console.error("Non-JSON API response:", text);
                const cleanMsg = text.replace(/<[^>]*>?/gm, '').trim();
                throw new Error(cleanMsg || 'Invalid server response');
            }
        })
        .then(data => {
            if (data.success) {
                Toast.fire({
                    icon: 'success',
                    title: data.message || `Dispatch ${code} deleted successfully.`
                });

                // 1. Smoothly remove row from DOM
                if (row) {
                    row.style.transition = 'all 0.3s cubic-bezier(0.4, 0, 0.2, 1)';
                    row.style.opacity = '0';
                    row.style.backgroundColor = '#fff1f2';
                    setTimeout(() => {
                        row.remove();
                        checkEmptyMaintTable();
                        applyMaintFilters();
                    }, 300);
                } else {
                    checkEmptyMaintTable();
                }

                // 2. Real-time update of executive KPI cards and tab counts
                if (data.stats) {
                    updateMaintenanceStats(data.stats);
                }
            } else {
                if (row) {
                    row.style.pointerEvents = '';
                    row.style.opacity = '';
                }
                Toast.fire({
                    icon: 'error',
                    title: data.message || 'Unable to delete maintenance dispatch.'
                });
            }
        })
        .catch(err => {
            console.error('Delete maintenance error:', err);
            if (row) {
                row.style.pointerEvents = '';
                row.style.opacity = '';
            }
            Toast.fire({
                icon: 'error',
                title: err.message || 'A network error occurred while deleting record.'
            });
        });
    }

    function updateMaintenanceStats(stats) {
        const headerBadge = document.getElementById('statHeaderDossiersCount');
        if (headerBadge) {
            headerBadge.textContent = `${stats.total_count} Dispatches`;
        }

        const schedEl = document.getElementById('statScheduledCount');
        if (schedEl) schedEl.textContent = stats.scheduled_count;

        const inProgEl = document.getElementById('statInProgressCount');
        if (inProgEl) inProgEl.textContent = stats.in_progress_count;

        const compEl = document.getElementById('statCompletedCount');
        if (compEl) compEl.textContent = `${stats.completed_count} Jobs`;

        const revEl = document.getElementById('statTotalRevenue');
        if (revEl) revEl.textContent = `₱${stats.formatted_total_revenue}`;

        const kwpEl = document.getElementById('statTotalKwp');
        if (kwpEl) kwpEl.textContent = `Across ${stats.formatted_total_kwp} kWp Solar Capacity`;

        // Update Tab Count Badges
        const tAll = document.getElementById('tabCountAll');
        if (tAll) tAll.textContent = stats.total_count;
        const tSched = document.getElementById('tabCountScheduled');
        if (tSched) tSched.textContent = stats.scheduled_count;
        const tInProg = document.getElementById('tabCountInProgress');
        if (tInProg) tInProg.textContent = stats.in_progress_count;
        const tComp = document.getElementById('tabCountCompleted');
        if (tComp) tComp.textContent = stats.completed_count;
        const tOver = document.getElementById('tabCountOverdue');
        if (tOver) tOver.textContent = stats.overdue_count;
    }

    function checkEmptyMaintTable() {
        const tbody = document.getElementById('maintTableBody');
        if (!tbody) return;
        const remainingRows = tbody.querySelectorAll('.maint-row');
        if (remainingRows.length === 0) {
            tbody.innerHTML = `
                <tr id="noMaintRow">
                    <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                        <div class="flex flex-col items-center justify-center">
                            <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-400 flex items-center justify-center mb-3">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <p class="font-bold text-slate-700 text-sm">No maintenance dispatches found</p>
                            <p class="text-xs text-slate-400 mt-1 max-w-sm">No solar O&M tasks currently scheduled. Click &ldquo;+ Schedule O&M Service&rdquo; above to dispatch field servicing.</p>
                        </div>
                    </td>
                </tr>
            `;
        }
    }

    // ==============================================
    // EXPORT CSV LOGIC
    // ==============================================
    function exportMaintenanceCSV() {
        const rows = document.querySelectorAll('#maintTableBody .maint-row');
        if (rows.length === 0) {
            Toast.fire({ icon: 'info', title: 'No maintenance records available to export.' });
            return;
        }

        let csv = 'Dispatch Code,Project Code,Client Name,Phone,Address,System kWp,Topology,Service Type,Priority,Scheduled Date,Status\n';

        rows.forEach(r => {
            const cells = r.querySelectorAll('td');
            if (cells.length >= 6) {
                const code = cells[0].querySelector('.font-mono')?.textContent.trim() || '';
                const client = cells[0].querySelector('.text-sm')?.textContent.trim() || '';
                const phone = cells[0].querySelector('.text-\\[11px\\] span:first-child')?.textContent.trim() || '';
                const addr = cells[0].querySelector('.truncate')?.getAttribute('title') || '';
                const specs = cells[1].querySelector('.font-bold')?.textContent.trim().replace(' kWp Solar', '') || '';
                const topo = cells[1].querySelector('.bg-blue-50')?.textContent.trim() || '';
                const service = cells[2].querySelector('.font-bold')?.textContent.trim() || '';
                const prio = cells[2].querySelector('.rounded-full')?.textContent.trim() || '';
                const date = cells[3].querySelector('.font-bold span:last-child')?.textContent.trim() || '';
                const status = cells[5].textContent.trim();

                csv += `"${code}","","${client}","${phone}","${addr}","${specs}","${topo}","${service}","${prio}","${date}","${status}"\n`;
            }
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `SolarFlow_Maintenance_Records_${new Date().toISOString().slice(0,10)}.csv`;
        link.click();
    }

    // Close modals on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeScheduleModal();
            closeInspectionModal();
        }
    });
</script>

<?php require_once 'includes/footer.php'; ?>
