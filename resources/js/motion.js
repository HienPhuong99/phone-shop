// How things move, never how they look at rest. Only transform and opacity change, so the browser's
// compositor can run every movement at the screen's own rate (120 Hz where there is one) while this
// thread is busy. Swiping is native scrolling with scroll-driven CSS (app.css) for the same reason:
// iPhone Safari caps requestAnimationFrame at 60. Nothing moves with "reduce motion" on.
const calm = matchMedia('(prefers-reduced-motion: reduce)');
// Read once: asking for a style in the middle of a tap makes the browser lay the page out again.
const springs = {};
const spring = (name) => (springs[name] ??= ['', '-time'].map((end) => getComputedStyle(document.documentElement).getPropertyValue(`--${name}${end}`).trim()));
const settled = (animation) => animation?.finished.catch(() => {});

const play = (el, frames, name = 'pop', options = {}) => {
    if (calm.matches) return null;
    const [easing, time] = spring(name);
    return el.animate(frames, { duration: parseFloat(time) * (time.endsWith('ms') ? 1 : 1000), easing, ...options });
};

// ---- press: buttons and cards give a little under the finger and spring back ----
let pressed = null;

const release = () => {
    if (!pressed) return;
    const { el, down } = pressed;
    pressed = null;
    const scale = getComputedStyle(el).scale;
    down?.cancel();
    if (scale !== 'none') play(el, { scale: [scale, '1'] });
};

document.addEventListener('pointerdown', (event) => {
    release();
    const hit = event.target.closest('button, a[class*="rounded"], a[class*="min-h-[56px]"], [data-press] a');
    if (!hit || hit.disabled || event.button || hit.closest('[data-no-press]')) return;
    const el = hit.matches('button') ? hit : (hit.closest('[data-press]') ?? hit);
    // About the same few pixels whatever the size. The delay keeps a swipe that starts here from flickering.
    const scale = Math.min(0.985, Math.max(0.92, 1 - 7 / el.offsetWidth));
    pressed = { el, down: play(el, { scale: ['1', String(scale)] }, 'glide', { duration: 110, delay: event.pointerType === 'touch' ? 35 : 0, easing: 'ease-out', fill: 'forwards' }) };
});
for (const type of ['pointerup', 'pointercancel', 'dragstart', 'pagehide']) addEventListener(type, release);

// ---- x-roll: a price whose changed digits roll to the new amount ----
const roll = (el, from, to) => {
    if (calm.matches || !from || from === to) {
        el.textContent = to;
        return;
    }
    const up = Number(to.replace(/\D/g, '')) > Number(from.replace(/\D/g, '')) ? 1 : -1;
    let last = null;
    el.replaceChildren(
        ...[...to].map((char, i) => {
            const old = from.at(i - to.length) ?? '';
            if (char === old) return char;
            const cell = document.createElement('span');
            const digit = document.createElement('span');
            cell.className = 'roll';
            cell.dataset.old = old;
            digit.textContent = char;
            cell.append(digit);
            queueMicrotask(() => {
                const delay = i * 18;
                last = play(digit, { transform: [`translateY(${up * 70}%)`, 'none'], opacity: [0, 1] }, 'pop', { delay, fill: 'backwards' });
                play(cell, { transform: ['none', `translateY(${up * -70}%)`], opacity: [1, 0] }, 'glide', { delay, duration: 260, fill: 'both', pseudoElement: '::before' });
            });
            return cell;
        }),
    );
    queueMicrotask(() => settled(last)?.then(() => el.textContent === to && (el.textContent = to)));
};

// ---- x-glide: the frame around the picked option slides to the next pick ----
const glide = (box) => {
    const spot = () => {
        const el = box.querySelector('[aria-pressed="true"]');
        return el && { el, x: el.offsetLeft, y: el.offsetTop };
    };
    let last = null;
    let frame = null;
    const watcher = new MutationObserver(() => {
        const next = spot();
        const from = last;
        last = next;
        if (!next || !from || calm.matches || (from.x === next.x && from.y === next.y)) return;
        frame?.remove();
        const mine = (frame = document.createElement('span'));
        frame.className = 'glide-frame';
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = `left:${next.x}px;top:${next.y}px;width:${next.el.offsetWidth}px;height:${next.el.offsetHeight}px;border-radius:${getComputedStyle(next.el).borderRadius}`;
        box.append(frame);
        box.dataset.gliding = 'on';
        settled(play(frame, { transform: [`translate(${from.x - next.x}px, ${from.y - next.y}px)`, 'none'] }))?.then(() => {
            if (frame !== mine) return;
            // The option takes its own frame back first, with its colour transition still off.
            box.dataset.gliding = 'end';
            requestAnimationFrame(() => requestAnimationFrame(() => {
                if (frame !== mine) return;
                mine.remove();
                delete box.dataset.gliding;
            }));
        });
    });
    // Alpine draws the options after this directive runs.
    queueMicrotask(() => (last = spot()));
    watcher.observe(box, { attributes: true, attributeFilter: ['aria-pressed'], childList: true, subtree: true });
    return () => watcher.disconnect();
};

