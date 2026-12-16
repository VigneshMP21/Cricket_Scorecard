/*
 * CPT League - Interactive 3D Cricket Ball Choreography & 2D Canvas Fallback
 * - Desktop (>= 992px): Realistic pitch delivery -> bounce -> bat contact ->
 *   forward cover-drive rebound with tapered crimson-gold curved motion ribbon.
 * - Mobile/Tablet (< 992px): Restrained rotating 3D crimson cricket ball poised in
 *   the upper stadium showcase beside the batsman's bat.
 * - Automatic 2D Canvas fallback if Three.js CDN or WebGL is unavailable,
 *   plus clean static ball frame when prefers-reduced-motion is active.
 */

const THREE_LOCAL = new URL('../vendor/three/three.module.min.js', import.meta.url).href;
const THREE_CDN = 'https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js';

async function loadThreeModule() {
  try {
    return await import(THREE_LOCAL);
  } catch (localErr) {
    console.warn('Local Three.js module unavailable, falling back to CDN:', localErr);
    return await import(THREE_CDN);
  }
}

function supportsWebGL() {
  try {
    const canvas = document.createElement('canvas');
    return !!(
      window.WebGLRenderingContext &&
      (canvas.getContext('webgl2') || canvas.getContext('webgl') || canvas.getContext('experimental-webgl'))
    );
  } catch {
    return false;
  }
}

function createLeatherTextures(THREE) {
  const size = 256;
  const colorCanvas = document.createElement('canvas');
  colorCanvas.width = size;
  colorCanvas.height = size;
  const cCtx = colorCanvas.getContext('2d');

  const bumpCanvas = document.createElement('canvas');
  bumpCanvas.width = size;
  bumpCanvas.height = size;
  const bCtx = bumpCanvas.getContext('2d');

  const grad = cCtx.createRadialGradient(size * 0.38, size * 0.32, 14, size * 0.5, size * 0.5, size * 0.78);
  grad.addColorStop(0, '#C42231');
  grad.addColorStop(0.55, '#8E111D');
  grad.addColorStop(1, '#52080E');
  cCtx.fillStyle = grad;
  cCtx.fillRect(0, 0, size, size);

  bCtx.fillStyle = '#808080';
  bCtx.fillRect(0, 0, size, size);

  for (let i = 0; i < 2000; i += 1) {
    const x = Math.random() * size;
    const y = Math.random() * size;
    const r = 0.55 + Math.random() * 1.3;
    cCtx.fillStyle = Math.random() > 0.48 ? 'rgba(255,220,220,0.05)' : 'rgba(20,0,0,0.09)';
    cCtx.beginPath();
    cCtx.arc(x, y, r, 0, Math.PI * 2);
    cCtx.fill();

    const gVal = 108 + Math.floor(Math.random() * 48);
    bCtx.fillStyle = `rgb(${gVal},${gVal},${gVal})`;
    bCtx.beginPath();
    bCtx.arc(x, y, r, 0, Math.PI * 2);
    bCtx.fill();
  }

  const colorTex = new THREE.CanvasTexture(colorCanvas);
  colorTex.colorSpace = THREE.SRGBColorSpace;
  const bumpTex = new THREE.CanvasTexture(bumpCanvas);
  return { colorTex, bumpTex };
}

