<?php
// staff/calendar.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$pageTitle = 'Calendar - Ananeo Hub';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Staff';

// Month & Year Filter
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');

if ($month < 1) { $month = 12; $year--; }
if ($month > 12) { $month = 1; $year++; }

$firstDayOfMonth = mktime(0, 0, 0, $month, 1, $year);
$daysInMonth = (int)date('t', $firstDayOfMonth);
$monthName = date('F', $firstDayOfMonth);
$dayOfWeek = (int)date('w', $firstDayOfMonth); // 0 (Sun) to 6 (Sat)

require_once __DIR__ . '/includes/assignment_helper.php';

// Fetch events for this month (strictly assigned to this crew member)
$startDateStr = date('Y-m-01 00:00:00', $firstDayOfMonth);
$endDateStr = date('Y-m-t 23:59:59', $firstDayOfMonth);

$eventsRes = $conn->query("
    SELECT ce.*, sp.client_name, sp.system_size_kwp, sp.system_type, sp.site_address AS prj_address,
           sp.assigned_crew_json AS prj_assigned_crew
    FROM calendar_events ce
    LEFT JOIN solar_projects sp ON ce.project_id = sp.id
    WHERE ce.start_date BETWEEN '{$startDateStr}' AND '{$endDateStr}'
    ORDER BY ce.start_date ASC
");
$eventsByDay = [];
$allMonthEvents = [];
if ($eventsRes) {
    while ($ev = $eventsRes->fetch_assoc()) {
        $isMyEvent = isUserAssignedToCrew($ev['assigned_crew_json'] ?? '', $userId, $username) 
                  || isUserAssignedToCrew($ev['prj_assigned_crew'] ?? '', $userId, $username);
        if ($isMyEvent) {
            $dayNum = (int)date('j', strtotime($ev['start_date']));
            $eventsByDay[$dayNum][] = $ev;
            $allMonthEvents[] = $ev;
        }
    }
}

// Prev and Next month params
$prevMonth = $month - 1; $prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }
$nextMonth = $month + 1; $nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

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
                <span class="text-slate-500">Operations</span>
                <span>/</span>
                <span class="text-[#0091ea] font-black uppercase tracking-wider">Calendar</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Calendar</h1>
                <span class="px-2.5 py-0.5 rounded-xl text-xs font-bold bg-blue-50 text-[#0091ea] border border-blue-200">
                    <?php echo count($allMonthEvents); ?> <?php echo count($allMonthEvents) === 1 ? 'Event' : 'Events'; ?>
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Your assigned installations, site surveys, and maintenance visits.
            </p>
        </div>

        <!-- Month Navigation -->
        <div class="flex items-center gap-2 self-start lg:self-auto">
            <a href="calendar.php?year=<?php echo $prevYear; ?>&month=<?php echo $prevMonth; ?>" class="px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 rounded-xl text-slate-700 font-bold text-xs shadow-xs transition-colors flex items-center gap-1" title="Previous Month">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                <span>Prev</span>
            </a>
            <div class="px-4 py-2 bg-slate-900 text-white rounded-xl font-black text-xs shadow-xs font-mono">
                <?php echo $monthName . ' ' . $year; ?>
            </div>
            <a href="calendar.php?year=<?php echo $nextYear; ?>&month=<?php echo $nextMonth; ?>" class="px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 rounded-xl text-slate-700 font-bold text-xs shadow-xs transition-colors flex items-center gap-1" title="Next Month">
                <span>Next</span>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </a>
            <a href="calendar.php" class="px-3 py-2 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 rounded-xl font-bold text-xs transition-colors">
                Today
            </a>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. MONTHLY CALENDAR GRID                       -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        
        <!-- Day-of-Week Header -->
        <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500 py-3">
            <span class="text-rose-600">Sun</span>
            <span>Mon</span>
            <span>Tue</span>
            <span>Wed</span>
            <span>Thu</span>
            <span>Fri</span>
            <span class="text-blue-600">Sat</span>
        </div>

        <!-- Month Day Cells -->
        <div class="grid grid-cols-7 divide-x divide-y divide-slate-100 min-h-[500px]">
            <?php 
            // 1. Leading blank cells
            for ($i = 0; $i < $dayOfWeek; $i++): 
            ?>
                <div class="p-2 sm:p-2.5 bg-slate-50/40 min-h-[90px] sm:min-h-[110px]"></div>
            <?php endfor; ?>

            <?php 
            // 2. Days of current month
            $todayY = (int)date('Y');
            $todayM = (int)date('n');
            $todayD = (int)date('j');

            for ($d = 1; $d <= $daysInMonth; $d++): 
                $isToday = ($year === $todayY && $month === $todayM && $d === $todayD);
                $dayEvents = $eventsByDay[$d] ?? [];
            ?>
                <div class="p-1.5 sm:p-2.5 min-h-[90px] sm:min-h-[110px] flex flex-col justify-between hover:bg-slate-50/60 transition-colors <?php echo $isToday ? 'bg-blue-50/30 ring-2 ring-[#0091ea]/30 ring-inset' : 'bg-white'; ?>">
                    <div class="flex items-center justify-between mb-1">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold <?php echo $isToday ? 'bg-[#0091ea] text-white shadow-xs' : 'text-slate-700'; ?>">
                            <?php echo $d; ?>
                        </span>
                        <?php if (!empty($dayEvents)): ?>
                            <span class="w-1.5 h-1.5 rounded-full bg-[#00c853]"></span>
                        <?php endif; ?>
                    </div>

                    <!-- Event Badges in Cell -->
                    <div class="space-y-1 flex-1 overflow-hidden">
                        <?php foreach (array_slice($dayEvents, 0, 3) as $ev): 
                            $type = $ev['event_type'] ?? 'Installation';
                            $typeColor = ($type === 'Installation') 
                                ? 'bg-emerald-50 text-emerald-800 border-emerald-200' 
                                : (($type === 'Site Survey') 
                                    ? 'bg-amber-50 text-amber-800 border-amber-200' 
                                    : (($type === 'Maintenance') 
                                        ? 'bg-rose-50 text-rose-800 border-rose-200' 
                                        : 'bg-purple-50 text-purple-800 border-purple-200'));
                        ?>
                        <div onclick="openCalendarEventModal(<?php echo htmlspecialchars(json_encode($ev)); ?>)" class="cursor-pointer px-1.5 py-0.5 rounded-md text-[10px] font-bold border truncate <?php echo $typeColor; ?> hover:opacity-85 transition-opacity">
                            <?php echo htmlspecialchars($ev['title']); ?>
                        </div>
                        <?php endforeach; ?>
                        <?php if (count($dayEvents) > 3): ?>
                            <div class="text-[9px] font-bold text-slate-400 pl-1">+<?php echo count($dayEvents) - 3; ?> more</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endfor; ?>

            <?php 
            // 3. Trailing blank cells to fill complete 7xN grid
            $totalCells = $dayOfWeek + $daysInMonth;
            $remaining = (7 - ($totalCells % 7)) % 7;
            for ($j = 0; $j < $remaining; $j++): 
            ?>
                <div class="p-2 sm:p-2.5 bg-slate-50/40 min-h-[90px] sm:min-h-[110px]"></div>
            <?php endfor; ?>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3. UPCOMING EVENTS LIST FOR CURRENT MONTH      -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div>
                <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                    Upcoming Schedule
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Events scheduled for <?php echo $monthName . ' ' . $year; ?></p>
            </div>
            <span class="text-xs font-bold text-slate-500"><?php echo count($allMonthEvents); ?> <?php echo count($allMonthEvents) === 1 ? 'event' : 'events'; ?></span>
        </div>

        <?php if (empty($allMonthEvents)): ?>
            <p class="py-6 text-center text-slate-400 text-xs font-bold">No events scheduled for <?php echo $monthName; ?>.</p>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                <?php foreach ($allMonthEvents as $ev): 
                    $type = $ev['event_type'] ?? 'Installation';
                    $typeColor = ($type === 'Installation') 
                        ? 'bg-emerald-50 text-emerald-800 border-emerald-200' 
                        : (($type === 'Site Survey') 
                            ? 'bg-amber-50 text-amber-800 border-amber-200' 
                            : (($type === 'Maintenance') 
                                ? 'bg-rose-50 text-rose-800 border-rose-200' 
                                : 'bg-purple-50 text-purple-800 border-purple-200'));
                ?>
                <div onclick="openCalendarEventModal(<?php echo htmlspecialchars(json_encode($ev)); ?>)" class="p-4 rounded-2xl border border-slate-200/80 hover:border-slate-300 hover:shadow-sm cursor-pointer transition-all bg-slate-50/40 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border <?php echo $typeColor; ?>">
                            <?php echo htmlspecialchars($type); ?>
                        </span>
                        <span class="font-mono text-xs font-bold text-slate-500">
                            <?php echo date('M d, H:i', strtotime($ev['start_date'])); ?>
                        </span>
                    </div>
                    <h4 class="font-black text-xs text-slate-900 truncate"><?php echo htmlspecialchars($ev['title']); ?></h4>
                    <p class="text-[11px] text-slate-500 truncate flex items-center gap-1">
                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span><?php echo htmlspecialchars($ev['location'] ?: ($ev['prj_address'] ?? 'Office / On-site')); ?></span>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- ============================================== -->
