import { useEffect, useRef, useState } from "react"
import { useAuth } from "../../context/useAuth"
import api from "../../service/api"
import { logError } from "../../utils/logger"
import { DIMORA_URL, closeHere, isClosedHere, trackPromo, trackSeenOnce } from "./promo"
import villa from "./villa.webp"
import css from "./DimoraBanner.module.css"

function DimoraBanner() {
  const { user, token } = useAuth()
  const isLoggedIn = !!(user && token)
  const [closed, setClosed] = useState(isClosedHere)
  // Per chi e' collegato decide il server: se l'ha nascosto dal telefono non torna sul computer.
  const [checked, setChecked] = useState(false)
  const ref = useRef(null)

  useEffect(() => {
    if (!isLoggedIn || closed) return

    let active = true
    api.get("/promo/dimora3d")
      .then((res) => {
        if (!active) return
        // Non si salva nel browser: la scadenza e' quella del server, qui ripartirebbe da oggi.
        if (res.data.closed) setClosed(true)
        setChecked(true)
      })
      .catch((err) => logError(err))

    return () => {
      active = false
    }
  }, [isLoggedIn, closed])

  const visible = !closed && (!isLoggedIn || checked)

  // "Visto" solo quando almeno meta' annuncio e' davvero sullo schermo.
  useEffect(() => {
    if (!visible || !ref.current) return

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (!entry.isIntersecting) return
        trackSeenOnce()
        observer.disconnect()
      },
      { threshold: 0.5 }
    )
    observer.observe(ref.current)

    return () => observer.disconnect()
  }, [visible])

  function hide() {
    closeHere()
    setClosed(true)
    trackPromo("chiusa")
  }

  if (!visible) return null

  return (
    <aside ref={ref} className={`container ${css.banner}`} aria-label="Annuncio: Dimora3D, un nostro progetto">
      {/* Niente "noreferrer": Dimora3D deve poter leggere che si arriva da Midalot. */}
      <a
        href={DIMORA_URL}
        target="_blank"
        rel="noopener"
        className={css.card}
        onClick={() => trackPromo("click")}
        onAuxClick={(e) => e.button === 1 && trackPromo("click")}
      >
        <span className={css.logo}>
          Dimora<span>3D</span>
        </span>
        {/* Il modellino della villa d'esempio, dalla home di Dimora3D (plastico-1600.webp, ritagliato). */}
        <img src={villa} alt="" width="360" height="372" className={css.villa} />
        <span className={css.text}>Il tuo spazio in 3D, anche dentro i muri</span>
        <span className={css.cta}>Scopri</span>
      </a>

      <div className={css.foot}>
        <span>Annuncio</span>
        <button type="button" onClick={hide} aria-label="Nascondi l'annuncio di Dimora3D">
          Nascondi
        </button>
      </div>
    </aside>
  )
}

export default DimoraBanner
