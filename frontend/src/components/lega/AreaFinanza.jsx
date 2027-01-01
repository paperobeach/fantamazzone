// ============================================================
// Dashboard lega > Analisi finanziaria.
//   Bilancio    situazione a oggi di tutte le squadre: quote, premi, saldo
//   Andamento   saldo cumulato stagione per stagione (squadra scelta in evidenza,
//               le altre in grigio) e risultato di ogni singola stagione
// Importi e regole: backend/lib/AnalisiFinanziaria.php.
// ============================================================
import { useMemo, useState } from 'react'
import {
  ResponsiveContainer, LineChart, Line, BarChart, Bar, Cell, XAxis, YAxis, CartesianGrid, Tooltip, ReferenceLine,
} from 'recharts'
import { AlertTriangle, ChevronRight, Euro, LineChart as IconaAndamento, Scale } from 'lucide-react'
import { useApp } from '../../context/AppContext'
import { useFetch } from '../../hooks/useFetch'
import { getAnalisiFinanziaria } from '../../api/client'
import { LoadingState, ErrorState, EmptyState, Select } from '../ui'
import TeamLogo from '../TeamLogo'
import { Section, Indicatore } from '../dashboard/shared'
import { GraficoZoom, asse } from '../dashboard/GraficiUtil'
import { stagioneLabel } from './AreaRecord'

/** Sezioni della barra di navigazione fissa del tab (id = elemento con classe sezione-scroll). */
export const SEZIONI_FINANZA = [
  { id: 'fin-bilancio',  label: 'Bilancio' },
  { id: 'fin-andamento', label: 'Andamento' },
]

const POSITIVO = '#22c55e'
const NEGATIVO = '#ef4444'
const ALTRE = '#334155'
const PREMI = { primo: '1° posto', secondo: '2° posto', champions: 'Champions' }

const numero = v => Math.abs(v).toLocaleString('it-IT', { useGrouping: 'always' })
const euro = v => `${v < 0 ? '−' : ''}${numero(v)} €`
const conSegno = v => `${v > 0 ? '+' : v < 0 ? '−' : ''}${numero(v)} €`
const tono = v => (v > 0 ? 'text-green-400' : v < 0 ? 'text-red-400' : 'text-slate-300')
const breve = s => `${String(s).slice(-2)}/${String(s + 1).slice(-2)}`
const elencoPremi = premi => premi.map(p => PREMI[p]).join(' + ')

// ── Bilancio (situazione a oggi) ─────────────────────────────

/** Barra divergente: lo zero è al centro, attivo a destra e passivo a sinistra. */
function BarraSaldo({ v, max }) {
  const w = max > 0 ? (Math.abs(v) / max) * 50 : 0
  return (
    <div className="relative h-2.5 w-full" aria-hidden>
      <div className="absolute inset-y-0 left-1/2 w-px bg-white/20" />
      <div className={`absolute inset-y-0 ${v >= 0 ? 'left-1/2 rounded-r' : 'right-1/2 rounded-l'}`}
           style={{ width: `${w}%`, backgroundColor: v >= 0 ? POSITIVO : NEGATIVO }} />
    </div>
  )
}

function Nome({ s }) {
  return (
    <span className="flex items-center gap-2 min-w-0">
      <span className="flex-shrink-0 max-w-[3.25rem]"><TeamLogo logo={s.logo} nome={s.nome} size="xs" /></span>
      <span className="truncate text-slate-200">{s.nome}</span>
      {!s.attiva && <span className="flex-shrink-0 text-[10px] text-slate-600">ex</span>}
    </span>
  )
}

