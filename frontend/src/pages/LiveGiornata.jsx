import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import { useApp } from '../context/AppContext'
import { useFetch } from '../hooks/useFetch'
import {
  getLiveGiornata, getLiveDettaglio, getLiveGiocatori, getDettaglioPartita,
  simulaGiornata, eliminaSimulazionePartita, salvaEditLive,
} from '../api/client'
import { PageHeader, LoadingState, ErrorState, EmptyState, Spinner, RoleBadge, TabBar } from '../components/ui'
import { MatchDetailPanel, LegendaEventi } from '../components/MatchDetail'
import { CAMPI, ThStat, ThVoto, BadgeStatoDato, nomeUtente, useEditGiocatore } from '../components/LiveEdit'
import { Bandiera } from '../components/Bandiera'
import { MatchResultRow } from '../components/MatchResult'
import { ClassificaCampionatoLive, ClassificaChampionsLive } from '../components/ClassificheLive'
import {
  Radio, Play, Trash2, Clock, Pencil, Save, Undo2, AlertTriangle, CheckCircle2, User, CalendarClock, MinusCircle, Calculator, X,
} from 'lucide-react'

function fmtDataOra(v) {
  if (!v) return null
  const d = new Date(String(v).replace(' ', 'T'))
  return isNaN(d) ? String(v) : d.toLocaleString('it-IT', { dateStyle: 'short', timeStyle: 'medium' })
}

// ── Editor voti ─────────────────────────────────────────────
// Tabella con intestazione di colonna e colonna del giocatore fisse
// (sticky): scorre dentro il proprio contenitore.

// Registro delle modifiche non salvate di tutte le righe dell'editing aperto:
// alimenta il pulsante "Salva tutte" nell'intestazione.
const BatchEditContext = createContext(null)

function RigaEdit({ g, stagione, onChanged }) {
  const { form, set, busy, err, salva, reset, dirty, payload } = useEditGiocatore(g, stagione, onChanged)
  const batch = useContext(BatchEditContext)

  // Segnala (o ritira) la modifica pendente di questo giocatore
  useEffect(() => {
    if (!batch || !g.modificabile) return
    batch.report(g.id_giocatore, dirty ? { nome: g.giocatore, payload } : null)
    return () => batch.report(g.id_giocatore, null)
  }, [dirty, form]) // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <tr className={`border-b border-white/[0.03] ${dirty ? 'bg-amber-400/[0.06]' : ''}`}>
      <td className="sticky left-0 z-10 bg-pitch-900 px-2 py-2 text-slate-300 text-xs min-w-[150px] max-w-[190px] border-r border-white/5">
        <div className={g.modificabile ? '' : 'opacity-60'}>
          <div className="font-medium flex items-center gap-1.5">
            <RoleBadge ruolo={g.ruolo} />
            <Bandiera id={g.id_giocatore} />
            <span className="truncate">{g.giocatore} {!g.titolare && <span className="text-slate-600">(panchina)</span>}</span>
          </div>
          <div className="flex items-center gap-2 mt-0.5">
            <BadgeStatoDato stato={g.stato_dato} />
            {g.squadra_serie_a && <span className="text-[10px] text-slate-600">{g.squadra_serie_a}</span>}
          </div>
        </div>
        {err && <div className="text-[10px] text-red-400 mt-1">{err}</div>}
      </td>
      {g.modificabile ? (
        <>
          <td className="px-1 py-2">
            <input type="number" step="0.5" min="0" max="10" value={form.voto}
              onChange={e => set('voto', e.target.value)}
              className="fanta-input !px-2 !py-1 !w-16 text-center" aria-label="Voto" />
          </td>
          {CAMPI.map(c => (
            <td key={c.k} className="px-1 py-2">
              <input type="number" min="0" max="20" value={form[c.k]}
                onChange={e => set(c.k, e.target.value)} title={c.titolo} aria-label={c.titolo}
                className="fanta-input !px-1 !py-1 !w-12 text-center" />
            </td>
          ))}
          <td className="px-2 py-2 whitespace-nowrap">
            <button onClick={salva} disabled={busy}
              className={`btn-ghost !px-2 !py-1 text-green-400 ${dirty ? 'ring-1 ring-amber-400/60' : ''}`}
              title={dirty ? 'Modificato: salva e ricalcola' : 'Salva e ricalcola'}>
              {busy ? <Spinner size="sm" /> : <Save className="w-4 h-4" />}
            </button>
            {g.stato_dato === 'manuale' && (
              <button onClick={reset} disabled={busy} className="btn-ghost !px-2 !py-1" title="Ripristina il dato automatico (statistiche API oppure 6 provvisorio)">
                <Undo2 className="w-4 h-4" />
              </button>
            )}
          </td>
        </>
      ) : (
        <td colSpan={CAMPI.length + 2} className="px-2 py-2 text-[11px] text-slate-600 italic">{g.motivo_blocco}</td>
      )}
    </tr>
  )
}

