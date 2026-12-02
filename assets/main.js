'use strict';

function initWall() {
    let wall = document.querySelector('[data-wall]');
    if (!wall) return;

    const fullscreen = document.querySelector('[data-fullscreen]');
    const message = document.querySelector('[data-wall-message]');
    if (document.fullscreenEnabled && document.documentElement.requestFullscreen) {
        fullscreen.hidden = false;
        fullscreen.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                } else {
                    await document.documentElement.requestFullscreen();
                }
                message.textContent = '';
            } catch {
                message.textContent = 'Não foi possível alterar o modo de tela cheia.';
            }
        });
        document.addEventListener('fullscreenchange', () => {
            fullscreen.querySelector('[data-enter]').hidden = Boolean(document.fullscreenElement);
            fullscreen.querySelector('[data-exit]').hidden = !document.fullscreenElement;
        });
    }

    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let paused = motion.matches;
    let startedByUser = false;
    let carouselInterval = 2000;
    let interval;
    let carousel;
    let syncPause;
    let stopSwap;
    let rosterObserver;
    function configure() {
        window.clearInterval(interval);
        stopSwap?.();
        stopSwap = undefined;
        rosterObserver?.disconnect();
        const roster = wall.querySelector('[data-wall-roster]');
        const rosterScroll = roster.querySelector('[data-roster-scroll]');
        const rosterHint = roster.querySelector('[data-roster-hint]');
        function updateRosterHint() {
            const overflow = roster.open && rosterScroll.scrollHeight > rosterScroll.clientHeight + 1;
            rosterHint.hidden = !overflow;
            rosterScroll.tabIndex = overflow ? 0 : -1;
        }
        rosterObserver = new ResizeObserver(updateRosterHint);
        rosterObserver.observe(rosterScroll);
        rosterObserver.observe(rosterScroll.firstElementChild);
        roster.addEventListener('toggle', updateRosterHint);
        updateRosterHint();
        carousel = wall.querySelector('[data-carousel]');
        if (!carousel) return;
        const slides = [...carousel.querySelectorAll('[data-slide]')];
        const position = carousel.querySelector('[data-position]');
        const announcement = carousel.querySelector('[data-slide-message]');
        const pause = carousel.querySelector('[data-pause]');
        const speedButtons = [...carousel.querySelectorAll('[data-carousel-speed]')];
        const center = 'translate3d(0, 0, 12px)';
        const timing = { duration: carouselInterval * .74, easing: 'cubic-bezier(.3, .64, .28, 1)', fill: 'both' };
        let index = 0;
        let activeSwap;
        let queuedStep;
        const wrap = value => (value + slides.length) % slides.length;
        function setDepth(slide, depth) {
            slide.dataset.depth = depth;
            slide.setAttribute('aria-hidden', String(depth !== 'front'));
        }
        function updatePosition() {
            position.textContent = [index + 1, slides.length].map(n => String(n).padStart(2, '0')).join(' / ');
            const slide = slides[index];
            carousel.dataset.tone = slide.dataset.status;
            carousel.querySelector('[data-spotlight-title]').textContent = slide.dataset.title;
            carousel.querySelector('[data-spotlight-description]').textContent = slide.dataset.message;
            carousel.querySelector('[data-alert-symbol]').hidden = slide.dataset.status !== 'devendo';
            carousel.querySelector('[data-reminder-symbol]').hidden = slide.dataset.status !== 'em_dia';
        }
        function finishSwap(swap) {
            if (activeSwap !== swap) return;
            activeSwap = undefined;
            setDepth(swap.outgoing, 'back');
            swap.animations.forEach(animation => animation.cancel());
            const pending = queuedStep;
            queuedStep = undefined;
            if (pending !== undefined) move(pending, true);
        }
        stopSwap = () => {
            queuedStep = undefined;
            if (activeSwap) finishSwap(activeSwap);
        };
        function move(step, announce = false) {
            if (activeSwap) {
                if (announce) queuedStep = step;
                return;
            }
            const outgoing = slides[index];
            index = wrap(index + step);
            const incoming = slides[index];
            const animate = typeof incoming.animate === 'function' && (!motion.matches || startedByUser);
            setDepth(outgoing, animate ? 'leaving' : 'back');
            setDepth(incoming, 'front');
            updatePosition();
            if (announce) {
                announcement.textContent = `${incoming.querySelector('strong').textContent}. ${incoming.dataset.title}. ${index + 1} de ${slides.length}.`;
            }
            if (!animate) return;

            const side = direction => `translate3d(${direction * 26}%, 0, -105px) rotateY(${direction * -15}deg)`;
            const front = { transform: center, opacity: 1 };
            const animations = [
                outgoing.animate([front, { transform: side(-step), opacity: 0 }], timing),
                incoming.animate([{ transform: side(step), opacity: 0 }, front], timing),
            ];
            const swap = { outgoing, animations, duration: timing.duration };
            activeSwap = swap;
            Promise.allSettled(animations.map(animation => animation.finished)).then(() => finishSwap(swap));
        }
        function schedule() {
            window.clearInterval(interval);
            if (!paused) {
                interval = window.setInterval(() => {
                    if (!document.hidden) {
                        move(1);
                    }
                }, carouselInterval);
            }
        }
        function syncSpeed() {
            carousel.dataset.carouselInterval = String(carouselInterval);
            speedButtons.forEach(button => button.setAttribute('aria-pressed', String(Number(button.dataset.carouselSpeed) === carouselInterval)));
            timing.duration = carouselInterval * .74;
        }
        speedButtons.forEach(button => {
            button.addEventListener('click', () => {
                const selected = Number(button.dataset.carouselSpeed);
                if (![1000, 2000, 3000].includes(selected)) return;
                carouselInterval = selected;
                syncSpeed();
                if (activeSwap) {
                    activeSwap.animations.forEach(animation => {
                        const rate = activeSwap.duration / timing.duration;
                        if (typeof animation.updatePlaybackRate === 'function') animation.updatePlaybackRate(rate);
                        else animation.playbackRate = rate;
                    });
                }
                schedule();
            });
        });
        carousel.querySelector('[data-speed-controls]').hidden = false;
        syncSpeed();
        syncPause = () => {
            const label = paused ? 'Reproduzir carrossel' : 'Pausar carrossel';
            pause.setAttribute('aria-label', label);
            pause.title = label;
            pause.querySelector('[data-pause-icon]').hidden = paused;
            pause.querySelector('[data-play-icon]').hidden = !paused;
            schedule();
        };
        pause.addEventListener('click', () => {
            paused = !paused;
            if (!paused) startedByUser = true;
            syncPause();
        });
        carousel.addEventListener('focusin', event => {
            if (!startedByUser && !paused && event.target.matches(':focus-visible')) {
                paused = true;
                syncPause();
            }
        });
        carousel.querySelector('[data-prev]').addEventListener('click', () => { move(-1, true); schedule(); });
        carousel.querySelector('[data-next]').addEventListener('click', () => { move(1, true); schedule(); });
        carousel.classList.add('has-3d');
        slides.forEach((slide, offset) => {
            setDepth(slide, offset === index ? 'front' : 'back');
            slide.hidden = false;
        });
        updatePosition();
        syncPause();
    }
    motion.addEventListener('change', event => {
        startedByUser = false;
        paused = event.matches;
        stopSwap?.();
        if (carousel) syncPause();
    });
    configure();
    let refreshing = false;
    async function refreshWall() {
        if (refreshing || document.hidden) return;
        refreshing = true;
        try {
            const response = await fetch(location.href, { cache: 'no-store' });
            if (!response.ok) return;
            const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (updated.querySelector('[data-wall-locked]')) {
                location.reload();
                return;
            }
            const next = updated.querySelector('[data-wall]');
            if (next && wall.dataset.revision !== next.dataset.revision && !wall.contains(document.activeElement)) {
                next.querySelector('[data-wall-roster]').open = wall.querySelector('[data-wall-roster]').open;
                const expandedContributions = new Set([...wall.querySelectorAll('[data-contribution-details][open]')].map(detail => detail.dataset.contributionDetails));
                next.querySelectorAll('[data-contribution-details]').forEach(detail => {
                    detail.open = expandedContributions.has(detail.dataset.contributionDetails);
                });
                const rosterScrollTop = wall.querySelector('[data-roster-scroll]').scrollTop;
                wall.replaceWith(next);
                wall = next;
                configure();
                wall.querySelector('[data-roster-scroll]').scrollTop = rosterScrollTop;
            }
        } catch {
            // Keep the last successfully loaded view during network interruptions.
        } finally {
            refreshing = false;
        }
    }
    window.setInterval(refreshWall, 60000);
    document.addEventListener('visibilitychange', refreshWall);
}

