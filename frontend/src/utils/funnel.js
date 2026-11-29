// Contatori anonimi del percorso dei visitatori (visita, ruota, registrazione).
// Al server arriva solo il nome del passaggio e, per la visita, l'origine
// (instagram, google...): niente cookie, niente identificativi, niente dati personali.
// Ogni passaggio si conta una volta per scheda del browser (sessionStorage).
import { API_BASE } from "../service/api"
import { getAcquisition } from "./acquisition"

const PREFIX = "midalot_funnel_"

export function trackFunnel(event) {
  try {
    if (window.sessionStorage.getItem(PREFIX + event)) return
    window.sessionStorage.setItem(PREFIX + event, "1")
  } catch {
    // Archiviazione bloccata: si conta comunque, al massimo una volta in piu'.
  }

  const body = { event }
  if (event === "visita") {
    const source = getAcquisition()?.source
    if (source) body.source = source
  }

  try {
    fetch(`${API_BASE}/api/funnel`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(body),
      keepalive: true,
    }).catch(() => {})
  } catch {
    // Mai bloccare la pagina per un contatore.
  }
}
