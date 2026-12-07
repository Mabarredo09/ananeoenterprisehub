<?php
// staff/dashboard.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
global $conn;
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

// Auth Check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$pageTitle = 'Crew Command & Dispatch';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Staff';

// Fetch user profile details
$userStmt = $conn->prepare("
    SELECT u.*, d.name AS dept_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.id = ?
");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$userData = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

$fullName = trim(($userData['first_name'] ?? '') . ' ' . ($userData['last_name'] ?? ''));
if (empty($fullName)) $fullName = $username;
$position = $userData['position'] ?? 'Solar Field Technician';
require_once __DIR__ . '/includes/assignment_helper.php';

$deptName = $userData['dept_name'] ?? 'Field Operations';

// 1. Fetch Only Projects Assigned to this Logged-in Technician
$projRes = $conn->query("
    SELECT p.*, 
           COALESCE(NULLIF(p.inverter_model, ''), q.inverter_model, '') AS inverter_model,
           COALESCE(NULLIF(p.battery_specs, ''), q.battery_specs, '') AS battery_specs
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ORDER BY p.created_at DESC
");
$myProjects = [];
$myProjectIds = [];
if ($projRes) {
    while ($p = $projRes->fetch_assoc()) {
        if (isUserAssignedToCrew($p['assigned_crew_json'] ?? '', $userId, $username)) {
            $myProjects[] = $p;
            $myProjectIds[] = (int)$p['id'];
        }
    }
}
// Show ONLY assigned projects on the user side
$displayProjects = $myProjects;
$allActiveProjects = $myProjects;

// 2. Fetch Only Maintenance Dispatches Assigned to this Logged-in Technician
$maintRes = $conn->query("
    SELECT * FROM solar_maintenance_records 
    ORDER BY 
        CASE 
            WHEN status = 'Scheduled' AND scheduled_date < CURDATE() THEN 1
            WHEN status = 'In Progress' THEN 2
            WHEN status = 'Scheduled' THEN 3
            ELSE 4
        END,
        scheduled_date ASC
");
$myMaintenance = [];
$openDispatchesCount = 0;
if ($maintRes) {
    while ($m = $maintRes->fetch_assoc()) {
        if (isUserAssignedToCrew($m['assigned_crew_json'] ?? '', $userId, $username)) {
            $myMaintenance[] = $m;
            if (in_array($m['status'], ['Scheduled', 'In Progress', 'Overdue'])) {
                $openDispatchesCount++;
            }
        }
    }
}
// Show ONLY assigned maintenance dispatches on the user side
$displayMaintenance = $myMaintenance;

// 3. Fetch Field Evidence for This User and Their Assigned Projects
$evWhere = "taken_by_user_id = {$userId} OR taken_by_name LIKE '%{$username}%'";
if (!empty($myProjectIds)) {
    $pList = implode(',', $myProjectIds);
    $evWhere .= " OR project_id IN ({$pList})";
}
$evQuery = "
    SELECT * FROM solar_field_evidence 
    WHERE {$evWhere}
    ORDER BY captured_at DESC 
    LIMIT 6
";
$evRes = $conn->query($evQuery);
$recentEvidence = [];
if ($evRes) {
    while ($ev = $evRes->fetch_assoc()) {
        $recentEvidence[] = $ev;
    }
}
$myEvCountRes = $conn->query("SELECT COUNT(*) AS cnt FROM solar_field_evidence WHERE {$evWhere}");
$myEvidenceCount = $myEvCountRes ? (int)$myEvCountRes->fetch_assoc()['cnt'] : count($recentEvidence);

// 4. Fetch Upcoming Calendar Events for Assigned Sites & Tasks
$calRes = $conn->query("
    SELECT * FROM calendar_events 
    WHERE start_date >= CURDATE() 
    ORDER BY start_date ASC
");
$upcomingEvents = [];
if ($calRes) {
    while ($ev = $calRes->fetch_assoc()) {
        $isAssignedEvent = isUserAssignedToCrew($ev['assigned_crew_json'] ?? '', $userId, $username);
        if (!$isAssignedEvent && !empty($ev['project_id']) && in_array((int)$ev['project_id'], $myProjectIds)) {
            $isAssignedEvent = true;
        }
        if ($isAssignedEvent) {
            $upcomingEvents[] = $ev;
            if (count($upcomingEvents) >= 4) break;
        }
    }
}

$todayDate = date('Y-m-d');
$todayAttStmt = $conn->prepare("SELECT id, time_in, time_out, status FROM attendance WHERE user_id = ? AND attendance_date = ?");
$todayAttStmt->bind_param("is", $userId, $todayDate);
$todayAttStmt->execute();
$userTodayAttendance = $todayAttStmt->get_result()->fetch_assoc();
$todayAttStmt->close();

require_once __DIR__ . '/includes/header.php';

// Identify primary assignment for the Immediate Dispatch Hero Layer
$primaryProject = !empty($displayProjects) ? $displayProjects[0] : null;
$primaryStageNum = $primaryProject ? (int)($primaryProject['current_stage'] ?? 1) : 1;
$primaryProgressPct = min(100, max(15, round((min(7, $primaryStageNum) / 7) * 100)));

// Stages map for the installation milestone stepper
$stageNames = [
    1 => 'Site Survey & Permits',
    2 => 'BOM Staged & Delivered',
    3 => 'Roof Racking & Mounting',
    4 => 'PV Modules & Stringing',
    5 => 'Inverter & BOS Wiring',
    6 => 'Testing & Commissioning',
    7 => 'Utility Net Metering',
    8 => 'Handover & Complete'
];
?>

<div class="space-y-6 max-w-7xl mx-auto">

    <?php if (!$userTodayAttendance || empty($userTodayAttendance['time_in'])): ?>
    <!-- Attendance Check-In Alert Banner -->
    <div class="p-4 rounded-2xl bg-gradient-to-r from-amber-500/15 via-rose-500/10 to-amber-500/15 border border-amber-500/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-700 flex items-center justify-center shrink-0 border border-amber-500/30">
                <svg class="w-5 h-5 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div>
                <h3 class="text-xs font-black text-amber-900 uppercase tracking-wider">Attendance Clock-In Required</h3>
                <p class="text-xs text-amber-800 font-medium">You have not clocked in for today yet. Mandatory live photo verification is required.</p>
            </div>
        </div>
        <a href="attendance.php" class="px-4 py-2 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:brightness-110 text-white font-black text-xs shadow-md shadow-emerald-500/20 flex items-center justify-center gap-2 transition-all">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            <span>Clock In with Photo &rarr;</span>
        </a>
    </div>
    <?php endif; ?>

    <!-- ============================================== -->
    <!-- 1. MASTER FIELD CREW COMMAND DECK (HERO)       -->
    <!-- ============================================== -->
    <div class="hero-command-deck p-5 sm:p-7 text-white mb-6">
        
        <!-- Header Sub-Deck: Identity & Real-time Solar Telemetry -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-white/10">
            <div class="flex items-center gap-3.5">
                <div class="relative">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white font-black text-base flex items-center justify-center shadow-lg shadow-emerald-500/20 border border-white/20">
                        <?php echo strtoupper(substr($fullName, 0, 1)); ?>
                    </div>
                    <span class="absolute -bottom-0.5 -right-0.5 w-3.5 h-3.5 rounded-full bg-emerald-400 ring-2 ring-[#0b1220] animate-pulse"></span>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <?php if ($userTodayAttendance && !empty($userTodayAttendance['time_in'])): ?>
                            <a href="attendance.php" class="telemetry-chip-dark-emerald text-[10px] hover:brightness-125 transition-all">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span>
                                <span>Shift Active &bull; In: <?php echo date('h:i A', strtotime($userTodayAttendance['time_in'])); ?></span>
                            </a>
                        <?php else: ?>
                            <a href="attendance.php" class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40 hover:bg-amber-500/30 transition-all flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                                <span>Not Clocked In &rarr;</span>
                            </a>
                        <?php endif; ?>

                        <span class="telemetry-chip-dark font-mono text-[10px]">
                            TECH-<?php echo str_pad($userId, 4, '0', STR_PAD_LEFT); ?>
                        </span>
                        <span class="telemetry-chip-dark text-[10px]">
                            <?php echo htmlspecialchars($deptName); ?> &bull; <?php echo htmlspecialchars($position); ?>
                        </span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight mt-1">
                        Field Engineering Command
                    </h1>
                </div>
            </div>

            <!-- Environmental & Regional Telemetry Chips -->
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="telemetry-chip-dark">
                    <span class="text-amber-400">☀️</span>
                    <span>4.8 kWh/m² Peak Irradiance</span>
                </span>
                <span class="telemetry-chip-dark">
                    <span class="text-[#0091ea]">⚡</span>
                    <span>230V Nominal Grid</span>
                </span>
                <span class="telemetry-chip-dark font-mono">
                    <span class="text-slate-400">🕒</span>
                    <span>Manila <?php echo date('h:i A'); ?></span>
                </span>
            </div>
        </div>

        <!-- Center Dispatch Cockpit: Primary Assignment & Direct Controls -->
        <?php if ($primaryProject): ?>
        <div class="py-6 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            
            <!-- Left Wing (7 Cols): Assignment Telemetry & Location -->
            <div class="lg:col-span-7 space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="telemetry-chip-dark-blue font-mono text-[10px]">
                        PRIMARY DISPATCH TODAY &bull; <?php echo htmlspecialchars($primaryProject['project_code']); ?>
                    </span>
                    <span class="telemetry-chip-dark text-[10px]">
                        <?php echo htmlspecialchars($primaryProject['system_size_kwp']); ?> kWp <?php echo htmlspecialchars($primaryProject['system_type']); ?>
                    </span>
                    <?php if ($primaryStageNum >= 8): ?>
                        <span class="telemetry-chip-dark-emerald text-[10px]">
                            Stage Complete &bull; <?php echo htmlspecialchars($stageNames[8] ?? 'Handover & Complete'); ?>
                        </span>
                    <?php else: ?>
                        <span class="telemetry-chip-dark-emerald text-[10px]">
                            Stage <?php echo $primaryStageNum; ?>/7: <?php echo htmlspecialchars($stageNames[$primaryStageNum] ?? ($primaryProject['stage_name'] ?? 'In Progress')); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div>
                    <h2 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                        <?php echo htmlspecialchars($primaryProject['client_name']); ?>
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-300 mt-1 flex items-start sm:items-center gap-2">
                        <svg class="w-4 h-4 text-emerald-400 shrink-0 mt-0.5 sm:mt-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span class="text-slate-200"><?php echo htmlspecialchars($primaryProject['site_address'] ?? 'Site address on file'); ?></span>
                        <?php if (!empty($primaryProject['site_address'])): ?>
                            <a href="https://maps.google.com/?q=<?php echo urlencode($primaryProject['site_address']); ?>" target="_blank" rel="noopener" class="px-2 py-0.5 rounded bg-blue-500/20 hover:bg-blue-500/30 text-blue-300 font-bold text-[11px] border border-blue-400/30 inline-flex items-center gap-1 transition-colors">
                                <span>Navigate ↗</span>
                            </a>
                        <?php endif; ?>
                    </p>
                </div>

                <!-- Hardware Specs Inset -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div class="hero-inset-card-dark p-3 text-xs">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Inverter System</span>
                        <span class="font-bold text-white font-mono text-[11px]">
                            <?php echo !empty($primaryProject['inverter_model']) ? htmlspecialchars($primaryProject['inverter_model']) : 'Tier-1 Hybrid Inverter'; ?>
                        </span>
                    </div>
                    <div class="hero-inset-card-dark p-3 text-xs">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Storage / Battery Specs</span>
                        <span class="font-bold text-white font-mono text-[11px]">
                            <?php echo !empty($primaryProject['battery_specs']) ? htmlspecialchars($primaryProject['battery_specs']) : 'Grid-Tie / Direct DC Link'; ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Right Wing (5 Cols): Milestone Stepper & Direct Action Dial -->
            <div class="lg:col-span-5 hero-inset-card-dark p-4 sm:p-5 flex flex-col justify-between gap-4">
                <div class="space-y-3">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-300">Installation Milestone</span>
                        <span class="font-mono font-bold text-emerald-400"><?php echo $primaryProgressPct; ?>% Complete</span>
                    </div>
                    
                    <div class="w-full bg-slate-800 h-2 rounded-full overflow-hidden border border-white/5">
                        <div class="bg-gradient-to-r from-[#0091ea] to-[#00c853] h-full rounded-full transition-all duration-500" style="width: <?php echo $primaryProgressPct; ?>%"></div>
                    </div>

                    <!-- 7 discrete milestone dots -->
                    <div class="grid grid-cols-7 gap-1 pt-1 text-center">
                        <?php for ($s = 1; $s <= 7; $s++): 
                            $isDone = ($s < $primaryStageNum);
                            $isCurrent = ($s == $primaryStageNum);
                        ?>
                        <div class="flex flex-col items-center gap-1">
                            <span class="w-2 h-2 rounded-full <?php echo $isCurrent ? 'bg-[#0091ea] ring-2 ring-blue-400/40' : ($isDone ? 'bg-[#00c853]' : 'bg-slate-700'); ?>"></span>
                            <span class="text-[8px] font-bold truncate max-w-[45px] <?php echo $isCurrent ? 'text-blue-300' : ($isDone ? 'text-slate-300' : 'text-slate-600'); ?>">
                                <?php echo explode(' ', $stageNames[$s] ?? '')[0]; ?>
                            </span>
                        </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <!-- Site Call, Progress & Photo Buttons -->
                <div class="grid grid-cols-1 <?php echo !empty($primaryProject['client_phone']) ? 'sm:grid-cols-3' : 'sm:grid-cols-2'; ?> gap-2 pt-2 border-t border-white/10">
                    <?php if (!empty($primaryProject['client_phone'])): ?>
                    <a href="tel:<?php echo htmlspecialchars($primaryProject['client_phone']); ?>" class="py-2.5 px-3 bg-white/10 hover:bg-white/15 text-white text-xs font-bold rounded-xl border border-white/15 transition-colors flex items-center justify-center gap-1.5 btn-press">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                        <span>Call Client</span>
                    </a>
                    <?php endif; ?>

                    <button type="button" onclick="openStaffStageModal(<?php echo $primaryProject['id']; ?>, '<?php echo htmlspecialchars($primaryProject['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($primaryProject['client_name'])); ?>', <?php echo (int)($primaryProject['current_stage'] ?? 1); ?>, '<?php echo htmlspecialchars($primaryProject['installation_status'] ?? 'In Progress'); ?>')" class="py-2.5 px-3 bg-gradient-to-r from-blue-600 to-[#0091ea] hover:opacity-95 text-white text-xs font-bold rounded-xl transition-all flex items-center justify-center gap-1.5 btn-press shadow-sm">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                        <span>Update Progress</span>
                    </button>

                    <a href="evidence.php?project_id=<?php echo $primaryProject['id']; ?>" class="py-2.5 px-3 bg-[#00c853] hover:bg-[#00a846] text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-1.5 btn-press shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>Take Site Photo</span>
                    </a>
                </div>
            </div>

        </div>
        <?php else: ?>
        <div class="py-8 text-center text-slate-400">
            <p class="text-xs font-bold text-white">All Field Assignments Up-to-Date</p>
            <p class="text-[11px] text-slate-400 mt-1">Review the active installations catalog or check scheduled O&M dispatches below.</p>
        </div>
        <?php endif; ?>

        <!-- Bottom Integrated Rapid Dispatch Bar -->
        <div class="pt-4 border-t border-white/10 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex flex-wrap items-center gap-2">
                <a href="evidence.php" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 text-white font-bold text-[11px] border border-white/15 transition-all flex items-center gap-1.5 btn-press">
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Log Evidence</span>
                </a>
                <a href="maintenance.php" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 text-white font-bold text-[11px] border border-white/15 transition-all flex items-center gap-1.5 btn-press">
                    <svg class="w-3.5 h-3.5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    <span>O&M Checklists</span>
                </a>
                <a href="inventory.php" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 text-white font-bold text-[11px] border border-white/15 transition-all flex items-center gap-1.5 btn-press">
                    <svg class="w-3.5 h-3.5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    <span>BOM Stock</span>
                </a>
                <a href="calendar.php" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 text-white font-bold text-[11px] border border-white/15 transition-all flex items-center gap-1.5 btn-press">
                    <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>Schedule</span>
                </a>
            </div>

            <div class="text-[11px] text-slate-400 font-mono flex items-center gap-2">
                <span>Active Sites: <strong class="text-white"><?php echo count($myProjects); ?></strong></span>
                <span class="text-slate-600">&bull;</span>
                <span>Open Dispatches: <strong class="text-rose-400"><?php echo $openDispatchesCount; ?></strong></span>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3. REAL-TIME TELEMETRY DECK (Bespoke Inset Strip)-->
    <!-- ============================================== -->
    <div class="layer-surface p-2 sm:p-3">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
            
            <!-- Metric 1: Assigned Installations -->
            <div class="p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between text-xs text-slate-400 font-bold uppercase tracking-wider mb-1">
                    <span>Assigned Jobs</span>
                    <span class="w-2 h-2 rounded-full bg-[#0091ea]"></span>
                </div>
                <div class="my-2">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 tabular-nums font-mono">
                        <?php echo count($myProjects); ?>
                    </span>
                    <span class="text-xs text-slate-400 font-medium ml-1">sites</span>
                </div>
                <div class="text-[11px] text-slate-500 font-medium flex items-center justify-between">
                    <span>Assigned to you</span>
                    <a href="projects.php" class="text-[#0091ea] font-bold hover:underline">Directory &rarr;</a>
                </div>
            </div>

            <!-- Metric 2: O&M Service Tickets -->
            <div class="p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between text-xs text-slate-400 font-bold uppercase tracking-wider mb-1">
                    <span>O&M Dispatches</span>
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                </div>
                <div class="my-2">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 tabular-nums font-mono">
                        <?php echo count($displayMaintenance); ?>
                    </span>
                    <span class="text-xs text-slate-400 font-medium ml-1">tickets</span>
                </div>
                <div class="text-[11px] text-slate-500 font-medium flex items-center justify-between">
                    <span><?php echo $openDispatchesCount; ?> open tickets</span>
                    <a href="maintenance.php" class="text-rose-600 font-bold hover:underline">Checklists &rarr;</a>
                </div>
            </div>

            <!-- Metric 3: Verified Photos Logged -->
            <div class="p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between text-xs text-slate-400 font-bold uppercase tracking-wider mb-1">
                    <span>Field QA Photos</span>
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                </div>
                <div class="my-2">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 tabular-nums font-mono">
                        <?php echo $myEvidenceCount; ?>
                    </span>
                    <span class="text-xs text-slate-400 font-medium ml-1">verified</span>
                </div>
                <div class="text-[11px] text-slate-500 font-medium flex items-center justify-between">
                    <span>GPS &amp; QA tagged</span>
                    <a href="evidence.php" class="text-emerald-600 font-bold hover:underline">Gallery &rarr;</a>
                </div>
            </div>

            <!-- Metric 4: Upcoming Schedule -->
            <div class="p-4 sm:p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between text-xs text-slate-400 font-bold uppercase tracking-wider mb-1">
                    <span>Upcoming Visits</span>
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                </div>
                <div class="my-2">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 tabular-nums font-mono">
                        <?php echo count($upcomingEvents); ?>
                    </span>
                    <span class="text-xs text-slate-400 font-medium ml-1">scheduled</span>
                </div>
                <div class="text-[11px] text-slate-500 font-medium flex items-center justify-between">
                    <span>Site calendar</span>
                    <a href="calendar.php" class="text-amber-600 font-bold hover:underline">Schedule &rarr;</a>
                </div>
            </div>

        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4. ACTIVE SOLAR INSTALLATIONS WORKBENCH        -->
    <!-- ============================================== -->
    <div class="layer-surface p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900">
                    Active Solar Installation Projects
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Assigned EPC commercial and residential rooftop deployments.</p>
            </div>
            <a href="projects.php" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold text-xs border border-slate-200 transition-colors btn-press">
                <span>View Full Projects Directory (<?php echo count($displayProjects); ?>)</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </a>
        </div>

        <?php if (empty($displayProjects)): ?>
            <div class="p-10 text-center text-slate-400 layer-inset">
                <svg class="w-10 h-10 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <p class="text-xs font-bold text-slate-700">No active solar projects assigned yet.</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Project assignments will appear here once dispatched by management.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($displayProjects as $pj): 
                    $stageNum = (int)($pj['current_stage'] ?? 1);
                    $progressPct = min(100, max(15, round((min(7, $stageNum) / 7) * 100)));
                    $stageLabel = $stageNames[$stageNum] ?? ($pj['stage_name'] ?? 'In Progress');
                ?>
                <div class="p-5 rounded-2xl border border-slate-200/90 hover:border-slate-300 hover:shadow-xs transition-all bg-white flex flex-col justify-between">
                    <div>
                        <!-- Header: Code & kWp Sizing -->
                        <div class="flex items-center justify-between gap-2 mb-2.5">
                            <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono font-bold text-[11px]">
                                <?php echo htmlspecialchars($pj['project_code']); ?>
                            </span>
                            <span class="craft-badge-blue text-[10px] font-bold">
                                <?php echo htmlspecialchars($pj['system_size_kwp']); ?> kWp &bull; <?php echo htmlspecialchars($pj['system_type']); ?>
                            </span>
                        </div>

                        <!-- Client & Location -->
                        <h4 class="font-bold text-slate-900 text-sm truncate"><?php echo htmlspecialchars($pj['client_name']); ?></h4>
                        <p class="text-[11px] text-slate-500 line-clamp-1 mt-0.5 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span><?php echo htmlspecialchars($pj['site_address'] ?? 'Site address pending'); ?></span>
                        </p>

                        <!-- Hardware Inset -->
                        <?php if (!empty($pj['inverter_model'])): ?>
                            <div class="mt-3 px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200/70 text-[10px] text-slate-600 font-medium truncate">
                                <span class="font-bold text-slate-700">Inverter:</span> <?php echo htmlspecialchars($pj['inverter_model']); ?>
                            </div>
                        <?php endif; ?>

                        <!-- Milestone Progress Bar -->
                        <div class="mt-3 space-y-1">
                            <div class="flex justify-between items-center text-[10px] font-bold text-slate-500">
                                <span><?php echo ($stageNum >= 8) ? 'Stage 7 Complete: Handover' : 'Stage ' . $stageNum . ': ' . htmlspecialchars($stageLabel); ?></span>
                                <span class="font-mono"><?php echo $progressPct; ?>%</span>
                            </div>
                            <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-gradient-to-r from-[#0091ea] to-[#00c853] h-full rounded-full transition-all" style="width: <?php echo $progressPct; ?>%"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                        <?php if (!empty($pj['client_phone'])): ?>
                            <a href="tel:<?php echo htmlspecialchars($pj['client_phone']); ?>" class="text-slate-600 hover:text-slate-900 font-bold text-[11px] flex items-center gap-1 btn-press">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <span>Call</span>
                            </a>
                        <?php else: ?>
                            <span class="text-slate-400 text-[11px]">&bull; In Progress</span>
                        <?php endif; ?>
                        
                        <div class="flex items-center gap-1.5">
                            <button type="button" onclick="openStaffStageModal(<?php echo $pj['id']; ?>, '<?php echo htmlspecialchars($pj['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($pj['client_name'])); ?>', <?php echo $stageNum; ?>, '<?php echo htmlspecialchars($pj['installation_status'] ?? 'In Progress'); ?>')" class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg font-bold text-[11px] transition-colors flex items-center gap-1 btn-press" title="Update Milestone Progress">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                <span>Progress</span>
                            </button>
                            <a href="evidence.php?project_id=<?php echo $pj['id']; ?>" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-[#0091ea] rounded-lg font-bold text-[11px] transition-colors flex items-center gap-1 btn-press">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>+ Photo</span>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ============================================== -->
    <!-- 5. TWO-COLUMN: MAINTENANCE & RECENT EVIDENCE   -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        
        <!-- LEFT: Scheduled Maintenance Dispatches -->
        <div class="layer-surface p-6 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        Scheduled O&M Dispatches
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">Preventive wash, Voc/Isc electrical testing, and inverter servicing.</p>
                </div>
                <a href="maintenance.php" class="text-xs font-bold text-rose-600 hover:underline">All Tickets &rarr;</a>
            </div>

            <?php if (empty($displayMaintenance)): ?>
                <div class="p-8 text-center text-slate-400 text-xs font-medium layer-inset">
                    No active maintenance dispatches scheduled.
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($displayMaintenance as $mt): 
                        $isUrgent = ($mt['priority'] === 'Urgent / Critical');
                        $isHigh = ($mt['priority'] === 'High');
                    ?>
                    <div class="p-4 rounded-xl border border-slate-200/80 hover:border-slate-300 transition-all bg-slate-50/50 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-[11px] text-slate-700 bg-white px-2 py-0.5 rounded border border-slate-200">
                                    <?php echo htmlspecialchars($mt['maintenance_code']); ?>
                                </span>
                                <?php if ($isUrgent): ?>
                                    <span class="craft-badge-rose text-[10px]">Urgent / Critical</span>
                                <?php elseif ($isHigh): ?>
                                    <span class="craft-badge-amber text-[10px]">High Priority</span>
                                <?php else: ?>
                                    <span class="craft-badge-neutral text-[10px]">Routine</span>
                                <?php endif; ?>
                            </div>
                            <h4 class="font-bold text-xs text-slate-900 truncate"><?php echo htmlspecialchars($mt['client_name']); ?></h4>
                            <p class="text-[11px] text-slate-500 truncate"><?php echo htmlspecialchars($mt['service_type']); ?> &bull; <span class="text-slate-400 font-mono"><?php echo date('M d, Y', strtotime($mt['scheduled_date'])); ?></span></p>
                        </div>

                        <a href="maintenance.php" class="px-3.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs rounded-xl shadow-xs transition-colors shrink-0 text-center btn-press">
                            Open Checklist
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- RIGHT: Recent Field Evidence & QA Feedback -->
        <div class="layer-surface p-6 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        Field Evidence &amp; QA Status
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">Real site photos, barcode tags, and engineering QA reviews.</p>
                </div>
                <a href="evidence.php" class="text-xs font-bold text-emerald-600 hover:underline">Full Gallery &rarr;</a>
            </div>

            <?php if (empty($recentEvidence)): ?>
                <div class="p-8 text-center text-slate-400 text-xs font-medium layer-inset">
                    No field evidence logged yet. Use "+ Log Site Photo" to record site installation photos.
                </div>
            <?php else: ?>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <?php foreach ($recentEvidence as $ev): 
                        $status = $ev['qa_status'] ?? 'Pending Review';
                        $statusBadge = ($status === 'Approved') ? 'bg-emerald-600 text-white' : (($status === 'Action Required') ? 'bg-rose-600 text-white' : 'bg-amber-400 text-slate-900');
                        $photoUrl = htmlspecialchars($ev['photo_url']);
                        if (!str_starts_with($photoUrl, 'http') && !str_starts_with($photoUrl, '../') && !str_starts_with($photoUrl, '/')) {
                            $photoUrl = '../' . $photoUrl;
                        }
                    ?>
                    <a href="evidence.php" class="group relative rounded-xl overflow-hidden aspect-square border border-slate-200 block shadow-xs hover:shadow-sm transition-all img-contain-outline btn-press">
                        <img src="<?php echo $photoUrl; ?>" alt="Site photo" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/90 via-slate-900/20 to-transparent p-2.5 flex flex-col justify-between">
                            <span class="self-start px-2 py-0.5 rounded text-[9px] font-black uppercase tracking-wider <?php echo $statusBadge; ?>">
                                <?php echo htmlspecialchars($status); ?>
                            </span>
                            <div class="text-white">
                                <span class="font-mono font-bold text-[9px] text-emerald-400 block"><?php echo htmlspecialchars($ev['project_code']); ?></span>
                                <p class="text-[11px] font-bold truncate leading-tight"><?php echo htmlspecialchars($ev['title']); ?></p>
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

</div>

<!-- ============================================== -->
<!-- MODAL: STAFF MILESTONE PROGRESS UPDATE         -->
<!-- ============================================== -->
<div id="staffStageModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 backdrop-blur-md p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl" id="staffStageCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-start bg-slate-50/70 shrink-0" style="flex-shrink: 0;">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block font-mono">Field Crew Milestone</span>
                        <h3 class="text-base font-black text-slate-900 tracking-tight">Update Project Installation Stage</h3>
                    </div>
                </div>
            </div>
            
            <button type="button" onclick="closeStaffStageModal()" class="text-slate-400 hover:text-slate-700 p-2 rounded-xl transition-colors hover:bg-slate-100 btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="staffStageForm" onsubmit="handleStaffStageSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <input type="hidden" name="action" value="update_project_stage">
                <input type="hidden" name="project_id" id="staffStageProjectId" value="">

                <!-- Recessed Inset -->
                <div class="layer-inset p-3.5 rounded-2xl grid grid-cols-2 gap-2 text-xs border border-slate-200/80">
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Project Ref</span>
                        <span id="staffStageProjectCode" class="font-bold text-[#0091ea] font-mono text-xs">PRJ-000</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Current Milestone</span>
                        <span id="staffStageCurrentBadge" class="font-bold text-emerald-700 text-xs">Stage 1 (14%)</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Client &amp; Site</span>
                        <span id="staffStageClientName" class="font-extrabold text-slate-900 truncate block text-xs">Client Name</span>
                    </div>
                </div>

                <!-- Milestone Selection -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Select Milestone Stage Achieved
                    </label>
                    <div class="space-y-1.5 max-h-56 overflow-y-auto p-1 custom-scrollbar" id="staffStagesList">
                        <!-- Stages 1 to 7 -->
                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="1" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 1: Site Survey &amp; Engineering Assessment</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">14%</span>
                                </div>
                                <p class="text-[10px] text-slate-500">Structural roof assessment &amp; electrical service panel check.</p>
                            </div>
                        </label>

                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="2" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 2: BOM Hardware Staged &amp; Dispatched</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">28%</span>
                                </div>
                                <p class="text-[10px] text-slate-500">Panels, inverter, rails, and BOS materials staged &amp; delivered.</p>
                            </div>
                        </label>

                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="3" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 3: Roof Racking, Flashings &amp; Mounting</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">43%</span>
                                </div>
                                <p class="text-[10px] text-slate-500">L-feet anchored, flashings waterproofed, and rails secured.</p>
                            </div>
                        </label>

                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="4" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 4: PV Modules &amp; DC String Wiring</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">57%</span>
                                </div>
                                <p class="text-[10px] text-slate-500">Modules clamped, MC4 connectors crimped, and DC series strings run.</p>
                            </div>
                        </label>

                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="5" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 5: Inverter, BOS &amp; Battery Wiring</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">71%</span>
                                </div>
                                <p class="text-[10px] text-slate-500">Inverter mounted, AC/DC combiner, conduit run, ESS battery linked.</p>
                            </div>
                        </label>

                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="6" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 6: Testing &amp; Electrical Commissioning</span>
                                    <span class="font-mono text-[10px] font-bold text-slate-400">86%</span>
                                </div>
                                <p class="text-[10px] text-slate-500">Voc/Isc testing, insulation test, torque check, initial energization.</p>
                            </div>
                        </label>

                        <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                            <input type="radio" name="current_stage" value="7" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                            <div class="flex-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-black text-xs text-slate-900">Stage 7: Utility Net-Metering &amp; Client Handover</span>
                                    <span class="font-mono text-[10px] font-bold text-emerald-600 font-black">100% Complete</span>
                                </div>
                                <p class="text-[10px] text-slate-500">Net-metering activated, monitoring app configured, handover complete.</p>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Installation Status & Remarks -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Site Execution Status
                        </label>
                        <select name="installation_status" id="staffStageStatus" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea]">
                            <option value="Scheduled">Scheduled</option>
                            <option value="In Progress">In Progress</option>
                            <option value="On Hold">On Hold (Inclement Weather / Access)</option>
                            <option value="Completed">Completed / Handed Over</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Field Notes / Observations
                        </label>
                        <input type="text" name="remarks" id="staffStageRemarks" placeholder="e.g. Inverter installed, grid sync test OK" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-2.5 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeStaffStageModal()" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors btn-press">
                    Cancel
                </button>
                <button type="submit" id="staffSaveStageBtn" class="px-5 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-bold text-xs rounded-xl shadow-md transition-all btn-press">
                    Save Stage Progress
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openStaffStageModal(projectId, projectCode, clientName, currentStage, installStatus) {
        document.getElementById('staffStageProjectId').value = projectId;
        document.getElementById('staffStageProjectCode').textContent = projectCode;
        document.getElementById('staffStageClientName').textContent = clientName || 'Client';

        const stageNum = parseInt(currentStage) || 1;
        const pct = Math.min(100, Math.round((stageNum / 7) * 100));
        document.getElementById('staffStageCurrentBadge').textContent = `Stage ${stageNum} (${pct}%)`;

        const radios = document.querySelectorAll('#staffStageModal input[name="current_stage"]');
        radios.forEach(r => {
            r.checked = (parseInt(r.value) === stageNum);
            highlightStaffStage(r);
        });

        const statusSelect = document.getElementById('staffStageStatus');
        if (statusSelect) {
            statusSelect.value = installStatus || (stageNum === 7 ? 'Completed' : 'In Progress');
        }

        document.getElementById('staffStageRemarks').value = '';

        const modal = document.getElementById('staffStageModal');
        const card = document.getElementById('staffStageCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function highlightStaffStage(radio) {
        const allOptions = document.querySelectorAll('#staffStageModal .staff-stage-option');
        allOptions.forEach(opt => {
            const r = opt.querySelector('input[type="radio"]');
            if (r && r.checked) {
                opt.classList.add('border-[#0091ea]', 'bg-blue-50/40', 'ring-1', 'ring-[#0091ea]/30');
            } else {
                opt.classList.remove('border-[#0091ea]', 'bg-blue-50/40', 'ring-1', 'ring-[#0091ea]/30');
            }
        });
    }

    function closeStaffStageModal() {
        const modal = document.getElementById('staffStageModal');
        const card = document.getElementById('staffStageCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    async function handleStaffStageSubmit(e) {
        e.preventDefault();
        const btn = document.getElementById('staffSaveStageBtn');
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="inline-block animate-spin mr-1.5">&circlearrowright;</span> Saving...';

        const formData = new FormData(e.target);

        try {
            const res = await fetch('../admin/api/manage_project_flow.php', {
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
                closeStaffStageModal();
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
            alert('An unexpected error occurred while saving project stage.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>