function EditorSquadra({ stagione, squadra, onChanged, competizione = 'CAMP', refreshKey = 0 }) {
  const { data, loading, error, refetch } = useFetch(
    () => getLiveGiocatori(Number(stagione), squadra.id, competizione), [stagione, squadra.id, competizione, refreshKey])

  if (loading && !data) return <div className="py-6 text-center"><Spinner /></div>
  if (error) return <p className="px-3 py-4 text-xs text-red-400">{error}</p>
  const giocatori = data?.giocatori ?? []
  if (!giocatori.length) return <p className="px-3 py-4 text-xs text-slate-600">Nessuna formazione inserita per questa squadra.</p>

  return (
    <div className="flex-1 min-h-0 overflow-auto">
      <table className="w-full text-xs min-w-[640px] border-separate border-spacing-0">
        <thead>
          <tr className="text-slate-500">
            <th scope="col" className="sticky top-0 left-0 z-30 bg-pitch-900 px-2 py-2 text-left font-mono font-normal uppercase tracking-widest text-[10px] border-r border-white/5">
              Giocatore
            </th>
            <ThVoto />
            {CAMPI.map(c => <ThStat key={c.k} c={c} />)}
            <th scope="col" className="sticky top-0 z-20 bg-pitch-900" />
          </tr>
        </thead>
        <tbody>
          {giocatori.map(g => (
            <RigaEdit key={`${g.id_giocatore}-${g.stato_dato}-${g.voto}`} g={g} stagione={stagione}
              onChanged={() => { refetch(); onChanged() }} />
          ))}
        </tbody>
      </table>
    </div>
  )
}

