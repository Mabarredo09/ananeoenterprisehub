<?php
// admin/quotations.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
$pageTitle = 'Solar Quotations - Ananeo Hub';

// 1. Fetch Inventory items for BOM Selector, Hardware Dropdowns & Readiness Engine
$invRes = $conn->query("
    SELECT i.id, i.item_name, i.barcode, i.category, i.quantity, i.cost, i.unit_price, i.supplier_id, 
           s.name AS supplier_name, s.phone AS supplier_phone, s.email AS supplier_email, s.contact_person AS supplier_contact
    FROM inventory i 
    LEFT JOIN suppliers s ON i.supplier_id = s.id 
    ORDER BY i.item_name ASC
");
$inventoryItems = [];
$inventoryCatalog = [];
$panelInventory = [];
$inverterInventory = [];
$batteryInventory = [];

function inferBrandFromText($name, $supplier = '') {
    $text = strtolower($name . ' ' . $supplier);
    if (strpos($text, 'centrener') !== false) return 'Centrener';
    if (strpos($text, 'seraphim') !== false) return 'Seraphim';
    if (strpos($text, 'tw solar') !== false || strpos($text, 'tw ') !== false || strpos($text, 'tongwei') !== false) return 'TW Solar';
    if (strpos($text, 'jinko') !== false) return 'Jinko Solar';
    if (strpos($text, 'trina') !== false) return 'Trina Solar';
    if (strpos($text, 'longi') !== false) return 'LONGi';
    if (strpos($text, 'canadian') !== false) return 'Canadian Solar';
    if (strpos($text, 'ja solar') !== false) return 'JA Solar';
    if (strpos($text, 'growatt') !== false) return 'Growatt';
    if (strpos($text, 'deye') !== false) return 'Deye';
    if (strpos($text, 'huawei') !== false) return 'Huawei';
    if (strpos($text, 'sungrow') !== false) return 'Sungrow';
    if (strpos($text, 'solis') !== false) return 'Solis';
    if (strpos($text, 'goodwe') !== false) return 'GoodWe';
    if (strpos($text, 'sma') !== false) return 'SMA';
    if (strpos($text, 'pylontech') !== false) return 'Pylontech';
    if (strpos($text, 'dyness') !== false) return 'Dyness';
    if (strpos($text, 'felicity') !== false) return 'Felicity Solar';
    return '';
}

if ($invRes) {
    while ($it = $invRes->fetch_assoc()) {
        $inventoryItems[] = $it;
        $inventoryCatalog[$it['id']] = $it;
        $cat = strtolower(trim($it['category'] ?? ''));
        $name = strtolower(trim($it['item_name'] ?? ''));
        
        if (strpos($cat, 'panel') !== false || strpos($name, 'panel') !== false || (strpos($cat, 'solar') !== false && strpos($name, 'inverter') === false && strpos($name, 'batter') === false)) {
            $panelInventory[] = $it;
        }
        if (strpos($cat, 'inverter') !== false || strpos($name, 'inverter') !== false) {
            $inverterInventory[] = $it;
        }
        if (strpos($cat, 'batter') !== false || strpos($name, 'batter') !== false || strpos($name, 'lifepo4') !== false) {
            $batteryInventory[] = $it;
        }
    }
}

// 2. Fetch Technicians & Engineers for Crew Assignment
$crewUsersRes = $conn->query("
    SELECT id, username, first_name, last_name, position, role 
    FROM users 
    ORDER BY first_name ASC
");
$crewUsers = [];
if ($crewUsersRes) {
    while ($u = $crewUsersRes->fetch_assoc()) {
        $crewUsers[] = $u;
    }
}

// 3. Fetch Client Directory Catalog for Proposal Autofill
$clientsCatalog = [];
$clRes = $conn->query("SELECT id, client_code, client_name, client_type, contact_person, client_phone, client_email, site_address, city, province, postal_code, utility_provider, utility_rate, monthly_electric_bill, notes FROM solar_clients ORDER BY client_name ASC");
if ($clRes) {
    while ($clRow = $clRes->fetch_assoc()) {
        $clientsCatalog[] = $clRow;
    }
}

// 4. Fetch all Quotations and evaluate live Material Readiness
$quotesRes = $conn->query("SELECT * FROM solar_quotations ORDER BY created_at DESC");
$quotesList = [];
$totalPipelineValue = 0.0;
$totalDownpayments = 0.0;
$acceptedCount = 0;
$convertedCount = 0;
$stockReadyCount = 0;
$stockDeficitCount = 0;
$stockLowBufferCount = 0;
$stockSufficientCount = 0;

if ($quotesRes) {
    while ($q = $quotesRes->fetch_assoc()) {
        $cAmount = (float)$q['contract_amount'];
        $dpAmount = (float)$q['downpayment_amount'];
        $totalPipelineValue += $cAmount;
        $totalDownpayments += $dpAmount;
        $isConv = (int)($q['is_converted'] ?? 0) === 1;
        if ($q['status'] === 'Accepted' || (int)$q['current_stage'] >= 5) $acceptedCount++;
        if ($isConv) $convertedCount++;

        // Live Material Readiness Assessment
        $readiness = calculateQuotationReadiness($q, $inventoryCatalog, $conn);
        $q['readiness'] = $readiness;

        if (!$isConv) {
            $ovStatus = $readiness['overall_status'] ?? ($readiness['is_ready'] ? 'SUFFICIENT' : 'DEFICIT');
            if ($ovStatus === 'DEFICIT') {
                $stockDeficitCount++;
            } elseif ($ovStatus === 'LOW_BUFFER') {
                $stockLowBufferCount++;
                $stockReadyCount++;
            } else {
                $stockSufficientCount++;
                $stockReadyCount++;
            }
        }

        $quotesList[] = $q;
    }
}
$totalQuotesCount = count($quotesList);

// Fetch Active Utility Provider Tariffs
$utilityRatesList = [];
$uRatesRes = $conn->query("SELECT * FROM solar_utility_rates WHERE status = 'Active' ORDER BY is_default DESC, provider_name ASC");
if ($uRatesRes) {
    while ($ur = $uRatesRes->fetch_assoc()) {
        $utilityRatesList[] = $ur;
    }
}

require_once 'includes/header.php';
?>

<style>
/* Remove default browser spinner arrows from number inputs */
.no-spinner::-webkit-outer-spin-button,
.no-spinner::-webkit-inner-spin-button,
input[type="number"].no-spinner::-webkit-outer-spin-button,
input[type="number"].no-spinner::-webkit-inner-spin-button,
#qFormMonthlyBill::-webkit-outer-spin-button,
#qFormMonthlyBill::-webkit-inner-spin-button,
#gridCalcInput::-webkit-outer-spin-button,
#gridCalcInput::-webkit-inner-spin-button {
    -webkit-appearance: none !important;
    margin: 0 !important;
}
.no-spinner,
input[type="number"].no-spinner,
#qFormMonthlyBill,
#gridCalcInput {
    -moz-appearance: textfield !important;
    appearance: textfield !important;
}
</style>

