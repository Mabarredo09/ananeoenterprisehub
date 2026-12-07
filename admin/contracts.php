<?php
// admin/contracts.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
global $conn;
require_once __DIR__ . '/api/solar_workflow_schema.php';

$pageTitle = 'Installation Contracts - Ananeo Hub';

// 1. Fetch all Contracts
$contractsRes = $conn->query("SELECT * FROM solar_contracts ORDER BY contract_date DESC, id DESC");
$contractsList = [];
$totalContracts = 0;
$signedCount = 0;
$draftCount = 0;
$completedCount = 0;
$totalContractValue = 0.0;

if ($contractsRes) {
    while ($c = $contractsRes->fetch_assoc()) {
        $contractsList[] = $c;
        $totalContracts++;
        $st = $c['status'] ?? 'Draft';
        if ($st === 'Signed' || $st === 'Active') {
            $signedCount++;
        } elseif ($st === 'Draft' || $st === 'Sent') {
            $draftCount++;
        } elseif ($st === 'Completed') {
            $completedCount++;
        }
        $totalContractValue += (float)($c['total_cost'] ?? 0);
    }
}

// 2. Fetch Quotations for Quick Contract Generator Dropdown
$quotesRes = $conn->query("
    SELECT id, quote_number, client_name, client_phone, site_address, system_size_kwp, system_type, contract_amount, panel_model, inverter_model, battery_specs, target_install_date
    FROM solar_quotations 
    ORDER BY created_at DESC 
    LIMIT 50
");
$recentQuotes = [];
if ($quotesRes) {
    while ($q = $quotesRes->fetch_assoc()) $recentQuotes[] = $q;
}

// 3. Fetch Projects for Quick Contract Generator Dropdown
$projRes = $conn->query("
    SELECT id, project_code, client_name, client_phone, site_address, system_size_kwp, system_type, contract_amount, inverter_model, battery_specs, target_install_date
    FROM solar_projects 
    ORDER BY created_at DESC 
    LIMIT 50
");
$recentProjects = [];
if ($projRes) {
    while ($p = $projRes->fetch_assoc()) $recentProjects[] = $p;
}

require_once 'includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. HEADER & ACTION TOOLBAR                     -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-600">Sales & Proposals</span>
                <span>/</span>
                <span class="text-[#0091ea] font-black uppercase tracking-wider">Contracts</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Installation Contracts</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-blue-50 text-[#0091ea] border border-blue-200">
                    <?php echo $totalContracts; ?> Contracts
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-3xl">
                Manage client agreements, equipment warranties, installation schedules, and authorized signatures.
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <!-- Quick Import from Quotation -->
            <div class="relative inline-block" id="quoteImportDropdownWrapper">
                <button type="button" onclick="toggleDropdown('quoteDropdown')" class="px-3.5 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl shadow-xs transition-colors flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Import from Quote</span>
                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="quoteDropdown" class="hidden absolute right-0 mt-2 w-72 bg-white rounded-2xl shadow-xl border border-slate-200 p-2 z-50 max-h-64 overflow-y-auto custom-scrollbar">
                    <div class="px-2 py-1 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Select Quotation</div>
                    <?php if (empty($recentQuotes)): ?>
                        <div class="p-3 text-xs text-slate-400 text-center">No quotations available</div>
                    <?php else: ?>
                        <?php foreach ($recentQuotes as $rq): ?>
                            <button type="button" onclick="createContractFromQuotation(<?php echo $rq['id']; ?>)" class="w-full text-left p-2 rounded-xl hover:bg-slate-50 transition-colors flex flex-col gap-0.5">
                                <div class="flex items-center justify-between text-xs font-bold text-slate-900">
                                    <span><?php echo htmlspecialchars($rq['quote_number']); ?></span>
                                    <span class="text-[#0091ea]">₱<?php echo number_format($rq['contract_amount'], 0); ?></span>
                                </div>
                                <span class="text-[11px] text-slate-500 truncate"><?php echo htmlspecialchars($rq['client_name']); ?></span>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- New Draft Contract Button -->
            <button type="button" onclick="openContractModal(0)" class="px-4 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black text-xs rounded-xl shadow-lg shadow-emerald-500/20 transition-all flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>+ New Contract</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. KPI METRICS CARDS                           -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        
        <!-- Total Contracts -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Contracts</p>
                <h3 class="text-2xl font-black text-slate-900 mt-1"><?php echo $totalContracts; ?></h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Total records</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-blue-50 border border-blue-100 flex items-center justify-center text-[#0091ea] shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
        </div>

        <!-- Signed & Active -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Signed Contracts</p>
                <h3 class="text-2xl font-black text-emerald-600 mt-1"><?php echo $signedCount; ?></h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Active projects</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-600 shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Pending / Draft -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pending Signature</p>
                <h3 class="text-2xl font-black text-amber-600 mt-1"><?php echo $draftCount; ?></h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Draft or in review</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-amber-50 border border-amber-100 flex items-center justify-center text-amber-600 shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Total Contracted Value -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Value</p>
                <h3 class="text-2xl font-black text-slate-900 mt-1">₱<?php echo number_format($totalContractValue / 1000, 1); ?>k</h3>
                <p class="text-[10px] text-slate-500 mt-0.5">Combined contract value</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-purple-50 border border-purple-100 flex items-center justify-center text-purple-600 shadow-inner">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3. FILTER TABS & SEARCH CONTROLS               -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        
        <!-- Filter Tabs -->
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 custom-scrollbar text-xs">
            <button onclick="setContractFilter('ALL')" id="cTab-ALL" class="contract-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs">
                All (<?php echo $totalContracts; ?>)
            </button>
            <button onclick="setContractFilter('Signed')" id="cTab-Signed" class="contract-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Signed (<?php echo $signedCount; ?>)
            </button>
            <button onclick="setContractFilter('Draft')" id="cTab-Draft" class="contract-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Draft (<?php echo $draftCount; ?>)
            </button>
            <button onclick="setContractFilter('Completed')" id="cTab-Completed" class="contract-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Completed (<?php echo $completedCount; ?>)
            </button>
        </div>

        <!-- Search Bar -->
        <div class="relative flex-1 md:max-w-xs">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" id="contractSearchInput" oninput="applyContractFilters()" placeholder="Search contract, client, address..." class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 4. CONTRACTS TABLE                             -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Contract # & Date</th>
                        <th class="py-3.5 px-4">Client & Location</th>
                        <th class="py-3.5 px-4">System Specs</th>
                        <th class="py-3.5 px-4">Contract Value</th>
                        <th class="py-3.5 px-4">Schedule</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($contractsList)): ?>
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400 font-bold">
                                No installation contracts found. Click "+ New Contract" or import from a quote.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($contractsList as $cnt): 
                            $status = $cnt['status'] ?? 'Draft';
                            $statusBadgeClass = ($status === 'Signed' || $status === 'Active') 
                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200' 
                                : (($status === 'Completed') 
                                    ? 'bg-blue-50 text-[#0091ea] border-blue-200' 
                                    : 'bg-amber-50 text-amber-700 border-amber-200');

                            $hasSig = (int)($cnt['include_installer_signature'] ?? 1) === 1;
                            $searchData = strtolower($cnt['contract_number'] . ' ' . $cnt['client_name'] . ' ' . ($cnt['site_address'] ?? '') . ' ' . ($cnt['panels_spec'] ?? '') . ' ' . ($cnt['inverter_spec'] ?? ''));
                        ?>
                        <tr class="contract-row hover:bg-slate-50/80 transition-colors"
                            data-id="<?php echo $cnt['id']; ?>"
                            data-status="<?php echo htmlspecialchars($status); ?>"
                            data-search="<?php echo htmlspecialchars($searchData); ?>">
                            
                            <!-- Contract Code & Date -->
                            <td class="py-3.5 px-4">
                                <a href="print_contract.php?id=<?php echo $cnt['id']; ?>" class="px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-mono font-bold text-xs inline-block shadow-xs transition-colors" title="View Contract">
                                    <?php echo htmlspecialchars($cnt['contract_number']); ?>
                                </a>
                                <div class="text-[11px] text-slate-500 font-semibold mt-1">
                                    <?php echo date('M d, Y', strtotime($cnt['contract_date'])); ?>
                                </div>
                            </td>

                            <!-- Client & Site -->
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-xs sm:text-sm"><?php echo htmlspecialchars($cnt['client_name']); ?></div>
                                <div class="text-[11px] text-slate-500 truncate max-w-xs mt-0.5" title="<?php echo htmlspecialchars($cnt['site_address']); ?>">
                                    <?php echo htmlspecialchars($cnt['site_address']); ?>
                                </div>
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="text-[10px] text-emerald-600 font-bold"><?php echo htmlspecialchars($cnt['client_phone']); ?></span>
                                    <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($cnt['site_address']); ?>" target="_blank" class="text-[10px] text-[#0091ea] font-bold hover:underline flex items-center gap-0.5">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                        <span>Map</span>
                                    </a>
                                </div>
                            </td>

                            <!-- Solar PV Specs -->
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md bg-blue-50 text-[#0091ea] font-bold text-[11px] border border-blue-100">
                                        <?php echo number_format($cnt['system_capacity_kwp'], 2); ?> kWp <?php echo htmlspecialchars($cnt['system_type']); ?>
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-600 mt-1 truncate max-w-[180px]">
                                    <?php echo htmlspecialchars($cnt['panels_spec']); ?> (<?php echo (int)$cnt['panels_qty']; ?>pcs)
                                </div>
                                <div class="text-[10px] text-slate-400 truncate max-w-[180px]">
                                    Inv: <?php echo htmlspecialchars($cnt['inverter_spec']); ?>
                                </div>
                            </td>

                            <!-- Contract Value & Terms -->
                            <td class="py-3.5 px-4">
                                <div class="text-sm font-black text-slate-900 font-mono">
                                    ₱<?php echo number_format($cnt['total_cost'], 2); ?>
                                </div>
                                <span class="text-[10px] text-slate-500 block mt-0.5">
                                    Installer: <?php echo htmlspecialchars($cnt['installer_name']); ?>
                                </span>
                            </td>

                            <!-- Timeline -->
                            <td class="py-3.5 px-4 text-slate-600 font-semibold">
                                <?php if (!empty($cnt['commence_date'])): ?>
                                    <div class="text-[11px]"><?php echo date('M d, Y', strtotime($cnt['commence_date'])); ?></div>
                                    <div class="text-[10px] text-slate-400">to <?php echo date('M d, Y', strtotime($cnt['completion_date'] ?? $cnt['commence_date'])); ?></div>
                                <?php else: ?>
                                    <span class="text-[11px] text-slate-400">Not scheduled</span>
                                <?php endif; ?>
                            </td>

                            <!-- Status & E-Sign -->
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border <?php echo $statusBadgeClass; ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </span>
                                <?php if (!empty($cnt['client_signature_data'])): ?>
                                    <div class="flex items-center gap-1 text-[9px] font-bold text-emerald-700 mt-1">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        <span>E-Signed <?php echo !empty($cnt['client_signed_at']) ? date('M d', strtotime($cnt['client_signed_at'])) : ''; ?></span>
                                    </div>
                                <?php elseif ($status === 'Draft'): ?>
                                    <div class="text-[9px] font-semibold text-slate-400 mt-0.5">
                                        Pending Client Sig
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Actions -->
                            <td class="py-3.5 px-4 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <!-- E-Sign Quick Action -->
                                    <?php if (!empty($cnt['client_signature_data'])): ?>
                                        <button type="button" onclick="openContractESignModal(<?php echo $cnt['id']; ?>, '<?php echo addslashes($cnt['client_name']); ?>')" class="px-2.5 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl font-bold text-xs transition-all flex items-center gap-1" title="View / Re-Sign E-Signature">
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            <span>Signed</span>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" onclick="openContractESignModal(<?php echo $cnt['id']; ?>, '<?php echo addslashes($cnt['client_name']); ?>')" class="px-2.5 py-1.5 bg-slate-900 hover:bg-slate-800 text-white rounded-xl font-bold text-xs shadow-xs transition-all flex items-center gap-1" title="Collect Client E-Signature">
                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                            <span>E-Sign</span>
                                        </button>
                                    <?php endif; ?>

                                    <!-- Print Official Contract -->
                                    <a href="print_contract.php?id=<?php echo $cnt['id']; ?>" class="px-3 py-1.5 bg-[#0091ea] hover:bg-[#0070ba] text-white rounded-xl font-bold text-xs shadow-xs transition-all flex items-center gap-1" title="View / Print Contract">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        <span>Print</span>
                                    </a>

                                    <!-- Edit Terms Modal Trigger -->
                                    <button type="button" onclick="openContractModal(<?php echo $cnt['id']; ?>)" class="p-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition-colors" title="Edit Contract">
                                        <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>

                                    <!-- Delete Button -->
                                    <button type="button" onclick="deleteContract(<?php echo $cnt['id']; ?>, '<?php echo htmlspecialchars($cnt['contract_number']); ?>')" class="p-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-600 transition-colors" title="Delete Contract">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ============================================== -->
        <!-- MOBILE CONTRACT CARDS FEED (md:hidden)         -->
        <!-- ============================================== -->
        <div class="md:hidden divide-y divide-slate-100 bg-white" id="mobileContractsList">
            <?php if (!empty($contractsList)): ?>
                <?php foreach ($contractsList as $cnt): 
                    $status = $cnt['status'] ?? 'Draft';
                    $statusBadgeClass = ($status === 'Signed' || $status === 'Active') 
                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200' 
                        : (($status === 'Completed') 
                            ? 'bg-blue-50 text-[#0091ea] border-blue-200' 
                            : 'bg-amber-50 text-amber-700 border-amber-200');
                    $searchData = strtolower($cnt['contract_number'] . ' ' . $cnt['client_name'] . ' ' . ($cnt['site_address'] ?? ''));
                ?>
                <div class="p-4 space-y-3 contract-row hover:bg-slate-50 transition-colors"
                     data-id="<?php echo $cnt['id']; ?>"
                     data-status="<?php echo htmlspecialchars($status); ?>"
                     data-search="<?php echo htmlspecialchars($searchData); ?>">
                    
                    <div class="flex items-center justify-between">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono font-bold text-xs">
                            <?php echo htmlspecialchars($cnt['contract_number']); ?>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black border <?php echo $statusBadgeClass; ?>">
                                <?php echo htmlspecialchars($status); ?>
                            </span>
                            <?php if (!empty($cnt['client_signature_data'])): ?>
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-bold">✓ Signed</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div>
                        <div class="font-bold text-slate-900 text-sm"><?php echo htmlspecialchars($cnt['client_name']); ?></div>
                        <div class="text-[11px] text-slate-500 truncate mt-0.5"><?php echo htmlspecialchars($cnt['site_address']); ?></div>
                        <div class="flex items-center gap-2 mt-1 text-[11px]">
                            <?php if (!empty($cnt['client_phone'])): ?>
                                <a href="tel:<?php echo htmlspecialchars($cnt['client_phone']); ?>" class="text-emerald-600 font-bold hover:underline">📞 <?php echo htmlspecialchars($cnt['client_phone']); ?></a>
                            <?php endif; ?>
                            <span class="text-slate-300">•</span>
                            <span class="text-slate-500 font-mono"><?php echo date('M d, Y', strtotime($cnt['contract_date'])); ?></span>
                        </div>
                    </div>

                    <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-between text-xs font-mono">
                        <div>
                            <span class="text-[10px] text-slate-400 block font-sans">System Capacity</span>
                            <span class="font-bold text-[#0091ea]"><?php echo number_format($cnt['system_capacity_kwp'], 2); ?> kWp <?php echo htmlspecialchars($cnt['system_type']); ?></span>
                        </div>
                        <div class="text-right">
                            <span class="text-[10px] text-slate-400 block font-sans">Total Cost</span>
                            <span class="font-black text-slate-900">₱<?php echo number_format($cnt['total_cost'], 2); ?></span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <?php if (!empty($cnt['client_signature_data'])): ?>
                            <button type="button" onclick="openContractESignModal(<?php echo $cnt['id']; ?>, '<?php echo addslashes($cnt['client_name']); ?>')" class="flex-1 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-xl font-bold text-xs flex items-center justify-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                <span>Re-Sign</span>
                            </button>
                        <?php else: ?>
                            <button type="button" onclick="openContractESignModal(<?php echo $cnt['id']; ?>, '<?php echo addslashes($cnt['client_name']); ?>')" class="flex-1 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl font-bold text-xs shadow-xs flex items-center justify-center gap-1.5">
                                ✍️ E-Sign
                            </button>
                        <?php endif; ?>

                        <a href="print_contract.php?id=<?php echo $cnt['id']; ?>" class="flex-1 py-2 bg-[#0091ea] hover:bg-[#0070ba] text-white rounded-xl font-bold text-xs shadow-xs flex items-center justify-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            <span>Print</span>
                        </a>

                        <button type="button" onclick="openContractModal(<?php echo $cnt['id']; ?>)" class="p-2 border border-slate-200 bg-white rounded-xl text-slate-700">
                            <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- 5. DRAFT & CUSTOMIZE CONTRACT MODAL            -->
<!-- ============================================== -->
<div id="contractModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-xs p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="bg-white rounded-3xl max-w-3xl w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 shadow-2xl border border-slate-200 overflow-hidden transform scale-95 transition-transform duration-200" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        
        <!-- Modal Header -->
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-3">
                <span class="w-3.5 h-3.5 rounded-full bg-[#00c853] ring-4 ring-emerald-500/20"></span>
                <div>
                    <h3 class="text-base font-black tracking-tight flex items-center gap-2">
                        <span id="modalContractTitle">Installation Contract</span>
                        <span id="modalContractNumBadge" class="text-xs font-mono font-bold text-emerald-400">CNT-NEW</span>
                    </h3>
                    <p class="text-xs text-slate-300 mt-0.5">Configure client agreement terms, equipment warranties, installation schedule, and payment milestones.</p>
                </div>
            </div>
            <button onclick="closeContractModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="contractForm" onsubmit="handleContractSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 text-xs min-h-0" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="save_contract">
            <input type="hidden" name="id" id="formContractId" value="0">
            <input type="hidden" name="quotation_id" id="formQuotationId" value="">
            <input type="hidden" name="project_id" id="formProjectId" value="">

            <!-- 1. Parties & Location -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                <span class="font-bold text-slate-800 uppercase tracking-wider text-[10px] block">Parties & Installation Location</span>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contract Date <span class="text-rose-500">*</span></label>
                        <input type="date" name="contract_date" id="formContractDate" required value="<?php echo date('Y-m-d'); ?>" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Installer Name</label>
                        <input type="text" name="installer_name" id="formInstallerName" value="John David D. Madrid" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Installer Phone</label>
                        <input type="text" name="installer_phone" id="formInstallerPhone" value="+639512232834" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Client Full Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="client_name" id="formClientName" required placeholder="e.g. Osram Ramos" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Client Phone <span class="text-rose-500">*</span></label>
                        <input type="text" name="client_phone" id="formClientPhone" required placeholder="e.g. +639179312919" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Installation Address <span class="text-rose-500">*</span></label>
                    <input type="text" name="site_address" id="formSiteAddress" required placeholder="e.g. San Jose Del Monte, Bulacan, Philippines" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-medium text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                </div>
            </div>

            <!-- 2. System Hardware Specs & Warranties -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-800 uppercase tracking-wider text-[10px] block">Equipment & Warranties</span>
                    <span class="text-[10px] text-slate-400 font-medium">Hardware specifications</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">System Capacity (kWp) <span class="text-rose-500">*</span></label>
                        <input type="number" step="0.01" name="system_capacity_kwp" id="formSystemKwp" required value="8.06" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-mono font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">System Type</label>
                        <select name="system_type" id="formSystemType" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                            <option value="Hybrid">Hybrid Energy Storage</option>
                            <option value="Grid-Tied">Grid-Tied System</option>
                            <option value="Off-Grid">Off-Grid System</option>
                        </select>
                    </div>
                </div>

                <!-- Panels Row -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 pt-1 items-end">
                    <div class="sm:col-span-6">
                        <label class="block font-bold text-slate-700 mb-1">Solar Panels</label>
                        <input type="text" name="panels_spec" id="formPanelsSpec" value="LONGI BI-FACIAL 620Wp BI-FACIAL" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Quantity</label>
                        <input type="number" name="panels_qty" id="formPanelsQty" value="13" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Warranty (Yrs)</label>
                        <input type="number" name="panels_warranty_years" id="formPanelsWarranty" value="12" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <!-- Inverter Row -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 pt-1 items-end">
                    <div class="sm:col-span-6">
                        <label class="block font-bold text-slate-700 mb-1">Inverter Model</label>
                        <input type="text" name="inverter_spec" id="formInverterSpec" value="GROWATT SPF 6000 ES" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Quantity</label>
                        <input type="number" name="inverter_qty" id="formInverterQty" value="1" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Warranty (Yrs)</label>
                        <input type="number" name="inverter_warranty_years" id="formInverterWarranty" value="5" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <!-- Battery Row -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 pt-1 items-end">
                    <div class="sm:col-span-6">
                        <label class="block font-bold text-slate-700 mb-1">Battery Storage</label>
                        <input type="text" name="battery_spec" id="formBatterySpec" value="CALIDAD LFP 51.2V, 280Ah" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-semibold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Quantity</label>
                        <input type="number" name="battery_qty" id="formBatteryQty" value="1" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Warranty (Yrs)</label>
                        <input type="number" name="battery_warranty_years" id="formBatteryWarranty" value="5" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <div class="pt-1">
                    <label class="block font-bold text-slate-700 mb-1">Workmanship Warranty (Yrs)</label>
                    <input type="number" name="workmanship_warranty_years" id="formWorkmanshipWarranty" value="1" class="w-full sm:w-1/3 px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                </div>
            </div>

            <!-- 3. Timeline & Pricing -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                <span class="font-bold text-slate-800 uppercase tracking-wider text-[10px] block">Schedule & Pricing</span>
                
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Start Date</label>
                        <input type="date" name="commence_date" id="formCommenceDate" value="<?php echo date('Y-m-d', strtotime('+3 days')); ?>" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Target Completion Date</label>
                        <input type="date" name="completion_date" id="formCompletionDate" value="<?php echo date('Y-m-d', strtotime('+5 days')); ?>" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contract Amount (₱) <span class="text-rose-500">*</span></label>
                        <input type="number" step="0.01" name="total_cost" id="formTotalCost" required value="350000.00" oninput="recalcTranches()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-mono font-black text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                    </div>
                </div>

                <!-- Milestone Payment Tranches -->
                <div class="pt-2">
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="font-bold text-slate-800 text-[11px]">Payment Schedule</label>
                        <button type="button" onclick="addTrancheRow()" class="text-[10px] text-[#0091ea] font-bold hover:underline">+ Add Payment Term</button>
                    </div>
                    <div id="tranchesContainer" class="space-y-2">
                        <!-- Populated dynamically -->
                    </div>
                </div>
            </div>

            <!-- 4. E-Signature & Status Options -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200/80">
                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="include_installer_signature" id="formIncludeSignature" value="1" checked class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 mt-0.5">
                        <div>
                            <span class="text-xs font-bold text-emerald-900 block leading-tight">Include Installer Digital Signature</span>
                            <span class="text-[10px] text-emerald-700">Embeds authorized digital signature on the printed agreement.</span>
                        </div>
                    </label>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Contract Status</label>
                    <select name="status" id="formContractStatus" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea] outline-none">
                        <option value="Draft">Draft</option>
                        <option value="Sent">Sent for Review</option>
                        <option value="Signed">Signed</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
            </div>

            </div>
            <!-- Grounded Modal Footer -->
            <div class="px-7 sm:px-8 py-5 border-t border-slate-200/80 bg-slate-50/95 rounded-b-3xl flex items-center justify-between shrink-0">
                <button type="button" onclick="closeContractModal()" class="h-10 btn-action-secondary bg-white hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-bold border border-slate-200 shadow-2xs transition-all btn-press inline-flex items-center justify-center whitespace-nowrap" style="padding-left: 1.25rem !important; padding-right: 1.65rem !important;">
                    Close
                </button>
                <button type="submit" id="saveContractBtn" class="h-10 btn-action-primary bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-xs hover:shadow-md transition-all inline-flex items-center justify-center gap-2 btn-press whitespace-nowrap" style="padding-left: 1.35rem !important; padding-right: 2.15rem !important;">
                    <svg class="w-4 h-4 text-emerald-400 icon-nudge-optical" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                    <span>Save Contract</span>
                </button>
            </div>
        </form>

    </div>
</div>

<script>
    let contractFilter = 'ALL';

    function setContractFilter(status) {
        contractFilter = status;
        document.querySelectorAll('.contract-tab').forEach(tab => {
            tab.className = 'contract-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200';
        });
        const activeTab = document.getElementById(`cTab-${status}`);
        if (activeTab) {
            activeTab.className = 'contract-tab px-3.5 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs';
        }
        applyContractFilters();
    }

    function applyContractFilters() {
        const query = (document.getElementById('contractSearchInput')?.value || '').toLowerCase().trim();
        const allRows = Array.from(document.querySelectorAll('.contract-row'));

        allRows.forEach(row => {
            const status = row.getAttribute('data-status') || '';
            const searchData = row.getAttribute('data-search') || '';

            let matchStatus = true;
            if (contractFilter === 'Signed') {
                matchStatus = (status === 'Signed' || status === 'Active');
            } else if (contractFilter !== 'ALL') {
                matchStatus = (status === contractFilter);
            }

            const matchSearch = (query === '' || searchData.includes(query));
            row.style.display = (matchStatus && matchSearch) ? '' : 'none';
        });
    }

    // Modal Operations
    async function openContractModal(id = 0) {
        document.getElementById('formContractId').value = id;
        const title = document.getElementById('modalContractTitle');
        const badge = document.getElementById('modalContractNumBadge');

        if (id > 0) {
            title.textContent = 'Edit Contract';
            try {
                const res = await fetch(`api/manage_contracts.php?action=get_contract&id=${id}`);
                const data = await res.json();
                if (data.success && data.contract) {
                    const c = data.contract;
                    badge.textContent = c.contract_number;
                    document.getElementById('formQuotationId').value = c.quotation_id || '';
                    document.getElementById('formProjectId').value = c.project_id || '';
                    document.getElementById('formContractDate').value = c.contract_date || '';
                    document.getElementById('formInstallerName').value = c.installer_name || 'John David D. Madrid';
                    document.getElementById('formInstallerPhone').value = c.installer_phone || '+639512232834';
                    document.getElementById('formClientName').value = c.client_name || '';
                    document.getElementById('formClientPhone').value = c.client_phone || '';
                    document.getElementById('formSiteAddress').value = c.site_address || '';
                    document.getElementById('formSystemKwp').value = c.system_capacity_kwp || '8.06';
                    document.getElementById('formSystemType').value = c.system_type || 'Hybrid';
                    document.getElementById('formPanelsSpec').value = c.panels_spec || '';
                    document.getElementById('formPanelsQty').value = c.panels_qty || '13';
                    document.getElementById('formPanelsWarranty').value = c.panels_warranty_years || '12';
                    document.getElementById('formInverterSpec').value = c.inverter_spec || '';
                    document.getElementById('formInverterQty').value = c.inverter_qty || '1';
                    document.getElementById('formInverterWarranty').value = c.inverter_warranty_years || '5';
                    document.getElementById('formBatterySpec').value = c.battery_spec || '';
                    document.getElementById('formBatteryQty').value = c.battery_qty || '1';
                    document.getElementById('formBatteryWarranty').value = c.battery_warranty_years || '5';
                    document.getElementById('formWorkmanshipWarranty').value = c.workmanship_warranty_years || '1';
                    document.getElementById('formCommenceDate').value = c.commence_date || '';
                    document.getElementById('formCompletionDate').value = c.completion_date || '';
                    document.getElementById('formTotalCost').value = c.total_cost || '350000.00';
                    document.getElementById('formContractStatus').value = c.status || 'Draft';
                    document.getElementById('formIncludeSignature').checked = (parseInt(c.include_installer_signature) === 1);

                    renderTranches(c.payment_terms || []);
                }
            } catch(e) {
                console.error(e);
            }
        } else {
            title.textContent = 'New Installation Contract';
            badge.textContent = 'CNT-NEW';
            document.getElementById('contractForm').reset();
            document.getElementById('formContractId').value = '0';
            document.getElementById('formInstallerName').value = 'John David D. Madrid';
            document.getElementById('formInstallerPhone').value = '+639512232834';
            document.getElementById('formIncludeSignature').checked = true;
            renderTranches([
                { amount: 175000, description: 'upon order of the solar panels and other equipment.' },
                { amount: 175000, description: 'upon completion of the installation and commissioning of the system.' }
            ]);
        }

        const modal = document.getElementById('contractModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeContractModal() {
        const modal = document.getElementById('contractModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    // Dynamic Tranches Editor
    function renderTranches(terms) {
        const container = document.getElementById('tranchesContainer');
        container.innerHTML = '';
        if (!Array.isArray(terms) || terms.length === 0) {
            terms = [
                { amount: 175000, description: 'upon order of the solar panels and other equipment.' },
                { amount: 175000, description: 'upon completion of the installation and commissioning of the system.' }
            ];
        }

        terms.forEach((t, idx) => {
            const div = document.createElement('div');
            div.className = 'flex items-center gap-2 tranche-row';
            div.innerHTML = `
                <div class="w-32 shrink-0">
                    <input type="number" step="0.01" name="payment_terms[${idx}][amount]" value="${t.amount || 0}" placeholder="Amount" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 outline-none focus:ring-1 focus:ring-[#0091ea]">
                </div>
                <div class="flex-1">
                    <input type="text" name="payment_terms[${idx}][description]" value="${escapeHtml(t.description || '')}" placeholder="Description (e.g. upon equipment order)" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-medium text-slate-800 outline-none focus:ring-1 focus:ring-[#0091ea]">
                </div>
                <button type="button" onclick="this.closest('.tranche-row').remove()" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-slate-100 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            `;
            container.appendChild(div);
        });
    }

    function addTrancheRow() {
        const rows = document.querySelectorAll('.tranche-row');
        const idx = rows.length;
        const container = document.getElementById('tranchesContainer');
        const div = document.createElement('div');
        div.className = 'flex items-center gap-2 tranche-row';
        div.innerHTML = `
            <div class="w-32 shrink-0">
                <input type="number" step="0.01" name="payment_terms[${idx}][amount]" value="0" placeholder="Amount" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-800 outline-none focus:ring-1 focus:ring-[#0091ea]">
            </div>
            <div class="flex-1">
                <input type="text" name="payment_terms[${idx}][description]" value="" placeholder="e.g. Upon commissioning" class="w-full px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-medium text-slate-800 outline-none focus:ring-1 focus:ring-[#0091ea]">
            </div>
            <button type="button" onclick="this.closest('.tranche-row').remove()" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-slate-100 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
        `;
        container.appendChild(div);
    }

    function recalcTranches() {
        const cost = parseFloat(document.getElementById('formTotalCost')?.value || 0);
        const rows = document.querySelectorAll('.tranche-row');
        if (rows.length === 2 && cost > 0) {
            const half = Math.round(cost / 2);
            const rem = cost - half;
            const inputs = document.querySelectorAll('input[name^="payment_terms"][name$="[amount]"]');
            if (inputs[0]) inputs[0].value = half;
            if (inputs[1]) inputs[1].value = rem;
        }
    }

    // Submit Contract Form
    async function handleContractSubmit(e) {
        e.preventDefault();
        const form = document.getElementById('contractForm');
        const submitBtn = document.getElementById('saveContractBtn');
        const formData = new FormData(form);

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>Saving Contract...</span>';

        try {
            const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                closeContractModal();
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success({
                        title: 'Contract Saved',
                        message: data.message,
                        onConfirm: () => window.location.reload()
                    });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                    setTimeout(() => window.location.reload(), 1000);
                } else {
                    window.location.reload();
                }
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Error Saving', message: data.message });
                }
            }
        } catch(err) {
            if (typeof AnaneAlert !== 'undefined') {
                AnaneAlert.error({ title: 'Network Error', message: 'Failed to connect to contract API.' });
            }
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<span>Save Contract</span>';
        }
    }

    // Import from Quote
    async function createContractFromQuotation(quoteId) {
        try {
            const formData = new FormData();
            formData.append('action', 'create_from_quotation');
            formData.append('quotation_id', quoteId);

            const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.success) {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success({
                        title: 'Contract Created',
                        message: data.message,
                        onConfirm: () => {
                            window.location.href = `print_contract.php?id=${data.contract_id}`;
                        }
                    });
                } else {
                    window.location.href = `print_contract.php?id=${data.contract_id}`;
                }
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Import Failed', message: data.message });
                }
            }
        } catch(e) {
            console.error(e);
        }
    }

    // Delete Contract
    function deleteContract(id, code) {
        const doDel = async () => {
            try {
                const formData = new FormData();
                formData.append('action', 'delete_contract');
                formData.append('id', id);

                const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
                const data = await res.json();

                if (data.success) {
                    if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.success({
                            title: 'Deleted',
                            message: `Contract ${code} has been deleted.`,
                            onConfirm: () => window.location.reload()
                        });
                    } else {
                        window.location.reload();
                    }
                }
            } catch(e) {}
        };

        if (typeof AnaneAlert !== 'undefined') {
            AnaneAlert.confirm({
                title: 'Delete Contract?',
                message: `Are you sure you want to delete contract ${code}?`,
                icon: 'danger',
                confirmText: 'Yes, Delete',
                onConfirm: doDel
            });
        } else {
            if (confirm(`Delete contract ${code}?`)) doDel();
        }
    }

    function toggleDropdown(id) {
        const el = document.getElementById(id);
        if (el) el.classList.toggle('hidden');
    }

    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('quoteImportDropdownWrapper');
        const dropdown = document.getElementById('quoteDropdown');
        if (wrapper && dropdown && !wrapper.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        const editId = urlParams.get('edit_id');
        if (editId) {
            openContractModal(parseInt(editId));
        }
    });

    // ==========================================
    // 7. CONTRACT E-SIGNATURE (R.A. 8792 COMPLIANT)
    // ==========================================
    let activeESignContractId = null;
    let cIsDrawing = false;
    let cSignatureStrokes = [];
    let cCurrentStroke = [];
    let cCanvas = null;
    let cCtx = null;

    function openContractESignModal(contractId, clientName) {
        activeESignContractId = contractId;
        const nameEl = document.getElementById('contractESignName');
        const typedIn = document.getElementById('contractTypedSignInput');
        if (nameEl) nameEl.textContent = clientName || 'Client';
        if (typedIn) typedIn.value = clientName || '';

        const modal = document.getElementById('contractESignModal');
        const card = document.getElementById('contractESignCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);

        setTimeout(() => {
            initContractSignatureCanvas();
            clearContractSignaturePad();
        }, 60);
    }

    function closeContractESignModal() {
        const modal = document.getElementById('contractESignModal');
        const card = document.getElementById('contractESignCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 180);
    }

    function initContractSignatureCanvas() {
        cCanvas = document.getElementById('contractSignatureCanvas');
        if (!cCanvas) return;
        cCtx = cCanvas.getContext('2d');

        const rect = cCanvas.getBoundingClientRect();
        const dpr = window.devicePixelRatio || 2;
        cCanvas.width = rect.width * dpr;
        cCanvas.height = rect.height * dpr;
        cCtx.scale(dpr, dpr);

        cCtx.lineWidth = 2.5;
        cCtx.lineCap = 'round';
        cCtx.lineJoin = 'round';
        cCtx.strokeStyle = '#0f172a';

        cCanvas.onmousedown = (e) => {
            cIsDrawing = true;
            const p = getCCanvasPos(e);
            cCurrentStroke = [p];
            cCtx.beginPath();
            cCtx.moveTo(p.x, p.y);
            const hint = document.getElementById('cCanvasEmptyHint');
            if (hint) hint.classList.add('hidden');
        };

        cCanvas.onmousemove = (e) => {
            if (!cIsDrawing) return;
            const p = getCCanvasPos(e);
            cCurrentStroke.push(p);
            cCtx.lineTo(p.x, p.y);
            cCtx.stroke();
        };

        window.onmouseup = () => {
            if (!cIsDrawing) return;
            cIsDrawing = false;
            if (cCurrentStroke.length > 0) {
                cSignatureStrokes.push(cCurrentStroke);
                cCurrentStroke = [];
            }
        };

        cCanvas.addEventListener('touchstart', (e) => {
            e.preventDefault();
            const touch = e.touches[0];
            cIsDrawing = true;
            const p = getCCanvasPos(touch);
            cCurrentStroke = [p];
            cCtx.beginPath();
            cCtx.moveTo(p.x, p.y);
            const hint = document.getElementById('cCanvasEmptyHint');
            if (hint) hint.classList.add('hidden');
        }, { passive: false });

        cCanvas.addEventListener('touchmove', (e) => {
            e.preventDefault();
            if (!cIsDrawing) return;
            const touch = e.touches[0];
            const p = getCCanvasPos(touch);
            cCurrentStroke.push(p);
            cCtx.lineTo(p.x, p.y);
            cCtx.stroke();
        }, { passive: false });

        window.addEventListener('touchend', () => {
            if (!cIsDrawing) return;
            cIsDrawing = false;
            if (cCurrentStroke.length > 0) {
                cSignatureStrokes.push(cCurrentStroke);
                cCurrentStroke = [];
            }
        });
    }

    function getCCanvasPos(e) {
        const rect = cCanvas.getBoundingClientRect();
        return {
            x: (e.clientX || e.pageX) - rect.left,
            y: (e.clientY || e.pageY) - rect.top
        };
    }

    function redrawCStrokes() {
        if (!cCanvas || !cCtx) return;
        const rect = cCanvas.getBoundingClientRect();
        cCtx.clearRect(0, 0, rect.width, rect.height);
        const hint = document.getElementById('cCanvasEmptyHint');

        if (cSignatureStrokes.length === 0) {
            if (hint) hint.classList.remove('hidden');
            return;
        }
        if (hint) hint.classList.add('hidden');

        cSignatureStrokes.forEach(stroke => {
            if (stroke.length === 0) return;
            cCtx.beginPath();
            cCtx.moveTo(stroke[0].x, stroke[0].y);
            for (let i = 1; i < stroke.length; i++) {
                cCtx.lineTo(stroke[i].x, stroke[i].y);
            }
            cCtx.stroke();
        });
    }

    function clearContractSignaturePad() {
        cSignatureStrokes = [];
        cCurrentStroke = [];
        redrawCStrokes();
    }

    function undoContractSignatureStroke() {
        if (cSignatureStrokes.length > 0) {
            cSignatureStrokes.pop();
            redrawCStrokes();
        }
    }

    function adoptContractTypedSignature() {
        const name = (document.getElementById('contractTypedSignInput')?.value || '').trim();
        if (!name) return;
        if (!cCanvas || !cCtx) return;

        const rect = cCanvas.getBoundingClientRect();
        cCtx.clearRect(0, 0, rect.width, rect.height);
        cSignatureStrokes = [[]]; // mark non-empty

        const hint = document.getElementById('cCanvasEmptyHint');
        if (hint) hint.classList.add('hidden');

        cCtx.save();
        cCtx.font = 'italic 34px "Brush Script MT", "Caveat", "Segoe Script", cursive';
        cCtx.fillStyle = '#0f172a';
        cCtx.textAlign = 'center';
        cCtx.textBaseline = 'middle';
        cCtx.fillText(name, rect.width / 2, rect.height / 2);
        cCtx.restore();
    }

    function getTrimmedContractCanvas(sourceCanvas) {
        const sCtx = sourceCanvas.getContext('2d');
        const width = sourceCanvas.width;
        const height = sourceCanvas.height;
        const imgData = sCtx.getImageData(0, 0, width, height);
        const data = imgData.data;

        let minX = width, minY = height, maxX = 0, maxY = 0;
        let found = false;

        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                const alpha = data[(y * width + x) * 4 + 3];
                if (alpha > 15) {
                    found = true;
                    if (x < minX) minX = x;
                    if (x > maxX) maxX = x;
                    if (y < minY) minY = y;
                    if (y > maxY) maxY = y;
                }
            }
        }

        if (!found) return sourceCanvas;

        const pad = 12;
        minX = Math.max(0, minX - pad);
        minY = Math.max(0, minY - pad);
        maxX = Math.min(width, maxX + pad);
        maxY = Math.min(height, maxY + pad);

        const cropW = Math.max(20, maxX - minX);
        const cropH = Math.max(20, maxY - minY);

        const trimmedCanvas = document.createElement('canvas');
        trimmedCanvas.width = cropW;
        trimmedCanvas.height = cropH;
        const tCtx = trimmedCanvas.getContext('2d');
        tCtx.drawImage(sourceCanvas, minX, minY, cropW, cropH, 0, 0, cropW, cropH);
        return trimmedCanvas;
    }

    async function saveContractSignature() {
        if (!cCanvas) return;
        if (cSignatureStrokes.length === 0) {
            alert('Please sign on the canvas or click "Adopt Script" before saving.');
            return;
        }

        const btn = document.getElementById('btnSaveContractSig');
        const origText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span>Saving E-Signature...</span>';

        const trimmed = getTrimmedContractCanvas(cCanvas);
        const signatureData = trimmed.toDataURL('image/png');

        const formData = new FormData();
        formData.append('action', 'save_client_signature');
        formData.append('contract_id', activeESignContractId);
        formData.append('signature_data', signatureData);

        try {
            const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                closeContractESignModal();
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success({
                        title: 'Contract E-Signed',
                        message: data.message,
                        onConfirm: () => window.location.reload()
                    });
                } else {
                    window.location.reload();
                }
            } else {
                alert(data.message || 'Error saving signature.');
                btn.disabled = false;
                btn.innerHTML = origText;
            }
        } catch(e) {
            console.error(e);
            alert('Network error while saving signature.');
            btn.disabled = false;
            btn.innerHTML = origText;
        }
    }
