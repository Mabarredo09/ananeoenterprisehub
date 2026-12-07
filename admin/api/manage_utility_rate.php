<?php
// admin/api/manage_utility_rate.php
// Utility Provider Tariffs & Net-Metering Rates CRUD API
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

require_once __DIR__ . '/../../conn/conn.php';
global $conn;

require_once __DIR__ . '/solar_workflow_schema.php';
ensureSolarUtilityRatesSchema($conn);

$action = $_POST['action'] ?? $_GET['action'] ?? 'list';
$userName = $_SESSION['user_name'] ?? $_SESSION['username'] ?? 'Admin';

try {
    switch ($action) {
        case 'list':
            $statusFilter = $_GET['status'] ?? 'all';
            $whereClause = "";
            if ($statusFilter === 'Active' || $statusFilter === 'Inactive') {
                $whereClause = "WHERE status = '" . $conn->real_escape_string($statusFilter) . "'";
            }

            $query = "SELECT * FROM solar_utility_rates {$whereClause} ORDER BY is_default DESC, status ASC, provider_name ASC";
            $res = $conn->query($query);
            $rates = [];
            while ($row = $res->fetch_assoc()) {
                $rates[] = [
                    'id' => (int)$row['id'],
                    'provider_name' => $row['provider_name'],
                    'provider_code' => $row['provider_code'],
                    'coverage_area' => $row['coverage_area'],
                    'generation_rate' => (float)$row['generation_rate'],
                    'transmission_rate' => (float)$row['transmission_rate'],
                    'distribution_rate' => (float)$row['distribution_rate'],
                    'system_loss_rate' => (float)$row['system_loss_rate'],
                    'other_charges_rate' => (float)$row['other_charges_rate'],
                    'total_rate_kwh' => (float)$row['total_rate_kwh'],
                    'export_rate_kwh' => (float)$row['export_rate_kwh'],
                    'export_credit_factor' => (float)$row['export_credit_factor'],
                    'is_default' => (int)$row['is_default'],
                    'status' => $row['status'],
                    'effective_date' => $row['effective_date'],
                    'notes' => $row['notes'],
                    'updated_by' => $row['updated_by'],
                    'updated_at' => $row['updated_at']
                ];
            }

            echo json_encode(['success' => true, 'rates' => $rates]);
            break;

        case 'get':
            $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid utility provider ID.']);
                exit;
            }

            $stmt = $conn->prepare("SELECT * FROM solar_utility_rates WHERE id = ? LIMIT 1");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $data = $res->fetch_assoc();
            $stmt->close();

            if (!$data) {
                echo json_encode(['success' => false, 'message' => 'Utility provider tariff not found.']);
                exit;
            }

            echo json_encode(['success' => true, 'rate' => $data]);
            break;

        case 'save':
            $id = (int)($_POST['id'] ?? 0);
            $providerName = trim($_POST['provider_name'] ?? '');
            $providerCode = trim($_POST['provider_code'] ?? '');
            $coverageArea = trim($_POST['coverage_area'] ?? '');
            $generationRate = (float)($_POST['generation_rate'] ?? 0);
            $transmissionRate = (float)($_POST['transmission_rate'] ?? 0);
            $distributionRate = (float)($_POST['distribution_rate'] ?? 0);
            $systemLossRate = (float)($_POST['system_loss_rate'] ?? 0);
            $otherChargesRate = (float)($_POST['other_charges_rate'] ?? 0);
            
            // Total retail rate (allow override or auto-calculate breakdown sum)
            $totalRateKwh = (float)($_POST['total_rate_kwh'] ?? 0);
            if ($totalRateKwh <= 0) {
                $totalRateKwh = $generationRate + $transmissionRate + $distributionRate + $systemLossRate + $otherChargesRate;
            }
            if ($totalRateKwh <= 0) {
                echo json_encode(['success' => false, 'message' => 'Total electricity rate (₱/kWh) must be greater than zero.']);
                exit;
            }

            // Export buyback credit rate (fallback to 60% of total if not provided)
            $exportRateKwh = (float)($_POST['export_rate_kwh'] ?? 0);
            if ($exportRateKwh <= 0) {
                $exportRateKwh = round($totalRateKwh * 0.57, 4); // Default avoided generation cost
            }

            $exportCreditFactor = (float)($_POST['export_credit_factor'] ?? 0.95);
            if ($exportCreditFactor <= 0 || $exportCreditFactor > 1.0) {
                $exportCreditFactor = 0.95;
            }

            $isDefault = isset($_POST['is_default']) && ($_POST['is_default'] == '1' || $_POST['is_default'] === 'true' || $_POST['is_default'] === 'on') ? 1 : 0;
            $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
            $effectiveDate = !empty($_POST['effective_date']) ? $_POST['effective_date'] : date('Y-m-d');
            $notes = trim($_POST['notes'] ?? '');

            if (empty($providerName)) {
                echo json_encode(['success' => false, 'message' => 'Provider name is required.']);
                exit;
            }

            // Auto-generate code if empty
            if (empty($providerCode)) {
                $cleanName = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($providerName));
                $providerCode = substr($cleanName, 0, 8);
            } else {
                $providerCode = strtoupper(preg_replace('/[^A-Za-z0-9\-_]/', '', $providerCode));
            }

            // If marked as default, unset other defaults
            if ($isDefault === 1) {
                $conn->query("UPDATE solar_utility_rates SET is_default = 0");
            }

            if ($id > 0) {
                // Update existing
                $stmt = $conn->prepare("
                    UPDATE solar_utility_rates 
                    SET provider_name = ?, provider_code = ?, coverage_area = ?, 
                        generation_rate = ?, transmission_rate = ?, distribution_rate = ?, system_loss_rate = ?, other_charges_rate = ?, 
                        total_rate_kwh = ?, export_rate_kwh = ?, export_credit_factor = ?, 
                        is_default = ?, status = ?, effective_date = ?, notes = ?, updated_by = ?
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    "sssddddddddissssi",
                    $providerName, $providerCode, $coverageArea,
                    $generationRate, $transmissionRate, $distributionRate, $systemLossRate, $otherChargesRate,
                    $totalRateKwh, $exportRateKwh, $exportCreditFactor,
                    $isDefault, $status, $effectiveDate, $notes, $userName, $id
                );
                $stmt->execute();
                $stmt->close();
                $msg = "Utility rate for {$providerName} updated successfully.";
            } else {
                // Insert new
                $stmt = $conn->prepare("
                    INSERT INTO solar_utility_rates 
                    (provider_name, provider_code, coverage_area, generation_rate, transmission_rate, distribution_rate, system_loss_rate, other_charges_rate, total_rate_kwh, export_rate_kwh, export_credit_factor, is_default, status, effective_date, notes, updated_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param(
                    "sssddddddddissss",
                    $providerName, $providerCode, $coverageArea,
                    $generationRate, $transmissionRate, $distributionRate, $systemLossRate, $otherChargesRate,
                    $totalRateKwh, $exportRateKwh, $exportCreditFactor,
                    $isDefault, $status, $effectiveDate, $notes, $userName
                );
                $stmt->execute();
                $id = $stmt->insert_id;
                $stmt->close();
                $msg = "New utility provider {$providerName} added successfully.";
            }

            // If no default exists at all, ensure at least this one or the first one is default
            $defCheck = $conn->query("SELECT COUNT(*) as cnt FROM solar_utility_rates WHERE is_default = 1");
            if ($defCheck && (int)$defCheck->fetch_assoc()['cnt'] === 0) {
                $conn->query("UPDATE solar_utility_rates SET is_default = 1 WHERE id = {$id}");
            }

            echo json_encode([
                'success' => true,
                'message' => $msg,
                'id' => $id,
                'rate' => [
                    'id' => $id,
                    'provider_name' => $providerName,
                    'provider_code' => $providerCode,
                    'total_rate_kwh' => $totalRateKwh,
                    'export_rate_kwh' => $exportRateKwh,
                    'is_default' => $isDefault,
                    'status' => $status
                ]
            ]);
            break;

        case 'set_default':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid rate ID.']);
                exit;
            }

            // Unset all and set this one
            $conn->query("UPDATE solar_utility_rates SET is_default = 0");
            $conn->query("UPDATE solar_utility_rates SET is_default = 1, status = 'Active', updated_by = '" . $conn->real_escape_string($userName) . "' WHERE id = {$id}");

            // Fetch provider name
            $nameQ = $conn->query("SELECT provider_name, total_rate_kwh FROM solar_utility_rates WHERE id = {$id} LIMIT 1");
            $pData = $nameQ ? $nameQ->fetch_assoc() : null;
            $pName = $pData['provider_name'] ?? 'Provider';
            $pRate = $pData['total_rate_kwh'] ?? '14.81';

            echo json_encode([
                'success' => true,
                'message' => "{$pName} (₱{$pRate}/kWh) is now the primary ERP benchmark tariff.",
                'default_id' => $id
            ]);
            break;

        case 'toggle_status':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid rate ID.']);
                exit;
            }

            $chk = $conn->query("SELECT status, is_default, provider_name FROM solar_utility_rates WHERE id = {$id} LIMIT 1");
            $r = $chk ? $chk->fetch_assoc() : null;
            if (!$r) {
                echo json_encode(['success' => false, 'message' => 'Record not found.']);
                exit;
            }

            if ($r['is_default'] == 1 && $r['status'] === 'Active') {
                echo json_encode(['success' => false, 'message' => 'Cannot deactivate the default benchmark provider. Set another provider as default first.']);
                exit;
            }

            $newStatus = ($r['status'] === 'Active') ? 'Inactive' : 'Active';
            $conn->query("UPDATE solar_utility_rates SET status = '{$newStatus}', updated_by = '" . $conn->real_escape_string($userName) . "' WHERE id = {$id}");

            echo json_encode([
                'success' => true,
                'message' => "{$r['provider_name']} status changed to {$newStatus}.",
                'new_status' => $newStatus
            ]);
            break;

        case 'delete':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid rate ID.']);
                exit;
            }

            // Check if default
            $chk = $conn->query("SELECT is_default, provider_name FROM solar_utility_rates WHERE id = {$id} LIMIT 1");
            $r = $chk ? $chk->fetch_assoc() : null;
            if (!$r) {
                echo json_encode(['success' => false, 'message' => 'Record not found.']);
                exit;
            }

            if ($r['is_default'] == 1) {
                echo json_encode(['success' => false, 'message' => 'Cannot delete the default benchmark tariff. Please assign another utility as default before deleting.']);
                exit;
            }

            $conn->query("DELETE FROM solar_utility_rates WHERE id = {$id}");

            echo json_encode([
                'success' => true,
                'message' => "Utility tariff for {$r['provider_name']} deleted successfully."
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action requested.']);
            break;
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}

