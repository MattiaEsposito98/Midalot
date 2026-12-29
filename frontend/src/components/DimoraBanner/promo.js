// Annuncio di Dimora3D (nostro progetto) in Home.
import { API_BASE } from "../../service/api"

// Si va all'indirizzo finale e non a www.dimora3d.it: quel dominio oggi rimanda qui, ma nel
// passaggio perde i parametri e Dimora3D non saprebbe che la visita arriva da Midalot.
// Quando dimora3d.it avra' il suo hosting basta cambiare l'indirizzo.
export const DIMORA_URL =
  "https://www.flbeauty.it/dimora3d/?utm_source=midalot&utm_medium=banner&utm_campaign=home"

const CLOSED_KEY = "dimora3dBannerClosed"
const SEEN_KEY = "midalot_dimora3d_vista"

export function isClosedHere() {
  try {
    return localStorage.getItem(CLOSED_KEY) === "1"
  } catch {
    return false
  }
}

export function closeHere() {
  try {
    localStorage.setItem(CLOSED_KEY, "1")
  } catch {
    // Memoria del browser non disponibile: resta chiuso fino al ricaricamento.
  }
}

/** Avvisa il server (visto, click, nascosto). Se fallisce, pazienza: la pagina non si blocca. */
export function trackPromo(event) {
  const token = localStorage.getItem("token")

  fetch(`${API_BASE}/api/promo/dimora3d`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      ...(token && { Authorization: `Bearer ${token}` }),
    },
    body: JSON.stringify({ event }),
    keepalive: true,
  }).catch(() => {})
}

/** "Visto" si conta una volta per scheda del browser, come gli altri passaggi del percorso. */
export function trackSeenOnce() {
  try {
    if (sessionStorage.getItem(SEEN_KEY)) return
    sessionStorage.setItem(SEEN_KEY, "1")
  } catch {
    // Archiviazione bloccata: si conta comunque.
  }
  trackPromo("vista")
}
