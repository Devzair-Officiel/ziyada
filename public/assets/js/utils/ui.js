import { showFlash } from "./flash.js";

export function formatPrice(price) {
  return Intl.NumberFormat("en-US", { style: "currency", currency: "EUR" }).format(price);
}

const EUROS_FR = new Intl.NumberFormat("fr-FR", { style: "currency", currency: "EUR" });

/** Montant en centimes entiers → « 12,50 € » */
export function formatCents(cents) {
  return EUROS_FR.format((Number(cents) || 0) / 100);
}

export function addFlashMessage(message, status = "success", durationMs = 5000) {
  try {
    const audio = new Audio("/assets/audios/success.wav");
    void audio.play();
  } catch {
    // ignore
  }

  showFlash(message, status, { duration: durationMs });
}
