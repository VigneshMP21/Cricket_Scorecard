/*
 * CPT League - Full-Bleed Cinematic Hero 3D Cricket Ball Choreography & Trophy Scene
 * Combines physically-based 3D leather cricket ball + raised stitched seam +
 * shot-drive entrance timeline (0-2.8s, runs once) + mouse parallax + scroll transition.
 * Gracefully degrades when WebGL is unavailable or prefers-reduced-motion is active.
 */

const THREE_CDN = 'https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js';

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
  grad.addColorStop(0, '#B51F2C');
  grad.addColorStop(0.55, '#85101A');
  grad.addColorStop(1, '#4E070D');
  cCtx.fillStyle = grad;
  cCtx.fillRect(0, 0, size, size);

  bCtx.fillStyle = '#808080';
  bCtx.fillRect(0, 0, size, size);

  // Subtle natural leather grain + match scuffs
  for (let i = 0; i < 2800; i += 1) {
    const x = Math.random() * size;
    const y = Math.random() * size;
    const r = 0.55 + Math.random() * 1.35;
    cCtx.fillStyle = Math.random() > 0.48 ? 'rgba(255,215,215,0.05)' : 'rgba(22,0,0,0.095)';
    cCtx.beginPath();
    cCtx.arc(x, y, r, 0, Math.PI * 2);
    cCtx.fill();

    const gVal = 108 + Math.floor(Math.random() * 48);
    bCtx.fillStyle = `rgb(${gVal},${gVal},${gVal})`;
    bCtx.beginPath();
    bCtx.arc(x, y, r, 0, Math.PI * 2);
    bCtx.fill();
  }

  // Subtle realistic grass/pitch scuff marks
  cCtx.strokeStyle = 'rgba(218, 195, 145, 0.08)';
  cCtx.lineWidth = 1.4;
  for (let s = 0; s < 14; s += 1) {
    const sx = Math.random() * size;
    const sy = Math.random() * size;
    cCtx.beginPath();
    cCtx.moveTo(sx, sy);
    cCtx.lineTo(sx + (Math.random() - 0.5) * 26, sy + (Math.random() - 0.5) * 14);
    cCtx.stroke();
  }

  const colorTex = new THREE.CanvasTexture(colorCanvas);
  colorTex.colorSpace = THREE.SRGBColorSpace;
  const bumpTex = new THREE.CanvasTexture(bumpCanvas);

  return { colorTex, bumpTex };
}

