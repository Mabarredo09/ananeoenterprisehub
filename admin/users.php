<?php
// admin/users.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once '../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
ensureSolarWorkflowSchema($conn);

$pageTitle = 'Users & Personnel Directory - Ananeo Hub';

// ==========================================
// FORM SUBMISSION HANDLERS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    
    // --- ADD USER ---
    if ($_POST['action'] == 'add') {
        $fname = preg_replace('/\s+/', ' ', trim($_POST['first_name']));
        $mname = preg_replace('/\s+/', ' ', trim($_POST['middle_name'] ?? ''));
        $lname = preg_replace('/\s+/', ' ', trim($_POST['last_name']));
        $age = !empty($_POST['age']) ? (int)$_POST['age'] : null;
        $address = preg_replace('/\s+/', ' ', trim($_POST['address'] ?? ''));
        $phone = preg_replace('/\s+/', ' ', trim($_POST['phone_number'] ?? ''));
        $email = trim($_POST['email']);
        $dept_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
        
        $assigned_depts = '';
        if (isset($_POST['assigned_departments']) && is_array($_POST['assigned_departments'])) {
            $assigned_depts = implode(',', array_filter(array_map('intval', $_POST['assigned_departments'])));
        }
        if ($dept_id && !in_array((string)$dept_id, explode(',', $assigned_depts))) {
            $assigned_depts = empty($assigned_depts) ? (string)$dept_id : ($dept_id . ',' . $assigned_depts);
        }

        $rawPos = preg_replace('/\s+/', ' ', trim($_POST['position'] ?? ''));
        $pos = ($rawPos !== '' && $rawPos !== '0') ? $rawPos : ($role === 'admin' ? 'Administrator' : 'Solar Technician');
        $role = $_POST['role'] ?? 'staff';
        
        $username = trim($_POST['username']);
        $plain_password = $_POST['password'];
        $hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO users (username, first_name, middle_name, last_name, age, address, phone_number, email, department_id, assigned_departments, position, role, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssisssissss", $username, $fname, $mname, $lname, $age, $address, $phone, $email, $dept_id, $assigned_depts, $pos, $role, $hashed_password);
        
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "New personnel {$fname} {$lname} registered successfully!";
        } else {
            $_SESSION['swal_error'] = "Error registering personnel. Email or Username might already exist.";
        }
        header("Location: users.php");
        exit;
    }

    // --- UPDATE USER ---
    if ($_POST['action'] == 'update') {
        $id = (int)$_POST['user_id'];
        $fname = preg_replace('/\s+/', ' ', trim($_POST['first_name']));
        $mname = preg_replace('/\s+/', ' ', trim($_POST['middle_name'] ?? ''));
        $lname = preg_replace('/\s+/', ' ', trim($_POST['last_name']));
        $age = !empty($_POST['age']) ? (int)$_POST['age'] : null;
        $address = preg_replace('/\s+/', ' ', trim($_POST['address'] ?? ''));
        $phone = preg_replace('/\s+/', ' ', trim($_POST['phone_number'] ?? ''));
        $email = trim($_POST['email']);
        $dept_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;

        $assigned_depts = '';
        if (isset($_POST['assigned_departments']) && is_array($_POST['assigned_departments'])) {
            $assigned_depts = implode(',', array_filter(array_map('intval', $_POST['assigned_departments'])));
        }
        if ($dept_id && !in_array((string)$dept_id, explode(',', $assigned_depts))) {
            $assigned_depts = empty($assigned_depts) ? (string)$dept_id : ($dept_id . ',' . $assigned_depts);
        }

        $rawPos = preg_replace('/\s+/', ' ', trim($_POST['position'] ?? ''));
        $pos = ($rawPos !== '' && $rawPos !== '0') ? $rawPos : ($role === 'admin' ? 'Administrator' : 'Staff Member');
        $role = $_POST['role'] ?? 'staff';
        $new_password = trim($_POST['new_password'] ?? '');

        if (!empty($new_password)) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET first_name=?, middle_name=?, last_name=?, age=?, address=?, phone_number=?, email=?, department_id=?, assigned_departments=?, position=?, role=?, password=? WHERE id=?");
            $stmt->bind_param("sssisssissssi", $fname, $mname, $lname, $age, $address, $phone, $email, $dept_id, $assigned_depts, $pos, $role, $hashed, $id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET first_name=?, middle_name=?, last_name=?, age=?, address=?, phone_number=?, email=?, department_id=?, assigned_departments=?, position=?, role=? WHERE id=?");
            $stmt->bind_param("sssisssisssi", $fname, $mname, $lname, $age, $address, $phone, $email, $dept_id, $assigned_depts, $pos, $role, $id);
        }
        
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "Personnel profile for {$fname} {$lname} updated successfully!";
        } else {
            $_SESSION['swal_error'] = "Error updating user profile: " . $stmt->error;
        }
        header("Location: users.php");
        exit;
    }

    // --- ARCHIVE USER ---
    if ($_POST['action'] == 'archive') {
        $id = (int)$_POST['user_id'];
        if ($id !== (int)$_SESSION['user_id']) {
            $stmt = $conn->prepare("UPDATE users SET status = 'archived' WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $_SESSION['swal_success'] = "Personnel moved to archive directory.";
        } else {
            $_SESSION['swal_error'] = "You cannot archive your own active account.";
        }
        header("Location: users.php");
        exit;
    }

    // --- RESTORE USER ---
    if ($_POST['action'] == 'restore') {
        $id = (int)$_POST['user_id'];
        $stmt = $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $_SESSION['swal_success'] = "Personnel successfully restored to active directory.";
        header("Location: users.php");
        exit;
    }
}

// ==========================================
// DATA FETCHING & WORKLOAD CROSS-REFERENCING
// ==========================================

// Self-healing: Sanitize any legacy corrupted '0' or blank position records
@$conn->query("UPDATE users SET position = 'System Administrator' WHERE (position = '0' OR position = '' OR position IS NULL) AND role = 'admin'");
@$conn->query("UPDATE users SET position = 'Electrician' WHERE (position = '0' OR position = '' OR position IS NULL) AND department_id IN (SELECT id FROM departments WHERE name LIKE '%Electric%')");
@$conn->query("UPDATE users SET position = 'Solar Technician' WHERE (position = '0' OR position = '' OR position IS NULL) AND department_id IN (SELECT id FROM departments WHERE name LIKE '%Solar%' OR name LIKE '%Technical%' OR name LIKE '%Engineering%')");
@$conn->query("UPDATE users SET position = 'Staff Member' WHERE (position = '0' OR position = '' OR position IS NULL)");

// 1. Fetch ACTIVE users
$activeQuery = "
    SELECT u.*, d.name as dept_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.status = 'active' 
    ORDER BY u.created_at DESC
";
$activeResult = $conn->query($activeQuery);
$activeUsers = [];
if ($activeResult) {
    while($row = $activeResult->fetch_assoc()) {
        unset($row['password']);
        $activeUsers[] = $row;
    }
}

// 2. Fetch ARCHIVED users
$archivedQuery = "
    SELECT u.*, d.name as dept_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.status = 'archived' 
    ORDER BY u.created_at DESC
";
$archivedResult = $conn->query($archivedQuery);
$archivedUsers = [];
if ($archivedResult) {
    while($ar = $archivedResult->fetch_assoc()) {
        unset($ar['password']);
        $archivedUsers[] = $ar;
    }
}

// 3. Fetch DEPARTMENTS
$deptQuery = "SELECT id, name FROM departments ORDER BY name ASC";
$deptResult = $conn->query($deptQuery);
$departments = [];
$deptLookup = [];
if ($deptResult) {
    while($d = $deptResult->fetch_assoc()) {
        $departments[] = $d;
        $deptLookup[$d['id']] = $d['name'];
    }
}

