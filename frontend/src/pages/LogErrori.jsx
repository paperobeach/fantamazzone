import { useState, useMemo } from 'react'
import { adminLogErrori } from '../api/client'
import { PageHeader } from '../components/ui'
import {
  useCredenzialiAdmin, CardCredenziali, Avviso, Pulsante,
} from '../components/ApiFootballUi'
import {
  RefreshCw, XCircle, ChevronLeft, ChevronRight, Trash2, CheckCircle2, Wifi, WifiOff,
} from 'lucide-react'

// ============================================================
// "Log errori" — consultazione dell'archivio degli errori di comunicazione
// (NEW_LOG_ERRORI), per capire cosa c'e' dietro ai "Failed to fetch" occasionali.
//
// Origine CLIENT: rilevati dal browser (rete caduta, timeout, risposta non
// valida, HTTP 5xx), anche quelli poi recuperati da un nuovo tentativo.
// Origine SERVER: fatal error PHP e risposte 5xx registrati dal backend.
// Accesso: solo amministratori (credenziali verificate lato server).
// ============================================================

const PERIODI = [
  { v: 1,  l: 'Ultimo giorno' },
  { v: 7,  l: 'Ultimi 7 giorni' },
  { v: 30, l: 'Ultimi 30 giorni' },
  { v: 60, l: 'Ultimi 60 giorni' },
]

// Spiegazione dei codici, per leggere i numeri senza dover ricordare cosa significano
const CODICI = {
  NETWORK_ERROR: 'Connessione caduta o server irraggiungibile ("Failed to fetch")',
  OFFLINE:       'Il dispositivo era offline',
  TIMEOUT:       'Il server non ha risposto entro il tempo massimo',
  BAD_RESPONSE:  'Risposta non JSON (warning PHP, pagina HTML dell\'hosting)',
  SERVER_ERROR:  'Risposta HTTP 5xx',
  PHP_FATAL:     'Fatal error PHP (anche tempo massimo o memoria esauriti)',
  PHP_ECCEZIONE: 'Eccezione non gestita lato PHP (5xx)',
}

/** "2026-11-28 14:05:03" (UTC) → "28/11/2026 15:05:03" (ora locale del browser) */
function fmtLocale(s) {
  if (!s) return '—'
  const d = new Date(String(s).replace(' ', 'T') + 'Z')
  return isNaN(d) ? s : d.toLocaleString('it-IT', { dateStyle: 'short', timeStyle: 'medium' })
}

function Statistica({ etichetta, valore, nota, tono }) {
  const col = tono === 'red' ? 'text-red-300' : tono === 'green' ? 'text-green-300' : 'text-slate-100'
  return (
    <div className="card p-4">
      <p className="text-xs text-slate-500 mb-1">{etichetta}</p>
      <p className={`text-2xl font-semibold tabular-nums ${col}`}>{valore}</p>
      {nota && <p className="text-xs text-slate-600 mt-1">{nota}</p>}
    </div>
  )
}

/** Istogramma minimale a barre orizzontali (nessuna libreria). */
function Barre({ righe, formatta = (r) => r.etichetta }) {
  const max = Math.max(1, ...righe.map(r => r.n))
  if (righe.length === 0) return <p className="text-xs text-slate-600">Nessun dato</p>
  return (
    <ul className="space-y-1.5">
      {righe.map((r, i) => (
        <li key={i} className="text-xs">
          <div className="flex justify-between gap-3 text-slate-400 mb-0.5">
            <span className="truncate min-w-0" title={String(formatta(r))}>{formatta(r)}</span>
            <span className="tabular-nums text-slate-300">{r.n}</span>
          </div>
          <div className="h-1.5 rounded bg-white/5">
            <div className="h-1.5 rounded bg-grass-500/70" style={{ width: `${Math.max(2, (r.n / max) * 100)}%` }} />
          </div>
        </li>
      ))}
    </ul>
  )
}

function Blocco({ titolo, sotto, children }) {
  return (
    <div className="card p-5">
      <h4 className="text-sm font-semibold text-slate-200">{titolo}</h4>
      {sotto && <p className="text-xs text-slate-600 mb-3">{sotto}</p>}
      {!sotto && <div className="mb-3" />}
      {children}
    </div>
  )
}

