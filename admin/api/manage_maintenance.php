<?php
// admin/api/manage_maintenance.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

require_once __DIR__ . '/../../conn/conn.php';
require_once __DIR__ . '/solar_workflow_schema.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Allow staff for field checklist updates and status updates
$staffAllowedActions = ['save_inspection_results', 'update_maintenance_status', 'start_dispatch', 'get_maintenance'];
if (!in_array($action, $staffAllowedActions) && ($_SESSION['role'] ?? '') !== 'admin') {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Administrator privileges required.']);
    exit;
}

try {

function getMaintenanceStats($conn) {
    $res = $conn->query("
        SELECT 
            COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN status = 'Scheduled' THEN 1 ELSE 0 END), 0) AS scheduled_count,
            COALESCE(SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END), 0) AS in_progress_count,
            COALESCE(SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed_count,
            COALESCE(SUM(CASE WHEN status = 'Scheduled' AND scheduled_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count,
            COALESCE(SUM(CASE WHEN status = 'Completed' THEN service_fee ELSE 0 END), 0) AS total_revenue,
            COALESCE(SUM(system_size_kwp), 0) AS total_kwp
        FROM solar_maintenance_records
    ");
    $row = $res ? $res->fetch_assoc() : [];
    return [
        'total_count' => (int)($row['total_count'] ?? 0),
        'scheduled_count' => (int)($row['scheduled_count'] ?? 0),
        'in_progress_count' => (int)($row['in_progress_count'] ?? 0),
        'completed_count' => (int)($row['completed_count'] ?? 0),
        'overdue_count' => (int)($row['overdue_count'] ?? 0),
        'total_revenue' => (float)($row['total_revenue'] ?? 0),
        'formatted_total_revenue' => number_format((float)($row['total_revenue'] ?? 0), 2),
        'total_kwp' => (float)($row['total_kwp'] ?? 0),
        'formatted_total_kwp' => number_format((float)($row['total_kwp'] ?? 0), 2)
    ];
}

// ==============================================
// 1. CREATE OR EDIT MAINTENANCE RECORD
// ==============================================
if ($action === 'save_maintenance') {
    $id = (int)($_POST['id'] ?? 0);
    $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
    $project_code = trim($_POST['project_code'] ?? '');
    $client_name = trim($_POST['client_name'] ?? '');
    $client_phone = trim($_POST['client_phone'] ?? '');
    $client_email = trim($_POST['client_email'] ?? '');
    $site_address = trim($_POST['site_address'] ?? '');
    $system_size_kwp = (float)($_POST['system_size_kwp'] ?? 0);
    $system_type = trim($_POST['system_type'] ?? 'Grid-Tied');
    $inverter_model = trim($_POST['inverter_model'] ?? '');
    $battery_specs = trim($_POST['battery_specs'] ?? '');
    $service_type = trim($_POST['service_type'] ?? 'Periodic 6-Month Cleaning');
    $priority = $_POST['priority'] ?? 'Routine';
    $scheduled_date = !empty($_POST['scheduled_date']) ? $_POST['scheduled_date'] : date('Y-m-d');
    $service_fee = (float)($_POST['service_fee'] ?? 0);
    $technician_notes = trim($_POST['technician_notes'] ?? '');
    $recommendations = trim($_POST['recommendations'] ?? '');
    $sync_calendar = isset($_POST['sync_calendar']) ? (int)$_POST['sync_calendar'] : 1;

    // Crew JSON
    $rawCrewIds = $_POST['crew_ids'] ?? [];
    $crew_ids = is_array($rawCrewIds) ? $rawCrewIds : (json_decode($rawCrewIds, true) ?: []);
    $assignedCrew = [];
    if (!empty($crew_ids)) {
        $idList = implode(',', array_map('intval', $crew_ids));
        $uRes = $conn->query("SELECT id, username, first_name, last_name, position, role FROM users WHERE id IN ({$idList})");
        if ($uRes) {
            while ($u = $uRes->fetch_assoc()) {
                $fullName = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
                $assignedCrew[] = [
                    'user_id' => (int)$u['id'],
                    'username' => $u['username'],
                    'name' => !empty($fullName) ? $fullName : $u['username'],
                    'position' => $u['position'] ?? 'Solar Technician',
                    'role' => $u['role']
                ];
            }
        }
    }
    $assignedCrewJson = json_encode($assignedCrew, JSON_UNESCAPED_SLASHES);

    if (empty($client_name)) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Client name is required.']);
        exit;
    }

    if ($id > 0) {
        // UPDATE (18 parameters: 1 int, 5 strings, 1 double, 7 strings, 1 double, 2 strings, 1 int)
        $stmt = $conn->prepare("
            UPDATE solar_maintenance_records SET
                project_id = ?, project_code = ?, client_name = ?, client_phone = ?, client_email = ?,
                site_address = ?, system_size_kwp = ?, system_type = ?, inverter_model = ?, battery_specs = ?,
                service_type = ?, priority = ?, scheduled_date = ?, assigned_crew_json = ?, service_fee = ?,
                technician_notes = ?, recommendations = ?
            WHERE id = ?
        ");
        if (!$stmt) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param(
            "isssssdsssssssdssi",
            $project_id, $project_code, $client_name, $client_phone, $client_email,
            $site_address, $system_size_kwp, $system_type, $inverter_model, $battery_specs,
            $service_type, $priority, $scheduled_date, $assignedCrewJson, $service_fee,
            $technician_notes, $recommendations, $id
        );
        $stmt->execute();
        $stmt->close();
        $recordId = $id;
        $maintCodeRes = $conn->query("SELECT maintenance_code FROM solar_maintenance_records WHERE id = {$id}");
        $maintCode = $maintCodeRes ? $maintCodeRes->fetch_assoc()['maintenance_code'] : "MNT-{$id}";
        $message = "Maintenance dispatch {$maintCode} updated successfully.";
    } else {
        // INSERT (19 parameters: 1 string, 1 int, 5 strings, 1 double, 8 strings, 1 double, 2 strings)
        $prefix = "MNT-" . date('Ym') . "-";
        $codeRes = $conn->query("SELECT COUNT(*) AS cnt FROM solar_maintenance_records WHERE maintenance_code LIKE '{$prefix}%'");
        $nextNum = ($codeRes ? (int)$codeRes->fetch_assoc()['cnt'] : 0) + 1;
        $maintCode = $prefix . str_pad($nextNum, 2, '0', STR_PAD_LEFT);

        $defaultChecklist = json_encode([
            ['task' => 'PV Array Surface Wash & Dust Removal', 'done' => false],
            ['task' => 'Voc & Isc String Voltage/Current Testing', 'done' => false],
            ['task' => 'Inverter Thermal Fins & Air Filter Cleaning', 'done' => false],
            ['task' => 'MC4 Connectors & DC Cable Dressing Inspection', 'done' => false],
            ['task' => 'Grounding Continuity & Surge Arrester (SPD) Check', 'done' => false],
            ['task' => 'Battery LiFePO4 State of Health (SOH) & Cell Balance', 'done' => false],
            ['task' => 'AC Circuit Breakers & Isolator Contact Resistance Check', 'done' => false]
        ]);

        $stmt = $conn->prepare("
            INSERT INTO solar_maintenance_records 
            (maintenance_code, project_id, project_code, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, inverter_model, battery_specs, service_type, priority, scheduled_date, assigned_crew_json, status, checklist_json, inverter_status, service_fee, technician_notes, recommendations)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled', ?, 'Optimal', ?, ?, ?)
        ");
        if (!$stmt) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param(
            "sisssssdssssssssdss",
            $maintCode, $project_id, $project_code, $client_name, $client_phone, $client_email, $site_address,
            $system_size_kwp, $system_type, $inverter_model, $battery_specs, $service_type, $priority,
            $scheduled_date, $assignedCrewJson, $defaultChecklist, $service_fee, $technician_notes, $recommendations
        );
        $stmt->execute();
        $recordId = $conn->insert_id ?: $stmt->insert_id;
        $stmt->close();
        $message = "Maintenance dispatch {$maintCode} scheduled successfully.";
    }

    // Calendar Hub Sync
    if ($sync_calendar && !empty($scheduled_date)) {
        $calTitle = "O&M: {$service_type} - {$client_name}";
        $calStart = "{$scheduled_date} 09:00:00";
        $calDesc = "Solar O&M visit ({$maintCode}) - {$system_size_kwp} kWp {$system_type}. Contact: {$client_phone}. Notes: {$technician_notes}";

        // Check if event already exists
        $escCode = $conn->real_escape_string($maintCode);
        $escProj = $conn->real_escape_string($project_code);
        $escDate = $conn->real_escape_string($scheduled_date);
        $cCheck = !empty($project_code)
            ? $conn->query("SELECT id FROM calendar_events WHERE title LIKE '%{$escCode}%' OR (project_code = '{$escProj}' AND event_type = 'Maintenance' AND DATE(start_date) = '{$escDate}') LIMIT 1")
            : $conn->query("SELECT id FROM calendar_events WHERE title LIKE '%{$escCode}%' LIMIT 1");

        if ($cCheck && $cCheck->num_rows > 0) {
            $cId = (int)$cCheck->fetch_assoc()['id'];
            $cUpd = $conn->prepare("UPDATE calendar_events SET title = ?, start_date = ?, location = ?, assigned_crew_json = ?, description = ? WHERE id = ?");
            if ($cUpd) {
                $cUpd->bind_param("sssssi", $calTitle, $calStart, $site_address, $assignedCrewJson, $calDesc, $cId);
                $cUpd->execute();
                $cUpd->close();
            }
        } else {
            $cIns = $conn->prepare("INSERT INTO calendar_events (project_id, project_code, title, event_type, start_date, location, assigned_crew_json, description, status) VALUES (?, ?, ?, 'Maintenance', ?, ?, ?, ?, 'Confirmed')");
            if ($cIns) {
                $cIns->bind_param("issssss", $project_id, $project_code, $calTitle, $calStart, $site_address, $assignedCrewJson, $calDesc);
                $cIns->execute();
                $cIns->close();
            }
        }
    }

    // Crew Notifications
    if (!empty($assignedCrew)) {
        $notifType = 'crew_assignment';
        $notifLink = 'maintenance.php';
        $nStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)");
        if ($nStmt) {
            foreach ($assignedCrew as $member) {
                $uId = (int)$member['user_id'];
                $notifTitle = "O&M Service Assignment: {$maintCode}";
                $notifMsg = "You are assigned to {$service_type} for {$client_name} scheduled on " . date('M j, Y', strtotime($scheduled_date)) . " at {$site_address}.";
                $nStmt->bind_param("issss", $uId, $notifTitle, $notifMsg, $notifType, $notifLink);
                $nStmt->execute();
            }
            $nStmt->close();
        }
    }

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'message' => $message,
        'record_id' => $recordId,
        'maintenance_code' => $maintCode,
        'stats' => getMaintenanceStats($conn)
    ]);
    exit;
}

