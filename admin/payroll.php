<?php
// admin/payroll.php
// Enterprise Weekly Payroll Hub: Unified Generation Engine & Approved Disbursals Portal
// Dual Daily Wage Rate Management (Solar vs Construction) with 100% Net Earnings (Zero Deductions)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); 
    exit;
}

$isAdmin = (isset($_SESSION['role']) && strtolower(trim($_SESSION['role'])) === 'admin');
if (!$isAdmin) {
    header("Location: ../staff/payroll.php");
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

// Ensure self-healing schema is updated
ensureSolarWorkflowSchema($conn);

$pageTitle = 'Weekly Payroll & Disbursals - Ananeo Hub';

// -------------------------------------------------------------------------
// 1. WEEKLY FILTERING & DATE PRESETS
// -------------------------------------------------------------------------
$today = date('Y-m-d');
$tsToday = strtotime($today);
$dayOfWeek = (int)date('N', $tsToday); // 1 (Mon) - 7 (Sun)
$monThisWeek = date('Y-m-d', strtotime('-' . ($dayOfWeek - 1) . ' days', $tsToday));
$sunThisWeek = date('Y-m-d', strtotime('+' . (7 - $dayOfWeek) . ' days', $tsToday));

$monLastWeek = date('Y-m-d', strtotime('-7 days', strtotime($monThisWeek)));
$sunLastWeek = date('Y-m-d', strtotime('-7 days', strtotime($sunThisWeek)));

$filterTab    = trim($_GET['tab'] ?? '');
if (empty($filterTab)) {
    $filterTab = 'generation';
}

$filterStart  = trim($_GET['start_date'] ?? '');
$filterEnd    = trim($_GET['end_date'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterDept   = trim($_GET['department'] ?? '');
$filterMethod = trim($_GET['method'] ?? '');
$searchQuery  = trim($_GET['q'] ?? '');

// -------------------------------------------------------------------------
// 2. FETCH ACTIVE STAFF LIST (FOR SELECTION & RATES)
// -------------------------------------------------------------------------
$staffList = [];
$sRes = $conn->query("
    SELECT u.id, u.username, u.first_name, u.last_name, u.position, 
           COALESCE(u.solar_daily_rate, 650.00) AS solar_daily_rate,
           COALESCE(u.construction_daily_rate, 750.00) AS construction_daily_rate,
           u.payment_method, u.bank_name, u.bank_account_no, 
           d.name AS dept_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.status = 'active' AND u.role != 'admin'
    ORDER BY u.first_name ASC, u.last_name ASC
");
if ($sRes) {
    while ($row = $sRes->fetch_assoc()) {
        $staffList[] = $row;
    }
}

// -------------------------------------------------------------------------
// 3. FETCH ALL PAYSLIPS FOR THIS SYSTEM
// -------------------------------------------------------------------------
$sql = "
    SELECT p.*, 
           u.username, u.first_name, u.middle_name, u.last_name, u.email, u.phone_number,
           u.position AS user_position, u.role AS user_role,
           u.solar_daily_rate AS profile_solar_rate,
           u.construction_daily_rate AS profile_const_rate,
           d.name AS dept_name
    FROM employee_payslips p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE 1=1
";

$params = [];
$types = "";

if (!empty($filterStart) && !empty($filterEnd)) {
    $sql .= " AND p.payroll_period_start >= ? AND p.payroll_period_end <= ?";
    $params[] = $filterStart;
    $params[] = $filterEnd;
    $types .= "ss";
}

if (!empty($filterStatus) && $filterStatus !== 'all') {
    $sql .= " AND p.status = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

if (!empty($filterMethod)) {
    $sql .= " AND p.payment_method = ?";
    $params[] = $filterMethod;
    $types .= "s";
}

if (!empty($filterDept)) {
    $sql .= " AND (d.name = ? OR u.department = ?)";
    $params[] = $filterDept;
    $params[] = $filterDept;
    $types .= "ss";
}

if (!empty($searchQuery)) {
    $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ? OR p.payslip_number LIKE ? OR p.account_number LIKE ?)";
    $sw = "%{$searchQuery}%";
    $params[] = $sw;
    $params[] = $sw;
    $params[] = $sw;
    $params[] = $sw;
    $params[] = $sw;
    $types .= "sssss";
}

$sql .= " ORDER BY p.payroll_period_end DESC, p.id DESC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $allPayslips = [];
    while ($r = $res->fetch_assoc()) {
        $allPayslips[] = $r;
    }
    $stmt->close();
} else {
    $allPayslips = [];
}

// -------------------------------------------------------------------------
// 4. CATEGORIZE PAYSLIPS & COMPUTE EXECUTIVE METRICS
// -------------------------------------------------------------------------
$draftPayslips     = [];
$approvedPayslips  = [];
$paidPayslips      = [];
$disbursalPayslips = [];

$totalNetPayroll     = 0.0;
$totalDraftPayroll   = 0.0;
$totalApprovedPayroll= 0.0;
$totalPaidPayroll    = 0.0;

$totalSolarDays      = 0.0;
$totalConstDays      = 0.0;
$totalOvertimePay    = 0.0;

$channelTotals = [
    'Bank Transfer' => ['count' => 0, 'total' => 0.0],
    'GCash'         => ['count' => 0, 'total' => 0.0],
    'Cash'          => ['count' => 0, 'total' => 0.0],
    'Check'         => ['count' => 0, 'total' => 0.0],
];
$bankBreakdown = [];
$distinctCrew = [];

foreach ($allPayslips as $p) {
    $net = (float)$p['net_pay'];
    $totalNetPayroll += $net;
    $totalSolarDays  += (float)$p['solar_days_worked'];
    $totalConstDays  += (float)$p['construction_days_worked'];
    $totalOvertimePay+= (float)$p['overtime_pay'];
    $distinctCrew[$p['user_id']] = true;

    $st = $p['status'] ?? 'Draft';
    if ($st === 'Draft') {
        $draftPayslips[] = $p;
        $totalDraftPayroll += $net;
    } elseif ($st === 'Approved') {
        $approvedPayslips[] = $p;
        $disbursalPayslips[] = $p;
        $totalApprovedPayroll += $net;
    } elseif ($st === 'Paid') {
        $paidPayslips[] = $p;
        $disbursalPayslips[] = $p;
        $totalPaidPayroll += $net;
    }

    // Payout channel accumulation (for approved and paid records)
    if ($st === 'Approved' || $st === 'Paid') {
        $method = $p['payment_method'] ?? 'Bank Transfer';
        if (!isset($channelTotals[$method])) {
            $channelTotals[$method] = ['count' => 0, 'total' => 0.0];
        }
        $channelTotals[$method]['count']++;
        $channelTotals[$method]['total'] += $net;

        $bank = !empty($p['bank_name']) ? trim($p['bank_name']) : $method;
        if (!isset($bankBreakdown[$bank])) {
            $bankBreakdown[$bank] = ['count' => 0, 'total' => 0.0];
        }
        $bankBreakdown[$bank]['count']++;
        $bankBreakdown[$bank]['total'] += $net;
    }
}

$countDraft    = count($draftPayslips);
$countApproved = count($approvedPayslips);
$countPaid     = count($paidPayslips);
$countTotal    = count($allPayslips);

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- TOP EXECUTIVE HEADER BANNER -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1.5 flex-wrap">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black bg-emerald-50 text-emerald-800 border border-emerald-200">
                    <span class="w-2 h-2 rounded-full bg-[#00c853] animate-pulse"></span>
                    <span>Unified Payroll &amp; Disbursal Hub</span>
                </span>
                <span class="text-xs text-slate-500 font-bold">&bull; 100% Net Earnings (Zero Deductions)</span>
                <span class="text-xs text-slate-400 font-medium">&bull; Solar ₱<?php echo number_format($staffList[0]['solar_daily_rate'] ?? 650, 0); ?> / Civil ₱<?php echo number_format($staffList[0]['construction_daily_rate'] ?? 750, 0); ?> Rates</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-[#00c853] to-[#0091ea] text-white flex items-center justify-center shadow-md shadow-emerald-500/20">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </div>
                <span>Weekly Payroll &amp; Disbursals</span>
            </h1>
            <p class="text-xs text-slate-500 font-medium mt-1">
                Integrated workflow: Run weekly live attendance calculations, review staged drafts, authorize batch approvals, and execute banking disbursements.
            </p>
        </div>

        <!-- Header Quick Action Controls -->
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="openDisbursalAdviceModal()" class="px-3.5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-sm active:scale-95 cursor-pointer">
                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>🏦 Bank &amp; GCash Advice</span>
            </button>
            <a href="employee_rates.php" class="px-3.5 py-2.5 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-800 text-xs font-bold transition-all flex items-center gap-1.5 border border-purple-200/80 shadow-2xs cursor-pointer">
                <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                <span>Crew Rates</span>
            </a>
            <a href="attendance.php" class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all flex items-center gap-1.5 border border-slate-200 shadow-2xs cursor-pointer">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>Attendance Logs</span>
            </a>
            <button type="button" onclick="openGeneratePayslipModal()" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b045] hover:to-[#0077c2] text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-md shadow-emerald-500/20 active:scale-95 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>+ Single Slip</span>
            </button>
        </div>
    </div>

    <!-- UNIFIED EXECUTIVE METRIC CARDS -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4">
        
        <!-- Total Net Disbursed / Paid -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between transition-all hover:shadow-md">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Completed Payouts</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block font-mono">₱<?php echo number_format($totalPaidPayroll, 2); ?></span>
                <span class="text-[11px] text-emerald-600 font-bold"><?php echo $countPaid; ?> Disbursed Payslips</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Ready for Disbursal (Approved) -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between transition-all hover:shadow-md">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-amber-600 block">Ready for Disbursal</span>
                <span class="text-2xl font-black text-amber-600 mt-1 block font-mono">₱<?php echo number_format($totalApprovedPayroll, 2); ?></span>
                <span class="text-[11px] text-amber-700 font-bold"><?php echo $countApproved; ?> Approved &bull; Pending Clearance</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 border border-amber-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Staged Drafts (Awaiting Approval) -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between transition-all hover:shadow-md">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-blue-600 block">Staged Drafts</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block font-mono">₱<?php echo number_format($totalDraftPayroll, 2); ?></span>
                <span class="text-[11px] text-blue-600 font-bold"><?php echo $countDraft; ?> Drafts Awaiting Review</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            </div>
        </div>

        <!-- Field Work Beneficiaries -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between transition-all hover:shadow-md">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Field Work Crew</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block">
                    <?php echo count($distinctCrew); ?> <span class="text-xs font-bold text-slate-400">technicians</span>
                </span>
                <span class="text-[11px] text-purple-600 font-bold">☀️ <?php echo number_format($totalSolarDays, 1); ?>d Solar &bull; 🏗️ <?php echo number_format($totalConstDays, 1); ?>d Civil</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-purple-50 text-purple-600 border border-purple-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- UNIFIED WORKSPACE STAGE CONTROLLER / SUB-TABS                         -->
    <!-- ===================================================================== -->
    <div class="bg-white rounded-3xl p-3 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-3">
        
        <!-- Tactile Pill Tabs -->
        <div class="flex items-center gap-1.5 p-1 bg-slate-100/90 rounded-2xl overflow-x-auto">
            
            <!-- Tab 1: Generation & Drafts -->
            <button type="button" onclick="switchPayrollTab('generation')" id="tabBtn_generation" class="px-4 py-2.5 rounded-xl text-xs font-black transition-all flex items-center gap-2 cursor-pointer shadow-xs whitespace-nowrap bg-white text-slate-900 border border-slate-200/60">
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span>Payroll Generation &amp; Drafts</span>
                <span id="badgeTabDrafts" class="px-2 py-0.5 rounded-full text-[10px] font-bold <?php echo $countDraft > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600'; ?>">
                    <?php echo $countDraft; ?>
                </span>
            </button>

            <!-- Tab 2: Approved Disbursals -->
            <button type="button" onclick="switchPayrollTab('disbursements')" id="tabBtn_disbursements" class="px-4 py-2.5 rounded-xl text-xs font-black transition-all flex items-center gap-2 cursor-pointer whitespace-nowrap text-slate-500 hover:text-slate-900">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Approved Disbursals</span>
                <span id="badgeTabApproved" class="px-2 py-0.5 rounded-full text-[10px] font-bold <?php echo $countApproved > 0 ? 'bg-emerald-100 text-emerald-800 animate-pulse' : 'bg-slate-200 text-slate-600'; ?>">
                    <?php echo $countApproved; ?> Ready
                </span>
            </button>

            <!-- Tab 3: History & Archive -->
            <button type="button" onclick="switchPayrollTab('history')" id="tabBtn_history" class="px-4 py-2.5 rounded-xl text-xs font-black transition-all flex items-center gap-2 cursor-pointer whitespace-nowrap text-slate-500 hover:text-slate-900">
                <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Payout Ledger &amp; History</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600">
                    <?php echo $countTotal; ?>
                </span>
            </button>

        </div>

        <!-- Right Quick Search & Filter Helpers -->
        <div class="flex items-center gap-2">
            <div class="relative flex-1 sm:w-64">
                <input type="text" id="livePayrollSearch" onkeyup="filterLiveRows(this.value)" placeholder="Search crew, payslip #..." class="w-full pl-9 pr-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-medium text-slate-800 focus:bg-white focus:ring-2 focus:ring-[#00c853]/20">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <?php if (!empty($filterStatus) || !empty($searchQuery) || !empty($filterStart) || !empty($filterEnd)): ?>
                <a href="payroll.php" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all whitespace-nowrap">
                    Clear Filters
                </a>
            <?php endif; ?>
        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 1: ⚡ PAYROLL GENERATION & ACTIVE DRAFTS                     -->
    <!-- ===================================================================== -->
    <div id="pane_generation" class="space-y-6">

        <!-- OVERHAULED PAYROLL GENERATION STUDIO (TOP ACTION CONSOLE) -->
        <div class="bg-gradient-to-br from-slate-900 via-slate-900 to-slate-800 text-white rounded-3xl p-5 sm:p-6 shadow-xl border border-slate-800 relative overflow-hidden">
            
            <!-- Subtle background accent glow -->
            <div class="absolute -right-16 -top-16 w-64 h-64 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute -left-16 -bottom-16 w-64 h-64 bg-blue-500/10 rounded-full blur-3xl pointer-events-none"></div>

            <div class="relative z-10 space-y-4">
                
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-800">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                            <span class="text-xs font-black uppercase tracking-wider text-emerald-400">Weekly Payroll Generation Engine</span>
                        </div>
                        <h2 class="text-lg sm:text-xl font-black text-white mt-1">Cross-Reference Attendance &amp; Generate Run</h2>
                        <p class="text-xs text-slate-400 mt-0.5">
                            Automatically pulls field attendance, separates Solar vs Construction days, calculates OT, and drafts 100% net earnings for active crew.
                        </p>
                    </div>

                    <!-- Fast Week Cycle Buttons -->
                    <div class="flex items-center gap-1.5 bg-slate-800/80 p-1.5 rounded-2xl border border-slate-700/80">
                        <button type="button" onclick="setStudioCutoff('this')" class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-slate-700 hover:bg-slate-600 transition-all cursor-pointer">
                            This Week
                        </button>
                        <button type="button" onclick="setStudioCutoff('last')" class="px-3 py-1.5 rounded-xl text-xs font-bold text-slate-300 hover:text-white transition-all cursor-pointer">
                            Last Week
                        </button>
                    </div>
                </div>

                <!-- Cutoff Selection & Trigger Controls Bar -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    
                    <!-- Period Start -->
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Period Start (Mon)</label>
                        <input type="date" id="studioPeriodStart" value="<?php echo $monThisWeek; ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800/90 border border-slate-700 text-white font-bold text-xs focus:ring-2 focus:ring-emerald-400/40">
                    </div>

                    <!-- Period End -->
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Period End (Sun)</label>
                        <input type="date" id="studioPeriodEnd" value="<?php echo $sunThisWeek; ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800/90 border border-slate-700 text-white font-bold text-xs focus:ring-2 focus:ring-emerald-400/40">
                    </div>

                    <!-- Disbursal Payment Date -->
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Payment / Release Date</label>
                        <input type="date" id="studioPaymentDate" value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800/90 border border-slate-700 text-white font-bold text-xs focus:ring-2 focus:ring-emerald-400/40">
                    </div>

                    <!-- Action Trigger Buttons -->
                    <div class="flex items-end gap-2">
                        <button type="button" id="btnPreviewAttendance" onclick="runLiveAttendancePreview()" class="flex-1 px-4 py-2 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b045] hover:to-[#0077c2] text-white text-xs font-black transition-all shadow-md shadow-emerald-500/20 active:scale-95 flex items-center justify-center gap-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            <span>Preview Run</span>
                        </button>
                        <button type="button" onclick="triggerFastBatchGenerate()" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white border border-slate-700 text-xs font-bold transition-all cursor-pointer" title="Direct batch generate without preview">
                            <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </button>
                    </div>

                </div>

            </div>

        </div>

        <!-- DYNAMIC PRE-RUN LIVE ATTENDANCE PREVIEW MATRIX (COLLAPSIBLE / ACCORDION) -->
        <div id="attendancePreviewContainer" class="hidden bg-white rounded-3xl border border-slate-200/90 shadow-md overflow-hidden transition-all duration-300">
            
            <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="w-3 h-3 rounded-full bg-emerald-500 animate-ping"></span>
                    <div>
                        <h3 class="text-sm font-black text-slate-900 flex items-center gap-2">
                            <span>Pre-Run Attendance &amp; Wage Verification Matrix</span>
                            <span id="previewCutoffBadge" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-700">W-Run</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 font-medium">Verify employee days worked and dual-rate earnings before generating official draft records.</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" onclick="executeBatchFromPreview(false)" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs transition-all shadow-sm active:scale-95 flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        <span id="btnCommitBatchText">Generate Selected Drafts</span>
                    </button>
                    <button type="button" onclick="executeBatchFromPreview(true)" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-black text-xs transition-all shadow-sm active:scale-95 flex items-center gap-1.5 cursor-pointer" title="Directly generate and approve payslips">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>Generate &amp; Approve</span>
                    </button>
                    <button type="button" onclick="closeAttendancePreview()" class="p-2 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-200/60 transition-all cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            <!-- Preview Summary Stats Ribbon -->
            <div id="previewStatsRibbon" class="px-6 py-3 bg-emerald-50/60 border-b border-emerald-100 flex flex-wrap items-center justify-between gap-4 text-xs">
                <div class="flex items-center gap-4 flex-wrap">
                    <span class="font-bold text-slate-700">Preview Summary:</span>
                    <span class="text-slate-600"><strong id="statPreviewCrewCount" class="text-emerald-700 font-mono">0</strong> crew selected</span>
                    <span class="text-slate-600">&bull; <strong id="statPreviewSolarDays" class="text-emerald-700 font-mono">0.0</strong>d Solar</span>
                    <span class="text-slate-600">&bull; <strong id="statPreviewConstDays" class="text-orange-700 font-mono">0.0</strong>d Civil</span>
                    <span class="text-slate-600">&bull; <strong id="statPreviewOtHours" class="text-purple-700 font-mono">0.0</strong>h OT</span>
                </div>
                <div>
                    <span class="text-slate-500 font-bold uppercase text-[10px] tracking-wider mr-2">Estimated Net Payroll:</span>
                    <span id="statPreviewTotalPay" class="font-mono text-base font-black text-slate-900">₱0.00</span>
                </div>
            </div>

            <!-- Pre-Run Preview Table -->
            <div class="overflow-x-auto max-h-96 overflow-y-auto custom-scrollbar">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="sticky top-0 bg-slate-100/95 backdrop-blur-sm text-slate-500 font-black uppercase text-[10px] tracking-wider z-10 border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-3 w-10 text-center">
                                <input type="checkbox" id="previewSelectAllCheckbox" onchange="togglePreviewSelectAll(this)" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer">
                            </th>
                            <th class="py-3 px-4">Employee</th>
                            <th class="py-3 px-4">Rates (Solar / Civil)</th>
                            <th class="py-3 px-4">Solar Ops</th>
                            <th class="py-3 px-4">Civil / Const</th>
                            <th class="py-3 px-4">Overtime</th>
                            <th class="py-3 px-4">Estimated Net</th>
                            <th class="py-3 px-4">Payout Account</th>
                            <th class="py-3 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody id="previewTableBody" class="divide-y divide-slate-100 font-medium text-slate-700">
                        <!-- Populated dynamically via runLiveAttendancePreview() -->
                    </tbody>
                </table>
            </div>

        </div>

        <!-- STAGED DRAFT PAYSLIPS TABLE (AWAITING APPROVAL) -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            
            <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <span class="text-xs font-black text-slate-900 flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Staged Draft Payslips</span>
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-50 text-amber-800 border border-amber-200">
                        <?php echo $countDraft; ?> awaiting approval
                    </span>
                </div>
                
                <div class="flex items-center gap-2">
                    <?php if ($countDraft > 0): ?>
                        <button type="button" onclick="confirmApproveAllPayslips()" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm active:scale-95 cursor-pointer" title="Approve all draft payslips to move them into Approved Disbursals">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span>Approve All Drafts (<?php echo $countDraft; ?>)</span>
                        </button>
                        <button type="button" onclick="confirmDeleteAllDrafts()" class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition-all flex items-center gap-1.5 border border-rose-200/80 shadow-2xs active:scale-95 cursor-pointer">
                            <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span>Clear Drafts</span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-400 font-black uppercase tracking-wider text-[10px]">
                            <th class="py-3.5 px-3 w-10 text-center">
                                <input type="checkbox" id="selectAllDraftsCheckbox" onchange="toggleSelectAllDrafts(this)" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer">
                            </th>
                            <th class="py-3.5 px-4">Payslip #</th>
                            <th class="py-3.5 px-4">Employee</th>
                            <th class="py-3.5 px-4">Cutoff Period</th>
                            <th class="py-3.5 px-4">Solar Ops</th>
                            <th class="py-3.5 px-4">Civil / Const</th>
                            <th class="py-3.5 px-4">Overtime</th>
                            <th class="py-3.5 px-4">Net Amount</th>
                            <th class="py-3.5 px-4">Disbursal Channel</th>
                            <th class="py-3.5 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php if (empty($draftPayslips)): ?>
                            <tr>
                                <td colspan="10" class="py-12 text-center text-slate-400">
                                    <div class="w-14 h-14 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                        <svg class="w-7 h-7 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    </div>
                                    <span class="font-bold text-slate-700 text-sm block">No Staged Draft Payslips</span>
                                    <span class="text-xs text-slate-400 mt-1 block">All weekly runs have been approved for disbursement. Click "Preview Run" above to generate new weekly drafts.</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($draftPayslips as $p): 
                                $empName = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: $p['username'];
                                $empPos  = $p['user_position'] ?? 'Solar Technician';
                                $empDept = $p['dept_name'] ?? 'Operations';
                            ?>
                            <tr class="hover:bg-slate-50/80 transition-colors live-payroll-row" id="draftRow_<?php echo $p['id']; ?>" data-search="<?php echo htmlspecialchars(strtolower($empName . ' ' . $p['payslip_number'] . ' ' . $empPos . ' ' . $p['account_number'])); ?>">
                                <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                    <input type="checkbox" value="<?php echo $p['id']; ?>" data-status="Draft" class="draft-row-checkbox w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer" onchange="updateDraftBatchSelection()">
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-mono font-bold text-slate-900 block"><?php echo htmlspecialchars($p['payslip_number']); ?></span>
                                    <span class="text-[10px] text-slate-400">Release: <?php echo date('M d, Y', strtotime($p['payment_date'])); ?></span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-xs shadow-xs">
                                            <?php echo strtoupper(substr($empName, 0, 1)); ?>
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-900 block leading-tight"><?php echo htmlspecialchars($empName); ?></span>
                                            <span class="text-[10px] text-slate-400 font-semibold"><?php echo htmlspecialchars($empPos); ?> &bull; <?php echo htmlspecialchars($empDept); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-800">
                                        <?php echo date('M j', strtotime($p['payroll_period_start'])); ?> – <?php echo date('M j, Y', strtotime($p['payroll_period_end'])); ?>
                                    </div>
                                    <span class="text-[10px] text-slate-400 font-mono">W<?php echo date('W', strtotime($p['payroll_period_start'])); ?> Cycle</span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-semibold text-emerald-800 block">
                                        <?php echo number_format($p['solar_days_worked'], 1); ?>d @ ₱<?php echo number_format($p['solar_daily_rate'], 0); ?>
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-mono">₱<?php echo number_format($p['solar_basic_pay'], 2); ?></span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-semibold text-orange-800 block">
                                        <?php echo number_format($p['construction_days_worked'], 1); ?>d @ ₱<?php echo number_format($p['construction_daily_rate'], 0); ?>
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-mono">₱<?php echo number_format($p['construction_basic_pay'], 2); ?></span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-mono font-bold text-purple-700 block">+₱<?php echo number_format($p['overtime_pay'], 2); ?></span>
                                    <span class="text-[10px] text-slate-400"><?php echo number_format($p['overtime_hours'], 1); ?> hrs</span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-mono font-black text-sm text-slate-900 bg-slate-100 px-2.5 py-1 rounded-xl border border-slate-200 inline-block">
                                        ₱<?php echo number_format($p['net_pay'], 2); ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="text-xs font-bold text-slate-800 block"><?php echo htmlspecialchars($p['payment_method']); ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($p['bank_name'] ?: 'BDO'); ?></span>
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" onclick="quickUpdateStatus(<?php echo $p['id']; ?>, 'Approved')" class="px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center gap-1 cursor-pointer shadow-xs active:scale-95" title="Approve Payslip">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            <span>Approve</span>
                                        </button>
                                        <button type="button" onclick="viewWeeklyPayslip(<?php echo $p['id']; ?>)" class="p-1.5 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition-all cursor-pointer" title="View Payslip Voucher">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <a href="print_payslip.php?id=<?php echo $p['id']; ?>&autoprint=1" target="_blank" class="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all cursor-pointer" title="Direct Print Payslip Voucher">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </a>
                                        <button type="button" onclick="openEditPayslipModal(<?php echo $p['id']; ?>)" class="p-1.5 rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all cursor-pointer" title="Edit Slip">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                        <button type="button" onclick="confirmDeletePayslip(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars($p['payslip_number']); ?>')" class="p-1.5 rounded-lg bg-rose-50 text-rose-500 hover:bg-rose-100 transition-all cursor-pointer" title="Delete">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 2: 💳 APPROVED DISBURSALS & BANKING CLEARANCE               -->
    <!-- ===================================================================== -->
    <div id="pane_disbursements" class="hidden space-y-6">

        <!-- PAYMENT CHANNELS SUMMARY RIBBON -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5">
            <?php foreach ($channelTotals as $chName => $chInfo): 
                $chColor = 'text-slate-900';
                $chBg = 'bg-slate-50';
                if ($chName === 'Bank Transfer') { $chColor = 'text-blue-600'; $chBg = 'bg-blue-50/70'; }
                elseif ($chName === 'GCash') { $chColor = 'text-blue-500'; $chBg = 'bg-sky-50/70'; }
                elseif ($chName === 'Cash') { $chColor = 'text-emerald-600'; $chBg = 'bg-emerald-50/70'; }
            ?>
            <div class="<?php echo $chBg; ?> rounded-2xl p-4 border border-slate-200/80 shadow-2xs">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-500 block"><?php echo htmlspecialchars($chName); ?></span>
                <span class="text-xl font-black <?php echo $chColor; ?> mt-0.5 block font-mono">₱<?php echo number_format($chInfo['total'], 2); ?></span>
                <span class="text-[11px] text-slate-500 font-semibold"><?php echo $chInfo['count']; ?> transaction(s)</span>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- DISBURSAL CONTROLS & BATCH ACTION BAR -->
        <div class="bg-white rounded-3xl p-4 border border-slate-200/80 shadow-xs flex flex-wrap items-center justify-between gap-3">
            
            <div class="flex items-center gap-2 flex-wrap">
                <!-- Status Filter -->
                <select id="disbursalStatusFilter" onchange="filterDisbursalTable()" class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700">
                    <option value="all">All Disbursals (Approved + Paid)</option>
                    <option value="Approved" selected>Ready for Payout (<?php echo $countApproved; ?>)</option>
                    <option value="Paid">Completed Paid (<?php echo $countPaid; ?>)</option>
                </select>

                <!-- Channel Filter -->
                <select id="disbursalChannelFilter" onchange="filterDisbursalTable()" class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700">
                    <option value="all">All Payment Channels</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="GCash">GCash</option>
                    <option value="Cash">Cash</option>
                    <option value="Check">Check</option>
                </select>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <button type="button" onclick="openDisbursalAdviceModal()" class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Transfer Advice</span>
                </button>
                <?php if ($countApproved > 0): ?>
                    <button type="button" onclick="disburseAllApproved()" class="px-4 py-2 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b045] hover:to-[#0077c2] text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-md shadow-emerald-500/20 active:scale-95 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>⚡ Disburse All Approved (<?php echo $countApproved; ?>)</span>
                    </button>
                <?php endif; ?>
            </div>

        </div>

        <!-- MAIN APPROVED & PAID DISBURSALS TABLE -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-black text-slate-900">Approved Disbursals Queue</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-800 border border-emerald-200">
                        <?php echo count($disbursalPayslips); ?> items
                    </span>
                </div>
                <span class="text-xs text-slate-400 font-medium">Click "Copy" next to an account number for fast corporate/mobile banking.</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-400 font-black uppercase tracking-wider text-[10px]">
                            <th class="py-3.5 px-3 w-10 text-center">
                                <input type="checkbox" id="selectAllDisbursalsCheckbox" onchange="toggleSelectAllDisbursals(this)" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer">
                            </th>
                            <th class="py-3.5 px-4">Payslip #</th>
                            <th class="py-3.5 px-4">Employee</th>
                            <th class="py-3.5 px-4">Banking / GCash Details</th>
                            <th class="py-3.5 px-4">Cutoff Period</th>
                            <th class="py-3.5 px-4">Net Amount</th>
                            <th class="py-3.5 px-4">Payment Method</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php if (empty($disbursalPayslips)): ?>
                            <tr>
                                <td colspan="9" class="py-12 text-center text-slate-400">
                                    <div class="w-14 h-14 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                        <svg class="w-7 h-7 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    </div>
                                    <span class="font-bold text-slate-700 text-sm block">No Approved Disbursals</span>
                                    <span class="text-xs text-slate-400 mt-1 block">Approve draft payslips on the "Generation &amp; Drafts" tab to queue them here for release.</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($disbursalPayslips as $p): 
                                $empName = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: $p['username'];
                                $empPos  = $p['user_position'] ?? 'Solar Technician';
                                $empDept = $p['dept_name'] ?? 'Operations';
                                $isPaid  = ($p['status'] === 'Paid');
                                $accNo   = $p['account_number'] ?? '';
                                $bName   = $p['bank_name'] ?: ($p['payment_method'] ?? 'Bank Transfer');
                            ?>
                            <tr class="hover:bg-slate-50/80 transition-colors disbursal-row live-payroll-row" id="disbursalRow_<?php echo $p['id']; ?>" data-status="<?php echo $p['status']; ?>" data-channel="<?php echo htmlspecialchars($p['payment_method']); ?>" data-search="<?php echo htmlspecialchars(strtolower($empName . ' ' . $p['payslip_number'] . ' ' . $accNo . ' ' . $bName)); ?>">
                                <td class="py-3.5 px-3 text-center whitespace-nowrap">
                                    <input type="checkbox" value="<?php echo $p['id']; ?>" data-status="<?php echo $p['status']; ?>" class="disbursal-row-checkbox w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer" onchange="updateDisbursalBatchSelection()">
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-mono font-bold text-slate-900 block"><?php echo htmlspecialchars($p['payslip_number']); ?></span>
                                    <span class="text-[10px] text-slate-400">Release: <?php echo date('M d, Y', strtotime($p['payment_date'])); ?></span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-xs shadow-xs">
                                            <?php echo strtoupper(substr($empName, 0, 1)); ?>
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-900 block leading-tight"><?php echo htmlspecialchars($empName); ?></span>
                                            <span class="text-[10px] text-slate-400 font-semibold"><?php echo htmlspecialchars($empPos); ?> &bull; <?php echo htmlspecialchars($empDept); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-xs text-slate-900"><?php echo htmlspecialchars($accNo ?: 'No Account Set'); ?></span>
                                        <?php if (!empty($accNo)): ?>
                                            <button type="button" onclick="copyToClipboard('<?php echo htmlspecialchars($accNo); ?>', 'Account # copied!')" class="p-1 rounded text-slate-400 hover:text-slate-800 hover:bg-slate-100 transition-all cursor-pointer" title="Copy Account Number">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <span class="text-[10px] text-slate-400 font-semibold block"><?php echo htmlspecialchars($bName); ?></span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-800">
                                        <?php echo date('M j', strtotime($p['payroll_period_start'])); ?> – <?php echo date('M j, Y', strtotime($p['payroll_period_end'])); ?>
                                    </div>
                                    <span class="text-[10px] text-slate-400 font-mono">W<?php echo date('W', strtotime($p['payroll_period_start'])); ?> Run</span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-mono font-black text-sm text-slate-900 bg-emerald-50 text-emerald-800 border border-emerald-200 px-2.5 py-1 rounded-xl inline-block">
                                        ₱<?php echo number_format($p['net_pay'], 2); ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="text-xs font-bold text-slate-800 block"><?php echo htmlspecialchars($p['payment_method']); ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($p['bank_name'] ?: 'Direct'); ?></span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <?php if ($isPaid): ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300">
                                            <svg class="w-3 h-3 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            <span>Paid &bull; Disbursed</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-50 text-amber-800 border border-amber-300">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-ping"></span>
                                            <span>Approved &bull; Ready</span>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <?php if ($isPaid): ?>
                                            <button type="button" onclick="quickUpdateStatus(<?php echo $p['id']; ?>, 'Approved')" class="px-2.5 py-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-[10px] transition-all cursor-pointer" title="Revert back to Approved">
                                                Revert
                                            </button>
                                        <?php else: ?>
                                            <button type="button" onclick="quickUpdateStatus(<?php echo $p['id']; ?>, 'Paid')" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition-all shadow-xs active:scale-95 cursor-pointer flex items-center gap-1" title="Mark as Disbursed / Paid">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                                <span>Disburse</span>
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" onclick="viewWeeklyPayslip(<?php echo $p['id']; ?>)" class="p-1.5 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition-all cursor-pointer" title="View Payslip Voucher">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <a href="print_payslip.php?id=<?php echo $p['id']; ?>&autoprint=1" target="_blank" class="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all cursor-pointer" title="Direct Print Payslip Voucher">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </a>
                                        <button type="button" onclick="quickUpdateStatus(<?php echo $p['id']; ?>, 'Draft')" class="p-1.5 rounded-lg text-slate-300 hover:text-slate-600 hover:bg-slate-100 transition-all cursor-pointer" title="Return to Draft for adjustment">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 3: 📑 PAYOUT LEDGER & HISTORY                                -->
    <!-- ===================================================================== -->
    <div id="pane_history" class="hidden space-y-6">

        <div class="bg-white rounded-3xl p-4 border border-slate-200/80 shadow-xs flex flex-wrap items-center justify-between gap-3">
            <form method="GET" action="payroll.php" class="flex flex-wrap items-center gap-3">
                <input type="hidden" name="tab" value="history">

                <div class="flex items-center gap-1.5">
                    <span class="text-xs font-bold text-slate-600">Cutoff:</span>
                    <input type="date" name="start_date" value="<?php echo htmlspecialchars($filterStart); ?>" class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                    <span class="text-slate-400 font-bold">–</span>
                    <input type="date" name="end_date" value="<?php echo htmlspecialchars($filterEnd); ?>" class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                </div>

                <select name="status" class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                    <option value="">All Statuses</option>
                    <option value="Paid" <?php echo ($filterStatus === 'Paid') ? 'selected' : ''; ?>>Paid</option>
                    <option value="Approved" <?php echo ($filterStatus === 'Approved') ? 'selected' : ''; ?>>Approved</option>
                    <option value="Draft" <?php echo ($filterStatus === 'Draft') ? 'selected' : ''; ?>>Draft</option>
                </select>

                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0091ea] hover:bg-[#0077c2] text-white text-xs font-bold transition-all cursor-pointer">
                    Filter Ledger
                </button>
            </form>

            <button type="button" onclick="exportPayrollHistoryCsv()" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer">
                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Export CSV</span>
            </button>
        </div>

        <!-- Master History Table -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-400 font-black uppercase tracking-wider text-[10px]">
                            <th class="py-3.5 px-4">Payslip #</th>
                            <th class="py-3.5 px-4">Employee</th>
                            <th class="py-3.5 px-4">Cutoff Period</th>
                            <th class="py-3.5 px-4">Solar Ops</th>
                            <th class="py-3.5 px-4">Civil Ops</th>
                            <th class="py-3.5 px-4">Overtime</th>
                            <th class="py-3.5 px-4">Net Amount</th>
                            <th class="py-3.5 px-4">Payment Method</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php foreach ($allPayslips as $p): 
                            $empName = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: $p['username'];
                            $empPos  = $p['user_position'] ?? 'Solar Technician';
                            $empDept = $p['dept_name'] ?? 'Operations';
                            $st = $p['status'] ?? 'Draft';
                            $badgeCls = ($st === 'Paid') ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : (($st === 'Approved') ? 'bg-blue-50 text-blue-800 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-300');
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors live-payroll-row" data-search="<?php echo htmlspecialchars(strtolower($empName . ' ' . $p['payslip_number'] . ' ' . $p['account_number'])); ?>">
                            <td class="py-3.5 px-4 whitespace-nowrap font-mono font-bold text-slate-900"><?php echo htmlspecialchars($p['payslip_number']); ?></td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-bold text-slate-900 block"><?php echo htmlspecialchars($empName); ?></span>
                                <span class="text-[10px] text-slate-400 font-semibold"><?php echo htmlspecialchars($empPos); ?> &bull; <?php echo htmlspecialchars($empDept); ?></span>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap font-bold text-slate-800">
                                <?php echo date('M j', strtotime($p['payroll_period_start'])); ?> – <?php echo date('M j, Y', strtotime($p['payroll_period_end'])); ?>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap font-mono text-emerald-800 font-semibold">
                                <?php echo number_format($p['solar_days_worked'], 1); ?>d (₱<?php echo number_format($p['solar_basic_pay'], 2); ?>)
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap font-mono text-orange-800 font-semibold">
                                <?php echo number_format($p['construction_days_worked'], 1); ?>d (₱<?php echo number_format($p['construction_basic_pay'], 2); ?>)
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap font-mono text-purple-700 font-bold">+₱<?php echo number_format($p['overtime_pay'], 2); ?></td>
                            <td class="py-3.5 px-4 whitespace-nowrap font-mono font-black text-slate-900 text-sm">₱<?php echo number_format($p['net_pay'], 2); ?></td>
                            <td class="py-3.5 px-4 whitespace-nowrap text-slate-800 font-bold"><?php echo htmlspecialchars($p['payment_method']); ?> (<?php echo htmlspecialchars($p['bank_name'] ?: 'BDO'); ?>)</td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border <?php echo $badgeCls; ?>">
                                    <?php echo $st; ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" onclick="viewWeeklyPayslip(<?php echo $p['id']; ?>)" class="p-1.5 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition-all cursor-pointer" title="View Payslip Voucher">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </button>
                                    <a href="print_payslip.php?id=<?php echo $p['id']; ?>&autoprint=1" target="_blank" class="p-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 transition-all cursor-pointer" title="Direct Print Payslip Voucher">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

</div>

<!-- ========================================================================= -->
<!-- FLOATING BATCH ACTION BAR (FOR DRAFTS)                                     -->
<!-- ========================================================================= -->
<div id="batchDraftsBar" class="fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-slate-900/95 backdrop-blur-md text-white border border-slate-700/80 shadow-2xl rounded-2xl px-5 py-3 hidden items-center gap-4 transition-all duration-300">
    <div class="flex items-center gap-2 pr-3 border-r border-slate-700 text-xs">
        <span class="w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse"></span>
        <span id="selectedDraftCount" class="font-black text-amber-400">0</span>
        <span class="text-slate-300 font-semibold">drafts selected</span>
    </div>
    
    <div class="flex items-center gap-2">
        <button type="button" onclick="confirmApproveSelectedDrafts()" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-md shadow-emerald-600/30 active:scale-95 cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <span>Approve Selected</span>
        </button>
        <button type="button" onclick="confirmDeleteSelectedDrafts()" class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-md shadow-rose-600/30 active:scale-95 cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            <span>Delete Selected</span>
        </button>
        <button type="button" onclick="clearDraftCheckboxes()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold transition-all cursor-pointer">
            Deselect
        </button>
    </div>
</div>

<!-- ========================================================================= -->
<!-- FLOATING BATCH ACTION BAR (FOR APPROVED DISBURSALS)                       -->
<!-- ========================================================================= -->
<div id="batchDisbursalsBar" class="fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-slate-900/95 backdrop-blur-md text-white border border-slate-700/80 shadow-2xl rounded-2xl px-5 py-3 hidden items-center gap-4 transition-all duration-300">
    <div class="flex items-center gap-2 pr-3 border-r border-slate-700 text-xs">
        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
        <span id="selectedDisbursalCount" class="font-black text-emerald-400">0</span>
        <span class="text-slate-300 font-semibold">records selected</span>
    </div>
    
    <div class="flex items-center gap-2">
        <button type="button" onclick="confirmDisburseSelected()" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black transition-all flex items-center gap-1.5 shadow-md shadow-emerald-600/30 active:scale-95 cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <span>Mark Selected as Paid</span>
        </button>
        <button type="button" onclick="clearDisbursalCheckboxes()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold transition-all cursor-pointer">
            Deselect
        </button>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 1: CREATE / EDIT WEEKLY PAYSLIP                                     -->
<!-- ========================================================================= -->
<div id="payslipModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden" onclick="if(event.target === this) closePayslipModal()">
    <div class="relative w-full max-w-2xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 id="modalTitle" class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Create Employee Payslip</span>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Select work period and employee to pull logged attendance days.</p>
            </div>
            <button type="button" onclick="closePayslipModal()" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-all cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Form Body -->
        <form id="payslipForm" onsubmit="handlePayslipSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto p-6 space-y-4 custom-scrollbar text-xs min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" id="formAction" name="action" value="create_payslip">
            <input type="hidden" id="payslipId" name="payslip_id" value="">

            <!-- Employee & Cutoff Week -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5 bg-slate-50/60 p-4 rounded-2xl border border-slate-200/80">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Select Employee <span class="text-rose-500">*</span></label>
                    <select id="modalUserId" name="user_id" required onchange="onEmployeeSelectChange()" class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/30">
                        <option value="">-- Select Employee --</option>
                        <?php foreach ($staffList as $st): 
                            $stName = trim(($st['first_name'] ?? '') . ' ' . ($st['last_name'] ?? '')) ?: $st['username'];
                        ?>
                            <option value="<?php echo $st['id']; ?>" 
                                    data-solar="<?php echo $st['solar_daily_rate']; ?>"
                                    data-const="<?php echo $st['construction_daily_rate']; ?>"
                                    data-bank="<?php echo htmlspecialchars($st['bank_name'] ?? 'BDO'); ?>"
                                    data-acc="<?php echo htmlspecialchars($st['bank_account_no'] ?? ''); ?>"
                                    data-method="<?php echo htmlspecialchars($st['payment_method'] ?? 'Bank Transfer'); ?>">
                                <?php echo htmlspecialchars($stName); ?> (Solar: ₱<?php echo number_format($st['solar_daily_rate'], 0); ?> | Civil: ₱<?php echo number_format($st['construction_daily_rate'], 0); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-xs font-bold text-slate-700">Pay Period (Mon – Sun)</label>
                        <button type="button" onclick="setModalWeekPreset('this')" class="text-xs font-bold text-emerald-600 hover:underline cursor-pointer">This Week</button>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" id="modalPeriodStart" name="payroll_period_start" required onchange="pullAttendanceData()" class="w-full px-2.5 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-800">
                        <input type="date" id="modalPeriodEnd" name="payroll_period_end" required onchange="pullAttendanceData()" class="w-full px-2.5 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-800">
                    </div>
                </div>
            </div>

            <!-- Auto-Pull Attendance Action Banner -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span class="text-xs font-medium text-slate-700">Cross-reference with daily attendance records</span>
                </div>
                <button type="button" id="btnPullAttendance" onclick="pullAttendanceData()" class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer">
                    <svg class="w-3.5 h-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Sync Attendance</span>
                </button>
            </div>

            <!-- DYNAMIC DEPARTMENT BREAKDOWN CARD -->
            <div id="modalDeptBreakdownContainer" class="p-4 rounded-2xl bg-purple-50/70 border border-purple-200 hidden space-y-2.5">
                <div class="flex items-center justify-between pb-1.5 border-b border-purple-200">
                    <span class="text-xs font-black uppercase tracking-wider text-purple-900 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span>Department Attendance &amp; Earnings Breakdown</span>
                    </span>
                    <span id="modalDeptBreakdownTotal" class="text-xs font-mono font-black text-purple-900">₱0.00</span>
                </div>
                <div id="modalDeptBreakdownList" class="space-y-1.5 text-xs">
                    <!-- Injected dynamically from attendance sync -->
                </div>
                <input type="hidden" id="modalDeptBreakdownJson" name="department_breakdown_json" value="">
            </div>

            <!-- DUAL RATE WORK BREAKDOWN (SOLAR & CONSTRUCTION) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                
                <!-- 1. Solar Attendance & Earnings -->
                <div class="p-4 rounded-2xl bg-slate-50/60 border border-slate-200 space-y-2.5">
                    <div class="flex items-center justify-between pb-1.5 border-b border-slate-200">
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">
                            Solar Operations
                        </span>
                        <span id="badgeSolarSubtotal" class="font-mono font-bold text-xs text-slate-900">₱0.00</span>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Solar Days Worked</label>
                            <input type="number" id="modalSolarDays" name="solar_days_worked" step="0.5" min="0" value="0.0" oninput="recalcDualWages()" class="w-full px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-mono font-bold text-slate-800">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Solar Daily Rate (₱)</label>
                            <input type="number" id="modalSolarRate" name="solar_daily_rate" step="10" min="0" value="650.00" oninput="recalcDualWages()" class="w-full px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-mono font-bold text-slate-800">
                        </div>
                    </div>
                    <input type="hidden" id="modalSolarPay" name="solar_basic_pay" value="0.00">
                </div>

                <!-- 2. Construction Attendance & Earnings -->
                <div class="p-4 rounded-2xl bg-slate-50/60 border border-slate-200 space-y-2.5">
                    <div class="flex items-center justify-between pb-1.5 border-b border-slate-200">
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">
                            Construction / Civil Crew
                        </span>
                        <span id="badgeConstSubtotal" class="font-mono font-bold text-xs text-slate-900">₱0.00</span>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Civil Days Worked</label>
                            <input type="number" id="modalConstDays" name="construction_days_worked" step="0.5" min="0" value="0.0" oninput="recalcDualWages()" class="w-full px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-mono font-bold text-slate-800">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Civil Daily Rate (₱)</label>
                            <input type="number" id="modalConstRate" name="construction_daily_rate" step="10" min="0" value="750.00" oninput="recalcDualWages()" class="w-full px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-mono font-bold text-slate-800">
                        </div>
                    </div>
                    <input type="hidden" id="modalConstPay" name="construction_basic_pay" value="0.00">
                </div>

            </div>

            <!-- Overtime & Bonus Row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50/60 p-3 rounded-2xl border border-slate-200">
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Overtime Hours</label>
                    <input type="number" id="modalOvertimeHours" name="overtime_hours" step="0.5" min="0" value="0.0" oninput="recalcDualWages()" class="w-full px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-mono font-bold text-purple-700">
                    <input type="hidden" id="modalOvertimePay" name="overtime_pay" value="0.00">
                    <span id="labelOtRateText" class="text-[10px] text-slate-400 mt-0.5 block">OT Rate: ₱81.25/hr</span>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Incentives / Bonus (₱)</label>
                    <input type="number" id="modalBonuses" name="bonuses" step="10" min="0" value="0.00" oninput="recalcDualWages()" class="w-full px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 font-mono font-bold text-slate-800">
                </div>
                <input type="hidden" id="modalAllowances" name="allowances" value="0.00">
            </div>

            <!-- NET PAY HIGHLIGHT (ZERO DEDUCTIONS) -->
            <div class="p-4 rounded-2xl bg-slate-900 text-white flex items-center justify-between">
                <div>
                    <span class="text-xs font-semibold text-slate-400 block">Total Net Disbursable</span>
                    <span id="modalNetPayDisplay" class="font-mono text-3xl font-black tracking-tight text-white">₱0.00</span>
                    <input type="hidden" id="modalBasicPay" name="basic_pay" value="0.00">
                    <input type="hidden" id="modalNetPay" name="net_pay" value="0.00">
                    <input type="hidden" id="modalGrossPay" name="gross_pay" value="0.00">
                </div>
                <div class="text-right">
                    <span class="text-xs font-bold text-slate-200 block" id="summaryWagesText">Basic: ₱0.00</span>
                    <span class="text-[10px] text-emerald-400 font-bold block">100% Net (Zero Deductions)</span>
                </div>
            </div>

            <!-- Disbursement Details -->
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Payment Date</label>
                    <input type="date" id="modalPaymentDate" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Payment Method</label>
                    <select id="modalPaymentMethod" name="payment_method" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="GCash">GCash</option>
                        <option value="Cash">Cash</option>
                        <option value="Check">Check</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Bank / Wallet</label>
                    <input type="text" id="modalBankName" name="bank_name" value="BDO Unibank" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Status</label>
                    <select id="modalStatus" name="status" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                        <option value="Draft">Draft</option>
                        <option value="Approved">Approved</option>
                        <option value="Paid">Paid</option>
                    </select>
                </div>
            </div>

            <!-- Account Number -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Bank / GCash Account #</label>
                    <input type="text" id="modalAccountNumber" name="account_number" placeholder="Account or mobile number..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-mono font-bold text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Notes / Remarks</label>
                    <input type="text" id="modalRemarks" name="remarks" placeholder="Optional notes or project reference..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-medium text-slate-800">
                </div>
            </div>

            </div>
            <!-- Actions -->
            <div class="px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/50 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closePayslipModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="savePayslipBtn" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-xs flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span id="savePayslipBtnText">Save Payslip</span>
                </button>
            </div>

        </form>

    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 2: BANK & GCASH TRANSFER ADVICE SHEET                               -->
<!-- ========================================================================= -->
<div id="disbursalAdviceModal" onclick="if(event.target === this) closeDisbursalAdviceModal()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="relative w-full max-w-3xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Bank &amp; GCash Disbursal Advice Sheet</span>
                </h3>
                <p class="text-[11px] text-slate-400 font-semibold mt-0.5">Authorized weekly crew payouts grouped by transfer channel.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="print_disbursal_advice.php?start_date=<?php echo urlencode($filterStart); ?>&end_date=<?php echo urlencode($filterEnd); ?>" target="_blank" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs flex items-center gap-1.5 transition-all shadow-2xs cursor-pointer" title="Open full printable voucher in new tab">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    <span>Full Page</span>
                </a>
                <button type="button" onclick="printDisbursalAdvice()" class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Advice</span>
                </button>
                <button type="button" onclick="closeDisbursalAdviceModal()" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-all cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <div id="disbursalAdviceContent" class="p-6 flex-1 min-h-0 overflow-y-auto space-y-6 text-xs custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            
            <div class="text-center pb-4 border-b border-slate-200">
                <h2 class="text-lg font-black text-slate-900 uppercase tracking-tight">ANANEO SOLAR HUB</h2>
                <p class="text-xs text-slate-600 font-semibold">Weekly Crew Payroll Disbursement Summary &amp; Transfer Authorization</p>
                <p class="text-[11px] text-slate-400 mt-1">Generated: <?php echo date('F d, Y &bull; h:i A'); ?> (Philippine Standard Time)</p>
            </div>

            <!-- Transfer Channel Summary Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <?php foreach ($channelTotals as $chName => $chData): ?>
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200">
                    <span class="text-[10px] font-black uppercase text-slate-400 block"><?php echo htmlspecialchars($chName); ?></span>
                    <span class="text-base font-black text-slate-900 mt-0.5 block font-mono">₱<?php echo number_format($chData['total'], 2); ?></span>
                    <span class="text-[10px] text-slate-500 font-semibold"><?php echo $chData['count']; ?> transaction(s)</span>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Detailed Payout List -->
            <div class="border border-slate-200 rounded-2xl overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-100 text-slate-700 uppercase text-[10px] font-black tracking-wider">
                        <tr>
                            <th class="py-2.5 px-3">#</th>
                            <th class="py-2.5 px-3">Employee Name</th>
                            <th class="py-2.5 px-3">Channel / Bank</th>
                            <th class="py-2.5 px-3">Account / GCash No.</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Net Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium">
                        <?php 
                        $advIdx = 1;
                        foreach ($disbursalPayslips as $p): 
                            $eName = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: $p['username'];
                        ?>
                        <tr>
                            <td class="py-2 px-3 text-slate-400 font-mono"><?php echo $advIdx++; ?></td>
                            <td class="py-2 px-3 font-bold text-slate-900"><?php echo htmlspecialchars($eName); ?></td>
                            <td class="py-2 px-3 font-semibold text-slate-700"><?php echo htmlspecialchars($p['bank_name'] ?: $p['payment_method']); ?></td>
                            <td class="py-2 px-3 font-mono text-slate-900"><?php echo htmlspecialchars($p['account_number'] ?: '—'); ?></td>
                            <td class="py-2 px-3">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-bold <?php echo $p['status'] === 'Paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'; ?>">
                                    <?php echo $p['status']; ?>
                                </span>
                            </td>
                            <td class="py-2 px-3 text-right font-mono font-bold text-slate-900">₱<?php echo number_format($p['net_pay'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-slate-900 text-white font-black text-xs">
                        <tr>
                            <td colspan="5" class="py-3 px-3 uppercase tracking-wider">Total Disbursal Amount</td>
                            <td class="py-3 px-3 text-right font-mono text-emerald-400 text-sm">₱<?php echo number_format($totalApprovedPayroll + $totalPaidPayroll, 2); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Authorizations -->
            <div class="pt-6 border-t border-slate-200 grid grid-cols-2 gap-8 text-center">
                <div>
                    <div class="h-10 border-b border-slate-400 border-dashed"></div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Prepared By</span>
                    <span class="font-bold text-slate-800 text-xs">ANANEO Payroll Officer</span>
                </div>
                <div>
                    <div class="h-10 border-b border-slate-400 border-dashed"></div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Authorized Disbursal By</span>
                    <span class="font-bold text-slate-800 text-xs">Managing Director / Finance</span>
                </div>
            </div>

        </div>

    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 3: PRINTABLE OFFICIAL PAYSLIP VOUCHER                               -->
<!-- ========================================================================= -->
<div id="printPayslipModal" onclick="if(event.target === this) closePrintPayslipModal()" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="relative w-full max-w-2xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Top Bar -->
        <div class="px-6 py-3 border-b border-slate-100 flex items-center justify-between bg-slate-50 print:hidden shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-slate-600">Official Payslip Preview</span>
                <span id="previewPayslipBadge" class="font-mono text-[10px] text-slate-500 font-bold bg-slate-200/70 px-2 py-0.5 rounded-md"></span>
            </div>
            <div class="flex items-center gap-2">
                <a id="btnOpenStandalonePayslip" href="#" target="_blank" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs flex items-center gap-1.5 transition-all shadow-2xs cursor-pointer" title="Open full printable voucher in new tab">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    <span>Full Page</span>
                </a>
                <button type="button" onclick="printCurrentPayslipModal()" class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold flex items-center gap-1.5 transition-all shadow-xs cursor-pointer" title="Print Payslip">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Voucher</span>
                </button>
                <button type="button" onclick="closePrintPayslipModal()" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 transition-all cursor-pointer" title="Close Preview">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Printable Document Area -->
        <div id="payslipVoucherContainer" class="p-8 flex-1 min-h-0 overflow-y-auto custom-scrollbar text-slate-800 bg-white" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Dynamically populated via viewWeeklyPayslip() -->
        </div>

    </div>
</div>

<style>
@media print {
    body {
        background: #fff !important;
        margin: 0 !important;
        padding: 0 !important;
        color: #0f172a !important;
    }
    #sidebar, #mobile-nav, header, nav, footer, .no-print, #batchDraftsBar, #batchDisbursalsBar, .print\:hidden {
        display: none !important;
    }
    #printPayslipModal {
        position: static !important;
        inset: auto !important;
        z-index: auto !important;
        background: transparent !important;
        display: block !important;
        padding: 0 !important;
        margin: 0 !important;
        overflow: visible !important;
        max-height: none !important;
    }
    #printPayslipModal > div {
        max-height: none !important;
        border: none !important;
        box-shadow: none !important;
        overflow: visible !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    #payslipVoucherContainer {
        padding: 0 !important;
        overflow: visible !important;
        max-height: none !important;
    }
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    @page {
        size: portrait;
        margin: 10mm;
    }
}
</style>

<script>
// Global Preview Cache
let currentPreviewCrewData = [];

// =========================================================================
// 1. TAB SWITCHING LOGIC (SEAMLESS SINGLE-PAGE WORKSPACE)
// =========================================================================
function switchPayrollTab(tabName) {
    const panes = ['generation', 'disbursements', 'history'];
    panes.forEach(p => {
        const paneEl = document.getElementById('pane_' + p);
        const btnEl  = document.getElementById('tabBtn_' + p);
        if (paneEl && btnEl) {
            if (p === tabName) {
                paneEl.classList.remove('hidden');
                btnEl.classList.add('bg-white', 'text-slate-900', 'border', 'border-slate-200/60', 'shadow-xs');
                btnEl.classList.remove('text-slate-500');
            } else {
                paneEl.classList.add('hidden');
                btnEl.classList.remove('bg-white', 'text-slate-900', 'border', 'border-slate-200/60', 'shadow-xs');
                btnEl.classList.add('text-slate-500');
            }
        }
    });

    // Update URL hash without reload
    history.replaceState(null, null, `?tab=${tabName}`);
    localStorage.setItem('ananeo_payroll_active_tab', tabName);
}

// On Page Load: Restore active tab
document.addEventListener('DOMContentLoaded', () => {
    const urlParams = new URLSearchParams(window.location.search);
    let tab = urlParams.get('tab') || localStorage.getItem('ananeo_payroll_active_tab') || 'generation';
    if (tab === 'disbursed' || tab === 'disbursement') tab = 'disbursements';
    switchPayrollTab(tab);
});

// =========================================================================
// 2. LIVE SEARCH & FILTER HELPERS
// =========================================================================
function filterLiveRows(q) {
    const term = q.toLowerCase().trim();
    const rows = document.querySelectorAll('.live-payroll-row');
    rows.forEach(r => {
        const text = r.getAttribute('data-search') || '';
        if (!term || text.includes(term)) {
            r.classList.remove('hidden');
        } else {
            r.classList.add('hidden');
        }
    });
}

function filterDisbursalTable() {
    const stFilter = document.getElementById('disbursalStatusFilter')?.value || 'all';
    const chFilter = document.getElementById('disbursalChannelFilter')?.value || 'all';
    const rows = document.querySelectorAll('.disbursal-row');

    rows.forEach(r => {
        const rowSt = r.getAttribute('data-status');
        const rowCh = r.getAttribute('data-channel');

        const matchSt = (stFilter === 'all' || rowSt === stFilter);
        const matchCh = (chFilter === 'all' || rowCh === chFilter);

        if (matchSt && matchCh) {
            r.classList.remove('hidden');
        } else {
            r.classList.add('hidden');
        }
    });
}

// =========================================================================
// 3. DATE CUTOFF HELPERS
// =========================================================================
function getMondayOfDate(d) {
    const day = d.getDay();
    const diff = d.getDate() - day + (day === 0 ? -6 : 1);
    return new Date(d.setDate(diff));
}

function formatDateIso(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function setStudioCutoff(type) {
    const now = new Date();
    if (type === 'last') {
        now.setDate(now.getDate() - 7);
    }
    const mon = getMondayOfDate(new Date(now));
    const sun = new Date(mon);
    sun.setDate(mon.getDate() + 6);

    document.getElementById('studioPeriodStart').value = formatDateIso(mon);
    document.getElementById('studioPeriodEnd').value   = formatDateIso(sun);
}

function setModalWeekPreset(type) {
    const now = new Date();
    if (type === 'last') {
        now.setDate(now.getDate() - 7);
    }
    const mon = getMondayOfDate(new Date(now));
    const sun = new Date(mon);
    sun.setDate(mon.getDate() + 6);

    document.getElementById('modalPeriodStart').value = formatDateIso(mon);
    document.getElementById('modalPeriodEnd').value   = formatDateIso(sun);
    pullAttendanceData();
}

// =========================================================================
// 4. OVERHAULED LIVE ATTENDANCE PREVIEW & BATCH COMMIT
// =========================================================================
async function runLiveAttendancePreview() {
    const start = document.getElementById('studioPeriodStart').value;
    const end   = document.getElementById('studioPeriodEnd').value;

    if (!start || !end) {
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('warning', 'Please specify both start and end cutoff dates.');
        return;
    }

    const btn = document.getElementById('btnPreviewAttendance');
    const origHtml = btn.innerHTML;
    btn.innerHTML = `<span class="inline-block animate-spin mr-1.5">↻</span> Syncing Attendance...`;
    btn.disabled = true;

    try {
        const formData = new FormData();
        formData.append('action', 'preview_batch_generation');
        formData.append('payroll_period_start', start);
        formData.append('payroll_period_end', end);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success && res.data) {
            const d = res.data;
            currentPreviewCrewData = d.crew || [];

            // Update stats ribbon
            document.getElementById('statPreviewCrewCount').innerText = d.ready_to_generate_count;
            document.getElementById('statPreviewSolarDays').innerText = parseFloat(d.total_solar_days).toFixed(1);
            document.getElementById('statPreviewConstDays').innerText = parseFloat(d.total_construction_days).toFixed(1);
            document.getElementById('statPreviewOtHours').innerText   = parseFloat(d.total_overtime_hours).toFixed(1);
            document.getElementById('statPreviewTotalPay').innerText  = `₱${parseFloat(d.estimated_total_payroll).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            document.getElementById('previewCutoffBadge').innerText   = `${start} to ${end}`;

            // Render table rows
            const tbody = document.getElementById('previewTableBody');
            if (currentPreviewCrewData.length === 0) {
                tbody.innerHTML = `<tr><td colspan="9" class="py-8 text-center text-slate-400">No active employees found.</td></tr>`;
            } else {
                tbody.innerHTML = currentPreviewCrewData.map(c => {
                    const isAlready = c.has_existing_payslip;
                    const isAtt = c.has_logged_attendance;
                    const checkedAttr = (!isAlready && isAtt) ? 'checked' : (isAlready ? 'disabled' : '');
                    const rowOpacity = isAlready ? 'opacity-50 bg-slate-50/50' : (!isAtt ? 'opacity-70 bg-slate-50/30' : '');

                    return `
                        <tr class="hover:bg-slate-50/80 transition-colors ${rowOpacity}" id="previewRow_${c.user_id}">
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <input type="checkbox" value="${c.user_id}" ${checkedAttr} class="preview-crew-cb w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer" onchange="recalculatePreviewSelectedStats()">
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <div class="w-7 h-7 rounded-lg bg-slate-800 text-white font-bold flex items-center justify-center text-xs">
                                        ${c.employee_name.charAt(0).toUpperCase()}
                                    </div>
                                    <div>
                                        <span class="font-bold text-slate-900 block">${c.employee_name}</span>
                                        <span class="text-[10px] text-slate-400 font-medium">${c.position} &bull; ${c.department}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono text-[11px]">
                                <span class="text-emerald-700 font-bold">₱${parseFloat(c.solar_daily_rate).toFixed(0)}</span>
                                <span class="text-slate-300">/</span>
                                <span class="text-orange-700 font-bold">₱${parseFloat(c.construction_daily_rate).toFixed(0)}</span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono">
                                <span class="font-bold text-emerald-800">${parseFloat(c.solar_days).toFixed(1)}d</span>
                                <span class="text-[10px] text-slate-400 block">= ₱${parseFloat(c.solar_basic_pay).toFixed(2)}</span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono">
                                <span class="font-bold text-orange-800">${parseFloat(c.construction_days).toFixed(1)}d</span>
                                <span class="text-[10px] text-slate-400 block">= ₱${parseFloat(c.construction_basic_pay).toFixed(2)}</span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono">
                                <span class="font-bold text-purple-700">${parseFloat(c.overtime_hours).toFixed(1)}h</span>
                                <span class="text-[10px] text-slate-400 block">+₱${parseFloat(c.overtime_pay).toFixed(2)}</span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono font-black text-slate-900">
                                ₱${parseFloat(c.net_pay).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono text-[11px]">
                                <span class="font-bold text-slate-800 block">${c.payment_method}</span>
                                <span class="text-slate-400 text-[10px]">${c.bank_name}: ${c.bank_account_no || '—'}</span>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                ${isAlready ? `
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-black bg-slate-200 text-slate-700">
                                        ✓ ${c.existing_payslip_number} (${c.existing_status})
                                    </span>
                                ` : (isAtt ? `
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        ⚡ Logged &amp; Ready
                                    </span>
                                ` : `
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-semibold bg-slate-100 text-slate-500 border border-slate-200" title="0 days logged in attendance records">
                                        No Attendance Logged
                                    </span>
                                `)}
                            </td>
                        </tr>
                    `;
                }).join('');
            }

            document.getElementById('attendancePreviewContainer').classList.remove('hidden');
            recalculatePreviewSelectedStats();

            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.toast('success', `Preview calculated for ${d.total_crew} active personnel (${d.ready_to_generate_count} ready).`);
            }
        } else {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Sync Error', res.message || 'Failed to pull preview.');
        }
    } catch (err) {
        console.error("Preview sync error:", err);
    } finally {
        btn.innerHTML = origHtml;
        btn.disabled = false;
    }
}

function closeAttendancePreview() {
    document.getElementById('attendancePreviewContainer').classList.add('hidden');
}

function togglePreviewSelectAll(master) {
    const cbs = document.querySelectorAll('.preview-crew-cb:not(:disabled)');
    cbs.forEach(cb => cb.checked = master.checked);
    recalculatePreviewSelectedStats();
}

function recalculatePreviewSelectedStats() {
    const checkedUids = Array.from(document.querySelectorAll('.preview-crew-cb:checked')).map(cb => parseInt(cb.value));
    const allEnabledCbs = document.querySelectorAll('.preview-crew-cb:not(:disabled)');
    const master = document.getElementById('previewSelectAllCheckbox');
    if (master) {
        if (checkedUids.length === 0) {
            master.checked = false;
            master.indeterminate = false;
        } else if (checkedUids.length === allEnabledCbs.length && allEnabledCbs.length > 0) {
            master.checked = true;
            master.indeterminate = false;
        } else {
            master.checked = false;
            master.indeterminate = true;
        }
    }

    let totalNet = 0;
    let sDays = 0;
    let cDays = 0;
    let otHrs = 0;

    currentPreviewCrewData.forEach(item => {
        if (checkedUids.includes(item.user_id)) {
            totalNet += parseFloat(item.net_pay || 0);
            sDays += parseFloat(item.solar_days || 0);
            cDays += parseFloat(item.construction_days || 0);
            otHrs += parseFloat(item.overtime_hours || 0);
        }
    });

    document.getElementById('statPreviewCrewCount').innerText = checkedUids.length;
    document.getElementById('statPreviewSolarDays').innerText = sDays.toFixed(1);
    document.getElementById('statPreviewConstDays').innerText = cDays.toFixed(1);
    document.getElementById('statPreviewOtHours').innerText   = otHrs.toFixed(1);
    document.getElementById('statPreviewTotalPay').innerText  = `₱${totalNet.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    document.getElementById('btnCommitBatchText').innerText   = `Generate Selected (${checkedUids.length})`;
}

async function executeBatchFromPreview(autoApprove = false) {
    const checkedBoxes = Array.from(document.querySelectorAll('.preview-crew-cb:checked'));
    if (checkedBoxes.length === 0) {
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('warning', 'Please select at least one employee to generate.');
        return;
    }

    const userIds = checkedBoxes.map(cb => cb.value);
    const start = document.getElementById('studioPeriodStart').value;
    const end   = document.getElementById('studioPeriodEnd').value;
    const pDate = document.getElementById('studioPaymentDate').value;

    const confirmTitle = autoApprove ? `Generate & Approve ${userIds.length} Payslip(s)?` : `Generate ${userIds.length} Staged Draft Payslip(s)?`;
    const confirmMsg = autoApprove 
        ? `This will create payslips and immediately mark them as Approved ready for disbursement clearance.`
        : `This will create ${userIds.length} draft payslips for review on the staged draft table.`;

    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(confirmTitle, confirmMsg)
        : confirm(confirmMsg);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'batch_generate');
        formData.append('payroll_period_start', start);
        formData.append('payroll_period_end', end);
        formData.append('payment_date', pDate);
        formData.append('user_ids', userIds.join(','));
        if (autoApprove) formData.append('auto_approve', '1');

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            closeAttendancePreview();
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Batch Complete', res.message);
            }
            setTimeout(() => {
                const targetTab = autoApprove ? 'disbursements' : 'generation';
                window.location.href = `payroll.php?tab=${targetTab}`;
            }, 1000);
        } else {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Generation Failed', res.message);
        }
    } catch (err) {
        console.error("Batch execute error:", err);
    }
}

async function triggerFastBatchGenerate() {
    const start = document.getElementById('studioPeriodStart').value;
    const end   = document.getElementById('studioPeriodEnd').value;
    const pDate = document.getElementById('studioPaymentDate').value;

    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Fast-Generate Weekly Payroll?`, `Cross-reference attendance and generate draft payslips for all active crew for ${start} to ${end}.`)
        : confirm(`Generate payroll batch for ${start} to ${end}?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'batch_generate');
        formData.append('payroll_period_start', start);
        formData.append('payroll_period_end', end);
        formData.append('payment_date', pDate);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.success('Batch Run Complete', res.message);
            setTimeout(() => { window.location.reload(); }, 1000);
        } else {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Generation Error', res.message);
        }
    } catch (err) {
        console.error(err);
    }
}

// =========================================================================
// 5. STAGED DRAFTS BATCH SELECTION & APPROVALS
// =========================================================================
function toggleSelectAllDrafts(master) {
    const checkboxes = document.querySelectorAll('.draft-row-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = master.checked;
        const row = document.getElementById('draftRow_' + cb.value);
        if (row) {
            if (cb.checked) row.classList.add('bg-amber-50/50');
            else row.classList.remove('bg-amber-50/50');
        }
    });
    updateDraftBatchSelection();
}