function initPayments() {
    const panel = document.querySelector('[data-payments]');
    const search = panel?.querySelector('[data-search]');
    if (!search) return;

    const filters = [...panel.querySelectorAll('[data-filter]')];
    const rows = [...panel.querySelectorAll('[data-person]')];
    const buttons = rows.flatMap(row => [...row.querySelectorAll('button')]);
    const toast = document.querySelector('[data-toast]');
    const noResults = panel.querySelector('[data-no-results]');
    const normalize = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('pt-BR');
    let filter = 'all';
    let saving = false;
    let toastTimer;
    function refreshFilters() {
        const term = normalize(search.value.trim());
        let visible = 0;
        rows.forEach(row => {
            row.hidden = (filter !== 'all' && filter !== row.dataset.status) || !normalize(row.dataset.person).includes(term);
            if (!row.hidden) visible++;
        });
        noResults.hidden = visible > 0;
    }
    search.closest('[data-search-label]').hidden = false;
    panel.querySelector('[data-filters]').hidden = false;
    search.addEventListener('input', refreshFilters);
    filters.forEach(button => {
        button.addEventListener('click', () => {
            filter = button.dataset.filter;
            filters.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            refreshFilters();
        });
    });

    function notify(message, error = false) {
        window.clearTimeout(toastTimer);
        toast.hidden = false;
        toast.classList.toggle('error', error);
        toast.textContent = message;
        toastTimer = window.setTimeout(() => { toast.hidden = true; }, error ? 8500 : 3400);
    }
    panel.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        const row = event.target;
        if (!row.matches('[data-person]')) return;
        event.preventDefault();
        if (saving || !event.submitter) return;
        const form = new FormData(row);
        form.set('status', event.submitter.value);
        saving = true;
        buttons.forEach(button => button.setAttribute('aria-disabled', 'true'));
        try {
            const response = await fetch(row.action, { method: 'POST', headers: { Accept: 'application/json' }, body: form });
            const data = await response.json();
            if (!response.ok) {
                if (data.contribution_url) {
                    location.assign(data.contribution_url);
                    return;
                }
                notify(data.message, true);
                return;
            }
            row.dataset.status = data.status;
            row.querySelector('[data-person-status]').textContent = data.label;
            row.querySelectorAll('button').forEach(button => {
                button.setAttribute('aria-pressed', String(button.value === data.status));
                if (data.status === 'contribuiu') {
                    button.dataset.confirm = 'Substituir a contribuição em produtos por este status? Os itens registrados para a pessoa neste mês serão removidos.';
                } else {
                    delete button.dataset.confirm;
                }
            });
            const productLink = row.querySelector('[data-product-link]');
            if (productLink) {
                if (data.status === 'contribuiu') productLink.setAttribute('aria-current', 'true');
                else productLink.removeAttribute('aria-current');
            }
            document.querySelectorAll('[data-metric]').forEach(metric => {
                metric.textContent = data.metrics[metric.dataset.metric];
            });
            panel.querySelectorAll('[data-count]').forEach(count => {
                count.textContent = data.counts[count.dataset.count];
            });
            panel.querySelectorAll('[data-share]').forEach(share => {
                share.textContent = data.shares[share.dataset.share];
            });
            const hadFocus = row.contains(document.activeElement);
            refreshFilters();
            if (row.hidden && hadFocus) filters.find(button => button.dataset.filter === filter).focus();
            notify(`${row.dataset.person}: ${data.label}.`);
        } catch {
            notify('Não foi possível confirmar a atualização. Recarregue o painel e tente novamente.', true);
        } finally {
            saving = false;
            buttons.forEach(button => button.removeAttribute('aria-disabled'));
        }
    });
}

