/*
 * CPT League - Landing Page Interactive Motion, Live Match Tabs, Counters,
 * Scroll Storytelling (GSAP + ScrollTrigger), Accessible Drawer, & Feedback Form
 */

(function () {
  'use strict';

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ========================================================================
     1. Non-Blocking Hero Layered Parallax (Mouse-driven depth on desktop)
     ======================================================================== */
  function initHeroParallax() {
    const hero = document.getElementById('hero');
    if (!hero || reducedMotion || !window.matchMedia('(hover: hover)').matches) return;

    let rafPending = false;
    let nx = 0;
    let ny = 0;

    function applyVars() {
      rafPending = false;
      hero.style.setProperty('--hero-px', nx.toFixed(3));
      hero.style.setProperty('--hero-py', ny.toFixed(3));
    }

    hero.addEventListener('pointermove', (e) => {
      const r = hero.getBoundingClientRect();
      if (!r.width || !r.height) return;
      nx = ((e.clientX - r.left) / r.width - 0.5) * 2;
      ny = ((e.clientY - r.top) / r.height - 0.5) * 2;
      if (!rafPending) {
        rafPending = true;
        requestAnimationFrame(applyVars);
      }
    });

    hero.addEventListener('pointerleave', () => {
      nx = 0;
      ny = 0;
      if (!rafPending) {
        rafPending = true;
        requestAnimationFrame(applyVars);
      }
    });
  }

  /* ========================================================================
     2. Sticky Header & Scroll-Aware Floating Back-to-Top
     ======================================================================== */
  function initScrollChrome() {
    const header = document.getElementById('siteHeader');
    const sentinel = document.getElementById('scrollSentinel');
    const floatingTop = document.getElementById('floatingBackToTop');

    if (header && sentinel) {
      const obs = new IntersectionObserver(
        (entries) => {
          const pastTop = !entries[0].isIntersecting;
          header.classList.toggle('is-stuck', pastTop);
          if (floatingTop) floatingTop.classList.toggle('is-visible', pastTop);
        },
        { threshold: 0 }
      );
      obs.observe(sentinel);
    }

    floatingTop?.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: reducedMotion ? 'auto' : 'smooth' });
    });

    // Active section highlight in top nav
    const navLinks = Array.from(document.querySelectorAll('.cpt-nav-link'));
    const sections = navLinks
      .map((a) => document.querySelector(a.getAttribute('href')))
      .filter(Boolean);

    if (sections.length) {
      const secObs = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            const id = '#' + entry.target.id;
            navLinks.forEach((link) => {
              const match = link.getAttribute('href') === id;
              link.classList.toggle('is-active', match);
              if (match) link.setAttribute('aria-current', 'page');
              else link.removeAttribute('aria-current');
            });
          });
        },
        { rootMargin: '-40% 0px -50% 0px' }
      );
      sections.forEach((sec) => secObs.observe(sec));
    }
  }

  /* ========================================================================
     3. Accessible Mobile Navigation Drawer (<dialog>)
     ======================================================================== */
  function initMobileDrawer() {
    const drawer = document.getElementById('mobileNavDrawer');
    const openBtn = document.getElementById('mobileMenuOpen');
    const closeBtn = document.getElementById('mobileMenuClose');
    if (!drawer || !openBtn) return;

    function openDrawer() {
      if (typeof drawer.showModal === 'function') {
        if (!drawer.open) drawer.showModal();
      } else {
        drawer.setAttribute('open', '');
      }
      openBtn.setAttribute('aria-expanded', 'true');
    }

    function closeDrawer() {
      if (typeof drawer.close === 'function') {
        if (drawer.open) drawer.close();
      } else {
        drawer.removeAttribute('open');
      }
      openBtn.setAttribute('aria-expanded', 'false');
    }

    openBtn.addEventListener('click', openDrawer);
    closeBtn?.addEventListener('click', closeDrawer);
    drawer.addEventListener('close', () => openBtn.setAttribute('aria-expanded', 'false'));
    drawer.addEventListener('click', (e) => {
      if (e.target === drawer) closeDrawer();
    });
    drawer.querySelectorAll('a').forEach((a) => {
      a.addEventListener('click', closeDrawer);
    });
  }

  /* ========================================================================
     4. GSAP Hero Entrance, Scroll Storytelling & Section Reveals
     ======================================================================== */
  function initGSAPAnimations() {
    if (reducedMotion || typeof window.gsap === 'undefined') return;

    const { gsap } = window;
    if (typeof window.ScrollTrigger !== 'undefined') {
      gsap.registerPlugin(window.ScrollTrigger);
    }

    // 0-1.4s Hero Layered Cinematic Entrance (non-blocking; CTAs immediately clickable)
    const floodlight = document.querySelector('.cpt-hero-floodlight-glow');
    if (floodlight) {
      gsap.from(floodlight, {
        opacity: 0.25,
        duration: 0.65,
        ease: 'power2.out',
        clearProps: 'opacity',
      });
    }

    const athleteLayer = document.querySelector('.cpt-hero-athlete-layer');
    if (athleteLayer) {
      gsap.from(athleteLayer, {
        x: 36,
        opacity: 0,
        scale: 0.965,
        duration: 0.85,
        delay: 0.18,
        ease: 'power3.out',
        clearProps: 'transform,opacity',
      });
    }

    const heroLines = document.querySelectorAll('[data-hero-line]');
    if (heroLines.length) {
      gsap.from(heroLines, {
        yPercent: 112,
        duration: 0.72,
        stagger: 0.1,
        delay: 0.12,
        ease: 'power4.out',
        clearProps: 'transform',
      });
    }

    const heroItems = document.querySelectorAll('[data-hero-stagger]');
    if (heroItems.length) {
      gsap.from(heroItems, {
        y: 22,
        opacity: 0,
        duration: 0.64,
        stagger: 0.1,
        delay: 0.18,
        ease: 'power3.out',
        clearProps: 'transform,opacity',
      });
    }

    if (typeof window.ScrollTrigger !== 'undefined') {
      // Signature Scroll Sequence: Hero camera pitch transition -> Live Match Centre
      const heroEl = document.getElementById('hero');
      const heroCopy = document.querySelector('.cpt-hero-copy');
      if (heroEl && heroCopy) {
        window.ScrollTrigger.create({
          trigger: heroEl,
          start: 'top top',
          end: 'bottom top',
          scrub: true,
          onUpdate: (self) => {
            if (window.__cptHero3D) {
              window.__cptHero3D.setScrollProgress(self.progress);
            }
          },
        });

        gsap.to(heroCopy, {
          y: -26,
          opacity: 0.3,
          ease: 'none',
          scrollTrigger: {
            trigger: heroEl,
            start: '40% top',
            end: 'bottom top',
            scrub: true,
          },
        });

        if (athleteLayer) {
          gsap.to(athleteLayer, {
            y: -18,
            ease: 'none',
            scrollTrigger: {
              trigger: heroEl,
              start: '35% top',
              end: 'bottom top',
              scrub: true,
            },
          });
        }
      }

      // Section Reveals
      document.querySelectorAll('[data-reveal-section]').forEach((section) => {
        const heading = section.querySelector('.cpt-section-head');
        if (heading) {
          gsap.from(heading, {
            y: 24,
            opacity: 0,
            duration: 0.65,
            ease: 'power2.out',
            clearProps: 'transform,opacity',
            scrollTrigger: {
              trigger: section,
              start: 'top 84%',
              once: true,
            },
          });
        }
      });
    }
  }

  /* ========================================================================
     5. Live Match Centre Tabs & Real-Time Live Score Refresh
     ======================================================================== */
  function initMatchCentre() {
    const tabs = document.querySelectorAll('[data-match-tab]');
    if (!tabs.length) return;

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        const target = tab.getAttribute('data-match-tab');
        tabs.forEach((t) => t.setAttribute('aria-selected', t === tab ? 'true' : 'false'));
        ['live', 'upcoming', 'completed'].forEach((key) => {
          const panel = document.getElementById('panel-' + key);
          if (panel) panel.hidden = key !== target;
        });
      });
    });

    // Poll live scores only when live matches exist and tab is visible
    const liveGrid = document.getElementById('liveMatchesGrid');
    const endpoint = document.body.dataset.liveApi;
    if (!liveGrid || !endpoint) return;

    setInterval(() => {
      if (document.hidden) return;
      fetch(endpoint)
        .then((r) => (r.ok ? r.json() : null))
        .then((payload) => {
          if (!payload || !payload.success || !Array.isArray(payload.live)) return;
          const badge = document.getElementById('liveCountBadge');
          if (badge) badge.textContent = String(payload.live.length);
        })
        .catch(() => {});
    }, 15000);
  }

  /* ========================================================================
     6. Animated Statistics Counters & Desktop Pointer Tilt / Magnetic CTAs
     ======================================================================== */
  function initCountersAndTilt() {
    const statSection = document.getElementById('stats');
    const counters = document.querySelectorAll('[data-count-target]');
    if (statSection && counters.length) {
      let animated = false;
      const io = new IntersectionObserver(
        (entries) => {
          if (!entries[0].isIntersecting || animated) return;
          animated = true;
          statSection.querySelectorAll('.cpt-stat-card').forEach((c) => c.classList.add('is-inview'));

          if (reducedMotion) return;
          counters.forEach((el) => {
            const target = parseInt(el.getAttribute('data-count-target') || '0', 10);
            if (!target) {
              el.textContent = '0';
              return;
            }
            const duration = 900;
            const start = performance.now();
            function step(now) {
              const p = Math.min(1, (now - start) / duration);
              const eased = 1 - Math.pow(1 - p, 3);
              el.textContent = Math.round(target * eased).toLocaleString();
              if (p < 1) requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
          });
        },
        { threshold: 0.25 }
      );
      io.observe(statSection);
    }

    if (reducedMotion || !window.matchMedia('(hover: hover)').matches) return;

    // Subtle pointer-based 3D card tilt
    document.querySelectorAll('[data-tilt-card]').forEach((card) => {
      card.addEventListener('pointermove', (e) => {
        const r = card.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - 0.5;
        const y = (e.clientY - r.top) / r.height - 0.5;
        card.style.transform = `perspective(700px) rotateX(${(-y * 5).toFixed(2)}deg) rotateY(${(x * 5).toFixed(2)}deg) translateY(-4px)`;
      });
      card.addEventListener('pointerleave', () => {
        card.style.transform = '';
      });
    });

    // Subtle magnetic CTA buttons
    document.querySelectorAll('[data-magnetic]').forEach((btn) => {
      btn.addEventListener('pointermove', (e) => {
        const r = btn.getBoundingClientRect();
        const dx = (e.clientX - (r.left + r.width / 2)) * 0.14;
        const dy = (e.clientY - (r.top + r.height / 2)) * 0.18;
        btn.style.transform = `translate3d(${dx.toFixed(1)}px, ${dy.toFixed(1)}px, 0)`;
      });
      btn.addEventListener('pointerleave', () => {
        btn.style.transform = '';
      });
    });
  }

  /* ========================================================================
     7. Contact & Feedback Form (Preserves includes/send_feedback.php)
     ======================================================================== */
  function initContactForm() {
    const form = document.getElementById('landingContactForm');
    if (!form) return;

    const nameEl = document.getElementById('contactName');
    const emailEl = document.getElementById('contactEmail');
    const msgEl = document.getElementById('contactMessage');
    const statusEl = document.getElementById('contactFormStatus');
    const submitBtn = document.getElementById('contactSubmitBtn');
    const btnLabel = document.getElementById('contactBtnLabel');

    function setErr(input, errId, msg) {
      const errEl = document.getElementById(errId);
      input.classList.toggle('cpt-is-invalid', msg !== '');
      input.setAttribute('aria-invalid', msg !== '' ? 'true' : 'false');
      if (errEl) {
        errEl.textContent = msg;
        errEl.classList.toggle('is-visible', msg !== '');
      }
      return msg === '';
    }

    function validateAll() {
      const nameVal = nameEl.value.trim();
      const emailVal = emailEl.value.trim();
      const msgVal = msgEl.value.trim();

      const ok1 = setErr(
        nameEl,
        'contactNameErr',
        nameVal === '' ? 'Please enter your full name.' : ''
      );
      const ok2 = setErr(
        emailEl,
        'contactEmailErr',
        !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(emailVal) ? 'Please enter a valid email address.' : ''
      );
      const ok3 = setErr(
        msgEl,
        'contactMessageErr',
        msgVal === '' ? 'Please enter your message or suggestion.' : ''
      );
      return ok1 && ok2 && ok3;
    }

    [nameEl, emailEl, msgEl].forEach((el) => {
      el?.addEventListener('input', () => {
        if (el.classList.contains('cpt-is-invalid')) validateAll();
      });
    });

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      if (!validateAll()) {
        form.querySelector('.cpt-is-invalid')?.focus();
        return;
      }

      submitBtn.disabled = true;
      if (btnLabel) btnLabel.textContent = 'Sending...';
      statusEl.className = 'cpt-form-status';
      statusEl.textContent = '';

      const body = new URLSearchParams({
        name: nameEl.value.trim(),
        email: emailEl.value.trim(),
        message: msgEl.value.trim(),
      });

      fetch(form.getAttribute('action'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString(),
      })
        .then((res) => res.json())
        .then((data) => {
          if (data && data.status === 'success') {
            statusEl.className = 'cpt-form-status is-success';
            statusEl.textContent = data.message || 'Message sent successfully.';
            form.reset();
          } else {
            statusEl.className = 'cpt-form-status is-error';
            statusEl.textContent = (data && data.message) || 'Could not send message. Please try again.';
          }
        })
        .catch(() => {
          statusEl.className = 'cpt-form-status is-error';
          statusEl.textContent = 'Network error occurred. Please try again.';
        })
        .finally(() => {
          submitBtn.disabled = false;
          if (btnLabel) btnLabel.textContent = 'Send Message';
        });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initHeroParallax();
    initScrollChrome();
    initMobileDrawer();
    initMatchCentre();
    initCountersAndTilt();
    initContactForm();
    initGSAPAnimations();
  });
})();
