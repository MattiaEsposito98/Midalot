// Legge un elenco di nomi da un file .xlsx, .csv o .txt, tutto nel browser:
// il file non viene mai inviato a nessun server.
// L'xlsx e' uno zip: lo apriamo a mano e usiamo l'inflate nativo del browser,
// cosi' non serve nessuna libreria.

async function unzip(buf) {
  const dv = new DataView(buf)
  const u8 = new Uint8Array(buf)
  let e = u8.length - 22
  while (e >= 0 && dv.getUint32(e, true) !== 0x06054b50) e--
  if (e < 0) throw new Error("Non è un file xlsx valido")

  const n = dv.getUint16(e + 10, true)
  let p = dv.getUint32(e + 16, true)
  const out = {}

  for (let i = 0; i < n; i++) {
    const method = dv.getUint16(p + 10, true)
    const csz = dv.getUint32(p + 20, true)
    const nl = dv.getUint16(p + 28, true)
    const el = dv.getUint16(p + 30, true)
    const cl = dv.getUint16(p + 32, true)
    const off = dv.getUint32(p + 42, true)
    const name = new TextDecoder().decode(u8.subarray(p + 46, p + 46 + nl))
    p += 46 + nl + el + cl

    if (!/^xl\/(sharedStrings\.xml|worksheets\/sheet\d+\.xml)$/.test(name)) continue

    const start = off + 30 + dv.getUint16(off + 26, true) + dv.getUint16(off + 28, true)
    const data = u8.subarray(start, start + csz)

    if (method === 0) {
      out[name] = new TextDecoder().decode(data)
    } else {
      if (typeof DecompressionStream === "undefined") {
        throw new Error("Questo browser non legge i file Excel: aggiornalo oppure salva l'elenco come .csv o .txt")
      }
      const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream("deflate-raw"))
      out[name] = await new Response(stream).text()
    }
  }
  return out
}

async function leggiXlsx(buf) {
  const files = await unzip(buf)
  const parser = new DOMParser()

  const shared = []
  if (files["xl/sharedStrings.xml"]) {
    parser
      .parseFromString(files["xl/sharedStrings.xml"], "text/xml")
      .querySelectorAll("si")
      .forEach((si) => shared.push([...si.querySelectorAll("t")].map((t) => t.textContent).join("")))
  }

  const sheet = files["xl/worksheets/sheet1.xml"] || Object.values(files).find((v) => v.includes("<sheetData"))
  if (!sheet) throw new Error("Nessun foglio trovato")

  const nomi = []
  parser.parseFromString(sheet, "text/xml").querySelectorAll("c").forEach((cell) => {
    const type = cell.getAttribute("t")
    const v = cell.querySelector("v")
    let s = ""
    if (type === "s" && v) s = shared[Number(v.textContent)] || ""
    else if (type === "inlineStr") s = cell.textContent
    else if (v) s = v.textContent
    s = s.trim()
    if (s) nomi.push(s)
  })
  return nomi
}

export async function leggiElencoNomi(file) {
  let lista
  if (/\.xlsx$/i.test(file.name)) {
    lista = await leggiXlsx(await file.arrayBuffer())
  } else {
    lista = (await file.text()).split(/[\r\n;,\t]+/).map((s) => s.trim()).filter(Boolean)
  }
  if (!lista.length) throw new Error("Nessun nome trovato nel file")
  return lista
}
