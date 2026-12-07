<?php
// admin/api/solar_workflow_schema.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../conn/conn.php';
global $conn;

function ensureSolarWorkflowSchema($conn = null) {
    if (!$conn || !($conn instanceof mysqli)) {
        global $conn;
    }
    if (!$conn || !($conn instanceof mysqli)) {
        return;
    }
    // 1. Check solar_quotations columns
    $cols = $conn->query("SHOW COLUMNS FROM solar_quotations");
    $qFields = [];
    if ($cols) {
        while ($r = $cols->fetch_assoc()) $qFields[] = $r['Field'];
    }
    if (!in_array('bom_json', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN bom_json LONGTEXT NULL");
    if (!in_array('is_converted', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN is_converted TINYINT(1) DEFAULT 0");
    if (!in_array('converted_project_code', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN converted_project_code VARCHAR(50) NULL");
    if (!in_array('panel_brand', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN panel_brand VARCHAR(100) NULL");
    if (!in_array('inverter_brand', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN inverter_brand VARCHAR(100) NULL");
    if (!in_array('battery_brand', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN battery_brand VARCHAR(100) NULL");
    if (!in_array('annual_output_mwh', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN annual_output_mwh DECIMAL(8,2) DEFAULT 0.00");
    if (!in_array('annual_savings', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN annual_savings DECIMAL(12,2) DEFAULT 0.00");
    if (!in_array('co2_reduction_tons', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN co2_reduction_tons DECIMAL(8,2) DEFAULT 0.00");
    if (!in_array('coal_save_tons', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN coal_save_tons DECIMAL(8,2) DEFAULT 0.00");
    if (!in_array('trees_reduced', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN trees_reduced INT DEFAULT 0");
    if (!in_array('utility_rate', $qFields)) $conn->query("ALTER TABLE solar_quotations ADD COLUMN utility_rate DECIMAL(6,2) DEFAULT 14.81");

    // Recalculate and backfill any legacy quotes using official ananeo.com.ph/calculator engineering formulas:
    // 1. Grid-Tied systems: 4.6 PSH, 80% system performance ratio (0.80), 0.95 savings multiplier, ₱14.81/kWh (NEECO default)
    $conn->query("
        UPDATE solar_quotations 
        SET 
            utility_rate = 14.81,
            annual_output_mwh = ROUND((system_size_kwp * 4.6 * 365 * 0.80) / 1000, 2),
            annual_savings = ROUND(system_size_kwp * 4.6 * 365 * 0.80 * 14.81 * 0.95, 2),
            estimated_monthly_savings = ROUND((system_size_kwp * 4.6 * 365 * 0.80 * 14.81 * 0.95) / 12, 2),
            payback_years = CASE 
                WHEN contract_amount > 0 AND (system_size_kwp * 4.6 * 365 * 0.80 * 14.81 * 0.95) > 0 
                THEN ROUND(contract_amount / (system_size_kwp * 4.6 * 365 * 0.80 * 14.81 * 0.95), 1) 
                ELSE 0.0 
            END,
            co2_reduction_tons = ROUND((system_size_kwp * 4.6 * 365 * 0.80 * 0.71) / 1000, 1),
            coal_save_tons = ROUND((system_size_kwp * 4.6 * 365 * 0.80 * 20 * 0.40) / 1000, 1),
            trees_reduced = ROUND((system_size_kwp * 4.6 * 365 * 0.80 * 0.71) / 21.8)
        WHERE system_size_kwp > 0 AND (system_type = 'Grid-Tied' OR system_type LIKE '%Grid-Tied%' OR battery_specs = 'None (Grid-Tied)' OR battery_specs = 'None' OR battery_brand = 'None')
    ");

    // 2. Hybrid systems fallback
    $conn->query("
        UPDATE solar_quotations 
        SET 
            utility_rate = 12.00,
            estimated_monthly_savings = ROUND(((system_size_kwp * 4.0 * 365) / 12) * 12.00, 2),
            annual_savings = ROUND((system_size_kwp * 4.0 * 365) * 12.00, 2),
            annual_output_mwh = ROUND((system_size_kwp * 4.0 * 365) / 1000, 1),
            payback_years = CASE 
                WHEN (system_size_kwp * 4.0 * 365 * 12.00) > 0 AND contract_amount > 0 
                THEN ROUND(contract_amount / (system_size_kwp * 4.0 * 365 * 12.00), 1) 
                ELSE 0.0 
            END,
            co2_reduction_tons = ROUND((system_size_kwp * 4.0 * 365 * 0.71) / 1000, 1),
            coal_save_tons = ROUND((system_size_kwp * 4.0 * 365 * 20 * 0.40) / 1000, 1),
            trees_reduced = ROUND((system_size_kwp * 4.0 * 365 * 0.71) / 21.8)
        WHERE system_size_kwp > 0 AND (system_type != 'Grid-Tied' AND system_type NOT LIKE '%Grid-Tied%') AND (estimated_monthly_savings = 8500.00 OR estimated_monthly_savings <= 0 OR annual_output_mwh = 0)
    ");

    // 2. Check solar_projects columns
    $pCols = $conn->query("SHOW COLUMNS FROM solar_projects");
    $pFields = [];
    if ($pCols) {
        while ($r = $pCols->fetch_assoc()) $pFields[] = $r['Field'];
    }
    if (!in_array('assigned_crew_json', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN assigned_crew_json LONGTEXT NULL");
    if (!in_array('materials_deducted', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN materials_deducted TINYINT(1) DEFAULT 0");
    if (!in_array('bom_json', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN bom_json LONGTEXT NULL");
    if (!in_array('installation_status', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN installation_status VARCHAR(50) DEFAULT 'Scheduled'");
    if (!in_array('balance_amount', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN balance_amount DECIMAL(12,2) DEFAULT 0.00");
    if (!in_array('paid_amount', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN paid_amount DECIMAL(12,2) DEFAULT 0.00");
    if (!in_array('expenses_amount', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN expenses_amount DECIMAL(12,2) DEFAULT 0.00");
    if (!in_array('inverter_model', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN inverter_model VARCHAR(150) NULL");
    if (!in_array('battery_specs', $pFields)) $conn->query("ALTER TABLE solar_projects ADD COLUMN battery_specs VARCHAR(150) NULL");

    // 2B. Ensure solar_project_timeline table exists
    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_project_timeline (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            from_stage INT DEFAULT 1,
            to_stage INT DEFAULT 1,
            stage_name VARCHAR(150) NOT NULL,
            team_badge VARCHAR(50) DEFAULT 'Field Crew',
            remarks TEXT NULL,
            updated_by VARCHAR(100) DEFAULT 'System',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 2C. Normalize legacy project stages to standard 7 installation milestone stages
    $conn->query("
        UPDATE solar_projects 
        SET current_stage = CASE 
                WHEN status = 'Completed' OR current_stage >= 11 THEN 7 
                WHEN current_stage = 8 AND materials_deducted = 1 THEN 3
                WHEN current_stage = 8 THEN 2
                WHEN current_stage > 7 THEN 4
                WHEN current_stage < 1 THEN 1
                ELSE current_stage 
            END,
            stage_name = CASE
                WHEN current_stage = 1 THEN 'Site Survey & Engineering Assessment'
                WHEN current_stage = 2 THEN 'BOM Hardware Staged & Dispatched'
                WHEN current_stage = 3 THEN 'Roof Racking, Flashings & Mounting'
                WHEN current_stage = 4 THEN 'PV Modules & DC String Wiring'
                WHEN current_stage = 5 THEN 'Inverter, BOS & Battery Wiring'
                WHEN current_stage = 6 THEN 'Testing & Electrical Commissioning'
                WHEN current_stage >= 7 THEN 'Utility Net-Metering & Client Handover'
                ELSE stage_name
            END,
            installation_status = CASE
                WHEN current_stage = 7 AND status = 'Completed' THEN 'Completed'
                WHEN current_stage >= 2 THEN 'In Progress'
                ELSE 'Scheduled'
            END
        WHERE current_stage > 7 OR stage_name LIKE '%Project Created%' OR stage_name LIKE '%Downpayment%'
    ");

    // 3. Create calendar_events table
    $conn->query("
        CREATE TABLE IF NOT EXISTS calendar_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NULL,
            project_code VARCHAR(50) NULL,
            title VARCHAR(255) NOT NULL,
            event_type ENUM('Installation', 'Site Survey', 'Testing & Commissioning', 'Maintenance', 'Meeting') DEFAULT 'Installation',
            start_date DATETIME NOT NULL,
            end_date DATETIME NULL,
            location VARCHAR(255) NULL,
            assigned_crew_json LONGTEXT NULL,
            description TEXT NULL,
            status VARCHAR(50) DEFAULT 'Confirmed',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(start_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 4. Create notifications table
    $conn->query("
        CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'crew_assignment',
            link VARCHAR(255) NULL,
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(user_id),
            INDEX(is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 5. Create bookkeeping_records table
    $conn->query("
        CREATE TABLE IF NOT EXISTS bookkeeping_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NULL,
            project_code VARCHAR(50) NULL,
            client_name VARCHAR(150) NULL,
            transaction_type ENUM('Income', 'Expense') NOT NULL,
            category VARCHAR(100) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_method VARCHAR(50) DEFAULT 'Bank Transfer',
            reference_number VARCHAR(100) NULL,
            transaction_date DATE NOT NULL,
            notes TEXT NULL,
            recorded_by VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(transaction_type),
            INDEX(transaction_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 6. Create solar_maintenance_records table
    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_maintenance_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            maintenance_code VARCHAR(50) NOT NULL UNIQUE,
            project_id INT NULL,
            project_code VARCHAR(50) NULL,
            client_name VARCHAR(150) NOT NULL,
            client_phone VARCHAR(50) NULL,
            client_email VARCHAR(100) NULL,
            site_address TEXT NULL,
            system_size_kwp DECIMAL(8,2) DEFAULT 0.00,
            system_type VARCHAR(50) DEFAULT 'Grid-Tied',
            inverter_model VARCHAR(150) NULL,
            battery_specs VARCHAR(150) NULL,
            service_type VARCHAR(100) DEFAULT 'Periodic 6-Month Cleaning',
            priority ENUM('Routine', 'High', 'Urgent / Critical') DEFAULT 'Routine',
            scheduled_date DATE NOT NULL,
            completed_date DATE NULL,
            assigned_crew_json LONGTEXT NULL,
            status ENUM('Scheduled', 'In Progress', 'Completed', 'Cancelled', 'Overdue') DEFAULT 'Scheduled',
            checklist_json LONGTEXT NULL,
            inverter_status VARCHAR(50) DEFAULT 'Optimal',
            service_fee DECIMAL(12,2) DEFAULT 0.00,
            technician_notes TEXT NULL,
            recommendations TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(status),
            INDEX(scheduled_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Check solar_maintenance_records columns for enhanced diagnostics & photo evidence
    $mCols = $conn->query("SHOW COLUMNS FROM solar_maintenance_records");
    $mFields = [];
    if ($mCols) {
        while ($mr = $mCols->fetch_assoc()) $mFields[] = $mr['Field'];
    }
    if (!in_array('voc_reading', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN voc_reading VARCHAR(50) NULL");
    if (!in_array('isc_reading', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN isc_reading VARCHAR(50) NULL");
    if (!in_array('ac_voltage', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN ac_voltage VARCHAR(50) NULL");
    if (!in_array('soiling_condition', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN soiling_condition VARCHAR(50) DEFAULT 'Clean'");
    if (!in_array('completion_photo', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN completion_photo VARCHAR(255) NULL");
    if (!in_array('started_at', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN started_at DATETIME NULL");
    if (!in_array('completed_at', $mFields)) $conn->query("ALTER TABLE solar_maintenance_records ADD COLUMN completed_at DATETIME NULL");

    $mUploadDir = __DIR__ . '/../../uploads/maintenance';
    if (!is_dir($mUploadDir)) {
        @mkdir($mUploadDir, 0777, true);
    }

    // 7. Create solar_field_evidence table
    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_field_evidence (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            project_code VARCHAR(50) NOT NULL,
            client_name VARCHAR(150) NULL,
            site_address TEXT NULL,
            milestone_category VARCHAR(100) NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            photo_url LONGTEXT NOT NULL,
            equipment_serial VARCHAR(100) NULL,
            gps_coordinates VARCHAR(100) NULL,
            taken_by_user_id INT NULL,
            taken_by_name VARCHAR(150) NULL,
            captured_at DATETIME NOT NULL,
            qa_status ENUM('Approved', 'Pending Review', 'Action Required') DEFAULT 'Approved',
            qa_notes TEXT NULL,
            qa_reviewed_by VARCHAR(150) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(project_code),
            INDEX(milestone_category),
            INDEX(qa_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 8. Create solar_clients table (Client Directory - Stores strictly customer & site details)
    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_clients (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_code VARCHAR(50) NOT NULL UNIQUE,
            client_name VARCHAR(150) NOT NULL,
            client_type ENUM('Residential', 'Commercial', 'Industrial', 'Agricultural') DEFAULT 'Residential',
            contact_person VARCHAR(150) NULL,
            client_phone VARCHAR(50) NULL,
            client_email VARCHAR(100) NULL,
            site_address TEXT NULL,
            city VARCHAR(100) NULL,
            province VARCHAR(100) NULL,
            postal_code VARCHAR(20) NULL,
            utility_provider VARCHAR(100) DEFAULT 'NEECO',
            utility_rate DECIMAL(6,2) DEFAULT 14.81,
            monthly_electric_bill DECIMAL(12,2) DEFAULT 0.00,
            notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(client_name),
            INDEX(client_type),
            INDEX(client_phone)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // 9. Create attendance table (Field Crew & Staff Time Tracking with Photo Verification)
    $conn->query("
        CREATE TABLE IF NOT EXISTS attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            attendance_date DATE NOT NULL,
            time_in TIME DEFAULT NULL,
            time_in_datetime DATETIME DEFAULT NULL,
            time_in_photo VARCHAR(255) DEFAULT NULL,
            time_in_ip VARCHAR(45) DEFAULT NULL,
            time_in_notes TEXT DEFAULT NULL,
            time_out TIME DEFAULT NULL,
            time_out_datetime DATETIME DEFAULT NULL,
            time_out_photo VARCHAR(255) DEFAULT NULL,
            time_out_notes TEXT DEFAULT NULL,
            work_type ENUM('Solar', 'Construction') DEFAULT 'Solar',
            regular_hours DECIMAL(5,2) DEFAULT 0.00,
            overtime_hours INT DEFAULT 0,
            total_hours DECIMAL(5,2) DEFAULT 0.00,
            status ENUM('Present', 'Late', 'Half Day', 'Overtime', 'Incomplete') DEFAULT 'Present',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_date (user_id, attendance_date),
            INDEX (attendance_date),
            INDEX (user_id),
            INDEX (work_type),
            INDEX (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Dynamic column additions for existing attendance table
    $aCols = $conn->query("SHOW COLUMNS FROM attendance");
    $aFields = [];
    if ($aCols) {
        while ($r = $aCols->fetch_assoc()) $aFields[] = $r['Field'];
    }
    if (!in_array('work_type', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN work_type VARCHAR(100) DEFAULT 'General' AFTER user_id");
    } else {
        // Ensure work_type is not limited to Solar/Construction ENUM
        $conn->query("ALTER TABLE attendance MODIFY COLUMN work_type VARCHAR(100) DEFAULT 'General'");
    }
    if (!in_array('regular_hours', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN regular_hours DECIMAL(5,2) DEFAULT 0.00 AFTER total_hours");
    }
    if (!in_array('overtime_hours', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN overtime_hours INT DEFAULT 0 AFTER regular_hours");
    }
    if (!in_array('admin_notes', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN admin_notes TEXT DEFAULT NULL AFTER time_out_notes");
    }
    if (!in_array('admin_edited_at', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN admin_edited_at DATETIME DEFAULT NULL AFTER admin_notes");
    }
    if (!in_array('time_in_role', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN time_in_role VARCHAR(150) NULL AFTER work_type");
    }
    if (!in_array('department_name', $aFields)) {
        $conn->query("ALTER TABLE attendance ADD COLUMN department_name VARCHAR(150) NULL AFTER time_in_role");
    }

    // Ensure users table supports multi-department assignment
    $uCols = $conn->query("SHOW COLUMNS FROM users");
    $uFields = [];
    if ($uCols) {
        while ($r = $uCols->fetch_assoc()) $uFields[] = $r['Field'];
    }
    if (!in_array('assigned_departments', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN assigned_departments VARCHAR(255) NULL AFTER department_id");
    }
    if (!in_array('department_rates_json', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN department_rates_json LONGTEXT NULL AFTER assigned_departments");
    }

    // Ensure employee_payslips supports dynamic department breakdown
    $psCols = $conn->query("SHOW COLUMNS FROM employee_payslips");
    $psFields = [];
    if ($psCols) {
        while ($r = $psCols->fetch_assoc()) $psFields[] = $r['Field'];
    }
    if (!in_array('department_breakdown_json', $psFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN department_breakdown_json LONGTEXT NULL AFTER remarks");
    }

    // Ensure strict late threshold: 8:01 AM onwards are the only ones that count as late
    $conn->query("UPDATE attendance SET status = 'Present' WHERE time_in IS NOT NULL AND time_in < '08:01:00' AND status = 'Late'");
    $conn->query("UPDATE attendance SET status = 'Late' WHERE time_in IS NOT NULL AND time_in >= '08:01:00' AND status = 'Present'");

    $attUploadDir = __DIR__ . '/../../uploads/attendance';
    if (!is_dir($attUploadDir)) {
        @mkdir($attUploadDir, 0777, true);
    }

    // 10. Create solar_contracts table (Official Legal Installation Agreements)
    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_contracts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            contract_number VARCHAR(50) NOT NULL UNIQUE,
            quotation_id INT NULL,
            project_id INT NULL,
            client_id INT NULL,
            contract_date DATE NOT NULL,
            installer_name VARCHAR(150) DEFAULT 'John David D. Madrid',
            installer_phone VARCHAR(50) DEFAULT '+639512232834',
            installer_title VARCHAR(150) DEFAULT 'Installer / Managing Director',
            client_name VARCHAR(150) NOT NULL,
            client_phone VARCHAR(50) NOT NULL,
            site_address TEXT NOT NULL,
            system_capacity_kwp DECIMAL(8,2) NOT NULL DEFAULT 8.06,
            system_type VARCHAR(100) NOT NULL DEFAULT 'Hybrid',
            panels_spec VARCHAR(255) DEFAULT 'LONGI BI-FACIAL 620Wp BI-FACIAL',
            panels_qty INT DEFAULT 13,
            panels_warranty_years INT DEFAULT 12,
            inverter_spec VARCHAR(255) DEFAULT 'GROWATT SPF 6000 ES',
            inverter_qty INT DEFAULT 1,
            inverter_warranty_years INT DEFAULT 5,
            battery_spec VARCHAR(255) DEFAULT 'CALIDAD LFP 51.2V, 280Ah',
            battery_qty INT DEFAULT 1,
            battery_warranty_years INT DEFAULT 5,
            workmanship_warranty_years INT DEFAULT 1,
            commence_date DATE NULL,
            completion_date DATE NULL,
            total_cost DECIMAL(12,2) NOT NULL DEFAULT 350000.00,
            payment_terms_json LONGTEXT NULL,
            special_terms TEXT NULL,
            include_installer_signature TINYINT(1) DEFAULT 1,
            status ENUM('Draft', 'Sent', 'Signed', 'Active', 'Completed', 'Cancelled') DEFAULT 'Draft',
            client_signed_at DATETIME NULL,
            client_signature_data LONGTEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(contract_number),
            INDEX(client_name),
            INDEX(status),
            INDEX(contract_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Ensure e-sign columns exist in solar_contracts if table was created previously
    $contractCols = [];
    $ccRes = $conn->query("SHOW COLUMNS FROM solar_contracts");
    if ($ccRes) {
        while ($col = $ccRes->fetch_assoc()) {
            $contractCols[] = $col['Field'];
        }
    }
    if (!in_array('client_signed_at', $contractCols)) {
        $conn->query("ALTER TABLE solar_contracts ADD COLUMN client_signed_at DATETIME NULL AFTER status");
    }
    if (!in_array('client_signature_data', $contractCols)) {
        $conn->query("ALTER TABLE solar_contracts ADD COLUMN client_signature_data LONGTEXT NULL AFTER client_signed_at");
    }

    // Seed initial contract from official template if empty
    $cntCheck = $conn->query("SELECT COUNT(*) AS cnt FROM solar_contracts");
    if ($cntCheck && (int)$cntCheck->fetch_assoc()['cnt'] === 0) {
        $sampleTerms = json_encode([
            [
                'amount' => 185000.00,
                'description' => 'upon order of the solar panels and other equipment.'
            ],
            [
                'amount' => 185000.00,
                'description' => 'upon completion of the installation and commissioning of the system.'
            ]
        ], JSON_UNESCAPED_SLASHES);

        $seedContract = $conn->prepare("
            INSERT INTO solar_contracts 
            (contract_number, contract_date, installer_name, installer_phone, client_name, client_phone, site_address, system_capacity_kwp, system_type, panels_spec, panels_qty, panels_warranty_years, inverter_spec, inverter_qty, inverter_warranty_years, battery_spec, battery_qty, battery_warranty_years, workmanship_warranty_years, commence_date, completion_date, total_cost, payment_terms_json, include_installer_signature, status)
            VALUES ('CNT-202501-01', '2025-01-14', 'John David D. Madrid', '+639512232834', 'Osram Ramos', '+639179312919', 'San Jose Del Monte, Bulacan, Philippines', 8.06, 'Hybrid', 'LONGI BI-FACIAL 620Wp BI-FACIAL', 13, 12, 'GROWATT SPF 6000 ES', 1, 5, 'CALIDAD LFP 51.2V, 280Ah', 1, 5, 1, '2026-01-22', '2026-01-23', 350000.00, ?, 1, 'Signed')
        ");
        if ($seedContract) {
            $seedContract->bind_param("s", $sampleTerms);
            $seedContract->execute();
            $seedContract->close();
        }
    }

    // Sync clients from quotations & projects into solar_clients
    syncSolarClientsFromWorkspace($conn);

    // 12. Ensure solar_payments table exists for Payment Collections & Receivables
    ensureSolarPaymentsSchema($conn);

    // 13. Ensure solar_net_metering table exists for Utility Interconnection
    ensureNetMeteringSchema($conn);

    // 14. Ensure solar_utility_rates table exists for Tariff & Net-Metering Rate Management
    ensureSolarUtilityRatesSchema($conn);

    // 15. Ensure solar_acknowledgement_receipts table exists
    ensureSolarAcknowledgementReceiptsSchema($conn);


    // Seed sample records only ONCE on initial installation if empty
    $seedMarker = __DIR__ . '/.solar_schema_seeded';
    if (!file_exists($seedMarker)) {
        $qCheck = $conn->query("SELECT COUNT(*) AS cnt FROM solar_quotations");
        $qCount = $qCheck ? (int)$qCheck->fetch_assoc()['cnt'] : 0;
        if ($qCount === 0) {
            // Fetch inventory item IDs
            $invRes = $conn->query("SELECT id, item_name, barcode, cost, unit_price FROM inventory LIMIT 3");
            $sampleBom = [];
            if ($invRes) {
                while ($inv = $invRes->fetch_assoc()) {
                    $qty = 10;
                    $sampleBom[] = [
                        'item_id' => (int)$inv['id'],
                        'item_name' => $inv['item_name'],
                        'barcode' => $inv['barcode'] ?? 'BARCODE',
                        'quantity' => $qty,
                        'unit_cost' => (float)$inv['cost'],
                        'unit_price' => (float)$inv['unit_price'],
                        'total_cost' => $qty * (float)$inv['cost'],
                        'total_price' => $qty * (float)$inv['unit_price']
                    ];
                }
            }
            $bomJson = json_encode($sampleBom);
            $quoteNum = 'QUO-20261021-01';
            $clientName = 'Atty. Roberto Tan (Tan Residence)';
            $contractAmt = 385000.00;
            $downpaymentAmt = 192500.00;
            $balanceAmt = 192500.00;
            $installDate = date('Y-m-d', strtotime('+7 days'));

            $stmt = $conn->prepare("
                INSERT INTO solar_quotations 
                (quote_number, client_name, client_phone, client_email, site_address, monthly_bill, system_size_kwp, system_type, panel_model, inverter_model, battery_specs, contract_amount, downpayment_amount, balance_amount, estimated_monthly_savings, payback_years, current_stage, stage_name, assigned_team, target_install_date, notes, status, bom_json)
                VALUES (?, ?, '0917-888-2910', 'roberto.tan@gmail.com', 'Greenmeadows Ave, Quezon City, Metro Manila', 18500.00, 10.45, 'Hybrid Energy Storage', 'Tongwei 580W N-Type TopCon', 'Deye 10kW Hybrid Inverter', '10.24kWh LiFePO4 Battery', ?, ?, ?, 15200.00, 3.2, 5, 'Client Acceptance & Contract', 'Adm', ?, 'Downpayment secured. Ready for project creation and installation dispatch.', 'Accepted', ?)
            ");
            if ($stmt) {
                $stmt->bind_param("ssdddss", $quoteNum, $clientName, $contractAmt, $downpaymentAmt, $balanceAmt, $installDate, $bomJson);
                $stmt->execute();
                $stmt->close();
            }
        }
        @file_put_contents($seedMarker, date('Y-m-d H:i:s'));
    }

    // Seed sample Maintenance Records if empty
    $maintSeedMarker = __DIR__ . '/.solar_maint_seeded';
    if (!file_exists($maintSeedMarker)) {
        $mCheck = $conn->query("SELECT COUNT(*) AS cnt FROM solar_maintenance_records");
        $mCount = $mCheck ? (int)$mCheck->fetch_assoc()['cnt'] : 0;
        if ($mCount === 0) {
            $defaultChecklist = json_encode([
                ['task' => 'PV Array Surface Wash & Dust Removal', 'done' => true],
                ['task' => 'Voc & Isc String Voltage/Current Testing', 'done' => true],
                ['task' => 'Inverter Thermal Fins & Air Filter Cleaning', 'done' => true],
                ['task' => 'MC4 Connectors & DC Cable Dressing Inspection', 'done' => true],
                ['task' => 'Grounding Continuity & Surge Arrester (SPD) Check', 'done' => true],
                ['task' => 'Battery LiFePO4 State of Health (SOH) & BMS Cell Balance', 'done' => true],
                ['task' => 'AC Circuit Breakers & Isolator Contact Resistance Check', 'done' => false]
            ]);

            // Sample Crew
            $crewRes = $conn->query("SELECT id, username, first_name, last_name, position, role FROM users LIMIT 2");
            $sampleCrew = [];
            if ($crewRes) {
                while ($cu = $crewRes->fetch_assoc()) {
                    $fullName = trim(($cu['first_name'] ?? '') . ' ' . ($cu['last_name'] ?? ''));
                    $sampleCrew[] = [
                        'user_id' => (int)$cu['id'],
                        'username' => $cu['username'],
                        'name' => !empty($fullName) ? $fullName : $cu['username'],
                        'position' => $cu['position'] ?? 'Solar Technician',
                        'role' => $cu['role']
                    ];
                }
            }
            $sampleCrewJson = json_encode($sampleCrew);

            // Record 1: Scheduled Upcoming Visit
            $conn->query("
                INSERT INTO solar_maintenance_records 
                (maintenance_code, project_id, project_code, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, inverter_model, battery_specs, service_type, priority, scheduled_date, assigned_crew_json, status, checklist_json, inverter_status, service_fee, technician_notes, recommendations)
                VALUES (
                    'MNT-202610-01', 1, 'PRJ-2026-001', 'Atty. Roberto Tan (Tan Residence)', '0917-888-2910', 'roberto.tan@gmail.com', 'Greenmeadows Ave, Quezon City, Metro Manila', 10.45, 'Hybrid Energy Storage', 'Deye 10kW Hybrid Inverter', '10.24kWh LiFePO4 Battery',
                    'Periodic 6-Month Cleaning', 'Routine', DATE_ADD(CURDATE(), INTERVAL 3 DAY), '{$sampleCrewJson}', 'Scheduled', '{$defaultChecklist}', 'Optimal', 3500.00,
                    'Semi-annual preventive cleaning and thermal imaging inspection of PV modules.',
                    'Check battery cycle counter and ensure firmware update 4.12 is applied.'
                )
            ");

            // Record 2: In Progress Diagnostic
            $conn->query("
                INSERT INTO solar_maintenance_records 
                (maintenance_code, project_id, project_code, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, inverter_model, battery_specs, service_type, priority, scheduled_date, assigned_crew_json, status, checklist_json, inverter_status, service_fee, technician_notes, recommendations)
                VALUES (
                    'MNT-202610-02', NULL, NULL, 'Dr. Carmela Bautista', '0918-555-1204', 'carmela.b@yahoo.com', 'Ayala Alabang Village, Muntinlupa', 5.50, 'Grid-Tied', 'Growatt 5000TL-X', 'None (Grid-Tied)',
                    'Inverter Diagnostic & Firmware', 'High', CURDATE(), '{$sampleCrewJson}', 'In Progress', '{$defaultChecklist}', 'Warning', 2500.00,
                    'Client reported intermittent error code 401 (Grid voltage out of range).',
                    'Inspect AC breaker connection and calibrate overvoltage threshold with Meralco specs.'
                )
            ");

            // Record 3: Completed Service
            $conn->query("
                INSERT INTO solar_maintenance_records 
                (maintenance_code, project_id, project_code, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, inverter_model, battery_specs, service_type, priority, scheduled_date, completed_date, assigned_crew_json, status, checklist_json, inverter_status, service_fee, technician_notes, recommendations)
                VALUES (
                    'MNT-202610-03', NULL, NULL, 'Engr. David Sy (Sy Warehousing)', '0922-333-8899', 'david@sywarehousing.ph', 'Valenzuela Industrial Estate, Metro Manila', 15.00, 'Grid-Tied', 'Growatt 15kW Commercial Inverter', 'None (Grid-Tied)',
                    'Annual Comprehensive Audit', 'Routine', DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_SUB(CURDATE(), INTERVAL 5 DAY), '{$sampleCrewJson}', 'Completed', '{$defaultChecklist}', 'Optimal', 8000.00,
                    'Annual O&M completed. Modules cleaned with deionized water; all 42 panels verified producing at 98.4% nominal yield.',
                    'Next scheduled cleaning: April 2027.'
                )
            ");
        }
        @file_put_contents($maintSeedMarker, date('Y-m-d H:i:s'));
    }

    // 11. Create employee_payslips table & users compensation fields
    $conn->query("
        CREATE TABLE IF NOT EXISTS employee_payslips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payslip_number VARCHAR(50) NOT NULL UNIQUE,
            user_id INT NOT NULL,
            payroll_period_start DATE NOT NULL,
            payroll_period_end DATE NOT NULL,
            payment_date DATE NOT NULL,
            rate_type ENUM('Daily', 'Monthly') DEFAULT 'Daily',
            daily_rate DECIMAL(10,2) DEFAULT 650.00,
            monthly_rate DECIMAL(10,2) DEFAULT 16900.00,
            hourly_rate DECIMAL(10,2) DEFAULT 81.25,
            days_worked DECIMAL(5,2) DEFAULT 0.00,
            regular_hours DECIMAL(6,2) DEFAULT 0.00,
            overtime_hours DECIMAL(6,2) DEFAULT 0.00,
            basic_pay DECIMAL(10,2) DEFAULT 0.00,
            overtime_pay DECIMAL(10,2) DEFAULT 0.00,
            allowances DECIMAL(10,2) DEFAULT 0.00,
            hazard_pay DECIMAL(10,2) DEFAULT 0.00,
            bonuses DECIMAL(10,2) DEFAULT 0.00,
            gross_pay DECIMAL(10,2) DEFAULT 0.00,
            late_count INT DEFAULT 0,
            late_deductions DECIMAL(10,2) DEFAULT 0.00,
            sss_deduction DECIMAL(10,2) DEFAULT 0.00,
            philhealth_deduction DECIMAL(10,2) DEFAULT 0.00,
            pagibig_deduction DECIMAL(10,2) DEFAULT 0.00,
            withholding_tax DECIMAL(10,2) DEFAULT 0.00,
            cash_advance DECIMAL(10,2) DEFAULT 0.00,
            other_deductions DECIMAL(10,2) DEFAULT 0.00,
            total_deductions DECIMAL(10,2) DEFAULT 0.00,
            net_pay DECIMAL(10,2) DEFAULT 0.00,
            payment_method ENUM('Bank Transfer', 'GCash', 'Cash', 'Check') DEFAULT 'Bank Transfer',
            bank_name VARCHAR(100) NULL,
            account_number VARCHAR(100) NULL,
            status ENUM('Draft', 'Approved', 'Paid') DEFAULT 'Draft',
            remarks TEXT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX (user_id),
            INDEX (payroll_period_start),
            INDEX (payroll_period_end),
            INDEX (status),
            INDEX (payslip_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Dynamic columns for users table (compensation and statutory IDs)
    $uCols = $conn->query("SHOW COLUMNS FROM users");
    $uFields = [];
    if ($uCols) {
        while ($r = $uCols->fetch_assoc()) $uFields[] = $r['Field'];
    }
    if (!in_array('daily_rate', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN daily_rate DECIMAL(10,2) DEFAULT 650.00 AFTER position");
    }
    if (!in_array('monthly_rate', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN monthly_rate DECIMAL(10,2) DEFAULT 16900.00 AFTER daily_rate");
    }
    if (!in_array('hourly_rate', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN hourly_rate DECIMAL(10,2) DEFAULT 81.25 AFTER monthly_rate");
    }
    if (!in_array('sss_no', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN sss_no VARCHAR(50) DEFAULT NULL AFTER hourly_rate");
    }
    if (!in_array('philhealth_no', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN philhealth_no VARCHAR(50) DEFAULT NULL AFTER sss_no");
    }
    if (!in_array('pagibig_no', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN pagibig_no VARCHAR(50) DEFAULT NULL AFTER philhealth_no");
    }
    if (!in_array('tin_no', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN tin_no VARCHAR(50) DEFAULT NULL AFTER pagibig_no");
    }
    if (!in_array('payment_method', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN payment_method ENUM('Bank Transfer', 'GCash', 'Cash', 'Check') DEFAULT 'Bank Transfer' AFTER tin_no");
    }
    if (!in_array('bank_name', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN bank_name VARCHAR(100) DEFAULT 'BDO Unibank' AFTER payment_method");
    }
    if (!in_array('bank_account_no', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN bank_account_no VARCHAR(100) DEFAULT NULL AFTER bank_name");
    }
    if (!in_array('solar_daily_rate', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN solar_daily_rate DECIMAL(10,2) DEFAULT 650.00 AFTER bank_account_no");
    }
    if (!in_array('construction_daily_rate', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN construction_daily_rate DECIMAL(10,2) DEFAULT 750.00 AFTER solar_daily_rate");
    }
    if (!in_array('department_rates_json', $uFields)) {
        $conn->query("ALTER TABLE users ADD COLUMN department_rates_json LONGTEXT NULL AFTER construction_daily_rate");
    }

    // Dynamic columns for employee_payslips (Solar vs Construction breakdown & weekly cycle)
    $pCols = $conn->query("SHOW COLUMNS FROM employee_payslips");
    $pFields = [];
    if ($pCols) {
        while ($r = $pCols->fetch_assoc()) $pFields[] = $r['Field'];
    }
    if (!in_array('solar_days_worked', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN solar_days_worked DECIMAL(5,2) DEFAULT 0.00 AFTER days_worked");
    }
    if (!in_array('solar_daily_rate', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN solar_daily_rate DECIMAL(10,2) DEFAULT 650.00 AFTER solar_days_worked");
    }
    if (!in_array('solar_basic_pay', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN solar_basic_pay DECIMAL(10,2) DEFAULT 0.00 AFTER solar_daily_rate");
    }
    if (!in_array('construction_days_worked', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN construction_days_worked DECIMAL(5,2) DEFAULT 0.00 AFTER solar_basic_pay");
    }
    if (!in_array('construction_daily_rate', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN construction_daily_rate DECIMAL(10,2) DEFAULT 750.00 AFTER construction_days_worked");
    }
    if (!in_array('construction_basic_pay', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN construction_basic_pay DECIMAL(10,2) DEFAULT 0.00 AFTER construction_daily_rate");
    }
    if (!in_array('department_breakdown_json', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN department_breakdown_json LONGTEXT NULL AFTER construction_basic_pay");
    }
    if (!in_array('payroll_cycle', $pFields)) {
        $conn->query("ALTER TABLE employee_payslips ADD COLUMN payroll_cycle VARCHAR(50) DEFAULT 'Weekly' AFTER payment_date");
    }

    // Ensure initial baseline rates only if NULL
    $conn->query("UPDATE users SET solar_daily_rate = 650.00 WHERE solar_daily_rate IS NULL");
    $conn->query("UPDATE users SET construction_daily_rate = 750.00 WHERE construction_daily_rate IS NULL");
    $conn->query("UPDATE users SET daily_rate = 650.00 WHERE daily_rate IS NULL");

    // Strictly remove all site & meal allowances and reductions (Net Pay = Gross Pay = Basic + Straight Overtime)
    $conn->query("UPDATE employee_payslips SET allowances = 0.00, total_deductions = 0.00, late_deductions = 0.00, sss_deduction = 0.00, philhealth_deduction = 0.00, pagibig_deduction = 0.00, withholding_tax = 0.00, cash_advance = 0.00, other_deductions = 0.00, gross_pay = ROUND(basic_pay + overtime_pay + hazard_pay + bonuses, 2), net_pay = ROUND(basic_pay + overtime_pay + hazard_pay + bonuses, 2)");

    // Re-seed weekly payslips if empty or only legacy monthly exist
    $weekCheck = $conn->query("SELECT COUNT(*) AS cnt FROM employee_payslips WHERE payslip_number LIKE 'PAY-W%'");
    if ($weekCheck && (int)$weekCheck->fetch_assoc()['cnt'] === 0) {
        $adminId = 1;
        $conn->query("
            INSERT INTO employee_payslips 
            (payslip_number, user_id, payroll_period_start, payroll_period_end, payment_date, payroll_cycle, rate_type, daily_rate, solar_days_worked, solar_daily_rate, solar_basic_pay, construction_days_worked, construction_daily_rate, construction_basic_pay, days_worked, regular_hours, overtime_hours, basic_pay, overtime_pay, allowances, hazard_pay, bonuses, gross_pay, late_count, late_deductions, sss_deduction, philhealth_deduction, pagibig_deduction, withholding_tax, cash_advance, other_deductions, total_deductions, net_pay, payment_method, bank_name, account_number, status, remarks, created_by)
            VALUES 
            ('PAY-W43-001', 3, '2026-10-19', '2026-10-25', '2026-10-25', 'Weekly', 'Daily', 650.00, 4.00, 650.00, 2600.00, 2.00, 750.00, 1500.00, 6.00, 48.00, 3.00, 4100.00, 243.75, 0.00, 0.00, 0.00, 4343.75, 0, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 4343.75, 'Bank Transfer', 'BDO Unibank', '0041-8921-4921', 'Paid', 'Week 43: 4 days Solar (₱650) + 2 days Construction (₱750). Zero deductions.', {$adminId}),
            ('PAY-W43-002', 4, '2026-10-19', '2026-10-25', '2026-10-25', 'Weekly', 'Daily', 700.00, 3.00, 700.00, 2100.00, 3.00, 850.00, 2550.00, 6.00, 48.00, 5.00, 4650.00, 437.50, 0.00, 0.00, 0.00, 5087.50, 0, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 5087.50, 'GCash', 'GCash', '0917-889-4123', 'Paid', 'Week 43: 3 days Solar (₱700) + 3 days Construction (₱850) + 5h OT (Straight Time).', {$adminId}),
            ('PAY-W44-001', 3, '2026-10-26', '2026-11-01', '2026-11-01', 'Weekly', 'Daily', 650.00, 3.00, 650.00, 1950.00, 2.00, 750.00, 1500.00, 5.00, 40.00, 2.00, 3450.00, 162.50, 0.00, 0.00, 0.00, 3612.50, 0, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 3612.50, 'Bank Transfer', 'BDO Unibank', '0041-8921-4921', 'Approved', 'Week 44 Current Weekly Run.', {$adminId}),
            ('PAY-W44-002', 5, '2026-10-26', '2026-11-01', '2026-11-01', 'Weekly', 'Daily', 900.00, 5.00, 900.00, 4500.00, 0.00, 1000.00, 0.00, 5.00, 40.00, 2.00, 4500.00, 225.00, 0.00, 0.00, 0.00, 4725.00, 0, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 4725.00, 'Bank Transfer', 'BPI', '3890-1284-55', 'Draft', 'Week 44: IT & Systems full week attendance.', {$adminId})
        ");
    }

    // Recalibrate existing weekly payslips with overtime: Straight hourly rate without multiplier, no allowances
    $conn->query("
        UPDATE employee_payslips 
        SET overtime_pay = ROUND(overtime_hours * (daily_rate / 8), 2),
            gross_pay = ROUND(basic_pay + (overtime_hours * (daily_rate / 8)) + hazard_pay + bonuses, 2),
            net_pay = ROUND(basic_pay + (overtime_hours * (daily_rate / 8)) + hazard_pay + bonuses, 2)
        WHERE overtime_hours > 0 AND payroll_cycle = 'Weekly'
    ");
}

function syncSolarClientsFromWorkspace($conn) {
    $tblCheck = $conn->query("SHOW TABLES LIKE 'solar_clients'");
    if (!$tblCheck || $tblCheck->num_rows === 0) return;

    // 1. Scan solar_projects for any clients not yet in solar_clients
    $pRes = $conn->query("
        SELECT p.client_name, p.client_phone, p.client_email, p.site_address, q.monthly_bill, q.utility_rate
        FROM solar_projects p
        LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ");
    if ($pRes) {
        while ($p = $pRes->fetch_assoc()) {
            $name = trim($p['client_name'] ?? '');
            if (empty($name)) continue;
            
            $chk = $conn->prepare("SELECT id FROM solar_clients WHERE client_name = ? LIMIT 1");
            $chk->bind_param("s", $name);
            $chk->execute();
            $has = $chk->get_result()->fetch_assoc();
            $chk->close();
            
            if (!$has) {
                $code = 'CLI-' . date('Ym') . '-' . str_pad(rand(10, 999), 3, '0', STR_PAD_LEFT);
                $type = (stripos($name, 'Inc') !== false || stripos($name, 'Corp') !== false || stripos($name, 'Warehousing') !== false || stripos($name, 'Center') !== false) ? 'Commercial' : ((stripos($name, 'Farm') !== false || stripos($name, 'Agri') !== false) ? 'Agricultural' : 'Residential');
                $phone = $p['client_phone'] ?? '';
                $email = $p['client_email'] ?? '';
                $addr = $p['site_address'] ?? '';
                $bill = (float)($p['monthly_bill'] ?? 0);
                $utilRate = (float)($p['utility_rate'] ?? 14.81);
                $util = ($utilRate == 14.78) ? 'Meralco' : 'NEECO';

                $ins = $conn->prepare("
                    INSERT INTO solar_clients 
                    (client_code, client_name, client_type, client_phone, client_email, site_address, utility_provider, utility_rate, monthly_electric_bill, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Imported from Solar Projects')
                ");
                $ins->bind_param("sssssssdd", $code, $name, $type, $phone, $email, $addr, $util, $utilRate, $bill);
                $ins->execute();
                $ins->close();
            }
        }
    }

    // 2. Scan solar_quotations for any clients not yet in solar_clients
    $qRes = $conn->query("SELECT client_name, client_phone, client_email, site_address, monthly_bill, utility_rate, notes FROM solar_quotations");
    if ($qRes) {
        while ($q = $qRes->fetch_assoc()) {
            $name = trim($q['client_name'] ?? '');
            if (empty($name)) continue;

            $chk = $conn->prepare("SELECT id FROM solar_clients WHERE client_name = ? LIMIT 1");
            $chk->bind_param("s", $name);
            $chk->execute();
            $has = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$has) {
                $code = 'CLI-' . date('Ym') . '-' . str_pad(rand(10, 999), 3, '0', STR_PAD_LEFT);
                $type = (stripos($name, 'Inc') !== false || stripos($name, 'Corp') !== false || stripos($name, 'Warehousing') !== false || stripos($name, 'Center') !== false) ? 'Commercial' : ((stripos($name, 'Farm') !== false || stripos($name, 'Agri') !== false) ? 'Agricultural' : 'Residential');
                $phone = $q['client_phone'] ?? '';
                $email = $q['client_email'] ?? '';
                $addr = $q['site_address'] ?? '';
                $bill = (float)($q['monthly_bill'] ?? 0);
                $utilRate = (float)($q['utility_rate'] ?? 14.81);
                $util = ($utilRate == 14.78) ? 'Meralco' : 'NEECO';
                $qNotes = $q['notes'] ?? 'Imported from Solar Quotations';

                $ins = $conn->prepare("
                    INSERT INTO solar_clients 
                    (client_code, client_name, client_type, client_phone, client_email, site_address, utility_provider, utility_rate, monthly_electric_bill, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->bind_param("sssssssdds", $code, $name, $type, $phone, $email, $addr, $util, $utilRate, $bill, $qNotes);
                $ins->execute();
                $ins->close();
            }
        }
    }

    // 3. If table is empty, seed clean sample client records
    $cRes2 = $conn->query("SELECT COUNT(*) AS cnt FROM solar_clients");
    $cnt2 = $cRes2 ? (int)$cRes2->fetch_assoc()['cnt'] : 0;
    if ($cnt2 === 0) {
        $sampleClients = [
            [
                'code' => 'CLI-202610-01',
                'name' => 'Atty. Roberto Tan (Tan Residence)',
                'type' => 'Residential',
                'contact' => 'Atty. Roberto Tan',
                'phone' => '0917-888-2910',
                'email' => 'roberto.tan@gmail.com',
                'addr' => 'Greenmeadows Ave, Quezon City, Metro Manila',
                'city' => 'Quezon City',
                'prov' => 'Metro Manila',
                'util' => 'Meralco',
                'rate' => 14.78,
                'bill' => 18500.00,
                'notes' => 'Prefers communication via mobile phone. Available on weekends.'
            ],
            [
                'code' => 'CLI-202610-02',
                'name' => 'Dr. Carmela Bautista',
                'type' => 'Residential',
                'contact' => 'Dr. Carmela Bautista',
                'phone' => '0918-555-1204',
                'email' => 'carmela.b@yahoo.com',
                'addr' => 'Ayala Alabang Village, Muntinlupa',
                'city' => 'Muntinlupa',
                'prov' => 'Metro Manila',
                'util' => 'Meralco',
                'rate' => 14.78,
                'bill' => 9500.00,
                'notes' => 'Residential rooftop client. Zero export limiter requested.'
            ],
            [
                'code' => 'CLI-202610-03',
                'name' => 'Engr. David Sy (Sy Warehousing)',
                'type' => 'Commercial',
                'contact' => 'Engr. David Sy',
                'phone' => '0922-333-8899',
                'email' => 'david@sywarehousing.ph',
                'addr' => 'Valenzuela Industrial Estate, Metro Manila',
                'city' => 'Valenzuela',
                'prov' => 'Metro Manila',
                'util' => 'Meralco',
                'rate' => 14.78,
                'bill' => 28000.00,
                'notes' => 'Commercial metal deck warehouse roof with 3-phase connection.'
            ],
            [
                'code' => 'CLI-202610-04',
                'name' => 'San Isidro Agri-Farms & Cold Storage',
                'type' => 'Agricultural',
                'contact' => 'Ramon Mendoza',
                'phone' => '0919-444-7711',
                'email' => 'operations@sanisidrofarms.ph',
                'addr' => 'Barangay San Isidro, Cabanatuan City, Nueva Ecija',
                'city' => 'Cabanatuan City',
                'prov' => 'Nueva Ecija',
                'util' => 'NEECO',
                'rate' => 14.81,
                'bill' => 45000.00,
                'notes' => 'Cold storage agricultural backup system for onion and produce storage.'
            ],
            [
                'code' => 'CLI-202610-05',
                'name' => 'Alegre Heights Community Center',
                'type' => 'Commercial',
                'contact' => 'Mary Grace Santos',
                'phone' => '0917-123-9900',
                'email' => 'admin@alegreheights.org',
                'addr' => 'Maharlika Highway, Gapan City, Nueva Ecija',
                'city' => 'Gapan City',
                'prov' => 'Nueva Ecija',
                'util' => 'NEECO',
                'rate' => 14.81,
                'bill' => 14500.00,
                'notes' => 'Community facility with high daytime consumption.'
            ]
        ];

        foreach ($sampleClients as $sc) {
            $ins = $conn->prepare("
                INSERT INTO solar_clients 
                (client_code, client_name, client_type, contact_person, client_phone, client_email, site_address, city, province, utility_provider, utility_rate, monthly_electric_bill, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param(
                "ssssssssssdds",
                $sc['code'], $sc['name'], $sc['type'], $sc['contact'], $sc['phone'], $sc['email'],
                $sc['addr'], $sc['city'], $sc['prov'], $sc['util'], $sc['rate'], $sc['bill'], $sc['notes']
            );
            $ins->execute();
            $ins->close();
        }
    }
}

function ensureSolarUtilityRatesSchema($conn) {
    if (!$conn || !($conn instanceof mysqli)) return;

    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_utility_rates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            provider_name VARCHAR(150) NOT NULL,
            provider_code VARCHAR(50) NOT NULL,
            coverage_area VARCHAR(255) NULL,
            generation_rate DECIMAL(8,4) DEFAULT 7.5000,
            transmission_rate DECIMAL(8,4) DEFAULT 1.2000,
            distribution_rate DECIMAL(8,4) DEFAULT 3.5000,
            system_loss_rate DECIMAL(8,4) DEFAULT 0.8500,
            other_charges_rate DECIMAL(8,4) DEFAULT 1.7600,
            total_rate_kwh DECIMAL(8,4) NOT NULL DEFAULT 14.8100,
            export_rate_kwh DECIMAL(8,4) DEFAULT 8.5000,
            export_credit_factor DECIMAL(5,2) DEFAULT 0.95,
            is_default TINYINT(1) DEFAULT 0,
            status ENUM('Active', 'Inactive') DEFAULT 'Active',
            effective_date DATE NULL,
            notes TEXT NULL,
            updated_by VARCHAR(100) DEFAULT 'Admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(provider_name),
            INDEX(provider_code),
            INDEX(is_default),
            INDEX(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Dynamic columns verification for backward compatibility
    $cols = $conn->query("SHOW COLUMNS FROM solar_utility_rates");
    $fields = [];
    if ($cols) {
        while ($r = $cols->fetch_assoc()) $fields[] = $r['Field'];
    }
    if (!in_array('generation_rate', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN generation_rate DECIMAL(8,4) DEFAULT 7.5000 AFTER coverage_area");
    if (!in_array('transmission_rate', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN transmission_rate DECIMAL(8,4) DEFAULT 1.2000 AFTER generation_rate");
    if (!in_array('distribution_rate', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN distribution_rate DECIMAL(8,4) DEFAULT 3.5000 AFTER transmission_rate");
    if (!in_array('system_loss_rate', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN system_loss_rate DECIMAL(8,4) DEFAULT 0.8500 AFTER distribution_rate");
    if (!in_array('other_charges_rate', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN other_charges_rate DECIMAL(8,4) DEFAULT 1.7600 AFTER system_loss_rate");
    if (!in_array('export_rate_kwh', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN export_rate_kwh DECIMAL(8,4) DEFAULT 8.5000 AFTER total_rate_kwh");
    if (!in_array('export_credit_factor', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN export_credit_factor DECIMAL(5,2) DEFAULT 0.95 AFTER export_rate_kwh");
    if (!in_array('is_default', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN is_default TINYINT(1) DEFAULT 0 AFTER export_credit_factor");
    if (!in_array('status', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN status ENUM('Active', 'Inactive') DEFAULT 'Active' AFTER is_default");
    if (!in_array('effective_date', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN effective_date DATE NULL AFTER status");
    if (!in_array('notes', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN notes TEXT NULL AFTER effective_date");
    if (!in_array('updated_by', $fields)) $conn->query("ALTER TABLE solar_utility_rates ADD COLUMN updated_by VARCHAR(100) DEFAULT 'Admin' AFTER notes");

    // Seed Philippine utility tariffs if empty
    $check = $conn->query("SELECT COUNT(*) AS cnt FROM solar_utility_rates");
    $cnt = $check ? (int)$check->fetch_assoc()['cnt'] : 0;
    if ($cnt === 0) {
        $rates = [
            [
                'name' => 'NEECO II - Area 1',
                'code' => 'NEECO2-A1',
                'area' => 'Nueva Ecija (Gapan, San Isidro, Cabiao, San Antonio, Jaen)',
                'gen' => 7.8500,
                'trans' => 1.3200,
                'dist' => 3.4400,
                'loss' => 0.7800,
                'other' => 1.4200,
                'total' => 14.8100,
                'export' => 8.4500,
                'factor' => 0.95,
                'is_def' => 1,
                'notes' => 'Primary distribution cooperative for Southern Nueva Ecija solar installations.'
            ],
            [
                'name' => 'Meralco',
                'code' => 'MER',
                'area' => 'Metro Manila, Bulacan, Cavite, Rizal, Laguna, Batangas, Quezon',
                'gen' => 7.7400,
                'trans' => 1.1800,
                'dist' => 3.2200,
                'loss' => 0.8500,
                'other' => 1.7900,
                'total' => 14.7800,
                'export' => 8.2000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Manila Electric Company standard commercial and residential retail tariff.'
            ],
            [
                'name' => 'NEECO II - Area 2',
                'code' => 'NEECO2-A2',
                'area' => 'Nueva Ecija (Talavera, Muñoz, Guimba, San Jose City, Palayan)',
                'gen' => 7.7000,
                'trans' => 1.3000,
                'dist' => 3.4000,
                'loss' => 0.8000,
                'other' => 1.4500,
                'total' => 14.6500,
                'export' => 8.3000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Northern Nueva Ecija service territory.'
            ],
            [
                'name' => 'PELCO I',
                'code' => 'PELCO1',
                'area' => 'Pampanga (Arayat, Candaba, Magalang, Mexico, Santa Ana)',
                'gen' => 7.4000,
                'trans' => 1.2000,
                'dist' => 3.2500,
                'loss' => 0.7500,
                'other' => 1.3500,
                'total' => 13.9500,
                'export' => 7.9000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Pampanga I Electric Cooperative.'
            ],
            [
                'name' => 'PELCO II',
                'code' => 'PELCO2',
                'area' => 'Pampanga (Guagua, Lubao, Porac, Santa Rita, Floridablanca)',
                'gen' => 7.5000,
                'trans' => 1.2500,
                'dist' => 3.2000,
                'loss' => 0.7500,
                'other' => 1.4000,
                'total' => 14.1000,
                'export' => 8.0000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Pampanga II Electric Cooperative.'
            ],
            [
                'name' => 'TARELCO I',
                'code' => 'TARELCO1',
                'area' => 'Tarlac Province (Gerona, Paniqui, Camiling, Concepcion, Capas)',
                'gen' => 7.6000,
                'trans' => 1.2500,
                'dist' => 3.3000,
                'loss' => 0.7500,
                'other' => 1.3500,
                'total' => 14.2500,
                'export' => 8.1000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Tarlac I Electric Cooperative.'
            ],
            [
                'name' => 'CEPALCO / CEC',
                'code' => 'CEC',
                'area' => 'Northern Mindanao (Cagayan de Oro City & Tagoloan)',
                'gen' => 7.2000,
                'trans' => 1.1500,
                'dist' => 3.1000,
                'loss' => 0.7000,
                'other' => 1.3500,
                'total' => 13.5000,
                'export' => 7.5000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Cagayan Electric Power & Light Co.'
            ],
            [
                'name' => 'VECO',
                'code' => 'VECO',
                'area' => 'Metro Cebu (Cebu City, Mandaue, Talisay, Minglanilla, Naga)',
                'gen' => 7.8000,
                'trans' => 1.3500,
                'dist' => 3.4500,
                'loss' => 0.8500,
                'other' => 1.4500,
                'total' => 14.9000,
                'export' => 8.6000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Visayan Electric Company.'
            ],
            [
                'name' => 'Standard Benchmark Grid',
                'code' => 'STD',
                'area' => 'Philippines Nationwide Fallback',
                'gen' => 6.5000,
                'trans' => 1.0000,
                'dist' => 2.8000,
                'loss' => 0.6000,
                'other' => 1.1000,
                'total' => 12.0000,
                'export' => 7.0000,
                'factor' => 0.95,
                'is_def' => 0,
                'notes' => 'Conservative baseline tariff for financial simulations.'
            ]
        ];

        $curDate = date('Y-m-d');
        $stmt = $conn->prepare("
            INSERT INTO solar_utility_rates 
            (provider_name, provider_code, coverage_area, generation_rate, transmission_rate, distribution_rate, system_loss_rate, other_charges_rate, total_rate_kwh, export_rate_kwh, export_credit_factor, is_default, status, effective_date, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?, ?)
        ");
        if ($stmt) {
            foreach ($rates as $r) {
                $stmt->bind_param(
                    "sssddddddddiss",
                    $r['name'],
                    $r['code'],
                    $r['area'],
                    $r['gen'],
                    $r['trans'],
                    $r['dist'],
                    $r['loss'],
                    $r['other'],
                    $r['total'],
                    $r['export'],
                    $r['factor'],
                    $r['is_def'],
                    $curDate,
                    $r['notes']
                );
                $stmt->execute();
            }
            $stmt->close();
        }
    }
}

function ensureNetMeteringSchema($conn) {
    if (!$conn || !($conn instanceof mysqli)) return;

    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_net_metering (
            id INT AUTO_INCREMENT PRIMARY KEY,
            application_number VARCHAR(50) NOT NULL UNIQUE,
            project_id INT NULL,
            project_code VARCHAR(50) NULL,
            client_name VARCHAR(150) NOT NULL,
            client_phone VARCHAR(50) NULL,
            client_email VARCHAR(100) NULL,
            site_address TEXT NULL,
            utility_provider VARCHAR(100) NOT NULL DEFAULT 'NEECO II - Area 1',
            sin_number VARCHAR(50) NULL,
            meter_number VARCHAR(50) NULL,
            transformer_id VARCHAR(50) NULL,
            system_size_kwp DECIMAL(8,2) DEFAULT 0.00,
            system_type VARCHAR(50) DEFAULT 'Grid-Tied',
            inverter_model VARCHAR(150) NULL,
            inverter_serial VARCHAR(100) NULL,
            current_stage INT DEFAULT 1,
            stage_name VARCHAR(150) DEFAULT 'Application Dossier Submitted',
            status ENUM('Under Evaluation', 'Approved / In Progress', 'Energized', 'On Hold', 'Rejected') DEFAULT 'Under Evaluation',
            dis_fee DECIMAL(12,2) DEFAULT 0.00,
            dis_fee_status ENUM('Unpaid', 'Paid', 'Waived') DEFAULT 'Unpaid',
            dis_completion_date DATE NULL,
            cfi_reference VARCHAR(100) NULL,
            cfi_approved_date DATE NULL,
            nma_executed_date DATE NULL,
            meter_installed_date DATE NULL,
            energization_date DATE NULL,
            target_completion_date DATE NULL,
            assigned_engineer VARCHAR(150) NULL,
            checklist_json LONGTEXT NULL,
            notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(project_code),
            INDEX(client_name),
            INDEX(utility_provider),
            INDEX(current_stage),
            INDEX(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Seed realistic net-metering sample applications if empty
    $nmCheck = $conn->query("SELECT COUNT(*) AS cnt FROM solar_net_metering");
    $nmCount = $nmCheck ? (int)$nmCheck->fetch_assoc()['cnt'] : 0;
    if ($nmCount === 0) {
        $defaultDocs1 = json_encode([
            'doc_sld' => true,
            'doc_yellow_card' => true,
            'doc_specs' => true,
            'doc_cert' => true,
            'doc_dis_paid' => true,
            'doc_cfi' => true,
            'doc_nma_signed' => true,
            'doc_meter_sealed' => true
        ]);

        $defaultDocs2 = json_encode([
            'doc_sld' => true,
            'doc_yellow_card' => true,
            'doc_specs' => true,
            'doc_cert' => true,
            'doc_dis_paid' => true,
            'doc_cfi' => true,
            'doc_nma_signed' => false,
            'doc_meter_sealed' => false
        ]);

        $defaultDocs3 = json_encode([
            'doc_sld' => true,
            'doc_yellow_card' => true,
            'doc_specs' => true,
            'doc_cert' => true,
            'doc_dis_paid' => true,
            'doc_cfi' => false,
            'doc_nma_signed' => false,
            'doc_meter_sealed' => false
        ]);

        // Fetch existing projects
        $pRes = $conn->query("SELECT id, project_code, client_name, client_phone, client_email, site_address, system_size_kwp, system_type, inverter_model FROM solar_projects ORDER BY id ASC LIMIT 3");
        $projs = [];
        if ($pRes) {
            while ($p = $pRes->fetch_assoc()) $projs[] = $p;
        }

        $p1 = $projs[0] ?? [
            'id' => 1,
            'project_code' => 'PRJ-2026-001',
            'client_name' => 'Atty. Roberto Tan (Tan Residence)',
            'client_phone' => '0917-888-2910',
            'client_email' => 'roberto.tan@gmail.com',
            'site_address' => 'Greenmeadows Ave, Quezon City, Metro Manila',
            'system_size_kwp' => 10.45,
            'system_type' => 'Hybrid Energy Storage',
            'inverter_model' => 'Deye 10kW Hybrid Inverter'
        ];

        $p2 = $projs[1] ?? [
            'id' => 2,
            'project_code' => 'PRJ-2026-002',
            'client_name' => 'Highland Roasters Café',
            'client_phone' => '0917-555-4321',
            'client_email' => 'contact@highlandroasters.ph',
            'site_address' => 'Tagaytay-Nasugbu Highway, Cavite',
            'system_size_kwp' => 12.00,
            'system_type' => 'Grid-Tied Commercial',
            'inverter_model' => 'Growatt 12kW String Inverter'
        ];

        $p3 = $projs[2] ?? [
            'id' => 3,
            'project_code' => 'PRJ-2026-003',
            'client_name' => 'Dr. Eduardo Santos (Santos Medical Clinic)',
            'client_phone' => '0922-444-9911',
            'client_email' => 'e.santos@santosmed.ph',
            'site_address' => 'Maharlika Highway, Cabanatuan City, Nueva Ecija',
            'system_size_kwp' => 15.00,
            'system_type' => 'Grid-Tied Commercial',
            'inverter_model' => 'Huawei SUN2000-15KTL-M2'
        ];

        // Seed 1: Energized (Stage 6)
        $conn->query("
            INSERT INTO solar_net_metering 
            (application_number, project_id, project_code, client_name, client_phone, client_email, site_address, utility_provider, sin_number, meter_number, transformer_id, system_size_kwp, system_type, inverter_model, inverter_serial, current_stage, stage_name, status, dis_fee, dis_fee_status, dis_completion_date, cfi_reference, cfi_approved_date, nma_executed_date, meter_installed_date, energization_date, target_completion_date, assigned_engineer, checklist_json, notes)
            VALUES (
                'NM-2026-001', {$p1['id']}, '{$p1['project_code']}', '" . addslashes($p1['client_name']) . "', '{$p1['client_phone']}', '{$p1['client_email']}', '" . addslashes($p1['site_address']) . "',
                'Meralco', '019284729101', '40928172-BD', 'TR-QC-0941', {$p1['system_size_kwp']}, '{$p1['system_type']}', '" . addslashes($p1['inverter_model']) . "', 'DY-10K-PH-9821',
                6, 'Commissioned & Grid Energized', 'Energized', 5500.00, 'Paid', DATE_SUB(CURDATE(), INTERVAL 45 DAY), 'CFI-QC-2026-0412', DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 7 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY),
                'Engr. John David Madrid', '" . addslashes($defaultDocs1) . "', 'Bi-directional meter commissioning witness test concluded. Export credits active.'
            )
        ");

        // Seed 2: LGU CFI Inspection & Approval (Stage 3)
        $conn->query("
            INSERT INTO solar_net_metering 
            (application_number, project_id, project_code, client_name, client_phone, client_email, site_address, utility_provider, sin_number, meter_number, transformer_id, system_size_kwp, system_type, inverter_model, inverter_serial, current_stage, stage_name, status, dis_fee, dis_fee_status, dis_completion_date, cfi_reference, cfi_approved_date, target_completion_date, assigned_engineer, checklist_json, notes)
            VALUES (
                'NM-2026-002', " . ($p2['id'] ? $p2['id'] : "NULL") . ", '" . ($p2['project_code'] ?? 'PRJ-2026-002') . "', '" . addslashes($p2['client_name']) . "', '{$p2['client_phone']}', '{$p2['client_email']}', '" . addslashes($p2['site_address']) . "',
                'Meralco', '028471928301', '39102948-STD', 'TR-TAY-1102', {$p2['system_size_kwp']}, '{$p2['system_type']}', '" . addslashes($p2['inverter_model']) . "', 'GW-12K-TL3-501',
                3, 'LGU Electrical Inspection (CFI/CFEI)', 'Approved / In Progress', 5500.00, 'Paid', DATE_SUB(CURDATE(), INTERVAL 14 DAY), 'CFI-TAY-2026-0189', DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 21 DAY),
                'Engr. Mark Villanueva', '" . addslashes($defaultDocs2) . "', 'DIS passed with zero grid reinforcement required. Municipal CFEI approved; awaiting DU NMA scheduling.'
            )
        ");

        // Seed 3: Distribution Impact Study in Progress (Stage 2)
        $conn->query("
            INSERT INTO solar_net_metering 
            (application_number, project_id, project_code, client_name, client_phone, client_email, site_address, utility_provider, sin_number, meter_number, transformer_id, system_size_kwp, system_type, inverter_model, inverter_serial, current_stage, stage_name, status, dis_fee, dis_fee_status, target_completion_date, assigned_engineer, checklist_json, notes)
            VALUES (
                'NM-2026-003', " . ($p3['id'] ? $p3['id'] : "NULL") . ", '" . ($p3['project_code'] ?? 'PRJ-2026-003') . "', '" . addslashes($p3['client_name']) . "', '{$p3['client_phone']}', '{$p3['client_email']}', '" . addslashes($p3['site_address']) . "',
                'NEECO II - Area 1', 'NE-449102-01', '78912304-STD', 'NEECO-POLE-884', {$p3['system_size_kwp']}, '{$p3['system_type']}', '" . addslashes($p3['inverter_model']) . "', 'HW-SUN2000-15K-01',
                2, 'Distribution Impact Study (DIS)', 'Under Evaluation', 3500.00, 'Paid', DATE_ADD(CURDATE(), INTERVAL 35 DAY),
                'Engr. John David Madrid', '" . addslashes($defaultDocs3) . "', 'Dossier and SLD submitted to NEECO II Area 1 office. Transformer capacity evaluation underway.'
            )
        ");
    }
}

function ensureSolarPaymentsSchema($conn) {
    if (!$conn || !($conn instanceof mysqli)) return;

    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payment_code VARCHAR(50) NOT NULL UNIQUE,
            project_id INT NULL,
            project_code VARCHAR(50) NULL,
            client_id INT NULL,
            client_name VARCHAR(150) NOT NULL,
            milestone_name VARCHAR(100) NOT NULL DEFAULT 'Client Downpayment',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            withholding_tax_rate DECIMAL(5,2) DEFAULT 0.00,
            withholding_tax_amount DECIMAL(12,2) DEFAULT 0.00,
            net_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_method VARCHAR(50) DEFAULT 'Bank Transfer',
            bank_name VARCHAR(100) NULL,
            reference_number VARCHAR(100) NULL,
            payment_date DATE NOT NULL,
            proof_file VARCHAR(255) NULL,
            notes TEXT NULL,
            status ENUM('Confirmed', 'Pending Clearance', 'Voided') DEFAULT 'Confirmed',
            bookkeeping_id INT NULL,
            recorded_by VARCHAR(100) DEFAULT 'Admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(project_id),
            INDEX(project_code),
            INDEX(client_name),
            INDEX(payment_date),
            INDEX(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $payUploadDir = __DIR__ . '/../../uploads/payments';
    if (!is_dir($payUploadDir)) {
        @mkdir($payUploadDir, 0777, true);
    }

    // Seed or backfill from bookkeeping_records if empty
    $pCountRes = $conn->query("SELECT COUNT(*) AS cnt FROM solar_payments");
    $payCount = $pCountRes ? (int)$pCountRes->fetch_assoc()['cnt'] : 0;
    if ($payCount === 0) {
        // 1. Backfill any existing Income transactions in bookkeeping_records
        $bkpRes = $conn->query("SELECT * FROM bookkeeping_records WHERE transaction_type = 'Income' ORDER BY transaction_date ASC, id ASC");
        $backfilled = false;
        if ($bkpRes && $bkpRes->num_rows > 0) {
            $seq = 1;
            while ($b = $bkpRes->fetch_assoc()) {
                $code = 'PAY-' . date('Ym', strtotime($b['transaction_date'])) . '-' . str_pad($seq++, 3, '0', STR_PAD_LEFT);
                $amt = (float)$b['amount'];
                $projId = !empty($b['project_id']) ? (int)$b['project_id'] : null;
                $projCode = $b['project_code'] ?? null;
                $clientName = !empty($b['client_name']) ? $b['client_name'] : 'Walk-in Client';
                $milestone = !empty($b['category']) ? $b['category'] : 'Client Downpayment';
                $method = !empty($b['payment_method']) ? $b['payment_method'] : 'Bank Transfer';
                $ref = $b['reference_number'] ?? '';
                $pDate = $b['transaction_date'];
                $notes = $b['notes'] ?? '';
                $recBy = $b['recorded_by'] ?? 'Admin';
                $bkId = (int)$b['id'];

                $insStmt = $conn->prepare("
                    INSERT INTO solar_payments 
                    (payment_code, project_id, project_code, client_name, milestone_name, amount, withholding_tax_rate, withholding_tax_amount, net_amount, payment_method, reference_number, payment_date, notes, status, bookkeeping_id, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, ?, ?, ?, ?, ?, 'Confirmed', ?, ?)
                ");
                if ($insStmt) {
                    $insStmt->bind_param("sisssddssssis", $code, $projId, $projCode, $clientName, $milestone, $amt, $amt, $method, $ref, $pDate, $notes, $bkId, $recBy);
                    $insStmt->execute();
                    $insStmt->close();
                    $backfilled = true;
                }
            }
        }

        // 2. If no income transactions existed either, seed realistic sample client collections
        if (!$backfilled) {
            // Check active projects to link with
            $prjsRes = $conn->query("SELECT id, project_code, client_name, contract_amount, downpayment_amount FROM solar_projects LIMIT 2");
            $samplePayments = [];
            if ($prjsRes && $prjsRes->num_rows > 0) {
                $seq = 1;
                while ($prj = $prjsRes->fetch_assoc()) {
                    $cVal = (float)$prj['contract_amount'];
                    $dpVal = (float)($prj['downpayment_amount'] > 0 ? $prj['downpayment_amount'] : ($cVal * 0.5));
                    $samplePayments[] = [
                        'code' => 'PAY-' . date('Ym') . '-' . str_pad($seq++, 3, '0', STR_PAD_LEFT),
                        'project_id' => (int)$prj['id'],
                        'project_code' => $prj['project_code'],
                        'client_name' => $prj['client_name'],
                        'milestone_name' => 'Downpayment & BOM Allocation (50%)',
                        'amount' => $dpVal,
                        'w_rate' => 0.00,
                        'w_amt' => 0.00,
                        'net' => $dpVal,
                        'method' => 'Bank Transfer',
                        'bank' => 'BDO Unibank',
                        'ref' => 'OR-2026-BDO-' . rand(1000, 9999),
                        'date' => date('Y-m-d', strtotime('-5 days')),
                        'notes' => '50% initial downpayment for hardware procurement and site dispatch.'
                    ];
                }
            } else {
                // Standalone initial seed
                $samplePayments = [
                    [
                        'code' => 'PAY-' . date('Ym') . '-001',
                        'project_id' => 1,
                        'project_code' => 'PRJ-2026-001',
                        'client_name' => 'Atty. Roberto Tan (Tan Residence)',
                        'milestone_name' => 'Downpayment & BOM Allocation (50%)',
                        'amount' => 192500.00,
                        'w_rate' => 0.00,
                        'w_amt' => 0.00,
                        'net' => 192500.00,
                        'method' => 'Bank Transfer',
                        'bank' => 'BDO Unibank',
                        'ref' => 'OR-2026-BDO-8421',
                        'date' => date('Y-m-d', strtotime('-5 days')),
                        'notes' => 'Mobilization downpayment for 10.45 kWp Hybrid system.'
                    ],
                    [
                        'code' => 'PAY-' . date('Ym') . '-002',
                        'project_id' => null,
                        'project_code' => null,
                        'client_name' => 'Engr. David Sy (Sy Warehousing)',
                        'milestone_name' => 'Site Engineering & Feasibility Fee',
                        'amount' => 15000.00,
                        'w_rate' => 2.00,
                        'w_amt' => 300.00,
                        'net' => 14700.00,
                        'method' => 'Check',
                        'bank' => 'Metrobank',
                        'ref' => 'CHK-MB-90214',
                        'date' => date('Y-m-d', strtotime('-2 days')),
                        'notes' => 'Preliminary engineering design & structural deck load assessment with BIR 2307 (2%).'
                    ]
                ];
            }

            foreach ($samplePayments as $sp) {
                $ins = $conn->prepare("
                    INSERT INTO solar_payments 
                    (payment_code, project_id, project_code, client_name, milestone_name, amount, withholding_tax_rate, withholding_tax_amount, net_amount, payment_method, bank_name, reference_number, payment_date, notes, status, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed', 'Admin')
                ");
                if ($ins) {
                    $ins->bind_param(
                        "sisssddddsssss",
                        $sp['code'], $sp['project_id'], $sp['project_code'], $sp['client_name'],
                        $sp['milestone_name'], $sp['amount'], $sp['w_rate'], $sp['w_amt'], $sp['net'],
                        $sp['method'], $sp['bank'], $sp['ref'], $sp['date'], $sp['notes']
                    );
                    $ins->execute();
                    $ins->close();
                }
            }
        }
    }
}

if (!function_exists('numberToWordsPesos')) {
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
}

function ensureSolarAcknowledgementReceiptsSchema($conn) {
    if (!$conn || !($conn instanceof mysqli)) return;

    $conn->query("
        CREATE TABLE IF NOT EXISTS solar_acknowledgement_receipts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            receipt_number VARCHAR(50) NOT NULL UNIQUE,
            receipt_date DATE NOT NULL,
            issuer_name VARCHAR(150) NOT NULL DEFAULT 'John David D. Madrid',
            issuer_phone VARCHAR(50) NOT NULL DEFAULT '+639512232834',
            client_name VARCHAR(150) NOT NULL,
            client_phone VARCHAR(50) NULL,
            client_address TEXT NULL,
            project_id INT NULL,
            project_code VARCHAR(50) NULL,
            quotation_id INT NULL,
            payment_id INT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            amount_in_words TEXT NOT NULL,
            payment_type VARCHAR(50) NOT NULL DEFAULT 'full payment',
            payment_mode VARCHAR(50) NOT NULL DEFAULT 'Cash',
            reference_number VARCHAR(100) NULL,
            bank_name VARCHAR(100) NULL,
            description TEXT NOT NULL,
            notes TEXT NULL,
            status ENUM('Issued', 'Draft', 'Cancelled') NOT NULL DEFAULT 'Issued',
            created_by VARCHAR(100) DEFAULT 'Admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(receipt_number),
            INDEX(receipt_date),
            INDEX(client_name),
            INDEX(project_id),
            INDEX(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Seed sample acknowledgement receipt from official template if empty
    $rCheck = $conn->query("SELECT COUNT(*) AS cnt FROM solar_acknowledgement_receipts");
    $rCount = $rCheck ? (int)$rCheck->fetch_assoc()['cnt'] : 0;
    if ($rCount === 0) {
        $stmt = $conn->prepare("
            INSERT INTO solar_acknowledgement_receipts
            (receipt_number, receipt_date, issuer_name, issuer_phone, client_name, client_phone, amount, amount_in_words, payment_type, payment_mode, description, notes, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Issued', 'Admin')
        ");
        if ($stmt) {
            $num = '20262210-001';
            $rDate = '2026-10-22';
            $issuer = 'John David D. Madrid';
            $phone = '+639512232834';
            $client = 'Nikko Lim';
            $cPhone = '0917-888-4321';
            $amt = 115800.00;
            $words = 'One Hundred Fifteen Thousand Eight Hundred Pesos';
            $type = 'full payment';
            $mode = 'Cash';
            $desc = 'Centrener Battery 324 AH, SPF 6000 ES PLUS Growatt Inverter and 2pcs 3 Meters Mouldings';
            $notes = 'Sample receipt generated from official Ananeo acknowledgement template.';

            $stmt->bind_param("ssssssdsssss", $num, $rDate, $issuer, $phone, $client, $cPhone, $amt, $words, $type, $mode, $desc, $notes);
            $stmt->execute();
            $stmt->close();
        }
    }
}

/**
 * Resolves an employee's configured daily wage rates for all their assigned departments (and any customized departments).
 * If no custom rate is specified for a department, it intelligently defaults to:
 * - Construction rate for civil/construction departments
 * - Solar/standard daily rate for other departments
 *
 * @param mysqli $conn
 * @param array $user
 * @param array|null $allDeptsCache Optional [id => name] array of company departments
 * @return array List of ['dept_id' => int, 'dept_name' => string, 'rate' => float, 'hourly_rate' => float, 'is_primary' => bool]
 */
function getEmployeeDepartmentRates($conn, $user, $allDeptsCache = null) {
    if ($allDeptsCache === null) {
        $allDeptsCache = [];
        $dRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
        if ($dRes) {
            while ($d = $dRes->fetch_assoc()) {
                $allDeptsCache[(int)$d['id']] = $d['name'];
            }
        }
    }

    $solarRate = (float)($user['solar_daily_rate'] ?? $user['daily_rate'] ?? 650.00);
    $constRate = (float)($user['construction_daily_rate'] ?? 750.00);
    if ($solarRate <= 0) $solarRate = 650.00;
    if ($constRate <= 0) $constRate = 750.00;

    $primaryDeptId = (int)($user['department_id'] ?? 0);
    $primaryDeptName = !empty($user['dept_name']) ? $user['dept_name'] : ($allDeptsCache[$primaryDeptId] ?? 'Field Operations');

    // Decode custom department rates if saved
    $customRates = [];
    if (!empty($user['department_rates_json'])) {
        $decoded = json_decode($user['department_rates_json'], true);
        if (is_array($decoded)) {
            $customRates = $decoded;
        }
    }

    // Gather assigned department IDs
    $assignedDeptIds = [];
    if ($primaryDeptId > 0) {
        $assignedDeptIds[] = $primaryDeptId;
    }
    if (!empty($user['assigned_departments'])) {
        $extraIds = explode(',', $user['assigned_departments']);
        foreach ($extraIds as $eid) {
            $eid = (int)trim($eid);
            if ($eid > 0 && !in_array($eid, $assignedDeptIds)) {
                $assignedDeptIds[] = $eid;
            }
        }
    }

    // If an employee has custom rates for departments not yet in $assignedDeptIds, also include them
    foreach ($customRates as $k => $v) {
        if (is_numeric($k)) {
            $kId = (int)$k;
            if ($kId > 0 && !in_array($kId, $assignedDeptIds) && isset($allDeptsCache[$kId])) {
                $assignedDeptIds[] = $kId;
            }
        }
    }

    // Fallback if no departments assigned
    if (empty($assignedDeptIds)) {
        if (!empty($allDeptsCache)) {
            $firstId = array_key_first($allDeptsCache);
            $assignedDeptIds[] = (int)$firstId;
        } else {
            $assignedDeptIds[] = 0;
        }
    }

    $result = [];
    foreach ($assignedDeptIds as $dId) {
        $dName = $allDeptsCache[$dId] ?? ($dId === $primaryDeptId ? $primaryDeptName : "Department #{$dId}");
        
        // Find rate: check by ID first, then by name
        $rate = null;
        if (isset($customRates[(string)$dId])) {
            $rate = (float)$customRates[(string)$dId];
        } elseif (isset($customRates[$dId])) {
            $rate = (float)$customRates[$dId];
        } elseif (isset($customRates[$dName])) {
            $rate = (float)$customRates[$dName];
        }

        // If rate is not explicitly set, determine sensible default
        if ($rate === null || $rate <= 0) {
            $isConst = (stripos($dName, 'construct') !== false || stripos($dName, 'civil') !== false);
            $rate = $isConst ? $constRate : $solarRate;
        }

        $result[] = [
            'dept_id' => $dId,
            'dept_name' => $dName,
            'rate' => round($rate, 2),
            'hourly_rate' => round($rate / 8, 2),
            'is_primary' => ($dId === $primaryDeptId)
        ];
    }

    return $result;
}

/**
 * Resolves the wage rate for a given department name based on user's configured rates.
 */
function resolveRateForDepartmentName($deptRatesList, $targetDeptName, $fallbackRate = 650.00) {
    if (empty($targetDeptName) && !empty($deptRatesList)) {
        return (float)$deptRatesList[0]['rate'];
    }

    $cleanTarget = strtolower(trim($targetDeptName));

    // 1. Exact or substring match on department name
    foreach ($deptRatesList as $dr) {
        $dName = strtolower($dr['dept_name']);
        if ($dName === $cleanTarget || strpos($dName, $cleanTarget) !== false || strpos($cleanTarget, $dName) !== false) {
            return (float)$dr['rate'];
        }
    }

    // 2. Keyword fallback for Civil / Construction
    if (strpos($cleanTarget, 'civil') !== false || strpos($cleanTarget, 'construct') !== false) {
        foreach ($deptRatesList as $dr) {
            $dName = strtolower($dr['dept_name']);
            if (strpos($dName, 'civil') !== false || strpos($dName, 'construct') !== false) {
                return (float)$dr['rate'];
            }
        }
    }

    // 3. Fallback to primary department rate
    if (!empty($deptRatesList)) {
        return (float)$deptRatesList[0]['rate'];
    }

    return (float)$fallbackRate;
}

/**
 * Material Readiness Engine for Solar Quotations.
 * Evaluates all BOM items in a quotation against current warehouse inventory stock.
 */
function calculateQuotationReadiness($quote, $inventoryCatalog = null, $conn = null) {
    if ($inventoryCatalog === null) {
        if (!$conn) {
            global $conn;
        }
        $invRes = $conn->query("
            SELECT i.id, i.item_name, i.barcode, i.category, i.quantity, i.cost, i.unit_price, i.supplier_id, 
                   s.name AS supplier_name, s.phone AS supplier_phone, s.email AS supplier_email, s.contact_person AS supplier_contact
            FROM inventory i 
            LEFT JOIN suppliers s ON i.supplier_id = s.id
        ");
        $inventoryCatalog = [];
        if ($invRes) {
            while ($row = $invRes->fetch_assoc()) {
                $inventoryCatalog[$row['id']] = $row;
            }
        }
    }

    // Build lookup maps
    $invById = [];
    $invByBarcode = [];
    $invByName = [];
    foreach ($inventoryCatalog as $it) {
        $id = (int)$it['id'];
        $invById[$id] = $it;
        if (!empty($it['barcode'])) {
            $invByBarcode[strtolower(trim($it['barcode']))] = $it;
        }
        $invByName[strtolower(trim($it['item_name']))] = $it;
    }

    // Parse BOM or synthesize if empty
    $bomItems = json_decode($quote['bom_json'] ?? '[]', true) ?: [];
    
    // If bom_json is empty, synthesize standard required items from quote equipment specifications
    if (empty($bomItems)) {
        $kwp = (float)($quote['system_size_kwp'] ?? 5.0);
        $panelQty = max(1, (int)ceil(($kwp * 1000) / 620));
        
        if (!empty($quote['panel_model'])) {
            $bomItems[] = [
                'item_id' => 0,
                'item_name' => $quote['panel_model'],
                'barcode' => '',
                'quantity' => $panelQty,
                'unit_cost' => 5500.00
            ];
        }
        if (!empty($quote['inverter_model'])) {
            $bomItems[] = [
                'item_id' => 0,
                'item_name' => $quote['inverter_model'],
                'barcode' => '',
                'quantity' => 1,
                'unit_cost' => 35000.00
            ];
        }
        $batSpecs = trim($quote['battery_specs'] ?? '');
        if (!empty($batSpecs) && strpos(strtolower($batSpecs), 'none') === false) {
            $bomItems[] = [
                'item_id' => 0,
                'item_name' => $batSpecs,
                'barcode' => '',
                'quantity' => 1,
                'unit_cost' => 65000.00
            ];
        }
    }

    $totalItems = count($bomItems);
    $readyCount = 0;
    $deficitCount = 0;
    $lowBufferCount = 0;
    $sufficientCount = 0;
    $totalRequiredUnits = 0;
    $totalShortfallUnits = 0;
    $totalBomCost = 0.0;
    $totalShortfallCost = 0.0;
    $auditedItems = [];

    foreach ($bomItems as $b) {
        $bId = (int)($b['item_id'] ?? 0);
        $bName = trim($b['item_name'] ?? 'Solar Hardware');
        $bBarcode = strtolower(trim($b['barcode'] ?? $b['sku'] ?? ''));
        $qtyNeeded = max(1, (int)($b['quantity'] ?? 1));
        $unitCost = (float)($b['unit_cost'] ?? 0.0);
        $totalCost = (float)($b['total_cost'] ?? ($qtyNeeded * $unitCost));

        $totalRequiredUnits += $qtyNeeded;
        $totalBomCost += $totalCost;

        // Matching logic
        $matched = null;
        if ($bId > 0 && isset($invById[$bId])) {
            $matched = $invById[$bId];
        } elseif (!empty($bBarcode) && isset($invByBarcode[$bBarcode])) {
            $matched = $invByBarcode[$bBarcode];
        } elseif (isset($invByName[strtolower($bName)])) {
            $matched = $invByName[strtolower($bName)];
        } else {
            // Substring search
            $cleanBName = strtolower($bName);
            foreach ($invById as $invItem) {
                $tName = strtolower($invItem['item_name']);
                if (strpos($tName, $cleanBName) !== false || strpos($cleanBName, $tName) !== false) {
                    $matched = $invItem;
                    break;
                }
            }
        }

        if ($matched) {
            $stock = (int)$matched['quantity'];
            $cost = ($unitCost > 0) ? $unitCost : (float)$matched['cost'];
            $balance = $stock - $qtyNeeded;
            $deficit = max(0, $qtyNeeded - $stock);

            if ($deficit > 0) {
                $status = 'DEFICIT';
                $statusLabel = 'Deficit (Missing ' . $deficit . ')';
                $statusBadge = 'bg-rose-50 text-rose-700 border-rose-200';
                $deficitCount++;
                $totalShortfallUnits += $deficit;
                $totalShortfallCost += ($deficit * $cost);
            } elseif ($balance <= 5 || $stock <= 10) {
                $status = 'LOW_BUFFER';
                $statusLabel = 'Low Buffer (' . $balance . ' left)';
                $statusBadge = 'bg-amber-50 text-amber-700 border-amber-200';
                $lowBufferCount++;
                $readyCount++;
            } else {
                $status = 'SUFFICIENT';
                $statusLabel = 'Sufficient (' . $balance . ' left)';
                $statusBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                $sufficientCount++;
                $readyCount++;
            }

            $auditedItems[] = [
                'item_id'          => (int)$matched['id'],
                'item_name'        => $matched['item_name'],
                'original_name'    => $bName,
                'barcode'          => $matched['barcode'] ?: ($bBarcode ?: 'SKU'),
                'category'         => $matched['category'] ?? 'Equipment',
                'qty_required'     => $qtyNeeded,
                'current_stock'    => $stock,
                'balance_after'    => $balance,
                'deficit'          => $deficit,
                'unit_cost'        => $cost,
                'status'           => $status,
                'status_label'     => $statusLabel,
                'status_badge'     => $statusBadge,
                'supplier_id'      => (int)($matched['supplier_id'] ?? 0),
                'supplier_name'    => $matched['supplier_name'] ?? 'Direct Supplier',
                'supplier_phone'   => $matched['supplier_phone'] ?? '—',
                'supplier_email'   => $matched['supplier_email'] ?? '—',
                'supplier_contact' => $matched['supplier_contact'] ?? '—'
            ];
        } else {
            // Uncatalogued item
            $cost = $unitCost > 0 ? $unitCost : 0;
            $deficit = $qtyNeeded;
            $deficitCount++;
            $totalShortfallUnits += $deficit;
            $totalShortfallCost += ($deficit * $cost);

            $auditedItems[] = [
                'item_id'          => 0,
                'item_name'        => $bName,
                'original_name'    => $bName,
                'barcode'          => !empty($bBarcode) ? strtoupper($bBarcode) : 'CUSTOM-BOM',
                'category'         => 'Custom / Uncatalogued',
                'qty_required'     => $qtyNeeded,
                'current_stock'    => 0,
                'balance_after'    => -$qtyNeeded,
                'deficit'          => $deficit,
                'unit_cost'        => $cost,
                'status'           => 'DEFICIT',
                'status_label'     => 'Deficit (Not in Inventory)',
                'status_badge'     => 'bg-rose-50 text-rose-700 border-rose-200',
                'supplier_id'      => 0,
                'supplier_name'    => 'Unassigned Supplier',
                'supplier_phone'   => '—',
                'supplier_email'   => '—',
                'supplier_contact' => '—'
            ];
        }
    }

    $readinessPct = ($totalItems > 0) ? round(($readyCount / $totalItems) * 100) : 100;
    $isReady = ($deficitCount === 0 && $totalItems > 0);

    if ($totalItems === 0) {
        $overallStatus = 'NO_BOM';
        $overallStatusLabel = 'No Hardware BOM';
        $overallStatusBadge = 'bg-slate-100 text-slate-600 border-slate-200';
    } elseif ($deficitCount > 0) {
        $overallStatus = 'DEFICIT';
        $overallStatusLabel = 'Deficit';
        $overallStatusBadge = 'bg-rose-50 text-rose-700 border-rose-200';
    } elseif ($lowBufferCount > 0) {
        $overallStatus = 'LOW_BUFFER';
        $overallStatusLabel = 'Low Buffer';
        $overallStatusBadge = 'bg-amber-50 text-amber-700 border-amber-200';
    } else {
        $overallStatus = 'SUFFICIENT';
        $overallStatusLabel = 'Sufficient';
        $overallStatusBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    }

    return [
        'is_ready'              => $isReady,
        'overall_status'        => $overallStatus,
        'overall_status_label'  => $overallStatusLabel,
        'overall_status_badge'  => $overallStatusBadge,
        'readiness_pct'         => $readinessPct,
        'total_items'           => $totalItems,
        'ready_items'           => $readyCount,
        'deficit_items'         => $deficitCount,
        'low_buffer_items'      => $lowBufferCount,
        'sufficient_items'      => $sufficientCount,
        'total_required_units'  => $totalRequiredUnits,
        'total_shortfall_units' => $totalShortfallUnits,
        'total_bom_cost'        => $totalBomCost,
        'total_shortfall_cost'  => $totalShortfallCost,
        'items'                 => $auditedItems
    ];
}

$conn = $GLOBALS['conn'] ?? ($conn ?? null);
if ($conn instanceof mysqli) {
    ensureSolarWorkflowSchema($conn);
}

