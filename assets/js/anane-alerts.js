/**
 * ANANEO Modern Alerts & Notifications System (v2.0)
 * Ultra-Modern, High-Performance Toast & Confirmation Dialog Component
 * Drop-in SaaS aesthetics (Sonner / Vercel style) with SweetAlert2 compatibility.
 */
(function() {
    'use strict';

    // SVG Icons
    const ICONS = {
        success: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
            <polyline points="22 4 12 14.01 9 11.01"></polyline>
        </svg>`,
        error: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="15" y1="9" x2="9" y2="15"></line>
            <line x1="9" y1="9" x2="15" y2="15"></line>
        </svg>`,
        warning: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
            <line x1="12" y1="9" x2="12" y2="13"></line>
            <line x1="12" y1="17" x2="12.01" y2="17"></line>
        </svg>`,
        info: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="16" x2="12" y2="12"></line>
            <line x1="12" y1="8" x2="12.01" y2="8"></line>
        </svg>`,
        question: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>
            <line x1="12" y1="17" x2="12.01" y2="17"></line>
        </svg>`,
        trash: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="3 6 5 6 21 6"></polyline>
            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
            <line x1="10" y1="11" x2="10" y2="17"></line>
            <line x1="14" y1="11" x2="14" y2="17"></line>
        </svg>`,
        edit: `<svg class="anane-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
        </svg>`,
        close: `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>`
    };

    // Color definitions
    const THEME_COLORS = {
        success: { primary: '#00c853', gradient: 'linear-gradient(135deg, #00c853 0%, #00963d 100%)', bg: '#ecfdf5', text: '#065f46', ring: 'rgba(0, 200, 83, 0.18)' },
        error: { primary: '#f43f5e', gradient: 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)', bg: '#fff1f2', text: '#9f1239', ring: 'rgba(244, 63, 94, 0.18)' },
        danger: { primary: '#e11d48', gradient: 'linear-gradient(135deg, #f43f5e 0%, #be123c 100%)', bg: '#fff1f2', text: '#9f1239', ring: 'rgba(225, 29, 72, 0.22)' },
        warning: { primary: '#f59e0b', gradient: 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)', bg: '#fffbeb', text: '#92400e', ring: 'rgba(245, 158, 11, 0.18)' },
        info: { primary: '#0091ea', gradient: 'linear-gradient(135deg, #0091ea 0%, #0070ba 100%)', bg: '#f0f9ff', text: '#075985', ring: 'rgba(0, 145, 234, 0.18)' },
        question: { primary: '#0091ea', gradient: 'linear-gradient(135deg, #0091ea 0%, #0070ba 100%)', bg: '#f0f9ff', text: '#075985', ring: 'rgba(0, 145, 234, 0.18)' },
        edit: { primary: '#0091ea', gradient: 'linear-gradient(135deg, #0091ea 0%, #0070ba 100%)', bg: '#f0f9ff', text: '#075985', ring: 'rgba(0, 145, 234, 0.18)' }
    };

    // Inject Modern Styles
    function injectStyles() {
        if (document.getElementById('anane-alerts-styles')) return;

        const style = document.createElement('style');
        style.id = 'anane-alerts-styles';
        style.textContent = `
            /* =============================================================
               TOAST CONTAINER (Sonner / Vercel Glassmorphism)
               ============================================================= */
            #anane-toast-container {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 100000;
                display: flex;
                flex-direction: column;
                gap: 12px;
                pointer-events: none;
                max-width: 420px;
                width: calc(100% - 40px);
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            }

            @media (max-width: 640px) {
                #anane-toast-container {
                    top: 12px;
                    right: 12px;
                    left: 12px;
                    width: calc(100% - 24px);
                    max-width: none;
                }
            }

            /* Single Toast Card */
            .anane-toast {
                pointer-events: auto;
                display: flex;
                align-items: flex-start;
                gap: 14px;
                padding: 14px 16px;
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
                border: 1px solid rgba(226, 232, 240, 0.95);
                border-radius: 18px;
                box-shadow: 0 14px 34px -4px rgba(15, 23, 42, 0.12), 0 4px 10px -2px rgba(15, 23, 42, 0.05), 0 0 0 1px rgba(0, 0, 0, 0.02);
                position: relative;
                overflow: hidden;
                box-sizing: border-box;
                transform: translateX(120%) scale(0.95);
                opacity: 0;
                transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.35s ease, margin 0.25s ease;
            }

            .anane-toast.anane-toast-show {
                transform: translateX(0) scale(1);
                opacity: 1;
            }

            .anane-toast.anane-toast-hide {
                transform: translateX(120%) scale(0.9);
                opacity: 0;
            }

            /* Toast icon badge */
            .anane-toast-icon-badge {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
            }

            .anane-toast-icon-badge svg {
                width: 20px;
                height: 20px;
            }

            /* Toast text content */
            .anane-toast-content {
                flex: 1;
                min-width: 0;
                padding-top: 1px;
            }

            .anane-toast-title {
                font-size: 13.5px;
                font-weight: 700;
                color: #0f172a;
                line-height: 1.35;
                margin: 0;
                word-break: break-word;
            }

            .anane-toast-text {
                font-size: 12.5px;
                font-weight: 500;
                color: #64748b;
                margin-top: 3px;
                line-height: 1.45;
                word-break: break-word;
            }

            /* Close Button */
            .anane-toast-close {
                background: none;
                border: none;
                cursor: pointer;
                padding: 4px;
                border-radius: 8px;
                color: #94a3b8;
                margin-left: 2px;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.15s ease;
                flex-shrink: 0;
            }

            .anane-toast-close:hover {
                background: #f1f5f9;
                color: #334155;
            }

            /* Progress Bar */
            .anane-toast-progress {
                position: absolute;
                bottom: 0;
                left: 0;
                height: 3px;
                width: 100%;
                opacity: 0.35;
                transform-origin: left;
                transition: transform linear;
            }

            /* =============================================================
               MODAL SYSTEM (Modern Frosted Glass Cards)
               ============================================================= */
            #anane-modal-backdrop {
                position: fixed;
                inset: 0;
                z-index: 100001;
                background: rgba(15, 23, 42, 0.65);
                backdrop-filter: blur(12px);
                -webkit-backdrop-filter: blur(12px);
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
                opacity: 0;
                transition: opacity 0.24s cubic-bezier(0.16, 1, 0.3, 1);
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            }

            #anane-modal-backdrop.anane-modal-show {
                opacity: 1;
            }

            .anane-modal-card {
                background: #ffffff;
                border-radius: 28px;
                box-shadow: 0 30px 70px -15px rgba(15, 23, 42, 0.35), 0 0 0 1px rgba(226, 232, 240, 0.9);
                width: 100%;
                max-width: 430px;
                padding: 34px 28px 28px 28px;
                text-align: center;
                transform: scale(0.92) translateY(14px);
                opacity: 0;
                transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.24s ease;
                position: relative;
                box-sizing: border-box;
                overflow: hidden;
            }

            #anane-modal-backdrop.anane-modal-show .anane-modal-card {
                transform: scale(1) translateY(0);
                opacity: 1;
            }

            .anane-modal-close {
                position: absolute;
                top: 18px;
                right: 18px;
                background: none;
                border: none;
                cursor: pointer;
                padding: 6px;
                border-radius: 10px;
                color: #94a3b8;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.15s ease;
            }

            .anane-modal-close:hover {
                background: #f1f5f9;
                color: #334155;
            }

            /* Large Modal Icon */
            .anane-modal-icon {
                width: 68px;
                height: 68px;
                border-radius: 50%;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 20px auto;
                transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
            }

            #anane-modal-backdrop.anane-modal-show .anane-modal-icon {
                transform: scale(1.06);
            }

            .anane-modal-icon svg {
                width: 34px;
                height: 34px;
            }

            /* Modal Title & Text */
            .anane-modal-title {
                font-size: 20px;
                font-weight: 800;
                color: #0f172a;
                margin: 0 0 10px 0;
                letter-spacing: -0.02em;
                line-height: 1.3;
            }

            .anane-modal-text {
                font-size: 14px;
                color: #64748b;
                margin: 0;
                line-height: 1.55;
                font-weight: 500;
            }

            /* Input Element for Prompt / Edit */
            .anane-modal-input-wrap {
                margin-top: 20px;
                text-align: left;
            }

            .anane-modal-input {
                width: 100%;
                padding: 13px 16px;
                font-size: 14px;
                font-family: inherit;
                color: #0f172a;
                background: #f8fafc;
                border: 1.5px solid #cbd5e1;
                border-radius: 14px;
                outline: none;
                transition: all 0.15s ease;
                box-sizing: border-box;
            }

            .anane-modal-input:focus {
                background: #ffffff;
                border-color: #0091ea;
                box-shadow: 0 0 0 3px rgba(0, 145, 234, 0.18);
            }

            .anane-modal-input-error {
                color: #ef4444;
                font-size: 12px;
                font-weight: 600;
                margin-top: 6px;
                display: none;
            }

            /* Action Buttons */
            .anane-modal-actions {
                display: flex;
                gap: 10px;
                margin-top: 26px;
            }

            .anane-modal-btn {
                flex: 1;
                padding: 12px 20px;
                border-radius: 14px;
                font-weight: 700;
                font-size: 13.5px;
                font-family: inherit;
                cursor: pointer;
                transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
                border: none;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
            }

            .anane-modal-btn:active {
                transform: scale(0.97);
            }

            .anane-modal-btn-cancel {
                border: 1.5px solid #e2e8f0;
                background: #ffffff;
                color: #475569;
            }

            .anane-modal-btn-cancel:hover {
                background: #f8fafc;
                border-color: #cbd5e1;
                color: #0f172a;
            }

            .anane-modal-btn-confirm {
                color: #ffffff;
                box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
            }

            .anane-modal-btn-confirm:hover {
                filter: brightness(1.08);
                transform: translateY(-1px);
                box-shadow: 0 6px 18px rgba(0, 0, 0, 0.16);
            }

            .anane-modal-btn-confirm:active {
                transform: translateY(0) scale(0.98);
                filter: brightness(0.95);
            }

            /* Destructive button specific */
            .anane-modal-btn-destructive {
                background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%) !important;
                box-shadow: 0 4px 14px rgba(225, 29, 72, 0.3) !important;
            }

            .anane-modal-btn-destructive:hover {
                box-shadow: 0 6px 20px rgba(225, 29, 72, 0.42) !important;
            }
        `;
        document.head.appendChild(style);
    }

    // Initialize Toast Container
    function getToastContainer() {
        injectStyles();
        let container = document.getElementById('anane-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'anane-toast-container';
            document.body.appendChild(container);
        }
        return container;
    }

    /**
     * AnaneToast Implementation (Sonner / Vercel Glassmorphism)
     */
    class ToastInstance {
        constructor(options = {}) {
            this.options = Object.assign({
                icon: 'info',
                title: '',
                text: '',
                timer: 3500,
                timerProgressBar: true,
                iconColor: null,
                didOpen: null,
                onClose: null
            }, options);

            this.remaining = this.options.timer;
            this.startTime = null;
            this.timerId = null;
            this.isPaused = false;
        }

        fire(resolve) {
            const container = getToastContainer();
            const iconKey = (this.options.icon || 'info').toLowerCase();
            const theme = THEME_COLORS[iconKey] || THEME_COLORS.info;
            const primaryColor = this.options.iconColor || theme.primary;

            const toast = document.createElement('div');
            toast.className = 'anane-toast';

            // Icon markup
            const iconBadge = document.createElement('div');
            iconBadge.className = 'anane-toast-icon-badge';
            iconBadge.style.backgroundColor = theme.bg;
            iconBadge.style.color = primaryColor;
            iconBadge.innerHTML = ICONS[iconKey] || ICONS.info;
            toast.appendChild(iconBadge);

            // Text markup
            const content = document.createElement('div');
            content.className = 'anane-toast-content';

            const titleEl = document.createElement('h5');
            titleEl.className = 'anane-toast-title';
            titleEl.textContent = this.options.title || '';
            content.appendChild(titleEl);

            if (this.options.html) {
                const htmlEl = document.createElement('div');
                htmlEl.className = 'anane-toast-text';
                htmlEl.innerHTML = this.options.html;
                content.appendChild(htmlEl);
            } else if (this.options.text) {
                const textEl = document.createElement('p');
                textEl.className = 'anane-toast-text';
                textEl.textContent = this.options.text;
                content.appendChild(textEl);
            }
            toast.appendChild(content);

            // Close button
            const closeBtn = document.createElement('button');
            closeBtn.className = 'anane-toast-close';
            closeBtn.setAttribute('aria-label', 'Close');
            closeBtn.innerHTML = ICONS.close;
            toast.appendChild(closeBtn);

            // Progress bar
            let progressBar = null;
            if (this.options.timerProgressBar && this.options.timer > 0) {
                progressBar = document.createElement('div');
                progressBar.className = 'anane-toast-progress';
                progressBar.style.backgroundColor = primaryColor;
                progressBar.style.transform = 'scaleX(1)';
                toast.appendChild(progressBar);
            }

            container.appendChild(toast);

            // Animate In
            requestAnimationFrame(() => {
                toast.classList.add('anane-toast-show');
            });

            const closeToast = () => {
                if (this.timerId) clearTimeout(this.timerId);
                toast.classList.remove('anane-toast-show');
                toast.classList.add('anane-toast-hide');
                setTimeout(() => {
                    toast.remove();
                    if (this.options.onClose) this.options.onClose();
                    if (resolve) resolve({ isConfirmed: true, isDismissed: false });
                }, 300);
            };

            closeBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                closeToast();
            });

            // Timer management
            const startTimer = () => {
                if (!this.options.timer || this.options.timer <= 0) return;
                this.startTime = Date.now();
                if (progressBar) {
                    requestAnimationFrame(() => {
                        progressBar.style.transition = `transform ${this.remaining}ms linear`;
                        progressBar.style.transform = 'scaleX(0)';
                    });
                }
                this.timerId = setTimeout(() => {
                    closeToast();
                }, this.remaining);
            };

            const pauseTimer = () => {
                if (!this.options.timer || !this.startTime || this.isPaused) return;
                this.isPaused = true;
                clearTimeout(this.timerId);
                const elapsed = Date.now() - this.startTime;
                this.remaining = Math.max(0, this.remaining - elapsed);
                if (progressBar) {
                    const currentScale = this.options.timer > 0 ? (this.remaining / this.options.timer) : 0;
                    progressBar.style.transition = 'none';
                    progressBar.style.transform = `scaleX(${currentScale})`;
                }
            };

            const resumeTimer = () => {
                if (!this.options.timer || !this.isPaused || this.remaining <= 0) return;
                this.isPaused = false;
                startTimer();
            };

            toast.addEventListener('mouseenter', pauseTimer);
            toast.addEventListener('mouseleave', resumeTimer);

            if (this.options.timer > 0) {
                startTimer();
            }

            // Expose timer controls on toast element for Swal compatibility
            toast._stopTimer = pauseTimer;
            toast._resumeTimer = resumeTimer;

            if (typeof this.options.didOpen === 'function') {
                try {
                    this.options.didOpen(toast);
                } catch(e) {
                    console.error(e);
                }
            }
        }
    }

    /**
     * Modal Dialog Implementation (Ultra-Modern Confirmation & Alert)
     */
    function showModal(options = {}) {
        injectStyles();

        return new Promise((resolve) => {
            const hasIcon = Boolean(options.icon || options.input === 'text');
            const iconKey = options.icon ? options.icon.toLowerCase() : (options.input === 'text' ? 'edit' : 'info');
            const theme = THEME_COLORS[iconKey] || THEME_COLORS.info;
            
            // Check if destructive
            const isDestructive = Boolean(
                options.isDestructive || 
                options.danger || 
                options.confirmButtonColor === '#e11d48' || 
                options.confirmButtonColor === '#ef4444' ||
                (options.icon === 'warning' && options.showCancelButton)
            );

            // Confirm button color
            let confirmBg = options.confirmButtonColor || (isDestructive ? '#e11d48' : theme.gradient);

            // Backdrop
            const backdrop = document.createElement('div');
            backdrop.id = 'anane-modal-backdrop';

            // Card
            const card = document.createElement('div');
            card.className = 'anane-modal-card';

            // Top-Right Close Button
            if (options.showCancelButton || options.allowOutsideClick !== false) {
                const modalClose = document.createElement('button');
                modalClose.className = 'anane-modal-close';
                modalClose.setAttribute('aria-label', 'Close');
                modalClose.innerHTML = ICONS.close;
                modalClose.addEventListener('click', (e) => {
                    e.stopPropagation();
                    handleCancel();
                });
                card.appendChild(modalClose);
            }

            // Icon Badge
            if (hasIcon) {
                const iconEl = document.createElement('div');
                iconEl.className = 'anane-modal-icon';
                iconEl.style.backgroundColor = isDestructive ? THEME_COLORS.danger.bg : theme.bg;
                iconEl.style.color = isDestructive ? '#e11d48' : (options.iconColor || theme.primary);
                iconEl.style.boxShadow = `0 0 0 10px ${isDestructive ? THEME_COLORS.danger.ring : theme.ring}`;
                iconEl.innerHTML = (isDestructive && (iconKey === 'warning' || iconKey === 'danger')) 
                    ? ICONS.warning 
                    : (ICONS[iconKey] || ICONS.info);
                card.appendChild(iconEl);
            }

            // Title
            if (options.title) {
                const titleEl = document.createElement('h3');
                titleEl.className = 'anane-modal-title';
                titleEl.textContent = options.title;
                card.appendChild(titleEl);
            }

            // Text or HTML
            if (options.html) {
                const htmlEl = document.createElement('div');
                htmlEl.className = 'anane-modal-text';
                htmlEl.innerHTML = options.html;
                card.appendChild(htmlEl);
            } else if (options.text) {
                const textEl = document.createElement('p');
                textEl.className = 'anane-modal-text';
                textEl.textContent = options.text;
                card.appendChild(textEl);
            }

            // Input field (for prompts)
            let inputEl = null;
            let inputErrEl = null;
            if (options.input === 'text') {
                const wrap = document.createElement('div');
                wrap.className = 'anane-modal-input-wrap';

                inputEl = document.createElement('input');
                inputEl.type = 'text';
                inputEl.className = 'anane-modal-input';
                inputEl.placeholder = options.inputPlaceholder || '';
                inputEl.value = options.inputValue || '';
                wrap.appendChild(inputEl);

                inputErrEl = document.createElement('div');
                inputErrEl.className = 'anane-modal-input-error';
                wrap.appendChild(inputErrEl);

                card.appendChild(wrap);
            }

            // Action Buttons
            const actions = document.createElement('div');
            actions.className = 'anane-modal-actions';

            let cancelBtn = null;
            if (options.showCancelButton) {
                cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'anane-modal-btn anane-modal-btn-cancel';
                cancelBtn.textContent = options.cancelButtonText || 'Cancel';
                actions.appendChild(cancelBtn);
            }

            const confirmBtn = document.createElement('button');
            confirmBtn.type = 'button';
            confirmBtn.className = 'anane-modal-btn anane-modal-btn-confirm' + (isDestructive ? ' anane-modal-btn-destructive' : '');
            if (!isDestructive && confirmBg) {
                if (confirmBg.startsWith('linear-gradient')) {
                    confirmBtn.style.background = confirmBg;
                } else {
                    confirmBtn.style.backgroundColor = confirmBg;
                }
            }
            confirmBtn.textContent = options.confirmButtonText || (options.showCancelButton ? 'Confirm' : 'OK');
            actions.appendChild(confirmBtn);

            card.appendChild(actions);
            card.addEventListener('click', (e) => e.stopPropagation());
            backdrop.appendChild(card);
            document.body.appendChild(backdrop);

            // Animate in
            requestAnimationFrame(() => {
                backdrop.classList.add('anane-modal-show');
                if (inputEl) {
                    inputEl.focus();
                    inputEl.select();
                } else {
                    confirmBtn.focus();
                }
            });

            function closeModal(result) {
                backdrop.classList.remove('anane-modal-show');
                setTimeout(() => {
                    backdrop.remove();
                    resolve(result);
                }, 220);
            }

            function handleConfirm() {
                if (options.input === 'text') {
                    const validatorFn = options.inputValidator || options.validator;
                    if (typeof validatorFn === 'function') {
                        const err = validatorFn(val);
                        if (err) {
                            inputErrEl.textContent = err;
                            inputErrEl.style.display = 'block';
                            inputEl.style.borderColor = '#ef4444';
                            inputEl.focus();
                            return;
                        }
                    }
                    closeModal({ isConfirmed: true, isDenied: false, isDismissed: false, value: val });
                } else {
                    closeModal({ isConfirmed: true, isDenied: false, isDismissed: false });
                }
            }

            function handleCancel() {
                closeModal({ isConfirmed: false, isDenied: false, isDismissed: true, dismiss: 'cancel' });
            }

            confirmBtn.addEventListener('click', handleConfirm);
            if (cancelBtn) cancelBtn.addEventListener('click', handleCancel);

            // Keyboard listeners
            const keyHandler = (e) => {
                if (e.key === 'Escape') {
                    if (options.showCancelButton || options.allowOutsideClick !== false) {
                        document.removeEventListener('keydown', keyHandler);
                        handleCancel();
                    }
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    document.removeEventListener('keydown', keyHandler);
                    handleConfirm();
                }
            };
            document.addEventListener('keydown', keyHandler);

            // Backdrop click
            backdrop.addEventListener('click', (e) => {
                if (e.target === backdrop && options.allowOutsideClick !== false) {
                    if (options.showCancelButton) {
                        handleCancel();
                    } else {
                        handleConfirm();
                    }
                }
            });
        });
    }

    /**
     * Argument Normalizer
     */
    function normalizeOptions(arg1, arg2, defaultIcon = 'info', extraOptions = {}) {
        let opts = {};
        if (typeof arg1 === 'string') {
            if (typeof arg2 === 'string') {
                opts = Object.assign({ title: arg1, text: arg2, icon: defaultIcon }, extraOptions);
            } else if (typeof arg2 === 'object' && arg2 !== null) {
                opts = Object.assign({ title: arg1, icon: defaultIcon }, arg2, extraOptions);
            } else {
                opts = Object.assign({ title: arg1, icon: defaultIcon }, extraOptions);
            }
        } else if (typeof arg1 === 'object' && arg1 !== null) {
            opts = Object.assign({ icon: defaultIcon }, arg1, extraOptions);
        } else {
            opts = Object.assign({ icon: defaultIcon }, extraOptions);
        }
        if (!opts.text && opts.message) {
            opts.text = opts.message;
        }
        return opts;
    }

    /**
     * Core Dispatcher
     */
    function fireHandler(arg1, arg2, arg3) {
        let opts = {};
        if (typeof arg1 === 'string') {
            opts = {
                title: arg1,
                text: typeof arg2 === 'string' ? arg2 : '',
                icon: arg3 || 'info'
            };
            if (typeof arg2 === 'object' && arg2 !== null) {
                Object.assign(opts, arg2);
            }
        } else if (typeof arg1 === 'object' && arg1 !== null) {
            opts = Object.assign({}, arg1);
        }

        if (!opts.text && opts.message) {
            opts.text = opts.message;
        }

        // If it's a toast
        if (opts.toast) {
            return new Promise((resolve) => {
                const toast = new ToastInstance(opts);
                toast.fire(resolve);
            });
        }

        // Otherwise it's a modal dialog
        const p = showModal(opts);
        if (typeof opts.onConfirm === 'function') {
            p.then(res => {
                if (res && res.isConfirmed) {
                    opts.onConfirm(res.value !== undefined ? res.value : res);
                }
            });
        }
        return p;
    }

    /**
     * Swal Compatibility Layer
     */
    const Swal = {
        fire: fireHandler,
        mixin: function(defaultOptions = {}) {
            return {
                fire: function(overrideOptions = {}) {
                    let finalOptions = {};
                    if (typeof overrideOptions === 'string') {
                        finalOptions = Object.assign({}, defaultOptions, { title: overrideOptions });
                    } else {
                        finalOptions = Object.assign({}, defaultOptions, overrideOptions);
                    }
                    return fireHandler(finalOptions);
                }
            };
        },
        stopTimer: function() {
            document.querySelectorAll('.anane-toast').forEach(t => {
                if (t._stopTimer) t._stopTimer();
            });
        },
        resumeTimer: function() {
            document.querySelectorAll('.anane-toast').forEach(t => {
                if (t._resumeTimer) t._resumeTimer();
            });
        },
        close: function() {
            const backdrop = document.getElementById('anane-modal-backdrop');
            if (backdrop) backdrop.remove();
        }
    };

    /**
     * Modern AnaneAlert Public API
     */
    const AnaneAlert = {
        toast: function(arg1, arg2) {
            const opts = normalizeOptions(arg1, arg2, 'info', { toast: true });
            return fireHandler(opts);
        },
        success: function(arg1, arg2, extra = {}) {
            return fireHandler(normalizeOptions(arg1, arg2, 'success', extra));
        },
        error: function(arg1, arg2, extra = {}) {
            return fireHandler(normalizeOptions(arg1, arg2, 'error', extra));
        },
        warning: function(arg1, arg2, extra = {}) {
            return fireHandler(normalizeOptions(arg1, arg2, 'warning', extra));
        },
        info: function(arg1, arg2, extra = {}) {
            return fireHandler(normalizeOptions(arg1, arg2, 'info', extra));
        },
        alert: function(arg1, arg2, extra = {}) {
            return fireHandler(normalizeOptions(arg1, arg2, 'info', Object.assign({
                confirmButtonText: 'Understood'
            }, extra)));
        },
        confirm: function(titleOrOptions, textOrOnConfirm, maybeOnConfirm) {
            let opts = {};
            let callback = null;

            if (typeof titleOrOptions === 'string') {
                opts = {
                    title: titleOrOptions,
                    text: typeof textOrOnConfirm === 'string' ? textOrOnConfirm : '',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Confirm',
                    cancelButtonText: 'Cancel'
                };
                if (typeof textOrOnConfirm === 'function') {
                    callback = textOrOnConfirm;
                } else if (typeof maybeOnConfirm === 'function') {
                    callback = maybeOnConfirm;
                }
            } else if (typeof titleOrOptions === 'object' && titleOrOptions !== null) {
                opts = Object.assign({
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Confirm',
                    cancelButtonText: 'Cancel'
                }, titleOrOptions);
                if (typeof titleOrOptions.onConfirm === 'function') {
                    callback = titleOrOptions.onConfirm;
                }
            }

            const p = fireHandler(opts);
            if (callback) {
                p.then(res => {
                    if (res && res.isConfirmed) {
                        callback(res.value !== undefined ? res.value : res);
                    }
                });
            }
            return p;
        },
        confirmDelete: function(titleOrItemName, messageOrOnConfirm, maybeOnConfirm) {
            const title = typeof titleOrItemName === 'string' && !titleOrItemName.includes('?') 
                ? `Delete ${titleOrItemName}?` 
                : (titleOrItemName || 'Delete Record?');

            return AnaneAlert.confirm({
                title: title,
                text: typeof messageOrOnConfirm === 'string' ? messageOrOnConfirm : 'This action cannot be undone. Are you sure you wish to proceed?',
                icon: 'warning',
                isDestructive: true,
                confirmButtonColor: '#e11d48',
                confirmButtonText: 'Yes, Delete',
                cancelButtonText: 'Cancel',
                onConfirm: typeof messageOrOnConfirm === 'function' ? messageOrOnConfirm : maybeOnConfirm
            });
        },
        prompt: function(options = {}) {
            return fireHandler(Object.assign({
                input: 'text',
                showCancelButton: true,
                confirmButtonText: 'Save',
                cancelButtonText: 'Cancel'
            }, options));
        }
    };

    // Default global Toast instance
    const Toast = Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3200,
        timerProgressBar: true
    });

    // Modernize browser window.alert
    const nativeAlert = window.alert;
    window.alert = function(msg) {
        return AnaneAlert.alert('Notice', String(msg));
    };

    // Expose globals
    window.Swal = Swal;
    window.Toast = Toast;
    window.AnaneAlert = AnaneAlert;

    // Declarative data-confirm listener
    document.addEventListener('click', function(e) {
        const target = e.target.closest('[data-confirm]');
        if (!target) return;

        e.preventDefault();
        e.stopPropagation();

        const message = target.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
        const title = target.getAttribute('data-confirm-title') || 'Confirmation Required';
        const isDanger = target.getAttribute('data-confirm-danger') === 'true' || target.classList.contains('text-rose-600') || target.classList.contains('bg-rose-600');
        const btnText = target.getAttribute('data-confirm-btn') || (isDanger ? 'Yes, Proceed' : 'Confirm');

        AnaneAlert.confirm({
            title: title,
            text: message,
            isDestructive: isDanger,
            confirmButtonText: btnText,
            confirmButtonColor: isDanger ? '#e11d48' : '#0091ea'
        }).then(result => {
            if (result && result.isConfirmed) {
                // If within a form and it's a submit button
                if (target.type === 'submit' && target.form) {
                    target.form.submit();
                } else if (target.tagName.toLowerCase() === 'a' && target.href) {
                    window.location.href = target.href;
                } else if (typeof target.onclick === 'function') {
                    target.onclick();
                }
            }
        });
    }, true);

    // Inject styles as soon as script evaluates
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', injectStyles);
    } else {
        injectStyles();
    }
})();
