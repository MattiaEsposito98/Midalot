const NEW_DAYS = 30

/** "Nuovo" = aggiunto negli ultimi 30 giorni. */
export function isNewQuiz(quiz) {
  if (!quiz.created_at) return false
  const age = Date.now() - new Date(quiz.created_at).getTime()
  return age >= 0 && age < NEW_DAYS * 24 * 60 * 60 * 1000
}

/** Minuscolo e senza accenti, per cercare "citta" e trovare "Città". */
export function normalizeText(value) {
  return String(value || "")
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .toLowerCase()
    .trim()
}

export function matchesSearch(quiz, term) {
  if (!term) return true
  const haystack = normalizeText(
    [quiz.title, quiz.description, quiz.category?.name, quiz.subcategory?.name].filter(Boolean).join(" ")
  )
  return normalizeText(term)
    .split(/\s+/)
    .every((word) => haystack.includes(word))
}

export const SORTS = {
  new: { label: "Novità", compare: (a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0) },
  popular: {
    label: "Più giocati",
    compare: (a, b) => (b.plays_count || 0) - (a.plays_count || 0) || a.title.localeCompare(b.title, "it"),
  },
  az: { label: "A-Z", compare: (a, b) => a.title.localeCompare(b.title, "it") },
}
