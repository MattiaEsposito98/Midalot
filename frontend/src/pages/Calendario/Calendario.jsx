import { useCallback, useEffect, useState } from "react"
import { Link } from "react-router-dom"
import api from "../../service/api"
import PageLoader from "../../components/PageLoader"
import { useAuth } from "../../context/useAuth"
import { logError } from "../../utils/logger"
import css from "./Calendario.module.css"

// Mezzogiorno: la data resta la stessa in qualunque fuso orario.
const toDate = (iso) => new Date(`${iso}T12:00:00`)
const longDate = (iso) => toDate(iso).toLocaleDateString("it-IT", { day: "numeric", month: "long" })

const itemText = (item) => (item.slot === "title" ? `titolo "${item.name}"` : item.name)

function Goal({ icon, title, reward, value, max, lost }) {
  const done = value >= max

  return (
    <li className={`${css.goal} ${done ? css.goalDone : ""} ${lost && !done ? css.goalLost : ""}`}>
      <i className={`bi ${done ? "bi-check-circle-fill" : icon}`} aria-hidden="true"></i>
      <div className={css.goalBody}>
        <strong>{title}</strong>
        <span>{reward}</span>
        <span className={css.bar} role="progressbar" aria-label={title} aria-valuemin={0} aria-valuemax={max} aria-valuenow={Math.min(value, max)}>
          <span style={{ width: `${Math.min(100, (value / max) * 100)}%` }}></span>
        </span>
      </div>
      <span className={css.goalCount}>{done ? "Fatto!" : lost ? "Sfumato" : `${value}/${max}`}</span>
    </li>
  )
}

function Reward({ reward, day, onClose }) {
  const titles = { streak: "Giorni di fila!", min: "Traguardo raggiunto!", full: "Calendario completato!" }

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && onClose()
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [onClose])

  return (
    <div className={css.backdrop} onClick={onClose}>
      <div className={css.modal} role="dialog" aria-modal="true" aria-labelledby="calendar-reward" onClick={(e) => e.stopPropagation()}>
        <i className={`bi bi-gift-fill ${css.modalIcon}`} aria-hidden="true"></i>
        <h2 id="calendar-reward">+{reward.coins} monete</h2>

        {reward.item && (
          <div className={css.extra}>
            <strong>{reward.duplicate ? "Monete extra" : "Oggetto esclusivo!"}</strong>
            <span>{reward.duplicate ? `Hai già ${itemText(reward.item)}: ricevi più monete al suo posto` : itemText(reward.item)}</span>
          </div>
        )}

        {reward.extras.map((extra) => (
          <div key={extra.type} className={css.extra}>
            <strong>{titles[extra.type]}</strong>
            <span>{[extra.coins > 0 && `+${extra.coins} monete`, extra.item && itemText(extra.item)].filter(Boolean).join(" e ")}</span>
          </div>
        ))}

        {day?.game && (
          <Link to={day.game.path} className={css.primary}>
            <i className={`bi ${day.game.icon}`} aria-hidden="true"></i> Gioca a {day.game.label}
          </Link>
        )}
        {((reward.item && !reward.duplicate) || reward.extras.some((e) => e.item)) && (
          <Link to="/avatar" className={css.secondary}>
            Vai al tuo avatar
          </Link>
        )}
        <button type="button" className={css.secondary} onClick={onClose} autoFocus>
          Chiudi
        </button>
      </div>
    </div>
  )
}

