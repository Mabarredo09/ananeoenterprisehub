<?php
// admin/api/manage_project_flow.php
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

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Restrict project conversion and management to admin role, but allow stage updates & notifications for staff
$staffAllowedActions = ['get_notifications', 'mark_notifications_read', 'mark_all_notifications_read', 'update_project_stage', 'get_project_timeline', 'check_quote_readiness'];
if (!in_array($action, $staffAllowedActions) && ($_SESSION['role'] ?? '') !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Administrator privileges required.']);
    exit;
}

// ==========================================
// 0. CHECK QUOTATION MATERIAL READINESS
// ==========================================
if ($action === 'check_quote_readiness') {
    $quote_id = (int)($_POST['quote_id'] ?? $_GET['quote_id'] ?? 0);
    if ($quote_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Quote ID specified.']);
        exit;
    }

    $qStmt = $conn->prepare("SELECT * FROM solar_quotations WHERE id = ?");
    $qStmt->bind_param("i", $quote_id);
    $qStmt->execute();
    $quote = $qStmt->get_result()->fetch_assoc();
    $qStmt->close();

    if (!$quote) {
        echo json_encode(['success' => false, 'message' => 'Quotation not found.']);
        exit;
    }

    $readiness = calculateQuotationReadiness($quote, null, $conn);

    echo json_encode([
        'success'      => true,
        'quote_id'     => $quote_id,
        'quote_number' => $quote['quote_number'],
        'client_name'  => $quote['client_name'],
        'readiness'    => $readiness
    ]);
    exit;
}

