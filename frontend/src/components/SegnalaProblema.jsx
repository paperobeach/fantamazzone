import { useState, useEffect, useRef, useCallback } from 'react'
import { createPortal } from 'react-dom'
import { useLocation } from 'react-router-dom'
import { Bug, X, ImagePlus, Trash2, CheckCircle2, AlertTriangle, ChevronDown } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { inviaSegnalazione } from '../api/client'
import { raccogliContesto } from '../lib/diagnostica'
import { Spinner } from './ui'

// ============================================================
// "Segnala un problema": pulsante (barra in alto su mobile, accanto alla
// ricerca giocatori nella barra laterale su desktop) + finestra di invio.
//
// Flusso: al click lo screenshot della schermata viene catturato PRIMA di
// aprire la finestra (cosi' si vede cio' che l'utente stava guardando); poi
// l'utente sceglie la categoria, scrive cosa e' successo ed, eventualmente,
// aggiunge altre immagini (galleria, fotocamera o incolla dagli appunti).
// I dati tecnici (browser, errori JS recenti, ultime chiamate API) si allegano
// da soli e si possono ispezionare ed escludere.
//
// Visibile solo agli utenti collegati. Backend: api/segnalazioni.php.
// Le immagini vengono ridotte e compresse nel browser (JPEG, lato max 1600 px).
//
// Riservatezza: nello screenshot i campi password e gli elementi marcati con
// data-sensibile sono nascosti; gli elementi con data-no-screenshot sono omessi.
// ============================================================

const CATEGORIE = [
  { v: 'DATI_GIOCATORE',     l: 'Dati giocatore errati' },
  { v: 'PUNTEGGI',           l: 'Punteggi / bonus' },
  { v: 'FORMAZIONE_MERCATO', l: 'Formazione / mercato' },
  { v: 'GRAFICA',            l: 'Grafica / layout' },
  { v: 'ALTRO',              l: 'Altro' },
]

const MAX_ALLEGATI   = 3
const MAX_LATO_PX    = 1600
const QUALITA_JPEG   = 0.85
const MIN_DESCR      = 10
const MAX_DESCR      = 2000
const TIMEOUT_CATTURA_MS = 10_000

// ── Immagini ─────────────────────────────────────────────────

function canvasABlob(canvas) {
  return new Promise((resolve, reject) => {
    canvas.toBlob(b => (b ? resolve(b) : reject(new Error('Conversione immagine non riuscita'))), 'image/jpeg', QUALITA_JPEG)
  })
}

/** Ridimensiona (lato max 1600 px) e converte in JPEG una sorgente disegnabile su canvas. */
async function sorgenteABlob(sorgente, larghezza, altezza) {
  const f = Math.min(1, MAX_LATO_PX / Math.max(larghezza, altezza))
  const c = document.createElement('canvas')
  c.width  = Math.max(1, Math.round(larghezza * f))
  c.height = Math.max(1, Math.round(altezza * f))
  const ctx = c.getContext('2d')
  ctx.fillStyle = '#0b1210'            // sfondo per le immagini con trasparenza
  ctx.fillRect(0, 0, c.width, c.height)
  ctx.drawImage(sorgente, 0, 0, c.width, c.height)
  return canvasABlob(c)
}

/** File immagine scelto/incollato → Blob JPEG compresso. Lancia se il formato non e' leggibile. */
async function fileABlob(file) {
  if (typeof createImageBitmap === 'function') {
    try {
      const bmp = await createImageBitmap(file)
      const blob = await sorgenteABlob(bmp, bmp.width, bmp.height)
      bmp.close?.()
      return blob
    } catch { /* si prova con <img> */ }
  }
  const url = URL.createObjectURL(file)
  try {
    const img = await new Promise((ok, ko) => {
      const i = new Image()
      i.onload = () => ok(i)
      i.onerror = () => ko(new Error('Formato immagine non supportato'))
      i.src = url
    })
    return await sorgenteABlob(img, img.naturalWidth, img.naturalHeight)
  } finally {
    URL.revokeObjectURL(url)
  }
}

