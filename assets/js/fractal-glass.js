/**
 * Light-Mode Interactive Fractal / Fluted Glass Shader (Pure WebGL GLSL, from scratch)
 * - Crisp pearlescent light canvas with flowing Buymoon Royal Cobalt (#003B95) &
 *   Tangerine Orange (#FF7A00) translucent light waves refracting behind vertical glass ribs
 * - Vivid hover reaction: cursor bends the glass flutes, boosts RGB prism dispersion,
 *   and glides a soft cobalt-tangerine light shimmer across the crystal ridges
 */
(() => {
    const canvas = document.getElementById('fractalGlassCanvas');
    if (!canvas) return;

    const gl = canvas.getContext('webgl', { antialias: true, alpha: false, powerPreference: 'high-performance' });
    if (!gl) return;

    const vertSrc = `
        attribute vec2 a_pos;
        varying vec2 v_uv;
        void main() {
            v_uv = a_pos * 0.5 + 0.5;
            gl_Position = vec4(a_pos, 0.0, 1.0);
        }
    `;

    const fragSrc = `
        precision highp float;
        varying vec2 v_uv;

        uniform vec2 u_res;
        uniform float u_time;
        uniform vec2 u_mouse;
        uniform float u_hover;
        uniform float u_speed;
        uniform float u_scroll;

        float hash(vec2 p) {
            return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453123);
        }

        // Soft Light-Mode Buymoon Cobalt & Tangerine Fluid Field
        vec3 fluidLightField(vec2 p, float t, vec2 m, float hover, float scroll, float aspect) {
            vec2 q = p;
            q.y -= scroll * 0.42; // Light waves sweep upward as you scroll
            q.x += 0.11 * sin(q.y * 2.3 + t * 0.45) + 0.05 * cos(q.x * 2.8 - t * 0.35);
            q.y += 0.11 * cos(q.x * 2.1 - t * 0.40) + 0.05 * sin(q.y * 2.6 + t * 0.30);

            // Airy pearlescent light base (#F3F7FE)
            vec3 base       = vec3(0.952, 0.968, 0.996);
            vec3 cobaltTint = vec3(0.100, 0.360, 0.860); // Buymoon Royal Cobalt
            vec3 skyTint    = vec3(0.420, 0.680, 0.990); // Soft sky sapphire
            vec3 orangeTint = vec3(1.000, 0.500, 0.080); // Buymoon Tangerine Orange
            vec3 peachTint  = vec3(1.000, 0.740, 0.480); // Warm golden peach

            // Flowing color clouds behind frosted glass
            vec2 c1 = vec2(0.18 + 0.16 * sin(t * 0.38), 0.66 + 0.18 * cos(t * 0.31)) + (m - 0.5) * 0.14 * hover;
            vec2 c2 = vec2(0.84 + 0.14 * cos(t * 0.34), 0.34 + 0.20 * sin(t * 0.42)) - (m - 0.5) * 0.12 * hover;
            vec2 c3 = vec2(0.56 + 0.22 * sin(t * 0.26 + 1.5), 0.18 + 0.15 * cos(t * 0.34 + 0.7));
            vec2 c4 = vec2(0.45 + 0.20 * cos(t * 0.29 + 2.5), 0.86 + 0.12 * sin(t * 0.27));

            float w1 = exp(-dot(q - c1, q - c1) * 4.5) * 0.34;
            float w2 = exp(-dot(q - c2, q - c2) * 4.8) * 0.32;
            float w3 = exp(-dot(q - c3, q - c3) * 5.2) * 0.22;
            float w4 = exp(-dot(q - c4, q - c4) * 5.0) * 0.24;

            vec3 col = base;
            col = mix(col, cobaltTint, clamp(w1, 0.0, 0.55));
            col = mix(col, orangeTint, clamp(w2, 0.0, 0.48));
            col = mix(col, skyTint,    clamp(w3, 0.0, 0.38));
            col = mix(col, peachTint,  clamp(w4, 0.0, 0.38));

            // Cursor-tracking color refraction wave behind the frosted ribs
            vec2 mDelta = (p - m) * vec2(aspect, 1.0);
            float mDist = length(mDelta);
            float spot  = exp(-mDist * mDist * 5.5) * hover;
            vec3 cursorTint = mix(orangeTint, cobaltTint, 0.5 + 0.45 * sin(t * 0.9 + p.x * 2.0));
            col = mix(col, cursorTint, clamp(spot * 0.36, 0.0, 0.45));

            return col;
        }

        void main() {
            vec2 uv = v_uv;
            float aspect = u_res.x / max(u_res.y, 1.0);

            // Cursor influence in aspect-corrected space
            vec2 cursorDelta = (uv - u_mouse) * vec2(aspect, 1.0);
            float cursorDist = length(cursorDelta);
            float cursorInfluence = exp(-cursorDist * cursorDist * 4.2) * u_hover;

            // Vertical fluted crystal glass ribs
            float flutes = clamp(floor(u_res.x / 30.0), 16.0, 54.0);
            float ribCoord = uv.x * flutes;
            float ribLocal = fract(ribCoord) * 2.0 - 1.0;

            // Cylindrical optical refraction — amplifies on hover AND melts smoothly on scroll!
            float curve = sin(ribLocal * 3.14159265);
            float micro = sin(ribLocal * 6.28318530) * 0.22;
            float hoverBoost = 1.0 + cursorInfluence * (2.2 + u_speed * 1.8) + u_scroll * 2.5;
            float refractAmt = (curve + micro) * (0.030 / max(aspect * 0.52, 0.7)) * hoverBoost;

            // Smooth radial glass push/pull near cursor
            vec2 lensPull = cursorDelta * cursorInfluence * 0.05;

            // Chromatic prism dispersion along each flute (intensifies as you scroll)
            float disp = 0.26 + cursorInfluence * 0.48 + u_scroll * 0.65;
            vec2 uvR = uv + vec2(refractAmt * (1.0 + disp), curve * 0.006 * hoverBoost) - lensPull * 1.15;
            vec2 uvG = uv + vec2(refractAmt,                curve * 0.004 * hoverBoost) - lensPull;
            vec2 uvB = uv + vec2(refractAmt * (1.0 - disp), curve * 0.002 * hoverBoost) - lensPull * 0.85;

            float t = u_time;
            float r = fluidLightField(uvR, t, u_mouse, u_hover, u_scroll, aspect).r;
            float g = fluidLightField(uvG, t, u_mouse, u_hover, u_scroll, aspect).g;
            float b = fluidLightField(uvB, t, u_mouse, u_hover, u_scroll, aspect).b;
            vec3 color = vec3(r, g, b);

            // Architectural frosted glass rib shading (crisp light ridge + cool blue-gray shadow groove)
            float ridge  = pow(max(0.0, 1.0 - abs(ribLocal - 0.52) * 4.2), 2.5);
            float groove = smoothstep(0.72, 1.0, abs(ribLocal));
            color -= vec3(0.075, 0.068, 0.045) * groove * (0.95 + cursorInfluence * 0.55 + u_scroll * 0.45);
            color += vec3(0.070, 0.075, 0.085) * ridge * (0.85 + cursorInfluence * 0.9 + u_scroll * 0.75);

            // Frosted pearl mist wash as hero scrolls away
            vec3 frostTint = vec3(0.955, 0.972, 0.998);
            color = mix(color, frostTint, u_scroll * 0.36);

            // Subtle tactile grain
            float grain = (hash(gl_FragCoord.xy + fract(t) * 100.0) - 0.5) * 0.014;
            color += grain;

            gl_FragColor = vec4(clamp(color, 0.0, 1.0), 1.0);
        }
    `;

    function compile(type, source) {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
            console.warn('FractalGlass shader error:', gl.getShaderInfoLog(shader));
            return null;
        }
        return shader;
    }

    const vs = compile(gl.VERTEX_SHADER, vertSrc);
    const fs = compile(gl.FRAGMENT_SHADER, fragSrc);
    if (!vs || !fs) return;

    const program = gl.createProgram();
    gl.attachShader(program, vs);
    gl.attachShader(program, fs);
    gl.linkProgram(program);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) return;
    gl.useProgram(program);

    const buf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);

    const aPos = gl.getAttribLocation(program, 'a_pos');
    gl.enableVertexAttribArray(aPos);
    gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0);

    const uRes    = gl.getUniformLocation(program, 'u_res');
    const uTime   = gl.getUniformLocation(program, 'u_time');
    const uMouse  = gl.getUniformLocation(program, 'u_mouse');
    const uHover  = gl.getUniformLocation(program, 'u_hover');
    const uSpeed  = gl.getUniformLocation(program, 'u_speed');
    const uScroll = gl.getUniformLocation(program, 'u_scroll');

    let targetMouse = { x: 0.5, y: 0.5 };
    let currentMouse = { x: 0.5, y: 0.5 };
    let targetHover = 0.0;
    let currentHover = 0.0;
    let targetScroll = 0.0;
    let currentScroll = 0.0;
    let speed = 0.0;

    window.addEventListener('scroll', () => {
        const h = Math.max(canvas.offsetHeight * 0.9, 1);
        targetScroll = Math.min(1, Math.max(0, window.scrollY / h));
    }, { passive: true });

    window.addEventListener('pointermove', (e) => {
        const rect = canvas.getBoundingClientRect();
        const inside =
            e.clientX >= rect.left &&
            e.clientX <= rect.right &&
            e.clientY >= rect.top &&
            e.clientY <= rect.bottom;

        if (inside) {
            const nx = (e.clientX - rect.left) / Math.max(rect.width, 1);
            const ny = 1.0 - (e.clientY - rect.top) / Math.max(rect.height, 1);
            const dx = nx - targetMouse.x;
            const dy = ny - targetMouse.y;
            speed = Math.min(1.0, speed + Math.hypot(dx, dy) * 6.5);
            targetMouse.x = nx;
            targetMouse.y = ny;
            targetHover = 1.0;
        } else {
            targetHover = 0.0;
        }
    }, { passive: true });

    document.addEventListener('pointerleave', () => {
        targetHover = 0.0;
    });

    function resize() {
        const rect = canvas.getBoundingClientRect();
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const w = Math.max(1, Math.floor(rect.width * dpr));
        const h = Math.max(1, Math.floor(rect.height * dpr));
        if (canvas.width !== w || canvas.height !== h) {
            canvas.width = w;
            canvas.height = h;
            gl.viewport(0, 0, w, h);
        }
    }

    const ro = new ResizeObserver(resize);
    ro.observe(canvas);
    resize();

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const start = performance.now();

    function render(now) {
        resize();
        const elapsed = prefersReducedMotion ? 1.5 : (now - start) * 0.001;

        currentMouse.x += (targetMouse.x - currentMouse.x) * 0.11;
        currentMouse.y += (targetMouse.y - currentMouse.y) * 0.11;
        currentHover   += (targetHover - currentHover) * 0.08;
        currentScroll  += (targetScroll - currentScroll) * 0.12;
        speed          *= 0.90;

        gl.uniform2f(uRes, canvas.width, canvas.height);
        gl.uniform1f(uTime, elapsed);
        gl.uniform2f(uMouse, currentMouse.x, currentMouse.y);
        gl.uniform1f(uHover, currentHover);
        gl.uniform1f(uSpeed, speed);
        gl.uniform1f(uScroll, currentScroll);
        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);

        if (!prefersReducedMotion) {
            requestAnimationFrame(render);
        }
    }

    requestAnimationFrame(render);
})();
