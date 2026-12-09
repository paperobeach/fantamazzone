// ============================================================
// Dashboard lega > Statistiche.
// Sezioni: Risultati (widget Fantapunti, Voti, Forma, Rendimento casa/trasferta,
// Matrice dei risultati), Gol e Reparti (da dettagliare).
// Formule coerenti con la Dashboard squadra: i valori arrivano da
// dashboard_lega_statistiche.php, che riusa le metriche di squadra
// (lib/MetricheSquadra.php) e le statistiche dei voti (lib/StatisticheVoti.php).
// Per ogni metrica: squadra migliore e peggiore, con lo scarto dalla media di lega
// (media dei valori delle squadre, come il benchmark della Dashboard squadra).
// La rotellina (Solo schierati / Intera rosa) vale per il widget Voti.
// ============================================================
import { useMemo, useState } from 'react'
import { BarChart3, Star, Flame, Home, Plane, Swords, Target, Shield } from 'lucide-react'
import { useFetch } from '../../hooks/useFetch'
import { getDashboardLegaStatistiche } from '../../api/client'
import { LoadingState, ErrorState, EmptyState } from '../ui'
import TeamLogo from '../TeamLogo'
import { Section, Vuoto, BadgeVista, PallinoForma, SEGNO, fmt } from '../dashboard/shared'
import { fmtVal, fmtDelta, tonoDelta, mappaDef } from '../dashboard/metriche'

/** Sezioni della barra di navigazione fissa del tab (id = elemento con classe sezione-scroll). */
export const SEZIONI_STATISTICHE_LEGA = [
  { id: 'lstat-risultati', label: 'Risultati' },
  { id: 'lstat-gol',       label: 'Gol' },
  { id: 'lstat-reparti',   label: 'Reparti' },
]

const EPS = 1e-9
const OPZIONI_FORMA = [3, 5, 10]
const FORMA_DEFAULT = 5

// ── Calcolo di migliore / peggiore ───────────────────────────

/**
 * Squadre ordinate dalla migliore alla peggiore per una metrica (dir 'down': prima il valore più basso;
 * 'up' e 'neutral': prima il più alto). `spareggio` = mappa id -> valore usato a parità (più alto = meglio).
 */
function classifica(def, valori, squadre, spareggio = null) {
  const lista = squadre
    .map(s => ({ s, v: valori?.[s.id] ?? null, t: spareggio?.[s.id] ?? null }))
    .filter(x => x.v !== null && x.v !== undefined)
  const segno = def.dir === 'down' ? 1 : -1
  lista.sort((a, b) => segno * (a.v - b.v) || (b.t ?? 0) - (a.t ?? 0) || a.s.nome.localeCompare(b.s.nome))
  return lista
}

/** Primo (e eventuali pari merito) di una classifica, con lo scarto dalla media di lega. */
function estremo(lista, def, bench) {
  if (!lista.length) return null
  const top = lista[0]
  const pari = lista.filter(x => Math.abs(x.v - top.v) < EPS && Math.abs((x.t ?? 0) - (top.t ?? 0)) < EPS)
  const media = bench?.media ?? null
  return {
    valore: top.v,
    squadre: pari.map(x => x.s),
    delta: media !== null ? top.v - media : null,
    media,
    def,
  }
}

/** Migliore e peggiore (ultimo della classifica) di una metrica. */
function migliorePeggiore(def, valori, bench, squadre, { spareggio = null, defPeggiore = null, valoriPeggiore = null, benchPeggiore = null } = {}) {
  const cl = classifica(def, valori, squadre, spareggio)
  const best = estremo(cl, def, bench)
  // Il peggiore può venire da un'altra metrica (es. miglior fantapunteggio = massimo dei massimi,
  // peggior fantapunteggio = minimo dei minimi)
  const dW = defPeggiore ?? def
  const clW = classifica(dW, valoriPeggiore ?? valori, squadre, spareggio).reverse()
  const worst = estremo(clW, dW, benchPeggiore ?? bench)
  return { best, worst }
}

// ── Componenti di presentazione ──────────────────────────────

