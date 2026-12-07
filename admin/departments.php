<?php
// admin/departments.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once '../conn/conn.php';
$pageTitle = 'Departments & Divisions | ANANEO';

// ==========================================
// 1. SELF-HEALING DATABASE SCHEMA CHECKS
// ==========================================
$dCols = $conn->query("SHOW COLUMNS FROM departments");
$deptFields = [];
if ($dCols) {
    while ($r = $dCols->fetch_assoc()) {
        $deptFields[] = $r['Field'];
    }
}
if (!in_array('head_user_id', $deptFields)) {
    $conn->query("ALTER TABLE departments ADD COLUMN head_user_id INT NULL");
}
if (!in_array('created_at', $deptFields)) {
    $conn->query("ALTER TABLE departments ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

// ==========================================
// 2. FORM SUBMISSION ACTIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    
    // --- ADD DEPARTMENT ---
    if ($_POST['action'] == 'add_department') {
        $name = trim($_POST['name']);
        $desc = trim($_POST['description'] ?? '');
        $head_id = !empty($_POST['head_user_id']) ? (int)$_POST['head_user_id'] : null;
        
        $stmt = $conn->prepare("INSERT INTO departments (name, description, head_user_id) VALUES (?, ?, ?)");
        $stmt->bind_param("ssi", $name, $desc, $head_id);
        
        if ($stmt->execute()) {
            $newDeptId = $stmt->insert_id;
            // If head_id was selected, automatically assign that user to this department
            if ($head_id) {
                $uStmt = $conn->prepare("UPDATE users SET department_id = ? WHERE id = ?");
                $uStmt->bind_param("ii", $newDeptId, $head_id);
                $uStmt->execute();
            }
            $_SESSION['swal_success'] = "Department '{$name}' created successfully.";
        } else {
            $_SESSION['swal_error'] = "Error creating department. A department with that name might already exist.";
        }
        header("Location: departments.php");
        exit;
    }

    // --- EDIT DEPARTMENT ---
    if ($_POST['action'] == 'edit_department') {
        $id = (int)$_POST['department_id'];
        $name = trim($_POST['name']);
        $desc = trim($_POST['description'] ?? '');
        $head_id = !empty($_POST['head_user_id']) ? (int)$_POST['head_user_id'] : null;

        $stmt = $conn->prepare("UPDATE departments SET name = ?, description = ?, head_user_id = ? WHERE id = ?");
        $stmt->bind_param("ssii", $name, $desc, $head_id, $id);
        
        if ($stmt->execute()) {
            // If head_id was selected, ensure that user belongs to this department
            if ($head_id) {
                $uStmt = $conn->prepare("UPDATE users SET department_id = ? WHERE id = ?");
                $uStmt->bind_param("ii", $id, $head_id);
                $uStmt->execute();
            }
            $_SESSION['swal_success'] = "Department '{$name}' updated successfully.";
        } else {
            $_SESSION['swal_error'] = "Error updating department. Name might conflict with another department.";
        }
        header("Location: departments.php");
        exit;
    }

    // --- DELETE DEPARTMENT ---
    if ($_POST['action'] == 'delete_department') {
        $id = (int)$_POST['department_id'];
        
        $nRes = $conn->query("SELECT name FROM departments WHERE id = {$id}");
        $dName = ($nRes && $nRes->num_rows > 0) ? $nRes->fetch_assoc()['name'] : 'Department';

        // 1. Unassign all members to unassigned pool first
        $uStmt = $conn->prepare("UPDATE users SET department_id = NULL WHERE department_id = ?");
        $uStmt->bind_param("i", $id);
        $uStmt->execute();

        // 2. Delete department record
        $stmt = $conn->prepare("DELETE FROM departments WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "Department '{$dName}' removed. All members have been moved to the Unassigned pool.";
        } else {
            $_SESSION['swal_error'] = "Error deleting department: " . $conn->error;
        }
        header("Location: departments.php");
        exit;
    }

    // --- ASSIGN USER TO DEPARTMENT ---
    if ($_POST['action'] == 'assign_user') {
        $user_id = (int)$_POST['user_id'];
        $dept_id = (int)$_POST['department_id'];
        
        $stmt = $conn->prepare("UPDATE users SET department_id = ? WHERE id = ?");
        $stmt->bind_param("ii", $dept_id, $user_id);
        
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "Team member assigned to department.";
        } else {
            $_SESSION['swal_error'] = "Failed to assign member: " . $conn->error;
        }
        header("Location: departments.php");
        exit;
    }

    // --- REMOVE USER FROM DEPARTMENT ---
    if ($_POST['action'] == 'remove_user') {
        $user_id = (int)$_POST['user_id'];
        
        // Also check if this user is designated as head of any department, and clear head_user_id
        $hStmt = $conn->prepare("UPDATE departments SET head_user_id = NULL WHERE head_user_id = ?");
        $hStmt->bind_param("i", $user_id);
        $hStmt->execute();

        $stmt = $conn->prepare("UPDATE users SET department_id = NULL WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "Team member unassigned from department.";
        } else {
            $_SESSION['swal_error'] = "Failed to unassign user.";
        }
        header("Location: departments.php");
        exit;
    }

    // --- SET AS DEPARTMENT HEAD ---
    if ($_POST['action'] == 'set_head') {
        $dept_id = (int)$_POST['department_id'];
        $head_id = !empty($_POST['head_user_id']) ? (int)$_POST['head_user_id'] : null;

        $stmt = $conn->prepare("UPDATE departments SET head_user_id = ? WHERE id = ?");
        $stmt->bind_param("ii", $head_id, $dept_id);
        
        if ($stmt->execute()) {
            // Also ensure the head belongs to the department
            if ($head_id) {
                $uStmt = $conn->prepare("UPDATE users SET department_id = ? WHERE id = ?");
                $uStmt->bind_param("ii", $dept_id, $head_id);
                $uStmt->execute();
            }
            $_SESSION['swal_success'] = "Department lead updated.";
        } else {
            $_SESSION['swal_error'] = "Failed to update department head.";
        }
        header("Location: departments.php");
        exit;
    }
}

// ==========================================
// 3. DATA FETCHING & WORKLOAD AGGREGATION
// ==========================================

// Helper: Determine if position is Technical / Field
function isTechnicalPosition($pos) {
    $text = strtolower($pos ?? '');
    $keywords = ['tech', 'installer', 'engineer', 'electrician', 'surveyor', 'o&m', 'solar', 'maintenance', 'field', 'crew', 'foreman', 'safety'];
    foreach ($keywords as $kw) {
        if (strpos($text, $kw) !== false) return true;
    }
    return false;
}

