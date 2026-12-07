<?php
// admin/employee_rates.php
// Dedicated Management Portal for Employee Daily Wage Rates (Solar vs Construction)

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

$pageTitle = 'Crew Wage Rates Configuration (Solar vs Construction)';

// Filter parameters
$searchQuery = trim($_GET['q'] ?? '');
$filterDept  = trim($_GET['department'] ?? '');

// 1. Fetch Departments for filter
$deptRes = $conn->query("SELECT id, name FROM departments ORDER BY name ASC");
$departments = [];
if ($deptRes) {
    while ($d = $deptRes->fetch_assoc()) {
        $departments[] = $d;
    }
}

// 2. Query Staff with Wage Rates
$sql = "
    SELECT u.id, u.username, u.first_name, u.middle_name, u.last_name, u.email, u.phone_number,
           u.position, u.role, u.department_id, u.assigned_departments, u.department_rates_json,
           COALESCE(u.solar_daily_rate, 650.00) AS solar_daily_rate,
           COALESCE(u.construction_daily_rate, 750.00) AS construction_daily_rate,
           COALESCE(u.payment_method, 'Bank Transfer') AS payment_method,
           COALESCE(u.bank_name, 'BDO Unibank') AS bank_name,
           COALESCE(u.bank_account_no, '') AS bank_account_no,
           d.name AS dept_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.status = 'active' AND u.role != 'admin'
";

$params = [];
$types = "";

if (!empty($filterDept)) {
    $sql .= " AND (d.name = ? OR u.department = ?)";
    $params[] = $filterDept;
    $params[] = $filterDept;
    $types .= "ss";
}

if (!empty($searchQuery)) {
    $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ? OR u.position LIKE ?)";
    $sw = "%{$searchQuery}%";
    $params[] = $sw;
    $params[] = $sw;
    $params[] = $sw;
    $params[] = $sw;
    $types .= "ssss";
}

$sql .= " ORDER BY u.first_name ASC, u.last_name ASC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $staffList = [];
    while ($r = $res->fetch_assoc()) {
        $staffList[] = $r;
    }
    $stmt->close();
} else {
    $staffList = [];
}

// Build department lookup map
$allDeptsCache = [];
foreach ($departments as $d) {
    $allDeptsCache[(int)$d['id']] = $d['name'];
}

// Attach resolved dynamic department rates to each staff member
foreach ($staffList as &$st) {
    $st['dept_rates'] = getEmployeeDepartmentRates($conn, $st, $allDeptsCache);
}
unset($st);

// 3. Compute Summary Metrics
$totalStaff = count($staffList);
$avgSolarRate = 0.0;
$avgConstRate = 0.0;
$maxRate = 0.0;