function buildCricketBall(THREE) {
  const group = new THREE.Group();
  const { colorTex, bumpTex } = createLeatherTextures(THREE);

  const sphereGeo = new THREE.SphereGeometry(0.46, 52, 52);
  const leatherMat = new THREE.MeshPhysicalMaterial({
    map: colorTex,
    bumpMap: bumpTex,
    bumpScale: 0.016,
    roughness: 0.28,
    metalness: 0.06,
    clearcoat: 0.54,
    clearcoatRoughness: 0.2,
  });
  const sphere = new THREE.Mesh(sphereGeo, leatherMat);
  group.add(sphere);

  // Raised center seam ridge
  const seamBand = new THREE.Mesh(
    new THREE.TorusGeometry(0.456, 0.015, 12, 64),
    new THREE.MeshStandardMaterial({ color: 0x5c0a12, roughness: 0.62 })
  );
  group.add(seamBand);

  // Twin rows of flush cream cotton seam stitches
  const stitchGeo = new THREE.CapsuleGeometry(0.0065, 0.025, 4, 8);
  const stitchMat = new THREE.MeshStandardMaterial({
    color: 0xf4efe6,
    roughness: 0.52,
    metalness: 0.04,
  });

  const stitchCount = 36;
  const tangent = new THREE.Vector3();
  const normal = new THREE.Vector3();
  const binormal = new THREE.Vector3(0, 0, 1);
  const upAxis = new THREE.Vector3(0, 1, 0);

  for (let i = 0; i < stitchCount; i += 1) {
    const theta = (i / stitchCount) * Math.PI * 2;
    normal.set(Math.cos(theta), Math.sin(theta), 0).normalize();
    tangent.crossVectors(binormal, normal).normalize();

    [-0.023, 0.023].forEach((offsetZ, rowIdx) => {
      const stitch = new THREE.Mesh(stitchGeo, stitchMat);
      const radius = 0.457;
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

function createDustTexture(THREE) {
  const size = 64;
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  const grad = ctx.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
  grad.addColorStop(0, 'rgba(255, 255, 255, 1)');
  grad.addColorStop(0.4, 'rgba(255, 240, 195, 0.65)');
  grad.addColorStop(1, 'rgba(255, 240, 195, 0)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, size, size);
  const tex = new THREE.CanvasTexture(canvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

function buildMotionTrail(THREE, dustTex) {
  // Fine aerodynamic streak particles rather than flat solid rings
  const streakCount = 48;
  const geo = new THREE.BufferGeometry();
  const positions = new Float32Array(streakCount * 3);
  for (let i = 0; i < streakCount; i += 1) {
    const t = i / streakCount;
    const spread = 0.09 * (1 - t * 0.45);
    const angle = Math.random() * Math.PI * 2;
    positions[i * 3] = Math.cos(angle) * spread;
    positions[i * 3 + 1] = Math.sin(angle) * spread;
    positions[i * 3 + 2] = -0.22 - t * 1.95;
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

function buildImpactBurst(THREE, count, dustTex) {
  const geo = new THREE.BufferGeometry();
  const positions = new Float32Array(count * 3);
  const velocities = [];
  for (let i = 0; i < count; i += 1) {
    positions[i * 3] = 0;
    positions[i * 3 + 1] = 0;
    positions[i * 3 + 2] = 0;
    const angle = Math.random() * Math.PI * 2;
    const speed = 0.8 + Math.random() * 2.2;
    velocities.push(
      Math.cos(angle) * speed,
      Math.sin(angle) * speed * 0.8 + 0.4,
      (Math.random() - 0.2) * speed
    );
  }
  geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  const mat = new THREE.PointsMaterial({
    color: 0xe8c468,
    map: dustTex,
    size: 0.1,
    transparent: true,
    opacity: 0,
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
    size: 0.075,
    transparent: true,
    opacity: 0.34,
    depthWrite: false,
  });
  return new THREE.Points(geo, mat);
}

function smoothstep(edge0, edge1, x) {
  const t = Math.max(0, Math.min(1, (x - edge0) / (edge1 - edge0)));
  return t * t * (3 - 2 * t);
}

async function initHeroScene(THREE) {
  const hero = document.getElementById('hero');
  const canvas = document.getElementById('hero3dCanvas');
  if (!hero || !canvas) return null;

  const isMobileViewport = window.innerWidth <= 640;

  const renderer = new THREE.WebGLRenderer({
    canvas,
    antialias: !isMobileViewport,
    alpha: true,
    powerPreference: 'high-performance',
  });
  const maxDpr = isMobileViewport ? 1.25 : window.innerWidth < 1024 ? 1.5 : 2;
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, maxDpr));
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.15;

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 60);
  camera.position.set(0, 0.25, 7.2);
  camera.lookAt(0, 0.15, 0);

  // Night stadium floodlights & championship gold rim lights
  const ambient = new THREE.AmbientLight(0xb8c7de, 0.72);
  scene.add(ambient);

  const keyLight = new THREE.SpotLight(0xfff7e2, 92, 34, Math.PI / 4, 0.5, 1.3);
  keyLight.position.set(3.8, 5.8, 5.4);
  scene.add(keyLight);

  const goldRim = new THREE.PointLight(0xd4a843, 24, 18);
  goldRim.position.set(-2.5, 2.4, 3.2);
  scene.add(goldRim);

  const greenBounce = new THREE.PointLight(0x087f5b, 14, 16);
  greenBounce.position.set(1.8, -2.6, 2.5);
  scene.add(greenBounce);

  const impactFlash = new THREE.PointLight(0xf6d365, 0, 8);
  impactFlash.position.set(1.1, -0.35, 0.4);
  scene.add(impactFlash);

  const dustTex = createDustTexture(THREE);
  const ball = buildCricketBall(THREE);
  const trail = buildMotionTrail(THREE, dustTex);
  const impactBurst = buildImpactBurst(THREE, isMobileViewport ? 12 : 24, dustTex);
  const particles = buildDustParticles(THREE, isMobileViewport ? 28 : 90, dustTex);

  // Start hidden until 0.9s approach phase
  ball.scale.setScalar(0.001);
  scene.add(ball);
  scene.add(trail);
  scene.add(impactBurst);
  scene.add(particles);

  let frustumHalfW = 3.6;
  let frustumHalfH = 2.4;

  function resize() {
    const rect = hero.getBoundingClientRect();
    const w = Math.max(1, rect.width);
    const h = Math.max(1, rect.height);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    renderer.setSize(w, h, false);

    // Visible extents at z = 0 for aspect-safe composition
    const dist = camera.position.z;
    frustumHalfH = Math.tan(THREE.MathUtils.degToRad(camera.fov * 0.5)) * dist;
    frustumHalfW = frustumHalfH * camera.aspect;
  }
  resize();
  const ro = new ResizeObserver(resize);
  ro.observe(hero);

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

  const clock = new THREE.Clock();

  function renderFrame() {
    rafId = requestAnimationFrame(renderFrame);
    if (!isHeroVisible || document.hidden) return;

    const dt = Math.min(0.05, clock.getDelta());
    const t = clock.elapsedTime;
    const sp = scrollState.progress;

    // 0.0-0.5s: Stadium floodlight warmup
    const lightWarm = smoothstep(0.0, 0.55, t);
    keyLight.intensity = 28 + lightWarm * 64;
    goldRim.intensity = 8 + lightWarm * 16;

    // Anchor target positions proportional to current frustum so ball stays strictly out of left text zone
    const isTablet = !isMobileViewport && window.innerWidth <= 1024;
    const strikeX = isMobileViewport ? frustumHalfW * 0.14 : frustumHalfW * 0.34;
    const strikeY = isMobileViewport ? frustumHalfH * 0.24 : -frustumHalfH * 0.14;

    const restX = isMobileViewport ? -frustumHalfW * 0.38 : isTablet ? frustumHalfW * 0.22 : frustumHalfW * 0.17;
    const restY = isMobileViewport ? frustumHalfH * 0.48 : isTablet ? frustumHalfH * 0.24 : frustumHalfH * 0.22;
    const restZ = isMobileViewport ? 1.65 : 2.35;
    const targetRestScale = isMobileViewport ? 0.36 : isTablet ? 0.44 : 0.56;

    let ballX = restX;
    let ballY = restY;
    let ballZ = restZ;
    let ballScale = targetRestScale;
    let trailAlpha = 0;
    let burstProgress = 0;

    if (t < 1.15) {
      // Wait for stadium & batsman entrance (0.0-1.15s) before ball flies from pitch
      ballScale = smoothstep(0.9, 1.15, t) * (targetRestScale * 0.55);
      ballX = strikeX - 0.95;
      ballY = strikeY - 0.42;
      ballZ = -2.2;
    } else if (t < 1.6) {
      // 1.15-1.60s: Incoming delivery approaches batsman willow blade
      const p = smoothstep(1.15, 1.6, t);
      ballX = THREE.MathUtils.lerp(strikeX - 0.95, strikeX, p);
      ballY = THREE.MathUtils.lerp(strikeY - 0.42, strikeY, p);
      ballZ = THREE.MathUtils.lerp(-2.2, 0.3, p);
      ballScale = THREE.MathUtils.lerp(targetRestScale * 0.55, targetRestScale * 0.84, p);
      ball.rotation.y += dt * 7.5;
      ball.rotation.z += dt * 3.5;
    } else if (t < 2.8) {
      // 1.60-2.80s: Bat-to-ball drive toward foreground with natural spin, bursts & streak trail
      const p = smoothstep(1.6, 2.8, t);
      const arcLift = Math.sin(p * Math.PI) * 0.28;
      ballX = THREE.MathUtils.lerp(strikeX, restX, p);
      ballY = THREE.MathUtils.lerp(strikeY, restY, p) + arcLift;
      ballZ = THREE.MathUtils.lerp(0.3, restZ, p);
      ballScale = THREE.MathUtils.lerp(targetRestScale * 0.84, targetRestScale, p);

      const spinDecay = 1 - p * 0.86;
      ball.rotation.y += dt * (11.5 * spinDecay);
      ball.rotation.x += dt * (4.2 * spinDecay);
      trailAlpha = Math.sin(p * Math.PI) * (1 - p * 0.45);
      burstProgress = smoothstep(1.6, 2.25, t);
    } else {
      // 2.8s+: Calm interactive resting state + scroll pitch glide
      ball.rotation.y += dt * 0.58;
      ball.rotation.x += dt * 0.16;
      const hoverFloat = Math.sin((t - 2.8) * 1.45) * 0.075;
      ballX = restX - sp * (frustumHalfW * 0.14);
      ballY = restY + hoverFloat - sp * 1.45;
      ballZ = restZ + sp * 1.05;
    }

    ball.position.set(ballX, ballY, ballZ);
    ball.scale.setScalar(Math.max(0.001, ballScale));

    // Fine gold particle velocity wake behind ball during drive window
    trail.position.copy(ball.position);
    trail.visible = trailAlpha > 0.02;
    if (trail.visible) {
      trail.lookAt(strikeX, strikeY, 0.3);
      trail.material.opacity = 0.55 * trailAlpha;
    }

    // Brief bat contact light pulse + expanding gold dust sparks (once)
    if (t >= 1.56 && t < 2.25) {
      const flashEnvelope = Math.sin(smoothstep(1.56, 2.05, t) * Math.PI);
      impactFlash.position.set(strikeX, strikeY, 0.5);
      impactFlash.intensity = flashEnvelope * 36;

      impactBurst.position.set(strikeX, strikeY, 0.35);
      impactBurst.visible = true;
      impactBurst.material.opacity = (1 - burstProgress) * 0.85;
      const posAttr = impactBurst.geometry.getAttribute('position');
      const vels = impactBurst.userData.velocities;
      const elapsedBurst = Math.max(0, t - 1.6);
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

    // Slow atmospheric stadium dust & floodlight parallax
    particles.rotation.y = t * 0.02;
    particles.position.x = pointer.x * -0.18;

    // Gentle camera push at entrance + mouse parallax + scroll pitch glide
    const entrancePush = smoothstep(0.3, 1.3, t) * 0.32;
    const targetCamX = pointer.x * 0.28;
    const targetCamY = 0.25 - pointer.y * 0.18 - sp * 0.42;
    const targetCamZ = 7.45 - entrancePush - sp * 1.35;
    camera.position.x += (targetCamX - camera.position.x) * 0.07;
    camera.position.y += (targetCamY - camera.position.y) * 0.07;
    camera.position.z += (targetCamZ - camera.position.z) * 0.07;
    camera.lookAt(0, 0.15 - sp * 0.25, 0);

    renderer.render(scene, camera);
  }

  hero.classList.add('has-webgl');
  renderFrame();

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

async function initTrophyScene(THREE) {
  const canvas = document.getElementById('trophy3dCanvas');
  if (!canvas || window.innerWidth < 768) return;

  const parent = canvas.parentElement;
  if (!parent) return;

  const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.2;

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(36, 1, 0.1, 30);
  camera.position.set(0, 1.4, 4.4);
  camera.lookAt(0, 0.95, 0);

  scene.add(new THREE.AmbientLight(0xffffff, 0.7));
  const topSpot = new THREE.DirectionalLight(0xfff4d4, 2.8);
  topSpot.position.set(2.5, 4.5, 3);
  scene.add(topSpot);
  const greenFill = new THREE.PointLight(0x087f5b, 8, 10);
  greenFill.position.set(-2.2, 1.2, 2);
  scene.add(greenFill);

  const goldMat = new THREE.MeshPhysicalMaterial({
    color: 0xd4a843,
    metalness: 0.92,
    roughness: 0.18,
    clearcoat: 0.35,
  });
  const baseMat = new THREE.MeshStandardMaterial({
    color: 0x0b1628,
    roughness: 0.35,
    metalness: 0.4,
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

  trophy.position.y = 0.15;
  scene.add(trophy);

  function resize() {
    const r = parent.getBoundingClientRect();
    camera.aspect = Math.max(1, r.width) / Math.max(1, r.height);
    camera.updateProjectionMatrix();
    renderer.setSize(Math.max(1, r.width), Math.max(1, r.height), false);
  }
  resize();
  const ro = new ResizeObserver(resize);
  ro.observe(parent);

  let visible = false;
  const io = new IntersectionObserver((entries) => {
    visible = entries[0]?.isIntersecting ?? false;
  }, { threshold: 0.05 });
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
    renderer.dispose();
  });
}

(async function boot3D() {
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reducedMotion || !supportsWebGL()) {
    return;
  }

  try {
    const THREE = await import(THREE_CDN);
    const heroCtrl = await initHeroScene(THREE);
    window.__cptHero3D = heroCtrl;
    await initTrophyScene(THREE);
  } catch (err) {
    console.warn('3D scene fallback active:', err);
  }
})();
