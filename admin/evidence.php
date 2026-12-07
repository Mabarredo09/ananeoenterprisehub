<?php
// admin/evidence.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
$pageTitle = 'Field Evidence Trail | ANANEO';

// ==========================================
// 1. SELF-HEALING SCHEMA & ASSET REPOSITORY
// ==========================================
$conn->query("
    CREATE TABLE IF NOT EXISTS solar_field_evidence (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        project_code VARCHAR(50) NOT NULL,
        client_name VARCHAR(150) NULL,
        site_address TEXT NULL,
        milestone_category VARCHAR(100) NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT NULL,
        photo_url LONGTEXT NOT NULL,
        equipment_serial VARCHAR(100) NULL,
        gps_coordinates VARCHAR(100) NULL,
        taken_by_user_id INT NULL,
        taken_by_name VARCHAR(150) NULL,
        captured_at DATETIME NOT NULL,
        qa_status ENUM('Approved', 'Pending Review', 'Action Required') DEFAULT 'Pending Review',
        qa_notes TEXT NULL,
        qa_reviewed_by VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(project_id),
        INDEX(project_code),
        INDEX(milestone_category),
        INDEX(qa_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// Ensure upload & asset directories exist
$uploadDir = __DIR__ . '/../uploads/evidence';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}
$assetEvidenceDir = __DIR__ . '/../assets/images/evidence';
if (!is_dir($assetEvidenceDir)) {
    @mkdir($assetEvidenceDir, 0777, true);
}

// Clean up and permanently purge any legacy placeholder demonstration records
$conn->query("
    DELETE FROM solar_field_evidence 
    WHERE photo_url LIKE '%assets/images/evidence%' 
       OR photo_url LIKE '%unsplash%' 
       OR equipment_serial IN ('TW-580W-STR1-14', 'INV-DY-10K-PH-9821', 'BAT-ESS-10.24-0091', 'GND-TEST-QC-01')
");

// ==========================================
// 2. FORM SUBMISSION ACTIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // --- ADD EVIDENCE ---
    if ($_POST['action'] === 'add_evidence') {
        $project_id = (int)($_POST['project_id'] ?? 0);
        $milestone = trim($_POST['milestone_category'] ?? 'PV Modules & String Wiring');
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $serial = trim($_POST['equipment_serial'] ?? '');
        $gps = trim($_POST['gps_coordinates'] ?? '');
        $tech_user_id = !empty($_POST['taken_by_user_id']) ? (int)$_POST['taken_by_user_id'] : null;
        $qa_status = $_POST['qa_status'] ?? 'Pending Review';
        $qa_notes = trim($_POST['qa_notes'] ?? '');
        $captured_at = !empty($_POST['captured_at']) ? $_POST['captured_at'] : date('Y-m-d H:i:s');

        // Title Validation
        if (strlen($title) < 5) {
            $_SESSION['swal_error'] = "Evidence title must be at least 5 characters.";
            header("Location: evidence.php");
            exit;
        }
        $spamPattern = '/^(asd|asdf|asdasd|lkj|lkjlkj|qwe|qwerty|zxc|test|sample|dummy|foo|bar|temp|1234|[a-z])\s*$/i';
        if (preg_match($spamPattern, $title) || preg_match('/^(.)\1{3,}$/', $title)) {
            $_SESSION['swal_error'] = "Please provide a valid, descriptive installation title. Gibberish or test titles ('" . htmlspecialchars($title) . "') are not permitted.";
            header("Location: evidence.php");
            exit;
        }

        // Fetch project metadata
        $pRes = $conn->query("SELECT project_code, client_name, site_address FROM solar_projects WHERE id = {$project_id}");
        $projectRow = ($pRes && $pRes->num_rows > 0) ? $pRes->fetch_assoc() : null;

        if (!$projectRow) {
            $_SESSION['swal_error'] = "Please select a valid solar project.";
            header("Location: evidence.php");
            exit;
        }

        $project_code = $projectRow['project_code'];
        $client_name = $projectRow['client_name'];
        $site_address = $projectRow['site_address'];

        // Resolve technician name
        $taken_by_name = 'Field Crew Member';
        if ($tech_user_id) {
            $uRes = $conn->query("SELECT first_name, last_name FROM users WHERE id = {$tech_user_id}");
            if ($uRow = $uRes->fetch_assoc()) {
                $taken_by_name = trim($uRow['first_name'] . ' ' . $uRow['last_name']);
            }
        } elseif (!empty($_POST['taken_by_name'])) {
            $taken_by_name = trim($_POST['taken_by_name']);
        }

        // Handle Photo Upload
        $photo_url = '';
        if (isset($_FILES['evidence_photo']) && $_FILES['evidence_photo']['error'] === UPLOAD_ERR_OK) {
            $fileTmp = $_FILES['evidence_photo']['tmp_name'];
            $fileName = $_FILES['evidence_photo']['name'];
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

            if (in_array($ext, $allowedExts)) {
                $newFileName = 'EVD-' . date('Ymd-His') . '-' . rand(100, 999) . '.' . $ext;
                $targetUploadPath = $uploadDir . '/' . $newFileName;
                if (move_uploaded_file($fileTmp, $targetUploadPath)) {
                    $photo_url = 'uploads/evidence/' . $newFileName;
                }
            }
        }

        // Fallback photo if no file uploaded
        if (empty($photo_url)) {
            $photo_url = !empty($_POST['fallback_photo_url']) ? trim($_POST['fallback_photo_url']) : 'assets/images/evidence/solar_roof_panels.jpg';
        }

        $stmt = $conn->prepare("
            INSERT INTO solar_field_evidence 
            (project_id, project_code, client_name, site_address, milestone_category, title, description, photo_url, equipment_serial, gps_coordinates, taken_by_user_id, taken_by_name, captured_at, qa_status, qa_notes, qa_reviewed_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $reviewer = ($_SESSION['username'] ?? 'Admin');
        $stmt->bind_param(
            "isssssssssisssss",
            $project_id,
            $project_code,
            $client_name,
            $site_address,
            $milestone,
            $title,
            $description,
            $photo_url,
            $serial,
            $gps,
            $tech_user_id,
            $taken_by_name,
            $captured_at,
            $qa_status,
            $qa_notes,
            $reviewer
        );

        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "Field evidence for {$project_code} logged successfully!";
        } else {
            $_SESSION['swal_error'] = "Database error logging evidence: " . $stmt->error;
        }
        header("Location: evidence.php");
        exit;
    }

    // --- UPDATE QA STATUS ---
    if ($_POST['action'] === 'update_qa_status') {
        $id = (int)($_POST['evidence_id'] ?? 0);
        $newStatus = $_POST['qa_status'] ?? 'Approved';
        $notes = trim($_POST['qa_notes'] ?? '');
        $reviewer = $_SESSION['username'] ?? 'Admin';

        $stmt = $conn->prepare("UPDATE solar_field_evidence SET qa_status = ?, qa_notes = ?, qa_reviewed_by = ? WHERE id = ?");
        $stmt->bind_param("sssi", $newStatus, $notes, $reviewer, $id);
        
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "QA Status updated to '{$newStatus}' successfully.";
        } else {
            $_SESSION['swal_error'] = "Failed to update QA status.";
        }
        header("Location: evidence.php");
        exit;
    }

    // --- DELETE EVIDENCE ---
    if ($_POST['action'] === 'delete_evidence') {
        $id = (int)($_POST['evidence_id'] ?? 0);
        
        $evRes = $conn->query("SELECT photo_url FROM solar_field_evidence WHERE id = {$id}");
        if ($evRes && $row = $evRes->fetch_assoc()) {
            $pUrl = $row['photo_url'];
            if (strpos($pUrl, 'uploads/evidence/') !== false) {
                $filePath = __DIR__ . '/../' . $pUrl;
                if (file_exists($filePath)) @unlink($filePath);
            }
        }

        $stmt = $conn->prepare("DELETE FROM solar_field_evidence WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $_SESSION['swal_success'] = "Evidence record removed.";
        } else {
            $_SESSION['swal_error'] = "Failed to delete evidence.";
        }
        header("Location: evidence.php");
        exit;
    }
}

// ==========================================
// 3. FETCH EVIDENCE, PROJECTS & KPI STATS
// ==========================================
$evidenceQuery = "
    SELECT e.*, p.system_size_kwp, p.system_type 
    FROM solar_field_evidence e 
    LEFT JOIN solar_projects p ON e.project_id = p.id 
    ORDER BY e.captured_at DESC, e.id DESC
";
$evRes = $conn->query($evidenceQuery);
$evidenceList = [];
$totalEvidence = 0;
$approvedCount = 0;
$pendingCount = 0;
$actionReqCount = 0;
$activeProjectCodes = [];

if ($evRes) {
    while ($item = $evRes->fetch_assoc()) {
        $totalEvidence++;
        if ($item['qa_status'] === 'Approved') $approvedCount++;
        elseif ($item['qa_status'] === 'Action Required') $actionReqCount++;
        else $pendingCount++;

        $activeProjectCodes[$item['project_code']] = true;
        $evidenceList[] = $item;
    }
}

$qaComplianceRate = $totalEvidence > 0 ? round(($approvedCount / $totalEvidence) * 100, 1) : 100;
$projectsWithEvidenceCount = count($activeProjectCodes);

// Fetch active projects for dropdowns
$projectsDropdownRes = $conn->query("
    SELECT id, project_code, client_name, site_address, system_size_kwp, system_type 
    FROM solar_projects 
    ORDER BY project_code ASC
");
$allProjects = [];
if ($projectsDropdownRes) {
    while ($pr = $projectsDropdownRes->fetch_assoc()) {
        $allProjects[] = $pr;
    }
}

// Fetch technicians for picker
$techUsersRes = $conn->query("
    SELECT id, first_name, last_name, position 
    FROM users 
    WHERE status = 'active' 
    ORDER BY first_name ASC
");
$techniciansList = [];
if ($techUsersRes) {
    while ($tu = $techUsersRes->fetch_assoc()) {
        $techniciansList[] = $tu;
    }
}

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
                <a href="projects.php" class="hover:text-slate-600 transition-colors">Projects & Installs</a>
                <span>/</span>
                <span class="text-[#0091ea] font-black uppercase tracking-wider">Field Evidence Trail</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Field Evidence & Audit Trail</h1>
                <span class="px-2.5 py-0.5 rounded-xl bg-blue-50 text-[#0091ea] text-xs font-mono font-extrabold border border-blue-200">
                    <?php echo $totalEvidence; ?> Field Photos Logged
                </span>
            </div>
            <p class="text-slate-500 text-xs sm:text-sm mt-1 max-w-3xl">
                Cryptographically tracked visual verification logs, installation milestone photos, serial number tracking, and QA/QC certification for utility Net-Metering compliance (Meralco/DU) and client handovers.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Print / Export Dossier Button -->
            <button type="button" onclick="window.print()" class="px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs border border-slate-200 shadow-xs hover:shadow-sm transition-all flex items-center gap-2">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                <span>Print QA Dossier</span>
            </button>

            <!-- Upload New Evidence Button -->
            <button onclick="openUploadEvidenceModal()" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-white font-extrabold text-xs rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                <span>+ Upload Field Evidence</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. EXECUTIVE KPI CARDS (Ananeo Design Tokens)  -->
    <!-- ============================================== -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm bg-white rounded-2xl">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
            <!-- Card 1: Total Evidence Logged -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Field Records Logged</span>
                    <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($totalEvidence); ?> Photos &amp; Logs</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-blue-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#0091ea]"></span>
                        <span>Timestamped &amp; GPS tagged</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Total Projects</span>
                    <span class="font-mono font-bold text-slate-700"><?php echo count($allProjects); ?> active sites</span>
                </div>
            </div>

            <!-- Card 2: QA Compliance Pass Rate -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">QA Verification Rate</span>
                    <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo $qaComplianceRate; ?>% Approved</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-emerald-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span><?php echo $approvedCount; ?> of <?php echo $totalEvidence; ?> passed QA audits</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Under Review</span>
                    <span class="font-mono font-bold text-blue-700"><?php echo $pendingCount; ?> pending</span>
                </div>
            </div>

            <!-- Card 3: Active Project Trails -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Active Visual Trails</span>
                    <span class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($projectsWithEvidenceCount); ?> Solar Sites</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs text-purple-700 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                        <span>Active photo verification</span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Coverage</span>
                    <span class="font-mono font-bold text-purple-700">
                        <?php echo count($allProjects) > 0 ? round(($projectsWithEvidenceCount / count($allProjects)) * 100) : 0; ?>% sites logged
                    </span>
                </div>
            </div>

            <!-- Card 4: Action Required / Flagged Items -->
            <div class="p-5 flex flex-col justify-between group hover:bg-slate-50/60 transition-colors">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Action Required</span>
                    <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center font-bold text-xs shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                    </span>
                </div>
                <div>
                    <div class="text-2xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($actionReqCount); ?> Flagged Items</div>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs font-semibold <?php echo $actionReqCount > 0 ? 'text-rose-600 font-bold' : 'text-slate-500'; ?>">
                        <span class="w-1.5 h-1.5 rounded-full <?php echo $actionReqCount > 0 ? 'bg-rose-500 animate-pulse' : 'bg-slate-400'; ?>"></span>
                        <span><?php echo $actionReqCount > 0 ? 'Needs field rectification' : 'All audits compliant'; ?></span>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">Audit Status</span>
                    <span class="font-bold <?php echo $actionReqCount > 0 ? 'text-rose-600' : 'text-emerald-600'; ?>">
                        <?php echo $actionReqCount > 0 ? 'Action Needed' : 'Fully Compliant'; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. INTERACTIVE CONTROL & MULTI-FILTER TOOLBAR  -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs space-y-3.5">
        <!-- Top Row: Search Bar + Core Filters & View Mode -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <!-- Search Bar with guaranteed width & clean icon -->
            <div class="relative flex-1 min-w-[240px] max-w-xl">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                <input type="text" id="evidenceSearchInput" placeholder="Search project #, client, serial, milestone, technician..." class="w-full pl-9 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea] transition-all">
            </div>

            <!-- Controls: Project Select, QA Status, Sort Dropdown & View Mode -->
            <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                <!-- Project Filter Dropdown -->
                <select id="projectFilterSelect" onchange="applyEvidenceFilters()" class="px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea] max-w-[210px] truncate cursor-pointer">
                    <option value="all">🏢 All Solar Projects</option>
                    <?php 
                    $reqPjCode = trim($_GET['project_code'] ?? '');
                    foreach($allProjects as $pj): 
                        $isSel = ($reqPjCode === $pj['project_code']) ? 'selected' : '';
                    ?>
                        <option value="<?php echo htmlspecialchars($pj['project_code']); ?>" <?php echo $isSel; ?>>
                            <?php echo htmlspecialchars($pj['project_code'] . ' - ' . $pj['client_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- QA Status Filter Dropdown -->
                <select id="qaStatusFilter" onchange="applyEvidenceFilters()" class="px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea] cursor-pointer">
                    <option value="all">All QA Statuses</option>
                    <option value="Approved">✓ QA Approved</option>
                    <option value="Pending Review">⏳ Pending Review</option>
                    <option value="Action Required">⚠ Action Required</option>
                </select>

                <!-- Sort Select Dropdown -->
                <select id="evidenceSortSelect" onchange="onSortDropdownChange()" class="px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea] cursor-pointer">
                    <option value="date_desc">📅 Date: Newest First</option>
                    <option value="date_asc">📅 Date: Oldest First</option>
                    <option value="project_asc">🏢 Project: A to Z</option>
                    <option value="project_desc">🏢 Project: Z to A</option>
                    <option value="client_asc">👤 Client: A to Z</option>
                    <option value="client_desc">👤 Client: Z to A</option>
                    <option value="title_asc">🏷️ Title: A to Z</option>
                    <option value="title_desc">🏷️ Title: Z to A</option>
                    <option value="status_approved">✓ Status: Approved First</option>
                    <option value="status_action">⚠ Status: Action Required First</option>
                </select>

                <!-- Dual View Mode Toggle -->
                <div class="inline-flex p-1 bg-slate-100 rounded-xl text-slate-600 border border-slate-200/50 shrink-0">
                    <button type="button" onclick="switchEvidenceView('grid')" id="viewBtnGrid" class="p-1.5 rounded-lg bg-white text-slate-900 shadow-2xs transition-all" title="Photo Gallery View">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>
                    </button>
                    <button type="button" onclick="switchEvidenceView('table')" id="viewBtnTable" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-800 transition-all" title="Audit Table View">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Bottom Row: Milestone Stage Filter Strip (Dedicated, clean horizontal layout) -->
        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2.5">
            <div class="inline-flex items-center gap-2 overflow-x-auto custom-scrollbar max-w-full">
                <span class="text-slate-400 font-extrabold uppercase text-[10px] tracking-wider mr-0.5 shrink-0">Milestone:</span>
                <div class="inline-flex p-1 bg-slate-100 rounded-xl text-xs font-bold text-slate-600 shrink-0">
                    <button type="button" onclick="setMilestoneFilter('all')" id="tabMilestoneAll" class="milestone-tab px-3 py-1.5 rounded-lg bg-white text-slate-900 shadow-2xs transition-all shrink-0">
                        All Stages
                    </button>
                    <button type="button" onclick="setMilestoneFilter('pv')" id="tabMilestonePV" class="milestone-tab px-2.5 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all shrink-0">
                        PV Panels
                    </button>
                    <button type="button" onclick="setMilestoneFilter('inverter')" id="tabMilestoneInv" class="milestone-tab px-2.5 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all shrink-0">
                        Inverter/BOS
                    </button>
                    <button type="button" onclick="setMilestoneFilter('battery')" id="tabMilestoneBat" class="milestone-tab px-2.5 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all shrink-0">
                        ESS Battery
                    </button>
                    <button type="button" onclick="setMilestoneFilter('grounding')" id="tabMilestoneGnd" class="milestone-tab px-2.5 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all shrink-0">
                        Grounding/QA
                    </button>
                </div>
            </div>

            <!-- Active Filter Reset & Count Indicator -->
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 shrink-0 ml-auto">
                <span id="evidenceActiveCount" class="font-bold text-slate-800">Showing records</span>
                <span class="text-slate-300">|</span>
                <button type="button" onclick="resetEvidenceFilters()" class="text-xs text-[#0091ea] hover:underline font-bold transition-colors">Reset All</button>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4A. VISUAL GALLERY GRID VIEW (DEFAULT)         -->
    <!-- ============================================== -->
    <div id="evidenceGridView" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
        <?php if (!empty($evidenceList)): ?>
            <?php foreach($evidenceList as $ev): 
                $searchStr = strtolower($ev['project_code'] . ' ' . $ev['client_name'] . ' ' . $ev['title'] . ' ' . ($ev['description'] ?? '') . ' ' . ($ev['equipment_serial'] ?? '') . ' ' . ($ev['taken_by_name'] ?? '') . ' ' . $ev['milestone_category']);
                
                // Classify milestone tag
                $mLower = strtolower($ev['milestone_category']);
                $mCat = 'other';
                if (strpos($mLower, 'pv') !== false || strpos($mLower, 'panel') !== false || strpos($mLower, 'roof') !== false || strpos($mLower, 'racking') !== false) $mCat = 'pv';
                elseif (strpos($mLower, 'inverter') !== false || strpos($mLower, 'bos') !== false) $mCat = 'inverter';
                elseif (strpos($mLower, 'battery') !== false || strpos($mLower, 'storage') !== false || strpos($mLower, 'ess') !== false) $mCat = 'battery';
                elseif (strpos($mLower, 'ground') !== false || strpos($mLower, 'megger') !== false || strpos($mLower, 'qa') !== false || strpos($mLower, 'testing') !== false || strpos($mLower, 'commission') !== false) $mCat = 'grounding';

                $qaStatus = $ev['qa_status'];
                $qaBadgeClass = 'craft-badge-neutral';
                if ($qaStatus === 'Approved') $qaBadgeClass = 'craft-badge-emerald';
                elseif ($qaStatus === 'Action Required') $qaBadgeClass = 'craft-badge-rose';
                elseif ($qaStatus === 'Pending Review') $qaBadgeClass = 'craft-badge-blue';
            ?>
            <div class="evidence-card layer-surface bg-white rounded-2xl border border-slate-200/90 shadow-soft-sm hover:shadow-soft-md transition-all flex flex-col justify-between overflow-hidden group"
                 data-search="<?php echo htmlspecialchars($searchStr); ?>"
                 data-project="<?php echo htmlspecialchars($ev['project_code']); ?>"
                 data-milestone="<?php echo $mCat; ?>"
                 data-status="<?php echo htmlspecialchars($qaStatus); ?>"
                 data-client="<?php echo htmlspecialchars(strtolower($ev['client_name'] ?? '')); ?>"
                 data-title="<?php echo htmlspecialchars(strtolower($ev['title'] ?? '')); ?>"
                 data-date="<?php echo !empty($ev['captured_at']) ? strtotime($ev['captured_at']) : 0; ?>"
                 data-milestone-name="<?php echo htmlspecialchars(strtolower($ev['milestone_category'] ?? '')); ?>"
                 data-serial="<?php echo htmlspecialchars(strtolower($ev['equipment_serial'] ?? '')); ?>"
                 data-evidence='<?php echo htmlspecialchars(json_encode($ev), ENT_QUOTES, 'UTF-8'); ?>'>
                
                <div>
                    <!-- Photo Card Container with Overlay (Anti-Blowout) -->
                    <div class="relative w-full h-48 sm:h-52 bg-slate-900 overflow-hidden shrink-0 cursor-pointer evidence-card-photo" onclick="openEvidenceDetail(this)">
                        <img src="../<?php echo htmlspecialchars($ev['photo_url']); ?>" alt="<?php echo htmlspecialchars($ev['title']); ?>" onerror="this.onerror=null;this.src='../assets/images/placeholder_evidence.svg';" class="w-full h-full object-cover object-center group-hover:scale-105 transition-transform duration-300">
                        
                        <!-- Top Floating Badges -->
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between gap-2 pointer-events-none">
                            <span class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider backdrop-blur-md bg-slate-900/85 text-white shadow-xs font-mono">
                                <?php echo htmlspecialchars($ev['project_code']); ?>
                            </span>

                            <span class="<?php echo $qaBadgeClass; ?> text-[10px] font-bold shadow-xs">
                                <?php if ($qaStatus === 'Approved'): ?>
                                    ✓ Approved
                                <?php elseif ($qaStatus === 'Action Required'): ?>
                                    ⚠ Flagged
                                <?php else: ?>
                                    ⏳ Pending
                                <?php endif; ?>
                            </span>
                        </div>

                        <!-- Bottom Zoom Prompt -->
                        <div class="absolute inset-0 bg-slate-950/20 group-hover:bg-slate-950/40 transition-colors flex items-center justify-center opacity-0 group-hover:opacity-100">
                            <span class="px-3 py-1.5 rounded-xl bg-white/95 backdrop-blur-xs text-slate-900 font-extrabold text-xs shadow-lg flex items-center gap-1.5 transform translate-y-2 group-hover:translate-y-0 transition-transform btn-press">
                                <svg class="w-3.5 h-3.5 text-blue-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                <span>Inspect Photo</span>
                            </span>
                        </div>
                    </div>

                    <!-- Card Body Content -->
                    <div class="p-4 space-y-3">
                        <!-- Milestone Badge & Category -->
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-bold text-[#0091ea] bg-blue-50 px-2 py-0.5 rounded-md truncate max-w-[190px]">
                                <?php echo htmlspecialchars($ev['milestone_category']); ?>
                            </span>
                            <span class="text-slate-400 font-medium text-[10px]">
                                <?php echo date('M j, Y', strtotime($ev['captured_at'])); ?>
                            </span>
                        </div>

                        <!-- Evidence Title -->
                        <h4 class="font-extrabold text-slate-900 text-xs line-clamp-1 group-hover:text-[#0091ea] transition-colors" title="<?php echo htmlspecialchars($ev['title']); ?>">
                            <?php echo htmlspecialchars($ev['title']); ?>
                        </h4>

                        <!-- Client & Site Info -->
                        <div class="text-[11px] text-slate-500 space-y-1">
                            <p class="font-bold text-slate-700 truncate"><?php echo htmlspecialchars($ev['client_name'] ?? 'Solar Client'); ?></p>
                            <?php if (!empty($ev['equipment_serial'])): ?>
                                <div class="flex items-center gap-1 text-[10px] font-mono text-purple-700 bg-purple-50 px-2 py-0.5 rounded-md border border-purple-100 truncate">
                                    <span class="font-bold">SN:</span>
                                    <span class="truncate"><?php echo htmlspecialchars($ev['equipment_serial']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Technical Remarks -->
                        <p class="text-[11px] text-slate-400 line-clamp-2 leading-relaxed min-h-[32px]">
                            <?php echo htmlspecialchars(!empty($ev['description']) ? $ev['description'] : 'No inspector notes logged.'); ?>
                        </p>
                    </div>
                </div>

                <!-- Card Footer Bar -->
                <div class="p-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="w-6 h-6 rounded-full bg-slate-200 text-slate-700 flex items-center justify-center font-black text-[10px] shrink-0">
                            <?php echo strtoupper(substr($ev['taken_by_name'] ?? 'T', 0, 1)); ?>
                        </div>
                        <span class="text-[11px] font-bold text-slate-600 truncate"><?php echo htmlspecialchars($ev['taken_by_name'] ?? 'Tech Crew'); ?></span>
                    </div>

                    <div class="flex items-center gap-1">
                        <button type="button" onclick="openEvidenceDetail(this)" class="p-1.5 rounded-lg bg-white hover:bg-slate-200 text-slate-600 border border-slate-200 transition-colors" title="View Detail Dossier">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        </button>
                        <button type="button" onclick="confirmDeleteEvidence(<?php echo $ev['id']; ?>, '<?php echo htmlspecialchars(addslashes($ev['title'])); ?>')" class="p-1.5 rounded-lg bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 border border-slate-200 transition-colors" title="Remove Evidence">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    </div>
                </div>

            </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Empty search results placeholder for Grid -->
        <div id="noMatchGridMessage" class="<?php echo empty($evidenceList) ? '' : 'hidden'; ?> col-span-full py-16 text-center text-slate-400 bg-white rounded-3xl border border-slate-200">
            <div class="flex flex-col items-center justify-center">
                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" /></svg>
                </div>
                <p id="noMatchGridTitle" class="font-bold text-slate-700 text-sm"><?php echo empty($evidenceList) ? 'No field evidence recorded yet' : 'No matching field evidence found'; ?></p>
                <p id="noMatchGridSub" class="text-xs text-slate-400 mt-1"><?php echo empty($evidenceList) ? 'Upload your first photo log or commissioning reading to start the quality assurance trail.' : 'Try adjusting your project selection, milestone tab, or search terms.'; ?></p>
            </div>
        </div>
    </div>

    <!-- 4A-1. Grid View Pagination Bar -->
    <div id="evidenceGridPaginationBar" class="px-6 py-4 bg-white rounded-3xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="gridPagStart" class="font-bold text-slate-800">0</span> to <span id="gridPagEnd" class="font-bold text-slate-800">0</span> of <span id="gridPagTotal" class="font-bold text-slate-800">0</span> photo logs
        </div>
        <div class="flex items-center gap-1">
            <button id="gridPagPrevBtn" onclick="changeEvidenceGridPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Prev
            </button>
            <div id="gridPagNumbers" class="flex gap-1"></div>
            <button id="gridPagNextBtn" onclick="changeEvidenceGridPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Next
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4B. AUDIT TABLE VIEW (ALTERNATIVE VIEW)        -->
    <!-- ============================================== -->
    <div id="evidenceTableView" class="hidden bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden transition-all">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[950px]">
                <thead>
                    <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200 font-bold select-none">
                        <th class="px-6 py-4">Evidence Photo</th>
                        <th class="px-6 py-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortByColumn('project')" title="Sort by Project">
                            <div class="inline-flex items-center gap-1.5">
                                <span>Project Reference</span>
                                <span id="sortIcon-project" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="px-6 py-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortByColumn('title')" title="Sort by Title">
                            <div class="inline-flex items-center gap-1.5">
                                <span>Milestone & Title</span>
                                <span id="sortIcon-title" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="px-6 py-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortByColumn('serial')" title="Sort by Equipment Serial">
                            <div class="inline-flex items-center gap-1.5">
                                <span>Equipment Serial</span>
                                <span id="sortIcon-serial" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="px-6 py-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortByColumn('date')" title="Sort by Date">
                            <div class="inline-flex items-center gap-1.5">
                                <span>Inspector / Date</span>
                                <span id="sortIcon-date" class="text-[11px] text-[#0091ea] font-black">▼</span>
                            </div>
                        </th>
                        <th class="px-6 py-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortByColumn('status')" title="Sort by QA Compliance">
                            <div class="inline-flex items-center gap-1.5">
                                <span>QA Compliance</span>
                                <span id="sortIcon-status" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="evidenceTableBody" class="text-sm divide-y divide-slate-100">
                    <?php if (!empty($evidenceList)): ?>
                        <?php foreach($evidenceList as $ev): 
                            $searchStr = strtolower($ev['project_code'] . ' ' . $ev['client_name'] . ' ' . $ev['title'] . ' ' . ($ev['description'] ?? '') . ' ' . ($ev['equipment_serial'] ?? '') . ' ' . ($ev['taken_by_name'] ?? '') . ' ' . $ev['milestone_category']);
                            $mLower = strtolower($ev['milestone_category']);
                            $mCat = 'other';
                            if (strpos($mLower, 'pv') !== false || strpos($mLower, 'panel') !== false || strpos($mLower, 'roof') !== false || strpos($mLower, 'racking') !== false) $mCat = 'pv';
                            elseif (strpos($mLower, 'inverter') !== false || strpos($mLower, 'bos') !== false) $mCat = 'inverter';
                            elseif (strpos($mLower, 'battery') !== false || strpos($mLower, 'storage') !== false || strpos($mLower, 'ess') !== false) $mCat = 'battery';
                            elseif (strpos($mLower, 'ground') !== false || strpos($mLower, 'megger') !== false || strpos($mLower, 'qa') !== false || strpos($mLower, 'testing') !== false || strpos($mLower, 'commission') !== false) $mCat = 'grounding';

                            $qaStatus = $ev['qa_status'];
                        ?>
                        <tr class="evidence-row hover:bg-slate-50/70 transition-colors"
                            data-search="<?php echo htmlspecialchars($searchStr); ?>"
                            data-project="<?php echo htmlspecialchars($ev['project_code']); ?>"
                            data-milestone="<?php echo $mCat; ?>"
                            data-status="<?php echo htmlspecialchars($qaStatus); ?>"
                            data-client="<?php echo htmlspecialchars(strtolower($ev['client_name'] ?? '')); ?>"
                            data-title="<?php echo htmlspecialchars(strtolower($ev['title'] ?? '')); ?>"
                            data-date="<?php echo !empty($ev['captured_at']) ? strtotime($ev['captured_at']) : 0; ?>"
                            data-milestone-name="<?php echo htmlspecialchars(strtolower($ev['milestone_category'] ?? '')); ?>"
                            data-serial="<?php echo htmlspecialchars(strtolower($ev['equipment_serial'] ?? '')); ?>"
                            data-evidence='<?php echo htmlspecialchars(json_encode($ev), ENT_QUOTES, 'UTF-8'); ?>'>
                            
                            <!-- Thumbnail -->
                            <td class="px-6 py-3">
                                <div class="w-16 h-12 rounded-xl bg-slate-900 overflow-hidden cursor-pointer shadow-2xs shrink-0" onclick="openEvidenceDetail(this)">
                                    <img src="../<?php echo htmlspecialchars($ev['photo_url']); ?>" alt="" onerror="this.onerror=null;this.src='../assets/images/placeholder_evidence.svg';" class="w-full h-full object-cover hover:scale-110 transition-transform">
                                </div>
                            </td>

                            <!-- Project Reference -->
                            <td class="px-6 py-4">
                                <span class="font-mono font-black text-[#0091ea] text-xs block"><?php echo htmlspecialchars($ev['project_code']); ?></span>
                                <span class="font-bold text-slate-800 text-xs truncate max-w-[170px] block"><?php echo htmlspecialchars($ev['client_name'] ?? ''); ?></span>
                            </td>

                            <!-- Milestone & Title -->
                            <td class="px-6 py-4">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 text-[10px] font-bold mb-1">
                                    <?php echo htmlspecialchars($ev['milestone_category']); ?>
                                </span>
                                <p class="font-bold text-slate-900 text-xs truncate max-w-xs"><?php echo htmlspecialchars($ev['title']); ?></p>
                            </td>

                            <!-- Equipment Serial -->
                            <td class="px-6 py-4">
                                <?php if (!empty($ev['equipment_serial'])): ?>
                                    <span class="font-mono text-purple-700 bg-purple-50 px-2 py-0.5 rounded-md text-xs font-bold border border-purple-100">
                                        <?php echo htmlspecialchars($ev['equipment_serial']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-400 text-xs italic">N/A</span>
                                <?php endif; ?>
                            </td>

                            <!-- Inspector / Date -->
                            <td class="px-6 py-4">
                                <p class="font-bold text-slate-800 text-xs"><?php echo htmlspecialchars($ev['taken_by_name'] ?? 'Tech'); ?></p>
                                <span class="text-[10px] text-slate-400"><?php echo date('M j, Y H:i', strtotime($ev['captured_at'])); ?></span>
                            </td>

                            <!-- QA Status -->
                            <td class="px-6 py-4">
                                <?php 
                                    $tbBadgeClass = match($qaStatus) {
                                        'Approved' => 'craft-badge-emerald',
                                        'Action Required' => 'craft-badge-rose',
                                        default => 'craft-badge-blue'
                                    };
                                ?>
                                <span class="<?php echo $tbBadgeClass; ?> text-xs font-bold inline-flex items-center gap-1.5">
                                    <?php if ($qaStatus === 'Approved'): ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                        Approved
                                    <?php elseif ($qaStatus === 'Action Required'): ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-600 animate-pulse"></span>
                                        Action Req.
                                    <?php else: ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                        Pending QA
                                    <?php endif; ?>
                                </span>
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" onclick="openEvidenceDetail(this)" class="h-8 px-2.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all inline-flex items-center gap-1 btn-press shadow-2xs" title="Inspect Evidence">
                                        <svg class="w-3.5 h-3.5 text-blue-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                        <span>Inspect</span>
                                    </button>
                                    <button type="button" onclick="confirmDeleteEvidence(<?php echo $ev['id']; ?>, '<?php echo htmlspecialchars(addslashes($ev['title'])); ?>')" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-rose-50 text-slate-400 hover:text-rose-600 flex items-center justify-center transition-all btn-press shadow-2xs" title="Delete">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <tr id="noMatchTableRow" class="<?php echo empty($evidenceList) ? '' : 'hidden'; ?>">
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center">
                                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                </div>
                                <p id="noMatchTableTitle" class="font-bold text-slate-700 text-sm"><?php echo empty($evidenceList) ? 'No field evidence recorded yet' : 'No matching field evidence found'; ?></p>
                                <p id="noMatchTableSub" class="text-xs text-slate-400 mt-1"><?php echo empty($evidenceList) ? 'Upload your first photo log or commissioning reading to start the quality assurance trail.' : 'Try adjusting your filters or project selection.'; ?></p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- 4B-1. Table View Pagination Bar -->
        <div id="evidenceTablePaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="tablePagStart" class="font-bold text-slate-800">0</span> to <span id="tablePagEnd" class="font-bold text-slate-800">0</span> of <span id="tablePagTotal" class="font-bold text-slate-800">0</span> evidence records
            </div>
            <div class="flex items-center gap-1">
                <button id="tablePagPrevBtn" onclick="changeEvidenceTablePage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="tablePagNumbers" class="flex gap-1"></div>
                <button id="tablePagNextBtn" onclick="changeEvidenceTablePage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Next
                </button>
            </div>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- MODAL 1: UPLOAD & LOG FIELD EVIDENCE           -->
<!-- ============================================== -->
<div id="uploadEvidenceModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="uploadModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div class="bg-gradient-to-r from-[#00c853] to-[#0091ea] px-6 py-5 flex justify-between items-center text-white shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center font-bold text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                </span>
                <div>
                    <h3 class="text-lg font-black text-white">Log Field Evidence</h3>
                    <p class="text-white/80 text-xs">Record site installation photos, test readings, and serial tracking.</p>
                </div>
            </div>
            <button onclick="closeUploadEvidenceModal()" class="text-white/80 hover:text-white p-1.5 rounded-xl hover:bg-white/10 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <form method="POST" id="uploadEvidenceForm" enctype="multipart/form-data" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="add_evidence">

            <!-- 1. Solar Project Selection (Searchable Combobox) -->
            <div class="relative" id="projectPickerContainer">
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-xs font-bold text-slate-700">Target Solar Project <span class="text-red-500">*</span></label>
                    <span id="projectPickerSelectedCount" class="text-[10px] text-slate-400 font-medium"><?php echo count($allProjects); ?> Projects Available</span>
                </div>
                
                <!-- Hidden Input for Form Submission & Validation -->
                <input type="hidden" name="project_id" id="uploadProjectSelect" required value="">

                <!-- Combobox Trigger Button -->
                <button type="button" id="projectPickerBtn" onclick="toggleProjectPicker()" class="w-full px-3.5 py-2.5 bg-slate-50 hover:bg-slate-100/80 border border-slate-200 rounded-xl text-left flex items-center justify-between gap-2 transition-all focus:ring-2 focus:ring-[#0091ea] outline-none">
                    <div id="projectPickerPlaceholder" class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                        <span>Select or search a solar project...</span>
                    </div>
                    <div id="projectPickerSelected" class="hidden flex-1 flex items-center justify-between gap-2 min-w-0">
                        <div class="flex items-center gap-2 min-w-0">
                            <span id="selectedProjCode" class="font-mono font-black text-xs px-2 py-0.5 rounded-md bg-slate-900 text-white shrink-0">PRJ-000</span>
                            <span id="selectedProjClient" class="font-bold text-slate-800 text-xs truncate">Client Name</span>
                            <span id="selectedProjSpecs" class="hidden sm:inline-block text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md border border-blue-100 truncate">12.5 kWp</span>
                        </div>
                        <span onclick="clearProjectPickerSelection(event)" class="text-slate-400 hover:text-rose-500 p-1 rounded-lg hover:bg-rose-50 transition-colors" title="Clear selection">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </span>
                    </div>
                    <svg id="projectPickerChevron" class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                </button>

                <!-- Floating Search & Dropdown Popover -->
                <div id="projectPickerDropdown" class="hidden absolute top-full left-0 right-0 mt-1.5 z-50 bg-white border border-slate-200 rounded-2xl shadow-2xl overflow-hidden backdrop-blur-md">
                    <!-- Live Search Box Inside Dropdown -->
                    <div class="p-2.5 border-b border-slate-100 bg-slate-50/80">
                        <div class="relative">
                            <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            <input type="text" id="projectPickerSearch" placeholder="Search project code, client, address, or kWp..." autocomplete="off" oninput="filterProjectPickerOptions(this.value)" class="w-full pl-8 pr-8 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <button type="button" id="projectPickerClearSearch" onclick="clearProjectPickerSearch()" class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Scrollable Project Options -->
                    <div id="projectPickerOptionsList" class="max-h-60 overflow-y-auto custom-scrollbar divide-y divide-slate-100/80 p-1">
                        <?php foreach($allProjects as $pj): 
                            $searchHaystack = strtolower($pj['project_code'] . ' ' . $pj['client_name'] . ' ' . ($pj['site_address'] ?? '') . ' ' . ($pj['system_size_kwp'] ?? '') . ' ' . ($pj['system_type'] ?? ''));
                        ?>
                        <div class="project-picker-option p-2.5 rounded-xl hover:bg-blue-50/80 cursor-pointer transition-colors flex items-center justify-between gap-3 group"
                             data-id="<?php echo $pj['id']; ?>"
                             data-code="<?php echo htmlspecialchars($pj['project_code']); ?>"
                             data-client="<?php echo htmlspecialchars($pj['client_name']); ?>"
                             data-specs="<?php echo htmlspecialchars($pj['system_size_kwp'] . ' kWp ' . $pj['system_type']); ?>"
                             data-address="<?php echo htmlspecialchars($pj['site_address'] ?? ''); ?>"
                             data-search="<?php echo htmlspecialchars($searchHaystack); ?>"
                             onclick="selectProjectPickerOption(this)">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="px-2 py-0.5 rounded-md bg-slate-900 text-white font-mono font-bold text-[10px] group-hover:bg-[#0091ea] transition-colors">
                                        <?php echo htmlspecialchars($pj['project_code']); ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 text-[10px] font-bold border border-blue-100">
                                        <?php echo htmlspecialchars($pj['system_size_kwp']); ?> kWp &bull; <?php echo htmlspecialchars($pj['system_type']); ?>
                                    </span>
                                </div>
                                <p class="text-xs font-bold text-slate-800 truncate"><?php echo htmlspecialchars($pj['client_name']); ?></p>
                                <?php if (!empty($pj['site_address'])): ?>
                                    <p class="text-[10px] text-slate-400 truncate mt-0.5"><?php echo htmlspecialchars($pj['site_address']); ?></p>
                                <?php endif; ?>
                            </div>
                            <span class="project-check-icon hidden text-[#0091ea] shrink-0 font-bold">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            </span>
                        </div>
                        <?php endforeach; ?>
                        
                        <!-- Empty Filter Result State -->
                        <div id="projectPickerNoResults" class="hidden p-6 text-center text-slate-400">
                            <svg class="w-6 h-6 mx-auto mb-1 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <p class="text-xs font-bold text-slate-600">No solar projects match your search</p>
                            <p class="text-[10px] text-slate-400 mt-0.5">Try searching by client name, project code, or kWp capacity.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Installation Milestone -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Installation Milestone <span class="text-red-500">*</span></label>
                    <select name="milestone_category" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <option value="Site Survey & Roof Framing">1. Site Survey & Roof Framing</option>
                        <option value="Mounting & Racking Flashing">2. Mounting & Racking Flashing</option>
                        <option value="PV Modules & String Wiring" selected>3. PV Modules & String Wiring</option>
                        <option value="Inverter Mounting & BOS">4. Inverter Mounting & BOS</option>
                        <option value="Battery Storage (ESS) Wiring">5. Battery Storage (ESS) Wiring</option>
                        <option value="Grounding & Megger Testing">6. Grounding & Megger Testing</option>
                        <option value="Commissioning & DU Net-Metering">7. Commissioning & DU Net-Metering</option>
                        <option value="Safety Decals & QA Sign-off">8. Safety Decals & QA Sign-off</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Equipment / Batch Serial #</label>
                    <input type="text" name="equipment_serial" placeholder="e.g. INV-DY-10K-9821" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                </div>
            </div>

            <!-- 3. Title & Description -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Evidence Title <span class="text-red-500">*</span></label>
                <input type="text" name="title" id="uploadTitleInput" required placeholder="e.g. String 1 & 2 Voc Open Circuit Voltage Verification" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Technical Observation / Inspection Notes</label>
                <textarea name="description" rows="2" placeholder="Record torque seal readings, voltage checks, breaker ratings, conduit sealing..." class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]"></textarea>
            </div>

            <!-- 4. Photo Upload Zone -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Upload Site Photo / Inspection Image <span class="text-red-500">*</span></label>
                <div class="border-2 border-dashed border-slate-300 rounded-2xl p-4 text-center hover:bg-slate-50 transition-colors relative">
                    <input type="file" name="evidence_photo" id="evidenceFileInput" accept="image/*" onchange="previewUploadPhoto(this)" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                    <div id="uploadPromptContainer">
                        <svg class="w-8 h-8 text-slate-400 mx-auto mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                        <p class="text-xs font-bold text-slate-700">Click to choose or drag & drop photo</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">JPG, PNG, WEBP high-resolution site photo</p>
                    </div>
                    <div id="uploadPreviewContainer" class="hidden">
                        <img id="uploadPreviewImg" src="" alt="Preview" class="max-h-48 mx-auto rounded-xl object-contain shadow-xs">
                        <p class="text-[11px] text-blue-600 font-bold mt-1" id="uploadFileName">image.jpg</p>
                    </div>
                </div>
            </div>

            <!-- 5. Field Technician & Date -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Inspected / Captured By</label>
                    <select name="taken_by_user_id" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <option value="">Select Technician...</option>
                        <?php foreach($techniciansList as $tu): ?>
                            <option value="<?php echo $tu['id']; ?>">
                                <?php echo htmlspecialchars($tu['first_name'] . ' ' . $tu['last_name'] . (!empty($tu['position']) ? ' (' . $tu['position'] . ')' : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">GPS Site Coordinates</label>
                    <div class="relative">
                        <input type="text" name="gps_coordinates" id="uploadGpsInput" placeholder="e.g. 14.5995° N, 121.0712° E" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <button type="button" onclick="getCurrentLocationGps()" class="absolute right-2 top-1/2 -translate-y-1/2 px-2 py-0.5 bg-blue-50 text-[#0091ea] text-[10px] font-bold rounded-md hover:bg-blue-100 transition-colors">GPS</button>
                    </div>
                </div>
            </div>

            <!-- 6. QA Initial Verdict -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">QA Inspection Verdict</label>
                    <select name="qa_status" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <option value="Approved" selected>Approved / QA Passed</option>
                        <option value="Pending Review">Pending Quality Review</option>
                        <option value="Action Required">Flagged (Action Required)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">QA Audit Notes</label>
                    <input type="text" name="qa_notes" placeholder="Inspection compliance comment..." class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                </div>
            </div>

            </div>

            <!-- Submit Buttons -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/80 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeUploadEvidenceModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs transition-all btn-press shadow-2xs">
                    Cancel
                </button>
                <button type="submit" id="submitUploadBtn" class="px-6 py-2.5 rounded-xl font-black text-white bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b548] hover:to-[#007bbd] text-xs shadow-md hover:shadow-lg transition-all btn-press inline-flex items-center gap-2">
                    <svg class="w-4 h-4 text-white/90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <span>Record Evidence Log</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL 2: HIGH-RES LIGHTBOX & DETAIL DOSSIER    -->
<!-- ============================================== -->
<div id="evidenceDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 backdrop-blur-md p-3 sm:p-4 md:p-6 opacity-0 transition-opacity duration-300 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-5xl max-h-[88vh] sm:max-h-[85vh] flex flex-col lg:flex-row min-h-0 overflow-hidden transform scale-95 transition-transform duration-200" id="detailModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0;">
        
        <!-- Left: Image Viewer with Full Zoom capability -->
        <div class="lg:w-3/5 bg-slate-950 relative flex items-center justify-center p-4 min-h-0 overflow-hidden shrink-0 lg:shrink">
            <img id="detailImg" src="" alt="Evidence Inspection" onerror="this.onerror=null;this.src='../assets/images/placeholder_evidence.svg';" class="max-h-[80vh] w-auto max-w-full object-contain rounded-xl shadow-2xl">
            
            <div class="absolute top-4 left-4 flex items-center gap-2">
                <span id="detailProjectBadge" class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-slate-900/90 text-white backdrop-blur-md border border-white/10 shadow-lg">PRJ-2026-001</span>
                <span id="detailMilestoneBadge" class="px-3 py-1 rounded-full text-xs font-bold bg-blue-600/90 text-white backdrop-blur-md shadow-lg">Milestone</span>
            </div>

            <a id="detailImgDownload" href="#" target="_blank" download class="absolute bottom-4 right-4 p-2 bg-white/20 hover:bg-white/30 text-white backdrop-blur-md rounded-xl transition-colors" title="Open Full Resolution">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
            </a>
        </div>

        <!-- Right: Technical Inspection Dossier & QA Review Controls -->
        <div class="lg:w-2/5 p-6 flex flex-col justify-between flex-1 min-h-0 overflow-y-auto custom-scrollbar bg-slate-50/50" style="min-height: 0; overflow-y: auto;">
            <div>
                <!-- Top Row: Title & Close -->
                <div class="flex items-start justify-between gap-3 mb-4">
                    <div>
                        <span class="text-[10px] font-black text-[#0091ea] uppercase tracking-wider block">Field Quality Audit Trail</span>
                        <h3 class="text-base font-black text-slate-900 mt-0.5 leading-snug" id="detailTitle">Inspection Title</h3>
                    </div>
                    <button onclick="closeEvidenceDetail()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-xl hover:bg-slate-200/60 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <!-- Client & Location Info -->
                <div class="bg-white p-3.5 rounded-2xl border border-slate-200/80 space-y-2 mb-4 shadow-2xs">
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Solar Client</span>
                        <p class="text-xs font-black text-slate-800" id="detailClient">Client Name</p>
                    </div>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Site Address / Location</span>
                        <p class="text-xs font-semibold text-slate-600 line-clamp-2" id="detailAddress">Greenmeadows Ave, Quezon City</p>
                    </div>
                    <div id="detailSerialWrapper" class="pt-2 border-t border-slate-100 flex items-center justify-between">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Equipment Serial:</span>
                        <span class="font-mono text-purple-700 bg-purple-50 hover:bg-purple-100 px-2.5 py-0.5 rounded-md text-xs font-bold border border-purple-200 cursor-pointer transition-colors flex items-center gap-1" onclick="copyEquipmentSerial()" title="Click to Copy Serial #" id="detailSerial">SN-0000</span>
                    </div>
                </div>

                <!-- Technical Notes -->
                <div class="mb-4">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Inspector Observations</span>
                    <div class="p-3 bg-white rounded-2xl border border-slate-200/80 text-xs text-slate-700 leading-relaxed max-h-32 overflow-y-auto" id="detailDesc">
                        Observations
                    </div>
                </div>

                <!-- Metadata Row -->
                <div class="grid grid-cols-2 gap-2 text-xs mb-4">
                    <div class="p-2.5 bg-white rounded-xl border border-slate-200/80">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Captured By</span>
                        <p class="font-bold text-slate-800 text-xs truncate" id="detailTech">Tech Name</p>
                    </div>
                    <div class="p-2.5 bg-white rounded-xl border border-slate-200/80">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Date & Time</span>
                        <p class="font-bold text-slate-800 text-xs truncate" id="detailTimestamp">Oct 23, 2026</p>
                    </div>
                </div>

                <!-- QA Status & Review Update Form -->
                <div class="p-4 bg-white rounded-2xl border border-slate-200/80 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-black text-slate-800 uppercase tracking-wider">QA Verification Verdict</span>
                        <span id="detailCurrentQaBadge" class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase">Approved</span>
                    </div>

                    <form method="POST" id="updateQaForm" class="space-y-3">
                        <input type="hidden" name="action" value="update_qa_status">
                        <input type="hidden" name="evidence_id" id="detailEvidenceId" value="">

                        <div>
                            <select name="qa_status" id="detailQaStatusSelect" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold outline-none focus:ring-2 focus:ring-[#0091ea]">
                                <option value="Approved">✓ Approve & Certify Evidence</option>
                                <option value="Pending Review">⏳ Mark as Pending Review</option>
                                <option value="Action Required">⚠ Flag for Field Rectification</option>
                            </select>
                        </div>

                        <div>
                            <input type="text" name="qa_notes" id="detailQaNotesInput" placeholder="Add QA verification notes..." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                        </div>

                        <button type="submit" class="w-full py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-black text-xs rounded-xl shadow-xs transition-all btn-press flex items-center justify-center gap-2">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            <span>Save QA Verdict</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Bottom Actions -->
            <div class="pt-4 mt-4 border-t border-slate-200 flex items-center justify-between">
                <button type="button" onclick="closeEvidenceDetail()" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-all btn-press">
                    Close
                </button>

                <form method="POST" id="detailDeleteForm">
                    <input type="hidden" name="action" value="delete_evidence">
                    <input type="hidden" name="evidence_id" id="detailDeleteEvidenceId" value="">
                    <button type="button" onclick="confirmDeleteFromDetail()" class="px-5 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-xs rounded-xl border border-rose-200 transition-all btn-press shadow-2xs inline-flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        <span>Delete Record</span>
                    </button>
                </form>
            </div>
        </div>

    </div>
</div>

<!-- ============================================== -->
<!-- JAVASCRIPT LOGIC                               -->
<!-- ============================================== -->
<script>
    // --- GLOBAL STATE & PAGINATION ---
    let activeMilestone = 'all';
    let currentDetailItem = null;
    let evidenceGridCurrentPage = 1;
    const evidenceGridPerPage = 12; // 12 cards per page (3x4 or 4x3)
    let evidenceTableCurrentPage = 1;
    const evidenceTablePerPage = 10; // 10 rows per page
    let currentSortKey = 'date';
    let currentSortDir = 'desc';

    // --- EVIDENCE SORT ENGINE ---
    function sortEvidenceElements(elements, sortKey, sortDir) {
        const statusRankAsc = { 'approved': 1, 'pending review': 2, 'action required': 3 };
        const statusRankDesc = { 'action required': 1, 'pending review': 2, 'approved': 3 };

        return elements.sort((a, b) => {
            if (sortKey === 'date') {
                const dA = parseInt(a.getAttribute('data-date') || '0', 10);
                const dB = parseInt(b.getAttribute('data-date') || '0', 10);
                return sortDir === 'asc' ? dA - dB : dB - dA;
            } else if (sortKey === 'status') {
                const sA = (a.getAttribute('data-status') || '').toLowerCase();
                const sB = (b.getAttribute('data-status') || '').toLowerCase();
                const ranks = (sortDir === 'desc') ? statusRankDesc : statusRankAsc;
                const rA = ranks[sA] || 99;
                const rB = ranks[sB] || 99;
                if (rA !== rB) return rA - rB;
                const dA = parseInt(a.getAttribute('data-date') || '0', 10);
                const dB = parseInt(b.getAttribute('data-date') || '0', 10);
                return dB - dA;
            }

            let valA = '';
            let valB = '';
            if (sortKey === 'project') {
                valA = (a.getAttribute('data-project') || '').toLowerCase();
                valB = (b.getAttribute('data-project') || '').toLowerCase();
            } else if (sortKey === 'client') {
                valA = (a.getAttribute('data-client') || '').toLowerCase();
                valB = (b.getAttribute('data-client') || '').toLowerCase();
            } else if (sortKey === 'title') {
                valA = (a.getAttribute('data-title') || '').toLowerCase();
                valB = (b.getAttribute('data-title') || '').toLowerCase();
            } else if (sortKey === 'serial') {
                valA = (a.getAttribute('data-serial') || '').toLowerCase();
                valB = (b.getAttribute('data-serial') || '').toLowerCase();
            } else if (sortKey === 'milestone') {
                valA = (a.getAttribute('data-milestone-name') || '').toLowerCase();
                valB = (b.getAttribute('data-milestone-name') || '').toLowerCase();
            } else {
                valA = (a.getAttribute('data-project') || '').toLowerCase();
                valB = (b.getAttribute('data-project') || '').toLowerCase();
            }

            const cmp = valA.localeCompare(valB);
            if (cmp !== 0) {
                return sortDir === 'asc' ? cmp : -cmp;
            }

            // Secondary sort: newest date first
            const dA = parseInt(a.getAttribute('data-date') || '0', 10);
            const dB = parseInt(b.getAttribute('data-date') || '0', 10);
            return dB - dA;
        });
    }

    function onSortDropdownChange() {
        const sel = document.getElementById('evidenceSortSelect');
        if (!sel) return;
        const val = sel.value;
        if (val === 'date_desc') { currentSortKey = 'date'; currentSortDir = 'desc'; }
        else if (val === 'date_asc') { currentSortKey = 'date'; currentSortDir = 'asc'; }
        else if (val === 'project_asc') { currentSortKey = 'project'; currentSortDir = 'asc'; }
        else if (val === 'project_desc') { currentSortKey = 'project'; currentSortDir = 'desc'; }
        else if (val === 'client_asc') { currentSortKey = 'client'; currentSortDir = 'asc'; }
        else if (val === 'client_desc') { currentSortKey = 'client'; currentSortDir = 'desc'; }
        else if (val === 'title_asc') { currentSortKey = 'title'; currentSortDir = 'asc'; }
        else if (val === 'title_desc') { currentSortKey = 'title'; currentSortDir = 'desc'; }
        else if (val === 'status_approved') { currentSortKey = 'status'; currentSortDir = 'asc'; }
        else if (val === 'status_action') { currentSortKey = 'status'; currentSortDir = 'desc'; }
        updateHeaderSortIcons();
        applyEvidenceFilters(true);
    }

    function sortByColumn(colKey) {
        if (currentSortKey === colKey) {
            currentSortDir = (currentSortDir === 'asc') ? 'desc' : 'asc';
        } else {
            currentSortKey = colKey;
            currentSortDir = (colKey === 'date' || colKey === 'status_action') ? 'desc' : 'asc';
        }

        const sel = document.getElementById('evidenceSortSelect');
        if (sel) {
            let optVal = `${currentSortKey}_${currentSortDir}`;
            if (currentSortKey === 'status') {
                optVal = (currentSortDir === 'asc') ? 'status_approved' : 'status_action';
            }
            for (let i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === optVal) {
                    sel.selectedIndex = i;
                    break;
                }
            }
        }

        updateHeaderSortIcons();
        applyEvidenceFilters(true);
    }

    function updateHeaderSortIcons() {
        const cols = ['project', 'title', 'serial', 'date', 'status'];
        cols.forEach(col => {
            const iconEl = document.getElementById(`sortIcon-${col}`);
            if (!iconEl) return;
            if (currentSortKey === col) {
                iconEl.textContent = (currentSortDir === 'asc') ? '▲' : '▼';
                iconEl.className = 'text-[11px] text-[#0091ea] font-black';
            } else {
                iconEl.textContent = '↕';
                iconEl.className = 'text-[11px] text-slate-400 font-bold';
            }
        });
    }

    function resetEvidenceFilters() {
        const sInput = document.getElementById('evidenceSearchInput');
        if (sInput) sInput.value = '';
        const pSel = document.getElementById('projectFilterSelect');
        if (pSel) pSel.value = 'all';
        const qSel = document.getElementById('qaStatusFilter');
        if (qSel) qSel.value = 'all';
        const sortSel = document.getElementById('evidenceSortSelect');
        if (sortSel) sortSel.value = 'date_desc';
        currentSortKey = 'date';
        currentSortDir = 'desc';
        updateHeaderSortIcons();
        setMilestoneFilter('all');
    }

    // --- VIEW SWITCHER (GRID VS TABLE) ---
    function switchEvidenceView(mode) {
        const grid = document.getElementById('evidenceGridView');
        const table = document.getElementById('evidenceTableView');
        const btnG = document.getElementById('viewBtnGrid');
        const btnT = document.getElementById('viewBtnTable');

        if (mode === 'table') {
            grid.classList.add('hidden');
            table.classList.remove('hidden');
            btnT.classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            btnT.classList.remove('text-slate-400');
            btnG.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            btnG.classList.add('text-slate-400');
        } else {
            table.classList.add('hidden');
            grid.classList.remove('hidden');
            grid.classList.add('grid');
            btnG.classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            btnG.classList.remove('text-slate-400');
            btnT.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            btnT.classList.add('text-slate-400');
        }
        localStorage.setItem('evidence_view_mode', mode);
    }

    // --- MILESTONE FILTER TABS ---
    function setMilestoneFilter(cat) {
        activeMilestone = cat;
        document.querySelectorAll('.milestone-tab').forEach(t => {
            t.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            t.classList.add('text-slate-500');
        });

        if (cat === 'all') {
            document.getElementById('tabMilestoneAll').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabMilestoneAll').classList.remove('text-slate-500');
        } else if (cat === 'pv') {
            document.getElementById('tabMilestonePV').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabMilestonePV').classList.remove('text-slate-500');
        } else if (cat === 'inverter') {
            document.getElementById('tabMilestoneInv').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabMilestoneInv').classList.remove('text-slate-500');
        } else if (cat === 'battery') {
            document.getElementById('tabMilestoneBat').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabMilestoneBat').classList.remove('text-slate-500');
        } else if (cat === 'grounding') {
            document.getElementById('tabMilestoneGnd').classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
            document.getElementById('tabMilestoneGnd').classList.remove('text-slate-500');
        }
        applyEvidenceFilters();
    }

    // --- PAGINATION STATE FOR EVIDENCE TRAIL ---
    function changeEvidenceGridPage(direction) {
        evidenceGridCurrentPage += direction;
        applyEvidenceFilters(false);
    }

    function changeEvidenceTablePage(direction) {
        evidenceTableCurrentPage += direction;
        applyEvidenceFilters(false);
    }

    function renderPaginationButtons(containerId, currentPage, totalPages, viewType) {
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
                    evidenceGridCurrentPage = i;
                } else {
                    evidenceTableCurrentPage = i;
                }
                applyEvidenceFilters(false);
            };
            container.appendChild(btn);
        }
    }

    // --- APPLY SEARCH AND MULTI-FILTERS WITH PAGINATION ---
    function applyEvidenceFilters(resetPages = true) {
        if (resetPages) {
            evidenceGridCurrentPage = 1;
            evidenceTableCurrentPage = 1;
        }

        const query = (document.getElementById('evidenceSearchInput')?.value || '').toLowerCase().trim();
        const selectedProject = (document.getElementById('projectFilterSelect')?.value || 'all');
        const selectedStatus = (document.getElementById('qaStatusFilter')?.value || 'all');

        // 1. Filter Grid Cards
        const gridContainer = document.getElementById('evidenceGridView');
        const allCards = Array.from(document.querySelectorAll('.evidence-card'));
        let matchingCards = allCards.filter(card => {
            const searchStr = card.getAttribute('data-search') || '';
            const pCode = card.getAttribute('data-project') || '';
            const mCat = card.getAttribute('data-milestone') || '';
            const qStatus = card.getAttribute('data-status') || '';

            const matchSearch = (query === '' || searchStr.includes(query));
            const matchProject = (selectedProject === 'all' || pCode === selectedProject);
            const matchMilestone = (activeMilestone === 'all' || mCat === activeMilestone);
            const matchStatus = (selectedStatus === 'all' || qStatus === selectedStatus);

            return matchSearch && matchProject && matchMilestone && matchStatus;
        });

        // Sort matching cards
        matchingCards = sortEvidenceElements(matchingCards, currentSortKey, currentSortDir);

        // Re-order in DOM so visual order strictly matches sort order
        if (gridContainer) {
            const noMatchGrid = document.getElementById('noMatchGridMessage');
            matchingCards.forEach(c => gridContainer.appendChild(c));
            if (noMatchGrid) gridContainer.appendChild(noMatchGrid);
        }

        const totalGridItems = matchingCards.length;
        const totalGridPages = Math.ceil(totalGridItems / evidenceGridPerPage);
        if (evidenceGridCurrentPage > totalGridPages && totalGridPages > 0) evidenceGridCurrentPage = totalGridPages;
        if (evidenceGridCurrentPage < 1) evidenceGridCurrentPage = 1;

        const gridStart = (evidenceGridCurrentPage - 1) * evidenceGridPerPage;
        const gridEnd = Math.min(gridStart + evidenceGridPerPage, totalGridItems);

        allCards.forEach(c => {
            c.style.setProperty('display', 'none', 'important');
            c.classList.add('hidden');
        });
        matchingCards.slice(gridStart, gridEnd).forEach(c => {
            c.style.removeProperty('display');
            c.classList.remove('hidden');
        });

        const noMatchGrid = document.getElementById('noMatchGridMessage');
        if (noMatchGrid) {
            const hasMatches = (totalGridItems > 0);
            noMatchGrid.classList.toggle('hidden', hasMatches);
            if (hasMatches) {
                noMatchGrid.style.setProperty('display', 'none', 'important');
            } else {
                noMatchGrid.style.removeProperty('display');
            }
            const titleEl = document.getElementById('noMatchGridTitle');
            const subEl = document.getElementById('noMatchGridSub');
            if (allCards.length === 0) {
                if (titleEl) titleEl.textContent = 'No field evidence recorded yet';
                if (subEl) subEl.textContent = 'Upload your first photo log or commissioning reading to start the quality assurance trail.';
            } else {
                if (titleEl) titleEl.textContent = 'No matching field evidence found';
                if (subEl) subEl.textContent = 'Try adjusting your project selection, milestone tab, or search terms.';
            }
        }

        // Update Grid Pagination Controls
        const gridPagBar = document.getElementById('evidenceGridPaginationBar');
        if (gridPagBar) {
            gridPagBar.classList.toggle('hidden', totalGridItems === 0);
            const startEl = document.getElementById('gridPagStart');
            const endEl = document.getElementById('gridPagEnd');
            const totalEl = document.getElementById('gridPagTotal');
            if (startEl) startEl.textContent = totalGridItems === 0 ? 0 : gridStart + 1;
            if (endEl) endEl.textContent = gridEnd;
            if (totalEl) totalEl.textContent = totalGridItems;
            
            const prevBtn = document.getElementById('gridPagPrevBtn');
            const nextBtn = document.getElementById('gridPagNextBtn');
            if (prevBtn) prevBtn.disabled = (evidenceGridCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (evidenceGridCurrentPage === totalGridPages || totalGridPages === 0);
            renderPaginationButtons('gridPagNumbers', evidenceGridCurrentPage, totalGridPages, 'grid');
        }

        // 2. Filter Table Rows
        const tableBody = document.getElementById('evidenceTableBody');
        const allRows = Array.from(document.querySelectorAll('.evidence-row'));
        let matchingRows = allRows.filter(row => {
            const searchStr = row.getAttribute('data-search') || '';
            const pCode = row.getAttribute('data-project') || '';
            const mCat = row.getAttribute('data-milestone') || '';
            const qStatus = row.getAttribute('data-status') || '';

            const matchSearch = (query === '' || searchStr.includes(query));
            const matchProject = (selectedProject === 'all' || pCode === selectedProject);
            const matchMilestone = (activeMilestone === 'all' || mCat === activeMilestone);
            const matchStatus = (selectedStatus === 'all' || qStatus === selectedStatus);

            return matchSearch && matchProject && matchMilestone && matchStatus;
        });

        // Sort matching rows
        matchingRows = sortEvidenceElements(matchingRows, currentSortKey, currentSortDir);

        // Re-order in DOM so visual order strictly matches sort order
        if (tableBody) {
            const noMatchRow = document.getElementById('noMatchTableRow');
            matchingRows.forEach(r => tableBody.appendChild(r));
            if (noMatchRow) tableBody.appendChild(noMatchRow);
        }

        const totalTableItems = matchingRows.length;
        const totalTablePages = Math.ceil(totalTableItems / evidenceTablePerPage);
        if (evidenceTableCurrentPage > totalTablePages && totalTablePages > 0) evidenceTableCurrentPage = totalTablePages;
        if (evidenceTableCurrentPage < 1) evidenceTableCurrentPage = 1;

        const tableStart = (evidenceTableCurrentPage - 1) * evidenceTablePerPage;
        const tableEnd = Math.min(tableStart + evidenceTablePerPage, totalTableItems);

        allRows.forEach(r => {
            r.style.setProperty('display', 'none', 'important');
            r.classList.add('hidden');
        });
        matchingRows.slice(tableStart, tableEnd).forEach(r => {
            r.style.removeProperty('display');
            r.classList.remove('hidden');
        });

        const noMatchRow = document.getElementById('noMatchTableRow');
        if (noMatchRow) {
            const hasMatches = (totalTableItems > 0);
            noMatchRow.classList.toggle('hidden', hasMatches);
            if (hasMatches) {
                noMatchRow.style.setProperty('display', 'none', 'important');
            } else {
                noMatchRow.style.removeProperty('display');
            }
            const titleEl = document.getElementById('noMatchTableTitle');
            const subEl = document.getElementById('noMatchTableSub');
            if (allRows.length === 0) {
                if (titleEl) titleEl.textContent = 'No field evidence recorded yet';
                if (subEl) subEl.textContent = 'Upload your first photo log or commissioning reading to start the quality assurance trail.';
            } else {
                if (titleEl) titleEl.textContent = 'No matching field evidence found';
                if (subEl) subEl.textContent = 'Try adjusting your filters or project selection.';
            }
        }

        // Update Table Pagination Controls
        const tablePagBar = document.getElementById('evidenceTablePaginationBar');
        if (tablePagBar) {
            tablePagBar.classList.toggle('hidden', totalTableItems === 0);
            const startEl = document.getElementById('tablePagStart');
            const endEl = document.getElementById('tablePagEnd');
            const totalEl = document.getElementById('tablePagTotal');
            if (startEl) startEl.textContent = totalTableItems === 0 ? 0 : tableStart + 1;
            if (endEl) endEl.textContent = tableEnd;
            if (totalEl) totalEl.textContent = totalTableItems;

            const prevBtn = document.getElementById('tablePagPrevBtn');
            const nextBtn = document.getElementById('tablePagNextBtn');
            if (prevBtn) prevBtn.disabled = (evidenceTableCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (evidenceTableCurrentPage === totalTablePages || totalTablePages === 0);
            renderPaginationButtons('tablePagNumbers', evidenceTableCurrentPage, totalTablePages, 'table');
        }

        // 3. Update Status Indicator in toolbar
        const countIndicator = document.getElementById('evidenceActiveCount');
        if (countIndicator) {
            if (totalGridItems === allCards.length) {
                countIndicator.textContent = `Showing all ${totalGridItems} photo logs`;
            } else {
                countIndicator.textContent = `Showing ${totalGridItems} of ${allCards.length} records`;
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const searchInput = document.getElementById('evidenceSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', () => applyEvidenceFilters(true));
        }

        // Restore view preference
        const savedEvView = localStorage.getItem('evidence_view_mode');
        if (savedEvView === 'table') {
            switchEvidenceView('table');
        }

        // URL project_code pre-filter
        const urlParams = new URLSearchParams(window.location.search);
        const reqPj = urlParams.get('project_code');
        if (reqPj) {
            const pjSel = document.getElementById('projectFilterSelect');
            if (pjSel) {
                pjSel.value = reqPj;
            }
        }

        updateHeaderSortIcons();
        applyEvidenceFilters();
    });

    // --- SEARCHABLE PROJECT COMBOBOX LOGIC ---
    function toggleProjectPicker() {
        const dd = document.getElementById('projectPickerDropdown');
        const chevron = document.getElementById('projectPickerChevron');
        if (!dd) return;
        const isClosed = dd.classList.contains('hidden');

        if (isClosed) {
            dd.classList.remove('hidden');
            if (chevron) chevron.classList.add('rotate-180');
            const searchInput = document.getElementById('projectPickerSearch');
            if (searchInput) setTimeout(() => searchInput.focus(), 50);
        } else {
            closeProjectPicker();
        }
    }

    function closeProjectPicker() {
        const dd = document.getElementById('projectPickerDropdown');
        const chevron = document.getElementById('projectPickerChevron');
        if (dd && !dd.classList.contains('hidden')) {
            dd.classList.add('hidden');
            if (chevron) chevron.classList.remove('rotate-180');
        }
    }

    function filterProjectPickerOptions(val) {
        const query = (val || '').toLowerCase().trim();
        const clearBtn = document.getElementById('projectPickerClearSearch');
        if (clearBtn) clearBtn.classList.toggle('hidden', query === '');

        let matchCount = 0;
        document.querySelectorAll('.project-picker-option').forEach(opt => {
            const text = opt.getAttribute('data-search') || '';
            const match = (query === '' || text.includes(query));
            opt.style.display = match ? '' : 'none';
            if (match) matchCount++;
        });

        const noRes = document.getElementById('projectPickerNoResults');
        if (noRes) noRes.classList.toggle('hidden', matchCount > 0);
    }

    function clearProjectPickerSearch() {
        const searchInput = document.getElementById('projectPickerSearch');
        if (searchInput) {
            searchInput.value = '';
            filterProjectPickerOptions('');
            searchInput.focus();
        }
    }

    function selectProjectPickerOption(el) {
        const id = el.getAttribute('data-id');
        const code = el.getAttribute('data-code');
        const client = el.getAttribute('data-client');
        const specs = el.getAttribute('data-specs');

        document.getElementById('uploadProjectSelect').value = id;
        document.getElementById('selectedProjCode').textContent = code;
        document.getElementById('selectedProjClient').textContent = client;
        document.getElementById('selectedProjSpecs').textContent = specs;

        document.getElementById('projectPickerPlaceholder').classList.add('hidden');
        document.getElementById('projectPickerSelected').classList.remove('hidden');

        // Update active checkmarks
        document.querySelectorAll('.project-picker-option').forEach(opt => {
            const icon = opt.querySelector('.project-check-icon');
            if (opt === el) {
                opt.classList.add('bg-blue-50/90', 'border', 'border-blue-200');
                if (icon) icon.classList.remove('hidden');
            } else {
                opt.classList.remove('bg-blue-50/90', 'border', 'border-blue-200');
                if (icon) icon.classList.add('hidden');
            }
        });

        closeProjectPicker();
    }

    function clearProjectPickerSelection(e) {
        if (e) e.stopPropagation();
        document.getElementById('uploadProjectSelect').value = '';
        document.getElementById('projectPickerSelected').classList.add('hidden');
        document.getElementById('projectPickerPlaceholder').classList.remove('hidden');

        document.querySelectorAll('.project-picker-option').forEach(opt => {
            opt.classList.remove('bg-blue-50/90', 'border', 'border-blue-200');
            const icon = opt.querySelector('.project-check-icon');
            if (icon) icon.classList.add('hidden');
        });
    }

    // Close Combobox on outside click or Esc
    document.addEventListener('click', function(e) {
        const container = document.getElementById('projectPickerContainer');
        if (container && !container.contains(e.target)) {
            closeProjectPicker();
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeProjectPicker();
        }
    });

    // --- MODAL 1: UPLOAD EVIDENCE ---
    function openUploadEvidenceModal() {
        const modal = document.getElementById('uploadEvidenceModal');
        const content = document.getElementById('uploadModalContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeUploadEvidenceModal() {
        const modal = document.getElementById('uploadEvidenceModal');
        const content = document.getElementById('uploadModalContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function previewUploadPhoto(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('uploadPreviewImg').src = e.target.result;
                document.getElementById('uploadFileName').textContent = input.files[0].name;
                document.getElementById('uploadPromptContainer').classList.add('hidden');
                document.getElementById('uploadPreviewContainer').classList.remove('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function getCurrentLocationGps() {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(pos => {
                const lat = pos.coords.latitude.toFixed(4);
                const lon = pos.coords.longitude.toFixed(4);
                document.getElementById('uploadGpsInput').value = `${lat}° N, ${lon}° E`;
            }, err => {
                document.getElementById('uploadGpsInput').value = "14.5995° N, 121.0712° E (GPS lock)";
            });
        }
    }

    // --- MODAL 2: DETAIL DOSSIER & LIGHTBOX ---
    function openEvidenceDetail(element) {
        const container = element.closest('.evidence-card') || element.closest('.evidence-row');
        if (!container) return;

        const ev = JSON.parse(container.getAttribute('data-evidence') || '{}');
        currentDetailItem = ev;

        const photoSrc = ev.photo_url ? ('../' + ev.photo_url) : '../assets/images/placeholder_evidence.svg';
        document.getElementById('detailImg').src = photoSrc;
        document.getElementById('detailImgDownload').href = photoSrc;
        document.getElementById('detailProjectBadge').textContent = ev.project_code || 'PRJ';
        document.getElementById('detailMilestoneBadge').textContent = ev.milestone_category || 'Milestone';
        document.getElementById('detailTitle').textContent = ev.title || 'Evidence Title';
        document.getElementById('detailClient').textContent = ev.client_name || 'Solar Client';
        document.getElementById('detailAddress').textContent = ev.site_address || 'No address logged';
        document.getElementById('detailDesc').textContent = ev.description || 'No detailed inspector notes.';
        document.getElementById('detailTech').textContent = ev.taken_by_name || 'Field Technician';
        document.getElementById('detailTimestamp').textContent = ev.captured_at ? new Date(ev.captured_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : 'N/A';

        // Serial Number
        const serWrap = document.getElementById('detailSerialWrapper');
        if (ev.equipment_serial) {
            serWrap.classList.remove('hidden');
            document.getElementById('detailSerial').textContent = ev.equipment_serial;
        } else {
            serWrap.classList.add('hidden');
        }

        // QA Status Elements
        const qaBadge = document.getElementById('detailCurrentQaBadge');
        qaBadge.textContent = ev.qa_status || 'Pending';
        if (ev.qa_status === 'Approved') qaBadge.className = 'craft-badge-emerald text-[10px] font-bold uppercase';
        else if (ev.qa_status === 'Action Required') qaBadge.className = 'craft-badge-rose text-[10px] font-bold uppercase';
        else qaBadge.className = 'craft-badge-blue text-[10px] font-bold uppercase';

        document.getElementById('detailEvidenceId').value = ev.id || '';
        document.getElementById('detailDeleteEvidenceId').value = ev.id || '';
        document.getElementById('detailQaStatusSelect').value = ev.qa_status || 'Approved';
        document.getElementById('detailQaNotesInput').value = ev.qa_notes || '';

        // Open Modal
        const modal = document.getElementById('evidenceDetailModal');
        const content = document.getElementById('detailModalContent');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            content.classList.remove('scale-95');
        }, 10);
    }

    function closeEvidenceDetail() {
        const modal = document.getElementById('evidenceDetailModal');
        const content = document.getElementById('detailModalContent');
        modal.classList.add('opacity-0');
        content.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    // --- CONFIRMATIONS ---
    function confirmDeleteEvidence(id, title) {
        const msg = `Are you sure you want to delete the evidence record "${title}"? This photo and inspection log will be permanently removed.`;

        AnaneAlert.confirmDelete('Evidence Record', msg, () => {
            submitDeleteEvidenceForm(id);
        });
    }

    function confirmDeleteFromDetail() {
        if (!currentDetailItem) return;
        confirmDeleteEvidence(currentDetailItem.id, currentDetailItem.title);
    }

    function submitDeleteEvidenceForm(id) {
        const f = document.createElement('form');
        f.method = 'POST';
        f.innerHTML = `
            <input type="hidden" name="action" value="delete_evidence">
            <input type="hidden" name="evidence_id" value="${id}">
        `;
        document.body.appendChild(f);
        f.submit();
    }

    // --- MODERN QA VERDICT CONFIRMATION ---
    const updateQaFormEl = document.getElementById('updateQaForm');
    if (updateQaFormEl) {
        updateQaFormEl.addEventListener('submit', function(e) {
            e.preventDefault();
            const newStatus = document.getElementById('detailQaStatusSelect').value;
            const title = (currentDetailItem && currentDetailItem.title) ? currentDetailItem.title : 'this record';
            const form = this;

            let confirmTitle = 'Update QA Verdict?';
            let confirmMsg = `Are you sure you want to mark "${title}" as "${newStatus}"?`;
            let isDanger = (newStatus === 'Action Required');
            let confirmColor = isDanger ? '#e11d48' : (newStatus === 'Approved' ? '#00c853' : '#0091ea');

            if (isDanger) {
                confirmTitle = 'Flag for Field Rectification?';
                confirmMsg = `This will flag "${title}". Site crew will be alerted that rectification is required before utility sign-off.`;
            } else if (newStatus === 'Approved') {
                confirmTitle = 'Approve & Certify Milestone?';
                confirmMsg = `Confirm this installation milestone conforms with Net-Metering and electrical standards.`;
            }

            AnaneAlert.confirm({
                title: confirmTitle,
                text: confirmMsg,
                icon: isDanger ? 'warning' : 'info',
                isDestructive: isDanger,
                confirmButtonColor: confirmColor,
                confirmButtonText: isDanger ? 'Yes, Flag Record' : 'Confirm Verdict',
                onConfirm: () => {
                    form.submit();
                }
            });
        });
    }

    // --- MODERN CLIENT-SIDE UPLOAD VALIDATION ---
    const uploadFormEl = document.getElementById('uploadEvidenceForm');
    if (uploadFormEl) {
        uploadFormEl.addEventListener('submit', function(e) {
            const pj = document.getElementById('uploadProjectSelect').value;
            const title = (document.getElementById('uploadTitleInput').value || '').trim();

            if (!pj) {
                e.preventDefault();
                Toast.fire({ icon: 'warning', title: 'Please select a Target Solar Project.' });
                document.getElementById('uploadProjectSelect').focus();
                return;
            }

            if (!title) {
                e.preventDefault();
                Toast.fire({ icon: 'warning', title: 'Please enter an Evidence Title.' });
                document.getElementById('uploadTitleInput').focus();
                return;
            }

            const btn = document.getElementById('submitUploadBtn');
            if (btn) {
                btn.innerHTML = 'Recording Evidence...';
                btn.disabled = true;
            }
        });
    }

    // --- COPY SERIAL HELPER ---
    function copyEquipmentSerial() {
        const sn = document.getElementById('detailSerial').textContent;
        if (sn && navigator.clipboard) {
            navigator.clipboard.writeText(sn).then(() => {
                Toast.fire({ icon: 'success', title: `Copied serial: ${sn}` });
            });
        }
    }
</script>

<!-- Clean Print Stylesheet for Compliance Dossier Handover -->
<style>
@media print {
    body { background: white !important; }
    aside, header, #sidebar, #mobile-menu-btn, .action-toolbar, #evidenceSearchInput, #projectFilterSelect, .milestone-tab, #qaStatusFilter, #viewBtnGrid, #viewBtnTable, button {
        display: none !important;
    }
    .evidence-card {
        page-break-inside: avoid !important;
        border: 1px solid #cbd5e1 !important;
        box-shadow: none !important;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
