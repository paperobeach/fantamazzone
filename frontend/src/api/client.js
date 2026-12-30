// ============================================================
// src/api/client.js
// Tutte le chiamate all'API PHP backend
// ============================================================

import { segnalaErrore } from '../lib/segnalaErrori'
import { registraChiamataApi } from '../lib/diagnostica'

const BASE_URL = import.meta.env.VITE_API_URL ?? '/api'

// ── Gestione errori ──────────────────────────────────────────
// Il backend PHP restituisce, in caso di errore, il body:
//   { "error": { "code": "VALIDATION_ERROR", "message": "...", "status": 400 } }
// ApiError estende Error, quindi resta compatibile con tutto il codice
// esistente che legge semplicemente e.message; in più espone e.code e
// e.status per chi in futuro volesse reagire in modo specifico
// (es. AUTH_ERROR -> logout automatico).
//
// Errori "di trasporto" (la richiesta non ha ottenuto una risposta HTTP valida).
// Il browser li segnala con messaggi tecnici e diversi tra loro ("Failed to fetch"
// su Chrome/Edge, "Load failed" su Safari, "NetworkError when attempting to fetch
// resource" su Firefox): qui vengono tradotti in messaggi comprensibili e
// classificati con un codice:
//   OFFLINE        il dispositivo non ha connessione
//   NETWORK_ERROR  connessione caduta / server irraggiungibile / risposta interrotta
//   TIMEOUT        il server non ha risposto entro il tempo massimo
//   BAD_RESPONSE   il server ha risposto ma non con un JSON valido
//   SERVER_ERROR   risposta HTTP 5xx senza il body di errore standard

class ApiError extends Error {
  constructor(message, code, status, details) {
    super(message)
    this.name = 'ApiError'
    this.code = code
    this.status = status
    // Dettaglio facoltativo: array di errori riga-per-riga
    // (es. validazione import Excel) { riga, campo, messaggio }[]
    this.details = details
  }
}

// Tempi massimi: i valori sono volutamente superiori ai set_time_limit() del backend
// (GET lenti: fortuna/calendario fino a 120 s; POST admin/AI fino a 300 s), così
// il front end non interrompe mai un'operazione che il server sta ancora eseguendo.
const TIMEOUT_GET_MS  = 130_000
const TIMEOUT_POST_MS = 330_000
// Le sole GET (idempotenti) vengono ritentate automaticamente in caso di caduta di rete
// momentanea o di 502/503/504; le POST MAI (rischio di duplicare un'operazione).
const TENTATIVI_GET = 3
const STATUS_RITENTABILI = [502, 503, 504]

const pausa = ms => new Promise(r => setTimeout(r, ms))

function messaggioHttp(status) {
  if (status === 429)  return 'Troppe richieste in poco tempo: attendi qualche secondo e riprova.'
  if (status === 404)  return 'Servizio non trovato (HTTP 404). Se il problema persiste, segnalalo all\'amministratore.'
  if (status === 401 || status === 403) return 'Operazione non consentita (HTTP ' + status + ').'
  if (status >= 500)   return `Il server ha avuto un problema (HTTP ${status}). Riprova tra qualche istante.`
  return `Errore imprevisto (HTTP ${status}).`
}

function erroreRete(e, scrittura) {
  // Traccia tecnica solo in console (utile per la diagnosi, non per l'utente)
  console.warn('[API] errore di rete:', e?.name, e?.message)
  const err = (typeof navigator !== 'undefined' && navigator.onLine === false)
    ? new ApiError('Sei offline: controlla la connessione a Internet e riprova.', 'OFFLINE', 0)
    : new ApiError('Impossibile contattare il server: la connessione è caduta o il server non risponde. Di solito è un problema temporaneo: riprova tra qualche istante.', 'NETWORK_ERROR', 0)
  if (scrittura) {
    err.message += ' Non è certo che l\'operazione sia stata registrata: controlla lo stato prima di ripeterla.'
  }
  err.tecnico = e?.message
  return err
}

function erroreTimeout(scrittura) {
  const err = new ApiError('Il server non ha risposto in tempo. Riprova tra qualche istante.', 'TIMEOUT', 0)
  if (scrittura) {
    err.message += ' Non è certo che l\'operazione sia stata registrata: controlla lo stato prima di ripeterla.'
  }
  return err
}

function parseErrorBody(body, resStatus) {
  const err = body?.error
  // Nuovo formato: { error: { code, message, status, details? } }
  if (err && typeof err === 'object') {
    return new ApiError(err.message ?? messaggioHttp(resStatus), err.code ?? 'UNKNOWN', err.status ?? resStatus, err.details)
  }
  // Fallback di compatibilità: vecchio formato { error: "messaggio" }
  if (typeof err === 'string' && err) return new ApiError(err, 'UNKNOWN', resStatus)
  // Risposta non conforme (tipicamente pagina HTML di errore del server/hosting)
  return new ApiError(messaggioHttp(resStatus), resStatus >= 500 ? 'SERVER_ERROR' : 'UNKNOWN', resStatus)
}

// Esegue la fetch con timeout e (solo per le GET) tentativi automatici.
// Lancia sempre un ApiError, mai il TypeError grezzo del browser.
// Se un tentativo fallisce ma un successivo riesce, l'episodio viene comunque
// archiviato (recuperato = true): e' il segnale piu' utile per capire la
// frequenza reale delle cadute di rete anche quando l'utente non le vede.
async function richiesta(url, options, { tentativi = 1, timeoutMs, scrittura = false, endpoint = '' }) {
  const inizio = performance.now()
  const metodo = options?.method ?? 'GET'
  let ultimo
  for (let i = 0; i < tentativi; i++) {
    if (i > 0) await pausa(600 * i)
    const ctrl = new AbortController()
    const timer = setTimeout(() => ctrl.abort(), timeoutMs)
    try {
      const res = await fetch(url, { ...options, signal: ctrl.signal })
      if (STATUS_RITENTABILI.includes(res.status) && i < tentativi - 1) {
        ultimo = new ApiError(messaggioHttp(res.status), 'SERVER_ERROR', res.status)
        continue
      }
      if (ultimo && res.status < 500) {
        segnalaErrore({
          codice: ultimo.code, http: ultimo.status, metodo, endpoint, messaggio: ultimo.message,
          tecnico: ultimo.tecnico, durata_ms: Math.round(performance.now() - inizio),
          tentativi: i + 1, recuperato: true,
        })
      }
      registraChiamataApi({ metodo, endpoint, stato: res.status, durata_ms: performance.now() - inizio })
      return res
    } catch (e) {
      if (ctrl.signal.aborted) {                                  // niente retry su timeout
        const t = erroreTimeout(scrittura)
        t.tentativi = i + 1
        registraChiamataApi({ metodo, endpoint, stato: 0, durata_ms: performance.now() - inizio, esito: 'TIMEOUT' })
        throw t
      }
      ultimo = erroreRete(e, scrittura)
    } finally {
      clearTimeout(timer)
    }
  }
  ultimo.tentativi = tentativi
  registraChiamataApi({ metodo, endpoint, stato: ultimo.status ?? 0, durata_ms: performance.now() - inizio, esito: ultimo.code })
  throw ultimo
}