// Fetch active users with sanitized fields (strip passwords)
$usersQuery = "
    SELECT id, username, first_name, last_name, email, phone_number, position, role, department_id 
    FROM users 
    WHERE status = 'active' 
    ORDER BY first_name ASC
";
$usersResult = $conn->query($usersQuery);
$allUsers = [];
$usersByDept = [];
$unassignedUsers = [];
$totalActiveUsers = 0;

if ($usersResult) {
    while($u = $usersResult->fetch_assoc()) {
        $totalActiveUsers++;
        $allUsers[] = $u;
        $dId = (int)($u['department_id'] ?? 0);
        if ($dId > 0) {
            if (!isset($usersByDept[$dId])) $usersByDept[$dId] = [];
            $usersByDept[$dId][] = $u;
        } else {
            $unassignedUsers[] = $u;
        }
    }
}

// Fetch Active Solar EPC Projects to determine member workloads
$projectsCrewRes = $conn->query("
    SELECT id, project_code, assigned_crew_json 
    FROM solar_projects 
    WHERE status != 'Cancelled' AND status != 'Completed'
");
$userProjectsCount = [];
if ($projectsCrewRes) {
    while ($pr = $projectsCrewRes->fetch_assoc()) {
        $cList = json_decode($pr['assigned_crew_json'] ?? '[]', true) ?: [];
        foreach ($cList as $cm) {
            $uId = (int)($cm['user_id'] ?? 0);
            if ($uId > 0) {
                $userProjectsCount[$uId] = ($userProjectsCount[$uId] ?? 0) + 1;
            }
        }
    }
}

// Fetch Active Maintenance Visits to determine member workloads
$maintCrewRes = $conn->query("
    SELECT id, maintenance_code, assigned_crew_json 
    FROM solar_maintenance_records 
    WHERE status != 'Completed' AND status != 'Cancelled'
");
$userMaintCount = [];
if ($maintCrewRes) {
    while ($mr = $maintCrewRes->fetch_assoc()) {
        $mcList = json_decode($mr['assigned_crew_json'] ?? '[]', true) ?: [];
        foreach ($mcList as $mcm) {
            $muId = (int)($mcm['user_id'] ?? 0);
            if ($muId > 0) {
                $userMaintCount[$muId] = ($userMaintCount[$muId] ?? 0) + 1;
            }
        }
    }
}

// Fetch all departments
$deptQuery = "
    SELECT d.*, 
           h.first_name as head_fname, 
           h.last_name as head_lname,
           h.position as head_position,
           h.email as head_email,
           h.username as head_username
    FROM departments d 
    LEFT JOIN users h ON d.head_user_id = h.id 
    ORDER BY d.name ASC
";
$deptResult = $conn->query($deptQuery);
$departments = [];
$fieldDepartmentsCount = 0;
$totalAssignedMembers = 0;

if ($deptResult) {
    while($dept = $deptResult->fetch_assoc()) {
        $dId = (int)$dept['id'];
        $members = $usersByDept[$dId] ?? [];
        $dept['members'] = $members;
        $dept['user_count'] = count($members);
        $totalAssignedMembers += $dept['user_count'];

        // Calculate technical count and active field workload
        $techCount = 0;
        $activeWorkloadJobs = 0;
        foreach ($members as $m) {
            $mId = $m['id'];
            if (isTechnicalPosition($m['position'])) {
                $techCount++;
            }
            $pJobs = $userProjectsCount[$mId] ?? 0;
            $mJobs = $userMaintCount[$mId] ?? 0;
            $activeWorkloadJobs += ($pJobs + $mJobs);
        }
        $dept['tech_count'] = $techCount;
        $dept['active_workload'] = $activeWorkloadJobs;

        // Classify department category
        $isFieldDept = ($techCount > 0) || (stripos($dept['name'], 'engineer') !== false) || (stripos($dept['name'], 'operat') !== false) || (stripos($dept['name'], 'install') !== false) || (stripos($dept['name'], 'mainten') !== false) || (stripos($dept['name'], 'crew') !== false);
        $dept['is_field'] = $isFieldDept;
        if ($isFieldDept) $fieldDepartmentsCount++;

        $departments[] = $dept;
    }
}

$totalDeptCount = count($departments);
$unassignedCount = count($unassignedUsers);

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. BREADCRUMB & HEADER TOOLBAR                 -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-500 font-semibold">Organization</span>
                <span>/</span>
                <span class="text-[#00c853] font-black uppercase tracking-wider">Departments & Divisions</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Departments & Divisions</h1>
                <span class="px-2.5 py-0.5 rounded-xl bg-emerald-50 text-emerald-700 text-xs font-mono font-extrabold border border-emerald-200">
                    <?php echo $totalDeptCount; ?> Operating Units
                </span>
            </div>
            <p class="text-slate-500 text-xs sm:text-sm mt-1 max-w-3xl">
                Structure organizational divisions, designate team leads, and manage personnel assignments for solar EPC field execution, engineering design, logistics, and executive operations.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Link to Staff & Technicians -->
            <a href="users.php" class="px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs border border-slate-200 shadow-xs hover:shadow-sm transition-all flex items-center gap-2">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                <span>Staff & Technicians Directory</span>
            </a>

            <!-- Add New Department Button -->
            <button onclick="openAddDeptModal()" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white font-extrabold text-xs rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>New Department</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. EXECUTIVE KPI CARDS                         -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Card 1: Operating Departments -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Company Divisions</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900"><?php echo $totalDeptCount; ?> Operating Units</div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-emerald-700">
                <span>Active Organizational Groups</span>
            </div>
        </div>

        <!-- Card 2: Assigned Personnel -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-blue-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Assigned Workforce</span>
                <span class="w-9 h-9 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900"><?php echo $totalAssignedMembers; ?> Members Assigned</div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-slate-500">
                <span><?php echo $totalActiveUsers > 0 ? round(($totalAssignedMembers / $totalActiveUsers) * 100) : 0; ?>% of active company roster</span>
            </div>
        </div>

        <!-- Card 3: Unassigned Personnel -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-amber-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Unassigned Staff</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900"><?php echo $unassignedCount; ?> Available</div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold <?php echo $unassignedCount > 0 ? 'text-amber-600 font-bold' : 'text-slate-400'; ?>">
                <?php if ($unassignedCount > 0): ?>
                    <span>Awaiting department allocation</span>
                <?php else: ?>
                    <span>All personnel assigned</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 4: Field & Engineering Divisions -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-24 h-24 bg-purple-50/60 rounded-full blur-xl -mr-6 -mt-6 pointer-events-none"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Field & Engineering</span>
                <span class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900"><?php echo $fieldDepartmentsCount; ?> Field Divisions</div>
            <div class="flex items-center gap-1.5 mt-2 text-xs font-semibold text-purple-600">
                <span>Solar PV Installers, Electrical & O&M</span>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. INTERACTIVE CONTROL TOOLBAR (SEARCH & FILTER)-->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
        <!-- Instant Search -->
        <div class="relative flex-1 max-w-md">
            <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
            <input type="text" id="deptSearchInput" placeholder="Search by department name, description, or lead..." class="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853] transition-all">
        </div>

        <!-- Filter Tabs & View Mode Switcher -->
        <div class="flex flex-wrap items-center gap-2">
            <!-- Filter Tabs -->
            <div class="inline-flex p-1 bg-slate-100 rounded-xl text-xs font-bold text-slate-600">
                <button type="button" onclick="setDeptFilter('all')" id="tabFilterAll" class="dept-filter-tab px-3 py-1.5 rounded-lg bg-white text-slate-900 shadow-2xs transition-all">
                    All (<?php echo $totalDeptCount; ?>)
                </button>
                <button type="button" onclick="setDeptFilter('field')" id="tabFilterField" class="dept-filter-tab px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all">
                    Field & Technical (<?php echo $fieldDepartmentsCount; ?>)
                </button>
                <button type="button" onclick="setDeptFilter('admin')" id="tabFilterAdmin" class="dept-filter-tab px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all">
                    Support & Admin (<?php echo ($totalDeptCount - $fieldDepartmentsCount); ?>)
                </button>
            </div>

            <!-- View Switcher (Card Grid vs Table) -->
            <div class="inline-flex p-1 bg-slate-100 rounded-xl text-slate-600 border border-slate-200/50">
                <button type="button" onclick="switchDeptView('grid')" id="viewBtnGrid" class="p-1.5 rounded-lg bg-white text-slate-900 shadow-2xs transition-all" title="Card Grid View">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
                </button>
                <button type="button" onclick="switchDeptView('table')" id="viewBtnTable" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-800 transition-all" title="Table View">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4A. CARD GRID VIEW (DEFAULT)                   -->
    <!-- ============================================== -->
    <div id="departmentsGridView" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php if (!empty($departments)): ?>
            <?php foreach($departments as $dept): 
                $hasHead = !empty($dept['head_fname']);
                $headFullName = $hasHead ? trim($dept['head_fname'] . ' ' . $dept['head_lname']) : 'Unassigned';
                $membersList = $dept['members'];
                $mCount = count($membersList);
                $isField = $dept['is_field'];
                $activeWorkload = $dept['active_workload'];

                // Search string
                $memberNames = '';
                foreach ($membersList as $mb) {
                    $memberNames .= ' ' . $mb['first_name'] . ' ' . $mb['last_name'] . ' ' . ($mb['position'] ?? '');
                }
                $searchData = strtolower($dept['name'] . ' ' . ($dept['description'] ?? '') . ' ' . $headFullName . ' ' . $memberNames);
            ?>
            <div class="dept-card bg-white rounded-3xl p-6 border border-slate-200/90 shadow-xs hover:shadow-md transition-all flex flex-col justify-between group relative overflow-hidden"
                 data-search="<?php echo htmlspecialchars($searchData); ?>"
                 data-category="<?php echo $isField ? 'field' : 'admin'; ?>"
                 data-dept='<?php echo htmlspecialchars(json_encode($dept), ENT_QUOTES, 'UTF-8'); ?>'>
                
                <!-- Card Header -->
                <div>
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-2xl <?php echo $isField ? 'bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white' : 'bg-gradient-to-br from-indigo-500 to-purple-600 text-white'; ?> flex items-center justify-center shadow-xs shrink-0">
                                <?php if ($isField): ?>
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                <?php else: ?>
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-slate-900 group-hover:text-[#00c853] transition-colors leading-tight">
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </h3>
                                <span class="text-[11px] font-bold text-slate-400 block mt-0.5">
                                    <?php echo $isField ? '⚡ Field Operations & EPC' : '🏢 Corporate Operations'; ?>
                                </span>
                            </div>
                        </div>

                        <!-- Dropdown Actions Menu -->
                        <div class="relative">
                            <button type="button" onclick="openEditDeptModal(this)" class="p-1.5 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-400 hover:text-slate-700 transition-colors" title="Edit Department Details">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Description -->
                    <p class="text-xs text-slate-500 leading-relaxed mb-4 line-clamp-2 min-h-[32px]">
                        <?php echo htmlspecialchars(!empty($dept['description']) ? $dept['description'] : 'No operational description logged for this department.'); ?>
                    </p>

                    <!-- Department Lead Box -->
                    <div class="p-3 bg-slate-50 rounded-2xl border border-slate-100 mb-4 flex items-center justify-between">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-7 h-7 rounded-xl <?php echo $hasHead ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-400'; ?> flex items-center justify-center font-black text-xs shrink-0">
                                👑
                            </div>
                            <div class="min-w-0">
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Department Lead</span>
                                <p class="text-xs font-black text-slate-800 truncate">
                                    <?php echo htmlspecialchars($headFullName); ?>
                                </p>
                            </div>
                        </div>
                        <?php if ($hasHead && !empty($dept['head_position'])): ?>
                            <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10px] font-bold text-slate-600 truncate max-w-[120px]">
                                <?php echo htmlspecialchars($dept['head_position']); ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Members Stack & Workload Badge -->
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs">
                        <!-- Avatar Stack -->
                        <div class="flex items-center">
                            <?php if ($mCount > 0): ?>
                                <div class="flex -space-x-2 overflow-hidden py-1">
                                    <?php 
                                    $shownMembers = array_slice($membersList, 0, 4);
                                    foreach ($shownMembers as $idx => $sm):
                                        $initials = strtoupper(substr($sm['first_name'], 0, 1) . substr($sm['last_name'], 0, 1));
                                    ?>
                                        <div class="inline-block h-7 w-7 rounded-full ring-2 ring-white bg-slate-200 text-slate-700 flex items-center justify-center font-black text-[10px] shadow-2xs" title="<?php echo htmlspecialchars($sm['first_name'] . ' ' . $sm['last_name'] . ' (' . ($sm['position'] ?? 'Member') . ')'); ?>">
                                            <?php echo $initials; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($mCount > 4): ?>
                                    <span class="ml-2 text-[11px] font-bold text-slate-400">+<?php echo ($mCount - 4); ?> more</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-slate-400 text-xs italic">No members assigned</span>
                            <?php endif; ?>
                        </div>

                        <!-- Member Count Pill -->
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold <?php echo $mCount > 0 ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-slate-100 text-slate-500'; ?>">
                            <svg class="w-3.5 h-3.5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                            <span><?php echo $mCount; ?> Member<?php echo $mCount !== 1 ? 's' : ''; ?></span>
                        </span>
                    </div>

                    <!-- Live Field Workload Tag -->
                    <?php if ($activeWorkload > 0): ?>
                        <div class="mt-3 py-1.5 px-3 rounded-xl bg-emerald-50/80 border border-emerald-200/80 flex items-center justify-between text-xs">
                            <span class="font-bold text-emerald-800 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                Live Field Assignments
                            </span>
                            <span class="font-mono font-black text-emerald-900 bg-white px-2 py-0.5 rounded-lg border border-emerald-200 shadow-2xs">
                                <?php echo $activeWorkload; ?> Active Jobs
                            </span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Card Bottom Actions -->
                <div class="mt-6 pt-4 border-t border-slate-100 flex items-center gap-2">
                    <button type="button" onclick="openManageModal(this)" class="flex-1 py-2.5 px-3 bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl transition-all shadow-xs flex items-center justify-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                        <span>Manage Roster</span>
                    </button>
                    
                    <button type="button" onclick="confirmDeleteDept(<?php echo $dept['id']; ?>, '<?php echo htmlspecialchars(addslashes($dept['name'])); ?>', <?php echo $mCount; ?>)" class="p-2.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-xl transition-colors border border-rose-200/60" title="Delete Department">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                    </button>
                </div>

            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-span-full py-16 text-center bg-white rounded-3xl border border-slate-200 border-dashed">
                <div class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                </div>
                <h3 class="font-extrabold text-slate-800 text-base">No departments found</h3>
                <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">Click &ldquo;+ New Department&rdquo; to create specialized divisions for your solar EPC crews.</p>
            </div>
        <?php endif; ?>

        <!-- Empty search results placeholder for grid -->
        <div id="noMatchGridMessage" class="hidden col-span-full py-16 text-center text-slate-400">
            <div class="flex flex-col items-center justify-center">
                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </div>
                <p class="font-bold text-slate-700 text-sm">No matching departments found</p>
                <p class="text-xs text-slate-400 mt-1">Try adjusting your search criteria or switching filter tabs.</p>
            </div>
        </div>
    </div>

    <!-- 4A-1. Departments Grid Pagination Bar -->
    <div id="deptGridPaginationBar" class="px-6 py-4 bg-white rounded-3xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4 mt-4">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="deptGridPagStart" class="font-bold text-slate-800">0</span> to <span id="deptGridPagEnd" class="font-bold text-slate-800">0</span> of <span id="deptGridPagTotal" class="font-bold text-slate-800">0</span> operating divisions
        </div>
        <div class="flex items-center gap-1">
            <button id="deptGridPagPrevBtn" onclick="changeDeptGridPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Prev
            </button>
            <div id="deptGridPagNumbers" class="flex gap-1"></div>
            <button id="deptGridPagNextBtn" onclick="changeDeptGridPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Next
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4B. TABLE VIEW (ALTERNATIVE VIEW)              -->
    <!-- ============================================== -->
    <div id="departmentsTableView" class="hidden bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden transition-all">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[850px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200 font-bold">
                        <th class="px-6 py-4">Department & Description</th>
                        <th class="px-6 py-4">Designated Lead</th>
                        <th class="px-6 py-4">Team Members</th>
                        <th class="px-6 py-4">Live Field Workload</th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="departmentsTableBody" class="text-sm divide-y divide-slate-100">
                    <?php if (!empty($departments)): ?>
                        <?php foreach($departments as $dept): 
                            $hasHead = !empty($dept['head_fname']);
                            $headFullName = $hasHead ? trim($dept['head_fname'] . ' ' . $dept['head_lname']) : 'Unassigned';
                            $membersList = $dept['members'];
                            $mCount = count($membersList);
                            $isField = $dept['is_field'];
                            $activeWorkload = $dept['active_workload'];

                            $memberNames = '';
                            foreach ($membersList as $mb) {
                                $memberNames .= ' ' . $mb['first_name'] . ' ' . $mb['last_name'] . ' ' . ($mb['position'] ?? '');
                            }
                            $searchData = strtolower($dept['name'] . ' ' . ($dept['description'] ?? '') . ' ' . $headFullName . ' ' . $memberNames);
                        ?>
                        <tr class="dept-row hover:bg-slate-50/70 transition-colors"
                            data-search="<?php echo htmlspecialchars($searchData); ?>"
                            data-category="<?php echo $isField ? 'field' : 'admin'; ?>"
                            data-dept='<?php echo htmlspecialchars(json_encode($dept), ENT_QUOTES, 'UTF-8'); ?>'>
                            
                            <!-- Department Name & Category -->
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl <?php echo $isField ? 'bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white' : 'bg-gradient-to-br from-indigo-500 to-purple-600 text-white'; ?> flex items-center justify-center font-black text-sm shrink-0 shadow-2xs">
                                        <?php if ($isField): ?>
                                            ⚡
                                        <?php else: ?>
                                            🏢
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="font-extrabold text-slate-900 text-sm flex items-center gap-2">
                                            <span><?php echo htmlspecialchars($dept['name']); ?></span>
                                            <?php if ($isField): ?>
                                                <span class="px-2 py-0.2 rounded-md bg-emerald-50 text-emerald-800 text-[10px] font-bold border border-emerald-200">Field Crew</span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-xs text-slate-400 mt-0.5 max-w-md line-clamp-1">
                                            <?php echo htmlspecialchars(!empty($dept['description']) ? $dept['description'] : 'No description provided.'); ?>
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <!-- Designated Lead -->
                            <td class="px-6 py-4">
                                <?php if ($hasHead): ?>
                                    <div class="flex items-center gap-2">
                                        <span class="text-amber-500 text-xs">👑</span>
                                        <div>
                                            <p class="font-extrabold text-slate-800 text-xs"><?php echo htmlspecialchars($headFullName); ?></p>
                                            <p class="text-[10px] text-slate-400"><?php echo htmlspecialchars($dept['head_position'] ?? 'Team Lead'); ?></p>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="text-slate-400 text-xs italic">No lead designated</span>
                                <?php endif; ?>
                            </td>

                            <!-- Members Stack & Count -->
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold <?php echo $mCount > 0 ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-slate-100 text-slate-500'; ?>">
                                        <?php echo $mCount; ?> Member<?php echo $mCount !== 1 ? 's' : ''; ?>
                                    </span>
                                    <?php if ($mCount > 0): ?>
                                        <div class="flex -space-x-1.5 overflow-hidden">
                                            <?php foreach (array_slice($membersList, 0, 3) as $mb): 
                                                $in = strtoupper(substr($mb['first_name'], 0, 1) . substr($mb['last_name'], 0, 1));
                                            ?>
                                                <div class="h-6 w-6 rounded-full bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-[9px] ring-2 ring-white" title="<?php echo htmlspecialchars($mb['first_name'] . ' ' . $mb['last_name']); ?>">
                                                    <?php echo $in; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Live Field Workload -->
                            <td class="px-6 py-4">
                                <?php if ($activeWorkload > 0): ?>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-black bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Active on <?php echo $activeWorkload; ?> Field Job<?php echo $activeWorkload > 1 ? 's' : ''; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-500">
                                        No active jobs
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" onclick="openManageModal(this)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-colors" title="Manage Department Members">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                                        <span>Roster</span>
                                    </button>
                                    
                                    <button type="button" onclick="openEditDeptModal(this)" class="p-1.5 rounded-xl bg-slate-100 hover:bg-blue-50 text-slate-500 hover:text-blue-600 transition-colors" title="Edit Department Details">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </button>

                                    <button type="button" onclick="confirmDeleteDept(<?php echo $dept['id']; ?>, '<?php echo htmlspecialchars(addslashes($dept['name'])); ?>', <?php echo $mCount; ?>)" class="p-1.5 rounded-xl bg-slate-100 hover:bg-rose-50 text-slate-400 hover:text-rose-600 transition-colors" title="Delete Department">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <tr id="noMatchTableRow" class="hidden">
                            <td colspan="5" class="px-6 py-12 text-center text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                    </div>
                                    <p class="font-bold text-slate-700 text-sm">No matching departments found</p>
                                    <p class="text-xs text-slate-400 mt-1">Try adjusting your search criteria or switching filter tabs.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 4B-1. Departments Table Pagination Bar -->
        <div id="deptTablePaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="deptTablePagStart" class="font-bold text-slate-800">0</span> to <span id="deptTablePagEnd" class="font-bold text-slate-800">0</span> of <span id="deptTablePagTotal" class="font-bold text-slate-800">0</span> departments
            </div>
            <div class="flex items-center gap-1">
                <button id="deptTablePagPrevBtn" onclick="changeDeptTablePage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="deptTablePagNumbers" class="flex gap-1"></div>
                <button id="deptTablePagNextBtn" onclick="changeDeptTablePage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Next
                </button>
            </div>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- MODAL 1: ADD DEPARTMENT                        -->
<!-- ============================================== -->
<div id="addDeptModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-300" id="addDeptContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div class="bg-gradient-to-r from-[#00c853] to-[#0091ea] px-6 py-5 flex justify-between items-center text-white shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center font-bold text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                </span>
                <div>
                    <h3 class="text-lg font-black text-white">Create New Department</h3>
                    <p class="text-white/80 text-xs">Establish a functional division for solar crew & staff.</p>
                </div>
            </div>
            <button onclick="closeAddDeptModal()" class="text-white/80 hover:text-white p-1.5 rounded-xl hover:bg-white/10 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <form method="POST" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="add_department">
            
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Department Name <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="addDeptNameInput" required placeholder="e.g. Solar Field Operations & EPC" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
            </div>

            <!-- Suggested Solar Department Chips -->
            <div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1.5">Common Solar Divisions:</span>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" onclick="setAddDeptSuggestion('Solar Field Operations & EPC')" class="px-2 py-0.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[10px] font-bold transition-colors">Solar Field Operations</button>
                    <button type="button" onclick="setAddDeptSuggestion('Electrical Engineering & Design')" class="px-2 py-0.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 text-[10px] font-bold transition-colors">Electrical Engineering</button>
                    <button type="button" onclick="setAddDeptSuggestion('Operations & Maintenance (O&M)')" class="px-2 py-0.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-[10px] font-bold transition-colors">O&M Operations</button>
                    <button type="button" onclick="setAddDeptSuggestion('Solar Solutions & Sales')" class="px-2 py-0.5 rounded-lg bg-purple-50 hover:bg-purple-100 text-purple-800 text-[10px] font-bold transition-colors">Solutions & Sales</button>
                    <button type="button" onclick="setAddDeptSuggestion('Procurement & Supply Chain')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors">Supply Chain</button>
                    <button type="button" onclick="setAddDeptSuggestion('Finance & Bookkeeping')" class="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold transition-colors">Finance</button>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Designated Department Head</label>
                <select name="head_user_id" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
                    <option value="">Select a Department Lead (Optional)...</option>
                    <?php foreach($allUsers as $u): ?>
                        <option value="<?php echo $u['id']; ?>">
                            <?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name'] . (!empty($u['position']) ? ' (' . $u['position'] . ')' : '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-[10px] text-slate-400 mt-1">If selected, this personnel will automatically be assigned as the team lead.</p>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Operational Description</label>
                <textarea name="description" rows="3" placeholder="Outline department scope, responsibilities, and solar EPC duties..." class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]"></textarea>
            </div>

            </div>

            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-2.5 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeAddDeptModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-bold text-white bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-xs shadow-md transition-all">
                    Create Department
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL 2: EDIT DEPARTMENT                       -->
<!-- ============================================== -->
<div id="editDeptModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-300" id="editDeptContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-lg font-black text-slate-800" id="editModalHeaderTitle">Edit Department</h3>
                <p class="text-xs text-slate-400 mt-0.5">Update title, operational scope, and designated leadership.</p>
            </div>
            <button onclick="closeEditDeptModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <form method="POST" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="edit_department">
            <input type="hidden" name="department_id" id="editDeptId" value="">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Department Name <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="editDeptName" required class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Designated Department Head</label>
                <select name="head_user_id" id="editDeptHead" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
                    <option value="">No Department Head Designated</option>
                    <?php foreach($allUsers as $u): ?>
                        <option value="<?php echo $u['id']; ?>">
                            <?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name'] . (!empty($u['position']) ? ' (' . $u['position'] . ')' : '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Operational Scope & Description</label>
                <textarea name="description" id="editDeptDesc" rows="3" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]"></textarea>
            </div>

            </div>

            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-2.5 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeEditDeptModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 rounded-xl font-bold text-white bg-slate-900 hover:bg-slate-800 text-xs shadow-md transition-all">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL 3: MANAGE ROSTER & ASSIGNMENTS           -->
<!-- ============================================== -->
<div id="manageModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-300" id="manageModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Top Bar -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-gradient-to-r from-slate-50 to-emerald-50/30 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-[#00c853] flex items-center justify-center font-black text-sm">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                </div>
                <div>
                    <h3 class="text-base font-black text-slate-900" id="modalDeptName">Department Name</h3>
                    <p class="text-xs text-slate-400" id="modalDeptDesc">Manage assigned crew and team members</p>
                </div>
            </div>
            <button onclick="closeManageModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Section 1: Quick Assign Available Member -->
        <div class="p-6 bg-slate-50/70 border-b border-slate-100 shrink-0" style="flex-shrink: 0;">
            <span class="text-xs font-black text-slate-800 uppercase tracking-wider block mb-2 flex items-center gap-1.5">
                <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" /></svg>
                Assign Available Personnel to this Department
            </span>
            <form method="POST" class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-center">
                <input type="hidden" name="action" value="assign_user">
                <input type="hidden" name="department_id" id="modalDeptId" value="">
                
                <div class="flex-1 relative">
                    <select name="user_id" id="modalUserSelect" required class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#00c853]">
                        <option value="">Select a team member to assign...</option>
                    </select>
                </div>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white font-extrabold text-xs rounded-xl shadow-xs transition-all flex items-center justify-center gap-1.5 shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                    <span>Assign Member</span>
                </button>
            </form>
        </div>

        <!-- Section 2: Current Department Roster -->
        <div class="p-6 flex-1 min-h-0 flex flex-col overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0;">
            <div class="flex items-center justify-between mb-3 shrink-0">
                <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                    <span>Current Department Roster</span>
                    <span id="modalMemberCountBadge" class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 text-[10px] font-black">0</span>
                </h4>
                <span class="text-[11px] text-slate-400">Click star 👑 to designate as Department Lead</span>
            </div>

            <div id="modalMembersList" class="space-y-2.5 flex-1 min-h-0 overflow-y-auto pr-1 custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <!-- Dynamically populated -->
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
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'success', title: 'Success!', text: '<?php echo addslashes($_SESSION['swal_success']); ?>', confirmButtonColor: '#00c853' });
            }
        });
    </script>
    <?php unset($_SESSION['swal_success']); ?>
