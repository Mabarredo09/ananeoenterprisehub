<?php
// admin/attendance.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Auth check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    // If user is staff, redirect to staff/attendance.php
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'staff') {
        header("Location: ../staff/attendance.php");
        exit;
    }
    header("Location: ../index.php");
    exit;
}

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$pageTitle = 'Staff Time Tracking & Attendance';
$today = date('Y-m-d');

// Filters
$filterDate = isset($_GET['date']) && !empty($_GET['date']) ? trim($_GET['date']) : $today;
$filterDept = isset($_GET['department']) ? trim($_GET['department']) : '';
$filterStatus = isset($_GET['status']) ? trim($_GET['status']) : '';
$filterWorkType = isset($_GET['work_type']) ? trim($_GET['work_type']) : '';
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';

// 1. Fetch Department List for Filter
$deptRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
$departments = [];
if ($deptRes) {
    while ($d = $deptRes->fetch_assoc()) $departments[] = $d;
}

// 1b. Fetch Active Staff List for Manual Attendance Entry
$staffListRes = $conn->query("
    SELECT u.id, u.first_name, u.last_name, u.username, u.position, d.name AS dept_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.role = 'staff' AND u.status = 'active'
    ORDER BY u.first_name ASC, u.username ASC
");
$staffMembers = [];
if ($staffListRes) {
    while ($sm = $staffListRes->fetch_assoc()) $staffMembers[] = $sm;
}

// 2. Query Staff Attendance for Selected Date
$sql = "
    SELECT a.*, 
           u.first_name, u.last_name, u.username, u.position, u.role,
           d.name AS dept_name
    FROM attendance a
    JOIN users u ON a.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE a.attendance_date = ?
";
$params = [$filterDate];
$types = "s";

if (!empty($filterDept)) {
    $sql .= " AND (d.name = ? OR u.department = ?)";
    $params[] = $filterDept;
    $params[] = $filterDept;
    $types .= "ss";
}

if (!empty($filterStatus)) {
    if ($filterStatus === 'Late') {
        $sql .= " AND a.time_in IS NOT NULL AND a.time_in >= '08:01:00'";
    } elseif ($filterStatus === 'Present') {
        $sql .= " AND a.time_in IS NOT NULL AND a.time_in < '08:01:00'";
    } else {
        $sql .= " AND a.status = ?";
        $params[] = $filterStatus;
        $types .= "s";
    }
}

if (!empty($filterWorkType)) {
    $sql .= " AND a.work_type = ?";
    $params[] = $filterWorkType;
    $types .= "s";
}

if (!empty($searchQuery)) {
    $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ? OR a.time_in_notes LIKE ?)";
    $searchWild = "%{$searchQuery}%";
    $params[] = $searchWild;
    $params[] = $searchWild;
    $params[] = $searchWild;
    $params[] = $searchWild;
    $types .= "ssss";
}

$sql .= " ORDER BY a.time_in ASC, a.created_at DESC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $attRes = $stmt->get_result();
    $records = [];
    while ($r = $attRes->fetch_assoc()) {
        $records[] = $r;
    }
    $stmt->close();
} else {
    $records = [];
}

// 3. Calculate Daily Stats for this date
$totalPresent = 0;
$totalLate = 0;
$totalHoursLogged = 0.0;
$totalOvertimeHours = 0;
$countSolar = 0;
$countConstruction = 0;

foreach ($records as $r) {
    if (!empty($r['time_in'])) {
        $totalPresent++;
        // 8:01 AM onwards strictly counts as late
        if ($r['time_in'] >= '08:01:00') {
            $totalLate++;
        }
        if (($r['work_type'] ?? 'Solar') === 'Construction') {
            $countConstruction++;
        } else {
            $countSolar++;
        }
    }
    $totalHoursLogged += (float)($r['total_hours'] ?? 0);
    $totalOvertimeHours += (int)($r['overtime_hours'] ?? 0);
}

// Count total active staff in system
$staffCountRes = $conn->query("SELECT COUNT(*) AS cnt FROM users WHERE role = 'staff' AND status = 'active'");
$totalActiveStaff = $staffCountRes ? (int)$staffCountRes->fetch_assoc()['cnt'] : 0;
$notClockedIn = max(0, $totalActiveStaff - $totalPresent);

require_once __DIR__ . '/includes/header.php';
?>

