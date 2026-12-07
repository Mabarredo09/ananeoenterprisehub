<?php
// admin/api/manage_payroll.php
// Robust AJAX endpoint for Weekly Employee Payslips & Dual Rate Management (Solar vs Construction)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// 1. Authentication Check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}

require_once __DIR__ . '/../../conn/conn.php';
require_once __DIR__ . '/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$isAdmin = (isset($_SESSION['role']) && strtolower(trim($_SESSION['role'])) === 'admin');
$currentUserId = (int)$_SESSION['user_id'];
$action = trim($_POST['action'] ?? $_GET['action'] ?? '');

// -------------------------------------------------------------------------
// ACTION: UPDATE EMPLOYEE WAGE RATES (SOLAR VS CONSTRUCTION)
// -------------------------------------------------------------------------
if ($action === 'update_employee_rates' || $action === 'update_employee_department_rates') {
    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized: Only administrators can update employee wage rates.']);
        exit;
    }

    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid employee ID.']);
        exit;
    }

    // Fetch user current record
    $uQ = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $uQ->bind_param("i", $userId);
    $uQ->execute();
    $userData = $uQ->get_result()->fetch_assoc();
    $uQ->close();

    if (!$userData) {
        echo json_encode(['success' => false, 'message' => 'Employee not found.']);
        exit;
    }

    // Fetch all company departments
    $allDepts = [];
    $dRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
    if ($dRes) {
        while ($d = $dRes->fetch_assoc()) {
            $allDepts[(int)$d['id']] = $d['name'];
        }
    }

    $solarRate = (float)($_POST['solar_daily_rate'] ?? 0);
    $constRate = (float)($_POST['construction_daily_rate'] ?? 0);

    // Existing department rates
    $ratesMap = [];
    if (!empty($userData['department_rates_json'])) {
        $existing = json_decode($userData['department_rates_json'], true);
        if (is_array($existing)) $ratesMap = $existing;
    }

    // Check for posted department rates
    $deptRatesInput = $_POST['department_rates'] ?? null;
    if (!empty($deptRatesInput)) {
        if (is_string($deptRatesInput)) {
            $parsed = json_decode($deptRatesInput, true);
            if (is_array($parsed)) $deptRatesInput = $parsed;
        }
        if (is_array($deptRatesInput)) {
            if (isset($_POST['replace_all_rates']) && $_POST['replace_all_rates'] == '1') {
                $ratesMap = [];
            }
            foreach ($deptRatesInput as $k => $v) {
                if (is_array($v) && isset($v['dept_id'])) {
                    $dId = (int)$v['dept_id'];
                    $rVal = round((float)($v['rate'] ?? 0), 2);
                    if ($dId > 0 && $rVal > 0) {
                        $ratesMap[(string)$dId] = $rVal;
                    }
                } else {
                    $rVal = round((float)$v, 2);
                    if ($rVal > 0) {
                        $ratesMap[(string)$k] = $rVal;
                    }
                }
            }
        }
    }

    // Direct single department add/update support
    if (isset($_POST['add_dept_id']) && isset($_POST['add_dept_rate'])) {
        $addId = (int)$_POST['add_dept_id'];
        $addRate = round((float)$_POST['add_dept_rate'], 2);
        if ($addId > 0 && $addRate > 0) {
            $ratesMap[(string)$addId] = $addRate;
        }
    }

    // If specific solar or construction rate was supplied directly, update them into the map
    if ($solarRate > 0) {
        $primaryId = (int)$userData['department_id'];
        if ($primaryId > 0) {
            $ratesMap[(string)$primaryId] = $solarRate;
        }
    }
    if ($constRate > 0) {
        foreach ($allDepts as $dId => $dName) {
            if (stripos($dName, 'civil') !== false || stripos($dName, 'construct') !== false) {
                $ratesMap[(string)$dId] = $constRate;
            }
        }
    }

    // Derive solar_daily_rate and construction_daily_rate for backwards compatibility
    if ($solarRate <= 0) {
        foreach ($ratesMap as $dKey => $rVal) {
            $dName = is_numeric($dKey) ? ($allDepts[(int)$dKey] ?? '') : $dKey;
            if (stripos($dName, 'civil') === false && stripos($dName, 'construct') === false) {
                $solarRate = (float)$rVal;
                break;
            }
        }
        if ($solarRate <= 0) $solarRate = (float)($userData['solar_daily_rate'] ?? 650.00);
    }

    if ($constRate <= 0) {
        foreach ($ratesMap as $dKey => $rVal) {
            $dName = is_numeric($dKey) ? ($allDepts[(int)$dKey] ?? '') : $dKey;
            if (stripos($dName, 'civil') !== false || stripos($dName, 'construct') !== false) {
                $constRate = (float)$rVal;
                break;
            }
        }
        if ($constRate <= 0) $constRate = (float)($userData['construction_daily_rate'] ?? 750.00);
    }

    // Sync assigned departments with ratesMap
    $assignedDeptIds = !empty($userData['assigned_departments']) ? array_filter(array_map('intval', explode(',', $userData['assigned_departments']))) : [];
    if (!empty($userData['department_id']) && !in_array((int)$userData['department_id'], $assignedDeptIds)) {
        $assignedDeptIds[] = (int)$userData['department_id'];
    }
    foreach ($ratesMap as $dKey => $rVal) {
        if (is_numeric($dKey)) {
            $nid = (int)$dKey;
            if ($nid > 0 && !in_array($nid, $assignedDeptIds) && isset($allDepts[$nid])) {
                $assignedDeptIds[] = $nid;
            }
        }
    }
    $newAssignedStr = implode(',', $assignedDeptIds);
    $deptRatesJson = !empty($ratesMap) ? json_encode($ratesMap) : null;

    $stmt = $conn->prepare("UPDATE users SET solar_daily_rate = ?, construction_daily_rate = ?, daily_rate = ?, department_rates_json = ?, assigned_departments = ? WHERE id = ?");
    $stmt->bind_param("dddssi", $solarRate, $constRate, $solarRate, $deptRatesJson, $newAssignedStr, $userId);

    if ($stmt->execute()) {
        $stmt->close();
        $userData['department_rates_json'] = $deptRatesJson;
        $userData['assigned_departments'] = $newAssignedStr;
        $userData['solar_daily_rate'] = $solarRate;
        $userData['construction_daily_rate'] = $constRate;
        $resolvedRates = getEmployeeDepartmentRates($conn, $userData, $allDepts);

        echo json_encode([
            'success' => true,
            'message' => 'Department daily wage rates updated successfully!',
            'data' => [
                'user_id' => $userId,
                'solar_daily_rate' => $solarRate,
                'construction_daily_rate' => $constRate,
                'department_rates' => $resolvedRates
            ]
        ]);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to save rates: ' . $err]);
    }
    exit;
}

