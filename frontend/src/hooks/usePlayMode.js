import { useCallback, useLayoutEffect, useRef } from "react"

// Un tocco nei primi istanti di una domanda nuova non puo' essere una risposta letta:
// era diretto alla domanda di prima, sparita sotto il dito (successo nel Midalario del
// 27/12/2026 a chi aveva la connessione bloccata da qualche secondo).
const TAP_GUARD_MS = 400

// Deve coincidere con le regole "telefono" di index.css e dei CSS delle schermate di gioco.
const PHONE = "(max-width: 767px), (max-height: 500px)"

/**
 * Schermata di gioco con una domanda a tempo. Con una domanda aperta (questionKey diverso
 * da null) mette la classe "play-mode" sul body: sul telefono index.css nasconde il menu e
 * gli avvisi, cosi' domanda e risposte stanno nello schermo. A ogni domanda si riparte
 * dall'alto. Restituisce tooSoon(): true se il tocco arriva troppo presto per essere vero.
 */
export function usePlayMode(questionKey) {
  const playing = questionKey !== null && questionKey !== undefined
  const shownAtRef = useRef(0)

  useLayoutEffect(() => {
    if (!playing) return undefined

    document.body.classList.add("play-mode")
    return () => document.body.classList.remove("play-mode")
  }, [playing])

  useLayoutEffect(() => {
    if (!playing) return

    shownAtRef.current = performance.now()
    if (window.matchMedia(PHONE).matches) window.scrollTo({ top: 0, behavior: "instant" })
  }, [playing, questionKey])

  return useCallback(() => performance.now() - shownAtRef.current < TAP_GUARD_MS, [])
}

/** Risposte tutte cortissime ("1", "Vero", "1997"): sul telefono stanno su due colonne. */
export function hasShortAnswers(answers) {
  return answers.length > 0 && answers.every((a) => String(a.answer_text ?? "").length <= 10)
}