if ($totalStaff > 0) {
    $sumSolar = 0.0;
    $sumConst = 0.0;
    foreach ($staffList as $st) {
        $sRate = (float)$st['solar_daily_rate'];
        $cRate = (float)$st['construction_daily_rate'];
        $sumSolar += $sRate;
        $sumConst += $cRate;
        if ($sRate > $maxRate) $maxRate = $sRate;
        if ($cRate > $maxRate) $maxRate = $cRate;

        // Also check any custom department rates for peak rate
        if (!empty($st['dept_rates'])) {
            foreach ($st['dept_rates'] as $dr) {
                if ((float)$dr['rate'] > $maxRate) {
                    $maxRate = (float)$dr['rate'];
                }
            }
        }
    }
    $avgSolarRate = $sumSolar / $totalStaff;
    $avgConstRate = $sumConst / $totalStaff;
}

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- Top Header Banner -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-black bg-purple-50 text-purple-700 border border-purple-200">
                    <span class="w-2 h-2 rounded-full bg-purple-600 animate-pulse"></span>
                    <span>Dual Wage Architecture</span>
                </span>
                <span class="text-xs text-slate-400 font-semibold">&bull; Solar vs Construction Work</span>
            </div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                <svg class="w-7 h-7 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                <span>Crew Wage Rate Configurations</span>
            </h1>
            <p class="text-xs text-slate-500 font-medium mt-0.5">
                Configure distinct daily wage rates for each crew member. Weekly payroll automatically cross-references attendance work types (☀️ Solar vs 🏗️ Construction).
            </p>
        </div>

        <!-- Action Links -->
        <div class="flex items-center gap-2.5 flex-wrap">
            <a href="payroll.php" class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black transition-all flex items-center gap-2 shadow-sm active:scale-95 cursor-pointer">
                <svg class="w-4 h-4 text-[#00c853]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span>Weekly Payroll</span>
            </a>
            <a href="payroll.php?tab=disbursements" class="px-3.5 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition-all flex items-center gap-1.5 border border-emerald-200/80 shadow-2xs cursor-pointer">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span>Approved Disbursals</span>
            </a>
            <a href="attendance.php" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-all flex items-center gap-2 cursor-pointer">
                <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                <span>Daily Attendance</span>
            </a>
            <button type="button" onclick="openBulkRateModal()" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-[#0091ea] hover:from-purple-700 hover:to-[#0077c2] text-white text-xs font-black transition-all flex items-center gap-2 shadow-md shadow-purple-500/20 active:scale-95 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span>Bulk Apply Rates</span>
            </button>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- Total Crew Members -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Active Crew Configured</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block"><?php echo $totalStaff; ?> <span class="text-xs font-bold text-slate-400">technicians</span></span>
                <span class="text-[11px] text-purple-600 font-bold">100% Rate Coverage</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-purple-50 text-purple-600 border border-purple-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
        </div>

        <!-- Average Solar Daily Rate -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Average Solar Daily Rate</span>
                <span class="text-2xl font-black text-emerald-800 mt-1 block">₱<?php echo number_format($avgSolarRate, 2); ?></span>
                <span class="text-[11px] text-emerald-600 font-bold">₱<?php echo number_format($avgSolarRate / 8, 2); ?>/hr equiv. (8h shift)</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 border border-emerald-100 flex items-center justify-center shrink-0">
                <span class="text-2xl">☀️</span>
            </div>
        </div>

        <!-- Average Construction Daily Rate -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Average Construction Rate</span>
                <span class="text-2xl font-black text-orange-800 mt-1 block">₱<?php echo number_format($avgConstRate, 2); ?></span>
                <span class="text-[11px] text-orange-600 font-bold">₱<?php echo number_format($avgConstRate / 8, 2); ?>/hr equiv. (8h shift)</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-orange-50 text-orange-600 border border-orange-100 flex items-center justify-center shrink-0">
                <span class="text-2xl">🏗️</span>
            </div>
        </div>

        <!-- Highest Configured Rate -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Peak Daily Wage</span>
                <span class="text-2xl font-black text-slate-900 mt-1 block">₱<?php echo number_format($maxRate, 2); ?></span>
                <span class="text-[11px] text-blue-600 font-bold">Master Electrician / Lead</span>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 border border-blue-100 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            </div>
        </div>

    </div>

    <!-- Search & Filter Toolbar -->
    <div class="bg-white rounded-3xl p-4 border border-slate-200/80 shadow-xs">
        <form method="GET" action="employee_rates.php" class="flex flex-wrap items-center gap-3">
            
            <!-- Department Filter -->
            <div class="flex items-center gap-1.5">
                <span class="text-xs font-bold text-slate-600">Department:</span>
                <select name="department" class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?php echo htmlspecialchars($d['name']); ?>" <?php echo ($filterDept === $d['name']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($d['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Search Field -->
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="q" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="Search technician name, role, username..." class="w-full px-3.5 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-medium text-slate-800 focus:ring-2 focus:ring-purple-500/30">
            </div>

            <button type="submit" class="px-4 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold transition-all shadow-xs cursor-pointer">
                Filter
            </button>

            <?php if (!empty($searchQuery) || !empty($filterDept)): ?>
                <a href="employee_rates.php" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all">
                    Reset
                </a>
            <?php endif; ?>

        </form>
    </div>

    <!-- Main Rates Configuration Table -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <span class="text-xs font-bold text-slate-700 flex items-center gap-2">
                <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                <span>Personnel Rates Directory</span>
            </span>
            <span class="text-xs font-bold text-slate-400"><?php echo count($staffList); ?> Personnel</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-slate-400 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Employee</th>
                        <th class="py-3.5 px-4">Role & Primary Dept</th>
                        <th class="py-3.5 px-4 min-w-[280px]">Configured Department Wage Rates</th>
                        <th class="py-3.5 px-4">☀️ Solar Base Rate</th>
                        <th class="py-3.5 px-4">🏗️ Construction Base Rate</th>
                        <th class="py-3.5 px-4">Disbursement Method</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($staffList)): ?>
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                </div>
                                <span class="font-bold text-slate-600 block">No personnel found</span>
                                <span class="text-[11px] text-slate-400">Try adjusting your search or department filter.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($staffList as $st): 
                            $stName = trim(($st['first_name'] ?? '') . ' ' . ($st['last_name'] ?? '')) ?: $st['username'];
                            $solarHourly = round($st['solar_daily_rate'] / 8, 2);
                            $constHourly = round($st['construction_daily_rate'] / 8, 2);
                        ?>
                        <tr class="hover:bg-slate-50/70 transition-colors" id="rateRow_<?php echo $st['id']; ?>">
                            
                            <!-- Employee Profile -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-xs shadow-xs">
                                        <?php echo strtoupper(substr($stName, 0, 1)); ?>
                                    </div>
                                    <div>
                                        <span class="font-bold text-slate-900 block"><?php echo htmlspecialchars($stName); ?></span>
                                        <span class="text-[10px] text-slate-400 font-mono">@<?php echo htmlspecialchars($st['username']); ?> &bull; ID #<?php echo $st['id']; ?></span>
                                    </div>
                                </div>
                            </td>

                            <!-- Role & Dept -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="font-bold text-slate-800 block"><?php echo htmlspecialchars($st['position'] ?? 'Technician'); ?></span>
                                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 mt-0.5">
                                    <?php echo htmlspecialchars($st['dept_name'] ?? 'Operations'); ?>
                                </span>
                            </td>

                            <!-- Dynamic Department Wage Rates Badges -->
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap gap-1.5" id="deptBadges_<?php echo $st['id']; ?>">
                                    <?php foreach ($st['dept_rates'] as $dr): 
                                        $isConst = (stripos($dr['dept_name'], 'construct') !== false || stripos($dr['dept_name'], 'civil') !== false);
                                        $icon = $isConst ? '🏗️' : '⚡';
                                        $badgeBg = $isConst ? 'bg-orange-50 text-orange-800 border-orange-200' : 'bg-emerald-50 text-emerald-800 border-emerald-200';
                                    ?>
                                        <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[11px] font-bold border <?php echo $badgeBg; ?> shadow-2xs">
                                            <span><?php echo $icon; ?></span>
                                            <span class="font-extrabold text-slate-900"><?php echo htmlspecialchars($dr['dept_name']); ?>:</span>
                                            <span class="font-mono font-black">₱<?php echo number_format($dr['rate'], 2); ?></span>
                                            <span class="text-[9px] opacity-75 font-semibold">(₱<?php echo number_format($dr['hourly_rate'], 2); ?>/h)</span>
                                            <?php if (!empty($dr['is_primary'])): ?>
                                                <span class="ml-0.5 px-1 py-0.2 rounded text-[8px] font-black uppercase bg-slate-200/80 text-slate-700">Primary</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="mt-1.5">
                                    <button type="button" 
                                            onclick="openDeptRatesModal(<?php echo htmlspecialchars(json_encode([
                                                'id' => (int)$st['id'],
                                                'name' => $stName,
                                                'username' => $st['username'],
                                                'position' => $st['position'] ?? 'Technician',
                                                'dept_id' => (int)($st['department_id'] ?? 0),
                                                'dept_name' => $st['dept_name'] ?? 'Operations',
                                                'rates' => $st['dept_rates']
                                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>)"
                                            class="inline-flex items-center gap-1 text-[11px] font-bold text-purple-700 hover:text-purple-900 transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                                        <span>⚙️ Configure Department Rates</span>
                                    </button>
                                </div>
                            </td>

                            <!-- Solar Daily Rate -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-bold text-emerald-700 text-sm">₱</span>
                                        <input type="number" 
                                               id="solarRate_<?php echo $st['id']; ?>" 
                                               data-initial="<?php echo number_format($st['solar_daily_rate'], 2, '.', ''); ?>"
                                               value="<?php echo number_format($st['solar_daily_rate'], 2, '.', ''); ?>" 
                                               step="10" min="100" 
                                               oninput="onRateInputChanged(<?php echo $st['id']; ?>)"
                                               class="w-24 px-2.5 py-1.5 rounded-xl bg-slate-50 border border-slate-200 font-mono font-bold text-slate-900 text-xs focus:ring-2 focus:ring-[#00c853]/40">
                                        <span class="text-[10px] text-slate-400 font-semibold">/day</span>
                                    </div>
                                    <span id="solarEquiv_<?php echo $st['id']; ?>" class="text-[10px] text-emerald-700 font-semibold block">
                                        ₱<?php echo number_format($solarHourly, 2); ?>/hr
                                    </span>
                                </div>
                            </td>

                            <!-- Construction Daily Rate -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-bold text-orange-700 text-sm">₱</span>
                                        <input type="number" 
                                               id="constRate_<?php echo $st['id']; ?>" 
                                               data-initial="<?php echo number_format($st['construction_daily_rate'], 2, '.', ''); ?>"
                                               value="<?php echo number_format($st['construction_daily_rate'], 2, '.', ''); ?>" 
                                               step="10" min="100" 
                                               oninput="onRateInputChanged(<?php echo $st['id']; ?>)"
                                               class="w-24 px-2.5 py-1.5 rounded-xl bg-slate-50 border border-slate-200 font-mono font-bold text-slate-900 text-xs focus:ring-2 focus:ring-orange-500/40">
                                        <span class="text-[10px] text-slate-400 font-semibold">/day</span>
                                    </div>
                                    <span id="constEquiv_<?php echo $st['id']; ?>" class="text-[10px] text-orange-700 font-semibold block">
                                        ₱<?php echo number_format($constHourly, 2); ?>/hr
                                    </span>
                                </div>
                            </td>

                            <!-- Payment Disbursement Info -->
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="text-xs font-bold text-slate-800 block"><?php echo htmlspecialchars($st['payment_method']); ?></span>
                                <span class="text-[10px] text-slate-400 font-mono">
                                    <?php echo htmlspecialchars($st['bank_name']); ?> 
                                    <?php echo !empty($st['bank_account_no']) ? ('(' . htmlspecialchars($st['bank_account_no']) . ')') : ''; ?>
                                </span>
                            </td>

                            <!-- Actions -->
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" 
                                            onclick="openDeptRatesModal(<?php echo htmlspecialchars(json_encode([
                                                'id' => (int)$st['id'],
                                                'name' => $stName,
                                                'username' => $st['username'],
                                                'position' => $st['position'] ?? 'Technician',
                                                'dept_id' => (int)($st['department_id'] ?? 0),
                                                'dept_name' => $st['dept_name'] ?? 'Operations',
                                                'rates' => $st['dept_rates']
                                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>)" 
                                            class="px-2.5 py-1.5 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-700 font-bold text-xs transition-all flex items-center gap-1 border border-purple-200 shadow-2xs cursor-pointer active:scale-95"
                                            title="Configure Department Wage Rates">
                                        <svg class="w-3.5 h-3.5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                                        <span>Dept Rates</span>
                                    </button>

                                    <button type="button" 
                                            onclick="saveEmployeeRates(<?php echo $st['id']; ?>)" 
                                            id="btnSaveRate_<?php echo $st['id']; ?>" 
                                            disabled
                                            class="px-2.5 py-1.5 rounded-xl bg-slate-100 text-slate-400 font-bold text-xs transition-all flex items-center gap-1 cursor-not-allowed opacity-50 shadow-none"
                                            title="Save Base Rates">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        <span>Save</span>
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

