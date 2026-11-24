// ============================================================
// Area "Analizza fortuna/sfortuna" della Dashboard squadra.
// Base di calcolo: tutte le giornate chiuse del campionato della stagione.
//
// Sezioni navigabili (id in SEZIONI_AREA.fortuna, NavSezioni.jsx):
//   fort-formazione  scelte di formazione (bonus persi, ottimo vs reale, reparti, percentili, verdetto)
//   fort-mercato     scelte di mercato (indice di rendimento, vista per ruolo, tribuna)
//   fort-avversari   catalogo eventi rari + scarti minimi
//   fort-calendario  fortuna del calendario (stessa misura di "Fortuna del calendario")
//
// Dati: dashboard_fortuna.php (una richiesta per sezione, in parallelo).
// Metodo e definizioni: backend/lib/FortunaSquadra.php.
// ============================================================
import { useEffect, useMemo, useState } from 'react'
import {
  ResponsiveContainer, BarChart, Bar, LineChart, Line, ComposedChart, XAxis, YAxis, CartesianGrid, Tooltip,
  ReferenceLine, Cell, Legend,
} from 'recharts'
import { ListChecks, ShoppingCart, Swords, CalendarDays, Info, Gauge, Sparkles, Users, Scale, TrendingUp, Armchair } from 'lucide-react'
import { Section, Vuoto, Indicatore, BarraPerc, fmt, SEGNO } from './shared'
import { LoadingState, ErrorState } from '../ui'
import { useFetch } from '../../hooks/useFetch'
import { getDashboardFortuna } from '../../api/client'
import { TOOLTIP_STYLE } from './metriche'

// ── Utilità di presentazione ─────────────────────────────────

const LIVELLO = {
  molto_sfortunato: { cls: 'text-red-300 bg-red-500/15 border-red-500/40',       txt: 'text-red-400' },
  sfortunato:       { cls: 'text-orange-300 bg-orange-500/15 border-orange-500/40', txt: 'text-orange-400' },
  in_media:         { cls: 'text-slate-300 bg-slate-500/15 border-slate-500/40', txt: 'text-slate-300' },
  fortunato:        { cls: 'text-lime-300 bg-lime-500/15 border-lime-500/40',    txt: 'text-lime-400' },
  molto_fortunato:  { cls: 'text-green-300 bg-green-500/15 border-green-500/40', txt: 'text-green-400' },
}
const RUOLI = { 1: 'P', 2: 'D', 3: 'C', 4: 'A' }
const COL = { verde: '#4ade80', rosso: '#f87171', giallo: '#fbbf24', azzurro: '#38bdf8', grigio: '#64748b' }
const segnoPunti = s => (s === 'V' ? 3 : s === 'N' ? 1 : 0)
const sgn = (n, d = 1) => (n === null || n === undefined ? '–' : `${Number(n) > 0 ? '+' : ''}${Number(n).toFixed(d)}`)
const tonoNum = n => (n === null || n === undefined || Math.abs(n) < 0.005 ? 'text-slate-300' : n > 0 ? 'text-green-400' : 'text-red-400')

/** Etichetta del verdetto (5 livelli). */
function BadgeVerdetto({ v, grande = false }) {
  const l = LIVELLO[v?.livello]
  return (
    <span className={`inline-flex items-center rounded-full border font-semibold ${grande ? 'px-4 py-1.5 text-base' : 'px-2.5 py-0.5 text-xs'} ${l?.cls ?? 'text-slate-400 bg-slate-500/10 border-slate-500/30'}`}>
      {v?.etichetta ?? 'n/d'}
    </span>
  )
}

function Nota({ children }) {
  return (
    <p className="px-4 pb-3 pt-1 text-[11px] leading-relaxed text-slate-500 flex gap-1.5">
      <Info className="w-3.5 h-3.5 flex-shrink-0 mt-px" /> <span>{children}</span>
    </p>
  )
}

function Griglia({ children, cols = 'grid-cols-2 sm:grid-cols-4' }) {
  return <div className={`grid ${cols} gap-2 p-4`}>{children}</div>
}

