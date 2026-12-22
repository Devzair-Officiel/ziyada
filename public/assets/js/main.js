import { initCompare } from "./modules/compare.js";
import { displayWishlist, initWishlist } from "./modules/wishlist.js";
import { initCart, displayCart, updateHeaderCart } from "./modules/cart.js";
import { initSearch } from "./modules/search.js";
import { initHeader } from "./modules/header.js";
import { initMiniCart } from "./modules/mini-cart.js";
import { initCookieConsent, reopenCookieConsent } from "./modules/cookie-consent.js";

function safeJsonParse(value, fallback = null) {
  if (!value || typeof value !== "string") return fallback;
  try {
    return JSON.parse(value);
  } catch {
    return fallback;
  }
}

// Exposer globalement pour le lien "Gérer mes cookies" du footer
window.reopenCookieConsent = reopenCookieConsent;

// En-tête utilisable dès l'analyse du document (module différé), sans attendre les images
initHeader();
initMiniCart();

window.addEventListener("load", async () => {
  initCart();
  initCompare();
  initWishlist();
  initSearch();
  initCookieConsent();

  // Wishlist dataset
  const wishlistContainer = document.querySelector(".wishlist_content");
  if (wishlistContainer) {
    const wishlist = safeJsonParse(wishlistContainer.dataset?.wishlist, []);
    displayWishlist(Array.isArray(wishlist) ? wishlist : []);
  }

  // Cart dataset
  const cartContainer = document.querySelector(".cart_content, .nide-cart-page");
  const cart = safeJsonParse(cartContainer?.dataset?.cart, null);

  displayCart(cart);
  await updateHeaderCart(cart);
});
