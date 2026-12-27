/* Flowstate Interactive Button Motion Controller (Magnetic + Spotlight + Ripple) */
(function initFlowstateButtonMotion() {
    if (window.__flowstateBtnMotionReady) return;
    window.__flowstateBtnMotionReady = true;

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReduced) return;

    const SELECTOR = [
        '.pill-btn',
        '.glass-btn',
        '.options-toggle',
        '.auth-tab-btn',
        '.btn',
        '.back-link',
        '.cue-seek-btn',
        '.btn-del',
        '.style-mini-btn'
    ].join(', ');

    const MAGNETIC_SKIP = '.btn-del, .auth-tab-btn, .style-mini-btn';

    let activeEl = null;

    function resetButton(el) {
        if (!el) return;
        el.style.setProperty('--mag-x', '0px');
        el.style.setProperty('--mag-y', '0px');
    }

    function updateSpotlightAndMagnet(el, clientX, clientY) {
        const rect = el.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) return;

        const relX = clientX - rect.left;
        const relY = clientY - rect.top;
        el.style.setProperty('--mx', `${relX.toFixed(1)}px`);
        el.style.setProperty('--my', `${relY.toFixed(1)}px`);

        if (!el.matches(MAGNETIC_SKIP) && !el.disabled) {
            const normX = (relX / rect.width) * 2 - 1;
            const normY = (relY / rect.height) * 2 - 1;
            const maxX = Math.min(4.5, rect.width * 0.032);
            const maxY = Math.min(3.5, rect.height * 0.075);
            el.style.setProperty('--mag-x', `${(normX * maxX).toFixed(2)}px`);
            el.style.setProperty('--mag-y', `${(normY * maxY).toFixed(2)}px`);
        }
    }

    document.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'mouse') return;
        const hit = e.target && e.target.closest ? e.target.closest(SELECTOR) : null;
        if (hit !== activeEl) {
            resetButton(activeEl);
            activeEl = hit;
        }
        if (activeEl && !activeEl.disabled) {
            updateSpotlightAndMagnet(activeEl, e.clientX, e.clientY);
        }
    }, { passive: true });

    document.addEventListener('pointerleave', () => {
        resetButton(activeEl);
        activeEl = null;
    }, { passive: true });

    window.addEventListener('blur', () => {
        resetButton(activeEl);
        activeEl = null;
    });

    function spawnRipple(el, clientX, clientY) {
        if (!el || el.disabled) return;
        const rect = el.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) return;

        const size = Math.max(rect.width, rect.height) * 2.2;
        const x = (clientX || clientY) ? (clientX - rect.left) : rect.width / 2;
        const y = (clientX || clientY) ? (clientY - rect.top) : rect.height / 2;

        const ripple = document.createElement('span');
        ripple.className = 'fs-btn-ripple';
        ripple.style.width = `${size.toFixed(1)}px`;
        ripple.style.height = `${size.toFixed(1)}px`;
        ripple.style.left = `${x.toFixed(1)}px`;
        ripple.style.top = `${y.toFixed(1)}px`;
        el.appendChild(ripple);
        window.setTimeout(() => ripple.remove(), 620);
    }

    document.addEventListener('pointerdown', (e) => {
        const hit = e.target && e.target.closest ? e.target.closest(SELECTOR) : null;
        if (!hit || hit.disabled) return;
        spawnRipple(hit, e.clientX, e.clientY);
    }, { passive: true });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const el = document.activeElement;
        if (el && el.matches && el.matches(SELECTOR) && !el.disabled) {
            spawnRipple(el, 0, 0);
        }
    });

    // Sync subtle pulse on #saveBtn when #unsavedPill becomes visible
    const unsavedPill = document.getElementById('unsavedPill');
    const saveBtn = document.getElementById('saveBtn');
    if (unsavedPill && saveBtn && typeof MutationObserver !== 'undefined') {
        const syncSavePulse = () => {
            saveBtn.classList.toggle('has-unsaved-pulse', unsavedPill.classList.contains('visible'));
        };
        syncSavePulse();
        new MutationObserver(syncSavePulse).observe(unsavedPill, {
            attributes: true,
            attributeFilter: ['class']
        });
    }
})();