function createDustTexture(THREE) {
  const size = 64;
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  const grad = ctx.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
  grad.addColorStop(0, 'rgba(255, 255, 255, 1)');
  grad.addColorStop(0.45, 'rgba(255, 232, 175, 0.65)');
  grad.addColorStop(1, 'rgba(255, 232, 175, 0)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, size, size);
  const tex = new THREE.CanvasTexture(canvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

function buildCricketBall(THREE) {
  const group = new THREE.Group();
  const { colorTex, bumpTex } = createLeatherTextures(THREE);

  // Fast MeshStandardMaterial avoids slow first-frame clearcoat shader compile stalls
  const sphere = new THREE.Mesh(
    new THREE.SphereGeometry(0.32, 44, 44),
    new THREE.MeshStandardMaterial({
      map: colorTex,
      bumpMap: bumpTex,
      bumpScale: 0.015,
      roughness: 0.24,
      metalness: 0.14,
    })
  );
  group.add(sphere);

  const seamBand = new THREE.Mesh(
    new THREE.TorusGeometry(0.317, 0.011, 10, 56),
    new THREE.MeshStandardMaterial({ color: 0x5c0a12, roughness: 0.6 })
  );
  group.add(seamBand);

  const stitchGeo = new THREE.CapsuleGeometry(0.0048, 0.018, 4, 8);
  const stitchMat = new THREE.MeshStandardMaterial({ color: 0xf4efe6, roughness: 0.48 });

  const stitchCount = 34;
  const tangent = new THREE.Vector3();
  const normal = new THREE.Vector3();
  const binormal = new THREE.Vector3(0, 0, 1);
  const upAxis = new THREE.Vector3(0, 1, 0);

  for (let i = 0; i < stitchCount; i += 1) {
    const theta = (i / stitchCount) * Math.PI * 2;
    normal.set(Math.cos(theta), Math.sin(theta), 0).normalize();
    tangent.crossVectors(binormal, normal).normalize();

    [-0.016, 0.016].forEach((offsetZ, rowIdx) => {
      const stitch = new THREE.Mesh(stitchGeo, stitchMat);
      const radius = 0.318;
      stitch.position.set(normal.x * radius, normal.y * radius, offsetZ);
      const q = new THREE.Quaternion().setFromUnitVectors(upAxis, tangent);
      stitch.quaternion.copy(q);
      stitch.rotateOnWorldAxis(normal, rowIdx === 0 ? 0.42 : -0.42);
      group.add(stitch);
    });
  }

  group.rotation.set(0.32, 0.55, 0.28);
  return group;
}

function buildMotionTrail(THREE, dustTex) {
  const streakCount = 48;
  const geo = new THREE.BufferGeometry();
  const positions = new Float32Array(streakCount * 3);
  for (let i = 0; i < streakCount; i += 1) {
    const u = i / streakCount;
    const spread = 0.09 * (1 - u * 0.45);
    const angle = Math.random() * Math.PI * 2;
    positions[i * 3] = Math.cos(angle) * spread;
    positions[i * 3 + 1] = Math.sin(angle) * spread;
    positions[i * 3 + 2] = -0.22 - u * 1.95;
  }
  geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  const mat = new THREE.PointsMaterial({
    color: 0xe8c468,
    map: dustTex,
    size: 0.065,
    transparent: true,
    opacity: 0,
    depthWrite: false,
  });
  return new THREE.Points(geo, mat);
}

function buildCurvedRibbon(THREE, maxPoints) {
  const vertexCount = maxPoints * 2;
  const positions = new Float32Array(vertexCount * 3);
  const colors = new Float32Array(vertexCount * 3);
  const indices = [];

  for (let i = 0; i < maxPoints - 1; i += 1) {
    const a = i * 2;
    const b = a + 1;
    const c = a + 2;
    const d = a + 3;
    indices.push(a, b, c, b, d, c);
  }

  const geo = new THREE.BufferGeometry();
  geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  geo.setAttribute('color', new THREE.BufferAttribute(colors, 3));
  geo.setIndex(indices);

  const mat = new THREE.MeshBasicMaterial({
    vertexColors: true,
    transparent: true,
    opacity: 0.8,
    side: THREE.DoubleSide,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
  });

  return new THREE.Mesh(geo, mat);
}

function updateCurvedRibbon(THREE, ribbon, points, camPos, fadeMultiplier) {
  if (points.length < 2 || fadeMultiplier <= 0.01) {
    ribbon.visible = false;
    return;
  }
  ribbon.visible = true;
  ribbon.material.opacity = 0.82 * fadeMultiplier;

  const posAttr = ribbon.geometry.getAttribute('position');
  const colAttr = ribbon.geometry.getAttribute('color');
  const maxPts = posAttr.count / 2;

  const tangent = new THREE.Vector3();
  const toCam = new THREE.Vector3();
  const side = new THREE.Vector3();

  for (let i = 0; i < maxPts; i += 1) {
    const srcIdx = Math.min(points.length - 1, Math.floor((i / (maxPts - 1)) * (points.length - 1)));
    const p = points[srcIdx];
    const pPrev = points[Math.max(0, srcIdx - 1)];
    const pNext = points[Math.min(points.length - 1, srcIdx + 1)];

    tangent.subVectors(pNext, pPrev);
    if (tangent.lengthSq() < 1e-6) tangent.set(1, 0, 0);
    tangent.normalize();
    toCam.subVectors(camPos, p).normalize();
    side.crossVectors(tangent, toCam).normalize();

    const lifeRatio = 1 - i / (maxPts - 1);
    const halfWidth = 0.092 * Math.pow(lifeRatio, 1.35);

    const v0 = i * 2;
    const v1 = v0 + 1;

    posAttr.setXYZ(v0, p.x + side.x * halfWidth, p.y + side.y * halfWidth, p.z + side.z * halfWidth);
    posAttr.setXYZ(v1, p.x - side.x * halfWidth, p.y - side.y * halfWidth, p.z - side.z * halfWidth);

    const glow = Math.pow(lifeRatio, 1.65);
    const r = (0.95 * lifeRatio + 0.8 * (1 - lifeRatio)) * glow;
    const g = (0.76 * lifeRatio + 0.16 * (1 - lifeRatio)) * glow;
    const b = (0.28 * lifeRatio + 0.18 * (1 - lifeRatio)) * glow;

    colAttr.setXYZ(v0, r, g, b);
    colAttr.setXYZ(v1, r, g, b);
  }

  posAttr.needsUpdate = true;
  colAttr.needsUpdate = true;
}

function buildImpactBurst(THREE, count, dustTex) {
  const geo = new THREE.BufferGeometry();
  const positions = new Float32Array(count * 3);
  const velocities = [];
  for (let i = 0; i < count; i += 1) {
    positions[i * 3] = 0;
    positions[i * 3 + 1] = 0;
    positions[i * 3 + 2] = 0;
    const angle = Math.random() * Math.PI * 2;
    const speed = 0.8 + Math.random() * 2.1;
    velocities.push(
      Math.cos(angle) * speed - 0.5,
      Math.sin(angle) * speed * 0.75 + 0.3,
      (Math.random() - 0.15) * speed
    );
  }
  geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  const mat = new THREE.PointsMaterial({
    color: 0xf6d365,
    map: dustTex,
    size: 0.11,
    transparent: true,
    opacity: 0,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
  });
  const pts = new THREE.Points(geo, mat);
  pts.userData.velocities = velocities;
  return pts;
}

function buildDustParticles(THREE, count, dustTex) {
  const geo = new THREE.BufferGeometry();
  const positions = new Float32Array(count * 3);
  for (let i = 0; i < count; i += 1) {
    positions[i * 3] = (Math.random() - 0.5) * 14;
    positions[i * 3 + 1] = (Math.random() - 0.5) * 6.5;
    positions[i * 3 + 2] = (Math.random() - 0.5) * 7;
  }
  geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  const mat = new THREE.PointsMaterial({
    color: 0xe8c468,
    map: dustTex,
    size: 0.068,
    transparent: true,
    opacity: 0.28,
    depthWrite: false,
  });
  return new THREE.Points(geo, mat);
}

function smoothstep(edge0, edge1, x) {
  const t = Math.max(0, Math.min(1, (x - edge0) / (edge1 - edge0)));
  return t * t * (3 - 2 * t);
}

/**
 * Self-contained 2D Canvas Fallback: draws crisp lit leather ball + curved trail + bat sparks
 * if WebGL or Three.js CDN fails (or static composition when reduced-motion is active).
 */
function initHero2DFallback(reducedMotion) {
  const hero = document.getElementById('hero');
  const canvas = document.getElementById('hero3dCanvas');
  const athleteLayer = hero ? hero.querySelector('.cpt-hero-athlete-layer') : null;
  if (!hero || !canvas) return null;

  const ctx = canvas.getContext('2d');
  if (!ctx) return null;

  function resize() {
    const r = hero.getBoundingClientRect();
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.round(r.width * dpr));
    canvas.height = Math.max(1, Math.round(r.height * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  resize();
  const ro = new ResizeObserver(resize);
  ro.observe(hero);

  let visible = true;
  const io = new IntersectionObserver((entries) => {
    visible = entries[0]?.isIntersecting ?? true;
  }, { threshold: 0.05 });
  io.observe(hero);

  const CYCLE = 3.8;
  let animTime = reducedMotion ? 1.75 : 0;
  let lastTs = performance.now();
  let strikeCycle = -1;
  let raf = null;

  function drawBall(x, y, radius, spinAngle) {
    ctx.save();
    ctx.translate(x, y);

    const grad = ctx.createRadialGradient(-radius * 0.3, -radius * 0.3, radius * 0.12, 0, 0, radius);
    grad.addColorStop(0, '#E13444');
    grad.addColorStop(0.55, '#9A121F');
    grad.addColorStop(1, '#3D050A');

    ctx.beginPath();
    ctx.arc(0, 0, radius, 0, Math.PI * 2);
    ctx.fillStyle = grad;
    ctx.fill();

    ctx.clip();
    ctx.rotate(spinAngle);
    ctx.strokeStyle = 'rgba(244, 239, 230, 0.9)';
    ctx.lineWidth = Math.max(1.4, radius * 0.08);
    ctx.setLineDash([radius * 0.14, radius * 0.11]);
    ctx.beginPath();
    ctx.ellipse(0, 0, radius * 0.28, radius * 1.02, 0, 0, Math.PI * 2);
    ctx.stroke();
    ctx.restore();
  }

  function frame(now) {
    const dt = Math.min(0.05, Math.max(0, (now - lastTs) / 1000));
    lastTs = now;

    if (!reducedMotion) {
      raf = requestAnimationFrame(frame);
      if (!visible || document.hidden) return;
      animTime += dt;
    }

    const r = hero.getBoundingClientRect();
    const w = r.width;
    const h = r.height;
    ctx.clearRect(0, 0, w, h);

    const isDesktop = w >= 992;
    const cyc = Math.floor(animTime / CYCLE);
    const ct = animTime - cyc * CYCLE;

    const p0 = isDesktop ? { x: w * 0.49, y: h * 0.59, s: 9 } : { x: w * 0.56, y: 295, s: 8 };
    const p1 = isDesktop ? { x: w * 0.58, y: h * 0.69, s: 15 } : { x: w * 0.47, y: 280, s: 13 };
    const p2 = isDesktop ? { x: w * 0.69, y: h * 0.56, s: 21 } : { x: w * 0.39, y: 245, s: 17 };
    const p3 = isDesktop ? { x: w * 0.57, y: h * 0.66, s: 25 } : { x: w * 0.31, y: 215, s: 19 };
    const p4 = isDesktop ? { x: w * 0.47, y: h * 0.61, s: 28 } : { x: w * 0.25, y: 195, s: 20 };

    let bx = p2.x;
    let by = p2.y;
    let br = 22;
    let alpha = 1;

    if (ct < 0.72) {
      const u = ct / 0.72;
      bx = p0.x + (p1.x - p0.x) * u;
      by = p0.y + (p1.y - p0.y) * u - Math.sin(u * Math.PI) * 26;
      br = p0.s + (p1.s - p0.s) * u;
    } else if (ct < 1.2) {
      const u = (ct - 0.72) / 0.48;
      bx = p1.x + (p2.x - p1.x) * u;
      by = p1.y + (p2.y - p1.y) * u - Math.sin(u * Math.PI) * 10;
      br = p1.s + (p2.s - p1.s) * u;
    } else if (ct < 3.1) {
      if (strikeCycle !== cyc && athleteLayer && !reducedMotion) {
        strikeCycle = cyc;
        athleteLayer.classList.remove('is-strike');
        void athleteLayer.offsetWidth;
        athleteLayer.classList.add('is-strike');
      }
      const u = Math.min(1, (ct - 1.2) / 1.55);
      const inv = 1 - u;
      bx = inv * inv * p2.x + 2 * inv * u * p3.x + u * u * p4.x;
      by = inv * inv * p2.y + 2 * inv * u * p3.y + u * u * p4.y;
      br = p2.s + (p4.s - p2.s) * u;
      alpha = 1 - smoothstep(2.65, 3.1, ct);

      // Draw curved gold-to-crimson trail back toward bat contact
      ctx.save();
      const grad = ctx.createLinearGradient(p2.x, p2.y, bx, by);
      grad.addColorStop(0, 'rgba(212, 168, 67, 0.08)');
      grad.addColorStop(1, `rgba(232, 196, 104, ${(0.75 * alpha).toFixed(2)})`);
      ctx.strokeStyle = grad;
      ctx.lineWidth = 6;
      ctx.lineCap = 'round';
      ctx.beginPath();
      ctx.moveTo(p2.x, p2.y);
      ctx.quadraticCurveTo(p3.x, p3.y, bx, by);
      ctx.stroke();
      ctx.restore();
    } else {
      alpha = 0;
    }

    if (alpha > 0.02) {
      ctx.save();
      ctx.globalAlpha = alpha;
      drawBall(bx, by, br, ct * 6);
      ctx.restore();
    }
  }

  hero.classList.add('has-webgl');
  hero.dataset.hero3dEngine = reducedMotion ? 'reduced-static-2d' : 'canvas2d';
  frame(performance.now());

  window.addEventListener('pagehide', () => {
    if (raf) cancelAnimationFrame(raf);
    ro.disconnect();
    io.disconnect();
  });

  return { setScrollProgress() {} };
}

async function initHeroScene(THREE) {
  const hero = document.getElementById('hero');
  const canvas = document.getElementById('hero3dCanvas');
  const athleteLayer = hero ? hero.querySelector('.cpt-hero-athlete-layer') : null;
  if (!hero || !canvas) return null;

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({
      canvas,
      antialias: true,
      alpha: true,
      powerPreference: 'default',
    });
  } catch {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: false, alpha: true });
  }

  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, window.innerWidth < 992 ? 1.35 : 2));
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.15;

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 60);
  camera.position.set(0, 0.25, 7.2);
  camera.lookAt(0, 0.15, 0);

  scene.add(new THREE.AmbientLight(0xcbd5e1, 0.9));

  const keyLight = new THREE.DirectionalLight(0xfff7e2, 2.4);
  keyLight.position.set(4, 6, 5.5);
  scene.add(keyLight);

  const goldRim = new THREE.PointLight(0xd4a843, 24, 18);
  goldRim.position.set(-2.5, 2.4, 3.2);
  scene.add(goldRim);

  const greenBounce = new THREE.PointLight(0x087f5b, 14, 16);
  greenBounce.position.set(1.8, -2.6, 2.5);
  scene.add(greenBounce);

  const impactFlash = new THREE.PointLight(0xf6d365, 0, 8);
  scene.add(impactFlash);

  const dustTex = createDustTexture(THREE);
  const ball = buildCricketBall(THREE);
  const motionTrail = buildMotionTrail(THREE, dustTex);
  const ribbonPointsCount = 16;
  const ribbon = buildCurvedRibbon(THREE, ribbonPointsCount);
  const impactBurst = buildImpactBurst(THREE, window.innerWidth < 992 ? 12 : 24, dustTex);
  const particles = buildDustParticles(THREE, window.innerWidth < 992 ? 28 : 76, dustTex);

  scene.add(ball);
  scene.add(motionTrail);
  scene.add(ribbon);
  scene.add(impactBurst);
  scene.add(particles);

  function resize() {
    const rect = hero.getBoundingClientRect();
    const w = Math.max(1, rect.width);
    const h = Math.max(1, rect.height);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    renderer.setSize(w, h, false);
  }
  resize();
  const ro = new ResizeObserver(resize);
  ro.observe(hero);

  function ndcToWorldAtZ(ndcX, ndcY, z) {
    const dist = Math.max(0.5, camera.position.z - z);
    const halfH = Math.tan(THREE.MathUtils.degToRad(camera.fov * 0.5)) * dist;
    const halfW = halfH * camera.aspect;
    return new THREE.Vector3(ndcX * halfW, 0.15 + ndcY * halfH, z);
  }

  const pointer = { x: 0, y: 0 };
  const scrollState = { progress: 0 };
  let isHeroVisible = true;
  let rafId = null;

  if (window.matchMedia('(hover: hover)').matches) {
    hero.addEventListener('pointermove', (e) => {
      const rect = hero.getBoundingClientRect();
      pointer.x = ((e.clientX - rect.left) / rect.width - 0.5) * 2;
      pointer.y = ((e.clientY - rect.top) / rect.height - 0.5) * 2;
    });
    hero.addEventListener('pointerleave', () => {
      pointer.x = 0;
      pointer.y = 0;
    });
  }

  const io = new IntersectionObserver(
    (entries) => {
      isHeroVisible = entries[0]?.isIntersecting ?? true;
    },
    { threshold: 0.05 }
  );
  io.observe(hero);

  const CYCLE_SECONDS = 3.8;
  let animTime = 0;
  let lastPerf = performance.now();
  let lastCycleIndex = -1;
  let strikeFiredInCycle = false;
  const trailHistory = [];

  function renderFrame(now) {
    rafId = requestAnimationFrame(renderFrame);
    const dt = Math.min(0.05, Math.max(0.001, (now - lastPerf) / 1000));
    lastPerf = now;

    if (!isHeroVisible || document.hidden) return;
    animTime += dt;

    const sp = scrollState.progress;
    const isNarrowMobile = window.innerWidth <= 640;

    if (isNarrowMobile) {
      // Mobile view (<= 640px): Restore exact starting ddd4b64 shot-drive & calm resting animation
      ribbon.visible = false;
      const dist = camera.position.z;
      const frustumHalfH = Math.tan(THREE.MathUtils.degToRad(camera.fov * 0.5)) * dist;
      const frustumHalfW = frustumHalfH * camera.aspect;

      const strikeX = frustumHalfW * 0.14;
      const strikeY = frustumHalfH * 0.24;
      const restX = -frustumHalfW * 0.38;
      const restY = frustumHalfH * 0.48;
      const restZ = 1.65;
      // Scale factor preserves identical apparent sphere radius (0.46/0.32 * 0.36 = 0.5175)
      const targetRestScale = 0.5175;

      let ballX = restX;
      let ballY = restY;
      let ballZ = restZ;
      let ballScale = targetRestScale;
      let trailAlpha = 0;
      let burstProgress = 0;

      if (animTime < 1.15) {
        ballScale = smoothstep(0.9, 1.15, animTime) * (targetRestScale * 0.55);
        ballX = strikeX - 0.95;
        ballY = strikeY - 0.42;
        ballZ = -2.2;
      } else if (animTime < 1.6) {
        const p = smoothstep(1.15, 1.6, animTime);
        ballX = THREE.MathUtils.lerp(strikeX - 0.95, strikeX, p);
        ballY = THREE.MathUtils.lerp(strikeY - 0.42, strikeY, p);
        ballZ = THREE.MathUtils.lerp(-2.2, 0.3, p);
        ballScale = THREE.MathUtils.lerp(targetRestScale * 0.55, targetRestScale * 0.84, p);
        ball.rotation.y += dt * 7.5;
        ball.rotation.z += dt * 3.5;
      } else if (animTime < 2.8) {
        const p = smoothstep(1.6, 2.8, animTime);
        const arcLift = Math.sin(p * Math.PI) * 0.28;
        ballX = THREE.MathUtils.lerp(strikeX, restX, p);
        ballY = THREE.MathUtils.lerp(strikeY, restY, p) + arcLift;
        ballZ = THREE.MathUtils.lerp(0.3, restZ, p);
        ballScale = THREE.MathUtils.lerp(targetRestScale * 0.84, targetRestScale, p);

        const spinDecay = 1 - p * 0.86;
        ball.rotation.y += dt * (11.5 * spinDecay);
        ball.rotation.x += dt * (4.2 * spinDecay);
        trailAlpha = Math.sin(p * Math.PI) * (1 - p * 0.45);
        burstProgress = smoothstep(1.6, 2.25, animTime);
      } else {
        ball.rotation.y += dt * 0.58;
        ball.rotation.x += dt * 0.16;
        const hoverFloat = Math.sin((animTime - 2.8) * 1.45) * 0.075;
        ballX = restX - sp * (frustumHalfW * 0.14);
        ballY = restY + hoverFloat - sp * 1.45;
        ballZ = restZ + sp * 1.05;
      }

      ball.position.set(ballX, ballY, ballZ);
      ball.scale.setScalar(Math.max(0.001, ballScale));

      motionTrail.position.copy(ball.position);
      motionTrail.visible = trailAlpha > 0.02;
      if (motionTrail.visible) {
        motionTrail.lookAt(strikeX, strikeY, 0.3);
        motionTrail.material.opacity = 0.55 * trailAlpha;
      }

      if (animTime >= 1.56 && animTime < 2.25) {
        const flashEnvelope = Math.sin(smoothstep(1.56, 2.05, animTime) * Math.PI);
        impactFlash.position.set(strikeX, strikeY, 0.5);
        impactFlash.intensity = flashEnvelope * 36;

        impactBurst.position.set(strikeX, strikeY, 0.35);
        impactBurst.visible = true;
        impactBurst.material.opacity = (1 - burstProgress) * 0.85;
        const posAttr = impactBurst.geometry.getAttribute('position');
        const vels = impactBurst.userData.velocities;
        const elapsedBurst = Math.max(0, animTime - 1.6);
        for (let i = 0; i < posAttr.count; i += 1) {
          posAttr.setXYZ(
            i,
            vels[i * 3] * elapsedBurst * 0.85,
            vels[i * 3 + 1] * elapsedBurst * 0.85,
            vels[i * 3 + 2] * elapsedBurst * 0.85
          );
        }
        posAttr.needsUpdate = true;
      } else {
        impactFlash.intensity = 0;
        impactBurst.visible = false;
      }

      particles.rotation.y = animTime * 0.02;
      const entrancePush = smoothstep(0.3, 1.3, animTime) * 0.32;
      camera.position.z += (7.45 - entrancePush - sp * 1.35 - camera.position.z) * 0.07;
      camera.position.y += (0.25 - sp * 0.42 - camera.position.y) * 0.07;
      camera.lookAt(0, 0.15 - sp * 0.25, 0);

      renderer.render(scene, camera);
      return;
    }

    motionTrail.visible = false;

    // Desktop & Tablet (>= 641px): Pitch delivery -> Turf bounce -> Bat strike -> Drive trail
    const cycleIdx = Math.floor(animTime / CYCLE_SECONDS);
    const ct = animTime - cycleIdx * CYCLE_SECONDS;
    if (cycleIdx !== lastCycleIndex) {
      lastCycleIndex = cycleIdx;
      strikeFiredInCycle = false;
      trailHistory.length = 0;
    }

    let pStart;
    let pBounce;
    let pStrike;
    let pMidDrive;
    let pExit;
    let startScale = 0.32;
    let strikeScale = 0.74;
    let exitScale = 1.02;

    if (window.innerWidth < 992) {
      // Tablet split view: batsman is on the right side
      pStart = ndcToWorldAtZ(0.05, -0.15, -4.0);
      pBounce = ndcToWorldAtZ(0.24, -0.34, -1.4);
      pStrike = ndcToWorldAtZ(0.42, -0.14, 0.45);
      pMidDrive = ndcToWorldAtZ(0.22, -0.30, 1.9);
      pExit = ndcToWorldAtZ(0.04, -0.20, 3.6);
      startScale = 0.28;
      strikeScale = 0.58;
      exitScale = 0.78;
    } else {
      // Desktop (>= 992px): full-bleed center pitch -> bat sweet spot -> foreground pitch drive
      pStart = ndcToWorldAtZ(-0.02, -0.18, -4.4);
      pBounce = ndcToWorldAtZ(0.16, -0.37, -1.6);
      pStrike = ndcToWorldAtZ(0.38, -0.16, 0.45);
      pMidDrive = ndcToWorldAtZ(0.15, -0.33, 2.05);
      pExit = ndcToWorldAtZ(-0.06, -0.22, 4.15);
    }

    const ballPos = new THREE.Vector3();
    let ballScale = 0.001;
    let trailAlpha = 0;

    if (ct < 1.2) {
      // Smooth continuous pitch-and-rise Bezier arc from bowler stumps -> pitch bounce -> bat sweet spot
      const u = smoothstep(0.04, 1.2, ct);
      const inv = 1 - u;
      ballPos.set(
        inv * inv * pStart.x + 2 * inv * u * pBounce.x + u * u * pStrike.x,
        inv * inv * pStart.y + 2 * inv * u * pBounce.y + u * u * pStrike.y,
        inv * inv * pStart.z + 2 * inv * u * pBounce.z + u * u * pStrike.z
      );
      ballScale = THREE.MathUtils.lerp(startScale, strikeScale, u);
      ball.rotation.x += dt * 12;
      ball.rotation.y += dt * 4;
      trailAlpha = smoothstep(0.04, 0.22, ct) * 0.85;
    } else if (ct < 3.15) {
      if (!strikeFiredInCycle && athleteLayer) {
        strikeFiredInCycle = true;
        athleteLayer.classList.remove('is-strike');
        void athleteLayer.offsetWidth;
        athleteLayer.classList.add('is-strike');
      }

      const driveU = Math.min(1, (ct - 1.2) / 1.55);
      const inv = 1 - driveU;
      ballPos.set(
        inv * inv * pStrike.x + 2 * inv * driveU * pMidDrive.x + driveU * driveU * pExit.x,
        inv * inv * pStrike.y + 2 * inv * driveU * pMidDrive.y + driveU * driveU * pExit.y,
        inv * inv * pStrike.z + 2 * inv * driveU * pMidDrive.z + driveU * driveU * pExit.z
      );

      const fadeOut = 1 - smoothstep(2.65, 3.15, ct);
      ballScale = THREE.MathUtils.lerp(strikeScale, exitScale, Math.min(1, driveU * 1.1)) * Math.max(0.001, fadeOut);
      ball.rotation.y -= dt * 14;
      ball.rotation.x -= dt * 6.5;
      trailAlpha = fadeOut * 0.95;
    } else {
      ballScale = 0.001;
      trailAlpha = 0;
      if (trailHistory.length > 0 && ct > 3.3) {
        trailHistory.length = 0;
      }
    }

    if (ct >= 0.04 && ct <= 2.95 && sp < 0.35) {
      if (trailHistory.length === 0 || trailHistory[0].distanceToSquared(ballPos) > 0.008) {
        trailHistory.unshift(ballPos.clone());
        if (trailHistory.length > ribbonPointsCount) trailHistory.pop();
      }
    }

    ball.position.copy(ballPos);
    ball.scale.setScalar(ballScale * (1 - sp));
    updateCurvedRibbon(THREE, ribbon, trailHistory, camera.position, trailAlpha * (1 - sp));

    if (ct >= 1.18 && ct <= 1.75) {
      const flashP = (ct - 1.18) / (1.75 - 1.18);
      impactFlash.position.copy(pStrike).add(new THREE.Vector3(0, 0, 0.35));
      impactFlash.intensity = Math.sin(flashP * Math.PI) * 42;

      impactBurst.position.copy(pStrike);
      impactBurst.visible = true;
      impactBurst.material.opacity = (1 - flashP) * 0.92;
      const posAttr = impactBurst.geometry.getAttribute('position');
      const vels = impactBurst.userData.velocities;
      const elapsed = ct - 1.18;
      for (let i = 0; i < posAttr.count; i += 1) {
        posAttr.setXYZ(i, vels[i * 3] * elapsed * 0.95, vels[i * 3 + 1] * elapsed * 0.95, vels[i * 3 + 2] * elapsed * 0.95);
      }
      posAttr.needsUpdate = true;
    } else {
      impactFlash.intensity = 0;
      impactBurst.visible = false;
    }

    particles.rotation.y = animTime * 0.022;
    particles.position.x = pointer.x * -0.18;

    const targetCamX = pointer.x * 0.24;
    const targetCamY = 0.25 - pointer.y * 0.16 - sp * 0.42;
    const targetCamZ = 7.2 - sp * 1.25;
    camera.position.x += (targetCamX - camera.position.x) * 0.07;
    camera.position.y += (targetCamY - camera.position.y) * 0.07;
    camera.position.z += (targetCamZ - camera.position.z) * 0.07;
    camera.lookAt(0, 0.15 - sp * 0.22, 0);

    renderer.render(scene, camera);
  }

  hero.classList.add('has-webgl');
  hero.dataset.hero3dEngine = 'webgl';
  rafId = requestAnimationFrame(renderFrame);

  window.addEventListener('pagehide', () => {
    if (rafId) cancelAnimationFrame(rafId);
    ro.disconnect();
    io.disconnect();
    renderer.dispose();
  });

  return {
    ball,
    camera,
    setScrollProgress(p) {
      scrollState.progress = Math.max(0, Math.min(1, p));
    },
  };
}

