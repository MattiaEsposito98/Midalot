import { Link } from "react-router-dom"
import css from "./MidalarioLive.module.css"

const TESTI = {
  open: "Iscriviti ora",
  closed: "Sta per iniziare",
  running: "In corso!",
}

/**
 * Voce della navbar che compare solo quando c'e' un Midalario attivo e porta
 * direttamente alla sua sala. `quiz` arriva da useMidalarioLive.
 */
export default function MidalarioLive({ quiz, className = "" }) {
  if (!quiz) return null

  return (
    <Link to={`/midalario/${quiz.id}`} className={`${css.pill} ${className}`} title={quiz.title}>
      <span className={css.dot} aria-hidden="true"></span>
      <i className="bi bi-broadcast"></i>
      <span className={css.text}>
        <strong>Midalario LIVE</strong>
        <small>{TESTI[quiz.status] || "Entra in sala"}</small>
      </span>
      <i className={`bi bi-arrow-right ${css.arrow}`}></i>
    </Link>
  )
}
