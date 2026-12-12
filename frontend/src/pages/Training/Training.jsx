import { useEffect, useMemo, useState } from "react"
import { Link, useParams, useSearchParams } from "react-router-dom"
import { useAuth } from "../../context/useAuth"
import { useSEO } from "../../hooks/useSEO"
import styles from "./Training.module.css"
import { logError } from "../../utils/logger"
import { formatQuizScore } from "../../utils/quizScore"
import { API_BASE } from "../../service/api"
import UserAvatar from "../../components/UserAvatar/UserAvatar"
import UserTitle from "../../components/UserAvatar/UserTitle"
import TrainingCard from "./TrainingCard"
import { SORTS, isNewQuiz, matchesSearch } from "./trainingUtils"

const SHOWCASE_COUNT = 6

function authHeaders(token) {
  return token ? { Accept: "application/json", Authorization: `Bearer ${token}` } : { Accept: "application/json" }
}

/** Barra con ricerca, ordine e (per chi e' collegato) "nascondi i gia' giocati". */
function Toolbar({ params, setParam, showSort = true, showHidePlayed = false, placeholder }) {
  const q = params.get("q") || ""
  const sort = params.get("sort") || ""
  const hide = params.get("nascondi") === "1"

  return (
    <div className={styles.toolbar}>
      <div className={styles.searchBox}>
        <i className="bi bi-search"></i>
        <input
          type="search"
          value={q}
          onChange={(e) => setParam("q", e.target.value)}
          placeholder={placeholder}
          aria-label="Cerca un training"
          className={styles.searchInput}
        />
        {q && (
          <button type="button" className={styles.clearBtn} onClick={() => setParam("q", "")} aria-label="Cancella la ricerca">
            <i className="bi bi-x-lg"></i>
          </button>
        )}
      </div>

      {showSort && (
        <select
          className={`form-select ${styles.sortSelect}`}
          value={sort}
          onChange={(e) => setParam("sort", e.target.value)}
          aria-label="Ordina i training"
        >
          <option value="">Ordina: consigliati</option>
          {Object.entries(SORTS).map(([key, item]) => (
            <option key={key} value={key}>
              Ordina: {item.label}
            </option>
          ))}
        </select>
      )}

      {showHidePlayed && (
        <label className={styles.checkLabel}>
          <input type="checkbox" checked={hide} onChange={(e) => setParam("nascondi", e.target.checked ? "1" : "")} />
          Nascondi quelli già giocati
        </label>
      )}
    </div>
  )
}