<!-- Bulk Apply Rates Modal -->
<div id="bulkRateModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="relative w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <div>
                <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                    <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    <span>Bulk Apply Wage Rates</span>
                </h3>
                <p class="text-[11px] text-slate-400 font-semibold mt-0.5">Quickly apply standard rates to all listed employees.</p>
            </div>
            <button type="button" onclick="closeBulkRateModal()" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-all cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="bulkRateForm" onsubmit="handleBulkRateSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
                <div class="p-3.5 rounded-2xl bg-purple-50/80 border border-purple-200 text-purple-900 text-[11px] leading-relaxed">
                    <span class="font-bold block mb-1">⚡ Notice:</span>
                    This will update the default Solar and Construction daily wage rates for all <span class="font-bold"><?php echo count($staffList); ?> active crew members</span> listed on this view.
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Standard Solar Daily Rate (₱)</label>
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-emerald-700 text-sm">₱</span>
                        <input type="number" id="bulkSolarRate" value="650.00" step="10" min="100" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 font-mono font-bold text-slate-800">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Standard Construction Daily Rate (₱)</label>
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-orange-700 text-sm">₱</span>
                        <input type="number" id="bulkConstRate" value="750.00" step="10" min="100" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 font-mono font-bold text-slate-800">
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/50 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeBulkRateModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="btnApplyBulk" class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-black transition-all shadow-md active:scale-95 flex items-center gap-2 cursor-pointer">
                    <span>Apply to All (<?php echo count($staffList); ?>)</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- DYNAMIC DEPARTMENT WAGE RATES MODAL -->