// Legge il body come JSON. Distingue: body vuoto (null), JSON valido, contenuto non JSON
// (es. warning PHP o pagina HTML dell'hosting) e caduta di rete a metà lettura.
async function leggiJson(res, scrittura) {
  let testo
  try {
    testo = await res.text()
  } catch (e) {
    throw erroreRete(e, scrittura)
  }
  if (!testo.trim()) return null
  try {
    return JSON.parse(testo)
  } catch {
    console.warn('[API] risposta non JSON (HTTP ' + res.status + '):', testo.slice(0, 300))
    return { __nonJson: true }
  }
}

function rispostaNonValida(res) {
  return new ApiError(
    'Il server ha inviato una risposta non valida. Riprova; se il problema persiste, segnalalo all\'amministratore.',
    'BAD_RESPONSE', res.status,
  )
}

// Errori che meritano di finire nell'archivio: trasporto, risposta non valida, 5xx.
// Gli errori "normali" (validazione, permessi, ecc.: 4xx) no.
const CODICI_SEGNALABILI = new Set(['NETWORK_ERROR', 'OFFLINE', 'TIMEOUT', 'BAD_RESPONSE', 'SERVER_ERROR'])

function segnalaSeServe(e, { metodo, endpoint, inizio }) {
  if (!(e instanceof ApiError)) return
  if (!CODICI_SEGNALABILI.has(e.code) && !(e.status >= 500)) return
  segnalaErrore({
    codice: e.code, http: e.status, metodo, endpoint, messaggio: e.message, tecnico: e.tecnico,
    durata_ms: Math.round(performance.now() - inizio), tentativi: e.tentativi ?? 1, recuperato: false,
  })
}

// Id della squadra di chi sta guardando (id utente = id squadra): serve al backend
// per mostrare all'interessato la propria formazione anche se l'ha nascosta agli altri.
function idRichiedente() {
  try { return JSON.parse(localStorage.getItem('lfm_utente'))?.id ?? null } catch { return null }
}

async function get(endpoint, params = {}) {
  const url = new URL(`${BASE_URL}/${endpoint}`, window.location.origin)
  Object.entries(params).forEach(([k, v]) => {
    if (v !== null && v !== undefined) url.searchParams.set(k, v)
  })
  const inizio = performance.now()
  try {
    const res = await richiesta(url.toString(), {}, { tentativi: TENTATIVI_GET, timeoutMs: TIMEOUT_GET_MS, endpoint })
    const data = await leggiJson(res, false)
    if (!res.ok) throw parseErrorBody(data?.__nonJson ? null : data, res.status)
    if (data?.__nonJson) throw rispostaNonValida(res)
    return data
  } catch (e) {
    segnalaSeServe(e, { metodo: 'GET', endpoint, inizio })
    throw e
  }
}

// Scrittura (POST JSON o multipart): nessun tentativo automatico.
async function invia(endpoint, options) {
  const inizio = performance.now()
  try {
    const res = await richiesta(`${BASE_URL}/${endpoint}`, options, { tentativi: 1, timeoutMs: TIMEOUT_POST_MS, scrittura: true, endpoint })
    const data = await leggiJson(res, true)
    if (!res.ok) throw parseErrorBody(data?.__nonJson ? null : data, res.status)
    if (data?.__nonJson) throw rispostaNonValida(res)
    return data
  } catch (e) {
    segnalaSeServe(e, { metodo: options?.method ?? 'POST', endpoint, inizio })
    throw e
  }
}

async function post(endpoint, body = {}) {
  return invia(endpoint, {
    method:  'POST',
    headers: { 'Content-Type': 'application/json' },
    body:    JSON.stringify(body),
  })
}

// Upload multipart/form-data (es. import Excel). Niente header
// Content-Type: il browser imposta da solo il boundary corretto.
async function postFile(endpoint, formData) {
  return invia(endpoint, { method: 'POST', body: formData })
}

// ── Sistema ──────────────────────────────────────────────────

export const getStagioni    = ()          => get('sistema.php', { tipo: 'stagioni' })
export const getSistema     = (stagione)  => get('sistema.php', { stagione })
export const updateSistema  = (stagione, label, valore) =>
  post('sistema.php', { stagione, label, valore })

// ── Classifica Generale ──────────────────────────────────────

export const getGenerale = (stagione) => get('generale.php', { stagione })

// Albo d'oro storico (campionato e Champions), tutte le stagioni
export const getAlboOro = () => get('albo_oro.php')

// ── Calendario ───────────────────────────────────────────────

export const getCalendario = (stagione) => get('calendario.php', { stagione })

// Incidenza della fortuna del calendario (punti reali vs punti attesi
// su tutte le permutazioni del calendario; simulazioni = n. calendari
// casuali del Monte Carlo, opzionale)
export const getFortunaCalendario = (stagione, simulazioni = null) =>
  get('fortuna_calendario.php', { stagione, ...(simulazioni ? { simulazioni } : {}) })

// Giornata di riferimento per l'inserimento delle formazioni: la prima
// giornata successiva all'ultima giornata già chiusa della stagione.
export const getGiornataCorrente = (stagione) => get('giornata_corrente.php', { stagione })

// ── LIVE Giornata in corso ───────────────────────────────────
// Partite della giornata non ancora chiusa, con risultato "reale"
// (NEW_RISULTATI, non definitivo) e risultato della "simulazione"
// (NEW_SIMULAZIONE_RISULTATI).
export const getLiveGiornata = (stagione) => get('live_giornata.php', { stagione })

// La risposta contiene anche "champions" (partite del turno di Champions della
// giornata, stessa struttura di "partite" + girone), se la giornata ne prevede uno.
//
// Dettaglio voti di una partita live (id_squadra = squadra di casa);
// fonte: 'auto' (default: NEW_RISULTATI se presente, altrimenti simulazione) | 'reale' | 'simulazione'
// competizione: 'CAMP' (default) | 'CHAMP' (partita di Champions)
export const getLiveDettaglio = (stagione, id_squadra, fonte = 'auto', competizione = 'CAMP') =>
  get('live_dettaglio.php', { stagione, id_squadra, fonte, ...(competizione !== 'CAMP' ? { competizione } : {}) })

// Giocatori in formazione di una squadra con il dato usato dalla simulazione
// (competizione 'CHAMP': formazione effettiva di Champions)
export const getLiveGiocatori = (stagione, id_squadra, competizione = 'CAMP') =>
  get('live_simulazione.php', { stagione, id_squadra, ...(competizione !== 'CAMP' ? { competizione } : {}) })