// 4. Fetch Active Projects with Assigned Crew
$projectsCrewRes = $conn->query("
    SELECT id, project_code, client_name, system_size_kwp, stage_name, assigned_crew_json, status 
    FROM solar_projects 
    WHERE status != 'Cancelled' AND status != 'Completed'
");
$userProjects = [];
if ($projectsCrewRes) {
    while ($pr = $projectsCrewRes->fetch_assoc()) {
        $cList = json_decode($pr['assigned_crew_json'] ?? '[]', true) ?: [];
        foreach ($cList as $cm) {
            $uId = (int)($cm['user_id'] ?? 0);
            if ($uId > 0) {
                if (!isset($userProjects[$uId])) $userProjects[$uId] = [];
                $userProjects[$uId][] = [
                    'id' => $pr['id'],
                    'code' => $pr['project_code'],
                    'client' => $pr['client_name'],
                    'size' => (float)$pr['system_size_kwp'],
                    'stage' => $pr['stage_name'],
                    'status' => $pr['status']
                ];
            }
        }
    }
}

// 5. Fetch Active Maintenance Visits with Assigned Crew
$maintCrewRes = $conn->query("
    SELECT id, maintenance_code, client_name, service_type, scheduled_date, assigned_crew_json, status 
    FROM solar_maintenance_records 
    WHERE status != 'Completed' AND status != 'Cancelled'
");
$userMaintenance = [];
if ($maintCrewRes) {
    while ($mr = $maintCrewRes->fetch_assoc()) {
        $mcList = json_decode($mr['assigned_crew_json'] ?? '[]', true) ?: [];
        foreach ($mcList as $mcm) {
            $muId = (int)($mcm['user_id'] ?? 0);
            if ($muId > 0) {
                if (!isset($userMaintenance[$muId])) $userMaintenance[$muId] = [];
                $userMaintenance[$muId][] = [
                    'id' => $mr['id'],
                    'code' => $mr['maintenance_code'],
                    'client' => $mr['client_name'],
                    'service' => $mr['service_type'],
                    'date' => $mr['scheduled_date'],
                    'status' => $mr['status']
                ];
            }
        }
    }
}

// Helper: Determine if role or position is Technical / Field
function isTechnicalPersonnel($position, $deptName) {
    $text = strtolower(($position ?? '') . ' ' . ($deptName ?? ''));
    $keywords = [
        'tech', 'technician', 'installer', 'engineer', 'electric', 'surveyor', 
        'o&m', 'solar', 'maintenance', 'field', 'crew', 'foreman', 'safety', 
        'pv', 'lineman', 'wireman', 'civil'
    ];
    foreach ($keywords as $kw) {
        if (strpos($text, $kw) !== false) return true;
    }
    return false;
}

// KPI Statistics
$totalActiveCount = count($activeUsers);
$technicianCount = 0;
$deployedCount = 0;
$deployedTechCount = 0;
$adminCount = 0;

foreach ($activeUsers as $u) {
    if ($u['role'] === 'admin') $adminCount++;
    $rawPos = trim((string)($u['position'] ?? ''));
    $posClean = ($rawPos !== '' && $rawPos !== '0') ? $rawPos : ($u['role'] === 'admin' ? 'Administrator' : 'Staff Member');
    $isTech = isTechnicalPersonnel($posClean, $u['dept_name']);
    if ($isTech) $technicianCount++;
    
    $pCount = count($userProjects[$u['id']] ?? []);
    $mCount = count($userMaintenance[$u['id']] ?? []);
    $isDeployed = (($pCount + $mCount) > 0);
    if ($isDeployed) {
        $deployedCount++;
        if ($isTech) $deployedTechCount++;
    }
}

$deptCount = count($departments);
$archivedCount = count($archivedUsers);
$availableCount = max(0, $totalActiveCount - $deployedCount);

// Deployment Rate: calculated as percentage of active personnel or technicians currently deployed on sites, strictly capped at 100%
if ($technicianCount > 0) {
    $deploymentRate = min(100, round(($deployedTechCount / $technicianCount) * 100, 1));
} elseif ($totalActiveCount > 0) {
    $deploymentRate = min(100, round(($deployedCount / $totalActiveCount) * 100, 1));
} else {
    $deploymentRate = 0;
}

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. BREADCRUMB & HEADER TOOLBAR                 -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pb-1">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-500 font-semibold">Organization</span>
                <span class="text-slate-300">/</span>
                <span class="text-[#0091ea] font-bold uppercase tracking-wider text-[11px]">Users &amp; Personnel</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Users &amp; Personnel Directory</h1>
                <span class="px-2.5 py-1 rounded-xl bg-slate-900 text-white text-xs font-mono font-bold tracking-tight shadow-xs">
                    <?php echo $totalActiveCount; ?> Active Personnel
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span><?php echo $deployedCount; ?> Field Deployed</span>
                </span>
            </div>
            
            <p class="text-slate-500 text-xs sm:text-sm max-w-3xl font-normal leading-relaxed text-pretty">
                Centralized HR &amp; workforce directory for solar EPC project engineers, certified installers, master electricians, and administrative staff. Monitor active site deployments and cross-department assignments.
            </p>
            
            <!-- Quick Stat Strip -->
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-emerald-600 text-xs">⚡</span>
                    <span>Field Technicians: <strong class="text-slate-900 font-mono"><?php echo $technicianCount; ?> Certified</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-blue-500 text-xs">🟢</span>
                    <span>Active Deployments: <strong class="text-slate-900 font-mono"><?php echo $deployedCount; ?> Deployed</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-amber-500 text-xs">⚪</span>
                    <span>Available for Dispatch: <strong class="text-slate-900 font-mono"><?php echo $availableCount; ?> Techs</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-purple-500 text-xs">🏢</span>
                    <span>Departments: <strong class="text-slate-900 font-mono"><?php echo $deptCount; ?> Units</strong></span>
                </div>
            </div>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0 self-start lg:self-center">
            <!-- Archived Directory Button -->
            <button onclick="openArchiveModal()" class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs border border-slate-200 shadow-xs hover:border-slate-300 transition-all flex items-center gap-2 btn-press" title="View Archived Personnel">
                <svg class="w-4 h-4 text-slate-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" /></svg>
                <span>Archived</span>
                <?php if ($archivedCount > 0): ?>
                    <span class="px-1.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-mono font-black border border-slate-200"><?php echo $archivedCount; ?></span>
                <?php endif; ?>
            </button>

            <!-- Export Directory Button -->
            <button onclick="exportPersonnelCSV()" class="inline-flex items-center gap-2 px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs hover:border-slate-300 btn-press">
                <svg class="w-4 h-4 text-slate-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                <span>Export CSV</span>
            </button>

            <!-- Add New Personnel Button -->
            <button onclick="openAddModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white text-xs font-bold rounded-xl shadow-md hover:shadow-lg transition-all btn-press">
                <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4" /></svg>
                <span>+ Add Personnel</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. EXECUTIVE KPI BAROMETER                     -->
    <!-- ============================================== -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
            <!-- Stat 1: Total Personnel -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Active Personnel</span>
                    <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($totalActiveCount); ?> Members</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-blue-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#0091ea]"></span>
                        <span><?php echo $adminCount; ?> Administrators &bull; <?php echo ($totalActiveCount - $adminCount); ?> Staff</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Directory Status</span>
                    <span class="font-mono font-bold text-slate-700"><?php echo $archivedCount; ?> in Archive</span>
                </div>
            </div>

            <!-- Stat 2: Field Technicians -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Solar Field Technicians</span>
                    <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($technicianCount); ?> Certified</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-emerald-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span>Solar PV Installers, Electricians &amp; Engineers</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Crew Deployment</span>
                    <span class="font-mono font-bold text-emerald-700"><?php echo $deploymentRate; ?>% Active Utilization</span>
                </div>
            </div>

            <!-- Stat 3: Active Job Deployments -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Deployed on Active Sites</span>
                    <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($deployedCount); ?> Crew Active</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-amber-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                        <span>Assigned to Projects &amp; Maintenance</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Bench Availability</span>
                    <span class="font-mono font-bold text-slate-700"><?php echo $availableCount; ?> Techs Available</span>
                </div>
            </div>

            <!-- Stat 4: Operating Departments -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Company Departments</span>
                    <span class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($deptCount); ?> Departments</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-purple-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                        <span>Engineering, Solar, Electrical &amp; Civil</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Department Setup</span>
                    <a href="departments.php" class="font-bold text-purple-700 hover:underline">Manage Units &rarr;</a>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. INTERACTIVE SEARCH & FILTER CONTROLS        -->
    <!-- ============================================== -->
    <div class="layer-surface p-4 sm:p-5 border border-slate-200/80 shadow-xs space-y-3.5">
        <!-- Search Bar & Filters -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <!-- Search Bar -->
            <div class="relative flex-1 max-w-lg">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                <input type="text" id="personnelSearchInput" placeholder="Search by name, email, phone, position, or department... (Press '/' to focus)" class="w-full pl-10 pr-9 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/25 focus:border-[#0091ea] transition-all">
                <button type="button" id="clearSearchBtn" onclick="clearPersonnelSearch()" class="hidden absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs font-bold">✕</button>
            </div>

            <!-- Department Filter & View Switcher -->
            <div class="flex flex-wrap items-center gap-2.5 self-end md:self-auto">
                <!-- Department Selector -->
                <div class="flex items-center gap-1.5 text-xs">
                    <span class="text-slate-400 font-semibold">Dept:</span>
                    <select id="departmentFilter" onchange="applyPersonnelFilters()" class="bg-slate-50 border border-slate-200 text-slate-700 rounded-xl px-2.5 py-1.5 text-xs font-bold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/20">
                        <option value="all">All Departments (<?php echo $deptCount; ?>)</option>
                        <?php foreach($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars(strtolower($dept['name'])); ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                        <?php endforeach; ?>
                        <option value="unassigned">Unassigned</option>
                    </select>
                </div>

                <!-- View Switcher -->
                <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80">
                    <button type="button" onclick="switchView('table')" id="viewBtnTable" class="p-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-2xs btn-press" title="Table View">
                        <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
                    </button>
                    <button type="button" onclick="switchView('grid')" id="viewBtnGrid" class="p-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 btn-press" title="Card Grid View">
                        <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Filter Pills Strip -->
        <div class="flex flex-wrap items-center gap-1.5 pt-1 text-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mr-1">Filter:</span>
            <button type="button" onclick="setRoleFilter('all')" id="tabFilterAll" class="role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs btn-press">
                All Personnel (<?php echo $totalActiveCount; ?>)
            </button>
            <button type="button" onclick="setRoleFilter('technician')" id="tabFilterTech" class="role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press">
                ⚡ Solar Field Crew (<?php echo $technicianCount; ?>)
            </button>
            <button type="button" onclick="setRoleFilter('admin')" id="tabFilterAdmin" class="role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press">
                🛡️ Administrators (<?php echo $adminCount; ?>)
            </button>
            <button type="button" onclick="setRoleFilter('deployed')" id="tabFilterDeployed" class="role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press">
                🟢 Deployed on Active Sites (<?php echo $deployedCount; ?>)
            </button>
            <button type="button" onclick="setRoleFilter('available')" id="tabFilterAvailable" class="role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press">
                ⚪ Available for Dispatch (<?php echo $availableCount; ?>)
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4A. TABLE VIEW (DEFAULT ENTERPRISE VIEW)       -->
    <!-- ============================================== -->
    <div id="personnelTableView" class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden transition-all">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[980px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-[11px] uppercase tracking-wider border-b border-slate-200 font-bold select-none">
                        <th class="px-6 py-4 font-black">Personnel Member</th>
                        <th class="px-6 py-4 font-black">Role &amp; Permissions</th>
                        <th class="px-6 py-4 font-black">Department &amp; Position</th>
                        <th class="px-6 py-4 font-black">Field Workload &amp; Deployments</th>
                        <th class="px-6 py-4 font-black">Contact Info</th>
                        <th class="px-6 py-4 font-black text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="personnelTableBody" class="text-xs divide-y divide-slate-100">
                    <?php if (empty($activeUsers)): ?>
                        <tr id="emptyPersonnelRow">
                            <td colspan="6" class="px-6 py-16 text-center text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3 border border-slate-200">
                                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                                    </div>
                                    <p class="font-bold text-slate-800 text-sm">No active personnel found</p>
                                    <p class="text-xs text-slate-400 mt-1">Click &ldquo;+ Add Personnel&rdquo; above to register team accounts.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($activeUsers as $user): 
                            $cleanFName = preg_replace('/\s+/', ' ', trim($user['first_name'] ?? ''));
                            $cleanLName = preg_replace('/\s+/', ' ', trim($user['last_name'] ?? ''));
                            $fullName = trim($cleanFName . ' ' . $cleanLName);
                            $cleanPhone = preg_replace('/\s+/', ' ', trim($user['phone_number'] ?? ''));
                            $cleanEmail = trim($user['email'] ?? '');
                            $initials = strtoupper(substr($cleanFName, 0, 1) . substr($cleanLName, 0, 1)) ?: 'AN';
                            $deptName = preg_replace('/\s+/', ' ', trim($user['dept_name'] ?? 'Unassigned'));
                            $rawPos = trim((string)($user['position'] ?? ''));
                            if ($rawPos === '' || $rawPos === '0') {
                                $posName = ($user['role'] === 'admin') ? 'Administrator' : 'Staff Member';
                            } else {
                                $posName = $rawPos;
                            }
                            $isTech = isTechnicalPersonnel($posName, $deptName);
                            
                            $pList = $userProjects[$user['id']] ?? [];
                            $mList = $userMaintenance[$user['id']] ?? [];
                            $pCount = count($pList);
                            $mCount = count($mList);
                            $totalJobs = $pCount + $mCount;
                            $isDeployed = ($totalJobs > 0);

                            $userCategory = ($user['role'] === 'admin') ? 'admin' : ($isTech ? 'technician' : 'staff');
                            $searchData = strtolower($fullName . ' ' . $user['username'] . ' ' . $cleanEmail . ' ' . $cleanPhone . ' ' . $posName . ' ' . $deptName);
                        ?>
                        <tr class="personnel-row hover:bg-slate-50/70 transition-colors cursor-pointer" 
                            onclick="openPersonnelPanelFromRow(this)"
                            data-search="<?php echo htmlspecialchars($searchData); ?>"
                            data-category="<?php echo $userCategory; ?>"
                            data-deployed="<?php echo $isDeployed ? '1' : '0'; ?>"
                            data-department="<?php echo htmlspecialchars(strtolower($deptName)); ?>"
                            data-user='<?php echo htmlspecialchars(json_encode($user), ENT_QUOTES, 'UTF-8'); ?>'
                            data-projects='<?php echo htmlspecialchars(json_encode($pList), ENT_QUOTES, 'UTF-8'); ?>'
                            data-maintenance='<?php echo htmlspecialchars(json_encode($mList), ENT_QUOTES, 'UTF-8'); ?>'>
                            
                            <!-- Personnel Profile -->
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br <?php echo $user['role'] === 'admin' ? 'from-purple-600 to-indigo-600' : ($isTech ? 'from-[#00c853] to-[#0091ea]' : 'from-blue-500 to-cyan-500'); ?> text-white flex items-center justify-center font-black text-xs shrink-0 shadow-2xs ring-1 ring-slate-200/60">
                                        <?php echo $initials; ?>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-slate-900 text-xs sm:text-sm flex items-center gap-1.5 break-words leading-tight" title="<?php echo htmlspecialchars($fullName); ?>">
                                            <span class="truncate"><?php echo htmlspecialchars($fullName); ?></span>
                                            <?php if ($user['role'] === 'admin'): ?>
                                                <svg class="w-3.5 h-3.5 text-purple-600 shrink-0 icon-nudge-optical" fill="currentColor" viewBox="0 0 20 20" title="Administrator Access"><path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex items-center gap-2 text-[11px] text-slate-400 mt-0.5">
                                            <span class="font-mono text-purple-600 font-bold">@<?php echo htmlspecialchars($user['username']); ?></span>
                                            <span>&bull;</span>
                                            <span class="truncate max-w-[170px]"><?php echo htmlspecialchars($cleanEmail); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- Role & System Access -->
                            <td class="px-6 py-4">
                                <?php if ($user['role'] === 'admin'): ?>
                                    <span class="craft-badge-purple text-[10.5px] font-bold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-purple-600"></span>
                                        Administrator
                                    </span>
                                <?php else: ?>
                                    <span class="craft-badge-blue text-[10.5px] font-bold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#0091ea]"></span>
                                        Staff Member
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Department & Position -->
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900 text-xs flex items-center gap-1.5">
                                    <?php if ($isTech): ?>
                                        <span class="text-emerald-600" title="Solar Technical Crew">⚡</span>
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars($posName); ?></span>
                                </div>
                                <?php 
                                    $assignedList = !empty($user['assigned_departments']) ? array_filter(array_map('intval', explode(',', $user['assigned_departments']))) : [];
                                    $extraCount = count($assignedList) > 1 ? count($assignedList) - 1 : 0;
                                ?>
                                <div class="flex items-center gap-1 mt-1 flex-wrap">
                                    <span class="craft-badge-neutral text-[10px] font-semibold">
                                        <?php echo htmlspecialchars($deptName); ?>
                                    </span>
                                    <?php if ($extraCount > 0): ?>
                                        <span class="inline-block px-1.5 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 text-[9px] font-mono font-bold" title="Assigned to <?php echo count($assignedList); ?> departments for time-in">
                                            +<?php echo $extraCount; ?> more
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Field Workload & Deployments -->
                            <td class="px-6 py-4">
                                <?php if ($totalJobs > 0): ?>
                                    <div class="flex flex-col gap-1">
                                        <span class="craft-badge-emerald text-[10.5px] font-bold inline-flex items-center gap-1.5">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                            Active on <?php echo $totalJobs; ?> Site<?php echo $totalJobs > 1 ? 's' : ''; ?>
                                        </span>
                                        <div class="text-[10px] text-slate-400 font-medium">
                                            <?php if ($pCount > 0): ?>
                                                <span><?php echo $pCount; ?> Project<?php echo $pCount > 1 ? 's' : ''; ?></span>
                                            <?php endif; ?>
                                            <?php if ($pCount > 0 && $mCount > 0): ?> &bull; <?php endif; ?>
                                            <?php if ($mCount > 0): ?>
                                                <span><?php echo $mCount; ?> O&amp;M Visit<?php echo $mCount > 1 ? 's' : ''; ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="craft-badge-neutral text-[10.5px] font-medium text-slate-400">
                                        Available for Dispatch
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Contact Information -->
                            <td class="px-6 py-4">
                                <div class="text-xs space-y-1">
                                    <?php if (!empty($cleanPhone)): ?>
                                        <a href="tel:<?php echo htmlspecialchars($cleanPhone); ?>" onclick="event.stopPropagation()" class="flex items-center gap-1.5 text-slate-700 font-mono font-bold hover:text-emerald-700 transition-colors" title="Call <?php echo htmlspecialchars($cleanPhone); ?>">
                                            <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                                            <span><?php echo htmlspecialchars($cleanPhone); ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-slate-400 text-[11px] italic">No phone logged</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4 text-right" onclick="event.stopPropagation()">
                                <div class="flex items-center justify-end gap-1.5">
                                    <!-- View Profile & Workload -->
                                    <button type="button" onclick="openPersonnelPanel(this)" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-all shadow-2xs hover:text-[#0091ea] flex items-center gap-1 btn-press" title="View Profile & Field Workload">
                                        <svg class="w-3.5 h-3.5 text-slate-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                        <span>View</span>
                                    </button>

                                    <!-- Direct Edit -->
                                    <button type="button" onclick="openPersonnelEditDirect(this)" class="p-1.5 rounded-xl bg-slate-100 hover:bg-blue-50 text-slate-500 hover:text-blue-600 transition-colors shadow-2xs btn-press" title="Edit Profile">
                                        <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </button>

                                    <!-- Archive -->
                                    <?php if ($user['id'] !== (int)$_SESSION['user_id']): ?>
                                        <button type="button" onclick="confirmArchiveUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars(addslashes($fullName)); ?>')" class="p-1.5 rounded-xl bg-slate-100 hover:bg-rose-50 text-slate-400 hover:text-rose-600 transition-colors shadow-2xs btn-press" title="Archive Personnel">
                                            <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="noMatchTableRow" class="hidden">
                            <td colspan="6" class="px-6 py-16 text-center text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3 border border-slate-200">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                    </div>
                                    <p class="font-bold text-slate-800 text-sm">No matching personnel found</p>
                                    <p class="text-xs text-slate-400 mt-1">Try adjusting your search criteria or switching filter tabs.</p>
                                    <button type="button" onclick="clearPersonnelSearch()" class="mt-3 px-3.5 py-1.5 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press">
                                        Reset Filters
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Personnel Table Pagination Bar -->
        <div id="personnelTablePaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="userTablePagStart" class="font-bold text-slate-800">0</span> to <span id="userTablePagEnd" class="font-bold text-slate-800">0</span> of <span id="userTablePagTotal" class="font-bold text-slate-800 font-mono">0</span> personnel
            </div>
            <div class="flex items-center gap-1.5">
                <button id="userTablePagPrevBtn" onclick="changePersonnelTablePage(-1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs btn-press">
                    Previous
                </button>
                <div id="userTablePagNumbers" class="flex gap-1"></div>
                <button id="userTablePagNextBtn" onclick="changePersonnelTablePage(1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs btn-press">
                    Next
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4B. CARD GRID VIEW (ALTERNATIVE VIEW)          -->
    <!-- ============================================== -->
    <div id="personnelGridView" class="hidden grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach($activeUsers as $user): 
            $cleanFName = preg_replace('/\s+/', ' ', trim($user['first_name'] ?? ''));
            $cleanLName = preg_replace('/\s+/', ' ', trim($user['last_name'] ?? ''));
            $fullName = trim($cleanFName . ' ' . $cleanLName);
            $cleanPhone = preg_replace('/\s+/', ' ', trim($user['phone_number'] ?? ''));
            $cleanEmail = trim($user['email'] ?? '');
            $initials = strtoupper(substr($cleanFName, 0, 1) . substr($cleanLName, 0, 1)) ?: 'AN';
            $deptName = preg_replace('/\s+/', ' ', trim($user['dept_name'] ?? 'Unassigned'));
            $rawPos = trim((string)($user['position'] ?? ''));
            if ($rawPos === '' || $rawPos === '0') {
                $posName = ($user['role'] === 'admin') ? 'Administrator' : 'Staff Member';
            } else {
                $posName = $rawPos;
            }
            $isTech = isTechnicalPersonnel($posName, $deptName);
            
            $pList = $userProjects[$user['id']] ?? [];
            $mList = $userMaintenance[$user['id']] ?? [];
            $totalJobs = count($pList) + count($mList);
            $isDeployed = ($totalJobs > 0);
            $userCategory = ($user['role'] === 'admin') ? 'admin' : ($isTech ? 'technician' : 'staff');
            $searchData = strtolower($fullName . ' ' . $user['username'] . ' ' . $cleanEmail . ' ' . $cleanPhone . ' ' . $posName . ' ' . $deptName);
        ?>
        <div class="personnel-card layer-surface p-5 border border-slate-200/80 shadow-xs hover:shadow-lg transition-all flex flex-col justify-between group hover:-translate-y-1"
             data-search="<?php echo htmlspecialchars($searchData); ?>"
             data-category="<?php echo $userCategory; ?>"
             data-deployed="<?php echo $isDeployed ? '1' : '0'; ?>"
             data-department="<?php echo htmlspecialchars(strtolower($deptName)); ?>"
             data-user='<?php echo htmlspecialchars(json_encode($user), ENT_QUOTES, 'UTF-8'); ?>'
             data-projects='<?php echo htmlspecialchars(json_encode($pList), ENT_QUOTES, 'UTF-8'); ?>'
             data-maintenance='<?php echo htmlspecialchars(json_encode($mList), ENT_QUOTES, 'UTF-8'); ?>'>
            
            <div>
                <!-- Top Header Row -->
                <div class="flex items-start justify-between gap-3 mb-3.5">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br <?php echo $user['role'] === 'admin' ? 'from-purple-600 to-indigo-600' : ($isTech ? 'from-[#00c853] to-[#0091ea]' : 'from-blue-500 to-cyan-500'); ?> text-white flex items-center justify-center font-black text-sm shrink-0 shadow-xs ring-2 ring-white">
                            <?php echo $initials; ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-extrabold text-slate-900 text-sm group-hover:text-[#0091ea] transition-colors break-words leading-snug" title="<?php echo htmlspecialchars($fullName); ?>">
                                <?php echo htmlspecialchars($fullName); ?>
                            </h3>
                            <span class="text-xs text-purple-600 font-mono font-bold block">@<?php echo htmlspecialchars($user['username']); ?></span>
                        </div>
                    </div>
                    <?php if ($user['role'] === 'admin'): ?>
                        <span class="craft-badge-purple text-[10px] font-black uppercase tracking-wider shrink-0">Admin</span>
                    <?php else: ?>
                        <span class="craft-badge-blue text-[10px] font-black uppercase tracking-wider shrink-0">Staff</span>
                    <?php endif; ?>
                </div>

                <!-- Position & Department Badge -->
                <div class="bg-slate-50 p-3 rounded-2xl border border-slate-100 space-y-1 mb-3.5">
                    <div class="text-xs font-black text-slate-800 flex items-center gap-1.5">
                        <?php if ($isTech): ?><span class="text-emerald-600">⚡</span><?php endif; ?>
                        <span><?php echo htmlspecialchars($posName); ?></span>
                    </div>
                    <div class="text-[11px] text-slate-500 font-semibold flex items-center gap-1">
                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                        <span class="truncate"><?php echo htmlspecialchars($deptName); ?></span>
                    </div>
                </div>

                <!-- Contact Chips -->
                <div class="space-y-1.5 text-xs text-slate-600 mb-4">
                    <a href="mailto:<?php echo htmlspecialchars($cleanEmail); ?>" class="flex items-center gap-2 hover:text-[#0091ea] transition-colors truncate">
                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                        <span class="truncate"><?php echo htmlspecialchars($cleanEmail); ?></span>
                    </a>
                    <?php if (!empty($cleanPhone)): ?>
                        <a href="tel:<?php echo htmlspecialchars($cleanPhone); ?>" class="flex items-center gap-2 font-mono font-bold hover:text-emerald-700 transition-colors">
                            <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                            <span><?php echo htmlspecialchars($cleanPhone); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Card Bottom Bar: Field Workload & Action -->
            <div class="pt-3.5 border-t border-slate-100 flex items-center justify-between gap-2">
                <div>
                    <?php if ($totalJobs > 0): ?>
                        <span class="craft-badge-emerald text-[10.5px] font-bold">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            Active on <?php echo $totalJobs; ?> job<?php echo $totalJobs > 1 ? 's' : ''; ?>
                        </span>
                    <?php else: ?>
                        <span class="craft-badge-neutral text-[10px] font-medium text-slate-500">
                            Available for Dispatch
                        </span>
                    <?php endif; ?>
                </div>

                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="openPersonnelPanel(this)" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-colors btn-press">
                        View
                    </button>
                    <button type="button" onclick="openPersonnelEditDirect(this)" class="p-1.5 rounded-xl bg-slate-100 hover:bg-blue-50 text-slate-500 hover:text-blue-600 transition-colors btn-press" title="Edit Profile">
                        <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                    </button>
                </div>
            </div>

        </div>
        <?php endforeach; ?>
        
        <div id="noMatchGridMessage" class="hidden col-span-full py-16 text-center text-slate-400">
            <div class="flex flex-col items-center justify-center">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3 border border-slate-200">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </div>
                <p class="font-bold text-slate-800 text-sm">No matching personnel found</p>
                <p class="text-xs text-slate-400 mt-1">Try adjusting your search criteria or switching filter tabs.</p>
                <button type="button" onclick="clearPersonnelSearch()" class="mt-3 px-3.5 py-1.5 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press">
                    Reset Filters
                </button>
            </div>
        </div>
    </div>

    <!-- Personnel Grid Pagination Bar -->
    <div id="personnelGridPaginationBar" class="hidden px-6 py-4 bg-white rounded-3xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4 mt-4">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="userGridPagStart" class="font-bold text-slate-800">0</span> to <span id="userGridPagEnd" class="font-bold text-slate-800">0</span> of <span id="userGridPagTotal" class="font-bold text-slate-800 font-mono">0</span> team members
        </div>
        <div class="flex items-center gap-1.5">
            <button id="userGridPagPrevBtn" onclick="changePersonnelGridPage(-1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs btn-press">
                Previous
            </button>
            <div id="userGridPagNumbers" class="flex gap-1"></div>
            <button id="userGridPagNextBtn" onclick="changePersonnelGridPage(1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed shadow-xs btn-press">
                Next
            </button>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- SLIDE-OVER DRAWER: PERSONNEL PROFILE & WORKLOAD-->
<!-- ============================================== -->
<div id="panelOverlay" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-40 hidden opacity-0 transition-opacity duration-300" onclick="closeUserPanel()"></div>

<div id="userPanel" class="fixed inset-y-0 right-0 z-50 w-full max-w-lg bg-white shadow-2xl transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col">
    
    <!-- Drawer Top Header -->
    <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/90 shrink-0">
        <div>
            <h3 class="text-lg font-black text-slate-900" id="panelTitle">Personnel Profile</h3>
            <p class="text-xs text-slate-400 mt-0.5">Comprehensive view of role, contact information, and live field assignments.</p>
        </div>
        <button onclick="closeUserPanel()" class="text-slate-400 hover:text-slate-700 transition-colors bg-white rounded-full p-2 shadow-xs border border-slate-200 btn-press" title="Close drawer">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
    </div>

    <!-- Drawer Content Body -->
    <div class="flex-1 overflow-y-auto p-6 custom-scrollbar text-xs">
        
        <!-- 1. VIEW MODE -->
        <div id="viewMode" class="space-y-6">
            <!-- Profile Banner -->
            <div class="flex flex-col items-center text-center p-6 bg-gradient-to-b from-slate-50 to-white rounded-3xl border border-slate-200/80 shadow-2xs relative">
                <div class="w-20 h-20 rounded-2xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-2xl shadow-md mb-3 ring-4 ring-white" id="viewAvatar">
                    AN
                </div>
                <h2 class="text-xl font-black text-slate-900 leading-snug" id="viewFullName">Personnel Name</h2>
                <div class="flex items-center gap-2 mt-1">
                    <span class="text-xs font-mono font-bold text-purple-600" id="viewUsername">@username</span>
                    <span class="text-slate-300">&bull;</span>
                    <span class="text-xs font-semibold text-slate-600" id="viewPosition">Solar Technician</span>
                </div>
                <div class="mt-2.5 flex items-center gap-2">
                    <span id="viewRole">
                        <span class="craft-badge-blue text-xs font-bold">Staff</span>
                    </span>
                    <span class="craft-badge-neutral text-xs font-bold" id="viewDept">Engineering</span>
                </div>

                <!-- Quick Action Buttons -->
                <div class="grid grid-cols-2 gap-2 w-full mt-5 pt-4 border-t border-slate-100">
                    <a id="btnCallPhone" href="tel:" class="py-2.5 px-3 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 transition-colors flex items-center justify-center gap-1.5 shadow-2xs btn-press">
                        <svg class="w-3.5 h-3.5 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                        <span>Call Phone</span>
                    </a>
                    <a id="btnSendEmail" href="mailto:" class="py-2.5 px-3 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 transition-colors flex items-center justify-center gap-1.5 shadow-2xs btn-press">
                        <svg class="w-3.5 h-3.5 text-blue-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                        <span>Send Email</span>
                    </a>
                </div>
            </div>

            <!-- Drawer Tabs: Overview vs Workload -->
            <div class="border-b border-slate-200">
                <nav class="flex space-x-6 text-xs font-bold">
                    <button type="button" onclick="switchDrawerTab('overview')" id="tabDrawerOverview" class="pb-3 text-[#0091ea] border-b-2 border-[#0091ea] transition-all btn-press">
                        Profile Overview
                    </button>
                    <button type="button" onclick="switchDrawerTab('workload')" id="tabDrawerWorkload" class="pb-3 text-slate-400 hover:text-slate-600 border-b-2 border-transparent transition-all flex items-center gap-1.5 btn-press">
                        <span>Active Field Workload</span>
                        <span id="badgeWorkloadCount" class="px-1.5 py-0.2 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-mono font-black">0</span>
                    </button>
                </nav>
            </div>

            <!-- Tab 1: Profile Overview Details -->
            <div id="drawerTabContentOverview" class="space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Email Address</span>
                        <p class="text-xs font-bold text-slate-800 break-all" id="viewEmail">email@domain.com</p>
                    </div>
                    <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Phone Number</span>
                        <p class="text-xs font-bold text-slate-800 font-mono" id="viewPhone">N/A</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Age</span>
                        <p class="text-xs font-bold text-slate-800" id="viewAge">N/A</p>
                    </div>
                    <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Date Joined</span>
                        <p class="text-xs font-bold text-slate-800" id="viewJoined">N/A</p>
                    </div>
                </div>

                <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-0.5">Home / Site Address</span>
                    <p class="text-xs font-bold text-slate-800 leading-relaxed" id="viewAddress">N/A</p>
                </div>

                <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-100 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Department Daily Wage Rates</span>
                        <a href="employee_rates.php" class="text-[10px] font-bold text-purple-600 hover:underline flex items-center gap-1">
                            <span>Manage in Rates Portal</span> &rarr;
                        </a>
                    </div>
                    <div id="viewDeptRatesList" class="flex flex-wrap gap-1.5 text-xs">
                        <!-- Populated by JS -->
                    </div>
                </div>
            </div>

            <!-- Tab 2: Active Field Workload & Assignments -->
            <div id="drawerTabContentWorkload" class="hidden space-y-4">
                <!-- Projects List -->
                <div>
                    <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider mb-2 flex items-center justify-between">
                        <span>Assigned Solar EPC Projects</span>
                        <span id="drawerProjectBadge" class="text-[10px] font-mono font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-md">0 Projects</span>
                    </h4>
                    <div id="drawerProjectsList" class="space-y-2">
                        <!-- Injected dynamically -->
                    </div>
                </div>

                <!-- Maintenance List -->
                <div class="pt-2 border-t border-slate-100">
                    <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider mb-2 flex items-center justify-between">
                        <span>Assigned O&amp;M Maintenance Visits</span>
                        <span id="drawerMaintBadge" class="text-[10px] font-mono font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-md">0 Visits</span>
                    </h4>
                    <div id="drawerMaintList" class="space-y-2">
                        <!-- Injected dynamically -->
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: Edit & Archive -->
            <div class="pt-4 border-t border-slate-100 flex items-center gap-2.5">
                <button type="button" onclick="toggleEditMode(true)" class="flex-1 py-2.5 px-4 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl text-xs transition-colors shadow-sm flex items-center justify-center gap-2 btn-press">
                    <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                    <span>Edit Personnel Profile</span>
                </button>
                <form method="POST" id="drawerArchiveForm" class="inline-block">
                    <input type="hidden" name="action" value="archive">
                    <input type="hidden" name="user_id" id="archiveUserId" value="">
                    <button type="button" onclick="confirmDrawerArchive()" class="p-2.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-xl transition-colors border border-rose-200/60 btn-press" title="Archive Personnel">
                        <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                    </button>
                </form>
            </div>
        </div>

        <!-- 2. EDIT MODE -->
        <div id="editMode" class="hidden">
            <form method="POST" id="editForm" class="space-y-4">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="user_id" id="editUserId" value="">

                <!-- Names -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">First Name <span class="text-red-500">*</span></label>
                        <input type="text" name="first_name" id="editFirstName" required class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Last Name <span class="text-red-500">*</span></label>
                        <input type="text" name="last_name" id="editLastName" required class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Middle Name</label>
                    <input type="text" name="middle_name" id="editMiddleName" placeholder="Optional middle name" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                </div>

                <!-- Contact & Age -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email Address <span class="text-red-500">*</span></label>
                        <input type="email" name="email" id="editEmail" required class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Phone Number</label>
                        <input type="text" name="phone_number" id="editPhone" placeholder="0917-000-0000" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Age</label>
                        <input type="number" name="age" id="editAge" min="18" max="85" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Role / Access Level <span class="text-red-500">*</span></label>
                        <select name="role" id="editRole" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="staff">Staff Member</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                </div>

                <!-- Department & Position -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Primary Department</label>
                        <select name="department_id" id="editDept" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="">Unassigned</option>
                            <?php foreach($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Position / Job Title</label>
                        <input type="text" name="position" id="editPosition" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                </div>

                <!-- Multi-Department Assignment Checkboxes in Edit Drawer -->
                <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1.5 flex items-center justify-between">
                        <span>Assigned Departments (Cross-Department Work)</span>
                        <span class="text-[10px] text-slate-400 font-normal">All departments they can time in under</span>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" id="editAssignedDeptsContainer">
                        <?php foreach($departments as $dept): ?>
                            <label class="flex items-center gap-2 p-2 rounded-xl bg-white border border-slate-200 hover:border-slate-300 cursor-pointer text-xs transition-colors">
                                <input type="checkbox" name="assigned_departments[]" value="<?php echo $dept['id']; ?>" class="edit-dept-chk w-3.5 h-3.5 rounded text-[#0091ea] focus:ring-[#0091ea]">
                                <span class="truncate font-semibold text-slate-800 text-[11px]"><?php echo htmlspecialchars($dept['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Quick-select Position suggestions -->
                <div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1.5">Suggested Solar Positions:</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" onclick="setEditPosition('Solar PV Lead Installer')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Lead Installer</button>
                        <button type="button" onclick="setEditPosition('Master Electrician')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Master Electrician</button>
                        <button type="button" onclick="setEditPosition('Electrical Engineer')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Electrical Engineer</button>
                        <button type="button" onclick="setEditPosition('Solar Field Technician')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Field Tech</button>
                        <button type="button" onclick="setEditPosition('Site Survey Specialist')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Surveyor</button>
                        <button type="button" onclick="setEditPosition('O&M Technician')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">O&amp;M Tech</button>
                    </div>
                </div>

                <!-- Password Reset Option -->
                <div class="bg-amber-50/70 p-3.5 rounded-2xl border border-amber-200/80 space-y-1.5">
                    <label class="block text-xs font-bold text-amber-900 flex items-center justify-between">
                        <span>Reset Account Password</span>
                        <span class="text-[10px] text-amber-600 font-normal">Leave blank to keep existing</span>
                    </label>
                    <div class="relative">
                        <input type="password" name="new_password" id="editNewPassword" placeholder="Enter new password (optional)" class="w-full px-3.5 py-2 bg-white border border-amber-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-amber-500">
                        <button type="button" onclick="togglePasswordVisibility('editNewPassword')" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        </button>
                    </div>
                </div>

                <!-- Address -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Site / Home Address</label>
                    <textarea name="address" id="editAddress" rows="2" placeholder="Street, Barangay, City" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]"></textarea>
                </div>

                <!-- Edit Buttons -->
                <div class="pt-3 flex items-center gap-2.5">
                    <button type="button" onclick="toggleEditMode(false)" class="flex-1 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-xs transition-colors btn-press">
                        Cancel
                    </button>
                    <button type="submit" class="flex-1 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white font-bold rounded-xl text-xs transition-all shadow-md btn-press">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>

<!-- ============================================== -->
<!-- MODAL 1: ADD NEW PERSONNEL                     -->
<!-- ============================================== -->
<div id="addUserModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-300" id="addModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div class="bg-gradient-to-r from-[#00c853] to-[#0091ea] px-6 py-5 flex justify-between items-center text-white shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center font-bold text-sm">
                    <svg class="w-4 h-4 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                </span>
                <div>
                    <h3 class="text-lg font-black text-white">Register New Personnel</h3>
                    <p class="text-white/80 text-xs">Configure staff credentials, certifications, department assignment, and access level.</p>
                </div>
            </div>
            <button onclick="closeAddModal()" class="text-white/80 hover:text-white p-1.5 rounded-xl hover:bg-white/10 transition-colors btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Form Body -->
        <form method="POST" id="addUserForm" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="add">

            <!-- 1. Account Credentials -->
            <div>
                <span class="text-xs font-black text-slate-800 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-purple-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" /></svg>
                    <span>1. Account Credentials</span>
                </span>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 bg-slate-50 rounded-2xl border border-slate-100">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Username <span class="text-red-500">*</span></label>
                        <input type="text" name="username" required placeholder="e.g. jdelacruz" class="w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Password <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <input type="password" name="password" id="addPassword" required placeholder="Set strong password" class="w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <button type="button" onclick="togglePasswordVisibility('addPassword')" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Personal Information -->
            <div class="pt-2 border-t border-slate-100">
                <span class="text-xs font-black text-slate-800 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-[#0091ea] icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                    <span>2. Personal Details</span>
                </span>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">First Name <span class="text-red-500">*</span></label>
                        <input type="text" name="first_name" required placeholder="Juan" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Middle Name</label>
                        <input type="text" name="middle_name" placeholder="Santos" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Last Name <span class="text-red-500">*</span></label>
                        <input type="text" name="last_name" required placeholder="Dela Cruz" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email Address <span class="text-red-500">*</span></label>
                        <input type="email" name="email" required placeholder="juan@ananeo.ph" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Phone Number</label>
                        <input type="text" name="phone_number" placeholder="0917-123-4567" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Age</label>
                        <input type="number" name="age" min="18" max="85" placeholder="28" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    </div>
                </div>

                <div class="mt-3">
                    <label class="block text-xs font-bold text-slate-700 mb-1">Home / Site Address</label>
                    <textarea name="address" rows="2" placeholder="Barangay, City, Province" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]"></textarea>
                </div>
            </div>

            <!-- 3. Work & Specialization -->
            <div class="pt-2 border-t border-slate-100">
                <span class="text-xs font-black text-slate-800 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                    <span>3. Work Department &amp; Position</span>
                </span>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Primary Department</label>
                        <select name="department_id" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
                            <option value="">Unassigned</option>
                            <?php foreach($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Position / Job Title</label>
                        <input type="text" name="position" id="addPositionInput" value="Solar PV Lead Installer" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Role / Access Level <span class="text-red-500">*</span></label>
                        <select name="role" required class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold outline-none focus:ring-2 focus:ring-[#00c853]">
                            <option value="staff" selected>Staff Member</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                </div>

                <!-- Multi-Department Assignment Checkboxes in Add Modal -->
                <div class="mt-3 p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1.5 flex items-center justify-between">
                        <span>Assigned Departments (Cross-Department Work)</span>
                        <span class="text-[10px] text-slate-400 font-normal">Select all departments this personnel works under</span>
                    </label>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <?php foreach($departments as $dept): ?>
                            <label class="flex items-center gap-2 p-2 rounded-xl bg-white border border-slate-200 hover:border-slate-300 cursor-pointer text-xs transition-colors">
                                <input type="checkbox" name="assigned_departments[]" value="<?php echo $dept['id']; ?>" class="w-3.5 h-3.5 rounded text-[#00c853] focus:ring-[#00c853]">
                                <span class="truncate font-semibold text-slate-800 text-[11px]"><?php echo htmlspecialchars($dept['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Suggested Chips -->
                <div class="mt-2.5">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Quick Suggestions:</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" onclick="setAddPosition('Solar PV Lead Installer')" class="px-2 py-0.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[10px] font-bold transition-colors btn-press">Lead Installer</button>
                        <button type="button" onclick="setAddPosition('Master Electrician')" class="px-2 py-0.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[10px] font-bold transition-colors btn-press">Master Electrician</button>
                        <button type="button" onclick="setAddPosition('Electrical Engineer')" class="px-2 py-0.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 text-[10px] font-bold transition-colors btn-press">Electrical Engineer</button>
                        <button type="button" onclick="setAddPosition('Solar Field Technician')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Field Tech</button>
                        <button type="button" onclick="setAddPosition('O&M Technician')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">O&amp;M Tech</button>
                        <button type="button" onclick="setAddPosition('Site Surveyor')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors btn-press">Surveyor</button>
                    </div>
                </div>
            </div>

            </div>
            <!-- Submit Buttons -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2.5 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeAddModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 font-bold text-xs transition-colors btn-press">
                    Cancel
                </button>
                <button type="submit" class="px-6 py-2.5 rounded-xl font-bold text-white bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-xs shadow-md transition-all btn-press">
                    Register Personnel
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL 2: ARCHIVED PERSONNEL DIRECTORY          -->
<!-- ============================================== -->
<div id="archiveModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-4xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-300" id="archiveModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/90 shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-lg font-black text-slate-800">Archived Personnel Directory</h3>
                <p class="text-xs text-slate-400 mt-0.5">Accounts in archive do not have active system access but can be restored at any time.</p>
            </div>
            <button onclick="closeArchiveModal()" class="text-slate-400 hover:text-slate-700 transition-colors p-1.5 rounded-xl hover:bg-slate-100 btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <div class="p-6 flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Search Filter for Archived -->
            <div class="mb-4">
                <input type="text" id="archiveSearchInput" oninput="applyArchiveSearch()" placeholder="Search archived personnel..." class="w-full sm:w-72 px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
            </div>

            <div class="overflow-x-auto max-h-[60vh] border border-slate-200 rounded-2xl">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200 sticky top-0 font-bold">
                            <th class="px-5 py-3">Personnel Member</th>
                            <th class="px-5 py-3">Department &amp; Position</th>
                            <th class="px-5 py-3">Role</th>
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="archiveTableBody" class="text-xs text-slate-600 divide-y divide-slate-100">
                        <?php if (count($archivedUsers) > 0): ?>
                            <?php foreach($archivedUsers as $archived): 
                                $aName = trim($archived['first_name'] . ' ' . $archived['last_name']);
                            ?>
                                <tr class="archive-row hover:bg-slate-50 transition-colors" data-search="<?php echo htmlspecialchars(strtolower($aName . ' ' . $archived['username'] . ' ' . ($archived['email'] ?? ''))); ?>">
                                    <td class="px-5 py-3.5">
                                        <p class="font-bold text-slate-900"><?php echo htmlspecialchars($aName); ?></p>
                                        <p class="text-[11px] text-slate-400 font-mono">@<?php echo htmlspecialchars($archived['username']); ?> &bull; <?php echo htmlspecialchars($archived['email'] ?? 'N/A'); ?></p>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <?php 
                                            $rawArchivedPos = trim((string)($archived['position'] ?? ''));
                                            $archivedPos = ($rawArchivedPos !== '' && $rawArchivedPos !== '0') ? $rawArchivedPos : ($archived['role'] === 'admin' ? 'Administrator' : 'Staff Member');
                                        ?>
                                        <p class="font-bold text-slate-800"><?php echo htmlspecialchars($archivedPos); ?></p>
                                        <span class="text-[10px] text-slate-400"><?php echo htmlspecialchars($archived['dept_name'] ?? 'Unassigned'); ?></span>
                                    </td>
                                    <td class="px-5 py-3.5 capitalize font-semibold">
                                        <span class="px-2 py-0.5 rounded-md <?php echo $archived['role'] === 'admin' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'; ?>">
                                            <?php echo htmlspecialchars($archived['role']); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <form method="POST" class="inline-block restore-form">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="user_id" value="<?php echo $archived['id']; ?>">
                                            <button type="button" onclick="confirmRestoreUser(this, '<?php echo htmlspecialchars(addslashes($aName)); ?>')" class="text-emerald-700 hover:text-white bg-emerald-50 hover:bg-emerald-600 px-3 py-1.5 rounded-xl font-bold text-xs transition-colors inline-flex items-center gap-1 border border-emerald-200 btn-press">
                                                <svg class="w-3.5 h-3.5 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" /></svg>
                                                <span>Restore</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-slate-400">No archived personnel records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- SWEETALERT NOTIFICATIONS                       -->
<!-- ============================================== -->
<?php if(isset($_SESSION['swal_success'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Success!', '<?php echo addslashes($_SESSION['swal_success']); ?>');
            } else if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', confirmButtonColor: '#00c853' });
            }
        });
    </script>
    <?php unset($_SESSION['swal_success']); ?>
<?php endif; ?>

<?php if(isset($_SESSION['swal_error'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Attention', '<?php echo addslashes($_SESSION['swal_error']); ?>');
            } else if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'error', title: 'Attention', text: '<?php echo addslashes($_SESSION['swal_error']); ?>', confirmButtonColor: '#0091ea' });
            }
        });
    </script>
    <?php unset($_SESSION['swal_error']); ?>
<?php endif; ?>

<!-- ============================================== -->
<!-- JAVASCRIPT LOGIC                               -->
<!-- ============================================== -->
<script>
    let activeRoleFilter = 'all';

    // --- PERSONNEL PAGINATION STATE ---
    let userTableCurrentPage = 1;
    const userTablePerPage = 10;
    let userGridCurrentPage = 1;
    const userGridPerPage = 12;

    function changePersonnelTablePage(direction) {
        userTableCurrentPage += direction;
        applyPersonnelFilters(false);
    }

    function changePersonnelGridPage(direction) {
        userGridCurrentPage += direction;
        applyPersonnelFilters(false);
    }

    function renderPersonnelPagination(containerId, currentPage, totalPages, viewType) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';
        if (totalPages <= 1) return;

        let startPage = Math.max(1, currentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = i;
            btn.className = `w-7 h-7 rounded-xl font-bold text-xs transition-all btn-press ${
                i === currentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs font-black' 
                    : 'bg-white border border-slate-200/80 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => {
                if (viewType === 'grid') {
                    userGridCurrentPage = i;
                } else {
                    userTableCurrentPage = i;
                }
                applyPersonnelFilters(false);
            };
            container.appendChild(btn);
        }
    }

    // --- VIEW SWITCHER (TABLE VS GRID) ---
    function switchView(mode) {
        const table = document.getElementById('personnelTableView');
        const grid = document.getElementById('personnelGridView');
        const gridPag = document.getElementById('personnelGridPaginationBar');
        const tablePag = document.getElementById('personnelTablePaginationBar');
        const btnT = document.getElementById('viewBtnTable');
        const btnG = document.getElementById('viewBtnGrid');

        if (mode === 'grid') {
            table.classList.add('hidden');
            grid.classList.remove('hidden');
            grid.classList.add('grid');
            if (tablePag) tablePag.classList.add('hidden');
            btnG.className = 'p-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-2xs btn-press';
            btnT.className = 'p-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 btn-press';
        } else {
            grid.classList.add('hidden');
            grid.classList.remove('grid');
            if (gridPag) gridPag.classList.add('hidden');
            table.classList.remove('hidden');
            btnT.className = 'p-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-2xs btn-press';
            btnG.className = 'p-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 btn-press';
        }
        localStorage.setItem('personnel_view_mode', mode);
        applyPersonnelFilters(false);
    }

    // Restore saved view mode
    const savedMode = localStorage.getItem('personnel_view_mode');
    if (savedMode === 'grid') {
        switchView('grid');
    }

    // --- ROLE / WORKLOAD FILTER TABS ---
    function setRoleFilter(role) {
        activeRoleFilter = role;
        document.querySelectorAll('.role-filter-tab').forEach(t => {
            t.className = 'role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press';
        });

        const activeBtn = role === 'all' ? document.getElementById('tabFilterAll')
            : (role === 'technician' ? document.getElementById('tabFilterTech')
            : (role === 'admin' ? document.getElementById('tabFilterAdmin')
            : (role === 'deployed' ? document.getElementById('tabFilterDeployed')
            : document.getElementById('tabFilterAvailable'))));

        if (activeBtn) {
            activeBtn.className = 'role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs btn-press';
        }
        applyPersonnelFilters(true);
    }

    // Search Input Clear Button
    const searchInput = document.getElementById('personnelSearchInput');
    const clearSearchBtn = document.getElementById('clearSearchBtn');

    searchInput?.addEventListener('input', function(e) {
        if (e.target.value.trim().length > 0) {
            clearSearchBtn?.classList.remove('hidden');
        } else {
            clearSearchBtn?.classList.add('hidden');
        }
        applyPersonnelFilters(true);
    });

    function clearPersonnelSearch() {
        if (searchInput) {
            searchInput.value = '';
            clearSearchBtn?.classList.add('hidden');
        }
        activeRoleFilter = 'all';
        document.querySelectorAll('.role-filter-tab').forEach(t => {
            t.className = 'role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 hover:bg-slate-200 text-slate-700 btn-press';
        });
        const allBtn = document.getElementById('tabFilterAll');
        if (allBtn) allBtn.className = 'role-filter-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs btn-press';
        
        const deptFilter = document.getElementById('departmentFilter');
        if (deptFilter) deptFilter.value = 'all';

        applyPersonnelFilters(true);
    }

    // Keyboard shortcut '/' to search
    window.addEventListener('keydown', (e) => {
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault();
            searchInput?.focus();
        }
    });

    // --- APPLY SEARCH AND MULTI-FILTERS WITH PAGINATION ---
    function applyPersonnelFilters(resetPages = true) {
        if (resetPages) {
            userTableCurrentPage = 1;
            userGridCurrentPage = 1;
        }

        const query = (document.getElementById('personnelSearchInput')?.value || '').toLowerCase().trim();
        const deptVal = (document.getElementById('departmentFilter')?.value || 'all').toLowerCase().trim();

        // 1. Filter Table Rows
        const allRows = Array.from(document.querySelectorAll('.personnel-row'));
        const matchingRows = allRows.filter(row => {
            const searchStr = row.getAttribute('data-search') || '';
            const category = row.getAttribute('data-category') || '';
            const isDeployed = row.getAttribute('data-deployed') === '1';
            const dept = row.getAttribute('data-department') || '';

            const matchSearch = (query === '' || searchStr.includes(query));
            let matchRole = true;
            if (activeRoleFilter === 'deployed') {
                matchRole = isDeployed;
            } else if (activeRoleFilter === 'available') {
                matchRole = !isDeployed;
            } else if (activeRoleFilter !== 'all') {
                matchRole = (category === activeRoleFilter);
            }
            const matchDept = (deptVal === 'all' || dept === deptVal);
            return matchSearch && matchRole && matchDept;
        });

        const totalTableItems = matchingRows.length;
        const totalTablePages = Math.ceil(totalTableItems / userTablePerPage);
        if (userTableCurrentPage > totalTablePages && totalTablePages > 0) userTableCurrentPage = totalTablePages;
        if (userTableCurrentPage < 1) userTableCurrentPage = 1;

        const tableStart = (userTableCurrentPage - 1) * userTablePerPage;
        const tableEnd = Math.min(tableStart + userTablePerPage, totalTableItems);

        allRows.forEach(r => r.style.display = 'none');
        matchingRows.slice(tableStart, tableEnd).forEach(r => r.style.display = '');

        const noMatchRow = document.getElementById('noMatchTableRow');
        if (noMatchRow) {
            noMatchRow.classList.toggle('hidden', totalTableItems > 0 || allRows.length === 0);
        }

        const isGridView = !document.getElementById('personnelGridView').classList.contains('hidden');

        // Update Table Pagination Controls
        const tablePagBar = document.getElementById('personnelTablePaginationBar');
        if (tablePagBar) {
            tablePagBar.classList.toggle('hidden', isGridView || totalTableItems === 0);
            const startEl = document.getElementById('userTablePagStart');
            const endEl = document.getElementById('userTablePagEnd');
            const totalEl = document.getElementById('userTablePagTotal');
            if (startEl) startEl.textContent = totalTableItems === 0 ? 0 : tableStart + 1;
            if (endEl) endEl.textContent = tableEnd;
            if (totalEl) totalEl.textContent = totalTableItems;

            const prevBtn = document.getElementById('userTablePagPrevBtn');
            const nextBtn = document.getElementById('userTablePagNextBtn');
            if (prevBtn) prevBtn.disabled = (userTableCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (userTableCurrentPage === totalTablePages || totalTablePages === 0);

            renderPersonnelPagination('userTablePagNumbers', userTableCurrentPage, totalTablePages, 'table');
        }

        // 2. Filter Grid Cards
        const allCards = Array.from(document.querySelectorAll('.personnel-card'));
        const matchingCards = allCards.filter(card => {
            const searchStr = card.getAttribute('data-search') || '';
            const category = card.getAttribute('data-category') || '';
            const isDeployed = card.getAttribute('data-deployed') === '1';
            const dept = card.getAttribute('data-department') || '';

            const matchSearch = (query === '' || searchStr.includes(query));
            let matchRole = true;
            if (activeRoleFilter === 'deployed') {
                matchRole = isDeployed;
            } else if (activeRoleFilter === 'available') {
                matchRole = !isDeployed;
            } else if (activeRoleFilter !== 'all') {
                matchRole = (category === activeRoleFilter);
            }
            const matchDept = (deptVal === 'all' || dept === deptVal);
            return matchSearch && matchRole && matchDept;
        });

        const totalGridItems = matchingCards.length;
        const totalGridPages = Math.ceil(totalGridItems / userGridPerPage);
        if (userGridCurrentPage > totalGridPages && totalGridPages > 0) userGridCurrentPage = totalGridPages;
        if (userGridCurrentPage < 1) userGridCurrentPage = 1;

        const gridStart = (userGridCurrentPage - 1) * userGridPerPage;
        const gridEnd = Math.min(gridStart + userGridPerPage, totalGridItems);

        allCards.forEach(c => c.style.display = 'none');
        matchingCards.slice(gridStart, gridEnd).forEach(c => c.style.display = '');

        const noMatchGrid = document.getElementById('noMatchGridMessage');
        if (noMatchGrid) {
            noMatchGrid.classList.toggle('hidden', totalGridItems > 0 || allCards.length === 0);
        }

        // Update Grid Pagination Controls
        const gridPagBar = document.getElementById('personnelGridPaginationBar');
        if (gridPagBar) {
            gridPagBar.classList.toggle('hidden', !isGridView || totalGridItems === 0);
            const startEl = document.getElementById('userGridPagStart');
            const endEl = document.getElementById('userGridPagEnd');
            const totalEl = document.getElementById('userGridPagTotal');
            if (startEl) startEl.textContent = totalGridItems === 0 ? 0 : gridStart + 1;
            if (endEl) endEl.textContent = gridEnd;
            if (totalEl) totalEl.textContent = totalGridItems;

            const prevBtn = document.getElementById('userGridPagPrevBtn');
            const nextBtn = document.getElementById('userGridPagNextBtn');
            if (prevBtn) prevBtn.disabled = (userGridCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (userGridCurrentPage === totalGridPages || totalGridPages === 0);

            renderPersonnelPagination('userGridPagNumbers', userGridCurrentPage, totalGridPages, 'grid');
        }
    }

    document.addEventListener('DOMContentLoaded', () => applyPersonnelFilters(true));

    // --- SLIDE-OVER DRAWER LOGIC ---
    let currentDrawerUser = null;

    function openPersonnelPanelFromRow(row) {
        const user = JSON.parse(row.getAttribute('data-user') || '{}');
        const projects = JSON.parse(row.getAttribute('data-projects') || '[]');
        const maintenance = JSON.parse(row.getAttribute('data-maintenance') || '[]');
        populateDrawer(user, projects, maintenance);
    }

    function openPersonnelPanel(btn) {
        const container = btn.closest('.personnel-row') || btn.closest('.personnel-card');
        if (!container) return;

        const user = JSON.parse(container.getAttribute('data-user') || '{}');
        const projects = JSON.parse(container.getAttribute('data-projects') || '[]');
        const maintenance = JSON.parse(container.getAttribute('data-maintenance') || '[]');

        populateDrawer(user, projects, maintenance);
    }

    function openPersonnelEditDirect(btn) {
        openPersonnelPanel(btn);
        toggleEditMode(true);
    }

    function populateDrawer(user, projects, maintenance) {
        currentDrawerUser = user;
        const cleanFName = (user.first_name || '').replace(/\s+/g, ' ').trim();
        const cleanLName = (user.last_name || '').replace(/\s+/g, ' ').trim();
        const fullName = (cleanFName + ' ' + cleanLName).trim();
        const initials = ((cleanFName.charAt(0) || 'A') + (cleanLName.charAt(0) || 'N')).toUpperCase();

        const rawPos = (user.position || '').toString().trim();
        const cleanPos = (rawPos !== '' && rawPos !== '0') ? rawPos : (user.role === 'admin' ? 'Administrator' : 'Staff Member');

        document.getElementById('viewFullName').textContent = fullName;
        document.getElementById('viewUsername').textContent = '@' + (user.username || '');
        document.getElementById('viewAvatar').textContent = initials;
        document.getElementById('viewPosition').textContent = cleanPos;
        document.getElementById('viewDept').textContent = user.dept_name || 'Unassigned';
        document.getElementById('viewEmail').textContent = user.email || 'N/A';
        document.getElementById('viewPhone').textContent = user.phone_number || 'N/A';
        document.getElementById('viewAge').textContent = user.age ? `${user.age} years old` : 'Not specified';
        document.getElementById('viewAddress').textContent = user.address || 'No address logged';
        document.getElementById('viewJoined').textContent = user.created_at ? new Date(user.created_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'N/A';

        // Role Badge
        const rBadgeCont = document.getElementById('viewRole');
        if (user.role === 'admin') {
            rBadgeCont.innerHTML = `<span class="craft-badge-purple text-xs font-bold"><span class="w-1.5 h-1.5 rounded-full bg-purple-600"></span>Administrator</span>`;
        } else {
            rBadgeCont.innerHTML = `<span class="craft-badge-blue text-xs font-bold"><span class="w-1.5 h-1.5 rounded-full bg-[#0091ea]"></span>Staff Member</span>`;
        }

        // Contact buttons
        document.getElementById('btnCallPhone').href = user.phone_number ? `tel:${user.phone_number}` : '#';
        document.getElementById('btnSendEmail').href = user.email ? `mailto:${user.email}` : '#';

        // Workload & Assignments
        const totalWorkload = projects.length + maintenance.length;
        document.getElementById('badgeWorkloadCount').textContent = totalWorkload;
        document.getElementById('drawerProjectBadge').textContent = `${projects.length} Project${projects.length !== 1 ? 's' : ''}`;
        document.getElementById('drawerMaintBadge').textContent = `${maintenance.length} Visit${maintenance.length !== 1 ? 's' : ''}`;

        // Render Projects
        const pCont = document.getElementById('drawerProjectsList');
        if (projects.length > 0) {
            let pHtml = '';
            projects.forEach(p => {
                pHtml += `
                    <div class="bg-slate-50 hover:bg-slate-100/80 p-3 rounded-2xl border border-slate-200 transition-colors">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-[#0091ea] font-mono text-xs">${p.code || 'PROJECT'}</span>
                            <span class="craft-badge-blue text-[10px] font-bold">${p.stage || 'In Progress'}</span>
                        </div>
                        <div class="font-bold text-slate-800 text-xs mt-1 truncate">${p.client || 'Client'}</div>
                        <div class="text-[10px] text-slate-400 font-mono mt-0.5">${p.size ? p.size.toFixed(2) + ' kWp System' : 'Solar System'}</div>
                    </div>
                `;
            });
            pCont.innerHTML = pHtml;
        } else {
            pCont.innerHTML = '<div class="text-xs text-slate-400 italic p-3 bg-slate-50 rounded-xl border border-slate-100 text-center">No active solar projects assigned.</div>';
        }

        // Render Maintenance
        const mCont = document.getElementById('drawerMaintList');
        if (maintenance.length > 0) {
            let mHtml = '';
            maintenance.forEach(m => {
                mHtml += `
                    <div class="bg-slate-50 hover:bg-slate-100/80 p-3 rounded-2xl border border-slate-200 transition-colors">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-emerald-700 font-mono text-xs">${m.code || 'MAINT'}</span>
                            <span class="craft-badge-emerald text-[10px] font-bold">${m.status || 'Scheduled'}</span>
                        </div>
                        <div class="font-bold text-slate-800 text-xs mt-1 truncate">${m.client || 'Client'}</div>
                        <div class="text-[10px] text-slate-500 font-mono mt-0.5">${m.service || 'Maintenance'} &bull; ${m.date || 'Scheduled'}</div>
                    </div>
                `;
            });
            mCont.innerHTML = mHtml;
        } else {
            mCont.innerHTML = '<div class="text-xs text-slate-400 italic p-3 bg-slate-50 rounded-xl border border-slate-100 text-center">No active maintenance visits scheduled.</div>';
        }

        // Fill Edit Form Inputs
        document.getElementById('editUserId').value = user.id;
        document.getElementById('archiveUserId').value = user.id;
        document.getElementById('editFirstName').value = user.first_name || '';
        document.getElementById('editMiddleName').value = user.middle_name || '';
        document.getElementById('editLastName').value = user.last_name || '';
        document.getElementById('editEmail').value = user.email || '';
        document.getElementById('editPhone').value = user.phone_number || '';
        document.getElementById('editAge').value = user.age || '';
        document.getElementById('editRole').value = user.role || 'staff';
        document.getElementById('editDept').value = user.department_id || '';
        document.getElementById('editPosition').value = (user.position && user.position !== '0') ? user.position : '';
        document.getElementById('editAddress').value = user.address || '';
        document.getElementById('editNewPassword').value = '';

        // Multi-department assignment sync
        const rawAssigned = (user.assigned_departments || (user.department_id ? String(user.department_id) : ''));
        const assignedArray = rawAssigned.split(',').map(s => s.trim());
        document.querySelectorAll('.edit-dept-chk').forEach(chk => {
            chk.checked = assignedArray.includes(chk.value) || (user.department_id && String(user.department_id) === chk.value);
        });

        // Display department wage rates in overview
        const deptRatesContainer = document.getElementById('viewDeptRatesList');
        if (deptRatesContainer) {
            let ratesMap = {};
            if (user.department_rates_json) {
                try {
                    ratesMap = typeof user.department_rates_json === 'string' ? JSON.parse(user.department_rates_json) : user.department_rates_json;
                } catch(e) {}
            }
            
            const numAssigned = assignedArray.map(s => parseInt(s)).filter(n => n > 0);
            if (user.department_id && !numAssigned.includes(parseInt(user.department_id))) {
                numAssigned.unshift(parseInt(user.department_id));
            }

            const badges = [];
            const deptsLookup = <?php echo json_encode($deptLookup); ?>;

            numAssigned.forEach(dId => {
                const dName = deptsLookup[dId] || `Department #${dId}`;
                const isConst = dName.toLowerCase().includes('construct') || dName.toLowerCase().includes('civil');
                const defaultRate = isConst ? (parseFloat(user.construction_daily_rate) || 750) : (parseFloat(user.solar_daily_rate) || 650);
                const rate = parseFloat(ratesMap[dId] || ratesMap[dName] || defaultRate);
                const icon = isConst ? '🏗️' : '⚡';
                badges.push(`
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold ${isConst ? 'bg-orange-50 text-orange-800 border border-orange-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'}">
                        <span>${icon}</span>
                        <span>${dName}:</span>
                        <strong class="font-mono tabular-nums">₱${rate.toFixed(2)}</strong>
                    </span>
                `);
            });

            deptRatesContainer.innerHTML = badges.length > 0 ? badges.join('') : '<span class="text-slate-400 text-[11px] italic">Standard daily rates apply</span>';
        }

        // Open Drawer
        toggleEditMode(false);
        switchDrawerTab('overview');

        const overlay = document.getElementById('panelOverlay');
        const panel = document.getElementById('userPanel');
        overlay.classList.remove('hidden');
        setTimeout(() => {
            overlay.classList.remove('opacity-0');
            panel.classList.remove('translate-x-full');
        }, 10);
    }

    function closeUserPanel() {
        const overlay = document.getElementById('panelOverlay');
        const panel = document.getElementById('userPanel');
        overlay.classList.add('opacity-0');
        panel.classList.add('translate-x-full');
        setTimeout(() => {
            overlay.classList.add('hidden');
        }, 300);
    }

    function toggleEditMode(isEditing) {
        const viewMode = document.getElementById('viewMode');
        const editMode = document.getElementById('editMode');
        const panelTitle = document.getElementById('panelTitle');

        if (isEditing) {
            viewMode.classList.add('hidden');
            editMode.classList.remove('hidden');
            panelTitle.textContent = 'Edit Personnel Profile';
        } else {
            editMode.classList.add('hidden');
            viewMode.classList.remove('hidden');
            panelTitle.textContent = 'Personnel Profile';
        }
    }

    function switchDrawerTab(tab) {
        const ovBtn = document.getElementById('tabDrawerOverview');
        const wlBtn = document.getElementById('tabDrawerWorkload');
        const ovCont = document.getElementById('drawerTabContentOverview');
        const wlCont = document.getElementById('drawerTabContentWorkload');

        if (tab === 'workload') {
            ovCont.classList.add('hidden');
            wlCont.classList.remove('hidden');
            wlBtn.classList.add('text-[#0091ea]', 'border-[#0091ea]');
            wlBtn.classList.remove('text-slate-400', 'border-transparent');
            ovBtn.classList.remove('text-[#0091ea]', 'border-[#0091ea]');
            ovBtn.classList.add('text-slate-400', 'border-transparent');
        } else {
            wlCont.classList.add('hidden');
            ovCont.classList.remove('hidden');
            ovBtn.classList.add('text-[#0091ea]', 'border-[#0091ea]');
            ovBtn.classList.remove('text-slate-400', 'border-transparent');
            wlBtn.classList.remove('text-[#0091ea]', 'border-[#0091ea]');
            wlBtn.classList.add('text-slate-400', 'border-transparent');
        }
    }

    function setEditPosition(pos) {
        document.getElementById('editPosition').value = pos;
    }

    function setAddPosition(pos) {
        document.getElementById('addPositionInput').value = pos;
    }

    function togglePasswordVisibility(fieldId) {
        const field = document.getElementById(fieldId);
        if (field) {
            field.type = field.type === 'password' ? 'text' : 'password';
        }
    }

    // --- ADD PERSONNEL MODAL ---
    function openAddModal() {
        const modal = document.getElementById('addUserModal');
        const content = document.getElementById('addModalContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeAddModal() {
        const modal = document.getElementById('addUserModal');
        const content = document.getElementById('addModalContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    // --- ARCHIVED PERSONNEL MODAL ---
    function openArchiveModal() {
        const modal = document.getElementById('archiveModal');
        const content = document.getElementById('archiveModalContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeArchiveModal() {
        const modal = document.getElementById('archiveModal');
        const content = document.getElementById('archiveModalContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function applyArchiveSearch() {
        const q = (document.getElementById('archiveSearchInput').value || '').toLowerCase().trim();
        document.querySelectorAll('.archive-row').forEach(row => {
            const str = row.getAttribute('data-search') || '';
            row.style.display = (q === '' || str.includes(q)) ? '' : 'none';
        });
    }

    // --- MODERN CONFIRMATION ALERTS ---
    function confirmArchiveUser(userId, name) {
        const warningText = `Are you sure you want to archive ${name}? They will lose active system access immediately.`;

        AnaneAlert.confirm({
            title: `Archive ${name}?`,
            text: warningText,
            icon: 'warning',
            isDestructive: true,
            confirmButtonText: 'Yes, Archive Account',
            onConfirm: () => submitArchiveForm(userId)
        });
    }

    function confirmDrawerArchive() {
        if (!currentDrawerUser) return;
        const name = ((currentDrawerUser.first_name || '') + ' ' + (currentDrawerUser.last_name || '')).trim();
        confirmArchiveUser(currentDrawerUser.id, name);
    }

    function submitArchiveForm(userId) {
        const f = document.createElement('form');
        f.method = 'POST';
        f.innerHTML = `
            <input type="hidden" name="action" value="archive">
            <input type="hidden" name="user_id" value="${userId}">
        `;
        document.body.appendChild(f);
        f.submit();
    }

    function confirmRestoreUser(btn, name) {
        const form = btn.closest('.restore-form');
        const text = `Restore ${name} back to the active personnel directory with system access?`;

        AnaneAlert.confirm({
            title: `Restore ${name}?`,
            text: text,
            icon: 'info',
            confirmButtonColor: '#00c853',
            confirmButtonText: 'Yes, Restore Personnel',
            onConfirm: () => form.submit()
        });
    }

    // --- EXPORT PERSONNEL DIRECTORY (CSV) ---
    function exportPersonnelCSV() {
        const rows = Array.from(document.querySelectorAll('.personnel-row')).filter(r => r.style.display !== 'none');
        if (rows.length === 0) {
            AnaneAlert.toast('No personnel records to export.', 'info');
            return;
        }

        let csv = 'ID,Username,First Name,Middle Name,Last Name,Email,Phone,Department,Position,Role,Age,Address,Active Projects,Active Maintenance\n';
        rows.forEach(r => {
            try {
                const u = JSON.parse(r.getAttribute('data-user') || '{}');
                const projs = JSON.parse(r.getAttribute('data-projects') || '[]');
                const maints = JSON.parse(r.getAttribute('data-maintenance') || '[]');

                csv += [
                    u.id || '',
                    `"${(u.username || '').replace(/"/g, '""')}"`,
                    `"${(u.first_name || '').replace(/"/g, '""')}"`,
                    `"${(u.middle_name || '').replace(/"/g, '""')}"`,
                    `"${(u.last_name || '').replace(/"/g, '""')}"`,
                    `"${(u.email || '').replace(/"/g, '""')}"`,
                    `"${(u.phone_number || '').replace(/"/g, '""')}"`,
                    `"${(u.dept_name || 'Unassigned').replace(/"/g, '""')}"`,
                    `"${((u.position && u.position !== '0') ? u.position : (u.role === 'admin' ? 'Administrator' : 'Staff Member')).replace(/"/g, '""')}"`,
                    `"${(u.role || 'staff').replace(/"/g, '""')}"`,
                    u.age || '',
                    `"${(u.address || '').replace(/"/g, '""')}"`,
                    projs.length,
                    maints.length
                ].join(',') + '\n';
            } catch(e) {}
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Ananeo_Personnel_Directory_${new Date().toISOString().slice(0, 10)}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        AnaneAlert.toast('Personnel directory exported to CSV', 'success');
    }
</script>

<?php require_once 'includes/footer.php'; ?>
