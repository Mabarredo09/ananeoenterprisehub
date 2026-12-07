<?php
// admin/utility_rates.php
// Utility Provider Retail Tariffs & Net-Metering Rate Manager
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once '../conn/conn.php';
global $conn;
require_once __DIR__ . '/api/solar_workflow_schema.php';
ensureSolarUtilityRatesSchema($conn);

$pageTitle = 'Utility Tariffs & Rates';
date_default_timezone_set('Asia/Manila');

// Fetch all utility rates
$ratesQuery = "SELECT * FROM solar_utility_rates ORDER BY is_default DESC, status ASC, provider_name ASC";
$res = $conn->query($ratesQuery);
$ratesList = [];
$totalProviders = 0;
$activeProviders = 0;
$totalRateSum = 0.0;
$exportRateSum = 0.0;
$defaultRateObj = null;

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $ratesList[] = $row;
        $totalProviders++;
        if ($row['status'] === 'Active') {
            $activeProviders++;
            $totalRateSum += (float)$row['total_rate_kwh'];
            $exportRateSum += (float)$row['export_rate_kwh'];
        }
        if ((int)$row['is_default'] === 1 && !$defaultRateObj) {
            $defaultRateObj = $row;
        }
    }
}

// Fallback if no default marked
if (!$defaultRateObj && !empty($ratesList)) {
    $defaultRateObj = $ratesList[0];
}

