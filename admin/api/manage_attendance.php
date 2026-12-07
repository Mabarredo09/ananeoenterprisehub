<?php
// admin/api/manage_attendance.php
// Robust AJAX endpoint for Admin Attendance Time Editing and Manual Logging

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// 1. Authentication & Role Check
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Administrator access required.']);
    exit;
}

require_once __DIR__ . '/../../conn/conn.php';
require_once __DIR__ . '/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

// Ensure database schema is up-to-date
ensureSolarWorkflowSchema($conn);

$action = trim($_POST['action'] ?? '');

/**
 * Helper to compute shift hours and punctuality status
 */
function computeShiftHoursAndStatus($dateStr, $timeInStr, $timeOutStr) {
    if (empty($timeInStr)) {
        return [
            'regular_hours' => 0.00,
            'overtime_hours' => 0,
            'total_hours' => 0.00,
            'status' => 'Present'
        ];
    }

    $isLate = ($timeInStr >= '08:01:00' || substr($timeInStr, 0, 5) >= '08:01');

    if (empty($timeOutStr)) {
        return [
            'regular_hours' => 0.00,
            'overtime_hours' => 0,
            'total_hours' => 0.00,
            'status' => $isLate ? 'Late' : 'Present'
        ];
    }

    $inTs = strtotime($dateStr . ' ' . $timeInStr);
    $outTs = strtotime($dateStr . ' ' . $timeOutStr);

    if ($outTs <= $inTs) {
        return [
            'regular_hours' => 0.00,
            'overtime_hours' => 0,
            'total_hours' => 0.00,
            'status' => $isLate ? 'Late' : 'Present'
        ];
    }

    // Shift Schedule: 8:00 AM - 5:00 PM (17:00:00 PST)
    $shiftStartTs = strtotime($dateStr . ' 08:00:00');
    $regularOutTs = strtotime($dateStr . ' 17:00:00');
    $lunchStartTs = strtotime($dateStr . ' 12:00:00');
    $lunchEndTs   = strtotime($dateStr . ' 13:00:00');

    $effectiveInTs  = max($inTs, $shiftStartTs);
    $effectiveOutTs = min($outTs, $regularOutTs);

    $rawRegularSeconds = max(0, $effectiveOutTs - $effectiveInTs);
    // Standard 1-hour lunch break deduction (12:00 PM - 1:00 PM) if shift spans lunch
    if ($effectiveInTs <= $lunchStartTs && $effectiveOutTs >= $lunchEndTs) {
        $rawRegularSeconds = max(0, $rawRegularSeconds - 3600);
    }
    $regularHours = round(min(8.0, $rawRegularSeconds / 3600), 2);

    // Overtime: begins strictly after 5:00 PM and counts per full completed hour (floor)
    $overtimeHours = 0;
    if ($outTs > $regularOutTs) {
        $secondsAfter5 = $outTs - $regularOutTs;
        $overtimeHours = (int)floor($secondsAfter5 / 3600);
    }

    $totalHours = round($regularHours + $overtimeHours, 2);

    // Determine punctuality / status
    $status = 'Present';
    if ($isLate) {
        $status = 'Late';
    } elseif ($overtimeHours >= 1) {
        $status = 'Overtime';
    } elseif ($totalHours > 0 && $totalHours < 4.0) {
        $status = 'Half Day';
    }

    return [
        'regular_hours' => $regularHours,
        'overtime_hours' => $overtimeHours,
        'total_hours' => $totalHours,
        'status' => $status
    ];
}

