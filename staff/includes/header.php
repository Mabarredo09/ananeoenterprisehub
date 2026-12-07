<?php
// staff/includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Fetch user profile info if not already loaded in session
if (!isset($_SESSION['user_full_name']) && isset($conn)) {
    $uid = (int)$_SESSION['user_id'];
    $uStmt = $conn->prepare("SELECT first_name, last_name, position, role FROM users WHERE id = ?");
    if ($uStmt) {
        $uStmt->bind_param("i", $uid);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($uRow = $uRes->fetch_assoc()) {
            $fName = trim(($uRow['first_name'] ?? '') . ' ' . ($uRow['last_name'] ?? ''));
            $_SESSION['user_full_name'] = !empty($fName) ? $fName : $_SESSION['username'];
            $_SESSION['user_position'] = $uRow['position'] ?? 'Solar Technician';
        }
        $uStmt->close();
    }
}
$staffName = $_SESSION['user_full_name'] ?? $_SESSION['username'] ?? 'Staff Member';
$staffPosition = $_SESSION['user_position'] ?? 'Solar Field Technician';
$isAdminPreview = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) . ' | ANANEO Crew' : 'Staff Portal | ANANEO Solar Hub'; ?></title>
    
    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- ANANEO Enterprise Design System (Tokens, Layers, Concentric Radii, Tactile Feedback) -->
    <link rel="stylesheet" href="../assets/css/anane-design-system.css">
    <!-- Modern Anane Alert & Toast Notification System -->
    <script src="../assets/js/anane-alerts.js"></script>
    
    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        /* Custom Dark Scrollbar */
        .custom-scrollbar::-webkit-scrollbar { width: 4px; height: 4px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #334155; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #475569; }
        
        /* Mobile Drawer Specificity & Smooth Transition */
        @media (max-width: 1024px) {
            #sidebar {
                transform: translateX(-100%) !important;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            #sidebar.mobile-open,
            #sidebar.translate-x-0 {
                transform: translateX(0) !important;
            }
        }
    </style>
</head>
<body class="bg-[#f8fafc] h-screen overflow-hidden flex text-slate-800 antialiased selection:bg-[#0091ea] selection:text-white">

    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden lg:pl-[270px]">
        
        <!-- Top Header -->
        <header class="bg-white/85 backdrop-blur-md shadow-xs h-20 flex items-center justify-between px-4 sm:px-6 lg:px-8 border-b border-slate-200/70 z-20 shrink-0">
            <!-- Mobile Menu Toggle -->
            <button id="mobile-menu-btn" type="button" aria-label="Toggle navigation menu" aria-expanded="false" class="lg:hidden p-2 rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-800 active:scale-95 focus:outline-none transition-all cursor-pointer">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>

            <!-- Breadcrumb / Portal Title -->
            <div class="hidden sm:flex items-center space-x-3 text-xs">
                <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-500/10 text-emerald-700 font-extrabold uppercase tracking-wider text-[10px] border border-emerald-500/20">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    Field Crew Portal
                </div>
                <svg class="w-3.5 h-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                <span class="font-bold text-slate-700"><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) : 'Overview'; ?></span>
            </div>

            <!-- Right Actions -->
            <div class="flex items-center space-x-3 sm:space-x-4">
                
                <?php if ($isAdminPreview): ?>
                <!-- Admin Preview Indicator -->
                <a href="../admin/dashboard.php" class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-500/10 hover:bg-amber-500/20 text-amber-700 border border-amber-500/20 text-xs font-bold transition-all">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    <span>Back to Admin</span>
                </a>
                <?php endif; ?>

                <!-- Today Date Pill -->
                <div class="hidden md:flex items-center gap-2 text-xs font-bold text-slate-500 bg-slate-50 border border-slate-200/80 px-3 py-1.5 rounded-xl shadow-xs">
                    <svg class="w-3.5 h-3.5 text-[#0091ea]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span><?php echo date('D, M j, Y'); ?></span>
                </div>

                <!-- Notifications Dropdown -->
                <div class="relative" id="notificationsDropdownWrapper">
                    <button id="notifBellBtn" onclick="toggleStaffNotificationsDropdown()" class="p-2 text-slate-500 hover:text-[#0091ea] bg-white hover:bg-slate-50 border border-slate-200 rounded-xl shadow-xs relative transition-all focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                        </svg>
                        <span id="staffNotifBadge" class="hidden absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center ring-2 ring-white shadow-xs animate-pulse">0</span>
                    </button>

                    <!-- Dropdown Panel -->
                    <div id="staffNotifPanel" class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden transform opacity-0 scale-95 transition-all duration-200 origin-top-right">
                        <div class="p-4 bg-slate-900 text-white flex items-center justify-between">
                            <div class="flex items-center space-x-2">
                                <span class="w-2 h-2 rounded-full bg-[#00c853] animate-ping"></span>
                                <h3 class="text-xs font-black uppercase tracking-wider">Field Dispatches & Alerts</h3>
                            </div>
                            <button onclick="markAllStaffNotificationsRead()" class="text-[10px] text-slate-400 hover:text-white transition-colors underline font-medium">Mark read</button>
                        </div>
                        <div id="staffNotifList" class="max-h-80 overflow-y-auto divide-y divide-slate-100 custom-scrollbar text-xs">
                            <div class="p-6 text-center text-slate-400">
                                <svg class="w-8 h-8 mx-auto text-slate-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <p class="text-xs font-semibold">No new crew notifications</p>
                            </div>
                        </div>
                        <div class="p-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <a href="maintenance.php" class="font-bold text-[#0091ea] hover:underline flex items-center">
                                View Dispatches &rarr;
                            </a>
                            <a href="calendar.php" class="font-bold text-amber-600 hover:underline flex items-center">
                                My Schedule &rarr;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Staff User Header Badge -->
                <div class="flex items-center gap-3 pl-2 sm:pl-3 border-l border-slate-200">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#00c853] to-[#0091ea] text-white flex items-center justify-center font-black text-sm shadow-md shadow-emerald-500/20">
                        <?php echo strtoupper(substr($staffName, 0, 1)); ?>
                    </div>
                    <div class="hidden xl:block text-left">
                        <div class="text-xs font-bold text-slate-800 leading-tight truncate max-w-[140px]"><?php echo htmlspecialchars($staffName); ?></div>
                        <div class="text-[10px] text-slate-400 font-medium truncate max-w-[140px]"><?php echo htmlspecialchars($staffPosition); ?></div>
                    </div>
                </div>

            </div>
        </header>

        <!-- Main Content Area -->
        <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8 custom-scrollbar">
