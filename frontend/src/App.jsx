import { lazy, Suspense, useEffect } from "react"
import { Routes, Route, Navigate, useLocation } from "react-router-dom"

import { initAnalytics, trackPageview } from "./utils/analytics"
import { captureAcquisition, persistAcquisition } from "./utils/acquisition"
import { useRouteSeo } from "./hooks/useRouteSeo"
import { useCookieConsent } from "./hooks/useCookieConsent"
import CookieBanner from "./components/CookieBanner/CookieBanner"
import AvatarNews from "./components/AvatarNews/AvatarNews"

import PublicLayout from "./layouts/PublicLayout"
import PrivateLayout from "./layouts/PrivateLayout"
import TrainingLayout from "./layouts/TrainingLayout"
import ProtectedRoute from "./routes/ProtectedRoute"

import Home from "./pages/Home/Home"
import Login from "./pages/Login/Login"
import Register from "./pages/Register/Register"
import QuizOneShot from "./pages/QuizOneShot/QuizOneShot"
import Quiz from "./pages/Quiz/Quiz"
import QuizReview from "./pages/QuizReview/QuizReview"
import Profilo from "./pages/Profilo/Profilo"
import Invita from "./pages/Invita/Invita"
import SfidaAmico from "./pages/Sfide/SfidaAmico"
import ForgotPassword from "./pages/ForgotPassword/ForgotPassword"
import ResetPassword from "./pages/ResetPassword/ResetPassword"
import VerificaEmail from "./pages/VerificaEmail/VerificaEmail"
import Storico from "./pages/Storico/Storico"
import CambiaPassword from "./pages/CambiaPassword/CambiaPassword"
import Leaderboard from "./pages/Leaderboard/Leaderboard"
import Sfide from "./pages/Sfide/Sfide"
import NuovaSfida from "./pages/Sfide/NuovaSfida"
import SfidaDettaglio from "./pages/Sfide/SfidaDettaglio"
import SfidaPlay from "./pages/Sfide/SfidaPlay"
import SfidaLive from "./pages/Sfide/SfidaLive"
import Training from "./pages/Training/Training"
import TrainingPlay from "./pages/Training/TrainingPlay"
import TrainingLeaderboard from "./pages/Training/TrainingLeaderboard"
import LegalPage from "./pages/Legal/LegalPage"
import Regolamento from "./pages/Regolamento/Regolamento"
import ChiSiamo from "./pages/ChiSiamo/ChiSiamo"
import CreaEvento from "./pages/CreaEvento/CreaEvento"
import ServiziDigitali from "./pages/ServiziDigitali/ServiziDigitali"
import Classifiche from "./pages/Classifiche/Classifiche"
import RuotaNomi from "./pages/RuotaNomi/RuotaNomi"
import CampagnaDm from "./pages/Campagna/CampagnaDm"
import Midalario from "./pages/Midalario/Midalario"
import MidalarioRoom from "./pages/Midalario/MidalarioRoom"
import MinigiochiList from "./pages/Minigiochi/MinigiochiList"
import MinigiocoPlay from "./pages/Minigiochi/MinigiocoPlay"
import MinigiocoReview from "./pages/Minigiochi/MinigiocoReview"

// Il 3D (three.js) pesa: si scarica solo quando si apre la pagina avatar.
const Avatar = lazy(() => import("./pages/Avatar/Avatar"))
function App() {
  const location = useLocation()
  const { consent } = useCookieConsent()
  useRouteSeo(location.pathname)

  // Da dove arriva la visita (utm o provenienza): letta una volta all'apertura del sito.
  useEffect(() => {
    captureAcquisition()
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
          <Route
            path="/avatar"
            element={
              <Suspense fallback={<div className="container py-5 text-center">Caricamento avatar...</div>}>
                <Avatar />
              </Suspense>
            }
          />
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
    </>
  )
}

export default App
