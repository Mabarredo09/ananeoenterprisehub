<?php
// admin/includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | ANANE</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- ANANEO Enterprise Design System (Tokens, Layers, Concentric Radii, Tactile Feedback) -->
    <link rel="stylesheet" href="../assets/css/anane-design-system.css?v=<?php echo file_exists(__DIR__ . '/../../assets/css/anane-design-system.css') ? filemtime(__DIR__ . '/../../assets/css/anane-design-system.css') : time(); ?>">
    <!-- Modern Anane Alert & Toast Notification System -->
    <script src="../assets/js/anane-alerts.js"></script>
    
    <style>
        /* Viewport dynamic height support for iOS Safari & Android Chrome */
        html, body {
            height: 100%;
            height: 100dvh;
            min-height: -webkit-fill-available;
        }

        /* Safe area bottom padding for mobile browsers with fixed bottom toolbars / gesture bars */
        .safe-area-bottom {
            padding-bottom: max(6.5rem, calc(4rem + env(safe-area-inset-bottom, 24px))) !important;
        }
        @media (min-width: 640px) {
            .safe-area-bottom {
                padding-bottom: 2rem !important;
            }
        }
        /* Custom Dark Scrollbar */
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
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
<body class="bg-[#f8fafc] min-h-screen h-[100dvh] overflow-hidden flex text-slate-800">

    <?php require_once 'sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden lg:pl-[270px]">
        
        <!-- Top Header -->
        <header class="bg-white/80 backdrop-blur-md shadow-sm h-20 flex items-center justify-between px-4 sm:px-6 lg:px-8 border-b border-slate-200/60 z-10">
            <!-- Mobile Menu Button -->
            <button id="mobile-menu-btn" type="button" aria-label="Toggle navigation menu" aria-expanded="false" class="lg:hidden p-2 rounded-xl text-slate-500 hover:text-slate-900 hover:bg-slate-100 active:scale-95 focus:outline-none transition-all cursor-pointer">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>

            <!-- Breadcrumb / Page Title -->
            <div class="hidden sm:flex items-center space-x-3 text-sm">
                <span class="text-slate-400 font-medium">Admin</span>
                <svg class="w-4 h-4 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                <span class="font-bold text-slate-800"><?php echo isset($pageTitle) ? $pageTitle : 'Dashboard'; ?></span>
            </div>

            <!-- Right Side Actions -->
            <div class="flex items-center space-x-4">
                <!-- Notifications Dropdown -->
                <div class="relative" id="notificationsDropdownWrapper">
                    <button id="notifBellBtn" onclick="toggleNotificationsDropdown()" class="p-2 text-slate-500 hover:text-[#0091ea] bg-white hover:bg-slate-50 border border-slate-200 rounded-xl shadow-sm relative transition-all focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                        </svg>
                        <span id="notifBadge" class="hidden absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-black flex items-center justify-center ring-2 ring-white shadow-sm animate-pulse">0</span>
                    </button>

                    <!-- Dropdown Panel -->
                    <div id="notifPanel" class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden transform opacity-0 scale-95 transition-all duration-200 origin-top-right">
                        <div class="p-4 bg-slate-900 text-white flex items-center justify-between">
                            <div class="flex items-center space-x-2">
                                <span class="w-2 h-2 rounded-full bg-[#00c853] animate-ping"></span>
                                <h3 class="text-xs font-black uppercase tracking-wider">Hub Notifications</h3>
                            </div>
                            <button onclick="markAllNotificationsRead()" class="text-[10px] text-slate-400 hover:text-white transition-colors underline font-medium">Mark all read</button>
                        </div>
                        <div id="notifList" class="max-h-80 overflow-y-auto divide-y divide-slate-100 custom-scrollbar text-xs">
                            <div class="p-6 text-center text-slate-400">
                                <svg class="w-8 h-8 mx-auto text-slate-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <p class="text-xs font-semibold">No recent notifications</p>
                            </div>
                        </div>
                        <div class="p-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <a href="projects.php" class="font-bold text-[#0091ea] hover:underline flex items-center">
                                View Projects
                                <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                            </a>
                            <a href="calendar.php" class="font-bold text-amber-600 hover:underline flex items-center">
                                View Calendar
                                <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="hidden md:block text-sm font-semibold text-slate-500 bg-white py-2 px-4 rounded-xl border border-slate-200 shadow-sm">
                    <?php echo date('D, M j'); ?>
                </div>
            </div>

            <script>
            // Header Notifications Poller & Dropdown Logic
            function toggleNotificationsDropdown() {
                const panel = document.getElementById('notifPanel');
                if (panel.classList.contains('hidden')) {
                    panel.classList.remove('hidden');
                    setTimeout(() => {
                        panel.classList.remove('opacity-0', 'scale-95');
                        panel.classList.add('opacity-100', 'scale-100');
                    }, 10);
                    fetchNotifications();
                } else {
                    panel.classList.remove('opacity-100', 'scale-100');
                    panel.classList.add('opacity-0', 'scale-95');
                    setTimeout(() => panel.classList.add('hidden'), 200);
                }
            }

            document.addEventListener('click', function(e) {
                const wrapper = document.getElementById('notificationsDropdownWrapper');
                const panel = document.getElementById('notifPanel');
                if (wrapper && !wrapper.contains(e.target) && panel && !panel.classList.contains('hidden')) {
                    panel.classList.remove('opacity-100', 'scale-100');
                    panel.classList.add('opacity-0', 'scale-95');
                    setTimeout(() => panel.classList.add('hidden'), 200);
                }
            });

            async function fetchNotifications() {
                try {
                    const res = await fetch('api/manage_project_flow.php?action=get_notifications');
                    const data = await res.json();
                    if (!data.success) return;

                    const badge = document.getElementById('notifBadge');
                    const list = document.getElementById('notifList');

                    if (data.unread_count > 0) {
                        badge.textContent = data.unread_count > 99 ? '99+' : data.unread_count;
                        badge.classList.remove('hidden');
                    } else {
                        badge.classList.add('hidden');
                    }

                    if (!data.notifications || data.notifications.length === 0) {
                        list.innerHTML = `
                            <div class="p-6 text-center text-slate-400">
                                <p class="text-xs font-semibold">All caught up! No notifications.</p>
                            </div>
                        `;
                        return;
                    }

                    list.innerHTML = data.notifications.map(n => {
                        const isUnread = parseInt(n.is_read) === 0;
                        const dateObj = new Date(n.created_at);
                        const timeStr = dateObj.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
                        const targetUrl = n.link ? n.link : '#';
                        const recipient = n.recipient_name ? `<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-600 border border-slate-200">For: ${n.recipient_name}</span>` : '';

                        return `
                            <a href="${targetUrl}" class="block p-3.5 hover:bg-slate-50 transition-colors ${isUnread ? 'bg-blue-50/40 border-l-4 border-[#0091ea]' : ''}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="flex items-center space-x-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full ${isUnread ? 'bg-[#0091ea]' : 'bg-slate-300'}"></span>
                                        <p class="font-bold text-slate-800 text-xs line-clamp-1">${n.title}</p>
                                    </div>
                                    <span class="text-[10px] text-slate-400 shrink-0 font-medium">${timeStr}</span>
                                </div>
                                <p class="text-slate-600 text-[11px] mt-1 line-clamp-2 leading-relaxed">${n.message}</p>
                                <div class="mt-2 flex items-center justify-between">
                                    ${recipient}
                                    <span class="text-[10px] font-bold text-[#0091ea] hover:underline flex items-center">
                                        Open &rarr;
                                    </span>
                                </div>
                            </a>
                        `;
                    }).join('');

                } catch (err) {
                    console.error('Error fetching notifications:', err);
                }
            }

            async function markAllNotificationsRead() {
                try {
                    await fetch('api/manage_project_flow.php?action=mark_notifications_read');
                    const badge = document.getElementById('notifBadge');
                    if (badge) badge.classList.add('hidden');
                    fetchNotifications();
                } catch (err) {
                    console.error('Error marking read:', err);
                }
            }

            // Initial fetch on page load
            document.addEventListener('DOMContentLoaded', fetchNotifications);
            // Periodic check every 30 seconds
            setInterval(fetchNotifications, 30000);
            </script>
        </header>

        <!-- Scrollable Page Content -->
        <main class="flex-1 overflow-x-hidden overflow-y-auto bg-[#f8fafc] p-4 sm:p-6 lg:p-8 safe-area-bottom">