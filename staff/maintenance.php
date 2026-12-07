<?php
// staff/maintenance.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
global $conn;
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';
require_once __DIR__ . '/includes/assignment_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$pageTitle = 'O&M Maintenance Dispatches';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Staff';

// Fetch all maintenance tickets strictly assigned to this crew member
$maintRes = $conn->query("
    SELECT * FROM solar_maintenance_records 
    ORDER BY 
        CASE 
            WHEN status = 'In Progress' THEN 1
            WHEN status = 'Scheduled' AND scheduled_date <= CURDATE() THEN 2
            WHEN status = 'Scheduled' THEN 3
            ELSE 4
        END,
        scheduled_date ASC,
        id DESC
");
$allMaint = [];

if ($maintRes) {
    while ($m = $maintRes->fetch_assoc()) {
        if (isUserAssignedToCrew($m['assigned_crew_json'] ?? '', $userId, $username)) {
            $allMaint[] = $m;
        }
    }
}

// Calculate KPI Counts for Assigned Dispatches
$totalAssigned = count($allMaint);
$scheduledCount = 0;
$inProgressCount = 0;
$completedCount = 0;
$urgentCount = 0;

foreach ($allMaint as $m) {
    $st = $m['status'] ?? 'Scheduled';
    $pr = $m['priority'] ?? 'Routine';
    if ($st === 'Scheduled') {
        $scheduledCount++;
    } elseif ($st === 'In Progress') {
        $inProgressCount++;
    } elseif ($st === 'Completed') {
        $completedCount++;
    }
    if (in_array($pr, ['Urgent / Critical', 'High'])) {
        $urgentCount++;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. HEADER & ACTION TOOLBAR                     -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-600">Operations & Maintenance</span>
                <span>/</span>
                <span class="text-rose-500 font-black uppercase tracking-wider">Field Dispatches</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">My O&M Dispatches & Checklists</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-rose-50 text-rose-600 border border-rose-200">
                    <?php echo $totalAssigned; ?> Assigned
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Field dispatches assigned to your crew. Perform preventive maintenance, log Voc/Isc string testing, array cleaning, and upload proof of service.
            </p>
        </div>

        <div class="flex items-center gap-2.5">
            <a href="projects.php" class="px-3.5 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl shadow-xs transition-colors flex items-center gap-2">
                <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span>My Solar Sites</span>
            </a>
            <a href="calendar.php" class="px-3.5 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl shadow-xs transition-colors flex items-center gap-2">
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span>Field Calendar</span>
            </a>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. KPI METRICS CARDS                           -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        
        <!-- Total Assigned -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Assigned</p>
                <h3 class="text-2xl font-black text-slate-900 mt-1"><?php echo $totalAssigned; ?></h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Crew Service Dispatches</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-rose-50 border border-rose-100 flex items-center justify-center text-rose-500 shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </div>
        </div>

        <!-- Scheduled / Upcoming -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Scheduled</p>
                <h3 class="text-2xl font-black text-amber-600 mt-1"><?php echo $scheduledCount; ?></h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Pending Field Visit</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-amber-50 border border-amber-100 flex items-center justify-center text-amber-600 shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- In Progress -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">In Progress</p>
                <div class="flex items-center gap-2 mt-1">
                    <h3 class="text-2xl font-black text-[#0091ea]"><?php echo $inProgressCount; ?></h3>
                    <?php if ($inProgressCount > 0): ?>
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-black bg-blue-100 text-[#0091ea] animate-pulse">
                            ACTIVE
                        </span>
                    <?php endif; ?>
                </div>
                <p class="text-[10px] text-slate-500 mt-0.5">Currently On Site</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 border border-blue-100 flex items-center justify-center text-[#0091ea] shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </div>
        </div>

        <!-- Completed -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Completed</p>
                <h3 class="text-2xl font-black text-emerald-600 mt-1"><?php echo $completedCount; ?></h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Service Verified</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-600 shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3. FILTER TABS & SEARCH CONTROLS               -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        
        <!-- Filter Tabs -->
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 custom-scrollbar text-xs">
            <button onclick="setStaffMaintStatus('ALL')" id="mTab-ALL" class="maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs">
                All My Dispatches (<?php echo $totalAssigned; ?>)
            </button>
            <button onclick="setStaffMaintStatus('Scheduled')" id="mTab-Scheduled" class="maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Scheduled (<?php echo $scheduledCount; ?>)
            </button>
            <button onclick="setStaffMaintStatus('In Progress')" id="mTab-In Progress" class="maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                In Progress (<?php echo $inProgressCount; ?>)
            </button>
            <button onclick="setStaffMaintStatus('Completed')" id="mTab-Completed" class="maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Completed (<?php echo $completedCount; ?>)
            </button>
            <?php if ($urgentCount > 0): ?>
            <button onclick="setStaffMaintStatus('URGENT')" id="mTab-URGENT" class="maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200">
                Priority / Urgent (<?php echo $urgentCount; ?>)
            </button>
            <?php endif; ?>
        </div>

        <!-- Search Bar -->
        <div class="relative flex-1 md:max-w-xs">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" id="maintSearchInput" oninput="applyStaffMaintFilters()" placeholder="Search ticket, client, address..." class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 4. MAINTENANCE DISPATCHES TABLE & LIST         -->
    <!-- ============================================== -->
    <?php if (empty($allMaint)): ?>
        <!-- Modern Empty State -->
        <div class="bg-white rounded-3xl p-12 text-center border border-slate-200/80 shadow-xs">
            <div class="w-16 h-16 mx-auto mb-4 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
            </div>
            <h3 class="text-base font-black text-slate-800">No Dispatches Assigned to You</h3>
            <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                You are currently all caught up! Once an administrator schedules an O&M service ticket and assigns your crew, it will appear here.
            </p>
            <div class="mt-5 flex items-center justify-center gap-3">
                <a href="projects.php" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl font-bold text-xs transition-colors">
                    View My Solar Sites
                </a>
                <a href="calendar.php" class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-xl font-bold text-xs transition-colors">
                    Open Field Calendar
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-extrabold uppercase tracking-wider text-[10px]">
                            <th class="py-3.5 px-4">Ticket & Priority</th>
                            <th class="py-3.5 px-4">Client & Site Location</th>
                            <th class="py-3.5 px-4">Service Type & Specs</th>
                            <th class="py-3.5 px-4">Schedule & Timeline</th>
                            <th class="py-3.5 px-4">Status & Health</th>
                            <th class="py-3.5 px-4 text-right">Field Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php foreach ($allMaint as $mt): 
                            $status = $mt['status'] ?? 'Scheduled';
                            $priority = $mt['priority'] ?? 'Routine';
                            $isUrgent = ($priority === 'Urgent / Critical');
                            $isHigh = ($priority === 'High');

                            $statusBadgeClass = ($status === 'Completed') 
                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200' 
                                : (($status === 'In Progress') 
                                    ? 'bg-blue-50 text-[#0091ea] border-blue-200' 
                                    : 'bg-amber-50 text-amber-700 border-amber-200');

                            $priorityBadgeClass = $isUrgent 
                                ? 'bg-rose-100 text-rose-700 border-rose-200' 
                                : ($isHigh ? 'bg-amber-100 text-amber-700 border-amber-200' : 'bg-slate-100 text-slate-600 border-slate-200');

                            $schedDate = !empty($mt['scheduled_date']) ? strtotime($mt['scheduled_date']) : null;
                            $isToday = $schedDate ? (date('Y-m-d', $schedDate) === date('Y-m-d')) : false;
                            $isOverdue = ($status === 'Scheduled' && $schedDate && $schedDate < strtotime(date('Y-m-d')));

                            $hasReadings = !empty($mt['voc_reading']) || !empty($mt['isc_reading']) || !empty($mt['ac_voltage']);
                            $searchData = strtolower($mt['maintenance_code'] . ' ' . $mt['client_name'] . ' ' . ($mt['site_address'] ?? '') . ' ' . ($mt['service_type'] ?? '') . ' ' . ($mt['priority'] ?? '') . ' ' . ($mt['inverter_model'] ?? ''));
                        ?>
                        <tr class="maint-row hover:bg-slate-50/80 transition-colors"
                            data-id="<?php echo $mt['id']; ?>"
                            data-status="<?php echo htmlspecialchars($status); ?>"
                            data-priority="<?php echo htmlspecialchars($priority); ?>"
                            data-search="<?php echo htmlspecialchars($searchData); ?>">
                            
                            <!-- Ticket & Priority -->
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono font-bold text-xs inline-block shadow-xs">
                                    <?php echo htmlspecialchars($mt['maintenance_code']); ?>
                                </span>
                                <div class="mt-1">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-black border <?php echo $priorityBadgeClass; ?>">
                                        <?php echo htmlspecialchars($priority); ?>
                                    </span>
                                </div>
                            </td>

                            <!-- Client & Site Location -->
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-xs sm:text-sm"><?php echo htmlspecialchars($mt['client_name']); ?></div>
                                <div class="text-[11px] text-slate-500 truncate max-w-xs mt-0.5" title="<?php echo htmlspecialchars($mt['site_address'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($mt['site_address'] ?? 'No address recorded'); ?>
                                </div>
                                <div class="flex items-center gap-2 mt-1.5">
                                    <?php if (!empty($mt['client_phone'])): ?>
                                        <a href="tel:<?php echo htmlspecialchars($mt['client_phone']); ?>" class="text-[10px] text-emerald-600 font-bold hover:underline flex items-center gap-0.5">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                            <span><?php echo htmlspecialchars($mt['client_phone']); ?></span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($mt['site_address'])): ?>
                                        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($mt['site_address']); ?>" target="_blank" class="text-[10px] text-[#0091ea] font-bold hover:underline flex items-center gap-0.5">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            <span>Map</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Service Type & Specs -->
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-800"><?php echo htmlspecialchars($mt['service_type']); ?></div>
                                <div class="flex items-center gap-1.5 mt-1">
                                    <span class="px-2 py-0.5 rounded-md bg-blue-50 text-[#0091ea] font-bold text-[10px] border border-blue-100">
                                        <?php echo htmlspecialchars($mt['system_size_kwp']); ?> kWp
                                    </span>
                                    <span class="text-[11px] text-slate-500 truncate max-w-[140px]"><?php echo htmlspecialchars($mt['inverter_model'] ?? 'PV Inverter'); ?></span>
                                </div>
                                <?php if ($hasReadings): ?>
                                    <div class="flex items-center gap-1 mt-1 text-[10px] text-slate-500 font-mono">
                                        <?php if (!empty($mt['voc_reading'])): ?><span>Voc: <?php echo htmlspecialchars($mt['voc_reading']); ?>V</span><?php endif; ?>
                                        <?php if (!empty($mt['isc_reading'])): ?><span class="text-slate-300">&bull;</span><span>Isc: <?php echo htmlspecialchars($mt['isc_reading']); ?>A</span><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Schedule & Timeline -->
                            <td class="py-3.5 px-4 text-slate-600 font-semibold">
                                <div class="flex items-center gap-1.5">
                                    <span><?php echo date('M d, Y', strtotime($mt['scheduled_date'])); ?></span>
                                    <?php if ($isToday): ?>
                                        <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-50 text-rose-600 border border-rose-200">TODAY</span>
                                    <?php elseif ($isOverdue): ?>
                                        <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-100 text-rose-700">OVERDUE</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($status === 'In Progress' && !empty($mt['started_at'])): ?>
                                    <span class="text-[10px] text-[#0091ea] font-medium block mt-0.5">
                                        Started: <?php echo date('h:i A', strtotime($mt['started_at'])); ?>
                                    </span>
                                <?php elseif ($status === 'Completed'): ?>
                                    <span class="text-[10px] text-emerald-600 font-medium block mt-0.5">
                                        Done: <?php echo date('M d', strtotime($mt['completed_date'] ?? $mt['scheduled_date'])); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Status & Inverter Health -->
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-1.5">
                                    <?php if ($status === 'In Progress'): ?>
                                        <span class="w-2 h-2 rounded-full bg-[#0091ea] animate-ping"></span>
                                    <?php endif; ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border <?php echo $statusBadgeClass; ?>">
                                        <?php echo htmlspecialchars($status); ?>
                                    </span>
                                </div>
                                <div class="text-[10px] text-slate-400 mt-1">
                                    Inverter: <span class="font-bold text-slate-600"><?php echo htmlspecialchars($mt['inverter_status'] ?? 'Optimal'); ?></span>
                                </div>
                            </td>

                            <!-- Actions -->
                            <td class="py-3.5 px-4 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <?php if ($status === 'Scheduled'): ?>
                                        <button type="button" 
                                                onclick="startDispatch(<?php echo (int)$mt['id']; ?>, '<?php echo htmlspecialchars($mt['maintenance_code']); ?>')"
                                                title="Check in at site and mark In Progress"
                                                class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs shadow-xs transition-all flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span class="hidden sm:inline">Start Dispatch</span>
                                        </button>
                                    <?php endif; ?>

                                    <button type="button" 
                                            onclick="openInspectionModal(<?php echo htmlspecialchars(json_encode($mt)); ?>)" 
                                            class="px-3 py-1.5 <?php echo ($status === 'In Progress') ? 'bg-gradient-to-r from-blue-600 to-[#0091ea] hover:opacity-95 text-white shadow-xs' : (($status === 'Completed') ? 'bg-slate-100 hover:bg-slate-200 text-slate-700' : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200'); ?> rounded-xl font-bold text-xs transition-all flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        <span><?php echo ($status === 'In Progress') ? 'Checklist / Test' : (($status === 'Completed') ? 'View / Edit' : 'Execute'); ?></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Controls -->
            <div id="maintPaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="text-xs text-slate-500 font-medium">
                    Showing <span id="maintPagStart" class="font-bold text-slate-800">0</span> to <span id="maintPagEnd" class="font-bold text-slate-800">0</span> of <span id="maintPagTotal" class="font-bold text-slate-800">0</span> dispatches
                </div>
                <div class="flex items-center gap-1">
                    <button id="maintPagPrevBtn" onclick="changeStaffMaintPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                        Prev
                    </button>
                    <div id="maintPagNumbers" class="flex gap-1"></div>
                    <button id="maintPagNextBtn" onclick="changeStaffMaintPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                        Next
                    </button>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>

<!-- ============================================== -->
<!-- 5. O&M CHECKLIST & FIELD EXECUTION MODAL       -->
<!-- ============================================== -->
<div id="inspectionModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden" onclick="if(event.target===this) closeInspectionModal()">
    <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col overflow-hidden min-h-0 shadow-2xl border border-slate-200/80 transform scale-95 transition-transform duration-200 ease-out" id="inspectionModalCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <span class="w-3.5 h-3.5 rounded-full bg-rose-500 ring-4 ring-rose-500/20"></span>
                <div>
                    <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                        <span id="inspectModalCode">MNT-0000</span>
                        <span id="inspectModalService" class="text-xs font-semibold text-rose-300">&bull; Cleaning</span>
                    </h3>
                    <p class="text-xs text-slate-300 mt-0.5" id="inspectModalClient">Client Name</p>
                </div>
            </div>
            <button onclick="closeInspectionModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="inspectionForm" onsubmit="handleInspectionSubmit(event)" enctype="multipart/form-data" class="flex-1 flex flex-col min-h-0 overflow-hidden text-xs" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <input type="hidden" name="action" value="save_inspection_results">
            <input type="hidden" name="id" id="inspectRecordId" value="">

            <!-- Scrollable Content Area -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">

            <!-- Site & Contact Quick Banner -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-0.5 min-w-0">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Installation Site</span>
                    <p class="font-bold text-slate-800 text-xs truncate max-w-sm" id="inspectModalAddress">-</p>
                    <p class="text-[11px] text-slate-500" id="inspectModalSpecs">10 kWp &bull; Deye Inverter</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a id="inspectModalPhoneLink" href="tel:" class="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 font-bold text-xs border border-emerald-200 hover:bg-emerald-100 transition-colors flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                        <span>Call</span>
                    </a>
                    <a id="inspectModalMapLink" href="https://maps.google.com" target="_blank" class="px-3 py-1.5 rounded-xl bg-blue-50 text-[#0091ea] font-bold text-xs border border-blue-200 hover:bg-blue-100 transition-colors flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>Maps</span>
                    </a>
                </div>
            </div>

            <!-- Inverter Status & Dispatch Progress State -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Inverter Operational Status</label>
                    <select name="inverter_status" id="inspectInverterStatus" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <option value="Optimal">Optimal (Normal Generation)</option>
                        <option value="Warning">Warning (Minor Code / Thermal)</option>
                        <option value="Critical">Critical (Shutdown / Grid Fault)</option>
                        <option value="Offline">Offline / De-energized</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Dispatch Progress State</label>
                    <select name="ticket_status" id="inspectTicketStatus" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <option value="Scheduled">Scheduled</option>
                        <option value="In Progress">In Progress (Active On Site)</option>
                        <option value="Completed">Completed (Service Verified)</option>
                    </select>
                </div>
            </div>

            <!-- Electrical & Performance Diagnostics (New!) -->
            <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-800 uppercase tracking-wider text-[10px] flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        Electrical & Diagnostic Testing
                    </span>
                    <span class="text-[10px] text-slate-400 font-medium">Multimeter & Array Readings</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">String Voc (Volts)</label>
                        <input type="text" name="voc_reading" id="inspectVoc" placeholder="e.g. 480.5" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">String Isc (Amperes)</label>
                        <input type="text" name="isc_reading" id="inspectIsc" placeholder="e.g. 11.8" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">AC Grid (Volts)</label>
                        <input type="text" name="ac_voltage" id="inspectAcVoltage" placeholder="e.g. 230.2" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Array Soiling</label>
                        <select name="soiling_condition" id="inspectSoiling" class="w-full px-2 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-bold text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0091ea]">
                            <option value="Clean">Clean</option>
                            <option value="Light Dust">Light Dust</option>
                            <option value="Heavy Soiling">Heavy Soiling</option>
                            <option value="Hotspot Risk">Hotspot Risk</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Interactive Multi-Point Checklist -->
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <div>
                        <label class="font-bold text-slate-800 uppercase tracking-wider text-[10px]">O&M Inspection Checklist</label>
                        <span id="checklistProgressText" class="text-[10px] font-bold text-emerald-600 ml-2">0/7 Verified (0%)</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="toggleAllChecklist(true)" class="text-[10px] text-[#0091ea] font-bold hover:underline">Check All</button>
                        <span class="text-slate-300">&bull;</span>
                        <button type="button" onclick="toggleAllChecklist(false)" class="text-[10px] text-slate-400 font-bold hover:underline">Clear</button>
                    </div>
                </div>

                <!-- Progress Bar -->
                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                    <div id="checklistProgressBar" class="h-full bg-emerald-500 transition-all duration-300" style="width: 0%;"></div>
                </div>

                <div id="checklistItemsContainer" class="space-y-1.5 p-3 bg-slate-50/70 border border-slate-200 rounded-2xl max-h-52 overflow-y-auto custom-scrollbar">
                    <!-- Populated dynamically via JS -->
                </div>
            </div>

            <!-- Proof of Service Photo Upload (New!) -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                <div class="flex items-center justify-between">
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px]">Proof of Service Photo (Array Cleanliness / Reading)</label>
                    <span class="text-[10px] text-slate-400">Optional Photo Proof</span>
                </div>
                <div class="flex items-center gap-3">
                    <label class="px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl cursor-pointer transition-colors flex items-center gap-1.5 shrink-0">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>Choose / Snap Photo</span>
                        <input type="file" name="completion_photo" id="inspectPhotoInput" accept="image/*" capture="environment" onchange="previewCompletionPhoto(this)" class="hidden">
                    </label>
                    <div id="photoPreviewContainer" class="hidden items-center gap-2">
                        <img id="completionPhotoPreview" src="" alt="Proof Preview" class="w-10 h-10 object-cover rounded-lg border border-slate-200">
                        <span id="photoPreviewName" class="text-[11px] text-slate-600 font-medium truncate max-w-[180px]">Photo selected</span>
                    </div>
                    <div id="existingPhotoContainer" class="hidden items-center gap-2">
                        <a id="existingPhotoLink" href="" target="_blank" class="text-[11px] font-bold text-[#0091ea] hover:underline flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            <span>View Existing Photo</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Technician Notes -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Field Findings & Diagnostic Observations</label>
                <textarea name="technician_notes" id="inspectTechNotes" rows="2" placeholder="Record string Voc readings, inverter error codes resolved, or actions taken..." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:ring-2 focus:ring-[#0091ea] resize-none"></textarea>
            </div>

            <!-- Recommendations -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Recommendations for Next Service Visit</label>
                <input type="text" name="recommendations" id="inspectRecommendations" placeholder="e.g. Schedule next cleaning in 6 months; monitor string 2 MC4 connector" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:ring-2 focus:ring-[#0091ea]">
            </div>

            <!-- Quick Mark Completed Checkbox -->
            <label class="flex items-center gap-2.5 p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/80 cursor-pointer hover:bg-emerald-50 transition-colors">
                <input type="checkbox" name="mark_completed" id="inspectMarkCompleted" value="1" onchange="syncStatusWithCompleted(this.checked)" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300">
                <div>
                    <span class="text-xs font-bold text-emerald-900 block leading-tight">Mark Dispatch as Completed</span>
                    <span class="text-[10px] text-emerald-700">Records completion timestamp and notifies project administration.</span>
                </div>
            </label>
        </div>

        <!-- Modal Action Buttons (Pinned Footer) -->
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <button type="button" onclick="closeInspectionModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl font-bold text-xs transition-colors">
                Close
            </button>
            <button type="submit" id="saveChecklistBtn" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black text-xs rounded-xl shadow-lg shadow-emerald-500/20 transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                <span>Save Inspection & Dispatches</span>
            </button>
        </div>
    </form>
</div>
</div>

<script>
    let staffMaintStatus = 'ALL';
    let staffMaintPage = 1;
    const staffMaintPerPage = 10;
    let matchingStaffMaint = [];

    const defaultOandMChecklist = [
        { task: 'PV Array Surface Wash & Dust Removal', done: false },
        { task: 'Voc & Isc String Voltage/Current Testing', done: false },
        { task: 'Inverter Thermal Fins & Air Filter Cleaning', done: false },
        { task: 'MC4 Connectors & DC Cable Dressing Inspection', done: false },
        { task: 'Grounding Continuity & Surge Arrester (SPD) Check', done: false },
        { task: 'Battery LiFePO4 State of Health (SOH) & BMS Cell Balance', done: false },
        { task: 'AC Circuit Breakers & Isolator Contact Resistance Check', done: false }
    ];

    function setStaffMaintStatus(status) {
        staffMaintStatus = status;
        document.querySelectorAll('.maint-tab').forEach(tab => {
            tab.className = 'maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200';
        });
        const activeTab = document.getElementById(`mTab-${status}`);
        if (activeTab) {
            activeTab.className = 'maint-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs';
        }
        staffMaintPage = 1;
        applyStaffMaintFilters();
    }

    function applyStaffMaintFilters() {
        const query = (document.getElementById('maintSearchInput')?.value || '').toLowerCase().trim();
        const allRows = Array.from(document.querySelectorAll('.maint-row'));

        matchingStaffMaint = allRows.filter(row => {
            const status = row.getAttribute('data-status') || '';
            const priority = row.getAttribute('data-priority') || '';
            const searchData = row.getAttribute('data-search') || '';

            let matchStatus = true;
            if (staffMaintStatus === 'URGENT') {
                matchStatus = (priority === 'Urgent / Critical' || priority === 'High');
            } else if (staffMaintStatus !== 'ALL') {
                matchStatus = (status === staffMaintStatus);
            }

            const matchSearch = (query === '' || searchData.includes(query));
            return matchStatus && matchSearch;
        });

        const total = matchingStaffMaint.length;
        const totalPages = Math.ceil(total / staffMaintPerPage) || 1;
        if (staffMaintPage > totalPages) staffMaintPage = totalPages;
        if (staffMaintPage < 1) staffMaintPage = 1;

        allRows.forEach(el => el.style.display = 'none');

        const start = (staffMaintPage - 1) * staffMaintPerPage;
        const end = Math.min(start + staffMaintPerPage, total);

        for (let i = start; i < end; i++) {
            if (matchingStaffMaint[i]) {
                matchingStaffMaint[i].style.display = '';
            }
        }

        // Update Pagination Info
        const pagStart = document.getElementById('maintPagStart');
        const pagEnd = document.getElementById('maintPagEnd');
        const pagTotal = document.getElementById('maintPagTotal');
        const prevBtn = document.getElementById('maintPagPrevBtn');
        const nextBtn = document.getElementById('maintPagNextBtn');

        if (pagStart) pagStart.textContent = total > 0 ? (start + 1) : 0;
        if (pagEnd) pagEnd.textContent = end;
        if (pagTotal) pagTotal.textContent = total;

        if (prevBtn) prevBtn.disabled = (staffMaintPage <= 1);
        if (nextBtn) nextBtn.disabled = (staffMaintPage >= totalPages || total === 0);

        renderStaffMaintPaginationButtons(totalPages);
    }

    function changeStaffMaintPage(delta) {
        staffMaintPage += delta;
        applyStaffMaintFilters();
    }

    function setStaffMaintPage(page) {
        staffMaintPage = page;
        applyStaffMaintFilters();
    }

    function renderStaffMaintPaginationButtons(totalPages) {
        const container = document.getElementById('maintPagNumbers');
        if (!container) return;
        container.innerHTML = '';

        if (totalPages <= 1) return;

        let startPage = Math.max(1, staffMaintPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.onclick = () => setStaffMaintPage(i);
            btn.className = `w-8 h-8 rounded-lg font-bold text-xs flex items-center justify-center transition-colors ${
                i === staffMaintPage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
            }`;
            container.appendChild(btn);
        }
    }

    // ==============================================
    // ONE-CLICK START DISPATCH
    // ==============================================
    function startDispatch(id, code) {
        const doStart = async () => {
            try {
                const formData = new FormData();
                formData.append('action', 'start_dispatch');
                formData.append('id', id);

                const res = await fetch('../admin/api/manage_maintenance.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();

                if (data.success) {
                    if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.success({
                            title: 'Dispatch Started',
                            message: data.message || `Ticket ${code} is now In Progress.`,
                            onConfirm: () => window.location.reload()
                        });
                    } else if (typeof Toast !== 'undefined') {
                        Toast.fire({ icon: 'success', title: data.message });
                        setTimeout(() => window.location.reload(), 1200);
                    } else {
                        window.location.reload();
                    }
                } else {
                    if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.error({
                            title: 'Could Not Start',
                            message: data.message || 'Unable to update dispatch status.'
                        });
                    }
                }
            } catch(e) {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Network Error', message: 'Could not connect to maintenance server.' });
                }
            }
        };

        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.confirm({
                title: 'Start Service Dispatch?',
                message: `Check in at site for ticket ${code}? This logs your start time and marks status as In Progress.`,
                confirmText: 'Yes, Start Dispatch',
                cancelText: 'Cancel',
                icon: 'question',
                onConfirm: doStart
            });
        } else {
            doStart();
        }
    }

    // ==============================================
    // MODAL OPERATIONS
    // ==============================================
    function openInspectionModal(mt) {
        document.getElementById('inspectRecordId').value = mt.id || '';
        document.getElementById('inspectModalCode').textContent = mt.maintenance_code || 'MNT-000';
        document.getElementById('inspectModalService').textContent = `• ${mt.service_type || 'Cleaning'}`;
        document.getElementById('inspectModalClient').textContent = mt.client_name || 'Client';
        document.getElementById('inspectModalAddress').textContent = mt.site_address || 'Address unlisted';
        document.getElementById('inspectModalSpecs').textContent = `${mt.system_size_kwp || '0.00'} kWp • ${mt.inverter_model || 'PV Inverter'}`;

        const phoneLink = document.getElementById('inspectModalPhoneLink');
        if (phoneLink) phoneLink.href = mt.client_phone ? `tel:${mt.client_phone}` : '#';

        const mapLink = document.getElementById('inspectModalMapLink');
        if (mapLink) mapLink.href = mt.site_address ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(mt.site_address)}` : '#';

        document.getElementById('inspectInverterStatus').value = mt.inverter_status || 'Optimal';
        document.getElementById('inspectTicketStatus').value = mt.status || 'Scheduled';
        document.getElementById('inspectTechNotes').value = mt.technician_notes || '';
        document.getElementById('inspectRecommendations').value = mt.recommendations || '';

        // Diagnostics
        document.getElementById('inspectVoc').value = mt.voc_reading || '';
        document.getElementById('inspectIsc').value = mt.isc_reading || '';
        document.getElementById('inspectAcVoltage').value = mt.ac_voltage || '';
        document.getElementById('inspectSoiling').value = mt.soiling_condition || 'Clean';

        // Completed checkbox
        const markCompBox = document.getElementById('inspectMarkCompleted');
        if (markCompBox) markCompBox.checked = (mt.status === 'Completed');

        // Photo Preview reset
        document.getElementById('inspectPhotoInput').value = '';
        const prevContainer = document.getElementById('photoPreviewContainer');
        const existContainer = document.getElementById('existingPhotoContainer');
        if (prevContainer) prevContainer.classList.add('hidden');

        if (existContainer) {
            if (mt.completion_photo) {
                existContainer.classList.remove('hidden');
                document.getElementById('existingPhotoLink').href = '../' + mt.completion_photo;
            } else {
                existContainer.classList.add('hidden');
            }
        }

        // Populate Checklist
        let checklistData = [];
        try {
            if (mt.checklist_json) {
                checklistData = (typeof mt.checklist_json === 'string') ? JSON.parse(mt.checklist_json) : mt.checklist_json;
            }
        } catch(e) {}
        if (!Array.isArray(checklistData) || checklistData.length === 0) {
            checklistData = defaultOandMChecklist;
        }

        const container = document.getElementById('checklistItemsContainer');
        container.innerHTML = checklistData.map((item, idx) => `
            <label class="flex items-center gap-2.5 p-2 rounded-xl bg-white border border-slate-200/80 cursor-pointer hover:bg-slate-50 transition-colors">
                <input type="checkbox" name="checklist[${idx}][done]" value="1" ${item.done ? 'checked' : ''} onchange="updateChecklistProgress()" class="chk-item w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300">
                <input type="hidden" name="checklist[${idx}][task]" value="${escapeHtml(item.task)}">
                <span class="chk-label text-xs font-semibold text-slate-800 ${item.done ? 'line-through text-slate-400' : ''}">${escapeHtml(item.task)}</span>
            </label>
        `).join('');

        updateChecklistProgress();

        const modal = document.getElementById('inspectionModal');
        const card = document.getElementById('inspectionModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (card) setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeInspectionModal() {
        const modal = document.getElementById('inspectionModal');
        const card = document.getElementById('inspectionModalCard');
        if (card) card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 150);
    }

    // Global Escape Key Listener
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeInspectionModal();
        }
    });

    function previewCompletionPhoto(input) {
        if (input.files && input.files[0]) {
            const file = input.files[0];
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.getElementById('completionPhotoPreview');
                const nameSpan = document.getElementById('photoPreviewName');
                const container = document.getElementById('photoPreviewContainer');
                if (img) img.src = e.target.result;
                if (nameSpan) nameSpan.textContent = file.name;
                if (container) container.classList.remove('hidden');
            };
            reader.readAsDataURL(file);
        }
    }

    function updateChecklistProgress() {
        const checkboxes = Array.from(document.querySelectorAll('.chk-item'));
        const total = checkboxes.length;
        const checked = checkboxes.filter(cb => cb.checked).length;
        const pct = total > 0 ? Math.round((checked / total) * 100) : 0;

        const progressText = document.getElementById('checklistProgressText');
        const progressBar = document.getElementById('checklistProgressBar');

        if (progressText) progressText.textContent = `${checked}/${total} Verified (${pct}%)`;
        if (progressBar) progressBar.style.width = `${pct}%`;

        // Update strikethroughs
        checkboxes.forEach(cb => {
            const label = cb.closest('label')?.querySelector('.chk-label');
            if (label) {
                if (cb.checked) {
                    label.classList.add('line-through', 'text-slate-400');
                } else {
                    label.classList.remove('line-through', 'text-slate-400');
                }
            }
        });
    }

    function toggleAllChecklist(done) {
        document.querySelectorAll('.chk-item').forEach(cb => {
            cb.checked = done;
        });
        updateChecklistProgress();
    }

    function syncStatusWithCompleted(isCompleted) {
        const statusSelect = document.getElementById('inspectTicketStatus');
        if (statusSelect) {
            statusSelect.value = isCompleted ? 'Completed' : 'In Progress';
        }
    }

    async function handleInspectionSubmit(e) {
        e.preventDefault();
        const form = document.getElementById('inspectionForm');
        const submitBtn = document.getElementById('saveChecklistBtn');
        const formData = new FormData(form);

        submitBtn.disabled = true;
        submitBtn.innerHTML = `
            <svg class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
            <span>Saving Results...</span>
        `;

        try {
            const res = await fetch('../admin/api/manage_maintenance.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.success) {
                closeInspectionModal();
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success({
                        title: 'Inspection Saved',
                        message: data.message || 'Checklist, diagnostic readings, and field notes recorded successfully.',
                        onConfirm: () => window.location.reload()
                    });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    window.location.reload();
                }
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({
                        title: 'Save Failed',
                        message: data.message || 'Unable to update inspection results.'
                    });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message || 'Error saving inspection.' });
                }
            }
        } catch(err) {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error({
                    title: 'Network Error',
                    message: 'Could not connect to the maintenance server.'
                });
            }
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = `
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                <span>Save Inspection & Dispatches</span>
            `;
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    document.addEventListener('DOMContentLoaded', () => {
        applyStaffMaintFilters();
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
