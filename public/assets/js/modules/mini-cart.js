// Mini-panier de l'en-tête (header/index.html.twig, [data-zy-minicart]) : aperçu du panier sous
// l'icône, au survol à la souris (délais d'ouverture et de fermeture) ou au focus clavier, seulement
// avec (hover: hover) and (pointer: fine). Ailleurs, l'icône reste un simple lien vers /cart.
// Données : événement « zy:cart-updated » émis par cart.js (aucune requête en plus).
// − / + / corbeille : mêmes routes que le reste du site, via handleCartRequest (message et son compris).
// WCAG 1.4.13 : fermable (Échap), survolable (pas de trou entre l'icône et le panneau), persistant.

import { handleCartRequest } from "./cart.js";
import { escapeHtml } from "../utils/html.js";
import { formatCents } from "../utils/ui.js";

const POINTER_QUERY = "(hover: hover) and (pointer: fine)";
const OPEN_DELAY_MS = 150;
const CLOSE_DELAY_MS = 300;
const PLACEHOLDER_SRC = "/assets/images/placeholder.png";

// ── Rendu d'une ligne ─────────────────────────────────────────────────────────

/** Miniature WebP de la première image du produit, sinon l'image de repli */
function thumbSrc(product) {
    const image = (product.image ?? []).find((media) => media?.type === "image" && media.filename);
    if (!image) return PLACEHOLDER_SRC;
    return `/assets/images/products/${image.filename.replace(/\.[^.]+$/, "")}-thumb.webp`;
}

function renderItem(item) {
    const product = item.product ?? {};
    const id = Number(product.id);
    const qty = Number(item.quantity ?? 0);
    const title = escapeHtml(product.title ?? "");
    const atStockLimit = typeof product.stock === "number" && qty >= product.stock;

    return `
        <li class="zy-minicart__item" data-product-id="${id}" data-quantity="${qty}">
            <img class="zy-minicart__thumb" src="${escapeHtml(thumbSrc(product))}" alt="" width="56" height="56" loading="lazy" decoding="async">
            <a class="zy-minicart__name" href="/produits/${escapeHtml(product.slug ?? "")}">${title}</a>
            <p class="zy-minicart__price">${formatCents(item.sub_total)}</p>
            <div class="zy-minicart__qty">
                <button type="button" class="zy-minicart__step" data-zy-cart-action="remove" aria-label="Diminuer la quantité de ${title}"><span aria-hidden="true">−</span></button>
                <span class="zy-minicart__count"><span class="visually-hidden">Quantité : </span>${qty}</span>
                <button type="button" class="zy-minicart__step" data-zy-cart-action="add" aria-label="Augmenter la quantité de ${title}"${atStockLimit ? ' disabled title="Stock maximal atteint"' : ""}><span aria-hidden="true">+</span></button>
            </div>
            <button type="button" class="zy-minicart__remove" data-zy-cart-action="delete" aria-label="Retirer ${title} du panier">
                <svg class="icon" aria-hidden="true"><use href="#icon-trash"></use></svg>
            </button>
        </li>
    `;
}

// ── Panneau ───────────────────────────────────────────────────────────────────