function createTrophyStudioEnvironment(THREE, renderer) {
  try {
    const pmrem = new THREE.PMREMGenerator(renderer);
    const envScene = new THREE.Scene();
    envScene.background = new THREE.Color(0x0b1628);

    const lightPanels = [
      { color: 0xfff3d1, pos: [0, 5, 2], scale: [8, 2.5, 1] },
      { color: 0xf4c553, pos: [4, 2, 3], scale: [2.5, 6, 1] },
      { color: 0xdbeafe, pos: [-4.5, 2.5, 2.5], scale: [2.5, 6, 1] },
      { color: 0x087f5b, pos: [0, -4, 2], scale: [7, 2.5, 1] },
    ];

    const panelGeo = new THREE.PlaneGeometry(1, 1);
    lightPanels.forEach((p) => {
      const mat = new THREE.MeshBasicMaterial({ color: p.color, side: THREE.DoubleSide });
      const mesh = new THREE.Mesh(panelGeo, mat);
      mesh.position.set(p.pos[0], p.pos[1], p.pos[2]);
      mesh.scale.set(p.scale[0], p.scale[1], p.scale[2]);
      mesh.lookAt(0, 0, 0);
      envScene.add(mesh);
    });

    const rt = pmrem.fromScene(envScene, 0.04);
    panelGeo.dispose();
    pmrem.dispose();
    return rt.texture;
  } catch {
    return null;
  }
}

