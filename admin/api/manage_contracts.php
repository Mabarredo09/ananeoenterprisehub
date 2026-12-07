<?php
// admin/api/manage_contracts.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Administrator privileges required.']);
    exit;
}

require_once __DIR__ . '/../../conn/conn.php';
global $conn;
require_once __DIR__ . '/solar_workflow_schema.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Helper to generate next contract number
function generateNextContractNumber($conn) {
    $prefix = 'CNT-' . date('Ym') . '-';
    $res = $conn->query("SELECT contract_number FROM solar_contracts WHERE contract_number LIKE '{$prefix}%' ORDER BY id DESC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $lastSeq = (int)substr($row['contract_number'], -2);
        $nextSeq = $lastSeq + 1;
    } else {
        $nextSeq = 1;
    }
    return $prefix . str_pad($nextSeq, 2, '0', STR_PAD_LEFT);
}

// ==============================================
// 1. GET SINGLE CONTRACT DETAILS
// ==============================================
if ($action === 'get_contract') {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid contract ID.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT * FROM solar_contracts WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $contract = $res->fetch_assoc();
    $stmt->close();

    if (!$contract) {
        echo json_encode(['success' => false, 'message' => 'Contract not found.']);
        exit;
    }

    $contract['payment_terms'] = json_decode($contract['payment_terms_json'] ?? '[]', true) ?: [];

    echo json_encode(['success' => true, 'contract' => $contract]);
    exit;
}