// Helper to generate next unique Weekly Payslip Number (PAY-WXX-001)
function generateWeeklyPayslipNumber($conn, $dateStr) {
    $weekNum = date('W', strtotime($dateStr));
    $prefix = "PAY-W{$weekNum}-";
    $res = $conn->query("SELECT payslip_number FROM employee_payslips WHERE payslip_number LIKE '{$prefix}%' ORDER BY id DESC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $lastSeq = (int)substr($row['payslip_number'], strlen($prefix));
        $nextSeq = $lastSeq + 1;
    } else {
        $nextSeq = 1;
    }
    return $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
}

// -------------------------------------------------------------------------
// ACTION: FETCH ATTENDANCE SUMMARY WITH SOLAR & CONSTRUCTION SPLIT
// -------------------------------------------------------------------------
if ($action === 'fetch_attendance_summary') {
    $userId = (int)($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
    $startDate = trim($_POST['start_date'] ?? $_GET['start_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? $_GET['end_date'] ?? '');

    if ($userId <= 0 || empty($startDate) || empty($endDate)) {
        echo json_encode(['success' => false, 'message' => 'Employee and weekly date range are required.']);
        exit;
    }

    // Fetch user rates & dynamic department rates
    $uStmt = $conn->prepare("
        SELECT u.*, d.name AS dept_name 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        WHERE u.id = ?
    ");
    $uStmt->bind_param("i", $userId);
    $uStmt->execute();
    $user = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'Employee record not found.']);
        exit;
    }

    $solarRate = (float)($user['solar_daily_rate'] ?? 650.00);
    $constructionRate = (float)($user['construction_daily_rate'] ?? 750.00);
    if ($solarRate <= 0) $solarRate = 650.00;
    if ($constructionRate <= 0) $constructionRate = 750.00;

    $userDeptRates = getEmployeeDepartmentRates($conn, $user);

    // Cross-reference attendance records dynamically grouped by department
    $attStmt = $conn->prepare("
        SELECT attendance_date, work_type, department_name, total_hours, regular_hours, overtime_hours
        FROM attendance 
        WHERE user_id = ? 
          AND attendance_date BETWEEN ? AND ? 
          AND time_in IS NOT NULL
        ORDER BY attendance_date ASC
    ");
    $attStmt->bind_param("iss", $userId, $startDate, $endDate);
    $attStmt->execute();
    $attRowsRes = $attStmt->get_result();
    $attRows = [];
    while ($ar = $attRowsRes->fetch_assoc()) {
        $attRows[] = $ar;
    }
    $attStmt->close();

    $deptDayCounts = [];
    $seenDates = [];
    $overtimeHours = 0.0;
    $solarDays = 0.0;
    $constructionDays = 0.0;

    foreach ($attRows as $row) {
        $date = $row['attendance_date'];
        if (in_array($date, $seenDates)) continue;
        $seenDates[] = $date;

        $overtimeHours += (float)($row['overtime_hours'] ?? 0);

        // Determine department logged for that day
        $dept = !empty($row['department_name']) ? trim($row['department_name']) : (!empty($row['work_type']) ? trim($row['work_type']) : 'Field Operations');
        if (empty($dept)) $dept = 'Field Operations';

        if (!isset($deptDayCounts[$dept])) {
            $deptDayCounts[$dept] = 0.0;
        }
        $deptDayCounts[$dept] += 1.0;

        $isConst = (stripos($dept, 'civil') !== false || stripos($dept, 'construct') !== false);
        if ($isConst) {
            $constructionDays += 1.0;
        } else {
            $solarDays += 1.0;
        }
    }

    $totalDaysWorked = count($seenDates);
    $departmentBreakdown = [];
    $basicPay = 0.0;
    $solarBasicPay = 0.0;
    $constructionBasicPay = 0.0;

    foreach ($deptDayCounts as $dName => $days) {
        $rate = resolveRateForDepartmentName($userDeptRates, $dName, $solarRate);
        $pay = round($days * $rate, 2);
        $basicPay += $pay;

        $isConst = (stripos($dName, 'civil') !== false || stripos($dName, 'construct') !== false);
        if ($isConst) {
            $constructionBasicPay += $pay;
        } else {
            $solarBasicPay += $pay;
        }

        $departmentBreakdown[] = [
            'department' => $dName,
            'days' => $days,
            'rate' => $rate,
            'pay' => $pay
        ];
    }

    // Hourly rate for overtime: straight hourly rate on primary rate (no multiplier)
    $primaryRate = !empty($userDeptRates) ? (float)$userDeptRates[0]['rate'] : $solarRate;
    $hourlyRate = round($primaryRate / 8, 2);
    $overtimePay = round($overtimeHours * $hourlyRate, 2);

    $suggestedAllowance = 0.00;
    $grossPay = round($basicPay + $overtimePay, 2);
    $totalDeductions = 0.00;
    $netPay = $grossPay;

    echo json_encode([
        'success' => true,
        'data' => [
            'user_id' => $userId,
            'employee_name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username'],
            'position' => $user['position'] ?? 'Solar Technician',
            'department' => $user['dept_name'] ?? 'Operations',
            'solar_daily_rate' => $solarRate,
            'construction_daily_rate' => $constructionRate,
            'department_rates' => $userDeptRates,
            'department_breakdown' => $departmentBreakdown,
            'payment_method' => $user['payment_method'] ?? 'Bank Transfer',
            'bank_name' => $user['bank_name'] ?? 'BDO Unibank',
            'account_number' => $user['bank_account_no'] ?? '',
            'attendance_summary' => [
                'solar_days' => $solarDays,
                'construction_days' => $constructionDays,
                'total_days' => $totalDaysWorked,
                'overtime_hours' => $overtimeHours
            ],
            'calculated' => [
                'solar_basic_pay' => $solarBasicPay,
                'construction_basic_pay' => $constructionBasicPay,
                'basic_pay' => $basicPay,
                'overtime_pay' => $overtimePay,
                'allowances' => $suggestedAllowance,
                'hazard_pay' => 0.00,
                'bonuses' => 0.00,
                'gross_pay' => $grossPay,
                'total_deductions' => 0.00,
                'net_pay' => $netPay
            ]
        ]
    ]);
    exit;
}

// -------------------------------------------------------------------------
// ACTION: GET PAYSLIP DETAILS (VIEW / PRINT)
// -------------------------------------------------------------------------
if ($action === 'get_payslip') {
    $payslipId = (int)($_POST['payslip_id'] ?? $_GET['payslip_id'] ?? 0);
    if ($payslipId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid payslip ID.']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT p.*, 
               u.username, u.first_name, u.middle_name, u.last_name, u.email, u.phone_number,
               u.position AS user_position, u.role AS user_role,
               u.solar_daily_rate AS profile_solar_rate,
               u.construction_daily_rate AS profile_const_rate,
               d.name AS dept_name
        FROM employee_payslips p
        JOIN users u ON p.user_id = u.id
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE p.id = ?
    ");
    $stmt->bind_param("i", $payslipId);
    $stmt->execute();
    $payslip = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payslip) {
        echo json_encode(['success' => false, 'message' => 'Payslip record not found.']);
        exit;
    }

    if (!$isAdmin && (int)$payslip['user_id'] !== $currentUserId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied. You can only view your own payslips.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'data' => $payslip
    ]);
    exit;
}

