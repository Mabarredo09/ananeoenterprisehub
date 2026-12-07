<?php
// admin/api/manage_clients.php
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

// Check admin role for mutating actions
if (in_array($action, ['save_client', 'delete_client', 'sync_clients']) && ($_SESSION['role'] ?? '') !== 'admin') {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Administrator privileges required.']);
    exit;
}

try {
    function getClientDirectoryStats($conn) {
        $res = $conn->query("
            SELECT 
                COUNT(*) AS total_clients,
                COALESCE(SUM(CASE WHEN client_type = 'Residential' THEN 1 ELSE 0 END), 0) AS residential_count,
                COALESCE(SUM(CASE WHEN client_type IN ('Commercial', 'Industrial') THEN 1 ELSE 0 END), 0) AS commercial_count,
                COALESCE(SUM(CASE WHEN client_type = 'Agricultural' THEN 1 ELSE 0 END), 0) AS agricultural_count,
                COALESCE(AVG(NULLIF(monthly_electric_bill, 0)), 0) AS avg_monthly_bill,
                COALESCE(SUM(monthly_electric_bill), 0) AS total_monthly_bill
            FROM solar_clients
        ");
        $row = $res ? $res->fetch_assoc() : [];
        return [
            'total_clients' => (int)($row['total_clients'] ?? 0),
            'residential_count' => (int)($row['residential_count'] ?? 0),
            'commercial_count' => (int)($row['commercial_count'] ?? 0),
            'agricultural_count' => (int)($row['agricultural_count'] ?? 0),
            'avg_monthly_bill' => (float)($row['avg_monthly_bill'] ?? 0),
            'formatted_avg_bill' => number_format((float)($row['avg_monthly_bill'] ?? 0), 2),
            'total_monthly_bill' => (float)($row['total_monthly_bill'] ?? 0),
            'formatted_total_bill' => number_format((float)($row['total_monthly_bill'] ?? 0), 2)
        ];
    }

    // ==============================================
    // 1. SAVE CLIENT (CREATE OR EDIT)
    // ==============================================
    if ($action === 'save_client') {
        $clientId = !empty($_POST['client_id']) ? (int)$_POST['client_id'] : null;
        $clientName = trim($_POST['client_name'] ?? '');
        $clientType = trim($_POST['client_type'] ?? 'Residential');
        $contactPerson = trim($_POST['contact_person'] ?? '');
        $clientPhone = trim($_POST['client_phone'] ?? '');
        $clientEmail = trim($_POST['client_email'] ?? '');
        $siteAddress = trim($_POST['site_address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $postalCode = trim($_POST['postal_code'] ?? '');
        $utilityProvider = trim($_POST['utility_provider'] ?? 'NEECO');
        $utilityRate = (float)($_POST['utility_rate'] ?? 14.81);
        $monthlyBill = (float)($_POST['monthly_electric_bill'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if (empty($clientName)) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Client / Commercial Entity Name is required.']);
            exit;
        }

        if ($clientId) {
            // Update existing client
            $stmt = $conn->prepare("
                UPDATE solar_clients 
                SET 
                    client_name = ?,
                    client_type = ?,
                    contact_person = ?,
                    client_phone = ?,
                    client_email = ?,
                    site_address = ?,
                    city = ?,
                    province = ?,
                    postal_code = ?,
                    utility_provider = ?,
                    utility_rate = ?,
                    monthly_electric_bill = ?,
                    notes = ?
                WHERE id = ?
            ");
            $stmt->bind_param(
                "ssssssssssddsi",
                $clientName, $clientType, $contactPerson, $clientPhone, $clientEmail,
                $siteAddress, $city, $province, $postalCode, $utilityProvider,
                $utilityRate, $monthlyBill, $notes, $clientId
            );
            $stmt->execute();
            $stmt->close();

            $msg = "Client record for '{$clientName}' updated successfully.";
            $savedId = $clientId;
        } else {
            // Auto generate unique client code
            $yearMonth = date('Ym');
            $cRes = $conn->query("SELECT MAX(id) AS max_id FROM solar_clients");
            $nextSeq = ($cRes ? (int)$cRes->fetch_assoc()['max_id'] : 0) + 1;
            $clientCode = 'CLI-' . $yearMonth . '-' . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);

            // Double check code uniqueness
            $codeCheck = $conn->prepare("SELECT id FROM solar_clients WHERE client_code = ? LIMIT 1");
            $codeCheck->bind_param("s", $clientCode);
            $codeCheck->execute();
            if ($codeCheck->get_result()->fetch_assoc()) {
                $clientCode = 'CLI-' . $yearMonth . '-' . str_pad(rand(100, 999), 3, '0', STR_PAD_LEFT);
            }
            $codeCheck->close();

            $stmt = $conn->prepare("
                INSERT INTO solar_clients 
                (client_code, client_name, client_type, contact_person, client_phone, client_email, site_address, city, province, postal_code, utility_provider, utility_rate, monthly_electric_bill, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "sssssssssssdds",
                $clientCode, $clientName, $clientType, $contactPerson, $clientPhone, $clientEmail,
                $siteAddress, $city, $province, $postalCode, $utilityProvider,
                $utilityRate, $monthlyBill, $notes
            );
            $stmt->execute();
            $savedId = $conn->insert_id;
            $stmt->close();

            $msg = "New client record '{$clientName}' [{$clientCode}] created successfully.";
        }

        // Fetch refreshed client
        $cStmt = $conn->prepare("SELECT * FROM solar_clients WHERE id = ?");
        $cStmt->bind_param("i", $savedId);
        $cStmt->execute();
        $savedClient = $cStmt->get_result()->fetch_assoc();
        $cStmt->close();

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => $msg,
            'client_id' => $savedId,
            'client' => $savedClient,
            'stats' => getClientDirectoryStats($conn)
        ]);
        exit;
    }

    // ==============================================
    // 2. GET CLIENT DOSSIER & LINKED HISTORY
    // ==============================================
    if ($action === 'get_client') {
        $clientId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        if ($clientId <= 0) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Invalid client ID.']);
            exit;
        }

        $cStmt = $conn->prepare("SELECT * FROM solar_clients WHERE id = ?");
        $cStmt->bind_param("i", $clientId);
        $cStmt->execute();
        $client = $cStmt->get_result()->fetch_assoc();
        $cStmt->close();

        if (!$client) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Client not found.']);
            exit;
        }

        $cName = $client['client_name'];
        $cEmail = $client['client_email'];
        $cPhone = $client['client_phone'];

        // Linked Quotations
        $qStmt = $conn->prepare("
            SELECT id, quote_number, client_name, system_size_kwp, system_type, contract_amount, status, created_at, is_converted
            FROM solar_quotations 
            WHERE client_name = ? OR (client_email != '' AND client_email = ?) 
            ORDER BY created_at DESC 
            LIMIT 10
        ");
        $qStmt->bind_param("ss", $cName, $cEmail);
        $qStmt->execute();
        $quotesRes = $qStmt->get_result();
        $linkedQuotes = [];
        if ($quotesRes) {
            while ($q = $quotesRes->fetch_assoc()) $linkedQuotes[] = $q;
        }
        $qStmt->close();

        // Linked Projects
        $pStmt = $conn->prepare("
            SELECT id, project_code, quote_number, client_name, system_size_kwp, system_type, contract_amount, balance_amount, current_stage, stage_name, installation_status, target_install_date, created_at
            FROM solar_projects 
            WHERE client_name = ? OR (client_email != '' AND client_email = ?)
            ORDER BY created_at DESC 
            LIMIT 10
        ");
        $pStmt->bind_param("ss", $cName, $cEmail);
        $pStmt->execute();
        $projectsRes = $pStmt->get_result();
        $linkedProjects = [];
        if ($projectsRes) {
            while ($p = $projectsRes->fetch_assoc()) $linkedProjects[] = $p;
        }
        $pStmt->close();

        // Linked Maintenance & O&M Dispatches
        $mStmt = $conn->prepare("
            SELECT id, maintenance_code, project_code, service_type, scheduled_date, completed_date, status, inverter_status, service_fee
            FROM solar_maintenance_records 
            WHERE client_name = ? OR (client_email != '' AND client_email = ?)
            ORDER BY scheduled_date DESC 
            LIMIT 10
        ");
        $mStmt->bind_param("ss", $cName, $cEmail);
        $mStmt->execute();
        $maintRes = $mStmt->get_result();
        $linkedMaint = [];
        if ($maintRes) {
            while ($m = $maintRes->fetch_assoc()) $linkedMaint[] = $m;
        }
        $mStmt->close();

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'client' => $client,
            'linked_quotes' => $linkedQuotes,
            'linked_projects' => $linkedProjects,
            'linked_maintenance' => $linkedMaint
        ]);
        exit;
    }

    // ==============================================
    // 3. DELETE CLIENT
    // ==============================================
    if ($action === 'delete_client') {
        $clientId = (int)($_POST['id'] ?? 0);
        if ($clientId <= 0) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Invalid client ID.']);
            exit;
        }

        $cStmt = $conn->prepare("SELECT client_name, client_code FROM solar_clients WHERE id = ?");
        $cStmt->bind_param("i", $clientId);
        $cStmt->execute();
        $cRow = $cStmt->get_result()->fetch_assoc();
        $cStmt->close();

        if (!$cRow) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Client record not found.']);
            exit;
        }

        $delStmt = $conn->prepare("DELETE FROM solar_clients WHERE id = ?");
        $delStmt->bind_param("i", $clientId);
        $delStmt->execute();
        $delStmt->close();

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => "Client account '{$cRow['client_name']}' [{$cRow['client_code']}] deleted successfully.",
            'stats' => getClientDirectoryStats($conn)
        ]);
        exit;
    }

    // ==============================================
    // 4. MANUAL SYNC FROM PROJECTS & QUOTES
    // ==============================================
    if ($action === 'sync_clients') {
        syncSolarClientsFromWorkspace($conn);

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'message' => 'Client records synchronized with latest Projects and Quotations data.',
            'stats' => getClientDirectoryStats($conn)
        ]);
        exit;
    }

    // ==============================================
    // 5. GET STATS
    // ==============================================
    if ($action === 'get_stats') {
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'stats' => getClientDirectoryStats($conn)
        ]);
        exit;
    }

    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;

} catch (Exception $e) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    exit;
}