export default function LogErrori() {
  const cred = useCredenzialiAdmin()
  const [giorni, setGiorni]     = useState(7)
  const [caricando, setCaric]   = useState(false)
  const [errore, setErrore]     = useState(null)
  const [riep, setRiep]         = useState(null)
  const [elenco, setElenco]     = useState(null)
  const [filtri, setFiltri]     = useState({ codice: '', origine: '', endpoint: '', solo_non_recuperati: false })
  const [pagina, setPagina]     = useState(1)
  const [conserva, setConserva] = useState(30)
  const [esitoPulizia, setEsito] = useState(null)

  const chiama = (azione, extra = {}) =>
    adminLogErrori(cred.stagioneRif, { ...cred.auth, azione, giorni, ...extra })

  const carica = async (nuovaPagina = 1, f = filtri) => {
    setErrore(null); setCaric(true)
    try {
      const [r, e] = await Promise.all([
        chiama('riepilogo'),
        chiama('elenco', { ...f, pagina: nuovaPagina, per_pagina: 50 }),
      ])
      setRiep(r); setElenco(e); setPagina(nuovaPagina)
    } catch (err) {
      setErrore(err.message)
    } finally {
      setCaric(false)
    }
  }

  const soloElenco = async (nuovaPagina, f = filtri) => {
    setErrore(null); setCaric(true)
    try {
      setElenco(await chiama('elenco', { ...f, pagina: nuovaPagina, per_pagina: 50 }))
      setPagina(nuovaPagina)
    } catch (err) {
      setErrore(err.message)
    } finally {
      setCaric(false)
    }
  }

  const elimina = async () => {
    if (!window.confirm(
      conserva === 0
        ? 'Eliminare TUTTE le segnalazioni archiviate?'
        : `Eliminare le segnalazioni più vecchie di ${conserva} giorni?`
    )) return
    setErrore(null); setEsito(null); setCaric(true)
    try {
      const r = await chiama('elimina', { giorni_conserva: conserva })
      setEsito(`Eliminate ${r.eliminati} segnalazioni.`)
      await carica(1)
    } catch (err) {
      setErrore(err.message)
      setCaric(false)
    }
  }

  const aggiornaFiltro = (k, v) => {
    const nuovi = { ...filtri, [k]: v }
    setFiltri(nuovi)
    if (elenco) soloElenco(1, nuovi)
  }

  const pagTot = elenco ? Math.max(1, Math.ceil(elenco.totale / elenco.per_pagina)) : 1
  const nonRecuperati = riep ? riep.totale - riep.recuperati : 0
  const codiciPresenti = useMemo(() => [...new Set((riep?.per_codice ?? []).map(c => c.codice))], [riep])
  const off = !cred.pronto || caricando

  return (
    <div className="animate-fade-up">
      <PageHeader
        label="Utility"
        title="Log errori"
        subtitle="Archivio degli errori di comunicazione tra il sito e il server (rete caduta, timeout, risposte non valide, errori 5xx), compresi quelli risolti da un nuovo tentativo automatico. Serve a capire se i «Failed to fetch» dipendono dalla rete degli utenti o dall'hosting."
      />

      <CardCredenziali cred={cred} />

      <div className="card p-6 max-w-2xl mb-6">
        <div className="flex flex-wrap items-end gap-3">
          <div>
            <label htmlFor="log-periodo" className="text-xs text-slate-600 mb-1 block">Periodo</label>
            <select id="log-periodo" value={giorni} onChange={e => setGiorni(Number(e.target.value))} className="fanta-input">
              {PERIODI.map(p => <option key={p.v} value={p.v}>{p.l}</option>)}
            </select>
          </div>
          <Pulsante primario icona={RefreshCw} onClick={() => carica(1)} disabled={off} caricando={caricando}>
            Carica
          </Pulsante>
        </div>
        {errore && <div className="mt-4"><Avviso tono="red" icona={XCircle}>{errore}</Avviso></div>}
        {esitoPulizia && <div className="mt-4"><Avviso tono="green" icona={CheckCircle2}>{esitoPulizia}</Avviso></div>}
      </div>

      {riep && (
        <div className="space-y-6">
          {riep.totale === 0 && (
            <Avviso tono="green" icona={CheckCircle2}>
              Nessun errore archiviato nel periodo: se sul sito compaiono comunque errori, verifica che la
              versione aggiornata del front end sia pubblicata.
            </Avviso>
          )}

          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <Statistica etichetta="Errori nel periodo" valore={riep.totale} />
            <Statistica etichetta="Risolti da un nuovo tentativo" valore={riep.recuperati}
              nota="L'utente non se n'è accorto" tono="green" />
            <Statistica etichetta="Non risolti" valore={nonRecuperati}
              nota="Visibili all'utente" tono={nonRecuperati > 0 ? 'red' : undefined} />
            <Statistica etichetta="% risolti automaticamente"
              valore={riep.totale ? `${Math.round((riep.recuperati / riep.totale) * 100)}%` : '—'} />
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <Blocco titolo="Per tipo di errore" sotto="Origine tra parentesi: C = browser, S = server">
              <Barre
                righe={riep.per_codice.map(c => ({ ...c, n: Number(c.n), etichetta: `${c.codice} (${c.origine === 'SERVER' ? 'S' : 'C'})` }))}
                formatta={r => <span title={CODICI[r.codice] ?? ''}>{r.etichetta}</span>}
              />
              <ul className="mt-4 space-y-1 text-xs text-slate-600">
                {codiciPresenti.filter(c => CODICI[c]).map(c => (
                  <li key={c}><span className="text-slate-400">{c}</span>: {CODICI[c]}</li>
                ))}
              </ul>
            </Blocco>

            <Blocco titolo="Per ora del giorno (ora italiana)" sotto="Picchi concentrati in certe ore indicano un limite dell'hosting">
              <Barre righe={riep.per_ora.map(o => ({ n: Number(o.n), etichetta: `${String(o.ora).padStart(2, '0')}:00` }))} />
            </Blocco>

            <Blocco titolo="Per giorno">
              <Barre righe={riep.per_giorno.map(g => ({ n: Number(g.n), etichetta: String(g.giorno).split('-').reverse().join('/') }))} />
            </Blocco>

            <Blocco titolo="Per dispositivo e rete" sotto="Solo errori rilevati dal browser">
              <div className="grid grid-cols-2 gap-6">
                <Barre righe={riep.per_dispositivo.map(d => ({ n: Number(d.n), etichetta: d.dispositivo }))} />
                <Barre righe={riep.per_connessione.map(d => ({ n: Number(d.n), etichetta: d.connessione }))} />
              </div>
            </Blocco>
          </div>

          <Blocco titolo="Endpoint più colpiti" sotto="Durata media alta + TIMEOUT/NETWORK_ERROR = richiesta interrotta dall'hosting">
            {riep.per_endpoint.length === 0 ? <p className="text-xs text-slate-600">Nessun dato</p> : (
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="text-left text-xs text-slate-500">
                      <th className="py-1 pr-4 font-medium">Endpoint</th>
                      <th className="py-1 pr-4 font-medium text-right">Errori</th>
                      <th className="py-1 pr-4 font-medium text-right">Risolti</th>
                      <th className="py-1 pr-4 font-medium text-right">Durata media</th>
                      <th className="py-1 font-medium">Ultimo</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-white/5">
                    {riep.per_endpoint.map(e => (
                      <tr key={e.endpoint} className="text-slate-300">
                        <td className="py-1.5 pr-4 break-all">{e.endpoint}</td>
                        <td className="py-1.5 pr-4 text-right tabular-nums">{e.n}</td>
                        <td className="py-1.5 pr-4 text-right tabular-nums">{e.recuperati}</td>
                        <td className="py-1.5 pr-4 text-right tabular-nums">{e.durata_media_ms != null ? `${(e.durata_media_ms / 1000).toFixed(1)} s` : '—'}</td>
                        <td className="py-1.5 text-xs text-slate-500 whitespace-nowrap">{fmtLocale(e.ultimo)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Blocco>

          {riep.per_utente.length > 0 && (
            <Blocco titolo="Utenti più interessati" sotto="Pochi utenti con molti errori = problema della loro connessione, non del server">
              <Barre righe={riep.per_utente.map(u => ({ n: Number(u.n), etichetta: u.utente }))} />
            </Blocco>
          )}

          <Blocco titolo="Elenco dettagliato">
            <div className="flex flex-wrap items-end gap-3 mb-4">
              <div>
                <label htmlFor="f-codice" className="text-xs text-slate-600 mb-1 block">Tipo</label>
                <select id="f-codice" value={filtri.codice} onChange={e => aggiornaFiltro('codice', e.target.value)} className="fanta-input">
                  <option value="">Tutti</option>
                  {codiciPresenti.map(c => <option key={c} value={c}>{c}</option>)}
                </select>
              </div>
              <div>
                <label htmlFor="f-origine" className="text-xs text-slate-600 mb-1 block">Origine</label>
                <select id="f-origine" value={filtri.origine} onChange={e => aggiornaFiltro('origine', e.target.value)} className="fanta-input">
                  <option value="">Tutte</option>
                  <option value="CLIENT">Browser</option>
                  <option value="SERVER">Server</option>
                </select>
              </div>
              <div>
                <label htmlFor="f-endpoint" className="text-xs text-slate-600 mb-1 block">Endpoint contiene</label>
                <input id="f-endpoint" type="text" value={filtri.endpoint} className="fanta-input"
                  onChange={e => setFiltri({ ...filtri, endpoint: e.target.value })}
                  onKeyDown={e => { if (e.key === 'Enter') soloElenco(1) }}
                  onBlur={() => soloElenco(1)} />
              </div>
              <label className="flex items-center gap-2 text-sm text-slate-400 pb-2">
                <input type="checkbox" checked={filtri.solo_non_recuperati}
                  onChange={e => aggiornaFiltro('solo_non_recuperati', e.target.checked)} />
                Solo non risolti
              </label>
            </div>

            {elenco && elenco.righe.length === 0 && <p className="text-sm text-slate-500">Nessuna segnalazione con questi filtri.</p>}

            <ul className="divide-y divide-white/5">
              {elenco?.righe.map(r => (
                <li key={r.id} className="py-2.5">
                  <details>
                    <summary className="cursor-pointer list-none flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                      {r.online === 'N' ? <WifiOff className="w-4 h-4 text-red-400" /> : <Wifi className="w-4 h-4 text-slate-500" />}
                      <span className="text-slate-500 text-xs tabular-nums">{fmtLocale(r.data_ora)}</span>
                      <span className={`text-xs px-1.5 py-0.5 rounded ${r.origine === 'SERVER' ? 'bg-gold-500/10 text-gold-300' : 'bg-white/5 text-slate-300'}`}>
                        {r.origine === 'SERVER' ? 'Server' : 'Browser'}
                      </span>
                      <span className="text-slate-200 font-medium">{r.codice}</span>
                      <span className="text-slate-400 break-all">{r.metodo} {r.endpoint}</span>
                      {r.recuperato === 'Y' && <span className="text-xs text-green-400">risolto al tentativo {r.tentativi}</span>}
                      {r.utente && <span className="text-xs text-slate-500">· {r.utente}</span>}
                    </summary>
                    <dl className="mt-2 ml-7 grid grid-cols-[auto,1fr] gap-x-4 gap-y-1 text-xs text-slate-500">
                      <dt>Messaggio</dt><dd className="text-slate-300 break-words">{r.messaggio || '—'}</dd>
                      <dt>Dettaglio tecnico</dt><dd className="text-slate-300 break-words">{r.tecnico || '—'}</dd>
                      <dt>HTTP</dt><dd className="text-slate-300">{r.http || 'nessuna risposta'}</dd>
                      <dt>Durata</dt><dd className="text-slate-300">{r.durata_ms != null ? `${(r.durata_ms / 1000).toFixed(1)} s` : '—'} · {r.tentativi} tentativ{Number(r.tentativi) === 1 ? 'o' : 'i'}</dd>
                      <dt>Pagina</dt><dd className="text-slate-300 break-all">{r.pagina || '—'}</dd>
                      <dt>Rete</dt><dd className="text-slate-300">{r.connessione || 'n.d.'}{r.online === 'N' ? ' · offline' : ''}</dd>
                      <dt>Browser</dt><dd className="text-slate-300 break-words">{r.browser || '—'}</dd>
                    </dl>
                  </details>
                </li>
              ))}
            </ul>

            {elenco && elenco.totale > elenco.per_pagina && (
              <div className="flex items-center justify-between mt-4 text-sm text-slate-400">
                <Pulsante piccolo icona={ChevronLeft} disabled={off || pagina <= 1} onClick={() => soloElenco(pagina - 1)}>Precedenti</Pulsante>
                <span>Pagina {pagina} di {pagTot} · {elenco.totale} segnalazioni</span>
                <Pulsante piccolo icona={ChevronRight} disabled={off || pagina >= pagTot} onClick={() => soloElenco(pagina + 1)}>Successive</Pulsante>
              </div>
            )}
          </Blocco>

          <Blocco titolo="Manutenzione" sotto="Le segnalazioni più vecchie di 60 giorni vengono eliminate in automatico.">
            <div className="flex flex-wrap items-end gap-3">
              <div>
                <label htmlFor="log-conserva" className="text-xs text-slate-600 mb-1 block">Elimina quelle più vecchie di (giorni, 0 = tutte)</label>
                <input id="log-conserva" type="text" inputMode="numeric" value={conserva} className="fanta-input max-w-[8rem]"
                  onChange={e => setConserva(Math.min(365, Number(e.target.value.replace(/\D/g, '')) || 0))} />
              </div>
              <Pulsante icona={Trash2} onClick={elimina} disabled={off}>Elimina</Pulsante>
            </div>
          </Blocco>
        </div>
      )}
    </div>
  )
}