// Simulazione libera (nessun ruolo richiesto). Senza id_squadra simula
// l'intera giornata (campionato + Champions); con id_squadra (casa o ospite)
// SOLO quella partita, di campionato o di Champions (competizione 'CHAMP').
export const simulaGiornata = (stagione, id_squadra, utente, competizione = 'CAMP') =>
  post('live_simulazione.php', {
    stagione, azione: 'simula', utente,
    ...(id_squadra ? { id_squadra, ...(competizione !== 'CAMP' ? { competizione } : {}) } : {}),
  })

// Editing manuale di un giocatore la cui partita non si è ancora giocata;
// il backend ricalcola e salva la sola partita del giocatore
// (dati.utente = chi opera, registrato come autore della simulazione)
export const salvaEditLive = (stagione, dati) =>
  post('live_simulazione.php', { stagione, azione: 'salva_edit', ...dati })

export const eliminaEditLive = (stagione, id_giocatore, utente) =>
  post('live_simulazione.php', { stagione, azione: 'elimina_edit', id_giocatore, utente })

// Cancella la simulazione di una singola partita (voti, risultati ed editing manuali)
export const eliminaSimulazionePartita = (stagione, id_squadra, competizione = 'CAMP') =>
  post('live_simulazione.php', {
    stagione, azione: 'elimina_simulazione', id_squadra,
    ...(competizione !== 'CAMP' ? { competizione } : {}),
  })

// ── Squadre ──────────────────────────────────────────────────

export const getSquadre = (stagione)      => get('squadre.php', { stagione })

// Bandiere dei giocatori in rosa: { [id_giocatore]: 'File.jpg' } (file in /public/flags/)
export const getBandiere = (stagione) => get('bandiere.php', { stagione })
export const getSquadra = (stagione, id)  => get('squadre.php', { stagione, id })

// ── Scheda giocatore ─────────────────────────────────────────
// Scheda completa (stagione indicata + storico). L'id del giocatore è valido
// solo nella stagione indicata; lo storico è collegato per nome.
export const getGiocatore = (stagione, id) => get('giocatore.php', { stagione, id })

// Ricerca rapida per nome tra i giocatori di TUTTE le stagioni (min. 2 caratteri, max 10 risultati,
// uno per persona con la sua edizione piu' recente: { id, stagione, stagioni[], ... })
export const cercaGiocatori = q => get('giocatori_cerca.php', { q })

// ── Dashboard squadra ────────────────────────────────────────
// Tutti i dati della dashboard (albo, KPI, campionato, Champions,
// prossima sfida) in un'unica chiamata.
export const getDashboardSquadra = (stagione, id_squadra) =>
  get('dashboard_squadra.php', { stagione, id_squadra, id_richiedente: idRichiedente() })

// Area "Statistiche" della dashboard: risultati e classifica di UNA
// competizione. competizione: 'CAMP' (default) | 'CHAMP'.
export const getDashboardStatistiche = (stagione, id_squadra, competizione = 'CAMP') =>
  get('dashboard_statistiche.php', { stagione, id_squadra, competizione })

// ── Dettaglio partita ────────────────────────────────────────
// (endpoint già "incontri.php": rinominato quando è stata rimossa
//  la pagina "Incontri" dal front end — il dettaglio è ora
//  consultabile dalla pagina "Calendario")

// competizione: 'CAMP' (default) | 'CHAMP' (id_squadra = squadra di casa, obbligatorio)
// id_ospite: se la partita non ha risultati, il backend restituisce la sola formazione
export const getDettaglioPartita = (stagione, giornata, id_squadra = null, competizione = 'CAMP', id_ospite = null) =>
  get('dettaglio_partita.php', {
    stagione, giornata, id_squadra,
    ...(competizione !== 'CAMP' ? { competizione } : {}),
    ...(id_ospite ? { id_ospite } : {}),
    id_richiedente: idRichiedente(),
  })

// ── Statistiche ──────────────────────────────────────────────

export const getStatistiche = (stagione, params = {}) =>
  get('statistiche.php', { stagione, ...params })

// ── Top / Flop 11 ────────────────────────────────────────────

// competizione: 'CAMP' (campionato, default) | 'CHAMP' (solo partite di Champions)
export const getTopFlop = (stagione, tipo = null, competizione = 'CAMP') =>
  get('top_flop.php', {
    stagione,
    ...(tipo ? { tipo } : {}),
    ...(competizione === 'CHAMP' ? { competizione: 'CHAMP' } : {}),
  })

// ── Champions ────────────────────────────────────────────────

export const getChampions = (stagione, sezione = 'classifica', girone = null) =>
  get('champions.php', { stagione, sezione, ...(girone ? { girone } : {}) })

// ── Formazioni ───────────────────────────────────────────────

// competizione: 'CAMP' (campionato, default) | 'CHAMP' (formazione Champions distinta)
export const getFormazione = (stagione, giornata, id_squadra, competizione = 'CAMP') =>
  get('formazioni.php', { stagione, giornata, id_squadra, id_richiedente: idRichiedente(), ...(competizione !== 'CAMP' ? { competizione } : {}) })

// Stato del blocco inserimento e dell'opzione "nascondi formazione" (parametri di stagione):
// { blocco_attivo, bloccata, inizio_giornata, limite_inserimento, nascondi_consentito, nascosta }
export const getFormazioneStato = (stagione, giornata, id_squadra) =>
  get('formazioni.php', { stagione, giornata, id_squadra, modo: 'stato' })

// Indica se per squadra+giornata è ammessa una formazione Champions diversa da quella di campionato:
// { champions_in_giornata, separata_attiva, separata_ammessa, rigori_previsti }
export const getFormazioneContesto = (stagione, giornata, id_squadra) =>
  get('formazioni.php', { stagione, giornata, id_squadra, modo: 'contesto' })

// Avversaria di Serie A e casa/trasferta di ogni giocatore della rosa per la giornata:
// { giornata_serie_a, giocatori: [{ id_giocatore, serie_a, avversaria, casa, data, ora }] }
// (avversaria/casa = null se la squadra del giocatore non gioca nella giornata),
// con fantamedia stagionale (null se ancora senza voti) e presenze
export const getAvversarieSerieA = (stagione, giornata, id_squadra) =>
  get('formazioni.php', { stagione, giornata, id_squadra, modo: 'avversarie' })

// competizione: 'CAMP' | 'CHAMP'; entrambe = true salva la stessa formazione in entrambe le competizioni
// rigoristi (facoltativo): ordine dei calci di rigore [idGiocatore, ...] (titolari 1-11, poi panchinari),
// solo per i turni di Champions che prevedono supplementari e rigori; [] = nessuna lista
// nascondi (facoltativo): true/false nasconde/mostra la formazione agli altri fino alla prima partita
// di Serie A della giornata (solo se consentito dai parametri di stagione); undefined = invariato
export const saveFormazione = (stagione, giornata, id_squadra, giocatori, competizione = 'CAMP', entrambe = false, rigoristi = undefined, nascondi = undefined) =>
  post('formazioni.php', {
    stagione, giornata, id_squadra, giocatori, competizione, entrambe,
    ...(nascondi !== undefined ? { nascondi } : {}),
    ...(rigoristi !== undefined ? { rigoristi } : {}),
  })

