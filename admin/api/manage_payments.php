<?php
// admin/api/manage_payments.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../conn/conn.php';
require_once __DIR__ . '/solar_workflow_schema.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

// Enforce admin privileges for payment modifications
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$readOnlyActions = ['get_payment_voucher', 'get_statement_of_account', 'get_project_summary'];
if (!in_array($action, $readOnlyActions) && ($_SESSION['role'] ?? '') !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Administrator privileges required to manage payments.']);
    exit;
}

// Helper: Convert Number to Philippine Peso Words
function numberToWordsPesos($amount) {
    $amount = round($amount, 2);
    $pesos = floor($amount);
    $centavos = round(($amount - $pesos) * 100);

    $ones = [
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
        6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
        11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
        16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen'
    ];
    $tens = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'
    ];

    $convertGroup = function($n) use ($ones, $tens) {
        $out = '';
        if ($n >= 100) {
            $h = floor($n / 100);
            $out .= $ones[$h] . ' Hundred ';
            $n %= 100;
        }
        if ($n >= 20) {
            $t = floor($n / 10);
            $out .= $tens[$t] . ' ';
            $n %= 10;
        }
        if ($n > 0) {
            $out .= $ones[$n] . ' ';
        }
        return trim($out);
    };

    if ($pesos == 0) {
        $words = 'Zero';
    } else {
        $words = '';
        $billions = floor($pesos / 1000000000);
        $pesos %= 1000000000;
        $millions = floor($pesos / 1000000);
        $pesos %= 1000000;
        $thousands = floor($pesos / 1000);
        $pesos %= 1000;

        if ($billions > 0) $words .= $convertGroup($billions) . ' Billion ';
        if ($millions > 0) $words .= $convertGroup($millions) . ' Million ';
        if ($thousands > 0) $words .= $convertGroup($thousands) . ' Thousand ';
        if ($pesos > 0) $words .= $convertGroup($pesos);
        $words = trim($words);
    }

    $result = $words . ' Pesos';
    if ($centavos > 0) {
        $result .= ' and ' . str_pad($centavos, 2, '0', STR_PAD_LEFT) . '/100 Centavos';
    } else {
        $result .= ' Only';
    }
    return $result;
}

