import { useEffect, useRef } from "react"
import { API_BASE } from "../../service/api"

/**
 * Invio "spara e dimentica": nessuna attesa, nessuno stato React, errori
 * ignorati. keepalive fa partire la richiesta anche se il telefono mette la
 * pagina in pausa subito dopo il cambio di app.
 */
function invia(id, body) {
  try {
    const token = localStorage.getItem("token")

    fetch(`${API_BASE}/api/midalario/quizzes/${id}/focus`, {
      method: "POST",
      keepalive: true,
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      body: JSON.stringify(body),
    }).catch(() => {})
  } catch {
    // mai disturbare la partita
  }
}

/**
 * Registra quando il giocatore lascia la pagina del Midalario in corso
 * (altra app o scheda, schermo spento, finestra che perde il focus) e quanto
 * resta fuori. Serve solo all'admin per capire cosa succede durante la
 * partita: non cambia nulla del gioco e il giocatore non vede niente.
 */
export default function useFocusTracking(id, attivo) {
  const fuoriRef = useRef(null)

  useEffect(() => {
    if (!attivo) return undefined

    const esci = (kind) => {
      if (fuoriRef.current) {
        // Gia' fuori per un "blur": se ora la pagina si nasconde e' un cambio app.
        if (kind === "hidden") fuoriRef.current.kind = "hidden"
        return
      }

      fuoriRef.current = { da: Date.now(), kind }
      invia(id, { event: "leave", kind })
    }

    const rientra = () => {
      const fuori = fuoriRef.current
      if (!fuori || document.visibilityState === "hidden") return

      fuoriRef.current = null
      invia(id, { event: "return", kind: fuori.kind, away_ms: Math.max(0, Date.now() - fuori.da) })
    }

    const suVisibilita = () => (document.visibilityState === "hidden" ? esci("hidden") : rientra())
    const suBlur = () => esci("blur")

    document.addEventListener("visibilitychange", suVisibilita)
    window.addEventListener("blur", suBlur)
    window.addEventListener("focus", rientra)

    return () => {
      document.removeEventListener("visibilitychange", suVisibilita)
      window.removeEventListener("blur", suBlur)
      window.removeEventListener("focus", rientra)
    }
  }, [id, attivo])
}
