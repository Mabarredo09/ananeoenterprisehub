<?php
// admin/margin_matrix.php
// Project Financial Health & Margin Matrix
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
$pageTitle = 'Project Financial Health & Margin Matrix';

// 1. Fetch Projects & Compute Financial Margin Metrics
$pRes = $conn->query("
    SELECT id, project_code, quote_number, client_name, system_size_kwp, system_type, 
           contract_amount, downpayment_amount, balance_amount, expenses_amount, 
           target_install_date, status, current_stage, stage_name
    FROM solar_projects 
    ORDER BY created_at DESC
");

$projectsList = [];
$totalContractPortfolio = 0.0;
$totalCollectedRealized = 0.0;
$totalBomExpenses = 0.0;
$totalAccountsReceivable = 0.0;
$outstandingCount = 0;
$fullyPaidCount = 0;

if ($pRes) {
    while ($p = $pRes->fetch_assoc()) {
        $cVal = (float)$p['contract_amount'];
        $bal = (float)$p['balance_amount'];
        $exp = (float)$p['expenses_amount'];
        $coll = max(0, $cVal - $bal);
        $netProfit = $coll - $exp;
        $profitMargin = ($coll > 0) ? ($netProfit / $coll) * 100 : 0;
        $pctCollected = ($cVal > 0) ? ($coll / $cVal) * 100 : 0;

        $p['collected'] = $coll;
        $p['net_profit'] = $netProfit;
        $p['profit_margin'] = $profitMargin;
        $p['pct_collected'] = $pctCollected;

        $totalContractPortfolio += $cVal;
        $totalCollectedRealized += $coll;
        $totalBomExpenses += $exp;
        $totalAccountsReceivable += $bal;

        if ($bal > 0) {
            $outstandingCount++;
        } else {
            $fullyPaidCount++;
        }

        $projectsList[] = $p;
    }
}

$netPortfolioProfit = $totalCollectedRealized - $totalBomExpenses;
$overallMargin = ($totalCollectedRealized > 0) ? ($netPortfolioProfit / $totalCollectedRealized) * 100 : 0;
$overallCollectionRate = ($totalContractPortfolio > 0) ? ($totalCollectedRealized / $totalContractPortfolio) * 100 : 0;

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. BREADCRUMBS & RECIPROCAL MODULE TABS        -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-1">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-500">Finance & Compliance</span>
                <span>/</span>
                <span class="text-[#0091ea] font-black uppercase tracking-wider">Margin Matrix</span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Project Financial Health & Margin Matrix</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-blue-500/10 text-[#0091ea] border border-blue-500/20">
                    SolarFlow EPC
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl leading-relaxed">
                Project-tied contracts, collected progress billings, direct BOM hardware disbursements, accounts receivable, and realized profit margins.
            </p>
        </div>

        <!-- Reciprocal Navigation & Action Buttons -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Tabs -->
            <div class="inline-flex p-1 bg-slate-100 rounded-xl border border-slate-200/80 shadow-inner">
                <a href="general_ledger.php" class="px-3.5 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center gap-1.5 transition-all">
                    <svg class="w-3.5 h-3.5 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                    <span>General Ledger</span>
                </a>
                <a href="margin_matrix.php" class="px-3.5 py-1.5 rounded-lg text-xs font-black text-slate-900 bg-white shadow-xs border border-slate-200/60 flex items-center gap-1.5 transition-all">
                    <svg class="w-3.5 h-3.5 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                    <span>Margin Matrix</span>
                </a>
            </div>

            <!-- Payments Button -->
            <a href="payments.php" class="px-3.5 py-2.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 rounded-xl text-xs font-bold border border-emerald-200 transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                <span>Payments</span>
            </a>

            <!-- Export CSV -->
            <button onclick="exportMarginCSV()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-xs transition-all flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                <span>Export CSV</span>
            </button>

            <!-- Primary Gradient Action Button -->
            <button onclick="openRecordModal()" class="px-4 py-2.5 bg-gradient-to-r from-[#00c853] via-emerald-500 to-[#0091ea] hover:opacity-95 text-white rounded-xl text-xs font-black shadow-lg shadow-green-500/10 transition-all flex items-center gap-2 hover:-translate-y-0.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ Record Entry</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. FOUR TOP FINANCIAL KPI CARDS               -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- 1. Total Contract Portfolio Value -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden group hover:border-blue-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Contract Value</span>
                <div class="w-8 h-8 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    ₱
                </div>
            </div>
            <div class="text-2xl font-black text-slate-800 tracking-tight">₱<?php echo number_format($totalContractPortfolio, 2); ?></div>
            <div class="mt-2 flex items-center justify-between text-xs">
                <span class="text-[#0091ea] font-bold"><?php echo count($projectsList); ?> Linked Projects</span>
                <span class="text-slate-400 text-[10px]">Portfolio</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-[#0091ea] to-indigo-600"></div>
        </div>

        <!-- 2. Total Collected Realized -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden group hover:border-emerald-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Collected to Date</span>
                <span class="px-2 py-0.5 rounded text-[10px] font-black bg-emerald-50 text-emerald-600">
                    <?php echo number_format($overallCollectionRate, 1); ?>% Realized
                </span>
            </div>
            <div class="text-2xl font-black text-emerald-600 tracking-tight">₱<?php echo number_format($totalCollectedRealized, 2); ?></div>
            <div class="mt-2 flex items-center justify-between text-xs">
                <span class="text-emerald-600 font-bold"><?php echo $fullyPaidCount; ?> Fully Paid</span>
                <span class="text-slate-400 text-[10px]">Downpayments & Billing</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-400 to-[#00c853]"></div>
        </div>

        <!-- 3. Total Direct BOM Material Costs -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden group hover:border-rose-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Direct BOM Costs</span>
                <div class="w-8 h-8 rounded-xl bg-rose-50 text-rose-500 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-rose-600 tracking-tight">₱<?php echo number_format($totalBomExpenses, 2); ?></div>
            <div class="mt-2 flex items-center justify-between text-xs">
                <span class="text-rose-500 font-bold">Net Profit: ₱<?php echo number_format($netPortfolioProfit, 2); ?></span>
                <span class="text-slate-400 text-[10px]">Materials & Labor</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-rose-400 to-rose-600"></div>
        </div>

        <!-- 4. Outstanding Accounts Receivable -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden group hover:border-amber-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Accounts Receivable</span>
                <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-amber-600 tracking-tight">₱<?php echo number_format($totalAccountsReceivable, 2); ?></div>
            <div class="mt-2 flex items-center justify-between text-xs">
                <span class="text-amber-600 font-bold"><?php echo $outstandingCount; ?> Projects Pending</span>
                <span class="text-slate-400 text-[10px]">Uncollected Balance</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-400 to-amber-600"></div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. PROJECT FINANCIAL HEALTH MATRIX             -->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-slate-50/50">
            <div>
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                    Project Financial Health & Margin Matrix
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Project-tied contracts, collected downpayment/progress billing, direct material expenses, and gross margin.</p>
            </div>

            <!-- Filter Controls -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Search -->
                <div class="relative">
                    <input type="text" id="marginSearch" onkeyup="filterMarginTable()" placeholder="Search project, client..." class="pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30 w-44 sm:w-56">
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </div>

                <!-- Status Selector -->
                <select id="marginStatusFilter" onchange="filterMarginTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <option value="ALL">All Projects</option>
                    <option value="OUTSTANDING">Outstanding Balance</option>
                    <option value="PAID">Fully Paid</option>
                    <option value="Active">Active Installations</option>
                    <option value="Completed">Completed Turnover</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table id="marginTable" class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100/70 border-b border-slate-200/80 text-[10px] font-black uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Project & Client</th>
                        <th class="py-3 px-4">System Spec</th>
                        <th class="py-3 px-4 text-right">Contract Value</th>
                        <th class="py-3 px-4 text-right">Collected</th>
                        <th class="py-3 px-4 text-right">Direct BOM Expenses</th>
                        <th class="py-3 px-4 text-right">Balance Due</th>
                        <th class="py-3 px-4 text-right">Net Profit / Margin</th>
                        <th class="py-3 px-4 text-center">Collection Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    <?php if (empty($projectsList)): ?>
                        <tr>
                            <td colspan="9" class="p-8 text-center text-slate-400 font-bold">
                                No active projects found. Convert quotes in the Solar Quotations module to generate project ledgers.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($projectsList as $prj): 
                            $isPaid = (float)$prj['balance_amount'] <= 0;
                            $searchStr = strtolower(htmlspecialchars($prj['project_code'] . ' ' . $prj['client_name'] . ' ' . $prj['quote_number'] . ' ' . $prj['system_type']));
                        ?>
                            <tr class="hover:bg-slate-50/80 transition-colors margin-row" 
                                data-status="<?php echo htmlspecialchars($prj['status']); ?>" 
                                data-balance="<?php echo $isPaid ? 'PAID' : 'OUTSTANDING'; ?>" 
                                data-search="<?php echo $searchStr; ?>">
                                <td class="py-3.5 px-4">
                                    <div class="font-black text-slate-800 text-xs flex items-center gap-1.5">
                                        <a href="projects.php" class="hover:text-[#0091ea] transition-colors"><?php echo htmlspecialchars($prj['project_code']); ?></a>
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold <?php echo $prj['status'] === 'Completed' ? 'bg-emerald-50 text-emerald-600' : 'bg-blue-50 text-[#0091ea]'; ?>">
                                            <?php echo htmlspecialchars($prj['status']); ?>
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 truncate max-w-[200px]"><?php echo htmlspecialchars($prj['client_name']); ?></div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-slate-700"><?php echo htmlspecialchars($prj['system_size_kwp']); ?> kWp</div>
                                    <div class="text-[10px] text-slate-400"><?php echo htmlspecialchars($prj['system_type']); ?></div>
                                </td>
                                <td class="py-3.5 px-4 text-right font-black text-slate-800">
                                    ₱<?php echo number_format((float)$prj['contract_amount'], 2); ?>
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-emerald-600">
                                    ₱<?php echo number_format($prj['collected'], 2); ?>
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-rose-600">
                                    ₱<?php echo number_format((float)$prj['expenses_amount'], 2); ?>
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-amber-600">
                                    ₱<?php echo number_format((float)$prj['balance_amount'], 2); ?>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <div class="font-bold <?php echo $prj['net_profit'] >= 0 ? 'text-slate-800' : 'text-rose-600'; ?>">
                                        ₱<?php echo number_format($prj['net_profit'], 2); ?>
                                    </div>
                                    <div class="text-[10px] font-black <?php echo $prj['profit_margin'] >= 0 ? 'text-emerald-600' : 'text-rose-600'; ?>">
                                        <?php echo number_format($prj['profit_margin'], 1); ?>% Margin
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <div class="w-28 mx-auto">
                                        <div class="flex items-center justify-between text-[10px] font-black text-slate-500 mb-1">
                                            <span><?php echo number_format($prj['pct_collected'], 0); ?>%</span>
                                            <span class="<?php echo $isPaid ? 'text-emerald-600 font-black' : 'text-slate-400'; ?>">
                                                <?php echo $isPaid ? 'Fully Paid' : 'Outstanding'; ?>
                                            </span>
                                        </div>
                                        <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                                            <div class="h-full bg-gradient-to-r from-[#00c853] to-[#0091ea] rounded-full" style="width: <?php echo min(100, $prj['pct_collected']); ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <button onclick="recordForProject(<?php echo $prj['id']; ?>, '<?php echo htmlspecialchars($prj['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($prj['client_name'])); ?>')" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] transition-colors">
                                        + Entry
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Margin Pagination Bar -->
        <div id="marginPaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="marginPagStart" class="font-bold text-slate-800">0</span> to <span id="marginPagEnd" class="font-bold text-slate-800">0</span> of <span id="marginPagTotal" class="font-bold text-slate-800">0</span> projects
            </div>
            <div class="flex items-center gap-1">
                <button id="marginPagPrevBtn" onclick="changeMarginPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="marginPagNumbers" class="flex gap-1"></div>
                <button id="marginPagNextBtn" onclick="changeMarginPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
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
        <!-- Modal Header -->
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#0091ea]"></span>
                    Record Project Financial Entry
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
                    <span>Save Entry</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                </button>
            </div>
        </form>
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

function recordForProject(projId, projCode, clientName) {
    openRecordModal();
    const sel = document.getElementById('modalProjectId');
    sel.value = projId;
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
                title: 'Entry Saved',
                message: data.message || 'Transaction successfully recorded and project balance updated.',
                onConfirm: () => window.location.reload()
            });
        } else {
            AnaneAlert.error({
                title: 'Error Logging Entry',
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
        btn.innerHTML = 'Save Entry';
    }
}

// Filter margin table by search and status with pagination
let marginCurrentPage = 1;
const marginRowsPerPage = 10;
let matchingMarginRows = [];

function filterMarginTable() {
    marginCurrentPage = 1;
    applyMarginPagination();
}

function applyMarginPagination() {
    const search = (document.getElementById('marginSearch')?.value || '').toLowerCase();
    const statusFilter = document.getElementById('marginStatusFilter')?.value || 'ALL';
    const allRows = Array.from(document.querySelectorAll('.margin-row'));

    matchingMarginRows = allRows.filter(row => {
        const rowStatus = row.getAttribute('data-status');
        const rowBalance = row.getAttribute('data-balance');
        const rowSearch = row.getAttribute('data-search') || '';

        let matchStatus = true;
        if (statusFilter === 'OUTSTANDING') {
            matchStatus = (rowBalance === 'OUTSTANDING');
        } else if (statusFilter === 'PAID') {
            matchStatus = (rowBalance === 'PAID');
        } else if (statusFilter !== 'ALL') {
            matchStatus = (rowStatus === statusFilter);
        }

        const matchSearch = (search === '' || rowSearch.includes(search));
        return matchStatus && matchSearch;
    });

    const total = matchingMarginRows.length;
    const totalPages = Math.ceil(total / marginRowsPerPage) || 1;
    if (marginCurrentPage > totalPages) marginCurrentPage = totalPages;
    if (marginCurrentPage < 1) marginCurrentPage = 1;

    allRows.forEach(r => r.style.display = 'none');

    const start = (marginCurrentPage - 1) * marginRowsPerPage;
    const end = Math.min(start + marginRowsPerPage, total);

    for (let i = start; i < end; i++) {
        if (matchingMarginRows[i]) {
            matchingMarginRows[i].style.display = '';
        }
    }

    // Update Pagination Bar
    const pagStart = document.getElementById('marginPagStart');
    const pagEnd = document.getElementById('marginPagEnd');
    const pagTotal = document.getElementById('marginPagTotal');
    const prevBtn = document.getElementById('marginPagPrevBtn');
    const nextBtn = document.getElementById('marginPagNextBtn');

    if (pagStart) pagStart.textContent = total > 0 ? (start + 1) : 0;
    if (pagEnd) pagEnd.textContent = end;
    if (pagTotal) pagTotal.textContent = total;

    if (prevBtn) prevBtn.disabled = (marginCurrentPage <= 1);
    if (nextBtn) nextBtn.disabled = (marginCurrentPage >= totalPages || total === 0);

    renderMarginPaginationButtons(totalPages);
}

function changeMarginPage(delta) {
    marginCurrentPage += delta;
    applyMarginPagination();
}

function setMarginPage(page) {
    marginCurrentPage = page;
    applyMarginPagination();
}

function renderMarginPaginationButtons(totalPages) {
    const container = document.getElementById('marginPagNumbers');
    if (!container) return;
    container.innerHTML = '';

    if (totalPages <= 1) return;

    let startPage = Math.max(1, marginCurrentPage - 2);
    let endPage = Math.min(totalPages, startPage + 4);
    if (endPage - startPage < 4) {
        startPage = Math.max(1, endPage - 4);
    }

    for (let i = startPage; i <= endPage; i++) {
        const btn = document.createElement('button');
        btn.textContent = i;
        btn.onclick = () => setMarginPage(i);
        btn.className = `w-8 h-8 rounded-lg font-bold text-xs flex items-center justify-center transition-colors ${
            i === marginCurrentPage 
                ? 'bg-[#0091ea] text-white shadow-sm' 
                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
        }`;
        container.appendChild(btn);
    }
}

// CSV Export
function exportMarginCSV() {
    const rows = document.querySelectorAll('#marginTable tr');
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
    link.setAttribute("download", `ananeo_project_margin_matrix_${new Date().toISOString().slice(0,10)}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Initialize categories and pagination on load
document.addEventListener('DOMContentLoaded', () => {
    updateCategories();
    applyMarginPagination();
});
</script>

<?php require_once 'includes/footer.php'; ?>