<div id="deptRatesModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="relative w-full max-w-2xl bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-purple-600 to-[#0091ea] text-white flex items-center justify-center font-black text-sm shadow-sm" id="modalEmpAvatar">
                    U
                </div>
                <div>
                    <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                        <span id="modalEmpName">Employee Name</span>
                        <span class="text-xs font-mono font-bold text-slate-400" id="modalEmpUsername">@username</span>
                    </h3>
                    <p class="text-xs text-slate-500 font-medium">Configure department-specific daily & hourly wage rates</p>
                </div>
            </div>
            <button type="button" onclick="closeDeptRatesModal()" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-all cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Body -->
        <div class="flex-1 min-h-0 overflow-y-auto p-6 space-y-5 custom-scrollbar text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            
            <!-- Information Notice Banner -->
            <div class="p-3.5 rounded-2xl bg-purple-50/80 border border-purple-200 text-purple-900 text-[11px] leading-relaxed flex items-start gap-2.5">
                <span class="text-base">💡</span>
                <div>
                    <span class="font-bold block">Dynamic Department Wages:</span>
                    When this employee clocks in under any of these departments, weekly payroll will automatically compute their basic pay using that department's specific daily rate.
                </div>
            </div>

            <!-- Active Department Rates List -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span>Active Configured Department Rates</span>
                    </span>
                    <span class="text-[11px] text-slate-400 font-bold" id="modalActiveDeptCount">0 Departments</span>
                </div>

                <div class="space-y-2.5" id="modalDeptRowsContainer">
                    <!-- Populated dynamically via JS -->
                </div>
            </div>

            <!-- ADD NEW DEPARTMENT SECTION -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/90 space-y-3">
                <span class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add Department Rate for this Employee</span>
                </span>
                
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                    <div class="sm:col-span-6">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Company Department</label>
                        <select id="modalAddDeptSelect" onchange="onModalAddDeptChange()" class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-800">
                            <!-- Populated dynamically -->
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Daily Rate (₱)</label>
                        <input type="number" id="modalAddDeptRate" step="10" min="100" value="650.00" class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 font-mono font-bold text-slate-900 text-xs">
                    </div>
                    <div class="sm:col-span-3">
                        <button type="button" onclick="addDeptToModalList()" class="w-full py-2 px-3 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs transition-all flex items-center justify-center gap-1.5 shadow-sm active:scale-95 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Add Rate</span>
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <!-- Footer -->
        <div class="px-6 py-4 border-t border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0" style="flex-shrink: 0;">
            <span class="text-[11px] text-slate-400 font-medium">Changes take effect immediately on next payroll generation.</span>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeDeptRatesModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="btnSaveModalDeptRates" onclick="submitModalDeptRates()" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-black transition-all shadow-md shadow-purple-500/20 active:scale-95 flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Department Rates</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
window.allCompanyDepartments = <?php echo json_encode($departments); ?>;
let currentDeptUserData = null;
let currentDeptList = [];

function openDeptRatesModal(userData) {
    currentDeptUserData = userData;
    currentDeptList = JSON.parse(JSON.stringify(userData.rates || []));

    document.getElementById('modalEmpName').innerText = userData.name;
    document.getElementById('modalEmpUsername').innerText = `@${userData.username} • ID #${userData.id}`;
    document.getElementById('modalEmpAvatar').innerText = (userData.name || 'U').charAt(0).toUpperCase();

    renderModalDeptRows();
    updateModalDeptDropdown();

    document.getElementById('deptRatesModal').classList.remove('hidden');
}

function closeDeptRatesModal() {
    document.getElementById('deptRatesModal').classList.add('hidden');
    currentDeptUserData = null;
    currentDeptList = [];
}

function renderModalDeptRows() {
    const container = document.getElementById('modalDeptRowsContainer');
    const countBadge = document.getElementById('modalActiveDeptCount');
    if (!container) return;

    if (countBadge) countBadge.innerText = `${currentDeptList.length} Department${currentDeptList.length === 1 ? '' : 's'}`;

    if (currentDeptList.length === 0) {
        container.innerHTML = `
            <div class="py-6 text-center text-slate-400 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                <span class="block text-xs font-bold text-slate-600">No departments configured yet</span>
                <span class="text-[10px]">Use the selector below to add department daily rates.</span>
            </div>
        `;
        return;
    }

    container.innerHTML = currentDeptList.map(dr => {
        const isConst = (dr.dept_name.toLowerCase().includes('construct') || dr.dept_name.toLowerCase().includes('civil'));
        const icon = isConst ? '🏗️' : '⚡';
        const hourly = (parseFloat(dr.rate) || 0) / 8;
        return `
            <div class="p-3 bg-white rounded-2xl border border-slate-200/90 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3" id="modalDeptRow_${dr.dept_id}">
                <div class="flex items-center gap-2.5">
                    <span class="text-lg">${icon}</span>
                    <div>
                        <div class="flex items-center gap-1.5">
                            <span class="font-black text-slate-900 text-xs">${dr.dept_name}</span>
                            ${dr.is_primary ? `<span class="px-1.5 py-0.2 rounded text-[8px] font-black uppercase bg-purple-100 text-purple-700 border border-purple-200">Primary</span>` : ''}
                        </div>
                        <span class="text-[10px] text-slate-400 font-medium">Hourly: <strong class="text-purple-700" id="modalDeptHourly_${dr.dept_id}">₱${hourly.toFixed(2)}/hr</strong> (Straight Rate)</span>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-end sm:self-center">
                    <div class="flex items-center gap-1.5 bg-slate-50 px-2.5 py-1 rounded-xl border border-slate-200">
                        <span class="text-xs font-bold text-slate-600">₱</span>
                        <input type="number" 
                               step="10" 
                               min="100" 
                               value="${parseFloat(dr.rate).toFixed(2)}" 
                               oninput="onModalDeptRateInput(${dr.dept_id}, this.value)"
                               class="w-24 bg-transparent font-mono font-black text-slate-900 text-xs outline-none">
                        <span class="text-[10px] text-slate-400 font-bold">/day</span>
                    </div>

                    ${!dr.is_primary ? `
                        <button type="button" 
                                onclick="removeModalDept(${dr.dept_id})" 
                                class="p-1.5 rounded-xl text-rose-500 hover:bg-rose-50 transition-colors cursor-pointer" 
                                title="Remove Department Rate">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    ` : `
                        <div class="w-7 h-7 flex items-center justify-center text-slate-300" title="Primary department cannot be removed">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        </div>
                    `}
                </div>
            </div>
        `;
    }).join('');
}

function updateModalDeptDropdown() {
    const sel = document.getElementById('modalAddDeptSelect');
    if (!sel) return;

    const configuredIds = currentDeptList.map(d => parseInt(d.dept_id));
    const available = window.allCompanyDepartments.filter(d => !configuredIds.includes(parseInt(d.id)));

    sel.innerHTML = '';
    if (available.length === 0) {
        sel.innerHTML = `<option value="">All company departments configured</option>`;
        sel.disabled = true;
        document.getElementById('modalAddDeptRate').disabled = true;
    } else {
        sel.disabled = false;
        document.getElementById('modalAddDeptRate').disabled = false;
        available.forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            sel.appendChild(opt);
        });
        onModalAddDeptChange();
    }
}