// Ordine dei rigoristi salvato per squadra+giornata: [{ id_giocatore, ordine }]
export const getRigoristi = (stagione, giornata, id_squadra) =>
  get('formazioni.php', { stagione, giornata, id_squadra, modo: 'rigoristi', id_richiedente: idRichiedente() })

// ── All Star Game (Est contro Ovest) ─────────────────────────
// Dati della pagina: { stato: non_configurato|da_giocare|in_corso|giocata, giornata, compagini:[...], risultato }
export const getAllStarGame = (stagione) =>
  get('all_star_game.php', { stagione, modo: 'pagina', id_richiedente: idRichiedente() })

// Dettaglio voti della partita (solo a giornata chiusa / stagioni storiche)
export const getAllStarGameDettaglio = (stagione) =>
  get('all_star_game.php', { stagione, modo: 'dettaglio' })

// Contesto di inserimento formazione per il fantallenatore id_squadra:
// { attivo, giornata_asg, nome_lato, compagni, rosa, formazione, rigoristi, inviata, tutti_ok, modificabile, ... }
export const getAllStarGameContesto = (stagione, giornata, id_squadra) =>
  get('all_star_game.php', { stagione, giornata, id_squadra, modo: 'contesto' })

// azione: 'salva' (giocatori, rigoristi) | 'ok' | 'revoca_ok' | 'invia'
export const azioneAllStarGame = (stagione, giornata, id_squadra, azione, extra = {}) =>
  post('all_star_game.php', { stagione, giornata, id_squadra, azione, ...extra })

// ── Penalità ─────────────────────────────────────────────────

export const getPenalita = (stagione) => get('penalita.php', { stagione })

// ── Auth ─────────────────────────────────────────────────────

export const login = (stagione, utenza, password) =>
  post('login.php', { stagione, utenza, password })

// ── Admin ────────────────────────────────────────────────────

export const adminInsertVoti       = (stagione, giornata, id_squadra, voti) =>
  post('admin/voti.php', { stagione, giornata, id_squadra, voti })

export const adminInsertRisultato  = (stagione, body) =>
  post('admin/risultati.php', { stagione, ...body })

// Fase 3 gestione voti: stato e chiusura giornata (admin/chiusura_giornata.php)
export const getStatoChiusuraGiornata = (stagione, giornata) =>
  get('admin/chiusura_giornata.php', { stagione, giornata })

export const adminChiudiGiornata = (stagione, giornata) =>
  post('admin/chiusura_giornata.php', { stagione, giornata })

// Riapertura dell'ultima giornata chiusa (admin/riapertura_giornata.php)
export const getStatoRiapertura = (stagione) =>
  get('admin/riapertura_giornata.php', { stagione })

export const adminRiapriGiornata = (stagione, giornata) =>
  post('admin/riapertura_giornata.php', { stagione, giornata })

// ── Reset stagione (admin/reset_stagione.php) ─────────────────
// GET  → stato: stagione resettabile (o motivi di blocco), righe per
//        tabella (gruppo 'backup' = salvate in BK_* prima della
//        cancellazione, 'derivati' = solo cancellate), avvisi, backup
//        già eseguiti, frase di conferma da digitare.
// POST → Body { stagione, utenza, password, conferma }: credenziali di
//        un amministratore (verificate lato server) e frase "RESET <stagione>".
//        Esegue backup verificato e poi cancella tutti i dati della stagione.
export const getStatoResetStagione = (stagione) =>
  get('admin/reset_stagione.php', { stagione })

export const adminResetStagione = (stagione, { utenza, password, conferma }) =>
  post('admin/reset_stagione.php', { stagione, utenza, password, conferma })

// ── Ripristino stagione (admin/ripristino_stagione.php) ───────
// GET            → elenco backup (tutte le stagioni) con stato, righe salvate,
//                  se ripristinabili e perché no.
// GET ?bk_id=N   → dettaglio: righe nel backup vs righe attuali per tabella,
//                  avvisi, motivi di blocco, frase di conferma.
// POST           → Body { bk_id, utenza, password, conferma }: credenziali di un
//                  amministratore (verificate lato server) e frase "RIPRISTINA <stagione>".
//                  Se la stagione contiene già dati, li salva prima in un backup
//                  di sicurezza (annullabile) e li sostituisce con quelli del backup.
export const getBackupStagioni = () =>
  get('admin/ripristino_stagione.php')

export const getDettaglioBackup = (bk_id) =>
  get('admin/ripristino_stagione.php', { bk_id })

export const adminRipristinaStagione = (bk_id, { utenza, password, conferma }) =>
  post('admin/ripristino_stagione.php', { bk_id, utenza, password, conferma })

// POST azione 'elimina' → elimina definitivamente uno o più backup (bk_ids).
//   Body { azione: 'elimina', bk_ids, utenza, password, conferma, accetta_perdita }
//   conferma = "ELIMINA <n> BACKUP". accetta_perdita è richiesto se si elimina l'ultima
//   copia ripristinabile di una stagione che oggi non ha più dati.
//   Risposta { ok, eliminati: [{bk_id, stagione, righe}], errori: [{bk_id, errore}], avvisi }
export const adminEliminaBackup = (bk_ids, { utenza, password, conferma, accetta_perdita = false }) =>
  post('admin/ripristino_stagione.php', { azione: 'elimina', bk_ids, utenza, password, conferma, accetta_perdita })

// ── AI: test connessione Anthropic (admin/ai_test.php) ────────
// POST → Body { stagione, utenza, password, azione }: credenziali di una
//        utenza con NEW_UTENZE.abilita_ai = 'Y' (verificate lato server).
//        azione 'diagnostica' → controlli locali, nessun costo
//          { ambiente, config_presente, chiave_configurata, modello_test,
//            modelli, chiamate_in_uscita_possibili }
//        azione 'rete' → raggiungibilità di api.anthropic.com e host di controllo,
//          con proxy predefinito e in diretta (gratuita)
//          { esito, prove, proxy_ambiente, proxy_configurato, curl_versione }
//        azione 'test' (default) → conteggio token (gratuito) + risposta
//        brevissima del modello (costo trascurabile)
//          { modello, conteggio_token, generazione, tutto_ok, ambiente }
export const aiConnessione = (stagione, { utenza, password, azione = 'test' }) =>
  post('admin/ai_test.php', { stagione, utenza, password, azione })

// ── API-Football: statistiche giocatori a fine partita ────────
// Tutte le chiamate sono POST con { stagione, utenza, password, azione, ... }:
// credenziali di un'utenza AMMINISTRATORE, verificate lato server.

