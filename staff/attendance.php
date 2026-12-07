<?php
// staff/attendance.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

// Auth Check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Enforce Philippine Standard Time (PST / Asia/Manila, UTC+8)
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$pageTitle = 'Daily Attendance & Check-In';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Crew Member';

// Fetch user profile details
$userStmt = $conn->prepare("
    SELECT u.*, d.name AS dept_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.id = ?
");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$userData = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

$fullName = trim(($userData['first_name'] ?? '') . ' ' . ($userData['last_name'] ?? ''));
if (empty($fullName)) $fullName = $username;
$position = $userData['position'] ?? 'Solar Field Technician';
$deptName = $userData['dept_name'] ?? '';
if (empty($deptName) && !empty($userData['department'])) {
    $deptName = $userData['department'];
}
if (empty($deptName)) {
    $deptName = 'Field Operations';
}

// -------------------------------------------------------------
// Dynamic Department Visuals Engine
// -------------------------------------------------------------
function getDepartmentCatalog() {
    return [];
}
/*
function _unused_catalog() {
    return [
        'field_ops' => [
            'key' => 'field_ops',
            'label' => 'Field Operations & Installation',
            'icon' => '⚡',
            'badge_color' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'match_keywords' => ['field', 'operat', 'install', 'solar pv', 'electric', 'pv'],
            'roles' => [
                [
                    'role' => 'Rooftop Solar PV Installation & String Wiring',
                    'desc' => 'DC cabling, roof penetrations, module clamping & array wiring',
                    'badge' => '⚡ PV Mounting',
                    'icon' => '⚡'
                ],
                [
                    'role' => 'Inverter, BOS & Combiner Installation',
                    'desc' => 'Inverter wall mounting, AC combiner box & safety isolator wiring',
                    'badge' => '🔌 Inverter/BOS',
                    'icon' => '🔌'
                ],
                [
                    'role' => 'Battery Energy Storage (ESS) Wiring',
                    'desc' => 'LiFePO4 battery rack assembly, BMS communication & DC busbar',
                    'badge' => '🔋 Battery ESS',
                    'icon' => '🔋'
                ],
                [
                    'role' => 'Grounding Grid & Lightning Protection',
                    'desc' => 'Copper earth rod driving, earth resistance test & SPD setup',
                    'badge' => '🛡️ Grounding/QA',
                    'icon' => '🛡️'
                ],
                [
                    'role' => 'Site Pre-Installation Survey & Roof Audit',
                    'desc' => 'Roof angle, purlin spacing check, shading measurement & azimuth',
                    'badge' => '🔍 Site Survey',
                    'icon' => '🔍'
                ],
                [
                    'role' => 'SLD Validation & System Commissioning',
                    'desc' => 'String Voc/Isc verification, polarity check & grid interconnect',
                    'badge' => '📐 Commissioning',
                    'icon' => '📐'
                ]
            ]
        ],
        'maintenance' => [
            'key' => 'maintenance',
            'label' => 'Maintenance & O&M Division',
            'icon' => '🛠️',
            'badge_color' => 'bg-teal-50 text-teal-700 border-teal-200',
            'match_keywords' => ['maint', 'o&m', 'service', 'warranty', 'repair'],
            'roles' => [
                [
                    'role' => 'Periodic Solar Array Cleaning & Debris Washing',
                    'desc' => 'Deionized panel wash, dust & bird dropping clearing, soiling check',
                    'badge' => '🧼 Array Washing',
                    'icon' => '🧼'
                ],
                [
                    'role' => 'Inverter Thermal Scanning & Diagnostics',
                    'desc' => 'Thermal imaging, fault code resolution & MPPT efficiency check',
                    'badge' => '🔍 Diagnostics',
                    'icon' => '🔍'
                ],
                [
                    'role' => 'Voc & Isc String Voltage/Current Testing',
                    'desc' => 'DC clamp meter testing, open-circuit voltage & string balance',
                    'badge' => '⚡ String Testing',
                    'icon' => '⚡'
                ],
                [
                    'role' => 'Warranty Service & Field Component Repair',
                    'desc' => 'MC4 replacement, bypass diode fix, breaker/isolator service',
                    'badge' => '🛠️ Field Repair',
                    'icon' => '🛠️'
                ],
                [
                    'role' => 'Preventive O&M Multi-Point Audit Checklist',
                    'desc' => 'Bolt torque check, conduit inspection, logbook & client signing',
                    'badge' => '📋 O&M Audit',
                    'icon' => '📋'
                ],
                [
                    'role' => 'Battery ESS Balancing & SOH Health Inspection',
                    'desc' => 'Cell voltage balancing, BMS health report & firmware calibration',
                    'badge' => '🔋 Battery SOH',
                    'icon' => '🔋'
                ]
            ]
        ],
        'construction' => [
            'key' => 'construction',
            'label' => 'Civil Works & Construction',
            'icon' => '🏗️',
            'badge_color' => 'bg-orange-50 text-orange-700 border-orange-200',
            'match_keywords' => ['construct', 'civil', 'structur', 'mason', 'earthwork'],
            'roles' => [
                [
                    'role' => 'Site Grading, Earthworks & Excavation',
                    'desc' => 'Ground leveling, trenching, soil clearing & compaction',
                    'badge' => '🚜 Earthworks',
                    'icon' => '🚜'
                ],
                [
                    'role' => 'Concrete Footing & Structural Foundation Pouring',
                    'desc' => 'Rebar cage assembly, formworks & pedestal concrete pouring',
                    'badge' => '🏗️ Concrete Footing',
                    'icon' => '🏗️'
                ],
                [
                    'role' => 'Steel Structure Framing & Purlin Welding',
                    'desc' => 'Column erection, truss mounting, welding & torque tightening',
                    'badge' => '🧱 Steel Framing',
                    'icon' => '🧱'
                ],
                [
                    'role' => 'BOS Underground Trenching & Conduit Laying',
                    'desc' => 'Trench excavation, heavy-duty PVC/RSC conduits & pull boxes',
                    'badge' => '⚡ Underground BOS',
                    'icon' => '⚡'
                ],
                [
                    'role' => 'Masonry, Waterproofing & Enclosure Buildout',
                    'desc' => 'Equipment room construction, plastering & roof flashing sealant',
                    'badge' => '🛠️ Masonry/Finish',
                    'icon' => '🛠️'
                ],
                [
                    'role' => 'Site Clearing, Demolition & Heavy Logistics',
                    'desc' => 'Site preparation, heavy hauling, equipment rigging & safety fencing',
                    'badge' => '🚧 Site Prep',
                    'icon' => '🚧'
                ]
            ]
        ],
        'engineering' => [
            'key' => 'engineering',
            'label' => 'Engineering & Technical Design',
            'icon' => '📐',
            'badge_color' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            'match_keywords' => ['engineer', 'design', 'cad', 'sld', 'technical'],
            'roles' => [
                [
                    'role' => 'CAD Drafting & Single-Line Diagram (SLD) Design',
                    'desc' => 'Electrical schematics, string mapping & equipment layout',
                    'badge' => '📐 CAD & SLD',
                    'icon' => '📐'
                ],
                [
                    'role' => 'PV System Sizing & Energy Yield Simulation',
                    'desc' => 'Helioscope/PVsyst modeling, azimuth/tilt optimization & PSH analysis',
                    'badge' => '☀️ Yield Sizing',
                    'icon' => '☀️'
                ],
                [
                    'role' => 'Structural Load & Wind Stress Analysis',
                    'desc' => 'Dead/live load calculations & wind velocity engineering ratings',
                    'badge' => '🏛️ Structural Calc',
                    'icon' => '🏛️'
                ],
                [
                    'role' => 'Net-Metering & Grid Interconnect Compliance',
                    'desc' => 'Distribution utility interconnection filings & technical specs',
                    'badge' => '🔌 Grid Interconnect',
                    'icon' => '🔌'
                ],
                [
                    'role' => 'Engineering Field QA & Pre-Commissioning Audit',
                    'desc' => 'Compliance verification with Philippine Electrical Code (PEC)',
                    'badge' => '📋 QA Engineering',
                    'icon' => '📋'
                ]
            ]
        ],
        'logistics' => [
            'key' => 'logistics',
            'label' => 'Logistics & Supply Operations',
            'icon' => '📦',
            'badge_color' => 'bg-purple-50 text-purple-700 border-purple-200',
            'match_keywords' => ['logistic', 'supply', 'warehouse', 'inventory'],
            'roles' => [
                [
                    'role' => 'BOM Hardware Staging & Crew Job Order Picking',
                    'desc' => 'Panel staging, inverter preparation & hardware palletizing',
                    'badge' => '📦 BOM Picking',
                    'icon' => '📦'
                ],
                [
                    'role' => 'Warehouse Receiving & Serialized Barcode Tracking',
                    'desc' => 'Shipment inspection, barcode registry & inventory intake',
                    'badge' => '🏷️ Receiving',
                    'icon' => '🏷️'
                ],
                [
                    'role' => 'Field Delivery & Equipment Site Hauling',
                    'desc' => 'Secure logistics transport, unloading & site handover',
                    'badge' => '🚚 Site Delivery',
                    'icon' => '🚚'
                ],
                [
                    'role' => 'Tools, Safety Equipment & PPE Requisition',
                    'desc' => 'PPE checks, harness testing, power tool maintenance & issuance',
                    'badge' => '🧰 Tool Requisition',
                    'icon' => '🧰'
                ],
                [
                    'role' => 'Stock Counting & Warehouse Inventory Audit',
                    'desc' => 'Cycle counts, discrepancy resolution & warehouse organization',
                    'badge' => '📊 Stock Audit',
                    'icon' => '📊'
                ]
            ]
        ],
        'sales' => [
            'key' => 'sales',
            'label' => 'Sales & Client Proposals',
            'icon' => '💼',
            'badge_color' => 'bg-blue-50 text-blue-700 border-blue-200',
            'match_keywords' => ['sales', 'proposal', 'client', 'crm', 'marketing'],
            'roles' => [
                [
                    'role' => 'On-Site Client Energy Audit & Bill Analysis',
                    'desc' => 'Electric bill tariff breakdown & consumption pattern evaluation',
                    'badge' => '💡 Energy Audit',
                    'icon' => '💡'
                ],
                [
                    'role' => 'Solar Sizing Proposal & Financial Payback Modeling',
                    'desc' => 'ROI calculations, system recommendation & pricing presentation',
                    'badge' => '📈 Proposals',
                    'icon' => '📈'
                ],
                [
                    'role' => 'Client Consultation & Contract Negotiation',
                    'desc' => 'Contract discussion, client inquiries & agreement signing',
                    'badge' => '🤝 Client Meeting',
                    'icon' => '🤝'
                ],
                [
                    'role' => 'Drone Site Aerial Inspection & Roof Measurement',
                    'desc' => 'Drone imaging, roof dimensions & obstructions mapping',
                    'badge' => '🚁 Drone Survey',
                    'icon' => '🚁'
                ]
            ]
        ],
        'admin_finance' => [
            'key' => 'admin_finance',
            'label' => 'Administration & Finance',
            'icon' => '🏢',
            'badge_color' => 'bg-sky-50 text-sky-700 border-sky-200',
            'match_keywords' => ['admin', 'finance', 'billing', 'accounting', 'hr', 'permit'],
            'roles' => [
                [
                    'role' => 'Daily Labor & Crew Attendance Accounting',
                    'desc' => 'Timecard auditing, attendance verification & payroll prep',
                    'badge' => '💳 Payroll & Labor',
                    'icon' => '💳'
                ],
                [
                    'role' => 'Supplier Invoicing & Materials Procurement',
                    'desc' => 'Vendor purchase orders, invoice matching & payment releases',
                    'badge' => '📝 Procurement',
                    'icon' => '📝'
                ],
                [
                    'role' => 'Client Progress Invoicing & Accounts Receivable',
                    'desc' => 'Milestones billing, official receipts & collection follow-up',
                    'badge' => '💰 Invoicing',
                    'icon' => '💰'
                ],
                [
                    'role' => 'Administrative & Permitting Coordination',
                    'desc' => 'LGU/OBO building permit tracking & documentary filings',
                    'badge' => '📁 Permitting',
                    'icon' => '📁'
                ]
            ]
        ]
    ];
}
*/

function getDepartmentVisuals($deptName) {
    $needle = strtolower($deptName);
    if (strpos($needle, 'civil') !== false || strpos($needle, 'construct') !== false) {
        return [
            'icon' => '🏗️',
            'badge_color' => 'bg-amber-50 text-amber-700 border-amber-200'
        ];
    }
    if (strpos($needle, 'maint') !== false || strpos($needle, 'o&m') !== false || strpos($needle, 'service') !== false) {
        return [
            'icon' => '🛠️',
            'badge_color' => 'bg-teal-50 text-teal-700 border-teal-200'
        ];
    }
    if (strpos($needle, 'engin') !== false || strpos($needle, 'design') !== false) {
        return [
            'icon' => '📐',
            'badge_color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'
        ];
    }
    if (strpos($needle, 'logist') !== false || strpos($needle, 'warehous') !== false || strpos($needle, 'supply') !== false) {
        return [
            'icon' => '📦',
            'badge_color' => 'bg-purple-50 text-purple-700 border-purple-200'
        ];
    }
    if (strpos($needle, 'sale') !== false || strpos($needle, 'market') !== false || strpos($needle, 'account') !== false) {
        return [
            'icon' => '💼',
            'badge_color' => 'bg-blue-50 text-blue-700 border-blue-200'
        ];
    }
    if (strpos($needle, 'admin') !== false || strpos($needle, 'hr') !== false || strpos($needle, 'financ') !== false) {
        return [
            'icon' => '🏢',
            'badge_color' => 'bg-slate-100 text-slate-700 border-slate-200'
        ];
    }
    return [
        'icon' => '⚡',
        'badge_color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'
    ];
}

// Fetch all active company departments from database
$allDeptRows = [];
$dRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
if ($dRes) {
    while ($d = $dRes->fetch_assoc()) {
        $allDeptRows[$d['id']] = $d['name'];
    }
}

// Gather department IDs assigned to this user
$assignedDeptIds = [];
if (!empty($userData['department_id'])) {
    $assignedDeptIds[] = (int)$userData['department_id'];
}
if (!empty($userData['assigned_departments'])) {
    $extraIds = explode(',', $userData['assigned_departments']);
    foreach ($extraIds as $eid) {
        $eid = (int)trim($eid);
        if ($eid > 0 && !in_array($eid, $assignedDeptIds)) {
            $assignedDeptIds[] = $eid;
        }
    }
}

// Build array of assigned departments for the employee
$userAssignedDepartments = [];
foreach ($assignedDeptIds as $dId) {
    if (isset($allDeptRows[$dId])) {
        $dName = $allDeptRows[$dId];
        $visuals = getDepartmentVisuals($dName);
        $userAssignedDepartments[] = [
            'id' => $dId,
            'name' => $dName,
            'icon' => $visuals['icon'],
            'badge_color' => $visuals['badge_color']
        ];
    }
}

// Fallback if no specific department assigned in department_id or assigned_departments:
if (empty($userAssignedDepartments)) {
    $fallbackName = !empty($deptName) && $deptName !== 'Field Operations' ? $deptName : '';
    if (!empty($fallbackName)) {
        $visuals = getDepartmentVisuals($fallbackName);
        $userAssignedDepartments[] = [
            'id' => 0,
            'name' => $fallbackName,
            'icon' => $visuals['icon'],
            'badge_color' => $visuals['badge_color']
        ];
    } else {
        foreach ($allDeptRows as $dId => $dName) {
            $visuals = getDepartmentVisuals($dName);
            $userAssignedDepartments[] = [
                'id' => $dId,
                'name' => $dName,
                'icon' => $visuals['icon'],
                'badge_color' => $visuals['badge_color']
            ];
        }
    }
}

// Fallback if still empty
if (empty($userAssignedDepartments)) {
    $visuals = getDepartmentVisuals('Field Operations');
    $userAssignedDepartments[] = [
        'id' => 0,
        'name' => 'Field Operations',
        'icon' => $visuals['icon'],
        'badge_color' => $visuals['badge_color']
    ];
}

$primaryDept = $userAssignedDepartments[0];

$today = date('Y-m-d');
$currentMonth = date('m');
$currentYear = date('Y');

// 1. Fetch Today's Attendance Record for Logged-In User
$todayStmt = $conn->prepare("SELECT * FROM attendance WHERE user_id = ? AND attendance_date = ?");
$todayStmt->bind_param("is", $userId, $today);
$todayStmt->execute();
$todayRecord = $todayStmt->get_result()->fetch_assoc();
$todayStmt->close();

$isTimedIn = ($todayRecord && !empty($todayRecord['time_in']));
$isTimedOut = ($todayRecord && !empty($todayRecord['time_out']));
$todayWorkType = $todayRecord['work_type'] ?? 'Solar';

// 2. Fetch Selected Month / Year History (defaults to current month)
$selectedMonth = isset($_GET['month']) ? str_pad((int)$_GET['month'], 2, '0', STR_PAD_LEFT) : $currentMonth;
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)$currentYear;
$selectedWorkFilter = isset($_GET['work_type']) ? trim($_GET['work_type']) : '';

