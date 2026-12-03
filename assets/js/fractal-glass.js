/**
 * Next-Gen Light-Mode Fractal / Fluted Crystal Glass Shader (Pure WebGL GLSL)
 * Features:
 * - Sweeping diagonal silk-aurora ribbons & shimmering caustic light folds
 *   in Buymoon Royal Cobalt (#003B95), Electric Sapphire, and Vibrant Tangerine (#FF7A00)
 * - Authentic cylindrical fluted glass magnification (signature staircase/S-curve refraction)
 * - Vivid RGB chromatic prism dispersion + razor-sharp crystal specular glints
 * - Interactive cursor prism beam + click shockwave refraction ripple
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

        uniform vec2  u_res;
        uniform float u_time;
        uniform vec2  u_mouse;
        uniform float u_hover;
        uniform float u_speed;
        uniform vec2  u_ripplePos;
        uniform float u_rippleAge;

        float hash(vec2 p) {
            return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453123);
        }

        // Domain-warped flowing silk-ribbon & caustic light field behind the crystal glass
        vec3 studioLightScene(vec2 p, float t, vec2 m, float hover, float aspect) {
            // Smooth flowing organic warp
            vec2 q = p;
            q.x += 0.16 * sin(p.y * 3.2 + t * 0.85) + 0.07 * cos(p.x * 4.0 - t * 0.55);
            q.y += 0.14 * cos(p.x * 2.8 - t * 0.70) + 0.06 * sin(p.y * 3.6 + t * 0.45);

            // Crisp studio pearl-white canvas
            vec3 bg       = vec3(0.958, 0.973, 0.998);
            vec3 cobalt   = vec3(0.000, 0.255, 0.780); // Buymoon Royal Cobalt
            vec3 sapphire = vec3(0.060, 0.560, 0.980); // Luminous Electric Sapphire
            vec3 orange   = vec3(1.000, 0.455, 0.000); // Buymoon Tangerine Orange
            vec3 gold     = vec3(1.000, 0.720, 0.180); // Warm Sunlit Amber

            // Diagonal sweeping ribbon 1 (Royal Cobalt -> Electric Sapphire)
            float diag1 = q.x * 0.85 + q.y * 0.75 + 0.18 * sin(t * 0.65);
            float ribbon1 = exp(-pow(sin(diag1 * 3.6 - t * 0.55), 2.0) * 8.5);
            float core1   = exp(-pow(sin(diag1 * 3.6 - t * 0.55), 2.0) * 28.0);

            // Diagonal sweeping ribbon 2 (Vibrant Tangerine -> Warm Gold, counter-flowing)
            float diag2 = q.x * 0.78 - q.y * 0.68 + 0.20 * cos(t * 0.52);
            float ribbon2 = exp(-pow(sin(diag2 * 3.1 + t * 0.48 + 1.1), 2.0) * 9.5);
            float core2   = exp(-pow(sin(diag2 * 3.1 + t * 0.48 + 1.1), 2.0) * 30.0);

            // Large soft studio color pools for rich depth
            vec2 o1 = vec2(0.18 + 0.16 * sin(t * 0.45), 0.72 + 0.14 * cos(t * 0.38));
            vec2 o2 = vec2(0.84 + 0.14 * cos(t * 0.40), 0.28 + 0.16 * sin(t * 0.48));
            float pool1 = exp(-dot(p - o1, p - o1) * 4.2) * 0.48;
            float pool2 = exp(-dot(p - o2, p - o2) * 4.4) * 0.46;

            vec3 col = bg;
            col = mix(col, mix(cobalt, sapphire, 0.45), clamp(pool1 + ribbon1 * 0.52, 0.0, 0.82));
            col = mix(col, mix(orange, gold, 0.35),     clamp(pool2 + ribbon2 * 0.56, 0.0, 0.82));

            // Luminous caustic core highlights where ribbons peak
            col = mix(col, sapphire, core1 * 0.35);
            col = mix(col, gold,     core2 * 0.38);

            // Cursor-tracking prism spotlight behind the glass ribs
            vec2 mDelta = (p - m) * vec2(aspect, 1.0);
            float mDist = length(mDelta);
            float spot  = exp(-mDist * mDist * 5.2) * hover;
            vec3 spotCol = mix(orange, sapphire, 0.5 + 0.5 * sin(t * 1.4 + p.x * 3.0));
            col = mix(col, spotCol, clamp(spot * 0.58, 0.0, 0.68));

            return col;
        }

        void main() {
            vec2 uv = v_uv;
            float aspect = u_res.x / max(u_res.y, 1.0);

            // Cursor proximity in aspect-corrected space
            vec2 cursorDelta = (uv - u_mouse) * vec2(aspect, 1.0);
            float cursorDist = length(cursorDelta);
            float cursorInf  = exp(-cursorDist * cursorDist * 4.0) * u_hover;

            // Expanding click shockwave ring
            float rippleInf = 0.0;
            vec2 ripplePush = vec2(0.0);
            if (u_rippleAge > 0.0 && u_rippleAge < 1.6) {
                vec2 rDelta = (uv - u_ripplePos) * vec2(aspect, 1.0);
                float rDist = length(rDelta);
                float ringR = u_rippleAge * 0.95;
                float ring  = exp(-pow((rDist - ringR) * 14.0, 2.0)) * (1.0 - u_rippleAge / 1.6);
                rippleInf = ring;
                ripplePush = normalize(rDelta + 0.0001) * ring * 0.032;
            }

            // Signature architectural fluted glass bars (wider, crisper optical cylinders)
            float flutes = clamp(floor(u_res.x / 46.0), 12.0, 32.0);
            float ribCoord = uv.x * flutes;
            float ribIdx   = floor(ribCoord);
            float ribLocal = fract(ribCoord) * 2.0 - 1.0; // -1..1 across each crystal cylinder

            // True cylindrical glass lens distortion (creates iconic staircase/S-curve refraction!)
            float lensCurve = sin(ribLocal * 3.14159265);
            float lensStep  = ribLocal * (1.0 - ribLocal * ribLocal * 0.45);
            float boost = 1.0 + cursorInf * (1.8 + u_speed * 1.6) + rippleInf * 2.4;

            // Horizontal & vertical optical refraction per crystal flute
            float refractX = (lensStep * 0.038 + lensCurve * 0.018) * boost;
            float refractY = (lensCurve * 0.022 + sin(ribIdx * 0.7 + u_time * 0.6) * 0.006) * boost;
            vec2 lensPull  = cursorDelta * cursorInf * 0.055 + ripplePush;

            // Vivid chromatic prism dispersion (R, G, B split noticeably at glass ridges!)
            float disp = 0.34 + cursorInf * 0.52 + rippleInf * 0.65;
            vec2 uvR = uv + vec2(refractX * (1.0 + disp), refractY * 1.12) - lensPull * 1.18;
            vec2 uvG = uv + vec2(refractX,                refractY)        - lensPull;
            vec2 uvB = uv + vec2(refractX * (1.0 - disp), refractY * 0.88) - lensPull * 0.82;

            float t = u_time;
            float r = studioLightScene(uvR, t, u_mouse, u_hover, aspect).r;
            float g = studioLightScene(uvG, t, u_mouse, u_hover, aspect).g;
            float b = studioLightScene(uvB, t, u_mouse, u_hover, aspect).b;
            vec3 color = vec3(r, g, b);

            // Crisp 3D crystal bevel shading: razor-sharp bright specular glint + cool glass groove
            float glintLeft  = pow(max(0.0, 1.0 - abs(ribLocal + 0.62) * 5.5), 3.0);
            float glintRight = pow(max(0.0, 1.0 - abs(ribLocal - 0.58) * 4.0), 2.4);
            float groove     = smoothstep(0.78, 1.0, abs(ribLocal));

            color -= vec3(0.095, 0.085, 0.055) * groove * (1.0 + cursorInf * 0.45);
            color += vec3(0.16, 0.17, 0.19) * glintRight * (0.9 + cursorInf * 1.1 + rippleInf * 1.2);
            color += vec3(0.10, 0.12, 0.15) * glintLeft  * (0.65 + cursorInf * 0.8);

            // Subtle fine studio grain
            float grain = (hash(gl_FragCoord.xy + fract(t) * 100.0) - 0.5) * 0.015;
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

    const uRes       = gl.getUniformLocation(program, 'u_res');
    const uTime      = gl.getUniformLocation(program, 'u_time');
    const uMouse     = gl.getUniformLocation(program, 'u_mouse');
    const uHover     = gl.getUniformLocation(program, 'u_hover');
    const uSpeed     = gl.getUniformLocation(program, 'u_speed');
    const uRipplePos = gl.getUniformLocation(program, 'u_ripplePos');
    const uRippleAge = gl.getUniformLocation(program, 'u_rippleAge');

    let targetMouse = { x: 0.5, y: 0.5 };
    let currentMouse = { x: 0.5, y: 0.5 };
    let targetHover = 0.0;
    let currentHover = 0.0;
    let speed = 0.0;
    let ripplePos = { x: 0.5, y: 0.5 };
    let rippleStart = -10.0;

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
            speed = Math.min(1.0, speed + Math.hypot(nx - targetMouse.x, ny - targetMouse.y) * 7.0);
            targetMouse.x = nx;
            targetMouse.y = ny;
            targetHover = 1.0;
        } else {
            targetHover = 0.0;
        }
    }, { passive: true });

    window.addEventListener('pointerdown', (e) => {
        const rect = canvas.getBoundingClientRect();
        if (e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top && e.clientY <= rect.bottom) {
            ripplePos.x = (e.clientX - rect.left) / Math.max(rect.width, 1);
            ripplePos.y = 1.0 - (e.clientY - rect.top) / Math.max(rect.height, 1);
            rippleStart = (performance.now() - start) * 0.001;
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
        const rippleAge = rippleStart >= 0 ? (elapsed - rippleStart) : -1.0;

        currentMouse.x += (targetMouse.x - currentMouse.x) * 0.12;
        currentMouse.y += (targetMouse.y - currentMouse.y) * 0.12;
        currentHover   += (targetHover - currentHover) * 0.09;
        speed          *= 0.89;

        gl.uniform2f(uRes, canvas.width, canvas.height);
        gl.uniform1f(uTime, elapsed);
        gl.uniform2f(uMouse, currentMouse.x, currentMouse.y);
        gl.uniform1f(uHover, currentHover);
        gl.uniform1f(uSpeed, speed);
        gl.uniform2f(uRipplePos, ripplePos.x, ripplePos.y);
        gl.uniform1f(uRippleAge, rippleAge);
        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);

        if (!prefersReducedMotion) {
            requestAnimationFrame(render);
        }
    }

    requestAnimationFrame(render);
})();
