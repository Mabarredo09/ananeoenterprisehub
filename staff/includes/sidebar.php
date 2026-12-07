<?php
// staff/includes/sidebar.php
$currentPage = basename($_SERVER['PHP_SELF']);

function isStaffActive($page, $currentPage) {
    return $currentPage === $page;
}

function staffNavLinkClass($page, $currentPage) {
    if ($currentPage === $page) {
        return "flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-black text-white bg-gradient-to-r from-[#00c853] to-[#0091ea] shadow-md shadow-emerald-500/10 transition-all btn-press";
    }
    return "flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold text-slate-300 hover:text-white hover:bg-slate-800/60 transition-all group btn-press";
}

function staffNavIconClass($page, $currentPage, $defaultColor = 'text-slate-400') {
    if ($currentPage === $page) {
        return "w-4 h-4 mr-3 text-white transition-colors shrink-0 icon-nudge-optical";
    }
    return "w-4 h-4 mr-3 " . $defaultColor . " group-hover:text-white transition-colors shrink-0 icon-nudge-optical";
}
?>
<!-- Sidebar Container -->
<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-[270px] bg-[#0f172a] border-r border-slate-800 shadow-2xl transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out flex flex-col font-sans">
    
    <!-- Logo Section -->
    <div class="h-20 flex items-center justify-between px-5 border-b border-slate-800/80 bg-[#0b1120]">
        <div class="flex items-center">
            <img src="../assets/logo.png" alt="Ananeo Logo" class="h-8 w-auto object-contain drop-shadow-[0_0_10px_rgba(0,200,83,0.5)]">
            <div class="ml-3 flex flex-col border-l-2 border-slate-700/80 pl-2.5">
                <span class="text-sm font-black text-white tracking-wider uppercase leading-none">Ananeo</span>
                <span class="text-[9px] font-extrabold text-[#00c853] tracking-widest uppercase mt-1">Solar Hub</span>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <!-- Mobile Close Button -->
            <button id="close-sidebar-btn" type="button" aria-label="Close navigation menu" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 active:scale-95 transition-all focus:outline-none cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    <!-- Navigation Links -->
    <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1.5 custom-scrollbar-dark text-xs">
        
        <div class="px-3 pb-1 text-[10px] font-bold text-slate-500 uppercase tracking-widest">
            Field Operations
        </div>

        <!-- 1. DASHBOARD OVERVIEW -->
        <a href="dashboard.php" class="<?php echo staffNavLinkClass('dashboard.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('dashboard.php', $currentPage, 'text-[#00c853]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
                <span>Dashboard</span>
            </div>
            <?php if ($currentPage === 'dashboard.php'): ?>
                <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
            <?php endif; ?>
        </a>

        <!-- 2. TIME & ATTENDANCE -->
        <a href="attendance.php" class="<?php echo staffNavLinkClass('attendance.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('attendance.php', $currentPage, 'text-cyan-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Daily Attendance</span>
            </div>
        </a>

        <!-- 2B. MY PAYSLIPS & EARNINGS -->
        <a href="payroll.php" class="<?php echo staffNavLinkClass('payroll.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('payroll.php', $currentPage, 'text-yellow-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Payslips</span>
            </div>
        </a>

        <!-- 3. ASSIGNED PROJECTS -->
        <a href="projects.php" class="<?php echo staffNavLinkClass('projects.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('projects.php', $currentPage, 'text-[#0091ea]'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
                <span>Assigned Projects</span>
            </div>
        </a>

        <!-- 3. FIELD EVIDENCE & QA -->
        <a href="evidence.php" class="<?php echo staffNavLinkClass('evidence.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('evidence.php', $currentPage, 'text-emerald-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span>Field Evidence</span>
            </div>
        </a>

        <!-- 4. MAINTENANCE & O&M -->
        <a href="maintenance.php" class="<?php echo staffNavLinkClass('maintenance.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('maintenance.php', $currentPage, 'text-rose-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span>Maintenance</span>
            </div>
        </a>

        <div class="pt-4 px-3 pb-1 text-[10px] font-bold text-slate-500 uppercase tracking-widest">
            Schedules & Inventory
        </div>

        <!-- 5. FIELD CALENDAR -->
        <a href="calendar.php" class="<?php echo staffNavLinkClass('calendar.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('calendar.php', $currentPage, 'text-amber-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <span>Calendar</span>
            </div>
        </a>

        <!-- 6. PARTS & STOCK LOOKUP -->
        <a href="inventory.php" class="<?php echo staffNavLinkClass('inventory.php', $currentPage); ?>">
            <div class="flex items-center">
                <svg class="<?php echo staffNavIconClass('inventory.php', $currentPage, 'text-purple-400'); ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
                <span>Inventory Lookup</span>
            </div>
        </a>

    </nav>

    <!-- User Profile Section -->
    <div class="p-3 mt-auto border-t border-slate-800 bg-[#0b1120]">
        <div class="bg-slate-800/40 rounded-xl p-3 border border-slate-700/60 shadow-inner flex flex-col gap-2.5">
            <?php 
                $sidebarDisplayName = $_SESSION['user_full_name'] ?? $_SESSION['username'] ?? 'Staff Member';
                $sidebarRole = $_SESSION['user_position'] ?? ($_SESSION['role'] === 'admin' ? 'Administrator' : 'Solar Technician');
            ?>
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-[#00c853] to-[#0091ea] flex items-center justify-center text-white font-black text-xs shadow-[0_0_12px_rgba(0,200,83,0.3)]">
                    <?php echo strtoupper(substr($sidebarDisplayName, 0, 1)); ?>
                </div>
                <div class="overflow-hidden flex-1">
                    <p class="text-xs font-bold text-white truncate leading-tight"><?php echo htmlspecialchars($sidebarDisplayName); ?></p>
                    <p class="text-[9px] text-[#00c853] font-bold uppercase tracking-wider mt-0.5"><?php echo htmlspecialchars($sidebarRole); ?></p>
                </div>
            </div>
            <a href="../logout.php" class="flex items-center justify-center w-full py-1.5 bg-slate-900/60 hover:bg-rose-500/10 text-slate-400 hover:text-rose-400 rounded-lg transition-all duration-300 text-[10px] font-bold uppercase tracking-wider border border-slate-700 hover:border-rose-500/30">
                <svg class="w-3.5 h-3.5 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                </svg>
                Sign Out
            </a>
        </div>
    </div>
</aside>

<div id="sidebar-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-40 hidden lg:hidden transition-opacity duration-300 opacity-0 cursor-pointer" role="button" aria-label="Close navigation overlay" tabindex="0"></div>
