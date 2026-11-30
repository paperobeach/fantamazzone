import { Fragment, useState, useEffect, useCallback } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { adminSegnalazioni } from '../api/client'
import { PageHeader, Spinner } from '../components/ui'
import {
  useCredenzialiAdmin, CardCredenziali, Avviso, Pulsante,
} from '../components/ApiFootballUi'
import {
  RefreshCw, XCircle, CheckCircle2, ChevronLeft, ChevronRight, Trash2, Save, X, Paperclip, ExternalLink,
} from 'lucide-react'

// ============================================================
// "Segnalazioni" — gestione dei problemi segnalati dagli utenti con il
// pulsante "Segnala un problema" (NEW_SEGNALAZIONI). Solo amministratori
// (credenziali verificate lato server).
//
// Elenco filtrabile per stato e categoria; il dettaglio mostra screenshot e
// allegati, descrizione, utente, pagina (apribile), dati tecnici (ambiente,
// ultimi errori JS, ultime chiamate API) e permette di cambiare stato e
// aggiungere note. Il link nelle email di notifica apre direttamente il
// dettaglio (?id=...).
// ============================================================

const STATI = {
  NUOVA:     { l: 'Nuova',     cls: 'bg-red-500/10 text-red-300' },
  IN_CARICO: { l: 'In carico', cls: 'bg-gold-500/10 text-gold-300' },
  RISOLTA:   { l: 'Risolta',   cls: 'bg-green-500/10 text-green-300' },
  RIFIUTATA: { l: 'Rifiutata', cls: 'bg-white/5 text-slate-400' },
}

/** "2026-11-28 14:05:03" (UTC) → ora locale del browser */
function fmtLocale(s) {
  if (!s) return '—'
  const d = new Date(String(s).replace(' ', 'T') + 'Z')
  return isNaN(d) ? s : d.toLocaleString('it-IT', { dateStyle: 'short', timeStyle: 'short' })
}

const kb = n => (n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)

function BadgeStato({ stato }) {
  const s = STATI[stato] ?? { l: stato, cls: 'bg-white/5 text-slate-400' }
  return <span className={`text-xs px-2 py-0.5 rounded-full ${s.cls}`}>{s.l}</span>
}

