<?php
// admin/general_ledger.php
// Financial Cashflow & General Ledger - ANANEO Solar Hub
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
ensureSolarWorkflowSchema($conn);
$pageTitle = 'General Ledger & Financial Cashflow';

// 1. Fetch Financial Cashflow Totals
$incRes = $conn->query("SELECT COALESCE(SUM(amount), 0) AS total_income, COUNT(*) AS count_income FROM bookkeeping_records WHERE transaction_type = 'Income'");
$incRow = $incRes ? $incRes->fetch_assoc() : ['total_income' => 0, 'count_income' => 0];
$totalIncome = (float)$incRow['total_income'];
$countIncome = (int)$incRow['count_income'];

$expRes = $conn->query("SELECT COALESCE(SUM(amount), 0) AS total_expense, COUNT(*) AS count_expense FROM bookkeeping_records WHERE transaction_type = 'Expense'");
$expRow = $expRes ? $expRes->fetch_assoc() : ['total_expense' => 0, 'count_expense' => 0];
$totalExpense = (float)$expRow['total_expense'];
$countExpense = (int)$expRow['count_expense'];

$netCashflow = $totalIncome - $totalExpense;
$marginPercent = ($totalIncome > 0) ? ($netCashflow / $totalIncome) * 100 : 0;
$totalTransactions = $countIncome + $countExpense;

// 2. Compute Running Cash Balance chronologically (oldest to newest)
$chronQuery = $conn->query("SELECT id, transaction_type, amount FROM bookkeeping_records ORDER BY transaction_date ASC, id ASC");
$runningBalanceMap = [];
$runningSum = 0.0;
if ($chronQuery) {
    while ($cr = $chronQuery->fetch_assoc()) {
        if ($cr['transaction_type'] === 'Income') {
            $runningSum += (float)$cr['amount'];
        } else {
            $runningSum -= (float)$cr['amount'];
        }
        $runningBalanceMap[$cr['id']] = $runningSum;
    }
}

// 3. Fetch Projects for modal selector
$pRes = $conn->query("SELECT id, project_code, client_name, balance_amount FROM solar_projects ORDER BY created_at DESC");
$projectsList = [];
if ($pRes) {
    while ($p = $pRes->fetch_assoc()) {
        $projectsList[] = $p;
    }
}

