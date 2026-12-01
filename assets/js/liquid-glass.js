const CDN_URL = 'https://cdn.jsdelivr.net/npm/@ybouane/liquidglass/dist/index.js';
const modulePromise = import(CDN_URL).catch((err) => ({ __err: err }));

const PRESETS = {
    sidebar: {
        blurAmount: 0.36,
        refraction: 0.92,
        chromAberration: 0.045,
        edgeHighlight: 0.09,
        specular: 0.42,
        fresnel: 1,
        cornerRadius: 28,
        zRadius: 34,
        brightness: 0.22,
        saturation: 0.14,
        shadowOpacity: 0.2,
    },
    topbar: {
        blurAmount: 0.34,
        refraction: 0.96,
        chromAberration: 0.05,
        edgeHighlight: 0.095,
        specular: 0.44,
        fresnel: 1,
        cornerRadius: 26,
        zRadius: 32,
        brightness: 0.22,
        saturation: 0.16,
        shadowOpacity: 0.18,
    },
    hero: {
        blurAmount: 0.24,
        refraction: 1.02,
        chromAberration: 0.055,
        edgeHighlight: 0.11,
        specular: 0.48,
        fresnel: 1,
        cornerRadius: 28,
        zRadius: 38,
        brightness: -0.02,
        saturation: 0.24,
        shadowOpacity: 0.24,
    },
    card: {
        blurAmount: 0.36,
        refraction: 0.94,
        chromAberration: 0.045,
        edgeHighlight: 0.09,
        specular: 0.4,
        fresnel: 1,
        cornerRadius: 24,
        zRadius: 32,
        brightness: 0.24,
        saturation: 0.12,
        shadowOpacity: 0.16,
    },
    button: {
        button: true,
        blurAmount: 0.14,
        refraction: 1.06,
        chromAberration: 0.06,
        edgeHighlight: 0.13,
        specular: 0.55,
        fresnel: 1,
        cornerRadius: 22,
        zRadius: 26,
        brightness: 0.04,
        saturation: 0.28,
        shadowOpacity: 0.22,
    },
};

function drawWallpaper(canvas) {
    if (typeof window.__drawCrystalWallpaper === 'function') {
        window.__drawCrystalWallpaper(canvas);
    }
}

function collectTargets() {
    const isDesktop = window.innerWidth >= 1120;
    const selectors = [
        ...(isDesktop ? [{ sel: '.app-sidebar', kind: 'sidebar' }] : []),
        { sel: '.app-topbar', kind: 'topbar' },
        { sel: '.app-topbar .btn-primary', kind: 'button' },
        { sel: '.hero-spotlight', kind: 'hero' },
        { sel: '.attention-card', kind: 'card' },
        { sel: '.metric-card', kind: 'card' },
        { sel: '.summary-tile', kind: 'card' },
        { sel: '.panel-card', kind: 'card' },
    ];

    const seen = new Set();
    const list = [];
    const maxLenses = 12;

    for (const entry of selectors) {
        const nodes = document.querySelectorAll(entry.sel);
        for (const el of nodes) {
            if (seen.has(el) || list.length >= maxLenses) {
                continue;
            }
            const rect = el.getBoundingClientRect();
            if (rect.width < 20 || rect.height < 20) {
                continue;
            }
            seen.add(el);
            list.push({ target: el, kind: entry.kind });
        }
    }
    return list;
}

function getCornerRadius(el, fallback) {
    const cs = window.getComputedStyle(el);
    const parsed = parseFloat(cs.borderTopLeftRadius);
    if (!Number.isFinite(parsed) || parsed <= 0) {
        return fallback;
    }
    const rect = el.getBoundingClientRect();
    return Math.min(Math.round(parsed), Math.floor(Math.min(rect.width, rect.height) / 2));
}