// Il pannello occupa tutto lo spazio del dettaglio partita su cui è sovrapposto.
// Le tabelle delle due squadre restano montate (una nascosta) così le modifiche non
// salvate non si perdono cambiando squadra; "Salva tutte" le salva in un colpo solo.
function EditorPartita({ stagione, partita, onChanged, onClose, competizione = 'CAMP' }) {
  const [lato, setLato] = useState('casa')
  const [pendenti, setPendenti] = useState({})   // { id_giocatore: { nome, payload } }
  const [salvando, setSalvando] = useState(false)
  const [refreshKey, setRefreshKey] = useState(0)
  const [esito, setEsito] = useState(null)       // { tipo: 'ok' | 'err', testo }

  const report = useCallback((id, voce) => {
    setPendenti(p => {
      if (!voce) {
        if (!(id in p)) return p
        const { [id]: _, ...resto } = p
        return resto
      }
      return { ...p, [id]: voce }
    })
  }, [])

  const nPendenti = Object.keys(pendenti).length

  const salvaTutte = async () => {
    const voci = Object.values(pendenti)
    if (!voci.length) return
    setSalvando(true); setEsito(null)
    const errori = []
    let ok = 0
    for (const v of voci) {   // in sequenza: ogni salvataggio ricalcola la partita
      try {
        await salvaEditLive(Number(stagione), v.payload)
        ok++
      } catch (e) {
        errori.push(`${v.nome}: ${e.message}`)
      }
    }
    setSalvando(false)
    if (ok > 0) { setRefreshKey(k => k + 1); onChanged() }   // un solo aggiornamento finale
    setEsito(errori.length
      ? { tipo: 'err', testo: `Salvati ${ok} su ${voci.length}. Errori — ${errori.join(' · ')}` }
      : { tipo: 'ok', testo: `${ok} ${ok === 1 ? 'modifica salvata' : 'modifiche salvate'}, partita ricalcolata` })
  }

  const chiudi = () => {
    if (nPendenti > 0 && !window.confirm(`Ci sono ${nPendenti} modifiche non salvate. Chiudere comunque?`)) return
    onClose()
  }

  return (
    <BatchEditContext.Provider value={{ report }}>
      <div className="flex flex-col flex-1 min-h-0 bg-violet-400/[0.03]">
        <div className="px-3 py-2 flex items-center gap-2 flex-wrap border-b border-white/5">
          <Pencil className="w-3.5 h-3.5 text-violet-400" />
          <span className="text-xs text-slate-400">Editing voti (solo giocatori la cui partita di Serie A non è ancora stata giocata):</span>
          {['casa', 'ospite'].map(l => (
            <button key={l} onClick={() => setLato(l)}
              className={`px-2.5 py-1 rounded-md text-xs ${lato === l ? 'bg-violet-500/20 text-violet-300' : 'text-slate-500 hover:text-slate-300'}`}>
              {partita[l].nome}
            </button>
          ))}
          <div className="ml-auto flex items-center gap-2">
            <button onClick={salvaTutte} disabled={salvando || nPendenti === 0}
              className="btn-primary text-xs !py-1 !px-3 disabled:opacity-40"
              title={nPendenti ? 'Salva tutte le modifiche e ricalcola la partita' : 'Nessuna modifica da salvare'}>
              {salvando ? <Spinner size="sm" /> : <Save className="w-3.5 h-3.5" />}
              Salva tutte{nPendenti > 0 && ` (${nPendenti})`}
            </button>
            <button onClick={chiudi} className="btn-ghost !px-2 !py-1 text-xs" title="Chiudi l'editing e torna al dettaglio">
              <X className="w-4 h-4" /> Chiudi
            </button>
          </div>
        </div>
        {esito && (
          <p className={`px-3 py-1.5 text-xs border-b border-white/5 ${esito.tipo === 'ok' ? 'text-green-400' : 'text-red-400'}`}>{esito.testo}</p>
        )}
        {['casa', 'ospite'].map(l => (
          <div key={`${competizione}-${partita[l].id}`}
               className={lato === l ? 'flex flex-col flex-1 min-h-0' : 'hidden'}>
            <EditorSquadra stagione={stagione} squadra={partita[l]} onChanged={onChanged}
              competizione={competizione} refreshKey={refreshKey} />
          </div>
        ))}
      </div>
    </BatchEditContext.Provider>
  )
}

