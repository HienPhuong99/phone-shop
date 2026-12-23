import Alpine from 'alpinejs';
import motion from './motion';

window.Alpine = Alpine;
motion(Alpine);

/**
 * Cross-page "so sánh" (compare) selection. Backed by localStorage so it
 * survives navigation without a server round trip — product cards toggle
 * membership, the floating compare bar (layouts/shop.blade.php) reads it.
 * Capped at 3, matching CompareController::MAX_COMPARE.
 */
Alpine.store('compare', {
    items: [],
    max: 3,

    init() {
        try {
            this.items = JSON.parse(localStorage.getItem('compareList') || '[]');
        } catch (e) {
            this.items = [];
        }
    },

    persist() {
        try {
            localStorage.setItem('compareList', JSON.stringify(this.items));
        } catch (e) {}
    },

    notice: '',
    noticeTimer: null,

    has(slug) {
        return this.items.some((item) => item.slug === slug);
    },

    toggle(product) {
        if (this.has(product.slug)) {
            this.items = this.items.filter((item) => item.slug !== product.slug);
        } else {
            if (this.items.length >= this.max) {
                // Say why the 4th click does nothing instead of silently ignoring it.
                this.notice = `Chỉ so sánh tối đa ${this.max} sản phẩm.`;
                clearTimeout(this.noticeTimer);
                this.noticeTimer = setTimeout(() => (this.notice = ''), 4000);
                return;
            }
            this.items = [...this.items, product];
        }
        this.persist();
    },

    remove(slug) {
        this.items = this.items.filter((item) => item.slug !== slug);
        this.persist();
    },

    // Drops picks the shop no longer sells: asked for, not shown.
    forget(slugs) {
        this.items = this.items.filter((item) => !slugs.includes(item.slug));
        this.persist();
    },

    clear() {
        this.items = [];
        this.persist();
    },

    get slugsQuery() {
        return this.items.map((item) => item.slug).join(',');
    },
});

// On a slow phone network a second tap re-sends a POST: the same photo added
// twice, a cart line +2, a coupon/brand "already exists". Every POST form sends
// once and its button shows it is working. Unlocked again when the page returns
// from history, and after a while in case the load was stopped (no event fires).
const unlockForm = (form) => {
    delete form.dataset.sending;
    form.querySelectorAll("button[aria-busy=true]").forEach((button) => {
        button.removeAttribute("aria-busy");
        button.style.opacity = "";
        if (button.dataset.label) button.textContent = button.dataset.label;
    });
};

document.addEventListener("submit", (event) => {
    const form = event.target;
    if (event.defaultPrevented || form.method !== "post") return;
    if (form.dataset.sending) {
        event.preventDefault();
        return;
    }
    const upload = form.enctype === "multipart/form-data";
    form.dataset.sending = "1";
    form.querySelectorAll("button[type=submit]").forEach((button) => {
        button.setAttribute("aria-busy", "true");
        button.style.opacity = "0.6";
        const busyLabel = button.dataset.busyLabel || (upload ? "Đang tải lên…" : "");
        if (busyLabel && button.children.length === 0) {
            button.dataset.label = button.textContent;
            button.textContent = busyLabel;
        }
    });
    setTimeout(() => unlockForm(form), upload ? 60000 : 10000);
});

window.addEventListener("pageshow", (event) => {
    if (event.persisted) document.querySelectorAll("form[data-sending]").forEach(unlockForm);
});

Alpine.start();