function NomiSquadre({ squadre }) {
  const [prima, ...altre] = squadre
  return (
    <div className="flex items-center gap-2 min-w-0">
      <div className="max-w-[3rem] flex-shrink-0"><TeamLogo logo={prima.logo} nome={prima.nome} size="sm" /></div>
      <div className="min-w-0">
        <p className="text-sm text-slate-200 font-medium truncate">{prima.nome}</p>
        {altre.length > 0 && (
          <p className="text-[10px] text-slate-500 truncate" title={altre.map(a => a.nome).join(', ')}>
            pari merito: {altre.map(a => a.nome).join(', ')}
          </p>
        )}
      </div>
    </div>
  )
}

/** Un estremo (migliore o peggiore) di una metrica: valore, squadra, scarto dalla media di lega. */
function Estremo({ etichetta, e, tono = 'text-white', mostraMedia = false }) {
  if (!e) {
    return (
      <div className="min-w-0 space-y-1">
        <p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p>
        <p className="text-sm text-slate-600">–</p>
      </div>
    )
  }
  return (
    <div className="min-w-0 space-y-1.5">
      <p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p>
      <p className={`text-display text-2xl font-bold leading-none ${tono}`}>{fmtVal(e.def, e.valore)}</p>
      <NomiSquadre squadre={e.squadre} />
      <p className="text-[11px] font-mono text-slate-500">
        <span className={tonoDelta(e.def, e.delta)}>{fmtDelta(e.def, e.delta)}</span> vs media lega
        {mostraMedia && e.media !== null && <span className="text-slate-600"> ({fmtVal(e.def, e.media)})</span>}
      </p>
    </div>
  )
}

/** Card con due estremi affiancati. */
function CardMigliorePeggiore({ titolo, sub, r, etichette = ['Migliore', 'Peggiore'] }) {
  return (
    <div className="rounded-xl bg-pitch-900 border border-white/5 p-3 space-y-3 min-w-0">
      <div>
        <p className="text-xs uppercase tracking-widest text-slate-400">{titolo}</p>
        {sub && <p className="text-[10px] text-slate-600 mt-0.5">{sub}</p>}
      </div>
      <div className="grid grid-cols-2 gap-3 divide-x divide-white/5 [&>*:last-child]:pl-3">
        <Estremo etichetta={etichette[0]} e={r.best} tono="text-green-400" />
        <Estremo etichetta={etichette[1]} e={r.worst} tono="text-red-400" />
      </div>
    </div>
  )
}

// ── Widget Fantapunti ────────────────────────────────────────

function WidgetFantapunti({ data, squadre }) {
  const defs = useMemo(() => mappaDef(data), [data])
  const v = k => data.valori[k]
  const b = k => data.benchmark[k]
  const coppia = (k, kPeggiore = null) => migliorePeggiore(defs[k], v(k), b(k), squadre,
    kPeggiore ? { defPeggiore: defs[kPeggiore], valoriPeggiore: v(kPeggiore), benchPeggiore: b(kPeggiore) } : {})

  return (
    <Section title="Fantapunti" icon={BarChart3} right="media di lega = media delle squadre">
      <div className="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3">
        <CardMigliorePeggiore titolo="Media fantapunti" sub="Media dei fantapunti fatti a partita" r={coppia('fanta_media')} />
        <CardMigliorePeggiore titolo="Media fantapunti avversari" sub="Fantapunti subiti a partita: migliore = più bassa" r={coppia('fanta_subiti')} />
        <CardMigliorePeggiore titolo="Differenza fantapunti" sub="Fantapunti fatti − subiti, a partita" r={coppia('fanta_diff')} />
        <CardMigliorePeggiore titolo="Fantapunteggio" sub="Miglior punteggio in una partita (massimo) e peggiore (minimo)" r={coppia('fanta_max', 'fanta_min')} />
      </div>
    </Section>
  )
}

// ── Widget Voti ──────────────────────────────────────────────