<div class="space-y-6">
    <!-- ============================================== -->
    <!-- 1. QUOTATIONS COMMAND HEADER                   -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pb-1">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-500">Sales &amp; CRM</span>
                <span class="text-slate-300">/</span>
                <span class="text-slate-900 font-bold">Solar Quotations</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Solar Quotations</h1>
                <span id="statHeaderProposalsCount" class="px-3 py-1 rounded-xl bg-slate-100 text-slate-700 text-xs font-mono font-bold border border-slate-200/80 tabular-nums">
                    <?php echo $totalQuotesCount; ?> proposals
                </span>
            </div>
            
            <p class="text-slate-500 text-xs sm:text-sm max-w-2xl font-normal leading-relaxed text-pretty">
                Configure solar proposals, engineering specifications, hardware bill of materials, and convert accepted quotes into active projects.
            </p>
            
            <!-- Reference Rates & Inventory Strip -->
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 text-slate-700 text-xs font-medium border border-slate-200/80">
                    <span class="text-amber-500 font-bold">⚡</span>
                    <span>Standard Tariff: <strong class="text-slate-900 font-mono">₱12.00/kWh</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 text-slate-700 text-xs font-medium border border-slate-200/80">
                    <span class="text-amber-500 font-bold">☀️</span>
                    <span>Daily Irradiance: <strong class="text-slate-900 font-mono">4.0 PSH</strong></span>
                </div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 text-slate-700 text-xs font-medium border border-slate-200/80">
                    <span class="text-sky-500 font-bold">📦</span>
                    <span>Hardware Catalog: <strong class="text-slate-900 font-mono"><?php echo count($inventoryItems); ?> Items</strong></span>
                </div>
            </div>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 sm:gap-3 shrink-0 w-full lg:w-auto">
            <a href="clients.php" class="flex-1 sm:flex-initial h-10 px-3.5 sm:px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4 text-sky-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span>Clients</span>
            </a>

            <a href="projects.php" class="flex-1 sm:flex-initial h-10 px-3.5 sm:px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap">
                <svg class="w-4 h-4 text-slate-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                <span>Projects</span>
                <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-mono font-bold"><?php echo $convertedCount; ?></span>
            </a>

            <a href="stock_analytics.php?tab=quotations" class="flex-1 sm:flex-initial h-10 px-3.5 sm:px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap" title="View Material Demand & Shortfall Analysis on Stock Analytics">
                <svg class="w-4 h-4 text-rose-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                <span>Stock Analytics</span>
                <?php if ($stockDeficitCount > 0): ?>
                    <span class="px-1.5 py-0.5 rounded-md bg-rose-50 text-rose-700 text-[10px] font-mono font-bold border border-rose-200 animate-pulse"><?php echo $stockDeficitCount; ?> Deficit</span>
                <?php elseif ($stockLowBufferCount > 0): ?>
                    <span class="px-1.5 py-0.5 rounded-md bg-amber-50 text-amber-700 text-[10px] font-mono font-bold border border-amber-200"><?php echo $stockLowBufferCount; ?> Low Buffer</span>
                <?php else: ?>
                    <span class="px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[10px] font-mono font-bold border border-emerald-200">Sufficient</span>
                <?php endif; ?>
            </a>

            <button onclick="openCreateQuoteModal()" class="w-full sm:w-auto h-10 px-6 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.5rem !important; padding-right: 1.75rem !important;">
                <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ Create Quotation</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. SUMMARY METRICS                             -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-5">
        <!-- Card 1: Total Pipeline Value -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Pipeline Value</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center font-bold text-xs shrink-0 border border-slate-200/60">
                        ₱
                    </span>
                </div>
                <div id="statPipelineValue" class="text-lg sm:text-2xl lg:text-3xl font-black text-slate-900 tabular-nums font-mono tracking-tight">₱<?php echo number_format($totalPipelineValue, 2); ?></div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs text-slate-500 font-medium">
                    <span id="statQuotesCount" class="truncate"><?php echo $totalQuotesCount; ?> proposals</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Avg. Size</span>
                <span class="font-mono font-bold text-slate-800">
                    ₱<?php echo $totalQuotesCount > 0 ? number_format($totalPipelineValue / $totalQuotesCount, 0) : '0'; ?>
                </span>
            </div>
        </div>

        <!-- Card 2: Secured Downpayments -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Downpayments</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs shrink-0 border border-emerald-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </span>
                </div>
                <div id="statDownpayments" class="text-lg sm:text-2xl lg:text-3xl font-black text-slate-900 tabular-nums font-mono tracking-tight">₱<?php echo number_format($totalDownpayments, 2); ?></div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs text-emerald-700 font-semibold">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                    <span class="truncate">Secured DP</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Deposit Ratio</span>
                <span class="font-mono font-bold text-emerald-700">
                    <?php echo $totalPipelineValue > 0 ? round(($totalDownpayments / $totalPipelineValue) * 100, 1) : 0; ?>%
                </span>
            </div>
        </div>

        <!-- Card 3: Accepted Proposals -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Accepted</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center font-bold text-xs shrink-0 border border-sky-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <span id="statAcceptedCount" class="text-lg sm:text-2xl lg:text-3xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($acceptedCount); ?></span>
                    <span class="text-[10px] sm:text-xs text-slate-400 font-medium">signed</span>
                </div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs text-slate-500 font-medium">
                    <span class="truncate">Approved deals</span>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Acceptance</span>
                <span class="font-mono font-bold text-sky-700">
                    <?php echo $totalQuotesCount > 0 ? round(($acceptedCount / $totalQuotesCount) * 100) : 0; ?>%
                </span>
            </div>
        </div>

        <!-- Card 4: Material Stock Readiness -->
        <div class="layer-surface rounded-2xl p-3.5 sm:p-6 border border-slate-200/90 shadow-soft-sm flex flex-col justify-between hover:border-slate-300 transition-colors bg-white">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2 sm:mb-3">
                    <span class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider font-mono truncate">Material Readiness</span>
                    <span class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xs shrink-0 border border-emerald-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <span class="text-lg sm:text-2xl lg:text-3xl font-black text-slate-900 tabular-nums font-mono tracking-tight"><?php echo number_format($stockReadyCount); ?></span>
                    <span class="text-[10px] sm:text-xs text-emerald-700 font-bold font-mono">100% Ready</span>
                </div>
                <div class="flex items-center gap-1.5 mt-1 sm:mt-1.5 text-[11px] sm:text-xs font-semibold">
                    <?php if ($stockDeficitCount > 0): ?>
                        <span class="text-rose-600 flex items-center gap-1 font-bold">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                            <span><?php echo $stockDeficitCount; ?> quote(s) have deficit</span>
                        </span>
                    <?php else: ?>
                        <span class="text-emerald-700 flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            <span>All pending proposals stocked</span>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] sm:text-xs">
                <span class="text-slate-400 font-medium">Converted</span>
                <span class="font-mono font-bold text-slate-700">
                    <?php echo $convertedCount; ?> projects
                </span>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2.5 STANDARD SOLAR PACKAGES SHOWCASE           -->
    <!-- Grid-Tied & Hybrid Battery Packages            -->
    <!-- ============================================== -->
    <div class="layer-surface overflow-hidden border border-slate-200/90 shadow-soft-sm rounded-2xl bg-white">
        <!-- Deck Header Strip -->
        <div class="p-4 sm:p-6 border-b border-slate-800 bg-slate-900 text-white flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-slate-800 text-slate-300 text-[10px] font-bold uppercase tracking-wider border border-slate-700">
                        Official Specification
                    </span>
                    <span class="text-xs text-slate-400 font-bold tracking-wider uppercase font-mono">ananeo.com.ph</span>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-base sm:text-xl font-bold text-white tracking-tight">Standard Solar Packages</h2>
                    <span id="deckActiveBadge" class="px-2.5 py-0.5 rounded-lg bg-white/10 text-slate-200 text-xs font-mono font-bold">Grid-Tied (No Battery)</span>
                </div>
                <p class="text-[11px] sm:text-xs text-slate-400 max-w-2xl leading-relaxed">
                    Turnkey pre-engineered PV systems calibrated with local Philippine tariffs, standard irradiance, and Tier-1 hardware.
                </p>
            </div>

            <!-- Header Badges, Tabs & Deck Toggle -->
            <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2 w-full md:w-auto">
                <!-- Dual Mode Tab Switcher -->
                <div class="inline-flex items-center bg-slate-800/90 p-1 rounded-xl border border-slate-700/80 w-full sm:w-auto justify-center">
                    <button type="button" onclick="switchShowcaseDeckTab('gridtied')" id="deckTabBtnGridTied" class="flex-1 sm:flex-initial px-3 sm:px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs text-center">
                        Grid-Tied
                    </button>
                    <button type="button" onclick="switchShowcaseDeckTab('hybrid')" id="deckTabBtnHybrid" class="flex-1 sm:flex-initial px-3 sm:px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-400 hover:text-white text-center">
                        Hybrid Battery
                    </button>
                </div>
                <div class="flex items-center gap-2 ml-auto sm:ml-0">
                    <a href="calculator.php" class="h-8 sm:h-9 px-3 sm:px-3.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white text-xs font-bold transition-all border border-slate-700 btn-press inline-flex items-center gap-1.5" title="Open Full Standalone Calculator">
                        <span>Calculator</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </a>
                    <button type="button" onclick="toggleHybridPackagesDeck()" id="toggleHybridPackagesBtn" class="h-8 sm:h-9 px-3 sm:px-3.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white text-xs font-bold transition-all border border-slate-700 btn-press inline-flex items-center gap-1.5">
                        <span id="toggleHybridPackagesText">Collapse</span>
                        <svg id="toggleHybridPackagesIcon" class="w-3.5 h-3.5 transform transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- 1. Grid-Tied Packages Cards Grid (Default Active) -->
        <div id="deckGridTiedContainer" class="p-3.5 sm:p-5 transition-all duration-300">
            <div class="mb-3 sm:mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs bg-slate-50 border border-slate-200/90 p-3 sm:px-4 rounded-xl text-slate-700 font-medium font-mono">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                    <span class="text-[11px] sm:text-xs">Standard: <strong>4.6 PSH</strong> &bull; <strong>80% PR</strong> &bull; <strong>₱14.81/kWh NEECO</strong></span>
                </div>
                <div class="flex items-center justify-between sm:justify-end gap-3 text-[11px] sm:text-xs">
                    <span class="font-bold text-slate-900">Payback: 1.8 – 1.9 Years</span>
                    <span class="text-[10px] text-slate-400 font-mono sm:hidden flex items-center gap-1 font-bold">Swipe &rarr;</span>
                </div>
            </div>
            
            <div class="flex overflow-x-auto snap-x snap-mandatory pb-3 gap-3 custom-scrollbar sm:grid sm:grid-cols-2 md:grid-cols-3 2xl:grid-cols-6 sm:gap-3.5 sm:overflow-visible sm:pb-0">
                <!-- 1.5kW Grid-Tied -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Compact Residential
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">1.5KW GRID</span>
                            <span class="text-xs font-mono font-bold text-emerald-400 tabular-nums shrink-0">1.5 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱54,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱27,000</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">2-3 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>🪙</span>
                                    <span>Daily:</span>
                                </span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">4–7 kWh/d</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-emerald-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>💰</span>
                                    <span>Savings:</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono whitespace-nowrap tabular-nums shrink-0">₱2,363 / mo</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-slate-100/90 border border-slate-200/70 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-600 font-semibold truncate flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>Payback:</span>
                                </span>
                                <span class="font-bold text-slate-900 font-mono whitespace-nowrap tabular-nums shrink-0">1.9 Years</span>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-1 pt-2 leading-snug">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Seraphim 620Wp Panels</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Growatt MIN 2500 TL-X</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Mounting &amp; AC/DC Box</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('grid_1.5kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 1.5kW Package</span>
                        </button>
                    </div>
                </div>

                <!-- 3kW Grid-Tied -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Standard Residential
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">3KW GRID</span>
                            <span class="text-xs font-mono font-bold text-emerald-400 tabular-nums shrink-0">3.0 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱107,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱53,500</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">5 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>🪙</span>
                                    <span>Daily:</span>
                                </span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">9–14 kWh/d</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-emerald-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>💰</span>
                                    <span>Savings:</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono whitespace-nowrap tabular-nums shrink-0">₱4,725 / mo</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-slate-100/90 border border-slate-200/70 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-600 font-semibold truncate flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>Payback:</span>
                                </span>
                                <span class="font-bold text-slate-900 font-mono whitespace-nowrap tabular-nums shrink-0">1.9 Years</span>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-1 pt-2 leading-snug">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">5x Seraphim 620Wp Panels</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Growatt MIN 3000 TL-X</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Mounting &amp; AC/DC Box</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('grid_3kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 3kW Package</span>
                        </button>
                    </div>
                </div>

                <!-- 5kW Grid-Tied (Popular) -->
                <div class="layer-surface rounded-2xl border-2 border-slate-900 shadow-md overflow-hidden flex flex-col justify-between hover:shadow-lg transition-all group bg-white h-full relative w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-900 text-emerald-400 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center gap-1.5 font-mono">
                        <span>★</span>
                        <span>MOST POPULAR SIZING</span>
                        <span>★</span>
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/20 text-white text-[10px] font-mono font-bold tracking-tight border border-white/20 shrink-0">5KW GRID</span>
                            <span class="text-xs font-mono font-bold text-emerald-400 tabular-nums shrink-0">4.96 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱176,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-300 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-white font-bold">₱88,000</strong></span>
                            <span class="text-slate-300 text-[10.5px] whitespace-nowrap shrink-0">8 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>🪙</span>
                                    <span>Daily:</span>
                                </span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">15–24 kWh/d</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-emerald-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>💰</span>
                                    <span>Savings:</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono whitespace-nowrap tabular-nums shrink-0">₱7,875 / mo</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-slate-100/90 border border-slate-200/70 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-600 font-semibold truncate flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>Payback:</span>
                                </span>
                                <span class="font-bold text-slate-900 font-mono whitespace-nowrap tabular-nums shrink-0">1.9 Years</span>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-1 pt-2 leading-snug">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">8x Seraphim 620Wp Panels</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Growatt MIN 5000 TL-X</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Net-Metering Limiter</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('grid_5kw')" class="w-full h-9 px-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition-all shadow-xs hover:shadow-md flex items-center justify-center gap-1.5 btn-press mt-3 whitespace-nowrap">
                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 5kW Package</span>
                        </button>
                    </div>
                </div>

                <!-- 6kW Grid-Tied -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Heavy Residential
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">6KW GRID</span>
                            <span class="text-xs font-mono font-bold text-emerald-400 tabular-nums shrink-0">6.2 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱210,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱105,000</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">10 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>🪙</span>
                                    <span>Daily:</span>
                                </span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">18–29 kWh/d</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-emerald-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>💰</span>
                                    <span>Savings:</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono whitespace-nowrap tabular-nums shrink-0">₱9,450 / mo</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-slate-100/90 border border-slate-200/70 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-600 font-semibold truncate flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>Payback:</span>
                                </span>
                                <span class="font-bold text-slate-900 font-mono whitespace-nowrap tabular-nums shrink-0">1.8 Years</span>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-1 pt-2 leading-snug">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">10x Seraphim 620Wp Panels</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Growatt MIN 6000 TL-X</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Net-Metering Limiter</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('grid_6kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 6kW Package</span>
                        </button>
                    </div>
                </div>

                <!-- 10kW Grid-Tied -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Commercial / Estate
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">10KW GRID</span>
                            <span class="text-xs font-mono font-bold text-emerald-400 tabular-nums shrink-0">10.0 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱344,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱172,000</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">16 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>🪙</span>
                                    <span>Daily:</span>
                                </span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">30–48 kWh/d</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-emerald-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>💰</span>
                                    <span>Savings:</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono whitespace-nowrap tabular-nums shrink-0">₱15,750 / mo</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-slate-100/90 border border-slate-200/70 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-600 font-semibold truncate flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>Payback:</span>
                                </span>
                                <span class="font-bold text-slate-900 font-mono whitespace-nowrap tabular-nums shrink-0">1.8 Years</span>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-1 pt-2 leading-snug">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">16x Seraphim 620Wp Panels</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Growatt MAC 10KTL3-X</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Commercial 3-Phase</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('grid_10kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 10kW Package</span>
                        </button>
                    </div>
                </div>

                <!-- 15kW Grid-Tied -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Industrial / Commercial
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">15KW GRID</span>
                            <span class="text-xs font-mono font-bold text-emerald-400 tabular-nums shrink-0">15.0 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱503,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱251,500</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">24 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-1.5">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>🪙</span>
                                    <span>Daily:</span>
                                </span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">45–72 kWh/d</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/60 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-emerald-900 font-semibold truncate flex items-center gap-1.5">
                                    <span>💰</span>
                                    <span>Savings:</span>
                                </span>
                                <span class="font-bold text-emerald-950 font-mono whitespace-nowrap tabular-nums shrink-0">₱23,625 / mo</span>
                            </div>
                            <div class="px-2.5 py-1.5 rounded-lg bg-slate-100/90 border border-slate-200/70 flex items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-600 font-semibold truncate flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>Payback:</span>
                                </span>
                                <span class="font-bold text-slate-900 font-mono whitespace-nowrap tabular-nums shrink-0">1.8 Years</span>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-1 pt-2 leading-snug">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">24x Seraphim 620Wp Panels</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Growatt MID 15KTL3-X</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">Commercial 3-Phase</span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('grid_15kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 15kW Package</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Hybrid Packages Cards Grid (Toggled via Switcher) -->
        <div id="deckHybridContainer" class="hidden p-3.5 sm:p-5 transition-all duration-300">
            <div class="mb-3 sm:mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs bg-slate-50 border border-slate-200/90 p-3 sm:px-4 rounded-xl text-slate-700 font-medium font-mono">
                <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                    <span class="text-[11px] sm:text-xs">Hybrid Turnkey: <strong>Growatt Inverters</strong> &bull; <strong>Centrener LiFePO4</strong> &bull; <strong>Backup EPS</strong></span>
                </div>
                <div class="flex items-center justify-between sm:justify-end gap-3 text-[11px] sm:text-xs">
                    <span class="font-bold text-slate-900">24/7 Off-Grid Resilience</span>
                    <span class="text-[10px] text-slate-400 font-mono sm:hidden flex items-center gap-1 font-bold">Swipe &rarr;</span>
                </div>
            </div>

            <div class="flex overflow-x-auto snap-x snap-mandatory pb-3 gap-3 custom-scrollbar sm:grid sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5 sm:gap-3.5 sm:overflow-visible sm:pb-0">
                <!-- Package 1: 3KW HYBRID -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Starter Residential
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">3KW HYBRID</span>
                            <span class="text-xs font-mono font-bold text-amber-400 tabular-nums shrink-0">3.3 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱165,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱82,500</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">5 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-2">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate">Daily Harvest</span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">8–13 kWh/d</span>
                            </div>
                            <div class="space-y-1.5 text-[11px] text-slate-700 leading-snug pt-0.5">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">5 pcs Panels (3.3 kWp)</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">3kW Growatt Inverter</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">25.6V 200Ah Battery</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-slate-100">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Recommended For:</span>
                                <p class="text-[11px] font-medium text-slate-700 leading-tight mt-0.5">Small homes &bull; 1 bedroom unit</p>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('3kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 3kW</span>
                        </button>
                    </div>
                </div>

                <!-- Package 2: 6KW HYBRID (Popular) -->
                <div class="layer-surface rounded-2xl border-2 border-slate-900 shadow-md overflow-hidden flex flex-col justify-between hover:shadow-lg transition-all group bg-white h-full relative w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-900 text-emerald-400 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center gap-1.5 font-mono">
                        <span>★</span>
                        <span>MOST POPULAR HYBRID</span>
                        <span>★</span>
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/20 text-white text-[10px] font-mono font-bold tracking-tight border border-white/20 shrink-0">6KW HYBRID</span>
                            <span class="text-xs font-mono font-bold text-amber-400 tabular-nums shrink-0">6.2 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱295,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-300 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-white font-bold">₱147,500</strong></span>
                            <span class="text-slate-300 text-[10.5px] whitespace-nowrap shrink-0">9 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-2">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate">Daily Harvest</span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">15–25 kWh/d</span>
                            </div>
                            <div class="space-y-1.5 text-[11px] text-slate-700 leading-snug pt-0.5">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">9 pcs Panels (6.2 kWp)</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">6kW Growatt Inverter</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">51.2V 300Ah Battery</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-slate-100">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Recommended For:</span>
                                <p class="text-[11px] font-medium text-slate-700 leading-tight mt-0.5">Medium homes &bull; Multiple appliances</p>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('6kw')" class="w-full h-9 px-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition-all shadow-xs hover:shadow-md flex items-center justify-center gap-1.5 btn-press mt-3 whitespace-nowrap">
                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 6kW</span>
                        </button>
                    </div>
                </div>

                <!-- Package 3: 8KW HYBRID -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Executive Home / Office
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">8KW HYBRID</span>
                            <span class="text-xs font-mono font-bold text-amber-400 tabular-nums shrink-0">8.06 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱360,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱180,000</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">13 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-2">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate">Daily Harvest</span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">21–35 kWh/d</span>
                            </div>
                            <div class="space-y-1.5 text-[11px] text-slate-700 leading-snug pt-0.5">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">13 pcs Panels (8.06 kWp)</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">8kW Growatt Inverter</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">51.2V 300Ah Battery</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-slate-100">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Recommended For:</span>
                                <p class="text-[11px] font-medium text-slate-700 leading-tight mt-0.5">Large homes &bull; Office + residential</p>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('8kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 8kW</span>
                        </button>
                    </div>
                </div>

                <!-- Package 4: 12KW HYBRID -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Commercial &amp; High Load
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">12KW HYBRID</span>
                            <span class="text-xs font-mono font-bold text-amber-400 tabular-nums shrink-0">12.4 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱585,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱292,500</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">18 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-2">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate">Daily Harvest</span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">30–50 kWh/d</span>
                            </div>
                            <div class="space-y-1.5 text-[11px] text-slate-700 leading-snug pt-0.5">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">18 pcs Panels (12.4 kWp)</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">12kW Growatt Inverter</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">2x 51.2V 324Ah Battery</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-slate-100">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Recommended For:</span>
                                <p class="text-[11px] font-medium text-slate-700 leading-tight mt-0.5">Commercial &bull; Apartment units</p>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('12kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 12kW</span>
                        </button>
                    </div>
                </div>

                <!-- Package 5: 18KW HYBRID -->
                <div class="layer-surface rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col justify-between hover:shadow-md hover:border-slate-300 transition-all group bg-white h-full w-[82vw] max-w-[290px] shrink-0 snap-center sm:w-auto sm:max-w-none">
                    <div class="h-7 bg-slate-50 border-b border-slate-200/80 text-slate-600 font-bold text-[10px] uppercase tracking-wider px-2 flex items-center justify-center font-mono">
                        Industrial &amp; Warehouse
                    </div>
                    <div class="p-3 sm:p-3.5 bg-slate-900 text-white relative border-b border-slate-800 flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-white/10 text-white text-[10px] font-mono font-bold tracking-tight border border-white/10 shrink-0">18KW HYBRID</span>
                            <span class="text-xs font-mono font-bold text-amber-400 tabular-nums shrink-0">18.6 kWp</span>
                        </div>
                        <div class="text-xl sm:text-2xl font-black font-mono tracking-tight text-white tabular-nums my-0.5">₱895,000</div>
                        <div class="flex items-center justify-between text-[11px] font-mono mt-1 pt-1.5 border-t border-slate-800 text-slate-400 gap-1">
                            <span class="tabular-nums whitespace-nowrap">50% DP: <strong class="text-slate-200 font-bold">₱447,500</strong></span>
                            <span class="text-slate-400 text-[10.5px] whitespace-nowrap shrink-0">30 Panels</span>
                        </div>
                    </div>
                    <div class="p-3 sm:p-3.5 space-y-3 text-xs flex-1 flex flex-col justify-between">
                        <div class="space-y-2">
                            <div class="px-2.5 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200/60 flex items-center justify-between gap-1 text-[11px]">
                                <span class="text-amber-900 font-semibold truncate">Daily Harvest</span>
                                <span class="font-bold text-amber-950 font-mono whitespace-nowrap tabular-nums shrink-0">45–74 kWh/d</span>
                            </div>
                            <div class="space-y-1.5 text-[11px] text-slate-700 leading-snug pt-0.5">
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">30 pcs Panels (18.6 kWp)</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">18kW Growatt Inverter</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="leading-tight font-medium text-slate-700">3x 51.2V 324Ah Battery</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-slate-100">
                                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Recommended For:</span>
                                <p class="text-[11px] font-medium text-slate-700 leading-tight mt-0.5">Warehouses &bull; Commercial estates</p>
                            </div>
                        </div>
                        <button type="button" onclick="openCreateQuoteModal('18kw')" class="w-full h-9 px-3 rounded-xl bg-slate-100 hover:bg-slate-900 text-slate-800 hover:text-white font-bold text-xs transition-all border border-slate-200 hover:border-slate-900 flex items-center justify-center gap-1.5 btn-press mt-3 shadow-2xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Select 18kW</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Inclusions, Warranties & Direct Support Strip -->
            <div class="mt-4 pt-3.5 border-t border-slate-200/80 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-3 text-xs bg-slate-50/80 p-3.5 rounded-xl border border-slate-200/60">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-slate-600 text-[11px]">
                    <span class="font-bold text-slate-800 uppercase tracking-wider text-[10px] font-mono">Standard Package Inclusions:</span>
                    <span class="inline-flex items-center gap-1"><span class="text-emerald-500 font-bold">✔</span> Mounting Structure Kit</span>
                    <span class="inline-flex items-center gap-1"><span class="text-emerald-500 font-bold">✔</span> AC/DC Protection Box &amp; Breakers</span>
                    <span class="inline-flex items-center gap-1"><span class="text-emerald-500 font-bold">✔</span> WiFi / Cloud App Monitoring</span>
                    <span class="inline-flex items-center gap-1"><span class="text-emerald-500 font-bold">✔</span> Professional Installation</span>
                    <span class="inline-flex items-center gap-1"><span class="text-emerald-500 font-bold">✔</span> Net-Metering Ready</span>
                </div>
                
                <div class="flex flex-wrap items-center gap-3 text-[11px] text-slate-500 font-mono">
                    <span class="inline-flex items-center gap-1 text-slate-700">
                        <svg class="w-3.5 h-3.5 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/></svg>
                        <span>ananeo.com.ph</span>
                    </span>
                    <span class="text-slate-300">&bull;</span>
                    <span class="inline-flex items-center gap-1 text-slate-700">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                        <span>+6395-1223-2834</span>
                    </span>
                    <span class="text-slate-300">&bull;</span>
                    <span class="inline-flex items-center gap-1 text-slate-700">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        <span>anane02024@gmail.com</span>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. QUOTATIONS DIRECTORY & REGISTRY             -->
    <!-- ============================================== -->
    <div id="quotationsRegistryDeck" class="layer-surface border border-slate-200/90 shadow-soft-sm rounded-2xl bg-white relative">
        <!-- Control Deck: Filter Tabs & Search Bar -->
        <div class="p-4 sm:p-5 border-b border-slate-200/80 bg-slate-50/70 rounded-t-2xl flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Stage Filter Segmented Buttons -->
            <div class="flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200/80 text-xs font-semibold gap-1 overflow-x-auto max-w-full custom-scrollbar-none shrink-0 w-full md:w-auto">
                <button type="button" onclick="setQuoteFilterTab('all', this)" class="quote-filter-btn h-8 px-3 rounded-lg font-bold transition-all bg-white text-slate-900 shadow-2xs border border-slate-200/90 btn-press whitespace-nowrap shrink-0">
                    All <span class="font-mono text-[11px] text-slate-400 ml-1"><?php echo $totalQuotesCount; ?></span>
                </button>
                <button type="button" onclick="setQuoteFilterTab('stock_ready', this)" class="quote-filter-btn h-8 px-3 rounded-lg font-bold transition-all text-slate-600 hover:text-emerald-700 btn-press whitespace-nowrap shrink-0 flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <span>Stock Ready</span>
                    <span class="font-mono text-[10px] px-1.5 py-0.2 rounded-md bg-emerald-100 text-emerald-800 ml-0.5 font-bold"><?php echo $stockReadyCount; ?></span>
                </button>
                <button type="button" onclick="setQuoteFilterTab('stock_deficit', this)" class="quote-filter-btn h-8 px-3 rounded-lg font-bold transition-all text-slate-600 hover:text-rose-700 btn-press whitespace-nowrap shrink-0 flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                    <span>Stock Shortfall</span>
                    <span class="font-mono text-[10px] px-1.5 py-0.2 rounded-md bg-rose-100 text-rose-800 ml-0.5 font-bold"><?php echo $stockDeficitCount; ?></span>
                </button>
                <button type="button" onclick="setQuoteFilterTab('ready', this)" class="quote-filter-btn h-8 px-3 rounded-lg font-bold transition-all text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap shrink-0">
                    Pending Project <span class="font-mono text-[11px] text-slate-400 ml-1"><?php echo max(0, $totalQuotesCount - $convertedCount); ?></span>
                </button>
                <button type="button" onclick="setQuoteFilterTab('converted', this)" class="quote-filter-btn h-8 px-3 rounded-lg font-bold transition-all text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap shrink-0">
                    Converted <span class="font-mono text-[11px] text-slate-400 ml-1"><?php echo $convertedCount; ?></span>
                </button>
                <button type="button" onclick="setQuoteFilterTab('hybrid', this)" class="quote-filter-btn h-8 px-3 rounded-lg font-bold transition-all text-slate-600 hover:text-slate-900 btn-press whitespace-nowrap shrink-0">
                    Hybrid Systems
                </button>
            </div>

            <!-- Search Field with Shortcut Indicator -->
            <div class="relative w-full md:w-80">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </span>
                <input type="text" id="quoteSearchInput" placeholder="Search client, quote #, or address..." 
                       class="w-full h-10 pl-9 pr-12 bg-white border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 outline-none shadow-2xs transition-all">
                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                    <kbd class="px-1.5 py-0.5 text-[10px] font-mono font-bold text-slate-400 bg-slate-100 rounded border border-slate-200">/</kbd>
                </div>
            </div>
        </div>

        <!-- Mobile Upper Quick Pager (< 640px) -->
        <div id="quoteMobileTopPagination" class="px-4 py-2.5 bg-slate-100/90 border-b border-slate-200/80 flex items-center justify-between text-xs sm:hidden">
            <div class="text-slate-600 font-medium text-[11px]">
                Page <span id="quoteMobileCurPage" class="font-bold text-slate-900 font-mono">1</span> of <span id="quoteMobileTotalPages" class="font-bold text-slate-900 font-mono">1</span>
                <span class="text-slate-400 font-mono text-[10px] ml-1">(<span id="quoteMobileTotalCount">0</span> quotes)</span>
            </div>
            <div class="flex items-center gap-1.5">
                <button type="button" id="quoteMobilePrevBtn" onclick="changeQuotePage(-1)" class="h-8 px-3 rounded-lg border border-slate-200 bg-white text-slate-700 font-bold text-xs disabled:opacity-40 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    &larr; Prev
                </button>
                <button type="button" id="quoteMobileNextBtn" onclick="changeQuotePage(1)" class="h-8 px-3 rounded-lg border border-slate-200 bg-white text-slate-700 font-bold text-xs disabled:opacity-40 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    Next &rarr;
                </button>
            </div>
        </div>

        <!-- Mobile Card View (< 768px) -->
        <div id="quotesCardList" class="md:hidden divide-y divide-slate-100">
            <?php if (empty($quotesList)): ?>
            <div id="noQuotesCard" class="p-8 text-center text-slate-400">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 border border-slate-200">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <h4 class="font-bold text-slate-800 text-sm">No solar quotations found</h4>
                <p class="text-xs text-slate-400 mt-0.5">Create a new solar quotation to get started.</p>
                <button type="button" onclick="openCreateQuoteModal()" class="mt-3 h-9 px-4 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Create Quotation</span>
                </button>
            </div>
            <?php else: ?>
            <?php foreach ($quotesList as $q):
                $isConverted = (int)($q['is_converted'] ?? 0) === 1;
                $sysTypeLower = strtolower($q['system_type'] ?? '');
                $isHybrid = (strpos($sysTypeLower, 'hybrid') !== false || strpos($sysTypeLower, 'off-grid') !== false || (!empty($q['battery_specs']) && $q['battery_specs'] !== 'None (Grid-Tied)' && $q['battery_specs'] !== 'None'));
                $statusKey = $isConverted ? 'converted' : 'ready';

                $qKwp = (float)$q['system_size_kwp'];
                $qContract = (float)$q['contract_amount'];
                $qDP = (float)$q['downpayment_amount'];
                $qRate = (float)($q['utility_rate'] ?? ($isHybrid ? 12.00 : 14.81));
                if ($isHybrid) {
                    $qAnnKWh = $qKwp * 4.0 * 365;
                    $qAnnSav = ((float)($q['annual_savings'] ?? 0) > 0) ? (float)$q['annual_savings'] : round(($qAnnKWh / 12) * $qRate * 12, 2);
                    $qMonthlySav = ((float)$q['estimated_monthly_savings'] > 0 && (float)$q['estimated_monthly_savings'] != 8500.00) ? (float)$q['estimated_monthly_savings'] : round($qAnnSav / 12, 2);
                } else {
                    $qAnnKWh = $qKwp * 4.6 * 365 * 0.80;
                    $qAnnSav = ((float)($q['annual_savings'] ?? 0) > 0) ? (float)$q['annual_savings'] : round($qAnnKWh * $qRate * 0.95, 2);
                    $qMonthlySav = ((float)$q['estimated_monthly_savings'] > 0 && (float)$q['estimated_monthly_savings'] != 8500.00) ? (float)$q['estimated_monthly_savings'] : round($qAnnSav / 12, 2);
                }
                $qPayback = ((float)$q['payback_years'] > 0) ? (float)$q['payback_years'] : (($qAnnSav > 0 && $qContract > 0) ? round($qContract / $qAnnSav, 1) : 0.0);
            ?>
            <div id="quote-card-<?php echo $q['id']; ?>"
                 class="p-4 space-y-3 bg-white quote-card transition-colors hover:bg-slate-50/60"
                 data-status="<?php echo $statusKey; ?>"
                 data-hybrid="<?php echo $isHybrid ? '1' : '0'; ?>"
                 data-stockready="<?php echo (!$isConverted && !empty($q['readiness']['is_ready'])) ? '1' : '0'; ?>"
                 data-stockdeficit="<?php echo (!$isConverted && !empty($q['readiness']['deficit_items']) && $q['readiness']['deficit_items'] > 0) ? '1' : '0'; ?>"
                 data-search="<?php echo htmlspecialchars(strtolower($q['quote_number'] . ' ' . $q['client_name'] . ' ' . $q['site_address'] . ' ' . $q['system_type'] . ' ' . ($q['inverter_model'] ?? ''))); ?>">
                
                <!-- Card Header: Quote Ref, Date & Status -->
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <button type="button" onclick="copyQuoteRef('<?php echo htmlspecialchars($q['quote_number']); ?>')" class="font-bold text-slate-900 font-mono text-xs tracking-tight inline-flex items-center gap-1 tabular-nums" title="Copy quote number">
                                <span><?php echo htmlspecialchars($q['quote_number']); ?></span>
                                <svg class="w-3 h-3 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                            </button>
                            <?php if (!empty($q['created_at'])): ?>
                                <span class="text-[10px] text-slate-400 font-mono tabular-nums">&bull; <?php echo date('M j, Y', strtotime($q['created_at'])); ?></span>
                            <?php endif; ?>
                        </div>
                        <h4 class="font-bold text-slate-900 text-sm mt-0.5"><?php echo htmlspecialchars($q['client_name']); ?></h4>
                    </div>

                    <?php if ($isConverted): ?>
                        <div class="flex flex-col items-end shrink-0">
                            <span class="craft-badge-emerald font-bold text-[9px] uppercase py-0.5 px-2">
                                Launched
                            </span>
                            <a href="projects.php?search=<?php echo urlencode($q['converted_project_code']); ?>" class="text-[10px] font-mono font-bold text-sky-600 hover:underline mt-0.5 inline-flex items-center gap-0.5">
                                <span><?php echo htmlspecialchars($q['converted_project_code']); ?></span>
                                <span>&rarr;</span>
                            </a>
                        </div>
                    <?php else: ?>
                        <span class="craft-badge-blue font-bold text-[9px] uppercase py-0.5 px-2 shrink-0">
                            Ready
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Client Contact & Site -->
                <div class="space-y-1 text-xs text-slate-600">
                    <?php if (!empty($q['client_phone'])): ?>
                        <div class="flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                            <a href="tel:<?php echo htmlspecialchars($q['client_phone']); ?>" class="text-sky-600 font-mono font-bold hover:underline">
                                <?php echo htmlspecialchars($q['client_phone']); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($q['site_address'])): ?>
                        <div class="flex items-start gap-1.5 text-[11px] text-slate-500">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span class="line-clamp-1"><?php echo htmlspecialchars($q['site_address']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- System Specs & Commercial Terms Deck -->
                <div class="grid grid-cols-2 gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                    <div>
                        <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400 font-mono block">System Specs</span>
                        <div class="font-bold text-slate-900 font-mono text-xs mt-0.5 tabular-nums">
                            <?php echo number_format($qKwp, 2); ?> kWp
                        </div>
                        <span class="text-[10px] text-slate-500 block truncate"><?php echo htmlspecialchars($q['system_type']); ?></span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400 font-mono block">Contract Price</span>
                        <div class="font-black text-slate-900 font-mono text-xs mt-0.5 tabular-nums">
                            ₱<?php echo number_format($qContract, 2); ?>
                        </div>
                        <span class="text-[10px] text-emerald-700 font-semibold block font-mono tabular-nums">50% DP: ₱<?php echo number_format($qDP, 2); ?></span>
                    </div>
                    <div class="col-span-2 pt-1 border-t border-slate-200/60 flex items-center justify-between text-[10.5px]">
                        <span class="text-emerald-800 font-bold font-mono">
                            ₱<?php echo number_format($qMonthlySav, 0); ?>/mo Save
                        </span>
                        <span class="text-slate-500 font-mono">
                            <?php echo number_format($qPayback, 1); ?>y ROI &bull; ₱<?php echo number_format($qRate, 2); ?>/kWh
                        </span>
                    </div>
                    <?php if (!$isConverted): ?>
                    <div class="col-span-2 pt-1 border-t border-slate-200/60 flex items-center justify-between text-[11px]">
                        <span class="text-slate-500 font-bold">Material Readiness:</span>
                        <?php 
                        $ovStatus = $q['readiness']['overall_status'] ?? ($q['readiness']['is_ready'] ? 'SUFFICIENT' : 'DEFICIT');
                        if ($ovStatus === 'DEFICIT'): ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 inline-flex items-center gap-1 font-mono animate-pulse">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                <span>Deficit (<?php echo $q['readiness']['deficit_items'] ?? 1; ?> Short)</span>
                            </span>
                        <?php elseif ($ovStatus === 'LOW_BUFFER'): ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 inline-flex items-center gap-1 font-mono">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                <span>Low Buffer</span>
                            </span>
                        <?php elseif ($ovStatus === 'SUFFICIENT'): ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 inline-flex items-center gap-1 font-mono">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                <span>Sufficient</span>
                            </span>
                        <?php else: ?>
                            <span class="text-slate-400 font-mono text-[10px]">No Hardware BOM</span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Action Toolbar: Print, Contract, Convert, Delete -->
                <div class="flex items-center gap-1.5 pt-1">
                    <a href="print_quotation.php?id=<?php echo $q['id']; ?>" class="flex-1 h-8 rounded-lg bg-white hover:bg-slate-100 text-slate-700 font-bold text-[11px] transition-all border border-slate-200 shadow-2xs inline-flex items-center justify-center gap-1 btn-press">
                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Print</span>
                    </a>
                    <button type="button" onclick="generateContractFromQuote(<?php echo $q['id']; ?>)" class="flex-1 h-8 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold text-[11px] transition-all border border-sky-200/80 shadow-2xs inline-flex items-center justify-center gap-1 btn-press">
                        <svg class="w-3.5 h-3.5 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                        <span>Contract</span>
                    </button>
                    <?php if (!$isConverted): ?>
                        <?php if (!empty($q['readiness']['is_ready'])): ?>
                            <button type="button" onclick="openConvertModal(<?php echo htmlspecialchars(json_encode($q)); ?>)" class="flex-1 h-8 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] shadow-2xs transition-all inline-flex items-center justify-center gap-1 btn-press">
                                <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                <span>Convert</span>
                            </button>
                        <?php else: ?>
                            <button type="button" onclick="openConvertModal(<?php echo htmlspecialchars(json_encode($q)); ?>)" class="flex-1 h-8 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 font-bold text-[11px] shadow-2xs transition-all inline-flex items-center justify-center gap-1 btn-press">
                                <svg class="w-3.5 h-3.5 text-rose-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <span>Convert (<?php echo $q['readiness']['deficit_items'] ?? 0; ?> Deficit)</span>
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="projects.php?search=<?php echo urlencode($q['converted_project_code']); ?>" class="flex-1 h-8 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-[11px] transition-colors inline-flex items-center justify-center gap-1 btn-press">
                            <span>Project &rarr;</span>
                        </a>
                    <?php endif; ?>
                    <button type="button" onclick="confirmDeleteQuote(<?php echo $q['id']; ?>, '<?php echo htmlspecialchars(addslashes($q['quote_number'])); ?>', <?php echo $isConverted ? 'true' : 'false'; ?>)" class="w-8 h-8 rounded-lg bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 border border-slate-200 hover:border-rose-200 transition-colors inline-flex items-center justify-center btn-press shrink-0" title="Delete Quote">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="hidden md:block overflow-x-auto scroll-smooth overscroll-x-contain" style="-webkit-overflow-scrolling: touch; touch-action: pan-x pan-y;">
            <table class="w-full text-left border-collapse min-w-[960px]">
                <thead>
                    <tr class="bg-slate-50 text-[10px] font-mono uppercase tracking-wider text-slate-500 font-bold border-b border-slate-200/80 select-none">
                        <th class="py-3.5 px-4 sm:px-5">Quote # &amp; Client</th>
                        <th class="py-3.5 px-3.5">System Specs</th>
                        <th class="py-3.5 px-3.5">Contract &amp; Savings</th>
                        <th class="py-3.5 px-3.5">Hardware Materials</th>
                        <th class="py-3.5 px-3.5">Target Install</th>
                        <th class="py-3.5 px-3.5 text-center">Status</th>
                        <th class="py-3.5 px-4 sm:px-5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="quotesTableBody" class="text-xs divide-y divide-slate-100 font-medium">
                    <?php if (empty($quotesList)): ?>
                    <tr id="noQuotesRow">
                        <td colspan="7" class="px-6 py-16 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3.5 border border-slate-200">
                                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                </div>
                                <h4 class="font-bold text-slate-800 text-base">No solar quotations found</h4>
                                <p class="text-xs text-slate-400 mt-1">Create a new solar quotation to get started.</p>
                                <button type="button" onclick="openCreateQuoteModal()" class="mt-4 h-10 px-5 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press inline-flex items-center gap-2">
                                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                    <span>Create Quotation</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($quotesList as $q): 
                        $isConverted = (int)($q['is_converted'] ?? 0) === 1;
                        $sysTypeLower = strtolower($q['system_type'] ?? '');
                        $isHybrid = (strpos($sysTypeLower, 'hybrid') !== false || strpos($sysTypeLower, 'off-grid') !== false || (!empty($q['battery_specs']) && $q['battery_specs'] !== 'None (Grid-Tied)' && $q['battery_specs'] !== 'None'));
                        $statusKey = $isConverted ? 'converted' : 'ready';

                        $bom = json_decode($q['bom_json'] ?? '[]', true) ?: [];
                        $bomCount = count($bom);
                        $bomUnits = array_sum(array_column($bom, 'quantity'));

                        // 7 Metrics Calculation Fallback for Table Rows (using ananeo.com.ph/calculator for Grid-Tied)
                        $qKwp = (float)$q['system_size_kwp'];
                        $qContract = (float)$q['contract_amount'];
                        $qRate = (float)($q['utility_rate'] ?? ($isHybrid ? 12.00 : 14.81));
                        if ($isHybrid) {
                            $qAnnKWh = $qKwp * 4.0 * 365;
                            $qAnnSav = ((float)($q['annual_savings'] ?? 0) > 0) ? (float)$q['annual_savings'] : round(($qAnnKWh / 12) * $qRate * 12, 2);
                            $qMonthlySav = ((float)$q['estimated_monthly_savings'] > 0 && (float)$q['estimated_monthly_savings'] != 8500.00) 
                                ? (float)$q['estimated_monthly_savings'] 
                                : round($qAnnSav / 12, 2);
                        } else {
                            // Official Grid-Tied: 4.6 PSH, 80% PR, 95% savings multiplier
                            $qAnnKWh = $qKwp * 4.6 * 365 * 0.80; // qKwp * 1343.2
                            $qAnnSav = ((float)($q['annual_savings'] ?? 0) > 0) ? (float)$q['annual_savings'] : round($qAnnKWh * $qRate * 0.95, 2);
                            $qMonthlySav = ((float)$q['estimated_monthly_savings'] > 0 && (float)$q['estimated_monthly_savings'] != 8500.00) 
                                ? (float)$q['estimated_monthly_savings'] 
                                : round($qAnnSav / 12, 2);
                        }
                        $qPayback = ((float)$q['payback_years'] > 0) 
                            ? (float)$q['payback_years'] 
                            : (($qAnnSav > 0 && $qContract > 0) ? round($qContract / $qAnnSav, 1) : 0.0);
                    ?>
                    <tr id="quote-row-<?php echo $q['id']; ?>" 
                        class="hover:bg-slate-50/80 transition-colors quote-row group" 
                        data-status="<?php echo $statusKey; ?>"
                        data-hybrid="<?php echo $isHybrid ? '1' : '0'; ?>"
                        data-stockready="<?php echo (!$isConverted && !empty($q['readiness']['is_ready'])) ? '1' : '0'; ?>"
                        data-stockdeficit="<?php echo (!$isConverted && !empty($q['readiness']['deficit_items']) && $q['readiness']['deficit_items'] > 0) ? '1' : '0'; ?>"
                        data-search="<?php echo htmlspecialchars(strtolower($q['quote_number'] . ' ' . $q['client_name'] . ' ' . $q['site_address'] . ' ' . $q['system_type'] . ' ' . ($q['inverter_model'] ?? ''))); ?>">
                        
                        <!-- Proposal Ref & Client -->
                        <td class="py-3.5 px-4 sm:px-5">
                            <div class="flex items-start gap-3">
                                <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5 border border-slate-200 select-none">
                                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                </div>
                                <div class="space-y-0.5 min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" onclick="copyQuoteRef('<?php echo htmlspecialchars($q['quote_number']); ?>')" class="font-bold text-slate-900 hover:text-sky-600 font-mono text-xs tracking-tight transition-colors inline-flex items-center gap-1 tabular-nums" title="Click to copy quote reference">
                                            <span><?php echo htmlspecialchars($q['quote_number']); ?></span>
                                            <svg class="w-3 h-3 text-slate-300 hover:text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                        <?php if (!empty($q['created_at'])): ?>
                                            <span class="text-[10px] text-slate-400 font-mono tabular-nums">&bull; <?php echo date('M j', strtotime($q['created_at'])); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="font-bold text-slate-900 text-xs sm:text-sm truncate max-w-xs">
                                        <?php echo htmlspecialchars($q['client_name']); ?>
                                    </div>
                                    <div class="flex items-center gap-2 text-[11px] text-slate-500">
                                        <?php if (!empty($q['client_phone'])): ?>
                                            <a href="tel:<?php echo htmlspecialchars($q['client_phone']); ?>" class="hover:text-slate-800 transition-colors inline-flex items-center gap-1 font-mono tabular-nums">
                                                <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                                <span><?php echo htmlspecialchars($q['client_phone']); ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-slate-400 italic">No phone logged</span>
                                        <?php endif; ?>
                                        <?php if (!empty($q['site_address'])): ?>
                                            <span class="text-slate-300">&bull;</span>
                                            <span class="truncate max-w-[150px] inline-flex items-center gap-0.5 text-slate-400" title="<?php echo htmlspecialchars($q['site_address']); ?>">
                                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg>
                                                <?php echo htmlspecialchars($q['site_address']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>

                        <!-- PV System Specifications -->
                        <td class="py-3.5 px-3.5">
                            <div class="flex items-baseline gap-1.5 font-mono">
                                <span class="font-extrabold text-slate-900 text-xs sm:text-sm tabular-nums">
                                    <?php echo number_format($qKwp, 2); ?> kWp
                                </span>
                                <span class="text-[10px] text-slate-400 tabular-nums">
                                    (<?php echo number_format($qAnnKWh / 1000, 1); ?> MWh/yr)
                                </span>
                            </div>
                            <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                <?php if ($isHybrid): ?>
                                    <span class="craft-badge-amber text-[9px] font-bold uppercase py-0.5 px-2">
                                        Hybrid Storage
                                    </span>
                                <?php else: ?>
                                    <span class="craft-badge-blue text-[9px] font-bold uppercase py-0.5 px-2">
                                        Grid-Tied
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-500 font-medium mt-1 truncate max-w-xs" title="<?php echo htmlspecialchars($q['inverter_model']); ?>">
                                <?php echo htmlspecialchars($q['inverter_model'] ?: 'Standard Inverter'); ?>
                            </div>
                        </td>

                        <!-- Commercial Financials & ROI -->
                        <td class="py-3.5 px-3.5 font-mono">
                            <div class="font-black text-slate-900 text-xs sm:text-sm tracking-tight tabular-nums">
                                ₱<?php echo number_format($qContract, 2); ?>
                            </div>
                            <div class="flex items-center gap-2 mt-1 text-[11px] tabular-nums">
                                <span class="inline-flex items-center gap-1 text-emerald-700 font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    DP: ₱<?php echo number_format((float)$q['downpayment_amount'], 2); ?>
                                </span>
                                <span class="text-slate-400 text-[10px]">
                                    Bal: ₱<?php echo number_format((float)$q['balance_amount'], 2); ?>
                                </span>
                            </div>
                            <div class="text-[10px] font-bold text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded-md inline-flex items-center gap-1 mt-1.5 border border-emerald-200/60 tabular-nums">
                                <svg class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                <span>₱<?php echo number_format($qMonthlySav, 0); ?>/mo &bull; <?php echo number_format($qPayback, 1); ?>y ROI</span>
                            </div>
                        </td>

                        <!-- Hardware BOM & Material Stock Readiness -->
                        <td class="py-3.5 px-3.5">
                            <div class="space-y-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold border border-slate-200/80">
                                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                        <span><?php echo $bomCount; ?> Items (<?php echo $bomUnits; ?> units)</span>
                                    </span>
                                    <?php if (!$isConverted): ?>
                                        <?php 
                                        $ovStatus = $q['readiness']['overall_status'] ?? ($q['readiness']['is_ready'] ? 'SUFFICIENT' : 'DEFICIT');
                                        if ($ovStatus === 'DEFICIT'): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 animate-pulse" title="<?php echo $q['readiness']['deficit_items'] ?? 1; ?> item(s) short in warehouse stock">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                                <span>Deficit (<?php echo $q['readiness']['deficit_items'] ?? 1; ?> Short)</span>
                                            </span>
                                        <?php elseif ($ovStatus === 'LOW_BUFFER'): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200" title="Materials in stock but warehouse buffer is low (<= 5 units remaining)">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                                <span>Low Buffer</span>
                                            </span>
                                        <?php elseif ($ovStatus === 'SUFFICIENT'): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200" title="100% of required materials in stock with healthy warehouse buffer">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                <span>Sufficient</span>
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($q['panel_model'])): ?>
                                    <div class="text-[10px] text-slate-400 truncate max-w-[180px]" title="<?php echo htmlspecialchars($q['panel_model']); ?>">
                                        <?php echo htmlspecialchars($q['panel_model']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Target Install -->
                        <td class="py-3.5 px-3.5 text-xs font-semibold text-slate-700">
                            <?php if (!empty($q['target_install_date'])): ?>
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200/80 text-slate-800 font-mono font-medium text-[11px] tabular-nums">
                                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span><?php echo date('M j, Y', strtotime($q['target_install_date'])); ?></span>
                                </div>
                            <?php else: ?>
                                <span class="text-slate-400 italic font-normal text-xs">Not scheduled</span>
                            <?php endif; ?>
                        </td>

                        <!-- Lifecycle Status -->
                        <td class="py-3.5 px-3.5 text-center">
                            <?php if ($isConverted): ?>
                                <div class="flex flex-col items-center">
                                    <span class="craft-badge-emerald font-bold text-[10px] uppercase py-0.5 px-2.5">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        <span>Project Launched</span>
                                    </span>
                                    <a href="projects.php?search=<?php echo urlencode($q['converted_project_code']); ?>" class="text-[11px] font-mono font-bold text-sky-600 hover:underline mt-1 inline-flex items-center gap-0.5 tabular-nums">
                                        <span><?php echo htmlspecialchars($q['converted_project_code']); ?></span>
                                        <span>&rarr;</span>
                                    </a>
                                </div>
                            <?php else: ?>
                                <?php if (!empty($q['readiness']['is_ready'])): ?>
                                    <span class="craft-badge-emerald font-bold text-[10px] uppercase py-0.5 px-2.5" title="All materials available in warehouse">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        <span>Ready for Project</span>
                                    </span>
                                <?php elseif (!empty($q['readiness']['deficit_items']) && $q['readiness']['deficit_items'] > 0): ?>
                                    <span class="craft-badge-rose font-bold text-[10px] uppercase py-0.5 px-2.5" title="Stock deficit detected">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                        <span>Stock Shortfall</span>
                                    </span>
                                <?php else: ?>
                                    <span class="craft-badge-blue font-bold text-[10px] uppercase py-0.5 px-2.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                        <span>Ready for Project</span>
                                    </span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>

                        <!-- Actions: Print, Convert & Delete (Standardized h-8 and w-8) -->
                        <td class="py-3.5 px-4 sm:px-5 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <!-- Print Official Proposal -->
                                <a href="print_quotation.php?id=<?php echo $q['id']; ?>" class="h-8 px-3 rounded-lg bg-white hover:bg-slate-100 text-slate-700 font-bold text-[11px] transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center gap-1.5 whitespace-nowrap" title="Print Official Solar Proposal">
                                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    <span>View / Print</span>
                                </a>

                                <!-- Generate & Print Contract -->
                                <button type="button" onclick="generateContractFromQuote(<?php echo $q['id']; ?>)" class="h-8 px-3 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold text-[11px] transition-all border border-sky-200/80 shadow-2xs btn-press inline-flex items-center gap-1.5 whitespace-nowrap" title="Generate & Print Installation Contract">
                                    <svg class="w-3.5 h-3.5 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                    <span>Contract</span>
                                </button>

                                <?php if (!$isConverted): ?>
                                    <?php if (!empty($q['readiness']['is_ready'])): ?>
                                        <button type="button" onclick="openConvertModal(<?php echo htmlspecialchars(json_encode($q)); ?>)" class="h-8 px-3.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] shadow-2xs transition-all inline-flex items-center gap-1.5 btn-press whitespace-nowrap" title="100% Stock Ready - Convert to Project">
                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                            <span>Convert to Project</span>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" onclick="openConvertModal(<?php echo htmlspecialchars(json_encode($q)); ?>)" class="h-8 px-3 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 font-bold text-[11px] shadow-2xs transition-all inline-flex items-center gap-1.5 btn-press whitespace-nowrap" title="Stock Deficit Detected - Review Readiness">
                                            <svg class="w-3.5 h-3.5 text-rose-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                            <span>Convert (<?php echo $q['readiness']['deficit_items'] ?? 0; ?> Deficit)</span>
                                        </button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="projects.php?search=<?php echo urlencode($q['converted_project_code']); ?>" class="h-8 px-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-[11px] transition-colors btn-press inline-flex items-center gap-1 whitespace-nowrap">
                                        <span>View Project &rarr;</span>
                                    </a>
                                <?php endif; ?>

                                <!-- Delete Quotation -->
                                <button type="button" onclick="confirmDeleteQuote(<?php echo $q['id']; ?>, '<?php echo htmlspecialchars(addslashes($q['quote_number'])); ?>', <?php echo $isConverted ? 'true' : 'false'; ?>)" class="w-8 h-8 rounded-lg bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 border border-slate-200 hover:border-rose-200 transition-colors inline-flex items-center justify-center btn-press shrink-0" title="Delete Quotation">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Quotations Pagination Bar (Sticky on Mobile, Static on Desktop) -->
        <div id="quotePaginationBar" class="px-4 py-3 sm:px-6 sm:py-4 border-t border-slate-200/80 bg-white/95 sm:bg-slate-50/70 backdrop-blur-md sticky bottom-0 z-10 sm:static rounded-b-2xl shadow-[0_-4px_16px_rgba(0,0,0,0.06)] sm:shadow-none flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-4 select-none">
            <div class="text-xs text-slate-500 font-medium text-center sm:text-left w-full sm:w-auto">
                Showing <span id="quotePagStart" class="font-bold text-slate-900 font-mono tabular-nums">0</span> to <span id="quotePagEnd" class="font-bold text-slate-900 font-mono tabular-nums">0</span> of <span id="quotePagTotal" class="font-bold text-slate-900 font-mono tabular-nums">0</span> quotations
            </div>
            <div class="flex items-center justify-between sm:justify-end gap-1.5 w-full sm:w-auto">
                <button id="quotePagPrevBtn" onclick="changeQuotePage(-1)" class="h-9 px-3.5 sm:h-8 sm:px-3 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    &larr; Prev
                </button>
                <div id="quotePagNumbers" class="flex items-center gap-1"></div>
                <button id="quotePagNextBtn" onclick="changeQuotePage(1)" class="h-9 px-3.5 sm:h-8 sm:px-3 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 font-bold text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed btn-press inline-flex items-center justify-center">
                    Next &rarr;
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: CONVERT QUOTATION TO PROJECT            -->
<!-- ============================================== -->
<div id="convertModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 sm:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-2xl max-h-[90vh] sm:max-h-[86vh] flex flex-col min-h-0 transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl overflow-hidden bg-white" id="convertModalCard">
        <!-- Header -->
        <div class="px-7 sm:px-8 py-5 border-b border-slate-100/90 flex justify-between items-start bg-slate-50/90 shrink-0">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-mono font-bold text-slate-400 uppercase tracking-wider block">Project Conversion</span>
                        <h3 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">Convert Quotation to Project</h3>
                    </div>
                </div>
                <p class="text-xs text-slate-500 max-w-md pt-0.5 leading-relaxed">
                    Convert this approved quotation into an active project, assign technicians, and allocate warehouse materials.
                </p>
            </div>
            
            <div class="flex items-center gap-2 shrink-0">
                <a id="convertPrintLink" href="#" class="h-9 px-3.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition-all border border-slate-200 flex items-center gap-1.5 shadow-2xs btn-press">
                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Proposal</span>
                </a>
                <button type="button" onclick="closeConvertModal()" class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-700 transition-colors hover:bg-slate-200/60 btn-press inline-flex items-center justify-center" title="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <form id="convertProjectForm" class="flex-1 flex flex-col min-h-0 overflow-hidden">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-7 sm:p-8 space-y-6 min-h-0 text-xs">
            <input type="hidden" name="action" value="convert_quote_to_project">
            <input type="hidden" name="quote_id" id="convertQuoteId" value="">

            <!-- Quote Reference Overview (Layer Inset) -->
            <div class="layer-inset p-4 sm:p-5 rounded-2xl grid grid-cols-2 sm:grid-cols-3 gap-3.5 text-xs border border-slate-200/90 font-mono">
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans">Quote Reference</span>
                    <span id="convertQuoteNum" class="font-bold text-slate-900 text-xs tabular-nums">QUO-000</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans">Client</span>
                    <span id="convertClientName" class="font-bold text-slate-900 truncate block text-xs font-sans">Client</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans">System Specs</span>
                    <span id="convertSystemSpecs" class="font-bold text-slate-900 text-xs tabular-nums">5.5 kWp</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans">Contract Value</span>
                    <span id="convertContractVal" class="font-black text-slate-900 text-xs tabular-nums">₱0.00</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans">Secured Downpayment</span>
                    <span id="convertDownpaymentVal" class="font-black text-emerald-700 text-xs tabular-nums">₱0.00</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider font-sans">Remaining Balance</span>
                    <span id="convertBalanceVal" class="font-bold text-slate-600 text-xs tabular-nums">₱0.00</span>
                </div>
            </div>

            <!-- 1. Installation Date -->
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">
                    Target Installation Date <span class="text-rose-500">*</span>
                </label>
                <input type="date" name="target_install_date" id="convertInstallDate" required 
                       class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 font-mono tabular-nums focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 outline-none transition-all">
            </div>

            <!-- 2. Crew Members Assignment -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-[11px] font-bold text-slate-700">
                        Assign Installation Crew <span class="text-rose-500">*</span>
                    </label>
                    <span class="text-[10px] font-mono font-bold text-slate-400">Select technicians</span>
                </div>
                <div class="max-h-44 overflow-y-auto p-2.5 bg-slate-50 border border-slate-200/90 rounded-2xl space-y-1.5 custom-scrollbar">
                    <?php foreach ($crewUsers as $cu): 
                        $fullName = trim(($cu['first_name'] ?? '') . ' ' . ($cu['last_name'] ?? ''));
                        if (empty($fullName)) $fullName = $cu['username'];
                    ?>
                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-white hover:bg-slate-50 transition-colors cursor-pointer border border-slate-200/80 text-xs">
                            <div class="flex items-center gap-3">
                                <input type="checkbox" name="crew_ids[]" value="<?php echo $cu['id']; ?>" class="rounded text-slate-900 focus:ring-slate-900 w-4 h-4">
                                <div>
                                    <span class="font-bold text-slate-900 block"><?php echo htmlspecialchars($fullName); ?></span>
                                    <span class="text-[10px] text-slate-400"><?php echo htmlspecialchars($cu['position'] ?? 'Solar Technician'); ?> &bull; <?php echo htmlspecialchars($cu['role']); ?></span>
                                </div>
                            </div>
                            <span class="craft-badge-emerald text-[9px] font-bold uppercase py-0.5 px-2">Available</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 3. Pre-Conversion Material Readiness Assessment & Warehouse Audit -->
            <div class="rounded-2xl border border-slate-200/90 overflow-hidden bg-white shadow-2xs space-y-0" id="convertReadinessCard">
                <!-- Header Strip -->
                <div class="px-5 py-3.5 bg-slate-900 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-lg bg-white/10 text-emerald-400 flex items-center justify-center font-bold text-xs">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </span>
                        <div>
                            <span class="text-[10px] font-mono text-slate-400 uppercase tracking-wider block font-bold">Pre-Conversion Check</span>
                            <h4 class="text-xs sm:text-sm font-black text-white tracking-tight">Warehouse Material Readiness Audit</h4>
                        </div>
                    </div>
                    <div id="convertReadinessBadgeContainer">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-white/10 text-slate-300 border border-white/20 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-slate-400 animate-ping"></span>
                            <span>Evaluating stock...</span>
                        </span>
                    </div>
                </div>

                <!-- Live Readiness Telemetry Banner -->
                <div class="p-4 sm:p-5 bg-slate-50 border-b border-slate-200/80 space-y-3" id="convertReadinessOverview">
                    <!-- Progress Bar -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1 font-bold">
                            <span class="text-slate-700">Project Material Fulfillment</span>
                            <span id="convertReadinessPctText" class="font-mono text-emerald-600">Checking stock...</span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                            <div id="convertReadinessProgressBar" class="h-full bg-emerald-500 rounded-full transition-all duration-500" style="width: 0%;"></div>
                        </div>
                    </div>

                    <!-- 4 Metric Cards -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                        <div class="bg-white p-2.5 rounded-xl border border-slate-200/80">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block font-mono">BOM Items</span>
                            <span id="convertStatTotalItems" class="text-base font-black text-slate-900 font-mono mt-0.5 block">—</span>
                            <span id="convertStatTotalUnits" class="text-[10px] text-slate-500 font-mono">— units req.</span>
                        </div>
                        <div class="bg-white p-2.5 rounded-xl border border-slate-200/80">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block font-mono">In Stock Items</span>
                            <span id="convertStatReadyItems" class="text-base font-black text-emerald-600 font-mono mt-0.5 block">—</span>
                            <span class="text-[10px] text-emerald-700 font-medium">Fully covered</span>
                        </div>
                        <div class="bg-white p-2.5 rounded-xl border border-slate-200/80">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Deficit Items</span>
                            <span id="convertStatDeficitItems" class="text-base font-black text-slate-900 font-mono mt-0.5 block">—</span>
                            <span id="convertStatShortfallUnits" class="text-[10px] text-slate-500 font-mono">—</span>
                        </div>
                        <div class="bg-white p-2.5 rounded-xl border border-slate-200/80">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block font-mono">Reorder Capital</span>
                            <span id="convertStatReorderCost" class="text-base font-black text-slate-900 font-mono mt-0.5 block">₱0.00</span>
                            <span class="text-[10px] text-slate-400">Estimated cost</span>
                        </div>
                    </div>

                    <!-- Shortfall Alert Callout (hidden by default) -->
                    <div id="convertShortfallCallout" class="hidden p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs space-y-2">
                        <div class="flex items-start gap-2.5">
                            <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            <div class="flex-1">
                                <span class="font-bold text-rose-900 block">Critical Inventory Shortfall Detected</span>
                                <p class="text-rose-700 text-[11px] leading-relaxed mt-0.5">
                                    Warehouse does not hold sufficient stock to fulfill this project. If you convert now, available inventory will be deducted, but the project will be staged as <strong>Pending Material Replenishment</strong>.
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-1 border-t border-rose-200/60">
                            <a id="convertReorderActionBtn" href="stock_analytics.php?tab=reorder" target="_blank" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs inline-flex items-center gap-1.5 transition-all shadow-xs btn-press">
                                <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Order Missing Stocks in PO</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Itemized Hardware Audit Table -->
                <div class="p-4 sm:p-5 space-y-3">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-800">Item-by-Item Warehouse Audit</span>
                        <span class="text-[11px] text-slate-400">Comparing required BOM vs. warehouse inventory</span>
                    </div>
                    <div class="border border-slate-200/90 rounded-xl overflow-x-auto">
                        <table class="w-full text-left text-xs min-w-[550px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 uppercase tracking-wider text-[10px] font-bold border-b border-slate-200">
                                    <th class="py-2.5 px-3">BOM Item</th>
                                    <th class="py-2.5 px-2.5 text-center">Required</th>
                                    <th class="py-2.5 px-2.5 text-center">In Warehouse</th>
                                    <th class="py-2.5 px-2.5 text-center">Balance After</th>
                                    <th class="py-2.5 px-3 text-center">Readiness</th>
                                    <th class="py-2.5 px-3 text-right">Procure</th>
                                </tr>
                            </thead>
                            <tbody id="convertReadinessTableBody" class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td colspan="6" class="p-4 text-center text-slate-400">
                                        <div class="inline-flex items-center gap-2">
                                            <span class="w-3.5 h-3.5 border-2 border-slate-400 border-t-transparent rounded-full animate-spin"></span>
                                            <span>Auditing inventory readiness...</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Inventory Deduction Checkbox -->
                    <div class="pt-2 border-t border-slate-100">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" name="auto_deduct_inventory" id="convertAutoDeductCheck" value="1" checked class="mt-0.5 rounded text-slate-900 focus:ring-slate-900 w-4 h-4">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block">Deduct Available BOM Hardware from Warehouse Inventory</span>
                                <span class="text-[11px] text-slate-500 leading-relaxed block mt-0.5">
                                    Automatically decrements available quantities from warehouse stock and logs Stock Out audit history. Unfulfilled items remain flagged as project demand in MRP.
                                </span>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Notes -->
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Project Notes &amp; Instructions</label>
                <textarea name="notes" rows="2" placeholder="e.g. Special site access instructions, mounting notes, or customer requests." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 resize-none transition-all"></textarea>
            </div>

            </div>
            <!-- Grounded Modal Footer -->
            <div class="px-7 sm:px-8 py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex items-center justify-end gap-3 shrink-0">
                <button type="button" onclick="closeConvertModal()" class="h-10 btn-action-secondary bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Cancel
                </button>
                <button type="submit" id="convertSubmitBtn" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    <span>Convert to Project</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Helper Form to completely isolate sizing calculator inputs from quote submission -->
<form id="standalone-calc-helper-form" class="hidden" style="display:none;" onsubmit="return false;"></form>

<!-- ============================================== -->
<!-- MODAL: CREATE NEW PROPOSAL                     -->
<!-- ============================================== -->
<div id="createQuoteModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 sm:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-5xl max-h-[90vh] sm:max-h-[86vh] flex flex-col min-h-0 transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl overflow-hidden bg-white" id="createQuoteModalCard">
        <!-- Header -->
        <div class="px-7 sm:px-8 py-5 border-b border-slate-100/90 flex justify-between items-start bg-slate-50/90 shrink-0">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-mono font-bold text-slate-400 uppercase tracking-wider block">New Proposal</span>
                        <h3 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">Create Solar Quotation</h3>
                    </div>
                </div>
                <p class="text-xs text-slate-500 max-w-md pt-0.5 leading-relaxed">
                    Configure customer account, photovoltaic system sizing, commercial pricing, and hardware materials.
                </p>
            </div>
            
            <button type="button" onclick="closeCreateQuoteModal()" class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-700 transition-colors hover:bg-slate-200/60 btn-press inline-flex items-center justify-center" title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="createQuoteForm" novalidate class="flex-1 flex flex-col min-h-0 overflow-hidden">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-7 sm:p-8 space-y-6 min-h-0 text-xs">
            <input type="hidden" name="action" value="save_quote">

            <!-- PROPOSAL QUICK PRESETS & ONLINE SIZING CALCULATOR -->
            <div class="p-3.5 rounded-2xl bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 text-white shadow-soft-sm border border-slate-700/80 space-y-3">
                <!-- Navigation Switcher Between Grid-Tied Calculator & Hybrid Packages -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pb-2 border-b border-slate-700/60">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-lg bg-blue-500/20 text-[#0091ea] flex items-center justify-center text-xs font-bold border border-blue-500/30">⚡</span>
                        <div>
                            <span class="text-xs font-black tracking-tight text-white block">System Sizing Presets</span>
                            <span class="text-[10px] text-slate-300">Quickly estimate system sizing from monthly electric bill or select standard packages.</span>
                        </div>
                    </div>
                    <!-- Switch Tabs -->
                    <div class="flex items-center bg-white/10 p-1 rounded-xl self-start sm:self-auto shrink-0 border border-white/10">
                        <button type="button" onclick="switchPresetTab('gridtied')" id="tabBtnGridTied" class="px-3 py-1 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs">
                            Grid-Tied Calculator
                        </button>
                        <button type="button" onclick="switchPresetTab('hybrid')" id="tabBtnHybrid" class="px-3 py-1 rounded-lg text-xs font-bold transition-all text-slate-300 hover:text-white">
                            Hybrid Packages
                        </button>
                    </div>
                </div>

                <!-- TAB 1: GRID-TIED CALCULATOR (MATCHING ananeo.com.ph/calculator) -->
                <div id="presetPanelGridTied" class="space-y-3">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-center">
                        <!-- Left Sizer: Usage Input & Utility -->
                        <div class="lg:col-span-7 bg-white/5 p-3 rounded-xl border border-white/10 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold text-slate-200 uppercase tracking-wider flex items-center gap-1.5">
                                    <span>💡</span> Monthly Consumption Sizer
                                </span>
                                <!-- Mode Toggle: Bill vs kWh -->
                                <div class="flex items-center bg-black/30 p-0.5 rounded-lg text-[10px] font-mono">
                                    <button type="button" onclick="setGridCalcMode('bill')" id="calcModeBillBtn" class="px-2 py-0.5 rounded-md font-bold bg-white text-slate-900">₱ Electric Bill</button>
                                    <button type="button" onclick="setGridCalcMode('kwh')" id="calcModeKwhBtn" class="px-2 py-0.5 rounded-md font-bold text-slate-400 hover:text-white">Monthly kWh</button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label id="calcInputLabel" class="block text-[10px] text-slate-400 font-bold mb-1">Monthly Electric Bill (₱)</label>
                                    <div class="relative">
                                        <input type="text" inputmode="decimal" id="gridCalcInput" name="grid_calc_helper" form="standalone-calc-helper-form" value="5000" oninput="runGridCalc()" class="no-spinner w-full pl-2.5 pr-12 py-1.5 bg-white/10 border border-white/20 rounded-lg text-xs font-black font-mono text-white outline-none focus:ring-2 focus:ring-[#0091ea]">
                                        <span id="calcInputUnit" class="absolute right-2.5 top-1.5 text-[10px] font-mono text-slate-400">PHP</span>
                                    </div>
                                    <input type="range" id="gridCalcSlider" form="standalone-calc-helper-form" min="2000" max="80000" step="500" value="5000" oninput="syncGridSlider(this.value)" class="w-full mt-1.5 accent-[#0091ea]">
                                </div>
                                <div>
                                    <label class="block text-[10px] text-slate-400 font-bold mb-1">Utility Tariff Provider</label>
                                    <select id="gridCalcUtility" form="standalone-calc-helper-form" onchange="runGridCalc()" class="w-full px-2.5 py-1.5 bg-slate-800 border border-white/20 rounded-lg text-xs font-semibold text-white outline-none focus:ring-2 focus:ring-[#0091ea]">
                                        <option value="14.81" selected>NEECO (Nueva Ecija) — ₱14.81/kWh</option>
                                        <option value="14.78">Meralco — ₱14.78/kWh</option>
                                        <option value="13.50">CEC (Cagayan Electric) — ₱13.50/kWh</option>
                                        <option value="14.90">VECO (Visayan Electric) — ₱14.90/kWh</option>
                                        <option value="12.00">Standard — ₱12.00/kWh</option>
                                    </select>
                                    <div id="gridCalcEquivalentHint" class="text-[10px] font-mono text-slate-400 mt-1.5">≈ 338 kWh/month</div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Live Results Card & Apply Button -->
                        <div class="lg:col-span-5 bg-gradient-to-br from-blue-950/90 via-slate-900 to-slate-950 p-3.5 rounded-xl border border-blue-500/40 flex flex-col justify-between shadow-soft-sm">
                            <div class="flex items-center justify-between pb-2 border-b border-white/10 text-[10px] font-mono">
                                <span class="text-blue-300 font-bold flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-blue-400"></span>
                                    <span>GRID-TIED SIZING</span>
                                </span>
                                <span class="text-emerald-400 font-bold bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20">4.6 PSH &bull; 80% PR</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 my-2 text-xs">
                                <div class="bg-white/5 p-2 rounded-lg border border-white/5">
                                    <span class="text-[9px] text-slate-400 uppercase font-mono block">Recommended PV</span>
                                    <div class="flex items-baseline gap-1 mt-0.5">
                                        <span id="gridCalcKwp" class="text-sm sm:text-base font-black text-amber-400 font-mono tracking-tight">3.5 kWp</span>
                                        <span id="gridCalcPanelsHint" class="text-[10px] text-slate-400 font-mono">(6 panels)</span>
                                    </div>
                                </div>
                                <div class="bg-white/5 p-2 rounded-lg border border-white/5">
                                    <span class="text-[9px] text-slate-400 uppercase font-mono block">Estimated Cost</span>
                                    <span id="gridCalcCost" class="text-sm sm:text-base font-black text-white font-mono tracking-tight block mt-0.5">₱124,000</span>
                                </div>
                                <div class="bg-white/5 p-2 rounded-lg border border-white/5">
                                    <span class="text-[9px] text-slate-400 uppercase font-mono block">Est. Monthly Savings</span>
                                    <span id="gridCalcMonthlySav" class="text-xs font-bold text-emerald-400 font-mono block mt-0.5">₱5,512 / mo</span>
                                </div>
                                <div class="bg-white/5 p-2 rounded-lg border border-white/5">
                                    <span class="text-[9px] text-slate-400 uppercase font-mono block">Payback (ROI)</span>
                                    <div class="flex items-center gap-1 mt-0.5">
                                        <span id="gridCalcPayback" class="text-xs font-bold text-sky-300 font-mono">1.9 years</span>
                                        <span class="text-[9px] px-1 py-0.2 rounded bg-emerald-500/20 text-emerald-300 font-bold">Fast</span>
                                    </div>
                                </div>
                            </div>
                            <button type="button" onclick="applyGridCalculatorResult()" class="w-full h-9 px-3 bg-white hover:bg-slate-100 text-slate-900 font-bold text-xs rounded-xl transition-all flex items-center justify-center gap-2 shadow-2xs btn-press">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                <span>Apply Sizing to Proposal</span>
                            </button>
                        </div>
                    </div>

                    <!-- Quick Standard Grid-Tied Presets Row -->
                    <div class="pt-1 border-t border-slate-700/60">
                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-1.5">Standard Grid-Tied Packages:</span>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                            <button type="button" onclick="applyGridTiedPackagePreset('1.5kw')" id="btnPresetGrid1_5kw" class="preset-grid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#0091ea] hover:text-white transition-all text-left border border-white/10 btn-press group">
                                <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">1.5kW Grid</span>
                                <span class="text-xs font-black text-white font-mono block">₱54,000</span>
                                <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">1.5kWp &bull; 1.9y ROI</span>
                            </button>
                            <button type="button" onclick="applyGridTiedPackagePreset('3kw')" id="btnPresetGrid3kw" class="preset-grid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#0091ea] hover:text-white transition-all text-left border border-white/10 btn-press group">
                                <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">3kW Grid</span>
                                <span class="text-xs font-black text-white font-mono block">₱107,000</span>
                                <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">3.0kWp &bull; 1.9y ROI</span>
                            </button>
                            <button type="button" onclick="applyGridTiedPackagePreset('5kw')" id="btnPresetGrid5kw" class="preset-grid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#0091ea] hover:text-white transition-all text-left border border-white/10 btn-press group">
                                <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">5kW Grid</span>
                                <span class="text-xs font-black text-white font-mono block">₱176,000</span>
                                <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">5.0kWp &bull; 1.9y ROI</span>
                            </button>
                            <button type="button" onclick="applyGridTiedPackagePreset('6kw')" id="btnPresetGrid6kw" class="preset-grid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#0091ea] hover:text-white transition-all text-left border border-white/10 btn-press group">
                                <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">6kW Grid</span>
                                <span class="text-xs font-black text-white font-mono block">₱210,000</span>
                                <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">6.0kWp &bull; 1.8y ROI</span>
                            </button>
                            <button type="button" onclick="applyGridTiedPackagePreset('10kw')" id="btnPresetGrid10kw" class="preset-grid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#0091ea] hover:text-white transition-all text-left border border-white/10 btn-press group">
                                <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">10kW Grid</span>
                                <span class="text-xs font-black text-white font-mono block">₱344,000</span>
                                <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">10.0kWp &bull; 1.8y ROI</span>
                            </button>
                            <button type="button" onclick="applyGridTiedPackagePreset('15kw')" id="btnPresetGrid15kw" class="preset-grid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#0091ea] hover:text-white transition-all text-left border border-white/10 btn-press group">
                                <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">15kW Grid</span>
                                <span class="text-xs font-black text-white font-mono block">₱503,000</span>
                                <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">15.0kWp &bull; 1.8y ROI</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: HYBRID PACKAGES PRESETS -->
                <div id="presetPanelHybrid" class="hidden space-y-2.5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-[11px] font-bold text-slate-300">Standard Hybrid Packages (Panels + Inverter + Battery Storage):</span>
                        <span class="text-[10px] text-slate-400 font-mono">50% Downpayment Standard</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                        <button type="button" onclick="applyHybridPackagePreset('3kw')" id="btnPreset3kw" class="preset-hybrid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#00c853] hover:text-white transition-all text-left border border-white/10 btn-press group">
                            <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">3kW Hybrid</span>
                            <span class="text-xs font-black text-white font-mono block">₱165,000</span>
                            <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">3.3kWp &bull; 25.6V 200Ah</span>
                        </button>
                        <button type="button" onclick="applyHybridPackagePreset('6kw')" id="btnPreset6kw" class="preset-hybrid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#00c853] hover:text-white transition-all text-left border border-white/10 btn-press group">
                            <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">6kW Hybrid</span>
                            <span class="text-xs font-black text-white font-mono block">₱295,000</span>
                            <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">6.2kWp &bull; 51.2V 300Ah</span>
                        </button>
                        <button type="button" onclick="applyHybridPackagePreset('8kw')" id="btnPreset8kw" class="preset-hybrid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#00c853] hover:text-white transition-all text-left border border-white/10 btn-press group">
                            <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">8kW Hybrid</span>
                            <span class="text-xs font-black text-white font-mono block">₱360,000</span>
                            <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">8.06kWp &bull; 51.2V 300Ah</span>
                        </button>
                        <button type="button" onclick="applyHybridPackagePreset('12kw')" id="btnPreset12kw" class="preset-hybrid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#00c853] hover:text-white transition-all text-left border border-white/10 btn-press group">
                            <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">12kW Hybrid</span>
                            <span class="text-xs font-black text-white font-mono block">₱585,000</span>
                            <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">12.4kWp &bull; 2x 324Ah</span>
                        </button>
                        <button type="button" onclick="applyHybridPackagePreset('18kw')" id="btnPreset18kw" class="preset-hybrid-btn px-2.5 py-2 rounded-xl bg-white/10 hover:bg-[#00c853] hover:text-white transition-all text-left border border-white/10 btn-press group">
                            <span class="text-[10px] font-bold text-slate-300 group-hover:text-white block font-mono">18kW Hybrid</span>
                            <span class="text-xs font-black text-white font-mono block">₱895,000</span>
                            <span class="text-[9px] text-slate-400 group-hover:text-white/80 block">18.6kWp &bull; 3x 324Ah</span>
                        </button>
                        <button type="button" onclick="clearHybridPackagePreset()" id="btnPresetCustom" class="preset-hybrid-btn px-2.5 py-2 rounded-xl bg-white/5 hover:bg-white/20 hover:text-white transition-all text-left border border-white/10 btn-press group">
                            <span class="text-[10px] font-bold text-slate-400 group-hover:text-white block font-mono">Custom</span>
                            <span class="text-xs font-black text-slate-200 group-hover:text-white font-mono block">Manual</span>
                            <span class="text-[9px] text-slate-400 block">Custom BOM</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Section 1: Client & Installation Site -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">1</span>
                        <span class="text-xs font-black text-slate-800 uppercase tracking-wider">Client &amp; Location</span>
                    </div>
                </div>

                <!-- Client Directory Quick Autofill -->
                <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-slate-900 text-emerald-400 flex items-center justify-center text-xs font-bold shrink-0 shadow-2xs">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        </span>
                        <div>
                            <span class="text-xs font-bold text-slate-900 block leading-tight">Select Existing Client</span>
                            <span class="text-[10px] text-slate-500">Autofill contact details, site address, and utility tariff rate.</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <select id="quoteClientSelector" onchange="onSelectClientForQuote(this.value)" class="w-full sm:w-64 px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 shadow-2xs cursor-pointer">
                            <option value="">-- Select Client --</option>
                            <?php foreach ($clientsCatalog as $cli): ?>
                                <option value="<?php echo $cli['id']; ?>">
                                    <?php echo htmlspecialchars($cli['client_name']) . ' (' . htmlspecialchars($cli['client_code']) . ')'; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" id="clearClientAutofillBtn" onclick="clearClientAutofill()" class="hidden px-2.5 py-1.5 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold transition-colors btn-press shrink-0" title="Clear Autofill">
                            Clear
                        </button>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Client Full Name / Company <span class="text-red-500">*</span></label>
                        <input type="text" name="client_name" id="qFormClientName" required placeholder="e.g. Dr. Antonio Cruz" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Contact Phone</label>
                        <input type="text" name="client_phone" id="qFormClientPhone" placeholder="0917-000-0000" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 font-mono outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Email Address</label>
                        <input type="email" name="client_email" id="qFormClientEmail" placeholder="client@gmail.com" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Site / Roof Address</label>
                        <input type="text" name="site_address" id="qFormSiteAddress" placeholder="Street, Barangay, City, Province" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                    </div>
                </div>

                <!-- Electric Bill & Utility Rate Inputs -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Monthly Electric Bill (₱)</label>
                        <div class="relative">
                            <input type="number" step="100" name="monthly_bill" id="qFormMonthlyBill" placeholder="e.g. 5000" oninput="onMonthlyBillInputChange(this.value)" class="no-spinner w-full pl-3.5 pr-24 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold font-mono text-slate-900 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea] [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                            <button type="button" onclick="autoSizeFromBillInput()" class="absolute right-1.5 top-1.5 px-2 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-[#0091ea] text-[10px] font-bold transition-colors">
                                Auto-Size
                            </button>
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-[11px] font-bold text-slate-700">Utility Tariff Provider</label>
                            <a href="utility_rates.php" target="_blank" class="text-[10px] font-bold text-[#0091ea] hover:text-blue-700 hover:underline flex items-center gap-1">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>Edit Rates</span>
                            </a>
                        </div>
                        <select name="utility_rate" id="qFormUtilityRate" onchange="onFormUtilityRateChange(this)" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                            <?php if (!empty($utilityRatesList)): ?>
                                <?php foreach ($utilityRatesList as $ur): ?>
                                    <?php $isDef = ((int)$ur['is_default'] === 1); ?>
                                    <option value="<?php echo number_format((float)$ur['total_rate_kwh'], 2, '.', ''); ?>" 
                                            data-name="<?php echo htmlspecialchars($ur['provider_name']); ?>"
                                            data-export="<?php echo (float)$ur['export_rate_kwh']; ?>"
                                            <?php echo $isDef ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($ur['provider_name']); ?> — ₱<?php echo number_format((float)$ur['total_rate_kwh'], 2); ?>/kWh<?php echo $isDef ? ' (Default)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="14.81" selected>NEECO II - Area 1 (Nueva Ecija) — ₱14.81/kWh (Default)</option>
                                <option value="14.78">Meralco — ₱14.78/kWh</option>
                                <option value="13.50">CEPALCO / CEC — ₱13.50/kWh</option>
                                <option value="14.90">VECO (Visayan Electric) — ₱14.90/kWh</option>
                                <option value="12.00">Standard Grid — ₱12.00/kWh</option>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Section 2: Photovoltaic Sizing & System Topology -->
            <div class="space-y-3 pt-3 border-t border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">2</span>
                    <span class="text-xs font-black text-slate-800 uppercase tracking-wider">System Specifications</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">System Size (kWp)</label>
                        <input type="number" step="0.01" name="system_size_kwp" id="qFormKwp" value="5.00" oninput="recalcSolarMetrics()" class="no-spinner w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold font-mono text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea] [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">System Type</label>
                        <select name="system_type" id="qFormSystemType" onchange="onSystemTypeChange(this)" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                            <option value="Grid-Tied" selected>Grid-Tied Solar (No Battery)</option>
                            <option value="Hybrid Energy Storage">Hybrid Energy Storage</option>
                            <option value="Off-Grid Isolated">Off-Grid Isolated</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Target Install Date</label>
                        <input type="date" name="target_install_date" value="<?php echo date('Y-m-d', strtotime('+10 days')); ?>" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold font-mono text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea]">
                    </div>
                </div>
            </div>

            <!-- Section 3: Commercial Financial Terms -->
            <div class="space-y-3 pt-3 border-t border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">3</span>
                    <span class="text-xs font-black text-slate-800 uppercase tracking-wider">Pricing &amp; Payment Terms</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-[11px] font-bold text-slate-700">Total Contract Price (₱) <span class="text-red-500">*</span></label>
                            <button type="button" onclick="applyTargetGridCostToContract()" id="btnTargetCostHint" class="text-[10px] font-bold text-blue-700 hover:text-blue-900 bg-blue-50 hover:bg-blue-100 px-2 py-0.5 rounded-md transition-colors font-mono" title="Apply estimated benchmark cost">
                                Est. Cost: <span id="hintGridTiedPrice">₱176,000</span>
                            </button>
                        </div>
                        <input type="number" step="0.01" name="contract_amount" id="qFormContract" required value="176000.00" oninput="recalcDP(); recalcSolarMetrics();" class="no-spinner w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-black font-mono text-slate-900 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea] [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Downpayment (50%)</label>
                        <input type="number" step="0.01" name="downpayment_amount" id="qFormDP" value="88000.00" class="no-spinner w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold font-mono text-emerald-700 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea] [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                    </div>
                </div>
            </div>

            <!-- Section 4: Financial & Energy Estimates -->
            <div class="layer-inset p-4 sm:p-5 rounded-2xl border border-slate-200/90 space-y-4 bg-gradient-to-b from-white to-slate-50/60 shadow-soft-sm">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2.5 border-b border-slate-200/70">
                    <div class="flex items-center gap-2.5">
                        <span class="w-6 h-6 rounded-lg bg-emerald-600 text-white flex items-center justify-center font-mono text-xs font-black shadow-xs">4</span>
                        <div>
                            <span class="text-xs font-black text-slate-900 uppercase tracking-wider block">System Sizing &amp; Financial ROI Cockpit</span>
                            <span class="text-[10px] text-slate-500">Real-time solar yield, monthly bill reduction, and payback timeline calibrated to Philippine irradiance.</span>
                        </div>
                    </div>
                    <span id="cockpitStandardBadge" class="craft-badge-blue text-[10.5px] font-bold font-mono self-start sm:self-auto px-2.5 py-1 rounded-lg">
                        Grid-Tied: ₱14.81/kWh &bull; 4.6 PSH &bull; 80% PR &bull; 95% Yield
                    </span>
                </div>

                <!-- Primary Financial & Generation Metrics Grid -->
                <div class="grid grid-cols-2 lg:grid-cols-5 gap-2.5 text-xs">
                    <!-- 1. Daily Harvest -->
                    <div class="bg-white p-3 rounded-xl border border-amber-200/90 shadow-2xs col-span-2 sm:col-span-1 flex flex-col justify-between">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[10px] font-bold text-amber-700 uppercase tracking-wider flex items-center gap-1 font-mono">
                                <span>☀️</span> Daily Harvest
                            </span>
                            <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                        </div>
                        <div id="previewDailyHarvest" class="text-sm sm:text-base font-black text-amber-900 font-mono tracking-tight tabular-nums mt-0.5">15 - 25 kWh/day</div>
                        <span class="text-[9.5px] text-slate-400 font-mono mt-1 block">est. daily PV yield</span>
                    </div>

                    <!-- 2. Monthly Savings -->
                    <div class="bg-white p-3 rounded-xl border border-emerald-200/90 shadow-2xs flex flex-col justify-between">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider font-mono">Monthly Savings</span>
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        </div>
                        <div id="previewMonthlySavings" class="text-sm sm:text-base font-black text-emerald-800 font-mono tracking-tight tabular-nums mt-0.5">₱8,030.00</div>
                        <span class="text-[9.5px] text-slate-400 font-mono mt-1 block">est. bill offset / mo</span>
                    </div>

                    <!-- 3. Annual Savings -->
                    <div class="bg-white p-3 rounded-xl border border-emerald-200/90 shadow-2xs flex flex-col justify-between">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider font-mono">Annual Savings</span>
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        </div>
                        <div id="previewAnnualSavings" class="text-sm sm:text-base font-black text-emerald-800 font-mono tracking-tight tabular-nums mt-0.5">₱96,360.00</div>
                        <span class="text-[9.5px] text-slate-400 font-mono mt-1 block">per year in savings</span>
                    </div>

                    <!-- 4. Payback Period (ROI) -->
                    <div class="bg-white p-3 rounded-xl border border-sky-200/90 shadow-2xs flex flex-col justify-between">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[10px] font-bold text-sky-700 uppercase tracking-wider font-mono">Payback (ROI)</span>
                            <span id="previewPaybackBadge" class="px-1.5 py-0.2 rounded bg-sky-100 text-sky-800 text-[9px] font-black uppercase font-mono">Fast ROI</span>
                        </div>
                        <div id="previewPayback" class="text-sm sm:text-base font-black text-[#0091ea] font-mono tracking-tight tabular-nums mt-0.5">1.8 yrs</div>
                        <span class="text-[9.5px] text-slate-400 font-mono mt-1 block">break-even timeline</span>
                    </div>

                    <!-- 5. Annual Output MWh -->
                    <div class="bg-white p-3 rounded-xl border border-slate-200/90 shadow-2xs col-span-2 lg:col-span-1 flex flex-col justify-between">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider font-mono">Annual Output</span>
                            <span class="w-2 h-2 rounded-full bg-blue-400"></span>
                        </div>
                        <div id="previewAnnualOutput" class="text-sm sm:text-base font-black text-slate-900 font-mono tracking-tight tabular-nums mt-0.5">8.0 MWh</div>
                        <span class="text-[9.5px] text-slate-400 font-mono mt-1 block">total clean harvest/yr</span>
                    </div>
                </div>

                <!-- Secondary Strip: 20-Year Lifetime Horizon & Environmental Matrix -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 pt-1">
                    <!-- Left: 20-Year Horizon Callout -->
                    <div class="md:col-span-5 bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 text-white p-3 rounded-xl border border-slate-700/80 flex items-center justify-between shadow-2xs">
                        <div>
                            <span class="text-[9.5px] font-mono text-slate-300 uppercase tracking-wider block">20-Year Lifetime Net Return</span>
                            <div class="flex items-baseline gap-2 mt-0.5">
                                <span id="preview20YSavings" class="text-base font-black text-emerald-400 font-mono tabular-nums">₱1,751,200</span>
                                <span id="previewRoiPercent" class="text-xs font-bold text-blue-300 font-mono tabular-nums bg-white/10 px-1.5 py-0.2 rounded">995% ROI</span>
                            </div>
                        </div>
                        <span class="text-2xl opacity-80 shrink-0">📈</span>
                    </div>

                    <!-- Right: Environmental Sustainability Metrics -->
                    <div class="md:col-span-7 grid grid-cols-3 gap-2 text-xs">
                        <div class="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200/80 shadow-2xs">
                            <span class="text-lg shrink-0">🍃</span>
                            <div class="min-w-0">
                                <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none font-mono truncate">CO2 Avoided</span>
                                <span id="previewCO2" class="text-xs font-black text-slate-900 font-mono block mt-0.5 truncate">5.7t / yr</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200/80 shadow-2xs">
                            <span class="text-lg shrink-0">🏭</span>
                            <div class="min-w-0">
                                <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none font-mono truncate">Coal Saved</span>
                                <span id="previewCoal" class="text-xs font-black text-slate-900 font-mono block mt-0.5 truncate">64.2t</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200/80 shadow-2xs">
                            <span class="text-lg shrink-0">🌲</span>
                            <div class="min-w-0">
                                <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none font-mono truncate">Trees Planted</span>
                                <span id="previewTrees" class="text-xs font-black text-emerald-700 font-mono block mt-0.5 truncate">262 / yr</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 5: Primary Equipment -->
            <div class="space-y-3 pt-3 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">5</span>
                        <span class="text-xs font-black text-slate-800 uppercase tracking-wider">Primary Equipment</span>
                    </div>
                    <span class="craft-badge-neutral text-[10px] font-mono font-bold">
                        Inventory Linked
                    </span>
                </div>

                <div id="coreHardwareGrid" class="grid grid-cols-1 md:grid-cols-2 gap-3 transition-all">
                    <!-- 1. Solar PV Panel -->
                    <div class="bg-slate-50 p-3 rounded-2xl border border-slate-200/90 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-blue-500"></span> Solar Panel
                            </label>
                            <span id="panelBrandBadge" class="craft-badge-blue text-[9px] font-bold uppercase tracking-wider">
                                Seraphim
                            </span>
                        </div>
                        <select name="panel_select" id="qFormPanelSelect" onchange="onPanelSelectChange(this)" class="w-full px-2.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <optgroup label="Warehouse Inventory (In Stock)">
                                <?php foreach ($panelInventory as $p): ?>
                                    <?php 
                                        $pBrand = inferBrandFromText($p['item_name'], $p['supplier_name'] ?? '');
                                        if (empty($pBrand)) $pBrand = 'Seraphim';
                                    ?>
                                    <option value="<?php echo htmlspecialchars($p['item_name']); ?>" 
                                            data-brand="<?php echo htmlspecialchars($pBrand); ?>" 
                                            data-id="<?php echo $p['id']; ?>"
                                            data-cost="<?php echo $p['cost']; ?>"
                                            data-price="<?php echo $p['unit_price']; ?>"
                                            data-barcode="<?php echo htmlspecialchars($p['barcode'] ?? ''); ?>"
                                            data-stock="<?php echo (int)$p['quantity']; ?>">
                                        📦 <?php echo htmlspecialchars($p['item_name']); ?> (Stock: <?php echo (int)$p['quantity']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="Tier-1 Solar Panels">
                                <option value="Seraphim Bi-facial 620Wp" data-brand="Seraphim" selected>Seraphim Bi-facial 620Wp</option>
                                <option value="TW Solar 580W N-Type TopCon" data-brand="TW Solar">TW Solar 580W N-Type TopCon</option>
                                <option value="Jinko Solar Tiger Pro 550W" data-brand="Jinko Solar">Jinko Solar Tiger Pro 550W</option>
                                <option value="Trina Solar Vertex 600W" data-brand="Trina Solar">Trina Solar Vertex 600W</option>
                                <option value="LONGi Hi-MO 6 Explorer 580W" data-brand="LONGi">LONGi Hi-MO 6 Explorer 580W</option>
                                <option value="Canadian Solar HiKu7 600W" data-brand="Canadian Solar">Canadian Solar HiKu7 600W</option>
                            </optgroup>
                        </select>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-bold text-slate-400">Brand Logo:</span>
                            <select name="panel_brand" id="qFormPanelBrand" onchange="onManualBrandChange('panel')" class="text-[10px] font-bold text-slate-700 bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none">
                                <option value="Seraphim">Seraphim</option>
                                <option value="TW Solar">TW Solar</option>
                                <option value="Jinko Solar">Jinko Solar</option>
                                <option value="Trina Solar">Trina Solar</option>
                                <option value="LONGi">LONGi</option>
                                <option value="Canadian Solar">Canadian Solar</option>
                                <option value="JA Solar">JA Solar</option>
                            </select>
                            <button type="button" onclick="addSelectedToBom('panel')" title="Add this panel directly to BOM" class="ml-auto text-[10px] font-bold text-[#0091ea] hover:text-blue-700 bg-blue-50 hover:bg-blue-100 px-2 py-1 rounded-lg transition-colors flex items-center gap-1 btn-press">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                + BOM
                            </button>
                        </div>
                        <input type="hidden" name="panel_model" id="qFormPanelModel" value="Seraphim Bi-facial 620Wp">
                    </div>

                    <!-- 2. Solar Inverter -->
                    <div class="bg-slate-50 p-3 rounded-2xl border border-slate-200/90 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Solar Inverter
                            </label>
                            <span id="inverterBrandBadge" class="craft-badge-emerald text-[9px] font-bold uppercase tracking-wider">
                                Growatt
                            </span>
                        </div>
                        <select name="inverter_select" id="qFormInverterSelect" onchange="onInverterSelectChange(this)" class="w-full px-2.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <optgroup label="Warehouse Inventory (In Stock)">
                                <?php foreach ($inverterInventory as $inv): ?>
                                    <?php 
                                        $iBrand = inferBrandFromText($inv['item_name'], $inv['supplier_name'] ?? '');
                                        if (empty($iBrand)) $iBrand = 'Growatt';
                                    ?>
                                    <option value="<?php echo htmlspecialchars($inv['item_name']); ?>" 
                                            data-brand="<?php echo htmlspecialchars($iBrand); ?>" 
                                            data-id="<?php echo $inv['id']; ?>"
                                            data-cost="<?php echo $inv['cost']; ?>"
                                            data-price="<?php echo $inv['unit_price']; ?>"
                                            data-barcode="<?php echo htmlspecialchars($inv['barcode'] ?? ''); ?>"
                                            data-stock="<?php echo (int)$inv['quantity']; ?>">
                                        📦 <?php echo htmlspecialchars($inv['item_name']); ?> (Stock: <?php echo (int)$inv['quantity']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="Growatt Hybrid Inverters (Official Hybrid Packages)">
                                <option value="Growatt 3kW Hybrid Inverter" data-brand="Growatt">Growatt 3kW Hybrid Inverter (3kW Package)</option>
                                <option value="Growatt 6kW Hybrid Inverter" data-brand="Growatt" selected>Growatt 6kW Hybrid Inverter (6kW Package)</option>
                                <option value="Growatt 8kW Hybrid Inverter" data-brand="Growatt">Growatt 8kW Hybrid Inverter (8kW Package)</option>
                                <option value="Growatt 12kW Hybrid Inverter" data-brand="Growatt">Growatt 12kW Hybrid Inverter (12kW Package)</option>
                                <option value="Growatt 18kW Hybrid Inverter" data-brand="Growatt">Growatt 18kW Hybrid Inverter (18kW Package)</option>
                            </optgroup>
                            <optgroup label="Tier-1 Solar Inverters">
                                <option value="Growatt MIN 6000 TL-X" data-brand="Growatt">Growatt MIN 6000 TL-X</option>
                                <option value="Growatt 8000 Hybrid Inverter" data-brand="Growatt">Growatt 8000 Hybrid Inverter</option>
                                <option value="Deye 10kW Hybrid Inverter" data-brand="Deye">Deye 10kW Hybrid Inverter</option>
                                <option value="Huawei SUN2000-6KTL-L1" data-brand="Huawei">Huawei SUN2000-6KTL-L1</option>
                                <option value="Sungrow SG5.0RS Single Phase" data-brand="Sungrow">Sungrow SG5.0RS</option>
                                <option value="Solis 5kW 5G Grid-Tied" data-brand="Solis">Solis 5kW 5G</option>
                                <option value="GoodWe 5000-EH Hybrid" data-brand="GoodWe">GoodWe 5000-EH Hybrid</option>
                                <option value="SMA Sunny Boy 5.0" data-brand="SMA">SMA Sunny Boy 5.0</option>
                            </optgroup>
                        </select>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-bold text-slate-400">Brand Logo:</span>
                            <select name="inverter_brand" id="qFormInverterBrand" onchange="onManualBrandChange('inverter')" class="text-[10px] font-bold text-slate-700 bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none">
                                <option value="Growatt">Growatt</option>
                                <option value="Deye">Deye</option>
                                <option value="Huawei">Huawei</option>
                                <option value="Sungrow">Sungrow</option>
                                <option value="Solis">Solis</option>
                                <option value="GoodWe">GoodWe</option>
                                <option value="SMA">SMA</option>
                            </select>
                            <button type="button" onclick="addSelectedToBom('inverter')" title="Add this inverter directly to BOM" class="ml-auto text-[10px] font-bold text-emerald-700 hover:text-emerald-800 bg-emerald-50 hover:bg-emerald-100 px-2 py-1 rounded-lg transition-colors flex items-center gap-1 btn-press">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                + BOM
                            </button>
                        </div>
                        <input type="hidden" name="inverter_model" id="qFormInverterModel" value="Growatt 6kW Hybrid Inverter">
                    </div>

                    <!-- 3. Solar Battery (Only shown for Hybrid & Off-Grid) -->
                    <div id="batterySectionContainer" class="bg-slate-50 p-3 rounded-2xl border border-slate-200/90 space-y-2" style="display: none;">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-purple-500"></span> Solar Battery
                            </label>
                            <span id="batteryBrandBadge" class="craft-badge-amber text-[9px] font-bold uppercase tracking-wider">
                                None
                            </span>
                        </div>
                        <select name="battery_select" id="qFormBatterySelect" onchange="onBatterySelectChange(this)" class="w-full px-2.5 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                            <option value="None (Grid-Tied)" data-brand="None" selected>None (Grid-Tied / No Battery)</option>
                            <optgroup label="Warehouse Inventory (In Stock)">
                                <?php foreach ($batteryInventory as $b): ?>
                                    <?php 
                                        $bBrand = inferBrandFromText($b['item_name'], $b['supplier_name'] ?? '');
                                        if (empty($bBrand)) $bBrand = 'Seraphim';
                                    ?>
                                    <option value="<?php echo htmlspecialchars($b['item_name']); ?>" 
                                            data-brand="<?php echo htmlspecialchars($bBrand); ?>" 
                                            data-id="<?php echo $b['id']; ?>"
                                            data-cost="<?php echo $b['cost']; ?>"
                                            data-price="<?php echo $b['unit_price']; ?>"
                                            data-barcode="<?php echo htmlspecialchars($b['barcode'] ?? ''); ?>"
                                            data-stock="<?php echo (int)$b['quantity']; ?>">
                                        📦 <?php echo htmlspecialchars($b['item_name']); ?> (Stock: <?php echo (int)$b['quantity']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="Centrener LiFePO4 (Official Hybrid Packages)">
                                <option value="Centrener 25.6V 200Ah LiFePO4 Battery" data-brand="Centrener">Centrener 25.6V 200Ah Battery (3kW Package - 5.12kWh)</option>
                                <option value="Centrener 51.2V 300Ah LiFePO4 Battery" data-brand="Centrener">Centrener 51.2V 300Ah Battery (6kW/8kW Package - 15.36kWh)</option>
                                <option value="Centrener 51.2V 324Ah LiFePO4 Battery" data-brand="Centrener">Centrener 51.2V 324Ah Battery (12kW/18kW Package - 16.58kWh)</option>
                            </optgroup>
                            <optgroup label="Tier-1 Energy Storage Batteries">
                                <option value="Centrener 5.12kWh LiFePO4 Battery" data-brand="Centrener">Centrener 5.12kWh LiFePO4</option>
                                <option value="Growatt ARK 5.12kWh LiFePO4" data-brand="Growatt">Growatt ARK 5.12kWh</option>
                                <option value="Seraphim 5.12kWh ESS Battery" data-brand="Seraphim">Seraphim 5.12kWh ESS</option>
                                <option value="Deye 5.12kWh LiFePO4 Battery" data-brand="Deye">Deye 5.12kWh LiFePO4</option>
                                <option value="Pylontech US3000C 3.5kWh" data-brand="Pylontech">Pylontech US3000C 3.5kWh</option>
                                <option value="Dyness Powerbox Pro 5.12kWh" data-brand="Dyness">Dyness Powerbox Pro 5.12kWh</option>
                                <option value="Huawei LUNA2000 5kWh Smart ESS" data-brand="Huawei">Huawei LUNA2000 5kWh</option>
                                <option value="Felicity Solar 5kWh LiFePO4" data-brand="Felicity Solar">Felicity Solar 5kWh</option>
                            </optgroup>
                        </select>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-bold text-slate-400">Brand Logo:</span>
                            <select name="battery_brand" id="qFormBatteryBrand" onchange="onManualBrandChange('battery')" class="text-[10px] font-bold text-slate-700 bg-white border border-slate-200 rounded-lg px-2 py-1 outline-none">
                                <option value="None">None</option>
                                <option value="Centrener">Centrener</option>
                                <option value="Growatt">Growatt</option>
                                <option value="Seraphim">Seraphim</option>
                                <option value="Deye">Deye</option>
                                <option value="Pylontech">Pylontech</option>
                                <option value="Dyness">Dyness</option>
                                <option value="Huawei">Huawei</option>
                                <option value="Felicity Solar">Felicity Solar</option>
                            </select>
                            <button type="button" onclick="addSelectedToBom('battery')" title="Add this battery directly to BOM" class="ml-auto text-[10px] font-bold text-amber-700 hover:text-amber-800 bg-amber-50 hover:bg-amber-100 px-2 py-1 rounded-lg transition-colors flex items-center gap-1 btn-press">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                + BOM
                            </button>
                        </div>
                        <input type="hidden" name="battery_specs" id="qFormBatterySpecs" value="None (Grid-Tied)">
                    </div>
                </div>
            </div>

            <!-- Section 6: Bill of Materials & Material Readiness -->
            <div class="space-y-3 pt-3 border-t border-slate-100">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">6</span>
                        <div>
                            <span class="text-xs font-black text-slate-800 uppercase tracking-wider block">Bill of Materials &amp; Live Stock Readiness</span>
                            <span class="text-[11px] text-slate-400">Inventory availability is audited in real-time as quotation items are configured.</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <div id="qFormReadinessBadge" class="hidden px-2.5 py-1 rounded-full text-[10px] font-bold font-mono"></div>
                        <button type="button" onclick="addQuoteBomRow()" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs transition-colors flex items-center gap-1 btn-press">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                            <span>+ Add Item</span>
                        </button>
                    </div>
                </div>

                <!-- Live Material Readiness Overview Strip -->
                <div id="qFormReadinessBanner" class="p-3 rounded-xl bg-slate-100/90 border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
                    <div class="flex items-center gap-3">
                        <div class="w-28 sm:w-36">
                            <div class="flex items-center justify-between text-[10px] font-bold text-slate-600 mb-1 font-mono">
                                <span>Stock Ready</span>
                                <span id="qFormReadinessPct">100%</span>
                            </div>
                            <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                                <div id="qFormReadinessBar" class="h-full bg-emerald-500 rounded-full transition-all duration-300" style="width: 100%;"></div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 text-[11px] font-mono">
                            <span class="text-slate-600"><strong id="qFormTotalBomItems" class="text-slate-900 font-bold">0</strong> Items</span>
                            <span class="text-slate-300">&bull;</span>
                            <span class="text-emerald-700 font-bold"><strong id="qFormReadyBomItems">0</strong> In Stock</span>
                            <span class="text-slate-300">&bull;</span>
                            <span id="qFormDeficitBomSpan" class="text-slate-500"><strong id="qFormDeficitBomItems">0</strong> Deficits</span>
                        </div>
                    </div>
                    <div id="qFormDeficitNotice" class="hidden text-[10.5px] text-amber-800 bg-amber-50 px-2.5 py-1 rounded-lg border border-amber-200 font-medium">
                        ⚠️ Some items exceed warehouse stock. Replenishment will be required before conversion.
                    </div>
                </div>

                <div class="bg-slate-50 rounded-2xl p-3 border border-slate-200/90 overflow-x-auto">
                    <table class="w-full text-left text-xs min-w-[620px]">
                        <thead>
                            <tr class="text-slate-400 uppercase text-[10px] font-bold border-b border-slate-200/60 pb-1.5">
                                <th class="pb-1.5 w-5/12">Warehouse Inventory Item</th>
                                <th class="pb-1.5 w-24 text-center">Warehouse Stock</th>
                                <th class="pb-1.5 w-20 text-center">Qty Req.</th>
                                <th class="pb-1.5 w-24 text-right">Unit Cost</th>
                                <th class="pb-1.5 w-28 text-center">Readiness Status</th>
                                <th class="pb-1.5 w-8 text-center"></th>
                            </tr>
                        </thead>
                        <tbody id="quoteBomContainer" class="divide-y divide-slate-200/50">
                            <!-- Injected dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>

            </div>
            <!-- Grounded Modal Footer -->
            <div class="px-7 sm:px-8 py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex items-center justify-end gap-3 shrink-0">
                <button type="button" onclick="closeCreateQuoteModal()" class="h-10 btn-action-secondary bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Cancel
                </button>
                <button type="button" id="saveQuoteBtn" onclick="submitCreateQuoteForm()" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Save Solar Quotation</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const inventoryCatalog = <?php echo json_encode($inventoryItems); ?>;
    const clientsCatalog = <?php echo json_encode($clientsCatalog); ?>;
    let activeQuoteFilter = 'all';

    function setQuoteFilterTab(filter, btnEl) {
        activeQuoteFilter = filter;
        document.querySelectorAll('.quote-filter-btn').forEach(btn => {
            btn.classList.remove('bg-white', 'text-slate-900', 'shadow-xs', 'border', 'border-slate-200/80');
            btn.classList.add('text-slate-500', 'hover:text-slate-800');
        });
        if (btnEl) {
            btnEl.classList.remove('text-slate-500', 'hover:text-slate-800');
            btnEl.classList.add('bg-white', 'text-slate-900', 'shadow-xs', 'border', 'border-slate-200/80');
        }
        applyQuoteFilter(true);
    }

    function copyQuoteRef(ref) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(ref).then(() => {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: `Copied ${ref} to clipboard` });
                }
            }).catch(() => fallbackCopy(ref));
        } else {
            fallbackCopy(ref);
        }
    }

    function fallbackCopy(text) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        if (typeof Toast !== 'undefined') {
            Toast.fire({ icon: 'success', title: `Copied ${text} to clipboard` });
        }
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // ==========================================
    // CONVERT MODAL & PRE-CONVERSION READINESS AUDIT
    // ==========================================
    window.activeConvertReadiness = null;

    function renderConvertReadiness(r, q) {
        if (!r) return;
        window.activeConvertReadiness = r;

        // 1. Percentage & Progress Bar
        const pctText = document.getElementById('convertReadinessPctText');
        const progressBar = document.getElementById('convertReadinessProgressBar');
        const badgeContainer = document.getElementById('convertReadinessBadgeContainer');

        if (pctText) {
            pctText.textContent = `${r.readiness_pct}% Ready (${r.ready_items}/${r.total_items} items in stock)`;
            pctText.className = r.is_ready 
                ? 'font-mono text-emerald-600 font-bold' 
                : (r.readiness_pct >= 50 ? 'font-mono text-amber-600 font-bold' : 'font-mono text-rose-600 font-bold');
        }

        if (progressBar) {
            progressBar.style.width = `${r.readiness_pct}%`;
            progressBar.className = r.is_ready 
                ? 'h-full bg-emerald-500 rounded-full transition-all duration-500' 
                : (r.readiness_pct >= 50 ? 'h-full bg-amber-500 rounded-full transition-all duration-500' : 'h-full bg-rose-500 rounded-full transition-all duration-500');
        }

        if (badgeContainer) {
            if (r.is_ready) {
                badgeContainer.innerHTML = `
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 flex items-center gap-1.5 font-mono">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        <span>100% Stock Ready</span>
                    </span>
                `;
            } else {
                badgeContainer.innerHTML = `
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-500/20 text-rose-300 border border-rose-500/30 flex items-center gap-1.5 font-mono">
                        <span class="w-2 h-2 rounded-full bg-rose-400 animate-ping"></span>
                        <span>Shortfall (${r.deficit_items} items missing)</span>
                    </span>
                `;
            }
        }

        // 2. Metric Cards
        const totalItemsEl = document.getElementById('convertStatTotalItems');
        const totalUnitsEl = document.getElementById('convertStatTotalUnits');
        const readyItemsEl = document.getElementById('convertStatReadyItems');
        const deficitItemsEl = document.getElementById('convertStatDeficitItems');
        const shortfallUnitsEl = document.getElementById('convertStatShortfallUnits');
        const reorderCostEl = document.getElementById('convertStatReorderCost');

        if (totalItemsEl) totalItemsEl.textContent = r.total_items;
        if (totalUnitsEl) totalUnitsEl.textContent = `${r.total_required_units} units req.`;
        if (readyItemsEl) readyItemsEl.textContent = r.ready_items;
        if (deficitItemsEl) {
            deficitItemsEl.innerHTML = r.deficit_items > 0 
                ? `<span class="text-rose-600 font-bold font-mono">${r.deficit_items}</span>` 
                : `<span class="text-slate-400 font-mono">0</span>`;
        }
        if (shortfallUnitsEl) {
            shortfallUnitsEl.innerHTML = r.deficit_items > 0 
                ? `<span class="text-rose-600 font-medium font-mono">${r.total_shortfall_units} missing</span>` 
                : `<span class="text-emerald-600 font-medium font-mono">Full stock</span>`;
        }
        if (reorderCostEl) {
            reorderCostEl.innerHTML = r.total_shortfall_cost > 0 
                ? `<span class="text-rose-600 font-black font-mono">₱${r.total_shortfall_cost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>` 
                : `<span class="text-slate-900 font-black font-mono">₱0.00</span>`;
        }

        // 3. Shortfall Callout Banner & Purchase Orders Link
        const callout = document.getElementById('convertShortfallCallout');
        const reorderBtn = document.getElementById('convertReorderActionBtn');
        if (callout) {
            if (r.deficit_items > 0) {
                callout.classList.remove('hidden');
                if (reorderBtn && q) {
                    reorderBtn.href = `stock_analytics.php?tab=reorder&quote_ref=${encodeURIComponent(q.quote_number || '')}`;
                }
            } else {
                callout.classList.add('hidden');
            }
        }

        // 4. Audit Table Body
        const tbody = document.getElementById('convertReadinessTableBody');
        if (tbody) {
            if (r.items && r.items.length > 0) {
                let html = '';
                r.items.forEach(it => {
                    const req = parseInt(it.qty_required) || 0;
                    const stock = parseInt(it.current_stock) || 0;
                    const bal = parseInt(it.balance_after);
                    const def = parseInt(it.deficit) || 0;

                    let badgeHtml = '';
                    if (it.status === 'READY') {
                        badgeHtml = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 inline-flex items-center gap-1 font-mono"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span><span>In Stock</span></span>';
                    } else if (it.status === 'PARTIAL') {
                        badgeHtml = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 inline-flex items-center gap-1 font-mono"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span><span>Partial (-${def})</span></span>`;
                    } else if (it.status === 'OUT_OF_STOCK') {
                        badgeHtml = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 inline-flex items-center gap-1 font-mono"><span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span><span>Zero Stock</span></span>';
                    } else {
                        badgeHtml = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200 inline-flex items-center gap-1 font-mono">Uncatalogued</span>';
                    }

                    let balHtml = '';
                    if (bal < 0) {
                        balHtml = `<span class="text-rose-600 font-mono font-bold">-${Math.abs(bal)}</span>`;
                    } else {
                        balHtml = `<span class="text-emerald-700 font-mono font-bold">+${bal}</span>`;
                    }

                    let actionHtml = '';
                    if (def > 0) {
                        const supplierParam = it.supplier_id ? `&supplier_id=${it.supplier_id}` : '';
                        const itemParam = it.item_id ? `&item_id=${it.item_id}` : '';
                        actionHtml = `
                            <a href="purchase_orders.php?action=create${itemParam}&qty=${def}${supplierParam}" target="_blank" class="text-rose-600 hover:text-rose-800 font-bold text-[11px] inline-flex items-center gap-1 hover:underline whitespace-nowrap" title="Order ${def} units in Purchase Orders">
                                <svg class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>PO (+${def})</span>
                            </a>
                        `;
                    } else {
                        actionHtml = '<span class="text-emerald-600 font-mono text-[11px] inline-flex items-center gap-1">✓ Covered</span>';
                    }

                    html += `
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-2.5 px-3">
                                <div class="font-bold text-slate-900 text-xs">${escapeHtml(it.item_name)}</div>
                                <div class="text-[10px] text-slate-400 font-mono mt-0.5 flex items-center gap-1.5">
                                    <span>SKU: ${escapeHtml(it.barcode || 'N/A')}</span>
                                    <span>&bull;</span>
                                    <span class="truncate max-w-[130px]">${escapeHtml(it.supplier_name || 'Direct')}</span>
                                </div>
                            </td>
                            <td class="py-2.5 px-2.5 text-center font-mono font-bold text-slate-900 text-xs">${req}</td>
                            <td class="py-2.5 px-2.5 text-center font-mono font-bold text-xs ${stock >= req ? 'text-emerald-700' : (stock > 0 ? 'text-amber-700' : 'text-rose-600')}">${stock}</td>
                            <td class="py-2.5 px-2.5 text-center text-xs">${balHtml}</td>
                            <td class="py-2.5 px-3 text-center">${badgeHtml}</td>
                            <td class="py-2.5 px-3 text-right">${actionHtml}</td>
                        </tr>
                    `;
                });
                tbody.innerHTML = html;
            } else {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="p-6 text-center text-slate-400 italic text-xs">
                            No BOM hardware items configured on this quotation.
                        </td>
                    </tr>
                `;
            }
        }
    }

    function openConvertModal(q) {
        document.getElementById('convertQuoteId').value = q.id;
        document.getElementById('convertQuoteNum').textContent = q.quote_number;
        document.getElementById('convertClientName').textContent = q.client_name;
        document.getElementById('convertSystemSpecs').textContent = `${parseFloat(q.system_size_kwp).toFixed(2)} kWp ${q.system_type}`;
        document.getElementById('convertContractVal').textContent = `₱${parseFloat(q.contract_amount).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
        document.getElementById('convertDownpaymentVal').textContent = `₱${parseFloat(q.downpayment_amount).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
        document.getElementById('convertBalanceVal').textContent = `₱${parseFloat(q.balance_amount).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
        document.getElementById('convertPrintLink').href = `print_quotation.php?id=${q.id}`;
        
        if (q.target_install_date) {
            document.getElementById('convertInstallDate').value = q.target_install_date;
        }

        // Open modal immediately
        const modal = document.getElementById('convertModal');
        const card = document.getElementById('convertModalCard');
        modal.scrollTop = 0;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);

        // Render pre-calculated readiness data immediately for instant responsive UI
        if (q.readiness) {
            renderConvertReadiness(q.readiness, q);
        }

        // Live refresh from API to reflect any immediate warehouse changes
        fetch(`api/manage_project_flow.php?action=check_quote_readiness&quote_id=${q.id}`)
        .then(res => res.json())
        .then(data => {
            if (data.success && data.readiness) {
                renderConvertReadiness(data.readiness, q);
            }
        })
        .catch(err => {
            console.warn('Live readiness refresh error:', err);
        });
    }

    function closeConvertModal() {
        const modal = document.getElementById('convertModal');
        const card = document.getElementById('convertModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function executeConvertSubmission() {
        const btn = document.getElementById('convertSubmitBtn');
        const originalText = btn.innerHTML;
        btn.innerHTML = `
            <svg class="w-4 h-4 text-white animate-spin inline-block mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            <span>Converting to Project...</span>
        `;
        btn.disabled = true;

        const form = document.getElementById('convertProjectForm');
        const formData = new FormData(form);

        fetch('api/manage_project_flow.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeConvertModal();
                if (typeof Toast !== 'undefined') {
                    Toast.fire({
                        icon: 'success',
                        title: data.message || 'Project created successfully.'
                    });
                }
                setTimeout(() => {
                    window.location.href = 'projects.php';
                }, 1200);
            } else {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message || 'Conversion failed.' });
                } else {
                    alert(data.message || 'Conversion failed.');
                }
            }
        })
        .catch(err => {
            console.error('Conversion submission error:', err);
            if (typeof Toast !== 'undefined') {
                Toast.fire({ icon: 'error', title: 'Network or server error during conversion.' });
            }
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }

    // Submit Convert to Project Form with Safety Deficit Guard
    document.getElementById('convertProjectForm').addEventListener('submit', function(e) {
        e.preventDefault();

        // Safety Guard: Check if active quote has stock deficits
        if (window.activeConvertReadiness && window.activeConvertReadiness.deficit_items > 0) {
            const defCount = window.activeConvertReadiness.deficit_items;
            const defUnits = window.activeConvertReadiness.total_shortfall_units;
            const shortfallCost = window.activeConvertReadiness.total_shortfall_cost;
            const costFormatted = shortfallCost > 0 ? ` (Est. Reorder Cost: ₱${shortfallCost.toLocaleString('en-US', {minimumFractionDigits: 2})})` : '';

            const confirmMsg = `Warehouse stock deficit detected for this quotation!\n\n• Missing Items: ${defCount} item(s) (${defUnits} units)${costFormatted}\n\nIf you proceed, available inventory will be deducted, but the project will be staged as "Pending Material Replenishment" (Stage 1) until purchase orders are fulfilled.\n\nDo you want to proceed with conversion?`;

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Stock Deficit Warning',
                    html: `
                        <div class="text-left text-xs text-slate-600 space-y-2">
                            <p class="font-semibold text-slate-800">Warehouse stock is insufficient to fulfill this project:</p>
                            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 font-mono text-[11px] space-y-1">
                                <div>&bull; <strong>${defCount} BOM items</strong> have stock shortfalls (${defUnits} total units missing)</div>
                                ${shortfallCost > 0 ? `<div>&bull; Est. Shortfall Capital: <strong>₱${shortfallCost.toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></div>` : ''}
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Available warehouse items will be deducted safely. The project will be initialized in <strong>Stage 1 (Pending Material Replenishment)</strong>.
                            </p>
                        </div>
                    `,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#0f172a',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Yes, Convert with Backorders',
                    cancelButtonText: 'Review Stock First'
                }).then((res) => {
                    if (res.isConfirmed) {
                        executeConvertSubmission();
                    }
                });
                return;
            } else if (!confirm(confirmMsg)) {
                return;
            }
        }

        executeConvertSubmission();
    });

    // ==========================================
    // STANDARD HYBRID PACKAGES PRESETS
    // ==========================================
    const ANANEO_HYBRID_PACKAGES = {
        '3kw': {
            key: '3kw',
            name: '3kW Hybrid Solar Package',
            benchmarkBill: 5500,
            sizeKwp: 3.30,
            price: 165000.00,
            downpayment: 82500.00,
            panelsQty: 5,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt 3kW Hybrid Inverter',
            inverterBrand: 'Growatt',
            batteryModel: 'Centrener 25.6V 200Ah LiFePO4 Battery',
            batteryBrand: 'Centrener',
            batteryQty: 1,
            dailyHarvest: '8 - 13 kWh/day',
            recommended: 'Small homes • 1 bedroom unit • Basic home load needs',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '6kw': {
            key: '6kw',
            name: '6kW Hybrid Solar Package',
            benchmarkBill: 10000,
            sizeKwp: 6.20,
            price: 295000.00,
            downpayment: 147500.00,
            panelsQty: 9,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt 6kW Hybrid Inverter',
            inverterBrand: 'Growatt',
            batteryModel: 'Centrener 51.2V 300Ah LiFePO4 Battery',
            batteryBrand: 'Centrener',
            batteryQty: 1,
            dailyHarvest: '15 - 25 kWh/day',
            recommended: 'Medium-sized homes • Multiple appliances • Heavy daytime usage',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '8kw': {
            key: '8kw',
            name: '8kW Hybrid Solar Package',
            benchmarkBill: 14500,
            sizeKwp: 8.06,
            price: 360000.00,
            downpayment: 180000.00,
            panelsQty: 13,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt 8kW Hybrid Inverter',
            inverterBrand: 'Growatt',
            batteryModel: 'Centrener 51.2V 300Ah LiFePO4 Battery',
            batteryBrand: 'Centrener',
            batteryQty: 1,
            dailyHarvest: '21 - 35 kWh/day',
            recommended: 'Large homes • 3-4 room units • Office + residential setup',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '12kw': {
            key: '12kw',
            name: '12kW Hybrid Solar Package',
            benchmarkBill: 20500,
            sizeKwp: 12.40,
            price: 585000.00,
            downpayment: 292500.00,
            panelsQty: 18,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt 12kW Hybrid Inverter',
            inverterBrand: 'Growatt',
            batteryModel: 'Centrener 51.2V 324Ah LiFePO4 Battery',
            batteryBrand: 'Centrener',
            batteryQty: 2,
            dailyHarvest: '30 - 50 kWh/day',
            recommended: 'Commercial establishments • Apartment units • High-consumption homes',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '18kw': {
            key: '18kw',
            name: '18kW Hybrid Solar Package',
            benchmarkBill: 31000,
            sizeKwp: 18.60,
            price: 895000.00,
            downpayment: 447500.00,
            panelsQty: 30,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt 18kW Hybrid Inverter',
            inverterBrand: 'Growatt',
            batteryModel: 'Centrener 51.2V 324Ah LiFePO4 Battery',
            batteryBrand: 'Centrener',
            batteryQty: 3,
            dailyHarvest: '45 - 74 kWh/day',
            recommended: 'Warehouses • Commercial buildings • Large residential properties',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        }
    };

    // ==========================================
    // STANDARD GRID-TIED PACKAGES PRESETS
    // ==========================================
    const ANANEO_GRID_TIED_PACKAGES = {
        '1.5kw': {
            key: '1.5kw',
            name: '1.5kW Grid-Tied Solar Package',
            benchmarkBill: 2500,
            sizeKwp: 1.50,
            price: 54000.00,
            downpayment: 27000.00,
            panelsQty: 3,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt MIN 2500 TL-X',
            inverterBrand: 'Growatt',
            batteryModel: 'None (Grid-Tied)',
            batteryBrand: 'None',
            batteryQty: 0,
            dailyHarvest: '4 - 7 kWh/day',
            recommended: 'Compact residential • Low daytime consumption',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '3kw': {
            key: '3kw',
            name: '3kW Grid-Tied Solar Package',
            benchmarkBill: 5000,
            sizeKwp: 3.00,
            price: 107000.00,
            downpayment: 53500.00,
            panelsQty: 5,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt MIN 3000 TL-X',
            inverterBrand: 'Growatt',
            batteryModel: 'None (Grid-Tied)',
            batteryBrand: 'None',
            batteryQty: 0,
            dailyHarvest: '9 - 14 kWh/day',
            recommended: 'Standard residential • 1-2 Air Conditioners daytime',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '5kw': {
            key: '5kw',
            name: '5kW Grid-Tied Solar Package',
            benchmarkBill: 8000,
            sizeKwp: 5.00,
            price: 176000.00,
            downpayment: 88000.00,
            panelsQty: 8,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt MIN 5000 TL-X',
            inverterBrand: 'Growatt',
            batteryModel: 'None (Grid-Tied)',
            batteryBrand: 'None',
            batteryQty: 0,
            dailyHarvest: '15 - 24 kWh/day',
            recommended: 'Most popular residential • Heavy daytime air conditioning',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'Net-Metering Ready', 'Professional Installation']
        },
        '6kw': {
            key: '6kw',
            name: '6kW Grid-Tied Solar Package',
            benchmarkBill: 10000,
            sizeKwp: 6.00,
            price: 210000.00,
            downpayment: 105000.00,
            panelsQty: 10,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt MIN 6000 TL-X',
            inverterBrand: 'Growatt',
            batteryModel: 'None (Grid-Tied)',
            batteryBrand: 'None',
            batteryQty: 0,
            dailyHarvest: '18 - 29 kWh/day',
            recommended: 'Executive residences • High daytime power consumption',
            inclusions: ['Mounting Structure Kit', 'AC/DC Protection Box & Breakers', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '10kw': {
            key: '10kw',
            name: '10kW Grid-Tied Solar Package',
            benchmarkBill: 16000,
            sizeKwp: 10.00,
            price: 344000.00,
            downpayment: 172000.00,
            panelsQty: 16,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt MOD 10KTL3-X (3-Phase)',
            inverterBrand: 'Growatt',
            batteryModel: 'None (Grid-Tied)',
            batteryBrand: 'None',
            batteryQty: 0,
            dailyHarvest: '30 - 48 kWh/day',
            recommended: 'Commercial rooftops • Large estates • Commercial offices',
            inclusions: ['Mounting Structure Kit', '3-Phase AC/DC Protection Box', 'WiFi / App Monitoring Module', 'Professional Installation']
        },
        '15kw': {
            key: '15kw',
            name: '15kW Grid-Tied Solar Package',
            benchmarkBill: 25000,
            sizeKwp: 15.00,
            price: 503000.00,
            downpayment: 251500.00,
            panelsQty: 24,
            panelModel: 'Seraphim Bi-facial 620Wp',
            panelBrand: 'Seraphim',
            inverterModel: 'Growatt MID 15KTL3-X (3-Phase)',
            inverterBrand: 'Growatt',
            batteryModel: 'None (Grid-Tied)',
            batteryBrand: 'None',
            batteryQty: 0,
            dailyHarvest: '45 - 72 kWh/day',
            recommended: 'Warehouses • Commercial buildings • High-yield commercial installations',
            inclusions: ['Mounting Structure Kit', '3-Phase AC/DC Protection Box', 'WiFi / App Monitoring Module', 'Professional Installation']
        }
    };

    // Showcase Deck Tab Switcher
    let currentShowcaseTab = 'gridtied';
    function switchShowcaseDeckTab(tab) {
        currentShowcaseTab = tab;
        const gridEl = document.getElementById('deckGridTiedContainer');
        const hybridEl = document.getElementById('deckHybridContainer');
        const btnGrid = document.getElementById('deckTabBtnGridTied');
        const btnHybrid = document.getElementById('deckTabBtnHybrid');
        const badge = document.getElementById('deckActiveBadge');

        if (tab === 'gridtied') {
            if (gridEl) gridEl.classList.remove('hidden');
            if (hybridEl) hybridEl.classList.add('hidden');
            if (btnGrid) {
                btnGrid.className = 'px-3 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs';
            }
            if (btnHybrid) {
                btnHybrid.className = 'px-3 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-300 hover:text-white';
            }
            if (badge) badge.textContent = 'Grid-Tied (No Battery)';
        } else {
            if (gridEl) gridEl.classList.add('hidden');
            if (hybridEl) hybridEl.classList.remove('hidden');
            if (btnHybrid) {
                btnHybrid.className = 'px-3 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs';
            }
            if (btnGrid) {
                btnGrid.className = 'px-3 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-300 hover:text-white';
            }
            if (badge) badge.textContent = 'Turnkey Hybrid (LiFePO4 Storage)';
        }
    }

    function toggleHybridPackagesDeck() {
        const gridEl = document.getElementById('deckGridTiedContainer');
        const hybridEl = document.getElementById('deckHybridContainer');
        const textEl = document.getElementById('toggleHybridPackagesText');
        const iconEl = document.getElementById('toggleHybridPackagesIcon');
        const activeEl = currentShowcaseTab === 'gridtied' ? gridEl : hybridEl;
        if (!activeEl) return;

        const isHidden = activeEl.classList.contains('hidden');
        if (isHidden) {
            activeEl.classList.remove('hidden');
            if (textEl) textEl.textContent = 'Collapse';
            if (iconEl) iconEl.classList.remove('rotate-180');
            localStorage.setItem('ananeo_showcase_deck_collapsed', '0');
        } else {
            if (gridEl) gridEl.classList.add('hidden');
            if (hybridEl) hybridEl.classList.add('hidden');
            if (textEl) textEl.textContent = 'Expand';
            if (iconEl) iconEl.classList.add('rotate-180');
            localStorage.setItem('ananeo_showcase_deck_collapsed', '1');
        }
    }

    // Modal Preset Tab Switcher (Grid-Tied vs Hybrid)
    function switchPresetTab(tab) {
        const pGrid = document.getElementById('presetPanelGridTied');
        const pHybrid = document.getElementById('presetPanelHybrid');
        const btnGrid = document.getElementById('tabBtnGridTied');
        const btnHybrid = document.getElementById('tabBtnHybrid');

        if (tab === 'gridtied') {
            if (pGrid) pGrid.classList.remove('hidden');
            if (pHybrid) pHybrid.classList.add('hidden');
            const gIn = document.getElementById('gridCalcInput');
            if (gIn) gIn.disabled = false;
            const gSl = document.getElementById('gridCalcSlider');
            if (gSl) gSl.disabled = false;
            if (btnGrid) {
                btnGrid.className = 'px-3 py-1 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs';
            }
            if (btnHybrid) {
                btnHybrid.className = 'px-3 py-1 rounded-lg text-xs font-bold transition-all text-slate-300 hover:text-white';
            }
        } else {
            if (pGrid) pGrid.classList.add('hidden');
            if (pHybrid) pHybrid.classList.remove('hidden');
            const gIn = document.getElementById('gridCalcInput');
            if (gIn) gIn.disabled = true;
            const gSl = document.getElementById('gridCalcSlider');
            if (gSl) gSl.disabled = true;
            if (btnHybrid) {
                btnHybrid.className = 'px-3 py-1 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs';
            }
            if (btnGrid) {
                btnGrid.className = 'px-3 py-1 rounded-lg text-xs font-bold transition-all text-slate-300 hover:text-white';
            }
        }
    }

    // ==========================================
    // ONLINE SIZER ENGINE (ananeo.com.ph/calculator)
    // Core Mathematical Formulas for Grid-Tied Systems
    // ==========================================
    let gridCalcMode = 'bill'; // 'bill' or 'kwh'

    function setGridCalcMode(mode) {
        gridCalcMode = mode;
        const bBtn = document.getElementById('calcModeBillBtn');
        const kBtn = document.getElementById('calcModeKwhBtn');
        const label = document.getElementById('calcInputLabel');
        const unit = document.getElementById('calcInputUnit');
        const input = document.getElementById('gridCalcInput');
        const slider = document.getElementById('gridCalcSlider');
        const rate = parseFloat(document.getElementById('gridCalcUtility')?.value || 14.81);

        if (mode === 'bill') {
            if (bBtn) bBtn.className = 'px-2 py-0.5 rounded-md font-bold bg-white text-slate-900';
            if (kBtn) kBtn.className = 'px-2 py-0.5 rounded-md font-bold text-slate-400 hover:text-white';
            if (label) label.textContent = 'Monthly Electric Bill (₱)';
            if (unit) unit.textContent = 'PHP';
            if (slider) {
                slider.min = '2000';
                slider.max = '80000';
                slider.step = '500';
                const curKwh = parseFloat(input?.value || 338);
                const newBill = Math.round(curKwh * rate);
                if (input) input.value = newBill;
                slider.value = newBill;
            }
        } else {
            if (kBtn) kBtn.className = 'px-2 py-0.5 rounded-md font-bold bg-white text-slate-900';
            if (bBtn) bBtn.className = 'px-2 py-0.5 rounded-md font-bold text-slate-400 hover:text-white';
            if (label) label.textContent = 'Monthly Energy Usage (kWh)';
            if (unit) unit.textContent = 'kWh';
            if (slider) {
                slider.min = '150';
                slider.max = '5500';
                slider.step = '50';
                const curBill = parseFloat(input?.value || 5000);
                const newKwh = Math.round(curBill / rate);
                if (input) input.value = newKwh;
                slider.value = newKwh;
            }
        }
        runGridCalc();
    }

    function syncGridSlider(val) {
        const input = document.getElementById('gridCalcInput');
        if (input) input.value = val;
        runGridCalc();
    }

    function calculateGridTiedFromUsage(value, mode, rate) {
        const utilityRate = parseFloat(rate) || 14.81;
        let monthlyKwh = 0;
        let monthlyBill = 0;

        if (mode === 'bill') {
            monthlyBill = Math.max(100, parseFloat(value) || 0);
            monthlyKwh = Math.round(monthlyBill / utilityRate);
        } else {
            monthlyKwh = Math.max(10, parseFloat(value) || 0);
            monthlyBill = Math.round(monthlyKwh * utilityRate);
        }

        // pvKw sizing: ceil(((monthlyKwh / 30) / (4.6 * 0.8)) / 0.5) * 0.5
        let pvKw = Math.ceil(((monthlyKwh / 30) / (4.6 * 0.8)) / 0.5) * 0.5;
        if (pvKw < 1.0) pvKw = 1.0;

        // Annual production: pvKw * 4.6 * 365 * 0.80 = pvKw * 1343.2 kWh
        const annualProduction = pvKw * 4.6 * 365 * 0.80;
        // Annual savings with 0.95 multiplier
        const annualSavings = Math.round(annualProduction * utilityRate * 0.95);
        const monthlySavings = Math.round(annualSavings / 12);

        // Back-solve target grid cost curve:
        // Clamped between 1.0 kWp and 72.5 kWp
        const clampedKw = Math.max(1.0, Math.min(72.5, pvKw));
        const targetPaybackMonths = 35 - ((clampedKw - 1.0) / (72.5 - 1.0)) * (35 - 24);
        const targetTotalCost = annualSavings * (targetPaybackMonths / 12);
        // Grid-Tied is 65% PV share
        const gridCost = Math.round((targetTotalCost * 0.65) / 1000) * 1000;
        const paybackYears = annualSavings > 0 ? (gridCost / annualSavings) : 0;

        const minDaily = Math.round(pvKw * 3.0);
        const maxDaily = Math.round(pvKw * 4.8);
        const co2Tons = (annualProduction * 0.71) / 1000;
        const coalTons = (annualProduction * 20 * 0.40) / 1000;
        const trees = Math.round((annualProduction * 0.71) / 21.8);

        return {
            monthlyBill,
            monthlyKwh,
            utilityRate,
            pvKw,
            gridCost,
            annualSavings,
            monthlySavings,
            paybackYears,
            annualProduction,
            minDaily,
            maxDaily,
            co2Tons,
            coalTons,
            trees
        };
    }

    function runGridCalc() {
        const inputVal = document.getElementById('gridCalcInput')?.value || 5000;
        const rateVal = document.getElementById('gridCalcUtility')?.value || 14.81;
        const res = calculateGridTiedFromUsage(inputVal, gridCalcMode, rateVal);

        const hint = document.getElementById('gridCalcEquivalentHint');
        if (hint) {
            if (gridCalcMode === 'bill') {
                hint.textContent = `≈ ${res.monthlyKwh.toLocaleString()} kWh/month`;
            } else {
                hint.textContent = `≈ ₱${res.monthlyBill.toLocaleString()}/month`;
            }
        }

        const kwpEl = document.getElementById('gridCalcKwp');
        if (kwpEl) kwpEl.textContent = `${res.pvKw.toFixed(1)} kWp`;

        const panelCount = Math.ceil((res.pvKw * 1000) / 620);
        const panelsHint = document.getElementById('gridCalcPanelsHint');
        if (panelsHint) panelsHint.textContent = `(${panelCount} panels)`;

        const costEl = document.getElementById('gridCalcCost');
        if (costEl) costEl.textContent = `₱${res.gridCost.toLocaleString()}`;

        const monthlySavEl = document.getElementById('gridCalcMonthlySav');
        if (monthlySavEl) monthlySavEl.textContent = `₱${res.monthlySavings.toLocaleString()} / mo`;

        const savEl = document.getElementById('gridCalcAnnualSav');
        if (savEl) savEl.textContent = `₱${res.annualSavings.toLocaleString()} / yr`;

        const payEl = document.getElementById('gridCalcPayback');
        if (payEl) payEl.textContent = `${res.paybackYears.toFixed(1)} years`;

        // Sync slider
        const slider = document.getElementById('gridCalcSlider');
        if (slider && document.activeElement !== slider) {
            slider.value = inputVal;
        }
    }

    // Apply the Modal Online Calculator Result to the Form Fields
    function applyGridCalculatorResult() {
        const inputVal = document.getElementById('gridCalcInput')?.value || 5000;
        const rateVal = document.getElementById('gridCalcUtility')?.value || 14.81;
        const res = calculateGridTiedFromUsage(inputVal, gridCalcMode, rateVal);

        // 1. Sizing & Topology
        const kwpEl = document.getElementById('qFormKwp');
        if (kwpEl) kwpEl.value = res.pvKw.toFixed(2);

        const sysTypeEl = document.getElementById('qFormSystemType');
        if (sysTypeEl) {
            sysTypeEl.value = 'Grid-Tied';
            onSystemTypeChange(sysTypeEl);
        }

        // 2. Financial Terms
        const contractEl = document.getElementById('qFormContract');
        if (contractEl) contractEl.value = res.gridCost.toFixed(2);

        const dpEl = document.getElementById('qFormDP');
        if (dpEl) dpEl.value = (res.gridCost * 0.5).toFixed(2);

        // 3. Client details sync
        const billEl = document.getElementById('qFormMonthlyBill');
        if (billEl) billEl.value = res.monthlyBill;

        const rateSelect = document.getElementById('qFormUtilityRate');
        if (rateSelect) {
            rateSelect.value = res.utilityRate.toFixed(2);
        }

        // 4. Equipment Dropdown
        const invSelect = document.getElementById('qFormInverterSelect');
        if (invSelect) {
            let targetInv = 'Growatt MIN 5000 TL-X';
            if (res.pvKw <= 2.5) targetInv = 'Growatt MIN 2500 TL-X';
            else if (res.pvKw <= 4.0) targetInv = 'Growatt MIN 3000 TL-X';
            else if (res.pvKw <= 5.5) targetInv = 'Growatt MIN 5000 TL-X';
            else if (res.pvKw <= 7.0) targetInv = 'Growatt MIN 6000 TL-X';
            else if (res.pvKw <= 11.0) targetInv = 'Growatt MOD 10KTL3-X (3-Phase)';
            else targetInv = 'Growatt MID 15KTL3-X (3-Phase)';

            let matched = false;
            for (let i = 0; i < invSelect.options.length; i++) {
                if (invSelect.options[i].value.includes(targetInv) || invSelect.options[i].value === targetInv) {
                    invSelect.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched) {
                const opt = new Option(targetInv, targetInv);
                opt.setAttribute('data-brand', 'Growatt');
                invSelect.add(opt);
                invSelect.value = targetInv;
            }
            onInverterSelectChange(invSelect);
        }

        // 5. Pre-fill BOM Table
        const bomContainer = document.getElementById('quoteBomContainer');
        if (bomContainer) {
            bomContainer.innerHTML = '';
            const panelQty = Math.ceil((res.pvKw * 1000) / 620);
            addQuoteBomRow('', `Seraphim Bi-facial 620Wp Solar Panels (${res.pvKw.toFixed(1)} kWp)`, panelQty, 0);
            addQuoteBomRow('', document.getElementById('qFormInverterModel')?.value || 'Growatt Grid-Tied Inverter', 1, 0);
            addQuoteBomRow('', 'Mounting Structure Aluminum Rail & L-Footing Kit', 1, 0);
            addQuoteBomRow('', 'AC/DC Pre-Wired Protection Box & Safety Breakers', 1, 0);
            addQuoteBomRow('', 'WiFi / Cloud App Monitoring Module', 1, 0);
            addQuoteBomRow('', 'Professional Solar Installation, Testing & Commissioning', 1, 0);
        }

        // Highlight preset buttons
        document.querySelectorAll('.preset-grid-btn').forEach(b => {
            b.classList.remove('bg-[#0091ea]', 'text-white', 'ring-2', 'ring-blue-400');
            b.classList.add('bg-white/10');
        });

        // 6. Recalculate Metrics
        recalcSolarMetrics();

        if (typeof Toast !== 'undefined') {
            Toast.fire({
                icon: 'success',
                title: `Applied ${res.pvKw.toFixed(1)} kWp Grid-Tied calculation (₱${res.gridCost.toLocaleString()})!`
            });
        }
    }

    // Apply Standard Grid-Tied Turnkey Package Preset
    function applyGridTiedPackagePreset(pkgKey) {
        const pkg = ANANEO_GRID_TIED_PACKAGES[pkgKey];
        if (!pkg) return;

        // 1. Sizing & Topology
        const kwpEl = document.getElementById('qFormKwp');
        if (kwpEl) kwpEl.value = pkg.sizeKwp.toFixed(2);

        const sysTypeEl = document.getElementById('qFormSystemType');
        if (sysTypeEl) {
            sysTypeEl.value = 'Grid-Tied';
            onSystemTypeChange(sysTypeEl);
        }

        // 2. Financial Terms
        const contractEl = document.getElementById('qFormContract');
        if (contractEl) contractEl.value = pkg.price.toFixed(2);

        const dpEl = document.getElementById('qFormDP');
        if (dpEl) dpEl.value = pkg.downpayment.toFixed(2);

        // 2b. Automatically fill matching Monthly Electric Bill and sync modal online sizer
        if (pkg.benchmarkBill) {
            const billEl = document.getElementById('qFormMonthlyBill');
            if (billEl) billEl.value = pkg.benchmarkBill;
            const gInput = document.getElementById('gridCalcInput');
            if (gInput) gInput.value = pkg.benchmarkBill;
            const gSlider = document.getElementById('gridCalcSlider');
            if (gSlider) gSlider.value = pkg.benchmarkBill;
            runGridCalc();
        }

        // 3. Equipment: Inverter
        const invSelect = document.getElementById('qFormInverterSelect');
        if (invSelect) {
            let matched = false;
            for (let i = 0; i < invSelect.options.length; i++) {
                if (invSelect.options[i].value.includes(pkg.inverterModel) || invSelect.options[i].value === pkg.inverterModel) {
                    invSelect.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched) {
                const opt = new Option(pkg.inverterModel, pkg.inverterModel);
                opt.setAttribute('data-brand', 'Growatt');
                invSelect.add(opt);
                invSelect.value = pkg.inverterModel;
            }
            onInverterSelectChange(invSelect);
        }

        // 4. Equipment: Battery None
        const batSelect = document.getElementById('qFormBatterySelect');
        if (batSelect) {
            batSelect.value = 'None (Grid-Tied)';
            onBatterySelectChange(batSelect);
        }

        // 5. BOM Table
        const bomContainer = document.getElementById('quoteBomContainer');
        if (bomContainer) {
            bomContainer.innerHTML = '';
            addQuoteBomRow('', `Seraphim Bi-facial 620Wp Solar Panels (${pkg.sizeKwp} kWp)`, pkg.panelsQty, 0);
            addQuoteBomRow('', pkg.inverterModel, 1, 0);
            addQuoteBomRow('', 'Mounting Structure Aluminum Rail & L-Footing Kit', 1, 0);
            addQuoteBomRow('', 'AC/DC Pre-Wired Protection Box & Safety Breakers', 1, 0);
            addQuoteBomRow('', 'WiFi / Cloud App Monitoring Module', 1, 0);
            addQuoteBomRow('', 'Professional Solar Installation, Testing & Commissioning', 1, 0);
        }

        // 6. Highlight active preset button
        document.querySelectorAll('.preset-grid-btn').forEach(btn => {
            btn.classList.remove('bg-[#0091ea]', 'text-white', 'ring-2', 'ring-blue-400');
            btn.classList.add('bg-white/10');
        });
        const activeBtn = document.getElementById(`btnPresetGrid${pkgKey.replace('.', '_')}`) || document.getElementById(`btnPresetGrid${pkgKey}`);
        if (activeBtn) {
            activeBtn.classList.remove('bg-white/10');
            activeBtn.classList.add('bg-[#0091ea]', 'text-white', 'ring-2', 'ring-blue-400');
        }

        // 7. Recalculate Metrics
        recalcSolarMetrics();

        if (typeof Toast !== 'undefined') {
            Toast.fire({
                icon: 'success',
                title: `Loaded ${pkg.name} (₱${pkg.price.toLocaleString()}) preset!`
            });
        }
    }

    // Auto-size from Monthly Bill in Section 1
    function onMonthlyBillInputChange(val) {
        const rate = parseFloat(document.getElementById('qFormUtilityRate')?.value || 14.81);
        const res = calculateGridTiedFromUsage(val, 'bill', rate);
        const hintEl = document.getElementById('hintGridTiedPrice');
        if (hintEl) hintEl.textContent = `₱${res.gridCost.toLocaleString()}`;
    }

    function autoSizeFromBillInput() {
        const billVal = parseFloat(document.getElementById('qFormMonthlyBill')?.value || 0);
        const rate = parseFloat(document.getElementById('qFormUtilityRate')?.value || 14.81);
        if (!billVal || billVal <= 0) {
            if (typeof Toast !== 'undefined') {
                Toast.fire({ icon: 'info', title: 'Please enter a monthly electric bill amount first.' });
            }
            return;
        }

        const res = calculateGridTiedFromUsage(billVal, 'bill', rate);
        const kwpEl = document.getElementById('qFormKwp');
        if (kwpEl) kwpEl.value = res.pvKw.toFixed(2);

        const sysTypeEl = document.getElementById('qFormSystemType');
        if (sysTypeEl && sysTypeEl.value === 'Grid-Tied') {
            const contractEl = document.getElementById('qFormContract');
            if (contractEl) contractEl.value = res.gridCost.toFixed(2);
            recalcDP();
        }

        recalcSolarMetrics();
        if (typeof Toast !== 'undefined') {
            Toast.fire({
                icon: 'success',
                title: `Auto-sized to ${res.pvKw.toFixed(1)} kWp from ₱${billVal.toLocaleString()} bill!`
            });
        }
    }

    function onFormUtilityRateChange(sel) {
        const gUtil = document.getElementById('gridCalcUtility');
        if (gUtil && sel) {
            gUtil.value = sel.value;
            runGridCalc();
        }
        recalcSolarMetrics();
    }

    function applyTargetGridCostToContract() {
        const kwp = parseFloat(document.getElementById('qFormKwp')?.value || 5.0);
        const rate = parseFloat(document.getElementById('qFormUtilityRate')?.value || 14.81);
        const annualOutput = kwp * 4.6 * 365 * 0.80;
        const annualSavings = Math.round(annualOutput * rate * 0.95);
        const clampedKw = Math.max(1.0, Math.min(72.5, kwp));
        const targetPaybackMonths = 35 - ((clampedKw - 1.0) / (72.5 - 1.0)) * (35 - 24);
        const targetTotalCost = annualSavings * (targetPaybackMonths / 12);
        const targetGridCost = Math.round((targetTotalCost * 0.65) / 1000) * 1000;

        const contractEl = document.getElementById('qFormContract');
        if (contractEl) contractEl.value = targetGridCost.toFixed(2);
        recalcDP();
        recalcSolarMetrics();

        if (typeof Toast !== 'undefined') {
            Toast.fire({
                icon: 'success',
                title: `Applied benchmark target cost: ₱${targetGridCost.toLocaleString()}`
            });
        }
    }

    // Apply Hybrid Package Preset to the Modal Form
    function applyHybridPackagePreset(pkgKey) {
        const pkg = ANANEO_HYBRID_PACKAGES[pkgKey];
        if (!pkg) return;

        // 1. System Sizing & Topology
        const kwpEl = document.getElementById('qFormKwp');
        if (kwpEl) kwpEl.value = pkg.sizeKwp.toFixed(2);

        const sysTypeEl = document.getElementById('qFormSystemType');
        if (sysTypeEl) {
            sysTypeEl.value = 'Hybrid Energy Storage';
            onSystemTypeChange(sysTypeEl);
        }

        // 2. Financial Terms (Flyer Pricing & 50% DP)
        const contractEl = document.getElementById('qFormContract');
        if (contractEl) contractEl.value = pkg.price.toFixed(2);

        const dpEl = document.getElementById('qFormDP');
        if (dpEl) dpEl.value = pkg.downpayment.toFixed(2);

        // 2b. Automatically fill matching Monthly Electric Bill
        if (pkg.benchmarkBill) {
            const billEl = document.getElementById('qFormMonthlyBill');
            if (billEl) billEl.value = pkg.benchmarkBill;
        }

        // 3. Solar Inverter: Select Growatt model
        const invSelect = document.getElementById('qFormInverterSelect');
        if (invSelect) {
            let matched = false;
            for (let i = 0; i < invSelect.options.length; i++) {
                if (invSelect.options[i].value.includes(pkg.inverterModel) || invSelect.options[i].value === pkg.inverterModel) {
                    invSelect.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched) {
                const opt = new Option(pkg.inverterModel, pkg.inverterModel);
                opt.setAttribute('data-brand', 'Growatt');
                invSelect.add(opt);
                invSelect.value = pkg.inverterModel;
            }
            onInverterSelectChange(invSelect);
        }

        // 4. Solar Battery: Select Centrener model
        const batSelect = document.getElementById('qFormBatterySelect');
        if (batSelect) {
            let matched = false;
            for (let i = 0; i < batSelect.options.length; i++) {
                if (batSelect.options[i].value.includes(pkg.batteryModel) || batSelect.options[i].value === pkg.batteryModel) {
                    batSelect.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched) {
                const opt = new Option(pkg.batteryModel, pkg.batteryModel);
                opt.setAttribute('data-brand', 'Centrener');
                batSelect.add(opt);
                batSelect.value = pkg.batteryModel;
            }
            onBatterySelectChange(batSelect);
        }

        // 5. Pre-fill Bill of Materials (BOM) Table
        const bomContainer = document.getElementById('quoteBomContainer');
        if (bomContainer) {
            bomContainer.innerHTML = '';
            // a. Solar Panels
            addQuoteBomRow('', `High Efficiency Mono-PERC Solar Panels (${pkg.sizeKwp} kWp)`, pkg.panelsQty, 0);
            // b. Inverter
            addQuoteBomRow('', pkg.inverterModel, 1, 0);
            // c. Battery
            addQuoteBomRow('', pkg.batteryModel, pkg.batteryQty, 0);
            // d. Standard Inclusions
            addQuoteBomRow('', 'Mounting Structure Aluminum Rail & L-Footing Kit', 1, 0);
            addQuoteBomRow('', 'AC/DC Pre-Wired Protection Box & Safety Breakers', 1, 0);
            addQuoteBomRow('', 'WiFi / Cloud App Monitoring Module', 1, 0);
            addQuoteBomRow('', 'Professional Solar Installation, Testing & Commissioning', 1, 0);
        }

        // 6. Highlight active preset button
        document.querySelectorAll('.preset-hybrid-btn').forEach(btn => {
            btn.classList.remove('bg-[#00c853]', 'text-white', 'ring-2', 'ring-emerald-400');
            btn.classList.add('bg-white/10');
        });
        const activeBtn = document.getElementById(`btnPreset${pkgKey.toUpperCase()}`) || document.getElementById(`btnPreset${pkgKey}`);
        if (activeBtn) {
            activeBtn.classList.remove('bg-white/10');
            activeBtn.classList.add('bg-[#00c853]', 'text-white', 'ring-2', 'ring-emerald-400');
        }

        // 7. Recalculate ROI metrics
        recalcSolarMetrics();

        if (typeof Toast !== 'undefined') {
            Toast.fire({
                icon: 'success',
                title: `Loaded ${pkg.name} (₱${pkg.price.toLocaleString()}) preset!`
            });
        }
    }

    function clearHybridPackagePreset() {
        document.querySelectorAll('.preset-hybrid-btn').forEach(btn => {
            btn.classList.remove('bg-[#00c853]', 'text-white', 'ring-2', 'ring-emerald-400');
            btn.classList.add('bg-white/10');
        });
        const customBtn = document.getElementById('btnPresetCustom');
        if (customBtn) {
            customBtn.classList.remove('bg-white/10');
            customBtn.classList.add('bg-white/30', 'text-white', 'ring-2', 'ring-white/50');
        }
    }

    // ==========================================
    // CLIENT DIRECTORY AUTOFILL ENGINE
    // ==========================================
    function onSelectClientForQuote(clientId) {
        if (!clientId) {
            clearClientAutofill();
            return;
        }

        const client = clientsCatalog.find(c => String(c.id) === String(clientId) || c.client_name.toLowerCase() === String(clientId).toLowerCase());
        if (!client) return;

        // Sync dropdown selector and show clear button
        const selector = document.getElementById('quoteClientSelector');
        if (selector) selector.value = client.id;
        const clearBtn = document.getElementById('clearClientAutofillBtn');
        if (clearBtn) clearBtn.classList.remove('hidden');

        // 1. Autofill Client details
        const nameEl = document.getElementById('qFormClientName');
        if (nameEl) nameEl.value = client.client_name || '';

        const phoneEl = document.getElementById('qFormClientPhone');
        if (phoneEl) phoneEl.value = client.client_phone || '';

        const emailEl = document.getElementById('qFormClientEmail');
        if (emailEl) emailEl.value = client.client_email || '';

        // Site Address: combine address, city, province, postal code
        const addrParts = [client.site_address, client.city, client.province, client.postal_code].filter(Boolean);
        const fullAddr = addrParts.join(', ');
        const addrEl = document.getElementById('qFormSiteAddress');
        if (addrEl) addrEl.value = fullAddr;

        // 2. Autofill Utility Rate & Provider
        const rateVal = parseFloat(client.utility_rate || 14.81);
        const rateSelect = document.getElementById('qFormUtilityRate');
        if (rateSelect) {
            let matched = false;
            for (let i = 0; i < rateSelect.options.length; i++) {
                if (Math.abs(parseFloat(rateSelect.options[i].value) - rateVal) < 0.05) {
                    rateSelect.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched) {
                const opt = new Option(`${client.utility_provider || 'Custom Tariff'} — ₱${rateVal.toFixed(2)}/kWh`, rateVal.toFixed(2));
                rateSelect.add(opt);
                rateSelect.value = rateVal.toFixed(2);
            }
        }
        const gUtil = document.getElementById('gridCalcUtility');
        if (gUtil) gUtil.value = rateVal.toFixed(2);

        // 3. Autofill Monthly Electric Bill & Automatically Size Solar Proposal
        const bill = parseFloat(client.monthly_electric_bill || 0);
        if (bill > 0) {
            const billEl = document.getElementById('qFormMonthlyBill');
            if (billEl) billEl.value = bill;

            const gInput = document.getElementById('gridCalcInput');
            if (gInput) gInput.value = bill;

            const gSlider = document.getElementById('gridCalcSlider');
            if (gSlider) gSlider.value = bill;

            // Run sizing calculation and apply directly to proposal
            onMonthlyBillInputChange(bill);
            runGridCalc();
            applyGridCalculatorResult();
        }

        if (typeof Toast !== 'undefined') {
            Toast.fire({
                icon: 'success',
                title: `Autofilled details for ${client.client_name}${bill > 0 ? ` (₱${bill.toLocaleString()} bill)` : ''}!`
            });
        }
    }

    function clearClientAutofill() {
        const selector = document.getElementById('quoteClientSelector');
        if (selector) selector.value = '';
        const clearBtn = document.getElementById('clearClientAutofillBtn');
        if (clearBtn) clearBtn.classList.add('hidden');

        const nameEl = document.getElementById('qFormClientName');
        if (nameEl) nameEl.value = '';
        const phoneEl = document.getElementById('qFormClientPhone');
        if (phoneEl) phoneEl.value = '';
        const emailEl = document.getElementById('qFormClientEmail');
        if (emailEl) emailEl.value = '';
        const addrEl = document.getElementById('qFormSiteAddress');
        if (addrEl) addrEl.value = '';
    }

    // ==========================================
    // CREATE QUOTE MODAL & BOM BUILDER
    // ==========================================
    let quoteBomCount = 0;

    function openCreateQuoteModal(presetKey = null) {
        const modal = document.getElementById('createQuoteModal');
        const card = document.getElementById('createQuoteModalCard');
        modal.scrollTop = 0;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);

        // Sync initial values of equipment dropdowns
        const pSel = document.getElementById('qFormPanelSelect');
        if (pSel) onPanelSelectChange(pSel);
        const iSel = document.getElementById('qFormInverterSelect');
        if (iSel) onInverterSelectChange(iSel);

        // Sync topology and battery visibility (only shown for Hybrid & Off-Grid)
        const sysTypeSel = document.getElementById('qFormSystemType');
        if (sysTypeSel) onSystemTypeChange(sysTypeSel);

        // Initialize online sizer values
        runGridCalc();

        if (presetKey && typeof presetKey === 'string' && presetKey.startsWith('grid_')) {
            const gridKey = presetKey.replace('grid_', '');
            switchPresetTab('gridtied');
            applyGridTiedPackagePreset(gridKey);
        } else if (presetKey && ANANEO_HYBRID_PACKAGES[presetKey]) {
            switchPresetTab('hybrid');
            applyHybridPackagePreset(presetKey);
        } else {
            if (document.getElementById('quoteBomContainer').children.length === 0) {
                addQuoteBomRow();
            }
            recalcSolarMetrics();
        }
        recalcQuoteCreationReadiness();
    }

    function closeCreateQuoteModal() {
        const modal = document.getElementById('createQuoteModal');
        const card = document.getElementById('createQuoteModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }

    function recalcDP() {
        const c = parseFloat(document.getElementById('qFormContract').value) || 0;
        document.getElementById('qFormDP').value = (c * 0.5).toFixed(2);
    }

    // ==========================================
    // DYNAMIC SOLAR & FINANCIAL CALCULATIONS
    // ==========================================
    function recalcSolarMetrics() {
        const kwpInput = document.getElementById('qFormKwp') || document.querySelector('input[name="system_size_kwp"]');
        const contractInput = document.getElementById('qFormContract');
        const sysTypeInput = document.getElementById('qFormSystemType');
        const utilityInput = document.getElementById('qFormUtilityRate');

        const kwp = Math.max(0.01, parseFloat(kwpInput ? kwpInput.value : 5.0) || 5.0);
        const contract = Math.max(0, parseFloat(contractInput ? contractInput.value : 0) || 0);
        const sysType = sysTypeInput ? sysTypeInput.value : 'Grid-Tied';
        const isGridTied = (!sysType || sysType === 'Grid-Tied' || sysType.toLowerCase().includes('grid-tied'));

        let annualKWh = 0;
        let annualSavings = 0;
        let monthlySavings = 0;
        let payback = 0;
        let dailyHarvestText = '';
        let electricityRate = 14.81;

        if (isGridTied) {
            // Official ananeo.com.ph/calculator engine:
            // 4.6 PSH, 80% Performance Ratio, 95% yield multiplier
            electricityRate = utilityInput ? parseFloat(utilityInput.value) || 14.81 : 14.81;
            annualKWh = kwp * 4.6 * 365 * 0.80; // = kwp * 1343.2
            annualSavings = Math.round(annualKWh * electricityRate * 0.95);
            monthlySavings = annualSavings / 12;
            payback = (annualSavings > 0 && contract > 0) ? (contract / annualSavings) : 0;

            const minDaily = Math.round(kwp * 3.0);
            const maxDaily = Math.round(kwp * 4.8);
            dailyHarvestText = `${minDaily} - ${maxDaily} kWh/day`;

            // Back-solve benchmark target cost for the hint button
            const clampedKw = Math.max(1.0, Math.min(72.5, kwp));
            const targetPaybackMonths = 35 - ((clampedKw - 1.0) / (72.5 - 1.0)) * (35 - 24);
            const targetTotalCost = annualSavings * (targetPaybackMonths / 12);
            const targetGridCost = Math.round((targetTotalCost * 0.65) / 1000) * 1000;

            const hintEl = document.getElementById('hintGridTiedPrice');
            if (hintEl) hintEl.textContent = `₱${targetGridCost.toLocaleString()}`;

            const badge = document.getElementById('cockpitStandardBadge');
            if (badge) {
                badge.textContent = `Grid-Tied: ₱${electricityRate.toFixed(2)}/kWh • 4.6 PSH • 80% PR • 95% Yield`;
                badge.className = 'craft-badge-blue text-[10px] font-bold font-mono';
            }
        } else {
            // Hybrid Energy Storage setup
            electricityRate = utilityInput ? parseFloat(utilityInput.value) || 12.00 : 12.00;
            annualKWh = kwp * 4.0 * 365;
            monthlySavings = (annualKWh / 12) * electricityRate;
            annualSavings = monthlySavings * 12;
            payback = (annualSavings > 0 && contract > 0) ? (contract / annualSavings) : 0;

            if (kwp <= 4.0) dailyHarvestText = '8 - 13 kWh/day';
            else if (kwp <= 7.0) dailyHarvestText = '15 - 25 kWh/day';
            else if (kwp <= 10.0) dailyHarvestText = '21 - 35 kWh/day';
            else if (kwp <= 15.0) dailyHarvestText = '30 - 50 kWh/day';
            else dailyHarvestText = '45 - 74 kWh/day';

            const hintEl = document.getElementById('hintGridTiedPrice');
            if (hintEl) hintEl.textContent = `₱${Math.round(contract).toLocaleString()}`;

            const badge = document.getElementById('cockpitStandardBadge');
            if (badge) {
                badge.textContent = `Hybrid Storage: ₱${electricityRate.toFixed(2)}/kWh • LiFePO4 Battery • 50% DP`;
                badge.className = 'craft-badge-emerald text-[10px] font-bold font-mono';
            }
        }

        const annualMWh = annualKWh / 1000;
        const co2Tons = (annualKWh * 0.71) / 1000;
        const coalTons = (annualKWh * 20 * 0.40) / 1000;
        const trees = Math.round((annualKWh * 0.71) / 21.8);

        const dhEl = document.getElementById('previewDailyHarvest');
        if (dhEl) dhEl.textContent = dailyHarvestText;

        const mEl = document.getElementById('previewMonthlySavings');
        if (mEl) mEl.textContent = `₱${monthlySavings.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

        const aEl = document.getElementById('previewAnnualSavings');
        if (aEl) aEl.textContent = `₱${annualSavings.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

        const pEl = document.getElementById('previewPayback');
        if (pEl) pEl.textContent = `${payback.toFixed(1)} yrs`;

        const badgeEl = document.getElementById('previewPaybackBadge');
        if (badgeEl) {
            if (payback <= 2.0 && payback > 0) {
                badgeEl.textContent = 'A+ Prime';
                badgeEl.className = 'px-1.5 py-0.2 rounded bg-emerald-100 text-emerald-800 text-[9px] font-black uppercase font-mono';
            } else if (payback <= 3.5 && payback > 0) {
                badgeEl.textContent = 'Fast ROI';
                badgeEl.className = 'px-1.5 py-0.2 rounded bg-sky-100 text-sky-800 text-[9px] font-black uppercase font-mono';
            } else {
                badgeEl.textContent = 'Steady';
                badgeEl.className = 'px-1.5 py-0.2 rounded bg-slate-100 text-slate-700 text-[9px] font-black uppercase font-mono';
            }
        }

        const total20YSavings = Math.max(0, (annualSavings * 20) - contract);
        const roiPercent = contract > 0 ? Math.round(((annualSavings * 20) / contract) * 100) : 0;

        const s20El = document.getElementById('preview20YSavings');
        if (s20El) s20El.textContent = `₱${Math.round(total20YSavings).toLocaleString('en-US')}`;

        const roiEl = document.getElementById('previewRoiPercent');
        if (roiEl) roiEl.textContent = `${roiPercent}% ROI`;

        const outEl = document.getElementById('previewAnnualOutput');
        if (outEl) outEl.textContent = `${(Math.floor(annualMWh) === annualMWh ? annualMWh.toFixed(0) : annualMWh.toFixed(1))} MWh`;

        const cEl = document.getElementById('previewCO2');
        if (cEl) cEl.textContent = `${(Math.floor(co2Tons) === co2Tons ? co2Tons.toFixed(0) : co2Tons.toFixed(1))}t / yr`;

        const clEl = document.getElementById('previewCoal');
        if (clEl) clEl.textContent = `${(Math.floor(coalTons) === coalTons ? coalTons.toFixed(0) : coalTons.toFixed(1))}t`;

        const tEl = document.getElementById('previewTrees');
        if (tEl) tEl.textContent = `${trees.toLocaleString()} trees / yr`;
    }

    function onFormUtilityRateChange(sel) {
        recalcSolarMetrics();
    }

    // ==========================================
    // HARDWARE DROPDOWN & BRAND SYNC
    // ==========================================
    function onSystemTypeChange(sel) {
        const val = sel ? sel.value : (document.getElementById('qFormSystemType') ? document.getElementById('qFormSystemType').value : 'Grid-Tied');
        const isStorageEnabled = (val === 'Hybrid Energy Storage' || val === 'Off-Grid Isolated' || val.toLowerCase().includes('hybrid') || val.toLowerCase().includes('off-grid'));
        const batContainer = document.getElementById('batterySectionContainer');
        const coreGrid = document.getElementById('coreHardwareGrid');
        const bSel = document.getElementById('qFormBatterySelect');
        const bSpecs = document.getElementById('qFormBatterySpecs');
        const bBrand = document.getElementById('qFormBatteryBrand');

        if (isStorageEnabled) {
            if (batContainer) batContainer.style.display = 'block';
            if (coreGrid) {
                coreGrid.classList.remove('md:grid-cols-2');
                coreGrid.classList.add('md:grid-cols-3');
            }
            // If currently None (Grid-Tied), automatically select the first real battery
            if (bSel && (bSel.value === 'None (Grid-Tied)' || !bSel.value)) {
                for (let i = 0; i < bSel.options.length; i++) {
                    if (bSel.options[i].value && bSel.options[i].value !== 'None (Grid-Tied)') {
                        bSel.selectedIndex = i;
                        onBatterySelectChange(bSel);
                        break;
                    }
                }
            } else if (bSel) {
                onBatterySelectChange(bSel);
            }
        } else {
            // Grid-Tied (No battery needed)
            if (batContainer) batContainer.style.display = 'none';
            if (coreGrid) {
                coreGrid.classList.remove('md:grid-cols-3');
                coreGrid.classList.add('md:grid-cols-2');
            }
            if (bSel) bSel.value = 'None (Grid-Tied)';
            if (bSpecs) bSpecs.value = 'None (Grid-Tied)';
            if (bBrand) bBrand.value = 'None';
            updateBrandBadge('battery', 'None');
        }

        recalcSolarMetrics();
    }

    function onPanelSelectChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        const brand = opt.getAttribute('data-brand') || 'Seraphim';
        const model = opt.value;
        document.getElementById('qFormPanelModel').value = model;
        document.getElementById('qFormPanelBrand').value = brand;
        updateBrandBadge('panel', brand);
    }

    function onInverterSelectChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        const brand = opt.getAttribute('data-brand') || 'Growatt';
        const model = opt.value;
        document.getElementById('qFormInverterModel').value = model;
        document.getElementById('qFormInverterBrand').value = brand;
        updateBrandBadge('inverter', brand);
    }

    function onBatterySelectChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        const brand = opt.getAttribute('data-brand') || 'None';
        const model = opt.value;
        document.getElementById('qFormBatterySpecs').value = model;
        document.getElementById('qFormBatteryBrand').value = brand;
        updateBrandBadge('battery', brand);
    }

    function onManualBrandChange(type) {
        let b = 'None';
        if (type === 'panel') {
            b = document.getElementById('qFormPanelBrand').value;
        } else if (type === 'inverter') {
            b = document.getElementById('qFormInverterBrand').value;
        } else if (type === 'battery') {
            b = document.getElementById('qFormBatteryBrand').value;
        }
        updateBrandBadge(type, b);
    }

    function updateBrandBadge(type, brand) {
        const badge = document.getElementById(`${type}BrandBadge`);
        if (!badge) return;
        badge.textContent = brand;
        if (brand === 'None' || !brand) {
            badge.className = 'px-2 py-0.5 rounded-md text-[9px] font-black tracking-wider uppercase bg-slate-200 text-slate-700';
        } else if (type === 'panel') {
            badge.className = 'px-2 py-0.5 rounded-md text-[9px] font-black tracking-wider uppercase bg-blue-100 text-blue-800';
        } else if (type === 'inverter') {
            badge.className = 'px-2 py-0.5 rounded-md text-[9px] font-black tracking-wider uppercase bg-emerald-100 text-emerald-800';
        } else {
            badge.className = 'px-2 py-0.5 rounded-md text-[9px] font-black tracking-wider uppercase bg-purple-100 text-purple-800';
        }
    }

    function addSelectedToBom(type) {
        let selId = (type === 'panel') ? 'qFormPanelSelect' : ((type === 'inverter') ? 'qFormInverterSelect' : 'qFormBatterySelect');
        let sel = document.getElementById(selId);
        if (!sel) return;
        let opt = sel.options[sel.selectedIndex];
        if (opt.value === 'None (Grid-Tied)') {
            Toast.fire({ icon: 'info', title: 'Please select a battery model first before adding to BOM.' });
            return;
        }
        let itemId = opt.getAttribute('data-id') || '';
        let itemName = opt.value;
        let unitCost = parseFloat(opt.getAttribute('data-cost') || 0);

        let qty = 1;
        if (type === 'panel') {
            const kwp = parseFloat(document.querySelector('input[name="system_size_kwp"]').value || 5);
            qty = Math.ceil((kwp * 1000) / 580) || 9;
        }

        addQuoteBomRow(itemId, itemName, qty, unitCost);
        Toast.fire({ icon: 'success', title: `Added ${itemName} (Qty: ${qty}) to BOM hardware list.` });
    }

    // ==========================================
    // INTELLIGENT INVENTORY MATCHER & BOM TELEMETRY
    // ==========================================
    function findMatchingInventoryItem(presetId, presetName) {
        if (!Array.isArray(inventoryCatalog) || inventoryCatalog.length === 0) return null;
        
        // 1. Direct ID match
        if (presetId) {
            const found = inventoryCatalog.find(it => it.id == presetId);
            if (found) return found;
        }
        
        if (!presetName) return null;
        const norm = presetName.toLowerCase().trim();

        // 2. Exact name match
        const exact = inventoryCatalog.find(it => it.item_name.toLowerCase().trim() === norm);
        if (exact) return exact;

        // 3. Substring match
        const sub = inventoryCatalog.find(it => {
            const t = it.item_name.toLowerCase().trim();
            return t.includes(norm) || norm.includes(t);
        });
        if (sub) return sub;

        // 4. Keyword intelligence based on hardware type
        // A. Solar Panels
        if (norm.includes('panel') || norm.includes('mono-perc') || norm.includes('bi-facial') || norm.includes('seraphim') || norm.includes('620w') || norm.includes('580w')) {
            const p = inventoryCatalog.find(it => {
                const t = (it.item_name + ' ' + (it.category || '')).toLowerCase();
                return t.includes('panel') || (t.includes('seraphim') && !t.includes('battery') && !t.includes('inverter'));
            });
            if (p) return p;
        }

        // B. Inverters
        if (norm.includes('inverter') || norm.includes('growatt') || norm.includes('deye') || norm.includes('hybrid inverter')) {
            let cap = '';
            const matchKw = norm.match(/(\d+(\.\d+)?)\s*kw/);
            if (matchKw) cap = matchKw[1];
            
            const inv = inventoryCatalog.find(it => {
                const t = (it.item_name + ' ' + (it.category || '')).toLowerCase();
                if (!t.includes('inverter')) return false;
                if (cap && (t.includes(cap + 'kw') || t.includes(cap + 'k') || t.includes(cap + '000'))) return true;
                return true;
            });
            if (inv) return inv;
        }

        // C. Solar Batteries
        if (norm.includes('battery') || norm.includes('lifepo4') || norm.includes('centrener') || norm.includes('storage') || norm.includes('ess') || norm.includes('200ah') || norm.includes('300ah') || norm.includes('324ah')) {
            let cap = '';
            if (norm.includes('200ah')) cap = '200ah';
            else if (norm.includes('300ah')) cap = '300ah';
            else if (norm.includes('324ah')) cap = '324ah';
            else if (norm.includes('25.6v')) cap = '25.6v';
            else if (norm.includes('51.2v')) cap = '51.2v';

            const bat = inventoryCatalog.find(it => {
                const t = (it.item_name + ' ' + (it.category || '')).toLowerCase();
                if (!t.includes('battery') && !t.includes('lifepo4') && !t.includes('centrener')) return false;
                if (cap && t.includes(cap)) return true;
                return true;
            });
            if (bat) return bat;
        }

        // D. Mounting Structure & Rails
        if (norm.includes('mounting') || norm.includes('rail') || norm.includes('footing') || norm.includes('bracket')) {
            const mount = inventoryCatalog.find(it => {
                const t = (it.item_name + ' ' + (it.category || '')).toLowerCase();
                return t.includes('mounting') || t.includes('rail') || t.includes('structure');
            });
            if (mount) return mount;
        }

        // E. Protection Boxes & Safety Breakers
        if (norm.includes('protection') || norm.includes('breaker') || norm.includes('ac/dc') || norm.includes('combiner') || norm.includes('box')) {
            const prot = inventoryCatalog.find(it => {
                const t = (it.item_name + ' ' + (it.category || '')).toLowerCase();
                return t.includes('protection') || t.includes('breaker') || t.includes('combiner') || t.includes('box');
            });
            if (prot) return prot;
        }

        // F. WiFi / Cloud Monitoring
        if (norm.includes('wifi') || norm.includes('monitoring') || norm.includes('cloud') || norm.includes('dongle')) {
            const wifi = inventoryCatalog.find(it => {
                const t = (it.item_name + ' ' + (it.category || '')).toLowerCase();
                return t.includes('wifi') || t.includes('monitoring') || t.includes('shine') || t.includes('dongle');
            });
            if (wifi) return wifi;
        }

        return null;
    }

    function updateQBomRowState(row) {
        const sel = row.querySelector('.qbom-select');
        const qtyInput = row.querySelector('.qbom-qty');
        const stockCell = row.querySelector('.qbom-stock-cell');
        const statusCell = row.querySelector('.qbom-status-cell');
        const hintEl = row.querySelector('.qbom-item-hint');

        const opt = sel ? sel.options[sel.selectedIndex] : null;
        const val = sel ? sel.value : '';
        const qty = parseInt(qtyInput ? qtyInput.value : 1) || 1;

        if (!val) {
            if (stockCell) stockCell.innerHTML = '<span class="text-slate-400">—</span>';
            if (statusCell) statusCell.innerHTML = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-400">Unselected</span>';
            if (hintEl) hintEl.textContent = 'Please choose an inventory item';
            return { ready: false, deficit: 0, isCustom: false };
        }

        if (val === 'custom') {
            if (stockCell) stockCell.innerHTML = '<span class="text-slate-400 text-[10px] font-mono">Service / Incl.</span>';
            if (statusCell) statusCell.innerHTML = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">Non-Stock</span>';
            if (hintEl) hintEl.textContent = 'Service or package inclusion (non-warehouse item)';
            return { ready: true, deficit: 0, isCustom: true };
        }

        const stock = parseInt(opt ? opt.getAttribute('data-stock') : 0) || 0;
        const barcode = opt ? opt.getAttribute('data-barcode') : '';

        if (stockCell) {
            stockCell.innerHTML = `<span class="${stock >= qty ? 'text-emerald-700' : (stock > 0 ? 'text-amber-700' : 'text-rose-600')} font-mono font-bold">${stock}</span>`;
        }
        if (hintEl) {
            hintEl.textContent = barcode ? `SKU: ${barcode} • Warehouse Stock: ${stock}` : `Warehouse Stock: ${stock}`;
        }

        if (stock >= qty) {
            if (statusCell) {
                statusCell.innerHTML = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span><span>In Stock</span></span>`;
            }
            return { ready: true, deficit: 0, isCustom: false };
        } else if (stock > 0) {
            const def = qty - stock;
            if (statusCell) {
                statusCell.innerHTML = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 font-mono inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span><span>Deficit (-${def})</span></span>`;
            }
            return { ready: false, deficit: def, isCustom: false };
        } else {
            if (statusCell) {
                statusCell.innerHTML = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 font-mono inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span><span>Out of Stock</span></span>`;
            }
            return { ready: false, deficit: qty, isCustom: false };
        }
    }

    function recalcQuoteCreationReadiness() {
        const rows = document.querySelectorAll('#quoteBomContainer tr');
        let totalItems = 0;
        let readyItems = 0;
        let deficitItems = 0;
        let totalShortfallUnits = 0;

        rows.forEach(r => {
            const sel = r.querySelector('.qbom-select');
            if (sel && sel.value) {
                totalItems++;
                const st = updateQBomRowState(r);
                if (st.ready) {
                    readyItems++;
                } else {
                    deficitItems++;
                    totalShortfallUnits += st.deficit;
                }
            }
        });

        const pct = totalItems > 0 ? Math.round((readyItems / totalItems) * 100) : 100;

        const pctEl = document.getElementById('qFormReadinessPct');
        const barEl = document.getElementById('qFormReadinessBar');
        const totEl = document.getElementById('qFormTotalBomItems');
        const rdyEl = document.getElementById('qFormReadyBomItems');
        const defSpan = document.getElementById('qFormDeficitBomSpan');
        const defEl = document.getElementById('qFormDeficitBomItems');
        const noticeEl = document.getElementById('qFormDeficitNotice');
        const badgeEl = document.getElementById('qFormReadinessBadge');

        if (pctEl) pctEl.textContent = `${pct}%`;
        if (barEl) {
            barEl.style.width = `${pct}%`;
            barEl.className = pct === 100 
                ? 'h-full bg-emerald-500 rounded-full transition-all duration-300' 
                : (pct >= 50 ? 'h-full bg-amber-500 rounded-full transition-all duration-300' : 'h-full bg-rose-500 rounded-full transition-all duration-300');
        }
        if (totEl) totEl.textContent = totalItems;
        if (rdyEl) rdyEl.textContent = readyItems;
        if (defEl) defEl.textContent = deficitItems;

        if (deficitItems > 0) {
            if (defSpan) defSpan.className = 'text-rose-600 font-bold';
            if (noticeEl) {
                noticeEl.classList.remove('hidden');
                noticeEl.innerHTML = `⚠️ <strong>${deficitItems} item(s) (${totalShortfallUnits} units)</strong> exceed warehouse stock. Quotation can be saved, but PO reordering is required before installation.`;
            }
            if (badgeEl) {
                badgeEl.classList.remove('hidden');
                badgeEl.className = 'px-2.5 py-1 rounded-full text-[10px] font-bold font-mono bg-rose-50 text-rose-700 border border-rose-200 inline-flex items-center gap-1.5';
                badgeEl.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span><span>${deficitItems} Stock Deficit</span>`;
            }
        } else {
            if (defSpan) defSpan.className = 'text-slate-500';
            if (noticeEl) noticeEl.classList.add('hidden');
            if (badgeEl) {
                badgeEl.classList.remove('hidden');
                badgeEl.className = 'px-2.5 py-1 rounded-full text-[10px] font-bold font-mono bg-emerald-50 text-emerald-700 border border-emerald-200 inline-flex items-center gap-1.5';
                badgeEl.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span><span>100% In Stock</span>`;
            }
        }
    }

    function addQuoteBomRow(presetId = '', presetName = '', presetQty = 1, presetCost = 0) {
        quoteBomCount++;
        const rowId = `qbom-row-${quoteBomCount}`;
        const container = document.getElementById('quoteBomContainer');
        if (!container) return;

        // Try to match preset hardware to actual inventory item
        let matchedItem = null;
        if (presetId) {
            matchedItem = inventoryCatalog.find(it => it.id == presetId);
        } else if (presetName) {
            matchedItem = findMatchingInventoryItem(null, presetName);
        }

        const selectedId = matchedItem ? matchedItem.id : (presetId || '');
        const costVal = (presetCost > 0) ? presetCost : (matchedItem ? parseFloat(matchedItem.cost || 0) : 0);
        const qtyVal = presetQty || 1;

        let optionsHtml = '<option value="" data-stock="0" data-cost="0">Choose item from inventory...</option>';
        inventoryCatalog.forEach(it => {
            const isSel = (it.id == selectedId);
            const stock = parseInt(it.quantity) || 0;
            const cost = parseFloat(it.cost) || 0;
            optionsHtml += `<option value="${it.id}" 
                data-name="${escapeHtml(it.item_name)}" 
                data-cost="${cost}" 
                data-stock="${stock}" 
                data-barcode="${escapeHtml(it.barcode || '')}" 
                ${isSel ? 'selected' : ''}>
                ${escapeHtml(it.item_name)} (Stock: ${stock})
            </option>`;
        });

        // If presetName was provided but not found in inventoryCatalog, provide a custom entry option
        if (presetName && !matchedItem) {
            optionsHtml += `<option value="custom" data-name="${escapeHtml(presetName)}" data-cost="${costVal}" data-stock="0" selected>
                📦 ${escapeHtml(presetName)} (Custom / Non-Inventory)
            </option>`;
        }

        const tr = document.createElement('tr');
        tr.id = rowId;
        tr.className = 'py-2 qbom-table-row transition-colors hover:bg-white/60';
        tr.innerHTML = `
            <td class="py-2 pr-2">
                <select class="qbom-select w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]" onchange="onQBomSelect(this)">
                    ${optionsHtml}
                </select>
                <div class="qbom-item-hint text-[10px] text-slate-400 mt-0.5 truncate pl-1"></div>
            </td>
            <td class="py-2 px-1 text-center font-mono font-bold text-xs qbom-stock-cell text-slate-600">
                —
            </td>
            <td class="py-2 px-1 text-center">
                <input type="number" min="1" value="${qtyVal}" oninput="onQBomQtyChange(this)" class="qbom-qty w-16 text-center px-1 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold font-mono focus:ring-2 focus:ring-[#0091ea] outline-none">
            </td>
            <td class="py-2 px-1 text-right">
                <input type="number" step="0.01" min="0" value="${costVal.toFixed(2)}" class="qbom-cost w-24 text-right px-2 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-mono focus:ring-2 focus:ring-[#0091ea] outline-none">
            </td>
            <td class="py-2 px-2 text-center qbom-status-cell">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500">Checking</span>
            </td>
            <td class="py-2 pl-1 text-center">
                <button type="button" onclick="removeQuoteBomRow(this)" class="w-7 h-7 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition-colors btn-press mx-auto" title="Remove BOM item">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </td>
        `;
        container.appendChild(tr);

        // Update row stock & status badge
        updateQBomRowState(tr);
        recalcQuoteCreationReadiness();
    }

    function removeQuoteBomRow(btn) {
        const tr = btn.closest('tr');
        if (tr) {
            tr.remove();
            recalcQuoteCreationReadiness();
        }
    }

    function onQBomQtyChange(input) {
        const tr = input.closest('tr');
        if (tr) {
            updateQBomRowState(tr);
            recalcQuoteCreationReadiness();
        }
    }

    function onQBomSelect(sel) {
        const row = sel.closest('tr');
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.getAttribute('data-cost') && parseFloat(opt.getAttribute('data-cost')) > 0) {
            const costInput = row.querySelector('.qbom-cost');
            if (costInput) costInput.value = parseFloat(opt.getAttribute('data-cost')).toFixed(2);
        }
        updateQBomRowState(row);
        recalcQuoteCreationReadiness();
    }

    // Submit Create Quote Form
    function submitCreateQuoteForm() {
        const clientNameInput = document.getElementById('qFormClientName');
        const clientName = clientNameInput?.value?.trim();
        if (!clientName) {
            if (typeof Toast !== 'undefined') {
                Toast.fire({ icon: 'warning', title: 'Please provide the Client Full Name.' });
            }
            clientNameInput?.focus();
            return;
        }

        const btn = document.getElementById('saveQuoteBtn');
        const originalText = btn.innerHTML;
        btn.innerHTML = 'Saving...';
        btn.disabled = true;

        const bom = [];
        document.querySelectorAll('#quoteBomContainer tr').forEach(row => {
            const sel = row.querySelector('.qbom-select');
            const qty = parseInt(row.querySelector('.qbom-qty').value) || 1;
            const cost = parseFloat(row.querySelector('.qbom-cost').value) || 0;
            if (sel && sel.value) {
                const opt = sel.options[sel.selectedIndex];
                const itId = (sel.value === 'custom') ? 0 : parseInt(sel.value);
                bom.push({
                    item_id: itId,
                    item_name: opt.getAttribute('data-name') || opt.text,
                    barcode: opt.getAttribute('data-barcode') || '',
                    quantity: qty,
                    unit_cost: cost,
                    total_cost: qty * cost
                });
            }
        });

        const formEl = document.getElementById('createQuoteForm');
        const formData = new FormData(formEl);
        formData.append('bom', JSON.stringify(bom));

        fetch('api/manage_project_flow.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeCreateQuoteModal();
                Toast.fire({ icon: 'success', title: data.message });
                setTimeout(() => window.location.reload(), 1000);
            } else {
                Toast.fire({ icon: 'error', title: data.message || 'Failed to save quote.' });
            }
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }

    const createQuoteFormEl = document.getElementById('createQuoteForm');
    if (createQuoteFormEl) {
        createQuoteFormEl.addEventListener('submit', function(e) {
            e.preventDefault();
            submitCreateQuoteForm();
        });
    }

    // ==========================================
    // DELETE QUOTATION (AJAX - NO REFRESH)
    // ==========================================
    // DELETE QUOTATION (MODERN CONFIRMATION)
    // ==========================================
    function confirmDeleteQuote(quoteId, quoteNumber, isConverted) {
        let warningText = `Are you sure you want to delete quotation ${quoteNumber}? This action cannot be undone.`;
        if (isConverted) {
            warningText = `Quotation ${quoteNumber} has already been converted into an active project. Deleting this quote will remove the proposal record. Do you wish to proceed?`;
        }

        AnaneAlert.confirmDelete(`Quotation ${quoteNumber}`, warningText, () => {
            executeDeleteQuote(quoteId, quoteNumber);
        });
    }

    function executeDeleteQuote(quoteId, quoteNumber) {
        const row = document.getElementById(`quote-row-${quoteId}`);
        const card = document.getElementById(`quote-card-${quoteId}`);
        if (row) {
            row.style.pointerEvents = 'none';
            row.style.opacity = '0.4';
        }
        if (card) {
            card.style.pointerEvents = 'none';
            card.style.opacity = '0.4';
        }

        const formData = new FormData();
        formData.append('action', 'delete_quote');
        formData.append('quote_id', quoteId);

        fetch('api/manage_project_flow.php', {
            method: 'POST',
            body: formData
        })
        .then(res => {
            if (!res.ok) throw new Error(`HTTP error ${res.status}`);
            return res.json();
        })
        .then(data => {
            if (data.success) {
                Toast.fire({
                    icon: 'success',
                    title: data.message || `Quotation ${quoteNumber} deleted successfully.`
                });

                // 1. Smoothly remove row and mobile card from DOM
                if (row) {
                    row.style.transition = 'all 0.3s cubic-bezier(0.4, 0, 0.2, 1)';
                    row.style.opacity = '0';
                    row.style.backgroundColor = '#fff1f2';
                    setTimeout(() => {
                        row.remove();
                        checkEmptyQuotesTable();
                        if (typeof applyQuoteFilter === 'function') {
                            applyQuoteFilter(false);
                        }
                    }, 300);
                }
                if (card) {
                    card.style.transition = 'all 0.3s cubic-bezier(0.4, 0, 0.2, 1)';
                    card.style.opacity = '0';
                    card.style.backgroundColor = '#fff1f2';
                    setTimeout(() => {
                        card.remove();
                        checkEmptyQuotesTable();
                        if (typeof applyQuoteFilter === 'function') {
                            applyQuoteFilter(false);
                        }
                    }, 300);
                }
                if (!row && !card) {
                    checkEmptyQuotesTable();
                }

                // 2. Real-time update of all 4 KPI Cards and Header Count
                if (data.stats) {
                    updateQuotationStats(data.stats);
                }
            } else {
                if (row) {
                    row.style.pointerEvents = '';
                    row.style.opacity = '';
                }
                if (card) {
                    card.style.pointerEvents = '';
                    card.style.opacity = '';
                }
                Toast.fire({
                    icon: 'error',
                    title: data.message || 'Unable to delete quotation.'
                });
            }
        })
        .catch(err => {
            console.error('Delete quotation failed:', err);
            if (row) {
                row.style.pointerEvents = '';
                row.style.opacity = '';
            }
            if (card) {
                card.style.pointerEvents = '';
                card.style.opacity = '';
            }
            Toast.fire({
                icon: 'error',
                title: 'A network error occurred while deleting quotation.'
            });
        });
    }

    function updateQuotationStats(stats) {
        // Header proposals count badge
        const headerBadge = document.getElementById('statHeaderProposalsCount');
        if (headerBadge) {
            headerBadge.textContent = `${stats.total_quotes} Proposals`;
        }

        // Card 1: Pipeline Contract Value & Count
        const pipelineEl = document.getElementById('statPipelineValue');
        if (pipelineEl) {
            pipelineEl.textContent = `₱${stats.formatted_pipeline_value}`;
        }
        const quotesCountEl = document.getElementById('statQuotesCount');
        if (quotesCountEl) {
            quotesCountEl.textContent = `Across ${stats.total_quotes} issued quotations`;
        }

        // Card 2: Secured Downpayments
        const downpaymentsEl = document.getElementById('statDownpayments');
        if (downpaymentsEl) {
            downpaymentsEl.textContent = `₱${stats.formatted_downpayments}`;
        }

        // Card 3: Accepted Proposals
        const acceptedEl = document.getElementById('statAcceptedCount');
        if (acceptedEl) {
            acceptedEl.textContent = stats.formatted_accepted_count;
        }

        // Card 4: Converted Projects
        const convertedEl = document.getElementById('statConvertedCount');
        if (convertedEl) {
            convertedEl.textContent = `${stats.formatted_converted_count} Projects`;
        }
    }

    function checkEmptyQuotesTable() {
        const tbody = document.getElementById('quotesTableBody');
        const cardList = document.getElementById('quotesCardList');
        const rows = tbody ? tbody.querySelectorAll('.quote-row') : [];
        const cards = cardList ? cardList.querySelectorAll('.quote-card') : [];
        if (rows.length === 0 && tbody) {
            tbody.innerHTML = `
                <tr id="noQuotesRow">
                    <td colspan="7" class="px-6 py-16 text-center text-slate-400">
                        <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                            <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-3.5 border border-slate-200">
                                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <h4 class="font-bold text-slate-800 text-base">No solar quotations found</h4>
                            <p class="text-xs text-slate-400 mt-1">Create a new solar quotation to get started.</p>
                            <button type="button" onclick="openCreateQuoteModal()" class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Create Quotation</span>
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }
        if (cards.length === 0 && cardList) {
            cardList.innerHTML = `
                <div id="noQuotesCard" class="p-8 text-center text-slate-400">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 border border-slate-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    <h4 class="font-bold text-slate-800 text-sm">No solar quotations found</h4>
                    <p class="text-xs text-slate-400 mt-0.5">Create a new solar quotation to get started.</p>
                    <button type="button" onclick="openCreateQuoteModal()" class="mt-3 h-9 px-4 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800 transition-colors btn-press inline-flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Create Quotation</span>
                    </button>
                </div>
            `;
        }
    }

    // --- QUOTATIONS SEARCH & PAGINATION ENGINE ---
    let quoteCurrentPage = 1;
    const quoteRowsPerPage = 10;

    function changeQuotePage(direction) {
        quoteCurrentPage += direction;
        applyQuoteFilter(false);
        const deck = document.getElementById('quotationsRegistryDeck');
        if (deck && window.innerWidth < 768) {
            deck.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function renderQuotePagination(totalPages) {
        const container = document.getElementById('quotePagNumbers');
        if (!container) return;
        container.innerHTML = '';
        if (totalPages <= 1) return;

        let startPage = Math.max(1, quoteCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = i;
            btn.className = `w-9 h-9 sm:w-8 sm:h-8 rounded-lg font-bold text-xs transition-all inline-flex items-center justify-center btn-press ${
                i === quoteCurrentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs ring-2 ring-[#0091ea]/30' 
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 hover:text-[#0091ea]'
            }`;
            btn.onclick = () => {
                quoteCurrentPage = i;
                applyQuoteFilter(false);
                const deck = document.getElementById('quotationsRegistryDeck');
                if (deck && window.innerWidth < 768) {
                    deck.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            };
            container.appendChild(btn);
        }
    }

    function applyQuoteFilter(resetPage = true) {
        if (resetPage) quoteCurrentPage = 1;
        const query = (document.getElementById('quoteSearchInput')?.value || '').toLowerCase().trim();
        const allRows = Array.from(document.querySelectorAll('#quotesTableBody .quote-row'));
        const allCards = Array.from(document.querySelectorAll('#quotesCardList .quote-card'));

        const matchFn = el => {
            const searchStr = el.getAttribute('data-search') || '';
            const status = el.getAttribute('data-status') || '';
            const isHybrid = el.getAttribute('data-hybrid') === '1';

            const matchQuery = query === '' || searchStr.includes(query);
            let matchTab = true;
            if (activeQuoteFilter === 'ready') {
                matchTab = (status === 'ready');
            } else if (activeQuoteFilter === 'converted') {
                matchTab = (status === 'converted');
            } else if (activeQuoteFilter === 'hybrid') {
                matchTab = isHybrid;
            } else if (activeQuoteFilter === 'stock_ready') {
                matchTab = (el.getAttribute('data-stockready') === '1');
            } else if (activeQuoteFilter === 'stock_deficit') {
                matchTab = (el.getAttribute('data-stockdeficit') === '1');
            }

            return matchQuery && matchTab;
        };

        const matchingRows = allRows.filter(matchFn);
        const matchingCards = allCards.filter(matchFn);

        const totalEntries = Math.max(matchingRows.length, matchingCards.length);
        const totalPages = Math.ceil(totalEntries / quoteRowsPerPage);
        if (quoteCurrentPage > totalPages && totalPages > 0) quoteCurrentPage = totalPages;
        if (quoteCurrentPage < 1) quoteCurrentPage = 1;

        const startIndex = (quoteCurrentPage - 1) * quoteRowsPerPage;
        const endIndex = Math.min(startIndex + quoteRowsPerPage, totalEntries);

        allRows.forEach(r => r.style.display = 'none');
        matchingRows.slice(startIndex, endIndex).forEach(r => r.style.display = '');

        allCards.forEach(c => c.style.display = 'none');
        matchingCards.slice(startIndex, endIndex).forEach(c => c.style.display = '');

        // Search empty state row (Desktop Table)
        let searchEmptyRow = document.getElementById('quoteSearchEmptyRow');
        if (allRows.length > 0 && totalEntries === 0) {
            if (!searchEmptyRow) {
                const tr = document.createElement('tr');
                tr.id = 'quoteSearchEmptyRow';
                tr.innerHTML = `<td colspan="7" class="px-6 py-12 text-center text-slate-400 text-xs font-semibold">No solar quotations match the selected filter or search criteria.</td>`;
                document.getElementById('quotesTableBody')?.appendChild(tr);
            } else {
                searchEmptyRow.style.display = '';
            }
        } else if (searchEmptyRow) {
            searchEmptyRow.style.display = 'none';
        }

        // Search empty state card (Mobile Card List)
        let searchEmptyCard = document.getElementById('quoteSearchEmptyCard');
        if (allCards.length > 0 && totalEntries === 0) {
            if (!searchEmptyCard) {
                const div = document.createElement('div');
                div.id = 'quoteSearchEmptyCard';
                div.className = 'p-8 text-center text-slate-400 text-xs font-semibold';
                div.textContent = 'No solar quotations match the selected filter or search criteria.';
                document.getElementById('quotesCardList')?.appendChild(div);
            } else {
                searchEmptyCard.style.display = '';
            }
        } else if (searchEmptyCard) {
            searchEmptyCard.style.display = 'none';
        }

        // Update Pagination Info
        const pagBar = document.getElementById('quotePaginationBar');
        if (pagBar) {
            pagBar.classList.toggle('hidden', totalEntries === 0);
            const startEl = document.getElementById('quotePagStart');
            const endEl = document.getElementById('quotePagEnd');
            const totalEl = document.getElementById('quotePagTotal');
            if (startEl) startEl.textContent = totalEntries === 0 ? 0 : startIndex + 1;
            if (endEl) endEl.textContent = endIndex;
            if (totalEl) totalEl.textContent = totalEntries;

            const prevBtn = document.getElementById('quotePagPrevBtn');
            const nextBtn = document.getElementById('quotePagNextBtn');
            if (prevBtn) prevBtn.disabled = (quoteCurrentPage === 1);
            if (nextBtn) nextBtn.disabled = (quoteCurrentPage === totalPages || totalPages === 0);

            renderQuotePagination(totalPages);
        }

        // Update Mobile Upper Quick Pager
        const mobBar = document.getElementById('quoteMobileTopPagination');
        if (mobBar) {
            mobBar.classList.toggle('hidden', totalEntries === 0);
            const mobCur = document.getElementById('quoteMobileCurPage');
            const mobTot = document.getElementById('quoteMobileTotalPages');
            const mobCount = document.getElementById('quoteMobileTotalCount');
            const mobPrev = document.getElementById('quoteMobilePrevBtn');
            const mobNext = document.getElementById('quoteMobileNextBtn');
            if (mobCur) mobCur.textContent = totalPages === 0 ? 0 : quoteCurrentPage;
            if (mobTot) mobTot.textContent = Math.max(1, totalPages);
            if (mobCount) mobCount.textContent = totalEntries;
            if (mobPrev) mobPrev.disabled = (quoteCurrentPage === 1 || totalPages === 0);
            if (mobNext) mobNext.disabled = (quoteCurrentPage === totalPages || totalPages === 0);
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        if (localStorage.getItem('ananeo_showcase_deck_collapsed') === '1' || localStorage.getItem('ananeo_hybrid_deck_collapsed') === '1') {
            const gridEl = document.getElementById('deckGridTiedContainer');
            const hybridEl = document.getElementById('deckHybridContainer');
            const textEl = document.getElementById('toggleHybridPackagesText');
            const iconEl = document.getElementById('toggleHybridPackagesIcon');
            if (gridEl) gridEl.classList.add('hidden');
            if (hybridEl) hybridEl.classList.add('hidden');
            if (textEl) textEl.textContent = 'Expand';
            if (iconEl) iconEl.classList.add('rotate-180');
        }

        const sysTypeSel = document.getElementById('qFormSystemType');
        if (sysTypeSel) onSystemTypeChange(sysTypeSel);
        
        const qSearch = document.getElementById('quoteSearchInput');
        if (qSearch) {
            qSearch.addEventListener('input', () => applyQuoteFilter(true));
        }
        
        // Parse URL search parameters (e.g. from standalone calculator.php or client directory)
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('create') === '1' || urlParams.get('client_id') || urlParams.get('client_name')) {
            const presetParam = urlParams.get('preset');
            openCreateQuoteModal(presetParam || null);

            // Client directory autofill from URL
            if (urlParams.get('client_id')) {
                onSelectClientForQuote(urlParams.get('client_id'));
            } else if (urlParams.get('client_name')) {
                onSelectClientForQuote(urlParams.get('client_name'));
            }

            if (urlParams.get('kwp')) {
                const kwpEl = document.getElementById('qFormKwp');
                if (kwpEl) kwpEl.value = parseFloat(urlParams.get('kwp')).toFixed(2);
            }
            if (urlParams.get('cost')) {
                const costEl = document.getElementById('qFormContract');
                if (costEl) costEl.value = parseFloat(urlParams.get('cost')).toFixed(2);
                recalcDP();
            }
            if (urlParams.get('bill')) {
                const billEl = document.getElementById('qFormMonthlyBill');
                if (billEl) billEl.value = urlParams.get('bill');
            }
            if (urlParams.get('utility')) {
                const utilEl = document.getElementById('qFormUtilityRate');
                if (utilEl) utilEl.value = urlParams.get('utility');
            }
            if (urlParams.get('type')) {
                const typeEl = document.getElementById('qFormSystemType');
                if (typeEl) {
                    typeEl.value = urlParams.get('type');
                    onSystemTypeChange(typeEl);
                }
            }
            recalcSolarMetrics();
        }

        // Backdrop click to close modals
        const createModal = document.getElementById('createQuoteModal');
        if (createModal) {
            createModal.addEventListener('click', function(e) {
                if (e.target === createModal) closeCreateQuoteModal();
            });
        }
        const convModal = document.getElementById('convertModal');
        if (convModal) {
            convModal.addEventListener('click', function(e) {
                if (e.target === convModal) closeConvertModal();
            });
        }

        // Keyboard Shortcut: '/' to focus search, 'Escape' to close modal or clear search
        document.addEventListener('keydown', function(e) {
            if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                e.preventDefault();
                const qSearch = document.getElementById('quoteSearchInput');
                if (qSearch) {
                    qSearch.focus();
                    qSearch.select();
                }
            } else if (e.key === 'Escape') {
                const cM = document.getElementById('createQuoteModal');
                if (cM && !cM.classList.contains('hidden')) {
                    closeCreateQuoteModal();
                    return;
                }
                const convM = document.getElementById('convertModal');
                if (convM && !convM.classList.contains('hidden')) {
                    closeConvertModal();
                    return;
                }
                const qSearch = document.getElementById('quoteSearchInput');
                if (qSearch && document.activeElement === qSearch) {
                    qSearch.value = '';
                    applyQuoteFilter(true);
                    qSearch.blur();
                }
            }
        });

        applyQuoteFilter(true);
    });

    async function generateContractFromQuote(quoteId) {
        try {
            const formData = new FormData();
            formData.append('action', 'create_from_quotation');
            formData.append('quotation_id', quoteId);

            const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.success && data.contract_id) {
                window.location.href = `print_contract.php?id=${data.contract_id}`;
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Contract Error', message: data.message || 'Could not generate contract.' });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message || 'Error creating contract.' });
                }
            }
        } catch(e) {
            console.error(e);
        }
    }
</script>

<?php require_once 'includes/footer.php'; ?>
