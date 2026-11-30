// ============================================================
// src/lib/diagnostica.js
//
// Raccoglie in memoria, mentre l'utente naviga, i dati tecnici utili a
// capire un problema segnalato con il pulsante "Segnala un problema":
//   - ultimi errori JavaScript (console.error, window.onerror, promise rifiutate);
//   - ultime chiamate API (endpoint, metodo, esito HTTP, durata).
//
// Riservatezza: delle chiamate API si tiene SOLO endpoint (senza parametri),
// metodo, stato e durata: mai body, header, token o password. Gli errori JS
// sono troncati. Nulla viene inviato finche' l'utente non invia una segnalazione
// (con la casella "Includi dettagli tecnici" attiva); i dati restano in memoria
// e spariscono alla chiusura della pagina.
//
// Il modulo non deve mai peggiorare la situazione: ogni funzione ignora
// qualsiasi errore interno.
// ============================================================

const MAX_VOCI = 20

const errori  = []
const chiamate = []
let installata = false

const ora = () => new Date().toISOString()

function aggiungi(lista, voce) {
  lista.push(voce)
  if (lista.length > MAX_VOCI) lista.shift()
}

function aTesto(v) {
  try {
    if (v instanceof Error) return `${v.name}: ${v.message}`
    if (typeof v === 'string') return v
    return JSON.stringify(v)
  } catch {
    return String(v)
  }
}

function registraErrore(tipo, messaggio, origine = '', stack = '') {
  try {
    aggiungi(errori, {
      tipo,
      messaggio: String(messaggio ?? '').slice(0, 500),
      origine:   String(origine ?? '').split('?')[0].slice(0, 200),
      stack:     String(stack ?? '').slice(0, 1200),
      ora:       ora(),
    })
  } catch { /* ignora */ }
}

/** Da chiamare una volta all'avvio (main.jsx): aggancia gli intercettatori globali. */
export function installaDiagnostica() {
  if (installata || typeof window === 'undefined') return
  installata = true
  try {
    const originale = console.error
    console.error = function (...args) {
      registraErrore('console.error', args.map(aTesto).join(' '))
      return originale.apply(this, args)
    }

    window.addEventListener('error', e => {
      // Errori di caricamento risorse (img/script): e.message e' vuoto
      registraErrore('window.onerror', e.message || `Errore di caricamento: ${e.target?.src ?? e.target?.href ?? ''}`,
        e.filename, e.error?.stack)
    }, true)

    window.addEventListener('unhandledrejection', e => {
      const r = e.reason
      registraErrore('unhandledrejection', aTesto(r), '', r?.stack)
    })
  } catch { /* ignora */ }
}

/**
 * Registra l'esito di una chiamata API (usata da api/client.js).
 * @param {{metodo:string, endpoint:string, stato:number, durata_ms:number, esito?:string}} c
 */
export function registraChiamataApi(c) {
  try {
    aggiungi(chiamate, {
      metodo:    String(c.metodo ?? 'GET').toUpperCase(),
      endpoint:  String(c.endpoint ?? '').split('?')[0].slice(0, 100),
      stato:     Number(c.stato) || 0,
      durata_ms: Math.round(c.durata_ms ?? 0),
      esito:     c.esito ?? (c.stato >= 200 && c.stato < 400 ? 'OK' : 'ERRORE'),
      ora:       ora(),
    })
  } catch { /* ignora */ }
}

function rilevaSistema() {
  const ua = navigator.userAgent ?? ''
  if (/Android/i.test(ua))            return 'Android'
  if (/iPhone|iPad|iPod/i.test(ua))   return 'iOS'
  if (/Windows/i.test(ua))            return 'Windows'
  if (/Mac OS X|Macintosh/i.test(ua)) return 'macOS'
  if (/Linux/i.test(ua))              return 'Linux'
  return 'n.d.'
}

/** Versione dell'app (commit di build, vedi vite.config.js). */
export function versioneApp() {
  // eslint-disable-next-line no-undef
  return typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : 'dev'
}

/**
 * Dati tecnici da allegare a una segnalazione.
 * @param {{route?:string, stagioneVista?:number|string}} extra
 */
export function raccogliContesto({ route = '', stagioneVista = '' } = {}) {
  const conn = navigator.connection
  return {
    versione: versioneApp(),
    route,
    url: window.location.href.split('#')[0].split('?')[0],
    stagione_vista: String(stagioneVista ?? ''),
    orario_locale: new Date().toString().slice(0, 40),
    ambiente: {
      browser:     (navigator.userAgent ?? '').slice(0, 200),
      sistema:     rilevaSistema(),
      dispositivo: window.matchMedia?.('(pointer: coarse)').matches || window.innerWidth < 768 ? 'mobile' : 'desktop',
      viewport:    `${window.innerWidth}x${window.innerHeight}`,
      schermo:     `${window.screen?.width ?? 0}x${window.screen?.height ?? 0}`,
      pixel_ratio: window.devicePixelRatio ?? 1,
      lingua:      navigator.language ?? '',
      fuso_orario: Intl.DateTimeFormat().resolvedOptions().timeZone ?? '',
      online:      typeof navigator.onLine === 'boolean' ? navigator.onLine : null,
      connessione: conn ? `${conn.effectiveType ?? ''}${conn.saveData ? ' (risparmio dati)' : ''}` : '',
      touch:       navigator.maxTouchPoints > 0,
      modalita_installata: !!window.matchMedia?.('(display-mode: standalone)').matches,
    },
    errori_js:    errori.slice(),
    chiamate_api: chiamate.slice(),
  }
}
