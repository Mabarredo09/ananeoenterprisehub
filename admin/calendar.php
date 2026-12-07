<?php
// admin/calendar.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
$pageTitle = 'Schedule & Installation Calendar - Ananeo Hub';

// Current month/year filter
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');

if ($month < 1) { $month = 12; $year--; }
if ($month > 12) { $month = 1; $year++; }

// Handle Delete Event
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_calendar_event') {
    $eventId = (int)($_POST['event_id'] ?? 0);
    if ($eventId > 0) {
        $conn->query("DELETE FROM calendar_events WHERE id = {$eventId}");
    }
    header("Location: calendar.php?year={$year}&month={$month}");
    exit;
}

// Handle Add Custom Event Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_calendar_event') {
    $title = trim($_POST['title'] ?? '');
    $eventType = trim($_POST['event_type'] ?? 'Installation');
    $projectId = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
    $startDate = !empty($_POST['start_date']) ? date('Y-m-d H:i:s', strtotime($_POST['start_date'])) : date('Y-m-d 08:00:00');
    $endDate = !empty($_POST['end_date']) ? date('Y-m-d H:i:s', strtotime($_POST['end_date'])) : null;
    $location = trim($_POST['location'] ?? '');
    $desc = trim($_POST['description'] ?? '');

    $projectCode = null;
    $projectCrew = null;
    if ($projectId) {
        $pRes = $conn->query("SELECT project_code, site_address, assigned_crew_json FROM solar_projects WHERE id = {$projectId} LIMIT 1");
        if ($pRes && $pRow = $pRes->fetch_assoc()) {
            $projectCode = $pRow['project_code'];
            $projectCrew = $pRow['assigned_crew_json'];
            if (empty($location)) {
                $location = $pRow['site_address'] ?? '';
            }
        }
    }

    $assignedCrewJson = null;
    if (!empty($_POST['crew_ids']) && is_array($_POST['crew_ids'])) {
        $crewArr = [];
        $ids = array_map('intval', $_POST['crew_ids']);
        if (!empty($ids)) {
            $idsList = implode(',', $ids);
            $uRes = $conn->query("SELECT id, username, first_name, last_name, position FROM users WHERE id IN ({$idsList})");
            if ($uRes) {
                while ($u = $uRes->fetch_assoc()) {
                    $crewArr[] = [
                        'id' => (int)$u['id'],
                        'name' => trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: $u['username'],
                        'position' => $u['position'] ?? 'Technician'
                    ];
                }
            }
        }
        if (!empty($crewArr)) {
            $assignedCrewJson = json_encode($crewArr);
        }
    }

    if (empty($assignedCrewJson) && !empty($projectCrew)) {
        $assignedCrewJson = $projectCrew;
    }

    if (!empty($title)) {
        $stmt = $conn->prepare("INSERT INTO calendar_events (project_id, project_code, title, event_type, start_date, end_date, location, assigned_crew_json, description, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed')");
        if ($stmt) {
            $stmt->bind_param("issssssss", $projectId, $projectCode, $title, $eventType, $startDate, $endDate, $location, $assignedCrewJson, $desc);
            $stmt->execute();
            $stmt->close();
        }
    }
    header("Location: calendar.php?year=" . date('Y', strtotime($startDate)) . "&month=" . date('n', strtotime($startDate)));
    exit;
}

// Prev and Next month navigation parameters
$prevMonth = $month - 1; $prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }
$nextMonth = $month + 1; $nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

$firstDayOfMonth = mktime(0, 0, 0, $month, 1, $year);
$daysInMonth = (int)date('t', $firstDayOfMonth);
$monthName = date('F', $firstDayOfMonth);
$dayOfWeek = (int)date('w', $firstDayOfMonth); // 0 (Sun) to 6 (Sat)

// Fetch all events for this month
$startDateStr = date('Y-m-01 00:00:00', $firstDayOfMonth);
$endDateStr = date('Y-m-t 23:59:59', $firstDayOfMonth);