// ========================================================
// 1. RECORD NEW PAYMENT
// ========================================================
if ($action === 'record_payment') {
    $project_id = (int)($_POST['project_id'] ?? 0);
    $client_name = trim($_POST['client_name'] ?? '');
    $milestone_name = trim($_POST['milestone_name'] ?? 'Client Downpayment');
    $amount = (float)($_POST['amount'] ?? 0);
    $withholding_tax_rate = (float)($_POST['withholding_tax_rate'] ?? 0);
    $payment_method = trim($_POST['payment_method'] ?? 'Bank Transfer');
    $bank_name = trim($_POST['bank_name'] ?? '');
    $reference_number = trim($_POST['reference_number'] ?? '');
    $payment_date = !empty($_POST['payment_date']) ? $_POST['payment_date'] : date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');
    $recorded_by = $_SESSION['username'] ?? 'Admin';

    if ($amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid payment amount greater than zero.']);
        exit;
    }

    $project_code = null;
    $client_id = null;
    $currBal = 0.0;
    if ($project_id > 0) {
        $pStmt = $conn->prepare("SELECT id, project_code, client_name, balance_amount, contract_amount FROM solar_projects WHERE id = ?");
        $pStmt->bind_param("i", $project_id);
        $pStmt->execute();
        $pRow = $pStmt->get_result()->fetch_assoc();
        $pStmt->close();

        if ($pRow) {
            $project_code = $pRow['project_code'];
            if (empty($client_name)) {
                $client_name = $pRow['client_name'];
            }
            $currBal = (float)$pRow['balance_amount'];
        }
    }

    if (empty($client_name)) {
        echo json_encode(['success' => false, 'message' => 'Client name is required.']);
        exit;
    }

    // Try linking with client_id if found in solar_clients
    $clStmt = $conn->prepare("SELECT id FROM solar_clients WHERE client_name = ? LIMIT 1");
    if ($clStmt) {
        $clStmt->bind_param("s", $client_name);
        $clStmt->execute();
        $clRow = $clStmt->get_result()->fetch_assoc();
        if ($clRow) {
            $client_id = (int)$clRow['id'];
        }
        $clStmt->close();
    }

    // Calculate BIR 2307 Withholding Tax
    $withholding_tax_amount = round($amount * ($withholding_tax_rate / 100), 2);
    $net_amount = round($amount - $withholding_tax_amount, 2);

    // Handle Proof of Payment Attachment Upload
    $proof_file = null;
    if (isset($_FILES['proof_file']) && $_FILES['proof_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['proof_file'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (in_array($ext, $allowed)) {
            $uploadDir = __DIR__ . '/../../uploads/payments';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0777, true);
            }
            $fileName = 'proof_' . date('Ymd_His') . '_' . rand(100, 999) . '.' . $ext;
            $destPath = $uploadDir . '/' . $fileName;
            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                $proof_file = 'uploads/payments/' . $fileName;
            }
        }
    }

    // Generate Unique Payment Code
    $yearMonth = date('Ym');
    $cntRes = $conn->query("SELECT COUNT(*) AS cnt FROM solar_payments WHERE payment_code LIKE 'PAY-{$yearMonth}-%'");
    $nextSeq = ($cntRes ? (int)$cntRes->fetch_assoc()['cnt'] : 0) + 1;
    $payment_code = "PAY-{$yearMonth}-" . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);

    $conn->begin_transaction();
    try {
        $bookkeeping_id = null;
        // 1. Log into bookkeeping_records for unified ledger integrity
        $bkStmt = $conn->prepare("
            INSERT INTO bookkeeping_records 
            (project_id, project_code, client_name, transaction_type, category, amount, payment_method, reference_number, transaction_date, notes, recorded_by) 
            VALUES (?, ?, ?, 'Income', ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($bkStmt) {
            $memo = $milestone_name . (!empty($reference_number) ? " [Ref: {$reference_number}]" : "");
            if ($withholding_tax_amount > 0) {
                $memo .= " (Less ₱" . number_format($withholding_tax_amount, 2) . " BIR 2307 Tax Withheld)";
            }
            if (!empty($notes)) {
                $memo .= " - " . $notes;
            }
            $bkStmt->bind_param("isssdsssss", $project_id, $project_code, $client_name, $milestone_name, $amount, $payment_method, $reference_number, $payment_date, $memo, $recorded_by);
            $bkStmt->execute();
            $bookkeeping_id = $conn->insert_id;
            $bkStmt->close();
        }

        // 2. Insert into solar_payments
        $payStmt = $conn->prepare("
            INSERT INTO solar_payments 
            (payment_code, project_id, project_code, client_id, client_name, milestone_name, amount, withholding_tax_rate, withholding_tax_amount, net_amount, payment_method, bank_name, reference_number, payment_date, proof_file, notes, status, bookkeeping_id, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed', ?, ?)
        ");
        $payStmt->bind_param(
            "sisisddddsssssssis",
            $payment_code, $project_id, $project_code, $client_id, $client_name,
            $milestone_name, $amount, $withholding_tax_rate, $withholding_tax_amount, $net_amount,
            $payment_method, $bank_name, $reference_number, $payment_date, $proof_file, $notes,
            $bookkeeping_id, $recorded_by
        );
        $payStmt->execute();
        $payment_id = $conn->insert_id;
        $payStmt->close();

        // 3. Deduct from project balance if linked to project
        $newBalance = $currBal;
        if ($project_id > 0) {
            $newBalance = max(0, $currBal - $amount);
            $updProj = $conn->prepare("UPDATE solar_projects SET balance_amount = ? WHERE id = ?");
            $updProj->bind_param("di", $newBalance, $project_id);
            $updProj->execute();
            $updProj->close();
        }

        // 4. Add Notification for management
        $notifMsg = "Payment {$payment_code} received: ₱" . number_format($amount, 2) . " from {$client_name} for {$milestone_name}.";
        $nStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (1, 'Payment Collected', ?, 'payment_received', 'payments.php')");
        if ($nStmt) {
            $nStmt->bind_param("s", $notifMsg);
            $nStmt->execute();
            $nStmt->close();
        }

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "Payment {$payment_code} of ₱" . number_format($amount, 2) . " successfully recorded!",
            'payment_id' => $payment_id,
            'payment_code' => $payment_code,
            'new_balance' => $newBalance,
            'formatted_new_balance' => number_format($newBalance, 2)
        ]);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error recording payment: ' . $e->getMessage()]);
        exit;
    }
}

// ========================================================
// 2. VOID PAYMENT
// ========================================================
if ($action === 'void_payment') {
    $payment_id = (int)($_POST['payment_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? 'Voided by administrative order');

    if ($payment_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid payment ID.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $chkStmt = $conn->prepare("SELECT * FROM solar_payments WHERE id = ? FOR UPDATE");
        $chkStmt->bind_param("i", $payment_id);
        $chkStmt->execute();
        $pay = $chkStmt->get_result()->fetch_assoc();
        $chkStmt->close();

        if (!$pay) {
            throw new Exception("Payment record not found.");
        }
        if ($pay['status'] === 'Voided') {
            throw new Exception("This payment is already voided.");
        }

        $amount = (float)$pay['amount'];
        $projId = (int)($pay['project_id'] ?? 0);
        $bkId = (int)($pay['bookkeeping_id'] ?? 0);

        // 1. Mark payment as Voided
        $voidNote = trim(($pay['notes'] ?? '') . " [VOIDED: {$reason} by " . ($_SESSION['username'] ?? 'Admin') . " on " . date('Y-m-d H:i') . "]");
        $vStmt = $conn->prepare("UPDATE solar_payments SET status = 'Voided', notes = ? WHERE id = ?");
        $vStmt->bind_param("si", $voidNote, $payment_id);
        $vStmt->execute();
        $vStmt->close();

        // 2. Restore balance on solar_projects
        if ($projId > 0) {
            $conn->query("UPDATE solar_projects SET balance_amount = balance_amount + {$amount} WHERE id = {$projId}");
        }

        // 3. Delete or void corresponding bookkeeping record
        if ($bkId > 0) {
            $conn->query("DELETE FROM bookkeeping_records WHERE id = {$bkId}");
        }

        $conn->commit();
        echo json_encode([
            'success' => true,
            'message' => "Payment #{$pay['payment_code']} has been voided. Project balance has been restored."
        ]);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error voiding payment: ' . $e->getMessage()]);
        exit;
    }
}

// ========================================================
// 3. GET PROJECT PAYMENT SUMMARY
// ========================================================
if ($action === 'get_project_summary') {
    $project_id = (int)($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
    if ($project_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid project ID.']);
        exit;
    }

    $pStmt = $conn->prepare("
        SELECT p.*, q.panel_model, q.inverter_model, q.battery_specs
        FROM solar_projects p
        LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
        WHERE p.id = ?
    ");
    $pStmt->bind_param("i", $project_id);
    $pStmt->execute();
    $project = $pStmt->get_result()->fetch_assoc();
    $pStmt->close();

    if (!$project) {
        echo json_encode(['success' => false, 'message' => 'Project not found.']);
        exit;
    }

    $cAmount = (float)$project['contract_amount'];
    $bAmount = (float)$project['balance_amount'];
    $totalPaid = max(0, $cAmount - $bAmount);

    // Fetch previous payments
    $payRes = $conn->query("SELECT * FROM solar_payments WHERE project_id = {$project_id} AND status = 'Confirmed' ORDER BY payment_date DESC");
    $payments = [];
    if ($payRes) {
        while ($r = $payRes->fetch_assoc()) {
            $payments[] = $r;
        }
    }

    echo json_encode([
        'success' => true,
        'project' => [
            'id' => (int)$project['id'],
            'project_code' => $project['project_code'],
            'client_name' => $project['client_name'],
            'client_phone' => $project['client_phone'],
            'client_email' => $project['client_email'],
            'site_address' => $project['site_address'],
            'system_size_kwp' => (float)$project['system_size_kwp'],
            'system_type' => $project['system_type'],
            'contract_amount' => $cAmount,
            'formatted_contract_amount' => number_format($cAmount, 2),
            'balance_amount' => $bAmount,
            'formatted_balance_amount' => number_format($bAmount, 2),
            'total_paid' => $totalPaid,
            'formatted_total_paid' => number_format($totalPaid, 2),
            'payments_count' => count($payments),
            'payments' => $payments
        ]
    ]);
    exit;
}

// ========================================================
// 4. GET PAYMENT VOUCHER DATA (OFFICIAL ACKNOWLEDGMENT)
// ========================================================
if ($action === 'get_payment_voucher') {
    $payment_id = (int)($_GET['payment_id'] ?? $_POST['payment_id'] ?? 0);
    if ($payment_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid payment ID.']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT sp.*, 
               p.system_size_kwp, p.system_type, p.contract_amount, p.balance_amount AS current_project_balance,
               p.site_address, p.client_phone, p.client_email,
               p.inverter_model, p.battery_specs
        FROM solar_payments sp
        LEFT JOIN solar_projects p ON sp.project_id = p.id
        WHERE sp.id = ?
    ");
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();
    $pay = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pay) {
        echo json_encode(['success' => false, 'message' => 'Payment voucher not found.']);
        exit;
    }

    $amount = (float)$pay['amount'];
    $words = numberToWordsPesos($amount);

    echo json_encode([
        'success' => true,
        'voucher' => [
            'id' => (int)$pay['id'],
            'payment_code' => $pay['payment_code'],
            'payment_date' => date('F j, Y', strtotime($pay['payment_date'])),
            'raw_payment_date' => $pay['payment_date'],
            'client_name' => $pay['client_name'],
            'client_phone' => $pay['client_phone'] ?? 'N/A',
            'client_email' => $pay['client_email'] ?? 'N/A',
            'site_address' => $pay['site_address'] ?? 'Official Client Installation Site',
            'project_code' => $pay['project_code'] ?? 'GENERAL-OVERHEAD',
            'system_spec' => !empty($pay['system_size_kwp']) ? "{$pay['system_size_kwp']} kWp {$pay['system_type']}" : "Standard Solar EPC Service",
            'milestone_name' => $pay['milestone_name'],
            'payment_method' => $pay['payment_method'],
            'bank_name' => $pay['bank_name'] ?: ($pay['payment_method'] === 'Bank Transfer' ? 'BDO Unibank' : '-'),
            'reference_number' => $pay['reference_number'] ?: 'OR-PENDING',
            'amount' => $amount,
            'formatted_amount' => number_format($amount, 2),
            'amount_in_words' => $words,
            'withholding_tax_rate' => (float)$pay['withholding_tax_rate'],
            'withholding_tax_amount' => (float)$pay['withholding_tax_amount'],
            'formatted_withholding_tax' => number_format((float)$pay['withholding_tax_amount'], 2),
            'net_amount' => (float)$pay['net_amount'],
            'formatted_net_amount' => number_format((float)$pay['net_amount'], 2),
            'notes' => $pay['notes'] ?? '',
            'proof_file' => $pay['proof_file'],
            'status' => $pay['status'],
            'recorded_by' => $pay['recorded_by'] ?: 'Finance Officer',
            'contract_amount' => (float)($pay['contract_amount'] ?? 0),
            'formatted_contract_amount' => number_format((float)($pay['contract_amount'] ?? 0), 2),
            'current_project_balance' => (float)($pay['current_project_balance'] ?? 0),
            'formatted_current_balance' => number_format((float)($pay['current_project_balance'] ?? 0), 2)
        ]
    ]);
    exit;
}

// ========================================================
// 5. GET STATEMENT OF ACCOUNT (SOA)
// ========================================================
if ($action === 'get_statement_of_account') {
    $project_id = (int)($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
    $client_name = trim($_GET['client_name'] ?? $_POST['client_name'] ?? '');

    if ($project_id <= 0 && empty($client_name)) {
        echo json_encode(['success' => false, 'message' => 'Specify a project ID or client name for Statement of Account.']);
        exit;
    }

    $project = null;
    if ($project_id > 0) {
        $pRes = $conn->query("
            SELECT p.*, q.panel_model, q.inverter_model, q.battery_specs, q.monthly_bill, q.utility_rate
            FROM solar_projects p
            LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
            WHERE p.id = {$project_id}
        ");
        $project = $pRes ? $pRes->fetch_assoc() : null;
    }

    if (!$project && !empty($client_name)) {
        $escName = $conn->real_escape_string($client_name);
        $pRes = $conn->query("
            SELECT p.*, q.panel_model, q.inverter_model, q.battery_specs, q.monthly_bill, q.utility_rate
            FROM solar_projects p
            LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
            WHERE p.client_name = '{$escName}'
            ORDER BY p.id DESC LIMIT 1
        ");
        $project = $pRes ? $pRes->fetch_assoc() : null;
    }

    if (!$project) {
        echo json_encode(['success' => false, 'message' => 'Project record not found for Statement of Account.']);
        exit;
    }

    $projId = (int)$project['id'];
    $contractAmount = (float)$project['contract_amount'];
    $balanceAmount = (float)$project['balance_amount'];
    $totalPaid = max(0, $contractAmount - $balanceAmount);

    // Fetch payments list
    $payRes = $conn->query("SELECT * FROM solar_payments WHERE project_id = {$projId} AND status = 'Confirmed' ORDER BY payment_date ASC");
    $payments = [];
    if ($payRes) {
        while ($r = $payRes->fetch_assoc()) {
            $payments[] = [
                'id' => (int)$r['id'],
                'payment_code' => $r['payment_code'],
                'payment_date' => date('M j, Y', strtotime($r['payment_date'])),
                'milestone_name' => $r['milestone_name'],
                'payment_method' => $r['payment_method'],
                'reference_number' => $r['reference_number'] ?: '-',
                'amount' => (float)$r['amount'],
                'formatted_amount' => number_format((float)$r['amount'], 2),
                'withholding_tax_amount' => (float)$r['withholding_tax_amount'],
                'formatted_withholding_tax' => number_format((float)$r['withholding_tax_amount'], 2),
                'net_amount' => (float)$r['net_amount'],
                'formatted_net_amount' => number_format((float)$r['net_amount'], 2)
            ];
        }
    }

    // Standard Solar EPC milestone template breakdown
    $milestones = [
        [
            'title' => 'Milestone 1: Mobilization & Procurement (50%)',
            'percentage' => 50,
            'amount' => round($contractAmount * 0.50, 2),
            'status' => $totalPaid >= ($contractAmount * 0.50) ? 'Settled' : ($totalPaid > 0 ? 'Partially Paid' : 'Pending')
        ],
        [
            'title' => 'Milestone 2: Delivery & Roof Racking (30%)',
            'percentage' => 30,
            'amount' => round($contractAmount * 0.30, 2),
            'status' => $totalPaid >= ($contractAmount * 0.80) ? 'Settled' : ($totalPaid > ($contractAmount * 0.50) ? 'Partially Paid' : 'Pending')
        ],
        [
            'title' => 'Milestone 3: Commissioning & Handover (20%)',
            'percentage' => 20,
            'amount' => round($contractAmount * 0.20, 2),
            'status' => $totalPaid >= $contractAmount ? 'Settled' : ($totalPaid > ($contractAmount * 0.80) ? 'Partially Paid' : 'Pending')
        ]
    ];

    // Compute Days Aging
    $createdDate = strtotime($project['created_at']);
    $today = strtotime('today');
    $daysOutstanding = max(0, (int)round(($today - $createdDate) / 86400));
    $agingBucket = 'Current (0-30 days)';
    if ($daysOutstanding > 90) $agingBucket = 'Over 90 Days';
    elseif ($daysOutstanding > 60) $agingBucket = '61-90 Days';
    elseif ($daysOutstanding > 30) $agingBucket = '31-60 Days';

    echo json_encode([
        'success' => true,
        'soa' => [
            'statement_no' => 'SOA-' . date('Ym') . '-' . str_pad($projId, 4, '0', STR_PAD_LEFT),
            'statement_date' => date('F j, Y'),
            'client_name' => $project['client_name'],
            'client_phone' => $project['client_phone'] ?: 'N/A',
            'client_email' => $project['client_email'] ?: 'N/A',
            'site_address' => $project['site_address'] ?: 'Customer Site Address',
            'project_code' => $project['project_code'],
            'system_capacity' => "{$project['system_size_kwp']} kWp ({$project['system_type']})",
            'contract_amount' => $contractAmount,
            'formatted_contract_amount' => number_format($contractAmount, 2),
            'total_paid' => $totalPaid,
            'formatted_total_paid' => number_format($totalPaid, 2),
            'balance_amount' => $balanceAmount,
            'formatted_balance_amount' => number_format($balanceAmount, 2),
            'collection_percentage' => $contractAmount > 0 ? round(($totalPaid / $contractAmount) * 100, 1) : 0,
            'days_outstanding' => $daysOutstanding,
            'aging_bucket' => $agingBucket,
            'milestones' => $milestones,
            'payments' => $payments
        ]
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action specified.']);
exit;