function initTrophy2DFallback(reducedMotion = false) {
  const canvas = document.getElementById('trophy3dCanvas');
  if (!canvas) return null;
  const parent = canvas.parentElement;
  if (!parent) return null;
  const ctx = canvas.getContext('2d');
  if (!ctx) return null;

  let visible = true;
  let raf = null;
  const startTs = performance.now();

  function resize() {
    const r = parent.getBoundingClientRect();
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.floor(r.width * dpr));
    canvas.height = Math.max(1, Math.floor(r.height * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  resize();
  const ro = new ResizeObserver(() => {
    resize();
    draw(performance.now());
  });
  ro.observe(parent);

  const io = new IntersectionObserver(
    (entries) => {
      visible = entries[0]?.isIntersecting ?? true;
    },
    { threshold: 0 }
  );
  io.observe(parent);

  function draw(now) {
    const r = parent.getBoundingClientRect();
    const w = Math.max(1, r.width);
    const h = Math.max(1, r.height);
    ctx.clearRect(0, 0, w, h);

    const t = reducedMotion ? 0 : (now - startTs) / 1000;
    const bob = reducedMotion ? 0 : Math.sin(t * 1.8) * 4;
    const scale = Math.min(w / 240, (h - 46) / 265, 1.18);
    const cx = w * 0.5;
    const cy = h * 0.45 + bob;

    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(scale, scale);

    // Warm championship aura behind cup
    const aura = ctx.createRadialGradient(0, -16, 12, 0, -16, 118);
    aura.addColorStop(0, 'rgba(244, 197, 83, 0.34)');
    aura.addColorStop(0.55, 'rgba(212, 168, 67, 0.10)');
    aura.addColorStop(1, 'rgba(212, 168, 67, 0)');
    ctx.fillStyle = aura;
    ctx.beginPath();
    ctx.arc(0, -16, 118, 0, Math.PI * 2);
    ctx.fill();

    // Soft shadow under base
    ctx.fillStyle = 'rgba(0, 0, 0, 0.48)';
    ctx.beginPath();
    ctx.ellipse(0, 102, 56, 11, 0, 0, Math.PI * 2);
    ctx.fill();

    const goldGrad = ctx.createLinearGradient(-56, -90, 58, 60);
    goldGrad.addColorStop(0, '#FFF1BA');
    goldGrad.addColorStop(0.28, '#E6B84D');
    goldGrad.addColorStop(0.55, '#F9DC85');
    goldGrad.addColorStop(0.8, '#B88322');
    goldGrad.addColorStop(1, '#78510B');

    // Left & right handles
    ctx.strokeStyle = goldGrad;
    ctx.lineWidth = 7.5;
    ctx.lineCap = 'round';
    [-1, 1].forEach((dir) => {
      ctx.beginPath();
      ctx.moveTo(dir * 42, -58);
      ctx.bezierCurveTo(dir * 78, -56, dir * 74, -8, dir * 28, -4);
      ctx.stroke();
    });

    // Main chalice bowl
    ctx.fillStyle = goldGrad;
    ctx.beginPath();
    ctx.moveTo(-48, -68);
    ctx.lineTo(48, -68);
    ctx.bezierCurveTo(45, -18, 22, 8, 13, 18);
    ctx.lineTo(13, 46);
    ctx.bezierCurveTo(18, 56, 36, 62, 42, 70);
    ctx.lineTo(-42, 70);
    ctx.bezierCurveTo(-36, 62, -18, 56, -13, 46);
    ctx.lineTo(-13, 18);
    ctx.bezierCurveTo(-22, 8, -45, -18, -48, -68);
    ctx.closePath();
    ctx.fill();

    // Inner bowl rim highlight
    ctx.fillStyle = '#6D4808';
    ctx.beginPath();
    ctx.ellipse(0, -68, 48, 9, 0, 0, Math.PI * 2);
    ctx.fill();
    ctx.strokeStyle = '#FFF0B3';
    ctx.lineWidth = 2.5;
    ctx.stroke();

    // Crown cricket ball finial
    const finialGrad = ctx.createRadialGradient(-4, -93, 2, 0, -90, 12);
    finialGrad.addColorStop(0, '#FFF6CC');
    finialGrad.addColorStop(0.5, '#E6B84D');
    finialGrad.addColorStop(1, '#8A5E10');
    ctx.fillStyle = finialGrad;
    ctx.beginPath();
    ctx.arc(0, -90, 11, 0, Math.PI * 2);
    ctx.fill();

    // Specular sheen stripe on cup
    ctx.fillStyle = 'rgba(255, 250, 224, 0.34)';
    ctx.beginPath();
    ctx.moveTo(-26, -62);
    ctx.lineTo(-14, -62);
    ctx.bezierCurveTo(-12, -20, -4, 6, -3, 16);
    ctx.lineTo(-9, 16);
    ctx.bezierCurveTo(-14, 4, -23, -20, -26, -62);
    ctx.closePath();
    ctx.fill();

    // Navy & gold championship pedestal
    const baseGrad = ctx.createLinearGradient(-46, 70, 46, 98);
    baseGrad.addColorStop(0, '#1B2D48');
    baseGrad.addColorStop(0.5, '#0F1C31');
    baseGrad.addColorStop(1, '#060C18');
    ctx.fillStyle = baseGrad;
    ctx.beginPath();
    ctx.moveTo(-42, 70);
    ctx.lineTo(42, 70);
    ctx.lineTo(50, 96);
    ctx.lineTo(-50, 96);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = 'rgba(212, 168, 67, 0.7)';
    ctx.lineWidth = 1.6;
    ctx.stroke();

    // Engraved gold plaque on pedestal
    ctx.fillStyle = '#D4A843';
    ctx.fillRect(-26, 77, 52, 11);

    ctx.restore();
  }

  function tick(now) {
    raf = requestAnimationFrame(tick);
    if (!visible || document.hidden) return;
    draw(now);
  }

  draw(performance.now());
  if (!reducedMotion) {
    tick(performance.now());
  }

  window.addEventListener('pagehide', () => {
    if (raf) cancelAnimationFrame(raf);
    ro.disconnect();
    io.disconnect();
  });

  return { redraw: draw };
}

async function initTrophyScene(THREE) {
  const canvas = document.getElementById('trophy3dCanvas');
  if (!canvas) return null;

  const parent = canvas.parentElement;
  if (!parent) return null;

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
  } catch {
    return initTrophy2DFallback(false);
  }

  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.25;

  const scene = new THREE.Scene();
  const envTex = createTrophyStudioEnvironment(THREE, renderer);
  if (envTex) {
    scene.environment = envTex;
  }

  const camera = new THREE.PerspectiveCamera(36, 1, 0.1, 30);
  camera.position.set(0, 1.38, 4.4);
  camera.lookAt(0, 0.92, 0);

  scene.add(new THREE.AmbientLight(0xfff6dd, 1.15));
  const topSpot = new THREE.DirectionalLight(0xfff4d4, 3.2);
  topSpot.position.set(2.5, 4.8, 3.5);
  scene.add(topSpot);
  const rimLight = new THREE.DirectionalLight(0xfde68a, 2.1);
  rimLight.position.set(-3, 2.4, -2.5);
  scene.add(rimLight);
  const greenFill = new THREE.PointLight(0x087f5b, 10, 12);
  greenFill.position.set(-2.2, 1.1, 2.2);
  scene.add(greenFill);

  const goldMat = new THREE.MeshPhysicalMaterial({
    color: 0xe6b84d,
    metalness: envTex ? 0.84 : 0.45,
    roughness: 0.2,
    clearcoat: 0.4,
    emissive: new THREE.Color(0x3a2505),
    emissiveIntensity: 0.28,
  });
  const baseMat = new THREE.MeshStandardMaterial({
    color: 0x10203a,
    roughness: 0.35,
    metalness: 0.45,
  });

  const trophy = new THREE.Group();
  const pts = [
    new THREE.Vector2(0.01, 0),
    new THREE.Vector2(0.48, 0),
    new THREE.Vector2(0.46, 0.25),
    new THREE.Vector2(0.18, 0.36),
    new THREE.Vector2(0.14, 0.72),
    new THREE.Vector2(0.42, 1.08),
    new THREE.Vector2(0.56, 1.62),
    new THREE.Vector2(0.51, 1.66),
    new THREE.Vector2(0.36, 1.12),
    new THREE.Vector2(0.01, 0.95),
  ];
  const cup = new THREE.Mesh(new THREE.LatheGeometry(pts, 40), goldMat);
  trophy.add(cup);

  const pedestal = new THREE.Mesh(new THREE.CylinderGeometry(0.52, 0.58, 0.28, 32), baseMat);
  pedestal.position.y = -0.14;
  trophy.add(pedestal);

  const collar = new THREE.Mesh(new THREE.TorusGeometry(0.52, 0.028, 12, 40), goldMat);
  collar.rotation.x = Math.PI * 0.5;
  collar.position.y = 0.0;
  trophy.add(collar);

  [-1, 1].forEach((dir) => {
    const curve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(dir * 0.44, 1.52, 0),
      new THREE.Vector3(dir * 0.76, 1.44, 0),
      new THREE.Vector3(dir * 0.68, 1.05, 0),
      new THREE.Vector3(dir * 0.26, 0.92, 0),
    ]);
    const handle = new THREE.Mesh(new THREE.TubeGeometry(curve, 20, 0.04, 10, false), goldMat);
    trophy.add(handle);
  });

  const finialBall = new THREE.Mesh(new THREE.SphereGeometry(0.14, 24, 24), goldMat);
  finialBall.position.y = 1.78;
  trophy.add(finialBall);

  trophy.position.y = 0.16;
  scene.add(trophy);

  function resize() {
    const r = parent.getBoundingClientRect();
    const w = Math.max(1, r.width);
    const h = Math.max(1, r.height);
    const aspect = w / h;
    camera.aspect = aspect;
    camera.position.z = aspect < 0.85 ? (4.4 * 0.85) / Math.max(0.55, aspect) : 4.4;
    camera.updateProjectionMatrix();
    renderer.setSize(w, h, false);
    renderer.render(scene, camera);
  }
  resize();
  const ro = new ResizeObserver(resize);
  ro.observe(parent);

  const initialRect = parent.getBoundingClientRect();
  let visible = initialRect.bottom > 0 && initialRect.top < window.innerHeight;
  const io = new IntersectionObserver((entries) => {
    visible = entries[0]?.isIntersecting ?? false;
    if (visible) {
      renderer.render(scene, camera);
    }
  }, { threshold: 0 });
  io.observe(parent);

  let raf = null;
  function tick() {
    raf = requestAnimationFrame(tick);
    if (!visible || document.hidden) return;
    trophy.rotation.y += 0.008;
    renderer.render(scene, camera);
  }
  tick();

  window.addEventListener('pagehide', () => {
    if (raf) cancelAnimationFrame(raf);
    ro.disconnect();
    io.disconnect();
    if (envTex) envTex.dispose();
    renderer.dispose();
  });

  return trophy;
}

(async function boot3D() {
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reducedMotion || !supportsWebGL()) {
    window.__cptHero3D = initHero2DFallback(reducedMotion);
    initTrophy2DFallback(reducedMotion);
    return;
  }

  try {
    const THREE = await loadThreeModule();
    const heroCtrl = await initHeroScene(THREE);
    window.__cptHero3D = heroCtrl || initHero2DFallback(false);
    await initTrophyScene(THREE);
  } catch (err) {
    console.warn('3D scene using 2D canvas fallback:', err);
    window.__cptHero3D = initHero2DFallback(false);
    initTrophy2DFallback(false);
  }
})();
