<?php
// admin/clients.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';
$pageTitle = 'Client Directory - Ananeo Hub';

// 1. Fetch All Clients (strictly client profile & utility details)
$clientsRes = $conn->query("SELECT * FROM solar_clients ORDER BY created_at DESC");
$clientsList = [];
$totalClientsCount = 0;
$residentialCount = 0;
$commercialCount = 0;
$industrialCount = 0;
$agriCount = 0;
$totalMonthlyBills = 0.0;
$billedClientsCount = 0;
$utilityProviders = [];

if ($clientsRes) {
    while ($c = $clientsRes->fetch_assoc()) {
        $bill = (float)($c['monthly_electric_bill'] ?? 0);
        if ($bill > 0) {
            $totalMonthlyBills += $bill;
            $billedClientsCount++;
        }

        if ($c['client_type'] === 'Residential') $residentialCount++;
        elseif ($c['client_type'] === 'Commercial') $commercialCount++;
        elseif ($c['client_type'] === 'Industrial') $industrialCount++;
        elseif ($c['client_type'] === 'Agricultural') $agriCount++;
        else $commercialCount++;

        $prov = trim($c['utility_provider'] ?? '');
        if (!empty($prov) && !in_array($prov, $utilityProviders)) {
            $utilityProviders[] = $prov;
        }

        $clientsList[] = $c;
    }
}
$totalClientsCount = count($clientsList);
$avgMonthlyBill = $billedClientsCount > 0 ? ($totalMonthlyBills / $billedClientsCount) : 0.0;
$commAgriCount = $commercialCount + $industrialCount + $agriCount;

// Fetch dynamic utility provider tariffs
$uRatesRes = $conn->query("SELECT * FROM solar_utility_rates WHERE status = 'Active' ORDER BY is_default DESC, provider_name ASC");
$utilityRatesList = [];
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
#clientFormModal input[type="number"]::-webkit-outer-spin-button,
#clientFormModal input[type="number"]::-webkit-inner-spin-button {
    -webkit-appearance: none !important;
    margin: 0 !important;
}
.no-spinner,
input[type="number"].no-spinner,
#clientFormModal input[type="number"] {
    -moz-appearance: textfield !important;
    appearance: textfield !important;
}
</style>