function BloccoVoti({ voti, squadre, vista, duale }) {
  const defs = useMemo(() => mappaDef(voti), [voti])
  const coppia = k => migliorePeggiore(defs[k], voti.valori[k], voti.benchmark[k], squadre)
  const fasce = voti.fasce

  return (
    <div className="p-4 space-y-5 min-w-0">
      {duale && <BadgeVista vista={vista} />}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
        <CardMigliorePeggiore titolo="Media voti" sub="Voto puro medio dei giocatori della squadra" r={coppia('media_voto')} />
        <CardMigliorePeggiore titolo="Media voti avversari" sub="Voto medio degli avversari incontrati: migliore = più bassa" r={coppia('media_voto_avv')} />
        <CardMigliorePeggiore titolo="Giocatori con voto sufficiente" sub={`Voti ≥ ${fmt(voti.soglia, 0)}`} r={coppia('perc_suff')} />
        <CardMigliorePeggiore titolo="Giocatori con voto insufficiente" sub={`Voti < ${fmt(voti.soglia, 0)}: migliore = percentuale più bassa`} r={coppia('perc_insuff')} />
      </div>

      <div>
        <p className="text-xs uppercase tracking-widest text-slate-500 mb-2">Giocatori per fascia di voto</p>
        {fasce.length === 0 ? <Vuoto>Nessun voto disponibile.</Vuoto> : (
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
            {fasce.map(f => {
              const k = `fascia_${f.da}`
              const r = coppia(k)
              return (
                <CardMigliorePeggiore key={k} titolo={`Fascia ${f.da} – ${f.a}`}
                                      sub={`Voti da ${f.da} a ${f.a} (escluso)`} r={r}
                                      etichette={['Più alta', 'Più bassa']} />
              )
            })}
          </div>
        )}
      </div>
    </div>
  )
}

// Segue il filtro giocatori della rotellina; in modalità duale mostra le due viste affiancate.
function WidgetVoti({ voti, squadre, vista, vistaAlt }) {
  const richieste = vistaAlt ? [vista, vistaAlt] : [vista]
  // Se la vista "rosa" non è calcolabile ricade sui soli schierati
  const rosaOk = !!voti?.rosa
  const viste = [...new Set(richieste.map(v => (v === 'ROSA' && !rosaOk ? 'SCHIERATI' : v)))]
  const dati = viste.map(v => ({ vista: v, v: v === 'ROSA' ? voti?.rosa : voti?.schierati })).filter(x => x.v)
  const nota = richieste.includes('ROSA') && !rosaOk ? voti?.rosa_non_disponibile : null
  const duale = dati.length > 1

  if (dati.length === 0) {
    return <Section title="Voti" icon={Star}><Vuoto>Nessun voto disponibile.</Vuoto></Section>
  }
  return (
    <Section title="Voti" icon={Star} right={duale ? undefined : <BadgeVista vista={dati[0].vista} />}>
      <div className={duale ? 'grid grid-cols-1 2xl:grid-cols-2 divide-y 2xl:divide-y-0 2xl:divide-x divide-white/5' : ''}>
        {dati.map(x => <BloccoVoti key={x.vista} voti={x.v} squadre={squadre} vista={x.vista} duale={duale} />)}
      </div>
      <p className="px-4 pb-4 text-[11px] text-slate-600">
        Voto puro = voto base senza bonus/malus. Medie su tutti i voti dei giocatori
        ({dati[0].vista === 'ROSA' ? 'tutta la rosa con voto, anche se non schierata' : 'schierati, che hanno concorso al punteggio'}; riserve d’ufficio escluse):
        per ogni squadra in tutte le sue partite, per gli avversari nella partita giocata contro di lei.
        Percentuali e fasce (passo 1) riguardano i giocatori della squadra; sufficiente = voto ≥ {fmt(dati[0].v.soglia, 0)}.
        Lo scarto è rispetto alla media delle squadre della lega.
        {nota && <span className="text-gold-400"> {nota} Vengono mostrati i soli schierati.</span>}
      </p>
    </Section>
  )
}

// ── Widget Forma ─────────────────────────────────────────────

/** Forma di ogni squadra sulle ultime n partite: punti a partita (spareggio: differenza fantapunti, poi reti). */
function calcolaForma(partite, squadre, n) {
  const righe = squadre.map(s => {
    const ult = (partite[s.id] ?? []).slice().sort((a, b) => a.g - b.g).slice(-n)
    if (!ult.length) return { s, ult, ppp: null }
    const punti = ult.reduce((t, p) => t + p.punti, 0)
    const dFanta = ult.reduce((t, p) => t + (p.ft - p.fta), 0) / ult.length
    const dReti = ult.reduce((t, p) => t + (p.golf - p.gols), 0)
    return { s, ult, punti, ppp: punti / ult.length, dFanta, dReti }
  }).filter(r => r.ppp !== null)
  righe.sort((a, b) => b.ppp - a.ppp || b.dFanta - a.dFanta || b.dReti - a.dReti || a.s.nome.localeCompare(b.s.nome))
  const media = righe.length ? righe.reduce((t, r) => t + r.ppp, 0) / righe.length : null
  return { righe, media }
}

