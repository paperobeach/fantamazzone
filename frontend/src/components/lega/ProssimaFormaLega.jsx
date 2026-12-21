// ============================================================
// Dashboard lega > Prossima giornata > Forma.
// Widget:
//   - Giocatori: i primi 5 o 10 giocatori più in forma della lega (tra le squadre del turno).
//     Stesso calcolo del widget "Giocatori più in forma" della Dashboard squadra
//     (components/dashboard/StatoForma.jsx): fantamedia (media fantavoto) nelle ultime 5 giornate
//     giocate dalla squadra del giocatore, secondo il filtro giocatori della rotellina
//     (solo schierati / intera rosa; in modalità duale le due classifiche sono affiancate).
//   - Reparti: per ogni squadra l'andamento di ciascun reparto (portieri, difensori, centrocampisti,
//     attaccanti) nelle ultime 5 o 10 giornate (scelta utente). Valori come "Andamento" della
//     Dashboard squadra: media del voto / fantavoto del reparto giornata per giornata, con lo scarto
//     dalla media di stagione della squadra. Il filtro giocatori della rotellina sceglie la vista;
//     in modalità duale il valore dell'intera rosa è affiancato a quello dei soli schierati.
// I dati arrivano da dashboard_lega_prossima.php (lib/ProssimaGiornataLega.php).
// ============================================================
import { useMemo, useState } from 'react'
import { Flame, Activity } from 'lucide-react'
import { RoleBadge } from '../ui'
import TeamLogo from '../TeamLogo'
import { NomeConBandiera } from '../Bandiera'
import { IncontroSerieA } from '../PitchField'
import { useApp } from '../../context/AppContext'
import { Section, Vuoto, BadgeVista, fmt } from '../dashboard/shared'
import { calcolaForma, SelettoreN, N_GIORNATE_FORMA, N_FORMA_DEFAULT } from '../dashboard/StatoForma'
import { SelettoreUltime, ULTIME_DEFAULT } from './ProssimaSintesiLega'

const EPS = 1e-9

// ── Giocatori più in forma della lega ────────────────────────

function GiocatoriFormaLega({ data, vista, vistaAlt, champ }) {
  const { ultimaStagione } = useApp()
  const [n, setN] = useState(N_FORMA_DEFAULT)
  const perId = useMemo(() => new Map(data.squadre.map(s => [s.id, s])), [data.squadre])
  const rosa = data.giocatori_forma

  const classifiche = useMemo(() => {
    const viste = vistaAlt ? [vista, vistaAlt] : [vista]
    const calcolate = viste.map(v => calcolaForma(rosa, v, n))
    // Se la vista "rosa" non è calcolabile le due classifiche coincidono: se ne mostra una sola
    return calcolate.filter((c, i) => i === 0 || c.usaRosa !== calcolate[0].usaRosa)
  }, [rosa, vista, vistaAlt, n])
  const duale = classifiche.length === 2

  return (
    <div className={duale ? 'grid grid-cols-1 xl:grid-cols-2 gap-6 items-start' : ''}>
      {classifiche.map(c => (
        <Section key={c.usaRosa ? 'ROSA' : 'SCHIERATI'} title="Giocatori" icon={Flame}
                 right={
                   <span className="inline-flex items-center gap-2 flex-wrap justify-end">
                     <SelettoreN n={n} onChange={setN} />
                     <BadgeVista vista={c.usaRosa ? 'ROSA' : 'SCHIERATI'} />
                   </span>
                 }>
          {c.lista.length === 0 ? <Vuoto>Nessun giocatore ha preso voto nelle ultime {N_GIORNATE_FORMA} giornate.</Vuoto> : (
            c.lista.map((g, i) => {
              const sq = perId.get(g.id_squadra)
              return (
                <div key={g.id_giocatore} className="flex items-center gap-3 px-4 py-2.5 border-b border-white/[0.03] last:border-0">
                  <span className="w-5 text-xs font-mono text-red-400 font-bold">{i + 1}</span>
                  <RoleBadge ruolo={g.ruolo} />
                  <div className="flex-1 min-w-0 flex flex-col">
                    <NomeConBandiera id={g.id_giocatore} nome={g.nome} stagione={ultimaStagione} className="text-sm text-slate-200 font-medium" />
                    <IncontroSerieA player={g} />
                  </div>
                  {sq && (
                    <span className="hidden sm:flex items-center gap-1.5 min-w-0 max-w-[9rem] text-[11px] text-slate-500" title={sq.nome}>
                      <TeamLogo logo={sq.logo} nome={sq.nome} size="xs" />
                      <span className="truncate">{sq.nome}</span>
                    </span>
                  )}
                  <span className="text-xs text-slate-600 font-mono">{g.pres} pres.</span>
                  <span className="font-mono text-sm font-bold text-red-300 w-12 text-right">{fmt(g.fantamedia, 2)}</span>
                </div>
              )
            })
          )}
          <p className="px-4 py-2 text-[11px] text-slate-600">
            I primi {n} giocatori della lega (tra le squadre del turno) con la fantamedia (media fantavoto) più alta
            nelle ultime {N_GIORNATE_FORMA} giornate giocate {champ ? 'in Champions' : 'in campionato'} dalla propria squadra.
            {data.rosa_non_disponibile && !c.usaRosa ? ` ${data.rosa_non_disponibile}` : ''}
          </p>
        </Section>
      ))}
    </div>
  )
}