$histSql = "
    SELECT * FROM attendance 
    WHERE user_id = ? 
      AND MONTH(attendance_date) = ? 
      AND YEAR(attendance_date) = ?
";
$histParams = [$userId, $selectedMonth, $selectedYear];
$histTypes = "isi";

if (!empty($selectedWorkFilter)) {
    $histSql .= " AND (work_type = ? OR department_name = ?)";
    $histParams[] = $selectedWorkFilter;
    $histParams[] = $selectedWorkFilter;
    $histTypes .= "ss";
}

$histSql .= " ORDER BY attendance_date DESC";

$histStmt = $conn->prepare($histSql);
$histStmt->bind_param($histTypes, ...$histParams);
$histStmt->execute();
$histRes = $histStmt->get_result();

$attendanceLogs = [];
$monthTotalHours = 0.0;
$monthTotalOT = 0;
$monthDaysPresent = 0;
$monthOnTime = 0;
$monthLate = 0;

while ($row = $histRes->fetch_assoc()) {
    $attendanceLogs[] = $row;
    if (!empty($row['time_in'])) {
        $monthDaysPresent++;
        // 8:01 AM onwards strictly counts as late
        if ($row['time_in'] >= '08:01:00') {
            $monthLate++;
        } else {
            $monthOnTime++;
        }
    }
    $monthTotalHours += (float)($row['total_hours'] ?? 0);
    $monthTotalOT += (int)($row['overtime_hours'] ?? 0);
}
$histStmt->close();

