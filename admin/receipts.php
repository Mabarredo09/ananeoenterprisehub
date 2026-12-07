<?php
// admin/receipts.php
// Enterprise Acknowledgement Receipts Management & Generation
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

ensureSolarAcknowledgementReceiptsSchema($conn);

$pageTitle = 'Acknowledgement Receipts';

// -------------------------------------------------------------------------
// 1. FETCH SUMMARY KPIS
// -------------------------------------------------------------------------
$kpiRes = $conn->query("
    SELECT 
        COUNT(*) AS total_receipts,
        COALESCE(SUM(amount), 0) AS total_amount,
        COALESCE(SUM(CASE WHEN payment_mode = 'Cash' THEN amount ELSE 0 END), 0) AS cash_amount,
        COALESCE(SUM(CASE WHEN payment_mode = 'Cash' THEN 1 ELSE 0 END), 0) AS cash_count,
        COALESCE(SUM(CASE WHEN payment_mode != 'Cash' THEN amount ELSE 0 END), 0) AS non_cash_amount,
        COALESCE(SUM(CASE WHEN payment_mode != 'Cash' THEN 1 ELSE 0 END), 0) AS non_cash_count
    FROM solar_acknowledgement_receipts
    WHERE status != 'Cancelled'
");
$kpi = $kpiRes ? $kpiRes->fetch_assoc() : [
    'total_receipts' => 0,
    'total_amount' => 0,
    'cash_amount' => 0,
    'cash_count' => 0,
    'non_cash_amount' => 0,
    'non_cash_count' => 0
];

$totalReceipts = (int)$kpi['total_receipts'];
$totalAmount = (float)$kpi['total_amount'];
$cashAmount = (float)$kpi['cash_amount'];
$cashCount = (int)$kpi['cash_count'];
$nonCashAmount = (float)$kpi['non_cash_amount'];
$nonCashCount = (int)$kpi['non_cash_count'];

// -------------------------------------------------------------------------
// 2. FETCH ALL ACKNOWLEDGEMENT RECEIPTS
// -------------------------------------------------------------------------
$receiptsRes = $conn->query("
    SELECT ar.*, p.system_size_kwp, p.system_type
    FROM solar_acknowledgement_receipts ar
    LEFT JOIN solar_projects p ON ar.project_id = p.id
    ORDER BY ar.receipt_date DESC, ar.id DESC
");
$receiptsList = [];
if ($receiptsRes) {
    while ($r = $receiptsRes->fetch_assoc()) {
        $receiptsList[] = $r;
    }
}

// -------------------------------------------------------------------------
// 3. FETCH CLIENTS, PROJECTS, AND INVENTORY FOR AUTO-FILL
// -------------------------------------------------------------------------
$clientsRes = $conn->query("SELECT DISTINCT client_name, client_phone FROM solar_clients WHERE client_name IS NOT NULL AND client_name != '' ORDER BY client_name ASC");
$clientNames = [];
if ($clientsRes) {
    while ($c = $clientsRes->fetch_assoc()) {
        $clientNames[] = $c;
    }
}

$projectsRes = $conn->query("SELECT id, project_code, client_name, contract_amount, balance_amount, system_size_kwp, system_type FROM solar_projects ORDER BY id DESC LIMIT 50");
$projectsList = [];
if ($projectsRes) {
    while ($p = $projectsRes->fetch_assoc()) {
        $projectsList[] = $p;
    }
}

$inventoryRes = $conn->query("SELECT id, item_name, category, unit_price FROM inventory ORDER BY item_name ASC LIMIT 100");
$inventoryList = [];
if ($inventoryRes) {
    while ($inv = $inventoryRes->fetch_assoc()) {
        $inventoryList[] = $inv;
    }
}

// Check if prefill requested from payment
$prefillFromPayment = null;
if (isset($_GET['from_payment']) && (int)$_GET['from_payment'] > 0) {
    $payId = (int)$_GET['from_payment'];
    $stmt = $conn->prepare("SELECT * FROM solar_payments WHERE id = ?");
    $stmt->bind_param("i", $payId);
    $stmt->execute();
    $prefillFromPayment = $stmt->get_result()->fetch_assoc();
    $stmt->close();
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
                <span class="text-slate-600">Billing & Finance</span>
                <span>/</span>
                <span class="text-[#00c853] font-bold">Acknowledgement Receipts</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Acknowledgement Receipts</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-500/10 text-[#00c853] border border-emerald-500/20">
                    Official Executive AR
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl leading-relaxed">
                Issue, track, and print formal client acknowledgment receipts for cash purchases, equipment procurement, downpayments, and settlement milestones.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <button onclick="exportReceiptsCSV()" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl border border-slate-200 shadow-xs transition-all flex items-center gap-1.5 btn-press">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                <span>Export Ledger CSV</span>
            </button>
            <button onclick="openCreateReceiptModal()" class="px-4 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white text-xs font-black rounded-xl shadow-lg shadow-green-500/10 transition-all flex items-center gap-2 btn-press">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ Create Acknowledgement Receipt</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. FOUR FINANCIAL & RECEIPT KPI CARDS          -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- KPI 1: Total Value Acknowledged -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-emerald-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Acknowledged Value</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-[#00c853] flex items-center justify-center font-black text-sm">
                    ₱
                </div>
            </div>
            <div class="text-2xl font-black text-slate-900 tracking-tight">₱<?php echo number_format($totalAmount, 2); ?></div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-emerald-600 font-bold flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <?php echo $totalReceipts; ?> Receipts Issued
                </span>
                <span class="text-slate-400 text-[10px]">Official Ledger</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-400 to-[#00c853]"></div>
        </div>

        <!-- KPI 2: Cash Payments Collected -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-blue-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Cash Receipts</span>
                <div class="w-8 h-8 rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-[#0091ea] tracking-tight">₱<?php echo number_format($cashAmount, 2); ?></div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-[#0091ea] font-bold"><?php echo $cashCount; ?> Direct Cash Payments</span>
                <span class="text-slate-400 text-[10px]">On-Hand / Office</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-400 to-[#0091ea]"></div>
        </div>

        <!-- KPI 3: Bank & Digital Settlements -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-purple-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Bank & E-Wallet Transfers</span>
                <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" /></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-purple-600 tracking-tight">₱<?php echo number_format($nonCashAmount, 2); ?></div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-purple-600 font-bold"><?php echo $nonCashCount; ?> Verified Deposits</span>
                <span class="text-slate-400 text-[10px]">BDO / GCash / Check</span>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-400 to-purple-600"></div>
        </div>

        <!-- KPI 4: Latest Active Template Standard -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/90 shadow-sm relative overflow-hidden group hover:border-amber-300 transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Standard Form Spec</span>
                <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                </div>
            </div>
            <div class="text-lg font-black text-slate-800 tracking-tight">ANANEO Watermark</div>
            <div class="mt-2.5 flex items-center justify-between text-xs">
                <span class="text-amber-600 font-bold">A4 Executive Layout</span>
                <a href="print_receipt.php" class="text-[#0091ea] hover:underline font-bold text-[11px] flex items-center gap-1">
                    <span>View Template</span>
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                </a>
            </div>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-400 to-amber-600"></div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. MAIN RECEIPTS TABLE & FILTER TOOLBAR        -->
    <!-- ============================================== -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        
        <!-- Filter Header Bar -->
        <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3 bg-slate-50/50">
            <div>
                <h3 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" /></svg>
                    Issued Acknowledgement Receipts Log
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">Chronological record of official receipts. Click any receipt number or print button to generate the executive letter.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Search -->
                <div class="relative">
                    <input type="text" id="receiptSearch" onkeyup="filterReceiptsTable()" placeholder="Search receipt #, client, item..." class="pl-8 pr-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#00c853]/30 w-48 sm:w-60 font-medium">
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </div>

                <!-- Payment Mode Selector -->
                <select id="receiptModeFilter" onchange="filterReceiptsTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                    <option value="ALL">All Payment Modes</option>
                    <option value="Cash">Cash</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="GCash">GCash / Maya</option>
                    <option value="Check">Check / PDC</option>
                </select>

                <!-- Status Selector -->
                <select id="receiptStatusFilter" onchange="filterReceiptsTable()" class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/30">
                    <option value="ALL">All Statuses</option>
                    <option value="Issued">Issued</option>
                    <option value="Draft">Draft</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>
        </div>

        <!-- Receipts Table -->
        <div class="overflow-x-auto">
            <table id="receiptsTable" class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100/70 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Receipt No.</th>
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Client / Payer</th>
                        <th class="py-3 px-4">Equipment & Description</th>
                        <th class="py-3 px-4">Mode of Payment</th>
                        <th class="py-3 px-4 text-right">Amount (₱)</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    <?php if (empty($receiptsList)): ?>
                        <tr>
                            <td colspan="8" class="p-8 text-center text-slate-400 font-bold">
                                No acknowledgement receipts recorded yet. Click "+ Create Acknowledgement Receipt" above to issue your first receipt.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($receiptsList as $rcpt): 
                            $isCancelled = $rcpt['status'] === 'Cancelled';
                        ?>
                            <tr class="hover:bg-slate-50/80 transition-colors receipt-row <?php echo $isCancelled ? 'opacity-60 bg-slate-50/40' : ''; ?>"
                                data-mode="<?php echo htmlspecialchars($rcpt['payment_mode']); ?>"
                                data-status="<?php echo $rcpt['status']; ?>"
                                data-search="<?php echo strtolower(htmlspecialchars($rcpt['receipt_number'] . ' ' . $rcpt['client_name'] . ' ' . $rcpt['description'] . ' ' . ($rcpt['project_code'] ?? '') . ' ' . ($rcpt['reference_number'] ?? '') . ' ' . $rcpt['payment_mode'])); ?>">
                                
                                <!-- Receipt No -->
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <a href="print_receipt.php?id=<?php echo $rcpt['id']; ?>" class="font-mono font-bold text-[#0091ea] hover:underline flex items-center gap-1.5" title="View & Print Receipt">
                                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                        <span><?php echo htmlspecialchars($rcpt['receipt_number']); ?></span>
                                    </a>
                                </td>

                                <!-- Date -->
                                <td class="py-3.5 px-4 whitespace-nowrap font-bold text-slate-700">
                                    <?php echo date('M j, Y', strtotime($rcpt['receipt_date'])); ?>
                                </td>

                                <!-- Client / Payer -->
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-slate-900 truncate max-w-[200px]">
                                        <?php echo htmlspecialchars($rcpt['client_name']); ?>
                                    </div>
                                    <?php if (!empty($rcpt['project_code'])): ?>
                                        <div class="text-[10px] text-[#0091ea] font-mono"><?php echo htmlspecialchars($rcpt['project_code']); ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Description -->
                                <td class="py-3.5 px-4">
                                    <div class="text-slate-700 font-medium truncate max-w-[280px]" title="<?php echo htmlspecialchars($rcpt['description']); ?>">
                                        <?php echo htmlspecialchars($rcpt['description']); ?>
                                    </div>
                                    <div class="text-[10px] text-slate-400 italic">
                                        Type: <?php echo htmlspecialchars($rcpt['payment_type']); ?>
                                    </div>
                                </td>

                                <!-- Mode of Payment -->
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold <?php echo $rcpt['payment_mode'] === 'Cash' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-blue-50 text-blue-700 border border-blue-200'; ?>">
                                        <?php echo htmlspecialchars($rcpt['payment_mode']); ?>
                                    </span>
                                    <?php if (!empty($rcpt['reference_number'])): ?>
                                        <div class="text-[10px] text-slate-400 font-mono mt-0.5">Ref: <?php echo htmlspecialchars($rcpt['reference_number']); ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Amount -->
                                <td class="py-3.5 px-4 text-right font-black text-slate-900 whitespace-nowrap">
                                    ₱<?php echo number_format((float)$rcpt['amount'], 2); ?>
                                </td>

                                <!-- Status -->
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <?php if ($rcpt['status'] === 'Issued'): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-600 border border-emerald-200">
                                            Issued
                                        </span>
                                    <?php elseif ($rcpt['status'] === 'Draft'): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-50 text-amber-600 border border-amber-200">
                                            Draft
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-50 text-rose-600 border border-rose-200">
                                            Cancelled
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Actions -->
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <!-- Print Button -->
                                        <button type="button" onclick="printReceiptDirect(<?php echo $rcpt['id']; ?>)" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] transition-colors flex items-center gap-1 btn-press" title="Print Directly (Current Window)">
                                            <svg class="w-3.5 h-3.5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                                            <span>Print</span>
                                        </button>

                                        <!-- Edit Button -->
                                        <button onclick="openEditReceiptModal(<?php echo $rcpt['id']; ?>)" class="p-1.5 text-slate-500 hover:text-[#0091ea] hover:bg-slate-100 rounded-lg transition-colors btn-press" title="Edit Receipt">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                        </button>

                                        <?php if (!$isCancelled): ?>
                                            <!-- Void Button -->
                                            <button onclick="confirmVoidReceipt(<?php echo $rcpt['id']; ?>, '<?php echo htmlspecialchars($rcpt['receipt_number']); ?>')" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors btn-press" title="Cancel / Void Receipt">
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

<!-- ======================================================== -->
<!-- MODAL: CREATE / EDIT ACKNOWLEDGEMENT RECEIPT             -->
<!-- ======================================================== -->
<div id="receiptModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-50 hidden items-center justify-center p-3 sm:p-5 overflow-y-auto">
    <div class="bg-white rounded-3xl border border-slate-200 shadow-2xl w-full max-w-4xl my-auto overflow-hidden animate-in fade-in zoom-in duration-200">
        
        <!-- Modal Header -->
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-[#00c853] to-[#0091ea] flex items-center justify-center text-white shadow-sm">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                </div>
                <div>
                    <h3 id="modalTitle" class="text-base font-black text-slate-900">Create Acknowledgement Receipt</h3>
                    <p class="text-xs text-slate-500">Official ANANEO format with instant number-to-words & A4 print generation.</p>
                </div>
            </div>
            <button type="button" onclick="closeReceiptModal()" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Modal Form -->
        <form id="receiptForm" onsubmit="handleReceiptSubmit(event)" class="p-6 space-y-5">
            <input type="hidden" name="id" id="receiptId" value="0">
            <input type="hidden" name="status" id="receiptStatus" value="Issued">

            <!-- Row 1: Date & Receipt Number -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Receipt Date <span class="text-rose-500">*</span></label>
                    <input type="date" name="receipt_date" id="receiptDate" onchange="onDateChanged(this.value)" value="<?php echo date('Y-m-d'); ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1 flex items-center justify-between">
                        <span>Receipt Number <span class="text-rose-500">*</span></span>
                        <button type="button" onclick="refreshReceiptNumber()" class="text-[10px] text-[#0091ea] hover:underline font-bold">Auto-Gen</button>
                    </label>
                    <input type="text" name="receipt_number" id="receiptNumber" placeholder="e.g. 20261106-001" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                </div>
            </div>

            <!-- Row 2: Client & Linked Project -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Client / Payer Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="client_name" id="receiptClientName" list="clientSuggestions" oninput="updateLivePreview()" placeholder="e.g. Nikko Lim" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                    <datalist id="clientSuggestions">
                        <?php foreach ($clientNames as $cn): ?>
                            <option value="<?php echo htmlspecialchars($cn['client_name']); ?>"><?php echo htmlspecialchars($cn['client_phone'] ?? ''); ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Link to Project (Optional)</label>
                    <select name="project_id" id="receiptProjectId" onchange="onProjectLinked(this)" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                        <option value="">-- No Linked Project (Direct Sale / Supply) --</option>
                        <?php foreach ($projectsList as $prj): ?>
                            <option value="<?php echo $prj['id']; ?>" data-client="<?php echo htmlspecialchars($prj['client_name']); ?>" data-code="<?php echo htmlspecialchars($prj['project_code']); ?>" data-balance="<?php echo (float)$prj['balance_amount']; ?>" data-spec="<?php echo htmlspecialchars($prj['system_size_kwp'] . ' kWp ' . $prj['system_type']); ?>">
                                <?php echo htmlspecialchars($prj['project_code'] . ' - ' . $prj['client_name'] . ' (Bal: ₱' . number_format((float)$prj['balance_amount'], 2) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="project_code" id="receiptProjectCode" value="">
                </div>
            </div>

            <!-- Row 3: Amount, Payment Type & Mode -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Amount Received (PHP) <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <span class="absolute left-3.5 top-2.5 text-xs font-bold text-slate-400">₱</span>
                        <input type="number" step="0.01" min="0.01" name="amount" id="receiptAmount" oninput="onAmountChanged(this.value)" placeholder="115800.00" required class="w-full pl-8 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-black text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Payment Type</label>
                    <select name="payment_type" id="receiptPaymentType" onchange="updateLivePreview()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                        <option value="full payment" selected>full payment</option>
                        <option value="partial payment">partial payment</option>
                        <option value="downpayment">downpayment</option>
                        <option value="balance payment">balance payment</option>
                        <option value="milestone payment">milestone payment</option>
                        <option value="security deposit">security deposit</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Mode of Payment</label>
                    <select name="payment_mode" id="receiptPaymentMode" onchange="onPaymentModeChanged(this.value)" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                        <option value="Cash" selected>Cash</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="GCash">GCash / Maya</option>
                        <option value="Check">Check / PDC</option>
                        <option value="Online Deposit">Online Deposit</option>
                    </select>
                </div>
            </div>

            <!-- Row 4: Real-time Amount in Words -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1 flex items-center justify-between">
                    <span>Amount in Words (Auto-Generated) <span class="text-rose-500">*</span></span>
                    <span id="wordsStatus" class="text-[10px] text-emerald-600 font-bold">Standard Philippine Peso</span>
                </label>
                <input type="text" name="amount_in_words" id="receiptAmountWords" oninput="updateLivePreview()" placeholder="One Hundred Fifteen Thousand Eight Hundred Pesos" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
            </div>

            <!-- Row 5: Reference / Bank Details (Conditional) -->
            <div id="bankDetailsRow" class="grid grid-cols-1 sm:grid-cols-2 gap-4 hidden">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Bank Name / Provider</label>
                    <input type="text" name="bank_name" id="receiptBankName" placeholder="e.g. BDO Unibank, GCash" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Reference / Check #</label>
                    <input type="text" name="reference_number" id="receiptRefNo" placeholder="e.g. BDO-981244 or CHK-4091" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                </div>
            </div>

            <!-- Row 6: Description & Item Selection -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="block text-xs font-bold text-slate-700">Description of Equipment / Goods / Milestone <span class="text-rose-500">*</span></label>
                    <div class="flex items-center gap-2">
                        <select id="quickInventoryPicker" onchange="appendInventoryItem(this)" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 rounded-lg text-[11px] font-bold text-slate-700 border border-slate-200 focus:outline-none">
                            <option value="">+ Insert Stock Equipment...</option>
                            <?php foreach ($inventoryList as $inv): ?>
                                <option value="<?php echo htmlspecialchars($inv['item_name']); ?>"><?php echo htmlspecialchars($inv['item_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <textarea name="description" id="receiptDescription" rows="3" oninput="updateLivePreview()" placeholder="e.g. Centrener Battery 324 AH, SPF 6000 ES PLUS Growatt Inverter and 2pcs 3 Meters Mouldings" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40 leading-relaxed"></textarea>
            </div>

            <!-- Row 7: Issuer Signatory Details -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Issuer / Managing Director Name</label>
                    <input type="text" name="issuer_name" id="receiptIssuerName" oninput="updateLivePreview()" value="John David D. Madrid" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Issuer Contact Number</label>
                    <input type="text" name="issuer_phone" id="receiptIssuerPhone" oninput="updateLivePreview()" value="+639512232834" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#00c853]/40">
                </div>
            </div>

            <!-- ============================================== -->
            <!-- LIVE TEMPLATE PREVIEW BOX                      -->
            <!-- ============================================== -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3 relative overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200/80 pb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        Official Template Live Preview
                    </span>
                    <span class="text-[10px] text-slate-400 font-mono" id="previewMetaReceipt">Date: Today • No. Auto</span>
                </div>

                <div class="text-xs text-slate-700 leading-relaxed space-y-2">
                    <p class="text-justify" id="previewParagraph1">
                        I, <strong class="text-slate-900">John David D. Madrid</strong> hereby acknowledge receipt of the amount of <strong class="text-slate-900">Zero Pesos Only (PHP 0.00)</strong> from <strong class="text-slate-900">[Client Name]</strong> as a <strong class="text-slate-900">full payment</strong> for <span class="italic">[Description of items]</span>,
                    </p>
                    <div class="bg-white rounded-xl p-3 border border-slate-200/80 space-y-1 font-mono text-[11px]">
                        <div class="font-bold text-slate-900">Payment Details:</div>
                        <div>• Amount Received: <span class="font-bold text-emerald-600" id="previewAmount">PHP 0.00</span></div>
                        <div>• Mode of Payment: <span class="font-bold text-slate-800" id="previewMode">Cash</span></div>
                        <div>• Description: <span class="text-slate-700" id="previewDesc">[Equipment / Goods]</span></div>
                    </div>
                    <p class="text-justify" id="previewParagraph2">
                        This payment is received as <strong class="text-slate-900">full payment</strong> for the <span class="italic">[Description of items]</span>, As agreed upon by both parties.
                    </p>
                    <div class="pt-2 text-[11px] font-bold text-slate-800" id="previewSignatory">
                        <div>John David D. Madrid</div>
                        <div class="text-slate-500 font-medium">+639512232834</div>
                    </div>
                </div>
            </div>

            <!-- Modal Action Buttons -->
            <div class="flex flex-col sm:flex-row items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button" onclick="closeReceiptModal()" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition-colors">
                    Cancel
                </button>
                <button type="submit" name="submit_action" value="save_only" id="btnSaveOnly" class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition-colors">
                    Save Receipt
                </button>
                <button type="submit" name="submit_action" value="save_and_print" id="btnSavePrint" class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white text-xs font-black shadow-md shadow-green-500/10 transition-all flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                    <span>Save & Print Immediately</span>
                </button>
            </div>
        </form>

    </div>
</div>

<script>
// --- CLIENT-SIDE PHILIPPINE PESO NUMBER TO WORDS HELPER ---
function numberToWordsPesosJS(amount) {
    amount = parseFloat(amount || 0);
    if (isNaN(amount) || amount <= 0) return 'Zero Pesos Only';

    const pesos = Math.floor(amount);
    const centavos = Math.round((amount - pesos) * 100);

    const ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
                  'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    function convertGroup(n) {
        let out = '';
        if (n >= 100) {
            out += ones[Math.floor(n / 100)] + ' Hundred ';
            n %= 100;
        }
        if (n >= 20) {
            out += tens[Math.floor(n / 10)] + ' ';
            n %= 10;
        }
        if (n > 0) {
            out += ones[n] + ' ';
        }
        return out.trim();
    }

    let words = '';
    let rem = pesos;
    const billions = Math.floor(rem / 1000000000); rem %= 1000000000;
    const millions = Math.floor(rem / 1000000); rem %= 1000000;
    const thousands = Math.floor(rem / 1000); rem %= 1000;
    const rest = rem;

    if (billions > 0) words += convertGroup(billions) + ' Billion ';
    if (millions > 0) words += convertGroup(millions) + ' Million ';
    if (thousands > 0) words += convertGroup(thousands) + ' Thousand ';
    if (rest > 0) words += convertGroup(rest);
    words = words.trim();

    if (!words) words = 'Zero';

    let result = words + ' Pesos';
    if (centavos > 0) {
        result += ' and ' + String(centavos).padStart(2, '0') + '/100 Centavos';
    } else {
        result += ' Only';
    }
    return result;
}

// --- LIVE PREVIEW REFRESH ---
function updateLivePreview() {
    const issuer = document.getElementById('receiptIssuerName').value || 'John David D. Madrid';
    const phone = document.getElementById('receiptIssuerPhone').value || '+639512232834';
    const client = document.getElementById('receiptClientName').value || '[Client Name]';
    const amountVal = parseFloat(document.getElementById('receiptAmount').value || '0');
    const words = document.getElementById('receiptAmountWords').value || 'Zero Pesos Only';
    const type = document.getElementById('receiptPaymentType').value || 'full payment';
    const mode = document.getElementById('receiptPaymentMode').value || 'Cash';
    const desc = document.getElementById('receiptDescription').value || '[Description of items]';
    const dateVal = document.getElementById('receiptDate').value;
    const receiptNum = document.getElementById('receiptNumber').value || 'Auto';

    const fmtAmt = amountVal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    document.getElementById('previewMetaReceipt').innerText = `Date: ${dateVal} • No: ${receiptNum}`;
    document.getElementById('previewParagraph1').innerHTML = `I, <strong class="text-slate-900">${escapeHtml(issuer)}</strong> hereby acknowledge receipt of the amount of <strong class="text-slate-900">${escapeHtml(words)} (PHP ${fmtAmt})</strong> from <strong class="text-slate-900">${escapeHtml(client)}</strong> as a <strong class="text-slate-900">${escapeHtml(type)}</strong> for ${escapeHtml(desc)},`;
    document.getElementById('previewAmount').innerText = `PHP ${fmtAmt}`;
    document.getElementById('previewMode').innerText = mode;
    document.getElementById('previewDesc').innerText = desc;
    document.getElementById('previewParagraph2').innerHTML = `This payment is received as <strong class="text-slate-900">${escapeHtml(type)}</strong> for the ${escapeHtml(desc)}, As agreed upon by both parties.`;
    document.getElementById('previewSignatory').innerHTML = `<div>${escapeHtml(issuer)}</div><div class="text-slate-500 font-medium">${escapeHtml(phone)}</div>`;
}

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

function onAmountChanged(val) {
    const num = parseFloat(val || '0');
    if (num > 0) {
        const words = numberToWordsPesosJS(num);
        document.getElementById('receiptAmountWords').value = words;
    } else {
        document.getElementById('receiptAmountWords').value = '';
    }
    updateLivePreview();
}

function onPaymentModeChanged(mode) {
    const bankRow = document.getElementById('bankDetailsRow');
    if (mode !== 'Cash') {
        bankRow.classList.remove('hidden');
        if (mode === 'Bank Transfer') {
            document.getElementById('receiptBankName').value = document.getElementById('receiptBankName').value || 'BDO Unibank';
        } else if (mode.includes('GCash')) {
            document.getElementById('receiptBankName').value = document.getElementById('receiptBankName').value || 'GCash';
        } else if (mode === 'Check') {
            document.getElementById('receiptBankName').value = document.getElementById('receiptBankName').value || 'Metrobank';
        }
    } else {
        bankRow.classList.add('hidden');
    }
    updateLivePreview();
}

function onProjectLinked(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (sel.value && opt) {
        const client = opt.getAttribute('data-client');
        const code = opt.getAttribute('data-code');
        const bal = parseFloat(opt.getAttribute('data-balance') || '0');
        const spec = opt.getAttribute('data-spec');

        document.getElementById('receiptProjectCode').value = code || '';
        if (client && !document.getElementById('receiptClientName').value) {
            document.getElementById('receiptClientName').value = client;
        }
        if (bal > 0 && !document.getElementById('receiptAmount').value) {
            document.getElementById('receiptAmount').value = bal;
            onAmountChanged(bal);
        }
        if (spec && !document.getElementById('receiptDescription').value) {
            document.getElementById('receiptDescription').value = `Supply & Installation for ${spec} Solar PV System (${code})`;
        }
    }
    updateLivePreview();
}

function appendInventoryItem(sel) {
    const val = sel.value;
    if (!val) return;
    const descEl = document.getElementById('receiptDescription');
    if (descEl.value.trim().length > 0) {
        descEl.value += ', ' + val;
    } else {
        descEl.value = val;
    }
    sel.selectedIndex = 0;
    updateLivePreview();
}

async function refreshReceiptNumber() {
    const dateVal = document.getElementById('receiptDate').value;
    try {
        const res = await fetch(`api/manage_receipts.php?action=get_next_number&date=${encodeURIComponent(dateVal)}`);
        const data = await res.json();
        if (data.success) {
            document.getElementById('receiptNumber').value = data.receipt_number;
            updateLivePreview();
        }
    } catch (e) {
        console.error(e);
    }
}

function onDateChanged(d) {
    refreshReceiptNumber();
}

// --- OPEN & CLOSE MODALS ---
function openCreateReceiptModal() {
    document.getElementById('receiptForm').reset();
    document.getElementById('receiptId').value = '0';
    document.getElementById('receiptDate').value = new Date().toISOString().split('T')[0];
    document.getElementById('receiptIssuerName').value = 'John David D. Madrid';
    document.getElementById('receiptIssuerPhone').value = '+639512232834';
    document.getElementById('receiptPaymentType').value = 'full payment';
    document.getElementById('receiptPaymentMode').value = 'Cash';
    document.getElementById('bankDetailsRow').classList.add('hidden');
    document.getElementById('modalTitle').innerText = 'Create Acknowledgement Receipt';
    
    refreshReceiptNumber();
    document.getElementById('receiptModal').classList.remove('hidden');
    document.getElementById('receiptModal').classList.add('flex');
    updateLivePreview();
}

async function openEditReceiptModal(id) {
    try {
        const res = await fetch(`api/manage_receipts.php?action=get_receipt&id=${id}`);
        const data = await res.json();
        if (!data.success) {
            alert(data.message || 'Error loading receipt.');
            return;
        }

        const r = data.receipt;
        document.getElementById('receiptId').value = r.id;
        document.getElementById('receiptDate').value = r.receipt_date;
        document.getElementById('receiptNumber').value = r.receipt_number;
        document.getElementById('receiptClientName').value = r.client_name;
        document.getElementById('receiptProjectId').value = r.project_id || '';
        document.getElementById('receiptProjectCode').value = r.project_code || '';
        document.getElementById('receiptAmount').value = r.amount;
        document.getElementById('receiptAmountWords').value = r.amount_in_words;
        document.getElementById('receiptPaymentType').value = r.payment_type;
        document.getElementById('receiptPaymentMode').value = r.payment_mode;
        document.getElementById('receiptBankName').value = r.bank_name || '';
        document.getElementById('receiptRefNo').value = r.reference_number || '';
        document.getElementById('receiptDescription').value = r.description;
        document.getElementById('receiptIssuerName').value = r.issuer_name;
        document.getElementById('receiptIssuerPhone').value = r.issuer_phone;
        document.getElementById('receiptStatus').value = r.status;
        document.getElementById('modalTitle').innerText = `Edit Receipt - ${r.receipt_number}`;

        onPaymentModeChanged(r.payment_mode);
        document.getElementById('receiptModal').classList.remove('hidden');
        document.getElementById('receiptModal').classList.add('flex');
        updateLivePreview();
    } catch (e) {
        console.error(e);
        alert('Server communication error.');
    }
}

function closeReceiptModal() {
    document.getElementById('receiptModal').classList.add('hidden');
    document.getElementById('receiptModal').classList.remove('flex');
}

// --- SUBMIT RECEIPT ---
let lastClickedSubmitAction = 'save_only';
document.getElementById('btnSaveOnly').addEventListener('click', () => { lastClickedSubmitAction = 'save_only'; });
document.getElementById('btnSavePrint').addEventListener('click', () => { lastClickedSubmitAction = 'save_and_print'; });

async function handleReceiptSubmit(e) {
    e.preventDefault();
    const isEdit = parseInt(document.getElementById('receiptId').value) > 0;
    const actionName = isEdit ? 'update_receipt' : 'create_receipt';

    const submitBtn = lastClickedSubmitAction === 'save_and_print' ? document.getElementById('btnSavePrint') : document.getElementById('btnSaveOnly');
    const oldBtnHtml = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = 'Saving...';

    const formData = new FormData(e.target);
    formData.append('action', actionName);

    try {
        const res = await fetch('api/manage_receipts.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Receipt Saved!', data.message);
            } else {
                alert(data.message);
            }

            const receiptId = data.id || document.getElementById('receiptId').value;
            closeReceiptModal();

            if (lastClickedSubmitAction === 'save_and_print') {
                printReceiptDirect(receiptId);
                setTimeout(() => window.location.reload(), 2000);
            } else {
                setTimeout(() => window.location.reload(), 800);
            }
        } else {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Error', data.message);
            } else {
                alert(data.message);
            }
            submitBtn.disabled = false;
            submitBtn.innerHTML = oldBtnHtml;
        }
    } catch (err) {
        console.error(err);
        alert('Communication error with server.');
        submitBtn.disabled = false;
        submitBtn.innerHTML = oldBtnHtml;
    }
}

// --- DIRECT IN-PAGE PRINT (NO NEW TAB) ---
function printReceiptDirect(receiptId) {
    let iframe = document.getElementById('receiptPrintIframe');
    if (!iframe) {
        iframe = document.createElement('iframe');
        iframe.id = 'receiptPrintIframe';
        iframe.style.position = 'fixed';
        iframe.style.right = '0';
        iframe.style.bottom = '0';
        iframe.style.width = '0';
        iframe.style.height = '0';
        iframe.style.border = '0';
        iframe.style.visibility = 'hidden';
        document.body.appendChild(iframe);
    }

    if (typeof AnaneAlert !== 'undefined') {
        AnaneAlert.toast('info', 'Opening print preview...');
    }

    iframe.src = `print_receipt.php?id=${receiptId}`;
    iframe.onload = function() {
        setTimeout(() => {
            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            } catch (err) {
                console.error("Iframe print error:", err);
                window.location.href = `print_receipt.php?id=${receiptId}&autoprint=1`;
            }
        }, 300);
    };
}

// --- VOID / CANCEL RECEIPT ---
async function confirmVoidReceipt(id, receiptNum) {
    if (!confirm(`Are you sure you want to cancel / void Acknowledgement Receipt ${receiptNum}? This will mark it void on records.`)) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'void_receipt');
    formData.append('id', id);

    try {
        const res = await fetch('api/manage_receipts.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Receipt Voided', data.message);
            } else {
                alert(data.message);
            }
            setTimeout(() => window.location.reload(), 800);
        } else {
            alert(data.message || 'Failed to void receipt.');
        }
    } catch (e) {
        console.error(e);
        alert('Server error.');
    }
}

// --- TABLE FILTERING ---
function filterReceiptsTable() {
    const searchVal = document.getElementById('receiptSearch').value.toLowerCase().trim();
    const modeVal = document.getElementById('receiptModeFilter').value;
    const statusVal = document.getElementById('receiptStatusFilter').value;

    const rows = document.querySelectorAll('#receiptsTable .receipt-row');
    rows.forEach(row => {
        const rowSearch = row.getAttribute('data-search') || '';
        const rowMode = row.getAttribute('data-mode') || '';
        const rowStatus = row.getAttribute('data-status') || '';

        const matchSearch = !searchVal || rowSearch.includes(searchVal);
        const matchMode = modeVal === 'ALL' || rowMode.toLowerCase().includes(modeVal.toLowerCase());
        const matchStatus = statusVal === 'ALL' || rowStatus === statusVal;

        if (matchSearch && matchMode && matchStatus) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// --- EXPORT CSV ---
function exportReceiptsCSV() {
    const rows = [
        ['Receipt No', 'Date', 'Client Name', 'Payment Type', 'Payment Mode', 'Reference No', 'Amount (PHP)', 'Amount in Words', 'Description', 'Status']
    ];

    <?php foreach ($receiptsList as $r): ?>
    rows.push([
        <?php echo json_encode($r['receipt_number']); ?>,
        <?php echo json_encode($r['receipt_date']); ?>,
        <?php echo json_encode($r['client_name']); ?>,
        <?php echo json_encode($r['payment_type']); ?>,
        <?php echo json_encode($r['payment_mode']); ?>,
        <?php echo json_encode($r['reference_number'] ?? ''); ?>,
        <?php echo json_encode((float)$r['amount']); ?>,
        <?php echo json_encode($r['amount_in_words']); ?>,
        <?php echo json_encode($r['description']); ?>,
        <?php echo json_encode($r['status']); ?>
    ]);
    <?php endforeach; ?>

    let csvContent = "data:text/csv;charset=utf-8," + rows.map(e => e.map(val => `"${String(val).replace(/"/g, '""')}"`).join(",")).join("\n");
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", `Ananeo_Acknowledgement_Receipts_${new Date().toISOString().split('T')[0]}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Prefill trigger if opened from payments
<?php if ($prefillFromPayment): ?>
window.addEventListener('DOMContentLoaded', () => {
    openCreateReceiptModal();
    document.getElementById('receiptClientName').value = <?php echo json_encode($prefillFromPayment['client_name']); ?>;
    document.getElementById('receiptAmount').value = <?php echo json_encode((float)$prefillFromPayment['amount']); ?>;
    document.getElementById('receiptDate').value = <?php echo json_encode($prefillFromPayment['payment_date']); ?>;
    document.getElementById('receiptPaymentMode').value = <?php echo json_encode($prefillFromPayment['payment_method']); ?>;
    document.getElementById('receiptRefNo').value = <?php echo json_encode($prefillFromPayment['reference_number'] ?? ''); ?>;
    document.getElementById('receiptBankName').value = <?php echo json_encode($prefillFromPayment['bank_name'] ?? ''); ?>;
    document.getElementById('receiptDescription').value = <?php echo json_encode($prefillFromPayment['milestone_name'] ?? 'Solar Milestone Settlement'); ?>;
    onAmountChanged(<?php echo (float)$prefillFromPayment['amount']; ?>);
    onPaymentModeChanged(<?php echo json_encode($prefillFromPayment['payment_method']); ?>);
});
<?php elseif (isset($_GET['create']) && $_GET['create'] === '1'): ?>
window.addEventListener('DOMContentLoaded', () => {
    openCreateReceiptModal();
});
<?php endif; ?>
</script>

<?php require_once 'includes/footer.php'; ?>

