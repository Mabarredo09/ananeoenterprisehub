<?php
// admin/print_payslip.php
// Official Printable Employee Payslip Voucher - ANANEO Solar Hub
// Dual-Rate (Solar vs Construction) Zero-Deductions Payout Record

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); 
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$isAdmin = (isset($_SESSION['role']) && strtolower(trim($_SESSION['role'])) === 'admin');
$currentUserId = (int)$_SESSION['user_id'];
$payslipId = (int)($_GET['id'] ?? 0);
$autoPrint = isset($_GET['autoprint']) && in_array(strtolower(trim((string)$_GET['autoprint'])), ['1', 'true', 'yes']);

if ($payslipId <= 0) {
    die("Invalid Payslip ID specified.");
}

$stmt = $conn->prepare("
    SELECT p.*, 
           u.username, u.first_name, u.middle_name, u.last_name, u.email, u.phone_number,
           u.position AS user_position, u.role AS user_role,
           d.name AS dept_name
    FROM employee_payslips p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE p.id = ?
");
$stmt->bind_param("i", $payslipId);
$stmt->execute();
$payslip = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$payslip) {
    die("Payslip record not found.");
}

if (!$isAdmin && (int)$payslip['user_id'] !== $currentUserId) {
    die("Access denied. You can only view and print your own payslips.");
}

$empName = trim(($payslip['first_name'] ?? '') . ' ' . (!empty($payslip['middle_name']) ? $payslip['middle_name'] . ' ' : '') . ($payslip['last_name'] ?? '')) ?: $payslip['username'];
$empPosition = $payslip['user_position'] ?: 'Solar Technician';
$empDept = $payslip['dept_name'] ?: 'Field Operations';