$avgTariff = $activeProviders > 0 ? ($totalRateSum / $activeProviders) : 0.0;
$avgExport = $activeProviders > 0 ? ($exportRateSum / $activeProviders) : 0.0;

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. UTILITY TARIFFS COMMAND HEADER              -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pb-1">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <a href="quotations.php" class="hover:text-slate-600 transition-colors">Proposals &amp; Sizing</a>
                <span class="text-slate-300">/</span>
                <span class="text-[#0091ea] font-bold uppercase tracking-wider text-[11px]">Utility Tariffs</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Utility Provider Tariffs</h1>
                <span class="px-2.5 py-1 rounded-xl bg-slate-900 text-white text-xs font-mono font-bold tracking-tight shadow-xs">
                    <?php echo $totalProviders; ?> Providers
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    Default: <?php echo htmlspecialchars($defaultRateObj['provider_name'] ?? 'NEECO II - Area 1'); ?> (₱<?php echo number_format((float)($defaultRateObj['total_rate_kwh'] ?? 14.81), 2); ?>/kWh)
                </span>
            </div>
            
            <p class="text-slate-500 text-xs sm:text-sm max-w-3xl font-normal leading-relaxed text-pretty">
                Configure retail electricity tariffs (₱/kWh), unbundled cost structures, and grid net-metering export credit rates powering all solar sizing formulas and proposal financial models.
            </p>
            
            <!-- Quick Reference Strip -->
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-amber-500 text-xs">⚡</span>
                    <span>Primary Benchmark: <strong class="text-slate-900 font-mono">₱<?php echo number_format((float)($defaultRateObj['total_rate_kwh'] ?? 14.81), 2); ?>/kWh</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-purple-500 text-xs">🔄</span>
                    <span>Net-Meter Multiplier: <strong class="text-slate-900 font-mono"><?php echo number_format((float)($defaultRateObj['export_credit_factor'] ?? 0.95) * 100, 0); ?>% Yield</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-semibold border border-slate-200/80">
                    <span class="text-sky-500 text-xs">🏛️</span>
                    <span>Regulatory Framework: <strong class="text-slate-900 font-mono">ERC Approved Rates</strong></span>
                </div>
            </div>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 sm:gap-3 shrink-0 w-full lg:w-auto">
            <a href="calculator.php" class="flex-1 sm:flex-initial h-10 px-3.5 sm:px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4 text-amber-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span>Sizing &amp; ROI</span>
            </a>
            
            <a href="quotations.php" class="flex-1 sm:flex-initial h-10 px-3.5 sm:px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4 text-purple-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Quotations</span>
            </a>

            <button type="button" onclick="exportRatesCsv()" class="flex-1 sm:flex-initial h-10 px-3.5 sm:px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4 text-slate-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export CSV</span>
            </button>

            <button type="button" onclick="openUtilityRateModal()" class="w-full sm:w-auto h-10 px-5 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap">
                <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>+ Add Utility Provider</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. SUMMARY METRICS BAROMETER                   -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5">
        
        <!-- Card 1: Primary Benchmark Tariff -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Primary Benchmark</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold text-xs shrink-0 border border-amber-100">
                        ★
                    </span>
                </div>
                <div class="text-base sm:text-xl font-black text-slate-900 truncate" id="kpiDefaultName">
                    <?php echo htmlspecialchars($defaultRateObj['provider_name'] ?? 'NEECO II - Area 1'); ?>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <span class="text-lg sm:text-2xl lg:text-3xl font-black font-mono text-emerald-600 tracking-tight" id="kpiDefaultRate">
                        ₱<?php echo number_format((float)($defaultRateObj['total_rate_kwh'] ?? 14.81), 2); ?>
                    </span>
                    <span class="text-[10px] sm:text-xs font-mono text-slate-400">/ kWh</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">System Standard</span>
                <span class="font-mono font-bold text-slate-800"><?php echo htmlspecialchars($defaultRateObj['provider_code'] ?? 'NEECO2-A1'); ?></span>
            </div>
        </div>

        <!-- Card 2: Coverage Portfolio -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Coverage Portfolio</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-blue-50 text-[#0091ea] flex items-center justify-center font-bold text-xs shrink-0 border border-blue-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-lg sm:text-2xl lg:text-3xl font-black font-mono text-slate-900 tracking-tight" id="kpiActiveCount">
                        <?php echo $activeProviders; ?>
                    </span>
                    <span class="text-xs font-bold text-slate-400 font-mono">/ <?php echo $totalProviders; ?> Total</span>
                </div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs text-slate-500 font-medium">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                    <span class="truncate">Active Philippine distribution utilities</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Territories</span>
                <span class="font-mono font-bold text-emerald-700">Luzon • Vis • Min</span>
            </div>
        </div>

        <!-- Card 3: Avg Retail Tariff -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Avg Retail Tariff</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs shrink-0 border border-emerald-100">
                        ₱
                    </span>
                </div>
                <div class="flex items-baseline gap-1">
                    <span class="text-lg sm:text-2xl lg:text-3xl font-black font-mono text-slate-900 tracking-tight" id="kpiAvgTariff">
                        ₱<?php echo number_format($avgTariff, 2); ?>
                    </span>
                    <span class="text-[10px] sm:text-xs font-mono text-slate-400">/ kWh</span>
                </div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs text-slate-500 font-medium">
                    <span class="truncate">Weighted portfolio mean</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Tariff Range</span>
                <span class="font-mono font-bold text-slate-800">₱12.00 – ₱14.90</span>
            </div>
        </div>

        <!-- Card 4: Avg Net-Metering Export Credit -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Avg Export Buyback</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-xs shrink-0 border border-purple-100">
                        🔄
                    </span>
                </div>
                <div class="flex items-baseline gap-1">
                    <span class="text-lg sm:text-2xl lg:text-3xl font-black font-mono text-purple-700 tracking-tight" id="kpiAvgExport">
                        ₱<?php echo number_format($avgExport, 2); ?>
                    </span>
                    <span class="text-[10px] sm:text-xs font-mono text-slate-400">/ kWh</span>
                </div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs text-purple-700 font-semibold">
                    <span class="w-1.5 h-1.5 rounded-full bg-purple-500 shrink-0"></span>
                    <span class="truncate">Avoided cost credit rate</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Export Factor</span>
                <span class="font-mono font-bold text-purple-700">~57% of Retail</span>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3. MAIN REGISTRY DECK (TABLE & CARDS)          -->
    <!-- ============================================== -->
    <div class="layer-surface rounded-2xl border border-slate-200/90 shadow-soft-sm overflow-hidden bg-white">
        
        <!-- Toolbar & Filter Strip -->
        <div class="p-4 sm:p-5 border-b border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white">
            <div class="flex items-center gap-2.5 flex-1">
                <div class="relative w-full sm:w-80">
                    <svg class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" id="rateSearchInput" oninput="applyRateFilter()" placeholder="Search utility provider, code, or area (/)..." class="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea] transition-all">
                </div>
                <div class="flex items-center p-1 bg-slate-100 rounded-xl border border-slate-200 text-xs shrink-0">
                    <button type="button" onclick="setRateFilterTab('all', this)" class="rate-filter-btn px-3 py-1.5 rounded-lg font-bold transition-all bg-white text-slate-900 shadow-2xs">All</button>
                    <button type="button" onclick="setRateFilterTab('active', this)" class="rate-filter-btn px-3 py-1.5 rounded-lg font-bold transition-all text-slate-500 hover:text-slate-900">Active</button>
                    <button type="button" onclick="setRateFilterTab('inactive', this)" class="rate-filter-btn px-3 py-1.5 rounded-lg font-bold transition-all text-slate-500 hover:text-slate-900">Inactive</button>
                </div>
            </div>

            <div class="text-[11px] font-mono text-slate-400 text-left sm:text-right shrink-0">
                All rates in <span class="text-slate-800 font-bold font-mono">PHP (₱) / kWh</span> • Auto-propagates across ERP
            </div>
        </div>

        <!-- Desktop High-Density Table View -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[10px] font-bold text-slate-400 uppercase tracking-wider font-mono">
                        <th class="py-3.5 px-4 sm:px-6 w-8 text-center">Default</th>
                        <th class="py-3.5 px-4 sm:px-6">Distribution Utility</th>
                        <th class="py-3.5 px-4 sm:px-6">Coverage Area</th>
                        <th class="py-3.5 px-4 sm:px-6 text-right">Retail Tariff</th>
                        <th class="py-3.5 px-4 sm:px-6">Unbundled Breakdown (₱/kWh)</th>
                        <th class="py-3.5 px-4 sm:px-6 text-right">Net-Meter Export</th>
                        <th class="py-3.5 px-4 sm:px-6 text-center">Status</th>
                        <th class="py-3.5 px-4 sm:px-6 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="ratesTableBody" class="divide-y divide-slate-100 bg-white">
                    <?php foreach ($ratesList as $rate): ?>
                        <?php 
                            $isDef = (int)$rate['is_default'] === 1;
                            $statusClass = $rate['status'] === 'Active' ? 'craft-badge-emerald' : 'craft-badge-neutral';
                            $searchString = strtolower($rate['provider_name'] . ' ' . $rate['provider_code'] . ' ' . ($rate['coverage_area'] ?? ''));
                        ?>
                        <tr class="rate-row hover:bg-slate-50/80 transition-colors group" 
                            id="rate-row-<?php echo $rate['id']; ?>"
                            data-id="<?php echo $rate['id']; ?>"
                            data-status="<?php echo strtolower($rate['status']); ?>"
                            data-search="<?php echo htmlspecialchars($searchString); ?>"
                            data-default="<?php echo $isDef ? '1' : '0'; ?>">
                            
                            <!-- Default Star Button -->
                            <td class="py-4 px-4 sm:px-6 text-center">
                                <button type="button" 
                                        onclick="setDefaultTariff(<?php echo $rate['id']; ?>, '<?php echo htmlspecialchars(addslashes($rate['provider_name'])); ?>')"
                                        title="<?php echo $isDef ? 'Primary default benchmark tariff' : 'Click to set as primary default benchmark'; ?>"
                                        class="w-7 h-7 rounded-xl inline-flex items-center justify-center transition-all <?php echo $isDef ? 'text-amber-500 bg-amber-50 hover:bg-amber-100 ring-1 ring-amber-300 shadow-2xs' : 'text-slate-300 hover:text-amber-400 hover:bg-slate-100'; ?>">
                                    <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                    </svg>
                                </button>
                            </td>

                            <!-- Provider Name & Code -->
                            <td class="py-4 px-4 sm:px-6">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-slate-900 group-hover:text-[#0091ea] transition-colors">
                                        <?php echo htmlspecialchars($rate['provider_name']); ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md text-[9px] font-mono font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        <?php echo htmlspecialchars($rate['provider_code']); ?>
                                    </span>
                                    <?php if ($isDef): ?>
                                        <span class="craft-badge-emerald text-[9px] font-mono font-bold tracking-wider uppercase">
                                            Default
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($rate['notes'])): ?>
                                    <span class="text-[10px] text-slate-400 line-clamp-1 mt-0.5"><?php echo htmlspecialchars($rate['notes']); ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- Coverage Area -->
                            <td class="py-4 px-4 sm:px-6 text-slate-600">
                                <span class="line-clamp-1 max-w-[220px]" title="<?php echo htmlspecialchars($rate['coverage_area'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($rate['coverage_area'] ?? 'Standard Luzon Grid'); ?>
                                </span>
                            </td>

                            <!-- Total Rate / kWh -->
                            <td class="py-4 px-4 sm:px-6 text-right">
                                <span class="text-sm font-black font-mono text-emerald-600 tabular-nums">
                                    ₱<?php echo number_format((float)$rate['total_rate_kwh'], 2); ?>
                                </span>
                                <span class="text-[10px] text-slate-400 font-mono block">/ kWh</span>
                            </td>

                            <!-- Breakdown Mini-Pills -->
                            <td class="py-4 px-4 sm:px-6">
                                <div class="flex items-center gap-1.5 font-mono text-[10px]">
                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200/80" title="Generation Charge: ₱<?php echo number_format((float)$rate['generation_rate'], 2); ?>">
                                        Gen: ₱<?php echo number_format((float)$rate['generation_rate'], 2); ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200/80" title="Distribution Charge: ₱<?php echo number_format((float)$rate['distribution_rate'], 2); ?>">
                                        Dist: ₱<?php echo number_format((float)$rate['distribution_rate'], 2); ?>
                                    </span>
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200" title="Trans: ₱<?php echo number_format((float)$rate['transmission_rate'], 2); ?> | Loss/Tax: ₱<?php echo number_format((float)($rate['system_loss_rate'] + $rate['other_charges_rate']), 2); ?>">
                                        Trans/Oth: ₱<?php echo number_format((float)($rate['transmission_rate'] + $rate['system_loss_rate'] + $rate['other_charges_rate']), 2); ?>
                                    </span>
                                </div>
                            </td>

                            <!-- Net Metering Export Rate -->
                            <td class="py-4 px-4 sm:px-6 text-right">
                                <span class="text-xs font-bold font-mono text-purple-700 tabular-nums">
                                    ₱<?php echo number_format((float)$rate['export_rate_kwh'], 2); ?>
                                </span>
                                <span class="text-[10px] text-slate-400 font-mono block">
                                    factor: <?php echo number_format((float)$rate['export_credit_factor'], 2); ?>
                                </span>
                            </td>

                            <!-- Status -->
                            <td class="py-4 px-4 sm:px-6 text-center">
                                <button type="button" 
                                        onclick="toggleRateStatus(<?php echo $rate['id']; ?>, '<?php echo htmlspecialchars(addslashes($rate['provider_name'])); ?>')"
                                        class="<?php echo $statusClass; ?> text-[10px] font-mono font-bold tracking-wider uppercase hover:opacity-80 transition-opacity">
                                    <?php echo htmlspecialchars($rate['status']); ?>
                                </button>
                            </td>

                            <!-- Actions -->
                            <td class="py-4 px-4 sm:px-6 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" 
                                            onclick="editUtilityRate(<?php echo htmlspecialchars(json_encode($rate)); ?>)"
                                            title="Edit Tariff"
                                            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-[#0091ea] text-slate-600 hover:text-white flex items-center justify-center transition-colors btn-press">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>
                                    <?php if (!$isDef): ?>
                                        <button type="button" 
                                                onclick="deleteUtilityRate(<?php echo $rate['id']; ?>, '<?php echo htmlspecialchars(addslashes($rate['provider_name'])); ?>')"
                                                title="Delete Tariff"
                                                class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-rose-500 text-slate-600 hover:text-white flex items-center justify-center transition-colors btn-press">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Tactile Card View -->
        <div id="ratesCardList" class="md:hidden divide-y divide-slate-100">
            <?php foreach ($ratesList as $rate): ?>
                <?php 
                    $isDef = (int)$rate['is_default'] === 1;
                    $searchString = strtolower($rate['provider_name'] . ' ' . $rate['provider_code'] . ' ' . ($rate['coverage_area'] ?? ''));
                ?>
                <div class="rate-card p-4 sm:p-5 space-y-3 bg-white" 
                     id="rate-card-<?php echo $rate['id']; ?>"
                     data-id="<?php echo $rate['id']; ?>"
                     data-status="<?php echo strtolower($rate['status']); ?>"
                     data-search="<?php echo htmlspecialchars($searchString); ?>"
                     data-default="<?php echo $isDef ? '1' : '0'; ?>">
                    
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <h4 class="font-bold text-sm text-slate-900"><?php echo htmlspecialchars($rate['provider_name']); ?></h4>
                                <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-bold bg-slate-100 text-slate-600">
                                    <?php echo htmlspecialchars($rate['provider_code']); ?>
                                </span>
                                <?php if ($isDef): ?>
                                    <span class="craft-badge-emerald text-[9px] font-mono font-bold uppercase">Default</span>
                                <?php endif; ?>
                            </div>
                            <span class="text-xs text-slate-500 block mt-0.5"><?php echo htmlspecialchars($rate['coverage_area'] ?? 'Standard Luzon Grid'); ?></span>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-base font-black font-mono text-emerald-600">
                                ₱<?php echo number_format((float)$rate['total_rate_kwh'], 2); ?>
                            </div>
                            <span class="text-[9px] font-mono text-slate-400">per kWh</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 p-2.5 bg-slate-50 rounded-xl text-xs font-mono">
                        <div>
                            <span class="text-[9px] text-slate-400 block uppercase">Net-Meter Export</span>
                            <span class="font-bold text-purple-700">₱<?php echo number_format((float)$rate['export_rate_kwh'], 2); ?>/kWh</span>
                        </div>
                        <div>
                            <span class="text-[9px] text-slate-400 block uppercase">Gen + Dist Share</span>
                            <span class="font-bold text-slate-700">₱<?php echo number_format((float)($rate['generation_rate'] + $rate['distribution_rate']), 2); ?>/kWh</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-1 border-t border-slate-100">
                        <button type="button" 
                                onclick="setDefaultTariff(<?php echo $rate['id']; ?>, '<?php echo htmlspecialchars(addslashes($rate['provider_name'])); ?>')"
                                class="text-xs font-bold text-amber-600 hover:text-amber-700 flex items-center gap-1 btn-press">
                            <span><?php echo $isDef ? '★ Primary Default' : '☆ Set as Default'; ?></span>
                        </button>
                        <div class="flex items-center gap-2">
                            <button type="button" 
                                    onclick="editUtilityRate(<?php echo htmlspecialchars(json_encode($rate)); ?>)"
                                    class="px-3 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold hover:bg-slate-200 transition-colors btn-press">
                                Edit
                            </button>
                            <?php if (!$isDef): ?>
                                <button type="button" 
                                        onclick="deleteUtilityRate(<?php echo $rate['id']; ?>, '<?php echo htmlspecialchars(addslashes($rate['provider_name'])); ?>')"
                                        class="px-3 py-1 rounded-lg bg-rose-50 text-rose-600 text-xs font-bold hover:bg-rose-100 transition-colors btn-press">
                                    Delete
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Empty Search State -->
        <div id="rateSearchEmptyState" class="hidden p-12 text-center text-slate-400">
            <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 border border-slate-200">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </div>
            <h4 class="font-bold text-slate-800 text-sm">No matching utility providers</h4>
            <p class="text-xs text-slate-400 mt-1">Try refining your search term or add a new distribution utility provider.</p>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 4. PHILIPPINE SOLAR ECONOMICS & TARIFF NOTES   -->
    <!-- ============================================== -->
    <div class="layer-surface p-5 sm:p-6 rounded-2xl border border-slate-200/90 shadow-soft-sm space-y-3.5 bg-white">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="text-base">⚡</span>
                <h3 class="text-xs font-black text-slate-900 uppercase tracking-wider">Philippine Solar Economics &amp; Net-Metering Tariff Notes</h3>
            </div>
            <span class="text-[10px] font-mono text-slate-400">ERC Resolution No. 06 (Series of 2019)</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs text-slate-600 leading-relaxed">
            <div class="p-4 bg-slate-50/90 rounded-xl border border-slate-200/80">
                <h4 class="font-bold text-slate-900 mb-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Daytime Offset Valuation
                </h4>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Solar energy self-consumed during peak daylight avoids full retail tariffs (Generation + Transmission + Distribution + Losses + Taxes = ₱14.81/kWh in NEECO II Area 1).
                </p>
            </div>
            <div class="p-4 bg-slate-50/90 rounded-xl border border-slate-200/80">
                <h4 class="font-bold text-slate-900 mb-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-purple-500"></span> Net-Metering Export Credit
                </h4>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Surplus PV energy exported back into the distribution grid is credited at the utility's blended generation cost (typically ₱7.50 – ₱8.50/kWh), deducting from the next bill.
                </p>
            </div>
            <div class="p-4 bg-slate-50/90 rounded-xl border border-slate-200/80">
                <h4 class="font-bold text-slate-900 mb-1 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-blue-500"></span> Proposal Dynamic Sizing
                </h4>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Editing any rate here instantly propagates into <a href="calculator.php" class="text-[#0091ea] font-bold hover:underline">calculator.php</a> and <a href="quotations.php" class="text-[#0091ea] font-bold hover:underline">quotations.php</a> without requiring manual code changes.
                </p>
            </div>
        </div>
    </div>

</div>

<!-- ============================================================== -->
<!-- 5. ADD / EDIT UTILITY PROVIDER MODAL                          -->
<!-- ============================================================== -->
<div id="rateModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs hidden items-center justify-center p-3 sm:p-4 overflow-y-auto">
    <div id="rateModalCard" class="bg-white w-full max-w-2xl rounded-3xl shadow-2xl border border-slate-200 overflow-hidden transform scale-95 transition-all duration-200 my-auto">
        
        <!-- Modal Header -->
        <div class="px-6 sm:px-8 py-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-slate-900 text-emerald-400 flex items-center justify-center font-bold text-sm shadow-2xs">
                    ⚡
                </span>
                <div>
                    <h3 id="rateModalTitle" class="text-sm sm:text-base font-black text-slate-900 tracking-tight">Add Utility Provider</h3>
                    <p class="text-[11px] text-slate-500">Configure retail electricity tariff &amp; net-metering buyback</p>
                </div>
            </div>
            <button type="button" onclick="closeUtilityRateModal()" class="w-8 h-8 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Form Body -->
        <form id="rateForm" onsubmit="saveUtilityRate(event)" class="p-6 sm:p-8 space-y-5">
            <input type="hidden" name="id" id="rateFormId" value="0">
            <input type="hidden" name="action" value="save">

            <!-- Primary Identification -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Provider Full Name <span class="text-red-500">*</span></label>
                    <input type="text" name="provider_name" id="rateFormName" required placeholder="e.g. NEECO II - Area 1" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-900 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Code / Acronym</label>
                    <input type="text" name="provider_code" id="rateFormCode" placeholder="e.g. NEECO2-A1" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-bold text-slate-900 uppercase outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                </div>
            </div>

            <!-- Coverage Area -->
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Coverage Territory &amp; Municipalities</label>
                <input type="text" name="coverage_area" id="rateFormArea" placeholder="e.g. Nueva Ecija (Gapan, San Isidro, Cabiao, San Antonio, Jaen)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
            </div>

            <!-- Total Retail Rate & Live Auto-Calculator Strip -->
            <div class="p-4 sm:p-5 bg-emerald-50/60 rounded-2xl border border-emerald-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <label class="block text-xs font-black text-emerald-950 uppercase tracking-wider">Total Retail Tariff (₱/kWh) <span class="text-red-500">*</span></label>
                        <span class="text-[10px] text-emerald-700">Official billing tariff used for solar bill savings</span>
                    </div>
                    <div class="text-right">
                        <span class="text-[9px] font-mono text-emerald-800 uppercase block">Breakdown Sum</span>
                        <span id="rateAutoSumLabel" class="text-xs font-black font-mono text-emerald-900">₱0.00 / kWh</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <div class="relative">
                            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-bold text-slate-400">₱</span>
                            <input type="number" step="0.0001" name="total_rate_kwh" id="rateFormTotal" required placeholder="14.8100" class="w-full pl-8 pr-3.5 py-2.5 bg-white border border-emerald-300 rounded-xl text-sm font-black font-mono text-emerald-800 outline-none focus:ring-2 focus:ring-emerald-500">
                        </div>
                    </div>
                    <div>
                        <button type="button" onclick="autoFillTotalFromBreakdown()" class="w-full h-full py-2.5 px-3 rounded-xl bg-white hover:bg-emerald-100/60 text-emerald-800 border border-emerald-200 text-xs font-bold transition-colors flex items-center justify-center gap-1.5 btn-press shadow-2xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span>Set to Breakdown Sum</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Unbundled Cost Components (5 Parts) -->
            <div class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider font-mono">Unbundled Tariff Breakdown (₱/kWh)</span>
                    <span class="text-[10px] text-slate-400">ERC Itemized Structure</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-1">Generation Charge</label>
                        <input type="number" step="0.0001" name="generation_rate" id="rateFormGen" value="7.8500" oninput="recalcBreakdownSum()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-800 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-1">Transmission Charge</label>
                        <input type="number" step="0.0001" name="transmission_rate" id="rateFormTrans" value="1.3200" oninput="recalcBreakdownSum()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-800 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-1">Distribution Charge</label>
                        <input type="number" step="0.0001" name="distribution_rate" id="rateFormDist" value="3.4400" oninput="recalcBreakdownSum()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-800 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-1">System Loss Charge</label>
                        <input type="number" step="0.0001" name="system_loss_rate" id="rateFormLoss" value="0.7800" oninput="recalcBreakdownSum()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-800 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 mb-1">Taxes &amp; Other Charges</label>
                        <input type="number" step="0.0001" name="other_charges_rate" id="rateFormOther" value="1.4200" oninput="recalcBreakdownSum()" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-800 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-purple-700 mb-1">Net-Meter Export Credit</label>
                        <input type="number" step="0.0001" name="export_rate_kwh" id="rateFormExport" value="8.4500" class="w-full px-3 py-2 bg-purple-50/50 border border-purple-200 rounded-xl font-mono font-bold text-purple-800 text-xs">
                    </div>
                </div>
            </div>

            <!-- Operational Flags: Default & Status -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 pt-2 border-t border-slate-100">
                <label class="flex items-center gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-slate-50 cursor-pointer transition-colors">
                    <input type="checkbox" name="is_default" id="rateFormDefault" value="1" class="w-4 h-4 rounded text-[#0091ea] focus:ring-0 cursor-pointer">
                    <div>
                        <span class="text-xs font-black text-slate-900 block leading-tight">Set as Default Benchmark</span>
                        <span class="text-[10px] text-slate-500">Auto-applies to new calculations</span>
                    </div>
                </label>

                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Status</label>
                    <select name="status" id="rateFormStatus" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none">
                        <option value="Active">Active (Available in dropdowns)</option>
                        <option value="Inactive">Inactive (Archived tariff)</option>
                    </select>
                </div>
            </div>

            <!-- Notes -->
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Tariff Notes &amp; Regulatory Citation</label>
                <textarea name="notes" id="rateFormNotes" rows="2" placeholder="e.g. Approved ERC Tariff Schedule, effective Q4 2026." class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 outline-none resize-none"></textarea>
            </div>

            <!-- Modal Action Buttons -->
            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-3">
                <button type="button" onclick="closeUtilityRateModal()" class="h-10 px-4 rounded-xl bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold border border-slate-200 transition-colors btn-press">
                    Cancel
                </button>
                <button type="submit" id="rateFormSubmitBtn" class="h-10 px-6 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-all shadow-xs flex items-center gap-2 btn-press">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Utility Tariff</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let activeFilter = 'all';

    // Real-time filter & search engine
    function setRateFilterTab(filter, btnEl) {
        activeFilter = filter;
        document.querySelectorAll('.rate-filter-btn').forEach(b => {
            b.classList.remove('bg-white', 'text-slate-900', 'shadow-2xs');
            b.classList.add('text-slate-500', 'hover:text-slate-900');
        });
        if (btnEl) {
            btnEl.classList.remove('text-slate-500', 'hover:text-slate-900');
            btnEl.classList.add('bg-white', 'text-slate-900', 'shadow-2xs');
        }
        applyRateFilter();
    }

    function applyRateFilter() {
        const query = (document.getElementById('rateSearchInput')?.value || '').toLowerCase().trim();
        const rows = document.querySelectorAll('#ratesTableBody .rate-row');
        const cards = document.querySelectorAll('#ratesCardList .rate-card');
        let visibleCount = 0;

        const matchFn = el => {
            const search = el.getAttribute('data-search') || '';
            const status = el.getAttribute('data-status') || '';
            const matchQ = !query || search.includes(query);
            let matchF = true;
            if (activeFilter === 'active') matchF = (status === 'active');
            if (activeFilter === 'inactive') matchF = (status === 'inactive');
            return matchQ && matchF;
        };

        rows.forEach(r => {
            if (matchFn(r)) {
                r.style.display = '';
                visibleCount++;
            } else {
                r.style.display = 'none';
            }
        });

        cards.forEach(c => {
            if (matchFn(c)) {
                c.style.display = '';
            } else {
                c.style.display = 'none';
            }
        });

        const empty = document.getElementById('rateSearchEmptyState');
        if (empty) {
            empty.classList.toggle('hidden', visibleCount > 0);
        }
    }

    // Modal Management
    function openUtilityRateModal() {
        document.getElementById('rateForm').reset();
        document.getElementById('rateFormId').value = '0';
        document.getElementById('rateModalTitle').textContent = 'Add Utility Provider';
        document.getElementById('rateFormDefault').checked = false;
        document.getElementById('rateFormStatus').value = 'Active';
        recalcBreakdownSum();

        const modal = document.getElementById('rateModal');
        const card = document.getElementById('rateModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            card.classList.remove('scale-95');
            card.classList.add('scale-100');
        }, 10);
    }

    function closeUtilityRateModal() {
        const modal = document.getElementById('rateModal');
        const card = document.getElementById('rateModalCard');
        card.classList.remove('scale-100');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    function editUtilityRate(rate) {
        document.getElementById('rateFormId').value = rate.id;
        document.getElementById('rateModalTitle').textContent = `Edit Tariff: ${rate.provider_name}`;
        document.getElementById('rateFormName').value = rate.provider_name || '';
        document.getElementById('rateFormCode').value = rate.provider_code || '';
        document.getElementById('rateFormArea').value = rate.coverage_area || '';
        document.getElementById('rateFormTotal').value = parseFloat(rate.total_rate_kwh).toFixed(4);
        document.getElementById('rateFormGen').value = parseFloat(rate.generation_rate || 0).toFixed(4);
        document.getElementById('rateFormTrans').value = parseFloat(rate.transmission_rate || 0).toFixed(4);
        document.getElementById('rateFormDist').value = parseFloat(rate.distribution_rate || 0).toFixed(4);
        document.getElementById('rateFormLoss').value = parseFloat(rate.system_loss_rate || 0).toFixed(4);
        document.getElementById('rateFormOther').value = parseFloat(rate.other_charges_rate || 0).toFixed(4);
        document.getElementById('rateFormExport').value = parseFloat(rate.export_rate_kwh || 0).toFixed(4);
        document.getElementById('rateFormDefault').checked = parseInt(rate.is_default) === 1;
        document.getElementById('rateFormStatus').value = rate.status || 'Active';
        document.getElementById('rateFormNotes').value = rate.notes || '';

        recalcBreakdownSum();

        const modal = document.getElementById('rateModal');
        const card = document.getElementById('rateModalCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            card.classList.remove('scale-95');
            card.classList.add('scale-100');
        }, 10);
    }

    function recalcBreakdownSum() {
        const gen = parseFloat(document.getElementById('rateFormGen')?.value) || 0;
        const trans = parseFloat(document.getElementById('rateFormTrans')?.value) || 0;
        const dist = parseFloat(document.getElementById('rateFormDist')?.value) || 0;
        const loss = parseFloat(document.getElementById('rateFormLoss')?.value) || 0;
        const other = parseFloat(document.getElementById('rateFormOther')?.value) || 0;
        const sum = gen + trans + dist + loss + other;
        
        const sumEl = document.getElementById('rateAutoSumLabel');
        if (sumEl) {
            sumEl.textContent = `₱${sum.toFixed(4)} / kWh`;
        }
        return sum;
    }

    function autoFillTotalFromBreakdown() {
        const sum = recalcBreakdownSum();
        const totalInput = document.getElementById('rateFormTotal');
        if (totalInput) {
            totalInput.value = sum.toFixed(4);
        }
        // Also estimate export rate if zero or empty
        const exportInput = document.getElementById('rateFormExport');
        if (exportInput && (!exportInput.value || parseFloat(exportInput.value) === 0)) {
            exportInput.value = (sum * 0.57).toFixed(4);
        }
    }

    // Save Utility Rate
    async function saveUtilityRate(e) {
        e.preventDefault();
        const form = document.getElementById('rateForm');
        const btn = document.getElementById('rateFormSubmitBtn');
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = 'Saving...';

        try {
            const formData = new FormData(form);
            const res = await fetch('api/manage_utility_rate.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                }
                setTimeout(() => location.reload(), 600);
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Error Saving Tariff', message: data.message });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message });
                }
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        } catch (err) {
            console.error(err);
            if (typeof Toast !== 'undefined') {
                Toast.fire({ icon: 'error', title: 'Network or server error.' });
            }
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }

    // Set Default Tariff
    async function setDefaultTariff(id, name) {
        try {
            const formData = new FormData();
            formData.append('action', 'set_default');
            formData.append('id', id);

            const res = await fetch('api/manage_utility_rate.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                }
                setTimeout(() => location.reload(), 600);
            } else {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message });
                }
            }
        } catch (err) {
            console.error(err);
        }
    }

    // Toggle Status
    async function toggleRateStatus(id, name) {
        try {
            const formData = new FormData();
            formData.append('action', 'toggle_status');
            formData.append('id', id);

            const res = await fetch('api/manage_utility_rate.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                }
                setTimeout(() => location.reload(), 600);
            } else {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message });
                }
            }
        } catch (err) {
            console.error(err);
        }
    }

    // Delete Utility Rate
    function deleteUtilityRate(id, name) {
        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.confirmDelete(`Tariff for ${name}`, 'Are you sure you want to remove this utility provider tariff? This cannot be undone.', () => {
                executeDeleteRate(id);
            });
        } else if (confirm(`Are you sure you want to delete ${name}?`)) {
            executeDeleteRate(id);
        }
    }

    async function executeDeleteRate(id) {
        try {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);

            const res = await fetch('api/manage_utility_rate.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                }
                const row = document.getElementById(`rate-row-${id}`);
                const card = document.getElementById(`rate-card-${id}`);
                if (row) row.remove();
                if (card) card.remove();
            } else {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message });
                }
            }
        } catch (err) {
            console.error(err);
        }
    }

    // Export CSV
    function exportRatesCsv() {
        const rows = Array.from(document.querySelectorAll('#ratesTableBody .rate-row'));
        if (rows.length === 0) return;

        let csv = "ID,Provider Name,Provider Code,Coverage Area,Total Tariff (PHP/kWh),Generation Rate,Transmission Rate,Distribution Rate,System Loss,Other Charges,Export Credit Rate,Is Default,Status\n";
        
        <?php foreach ($ratesList as $r): ?>
            csv += [
                <?php echo (int)$r['id']; ?>,
                <?php echo json_encode($r['provider_name']); ?>,
                <?php echo json_encode($r['provider_code']); ?>,
                <?php echo json_encode($r['coverage_area'] ?? ''); ?>,
                <?php echo (float)$r['total_rate_kwh']; ?>,
                <?php echo (float)$r['generation_rate']; ?>,
                <?php echo (float)$r['transmission_rate']; ?>,
                <?php echo (float)$r['distribution_rate']; ?>,
                <?php echo (float)$r['system_loss_rate']; ?>,
                <?php echo (float)$r['other_charges_rate']; ?>,
                <?php echo (float)$r['export_rate_kwh']; ?>,
                <?php echo (int)$r['is_default']; ?>,
                <?php echo json_encode($r['status']); ?>
            ].map(v => typeof v === 'string' ? `"${v.replace(/"/g, '""')}"` : v).join(',') + "\n";
        <?php endforeach; ?>

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.setAttribute("download", `ananeo_utility_tariffs_${new Date().toISOString().slice(0,10)}.csv`);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // Hotkey: press '/' to focus search
    document.addEventListener('keydown', (e) => {
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault();
            const s = document.getElementById('rateSearchInput');
            if (s) { s.focus(); s.select(); }
        } else if (e.key === 'Escape') {
            closeUtilityRateModal();
        }
    });
</script>

<?php require_once 'includes/footer.php'; ?>
