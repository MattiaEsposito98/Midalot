import { lazy, Suspense, useEffect } from "react"
import { Routes, Route, Navigate, useLocation } from "react-router-dom"

import { initAnalytics, trackPageview } from "./utils/analytics"
import { captureAcquisition, persistAcquisition } from "./utils/acquisition"
import { trackFunnel } from "./utils/funnel"
import { useRouteSeo } from "./hooks/useRouteSeo"
import { useCookieConsent } from "./hooks/useCookieConsent"
import CookieBanner from "./components/CookieBanner/CookieBanner"
import AvatarNews from "./components/AvatarNews/AvatarNews"

import PublicLayout from "./layouts/PublicLayout"
import PrivateLayout from "./layouts/PrivateLayout"
import TrainingLayout from "./layouts/TrainingLayout"
import ProtectedRoute from "./routes/ProtectedRoute"

import Home from "./pages/Home/Home"
import PageLoader from "./components/PageLoader"

// Ogni pagina (tranne la home) si scarica solo quando la si apre: il primo caricamento
// da telefono e' molto piu' leggero. Il 3D dell'avatar (three.js) resta a parte.
const Login = lazy(() => import("./pages/Login/Login"))
const Register = lazy(() => import("./pages/Register/Register"))
const QuizOneShot = lazy(() => import("./pages/QuizOneShot/QuizOneShot"))
const Quiz = lazy(() => import("./pages/Quiz/Quiz"))
const QuizReview = lazy(() => import("./pages/QuizReview/QuizReview"))
const Profilo = lazy(() => import("./pages/Profilo/Profilo"))
const Invita = lazy(() => import("./pages/Invita/Invita"))
const SfidaAmico = lazy(() => import("./pages/Sfide/SfidaAmico"))
const ForgotPassword = lazy(() => import("./pages/ForgotPassword/ForgotPassword"))
const ResetPassword = lazy(() => import("./pages/ResetPassword/ResetPassword"))
const VerificaEmail = lazy(() => import("./pages/VerificaEmail/VerificaEmail"))
const Storico = lazy(() => import("./pages/Storico/Storico"))
const CambiaPassword = lazy(() => import("./pages/CambiaPassword/CambiaPassword"))
const Leaderboard = lazy(() => import("./pages/Leaderboard/Leaderboard"))
const Sfide = lazy(() => import("./pages/Sfide/Sfide"))
const NuovaSfida = lazy(() => import("./pages/Sfide/NuovaSfida"))
const SfidaDettaglio = lazy(() => import("./pages/Sfide/SfidaDettaglio"))
const SfidaPlay = lazy(() => import("./pages/Sfide/SfidaPlay"))
const SfidaLive = lazy(() => import("./pages/Sfide/SfidaLive"))
const Training = lazy(() => import("./pages/Training/Training"))
const TrainingPlay = lazy(() => import("./pages/Training/TrainingPlay"))
const TrainingLeaderboard = lazy(() => import("./pages/Training/TrainingLeaderboard"))
const LegalPage = lazy(() => import("./pages/Legal/LegalPage"))
const Regolamento = lazy(() => import("./pages/Regolamento/Regolamento"))
const ChiSiamo = lazy(() => import("./pages/ChiSiamo/ChiSiamo"))
const CreaEvento = lazy(() => import("./pages/CreaEvento/CreaEvento"))
const ServiziDigitali = lazy(() => import("./pages/ServiziDigitali/ServiziDigitali"))
const Classifiche = lazy(() => import("./pages/Classifiche/Classifiche"))
const RuotaNomi = lazy(() => import("./pages/RuotaNomi/RuotaNomi"))
const CampagnaDm = lazy(() => import("./pages/Campagna/CampagnaDm"))
const Midalario = lazy(() => import("./pages/Midalario/Midalario"))
const MidalarioRoom = lazy(() => import("./pages/Midalario/MidalarioRoom"))
const MinigiochiList = lazy(() => import("./pages/Minigiochi/MinigiochiList"))
const MinigiocoPlay = lazy(() => import("./pages/Minigiochi/MinigiocoPlay"))
const MinigiocoReview = lazy(() => import("./pages/Minigiochi/MinigiocoReview"))
const Calendario = lazy(() => import("./pages/Calendario/Calendario"))
const Avatar = lazy(() => import("./pages/Avatar/Avatar"))