$eventsRes = $conn->query("
    SELECT ce.*, sp.client_name, sp.client_phone, sp.system_size_kwp, sp.system_type, sp.site_address AS prj_address, sp.assigned_crew_json AS prj_crew 
    FROM calendar_events ce
    LEFT JOIN solar_projects sp ON ce.project_id = sp.id
    WHERE ce.start_date BETWEEN '{$startDateStr}' AND '{$endDateStr}'
    ORDER BY ce.start_date ASC
");

$eventsByDay = [];
$allEvents = [];
$scheduledProjectIds = [];

if ($eventsRes) {
    while ($ev = $eventsRes->fetch_assoc()) {
        $dayNum = (int)date('j', strtotime($ev['start_date']));
        $eventsByDay[$dayNum][] = $ev;
        $allEvents[] = $ev;
        if (!empty($ev['project_id'])) {
            $scheduledProjectIds[(int)$ev['project_id']] = true;
        }
    }
}

// Ensure 100% synchronization: Fetch active solar projects with a target_install_date in this month
// that do not already have an entry in calendar_events so that no scheduled installs are missed
$targetStart = date('Y-m-01', $firstDayOfMonth);
$targetEnd = date('Y-m-t', $firstDayOfMonth);
$syncProjectsRes = $conn->query("
    SELECT id, project_code, client_name, client_phone, site_address, system_size_kwp, system_type, target_install_date, assigned_crew_json 
    FROM solar_projects 
    WHERE target_install_date BETWEEN '{$targetStart}' AND '{$targetEnd}'
");

if ($syncProjectsRes) {
    while ($sp = $syncProjectsRes->fetch_assoc()) {
        $spId = (int)$sp['id'];
        if (!isset($scheduledProjectIds[$spId]) && !empty($sp['target_install_date'])) {
            $synthDate = $sp['target_install_date'] . ' 08:00:00';
            $synthEndDate = $sp['target_install_date'] . ' 17:00:00';
            $dayNum = (int)date('j', strtotime($synthDate));
            $synthEvent = [
                'id' => 0,
                'project_id' => $spId,
                'project_code' => $sp['project_code'],
                'title' => "Installation: " . $sp['client_name'] . " (" . number_format((float)$sp['system_size_kwp'], 2) . " kWp)",
                'event_type' => 'Installation',
                'start_date' => $synthDate,
                'end_date' => $synthEndDate,
                'location' => $sp['site_address'],
                'assigned_crew_json' => $sp['assigned_crew_json'],
                'description' => "Project: {$sp['project_code']} | Client: {$sp['client_name']}\nSystem: {$sp['system_size_kwp']} kWp {$sp['system_type']}\nAddress: {$sp['site_address']}",
                'status' => 'Confirmed',
                'client_name' => $sp['client_name'],
                'client_phone' => $sp['client_phone'],
                'system_size_kwp' => $sp['system_size_kwp'],
                'system_type' => $sp['system_type'],
                'prj_address' => $sp['site_address'],
                'prj_crew' => $sp['assigned_crew_json'],
                'is_synced_project' => 1
            ];
            $eventsByDay[$dayNum][] = $synthEvent;
            $allEvents[] = $synthEvent;
        }
    }
}

// Sort allEvents chronologically
usort($allEvents, function($a, $b) {
    return strtotime($a['start_date']) <=> strtotime($b['start_date']);
});

// Compute Category Statistics
$totalEventsCount = count($allEvents);
$installCount = 0;
$surveyCount = 0;
$maintCount = 0;
$commCount = 0;
$meetingCount = 0;
$todayDateStr = date('Y-m-d');
$todayEventsCount = 0;

foreach ($allEvents as $ev) {
    $t = strtolower($ev['event_type'] ?? '');
    if (strpos($t, 'install') !== false) {
        $installCount++;
    } elseif (strpos($t, 'survey') !== false) {
        $surveyCount++;
    } elseif (strpos($t, 'maint') !== false) {
        $maintCount++;
    } elseif (strpos($t, 'commiss') !== false) {
        $commCount++;
    } else {
        $meetingCount++;
    }
    if (substr($ev['start_date'], 0, 10) === $todayDateStr) {
        $todayEventsCount++;
    }
}

// Fetch Users for Event Crew Assignment
$crewUsersRes = $conn->query("SELECT id, username, first_name, last_name, position, role FROM users WHERE role IN ('technician', 'engineer', 'staff', 'admin') ORDER BY first_name ASC");
$crewUsers = [];
if ($crewUsersRes) {
    while ($u = $crewUsersRes->fetch_assoc()) $crewUsers[] = $u;
}

// Fetch Projects for quick linking
$projectsRes = $conn->query("SELECT id, project_code, client_name, site_address, system_size_kwp, system_type FROM solar_projects ORDER BY created_at DESC LIMIT 50");
$projectsList = [];
if ($projectsRes) {
    while ($p = $projectsRes->fetch_assoc()) $projectsList[] = $p;
}

require_once 'includes/header.php';
?>

<div class="space-y-5 sm:space-y-6">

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
                <span class="text-slate-500">Operations & Logistics</span>
                <span>/</span>
                <span class="text-[#0091ea] font-black uppercase tracking-wider">Calendar Hub</span>
            </div>
            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Schedule Calendar</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-blue-50 text-[#0091ea] border border-blue-200">
                    <?php echo $totalEventsCount; ?> <?php echo $totalEventsCount === 1 ? 'Event' : 'Events'; ?>
                </span>
                <?php if ($todayEventsCount > 0): ?>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span><?php echo $todayEventsCount; ?> Today</span>
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-slate-500 text-xs sm:text-sm mt-1 max-w-3xl">
                Dispatch operations calendar coordinating field installations, site surveys, commissioning, and preventive maintenance.
            </p>
        </div>

        <!-- Navigation & Action Controls -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Month Stepper -->
            <div class="flex items-center bg-white border border-slate-200/90 rounded-xl p-1 shadow-soft-sm">
                <a href="calendar.php?year=<?php echo $prevYear; ?>&month=<?php echo $prevMonth; ?>" 
                   class="p-2 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition-colors btn-press" title="Previous Month">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <span class="px-3 text-xs font-black text-slate-900 uppercase tracking-wider font-mono select-none">
                    <?php echo $monthName . ' ' . $year; ?>
                </span>
                <a href="calendar.php?year=<?php echo $nextYear; ?>&month=<?php echo $nextMonth; ?>" 
                   class="p-2 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition-colors btn-press" title="Next Month">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>

            <!-- Today Shortcut -->
            <a href="calendar.php" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl border border-slate-200/90 shadow-soft-sm transition-all btn-press">
                Today
            </a>

            <!-- New Event Trigger -->
            <button onclick="openAddEventModal()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs hover:shadow-md transition-all btn-press">
                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                <span>+ Schedule Event</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. MONTHLY KPI METRICS CARDS                   -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <!-- Card 1: Total Month Events -->
        <div class="layer-surface p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white flex items-center justify-between">
            <div>
                <p class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400 font-mono">Monthly Dispatches</p>
                <h3 class="text-xl sm:text-2xl font-black text-slate-900 mt-1 tabular-nums font-mono"><?php echo $totalEventsCount; ?></h3>
                <p class="text-[10px] sm:text-[11px] text-slate-500 mt-0.5"><?php echo $monthName . ' ' . $year; ?></p>
            </div>
            <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-blue-50 border border-blue-100 flex items-center justify-center text-[#0091ea] shadow-inner shrink-0">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </div>
        </div>

        <!-- Card 2: Installations -->
        <div class="layer-surface p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white flex items-center justify-between">
            <div>
                <p class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400 font-mono">Solar Installs</p>
                <h3 class="text-xl sm:text-2xl font-black text-emerald-600 mt-1 tabular-nums font-mono"><?php echo $installCount; ?></h3>
                <p class="text-[10px] sm:text-[11px] text-emerald-700 font-semibold mt-0.5">Active EPC crew</p>
            </div>
            <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-600 shadow-inner shrink-0">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </div>
        </div>

        <!-- Card 3: Site Surveys -->
        <div class="layer-surface p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white flex items-center justify-between">
            <div>
                <p class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400 font-mono">Site Surveys</p>
                <h3 class="text-xl sm:text-2xl font-black text-amber-600 mt-1 tabular-nums font-mono"><?php echo $surveyCount; ?></h3>
                <p class="text-[10px] sm:text-[11px] text-amber-700 font-semibold mt-0.5">Roof & electrical audits</p>
            </div>
            <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-amber-50 border border-amber-100 flex items-center justify-center text-amber-600 shadow-inner shrink-0">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
            </div>
        </div>

        <!-- Card 4: Maintenance & Commissioning -->
        <div class="layer-surface p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white flex items-center justify-between">
            <div>
                <p class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400 font-mono">O&M & Commission</p>
                <h3 class="text-xl sm:text-2xl font-black text-rose-600 mt-1 tabular-nums font-mono"><?php echo $maintCount + $commCount; ?></h3>
                <p class="text-[10px] sm:text-[11px] text-rose-700 font-semibold mt-0.5"><?php echo $maintCount; ?> O&M &bull; <?php echo $commCount; ?> Grid On</p>
            </div>
            <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl sm:rounded-2xl bg-rose-50 border border-rose-100 flex items-center justify-center text-rose-600 shadow-inner shrink-0">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. UNIFIED ACTION TOOLBAR & VIEW SWITCHER      -->
    <!-- ============================================== -->
    <div class="layer-surface p-3.5 sm:p-4 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4">
        
        <!-- Category Filter Chips -->
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 custom-scrollbar-none text-xs shrink-0 w-full md:w-auto">
            <button type="button" onclick="setCalendarCategoryFilter('all', this)" class="cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-2xs btn-press whitespace-nowrap">
                All <span class="font-mono text-[11px] opacity-80 ml-1"><?php echo $totalEventsCount; ?></span>
            </button>
            <button type="button" onclick="setCalendarCategoryFilter('installation', this)" class="cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap">
                <span class="inline-block w-2 h-2 rounded-full bg-emerald-500 mr-1.5"></span>
                Installs <span class="font-mono text-[11px] opacity-70 ml-1"><?php echo $installCount; ?></span>
            </button>
            <button type="button" onclick="setCalendarCategoryFilter('survey', this)" class="cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap">
                <span class="inline-block w-2 h-2 rounded-full bg-amber-500 mr-1.5"></span>
                Surveys <span class="font-mono text-[11px] opacity-70 ml-1"><?php echo $surveyCount; ?></span>
            </button>
            <button type="button" onclick="setCalendarCategoryFilter('maintenance', this)" class="cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap">
                <span class="inline-block w-2 h-2 rounded-full bg-rose-500 mr-1.5"></span>
                Maintenance <span class="font-mono text-[11px] opacity-70 ml-1"><?php echo $maintCount; ?></span>
            </button>
            <button type="button" onclick="setCalendarCategoryFilter('commissioning', this)" class="cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap">
                <span class="inline-block w-2 h-2 rounded-full bg-purple-500 mr-1.5"></span>
                Commissioning <span class="font-mono text-[11px] opacity-70 ml-1"><?php echo $commCount; ?></span>
            </button>
            <button type="button" onclick="setCalendarCategoryFilter('meeting', this)" class="cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap">
                <span class="inline-block w-2 h-2 rounded-full bg-blue-500 mr-1.5"></span>
                Meetings
            </button>
        </div>

        <!-- Right Side: Search Input & View Switcher -->
        <div class="flex items-center gap-2.5 w-full md:w-auto justify-between md:justify-end">
            <!-- Search Bar -->
            <div class="relative flex-1 md:w-64">
                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </span>
                <input type="text" id="calendarSearchInput" oninput="applyCalendarFilters()" placeholder="Search title, client, or crew..." 
                       class="w-full h-9 pl-9 pr-3 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 outline-none transition-all">
            </div>

            <!-- View Switcher Segmented Control (Month Grid vs Agenda List) -->
            <div class="inline-flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/90 shrink-0">
                <button type="button" onclick="switchCalendarView('grid')" id="viewBtnGrid" class="px-2.5 sm:px-3 py-1 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-2xs btn-press inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    <span class="hidden sm:inline">Month Grid</span>
                </button>
                <button type="button" onclick="switchCalendarView('agenda')" id="viewBtnAgenda" class="px-2.5 sm:px-3 py-1 rounded-lg text-xs font-bold transition-all text-slate-600 hover:text-slate-900 btn-press inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                    <span>Schedule List</span>
                </button>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 4. VIEW 1: CALENDAR MONTH GRID                 -->
    <!-- ============================================== -->
    <div id="calendarMonthView" class="bg-white rounded-3xl shadow-soft-sm border border-slate-200/90 overflow-hidden transition-all duration-300">
        <!-- Weekday Headers -->
        <div class="grid grid-cols-7 text-center font-bold text-xs uppercase tracking-wider text-slate-500 bg-slate-50 border-b border-slate-200 py-3">
            <span class="text-rose-600 font-extrabold">Sun</span>
            <span>Mon</span>
            <span>Tue</span>
            <span>Wed</span>
            <span>Thu</span>
            <span>Fri</span>
            <span class="text-blue-600 font-extrabold">Sat</span>
        </div>

        <!-- Days Grid -->
        <div class="grid grid-cols-7 auto-rows-fr divide-x divide-y divide-slate-100 bg-slate-50/20">
            <?php
            // Empty cells before the 1st day
            for ($i = 0; $i < $dayOfWeek; $i++): ?>
                <div class="min-h-[110px] sm:min-h-[125px] p-2 bg-slate-50/40"></div>
            <?php endfor; ?>

            <?php
            $todayY = (int)date('Y');
            $todayM = (int)date('n');
            $todayD = (int)date('j');

            for ($d = 1; $d <= $daysInMonth; $d++):
                $isToday = ($year === $todayY && $month === $todayM && $d === $todayD);
                $dayEvents = $eventsByDay[$d] ?? [];
                $dayDateStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
            ?>
                <div class="min-h-[110px] sm:min-h-[125px] p-2 transition-colors hover:bg-slate-50/80 flex flex-col justify-between group relative <?php echo $isToday ? 'bg-blue-50/30 ring-2 ring-[#0091ea]/40 ring-inset' : 'bg-white'; ?>">
                    <div class="flex items-center justify-between mb-1">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold text-xs <?php echo $isToday ? 'bg-[#0091ea] text-white font-black shadow-2xs' : 'text-slate-700 font-mono'; ?>">
                            <?php echo $d; ?>
                        </span>
                        
                        <div class="flex items-center gap-1">
                            <?php if (!empty($dayEvents)): ?>
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                            <?php endif; ?>
                            <button onclick="openAddEventModal('<?php echo $dayDateStr; ?>')" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-[#0091ea] hover:bg-slate-100 rounded-lg transition-all" title="Add event on <?php echo $dayDateStr; ?>">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Events for this day -->
                    <div class="space-y-1 flex-1 overflow-y-auto max-h-24 sm:max-h-28 custom-scrollbar">
                        <?php foreach ($dayEvents as $ev): 
                            $crew = json_decode($ev['assigned_crew_json'] ?? '[]', true);
                            if (empty($crew) && !empty($ev['prj_crew'])) {
                                $crew = json_decode($ev['prj_crew'], true);
                            }
                            $crew = is_array($crew) ? $crew : [];

                            $type = $ev['event_type'] ?? 'Installation';
                            $typeLower = strtolower($type);
                            $colorClass = 'bg-emerald-50 text-emerald-800 border-emerald-200/80 hover:bg-emerald-100';
                            $dotColor = 'bg-emerald-500';

                            if (strpos($typeLower, 'maint') !== false) {
                                $colorClass = 'bg-rose-50 text-rose-800 border-rose-200/80 hover:bg-rose-100';
                                $dotColor = 'bg-rose-500';
                            } elseif (strpos($typeLower, 'survey') !== false) {
                                $colorClass = 'bg-amber-50 text-amber-800 border-amber-200/80 hover:bg-amber-100';
                                $dotColor = 'bg-amber-500';
                            } elseif (strpos($typeLower, 'commiss') !== false) {
                                $colorClass = 'bg-purple-50 text-purple-800 border-purple-200/80 hover:bg-purple-100';
                                $dotColor = 'bg-purple-500';
                            } elseif (strpos($typeLower, 'meet') !== false) {
                                $colorClass = 'bg-blue-50 text-blue-800 border-blue-200/80 hover:bg-blue-100';
                                $dotColor = 'bg-blue-500';
                            }

                            // Effective location & payload
                            $effectiveLocation = $ev['location'] ?: ($ev['prj_address'] ?? '');
                            $evPayload = array_merge($ev, [
                                'effective_location' => $effectiveLocation,
                                'effective_crew' => $crew
                            ]);

                            $searchMeta = strtolower(($ev['title'] ?? '') . ' ' . ($ev['client_name'] ?? '') . ' ' . ($ev['project_code'] ?? '') . ' ' . $effectiveLocation . ' ' . $type);
                        ?>
                            <button onclick="inspectEvent(<?php echo htmlspecialchars(json_encode($evPayload)); ?>)" 
                                    class="calendar-event-chip w-full text-left p-1.5 rounded-lg border text-[11px] font-bold transition-all truncate block shadow-2xs <?php echo $colorClass; ?>"
                                    data-category="<?php echo htmlspecialchars($typeLower); ?>"
                                    data-search="<?php echo htmlspecialchars($searchMeta); ?>">
                                <div class="truncate leading-tight flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full <?php echo $dotColor; ?> shrink-0"></span>
                                    <span class="truncate"><?php echo htmlspecialchars($ev['title']); ?></span>
                                </div>
                                <div class="flex items-center justify-between text-[10px] opacity-80 mt-0.5 pl-3 font-mono">
                                    <span><?php echo date('g:i A', strtotime($ev['start_date'])); ?></span>
                                    <?php if (!empty($crew)): ?>
                                        <span class="font-sans font-semibold"><?php echo count($crew); ?> crew</span>
                                    <?php endif; ?>
                                </div>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endfor; ?>

            <?php
            // Trailing empty cells to fill the row
            $totalCells = $dayOfWeek + $daysInMonth;
            $remainder = (7 - ($totalCells % 7)) % 7;
            for ($j = 0; $j < $remainder; $j++): ?>
                <div class="min-h-[110px] sm:min-h-[125px] p-2 bg-slate-50/40"></div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 5. VIEW 2: SCHEDULE / AGENDA LIST FEED         -->
    <!-- Mobile-First Chronological Feed                -->
    <!-- ============================================== -->
    <div id="calendarAgendaView" class="hidden space-y-4 transition-all duration-300">
        <?php if (empty($allEvents)): ?>
            <div class="layer-surface p-10 text-center rounded-3xl border border-slate-200/90 bg-white">
                <div class="w-14 h-14 rounded-2xl bg-blue-50 text-[#0091ea] flex items-center justify-center mx-auto mb-3 border border-blue-100">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
                <h4 class="font-bold text-slate-900 text-sm">No scheduled events for <?php echo $monthName . ' ' . $year; ?></h4>
                <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">Create an installation, site survey, or maintenance booking to populate this month's operations agenda.</p>
                <button type="button" onclick="openAddEventModal()" class="mt-4 h-9 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition-colors btn-press inline-flex items-center gap-1.5 shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                    <span>Schedule First Event</span>
                </button>
            </div>
        <?php else: ?>
            <?php
            // Group events by date (Y-m-d)
            $eventsByDateGroup = [];
            foreach ($allEvents as $ev) {
                $dGroup = substr($ev['start_date'], 0, 10);
                $eventsByDateGroup[$dGroup][] = $ev;
            }
            ksort($eventsByDateGroup);

            foreach ($eventsByDateGroup as $dateKey => $groupEvents):
                $groupTimestamp = strtotime($dateKey);
                $groupDayName = date('l', $groupTimestamp);
                $groupFormatted = date('F j, Y', $groupTimestamp);

                $diffDays = (int)floor(($groupTimestamp - strtotime(date('Y-m-d'))) / 86400);
                $relBadge = '';
                if ($diffDays === 0) {
                    $relBadge = '<span class="px-2 py-0.5 rounded-md bg-emerald-500 text-white text-[10px] font-mono font-bold tracking-tight shadow-2xs">● TODAY</span>';
                } elseif ($diffDays === 1) {
                    $relBadge = '<span class="px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-mono font-bold">Tomorrow</span>';
                } elseif ($diffDays > 1) {
                    $relBadge = '<span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-mono font-bold">In ' . $diffDays . ' days</span>';
                } else {
                    $relBadge = '<span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-400 text-[10px] font-mono font-bold">Past</span>';
                }
            ?>
                <!-- Date Group Section -->
                <div class="calendar-agenda-group space-y-2.5">
                    <!-- Date Group Header -->
                    <div class="flex items-center justify-between px-2 pt-1">
                        <div class="flex items-center gap-2">
                            <h3 class="font-extrabold text-slate-900 text-sm tracking-tight">
                                <?php echo $groupDayName; ?>, <span class="text-slate-600 font-semibold"><?php echo $groupFormatted; ?></span>
                            </h3>
                            <?php echo $relBadge; ?>
                        </div>
                        <button type="button" onclick="openAddEventModal('<?php echo $dateKey; ?>')" class="text-[11px] font-bold text-[#0091ea] hover:text-[#0070ba] inline-flex items-center gap-1 btn-press">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                            <span>Add</span>
                        </button>
                    </div>

                    <!-- Event Cards within this date -->
                    <div class="space-y-2">
                        <?php foreach ($groupEvents as $ev): 
                            $crew = json_decode($ev['assigned_crew_json'] ?? '[]', true);
                            if (empty($crew) && !empty($ev['prj_crew'])) {
                                $crew = json_decode($ev['prj_crew'], true);
                            }
                            $crew = is_array($crew) ? $crew : [];

                            $type = $ev['event_type'] ?? 'Installation';
                            $typeLower = strtolower($type);

                            $badgeClass = 'craft-badge-emerald';
                            $accentBorder = 'border-l-4 border-l-emerald-500';
                            if (strpos($typeLower, 'maint') !== false) {
                                $badgeClass = 'craft-badge-rose';
                                $accentBorder = 'border-l-4 border-l-rose-500';
                            } elseif (strpos($typeLower, 'survey') !== false) {
                                $badgeClass = 'craft-badge-amber';
                                $accentBorder = 'border-l-4 border-l-amber-500';
                            } elseif (strpos($typeLower, 'commiss') !== false) {
                                $badgeClass = 'craft-badge-purple';
                                $accentBorder = 'border-l-4 border-l-purple-500';
                            } elseif (strpos($typeLower, 'meet') !== false) {
                                $badgeClass = 'craft-badge-blue';
                                $accentBorder = 'border-l-4 border-l-blue-500';
                            }

                            $effectiveLocation = $ev['location'] ?: ($ev['prj_address'] ?? 'Site address not specified');
                            $evPayload = array_merge($ev, [
                                'effective_location' => $effectiveLocation,
                                'effective_crew' => $crew
                            ]);

                            $searchMeta = strtolower(($ev['title'] ?? '') . ' ' . ($ev['client_name'] ?? '') . ' ' . ($ev['project_code'] ?? '') . ' ' . $effectiveLocation . ' ' . $type);
                        ?>
                        <div class="calendar-agenda-item layer-surface p-3.5 sm:p-4 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white hover:shadow-md transition-all <?php echo $accentBorder; ?>"
                             data-category="<?php echo htmlspecialchars($typeLower); ?>"
                             data-search="<?php echo htmlspecialchars($searchMeta); ?>">
                            
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                <!-- Main Info -->
                                <div class="space-y-1.5 flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="<?php echo $badgeClass; ?> text-[10px] font-bold">
                                            <?php echo htmlspecialchars($type); ?>
                                        </span>
                                        
                                        <!-- Time Badge -->
                                        <span class="inline-flex items-center gap-1 text-[11px] font-mono font-bold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200/60 tabular-nums">
                                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span><?php echo date('g:i A', strtotime($ev['start_date'])); ?></span>
                                            <?php if (!empty($ev['end_date'])): ?>
                                                <span class="text-slate-400">– <?php echo date('g:i A', strtotime($ev['end_date'])); ?></span>
                                            <?php endif; ?>
                                        </span>

                                        <?php if (!empty($ev['project_code'])): ?>
                                            <a href="projects.php?search=<?php echo urlencode($ev['project_code']); ?>" class="text-[11px] font-mono font-bold text-sky-600 hover:underline">
                                                #<?php echo htmlspecialchars($ev['project_code']); ?>
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($ev['is_synced_project'])): ?>
                                            <span class="text-[9.5px] font-mono font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded border border-emerald-200" title="Auto-synced from active project installation schedule">
                                                Project Target
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Event Title: Break-words to ensure long titles never clip -->
                                    <h4 class="font-extrabold text-slate-900 text-sm sm:text-base leading-snug break-words">
                                        <?php echo htmlspecialchars($ev['title']); ?>
                                    </h4>

                                    <!-- Client & Location Line -->
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600 pt-0.5">
                                        <?php if (!empty($ev['client_name'])): ?>
                                            <div class="flex items-center gap-1 font-semibold text-slate-800">
                                                <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                                <span><?php echo htmlspecialchars($ev['client_name']); ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($ev['client_phone'])): ?>
                                            <a href="tel:<?php echo htmlspecialchars($ev['client_phone']); ?>" class="font-mono text-[11px] text-sky-600 font-bold hover:underline">
                                                <?php echo htmlspecialchars($ev['client_phone']); ?>
                                            </a>
                                        <?php endif; ?>

                                        <div class="flex items-center gap-1 text-slate-500 min-w-0" title="<?php echo htmlspecialchars($effectiveLocation); ?>">
                                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            <span class="truncate max-w-[240px] sm:max-w-md"><?php echo htmlspecialchars($effectiveLocation); ?></span>
                                            <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($effectiveLocation); ?>" target="_blank" class="text-[10px] text-[#0091ea] font-bold hover:underline shrink-0 ml-0.5">
                                                (Map)
                                            </a>
                                        </div>
                                    </div>

                                    <!-- Assigned Crew Avatars -->
                                    <?php if (!empty($crew)): ?>
                                        <div class="flex items-center gap-1.5 pt-1 flex-wrap">
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 font-mono">Crew:</span>
                                            <?php foreach ($crew as $c): 
                                                $cName = $c['name'] ?? ($c['username'] ?? 'Tech');
                                            ?>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-medium border border-slate-200">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                                    <span><?php echo htmlspecialchars($cName); ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Action Buttons -->
                                <div class="flex items-center gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100 justify-end">
                                    <button type="button" onclick="inspectEvent(<?php echo htmlspecialchars(json_encode($evPayload)); ?>)" class="h-8 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all btn-press inline-flex items-center gap-1 shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Details</span>
                                    </button>

                                    <?php if (!empty($ev['project_id'])): ?>
                                        <a href="projects.php?search=<?php echo urlencode($ev['project_code'] ?? ''); ?>" class="h-8 px-3 rounded-xl bg-blue-50 hover:bg-blue-100 text-[#0091ea] text-xs font-bold transition-all border border-blue-200/80 inline-flex items-center gap-1 btn-press shadow-2xs">
                                            <span>Project</span>
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>

                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

<!-- ============================================== -->
<!-- MODAL: EVENT DETAILS INSPECTOR                 -->
<!-- ============================================== -->
<div id="eventInspectorModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90" id="eventInspectorCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 sm:px-7 py-4.5 border-b border-slate-100 bg-slate-50/90 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-2.5">
                <span id="inspEventTypeBadge" class="craft-badge-emerald text-xs font-bold">
                    Installation
                </span>
                <span id="inspProjectRef" class="text-xs font-mono font-bold text-slate-500">
                    <!-- Populated by JS -->
                </span>
            </div>
            <button onclick="closeEventInspector()" class="w-8 h-8 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 transition-colors inline-flex items-center justify-center btn-press" title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Body -->
        <div class="p-6 sm:p-7 space-y-4 flex-1 min-h-0 overflow-y-auto custom-scrollbar text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <div>
                <h3 id="inspEventTitle" class="text-base sm:text-lg font-black text-slate-900 leading-snug break-words">Event Title</h3>
                <p id="inspClientName" class="text-xs text-slate-500 mt-0.5 hidden font-medium"></p>
            </div>

            <!-- Inset Card for Time & Location -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/90 space-y-3 text-xs font-mono">
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans mb-0.5">Date & Scheduled Time</span>
                    <span id="inspEventDateTime" class="font-bold text-slate-900 text-xs">Date</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans mb-0.5">Location / Site Address</span>
                    <div class="flex items-start justify-between gap-2">
                        <span id="inspEventLocation" class="font-semibold text-slate-800 break-words font-sans text-xs flex-1">Address</span>
                        <a id="inspMapsLink" href="#" target="_blank" class="text-[#0091ea] hover:underline font-bold text-[11px] shrink-0 inline-flex items-center gap-0.5 font-sans pt-0.5">
                            <span>Google Maps</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                        </a>
                    </div>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans mb-1">Assigned Crew</span>
                    <div id="inspCrewList" class="flex flex-wrap gap-1.5 font-sans">
                        <!-- Populated by JS -->
                    </div>
                </div>
            </div>

            <!-- Notes Inset -->
            <div class="space-y-1">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Operational Notes & Details</span>
                <p id="inspEventDescription" class="text-xs text-slate-700 bg-slate-50 p-3.5 rounded-xl whitespace-pre-wrap border border-slate-200/80 leading-relaxed">No additional notes.</p>
            </div>
        </div>

        <!-- Grounded Modal Footer with standardized cushions -->
        <div class="flex items-center justify-between px-6 sm:px-7 py-4 border-t border-slate-200/80 bg-slate-50/95 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <!-- Delete Event Form -->
                <form id="deleteEventForm" method="POST" action="calendar.php?year=<?php echo $year; ?>&month=<?php echo $month; ?>" onsubmit="return confirm('Delete this scheduled event from the operations calendar?');" class="inline">
                    <input type="hidden" name="action" value="delete_calendar_event">
                    <input type="hidden" name="event_id" id="inspDeleteEventId" value="">
                    <input type="hidden" name="redirect_year" value="<?php echo $year; ?>">
                    <input type="hidden" name="redirect_month" value="<?php echo $month; ?>">
                    <button type="submit" id="inspDeleteBtn" class="h-9 px-3 rounded-xl text-rose-600 hover:bg-rose-50 border border-transparent hover:border-rose-200 text-xs font-bold transition-colors btn-press" title="Delete event">
                        Delete Event
                    </button>
                </form>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" onclick="closeEventInspector()" class="h-10 btn-action-secondary bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Close
                </button>
                <a id="inspProjectLink" href="projects.php" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-1.5 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <span>View Project</span>
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: SCHEDULE NEW EVENT                      -->
<!-- ============================================== -->
<div id="addEventModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90" id="addEventCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div class="px-6 sm:px-7 py-4.5 border-b border-slate-100 flex justify-between items-center bg-slate-50/90 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-slate-900 text-emerald-400 flex items-center justify-center text-xs font-bold shrink-0 shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </span>
                <div>
                    <h3 class="text-base font-black text-slate-900 tracking-tight">Schedule Operations Event</h3>
                    <p class="text-xs text-slate-500">Book installation, site survey, commissioning, or maintenance</p>
                </div>
            </div>
            <button onclick="closeAddEventModal()" class="w-8 h-8 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 transition-colors inline-flex items-center justify-center btn-press" title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="addEventForm" method="POST" action="calendar.php" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 sm:p-7 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="create_calendar_event">
            
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Event Title <span class="text-rose-500">*</span></label>
                <input type="text" name="title" required placeholder="e.g. 5kW Solar Installation - Cruz Residence" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white transition-all">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Event Type</label>
                    <select name="event_type" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white transition-all">
                        <option value="Installation">Installation</option>
                        <option value="Site Survey">Site Survey</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Testing & Commissioning">Commissioning</option>
                        <option value="Meeting">Meeting / Client Briefing</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Link to Project (Optional)</label>
                    <select name="project_id" id="eventProjectId" onchange="syncProjectDefaults(this)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white transition-all cursor-pointer">
                        <option value="" data-address="">None (General Dispatch)</option>
                        <?php foreach ($projectsList as $pr): ?>
                            <option value="<?php echo $pr['id']; ?>" data-address="<?php echo htmlspecialchars($pr['site_address'] ?? ''); ?>">
                                <?php echo htmlspecialchars($pr['project_code'] . ' - ' . $pr['client_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Start Date & Time <span class="text-rose-500">*</span></label>
                    <input type="datetime-local" id="eventStartDate" name="start_date" required value="<?php echo date('Y-m-d\T08:00'); ?>" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-bold outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white transition-all">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">End Date & Time</label>
                    <input type="datetime-local" id="eventEndDate" name="end_date" value="<?php echo date('Y-m-d\T17:00'); ?>" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-bold outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white transition-all">
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Location / Site Address</label>
                <input type="text" name="location" id="eventLocation" placeholder="Full street address, city, province" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white transition-all">
                <span class="text-[10px] text-slate-400 mt-1 block">Auto-populated if a project is selected above.</span>
            </div>

            <!-- Crew Assignment Checkboxes -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-[11px] font-bold text-slate-700">Assign Field Technicians & Engineers</label>
                    <span class="text-[10px] text-slate-400 font-mono">Select crew members</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-36 overflow-y-auto p-2.5 bg-slate-50 border border-slate-200/90 rounded-2xl custom-scrollbar text-xs">
                    <?php if (empty($crewUsers)): ?>
                        <span class="text-slate-400 italic text-[11px] col-span-2 p-2">No personnel records found.</span>
                    <?php else: ?>
                        <?php foreach ($crewUsers as $cu): 
                            $cName = trim(($cu['first_name'] ?? '') . ' ' . ($cu['last_name'] ?? '')) ?: $cu['username'];
                        ?>
                            <label class="flex items-center gap-2 p-2 rounded-xl bg-white hover:bg-slate-50 cursor-pointer transition-colors border border-slate-200/80">
                                <input type="checkbox" name="crew_ids[]" value="<?php echo $cu['id']; ?>" class="rounded text-slate-900 focus:ring-slate-900 w-4 h-4">
                                <div class="min-w-0">
                                    <span class="truncate font-bold text-slate-800 text-[11px] block leading-tight"><?php echo htmlspecialchars($cName); ?></span>
                                    <span class="text-[9.5px] text-slate-400 font-medium"><?php echo htmlspecialchars($cu['position'] ?? 'Technician'); ?></span>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Notes & Scope of Work</label>
                <textarea name="description" rows="2" placeholder="Specific site safety instructions, gate pass requirements, or tool check notes..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 focus:bg-white resize-none transition-all"></textarea>
            </div>

            </div>

            <!-- Grounded Modal Footer with standard cushions -->
            <div class="flex items-center justify-end gap-3 px-6 sm:px-7 py-4.5 border-t border-slate-200/80 bg-slate-50/95 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeAddEventModal()" class="h-10 btn-action-secondary bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Cancel
                </button>
                <button type="submit" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-1.5 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Event</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // ==========================================
    // 1. VIEW SWITCHER (MONTH GRID vs AGENDA)
    // ==========================================
    let currentCalView = 'grid';

    function initCalendarView() {
        const saved = localStorage.getItem('ananeo_cal_view');
        const screenWidth = window.innerWidth || document.documentElement.clientWidth;
        
        // On mobile screens (< 768px), default to Agenda view for zero text truncation
        if (saved === 'agenda' || (!saved && screenWidth < 768)) {
            switchCalendarView('agenda', false);
        } else {
            switchCalendarView('grid', false);
        }
    }

    function switchCalendarView(view, savePreference = true) {
        currentCalView = view;
        const gridView = document.getElementById('calendarMonthView');
        const agendaView = document.getElementById('calendarAgendaView');
        const btnGrid = document.getElementById('viewBtnGrid');
        const btnAgenda = document.getElementById('viewBtnAgenda');

        if (view === 'agenda') {
            if (gridView) gridView.classList.add('hidden');
            if (agendaView) agendaView.classList.remove('hidden');
            
            if (btnAgenda) {
                btnAgenda.className = 'px-2.5 sm:px-3 py-1 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-2xs btn-press inline-flex items-center gap-1.5';
            }
            if (btnGrid) {
                btnGrid.className = 'px-2.5 sm:px-3 py-1 rounded-lg text-xs font-bold transition-all text-slate-600 hover:text-slate-900 btn-press inline-flex items-center gap-1.5';
            }
        } else {
            if (agendaView) agendaView.classList.add('hidden');
            if (gridView) gridView.classList.remove('hidden');
            
            if (btnGrid) {
                btnGrid.className = 'px-2.5 sm:px-3 py-1 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-2xs btn-press inline-flex items-center gap-1.5';
            }
            if (btnAgenda) {
                btnAgenda.className = 'px-2.5 sm:px-3 py-1 rounded-lg text-xs font-bold transition-all text-slate-600 hover:text-slate-900 btn-press inline-flex items-center gap-1.5';
            }
        }

        if (savePreference) {
            localStorage.setItem('ananeo_cal_view', view);
        }
    }

    // ==========================================
    // 2. LIVE FILTERING (CATEGORY & SEARCH)
    // ==========================================
    let currentCategoryFilter = 'all';

    function setCalendarCategoryFilter(cat, btn) {
        currentCategoryFilter = cat.toLowerCase();
        
        document.querySelectorAll('.cal-filter-btn').forEach(b => {
            b.className = 'cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap';
        });
        if (btn) {
            btn.className = 'cal-filter-btn px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-2xs btn-press whitespace-nowrap';
        }

        applyCalendarFilters();
    }

    function applyCalendarFilters() {
        const query = (document.getElementById('calendarSearchInput')?.value || '').toLowerCase().trim();

        // 1. Filter Month Grid Chips
        const chips = document.querySelectorAll('.calendar-event-chip');
        chips.forEach(chip => {
            const cat = chip.getAttribute('data-category') || '';
            const search = chip.getAttribute('data-search') || '';
            
            let matchesCat = (currentCategoryFilter === 'all' || cat.indexOf(currentCategoryFilter) !== -1);
            let matchesSearch = (!query || search.indexOf(query) !== -1);

            if (matchesCat && matchesSearch) {
                chip.style.display = 'block';
            } else {
                chip.style.display = 'none';
            }
        });

        // 2. Filter Agenda Feed Items
        const agendaItems = document.querySelectorAll('.calendar-agenda-item');
        agendaItems.forEach(item => {
            const cat = item.getAttribute('data-category') || '';
            const search = item.getAttribute('data-search') || '';

            let matchesCat = (currentCategoryFilter === 'all' || cat.indexOf(currentCategoryFilter) !== -1);
            let matchesSearch = (!query || search.indexOf(query) !== -1);

            if (matchesCat && matchesSearch) {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });

        // Hide empty agenda date groups
        document.querySelectorAll('.calendar-agenda-group').forEach(group => {
            const visibleItems = group.querySelectorAll('.calendar-agenda-item[style*="display: block"]');
            const totalItems = group.querySelectorAll('.calendar-agenda-item');
            
            let hasVisible = false;
            totalItems.forEach(it => {
                if (it.style.display !== 'none') hasVisible = true;
            });

            group.style.display = hasVisible ? 'block' : 'none';
        });
    }

    // ==========================================
    // 3. EVENT INSPECTOR MODAL
    // ==========================================
    function inspectEvent(ev) {
        document.getElementById('inspEventTitle').textContent = ev.title;
        
        const delInput = document.getElementById('inspDeleteEventId');
        const delBtn = document.getElementById('inspDeleteBtn');
        if (delInput) delInput.value = ev.id || '';
        if (delBtn) {
            // Hide delete button for auto-synced project records (delete via project page)
            delBtn.style.display = (ev.is_synced_project || !ev.id || ev.id <= 0) ? 'none' : 'inline-block';
        }
        
        const prjRef = document.getElementById('inspProjectRef');
        if (ev.project_code) {
            prjRef.textContent = `• #${ev.project_code}`;
            prjRef.classList.remove('hidden');
        } else {
            prjRef.textContent = '';
            prjRef.classList.add('hidden');
        }

        const clientEl = document.getElementById('inspClientName');
        if (ev.client_name) {
            clientEl.textContent = `Client: ${ev.client_name}`;
            clientEl.classList.remove('hidden');
        } else {
            clientEl.classList.add('hidden');
        }
        
        const badge = document.getElementById('inspEventTypeBadge');
        const eventType = ev.event_type || 'Installation';
        badge.textContent = eventType;
        const typeLower = eventType.toLowerCase();

        if (typeLower.indexOf('maint') !== false) {
            badge.className = 'craft-badge-rose text-xs font-bold';
        } else if (typeLower.indexOf('survey') !== false) {
            badge.className = 'craft-badge-amber text-xs font-bold';
        } else if (typeLower.indexOf('commiss') !== false) {
            badge.className = 'craft-badge-purple text-xs font-bold';
        } else if (typeLower.indexOf('meet') !== false) {
            badge.className = 'craft-badge-blue text-xs font-bold';
        } else {
            badge.className = 'craft-badge-emerald text-xs font-bold';
        }

        const dateStr = new Date(ev.start_date).toLocaleString('en-US', { 
            weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' 
        });
        document.getElementById('inspEventDateTime').textContent = dateStr;
        
        const loc = ev.effective_location || ev.location || ev.prj_address || 'Office / On-site';
        document.getElementById('inspEventLocation').textContent = loc;
        document.getElementById('inspMapsLink').href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(loc)}`;

        document.getElementById('inspEventDescription').textContent = ev.description || 'No additional notes.';
        
        // Crew List
        const crew = ev.effective_crew || [];
        const crewContainer = document.getElementById('inspCrewList');
        crewContainer.innerHTML = '';
        if (crew.length > 0) {
            crew.forEach(c => {
                const chip = document.createElement('span');
                chip.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-slate-100 text-slate-800 text-[11px] font-bold border border-slate-200';
                chip.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span><span>${c.name || c.username}</span>`;
                crewContainer.appendChild(chip);
            });
        } else {
            crewContainer.innerHTML = '<span class="text-slate-400 italic text-[11px]">No specific personnel rostered</span>';
        }

        const pLink = document.getElementById('inspProjectLink');
        if (typeLower.indexOf('maint') !== false) {
            pLink.href = 'maintenance.php';
            pLink.innerHTML = `<span>View Maintenance Hub</span><svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>`;
            pLink.classList.remove('hidden');
        } else if (ev.project_id) {
            pLink.href = `projects.php?id=${ev.project_id}`;
            pLink.innerHTML = `<span>View Project</span><svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>`;
            pLink.classList.remove('hidden');
        } else {
            pLink.classList.add('hidden');
        }

        const modal = document.getElementById('eventInspectorModal');
        const card = document.getElementById('eventInspectorCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeEventInspector() {
        const modal = document.getElementById('eventInspectorModal');
        const card = document.getElementById('eventInspectorCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    // ==========================================
    // 4. ADD EVENT MODAL
    // ==========================================
    function openAddEventModal(prefillDate) {
        if (prefillDate) {
            document.getElementById('eventStartDate').value = `${prefillDate}T08:00`;
            document.getElementById('eventEndDate').value = `${prefillDate}T17:00`;
        }

        const modal = document.getElementById('addEventModal');
        const card = document.getElementById('addEventCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeAddEventModal() {
        const modal = document.getElementById('addEventModal');
        const card = document.getElementById('addEventCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    function syncProjectDefaults(sel) {
        const opt = sel.options[sel.selectedIndex];
        const address = opt.getAttribute('data-address');
        const locInput = document.getElementById('eventLocation');
        if (address && (!locInput.value || locInput.value.trim() === '')) {
            locInput.value = address;
        }
    }

    // Initialize View on Page Load
    document.addEventListener('DOMContentLoaded', () => {
        initCalendarView();
    });
</script>

<?php require_once 'includes/footer.php'; ?>
