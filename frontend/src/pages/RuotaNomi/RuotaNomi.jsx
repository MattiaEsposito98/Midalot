import { useCallback, useEffect, useMemo, useRef, useState } from "react"
import { Link } from "react-router-dom"
import { useSEO } from "../../hooks/useSEO"
import { leggiElencoNomi } from "../../utils/leggiElencoNomi"
import { trackEvent } from "../../utils/analytics"
import { captureToolCampaign } from "../../utils/acquisition"
import { trackFunnel } from "../../utils/funnel"
import styles from "./RuotaNomi.module.css"

const R = 640
const COLORI = ["#ffc107", "#0f8b8d", "#ff6b57", "#36a269", "#2f6fed"]
const MELODIA = [523, 659, 784, 659, 880, 784, 659, 587, 523, 659, 784, 1047, 988, 784, 659, 784]
const DURATA_GIRO_MS = 6000

const TITOLO = "Ruota per estrarre nomi online gratis | Midalot"
const DESCRIZIONE =
  "Ruota della fortuna gratuita per estrarre un nome a caso: incolla i nomi o importa un file Excel, gira la ruota e scopri il vincitore. Per sorteggi, giveaway, classi e giochi. Senza registrazione."

const JSON_LD = {
  "@context": "https://schema.org",
  "@type": "WebApplication",
  name: "Ruota dei nomi Midalot",
  url: "https://midalot.live/ruota-dei-nomi",
  applicationCategory: "UtilitiesApplication",
  operatingSystem: "Qualsiasi (browser web)",
  inLanguage: "it",
  description: DESCRIZIONE,
  offers: { "@type": "Offer", price: "0", priceCurrency: "EUR" },
  publisher: { "@type": "Organization", name: "Midalot", url: "https://midalot.live/" },
}

const DOMANDE = [
  {
    q: "Come si usa la ruota per estrarre i nomi?",
    a: "Scrivi i nomi nel campo \"Aggiungi nome\" (anche più nomi separati da virgola) oppure importa un elenco da file Excel, CSV o TXT. Poi premi GIRA: la ruota si ferma su un nome scelto a caso.",
  },
  {
    q: "L'estrazione è davvero casuale?",
    a: "Sì. Il punto in cui si ferma la ruota viene scelto a caso dal tuo browser a ogni giro, senza nessuna preferenza per i primi o gli ultimi nomi dell'elenco.",
  },
  {
    q: "Posso importare i nomi da Excel?",
    a: "Sì: carica un file .xlsx (viene letta la prima colonna di ogni cella del primo foglio), oppure un file .csv o .txt con un nome per riga.",
  },
  {
    q: "I nomi che inserisco vengono salvati o inviati a qualcuno?",
    a: "No. La ruota funziona interamente nel tuo browser: l'elenco non viene inviato né salvato sui nostri server e sparisce quando chiudi la pagina.",
  },
  {
    q: "Posso dare più possibilità a un nome?",
    a: "Sì: accanto al campo del nome puoi indicare quante volte inserirlo. Un nome presente 3 volte ha il triplo di possibilità di uscire.",
  },
  {
    q: "Cosa succede al nome estratto?",
    a: "Dopo l'estrazione puoi scegliere se levare il vincitore dalla ruota (utile per estrarre più premi senza ripetizioni) o tenerlo in gioco.",
  },
]

const JSON_LD_FAQ = {
  "@context": "https://schema.org",
  "@type": "FAQPage",
  mainEntity: DOMANDE.map((d) => ({
    "@type": "Question",
    name: d.q,
    acceptedAnswer: { "@type": "Answer", text: d.a },
  })),
}

function mischia(a) {
  const b = a.slice()
  for (let i = b.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1))
    ;[b[i], b[j]] = [b[j], b[i]]
  }
  return b
}