<!-- Main Admin Attendance View -->
<div class="space-y-6">

    <!-- Header & Quick Actions -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <span>HR & Operations</span>
                <span class="text-slate-300">&bull;</span>
                <span class="text-[#0091ea]">PST (Asia/Manila, UTC+8)</span>
            </div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                <svg class="w-7 h-7 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span>Crew Time Tracking & Verification</span>
            </h1>
            <p class="text-xs text-slate-500 font-medium mt-0.5">
                Shift: 8:00 AM – 5:00 PM (Regular Out: 5:00 PM). 8:01 AM late cutoff applied (8:01 AM onwards counts as late) &bull; Overtime counted per full completed hour past 5:00 PM.
            </p>
        </div>

        <div class="flex items-center gap-2.5">
            <button type="button" onclick="openAddAttendanceModal()" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b045] hover:to-[#0077c2] text-white text-xs font-black transition-all flex items-center gap-2 shadow-md shadow-emerald-500/20 active:scale-95 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>+ Manual Time Entry</span>
            </button>
            <a href="../staff/attendance.php" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                <span>Open Crew Time-In View</span>
            </a>
        </div>
    </div>

    <!-- Daily KPI Metric Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- Total Present -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Present on Duty</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $totalPresent; ?> <span class="text-xs font-bold text-slate-400">/ <?php echo $totalActiveStaff; ?> crew</span></span>
                <span class="text-[11px] text-emerald-600 font-bold">☀️ <?php echo $countSolar; ?> Solar &bull; 🏗️ <?php echo $countConstruction; ?> Const.</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Late Check-Ins (8:00 AM+) -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Late (8:01 AM+)</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $totalLate; ?></span>
                <span class="text-[11px] text-amber-600 font-bold"><?php echo ($totalLate > 0) ? 'Clocked 8:01 AM onwards' : '100% Punctual'; ?></span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 border border-amber-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
        </div>

        <!-- Credited Overtime Hours -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Credited Overtime</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $totalOvertimeHours; ?> <span class="text-xs font-bold text-slate-400">full hrs</span></span>
                <span class="text-[11px] text-purple-600 font-bold">Past 5:00 PM (Per full hr)</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-purple-50 text-purple-600 border border-purple-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Total Hours Logged -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Total Shift Hours</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo number_format($totalHoursLogged, 1); ?> hrs</span>
                <span class="text-[11px] text-blue-600 font-bold"><?php echo $notClockedIn; ?> pending check-in</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </div>
        </div>

    </div>

    <!-- Filter Toolbar -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs">
        <form method="GET" action="attendance.php" class="flex flex-wrap items-center gap-3">
            
            <!-- Date Filter -->
            <div class="flex items-center gap-2">
                <label class="text-xs font-bold text-slate-600 whitespace-nowrap">Date:</label>
                <input type="date" name="date" value="<?php echo htmlspecialchars($filterDate); ?>" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
            </div>

            <!-- Quick Day Buttons -->
            <div class="flex items-center gap-1">
                <a href="attendance.php?date=<?php echo $today; ?>" class="px-3 py-1.5 rounded-lg text-xs font-bold <?php echo ($filterDate === $today) ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'; ?> transition-colors">
                    Today
                </a>
                <a href="attendance.php?date=<?php echo date('Y-m-d', strtotime('-1 day')); ?>" class="px-3 py-1.5 rounded-lg text-xs font-bold <?php echo ($filterDate === date('Y-m-d', strtotime('-1 day'))) ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'; ?> transition-colors">
                    Yesterday
                </a>
            </div>

            <!-- Work Division Filter (Solar vs Construction) -->
            <div class="flex items-center gap-2">
                <label class="text-xs font-bold text-slate-600 whitespace-nowrap">Division:</label>
                <select name="work_type" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="">All Divisions</option>
                    <option value="Solar" <?php echo ($filterWorkType === 'Solar') ? 'selected' : ''; ?>>☀️ Solar</option>
                    <option value="Construction" <?php echo ($filterWorkType === 'Construction') ? 'selected' : ''; ?>>🏗️ Construction</option>
                </select>
            </div>

            <!-- Department Filter -->
            <div class="flex items-center gap-2">
                <label class="text-xs font-bold text-slate-600 whitespace-nowrap">Department:</label>
                <select name="department" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?php echo htmlspecialchars($d['name']); ?>" <?php echo ($filterDept === $d['name']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($d['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Filter -->
            <div class="flex items-center gap-2">
                <label class="text-xs font-bold text-slate-600 whitespace-nowrap">Status:</label>
                <select name="status" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="">All Statuses</option>
                    <option value="Present" <?php echo ($filterStatus === 'Present') ? 'selected' : ''; ?>>Present</option>
                    <option value="Late" <?php echo ($filterStatus === 'Late') ? 'selected' : ''; ?>>Late (8:01 AM+)</option>
                    <option value="Half Day" <?php echo ($filterStatus === 'Half Day') ? 'selected' : ''; ?>>Half Day</option>
                    <option value="Overtime" <?php echo ($filterStatus === 'Overtime') ? 'selected' : ''; ?>>Overtime</option>
                </select>
            </div>

            <!-- Search -->
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="q" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="Search employee name, notes..." class="w-full px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
            </div>

            <button type="submit" class="px-4 py-2 rounded-xl bg-[#0091ea] hover:bg-[#0077c2] text-white text-xs font-bold transition-all shadow-xs">
                Apply Filters
            </button>

            <?php if (!empty($filterDept) || !empty($filterStatus) || !empty($filterWorkType) || !empty($searchQuery) || $filterDate !== $today): ?>
                <a href="attendance.php" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all">
                    Reset
                </a>
            <?php endif; ?>

        </form>
    </div>

    <!-- Attendance Table -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <span class="text-xs font-bold text-slate-500">
                Showing <?php echo count($records); ?> time records for <?php echo date('l, F j, Y', strtotime($filterDate)); ?>
            </span>
            <span class="text-xs font-bold text-[#00c853]">PST Live Synchronization</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-400 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Employee</th>
                        <th class="py-3.5 px-4">Department & Role</th>
                        <th class="py-3.5 px-4">Selfie Verification</th>
                        <th class="py-3.5 px-4">Clock In</th>
                        <th class="py-3.5 px-4">Clock Out (Reg. 5:00 PM)</th>
                        <th class="py-3.5 px-4">Total Hours & OT</th>
                        <th class="py-3.5 px-4">Punctuality Status</th>
                        <th class="py-3.5 px-4">Notes & Location</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($records)): ?>
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <span class="font-bold text-slate-600 block">No attendance logs found for this date</span>
                                <span class="text-[11px] text-slate-400">Staff members will appear here as they clock in with photo verification.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($records as $r): 
                            $empName = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                            if (empty($empName)) $empName = $r['username'];
                            $empPos = $r['position'] ?? 'Solar Technician';
                            $empDept = $r['dept_name'] ?? $r['department'] ?? 'Operations';
                            $rowWorkType = $r['work_type'] ?? 'Solar';

                            $photoUrl = !empty($r['time_in_photo']) ? ('../' . htmlspecialchars($r['time_in_photo'])) : '';
                            $otHours = (int)($r['overtime_hours'] ?? 0);
                            $isLate = (!empty($r['time_in']) && $r['time_in'] >= '08:01:00');

                            // 8:01 AM onwards strictly counts as late
                            $st = $r['status'] ?? 'Present';
                            if ($isLate) {
                                $st = 'Late';
                                $badgeColor = 'bg-amber-50 text-amber-700 border-amber-200';
                            } elseif ($st === 'Half Day') {
                                $badgeColor = 'bg-indigo-50 text-indigo-700 border-indigo-200';
                            } elseif ($st === 'Overtime' || $otHours >= 1) {
                                $badgeColor = 'bg-purple-50 text-purple-700 border-purple-200';
                            } else {
                                $st = 'Present';
                                $badgeColor = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                            }
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <!-- Employee Profile -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-xs shadow-xs">
                                        <?php echo strtoupper(substr($empName, 0, 1)); ?>
                                    </div>
                                    <div>
                                        <span class="font-bold text-slate-900 block leading-tight"><?php echo htmlspecialchars($empName); ?></span>
                                        <span class="text-[10px] text-slate-400 font-semibold"><?php echo htmlspecialchars($empPos); ?> &bull; <?php echo htmlspecialchars($empDept); ?></span>
                                    </div>
                                </div>
                            </td>

                            <!-- Department & Role -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php 
                                    $displayDept = !empty($r['department_name']) ? $r['department_name'] : (!empty($r['dept_name']) ? $r['dept_name'] : $rowWorkType);
                                    $deptColor = (stripos($displayDept, 'construct') !== false || stripos($displayDept, 'civil') !== false) 
                                        ? 'bg-orange-50 text-orange-700 border-orange-200' 
                                        : ((stripos($displayDept, 'maint') !== false) 
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : ((stripos($displayDept, 'engineer') !== false) 
                                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200' 
                                                : ((stripos($displayDept, 'logistic') !== false) 
                                                    ? 'bg-purple-50 text-purple-700 border-purple-200' 
                                                    : 'bg-blue-50 text-blue-700 border-blue-200')));
                                ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[10px] font-black border <?php echo $deptColor; ?>">
                                    <?php echo htmlspecialchars($displayDept); ?>
                                </span>
                                <?php if (!empty($r['time_in_role'])): ?>
                                    <span class="block text-[10px] font-bold text-slate-500 mt-1 truncate max-w-[170px]" title="<?php echo htmlspecialchars($r['time_in_role']); ?>">
                                        <?php echo htmlspecialchars($r['time_in_role']); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Verification Selfie -->
                            <td class="py-3.5 px-4">
                                <?php if (!empty($photoUrl)): ?>
                                    <div class="relative group w-11 h-11 rounded-xl overflow-hidden bg-slate-900 shrink-0 cursor-pointer border border-slate-200 shadow-xs" onclick="openAdminPhotoViewer('<?php echo $photoUrl; ?>', '<?php echo htmlspecialchars($empName); ?>', 'Clock-In: <?php echo date('h:i A', strtotime($r['time_in'])); ?> (<?php echo htmlspecialchars($displayDept); ?>)', '<?php echo htmlspecialchars($st); ?>')">
                                        <img src="<?php echo $photoUrl; ?>" alt="Verification" class="w-full h-full object-cover group-hover:scale-110 transition-transform">
                                        <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="text-[10px] text-slate-400 italic">No photo</span>
                                <?php endif; ?>
                            </td>

                            <!-- Clock In -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if (!empty($r['time_in'])): 
                                    $inTimeStr = date('h:i A', strtotime($r['time_in']));
                                    $isLate = ($r['time_in'] >= '08:01:00');
                                ?>
                                    <div class="font-mono font-bold <?php echo $isLate ? 'text-amber-700' : 'text-slate-800'; ?>">
                                        <?php echo $inTimeStr; ?>
                                    </div>
                                    <span class="text-[10px] <?php echo $isLate ? 'text-amber-600 font-bold' : 'text-slate-400'; ?>">
                                        <?php echo $isLate ? 'Late (8:01 AM+)' : 'On-time arrival'; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="font-mono text-slate-300">--:--</span>
                                <?php endif; ?>
                            </td>

                            <!-- Clock Out -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if (!empty($r['time_out'])): 
                                    $outTimeStr = date('h:i A', strtotime($r['time_out']));
                                    $isBefore5 = ($r['time_out'] < '17:00:00');
                                ?>
                                    <div class="font-mono font-bold text-slate-800"><?php echo $outTimeStr; ?></div>
                                    <?php if ($isBefore5): ?>
                                        <span class="text-[10px] text-amber-600 font-bold">Left before 5:00 PM</span>
                                    <?php else: ?>
                                        <span class="text-[10px] text-slate-400">Regular shift completed</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        On Shift
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Total Hours & OT -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if ((float)($r['total_hours'] ?? 0) > 0): ?>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-slate-900 bg-slate-100 px-2.5 py-1 rounded-lg">
                                            <?php echo number_format((float)$r['total_hours'], 2); ?> hrs
                                        </span>
                                        <?php if ($otHours > 0): ?>
                                            <span class="font-mono text-[10px] font-black text-purple-700 bg-purple-50 border border-purple-200 px-2 py-0.5 rounded-md" title="Credited per full hour">
                                                +<?php echo $otHours; ?>h OT
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-slate-400">-</span>
                                <?php endif; ?>
                            </td>

                            <!-- Status -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black border <?php echo $badgeColor; ?>">
                                    <?php echo htmlspecialchars($st); ?>
                                </span>
                            </td>

                            <!-- Notes & Location -->
                            <td class="py-3.5 px-4 text-slate-600 max-w-xs">
                                <div class="truncate">
                                    <?php echo !empty($r['time_in_notes']) ? htmlspecialchars($r['time_in_notes']) : '<span class="text-slate-300">-</span>'; ?>
                                </div>
                                <?php if (!empty($r['admin_notes'])): ?>
                                    <div class="mt-1">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-50 text-blue-700 border border-blue-200/80" title="<?php echo htmlspecialchars($r['admin_notes']); ?>">
                                            <svg class="w-2.5 h-2.5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                            Admin Adjusted
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Actions -->
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <button type="button" 
                                        onclick='openEditAttendanceModal(<?php echo htmlspecialchars(json_encode($r), ENT_QUOTES, "UTF-8"); ?>)' 
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-[#0091ea] text-slate-700 hover:text-white text-xs font-bold transition-all shadow-xs group cursor-pointer btn-press"
                                        title="Edit Time & Shift Details">
                                    <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                    </svg>
                                    <span>Edit Time</span>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

</div>

<!-- Admin Photo Viewer Modal -->
<div id="adminPhotoModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/85 backdrop-blur-md p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-800">
        <div class="relative bg-black flex items-center justify-center max-h-[70vh] overflow-hidden">
            <img id="adminViewerImg" src="" alt="Verification Selfie" class="w-full h-auto max-h-[70vh] object-contain">
            <button type="button" onclick="closeAdminPhotoViewer()" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-black/60 hover:bg-black/90 text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-5 bg-white">
            <div class="flex items-center justify-between">
                <div>
                    <h4 id="adminViewerName" class="font-black text-slate-900 text-sm">Staff Member</h4>
                    <p id="adminViewerTime" class="text-xs text-slate-500 font-medium mt-0.5">Clock-in verified</p>
                </div>
                <span id="adminViewerBadge" class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-700 border border-emerald-200">Verified</span>
            </div>
            <div class="mt-4 text-right">
                <button type="button" onclick="closeAdminPhotoViewer()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-colors">
                    Close Viewer
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Admin Edit Attendance Modal -->
<div id="editAttendanceModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/75 backdrop-blur-xs p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden border border-slate-200 animate-in fade-in zoom-in-95 duration-150" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="p-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between border-b border-slate-700 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#00c853] to-[#0091ea] flex items-center justify-center text-white shadow-md shadow-emerald-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider">Edit Daily Attendance Time</h3>
                    <p class="text-[11px] text-slate-300 font-medium">Adjust clock-in, clock-out, & overtime hours</p>
                </div>
            </div>
            <button type="button" onclick="closeEditAttendanceModal()" class="w-8 h-8 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Employee Info Card -->
        <div class="p-4 bg-slate-50 border-b border-slate-200/80 flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <div id="editEmpInitial" class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-xs shadow-xs">
                    E
                </div>
                <div>
                    <h4 id="editEmpName" class="text-xs font-black text-slate-900">Employee Name</h4>
                    <p id="editEmpMeta" class="text-[10px] text-slate-500 font-medium">Position &bull; Department</p>
                </div>
            </div>
            <div class="text-right">
                <span id="editAttDate" class="text-xs font-black text-slate-800 block">YYYY-MM-DD</span>
                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">PST Shift Date</span>
            </div>
        </div>

        <!-- Edit Form -->
        <form id="editAttendanceForm" onsubmit="submitEditAttendance(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto p-5 space-y-4 min-h-0 custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" id="editAttendanceId" name="attendance_id" value="">
            <input type="hidden" name="action" value="edit_time">

            <!-- Department & Time-In Role -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Department / Unit</label>
                    <select name="department_name" id="editDeptName" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <?php foreach ($departments as $d): ?>
                            <option value="<?php echo htmlspecialchars($d['name']); ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Time-In Role / Task</label>
                    <input type="text" name="time_in_role" id="editTimeInRole" placeholder="e.g. PV Array Installation" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>
            </div>

            <!-- Time In & Time Out Inputs -->
            <div class="grid grid-cols-2 gap-3">
                
                <!-- Time In -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-xs font-bold text-slate-700">Clock In Time</label>
                        <span class="text-[10px] text-slate-400 font-semibold">Shift: 8:00 AM (Late at 8:01 AM)</span>
                    </div>
                    <input type="time" id="editTimeIn" name="time_in" step="60" onchange="onEditTimeChange()" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 font-mono">
                    <div class="flex flex-wrap gap-1 mt-1.5">
                        <button type="button" onclick="setEditTimeIn('07:30')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-slate-600">07:30</button>
                        <button type="button" onclick="setEditTimeIn('07:45')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-slate-600">07:45</button>
                        <button type="button" onclick="setEditTimeIn('08:00')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-emerald-700 font-bold">08:00 (On-Time)</button>
                        <button type="button" onclick="setEditTimeIn('08:01')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-amber-700 font-bold">08:01 (Late)</button>
                        <button type="button" onclick="setEditTimeIn('08:30')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-amber-700">08:30</button>
                    </div>
                </div>

                <!-- Time Out -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-xs font-bold text-slate-700">Clock Out Time</label>
                        <span class="text-[10px] text-slate-400 font-semibold">Reg Out: 5:00 PM</span>
                    </div>
                    <input type="time" id="editTimeOut" name="time_out" step="60" onchange="onEditTimeChange()" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 font-mono">
                    <div class="flex flex-wrap gap-1 mt-1.5">
                        <button type="button" onclick="setEditTimeOut('17:00')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-emerald-700 font-bold">17:00</button>
                        <button type="button" onclick="setEditTimeOut('18:00')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-purple-700 font-bold">18:00 (1h)</button>
                        <button type="button" onclick="setEditTimeOut('19:00')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono text-purple-700 font-bold">19:00 (2h)</button>
                        <button type="button" onclick="setEditTimeOut('')" class="px-1.5 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-[10px] font-mono text-rose-600">Clear</button>
                    </div>
                </div>

            </div>

            <!-- Auto-Calculate Toggle -->
            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-slate-800 block">Auto-Calculate Work Hours</span>
                    <span class="text-[10px] text-slate-500 font-medium">Standard 8h cap, 1h lunch deduction (12-1pm), & full-hr OT past 5pm</span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="editAutoCalc" name="auto_calc" value="1" checked onchange="toggleAutoCalcMode()" class="sr-only peer">
                    <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-[#0091ea]"></div>
                </label>
            </div>

            <!-- Computed / Manual Hours Cards -->
            <div class="grid grid-cols-3 gap-2">
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Regular Hrs</label>
                    <input type="number" id="editRegularHours" name="regular_hours" step="0.25" min="0" max="8" readonly class="w-full bg-transparent font-mono font-black text-slate-800 text-sm focus:outline-none">
                </div>
                <div class="p-2.5 rounded-xl bg-purple-50/60 border border-purple-200">
                    <label class="text-[10px] font-bold uppercase tracking-wider text-purple-600 block mb-0.5">Credited OT</label>
                    <input type="number" id="editOvertimeHours" name="overtime_hours" step="1" min="0" max="12" readonly class="w-full bg-transparent font-mono font-black text-purple-700 text-sm focus:outline-none">
                </div>
                <div class="p-2.5 rounded-xl bg-blue-50/60 border border-blue-200">
                    <label class="text-[10px] font-bold uppercase tracking-wider text-blue-600 block mb-0.5">Total Shift</label>
                    <input type="number" id="editTotalHours" name="total_hours" step="0.25" min="0" max="24" readonly class="w-full bg-transparent font-mono font-black text-blue-800 text-sm focus:outline-none">
                </div>
            </div>

            <!-- Status Selector -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Punctuality / Shift Status</label>
                <select id="editStatus" name="status" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="Present">Present (Punctual)</option>
                    <option value="Late">Late (8:00 AM+ arrival)</option>
                    <option value="Overtime">Overtime (Credited OT)</option>
                    <option value="Half Day">Half Day (&lt; 4.0 hrs)</option>
                    <option value="Incomplete">Incomplete Shift</option>
                </select>
            </div>

            <!-- Admin Notes / Reason for Editing -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Reason for Adjustment / Audit Note</label>
                <textarea id="editAdminNotes" name="admin_notes" rows="2" placeholder="e.g. Technician had no cellular signal at site, confirmed by lead engineer..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30"></textarea>
            </div>

            </div>
            <!-- Form Actions -->
            <div class="px-5 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/50 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeEditAttendanceModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="saveEditBtn" class="px-5 py-2.5 rounded-xl bg-[#0091ea] hover:bg-[#0077c2] text-white text-xs font-black transition-all shadow-md shadow-blue-500/20 active:scale-95 flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Time Adjustment</span>
                </button>
            </div>

        </form>

    </div>
</div>

<!-- Admin Manual Attendance Entry Modal -->
<div id="addAttendanceModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/75 backdrop-blur-xs p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden border border-slate-200 animate-in fade-in zoom-in-95 duration-150" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="p-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between border-b border-slate-700 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#00c853] to-[#0091ea] flex items-center justify-center text-white shadow-md shadow-emerald-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider">Manual Attendance Entry</h3>
                    <p class="text-[11px] text-slate-300 font-medium">Log attendance for staff who missed punch-in</p>
                </div>
            </div>
            <button type="button" onclick="closeAddAttendanceModal()" class="w-8 h-8 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Add Form -->
        <form id="addAttendanceForm" onsubmit="submitAddAttendance(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto p-5 space-y-4 min-h-0 custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="add_time">

            <!-- Employee Selector -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Select Personnel</label>
                <select name="user_id" required class="w-full px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="">-- Choose Employee --</option>
                    <?php foreach ($staffMembers as $sm): 
                        $sName = trim(($sm['first_name'] ?? '') . ' ' . ($sm['last_name'] ?? ''));
                        if (empty($sName)) $sName = $sm['username'];
                    ?>
                        <option value="<?php echo $sm['id']; ?>">
                            <?php echo htmlspecialchars($sName); ?> (<?php echo htmlspecialchars($sm['position'] ?? 'Technician'); ?> &bull; <?php echo htmlspecialchars($sm['dept_name'] ?? 'Operations'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Date, Department & Role -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Attendance Date</label>
                    <input type="date" name="attendance_date" value="<?php echo htmlspecialchars($filterDate); ?>" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Department</label>
                    <select name="department_name" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <?php foreach ($departments as $d): ?>
                            <option value="<?php echo htmlspecialchars($d['name']); ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Time-In Role / Task</label>
                    <input type="text" name="time_in_role" placeholder="e.g. PV Array Installation" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>
            </div>

            <!-- Time In & Time Out Inputs -->
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Clock In Time</label>
                    <input type="time" id="addTimeIn" name="time_in" value="08:00" step="60" onchange="onAddTimeChange()" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Clock Out Time</label>
                    <input type="time" id="addTimeOut" name="time_out" value="17:00" step="60" onchange="onAddTimeChange()" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 font-mono">
                </div>
            </div>

            <!-- Auto-Calculate Toggle -->
            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-slate-800 block">Auto-Calculate Work Hours</span>
                    <span class="text-[10px] text-slate-500 font-medium">Standard 8h regular, 1h lunch deduction, & overtime</span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="addAutoCalc" name="auto_calc" value="1" checked onchange="toggleAddAutoCalcMode()" class="sr-only peer">
                    <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-[#0091ea]"></div>
                </label>
            </div>

            <!-- Computed / Manual Hours Cards -->
            <div class="grid grid-cols-3 gap-2">
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Regular Hrs</label>
                    <input type="number" id="addRegularHours" name="regular_hours" value="8.00" step="0.25" min="0" max="8" readonly class="w-full bg-transparent font-mono font-black text-slate-800 text-sm focus:outline-none">
                </div>
                <div class="p-2.5 rounded-xl bg-purple-50/60 border border-purple-200">
                    <label class="text-[10px] font-bold uppercase tracking-wider text-purple-600 block mb-0.5">Credited OT</label>
                    <input type="number" id="addOvertimeHours" name="overtime_hours" value="0" step="1" min="0" max="12" readonly class="w-full bg-transparent font-mono font-black text-purple-700 text-sm focus:outline-none">
                </div>
                <div class="p-2.5 rounded-xl bg-blue-50/60 border border-blue-200">
                    <label class="text-[10px] font-bold uppercase tracking-wider text-blue-600 block mb-0.5">Total Shift</label>
                    <input type="number" id="addTotalHours" name="total_hours" value="8.00" step="0.25" min="0" max="24" readonly class="w-full bg-transparent font-mono font-black text-blue-800 text-sm focus:outline-none">
                </div>
            </div>

            <!-- Status Selector -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Status</label>
                <select id="addStatus" name="status" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="Present">Present (Punctual)</option>
                    <option value="Late">Late (8:00 AM+ arrival)</option>
                    <option value="Overtime">Overtime</option>
                    <option value="Half Day">Half Day</option>
                </select>
            </div>

            <!-- Reason / Admin Notes -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Admin Notes</label>
                <textarea name="admin_notes" rows="2" placeholder="e.g. Manual entry authorized by Project Manager..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30"></textarea>
            </div>

            </div>
            <!-- Actions -->
            <div class="px-5 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/50 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeAddAttendanceModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="saveAddBtn" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b045] hover:to-[#0077c2] text-white text-xs font-black transition-all shadow-md shadow-emerald-500/20 active:scale-95 flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Create Attendance Record</span>
                </button>
            </div>

        </form>

    </div>
</div>

<script>
// --- Shift Calculation Engine ---
function calcShiftHours(timeInStr, timeOutStr) {
    if (!timeInStr) {
        return { regularHours: 0, overtimeHours: 0, totalHours: 0, status: 'Present' };
    }

    const inTimeSub = timeInStr.substring(0, 5);
    const isLate = (inTimeSub >= '08:01');

    if (!timeOutStr) {
        return {
            regularHours: 0,
            overtimeHours: 0,
            totalHours: 0,
            status: isLate ? 'Late' : 'Present'
        };
    }

    const [inH, inM] = inTimeSub.split(':').map(Number);
    const [outH, outM] = timeOutStr.substring(0, 5).split(':').map(Number);

    const inMin = inH * 60 + inM;
    const outMin = outH * 60 + outM;

    if (outMin <= inMin) {
        return { regularHours: 0, overtimeHours: 0, totalHours: 0, status: isLate ? 'Late' : 'Present' };
    }

    // Shift Schedule Boundaries
    const shiftStartMin = 480;  // 8:00 AM
    const shiftEndMin   = 1020; // 5:00 PM
    const lunchStartMin = 720;  // 12:00 PM
    const lunchEndMin   = 780;  // 1:00 PM

    // Regular work effective duration
    const effectiveIn = Math.max(inMin, shiftStartMin);
    const effectiveOut = Math.min(outMin, shiftEndMin);

    let rawRegularMin = Math.max(0, effectiveOut - effectiveIn);
    // Deduct 1 hr lunch if shift spans 12:00 - 13:00
    if (effectiveIn <= lunchStartMin && effectiveOut >= lunchEndMin) {
        rawRegularMin = Math.max(0, rawRegularMin - 60);
    }
    const regularHours = Math.min(8.0, Math.round((rawRegularMin / 60) * 100) / 100);

    // Overtime: past 17:00 (1020 min), per full completed hour
    let overtimeHours = 0;
    if (outMin > shiftEndMin) {
        overtimeHours = Math.floor((outMin - shiftEndMin) / 60);
    }

    const totalHours = Math.round((regularHours + overtimeHours) * 100) / 100;

    let status = 'Present';
    if (isLate) {
        status = 'Late';
    } else if (overtimeHours >= 1) {
        status = 'Overtime';
    } else if (totalHours > 0 && totalHours < 4.0) {
        status = 'Half Day';
    }

    return { regularHours, overtimeHours, totalHours, status };
}

// --- Edit Attendance Modal Controller ---
function openEditAttendanceModal(rec) {
    const modal = document.getElementById('editAttendanceModal');
    if (!modal || !rec) return;

    document.getElementById('editAttendanceId').value = rec.id || '';

    const empName = ((rec.first_name || '') + ' ' + (rec.last_name || '')).trim() || rec.username || 'Personnel';
    document.getElementById('editEmpName').textContent = empName;
    document.getElementById('editEmpInitial').textContent = empName.charAt(0).toUpperCase();
    document.getElementById('editEmpMeta').textContent = (rec.position || 'Technician') + ' • ' + (rec.dept_name || rec.department || 'Operations');
    document.getElementById('editAttDate').textContent = rec.attendance_date || '';

    // Department & Role
    if (document.getElementById('editDeptName')) {
        document.getElementById('editDeptName').value = rec.department_name || rec.dept_name || rec.work_type || '';
    }
    if (document.getElementById('editTimeInRole')) {
        document.getElementById('editTimeInRole').value = rec.time_in_role || '';
    }

    // Time In & Out
    const timeInVal = rec.time_in ? rec.time_in.substring(0, 5) : '';
    const timeOutVal = rec.time_out ? rec.time_out.substring(0, 5) : '';
    document.getElementById('editTimeIn').value = timeInVal;
    document.getElementById('editTimeOut').value = timeOutVal;

    // Hours
    document.getElementById('editRegularHours').value = parseFloat(rec.regular_hours || 0).toFixed(2);
    document.getElementById('editOvertimeHours').value = parseInt(rec.overtime_hours || 0);
    document.getElementById('editTotalHours').value = parseFloat(rec.total_hours || 0).toFixed(2);

    // Status
    document.getElementById('editStatus').value = rec.status || 'Present';

    // Admin Notes
    document.getElementById('editAdminNotes').value = rec.admin_notes || '';

    // Enable auto-calc by default
    document.getElementById('editAutoCalc').checked = true;
    toggleAutoCalcMode();

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeEditAttendanceModal() {
    const modal = document.getElementById('editAttendanceModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

function setEditTimeIn(val) {
    document.getElementById('editTimeIn').value = val;
    onEditTimeChange();
}

function setEditTimeOut(val) {
    document.getElementById('editTimeOut').value = val;
    onEditTimeChange();
}

function toggleAutoCalcMode() {
    const isAuto = document.getElementById('editAutoCalc').checked;
    const regInp = document.getElementById('editRegularHours');
    const otInp  = document.getElementById('editOvertimeHours');
    const totInp = document.getElementById('editTotalHours');

    if (isAuto) {
        regInp.setAttribute('readonly', 'true');
        otInp.setAttribute('readonly', 'true');
        totInp.setAttribute('readonly', 'true');
        regInp.classList.remove('bg-white', 'border', 'border-slate-300', 'px-1');
        otInp.classList.remove('bg-white', 'border', 'border-purple-300', 'px-1');
        totInp.classList.remove('bg-white', 'border', 'border-blue-300', 'px-1');
        onEditTimeChange();
    } else {
        regInp.removeAttribute('readonly');
        otInp.removeAttribute('readonly');
        totInp.removeAttribute('readonly');
        regInp.classList.add('bg-white', 'border', 'border-slate-300', 'px-1');
        otInp.classList.add('bg-white', 'border', 'border-purple-300', 'px-1');
        totInp.classList.add('bg-white', 'border', 'border-blue-300', 'px-1');
    }
}

function onEditTimeChange() {
    const isAuto = document.getElementById('editAutoCalc').checked;
    if (!isAuto) return;

    const inVal = document.getElementById('editTimeIn').value;
    const outVal = document.getElementById('editTimeOut').value;

    const res = calcShiftHours(inVal, outVal);
    document.getElementById('editRegularHours').value = res.regularHours.toFixed(2);
    document.getElementById('editOvertimeHours').value = res.overtimeHours;
    document.getElementById('editTotalHours').value = res.totalHours.toFixed(2);
    document.getElementById('editStatus').value = res.status;
}

function submitEditAttendance(e) {
    e.preventDefault();
    const btn = document.getElementById('saveEditBtn');
    const form = document.getElementById('editAttendanceForm');
    const origHtml = btn.innerHTML;

    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> <span>Saving...</span>`;

    const formData = new FormData(form);

    fetch('api/manage_attendance.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;

        if (data.success) {
            closeEditAttendanceModal();
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success({
                    title: 'Time Updated',
                    message: data.message || 'Daily attendance record updated successfully.'
                });
            }
            setTimeout(() => window.location.reload(), 650);
        } else {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error({
                    title: 'Update Failed',
                    message: data.message || 'Unable to update attendance.'
                });
            } else {
                alert(data.message || 'Error updating attendance.');
            }
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.error({
                title: 'Network Error',
                message: 'Failed to communicate with the server.'
            });
        }
    });
}

// --- Manual Entry Modal Controller ---
function openAddAttendanceModal() {
    const modal = document.getElementById('addAttendanceModal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        onAddTimeChange();
    }
}

function closeAddAttendanceModal() {
    const modal = document.getElementById('addAttendanceModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

function toggleAddAutoCalcMode() {
    const isAuto = document.getElementById('addAutoCalc').checked;
    const regInp = document.getElementById('addRegularHours');
    const otInp  = document.getElementById('addOvertimeHours');
    const totInp = document.getElementById('addTotalHours');

    if (isAuto) {
        regInp.setAttribute('readonly', 'true');
        otInp.setAttribute('readonly', 'true');
        totInp.setAttribute('readonly', 'true');
        regInp.classList.remove('bg-white', 'border', 'border-slate-300', 'px-1');
        otInp.classList.remove('bg-white', 'border', 'border-purple-300', 'px-1');
        totInp.classList.remove('bg-white', 'border', 'border-blue-300', 'px-1');
        onAddTimeChange();
    } else {
        regInp.removeAttribute('readonly');
        otInp.removeAttribute('readonly');
        totInp.removeAttribute('readonly');
        regInp.classList.add('bg-white', 'border', 'border-slate-300', 'px-1');
        otInp.classList.add('bg-white', 'border', 'border-purple-300', 'px-1');
        totInp.classList.add('bg-white', 'border', 'border-blue-300', 'px-1');
    }
}

function onAddTimeChange() {
    const isAuto = document.getElementById('addAutoCalc').checked;
    if (!isAuto) return;

    const inVal = document.getElementById('addTimeIn').value;
    const outVal = document.getElementById('addTimeOut').value;

    const res = calcShiftHours(inVal, outVal);
    document.getElementById('addRegularHours').value = res.regularHours.toFixed(2);
    document.getElementById('addOvertimeHours').value = res.overtimeHours;
    document.getElementById('addTotalHours').value = res.totalHours.toFixed(2);
    document.getElementById('addStatus').value = res.status;
}

function submitAddAttendance(e) {
    e.preventDefault();
    const btn = document.getElementById('saveAddBtn');
    const form = document.getElementById('addAttendanceForm');
    const origHtml = btn.innerHTML;

    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> <span>Creating...</span>`;

    const formData = new FormData(form);

    fetch('api/manage_attendance.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;

        if (data.success) {
            closeAddAttendanceModal();
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success({
                    title: 'Record Created',
                    message: data.message || 'Attendance record logged successfully.'
                });
            }
            setTimeout(() => window.location.reload(), 650);
        } else {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error({
                    title: 'Creation Failed',
                    message: data.message || 'Unable to create attendance record.'
                });
            } else {
                alert(data.message || 'Error creating attendance record.');
            }
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.error({
                title: 'Network Error',
                message: 'Failed to communicate with the server.'
            });
        }
    });
}

// Close modals on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeEditAttendanceModal();
        closeAddAttendanceModal();
        closeAdminPhotoViewer();
    }
});

// Photo viewer modal
function openAdminPhotoViewer(imgSrc, name, timeInfo, status) {
    const modal = document.getElementById('adminPhotoModal');
    document.getElementById('adminViewerImg').src = imgSrc;
    document.getElementById('adminViewerName').textContent = name;
    document.getElementById('adminViewerTime').textContent = timeInfo;
    document.getElementById('adminViewerBadge').textContent = status;

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeAdminPhotoViewer() {
    const modal = document.getElementById('adminPhotoModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
