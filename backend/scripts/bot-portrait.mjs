#!/usr/bin/env node
// Ritratto dell'avatar di un profilo gestito da Midalot (docs/13, privato).
// Il PNG lo disegna il browser con la grafica 3D, quindi serve un browser vero:
// questo script apre Edge senza finestra, entra col token temporaneo del bot,
// apre /avatar?ritratto=1 (la pagina rifa' la foto dell'avatar salvato e la
// carica) e aspetta che il caricamento finisca. Poi chiude tutto.
//
// Il token arriva da stdin, cosi' non resta nella cronologia dei comandi:
//   php artisan app:bots-portrait <nick> --token | node scripts/bot-portrait.mjs --site https://midalot.live --api https://api.midalot.live
// In produzione il comando artisan si lancia via SSH e si passa l'output nella pipe.
//
// Opzioni: --site (frontend), --api (backend), --browser (percorso di Edge/Chrome), --timeout (secondi, default 90).

import { spawn } from "node:child_process"
import { mkdtempSync, rmSync } from "node:fs"
import { tmpdir } from "node:os"
import { join } from "node:path"

const args = Object.fromEntries(
  process.argv.slice(2).reduce((acc, a, i, all) => (a.startsWith("--") ? [...acc, [a.slice(2), all[i + 1]]] : acc), []),
)
const site = (args.site || "https://midalot.live").replace(/\/$/, "")
const api = (args.api || "https://api.midalot.live").replace(/\/$/, "")
const browser = args.browser || "C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"
const timeoutMs = Number(args.timeout || 90) * 1000
const port = 9300 + Math.floor(Math.random() * 500)
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

async function readStdin() {
  let data = ""
  for await (const chunk of process.stdin) data += chunk
  return data.trim().split(/\r?\n/).filter(Boolean).pop() || ""
}

const token = await readStdin()
if (!/^\d+\|/.test(token)) {
  console.error("Token mancante o non valido su stdin (usa app:bots-portrait <nick> --token).")
  process.exit(1)
}

const me = await fetch(`${api}/api/user`, { headers: { Authorization: `Bearer ${token}`, Accept: "application/json" } })
if (!me.ok) {
  console.error(`Token rifiutato dall'API (${me.status}).`)
  process.exit(1)
}
const user = await me.json()
const before = user.avatar_url || ""

const profile = mkdtempSync(join(tmpdir(), "bot-portrait-"))
const edge = spawn(browser, [
  "--headless=new",
  `--remote-debugging-port=${port}`,
  `--user-data-dir=${profile}`,
  "--no-first-run",
  "--window-size=1280,900",
  "about:blank",
])

let ws
let nextId = 0
const pending = new Map()
function send(method, params = {}) {
  const id = ++nextId
  ws.send(JSON.stringify({ id, method, params }))
  return new Promise((resolve, reject) => pending.set(id, { resolve, reject }))
}
const evaluate = async (expression) => (await send("Runtime.evaluate", { expression, returnByValue: true })).result?.value

try {
  let target
  for (let i = 0; i < 50 && !target; i++) {
    await sleep(200)
    try {
      const list = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()
      target = list.find((t) => t.type === "page")
    } catch {
      /* Edge non ancora pronto */
    }
  }
  if (!target) throw new Error("Edge non risponde")

  ws = new WebSocket(target.webSocketDebuggerUrl)
  await new Promise((resolve, reject) => {
    ws.onopen = resolve
    ws.onerror = reject
  })
  ws.onmessage = (event) => {
    const msg = JSON.parse(event.data)
    if (msg.id && pending.has(msg.id)) {
      const { resolve, reject } = pending.get(msg.id)
      pending.delete(msg.id)
      msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result)
    }
  }

  await send("Page.enable")
  await send("Page.navigate", { url: `${site}/` })
  await sleep(2500)
  await evaluate(
    `localStorage.setItem("token", ${JSON.stringify(token)}); localStorage.setItem("user", ${JSON.stringify(JSON.stringify(user))}); true`,
  )
  await send("Page.navigate", { url: `${site}/avatar?ritratto=1` })

  const deadline = Date.now() + timeoutMs
  let done = false
  while (Date.now() < deadline && !done) {
    await sleep(1000)
    done = (await evaluate('document.documentElement.dataset.portrait || ""')) === "ok"
  }

  await evaluate("localStorage.clear(); true")
  if (!done) throw new Error("Il ritratto non e' stato caricato in tempo")

  const after = await (await fetch(`${api}/api/user`, { headers: { Authorization: `Bearer ${token}`, Accept: "application/json" } })).json()
  console.log(after.avatar_url && after.avatar_url !== before ? `Ritratto aggiornato: ${after.avatar_url}` : "Caricato, ma avatar_url non e' cambiato")
} catch (err) {
  console.error(`Errore: ${err.message}`)
  process.exitCode = 1
} finally {
  try {
    ws?.close()
  } catch {
    /* gia' chiuso */
  }
  edge.kill()
  await sleep(800)
  rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 300 })
}