function Calendario() {
  const { user, token, updateUser } = useAuth()
  const isLoggedIn = !!(user && token)
  const [calendar, setCalendar] = useState(undefined) // undefined = in caricamento
  const [reward, setReward] = useState(null)
  const [opening, setOpening] = useState(false)
  const [error, setError] = useState("")

  const load = useCallback(() => {
    api
      .get("/calendar")
      .then((res) => setCalendar(res.data.calendar))
      .catch((err) => {
        logError(err)
        setCalendar((prev) => prev ?? null)
        setError("Non riesco a caricare il calendario. Riprova tra poco.")
      })
  }, [])

  useEffect(() => {
    load()
    // Pagina lasciata aperta oltre la mezzanotte: al ritorno la casella giusta e' quella nuova.
    const onVisible = () => document.visibilityState === "visible" && load()
    document.addEventListener("visibilitychange", onVisible)
    return () => document.removeEventListener("visibilitychange", onVisible)
  }, [load, token])

  const closeReward = useCallback(() => setReward(null), [])

  if (calendar === undefined) return <PageLoader />

  if (!calendar) {
    return (
      <section className={`container ${css.page}`}>
        <div className={css.empty}>
          <i className="bi bi-calendar-heart" aria-hidden="true"></i>
          <h1>Nessun calendario in corso</h1>
          <p>{error || "Torna a trovarci: il prossimo calendario a premi comparirà qui e nella Home."}</p>
          <Link to="/" className={css.primary}>
            Torna alla Home
          </Link>
        </div>
      </section>
    )
  }

  const { days, streak, min, full } = calendar
  const total = days.length
  const todayBox = days.find((d) => d.position === calendar.today)

  const open = async (day) => {
    if (opening) return
    setOpening(true)
    setError("")

    try {
      const res = await api.post("/calendar/open", { position: day.position })
      setCalendar(res.data.calendar)
      setReward({ ...res.data.reward, position: day.position })
      updateUser({ coins: res.data.coins })
    } catch (err) {
      logError(err)
      setError(err.response?.data?.errors?.position?.[0] || err.response?.data?.message || "Non riesco ad aprire la casella. Riprova.")
      load()
    } finally {
      setOpening(false)
    }
  }

  return (
    <section className={`container ${css.page}`} data-palette={calendar.palette}>
      {calendar.preview && (
        <p className={css.preview}>
          <i className="bi bi-eye-fill" aria-hidden="true"></i> Anteprima per gli admin: gli utenti lo vedranno dal {longDate(calendar.starts_on)}.
        </p>
      )}

      <header className={css.hero}>
        <i className={`bi ${calendar.icon} ${css.heroIcon}`} aria-hidden="true"></i>
        <div>
          <h1>{calendar.name}</h1>
          {calendar.description && <p>{calendar.description}</p>}
          <p className={css.dates}>
            Dal {longDate(calendar.starts_on)} al {longDate(calendar.ends_on)} · fino a <strong>{calendar.max_coins} monete</strong> a testa
          </p>
        </div>
      </header>

      {!isLoggedIn && (
        <div className={css.guest}>
          <strong>Per aprire le caselle serve un account gratuito.</strong>
          <div>
            <Link to="/register" className={css.primary}>
              Registrati
            </Link>
            <Link to="/login" className={css.secondary}>
              Accedi
            </Link>
          </div>
        </div>
      )}

      {error && (
        <p className={css.error} role="alert">
          {error}
        </p>
      )}

      {calendar.upcoming && !calendar.preview && (
        <p className={css.status}>Si parte il {longDate(calendar.starts_on)}: torna quel giorno per aprire la prima casella!</p>
      )}

      {isLoggedIn && todayBox && (
        <p className={css.status} aria-live="polite">
          {todayBox.state === "today"
            ? "La casella di oggi ti aspetta: aprila!"
            : calendar.today < total
              ? "Casella di oggi aperta. Torna domani per la prossima!"
              : "Hai aperto l'ultima casella. Grazie per aver giocato!"}
        </p>
      )}

      <ol className={css.grid}>
        {days.map((day) => {
          const date = toDate(day.date)
          const canOpen = day.state === "today" && isLoggedIn && !calendar.preview
          const label = longDate(day.date)
          const content = (
            <>
              {day.has_item && day.state !== "missed" && (
                <span className={css.present} title="Contiene un oggetto esclusivo">
                  <i className="bi bi-gift-fill" aria-hidden="true"></i>
                  <span className="visually-hidden">Contiene un oggetto esclusivo</span>
                </span>
              )}
              <span className={css.weekday}>{date.toLocaleDateString("it-IT", { weekday: "short" })}</span>
              <span className={css.number}>{date.getDate()}</span>
              {day.state === "opened" && (
                <span className={css.coins}>
                  <i className="bi bi-coin" aria-hidden="true"></i> +{day.coins}
                </span>
              )}
              {day.state === "today" && <span className={css.cta}>{canOpen ? (opening ? "Apro..." : "Apri!") : "Oggi"}</span>}
              {day.state === "missed" && <span className={css.small}>{isLoggedIn ? "Persa" : "Passata"}</span>}
              {day.state === "future" && <i className={`bi bi-lock-fill ${css.lock}`} aria-hidden="true"></i>}
            </>
          )

          return (
            <li key={day.position}>
              {canOpen ? (
                <button type="button" className={`${css.box} ${css.today}`} onClick={() => open(day)} disabled={opening} aria-label={`Apri la casella del ${label}${day.has_item ? ": contiene un oggetto esclusivo" : ""}`}>
                  {content}
                </button>
              ) : (
                <div className={`${css.box} ${css[day.state]}`}>{content}</div>
              )}
              {day.item && <span className={css.itemName}>{day.item.name}</span>}
              {day.state === "opened" && day.game && (
                <Link to={day.game.path} className={css.game}>
                  {day.game.label}
                </Link>
              )}
            </li>
          )
        })}
      </ol>

      {days.some((d) => d.has_item) && (
        <p className={css.legend}>
          <i className="bi bi-gift-fill" aria-hidden="true"></i> Con il pacchetto: oltre alle monete c'è un oggetto esclusivo per l'avatar.
        </p>
      )}

      {(streak || min || full) && (
        <div className={css.goals}>
          <h2>Premi per chi è costante</h2>
          <ul>
            {streak && <Goal icon="bi-fire" title={`${streak.days} giorni di fila`} reward={`+${streak.coins} monete`} value={streak.best} max={streak.days} />}
            {min && (
              <Goal icon="bi-gift-fill" title={`${min.boxes} caselle su ${total}`} reward={`Oggetto esclusivo: ${itemText(min.item)}`} value={calendar.opened_count} max={min.boxes} lost={isLoggedIn && !min.possible} />
            )}
            {full && (
              <Goal
                icon="bi-trophy-fill"
                title={`Tutte e ${total} le caselle`}
                reward={[full.coins > 0 && `+${full.coins} monete`, full.item && itemText(full.item)].filter(Boolean).join(" e ")}
                value={calendar.opened_count}
                max={total}
                lost={isLoggedIn && !full.possible}
              />
            )}
          </ul>
        </div>
      )}

      <p className={css.rules}>
        Ogni casella si apre solo nel suo giorno, fino a mezzanotte (ora italiana): quelle perse non si recuperano. Le monete valgono solo nel negozio dell'avatar e non contano per le classifiche. <Link to="/regolamento">Regolamento</Link>
      </p>

      {reward && <Reward reward={reward} day={days.find((d) => d.position === reward.position)} onClose={closeReward} />}
    </section>
  )
}

export default Calendario