<div class="space-y-6 sm:space-y-7">
    <!-- ============================================== -->
    <!-- 1. HEADER & ACTION TOOLBAR                     -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 sm:gap-6">
        <div>
            <!-- Breadcrumbs -->
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-400 mb-2">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-500">Sales &amp; CRM</span>
                <span class="text-slate-300">/</span>
                <span class="text-slate-900 font-bold">Client Directory</span>
            </div>

            <!-- Page Title + Live Badge -->
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Client Accounts</h1>
                <span id="statHeaderClientCount" class="px-3 py-1 rounded-xl bg-slate-100 text-slate-700 text-xs font-mono font-bold border border-slate-200/80 tabular-nums">
                    <?php echo $totalClientsCount; ?> accounts
                </span>
            </div>
            <p class="text-slate-500 text-xs sm:text-sm mt-1.5 max-w-2xl leading-relaxed">
                Centralized registry for prospective and contracted solar accounts, energy bills, and utility connections.
            </p>
        </div>

        <!-- Action Toolbar with Unified h-10 Button Geometry -->
        <div class="flex flex-wrap items-center gap-3 shrink-0">
            <button onclick="syncClientsWithWorkspace()" id="syncClientsBtn" class="h-10 px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center gap-2" title="Sync clients from active quotations & projects">
                <svg id="syncIcon" class="w-4 h-4 text-emerald-600 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                <span>Sync Records</span>
            </button>

            <button onclick="exportClientsCSV()" class="h-10 px-4 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-2xs hover:border-slate-300 btn-press inline-flex items-center gap-2" title="Export client directory as CSV spreadsheet">
                <svg class="w-4 h-4 text-slate-500 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export CSV</span>
            </button>

            <button onclick="openClientModal()" class="h-10 px-5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-xs hover:shadow-md transition-all btn-press tracking-wide inline-flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>+ Add Client</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. EXECUTIVE TELEMETRY CARDS (KPIs)            -->
    <!-- ============================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
        <!-- Card 1: Total Client Portfolio -->
        <div class="layer-surface rounded-2xl p-5 sm:p-6 border border-slate-200/90 shadow-soft-sm hover:shadow-soft-md hover:border-slate-300 transition-all relative overflow-hidden group flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Client Accounts</span>
                    <span class="w-10 h-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center font-bold shrink-0 transition-transform group-hover:scale-105 duration-200 border border-slate-200/60">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-2 mb-3">
                    <span id="kpiTotalClients" class="text-2xl sm:text-3xl font-black text-slate-900 font-mono tracking-tight tabular-nums"><?php echo $totalClientsCount; ?></span>
                    <span class="text-xs font-semibold text-slate-400">registered</span>
                </div>
            </div>
            <div class="mt-auto pt-3 border-t border-slate-100/90 text-[11px] font-semibold text-slate-500 flex items-center gap-2">
                <span class="text-blue-700 font-bold"><?php echo $residentialCount; ?> Res</span>
                <span class="text-slate-300">&bull;</span>
                <span class="text-indigo-700 font-bold"><?php echo $commercialCount; ?> Comm</span>
                <span class="text-slate-300">&bull;</span>
                <span class="text-amber-700 font-bold"><?php echo $agriCount; ?> Agri</span>
            </div>
        </div>

        <!-- Card 2: Average Monthly Power Demand -->
        <div class="layer-surface rounded-2xl p-5 sm:p-6 border border-slate-200/90 shadow-soft-sm hover:shadow-soft-md hover:border-slate-300 transition-all relative overflow-hidden group flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Avg. Electric Bill</span>
                    <span class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold shrink-0 transition-transform group-hover:scale-105 duration-200 border border-amber-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-1.5 mb-3">
                    <span class="text-sm font-bold text-slate-400">₱</span>
                    <span id="kpiAvgBill" class="text-2xl sm:text-3xl font-black text-slate-900 font-mono tracking-tight tabular-nums"><?php echo number_format($avgMonthlyBill, 0); ?></span>
                    <span class="text-xs font-semibold text-slate-400">/ mo</span>
                </div>
            </div>
            <div class="mt-auto pt-3 border-t border-slate-100/90 text-[11px] font-semibold text-slate-500 flex items-center gap-1.5">
                <span>≈ <strong class="text-slate-800 font-mono font-bold tabular-nums">₱<?php echo number_format($avgMonthlyBill * 12, 0); ?></strong> est. annual average</span>
            </div>
        </div>

        <!-- Card 3: Aggregated Monthly Power Portfolio -->
        <div class="layer-surface rounded-2xl p-5 sm:p-6 border border-slate-200/90 shadow-soft-sm hover:shadow-soft-md hover:border-slate-300 transition-all relative overflow-hidden group flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Monthly Utility Load</span>
                    <span class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold shrink-0 transition-transform group-hover:scale-105 duration-200 border border-emerald-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-1.5 mb-3">
                    <span class="text-sm font-bold text-slate-400">₱</span>
                    <span id="kpiTotalDemand" class="text-2xl sm:text-3xl font-black text-slate-900 font-mono tracking-tight tabular-nums"><?php echo number_format($totalMonthlyBills, 0); ?></span>
                    <span class="text-xs font-semibold text-slate-400">/ mo</span>
                </div>
            </div>
            <div class="mt-auto pt-3 border-t border-slate-100/90 text-[11px] font-semibold text-slate-500 flex items-center gap-1.5">
                <span class="text-emerald-700 font-bold"><?php echo $billedClientsCount; ?> accounts with recorded bills</span>
            </div>
        </div>

        <!-- Card 4: Grid Connections & Utility Footprint -->
        <div class="layer-surface rounded-2xl p-5 sm:p-6 border border-slate-200/90 shadow-soft-sm hover:shadow-soft-md hover:border-slate-300 transition-all relative overflow-hidden group flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Utility Connections</span>
                    <span class="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center font-bold shrink-0 transition-transform group-hover:scale-105 duration-200 border border-sky-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    </span>
                </div>
                <div class="flex items-baseline gap-2 mb-3">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 font-mono tracking-tight">NEECO / DU</span>
                </div>
            </div>
            <div class="mt-auto pt-3 border-t border-slate-100/90 text-[11px] font-semibold text-slate-500 flex items-center gap-2">
                <span class="text-slate-600 font-bold">Standard tariff benchmark: ₱14.81/kWh</span>
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. SEARCH, FILTERS & VIEW MODE CONTROLLER      -->
    <!-- ============================================== -->
    <div class="layer-surface p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white">
        <!-- Top Toolbar Row: All elements standardized to h-10 height -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3.5">
            <!-- Search Bar with Instant Clear & Keyboard Shortcut -->
            <div class="relative flex-1 max-w-lg">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" id="clientSearchInput" oninput="applyClientFilter()" placeholder="Search by name, contact person, phone, or location..." class="w-full h-10 pl-10 pr-16 bg-slate-50 hover:bg-slate-50/80 focus:bg-white border border-slate-200/90 rounded-xl text-xs sm:text-sm font-semibold text-slate-800 placeholder:text-slate-400 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                <div class="absolute right-3 top-2.5 flex items-center gap-1.5">
                    <button type="button" id="clientSearchClearBtn" onclick="clearClientSearch()" class="hidden text-slate-400 hover:text-slate-600 p-1 rounded-md transition-colors" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                    <kbd class="hidden sm:inline-block px-1.5 py-0.5 rounded border border-slate-200 bg-white text-[10px] font-mono text-slate-400 pointer-events-none shadow-2xs">/</kbd>
                </div>
            </div>

            <!-- Secondary Filters: Utility Provider, Sort By, View Mode (All h-10) -->
            <div class="flex flex-wrap items-center gap-3">
                <!-- Utility Filter Dropdown -->
                <div class="relative">
                    <select id="clientUtilityFilter" onchange="applyClientFilter()" class="appearance-none h-10 pl-3.5 pr-8 bg-slate-50 hover:bg-slate-100 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 cursor-pointer transition-all">
                        <option value="all">All Utilities</option>
                        <option value="NEECO">NEECO</option>
                        <option value="Meralco">Meralco</option>
                        <option value="CEC">CEC</option>
                        <option value="VECO">VECO</option>
                        <option value="Standard">Standard</option>
                    </select>
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </div>

                <!-- Sort Order Dropdown -->
                <div class="relative">
                    <select id="clientSortSelect" onchange="applyClientSort()" class="appearance-none h-10 pl-3.5 pr-8 bg-slate-50 hover:bg-slate-100 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 cursor-pointer transition-all">
                        <option value="newest">Sort: Newest</option>
                        <option value="name_asc">Name (A &rarr; Z)</option>
                        <option value="name_desc">Name (Z &rarr; A)</option>
                        <option value="bill_desc">Bill (Highest)</option>
                        <option value="bill_asc">Bill (Lowest)</option>
                    </select>
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </div>

                <!-- Segmented View Switcher (Cards vs Table) -->
                <div class="flex items-center bg-slate-100/90 p-1 rounded-xl text-xs border border-slate-200/60 h-10">
                    <button type="button" onclick="setViewMode('cards')" id="viewModeCardsBtn" class="h-8 px-3.5 rounded-lg font-bold bg-white text-slate-900 shadow-xs inline-flex items-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                        <span>Grid</span>
                    </button>
                    <button type="button" onclick="setViewMode('table')" id="viewModeTableBtn" class="h-8 px-3.5 rounded-lg font-bold text-slate-500 hover:text-slate-800 inline-flex items-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                        <span>Table</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Bottom Toolbar Row: Filter Tabs & Showing Counter -->
        <div class="mt-4 pt-3.5 border-t border-slate-100 flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-2 overflow-x-auto pb-0.5 text-xs custom-scrollbar">
                <button onclick="setClientFilterTab('all', this)" class="client-filter-btn h-8 px-3.5 rounded-xl font-bold bg-slate-900 text-white shadow-xs shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                    <span>All Accounts</span>
                    <span class="px-2 py-0.5 rounded-md bg-white/20 text-white text-[10px] font-mono tabular-nums leading-none"><?php echo $totalClientsCount; ?></span>
                </button>
                <button onclick="setClientFilterTab('Residential', this)" class="client-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                    <span>Residential</span>
                    <span class="px-2 py-0.5 rounded-md bg-blue-100/80 text-blue-700 text-[10px] font-mono tabular-nums leading-none"><?php echo $residentialCount; ?></span>
                </button>
                <button onclick="setClientFilterTab('Commercial', this)" class="client-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                    <span>Commercial</span>
                    <span class="px-2 py-0.5 rounded-md bg-indigo-100/80 text-indigo-700 text-[10px] font-mono tabular-nums leading-none"><?php echo $commercialCount; ?></span>
                </button>
                <button onclick="setClientFilterTab('Industrial', this)" class="client-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                    <span>Industrial</span>
                    <span class="px-2 py-0.5 rounded-md bg-rose-100/80 text-rose-700 text-[10px] font-mono tabular-nums leading-none"><?php echo $industrialCount; ?></span>
                </button>
                <button onclick="setClientFilterTab('Agricultural', this)" class="client-filter-btn h-8 px-3.5 rounded-xl font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 shrink-0 transition-all inline-flex items-center gap-2 btn-press">
                    <span>Agricultural</span>
                    <span class="px-2 py-0.5 rounded-md bg-amber-100/80 text-amber-700 text-[10px] font-mono tabular-nums leading-none"><?php echo $agriCount; ?></span>
                </button>
            </div>

            <div class="text-xs font-semibold text-slate-500 shrink-0">
                Showing <span id="visibleClientsCount" class="font-mono font-bold text-slate-900 tabular-nums"><?php echo $totalClientsCount; ?></span> of <span class="font-mono font-bold text-slate-700 tabular-nums"><?php echo $totalClientsCount; ?></span> accounts
            </div>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4. CLIENT DIRECTORY DISPLAY (GRID & TABLE)     -->
    <!-- ============================================== -->
    <div id="clientsContainer">
        <!-- View 1: Card Grid View -->
        <div id="clientsGridView" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 sm:gap-6">
            <?php foreach ($clientsList as $c): ?>
                <?php 
                    $bill = (float)($c['monthly_electric_bill'] ?? 0);
                    $rate = (float)($c['utility_rate'] ?? 14.81);
                    $monthlyKwh = $rate > 0 ? round($bill / $rate) : 0;
                    
                    // Client Type Badge & Avatar Colors
                    $typeClass = 'craft-badge-neutral';
                    $avatarClass = 'bg-slate-100 text-slate-700 border-slate-200';
                    if ($c['client_type'] === 'Residential') {
                        $typeClass = 'craft-badge-blue';
                        $avatarClass = 'bg-sky-50 text-sky-700 border-sky-200/80';
                    } elseif ($c['client_type'] === 'Commercial') {
                        $typeClass = 'craft-badge-blue';
                        $avatarClass = 'bg-indigo-50 text-indigo-700 border-indigo-200/80';
                    } elseif ($c['client_type'] === 'Agricultural') {
                        $typeClass = 'craft-badge-amber';
                        $avatarClass = 'bg-amber-50 text-amber-700 border-amber-200/80';
                    } elseif ($c['client_type'] === 'Industrial') {
                        $typeClass = 'craft-badge-rose';
                        $avatarClass = 'bg-rose-50 text-rose-700 border-rose-200/80';
                    }

                    // Avatar Initials
                    $initials = '';
                    $cleanName = preg_replace('/^(Atty\.|Dr\.|Engr\.|Mr\.|Ms\.|Mrs\.)\s+/i', '', $c['client_name']);
                    $parts = explode(' ', trim($cleanName));
                    if (count($parts) >= 2) {
                        $initials = strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
                    } else {
                        $initials = strtoupper(substr($cleanName, 0, 2));
                    }
                ?>
                <div class="client-card layer-surface rounded-2xl border border-slate-200/90 shadow-soft-sm hover:shadow-soft-lg hover:border-slate-300 transition-all duration-200 flex flex-col p-5 sm:p-5.5 group relative bg-white"
                     data-name="<?php echo strtolower(htmlspecialchars($c['client_name'])); ?>"
                     data-code="<?php echo strtolower(htmlspecialchars($c['client_code'])); ?>"
                     data-contact="<?php echo strtolower(htmlspecialchars($c['contact_person'] ?? '')); ?>"
                     data-phone="<?php echo htmlspecialchars($c['client_phone'] ?? ''); ?>"
                     data-email="<?php echo strtolower(htmlspecialchars($c['client_email'] ?? '')); ?>"
                     data-address="<?php echo strtolower(htmlspecialchars(($c['site_address'] ?? '') . ' ' . ($c['city'] ?? '') . ' ' . ($c['province'] ?? ''))); ?>"
                     data-type="<?php echo htmlspecialchars($c['client_type']); ?>"
                     data-utility="<?php echo htmlspecialchars($c['utility_provider'] ?? 'NEECO'); ?>"
                     data-bill="<?php echo $bill; ?>"
                     data-created="<?php echo strtotime($c['created_at']); ?>">
                    
                    <!-- Card Header: Avatar, Code, Category, Client Name -->
                    <div class="flex items-start gap-3.5 mb-3.5">
                        <div class="w-11 h-11 rounded-xl <?php echo $avatarClass; ?> border font-black text-sm flex items-center justify-center shrink-0 select-none shadow-2xs">
                            <?php echo $initials; ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 mb-1.5 flex-wrap">
                                <span class="text-[10px] font-mono font-bold text-slate-500 bg-slate-100 border border-slate-200/80 px-2 py-0.5 rounded-md tabular-nums leading-none">
                                    <?php echo htmlspecialchars($c['client_code']); ?>
                                </span>
                                <span class="<?php echo $typeClass; ?> text-[9px] font-bold uppercase tracking-wider py-0.5 px-2">
                                    <?php echo htmlspecialchars($c['client_type']); ?>
                                </span>
                            </div>
                            <h3 class="text-base font-bold text-slate-900 truncate tracking-tight group-hover:text-sky-600 transition-colors leading-snug cursor-pointer" 
                                title="<?php echo htmlspecialchars($c['client_name']); ?>"
                                onclick="openClientDossierModal(<?php echo $c['id']; ?>)">
                                <?php echo htmlspecialchars($c['client_name']); ?>
                            </h3>
                            <?php if (!empty($c['contact_person'])): ?>
                                <div class="text-xs font-semibold text-slate-500 truncate flex items-center gap-1.5 mt-1">
                                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                    <span><?php echo htmlspecialchars($c['contact_person']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Contact & Location Strip (Airy, clean rows with subtle border) -->
                    <div class="space-y-2.5 text-xs text-slate-600 py-3.5 border-t border-slate-100/90">
                        <!-- Phone Row -->
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2.5 truncate">
                                <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <a href="tel:<?php echo htmlspecialchars($c['client_phone'] ?? ''); ?>" class="font-mono tabular-nums text-slate-800 hover:text-sky-600 font-bold transition-colors truncate">
                                    <?php echo !empty($c['client_phone']) ? htmlspecialchars($c['client_phone']) : '<span class="text-slate-400 italic font-sans font-normal">No phone registered</span>'; ?>
                                </a>
                            </div>
                            <?php if (!empty($c['client_phone'])): ?>
                                <button type="button" onclick="copyToClipboard('<?php echo htmlspecialchars($c['client_phone']); ?>')" class="text-slate-500 hover:text-slate-900 text-[10px] font-mono font-bold px-2.5 py-1 rounded-md bg-white border border-slate-200/80 hover:border-slate-300 shadow-2xs transition-all shrink-0 active:scale-95 inline-flex items-center" title="Copy Phone Number">
                                    Copy
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Email Row -->
                        <div class="flex items-center gap-2.5 truncate">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            <a href="mailto:<?php echo htmlspecialchars($c['client_email'] ?? ''); ?>" class="text-slate-600 hover:text-sky-600 truncate transition-colors">
                                <?php echo !empty($c['client_email']) ? htmlspecialchars($c['client_email']) : '<span class="text-slate-400 italic">No email address</span>'; ?>
                            </a>
                        </div>

                        <!-- Location Row -->
                        <div class="flex items-start gap-2.5 pt-0.5">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <div class="min-w-0">
                                <span class="text-[11px] text-slate-700 font-medium line-clamp-1" title="<?php echo htmlspecialchars($c['site_address'] ?? ''); ?>">
                                    <?php echo !empty($c['site_address']) ? htmlspecialchars($c['site_address']) : '<span class="text-slate-400 italic">No street address</span>'; ?>
                                </span>
                                <?php if (!empty($c['city']) || !empty($c['province'])): ?>
                                    <span class="text-[10px] text-slate-400 font-semibold block mt-0.5">
                                        <?php echo htmlspecialchars(implode(', ', array_filter([$c['city'] ?? '', $c['province'] ?? '', $c['postal_code'] ?? '']))); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Utility & Electricity Consumption Profile Callout -->
                    <div class="p-3.5 bg-slate-50/90 rounded-xl border border-slate-200/70 flex items-center justify-between text-xs mt-1">
                        <div>
                            <span class="text-[10px] text-slate-400 font-mono font-bold uppercase tracking-wider block">Monthly Power Bill</span>
                            <div class="flex items-baseline gap-1 mt-0.5">
                                <span class="text-xs font-bold text-slate-400">₱</span>
                                <span class="font-black text-slate-900 font-mono text-lg tracking-tight tabular-nums"><?php echo number_format($bill, 0); ?></span>
                            </div>
                            <?php if ($monthlyKwh > 0): ?>
                                <span class="text-[10px] text-slate-500 font-mono block mt-0.5 tabular-nums">≈ <?php echo number_format($monthlyKwh); ?> kWh / mo</span>
                            <?php else: ?>
                                <span class="text-[10px] text-slate-400 font-sans italic block mt-0.5">Bill unrecorded</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] text-slate-400 font-mono font-bold uppercase tracking-wider block">Utility Grid</span>
                            <span class="font-bold text-slate-800 text-xs block mt-0.5"><?php echo htmlspecialchars($c['utility_provider'] ?? 'NEECO'); ?></span>
                            <span class="text-[10px] text-slate-500 font-mono font-medium tabular-nums">₱<?php echo number_format($rate, 2); ?>/kWh</span>
                        </div>
                    </div>

                    <!-- Notes Snippet if present -->
                    <?php if (!empty($c['notes'])): ?>
                        <div class="text-[11px] text-slate-500 line-clamp-1 italic px-2.5 py-1 mt-3 border-l-2 border-slate-300 bg-slate-50/50 rounded-r-lg">
                            "<?php echo htmlspecialchars($c['notes']); ?>"
                        </div>
                    <?php endif; ?>

                    <!-- Card Actions Footer (Sticky to bottom via mt-auto, exact h-10 parity across all buttons) -->
                    <div class="mt-auto pt-4 border-t border-slate-100 flex items-center justify-between gap-2.5">
                        <!-- Primary Action: Create Proposal -->
                        <a href="quotations.php?client_id=<?php echo $c['id']; ?>&create=1" 
                           class="flex-1 h-10 px-4 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold tracking-wide transition-all inline-flex items-center justify-center gap-2 btn-press shadow-xs hover:shadow-md"
                           title="Create solar proposal for this client">
                            <svg class="w-3.5 h-3.5 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span>Create Quote</span>
                        </a>

                        <!-- View Dossier -->
                        <button type="button" onclick="openClientDossierModal(<?php echo $c['id']; ?>)" class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 inline-flex items-center justify-center transition-colors btn-press shadow-2xs shrink-0" title="View Full Dossier">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </button>

                        <!-- Edit Client -->
                        <button type="button" onclick="editClient(<?php echo htmlspecialchars(json_encode($c)); ?>)" title="Edit Client" class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 inline-flex items-center justify-center transition-colors btn-press shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </button>

                        <!-- Delete Client -->
                        <button type="button" onclick="confirmDeleteClient(<?php echo $c['id']; ?>, '<?php echo addslashes($c['client_name']); ?>')" title="Delete Client" class="w-10 h-10 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 inline-flex items-center justify-center transition-colors btn-press shrink-0 border border-rose-100">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- View 2: High-Density Table View (Standardized h-8 action buttons) -->
        <div id="clientsTableView" class="hidden layer-surface rounded-2xl border border-slate-200/90 shadow-soft-sm overflow-hidden bg-white">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-[10px] font-mono uppercase tracking-wider text-slate-500 font-bold border-b border-slate-200/80">
                        <tr>
                            <th class="py-3.5 px-4 sm:px-5">Client &amp; Code</th>
                            <th class="py-3.5 px-3.5">Classification</th>
                            <th class="py-3.5 px-3.5">Contact</th>
                            <th class="py-3.5 px-3.5">Site Location</th>
                            <th class="py-3.5 px-3.5">Monthly Bill</th>
                            <th class="py-3.5 px-3.5">Utility Connection</th>
                            <th class="py-3.5 px-4 sm:px-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium">
                        <?php foreach ($clientsList as $c): ?>
                            <?php 
                                $bill = (float)($c['monthly_electric_bill'] ?? 0);
                                $rate = (float)($c['utility_rate'] ?? 14.81);
                                $monthlyKwh = $rate > 0 ? round($bill / $rate) : 0;

                                // Avatar Initials
                                $initials = '';
                                $cleanName = preg_replace('/^(Atty\.|Dr\.|Engr\.|Mr\.|Ms\.|Mrs\.)\s+/i', '', $c['client_name']);
                                $parts = explode(' ', trim($cleanName));
                                if (count($parts) >= 2) {
                                    $initials = strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
                                } else {
                                    $initials = strtoupper(substr($cleanName, 0, 2));
                                }

                                $typeClass = 'craft-badge-neutral';
                                if ($c['client_type'] === 'Residential') $typeClass = 'craft-badge-blue';
                                elseif ($c['client_type'] === 'Commercial') $typeClass = 'craft-badge-blue';
                                elseif ($c['client_type'] === 'Agricultural') $typeClass = 'craft-badge-amber';
                                elseif ($c['client_type'] === 'Industrial') $typeClass = 'craft-badge-rose';
                            ?>
                            <tr class="client-table-row hover:bg-slate-50/80 transition-colors"
                                data-name="<?php echo strtolower(htmlspecialchars($c['client_name'])); ?>"
                                data-code="<?php echo strtolower(htmlspecialchars($c['client_code'])); ?>"
                                data-contact="<?php echo strtolower(htmlspecialchars($c['contact_person'] ?? '')); ?>"
                                data-phone="<?php echo htmlspecialchars($c['client_phone'] ?? ''); ?>"
                                data-email="<?php echo strtolower(htmlspecialchars($c['client_email'] ?? '')); ?>"
                                data-address="<?php echo strtolower(htmlspecialchars(($c['site_address'] ?? '') . ' ' . ($c['city'] ?? '') . ' ' . ($c['province'] ?? ''))); ?>"
                                data-type="<?php echo htmlspecialchars($c['client_type']); ?>"
                                data-utility="<?php echo htmlspecialchars($c['utility_provider'] ?? 'NEECO'); ?>"
                                data-bill="<?php echo $bill; ?>"
                                data-created="<?php echo strtotime($c['created_at']); ?>">
                                
                                <td class="py-3.5 px-4 sm:px-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0 border border-slate-200 select-none">
                                            <?php echo $initials; ?>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 hover:text-sky-600 cursor-pointer truncate" onclick="openClientDossierModal(<?php echo $c['id']; ?>)">
                                                <?php echo htmlspecialchars($c['client_name']); ?>
                                            </div>
                                            <div class="text-[10px] font-mono text-slate-400 mt-0.5 tabular-nums">
                                                <?php echo htmlspecialchars($c['client_code']); ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3.5 px-3.5">
                                    <span class="<?php echo $typeClass; ?> text-[10px] font-bold uppercase py-0.5 px-2">
                                        <?php echo htmlspecialchars($c['client_type']); ?>
                                    </span>
                                </td>

                                <td class="py-3.5 px-3.5 text-slate-700">
                                    <?php if (!empty($c['contact_person'])): ?>
                                        <div class="font-bold text-slate-800"><?php echo htmlspecialchars($c['contact_person']); ?></div>
                                    <?php endif; ?>
                                    <div class="font-mono text-xs text-slate-600 tabular-nums"><?php echo !empty($c['client_phone']) ? htmlspecialchars($c['client_phone']) : '<span class="text-slate-400 italic">No phone</span>'; ?></div>
                                    <div class="text-[11px] text-slate-400 truncate max-w-[140px]"><?php echo htmlspecialchars($c['client_email'] ?? ''); ?></div>
                                </td>

                                <td class="py-3.5 px-3.5 text-slate-600 max-w-[200px]">
                                    <div class="truncate" title="<?php echo htmlspecialchars($c['site_address'] ?? ''); ?>"><?php echo !empty($c['site_address']) ? htmlspecialchars($c['site_address']) : '<span class="text-slate-400 italic">No street address</span>'; ?></div>
                                    <div class="text-[10px] text-slate-400 font-semibold"><?php echo htmlspecialchars(implode(', ', array_filter([$c['city'] ?? '', $c['province'] ?? '']))); ?></div>
                                </td>

                                <td class="py-3.5 px-3.5 font-mono">
                                    <div class="font-black text-slate-900 tabular-nums">₱<?php echo number_format($bill, 0); ?></div>
                                    <?php if ($monthlyKwh > 0): ?>
                                        <div class="text-[10px] text-slate-400 font-sans tabular-nums">≈ <?php echo number_format($monthlyKwh); ?> kWh</div>
                                    <?php endif; ?>
                                </td>

                                <td class="py-3.5 px-3.5">
                                    <div class="font-bold text-slate-800 text-xs"><?php echo htmlspecialchars($c['utility_provider'] ?? 'NEECO'); ?></div>
                                    <div class="text-[10px] font-mono text-slate-500 tabular-nums">₱<?php echo number_format($rate, 2); ?>/kWh</div>
                                </td>

                                <td class="py-3.5 px-4 sm:px-5 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="quotations.php?client_id=<?php echo $c['id']; ?>&create=1" class="h-8 px-3 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold transition-all shadow-2xs inline-flex items-center gap-1.5 btn-press" title="Create Solar Proposal">
                                            <svg class="w-3 h-3 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Quote</span>
                                        </a>
                                        <button type="button" onclick="openClientDossierModal(<?php echo $c['id']; ?>)" title="View Details" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600 transition-colors inline-flex items-center justify-center btn-press">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <button type="button" onclick="editClient(<?php echo htmlspecialchars(json_encode($c)); ?>)" title="Edit Client" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-600 transition-colors inline-flex items-center justify-center btn-press">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                        <button type="button" onclick="confirmDeleteClient(<?php echo $c['id']; ?>, '<?php echo addslashes($c['client_name']); ?>')" title="Delete Client" class="w-8 h-8 rounded-lg hover:bg-rose-50 text-rose-600 transition-colors inline-flex items-center justify-center btn-press">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Empty Results Placeholder -->
        <div id="noClientsFound" class="hidden py-16 px-6 text-center layer-surface rounded-2xl border border-slate-200/90 shadow-soft-sm bg-white">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center text-xl font-bold mb-3 border border-slate-200/60">
                <svg class="w-6 h-6 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <h3 class="text-base font-bold text-slate-800">No matching client accounts</h3>
            <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">No client records match the current filter and search criteria. Clear your search or add a new account.</p>
            <div class="mt-5 flex items-center justify-center gap-3">
                <button type="button" onclick="clearClientSearch()" class="h-10 px-5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition-all btn-press inline-flex items-center justify-center">
                    Clear Filters
                </button>
                <button type="button" onclick="openClientModal()" class="h-10 px-6 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition-all btn-press inline-flex items-center justify-center gap-2">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                    <span>+ Add Client</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: ADD / EDIT CLIENT                       -->