function onModalAddDeptChange() {
    const sel = document.getElementById('modalAddDeptSelect');
    const rateInput = document.getElementById('modalAddDeptRate');
    if (!sel || !rateInput) return;

    const selectedText = (sel.options[sel.selectedIndex]?.text || '').toLowerCase();
    const isConst = (selectedText.includes('construct') || selectedText.includes('civil'));
    rateInput.value = isConst ? '750.00' : '650.00';
}

function onModalDeptRateInput(deptId, val) {
    const numeric = parseFloat(val) || 0;
    const item = currentDeptList.find(d => parseInt(d.dept_id) === parseInt(deptId));
    if (item) {
        item.rate = numeric;
        item.hourly_rate = numeric / 8;
        const hourlyEl = document.getElementById(`modalDeptHourly_${deptId}`);
        if (hourlyEl) hourlyEl.innerText = `₱${(numeric / 8).toFixed(2)}/hr`;
    }
}

function removeModalDept(deptId) {
    currentDeptList = currentDeptList.filter(d => parseInt(d.dept_id) !== parseInt(deptId));
    renderModalDeptRows();
    updateModalDeptDropdown();
}

function addDeptToModalList() {
    const sel = document.getElementById('modalAddDeptSelect');
    const rateInput = document.getElementById('modalAddDeptRate');
    if (!sel || !rateInput || sel.disabled) return;

    const dId = parseInt(sel.value);
    const dName = sel.options[sel.selectedIndex]?.text || '';
    const rate = parseFloat(rateInput.value) || 0;

    if (!dId || rate <= 0) {
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Invalid Rate', 'Please select a department and enter a valid daily rate.');
        return;
    }

    currentDeptList.push({
        dept_id: dId,
        dept_name: dName,
        rate: rate,
        hourly_rate: rate / 8,
        is_primary: false
    });

    renderModalDeptRows();
    updateModalDeptDropdown();
}