$punctualityRate = ($monthDaysPresent > 0) ? round(($monthOnTime / $monthDaysPresent) * 100) : 100;

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. TOP HERO: ATTENDANCE CLOCK & STATUS         -->
    <!-- ============================================== -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#0f172a] via-[#1e293b] to-[#0f172a] text-white p-6 sm:p-8 border border-slate-800 shadow-2xl">
        <!-- Background Ambient Glow -->
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-[#00c853]/15 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-24 -left-24 w-96 h-96 bg-[#0091ea]/15 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            
            <!-- Left Info & Clock (7 Cols) -->
            <div class="lg:col-span-7 space-y-4">
                
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-black tracking-wider uppercase bg-[#00c853]/20 text-[#00c853] border border-[#00c853]/40">
                        <span class="w-2 h-2 rounded-full bg-[#00c853] animate-ping"></span>
                        <?php echo htmlspecialchars($primaryDept['name']); ?>
                    </span>
                    
                    <?php if ($isTimedIn): 
                        $todayDept = !empty($todayRecord['department_name']) ? $todayRecord['department_name'] : $todayWorkType;
                    ?>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-emerald-500/25 text-emerald-300 border border-emerald-500/40">
                            🏢 <?php echo htmlspecialchars($todayDept); ?>
                        </span>
                    <?php endif; ?>

                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-800/80 text-slate-300 border border-slate-700">
                        <?php echo htmlspecialchars($position); ?>
                    </span>
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                        Philippine Standard Time (UTC+8)
                    </span>
                </div>

                <div>
                    <h1 class="text-2xl sm:text-3xl lg:text-4xl font-black tracking-tight text-white flex items-center gap-3">
                        <span>Good day, <?php echo htmlspecialchars(explode(' ', $fullName)[0]); ?>!</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-300 font-medium mt-1">
                        Mandatory live selfie check-in. Time-in from <span class="text-amber-400 font-bold">8:00 AM onwards</span> is marked as <span class="text-amber-400 font-bold">Late</span>. Regular shift ends at <span class="text-emerald-400 font-bold">5:00 PM</span>. Overtime is credited per full completed hour after 5:00 PM.
                    </p>
                </div>

                <!-- Digital Clock Display Card (Strictly Philippine Standard Time) -->
                <div class="inline-flex flex-col sm:flex-row items-start sm:items-center gap-4 p-4 rounded-2xl bg-slate-900/80 border border-slate-700/80 backdrop-blur-md shadow-inner">
                    <div class="flex items-baseline gap-1">
                        <span id="liveClockHours" class="font-mono text-3xl sm:text-4xl font-black text-white tracking-wider">--:--</span>
                        <span id="liveClockSeconds" class="font-mono text-lg sm:text-xl font-bold text-[#00c853]">:--</span>
                        <span id="liveClockAmpm" class="font-mono text-xs sm:text-sm font-extrabold text-slate-400 uppercase ml-1">--</span>
                    </div>
                    <div class="sm:border-l sm:border-slate-700/80 sm:pl-4">
                        <div id="liveClockDate" class="text-xs sm:text-sm font-bold text-slate-200">
                            <?php echo date('l, F j, Y'); ?>
                        </div>
                        <div class="text-[11px] text-slate-400 flex items-center gap-1.5 mt-0.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                            <span>PST Active (Manila, Philippines) &bull; Shift: 8:00 AM – 5:00 PM (Regular Out: 5:00 PM)</span>
                        </div>
                    </div>
                </div>

                <!-- Action Controls Section -->
                <div class="pt-2 flex flex-wrap items-center gap-3">
                    <?php if (!$isTimedIn): ?>
                        <!-- NOT TIMED IN: Trigger Camera Modal -->
                        <button type="button" onclick="openCameraModal()" class="px-6 py-3.5 rounded-2xl bg-gradient-to-r from-[#00c853] via-emerald-500 to-[#0091ea] hover:brightness-110 text-white font-black text-sm shadow-xl shadow-emerald-500/25 flex items-center gap-3 transition-all transform active:scale-95 group">
                            <span class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center shrink-0 group-hover:scale-110 transition-transform">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </span>
                            <div class="text-left">
                                <span class="block text-xs uppercase tracking-wider text-emerald-100 font-extrabold leading-none">Clock In Now</span>
                                <span class="text-sm font-black">Snap Photo & Time In</span>
                            </div>
                            <svg class="w-4 h-4 ml-1 opacity-70 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    <?php elseif (!$isTimedOut): ?>
                        <!-- TIMED IN: Show Elapsed & Clock Out Button -->
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="px-4 py-2.5 rounded-2xl bg-emerald-500/20 border border-emerald-500/40 flex items-center gap-2.5">
                                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-ping"></span>
                                <div>
                                    <span class="text-[10px] uppercase font-bold text-emerald-300 block">Duty Timer (<?php echo htmlspecialchars(!empty($todayRecord['time_in_role']) ? $todayRecord['time_in_role'] : (!empty($todayRecord['department_name']) ? $todayRecord['department_name'] : $todayWorkType)); ?>)</span>
                                    <span id="elapsedTimerText" class="font-mono text-sm font-black text-white" data-in-time="<?php echo $todayRecord['time_in_datetime'] ?? ($today . ' ' . $todayRecord['time_in']); ?>">00h 00m 00s</span>
                                </div>
                            </div>

                            <button type="button" onclick="confirmTimeOut()" class="px-6 py-3.5 rounded-2xl bg-gradient-to-r from-rose-600 to-rose-700 hover:from-rose-500 hover:to-rose-600 text-white font-black text-sm shadow-xl shadow-rose-600/30 flex items-center gap-2.5 transition-all transform active:scale-95 group">
                                <svg class="w-4 h-4 text-white group-hover:rotate-180 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                <span>Clock Out for Today</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <!-- SHIFT COMPLETED -->
                        <div class="inline-flex items-center gap-3 px-5 py-3 rounded-2xl bg-blue-500/20 border border-blue-500/40 text-blue-200">
                            <div class="w-7 h-7 rounded-xl bg-blue-500/30 flex items-center justify-center text-blue-300">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div>
                                <span class="text-[10px] uppercase font-bold text-blue-300 block">Shift Completed &bull; <?php echo htmlspecialchars(!empty($todayRecord['time_in_role']) ? $todayRecord['time_in_role'] : (!empty($todayRecord['department_name']) ? $todayRecord['department_name'] : $todayWorkType)); ?></span>
                                <span class="text-xs font-black text-white">
                                    Total: <?php echo number_format((float)($todayRecord['total_hours'] ?? 0), 2); ?> hrs
                                    <?php if ((int)($todayRecord['overtime_hours'] ?? 0) > 0): ?>
                                        <span class="text-amber-300 ml-1">(+<?php echo (int)$todayRecord['overtime_hours']; ?> hr OT)</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

            <!-- Right Verification Card (5 Cols) -->
            <div class="lg:col-span-5">
                <div class="p-5 rounded-3xl bg-slate-800/60 border border-slate-700/80 backdrop-blur-md relative overflow-hidden">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-700/80">
                        <span class="text-[11px] font-black uppercase tracking-wider text-slate-300 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            Today's Verification Photo
                        </span>
                        <?php if ($isTimedIn): ?>
                            <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                                Verified
                            </span>
                        <?php else: ?>
                            <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-amber-500/20 text-amber-400 border border-amber-500/30">
                                Pending
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="mt-4 flex flex-col items-center justify-center">
                        <?php if ($isTimedIn && !empty($todayRecord['time_in_photo'])): 
                            $photoSrc = '../' . htmlspecialchars($todayRecord['time_in_photo']);
                        ?>
                            <div class="relative group cursor-pointer w-full max-w-[220px] aspect-4/3 rounded-2xl overflow-hidden border-2 border-emerald-500/60 shadow-lg" onclick="openPhotoViewer('<?php echo $photoSrc; ?>', 'Clock-In Selfie - <?php echo date('h:i A', strtotime($todayRecord['time_in'])); ?>', '<?php echo htmlspecialchars($fullName); ?>', '<?php echo htmlspecialchars($todayRecord['status'] ?? 'Present'); ?> (<?php echo htmlspecialchars(!empty($todayRecord['time_in_role']) ? $todayRecord['time_in_role'] : (!empty($todayRecord['department_name']) ? $todayRecord['department_name'] : $todayWorkType)); ?>)')">
                                <img src="<?php echo $photoSrc; ?>" alt="Clock-In Selfie" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                    <span class="px-3 py-1.5 rounded-xl bg-white/20 backdrop-blur-md text-white text-xs font-bold flex items-center gap-1.5">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"/></svg>
                                        Enlarge
                                    </span>
                                </div>
                                <div class="absolute bottom-2 left-2 right-2 px-2.5 py-1 rounded-lg bg-black/70 backdrop-blur-md text-[10px] text-white flex items-center justify-between font-mono">
                                    <span>IN: <?php echo date('h:i A', strtotime($todayRecord['time_in'])); ?></span>
                                    <?php $isTodayLate = ($todayRecord['time_in'] >= '08:01:00'); ?>
                                    <span class="<?php echo $isTodayLate ? 'text-amber-400 font-bold' : 'text-emerald-400 font-bold'; ?>">
                                        <?php echo $isTodayLate ? 'Late' : htmlspecialchars($todayRecord['status'] ?? 'Present'); ?>
                                    </span>
                                </div>
                            </div>
                        <?php else: ?>
                            <!-- Awaiting Photo State -->
                            <div class="w-full max-w-[220px] aspect-4/3 rounded-2xl border-2 border-dashed border-slate-700 bg-slate-900/60 flex flex-col items-center justify-center text-center p-4">
                                <div class="w-12 h-12 rounded-2xl bg-slate-800 text-slate-400 flex items-center justify-center mb-2 shadow-inner">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                </div>
                                <span class="text-xs font-bold text-slate-300">Selfie Required</span>
                                <span class="text-[10px] text-slate-400 mt-0.5">Click "Clock In Now" to launch camera</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Daily Mini Status Timeline -->
                    <div class="mt-4 pt-3 border-t border-slate-700/80 grid grid-cols-2 gap-2 text-center text-xs">
                        <div class="p-2 rounded-xl bg-slate-900/40 border border-slate-800">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Time In (Cutoff 8:00 AM)</span>
                            <span class="font-mono font-black text-white mt-0.5 block">
                                <?php echo $isTimedIn ? date('h:i A', strtotime($todayRecord['time_in'])) : '--:--'; ?>
                            </span>
                        </div>
                        <div class="p-2 rounded-xl bg-slate-900/40 border border-slate-800">
                            <span class="text-[10px] text-slate-400 uppercase font-bold block">Time Out (Regular 5:00 PM)</span>
                            <span class="font-mono font-black text-white mt-0.5 block">
                                <?php echo $isTimedOut ? date('h:i A', strtotime($todayRecord['time_out'])) : '--:--'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. MONTHLY SUMMARY KPI METRICS                 -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- KPI 1: Days Present -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-600 block">Duty Days Logged</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $monthDaysPresent; ?></span>
                <span class="text-[11px] text-slate-700 font-medium">For <?php echo date('F Y', strtotime("{$selectedYear}-{$selectedMonth}-01")); ?></span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- KPI 2: Total Hours & Credited OT -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-600 block">Total Shift Hours</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo number_format($monthTotalHours, 1); ?> hrs</span>
                <span class="text-[11px] text-amber-700 font-bold"><?php echo $monthTotalOT; ?> hrs OT Credited (Past 5:00 PM)</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- KPI 3: On-Time Check-Ins (< 8:01 AM) -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-600 block">On-Time (< 8:01 AM)</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $monthOnTime; ?></span>
                <span class="text-[11px] text-emerald-700 font-bold"><?php echo $punctualityRate; ?>% Punctuality rate</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </div>
        </div>

        <!-- KPI 4: Late Arrivals (8:01 AM onwards) -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-600 block">Late (8:01 AM+)</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $monthLate; ?></span>
                <span class="text-[11px] text-amber-700 font-bold"><?php echo ($monthLate > 0) ? '8:01 AM cutoff applied' : 'Zero Late check-ins'; ?></span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 border border-amber-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3. ATTENDANCE HISTORY LOG TABLE                -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        
        <!-- Table Header & Controls -->
        <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-black text-slate-900 tracking-tight flex items-center gap-2">
                    <svg class="w-5 h-5 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>My Attendance History</span>
                </h2>
                <p class="text-xs text-slate-500 font-medium mt-0.5">
                    Audit of time cards, department tasks, and photo verifications.
                </p>
            </div>

            <!-- Month, Year & Department Filters Form -->
            <form method="GET" action="attendance.php" class="flex flex-wrap items-center gap-2.5">
                <div class="relative">
                    <select name="work_type" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700 hover:border-slate-300 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <option value="">All Departments</option>
                        <?php foreach($allDeptRows as $deptRowName): ?>
                            <option value="<?php echo htmlspecialchars($deptRowName); ?>" <?php echo ($selectedWorkFilter === $deptRowName) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($deptRowName); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="relative">
                    <select name="month" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700 hover:border-slate-300 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <?php 
                        for ($m = 1; $m <= 12; $m++): 
                            $mStr = str_pad($m, 2, '0', STR_PAD_LEFT);
                            $monthName = date('F', mktime(0, 0, 0, $m, 10));
                        ?>
                            <option value="<?php echo $mStr; ?>" <?php echo ($selectedMonth === $mStr) ? 'selected' : ''; ?>>
                                <?php echo $monthName; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="relative">
                    <select name="year" class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700 hover:border-slate-300 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <?php 
                        for ($y = (int)$currentYear - 2; $y <= (int)$currentYear + 1; $y++): ?>
                            <option value="<?php echo $y; ?>" <?php echo ($selectedYear == $y) ? 'selected' : ''; ?>>
                                <?php echo $y; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-all shadow-xs">
                    Filter
                </button>

                <?php if ($selectedMonth !== $currentMonth || $selectedYear !== (int)$currentYear || !empty($selectedWorkFilter)): ?>
                    <a href="attendance.php" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all">
                        Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Table View -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-700 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Date</th>
                        <th class="py-3.5 px-4">Department</th>
                        <th class="py-3.5 px-4">Verification Photo</th>
                        <th class="py-3.5 px-4">Time In</th>
                        <th class="py-3.5 px-4">Time Out (Reg. 5:00 PM)</th>
                        <th class="py-3.5 px-4">Duration & OT</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4">Notes / Location</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($attendanceLogs)): ?>
                        <tr>
                            <td colspan="8" class="py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <span class="font-bold text-slate-600 block">No attendance logs found for this period</span>
                                <span class="text-[11px] text-slate-400">Clock in daily using the photo verification button above.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($attendanceLogs as $log): 
                            $dateTs = strtotime($log['attendance_date']);
                            $isTodayRow = ($log['attendance_date'] === $today);
                            $rowWorkType = $log['work_type'] ?? 'Solar';
                            $inPhoto = !empty($log['time_in_photo']) ? ('../' . htmlspecialchars($log['time_in_photo'])) : '';
                            $otHours = (int)($log['overtime_hours'] ?? 0);
                            $isRowLate = (!empty($log['time_in']) && $log['time_in'] >= '08:01:00');

                            // 8:01 AM onwards strictly counts as late
                            $st = $log['status'] ?? 'Present';
                            if ($isRowLate) {
                                $st = 'Late';
                                $badgeClass = 'bg-amber-50 text-amber-700 border-amber-200';
                            } elseif ($st === 'Half Day') {
                                $badgeClass = 'bg-indigo-50 text-indigo-700 border-indigo-200';
                            } elseif ($st === 'Overtime' || $otHours >= 1) {
                                $badgeClass = 'bg-purple-50 text-purple-700 border-purple-200';
                            } else {
                                $st = 'Present';
                                $badgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                            }
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors <?php echo $isTodayRow ? 'bg-emerald-50/20' : ''; ?>">
                            <!-- Date -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-bold text-slate-900"><?php echo date('M d, Y', $dateTs); ?></div>
                                <span class="text-[10px] text-slate-600 uppercase font-semibold">
                                    <?php echo date('l', $dateTs); ?>
                                    <?php if ($isTodayRow): ?>
                                        <span class="ml-1 text-[9px] font-black text-emerald-600 bg-emerald-100 px-1.5 py-0.2 rounded">Today</span>
                                    <?php endif; ?>
                                </span>
                            </td>

                            <!-- Department -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php 
                                    $rowDept = !empty($log['department_name']) ? $log['department_name'] : $rowWorkType;
                                    $deptVisuals = getDepartmentVisuals($rowDept);
                                ?>
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[10px] font-black border <?php echo $deptVisuals['badge_color']; ?>">
                                    <span><?php echo $deptVisuals['icon']; ?></span>
                                    <span><?php echo htmlspecialchars($rowDept); ?></span>
                                </span>
                            </td>

                            <!-- Photo -->
                            <td class="py-3.5 px-4">
                                <?php if (!empty($inPhoto)): ?>
                                    <div class="relative group w-11 h-11 rounded-xl overflow-hidden bg-slate-900 shrink-0 cursor-pointer border border-slate-200 shadow-xs" onclick="openPhotoViewer('<?php echo $inPhoto; ?>', 'Selfie Verification - <?php echo date('M d, Y h:i A', strtotime($log['attendance_date'] . ' ' . $log['time_in'])); ?>', '<?php echo htmlspecialchars($fullName); ?>', '<?php echo htmlspecialchars($st); ?> (<?php echo htmlspecialchars($rowDept); ?>)')">
                                        <img src="<?php echo $inPhoto; ?>" alt="Verification" class="w-full h-full object-cover group-hover:scale-110 transition-transform">
                                        <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="text-[10px] text-slate-600 italic">No photo</span>
                                <?php endif; ?>
                            </td>

                            <!-- Time In -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if (!empty($log['time_in'])): 
                                    $inTimeStr = date('h:i A', strtotime($log['time_in']));
                                    $isLateTime = ($log['time_in'] >= '08:01:00');
                                ?>
                                    <div class="font-mono font-bold <?php echo $isLateTime ? 'text-amber-700' : 'text-slate-800'; ?>">
                                        <?php echo $inTimeStr; ?>
                                    </div>
                                    <span class="text-[10px] <?php echo $isLateTime ? 'text-amber-600 font-bold' : 'text-slate-600'; ?>">
                                        <?php echo $isLateTime ? 'Late (8:01 AM+)' : 'On-time arrival'; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-600 font-mono">--:--</span>
                                <?php endif; ?>
                            </td>

                            <!-- Time Out -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if (!empty($log['time_out'])): 
                                    $isEarlyOut = ($log['time_out'] < '17:00:00');
                                ?>
                                    <div class="font-mono font-bold text-slate-800"><?php echo date('h:i A', strtotime($log['time_out'])); ?></div>
                                    <span class="text-[10px] <?php echo $isEarlyOut ? 'text-amber-600 font-bold' : 'text-slate-500'; ?>">
                                        <?php echo $isEarlyOut ? 'Left before 5:00 PM' : 'Shift ended'; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-400 font-mono">--:--</span>
                                <?php endif; ?>
                            </td>

                            <!-- Duration & OT -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if ((float)($log['total_hours'] ?? 0) > 0): ?>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-slate-900 bg-slate-100 px-2.5 py-1 rounded-lg">
                                            <?php echo number_format((float)$log['total_hours'], 2); ?> hrs
                                        </span>
                                        <?php if ($otHours > 0): ?>
                                            <span class="font-mono text-[10px] font-black text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md" title="Overtime credited per completed hour">
                                                +<?php echo $otHours; ?>h OT
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-slate-600">-</span>
                                <?php endif; ?>
                            </td>

                            <!-- Status -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black border <?php echo $badgeClass; ?>">
                                    <?php echo htmlspecialchars($st); ?>
                                </span>
                            </td>

                            <!-- Notes -->
                            <td class="py-3.5 px-4 text-slate-600 max-w-xs truncate">
                                <?php echo !empty($log['time_in_notes']) ? htmlspecialchars($log['time_in_notes']) : '<span class="text-slate-300">-</span>'; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

</div>

<!-- ============================================== -->
<!-- 4. LIVE CAMERA TIME-IN MODAL (SOLAR / CONST)   -->
<!-- ============================================== -->
<div id="cameraModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/80 backdrop-blur-md p-3 sm:p-4 md:p-6 overflow-hidden" onclick="if(event.target===this) closeCameraModal()">
    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-100" id="cameraModalContent" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="bg-gradient-to-r from-[#00c853] to-[#0091ea] px-6 py-4 flex items-center justify-between text-white shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </span>
                <div>
                    <h3 class="font-black text-sm text-white leading-none">Photo Verification Clock-In</h3>
                    <span class="text-[10px] text-emerald-100 font-bold">Philippine Standard Time &bull; Cutoff 8:00 AM</span>
                </div>
            </div>
            <button type="button" onclick="closeCameraModal()" class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Modal Body -->
        <div class="p-6 space-y-4 flex-1 min-h-0 overflow-y-auto custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            
            <!-- DEPARTMENT TIME-IN SELECTION -->
            <div class="space-y-3">
                
                <?php if (count($userAssignedDepartments) <= 1): ?>
                    <!-- Single Assigned Department Display -->
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90 flex items-center justify-between gap-2.5">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-9 h-9 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-base shrink-0 shadow-xs">
                                <?php echo $primaryDept['icon']; ?>
                            </span>
                            <div class="min-w-0">
                                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block leading-none">Clocking In Under Department</span>
                                <span class="text-sm font-black text-slate-800 truncate block mt-0.5" id="userDeptTitleDisplay">
                                    <?php echo htmlspecialchars($primaryDept['name']); ?>
                                </span>
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black border <?php echo $primaryDept['badge_color']; ?> shrink-0">
                            Assigned Unit
                        </span>
                    </div>
                <?php else: ?>
                    <!-- Multiple Assigned Departments Selection -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-[11px] font-black uppercase tracking-wider text-slate-700">
                                Choose Department To Time In As <span class="text-rose-500">*</span>
                            </label>
                            <span class="text-[10px] text-slate-400 font-semibold"><?php echo count($userAssignedDepartments); ?> Departments Assigned</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" id="deptSelectorContainer">
                            <?php foreach ($userAssignedDepartments as $idx => $d): ?>
                                <button type="button" 
                                        onclick="selectDepartment(<?php echo $idx; ?>)" 
                                        id="deptCard_<?php echo $idx; ?>" 
                                        class="dept-choice-card text-left p-3 rounded-xl border transition-all flex items-center justify-between gap-2 cursor-pointer <?php echo $idx === 0 ? 'bg-emerald-50/70 border-emerald-500 ring-2 ring-emerald-500/20 text-slate-900 shadow-xs' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300'; ?>">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="w-8 h-8 rounded-lg bg-white border border-slate-200 flex items-center justify-center text-sm shrink-0 shadow-2xs">
                                            <?php echo $d['icon']; ?>
                                        </span>
                                        <div class="min-w-0">
                                            <span class="text-xs font-black block truncate text-slate-900"><?php echo htmlspecialchars($d['name']); ?></span>
                                            <span class="text-[10px] text-slate-400 font-medium block truncate">Click to select</span>
                                        </div>
                                    </div>
                                    <span class="dept-check-icon w-5 h-5 rounded-full flex items-center justify-center text-xs shrink-0 <?php echo $idx === 0 ? 'bg-emerald-600 text-white font-bold' : 'hidden'; ?>">
                                        ✓
                                    </span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

            </div>

            <!-- Viewfinder Area -->
            <div class="relative w-full aspect-4/3 rounded-2xl bg-slate-900 overflow-hidden shadow-inner border border-slate-700 flex items-center justify-center">
                <!-- Video Stream -->
                <video id="webcamVideo" autoplay playsinline muted class="w-full h-full object-cover transform -scale-x-100"></video>
                <!-- Canvas Snapshot Display -->
                <canvas id="photoCanvas" class="w-full h-full object-cover hidden transform -scale-x-100"></canvas>

                <!-- Face Framing Guide Overlay -->
                <div id="faceGuide" class="absolute inset-0 pointer-events-none flex items-center justify-center">
                    <div class="w-48 h-60 rounded-full border-2 border-dashed border-white/60 shadow-[0_0_15px_rgba(255,255,255,0.3)] flex items-center justify-center">
                        <span class="text-[10px] font-black uppercase tracking-wider text-white/70 bg-black/40 px-2 py-0.5 rounded backdrop-blur-xs">
                            Center Face Here
                        </span>
                    </div>
                </div>

                <!-- Live Timestamp Watermark (Philippine Standard Time) -->
                <div class="absolute bottom-2.5 left-2.5 right-2.5 px-3 py-1.5 rounded-xl bg-black/60 backdrop-blur-md text-white text-[10px] font-mono flex items-center justify-between pointer-events-none">
                    <span id="watermarkUser"><?php echo htmlspecialchars($fullName); ?></span>
                    <span id="watermarkTime">--:--:-- PST</span>
                </div>

                <!-- Flash Effect Element -->
                <div id="cameraFlash" class="absolute inset-0 bg-white opacity-0 pointer-events-none transition-opacity duration-150"></div>

                <!-- Camera Error / Permission Notice Placeholder -->
                <div id="cameraErrorBox" class="absolute inset-0 bg-slate-900/95 flex-col items-center justify-center p-6 text-center text-white hidden">
                    <div class="w-12 h-12 rounded-full bg-rose-500/20 text-rose-400 flex items-center justify-center mb-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <span class="font-bold text-sm block" id="cameraErrorTitle">Camera Access Needed</span>
                    <p class="text-xs text-slate-400 mt-1" id="cameraErrorMessage">Please allow camera permissions in your browser or use the file upload option below.</p>
                </div>
            </div>

            <!-- Shutter & Controls -->
            <div class="flex items-center justify-center gap-3 pt-1">
                <!-- State 1: Live Stream (Take Snapshot) -->
                <button type="button" id="snapPhotoBtn" onclick="snapPhoto()" class="px-6 py-3 rounded-2xl bg-slate-900 hover:bg-slate-800 text-white font-extrabold text-xs flex items-center gap-2 shadow-lg transition-transform active:scale-95">
                    <span class="w-3.5 h-3.5 rounded-full bg-rose-500 animate-pulse"></span>
                    <span>Capture Snapshot</span>
                </button>

                <!-- State 2: Preview Snapped (Retake / Submit) -->
                <button type="button" id="retakePhotoBtn" onclick="retakePhoto()" class="hidden px-4 py-2.5 rounded-2xl bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-xs transition-colors">
                    Retake
                </button>

                <button type="button" id="submitTimeInBtn" onclick="submitTimeIn()" class="hidden px-6 py-3 rounded-2xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:brightness-110 text-white font-black text-xs shadow-lg shadow-emerald-500/20 flex items-center gap-2 transition-all transform active:scale-95">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <span id="submitBtnText">Confirm & Clock In</span>
                </button>
            </div>

            <!-- Optional Notes & Fallback Options -->
            <div class="pt-2 border-t border-slate-100 space-y-3">
                
                <div>
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-1">
                        Dispatch Notes / Site Assignment (Optional)
                    </label>
                    <input type="text" id="timeInNotes" placeholder="e.g. San Jose Solar Roof Array / Building A Frame" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>

                <!-- GPS Coordinates Tagging Indicator -->
                <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                    <div class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span id="gpsStatusText" class="font-bold text-slate-600 text-[11px]">GPS Site Tag: Acquiring...</span>
                    </div>
                    <button type="button" onclick="acquireGps()" class="text-[10px] font-bold text-[#0091ea] hover:underline">
                        Refresh GPS
                    </button>
                </div>

                <!-- Fallback Mobile File Input -->
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 space-y-2">
                    <span class="font-bold text-slate-700 block">Camera not loading?</span>
                    <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-bold text-xs cursor-pointer shadow-xs transition-colors">
                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span>Choose Photo or Native Camera</span>
                        <input type="file" id="fallbackPhotoInput" accept="image/*" capture="user" class="hidden" onchange="handleFallbackPhoto(this)">
                    </label>
                    <span id="fallbackPhotoName" class="text-[10px] text-emerald-600 font-bold block truncate"></span>
                </div>

            </div>

        </div>

    </div>
</div>

<!-- ============================================== -->
<!-- 5. FULL-SIZE PHOTO VIEWER MODAL                -->
<!-- ============================================== -->
<div id="photoViewerModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/85 backdrop-blur-md p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-800">
        <div class="relative bg-black flex items-center justify-center max-h-[70vh] overflow-hidden">
            <img id="viewerModalImg" src="" alt="Photo" class="w-full h-auto max-h-[70vh] object-contain">
            <button type="button" onclick="closePhotoViewer()" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-black/60 hover:bg-black/90 text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-5 bg-white">
            <div class="flex items-center justify-between">
                <div>
                    <h4 id="viewerModalTitle" class="font-black text-slate-900 text-sm">Selfie Verification</h4>
                    <p id="viewerModalSubtitle" class="text-xs text-slate-500 font-medium mt-0.5">-</p>
                </div>
                <span id="viewerModalBadge" class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-700 border border-emerald-200">Verified</span>
            </div>
            <div class="mt-4 text-right">
                <button type="button" onclick="closePhotoViewer()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-colors">
                    Close Viewer
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- JAVASCRIPT LOGIC & WEBCAM STREAM CONTROLLER    -->
<!-- ============================================== -->
<script>
const userAssignedDepartments = <?php echo json_encode($userAssignedDepartments); ?>;
let currentDeptIndex = 0;
let currentDept = userAssignedDepartments[0] || null;

let webcamStream = null;
let capturedBase64 = null;
let currentLat = null;
let currentLng = null;

function selectDepartment(idx) {
    if (idx < 0 || idx >= userAssignedDepartments.length) return;
    currentDeptIndex = idx;
    currentDept = userAssignedDepartments[idx];

    // Update active department card styles (when multiple departments assigned)
    userAssignedDepartments.forEach((_, i) => {
        const card = document.getElementById(`deptCard_${i}`);
        if (!card) return;
        const checkIcon = card.querySelector('.dept-check-icon');
        if (i === idx) {
            card.className = 'dept-choice-card text-left p-3 rounded-xl border transition-all flex items-center justify-between gap-2 cursor-pointer bg-emerald-50/70 border-emerald-500 ring-2 ring-emerald-500/20 text-slate-900 shadow-xs';
            if (checkIcon) checkIcon.classList.remove('hidden');
        } else {
            card.className = 'dept-choice-card text-left p-3 rounded-xl border transition-all flex items-center justify-between gap-2 cursor-pointer bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300';
            if (checkIcon) checkIcon.classList.add('hidden');
        }
    });

    const submitBtnSpan = document.getElementById('submitBtnText');
    if (submitBtnSpan && currentDept) {
        submitBtnSpan.textContent = `Confirm & Clock In as ${currentDept.name}`;
    }
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

// Modern Alert & Confirmation Helpers (AnaneAlert / Sonner style)
function modernNotify(type, title, message) {
    if (typeof AnaneAlert !== 'undefined' && typeof AnaneAlert[type] === 'function') {
        return AnaneAlert[type](title, message);
    } else if (typeof Toast !== 'undefined') {
        return Toast.fire({ icon: type, title: `${title}: ${message}` });
    } else if (typeof Swal !== 'undefined') {
        return Swal.fire({ icon: type, title: title, text: message });
    }
}

async function modernConfirm(title, message, isDanger = false) {
    if (typeof AnaneAlert !== 'undefined' && typeof AnaneAlert.confirm === 'function') {
        const res = await AnaneAlert.confirm({
            title: title,
            text: message,
            icon: isDanger ? 'warning' : 'question',
            isDestructive: isDanger,
            confirmButtonText: isDanger ? 'Yes, Clock Out' : 'Confirm',
            cancelButtonText: 'Cancel',
            confirmButtonColor: isDanger ? '#e11d48' : '#0091ea'
        });
        return res && res.isConfirmed;
    } else if (typeof Swal !== 'undefined') {
        const res = await Swal.fire({
            title: title,
            text: message,
            icon: isDanger ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonColor: isDanger ? '#e11d48' : '#0091ea',
            confirmButtonText: isDanger ? 'Yes, Clock Out' : 'Confirm'
        });
        return res && res.isConfirmed;
    }
    return true;
}


// ========================================================
// 1. LIVE DIGITAL CLOCK (STRICT PHILIPPINE STANDARD TIME)
// ========================================================
function updateLiveClock() {
    const now = new Date();
    
    // Explicitly format in Philippine Standard Time (Asia/Manila UTC+8)
    const formatter = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Manila',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true
    });
    const parts = formatter.formatToParts(now);

    let hh = '12', mm = '00', ss = '00', ap = 'AM';
    for (const p of parts) {
        if (p.type === 'hour') hh = p.value;
        if (p.type === 'minute') mm = p.value;
        if (p.type === 'second') ss = p.value;
        if (p.type === 'dayPeriod') ap = p.value.toUpperCase();
    }

    const hEl = document.getElementById('liveClockHours');
    const sEl = document.getElementById('liveClockSeconds');
    const apEl = document.getElementById('liveClockAmpm');
    const wmEl = document.getElementById('watermarkTime');

    if (hEl) hEl.textContent = `${hh}:${mm}`;
    if (sEl) sEl.textContent = `:${ss}`;
    if (apEl) apEl.textContent = ap;
    if (wmEl) wmEl.textContent = `${hh}:${mm}:${ss} ${ap} (PST)`;
}
setInterval(updateLiveClock, 1000);
updateLiveClock();

// Duty Elapsed Timer (Ticks if Timed In)
const elapsedEl = document.getElementById('elapsedTimerText');
if (elapsedEl && elapsedEl.dataset.inTime) {
    const inTimeDate = new Date(elapsedEl.dataset.inTime.replace(' ', 'T'));
    setInterval(() => {
        const now = new Date();
        const diffMs = Math.max(0, now - inTimeDate);
        const totalSec = Math.floor(diffMs / 1000);
        const h = String(Math.floor(totalSec / 3600)).padStart(2, '0');
        const m = String(Math.floor((totalSec % 3600) / 60)).padStart(2, '0');
        const s = String(totalSec % 60).padStart(2, '0');
        elapsedEl.textContent = `${h}h ${m}m ${s}s`;
    }, 1000);
}

// ==============================================
// 2. WEBCAM & CAMERA MODAL CONTROLLER
// ==============================================
async function openCameraModal() {
    const modal = document.getElementById('cameraModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    
    // Reset view
    retakePhoto();
    acquireGps();
    selectDepartment(currentDeptIndex);

    const video = document.getElementById('webcamVideo');
    const errorBox = document.getElementById('cameraErrorBox');
    errorBox.classList.add('hidden');
    errorBox.classList.remove('flex');

    const constraints = {
        audio: false,
        video: {
            facingMode: 'user',
            width: { ideal: 640 },
            height: { ideal: 480 }
        }
    };

    try {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            throw new Error("Your browser does not support webcam streaming. Please use the photo upload option below.");
        }
        webcamStream = await navigator.mediaDevices.getUserMedia(constraints);
        video.srcObject = webcamStream;
        video.play();
    } catch (err) {
        console.warn("Camera stream error:", err);
        errorBox.classList.remove('hidden');
        errorBox.classList.add('flex');
        document.getElementById('cameraErrorTitle').textContent = "Camera Unavailable";
        document.getElementById('cameraErrorMessage').textContent = err.message || "Please check camera permissions or use the photo upload option below.";
    }
}

function closeCameraModal() {
    const modal = document.getElementById('cameraModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');

    // Stop webcam hardware stream
    if (webcamStream) {
        webcamStream.getTracks().forEach(track => track.stop());
        webcamStream = null;
    }
}

function snapPhoto() {
    const video = document.getElementById('webcamVideo');
    const canvas = document.getElementById('photoCanvas');
    const flash = document.getElementById('cameraFlash');
    const faceGuide = document.getElementById('faceGuide');

    if (!webcamStream || video.videoWidth === 0) {
        modernNotify('warning', 'Camera Not Ready', 'Please wait for the live webcam video stream to initialize.');
        return;
    }

    // Trigger visual flash animation
    flash.classList.remove('opacity-0');
    flash.classList.add('opacity-100');
    setTimeout(() => {
        flash.classList.remove('opacity-100');
        flash.classList.add('opacity-0');
    }, 120);

    // Draw video frame to canvas
    canvas.width = video.videoWidth || 640;
    canvas.height = video.videoHeight || 480;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

    capturedBase64 = canvas.toDataURL('image/jpeg', 0.88);

    // Swap displays
    video.classList.add('hidden');
    canvas.classList.remove('hidden');
    faceGuide.classList.add('hidden');

    document.getElementById('snapPhotoBtn').classList.add('hidden');
    document.getElementById('retakePhotoBtn').classList.remove('hidden');
    document.getElementById('submitTimeInBtn').classList.remove('hidden');
}

function retakePhoto() {
    capturedBase64 = null;
    const video = document.getElementById('webcamVideo');
    const canvas = document.getElementById('photoCanvas');
    const faceGuide = document.getElementById('faceGuide');

    video.classList.remove('hidden');
    canvas.classList.add('hidden');
    faceGuide.classList.remove('hidden');

    document.getElementById('snapPhotoBtn').classList.remove('hidden');
    document.getElementById('retakePhotoBtn').classList.add('hidden');
    document.getElementById('submitTimeInBtn').classList.add('hidden');
}

// Fallback mobile file handler
function handleFallbackPhoto(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        document.getElementById('fallbackPhotoName').textContent = `Selected: ${file.name}`;
        
        const reader = new FileReader();
        reader.onload = function(e) {
            capturedBase64 = e.target.result;
            
            // Draw on canvas for preview
            const canvas = document.getElementById('photoCanvas');
            const video = document.getElementById('webcamVideo');
            const faceGuide = document.getElementById('faceGuide');
            const img = new Image();
            img.onload = function() {
                canvas.width = img.width;
                canvas.height = img.height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0);

                video.classList.add('hidden');
                canvas.classList.remove('hidden');
                faceGuide.classList.add('hidden');

                document.getElementById('snapPhotoBtn').classList.add('hidden');
                document.getElementById('retakePhotoBtn').classList.remove('hidden');
                document.getElementById('submitTimeInBtn').classList.remove('hidden');
            };
            img.src = capturedBase64;
        };
        reader.readAsDataURL(file);
    }
}

