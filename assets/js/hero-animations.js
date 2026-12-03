/**
 * Soft Liquid Aura Orbs Hero Animation (Pure HTML5 Canvas, 60fps)
 * - Minimalist drifting pastel Royal Cobalt (#003B95), Sky Blue, and
 *   Tangerine Orange (#FF7A00) aura blobs with silky mouse parallax
 */
(() => {
    const canvas = document.getElementById('fractalGlassCanvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    let width = 0, height = 0, dpr = 1;
    let targetMouse = { x: 0.5, y: 0.5, active: false };
    let currentMouse = { x: 0.5, y: 0.5 };

    function resize() {
        const rect = canvas.getBoundingClientRect();
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        width = Math.max(1, rect.width);
        height = Math.max(1, rect.height);
        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function renderOrbs(t) {
        ctx.fillStyle = '#F5F8FF';
        ctx.fillRect(0, 0, width, height);

        currentMouse.x += (targetMouse.x - currentMouse.x) * 0.06;
        currentMouse.y += (targetMouse.y - currentMouse.y) * 0.06;

        const mx = (currentMouse.x - 0.5) * 110;
        const my = (currentMouse.y - 0.5) * 90;
        const baseR = Math.max(width, height);

        const blobs = [
            {
                x: width * 0.20 + Math.sin(t * 0.45) * 80 + mx,
                y: height * 0.34 + Math.cos(t * 0.38) * 55 + my,
                r: baseR * 0.38,
                color: 'rgba(0, 59, 149, 0.17)',
            },
            {
                x: width * 0.80 + Math.cos(t * 0.42) * 75 - mx,
                y: height * 0.42 + Math.sin(t * 0.50) * 65 - my,
                r: baseR * 0.36,
                color: 'rgba(255, 122, 0, 0.19)',
            },
            {
                x: width * 0.52 + Math.sin(t * 0.34 + 2.0) * 90 + mx * 0.5,
                y: height * 0.82 + Math.cos(t * 0.36 + 1.0) * 50,
                r: baseR * 0.32,
                color: 'rgba(37, 99, 235, 0.13)',
            },
            {
                x: currentMouse.x * width,
                y: currentMouse.y * height,
                r: baseR * 0.22,
                color: 'rgba(255, 140, 26, 0.13)',
            },
        ];

        blobs.forEach((b) => {
            const g = ctx.createRadialGradient(b.x, b.y, 0, b.x, b.y, b.r);
            g.addColorStop(0, b.color);
            g.addColorStop(1, 'rgba(245, 248, 255, 0)');
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, width, height);
        });
    }

    window.addEventListener('pointermove', (e) => {
        const rect = canvas.getBoundingClientRect();
        const inside =
            e.clientX >= rect.left &&
            e.clientX <= rect.right &&
            e.clientY >= rect.top &&
            e.clientY <= rect.bottom;
        if (inside) {
            targetMouse.x = (e.clientX - rect.left) / Math.max(rect.width, 1);
            targetMouse.y = (e.clientY - rect.top) / Math.max(rect.height, 1);
            targetMouse.active = true;
        } else {
            targetMouse.x = 0.5;
            targetMouse.y = 0.5;
            targetMouse.active = false;
        }
    }, { passive: true });

    const ro = new ResizeObserver(resize);
    ro.observe(canvas);
    resize();

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const start = performance.now();

    function loop(now) {
        const t = prefersReducedMotion ? 1.0 : (now - start) * 0.001;
        renderOrbs(t);
        if (!prefersReducedMotion) {
            requestAnimationFrame(loop);
        }
    }

    requestAnimationFrame(loop);
})();