function updateDraftBatchSelection() {
    const checked = document.querySelectorAll('.draft-row-checkbox:checked');
    const total = document.querySelectorAll('.draft-row-checkbox');
    const master = document.getElementById('selectAllDraftsCheckbox');
    const bar = document.getElementById('batchDraftsBar');
    const countBadge = document.getElementById('selectedDraftCount');

    if (countBadge) countBadge.innerText = checked.length;

    if (master) {
        if (checked.length === 0) {
            master.checked = false;
            master.indeterminate = false;
        } else if (checked.length === total.length && total.length > 0) {
            master.checked = true;
            master.indeterminate = false;
        } else {
            master.checked = false;
            master.indeterminate = true;
        }
    }

    total.forEach(cb => {
        const row = document.getElementById('draftRow_' + cb.value);
        if (row) {
            if (cb.checked) row.classList.add('bg-amber-50/50');
            else row.classList.remove('bg-amber-50/50');
        }
    });

    if (bar) {
        if (checked.length > 0) {
            bar.classList.remove('hidden');
            bar.classList.add('flex');
        } else {
            bar.classList.add('hidden');
            bar.classList.remove('flex');
        }
    }
}

function clearDraftCheckboxes() {
    const master = document.getElementById('selectAllDraftsCheckbox');
    if (master) { master.checked = false; master.indeterminate = false; }
    document.querySelectorAll('.draft-row-checkbox').forEach(cb => {
        cb.checked = false;
        const row = document.getElementById('draftRow_' + cb.value);
        if (row) row.classList.remove('bg-amber-50/50');
    });
    updateDraftBatchSelection();
}

