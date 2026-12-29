import { useEffect, useMemo, useRef, useState } from "react"
import { Link, useParams } from "react-router-dom"
import styles from "./MidalarioRoom.module.css"
import api from "../../service/api"
import { logError } from "../../utils/logger"
import { formatQuizScore } from "../../utils/quizScore"
import QuestionAudio from "../../components/QuestionAudio/QuestionAudio"
import XpGain from "../../components/XpGain/XpGain"
import useFocusTracking from "./useFocusTracking"
import PlayExit from "../../components/PlayExit/PlayExit"
import { usePlayMode, hasShortAnswers } from "../../hooks/usePlayMode"

const POLL_INTERVAL_MS = 2000
const TICK_INTERVAL_MS = 250

// Rete lenta: finche' una richiesta e' in viaggio non se ne accodano altre, che arriverebbero
// tutte insieme allo sblocco. Oltre questo tempo si riprova comunque.
const STALLED_REQUEST_MS = 4000
const REQUEST_TIMEOUT_MS = 8000
// Da quanto non arriva una risposta prima di avvisare il giocatore.
const SLOW_WARNING_MS = 3500
// Una risposta cosi' lenta non dice che ore sono sul server: l'orologio resta quello di prima.
const MAX_CLOCK_RTT_MS = 1500
// Il server accetta ancora una risposta per 1,5 s dopo la scadenza (LATE_GRACE_MS): poco prima
// i pulsanti si chiudono, cosi' il tocco non viene rifiutato ne' finisce sulla domanda dopo.
const ANSWER_CLOSE_MS = 900

function shuffleArray(array) {
  const copy = [...array]

  for (let i = copy.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [copy[i], copy[j]] = [copy[j], copy[i]]
  }

  return copy
}

function formatSeconds(seconds) {
  return `${Math.max(0, seconds)}s`
}

/** "1 g 03:12:45" quando manca tanto, "03:12" quando manca poco. */
function formatAttesa(ms) {
  const totale = Math.max(0, Math.floor(ms / 1000))
  const giorni = Math.floor(totale / 86400)
  const ore = Math.floor((totale % 86400) / 3600)
  const minuti = Math.floor((totale % 3600) / 60)
  const secondi = totale % 60
  const dueCifre = (n) => String(n).padStart(2, "0")

  if (giorni > 0) return `${giorni}g ${dueCifre(ore)}:${dueCifre(minuti)}:${dueCifre(secondi)}`
  if (ore > 0) return `${dueCifre(ore)}:${dueCifre(minuti)}:${dueCifre(secondi)}`

  return `${dueCifre(minuti)}:${dueCifre(secondi)}`
}

/**
 * Breve segnale acustico generato al volo, senza file audio da caricare.
 * Se il browser blocca l'audio (nessuna interazione dell'utente, scheda in
 * background, permessi) fallisce in silenzio: e' un di piu', non deve mai
 * rompere la partita.
 */
function suona(frequenza, durataMs) {
  try {
    const Ctx = window.AudioContext || window.webkitAudioContext
    if (!Ctx) return

    const ctx = new Ctx()
    const oscillatore = ctx.createOscillator()
    const volume = ctx.createGain()

    oscillatore.frequency.value = frequenza
    oscillatore.type = "sine"
    volume.gain.setValueAtTime(0.25, ctx.currentTime)
    volume.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + durataMs / 1000)

    oscillatore.connect(volume)
    volume.connect(ctx.destination)
    oscillatore.start()
    oscillatore.stop(ctx.currentTime + durataMs / 1000)
    oscillatore.onended = () => ctx.close()
  } catch {
    // audio non disponibile: si prosegue senza
  }
}