// admin/api_football_test.php (Fase 0, nessun salvataggio)
//   azione 'diagnostica' → controlli locali: { ambiente, ora_roma, file_configurazione,
//     chiave_impostata, token_cron_valido, proxy, lega, season_api, regole,
//     quota_max_locale, richieste_oggi, tabelle_mancanti }
//   azione 'rete'        → raggiungibilità di API-Football (gratuita): { esito, prove }
//   azione 'stato'       → piano e quota dell'account (1 richiesta)
//   azione 'copertura'   → copertura della Serie A per stagione (1 richiesta)
//   azione 'prova_fixture' (+ fixture_id opzionale) → analisi di una partita conclusa (2-4 richieste)
export const afTest = (stagione, { utenza, password, azione = 'diagnostica', ...extra }) =>
  post('admin/api_football_test.php', { stagione, utenza, password, azione, ...extra })

// admin/api_football_mapping.php (Fase 1)
//   azioni: stato · squadre_carica · squadre_elenco · squadra_associa { api_team_id, squadra_serie_a }
//           giocatori_carica { api_team_id } · giocatori_automatch { soglia? }
//           giocatori_elenco { filtro: 'da_associare'|'associati', squadra?, q?, limite? }
//           giocatori_cerca_api { q, api_team_id? } · giocatore_associa { id_giocatore, api_player_id|null }
export const afMappatura = (stagione, { utenza, password, azione = 'stato', ...extra }) =>
  post('admin/api_football_mapping.php', { stagione, utenza, password, azione, ...extra })

// admin/raccordo_giocatori.php (raccordo per id dei giocatori tra le stagioni)
//   azioni: stato · ricostruisci { azzera_auto?, riesamina_manuali? } · allinea { stagione_da_allineare }
//           verifica { limite? } · cerca { q } · persona { id_anagrafica }
//           conferma { stagione_giocatore, id_giocatore } · unisci { id_tieni, id_assorbi }
//           collega { stagione_giocatore, id_giocatore, id_anagrafica }  (una sola stagione)
//           separa { stagione_giocatore, id_giocatore }
export const raccordoGiocatori = (stagione, { utenza, password, azione = 'stato', ...extra }) =>
  post('admin/raccordo_giocatori.php', { stagione, utenza, password, azione, ...extra })

// admin/api_football_sync.php (Fase 1)
//   azione 'stato' { giornata? } → { ora_roma, giornate, giornata, partite[], regole, richieste_oggi,
//                                    quota_max_locale, mappatura, ultime_chiamate[] }
//   azione 'simula'  → regole del cron senza chiamate API
//   azione 'esegui'  → sincronizzazione immediata (come il cron)
//   azione 'forza' { giornata, n_partita } → rilegge una singola partita
export const afSync = (stagione, { utenza, password, azione = 'stato', ...extra }) =>
  post('admin/api_football_sync.php', { stagione, utenza, password, azione, ...extra })

// ── Gazzetta: articoli AI pubblicati (articoli.php, pubblico) ──
// GET ?stagione=2026 → [{ id, giornata, titolo, sommario, data_pubblicazione,
//                         formato, id_immagine_copertina }]
// GET ?id=12         → { id, stagione, giornata, titolo, sommario, testo, data_pubblicazione,
//                         formato ('articolo' | 'edizione'), id_immagine_copertina,
//                         pagine[{ ordine, tipo, competizione, titolo, testo,
//                                  id_immagine, didascalia, dati }] }  (pagine: solo edizioni)
export const getArticoli = (stagione) => get('articoli.php', { stagione })
export const getArticolo = (id)       => get('articoli.php', { id })

// URL di un'immagine della Gazzetta (immagine_gazzetta.php, pubblico: serve solo le
// immagini usate da un articolo). v = 'thumb' per la miniatura.
export const urlImmagine = (id, v = 'full') =>
  `${BASE_URL}/immagine_gazzetta.php?id=${Number(id)}${v === 'thumb' ? '&v=thumb' : ''}`

// ── AI: gestione articoli generati (admin/ai_articoli.php) ─────
// POST → Body { stagione, utenza, password, azione, ... } (utenza con abilita_ai = 'Y')
//        azione 'elenco' [filtro_stagione] → { articoli[], spesa_mese_usd, spesa_totale_usd, cambio_eur }
//        'dettaglio' {id} | 'salva' {id, titolo, sommario, testo} | 'pubblica' {id}
//        | 'bozza' {id} | 'elimina' {id}  → articolo aggiornato (pubblica: + sostituiti)
export const aiArticoli = (stagione, body) =>
  post('admin/ai_articoli.php', { stagione, ...body })

// ── AI: profili ed episodi della lega (admin/ai_contesto.php) ──
// POST → Body { stagione, utenza, password, tipo: 'profili'|'episodi', azione, ... }
//        profili: 'elenco' → { profili[], utenze[] } | 'salva' {utenza_profilo, soprannome, carattere,
//                 squadra_cuore, tormentoni, rivalita, note} | 'elimina' {utenza_profilo}
//        episodi: 'elenco' → { episodi[] } | 'salva' {id?, data_episodio, titolo, descrizione, tag,
//                 utenze (CSV), attivo} | 'elimina' {id}
//        fisso:   'elenco' → { blocchi[], max_caratteri_contesto, max_caratteri_stile,
//                 max_caratteri_struttura, stile_default }
//                 | 'salva' {id?, tipo_blocco: 'contesto'|'stile'|'struttura', titolo, testo, ordine, attivo}
//                 | 'elimina' {id}
export const aiContesto = (stagione, body) =>
  post('admin/ai_contesto.php', { stagione, ...body })

// ── AI: libreria immagini della Gazzetta (admin/ai_immagini.php) ──
// POST → Body { stagione, utenza, password, azione, ... } (utenza con abilita_ai = 'Y')
//        'info' → { gd_disponibile, chiave_configurata, max_upload, max_totale, n_immagini,
//                   n_attive, n_senza_descrizione, giocatori_ok, n_giocatori, n_giocatori_abbinate,
//                   n_giocatori_da_verificare, n_giocatori_non_trovate, n_giocatori_proposte,
//                   modelli[{modello, etichetta,
//                   costo_stimato_usd, costo_massimo_usd}], spesa_mese_usd,
//                   tetto_mensile_usd, cambio_eur, utenze[{utenza, allenatore}] }
//        'elenco' {pagina, per_pagina, filtro (tutte|attive|inattive|senza_descrizione|gazzetta|giocatori|
//                 da_abbinare), cerca} → { immagini[], totale, pagina, per_pagina }
//        'dettaglio' {id} | 'salva' {id, descrizione, tag, tono, utenze, attivo}
//        | 'descrivi' {id, modello} (AI, a pagamento) | 'elimina' {id}
//        Ritratti dei giocatori: 'cerca_giocatori' {q, stagione_giocatore} → { giocatori[] }
//        | 'abbina' {id, id_giocatore (0 = scollega)} | 'conferma_proposte' → { confermate }
//        | 'riabbina' → { esaminate, abbinate, da_verificare, non_trovate }
export const aiImmagini = (stagione, body) =>
  post('admin/ai_immagini.php', { stagione, ...body })