$deptBreakdown = [];
if (!empty($payslip['department_breakdown_json'])) {
    $parsed = json_decode($payslip['department_breakdown_json'], true);
    if (is_array($parsed)) {
        $deptBreakdown = $parsed;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Payslip Voucher - <?php echo htmlspecialchars($payslip['payslip_number']); ?></title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        @page {
            size: portrait;
            margin: 10mm;
        }
        
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            box-sizing: border-box;
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .print-card {
                border: 1.5px solid #cbd5e1 !important;
                box-shadow: none !important;
                margin: 0 !important;
                max-width: 100% !important;
                border-radius: 12px !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 min-h-screen p-4 sm:p-8 font-sans text-slate-800 antialiased flex flex-col items-center">

    <!-- Top Action Bar (Screen Only) -->
    <div class="no-print w-full max-w-2xl mb-4 bg-white/95 backdrop-blur-md p-3 sm:p-4 rounded-2xl border border-slate-200/80 shadow-md flex items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-xs font-bold text-slate-600">
            <a href="payroll.php" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-800 hover:bg-slate-100 transition-all flex items-center gap-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span>Back to Payroll</span>
            </a>
            <span class="text-slate-300">•</span>
            <span class="font-mono text-slate-900"><?php echo htmlspecialchars($payslip['payslip_number']); ?></span>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs flex items-center gap-1.5 transition-all shadow-xs cursor-pointer active:scale-95">
                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Print Payslip</span>
            </button>
            <button type="button" onclick="window.close()" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-xs transition-all cursor-pointer">
                Close
            </button>
        </div>
    </div>

    <!-- Official Printable Payslip Voucher Document -->
    <div class="print-card w-full max-w-2xl bg-white border border-slate-300 rounded-3xl p-6 sm:p-8 shadow-xl text-slate-900 relative overflow-hidden">
        
        <!-- Header Banner -->
        <div class="flex items-start justify-between pb-5 border-b-2 border-slate-200">
            <div class="flex items-center gap-3.5">
                <img src="../assets/logo.png" alt="ANANEO Logo" class="h-12 w-auto object-contain" onerror="this.style.display='none'">
                <div>
                    <h1 class="text-lg font-black tracking-tight uppercase leading-tight text-slate-900">ANANEO SOLAR HUB</h1>
                    <p class="text-xs text-slate-600 font-bold leading-tight">Solar Power &amp; Construction Engineering</p>
                    <p class="text-[11px] text-slate-400 font-medium">Cabanatuan City, Nueva Ecija, Philippines</p>
                </div>
            </div>
            
            <div class="text-right">
                <span class="inline-block px-3 py-1 rounded-lg text-[10px] font-black bg-slate-900 text-white uppercase tracking-wider">
                    OFFICIAL PAYSLIP VOUCHER
                </span>
                <div class="font-mono text-sm font-black text-slate-900 mt-1.5"><?php echo htmlspecialchars($payslip['payslip_number']); ?></div>
                <div class="text-[11px] text-slate-500 font-medium">Release Date: <?php echo date('M d, Y', strtotime($payslip['payment_date'])); ?></div>
            </div>
        </div>

        <!-- Employee & Compensation Profile -->
        <div class="grid grid-cols-2 gap-6 py-4 border-b border-slate-200 text-xs">
            <div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Employee Details</span>
                <span class="font-black text-slate-900 text-sm block mt-0.5"><?php echo htmlspecialchars($empName); ?></span>
                <span class="text-xs text-slate-600 font-semibold block mt-0.5"><?php echo htmlspecialchars($empPosition); ?> &bull; <?php echo htmlspecialchars($empDept); ?></span>
                <div class="mt-2 text-[11px] font-mono text-slate-600 space-y-0.5">
                    <div>Disbursed via: <strong class="text-slate-800"><?php echo htmlspecialchars($payslip['payment_method']); ?></strong> (<?php echo htmlspecialchars($payslip['bank_name'] ?: 'Direct'); ?>)</div>
                    <div>Account #: <strong class="text-slate-900"><?php echo htmlspecialchars($payslip['account_number'] ?: 'Cash Payout'); ?></strong></div>
                </div>
            </div>

            <div class="text-right">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Pay Period (Weekly)</span>
                <span class="font-black text-slate-900 text-xs block mt-0.5">
                    <?php echo date('F d', strtotime($payslip['payroll_period_start'])); ?> – <?php echo date('F d, Y', strtotime($payslip['payroll_period_end'])); ?>
                </span>
                <span class="text-[11px] text-slate-500 font-mono block mt-0.5">
                    Cycle: Week <?php echo date('W', strtotime($payslip['payroll_period_start'])); ?> (<?php echo number_format($payslip['days_worked'], 1); ?> total days worked)
                </span>
                <div class="mt-2 text-[11px] text-slate-600 space-y-0.5">
                    <div>Solar Daily Rate: <strong class="font-mono text-emerald-800">₱<?php echo number_format($payslip['solar_daily_rate'], 2); ?></strong> / day</div>
                    <div>Civil Daily Rate: <strong class="font-mono text-orange-800">₱<?php echo number_format($payslip['construction_daily_rate'], 2); ?></strong> / day</div>
                </div>
            </div>
        </div>

        <!-- Itemized Wages Breakdown -->
        <div class="py-4 text-xs space-y-3">
            <div class="pb-1.5 border-b border-slate-300 font-black text-slate-800 uppercase tracking-wider flex justify-between text-[11px]">
                <span>Earnings Description</span>
                <span>Amount (PHP)</span>
            </div>

            <div class="space-y-2 divide-y divide-slate-100 font-medium">
                
                <?php if (!empty($deptBreakdown)): ?>
                    <?php foreach ($deptBreakdown as $item): ?>
                        <div class="flex justify-between py-1.5 text-slate-800">
                            <div>
                                <span class="font-bold text-slate-900"><?php echo htmlspecialchars($item['department']); ?></span>
                                <span class="text-[10px] text-slate-500 block"><?php echo number_format((float)$item['days'], 1); ?> days @ ₱<?php echo number_format((float)$item['rate'], 2); ?> / day</span>
                            </div>
                            <span class="font-mono font-bold text-slate-900">₱<?php echo number_format((float)$item['pay'], 2); ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="flex justify-between py-1.5 text-slate-800">
                        <div>
                            <span class="font-bold text-slate-900">Solar Operations</span>
                            <span class="text-[10px] text-slate-500 block"><?php echo number_format((float)$payslip['solar_days_worked'], 1); ?> days @ ₱<?php echo number_format((float)$payslip['solar_daily_rate'], 2); ?> / day</span>
                        </div>
                        <span class="font-mono font-bold text-slate-900">₱<?php echo number_format((float)$payslip['solar_basic_pay'], 2); ?></span>
                    </div>

                    <div class="flex justify-between py-1.5 text-slate-800">
                        <div>
                            <span class="font-bold text-slate-900">Civil &amp; Construction Operations</span>
                            <span class="text-[10px] text-slate-500 block"><?php echo number_format((float)$payslip['construction_days_worked'], 1); ?> days @ ₱<?php echo number_format((float)$payslip['construction_daily_rate'], 2); ?> / day</span>
                        </div>
                        <span class="font-mono font-bold text-slate-900">₱<?php echo number_format((float)$payslip['construction_basic_pay'], 2); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ((float)$payslip['overtime_pay'] > 0): ?>
                    <div class="flex justify-between py-1.5 text-slate-800">
                        <div>
                            <span class="font-bold text-purple-900">Straight-Time Overtime</span>
                            <span class="text-[10px] text-slate-500 block"><?php echo number_format((float)$payslip['overtime_hours'], 1); ?> hrs @ ₱<?php echo number_format((float)$payslip['solar_daily_rate'] / 8, 2); ?> / hr</span>
                        </div>
                        <span class="font-mono font-bold text-purple-900">+₱<?php echo number_format((float)$payslip['overtime_pay'], 2); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ((float)$payslip['bonuses'] > 0): ?>
                    <div class="flex justify-between py-1.5 text-slate-800">
                        <div>
                            <span class="font-bold text-emerald-900">Special Field Incentive / Bonus</span>
                        </div>
                        <span class="font-mono font-bold text-emerald-900">+₱<?php echo number_format((float)$payslip['bonuses'], 2); ?></span>
                    </div>
                <?php endif; ?>

            </div>

            <!-- Deductions Policy Banner -->
            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs mt-3">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span class="font-bold text-slate-700">Company Zero Deductions Policy</span>
                    <span class="text-[11px] text-slate-400 font-medium">(No statutory or penalty reductions on daily crew wages)</span>
                </div>
                <span class="font-mono font-bold text-slate-800">₱0.00</span>
            </div>
        </div>

        <!-- Net Disbursed Highlight Banner -->
        <div class="p-5 rounded-2xl bg-slate-900 text-white flex items-center justify-between shadow-md mt-4">
            <div>
                <span class="text-[10px] uppercase font-black text-slate-400 block tracking-wider">NET PAYOUT AMOUNT</span>
                <span class="text-xs font-bold text-emerald-400 mt-0.5 block">Disbursement Status: <?php echo htmlspecialchars($payslip['status']); ?></span>
            </div>
            <div class="font-mono text-3xl font-black text-white">
                ₱<?php echo number_format((float)$payslip['net_pay'], 2); ?>
            </div>
        </div>

        <!-- Signatures & Authorization Blocks -->
        <div class="mt-8 pt-5 border-t border-slate-300 grid grid-cols-2 gap-10 text-center text-xs">
            <div>
                <div class="h-12 border-b border-slate-400 border-dashed"></div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Prepared By</span>
                <span class="font-bold text-slate-900 text-xs block">ANANEO Payroll Officer</span>
                <span class="text-[10px] text-slate-400">Finance &amp; Operations Division</span>
            </div>
            <div>
                <div class="h-12 border-b border-slate-400 border-dashed"></div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Received &amp; Acknowledged By</span>
                <span class="font-bold text-slate-900 text-xs block"><?php echo htmlspecialchars($empName); ?></span>
                <span class="text-[10px] text-slate-400">Employee Signature over Printed Name</span>
            </div>
        </div>

        <!-- Footer Verification Stamp -->
        <div class="mt-6 pt-3 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400 font-mono">
            <span>ANANEO SOLAR HUB &bull; Official Dual-Rate Payroll Record</span>
            <span>Generated: <?php echo date('Y-m-d H:i:s'); ?> (PST)</span>
        </div>

    </div>

    <?php if ($autoPrint): ?>
    <script>
        window.addEventListener('load', () => {
            setTimeout(() => {
                window.print();
            }, 300);
        });
    </script>
    <?php endif; ?>

</body>
</html>

