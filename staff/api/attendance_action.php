<?php
// staff/api/attendance_action.php
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../conn/conn.php';
require_once __DIR__ . '/../../admin/api/solar_workflow_schema.php';

// Defensive schema check
ensureSolarWorkflowSchema($conn);

// 1. Authentication check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized session. Please log in again.'
    ]);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Crew Member';
$today = date('Y-m-d');
$nowTime = date('H:i:s');
$nowDateTime = date('Y-m-d H:i:s');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Ensure upload directory exists
$uploadDir = __DIR__ . '/../../uploads/attendance';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

// Helper to sanitize IP
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
    $clientIp = trim($parts[0]);
}

// ========================================================
// ACTION: TIME IN (PHOTO VERIFICATION MANDATORY)
// ========================================================
if ($action === 'time_in') {
    // Check if user already timed in today
    $checkStmt = $conn->prepare("SELECT id, time_in, time_out, time_in_photo FROM attendance WHERE user_id = ? AND attendance_date = ?");
    $checkStmt->bind_param("is", $userId, $today);
    $checkStmt->execute();
    $existingRes = $checkStmt->get_result();
    $existing = $existingRes->fetch_assoc();
    $checkStmt->close();

    if ($existing && !empty($existing['time_in'])) {
        echo json_encode([
            'success' => false,
            'message' => 'You have already clocked in today at ' . date('h:i A', strtotime($existing['time_in'])) . '.'
        ]);
        exit;
    }

    $photoPath = '';
    $photoSaved = false;

    // 1. Check for Base64 Webcam Snapshot
    if (!empty($_POST['photo_data'])) {
        $photoData = $_POST['photo_data'];
        
        // Strip data:image/...;base64, prefix if present
        if (preg_match('/^data:image\/(\w+);base64,/', $photoData, $type)) {
            $photoData = substr($photoData, strpos($photoData, ',') + 1);
            $ext = strtolower($type[1]);
            if ($ext === 'jpeg') $ext = 'jpg';
        } else {
            $ext = 'jpg';
        }

        $decodedImage = base64_decode($photoData);
        if ($decodedImage !== false && strlen($decodedImage) > 100) {
            $fileName = 'ATT-IN-' . $userId . '-' . date('Ymd-His') . '-' . rand(1000, 9999) . '.' . $ext;
            $fullFilePath = $uploadDir . '/' . $fileName;
            if (@file_put_contents($fullFilePath, $decodedImage)) {
                $photoPath = 'uploads/attendance/' . $fileName;
                $photoSaved = true;
            }
        }
    }

    // 2. Fallback: Check for Uploaded Photo File (Mobile Camera / File Input)
    if (!$photoSaved && isset($_FILES['photo_file']) && $_FILES['photo_file']['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES['photo_file']['tmp_name'];
        $originalName = $_FILES['photo_file']['name'];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];

        if (in_array($ext, $allowed)) {
            if ($ext === 'jpeg') $ext = 'jpg';
            $fileName = 'ATT-IN-' . $userId . '-' . date('Ymd-His') . '-' . rand(1000, 9999) . '.' . $ext;
            $fullFilePath = $uploadDir . '/' . $fileName;
            if (move_uploaded_file($fileTmp, $fullFilePath)) {
                $photoPath = 'uploads/attendance/' . $fileName;
                $photoSaved = true;
            }
        }
    }

    // STRICT VALIDATION: Photo is mandatory
    if (!$photoSaved || empty($photoPath)) {
        echo json_encode([
            'success' => false,
            'message' => 'Selfie photo verification is mandatory to clock in. Please capture your photo with the camera.'
        ]);
        exit;
    }

    $notes = trim($_POST['notes'] ?? '');
    $lat = trim($_POST['latitude'] ?? '');
    $lng = trim($_POST['longitude'] ?? '');
    if (!empty($lat) && !empty($lng)) {
        $gpsInfo = "GPS: {$lat}, {$lng}";
        $notes = !empty($notes) ? ($notes . " | " . $gpsInfo) : $gpsInfo;
    }

    // Defensive check for time_in_role and department_name columns
    $chkCol = $conn->query("SHOW COLUMNS FROM attendance LIKE 'time_in_role'");
    if ($chkCol && $chkCol->num_rows === 0) {
        $conn->query("ALTER TABLE attendance ADD COLUMN time_in_role VARCHAR(150) NULL AFTER work_type");
    }
    $chkDept = $conn->query("SHOW COLUMNS FROM attendance LIKE 'department_name'");
    if ($chkDept && $chkDept->num_rows === 0) {
        $conn->query("ALTER TABLE attendance ADD COLUMN department_name VARCHAR(150) NULL AFTER time_in_role");
    }

    $timeInRole = trim($_POST['time_in_role'] ?? '');
    $deptName = trim($_POST['department_name'] ?? '');

    // Flexible Work/Department Type
    $rawWorkType = trim($_POST['work_type'] ?? '');
    if (!empty($rawWorkType)) {
        $workType = substr(strip_tags($rawWorkType), 0, 100);
    } elseif (!empty($deptName)) {
        $workType = substr(strip_tags($deptName), 0, 100);
    } else {
        $workType = 'Field Operations';
    }

    // Calculate status: 8:01 AM onwards is considered LATE
    // If clocked in at or after 08:01:00, marked as 'Late', otherwise 'Present'
    $status = ($nowTime >= '08:01:00') ? 'Late' : 'Present';

    if ($existing) {
        // Record exists without time_in (e.g. pre-created)
        $updateStmt = $conn->prepare("
            UPDATE attendance 
            SET time_in = ?, time_in_datetime = ?, time_in_photo = ?, time_in_ip = ?, time_in_notes = ?, work_type = ?, time_in_role = ?, department_name = ?, status = ?
            WHERE id = ?
        ");
        $updateStmt->bind_param("sssssssssi", $nowTime, $nowDateTime, $photoPath, $clientIp, $notes, $workType, $timeInRole, $deptName, $status, $existing['id']);
        $success = $updateStmt->execute();
        $updateStmt->close();
    } else {
        // New record for today
        $insertStmt = $conn->prepare("
            INSERT INTO attendance 
            (user_id, attendance_date, time_in, time_in_datetime, time_in_photo, time_in_ip, time_in_notes, work_type, time_in_role, department_name, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insertStmt->bind_param("issssssssss", $userId, $today, $nowTime, $nowDateTime, $photoPath, $clientIp, $notes, $workType, $timeInRole, $deptName, $status);
        $success = $insertStmt->execute();
        $insertStmt->close();
    }

    if ($success) {
        echo json_encode([
            'success' => true,
            'message' => 'Clock-in successful at ' . date('h:i A') . ' under ' . (!empty($deptName) ? $deptName : $workType) . '! Your photo verification has been logged.',
            'time_in' => date('h:i A'),
            'time_in_raw' => $nowTime,
            'work_type' => $workType,
            'time_in_role' => $timeInRole,
            'department_name' => $deptName,
            'status' => $status,
            'photo_url' => $photoPath
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to record attendance in database: ' . $conn->error
        ]);
    }
    exit;
}

// ========================================================
// ACTION: TIME OUT
// ========================================================
if ($action === 'time_out') {
    $stmt = $conn->prepare("SELECT id, time_in, time_in_datetime, time_out, status, work_type FROM attendance WHERE user_id = ? AND attendance_date = ?");
    $stmt->bind_param("is", $userId, $today);
    $stmt->execute();
    $rec = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$rec || empty($rec['time_in'])) {
        echo json_encode([
            'success' => false,
            'message' => 'No active clock-in found for today. Please clock in first.'
        ]);
        exit;
    }

    if (!empty($rec['time_out'])) {
        echo json_encode([
            'success' => false,
            'message' => 'You have already clocked out for today at ' . date('h:i A', strtotime($rec['time_out'])) . '.'
        ]);
        exit;
    }

    // Optional time out photo
    $outPhotoPath = null;
    if (!empty($_POST['photo_data'])) {
        $photoData = $_POST['photo_data'];
        if (preg_match('/^data:image\/(\w+);base64,/', $photoData, $type)) {
            $photoData = substr($photoData, strpos($photoData, ',') + 1);
            $ext = strtolower($type[1]);
            if ($ext === 'jpeg') $ext = 'jpg';
        } else {
            $ext = 'jpg';
        }
        $decodedImage = base64_decode($photoData);
        if ($decodedImage !== false && strlen($decodedImage) > 100) {
            $fileName = 'ATT-OUT-' . $userId . '-' . date('Ymd-His') . '-' . rand(1000, 9999) . '.' . $ext;
            if (@file_put_contents($uploadDir . '/' . $fileName, $decodedImage)) {
                $outPhotoPath = 'uploads/attendance/' . $fileName;
            }
        }
    }

    $outNotes = trim($_POST['notes'] ?? '');

    // Calculate total hours
    $inDateTime = !empty($rec['time_in_datetime']) ? $rec['time_in_datetime'] : ($today . ' ' . $rec['time_in']);
    $inTs = strtotime($inDateTime);
    $outTs = strtotime($nowDateTime);
    $totalHours = round(max(0, ($outTs - $inTs)) / 3600, 2);

    // Shift Schedule: 8:00 AM - 5:00 PM (17:00:00 PST)
    // Regular out is 5:00 PM. Overtime begins strictly after 5:00 PM and counts per full hour.
    $shiftStartTs = strtotime($today . ' 08:00:00');
    $regularOutTs = strtotime($today . ' 17:00:00');
    $lunchStartTs = strtotime($today . ' 12:00:00');
    $lunchEndTs   = strtotime($today . ' 13:00:00');

    // Effective start for regular work hours (early clock-in before 8:00 AM starts at 8:00 AM)
    $effectiveInTs = max($inTs, $shiftStartTs);
    $effectiveOutTs = min($outTs, $regularOutTs);

    // Compute regular hours up to 5:00 PM
    $rawRegularSeconds = max(0, $effectiveOutTs - $effectiveInTs);
    if ($effectiveInTs <= $lunchStartTs && $effectiveOutTs >= $lunchEndTs) {
        // Standard 1-hour lunch break deduction (12:00 PM - 1:00 PM)
        $rawRegularSeconds = max(0, $rawRegularSeconds - 3600);
    }
    $regularHours = round(min(8.0, $rawRegularSeconds / 3600), 2);

    // Overtime: begins strictly after 5:00 PM and counts per full completed hour (floor)
    $overtimeHours = 0;
    if ($outTs > $regularOutTs) {
        $secondsAfter5 = $outTs - $regularOutTs;
        $overtimeHours = (int)floor($secondsAfter5 / 3600);
    }

    // Total shift billable hours: regular hours + credited overtime hours
    $totalHours = round($regularHours + $overtimeHours, 2);

    // Record undertime if clocked out before 5:00 PM
    if ($outTs < $regularOutTs) {
        $earlyMins = (int)round(($regularOutTs - $outTs) / 60);
        if ($earlyMins > 0) {
            $earlyTag = "Undertime: Left {$earlyMins}m before 5:00 PM regular out";
            $outNotes = !empty($outNotes) ? ($outNotes . " | " . $earlyTag) : $earlyTag;
        }
    }

    // Enforce strict 8:01 AM late cutoff: 8:01 AM onwards are strictly the only ones that count as Late
    $inTime = !empty($rec['time_in']) ? $rec['time_in'] : '';
    $isLateArrival = (!empty($inTime) && $inTime >= '08:01:00');
    if ($isLateArrival) {
        $currentStatus = 'Late';
    } elseif ($overtimeHours >= 1) {
        $currentStatus = 'Overtime';
    } elseif ($totalHours < 4.0 && $totalHours > 0) {
        $currentStatus = 'Half Day';
    } else {
        $currentStatus = 'Present';
    }

    $upStmt = $conn->prepare("
        UPDATE attendance 
        SET time_out = ?, time_out_datetime = ?, time_out_photo = ?, time_out_notes = ?, regular_hours = ?, overtime_hours = ?, total_hours = ?, status = ?
        WHERE id = ?
    ");
    $upStmt->bind_param("ssssdddsi", $nowTime, $nowDateTime, $outPhotoPath, $outNotes, $regularHours, $overtimeHours, $totalHours, $currentStatus, $rec['id']);
    $ok = $upStmt->execute();
    $upStmt->close();

    if ($ok) {
        $otMsg = ($overtimeHours > 0) ? " ({$overtimeHours} hr" . ($overtimeHours > 1 ? "s" : "") . " OT credited)" : "";
        echo json_encode([
            'success' => true,
            'message' => 'Clock-out successful at ' . date('h:i A') . '! Total shift: ' . number_format($totalHours, 2) . ' hrs' . $otMsg . '.',
            'time_out' => date('h:i A'),
            'total_hours' => $totalHours,
            'regular_hours' => $regularHours,
            'overtime_hours' => $overtimeHours,
            'status' => $currentStatus
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to save clock-out: ' . $conn->error
        ]);
    }
    exit;
}

// ========================================================
// ACTION: GET TODAY STATUS
// ========================================================
if ($action === 'get_today_status') {
    $stmt = $conn->prepare("SELECT * FROM attendance WHERE user_id = ? AND attendance_date = ?");
    $stmt->bind_param("is", $userId, $today);
    $stmt->execute();
    $todayRecord = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    echo json_encode([
        'success' => true,
        'today' => $today,
        'current_time' => date('h:i:s A'),
        'record' => $todayRecord
    ]);
    exit;
}

// ========================================================
// INVALID ACTION
// ========================================================
echo json_encode([
    'success' => false,
    'message' => 'Unknown action requested.'
]);
exit;