<!-- 4. EVENT DETAILS MODAL                         -->
<!-- ============================================== -->
<div id="calendarModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-lg w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                <h3 class="text-xs font-bold text-slate-200 uppercase tracking-wider" id="calModalType">Event</h3>
            </div>
            <button onclick="closeCalendarModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="p-6 space-y-3.5 text-xs flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <div>
                <h2 class="text-base font-black text-slate-900" id="calModalTitle">Event Title</h2>
                <p class="text-xs font-bold text-[#0091ea] mt-0.5" id="calModalProject">-</p>
            </div>

            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                <div class="flex items-center gap-2 text-slate-700 font-semibold">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span id="calModalDate">Start Date</span>
                </div>
                <div class="flex items-start gap-2 text-slate-700">
                    <svg class="w-4 h-4 text-slate-400 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span id="calModalLocation" class="font-medium">Location</span>
                </div>
            </div>

            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Notes</span>
                <p class="text-xs text-slate-700" id="calModalDesc">No details recorded</p>
            </div>
        </div>

        <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <a id="calModalMapsBtn" href="https://maps.google.com" target="_blank" class="text-xs font-bold text-[#0091ea] hover:underline flex items-center gap-1">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Directions (Google Maps)</span>
            </a>
            <button onclick="closeCalendarModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl font-bold text-xs transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<script>
    function openCalendarEventModal(ev) {
        document.getElementById('calModalType').textContent = ev.event_type || 'Installation';
        document.getElementById('calModalTitle').textContent = ev.title || 'Event Title';
        document.getElementById('calModalProject').textContent = ev.project_code ? `${ev.project_code} • ${ev.client_name || 'Client'}` : 'Hub Event';
        document.getElementById('calModalDate').textContent = `${new Date(ev.start_date).toLocaleString()}`;
        const loc = ev.location || ev.prj_address || 'Office / On-site';
        document.getElementById('calModalLocation').textContent = loc;
        document.getElementById('calModalDesc').textContent = ev.description || 'No additional instructions.';

        const mapsBtn = document.getElementById('calModalMapsBtn');
        if (mapsBtn) {
            mapsBtn.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(loc)}`;
        }

        const modal = document.getElementById('calendarModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeCalendarModal() {
        const modal = document.getElementById('calendarModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