// ── Riga partita ────────────────────────────────────────────
function MatchRow({ partita, giornata, stagione, versione, onChanged, competizione = 'CAMP' }) {
  const { utente } = useApp()
  const { casa, ospite, fonte, risultato, simulazione, provvisori = 0, manuali = 0, formazione_distinta } = partita
  const [open, setOpen]     = useState(false)
  const [editing, setEdit]  = useState(false)
  const [busy, setBusy]    = useState(false)
  const [msg, setMsg]      = useState(null)   // { tipo: 'ok' | 'err', testo }
  const isReale = fonte === 'reale'
  const isSim   = fonte === 'simulazione'

  // Rappresentazione unica: il backend sceglie NEW_RISULTATI se presente, altrimenti la simulazione
  const { data: det, loading, error } = useFetch(
    () => (open && fonte) ? getLiveDettaglio(Number(stagione), casa.id, 'auto', competizione) : Promise.resolve(null),
    [open, fonte, stagione, casa.id, versione, competizione]
  )

  // Senza calcolo né simulazione: si mostra la sola formazione inserita
  const { data: form, loading: loadingForm, error: errorForm } = useFetch(
    () => (open && !fonte)
      ? (competizione === 'ASG' ? Promise.resolve(null) : getDettaglioPartita(Number(stagione), giornata, casa.id, competizione, ospite.id))
      : Promise.resolve(null),
    [open, fonte, stagione, giornata, casa.id, ospite.id, competizione]
  )
  const formMatch = form?.[0] ?? null

  // Azioni sulla SINGOLA partita: simula/salva e cancella
  const esegui = async (fn, okMsg) => {
    setBusy(true); setMsg(null)
    try {
      const res = await fn()
      setMsg({ tipo: 'ok', testo: okMsg(res) })
      onChanged()
    } catch (e) {
      setMsg({ tipo: 'err', testo: e.message })
    } finally {
      setBusy(false)
    }
  }
  const simulaQui = () => esegui(
    () => simulaGiornata(Number(stagione), casa.id, nomeUtente(utente), competizione),
    (r) => r.partite_elaborate > 0 ? 'Partita simulata e salvata' : (r.partite_saltate?.[0] ?? 'Nessuna partita elaborata'))
  const eliminaQui = () => {
    if (!window.confirm(`Cancellare la simulazione di ${casa.nome} - ${ospite.nome}?\nVerranno rimossi anche i voti inseriti manualmente per questa partita.`)) return
    esegui(() => eliminaSimulazionePartita(Number(stagione), casa.id, competizione),
      (r) => `Simulazione cancellata${r.edit_rimossi ? ` (${r.edit_rimossi} voti manuali rimossi)` : ''}`)
  }

  return (
    <div className="border-b border-white/[0.03] last:border-0">
      <MatchResultRow
        casa={casa}
        ospite={ospite}
        risultato={risultato}
        expandable
        open={open}
        onToggle={() => setOpen(o => !o)}
        centroExtra={(isReale || isSim) && (
          <span
            title={isReale ? 'Risultato calcolato (non definitivo)' : 'Risultato simulato con i voti disponibili'}
            className={`flex items-center justify-end gap-1 w-4 sm:w-10 text-[9px] font-mono uppercase tracking-wider ${isReale ? 'text-grass-400' : 'text-sky-400'}`}>
            {isReale
              ? <><Calculator className="w-3 h-3" aria-hidden="true" /><span className="hidden sm:inline">Calc.</span></>
              : <><Play className="w-3 h-3" aria-hidden="true" /><span className="hidden sm:inline">Sim.</span></>}
          </span>
        )}
      />

      {/* Voti provvisori / manuali della simulazione */}
      {isSim && (provvisori > 0 || manuali > 0) && (
        <p className="px-4 pb-2 -mt-1 flex items-center justify-center gap-3 text-[10px] font-mono">
          {provvisori > 0 && (
            <span className="flex items-center gap-1 text-sky-400" title={`${provvisori} giocatori con 6 provvisorio`}>
              <Clock className="w-3 h-3" aria-hidden="true" />{provvisori} provvisori
            </span>
          )}
          {manuali > 0 && (
            <span className="flex items-center gap-1 text-violet-400" title={`${manuali} voti inseriti manualmente`}>
              <Pencil className="w-3 h-3" aria-hidden="true" />{manuali} manuali
            </span>
          )}
        </p>
      )}

      {/* Data/ora e utente dell'ultima simulazione: solo se si sta mostrando la simulazione */}
      {isSim && simulazione && (
        <p className="px-4 pb-2 -mt-1 flex items-center justify-center gap-x-3 gap-y-0.5 flex-wrap text-[10px] font-mono text-slate-500"
           title="Ultima simulazione di questa partita">
          <span className="flex items-center gap-1 text-sky-400">
            <CalendarClock className="w-3 h-3" aria-hidden="true" />{fmtDataOra(simulazione.calcolato_il) ?? '—'}
          </span>
          <span className="flex items-center gap-1 text-slate-400">
            <User className="w-3 h-3" aria-hidden="true" />{simulazione.simulato_da || 'utente non registrato'}
          </span>
        </p>
      )}

      {open && (
        <>
          <div className="px-4 py-2 flex items-center gap-2 flex-wrap border-t border-white/5">
            <span className={`flex items-center gap-1.5 text-xs font-semibold ${isReale ? 'text-grass-400' : 'text-sky-400'}`}>
              {isReale ? <Calculator className="w-3.5 h-3.5" /> : <Play className="w-3.5 h-3.5" />}
              {isReale ? 'Risultato calcolato' : isSim ? 'Risultato simulato' : 'Nessun risultato'}
            </span>
            {/* Con dati calcolati la simulazione non viene mostrata: simula/modifica solo se serve */}
            <div className="ml-auto flex items-center gap-2 flex-wrap">
              {!isReale && (
                <button onClick={simulaQui} disabled={busy}
                  className="px-3 py-1 rounded-md text-xs flex items-center gap-1.5 bg-sky-500/15 text-sky-300 hover:bg-sky-500/25 disabled:opacity-40">
                  {busy ? <Spinner size="sm" /> : <Play className="w-3 h-3" />} Simula partita
                </button>
              )}
              <button onClick={eliminaQui} disabled={busy || !simulazione}
                className="px-3 py-1 rounded-md text-xs flex items-center gap-1.5 bg-pitch-800 text-slate-400 hover:text-red-400 disabled:opacity-30">
                <Trash2 className="w-3 h-3" /> Cancella simulazione
              </button>
              {!isReale && (
                <button onClick={() => setEdit(e => !e)}
                  className={`px-3 py-1 rounded-md text-xs flex items-center gap-1.5 ${
                    editing ? 'bg-violet-500/20 text-violet-300' : 'bg-pitch-800 text-slate-400 hover:text-slate-200'}`}>
                  <Pencil className="w-3 h-3" /> Modifica voti
                </button>
              )}
            </div>
          </div>
          {isReale && simulazione && (
            <p className="px-4 pb-2 text-[11px] text-slate-600">
              Esistono dati calcolati per questa partita: la simulazione salvata non viene mostrata.
            </p>
          )}
          {msg && (
            <p className={`px-4 pb-2 text-xs ${msg.tipo === 'ok' ? 'text-green-400' : 'text-red-400'}`}>{msg.testo}</p>
          )}
          {competizione === 'CHAMP' && (formazione_distinta?.casa || formazione_distinta?.ospite) && (
            <p className="px-4 pb-2 text-[11px] text-slate-500">
              Formazione Champions distinta:{' '}
              {[formazione_distinta.casa && casa.nome, formazione_distinta.ospite && ospite.nome].filter(Boolean).join(', ')}
              {' '}(le altre squadre schierano la formazione di campionato).
            </p>
          )}
          {/* Con l'editing attivo il pannello si sovrappone al dettaglio partita */}
          <div className={`relative ${editing && !isReale ? 'h-[75vh] max-h-[46rem] overflow-hidden' : ''}`}>
            {fonte
              ? <MatchDetailPanel casa={det?.casa} ospite={det?.ospite} extra={det?.extra} loading={loading} error={error} />
              : <>
                  <MatchDetailPanel casa={formMatch?.casa} ospite={formMatch?.ospite} loading={loadingForm} error={errorForm} />
                  <p className="px-4 py-2 text-center text-[11px] text-slate-600 border-t border-white/5">
                    {competizione === 'ASG'
                      ? 'Nessun calcolo disponibile: usare "Simula partita" o "Simula giornata" (servono le formazioni Est e Ovest).'
                      : 'Nessun calcolo disponibile: usare "Simula partita" o "Simula giornata".'}
                  </p>
                </>}
            {!isReale && editing && (
              <div className="absolute inset-0 z-40 flex flex-col bg-pitch-900 border-t border-violet-500/30 shadow-[0_0_24px_rgba(0,0,0,0.5)]">
                <EditorPartita stagione={stagione} partita={partita} onChanged={onChanged}
                  onClose={() => setEdit(false)} competizione={competizione} />
                {/* La legenda del dettaglio resta visibile anche con l'editing aperto */}
                <div className="flex-shrink-0 bg-pitch-900">
                  <LegendaEventi />
                </div>
              </div>
            )}
          </div>
        </>
      )}
    </div>
  )
}