function Bilancio({ data, scelta, onScegli }) {
  const { squadre, importi } = data
  const max = Math.max(...squadre.map(s => Math.abs(s.saldo)))
  const premio = (s, k) => (s.premi[k] ? <>{euro(s.premi[k] * importi[k])} <span className="text-slate-600">×{s.premi[k]}</span></> : <span className="text-slate-700">–</span>)
  return (
    <>
      {/* Schermi larghi: tabella completa */}
      <div className="hidden xl:block overflow-x-auto">
        <table className="fanta-table">
          <thead>
            <tr>
              <th>Squadra</th><th className="!text-right">Quote</th><th className="!text-right">1° posto</th><th className="!text-right">2° posto</th>
              <th className="!text-right">Champions</th><th className="!text-right">Premi</th><th className="w-1/5" aria-label="Saldo, grafico" /><th className="!text-right">Saldo</th>
            </tr>
          </thead>
          <tbody>
            {squadre.map(s => (
              <tr key={s.chiave} onClick={() => onScegli(s.chiave)} className={`cursor-pointer ${s.chiave === scelta ? '!bg-white/[0.05]' : ''}`}>
                <td className="max-w-[14rem]"><button type="button" className="max-w-full text-left" aria-label={`Mostra l'andamento di ${s.nome}`}><Nome s={s} /></button></td>
                <td className="text-right font-mono text-slate-400 whitespace-nowrap">{euro(-s.uscite)} <span className="text-slate-600">×{s.stagioni}</span></td>
                {Object.keys(PREMI).map(k => <td key={k} className="text-right font-mono text-slate-300 whitespace-nowrap">{premio(s, k)}</td>)}
                <td className="text-right font-mono text-slate-200 whitespace-nowrap">{euro(s.entrate)}</td>
                <td><BarraSaldo v={s.saldo} max={max} /></td>
                <td className={`text-right font-mono font-bold whitespace-nowrap ${tono(s.saldo)}`}>{conSegno(s.saldo)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {/* Schermi stretti: una scheda per squadra */}
      <ul className="xl:hidden">
        {squadre.map(s => (
          <li key={s.chiave} className="border-b border-white/[0.04] last:border-0">
            <button type="button" onClick={() => onScegli(s.chiave)} aria-label={`${s.nome}, saldo ${conSegno(s.saldo)}: mostra l'andamento`}
                    className={`w-full text-left px-4 py-3 space-y-2 ${s.chiave === scelta ? 'bg-white/[0.05]' : ''}`}>
              <span className="flex items-center gap-2 text-sm">
                <span className="flex-1 min-w-0"><Nome s={s} /></span>
                <span className={`font-mono font-bold flex-shrink-0 ${tono(s.saldo)}`}>{conSegno(s.saldo)}</span>
                <ChevronRight className="w-3.5 h-3.5 text-slate-600 flex-shrink-0" />
              </span>
              <BarraSaldo v={s.saldo} max={max} />
              <span className="flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] font-mono text-slate-500">
                <span>quote {euro(-s.uscite)} (×{s.stagioni})</span>
                <span>premi {euro(s.entrate)}</span>
                {Object.entries(PREMI).filter(([k]) => s.premi[k] > 0).map(([k, l]) => <span key={k}>{l} ×{s.premi[k]}</span>)}
              </span>
            </button>
          </li>
        ))}
      </ul>
    </>
  )
}

// ── Andamento ────────────────────────────────────────────────

function Riquadro({ active, payload, nome }) {
  const p = active && payload?.length ? payload[0].payload : null
  if (!p?.sel) return null
  const { sel } = p
  return (
    <div className="rounded-lg border border-white/10 bg-pitch-950/95 px-3 py-2 text-xs space-y-0.5 shadow-xl">
      <p className="font-semibold text-slate-200">{nome} · {stagioneLabel(sel.stagione)}</p>
      <p className="font-mono text-slate-400">quota {euro(-sel.quota)}</p>
      <p className="font-mono text-slate-400">premi {euro(sel.entrate)}{sel.premi.length > 0 && ` (${elencoPremi(sel.premi)})`}</p>
      <p className="font-mono text-slate-200">stagione {conSegno(sel.netto)}</p>
      <p className="font-mono font-bold text-white">saldo {conSegno(sel.saldo)}</p>
    </div>
  )
}

function Andamento({ data, squadra }) {
  const { squadre } = data

  // Ogni squadra ha una linea dalla prima all'ultima stagione disputata
  const righe = useMemo(() => {
    const limiti = Object.fromEntries(squadre.map(s => {
      const st = s.andamento.filter(a => a.iscritta || a.premi.length).map(a => a.stagione)
      return [s.chiave, [Math.min(...st), Math.max(...st)]]
    }))
    return data.stagioni.map((st, i) => {
      const r = { stagione: st, etichetta: breve(st), sel: null }
      squadre.forEach(s => {
        const [da, a] = limiti[s.chiave]
        if (st < da || st > a) return
        r[s.chiave] = s.andamento[i].saldo
        if (s.chiave === squadra.chiave) { r.sel = s.andamento[i]; r.netto = s.andamento[i].netto }
      })
      return r
    })
  }, [data, squadre, squadra])

  const disputate = squadra.andamento.filter(a => a.iscritta || a.premi.length)
  const assi = zoom => ({
    x: <XAxis dataKey="etichetta" {...asse(zoom)} tickLine={false} axisLine={false} minTickGap={12} />,
    y: <YAxis {...asse(zoom)} width={54} tickLine={false} axisLine={false} tickFormatter={v => `${v < 0 ? '−' : ''}${numero(v)}`} />,
    griglia: <CartesianGrid stroke="rgba(255,255,255,0.06)" vertical={false} />,
    zero: <ReferenceLine y={0} stroke="#64748b" />,
  })

  return (
    <>
      <div className="px-4 pt-4 grid grid-cols-2 sm:grid-cols-4 gap-2">
        <Indicatore label="Saldo" value={conSegno(squadra.saldo)} tono={tono(squadra.saldo)} />
        <Indicatore label="Quote versate" value={euro(squadra.uscite)} sub={`${squadra.stagioni} stagioni`} />
        <Indicatore label="Premi incassati" value={euro(squadra.entrate)} />
        <Indicatore label="Stagioni in attivo" value={`${disputate.filter(a => a.netto > 0).length} / ${disputate.length}`} />
      </div>

      <h3 className="px-4 pt-5 text-xs uppercase tracking-widest text-slate-500">Saldo cumulato (€)</h3>
      <GraficoZoom titolo={`Saldo cumulato · ${squadra.nome}`} altezza="h-72"
        legenda={
          <p className="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-400">
            <span className="inline-flex items-center gap-1.5"><span className="w-4 border-t-2" style={{ borderColor: POSITIVO }} /> {squadra.nome}</span>
            <span className="inline-flex items-center gap-1.5"><span className="w-4 border-t-2" style={{ borderColor: ALTRE }} /> altre squadre</span>
          </p>
        }>
        {zoom => {
          const a = assi(zoom)
          return (
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={righe} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
                {a.griglia}{a.x}{a.y}{a.zero}
                <Tooltip content={<Riquadro nome={squadra.nome} />} cursor={{ stroke: 'rgba(255,255,255,0.25)' }} />
                {squadre.filter(s => s.chiave !== squadra.chiave).map(s => (
                  <Line key={s.chiave} dataKey={r => r[s.chiave]} name={s.nome} stroke={ALTRE} strokeWidth={1.25} dot={false} activeDot={false} isAnimationActive={false} />
                ))}
                <Line key={squadra.chiave} dataKey={r => r[squadra.chiave]} name={squadra.nome} stroke={POSITIVO} strokeWidth={2} isAnimationActive={false}
                      dot={false} activeDot={{ r: 5, stroke: '#091219', strokeWidth: 2 }} />
              </LineChart>
            </ResponsiveContainer>
          )
        }}
      </GraficoZoom>

      <h3 className="px-4 pt-2 text-xs uppercase tracking-widest text-slate-500">Risultato di ogni stagione (€)</h3>
      <GraficoZoom titolo={`Risultato di ogni stagione · ${squadra.nome}`} altezza="h-56">
        {zoom => {
          const a = assi(zoom)
          return (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={righe} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
                {a.griglia}{a.x}{a.y}{a.zero}
                <Tooltip content={<Riquadro nome={squadra.nome} />} cursor={{ fill: 'rgba(255,255,255,0.04)' }} />
                <Bar dataKey="netto" maxBarSize={24} radius={[4, 4, 0, 0]} isAnimationActive={false}>
                  {righe.map(r => <Cell key={r.stagione} fill={(r.netto ?? 0) >= 0 ? POSITIVO : NEGATIVO} />)}
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          )
        }}
      </GraficoZoom>

      <details className="border-t border-white/5">
        <summary className="px-4 py-3 text-xs text-slate-400 hover:text-slate-200 cursor-pointer">Dettaglio per stagione</summary>
        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead>
              <tr className="text-[10px] uppercase tracking-wider text-slate-500 border-b border-white/5">
                {['Stagione', 'Premi', 'Risultato', 'Saldo'].map((t, i) => <th key={t} className={`px-3 sm:px-4 py-2 font-normal ${i > 1 ? 'text-right' : 'text-left'}`}>{t}</th>)}
              </tr>
            </thead>
            <tbody>
              {[...disputate].reverse().map(a => (
                <tr key={a.stagione} className="border-b border-white/[0.03] last:border-0">
                  <td className="px-3 sm:px-4 py-2 font-mono text-slate-400 whitespace-nowrap">{stagioneLabel(a.stagione)}</td>
                  <td className="px-3 sm:px-4 py-2 text-slate-300">{elencoPremi(a.premi) || (a.stagione === data.stagione_in_corso ? <span className="text-slate-600">in corso</span> : '–')}</td>
                  <td className={`px-3 sm:px-4 py-2 text-right font-mono whitespace-nowrap ${tono(a.netto)}`}>{conSegno(a.netto)}</td>
                  <td className="px-3 sm:px-4 py-2 text-right font-mono text-slate-200 whitespace-nowrap">{conSegno(a.saldo)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </details>
    </>
  )
}

// ── Area ─────────────────────────────────────────────────────

export default function AreaFinanza() {
  const { utente } = useApp()
  const { data, loading, error, refetch } = useFetch(getAnalisiFinanziaria, [])
  const [scelta, setScelta] = useState(null)

  if (!data) return error ? <ErrorState message={error} onRetry={refetch} /> : <LoadingState label={loading ? 'Calcolo del bilancio...' : undefined} />
  if (!data.squadre.length) return <EmptyState label="Nessuna stagione disponibile." />

  // In partenza la squadra dell'utente connesso, altrimenti la prima della classifica
  const mia = String(utente?.utenza ?? '').trim().toLowerCase()
  const squadra = data.squadre.find(s => s.chiave === scelta) ?? data.squadre.find(s => s.attiva && s.utenze.includes(mia)) ?? data.squadre[0]
  const { importi, totali, stagioni } = data
  const scegli = k => {
    setScelta(k)
    document.getElementById('fin-andamento')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }

  return (
    <div className="space-y-6">
      <div className="card p-4 space-y-3">
        <p className="text-sm text-slate-300 flex items-start gap-2">
          <Euro className="w-4 h-4 text-gold-400 flex-shrink-0 mt-0.5" />
          <span>
            Quote e premi delle squadre
            <span className="text-slate-500"> · {stagioni.length} stagioni ({stagioneLabel(stagioni[0])} – {stagioneLabel(stagioni[stagioni.length - 1])})</span>
          </span>
        </p>
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <Indicatore label="Iscrizione" value={euro(importi.quota)} sub="a stagione" />
          {Object.entries(PREMI).map(([k, l]) => <Indicatore key={k} label={l} value={euro(importi[k])} sub={k === 'champions' ? 'vittoria' : 'campionato'} />)}
        </div>
        <p className="text-[11px] text-slate-500">
          In totale: quote versate <span className="font-mono text-slate-300">{euro(totali.quote)}</span>, premi assegnati{' '}
          <span className="font-mono text-slate-300">{euro(totali.premi)}</span>, differenza <span className="font-mono text-slate-300">{conSegno(totali.quote - totali.premi)}</span>.
          {data.stagione_in_corso !== null && ` Della stagione in corso (${stagioneLabel(data.stagione_in_corso)}) è già contata la quota; i premi si aggiungono quando entrano nell'albo d'oro.`}
        </p>
        {(data.stagioni_escluse.length > 0 || data.premi_mancanti.length > 0) && (
          <div className="flex items-start gap-2 text-[11px] text-gold-300">
            <AlertTriangle className="w-3.5 h-3.5 flex-shrink-0 mt-px" />
            <div className="space-y-1">
              {data.stagioni_escluse.length > 0 && (
                <p>Stagioni escluse dal bilancio perché manca l'elenco delle squadre iscritte: {data.stagioni_escluse.map(stagioneLabel).join(', ')}.</p>
              )}
              {data.premi_mancanti.length > 0 && (
                <p>Premi non presenti nell'albo d'oro: {data.premi_mancanti.map(m => `${stagioneLabel(m.stagione)} (${elencoPremi(m.premi)})`).join(', ')}.</p>
              )}
            </div>
          </div>
        )}
      </div>

      <div id="fin-bilancio" className="sezione-scroll">
        <Section title="Bilancio a oggi" icon={Scale} right="tocca una squadra per l'andamento">
          <Bilancio data={data} scelta={squadra.chiave} onScegli={scegli} />
        </Section>
      </div>

      <div id="fin-andamento" className="sezione-scroll">
        <Section title="Andamento" icon={IconaAndamento}
                 right={
                     <Select value={squadra.chiave} onChange={setScelta} className="!py-1 text-xs max-w-[12rem]"
                             options={[...data.squadre].sort((a, b) => a.nome.localeCompare(b.nome)).map(s => ({ value: s.chiave, label: s.nome }))} />
                 }>
          <Andamento data={data} squadra={squadra} />
        </Section>
      </div>
    </div>
  )
}
