<?php
// admin/print_disbursal_advice.php
// Official Bank & GCash Payroll Disbursal Advice & Fund Release Authorization
// ANANEO Solar Hub - Corporate Banking Advice Document

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

ensureSolarWorkflowSchema($conn);

$filterStart  = trim($_GET['start_date'] ?? '');
$filterEnd    = trim($_GET['end_date'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterMethod = trim($_GET['method'] ?? '');
$autoPrint    = isset($_GET['autoprint']) && in_array(strtolower(trim((string)$_GET['autoprint'])), ['1', 'true', 'yes']);

// Build query for approved and paid disbursements
$sql = "
    SELECT p.*, 
           u.username, u.first_name, u.middle_name, u.last_name,
           u.position AS user_position, d.name AS dept_name
    FROM employee_payslips p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE p.status IN ('Approved', 'Paid')
";

$params = [];
$types = "";

if (!empty($filterStart) && !empty($filterEnd)) {
    $sql .= " AND p.payroll_period_start >= ? AND p.payroll_period_end <= ?";
    $params[] = $filterStart;
    $params[] = $filterEnd;
    $types .= "ss";
}

if (!empty($filterStatus) && in_array($filterStatus, ['Approved', 'Paid'])) {
    $sql .= " AND p.status = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

if (!empty($filterMethod)) {
    $sql .= " AND p.payment_method = ?";
    $params[] = $filterMethod;
    $types .= "s";
}

$sql .= " ORDER BY p.payment_method ASC, u.first_name ASC, p.id DESC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $records = [];
    while ($r = $res->fetch_assoc()) {
        $records[] = $r;
    }
    $stmt->close();
} else {
    $records = [];
}

// Compute channel breakdown
$channelTotals = [
    'Bank Transfer' => ['count' => 0, 'total' => 0.0],
    'GCash'         => ['count' => 0, 'total' => 0.0],
    'Cash'          => ['count' => 0, 'total' => 0.0],
    'Check'         => ['count' => 0, 'total' => 0.0],
];
$grandTotal = 0.0;

foreach ($records as $r) {
    $net = (float)$r['net_pay'];
    $m = $r['payment_method'] ?? 'Bank Transfer';
    if (!isset($channelTotals[$m])) {
        $channelTotals[$m] = ['count' => 0, 'total' => 0.0];
    }
    $channelTotals[$m]['count']++;
    $channelTotals[$m]['total'] += $net;
    $grandTotal += $net;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank &amp; GCash Payroll Disbursal Advice - ANANEO</title>
    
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
    <div class="no-print w-full max-w-4xl mb-4 bg-white/95 backdrop-blur-md p-3 sm:p-4 rounded-2xl border border-slate-200/80 shadow-md flex items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-xs font-bold text-slate-600">
            <a href="payroll.php?tab=disbursements" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-800 hover:bg-slate-100 transition-all flex items-center gap-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span>Back to Disbursals</span>
            </a>
            <span class="text-slate-300">•</span>
            <span>Bank &amp; GCash Transfer Advice</span>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs flex items-center gap-1.5 transition-all shadow-xs cursor-pointer active:scale-95">
                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Print Advice Sheet</span>
            </button>
            <button type="button" onclick="window.close()" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-xs transition-all cursor-pointer">
                Close
            </button>
        </div>
    </div>

    <!-- Official Printable Disbursal Advice Document -->
    <div class="print-card w-full max-w-4xl bg-white border border-slate-300 rounded-3xl p-6 sm:p-8 shadow-xl text-slate-900 relative">
        
        <!-- Document Header -->
        <div class="flex items-start justify-between pb-4 border-b-2 border-slate-300">
            <div class="flex items-center gap-3.5">
                <img src="../assets/logo.png" alt="ANANEO Logo" class="h-12 w-auto object-contain" onerror="this.style.display='none'">
                <div>
                    <h1 class="text-lg font-black tracking-tight uppercase leading-tight text-slate-900">ANANEO SOLAR HUB</h1>
                    <p class="text-xs text-slate-600 font-bold leading-tight">Solar Power &amp; Construction Engineering</p>
                    <p class="text-[11px] text-slate-400 font-medium">Cabanatuan City, Nueva Ecija, Philippines</p>
                </div>
            </div>

            <div class="text-right">
                <span class="inline-block px-3 py-1 rounded-lg text-[10px] font-black bg-emerald-700 text-white uppercase tracking-wider">
                    PAYROLL DISBURSAL ADVICE
                </span>
                <div class="text-[11px] text-slate-500 font-medium mt-1">Generated: <?php echo date('F d, Y • h:i A'); ?> (PST)</div>
                <div class="text-[11px] text-slate-400 font-mono">Reference: ADV-<?php echo date('Ymd-Hi'); ?></div>
            </div>
        </div>

        <!-- Purpose & Notice -->
        <div class="py-3 text-xs text-slate-600 border-b border-slate-200 flex items-center justify-between">
            <div>
                <strong>Purpose:</strong> Authorized Release &amp; Electronic Fund Transfer of Weekly Field Crew Payroll.
            </div>
            <div class="font-mono text-slate-500">
                Total Records: <strong class="text-slate-900"><?php echo count($records); ?></strong>
            </div>
        </div>

        <!-- Summary by Channel Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 my-4 text-xs">
            <?php foreach ($channelTotals as $chName => $chData): ?>
            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200">
                <span class="text-[10px] font-black uppercase text-slate-400 block"><?php echo htmlspecialchars($chName); ?></span>
                <span class="text-base font-black text-slate-900 mt-0.5 block font-mono">₱<?php echo number_format($chData['total'], 2); ?></span>
                <span class="text-[10px] text-slate-500 font-semibold"><?php echo $chData['count']; ?> transaction(s)</span>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Disbursals Table -->
        <div class="border border-slate-300 rounded-2xl overflow-hidden my-4 text-xs">
            <table class="w-full text-left">
                <thead class="bg-slate-100 text-slate-700 uppercase text-[10px] font-black tracking-wider border-b border-slate-300">
                    <tr>
                        <th class="py-2.5 px-3 w-10 text-center">#</th>
                        <th class="py-2.5 px-3">Employee Name</th>
                        <th class="py-2.5 px-3">Position &amp; Dept</th>
                        <th class="py-2.5 px-3">Payment Channel</th>
                        <th class="py-2.5 px-3">Account / GCash #</th>
                        <th class="py-2.5 px-3">Status</th>
                        <th class="py-2.5 px-3 text-right">Net Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    <?php if (empty($records)): ?>
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">No approved or paid disbursal records found matching criteria.</td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $idx = 1;
                        foreach ($records as $r): 
                            $eName = trim(($r['first_name'] ?? '') . ' ' . (!empty($r['middle_name']) ? $r['middle_name'] . ' ' : '') . ($r['last_name'] ?? '')) ?: $r['username'];
                        ?>
                        <tr class="hover:bg-slate-50/80">
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono"><?php echo $idx++; ?></td>
                            <td class="py-2.5 px-3 font-bold text-slate-900"><?php echo htmlspecialchars($eName); ?></td>
                            <td class="py-2.5 px-3 text-[11px] text-slate-600"><?php echo htmlspecialchars($r['user_position'] ?: 'Solar Tech'); ?> &bull; <?php echo htmlspecialchars($r['dept_name'] ?: 'Ops'); ?></td>
                            <td class="py-2.5 px-3 font-semibold text-slate-800"><?php echo htmlspecialchars($r['payment_method']); ?> (<?php echo htmlspecialchars($r['bank_name'] ?: 'Direct'); ?>)</td>
                            <td class="py-2.5 px-3 font-mono font-bold text-slate-900"><?php echo htmlspecialchars($r['account_number'] ?: 'Cash Payout'); ?></td>
                            <td class="py-2.5 px-3">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-bold <?php echo $r['status'] === 'Paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'; ?>">
                                    <?php echo htmlspecialchars($r['status']); ?>
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">₱<?php echo number_format($r['net_pay'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="bg-slate-900 text-white font-black text-xs border-t-2 border-slate-900">
                    <tr>
                        <td colspan="6" class="py-3 px-3 uppercase tracking-wider">Total Authorized Disbursal Amount</td>
                        <td class="py-3 px-3 text-right font-mono text-emerald-400 text-sm">₱<?php echo number_format($grandTotal, 2); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Corporate Authorization Sign-offs -->
        <div class="mt-8 pt-6 border-t-2 border-slate-300 grid grid-cols-3 gap-6 text-center text-xs">
            <div>
                <div class="h-12 border-b border-slate-400 border-dashed"></div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Prepared By</span>
                <span class="font-bold text-slate-900 text-xs block">ANANEO Payroll Officer</span>
                <span class="text-[10px] text-slate-400">HR &amp; Timekeeping Division</span>
            </div>
            <div>
                <div class="h-12 border-b border-slate-400 border-dashed"></div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Verified &amp; Audited By</span>
                <span class="font-bold text-slate-900 text-xs block">Head of Accounting</span>
                <span class="text-[10px] text-slate-400">Finance &amp; Treasury</span>
            </div>
            <div>
                <div class="h-12 border-b border-slate-400 border-dashed"></div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Approved for Release By</span>
                <span class="font-bold text-slate-900 text-xs block">Managing Director / COO</span>
                <span class="text-[10px] text-slate-400">Executive Management</span>
            </div>
        </div>

        <!-- Footer Verification Stamp -->
        <div class="mt-8 pt-3 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400 font-mono">
            <span>ANANEO SOLAR HUB &bull; Corporate Fund Disbursal Authorization</span>
            <span>Document ID: ASH-DISB-<?php echo date('Ymd-His'); ?></span>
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