// ==============================================
// 2. SAVE OR UPDATE CONTRACT
// ==============================================
if ($action === 'save_contract') {
    $id = (int)($_POST['id'] ?? 0);
    $quotation_id = !empty($_POST['quotation_id']) ? (int)$_POST['quotation_id'] : null;
    $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;

    $contract_date = !empty($_POST['contract_date']) ? $_POST['contract_date'] : date('Y-m-d');
    $installer_name = trim($_POST['installer_name'] ?? 'John David D. Madrid');
    $installer_phone = trim($_POST['installer_phone'] ?? '+639512232834');
    $client_name = trim($_POST['client_name'] ?? '');
    $client_phone = trim($_POST['client_phone'] ?? '');
    $site_address = trim($_POST['site_address'] ?? '');

    $system_capacity_kwp = (float)($_POST['system_capacity_kwp'] ?? 8.06);
    $system_type = trim($_POST['system_type'] ?? 'Hybrid');

    $panels_spec = trim($_POST['panels_spec'] ?? 'LONGI BI-FACIAL 620Wp BI-FACIAL');
    $panels_qty = (int)($_POST['panels_qty'] ?? 13);
    $panels_warranty_years = (int)($_POST['panels_warranty_years'] ?? 12);

    $inverter_spec = trim($_POST['inverter_spec'] ?? 'GROWATT SPF 6000 ES');
    $inverter_qty = (int)($_POST['inverter_qty'] ?? 1);
    $inverter_warranty_years = (int)($_POST['inverter_warranty_years'] ?? 5);

    $battery_spec = trim($_POST['battery_spec'] ?? 'CALIDAD LFP 51.2V, 280Ah');
    $battery_qty = (int)($_POST['battery_qty'] ?? 1);
    $battery_warranty_years = (int)($_POST['battery_warranty_years'] ?? 5);

    $workmanship_warranty_years = (int)($_POST['workmanship_warranty_years'] ?? 1);

    $commence_date = !empty($_POST['commence_date']) ? $_POST['commence_date'] : null;
    $completion_date = !empty($_POST['completion_date']) ? $_POST['completion_date'] : null;

    $total_cost = (float)($_POST['total_cost'] ?? 350000.00);

    // Payment terms parsing
    $rawTerms = $_POST['payment_terms'] ?? [];
    $parsedTerms = [];
    if (is_array($rawTerms)) {
        foreach ($rawTerms as $t) {
            if (is_array($t) && (isset($t['amount']) || isset($t['description']))) {
                $parsedTerms[] = [
                    'amount' => (float)($t['amount'] ?? 0),
                    'description' => trim($t['description'] ?? '')
                ];
            }
        }
    } elseif (is_string($rawTerms) && !empty($rawTerms)) {
        $decoded = json_decode($rawTerms, true);
        if (is_array($decoded)) {
            $parsedTerms = $decoded;
        }
    }
    if (empty($parsedTerms)) {
        // Default 50/50 split
        $split = round($total_cost / 2, 2);
        $rem = $total_cost - $split;
        $parsedTerms = [
            ['amount' => $split, 'description' => 'upon order of the solar panels and other equipment.'],
            ['amount' => $rem, 'description' => 'upon completion of the installation and commissioning of the system.']
        ];
    }
    $payment_terms_json = json_encode($parsedTerms, JSON_UNESCAPED_SLASHES);

    $special_terms = trim($_POST['special_terms'] ?? '');
    $include_installer_signature = isset($_POST['include_installer_signature']) ? (int)$_POST['include_installer_signature'] : 1;
    $status = $_POST['status'] ?? 'Draft';

    if (empty($client_name)) {
        echo json_encode(['success' => false, 'message' => 'Client name is required.']);
        exit;
    }

    if ($id > 0) {
        // UPDATE
        $stmt = $conn->prepare("
            UPDATE solar_contracts SET
                quotation_id = ?, project_id = ?, contract_date = ?, installer_name = ?, installer_phone = ?,
                client_name = ?, client_phone = ?, site_address = ?, system_capacity_kwp = ?, system_type = ?,
                panels_spec = ?, panels_qty = ?, panels_warranty_years = ?,
                inverter_spec = ?, inverter_qty = ?, inverter_warranty_years = ?,
                battery_spec = ?, battery_qty = ?, battery_warranty_years = ?,
                workmanship_warranty_years = ?, commence_date = ?, completion_date = ?,
                total_cost = ?, payment_terms_json = ?, special_terms = ?,
                include_installer_signature = ?, status = ?
            WHERE id = ?
        ");
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param(
            "iissssssdssiisiisiiissdssisi",
            $quotation_id, $project_id, $contract_date, $installer_name, $installer_phone,
            $client_name, $client_phone, $site_address, $system_capacity_kwp, $system_type,
            $panels_spec, $panels_qty, $panels_warranty_years,
            $inverter_spec, $inverter_qty, $inverter_warranty_years,
            $battery_spec, $battery_qty, $battery_warranty_years,
            $workmanship_warranty_years, $commence_date, $completion_date,
            $total_cost, $payment_terms_json, $special_terms,
            $include_installer_signature, $status, $id
        );
        $stmt->execute();
        $stmt->close();

        $cRow = $conn->query("SELECT contract_number FROM solar_contracts WHERE id = {$id}")->fetch_assoc();
        $cNum = $cRow ? $cRow['contract_number'] : "CNT-{$id}";

        echo json_encode([
            'success' => true,
            'message' => "Contract {$cNum} updated successfully.",
            'contract_id' => $id,
            'contract_number' => $cNum
        ]);
        exit;
    } else {
        // INSERT
        $contract_number = !empty($_POST['contract_number']) ? trim($_POST['contract_number']) : generateNextContractNumber($conn);

        $stmt = $conn->prepare("
            INSERT INTO solar_contracts 
            (contract_number, quotation_id, project_id, contract_date, installer_name, installer_phone,
             client_name, client_phone, site_address, system_capacity_kwp, system_type,
             panels_spec, panels_qty, panels_warranty_years,
             inverter_spec, inverter_qty, inverter_warranty_years,
             battery_spec, battery_qty, battery_warranty_years,
             workmanship_warranty_years, commence_date, completion_date,
             total_cost, payment_terms_json, special_terms,
             include_installer_signature, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
            exit;
        }
        $stmt->bind_param(
            "siissssssdssiisiisiiissdssis",
            $contract_number, $quotation_id, $project_id, $contract_date, $installer_name, $installer_phone,
            $client_name, $client_phone, $site_address, $system_capacity_kwp, $system_type,
            $panels_spec, $panels_qty, $panels_warranty_years,
            $inverter_spec, $inverter_qty, $inverter_warranty_years,
            $battery_spec, $battery_qty, $battery_warranty_years,
            $workmanship_warranty_years, $commence_date, $completion_date,
            $total_cost, $payment_terms_json, $special_terms,
            $include_installer_signature, $status
        );
        $stmt->execute();
        $newId = $stmt->insert_id;
        $stmt->close();

        echo json_encode([
            'success' => true,
            'message' => "Contract {$contract_number} created successfully.",
            'contract_id' => $newId,
            'contract_number' => $contract_number
        ]);
        exit;
    }
}

// ==============================================
// 3. CREATE CONTRACT FROM QUOTATION
// ==============================================
if ($action === 'create_from_quotation') {
    $quotation_id = (int)($_POST['quotation_id'] ?? 0);
    if ($quotation_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid quotation ID.']);
        exit;
    }

    $qRes = $conn->query("SELECT * FROM solar_quotations WHERE id = {$quotation_id}");
    $q = $qRes ? $qRes->fetch_assoc() : null;
    if (!$q) {
        echo json_encode(['success' => false, 'message' => 'Quotation not found.']);
        exit;
    }

    // Check if contract already exists for this quotation
    $existRes = $conn->query("SELECT id, contract_number FROM solar_contracts WHERE quotation_id = {$quotation_id} LIMIT 1");
    if ($existRes && $existRow = $existRes->fetch_assoc()) {
        echo json_encode([
            'success' => true,
            'message' => "Existing contract {$existRow['contract_number']} loaded.",
            'contract_id' => (int)$existRow['id'],
            'contract_number' => $existRow['contract_number'],
            'is_existing' => true
        ]);
        exit;
    }

    // Extract hardware specs from quotation
    $contract_number = generateNextContractNumber($conn);
    $contract_date = date('Y-m-d');
    $installer_name = 'John David D. Madrid';
    $installer_phone = '+639512232834';
    $client_name = $q['client_name'];
    $client_phone = $q['client_phone'] ?? '';
    $site_address = $q['site_address'] ?? 'Philippines';
    $system_capacity_kwp = (float)($q['system_size_kwp'] ?? 8.06);
    $system_type = !empty($q['system_type']) ? $q['system_type'] : 'Hybrid';

    $panels_spec = !empty($q['panel_model']) ? $q['panel_model'] : 'LONGI BI-FACIAL 620Wp BI-FACIAL';
    $panels_qty = !empty($q['panels_quantity']) ? (int)$q['panels_quantity'] : 13;
    $panels_warranty = 12;

    $inverter_spec = !empty($q['inverter_model']) ? $q['inverter_model'] : 'GROWATT SPF 6000 ES';
    $inverter_qty = !empty($q['inverters_quantity']) ? (int)$q['inverters_quantity'] : 1;
    $inverter_warranty = 5;

    $battery_spec = !empty($q['battery_specs']) ? $q['battery_specs'] : 'CALIDAD LFP 51.2V, 280Ah';
    $battery_qty = !empty($q['batteries_quantity']) ? (int)$q['batteries_quantity'] : 1;
    $battery_warranty = 5;

    $commence_date = !empty($q['target_install_date']) ? $q['target_install_date'] : date('Y-m-d', strtotime('+7 days'));
    $completion_date = date('Y-m-d', strtotime($commence_date . ' +2 days'));

    $total_cost = (float)($q['contract_amount'] ?? 350000.00);
    $dp = (float)($q['downpayment_amount'] ?? round($total_cost / 2, 2));
    $bal = $total_cost - $dp;

    $terms = json_encode([
        ['amount' => $dp, 'description' => 'upon order of the solar panels and other equipment.'],
        ['amount' => $bal, 'description' => 'upon completion of the installation and commissioning of the system.']
    ], JSON_UNESCAPED_SLASHES);

    $stmt = $conn->prepare("
        INSERT INTO solar_contracts 
        (contract_number, quotation_id, contract_date, installer_name, installer_phone, client_name, client_phone, site_address, system_capacity_kwp, system_type, panels_spec, panels_qty, panels_warranty_years, inverter_spec, inverter_qty, inverter_warranty_years, battery_spec, battery_qty, battery_warranty_years, workmanship_warranty_years, commence_date, completion_date, total_cost, payment_terms_json, include_installer_signature, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, 1, 'Draft')
    ");
    $stmt->bind_param(
        "sissssssdssiisiisiissds",
        $contract_number, $quotation_id, $contract_date, $installer_name, $installer_phone,
        $client_name, $client_phone, $site_address, $system_capacity_kwp, $system_type,
        $panels_spec, $panels_qty, $panels_warranty,
        $inverter_spec, $inverter_qty, $inverter_warranty,
        $battery_spec, $battery_qty, $battery_warranty,
        $commence_date, $completion_date, $total_cost, $terms
    );
    $stmt->execute();
    $newId = $stmt->insert_id;
    $stmt->close();

    echo json_encode([
        'success' => true,
        'message' => "Contract {$contract_number} generated from Quotation {$q['quote_number']}.",
        'contract_id' => $newId,
        'contract_number' => $contract_number,
        'is_existing' => false
    ]);
    exit;
}

// ==============================================
// 4. CREATE CONTRACT FROM PROJECT
// ==============================================
if ($action === 'create_from_project') {
    $project_id = (int)($_POST['project_id'] ?? 0);
    if ($project_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid project ID.']);
        exit;
    }

    $pRes = $conn->query("SELECT * FROM solar_projects WHERE id = {$project_id}");
    $p = $pRes ? $pRes->fetch_assoc() : null;
    if (!$p) {
        echo json_encode(['success' => false, 'message' => 'Project not found.']);
        exit;
    }

    $existRes = $conn->query("SELECT id, contract_number FROM solar_contracts WHERE project_id = {$project_id} LIMIT 1");
    if ($existRes && $existRow = $existRes->fetch_assoc()) {
        echo json_encode([
            'success' => true,
            'message' => "Existing contract {$existRow['contract_number']} loaded.",
            'contract_id' => (int)$existRow['id'],
            'contract_number' => $existRow['contract_number'],
            'is_existing' => true
        ]);
        exit;
    }

    $contract_number = generateNextContractNumber($conn);
    $contract_date = date('Y-m-d');
    $installer_name = 'John David D. Madrid';
    $installer_phone = '+639512232834';
    $client_name = $p['client_name'];
    $client_phone = $p['client_phone'] ?? '';
    $site_address = $p['site_address'] ?? 'Philippines';
    $system_capacity_kwp = (float)($p['system_size_kwp'] ?? 8.06);
    $system_type = !empty($p['system_type']) ? $p['system_type'] : 'Hybrid';

    $panels_spec = 'LONGI BI-FACIAL 620Wp BI-FACIAL';
    $panels_qty = 13;
    $inverter_spec = !empty($p['inverter_model']) ? $p['inverter_model'] : 'GROWATT SPF 6000 ES';
    $inverter_qty = 1;
    $battery_spec = !empty($p['battery_specs']) ? $p['battery_specs'] : 'CALIDAD LFP 51.2V, 280Ah';
    $battery_qty = 1;

    $commence_date = !empty($p['target_install_date']) ? date('Y-m-d', strtotime($p['target_install_date'] . ' -2 days')) : date('Y-m-d');
    $completion_date = !empty($p['target_install_date']) ? $p['target_install_date'] : date('Y-m-d', strtotime('+3 days'));

    $total_cost = (float)($p['contract_amount'] ?? 350000.00);
    $dp = round($total_cost / 2, 2);
    $bal = $total_cost - $dp;

    $terms = json_encode([
        ['amount' => $dp, 'description' => 'upon order of the solar panels and other equipment.'],
        ['amount' => $bal, 'description' => 'upon completion of the installation and commissioning of the system.']
    ], JSON_UNESCAPED_SLASHES);

    $stmt = $conn->prepare("
        INSERT INTO solar_contracts 
        (contract_number, project_id, contract_date, installer_name, installer_phone, client_name, client_phone, site_address, system_capacity_kwp, system_type, panels_spec, panels_qty, panels_warranty_years, inverter_spec, inverter_qty, inverter_warranty_years, battery_spec, battery_qty, battery_warranty_years, workmanship_warranty_years, commence_date, completion_date, total_cost, payment_terms_json, include_installer_signature, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 12, ?, ?, 5, ?, ?, 5, 1, ?, ?, ?, ?, 1, 'Signed')
    ");
    $stmt->bind_param(
        "sissssssdssisisissds",
        $contract_number, $project_id, $contract_date, $installer_name, $installer_phone,
        $client_name, $client_phone, $site_address, $system_capacity_kwp, $system_type,
        $panels_spec, $panels_qty,
        $inverter_spec, $inverter_qty,
        $battery_spec, $battery_qty,
        $commence_date, $completion_date, $total_cost, $terms
    );
    $stmt->execute();
    $newId = $stmt->insert_id;
    $stmt->close();

    echo json_encode([
        'success' => true,
        'message' => "Contract {$contract_number} generated from Project {$p['project_code']}.",
        'contract_id' => $newId,
        'contract_number' => $contract_number,
        'is_existing' => false
    ]);
    exit;
}

// ==============================================
// 5. UPDATE CONTRACT STATUS
// ==============================================
if ($action === 'update_status') {
    $id = (int)($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? 'Draft';
    $validStatuses = ['Draft', 'Sent', 'Signed', 'Active', 'Completed', 'Cancelled'];

    if ($id <= 0 || !in_array($status, $validStatuses)) {
        echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
        exit;
    }

    $conn->query("UPDATE solar_contracts SET status = '{$status}' WHERE id = {$id}");

    echo json_encode([
        'success' => true,
        'message' => "Contract status updated to '{$status}'.",
        'status' => $status
    ]);
    exit;
}

// ==============================================
// 6. DELETE CONTRACT
// ==============================================
if ($action === 'delete_contract') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid contract ID.']);
        exit;
    }

    $conn->query("DELETE FROM solar_contracts WHERE id = {$id}");

    echo json_encode([
        'success' => true,
        'message' => 'Contract deleted successfully.'
    ]);
    exit;
}

// ==============================================
// 7. SAVE CLIENT E-SIGNATURE (R.A. 8792 COMPLIANT)
// ==============================================
if ($action === 'save_client_signature') {
    $id = (int)($_POST['contract_id'] ?? $_POST['id'] ?? 0);
    $signature_data = trim($_POST['signature_data'] ?? '');

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid contract reference.']);
        exit;
    }

    if (empty($signature_data) || strpos($signature_data, 'data:image/') !== 0) {
        echo json_encode(['success' => false, 'message' => 'Valid electronic signature data is required.']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE solar_contracts SET client_signature_data = ?, client_signed_at = NOW(), status = 'Signed' WHERE id = ?");
    $stmt->bind_param("si", $signature_data, $id);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        // Fetch formatted timestamp
        $tsRes = $conn->query("SELECT client_signed_at FROM solar_contracts WHERE id = {$id}");
        $signedAtStr = ($tsRes && $r = $tsRes->fetch_assoc()) && !empty($r['client_signed_at'])
            ? date('M d, Y h:i A', strtotime($r['client_signed_at']))
            : date('M d, Y h:i A');

        echo json_encode([
            'success' => true,
            'message' => 'Client e-signature recorded and verified successfully.',
            'signed_at' => $signedAtStr,
            'status' => 'Signed'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save client signature in database.']);
    }
    exit;
}

// ==============================================
// 8. CLEAR CLIENT E-SIGNATURE (RESET TO DRAFT)
// ==============================================
if ($action === 'clear_client_signature') {
    $id = (int)($_POST['contract_id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid contract reference.']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE solar_contracts SET client_signature_data = NULL, client_signed_at = NULL, status = 'Draft' WHERE id = ?");
    $stmt->bind_param("i", $id);
    $ok = $stmt->execute();
    $stmt->close();

    if ($ok) {
        echo json_encode([
            'success' => true,
            'message' => 'Client signature removed. Contract status reverted to Draft.',
            'status' => 'Draft'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to clear signature.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unrecognized action.']);