/** Screenshot della parte di pagina visibile. Restituisce un Blob JPEG oppure lancia. */
async function catturaSchermata() {
  const { default: html2canvas } = await import('html2canvas')
  let timer
  const limite = new Promise((_, ko) => { timer = setTimeout(() => ko(new Error('timeout')), TIMEOUT_CATTURA_MS) })
  try {
    const canvas = await Promise.race([
      html2canvas(document.body, {
        x: window.scrollX, y: window.scrollY,
        width: window.innerWidth, height: window.innerHeight,
        windowWidth: document.documentElement.clientWidth, windowHeight: window.innerHeight,
        scale: 1, useCORS: true, logging: false, backgroundColor: null,
        ignoreElements: el => el.hasAttribute?.('data-no-screenshot'),
        onclone: doc => {
          // Dati riservati: mai nello screenshot
          doc.querySelectorAll('input[type="password"], [data-sensibile]').forEach(el => { el.style.visibility = 'hidden' })
        },
      }),
      limite,
    ])
    return await sorgenteABlob(canvas, canvas.width, canvas.height)
  } finally {
    clearTimeout(timer)
  }
}

const kb = n => (n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)

// ── Finestra di invio ────────────────────────────────────────

function FinestraSegnalazione({ screenshotIniziale, catturaFallita, contestoIniziale, onClose }) {
  const { utente, stagione, ultimaStagione } = useApp()
  const location = useLocation()
  const route = location.pathname + location.search

  const [screenshot, setScreenshot] = useState(screenshotIniziale ? { blob: screenshotIniziale, url: URL.createObjectURL(screenshotIniziale) } : null)
  const [allegati, setAllegati]     = useState([])
  const [categoria, setCategoria]   = useState('')
  const [descrizione, setDescr]     = useState('')
  const [tecnici, setTecnici]       = useState(true)
  const [fase, setFase]             = useState('form')       // form | invio | ok
  const [errore, setErrore]         = useState(null)
  const [avviso, setAvviso]         = useState(null)
  const [idRicevuto, setIdRicevuto] = useState(null)
  const fileRef  = useRef(null)
  const sostRef  = useRef(null)
  const urlsRef  = useRef([])

  // Memorizza gli object URL per rilasciarli alla chiusura
  useEffect(() => {
    if (screenshot) urlsRef.current.push(screenshot.url)
  }, [screenshot])
  useEffect(() => () => { urlsRef.current.forEach(u => URL.revokeObjectURL(u)) }, [])

  // Esc chiude (se non si sta inviando); blocca lo scorrimento della pagina sotto
  useEffect(() => {
    const onKey = e => { if (e.key === 'Escape' && fase !== 'invio') onClose() }
    document.addEventListener('keydown', onKey)
    const prev = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => { document.removeEventListener('keydown', onKey); document.body.style.overflow = prev }
  }, [fase, onClose])

  const aggiungiImmagini = useCallback(async (files) => {
    setAvviso(null)
    const immagini = [...files].filter(f => f.type.startsWith('image/'))
    if (immagini.length === 0) { setAvviso('Il file scelto non è un\'immagine.'); return }
    const liberi = MAX_ALLEGATI - allegati.length
    if (liberi <= 0) { setAvviso(`Puoi allegare al massimo ${MAX_ALLEGATI} immagini.`); return }
    const daElaborare = immagini.slice(0, liberi)
    if (immagini.length > liberi) setAvviso(`Aggiunte solo ${liberi} immagini: il massimo è ${MAX_ALLEGATI}.`)
    const nuovi = []
    for (const f of daElaborare) {
      try {
        const blob = await fileABlob(f)
        const url = URL.createObjectURL(blob)
        urlsRef.current.push(url)
        nuovi.push({ blob, url, id: `${Date.now()}-${Math.random()}` })
      } catch {
        setAvviso('Un\'immagine non è stata letta (formato non supportato).')
      }
    }
    if (nuovi.length) setAllegati(a => [...a, ...nuovi].slice(0, MAX_ALLEGATI))
  }, [allegati.length])

  const sostituisciScreenshot = async (files) => {
    const f = files?.[0]
    if (!f) return
    try {
      const blob = await fileABlob(f)
      const url = URL.createObjectURL(blob)
      urlsRef.current.push(url)
      setScreenshot({ blob, url })
      setAvviso(null)
    } catch {
      setAvviso('L\'immagine scelta non è stata letta (formato non supportato).')
    }
  }

  // Incolla dagli appunti (desktop): Ctrl/Cmd+V con un'immagine copiata
  const onPaste = e => {
    const files = [...(e.clipboardData?.files ?? [])].filter(f => f.type.startsWith('image/'))
    if (files.length) { e.preventDefault(); aggiungiImmagini(files) }
  }

  const descrOk = descrizione.trim().length >= MIN_DESCR
  const puoInviare = fase === 'form' && categoria !== '' && descrOk

  const invia = async () => {
    if (!puoInviare) return
    setErrore(null); setFase('invio')
    try {
      const fd = new FormData()
      fd.append('stagione', String(utente?.stagione ?? ultimaStagione ?? stagione))
      fd.append('id_utente', String(utente?.id ?? ''))
      fd.append('categoria', categoria)
      fd.append('descrizione', descrizione.trim())
      fd.append('pagina', route)
      if (tecnici) fd.append('contesto', JSON.stringify(contestoIniziale))
      if (screenshot) fd.append('screenshot', screenshot.blob, 'screenshot.jpg')
      allegati.forEach((a, i) => fd.append('allegati[]', a.blob, `allegato-${i + 1}.jpg`))
      const r = await inviaSegnalazione(fd)
      setIdRicevuto(r?.id ?? null)
      setFase('ok')
    } catch (e) {
      setErrore(e.message || 'Invio non riuscito: riprova tra qualche istante.')
      setFase('form')
    }
  }

  const contestoTesto = JSON.stringify(contestoIniziale, null, 2)

  return createPortal(
    <div
      className="fixed inset-0 z-[60] flex items-stretch sm:items-center justify-center sm:p-4 bg-black/70 backdrop-blur-sm"
      onMouseDown={e => { if (e.target === e.currentTarget && fase !== 'invio') onClose() }}
      onPaste={onPaste}
    >
      <div
        role="dialog" aria-modal="true" aria-labelledby="segn-titolo"
        className="w-full sm:max-w-lg bg-pitch-900 sm:rounded-2xl border border-white/10 shadow-2xl
                   flex flex-col max-h-full sm:max-h-[92vh]"
      >
        <div className="flex items-center gap-3 px-5 py-4 border-b border-white/5 flex-shrink-0">
          <Bug className="w-5 h-5 text-grass-400" />
          <h2 id="segn-titolo" className="text-base font-semibold text-white">Segnala un problema</h2>
          <button
            onClick={onClose} disabled={fase === 'invio'} aria-label="Chiudi"
            className="ml-auto p-1.5 -mr-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/[0.06] disabled:opacity-40"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {fase === 'ok' ? (
          <div className="px-5 py-10 text-center overflow-y-auto">
            <CheckCircle2 className="w-12 h-12 text-green-400 mx-auto mb-4" />
            <p className="text-lg font-semibold text-white">
              Grazie, segnalazione{idRicevuto ? ` #${idRicevuto}` : ''} ricevuta
            </p>
            <p className="text-sm text-slate-500 mt-2">Il gestore la esaminerà appena possibile.</p>
            <button onClick={onClose} className="btn-primary mt-6 px-6 py-2.5">Chiudi</button>
          </div>
        ) : (
          <>
            <div className="px-5 py-4 space-y-5 overflow-y-auto">
              {/* Screenshot */}
              <section>
                <p className="text-xs font-mono tracking-widest uppercase text-slate-600 mb-2">Screenshot</p>
                {screenshot ? (
                  <div className="rounded-lg border border-white/10 bg-pitch-950 p-2">
                    <img src={screenshot.url} alt="Anteprima dello screenshot della schermata" className="w-full max-h-48 object-contain rounded" />
                    <div className="flex gap-2 mt-2">
                      <button type="button" onClick={() => sostRef.current?.click()}
                        className="text-xs px-2.5 py-1.5 rounded-md bg-white/5 text-slate-300 hover:bg-white/10">Sostituisci</button>
                      <button type="button" onClick={() => setScreenshot(null)}
                        className="text-xs px-2.5 py-1.5 rounded-md bg-white/5 text-slate-300 hover:bg-white/10">Togli</button>
                      <span className="ml-auto text-xs text-slate-600 self-center">{kb(screenshot.blob.size)}</span>
                    </div>
                  </div>
                ) : (
                  <div className="rounded-lg border border-dashed border-white/10 px-3 py-3 text-sm text-slate-500">
                    {catturaFallita
                      ? 'Lo screenshot automatico non è riuscito su questo dispositivo. '
                      : 'Nessuno screenshot allegato. '}
                    <button type="button" onClick={() => sostRef.current?.click()} className="text-grass-400 hover:underline">
                      Allegane uno
                    </button>
                  </div>
                )}
                <input ref={sostRef} type="file" accept="image/*" hidden
                  onChange={e => { sostituisciScreenshot(e.target.files); e.target.value = '' }} />
              </section>

              {/* Categoria */}
              <section>
                <p className="text-xs font-mono tracking-widest uppercase text-slate-600 mb-2">Di cosa si tratta?</p>
                <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Categoria">
                  {CATEGORIE.map(c => (
                    <button
                      key={c.v} type="button" role="radio" aria-checked={categoria === c.v}
                      onClick={() => setCategoria(c.v)}
                      className={`px-3 py-1.5 rounded-full text-sm border transition-colors ${
                        categoria === c.v
                          ? 'bg-grass-500/15 border-grass-500/50 text-grass-300'
                          : 'border-white/10 text-slate-400 hover:text-slate-200 hover:border-white/20'}`}
                    >
                      {c.l}
                    </button>
                  ))}
                </div>
              </section>

              {/* Descrizione */}
              <section>
                <label htmlFor="segn-descr" className="text-xs font-mono tracking-widest uppercase text-slate-600 mb-2 block">
                  Descrizione
                </label>
                <textarea
                  id="segn-descr" rows={4} value={descrizione} maxLength={MAX_DESCR}
                  onChange={e => setDescr(e.target.value)}
                  placeholder="Cosa ti aspettavi? Cosa è successo?"
                  className="fanta-input resize-y min-h-[96px]"
                />
                <p className={`text-xs mt-1 ${descrizione.length > 0 && !descrOk ? 'text-gold-400' : 'text-slate-600'}`}>
                  {descrizione.length > 0 && !descrOk
                    ? `Ancora ${MIN_DESCR - descrizione.trim().length} caratteri almeno`
                    : `${descrizione.length}/${MAX_DESCR}`}
                </p>
              </section>

              {/* Altre immagini */}
              <section>
                <p className="text-xs font-mono tracking-widest uppercase text-slate-600 mb-2">
                  Altre immagini <span className="normal-case tracking-normal text-slate-700">(facoltativo, fino a {MAX_ALLEGATI})</span>
                </p>
                <div className="flex flex-wrap gap-2 items-center">
                  {allegati.map(a => (
                    <div key={a.id} className="relative w-16 h-16 rounded-lg overflow-hidden border border-white/10">
                      <img src={a.url} alt="Allegato" className="w-full h-full object-cover" />
                      <button
                        type="button" aria-label="Rimuovi immagine"
                        onClick={() => setAllegati(l => l.filter(x => x.id !== a.id))}
                        className="absolute top-0.5 right-0.5 p-1 rounded-full bg-black/70 text-slate-200 hover:text-white"
                      >
                        <Trash2 className="w-3 h-3" />
                      </button>
                    </div>
                  ))}
                  {allegati.length < MAX_ALLEGATI && (
                    <button
                      type="button" onClick={() => fileRef.current?.click()}
                      className="w-16 h-16 rounded-lg border border-dashed border-white/15 text-slate-500 hover:text-slate-200 hover:border-white/30 flex flex-col items-center justify-center gap-0.5"
                    >
                      <ImagePlus className="w-5 h-5" />
                      <span className="text-[10px]">Aggiungi</span>
                    </button>
                  )}
                </div>
                <input ref={fileRef} type="file" accept="image/*" multiple hidden
                  onChange={e => { aggiungiImmagini(e.target.files); e.target.value = '' }} />
                <p className="text-xs text-slate-700 mt-2 hidden sm:block">Puoi anche incollare un'immagine copiata (Ctrl+V).</p>
              </section>

              {/* Dati tecnici */}
              <section className="rounded-lg border border-white/10 p-3">
                <label className="flex items-start gap-2.5 text-sm text-slate-300 cursor-pointer">
                  <input type="checkbox" checked={tecnici} onChange={e => setTecnici(e.target.checked)} className="mt-1" />
                  <span>
                    Includi dettagli tecnici
                    <span className="block text-xs text-slate-600">
                      Browser, dispositivo, pagina, ultimi errori e ultime chiamate al server. Nessuna password né dato personale.
                    </span>
                  </span>
                </label>
                {tecnici && (
                  <details className="mt-2 group">
                    <summary className="cursor-pointer list-none text-xs text-grass-400 flex items-center gap-1 select-none">
                      <ChevronDown className="w-3.5 h-3.5 transition-transform group-open:rotate-180" />
                      Cosa viene inviato
                    </summary>
                    <pre className="mt-2 max-h-48 overflow-auto text-[11px] leading-snug text-slate-400 bg-pitch-950 rounded p-2 whitespace-pre-wrap break-all">
                      {contestoTesto}
                    </pre>
                  </details>
                )}
              </section>

              {avviso && <p className="text-xs text-gold-400">{avviso}</p>}
              {errore && (
                <div className="flex gap-2 rounded-lg border border-red-500/20 bg-red-500/10 px-3 py-2.5 text-sm text-red-300">
                  <AlertTriangle className="w-4 h-4 flex-shrink-0 mt-0.5" />
                  <span>{errore}</span>
                </div>
              )}
            </div>

            <div className="px-5 py-4 border-t border-white/5 flex items-center gap-3 flex-shrink-0">
              <button onClick={onClose} disabled={fase === 'invio'} className="btn-ghost px-4 py-2.5 disabled:opacity-40">Annulla</button>
              <button
                onClick={invia} disabled={!puoInviare}
                className="btn-primary ml-auto px-6 py-2.5 justify-center disabled:opacity-40 disabled:cursor-not-allowed"
              >
                {fase === 'invio' ? <><Spinner size="sm" /> Invio…</> : 'Invia segnalazione'}
              </button>
            </div>
          </>
        )}
      </div>
    </div>,
    document.body,
  )
}

