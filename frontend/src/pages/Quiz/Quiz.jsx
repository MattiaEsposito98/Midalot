import { useEffect, useMemo, useRef, useState } from "react"
import XpGain from "../../components/XpGain/XpGain"
import { Link, useNavigate, useParams } from "react-router-dom"
import { useAuth } from "../../context/useAuth"
import styles from "./Quiz.module.css"
import { logError } from "../../utils/logger"
import { formatQuizScore } from "../../utils/quizScore"
import { API_BASE } from "../../service/api"
import QuestionAudio from "../../components/QuestionAudio/QuestionAudio"
import { trackEvent } from "../../utils/analytics"
import QuestionCategory from "../Sfide/QuestionCategory"
import PlayExit from "../../components/PlayExit/PlayExit"
import { usePlayMode, hasShortAnswers } from "../../hooks/usePlayMode"

// Quanto resta visibile il verde/rosso sulla risposta scelta (deve stare
// sotto i 250ms + CORRECT_FEEDBACK_PAUSE_MS che il server compensa).
const FEEDBACK_PAUSE_MS = 1100

function shuffleArray(array) {
  const copy = [...array]

  for (let i = copy.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [copy[i], copy[j]] = [copy[j], copy[i]];
  }

  return copy
}

function Quiz() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { token } = useAuth()

  const [quiz, setQuiz] = useState(null)
  const [attemptId, setAttemptId] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState("")
  const [currentIndex, setCurrentIndex] = useState(0)
  const [currentQuestion, setCurrentQuestion] = useState(null)
  const [timeLeft, setTimeLeft] = useState(0)
  const [questionStartedAt, setQuestionStartedAt] = useState(null)
  const [selectedAnswerId, setSelectedAnswerId] = useState(null)
  // "correct" | "wrong": colora la risposta scelta prima di andare avanti
  const [answerFeedback, setAnswerFeedback] = useState(null)
  const [submitting, setSubmitting] = useState(false)
  const [result, setResult] = useState(null)
  const [questionLocked, setQuestionLocked] = useState(false)

  const timerRef = useRef(null)
  const timeoutTriggeredRef = useRef(false)
  const finishingRef = useRef(false)
  const visibilityAlertShownRef = useRef(false)
  const currentQuestionRef = useRef(null)
  const questionDeadlineRef = useRef(null)
  const submittingRef = useRef(false)
  const questionLockedRef = useRef(false)
  const initedKeyRef = useRef(null)

  const shuffledAnswers = useMemo(() => {
    if (!currentQuestion?.answers) return []
    return shuffleArray(currentQuestion.answers)
  }, [currentQuestion?.answers])

  const tooSoon = usePlayMode(!loading && !error && !result ? currentQuestion?.id : null)

  function setSubmittingSafe(value) {
    submittingRef.current = value
    setSubmitting(value)
  }

  function setQuestionLockedSafe(value) {
    questionLockedRef.current = value
    setQuestionLocked(value)
  }

  useEffect(() => {
    currentQuestionRef.current = currentQuestion
  }, [currentQuestion])

  useEffect(() => {
    const initKey = `${id}:${token}`

    if (initedKeyRef.current === initKey) return
    initedKeyRef.current = initKey

    async function initQuiz() {
      try {
        setLoading(true)
        setError("")
        setQuiz(null)
        setAttemptId(null)
        setCurrentIndex(0)
        setCurrentQuestion(null)
        setResult(null)

        const quizRes = await fetch(`${API_BASE}/api/quizzes/${id}`, {
          headers: {
            Authorization: `Bearer ${token}`,
            Accept: "application/json",
          },
        })

        const quizData = await quizRes.json()

        if (!quizRes.ok) {
          setError(quizData.message || "Errore nel caricamento del quiz")
          return
        }

        const startRes = await fetch(`${API_BASE}/api/quiz/${id}/start`, {
          method: "POST",
          headers: {
            Authorization: `Bearer ${token}`,
            Accept: "application/json",
          },
        })

        const startData = await startRes.json()

        if (!startRes.ok) {
          setError(startData.message || "Impossibile avviare il quiz")
          return
        }

        // Il server manda UNA domanda alla volta: parte dall'avvio, le altre
        // arrivano con ogni risposta giusta. Una risposta sbagliata o il tempo
        // scaduto elimina e chiude il quiz.
        setQuiz({ ...quizData.quiz, total_questions: startData.total_questions || quizData.quiz.total_questions })
        setCurrentQuestion(startData.question || null)
        setAttemptId(startData.attempt_id)
      } catch (err) {
        logError(err)
        setError("Errore di connessione")
      } finally {
        setLoading(false)
      }
    }

    initQuiz()

    return () => {
      clearInterval(timerRef.current)
    }
  }, [id, token])

  useEffect(() => {
    if (!currentQuestion || !attemptId || result) return

    clearInterval(timerRef.current)

    const maxTime = Number(currentQuestion.time_limit_seconds || 0)
    const startedAt = Date.now()
    const deadline = startedAt + maxTime * 1000

    setTimeLeft(maxTime)
    setSelectedAnswerId(null)
    setAnswerFeedback(null)
    setQuestionStartedAt(startedAt)
    setQuestionLockedSafe(false)
    setSubmittingSafe(false)

    timeoutTriggeredRef.current = false
    questionDeadlineRef.current = deadline

    timerRef.current = setInterval(() => {
      const now = Date.now()
      const remainingMs = Math.max(0, questionDeadlineRef.current - now)
      const remainingSeconds = Math.ceil(remainingMs / 1000)

      setTimeLeft(remainingSeconds)

      if (remainingMs <= 0 && !timeoutTriggeredRef.current) {
        timeoutTriggeredRef.current = true
        clearInterval(timerRef.current)
        handleTimeout()
      }
    }, 250)

    return () => clearInterval(timerRef.current)
    // handleTimeout reads the latest question/attempt state from refs.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [currentQuestion, attemptId, result])

  useEffect(() => {
    const blockContextMenu = (e) => {
      e.preventDefault()
    }

    const blockCopy = (e) => {
      e.preventDefault()
    }

    const blockKeys = (e) => {
      const key = e.key.toLowerCase()

      if (
        (e.ctrlKey && key === "c") ||
        (e.ctrlKey && key === "u") ||
        (e.ctrlKey && key === "s") ||
        (e.ctrlKey && key === "a")
      ) {
        e.preventDefault()
      }
    }

    document.addEventListener("contextmenu", blockContextMenu)
    document.addEventListener("copy", blockCopy)
    document.addEventListener("keydown", blockKeys)

    return () => {
      document.removeEventListener("contextmenu", blockContextMenu)
      document.removeEventListener("copy", blockCopy)
      document.removeEventListener("keydown", blockKeys)
    }
  }, [])

  useEffect(() => {
    const handleVisibilityChange = () => {
      if (document.hidden && attemptId && !result) {
        if (!visibilityAlertShownRef.current) {
          visibilityAlertShownRef.current = true
          alert("Attenzione: durante il quiz non dovresti cambiare scheda o finestra.")
        }
      } else {
        visibilityAlertShownRef.current = false
      }
    }

    document.addEventListener("visibilitychange", handleVisibilityChange)

    return () => {
      document.removeEventListener("visibilitychange", handleVisibilityChange)
    }
  }, [attemptId, result])

  function applyAnswerResponse(data) {
    if (data.finished) {
      finishingRef.current = true
      clearInterval(timerRef.current)
      trackEvent("game_complete", { game_type: "quiz_one_shot" })
      setResult({
        score: data.result?.score ?? 0,
        xpAwarded: data.result?.xp_awarded,
        xp: data.result?.xp,
        eliminated: Boolean(data.eliminated),
        timeout: Boolean(data.timeout),
        answered: data.answered,
        correctAnswers: data.correct_answers,
        total: data.total_questions,
        // Training della domanda sbagliata, per invitare a ripassarlo
        origin: data.eliminated ? currentQuestionRef.current?.origin ?? null : null,
      })
      return
    }

    setCurrentIndex((prev) => prev + 1)
    setCurrentQuestion(data.next_question)
  }

  async function handleTimeout() {
    const question = currentQuestionRef.current

    if (!question || !attemptId || finishingRef.current) return
    if (submittingRef.current || questionLockedRef.current) return

    setQuestionLockedSafe(true)
    setSubmittingSafe(true)
    clearInterval(timerRef.current)

    try {
      const maxTimeMs = Number(question.time_limit_seconds || 0) * 1000

      const res = await fetch(`${API_BASE}/api/quiz/answer`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
          Accept: "application/json",
        },
        body: JSON.stringify({
          attempt_id: attemptId,
          question_id: question.id,
          answer_id: null,
          time_taken: maxTimeMs,
        }),
      })

      const data = await res.json()

      if (!res.ok) {
        setError(data.message || "Errore salvataggio timeout")
        return
      }

      applyAnswerResponse(data)
    } catch (err) {
      logError(err)
      setError("Errore di connessione")
    } finally {
      setSubmittingSafe(false)
    }
  }

  async function handleAnswer(answerId) {
    const question = currentQuestionRef.current

    if (!question || !attemptId || finishingRef.current) return
    if (submittingRef.current || questionLockedRef.current || selectedAnswerId) return

    setQuestionLockedSafe(true)
    setSelectedAnswerId(answerId)
    setSubmittingSafe(true)
    clearInterval(timerRef.current)

    try {
      const maxTimeMs = Number(question.time_limit_seconds || 0) * 1000
      const elapsedMs = Math.min(Date.now() - questionStartedAt, maxTimeMs)

      const res = await fetch(`${API_BASE}/api/quiz/answer`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
          Accept: "application/json",
        },
        body: JSON.stringify({
          attempt_id: attemptId,
          question_id: question.id,
          answer_id: answerId,
          time_taken: elapsedMs,
        }),
      })

      const data = await res.json()

      if (!res.ok) {
        setError(data.message || "Errore nel salvataggio della risposta")
        return
      }

      // Luce verde (o rossa) sulla risposta scelta per un attimo, poi si va
      // avanti. La pausa e' compensata dal server (CORRECT_FEEDBACK_PAUSE_MS).
      setAnswerFeedback(data.correct ? "correct" : "wrong")
      await new Promise((resolve) => setTimeout(resolve, FEEDBACK_PAUSE_MS))
      applyAnswerResponse(data)
    } catch (err) {
      logError(err)
      setError("Errore di connessione")
    } finally {
      setSubmittingSafe(false)
    }
  }

  function formatSeconds(seconds) {
    return `${seconds}s`
  }

  function handleBackToQuizOneShot() {
    clearInterval(timerRef.current)
    navigate("/quiz-one-shot")
  }

  if (loading) {
    return (
      <div className={styles.centerBox}>
        <div className="spinner-border text-primary"></div>
        <p className={styles.centerText}>Caricamento quiz...</p>
      </div>
    )
  }

  if (error) {
    return (
      <div className={styles.centerBox}>
        <div className={styles.errorCard}>
          <h2 className={styles.errorTitle}>Attenzione</h2>
          <p className={styles.errorText}>{error}</p>
          <button className="btn btn-primary" onClick={handleBackToQuizOneShot}>
            Torna ai Quiz One Shot
          </button>
        </div>
      </div>
    )
  }

  if (result) {
    const lost = result.eliminated
    return (
      <div className={styles.centerBox}>
        <div className={styles.resultCard}>
          <div className={styles.resultIcon}>
            <i className={lost ? "bi bi-x-octagon-fill" : "bi bi-trophy-fill"}></i>
          </div>
          <h1 className={styles.resultTitle}>{lost ? "Sei stato eliminato" : "Quiz completato"}</h1>
          <p className={styles.resultSubtitle}>
            {lost
              ? `${result.timeout ? "Tempo scaduto" : "Risposta sbagliata"} alla domanda ${result.answered} di ${result.total}. Il quiz finisce qui e tieni i punti delle risposte giuste.`
              : "Hai risposto correttamente a tutte le domande del quiz."}
          </p>
          <p className={styles.resultSubtitle}>
            Risposte corrette: <strong>{result.correctAnswers ?? 0}</strong> su {result.total}
          </p>
          <div className={styles.scoreBox}>
            <span className={styles.scoreLabel}>Punteggio finale</span>
            <strong className={styles.scoreValue}>{formatQuizScore(result.score)}</strong>
          </div>
          <XpGain awarded={result.xpAwarded} xp={result.xp} />
          {lost && (
            <div className={styles.trainingInvite}>
              <i className="bi bi-lightbulb-fill"></i>
              <div>
                <strong>Allenati per il prossimo One Shot</strong>
                <p>
                  {result.origin
                    ? <>La domanda veniva dal Training <em>{result.origin.training}</em>: ripassalo, nei Training puoi riprovare quante volte vuoi.</>
                    : "Nei Training trovi le domande da cui nascono i One Shot e puoi riprovare quante volte vuoi."}
                </p>
                <div className={styles.trainingInviteActions}>
                  {result.origin?.training_id && (
                    <Link to={`/training/play/${result.origin.training_id}`} className="btn btn-success btn-sm">
                      <i className="bi bi-arrow-repeat"></i> Ripassa questo Training
                    </Link>
                  )}
                  <Link to="/training" className="btn btn-outline-success btn-sm">
                    Vai ai Training
                  </Link>
                </div>
              </div>
            </div>
          )}
          <div className={styles.resultActions}>
            <button className="btn btn-primary" onClick={handleBackToQuizOneShot}>
              Torna ai Quiz One Shot
            </button>
            {quiz?.leaderboard_visible && (
              <Link to={`/quiz/${id}/leaderboard`} className="btn btn-warning">
                <i className="bi bi-trophy-fill"></i>
                Classifica
              </Link>
            )}
          </div>
          <p className={styles.resultNote}>
            <i className="bi bi-lock-fill"></i> Domande e risposte corrette si potranno rivedere quando il quiz sarà terminato.
          </p>
        </div>
      </div>
    )
  }

  if (!quiz || !currentQuestion) return null

  const progressPercent = ((currentIndex + 1) / quiz.total_questions) * 100
  const timePercent =
    Number(currentQuestion.time_limit_seconds) > 0
      ? Math.max(0, (timeLeft / Number(currentQuestion.time_limit_seconds)) * 100)
      : 0

  return (
    <div className={styles.page}>
      <div className="container">
        <div className={styles.topBar}>
          <PlayExit to="/quiz-one-shot" />
          <div>
            <h1 className={styles.quizTitle}>{quiz.title}</h1>
            <p className={styles.quizSubtitle}>
              Domanda {currentIndex + 1} di {quiz.total_questions}
            </p>
          </div>

          <div className={styles.timerCard}>
            <span className={styles.timerLabel}>Tempo rimasto</span>
            <strong className={styles.timerValue}>{formatSeconds(timeLeft)}</strong>
          </div>
        </div>

        <div className={styles.progressWrap}>
          <div className={styles.progressLabelRow}>
            <span>Avanzamento quiz</span>
            <span>{Math.round(progressPercent)}%</span>
          </div>

          <div className={styles.progressBar}>
            <div
              className={styles.progressFill}
              style={{ width: `${progressPercent}%` }}
            />
          </div>
        </div>

        <div className={styles.questionCard}>
          <div className={styles.timeBarWrap}>
            <div className={styles.timeBar}>
              <div
                className={styles.timeBarFill}
                style={{ width: `${timePercent}%` }}
              />
            </div>
          </div>

          <div className={styles.questionHeader}>
            <h2 className={styles.questionText}>
              {currentQuestion.question_text}
            </h2>
          </div>
          {/* Training da cui e' stata pescata la domanda (come nelle Sfide) */}
          {currentQuestion.origin && (
            <QuestionCategory
              category={currentQuestion.origin.category}
              subcategory={currentQuestion.origin.subcategory}
              training={currentQuestion.origin.training}
            />
          )}

          {currentQuestion.image && (
            <div className={styles.mediaWrap}>
              <img
                src={currentQuestion.image}
                alt="Domanda"
                className={styles.image}
                draggable="false"
              />
            </div>
          )}

          {currentQuestion.audio && (
            <div className={styles.mediaWrap}>
              <QuestionAudio
                src={currentQuestion.audio}
                startSeconds={currentQuestion.audio_start_seconds}
                endSeconds={currentQuestion.audio_end_seconds}
                className={styles.mediaControl}
              />
            </div>
          )}

          {currentQuestion.video && (
            <div className={styles.mediaWrap}>
              <video controls className={styles.video}>
                <source src={currentQuestion.video} />
              </video>
            </div>
          )}

          <div className={styles.answersGrid} data-short={hasShortAnswers(shuffledAnswers)}>
            {shuffledAnswers.map((answer, index) => (
              <button
                key={answer.id}
                type="button"
                className={`${styles.answerBtn} ${
                  selectedAnswerId === answer.id
                    ? answerFeedback === "correct"
                      ? styles.answerCorrect
                      : answerFeedback === "wrong"
                        ? styles.answerWrong
                        : styles.answerSelected
                    : ""
                }`}
                onClick={() => !tooSoon() && handleAnswer(answer.id)}
                disabled={submitting || !!selectedAnswerId || questionLocked}
              >
                <span className={styles.answerIndex}>
                  {String.fromCharCode(65 + index)}
                </span>
                <span className={styles.answerText}>{answer.answer_text}</span>
                {selectedAnswerId === answer.id && answerFeedback && (
                  <i className={`${styles.answerMark} bi ${answerFeedback === "correct" ? "bi-check-circle-fill" : "bi-x-circle-fill"}`}></i>
                )}
              </button>
            ))}
          </div>
        </div>
      </div>
    </div>
  )
}

export default Quiz
