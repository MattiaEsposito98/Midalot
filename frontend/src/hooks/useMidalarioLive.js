import { useEffect, useState } from "react"
import api from "../service/api"

const REFRESH_MS = 20000

// Midalario attivo in questo momento (iscrizioni aperte, chiuse o in corso),
// oppure null. Rotta pubblica, la stessa del banner in Home.
export function useMidalarioLive(enabled) {
  const [quiz, setQuiz] = useState(null)

  useEffect(() => {
    if (!enabled) return undefined

    let cancelled = false

    const load = () => {
      api
        .get("/midalario/announcement")
        .then((res) => {
          if (!cancelled) setQuiz(res.data.quiz || null)
        })
        .catch(() => {})
    }

    load()
    const timer = setInterval(load, REFRESH_MS)

    return () => {
      cancelled = true
      clearInterval(timer)
    }
  }, [enabled])

  return enabled ? quiz : null
}