// -------------------------------------------------------------------------
// ACTION: EDIT ATTENDANCE RECORD
// -------------------------------------------------------------------------
if ($action === 'edit_time') {
    $attendanceId = (int)($_POST['attendance_id'] ?? 0);
    if ($attendanceId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid attendance record ID.']);
        exit;
    }

    // Verify record exists
    $stmt = $conn->prepare("SELECT * FROM attendance WHERE id = ?");
    $stmt->bind_param("i", $attendanceId);
    $stmt->execute();
    $recRes = $stmt->get_result();
    $existing = $recRes->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        echo json_encode(['success' => false, 'message' => 'Attendance record not found.']);
        exit;
    }

    $attendanceDate = $existing['attendance_date'];
    $timeInRaw  = trim($_POST['time_in'] ?? '');
    $timeOutRaw = trim($_POST['time_out'] ?? '');
    $deptName   = trim($_POST['department_name'] ?? '');
    $timeInRole = trim($_POST['time_in_role'] ?? '');
    $workType   = trim($_POST['work_type'] ?? '');
    if (empty($workType)) {
        $workType = !empty($deptName) ? $deptName : 'Field Operations';
    }
    $adminNotes = trim($_POST['admin_notes'] ?? '');
    $autoCalc   = isset($_POST['auto_calc']) && ($_POST['auto_calc'] === '1' || $_POST['auto_calc'] === 'true' || $_POST['auto_calc'] === true);

    // Format time strings (ensure HH:MM:SS)
    $timeIn = null;
    $timeInDatetime = null;
    if (!empty($timeInRaw)) {
        if (strlen($timeInRaw) === 5) $timeInRaw .= ':00';
        $timeIn = $timeInRaw;
        $timeInDatetime = $attendanceDate . ' ' . $timeIn;
    }

    $timeOut = null;
    $timeOutDatetime = null;
    if (!empty($timeOutRaw)) {
        if (strlen($timeOutRaw) === 5) $timeOutRaw .= ':00';
        $timeOut = $timeOutRaw;
        $timeOutDatetime = $attendanceDate . ' ' . $timeOut;
    }

    if ($autoCalc || !isset($_POST['regular_hours'])) {
        $computed = computeShiftHoursAndStatus($attendanceDate, $timeIn, $timeOut);
        $regularHours  = $computed['regular_hours'];
        $overtimeHours = $computed['overtime_hours'];
        $totalHours    = $computed['total_hours'];
        $status        = trim($_POST['status'] ?? '');
        if (empty($status) || $status === 'auto') {
            $status = $computed['status'];
        }
    } else {
        $regularHours  = round((float)($_POST['regular_hours'] ?? 0), 2);
        $overtimeHours = (int)($_POST['overtime_hours'] ?? 0);
        $totalHours    = round((float)($_POST['total_hours'] ?? ($regularHours + $overtimeHours)), 2);
        $status        = trim($_POST['status'] ?? 'Present');
    }

    // Allowed statuses
    $validStatuses = ['Present', 'Late', 'Half Day', 'Overtime', 'Incomplete'];
    if (!in_array($status, $validStatuses)) {
        $status = 'Present';
    }

    // Enforce strict 8:01 AM late rule: only 8:01 AM onwards count as Late
    $isLateTime = (!empty($timeIn) && ($timeIn >= '08:01:00' || substr($timeIn, 0, 5) >= '08:01'));
    if ($isLateTime) {
        $status = 'Late';
    } elseif ($status === 'Late') {
        $status = 'Present';
    }

    // Stamp admin update notes
    $adminUser = $_SESSION['username'] ?? 'Admin';
    $stamp = "[" . date('Y-m-d H:i') . " by {$adminUser}]";
    $finalAdminNotes = !empty($adminNotes) ? ($adminNotes . " " . $stamp) : ("Time adjusted " . $stamp);

    $upStmt = $conn->prepare("
        UPDATE attendance 
        SET time_in = ?,
            time_in_datetime = ?,
            time_out = ?,
            time_out_datetime = ?,
            work_type = ?,
            department_name = ?,
            time_in_role = ?,
            status = ?,
            regular_hours = ?,
            overtime_hours = ?,
            total_hours = ?,
            admin_notes = ?,
            admin_edited_at = NOW()
        WHERE id = ?
    ");

    if (!$upStmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $upStmt->bind_param(
        "ssssssssdddsi",
        $timeIn,
        $timeInDatetime,
        $timeOut,
        $timeOutDatetime,
        $workType,
        $deptName,
        $timeInRole,
        $status,
        $regularHours,
        $overtimeHours,
        $totalHours,
        $finalAdminNotes,
        $attendanceId
    );

    if ($upStmt->execute()) {
        $upStmt->close();
        echo json_encode([
            'success' => true,
            'message' => 'Attendance time updated successfully!',
            'data' => [
                'id' => $attendanceId,
                'time_in' => $timeIn ? date('h:i A', strtotime($timeIn)) : '--:--',
                'time_out' => $timeOut ? date('h:i A', strtotime($timeOut)) : '--:--',
                'status' => $status,
                'work_type' => $workType,
                'regular_hours' => $regularHours,
                'overtime_hours' => $overtimeHours,
                'total_hours' => $totalHours,
                'admin_notes' => $finalAdminNotes
            ]
        ]);
    } else {
        $err = $upStmt->error;
        $upStmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to save attendance: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: CREATE MANUAL ATTENDANCE LOG (ADD ATTENDANCE)
// -------------------------------------------------------------------------
if ($action === 'add_time') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $attendanceDate = trim($_POST['attendance_date'] ?? date('Y-m-d'));
    $timeInRaw  = trim($_POST['time_in'] ?? '08:00');
    $timeOutRaw = trim($_POST['time_out'] ?? '17:00');
    $deptName   = trim($_POST['department_name'] ?? '');
    $timeInRole = trim($_POST['time_in_role'] ?? '');
    $workType   = trim($_POST['work_type'] ?? '');
    if (empty($workType)) {
        $workType = !empty($deptName) ? $deptName : 'Field Operations';
    }
    $adminNotes = trim($_POST['admin_notes'] ?? 'Manual admin entry');
    $autoCalc   = isset($_POST['auto_calc']) && ($_POST['auto_calc'] === '1' || $_POST['auto_calc'] === 'true' || $_POST['auto_calc'] === true);

    if ($userId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please select an employee.']);
        exit;
    }

    if (empty($attendanceDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendanceDate)) {
        echo json_encode(['success' => false, 'message' => 'Valid attendance date is required (YYYY-MM-DD).']);
        exit;
    }

    // Check if attendance already exists for this user on this date
    $checkStmt = $conn->prepare("SELECT id FROM attendance WHERE user_id = ? AND attendance_date = ?");
    $checkStmt->bind_param("is", $userId, $attendanceDate);
    $checkStmt->execute();
    $existRes = $checkStmt->get_result();
    if ($existRow = $existRes->fetch_assoc()) {
        $checkStmt->close();
        echo json_encode([
            'success' => false, 
            'message' => 'An attendance record already exists for this employee on ' . $attendanceDate . '. Use the "Edit Time" button on their row instead.'
        ]);
        exit;
    }
    $checkStmt->close();

    // Format times
    $timeIn = null;
    $timeInDatetime = null;
    if (!empty($timeInRaw)) {
        if (strlen($timeInRaw) === 5) $timeInRaw .= ':00';
        $timeIn = $timeInRaw;
        $timeInDatetime = $attendanceDate . ' ' . $timeIn;
    }

    $timeOut = null;
    $timeOutDatetime = null;
    if (!empty($timeOutRaw)) {
        if (strlen($timeOutRaw) === 5) $timeOutRaw .= ':00';
        $timeOut = $timeOutRaw;
        $timeOutDatetime = $attendanceDate . ' ' . $timeOut;
    }

    if ($autoCalc || !isset($_POST['regular_hours'])) {
        $computed = computeShiftHoursAndStatus($attendanceDate, $timeIn, $timeOut);
        $regularHours  = $computed['regular_hours'];
        $overtimeHours = $computed['overtime_hours'];
        $totalHours    = $computed['total_hours'];
        $status        = trim($_POST['status'] ?? '');
        if (empty($status) || $status === 'auto') {
            $status = $computed['status'];
        }
    } else {
        $regularHours  = round((float)($_POST['regular_hours'] ?? 0), 2);
        $overtimeHours = (int)($_POST['overtime_hours'] ?? 0);
        $totalHours    = round((float)($_POST['total_hours'] ?? ($regularHours + $overtimeHours)), 2);
        $status        = trim($_POST['status'] ?? 'Present');
    }

    $validStatuses = ['Present', 'Late', 'Half Day', 'Overtime', 'Incomplete'];
    if (!in_array($status, $validStatuses)) $status = 'Present';

    // Enforce strict 8:01 AM late rule: only 8:01 AM onwards count as Late
    $isLateTime = (!empty($timeIn) && ($timeIn >= '08:01:00' || substr($timeIn, 0, 5) >= '08:01'));
    if ($isLateTime) {
        $status = 'Late';
    } elseif ($status === 'Late') {
        $status = 'Present';
    }

    $adminUser = $_SESSION['username'] ?? 'Admin';
    $stamp = "[" . date('Y-m-d H:i') . " created by {$adminUser}]";
    $finalAdminNotes = !empty($adminNotes) ? ($adminNotes . " " . $stamp) : ("Created by Admin " . $stamp);

    $insStmt = $conn->prepare("
        INSERT INTO attendance (
            user_id, attendance_date, time_in, time_in_datetime, time_out, time_out_datetime,
            work_type, department_name, time_in_role, status, regular_hours, overtime_hours, total_hours, admin_notes, admin_edited_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");

    if (!$insStmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $insStmt->bind_param(
        "isssssssssddds",
        $userId,
        $attendanceDate,
        $timeIn,
        $timeInDatetime,
        $timeOut,
        $timeOutDatetime,
        $workType,
        $deptName,
        $timeInRole,
        $status,
        $regularHours,
        $overtimeHours,
        $totalHours,
        $finalAdminNotes
    );

    if ($insStmt->execute()) {
        $newId = $insStmt->insert_id;
        $insStmt->close();
        echo json_encode([
            'success' => true,
            'message' => 'Attendance record created successfully!',
            'id' => $newId
        ]);
    } else {
        $err = $insStmt->error;
        $insStmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to create record: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: DELETE ATTENDANCE LOG
// -------------------------------------------------------------------------
if ($action === 'delete_record') {
    $attendanceId = (int)($_POST['attendance_id'] ?? 0);
    if ($attendanceId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid attendance record ID.']);
        exit;
    }

    $delStmt = $conn->prepare("DELETE FROM attendance WHERE id = ?");
    $delStmt->bind_param("i", $attendanceId);
    if ($delStmt->execute()) {
        $delStmt->close();
        echo json_encode(['success' => true, 'message' => 'Attendance record removed successfully.']);
    } else {
        $err = $delStmt->error;
        $delStmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to delete record: ' . $err]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action requested.']);