</script>

<!-- ============================================== -->
<!-- MODAL: ELECTRONIC SIGNATURE PAD FOR CONTRACTS -->
<!-- ============================================== -->
<div id="contractESignModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 backdrop-blur-sm p-4 select-none">
    <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden transform scale-95 transition-transform duration-200 flex flex-col" id="contractESignCard">
        <!-- Modal Header -->
        <div class="px-6 py-4.5 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-sm border border-emerald-500/30">✍️</span>
                <div>
                    <h3 class="text-sm font-bold text-white tracking-tight">E-Sign Solar Contract</h3>
                    <p class="text-[10px] text-slate-400 font-mono">Philippine R.A. 8792 E-Commerce Act Compliant</p>
                </div>
            </div>
            <button type="button" onclick="closeContractESignModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition-colors flex items-center justify-center">
                ✕
            </button>
        </div>

        <!-- Modal Body -->
        <div class="p-6 space-y-4 text-xs text-slate-700">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-slate-900 block">Signatory: <span id="contractESignName" class="text-emerald-700">Client</span></span>
                    <span class="text-[10px] text-slate-500">Sign with finger, stylus, or mouse below.</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="clearContractSignaturePad()" class="px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                        Clear
                    </button>
                    <button type="button" onclick="undoContractSignatureStroke()" class="px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                        Undo
                    </button>
                </div>
            </div>

            <!-- Signature Canvas Container -->
            <div class="relative bg-slate-50 border-2 border-dashed border-slate-300 rounded-2xl overflow-hidden touch-none" style="height: 180px;">
                <canvas id="contractSignatureCanvas" class="w-full h-full cursor-crosshair block"></canvas>
                <div id="cCanvasEmptyHint" class="absolute inset-0 flex items-center justify-center pointer-events-none text-slate-400 text-xs font-medium">
                    <span class="bg-white/90 px-3 py-1 rounded-full border border-slate-200 shadow-2xs">✍️ Sign here</span>
                </div>
                <div class="absolute bottom-3 left-4 right-4 border-b border-slate-300 pointer-events-none"></div>
            </div>

            <!-- Or Adopt Typed Calligraphic Signature -->
            <div class="pt-2 border-t border-slate-100">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-[11px] font-bold text-slate-700">Or Type Legal Name to Adopt Signature:</span>
                </div>
                <div class="flex gap-2">
                    <input type="text" id="contractTypedSignInput" placeholder="Type full name..." value="" class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                    <button type="button" onclick="adoptContractTypedSignature()" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-all shrink-0">
                        Adopt Script
                    </button>
                </div>
            </div>

            <!-- Legal Notice -->
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 text-[10px] text-slate-500 leading-relaxed font-sans">
                By clicking "Adopt &amp; Save E-Signature", this signature will be digitally embedded on the contract, certified with an audit timestamp, and set the status to <strong>Signed</strong>.
            </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200/80 flex items-center justify-between">
            <button type="button" onclick="closeContractESignModal()" class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl border border-slate-200 transition-colors">
                Cancel
            </button>
            <button type="button" onclick="saveContractSignature()" id="btnSaveContractSig" class="px-5 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-bold text-xs rounded-xl shadow-md transition-all flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                <span>Adopt &amp; Save E-Signature</span>
            </button>
        </div>
    </div>
</div>
</script>

<?php require_once 'includes/footer.php'; ?>
