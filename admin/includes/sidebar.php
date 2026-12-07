<?php
// admin/includes/sidebar.php
// Enterprise Navigation System - ANANEO Solar Hub
$currentPage = basename($_SERVER['PHP_SELF']);

// Define module page arrays for auto-expanding current section
$crmPages         = ['leads.php', 'clients.php', 'surveys.php'];
$proposalPages    = ['quotations.php', 'calculator.php', 'contracts.php', 'print_contract.php', 'utility_rates.php'];
$projectPages     = ['projects.php', 'calendar.php', 'installations.php', 'evidence.php', 'net_metering.php', 'handover.php'];
$supplyPages      = ['inventory.php', 'stock_operations.php', 'stock_analytics.php', 'serial_tracker.php', 'suppliers.php', 'purchase_orders.php'];
$logisticsPages   = ['deliveries.php', 'dispatch.php'];
$maintenancePages = ['maintenance.php', 'warranty_claims.php', 'service_tickets.php'];
$billingPages     = ['general_ledger.php', 'margin_matrix.php', 'bookkeeping.php', 'invoices.php', 'receipts.php', 'bir_2307.php', 'payments.php'];
$payrollPages     = ['payroll.php', 'approved_payroll.php', 'employee_rates.php', 'attendance.php', 'leave_requests.php'];
$orgPages         = ['users.php', 'departments.php'];
$reportPages      = ['solar_analytics.php', 'reports.php', 'audit_logs.php'];

// Live Navigation Telemetry Badges (Gracefully guarded)
$badgeActiveProjects = 0;
$badgeLowStock = 0;
$badgeDraftPayroll = 0;

if (isset($conn) && $conn instanceof mysqli) {
    // 1. Active Projects Count
    $apQuery = $conn->query("SELECT COUNT(*) as cnt FROM solar_projects WHERE status NOT IN ('Completed', 'Cancelled')");
    if ($apQuery) $badgeActiveProjects = (int)($apQuery->fetch_assoc()['cnt'] ?? 0);

    // 2. Low Stock Alerts Count
    $lsQuery = $conn->query("SELECT COUNT(*) as cnt FROM inventory WHERE quantity <= 10");
    if ($lsQuery) $badgeLowStock = (int)($lsQuery->fetch_assoc()['cnt'] ?? 0);

    // 3. Draft Payroll Records
    $dpQuery = $conn->query("SELECT COUNT(*) as cnt FROM employee_payslips WHERE status = 'Draft'");
    if ($dpQuery) $badgeDraftPayroll = (int)($dpQuery->fetch_assoc()['cnt'] ?? 0);
}

function isNavActive($page, $currentPage) {
    return $currentPage === $page;
}

function navLinkClass($page, $currentPage) {
    if ($currentPage === $page) {
        return "flex items-center justify-between px-3 py-2 text-xs font-bold text-white bg-gradient-to-r from-[#00c853]/20 to-[#0091ea]/20 border border-[#00c853]/40 rounded-lg shadow-xs transition-all";
    }
    return "flex items-center justify-between px-3 py-2 text-xs font-medium text-slate-400 hover:text-white hover:bg-slate-800/60 rounded-lg transition-colors group";
}