// REST OF ACTIONS ARE ADMIN ONLY
if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Administrator privileges required.']);
    exit;
}

// -------------------------------------------------------------------------
// ACTION: GET ALL EMPLOYEE WAGE RATES & DEPARTMENT BREAKDOWNS
// -------------------------------------------------------------------------
if ($action === 'get_employee_rates') {
    $allDeptsCache = [];
    $dRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
    if ($dRes) {
        while ($d = $dRes->fetch_assoc()) {
            $allDeptsCache[(int)$d['id']] = $d['name'];
        }
    }

    $res = $conn->query("
        SELECT u.id, u.username, u.first_name, u.last_name, u.position, 
               COALESCE(u.solar_daily_rate, 650.00) AS solar_daily_rate,
               COALESCE(u.construction_daily_rate, 750.00) AS construction_daily_rate,
               u.daily_rate, u.department_id, u.assigned_departments, u.department_rates_json,
               u.payment_method, u.bank_name, u.bank_account_no,
               d.name AS dept_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE u.status = 'active' AND u.role != 'admin'
        ORDER BY u.first_name ASC, u.last_name ASC
    ");
    $employees = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $r['department_rates'] = getEmployeeDepartmentRates($conn, $r, $allDeptsCache);
            $employees[] = $r;
        }
    }
    echo json_encode(['success' => true, 'data' => $employees, 'company_departments' => $allDeptsCache]);
    exit;
}

