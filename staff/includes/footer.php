<?php
// staff/includes/footer.php
?>
        </main>
    </div>

    <!-- Universal Session Flash Notifications -->
    <?php
    $globalFlashTypes = [
        'swal_success'  => ['icon' => 'success', 'title' => 'Success!'],
        'swal_error'    => ['icon' => 'error',   'title' => 'Attention'],
        'swal_warning'  => ['icon' => 'warning', 'title' => 'Notice'],
        'swal_info'     => ['icon' => 'info',    'title' => 'Information'],
        'flash_success' => ['icon' => 'success', 'title' => 'Success!'],
        'flash_error'   => ['icon' => 'error',   'title' => 'Attention']
    ];

    foreach ($globalFlashTypes as $sessionKey => $cfg) {
        if (isset($_SESSION[$sessionKey]) && !empty($_SESSION[$sessionKey])) {
            $msgJson = json_encode($_SESSION[$sessionKey]);
            $icon = $cfg['icon'];
            $title = $cfg['title'];
            echo "
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    if (typeof AnaneAlert !== 'undefined' && typeof AnaneAlert[{$icon}] === 'function') {
                        AnaneAlert.{$icon}({
                            title: '{$title}',
                            message: {$msgJson}
                        });
                    } else if (typeof Toast !== 'undefined') {
                        Toast.fire({ icon: '{$icon}', title: {$msgJson} });
                    }
                });
            </script>";
            unset($_SESSION[$sessionKey]);
        }
    }
    ?>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // --- 1. Mobile Sidebar Controls ---
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebar-overlay');
            const menuBtn = document.getElementById('mobile-menu-btn');
            const closeBtn = document.getElementById('close-sidebar-btn');

            function openMobileSidebar() {
                if (!sidebar) return;
                sidebar.classList.remove('-translate-x-full');
                sidebar.classList.add('translate-x-0', 'mobile-open');
                if (menuBtn) menuBtn.setAttribute('aria-expanded', 'true');
                if (overlay) {
                    overlay.classList.remove('hidden');
                    // Force DOM reflow to trigger opacity fade-in smoothly
                    void overlay.offsetHeight;
                    overlay.classList.remove('opacity-0');
                }
            }

            function closeMobileSidebar() {
                if (!sidebar) return;
                sidebar.classList.remove('translate-x-0', 'mobile-open');
                sidebar.classList.add('-translate-x-full');
                if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
                if (overlay) {
                    overlay.classList.add('opacity-0');
                    setTimeout(() => {
                        if (!sidebar.classList.contains('mobile-open')) {
                            overlay.classList.add('hidden');
                        }
                    }, 300);
                }
            }

            if (menuBtn) {
                menuBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const isOpen = sidebar && (sidebar.classList.contains('mobile-open') || sidebar.classList.contains('translate-x-0'));
                    if (isOpen) {
                        closeMobileSidebar();
                    } else {
                        openMobileSidebar();
                    }
                });
            }

            if (closeBtn) {
                closeBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    closeMobileSidebar();
                });
            }

            if (overlay) {
                overlay.addEventListener('click', function(e) {
                    e.preventDefault();
                    closeMobileSidebar();
                });
            }

            // Keyboard navigation: Close on Escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && sidebar && sidebar.classList.contains('mobile-open')) {
                    closeMobileSidebar();
                }
            });

            // Auto-close on viewport resize to desktop layout
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 1024 && sidebar && sidebar.classList.contains('mobile-open')) {
                    closeMobileSidebar();
                }
            });

            // Close notifications dropdown on outside click
            document.addEventListener('click', function(e) {
                const wrapper = document.getElementById('notificationsDropdownWrapper');
                const panel = document.getElementById('staffNotifPanel');
                if (wrapper && panel && !wrapper.contains(e.target) && !panel.classList.contains('hidden')) {
                    panel.classList.add('hidden', 'opacity-0', 'scale-95');
                }
            });

            // Initial load of staff notifications
            fetchStaffNotifications();
        });

        // Notifications panel toggle
        function toggleStaffNotificationsDropdown() {
            const panel = document.getElementById('staffNotifPanel');
            if (!panel) return;
            const isHidden = panel.classList.contains('hidden');
            if (isHidden) {
                panel.classList.remove('hidden');
                setTimeout(() => {
                    panel.classList.remove('opacity-0', 'scale-95');
                }, 10);
                fetchStaffNotifications();
            } else {
                panel.classList.add('opacity-0', 'scale-95');
                setTimeout(() => panel.classList.add('hidden'), 200);
            }
        }

        async function fetchStaffNotifications() {
            try {
                const res = await fetch('../admin/api/manage_project_flow.php?action=get_notifications');
                if (!res.ok) return;
                const data = await res.json();
                if (!data.success) return;

                const badge = document.getElementById('staffNotifBadge');
                const list = document.getElementById('staffNotifList');
                if (badge) {
                    if (data.unread_count > 0) {
                        badge.textContent = data.unread_count > 99 ? '99+' : data.unread_count;
                        badge.classList.remove('hidden');
                    } else {
                        badge.classList.add('hidden');
                    }
                }

                if (list && Array.isArray(data.notifications)) {
                    if (data.notifications.length === 0) {
                        list.innerHTML = `
                            <div class="p-6 text-center text-slate-400">
                                <svg class="w-8 h-8 mx-auto text-slate-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <p class="text-xs font-semibold">No notifications right now</p>
                            </div>
                        `;
                    } else {
                        list.innerHTML = data.notifications.map(n => `
                            <div class="p-3.5 hover:bg-slate-50 transition-colors flex items-start gap-2.5 ${n.is_read == 0 ? 'bg-blue-50/40 font-semibold' : ''}">
                                <div class="w-2 h-2 rounded-full mt-1.5 shrink-0 ${n.is_read == 0 ? 'bg-[#0091ea]' : 'bg-slate-300'}"></div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-xs text-slate-800 leading-snug">${escapeHtml(n.title)}</p>
                                    <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">${escapeHtml(n.message)}</p>
                                    <span class="text-[10px] text-slate-400 mt-1 block">${n.created_at ? new Date(n.created_at).toLocaleDateString() : ''}</span>
                                </div>
                            </div>
                        `).join('');
                    }
                }
            } catch(e) {
                // Ignore silent fetch errors
            }
        }

        async function markAllStaffNotificationsRead() {
            try {
                const formData = new FormData();
                formData.append('action', 'mark_all_notifications_read');
                await fetch('../admin/api/manage_project_flow.php', { method: 'POST', body: formData });
                fetchStaffNotifications();
            } catch(e) {}
        }

        function escapeHtml(text) {
            if (!text) return '';
            return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
        }
    </script>
</body>
</html>