function Tabella({ intestazioni, righe, vuoto = 'Nessun dato.', allinea = [] }) {
  if (!righe.length) return <Vuoto>{vuoto}</Vuoto>
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-xs">
        <thead>
          <tr className="text-[10px] uppercase tracking-wider text-slate-500 border-b border-white/5">
            {intestazioni.map((h, i) => (
              <th key={i} className={`px-3 py-2 font-medium whitespace-nowrap ${allinea[i] === 'l' ? 'text-left' : 'text-right'}`}>{h}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {righe.map((r, i) => (
            <tr key={i} className="border-b border-white/5 last:border-0">
              {r.map((c, j) => (
                <td key={j} className={`px-3 py-2 font-mono whitespace-nowrap ${allinea[j] === 'l' ? 'text-left' : 'text-right'} ${c?.cls ?? 'text-slate-300'}`}>
                  {c !== null && typeof c === 'object' && 'v' in c ? c.v : c}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function Segmentato({ valore, onChange, opzioni }) {
  return (
    <div className="inline-flex gap-1 p-1 bg-pitch-950 rounded-xl border border-white/5" role="radiogroup">
      {opzioni.map(o => (
        <button key={o.value} type="button" role="radio" aria-checked={valore === o.value} onClick={() => onChange(o.value)}
                className={`px-3 py-1 rounded-lg text-xs font-medium transition-colors whitespace-nowrap ${
                  valore === o.value ? 'bg-grass-500 text-pitch-950' : 'text-slate-400 hover:text-slate-200'}`}>
          {o.label}
        </button>
      ))}
    </div>
  )
}

function Grafico({ altezza = 'h-56', children }) {
  return (
    <div className={`${altezza} px-2 pb-3`}>
      <ResponsiveContainer width="100%" height="100%">{children}</ResponsiveContainer>
    </div>
  )
}
const ASSE = { stroke: '#64748b', fontSize: 11, tickLine: false, axisLine: false }

/** Contenitore di una sezione dell'area: gestisce caricamento/errore/dati non disponibili. */
function Blocco({ id, titolo, icona, fetch, children, progresso = null }) {
  const { data, loading, error, refetch } = fetch
  return (
    <div id={id} className="sezione-scroll space-y-3">
      <h2 className="text-display text-lg font-bold text-white flex items-center gap-2 pt-1">
        {(() => { const I = icona; return <I className="w-5 h-5 text-grass-400" /> })()} {titolo}
      </h2>
      {error ? <ErrorState message={error} onRetry={refetch} />
        : (loading && !data) ? <LoadingState label="Analisi in corso..." />
        : !data ? null
        : data.disponibile === false ? <Section title={titolo} icon={icona}><Vuoto>{data.motivo ?? 'Dati non disponibili.'}</Vuoto></Section>
        : (<>
            {progresso}
            {children(data)}
          </>)}
    </div>
  )
}

// ════════════════════════════════════════════════════════════
// 1. SCELTE DI FORMAZIONE
// ════════════════════════════════════════════════════════════

/** Richiede la sezione formazione finché il server non ha calcolato tutte le giornate (cache + budget di tempo). */
function useFormazione(stagione, idSquadra) {
  const [stato, setStato] = useState({ data: null, loading: true, error: null, tentativo: 0 })
  const [riprova, setRiprova] = useState(0)
  useEffect(() => {
    let annullato = false
    ;(async () => {
      setStato(s => ({ ...s, loading: true, error: null }))
      let ultimo = -1
      for (let i = 0; i < 60; i++) {
        try {
          const d = await getDashboardFortuna(stagione, idSquadra, 'formazione')
          if (annullato) return
          setStato({ data: d, loading: d.disponibile !== false && d.completo === false, error: null, tentativo: i + 1 })
          if (d.disponibile === false || d.completo !== false) return
          // nessun avanzamento per due giri consecutivi: ci si ferma, i dati parziali restano visibili
          if (d.giornate_calcolate <= ultimo && i > 1) { setStato(s => ({ ...s, loading: false })); return }
          ultimo = d.giornate_calcolate
        } catch (e) {
          if (!annullato) setStato({ data: null, loading: false, error: e.message ?? 'Errore', tentativo: i })
          return
        }
      }
      if (!annullato) setStato(s => ({ ...s, loading: false }))
    })()
    return () => { annullato = true }
  }, [stagione, idSquadra, riprova])
  return { ...stato, refetch: () => setRiprova(n => n + 1) }
}

function BonusPersi({ s }) {
  const b = s.bonus_persi
  return (
    <Section title="Bonus persi" icon={Sparkles} right={`${s.n_analizzate} giornate analizzate`}>
      <Griglia>
        <Indicatore label="Bonus persi" value={fmt(b.totale, 1)} sub="in stagione" tono="text-orange-300" />
        <Indicatore label="Media a giornata" value={fmt(b.media, 2)} />
        <Indicatore label="Gol" value={b.gol} sub="di giocatori lasciati fuori" />
        <Indicatore label="Assist · rig. parati" value={`${b.assist} · ${b.rigori_parati}`} />
      </Griglia>
      <div className="grid sm:grid-cols-2 gap-4 px-4 pb-4">
        <div>
          <p className="text-[10px] uppercase tracking-wider text-slate-500 mb-1.5">Giornate peggiori</p>
          {b.giornate_peggiori.filter(g => g.bonus > 0).length === 0 ? <p className="text-xs text-slate-600">Nessun bonus perso.</p> : (
            <ul className="space-y-1">
              {b.giornate_peggiori.filter(g => g.bonus > 0).map(g => (
                <li key={g.giornata} className="flex justify-between text-xs"><span className="text-slate-400">Giornata {g.giornata}</span><span className="font-mono text-orange-300">{fmt(g.bonus, 1)}</span></li>
              ))}
            </ul>
          )}
        </div>
        <div>
          <p className="text-[10px] uppercase tracking-wider text-slate-500 mb-1.5">Giocatori lasciati fuori che hanno reso di più</p>
          {b.giocatori.length === 0 ? <p className="text-xs text-slate-600">Nessuno.</p> : (
            <ul className="space-y-1">
              {b.giocatori.map(p => (
                <li key={p.id} className="flex justify-between text-xs gap-2">
                  <span className="text-slate-300 truncate">{p.nome} <span className="text-slate-600">{RUOLI[p.ruolo]}</span></span>
                  <span className="font-mono text-orange-300 whitespace-nowrap">{fmt(p.bonus, 1)} <span className="text-slate-600">· {p.giornate} g.</span></span>
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
      <Nota>Bonus positivi dei giocatori in rosa con voto che non hanno concorso al punteggio: stessa definizione di "Analizza match passati".</Nota>
    </Section>
  )
}

function OttimoVsReale({ s, giornate }) {
  const f = s.fantapunteggio, e = s.effetto_risultato
  const righe = useMemo(() => giornate.filter(g => g.disponibile).map(g => ({
    giornata: g.giornata, delta: g.delta_fv, segno: g.segno, segno_best: g.segno_best,
  })), [giornate])
  return (
    <Section title="Fantapunteggio: migliore possibile vs reale" icon={Gauge}>
      <Griglia>
        <Indicatore label="Efficienza scelte" value={`${fmt(f.efficienza, 1)}%`} sub={`${fmt(f.reale, 1)} su ${fmt(f.migliore, 1)}`} tono="text-grass-300" />
        <Indicatore label="Punti lasciati" value={fmt(f.delta, 1)} sub={`${fmt(f.delta_medio, 2)} a giornata`} tono="text-orange-300" />
        <Indicatore label="Formazione ottima" value={f.giornate_ottime} sub={`giornate (${f.giornate_ottime_vinte} vinte)`} />
        <Indicatore label="Reparto più penalizzato" value={s.reparti.reparto_peggiore ?? '–'} sub="vedi reparti" />
      </Griglia>
      <Grafico altezza="h-48">
        <BarChart data={righe} margin={{ top: 8, right: 12, bottom: 0, left: -18 }}>
          <CartesianGrid stroke="#ffffff10" vertical={false} />
          <XAxis dataKey="giornata" {...ASSE} />
          <YAxis {...ASSE} />
          <Tooltip contentStyle={TOOLTIP_STYLE} labelFormatter={g => `Giornata ${g}`}
                   formatter={(v, _n, p) => [`${fmt(v, 1)} fantapunti lasciati`, `Esito ${p.payload.segno} → con la migliore ${p.payload.segno_best}`]} />
          <Bar dataKey="delta" radius={[3, 3, 0, 0]}>
            {righe.map((r, i) => <Cell key={i} fill={segnoPunti(r.segno_best) > segnoPunti(r.segno) ? COL.rosso : COL.grigio} />)}
          </Bar>
        </BarChart>
      </Grafico>
      <p className="px-4 -mt-1 pb-3 text-[11px] text-slate-500"><span className="inline-block w-2.5 h-2.5 rounded-sm align-middle mr-1" style={{ background: COL.rosso }} />barre rosse: con la formazione migliore l'esito sarebbe stato migliore</p>

      <div className="border-t border-white/5 px-4 py-3">
        <p className="text-xs font-semibold text-slate-300 mb-2">Effetto sul risultato</p>
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <Indicatore label="Punti reali" value={e.punti_reali} sub={`con la migliore: ${e.punti_con_migliore}`} />
          <Indicatore label="Punti persi" value={sgn(e.punti_persi, 0)} sub="formazione di max fantapunteggio" tono={tonoNum(-e.punti_persi)} />
          <Indicatore label="Esiti cambiati" value={e.cambiano.P_N + e.cambiano.P_V + e.cambiano.N_V} sub={`P→N ${e.cambiano.P_N} · P→V ${e.cambiano.P_V} · N→V ${e.cambiano.N_V}`} />
          <Indicatore label="Partite evitabili" value={e.partite_evitabili} sub={`fino a +${e.punti_evitabili} punti`} />
        </div>
      </div>
      <Nota>Esito rigiocato con la formazione di massimo fantapunteggio contro la formazione reale dell'avversario, con le stesse fasce gol e regole di calcolo. "Partite evitabili": almeno una formazione possibile avrebbe dato un esito migliore.</Nota>
    </Section>
  )
}

function Reparti({ s }) {
  const [misura, setMisura] = useState('fv')
  const r = s.reparti.per_reparto
  const k = x => (misura === 'fv' ? `${x}_fv` : `${x}_voto`)
  const righe = ['P', 'D', 'C', 'A'].map(n => {
    const x = r[n]
    const dC = x[`delta_coerente_${misura === 'fv' ? 'fv' : 'voto'}`], dT = x[`delta_teorico_${misura === 'fv' ? 'fv' : 'voto'}`]
    return [
      { v: n === s.reparti.reparto_peggiore ? `${n} ★` : n, cls: n === s.reparti.reparto_peggiore ? 'text-orange-300 font-bold' : 'text-slate-200' },
      fmt(x[k('reale')], 2), fmt(x[k('best')], 2), { v: sgn(dC, 2), cls: tonoNum(-dC) },
      fmt(x[k('lim')], 2), { v: sgn(dT, 2), cls: tonoNum(-dT) },
      { v: fmt(x.punti_persi, 1), cls: n === s.reparti.reparto_peggiore ? 'text-orange-300' : 'text-slate-300' },
    ]
  })
  return (
    <Section title="Media per reparto: reale vs migliore" icon={Users}
             right={<Segmentato valore={misura} onChange={setMisura} opzioni={[{ value: 'fv', label: 'Fantavoto' }, { value: 'voto', label: 'Voto' }]} />}>
      <Tabella intestazioni={['Rep.', 'Reale', 'Migl. coerente', 'Δ', 'Limite teorico', 'Δ', 'Punti fv persi']}
               allinea={['l']} righe={righe} />
      <Nota>
        «Migliore coerente»: reparto della miglior formazione con un modulo legale unico. «Limite teorico»: i migliori giocatori di ciascun reparto presi
        separatamente (stesso numero di slot del modulo schierato), senza vincolo di modulo. Punti persi = Δ teorico × slot × giornate: confrontabili tra reparti.
      </Nota>
    </Section>
  )
}

function Percentili({ s }) {
  const p = s.percentile, m = p.matrice, q = p.quadranti, fp = p.formazioni_possibili
  const celle = [['alta', `Scelte alte (≥ ${p.soglie.alta})`], ['media', 'Scelte medie'], ['bassa', `Scelte basse (< ${p.soglie.bassa})`]]
  return (
    <Section title="Percentili e risultato" icon={TrendingUp}>
      <Griglia cols="grid-cols-2 sm:grid-cols-3">
        <Indicatore label="Percentile scelte" value={fmt(p.scelte_medio, 0)} sub="su tutte le formazioni possibili" tono="text-grass-300" />
        <Indicatore label="Percentile lega" value={fmt(p.lega_medio, 0)} sub="fantapunteggio vs altre squadre" tono="text-sky-300" />
        <Indicatore label="Formazioni vincenti" value={`${fmt(fp.vincenti_pct, 0)}%`} sub={`tue vittorie: ${fmt(fp.reali_vittorie_pct, 0)}%`} />
      </Griglia>
      <Grafico altezza="h-48">
        <LineChart data={p.per_giornata} margin={{ top: 8, right: 12, bottom: 0, left: -18 }}>
          <CartesianGrid stroke="#ffffff10" vertical={false} />
          <XAxis dataKey="giornata" {...ASSE} />
          <YAxis domain={[0, 100]} {...ASSE} />
          <Tooltip contentStyle={TOOLTIP_STYLE} labelFormatter={g => `Giornata ${g}`} formatter={v => fmt(v, 0)} />
          <Legend wrapperStyle={{ fontSize: 11 }} />
          <ReferenceLine y={p.soglie.alta} stroke="#ffffff20" strokeDasharray="3 3" />
          <ReferenceLine y={p.soglie.bassa} stroke="#ffffff20" strokeDasharray="3 3" />
          <Line type="monotone" dataKey="scelte" name="Percentile scelte" stroke={COL.verde} strokeWidth={2.5} dot={{ r: 2.5 }} connectNulls />
          <Line type="monotone" dataKey="lega" name="Percentile lega" stroke={COL.azzurro} strokeWidth={2} strokeDasharray="5 3" dot={false} connectNulls />
        </LineChart>
      </Grafico>

      <div className="border-t border-white/5 px-4 py-3">
        <p className="text-xs font-semibold text-slate-300 mb-2">Qualità delle scelte × esito reale</p>
        <Tabella allinea={['l']} intestazioni={['', 'Vittorie', 'Pareggi', 'Sconfitte']}
                 righe={celle.map(([k, et]) => [et, { v: m[k].V, cls: 'text-green-400' }, { v: m[k].N, cls: 'text-yellow-400' }, { v: m[k].P, cls: 'text-red-400' }])} />
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 mt-3 text-center">
          {[
            ['Vittorie meritate', q.vittoria_meritata, 'text-green-400'], ['Vittorie fortunate', q.vittoria_fortunata, 'text-lime-300'],
            ['Sconfitte sfortunate', q.sconfitta_sfortunata, 'text-orange-300'], ['Sconfitte meritate', q.sconfitta_meritata, 'text-red-400'],
          ].map(([l, v, c]) => (
            <div key={l} className="rounded-xl bg-pitch-900 border border-white/5 py-2">
              <p className={`text-display text-xl font-bold ${c}`}>{v}</p><p className="text-[10px] uppercase tracking-wider text-slate-500">{l}</p>
            </div>
          ))}
        </div>
      </div>

      <div className="border-t border-white/5 px-4 py-3 space-y-1.5">
        <p className="text-xs font-semibold text-slate-300 mb-1">Formazioni possibili vs risultati reali</p>
        <BarraPerc label="Vincenti" valore={fp.vincenti_pct} totale={100} colore="bg-green-500" dx={`${fmt(fp.vincenti_pct, 0)}% · tu ${fmt(fp.reali_vittorie_pct, 0)}%`} />
        <BarraPerc label="Pareggianti" valore={fp.pareggianti_pct} totale={100} colore="bg-yellow-400" dx={`${fmt(fp.pareggianti_pct, 0)}% · tu ${fmt(fp.reali_pareggi_pct, 0)}%`} />
        <BarraPerc label="Perdenti" valore={fp.perdenti_pct} totale={100} colore="bg-red-500" dx={`${fmt(fp.perdenti_pct, 0)}% · tu ${fmt(fp.reali_sconfitte_pct, 0)}%`} />
      </div>
      <Nota>Percentile scelte: quota di formazioni possibili con la tua rosa che hanno una fantamedia inferiore alla schierata (stessa misura di "Analizza match passati"). Percentile lega: quante squadre hanno segnato meno di te nella giornata.</Nota>
    </Section>
  )
}

function VerdettoFormazione({ s }) {
  const v = s.verdetto
  return (
    <Section title="Verdetto sulle scelte di formazione" icon={Scale}>
      <div className="p-4 space-y-3">
        <div className="flex flex-wrap items-center gap-3">
          <BadgeVerdetto v={v} grande />
          <span className="text-xs text-slate-500">scelte {v.qualita_scelte ?? '–'} · z = {fmt(v.z, 2)}</span>
        </div>
        <p className="text-sm text-slate-300 leading-relaxed">{v.motivazione}</p>
        <div className="grid grid-cols-3 gap-2">
          <Indicatore label="Punti reali" value={v.punti_reali} />
          <Indicatore label="Punti attesi" value={fmt(v.punti_attesi, 1)} sub="dal tuo fantapunteggio" />
          <Indicatore label="Scarto" value={sgn(v.scarto_punti, 1)} tono={tonoNum(v.scarto_punti)} />
        </div>
        <Grafico altezza="h-40">
          <BarChart data={v.per_giornata} margin={{ top: 4, right: 12, bottom: 0, left: -18 }}>
            <CartesianGrid stroke="#ffffff10" vertical={false} />
            <XAxis dataKey="giornata" {...ASSE} /><YAxis {...ASSE} />
            <ReferenceLine y={0} stroke="#ffffff30" />
            <Tooltip contentStyle={TOOLTIP_STYLE} labelFormatter={g => `Giornata ${g}`} formatter={x => [sgn(x, 2), 'Punti reali − attesi']} />
            <Bar dataKey="scarto" radius={[3, 3, 0, 0]}>
              {v.per_giornata.map((r, i) => <Cell key={i} fill={(r.scarto ?? 0) >= 0 ? COL.verde : COL.rosso} />)}
            </Bar>
          </BarChart>
        </Grafico>
      </div>
      <Nota>
        Punti attesi = punti medi che il fantapunteggio realizzato otterrebbe contro tutte le altre squadre della giornata (stesso modello della pagina «Fortuna del calendario»).
        Scarto positivo: risultato migliore di quanto il punteggio meritasse (fortunato). z = scarto / deviazione standard; livelli a soglie 0,5 e 1,5.
      </Nota>
    </Section>
  )
}

// ════════════════════════════════════════════════════════════
// 2. SCELTE DI MERCATO
// ════════════════════════════════════════════════════════════

function ClasseBadge({ c }) {
  const m = { positivo: 'text-green-400', negativo: 'text-red-400', neutro: 'text-slate-400' }
  return <span className={m[c]}>{c}</span>
}

function Mercato({ d }) {
  const [vista, setVista] = useState('T')
  const s = d.sintesi
  const elenco = d.giocatori.filter(g => vista === 'T' || RUOLI[g.ruolo] === vista)
  const ruoli = ['P', 'D', 'C', 'A']
  return (<>
    <Section title="Indice di rendimento" icon={ShoppingCart} right={`${s.giocatori} giocatori · ${s.crediti} crediti`}>
      <Griglia>
        <Indicatore label="Positivi" value={s.positivi} tono="text-green-400" />
        <Indicatore label="Negativi" value={s.negativi} sub={`${s.neutri} neutri`} tono="text-red-400" />
        <Indicatore label="Crediti in negativo" value={`${fmt(s.crediti_negativi_pct, 0)}%`} sub={`${s.crediti_negativi} crediti`} tono="text-orange-300" />
        <Indicatore label="Scarto / 10 crediti" value={sgn(s.scarto_per_10_crediti, 2)} sub={`${s.posizione_lega}° su ${s.squadre} in lega`} tono={tonoNum(s.scarto_per_10_crediti)} />
      </Griglia>
      <div className="px-4 pb-3 flex flex-wrap gap-2 items-center">
        <Segmentato valore={vista} onChange={setVista} opzioni={[{ value: 'T', label: 'Squadra' }, ...ruoli.map(r => ({ value: r, label: r }))]} />
        <span className="text-[11px] text-slate-500">filtra la tabella giocatori per ruolo</span>
      </div>
      <Tabella allinea={['l']} intestazioni={['Rep.', 'Crediti', 'Budget', 'Lega', '+ / −', 'Crediti in neg.', 'Scarto', 'Scarto/10cr']}
               righe={ruoli.map(r => {
                 const x = d.per_ruolo[r]
                 const sovra = x.quota_budget_pct - (x.quota_lega_pct ?? x.quota_budget_pct)
                 return [
                   { v: r, cls: vista === r ? 'text-grass-300 font-bold' : 'text-slate-200' }, x.crediti,
                   { v: `${fmt(x.quota_budget_pct, 0)}%`, cls: sovra > 3 ? 'text-orange-300' : 'text-slate-300' },
                   `${fmt(x.quota_lega_pct, 0)}%`, `${x.positivi} / ${x.negativi}`,
                   `${fmt(x.crediti_negativi_pct, 0)}%`, { v: sgn(x.scarto, 1), cls: tonoNum(x.scarto) }, { v: sgn(x.scarto_per_10_crediti, 2), cls: tonoNum(x.scarto_per_10_crediti) },
                 ]
               })} />
      <Nota>
        Indice = bonus netti prodotti dal giocatore mentre era in rosa meno quelli attesi dai crediti spesi (mediana di lega per ruolo, per credito e per giornata in rosa).
        «Budget» = quota dei crediti investita nel ruolo, «Lega» = quota media delle squadre: un errore pesa di più dove si è investito di più.
        Con mediane vicine a zero un quoziente non è definito: l'indice è lo scarto in punti bonus (&gt; 0 positivo, &lt; 0 negativo).
      </Nota>
    </Section>

    <Section title={vista === 'T' ? 'Giocatori della rosa' : `Giocatori · ${vista}`} icon={Users}>
      <Tabella allinea={['l']} vuoto="Nessun giocatore con prezzo noto."
               intestazioni={['Giocatore', 'Rep.', 'Cr.', 'Pres./G', 'Bonus', 'Atteso', 'Scarto', '']}
               righe={elenco.map(g => [
                 { v: g.nome + (g.attuale ? '' : ' (ceduto)'), cls: 'text-slate-200' }, RUOLI[g.ruolo], g.crediti, `${g.presenze}/${g.g_rosa}`,
                 fmt(g.bonus, 1), fmt(g.atteso, 1), { v: sgn(g.scarto, 1), cls: tonoNum(g.scarto) }, { v: <ClasseBadge c={g.classe} />, cls: '' },
               ])} />
    </Section>

    <Tribuna t={d.tribuna} />
  </>)
}

function Tribuna({ t }) {
  const righe = t.per_giornata
  return (
    <Section title="Giocatori in tribuna (senza voto)" icon={Armchair}>
      <Griglia>
        <Indicatore label="In tribuna a giornata" value={fmt(t.media_tribuna, 1)} sub={`media lega ${fmt(t.media_lega, 1)}`} tono={t.media_lega !== null && t.media_tribuna > t.media_lega ? 'text-orange-300' : 'text-white'} />
        <Indicatore label="% della rosa" value={`${fmt(t.perc_rosa, 0)}%`} />
        <Indicatore label="Crediti dormienti" value={fmt(t.crediti_dormienti_medi, 0)} sub={`${fmt(t.crediti_dormienti_pct, 0)}% dei crediti`} tono="text-orange-300" />
        <Indicatore label="Titolari senza voto" value={fmt(t.titolari_senza_voto_medi, 1)} sub="a giornata" />
      </Griglia>
      <Grafico altezza="h-44">
        <ComposedChart data={righe} margin={{ top: 8, right: 12, bottom: 0, left: -18 }}>
          <CartesianGrid stroke="#ffffff10" vertical={false} />
          <XAxis dataKey="giornata" {...ASSE} /><YAxis allowDecimals={false} {...ASSE} />
          <Tooltip contentStyle={TOOLTIP_STYLE} labelFormatter={g => `Giornata ${g}`} />
          <Legend wrapperStyle={{ fontSize: 11 }} />
          <Bar dataKey="tribuna" name="Tua squadra" fill={COL.giallo} radius={[3, 3, 0, 0]} />
          <Line type="monotone" dataKey="lega_media" name="Media altre squadre" stroke={COL.azzurro} strokeWidth={2} dot={false} connectNulls />
        </ComposedChart>
      </Grafico>
      <div className="px-4 pb-3 grid grid-cols-4 gap-2 text-center">
        {Object.entries(t.per_ruolo_medio).map(([r, v]) => (
          <div key={r} className="rounded-xl bg-pitch-900 border border-white/5 py-1.5"><p className="text-display font-bold text-slate-200">{fmt(v, 1)}</p><p className="text-[10px] uppercase tracking-wider text-slate-500">{r} a giornata</p></div>
        ))}
      </div>
      <Tabella allinea={['l']} vuoto="Nessun giocatore in tribuna." intestazioni={['Giocatore', 'Rep.', 'Crediti', 'In tribuna', '%']}
               righe={t.giocatori.map(g => [{ v: g.nome, cls: 'text-slate-200' }, RUOLI[g.ruolo], g.crediti, `${g.tribuna}/${g.in_rosa}`, `${fmt(g.perc, 0)}%`])} />
      <Nota>{t.nota} Ordine: giornate in tribuna × crediti spesi.</Nota>
    </Section>
  )
}

// ════════════════════════════════════════════════════════════
// 3. AVVERSARI DI GIORNATA
// ════════════════════════════════════════════════════════════

function Avversari({ d, soglia, setSoglia }) {
  const e = d.eventi, sin = e.sintesi, sc = d.scarti, sens = sc.sensibilita
  return (<>
    <Section title="Catalogo eventi" icon={Swords} right={`raro = frequenza ≤ ${d.soglia_rarita_pct}%`}>
      <div className="px-4 pt-3 flex flex-wrap items-center gap-2">
        <span className="text-[11px] text-slate-500">Soglia di rarità</span>
        <Segmentato valore={soglia} onChange={setSoglia} opzioni={[5, 10, 15, 20].map(v => ({ value: v, label: `${v}%` }))} />
      </div>
      <Tabella allinea={['l', 'l']} vuoto="Catalogo vuoto."
               intestazioni={['Evento', 'Ruolo', 'Frequenza', 'Lega', 'Tuoi', 'Avvers.', 'Saldo']}
               righe={e.catalogo.map(c => [
                 { v: <span>{c.label}{c.raro && <span className="ml-1.5 text-[9px] uppercase text-gold-300 border border-gold-500/40 rounded px-1">raro</span>}</span>, cls: c.raro ? 'text-slate-100' : 'text-slate-500' },
                 { v: c.ruoli ? c.ruoli.map(r => RUOLI[r]).join('') : 'Tutti', cls: 'text-slate-400' },
                 { v: c.tasso_pct === null ? '–' : `${fmt(c.tasso_pct, 1)}%`, cls: c.raro ? 'text-gold-300' : 'text-slate-400' },
                 `${c.occorrenze}/${c.presenze}`, c.miei, c.avversari, { v: sgn(c.saldo_punti, 1), cls: tonoNum(c.saldo_punti) },
               ])} />
      <Nota>La rarità è la frequenza empirica dell'evento in tutta la lega (occorrenze / presenze dei ruoli interessati nelle giornate chiuse). «Tuoi» = eventi rari dei tuoi giocatori, «Avvers.» = dei giocatori avversari nella giornata. Il catalogo si estende aggiungendo una voce in backend/lib/FortunaSquadra.php (fs_catalogo_eventi).</Nota>
    </Section>

    <Section title="Eventi rari: saldo sulle tue partite" icon={Sparkles}>
      <Griglia>
        <Indicatore label="A favore" value={sin.a_favore} tono="text-green-400" />
        <Indicatore label="Contro" value={sin.contro} tono="text-red-400" />
        <Indicatore label="Saldo punti" value={sgn(sin.saldo_punti, 1)} sub="fantapunti" tono={tonoNum(sin.saldo_punti)} />
        <Indicatore label="Partite decise" value={sin.partite_decise} sub={`${sgn(sin.punti_classifica_da_eventi, 0)} punti classifica`} tono={tonoNum(sin.punti_classifica_da_eventi)} />
      </Griglia>
      <div className="px-4 pb-3 flex items-center gap-3"><BadgeVerdetto v={sin.verdetto} /><span className="text-xs text-slate-500">z = {fmt(sin.verdetto.z, 2)}</span></div>
      {sin.giornate_anomale.length > 0 && (
        <div className="border-t border-white/5">
          <p className="px-4 pt-3 text-[10px] uppercase tracking-wider text-slate-500">Giornate più anomale</p>
          <Tabella allinea={['l', 'l']} intestazioni={['G.', 'Avversario', 'Eventi', 'Saldo', 'Esito', 'Senza eventi']}
                   righe={sin.giornate_anomale.map(g => [g.giornata, g.avversario, g.eventi, { v: sgn(g.saldo, 1), cls: tonoNum(g.saldo) },
                     { v: g.esito, cls: SEGNO[g.esito]?.cls }, { v: g.esito_senza, cls: SEGNO[g.esito_senza]?.cls }])} />
        </div>
      )}
      <div className="border-t border-white/5">
        <p className="px-4 pt-3 text-[10px] uppercase tracking-wider text-slate-500">Tutti gli eventi rari</p>
        <Tabella allinea={['l', 'l', 'l', 'l']} vuoto="Nessun evento raro nelle tue partite."
                 intestazioni={['G.', 'Lato', 'Giocatore', 'Evento', 'Effetto']}
                 righe={e.istanze.map(i => [i.giornata, i.lato === 'mia' ? 'tuo' : i.avversario, `${i.giocatore} (${RUOLI[i.ruolo]})`, i.label, { v: sgn(i.effetto, 1), cls: tonoNum(i.effetto) }])} />
      </div>
      <Nota>Effetto = punti che l'evento vale per te: + per i bonus dei tuoi giocatori e per i malus dei giocatori avversari, − nel caso opposto. «Senza eventi»: esito ricalcolato togliendo gli eventi rari a entrambe le squadre (stime sui totali finali). Il verdetto assume che gli eventi vadano a favore o contro con pari probabilità.</Nota>
    </Section>

    <Section title="Incidenza degli scarti minimi" icon={Scale}>
      <Tabella intestazioni={['Scarto ≤', 'Partite', 'V', 'N', 'P', 'Punti', 'Attesi', 'Scarto']}
               righe={sc.per_scarto.map(r => [`${r.soglia} pt`, r.partite, r.vinte, r.pareggiate, r.perse, r.punti, fmt(r.punti_attesi, 1), { v: sgn(r.scarto_punti, 1), cls: tonoNum(r.scarto_punti) }])} />
      <Griglia cols="grid-cols-2 sm:grid-cols-4">
        <Indicatore label={`Ribaltabili con ±${sens.shift} pt`} value={sens.partite_sensibili} sub={`${sens.partite_vicine_soglia} vicine a una soglia gol`} />
        <Indicatore label="Punti guadagnati" value={sens.punti_guadagnati} sub="se il tuo punteggio fosse 1 pt peggio" tono="text-green-400" />
        <Indicatore label="Punti persi" value={sens.punti_persi} sub="se 1 pt meglio" tono="text-red-400" />
        <Indicatore label="Saldo" value={sgn(sens.saldo_punti, 0)} tono={tonoNum(sens.saldo_punti)} />
      </Griglia>
      <div className="px-4 pb-3 flex items-center gap-3"><BadgeVerdetto v={sc.verdetto} /><span className="text-xs text-slate-500">z = {fmt(sc.verdetto.z, 2)}</span></div>
      {sens.dettaglio.length > 0 && (
        <Tabella allinea={['l', 'l']} intestazioni={['G.', 'Avversario', 'Tu', 'Avv.', 'Esito', 'Guad.', 'Persi']}
                 righe={sens.dettaglio.map(x => [x.giornata, x.avversario, fmt(x.ftotale, 1), fmt(x.ftotale_a, 1), { v: x.segno, cls: SEGNO[x.segno]?.cls }, x.guadagnati, x.persi])} />
      )}
      <Nota>
        Punti attesi di una partita a scarto minimo: 1,5 (1 con pareggio quando la regola correttiva lo impone, in proporzione alla frequenza di pareggi in lega a quello scarto).
        «Ribaltabili»: partite in cui ±1 fantapunto a te o all'avversario cambia l'esito, calcolato con le fasce gol e le regole correttive di stagione
        (soglie gol: {sc.soglie_gol.join(', ')}).
      </Nota>
    </Section>
  </>)
}

// ════════════════════════════════════════════════════════════
// 4. CALENDARIO GLOBALE
// ════════════════════════════════════════════════════════════

function Calendario({ d }) {
  const f = d.fortuna, fa = d.forza_avversari, r = d.residuo, v = d.verdetto
  return (<>
    <Section title="Fortuna del calendario" icon={CalendarDays} right={`${d.giornate} partite · ${f.simulazioni} simulazioni`}>
      <div className="p-4 space-y-3">
        <div className="flex flex-wrap items-center gap-3"><BadgeVerdetto v={v} grande /><span className="text-xs text-slate-500">z = {fmt(f.z, 2)}</span></div>
        <p className="text-sm text-slate-300 leading-relaxed">{v.motivazione}</p>
      </div>
      <Griglia>
        <Indicatore label="Punti reali" value={f.punti_reali} />
        <Indicatore label="Punti attesi" value={fmt(f.punti_attesi, 1)} sub="media di tutti i calendari" />
        <Indicatore label="Fortuna" value={sgn(f.fortuna, 1)} tono={tonoNum(f.fortuna)} />
        <Indicatore label="Posizione" value={`${f.posizione_reale}°`} sub={`senza fortuna: ${f.posizione_senza_fortuna}°`} />
      </Griglia>
      <Grafico altezza="h-52">
        <ComposedChart data={d.andamento} margin={{ top: 8, right: 12, bottom: 0, left: -12 }}>
          <CartesianGrid stroke="#ffffff10" vertical={false} />
          <XAxis dataKey="giornata" {...ASSE} /><YAxis {...ASSE} />
          <Tooltip contentStyle={TOOLTIP_STYLE} labelFormatter={g => `Giornata ${g}`} />
          <Legend wrapperStyle={{ fontSize: 11 }} />
          <ReferenceLine y={0} stroke="#ffffff30" />
          <Line type="monotone" dataKey="cum_reali" name="Punti reali (cum.)" stroke={COL.verde} strokeWidth={2.5} dot={false} />
          <Line type="monotone" dataKey="cum_attesi" name="Attesi all-play (cum.)" stroke={COL.giallo} strokeWidth={2} strokeDasharray="5 3" dot={false} />
          <Bar dataKey="cum_scarto" name="Scarto cumulato" fill={COL.azzurro} opacity={0.5} radius={[2, 2, 0, 0]} />
        </ComposedChart>
      </Grafico>
      <div className="px-4 pb-3 grid grid-cols-3 gap-2">
        <Indicatore label="Fortuna all-play" value={sgn(f.fortuna_all_play, 1)} sub="giornata per giornata" tono={tonoNum(f.fortuna_all_play)} />
        <Indicatore label="Titolo" value={f.prob_titolo === null ? '–' : `${fmt(f.prob_titolo * 100, 0)}%`} sub="con calendari casuali" />
        <Indicatore label="Ultimo posto" value={f.prob_ultimo === null ? '–' : `${fmt(f.prob_ultimo * 100, 0)}%`} sub="con calendari casuali" />
      </div>
      <Nota>
        Stessa misura della pagina «Fortuna del calendario» (permutazioni delle avversarie e simulazione Monte Carlo): punti reali − punti medi su tutti i calendari possibili.
        La linea «all-play» confronta invece, giornata per giornata, il tuo punteggio con quello di tutte le altre squadre.
        {f.verifica && f.verifica.partite > 0 && ` Verifica di coerenza del modello: ${f.verifica.coerenti}/${f.verifica.partite} partite riprodotte.`}
      </Nota>
    </Section>

    <Section title="Forza degli avversari in giornata" icon={TrendingUp}>
      <Griglia cols="grid-cols-2 sm:grid-cols-4">
        <Indicatore label="Scarto medio" value={sgn(fa.delta_medio, 1)} sub="fantapunti avv. vs loro media" tono={tonoNum(-(fa.delta_medio ?? 0))} />
        <Indicatore label="In forma" value={fa.avversari_sopra_media} sub="sopra la propria media" tono="text-red-400" />
        <Indicatore label="In calo" value={fa.avversari_sotto_media} sub="sotto la propria media" tono="text-green-400" />
        <Indicatore label="Classifica" value={`${fa.posizione_avversari_piu_in_forma ?? '–'}°`} sub={`su ${fa.squadre} (1° = più sfortunata)`} />
      </Griglia>
      <div className="px-4 pb-3 flex items-center gap-3"><BadgeVerdetto v={fa.verdetto} /><span className="text-xs text-slate-500">z = {fmt(fa.verdetto.z, 2)}</span></div>
      <Grafico altezza="h-44">
        <BarChart data={fa.per_giornata} margin={{ top: 4, right: 12, bottom: 0, left: -18 }}>
          <CartesianGrid stroke="#ffffff10" vertical={false} />
          <XAxis dataKey="giornata" {...ASSE} /><YAxis {...ASSE} />
          <ReferenceLine y={0} stroke="#ffffff30" />
          <Tooltip contentStyle={TOOLTIP_STYLE} labelFormatter={g => `Giornata ${g}`}
                   formatter={(x, _n, p) => [sgn(x, 1), `${p.payload.avversario}: ${fmt(p.payload.ftotale_a, 1)} contro media ${fmt(p.payload.media_avversaria, 1)}`]} />
          <Bar dataKey="delta" radius={[3, 3, 0, 0]}>{fa.per_giornata.map((x, i) => <Cell key={i} fill={x.delta > 0 ? COL.rosso : COL.verde} />)}</Bar>
        </BarChart>
      </Grafico>
      <Nota>Barre rosse: l'avversaria ha fatto più della propria media stagionale (sfortuna); verdi: meno (fortuna). Deviazione standard dei fantapunti in lega: {fmt(fa.dev_std_fantapunti, 1)}.</Nota>
    </Section>

    <Section title="Calendario residuo" icon={CalendarDays} right={r.disponibile ? `${r.partite} partite` : null}>
      {!r.disponibile ? <Vuoto>Nessuna partita residua in calendario.</Vuoto> : (<>
        <Griglia cols="grid-cols-2 sm:grid-cols-4">
          <Indicatore label="Forza media avversari" value={fmt(r.forza_media, 1)} sub={`media lega ${fmt(r.forza_media_lega, 1)}`} />
          <Indicatore label="Differenza" value={sgn(r.delta, 1)} sub="fantapunti medi" tono={tonoNum(-r.delta)} />
          <Indicatore label="Difficoltà" value={`${r.posizione_difficolta}°`} sub={`su ${r.squadre} (1° = più duro)`} />
          <Indicatore label="Giudizio" value={r.giudizio ?? '–'} tono={r.giudizio === 'favorevole' ? 'text-green-400' : r.giudizio === 'sfavorevole' ? 'text-red-400' : 'text-slate-300'} />
        </Griglia>
        <div className="px-4 pb-3 flex items-center gap-3"><BadgeVerdetto v={r.verdetto} /><span className="text-xs text-slate-500">z = {fmt(r.verdetto.z, 2)} (positivo = calendario favorevole)</span></div>
        <Tabella allinea={['l', 'l', 'l']} intestazioni={['G.', 'Avversario', 'Campo', 'Forza']}
                 righe={r.partite_residue.map(p => [p.giornata, p.avversario, p.casa ? 'casa' : 'trasferta', { v: fmt(p.forza, 1), cls: p.forza > r.forza_media_lega ? 'text-red-400' : 'text-green-400' }])} />
        <Nota>Forza = fantapunti medi di stagione dell'avversaria. Il confronto è con la forza media degli avversari rimasti a tutte le altre squadre.</Nota>
      </>)}
    </Section>
  </>)
}

// ════════════════════════════════════════════════════════════
// Sintesi in testa
// ════════════════════════════════════════════════════════════

function Sintesi({ f, m, a, c }) {
  const voci = [
    { t: 'Formazione', v: f?.sintesi?.verdetto, sub: f?.sintesi?.fantapunteggio ? `efficienza ${fmt(f.sintesi.fantapunteggio.efficienza, 0)}%` : null },
    { t: 'Mercato', v: null, sub: m?.sintesi ? `${m.sintesi.posizione_lega}° su ${m.sintesi.squadre} per rendimento` : null,
      extra: m?.sintesi ? `${m.sintesi.positivi} positivi · ${m.sintesi.negativi} negativi` : null },
    { t: 'Avversari', v: a?.eventi?.sintesi?.verdetto, sub: a?.scarti ? `scarti minimi: ${a.scarti.verdetto.etichetta.toLowerCase()}` : null },
    { t: 'Calendario', v: c?.verdetto, sub: c?.fortuna ? `${sgn(c.fortuna.fortuna, 1)} punti` : null },
  ]
  return (
    <div className="grid grid-cols-2 lg:grid-cols-4 gap-2">
      {voci.map(x => (
        <div key={x.t} className="card px-3 py-3 space-y-1.5">
          <p className="text-[10px] uppercase tracking-widest text-slate-500">{x.t}</p>
          {x.v ? <BadgeVerdetto v={x.v} /> : <p className="text-sm font-semibold text-slate-300">{x.extra ?? '…'}</p>}
          <p className="text-[11px] text-slate-500 min-h-[1rem]">{x.sub ?? ''}</p>
        </div>
      ))}
    </div>
  )
}

// ════════════════════════════════════════════════════════════
// Area
// ════════════════════════════════════════════════════════════

export default function AreaFortuna({ stagione, idSquadra }) {
  const [soglia, setSoglia] = useState(10)
  const formazione = useFormazione(stagione, idSquadra)
  const mercato    = useFetch(() => getDashboardFortuna(stagione, idSquadra, 'mercato'), [stagione, idSquadra])
  const avversari  = useFetch(() => getDashboardFortuna(stagione, idSquadra, 'avversari', soglia), [stagione, idSquadra, soglia])
  const calendario = useFetch(() => getDashboardFortuna(stagione, idSquadra, 'calendario'), [stagione, idSquadra])

  const parziale = formazione.data && formazione.data.completo === false
  const progresso = parziale && (
    <div className="card px-4 py-3 text-xs text-slate-400 space-y-1.5">
      <div className="flex justify-between"><span>Calcolo delle formazioni possibili{formazione.loading ? '…' : ' interrotto'}</span>
        <span className="font-mono">{formazione.data.giornate_calcolate}/{formazione.data.giornate_totali} giornate</span></div>
      <div className="h-1.5 rounded-full bg-pitch-800 overflow-hidden"><div className="h-full bg-grass-500 transition-all" style={{ width: `${(formazione.data.giornate_calcolate / Math.max(1, formazione.data.giornate_totali)) * 100}%` }} /></div>
      {!formazione.loading && <button type="button" className="text-grass-300 hover:text-white" onClick={formazione.refetch}>Riprendi il calcolo</button>}
    </div>
  )

  return (
    <div className="space-y-8">
      <Sintesi f={formazione.data} m={mercato.data} a={avversari.data} c={calendario.data} />
      <p className="text-[11px] text-slate-500 -mt-5 px-1">
        Base di calcolo: tutte le giornate chiuse del campionato. Le valutazioni sono ex-post (voti reali): «migliore possibile» significa col senno di poi.
      </p>

      <Blocco id="fort-formazione" titolo="Scelte di formazione" icona={ListChecks} fetch={formazione} progresso={progresso}>
        {d => d.sintesi.n_analizzate === 0 ? (
          <Section title="Scelte di formazione" icon={ListChecks}><Vuoto>Nessuna giornata analizzabile.{d.sintesi.non_analizzabili?.[0]?.motivo ? ` ${d.sintesi.non_analizzabili[0].motivo}` : ''}</Vuoto></Section>
        ) : (<>
          <BonusPersi s={d.sintesi} />
          <OttimoVsReale s={d.sintesi} giornate={d.giornate} />
          <Reparti s={d.sintesi} />
          <Percentili s={d.sintesi} />
          <VerdettoFormazione s={d.sintesi} />
          {d.sintesi.non_analizzabili?.length > 0 && (
            <p className="text-[11px] text-slate-600 px-1">Giornate non analizzabili: {d.sintesi.non_analizzabili.map(g => g.giornata).join(', ')} (voti o formazioni mancanti).</p>
          )}
        </>)}
      </Blocco>

      <Blocco id="fort-mercato" titolo="Scelte di mercato" icona={ShoppingCart} fetch={mercato}>
        {d => <Mercato d={d} />}
      </Blocco>

      <Blocco id="fort-avversari" titolo="Avversari di giornata" icona={Swords} fetch={avversari}>
        {d => <Avversari d={d} soglia={soglia} setSoglia={setSoglia} />}
      </Blocco>

      <Blocco id="fort-calendario" titolo="Calendario globale" icona={CalendarDays} fetch={calendario}>
        {d => <Calendario d={d} />}
      </Blocco>
    </div>
  )
}
