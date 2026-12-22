// En-tête Ziyada (header/index.html.twig) : menu Catégories, panneau de recherche,
// tiroir mobile (<dialog> natif) et état « défilé » (is-scrolled).

const DESKTOP_QUERY = "(min-width: 992px)";

// ── Bascule générique : bouton aria-expanded + aria-controls → élément hidden ──

function setExpanded(button, panel, open) {
    button.setAttribute("aria-expanded", open ? "true" : "false");
    panel.hidden = !open;
}

// ── Menu Catégories (ordinateur) et sous-liste du tiroir ──────────────────────

function initDisclosures(root) {
    root.querySelectorAll("[data-zy-disclosure]").forEach((item) => {
        const button = item.querySelector("[aria-controls]");
        const panel = button && document.getElementById(button.getAttribute("aria-controls"));
        if (!panel) return;

        const isDropdown = !item.closest("[data-zy-drawer]");
        const close = () => setExpanded(button, panel, false);

        button.addEventListener("click", () => {
            setExpanded(button, panel, button.getAttribute("aria-expanded") !== "true");
        });

        // Le tiroir garde sa sous-liste ouverte ; le menu déroulant se ferme
        // à Échap, au clic à côté et quand le focus le quitte.
        if (!isDropdown) return;

        item.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && button.getAttribute("aria-expanded") === "true") {
                event.stopPropagation();
                close();
                button.focus();
            }
        });
        item.addEventListener("focusout", (event) => {
            if (event.relatedTarget && !item.contains(event.relatedTarget)) close();
        });
        document.addEventListener("click", (event) => {
            if (!item.contains(event.target)) close();
        });
    });
}

// ── Recherche : panneau sous l'en-tête ────────────────────────────────────────

function initSearchPanel(header) {
    const opener = header.querySelector("[data-zy-search-open]");
    const panel = header.querySelector("[data-zy-search]");
    const input = panel?.querySelector("input[name='term']");
    if (!opener || !panel || !input) return;

    const open = () => {
        setExpanded(opener, panel, true);
        input.focus();
    };
    const close = ({ restoreFocus = true } = {}) => {
        setExpanded(opener, panel, false);
        if (restoreFocus) opener.focus();
    };

    opener.addEventListener("click", () => {
        opener.getAttribute("aria-expanded") === "true" ? close() : open();
    });
    panel.querySelector("[data-zy-search-close]")?.addEventListener("click", () => close());

    // Échap ferme le panneau (search.js arrête l'événement tant que les suggestions sont ouvertes)
    panel.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            event.preventDefault();
            close();
        }
    });
}

// ── Tiroir mobile ─────────────────────────────────────────────────────────────

function initDrawer(header) {
    const opener = header.querySelector("[data-zy-drawer-open]");
    const drawer = document.querySelector("[data-zy-drawer]");
    if (!opener || !drawer || typeof drawer.showModal !== "function") return;

    opener.addEventListener("click", () => {
        drawer.showModal();
        opener.setAttribute("aria-expanded", "true");
    });

    drawer.querySelector("[data-zy-drawer-close]")?.addEventListener("click", () => drawer.close());

    // Clic sur le fond : la cible est le <dialog> lui-même, hors du rectangle du panneau
    drawer.addEventListener("click", (event) => {
        if (event.target !== drawer) return;
        const box = drawer.getBoundingClientRect();
        const inside = event.clientX >= box.left && event.clientX <= box.right
            && event.clientY >= box.top && event.clientY <= box.bottom;
        if (!inside) drawer.close();
    });

    // Échap (natif), bouton Fermer ou clic sur le fond : le focus revient au bouton menu
    drawer.addEventListener("close", () => {
        opener.setAttribute("aria-expanded", "false");
        opener.focus();
    });

    // Passage en affichage ordinateur : le tiroir n'a plus de bouton pour l'ouvrir
    window.matchMedia(DESKTOP_QUERY).addEventListener("change", (event) => {
        if (event.matches && drawer.open) drawer.close();
    });
}

// ── État « défilé » : filet, et fond crème pour la variante transparente ──────

function initScrollState(header) {
    const sentinel = document.querySelector("[data-zy-header-sentinel]");
    if (!sentinel || !("IntersectionObserver" in window)) return;

    new IntersectionObserver(([entry]) => {
        header.classList.toggle("is-scrolled", !entry.isIntersecting);
    }).observe(sentinel);
}

export function initHeader() {
    const header = document.querySelector("[data-zy-header]");
    if (!header) return;

    initDisclosures(header);
    initDisclosures(document.querySelector("[data-zy-drawer]") ?? document.createElement("div"));
    initSearchPanel(header);
    initDrawer(header);
    initScrollState(header);
}