// 4. Fetch Bookkeeping Ledger Transactions (latest first)
$txRes = $conn->query("
    SELECT b.*, p.system_size_kwp, p.system_type 
    FROM bookkeeping_records b 
    LEFT JOIN solar_projects p ON b.project_id = p.id 
    ORDER BY b.transaction_date DESC, b.id DESC
");
$transactions = [];
$distinctCategories = [];
if ($txRes) {
    while ($t = $txRes->fetch_assoc()) {
        $t['running_balance'] = $runningBalanceMap[$t['id']] ?? 0.0;
        $transactions[] = $t;
        if (!empty($t['category']) && !in_array($t['category'], $distinctCategories)) {
            $distinctCategories[] = $t['category'];
        }
    }
}
sort($distinctCategories);

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. BREADCRUMBS & ACTION TOOLBAR                -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-1">
        <div>
            <!-- Breadcrumbs matching System Standard -->
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-500">Finance & Compliance</span>
                <span>/</span>
                <span class="text-[#00c853] font-black uppercase tracking-wider">General Ledger</span>
            </div>

            <!-- Page Title & SolarFlow Badge -->
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                    Financial Cashflow & General Ledger
                </h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-500/10 text-[#00c853] border border-emerald-500/20">
                    SolarFlow Treasury
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl leading-relaxed">
                Chronological double-entry cashflow records, client downpayments, milestone billing receipts, hardware disbursements, and reconciled cash positions.
            </p>
        </div>

        <!-- Action Toolbar Matching System Theme -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Reciprocal Module Switcher (Clean Vector Icons, No Emojis) -->
            <div class="inline-flex p-1 bg-slate-100 rounded-xl border border-slate-200/80 shadow-inner">
                <a href="general_ledger.php" class="px-3.5 py-1.5 rounded-lg text-xs font-black text-slate-900 bg-white shadow-xs border border-slate-200/60 flex items-center gap-1.5 transition-all">
                    <svg class="w-3.5 h-3.5 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                    <span>General Ledger</span>
                </a>
                <a href="margin_matrix.php" class="px-3.5 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center gap-1.5 transition-all">
                    <svg class="w-3.5 h-3.5 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                    <span>Margin Matrix</span>
                </a>
            </div>

            <!-- Payment Collections Link -->
            <a href="payments.php" class="px-3.5 py-2.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 rounded-xl text-xs font-bold border border-emerald-200 transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                <span>Payments</span>
            </a>

            <!-- Export CSV -->
            <button onclick="exportLedgerCSV()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-xs transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                <span>Export CSV</span>
            </button>

            <!-- Primary Gradient Action Button -->
            <button onclick="openRecordModal()" class="px-4 py-2.5 bg-gradient-to-r from-[#00c853] via-emerald-500 to-[#0091ea] hover:opacity-95 text-white rounded-xl text-xs font-black shadow-lg shadow-green-500/10 transition-all flex items-center gap-2 hover:-translate-y-0.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ Record Transaction</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. FOUR HIGH-IMPACT FINANCIAL KPI CARDS        -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- CARD 1: Total Revenue Inflows -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-emerald-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Revenue Inflows</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-black text-sm">
                    ₱
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono">
                ₱<?php echo number_format($totalIncome, 2); ?>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-emerald-600 font-bold flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" /></svg>
                    <?php echo $countIncome; ?> Payment Records
                </span>
                <span class="text-slate-400 text-[10px] font-bold">Realized Inflows</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-400 to-[#00c853]"></div>
        </div>

        <!-- CARD 2: Total Direct Outflows -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-rose-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Direct Outflows</span>
                <div class="w-8 h-8 rounded-xl bg-rose-50 text-rose-500 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-rose-600 tracking-tight font-mono">
                ₱<?php echo number_format($totalExpense, 2); ?>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-rose-500 font-bold"><?php echo $countExpense; ?> Outflows</span>
                <span class="text-slate-400 text-[10px] font-bold">BOM, Labor & DU</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-rose-400 to-rose-600"></div>
        </div>

        <!-- CARD 3: Net Cashflow Realized -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-blue-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Net Realized Cashflow</span>
                <span class="px-2 py-0.5 rounded text-[10px] font-black <?php echo $netCashflow >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'; ?>">
                    <?php echo number_format($marginPercent, 1); ?>% Net
                </span>
            </div>
            <div class="text-2xl sm:text-3xl font-black font-mono tracking-tight <?php echo $netCashflow >= 0 ? 'text-[#0091ea]' : 'text-rose-600'; ?>">
                ₱<?php echo number_format($netCashflow, 2); ?>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-slate-500 font-medium">Operating Cash Balance</span>
                <span class="text-slate-400 text-[10px] font-bold">Net Cash</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-[#0091ea] to-indigo-600"></div>
        </div>

        <!-- CARD 4: Total Recorded Transactions -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-purple-300 transition-all duration-300 hover:-translate-y-0.5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Recorded Entries</span>
                <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight font-mono">
                <?php echo number_format($totalTransactions); ?>
            </div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-slate-600 font-bold"><?php echo $countIncome; ?> In / <?php echo $countExpense; ?> Out</span>
                <span class="text-slate-400 text-[10px] font-bold">Audited Vouchers</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-400 to-indigo-500"></div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. FINANCIAL CASHFLOW & GENERAL LEDGER TABLE   -->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <!-- Filter Toolbar -->
        <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-slate-50/50">
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                    Financial Cashflow & General Ledger
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Chronological record of project client payments, hardware procurement expenses, and running cash balances.</p>
            </div>

            <!-- Filter Controls Group -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Segmented Type Selector -->
                <div class="inline-flex p-0.5 bg-slate-200/60 rounded-xl text-xs font-bold text-slate-600">
                    <button type="button" onclick="setTypeFilter('ALL')" id="tabFilterAll" class="px-3 py-1.5 rounded-lg text-slate-900 bg-white shadow-xs transition-all">
                        All <span class="font-mono text-[10px] text-slate-400">(<?php echo $totalTransactions; ?>)</span>
                    </button>
                    <button type="button" onclick="setTypeFilter('Income')" id="tabFilterIncome" class="px-3 py-1.5 rounded-lg hover:text-slate-900 transition-all">
                        Inflows <span class="font-mono text-[10px] text-emerald-600">(<?php echo $countIncome; ?>)</span>
                    </button>
                    <button type="button" onclick="setTypeFilter('Expense')" id="tabFilterExpense" class="px-3 py-1.5 rounded-lg hover:text-slate-900 transition-all">
                        Outflows <span class="font-mono text-[10px] text-rose-500">(<?php echo $countExpense; ?>)</span>
                    </button>
                </div>

                <!-- Search Input -->
                <div class="relative">
                    <input type="text" id="ledgerSearch" onkeyup="filterLedgerTable()" placeholder="Search reference, project, client..." class="pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 w-48 sm:w-60">
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </div>

                <!-- Category Selector -->
                <select id="categoryFilter" onchange="filterLedgerTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="ALL">All Categories</option>
                    <?php foreach ($distinctCategories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                    <?php endforeach; ?>
                </select>

                <!-- Period Selector -->
                <select id="periodFilter" onchange="filterLedgerTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="ALL">All Time</option>
                    <option value="THIS_MONTH">This Month</option>
                    <option value="LAST_MONTH">Last Month</option>
                    <option value="THIS_YEAR">This Year (<?php echo date('Y'); ?>)</option>
                </select>
            </div>
        </div>

        <!-- Ledger Table -->
        <div class="overflow-x-auto">
            <table id="ledgerTable" class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100/70 border-b border-slate-200/80 text-[10px] font-black uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Ref #</th>
                        <th class="py-3 px-4">Type</th>
                        <th class="py-3 px-4">Project & Client</th>
                        <th class="py-3 px-4">Category</th>
                        <th class="py-3 px-4">Payment Method</th>
                        <th class="py-3 px-4 text-right">Amount</th>
                        <th class="py-3 px-4 text-right">Running Balance</th>
                        <th class="py-3 px-4 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="9" class="p-8 text-center text-slate-400 font-bold">
                                No financial transactions recorded yet. Click "+ Record Transaction" to log cashflow.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $tx): 
                            $isInc = $tx['transaction_type'] === 'Income';
                            $searchPayload = strtolower(htmlspecialchars(
                                ($tx['reference_number'] ?? '') . ' ' . 
                                ($tx['project_code'] ?? '') . ' ' . 
                                ($tx['client_name'] ?? '') . ' ' . 
                                ($tx['category'] ?? '') . ' ' . 
                                ($tx['payment_method'] ?? '') . ' ' . 
                                ($tx['notes'] ?? '')
                            ));
                            $dateRaw = $tx['transaction_date'];
                            $runningVal = (float)$tx['running_balance'];
                        ?>
                            <tr class="hover:bg-slate-50/80 transition-colors ledger-row" 
                                data-type="<?php echo $tx['transaction_type']; ?>" 
                                data-category="<?php echo htmlspecialchars($tx['category']); ?>" 
                                data-date="<?php echo $dateRaw; ?>" 
                                data-search="<?php echo $searchPayload; ?>">
                                
                                <!-- 1. Date -->
                                <td class="py-3.5 px-4 font-bold text-slate-600 whitespace-nowrap">
                                    <div class="font-mono text-slate-800"><?php echo date('M d, Y', strtotime($dateRaw)); ?></div>
                                    <div class="text-[10px] text-slate-400"><?php echo date('l', strtotime($dateRaw)); ?></div>
                                </td>

                                <!-- 2. Reference Number -->
                                <td class="py-3.5 px-4 font-mono font-bold text-slate-700 whitespace-nowrap">
                                    <?php if (!empty($tx['reference_number'])): ?>
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[11px] border border-slate-200">
                                            <?php echo htmlspecialchars($tx['reference_number']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-slate-400">-</span>
                                    <?php endif; ?>
                                </td>

                                <!-- 3. Type Badge -->
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black <?php echo $isInc ? 'bg-emerald-500/10 text-emerald-600 border border-emerald-500/20' : 'bg-rose-500/10 text-rose-600 border border-rose-500/20'; ?>">
                                        <?php echo $isInc ? '+ Income' : '- Expense'; ?>
                                    </span>
                                </td>

                                <!-- 4. Project & Client -->
                                <td class="py-3.5 px-4">
                                    <?php if (!empty($tx['project_code'])): ?>
                                        <div class="font-bold text-[#0091ea] flex items-center gap-1.5">
                                            <a href="projects.php" class="hover:underline"><?php echo htmlspecialchars($tx['project_code']); ?></a>
                                        </div>
                                        <div class="text-[11px] text-slate-500 truncate max-w-[200px]" title="<?php echo htmlspecialchars($tx['client_name'] ?? ''); ?>">
                                            <?php echo htmlspecialchars($tx['client_name'] ?? ''); ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-slate-400 font-medium">General Hub / Overhead</span>
                                    <?php endif; ?>
                                </td>

                                <!-- 5. Category -->
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[11px]">
                                        <?php echo htmlspecialchars($tx['category']); ?>
                                    </span>
                                </td>

                                <!-- 6. Payment Method -->
                                <td class="py-3.5 px-4 text-slate-600 font-medium whitespace-nowrap">
                                    <?php echo htmlspecialchars($tx['payment_method'] ?? 'Bank Transfer'); ?>
                                </td>

                                <!-- 7. Amount -->
                                <td class="py-3.5 px-4 text-right font-black text-sm <?php echo $isInc ? 'text-emerald-600' : 'text-rose-600'; ?> font-mono whitespace-nowrap">
                                    <?php echo $isInc ? '+' : '-'; ?>₱<?php echo number_format((float)$tx['amount'], 2); ?>
                                </td>

                                <!-- 8. Running Cash Balance -->
                                <td class="py-3.5 px-4 text-right font-mono font-bold text-xs text-slate-800 whitespace-nowrap">
                                    ₱<?php echo number_format($runningVal, 2); ?>
                                </td>

                                <!-- 9. Action -->
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <button type="button" 
                                            onclick='viewTransactionDetails(<?php echo json_encode($tx, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)' 
                                            class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] transition-colors">
                                        View
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Ledger Pagination Bar -->
        <div id="ledgerPaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="ledgerPagStart" class="font-bold text-slate-800">0</span> to <span id="ledgerPagEnd" class="font-bold text-slate-800">0</span> of <span id="ledgerPagTotal" class="font-bold text-slate-800">0</span> transactions
            </div>
            <div class="flex items-center gap-1">
                <button id="ledgerPagPrevBtn" onclick="changeLedgerPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="ledgerPagNumbers" class="flex gap-1"></div>
                <button id="ledgerPagNextBtn" onclick="changeLedgerPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Next
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 4. RECORD TRANSACTION MODAL                    -->
<!-- ============================================== -->
<div id="recordModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-xl w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Modal Header matching ANANEO Hub standard -->
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                    Record Ledger Transaction
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Log client project payment, milestone billing, or supplier/materials expense.</p>
            </div>
            <button onclick="closeRecordModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <form id="recordForm" onsubmit="handleRecordSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- 1. Transaction Type Toggle -->
            <div>
                <label class="block font-bold text-slate-700 mb-1.5 uppercase tracking-wider text-[10px]">Transaction Type</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="relative flex items-center justify-center p-3 rounded-xl border border-slate-200 cursor-pointer hover:border-emerald-500 transition-all text-center has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50/50 has-[:checked]:text-emerald-700 font-bold">
                        <input type="radio" name="transaction_type" value="Income" checked onchange="updateCategories()" class="sr-only">
                        <span class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            Income (Client Payment)
                        </span>
                    </label>
                    <label class="relative flex items-center justify-center p-3 rounded-xl border border-slate-200 cursor-pointer hover:border-rose-500 transition-all text-center has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50/50 has-[:checked]:text-rose-700 font-bold">
                        <input type="radio" name="transaction_type" value="Expense" onchange="updateCategories()" class="sr-only">
                        <span class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                            Expense (Cost / BOM)
                        </span>
                    </label>
                </div>
            </div>

            <!-- 2. Linked Project -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Tied Solar Project</label>
                <select id="modalProjectId" name="project_id" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="0">-- General / Non-Project Overhead --</option>
                    <?php foreach ($projectsList as $prj): ?>
                        <option value="<?php echo $prj['id']; ?>">
                            <?php echo htmlspecialchars($prj['project_code'] . ' - ' . $prj['client_name'] . ' (Bal: ₱' . number_format((float)$prj['balance_amount'], 2) . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 3. Category & Payment Method -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Category</label>
                    <select id="modalCategory" name="category" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <!-- Populated dynamically via JS -->
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Payment Method</label>
                    <select name="payment_method" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <option value="Bank Transfer">Bank Transfer / Wire</option>
                        <option value="Check">Check / PDC</option>
                        <option value="Cash">Cash</option>
                        <option value="GCash / Maya">GCash / Maya (E-Wallet)</option>
                        <option value="Internal Stock Issue">Internal Stock Issue</option>
                    </select>
                </div>
            </div>

            <!-- 4. Amount & Date -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Amount (PHP ₱) *</label>
                    <div class="relative">
                        <span class="absolute left-3 top-2.5 font-bold text-slate-400">₱</span>
                        <input type="number" step="0.01" name="amount" required placeholder="0.00" class="w-full pl-7 pr-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-black text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Transaction Date *</label>
                    <input type="date" name="transaction_date" required value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                </div>
            </div>

            <!-- 5. Reference Number -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Reference / Receipt / Check #</label>
                <input type="text" name="reference_number" placeholder="e.g. OR-2026-8819 or CHK-9901" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
            </div>

            <!-- 6. Notes / Memo -->
            <div>
                <label class="block font-bold text-slate-700 mb-1 uppercase tracking-wider text-[10px]">Notes & Description</label>
                <textarea name="notes" rows="2" placeholder="Optional notes regarding this transaction..." class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 resize-none"></textarea>
            </div>

            </div>

            <!-- Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-3 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeRecordModal()" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl font-bold transition-colors">
                    Cancel
                </button>
                <button type="submit" id="submitRecordBtn" class="px-5 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black rounded-xl shadow-lg shadow-green-500/10 transition-all flex items-center gap-2">
                    <span>Save Transaction</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- 5. VIEW TRANSACTION AUDIT DETAILS MODAL        -->
<!-- ============================================== -->
<div id="detailsModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200">
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                    Transaction Audit Details
                </h3>
                <p id="dtRefTitle" class="text-xs font-mono text-slate-400 mt-0.5">-</p>
            </div>
            <button type="button" onclick="closeDetailsModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <div class="p-6 space-y-4 text-xs">
            <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200/80 flex items-center justify-between">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Transaction Amount</span>
                    <div id="dtAmount" class="text-2xl font-black font-mono text-slate-900">₱0.00</div>
                </div>
                <div id="dtTypeBadge"></div>
            </div>

            <div class="grid grid-cols-2 gap-3 text-slate-600">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Date</span>
                    <span id="dtDate" class="font-mono font-bold text-slate-800 text-xs">--</span>
                </div>
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Payment Method</span>
                    <span id="dtChannel" class="font-bold text-slate-800 text-xs">--</span>
                </div>
            </div>

            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Category</span>
                <span id="dtCategory" class="font-bold text-slate-800 text-xs px-2.5 py-1 rounded-lg bg-slate-100 inline-block">--</span>
            </div>

            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Tied Solar Project</span>
                <div id="dtProject" class="font-bold text-[#0091ea] text-xs">--</div>
            </div>

            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Recorded By</span>
                <span id="dtRecordedBy" class="font-medium text-slate-700 text-xs">--</span>
            </div>

            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Notes & Memo</span>
                <p id="dtNotes" class="p-3 bg-slate-50 rounded-xl border border-slate-200/60 text-slate-700 text-xs whitespace-pre-wrap leading-relaxed font-medium">None provided.</p>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end">
            <button type="button" onclick="closeDetailsModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<script>
// Category lists
const incomeCategories = [
    'Client Downpayment',
    'Milestone Progress Billing (50%)',
    'Milestone Progress Billing (30%)',
    'Final Turnover Payment (20%)',
    'Net Metering Incentive / Rebate',
    'Consulting / Site Engineering Fee',
    'Other Client Revenue'
];

const expenseCategories = [
    'Solar Hardware & Materials (BOM)',
    'Field Crew Labor & Subcontracting',
    'Structural & Roof Mounting Hardware',
    'Permits, BIR & DU Inspection Fees',
    'Logistics, Hauling & Delivery',
    'Warranty Replacement & RMA',
    'Tools & Testing Equipment',
    'General Administrative Overhead'
];

let activeTypeFilter = 'ALL';

function updateCategories() {
    const isIncome = document.querySelector('input[name="transaction_type"]:checked').value === 'Income';
    const catSelect = document.getElementById('modalCategory');
    const list = isIncome ? incomeCategories : expenseCategories;
    catSelect.innerHTML = list.map(c => `<option value="${c}">${c}</option>`).join('');
}

function openRecordModal() {
    document.getElementById('recordModal').classList.remove('hidden');
    document.getElementById('recordModal').classList.add('flex');
    updateCategories();
}

function closeRecordModal() {
    document.getElementById('recordModal').classList.add('hidden');
    document.getElementById('recordModal').classList.remove('flex');
    document.getElementById('recordForm').reset();
}

function setTypeFilter(type) {
    activeTypeFilter = type;
    
    const tabs = {
        'ALL': document.getElementById('tabFilterAll'),
        'Income': document.getElementById('tabFilterIncome'),
        'Expense': document.getElementById('tabFilterExpense')
    };

    Object.keys(tabs).forEach(k => {
        if (!tabs[k]) return;
        if (k === type) {
            tabs[k].className = 'px-3 py-1.5 rounded-lg text-slate-900 bg-white shadow-xs font-bold transition-all';
        } else {
            tabs[k].className = 'px-3 py-1.5 rounded-lg hover:text-slate-900 transition-all';
        }
    });

    filterLedgerTable();
}

async function handleRecordSubmit(e) {
    e.preventDefault();
    const form = e.target;
    const btn = document.getElementById('submitRecordBtn');
    btn.disabled = true;
    btn.innerHTML = 'Saving...';

    const formData = new FormData(form);
    formData.append('action', 'add_bookkeeping_transaction');

    try {
        const res = await fetch('api/manage_project_flow.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            closeRecordModal();
            AnaneAlert.success({
                title: 'Transaction Logged',
                message: data.message || 'Transaction successfully recorded in financial ledger.',
                onConfirm: () => window.location.reload()
            });
        } else {
            AnaneAlert.error({
                title: 'Error Logging Transaction',
                message: data.message || 'Unable to record transaction.'
            });
        }
    } catch (err) {
        console.error(err);
        AnaneAlert.error({
            title: 'Network Error',
            message: 'A network error occurred while recording transaction.'
        });
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<span>Save Transaction</span>';
    }
}

// View Details Modal
function viewTransactionDetails(tx) {
    if (!tx) return;
    const isInc = tx.transaction_type === 'Income';
    
    document.getElementById('dtRefTitle').textContent = tx.reference_number || 'Voucher #' + tx.id;
    document.getElementById('dtAmount').textContent = (isInc ? '+' : '-') + '₱' + Number(tx.amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('dtAmount').className = 'text-2xl font-black font-mono ' + (isInc ? 'text-emerald-600' : 'text-rose-600');
    
    document.getElementById('dtTypeBadge').innerHTML = isInc 
        ? '<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-500/10 text-emerald-600 border border-emerald-500/20">+ Income (Receipt)</span>'
        : '<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-500/10 text-rose-600 border border-rose-500/20">- Expense (Disbursement)</span>';
    
    document.getElementById('dtDate').textContent = tx.transaction_date;
    document.getElementById('dtChannel').textContent = tx.payment_method || 'Bank Transfer';
    document.getElementById('dtCategory').textContent = tx.category;
    document.getElementById('dtProject').textContent = tx.project_code ? (tx.project_code + ' - ' + (tx.client_name || '')) : 'General Hub / Overhead';
    document.getElementById('dtRecordedBy').textContent = tx.recorded_by || 'Admin';
    document.getElementById('dtNotes').textContent = tx.notes && tx.notes.trim() ? tx.notes : 'None provided.';

    document.getElementById('detailsModal').classList.remove('hidden');
    document.getElementById('detailsModal').classList.add('flex');
}

function closeDetailsModal() {
    document.getElementById('detailsModal').classList.add('hidden');
    document.getElementById('detailsModal').classList.remove('flex');
}

// Client-side filtering & pagination
let ledgerCurrentPage = 1;
const ledgerRowsPerPage = 10;
let matchingLedgerRows = [];

function filterLedgerTable() {
    ledgerCurrentPage = 1;
    applyLedgerPagination();
}

function applyLedgerPagination() {
    const search = (document.getElementById('ledgerSearch')?.value || '').toLowerCase();
    const categoryFilter = document.getElementById('categoryFilter')?.value || 'ALL';
    const periodFilter = document.getElementById('periodFilter')?.value || 'ALL';
    const allRows = Array.from(document.querySelectorAll('.ledger-row'));

    const now = new Date();
    const curYear = now.getFullYear();
    const curMonth = String(now.getMonth() + 1).padStart(2, '0');
    const curMonthStr = `${curYear}-${curMonth}`;

    const prevMonthDate = new Date(now.getFullYear(), now.getMonth() - 1, 1);
    const prevYear = prevMonthDate.getFullYear();
    const prevMonth = String(prevMonthDate.getMonth() + 1).padStart(2, '0');
    const prevMonthStr = `${prevYear}-${prevMonth}`;

    matchingLedgerRows = allRows.filter(row => {
        const rowType = row.getAttribute('data-type');
        const rowCategory = row.getAttribute('data-category');
        const rowDate = row.getAttribute('data-date') || '';
        const rowSearch = row.getAttribute('data-search') || '';

        // Type match
        const matchType = (activeTypeFilter === 'ALL' || rowType === activeTypeFilter);

        // Category match
        const matchCategory = (categoryFilter === 'ALL' || rowCategory === categoryFilter);

        // Period match
        let matchPeriod = true;
        if (periodFilter === 'THIS_MONTH') {
            matchPeriod = rowDate.startsWith(curMonthStr);
        } else if (periodFilter === 'LAST_MONTH') {
            matchPeriod = rowDate.startsWith(prevMonthStr);
        } else if (periodFilter === 'THIS_YEAR') {
            matchPeriod = rowDate.startsWith(String(curYear));
        }

        // Search match
        const matchSearch = (search === '' || rowSearch.includes(search));

        return matchType && matchCategory && matchPeriod && matchSearch;
    });

    const total = matchingLedgerRows.length;
    const totalPages = Math.ceil(total / ledgerRowsPerPage) || 1;
    if (ledgerCurrentPage > totalPages) ledgerCurrentPage = totalPages;
    if (ledgerCurrentPage < 1) ledgerCurrentPage = 1;

    allRows.forEach(r => r.style.display = 'none');

    const start = (ledgerCurrentPage - 1) * ledgerRowsPerPage;
    const end = Math.min(start + ledgerRowsPerPage, total);

    for (let i = start; i < end; i++) {
        if (matchingLedgerRows[i]) {
            matchingLedgerRows[i].style.display = '';
        }
    }

    // Update Pagination Bar
    const pagStart = document.getElementById('ledgerPagStart');
    const pagEnd = document.getElementById('ledgerPagEnd');
    const pagTotal = document.getElementById('ledgerPagTotal');
    const prevBtn = document.getElementById('ledgerPagPrevBtn');
    const nextBtn = document.getElementById('ledgerPagNextBtn');

    if (pagStart) pagStart.textContent = total > 0 ? (start + 1) : 0;
    if (pagEnd) pagEnd.textContent = end;
    if (pagTotal) pagTotal.textContent = total;

    if (prevBtn) prevBtn.disabled = (ledgerCurrentPage <= 1);
    if (nextBtn) nextBtn.disabled = (ledgerCurrentPage >= totalPages || total === 0);

    renderLedgerPaginationButtons(totalPages);
}

function changeLedgerPage(delta) {
    ledgerCurrentPage += delta;
    applyLedgerPagination();
}

function setLedgerPage(page) {
    ledgerCurrentPage = page;
    applyLedgerPagination();
}

function renderLedgerPaginationButtons(totalPages) {
    const container = document.getElementById('ledgerPagNumbers');
    if (!container) return;
    container.innerHTML = '';

    if (totalPages <= 1) return;

    let startPage = Math.max(1, ledgerCurrentPage - 2);
    let endPage = Math.min(totalPages, startPage + 4);
    if (endPage - startPage < 4) {
        startPage = Math.max(1, endPage - 4);
    }

    for (let i = startPage; i <= endPage; i++) {
        const btn = document.createElement('button');
        btn.textContent = i;
        btn.onclick = () => setLedgerPage(i);
        btn.className = `w-8 h-8 rounded-lg font-bold text-xs flex items-center justify-center transition-colors ${
            i === ledgerCurrentPage 
                ? 'bg-[#0091ea] text-white shadow-sm' 
                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
        }`;
        container.appendChild(btn);
    }
}

// CSV Export
function exportLedgerCSV() {
    const rows = document.querySelectorAll('#ledgerTable tr');
    let csvContent = "data:text/csv;charset=utf-8,";
    
    rows.forEach(row => {
        if (row.style.display === 'none') return;
        const cols = row.querySelectorAll('th, td');
        const rowData = [];
        cols.forEach((col, idx) => {
            // Skip action column
            if (idx === cols.length - 1 && col.querySelector('button')) return;
            let text = col.innerText.replace(/(\r\n|\n|\r)/gm, ' ').replace(/"/g, '""').trim();
            rowData.push(`"${text}"`);
        });
        if (rowData.length > 0) {
            csvContent += rowData.join(',') + "\r\n";
        }
    });

    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", `ananeo_general_ledger_${new Date().toISOString().slice(0,10)}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Initialize on load
document.addEventListener('DOMContentLoaded', () => {
    updateCategories();
    applyLedgerPagination();
});
</script>

<?php require_once 'includes/footer.php'; ?>