// GPS Acquisition
function acquireGps() {
    const textEl = document.getElementById('gpsStatusText');
    if (!navigator.geolocation) {
        if (textEl) textEl.textContent = 'GPS Site Tag: Not supported by device';
        return;
    }
    if (textEl) textEl.textContent = 'GPS Site Tag: Locating...';

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            currentLat = pos.coords.latitude.toFixed(6);
            currentLng = pos.coords.longitude.toFixed(6);
            if (textEl) textEl.textContent = `GPS Site Tag: ${currentLat}, ${currentLng} (Locked)`;
        },
        (err) => {
            if (textEl) textEl.textContent = 'GPS Site Tag: Location not allowed';
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
}

// ==============================================
// 3. SUBMIT TIME IN (API CALL)
// ==============================================
async function submitTimeIn() {
    if (!capturedBase64) {
        modernNotify('warning', 'Photo Verification Required', 'Please capture or select your verification selfie photo before clocking in.');
        return;
    }

    const submitBtn = document.getElementById('submitTimeInBtn');
    submitBtn.disabled = true;
    submitBtn.innerHTML = `<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> Verifying...`;

    const notes = document.getElementById('timeInNotes')?.value || '';
    const deptName = currentDept ? currentDept.name : (userAssignedDepartments[0]?.name || 'Field Operations');

    const formData = new FormData();
    formData.append('action', 'time_in');
    formData.append('work_type', deptName);
    formData.append('time_in_role', '');
    formData.append('department_name', deptName);
    formData.append('photo_data', capturedBase64);
    formData.append('notes', notes);
    if (currentLat) formData.append('latitude', currentLat);
    if (currentLng) formData.append('longitude', currentLng);

    try {
        const resp = await fetch('api/attendance_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await resp.json();

        if (result.success) {
            closeCameraModal();
            modernNotify('success', 'Clock-In Verified!', result.message);
            setTimeout(() => {
                window.location.reload();
            }, 1300);
        } else {
            modernNotify('error', 'Clock-In Failed', result.message || 'Unable to record clock-in.');
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg><span id="submitBtnText">Confirm & Clock In as ${escapeHtml(deptName)}</span>`;
        }
    } catch (err) {
        console.error("Time-in submission error:", err);
        modernNotify('error', 'Connection Error', 'Server communication error. Please check your connection and try again.');
        submitBtn.disabled = false;
        submitBtn.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg><span id="submitBtnText">Confirm & Clock In as ${escapeHtml(deptName)}</span>`;
    }
}

// ==============================================
// 4. CLOCK OUT ACTION
// ==============================================
async function confirmTimeOut() {
    const now = new Date();
    // Get current PST time
    const timeFormatter = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Manila',
        hour: 'numeric',
        minute: 'numeric',
        hour12: true
    });
    const currentTimeStr = timeFormatter.format(now);

    // Compute hour in Philippine Time
    const manilaTime = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Manila' }));
    const curHour = manilaTime.getHours();

    let confirmText = `You are clocking out at ${currentTimeStr}. `;
    if (curHour < 17) {
        confirmText += `Regular dismissal is 5:00 PM. Clocking out now is before regular dismissal. Overtime starts strictly after 5:00 PM per full hour. Proceed?`;
    } else if (curHour === 17) {
        confirmText += `Regular shift ended at 5:00 PM. Overtime only counts per full completed hour (at or after 6:00 PM for 1 hr OT). Proceed with clock-out?`;
    } else {
        const fullOtHours = curHour - 17;
        confirmText += `${fullOtHours} full hour${fullOtHours > 1 ? 's' : ''} of Overtime past 5:00 PM will be credited. Proceed with clock-out?`;
    }

    const confirmed = await modernConfirm(
        'Clock Out for Today?',
        confirmText,
        curHour < 17
    );
    if (!confirmed) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'time_out');

    try {
        const resp = await fetch('api/attendance_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await resp.json();

        if (result.success) {
            modernNotify('success', 'Shift Completed', result.message);
            setTimeout(() => {
                window.location.reload();
            }, 1300);
        } else {
            modernNotify('error', 'Clock-Out Failed', result.message || 'Could not complete clock-out.');
        }
    } catch (err) {
        console.error("Time-out error:", err);
        modernNotify('error', 'Server Error', 'An unexpected error occurred while clocking out.');
    }
}

// ==============================================
// 5. PHOTO VIEWER MODAL
// ==============================================
function openPhotoViewer(imgSrc, title, subtitle, status) {
    const modal = document.getElementById('photoViewerModal');
    document.getElementById('viewerModalImg').src = imgSrc;
    document.getElementById('viewerModalTitle').textContent = title || 'Selfie Verification';
    document.getElementById('viewerModalSubtitle').textContent = subtitle || 'Crew Member';
    document.getElementById('viewerModalBadge').textContent = status || 'Verified';

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closePhotoViewer() {
    const modal = document.getElementById('photoViewerModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

// Close modals on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeCameraModal();
        closePhotoViewer();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