<?php endif; ?>

<?php if(isset($_SESSION['swal_error'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof Swal !== 'undefined') {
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
    let activeDeptCategory = 'all';
    const allUsersData = <?php echo json_encode($allUsers); ?>;

    // --- VIEW SWITCHER (GRID VS TABLE) ---
    // --- DEPARTMENTS PAGINATION STATE ---
    let deptGridCurrentPage = 1;
    const deptGridPerPage = 8;
    let deptTableCurrentPage = 1;
    const deptTablePerPage = 10;

    function changeDeptGridPage(direction) {
        deptGridCurrentPage += direction;
        applyDeptFilters(false);
    }

    function changeDeptTablePage(direction) {
        deptTableCurrentPage += direction;
        applyDeptFilters(false);
    }

    function renderDeptPagination(containerId, currentPage, totalPages, viewType) {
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
            btn.className = `w-7 h-7 rounded-lg font-bold text-xs transition-colors ${
                i === currentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => {
                if (viewType === 'grid') {
                    deptGridCurrentPage = i;
                } else {
                    deptTableCurrentPage = i;
                }
                applyDeptFilters(false);
            };
            container.appendChild(btn);
        }
    }

    // --- VIEW SWITCHER (CARD GRID VS TABLE) ---
    function switchDeptView(mode) {
        const grid = document.getElementById('departmentsGridView');
        const table = document.getElementById('departmentsTableView');
        const gridPag = document.getElementById('deptGridPaginationBar');
        const btnG = document.getElementById('viewBtnGrid');
        const btnT = document.getElementById('viewBtnTable');

        if (mode === 'table') {
            grid.classList.add('hidden');
            if (gridPag) gridPag.classList.add('hidden');
            table.classList.remove('hidden');
            btnT.classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            btnT.classList.remove('text-slate-400');
            btnG.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            btnG.classList.add('text-slate-400');
        } else {
            table.classList.add('hidden');
            grid.classList.remove('hidden');
            grid.classList.add('grid');
            if (gridPag) gridPag.classList.remove('hidden');
            btnG.classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            btnG.classList.remove('text-slate-400');
            btnT.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            btnT.classList.add('text-slate-400');
        }
        localStorage.setItem('departments_view_mode', mode);
    }

    // Restore view mode from localStorage
    const savedViewMode = localStorage.getItem('departments_view_mode');
    if (savedViewMode === 'table') {
        switchDeptView('table');
    }

    // --- FILTER TABS ---
    function setDeptFilter(cat) {
        activeDeptCategory = cat;
        document.querySelectorAll('.dept-filter-tab').forEach(t => {
            t.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            t.classList.add('text-slate-500');
        });

        if (cat === 'all') {
            document.getElementById('tabFilterAll').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabFilterAll').classList.remove('text-slate-500');
        } else if (cat === 'field') {
            document.getElementById('tabFilterField').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabFilterField').classList.remove('text-slate-500');
        } else if (cat === 'admin') {
            document.getElementById('tabFilterAdmin').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabFilterAdmin').classList.remove('text-slate-500');
        }
        applyDeptFilters(true);
    }

    // --- REAL-TIME SEARCH & FILTERING WITH PAGINATION ---
    function applyDeptFilters(resetPages = true) {
        if (resetPages) {
            deptGridCurrentPage = 1;
            deptTableCurrentPage = 1;
        }

        const query = (document.getElementById('deptSearchInput')?.value || '').toLowerCase().trim();

        // 1. Filter Grid Cards
        const allCards = Array.from(document.querySelectorAll('.dept-card'));
        const matchingCards = allCards.filter(card => {
            const searchStr = card.getAttribute('data-search') || '';
            const cat = card.getAttribute('data-category') || '';
            const matchSearch = (query === '' || searchStr.includes(query));
            const matchCat = (activeDeptCategory === 'all' || cat === activeDeptCategory);
            return matchSearch && matchCat;
        });

        const totalGridItems = matchingCards.length;
        const totalGridPages = Math.ceil(totalGridItems / deptGridPerPage);
        if (deptGridCurrentPage > totalGridPages && totalGridPages > 0) deptGridCurrentPage = totalGridPages;
        if (deptGridCurrentPage < 1) deptGridCurrentPage = 1;

        const gridStart = (deptGridCurrentPage - 1) * deptGridPerPage;
        const gridEnd = Math.min(gridStart + deptGridPerPage, totalGridItems);

        allCards.forEach(c => c.style.display = 'none');
        matchingCards.slice(gridStart, gridEnd).forEach(c => c.style.display = '');

        const noMatchGrid = document.getElementById('noMatchGridMessage');
        if (noMatchGrid) {
            noMatchGrid.classList.toggle('hidden', totalGridItems > 0 || allCards.length === 0);
        }

        // Update Grid Pagination Controls
        const gridPagBar = document.getElementById('deptGridPaginationBar');
        if (gridPagBar) {
            gridPagBar.classList.toggle('hidden', totalGridItems === 0 || !gridPagBar.offsetParent);
            const startEl = document.getElementById('deptGridPagStart');
            const endEl = document.getElementById('deptGridPagEnd');
            const totalEl = document.getElementById('deptGridPagTotal');
            if (startEl) startEl.textContent = totalGridItems === 0 ? 0 : gridStart + 1;
            if (endEl) endEl.textContent = gridEnd;
            if (totalEl) totalEl.textContent = totalGridItems;

            const prevBtn = document.getElementById('deptGridPagPrevBtn');
            const nextBtn = document.getElementById('deptGridPagNextBtn');
            if (prevBtn) prevBtn.disabled = (deptGridCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (deptGridCurrentPage === totalGridPages || totalGridPages === 0);

            renderDeptPagination('deptGridPagNumbers', deptGridCurrentPage, totalGridPages, 'grid');
        }

        // 2. Filter Table Rows
        const allRows = Array.from(document.querySelectorAll('.dept-row'));
        const matchingRows = allRows.filter(row => {
            const searchStr = row.getAttribute('data-search') || '';
            const cat = row.getAttribute('data-category') || '';
            const matchSearch = (query === '' || searchStr.includes(query));
            const matchCat = (activeDeptCategory === 'all' || cat === activeDeptCategory);
            return matchSearch && matchCat;
        });

        const totalTableItems = matchingRows.length;
        const totalTablePages = Math.ceil(totalTableItems / deptTablePerPage);
        if (deptTableCurrentPage > totalTablePages && totalTablePages > 0) deptTableCurrentPage = totalTablePages;
        if (deptTableCurrentPage < 1) deptTableCurrentPage = 1;

        const tableStart = (deptTableCurrentPage - 1) * deptTablePerPage;
        const tableEnd = Math.min(tableStart + deptTablePerPage, totalTableItems);

        allRows.forEach(r => r.style.display = 'none');
        matchingRows.slice(tableStart, tableEnd).forEach(r => r.style.display = '');

        const noMatchRow = document.getElementById('noMatchTableRow');
        if (noMatchRow) {
            noMatchRow.classList.toggle('hidden', totalTableItems > 0 || allRows.length === 0);
        }

        // Update Table Pagination Controls
        const tablePagBar = document.getElementById('deptTablePaginationBar');
        if (tablePagBar) {
            tablePagBar.classList.toggle('hidden', totalTableItems === 0);
            const startEl = document.getElementById('deptTablePagStart');
            const endEl = document.getElementById('deptTablePagEnd');
            const totalEl = document.getElementById('deptTablePagTotal');
            if (startEl) startEl.textContent = totalTableItems === 0 ? 0 : tableStart + 1;
            if (endEl) endEl.textContent = tableEnd;
            if (totalEl) totalEl.textContent = totalTableItems;

            const prevBtn = document.getElementById('deptTablePagPrevBtn');
            const nextBtn = document.getElementById('deptTablePagNextBtn');
            if (prevBtn) prevBtn.disabled = (deptTableCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (deptTableCurrentPage === totalTablePages || totalTablePages === 0);

            renderDeptPagination('deptTablePagNumbers', deptTableCurrentPage, totalTablePages, 'table');
        }
    }

    document.getElementById('deptSearchInput')?.addEventListener('input', () => applyDeptFilters(true));
    document.addEventListener('DOMContentLoaded', () => applyDeptFilters(true));

    // --- MODAL 1: ADD DEPARTMENT ---
    function openAddDeptModal() {
        const modal = document.getElementById('addDeptModal');
        const content = document.getElementById('addDeptContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeAddDeptModal() {
        const modal = document.getElementById('addDeptModal');
        const content = document.getElementById('addDeptContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function setAddDeptSuggestion(name) {
        document.getElementById('addDeptNameInput').value = name;
    }

    // --- MODAL 2: EDIT DEPARTMENT ---
    function openEditDeptModal(btn) {
        const container = btn.closest('.dept-card') || btn.closest('.dept-row');
        if (!container) return;

        const dept = JSON.parse(container.getAttribute('data-dept') || '{}');
        document.getElementById('editDeptId').value = dept.id || '';
        document.getElementById('editDeptName').value = dept.name || '';
        document.getElementById('editDeptDesc').value = dept.description || '';
        document.getElementById('editDeptHead').value = dept.head_user_id || '';
        document.getElementById('editModalHeaderTitle').textContent = `Edit Department: ${dept.name || ''}`;

        const modal = document.getElementById('editDeptModal');
        const content = document.getElementById('editDeptContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeEditDeptModal() {
        const modal = document.getElementById('editDeptModal');
        const content = document.getElementById('editDeptContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    // --- MODAL 3: MANAGE ROSTER & MEMBERS ---
    let currentDeptData = null;

    function openManageModal(btn) {
        const container = btn.closest('.dept-card') || btn.closest('.dept-row');
        if (!container) return;

        const dept = JSON.parse(container.getAttribute('data-dept') || '{}');
        currentDeptData = dept;

        document.getElementById('modalDeptName').textContent = dept.name;
        document.getElementById('modalDeptDesc').textContent = dept.description || 'Specialized organizational division';
        document.getElementById('modalDeptId').value = dept.id;

        // 1. Populate the assign dropdown with users NOT in this department
        const select = document.getElementById('modalUserSelect');
        select.innerHTML = '<option value="">Select a team member to assign...</option>';
        
        allUsersData.forEach(user => {
            if (user.department_id != dept.id) {
                const opt = document.createElement('option');
                opt.value = user.id;
                const posStr = user.position ? ` (${user.position})` : '';
                const deptStr = user.department_id ? ' [In other dept]' : ' [Unassigned]';
                opt.textContent = `${user.first_name} ${user.last_name}${posStr}${deptStr}`;
                select.appendChild(opt);
            }
        });

        // 2. Populate Current Members
        const membersList = dept.members || [];
        const countBadge = document.getElementById('modalMemberCountBadge');
        countBadge.textContent = `${membersList.length} Personnel`;

        const listContainer = document.getElementById('modalMembersList');
        listContainer.innerHTML = '';

        if (membersList.length === 0) {
            listContainer.innerHTML = `
                <div class="p-8 text-center bg-slate-50 rounded-2xl border border-slate-100">
                    <p class="text-xs font-bold text-slate-500">No personnel currently assigned to this department.</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Use the dropdown above to assign certified technicians or staff.</p>
                </div>
            `;
        } else {
            membersList.forEach(m => {
                const isHead = (dept.head_user_id == m.id);
                const initials = ((m.first_name || 'A').charAt(0) + (m.last_name || 'N').charAt(0)).toUpperCase();
                const pos = m.position || 'Solar Team Member';
                const isTech = /tech|installer|engineer|electrician|surveyor|o&m|solar/i.test(pos);

                const item = document.createElement('div');
                item.className = 'flex items-center justify-between p-3.5 bg-slate-50 hover:bg-slate-100/80 rounded-2xl border border-slate-200/80 transition-colors';
                item.innerHTML = `
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl ${isHead ? 'bg-amber-100 text-amber-800' : (isTech ? 'bg-emerald-100 text-[#00c853]' : 'bg-blue-100 text-[#0091ea]')} flex items-center justify-center font-black text-xs shrink-0 shadow-2xs">
                            ${isHead ? '👑' : initials}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="font-bold text-slate-900 text-xs truncate">${m.first_name} ${m.last_name}</span>
                                ${isHead ? '<span class="px-1.5 py-0.2 rounded-md bg-amber-100 text-amber-800 text-[9px] font-black uppercase">Lead</span>' : ''}
                                ${isTech ? '<span class="text-emerald-600 text-[11px]" title="Field Technical Crew">⚡</span>' : ''}
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5 truncate">
                                ${pos} &bull; <span class="font-mono text-purple-600 font-semibold">@${m.username}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        ${!isHead ? `
                            <button type="button" onclick="setDepartmentHead(${dept.id}, ${m.id}, '${m.first_name} ${m.last_name}')" class="p-1.5 rounded-lg bg-white hover:bg-amber-50 text-slate-400 hover:text-amber-600 border border-slate-200 transition-colors" title="Make Department Lead">
                                <span class="text-xs">👑</span>
                            </button>
                        ` : ''}

                        <form method="POST" class="inline-block remove-member-form">
                            <input type="hidden" name="action" value="remove_user">
                            <input type="hidden" name="user_id" value="${m.id}">
                            <button type="button" onclick="confirmRemoveMember(this, '${m.first_name} ${m.last_name}', '${dept.name}')" class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200/60 transition-colors" title="Unassign from Department">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                            </button>
                        </form>
                    </div>
                `;
                listContainer.appendChild(item);
            });
        }

        const modal = document.getElementById('manageModal');
        const content = document.getElementById('manageModalContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeManageModal() {
        const modal = document.getElementById('manageModal');
        const content = document.getElementById('manageModalContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    // --- SET AS DEPARTMENT HEAD CONFIRMATION ---
    function setDepartmentHead(deptId, userId, userName) {
        const promptText = `Designate ${userName} as the Lead for this department?`;

        AnaneAlert.confirm({
            title: 'Designate Department Lead?',
            text: promptText,
            icon: 'info',
            confirmButtonColor: '#00c853',
            confirmButtonText: 'Yes, Designate Lead',
            onConfirm: () => submitSetHeadForm(deptId, userId)
        });
    }

    function submitSetHeadForm(deptId, userId) {
        const f = document.createElement('form');
        f.method = 'POST';
        f.innerHTML = `
            <input type="hidden" name="action" value="set_head">
            <input type="hidden" name="department_id" value="${deptId}">
            <input type="hidden" name="head_user_id" value="${userId}">
        `;
        document.body.appendChild(f);
        f.submit();
    }

    // --- REMOVE MEMBER CONFIRMATION ---
    function confirmRemoveMember(btn, userName, deptName) {
        const form = btn.closest('.remove-member-form');
        const warnText = `Unassign ${userName} from ${deptName}? They will be placed in the Unassigned personnel pool.`;

        AnaneAlert.confirm({
            title: 'Unassign Team Member?',
            text: warnText,
            icon: 'warning',
            isDestructive: true,
            confirmButtonText: 'Yes, Unassign',
            onConfirm: () => form.submit()
        });
    }

    // --- DELETE DEPARTMENT CONFIRMATION ---
    function confirmDeleteDept(deptId, deptName, memberCount) {
        const msg = memberCount > 0 
            ? `Are you sure you want to delete "${deptName}"? All ${memberCount} assigned member(s) will be safely unassigned to the Unassigned pool.`
            : `Are you sure you want to delete the department "${deptName}"? This action cannot be undone.`;

        AnaneAlert.confirmDelete(`Department "${deptName}"`, msg, () => {
            submitDeleteDeptForm(deptId);
        });
    }

    function submitDeleteDeptForm(deptId) {
        const f = document.createElement('form');
        f.method = 'POST';
        f.innerHTML = `
            <input type="hidden" name="action" value="delete_department">
            <input type="hidden" name="department_id" value="${deptId}">
        `;
        document.body.appendChild(f);
        f.submit();
    }
</script>

<?php require_once 'includes/footer.php'; ?>