function initExpenseSubtotals() {
    const format = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    document.querySelectorAll('[data-expense-form]').forEach(form => {
        const amount = form.elements.amount;
        const quantity = form.elements.quantity;
        const subtotal = form.querySelector('[data-subtotal]');
        function update() {
            const price = amount.value.trim().match(/^(\d{1,7})(?:[,.](\d{1,2}))?$/);
            const units = quantity.value.trim().match(/^\d{1,4}$/);
            const cents = price ? Number(price[1]) * 100 + Number((price[2] ?? '').padEnd(2, '0')) : 0;
            subtotal.querySelector('strong').textContent = format.format((units ? Number(units[0]) * cents : 0) / 100);
        }
        subtotal.hidden = false;
        form.addEventListener('input', update);
        update();
    });
}

function initContributionForms() {
    document.querySelectorAll('[data-contribution-form]').forEach(form => {
        const rows = form.querySelector('[data-contribution-rows]');
        const add = form.querySelector('[data-add-item]');
        const template = form.querySelector('[data-contribution-template]');
        function refresh() {
            const items = [...rows.querySelectorAll('.contribution-item')];
            items.forEach(item => { item.querySelector('[data-remove-item]').hidden = items.length === 1; });
            add.disabled = items.length >= 20;
        }
        add.hidden = false;
        add.addEventListener('click', () => {
            if (rows.children.length >= 20) return;
            rows.append(template.content.cloneNode(true));
            refresh();
            rows.lastElementChild.querySelector('input').focus();
        });
        rows.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-item]');
            if (!remove || rows.children.length === 1) return;
            const row = remove.closest('.contribution-item');
            const nextFocus = row.nextElementSibling ?? row.previousElementSibling;
            row.remove();
            refresh();
            nextFocus.querySelector('input').focus();
        });
        refresh();
    });
}

document.addEventListener('submit', event => {
    const message = event.submitter?.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
}, true);

initWall();
initPayments();
initExpenseSubtotals();
initContributionForms();
