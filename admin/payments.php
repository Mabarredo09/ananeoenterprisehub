<?php
// admin/payments.php
// Enterprise Payment Collections, Milestone Billing, BIR 2307 Withholding & Receivables Aging
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$pageTitle = 'Payment Collections & Receivables Aging';

// -------------------------------------------------------------------------
// 1. FETCH SUMMARY KPIS
// -------------------------------------------------------------------------

// Total Confirmed Payments Collected
$payRes = $conn->query("
    SELECT 
        COALESCE(SUM(amount), 0) AS total_collected,
        COALESCE(SUM(net_amount), 0) AS total_net_collected,
        COALESCE(SUM(withholding_tax_amount), 0) AS total_tax_withheld,
        COUNT(*) AS total_payment_records
    FROM solar_payments 
    WHERE status = 'Confirmed'
");
$paySummary = $payRes ? $payRes->fetch_assoc() : [
    'total_collected' => 0,
    'total_net_collected' => 0,
    'total_tax_withheld' => 0,
    'total_payment_records' => 0
];
$totalCollected = (float)$paySummary['total_collected'];
$totalNetCollected = (float)$paySummary['total_net_collected'];
$totalTaxWithheld = (float)$paySummary['total_tax_withheld'];
$totalPaymentsCount = (int)$paySummary['total_payment_records'];

// This Month's Collections
$currentMonth = date('Y-m');
$monthRes = $conn->query("SELECT COALESCE(SUM(amount), 0) AS month_collected, COUNT(*) AS month_count FROM solar_payments WHERE status = 'Confirmed' AND payment_date LIKE '{$currentMonth}%'");
$monthRow = $monthRes ? $monthRes->fetch_assoc() : ['month_collected' => 0, 'month_count' => 0];
$thisMonthCollected = (float)$monthRow['month_collected'];
$thisMonthCount = (int)$monthRow['month_count'];

// Total Contract Commitments and Outstanding Receivables from Projects
$projSumRes = $conn->query("
    SELECT 
        COALESCE(SUM(contract_amount), 0) AS total_contract_value,
        COALESCE(SUM(balance_amount), 0) AS total_receivables,
        COUNT(*) AS total_projects,
        COALESCE(SUM(CASE WHEN balance_amount > 0 THEN 1 ELSE 0 END), 0) AS projects_with_balance
    FROM solar_projects
");
$projSummary = $projSumRes ? $projSumRes->fetch_assoc() : [
    'total_contract_value' => 0,
    'total_receivables' => 0,
    'total_projects' => 0,
    'projects_with_balance' => 0
];
$totalContractValue = (float)$projSummary['total_contract_value'];
$totalReceivables = (float)$projSummary['total_receivables'];
$totalProjects = (int)$projSummary['total_projects'];
$projectsWithBalance = (int)$projSummary['projects_with_balance'];

// Overall Collection Realization Rate %
$collectionRate = ($totalContractValue > 0) ? round((($totalContractValue - $totalReceivables) / $totalContractValue) * 100, 1) : 0;

// -------------------------------------------------------------------------
// 2. FETCH PROJECTS WITH RECEIVABLES AGING
// -------------------------------------------------------------------------
$pRes = $conn->query("
    SELECT p.*, q.inverter_model AS q_inverter, q.battery_specs AS q_battery
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ORDER BY p.balance_amount DESC, p.created_at DESC
");
$projectsList = [];
$overdueCount = 0;
$todayTs = strtotime('today');

if ($pRes) {
    while ($p = $pRes->fetch_assoc()) {
        $cVal = (float)$p['contract_amount'];
        $bal = (float)$p['balance_amount'];
        $paid = max(0, $cVal - $bal);
        $pctPaid = ($cVal > 0) ? round(($paid / $cVal) * 100, 1) : 0;

        $createdTs = strtotime($p['created_at']);
        $daysAging = max(0, (int)round(($todayTs - $createdTs) / 86400));

        // Aging classification
        if ($daysAging > 90) {
            $agingBracket = 'Over 90d';
            $agingClass = 'craft-badge-rose';
        } elseif ($daysAging > 60) {
            $agingBracket = '61-90d';
            $agingClass = 'craft-badge-amber';
        } elseif ($daysAging > 30) {
            $agingBracket = '31-60d';
            $agingClass = 'craft-badge-blue';
        } else {
            $agingBracket = '0-30d Current';
            $agingClass = 'craft-badge-neutral';
        }

        if ($bal > 0 && $daysAging > 30) {
            $overdueCount++;
        }

        $p['total_paid'] = $paid;
        $p['pct_paid'] = $pctPaid;
        $p['days_aging'] = $daysAging;
        $p['aging_bracket'] = $agingBracket;
        $p['aging_class'] = $agingClass;

        $projectsList[] = $p;
    }
}

// -------------------------------------------------------------------------
// 3. FETCH PAYMENT COLLECTIONS AUDIT LEDGER
// -------------------------------------------------------------------------
$payLedgerRes = $conn->query("
    SELECT sp.*, p.system_size_kwp, p.system_type, p.contract_amount, p.balance_amount AS project_balance
    FROM solar_payments sp
    LEFT JOIN solar_projects p ON sp.project_id = p.id
    ORDER BY sp.payment_date DESC, sp.id DESC
");
$paymentsList = [];
if ($payLedgerRes) {
    while ($r = $payLedgerRes->fetch_assoc()) {
        $paymentsList[] = $r;
    }
}

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. BREADCRUMBS & PAGE HEADER                   -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-600">Finance & Compliance</span>
                <span>/</span>
                <span class="text-[#00c853] font-bold">Payments & Collections</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Payment Collections & Receivables</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-500/10 text-[#00c853] border border-emerald-500/20">
                    SolarFlow Treasury
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl leading-relaxed">
                Monitor client milestone billing, receivables aging, official receipt acknowledgments, and BIR 2307 creditable withholding tax.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Export CSV Dropdown -->
            <button onclick="exportPaymentsCSV()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl border border-slate-200 shadow-xs transition-all flex items-center gap-1.5 btn-press">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                <span>Export Ledger CSV</span>
            </button>
            <button onclick="exportAgingCSV()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl border border-slate-200 shadow-xs transition-all flex items-center gap-1.5 btn-press">
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                <span>Aging Report</span>
            </button>
            <button onclick="openPaymentModal()" class="px-4 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white text-xs font-black rounded-xl shadow-lg shadow-green-500/10 transition-all flex items-center gap-2 btn-press">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ Receive Payment</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. FOUR FINANCIAL & COLLECTION KPI CARDS       -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- KPI 1: Total Collections Received -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-emerald-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Collections Received</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-black text-sm">
                    ₱
                </div>
            </div>
            <div class="text-2xl font-black text-slate-900 tracking-tight">₱<?php echo number_format($totalCollected, 2); ?></div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-emerald-600 font-bold flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                    <?php echo $totalPaymentsCount; ?> Confirmed Receipts
                </span>
                <span class="text-slate-400 text-[10px] font-mono">This Mo: ₱<?php echo number_format($thisMonthCollected, 0); ?></span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-400 to-[#00c853]"></div>
        </div>

        <!-- KPI 2: Total Outstanding Receivables -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-amber-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Outstanding Receivables</span>
                <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-amber-600 tracking-tight">₱<?php echo number_format($totalReceivables, 2); ?></div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-amber-600 font-bold">
                    <?php echo $projectsWithBalance; ?> Projects with Balances
                </span>
                <span class="text-slate-400 text-[10px]">Uncollected</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-400 to-amber-600"></div>
        </div>

        <!-- KPI 3: Portfolio Realization Rate -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-blue-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Collection Realization</span>
                <span class="px-2 py-0.5 rounded text-[10px] font-black bg-blue-50 text-[#0091ea]">
                    <?php echo $collectionRate; ?>%
                </span>
            </div>
            <div class="text-2xl font-black text-[#0091ea] tracking-tight"><?php echo $collectionRate; ?>% Realized</div>
            <div class="mt-2.5">
                <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                    <div class="h-full bg-gradient-to-r from-[#00c853] to-[#0091ea] rounded-full transition-all duration-500" style="width: <?php echo min(100, $collectionRate); ?>%"></div>
                </div>
                <div class="flex justify-between text-[10px] text-slate-400 mt-1 font-medium">
                    <span>₱<?php echo number_format($totalContractValue - $totalReceivables, 0); ?> Paid</span>
                    <span>Commit: ₱<?php echo number_format($totalContractValue, 0); ?></span>
                </div>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-[#0091ea] to-indigo-600"></div>
        </div>

        <!-- KPI 4: BIR 2307 Withheld & Aging Alert -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-purple-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">BIR 2307 Tax Withheld</span>
                <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" /></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-purple-600 tracking-tight">₱<?php echo number_format($totalTaxWithheld, 2); ?></div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-purple-600 font-bold">Tax Credits Claimable</span>
                <span class="text-slate-400 text-[10px]"><?php echo $overdueCount; ?> Overdue >30d</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-400 to-purple-600"></div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. VIEW MODE TAB SELECTOR                      -->
    <!-- ============================================== -->
    <div class="flex items-center justify-between border-b border-slate-200">
        <div class="flex items-center space-x-1 sm:space-x-3 overflow-x-auto custom-scrollbar">
            <button type="button" onclick="switchTab('aging')" id="tabBtn-aging" class="tab-button px-4 py-3 text-xs font-black border-b-2 border-[#00c853] text-[#00c853] transition-colors flex items-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                <span>Receivables Aging & Balances</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><?php echo count($projectsList); ?></span>
            </button>
            <button type="button" onclick="switchTab('ledger')" id="tabBtn-ledger" class="tab-button px-4 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 transition-colors flex items-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                <span>Collections Audit Ledger</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200"><?php echo count($paymentsList); ?></span>
            </button>
            <button type="button" onclick="switchTab('milestones')" id="tabBtn-milestones" class="tab-button px-4 py-3 text-xs font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 transition-colors flex items-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                <span>EPC Milestone Schedules</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4. TAB 1: RECEIVABLES AGING & BALANCES         -->
    <!-- ============================================== -->
    <div id="tabContent-aging" class="tab-content space-y-4">
        
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
            <!-- Filter Bar -->
            <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3 bg-slate-50/50">
                <div>
                    <h3 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                        Project Receivables Aging Matrix
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Track balances categorized into standard 30-day credit aging buckets with Statement of Account generation.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <!-- Search -->
                    <div class="relative">
                        <input type="text" id="agingSearch" onkeyup="filterAgingTable()" placeholder="Search client or project..." class="pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#00c853]/30 w-44 sm:w-56 font-medium">
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                    </div>

                    <!-- Aging Bucket Selector -->
                    <select id="agingBracketFilter" onchange="filterAgingTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                        <option value="ALL">All Aging Buckets</option>
                        <option value="0-30d Current">Current (0-30 Days)</option>
                        <option value="31-60d">31 - 60 Days</option>
                        <option value="61-90d">61 - 90 Days</option>
                        <option value="Over 90d">Over 90 Days (Overdue)</option>
                    </select>

                    <!-- Status Selector -->
                    <select id="agingStatusFilter" onchange="filterAgingTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                        <option value="ALL">All Payment Statuses</option>
                        <option value="UNPAID">Outstanding Balance Only</option>
                        <option value="PAID">Fully Settled</option>
                    </select>
                </div>
            </div>

            <!-- Aging Table -->
            <div class="overflow-x-auto">
                <table id="agingTable" class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-100/70 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-4">Project & Client</th>
                            <th class="py-3 px-4">System Spec</th>
                            <th class="py-3 px-4 text-right">Contract Value</th>
                            <th class="py-3 px-4 text-right">Total Paid</th>
                            <th class="py-3 px-4 text-right">Balance Due</th>
                            <th class="py-3 px-4 text-center">Collection %</th>
                            <th class="py-3 px-4 text-center">Aging Bracket</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium">
                        <?php if (empty($projectsList)): ?>
                            <tr>
                                <td colspan="8" class="p-8 text-center text-slate-400 font-bold">
                                    No active solar projects found. Projects created from quotations will appear here with automated balance aging.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($projectsList as $prj): 
                                $isFullyPaid = (float)$prj['balance_amount'] <= 0;
                            ?>
                                <tr class="hover:bg-slate-50/80 transition-colors aging-row" 
                                    data-bracket="<?php echo $prj['aging_bracket']; ?>" 
                                    data-paid="<?php echo $isFullyPaid ? 'PAID' : 'UNPAID'; ?>"
                                    data-search="<?php echo strtolower(htmlspecialchars($prj['project_code'] . ' ' . $prj['client_name'] . ' ' . ($prj['client_phone'] ?? ''))); ?>">
                                    
                                    <!-- Project & Client -->
                                    <td class="py-3.5 px-4">
                                        <div class="flex items-center gap-1.5">
                                            <a href="projects.php" class="font-black text-slate-900 hover:text-[#0091ea] transition-colors">
                                                <?php echo htmlspecialchars($prj['project_code']); ?>
                                            </a>
                                            <?php if ($isFullyPaid): ?>
                                                <span class="w-2 h-2 rounded-full bg-emerald-500" title="Fully Settled"></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-[11px] font-bold text-slate-600 truncate max-w-[200px]">
                                            <?php echo htmlspecialchars($prj['client_name']); ?>
                                        </div>
                                    </td>

                                    <!-- System Spec -->
                                    <td class="py-3.5 px-4">
                                        <div class="font-black text-slate-800"><?php echo htmlspecialchars($prj['system_size_kwp']); ?> kWp</div>
                                        <div class="text-[10px] text-slate-400"><?php echo htmlspecialchars($prj['system_type']); ?></div>
                                    </td>

                                    <!-- Contract Value -->
                                    <td class="py-3.5 px-4 text-right font-black text-slate-900">
                                        ₱<?php echo number_format((float)$prj['contract_amount'], 2); ?>
                                    </td>

                                    <!-- Total Paid -->
                                    <td class="py-3.5 px-4 text-right font-bold text-emerald-600">
                                        ₱<?php echo number_format($prj['total_paid'], 2); ?>
                                    </td>

                                    <!-- Balance Due -->
                                    <td class="py-3.5 px-4 text-right font-black <?php echo $isFullyPaid ? 'text-slate-400' : 'text-amber-600'; ?>">
                                        ₱<?php echo number_format((float)$prj['balance_amount'], 2); ?>
                                    </td>

                                    <!-- Collection % & Progress Bar -->
                                    <td class="py-3.5 px-4 text-center">
                                        <div class="w-28 mx-auto">
                                            <div class="flex items-center justify-between text-[10px] font-black text-slate-600 mb-1">
                                                <span><?php echo number_format($prj['pct_paid'], 0); ?>%</span>
                                                <span class="<?php echo $isFullyPaid ? 'text-emerald-600' : 'text-slate-400'; ?>">
                                                    <?php echo $isFullyPaid ? 'Settled' : 'Unpaid'; ?>
                                                </span>
                                            </div>
                                            <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                                                <div class="h-full bg-gradient-to-r from-[#00c853] to-[#0091ea] rounded-full" style="width: <?php echo min(100, $prj['pct_paid']); ?>%"></div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Aging Bracket -->
                                    <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                        <span class="<?php echo $prj['aging_class']; ?> text-[10px] font-black">
                                            <?php echo $prj['aging_bracket']; ?>
                                        </span>
                                        <div class="text-[9px] text-slate-400 mt-0.5"><?php echo $prj['days_aging']; ?> days active</div>
                                    </td>

                                    <!-- Actions -->
                                    <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button onclick="openSOA(<?php echo $prj['id']; ?>)" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] transition-colors flex items-center gap-1 btn-press">
                                                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                                SOA
                                            </button>
                                            <button onclick="receivePaymentForProject(<?php echo $prj['id']; ?>, '<?php echo htmlspecialchars($prj['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($prj['client_name'])); ?>', <?php echo (float)$prj['balance_amount']; ?>)" class="px-2.5 py-1 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-90 text-white font-bold rounded-lg text-[11px] transition-all flex items-center gap-1 shadow-xs btn-press">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                                                + Pay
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

    <!-- ============================================== -->
    <!-- 5. TAB 2: COLLECTIONS AUDIT LEDGER             -->
    <!-- ============================================== -->
    <div id="tabContent-ledger" class="tab-content hidden space-y-4">
        
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
            <!-- Filter Bar -->
            <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3 bg-slate-50/50">
                <div>
                    <h3 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                        Chronological Collections Ledger
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Audit log of all client inflows, official receipt numbers, BIR Form 2307 withholdings, and deposit bank accounts.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <!-- Search -->
                    <div class="relative">
                        <input type="text" id="ledgerSearch" onkeyup="filterLedgerTable()" placeholder="Search receipts, OR #, client..." class="pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 w-44 sm:w-56 font-medium">
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                    </div>

                    <!-- Payment Method Filter -->
                    <select id="ledgerMethodFilter" onchange="filterLedgerTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <option value="ALL">All Payment Methods</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Check">Check / PDC</option>
                        <option value="Cash">Cash</option>
                        <option value="GCash">GCash / Maya</option>
                    </select>

                    <!-- Status Filter -->
                    <select id="ledgerStatusFilter" onchange="filterLedgerTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <option value="ALL">All Statuses</option>
                        <option value="Confirmed">Confirmed</option>
                        <option value="Voided">Voided</option>
                    </select>
                </div>
            </div>

            <!-- Ledger Table -->
            <div class="overflow-x-auto">
                <table id="paymentsTable" class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-100/70 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-4">Payment Code</th>
                            <th class="py-3 px-4">Date</th>
                            <th class="py-3 px-4">Client & Project</th>
                            <th class="py-3 px-4">Milestone / Description</th>
                            <th class="py-3 px-4">Method & Bank</th>
                            <th class="py-3 px-4">Ref / OR #</th>
                            <th class="py-3 px-4 text-right">Gross Amount</th>
                            <th class="py-3 px-4 text-right">BIR 2307 (Tax)</th>
                            <th class="py-3 px-4 text-right">Net Received</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium">
                        <?php if (empty($paymentsList)): ?>
                            <tr>
                                <td colspan="11" class="p-8 text-center text-slate-400 font-bold">
                                    No payment collections recorded yet. Click "+ Receive Payment" to log client deposits.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paymentsList as $pay): 
                                $isVoid = $pay['status'] === 'Voided';
                            ?>
                                <tr class="hover:bg-slate-50/80 transition-colors ledger-row <?php echo $isVoid ? 'opacity-60 bg-slate-50/50' : ''; ?>"
                                    data-method="<?php echo htmlspecialchars($pay['payment_method']); ?>"
                                    data-status="<?php echo $pay['status']; ?>"
                                    data-search="<?php echo strtolower(htmlspecialchars($pay['payment_code'] . ' ' . $pay['client_name'] . ' ' . ($pay['project_code'] ?? '') . ' ' . ($pay['reference_number'] ?? '') . ' ' . $pay['milestone_name'] . ' ' . ($pay['bank_name'] ?? ''))); ?>">
                                    
                                    <!-- Payment Code -->
                                    <td class="py-3.5 px-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                                        <button onclick="openVoucher(<?php echo $pay['id']; ?>)" class="text-[#0091ea] hover:underline font-bold">
                                            <?php echo htmlspecialchars($pay['payment_code']); ?>
                                        </button>
                                    </td>

                                    <!-- Date -->
                                    <td class="py-3.5 px-4 font-bold text-slate-600 whitespace-nowrap">
                                        <?php echo date('M j, Y', strtotime($pay['payment_date'])); ?>
                                    </td>

                                    <!-- Client & Project -->
                                    <td class="py-3.5 px-4">
                                        <div class="font-bold text-slate-800 truncate max-w-[180px]"><?php echo htmlspecialchars($pay['client_name']); ?></div>
                                        <?php if (!empty($pay['project_code'])): ?>
                                            <div class="text-[10px] text-[#0091ea] font-mono"><?php echo htmlspecialchars($pay['project_code']); ?></div>
                                        <?php else: ?>
                                            <span class="text-[10px] text-slate-400">Non-Project Service</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Milestone / Category -->
                                    <td class="py-3.5 px-4">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-700">
                                            <?php echo htmlspecialchars($pay['milestone_name']); ?>
                                        </span>
                                    </td>

                                    <!-- Method & Bank -->
                                    <td class="py-3.5 px-4">
                                        <div class="font-bold text-slate-700"><?php echo htmlspecialchars($pay['payment_method']); ?></div>
                                        <?php if (!empty($pay['bank_name'])): ?>
                                            <div class="text-[10px] text-slate-400"><?php echo htmlspecialchars($pay['bank_name']); ?></div>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Ref / OR # -->
                                    <td class="py-3.5 px-4 font-mono font-bold text-slate-600 whitespace-nowrap">
                                        <?php echo !empty($pay['reference_number']) ? htmlspecialchars($pay['reference_number']) : '-'; ?>
                                    </td>

                                    <!-- Gross Amount -->
                                    <td class="py-3.5 px-4 text-right font-black text-slate-800 whitespace-nowrap">
                                        ₱<?php echo number_format((float)$pay['amount'], 2); ?>
                                    </td>

                                    <!-- Withholding Tax -->
                                    <td class="py-3.5 px-4 text-right font-bold text-purple-600 whitespace-nowrap">
                                        <?php if ((float)$pay['withholding_tax_amount'] > 0): ?>
                                            -₱<?php echo number_format((float)$pay['withholding_tax_amount'], 2); ?>
                                            <div class="text-[9px] text-purple-400 font-normal"><?php echo (float)$pay['withholding_tax_rate']; ?>% 2307</div>
                                        <?php else: ?>
                                            <span class="text-slate-300">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Net Received -->
                                    <td class="py-3.5 px-4 text-right font-black text-emerald-600 whitespace-nowrap">
                                        ₱<?php echo number_format((float)$pay['net_amount'], 2); ?>
                                    </td>

                                    <!-- Status -->
                                    <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                        <?php if ($pay['status'] === 'Confirmed'): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-600 border border-emerald-200">
                                                Confirmed
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-50 text-rose-600 border border-rose-200">
                                                Voided
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Action -->
                                    <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <a href="receipts.php?from_payment=<?php echo $pay['id']; ?>" class="p-1.5 text-slate-500 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors btn-press" title="Generate Acknowledgement Receipt">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                            </a>
                                            <button onclick="openVoucher(<?php echo $pay['id']; ?>)" class="p-1.5 text-slate-500 hover:text-[#0091ea] hover:bg-slate-100 rounded-lg transition-colors btn-press" title="View Official Payment Voucher">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                            </button>
                                            <?php if (!empty($pay['proof_file'])): ?>
                                                <a href="../<?php echo htmlspecialchars($pay['proof_file']); ?>" target="_blank" class="p-1.5 text-slate-500 hover:text-emerald-600 hover:bg-slate-100 rounded-lg transition-colors btn-press" title="View Attached Payment Slip / Proof">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!$isVoid): ?>
                                                <button onclick="confirmVoidPayment(<?php echo $pay['id']; ?>, '<?php echo htmlspecialchars($pay['payment_code']); ?>', <?php echo (float)$pay['amount']; ?>)" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors btn-press" title="Void Payment Transaction">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                </button>
                                            <?php endif; ?>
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

    <!-- ============================================== -->
    <!-- 6. TAB 3: EPC MILESTONE SCHEDULE TRACKER       -->
    <!-- ============================================== -->
    <div id="tabContent-milestones" class="tab-content hidden space-y-4">
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            <?php if (empty($projectsList)): ?>
                <div class="col-span-full p-12 bg-white rounded-2xl border border-slate-200 text-center text-slate-400 font-bold">
                    No active solar installation projects to track milestones.
                </div>
            <?php else: ?>
                <?php foreach ($projectsList as $prj): 
                    $cVal = (float)$prj['contract_amount'];
                    $bVal = (float)$prj['balance_amount'];
                    $pVal = max(0, $cVal - $bVal);
                    $m1Val = round($cVal * 0.50, 2);
                    $m2Val = round($cVal * 0.30, 2);
                    $m3Val = round($cVal * 0.20, 2);

                    $m1Paid = $pVal >= $m1Val;
                    $m2Paid = $pVal >= ($m1Val + $m2Val);
                    $m3Paid = $pVal >= $cVal;
                ?>
                    <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm space-y-4 hover:border-slate-300 transition-all flex flex-col justify-between">
                        <div>
                            <!-- Header -->
                            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                                <div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-black text-slate-900"><?php echo htmlspecialchars($prj['project_code']); ?></span>
                                        <span class="craft-badge-neutral text-[9px]"><?php echo $prj['system_size_kwp']; ?> kWp</span>
                                    </div>
                                    <div class="text-xs font-bold text-slate-600 truncate max-w-[220px] mt-0.5">
                                        <?php echo htmlspecialchars($prj['client_name']); ?>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-xs font-black text-slate-900">₱<?php echo number_format($cVal, 0); ?></div>
                                    <div class="text-[10px] text-slate-400">Total Contract</div>
                                </div>
                            </div>

                            <!-- Milestone 1: 50% -->
                            <div class="mt-3.5 space-y-2.5">
                                <div class="p-3 rounded-xl border <?php echo $m1Paid ? 'bg-emerald-50/50 border-emerald-200' : 'bg-slate-50 border-slate-200'; ?>">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <span class="w-5 h-5 rounded-full <?php echo $m1Paid ? 'bg-emerald-500 text-white' : 'bg-slate-300 text-slate-700'; ?> flex items-center justify-center text-[10px] font-black">
                                                <?php echo $m1Paid ? '✓' : '1'; ?>
                                            </span>
                                            <span class="text-xs font-bold text-slate-800">50% Downpayment / Procurement</span>
                                        </div>
                                        <span class="text-xs font-black <?php echo $m1Paid ? 'text-emerald-700' : 'text-slate-700'; ?>">₱<?php echo number_format($m1Val, 0); ?></span>
                                    </div>
                                    <div class="flex items-center justify-between mt-1 text-[10px] text-slate-500 pl-7">
                                        <span>Hardware allocation & staging</span>
                                        <span class="font-bold <?php echo $m1Paid ? 'text-emerald-600' : 'text-amber-600'; ?>"><?php echo $m1Paid ? 'Settled' : 'Pending'; ?></span>
                                    </div>
                                </div>

                                <!-- Milestone 2: 30% -->
                                <div class="p-3 rounded-xl border <?php echo $m2Paid ? 'bg-emerald-50/50 border-emerald-200' : 'bg-slate-50 border-slate-200'; ?>">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <span class="w-5 h-5 rounded-full <?php echo $m2Paid ? 'bg-emerald-500 text-white' : 'bg-slate-300 text-slate-700'; ?> flex items-center justify-center text-[10px] font-black">
                                                <?php echo $m2Paid ? '✓' : '2'; ?>
                                            </span>
                                            <span class="text-xs font-bold text-slate-800">30% Delivery & Roof Mounting</span>
                                        </div>
                                        <span class="text-xs font-black <?php echo $m2Paid ? 'text-emerald-700' : 'text-slate-700'; ?>">₱<?php echo number_format($m2Val, 0); ?></span>
                                    </div>
                                    <div class="flex items-center justify-between mt-1 text-[10px] text-slate-500 pl-7">
                                        <span>Racking & solar panel array</span>
                                        <span class="font-bold <?php echo $m2Paid ? 'text-emerald-600' : 'text-amber-600'; ?>"><?php echo $m2Paid ? 'Settled' : 'Pending'; ?></span>
                                    </div>
                                </div>

                                <!-- Milestone 3: 20% -->
                                <div class="p-3 rounded-xl border <?php echo $m3Paid ? 'bg-emerald-50/50 border-emerald-200' : 'bg-slate-50 border-slate-200'; ?>">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <span class="w-5 h-5 rounded-full <?php echo $m3Paid ? 'bg-emerald-500 text-white' : 'bg-slate-300 text-slate-700'; ?> flex items-center justify-center text-[10px] font-black">
                                                <?php echo $m3Paid ? '✓' : '3'; ?>
                                            </span>
                                            <span class="text-xs font-bold text-slate-800">20% Commissioning & Handover</span>
                                        </div>
                                        <span class="text-xs font-black <?php echo $m3Paid ? 'text-emerald-700' : 'text-slate-700'; ?>">₱<?php echo number_format($m3Val, 0); ?></span>
                                    </div>
                                    <div class="flex items-center justify-between mt-1 text-[10px] text-slate-500 pl-7">
                                        <span>Turn-on & warranty certificates</span>
                                        <span class="font-bold <?php echo $m3Paid ? 'text-emerald-600' : 'text-amber-600'; ?>"><?php echo $m3Paid ? 'Settled' : 'Pending'; ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                            <div>
                                <span class="text-[10px] text-slate-400 uppercase font-black">Remaining Balance</span>
                                <div class="font-black text-amber-600">₱<?php echo number_format($bVal, 2); ?></div>
                            </div>
                            <div class="flex gap-1.5">
                                <button onclick="openSOA(<?php echo $prj['id']; ?>)" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-xs transition-colors btn-press">
                                    SOA
                                </button>
                                <?php if ($bVal > 0): ?>
                                    <button onclick="receivePaymentForProject(<?php echo $prj['id']; ?>, '<?php echo htmlspecialchars($prj['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($prj['client_name'])); ?>', <?php echo $bVal; ?>)" class="px-3 py-1.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-90 text-white font-black rounded-lg text-xs transition-all shadow-xs btn-press">
                                        + Collect
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 7. RECORD PAYMENT MODAL                        -->
<!-- ============================================== -->
<div id="paymentModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-xl w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                    Record Payment Collection
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Log client project downpayment, milestone billing, or O&M service collection.</p>
            </div>
            <button onclick="closePaymentModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Form Body -->
        <form id="paymentForm" onsubmit="handlePaymentSubmit(event)" enctype="multipart/form-data" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            
            <!-- 1. Linked Project -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px]">Tied Solar Project</label>
                    <span id="modalProjectBalanceBadge" class="text-[10px] font-bold text-slate-400">Select project to auto-fill</span>
                </div>
                <select id="modalProjectId" name="project_id" onchange="onProjectSelectChanged(this)" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                    <option value="0">-- General / Non-Project Client Service --</option>
                    <?php foreach ($projectsList as $prj): ?>
                        <option value="<?php echo $prj['id']; ?>" data-client="<?php echo htmlspecialchars($prj['client_name']); ?>" data-balance="<?php echo (float)$prj['balance_amount']; ?>" data-contract="<?php echo (float)$prj['contract_amount']; ?>">
                            <?php echo htmlspecialchars($prj['project_code'] . ' - ' . $prj['client_name'] . ' (Bal: ₱' . number_format((float)$prj['balance_amount'], 2) . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 2. Client Name -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Client / Account Name *</label>
                <input type="text" id="modalClientName" name="client_name" required placeholder="Full Name or Business Entity" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
            </div>

            <!-- 3. Milestone / Category & Payment Method -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Payment Milestone *</label>
                    <select id="modalMilestone" name="milestone_name" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                        <option value="Client Downpayment & Mobilization (50%)">50% Mobilization Downpayment</option>
                        <option value="Milestone 2 - Delivery & Mounting (30%)">30% Delivery & Mounting</option>
                        <option value="Milestone 3 - Commissioning & Turnover (20%)">20% Commissioning & Handover</option>
                        <option value="Net Metering Turn-On Retention">Net Metering Turn-On Retention</option>
                        <option value="Full Contract Settlement">Full Contract Settlement</option>
                        <option value="Site Feasibility & Consulting Fee">Site Feasibility / Engineering Fee</option>
                        <option value="Preventive Maintenance & Cleaning">Periodic O&M Maintenance Fee</option>
                        <option value="Other Client Collection">Other Client Inflow</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Payment Method *</label>
                    <select id="modalPaymentMethod" name="payment_method" onchange="onMethodChanged(this)" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                        <option value="Bank Transfer">Bank Transfer / Direct Deposit</option>
                        <option value="Check">Check / Post-Dated Check (PDC)</option>
                        <option value="Cash">Cash</option>
                        <option value="GCash / Maya">GCash / Maya (E-Wallet)</option>
                        <option value="Credit Card">Credit Card / Gateway</option>
                    </select>
                </div>
            </div>

            <!-- 4. Bank Account & Reference / Check # -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Bank / Channel Name</label>
                    <input type="text" id="modalBankName" name="bank_name" placeholder="e.g. BDO Unibank, BPI, GCash" value="BDO Unibank" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Reference / Check / OR #</label>
                    <input type="text" id="modalReferenceNumber" name="reference_number" placeholder="e.g. OR-2026-8812 or CHK-9901" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                </div>
            </div>

            <!-- 5. Amount & Payment Date -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Payment Amount (PHP ₱) *</label>
                    <div class="relative">
                        <span class="absolute left-3 top-2.5 font-bold text-slate-400">₱</span>
                        <input type="number" step="0.01" id="modalAmount" name="amount" required onkeyup="recalcNetPayment()" onchange="recalcNetPayment()" placeholder="0.00" class="w-full pl-7 pr-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-black text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Date of Collection *</label>
                    <input type="date" name="payment_date" required value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                </div>
            </div>

            <!-- 6. BIR 2307 Withholding Tax Calculation Panel -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-black text-slate-700 uppercase tracking-wider text-[10px] flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-purple-500"></span>
                        BIR Form 2307 Creditable Withholding Tax
                    </span>
                    <select id="modalTaxRate" name="withholding_tax_rate" onchange="recalcNetPayment()" class="px-2 py-1 bg-white border border-slate-200 rounded-lg font-bold text-slate-700 text-xs">
                        <option value="0">0% (Standard / Residential)</option>
                        <option value="1">1% (Sale of Goods)</option>
                        <option value="2">2% (Sale of Services / Contractor)</option>
                        <option value="5">5% (Government Agency / LGU)</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3 pt-1 text-xs">
                    <div>
                        <span class="text-slate-400 text-[10px]">Withheld Tax Amount:</span>
                        <div id="modalTaxAmountDisplay" class="font-bold text-purple-600 font-mono">₱0.00</div>
                    </div>
                    <div class="text-right">
                        <span class="text-slate-400 text-[10px]">Net Cash Deposited:</span>
                        <div id="modalNetCashDisplay" class="font-black text-emerald-600 font-mono">₱0.00</div>
                    </div>
                </div>
            </div>

            <!-- 7. Proof of Deposit / Bank Slip Upload -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Deposit Slip / Bank Transfer Screenshot</label>
                <input type="file" name="proof_file" accept="image/*,.pdf" class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer">
            </div>

            <!-- 8. Notes -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Remarks / Deposit Notes</label>
                <textarea name="notes" rows="2" placeholder="e.g. Cleared via BDO mobile app reference #..." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30 resize-none font-medium"></textarea>
            </div>

            </div>
            <!-- Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closePaymentModal()" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl font-bold transition-colors btn-press">
                    Cancel
                </button>
                <button type="submit" id="submitPaymentBtn" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black rounded-xl shadow-lg shadow-green-500/10 transition-all flex items-center gap-2 btn-press">
                    <span>Confirm & Record</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- 8. OFFICIAL PAYMENT VOUCHER MODAL (RECEIPT)   -->
<!-- ============================================== -->
<div id="voucherModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-2xl w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200 max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Header -->
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between no-print shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                <h3 class="text-sm font-black uppercase tracking-wider">Official Payment Acknowledgment Voucher</h3>
            </div>
            <div class="flex items-center gap-2">
                <a id="btnIssueAR" href="receipts.php" class="px-3 py-1.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm" title="Generate Official Acknowledgement Receipt">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    <span>Issue AR Template</span>
                </a>
                <button onclick="window.print()" class="px-3 py-1.5 bg-white/10 hover:bg-white/20 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                    Print Voucher
                </button>
                <button onclick="closeVoucherModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
        </div>

        <!-- Printable Voucher Body -->
        <div id="voucherPrintArea" class="p-8 flex-1 min-h-0 overflow-y-auto space-y-6 text-xs text-slate-800 custom-scrollbar" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Company Letterhead -->
            <div class="flex items-start justify-between border-b-2 border-slate-900 pb-5">
                <div class="flex items-center gap-3">
                    <img src="../assets/logo.png" alt="Ananeo Logo" class="h-10 w-auto object-contain">
                    <div>
                        <div class="text-base font-black text-slate-900 uppercase tracking-wider">ANANEO Solar Hub</div>
                        <div class="text-[10px] text-slate-500 font-medium">Enterprise Solar Photovoltaic (PV) Engineering & EPC Solutions</div>
                        <div class="text-[10px] text-slate-400">San Jose Del Monte, Bulacan | Hotline: +63 951 223 2834 | TIN: Available on BIR 2307</div>
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-[10px] font-black uppercase tracking-widest text-[#00c853]">Official Acknowledgment</div>
                    <div id="vCode" class="text-lg font-black font-mono text-slate-900">PAY-202610-001</div>
                    <div id="vDate" class="text-xs text-slate-500 font-bold">October 30, 2026</div>
                </div>
            </div>

            <!-- Client & Project Details -->
            <div class="grid grid-cols-2 gap-6 p-4 rounded-2xl bg-slate-50 border border-slate-200">
                <div>
                    <span class="text-[10px] font-black uppercase text-slate-400">Received From (Client)</span>
                    <div id="vClient" class="text-sm font-black text-slate-900 mt-0.5">Atty. Roberto Tan</div>
                    <div id="vAddress" class="text-[11px] text-slate-600 mt-0.5">Greenmeadows Ave, Quezon City</div>
                    <div id="vContact" class="text-[11px] text-slate-500 mt-0.5">0917-888-2910</div>
                </div>
                <div>
                    <span class="text-[10px] font-black uppercase text-slate-400">Tied EPC Project / Specification</span>
                    <div id="vProject" class="text-sm font-black text-[#0091ea] mt-0.5">PRJ-2026-001</div>
                    <div id="vSystem" class="text-[11px] font-bold text-slate-700 mt-0.5">10.45 kWp Hybrid Energy Storage</div>
                    <div class="text-[10px] text-slate-500 mt-1">Remaining Project Balance: <span id="vProjBalance" class="font-bold text-amber-600">₱0.00</span></div>
                </div>
            </div>

            <!-- Amount Section -->
            <div class="p-5 rounded-2xl bg-emerald-50/60 border border-emerald-200/80 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black uppercase tracking-wider text-emerald-900">Total Amount Received</span>
                    <span id="vAmount" class="text-2xl font-black text-emerald-700 font-mono">₱0.00</span>
                </div>
                <div class="text-xs italic text-emerald-800 font-medium border-t border-emerald-200/80 pt-2">
                    Amount in words: <span id="vAmountWords" class="font-bold not-italic">Zero Pesos Only</span>
                </div>
            </div>

            <!-- Breakdown Table -->
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-400 text-[10px] font-black uppercase">
                        <th class="py-2 text-left">Milestone Description</th>
                        <th class="py-2 text-left">Payment Method & Bank</th>
                        <th class="py-2 text-left">OR / Ref Number</th>
                        <th class="py-2 text-right">Withholding Tax (2307)</th>
                        <th class="py-2 text-right">Net Cleared</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <tr>
                        <td id="vMilestone" class="py-3 font-bold text-slate-900">Downpayment & Mobilization</td>
                        <td id="vMethod" class="py-3">Bank Transfer (BDO)</td>
                        <td id="vRef" class="py-3 font-mono font-bold">OR-2026-8812</td>
                        <td id="vTax" class="py-3 text-right text-purple-600 font-bold">₱0.00</td>
                        <td id="vNet" class="py-3 text-right font-black text-emerald-600 font-mono">₱0.00</td>
                    </tr>
                </tbody>
            </table>

            <!-- Remarks -->
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-[11px] text-slate-600">
                <span class="font-bold text-slate-800">Remarks / Notation: </span>
                <span id="vNotes">Payment collected and verified.</span>
            </div>

            <!-- Signatures -->
            <div class="grid grid-cols-2 gap-8 pt-8 border-t border-slate-200">
                <div>
                    <div class="h-10"></div>
                    <div class="border-t border-slate-400 pt-1 text-center font-bold text-slate-700">
                        <div id="vRecordedBy">Finance Officer / Cashier</div>
                        <div class="text-[10px] text-slate-400">Authorized ANANEO Representative</div>
                    </div>
                </div>
                <div>
                    <div class="h-10"></div>
                    <div class="border-t border-slate-400 pt-1 text-center font-bold text-slate-700">
                        <div id="vClientSig">Client / Payor Signature</div>
                        <div class="text-[10px] text-slate-400">Date Received & Verified</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 9. STATEMENT OF ACCOUNT (SOA) MODAL            -->
<!-- ============================================== -->
<div id="soaModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-3xl w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200 max-h-[90vh] flex flex-col">
        
        <!-- Header -->
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between no-print shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                <h3 class="text-sm font-black uppercase tracking-wider">Statement of Account (SOA)</h3>
            </div>
            <div class="flex items-center gap-2">
                <a id="btnIssueAR" href="receipts.php" class="px-3 py-1.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm" title="Generate Official Acknowledgement Receipt">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    <span>Issue AR Template</span>
                </a>
                <button onclick="window.print()" class="px-3 py-1.5 bg-white/10 hover:bg-white/20 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                    Print SOA
                </button>
                <button onclick="closeSOAModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
        </div>

        <!-- Printable SOA Body -->
        <div id="soaPrintArea" class="p-8 overflow-y-auto space-y-6 text-xs text-slate-800 custom-scrollbar">
            <!-- Header -->
            <div class="flex items-start justify-between border-b-2 border-slate-900 pb-5">
                <div class="flex items-center gap-3">
                    <img src="../assets/logo.png" alt="Ananeo Logo" class="h-10 w-auto object-contain">
                    <div>
                        <div class="text-base font-black text-slate-900 uppercase tracking-wider">ANANEO Solar Hub</div>
                        <div class="text-[10px] text-slate-500 font-medium">Billing, Receivables & Treasury Department</div>
                        <div class="text-[10px] text-slate-400">San Jose Del Monte, Bulacan | accounts@ananeo.com.ph</div>
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-[10px] font-black uppercase tracking-widest text-[#0091ea]">Statement of Account</div>
                    <div id="soaNumber" class="text-lg font-black font-mono text-slate-900">SOA-202610-001</div>
                    <div id="soaDate" class="text-xs text-slate-500 font-bold">October 30, 2026</div>
                </div>
            </div>

            <!-- Client & Project Info -->
            <div class="grid grid-cols-2 gap-6 p-4 rounded-2xl bg-slate-50 border border-slate-200">
                <div>
                    <span class="text-[10px] font-black uppercase text-slate-400">Client Information</span>
                    <div id="soaClient" class="text-sm font-black text-slate-900 mt-0.5">Atty. Roberto Tan</div>
                    <div id="soaAddress" class="text-[11px] text-slate-600 mt-0.5">Greenmeadows Ave, Quezon City</div>
                    <div id="soaPhone" class="text-[11px] text-slate-500 mt-0.5">0917-888-2910</div>
                </div>
                <div>
                    <span class="text-[10px] font-black uppercase text-slate-400">Project Details</span>
                    <div id="soaProject" class="text-sm font-black text-[#0091ea] mt-0.5">PRJ-2026-001</div>
                    <div id="soaCapacity" class="text-[11px] font-bold text-slate-700 mt-0.5">10.45 kWp Hybrid Energy Storage</div>
                    <div class="text-[10px] text-slate-500 mt-1">Aging Status: <span id="soaAging" class="font-bold text-amber-600">Current (0-30 days)</span></div>
                </div>
            </div>

            <!-- Financial Summary Cards -->
            <div class="grid grid-cols-3 gap-3 text-center">
                <div class="p-4 rounded-xl bg-slate-100/80 border border-slate-200">
                    <div class="text-[10px] font-black text-slate-400 uppercase">Contract Commitment</div>
                    <div id="soaContractAmt" class="text-lg font-black text-slate-900 mt-1 font-mono">₱0.00</div>
                </div>
                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                    <div class="text-[10px] font-black text-emerald-800 uppercase">Total Collected</div>
                    <div id="soaTotalPaid" class="text-lg font-black text-emerald-600 mt-1 font-mono">₱0.00</div>
                </div>
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200">
                    <div class="text-[10px] font-black text-amber-800 uppercase">Outstanding Balance</div>
                    <div id="soaBalanceDue" class="text-lg font-black text-amber-600 mt-1 font-mono">₱0.00</div>
                </div>
            </div>

            <!-- Milestone Progress -->
            <div>
                <h4 class="text-xs font-black uppercase tracking-wider text-slate-800 mb-2">Contract Milestone Breakdown</h4>
                <div id="soaMilestonesList" class="space-y-2">
                    <!-- Populated via JS -->
                </div>
            </div>

            <!-- Itemized Payment History Table -->
            <div>
                <h4 class="text-xs font-black uppercase tracking-wider text-slate-800 mb-2">Payments Received to Date</h4>
                <div class="overflow-x-auto border border-slate-200 rounded-xl">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-[10px] font-black text-slate-500 uppercase border-b border-slate-200">
                                <th class="py-2.5 px-3">Date</th>
                                <th class="py-2.5 px-3">Payment Code</th>
                                <th class="py-2.5 px-3">Milestone</th>
                                <th class="py-2.5 px-3">Method</th>
                                <th class="py-2.5 px-3">Ref / OR #</th>
                                <th class="py-2.5 px-3 text-right">Amount (₱)</th>
                            </tr>
                        </thead>
                        <tbody id="soaPaymentsTableBody" class="divide-y divide-slate-100">
                            <!-- Populated via JS -->
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Bank Remittance Instructions -->
            <div class="p-4 rounded-2xl bg-blue-50/60 border border-blue-200 space-y-1">
                <div class="font-black text-blue-900 text-xs">Bank Remittance & Deposit Instructions:</div>
                <div class="text-[11px] text-blue-800">
                    Please deposit milestone balances to <strong>BDO Unibank</strong>: <br>
                    Account Name: <strong>ANANEO SOLAR SOLUTIONS CORP.</strong> | Account Number: <strong>0041-8921-4921</strong><br>
                    Kindly email deposit slips to <span class="underline font-bold">accounts@ananeo.com.ph</span> or coordinate with your project manager.
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// --- TAB SWITCHING ---
function switchTab(tabId) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('border-[#00c853]', 'text-[#00c853]', 'font-black');
        btn.classList.add('border-transparent', 'text-slate-500', 'font-bold');
    });

    const activeContent = document.getElementById('tabContent-' + tabId);
    const activeBtn = document.getElementById('tabBtn-' + tabId);

    if (activeContent) activeContent.classList.remove('hidden');
    if (activeBtn) {
        activeBtn.classList.remove('border-transparent', 'text-slate-500', 'font-bold');
        activeBtn.classList.add('border-[#00c853]', 'text-[#00c853]', 'font-black');
    }
}

// --- FILTERING AGING TABLE ---
function filterAgingTable() {
    const searchVal = document.getElementById('agingSearch').value.toLowerCase().trim();
    const bracketVal = document.getElementById('agingBracketFilter').value;
    const statusVal = document.getElementById('agingStatusFilter').value;

    const rows = document.querySelectorAll('#agingTable .aging-row');
    rows.forEach(row => {
        const rowSearch = row.getAttribute('data-search') || '';
        const rowBracket = row.getAttribute('data-bracket') || '';
        const rowPaid = row.getAttribute('data-paid') || '';

        const matchSearch = !searchVal || rowSearch.includes(searchVal);
        const matchBracket = bracketVal === 'ALL' || rowBracket === bracketVal;
        const matchStatus = statusVal === 'ALL' || rowPaid === statusVal;

        if (matchSearch && matchBracket && matchStatus) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// --- FILTERING LEDGER TABLE ---
function filterLedgerTable() {
    const searchVal = document.getElementById('ledgerSearch').value.toLowerCase().trim();
    const methodVal = document.getElementById('ledgerMethodFilter').value;
    const statusVal = document.getElementById('ledgerStatusFilter').value;

    const rows = document.querySelectorAll('#paymentsTable .ledger-row');
    rows.forEach(row => {
        const rowSearch = row.getAttribute('data-search') || '';
        const rowMethod = row.getAttribute('data-method') || '';
        const rowStatus = row.getAttribute('data-status') || '';

        const matchSearch = !searchVal || rowSearch.includes(searchVal);
        const matchMethod = methodVal === 'ALL' || rowMethod.toLowerCase().includes(methodVal.toLowerCase());
        const matchStatus = statusVal === 'ALL' || rowStatus === statusVal;

        if (matchSearch && matchMethod && matchStatus) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// --- RECORD PAYMENT MODAL LOGIC ---
function openPaymentModal() {
    document.getElementById('paymentModal').classList.remove('hidden');
    document.getElementById('paymentModal').classList.add('flex');
    recalcNetPayment();
}

function closePaymentModal() {
    document.getElementById('paymentModal').classList.add('hidden');
    document.getElementById('paymentModal').classList.remove('flex');
    document.getElementById('paymentForm').reset();
    document.getElementById('modalProjectBalanceBadge').innerText = 'Select project to auto-fill';
    recalcNetPayment();
}

function receivePaymentForProject(projId, projCode, clientName, balance) {
    openPaymentModal();
    const sel = document.getElementById('modalProjectId');
    sel.value = projId;
    onProjectSelectChanged(sel);
    if (balance > 0) {
        document.getElementById('modalAmount').value = balance;
        recalcNetPayment();
    }
}

function onProjectSelectChanged(sel) {
    const opt = sel.options[sel.selectedIndex];
    const clientInput = document.getElementById('modalClientName');
    const badge = document.getElementById('modalProjectBalanceBadge');
    const amtInput = document.getElementById('modalAmount');

    if (sel.value !== '0' && opt) {
        const client = opt.getAttribute('data-client') || '';
        const bal = parseFloat(opt.getAttribute('data-balance') || '0');
        if (client) clientInput.value = client;
        badge.innerText = 'Outstanding Balance: ₱' + bal.toLocaleString('en-US', { minimumFractionDigits: 2 });
        badge.className = 'text-[10px] font-bold text-amber-600';
    } else {
        badge.innerText = 'Non-project client payment';
        badge.className = 'text-[10px] font-bold text-slate-400';
    }
}

function onMethodChanged(sel) {
    const bankInput = document.getElementById('modalBankName');
    if (sel.value === 'Bank Transfer') {
        bankInput.value = 'BDO Unibank';
    } else if (sel.value === 'GCash / Maya') {
        bankInput.value = 'GCash';
    } else if (sel.value === 'Check') {
        bankInput.value = 'Metrobank';
    } else {
        bankInput.value = '';
    }
}

function recalcNetPayment() {
    const amt = parseFloat(document.getElementById('modalAmount').value || '0');
    const taxRate = parseFloat(document.getElementById('modalTaxRate').value || '0');

    const taxAmount = (amt * (taxRate / 100));
    const netCash = (amt - taxAmount);

    document.getElementById('modalTaxAmountDisplay').innerText = '₱' + taxAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('modalNetCashDisplay').innerText = '₱' + netCash.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

async function handlePaymentSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('submitPaymentBtn');
    btn.disabled = true;
    btn.innerHTML = 'Recording...';

    const formData = new FormData(e.target);
    formData.append('action', 'record_payment');

    try {
        const res = await fetch('api/manage_payments.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Payment Recorded!', data.message);
            } else {
                alert(data.message);
            }
            setTimeout(() => window.location.reload(), 1200);
        } else {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Recording Failed', data.message);
            } else {
                alert(data.message);
            }
            btn.disabled = false;
            btn.innerHTML = '<span>Confirm & Record</span>';
        }
    } catch (err) {
        console.error('Error recording payment:', err);
        alert('Server communication error.');
        btn.disabled = false;
        btn.innerHTML = '<span>Confirm & Record</span>';
    }
}

// --- OFFICIAL PAYMENT VOUCHER MODAL ---
async function openVoucher(paymentId) {
    try {
        const res = await fetch(`api/manage_payments.php?action=get_payment_voucher&payment_id=${paymentId}`);
        const data = await res.json();

        if (!data.success) {
            alert(data.message || 'Error loading voucher.');
            return;
        }

        const v = data.voucher;
        const arBtn = document.getElementById('btnIssueAR');
        if (arBtn) arBtn.href = 'receipts.php?from_payment=' + paymentId;
        document.getElementById('vCode').innerText = v.payment_code;
        document.getElementById('vDate').innerText = v.payment_date;
        document.getElementById('vClient').innerText = v.client_name;
        document.getElementById('vAddress').innerText = v.site_address;
        document.getElementById('vContact').innerText = v.client_phone;
        document.getElementById('vProject').innerText = v.project_code;
        document.getElementById('vSystem').innerText = v.system_spec;
        document.getElementById('vProjBalance').innerText = '₱' + v.formatted_current_balance;
        document.getElementById('vAmount').innerText = '₱' + v.formatted_amount;
        document.getElementById('vAmountWords').innerText = v.amount_in_words;
        document.getElementById('vMilestone').innerText = v.milestone_name;
        document.getElementById('vMethod').innerText = `${v.payment_method} (${v.bank_name})`;
        document.getElementById('vRef').innerText = v.reference_number;
        document.getElementById('vTax').innerText = (v.withholding_tax_amount > 0 ? `-₱${v.formatted_withholding_tax} (${v.withholding_tax_rate}%)` : '₱0.00');
        document.getElementById('vNet').innerText = '₱' + v.formatted_net_amount;
        document.getElementById('vNotes').innerText = v.notes || 'Payment collected and verified against bank statement.';
        document.getElementById('vRecordedBy').innerText = v.recorded_by || 'Finance Officer';
        document.getElementById('vClientSig').innerText = v.client_name;

        document.getElementById('voucherModal').classList.remove('hidden');
        document.getElementById('voucherModal').classList.add('flex');
    } catch (err) {
        console.error('Error fetching voucher:', err);
    }
}

function closeVoucherModal() {
    document.getElementById('voucherModal').classList.add('hidden');
    document.getElementById('voucherModal').classList.remove('flex');
}

// --- STATEMENT OF ACCOUNT (SOA) MODAL ---
async function openSOA(projectId) {
    try {
        const res = await fetch(`api/manage_payments.php?action=get_statement_of_account&project_id=${projectId}`);
        const data = await res.json();

        if (!data.success) {
            alert(data.message || 'Error loading Statement of Account.');
            return;
        }

        const soa = data.soa;
        document.getElementById('soaNumber').innerText = soa.statement_no;
        document.getElementById('soaDate').innerText = soa.statement_date;
        document.getElementById('soaClient').innerText = soa.client_name;
        document.getElementById('soaAddress').innerText = soa.site_address;
        document.getElementById('soaPhone').innerText = soa.client_phone;
        document.getElementById('soaProject').innerText = soa.project_code;
        document.getElementById('soaCapacity').innerText = soa.system_capacity;
        document.getElementById('soaAging').innerText = `${soa.aging_bucket} (${soa.days_outstanding}d)`;
        document.getElementById('soaContractAmt').innerText = '₱' + soa.formatted_contract_amount;
        document.getElementById('soaTotalPaid').innerText = '₱' + soa.formatted_total_paid;
        document.getElementById('soaBalanceDue').innerText = '₱' + soa.formatted_balance_amount;

        // Milestones
        const mContainer = document.getElementById('soaMilestonesList');
        mContainer.innerHTML = soa.milestones.map(m => {
            const isSettled = m.status === 'Settled';
            return `
                <div class="flex items-center justify-between p-2.5 rounded-xl border ${isSettled ? 'bg-emerald-50/40 border-emerald-200' : 'bg-slate-50 border-slate-200'}">
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full ${isSettled ? 'bg-emerald-500 text-white' : 'bg-slate-300 text-slate-700'} flex items-center justify-center text-[9px] font-black">
                            ${isSettled ? '✓' : '•'}
                        </span>
                        <span class="font-bold text-slate-800 text-xs">${m.title}</span>
                    </div>
                    <div class="text-right">
                        <span class="font-black text-slate-900 text-xs">₱${m.amount.toLocaleString('en-US', {minimumFractionDigits: 2})}</span>
                        <span class="ml-2 text-[10px] font-bold ${isSettled ? 'text-emerald-600' : 'text-amber-600'}">${m.status}</span>
                    </div>
                </div>
            `;
        }).join('');

        // Payments Table
        const pTable = document.getElementById('soaPaymentsTableBody');
        if (!soa.payments || soa.payments.length === 0) {
            pTable.innerHTML = `<tr><td colspan="6" class="p-4 text-center text-slate-400 font-bold">No payments recorded yet for this project.</td></tr>`;
        } else {
            pTable.innerHTML = soa.payments.map(p => `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="py-2 px-3 font-bold text-slate-600">${p.payment_date}</td>
                    <td class="py-2 px-3 font-mono font-bold text-[#0091ea]">${p.payment_code}</td>
                    <td class="py-2 px-3 font-medium text-slate-800">${p.milestone_name}</td>
                    <td class="py-2 px-3 text-slate-600">${p.payment_method}</td>
                    <td class="py-2 px-3 font-mono text-slate-500">${p.reference_number}</td>
                    <td class="py-2 px-3 text-right font-black text-emerald-600">₱${p.formatted_amount}</td>
                </tr>
            `).join('');
        }

        document.getElementById('soaModal').classList.remove('hidden');
        document.getElementById('soaModal').classList.add('flex');

    } catch (err) {
        console.error('Error fetching SOA:', err);
    }
}

function closeSOAModal() {
    document.getElementById('soaModal').classList.add('hidden');
    document.getElementById('soaModal').classList.remove('flex');
}

// --- VOID PAYMENT LOGIC ---
async function confirmVoidPayment(paymentId, paymentCode, amount) {
    const reason = prompt(`Are you sure you want to VOID payment ${paymentCode} (₱${amount.toLocaleString()})?\n\nThis will restore the outstanding balance on the tied solar project and remove it from revenue totals.\n\nEnter void reason:`);
    if (!reason) return;

    try {
        const formData = new FormData();
        formData.append('action', 'void_payment');
        formData.append('payment_id', paymentId);
        formData.append('reason', reason);

        const res = await fetch('api/manage_payments.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Payment Voided', data.message);
            } else {
                alert(data.message);
            }
            setTimeout(() => window.location.reload(), 1000);
        } else {
            alert(data.message || 'Error voiding payment.');
        }
    } catch (err) {
        console.error('Error voiding payment:', err);
    }
}

// --- EXPORT TO CSV ---
function exportPaymentsCSV() {
    window.location.href = 'data:text/csv;charset=utf-8,' + encodeURIComponent(generatePaymentsCSV());
}

function generatePaymentsCSV() {
    const rows = [
        ['Payment Code', 'Date', 'Client Name', 'Project Code', 'Milestone', 'Method', 'Bank', 'Reference No', 'Gross Amount', 'Withholding Tax', 'Net Amount', 'Status']
    ];
    document.querySelectorAll('#paymentsTable .ledger-row').forEach(row => {
        const cells = Array.from(row.querySelectorAll('td')).map(td => `"${td.innerText.replace(/"/g, '""').trim()}"`);
        if (cells.length > 0) {
            rows.push(cells);
        }
    });
    return rows.map(e => e.join(',')).join('\n');
}

function exportAgingCSV() {
    const rows = [
        ['Project Code', 'Client Name', 'System Size', 'Contract Value', 'Total Paid', 'Balance Due', 'Collection %', 'Aging Bracket']
    ];
    document.querySelectorAll('#agingTable .aging-row').forEach(row => {
        const cells = Array.from(row.querySelectorAll('td')).slice(0, 7).map(td => `"${td.innerText.replace(/"/g, '""').trim()}"`);
        if (cells.length > 0) {
            rows.push(cells);
        }
    });
    const blob = new Blob([rows.map(e => e.join(',')).join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `SolarFlow_Receivables_Aging_${new Date().toISOString().slice(0,10)}.csv`;
    link.click();
}
</script>

<style>
@media print {
    body * {
        visibility: hidden;
    }
    #voucherPrintArea, #voucherPrintArea *, #soaPrintArea, #soaPrintArea * {
        visibility: visible;
    }
    #voucherModal, #soaModal {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        height: auto;
        background: transparent !important;
        padding: 0;
    }
    .no-print {
        display: none !important;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>