function nextFrames(count) {
    return new Promise((resolve) => {
        const step = (left) => {
            if (left <= 0) {
                resolve();
                return;
            }
            requestAnimationFrame(() => step(left - 1));
        };
        step(count);
    });
}

function initLiquidGlass() {
    const stage = document.getElementById('lg-stage');
    const wallpaper = document.getElementById('lg-wallpaper');
    if (!stage || !wallpaper) {
        return;
    }

    const reduceTransparency = window.matchMedia('(prefers-reduced-transparency: reduce)').matches;

    let instance = null;
    let pairs = [];
    let rafId = 0;
    let resizeTimer = 0;
    let resizeObserver = null;
    let liquidGlassClass = null;
    let mountSeq = 0;
    let refreshTimer = 0;

    const cleanup = () => {
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = 0;
        }
        if (refreshTimer) {
            clearTimeout(refreshTimer);
            refreshTimer = 0;
        }
        if (resizeObserver) {
            resizeObserver.disconnect();
            resizeObserver = null;
        }
        if (instance && typeof instance.destroy === 'function') {
            try {
                instance.destroy();
            } catch {
            }
            instance = null;
        }
        for (const pair of pairs) {
            pair.target.removeAttribute('data-lg-active');
            for (const [ev, fn] of pair.listeners) {
                pair.target.removeEventListener(ev, fn);
            }
            pair.lens.remove();
        }
        pairs = [];
        document.documentElement.classList.remove('has-lg-lenses', 'has-liquid-glass');
    };

    const syncPositions = () => {
        rafId = 0;
        const vh = window.innerHeight;
        const vw = window.innerWidth;

        for (const pair of pairs) {
            const rect = pair.target.getBoundingClientRect();
            const isVisible =
                rect.width > 4 &&
                rect.height > 4 &&
                rect.bottom > -80 &&
                rect.top < vh + 80 &&
                rect.right > -80 &&
                rect.left < vw + 80;

            if (!isVisible) {
                pair.lens.style.visibility = 'hidden';
                continue;
            }

            pair.lens.style.visibility = 'visible';
            pair.lens.style.left = `${Math.round(rect.left)}px`;
            pair.lens.style.top = `${Math.round(rect.top)}px`;
            pair.lens.style.width = `${Math.round(rect.width)}px`;
            pair.lens.style.height = `${Math.round(rect.height)}px`;
        }
    };

    const scheduleSync = () => {
        if (!rafId && pairs.length > 0) {
            rafId = requestAnimationFrame(syncPositions);
        }
    };

    const mountShaders = async (redraw) => {
        const seq = ++mountSeq;
        if (reduceTransparency) {
            document.documentElement.classList.remove('is-workspace-swapping');
            document.documentElement.dataset.lgState = 'reduced';
            return;
        }

        if (redraw) {
            cleanup();
            drawWallpaper(wallpaper);
        }

        const targets = collectTargets();
        if (targets.length === 0) {
            document.documentElement.dataset.lgState = 'empty';
            return;
        }

        if (!liquidGlassClass) {
            const mod = await modulePromise;
            if (seq !== mountSeq) {
                return;
            }
            if (mod && mod.__err) {
                document.documentElement.dataset.lgState = 'cdn-fallback';
                document.documentElement.dataset.lgError = String(mod.__err && mod.__err.message ? mod.__err.message : mod.__err);
                return;
            }
            liquidGlassClass = mod?.LiquidGlass || mod?.default?.LiquidGlass || null;
        }
        if (!liquidGlassClass || seq !== mountSeq) {
            document.documentElement.dataset.lgState = 'no-export';
            return;
        }

        if (pairs.length > 0) {
            cleanup();
        }

        const lensNodes = [];
        for (const item of targets) {
            const rect = item.target.getBoundingClientRect();
            const baseCfg = PRESETS[item.kind] || PRESETS.card;
            const radius = getCornerRadius(item.target, baseCfg.cornerRadius);
            const lens = document.createElement('div');
            lens.className = `lg-lens lg-lens--${item.kind}`;
            lens.style.left = `${Math.round(rect.left)}px`;
            lens.style.top = `${Math.round(rect.top)}px`;
            lens.style.width = `${Math.round(rect.width)}px`;
            lens.style.height = `${Math.round(rect.height)}px`;
            lens.style.borderRadius = `${radius}px`;
            lens.dataset.config = JSON.stringify({
                ...baseCfg,
                cornerRadius: radius,
                zRadius: Math.min(baseCfg.zRadius, Math.max(12, Math.floor(Math.min(rect.width, rect.height) / 2))),
            });
            stage.appendChild(lens);
            lensNodes.push(lens);

            const listeners = [];
            if (baseCfg.button) {
                for (const evName of ['pointerenter', 'pointerleave', 'pointerdown', 'pointerup']) {
                    const handler = () => {
                        lens.dispatchEvent(new PointerEvent(evName, { bubbles: false }));
                    };
                    item.target.addEventListener(evName, handler, { passive: true });
                    listeners.push([evName, handler]);
                }
            }

            pairs.push({ target: item.target, lens, kind: item.kind, listeners });
        }

        try {
            instance = await liquidGlassClass.init({
                root: stage,
                glassElements: lensNodes,
            });
            if (seq !== mountSeq) {
                cleanup();
                return;
            }

            syncPositions();
            await nextFrames(2);
            if (seq !== mountSeq) {
                cleanup();
                return;
            }

            document.documentElement.classList.add('has-lg-lenses');
            await nextFrames(1);
            if (seq !== mountSeq) {
                cleanup();
                return;
            }

            for (const pair of pairs) {
                pair.target.setAttribute('data-lg-active', 'true');
            }
            document.documentElement.classList.remove('is-workspace-swapping');
            document.documentElement.classList.add('has-liquid-glass');
            document.documentElement.dataset.lgState = 'active';
            delete document.documentElement.dataset.lgError;

            if (typeof ResizeObserver !== 'undefined') {
                resizeObserver = new ResizeObserver(scheduleSync);
                for (const pair of pairs) {
                    resizeObserver.observe(pair.target);
                }
            }
            const settleStart = performance.now();
            const settleLoop = (now) => {
                syncPositions();
                if (seq === mountSeq && now - settleStart < 380) {
                    requestAnimationFrame(settleLoop);
                }
            };
            requestAnimationFrame(settleLoop);
        } catch (err) {
            cleanup();
            document.documentElement.classList.remove('is-workspace-swapping');
            document.documentElement.dataset.lgState = 'init-error';
            document.documentElement.dataset.lgError = String(err && err.message ? err.message : err);
        }
    };

    window.__refreshLiquidGlassWorkspace = () => {
        clearTimeout(refreshTimer);
        refreshTimer = window.setTimeout(() => {
            mountShaders(false);
        }, 230);
    };

    window.addEventListener('scroll', scheduleSync, { passive: true });

    window.addEventListener('resize', () => {
        drawWallpaper(wallpaper);
        clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(() => {
            mountShaders(true);
        }, 220);
    }, { passive: true });

    const sidebarToggle = document.getElementById('sidebar-toggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', () => {
            const start = performance.now();
            const tick = (now) => {
                syncPositions();
                if (now - start < 320) {
                    requestAnimationFrame(tick);
                }
            };
            requestAnimationFrame(tick);
        });
    }

    document.addEventListener('click', (e) => {
        if (e.target instanceof Element && e.target.closest('[data-attention-tab], summary')) {
            requestAnimationFrame(scheduleSync);
            window.setTimeout(scheduleSync, 60);
        }
    }, { passive: true });

    window.addEventListener('pageshow', (e) => {
        if (e.persisted) {
            mountShaders(true);
        }
    });

    mountShaders(false);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLiquidGlass, { once: true });
} else {
    initLiquidGlass();
}