<!-- ============================================== -->
<div id="clientFormModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 sm:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-3xl max-h-[90vh] sm:max-h-[86vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl bg-white" id="clientFormModalCard">
        <!-- Header -->
        <div class="px-7 sm:px-8 py-5 border-b border-slate-100/90 flex justify-between items-start bg-slate-50/90 shrink-0">
            <div class="space-y-1">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    </span>
                    <div>
                        <h3 id="clientFormTitle" class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">Add New Client Account</h3>
                    </div>
                </div>
                <p class="text-xs text-slate-500 max-w-md pt-0.5 leading-relaxed">
                    Provide customer contact details, installation site location, and utility billing profile.
                </p>
            </div>
            
            <button type="button" onclick="closeClientModal()" class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-700 transition-colors hover:bg-slate-200/60 btn-press inline-flex items-center justify-center" title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="clientForm" class="flex-1 flex flex-col min-h-0 overflow-hidden">
            <input type="hidden" name="action" value="save_client">
            <input type="hidden" name="client_id" id="clientFieldId" value="">

            <!-- Scrollable Body with Clean Section Separation -->
            <div class="flex-1 overflow-y-auto custom-scrollbar p-7 sm:p-8 space-y-6 min-h-0 text-xs">
                <!-- Section 1: Customer Profile & Contact -->
                <div>
                    <div class="flex items-center gap-2 mb-3.5">
                        <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">1</span>
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Client Information</span>
                    </div>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-5">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Client Name / Business Entity <span class="text-rose-500">*</span></label>
                                <input type="text" name="client_name" id="clientFieldName" required placeholder="e.g. Atty. Roberto Tan or Sy Commercial Cold Storage" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-bold text-slate-900 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Account Classification</label>
                                <select name="client_type" id="clientFieldType" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                                    <option value="Residential" selected>Residential</option>
                                    <option value="Commercial">Commercial</option>
                                    <option value="Industrial">Industrial</option>
                                    <option value="Agricultural">Agricultural</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-5">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Contact Person</label>
                                <input type="text" name="contact_person" id="clientFieldContact" placeholder="e.g. Roberto Tan" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Phone Number</label>
                                <input type="text" name="client_phone" id="clientFieldPhone" placeholder="0917-000-0000" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-bold font-mono tabular-nums text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Email Address</label>
                                <input type="email" name="client_email" id="clientFieldEmail" placeholder="client@example.com" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Site Location -->
                <div class="pt-5 border-t border-slate-100">
                    <div class="flex items-center gap-2 mb-3.5">
                        <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">2</span>
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Installation Site Address</span>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Street Address / Landmark</label>
                            <input type="text" name="site_address" id="clientFieldAddress" placeholder="Lot / Block, Street, Barangay, Subdivision" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-5">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">City / Municipality</label>
                                <input type="text" name="city" id="clientFieldCity" placeholder="e.g. Cabanatuan City" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Province</label>
                                <input type="text" name="province" id="clientFieldProvince" placeholder="e.g. Nueva Ecija" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Postal Code</label>
                                <input type="text" name="postal_code" id="clientFieldPostal" placeholder="3100" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-mono tabular-nums text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Utility Provider & Monthly Bill -->
                <div class="pt-5 border-t border-slate-100">
                    <div class="flex items-center gap-2 mb-3.5">
                        <span class="w-5 h-5 rounded-md bg-slate-100 text-slate-600 flex items-center justify-center font-mono text-[10px] font-bold">3</span>
                        <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Electricity &amp; Utility Details</span>
                    </div>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-5">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Monthly Electric Bill (₱)</label>
                                <input type="number" step="100" name="monthly_electric_bill" id="clientFieldBill" placeholder="e.g. 15000" class="no-spinner w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-bold font-mono tabular-nums text-slate-900 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-[11px] font-bold text-slate-700">Utility Provider</label>
                                    <a href="utility_rates.php" target="_blank" class="text-[10px] font-bold text-[#0091ea] hover:text-blue-700 hover:underline flex items-center gap-1">
                                        <span>Manage Rates</span>
                                    </a>
                                </div>
                                <select name="utility_provider" id="clientFieldUtility" onchange="onClientUtilityChange(this.value)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                                    <?php if (!empty($utilityRatesList)): ?>
                                        <?php foreach ($utilityRatesList as $ur): ?>
                                            <?php $isDef = ((int)$ur['is_default'] === 1); ?>
                                            <option value="<?php echo htmlspecialchars($ur['provider_name']); ?>" 
                                                    data-rate="<?php echo number_format((float)$ur['total_rate_kwh'], 2, '.', ''); ?>"
                                                    <?php echo $isDef ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($ur['provider_name']); ?> (₱<?php echo number_format((float)$ur['total_rate_kwh'], 2); ?>/kWh)<?php echo $isDef ? ' - Default' : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="NEECO" data-rate="14.81" selected>NEECO (Nueva Ecija) — ₱14.81/kWh</option>
                                        <option value="Meralco" data-rate="14.78">Meralco — ₱14.78/kWh</option>
                                        <option value="CEC" data-rate="13.50">CEC (Cagayan Electric) — ₱13.50/kWh</option>
                                        <option value="VECO" data-rate="14.90">VECO (Visayan Electric) — ₱14.90/kWh</option>
                                        <option value="Standard" data-rate="12.00">Standard PH Tariff — ₱12.00/kWh</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Tariff Rate (₱/kWh)</label>
                                <input type="number" step="0.01" name="utility_rate" id="clientFieldRate" value="14.81" class="no-spinner w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs font-bold font-mono tabular-nums text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 transition-all">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Notes / Installation Nuances</label>
                            <textarea name="notes" id="clientFieldNotes" rows="2" placeholder="Roof framing profile, azimuth direction, electrical service breaker ampacity, special access instructions..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200/90 rounded-xl text-xs text-slate-800 outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-800 resize-none transition-all"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer: Grounded, generous padding, concentric radius cushion -->
            <div class="flex items-center justify-end gap-3 px-6 sm:px-8 py-4.5 sm:py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl shrink-0">
                <button type="button" onclick="closeClientModal()" class="h-10 px-5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs transition-colors btn-press shadow-2xs inline-flex items-center justify-center whitespace-nowrap">
                    Cancel
                </button>
                <button type="submit" id="saveClientBtn" class="h-10 pl-4 pr-7 sm:pl-5 sm:pr-8 bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 2rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Client Record</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: CLIENT DOSSIER & LINKED HISTORY        -->