function App() {
  const location = useLocation()
  const { consent } = useCookieConsent()
  useRouteSeo(location.pathname)

  // Da dove arriva la visita (utm o provenienza): letta una volta all'apertura del sito.
  useEffect(() => {
    captureAcquisition()
    trackFunnel("visita") // contatore anonimo, una volta per scheda (dopo aver letto l'origine)
  }, [])

  useEffect(() => {
    if (consent === "accepted") {
      persistAcquisition() // con il consenso la prima origine si conserva 30 giorni
      initAnalytics()
    }
  }, [consent])

  useEffect(() => {
    if (consent !== "accepted") return undefined

    // Parte quando il titolo della pagina si e' stabilizzato; cambiando pagina prima, si annulla.
    // Solo il percorso: la query string puo' contenere token ed email (es. reset password).
    return trackPageview(location.pathname)
  }, [location, consent])

  return (
    <>
      <CookieBanner />
      <AvatarNews />
      <Suspense fallback={<PageLoader />}>
      <Routes>
        {/* Indirizzo breve per i messaggi ai clienti: /ig/<settore> -> servizi digitali con origine instagram / dm */}
        <Route path="/ig/:sector?" element={<CampagnaDm />} />
        <Route path="/mail/:sector?" element={<CampagnaDm source="email" medium="outreach" prefix="email" />} />

        {/* AREA PUBBLICA */}
        <Route element={<PublicLayout />}>
          <Route path="/" element={<Home />} />
          <Route path="/chi-siamo" element={<ChiSiamo />} />
          <Route path="/crea-il-tuo-evento" element={<CreaEvento />} />
          <Route path="/servizi-digitali" element={<ServiziDigitali />} />
          <Route path="/classifiche" element={<Classifiche />} />
          <Route path="/ruota-dei-nomi" element={<RuotaNomi />} />
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
          <Route path="/forgot-password" element={<ForgotPassword />} />
          <Route path="/reset-password" element={<ResetPassword />} />
          <Route path="/verifica-email" element={<VerificaEmail />} />
          <Route path="/privacy" element={<LegalPage type="privacy" />} />
          <Route path="/termini" element={<LegalPage type="terms" />} />
          <Route path="/cookie" element={<LegalPage type="cookies" />} />
          <Route path="/regolamento" element={<Regolamento />} />
          <Route path="/sfida-amico/:token" element={<SfidaAmico />} />
        </Route>

        {/* TRAINING PUBBLICO / UTENTI */}
        <Route element={<TrainingLayout />}>
          <Route path="/training" element={<Training />} />
          <Route path="/training/:categorySlug" element={<Training />} />
          <Route path="/training/play/:id" element={<TrainingPlay />} />
          <Route path="/training/play/:id/leaderboard" element={<TrainingLeaderboard />} />
          <Route path="/calendario" element={<Calendario />} />
        </Route>

        {/* AREA PRIVATA */}
        <Route
          element={
            <ProtectedRoute>
              <PrivateLayout />
            </ProtectedRoute>
          }
        >
          <Route path="/quiz-one-shot" element={<QuizOneShot />} />
          <Route path="/dashboard" element={<Navigate to="/quiz-one-shot" replace />} />
          <Route path="/quiz/:id" element={<Quiz />} />
          <Route path="/storico" element={<Storico />} />
          <Route path="/profilo" element={<Profilo />} />
          <Route path="/invita" element={<Invita />} />
          <Route path="/avatar" element={<Avatar />} />
          <Route path="/cambia-password" element={<CambiaPassword />} />
          <Route path="/quiz/:id/leaderboard" element={<Leaderboard />} />
          <Route path="/quiz/:id/review" element={<QuizReview />} />
          <Route path="/midalario" element={<Midalario />} />
          <Route path="/midalario/:id" element={<MidalarioRoom />} />
          <Route path="/midalario/:id/leaderboard" element={<Leaderboard kind="midalario" />} />
          <Route path="/midalario/:id/review" element={<QuizReview kind="midalario" />} />
          <Route path="/sfide" element={<Sfide />} />
          <Route path="/sfide/nuova" element={<NuovaSfida />} />
          <Route path="/sfide/:id" element={<SfidaDettaglio />} />
          <Route path="/sfide/:id/gioca" element={<SfidaPlay />} />
          <Route path="/sfide/:id/live" element={<SfidaLive />} />
          <Route path="/minigiochi" element={<MinigiochiList />} />
          <Route path="/minigiochi/:id" element={<MinigiocoPlay />} />
          <Route path="/minigiochi/:id/leaderboard" element={<Leaderboard kind="minigioco" />} />
          <Route path="/minigiochi/:id/review" element={<MinigiocoReview />} />
        </Route>
      </Routes>
      </Suspense>
    </>
  )
}

export default App