// ==========================================
// 1. CONVERT QUOTE TO PROJECT
// ==========================================
if ($action === 'convert_quote_to_project') {
    $quote_id = (int)($_POST['quote_id'] ?? 0);
    $target_install_date = !empty($_POST['target_install_date']) ? $_POST['target_install_date'] : date('Y-m-d', strtotime('+7 days'));
    $rawCrewIds = $_POST['crew_ids'] ?? [];
    $crew_ids = is_array($rawCrewIds) ? $rawCrewIds : json_decode($rawCrewIds, true) ?? [];
    $notes = trim($_POST['notes'] ?? '');
    $auto_deduct_inventory = isset($_POST['auto_deduct_inventory']) ? (int)$_POST['auto_deduct_inventory'] : 1;

    if ($quote_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Quote ID specified.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        // Fetch quote details
        $qStmt = $conn->prepare("SELECT * FROM solar_quotations WHERE id = ? FOR UPDATE");
        $qStmt->bind_param("i", $quote_id);
        $qStmt->execute();
        $quote = $qStmt->get_result()->fetch_assoc();
        $qStmt->close();

        if (!$quote) {
            throw new Exception("Quotation not found.");
        }

        // Generate Project Code
        $year = date('Y');
        $codeCheck = $conn->query("SELECT COUNT(*) as cnt FROM solar_projects WHERE project_code LIKE 'PRJ-{$year}-%'");
        $nextNum = ($codeCheck ? (int)$codeCheck->fetch_assoc()['cnt'] : 0) + 1;
        $project_code = "PRJ-{$year}-" . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

        // Prepare assigned crew details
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

        $contractAmount = (float)$quote['contract_amount'];
        $downpaymentAmount = (float)$quote['downpayment_amount'];
        $balanceAmount = max(0, $contractAmount - $downpaymentAmount);
        $bomJson = $quote['bom_json'] ?? '[]';
        $bomItems = json_decode($bomJson, true) ?: [];

        // Evaluate Live Material Readiness against warehouse stock
        $readiness = calculateQuotationReadiness($quote, null, $conn);
        $isStockReady = $readiness['is_ready'];
        $hasDeficit = ($readiness['deficit_items'] > 0);

        // Stage & Material Deduction Logic:
        // If materials are 100% in stock and auto-deduct is requested, mark as deducted (Stage 2: Staged & Dispatched)
        // If there is any deficit, leave materials_deducted = 0 so MRP engine tracks pending draw, and keep at Stage 1
        $materialsDeductedFlag = ($auto_deduct_inventory && $isStockReady) ? 1 : 0;
        $initStage = ($materialsDeductedFlag === 1) ? 2 : 1;
        $initStageName = ($initStage === 2) 
            ? 'BOM Hardware Staged & Dispatched' 
            : ($hasDeficit ? 'Site Survey & Engineering Assessment (Stock Deficit)' : 'Site Survey & Engineering Assessment');
        $initInstallStatus = ($initStage === 2) ? 'In Progress' : 'Scheduled';

        if ($hasDeficit) {
            $notes = trim($notes . "\n[Material Readiness Audit]: Project initialized with " . $readiness['deficit_items'] . " item(s) in deficit (" . $readiness['total_shortfall_units'] . " units short). Pending procurement replenishment.");
        }

        // 1. Insert into solar_projects
        $pStmt = $conn->prepare("
            INSERT INTO solar_projects 
            (project_code, quote_number, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, contract_amount, downpayment_amount, balance_amount, current_stage, stage_name, assigned_team, target_install_date, notes, status, assigned_crew_json, materials_deducted, bom_json, installation_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Tech', ?, ?, 'Active', ?, ?, ?, ?)
        ");
        $pStmt->bind_param(
            "ssssssdsdddisssssis",
            $project_code,
            $quote['quote_number'],
            $quote['client_name'],
            $quote['client_phone'],
            $quote['client_email'],
            $quote['site_address'],
            $quote['system_size_kwp'],
            $quote['system_type'],
            $contractAmount,
            $downpaymentAmount,
            $balanceAmount,
            $initStage,
            $initStageName,
            $target_install_date,
            $notes,
            $assignedCrewJson,
            $materialsDeductedFlag,
            $bomJson,
            $initInstallStatus
        );

        if (!$pStmt->execute()) {
            throw new Exception("Error creating project: " . $pStmt->error);
        }
        $project_id = $conn->insert_id;
        $pStmt->close();

        // 2. Mark Quotation as Converted
        $qUpd = $conn->prepare("
            UPDATE solar_quotations 
            SET is_converted = 1, converted_project_code = ?, current_stage = 8, stage_name = 'Project Created', updated_at = NOW() 
            WHERE id = ?
        ");
        $qUpd->bind_param("si", $project_code, $quote_id);
        $qUpd->execute();
        $qUpd->close();

        // 3. Automatically Deduct Available Materials from Inventory
        $deductedCount = 0;
        $totalBomCost = 0.0;
        if ($auto_deduct_inventory && !empty($readiness['items'])) {
            foreach ($readiness['items'] as $item) {
                $itemId = (int)($item['item_id'] ?? 0);
                $qtyNeeded = (int)($item['qty_required'] ?? 0);
                $currentStock = (int)($item['current_stock'] ?? 0);
                $unitCost = (float)($item['unit_cost'] ?? 0);

                // Deduct only up to available physical stock
                $qtyToDeduct = min($qtyNeeded, $currentStock);
                $totalBomCost += ($qtyToDeduct * $unitCost);

                if ($itemId > 0 && $qtyToDeduct > 0) {
                    // Update inventory quantity
                    $invUpd = $conn->prepare("UPDATE inventory SET quantity = GREATEST(0, quantity - ?) WHERE id = ?");
                    $invUpd->bind_param("ii", $qtyToDeduct, $itemId);
                    $invUpd->execute();
                    $invUpd->close();

                    // Record Stock Out in inventory_history
                    $actionType = 'Stock Out';
                    $recipient = $quote['client_name'];
                    $remarks = "BOM Deducted: Project {$project_code} (Quote #{$quote['quote_number']})";
                    if ($qtyToDeduct < $qtyNeeded) {
                        $remarks .= " [Partial Draw: {$qtyToDeduct}/{$qtyNeeded} units deducted, " . ($qtyNeeded - $qtyToDeduct) . " units pending]";
                    }
                    $histStmt = $conn->prepare("
                        INSERT INTO inventory_history (item_id, action_type, quantity, recipient, remarks) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $histStmt->bind_param("isiss", $itemId, $actionType, $qtyToDeduct, $recipient, $remarks);
                    $histStmt->execute();
                    $histStmt->close();

                    $deductedCount++;
                }
            }
        }

        // Update Project Expenses with BOM Material Cost
        if ($totalBomCost > 0) {
            $conn->query("UPDATE solar_projects SET expenses_amount = {$totalBomCost} WHERE id = {$project_id}");
        }

        // 4. Automatically Schedule Event in Calendar Hub
        $eventTitle = "Solar Installation: {$quote['client_name']} ({$quote['system_size_kwp']} kWp)";
        $calDesc = "Project: {$project_code} | Quote: {$quote['quote_number']}\nSystem: {$quote['system_size_kwp']} kWp {$quote['system_type']}\nAddress: {$quote['site_address']}\nClient: {$quote['client_name']} ({$quote['client_phone']})";
        $calStart = $target_install_date . " 08:00:00";
        $calEnd = $target_install_date . " 17:00:00";
        $eventType = 'Installation';

        $calStmt = $conn->prepare("
            INSERT INTO calendar_events 
            (project_id, project_code, title, event_type, start_date, end_date, location, assigned_crew_json, description, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed')
        ");
        $calStmt->bind_param(
            "issssssss",
            $project_id,
            $project_code,
            $eventTitle,
            $eventType,
            $calStart,
            $calEnd,
            $quote['site_address'],
            $assignedCrewJson,
            $calDesc
        );
        $calStmt->execute();
        $calStmt->close();

        // 5. Notify Assigned Crew Members
        if (!empty($crew_ids)) {
            $notifTitle = "New Installation Assignment: {$project_code}";
            $dateFmt = date('M j, Y', strtotime($target_install_date));
            $notifMsg = "You have been assigned to solar installation for {$quote['client_name']} scheduled on {$dateFmt}. Site: {$quote['site_address']}.";
            $notifLink = "projects.php?id={$project_id}";
            $notifType = "crew_assignment";

            $nStmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message, type, link) 
                VALUES (?, ?, ?, ?, ?)
            ");
            foreach ($crew_ids as $cUserId) {
                $cId = (int)$cUserId;
                if ($cId > 0) {
                    $nStmt->bind_param("issss", $cId, $notifTitle, $notifMsg, $notifType, $notifLink);
                    $nStmt->execute();
                }
            }
            $nStmt->close();
        }

        // 6. Record Initial Bookkeeping Ledger
        // A: Downpayment secured as Income
        if ($downpaymentAmount > 0) {
            $transDate = date('Y-m-d');
            $refNum = "DP-" . substr($quote['quote_number'], -6);
            $incNotes = "Downpayment secured for Project {$project_code} ({$quote['client_name']})";
            $bInc = $conn->prepare("
                INSERT INTO bookkeeping_records 
                (project_id, project_code, client_name, transaction_type, category, amount, payment_method, reference_number, transaction_date, notes, recorded_by) 
                VALUES (?, ?, ?, 'Income', 'Client Downpayment', ?, 'Bank Transfer', ?, ?, ?, 'System / Hub')
            ");
            $bInc->bind_param("issdsss", $project_id, $project_code, $quote['client_name'], $downpaymentAmount, $refNum, $transDate, $incNotes);
            $bInc->execute();
            $bInc->close();
        }

        // B: Hardware BOM issued as Project Direct Material Expense
        if ($totalBomCost > 0) {
            $transDate = date('Y-m-d');
            $expNotes = "Hardware materials BOM issued to site for Project {$project_code}";
            $bExp = $conn->prepare("
                INSERT INTO bookkeeping_records 
                (project_id, project_code, client_name, transaction_type, category, amount, payment_method, reference_number, transaction_date, notes, recorded_by) 
                VALUES (?, ?, ?, 'Expense', 'Solar Hardware & Materials', ?, 'Internal Stock Issue', ?, ?, ?, 'System / Hub')
            ");
            $bExp->bind_param("issdsss", $project_id, $project_code, $quote['client_name'], $totalBomCost, $project_code, $transDate, $expNotes);
            $bExp->execute();
            $bExp->close();
        }

        // 7. Timeline Audit Log
        $tlRemarks = "Project initialized. {$deductedCount} materials items deducted from inventory. Installation scheduled on " . date('M j, Y', strtotime($target_install_date)) . " with " . count($assignedCrew) . " crew members assigned.";
        $tlStmt = $conn->prepare("
            INSERT INTO solar_project_timeline 
            (project_id, from_stage, to_stage, stage_name, team_badge, remarks, updated_by) 
            VALUES (?, 0, ?, ?, 'Admin Operations', ?, ?)
        ");
        $adminUser = $_SESSION['username'] ?? 'Admin';
        $tlStmt->bind_param("iisss", $project_id, $initStage, $initStageName, $tlRemarks, $adminUser);
        $tlStmt->execute();
        $tlStmt->close();

        // 8. Completed stage logging
        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "Project {$project_code} created successfully!" . ($hasDeficit ? " (Notice: {$readiness['deficit_items']} item(s) have material deficit)" : ""),
            'project' => [
                'id'                   => $project_id,
                'project_code'         => $project_code,
                'client_name'          => $quote['client_name'],
                'target_install_date'  => $target_install_date,
                'deducted_items_count' => $deductedCount,
                'crew_count'           => count($assignedCrew),
                'readiness'            => $readiness
            ]
        ]);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ==========================================
// 2. ASSIGN / RE-ASSIGN CREW TO PROJECT
// ==========================================
if ($action === 'assign_crew') {
    $project_id = (int)($_POST['project_id'] ?? 0);
    $rawCrewIds = $_POST['crew_ids'] ?? [];
    $crew_ids = is_array($rawCrewIds) ? $rawCrewIds : json_decode($rawCrewIds, true) ?? [];

    if ($project_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Project ID']);
        exit;
    }

    $pRes = $conn->query("SELECT * FROM solar_projects WHERE id = {$project_id}");
    $project = $pRes ? $pRes->fetch_assoc() : null;
    if (!$project) {
        echo json_encode(['success' => false, 'message' => 'Project not found']);
        exit;
    }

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

    // Update Project
    $stmt = $conn->prepare("UPDATE solar_projects SET assigned_crew_json = ? WHERE id = ?");
    $stmt->bind_param("si", $assignedCrewJson, $project_id);
    $stmt->execute();
    $stmt->close();

    // Update Calendar event
    $stmtCal = $conn->prepare("UPDATE calendar_events SET assigned_crew_json = ? WHERE project_id = ?");
    $stmtCal->bind_param("si", $assignedCrewJson, $project_id);
    $stmtCal->execute();
    $stmtCal->close();

    // Send notifications to crew
    if (!empty($crew_ids)) {
        $dateFmt = !empty($project['target_install_date']) ? date('M j, Y', strtotime($project['target_install_date'])) : 'TBD';
        $notifTitle = "Crew Assignment Update: {$project['project_code']}";
        $notifMsg = "You are assigned to the installation crew for {$project['client_name']} ({$dateFmt}) at {$project['site_address']}.";
        $notifLink = "projects.php?id={$project_id}";
        $notifType = "crew_assignment";

        $nStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)");
        foreach ($crew_ids as $cUserId) {
            $cId = (int)$cUserId;
            if ($cId > 0) {
                $nStmt->bind_param("issss", $cId, $notifTitle, $notifMsg, $notifType, $notifLink);
                $nStmt->execute();
            }
        }
        $nStmt->close();
    }

    echo json_encode([
        'success' => true,
        'message' => 'Crew members assigned successfully!',
        'crew' => $assignedCrew
    ]);
    exit;
}

// ==========================================
// 3. CREATE / SAVE QUOTATION
// ==========================================
if ($action === 'save_quote') {
    $client_name = trim($_POST['client_name'] ?? '');
    $client_phone = trim($_POST['client_phone'] ?? '');
    $client_email = trim($_POST['client_email'] ?? '');
    $site_address = trim($_POST['site_address'] ?? '');
    $monthly_bill = (float)($_POST['monthly_bill'] ?? 0);
    $system_size_kwp = (float)($_POST['system_size_kwp'] ?? 5.0);
    $system_type = trim($_POST['system_type'] ?? 'Grid-Tied');
    $panel_model = trim($_POST['panel_model'] ?? 'Tongwei 580W N-Type TopCon');
    $inverter_model = trim($_POST['inverter_model'] ?? 'Deye 10kW Hybrid Inverter');
    $battery_specs = trim($_POST['battery_specs'] ?? 'None (Grid-Tied)');
    $contract_amount = (float)($_POST['contract_amount'] ?? 0);
    $downpayment_amount = (float)($_POST['downpayment_amount'] ?? ($contract_amount * 0.5));
    $balance_amount = max(0, $contract_amount - $downpayment_amount);
    $target_install_date = !empty($_POST['target_install_date']) ? $_POST['target_install_date'] : date('Y-m-d', strtotime('+10 days'));
    $notes = trim($_POST['notes'] ?? '');

    $panel_brand = trim($_POST['panel_brand'] ?? '');
    $inverter_brand = trim($_POST['inverter_brand'] ?? '');
    $battery_brand = trim($_POST['battery_brand'] ?? '');

    // Auto-detect brand if not explicitly provided
    if (empty($panel_brand)) {
        $pLower = strtolower($panel_model);
        if (strpos($pLower, 'seraphim') !== false) $panel_brand = 'Seraphim';
        elseif (strpos($pLower, 'tw') !== false || strpos($pLower, 'tongwei') !== false) $panel_brand = 'TW Solar';
        elseif (strpos($pLower, 'jinko') !== false) $panel_brand = 'Jinko Solar';
        elseif (strpos($pLower, 'trina') !== false) $panel_brand = 'Trina Solar';
        elseif (strpos($pLower, 'longi') !== false) $panel_brand = 'LONGi';
        elseif (strpos($pLower, 'canadian') !== false) $panel_brand = 'Canadian Solar';
        else $panel_brand = 'Seraphim';
    }

    if (empty($inverter_brand)) {
        $iLower = strtolower($inverter_model);
        if (strpos($iLower, 'growatt') !== false) $inverter_brand = 'Growatt';
        elseif (strpos($iLower, 'deye') !== false) $inverter_brand = 'Deye';
        elseif (strpos($iLower, 'huawei') !== false) $inverter_brand = 'Huawei';
        elseif (strpos($iLower, 'sungrow') !== false) $inverter_brand = 'Sungrow';
        elseif (strpos($iLower, 'solis') !== false) $inverter_brand = 'Solis';
        elseif (strpos($iLower, 'goodwe') !== false) $inverter_brand = 'GoodWe';
        elseif (strpos($iLower, 'sma') !== false) $inverter_brand = 'SMA';
        elseif (strpos($iLower, 'luxpower') !== false) $inverter_brand = 'Luxpower';
        else $inverter_brand = 'Growatt';
    }

    // If system is Grid-Tied (not Hybrid and not Off-Grid), battery is always None
    $sysLower = strtolower($system_type);
    if (strpos($sysLower, 'hybrid') === false && strpos($sysLower, 'off-grid') === false && strpos($sysLower, 'isolated') === false) {
        $battery_specs = 'None (Grid-Tied)';
        $battery_brand = 'None';
    } else {
        if (empty($battery_brand)) {
            $bLower = strtolower($battery_specs);
            if (strpos($bLower, 'none') !== false || empty($battery_specs)) $battery_brand = 'None';
            elseif (strpos($bLower, 'centrener') !== false) $battery_brand = 'Centrener';
            elseif (strpos($bLower, 'growatt') !== false) $battery_brand = 'Growatt';
            elseif (strpos($bLower, 'seraphim') !== false) $battery_brand = 'Seraphim';
            elseif (strpos($bLower, 'deye') !== false) $battery_brand = 'Deye';
            elseif (strpos($bLower, 'pylontech') !== false) $battery_brand = 'Pylontech';
            elseif (strpos($bLower, 'dyness') !== false) $battery_brand = 'Dyness';
            elseif (strpos($bLower, 'huawei') !== false) $battery_brand = 'Huawei';
            elseif (strpos($bLower, 'felicity') !== false) $battery_brand = 'Felicity Solar';
            else $battery_brand = 'None';
        }
    }

    $rawBom = $_POST['bom'] ?? '[]';
    $bomItems = is_array($rawBom) ? $rawBom : json_decode($rawBom, true) ?? [];
    $bomJson = json_encode($bomItems, JSON_UNESCAPED_SLASHES);

    if (empty($client_name)) {
        echo json_encode(['success' => false, 'message' => 'Client Name is required']);
        exit;
    }

    $quoteNum = "QUO-" . date('Ymd') . "-" . rand(10, 99);

    // System topology detection
    $sysLower = strtolower($system_type);
    $isGridTied = (strpos($sysLower, 'grid-tied') !== false || (strpos($sysLower, 'hybrid') === false && strpos($sysLower, 'off-grid') === false && strpos($sysLower, 'isolated') === false));

    // Official Ananeo Engineering Model (ananeo.com.ph/calculator):
    if ($isGridTied) {
        $electricityRate = !empty($_POST['utility_rate']) ? (float)$_POST['utility_rate'] : 14.81;
        $psh = 4.6; // National Philippine PSH average
        $systemEfficiency = 0.80; // 80% system performance ratio
        $savingsMultiplier = 0.95; // 95% annual savings multiplier
        $annualOutputKWh = round($system_size_kwp * $psh * 365 * $systemEfficiency, 2); // system_size_kwp * 1343.2
        $annualOutputMWh = round($annualOutputKWh / 1000, 2);
        $annual_savings = round($annualOutputKWh * $electricityRate * $savingsMultiplier, 2);
        $estimated_monthly_savings = round($annual_savings / 12, 2);
    } else {
        $electricityRate = !empty($_POST['utility_rate']) ? (float)$_POST['utility_rate'] : 12.00;
        $annualOutputKWh = round($system_size_kwp * 4.0 * 365, 2);
        $annualOutputMWh = round($annualOutputKWh / 1000, 1);
        $estimated_monthly_savings = round(($annualOutputKWh / 12) * $electricityRate, 2);
        $annual_savings = round($estimated_monthly_savings * 12, 2);
    }
    
    $payback_years = ($annual_savings > 0 && $contract_amount > 0) ? round($contract_amount / $annual_savings, 1) : 0.0;
    
    $co2_reduction_tons = round(($annualOutputKWh * 0.71) / 1000, 1);
    $coal_save_tons = round(($annualOutputKWh * 20 * 0.40) / 1000, 1);
    $trees_reduced = (int)round(($annualOutputKWh * 0.71) / 21.8);

    $stmt = $conn->prepare("
        INSERT INTO solar_quotations 
        (quote_number, client_name, client_phone, client_email, site_address, monthly_bill, system_size_kwp, system_type, panel_model, inverter_model, battery_specs, contract_amount, downpayment_amount, balance_amount, estimated_monthly_savings, payback_years, current_stage, stage_name, assigned_team, target_install_date, notes, status, bom_json, panel_brand, inverter_brand, battery_brand, annual_output_mwh, annual_savings, co2_reduction_tons, coal_save_tons, trees_reduced, utility_rate) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 4, 'Quote Issuance', 'Adm', ?, ?, 'Accepted', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param(
        "sssssddssssdddddssssssddddid",
        $quoteNum,
        $client_name,
        $client_phone,
        $client_email,
        $site_address,
        $monthly_bill,
        $system_size_kwp,
        $system_type,
        $panel_model,
        $inverter_model,
        $battery_specs,
        $contract_amount,
        $downpayment_amount,
        $balance_amount,
        $estimated_monthly_savings,
        $payback_years,
        $target_install_date,
        $notes,
        $bomJson,
        $panel_brand,
        $inverter_brand,
        $battery_brand,
        $annualOutputMWh,
        $annual_savings,
        $co2_reduction_tons,
        $coal_save_tons,
        $trees_reduced,
        $electricityRate
    );

    if ($stmt->execute()) {
        $newQuoteId = $conn->insert_id;

        // Auto-sync / record client in solar_clients
        try {
            $chkClient = $conn->prepare("SELECT id FROM solar_clients WHERE client_name = ? LIMIT 1");
            if ($chkClient) {
                $chkClient->bind_param("s", $client_name);
                $chkClient->execute();
                $existingClient = $chkClient->get_result()->fetch_assoc();
                $chkClient->close();

                if (!$existingClient) {
                    $code = 'CLI-' . date('Ym') . '-' . str_pad(rand(10, 999), 3, '0', STR_PAD_LEFT);
                    $type = (stripos($client_name, 'Inc') !== false || stripos($client_name, 'Corp') !== false || stripos($client_name, 'Warehousing') !== false) ? 'Commercial' : 'Residential';
                    $insClient = $conn->prepare("
                        INSERT INTO solar_clients 
                        (client_code, client_name, client_type, client_phone, client_email, site_address, utility_rate, monthly_electric_bill, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    if ($insClient) {
                        $insClient->bind_param(
                            "ssssssdds",
                            $code, $client_name, $type, $client_phone, $client_email, $site_address,
                            $electricityRate, $monthly_bill, $notes
                        );
                        $insClient->execute();
                        $insClient->close();
                    }
                }
            }
        } catch (Exception $ce) {
            // Non-blocking client sync
        }

        echo json_encode([
            'success' => true,
            'message' => "Quotation #{$quoteNum} generated successfully!",
            'quote_id' => $newQuoteId,
            'quote_number' => $quoteNum
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => "Database error: " . $stmt->error]);
    }
    exit;
}

// ==========================================
// 3B. DELETE QUOTATION
// ==========================================
if ($action === 'delete_quote') {
    $quote_id = (int)($_POST['quote_id'] ?? 0);
    if ($quote_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid quotation ID.']);
        exit;
    }

    $qRes = $conn->query("SELECT id, quote_number, is_converted, converted_project_code FROM solar_quotations WHERE id = {$quote_id}");
    $quote = $qRes ? $qRes->fetch_assoc() : null;
    if (!$quote) {
        echo json_encode(['success' => false, 'message' => 'Quotation not found or already deleted.']);
        exit;
    }

    $delStmt = $conn->prepare("DELETE FROM solar_quotations WHERE id = ?");
    $delStmt->bind_param("i", $quote_id);
    if ($delStmt->execute()) {
        $delStmt->close();

        // Query fresh summary statistics
        $statsRes = $conn->query("
            SELECT 
                COUNT(*) AS total_quotes,
                COALESCE(SUM(contract_amount), 0) AS pipeline_value,
                COALESCE(SUM(downpayment_amount), 0) AS downpayments,
                COALESCE(SUM(CASE WHEN status = 'Accepted' OR current_stage >= 5 THEN 1 ELSE 0 END), 0) AS accepted_count,
                COALESCE(SUM(CASE WHEN is_converted = 1 THEN 1 ELSE 0 END), 0) AS converted_count
            FROM solar_quotations
        ");
        $stats = $statsRes ? $statsRes->fetch_assoc() : [
            'total_quotes' => 0,
            'pipeline_value' => 0,
            'downpayments' => 0,
            'accepted_count' => 0,
            'converted_count' => 0
        ];

        echo json_encode([
            'success' => true,
            'message' => "Quotation #{$quote['quote_number']} deleted successfully.",
            'deleted_id' => $quote_id,
            'quote_number' => $quote['quote_number'],
            'stats' => [
                'total_quotes' => (int)$stats['total_quotes'],
                'pipeline_value' => (float)$stats['pipeline_value'],
                'formatted_pipeline_value' => number_format((float)$stats['pipeline_value'], 2),
                'downpayments' => (float)$stats['downpayments'],
                'formatted_downpayments' => number_format((float)$stats['downpayments'], 2),
                'accepted_count' => (int)$stats['accepted_count'],
                'formatted_accepted_count' => number_format((int)$stats['accepted_count']),
                'converted_count' => (int)$stats['converted_count'],
                'formatted_converted_count' => number_format((int)$stats['converted_count'])
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $delStmt->error]);
    }
    exit;
}

// ==========================================
// 4. RECORD BOOKKEEPING TRANSACTION
// ==========================================
if ($action === 'add_bookkeeping_transaction') {
    $project_id = (int)($_POST['project_id'] ?? 0);
    $type = $_POST['transaction_type'] ?? 'Income'; // Income or Expense
    $category = trim($_POST['category'] ?? 'Progress Billing');
    $amount = (float)($_POST['amount'] ?? 0);
    $payment_method = trim($_POST['payment_method'] ?? 'Bank Transfer');
    $reference_number = trim($_POST['reference_number'] ?? '');
    $transaction_date = !empty($_POST['transaction_date']) ? $_POST['transaction_date'] : date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');
    $recorded_by = $_SESSION['username'] ?? 'Admin';

    if ($amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid amount greater than zero.']);
        exit;
    }

    $project_code = null;
    $client_name = null;
    if ($project_id > 0) {
        $pRes = $conn->query("SELECT project_code, client_name FROM solar_projects WHERE id = {$project_id}");
        if ($pRow = $pRes->fetch_assoc()) {
            $project_code = $pRow['project_code'];
            $client_name = $pRow['client_name'];
        }
    }

    $stmt = $conn->prepare("
        INSERT INTO bookkeeping_records 
        (project_id, project_code, client_name, transaction_type, category, amount, payment_method, reference_number, transaction_date, notes, recorded_by) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("issssdsssss", $project_id, $project_code, $client_name, $type, $category, $amount, $payment_method, $reference_number, $transaction_date, $notes, $recorded_by);

    if ($stmt->execute()) {
        // If income tied to project, reduce project balance
        if ($project_id > 0 && $type === 'Income') {
            $conn->query("UPDATE solar_projects SET balance_amount = GREATEST(0, balance_amount - {$amount}) WHERE id = {$project_id}");
        } elseif ($project_id > 0 && $type === 'Expense') {
            $conn->query("UPDATE solar_projects SET expenses_amount = expenses_amount + {$amount} WHERE id = {$project_id}");
        }

        echo json_encode([
            'success' => true,
            'message' => 'Transaction successfully logged in financial ledger.'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    exit;
}

// ==========================================
// 5. GET NOTIFICATIONS (POLLING / DROPDOWN)
// ==========================================
if ($action === 'get_notifications') {
    $user_id = (int)($_SESSION['user_id'] ?? 0);
    $role = $_SESSION['role'] ?? 'staff';

    if ($role === 'admin') {
        $stmt = $conn->prepare("
            SELECT n.*, u.username as recipient_name, u.role as recipient_role 
            FROM notifications n 
            LEFT JOIN users u ON n.user_id = u.id 
            ORDER BY n.created_at DESC 
            LIMIT 20
        ");
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $stmt = $conn->prepare("
            SELECT n.*, 'You' as recipient_name 
            FROM notifications n 
            WHERE n.user_id = ? 
            ORDER BY n.created_at DESC 
            LIMIT 20
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
    }

    $notifications = [];
    $unreadCount = 0;
    while ($r = $res->fetch_assoc()) {
        if ((int)$r['is_read'] === 0) $unreadCount++;
        $notifications[] = $r;
    }
    $stmt->close();

    echo json_encode([
        'success' => true,
        'notifications' => $notifications,
        'unread_count' => $unreadCount
    ]);
    exit;
}

// ==========================================
// 6. MARK NOTIFICATIONS AS READ
// ==========================================
if ($action === 'mark_notifications_read' || $action === 'mark_all_notifications_read') {
    $user_id = (int)($_SESSION['user_id'] ?? 0);
    $role = $_SESSION['role'] ?? 'staff';

    if ($role === 'admin') {
        $conn->query("UPDATE notifications SET is_read = 1 WHERE is_read = 0");
    } else {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    echo json_encode(['success' => true]);
    exit;
}

// ==========================================
// 7. UPDATE PROJECT STAGE & PROGRESS
// ==========================================
if ($action === 'update_project_stage') {
    $project_id = (int)($_POST['project_id'] ?? 0);
    $new_stage = (int)($_POST['current_stage'] ?? $_POST['stage'] ?? 0);
    $install_status = trim($_POST['installation_status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $user_id = (int)$_SESSION['user_id'];
    $username = $_SESSION['username'] ?? 'User';
    $role = $_SESSION['role'] ?? 'staff';

    if ($project_id <= 0 || $new_stage < 1 || $new_stage > 7) {
        echo json_encode(['success' => false, 'message' => 'Invalid project ID or milestone stage (1-7).']);
        exit;
    }

    $pRes = $conn->query("SELECT * FROM solar_projects WHERE id = {$project_id}");
    $project = $pRes ? $pRes->fetch_assoc() : null;
    if (!$project) {
        echo json_encode(['success' => false, 'message' => 'Project not found.']);
        exit;
    }

    // If staff, verify crew assignment
    require_once __DIR__ . '/../../staff/includes/assignment_helper.php';
    if ($role !== 'admin' && !isUserAssignedToCrew($project['assigned_crew_json'] ?? '', $user_id, $username)) {
        echo json_encode(['success' => false, 'message' => 'You are not assigned to this project crew.']);
        exit;
    }

    $stagesMap = [
        1 => 'Site Survey & Engineering Assessment',
        2 => 'BOM Hardware Staged & Dispatched',
        3 => 'Roof Racking, Flashings & Mounting',
        4 => 'PV Modules & DC String Wiring',
        5 => 'Inverter, BOS & Battery Wiring',
        6 => 'Testing & Electrical Commissioning',
        7 => 'Utility Net-Metering & Client Handover'
    ];
    $new_stage_name = $stagesMap[$new_stage] ?? 'In Progress';

    if (empty($install_status)) {
        if ($new_stage === 7) {
            $install_status = 'Completed';
        } elseif ($new_stage >= 2) {
            $install_status = 'In Progress';
        } else {
            $install_status = 'Scheduled';
        }
    }

    $overall_status = ($new_stage === 7 && $install_status === 'Completed') ? 'Completed' : 'Active';
    $old_stage = (int)($project['current_stage'] ?? 1);

    // Update project record
    $updStmt = $conn->prepare("
        UPDATE solar_projects 
        SET current_stage = ?, stage_name = ?, installation_status = ?, status = ?, updated_at = NOW() 
        WHERE id = ?
    ");
    $updStmt->bind_param("isssi", $new_stage, $new_stage_name, $install_status, $overall_status, $project_id);
    if (!$updStmt->execute()) {
        echo json_encode(['success' => false, 'message' => 'Database error updating stage: ' . $updStmt->error]);
        exit;
    }
    $updStmt->close();

    // Default timeline remarks if blank
    if (empty($remarks)) {
        $remarks = "Milestone updated from Stage {$old_stage} to Stage {$new_stage}: {$new_stage_name} ({$install_status}).";
    }

    // Insert timeline audit log
    $teamBadge = ($role === 'admin') ? 'Admin Operations' : 'Field Crew';
    $tlStmt = $conn->prepare("
        INSERT INTO solar_project_timeline 
        (project_id, from_stage, to_stage, stage_name, team_badge, remarks, updated_by) 
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $tlStmt->bind_param("iiissss", $project_id, $old_stage, $new_stage, $new_stage_name, $teamBadge, $remarks, $username);
    $tlStmt->execute();
    $tlStmt->close();

    // Automated Notifications
    if ($role === 'admin') {
        $crew = json_decode($project['assigned_crew_json'] ?? '[]', true) ?: [];
        foreach ($crew as $c) {
            $cUserId = (int)($c['user_id'] ?? 0);
            if ($cUserId > 0) {
                $nMsg = "Project {$project['project_code']} milestone was updated to Stage {$new_stage} ({$new_stage_name}) by Management.";
                $nStmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, 'Milestone Updated', ?, 'progress_update', 'projects.php')");
                if ($nStmt) {
                    $nStmt->bind_param("is", $cUserId, $nMsg);
                    $nStmt->execute();
                    $nStmt->close();
                }
            }
        }
    } else {
        $nMsg = "Field crew {$username} updated {$project['project_code']} to Stage {$new_stage} ({$new_stage_name}). Status: {$install_status}. Note: {$remarks}";
        $escMsg = $conn->real_escape_string($nMsg);
        $conn->query("INSERT INTO notifications (user_id, title, message, type, link) VALUES (1, 'Field Milestone Updated: {$project['project_code']}', '{$escMsg}', 'progress_update', 'projects.php')");
    }

    $progressPct = min(100, max(14, round(($new_stage / 7) * 100)));

    echo json_encode([
        'success' => true,
        'message' => "Project {$project['project_code']} progress successfully updated to Stage {$new_stage}: {$new_stage_name}!",
        'project_id' => $project_id,
        'stage' => $new_stage,
        'stage_name' => $new_stage_name,
        'installation_status' => $install_status,
        'status' => $overall_status,
        'progress_pct' => $progressPct
    ]);
    exit;
}

// ==========================================
// 8. GET PROJECT TIMELINE
// ==========================================
if ($action === 'get_project_timeline') {
    $project_id = (int)($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
    if ($project_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid project ID.']);
        exit;
    }

    $tlRes = $conn->query("SELECT * FROM solar_project_timeline WHERE project_id = {$project_id} ORDER BY created_at DESC");
    $timeline = [];
    if ($tlRes) {
        while ($t = $tlRes->fetch_assoc()) $timeline[] = $t;
    }

    echo json_encode(['success' => true, 'timeline' => $timeline]);
    exit;
}

// ==========================================
// 9. NET-METERING ACTIONS
// ==========================================
if ($action === 'save_net_metering') {
    $id = (int)($_POST['id'] ?? 0);
    $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
    $project_code = trim($_POST['project_code'] ?? '');
    $client_name = trim($_POST['client_name'] ?? '');
    $client_phone = trim($_POST['client_phone'] ?? '');
    $client_email = trim($_POST['client_email'] ?? '');
    $site_address = trim($_POST['site_address'] ?? '');
    $utility_provider = trim($_POST['utility_provider'] ?? 'NEECO II - Area 1');
    $sin_number = trim($_POST['sin_number'] ?? '');
    $meter_number = trim($_POST['meter_number'] ?? '');
    $transformer_id = trim($_POST['transformer_id'] ?? '');
    $system_size_kwp = (float)($_POST['system_size_kwp'] ?? 0.0);
    $system_type = trim($_POST['system_type'] ?? 'Grid-Tied');
    $inverter_model = trim($_POST['inverter_model'] ?? '');
    $inverter_serial = trim($_POST['inverter_serial'] ?? '');
    $current_stage = (int)($_POST['current_stage'] ?? 1);
    if ($current_stage < 1 || $current_stage > 6) $current_stage = 1;
    $status = trim($_POST['status'] ?? 'Under Evaluation');
    $target_date = !empty($_POST['target_completion_date']) ? $_POST['target_completion_date'] : null;
    $assigned_engineer = trim($_POST['assigned_engineer'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $stagesMap = [
        1 => 'Application Dossier Submitted',
        2 => 'Distribution Impact Study (DIS)',
        3 => 'LGU Electrical Inspection (CFI/CFEI)',
        4 => 'Net-Metering Agreement (NMA) Executed',
        5 => 'Bi-directional Meter Installed',
        6 => 'Commissioned & Grid Energized'
    ];
    $stage_name = $stagesMap[$current_stage] ?? 'Application Dossier Submitted';

    if (empty($client_name)) {
        echo json_encode(['success' => false, 'message' => 'Client Name is required.']);
        exit;
    }

    // Auto-resolve project details if project_id provided
    if ($project_id && empty($project_code)) {
        $pRes = $conn->query("SELECT project_code, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, inverter_model FROM solar_projects WHERE id = {$project_id}");
        if ($pRow = $pRes->fetch_assoc()) {
            $project_code = $pRow['project_code'];
            if (empty($client_name)) $client_name = $pRow['client_name'];
            if (empty($client_phone)) $client_phone = $pRow['client_phone'];
            if (empty($client_email)) $client_email = $pRow['client_email'];
            if (empty($site_address)) $site_address = $pRow['site_address'];
            if ($system_size_kwp <= 0) $system_size_kwp = (float)$pRow['system_size_kwp'];
            if (empty($system_type)) $system_type = $pRow['system_type'];
            if (empty($inverter_model)) $inverter_model = $pRow['inverter_model'];
        }
    }

    if ($id > 0) {
        // Update existing application
        $stmt = $conn->prepare("
            UPDATE solar_net_metering 
            SET project_id = ?, project_code = ?, client_name = ?, client_phone = ?, client_email = ?, site_address = ?, utility_provider = ?, sin_number = ?, meter_number = ?, transformer_id = ?, system_size_kwp = ?, system_type = ?, inverter_model = ?, inverter_serial = ?, current_stage = ?, stage_name = ?, status = ?, target_completion_date = ?, assigned_engineer = ?, notes = ?
            WHERE id = ?
        ");
        $stmt->bind_param(
            "isssssssssdsssisssssi",
            $project_id, $project_code, $client_name, $client_phone, $client_email, $site_address,
            $utility_provider, $sin_number, $meter_number, $transformer_id, $system_size_kwp,
            $system_type, $inverter_model, $inverter_serial, $current_stage, $stage_name,
            $status, $target_date, $assigned_engineer, $notes, $id
        );
        if ($stmt->execute()) {
            $stmt->close();
            echo json_encode(['success' => true, 'message' => 'Net-Metering application updated successfully!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
    } else {
        // Create new application number
        $year = date('Y');
        $chkCode = $conn->query("SELECT COUNT(*) AS cnt FROM solar_net_metering WHERE application_number LIKE 'NM-{$year}-%'");
        $seq = ($chkCode ? (int)$chkCode->fetch_assoc()['cnt'] : 0) + 1;
        $appNum = "NM-{$year}-" . str_pad($seq, 3, '0', STR_PAD_LEFT);

        $defaultDocs = json_encode([
            'doc_sld' => true,
            'doc_yellow_card' => true,
            'doc_specs' => true,
            'doc_cert' => false,
            'doc_dis_paid' => false,
            'doc_cfi' => false,
            'doc_nma_signed' => false,
            'doc_meter_sealed' => false
        ]);

        $stmt = $conn->prepare("
            INSERT INTO solar_net_metering 
            (application_number, project_id, project_code, client_name, client_phone, client_email, site_address, utility_provider, sin_number, meter_number, transformer_id, system_size_kwp, system_type, inverter_model, inverter_serial, current_stage, stage_name, status, target_completion_date, assigned_engineer, checklist_json, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "sisssssssssdsssissssss",
            $appNum, $project_id, $project_code, $client_name, $client_phone, $client_email, $site_address,
            $utility_provider, $sin_number, $meter_number, $transformer_id, $system_size_kwp,
            $system_type, $inverter_model, $inverter_serial, $current_stage, $stage_name,
            $status, $target_date, $assigned_engineer, $defaultDocs, $notes
        );
        if ($stmt->execute()) {
            $newId = $conn->insert_id;
            $stmt->close();
            echo json_encode([
                'success' => true,
                'message' => "Net-Metering Application #{$appNum} registered successfully!",
                'id' => $newId,
                'application_number' => $appNum
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
    }
    exit;
}

if ($action === 'update_net_metering_stage') {
    $id = (int)($_POST['id'] ?? 0);
    $current_stage = (int)($_POST['current_stage'] ?? 1);
    if ($current_stage < 1 || $current_stage > 6) $current_stage = 1;
    $status = trim($_POST['status'] ?? 'Under Evaluation');
    $dis_fee = (float)($_POST['dis_fee'] ?? 0.0);
    $dis_fee_status = trim($_POST['dis_fee_status'] ?? 'Unpaid');
    $dis_completion_date = !empty($_POST['dis_completion_date']) ? $_POST['dis_completion_date'] : null;
    $cfi_reference = trim($_POST['cfi_reference'] ?? '');
    $cfi_approved_date = !empty($_POST['cfi_approved_date']) ? $_POST['cfi_approved_date'] : null;
    $nma_executed_date = !empty($_POST['nma_executed_date']) ? $_POST['nma_executed_date'] : null;
    $meter_number = trim($_POST['meter_number'] ?? '');
    $meter_installed_date = !empty($_POST['meter_installed_date']) ? $_POST['meter_installed_date'] : null;
    $energization_date = !empty($_POST['energization_date']) ? $_POST['energization_date'] : null;
    $assigned_engineer = trim($_POST['assigned_engineer'] ?? '');
    $checklist_json = $_POST['checklist_json'] ?? null;
    $notes = trim($_POST['notes'] ?? '');

    $stagesMap = [
        1 => 'Application Dossier Submitted',
        2 => 'Distribution Impact Study (DIS)',
        3 => 'LGU Electrical Inspection (CFI/CFEI)',
        4 => 'Net-Metering Agreement (NMA) Executed',
        5 => 'Bi-directional Meter Installed',
        6 => 'Commissioned & Grid Energized'
    ];
    $stage_name = $stagesMap[$current_stage] ?? 'Application Dossier Submitted';

    if ($current_stage === 6 && empty($energization_date)) {
        $energization_date = date('Y-m-d');
        $status = 'Energized';
    }

    $stmt = $conn->prepare("
        UPDATE solar_net_metering 
        SET current_stage = ?, stage_name = ?, status = ?, dis_fee = ?, dis_fee_status = ?,
            dis_completion_date = ?, cfi_reference = ?, cfi_approved_date = ?, nma_executed_date = ?,
            meter_number = ?, meter_installed_date = ?, energization_date = ?, assigned_engineer = ?,
            checklist_json = COALESCE(?, checklist_json), notes = ?
        WHERE id = ?
    ");
    $stmt->bind_param(
        "issdsssssssssssi",
        $current_stage, $stage_name, $status, $dis_fee, $dis_fee_status,
        $dis_completion_date, $cfi_reference, $cfi_approved_date, $nma_executed_date,
        $meter_number, $meter_installed_date, $energization_date, $assigned_engineer,
        $checklist_json, $notes, $id
    );

    if ($stmt->execute()) {
        $stmt->close();

        // If advanced to Stage 6 (Energized), synchronize tied project stage to 7 (Utility Net-Metering & Client Handover)
        $nmRow = $conn->query("SELECT project_id, project_code, application_number, client_name, utility_provider FROM solar_net_metering WHERE id = {$id}")->fetch_assoc();
        if ($nmRow && !empty($nmRow['project_id']) && ($current_stage === 6 || $status === 'Energized')) {
            $pId = (int)$nmRow['project_id'];
            $conn->query("
                UPDATE solar_projects 
                SET current_stage = 7, stage_name = 'Utility Net-Metering & Client Handover', installation_status = 'Completed', status = 'Completed', updated_at = NOW() 
                WHERE id = {$pId}
            ");

            // Log timeline event
            $adminUser = $_SESSION['username'] ?? 'Admin';
            $tlMsg = "Net-Metering energization active ({$nmRow['application_number']}) via {$nmRow['utility_provider']}. Parallel grid turn-on complete.";
            $tl = $conn->prepare("INSERT INTO solar_project_timeline (project_id, from_stage, to_stage, stage_name, team_badge, remarks, updated_by) VALUES (?, 6, 7, 'Utility Net-Metering & Client Handover', 'Utility Compliance', ?, ?)");
            $tl->bind_param("iss", $pId, $tlMsg, $adminUser);
            $tl->execute();
            $tl->close();
        }

        echo json_encode([
            'success' => true,
            'message' => "Net-Metering workflow stage updated to: {$stage_name} ({$status})"
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    exit;
}

if ($action === 'delete_net_metering') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Net-Metering ID.']);
        exit;
    }

    $chk = $conn->query("SELECT application_number FROM solar_net_metering WHERE id = {$id}")->fetch_assoc();
    $appNum = $chk['application_number'] ?? 'Record';

    $del = $conn->prepare("DELETE FROM solar_net_metering WHERE id = ?");
    $del->bind_param("i", $id);
    if ($del->execute()) {
        $del->close();
        echo json_encode([
            'success' => true,
            'message' => "Net-Metering Application #{$appNum} deleted successfully."
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $del->error]);
    }
    exit;
}

if ($action === 'get_net_metering_details') {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        exit;
    }
    $res = $conn->query("
        SELECT nm.*, p.balance_amount, p.contract_amount, p.quote_number
        FROM solar_net_metering nm
        LEFT JOIN solar_projects p ON nm.project_id = p.id
        WHERE nm.id = {$id}
    ");
    $item = $res ? $res->fetch_assoc() : null;
    if (!$item) {
        echo json_encode(['success' => false, 'message' => 'Record not found']);
        exit;
    }
    echo json_encode(['success' => true, 'data' => $item]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
exit;
