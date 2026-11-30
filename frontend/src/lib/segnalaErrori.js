// ============================================================
// src/lib/segnalaErrori.js
//
// Archivia gli errori di comunicazione per l'analisi: li invia a
// log_errori.php, che li salva in NEW_LOG_ERRORI (pagina admin "Log errori").
//
// Caratteristiche:
//  - le segnalazioni passano da una coda in localStorage: se la rete e'
//    caduta (proprio il caso piu' interessante) restano in attesa e partono
//    appena il browser torna online o alla visita successiva;
//  - nessun effetto sull'utente: ogni errore del logger viene ignorato, e il
//    logger usa fetch diretta (mai api/client.js), quindi non puo' innescare
//    nuove segnalazioni a catena;
//  - antiduplicati (stesso errore sullo stesso endpoint al massimo 1 volta al
//    minuto) e coda limitata a 20 voci;
//  - dati raccolti: solo metadati tecnici (endpoint, codice, durata, browser,
//    pagina, id utente). Nessun parametro di richiesta, password o contenuto.
// ============================================================

// Stesso valore di api/client.js (non importabile: dipendenza circolare)
const BASE_URL = import.meta.env.VITE_API_URL ?? '/api'

const CHIAVE_CODA   = 'lfm_log_coda'
const MAX_CODA      = 20
const MAX_LOTTO     = 10
const ANTIDUP_MS    = 60_000

const recenti = new Map()   // firma → timestamp ultima segnalazione
let inInvio = false

function leggiCoda() {
  try { return JSON.parse(localStorage.getItem(CHIAVE_CODA)) ?? [] } catch { return [] }
}
function scriviCoda(coda) {
  try { localStorage.setItem(CHIAVE_CODA, JSON.stringify(coda.slice(-MAX_CODA))) } catch { /* storage pieno/disattivato */ }
}

function utenteCorrente() {
  try { return JSON.parse(localStorage.getItem('lfm_utente'))?.id ?? null } catch { return null }
}

/**
 * Registra un errore e tenta l'invio.
 * @param {{codice:string, http?:number, metodo?:string, endpoint?:string, messaggio?:string,
 *          tecnico?:string, durata_ms?:number, tentativi?:number, recuperato?:boolean}} ev
 */
export function segnalaErrore(ev) {
  try {
    const endpoint = String(ev.endpoint ?? '').split('?')[0]
    if (endpoint.startsWith('log_errori')) return

    const firma = `${ev.codice}|${endpoint}|${ev.recuperato ? 1 : 0}`
    const ora = Date.now()
    if (ora - (recenti.get(firma) ?? 0) < ANTIDUP_MS) return
    recenti.set(firma, ora)

    const coda = leggiCoda()
    coda.push({
      codice:      ev.codice,
      http:        ev.http ?? 0,
      metodo:      ev.metodo ?? '',
      endpoint,
      messaggio:   String(ev.messaggio ?? '').slice(0, 255),
      tecnico:     ev.tecnico ? String(ev.tecnico).slice(0, 255) : null,
      durata_ms:   ev.durata_ms ?? null,
      tentativi:   ev.tentativi ?? 1,
      recuperato:  !!ev.recuperato,
      pagina:      window.location.pathname.slice(0, 120),
      stagione:    Number(localStorage.getItem('lfm_stagione')) || 0,
      id_utente:   utenteCorrente(),
      online:      typeof navigator.onLine === 'boolean' ? navigator.onLine : null,
      connessione: navigator.connection?.effectiveType ?? null,
      browser:     (navigator.userAgent ?? '').slice(0, 150),
      ts:          ora,
    })
    scriviCoda(coda)
    invia()
  } catch { /* il logger non deve mai creare problemi */ }
}

/** Invia la coda (a lotti). Chiamata anche al ritorno online e all'avvio. */
export async function invia() {
  if (inInvio) return
  try {
    if (navigator.onLine === false) return
    const coda = leggiCoda()
    if (coda.length === 0) return

    inInvio = true
    const lotto = coda.slice(0, MAX_LOTTO)
    const adesso = Date.now()
    const corpo = lotto.map(({ ts, ...resto }) => ({ ...resto, eta_s: Math.max(0, Math.round((adesso - ts) / 1000)) }))

    const res = await fetch(`${BASE_URL}/log_errori.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ errori: corpo }),
      keepalive: true,
    })
    if (!res.ok) return

    // Rimuove dalla coda (riletta: potrebbe essere cambiata) solo quanto inviato
    const inviati = new Set(lotto.map(v => v.ts))
    const resto = leggiCoda().filter(v => !inviati.has(v.ts))
    scriviCoda(resto)
    inInvio = false
    if (resto.length > 0) invia()
  } catch {
    /* rete assente o server non raggiungibile: la coda resta, si riprova piu' tardi */
  } finally {
    inInvio = false
  }
}

if (typeof window !== 'undefined') {
  window.addEventListener('online', () => { invia() })
  // Svuota l'eventuale coda rimasta dalla visita precedente (senza rallentare l'avvio)
  setTimeout(() => { invia() }, 4000)
}
