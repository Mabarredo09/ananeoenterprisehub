<?php
// admin/includes/footer.php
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
                    if (typeof Toast !== 'undefined') {
                        Toast.fire({ icon: '{$icon}', title: {$msgJson} });
                    } else if (typeof AnaneAlert !== 'undefined') {
                        AnaneAlert.{$icon}('{$title}', {$msgJson});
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

            // --- 2. Dropdown Menus with LocalStorage State ---
            const dropdownBtns = document.querySelectorAll('.dropdown-btn');

            // Check if PHP already opened an active dropdown for the current page
            const phpActiveDropdown = document.querySelector('.dropdown-container:not(.hidden)');
            if (phpActiveDropdown) {
                const targetId = phpActiveDropdown.id.replace('dropdown-', '');
                localStorage.setItem('openDropdown', targetId);
            } else {
                // Otherwise fall back to localStorage saved state
                const savedDropdown = localStorage.getItem('openDropdown');
                if (savedDropdown) {
                    const btn = document.querySelector(`.dropdown-btn[data-target="${savedDropdown}"]`);
                    const container = document.getElementById(`dropdown-${savedDropdown}`);
                    if (btn && container) {
                        container.classList.remove('hidden');
                        const icon = btn.querySelector('.dropdown-icon');
                        if (icon) icon.classList.add('rotate-90');
                    }
                }
            }

            // Handle clicks
            dropdownBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    const container = document.getElementById(`dropdown-${targetId}`);
                    const icon = this.querySelector('.dropdown-icon');
                    
                    if (!container) return;
                    const isHidden = container.classList.contains('hidden');

                    // Close all dropdowns first
                    dropdownBtns.forEach(otherBtn => {
                        const oTarget = otherBtn.getAttribute('data-target');
                        const oContainer = document.getElementById(`dropdown-${oTarget}`);
                        const oIcon = otherBtn.querySelector('.dropdown-icon');
                        if (oContainer) oContainer.classList.add('hidden');
                        if (oIcon) oIcon.classList.remove('rotate-90');
                    });

                    // If it was hidden, open it and save to localStorage
                    if (isHidden) {
                        container.classList.remove('hidden');
                        if (icon) icon.classList.add('rotate-90');
                        localStorage.setItem('openDropdown', targetId);
                    } else {
                        // If it was open, we just closed it, so remove from storage
                        localStorage.removeItem('openDropdown');
                    }
                });
            });
        });
    </script>
</body>
</html>