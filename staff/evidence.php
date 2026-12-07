<?php
// staff/evidence.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$pageTitle = 'Field Evidence & QA Records';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Staff';

require_once __DIR__ . '/includes/assignment_helper.php';

// Upload directory
$uploadDir = __DIR__ . '/../uploads/evidence';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

// Handle Form Submission: Upload Evidence
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_evidence') {
    $project_id = (int)($_POST['project_id'] ?? 0);
    $milestone = trim($_POST['milestone_category'] ?? 'PV Modules & String Wiring');
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $serial = trim($_POST['equipment_serial'] ?? '');
    $gps = trim($_POST['gps_coordinates'] ?? '');
    $captured_at = !empty($_POST['captured_at']) ? $_POST['captured_at'] : date('Y-m-d H:i:s');

    // Title Validation: Ensure descriptive title and prevent spam/keyboard smashing
    if (strlen($title) < 5) {
        $_SESSION['swal_error'] = "Evidence title must be at least 5 characters describing the installation (e.g. 'String 1 DC Wiring').";
        header("Location: evidence.php");
        exit;
    }
    $spamPattern = '/^(asd|asdf|asdasd|lkj|lkjlkj|qwe|qwerty|zxc|test|sample|dummy|foo|bar|temp|1234|[a-z])\s*$/i';
    if (preg_match($spamPattern, $title) || preg_match('/^(.)\1{3,}$/', $title)) {
        $_SESSION['swal_error'] = "Please provide a valid, descriptive installation title. Gibberish or test titles ('" . htmlspecialchars($title) . "') are not permitted.";
        header("Location: evidence.php");
        exit;
    }

    // Fetch project info (must be an assigned site)
    $pRes = $conn->query("SELECT project_code, client_name, site_address, assigned_crew_json FROM solar_projects WHERE id = {$project_id}");
    $projectRow = ($pRes && $pRes->num_rows > 0) ? $pRes->fetch_assoc() : null;

    if (!$projectRow || !isUserAssignedToCrew($projectRow['assigned_crew_json'] ?? '', $userId, $username)) {
        $_SESSION['swal_error'] = "You are not assigned to this solar installation site.";
        header("Location: evidence.php");
        exit;
    }

    $project_code = $projectRow['project_code'];
    $client_name = $projectRow['client_name'];
    $site_address = $projectRow['site_address'];

    // Resolve technician name
    $uRes = $conn->query("SELECT first_name, last_name FROM users WHERE id = {$userId}");
    $taken_by_name = $username;
    if ($uRes && $uRow = $uRes->fetch_assoc()) {
        $fn = trim(($uRow['first_name'] ?? '') . ' ' . ($uRow['last_name'] ?? ''));
        if (!empty($fn)) $taken_by_name = $fn;
    }

    // Photo Upload & Verification
    $photo_url = '';
    if (!isset($_FILES['evidence_photo']) || $_FILES['evidence_photo']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['swal_error'] = "Please select a valid site photo of the solar installation.";
        header("Location: evidence.php");
        exit;
    }

    $fileTmp = $_FILES['evidence_photo']['tmp_name'];
    $fileName = $_FILES['evidence_photo']['name'];
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($ext, $allowedExts)) {
        $_SESSION['swal_error'] = "Invalid file type. Only JPG, PNG, and WEBP photos of solar equipment are accepted.";
        header("Location: evidence.php");
        exit;
    }

    // Image integrity & minimum resolution check
    $imgInfo = @getimagesize($fileTmp);
    if (!$imgInfo || $imgInfo[0] < 200 || $imgInfo[1] < 200) {
        $_SESSION['swal_error'] = "Uploaded file is not a valid image or resolution is too low (minimum 200x200 px).";
        header("Location: evidence.php");
        exit;
    }

    $newFileName = 'EVD-' . date('Ymd-His') . '-' . rand(100, 999) . '.' . $ext;
    $targetUploadPath = $uploadDir . '/' . $newFileName;
    if (move_uploaded_file($fileTmp, $targetUploadPath)) {
        $photo_url = 'uploads/evidence/' . $newFileName;
    } else {
        $_SESSION['swal_error'] = "Failed to save uploaded photo to storage.";
        header("Location: evidence.php");
        exit;
    }

    $qa_status = 'Pending Review';
    $stmt = $conn->prepare("
        INSERT INTO solar_field_evidence 
        (project_id, project_code, client_name, site_address, milestone_category, title, description, photo_url, equipment_serial, gps_coordinates, taken_by_user_id, taken_by_name, captured_at, qa_status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($stmt) {
        $stmt->bind_param(
            "isssssssssisss",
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
            $userId,
            $taken_by_name,
            $captured_at,
            $qa_status
        );
        $stmt->execute();
        $stmt->close();

        // Notify Admin of new field evidence submission
        $nStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (1, ?, ?, 'evidence_upload', 'evidence.php')");
        if ($nStmt) {
            $nTitle = "Field Evidence Submitted: {$project_code}";
            $nMsg = "{$taken_by_name} uploaded photo evidence for '{$title}' ({$milestone}). Ready for QA review.";
            $nStmt->bind_param("ss", $nTitle, $nMsg);
            $nStmt->execute();
            $nStmt->close();
        }

        $_SESSION['swal_success'] = "Field evidence for {$project_code} successfully logged and submitted for QA Review!";
    } else {
        $_SESSION['swal_error'] = "Database error logging evidence: " . $conn->error;
    }

    header("Location: evidence.php");
    exit;
}

// Prevent Staff Deletion/Retraction (Evidence records are permanent audit compliance trails)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_evidence') {
    $_SESSION['swal_error'] = "Permission denied: Field evidence records cannot be deleted or retracted by staff. Only QA Administrators can modify audit logs.";
    header("Location: evidence.php");
    exit;
}