function EstremoForma({ etichetta, r, media, tono }) {
  if (!r) return <div><p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p><p className="text-sm text-slate-600 mt-1">–</p></div>
  const delta = media !== null ? r.ppp - media : null
  return (
    <div className="min-w-0 space-y-2">
      <p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p>
      <NomiSquadre squadre={[r.s]} />
      <div className="flex flex-wrap gap-1">
        {r.ult.map(p => (
          <PallinoForma key={p.g} segno={p.segno} size="w-6 h-6 text-[11px]" title={`G${p.g} · ${p.golf}-${p.gols}`} />
        ))}
      </div>
      <p className={`text-display text-2xl font-bold leading-none ${tono}`}>
        {fmt(r.ppp, 2)} <span className="text-xs font-mono text-slate-500 font-normal">pt/partita</span>
      </p>
      <p className="text-[11px] font-mono text-slate-500">
        {r.punti} pt in {r.ult.length} partite ·{' '}
        <span className={delta === null || Math.abs(delta) < EPS ? 'text-slate-500' : delta > 0 ? 'text-green-400' : 'text-red-400'}>
          {delta === null ? '–' : `${delta > 0 ? '+' : delta < 0 ? '−' : ''}${Math.abs(delta).toFixed(2)}`}
        </span> vs media lega{media !== null && <span className="text-slate-600"> ({fmt(media, 2)})</span>}
      </p>
    </div>
  )
}