export default function RuotaNomi() {
  useSEO({ title: TITOLO, description: DESCRIZIONE, jsonLd: [JSON_LD, JSON_LD_FAQ] })

  const [tutti, setTutti] = useState([])
  const [nomi, setNomi] = useState([])
  const [nomeFile, setNomeFile] = useState("")
  const [spinning, setSpinning] = useState(false)
  const [live, setLive] = useState("")
  const [vincitore, setVincitore] = useState(null)
  const [muto, setMuto] = useState(false)
  const [cerca, setCerca] = useState("")
  const [nuovoNome, setNuovoNome] = useState("")
  const [quantita, setQuantita] = useState(1)
  const [errore, setErrore] = useState("")

  const canvasRef = useRef(null)
  const fileRef = useRef(null)
  const angleRef = useRef(0)
  const nomiRef = useRef([])
  const rafRef = useRef(0)
  const audioRef = useRef(null)
  const melodiaRef = useRef({ timer: null, step: 0 })
  const mutoRef = useRef(false)

  useEffect(() => {
    trackFunnel("ruota_vista")
  }, [])

  useEffect(() => {
    nomiRef.current = nomi
  }, [nomi])

  useEffect(() => {
    mutoRef.current = muto
  }, [muto])

  const disegna = useCallback(() => {
    const canvas = canvasRef.current
    if (!canvas) return
    const x = canvas.getContext("2d")
    const lista = nomiRef.current
    const n = lista.length
    x.clearRect(0, 0, 2 * R, 2 * R)

    if (!n) {
      x.beginPath()
      x.arc(R, R, R - 6, 0, 7)
      x.fillStyle = "#2a2756"
      x.fill()
      return
    }

    const a = (2 * Math.PI) / n
    x.save()
    x.translate(R, R)
    x.rotate(angleRef.current)
    for (let i = 0; i < n; i++) {
      x.beginPath()
      x.moveTo(0, 0)
      x.arc(0, 0, R - 6, i * a, (i + 1) * a + 0.002)
      x.closePath()
      x.fillStyle = COLORI[i % COLORI.length]
      x.fill()
    }
    if (n <= 60) {
      x.font = "bold " + Math.max(14, Math.min(30, 900 / n)) + "px sans-serif"
      x.textAlign = "right"
      x.textBaseline = "middle"
      for (let i = 0; i < n; i++) {
        x.save()
        x.rotate((i + 0.5) * a)
        x.fillStyle = COLORI[i % COLORI.length] === "#ffc107" ? "#182033" : "#fff"
        x.fillText(lista[i].slice(0, 22), R - 30, 0)
        x.restore()
      }
    }
    x.restore()
    x.beginPath()
    x.arc(R, R, R - 4, 0, 7)
    x.lineWidth = 10
    x.strokeStyle = "#182033"
    x.stroke()
  }, [])

  useEffect(() => {
    disegna()
  }, [nomi, disegna])

  const indiceSotto = () => {
    const n = nomiRef.current.length
    const a = (2 * Math.PI) / n
    let t = (-Math.PI / 2 - angleRef.current) % (2 * Math.PI)
    if (t < 0) t += 2 * Math.PI
    return Math.min(n - 1, Math.floor(t / a))
  }

  /* ---------- musichetta generata dal browser, nessun file audio ---------- */
  const nota = (f, d, type, vol) => {
    const ac = audioRef.current
    if (!ac) return
    const t = ac.currentTime
    const o = ac.createOscillator()
    const g = ac.createGain()
    o.type = type
    o.frequency.value = f
    g.gain.setValueAtTime(vol, t)
    g.gain.exponentialRampToValueAtTime(0.0001, t + d)
    o.connect(g)
    g.connect(ac.destination)
    o.start(t)
    o.stop(t + d)
  }

  const musicaStart = () => {
    if (mutoRef.current) return
    try {
      audioRef.current = audioRef.current || new (window.AudioContext || window.webkitAudioContext)()
      audioRef.current.resume()
    } catch {
      return
    }
    const m = melodiaRef.current
    m.step = 0
    clearInterval(m.timer)
    m.timer = setInterval(() => {
      const f = MELODIA[m.step % MELODIA.length]
      nota(f, 0.18, "triangle", 0.18)
      if (m.step % 4 === 0) nota(f / 4, 0.3, "sine", 0.2)
      m.step++
    }, 140)
  }

  const musicaStop = (vittoria) => {
    const m = melodiaRef.current
    clearInterval(m.timer)
    m.timer = null
    if (vittoria && !mutoRef.current && audioRef.current) {
      ;[523, 659, 784, 1047].forEach((f, i) => setTimeout(() => nota(f, 0.6, "triangle", 0.22), i * 110))
    }
  }

  useEffect(() => {
    const m = melodiaRef.current
    return () => {
      cancelAnimationFrame(rafRef.current)
      clearInterval(m.timer)
      audioRef.current?.close?.().catch(() => {})
    }
  }, [])

  /* ---------- azioni ---------- */
  const reset = () => {
    angleRef.current = 0
    setLive("")
  }

  const importa = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ""
    if (!file) return
    setErrore("")
    try {
      const lista = await leggiElencoNomi(file)
      setTutti(lista)
      setNomi(lista.slice())
      setNomeFile(file.name)
      reset()
      trackEvent("wheel_import", { names: Math.min(lista.length, 1000) })
    } catch (err) {
      setErrore(err.message || "Impossibile leggere il file")
    }
  }

  const svuota = () => {
    if (spinning) return
    setTutti([])
    setNomi([])
    setNomeFile("")
    setErrore("")
    reset()
  }

  const aggiungi = () => {
    if (spinning) return
    const lista = nuovoNome.split(/[;,\n]+/).map((s) => s.trim()).filter(Boolean)
    if (!lista.length) return
    const q = Math.max(1, Math.min(999, parseInt(quantita) || 1))
    const nuovi = lista.flatMap((n) => Array(q).fill(n))
    setTutti((t) => [...t, ...nuovi])
    setNomi((v) => [...v, ...nuovi])
    if (!nomeFile) setNomeFile("Elenco manuale")
    setNuovoNome("")
    setQuantita(1)
  }

  const gira = () => {
    if (spinning || !nomi.length) return
    setSpinning(true)
    musicaStart()
    trackEvent("wheel_spin", { names: Math.min(nomi.length, 1000) })
    trackFunnel("ruota_usata")

    const start = angleRef.current
    const totale = (8 + Math.random() * 4) * 2 * Math.PI + Math.random() * 2 * Math.PI
    const t0 = performance.now()
    let ultimo = ""

    const frame = (t) => {
      const p = Math.min(1, (t - t0) / DURATA_GIRO_MS)
      const e = 1 - Math.pow(1 - p, 4)
      angleRef.current = start + totale * e
      disegna()
      const nome = nomiRef.current[indiceSotto()]
      if (nome !== ultimo) {
        ultimo = nome
        setLive(nome)
      }
      if (p < 1) {
        rafRef.current = requestAnimationFrame(frame)
      } else {
        musicaStop(true)
        setVincitore(nome)
      }
    }
    rafRef.current = requestAnimationFrame(frame)
  }

  const chiudi = (levaVincitore) => {
    if (levaVincitore) {
      const nome = vincitore
      setNomi((v) => v.filter((n) => n !== nome))
      setLive("")
    }
    setVincitore(null)
    setSpinning(false)
  }

  const gruppi = useMemo(() => {
    const m = new Map()
    nomi.forEach((n) => m.set(n, (m.get(n) || 0) + 1))
    return [...m]
  }, [nomi])

  const visibili = gruppi.filter(([n]) => n.toLowerCase().includes(cerca.trim().toLowerCase()))

  const info = tutti.length ? `${nomeFile} · ${nomi.length} voci nella ruota (su ${tutti.length})` : "Nessun nome inserito"

  return (
    <div className={styles.page}>
      <div className="container">
        <header className={styles.intro}>
          <h1>Ruota per estrarre nomi</h1>
          <p>
            Inserisci i nomi (o importa un file Excel), gira la ruota e scopri il vincitore. Gratis, senza registrazione.
          </p>
        </header>

        <section className={styles.tool} aria-label="Ruota per estrarre i nomi">
          <div className={styles.toolbar}>
            <button type="button" className={styles.btn} onClick={() => fileRef.current?.click()}>
              <i className="bi bi-file-earmark-spreadsheet" /> Importa Excel
            </button>
            <button type="button" className={`${styles.btn} ${styles.sec}`} onClick={svuota} disabled={spinning}>
              <i className="bi bi-trash" /> Svuota
            </button>
            <button type="button" className={`${styles.btn} ${styles.sec}`} onClick={() => setMuto((m) => !m)} aria-pressed={muto}>
              <i className={`bi ${muto ? "bi-volume-mute-fill" : "bi-volume-up-fill"}`} /> Musica
            </button>
            <input ref={fileRef} type="file" accept=".xlsx,.csv,.txt" className="d-none" onChange={importa} />
          </div>

          <div className={styles.info} role="status">{errore ? <span className={styles.errore}>{errore}</span> : info}</div>

          <div className={styles.main}>
            <div className={styles.left}>
              <div className={styles.live} aria-live="off">{live || " "}</div>
              <div className={styles.wheelWrap}>
                <canvas ref={canvasRef} width={2 * R} height={2 * R} role="img" aria-label="Ruota con i nomi da estrarre" />
                <div className={styles.pointer} />
                <button type="button" className={styles.spin} onClick={gira} disabled={spinning || !nomi.length}>
                  GIRA
                </button>
              </div>
            </div>

            <div className={styles.side}>
              <div className={styles.sideTop}>
                <b>Nomi disponibili ({gruppi.length})</b>
                <button type="button" className={`${styles.btn} ${styles.sec}`} onClick={() => !spinning && setNomi((v) => mischia(v))} disabled={spinning}>
                  <i className="bi bi-shuffle" /> Mischia
                </button>
              </div>
              <div className={styles.add}>
                <input
                  value={nuovoNome}
                  onChange={(e) => setNuovoNome(e.target.value)}
                  onKeyDown={(e) => e.key === "Enter" && aggiungi()}
                  placeholder="Aggiungi nome (anche più, separati da virgola)"
                  aria-label="Aggiungi nome"
                />
                <input
                  type="number"
                  min="1"
                  max="999"
                  value={quantita}
                  onChange={(e) => setQuantita(e.target.value)}
                  title="Quante volte"
                  aria-label="Quante volte inserire il nome"
                />
                <button type="button" className={styles.btn} onClick={aggiungi} aria-label="Aggiungi">+</button>
              </div>
              <input className={styles.search} value={cerca} onChange={(e) => setCerca(e.target.value)} placeholder="Cerca un nome..." aria-label="Cerca un nome" />
              <div className={styles.list}>
                {!nomi.length ? (
                  <div className={styles.empty}>
                    {tutti.length ? "Ruota vuota: hai estratto tutti!" : "Aggiungi dei nomi o importa un file Excel per iniziare."}
                  </div>
                ) : (
                  visibili.map(([n, k]) => (
                    <div key={n}>
                      {n}
                      <span>×{k}</span>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>
        </section>

        {vincitore !== null && (
          <div className={styles.modal} role="dialog" aria-modal="true" aria-label="Nome estratto">
            <div className={styles.box}>
              <div>Estratto:</div>
              <div className={styles.winner}>{vincitore}</div>
              <div>Vuoi levare il vincitore dalla ruota?</div>
              <p>
                <button type="button" className={styles.btn} onClick={() => chiudi(true)}>Sì, levalo</button>
                <button type="button" className={`${styles.btn} ${styles.sec}`} onClick={() => chiudi(false)}>No, tienilo</button>
              </p>
            </div>
          </div>
        )}

        <section className={styles.text}>
          <h2>Una ruota della fortuna per estrarre un nome a caso</h2>
          <p>
            Ti serve un modo semplice e trasparente per scegliere una persona tra tante? Questa ruota estrae un nome a caso davanti a tutti:
            la usi per un giveaway sui social, per un sorteggio tra colleghi, per decidere chi interroga in classe, chi offre il caffè o chi
            inizia una partita. Funziona da computer, tablet e telefono, e non serve registrarsi.
          </p>

          <h2>Come funziona</h2>
          <ol>
            <li><b>Inserisci i nomi:</b> scrivili uno alla volta o incollane più d'uno separati da virgola, oppure importa un file Excel (.xlsx), CSV o TXT.</li>
            <li><b>Gira la ruota:</b> premi GIRA e aspetta che si fermi sul nome estratto.</li>
            <li><b>Scegli cosa fare del vincitore:</b> levalo dalla ruota per estrarre più premi senza ripetizioni, oppure tienilo in gioco.</li>
          </ol>

          <h2>Per cosa si usa</h2>
          <ul>
            <li>Sorteggi e giveaway tra i partecipanti di un evento o di un profilo social</li>
            <li>Scegliere a caso uno studente, un volontario o un turno di lavoro</li>
            <li>Estrazioni di premi a feste, lotterie tra amici e serate a quiz</li>
            <li>Formare squadre e decidere l'ordine di gioco</li>
          </ul>

          <h2>Domande frequenti</h2>
          <div className={styles.faq}>
            {DOMANDE.map((d) => (
              <details key={d.q}>
                <summary>{d.q}</summary>
                <p>{d.a}</p>
              </details>
            ))}
          </div>

          <div className={styles.cta}>
            <b>Ti piace giocare?</b> Su Midalot trovi quiz, minigiochi e sfide con classifiche e premi.
            {" "}
            <Link to="/register" onClick={() => captureToolCampaign("ruota-dei-nomi")}>Registrati gratis</Link>
            {" "}o{" "}
            <Link to="/crea-il-tuo-evento" onClick={() => captureToolCampaign("ruota-dei-nomi")}>scopri i quiz per il tuo evento</Link>.
          </div>
        </section>
      </div>
    </div>
  )
}
