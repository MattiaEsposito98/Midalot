import { useNavigate } from "react-router-dom"

/** Uscita dalla partita sul telefono, dove durante le domande il menu e' nascosto (index.css). */
function PlayExit({ to }) {
  const navigate = useNavigate()

  function exit() {
    if (window.confirm("Vuoi uscire dalla partita? Il tempo continua a scorrere.")) navigate(to)
  }

  return (
    <button type="button" className="play-exit" onClick={exit} aria-label="Esci dalla partita">
      <i className="bi bi-chevron-left" aria-hidden="true"></i>
    </button>
  )
}

export default PlayExit