async function confirmApproveSelectedDrafts() {
    const checkedBoxes = Array.from(document.querySelectorAll('.draft-row-checkbox:checked'));
    if (checkedBoxes.length === 0) return;

    const ids = checkedBoxes.map(cb => cb.value);
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Approve ${ids.length} Selected Draft(s)?`, `They will be marked as Approved and moved directly to the Approved Disbursals queue.`)
        : confirm(`Approve ${ids.length} selected draft(s)?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'batch_update_status');
        formData.append('status', 'Approved');
        formData.append('payslip_ids', ids.join(','));

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.href = 'payroll.php?tab=disbursements'; }, 700);
        } else {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Error', res.message);
        }
    } catch (err) {
        console.error(err);
    }
}

async function confirmApproveAllPayslips() {
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Approve All Staged Drafts?`, `All draft payslips in the current view will be authorized and moved to the Approved Disbursals portal.`)
        : confirm(`Approve all staged draft payslips?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'approve_all_payslips');
        const filterStart = document.getElementById('studioPeriodStart')?.value || '';
        const filterEnd   = document.getElementById('studioPeriodEnd')?.value || '';
        formData.append('start_date', filterStart);
        formData.append('end_date', filterEnd);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.href = 'payroll.php?tab=disbursements'; }, 800);
        } else {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Error', res.message);
        }
    } catch (err) {
        console.error(err);
    }
}