// ── Reparti: andamento nelle ultime giornate ─────────────────

const REPARTI = [
  { ruolo: 1, nome: 'Portieri' },
  { ruolo: 2, nome: 'Difensori' },
  { ruolo: 3, nome: 'Centrocampisti' },
  { ruolo: 4, nome: 'Attaccanti' },
]
const METRICHE = [
  { value: 'fanta', label: 'Fantavoto' },
  { value: 'voto', label: 'Voto' },
]

const media = v => {
  const x = v.filter(a => a !== null && a !== undefined)
  return x.length ? x.reduce((t, a) => t + a, 0) / x.length : null
}

/** Andamento in miniatura: la scala (min/max) è comune a tutte le squadre dello stesso reparto. */
function Sparkline({ valori, min, max, colore }) {
  const W = 84, H = 26, PAD = 3
  const intervallo = max - min > EPS ? max - min : 1
  const n = valori.length
  const x = i => (n === 1 ? W / 2 : PAD + (i * (W - 2 * PAD)) / (n - 1))
  const y = v => H - PAD - ((v - min) / intervallo) * (H - 2 * PAD)

  // Tratti continui (i valori mancanti interrompono la linea)
  const tratti = []
  let corrente = []
  valori.forEach((v, i) => {
    if (v === null || v === undefined) { if (corrente.length) tratti.push(corrente); corrente = [] }
    else corrente.push([x(i), y(v)])
  })
  if (corrente.length) tratti.push(corrente)
  const ultimo = [...valori].map((v, i) => [v, i]).filter(([v]) => v !== null && v !== undefined).pop()

  return (
    <svg viewBox={`0 0 ${W} ${H}`} width={W} height={H} className={`flex-shrink-0 ${colore}`} role="img" aria-hidden="true">
      {tratti.map((t, i) => t.length > 1
        ? <polyline key={i} points={t.map(p => p.join(',')).join(' ')} fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinejoin="round" strokeLinecap="round" />
        : <circle key={i} cx={t[0][0]} cy={t[0][1]} r="1.5" fill="currentColor" />)}
      {ultimo && <circle cx={x(ultimo[1])} cy={y(ultimo[0])} r="2.5" fill="currentColor" />}
    </svg>
  )
}

function Scarto({ delta }) {
  if (delta === null) return <span className="text-slate-600">–</span>
  if (Math.abs(delta) < EPS) return <span className="text-slate-500">in linea con la stagione</span>
  return (
    <span className={delta > 0 ? 'text-green-400' : 'text-red-400'}>
      {delta > 0 ? '+' : '−'}{Math.abs(delta).toFixed(2)} <span className="text-slate-600">vs stagione</span>
    </span>
  )
}