<!-- ============================================== -->
<div id="clientDossierModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 sm:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-4xl max-h-[90vh] sm:max-h-[86vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl bg-white" id="clientDossierModalCard">
        <!-- Header -->
        <div class="px-7 sm:px-8 py-5.5 border-b border-slate-100/90 flex justify-between items-start bg-slate-50/90 shrink-0">
            <div class="space-y-1">
                <div class="flex items-center gap-3.5">
                    <div id="dossierAvatar" class="w-11 h-11 rounded-xl bg-slate-900 text-white font-black text-sm flex items-center justify-center shrink-0 shadow-xs border border-slate-800">
                        CL
                    </div>
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <span id="dossierCode" class="text-[10px] font-mono font-bold text-slate-500 bg-slate-100 px-2.5 py-0.5 rounded-md border border-slate-200 tabular-nums">CLI-202610-01</span>
                            <span id="dossierType" class="craft-badge-blue text-[9px] font-bold uppercase py-0.5 px-2.5">Residential</span>
                        </div>
                        <h3 id="dossierName" class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight leading-snug">Client Name</h3>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" onclick="closeClientDossierModal()" class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-700 transition-colors hover:bg-slate-200/60 btn-press inline-flex items-center justify-center" title="Close Dossier">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Scrollable Body with Clean Section Separation -->
        <div class="flex-1 overflow-y-auto custom-scrollbar p-7 sm:p-8 space-y-6 min-h-0 text-xs">
            <!-- Contact & Location Quick Strip -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 p-5 rounded-2xl bg-slate-50/90 border border-slate-200/80 text-xs">
                <div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase font-mono tracking-wider block mb-1">Direct Phone</span>
                    <div class="flex items-center gap-2">
                        <a id="dossierPhoneLink" href="#" class="font-bold font-mono tabular-nums text-slate-800 hover:text-sky-600 transition-colors truncate text-xs">0917-000-0000</a>
                        <button type="button" id="dossierCopyPhoneBtn" onclick="copyDossierPhone()" class="text-slate-500 hover:text-slate-800 text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-white border border-slate-200 shadow-2xs transition-all active:scale-95 shrink-0" title="Copy Phone Number">
                            Copy
                        </button>
                    </div>
                </div>
                <div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase font-mono tracking-wider block mb-1">Email Address</span>
                    <div class="flex items-center gap-2">
                        <a id="dossierEmailLink" href="#" class="font-bold text-slate-800 hover:text-sky-600 transition-colors truncate block text-xs">client@example.com</a>
                        <button type="button" id="dossierCopyEmailBtn" onclick="copyDossierEmail()" class="text-slate-500 hover:text-slate-800 text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-white border border-slate-200 shadow-2xs transition-all active:scale-95 shrink-0" title="Copy Email Address">
                            Copy
                        </button>
                    </div>
                </div>
                <div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase font-mono tracking-wider block mb-1">Site Location</span>
                    <span id="dossierAddress" class="font-semibold text-slate-800 truncate block text-xs">Quezon City, Metro Manila</span>
                </div>
            </div>

            <!-- Utility & Power Consumption Metrics -->
            <div class="layer-inset p-5 rounded-2xl border border-slate-200/90 space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 shadow-xs"></span> Electricity &amp; Utility Benchmark
                    </span>
                    <span id="dossierUtilityProvider" class="craft-badge-blue text-[10px] font-mono font-bold">NEECO (₱14.81/kWh)</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 text-xs">
                    <div class="p-4 bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                        <span class="text-[10px] text-slate-400 uppercase font-mono font-bold tracking-wider block mb-1.5">Recorded Monthly Bill</span>
                        <span id="dossierBill" class="text-2xl font-black text-slate-900 font-mono tracking-tight tabular-nums">₱18,500</span>
                    </div>
                    <div class="p-4 bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                        <span class="text-[10px] text-slate-400 uppercase font-mono font-bold tracking-wider block mb-1.5">Est. Monthly Consumption</span>
                        <span id="dossierMonthlyKwh" class="text-2xl font-black text-sky-600 font-mono tracking-tight tabular-nums">1,249 kWh/mo</span>
                    </div>
                    <div class="p-4 bg-white rounded-xl border border-slate-200/80 shadow-2xs">
                        <span class="text-[10px] text-slate-400 uppercase font-mono font-bold tracking-wider block mb-1.5">Est. Annual Power Spend</span>
                        <span id="dossierAnnualSpend" class="text-2xl font-black text-emerald-600 font-mono tracking-tight tabular-nums">₱222,000 / yr</span>
                    </div>
                </div>

                <!-- Zero Bill Advisory Note -->
                <div id="dossierZeroBillNotice" class="hidden text-xs text-amber-800 bg-amber-50/90 border border-amber-200/80 rounded-xl p-3.5 flex items-start gap-2.5">
                    <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div class="leading-relaxed">
                        <span class="font-bold">Monthly power bill is not yet recorded.</span> Estimated monthly consumption and annual utility spend will compute automatically once an electric bill amount is added via <strong>Edit Account</strong>.
                    </div>
                </div>
            </div>

            <!-- Notes Section -->
            <div id="dossierNotesBox" class="p-5 bg-slate-50/90 rounded-2xl border border-slate-200/70 text-xs text-slate-700">
                <span class="font-bold block mb-1 text-slate-900 uppercase tracking-wider text-[10px] font-mono">Notes / Survey Nuances</span>
                <p id="dossierNotes" class="leading-relaxed text-slate-600">No notes available.</p>
            </div>

            <!-- Linked Workspace Records -->
            <div class="space-y-3.5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Linked Records Across Workspace</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- Linked Quotes -->
                    <div class="p-4 bg-white rounded-2xl border border-slate-200 text-xs space-y-3 shadow-2xs">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                            <span class="font-bold text-slate-800">Quotations</span>
                            <span id="dossierQuotesCount" class="px-2.5 py-0.5 rounded-full bg-sky-50 text-sky-700 text-[10px] font-mono font-bold tabular-nums border border-sky-100">0</span>
                        </div>
                        <div id="dossierQuotesList" class="space-y-2 max-h-48 overflow-y-auto custom-scrollbar">
                            <span class="text-slate-400 italic text-[11px]">No quotations linked yet.</span>
                        </div>
                    </div>

                    <!-- Linked Projects -->
                    <div class="p-4 bg-white rounded-2xl border border-slate-200 text-xs space-y-3 shadow-2xs">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                            <span class="font-bold text-slate-800">Projects</span>
                            <span id="dossierProjectsCount" class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-mono font-bold tabular-nums border border-emerald-100">0</span>
                        </div>
                        <div id="dossierProjectsList" class="space-y-2 max-h-48 overflow-y-auto custom-scrollbar">
                            <span class="text-slate-400 italic text-[11px]">No active projects.</span>
                        </div>
                    </div>

                    <!-- Linked Service Tickets -->
                    <div class="p-4 bg-white rounded-2xl border border-slate-200 text-xs space-y-3 shadow-2xs">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                            <span class="font-bold text-slate-800">Service Tickets</span>
                            <span id="dossierMaintCount" class="px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[10px] font-mono font-bold tabular-nums border border-amber-100">0</span>
                        </div>
                        <div id="dossierMaintList" class="space-y-2 max-h-48 overflow-y-auto custom-scrollbar">
                            <span class="text-slate-400 italic text-[11px]">No service tickets.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dossier Footer Actions: Grounded, generous padding, concentric radius cushion -->
        <div class="px-6 sm:px-8 py-4.5 sm:py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 shrink-0">
            <button type="button" onclick="closeClientDossierModal()" class="h-10 px-5 bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap">
                Close
            </button>

            <div class="flex items-center gap-2.5 sm:gap-3 shrink-0">
                <button type="button" onclick="editCurrentDossierClient()" class="h-10 pl-4 pr-5 sm:pl-5 sm:pr-6 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs hover:border-slate-300 transition-all btn-press inline-flex items-center justify-center gap-2 whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.5rem !important;" title="Edit this client account">
                    <svg class="w-4 h-4 text-slate-500 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span>Edit Account</span>
                </button>

                <a id="dossierNewQuoteBtn" href="#" class="h-10 pl-4 pr-7 sm:pl-5 sm:pr-8 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition-all inline-flex items-center justify-center gap-2.5 btn-press shadow-xs hover:shadow-md whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 2rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 shrink-0 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Create Proposal</span>
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    let activeClientFilter = 'all';
    let activeUtilityFilter = 'all';
    let currentSortOrder = 'newest';
    let currentViewMode = 'cards';
    const allClientsData = <?php echo json_encode($clientsList); ?>;

    // Utility Provider default rates (Philippine Benchmarks)
    const UTILITY_TARIFF_MAP = {
        'NEECO': 14.81,
        'Meralco': 14.78,
        'CEC': 13.50,
        'VECO': 14.90,
        'Standard': 12.00
    };

    function onClientUtilityChange(val) {
        if (UTILITY_TARIFF_MAP[val]) {
            document.getElementById('clientFieldRate').value = UTILITY_TARIFF_MAP[val];
        }
    }

    // ==========================================
    // FILTERING, SEARCH & SORTING
    // ==========================================
    function setClientFilterTab(filter, btnEl) {
        activeClientFilter = filter;
        document.querySelectorAll('.client-filter-btn').forEach(btn => {
            btn.classList.remove('bg-slate-900', 'text-white', 'shadow-xs');
            btn.classList.add('text-slate-600', 'hover:text-slate-900', 'hover:bg-slate-100');
            const badge = btn.querySelector('span:last-child');
            if (badge) {
                badge.classList.remove('bg-white/20', 'text-white');
            }
        });
        if (btnEl) {
            btnEl.classList.remove('text-slate-600', 'hover:text-slate-900', 'hover:bg-slate-100');
            btnEl.classList.add('bg-slate-900', 'text-white', 'shadow-xs');
            const badge = btnEl.querySelector('span:last-child');
            if (badge) {
                badge.classList.add('bg-white/20', 'text-white');
            }
        }
        applyClientFilter();
    }

    function clearClientSearch() {
        const input = document.getElementById('clientSearchInput');
        if (input) {
            input.value = '';
            const utilFilter = document.getElementById('clientUtilityFilter');
            if (utilFilter) utilFilter.value = 'all';
            activeUtilityFilter = 'all';
            applyClientFilter();
            input.focus();
        }
    }

    function applyClientFilter() {
        const query = (document.getElementById('clientSearchInput')?.value || '').toLowerCase().trim();
        const utilFilter = (document.getElementById('clientUtilityFilter')?.value || 'all');
        activeUtilityFilter = utilFilter;

        let visibleCount = 0;

        // Card items
        const cards = document.querySelectorAll('.client-card');
        cards.forEach(card => {
            const name = card.getAttribute('data-name') || '';
            const code = card.getAttribute('data-code') || '';
            const contact = card.getAttribute('data-contact') || '';
            const phone = card.getAttribute('data-phone') || '';
            const email = card.getAttribute('data-email') || '';
            const addr = card.getAttribute('data-address') || '';
            const type = card.getAttribute('data-type') || '';
            const utility = card.getAttribute('data-utility') || '';

            const matchesQuery = !query || name.includes(query) || code.includes(query) || contact.includes(query) || phone.includes(query) || email.includes(query) || addr.includes(query);
            
            let matchesCategory = true;
            if (activeClientFilter !== 'all') {
                matchesCategory = (type === activeClientFilter);
            }

            let matchesUtility = true;
            if (activeUtilityFilter !== 'all') {
                matchesUtility = utility.toLowerCase().includes(activeUtilityFilter.toLowerCase());
            }

            if (matchesQuery && matchesCategory && matchesUtility) {
                card.classList.remove('hidden');
                visibleCount++;
            } else {
                card.classList.add('hidden');
            }
        });

        // Table rows
        const rows = document.querySelectorAll('.client-table-row');
        rows.forEach(row => {
            const name = row.getAttribute('data-name') || '';
            const code = row.getAttribute('data-code') || '';
            const contact = row.getAttribute('data-contact') || '';
            const phone = row.getAttribute('data-phone') || '';
            const email = row.getAttribute('data-email') || '';
            const addr = row.getAttribute('data-address') || '';
            const type = row.getAttribute('data-type') || '';
            const utility = row.getAttribute('data-utility') || '';

            const matchesQuery = !query || name.includes(query) || code.includes(query) || contact.includes(query) || phone.includes(query) || email.includes(query) || addr.includes(query);
            
            let matchesCategory = true;
            if (activeClientFilter !== 'all') {
                matchesCategory = (type === activeClientFilter);
            }

            let matchesUtility = true;
            if (activeUtilityFilter !== 'all') {
                matchesUtility = utility.toLowerCase().includes(activeUtilityFilter.toLowerCase());
            }

            if (matchesQuery && matchesCategory && matchesUtility) {
                row.classList.remove('hidden');
            } else {
                row.classList.add('hidden');
            }
        });

        const countEl = document.getElementById('visibleClientsCount');
        if (countEl) countEl.textContent = visibleCount;

        const clearBtn = document.getElementById('clientSearchClearBtn');
        if (clearBtn) clearBtn.classList.toggle('hidden', !query && utilFilter === 'all');

        const noFound = document.getElementById('noClientsFound');
        if (noFound) noFound.classList.toggle('hidden', visibleCount > 0);
    }

    function applyClientSort() {
        const sortVal = document.getElementById('clientSortSelect')?.value || 'newest';
        currentSortOrder = sortVal;

        // Sort Cards
        const gridContainer = document.getElementById('clientsGridView');
        if (gridContainer) {
            const cards = Array.from(gridContainer.querySelectorAll('.client-card'));
            cards.sort((a, b) => compareElements(a, b, sortVal));
            cards.forEach(card => gridContainer.appendChild(card));
        }

        // Sort Table Rows
        const tableBody = document.querySelector('#clientsTableView tbody');
        if (tableBody) {
            const rows = Array.from(tableBody.querySelectorAll('.client-table-row'));
            rows.sort((a, b) => compareElements(a, b, sortVal));
            rows.forEach(row => tableBody.appendChild(row));
        }
    }

    function compareElements(elA, elB, criteria) {
        if (criteria === 'name_asc') {
            return (elA.getAttribute('data-name') || '').localeCompare(elB.getAttribute('data-name') || '');
        } else if (criteria === 'name_desc') {
            return (elB.getAttribute('data-name') || '').localeCompare(elA.getAttribute('data-name') || '');
        } else if (criteria === 'bill_desc') {
            return parseFloat(elB.getAttribute('data-bill') || 0) - parseFloat(elA.getAttribute('data-bill') || 0);
        } else if (criteria === 'bill_asc') {
            return parseFloat(elA.getAttribute('data-bill') || 0) - parseFloat(elB.getAttribute('data-bill') || 0);
        } else {
            // Newest first
            return parseFloat(elB.getAttribute('data-created') || 0) - parseFloat(elA.getAttribute('data-created') || 0);
        }
    }

    function setViewMode(mode) {
        currentViewMode = mode;
        const gridEl = document.getElementById('clientsGridView');
        const tableEl = document.getElementById('clientsTableView');
        const cardsBtn = document.getElementById('viewModeCardsBtn');
        const tableBtn = document.getElementById('viewModeTableBtn');

        if (mode === 'cards') {
            gridEl.classList.remove('hidden');
            tableEl.classList.add('hidden');
            cardsBtn.classList.add('bg-white', 'text-slate-900', 'shadow-xs');
            cardsBtn.classList.remove('text-slate-500');
            tableBtn.classList.remove('bg-white', 'text-slate-900', 'shadow-xs');
            tableBtn.classList.add('text-slate-500');
        } else {
            gridEl.classList.add('hidden');
            tableEl.classList.remove('hidden');
            tableBtn.classList.add('bg-white', 'text-slate-900', 'shadow-xs');
            tableBtn.classList.remove('text-slate-500');
            cardsBtn.classList.remove('bg-white', 'text-slate-900', 'shadow-xs');
            cardsBtn.classList.add('text-slate-500');
        }
    }

    // ==========================================
    // ADD / EDIT CLIENT MODAL
    // ==========================================
    function onClientUtilityChange(val) {
        const sel = document.getElementById('clientFieldUtility');
        const opt = sel ? sel.options[sel.selectedIndex] : null;
        const rate = opt ? parseFloat(opt.getAttribute('data-rate')) : 0;
        if (rate > 0) {
            document.getElementById('clientFieldRate').value = rate.toFixed(2);
        }
    }

    function openClientModal() {
        document.getElementById('clientForm').reset();
        document.getElementById('clientFieldId').value = '';
        document.getElementById('clientFormTitle').textContent = 'Add New Client Account';
        document.getElementById('clientFieldRate').value = '14.81';

        const modal = document.getElementById('clientFormModal');
        const card = document.getElementById('clientFormModalCard');
        modal.scrollTop = 0;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function editClient(client) {
        document.getElementById('clientForm').reset();
        document.getElementById('clientFieldId').value = client.id;
        document.getElementById('clientFormTitle').textContent = `Edit Account: ${client.client_name}`;

        document.getElementById('clientFieldName').value = client.client_name || '';
        document.getElementById('clientFieldType').value = client.client_type || 'Residential';
        document.getElementById('clientFieldContact').value = client.contact_person || '';
        document.getElementById('clientFieldPhone').value = client.client_phone || '';
        document.getElementById('clientFieldEmail').value = client.client_email || '';
        document.getElementById('clientFieldAddress').value = client.site_address || '';
        document.getElementById('clientFieldCity').value = client.city || '';
        document.getElementById('clientFieldProvince').value = client.province || '';
        document.getElementById('clientFieldPostal').value = client.postal_code || '';
        document.getElementById('clientFieldUtility').value = client.utility_provider || 'NEECO';
        document.getElementById('clientFieldRate').value = client.utility_rate || 14.81;
        document.getElementById('clientFieldBill').value = client.monthly_electric_bill || '';
        document.getElementById('clientFieldNotes').value = client.notes || '';

        const modal = document.getElementById('clientFormModal');
        const card = document.getElementById('clientFormModalCard');
        modal.scrollTop = 0;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeClientModal() {
        const modal = document.getElementById('clientFormModal');
        const card = document.getElementById('clientFormModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    document.getElementById('clientForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('saveClientBtn');
        const originalContent = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<svg class="animate-spin w-4 h-4 text-emerald-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> <span>Saving...</span>`;

        const formData = new FormData(this);

        fetch('api/manage_clients.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = originalContent;

            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                } else if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success('Success', data.message);
                } else {
                    alert(data.message);
                }
                closeClientModal();
                setTimeout(() => window.location.reload(), 600);
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error('Validation Notice', data.message || 'Error saving client record.');
                } else {
                    alert(data.message || 'Error saving client');
                }
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = originalContent;
            console.error(err);
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error('Connection Error', 'A network error occurred while saving the client record.');
            } else {
                alert('A network error occurred while saving client.');
            }
        });
    });

    // ==========================================
    // CLIENT DOSSIER MODAL & ACTIONS
    // ==========================================
    let currentDossierClientData = null;

    function editCurrentDossierClient() {
        if (!currentDossierClientData) return;
        closeClientDossierModal();
        setTimeout(() => {
            editClient(currentDossierClientData);
        }, 220);
    }

    function copyDossierPhone() {
        if (currentDossierClientData && currentDossierClientData.client_phone) {
            copyToClipboard(currentDossierClientData.client_phone);
        }
    }

    function copyDossierEmail() {
        if (currentDossierClientData && currentDossierClientData.client_email) {
            copyToClipboard(currentDossierClientData.client_email);
        }
    }

    function openClientDossierModal(clientId) {
        fetch(`api/manage_clients.php?action=get_client&id=${clientId}`)
            .then(res => res.json())
            .then(data => {
                if (!data.success || !data.client) {
                    if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.error('Unavailable', data.message || 'Unable to load client details.');
                    } else {
                        alert(data.message || 'Unable to load client details.');
                    }
                    return;
                }
                populateDossierModal(data);
                
                const modal = document.getElementById('clientDossierModal');
                const card = document.getElementById('clientDossierModalCard');
                modal.scrollTop = 0;
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                setTimeout(() => card.classList.remove('scale-95'), 10);
            })
            .catch(err => {
                console.error(err);
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error('Connection Error', 'Network error loading client dossier.');
                } else {
                    alert('Network error loading client details.');
                }
            });
    }

    function populateDossierModal(data) {
        const c = data.client;
        currentDossierClientData = c;

        document.getElementById('dossierCode').textContent = c.client_code;
        document.getElementById('dossierType').textContent = c.client_type;
        document.getElementById('dossierName').textContent = c.client_name;

        // Initials
        let initials = 'CL';
        const parts = c.client_name.replace(/^(Atty\.|Dr\.|Engr\.|Mr\.|Ms\.|Mrs\.)\s+/i, '').split(' ');
        if (parts.length >= 2) initials = (parts[0][0] + parts[1][0]).toUpperCase();
        else if (c.client_name.length >= 2) initials = c.client_name.substring(0, 2).toUpperCase();
        document.getElementById('dossierAvatar').textContent = initials;

        // Contact info
        const phoneLink = document.getElementById('dossierPhoneLink');
        const emailLink = document.getElementById('dossierEmailLink');
        const copyPhoneBtn = document.getElementById('dossierCopyPhoneBtn');
        const copyEmailBtn = document.getElementById('dossierCopyEmailBtn');

        if (c.client_phone) {
            phoneLink.textContent = c.client_phone;
            phoneLink.href = `tel:${c.client_phone}`;
            phoneLink.classList.remove('text-slate-400', 'italic');
            if (copyPhoneBtn) copyPhoneBtn.classList.remove('hidden');
        } else {
            phoneLink.textContent = 'None recorded';
            phoneLink.href = '#';
            phoneLink.classList.add('text-slate-400', 'italic');
            if (copyPhoneBtn) copyPhoneBtn.classList.add('hidden');
        }

        if (c.client_email) {
            emailLink.textContent = c.client_email;
            emailLink.href = `mailto:${c.client_email}`;
            emailLink.classList.remove('text-slate-400', 'italic');
            if (copyEmailBtn) copyEmailBtn.classList.remove('hidden');
        } else {
            emailLink.textContent = 'None recorded';
            emailLink.href = '#';
            emailLink.classList.add('text-slate-400', 'italic');
            if (copyEmailBtn) copyEmailBtn.classList.add('hidden');
        }

        // Full location address
        const fullAddr = [c.site_address, c.city, c.province, c.postal_code].filter(Boolean).join(', ');
        document.getElementById('dossierAddress').textContent = fullAddr || 'Address pending site survey';

        // Utility & Electricity Benchmark
        const bill = parseFloat(c.monthly_electric_bill || 0);
        const rate = parseFloat(c.utility_rate || 14.81);
        const provider = c.utility_provider || 'Standard';
        const monthlyKwh = rate > 0 ? Math.round(bill / rate) : 0;
        const annualSpend = bill * 12;

        document.getElementById('dossierUtilityProvider').textContent = `${provider} (₱${rate.toFixed(2)}/kWh)`;

        const billEl = document.getElementById('dossierBill');
        const kwhEl = document.getElementById('dossierMonthlyKwh');
        const spendEl = document.getElementById('dossierAnnualSpend');
        const noticeEl = document.getElementById('dossierZeroBillNotice');

        if (bill > 0) {
            billEl.textContent = `₱${bill.toLocaleString('en-US', {maximumFractionDigits: 0})}`;
            billEl.className = 'text-2xl font-black text-slate-900 font-mono tracking-tight tabular-nums';

            kwhEl.textContent = `${monthlyKwh.toLocaleString('en-US')} kWh/mo`;
            kwhEl.className = 'text-2xl font-black text-sky-600 font-mono tracking-tight tabular-nums';

            spendEl.textContent = `₱${annualSpend.toLocaleString('en-US', {maximumFractionDigits: 0})} / yr`;
            spendEl.className = 'text-2xl font-black text-emerald-600 font-mono tracking-tight tabular-nums';

            if (noticeEl) noticeEl.classList.add('hidden');
        } else {
            billEl.textContent = '₱0';
            billEl.className = 'text-2xl font-bold text-slate-400 font-mono tracking-tight tabular-nums';

            kwhEl.textContent = '—';
            kwhEl.className = 'text-2xl font-bold text-slate-400 font-mono tracking-tight tabular-nums';

            spendEl.textContent = '—';
            spendEl.className = 'text-2xl font-bold text-slate-400 font-mono tracking-tight tabular-nums';

            if (noticeEl) noticeEl.classList.remove('hidden');
        }

        // Notes
        const notesBox = document.getElementById('dossierNotesBox');
        if (c.notes) {
            notesBox.classList.remove('hidden');
            document.getElementById('dossierNotes').textContent = c.notes;
        } else {
            notesBox.classList.add('hidden');
        }

        // Linked Quotes list
        const qList = document.getElementById('dossierQuotesList');
        document.getElementById('dossierQuotesCount').textContent = data.linked_quotes?.length || 0;
        if (data.linked_quotes && data.linked_quotes.length > 0) {
            let qHtml = '';
            data.linked_quotes.forEach(q => {
                let qBadge = 'craft-badge-neutral';
                if (q.status === 'Accepted') qBadge = 'craft-badge-emerald';
                else if (q.status === 'Draft') qBadge = 'craft-badge-neutral';
                else if (q.status === 'Expired' || q.status === 'Rejected') qBadge = 'craft-badge-rose';
                else if (q.status === 'Sent') qBadge = 'craft-badge-blue';

                qHtml += `
                    <div class="p-3 rounded-xl bg-slate-50/90 border border-slate-200/70 flex items-center justify-between gap-2.5">
                        <div class="min-w-0 flex-1">
                            <a href="print_quotation.php?id=${q.id}" target="_blank" class="font-mono font-bold text-xs text-slate-900 hover:text-sky-600 transition-colors block truncate tabular-nums">${q.quote_number}</a>
                            <span class="block text-[10px] text-slate-500 tabular-nums truncate mt-0.5 font-medium">${q.system_size_kwp} kWp &bull; ₱${parseFloat(q.contract_amount).toLocaleString('en-US')}</span>
                        </div>
                        <span class="${qBadge} text-[9px] font-bold uppercase tracking-wider py-0.5 px-2 rounded-full whitespace-nowrap shrink-0">${q.status}</span>
                    </div>
                `;
            });
            qList.innerHTML = qHtml;
        } else {
            qList.innerHTML = '<span class="text-slate-400 italic text-[11px] block py-2">No quotations linked yet.</span>';
        }

        // Linked Projects list
        const pList = document.getElementById('dossierProjectsList');
        document.getElementById('dossierProjectsCount').textContent = data.linked_projects?.length || 0;
        if (data.linked_projects && data.linked_projects.length > 0) {
            let pHtml = '';
            data.linked_projects.forEach(p => {
                let statusBadge = 'craft-badge-neutral';
                const st = (p.installation_status || '').toLowerCase();
                if (st.includes('progress') || st.includes('active') || st.includes('commissioning')) {
                    statusBadge = 'craft-badge-blue';
                } else if (st.includes('complete') || st.includes('turned over')) {
                    statusBadge = 'craft-badge-emerald';
                } else if (st.includes('pending') || st.includes('survey')) {
                    statusBadge = 'craft-badge-amber';
                }

                pHtml += `
                    <div class="p-3 rounded-xl bg-slate-50/90 border border-slate-200/70 flex items-center justify-between gap-2.5">
                        <div class="min-w-0 flex-1">
                            <a href="projects.php" class="font-mono font-bold text-xs text-slate-900 hover:text-sky-600 transition-colors block truncate">${p.project_code}</a>
                            <span class="block text-[10px] text-slate-500 truncate mt-0.5 font-medium" title="${p.stage_name || ''}">${p.stage_name || 'Stage ' + p.current_stage}</span>
                        </div>
                        <span class="${statusBadge} text-[9px] font-bold uppercase tracking-wider py-0.5 px-2.5 rounded-full whitespace-nowrap shrink-0">${p.installation_status || 'Active'}</span>
                    </div>
                `;
            });
            pList.innerHTML = pHtml;
        } else {
            pList.innerHTML = '<span class="text-slate-400 italic text-[11px] block py-2">No active projects.</span>';
        }

        // Linked Service Tickets list
        const mList = document.getElementById('dossierMaintList');
        document.getElementById('dossierMaintCount').textContent = data.linked_maintenance?.length || 0;
        if (data.linked_maintenance && data.linked_maintenance.length > 0) {
            let mHtml = '';
            data.linked_maintenance.forEach(m => {
                mHtml += `
                    <div class="p-3 rounded-xl bg-slate-50/90 border border-slate-200/70 flex items-center justify-between gap-2.5">
                        <div class="min-w-0 flex-1">
                            <a href="maintenance.php" class="font-mono font-bold text-xs text-slate-900 hover:text-rose-600 transition-colors block truncate">${m.maintenance_code}</a>
                            <span class="block text-[10px] text-slate-500 truncate mt-0.5 font-medium">${m.service_type}</span>
                        </div>
                        <span class="craft-badge-neutral text-[9px] font-bold uppercase tracking-wider py-0.5 px-2 rounded-full whitespace-nowrap shrink-0">${m.status}</span>
                    </div>
                `;
            });
            mList.innerHTML = mHtml;
        } else {
            mList.innerHTML = '<span class="text-slate-400 italic text-[11px] block py-2">No service tickets.</span>';
        }

        // Footer Launch Links: Pass client ID to autofill on quotations
        const newQuoteBtn = document.getElementById('dossierNewQuoteBtn');
        newQuoteBtn.href = `quotations.php?client_id=${c.id}&create=1`;
    }

    function closeClientDossierModal() {
        const modal = document.getElementById('clientDossierModal');
        const card = document.getElementById('clientDossierModalCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    // ==========================================
    // DELETE CLIENT RECORD
    // ==========================================
    function confirmDeleteClient(clientId, clientName) {
        const proceedDeletion = () => {
            const formData = new FormData();
            formData.append('action', 'delete_client');
            formData.append('id', clientId);

            fetch('api/manage_clients.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof Toast !== 'undefined') {
                        Toast.fire({ icon: 'success', title: data.message });
                    } else if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.success('Record Deleted', data.message);
                    } else {
                        alert(data.message);
                    }
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.error('Delete Failed', data.message || 'Failed to delete client account.');
                    } else {
                        alert(data.message || 'Failed to delete client');
                    }
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error('Connection Error', 'A network error occurred while deleting the client.');
                } else {
                    alert('A network error occurred while deleting client.');
                }
            });
        };

        if (typeof AnaneAlert !== 'undefined' && typeof AnaneAlert.confirmDelete === 'function') {
            AnaneAlert.confirmDelete(
                `Delete "${clientName}"?`,
                'This will permanently remove the client registry account and utility benchmarks from your workspace.',
                proceedDeletion
            );
        } else if (confirm(`Are you sure you want to delete "${clientName}"? This action cannot be undone.`)) {
            proceedDeletion();
        }
    }

    // ==========================================
    // SYNC CLIENTS FROM PROJECTS & QUOTATIONS
    // ==========================================
    function syncClientsWithWorkspace() {
        const btn = document.getElementById('syncClientsBtn');
        const icon = document.getElementById('syncIcon');
        btn.disabled = true;
        icon.classList.add('animate-spin');

        fetch('api/manage_clients.php?action=sync_clients', { method: 'POST' })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                icon.classList.remove('animate-spin');
                if (data.success) {
                    if (typeof Toast !== 'undefined') {
                        Toast.fire({ icon: 'success', title: data.message });
                    } else if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.success('Records Synchronized', data.message);
                    } else {
                        alert(data.message);
                    }
                    setTimeout(() => window.location.reload(), 600);
                } else {
                    if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.error('Sync Notice', data.message || 'Sync failed.');
                    } else {
                        alert(data.message || 'Sync failed');
                    }
                }
            })
            .catch(err => {
                btn.disabled = false;
                icon.classList.remove('animate-spin');
                console.error(err);
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error('Connection Error', 'Network error synchronizing clients.');
                } else {
                    alert('Network error syncing clients.');
                }
            });
    }

    // ==========================================
    // EXPORT CSV
    // ==========================================
    function exportClientsCSV() {
        let csv = 'Client Code,Client Name,Category,Contact Person,Phone,Email,Site Address,City,Province,Postal Code,Utility Provider,Utility Rate (PHP),Monthly Bill (PHP),Notes\n';
        allClientsData.forEach(c => {
            const row = [
                `"${c.client_code}"`,
                `"${(c.client_name || '').replace(/"/g, '""')}"`,
                `"${c.client_type}"`,
                `"${(c.contact_person || '').replace(/"/g, '""')}"`,
                `"${c.client_phone || ''}"`,
                `"${c.client_email || ''}"`,
                `"${(c.site_address || '').replace(/"/g, '""')}"`,
                `"${c.city || ''}"`,
                `"${c.province || ''}"`,
                `"${c.postal_code || ''}"`,
                `"${c.utility_provider || ''}"`,
                c.utility_rate || 0,
                c.monthly_electric_bill || 0,
                `"${(c.notes || '').replace(/"/g, '""')}"`
            ];
            csv += row.join(',') + '\n';
        });

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute('download', `ananeo_clients_${new Date().toISOString().slice(0,10)}.csv`);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        if (typeof Toast !== 'undefined') {
            Toast.fire({ icon: 'success', title: 'Client directory CSV exported' });
        }
    }

    function copyToClipboard(text) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(() => {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: `Copied ${text}` });
                }
            });
        }
    }

    // Modal background click to close & Escape key
    document.addEventListener('DOMContentLoaded', function() {
        const fModal = document.getElementById('clientFormModal');
        if (fModal) {
            fModal.addEventListener('click', function(e) {
                if (e.target === fModal) closeClientModal();
            });
        }
        const dModal = document.getElementById('clientDossierModal');
        if (dModal) {
            dModal.addEventListener('click', function(e) {
                if (e.target === dModal) closeClientDossierModal();
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                e.preventDefault();
                const qSearch = document.getElementById('clientSearchInput');
                if (qSearch) {
                    qSearch.focus();
                    qSearch.select();
                }
            } else if (e.key === 'Escape') {
                if (fModal && !fModal.classList.contains('hidden')) {
                    closeClientModal();
                    return;
                }
                if (dModal && !dModal.classList.contains('hidden')) {
                    closeClientDossierModal();
                    return;
                }
                const qSearch = document.getElementById('clientSearchInput');
                if (qSearch && document.activeElement === qSearch) {
                    clearClientSearch();
                    qSearch.blur();
                }
            }
        });
    });
</script>

<?php require_once 'includes/footer.php'; ?>