function Training() {
  const { categorySlug } = useParams()
  const [searchParams, setSearchParams] = useSearchParams()
  const subcategorySlug = searchParams.get("subcategory") || ""
  const q = searchParams.get("q") || ""
  const sortKey = searchParams.get("sort") || ""
  const catFilter = searchParams.get("cat") || ""
  const subFilter = searchParams.get("sub") || ""
  const hidePlayed = searchParams.get("nascondi") === "1"
  const showAll = searchParams.get("tutti") === "1"
  const { token } = useAuth()
  const [categories, setCategories] = useState([])
  const [allQuizzes, setAllQuizzes] = useState([])
  const [categoryData, setCategoryData] = useState(null)
  const [progress, setProgress] = useState(null)
  const [leaderboard, setLeaderboard] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState("")

  // Aggiorna un parametro dell'indirizzo senza riempire la cronologia: l'indirizzo resta condivisibile.
  function setParam(key, value) {
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev)
        if (value) next.set(key, value)
        else next.delete(key)
        return next
      },
      { replace: true }
    )
  }

  useEffect(() => {
    async function loadBase() {
      try {
        setLoading(true)
        setError("")

        const [catsRes, quizzesRes] = await Promise.all([
          fetch(`${API_BASE}/api/training/categories`, { headers: { Accept: "application/json" } }),
          fetch(`${API_BASE}/api/training/quizzes`, { headers: authHeaders(token) }),
        ])
        const catsData = await catsRes.json()

        if (!catsRes.ok) {
          setError(catsData.message || "Errore nel caricamento del training")
          return
        }

        setCategories(catsData.categories || [])
        if (quizzesRes.ok) {
          const quizzesData = await quizzesRes.json()
          setAllQuizzes(quizzesData.quizzes || [])
        }

        if (token) {
          const progressRes = await fetch(`${API_BASE}/api/training/progress`, { headers: authHeaders(token) })
          const progressData = await progressRes.json()
          if (progressRes.ok) setProgress(progressData)
        }
      } catch (err) {
        logError(err)
        setError("Errore di connessione")
      } finally {
        setLoading(false)
      }
    }

    loadBase()
  }, [token])

  useEffect(() => {
    async function loadCategory() {
      if (!categorySlug) {
        setCategoryData(null)
        setLeaderboard(null)
        return
      }

      try {
        setError("")

        const query = subcategorySlug ? `?subcategory=${encodeURIComponent(subcategorySlug)}` : ""
        const res = await fetch(`${API_BASE}/api/training/categories/${categorySlug}/quizzes${query}`, {
          headers: authHeaders(token),
        })
        const data = await res.json()

        if (!res.ok) {
          setError(data.message || "Categoria training non disponibile")
          return
        }

        setCategoryData(data)

        if (token) {
          const leaderboardRes = await fetch(`${API_BASE}/api/training/categories/${categorySlug}/leaderboard`, {
            headers: authHeaders(token),
          })
          const leaderboardData = await leaderboardRes.json()
          if (leaderboardRes.ok) setLeaderboard(leaderboardData)
        }
      } catch (err) {
        logError(err)
        setError("Errore di connessione")
      }
    }

    loadCategory()
  }, [categorySlug, subcategorySlug, token])

  const progressBySlug = useMemo(() => {
    const map = {}
    ;(progress?.categories || []).forEach((item) => {
      map[item.category.slug] = item
    })
    return map
  }, [progress])

  const activeSubcategory = useMemo(() => {
    if (!subcategorySlug) return null
    return (categoryData?.subcategories || []).find((sub) => sub.slug === subcategorySlug) || null
  }, [categoryData, subcategorySlug])

  // --- Pagina principale: novita', piu' giocati, risultati filtrati ---
  const newest = useMemo(() => [...allQuizzes].sort(SORTS.new.compare), [allQuizzes])
  const recent = useMemo(() => {
    const fresh = newest.filter(isNewQuiz)
    return (fresh.length > 0 ? fresh : newest).slice(0, SHOWCASE_COUNT)
  }, [newest])
  const popular = useMemo(
    () =>
      [...allQuizzes]
        .filter((quiz) => (quiz.plays_count || 0) > 0)
        .sort(SORTS.popular.compare)
        .slice(0, SHOWCASE_COUNT),
    [allQuizzes]
  )

  const filtersActive = Boolean(q || catFilter || sortKey || hidePlayed || showAll)
  const results = useMemo(() => {
    if (!filtersActive) return []
    const sorter = (SORTS[sortKey] || SORTS.new).compare
    return allQuizzes
      .filter(
        (quiz) =>
          (!catFilter || quiz.category?.slug === catFilter) &&
          (!subFilter || quiz.subcategory?.slug === subFilter) &&
          matchesSearch(quiz, q) &&
          !(hidePlayed && quiz.played)
      )
      .sort(sorter)
  }, [allQuizzes, filtersActive, q, catFilter, subFilter, sortKey, hidePlayed])

  // Sottocategorie della categoria scelta nel filtro (es. Cinema e TV -> Film, Serie TV).
  const activeCategory = categories.find((c) => c.slug === catFilter) || null

  // Cambiando categoria si azzera la sottocategoria (appartiene a quella vecchia).
  function selectCategory(slug) {
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev)
        next.delete("sub")
        if (slug) next.set("cat", slug)
        else next.delete("cat")
        return next
      },
      { replace: true }
    )
  }

  // --- Pagina di categoria: ricerca e ordine sui training della categoria ---
  const categoryQuizzes = useMemo(() => {
    if (!categoryData) return []
    const sorter = sortKey ? SORTS[sortKey]?.compare : null
    const list = categoryData.quizzes.filter((quiz) => matchesSearch(quiz, q) && !(hidePlayed && quiz.played))
    return sorter ? [...list].sort(sorter) : list
  }, [categoryData, q, sortKey, hidePlayed])

  function clearFilters() {
    setSearchParams({}, { replace: true })
  }

  useSEO(
    categoryData
      ? {
          title: `Quiz ${categoryData.category.name} | Training Gratis su Midalot`,
          jsonLd: {
            "@context": "https://schema.org",
            "@type": "BreadcrumbList",
            itemListElement: [
              { "@type": "ListItem", position: 1, name: "Midalot", item: "https://midalot.live/" },
              { "@type": "ListItem", position: 2, name: "Training", item: "https://midalot.live/training" },
              {
                "@type": "ListItem",
                position: 3,
                name: `Quiz ${categoryData.category.name}`,
                item: `https://midalot.live/training/${categoryData.category.slug}`,
              },
            ],
          },
          description: (
            categoryData.category.description ||
            `Allenati con i quiz di ${categoryData.category.name} su Midalot: giocabile gratis anche senza registrazione.`
          ).slice(0, 160),
        }
      : {
          title: "Training Quiz per Categoria | Anime, Sport, Cinema, Storia | Midalot",
          description:
            "Allenati gratis con i quiz training di Midalot: Anime, Sport, Cinema e TV, Storia, Geografia, Scienze, Matematica e Logica, Musica e altro. Giocabile anche senza registrazione.",
        }
  )

  if (loading) {
    return (
      <div className={`container-wide ${styles.loadingWrap}`}>
        <div className="spinner-border"></div>
        <p className={styles.loadingText}>Caricamento training...</p>
      </div>
    )
  }

  if (error) {
    return (
      <div className={`container-wide ${styles.page}`}>
        <div className="alert alert-danger">{error}</div>
      </div>
    )
  }

  return (
    <div className={`container-wide ${styles.page}`}>
      <div className={styles.hero}>
        <span className={styles.eyebrow}>
          <i className="bi bi-lightning-charge-fill"></i>
          Allenamento
        </span>
        <h1 className={styles.title}>{categoryData ? `Quiz ${categoryData.category.name}` : "Training"}</h1>
        <p className={styles.subtitle}>
          Allenati per categoria con quiz casuali. Gli ospiti possono provare liberamente; gli utenti registrati salvano progressi e classifiche.
        </p>
      </div>

      {!token && (
        <div className="alert alert-info">
          Puoi giocare anche senza account. Registrati per salvare le tue sessioni di training e vedere i tuoi progressi.
        </div>
      )}

      {token && progress && (
        <div className={styles.stats}>
          <div className={styles.statCard}>
            <span>Categorie allenate</span>
            <strong>{progress.categories?.length || 0}</strong>
          </div>
          <div className={styles.statCard}>
            <span>Sessioni salvate</span>
            <strong>{progress.recent_attempts?.length || 0}</strong>
          </div>
          <div className={styles.statCard}>
            <span>Miglior punteggio</span>
            <strong>{formatQuizScore(Math.max(0, ...(progress.categories || []).map((item) => item.best_score || 0)))}</strong>
          </div>
        </div>
      )}

      {!categorySlug && (
        <>
          <section className={styles.section}>
            <Toolbar
              params={searchParams}
              setParam={setParam}
              showHidePlayed={Boolean(token)}
              placeholder={`Cerca tra ${allQuizzes.length} training (es. Disney, Harry Potter, capitali...)`}
            />

            <div className={styles.chipBar} role="group" aria-label="Filtra per categoria">
              <button
                type="button"
                className={`${styles.chip} ${!catFilter ? styles.chipActive : ""}`}
                onClick={() => selectCategory("")}
              >
                Tutte
              </button>
              {categories.map((category) => (
                <button
                  type="button"
                  key={category.id}
                  className={`${styles.chip} ${catFilter === category.slug ? styles.chipActive : ""}`}
                  onClick={() => selectCategory(catFilter === category.slug ? "" : category.slug)}
                >
                  {category.name} <span className={styles.chipCount}>{category.quizzes_count}</span>
                </button>
              ))}
            </div>

            {activeCategory?.subcategories?.length > 0 && (
              <div className={`${styles.pillBar} mt-3 mb-0`} role="group" aria-label={`Sottocategorie di ${activeCategory.name}`}>
                <button type="button" className={`${styles.pill} ${!subFilter ? styles.pillActive : ""}`} onClick={() => setParam("sub", "")}>
                  <span className={styles.pillLabel}>Tutte</span>
                </button>
                {activeCategory.subcategories.map((sub) => (
                  <button
                    type="button"
                    key={sub.id}
                    className={`${styles.pill} ${subFilter === sub.slug ? styles.pillActive : ""}`}
                    onClick={() => setParam("sub", subFilter === sub.slug ? "" : sub.slug)}
                  >
                    {sub.image ? (
                      <span className={styles.pillThumb}>
                        <img src={sub.image} alt="" />
                      </span>
                    ) : (
                      <span className={styles.pillThumbEmpty}>
                        <i className="bi bi-image"></i>
                      </span>
                    )}
                    <span className={styles.pillLabel}>{sub.name}</span>
                  </button>
                ))}
              </div>
            )}
          </section>

          {filtersActive ? (
            <section className={styles.section}>
              <div className={styles.resultsHeader}>
                <h2 className={`${styles.sectionTitle} mb-0`}>
                  {results.length} {results.length === 1 ? "training trovato" : "training trovati"}
                </h2>
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={clearFilters}>
                  Azzera i filtri
                </button>
              </div>
              <div className={styles.resultsGrid}>
                {results.map((quiz) => (
                  <TrainingCard key={quiz.id} quiz={quiz} token={token} showCategory />
                ))}
              </div>
              {results.length === 0 && (
                <div className="alert alert-info mb-0 mt-3">
                  Nessun training corrisponde alla ricerca. Prova con un'altra parola o azzera i filtri.
                </div>
              )}
            </section>
          ) : (
            <>
              {recent.length > 0 && (
                <section className={styles.section}>
                  <div className={styles.resultsHeader}>
                    <h2 className={`${styles.sectionTitle} mb-0`}>
                      <i className="bi bi-stars"></i> Novità
                    </h2>
                    <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setParam("sort", "new")}>
                      Vedi tutte le novità
                    </button>
                  </div>
                  <div className={styles.resultsGrid}>
                    {recent.map((quiz) => (
                      <TrainingCard key={quiz.id} quiz={quiz} token={token} showCategory />
                    ))}
                  </div>
                </section>
              )}

              {popular.length > 0 && (
                <section className={styles.section}>
                  <div className={styles.resultsHeader}>
                    <h2 className={`${styles.sectionTitle} mb-0`}>
                      <i className="bi bi-fire"></i> I più giocati
                    </h2>
                    <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setParam("sort", "popular")}>
                      Vedi la classifica completa
                    </button>
                  </div>
                  <div className={styles.resultsGrid}>
                    {popular.map((quiz) => (
                      <TrainingCard key={quiz.id} quiz={quiz} token={token} showCategory />
                    ))}
                  </div>
                </section>
              )}

              <section className={styles.section}>
                <div className={styles.resultsHeader}>
                  <h2 className={`${styles.sectionTitle} mb-0`}>Scegli una categoria</h2>
                  <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setParam("tutti", "1")}>
                    Vedi tutti i {allQuizzes.length} training
                  </button>
                </div>
                <div className={styles.grid}>
                  {categories.map((category) => {
                    const stats = progressBySlug[category.slug]
                    return (
                      <div className={styles.card} key={category.id}>
                        <div className={styles.cardHeader}>
                          {category.image && (
                            <div className={styles.cardImageWrap}>
                              <img src={category.image} alt="" className={styles.cardImage} loading="lazy" />
                            </div>
                          )}
                          <div className={styles.cardHeaderText}>
                            <h3 className={styles.cardTitle}>{category.name}</h3>
                            <p className={`${styles.muted} mb-0`}>{category.description || "Training disponibili per questa categoria."}</p>
                            <small className={styles.muted}>
                              {category.quizzes_count} training
                            </small>
                          </div>
                        </div>
                        <div className="d-grid gap-2 mt-3">
                          {stats && (
                            <small className={styles.muted}>
                              Miglior punteggio: <strong>{formatQuizScore(stats.best_score)}</strong>
                            </small>
                          )}
                          <Link to={`/training/${category.slug}`} className="btn btn-primary">
                            Apri categoria
                          </Link>
                        </div>
                      </div>
                    )
                  })}
                </div>
              </section>
            </>
          )}
        </>
      )}

      {categorySlug && categoryData && (
        <>
          <section className={styles.section}>
            <div className="d-flex justify-content-between align-items-center gap-3 mb-3">
              <div>
                <h2 className={styles.sectionTitle}>{categoryData.category.name}</h2>
                <p className={`${styles.muted} mb-0`}>{categoryData.category.description || "Scegli un training e inizia."}</p>
              </div>
              <Link to="/training" className="btn btn-outline-secondary">
                Categorie
              </Link>
            </div>

            {(categoryData.quizzes.length > 4 || q || sortKey || hidePlayed) && (
              <Toolbar
                params={searchParams}
                setParam={setParam}
                showHidePlayed={Boolean(token)}
                placeholder={`Cerca in ${categoryData.category.name}`}
              />
            )}

            {categoryData.subcategories?.length > 0 && (
              <div className={styles.subcategorySection}>
                <div className={styles.pillBar}>
                  <Link
                    to={`/training/${categorySlug}`}
                    className={`${styles.pill} ${!subcategorySlug ? styles.pillActive : ""}`}
                  >
                    <span className={styles.pillLabel}>Tutte</span>
                  </Link>

                  {categoryData.subcategories.map((sub) => (
                    <Link
                      key={sub.id}
                      to={`/training/${categorySlug}?subcategory=${sub.slug}`}
                      className={`${styles.pill} ${subcategorySlug === sub.slug ? styles.pillActive : ""}`}
                    >
                      {sub.image ? (
                        <span className={styles.pillThumb}>
                          <img src={sub.image} alt="" />
                        </span>
                      ) : (
                        <span className={styles.pillThumbEmpty}>
                          <i className="bi bi-image"></i>
                        </span>
                      )}
                      <span className={styles.pillLabel}>{sub.name}</span>
                    </Link>
                  ))}
                </div>

                {activeSubcategory && (
                  <div className={styles.subcategoryHero} key={activeSubcategory.slug}>
                    {activeSubcategory.image ? (
                      <div className={styles.heroImageWrap}>
                        <img src={activeSubcategory.image} alt="" className={styles.heroImage} />
                      </div>
                    ) : (
                      <div className={`${styles.heroImageWrap} ${styles.heroImageEmpty}`}>
                        <i className="bi bi-collection-play"></i>
                      </div>
                    )}
                    <div className={styles.heroText}>
                      <h3 className={styles.heroTitle}>{activeSubcategory.name}</h3>
                      <p className={`${styles.heroMeta} mb-0`}>{activeSubcategory.quizzes_count} quiz disponibili</p>
                    </div>
                  </div>
                )}
              </div>
            )}

            <div>
              <div className={styles.resultsGrid}>
                {categoryQuizzes.map((quiz) => (
                  <TrainingCard key={quiz.id} quiz={quiz} token={token} />
                ))}
              </div>

              {categoryData.quizzes.length === 0 && (
                <div className="alert alert-info mb-0">Nessun training disponibile in questa categoria.</div>
              )}
              {categoryData.quizzes.length > 0 && categoryQuizzes.length === 0 && (
                <div className="alert alert-info mb-0">
                  Nessun training corrisponde alla ricerca.{" "}
                  <button type="button" className="btn btn-link p-0 align-baseline" onClick={() => setParam("q", "")}>
                    Cancella la ricerca
                  </button>
                </div>
              )}
            </div>
          </section>

          {token && leaderboard && (
            <section className={styles.section}>
              <h2 className={styles.sectionTitle}>Classifica categoria</h2>
              {(leaderboard.results || []).length === 0 && (
                <p className={styles.muted}>Ancora nessun risultato salvato.</p>
              )}
              {(leaderboard.results || []).slice(0, 10).map((row) => (
                <div className={styles.leaderboardRow} key={`${row.position}-${row.nickname}-${row.score}`}>
                  <span>
                    <strong>#{row.position}</strong> <UserAvatar url={row.avatar_url} frame={row.avatar_frame} name={row.nickname} size={26} /> {row.nickname} <UserTitle title={row.avatar_title} />
                  </span>
                  <span>
                    {formatQuizScore(row.score)} punti · {row.correct_answers}/{row.total_questions}
                  </span>
                </div>
              ))}
            </section>
          )}

          {!token && (
            <div className="alert alert-warning">
              Le classifiche e i progressi sono visibili solo agli utenti registrati.
            </div>
          )}
        </>
      )}

      {token && progress?.recent_attempts?.length > 0 && (
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Ultime sessioni</h2>
          {progress.recent_attempts.map((attempt) => (
            <div className={styles.historyRow} key={attempt.id}>
              <span>
                <strong>{attempt.category_name}</strong> · {attempt.quiz_title}
              </span>
              <span>
                {formatQuizScore(attempt.score)} punti · {attempt.correct_answers}/{attempt.total_questions}
              </span>
            </div>
          ))}
        </section>
      )}
    </div>
  )
}

export default Training