// -------------------------------------------------------------------------
// ACTION: CREATE SINGLE WEEKLY PAYSLIP
// -------------------------------------------------------------------------
if ($action === 'create_payslip') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $periodStart = trim($_POST['payroll_period_start'] ?? '');
    $periodEnd = trim($_POST['payroll_period_end'] ?? '');
    $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));

    if ($userId <= 0 || empty($periodStart) || empty($periodEnd) || empty($paymentDate)) {
        echo json_encode(['success' => false, 'message' => 'All mandatory fields (Employee, Weekly Period, Payment Date) are required.']);
        exit;
    }

    $solarDays = round((float)($_POST['solar_days_worked'] ?? 0), 2);
    $solarRate = round((float)($_POST['solar_daily_rate'] ?? 650.00), 2);
    $solarPay = round((float)($_POST['solar_basic_pay'] ?? ($solarDays * $solarRate)), 2);

    $constructionDays = round((float)($_POST['construction_days_worked'] ?? 0), 2);
    $constructionRate = round((float)($_POST['construction_daily_rate'] ?? 750.00), 2);
    $constructionPay = round((float)($_POST['construction_basic_pay'] ?? ($constructionDays * $constructionRate)), 2);

    $totalDaysWorked = $solarDays + $constructionDays;
    $basicPay = round((float)($_POST['basic_pay'] ?? ($solarPay + $constructionPay)), 2);

    $overtimeHours = round((float)($_POST['overtime_hours'] ?? 0), 2);
    $overtimePay = round((float)($_POST['overtime_pay'] ?? 0), 2);
    $allowances = 0.00; // Site & meal allowances removed
    $hazardPay = round((float)($_POST['hazard_pay'] ?? 0), 2);
    $bonuses = round((float)($_POST['bonuses'] ?? 0), 2);

    // GROSS & NET (ZERO REDUCTIONS)
    $grossPay = round($basicPay + $overtimePay + $hazardPay + $bonuses, 2);
    $totalDeductions = 0.00;
    $netPay = $grossPay;

    $paymentMethod = in_array($_POST['payment_method'] ?? '', ['Bank Transfer', 'GCash', 'Cash', 'Check']) ? $_POST['payment_method'] : 'Bank Transfer';
    $bankName = trim($_POST['bank_name'] ?? 'BDO Unibank');
    $accountNumber = trim($_POST['account_number'] ?? '');
    $status = in_array($_POST['status'] ?? '', ['Draft', 'Approved', 'Paid']) ? $_POST['status'] : 'Draft';
    $remarks = trim($_POST['remarks'] ?? '');

    $payslipNum = generateWeeklyPayslipNumber($conn, $paymentDate);

    $deptBreakdownJson = null;
    if (!empty($_POST['department_breakdown_json'])) {
        $deptBreakdownJson = is_string($_POST['department_breakdown_json']) ? trim($_POST['department_breakdown_json']) : json_encode($_POST['department_breakdown_json']);
    } elseif (!empty($_POST['department_breakdown']) && is_array($_POST['department_breakdown'])) {
        $deptBreakdownJson = json_encode($_POST['department_breakdown']);
    }

    $insStmt = $conn->prepare("
        INSERT INTO employee_payslips (
            payslip_number, user_id, payroll_period_start, payroll_period_end, payment_date, payroll_cycle,
            rate_type, daily_rate,
            solar_days_worked, solar_daily_rate, solar_basic_pay,
            construction_days_worked, construction_daily_rate, construction_basic_pay,
            days_worked, regular_hours, overtime_hours,
            basic_pay, overtime_pay, allowances, hazard_pay, bonuses, gross_pay,
            late_count, late_deductions, sss_deduction, philhealth_deduction, pagibig_deduction,
            withholding_tax, cash_advance, other_deductions, total_deductions, net_pay,
            payment_method, bank_name, account_number, status, remarks, department_breakdown_json, created_by
        ) VALUES (
            ?, ?, ?, ?, ?, 'Weekly',
            'Daily', ?,
            ?, ?, ?,
            ?, ?, ?,
            ?, ?, ?,
            ?, ?, ?, ?, ?, ?,
            0, 0, 0, 0, 0,
            0, 0, 0, 0, ?,
            ?, ?, ?, ?, ?, ?, ?
        )
    ");

    if (!$insStmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $regularHours = $totalDaysWorked * 8;
    $insStmt->bind_param(
        "sisssdddddddddddddddddssssssi",
        $payslipNum, $userId, $periodStart, $periodEnd, $paymentDate,
        $solarRate,
        $solarDays, $solarRate, $solarPay,
        $constructionDays, $constructionRate, $constructionPay,
        $totalDaysWorked, $regularHours, $overtimeHours,
        $basicPay, $overtimePay, $allowances, $hazardPay, $bonuses, $grossPay,
        $netPay,
        $paymentMethod, $bankName, $accountNumber, $status, $remarks, $deptBreakdownJson, $currentUserId
    );

    if ($insStmt->execute()) {
        $insStmt->close();
        echo json_encode([
            'success' => true,
            'message' => "Weekly payslip {$payslipNum} created successfully (Net: ₱" . number_format($netPay, 2) . ")!",
            'payslip_number' => $payslipNum
        ]);
    } else {
        $err = $insStmt->error;
        $insStmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to create payslip: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: UPDATE PAYSLIP
// -------------------------------------------------------------------------
if ($action === 'update_payslip') {
    $payslipId = (int)($_POST['payslip_id'] ?? 0);
    if ($payslipId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid payslip ID.']);
        exit;
    }

    $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $solarDays = round((float)($_POST['solar_days_worked'] ?? 0), 2);
    $solarRate = round((float)($_POST['solar_daily_rate'] ?? 650.00), 2);
    $solarPay = round((float)($_POST['solar_basic_pay'] ?? ($solarDays * $solarRate)), 2);

    $constructionDays = round((float)($_POST['construction_days_worked'] ?? 0), 2);
    $constructionRate = round((float)($_POST['construction_daily_rate'] ?? 750.00), 2);
    $constructionPay = round((float)($_POST['construction_basic_pay'] ?? ($constructionDays * $constructionRate)), 2);

    $totalDays = $solarDays + $constructionDays;
    $basicPay = round((float)($_POST['basic_pay'] ?? ($solarPay + $constructionPay)), 2);

    $overtimeHours = round((float)($_POST['overtime_hours'] ?? 0), 2);
    $overtimePay = round((float)($_POST['overtime_pay'] ?? 0), 2);
    $allowances = 0.00; // Site & meal allowances removed
    $hazardPay = round((float)($_POST['hazard_pay'] ?? 0), 2);
    $bonuses = round((float)($_POST['bonuses'] ?? 0), 2);

    // No reductions
    $grossPay = round($basicPay + $overtimePay + $hazardPay + $bonuses, 2);
    $totalDeductions = 0.00;
    $netPay = $grossPay;

    $paymentMethod = in_array($_POST['payment_method'] ?? '', ['Bank Transfer', 'GCash', 'Cash', 'Check']) ? $_POST['payment_method'] : 'Bank Transfer';
    $bankName = trim($_POST['bank_name'] ?? 'BDO Unibank');
    $accountNumber = trim($_POST['account_number'] ?? '');
    $status = in_array($_POST['status'] ?? '', ['Draft', 'Approved', 'Paid']) ? $_POST['status'] : 'Draft';
    $remarks = trim($_POST['remarks'] ?? '');

    $deptBreakdownJson = null;
    if (!empty($_POST['department_breakdown_json'])) {
        $deptBreakdownJson = is_string($_POST['department_breakdown_json']) ? trim($_POST['department_breakdown_json']) : json_encode($_POST['department_breakdown_json']);
    } elseif (!empty($_POST['department_breakdown']) && is_array($_POST['department_breakdown'])) {
        $deptBreakdownJson = json_encode($_POST['department_breakdown']);
    }

    $upStmt = $conn->prepare("
        UPDATE employee_payslips SET
            payment_date = ?,
            solar_days_worked = ?,
            solar_daily_rate = ?,
            solar_basic_pay = ?,
            construction_days_worked = ?,
            construction_daily_rate = ?,
            construction_basic_pay = ?,
            days_worked = ?,
            overtime_hours = ?,
            basic_pay = ?,
            overtime_pay = ?,
            allowances = ?,
            hazard_pay = ?,
            bonuses = ?,
            gross_pay = ?,
            total_deductions = 0.00,
            late_deductions = 0.00,
            sss_deduction = 0.00,
            philhealth_deduction = 0.00,
            pagibig_deduction = 0.00,
            net_pay = ?,
            payment_method = ?,
            bank_name = ?,
            account_number = ?,
            status = ?,
            remarks = ?,
            department_breakdown_json = COALESCE(?, department_breakdown_json)
        WHERE id = ?
    ");

    if (!$upStmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $upStmt->bind_param(
        "sdddddddddddddddssssssi",
        $paymentDate,
        $solarDays, $solarRate, $solarPay,
        $constructionDays, $constructionRate, $constructionPay,
        $totalDays, $overtimeHours,
        $basicPay, $overtimePay, $allowances, $hazardPay, $bonuses, $grossPay,
        $netPay,
        $paymentMethod, $bankName, $accountNumber, $status, $remarks, $deptBreakdownJson,
        $payslipId
    );

    if ($upStmt->execute()) {
        $upStmt->close();
        echo json_encode(['success' => true, 'message' => 'Weekly payslip updated successfully!']);
    } else {
        $err = $upStmt->error;
        $upStmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to update: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: UPDATE STATUS (APPROVE / PAID)
// -------------------------------------------------------------------------
if ($action === 'update_status') {
    $payslipId = (int)($_POST['payslip_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? '');

    if ($payslipId <= 0 || !in_array($newStatus, ['Draft', 'Approved', 'Paid'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE employee_payslips SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $newStatus, $payslipId);
    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => "Payslip marked as {$newStatus}!"]);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: BATCH UPDATE STATUS (DISBURSE / APPROVE MULTIPLE)
// -------------------------------------------------------------------------
if ($action === 'batch_update_status') {
    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized: Administrator privileges required.']);
        exit;
    }

    $rawIds = $_POST['payslip_ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = explode(',', (string)$rawIds);
    }
    $ids = array_filter(array_map('intval', $rawIds), function($id) { return $id > 0; });
    $newStatus = trim($_POST['status'] ?? '');

    if (empty($ids) || !in_array($newStatus, ['Draft', 'Approved', 'Paid'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid payslip IDs or status parameter.']);
        exit;
    }

    $inClause = implode(',', $ids);
    $stmt = $conn->prepare("UPDATE employee_payslips SET status = ? WHERE id IN ($inClause)");
    $stmt->bind_param("s", $newStatus);
    if ($stmt->execute()) {
        $affected = $stmt->affected_rows;
        $stmt->close();
        echo json_encode(['success' => true, 'message' => "Successfully marked {$affected} payslip(s) as {$newStatus}!"]);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to update batch: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: DELETE PAYSLIP
// -------------------------------------------------------------------------
if ($action === 'delete_payslip') {
    $payslipId = (int)($_POST['payslip_id'] ?? 0);
    if ($payslipId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM employee_payslips WHERE id = ?");
    $stmt->bind_param("i", $payslipId);
    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Payslip deleted successfully.']);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed: ' . $err]);
    }
    exit;
}

// -------------------------------------------------------------------------
// ACTION: APPROVE ALL PAYSLIPS
// -------------------------------------------------------------------------
if ($action === 'approve_all_payslips') {
    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized: Administrator privileges required.']);
        exit;
    }

    $periodStart = trim($_POST['start_date'] ?? '');
    $periodEnd   = trim($_POST['end_date'] ?? '');
    $targetIds   = $_POST['payslip_ids'] ?? [];

    if (!empty($targetIds)) {
        if (!is_array($targetIds)) $targetIds = explode(',', (string)$targetIds);
        $ids = array_filter(array_map('intval', $targetIds), function($id) { return $id > 0; });
        if (!empty($ids)) {
            $inClause = implode(',', $ids);
            $conn->query("UPDATE employee_payslips SET status = 'Approved' WHERE id IN ($inClause) AND status != 'Paid'");
            $affected = $conn->affected_rows;
            echo json_encode(['success' => true, 'message' => "Successfully approved {$affected} payslip(s)!"]);
            exit;
        }
    }

    if (!empty($periodStart) && !empty($periodEnd)) {
        $stmt = $conn->prepare("UPDATE employee_payslips SET status = 'Approved' WHERE status = 'Draft' AND payroll_period_start >= ? AND payroll_period_end <= ?");
        $stmt->bind_param("ss", $periodStart, $periodEnd);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
    } else {
        $conn->query("UPDATE employee_payslips SET status = 'Approved' WHERE status = 'Draft'");
        $affected = $conn->affected_rows;
    }

    echo json_encode(['success' => true, 'message' => "Successfully approved {$affected} draft payslip(s)!"]);
    exit;
}

// -------------------------------------------------------------------------
// ACTION: DELETE ALL PAYSLIPS
// -------------------------------------------------------------------------
if ($action === 'delete_all_payslips') {
    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized: Administrator privileges required.']);
        exit;
    }

    $periodStart = trim($_POST['start_date'] ?? '');
    $periodEnd   = trim($_POST['end_date'] ?? '');
    $targetIds   = $_POST['payslip_ids'] ?? [];

    if (!empty($targetIds)) {
        if (!is_array($targetIds)) $targetIds = explode(',', (string)$targetIds);
        $ids = array_filter(array_map('intval', $targetIds), function($id) { return $id > 0; });
        if (!empty($ids)) {
            $inClause = implode(',', $ids);
            $conn->query("DELETE FROM employee_payslips WHERE id IN ($inClause)");
            $affected = $conn->affected_rows;
            echo json_encode(['success' => true, 'message' => "Successfully deleted {$affected} selected payslip(s)."]);
            exit;
        }
    }

    if (!empty($periodStart) && !empty($periodEnd)) {
        $stmt = $conn->prepare("DELETE FROM employee_payslips WHERE payroll_period_start >= ? AND payroll_period_end <= ?");
        $stmt->bind_param("ss", $periodStart, $periodEnd);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
    } else {
        $conn->query("DELETE FROM employee_payslips");
        $affected = $conn->affected_rows;
    }

    echo json_encode(['success' => true, 'message' => "Successfully deleted {$affected} payslip(s)."]);
    exit;
}

// -------------------------------------------------------------------------
// ACTION: PREVIEW BATCH GENERATION MATRIX (LIVE ATTENDANCE SYNC)
// -------------------------------------------------------------------------
if ($action === 'preview_batch_generation') {
    $periodStart = trim($_POST['payroll_period_start'] ?? $_GET['payroll_period_start'] ?? $_POST['start_date'] ?? $_GET['start_date'] ?? '');
    $periodEnd   = trim($_POST['payroll_period_end'] ?? $_GET['payroll_period_end'] ?? $_POST['end_date'] ?? $_GET['end_date'] ?? '');

    if (empty($periodStart) || empty($periodEnd)) {
        echo json_encode(['success' => false, 'message' => 'Pay period start and end dates are required.']);
        exit;
    }

    $usersRes = $conn->query("
        SELECT u.*, d.name AS dept_name 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id 
        WHERE u.status = 'active' AND u.role != 'admin' 
        ORDER BY u.first_name ASC, u.last_name ASC
    ");

    if (!$usersRes || $usersRes->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'No active crew members found.']);
        exit;
    }

    $allDeptsCache = [];
    $dRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
    if ($dRes) {
        while ($d = $dRes->fetch_assoc()) {
            $allDeptsCache[(int)$d['id']] = $d['name'];
        }
    }

    $previewItems = [];
    $totalCrew = 0;
    $alreadyGeneratedCount = 0;
    $readyToGenerateCount = 0;
    $totalEstimatedPayroll = 0.0;
    $sumSolarDays = 0.0;
    $sumConstDays = 0.0;
    $sumOtHours = 0.0;

    while ($user = $usersRes->fetch_assoc()) {
        $uId = (int)$user['id'];
        $totalCrew++;

        // 1. Check if payslip already exists for this week
        $chk = $conn->prepare("SELECT id, payslip_number, status, net_pay FROM employee_payslips WHERE user_id = ? AND payroll_period_start = ? AND payroll_period_end = ? LIMIT 1");
        $chk->bind_param("iss", $uId, $periodStart, $periodEnd);
        $chk->execute();
        $existingSlip = $chk->get_result()->fetch_assoc();
        $chk->close();

        // 2. Query logged attendance
        $att = $conn->prepare("
            SELECT attendance_date, work_type, department_name, total_hours, regular_hours, overtime_hours
            FROM attendance 
            WHERE user_id = ? 
              AND attendance_date BETWEEN ? AND ? 
              AND time_in IS NOT NULL
            ORDER BY attendance_date ASC
        ");
        $att->bind_param("iss", $uId, $periodStart, $periodEnd);
        $att->execute();
        $attRes = $att->get_result();

        $deptDayCounts = [];
        $seenDates = [];
        $overtimeHours = 0.0;
        $solarDays = 0.0;
        $constructionDays = 0.0;

        while ($row = $attRes->fetch_assoc()) {
            $date = $row['attendance_date'];
            if (in_array($date, $seenDates)) continue;
            $seenDates[] = $date;

            $overtimeHours += (float)($row['overtime_hours'] ?? 0);
            $dept = !empty($row['department_name']) ? trim($row['department_name']) : (!empty($row['work_type']) ? trim($row['work_type']) : '');
            if (empty($dept)) {
                $pDeptId = (int)($user['department_id'] ?? 0);
                $dept = $allDeptsCache[$pDeptId] ?? ($user['dept_name'] ?? 'Field Operations');
            }

            if (!isset($deptDayCounts[$dept])) {
                $deptDayCounts[$dept] = 0.0;
            }
            $deptDayCounts[$dept] += 1.0;

            $isConst = (stripos($dept, 'civil') !== false || stripos($dept, 'construct') !== false);
            if ($isConst) {
                $constructionDays += 1.0;
            } else {
                $solarDays += 1.0;
            }
        }
        $att->close();

        $userDeptRates = getEmployeeDepartmentRates($conn, $user, $allDeptsCache);
        $primaryRate = !empty($userDeptRates) ? (float)$userDeptRates[0]['rate'] : 650.00;

        $solarRate = (float)($user['solar_daily_rate'] ?? 650.00);
        $constructionRate = (float)($user['construction_daily_rate'] ?? 750.00);
        if ($solarRate <= 0) $solarRate = 650.00;
        if ($constructionRate <= 0) $constructionRate = 750.00;

        $totalDays = count($seenDates);
        $hasLoggedAttendance = ($totalDays > 0);
        $basicPay = 0.0;
        $solarBasicPay = 0.0;
        $constructionBasicPay = 0.0;

        if ($hasLoggedAttendance) {
            foreach ($deptDayCounts as $dName => $days) {
                $rate = resolveRateForDepartmentName($userDeptRates, $dName, $solarRate);
                $pay = round($days * $rate, 2);
                $basicPay += $pay;

                $isConst = (stripos($dName, 'civil') !== false || stripos($dName, 'construct') !== false);
                if ($isConst) {
                    $constructionBasicPay += $pay;
                } else {
                    $solarBasicPay += $pay;
                }
            }
        } else {
            // Strictly real attendance: 0 days logged = 0 basic pay (no artificial fallback)
            $totalDays = 0.0;
            $basicPay = 0.0;
            $solarDays = 0.0;
            $solarBasicPay = 0.0;
            $constructionDays = 0.0;
            $constructionBasicPay = 0.0;
        }

        $hourlyRate = round($primaryRate / 8, 2);
        $overtimePay = round($overtimeHours * $hourlyRate, 2);
        $grossPay = round($basicPay + $overtimePay, 2);
        $netPay = $grossPay; // Zero deductions

        $empName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username'];

        if ($existingSlip) {
            $alreadyGeneratedCount++;
        } elseif ($hasLoggedAttendance) {
            $readyToGenerateCount++;
            $totalEstimatedPayroll += $netPay;
            $sumSolarDays += $solarDays;
            $sumConstDays += $constructionDays;
            $sumOtHours += $overtimeHours;
        }

        $previewItems[] = [
            'user_id' => $uId,
            'employee_name' => $empName,
            'username' => $user['username'],
            'position' => $user['position'] ?? 'Solar Technician',
            'department' => $user['dept_name'] ?? 'Operations',
            'has_logged_attendance' => $hasLoggedAttendance,
            'solar_daily_rate' => $solarRate,
            'construction_daily_rate' => $constructionRate,
            'solar_days' => $solarDays,
            'solar_basic_pay' => $solarBasicPay,
            'construction_days' => $constructionDays,
            'construction_basic_pay' => $constructionBasicPay,
            'total_days' => $totalDays,
            'overtime_hours' => $overtimeHours,
            'overtime_pay' => $overtimePay,
            'basic_pay' => $basicPay,
            'net_pay' => $netPay,
            'payment_method' => $user['payment_method'] ?? 'Bank Transfer',
            'bank_name' => $user['bank_name'] ?? 'BDO Unibank',
            'bank_account_no' => $user['bank_account_no'] ?? '',
            'has_existing_payslip' => !empty($existingSlip),
            'existing_payslip_id' => $existingSlip['id'] ?? null,
            'existing_payslip_number' => $existingSlip['payslip_number'] ?? null,
            'existing_status' => $existingSlip['status'] ?? null,
            'existing_net_pay' => isset($existingSlip['net_pay']) ? (float)$existingSlip['net_pay'] : null
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'total_crew' => $totalCrew,
            'ready_to_generate_count' => $readyToGenerateCount,
            'already_generated_count' => $alreadyGeneratedCount,
            'estimated_total_payroll' => $totalEstimatedPayroll,
            'total_solar_days' => $sumSolarDays,
            'total_construction_days' => $sumConstDays,
            'total_overtime_hours' => $sumOtHours,
            'crew' => $previewItems
        ]
    ]);
    exit;
}

// -------------------------------------------------------------------------
// ACTION: BATCH GENERATE WEEKLY PAYROLL FOR ALL ACTIVE CREW
// -------------------------------------------------------------------------
if ($action === 'batch_generate') {
    $periodStart = trim($_POST['payroll_period_start'] ?? '');
    $periodEnd   = trim($_POST['payroll_period_end'] ?? '');
    $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $autoApprove = (isset($_POST['auto_approve']) && in_array(trim((string)$_POST['auto_approve']), ['1', 'true', 'yes']));
    $initialStatus = $autoApprove ? 'Approved' : 'Draft';

    if (empty($periodStart) || empty($periodEnd) || empty($paymentDate)) {
        echo json_encode(['success' => false, 'message' => 'Weekly date range and payment date are required.']);
        exit;
    }

    // Optional selective employee generation
    $selectedUserIds = [];
    if (!empty($_POST['user_ids'])) {
        $rawUids = is_array($_POST['user_ids']) ? $_POST['user_ids'] : explode(',', (string)$_POST['user_ids']);
        $selectedUserIds = array_filter(array_map('intval', $rawUids), function($id) { return $id > 0; });
    }

    $whereUserClause = "status = 'active' AND role != 'admin'";
    if (!empty($selectedUserIds)) {
        $inUids = implode(',', $selectedUserIds);
        $whereUserClause .= " AND id IN ($inUids)";
    }

    $usersRes = $conn->query("SELECT * FROM users WHERE $whereUserClause ORDER BY id ASC");
    if (!$usersRes || $usersRes->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'No active employees matched criteria.']);
        exit;
    }

    $generatedCount = 0;
    $skippedCount = 0;
    $totalBatchNet = 0.0;

    $allDeptsCache = [];
    $dRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
    if ($dRes) {
        while ($d = $dRes->fetch_assoc()) {
            $allDeptsCache[(int)$d['id']] = $d['name'];
        }
    }

    while ($user = $usersRes->fetch_assoc()) {
        $uId = (int)$user['id'];

        // Check if payslip already exists for this week
        $chk = $conn->prepare("SELECT id FROM employee_payslips WHERE user_id = ? AND payroll_period_start = ? AND payroll_period_end = ?");
        $chk->bind_param("iss", $uId, $periodStart, $periodEnd);
        $chk->execute();
        $hasSlip = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($hasSlip) {
            $skippedCount++;
            continue;
        }

        // Cross-reference attendance split dynamically by department
        $att = $conn->prepare("
            SELECT attendance_date, work_type, department_name, total_hours, regular_hours, overtime_hours
            FROM attendance 
            WHERE user_id = ? 
              AND attendance_date BETWEEN ? AND ? 
              AND time_in IS NOT NULL
            ORDER BY attendance_date ASC
        ");
        $att->bind_param("iss", $uId, $periodStart, $periodEnd);
        $att->execute();
        $attRes = $att->get_result();
        
        $deptDayCounts = [];
        $seenDates = [];
        $overtimeHours = 0.0;
        $solarDays = 0.0;
        $constructionDays = 0.0;

        while ($row = $attRes->fetch_assoc()) {
            $date = $row['attendance_date'];
            if (in_array($date, $seenDates)) continue;
            $seenDates[] = $date;

            $overtimeHours += (float)($row['overtime_hours'] ?? 0);
            $dept = !empty($row['department_name']) ? trim($row['department_name']) : (!empty($row['work_type']) ? trim($row['work_type']) : '');
            if (empty($dept)) {
                $pDeptId = (int)($user['department_id'] ?? 0);
                $dept = $allDeptsCache[$pDeptId] ?? 'Field Operations';
            }

            if (!isset($deptDayCounts[$dept])) {
                $deptDayCounts[$dept] = 0.0;
            }
            $deptDayCounts[$dept] += 1.0;

            $isConst = (stripos($dept, 'civil') !== false || stripos($dept, 'construct') !== false);
            if ($isConst) {
                $constructionDays += 1.0;
            } else {
                $solarDays += 1.0;
            }
        }
        $att->close();

        $userDeptRates = getEmployeeDepartmentRates($conn, $user, $allDeptsCache);
        $primaryRate = !empty($userDeptRates) ? (float)$userDeptRates[0]['rate'] : 650.00;

        $solarRate = (float)($user['solar_daily_rate'] ?? 650.00);
        $constructionRate = (float)($user['construction_daily_rate'] ?? 750.00);
        if ($solarRate <= 0) $solarRate = 650.00;
        if ($constructionRate <= 0) $constructionRate = 750.00;

        $totalDays = count($seenDates);
        $departmentBreakdown = [];
        $basicPay = 0.0;
        $solarBasicPay = 0.0;
        $constructionBasicPay = 0.0;

        if ($totalDays > 0) {
            foreach ($deptDayCounts as $dName => $days) {
                $rate = resolveRateForDepartmentName($userDeptRates, $dName, $solarRate);
                $pay = round($days * $rate, 2);
                $basicPay += $pay;

                $isConst = (stripos($dName, 'civil') !== false || stripos($dName, 'construct') !== false);
                if ($isConst) {
                    $constructionBasicPay += $pay;
                } else {
                    $solarBasicPay += $pay;
                }

                $departmentBreakdown[] = [
                    'department' => $dName,
                    'days' => $days,
                    'rate' => $rate,
                    'pay' => $pay
                ];
            }
        } else {
            // Strictly real attendance: no days logged = do not generate unearned 5-day fallback
            // If running a general batch across crew, skip employees with 0 attendance
            if (empty($selectedUserIds)) {
                $skippedCount++;
                continue;
            }
            $totalDays = 0.0;
            $basicPay = 0.0;
            $solarDays = 0.0;
            $solarBasicPay = 0.0;
            $constructionDays = 0.0;
            $constructionBasicPay = 0.0;
            $departmentBreakdown = [];
        }

        $hourlyRate = round($primaryRate / 8, 2);
        $overtimePay = round($overtimeHours * $hourlyRate, 2);
        $allowances = 0.00; // Site & meal allowances removed

        // Zero deductions
        $grossPay = round($basicPay + $overtimePay, 2);
        $netPay = $grossPay;

        $pNum = generateWeeklyPayslipNumber($conn, $paymentDate);
        $payMethod = $user['payment_method'] ?? 'Bank Transfer';
        $bName = $user['bank_name'] ?? 'BDO Unibank';
        $accNum = $user['bank_account_no'] ?? '';

        $remParts = [];
        foreach ($departmentBreakdown as $db) {
            $remParts[] = "{$db['days']}d {$db['department']} (@₱" . number_format($db['rate'], 2) . ")";
        }
        $rem = !empty($remParts) ? ("Weekly run: " . implode(' + ', $remParts)) : "Weekly run (0 logged attendance)";
        $deptBreakdownJson = !empty($departmentBreakdown) ? json_encode($departmentBreakdown) : null;

        $ins = $conn->prepare("
            INSERT INTO employee_payslips (
                payslip_number, user_id, payroll_period_start, payroll_period_end, payment_date, payroll_cycle,
                rate_type, daily_rate,
                solar_days_worked, solar_daily_rate, solar_basic_pay,
                construction_days_worked, construction_daily_rate, construction_basic_pay,
                days_worked, regular_hours, overtime_hours,
                basic_pay, overtime_pay, allowances, hazard_pay, bonuses, gross_pay,
                late_count, late_deductions, sss_deduction, philhealth_deduction, pagibig_deduction,
                withholding_tax, cash_advance, other_deductions, total_deductions, net_pay,
                payment_method, bank_name, account_number, status, remarks, department_breakdown_json, created_by
            ) VALUES (
                ?, ?, ?, ?, ?, 'Weekly',
                'Daily', ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, 0, 0, ?,
                0, 0, 0, 0, 0,
                0, 0, 0, 0, ?,
                ?, ?, ?, ?, ?, ?, ?
            )
        ");
        $regHours = $totalDays * 8;
        $ins->bind_param(
            "sisssdddddddddddddddssssssi",
            $pNum, $uId, $periodStart, $periodEnd, $paymentDate,
            $primaryRate,
            $solarDays, $solarRate, $solarBasicPay,
            $constructionDays, $constructionRate, $constructionBasicPay,
            $totalDays, $regHours, $overtimeHours,
            $basicPay, $overtimePay, $allowances, $grossPay,
            $netPay,
            $payMethod, $bName, $accNum, $initialStatus, $rem, $deptBreakdownJson, $currentUserId
        );
        if ($ins->execute()) {
            $generatedCount++;
            $totalBatchNet += $netPay;
        }
        $ins->close();
    }

    echo json_encode([
        'success' => true,
        'message' => "Batch generated {$generatedCount} weekly payslips successfully as {$initialStatus}! (" . ($skippedCount > 0 ? "{$skippedCount} already existed, " : "") . "Total: ₱" . number_format($totalBatchNet, 2) . ")",
        'data' => [
            'generated_count' => $generatedCount,
            'skipped_count' => $skippedCount,
            'total_net' => $totalBatchNet,
            'status' => $initialStatus
        ]
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action: ' . htmlspecialchars($action)]);
exit;