async function confirmDeleteSelectedDrafts() {
    const checkedBoxes = Array.from(document.querySelectorAll('.draft-row-checkbox:checked'));
    if (checkedBoxes.length === 0) return;

    const ids = checkedBoxes.map(cb => cb.value);
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Delete ${ids.length} Draft(s)?`, `Are you sure you want to remove the selected staged draft records?`)
        : confirm(`Delete ${ids.length} draft payslips?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'delete_all_payslips');
        formData.append('payslip_ids', ids.join(','));

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.reload(); }, 600);
        }
    } catch (err) {
        console.error(err);
    }
}

async function confirmDeleteAllDrafts() {
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Clear All Staged Drafts?`, `This will remove all current draft payslips. You can regenerate them at any time.`)
        : confirm(`Clear all draft payslips?`);

    if (!confirmed) return;

    try {
        const allDraftBoxes = Array.from(document.querySelectorAll('.draft-row-checkbox'));
        const ids = allDraftBoxes.map(cb => cb.value);

        const formData = new FormData();
        formData.append('action', 'delete_all_payslips');
        formData.append('payslip_ids', ids.join(','));

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.reload(); }, 600);
        }
    } catch (err) {
        console.error(err);
    }
}

// =========================================================================
// 6. APPROVED DISBURSALS BATCH & ACTIONS
// =========================================================================
function toggleSelectAllDisbursals(master) {
    const checkboxes = document.querySelectorAll('.disbursal-row-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = master.checked;
        const row = document.getElementById('disbursalRow_' + cb.value);
        if (row) {
            if (cb.checked) row.classList.add('bg-emerald-50/50');
            else row.classList.remove('bg-emerald-50/50');
        }
    });
    updateDisbursalBatchSelection();
}

function updateDisbursalBatchSelection() {
    const checked = document.querySelectorAll('.disbursal-row-checkbox:checked');
    const total = document.querySelectorAll('.disbursal-row-checkbox');
    const master = document.getElementById('selectAllDisbursalsCheckbox');
    const bar = document.getElementById('batchDisbursalsBar');
    const countBadge = document.getElementById('selectedDisbursalCount');

    if (countBadge) countBadge.innerText = checked.length;

    if (master) {
        if (checked.length === 0) {
            master.checked = false;
            master.indeterminate = false;
        } else if (checked.length === total.length && total.length > 0) {
            master.checked = true;
            master.indeterminate = false;
        } else {
            master.checked = false;
            master.indeterminate = true;
        }
    }

    total.forEach(cb => {
        const row = document.getElementById('disbursalRow_' + cb.value);
        if (row) {
            if (cb.checked) row.classList.add('bg-emerald-50/50');
            else row.classList.remove('bg-emerald-50/50');
        }
    });

    if (bar) {
        if (checked.length > 0) {
            bar.classList.remove('hidden');
            bar.classList.add('flex');
        } else {
            bar.classList.add('hidden');
            bar.classList.remove('flex');
        }
    }
}

function clearDisbursalCheckboxes() {
    const master = document.getElementById('selectAllDisbursalsCheckbox');
    if (master) { master.checked = false; master.indeterminate = false; }
    document.querySelectorAll('.disbursal-row-checkbox').forEach(cb => {
        cb.checked = false;
        const row = document.getElementById('disbursalRow_' + cb.value);
        if (row) row.classList.remove('bg-emerald-50/50');
    });
    updateDisbursalBatchSelection();
}

async function confirmDisburseSelected() {
    const checkedBoxes = Array.from(document.querySelectorAll('.disbursal-row-checkbox:checked'));
    if (checkedBoxes.length === 0) return;

    const ids = checkedBoxes.map(cb => cb.value);
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Mark ${ids.length} Selected as Paid?`, `This confirms that payouts have been successfully transferred and disbursed.`)
        : confirm(`Mark ${ids.length} selected payslips as Paid?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'batch_update_status');
        formData.append('status', 'Paid');
        formData.append('payslip_ids', ids.join(','));

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.reload(); }, 600);
        }
    } catch (err) {
        console.error(err);
    }
}

async function disburseAllApproved() {
    const approvedBoxes = Array.from(document.querySelectorAll('.disbursal-row-checkbox[data-status="Approved"]'));
    const ids = approvedBoxes.map(cb => cb.value);

    if (ids.length === 0) {
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.info('No Approved Payslips', 'All records in this queue are already marked as Paid.');
        return;
    }

    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Disburse All ${ids.length} Approved Slips?`, `Confirm banking/cash clearance and mark all ${ids.length} approved slips as Paid.`)
        : confirm(`Mark all ${ids.length} approved payslips as Paid?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'batch_update_status');
        formData.append('status', 'Paid');
        formData.append('payslip_ids', ids.join(','));

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.reload(); }, 700);
        }
    } catch (err) {
        console.error(err);
    }
}

// Quick status toggle
async function quickUpdateStatus(payslipId, newStatus) {
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Mark as ${newStatus}?`, `Update the payout status of this payslip to ${newStatus}.`)
        : confirm(`Mark as ${newStatus}?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'update_status');
        formData.append('payslip_id', payslipId);
        formData.append('status', newStatus);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.reload(); }, 600);
        }
    } catch (err) {
        console.error(err);
    }
}

async function confirmDeletePayslip(payslipId, payslipNumber) {
    const confirmed = (typeof AnaneAlert !== 'undefined')
        ? await AnaneAlert.confirm(`Delete Payslip ${payslipNumber}?`, 'Are you sure you want to remove this payroll record?')
        : confirm(`Delete Payslip ${payslipNumber}?`);

    if (!confirmed) return;

    try {
        const formData = new FormData();
        formData.append('action', 'delete_payslip');
        formData.append('payslip_id', payslipId);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', res.message);
            setTimeout(() => { window.location.reload(); }, 600);
        }
    } catch (err) {
        console.error(err);
    }
}

// =========================================================================
// MODAL DISPLAY HELPERS (ROBUST CENTERING & SCROLL LOCK)
// =========================================================================
function openModalById(modalId) {
    const m = document.getElementById(modalId);
    if (!m) return;
    m.classList.remove('hidden');
    m.classList.add('flex');
    document.body.classList.add('overflow-hidden');
}

function closeModalById(modalId) {
    const m = document.getElementById(modalId);
    if (!m) return;
    m.classList.add('hidden');
    m.classList.remove('flex');
    const openModals = document.querySelectorAll('#payslipModal.flex, #disbursalAdviceModal.flex, #printPayslipModal.flex');
    if (openModals.length === 0) {
        document.body.classList.remove('overflow-hidden');
    }
}

// Global Escape Key to close modals
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closePayslipModal();
        closeDisbursalAdviceModal();
        closePrintPayslipModal();
    }
});

// =========================================================================
// 7. SINGLE PAYSLIP CREATE / EDIT MODAL & DUAL-RATE MATH
// =========================================================================
function openGeneratePayslipModal() {
    document.getElementById('formAction').value = 'create_payslip';
    document.getElementById('payslipId').value = '';
    document.getElementById('modalTitle').innerHTML = `
        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        <span>Create Employee Payslip</span>
    `;
    document.getElementById('savePayslipBtnText').innerText = 'Save Payslip';
    document.getElementById('modalUserId').value = '';
    document.getElementById('modalAccountNumber').value = '';
    document.getElementById('modalRemarks').value = '';

    setModalWeekPreset('this');
    openModalById('payslipModal');
}

function closePayslipModal() {
    closeModalById('payslipModal');
}

function onEmployeeSelectChange() {
    const select = document.getElementById('modalUserId');
    const opt = select.options[select.selectedIndex];
    if (!opt || !opt.value) return;

    const solar = parseFloat(opt.dataset.solar || '650');
    const constRate = parseFloat(opt.dataset.const || '750');
    const bank = opt.dataset.bank || 'BDO Unibank';
    const acc = opt.dataset.acc || '';
    const method = opt.dataset.method || 'Bank Transfer';

    document.getElementById('modalSolarRate').value = solar.toFixed(2);
    document.getElementById('modalConstRate').value = constRate.toFixed(2);
    document.getElementById('modalBankName').value = bank;
    document.getElementById('modalAccountNumber').value = acc;
    document.getElementById('modalPaymentMethod').value = method;

    pullAttendanceData();
}

async function pullAttendanceData() {
    const userId = document.getElementById('modalUserId').value;
    const startDate = document.getElementById('modalPeriodStart').value;
    const endDate = document.getElementById('modalPeriodEnd').value;

    if (!userId || !startDate || !endDate) return;

    const btn = document.getElementById('btnPullAttendance');
    const origHtml = btn.innerHTML;
    btn.innerHTML = `<span class="inline-block animate-spin mr-1">↻</span> Syncing...`;
    btn.disabled = true;

    try {
        const formData = new FormData();
        formData.append('action', 'fetch_attendance_summary');
        formData.append('user_id', userId);
        formData.append('start_date', startDate);
        formData.append('end_date', endDate);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success && res.data) {
            const d = res.data;
            const att = d.attendance_summary;
            const calc = d.calculated;

            document.getElementById('modalSolarDays').value = att.solar_days;
            document.getElementById('modalConstDays').value = att.construction_days;
            document.getElementById('modalSolarRate').value = d.solar_daily_rate.toFixed(2);
            document.getElementById('modalConstRate').value = d.construction_daily_rate.toFixed(2);
            document.getElementById('modalOvertimeHours').value = att.overtime_hours;

            if (d.department_breakdown && d.department_breakdown.length > 0) {
                document.getElementById('modalDeptBreakdownJson').value = JSON.stringify(d.department_breakdown);
                const listEl = document.getElementById('modalDeptBreakdownList');
                const contEl = document.getElementById('modalDeptBreakdownContainer');
                const totalEl = document.getElementById('modalDeptBreakdownTotal');
                
                if (listEl && contEl) {
                    listEl.innerHTML = d.department_breakdown.map(item => `
                        <div class="flex items-center justify-between py-1 border-b border-purple-100 last:border-0 font-medium text-slate-800">
                            <span class="flex items-center gap-1.5">
                                <span class="font-bold text-slate-900">${item.department}:</span>
                                <span class="text-[11px] text-slate-500">${parseFloat(item.days).toFixed(1)} days @ ₱${parseFloat(item.rate).toFixed(2)}/day</span>
                            </span>
                            <span class="font-mono font-bold text-purple-900">₱${parseFloat(item.pay).toFixed(2)}</span>
                        </div>
                    `).join('');
                    if (totalEl) totalEl.innerText = `₱${parseFloat(calc.basic_pay).toFixed(2)}`;
                    contEl.classList.remove('hidden');
                }
            } else {
                document.getElementById('modalDeptBreakdownContainer')?.classList.add('hidden');
                document.getElementById('modalDeptBreakdownJson').value = '';
            }

            recalcDualWages();

            if (typeof AnaneAlert !== 'undefined') {
                if (att.total_days > 0) {
                    AnaneAlert.toast('success', `Attendance synced: ${att.solar_days}d Solar, ${att.construction_days}d Civil, ${att.overtime_hours}h OT.`);
                } else {
                    AnaneAlert.toast('info', `0 days logged in attendance for selected week.`);
                }
            }
        }
    } catch (err) {
        console.error("Sync error:", err);
    } finally {
        btn.innerHTML = origHtml;
        btn.disabled = false;
    }
}

function recalcDualWages() {
    const solarDays = parseFloat(document.getElementById('modalSolarDays').value) || 0;
    const solarRate = parseFloat(document.getElementById('modalSolarRate').value) || 0;
    const solarPay  = solarDays * solarRate;

    const constDays = parseFloat(document.getElementById('modalConstDays').value) || 0;
    const constRate = parseFloat(document.getElementById('modalConstRate').value) || 0;
    const constPay  = constDays * constRate;

    const basicPay  = solarPay + constPay;

    const otHours = parseFloat(document.getElementById('modalOvertimeHours').value) || 0;
    const hourlyRate = (solarRate > 0) ? (solarRate / 8) : 81.25;
    const otPay = otHours * hourlyRate;

    const bonus = parseFloat(document.getElementById('modalBonuses').value) || 0;
    const net = basicPay + otPay + bonus; // 100% Zero Deductions

    document.getElementById('modalSolarPay').value = solarPay.toFixed(2);
    document.getElementById('modalConstPay').value = constPay.toFixed(2);
    document.getElementById('modalBasicPay').value = basicPay.toFixed(2);
    document.getElementById('modalOvertimePay').value = otPay.toFixed(2);
    document.getElementById('modalGrossPay').value = net.toFixed(2);
    document.getElementById('modalNetPay').value = net.toFixed(2);

    document.getElementById('badgeSolarSubtotal').innerText = `₱${solarPay.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    document.getElementById('badgeConstSubtotal').innerText = `₱${constPay.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    document.getElementById('modalNetPayDisplay').innerText = `₱${net.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    document.getElementById('summaryWagesText').innerText = `Basic: ₱${basicPay.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} (+₱${otPay.toFixed(2)} OT)`;
    document.getElementById('labelOtRateText').innerText = `OT Rate: ₱${hourlyRate.toFixed(2)}/hr`;
}

async function handlePayslipSubmit(e) {
    e.preventDefault();
    const form = document.getElementById('payslipForm');
    const formData = new FormData(form);

    const btn = document.getElementById('savePayslipBtn');
    const origHtml = btn.innerHTML;
    btn.innerHTML = `<span class="inline-block animate-spin mr-1.5">↻</span> Saving...`;
    btn.disabled = true;

    try {
        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            closePayslipModal();
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.success('Payroll Saved', res.message);
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Action Failed', res.message);
        }
    } catch (err) {
        console.error(err);
    } finally {
        btn.innerHTML = origHtml;
        btn.disabled = false;
    }
}

async function openEditPayslipModal(payslipId) {
    try {
        const resp = await fetch(`api/manage_payroll.php?action=get_payslip&payslip_id=${payslipId}`);
        const res = await resp.json();

        if (res.success && res.data) {
            const p = res.data;
            document.getElementById('formAction').value = 'update_payslip';
            document.getElementById('payslipId').value = p.id;
            document.getElementById('modalTitle').innerHTML = `
                <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                <span>Edit Payslip: ${p.payslip_number}</span>
            `;
            document.getElementById('savePayslipBtnText').innerText = 'Save Changes';

            document.getElementById('modalUserId').value = p.user_id;
            document.getElementById('modalPeriodStart').value = p.payroll_period_start;
            document.getElementById('modalPeriodEnd').value = p.payroll_period_end;
            document.getElementById('modalPaymentDate').value = p.payment_date;

            document.getElementById('modalSolarDays').value = p.solar_days_worked;
            document.getElementById('modalSolarRate').value = p.solar_daily_rate;
            document.getElementById('modalConstDays').value = p.construction_days_worked;
            document.getElementById('modalConstRate').value = p.construction_daily_rate;

            document.getElementById('modalOvertimeHours').value = p.overtime_hours;
            document.getElementById('modalBonuses').value = p.bonuses;

            document.getElementById('modalPaymentMethod').value = p.payment_method;
            document.getElementById('modalBankName').value = p.bank_name || 'BDO Unibank';
            document.getElementById('modalAccountNumber').value = p.account_number || '';
            document.getElementById('modalStatus').value = p.status;
            document.getElementById('modalRemarks').value = p.remarks || '';

            recalcDualWages();
            openModalById('payslipModal');
        }
    } catch (err) {
        console.error(err);
    }
}

// =========================================================================
// 8. PRINTABLE PAYSLIP & ADVICE SHEET VOUCHERS
// =========================================================================
let currentViewingPayslipId = 0;

function openDisbursalAdviceModal() {
    openModalById('disbursalAdviceModal');
}

function closeDisbursalAdviceModal() {
    closeModalById('disbursalAdviceModal');
}

function closePrintPayslipModal() {
    closeModalById('printPayslipModal');
}

function printDisbursalAdvice() {
    const start = document.getElementById('studioPeriodStart')?.value || '<?php echo $filterStart; ?>';
    const end   = document.getElementById('studioPeriodEnd')?.value || '<?php echo $filterEnd; ?>';
    const url = `print_disbursal_advice.php?start_date=${encodeURIComponent(start)}&end_date=${encodeURIComponent(end)}&autoprint=1`;
    const printWin = window.open(url, '_blank');
    if (!printWin || printWin.closed || typeof printWin.closed === 'undefined') {
        window.location.href = url;
    }
}

function printCurrentPayslipModal() {
    if (currentViewingPayslipId > 0) {
        const url = `print_payslip.php?id=${currentViewingPayslipId}&autoprint=1`;
        const printWin = window.open(url, '_blank');
        if (!printWin || printWin.closed || typeof printWin.closed === 'undefined') {
            window.print();
        }
    } else {
        window.print();
    }
}

async function viewWeeklyPayslip(payslipId) {
    try {
        currentViewingPayslipId = payslipId;
        const resp = await fetch(`api/manage_payroll.php?action=get_payslip&payslip_id=${payslipId}`);
        const res = await resp.json();

        if (res.success && res.data) {
            const p = res.data;
            const empName = `${p.first_name || ''} ${p.middle_name ? p.middle_name + ' ' : ''}${p.last_name || ''}`.trim() || p.username;

            const standaloneBtn = document.getElementById('btnOpenStandalonePayslip');
            if (standaloneBtn) standaloneBtn.href = `print_payslip.php?id=${p.id}`;
            const badgeEl = document.getElementById('previewPayslipBadge');
            if (badgeEl) badgeEl.innerText = p.payslip_number;

            let deptBreakdownHtml = '';
            if (p.department_breakdown_json) {
                try {
                    const parsed = typeof p.department_breakdown_json === 'string' ? JSON.parse(p.department_breakdown_json) : p.department_breakdown_json;
                    if (Array.isArray(parsed) && parsed.length > 0) {
                        deptBreakdownHtml = parsed.map(item => `
                            <div class="flex justify-between py-1 text-slate-800">
                                <div>
                                    <span class="font-semibold text-slate-800">${item.department}</span>
                                    <span class="text-[10px] text-slate-500 block">${parseFloat(item.days).toFixed(1)} days @ ₱${parseFloat(item.rate).toFixed(2)}/day</span>
                                </div>
                                <span class="font-mono font-bold text-slate-900">₱${parseFloat(item.pay).toFixed(2)}</span>
                            </div>
                        `).join('');
                    }
                } catch (e) {
                    console.error("Dept breakdown render error:", e);
                }
            }

            const html = `
                <div class="border border-slate-300 p-6 rounded-2xl max-w-xl mx-auto font-sans bg-white text-slate-900">
                    
                    <!-- Voucher Header -->
                    <div class="flex items-start justify-between pb-4 border-b border-slate-300">
                        <div class="flex items-center gap-3">
                            <img src="../assets/logo.png" alt="ANANEO Logo" class="h-10 w-auto object-contain" onerror="this.style.display='none'">
                            <div>
                                <h2 class="text-base font-bold tracking-tight uppercase leading-tight text-slate-900">ANANEO SOLAR HUB</h2>
                                <p class="text-[11px] text-slate-600 font-medium leading-tight">Solar Power &amp; Construction Engineering</p>
                                <p class="text-[10px] text-slate-500">Cabanatuan City, Nueva Ecija</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="inline-block px-2.5 py-0.5 rounded text-[10px] font-bold bg-slate-900 text-white uppercase tracking-wider">OFFICIAL PAYSLIP</span>
                            <div class="font-mono text-xs font-bold text-slate-900 mt-1">${p.payslip_number}</div>
                            <div class="text-[10px] text-slate-500">Date: ${p.payment_date}</div>
                        </div>
                    </div>

                    <!-- Employee Details Card -->
                    <div class="grid grid-cols-2 gap-4 py-3.5 border-b border-slate-200 text-xs">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Employee</span>
                            <span class="font-bold text-slate-900 text-sm block">${empName}</span>
                            <span class="text-xs text-slate-600 block">${p.user_position || 'Solar Technician'} &bull; ${p.dept_name || 'Operations'}</span>
                            <span class="text-[11px] text-slate-500 block font-mono">Disbursed via: ${p.payment_method} (${p.bank_name || 'BDO'})</span>
                            <span class="text-[11px] text-slate-700 block font-mono font-bold">Acct #: ${p.account_number || 'Cash Payout'}</span>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Pay Period</span>
                            <span class="font-medium text-slate-900 block">${p.payroll_period_start} to ${p.payroll_period_end}</span>
                            <span class="text-[11px] text-slate-600 block">Solar Rate: ₱${parseFloat(p.solar_daily_rate).toFixed(2)} / day</span>
                            <span class="text-[11px] text-slate-600 block">Civil Rate: ₱${parseFloat(p.construction_daily_rate).toFixed(2)} / day</span>
                        </div>
                    </div>

                    <!-- Itemized Wages Breakdown -->
                    <div class="py-4 text-xs space-y-2.5">
                        <div class="pb-1.5 border-b border-slate-300 font-bold text-slate-800 uppercase tracking-wider flex justify-between text-xs">
                            <span>Item Description</span>
                            <span>Amount (₱)</span>
                        </div>

                        <div class="space-y-1.5 divide-y divide-slate-100 font-medium">
                            
                            ${deptBreakdownHtml ? deptBreakdownHtml : `
                                <div class="flex justify-between py-1 text-slate-800">
                                    <div>
                                        <span class="font-semibold text-slate-800">Solar Operations</span>
                                        <span class="text-[10px] text-slate-500 block">${parseFloat(p.solar_days_worked).toFixed(1)} days @ ₱${parseFloat(p.solar_daily_rate).toFixed(2)}/day</span>
                                    </div>
                                    <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.solar_basic_pay).toFixed(2)}</span>
                                </div>

                                <div class="flex justify-between py-1 text-slate-800">
                                    <div>
                                        <span class="font-semibold text-slate-800">Civil / Construction Operations</span>
                                        <span class="text-[10px] text-slate-500 block">${parseFloat(p.construction_days_worked).toFixed(1)} days @ ₱${parseFloat(p.construction_daily_rate).toFixed(2)}/day</span>
                                    </div>
                                    <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.construction_basic_pay).toFixed(2)}</span>
                                </div>
                            `}

                            ${parseFloat(p.overtime_pay) > 0 ? `
                            <div class="flex justify-between py-1 text-slate-800">
                                <div>
                                    <span class="font-semibold text-slate-800">Overtime Pay</span>
                                    <span class="text-[10px] text-slate-500 block">${parseFloat(p.overtime_hours).toFixed(1)} hrs</span>
                                </div>
                                <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.overtime_pay).toFixed(2)}</span>
                            </div>` : ''}

                            ${parseFloat(p.bonuses) > 0 ? `
                            <div class="flex justify-between py-1 text-slate-800">
                                <span class="font-semibold text-slate-800">Incentive / Bonus</span>
                                <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.bonuses).toFixed(2)}</span>
                            </div>` : ''}

                        </div>

                        <!-- Deductions -->
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
                            <span class="font-medium text-slate-600">Statutory Reductions:</span>
                            <span class="font-mono font-bold text-slate-800">₱0.00 (Zero Deductions Policy)</span>
                        </div>
                    </div>

                    <!-- Net Pay Banner -->
                    <div class="mt-2 p-4 rounded-xl bg-slate-900 text-white flex items-center justify-between">
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">NET DISBURSED AMOUNT</span>
                            <span class="text-xs font-medium text-emerald-400">Status: ${p.status}</span>
                        </div>
                        <div class="font-mono text-2xl font-bold text-white">
                            ₱${parseFloat(p.net_pay).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                        </div>
                    </div>

                    <!-- Signatures -->
                    <div class="mt-8 pt-4 border-t border-slate-200 grid grid-cols-2 gap-8 text-center text-xs">
                        <div>
                            <div class="h-10 border-b border-slate-300 border-dashed"></div>
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mt-1.5">Prepared By</span>
                            <span class="font-medium text-slate-800 text-xs">ANANEO Payroll Officer</span>
                        </div>
                        <div>
                            <div class="h-10 border-b border-slate-300 border-dashed"></div>
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mt-1.5">Received By</span>
                            <span class="font-medium text-slate-800 text-xs">${empName}</span>
                        </div>
                    </div>

                    <div class="mt-4 text-center text-[10px] text-slate-400">
                        ANANEO Solar Hub &bull; Official Dual-Wage Payroll Record
                    </div>

                </div>
            `;

            document.getElementById('payslipVoucherContainer').innerHTML = html;
            openModalById('printPayslipModal');
        }
    } catch (err) {
        console.error(err);
    }
}

// Copy to clipboard helper
function copyToClipboard(text, toastMsg = 'Copied to clipboard!') {
    navigator.clipboard.writeText(text).then(() => {
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.toast('success', toastMsg);
        else alert(toastMsg);
    });
}

function exportPayrollHistoryCsv() {
    window.location.href = `api/manage_payroll.php?action=export_payroll_csv&${window.location.search.replace('?', '')}`;
}
</script>

<?php require_once 'includes/footer.php'; ?>