async function submitModalDeptRates() {
    if (!currentDeptUserData) return;

    const btn = document.getElementById('btnSaveModalDeptRates');
    const origHtml = btn.innerHTML;
    btn.innerHTML = `<span class="inline-block animate-spin mr-1">↻</span> Saving...`;
    btn.disabled = true;

    try {
        const ratesMap = {};
        currentDeptList.forEach(d => {
            ratesMap[d.dept_id] = parseFloat(d.rate) || 0;
        });

        const formData = new FormData();
        formData.append('action', 'update_employee_rates');
        formData.append('user_id', currentDeptUserData.id);
        formData.append('department_rates', JSON.stringify(ratesMap));
        formData.append('replace_all_rates', '1');

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const res = await resp.json();

        if (res.success) {
            closeDeptRatesModal();
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.success('Department Rates Saved', res.message || 'Rates updated successfully!');
            }
            updateTableRowBadges(currentDeptUserData.id, currentDeptList);
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Save Failed', res.message || 'Unable to update department rates.');
            } else {
                alert(res.message);
            }
        }
    } catch (err) {
        console.error(err);
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Network Error', 'Connection failed.');
    } finally {
        btn.innerHTML = origHtml;
        btn.disabled = false;
    }
}

function updateTableRowBadges(userId, rates) {
    const container = document.getElementById(`deptBadges_${userId}`);
    if (!container) return;

    container.innerHTML = rates.map(dr => {
        const isConst = (dr.dept_name.toLowerCase().includes('construct') || dr.dept_name.toLowerCase().includes('civil'));
        const icon = isConst ? '🏗️' : '⚡';
        const badgeBg = isConst ? 'bg-orange-50 text-orange-800 border-orange-200' : 'bg-emerald-50 text-emerald-800 border-emerald-200';
        return `
            <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[11px] font-bold border ${badgeBg} shadow-2xs">
                <span>${icon}</span>
                <span class="font-extrabold text-slate-900">${dr.dept_name}:</span>
                <span class="font-mono font-black">₱${parseFloat(dr.rate).toFixed(2)}</span>
                <span class="text-[9px] opacity-75 font-semibold">(₱${(parseFloat(dr.rate)/8).toFixed(2)}/h)</span>
                ${dr.is_primary ? `<span class="ml-0.5 px-1 py-0.2 rounded text-[8px] font-black uppercase bg-slate-200/80 text-slate-700">Primary</span>` : ''}
            </div>
        `;
    }).join('');
}
function openBulkRateModal() {
    document.getElementById('bulkRateModal').classList.remove('hidden');
}