// Fetch only projects assigned to this technician for picker & evidence filtering
$projectsRes = $conn->query("
    SELECT id, project_code, client_name, site_address, system_size_kwp, system_type, assigned_crew_json 
    FROM solar_projects 
    ORDER BY created_at DESC
");
$allProjects = [];
$myProjectIds = [];
if ($projectsRes) {
    while ($p = $projectsRes->fetch_assoc()) {
        if (isUserAssignedToCrew($p['assigned_crew_json'] ?? '', $userId, $username)) {
            $allProjects[] = $p;
            $myProjectIds[] = (int)$p['id'];
        }
    }
}

// Purge any legacy placeholder demonstration records
$conn->query("
    DELETE FROM solar_field_evidence 
    WHERE photo_url LIKE '%assets/images/evidence%' 
       OR photo_url LIKE '%unsplash%' 
       OR equipment_serial IN ('TW-580W-STR1-14', 'INV-DY-10K-PH-9821', 'BAT-ESS-10.24-0091', 'GND-TEST-QC-01')
");

// Fetch evidence records belonging to assigned projects OR taken by this technician
$evidenceList = [];
$myUploadsCount = 0;
$approvedCount = 0;
$pendingCount = 0;
$actionReqCount = 0;

$evWhere = "taken_by_user_id = {$userId} OR taken_by_name LIKE '%{$username}%'";
if (!empty($myProjectIds)) {
    $pIdList = implode(',', $myProjectIds);
    $evWhere .= " OR project_id IN ({$pIdList})";
}
$evidenceRes = $conn->query("SELECT * FROM solar_field_evidence WHERE {$evWhere} ORDER BY captured_at DESC");

if ($evidenceRes) {
    while ($ev = $evidenceRes->fetch_assoc()) {
        $evidenceList[] = $ev;
        if ($ev['taken_by_user_id'] == $userId || str_contains($ev['taken_by_name'] ?? '', $username)) {
            $myUploadsCount++;
        }
        if ($ev['qa_status'] === 'Approved') $approvedCount++;
        elseif ($ev['qa_status'] === 'Pending Review') $pendingCount++;
        elseif ($ev['qa_status'] === 'Action Required') $actionReqCount++;
    }
}

// Pre-selected project ID from query parameter if present (must be in assigned projects)
$rawPreselected = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
$preselectedProjectId = in_array($rawPreselected, $myProjectIds) ? $rawPreselected : 0;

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
                <span class="text-slate-600">Site Quality Assurance</span>
                <span>/</span>
                <span class="text-emerald-500 font-black uppercase tracking-wider">Field Evidence</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Field Evidence & Inspection QA</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-50 text-[#00c853] border border-emerald-200">
                    <?php echo count($evidenceList); ?> Logged
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Capture high-resolution site installation photos, torquing stamps, serial barcodes, and inverter commissioning readings.
            </p>
        </div>

        <!-- Log Evidence Trigger Button -->
        <button type="button" onclick="openUploadEvidenceModal()" class="self-start lg:self-auto px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black text-xs rounded-xl shadow-lg shadow-emerald-500/20 transition-all flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            <span>Log Field Evidence</span>
        </button>
    </div>

    <!-- ============================================== -->
    <!-- 2. QA METRICS STRIP                            -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Total Records</span>
            <span class="text-xl sm:text-2xl font-black text-slate-900 mt-0.5 block"><?php echo count($evidenceList); ?></span>
            <span class="text-[10px] text-slate-500 font-medium">All Project Uploads</span>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/50 border border-emerald-200/60 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-700 block">QA Approved</span>
            <span class="text-xl sm:text-2xl font-black text-emerald-900 mt-0.5 block"><?php echo $approvedCount; ?></span>
            <span class="text-[10px] text-emerald-600 font-medium">Verified by Engineering</span>
        </div>
        <div class="p-4 rounded-2xl bg-amber-50/50 border border-amber-200/60 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-amber-700 block">Pending Review</span>
            <span class="text-xl sm:text-2xl font-black text-amber-900 mt-0.5 block"><?php echo $pendingCount; ?></span>
            <span class="text-[10px] text-amber-600 font-medium">In QA Queue</span>
        </div>
        <div class="p-4 rounded-2xl bg-rose-50/50 border border-rose-200/60 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-rose-700 block">Action Required</span>
            <span class="text-xl sm:text-2xl font-black text-rose-900 mt-0.5 block"><?php echo $actionReqCount; ?></span>
            <span class="text-[10px] text-rose-600 font-medium">Needs Re-Inspection</span>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. FILTER TABS, MILESTONES & LIVE SEARCH       -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs space-y-3.5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            
            <!-- Scope Tabs -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 lg:pb-0 custom-scrollbar text-xs">
                <button onclick="setStaffEvidenceScope('all')" id="scope-all" class="scope-tab px-3 py-1.5 rounded-xl font-bold bg-slate-900 text-white shadow-xs shrink-0">
                    All Evidence (<?php echo count($evidenceList); ?>)
                </button>
                <button onclick="setStaffEvidenceScope('my')" id="scope-my" class="scope-tab px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">
                    My Uploads (<?php echo $myUploadsCount; ?>)
                </button>
                <button onclick="setStaffEvidenceScope('Approved')" id="scope-Approved" class="scope-tab px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">
                    Approved
                </button>
                <button onclick="setStaffEvidenceScope('Action Required')" id="scope-Action Required" class="scope-tab px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">
                    Action Required
                </button>
            </div>

            <!-- Search, Sort & View Mode Switcher -->
            <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                <div class="relative flex-1 min-w-[200px] sm:w-64">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" id="evidenceSearchInput" oninput="applyStaffEvidenceFilters()" placeholder="Search title, serial, client..." class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>

                <!-- Sort Select Dropdown -->
                <select id="staffEvidenceSortSelect" onchange="onStaffSortDropdownChange()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-[#0091ea] cursor-pointer">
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

                <div class="flex items-center p-1 bg-slate-100 rounded-xl border border-slate-200/80 shrink-0">
                    <button onclick="switchStaffEvidenceView('gallery')" id="viewGalleryBtn" class="p-1.5 rounded-lg bg-white text-[#0091ea] shadow-xs transition-all" title="Photo Gallery">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    </button>
                    <button onclick="switchStaffEvidenceView('table')" id="viewTableBtn" class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all" title="Table View">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                    </button>
                </div>
            </div>

        </div>

        <!-- Milestone Filter Bar -->
        <div class="pt-2 border-t border-slate-100 flex items-center gap-1.5 overflow-x-auto custom-scrollbar text-[11px]">
            <span class="text-slate-400 font-bold uppercase text-[9px] mr-1 shrink-0">Milestone:</span>
            <button onclick="setStaffEvidenceMilestone('all')" id="ms-all" class="ms-btn px-2.5 py-1 rounded-lg font-bold bg-slate-900 text-white shrink-0">All</button>
            <button onclick="setStaffEvidenceMilestone('Pre-Installation & Site Survey')" id="ms-Pre-Installation & Site Survey" class="ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">Site Survey</button>
            <button onclick="setStaffEvidenceMilestone('Structure & Racking Mounts')" id="ms-Structure & Racking Mounts" class="ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">Racking Mounts</button>
            <button onclick="setStaffEvidenceMilestone('PV Modules & String Wiring')" id="ms-PV Modules & String Wiring" class="ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">PV Panels & Strings</button>
            <button onclick="setStaffEvidenceMilestone('Inverter, BOS & Balance of System')" id="ms-Inverter, BOS & Balance of System" class="ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">Inverter & Electrical</button>
            <button onclick="setStaffEvidenceMilestone('Battery Storage (ESS) & Backup')" id="ms-Battery Storage (ESS) & Backup" class="ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">Battery Storage</button>
            <button onclick="setStaffEvidenceMilestone('Commissioning & Earth Resistance Test')" id="ms-Commissioning & Earth Resistance Test" class="ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0">Testing & Commissioning</button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4A. VISUAL PHOTO GALLERY VIEW                  -->
    <!-- ============================================== -->
    <div id="evidenceGalleryView" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4">
        <?php foreach ($evidenceList as $ev): 
            $status = $ev['qa_status'] ?? 'Pending Review';
            $badgeColor = ($status === 'Approved') ? 'bg-emerald-500 text-white' : (($status === 'Action Required') ? 'bg-rose-500 text-white' : 'bg-amber-400 text-slate-900');
            $isMy = ($ev['taken_by_user_id'] == $userId || str_contains($ev['taken_by_name'] ?? '', $username));
            
            $photoUrl = htmlspecialchars($ev['photo_url']);
            if (!str_starts_with($photoUrl, 'http') && !str_starts_with($photoUrl, '../') && !str_starts_with($photoUrl, '/')) {
                $photoUrl = '../' . $photoUrl;
            }

            $searchHaystack = strtolower($ev['project_code'] . ' ' . $ev['client_name'] . ' ' . $ev['title'] . ' ' . ($ev['description'] ?? '') . ' ' . ($ev['equipment_serial'] ?? '') . ' ' . $ev['milestone_category']);
        ?>
        <div class="evidence-card bg-white rounded-3xl border border-slate-200/90 overflow-hidden shadow-xs hover:shadow-lg transition-all flex flex-col justify-between group"
             data-id="<?php echo $ev['id']; ?>"
             data-project-id="<?php echo $ev['project_id']; ?>"
             data-my="<?php echo $isMy ? '1' : '0'; ?>"
             data-status="<?php echo htmlspecialchars($status); ?>"
             data-milestone="<?php echo htmlspecialchars($ev['milestone_category']); ?>"
             data-project="<?php echo htmlspecialchars($ev['project_code']); ?>"
             data-client="<?php echo htmlspecialchars(strtolower($ev['client_name'] ?? '')); ?>"
             data-title="<?php echo htmlspecialchars(strtolower($ev['title'] ?? '')); ?>"
             data-date="<?php echo !empty($ev['captured_at']) ? strtotime($ev['captured_at']) : 0; ?>"
             data-milestone-name="<?php echo htmlspecialchars(strtolower($ev['milestone_category'] ?? '')); ?>"
             data-serial="<?php echo htmlspecialchars(strtolower($ev['equipment_serial'] ?? '')); ?>"
             data-search="<?php echo htmlspecialchars($searchHaystack); ?>">
            
            <!-- Photo Top (Uniform Fixed Height & Object Cover - Never Distorts) -->
            <div class="relative w-full h-48 sm:h-52 bg-slate-900 overflow-hidden shrink-0 cursor-pointer evidence-card-photo" onclick="openPhotoModal(<?php echo htmlspecialchars(json_encode($ev)); ?>)">
                <img src="<?php echo $photoUrl; ?>" alt="Site photo" onerror="this.onerror=null;this.src='../assets/images/placeholder_evidence.svg';" class="w-full h-full object-cover object-center group-hover:scale-105 transition-transform duration-300">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-900/85 via-transparent to-transparent pointer-events-none"></div>
                
                <!-- Status Badge -->
                <span class="absolute top-3 left-3 px-2 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider <?php echo $badgeColor; ?> shadow-xs pointer-events-none">
                    <?php echo htmlspecialchars($status); ?>
                </span>

                <!-- Project Code & Date Pill -->
                <div class="absolute bottom-2.5 left-3 right-3 flex items-center justify-between text-white pointer-events-none">
                    <span class="font-mono font-bold text-xs bg-slate-900/85 px-2 py-0.5 rounded-md backdrop-blur-xs">
                        <?php echo htmlspecialchars($ev['project_code']); ?>
                    </span>
                    <span class="text-[10px] text-slate-300 font-medium">
                        <?php echo date('M d, Y', strtotime($ev['captured_at'])); ?>
                    </span>
                </div>
            </div>

            <!-- Card Body (Uniform Spacing & Height Alignment) -->
            <div class="p-4 flex-1 flex flex-col justify-between space-y-2 min-h-[135px]">
                <div>
                    <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold border border-blue-100 line-clamp-1 inline-block">
                        <?php echo htmlspecialchars($ev['milestone_category']); ?>
                    </span>
                    <h4 class="font-black text-slate-900 text-xs mt-1.5 line-clamp-1" title="<?php echo htmlspecialchars($ev['title']); ?>">
                        <?php echo htmlspecialchars($ev['title']); ?>
                    </h4>
                    <p class="text-[11px] text-slate-500 line-clamp-2 mt-0.5">
                        <?php echo htmlspecialchars(!empty($ev['description']) ? $ev['description'] : 'No observations recorded'); ?>
                    </p>
                </div>

                <!-- Footer Details -->
                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400 mt-auto">
                    <span class="truncate max-w-[120px] font-semibold text-slate-600">By <?php echo htmlspecialchars($ev['taken_by_name'] ?? 'Crew'); ?></span>
                    <button type="button" onclick="openPhotoModal(<?php echo htmlspecialchars(json_encode($ev)); ?>)" class="text-[#0091ea] font-bold hover:underline">
                        View Details &rarr;
                    </button>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Empty search results placeholder for Gallery -->
        <div id="noMatchStaffGalleryMessage" class="<?php echo empty($evidenceList) ? '' : 'hidden'; ?> col-span-full py-16 text-center text-slate-400 bg-white rounded-3xl border border-slate-200">
            <div class="flex flex-col items-center justify-center">
                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" /></svg>
                </div>
                <p id="noMatchStaffGalleryTitle" class="font-bold text-slate-700 text-sm"><?php echo empty($evidenceList) ? 'No field evidence recorded yet' : 'No matching field evidence found'; ?></p>
                <p id="noMatchStaffGallerySub" class="text-xs text-slate-400 mt-1"><?php echo empty($evidenceList) ? 'Upload your first photo log or commissioning reading to start the quality assurance trail.' : 'Try adjusting your milestone tab or search terms.'; ?></p>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4B. AUDIT TABLE VIEW                           -->
    <!-- ============================================== -->
    <div id="evidenceTableView" class="hidden bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-extrabold uppercase tracking-wider text-[10px] select-none">
                        <th class="py-3.5 px-4">Photo</th>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortStaffByColumn('project')" title="Sort by Project">
                            <div class="inline-flex items-center gap-1">
                                <span>Project & Client</span>
                                <span id="staffSortIcon-project" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortStaffByColumn('milestone')" title="Sort by Milestone">
                            <div class="inline-flex items-center gap-1">
                                <span>Milestone Category</span>
                                <span id="staffSortIcon-milestone" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortStaffByColumn('title')" title="Sort by Title">
                            <div class="inline-flex items-center gap-1">
                                <span>Evidence Title & Serial</span>
                                <span id="staffSortIcon-title" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortStaffByColumn('date')" title="Sort by Date">
                            <div class="inline-flex items-center gap-1">
                                <span>Technician / Date</span>
                                <span id="staffSortIcon-date" class="text-[11px] text-[#0091ea] font-black">▼</span>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 transition-colors" onclick="sortStaffByColumn('status')" title="Sort by QA Status">
                            <div class="inline-flex items-center gap-1">
                                <span>QA Status</span>
                                <span id="staffSortIcon-status" class="text-[11px] text-slate-400 font-bold">↕</span>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody id="staffEvidenceTableBody" class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php foreach ($evidenceList as $ev): 
                        $status = $ev['qa_status'] ?? 'Pending Review';
                        $badgeColor = ($status === 'Approved') ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : (($status === 'Action Required') ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200');
                        $isMy = ($ev['taken_by_user_id'] == $userId || str_contains($ev['taken_by_name'] ?? '', $username));

                        $photoUrl = htmlspecialchars($ev['photo_url']);
                        if (!str_starts_with($photoUrl, 'http') && !str_starts_with($photoUrl, '../') && !str_starts_with($photoUrl, '/')) {
                            $photoUrl = '../' . $photoUrl;
                        }
                        $searchHaystack = strtolower($ev['project_code'] . ' ' . $ev['client_name'] . ' ' . $ev['title'] . ' ' . ($ev['description'] ?? '') . ' ' . ($ev['equipment_serial'] ?? '') . ' ' . $ev['milestone_category']);
                    ?>
                    <tr class="evidence-row hover:bg-slate-50/80 transition-colors"
                        data-id="<?php echo $ev['id']; ?>"
                        data-project-id="<?php echo $ev['project_id']; ?>"
                        data-my="<?php echo $isMy ? '1' : '0'; ?>"
                        data-status="<?php echo htmlspecialchars($status); ?>"
                        data-milestone="<?php echo htmlspecialchars($ev['milestone_category']); ?>"
                        data-project="<?php echo htmlspecialchars($ev['project_code']); ?>"
                        data-client="<?php echo htmlspecialchars(strtolower($ev['client_name'] ?? '')); ?>"
                        data-title="<?php echo htmlspecialchars(strtolower($ev['title'] ?? '')); ?>"
                        data-date="<?php echo !empty($ev['captured_at']) ? strtotime($ev['captured_at']) : 0; ?>"
                        data-milestone-name="<?php echo htmlspecialchars(strtolower($ev['milestone_category'] ?? '')); ?>"
                        data-serial="<?php echo htmlspecialchars(strtolower($ev['equipment_serial'] ?? '')); ?>"
                        data-search="<?php echo htmlspecialchars($searchHaystack); ?>">
                        <td class="py-3 px-4">
                            <div class="w-12 h-12 rounded-xl overflow-hidden bg-slate-900 shrink-0 cursor-pointer" onclick="openPhotoModal(<?php echo htmlspecialchars(json_encode($ev)); ?>)">
                                <img src="<?php echo $photoUrl; ?>" alt="Thumb" onerror="this.onerror=null;this.src='../assets/images/placeholder_evidence.svg';" class="w-full h-full object-cover">
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <span class="font-mono font-bold text-xs text-slate-900 block"><?php echo htmlspecialchars($ev['project_code']); ?></span>
                            <span class="text-[11px] text-slate-500 truncate max-w-xs block"><?php echo htmlspecialchars($ev['client_name'] ?? '-'); ?></span>
                        </td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold border border-blue-100">
                                <?php echo htmlspecialchars($ev['milestone_category']); ?>
                            </span>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-bold text-slate-900"><?php echo htmlspecialchars($ev['title']); ?></div>
                            <?php if (!empty($ev['equipment_serial'])): ?>
                                <span class="font-mono text-[10px] text-slate-500">SN: <?php echo htmlspecialchars($ev['equipment_serial']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 px-4 text-[11px] text-slate-600">
                            <div><?php echo htmlspecialchars($ev['taken_by_name'] ?? 'Crew'); ?></div>
                            <span class="text-[10px] text-slate-400"><?php echo date('M d, H:i', strtotime($ev['captured_at'])); ?></span>
                        </td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black border <?php echo $badgeColor; ?>">
                                <?php echo htmlspecialchars($status); ?>
                            </span>
                        </td>
                        <td class="py-3 px-4 text-right">
                            <button type="button" onclick="openPhotoModal(<?php echo htmlspecialchars(json_encode($ev)); ?>)" class="px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-bold text-xs transition-colors">
                                View
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <tr id="noMatchStaffTableRow" class="<?php echo empty($evidenceList) ? '' : 'hidden'; ?>">
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center">
                                <div class="w-12 h-12 rounded-2xl bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                </div>
                                <p id="noMatchStaffTableTitle" class="font-bold text-slate-700 text-sm"><?php echo empty($evidenceList) ? 'No field evidence recorded yet' : 'No matching field evidence found'; ?></p>
                                <p id="noMatchStaffTableSub" class="text-xs text-slate-400 mt-1"><?php echo empty($evidenceList) ? 'Upload your first photo log or commissioning reading to start the quality assurance trail.' : 'Try adjusting your search terms or filters.'; ?></p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4C. PAGINATION BAR                             -->
    <!-- ============================================== -->
    <div id="staffEvidencePaginationBar" class="px-6 py-4 border border-slate-200/80 bg-white rounded-3xl flex flex-col sm:flex-row items-center justify-between gap-4 shadow-xs">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="evPagStart" class="font-bold text-slate-800">0</span> to <span id="evPagEnd" class="font-bold text-slate-800">0</span> of <span id="evPagTotal" class="font-bold text-slate-800">0</span> field records
        </div>
        <div class="flex items-center gap-1">
            <button id="evPagPrevBtn" onclick="changeStaffEvidencePage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Prev
            </button>
            <div id="evPagNumbers" class="flex gap-1"></div>
            <button id="evPagNextBtn" onclick="changeStaffEvidencePage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Next
            </button>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- 5. UPLOAD FIELD EVIDENCE MODAL (WITH COMBOBOX) -->
<!-- ============================================== -->
<div id="uploadEvidenceModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden animate-in fade-in zoom-in-95 duration-200" id="uploadModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="bg-gradient-to-r from-[#00c853] to-[#0091ea] px-6 py-5 flex justify-between items-center text-white shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center font-bold text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </span>
                <div>
                    <h3 class="text-base font-black text-white">Log Field Evidence</h3>
                    <p class="text-white/80 text-xs">Record site installation photos, torquing stamps, and serial numbers.</p>
                </div>
            </div>
            <button onclick="closeUploadEvidenceModal()" class="text-white/80 hover:text-white p-1.5 rounded-xl hover:bg-white/10 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form method="POST" id="uploadEvidenceForm" enctype="multipart/form-data" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="add_evidence">

            <!-- QA Policy Warning Banner -->
            <div class="p-3 bg-amber-50 border border-amber-200/90 rounded-2xl flex items-start gap-2.5 text-xs text-amber-900 shadow-xs">
                <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <div class="leading-relaxed">
                    <span class="font-bold block text-amber-950">Field Evidence QA Requirements</span>
                    <span class="text-[11px] text-amber-800">Only upload authentic field photos of installed solar equipment (panels, inverters, racking, electrical wiring, batteries, or testing meters). Paper certificates, screenshots, or non-site documents will fail QA review.</span>
                </div>
            </div>

            <!-- 1. Searchable Project Combobox -->
            <div class="relative" id="projectPickerContainer">
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-xs font-bold text-slate-700">Target Solar Project <span class="text-red-500">*</span></label>
                    <span class="text-[10px] text-slate-400 font-medium"><?php echo count($allProjects); ?> Projects Available</span>
                </div>
                
                <input type="hidden" name="project_id" id="uploadProjectSelect" required value="<?php echo $preselectedProjectId > 0 ? $preselectedProjectId : ''; ?>">

                <!-- Combobox Trigger Button -->
                <button type="button" id="projectPickerBtn" onclick="toggleProjectPicker()" class="w-full px-3.5 py-2.5 bg-slate-50 hover:bg-slate-100/80 border border-slate-200 rounded-xl text-left flex items-center justify-between gap-2 transition-all focus:ring-2 focus:ring-[#0091ea] outline-none">
                    <div id="projectPickerPlaceholder" class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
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
                    <svg id="projectPickerChevron" class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <!-- Floating Dropdown Popover -->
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
                        
                        <div id="projectPickerNoResults" class="hidden p-6 text-center text-slate-400">
                            <svg class="w-6 h-6 mx-auto mb-1 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <p class="text-xs font-bold text-slate-600">No solar projects match your search</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Milestone Category -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Installation Milestone <span class="text-red-500">*</span></label>
                    <select name="milestone_category" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <option value="PV Modules & String Wiring" selected>PV Modules & String Wiring</option>
                        <option value="Structure & Racking Mounts">Structure & Racking Mounts</option>
                        <option value="Inverter, BOS & Balance of System">Inverter, BOS & Balance of System</option>
                        <option value="Battery Storage (ESS) & Backup">Battery Storage (ESS) & Backup</option>
                        <option value="Pre-Installation & Site Survey">Pre-Installation & Site Survey</option>
                        <option value="Commissioning & Earth Resistance Test">Commissioning & Earth Resistance Test</option>
                        <option value="Final Handover & Client Walkthrough">Final Handover & Client Walkthrough</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Equipment Serial / Barcode</label>
                    <input type="text" name="equipment_serial" placeholder="e.g. DYE-10K-9901 or TW580-002" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                </div>
            </div>

            <!-- 3. Title & GPS -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Evidence Title <span class="text-red-500">*</span></label>
                    <input type="text" id="evidenceTitleInput" name="title" required minlength="5" maxlength="120" placeholder="e.g. PV Array String 1 DC Torquing" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                    <span class="text-[10px] text-slate-400 mt-1 block">Min. 5 characters. Must be a descriptive title. Test titles like 'asd' are rejected.</span>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-bold text-slate-700">GPS Coordinates</label>
                        <button type="button" onclick="autoDetectGPS()" class="text-[10px] font-bold text-[#0091ea] hover:underline flex items-center gap-0.5">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg>
                            <span>Detect GPS</span>
                        </button>
                    </div>
                    <input type="text" id="gpsInput" name="gps_coordinates" placeholder="e.g. 14.5995° N, 121.0712° E" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-[#0091ea]">
                </div>
            </div>

            <!-- 4. Photo Upload Area -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Inspection Photo <span class="text-red-500">*</span></label>
                <div class="border-2 border-dashed border-slate-200 hover:border-[#0091ea] rounded-2xl p-4 text-center cursor-pointer transition-colors relative bg-slate-50/50" onclick="document.getElementById('evidenceFileInput').click()">
                    <input type="file" name="evidence_photo" id="evidenceFileInput" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="previewUploadPhoto(this)">
                    <div id="uploadPreviewPlaceholder" class="space-y-1">
                        <svg class="w-8 h-8 mx-auto text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <p class="text-xs font-bold text-slate-700">Click or tap to snap / upload photo</p>
                        <p class="text-[10px] text-slate-400">JPG, PNG, WEBP (Equipment photos only, max 20MB)</p>
                    </div>
                    <div id="uploadPreviewContainer" class="hidden">
                        <img id="uploadPreviewImg" src="" alt="Preview" class="max-h-48 mx-auto rounded-xl shadow-xs object-cover border border-slate-200">
                        <p class="text-[10px] text-emerald-600 font-bold mt-1">Photo selected &bull; Click to change</p>
                        
                        <!-- Dynamic Aspect Warning Banner -->
                        <div id="documentScanWarning" class="hidden mt-2 p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-semibold text-left flex items-start gap-2">
                            <svg class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            <span><strong>Vertical Document Aspect Detected:</strong> This photo has a vertical document orientation (typical of certificates or paper notes). Field QA requires clear photos of physical solar equipment. Non-equipment uploads will fail audit.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 5. Description -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Technician Notes & Observations</label>
                <textarea name="description" rows="2" placeholder="Record torque readings, string voltages, inverter test results, or observations..." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium outline-none focus:ring-2 focus:ring-[#0091ea] resize-none"></textarea>
            </div>

            </div>

            <!-- Form Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeUploadEvidenceModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl font-bold text-xs transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black text-xs rounded-xl shadow-lg shadow-emerald-500/20 transition-all flex items-center gap-1.5">
                    <span>Submit for QA Review</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- 6. HIGH-RES PHOTO VIEWER MODAL                 -->
<!-- ============================================== -->
<div id="photoModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/80 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-3xl w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200" id="photoModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <span id="photoModalCode" class="font-mono font-bold text-xs bg-slate-800 px-2 py-0.5 rounded text-white">PRJ-000</span>
                <h3 class="text-xs font-bold text-slate-200 truncate max-w-sm" id="photoModalTitle">Photo Title</h3>
            </div>
            <button onclick="closePhotoModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="p-6 space-y-4 flex-1 min-h-0 overflow-y-auto custom-scrollbar text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Full Image -->
            <div class="rounded-2xl overflow-hidden bg-slate-950 aspect-16/10 flex items-center justify-center border border-slate-800 shadow-inner">
                <img id="photoModalImg" src="" alt="Evidence Full" onerror="this.onerror=null;this.src='../assets/images/placeholder_evidence.svg';" class="max-h-[380px] w-auto object-contain">
            </div>

            <!-- Metadata Strip -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80">
                    <span class="text-[9px] font-black uppercase text-slate-400 block">Milestone</span>
                    <span class="font-bold text-slate-800 mt-0.5 block line-clamp-1" id="photoModalMilestone">-</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80">
                    <span class="text-[9px] font-black uppercase text-slate-400 block">QA Status</span>
                    <span class="font-black text-xs mt-0.5 block" id="photoModalStatus">-</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80">
                    <span class="text-[9px] font-black uppercase text-slate-400 block">Equipment Serial</span>
                    <span class="font-mono font-bold text-slate-800 mt-0.5 block line-clamp-1" id="photoModalSerial">-</span>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80">
                    <span class="text-[9px] font-black uppercase text-slate-400 block">Captured Date</span>
                    <span class="font-bold text-slate-800 mt-0.5 block" id="photoModalDate">-</span>
                </div>
            </div>

            <!-- GPS & Notes -->
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <span class="text-[9px] font-black uppercase text-slate-400 block">GPS Coordinates</span>
                <p class="font-mono text-xs font-bold text-slate-700" id="photoModalGps">GPS not tagged</p>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1">
                <span class="text-[9px] font-black uppercase text-slate-400 block">Observations & Descriptions</span>
                <p class="text-xs text-slate-700" id="photoModalDesc">No additional notes</p>
            </div>

            <!-- QA Notes Strip -->
            <div id="photoModalQaWrapper" class="p-3.5 rounded-xl bg-blue-50/50 border border-blue-100 space-y-1">
                <span class="text-[9px] font-black uppercase text-blue-700 block">Engineering QA Reviewer Notes</span>
                <p class="text-xs text-blue-950 font-medium" id="photoModalQaNotes">Awaiting engineering sign-off.</p>
            </div>
        </div>

        <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-400">
                <svg class="w-4 h-4 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span>Permanent Field QA Record &bull; Non-Retractable</span>
            </div>
            <button onclick="closePhotoModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl font-bold text-xs transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<script>
    let staffEvidenceView = 'gallery';
    let staffEvidenceScope = 'all';
    let staffEvidenceMilestone = 'all';
    let staffEvidencePage = 1;
    const staffEvidencePerPageGallery = 12;
    const staffEvidencePerPageTable = 10;
    let matchingStaffEvidence = [];
    let staffSortKey = 'date';
    let staffSortDir = 'desc';

    // --- FIELD EVIDENCE SORT ENGINE ---
    function sortStaffElements(elements, sortKey, sortDir) {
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

            const dA = parseInt(a.getAttribute('data-date') || '0', 10);
            const dB = parseInt(b.getAttribute('data-date') || '0', 10);
            return dB - dA;
        });
    }

    function onStaffSortDropdownChange() {
        const sel = document.getElementById('staffEvidenceSortSelect');
        if (!sel) return;
        const val = sel.value;
        if (val === 'date_desc') { staffSortKey = 'date'; staffSortDir = 'desc'; }
        else if (val === 'date_asc') { staffSortKey = 'date'; staffSortDir = 'asc'; }
        else if (val === 'project_asc') { staffSortKey = 'project'; staffSortDir = 'asc'; }
        else if (val === 'project_desc') { staffSortKey = 'project'; staffSortDir = 'desc'; }
        else if (val === 'client_asc') { staffSortKey = 'client'; staffSortDir = 'asc'; }
        else if (val === 'client_desc') { staffSortKey = 'client'; staffSortDir = 'desc'; }
        else if (val === 'title_asc') { staffSortKey = 'title'; staffSortDir = 'asc'; }
        else if (val === 'title_desc') { staffSortKey = 'title'; staffSortDir = 'desc'; }
        else if (val === 'status_approved') { staffSortKey = 'status'; staffSortDir = 'asc'; }
        else if (val === 'status_action') { staffSortKey = 'status'; staffSortDir = 'desc'; }
        updateStaffHeaderSortIcons();
        staffEvidencePage = 1;
        applyStaffEvidenceFilters();
    }

    function sortStaffByColumn(colKey) {
        if (staffSortKey === colKey) {
            staffSortDir = (staffSortDir === 'asc') ? 'desc' : 'asc';
        } else {
            staffSortKey = colKey;
            staffSortDir = (colKey === 'date' || colKey === 'status_action') ? 'desc' : 'asc';
        }

        const sel = document.getElementById('staffEvidenceSortSelect');
        if (sel) {
            let optVal = `${staffSortKey}_${staffSortDir}`;
            if (staffSortKey === 'status') {
                optVal = (staffSortDir === 'asc') ? 'status_approved' : 'status_action';
            }
            for (let i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === optVal) {
                    sel.selectedIndex = i;
                    break;
                }
            }
        }

        updateStaffHeaderSortIcons();
        staffEvidencePage = 1;
        applyStaffEvidenceFilters();
    }

    function updateStaffHeaderSortIcons() {
        const cols = ['project', 'milestone', 'title', 'date', 'status'];
        cols.forEach(col => {
            const iconEl = document.getElementById(`staffSortIcon-${col}`);
            if (!iconEl) return;
            if (staffSortKey === col) {
                iconEl.textContent = (staffSortDir === 'asc') ? '▲' : '▼';
                iconEl.className = 'text-[11px] text-[#0091ea] font-black';
            } else {
                iconEl.textContent = '↕';
                iconEl.className = 'text-[11px] text-slate-400 font-bold';
            }
        });
    }

    function switchStaffEvidenceView(mode) {
        staffEvidenceView = mode;
        const gView = document.getElementById('evidenceGalleryView');
        const tView = document.getElementById('evidenceTableView');
        const gBtn = document.getElementById('viewGalleryBtn');
        const tBtn = document.getElementById('viewTableBtn');

        if (mode === 'gallery') {
            gView.classList.remove('hidden');
            tView.classList.add('hidden');
            gBtn.className = 'p-1.5 rounded-lg bg-white text-[#0091ea] shadow-xs transition-all';
            tBtn.className = 'p-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all';
        } else {
            gView.classList.add('hidden');
            tView.classList.remove('hidden');
            gBtn.className = 'p-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all';
            tBtn.className = 'p-1.5 rounded-lg bg-white text-[#0091ea] shadow-xs transition-all';
        }
        applyStaffEvidenceFilters();
    }

    function setStaffEvidenceScope(scope) {
        staffEvidenceScope = scope;
        document.querySelectorAll('.scope-tab').forEach(tab => {
            tab.className = 'scope-tab px-3 py-1.5 rounded-xl font-bold bg-slate-100 text-slate-600 hover:bg-slate-200';
        });
        const activeTab = document.getElementById(`scope-${scope}`);
        if (activeTab) {
            activeTab.className = 'scope-tab px-3 py-1.5 rounded-xl font-bold bg-slate-900 text-white shadow-xs';
        }
        staffEvidencePage = 1;
        applyStaffEvidenceFilters();
    }

    function setStaffEvidenceMilestone(ms) {
        staffEvidenceMilestone = ms;
        document.querySelectorAll('.ms-btn').forEach(btn => {
            btn.className = 'ms-btn px-2.5 py-1 rounded-lg font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 shrink-0';
        });
        const activeBtn = document.getElementById(`ms-${ms}`);
        if (activeBtn) {
            activeBtn.className = 'ms-btn px-2.5 py-1 rounded-lg font-bold bg-slate-900 text-white shrink-0';
        }
        staffEvidencePage = 1;
        applyStaffEvidenceFilters();
    }

    function applyStaffEvidenceFilters() {
        const query = (document.getElementById('evidenceSearchInput')?.value || '').toLowerCase().trim();
        const perPage = (staffEvidenceView === 'gallery') ? staffEvidencePerPageGallery : staffEvidencePerPageTable;

        const allItems = (staffEvidenceView === 'gallery')
            ? Array.from(document.querySelectorAll('.evidence-card'))
            : Array.from(document.querySelectorAll('.evidence-row'));

        matchingStaffEvidence = allItems.filter(item => {
            const isMy = item.getAttribute('data-my') === '1';
            const status = item.getAttribute('data-status') || '';
            const milestone = item.getAttribute('data-milestone') || '';
            const searchData = item.getAttribute('data-search') || '';

            // Scope check
            let matchScope = true;
            if (staffEvidenceScope === 'my') {
                matchScope = isMy;
            } else if (staffEvidenceScope !== 'all') {
                matchScope = (status === staffEvidenceScope);
            }

            // Milestone check
            const matchMs = (staffEvidenceMilestone === 'all' || milestone === staffEvidenceMilestone);

            // Search query
            const matchSearch = (query === '' || searchData.includes(query));

            return matchScope && matchMs && matchSearch;
        });

        // Sort matching items
        matchingStaffEvidence = sortStaffElements(matchingStaffEvidence, staffSortKey, staffSortDir);

        // Re-append sorted elements in DOM so display matches sort order
        if (staffEvidenceView === 'gallery') {
            const galleryView = document.getElementById('evidenceGalleryView');
            if (galleryView) {
                const noMatchGallery = document.getElementById('noMatchStaffGalleryMessage');
                matchingStaffEvidence.forEach(item => galleryView.appendChild(item));
                if (noMatchGallery) galleryView.appendChild(noMatchGallery);
            }
        } else {
            const tableBody = document.getElementById('staffEvidenceTableBody');
            if (tableBody) {
                const noMatchTable = document.getElementById('noMatchStaffTableRow');
                matchingStaffEvidence.forEach(item => tableBody.appendChild(item));
                if (noMatchTable) tableBody.appendChild(noMatchTable);
            }
        }

        const total = matchingStaffEvidence.length;
        const totalPages = Math.ceil(total / perPage) || 1;
        if (staffEvidencePage > totalPages) staffEvidencePage = totalPages;
        if (staffEvidencePage < 1) staffEvidencePage = 1;

        allItems.forEach(el => {
            el.style.setProperty('display', 'none', 'important');
            el.classList.add('hidden');
        });

        const start = (staffEvidencePage - 1) * perPage;
        const end = Math.min(start + perPage, total);

        for (let i = start; i < end; i++) {
            if (matchingStaffEvidence[i]) {
                matchingStaffEvidence[i].style.removeProperty('display');
                matchingStaffEvidence[i].classList.remove('hidden');
            }
        }

        // Empty states for Gallery & Table
        const noMatchGallery = document.getElementById('noMatchStaffGalleryMessage');
        if (noMatchGallery) {
            const hasMatches = (total > 0);
            noMatchGallery.classList.toggle('hidden', hasMatches);
            if (hasMatches) {
                noMatchGallery.style.setProperty('display', 'none', 'important');
            } else {
                noMatchGallery.style.removeProperty('display');
            }
            const titleEl = document.getElementById('noMatchStaffGalleryTitle');
            const subEl = document.getElementById('noMatchStaffGallerySub');
            if (allItems.length === 0) {
                if (titleEl) titleEl.textContent = 'No field evidence recorded yet';
                if (subEl) subEl.textContent = 'Upload your first photo log or commissioning reading to start the quality assurance trail.';
            } else {
                if (titleEl) titleEl.textContent = 'No matching field evidence found';
                if (subEl) subEl.textContent = 'Try adjusting your milestone tab or search terms.';
            }
        }

        const noMatchTable = document.getElementById('noMatchStaffTableRow');
        if (noMatchTable) {
            const hasMatches = (total > 0);
            noMatchTable.classList.toggle('hidden', hasMatches);
            if (hasMatches) {
                noMatchTable.style.setProperty('display', 'none', 'important');
            } else {
                noMatchTable.style.removeProperty('display');
            }
            const titleEl = document.getElementById('noMatchStaffTableTitle');
            const subEl = document.getElementById('noMatchStaffTableSub');
            if (allItems.length === 0) {
                if (titleEl) titleEl.textContent = 'No field evidence recorded yet';
                if (subEl) subEl.textContent = 'Upload your first photo log or commissioning reading to start the quality assurance trail.';
            } else {
                if (titleEl) titleEl.textContent = 'No matching field evidence found';
                if (subEl) subEl.textContent = 'Try adjusting your search terms or filters.';
            }
        }

        // Pagination Bar visibility
        const pagBar = document.getElementById('staffEvidencePaginationBar');
        if (pagBar) {
            pagBar.classList.toggle('hidden', total === 0);
        }

        // Update Pagination Info
        const pagStart = document.getElementById('evPagStart');
        const pagEnd = document.getElementById('evPagEnd');
        const pagTotal = document.getElementById('evPagTotal');
        const prevBtn = document.getElementById('evPagPrevBtn');
        const nextBtn = document.getElementById('evPagNextBtn');

        if (pagStart) pagStart.textContent = total > 0 ? (start + 1) : 0;
        if (pagEnd) pagEnd.textContent = end;
        if (pagTotal) pagTotal.textContent = total;

        if (prevBtn) prevBtn.disabled = (staffEvidencePage <= 1);
        if (nextBtn) nextBtn.disabled = (staffEvidencePage >= totalPages || total === 0);

        renderStaffEvidencePaginationButtons(totalPages);
    }

    function changeStaffEvidencePage(delta) {
        staffEvidencePage += delta;
        applyStaffEvidenceFilters();
    }

    function setStaffEvidencePage(page) {
        staffEvidencePage = page;
        applyStaffEvidenceFilters();
    }

    function renderStaffEvidencePaginationButtons(totalPages) {
        const container = document.getElementById('evPagNumbers');
        if (!container) return;
        container.innerHTML = '';

        if (totalPages <= 1) return;

        let startPage = Math.max(1, staffEvidencePage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.onclick = () => setStaffEvidencePage(i);
            btn.className = `w-8 h-8 rounded-lg font-bold text-xs flex items-center justify-center transition-colors ${
                i === staffEvidencePage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
            }`;
            container.appendChild(btn);
        }
    }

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

    document.addEventListener('click', function(e) {
        const container = document.getElementById('projectPickerContainer');
        if (container && !container.contains(e.target)) {
            closeProjectPicker();
        }
    });

    // --- MODAL UTILITIES ---
    function openUploadEvidenceModal() {
        const modal = document.getElementById('uploadEvidenceModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeUploadEvidenceModal() {
        const modal = document.getElementById('uploadEvidenceModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function previewUploadPhoto(input) {
        if (input.files && input.files[0]) {
            const file = input.files[0];
            if (file.size > 20 * 1024 * 1024) {
                AnaneAlert.error({ title: 'File Too Large', message: 'Maximum photo upload size is 20MB.' });
                input.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                const img = new Image();
                img.onload = function() {
                    // Check minimum resolution
                    if (img.naturalWidth < 200 || img.naturalHeight < 200) {
                        AnaneAlert.warning({ title: 'Low Resolution Photo', message: 'The uploaded image is under 200x200 px. Please ensure photos are clear and legible.' });
                    }

                    // Check for vertical document / paper scan ratio (e.g. A4 sheet where height >> width)
                    const isExtremePortrait = (img.naturalHeight > 1.35 * img.naturalWidth);
                    const warnEl = document.getElementById('documentScanWarning');
                    if (warnEl) {
                        warnEl.classList.toggle('hidden', !isExtremePortrait);
                    }
                };
                img.src = e.target.result;

                document.getElementById('uploadPreviewImg').src = e.target.result;
                document.getElementById('uploadPreviewPlaceholder').classList.add('hidden');
                document.getElementById('uploadPreviewContainer').classList.remove('hidden');
            };
            reader.readAsDataURL(file);
        }
    }

    let isConfirmedUpload = false;
    document.getElementById('uploadEvidenceForm')?.addEventListener('submit', function(e) {
        if (isConfirmedUpload) return;
        e.preventDefault();

        const projectSelect = document.getElementById('uploadProjectSelect');
        if (!projectSelect || !projectSelect.value) {
            AnaneAlert.warning({
                title: 'Solar Site Required',
                message: 'Please choose an assigned solar installation project before submitting.'
            });
            return false;
        }

        const titleInput = document.getElementById('evidenceTitleInput');
        const title = (titleInput ? titleInput.value : '').trim();
        const spamPattern = /^(asd|asdf|asdasd|lkj|lkjlkj|qwe|qwerty|zxc|test|sample|dummy|foo|bar|temp|1234|[a-z])\s*$/i;
        const repeatedChar = /^(.)\1{3,}$/;

        if (title.length < 5) {
            AnaneAlert.warning({
                title: 'Descriptive Title Required',
                message: 'Please provide a descriptive title for this field evidence (at least 5 characters), e.g. "PV Array String 1 DC Torquing".'
            });
            if (titleInput) titleInput.focus();
            return false;
        }

        if (spamPattern.test(title) || repeatedChar.test(title)) {
            AnaneAlert.error({
                title: 'Invalid Evidence Title',
                message: `"${title}" appears to be a test or placeholder title. QA requires genuine installation descriptions (e.g. "Inverter AC Grid Connection").`
            });
            if (titleInput) titleInput.focus();
            return false;
        }

        const fileInput = document.getElementById('evidenceFileInput');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            AnaneAlert.warning({
                title: 'Inspection Photo Required',
                message: 'Please select or snap a field inspection photo of the installed equipment.'
            });
            return false;
        }

        // Modern Confirmation Dialog (Replaces standard alerts/confirms)
        AnaneAlert.confirm({
            title: 'Submit Field Evidence for QA Review?',
            html: `<div class="text-left space-y-2 text-xs text-slate-600">
                <p>Logging photo record for: <strong class="text-slate-900">${title}</strong></p>
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px] leading-relaxed">
                    <strong class="text-amber-950 font-bold block mb-0.5">Permanent QA Compliance Record:</strong>
                    Once submitted, field evidence becomes an official compliance log and <u>cannot be deleted or retracted by staff</u>.
                </div>
                <p class="font-medium">Are you ready to submit this photo to Engineering QA?</p>
            </div>`,
            icon: 'question',
            confirmButtonText: 'Yes, Submit for QA',
            cancelButtonText: 'Review Form',
            confirmButtonColor: '#00c853'
        }).then((result) => {
            if (result && result.isConfirmed) {
                isConfirmedUpload = true;
                document.getElementById('uploadEvidenceForm').submit();
            }
        });
    });

    function autoDetectGPS() {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                pos => {
                    const lat = pos.coords.latitude.toFixed(5);
                    const lng = pos.coords.longitude.toFixed(5);
                    document.getElementById('gpsInput').value = `${lat}° N, ${lng}° E`;
                    AnaneAlert.success({ title: 'GPS Acquired', message: `Site coordinates: ${lat}, ${lng}` });
                },
                err => {
                    AnaneAlert.error({ title: 'GPS Error', message: 'Unable to retrieve location. Please type manually.' });
                }
            );
        }
    }

    function openPhotoModal(data) {
        document.getElementById('photoModalCode').textContent = data.project_code || 'PRJ';
        document.getElementById('photoModalTitle').textContent = data.title || 'Site Photo';
        let url = data.photo_url || '';
        if (!url) {
            url = '../assets/images/placeholder_evidence.svg';
        } else if (!url.startsWith('http') && !url.startsWith('../') && !url.startsWith('/')) {
            url = '../' + url;
        }
        document.getElementById('photoModalImg').src = url;
        document.getElementById('photoModalMilestone').textContent = data.milestone_category || '-';
        document.getElementById('photoModalStatus').textContent = data.qa_status || 'Pending Review';
        document.getElementById('photoModalSerial').textContent = data.equipment_serial || 'None';
        document.getElementById('photoModalDate').textContent = data.captured_at ? new Date(data.captured_at).toLocaleDateString() : '-';
        document.getElementById('photoModalGps').textContent = data.gps_coordinates || 'No GPS tagged';
        document.getElementById('photoModalDesc').textContent = data.description || 'No notes';
        document.getElementById('photoModalQaNotes').textContent = data.qa_notes || 'No review notes yet.';

        const modal = document.getElementById('photoModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closePhotoModal() {
        const modal = document.getElementById('photoModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    document.addEventListener('DOMContentLoaded', () => {
        updateStaffHeaderSortIcons();
        applyStaffEvidenceFilters();

        // Check if preselected project
        const preId = <?php echo $preselectedProjectId; ?>;
        if (preId > 0) {
            const opt = document.querySelector(`.project-picker-option[data-id="${preId}"]`);
            if (opt) {
                selectProjectPickerOption(opt);
                openUploadEvidenceModal();
            }
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