function MidalarioRoom() {
  const { id } = useParams()

  const [status, setStatus] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState("")
  const [joining, setJoining] = useState(false)
  const [selectedAnswerId, setSelectedAnswerId] = useState(null)
  // Domanda la cui risposta e' in viaggio: se la rete e' bloccata, la domanda dopo resta giocabile.
  const [submittingId, setSubmittingId] = useState(null)
  const [answeredQuestionId, setAnsweredQuestionId] = useState(null)
  const [answerError, setAnswerError] = useState("")
  const [, forceTick] = useState(0)

  const serverOffsetRef = useRef(0)
  // Istante locale in cui scatta la prima domanda, ricavato dal server.
  // Serve a far scorrere il "3, 2, 1" fluido tra un sondaggio e l'altro.
  const partenzaRef = useRef(null)
  const ultimoBipRef = useRef(null)
  const richiesteRef = useRef({ ultima: 0, applicata: 0, inViaggioDa: null })
  const orologioPresoRef = useRef(false)
  const ultimaRispostaRef = useRef(null)
  const openQuestionRef = useRef(null)

  async function fetchStatus({ subito = false } = {}) {
    const richieste = richiesteRef.current
    const inviataAlle = Date.now()

    if (!subito && richieste.inViaggioDa !== null && inviataAlle - richieste.inViaggioDa < STALLED_REQUEST_MS) return

    const numero = ++richieste.ultima
    richieste.inViaggioDa = inviataAlle

    try {
      const res = await api.get(`/midalario/quizzes/${id}/status`, { timeout: REQUEST_TIMEOUT_MS })
      const ricevutaAlle = Date.now()

      // Risposta vecchia arrivata dopo una piu' nuova: riporterebbe indietro la domanda.
      if (numero < richieste.applicata) return
      richieste.applicata = numero
      ultimaRispostaRef.current = ricevutaAlle

      // server_time e' stato scritto a meta' strada fra invio e ricezione:
      // confrontarlo con l'istante di ricezione lascerebbe l'orologio indietro
      // della latenza, e il timer mostrerebbe tempo che sul server non c'e' piu'.
      if (!orologioPresoRef.current || ricevutaAlle - inviataAlle <= MAX_CLOCK_RTT_MS) {
        orologioPresoRef.current = true
        serverOffsetRef.current = new Date(res.data.server_time).getTime() - (inviataAlle + ricevutaAlle) / 2
      }

      // Il server dice quanto manca al via: lo si fissa su un istante locale,
      // cosi' il conto alla rovescia scorre anche tra un sondaggio e l'altro.
      if (typeof res.data.starting_in_ms === "number") {
        partenzaRef.current = Date.now() + res.data.starting_in_ms
      } else if (res.data.question) {
        partenzaRef.current = null
      }

      setStatus(res.data)
      setError("")
    } catch (err) {
      logError(err)
      setError("Errore di connessione")
    } finally {
      if (numero === richieste.ultima) richieste.inViaggioDa = null
      setLoading(false)
    }
  }

  // Uscite dalla pagina solo a partita in corso e per chi sta giocando.
  useFocusTracking(id, status?.status === "running" && status?.joined === true && !status?.completed)

  useEffect(() => {
    fetchStatus()
    const interval = setInterval(() => fetchStatus(), POLL_INTERVAL_MS)
    return () => clearInterval(interval)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  // La domanda dopo si chiede appena scade quella aperta (o appena finisce il "3, 2, 1"),
  // senza aspettare il giro dei 2 secondi: erano secondi persi su una domanda da 10. I
  // millisecondi a caso evitano che tutti i giocatori chiamino il server nello stesso istante.
  useEffect(() => {
    if (status?.status !== "running" || !status.joined || status.completed) return undefined

    let manca = null
    if (status.question) manca = new Date(status.question.ends_at).getTime() - correctedNow()
    else if (typeof status.starting_in_ms === "number") manca = status.starting_in_ms
    if (manca === null) return undefined

    const timer = setTimeout(() => fetchStatus({ subito: true }), Math.max(250, manca + 60 + Math.random() * 150))
    return () => clearTimeout(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [status])

  const tooSoon = usePlayMode(status?.status === "running" && !status.completed ? status.question?.id : null)

  useEffect(() => {
    const interval = setInterval(() => forceTick((t) => t + 1), TICK_INTERVAL_MS)
    return () => clearInterval(interval)
  }, [])

  useEffect(() => {
    openQuestionRef.current = status?.question?.id ?? null
    setSelectedAnswerId(null)
    setAnswerError("")
  }, [status?.question?.id])

  // Squillo di partenza: solo se si arriva dal conto alla rovescia, non a ogni
  // cambio di domanda.
  useEffect(() => {
    if (status?.question && ultimoBipRef.current !== null) {
      ultimoBipRef.current = null
      partenzaRef.current = null
      suona(1320, 260)
    }
  }, [status?.question?.id, status?.question])

  const shuffledAnswers = useMemo(() => {
    if (!status?.question?.answers) return []
    return shuffleArray(status.question.answers)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [status?.question?.id])

  function correctedNow() {
    return Date.now() + serverOffsetRef.current
  }

  function getRemainingSeconds() {
    if (!status?.question?.ends_at) return 0
    const endsAt = new Date(status.question.ends_at).getTime()
    return Math.max(0, Math.ceil((endsAt - correctedNow()) / 1000))
  }

  function getRemainingPercent() {
    if (!status?.question) return 0
    const startsAt = new Date(status.question.starts_at).getTime()
    const endsAt = new Date(status.question.ends_at).getTime()
    const total = endsAt - startsAt
    if (total <= 0) return 0
    const remaining = Math.max(0, endsAt - correctedNow())
    return (remaining / total) * 100
  }

  async function handleJoin() {
    setJoining(true)
    setError("")
    try {
      await api.post(`/midalario/quizzes/${id}/join`)
      await fetchStatus({ subito: true })
    } catch (err) {
      logError(err)
      setError(err.response?.data?.message || "Errore durante l'iscrizione")
    } finally {
      setJoining(false)
    }
  }

  async function handleAnswer(answerId) {
    const question = status?.question

    if (!question || submittingId === question.id || answeredQuestionId === question.id || tooSoon()) return

    setSubmittingId(question.id)
    setSelectedAnswerId(answerId)
    setAnswerError("")

    try {
      await api.post(`/midalario/quizzes/${id}/answer`, {
        question_id: question.id,
        answer_id: answerId,
      })
      setAnsweredQuestionId(question.id)
    } catch (err) {
      logError(err)
      // Prima l'errore finiva in uno stato mostrato solo nella sala d'attesa:
      // durante la domanda il clic sembrava semplicemente ignorato e i
      // pulsanti restavano bloccati. Ora si vede e, se c'e' ancora tempo, si
      // puo' riprovare.
      if (err.response?.status === 403 && /già risposto/i.test(err.response?.data?.message || "")) {
        setAnsweredQuestionId(question.id)
      } else if (openQuestionRef.current === question.id) {
        setSelectedAnswerId(null)
        setAnswerError(err.response?.data?.message || "Risposta non inviata, controlla la connessione")
      }
    } finally {
      setSubmittingId((current) => (current === question.id ? null : current))
    }
  }

  if (loading) {
    return (
      <div className={styles.centerBox}>
        <div className="spinner-border text-primary"></div>
        <p className={styles.centerText}>Caricamento sala...</p>
      </div>
    )
  }

  if (!status) {
    return (
      <div className={styles.centerBox}>
        <div className={styles.card}>
          <h1 className={styles.cardTitle}>Attenzione</h1>
          <p className={styles.cardText}>{error || "Impossibile caricare questo quiz."}</p>
          <Link to="/midalario" className="btn btn-primary">Torna a Il Midalario</Link>
        </div>
      </div>
    )
  }

  const { quiz, participants_count: participantsCount, total_questions: totalQuestions } = status
  const roomStatus = status.status

  if (status.completed) {
    return (
      <div className={styles.centerBox}>
        <div className={styles.resultCard}>
          <div className={styles.resultIcon}>
            <i className="bi bi-trophy-fill"></i>
          </div>
          <h1 className={styles.cardTitle}>Quiz completato!</h1>
          <p className={styles.cardText}>Hai terminato "{quiz.title}".</p>
          <div className={styles.scoreBox}>
            <span className={styles.scoreLabel}>Punteggio finale</span>
            <strong className={styles.scoreValue}>{formatQuizScore(status.score)}</strong>
          </div>
          <div className={styles.actionsRow}>
            <Link to={`/midalario/${id}/review`} className="btn btn-outline-primary">
              <i className="bi bi-clipboard-check"></i>
              Rivedi il quiz
            </Link>
            <Link to={`/midalario/${id}/leaderboard`} className="btn btn-warning">
              <i className="bi bi-trophy-fill"></i>
              Classifica
            </Link>
            <Link to="/midalario" className="btn btn-outline-secondary">
              Torna a Il Midalario
            </Link>
          </div>
        </div>
      </div>
    )
  }

  if (!status.joined) {
    return (
      <div className={styles.centerBox}>
        <div className={styles.card}>
          <h1 className={styles.cardTitle}>{quiz.title}</h1>
          <p className={styles.cardText}>{quiz.description}</p>

          {error && <div className="alert alert-danger">{error}</div>}

          {roomStatus === "open" && (
            <>
              <p className={styles.participantsLine}>{participantsCount} partecipanti iscritti finora.</p>
              <button className="btn btn-primary btn-lg" onClick={handleJoin} disabled={joining}>
                {joining ? "Iscrizione..." : "Partecipa"}
              </button>
            </>
          )}

          {roomStatus === "closed" && (
            <div className="alert alert-warning mb-0">
              Le iscrizioni sono chiuse: non puoi più partecipare a questa sessione.
            </div>
          )}

          {roomStatus === "running" && (
            <div className="alert alert-info mb-0">
              Il quiz è già in corso: non hai partecipato a questa sessione.
            </div>
          )}

          {roomStatus === "finished" && (
            <div className="alert alert-secondary mb-0">
              Questo quiz è terminato.
            </div>
          )}

          <Link to="/midalario" className={`btn btn-outline-secondary ${styles.backLink}`}>
            Torna a Il Midalario
          </Link>
        </div>
      </div>
    )
  }

  if (roomStatus === "open" || roomStatus === "closed") {
    const orarioPrevisto = status.scheduled_at ? new Date(status.scheduled_at).getTime() : null
    const mancaAllOrario = orarioPrevisto ? orarioPrevisto - (Date.now() + serverOffsetRef.current) : null
    const orarioNonAncoraArrivato = mancaAllOrario !== null && mancaAllOrario > 0

    return (
      <div className={styles.centerBox}>
        <div className={styles.card}>
          <h1 className={styles.cardTitle}>{quiz.title}</h1>

          {orarioNonAncoraArrivato ? (
            <>
              <p className={styles.cardText}>Il quiz inizia tra</p>
              <div className={styles.countdownBox}>
                <strong className={styles.countdownValue}>{formatAttesa(mancaAllOrario)}</strong>
              </div>
              <p className={styles.cardText}>
                Resta su questa pagina: partirà da solo, non devi fare altro.
              </p>
            </>
          ) : (
            <>
              <div className="spinner-border text-primary mb-3"></div>
              <p className={styles.cardText}>
                {orarioPrevisto
                  ? "Ci siamo! Resta in attesa, il quiz partirà a momenti."
                  : roomStatus === "open"
                    ? "Aspetta che l'amministratore chiuda le iscrizioni e avvii il quiz."
                    : "Le iscrizioni sono chiuse. Il quiz sta per iniziare, resta su questa pagina."}
              </p>
            </>
          )}

          <p className={styles.participantsLine}>{participantsCount} partecipanti iscritti.</p>
        </div>
      </div>
    )
  }

  if (roomStatus === "finished") {
    return (
      <div className={styles.centerBox}>
        <div className={styles.card}>
          <h1 className={styles.cardTitle}>{quiz.title}</h1>
          <p className={styles.cardText}>Il quiz è terminato.</p>
          {status.joined && status.completed && (
            <XpGain awarded={status.xp_awarded} refresh />
          )}
          <Link to="/midalario" className="btn btn-primary">Torna a Il Midalario</Link>
        </div>
      </div>
    )
  }

  const question = status.question

  // Il via e' stato dato ma la prima domanda deve ancora scattare: e' la
  // finestra di qualche secondo in cui mostrare il "3, 2, 1".
  if (partenzaRef.current !== null && !question) {
    const mancaMs = partenzaRef.current - Date.now()

    if (mancaMs > 0) {
      const secondi = Math.ceil(mancaMs / 1000)

      // Un bip per ogni numero, una volta sola.
      if (ultimoBipRef.current !== secondi) {
        ultimoBipRef.current = secondi
        suona(secondi <= 3 ? 880 : 660, 140)
      }

      return (
        <div className={styles.centerBox}>
          <div className={styles.card}>
            <p className={styles.cardText}>Il quiz sta per iniziare</p>
            <div className={styles.countdownBox}>
              <strong className={styles.countdownNumber}>{secondi}</strong>
            </div>
            <p className={styles.cardText}>Preparati!</p>
          </div>
        </div>
      )
    }

    // Conto alla rovescia finito ma la domanda non e' ancora arrivata: manca
    // al massimo un giro di interrogazione. Qui NON si puo' dire "tempo
    // scaduto", la partita sta appena cominciando.
    return (
      <div className={styles.centerBox}>
        <div className={styles.card}>
          <div className="spinner-border text-primary mb-3"></div>
          <p className={styles.cardText}>Si parte!</p>
        </div>
      </div>
    )
  }

  // Le domande sono una di seguito all'altra senza pause: se la partita e' in
  // corso ma non c'e' una domanda attiva, significa che l'ultima e' appena
  // scaduta e il server sta salvando i risultati. Meglio dirlo, invece di
  // annunciare una domanda che non arrivera' mai.
  if (!question) {
    return (
      <div className={styles.centerBox}>
        <div className="spinner-border text-primary"></div>
        <p className={styles.centerText}>Tempo scaduto! Stiamo calcolando i risultati...</p>
      </div>
    )
  }

  const hasAnswered = status.has_answered || answeredQuestionId === question.id
  const remainingSeconds = getRemainingSeconds()
  const remainingPercent = getRemainingPercent()
  const progressPercent = ((question.index + 1) / totalQuestions) * 100
  const tempoScaduto = correctedNow() > new Date(question.ends_at).getTime() + ANSWER_CLOSE_MS
  const reteLenta = ultimaRispostaRef.current !== null && Date.now() - ultimaRispostaRef.current > SLOW_WARNING_MS

  return (
    <div className={styles.page}>
      <div className="container">
        <div className={styles.topBar}>
          <PlayExit to="/midalario" />
          <div>
            <h1 className={styles.quizTitle}>{quiz.title}</h1>
            <p className={styles.quizSubtitle}>
              Domanda {question.index + 1} di {totalQuestions}
            </p>
          </div>

          <div className={styles.timerCard}>
            <span className={styles.timerLabel}>Tempo rimasto</span>
            <strong className={styles.timerValue}>{formatSeconds(remainingSeconds)}</strong>
          </div>
        </div>

        {/* Sopra la pagina, senza spostare i pulsanti sotto il dito. */}
        {reteLenta && (
          <div className={styles.slowNetwork} role="status">
            <i className="bi bi-wifi-off"></i> Connessione lenta: sto riprovando...
          </div>
        )}

        <div className={styles.progressWrap}>
          <div className={styles.progressLabelRow}>
            <span>Avanzamento quiz</span>
            <span>{Math.round(progressPercent)}%</span>
          </div>
          <div className={styles.progressBar}>
            <div className={styles.progressFill} style={{ width: `${progressPercent}%` }} />
          </div>
        </div>

        <div className={styles.questionCard}>
          <div className={styles.timeBarWrap}>
            <div className={styles.timeBar}>
              <div className={styles.timeBarFill} style={{ width: `${remainingPercent}%` }} />
            </div>
          </div>

          <div className={styles.questionHeader}>
            <h2 className={styles.questionText}>{question.question_text}</h2>
          </div>

          {question.image && (
            <div className={styles.mediaWrap}>
              <img src={question.image} alt="Domanda" className={styles.image} draggable="false" />
            </div>
          )}

          {question.audio && (
            <div className={styles.mediaWrap}>
              <QuestionAudio
                src={question.audio}
                startSeconds={question.audio_start_seconds}
                endSeconds={question.audio_end_seconds}
                className={styles.mediaControl}
              />
            </div>
          )}

          {question.video && (
            <div className={styles.mediaWrap}>
              <video controls className={styles.video}>
                <source src={question.video} />
              </video>
            </div>
          )}

          {answerError && !hasAnswered && (
            <div className="alert alert-warning py-2">{answerError}</div>
          )}

          {hasAnswered ? (
            <div className={styles.waitingBox}>
              <i className="bi bi-check-circle-fill"></i>
              <p>
                Hai risposto! Attendi <strong>{formatSeconds(remainingSeconds)}</strong> per la prossima domanda...
              </p>
            </div>
          ) : (
            <div className={styles.answersGrid} data-short={hasShortAnswers(shuffledAnswers)}>
              {shuffledAnswers.map((answer, index) => (
                <button
                  key={answer.id}
                  type="button"
                  className={`${styles.answerBtn} ${selectedAnswerId === answer.id ? styles.answerSelected : ""}`}
                  onClick={() => handleAnswer(answer.id)}
                  disabled={submittingId === question.id || !!selectedAnswerId || tempoScaduto}
                >
                  <span className={styles.answerIndex}>{String.fromCharCode(65 + index)}</span>
                  <span className={styles.answerText}>{answer.answer_text}</span>
                </button>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  )
}

export default MidalarioRoom