export function initMiniCart() {
    const root = document.querySelector("[data-zy-minicart]");
    const link = root?.querySelector("[data-zy-cart-link]");
    const panel = root?.querySelector("[data-zy-minicart-panel]");
    const list = panel?.querySelector("[data-zy-minicart-list]");
    const footer = panel?.querySelector("[data-zy-minicart-footer]");
    const empty = panel?.querySelector("[data-zy-minicart-empty]");
    if (!link || !panel || !list || !footer || !empty) return;

    const media = window.matchMedia(POINTER_QUERY);
    let cart = null;         // dernier panier reçu ; le panneau ne s'ouvre pas avant
    let hovered = false;     // pointeur sur l'icône ou le panneau
    let dismissed = false;   // fermé par Échap : pas de réouverture avant que le pointeur ne sorte
    let skipNextFocus = false; // focus rendu à l'icône après Échap : ne rouvre pas
    let pending = false;     // une action − / + / corbeille est en cours
    let openTimer = null;
    let closeTimer = null;

    const isOpen = () => !panel.hidden;
    const clearTimers = () => {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
    };
    const setOpen = (open) => {
        clearTimers();
        if (open && (!media.matches || cart === null)) return;
        panel.hidden = !open;
        link.setAttribute("aria-expanded", open ? "true" : "false");
    };
    const keyboardFocusInside = () => {
        const active = document.activeElement;
        return active !== null && root.contains(active) && active.matches(":focus-visible");
    };

    // aria-controls / aria-expanded seulement quand le panneau peut s'ouvrir
    const syncEnabled = () => {
        if (media.matches) {
            link.setAttribute("aria-controls", panel.id);
            link.setAttribute("aria-expanded", isOpen() ? "true" : "false");
        } else {
            clearTimers();
            panel.hidden = true;
            link.removeAttribute("aria-controls");
            link.removeAttribute("aria-expanded");
        }
    };
    syncEnabled();
    media.addEventListener("change", syncEnabled);

    // ── Souris : délais d'ouverture et de fermeture ; le panneau est dans root (pas de trou) ──

    root.addEventListener("pointerenter", (event) => {
        if (event.pointerType !== "mouse" || !media.matches) return;
        hovered = true;
        clearTimeout(closeTimer);
        if (!isOpen() && !dismissed) openTimer = setTimeout(() => setOpen(true), OPEN_DELAY_MS);
    });
    root.addEventListener("pointerleave", (event) => {
        if (event.pointerType !== "mouse") return;
        hovered = false;
        dismissed = false;
        clearTimeout(openTimer);
        if (isOpen() && !keyboardFocusInside()) closeTimer = setTimeout(() => setOpen(false), CLOSE_DELAY_MS);
    });

    // ── Clavier : ouverture au focus de l'icône (pas au clic), fermeture quand le focus sort ──

    link.addEventListener("focus", () => {
        if (skipNextFocus) {
            skipNextFocus = false;
            return;
        }
        if (link.matches(":focus-visible")) setOpen(true);
    });
    root.addEventListener("focusout", (event) => {
        if (event.relatedTarget && !root.contains(event.relatedTarget) && !hovered) setOpen(false);
    });

    // Échap ferme le panneau, même ouvert au survol ; le focus revient à l'icône s'il était dedans
    document.addEventListener("keydown", (event) => {
        if (event.key !== "Escape" || !isOpen()) return;
        const active = document.activeElement;
        setOpen(false);
        dismissed = hovered;
        if (active && root.contains(active) && active !== link) {
            skipNextFocus = true;
            link.focus();
        }
    });

    document.addEventListener("click", (event) => {
        if (isOpen() && !root.contains(event.target)) setOpen(false);
    });

    // ── Rendu ──

    // Miniature absente du disque : image de repli (l'événement « error » ne remonte pas)
    list.addEventListener("error", (event) => {
        const img = event.target;
        if (img instanceof HTMLImageElement && !img.src.endsWith(PLACEHOLDER_SRC)) img.src = PLACEHOLDER_SRC;
    }, true);

    const setAmount = (selector, cents) => {
        const el = footer.querySelector(selector);
        if (el) el.textContent = formatCents(cents);
    };

    document.addEventListener("zy:cart-updated", (event) => {
        cart = event.detail ?? null;
        const items = Array.isArray(cart?.items) ? cart.items : [];
        const isEmpty = items.length === 0;

        list.innerHTML = items.map(renderItem).join("");
        list.hidden = isEmpty;
        footer.hidden = isEmpty;
        empty.hidden = !isEmpty;

        setAmount("[data-zy-minicart-ht]", cart?.sub_total_ht);
        setAmount("[data-zy-minicart-tax]", cart?.taxe);
        setAmount("[data-zy-minicart-ttc]", cart?.sub_total);
    });

    // ── Actions − / + / corbeille ──

    /** Après le re-rendu : même bouton de la même ligne, sinon ligne suivante, sinon « Voir le panier » */
    const restoreFocus = (productId, action, index) => {
        if (!isOpen()) return;
        const usable = (el) => el instanceof HTMLElement && !el.disabled && el.getClientRects().length > 0;
        const items = [...list.children];
        const item = items.find((li) => li.dataset.productId === productId);
        const candidates = [];

        if (item) {
            candidates.push(item.querySelector(`[data-zy-cart-action="${action}"]`), ...item.querySelectorAll("button"));
        } else if (items.length > 0) {
            const next = items[Math.min(index, items.length - 1)];
            candidates.push(next.querySelector(`[data-zy-cart-action="${action}"]`), ...next.querySelectorAll("button"));
        }
        candidates.push(footer.querySelector("a"), empty.querySelector("a"));

        candidates.find(usable)?.focus();
    };

    list.addEventListener("click", async (event) => {
        const button = event.target.closest("button[data-zy-cart-action]");
        const item = button?.closest("[data-product-id]");
        if (!button || !item || button.disabled || pending) return;

        const productId = item.dataset.productId ?? "";
        const action = button.dataset.zyCartAction;
        if (!/^\d+$/.test(productId)) return;

        const count = action === "delete" ? Math.max(1, Number(item.dataset.quantity) || 1) : 1;
        const url = new URL(`/cart/${action === "add" ? "add" : "remove"}/${productId}/${count}`, window.location.origin);
        const index = [...list.children].indexOf(item);

        pending = true;
        button.setAttribute("aria-disabled", "true");
        list.setAttribute("aria-busy", "true");
        try {
            await handleCartRequest(url);
        } finally {
            pending = false;
            button.removeAttribute("aria-disabled");
            list.removeAttribute("aria-busy");
        }

        // Le re-rendu a retiré le bouton (focus sur <body>) : on le replace, sans voler un focus déplacé ailleurs
        const active = document.activeElement;
        if (active === null || active === document.body || active === button) restoreFocus(productId, action, index);
    });
}