// ==============================================
// 2. QUICK STATUS UPDATE (e.g., Start, Complete, Cancel)
// ==============================================
if ($action === 'update_maintenance_status') {
    $id = (int)($_POST['id'] ?? 0);
    $status = trim($_POST['status'] ?? 'Scheduled');
    $validStatuses = ['Scheduled', 'In Progress', 'Completed', 'Cancelled', 'Overdue'];

    if ($id <= 0 || !in_array($status, $validStatuses)) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
        exit;
    }

    $completedDateClause = ($status === 'Completed') ? ", completed_date = COALESCE(completed_date, CURDATE())" : "";
    $conn->query("UPDATE solar_maintenance_records SET status = '{$status}' {$completedDateClause} WHERE id = {$id}");

    // If marked completed, check if user requested to record service fee in bookkeeping
    if ($status === 'Completed' && isset($_POST['log_bookkeeping']) && (int)$_POST['log_bookkeeping'] === 1) {
        $mRes = $conn->query("SELECT * FROM solar_maintenance_records WHERE id = {$id}");
        $m = $mRes ? $mRes->fetch_assoc() : null;
        if ($m && (float)$m['service_fee'] > 0) {
            $fee = (float)$m['service_fee'];
            $bNotes = "O&M Service fee collected for {$m['maintenance_code']} ({$m['service_type']}).";
            $txDate = !empty($m['completed_date']) ? $m['completed_date'] : date('Y-m-d');
            $refNum = "FEE-" . $m['maintenance_code'];
            $recBy = $_SESSION['username'] ?? 'Admin';

            $bStmt = $conn->prepare("
                INSERT INTO bookkeeping_records 
                (project_id, project_code, client_name, transaction_type, category, amount, payment_method, reference_number, transaction_date, notes, recorded_by)
                VALUES (?, ?, ?, 'Income', 'O&M Service Fee', ?, 'Cash', ?, ?, ?, ?)
            ");
            if ($bStmt) {
                $bStmt->bind_param("issdssss", $m['project_id'], $m['project_code'], $m['client_name'], $fee, $refNum, $txDate, $bNotes, $recBy);
                $bStmt->execute();
                $bStmt->close();
            }
        }
    }

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'message' => "Maintenance status updated to '{$status}'.",
        'status' => $status,
        'stats' => getMaintenanceStats($conn)
    ]);
    exit;
}

