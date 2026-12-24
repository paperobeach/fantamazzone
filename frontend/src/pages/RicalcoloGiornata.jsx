import { useState, useEffect } from 'react'
import { useApp } from '../context/AppContext'
import { useFetch } from '../hooks/useFetch'
import {
  getVotiSerieAInfo, adminAnteprimaRicalcoloGiornata, adminRicalcolaGiornataChiusa,
} from '../api/client'
import { PageHeader, Spinner, ErrorState, Select } from '../components/ui'
import {
  Calculator, Eye, Info, AlertTriangle, CheckCircle2, XCircle, Lock,
} from 'lucide-react'

// Stile per livello di impatto (vedi backend/lib/ImpattiRicalcolo.php)
const LIVELLI = {
  critico:    { label: 'Critico',    box: 'bg-red-500/5 border-red-500/20 text-red-200',        icon: 'text-red-400' },
  attenzione: { label: 'Attenzione', box: 'bg-gold-500/5 border-gold-500/20 text-gold-100',     icon: 'text-gold-400' },
  info:       { label: 'Info',       box: 'bg-white/[0.02] border-white/10 text-slate-300',     icon: 'text-slate-400' },
  nessuno:    { label: 'Nessun impatto', box: 'bg-green-500/5 border-green-500/20 text-green-200', icon: 'text-green-400' },
}

const fmt = (v) => (v === null || v === undefined ? '–' : Number(v).toLocaleString('it-IT', { maximumFractionDigits: 2 }))