function RepartiFormaLega({ data, vista, vistaAlt, champ }) {
  const [n, setN] = useState(ULTIME_DEFAULT)
  const [metrica, setMetrica] = useState('fanta')
  const rep = data.reparti
  const rosaOk = !!rep.rosa
  // Se la vista "rosa" non è calcolabile ricade sui soli schierati (come nel widget Voti)
  const principale = vista === 'ROSA' && !rosaOk ? 'SCHIERATI' : vista
  const alternativa = vistaAlt && vistaAlt !== principale && (vistaAlt !== 'ROSA' || rosaOk) ? vistaAlt : null
  const fonte = v => (v === 'ROSA' ? rep.rosa : rep.schierati)
  const nota = (vista === 'ROSA' || vistaAlt === 'ROSA') && !rosaOk ? rep.rosa_non_disponibile : null

  const perId = useMemo(() => new Map(data.squadre.map(s => [s.id, s])), [data.squadre])
  const squadre = data.ordine.map(id => perId.get(id)).filter(Boolean)

  /** Ultimi n valori, media e scarto dalla media di stagione di un reparto di una squadra. */
  const calcola = (v, id, ruolo) => {
    const d = fonte(v)?.[id]?.[ruolo]
    if (!d) return null
    const serie = d.serie.slice(-n)
    const valori = serie.map(x => x[metrica])
    const m = media(valori)
    const stagione = d[`media_${metrica}`]
    return { serie, valori, m, delta: m !== null && stagione !== null ? m - stagione : null }
  }

  // Scala comune per reparto (tra tutte le squadre)
  const scale = useMemo(() => {
    const out = {}
    REPARTI.forEach(({ ruolo }) => {
      const tutti = squadre.flatMap(s => (calcola(principale, s.id, ruolo)?.valori ?? []).filter(x => x !== null))
      out[ruolo] = tutti.length ? { min: Math.min(...tutti), max: Math.max(...tutti) } : { min: 0, max: 1 }
    })
    return out
  }, [rep, principale, n, metrica, squadre]) // eslint-disable-line react-hooks/exhaustive-deps

  const ultimeGiornate = (id, ruolo) => {
    const c = calcola(principale, id, ruolo)
    return c ? c.serie.map(x => `G${x.g} ${fmt(x[metrica], 2)}`).join(' · ') : ''
  }

  return (
    <Section title="Reparti" icon={Activity}
             right={
               <span className="inline-flex items-center gap-2 flex-wrap justify-end">
                 <span className="inline-flex gap-1">
                   {METRICHE.map(m => (
                     <button key={m.value} type="button" onClick={() => setMetrica(m.value)} aria-pressed={metrica === m.value}
                             className={`px-2 py-0.5 rounded-md border text-[11px] ${
                               metrica === m.value ? 'border-grass-500/50 text-grass-400 bg-grass-500/10' : 'border-white/10 text-slate-500 hover:text-slate-300'}`}>
                       {m.label}
                     </button>
                   ))}
                 </span>
                 <SelettoreUltime n={n} onChange={setN} />
                 <BadgeVista vista={principale} />{alternativa && <BadgeVista vista={alternativa} />}
               </span>
             }>
      {squadre.length === 0 ? <Vuoto>Nessuna squadra in campo.</Vuoto> : (
        <div className="p-3 sm:p-4 overflow-x-auto">
          <table className="w-full border-separate border-spacing-0 text-xs min-w-[44rem]">
            <thead>
              <tr>
                <th className="sticky left-0 z-10 bg-pitch-950 p-2 text-left text-[10px] uppercase tracking-widest text-slate-600 font-normal">squadra</th>
                {REPARTI.map(r => (
                  <th key={r.ruolo} className="p-2 text-left text-[10px] uppercase tracking-widest text-slate-500 font-normal">
                    <span className="inline-flex items-center gap-1.5"><RoleBadge ruolo={r.ruolo} /> {r.nome}</span>
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {squadre.map(s => (
                <tr key={s.id} className="border-t border-white/5">
                  <th scope="row" className="sticky left-0 z-10 bg-pitch-950 p-2 text-left font-medium text-slate-300 border-t border-white/5">
                    <div className="flex items-center gap-1.5 min-w-0">
                      <TeamLogo logo={s.logo} nome={s.nome} size="xs" />
                      <span className="truncate max-w-[7rem]">{s.nome}</span>
                    </div>
                  </th>
                  {REPARTI.map(r => {
                    const c = calcola(principale, s.id, r.ruolo)
                    const ca = alternativa ? calcola(alternativa, s.id, r.ruolo) : null
                    return (
                      <td key={r.ruolo} className="p-2 align-top border-t border-white/5" title={ultimeGiornate(s.id, r.ruolo)}>
                        {!c || c.m === null ? <span className="text-slate-700">–</span> : (
                          <div className="flex items-center gap-2">
                            <Sparkline valori={c.valori} min={scale[r.ruolo].min} max={scale[r.ruolo].max}
                                       colore={c.delta === null || Math.abs(c.delta) < EPS ? 'text-slate-400' : c.delta > 0 ? 'text-green-400' : 'text-red-400'} />
                            <div className="min-w-0">
                              <p className="font-mono text-sm font-bold text-slate-200 leading-none">{fmt(c.m, 2)}</p>
                              <p className="text-[10px] font-mono mt-1 whitespace-nowrap"><Scarto delta={c.delta} /></p>
                              {ca && ca.m !== null && (
                                <p className="text-[10px] font-mono text-gold-300 whitespace-nowrap">{alternativa === 'ROSA' ? 'rosa' : 'schierati'} {fmt(ca.m, 2)}</p>
                              )}
                            </div>
                          </div>
                        )}
                      </td>
                    )
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        {METRICHE.find(m => m.value === metrica)?.label} medio di ciascun reparto nelle ultime {n} giornate giocate
        {champ ? ' in Champions' : ' in campionato'} (media delle medie di giornata del reparto, voto base senza bonus/malus
        per il “Voto”). Il grafico segue le giornate dalla meno alla più recente, con la stessa scala per tutte le squadre dello stesso
        reparto; lo scarto è rispetto alla media di stagione della squadra. Passando sulla cella si vedono i valori di ogni giornata.
        {nota && <span className="text-gold-400"> {nota} Vengono mostrati i soli schierati.</span>}
      </p>
    </Section>
  )
}

// ── Sezione ──────────────────────────────────────────────────

export default function SezioneFormaLega({ data, vista, vistaAlt, champ }) {
  return (
    <div className="space-y-6">
      <GiocatoriFormaLega data={data} vista={vista} vistaAlt={vistaAlt} champ={champ} />
      <RepartiFormaLega data={data} vista={vista} vistaAlt={vistaAlt} champ={champ} />
    </div>
  )
}
