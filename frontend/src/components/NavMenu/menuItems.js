// Voci delle tendine della navbar (utente collegato).
// `test(pathname, search)` dice quando la voce corrisponde alla pagina aperta.

export const GAME_ITEMS = [
  { to: "/quiz-one-shot", icon: "bi-grid-1x2-fill", title: "Quiz One Shot", text: "Un quiz, un solo tentativo", test: (p) => p.startsWith("/quiz-one-shot") || p.startsWith("/quiz/") },
  { to: "/midalario", icon: "bi-broadcast", title: "Il Midalario", text: "Il quiz live con tutti gli altri", test: (p) => p.startsWith("/midalario") },
  { to: "/training", icon: "bi-lightning-charge-fill", title: "Training", text: "Allenati per categoria", test: (p) => p.startsWith("/training") },
  { to: "/minigiochi", icon: "bi-joystick", title: "Minigiochi", text: "Sfide veloci, punteggio in palio", test: (p) => p.startsWith("/minigiochi") },
  { to: "/ruota-dei-nomi", icon: "bi-bullseye", title: "Ruota dei nomi", text: "Estrai un nome a caso (nessun punteggio)", test: (p) => p.startsWith("/ruota-dei-nomi") },
]

// Sfide: su desktop e' una voce a se' della navbar; da telefono (menu a
// scomparsa, sotto i 1200 px) compare anche dentro "Gioca".
export const CHALLENGE_ITEM = { to: "/sfide", icon: "bi-lightning-charge", title: "Sfide", text: "Sfida i tuoi amici", test: (p) => p.startsWith("/sfide"), mobileOnly: true }

export const AVATAR_ITEMS = [
  { to: "/avatar", icon: "bi-person-badge", title: "Il mio avatar", text: "Personalizzalo e indossa gli oggetti", test: (p, s) => p === "/avatar" && !s.includes("vista=negozio") },
  { to: "/avatar?vista=negozio", icon: "bi-shop", title: "Negozio", text: "Spendi le tue monete", test: (p, s) => p === "/avatar" && s.includes("vista=negozio") },
  { to: "/invita", icon: "bi-people-fill", title: "Invita un amico", text: "Ricevi monete per ogni amico", test: (p) => p.startsWith("/invita") },
]

// Tendina "Servizi": quiz per eventi e servizi digitali (anche per chi non e' collegato).
export const SERVICE_ITEMS = [
  { to: "/crea-il-tuo-evento", icon: "bi-stars", title: "Quiz per il tuo evento", text: "Feste, lauree, serate tra amici", test: (p) => p.startsWith("/crea-il-tuo-evento") },
  { to: "/servizi-digitali", icon: "bi-code-slash", title: "Siti e gestionali", text: "Siti web, e-commerce e software su misura", test: (p) => p.startsWith("/servizi-digitali") },
]

export const PROFILE_ITEMS = [
  { to: "/profilo", icon: "bi-person-lines-fill", title: "Il mio profilo", text: "I tuoi dati e le impostazioni", test: (p) => p.startsWith("/profilo") },
  { to: "/storico", icon: "bi-clock-history", title: "Storico", text: "Le tue partite", test: (p) => p.startsWith("/storico") },
  { to: "/chi-siamo", icon: "bi-info-circle-fill", title: "Chi siamo", text: "Chi c'e' dietro Midalot", test: (p) => p.startsWith("/chi-siamo") },
  { to: "/regolamento", icon: "bi-journal-check", title: "Regolamento", text: "Regole e premi", test: (p) => p.startsWith("/regolamento") },
]
