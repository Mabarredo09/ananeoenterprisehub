<?php
// staff/payroll.php
// Crew Portal - Employee My Payslips & Take-Home Pay Overview (Weekly & Zero Reductions)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); 
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$userId = (int)$_SESSION['user_id'];
$pageTitle = 'My Weekly Payslips & Earnings';

// 1. Fetch Current User Profile & Compensation Rates
$uStmt = $conn->prepare("
    SELECT u.*, d.name AS dept_name 
    FROM users u 
    LEFT JOIN departments d ON u.department_id = d.id 
    WHERE u.id = ?
");
$uStmt->bind_param("i", $userId);
$uStmt->execute();
$userProfile = $uStmt->get_result()->fetch_assoc();
$uStmt->close();

$fullName = trim(($userProfile['first_name'] ?? '') . ' ' . ($userProfile['last_name'] ?? '')) ?: $userProfile['username'];
$userPosition = $userProfile['position'] ?? 'Solar Technician';
$userDept = $userProfile['dept_name'] ?? 'Operations';

$solarRate = (float)($userProfile['solar_daily_rate'] ?? 650.00);
$constructionRate = (float)($userProfile['construction_daily_rate'] ?? 750.00);

// 2. Fetch User Payslips History
$pStmt = $conn->prepare("
    SELECT p.*, d.name AS dept_name
    FROM employee_payslips p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE p.user_id = ?
    ORDER BY p.payroll_period_end DESC, p.id DESC
");
$pStmt->bind_param("i", $userId);
$pStmt->execute();
$res = $pStmt->get_result();
$myPayslips = [];
while ($row = $res->fetch_assoc()) {
    $myPayslips[] = $row;
}
$pStmt->close();

// 3. Compute Personal Earnings Totals
$totalNetReceived = 0.0;
$totalGrossEarned = 0.0;
$totalOTEarned    = 0.0;
$latestPayslip    = !empty($myPayslips) ? $myPayslips[0] : null;

foreach ($myPayslips as $slip) {
    if ($slip['status'] === 'Paid' || $slip['status'] === 'Approved') {
        $totalNetReceived += (float)$slip['net_pay'];
        $totalGrossEarned += (float)$slip['gross_pay'];
        $totalOTEarned    += (float)$slip['overtime_pay'];
    }
}

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- Top Hero Banner -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#0f172a] via-[#1e293b] to-[#0f172a] p-6 text-white border border-slate-800 shadow-xl">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-500/20 text-[#00c853] border border-emerald-500/30">
                        WEEKLY PAYROLL DISBURSEMENTS
                    </span>
                    <span class="text-xs text-emerald-400 font-bold">&bull; 100% Take-Home (Zero Reductions)</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-black tracking-tight text-white flex items-center gap-3">
                    <svg class="w-8 h-8 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <span>My Weekly Salary & Payslips</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 font-medium mt-1">
                    Welcome back, <span class="text-white font-bold"><?php echo htmlspecialchars($fullName); ?></span>. Review your weekly earnings across Solar installations and Construction crew shifts.
                </p>
            </div>

            <!-- Profile Summary Card in Hero with Dual Rates -->
            <div class="bg-white/10 backdrop-blur-md rounded-2xl p-3.5 border border-white/10 flex items-center gap-3.5 shrink-0">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-tr from-[#00c853] to-[#0091ea] text-white font-black text-lg flex items-center justify-center shadow-lg">
                    <?php echo strtoupper(substr($fullName, 0, 1)); ?>
                </div>
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-300 block"><?php echo htmlspecialchars($userPosition); ?></span>
                    <div class="text-xs font-black text-white space-y-0.5 mt-0.5">
                        <span class="block text-emerald-300">☀️ Solar: ₱<?php echo number_format($solarRate, 2); ?> / day</span>
                        <span class="block text-amber-300">🏗️ Construction: ₱<?php echo number_format($constructionRate, 2); ?> / day</span>
                    </div>
                    <span class="text-[10px] text-slate-400 font-medium block mt-1">
                        <?php echo htmlspecialchars($userProfile['payment_method'] ?? 'Bank Transfer'); ?> (<?php echo htmlspecialchars($userProfile['bank_name'] ?? 'BDO'); ?>)
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Personal Earnings KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- Total Net Received -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Total Take-Home Pay</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block">₱<?php echo number_format($totalNetReceived, 2); ?></span>
                <span class="text-[11px] text-emerald-600 font-bold">100% Zero Deductions</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Latest Payslip -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Latest Weekly Payout</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block">
                    <?php echo $latestPayslip ? ('₱' . number_format($latestPayslip['net_pay'], 2)) : '₱0.00'; ?>
                </span>
                <span class="text-[11px] text-blue-600 font-bold">
                    <?php echo $latestPayslip ? date('M d, Y', strtotime($latestPayslip['payment_date'])) : 'No payslips yet'; ?>
                </span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
        </div>

        <!-- Total Overtime Earned -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Overtime Pay Earned</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block">₱<?php echo number_format($totalOTEarned, 2); ?></span>
                <span class="text-[11px] text-purple-600 font-bold">Straight hourly rate (No multiplier)</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-purple-50 text-purple-600 border border-purple-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Total Statements Issued -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Weekly Vouchers Issued</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo count($myPayslips); ?> <span class="text-xs font-bold text-slate-400">weeks</span></span>
                <span class="text-[11px] text-emerald-600 font-bold">Disbursed Weekly</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 border border-amber-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

    </div>

    <!-- Payslip History Log Table (Zero Reductions, Dual Breakdown) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <span class="text-xs font-bold text-slate-700 flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>My Official Weekly Payslips</span>
            </span>
            <span class="text-xs font-bold text-emerald-600">Zero Reductions &bull; <?php echo count($myPayslips); ?> Record(s)</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-400 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Payslip Code</th>
                        <th class="py-3.5 px-4">Weekly Cutoff</th>
                        <th class="py-3.5 px-4">☀️ Solar Work</th>
                        <th class="py-3.5 px-4">🏗️ Construction Work</th>
                        <th class="py-3.5 px-4">⚡ Overtime</th>
                        <th class="py-3.5 px-4">Net Take-Home Pay</th>
                        <th class="py-3.5 px-4">Payment Method</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($myPayslips)): ?>
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                </div>
                                <span class="font-bold text-slate-600 block">No weekly payslips issued yet</span>
                                <span class="text-[11px] text-slate-400">Your payroll vouchers will appear here once processed by the accounting office.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($myPayslips as $slip): 
                            $status = $slip['status'] ?? 'Draft';
                            if ($status === 'Paid') {
                                $stBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                            } elseif ($status === 'Approved') {
                                $stBadge = 'bg-blue-50 text-blue-700 border-blue-200';
                            } else {
                                $stBadge = 'bg-slate-100 text-slate-700 border-slate-300';
                            }
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            
                            <!-- Payslip Code -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-mono font-bold text-slate-900 block"><?php echo htmlspecialchars($slip['payslip_number']); ?></span>
                                <span class="text-[10px] text-slate-400">Disbursed: <?php echo date('M d, Y', strtotime($slip['payment_date'])); ?></span>
                            </td>

                            <!-- Cutoff Period -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-bold text-slate-800">
                                    <?php echo date('M j', strtotime($slip['payroll_period_start'])); ?> – <?php echo date('M j, Y', strtotime($slip['payroll_period_end'])); ?>
                                </div>
                                <span class="text-[10px] text-emerald-600 font-bold">Weekly Cycle</span>
                            </td>

                            <!-- Solar Work -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-bold text-emerald-800 block">
                                    ☀️ <?php echo number_format($slip['solar_days_worked'], 1); ?> days @ ₱<?php echo number_format($slip['solar_daily_rate'], 0); ?>
                                </span>
                                <span class="text-[10px] text-slate-400 font-mono">
                                    = ₱<?php echo number_format($slip['solar_basic_pay'], 2); ?>
                                </span>
                            </td>

                            <!-- Construction Work -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-bold text-orange-800 block">
                                    🏗️ <?php echo number_format($slip['construction_days_worked'], 1); ?> days @ ₱<?php echo number_format($slip['construction_daily_rate'], 0); ?>
                                </span>
                                <span class="text-[10px] text-slate-400 font-mono">
                                    = ₱<?php echo number_format($slip['construction_basic_pay'], 2); ?>
                                </span>
                            </td>

                            <!-- Overtime -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-mono font-bold text-purple-700 block">+₱<?php echo number_format($slip['overtime_pay'], 2); ?></span>
                                <span class="text-[10px] text-slate-400 font-semibold"><?php echo number_format($slip['overtime_hours'], 1); ?> hrs (Straight Time)</span>
                            </td>

                            <!-- Net Take-Home Pay (Zero Reductions) -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-mono font-black text-sm text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-xl border border-emerald-200 inline-block shadow-2xs">
                                    ₱<?php echo number_format($slip['net_pay'], 2); ?>
                                </span>
                                <span class="text-[9px] text-emerald-600 font-bold block mt-0.5">100% Take-Home</span>
                            </td>

                            <!-- Payment Method -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="text-xs font-bold text-slate-800 block"><?php echo htmlspecialchars($slip['payment_method']); ?></span>
                                <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($slip['bank_name'] ?: 'BDO'); ?></span>
                            </td>

                            <!-- Status -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[10px] font-black border <?php echo $stBadge; ?>">
                                    <?php if ($status === 'Paid'): ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <?php elseif ($status === 'Approved'): ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                    <?php else: ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    <?php endif; ?>
                                    <?php echo $status; ?>
                                </span>
                            </td>

                            <!-- Action: View & Print -->
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <button type="button" onclick="viewMyPayslip(<?php echo $slip['id']; ?>)" class="px-3 py-1.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:from-[#00b045] hover:to-[#0077c2] text-white text-xs font-bold flex items-center gap-1.5 transition-all shadow-xs active:scale-95 cursor-pointer ml-auto">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>View Payslip</span>
                                </button>
                            </td>

                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

</div>

<!-- Printable Payslip Modal for Staff (Zero Reductions, Dual Breakdown) -->
<div id="staffPayslipModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="relative w-full max-w-2xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Top Controls -->
        <div class="px-6 py-3 border-b border-slate-100 flex items-center justify-between bg-slate-50 print:hidden shrink-0" style="flex-shrink: 0;">
            <span class="text-xs font-bold text-slate-600">Official Weekly Payslip Voucher</span>
            <div class="flex items-center gap-2">
                <button type="button" onclick="window.print()" class="px-3.5 py-1.5 rounded-xl bg-[#0091ea] hover:bg-[#0077c2] text-white text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Payslip</span>
                </button>
                <button type="button" onclick="closeStaffPayslipModal()" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Voucher Content Area -->
        <div id="staffVoucherContent" class="flex-1 min-h-0 overflow-y-auto custom-scrollbar text-slate-800 bg-white p-4 sm:p-6 md:p-8" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Dynamically populated -->
        </div>

    </div>
</div>

<style>
@media print {
    body * { visibility: hidden; }
    #staffVoucherContent, #staffVoucherContent * { visibility: visible; }
    #staffVoucherContent {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        margin: 0;
        padding: 20px;
    }
}
</style>

<script>
function closeStaffPayslipModal() {
    document.getElementById('staffPayslipModal').classList.add('hidden');
}

async function viewMyPayslip(payslipId) {
    try {
        const resp = await fetch(`../admin/api/manage_payroll.php?action=get_payslip&payslip_id=${payslipId}`);
        const res = await resp.json();

        if (res.success && res.data) {
            const p = res.data;
            const empName = `${p.first_name || ''} ${p.middle_name ? p.middle_name + ' ' : ''}${p.last_name || ''}`.trim() || p.username;

            const html = `
                <div class="border-2 border-slate-900 p-6 rounded-2xl max-w-xl mx-auto font-sans bg-white text-slate-900">
                    
                    <!-- Voucher Header -->
                    <div class="flex items-start justify-between pb-4 border-b-2 border-slate-900">
                        <div class="flex items-center gap-3">
                            <img src="../assets/logo.png" alt="ANANE Logo" class="h-10 w-auto object-contain">
                            <div>
                                <h2 class="text-base font-black tracking-tight uppercase leading-tight text-slate-900">ANANEO SOLAR HUB</h2>
                                <p class="text-[10px] text-slate-600 font-semibold leading-tight">Solar Power & Construction Engineering Solutions</p>
                                <p class="text-[9px] text-slate-500">Cabanatuan City, Nueva Ecija &bull; Weekly Payroll Voucher</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="inline-block px-2.5 py-0.5 rounded text-[10px] font-black bg-slate-900 text-white uppercase tracking-wider">WEEKLY PAYSLIP</span>
                            <div class="font-mono text-xs font-black text-slate-900 mt-1">${p.payslip_number}</div>
                            <div class="text-[10px] text-slate-500">Paid: ${p.payment_date}</div>
                        </div>
                    </div>

                    <!-- Employee Details Card -->
                    <div class="grid grid-cols-2 gap-4 py-3.5 border-b border-slate-200 text-xs">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Employee Profile</span>
                            <span class="font-black text-slate-900 text-sm block">${empName}</span>
                            <span class="text-[11px] text-slate-600 font-bold block">${p.user_position || 'Solar Technician'} &bull; ${p.dept_name || 'Operations'}</span>
                            <span class="text-[10px] text-slate-500 block font-mono">Disbursed via: ${p.payment_method} (${p.bank_name || 'BDO'})</span>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Work Week Cutoff</span>
                            <span class="font-bold text-slate-900 block">${p.payroll_period_start} to ${p.payroll_period_end}</span>
                            <span class="text-[10px] text-emerald-700 font-bold block">Solar Rate: ₱${parseFloat(p.solar_daily_rate).toFixed(2)} / day</span>
                            <span class="text-[10px] text-orange-700 font-bold block">Construction Rate: ₱${parseFloat(p.construction_daily_rate).toFixed(2)} / day</span>
                        </div>
                    </div>

                    <!-- Itemized Weekly Wages Breakdown (Zero Reductions) -->
                    <div class="py-4 text-xs space-y-2.5">
                        <div class="pb-1.5 border-b border-slate-900 font-black text-slate-900 uppercase tracking-wider flex justify-between text-[11px]">
                            <span>Itemized Wage Breakdown</span>
                            <span>Earned Amount (₱)</span>
                        </div>

                        <div class="space-y-1.5 divide-y divide-slate-100 font-medium">
                            
                            <!-- Solar Days -->
                            <div class="flex justify-between py-1 text-slate-800">
                                <div>
                                    <span class="font-bold">☀️ Solar Operations Attendance</span>
                                    <span class="text-[10px] text-slate-500 block">${parseFloat(p.solar_days_worked).toFixed(1)} days @ ₱${parseFloat(p.solar_daily_rate).toFixed(2)}/day</span>
                                </div>
                                <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.solar_basic_pay).toFixed(2)}</span>
                            </div>

                            <!-- Construction Days -->
                            <div class="flex justify-between py-1 text-slate-800">
                                <div>
                                    <span class="font-bold">🏗️ Construction Crew Attendance</span>
                                    <span class="text-[10px] text-slate-500 block">${parseFloat(p.construction_days_worked).toFixed(1)} days @ ₱${parseFloat(p.construction_daily_rate).toFixed(2)}/day</span>
                                </div>
                                <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.construction_basic_pay).toFixed(2)}</span>
                            </div>

                            <!-- Overtime -->
                            ${parseFloat(p.overtime_pay) > 0 ? `
                            <div class="flex justify-between py-1 text-purple-900">
                                <div>
                                    <span class="font-bold">⚡ Overtime Past 5:00 PM</span>
                                    <span class="text-[10px] text-purple-600 block">${parseFloat(p.overtime_hours).toFixed(1)} full hrs (Straight hourly rate, no multiplier)</span>
                                </div>
                                <span class="font-mono font-bold text-purple-700">₱${parseFloat(p.overtime_pay).toFixed(2)}</span>
                            </div>` : ''}



                            ${parseFloat(p.bonuses) > 0 ? `
                            <div class="flex justify-between py-1 text-slate-800">
                                <span class="font-bold">Performance Bonus</span>
                                <span class="font-mono font-bold text-slate-900">₱${parseFloat(p.bonuses).toFixed(2)}</span>
                            </div>` : ''}

                        </div>

                        <!-- Reductions Line -->
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-[11px]">
                            <span class="font-bold text-slate-600">Total Statutory / Other Reductions:</span>
                            <span class="font-mono font-bold text-emerald-600">₱0.00 (Zero Reductions Policy)</span>
                        </div>
                    </div>

                    <!-- Net Take-Home Pay Banner -->
                    <div class="mt-2 p-4 rounded-xl bg-slate-900 text-white flex items-center justify-between">
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">TOTAL NET TAKE-HOME PAY</span>
                            <span class="text-xs font-semibold text-emerald-400">Payment Status: ${p.status}</span>
                        </div>
                        <div class="font-mono text-2xl font-black text-[#00c853]">
                            ₱${parseFloat(p.net_pay).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                        </div>
                    </div>

                    <!-- Signatures / Certification -->
                    <div class="mt-8 pt-4 border-t border-slate-200 grid grid-cols-2 gap-8 text-center text-xs">
                        <div>
                            <div class="h-10 border-b border-slate-400 border-dashed"></div>
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mt-1.5">Prepared by ANANEO</span>
                            <span class="font-bold text-slate-800 text-[11px]">Accounting Dept.</span>
                        </div>
                        <div>
                            <div class="h-10 border-b border-slate-400 border-dashed"></div>
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mt-1.5">Received & Acknowledged By</span>
                            <span class="font-bold text-slate-800 text-[11px]">${empName}</span>
                        </div>
                    </div>

                    <div class="mt-4 text-center text-[9px] text-slate-400">
                        ANANEO Solar Hub &bull; Weekly Field Wages Voucher &bull; Clean Direct Payout
                    </div>

                </div>
            `;

            document.getElementById('staffVoucherContent').innerHTML = html;
            document.getElementById('staffPayslipModal').classList.remove('hidden');
        }
    } catch (err) {
        console.error(err);
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>