// Caricamento di UNA immagine (multipart). Per più file chiamare in sequenza.
// campi: modalita 'manuale' (opzione B) | 'ai' (opzione C, + modello) | 'giocatore' (opzione D: ritratto,
//        giocatore/squadra/stagione dal nome del file),
//        descrizione, tag, tono, utenze, attivo
// → { immagine, duplicata, ai{ richiesta, ok, errore, costo_usd } }
export const aiImmaginiCarica = (stagione, { utenza, password, file, ...campi }) => {
  const fd = new FormData()
  fd.append('stagione', stagione)
  fd.append('utenza', utenza)
  fd.append('password', password)
  fd.append('azione', 'carica')
  Object.entries(campi).forEach(([k, v]) => { if (v !== undefined && v !== null) fd.append(k, v) })
  fd.append('file', file, file.name)
  return postFile('admin/ai_immagini.php', fd)
}

// ── AI: articolo di commento alla giornata (admin/ai_articolo.php) ──
// POST → Body { stagione, utenza, password, azione, giornata, [modello, prompt_hash] }
//        Credenziali di una utenza con NEW_UTENZE.abilita_ai = 'Y'.
//        azione 'anteprima' (GRATUITA) → costo previsto per ogni modello
//          { giornata, riepilogo, prompt_hash, max_token, parole_target,
//            spesa_mese_usd, tetto_mensile_usd, cambio_eur,
//            modelli[{ modello, etichetta, token_input, approssimato,
//                      costo_tipico_usd, costo_massimo_usd, entro_tetto }],
//            prompt_utente }
//        Opzionali: formato ('articolo' | 'edizione') e contesto_giornata (note libere)
//        azione 'genera' (A PAGAMENTO) → richiede modello e il prompt_hash
//        dell'anteprima; salva la BOZZA in NEW_ARTICOLI
//          { articolo{ id, titolo, sommario, testo, stato, modello, troncato, formato,
//                      id_immagine_copertina, pagine[] }, pagine_mancanti[],
//            formato_ok, token_input, token_output, costo_usd,
//            costo_stimato_usd, costo_massimo_usd, ms }
//        GENERAZIONE DIFFERITA (Message Batches: nessuna connessione lunga, -50% di costo,
//        di solito pochi minuti): azione 'genera' con asincrono = true risponde subito
//          { differita: true, job{ id, stato, modello, formato, giornata, creato_il } }
//        e poi azione 'stato' con job_id (richiesta breve, da ripetere ogni ~15 s)
//          { job{ stato: 'in_corso' | 'in_salvataggio' | 'completato' | 'errore', errore, ... },
//            [avviso], [articolo{...} e gli altri campi di 'genera' a lavoro completato] }
//        L'anteprima riporta anche differita_disponibile, sconto_differita, job_in_corso
//        e, per ogni modello, costo_tipico_differita_usd / costo_massimo_differita_usd.
export const aiArticolo = (stagione, { utenza, password, azione, giornata, modello, prompt_hash, formato, contesto_giornata, asincrono, job_id }) =>
  post('admin/ai_articolo.php', { stagione, utenza, password, azione, giornata, modello, prompt_hash, formato, contesto_giornata, asincrono, job_id })

// ── Inizializzazione stagione (pagina admin) ──────────────────
// GET  → dati per la stagione, una riga per squadra (join Squadre +
//        Allenatori + Utenze). Se la stagione non ha ancora dati,
//        risponde con quelli dell'ultima stagione disponibile
//        (campo "fonte_stagione" nella risposta). "formazione_presente"
//        indica se la stagione ha già formazioni inserite (in tal
//        caso il salvataggio è limitato a utenza/password/abilitazione).
//        La password non viene mai restituita.
// POST → Passo 1 (fase "utenze"): Body { stagione, fase: 'utenze', righe: [...] }.
//        Se non esistono ancora formazioni per la stagione, consolida
//        NEW_SQUADRE + NEW_ALLENATORI + NEW_UTENZE (cancellazione
//        preventiva per stagione, operazione ripetibile). Se esistono
//        già formazioni, aggiorna solo utenza/password/abilitazione/
//        amministratore/email delle squadre esistenti. Non tocca i
//        calendari.
//        Passo 2 (fase "calendari"): Body { stagione, fase: 'calendari' }.
//        Rigenera NEW_CALENDARIO e NEW_CALENDARIO_CHAMP leggendo numero
//        di giornate e giornate Champions dalla configurazione di stagione.
// GET  ?fase=calendari → stato/verifica del passo 2.
export const getInizializzazioneStagione = (stagione) =>
  get('admin/inizializza_stagione.php', { stagione })

export const adminInizializzaStagione = (stagione, payload) =>
  post('admin/inizializza_stagione.php', { stagione, fase: 'utenze', ...payload })

export const getStatoCalendariStagione = (stagione) =>
  get('admin/inizializza_stagione.php', { stagione, fase: 'calendari' })

export const adminCreaCalendariStagione = (stagione) =>
  post('admin/inizializza_stagione.php', { stagione, fase: 'calendari' })

// ── Inserimento rose ─────────────────────────────────────────
// Carica il file Excel (sheet "Giocatori") ed esegue i 3 step
// di caricamento (BASE_ASTA -> GIOCATORI / GIOCATORI_SVINCOLATI).
export const adminInserimentoRose = (stagione, file) => {
  const formData = new FormData()
  formData.append('stagione', stagione)
  formData.append('file', file)
  return postFile('admin/inserimento_rose.php', formData)
}

// ── Aggiorna lista giocatori (pagina admin) ──────────────────
// Carica il listone ufficiale (xlsx, foglio "Tutti") e lo confronta con i giocatori
// della stagione in corso. azione = 'anteprima' (non scrive nulla) | 'applica'.
//   nuovi        -> inseriti come svincolati
//   fuori_lista  -> restano in lista giocatori ma non acquistabili / "giocatore ceduto" se in rosa
//   rientrati    -> di nuovo in lista
// Errori di validazione del file: err.details = [{ riga, campo, messaggio }]
export const adminAggiornaListaGiocatori = (stagione, file, { utenza, password }, azione = 'anteprima') => {
  const formData = new FormData()
  formData.append('stagione', stagione)
  formData.append('utenza', utenza)
  formData.append('password', password)
  formData.append('azione', azione)
  formData.append('file', file)
  return postFile('admin/aggiorna_lista_giocatori.php', formData)
}

// ── Gestisci regole di calcolo (pagina admin) ────────────────
// Configurazione usata dal motore di calcolo dei voti fantacalcio
// (bonus/malus del giocatore + parametri degli algoritmi di
// modificatore difesa/centrocampo/attacco). Se la stagione non ha
// ancora una configurazione, il GET la crea da solo (ereditandola
// dalla stagione precedente o usando i valori di default) e la
// restituisce già pronta.
export const getRegoleCalcolo = (stagione) =>
  get('admin/regole_calcolo.php', { stagione })

// payload: { bonus?: [{codice, etichetta, valore, ordine, attivo}], algoritmi?: { DIFESA|CENTROCAMPO|ATTACCO: {algoritmo, parametri, descrizione} } }
export const adminSalvaRegoleCalcolo = (stagione, payload) =>
  post('admin/regole_calcolo.php', { stagione, ...payload })

