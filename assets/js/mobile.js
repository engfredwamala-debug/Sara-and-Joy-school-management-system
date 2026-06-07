(function () {
    const body = document.body;
    let toggleBtn = document.getElementById('sidebarToggleBtn');
    const storageKey = 'sidebarToggleBtnPosition';
    let pointerDragging = false;
    let clickMoved = false;
    let dragStart = {x: 0, y: 0};
    let btnStart = {x: 0, y: 0};

    function createSidebarOverlay() {
        let overlay = document.querySelector('.sidebar-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'sidebar-overlay';
            overlay.setAttribute('aria-hidden', 'true');
            document.body.appendChild(overlay);
        }
        overlay.removeEventListener('click', closeMobileSidebar);
        overlay.addEventListener('click', closeMobileSidebar);
        return overlay;
    }

    function createMobileSidebarButton() {
        const sidebar = document.querySelector('.sidebar');
        if (!sidebar) {
            return { btn: null, created: false };
        }

        const existing = document.getElementById('sidebarToggleBtn');
        if (existing) {
            return { btn: existing, created: false };
        }

        const btn = document.createElement('button');
        btn.id = 'sidebarToggleBtn';
        btn.type = 'button';
        btn.className = 'sidebar-toggle-btn mobile-menu-btn';
        btn.setAttribute('aria-label', 'Open navigation');
        btn.innerHTML = '<i class="fas fa-bars"></i>';
        document.body.appendChild(btn);
        return { btn, created: true };
    }

    function openMobileSidebar() {
        body.classList.add('sidebar-open');
        createSidebarOverlay();
    }

    function closeMobileSidebar() {
        body.classList.remove('sidebar-open');
    }

    function toggleMobileSidebar() {
        if (body.classList.contains('sidebar-open')) {
            closeMobileSidebar();
        } else {
            openMobileSidebar();
        }
    }

    function saveButtonPosition(left, top) {
        try {
            localStorage.setItem(storageKey, JSON.stringify({left, top}));
        } catch (e) {
            // Ignore storage errors.
        }
    }

    function loadButtonPosition() {
        if (!toggleBtn) {
            return;
        }
        try {
            const saved = localStorage.getItem(storageKey);
            if (!saved) {
                return;
            }
            const position = JSON.parse(saved);
            if (position && typeof position.left === 'number' && typeof position.top === 'number') {
                toggleBtn.style.left = position.left + 'px';
                toggleBtn.style.top = position.top + 'px';
                toggleBtn.style.bottom = 'auto';
            }
        } catch (e) {
            // Ignore invalid data.
        }
    }

    function initFloatingSidebarButton() {
        const buttonInfo = createMobileSidebarButton();
        toggleBtn = buttonInfo.btn;
        if (!toggleBtn) {
            return;
        }

        if (buttonInfo.created) {
            toggleBtn.addEventListener('click', function (event) {
                event.preventDefault();
                toggleMobileSidebar();
            });
        }

        loadButtonPosition();
        toggleBtn.style.touchAction = 'none';
        toggleBtn.style.cursor = 'grab';

        toggleBtn.addEventListener('pointerdown', function (event) {
            if (event.button !== 0) {
                return;
            }
            pointerDragging = false;
            clickMoved = false;
            dragStart = {x: event.clientX, y: event.clientY};
            const rect = toggleBtn.getBoundingClientRect();
            btnStart = {x: rect.left, y: rect.top};
            toggleBtn.setPointerCapture(event.pointerId);
        });

        toggleBtn.addEventListener('pointermove', function (event) {
            if (event.pressure === 0 || (event.pointerType === 'mouse' && event.buttons === 0)) {
                return;
            }
            const dx = event.clientX - dragStart.x;
            const dy = event.clientY - dragStart.y;
            if (!pointerDragging && Math.hypot(dx, dy) > 8) {
                pointerDragging = true;
                clickMoved = true;
                toggleBtn.style.cursor = 'grabbing';
            }
            if (pointerDragging) {
                const newLeft = Math.min(Math.max(8, btnStart.x + dx), window.innerWidth - toggleBtn.offsetWidth - 8);
                const newTop = Math.min(Math.max(8, btnStart.y + dy), window.innerHeight - toggleBtn.offsetHeight - 8);
                toggleBtn.style.left = newLeft + 'px';
                toggleBtn.style.top = newTop + 'px';
                toggleBtn.style.bottom = 'auto';
            }
        });

        toggleBtn.addEventListener('pointerup', function () {
            if (pointerDragging) {
                saveButtonPosition(toggleBtn.offsetLeft, toggleBtn.offsetTop);
            }
            pointerDragging = false;
            toggleBtn.style.cursor = 'grab';
        });

        toggleBtn.addEventListener('click', function (event) {
            if (clickMoved) {
                event.preventDefault();
                event.stopPropagation();
                clickMoved = false;
            }
        });
    }

    function initMobileMenu() {
        window.toggleMobileSidebar = toggleMobileSidebar;
        window.closeMobileSidebar = closeMobileSidebar;

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && body.classList.contains('sidebar-open')) {
                closeMobileSidebar();
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 992 && body.classList.contains('sidebar-open')) {
                closeMobileSidebar();
            }
        });

        const mobileMenuButtons = document.querySelectorAll('.mobile-menu-btn');
        mobileMenuButtons.forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                toggleMobileSidebar();
            });
        });

        initFloatingSidebarButton();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMobileMenu);
    } else {
        initMobileMenu();
    }
})();

// Accessibility: update aria-expanded for mobile menu buttons when sidebar state changes
document.addEventListener('sidebarStateChange', function () {
    const opened = document.body.classList.contains('sidebar-open');
    document.querySelectorAll('.mobile-menu-btn').forEach(btn => {
        try { btn.setAttribute('aria-expanded', opened ? 'true' : 'false'); } catch (e) {}
    });
});

// Trigger custom event whenever sidebar class changes (used by keyboard handlers)
const observer = new MutationObserver(function () {
    const ev = new Event('sidebarStateChange');
    document.dispatchEvent(ev);
});
observer.observe(document.documentElement || document.body, { attributes: true, attributeFilter: ['class'] });
