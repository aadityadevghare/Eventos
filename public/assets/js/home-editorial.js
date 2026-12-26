(() => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 1. Navbar transparent -> solid glass transition on scroll
    const navbar = document.getElementById('opNavbar');
    const syncNavbarScroll = () => {
        if (!navbar) return;
        navbar.classList.toggle('is-scrolled', window.scrollY > 28);
    };
    syncNavbarScroll();
    window.addEventListener('scroll', syncNavbarScroll, { passive: true });

    // Collapse mobile navbar smoothly after clicking an anchor link
    const navCollapse = document.getElementById('pubNav');
    if (navCollapse && window.bootstrap) {
        navCollapse.querySelectorAll('a[href^="#"]').forEach((link) => {
            link.addEventListener('click', () => {
                const instance = bootstrap.Collapse.getInstance(navCollapse);
                if (instance) instance.hide();
            });
        });
    }

    // 2. Mouse-reactive hero radial glow & subtle scroll parallax
    const heroSection = document.getElementById('opHero');
    if (heroSection && !prefersReducedMotion) {
        let rafPending = false;
        let nextX = 0;
        let nextY = 0;

        const applyPointer = () => {
            heroSection.style.setProperty('--mx', `${nextX}px`);
            heroSection.style.setProperty('--my', `${nextY}px`);
            rafPending = false;
        };

        heroSection.addEventListener('pointermove', (e) => {
            if (e.pointerType !== 'mouse') return;
            const rect = heroSection.getBoundingClientRect();
            nextX = ((e.clientX - rect.left) / rect.width - 0.5) * 42;
            nextY = ((e.clientY - rect.top) / rect.height - 0.5) * 28;
            if (!rafPending) {
                rafPending = true;
                requestAnimationFrame(applyPointer);
            }
        }, { passive: true });

        const parallaxNodes = document.querySelectorAll('[data-op-parallax]');
        if (parallaxNodes.length) {
            let pRaf = false;
            const updateParallax = () => {
                const sy = Math.min(window.scrollY, 700);
                parallaxNodes.forEach((node) => {
                    const factor = parseFloat(node.getAttribute('data-op-parallax') || '0.06');
                    node.style.transform = `translate3d(0, ${Math.round(sy * factor * 100) / 100}px, 0)`;
                });
                pRaf = false;
            };
            window.addEventListener('scroll', () => {
                if (!pRaf) {
                    pRaf = true;
                    requestAnimationFrame(updateParallax);
                }
            }, { passive: true });
        }
    }

    // 3. Scroll-triggered section & card reveals
    const revealItems = document.querySelectorAll('.op-reveal');
    if (revealItems.length) {
        if (prefersReducedMotion || !('IntersectionObserver' in window)) {
            revealItems.forEach((el) => el.classList.add('is-visible'));
        } else {
            const revealObserver = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        revealObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.08, rootMargin: '0px 0px -32px 0px' });

            revealItems.forEach((el) => revealObserver.observe(el));
            setTimeout(() => revealItems.forEach((el) => el.classList.add('is-visible')), 1400);
        }
    }

    // 4. Stat number count-up animation when snapshot bar enters viewport
    const statNumbers = document.querySelectorAll('[data-count-to]');
    if (statNumbers.length) {
        const animateValue = (el) => {
            const target = parseInt(el.getAttribute('data-count-to') || '0', 10);
            if (prefersReducedMotion || target <= 0) {
                el.textContent = String(target);
                return;
            }
            const duration = 900;
            const start = performance.now();
            const tick = (now) => {
                const progress = Math.min((now - start) / duration, 1);
                const eased = 1 - Math.pow(1 - progress, 3);
                el.textContent = String(Math.round(eased * target));
                if (progress < 1) {
                    requestAnimationFrame(tick);
                } else {
                    el.textContent = String(target);
                }
            };
            requestAnimationFrame(tick);
        };

        if ('IntersectionObserver' in window && !prefersReducedMotion) {
            const statObserver = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        animateValue(entry.target);
                        statObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.3 });
            statNumbers.forEach((el) => statObserver.observe(el));
        } else {
            statNumbers.forEach(animateValue);
        }
    }

    // 5. 3D Circular Orbital Competitions Wheel
    const wheelStage = document.getElementById('opWheelStage');
    const wheelCards = Array.from(document.querySelectorAll('.op-wheel-card'));

    if (wheelStage && wheelCards.length) {
        const count = wheelCards.length;
        const step = (Math.PI * 2) / count;
        const BASE_VEL = prefersReducedMotion ? 0 : 0.0032;

        const state = {
            rotation: Math.PI / 2,
            targetRotation: null,
            vel: BASE_VEL,
            scrollBoost: 0,
            running: false,
            rafId: 0,
            lastTime: 0,
            activeIdx: 0,
            hovered: false,
            drag: { active: false, captured: false, moved: false, startX: 0, startY: 0, prevX: 0, prevTime: 0, prevVel: 0 },
            dims: { rx: 380, ry: 110, rz: 240 },
        };

        const computeDims = () => {
            const w = wheelStage.offsetWidth || 1000;
            const h = wheelStage.offsetHeight || 520;
            const isMobile = w < 768;
            state.dims = {
                rx: isMobile ? w * 0.34 : Math.min(w * 0.36, 480),
                ry: isMobile ? h * 0.22 : Math.min(h * 0.28, 150),
                rz: isMobile ? 130 : 250,
            };
        };
        computeDims();
        if ('ResizeObserver' in window) {
            new ResizeObserver(computeDims).observe(wheelStage);
        } else {
            window.addEventListener('resize', computeDims, { passive: true });
        }

        const setActiveIndex = (idx) => {
            if (idx === state.activeIdx) return;
            state.activeIdx = idx;
            wheelCards.forEach((c, i) => c.classList.toggle('is-front', i === idx));
        };

        const renderWheel = () => {
            const { rx, ry, rz } = state.dims;
            let bestIdx = 0;
            let bestSin = -Infinity;

            for (let i = 0; i < count; i++) {
                const angle = i * step + state.rotation;
                const sinA = Math.sin(angle);
                const cosA = Math.cos(angle);
                const frontNorm = (sinA + 1) * 0.5;

                // Clean continuous circular/elliptical 3D orbit
                const x = cosA * rx;
                const y = -sinA * ry * 0.58;
                const z = (sinA - 1) * (rz * 0.55);
                const scale = 0.72 + frontNorm * 0.30;
                const opacity = 0.28 + frontNorm * 0.72;
                const zIdx = Math.round(frontNorm * 200) + 10;

                const card = wheelCards[i];
                card.style.transform = `translate3d(calc(-50% + ${x.toFixed(1)}px), calc(-50% + ${y.toFixed(1)}px), ${z.toFixed(1)}px) scale(${scale.toFixed(3)})`;
                card.style.zIndex = String(zIdx);
                card.style.opacity = opacity.toFixed(3);

                if (sinA > bestSin) {
                    bestSin = sinA;
                    bestIdx = i;
                }
            }
            setActiveIndex(bestIdx);
        };

        const tickWheel = (now) => {
            const dt = state.lastTime ? Math.min(3, (now - state.lastTime) / (1000 / 60)) : 1;
            state.lastTime = now;

            if (state.targetRotation !== null) {
                const diff = state.targetRotation - state.rotation;
                state.rotation += diff * Math.min(1, 0.14 * dt);
                if (Math.abs(diff) < 0.002) {
                    state.rotation = state.targetRotation;
                    state.targetRotation = null;
                    state.vel = state.hovered ? 0 : BASE_VEL;
                }
            } else if (!state.drag.active) {
                state.scrollBoost *= Math.pow(0.9, dt);
                const targetVel = (state.hovered || prefersReducedMotion) ? 0 : BASE_VEL + state.scrollBoost;
                state.vel = state.vel * Math.pow(0.92, dt) + targetVel * (1 - Math.pow(0.92, dt));
                state.rotation += state.vel * dt;
            }

            renderWheel();
            if (state.running) {
                state.rafId = requestAnimationFrame(tickWheel);
            }
        };

        const startWheel = () => {
            if (state.running) return;
            state.running = true;
            state.lastTime = 0;
            state.rafId = requestAnimationFrame(tickWheel);
        };

        const stopWheel = () => {
            state.running = false;
            cancelAnimationFrame(state.rafId);
        };

        // Initial static paint so cards are immediately positioned
        renderWheel();

        if ('IntersectionObserver' in window) {
            new IntersectionObserver(([entry]) => {
                if (entry.isIntersecting) startWheel();
                else stopWheel();
            }, { threshold: 0.05 }).observe(wheelStage);
        } else {
            startWheel();
        }

        // Scroll-linked subtle spin boost
        let lastScrollY = window.scrollY;
        let lastScrollT = performance.now();
        window.addEventListener('scroll', () => {
            if (prefersReducedMotion || state.drag.active) return;
            const now = performance.now();
            const dt = Math.max(16, now - lastScrollT);
            const dy = window.scrollY - lastScrollY;
            state.scrollBoost = Math.max(-0.02, Math.min(0.02, (dy / dt) * 0.012));
            lastScrollY = window.scrollY;
            lastScrollT = now;
        }, { passive: true });

        // Hover pause for clean card selection
        wheelStage.addEventListener('mouseenter', () => { state.hovered = true; });
        wheelStage.addEventListener('mouseleave', () => { state.hovered = false; });

        // Pointer drag & inertia
        wheelStage.addEventListener('pointerdown', (e) => {
            if (!e.isPrimary || (e.pointerType === 'mouse' && e.button !== 0)) return;
            state.targetRotation = null;
            state.drag = {
                active: true,
                captured: false,
                moved: false,
                startX: e.clientX,
                startY: e.clientY,
                prevX: e.clientX,
                prevTime: performance.now(),
                prevVel: 0,
            };
            state.vel = 0;
        });

        wheelStage.addEventListener('pointermove', (e) => {
            const d = state.drag;
            if (!d.active) return;
            const dx = e.clientX - d.startX;
            const dy = e.clientY - d.startY;
            if (!d.captured) {
                if (Math.abs(dx) < 5 && Math.abs(dy) < 5) return;
                if (Math.abs(dy) > Math.abs(dx) * 1.2) {
                    d.active = false;
                    return;
                }
                d.captured = true;
                d.moved = true;
                wheelStage.classList.add('is-dragging');
                wheelStage.setPointerCapture?.(e.pointerId);
            }
            const width = wheelStage.offsetWidth || 1000;
            const deltaAngle = ((e.clientX - d.prevX) / width) * Math.PI * 2.2;
            const now = performance.now();
            const dtFrames = Math.max(0.5, (now - d.prevTime) / (1000 / 60));
            const instVel = Math.max(-0.14, Math.min(0.14, deltaAngle / dtFrames));
            d.prevVel = d.prevVel * 0.4 + instVel * 0.6;
            d.prevTime = now;
            d.prevX = e.clientX;
            state.vel = d.prevVel;
            state.rotation += deltaAngle;
            renderWheel();
        });

        const endDrag = (e) => {
            const d = state.drag;
            if (!d.active) return;
            d.active = false;
            wheelStage.classList.remove('is-dragging');
            if (d.captured && wheelStage.hasPointerCapture?.(e.pointerId)) {
                wheelStage.releasePointerCapture(e.pointerId);
            }
            d.captured = false;
            state.vel = d.moved ? d.prevVel : BASE_VEL;
        };
        wheelStage.addEventListener('pointerup', endDrag);
        wheelStage.addEventListener('pointercancel', endDrag);

        // Keyboard arrow navigation
        wheelStage.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight') {
                e.preventDefault();
                state.targetRotation = (state.targetRotation ?? state.rotation) - step;
            } else if (e.key === 'ArrowLeft') {
                e.preventDefault();
                state.targetRotation = (state.targetRotation ?? state.rotation) + step;
            }
        });

        const rotateToCard = (idx) => {
            const desired = Math.PI / 2 - idx * step;
            const twoPi = Math.PI * 2;
            let diff = ((desired - state.rotation + Math.PI) % twoPi + twoPi) % twoPi - Math.PI;
            state.targetRotation = state.rotation + diff;
            startWheel();
        };

        // Clicking a card focuses it if behind, or scrolls/filters Featured Events if already in front
        wheelCards.forEach((card, idx) => {
            card.addEventListener('click', () => {
                if (state.drag.moved) {
                    state.drag.moved = false;
                    return;
                }
                if (idx !== state.activeIdx) {
                    rotateToCard(idx);
                    return;
                }
                const keyword = (card.getAttribute('data-arena-query') || '').trim().toLowerCase();
                const eventsSection = document.getElementById('featured-events');
                if (eventsSection) {
                    eventsSection.scrollIntoView({ behavior: prefersReducedMotion ? 'auto' : 'smooth' });
                }
                const searchInputEl = document.getElementById('opEventSearch');
                const eventColsEl = document.querySelectorAll('.op-event-col');
                if (keyword && searchInputEl && eventColsEl.length) {
                    const hasMatch = Array.from(eventColsEl).some((col) =>
                        (col.getAttribute('data-search') || '').toLowerCase().includes(keyword)
                    );
                    if (hasMatch) {
                        searchInputEl.value = keyword;
                        searchInputEl.dispatchEvent(new Event('input'));
                    }
                }
            });
        });
    }

    // 6. Client-side search & status filter for live DB Featured Events
    const searchInput = document.getElementById('opEventSearch');
    const filterButtons = document.querySelectorAll('.op-filter-pill[data-status-filter]');
    const eventCols = document.querySelectorAll('.op-event-col');
    const emptyFilterNotice = document.getElementById('opEventFilterEmpty');
    const resetFilterBtn = document.getElementById('opEventFilterReset');
    let activeStatus = 'all';

    const applyEventFilters = () => {
        if (!eventCols.length) return;
        const query = (searchInput?.value || '').trim().toLowerCase();
        let visibleCount = 0;

        eventCols.forEach((col) => {
            const status = (col.getAttribute('data-status') || '').toLowerCase();
            const haystack = (col.getAttribute('data-search') || '').toLowerCase();
            const matchesStatus = activeStatus === 'all' || status === activeStatus;
            const matchesQuery = query === '' || haystack.includes(query);
            const show = matchesStatus && matchesQuery;
            col.classList.toggle('d-none', !show);
            if (show) visibleCount++;
        });

        if (emptyFilterNotice) {
            emptyFilterNotice.classList.toggle('d-none', visibleCount > 0);
        }
    };

    filterButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeStatus = btn.getAttribute('data-status-filter') || 'all';
            filterButtons.forEach((b) => b.classList.toggle('is-active', b === btn));
            applyEventFilters();
        });
    });

    searchInput?.addEventListener('input', applyEventFilters);

    resetFilterBtn?.addEventListener('click', () => {
        activeStatus = 'all';
        if (searchInput) searchInput.value = '';
        filterButtons.forEach((b) => b.classList.toggle('is-active', b.getAttribute('data-status-filter') === 'all'));
        applyEventFilters();
    });

    // 7. 2-Column Interactive Accordion Directory (+ / ×) & Chatbot link
    document.querySelectorAll('.op-dir-trigger').forEach((btn) => {
        btn.addEventListener('click', () => {
            const item = btn.closest('.op-dir-item');
            const panelId = btn.getAttribute('aria-controls');
            const panel = panelId ? document.getElementById(panelId) : null;
            const icon = btn.querySelector('.op-dir-icon');
            if (!item || !panel) return;

            const willOpen = !item.classList.contains('is-open');
            item.classList.toggle('is-open', willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            panel.hidden = !willOpen;
            if (icon) icon.innerHTML = willOpen ? '&times;' : '+';
        });
    });

    document.querySelectorAll('.op-open-chatbot').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const fab = document.getElementById('dsChatbotFab');
            fab?.click();
        });
    });
})();