// ── Gestione voti (pagina admin) ─────────────────────────────
// GET  → giornata di riferimento (ultima non chiusa), elenco giornate
//        del calendario con stato di chiusura e n. di voti Serie A
//        già caricati.
// POST → Fase 1: upload del file Excel (sheet "Italia") con i voti
//        della Serie A per la giornata indicata (tabella
//        NEW_VOTI_SERIE_A). Con forza=true si carica anche se la
//        giornata nel titolo del file differisce da quella scelta
//        (altrimenti errore GIORNATA_MISMATCH).
export const getVotiSerieAInfo = (stagione) =>
  get('admin/voti_serie_a.php', { stagione })

export const adminCaricaVotiSerieA = (stagione, giornata, file, forza = false) => {
  const formData = new FormData()
  formData.append('stagione', stagione)
  // giornata (fantacampionato) opzionale: se omessa il backend la ricava dalla
  // giornata di Serie A indicata nel file, tramite GIORNATA_SERIE_A_INIZIO
  if (giornata != null) formData.append('giornata', giornata)
  if (forza) formData.append('forza', '1')
  formData.append('file', file)
  return postFile('admin/voti_serie_a.php', formData)
}

// Fase 2: calcola i voti fantacalcio della giornata (NEW_VOTI + NEW_RISULTATI)
// a partire dai voti Serie A caricati in fase 1, con CalcolatoreVoti.php e
// le regole di NEW_REGOLE_BONUS / NEW_REGOLE_ALGORITMI. Ripetibile finché
// la giornata non è chiusa.
export const adminCalcolaGiornata = (stagione, giornata) =>
  post('admin/calcolo_giornata.php', { stagione, giornata })

// Ricalcolo correttivo di una giornata GIÀ CHIUSA (admin/calcolo_giornata.php, parametro modalita).
// - anteprima: sola lettura. Restituisce il confronto prima/dopo (partite, giocatori, classifica)
//   e i potenziali impatti su Champions League, All Star Game, mercati e dati collegati.
// - ricalcolo_chiusa: applica il ricalcolo del solo campionato della giornata e ricostruisce
//   statistiche, classifica e Top/Flop 11 fino all'ultima giornata chiusa (il flag di chiusura
//   non cambia). Le altre competizioni non vengono modificate.
export const adminAnteprimaRicalcoloGiornata = (stagione, giornata) =>
  post('admin/calcolo_giornata.php', { stagione, giornata, modalita: 'anteprima' })

export const adminRicalcolaGiornataChiusa = (stagione, giornata) =>
  post('admin/calcolo_giornata.php', { stagione, giornata, modalita: 'ricalcolo_chiusa' })

// ── Importa calendario Serie A (pagina admin) ────────────────
// GET  → riepilogo del calendario Serie A già caricato per la stagione
//        (totale partite, giornate con date, n. partite e n. orari
//        da definire).
// POST → upload del file Excel (sheet "Tutte le partite") con tutte le
//        partite della Serie A (tabella NEW_CALENDARIO_SERIE_A). Il
//        calendario della stagione viene sostituito; in caso di errori
//        di validazione (VALIDATION_ERROR) non viene scritto nulla.
export const getCalendarioSerieAInfo = (stagione) =>
  get('admin/calendario_serie_a.php', { stagione })

export const adminImportaCalendarioSerieA = (stagione, file) => {
  const formData = new FormData()
  formData.append('stagione', stagione)
  formData.append('file', file)
  return postFile('admin/calendario_serie_a.php', formData)
}

// Statistiche selezionabili della dashboard (aree Statistiche, Confronta,
// Andamento): catalogo metriche, valori e serie per giornata di TUTTE le
// squadre della lega e benchmark di lega, per UNA competizione.
// vista: 'SCHIERATI' | 'ROSA' (filtro giocatori): ha effetto solo sulle metriche con `giocatori: true`.
export const getDashboardMetriche = (stagione, competizione = 'CAMP', vista = 'SCHIERATI') =>
  get('dashboard_metriche.php', { stagione, competizione, vista })

// Area "Statistiche" della dashboard: analisi di un reparto.
// ruolo: 1 = portieri, 2 = difensori, 3 = centrocampisti, 4 = attaccanti.
// vista: 'SCHIERATI' (solo chi ha concorso al punteggio) | 'ROSA' (tutta la rosa, schierata o no).
export const getDashboardRuoli = (stagione, id_squadra, ruolo, competizione = 'CAMP', vista = 'SCHIERATI') =>
  get('dashboard_ruoli.php', { stagione, id_squadra, ruolo, competizione, vista })

// Area "Prepara la prossima partita": avversario, Top 11, Serie A.
export const getDashboardPrepara = (stagione, id_squadra, competizione = 'CAMP') =>
  get('dashboard_prepara.php', { stagione, id_squadra, competizione, id_richiedente: idRichiedente() })

// Area "Analizza match passati": per una partita già giocata (default: l'ultima) di UNA
// competizione ('CAMP' | 'CHAMP'): performance di giornata vs media della stagione (squadra e
// avversario), formazione schierata vs migliore possibile, bonus persi, percentile ed esiti
// tra tutte le formazioni possibili. `giornata` omessa = ultima partita giocata.
export const getDashboardAnalisiMatch = (stagione, id_squadra, competizione = 'CAMP', giornata = null) =>
  get('dashboard_analisi_match.php', {
    stagione, id_squadra, competizione,
    ...(giornata !== null && giornata !== undefined ? { giornata } : {}),
  })

// Area "Analizza fortuna/sfortuna" della dashboard di squadra (solo campionato, giornate chiuse).
// sezione: formazione | mercato | avversari | calendario.
// La sezione "formazione" calcola tutte le formazioni possibili giornata per giornata e può rispondere
// in modo parziale (completo = false): va richiamata finché completo è true.
// sogliaRarita (1-50, %): frequenza sotto cui un evento è "raro" (solo avversari).
export const getDashboardFortuna = (stagione, id_squadra, sezione, sogliaRarita = null) =>
  get('dashboard_fortuna.php', {
    stagione, id_squadra, sezione,
    ...(sogliaRarita !== null && sogliaRarita !== undefined ? { soglia_rarita: sogliaRarita } : {}),
  })

// Richiamo LIVE dell'intestazione della dashboard: finestra della giornata,
// risultato (reale o simulato) delle partite della squadra, giocatori delle
// prossime partite di Serie A di oggi e primi panchinari.
export const getDashboardLive = (stagione, id_squadra) =>
  get('dashboard_live.php', { stagione, id_squadra })

// ── Dashboard lega ───────────────────────────────────────────
// Prossima giornata (o giornata in corso) a livello di lega: partite di
// campionato e Champions, stato formazioni, scadenza e finestra LIVE.
export const getDashboardLega = (stagione) =>
  get('dashboard_lega.php', { stagione })

