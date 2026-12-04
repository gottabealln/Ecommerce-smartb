/**
 * Isometric Cubes Hero Animation (Pure Canvas 2D, built from scratch)
 * - A field of isometric pillars that breathe in a travelling wave
 * - Hover: pillars near the cursor rise, glow tangerine and ripple outward
 * - Click / tap: shockwave ring travels across the grid
 * - Subtle parallax follows the pointer; pauses off-screen; respects reduced motion
 */
(() => {
    const canvas = document.getElementById('isoCubesCanvas');
    const hero = document.getElementById('heroSection');
    if (!canvas || !hero) return;

    const ctx = canvas.getContext('2d');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const DARK_SLATE = [18, 34, 72];
    const DEEP_COBALT = [26, 62, 138];
    const TANGERINE = [255, 122, 0];

    let W = 0, H = 0, dpr = 1, S = 64;
    const SQ3 = Math.sqrt(3);
    const pointer = { x: -9999, y: -9999, active: false, nx: 0, ny: 0 };
    const parallax = { x: 0, y: 0 };
    const shocks = [];
    const hoverMap = new Map();
    let running = true;
    let visible = true;

    function resize() {
        const rect = hero.getBoundingClientRect();
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = Math.max(1, Math.floor(rect.width));
        H = Math.max(1, Math.floor(rect.height));
        canvas.width = Math.floor(W * dpr);
        canvas.height = Math.floor(H * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        S = Math.max(46, Math.min(86, W / 10.5));
        measureTextZone();
    }

    // "Calm zone": cubes behind the hero copy fade to soft pastel tints so text stays crisp
    const textZone = { x0: 0, y0: 0, x1: 0, y1: 0, on: false };
    function measureTextZone() {
        const el = hero.querySelector('.hero-copy-panel');
        if (!el) { textZone.on = false; return; }
        const hr = hero.getBoundingClientRect();
        const r = el.getBoundingClientRect();
        const pad = S * 0.6;
        textZone.x0 = r.left - hr.left - pad;
        textZone.x1 = r.right - hr.left + pad;
        textZone.y0 = r.top - hr.top - pad;
        textZone.y1 = r.bottom - hr.top + pad;
        textZone.on = true;
    }

    // 1 = fully inside the text zone, 0 = outside (soft edge)
    function calmAmount(x, y) {
        if (!textZone.on) return 0;
        const fall = S * 1.6;
        const dx = Math.max(textZone.x0 - x, 0, x - textZone.x1);
        const dy = Math.max(textZone.y0 - y, 0, y - textZone.y1);
        const d = Math.sqrt(dx * dx + dy * dy);
        const k = Math.max(0, 1 - d / fall);
        return k * k * (3 - 2 * k);
    }

    function mix(a, b, t) {
        return [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t];
    }

    function shade(c, k, whiten) {
        const r = c[0] * k + (255 - c[0] * k) * whiten;
        const g = c[1] * k + (255 - c[1] * k) * whiten;
        const b = c[2] * k + (255 - c[2] * k) * whiten;
        return `rgb(${r | 0},${g | 0},${b | 0})`;
    }

    function pointerEvent(e) {
        const rect = hero.getBoundingClientRect();
        pointer.x = e.clientX - rect.left;
        pointer.y = e.clientY - rect.top;
        pointer.active = true;
        pointer.nx = (pointer.x / rect.width - 0.5) * 2;
        pointer.ny = (pointer.y / rect.height - 0.5) * 2;
    }

    hero.addEventListener('pointermove', pointerEvent, { passive: true });
    hero.addEventListener('pointerdown', (e) => {
        pointerEvent(e);
        if (e.target.closest('a, button, input, textarea, select, label, form, .accordion')) return;
        shocks.push({ x: pointer.x, y: pointer.y, t0: performance.now() });
        if (shocks.length > 4) shocks.shift();
    }, { passive: true });
    hero.addEventListener('pointerleave', () => {
        pointer.active = false;
        pointer.nx = 0;
        pointer.ny = 0;
    });

    function draw(now) {
        const t = now / 1000;
        ctx.clearRect(0, 0, W, H);

        // Ease parallax toward pointer
        parallax.x += (pointer.nx * S * 0.45 - parallax.x) * 0.06;
        parallax.y += (pointer.ny * S * 0.28 - parallax.y) * 0.06;

        const tw = SQ3 * S;       // tile width
        const th = S;             // tile height
        const cx = W * 0.5 + parallax.x;
        const cy = H * 0.58 + parallax.y;
        const N = Math.ceil((W / tw + H / th)) + 3;
        const f = 0.84;           // footprint (leaves glassy gaps)
        const half = f / 2;

        // Prune expired shockwaves
        for (let i = shocks.length - 1; i >= 0; i--) {
            if (now - shocks[i].t0 > 2600) shocks.splice(i, 1);
        }

        const sigma = S * 1.9;
        const twoSigma2 = 2 * sigma * sigma;

        for (let i = -N; i <= N; i++) {
            for (let j = -N; j <= N; j++) {
                const gx = cx + (i - j) * tw * 0.5;
                const gy = cy + (i + j) * th * 0.5;
                if (gx < -tw * 1.2 || gx > W + tw * 1.2 || gy < -th * 4 || gy > H + th * 3) continue;

                // Ambient breathing wave
                let z = 0.62
                    + 0.34 * Math.sin(t * 0.95 + i * 0.52 + j * 0.34)
                    + 0.20 * Math.sin(t * 0.55 - i * 0.28 + j * 0.62);

                // Hover response (smoothed per cube)
                const key = (i + 200) * 1000 + (j + 200);
                let hv = hoverMap.get(key) || 0;
                let target = 0;
                if (pointer.active) {
                    const dx = gx - pointer.x;
                    const dy = (gy - S * 0.5) - pointer.y;
                    target = Math.exp(-(dx * dx + dy * dy) / twoSigma2);
                }
                hv += (target - hv) * 0.14;
                if (hv < 0.002 && target === 0) hoverMap.delete(key); else hoverMap.set(key, hv);
                z += hv * 1.7;

                // Click shockwave ring
                let ring = 0;
                for (let s = 0; s < shocks.length; s++) {
                    const sh = shocks[s];
                    const age = (now - sh.t0) / 1000;
                    const dx = gx - sh.x;
                    const dy = gy - sh.y;
                    const d = Math.sqrt(dx * dx + dy * dy);
                    const front = age * S * 7.5;
                    const w = S * 1.4;
                    ring += Math.exp(-Math.pow((d - front) / w, 2)) * Math.max(0, 1 - age / 2.6);
                }
                z += ring * 1.9;
                z = Math.max(0.3, z);

                // Dark-mode color: obsidian slate -> deep cobalt -> glowing tangerine on hover/click
                const px = gx / W;
                let ct = Math.min(1, Math.max(0, px * 0.85 + (j - i) * 0.014 + 0.08));
                let base = ct < 0.72
                    ? mix(DARK_SLATE, DEEP_COBALT, ct / 0.72)
                    : mix(DEEP_COBALT, [95, 58, 72], (ct - 0.72) / 0.28);
                const energy = Math.min(1, hv * 1.15 + ring * 0.9);
                base = mix(base, TANGERINE, energy * 0.92);
                const lift = Math.min(1, z / 2.2);
                // Calm zone: dim slightly into midnight navy behind white text
                const calm = calmAmount(gx, gy - z * S * 0.5) * (1 - Math.min(1, energy * 1.2));
                base = mix(base, [11, 22, 50], calm * 0.65);
                if (calm > 0) z = 0.3 + (z - 0.3) * (1 - calm * 0.65);

                const topY = gy - z * S;

                // Subtle dark floor tile
                ctx.beginPath();
                ctx.moveTo(gx, gy - half * th);
                ctx.lineTo(gx + half * tw, gy);
                ctx.lineTo(gx, gy + half * th);
                ctx.lineTo(gx - half * tw, gy);
                ctx.closePath();
                ctx.fillStyle = 'rgba(0, 0, 0, 0.28)';
                ctx.fill();

                // Right face (deepest shadow)
                ctx.beginPath();
                ctx.moveTo(gx + half * tw, topY);
                ctx.lineTo(gx, topY + half * th);
                ctx.lineTo(gx, gy + half * th);
                ctx.lineTo(gx + half * tw, gy);
                ctx.closePath();
                ctx.fillStyle = shade(base, 0.52, 0.01);
                ctx.fill();

                // Left face (mid tone)
                ctx.beginPath();
                ctx.moveTo(gx - half * tw, topY);
                ctx.lineTo(gx, topY + half * th);
                ctx.lineTo(gx, gy + half * th);
                ctx.lineTo(gx - half * tw, gy);
                ctx.closePath();
                ctx.fillStyle = shade(base, 0.78, 0.03);
                ctx.fill();

                // Top face (lit surface + crisp edge highlight)
                ctx.beginPath();
                ctx.moveTo(gx, topY - half * th);
                ctx.lineTo(gx + half * tw, topY);
                ctx.lineTo(gx, topY + half * th);
                ctx.lineTo(gx - half * tw, topY);
                ctx.closePath();
                ctx.fillStyle = shade(base, 1.05 + lift * 0.14, 0.06 + energy * 0.12);
                ctx.fill();
                ctx.lineWidth = 1;
                ctx.strokeStyle = energy > 0.15
                    ? `rgba(255, 190, 120, ${0.35 + energy * 0.45})`
                    : 'rgba(130, 175, 255, 0.22)';
                ctx.stroke();
            }
        }
    }

    function loop(now) {
        if (!running) return;
        if (visible) draw(now);
        requestAnimationFrame(loop);
    }

    resize();
    window.addEventListener('resize', resize);
    window.addEventListener('load', measureTextZone);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(measureTextZone);

    if ('IntersectionObserver' in window) {
        new IntersectionObserver((entries) => {
            visible = entries[0].isIntersecting;
        }, { threshold: 0 }).observe(hero);
    }

    if (reduceMotion) {
        draw(0);
    } else {
        requestAnimationFrame(loop);
    }
})();