function Immagine({ cred, idAllegato, nome, tipo }) {
  const [src, setSrc]   = useState(null)
  const [err, setErr]   = useState(null)

  useEffect(() => {
    let vivo = true
    adminSegnalazioni(cred.stagioneRif, { ...cred.auth, azione: 'allegato', id_allegato: idAllegato })
      .then(r => { if (vivo) setSrc(r.data_uri) })
      .catch(e => { if (vivo) setErr(e.message) })
    return () => { vivo = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [idAllegato])

  const apri = () => {
    const w = window.open()
    if (w) { w.document.write(`<img src="${src}" style="max-width:100%">`); w.document.title = nome || 'Allegato' }
  }

  return (
    <figure className="w-full sm:w-64">
      <div className="rounded-lg border border-white/10 bg-pitch-950 overflow-hidden min-h-[80px] flex items-center justify-center">
        {src ? (
          <button type="button" onClick={apri} className="block w-full" title="Apri a dimensione intera">
            <img src={src} alt={nome || 'Allegato'} className="w-full object-contain max-h-72" />
          </button>
        ) : err ? (
          <p className="text-xs text-slate-500 p-3">{err}</p>
        ) : <Spinner size="sm" />}
      </div>
      <figcaption className="text-xs text-slate-600 mt-1">{tipo === 'SCREENSHOT' ? 'Screenshot' : (nome || 'Allegato')}</figcaption>
    </figure>
  )
}

function Dettaglio({ cred, dati, onChiudi, onAggiornata, onEliminata }) {
  const { segnalazione: s, allegati } = dati
  const c = s.contesto
  const [stato, setStato] = useState(s.stato)
  const [note, setNote]   = useState(s.note_gestore ?? '')
  const [salvando, setSalvando] = useState(false)
  const [msg, setMsg]     = useState(null)
  const [errore, setErrore] = useState(null)

  const chiama = (azione, extra) =>
    adminSegnalazioni(cred.stagioneRif, { ...cred.auth, azione, id: s.id, ...extra })

  const salva = async () => {
    setErrore(null); setMsg(null); setSalvando(true)
    try {
      await chiama('aggiorna', { stato, note_gestore: note })
      setMsg('Salvato.')
      onAggiornata()
    } catch (e) { setErrore(e.message) } finally { setSalvando(false) }
  }

  const elimina = async () => {
    if (!window.confirm(`Eliminare definitivamente la segnalazione #${s.id} e i suoi allegati?`)) return
    setErrore(null); setSalvando(true)
    try {
      await chiama('elimina')
      onEliminata()
    } catch (e) { setErrore(e.message); setSalvando(false) }
  }

  const routeApribile = (c?.route_completa || s.pagina || '').startsWith('/') ? (c?.route_completa || s.pagina) : null

  return (
    <div className="card p-5 mb-6 space-y-5">
      <div className="flex flex-wrap items-center gap-3">
        <h3 className="text-lg font-semibold text-white">Segnalazione #{s.id}</h3>
        <BadgeStato stato={s.stato} />
        <span className="text-xs px-2 py-0.5 rounded-full bg-white/5 text-slate-300">{s.categoria_label}</span>
        <button onClick={onChiudi} aria-label="Chiudi dettaglio"
          className="ml-auto p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/[0.06]">
          <X className="w-5 h-5" />
        </button>
      </div>

      <dl className="grid grid-cols-[auto,1fr] gap-x-4 gap-y-1 text-sm">
        <dt className="text-slate-500">Utente</dt><dd className="text-slate-200">{s.utente} · {s.squadra}</dd>
        <dt className="text-slate-500">Data</dt><dd className="text-slate-200">{fmtLocale(s.data_ora)}</dd>
        <dt className="text-slate-500">Pagina</dt>
        <dd className="text-slate-200 break-all">
          {routeApribile
            ? <Link to={routeApribile} className="text-grass-400 hover:underline inline-flex items-center gap-1">{routeApribile}<ExternalLink className="w-3 h-3" /></Link>
            : (s.pagina || '—')}
        </dd>
        {c?.versione && <><dt className="text-slate-500">Versione app</dt><dd className="text-slate-200">{c.versione}</dd></>}
        <dt className="text-slate-500">Email al gestore</dt><dd className="text-slate-200">{s.email_esito || '—'}</dd>
      </dl>

      <div>
        <p className="text-xs font-mono tracking-widest uppercase text-slate-600 mb-1.5">Descrizione</p>
        <p className="text-sm text-slate-200 whitespace-pre-wrap break-words">{s.descrizione}</p>
      </div>

      {allegati.length > 0 ? (
        <div>
          <p className="text-xs font-mono tracking-widest uppercase text-slate-600 mb-2">Immagini ({allegati.length})</p>
          <div className="flex flex-wrap gap-4">
            {allegati.map(a => (
              <Immagine key={a.id} cred={cred} idAllegato={a.id} nome={a.nome_originale} tipo={a.tipo} />
            ))}
          </div>
        </div>
      ) : (
        <p className="text-xs text-slate-600">Nessuna immagine allegata (o già eliminata dopo 90 giorni).</p>
      )}

      {c ? (
        <details className="rounded-lg border border-white/10 p-3" open>
          <summary className="cursor-pointer text-sm font-medium text-slate-200">Dati tecnici</summary>
          <div className="mt-3 space-y-4 text-xs">
            {c.ambiente && (
              <dl className="grid grid-cols-[auto,1fr] gap-x-4 gap-y-1">
                {Object.entries(c.ambiente).map(([k, v]) => (
                  <Fragment key={k}>
                    <dt className="text-slate-500">{k.replace(/_/g, ' ')}</dt>
                    <dd className="text-slate-300 break-words">{String(v)}</dd>
                  </Fragment>
                ))}
              </dl>
            )}

            <div>
              <p className="text-slate-500 mb-1">Ultimi errori JavaScript ({c.errori_js?.length ?? 0})</p>
              {c.errori_js?.length ? (
                <ul className="space-y-2">
                  {c.errori_js.map((e, i) => (
                    <li key={i} className="rounded bg-red-500/5 border border-red-500/10 p-2">
                      <p className="text-red-200 break-words">
                        <span className="text-slate-500">{fmtLocale(String(e.ora).replace('T', ' ').replace(/\.\d+Z$/, ''))} · {e.tipo} · </span>
                        {e.messaggio}
                      </p>
                      {e.origine && <p className="text-slate-600 break-all">{e.origine}</p>}
                      {e.stack && <pre className="mt-1 text-slate-600 whitespace-pre-wrap break-all max-h-32 overflow-auto">{e.stack}</pre>}
                    </li>
                  ))}
                </ul>
              ) : <p className="text-slate-600">Nessuno.</p>}
            </div>

            <div>
              <p className="text-slate-500 mb-1">Ultime chiamate API ({c.chiamate_api?.length ?? 0})</p>
              {c.chiamate_api?.length ? (
                <div className="overflow-x-auto">
                  <table className="w-full">
                    <thead>
                      <tr className="text-left text-slate-500">
                        <th className="py-1 pr-3 font-medium">Ora</th>
                        <th className="py-1 pr-3 font-medium">Metodo</th>
                        <th className="py-1 pr-3 font-medium">Endpoint</th>
                        <th className="py-1 pr-3 font-medium text-right">HTTP</th>
                        <th className="py-1 font-medium text-right">Durata</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-white/5">
                      {[...c.chiamate_api].reverse().map((a, i) => {
                        const ko = !(a.stato >= 200 && a.stato < 400)
                        return (
                          <tr key={i} className={ko ? 'text-red-300' : 'text-slate-300'}>
                            <td className="py-1 pr-3 whitespace-nowrap text-slate-500">{String(a.ora).slice(11, 19)}</td>
                            <td className="py-1 pr-3">{a.metodo}</td>
                            <td className="py-1 pr-3 break-all">{a.endpoint}</td>
                            <td className="py-1 pr-3 text-right tabular-nums">{a.stato || a.esito}</td>
                            <td className="py-1 text-right tabular-nums">{a.durata_ms != null ? `${(a.durata_ms / 1000).toFixed(1)} s` : '—'}</td>
                          </tr>
                        )
                      })}
                    </tbody>
                  </table>
                </div>
              ) : <p className="text-slate-600">Nessuna.</p>}
            </div>
          </div>
        </details>
      ) : (
        <p className="text-xs text-slate-600">L'utente non ha incluso i dettagli tecnici.</p>
      )}

      <div className="border-t border-white/5 pt-4 space-y-3">
        <div className="flex flex-wrap items-end gap-3">
          <div>
            <label htmlFor="segn-stato" className="text-xs text-slate-600 mb-1 block">Stato</label>
            <select id="segn-stato" value={stato} onChange={e => setStato(e.target.value)} className="fanta-input">
              {Object.entries(STATI).map(([v, x]) => <option key={v} value={v}>{x.l}</option>)}
            </select>
          </div>
        </div>
        <div>
          <label htmlFor="segn-note" className="text-xs text-slate-600 mb-1 block">Note del gestore (visibili solo agli amministratori)</label>
          <textarea id="segn-note" rows={3} value={note} onChange={e => setNote(e.target.value)} maxLength={4000} className="fanta-input resize-y" />
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <Pulsante primario icona={Save} onClick={salva} caricando={salvando}>Salva</Pulsante>
          <Pulsante icona={Trash2} onClick={elimina} disabled={salvando}>Elimina</Pulsante>
          {msg && <span className="text-sm text-green-300">{msg}</span>}
        </div>
        {errore && <Avviso tono="red" icona={XCircle}>{errore}</Avviso>}
      </div>
    </div>
  )
}

export default function Segnalazioni() {
  const cred = useCredenzialiAdmin()
  const [params, setParams] = useSearchParams()
  const [filtri, setFiltri] = useState({ stato: '', categoria: '', cerca: '' })
  const [elenco, setElenco] = useState(null)
  const [pagina, setPagina] = useState(1)
  const [dettaglio, setDettaglio] = useState(null)
  const [caricando, setCaric] = useState(false)
  const [errore, setErrore] = useState(null)

  const chiama = useCallback((azione, extra = {}) =>
    adminSegnalazioni(cred.stagioneRif, { ...cred.auth, azione, ...extra }), [cred.stagioneRif, cred.auth])

  const apriDettaglio = async (id) => {
    setErrore(null)
    try {
      setDettaglio(await chiama('dettaglio', { id }))
      setParams({ id: String(id) }, { replace: true })
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (e) { setErrore(e.message) }
  }

  const chiudiDettaglio = () => { setDettaglio(null); setParams({}, { replace: true }) }

  const carica = async (nuovaPagina = 1, f = filtri) => {
    setErrore(null); setCaric(true)
    try {
      const r = await chiama('elenco', { ...f, pagina: nuovaPagina, per_pagina: 30 })
      setElenco(r); setPagina(nuovaPagina)
      // Arrivo dal link dell'email: apre subito il dettaglio indicato
      const idUrl = Number(params.get('id'))
      if (idUrl > 0 && !dettaglio) await apriDettaglio(idUrl)
    } catch (e) {
      setErrore(e.message)
    } finally {
      setCaric(false)
    }
  }

  const aggiornaFiltro = (k, v) => {
    const nuovi = { ...filtri, [k]: v }
    setFiltri(nuovi)
    if (elenco) carica(1, nuovi)
  }

  const pagTot = elenco ? Math.max(1, Math.ceil(elenco.totale / elenco.per_pagina)) : 1
  const off = !cred.pronto || caricando

  return (
    <div className="animate-fade-up">
      <PageHeader
        label="Utility"
        title="Segnalazioni"
        subtitle="Problemi segnalati dagli utenti con il pulsante «Segnala un problema»: screenshot, descrizione e dati tecnici per indagare. Ogni nuova segnalazione arriva anche per email agli amministratori."
      />

      <CardCredenziali cred={cred} />

      <div className="card p-6 max-w-2xl mb-6">
        <div className="flex flex-wrap items-end gap-3">
          <Pulsante primario icona={RefreshCw} onClick={() => carica(1)} disabled={off} caricando={caricando}>
            {elenco ? 'Aggiorna' : 'Carica'}
          </Pulsante>
        </div>
        {errore && <div className="mt-4"><Avviso tono="red" icona={XCircle}>{errore}</Avviso></div>}
      </div>

      {dettaglio && (
        <Dettaglio
          key={dettaglio.segnalazione.id}
          cred={cred}
          dati={dettaglio}
          onChiudi={chiudiDettaglio}
          onAggiornata={() => carica(pagina)}
          onEliminata={() => { chiudiDettaglio(); carica(pagina) }}
        />
      )}

      {elenco && (
        <div className="card p-5">
          <div className="flex flex-wrap gap-2 mb-4">
            <button
              onClick={() => aggiornaFiltro('stato', '')}
              className={`text-xs px-3 py-1.5 rounded-full border ${filtri.stato === '' ? 'border-grass-500/50 text-grass-300 bg-grass-500/10' : 'border-white/10 text-slate-400'}`}
            >
              Tutte
            </button>
            {Object.entries(STATI).map(([v, x]) => (
              <button key={v} onClick={() => aggiornaFiltro('stato', v)}
                className={`text-xs px-3 py-1.5 rounded-full border ${filtri.stato === v ? 'border-grass-500/50 text-grass-300 bg-grass-500/10' : 'border-white/10 text-slate-400'}`}>
                {x.l} <span className="tabular-nums text-slate-500">{elenco.per_stato?.[v] ?? 0}</span>
              </button>
            ))}
          </div>

          <div className="flex flex-wrap items-end gap-3 mb-4">
            <div>
              <label htmlFor="segn-cat" className="text-xs text-slate-600 mb-1 block">Categoria</label>
              <select id="segn-cat" value={filtri.categoria} onChange={e => aggiornaFiltro('categoria', e.target.value)} className="fanta-input">
                <option value="">Tutte</option>
                {Object.entries(elenco.categorie ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
              </select>
            </div>
            <div>
              <label htmlFor="segn-cerca" className="text-xs text-slate-600 mb-1 block">Cerca</label>
              <input id="segn-cerca" type="text" value={filtri.cerca} className="fanta-input"
                placeholder="testo, utente, pagina"
                onChange={e => setFiltri({ ...filtri, cerca: e.target.value })}
                onKeyDown={e => { if (e.key === 'Enter') carica(1) }}
                onBlur={() => carica(1)} />
            </div>
          </div>

          {elenco.righe.length === 0 && <p className="text-sm text-slate-500">Nessuna segnalazione con questi filtri.</p>}

          <ul className="divide-y divide-white/5">
            {elenco.righe.map(r => (
              <li key={r.id}>
                <button onClick={() => apriDettaglio(r.id)}
                  className="w-full text-left py-3 px-1 hover:bg-white/[0.03] rounded-lg">
                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <span className="text-slate-500 tabular-nums">#{r.id}</span>
                    <BadgeStato stato={r.stato} />
                    <span className="text-slate-300">{r.categoria_label}</span>
                    <span className="text-xs text-slate-500">{r.utente} · {fmtLocale(r.data_ora)}</span>
                    {r.n_allegati > 0 && (
                      <span className="text-xs text-slate-500 inline-flex items-center gap-1">
                        <Paperclip className="w-3 h-3" />{r.n_allegati}
                      </span>
                    )}
                  </div>
                  <p className="text-sm text-slate-400 mt-1 break-words">{r.anteprima}{r.anteprima?.length >= 140 ? '…' : ''}</p>
                </button>
              </li>
            ))}
          </ul>

          {elenco.totale > elenco.per_pagina && (
            <div className="flex items-center justify-between mt-4 text-sm text-slate-400">
              <Pulsante piccolo icona={ChevronLeft} disabled={pagina <= 1 || caricando} onClick={() => carica(pagina - 1)}>Precedenti</Pulsante>
              <span>Pagina {pagina} di {pagTot} · {elenco.totale} segnalazioni</span>
              <Pulsante piccolo icona={ChevronRight} disabled={pagina >= pagTot || caricando} onClick={() => carica(pagina + 1)}>Successive</Pulsante>
            </div>
          )}
        </div>
      )}

      {elenco && elenco.totale === 0 && !filtri.stato && !filtri.categoria && !filtri.cerca && (
        <div className="mt-4"><Avviso tono="green" icona={CheckCircle2}>Nessuna segnalazione ricevuta finora.</Avviso></div>
      )}
    </div>
  )
}