function WidgetForma({ partite, squadre }) {
  const [n, setN] = useState(FORMA_DEFAULT)
  const { righe, media } = useMemo(() => calcolaForma(partite, squadre, n), [partite, squadre, n])
  const best = righe[0] ?? null
  const worst = righe.length > 1 ? righe[righe.length - 1] : null

  return (
    <Section title="Forma" icon={Flame}
             right={
               <span className="inline-flex gap-1">
                 {OPZIONI_FORMA.map(k => (
                   <button key={k} type="button" onClick={() => setN(k)} aria-pressed={n === k}
                           className={`px-2 py-0.5 rounded-md border text-[11px] ${
                             n === k ? 'border-grass-500/50 text-grass-400 bg-grass-500/10' : 'border-white/10 text-slate-500 hover:text-slate-300'}`}>
                     ultime {k}
                   </button>
                 ))}
               </span>
             }>
      {righe.length === 0 ? <Vuoto>Nessuna partita giocata.</Vuoto> : (
        <div className="p-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div className="rounded-xl bg-pitch-900 border border-white/5 p-3">
            <EstremoForma etichetta="Più in forma" r={best} media={media} tono="text-green-400" />
          </div>
          <div className="rounded-xl bg-pitch-900 border border-white/5 p-3">
            <EstremoForma etichetta="Meno in forma" r={worst} media={media} tono="text-red-400" />
          </div>
        </div>
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Forma = punti a partita nelle ultime {n} partite giocate da ciascuna squadra (a parità: differenza fantapunti, poi differenza reti).
        I pallini vanno dalla meno alla più recente.
      </p>
    </Section>
  )
}

// ── Widget Rendimento casa / trasferta ───────────────────────

function WidgetCasaTrasferta({ data, squadre }) {
  const defs = useMemo(() => mappaDef(data), [data])
  const casa = migliorePeggiore(defs.ppp_casa, data.valori.ppp_casa, data.benchmark.ppp_casa, squadre, { spareggio: data.valori.fanta_casa })
  const tras = migliorePeggiore(defs.ppp_trasferta, data.valori.ppp_trasferta, data.benchmark.ppp_trasferta, squadre, { spareggio: data.valori.fanta_trasferta })

  const Blocco = ({ titolo, icona: Icona, e, kFanta }) => (
    <div className="rounded-xl bg-pitch-900 border border-white/5 p-4 space-y-3 min-w-0">
      <p className="text-xs uppercase tracking-widest text-slate-500 flex items-center gap-2">
        <Icona className="w-3.5 h-3.5" /> {titolo}
      </p>
      {!e ? <p className="text-sm text-slate-600">Nessuna partita.</p> : (
        <>
          <Estremo etichetta="Punti a partita" e={e} tono="text-green-400" mostraMedia />
          <p className="text-[11px] font-mono text-slate-500">
            fantapunti a partita:{' '}
            {e.squadre.map((s, i) => (
              <span key={s.id}>{i > 0 && ' · '}{fmtVal(defs[kFanta], data.valori[kFanta][s.id])}</span>
            ))}
            {data.benchmark[kFanta]?.media != null && <span className="text-slate-600"> (media lega {fmtVal(defs[kFanta], data.benchmark[kFanta].media)})</span>}
          </p>
        </>
      )}
    </div>
  )

  return (
    <Section title="Rendimento casa / trasferta" icon={Home} right="punti a partita">
      <div className="p-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
        <Blocco titolo="Rende di più in casa" icona={Home} e={casa.best} kFanta="fanta_casa" />
        <Blocco titolo="Rende di più in trasferta" icona={Plane} e={tras.best} kFanta="fanta_trasferta" />
      </div>
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Punti a partita nelle gare in casa / in trasferta; a parità, i fantapunti a partita nelle stesse gare.
      </p>
    </Section>
  )
}

// ── Matrice dei risultati ────────────────────────────────────

function MatriceLega({ partite, squadre, champ }) {
  const [evid, setEvid] = useState(null)   // { r, c } della cella sotto il cursore
  const per = useMemo(() => {
    const m = {}
    squadre.forEach(s => {
      const lista = (partite[s.id] ?? []).slice().sort((a, b) => a.g - b.g)
      m[s.id] = { byAvv: {}, V: 0, N: 0, P: 0 }
      lista.forEach(p => {
        ;(m[s.id].byAvv[p.avv] ??= []).push(p)
        m[s.id][p.segno] = (m[s.id][p.segno] ?? 0) + 1
      })
    })
    return m
  }, [partite, squadre])

  const totale = squadre.reduce((t, s) => t + (partite[s.id]?.length ?? 0), 0)
  if (totale === 0) return <Vuoto>{champ ? 'Nessuna partita di Champions ancora giocata.' : 'Nessuna giornata ancora giocata.'}</Vuoto>

  return (
    <div className="p-3 sm:p-4">
      <div className="overflow-x-auto">
        <table className="border-separate border-spacing-0 text-xs" onMouseLeave={() => setEvid(null)}>
          <thead>
            <tr>
              <th className="sticky left-0 z-10 bg-pitch-950 min-w-[7rem] p-1 text-left text-[10px] uppercase tracking-widest text-slate-600 font-normal">
                squadra vs
              </th>
              {squadre.map(c => (
                <th key={c.id} title={c.nome}
                    className={`p-1 min-w-[4.25rem] font-normal align-bottom transition-colors ${evid?.c === c.id ? 'bg-white/[0.05]' : ''}`}>
                  <div className="flex flex-col items-center gap-1">
                    <TeamLogo logo={c.logo} nome={c.nome} size="xs" />
                    <span className="text-[10px] text-slate-500 max-w-[4.25rem] truncate">{c.nome}</span>
                  </div>
                </th>
              ))}
              <th className="p-1 min-w-[4.5rem] text-[10px] uppercase tracking-widest text-slate-600 font-normal">V N P</th>
            </tr>
          </thead>
          <tbody>
            {squadre.map(r => (
              <tr key={r.id}>
                <th scope="row" title={r.nome}
                    className={`sticky left-0 z-10 p-1 text-left font-medium text-slate-300 bg-pitch-950 transition-colors ${evid?.r === r.id ? '!bg-pitch-800' : ''}`}>
                  <div className="flex items-center gap-1.5 min-w-0">
                    <TeamLogo logo={r.logo} nome={r.nome} size="xs" />
                    <span className="truncate max-w-[5.5rem]">{r.nome}</span>
                  </div>
                </th>
                {squadre.map(c => {
                  if (c.id === r.id) return <td key={c.id} className="p-1"><div className="h-full min-h-[2rem] rounded bg-pitch-900/40" /></td>
                  const inc = per[r.id].byAvv[c.id] ?? []
                  const hl = evid && (evid.r === r.id || evid.c === c.id)
                  return (
                    <td key={c.id} onMouseEnter={() => setEvid({ r: r.id, c: c.id })}
                        className={`p-1 align-top transition-colors ${hl ? 'bg-white/[0.05]' : ''}`}>
                      {inc.length === 0 ? <span className="block text-center text-slate-700">·</span> : (
                        <div className="flex flex-col gap-0.5 items-stretch">
                          {inc.map(p => (
                            <span key={`${p.g}-${p.turno ?? ''}`}
                                  title={`Giornata ${p.g}${p.turno ? ` · ${p.turno}` : ''}${p.casa === true ? ' · in casa' : p.casa === false ? ' · in trasferta' : ''}`}
                                  className={`inline-flex items-center justify-center gap-1 px-1 py-0.5 rounded border font-mono ${SEGNO[p.segno]?.bg ?? ''} ${SEGNO[p.segno]?.cls ?? ''}`}>
                              {p.golf}-{p.gols}
                              {p.casa !== null && p.casa !== undefined && <span className="text-[9px] opacity-60">{p.casa ? 'c' : 't'}</span>}
                            </span>
                          ))}
                        </div>
                      )}
                    </td>
                  )
                })}
                <td className="p-1 text-center font-mono whitespace-nowrap">
                  <span className="text-green-400">{per[r.id].V}</span>{' '}
                  <span className="text-yellow-400">{per[r.id].N}</span>{' '}
                  <span className="text-red-400">{per[r.id].P}</span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="mt-3 text-[11px] text-slate-600">
        Ogni riga mostra i risultati della squadra contro quella in colonna, dal suo punto di vista
        (<span className="text-green-400">vittoria</span> · <span className="text-yellow-400">pareggio</span> · <span className="text-red-400">sconfitta</span>;
        c = in casa, t = in trasferta). Passando sulle celle si evidenziano riga e colonna.
      </p>
    </div>
  )
}

// ── Sezioni ──────────────────────────────────────────────────

function SezioneRisultati({ data, vista, vistaAlt, champ }) {
  const squadre = data.squadre
  return (
    <div className="space-y-6">
      <WidgetFantapunti data={data} squadre={squadre} />
      <WidgetVoti voti={data.voti} squadre={squadre} vista={vista} vistaAlt={vistaAlt} />
      <WidgetForma partite={data.partite} squadre={squadre} />
      <WidgetCasaTrasferta data={data} squadre={squadre} />
      <Section title="Matrice dei risultati" icon={Swords} right="tutti gli scontri della lega">
        <MatriceLega partite={data.partite} squadre={squadre} champ={champ} />
      </Section>
    </div>
  )
}

function Segnaposto({ titolo, icona: Icona }) {
  return (
    <Section title={titolo} icon={Icona}>
      <Vuoto>Sezione in corso di definizione.</Vuoto>
    </Section>
  )
}

export default function AreaStatisticheLega({ stagione, competizione, vista = 'ROSA', vistaAlt = null }) {
  const champ = competizione === 'CHAMP'
  const { data, loading, error, refetch } = useFetch(
    stagione ? () => getDashboardLegaStatistiche(stagione, competizione) : null,
    [stagione, competizione]
  )
  const pronto = data && data.competizione === competizione
  const nessunaPartita = pronto && data.squadre.every(s => !(data.partite[s.id]?.length))

  return (
    <div className="space-y-6">
      <div id="lstat-risultati" className="sezione-scroll space-y-3">
        <h2 className="text-xs uppercase tracking-widest text-slate-500 flex items-center gap-2">
          Risultati {loading && pronto && <span className="normal-case tracking-normal text-[11px] text-slate-600">aggiornamento…</span>}
        </h2>
        {error && !pronto ? <ErrorState message={error} onRetry={refetch} />
          : !pronto ? <LoadingState label="Calcolo statistiche di lega..." />
          : nessunaPartita ? <EmptyState label={champ ? 'Nessuna partita di Champions ancora giocata.' : 'Nessuna giornata ancora giocata.'} />
          : <SezioneRisultati data={data} vista={vista} vistaAlt={vistaAlt} champ={champ} />}
      </div>

      <div id="lstat-gol" className="sezione-scroll space-y-3">
        <h2 className="text-xs uppercase tracking-widest text-slate-500">Gol</h2>
        <Segnaposto titolo="Gol" icona={Target} />
      </div>

      <div id="lstat-reparti" className="sezione-scroll space-y-3">
        <h2 className="text-xs uppercase tracking-widest text-slate-500">Reparti</h2>
        <Segnaposto titolo="Reparti" icona={Shield} />
      </div>
    </div>
  )
}
