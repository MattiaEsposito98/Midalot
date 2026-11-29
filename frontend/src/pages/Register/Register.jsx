import { useEffect, useMemo, useState } from "react"
import axios from "axios"
import { Link, useNavigate, useSearchParams } from "react-router-dom"
import css from "./Register.module.css"
import LoaderButton from "../../components/LoaderButton"
import { logError } from "../../utils/logger"
import { API_BASE } from "../../service/api"
import { readGuestKey } from "../../utils/guestChallenge"
import { trackEvent } from "../../utils/analytics"
import { acquisitionPayload } from "../../utils/acquisition"
import { trackFunnel } from "../../utils/funnel"


const REF_KEY = "midalot_ref"


function Register() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [refCode, setRefCode] = useState(() => {
    try {
      return localStorage.getItem(REF_KEY) || ""
    } catch {
      return ""
    }
  })

  // Sfida giocata da ospite: /register?ref=CODICE&sfida=TOKEN (la chiave e' nel browser)
  const guestToken = searchParams.get("sfida") || ""

  // Contatore anonimo del percorso: pagina di registrazione aperta (una volta per scheda).
  useEffect(() => {
    trackFunnel("registrazione_aperta")
  }, [])

  // Link di invito di un amico: /register?ref=CODICE
  useEffect(() => {
    const ref = (searchParams.get("ref") || "").trim().toUpperCase()
    if (!/^[A-Z0-9]{4,16}$/.test(ref)) return
    setRefCode(ref)
    try {
      localStorage.setItem(REF_KEY, ref)
    } catch {
      // archivio non disponibile: il codice resta valido per questa visita
    }
  }, [searchParams])

  const [form, setForm] = useState({
    first_name: "",
    last_name: "",
    nickname: "",
    email: "",
    phone: "",
    password: "",
    password_confirmation: "",
    birth_date: "",
    city_id: "",
    privacy_accepted: false,
    rules_accepted: false,
    website: ""
  })

  const [birthDay, setBirthDay] = useState("")
  const [birthMonth, setBirthMonth] = useState("")
  const [birthYear, setBirthYear] = useState("")

  const [citySearch, setCitySearch] = useState("")
  const [cities, setCities] = useState([])
  const [loading, setLoading] = useState(false)
  const [errors, setErrors] = useState({})
  const [showPassword, setShowPassword] = useState(false)
  const [showPasswordConfirmation, setShowPasswordConfirmation] = useState(false)

  const nicknameRegex = /^(?!.*\.\.)(?!.*\.$)(?!^\.)[a-z0-9._]+$/

  const currentYear = new Date().getFullYear()

  const MONTHS = [
    { value: "01", label: "Gennaio" },
    { value: "02", label: "Febbraio" },
    { value: "03", label: "Marzo" },
    { value: "04", label: "Aprile" },
    { value: "05", label: "Maggio" },
    { value: "06", label: "Giugno" },
    { value: "07", label: "Luglio" },
    { value: "08", label: "Agosto" },
    { value: "09", label: "Settembre" },
    { value: "10", label: "Ottobre" },
    { value: "11", label: "Novembre" },
    { value: "12", label: "Dicembre" },
  ]

  // Niente input type="date": su alcuni dispositivi Samsung il picker nativo
  // non mostra l'icona per digitare la data a mano, obbligando l'utente a
  // scorrere il calendario/le rotelle. Con tre select la digitazione manuale
  // non serve mai.
  const daysInMonth = (month, year) => {
    if (!month) return 31
    const y = year ? Number(year) : 2000 // anno bisestile "neutro" finche' non e' scelto
    return new Date(y, Number(month), 0).getDate()
  }

  const dayOptions = useMemo(() => {
    const max = daysInMonth(birthMonth, birthYear)
    return Array.from({ length: max }, (_, i) => String(i + 1).padStart(2, "0"))
  }, [birthMonth, birthYear])

  const yearOptions = useMemo(() => {
    const years = []
    for (let y = currentYear; y >= currentYear - 100; y--) years.push(String(y))
    return years
  }, [currentYear])

  const updateBirthDate = (day, month, year) => {
    setForm((prev) => ({
      ...prev,
      birth_date: day && month && year ? `${year}-${month}-${day}` : "",
    }))
  }

  const handleBirthDayChange = (e) => {
    const value = e.target.value
    setBirthDay(value)
    updateBirthDate(value, birthMonth, birthYear)
  }

  const handleBirthMonthChange = (e) => {
    const value = e.target.value
    const maxDay = daysInMonth(value, birthYear)
    const clampedDay = birthDay && Number(birthDay) > maxDay ? String(maxDay).padStart(2, "0") : birthDay

    setBirthMonth(value)
    if (clampedDay !== birthDay) setBirthDay(clampedDay)
    updateBirthDate(clampedDay, value, birthYear)
  }

  const handleBirthYearChange = (e) => {
    const value = e.target.value
    const maxDay = daysInMonth(birthMonth, value)
    const clampedDay = birthDay && Number(birthDay) > maxDay ? String(maxDay).padStart(2, "0") : birthDay

    setBirthYear(value)
    if (clampedDay !== birthDay) setBirthDay(clampedDay)
    updateBirthDate(clampedDay, birthMonth, value)
  }

  const isAtLeast14 = (birthDate) => {
    const birth = new Date(birthDate)
    if (Number.isNaN(birth.getTime())) return false

    const today = new Date()
    let age = today.getFullYear() - birth.getFullYear()
    const monthDiff = today.getMonth() - birth.getMonth()

    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
      age--
    }

    return age >= 14
  }

  const handleChange = (e) => {
    let value = e.target.value

    if (e.target.name === "nickname") {
      value = value.replace(/\s/g, "").toLowerCase()
    }

    if (e.target.name === "phone") {
      value = value.replace(/[^\d+\s]/g, "")
    }

    setForm((prev) => ({
      ...prev,
      [e.target.name]: e.target.type === "checkbox" ? e.target.checked : value
    }))
  }

  const searchCities = async (value) => {
    setCitySearch(value)
    setForm((prev) => ({ ...prev, city_id: "" }))

    if (value.length < 2) {
      setCities([])
      return
    }

    try {
      const res = await axios.get(`${API_BASE}/cities/search?q=` + encodeURIComponent(value))
      setCities(res.data)
    } catch (err) {
      logError(err)
    }
  }

  const selectCity = (city) => {
    setForm((prev) => ({
      ...prev,
      city_id: city.id
    }))

    setCitySearch(city.name)
    setCities([])
  }

  const validateForm = () => {
    const newErrors = {}

    if (!form.first_name.trim()) {
      newErrors.first_name = "Il nome e' obbligatorio"
    }

    if (!form.last_name.trim()) {
      newErrors.last_name = "Il cognome e' obbligatorio"
    }

    if (!form.nickname.trim()) {
      newErrors.nickname = "Il nickname e' obbligatorio"
    } else if (form.nickname.length < 3 || form.nickname.length > 30) {
      newErrors.nickname = "Il nickname deve essere tra 3 e 30 caratteri"
    } else if (!nicknameRegex.test(form.nickname)) {
      newErrors.nickname = "Formato nickname non valido"
    }

    if (!form.email.trim()) {
      newErrors.email = "Email obbligatoria"
    }

    if (!form.password) {
      newErrors.password = "Password obbligatoria"
    }

    if (form.password !== form.password_confirmation) {
      newErrors.password_confirmation = "Le password non coincidono"
    }

    if (!form.birth_date) {
      newErrors.birth_date = "Data di nascita obbligatoria"
    } else if (!isAtLeast14(form.birth_date)) {
      newErrors.birth_date = "Devi avere almeno 14 anni per registrarti"
    }

    if (!form.city_id) {
      newErrors.city_id = "Seleziona una citta' valida"
    }

    if (!form.privacy_accepted) {
      newErrors.privacy_accepted = "Devi accettare Privacy Policy e Termini"
    }

    if (!form.rules_accepted) {
      newErrors.rules_accepted = "Devi accettare questa dichiarazione per registrarti"
    }

    setErrors(newErrors)
    return Object.keys(newErrors).length === 0
  }

  function guestPayload() {
    const key = readGuestKey(guestToken)
    return guestToken && key ? { guest_token: guestToken, guest_key: key } : {}
  }

  const handleSubmit = async (e) => {
    e.preventDefault()

    if (!validateForm()) return

    setLoading(true)
    setErrors({})

    try {
      const { first_name, last_name, ...rest } = form
      const name = `${first_name.trim()} ${last_name.trim()}`

      await axios.post(`${API_BASE}/api/register`, {
        ...rest,
        name,
        ref: refCode || undefined,
        ...guestPayload(),
        ...acquisitionPayload(), // da dove arriva (utm / provenienza), per le statistiche delle iscrizioni
      })
      try {
        localStorage.removeItem(REF_KEY)
      } catch {
        // niente da fare
      }

      trackEvent("sign_up", {
        method: "email",
        source: guestPayload().guest_token ? "guest_challenge" : refCode ? "invite_link" : "direct",
        ...acquisitionPayload(),
      })

      alert("Registrazione completata! Controlla la tua email, anche nella cartella spam, per verificare l'account.")
      navigate("/")
    } catch (err) {
      logError(err)

      if (err.response?.status === 422) {
        setErrors(err.response.data.errors || {})
      } else if (err.response?.status === 429) {
        alert("Troppi tentativi di registrazione. Attendi un minuto e riprova.")
      } else {
        alert("Si e' verificato un errore durante la registrazione.")
      }
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className={`${css.registerPage} container`}>
      <div className="row justify-content-center">
        <div className="col-lg-8 col-md-10">
          <div className={`card ${css.registerCard}`}>
            <div className="card-body">
              <div className={css.header}>
                <span className={css.iconBadge}>
                  <i className="bi bi-person-plus-fill"></i>
                </span>
                <h1>Registrazione</h1>
                <p>Crea il tuo account per salvare progressi, storico e training.</p>
              </div>

              <form onSubmit={handleSubmit}>
                <div className={css.honeypot} aria-hidden="true">
                  <label htmlFor="website">Non compilare questo campo</label>
                  <input
                    id="website"
                    name="website"
                    type="text"
                    value={form.website}
                    onChange={handleChange}
                    tabIndex={-1}
                    autoComplete="off"
                  />
                </div>

                <div className="row">
                  <div className="col-6 mb-3">
                    <label className="form-label">Nome</label>
                    <input
                      className="form-control"
                      name="first_name"
                      value={form.first_name}
                      onChange={handleChange}
                      disabled={loading}
                      autoComplete="given-name"
                    />
                    {errors.first_name && <div className="text-danger small mt-1">{errors.first_name}</div>}
                  </div>

                  <div className="col-6 mb-3">
                    <label className="form-label">Cognome</label>
                    <input
                      className="form-control"
                      name="last_name"
                      value={form.last_name}
                      onChange={handleChange}
                      disabled={loading}
                      autoComplete="family-name"
                    />
                    {errors.last_name && <div className="text-danger small mt-1">{errors.last_name}</div>}
                  </div>
                  {errors.name && <div className="text-danger small mb-2">{errors.name}</div>}
                </div>

                <div className="row">
                  <div className="col-12 mb-3">
                    <label className="form-label">Nickname</label>
                    <input
                      className="form-control"
                      name="nickname"
                      value={form.nickname}
                      placeholder="es. mario.rossi_12"
                      onChange={handleChange}
                      disabled={loading}
                      autoComplete="username"
                    />
                    {errors.nickname && <div className="text-danger small mt-1">{errors.nickname}</div>}
                  </div>
                </div>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label">Email</label>
                    <input
                      className="form-control"
                      name="email"
                      type="email"
                      value={form.email}
                      onChange={handleChange}
                      disabled={loading}
                      autoComplete="email"
                    />
                    {errors.email && <div className="text-danger small mt-1">{errors.email}</div>}
                  </div>

                  <div className="col-md-6 mb-3">
                    <label className="form-label">Cellulare <span className="text-muted">(opzionale)</span></label>
                    <input
                      className="form-control"
                      name="phone"
                      type="tel"
                      value={form.phone}
                      placeholder="es. +39 333 1234567"
                      onChange={handleChange}
                      disabled={loading}
                      autoComplete="tel"
                    />
                    {errors.phone && <div className="text-danger small mt-1">{errors.phone}</div>}
                  </div>
                </div>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label">Data di nascita</label>
                    <div className="row g-2">
                      <div className="col-4">
                        <select
                          className="form-select"
                          aria-label="Giorno di nascita"
                          value={birthDay}
                          onChange={handleBirthDayChange}
                          disabled={loading}
                        >
                          <option value="">GG</option>
                          {dayOptions.map((d) => (
                            <option key={d} value={d}>{d}</option>
                          ))}
                        </select>
                      </div>

                      <div className="col-4">
                        <select
                          className="form-select"
                          aria-label="Mese di nascita"
                          value={birthMonth}
                          onChange={handleBirthMonthChange}
                          disabled={loading}
                        >
                          <option value="">Mese</option>
                          {MONTHS.map((m) => (
                            <option key={m.value} value={m.value}>{m.label}</option>
                          ))}
                        </select>
                      </div>

                      <div className="col-4">
                        <select
                          className="form-select"
                          aria-label="Anno di nascita"
                          value={birthYear}
                          onChange={handleBirthYearChange}
                          disabled={loading}
                        >
                          <option value="">Anno</option>
                          {yearOptions.map((y) => (
                            <option key={y} value={y}>{y}</option>
                          ))}
                        </select>
                      </div>
                    </div>
                    {errors.birth_date && <div className="text-danger small mt-1">{errors.birth_date}</div>}
                  </div>

                  <div className={`col-md-6 mb-3 ${css.cityWrapper}`}>
                    <label className="form-label">Comune</label>
                    <input
                      className="form-control"
                      placeholder="Cerca comune"
                      value={citySearch}
                      onChange={(e) => searchCities(e.target.value)}
                      disabled={loading}
                      autoComplete="address-level2"
                    />

                    {cities.length > 0 && (
                      <div className={css.cityDropdown}>
                        {cities.map((city) => (
                          <button
                            type="button"
                            key={city.id}
                            className={css.cityItem}
                            onClick={() => selectCity(city)}
                          >
                            {city.name}
                          </button>
                        ))}
                      </div>
                    )}

                    {errors.city_id && <div className="text-danger small mt-1">{errors.city_id}</div>}
                  </div>
                </div>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label">Password</label>
                    <div className={css.passwordWrapper}>
                      <input
                        type={showPassword ? "text" : "password"}
                        className="form-control"
                        name="password"
                        value={form.password}
                        onChange={handleChange}
                        disabled={loading}
                        autoComplete="new-password"
                      />

                      <button
                        type="button"
                        className={css.passwordToggle}
                        onClick={() => setShowPassword((prev) => !prev)}
                        disabled={loading}
                        aria-label={showPassword ? "Nascondi password" : "Mostra password"}
                      >
                        <i className={`bi ${showPassword ? "bi-eye-slash" : "bi-eye"}`}></i>
                      </button>
                    </div>
                    {errors.password && <div className="text-danger small mt-1">{errors.password}</div>}
                  </div>

                  <div className="col-md-6 mb-3">
                    <label className="form-label">Conferma password</label>
                    <div className={css.passwordWrapper}>
                      <input
                        type={showPasswordConfirmation ? "text" : "password"}
                        className="form-control"
                        name="password_confirmation"
                        value={form.password_confirmation}
                        onChange={handleChange}
                        disabled={loading}
                        autoComplete="new-password"
                      />

                      <button
                        type="button"
                        className={css.passwordToggle}
                        onClick={() => setShowPasswordConfirmation((prev) => !prev)}
                        disabled={loading}
                        aria-label={showPasswordConfirmation ? "Nascondi conferma password" : "Mostra conferma password"}
                      >
                        <i className={`bi ${showPasswordConfirmation ? "bi-eye-slash" : "bi-eye"}`}></i>
                      </button>
                    </div>
                    {errors.password_confirmation && (
                      <div className="text-danger small mt-1">{errors.password_confirmation}</div>
                    )}
                  </div>
                </div>

                <div className={`form-check mt-3 ${css.legalCheck}`}>
                  <input
                    id="rules_accepted"
                    className="form-check-input"
                    name="rules_accepted"
                    type="checkbox"
                    checked={form.rules_accepted}
                    onChange={handleChange}
                    disabled={loading}
                  />
                  <label className="form-check-label" htmlFor="rules_accepted">
                    Dichiaro di aver compiuto almeno 14 anni e, se minorenne, di disporre del consenso dei
                    genitori/tutori, e di aver letto e accettato il{" "}
                    <Link to="/regolamento" target="_blank" rel="noopener noreferrer">Regolamento</Link> e
                    l'<Link to="/privacy" target="_blank" rel="noopener noreferrer">Informativa Privacy</Link>.
                  </label>
                  {errors.rules_accepted && (
                    <div className="text-danger small mt-1">{errors.rules_accepted}</div>
                  )}
                </div>

                <div className={`form-check mt-2 ${css.legalCheck}`}>
                  <input
                    id="privacy_accepted"
                    className="form-check-input"
                    name="privacy_accepted"
                    type="checkbox"
                    checked={form.privacy_accepted}
                    onChange={handleChange}
                    disabled={loading}
                  />
                  <label className="form-check-label" htmlFor="privacy_accepted">
                    Ho letto e accetto la <Link to="/privacy" target="_blank" rel="noopener noreferrer">Privacy Policy</Link>, i{" "}
                    <Link to="/termini" target="_blank" rel="noopener noreferrer">Termini</Link> e la{" "}
                    <Link to="/cookie" target="_blank" rel="noopener noreferrer">Cookie Policy</Link>.
                  </label>
                  {errors.privacy_accepted && (
                    <div className="text-danger small mt-1">{errors.privacy_accepted}</div>
                  )}
                </div>

                <LoaderButton
                  type="submit"
                  loading={loading}
                  className={`btn btn-primary w-100 mt-3 ${css.submitBtn}`}
                >
                  Registrati
                </LoaderButton>

                <div className={css.switchText}>
                  Hai gia' un account? <Link to="/login">Accedi</Link>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}

export default Register