function closeBulkRateModal() {
    document.getElementById('bulkRateModal').classList.add('hidden');
}

// Live hourly & OT calculator per row
function updateEquivRates(userId) {
    const sInput = document.getElementById(`solarRate_${userId}`);
    const cInput = document.getElementById(`constRate_${userId}`);
    if (!sInput || !cInput) return;

    const sRate = parseFloat(sInput.value) || 0;
    const cRate = parseFloat(cInput.value) || 0;

    const sHourly = sRate / 8;
    const cHourly = cRate / 8;

    const sEquiv = document.getElementById(`solarEquiv_${userId}`);
    const cEquiv = document.getElementById(`constEquiv_${userId}`);
    if (sEquiv) sEquiv.innerText = `₱${sHourly.toFixed(2)}/hr (Straight Rate • No multiplier)`;
    if (cEquiv) cEquiv.innerText = `₱${cHourly.toFixed(2)}/hr (Straight Rate • No multiplier)`;
}

// Compare current rates against initial baseline to enable/disable Save button
function checkRateChanged(userId) {
    const sInput = document.getElementById(`solarRate_${userId}`);
    const cInput = document.getElementById(`constRate_${userId}`);
    const btn = document.getElementById(`btnSaveRate_${userId}`);
    if (!sInput || !cInput || !btn) return;

    const initSolar = parseFloat(sInput.getAttribute('data-initial')) || 0;
    const initConst = parseFloat(cInput.getAttribute('data-initial')) || 0;
    const curSolar = parseFloat(sInput.value) || 0;
    const curConst = parseFloat(cInput.value) || 0;

    const isDifferent = (Math.abs(curSolar - initSolar) > 0.001 || Math.abs(curConst - initConst) > 0.001);
    const isValid = curSolar > 0 && curConst > 0;

    if (isDifferent && isValid) {
        btn.disabled = false;
        btn.className = "px-3.5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs transition-all flex items-center gap-1.5 ml-auto cursor-pointer shadow-md shadow-purple-500/20 active:scale-95";
    } else {
        btn.disabled = true;
        btn.className = "px-3.5 py-2 rounded-xl bg-slate-100 text-slate-400 font-bold text-xs transition-all flex items-center gap-1.5 ml-auto cursor-not-allowed opacity-50 shadow-none";
    }
}

