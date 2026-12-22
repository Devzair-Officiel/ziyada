import { fetchJson } from "../utils/fetch.js";
import { addFlashMessage, formatPrice } from "../utils/ui.js";

// ── Helpers ────────────────────────────────────────────────────────────────────

/** Extrait l'id produit depuis /cart/add/{id}/1 ou /cart/remove/{id}/1 */
function extractProductId(pathname) {
    const id = pathname.split("/").filter(Boolean)[2];
    return id && /^\d+$/.test(id) ? Number(id) : null;
}

function isCartPath(pathname) {
    return pathname.startsWith("/cart/add/") || pathname.startsWith("/cart/remove/");
}

function productImageSrc(product) {
    const file = product.image?.[0]?.filename;
    if (!file) return "";
    const base = file.replace(/\.[^.]+$/, "");
    return `/assets/images/products/${base}-thumb.webp`;
}

function productImageAlt(product) {
    return product.image?.[0]?.alt ?? "";
}

/** Bouton +1 ou icône "stock épuisé" */
function renderAddButton(productId, qty, stock) {
    const canAdd = Number.isFinite(stock) ? qty < stock : true;

    if (canAdd) {
        return `<a href="/cart/add/${productId}/1" class="plus" aria-label="Augmenter la quantité">+</a>`;
    }

    return `<span class="plus" title="Stock épuisé" aria-label="Stock épuisé" style="cursor:not-allowed;opacity:0.45;display:flex;align-items:center;justify-content:center;line-height:normal;">
                <svg class="icon" aria-hidden="true" style="width:16px;height:16px;"><use href="#icon-ban"></use></svg>
            </span>`;
}

// ── Ligne du tableau panier ────────────────────────────────────────────────────

function renderCartRow(item) {
    const { product, quantity, sub_total, taxe, sub_total_ht } = item;
    const qty   = Number(quantity ?? 0);
    const stock = product?.stock ?? null;
    const price = (product.isOnSale ? product.soldePrice : product.regularPrice) ?? 0;

    return `
        <tr>
            <td class="product-thumbnail">
                <a href="/produits/${product.slug ?? ""}">
                    <img width="50" height="50" alt="${productImageAlt(product)}" src="${productImageSrc(product)}" loading="lazy" decoding="async">
                </a>
            </td>
            <td data-title="Produit" class="product-title">
                <span>${product.title ?? ""}</span>
            </td>
            <td data-title="Prix" class="product-price">
                ${formatPrice(price / 100)}
            </td>
            <td data-title="Quantité" class="product-quantity">
                <div class="quantity">
                    <a href="/cart/remove/${product.id}/1" class="minus" aria-label="Diminuer la quantité">−</a>
                    <input type="text" name="quantity" value="${qty}" title="Qty" size="4" class="qty">
                    ${renderAddButton(product.id, qty, stock)}
                </div>
            </td>
            <td data-title="Taxe"     class="product-subtotal">${formatPrice((taxe        ?? 0) / 100)}</td>
            <td data-title="Total HT" class="product-subtotal">${formatPrice((sub_total_ht ?? 0) / 100)}</td>
            <td data-title="Total TTC" class="product-subtotal">${formatPrice((sub_total   ?? 0) / 100)}</td>
            <td data-title="Supprimer" class="product-remove">
                <a href="/cart/remove/${product.id}/${qty}" aria-label="Supprimer du panier">
                    <svg class="icon" aria-hidden="true"><use href="#icon-trash"></use></svg>
                </a>
            </td>
        </tr>
    `;
}

// ── Gestion des clics (délégation sur document) ───────────────────────────────

export function initCart() {
    document.addEventListener("click", onDocumentClick, { passive: false });
}

async function onDocumentClick(event) {
    const link = event.target.closest("a");
    if (!link) return;

    let url;
    try {
        url = new URL(link.href, window.location.origin);
    } catch {
        return;
    }

    if (!isCartPath(url.pathname)) return;

    event.preventDefault();
    await handleCartRequest(url);
}

/** Appelle une route /cart/add|remove (URL), affiche le message et met à jour le panier affiché */
export async function handleCartRequest(url) {
    let cart;
    try {
        cart = await fetchJson(url.toString());
    } catch (e) {
        console.error("[Cart] Erreur requête :", e);
        addFlashMessage(e?.message ?? "Erreur panier", "danger");
        return;
    }

    const isAdd    = url.pathname.startsWith("/cart/add/");
    const isRemove = url.pathname.startsWith("/cart/remove/");

    if (isAdd) {
        // Vérifie le stock réel du produit avant d'afficher le message
        const productId = extractProductId(url.pathname);
        const product   = productId ? await fetchJson(`/product/get/${productId}`).catch(() => null) : null;

        if (product && typeof product.stock === "number" && product.stock <= 0 && cart?.error) {
            addFlashMessage(cart.error, "danger");
        } else {
            addFlashMessage("Ajouté au panier !");
        }
    } else if (isRemove) {
        addFlashMessage("Supprimé du panier !", "danger");
    }

    displayCart(cart);
    await updateHeaderCart(cart);
}

// ── Affichage ─────────────────────────────────────────────────────────────────

/** Met à jour le tableau panier (page /cart) */
export function displayCart(cart) {
    if (!cart) return;

    const tbody = document.querySelector(".shop_cart_table tbody");
    if (!tbody) return;

    tbody.innerHTML = (cart.items ?? []).map(renderCartRow).join("");

    setText(".cart_sub_total_ht_amount", formatPrice((cart.sub_total_ht ?? 0) / 100));
    setText(".cart_sub_total_taxe_amount", formatPrice((cart.taxe ?? 0) / 100));
    setText(".cart_total_amount", formatPrice((cart.sub_total ?? 0) / 100));
}

/**
 * Met à jour la pastille et le libellé du lien panier de l'en-tête, puis émet
 * « zy:cart-updated » (detail : le panier) pour le mini-panier (modules/mini-cart.js).
 */
export async function updateHeaderCart(cart = null) {
    if (!cart) {
        try {
            cart = await fetchJson("/cart/get");
        } catch (e) {
            console.error("[Cart] Impossible de charger le panier de l'en-tête :", e);
            return;
        }
    }

    const count = Number(cart?.cart_count ?? 0);
    const label = count > 0 ? `Panier, ${count} article${count > 1 ? "s" : ""}` : "Panier, vide";

    document.querySelectorAll("[data-zy-cart-link]").forEach((link) => link.setAttribute("aria-label", label));
    document.querySelectorAll("[data-zy-cart-count]").forEach((badge) => {
        badge.textContent = count > 99 ? "99+" : String(count);
        badge.hidden = count <= 0;
    });

    document.dispatchEvent(new CustomEvent("zy:cart-updated", { detail: cart }));
}

// ── Utilitaire local ──────────────────────────────────────────────────────────

function setText(selector, value) {
    const el = document.querySelector(selector);
    if (el) el.textContent = value;
}