// Scheda "Statistiche" della Dashboard lega: fantapunti, voti (per entrambi i filtri giocatori),
// casa/trasferta, gol (segnati/subiti, partite con/senza gol, distribuzione dei punteggi),
// reparti (per entrambi i filtri giocatori) e partite di tutte le squadre (forma, matrice dei
// risultati), per UNA competizione.
export const getDashboardLegaStatistiche = (stagione, competizione = 'CAMP') =>
  get('dashboard_lega_statistiche.php', { stagione, competizione })

// Dettaglio di UN reparto sull'intera lega (sezione "Reparti" della scheda Statistiche).
// ruolo: 1 = portieri, 2 = difensori, 3 = centrocampisti, 4 = attaccanti.
// vista: 'SCHIERATI' (solo chi ha concorso al punteggio) | 'ROSA' (tutta la rosa, schierata o no).
export const getDashboardLegaReparti = (stagione, ruolo, competizione = 'CAMP', vista = 'SCHIERATI') =>
  get('dashboard_lega_reparti.php', { stagione, ruolo, competizione, vista })

// Scheda "Prossima giornata" della Dashboard lega, per UNA competizione: ultimi risultati e storico
// incontri delle partite del turno, giocatori e reparti in forma, formazioni inserite sugli incontri
// di Serie A. Stesse formule dell'area "Prepara la prossima partita" della Dashboard squadra.
// id_richiedente: per mostrare all'interessato la propria formazione anche se nascosta agli altri.
export const getDashboardLegaProssima = (stagione, competizione = 'CAMP') =>
  get('dashboard_lega_prossima.php', { stagione, competizione, id_richiedente: idRichiedente() })

// Record storici dei giocatori su tutte le stagioni.
// competizione: 'CAMP' | 'CHAMP'; ruolo: 0 = tutti, 1..4 = reparto.
export const getRecordStorici = (competizione = 'CAMP', ruolo = 0) =>
  get('record_storici.php', { competizione, ruolo })

// Record delle squadre su tutte le stagioni (posizioni 1..10). competizione: 'CAMP' | 'CHAMP'.
export const getRecordSquadre = (competizione = 'CAMP') =>
  get('record_squadre.php', { competizione })

// Bilancio delle squadre su tutte le stagioni: quote versate, premi, saldo e andamento (euro).
export const getAnalisiFinanziaria = () => get('analisi_finanziaria.php')


// ── Mercato (prima finestra di riparazione, svincolati) ──────────────────
// Stato: configurazione, sessioni, ordine di chiamata, squadra di turno, scadenza.
export const getMercato = (stagione) =>
  get('mercato.php', { stagione, id_richiedente: idRichiedente() })

// Svincolati (con flag "acquistabile": false per la squadra cedente nella finestra e per tutte nella sessione della cessione);
// ruolo 1..4 facoltativo, q = ricerca per nome
export const getMercatoSvincolati = (stagione, ruolo, q) =>
  get('mercato.php', { stagione, modo: 'svincolati', ruolo: ruolo || null, q: q || null, id_richiedente: idRichiedente() })

// Analisi degli svincolati (pagina "Mercato > Svincolati"): statistiche, indice di valore,
// prezzo e, per l'utente loggato, budget residuo e sostenibilità dell'acquisto
export const getMercatoAnalisiSvincolati = (stagione) =>
  get('mercato.php', { stagione, modo: 'analisi_svincolati', id_richiedente: idRichiedente() })

export const getMercatoRosa = (stagione, id_squadra) =>
  get('mercato.php', { stagione, modo: 'rosa', id_squadra })

// Transazioni salvate (tutte, oppure di una sessione)
export const getMercatoStorico = (stagione, sessione) =>
  get('mercato.php', { stagione, modo: 'storico', sessione: sessione || null })

// Acquisto di uno svincolato cedendo un giocatore della propria rosa (stesso ruolo)
export const mercatoAcquista = (stagione, id_squadra, id_giocatore_acquistato, id_giocatore_ceduto) =>
  post('mercato.php', { stagione, azione: 'acquista', id_squadra, id_giocatore_acquistato, id_giocatore_ceduto })

export const mercatoPassa = (stagione, id_squadra) =>
  post('mercato.php', { stagione, azione: 'passa', id_squadra })

// Solo amministratore: salta la squadra di turno
export const mercatoSalta = (stagione, id_squadra) =>
  post('mercato.php', { stagione, azione: 'salta', id_squadra, id_richiedente: idRichiedente() })

// ── Mercato: seconda finestra di riparazione (ad asta, in presenza) ──────
export const getMercato2 = (stagione) =>
  get('mercato_seconda_finestra.php', { stagione, id_richiedente: idRichiedente() })

export const getMercato2Svincolati = (stagione) =>
  get('mercato_seconda_finestra.php', { stagione, modo: 'svincolati' })

export const getMercato2Storico = (stagione) =>
  get('mercato_seconda_finestra.php', { stagione, modo: 'storico' })

const post2 = (stagione, body) =>
  post('mercato_seconda_finestra.php', { stagione, id_richiedente: idRichiedente(), ...body })

// Solo amministratore
export const mercato2Avvia = (stagione) => post2(stagione, { azione: 'avvia' })
export const mercato2Azzera = (stagione) => post2(stagione, { azione: 'azzera' })
export const mercato2AnnullaUltima = (stagione) => post2(stagione, { azione: 'annulla_ultima' })

// Squadra di turno o amministratore
export const mercato2Aggiudica = (stagione, id_giocatore, id_squadra_aggiudicataria, prezzo) =>
  post2(stagione, { azione: 'aggiudica', id_giocatore, id_squadra_aggiudicataria, prezzo })
export const mercato2Passa = (stagione) => post2(stagione, { azione: 'passa' })

// ── Admin: archivio errori di comunicazione (NEW_LOG_ERRORI) ──────────────
// azione: 'riepilogo' | 'elenco' | 'elimina'
export const adminLogErrori = (stagione, { utenza, password, azione = 'riepilogo', ...extra }) =>
  post('admin/log_errori.php', { stagione, utenza, password, azione, ...extra })

// ── Segnalazioni di problemi ─────────────────────────────────
// Invio dal pulsante "Segnala un problema" (solo utenti collegati).
// formData: stagione, id_utente, categoria, descrizione, pagina, [contesto],
//           [screenshot], [allegati[]]  (vedi backend/segnalazioni.php)
export const inviaSegnalazione = (formData) => postFile('segnalazioni.php', formData)

// Gestione (solo amministratori)
// POST → Body { stagione, utenza, password, azione, ... }
//   'elenco'    { stato, categoria, cerca, pagina, per_pagina } → { righe[], totale, per_stato, categorie }
//   'dettaglio' { id }            → { segnalazione, allegati[] }
//   'allegato'  { id_allegato }   → { mime, dimensione, data_uri }
//   'aggiorna'  { id, stato, note_gestore }
//   'elimina'   { id }
export const adminSegnalazioni = (stagione, { utenza, password, azione = 'elenco', ...extra }) =>
  post('admin/segnalazioni.php', { stagione, utenza, password, azione, ...extra })