function navIconClass($page, $currentPage, $defaultColor = 'text-slate-500') {
    if ($currentPage === $page) {
        return "w-4 h-4 mr-2.5 text-[#00c853] shrink-0 transition-colors";
    }
    return "w-4 h-4 mr-2.5 " . $defaultColor . " group-hover:text-slate-200 shrink-0 transition-colors";
}
?>
<!-- Sidebar Container -->
<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-[270px] bg-[#0c1322] border-r border-slate-800/80 shadow-2xl transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col font-sans select-none">
    
    <!-- 1. Brand Logo Header -->
    <div class="h-20 flex items-center justify-between px-5 border-b border-slate-800/80 bg-[#080d18] shrink-0">
        <a href="dashboard.php" class="flex items-center group">
            <img src="../assets/logo.png" alt="Ananeo Logo" class="h-8 w-auto object-contain drop-shadow-[0_0_12px_rgba(0,200,83,0.4)] group-hover:scale-105 transition-transform">
            <div class="ml-3 flex flex-col border-l border-slate-700/80 pl-2.5">
                <span class="text-sm font-black text-white tracking-wider uppercase leading-none">Ananeo</span>
                <span class="text-[9px] font-extrabold text-[#00c853] tracking-widest uppercase mt-1">Solar Hub</span>
            </div>
        </a>
        <div class="flex items-center gap-1.5">
            <span class="hidden sm:inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-800 text-slate-400 border border-slate-700 font-mono">
                Admin
            </span>
            <!-- Mobile Close Button -->
            <button id="close-sidebar-btn" type="button" aria-label="Close navigation menu" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 active:scale-95 transition-all focus:outline-none cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    <!-- 2. Scrollable Navigation Menu -->
    <nav class="flex-1 overflow-y-auto py-3 px-3 space-y-1 custom-scrollbar text-xs">
        
        <!-- DIRECT LINK: DASHBOARD -->
        <a href="dashboard.php" class="<?php echo $currentPage === 'dashboard.php' ? 'flex items-center justify-between px-3 py-2.5 rounded-xl font-bold text-white bg-gradient-to-r from-[#00c853] to-[#0091ea] shadow-md shadow-emerald-500/10' : 'flex items-center justify-between px-3 py-2.5 rounded-xl font-bold text-slate-300 hover:text-white hover:bg-slate-800/60 transition-all'; ?>">
            <div class="flex items-center">
                <svg class="w-4 h-4 mr-3 <?php echo $currentPage === 'dashboard.php' ? 'text-white' : 'text-[#00c853]'; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
                <span>Dashboard</span>
            </div>
            <?php if ($currentPage === 'dashboard.php'): ?>
                <span class="w-2 h-2 rounded-full bg-white shadow-[0_0_8px_rgba(255,255,255,0.8)]"></span>
            <?php endif; ?>
        </a>

        <!-- ============================================== -->
        <!-- GROUP 1: SALES & PROPOSALS                     -->
        <!-- ============================================== -->
        <div class="pt-3 pb-1 px-3 text-[10px] font-extrabold text-slate-500 uppercase tracking-widest flex items-center justify-between">
            <span>Sales &amp; CRM</span>
            <span class="w-1.5 h-1.5 rounded-full bg-slate-700"></span>
        </div>

        <!-- 1. CRM & Leads -->
        <?php $openCrm = in_array($currentPage, $crmPages); ?>
        <div>
            <button type="button" data-target="crm" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openCrm ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">CRM &amp; LEADS</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openCrm ? 'rotate-90 text-emerald-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-crm" class="dropdown-container <?php echo $openCrm ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="leads.php" class="<?php echo navLinkClass('leads.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('leads.php', $currentPage, 'text-emerald-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                        </svg>
                        <span>Leads Pipeline</span>
                    </div>
                </a>
                <a href="clients.php" class="<?php echo navLinkClass('clients.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('clients.php', $currentPage, 'text-blue-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                        <span>Client Directory</span>
                    </div>
                </a>
                <a href="surveys.php" class="<?php echo navLinkClass('surveys.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('surveys.php', $currentPage, 'text-amber-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                        </svg>
                        <span>Site Surveys</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- 2. Proposals & Sizing -->
        <?php $openProp = in_array($currentPage, $proposalPages); ?>
        <div>
            <button type="button" data-target="proposals" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openProp ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-amber-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">PROPOSALS &amp; SIZING</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openProp ? 'rotate-90 text-amber-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-proposals" class="dropdown-container <?php echo $openProp ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="quotations.php" class="<?php echo navLinkClass('quotations.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('quotations.php', $currentPage, 'text-purple-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Solar Quotations</span>
                    </div>
                </a>
                <a href="calculator.php" class="<?php echo navLinkClass('calculator.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('calculator.php', $currentPage, 'text-yellow-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                        <span>System Sizing &amp; ROI</span>
                    </div>
                </a>
                <a href="contracts.php" class="<?php echo navLinkClass('contracts.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('contracts.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                        <span>Contracts &amp; E-Sign</span>
                    </div>
                </a>
                <a href="utility_rates.php" class="<?php echo navLinkClass('utility_rates.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('utility_rates.php', $currentPage, 'text-emerald-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                        <span>Utility Tariffs</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- GROUP 2: OPERATIONS & EPC                      -->
        <!-- ============================================== -->
        <div class="pt-3 pb-1 px-3 text-[10px] font-extrabold text-slate-500 uppercase tracking-widest flex items-center justify-between">
            <span>Operations &amp; EPC</span>
            <span class="w-1.5 h-1.5 rounded-full bg-slate-700"></span>
        </div>

        <!-- 3. Projects & Installs -->
        <?php $openProj = in_array($currentPage, $projectPages); ?>
        <div>
            <button type="button" data-target="projects" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openProj ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-[#0091ea] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">PROJECTS &amp; INSTALLS</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <?php if ($badgeActiveProjects > 0): ?>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-500/20 text-amber-400 font-mono border border-amber-500/30">
                            <?php echo $badgeActiveProjects; ?>
                        </span>
                    <?php endif; ?>
                    <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openProj ? 'rotate-90 text-[#0091ea]' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            </button>
            <div id="dropdown-projects" class="dropdown-container <?php echo $openProj ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="projects.php" class="<?php echo navLinkClass('projects.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('projects.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                        <span>Active Projects</span>
                    </div>
                    <?php if ($badgeActiveProjects > 0): ?>
                        <span class="text-[10px] font-mono text-emerald-400"><?php echo $badgeActiveProjects; ?></span>
                    <?php endif; ?>
                </a>
                <a href="calendar.php" class="<?php echo navLinkClass('calendar.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('calendar.php', $currentPage, 'text-amber-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <span>Schedule Calendar</span>
                    </div>
                </a>
                <a href="evidence.php" class="<?php echo navLinkClass('evidence.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('evidence.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Field QA Evidence</span>
                    </div>
                </a>
                <a href="net_metering.php" class="<?php echo navLinkClass('net_metering.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('net_metering.php', $currentPage, 'text-yellow-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                        <span>Net Metering</span>
                    </div>
                </a>
                <a href="handover.php" class="<?php echo navLinkClass('handover.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('handover.php', $currentPage, 'text-green-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Client Handover</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- 4. Inventory & Supply -->
        <?php $openSupply = in_array($currentPage, $supplyPages); ?>
        <div>
            <button type="button" data-target="supply" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openSupply ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-[#00c853] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">INVENTORY &amp; SUPPLY</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <?php if ($badgeLowStock > 0): ?>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-rose-500/20 text-rose-400 font-mono border border-rose-500/30">
                            <?php echo $badgeLowStock; ?>
                        </span>
                    <?php endif; ?>
                    <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openSupply ? 'rotate-90 text-[#00c853]' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            </button>
            <div id="dropdown-supply" class="dropdown-container <?php echo $openSupply ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="inventory.php" class="<?php echo navLinkClass('inventory.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('inventory.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                        <span>Equipment Stock</span>
                    </div>
                </a>
                <a href="stock_operations.php" class="<?php echo navLinkClass('stock_operations.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('stock_operations.php', $currentPage, 'text-emerald-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                        </svg>
                        <span>Stock Operations</span>
                    </div>
                </a>
                <a href="stock_analytics.php" class="<?php echo navLinkClass('stock_analytics.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('stock_analytics.php', $currentPage, 'text-rose-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                        <span>Stock Analytics &amp; Demand</span>
                    </div>
                </a>
                <a href="serial_tracker.php" class="<?php echo navLinkClass('serial_tracker.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('serial_tracker.php', $currentPage, 'text-cyan-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                        </svg>
                        <span>Serial Tracker</span>
                    </div>
                </a>
                <a href="suppliers.php" class="<?php echo navLinkClass('suppliers.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('suppliers.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                        </svg>
                        <span>Tier-1 Suppliers</span>
                    </div>
                </a>
                <a href="purchase_orders.php" class="<?php echo navLinkClass('purchase_orders.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('purchase_orders.php', $currentPage, 'text-yellow-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Purchase Orders</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- 5. Logistics & Dispatch -->
        <?php $openLog = in_array($currentPage, $logisticsPages); ?>
        <div>
            <button type="button" data-target="logistics" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openLog ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-sky-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">LOGISTICS &amp; DISPATCH</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openLog ? 'rotate-90 text-sky-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-logistics" class="dropdown-container <?php echo $openLog ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="deliveries.php" class="<?php echo navLinkClass('deliveries.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('deliveries.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" />
                        </svg>
                        <span>Material Deliveries</span>
                    </div>
                </a>
                <a href="dispatch.php" class="<?php echo navLinkClass('dispatch.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('dispatch.php', $currentPage, 'text-orange-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span>Crew Dispatch</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- 6. Maintenance & O&M -->
        <?php $openMaint = in_array($currentPage, $maintenancePages); ?>
        <div>
            <button type="button" data-target="maintenance" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openMaint ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">MAINTENANCE &amp; O&amp;M</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openMaint ? 'rotate-90 text-rose-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-maintenance" class="dropdown-container <?php echo $openMaint ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="maintenance.php" class="<?php echo navLinkClass('maintenance.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('maintenance.php', $currentPage, 'text-rose-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>6-Month Cleaning &amp; O&amp;M</span>
                    </div>
                </a>
                <a href="warranty_claims.php" class="<?php echo navLinkClass('warranty_claims.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('warranty_claims.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        <span>Warranty Claims</span>
                    </div>
                </a>
                <a href="service_tickets.php" class="<?php echo navLinkClass('service_tickets.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('service_tickets.php', $currentPage, 'text-amber-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                        </svg>
                        <span>Service Tickets</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- GROUP 3: FINANCIALS & ERP                      -->
        <!-- ============================================== -->
        <div class="pt-3 pb-1 px-3 text-[10px] font-extrabold text-slate-500 uppercase tracking-widest flex items-center justify-between">
            <span>Finance &amp; ERP</span>
            <span class="w-1.5 h-1.5 rounded-full bg-slate-700"></span>
        </div>

        <!-- 7. Billing & Invoicing -->
        <?php $openBill = in_array($currentPage, $billingPages); ?>
        <div>
            <button type="button" data-target="billing" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openBill ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-teal-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">BILLING &amp; INVOICING</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openBill ? 'rotate-90 text-teal-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-billing" class="dropdown-container <?php echo $openBill ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="general_ledger.php" class="<?php echo navLinkClass('general_ledger.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('general_ledger.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                        </svg>
                        <span>General Ledger</span>
                    </div>
                </a>
                <a href="margin_matrix.php" class="<?php echo navLinkClass('margin_matrix.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('margin_matrix.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                        <span>Margin Matrix</span>
                    </div>
                </a>
                <a href="payments.php" class="<?php echo navLinkClass('payments.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('payments.php', $currentPage, 'text-emerald-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span>Collections</span>
                    </div>
                </a>
                <a href="invoices.php" class="<?php echo navLinkClass('invoices.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('invoices.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Invoices</span>
                    </div>
                </a>
                <a href="receipts.php" class="<?php echo navLinkClass('receipts.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('receipts.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />
                        </svg>
                        <span>Acknowledgement Receipts</span>
                    </div>
                </a>
                <a href="bir_2307.php" class="<?php echo navLinkClass('bir_2307.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('bir_2307.php', $currentPage, 'text-yellow-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
                        </svg>
                        <span>BIR Form 2307</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- 8. Payroll & HR -->
        <?php $openPay = in_array($currentPage, $payrollPages); ?>
        <div>
            <button type="button" data-target="payroll" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openPay ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-yellow-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">PAYROLL &amp; HR</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <?php if ($badgeDraftPayroll > 0): ?>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-yellow-500/20 text-yellow-400 font-mono border border-yellow-500/30">
                            <?php echo $badgeDraftPayroll; ?>
                        </span>
                    <?php endif; ?>
                    <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openPay ? 'rotate-90 text-yellow-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            </button>
            <div id="dropdown-payroll" class="dropdown-container <?php echo $openPay ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="payroll.php" class="<?php echo navLinkClass('payroll.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('payroll.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Payroll &amp; Disbursements</span>
                    </div>
                </a>
                <a href="employee_rates.php" class="<?php echo navLinkClass('employee_rates.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('employee_rates.php', $currentPage, 'text-purple-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                        </svg>
                        <span>Department Wage Rates</span>
                    </div>
                </a>
                <a href="attendance.php" class="<?php echo navLinkClass('attendance.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('attendance.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Time Tracking</span>
                    </div>
                </a>
                <a href="leave_requests.php" class="<?php echo navLinkClass('leave_requests.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('leave_requests.php', $currentPage, 'text-rose-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <span>Leave Requests</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- GROUP 4: ADMINISTRATION & AUDIT                -->
        <!-- ============================================== -->
        <div class="pt-3 pb-1 px-3 text-[10px] font-extrabold text-slate-500 uppercase tracking-widest flex items-center justify-between">
            <span>Administration</span>
            <span class="w-1.5 h-1.5 rounded-full bg-slate-700"></span>
        </div>

        <!-- 9. Organization -->
        <?php $openOrg = in_array($currentPage, $orgPages); ?>
        <div>
            <button type="button" data-target="org" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openOrg ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-purple-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">ORGANIZATION</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openOrg ? 'rotate-90 text-purple-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-org" class="dropdown-container <?php echo $openOrg ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="users.php" class="<?php echo navLinkClass('users.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('users.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <span>Users &amp; Personnel</span>
                    </div>
                </a>
                <a href="departments.php" class="<?php echo navLinkClass('departments.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('departments.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                        <span>Departments</span>
                    </div>
                </a>
            </div>
        </div>

        <!-- 10. Reports & Analytics -->
        <?php $openReports = in_array($currentPage, $reportPages); ?>
        <div>
            <button type="button" data-target="reports" class="dropdown-btn w-full flex items-center justify-between px-3 py-2 rounded-xl transition-all duration-200 <?php echo $openReports ? 'bg-slate-800/80 text-white' : 'hover:bg-slate-800/50 text-slate-300 hover:text-white'; ?> group">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2.5 text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span class="font-bold text-[11px] tracking-wide">REPORTS &amp; ANALYTICS</span>
                </div>
                <svg class="dropdown-icon w-3.5 h-3.5 text-slate-400 transition-transform duration-200 <?php echo $openReports ? 'rotate-90 text-indigo-400' : ''; ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <div id="dropdown-reports" class="dropdown-container <?php echo $openReports ? '' : 'hidden'; ?> mt-1 space-y-0.5 ml-3 pl-3 border-l border-slate-800/80">
                <a href="solar_analytics.php" class="<?php echo navLinkClass('solar_analytics.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('solar_analytics.php', $currentPage, 'text-yellow-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                        </svg>
                        <span>Solar Analytics</span>
                    </div>
                </a>
                <a href="reports.php" class="<?php echo navLinkClass('reports.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('reports.php', $currentPage, 'text-emerald-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Financial Reports</span>
                    </div>
                </a>
                <a href="audit_logs.php" class="<?php echo navLinkClass('audit_logs.php', $currentPage); ?>">
                    <div class="flex items-center">
                        <svg class="<?php echo navIconClass('audit_logs.php', $currentPage, 'text-slate-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Audit Logs</span>
                    </div>
                </a>
            </div>
        </div>

    </nav>

    <!-- 3. Bottom User Profile & Sign Out -->
    <div class="p-3 mt-auto border-t border-slate-800/80 bg-[#080d18] shrink-0">
        <div class="bg-slate-900/60 rounded-xl p-3 border border-slate-800 flex flex-col gap-2.5">
            <?php 
                $adminDisplayName = $_SESSION['user_full_name'] ?? $_SESSION['username'] ?? 'Administrator';
                $adminRole = $_SESSION['user_position'] ?? ($_SESSION['role'] === 'admin' ? 'System Administrator' : 'Staff');
            ?>
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-[#00c853] to-[#0091ea] flex items-center justify-center text-white font-black text-xs shadow-md shadow-emerald-500/20 shrink-0">
                    <?php echo strtoupper(substr($adminDisplayName, 0, 1)); ?>
                </div>
                <div class="overflow-hidden flex-1 min-w-0">
                    <p class="text-xs font-bold text-white truncate leading-tight"><?php echo htmlspecialchars($adminDisplayName); ?></p>
                    <p class="text-[9px] text-[#00c853] font-bold uppercase tracking-wider mt-0.5 truncate"><?php echo htmlspecialchars($adminRole); ?></p>
                </div>
            </div>
            <a href="../logout.php" class="flex items-center justify-center w-full py-1.5 bg-slate-800/80 hover:bg-rose-500/10 text-slate-400 hover:text-rose-400 rounded-lg transition-all text-[10px] font-bold uppercase tracking-wider border border-slate-700/60 hover:border-rose-500/30">
                <svg class="w-3.5 h-3.5 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                </svg>
                Sign Out
            </a>
        </div>
    </div>
</aside>

<!-- Mobile Overlay Drawer Backdrop -->
<div id="sidebar-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-40 hidden lg:hidden transition-opacity duration-300 opacity-0 cursor-pointer" role="button" aria-label="Close navigation overlay" tabindex="0"></div>