// ── Pagina ──────────────────────────────────────────────────
export default function LiveGiornata() {
  const { stagione, utente } = useApp()
  const [versione, setVersione] = useState(0)
  const [simulando, setSimulando] = useState(false)
  const [esito, setEsito] = useState(null)
  const [errSim, setErrSim] = useState(null)
  const [vista, setVista] = useState('partite')   // partite | classifica | champions

  const { data, loading, error, refetch } = useFetch(
    stagione ? () => getLiveGiornata(Number(stagione)) : null, [stagione])

  const aggiorna = () => { setVersione(v => v + 1); refetch() }

  const simula = async () => {
    setSimulando(true); setErrSim(null); setEsito(null)
    try {
      setEsito(await simulaGiornata(Number(stagione), null, nomeUtente(utente)))
      aggiorna()
    } catch (e) {
      setErrSim(e.message)
    } finally {
      setSimulando(false)
    }
  }

  if (loading && !data) return <LoadingState label="Caricamento giornata in corso..." />
  if (error) return <ErrorState message={error} onRetry={refetch} />
  if (!data) return null

  const { stato, partite, champions, classifiche, all_star_game: allStar } = data

  if (!stato.in_corso) {
    return (
      <div className="animate-fade-up">
        <PageHeader label="Campionato" title="LIVE Giornata in corso" />
        <EmptyState label={stato.motivo ?? 'Nessuna giornata in corso'} />
      </div>
    )
  }

  const calcolatoIl = fmtDataOra(data.simulazione_calcolata_il)

  return (
    <div className="animate-fade-up">
      <PageHeader label="Campionato" title="LIVE Giornata in corso"
        subtitle={`Giornata ${stato.giornata} — risultati non ancora definitivi`}>
        {/* La simulazione è libera: disponibile a qualsiasi utente */}
        <button onClick={simula} disabled={simulando} className="btn-primary">
          {simulando ? <Spinner size="sm" /> : <Play className="w-4 h-4" />} Simula giornata
        </button>
      </PageHeader>

      {errSim && (
        <div className="card p-3 mb-4 border-red-500/30 text-xs text-red-400 flex items-start gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0" /> {errSim}
        </div>
      )}
      {esito && (
        <div className="card p-3 mb-4 text-xs text-slate-400">
          <p className="flex items-center gap-2 text-green-400">
            <CheckCircle2 className="w-4 h-4" /> Simulazione completata: {esito.partite_elaborate} partite di campionato
            {esito.champions_elaborate > 0 && ` e ${esito.champions_elaborate} di Champions`}
            {esito.asg_elaborate > 0 && `${esito.champions_elaborate > 0 ? ' e' : ','} l'All Star Game`}
            {esito.fantacalcio > 0 && `, ${esito.fantacalcio} voti Fantacalcio`}
            {esito.provvisori > 0 && `, ${esito.provvisori} voti provvisori`}
            {esito.manuali > 0 && `, ${esito.manuali} manuali`}.
          </p>
          {esito.partite_saltate?.length > 0 && (
            <ul className="mt-2 text-amber-400 list-disc pl-5">
              {esito.partite_saltate.map((m, i) => <li key={i}>{m}</li>)}
            </ul>
          )}
        </div>
      )}

      {/* Partite · classifiche aggiornate live. Le partite restano montate (nascoste) per
          non perdere righe espanse o editing in corso quando si cambia scheda. */}
      <div className="mb-4 overflow-x-auto">
        <TabBar
          tabs={[
            { value: 'partite', label: 'Partite' },
            { value: 'classifica', label: 'Classifica LIVE' },
            ...(classifiche?.champions ? [{ value: 'champions', label: 'Champions LIVE' }] : []),
          ]}
          active={vista}
          onChange={setVista}
        />
      </div>

      {vista !== 'partite' && classifiche?.errore && (
        <div className="card p-3 mb-4 border-amber-500/30 text-xs text-amber-400 flex items-start gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0" /> {classifiche.errore}
        </div>
      )}

      {vista === 'classifica' && (
        <ClassificaCampionatoLive dati={classifiche?.campionato} giornata={stato.giornata} />
      )}
      {vista === 'champions' && (
        <ClassificaChampionsLive dati={classifiche?.champions} giornata={stato.giornata} />
      )}

      <div className={vista === 'partite' ? '' : 'hidden'}>
      {/* Legenda */}
      <div className="flex flex-wrap items-center gap-x-5 gap-y-1 mb-4 text-[11px] text-slate-500">
        <span className="flex items-center gap-1.5"><Calculator className="w-3.5 h-3.5 text-grass-400" /> Calc. = risultato già calcolato (se presente)</span>
        <span className="flex items-center gap-1.5"><Play className="w-3.5 h-3.5 text-sky-400" /> Sim. = simulazione, mostrata solo se manca il calcolato</span>
        <span className="flex items-center gap-1.5"><Clock className="w-3.5 h-3.5 text-sky-400" /> 6 provvisorio: partita di Serie A da giocare</span>
        <span className="flex items-center gap-1.5"><Pencil className="w-3.5 h-3.5 text-violet-400" /> voto inserito manualmente</span>
        <span className="flex items-center gap-1.5"><Radio className="w-3.5 h-3.5 text-grass-400" /> voto reale (Serie A)</span>
        <span className="flex items-center gap-1.5"><MinusCircle className="w-3.5 h-3.5 text-slate-500" /> senza voto / sostituito</span>
      </div>
      {calcolatoIl && <p className="text-[11px] font-mono text-slate-600 mb-3">Ultima simulazione (qualsiasi partita): {calcolatoIl}</p>}

      <div className="card overflow-hidden">
        <div className="px-4 py-3 border-b border-white/5">
          <h2 className="text-sm font-semibold text-slate-300">Giornata {stato.giornata}</h2>
        </div>
        {partite.length === 0
          ? <EmptyState label="Nessuna partita a calendario" />
          : partite.map(p => (
              <MatchRow key={p.casa.id} partita={p} giornata={stato.giornata} stagione={stagione}
                versione={versione} onChanged={aggiorna} />
            ))}
      </div>

      {/* Turno di Champions della giornata: stesse funzioni del campionato */}
      {champions?.partite?.length > 0 && (
        <div className="card overflow-hidden mt-6">
          <div className="px-4 py-3 border-b border-white/5">
            <h2 className="text-sm font-semibold text-slate-300">Champions — Giornata {stato.giornata}</h2>
            {champions.turno && <p className="text-[11px] text-slate-500 mt-0.5">{champions.turno}</p>}
          </div>
          {[...new Set(champions.partite.map(p => p.girone))].map(girone => (
            <div key={girone || '_'}>
              {girone && (
                <div className="px-4 py-1.5 bg-white/[0.02] text-[10px] font-mono uppercase tracking-widest text-slate-500">
                  {champions.partite.find(p => p.girone === girone)?.girone_label || `Girone ${girone}`}
                </div>
              )}
              {champions.partite.filter(p => p.girone === girone).map(p => (
                <MatchRow key={`champ-${p.casa.id}`} partita={p} giornata={stato.giornata} stagione={stagione}
                  versione={versione} onChanged={aggiorna} competizione="CHAMP" />
              ))}
            </div>
          ))}
          {champions.riposa?.length > 0 && (
            <p className="px-4 py-2 border-t border-white/5 text-[11px] text-slate-600">
              Riposa: {champions.riposa.map(r => `${r.nome}${r.girone ? ` (girone ${r.girone})` : ''}`).join(', ')}
            </p>
          )}
        </div>
      )}

      {/* All Star Game: Est contro Ovest, stesse funzioni delle altre partite */}
      {allStar?.partita && (
        <div className="card overflow-hidden mt-6">
          <div className="px-4 py-3 border-b border-white/5">
            <h2 className="text-sm font-semibold text-slate-300">All Star Game — Giornata {stato.giornata}</h2>
            <p className="text-[11px] text-slate-500 mt-0.5">
              Est contro Ovest · in caso di parità supplementari e rigori
              {' · '}Est: {allStar.formazioni?.est?.inviata ? 'formazione inviata' : allStar.formazioni?.est?.completa ? 'bozza' : 'formazione assente'}
              {' · '}Ovest: {allStar.formazioni?.ovest?.inviata ? 'formazione inviata' : allStar.formazioni?.ovest?.completa ? 'bozza' : 'formazione assente'}
            </p>
          </div>
          <MatchRow partita={allStar.partita} giornata={stato.giornata} stagione={stagione}
            versione={versione} onChanged={aggiorna} competizione="ASG" />
        </div>
      )}
      </div>
    </div>
  )
}