// ==============================================
// 3. QUICK START DISPATCH (On-Site Check-In)
// ==============================================
if ($action === 'start_dispatch') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid dispatch ID.']);
        exit;
    }

    $conn->query("UPDATE solar_maintenance_records SET status = 'In Progress', started_at = COALESCE(started_at, NOW()) WHERE id = {$id}");

    $mRes = $conn->query("SELECT maintenance_code, client_name FROM solar_maintenance_records WHERE id = {$id}");
    $mRow = $mRes ? $mRes->fetch_assoc() : null;
    $code = $mRow ? $mRow['maintenance_code'] : "MNT-{$id}";

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'message' => "Dispatch {$code} is now In Progress (On Site).",
        'status' => 'In Progress',
        'stats' => getMaintenanceStats($conn)
    ]);
    exit;
}

// ==============================================
// 4. SAVE INSPECTION CHECKLIST & DIAGNOSTIC RESULTS
// ==============================================
if ($action === 'save_inspection_results') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid maintenance ID.']);
        exit;
    }

    $inverter_status = trim($_POST['inverter_status'] ?? 'Optimal');
    $technician_notes = trim($_POST['technician_notes'] ?? '');
    $recommendations = trim($_POST['recommendations'] ?? '');
    $voc_reading = trim($_POST['voc_reading'] ?? '');
    $isc_reading = trim($_POST['isc_reading'] ?? '');
    $ac_voltage = trim($_POST['ac_voltage'] ?? '');
    $soiling_condition = trim($_POST['soiling_condition'] ?? 'Clean');
    $ticket_status = trim($_POST['ticket_status'] ?? '');

    // Process Checklist cleanly so unchecked items keep done: false
    $checklist = $_POST['checklist'] ?? [];
    $processedChecklist = [];
    if (is_array($checklist)) {
        foreach ($checklist as $item) {
            if (is_array($item)) {
                $task = trim($item['task'] ?? '');
                $done = !empty($item['done']);
                if (!empty($task)) {
                    $processedChecklist[] = ['task' => $task, 'done' => $done];
                }
            }
        }
    }
    $checklistJson = json_encode($processedChecklist, JSON_UNESCAPED_SLASHES);

    // Completion Photo Upload (Proof of Service)
    $photoPath = null;
    $uploadDir = __DIR__ . '/../../uploads/maintenance';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

    if (isset($_FILES['completion_photo']) && $_FILES['completion_photo']['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES['completion_photo']['tmp_name'];
        $origName = $_FILES['completion_photo']['name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $fName = 'MNT-PROOF-' . $id . '-' . date('Ymd-His') . '-' . rand(100, 999) . '.' . $ext;
            if (move_uploaded_file($fileTmp, $uploadDir . '/' . $fName)) {
                $photoPath = 'uploads/maintenance/' . $fName;
            }
        }
    } elseif (!empty($_POST['completion_photo_data'])) {
        $b64 = $_POST['completion_photo_data'];
        if (preg_match('/^data:image\/(\w+);base64,/', $b64, $mType)) {
            $b64 = substr($b64, strpos($b64, ',') + 1);
            $ext = strtolower($mType[1]);
            if ($ext === 'jpeg') $ext = 'jpg';
        } else {
            $ext = 'jpg';
        }
        $decoded = base64_decode($b64);
        if ($decoded !== false && strlen($decoded) > 100) {
            $fName = 'MNT-PROOF-' . $id . '-' . date('Ymd-His') . '-' . rand(100, 999) . '.' . $ext;
            if (@file_put_contents($uploadDir . '/' . $fName, $decoded)) {
                $photoPath = 'uploads/maintenance/' . $fName;
            }
        }
    }

    // Determine target status
    $validStatuses = ['Scheduled', 'In Progress', 'Completed'];
    $newStatus = in_array($ticket_status, $validStatuses) ? $ticket_status : null;
    $mark_completed = (isset($_POST['mark_completed']) && (int)$_POST['mark_completed'] === 1) || ($newStatus === 'Completed');

    if ($mark_completed) {
        $newStatus = 'Completed';
    }

    // Fetch existing record to know current status and code
    $recRes = $conn->query("SELECT * FROM solar_maintenance_records WHERE id = {$id}");
    $mRec = $recRes ? $recRes->fetch_assoc() : null;
    if (!$mRec) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Record not found.']);
        exit;
    }

    $currentStatus = $mRec['status'];
    $targetStatus = $newStatus ?: $currentStatus;

    $startedAtSql = ($targetStatus === 'In Progress' && empty($mRec['started_at'])) ? ", started_at = NOW()" : "";
    $completedAtSql = "";
    if ($targetStatus === 'Completed') {
        $completedAtSql = ", completed_date = COALESCE(completed_date, CURDATE()), completed_at = COALESCE(completed_at, NOW())";
    }
    $photoSql = $photoPath ? ", completion_photo = '{$conn->real_escape_string($photoPath)}'" : "";

    $stmt = $conn->prepare("
        UPDATE solar_maintenance_records SET
            status = ?,
            inverter_status = ?,
            technician_notes = ?,
            recommendations = ?,
            voc_reading = ?,
            isc_reading = ?,
            ac_voltage = ?,
            soiling_condition = ?,
            checklist_json = ?
            {$startedAtSql}
            {$completedAtSql}
            {$photoSql}
        WHERE id = ?
    ");
    if (!$stmt) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param("sssssssssi", $targetStatus, $inverter_status, $technician_notes, $recommendations, $voc_reading, $isc_reading, $ac_voltage, $soiling_condition, $checklistJson, $id);
    $stmt->execute();
    $stmt->close();

    // Notify Admin when completed
    if ($targetStatus === 'Completed' && $currentStatus !== 'Completed') {
        $techName = $_SESSION['username'] ?? 'Field Technician';
        $uCheck = $conn->query("SELECT first_name, last_name FROM users WHERE id = " . (int)($_SESSION['user_id'] ?? 0));
        if ($uCheck && $uRow = $uCheck->fetch_assoc()) {
            $tFull = trim(($uRow['first_name'] ?? '') . ' ' . ($uRow['last_name'] ?? ''));
            if (!empty($tFull)) $techName = $tFull;
        }
        $adminNotifTitle = "O&M Completed: {$mRec['maintenance_code']}";
        $adminNotifMsg = "{$techName} completed maintenance for {$mRec['client_name']} ({$mRec['service_type']}). Voc: {$voc_reading}, Inverter: {$inverter_status}.";
        $nStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (1, ?, ?, 'maintenance_completed', 'maintenance.php')");
        if ($nStmt) {
            $nStmt->bind_param("ss", $adminNotifTitle, $adminNotifMsg);
            $nStmt->execute();
            $nStmt->close();
        }
    }

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'message' => ($targetStatus === 'Completed') 
            ? 'Inspection completed and signed off successfully!' 
            : 'Inspection findings and checklist updated successfully.',
        'status' => $targetStatus,
        'completion_photo' => $photoPath ?: ($mRec['completion_photo'] ?? null),
        'stats' => getMaintenanceStats($conn)
    ]);
    exit;
}