// ---- swapPicture: the next picture is ready before the old one leaves ----
let turn = 0;

/** @param {number} way 1 from the right, -1 from the left, 0 in place (the same phone in another colour) */
window.swapPicture = async (images, url, way, commit) => {
    const mine = ++turn;
    const next = new Image();
    next.src = url;
    await Promise.race([next.decode().catch(() => {}), new Promise((done) => setTimeout(done, 600))]);
    if (mine !== turn) return;

    const img = images.find((image) => image?.offsetWidth);
    if (!img || calm.matches) return commit();

    const old = new Image();
    old.src = img.currentSrc;
    old.alt = '';
    old.className = img.className;
    old.style.cssText = `position:absolute;left:${img.offsetLeft}px;top:${img.offsetTop}px;width:${img.offsetWidth}px;height:${img.offsetHeight}px;pointer-events:none`;
    img.after(old);
    commit();
    await window.Alpine.nextTick();
    const away = (side) => (way ? `translateX(${side * way * 22}%) scale(.86)` : 'scale(.94)');
    play(img, { transform: [away(1), 'none'], opacity: [0, 1] });
    const leaving = play(old, { transform: ['none', way ? away(-1) : 'none'], opacity: [1, 0] }, 'glide', { duration: 320, fill: 'forwards' });
    settled(leaving).then(() => old.remove());
};

// ---- settle: a change of layout happens at once, and what it moved slides from where it was ----
window.settle = async (items, commit) => {
    const from = [...items].map((el) => el.getBoundingClientRect());
    commit();
    await window.Alpine.nextTick();
    const to = [...items].map((el) => el.getBoundingClientRect());
    [...items].forEach((el, i) => {
        const x = from[i].x + from[i].width / 2 - to[i].x - to[i].width / 2;
        if (x || from[i].width !== to[i].width) play(el, { transform: [`translateX(${x}px) scaleX(${from[i].width / to[i].width})`, 'none'] });
    });
};

// ---- x-sheet: pull a bottom sheet down by its handle to close it ----
const sheet = (handle, close) => {
    const panel = handle.parentElement;
    let start = null;
    handle.addEventListener('pointerdown', (event) => {
        start = { y: event.clientY, at: event.timeStamp };
        handle.setPointerCapture(event.pointerId);
    });
    handle.addEventListener('pointermove', (event) => {
        if (start) panel.style.transform = `translateY(${Math.max(0, event.clientY - start.y)}px)`;
    });
    const end = (event) => {
        if (!start) return;
        const pulled = Math.max(0, event.clientY - start.y);
        const speed = pulled / Math.max(1, event.timeStamp - start.at);
        start = null;
        panel.style.transform = '';
        if (event.type === 'pointerup' && (pulled > panel.offsetHeight / 3 || (speed > 0.6 && pulled > 24))) {
            settled(play(panel, { transform: [`translateY(${pulled}px)`, 'translateY(100%)'] }, 'glide', { duration: 240, fill: 'forwards' }))
                ?.then((animation) => setTimeout(() => animation?.cancel(), 400));
            close();
        } else if (pulled) {
            play(panel, { transform: [`translateY(${pulled}px)`, 'none'] });
        }
    };
    handle.addEventListener('pointerup', end);
    handle.addEventListener('pointercancel', end);
};

// ---- the cart count jumps when something was added on the page before ----
const cartCount = () => {
    const links = document.querySelectorAll('[data-cart-count]');
    if (!links.length) return;
    const count = Number(links[0].dataset.cartCount);
    let before = count;
    try {
        before = Number(sessionStorage.getItem('cartCount') ?? 0);
        sessionStorage.setItem('cartCount', String(count));
    } catch (e) {}
    if (count > before) links.forEach((link) => play(link.querySelector('span[aria-hidden]'), { scale: ['.2', '1.35', '1'] }, 'pop', { delay: 180, fill: 'backwards' }));
};

export default (Alpine) => {
    Alpine.directive('roll', (el, { expression }, { evaluateLater, effect }) => {
        const read = evaluateLater(expression);
        let shown = '';
        effect(() => read((value) => {
            roll(el, shown, String(value));
            shown = String(value);
        }));
    });
    Alpine.directive('glide', (el, _, { cleanup }) => cleanup(glide(el)));
    Alpine.directive('sheet', (el, { expression }, { evaluateLater }) => sheet(el, evaluateLater(expression)));
    cartCount();
};