// Handler on editing either solar or construction rate input
function onRateInputChanged(userId) {
    updateEquivRates(userId);
    checkRateChanged(userId);
}

// Live Inline Wage Rate Updater
async function saveEmployeeRates(userId) {
    const sInput = document.getElementById(`solarRate_${userId}`);
    const cInput = document.getElementById(`constRate_${userId}`);
    const btn = document.getElementById(`btnSaveRate_${userId}`);
    if (!sInput || !cInput || !btn) return;

    const solarVal = parseFloat(sInput.value) || 0;
    const constVal = parseFloat(cInput.value) || 0;

    if (solarVal <= 0 || constVal <= 0) {
        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.error('Invalid Rates', 'Please enter valid daily rates for both Solar and Construction.');
        } else {
            alert('Please enter valid daily rates for both Solar and Construction.');
        }
        return;
    }

    const defaultBtnHtml = `<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><span>Save Rate</span>`;
    btn.innerHTML = `<span class="inline-block animate-spin mr-1">↻</span> Saving...`;
    btn.disabled = true;

    try {
        const formData = new FormData();
        formData.append('action', 'update_employee_rates');
        formData.append('user_id', userId);
        formData.append('solar_daily_rate', solarVal);
        formData.append('construction_daily_rate', constVal);

        const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
        const rawText = await resp.text();
        let res;
        try {
            res = JSON.parse(rawText);
        } catch (e) {
            console.error("Non-JSON Response:", rawText);
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Server Error', 'Invalid response from server.');
            }
            btn.innerHTML = defaultBtnHtml;
            checkRateChanged(userId);
            return;
        }

        if (res.success) {
            // Update baseline data-initial attributes to newly saved values
            sInput.setAttribute('data-initial', solarVal.toFixed(2));
            cInput.setAttribute('data-initial', constVal.toFixed(2));
            sInput.value = solarVal.toFixed(2);
            cInput.value = constVal.toFixed(2);
            updateEquivRates(userId);

            // Show temporary success feedback
            btn.className = "px-3.5 py-2 rounded-xl bg-emerald-600 text-white font-bold text-xs transition-all flex items-center gap-1.5 ml-auto shadow-md shadow-emerald-500/20";
            btn.innerHTML = `<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><span>Saved</span>`;

            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.toast('success', res.message || 'Rates updated successfully!');
            }

            // After timeout, restore button text and re-evaluate button state (disables because current == baseline)
            setTimeout(() => {
                btn.innerHTML = defaultBtnHtml;
                checkRateChanged(userId);
            }, 1200);
        } else {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Save Failed', res.message || 'Unable to update rates.');
            } else {
                alert(res.message || 'Unable to update rates.');
            }
            btn.innerHTML = defaultBtnHtml;
            checkRateChanged(userId);
        }
    } catch (err) {
        console.error(err);
        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.error('Network Error', 'Connection failed.');
        }
        btn.innerHTML = defaultBtnHtml;
        checkRateChanged(userId);
    }
}

// Bulk Apply Rates Handler
async function handleBulkRateSubmit(e) {
    e.preventDefault();
    const solarVal = parseFloat(document.getElementById('bulkSolarRate').value) || 0;
    const constVal = parseFloat(document.getElementById('bulkConstRate').value) || 0;

    if (solarVal <= 0 || constVal <= 0) {
        if (typeof AnaneAlert !== 'undefined') AnaneAlert.error('Invalid Rates', 'Please specify valid rates.');
        return;
    }

    const btn = document.getElementById('btnApplyBulk');
    const origHtml = btn.innerHTML;
    btn.innerHTML = `<span class="inline-block animate-spin mr-1">↻</span> Updating...`;
    btn.disabled = true;

    try {
        const staffIds = [
            <?php foreach ($staffList as $st): ?>
                <?php echo $st['id']; ?>,
            <?php endforeach; ?>
        ];

        let count = 0;
        for (const id of staffIds) {
            const formData = new FormData();
            formData.append('action', 'update_employee_rates');
            formData.append('user_id', id);
            formData.append('solar_daily_rate', solarVal);
            formData.append('construction_daily_rate', constVal);

            const resp = await fetch('api/manage_payroll.php', { method: 'POST', body: formData });
            const res = await resp.json();
            if (res.success) count++;
        }

        closeBulkRateModal();
        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.success('Bulk Update Complete', `Successfully updated rates for ${count} personnel.`);
        }
        setTimeout(() => window.location.reload(), 1000);
    } catch (err) {
        console.error(err);
    } finally {
        btn.innerHTML = origHtml;
        btn.disabled = false;
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>