// ==============================================
// 4. DELETE MAINTENANCE RECORD (AJAX)
// ==============================================
if ($action === 'delete_maintenance') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid record ID.']);
        exit;
    }

    $mRes = $conn->query("SELECT maintenance_code FROM solar_maintenance_records WHERE id = {$id}");
    $m = $mRes ? $mRes->fetch_assoc() : null;
    if (!$m) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Record not found or already deleted.']);
        exit;
    }

    $code = $m['maintenance_code'];

    // Delete linked calendar events
    $escCode = $conn->real_escape_string($code);
    $conn->query("DELETE FROM calendar_events WHERE title LIKE '%{$escCode}%'");

    // Delete record
    $del = $conn->prepare("DELETE FROM solar_maintenance_records WHERE id = ?");
    if (!$del) {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
        exit;
    }
    $del->bind_param("i", $id);
    if ($del->execute()) {
        $del->close();
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => "Maintenance record #{$code} deleted successfully.",
            'deleted_id' => $id,
            'stats' => getMaintenanceStats($conn)
        ]);
    } else {
        $err = $del->error;
        $del->close();
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $err]);
    }
    exit;
}

// ==============================================
// 5. GET MAINTENANCE RECORD DETAILS FOR MODAL
// ==============================================
if ($action === 'get_details' || $action === 'get_maintenance') {
    $id = (int)($_GET['id'] ?? 0);
    $res = $conn->query("SELECT * FROM solar_maintenance_records WHERE id = {$id}");
    if ($res && $res->num_rows > 0) {
        $data = $res->fetch_assoc();
        $data['checklist'] = json_decode($data['checklist_json'] ?? '[]', true) ?: [];
        $data['assigned_crew'] = json_decode($data['assigned_crew_json'] ?? '[]', true) ?: [];
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => true, 'data' => $data]);
    } else {
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'message' => 'Record not found.']);
    }
    exit;
}

if (ob_get_length()) ob_clean();
echo json_encode(['success' => false, 'message' => 'Invalid action requested.']);
exit;

} catch (Throwable $e) {
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => false,
        'message' => 'Server Error: ' . $e->getMessage()
    ]);
    exit;
}