export default function RicalcoloGiornata() {
  const { stagione } = useApp()

  const { data: info, loading, error, refetch } = useFetch(
    stagione ? () => getVotiSerieAInfo(stagione) : null,
    [stagione],
  )

  const chiuse = (info?.giornate ?? []).filter(g => g.chiusa)

  const [giornata, setGiornata] = useState('')
  const [anteprima, setAnteprima] = useState(null)
  const [calcolando, setCalcolando] = useState(false)
  const [applicando, setApplicando] = useState(false)
  const [conferma, setConferma] = useState(false)
  const [errore, setErrore] = useState(null)
  const [risultato, setRisultato] = useState(null)
  const [mostraGiocatori, setMostraGiocatori] = useState(false)

  // Giornata di default: l'ultima chiusa
  useEffect(() => {
    if (chiuse.length && !chiuse.some(g => String(g.giornata) === String(giornata))) {
      setGiornata(String(chiuse[chiuse.length - 1].giornata))
    }
  }, [info?.stagione, chiuse.length])

  const resetEsito = () => {
    setAnteprima(null)
    setRisultato(null)
    setErrore(null)
    setConferma(false)
    setMostraGiocatori(false)
  }

  const cambiaGiornata = (v) => {
    setGiornata(v)
    resetEsito()
  }

  const selezionata = chiuse.find(g => String(g.giornata) === String(giornata))

  const eseguiAnteprima = async () => {
    resetEsito()
    setCalcolando(true)
    try {
      setAnteprima(await adminAnteprimaRicalcoloGiornata(Number(stagione), Number(giornata)))
    } catch (err) {
      setErrore(err.message)
    } finally {
      setCalcolando(false)
    }
  }

  const applica = async () => {
    setErrore(null)
    setApplicando(true)
    try {
      const res = await adminRicalcolaGiornataChiusa(Number(stagione), Number(giornata))
      setRisultato(res)
      setAnteprima(null)
      setConferma(false)
      refetch()
    } catch (err) {
      setErrore(err.message)
    } finally {
      setApplicando(false)
    }
  }

  const conf = anteprima?.confronto
  const partiteCambiate = conf?.partite.partite.filter(p => p.cambiata) ?? []
  const classificaVariata = conf?.classifica.righe.filter(r => r.variata) ?? []
  const impatti = anteprima?.impatti_altre_competizioni ?? []
  const nessunaDifferenza =
    conf && conf.partite.cambiate === 0 && conf.giocatori.riepilogo.modificate === 0 &&
    conf.giocatori.riepilogo.nuove === 0 && conf.giocatori.riepilogo.rimosse === 0

  return (
    <div className="animate-fade-up">
      <PageHeader
        label="Gestione"
        title="Ricalcola giornata chiusa"
        subtitle="Corregge il calcolo di una giornata già chiusa senza riaprirla. Prima di applicare viene mostrata un'anteprima."
      />

      {error ? (
        <ErrorState message={error} onRetry={refetch} />
      ) : loading && !info ? (
        <div className="flex justify-center py-16"><Spinner size="lg" /></div>
      ) : info && (
        <div className="space-y-4 max-w-3xl">
          <div className="card p-6">
            {chiuse.length === 0 ? (
              <div className="rounded-lg px-4 py-3 flex gap-3 bg-gold-500/5 border border-gold-500/20 text-gold-100 text-sm">
                <Lock className="w-4 h-4 text-gold-400 flex-shrink-0 mt-0.5" />
                Nessuna giornata chiusa per la stagione: il ricalcolo correttivo vale solo per le giornate già chiuse.
              </div>
            ) : (
              <>
                <p className="text-xs text-slate-500 mb-4">
                  Il ricalcolo riguarda <strong className="text-slate-300">solo il campionato della giornata selezionata</strong> (voti e risultati) e usa
                  i voti Serie A, le formazioni e le regole di calcolo attuali. Statistiche, classifica generale e Top/Flop 11
                  vengono poi ricostruiti fino all&apos;ultima giornata chiusa ({info.ultima_chiusa}); il flag di chiusura non cambia.
                  Champions League, All Star Game, mercati e altri dati collegati <strong className="text-slate-300">non vengono modificati</strong>:
                  l&apos;anteprima ne mostra i potenziali impatti.
                </p>

                <div className="flex flex-wrap items-end gap-3">
                  <div>
                    <label className="text-xs text-slate-500 block mb-1">Giornata chiusa da ricalcolare</label>
                    <Select
                      value={giornata}
                      onChange={cambiaGiornata}
                      options={chiuse.map(g => ({ value: String(g.giornata), label: `Giornata ${g.giornata}` }))}
                      className="w-48"
                    />
                  </div>
                  <button
                    type="button"
                    onClick={eseguiAnteprima}
                    disabled={calcolando || applicando || !giornata || selezionata?.voti_caricati === 0}
                    className="btn-primary disabled:opacity-40"
                  >
                    {calcolando
                      ? <><Spinner size="sm" /> Calcolo anteprima...</>
                      : <><Eye className="w-4 h-4" /> Anteprima ricalcolo</>}
                  </button>
                </div>

                {selezionata?.voti_caricati === 0 && (
                  <p className="text-xs text-red-300 mt-3">
                    Nessun voto Serie A presente per la giornata {giornata}: impossibile ricalcolare.
                  </p>
                )}
              </>
            )}

            {errore && (
              <div className="rounded-lg px-4 py-3 flex gap-3 bg-red-500/5 border border-red-500/20 text-red-200 text-sm mt-4">
                <AlertTriangle className="w-4 h-4 text-red-400 flex-shrink-0 mt-0.5" /> {errore}
              </div>
            )}
          </div>

          {/* ───────── ANTEPRIMA ───────── */}
          {anteprima && (
            <>
              <div className="card p-6">
                <h3 className="text-sm font-semibold text-slate-300 mb-3">
                  Anteprima giornata {anteprima.giornata} — nessun dato è stato modificato
                </h3>

                {!anteprima.applicabile && (
                  <div className="rounded-lg px-4 py-3 flex gap-3 bg-red-500/5 border border-red-500/20 text-red-200 text-sm mb-3">
                    <XCircle className="w-4 h-4 text-red-400 flex-shrink-0 mt-0.5" />
                    <div>
                      <p className="font-medium mb-1">Ricalcolo non applicabile: alcune partite non sono calcolabili.</p>
                      <ul className="list-disc list-inside space-y-0.5">
                        {anteprima.partite_saltate.map((m, i) => <li key={i}>{m}</li>)}
                      </ul>
                    </div>
                  </div>
                )}

                {nessunaDifferenza && (
                  <div className="rounded-lg px-4 py-3 flex gap-3 bg-green-500/5 border border-green-500/20 text-green-200 text-sm mb-3">
                    <CheckCircle2 className="w-4 h-4 text-green-400 flex-shrink-0 mt-0.5" />
                    Il ricalcolo produrrebbe gli stessi risultati e gli stessi punteggi già salvati per il campionato.
                  </div>
                )}

                <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
                  <Riepilogo label="Partite cambiate" value={`${conf.partite.cambiate}/${conf.partite.partite.length}`} />
                  <Riepilogo label="Esiti cambiati" value={conf.partite.cambiano_esito} />
                  <Riepilogo label="Squadre con modificatori cambiati" value={conf.partite.modificatori_cambiati} />
                  <Riepilogo label="Giocatori modificati" value={conf.giocatori.riepilogo.modificate + conf.giocatori.riepilogo.nuove + conf.giocatori.riepilogo.rimosse} />
                </div>

                {/* Partite */}
                <h4 className="text-xs uppercase tracking-widest text-slate-500 mb-2">Partite del campionato</h4>
                {partiteCambiate.length === 0 ? (
                  <p className="text-xs text-slate-500 mb-4">Nessuna partita cambia.</p>
                ) : (
                  <div className="overflow-x-auto mb-4">
                    <table className="fanta-table min-w-[520px]">
                      <thead>
                        <tr>
                          <th>Partita</th>
                          <th className="text-center">Prima</th>
                          <th className="text-center">Dopo</th>
                        </tr>
                      </thead>
                      <tbody>
                        {partiteCambiate.map((p, i) => (
                          <tr key={i}>
                            <td>
                              {p.casa} - {p.ospite}
                              {p.cambia_esito && <span className="ml-2 text-xs text-red-300">cambia l&apos;esito</span>}
                            </td>
                            <td className="text-center">
                              {p.prima ? `${p.prima.golf_casa}-${p.prima.golf_ospite} (${fmt(p.prima.ft_casa)} - ${fmt(p.prima.ft_ospite)})` : '–'}
                            </td>
                            <td className="text-center font-semibold text-white">
                              {p.dopo.golf_casa}-{p.dopo.golf_ospite} ({fmt(p.dopo.ft_casa)} - {fmt(p.dopo.ft_ospite)})
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}

                {/* Composizione del punteggio delle partite che cambiano */}
                {partiteCambiate.map((p, i) => (
                  <div key={i} className="rounded-lg border border-white/5 bg-white/[0.02] p-3 mb-3">
                    <p className="text-sm text-slate-300 mb-2">
                      {p.casa} - {p.ospite}
                      {p.cambia_modificatori && <span className="ml-2 text-xs text-gold-400">cambiano i modificatori</span>}
                    </p>
                    <div className="grid sm:grid-cols-2 gap-3">
                      {p.dettaglio_punteggio.map(s => <Composizione key={s.squadra} squadra={s} />)}
                    </div>
                  </div>
                ))}

                {/* Classifica */}
                <h4 className="text-xs uppercase tracking-widest text-slate-500 mb-2">
                  Classifica generale (fino alla giornata {conf.classifica.fino_a_giornata})
                </h4>
                {classificaVariata.length === 0 ? (
                  <p className="text-xs text-slate-500 mb-4">Nessuna variazione in classifica.</p>
                ) : (
                  <div className="overflow-x-auto mb-4">
                    <table className="fanta-table min-w-[520px]">
                      <thead>
                        <tr>
                          <th>Squadra</th>
                          <th className="text-center">Pos.</th>
                          <th className="text-center">Punti</th>
                          <th className="text-center">GF</th>
                          <th className="text-center">GS</th>
                        </tr>
                      </thead>
                      <tbody>
                        {classificaVariata.map(r => (
                          <tr key={r.id_squadra}>
                            <td>{r.squadra}</td>
                            <td className="text-center">{r.pos_prima ?? '–'} → <span className="font-semibold text-white">{r.pos_dopo}</span></td>
                            <td className="text-center">{r.punti_prima} → <span className="font-semibold text-white">{r.punti_dopo}</span></td>
                            <td className="text-center">{r.golf_prima} → <span className="font-semibold text-white">{r.golf_dopo}</span></td>
                            <td className="text-center">{r.gols_prima} → <span className="font-semibold text-white">{r.gols_dopo}</span></td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}

                {/* Giocatori */}
                {conf.giocatori.elenco.length > 0 && (
                  <>
                    <button
                      type="button"
                      onClick={() => setMostraGiocatori(v => !v)}
                      className="text-xs text-slate-400 underline underline-offset-2 mb-2"
                    >
                      {mostraGiocatori ? 'Nascondi' : 'Mostra'} il dettaglio dei giocatori ({conf.giocatori.elenco.length}
                      {conf.giocatori.riepilogo.elenco_troncato ? '+' : ''})
                    </button>
                    {mostraGiocatori && (
                      <div className="overflow-x-auto mb-2">
                        <table className="fanta-table min-w-[560px]">
                          <thead>
                            <tr>
                              <th>Squadra</th>
                              <th>Giocatore</th>
                              <th className="text-center">Voto</th>
                              <th className="text-center">Punti</th>
                            </tr>
                          </thead>
                          <tbody>
                            {conf.giocatori.elenco.map((g, i) => (
                              <tr key={i}>
                                <td>{g.squadra}</td>
                                <td>
                                  {g.giocatore}
                                  {g.tipo !== 'modificato' && <span className="ml-2 text-xs text-slate-500">{g.tipo}</span>}
                                </td>
                                <td className="text-center">{fmt(g.voto_prima)} → <span className="text-white">{fmt(g.voto_dopo)}</span></td>
                                <td className="text-center">{fmt(g.totale_prima)} → <span className="font-semibold text-white">{fmt(g.totale_dopo)}</span></td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                        {conf.giocatori.riepilogo.elenco_troncato && (
                          <p className="text-xs text-slate-500 mt-1">Elenco limitato ai primi {conf.giocatori.elenco.length} giocatori.</p>
                        )}
                      </div>
                    )}
                  </>
                )}
              </div>

              {/* Impatti sulle altre competizioni */}
              <div className="card p-6">
                <h3 className="text-sm font-semibold text-slate-300 mb-1">Impatti su competizioni e dati collegati</h3>
                <p className="text-xs text-slate-500 mb-4">
                  {anteprima.nota_altre_competizioni}
                </p>
                <ul className="space-y-2">
                  {impatti.map((imp, i) => {
                    const st = LIVELLI[imp.livello] ?? LIVELLI.info
                    const Icon = imp.livello === 'nessuno' ? CheckCircle2 : imp.livello === 'info' ? Info : AlertTriangle
                    return (
                      <li key={i} className={`rounded-lg px-4 py-3 border text-sm ${st.box}`}>
                        <div className="flex gap-3">
                          <Icon className={`w-4 h-4 flex-shrink-0 mt-0.5 ${st.icon}`} />
                          <div className="min-w-0">
                            <p className="font-medium">
                              {imp.competizione}
                              <span className="ml-2 text-xs uppercase tracking-wider opacity-70">{st.label}</span>
                            </p>
                            <p className="text-xs mt-0.5 opacity-90">{imp.titolo}</p>
                            {imp.dettagli.length > 0 && (
                              <ul className="list-disc list-inside text-xs mt-2 space-y-0.5 opacity-90">
                                {imp.dettagli.map((d, j) => <li key={j}>{d}</li>)}
                              </ul>
                            )}
                          </div>
                        </div>
                      </li>
                    )
                  })}
                </ul>
              </div>

              {/* Conferma e applicazione */}
              {anteprima.applicabile && (
                <div className="card p-6">
                  <label className="flex items-start gap-2 text-xs text-slate-400 mb-4 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={conferma}
                      onChange={e => setConferma(e.target.checked)}
                      className="mt-0.5"
                    />
                    Confermo il ricalcolo del campionato della giornata {anteprima.giornata}. Ho preso visione degli impatti sulle altre
                    competizioni, che non verranno modificati.
                  </label>
                  <button
                    type="button"
                    onClick={applica}
                    disabled={applicando || !conferma}
                    className="btn-primary disabled:opacity-40"
                  >
                    {applicando
                      ? <><Spinner size="sm" /> Ricalcolo in corso...</>
                      : <><Calculator className="w-4 h-4" /> Applica ricalcolo giornata {anteprima.giornata}</>}
                  </button>
                </div>
              )}
            </>
          )}

          {/* ───────── ESITO APPLICAZIONE ───────── */}
          {risultato && (
            <div className="card p-6">
              <div className={`flex items-center gap-2 mb-2 ${risultato.ok ? 'text-green-300' : 'text-red-300'}`}>
                {risultato.ok ? <CheckCircle2 className="w-4 h-4" /> : <XCircle className="w-4 h-4" />}
                <span className="font-medium text-sm">
                  {risultato.ok
                    ? `Giornata ${risultato.giornata} ricalcolata: la giornata resta chiusa`
                    : risultato.errore}
                </span>
              </div>
              <ul className="space-y-1 text-sm">
                {risultato.passi.map(p => (
                  <li key={p.codice} className="flex items-center gap-2 text-slate-300">
                    {p.ok ? <CheckCircle2 className="w-4 h-4 text-green-400" /> : <XCircle className="w-4 h-4 text-red-400" />}
                    {p.etichetta}
                    <span className="text-xs text-slate-500">{p.ok ? p.dettaglio : p.errore}</span>
                  </li>
                ))}
              </ul>
              {risultato.avvisi?.length > 0 && (
                <div className="rounded-lg px-4 py-3 bg-gold-500/5 border border-gold-500/20 text-gold-100 text-sm mt-3">
                  <p className="font-medium mb-1">Avvisi:</p>
                  <ul className="list-disc list-inside space-y-0.5">
                    {risultato.avvisi.map((w, i) => <li key={i}>{w}</li>)}
                  </ul>
                </div>
              )}
              <p className="text-xs text-slate-500 mt-3">{risultato.nota_altre_competizioni}</p>
            </div>
          )}
        </div>
      )}
    </div>
  )
}

function Riepilogo({ label, value }) {
  return (
    <div className="rounded-lg border border-white/5 bg-white/[0.02] px-3 py-2">
      <p className="text-[10px] uppercase tracking-widest text-slate-500">{label}</p>
      <p className="text-lg font-bold text-white">{value}</p>
    </div>
  )
}

// Punti giocatori + modificatori di una squadra, prima e dopo; evidenzia le voci cambiate
function Composizione({ squadra }) {
  return (
    <div className="min-w-0">
      <table className="w-full text-xs tabular-nums">
        <thead>
          <tr className="text-slate-500">
            <th className="text-left font-medium py-1">{squadra.squadra}</th>
            <th className="text-right font-medium">Prima</th>
            <th className="text-right font-medium">Dopo</th>
          </tr>
        </thead>
        <tbody>
          {squadra.voci.map(v => (
            <tr key={v.voce} className={v.cambiato ? 'bg-gold-500/10 text-gold-100 font-semibold' : 'text-slate-500'}>
              <td className="py-0.5 px-1">{v.etichetta}</td>
              <td className="text-right">{fmt(v.prima)}</td>
              <td className="text-right pr-1">{fmt(v.dopo)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