// ── Pulsante ─────────────────────────────────────────────────

/**
 * Pulsante "Segnala un problema".
 * variante: 'topbar'  icona nella barra in alto (mobile)
 *           'sidebar' icona accanto alla ricerca giocatori (desktop)
 */
export default function SegnalaProblema({ variante = 'topbar' }) {
  const { utente, stagione } = useApp()
  const location = useLocation()
  const [stato, setStato] = useState('chiuso')   // chiuso | cattura | aperto
  const [dati, setDati]   = useState(null)

  if (!utente) return null   // solo utenti collegati

  const apri = async () => {
    if (stato !== 'chiuso') return
    setStato('cattura')
    let blob = null
    let fallita = false
    try {
      blob = await catturaSchermata()
    } catch (e) {
      console.warn('[Segnalazione] screenshot non riuscito:', e?.message)
      fallita = true
    }
    // Il contesto si fotografa adesso (include l'eventuale errore appena avvenuto)
    setDati({
      blob, fallita,
      contesto: raccogliContesto({ route: location.pathname + location.search, stagioneVista: stagione }),
    })
    setStato('aperto')
  }

  const chiudi = () => { setStato('chiuso'); setDati(null) }

  const classi = variante === 'sidebar'
    ? 'p-2 rounded-lg border border-white/10 bg-pitch-800 text-slate-400 hover:text-white hover:border-white/20'
    : 'p-2 rounded-lg text-slate-300 hover:text-white hover:bg-white/[0.06]'

  return (
    <>
      <button
        type="button" onClick={apri} disabled={stato === 'cattura'}
        title="Segnala un problema" aria-label="Segnala un problema"
        className={`${classi} transition-colors flex-shrink-0 disabled:opacity-60`}
      >
        <Bug className={`w-5 h-5 ${stato === 'cattura' ? 'animate-pulse text-grass-400' : ''}`} />
      </button>
      {stato === 'aperto' && dati && (
        <FinestraSegnalazione
          screenshotIniziale={dati.blob}
          catturaFallita={dati.fallita}
          contestoIniziale={dati.contesto}
          onClose={chiudi}
        />
      )}
    </>
  )
}
