// ============================================================
// Dashboard lega > Record Squadre.
// Per ogni record: primo classificato in evidenza e, a scelta, podio (default),
// primi 5 o primi 10, con squadra e stagione. La competizione (Campionato /
// Champions) arriva dalla rotellina della barra di navigazione; i record sulla
// classifica ("in campionato") ci sono solo per il campionato.
// Il bonus assist (dal 2017/18) alza fantapunti e gol: i record che ne risentono si possono
// limitare alle stagioni senza o con assist; nella vista completa un'etichetta le distingue.
// Regole di calcolo: backend/lib/RecordSquadre.php.
// ============================================================
import { useState } from 'react'
import { Award, CalendarRange, Flame, Gauge, Medal, Zap } from 'lucide-react'
import { useFetch } from '../../hooks/useFetch'
import { getRecordSquadre } from '../../api/client'
import { LoadingState, ErrorState, EmptyState } from '../ui'
import TeamLogo from '../TeamLogo'
import { Section } from '../dashboard/shared'
import { Chips, stagioneLabel } from './AreaRecord'

const GRUPPI = [
  { key: 'partita',    id: 'rsq-partita',    label: 'Partita',    icon: Zap,           titolo: 'Record in una partita' },
  { key: 'campionato', id: 'rsq-campionato', label: 'Campionato', icon: CalendarRange, titolo: 'Record in un campionato' },
  { key: 'serie',      id: 'rsq-serie',      label: 'Serie',      icon: Flame,         titolo: 'Serie consecutive' },
  { key: 'fantamedia', id: 'rsq-fantamedia', label: 'Fantamedia', icon: Gauge,         titolo: 'Fantamedia' },
]

/** Sezioni della barra di navigazione fissa del tab (id = elemento con classe sezione-scroll). */
export const sezioniRecordSquadre = competizione =>
  GRUPPI.filter(g => competizione !== 'CHAMP' || g.key !== 'campionato').map(({ id, label }) => ({ id, label }))

const MODI = [
  { value: 3,  label: 'Podio' },
  { value: 5,  label: 'Primi 5' },
  { value: 10, label: 'Primi 10' },
]

const fmt = (v, dec) => Number(v).toFixed(dec)
const momento = m => `G${m.giornata} ${stagioneLabel(m.stagione)}`

/** Valore in evidenza: per vittorie e sconfitte il risultato della partita. */
const valore = (r, c) => (c.tipo === 'risultato' ? `${r.golf}-${r.gols}` : fmt(r.valore, c.decimali))

/** Riga di dettaglio: sempre la stagione, poi ciò che serve a collocare il record. */
function dettaglio(r, c) {
  if (c.tipo === 'serie') return `${momento(r.da)} → ${r.in_corso ? 'in corso' : momento(r.a)}`
  const parti = [stagioneLabel(r.stagione)]
  if (c.tipo === 'stagione') {
    parti.push(`${r.partite} partite`)
    if (r.in_corso) parti.push('in corso')
  } else {
    parti.push(`G${r.giornata}`)
    if (r.avversario) parti.push(`vs ${r.avversario}`)
    parti.push(c.tipo === 'fanta' ? `${r.golf}-${r.gols}` : `${fmt(r.ftotale, 1)} / ${fmt(r.ftotale_a, 1)}`)
  }
  return parti.join(' · ')
}

function Riga({ r, c, assist }) {
  const primo = r.pos === 1
  const medaglia = primo ? 'text-gold-400' : r.pos === 2 ? 'text-slate-300' : r.pos === 3 ? 'text-amber-600' : null
  return (
    <li className={`flex items-center gap-2.5 px-3 border-b border-white/[0.04] last:border-0 ${primo ? 'py-3 bg-gold-500/[0.06]' : 'py-2'}`}>
      <span className={`w-6 text-center font-mono text-xs flex-shrink-0 ${medaglia ?? 'text-slate-600'}`}>
        {medaglia ? <Medal className={`${primo ? 'w-5 h-5' : 'w-4 h-4'} inline`} aria-label={`${r.pos}°`} /> : r.pos}
      </span>
      <div className="flex-shrink-0 max-w-[3.25rem]"><TeamLogo logo={r.logo} nome={r.squadra} size="xs" /></div>
      <div className="flex-1 min-w-0">
        <p className={`truncate ${primo ? 'text-sm font-semibold text-white' : 'text-sm text-slate-200'}`}>{r.squadra}</p>
        <p className="text-[11px] text-slate-500 break-words">
          {dettaglio(r, c)}
          {assist && <span className="ml-1.5 inline-block px-1.5 rounded-full border border-sky-500/30 bg-sky-500/10 text-[10px] text-sky-300 whitespace-nowrap">con assist</span>}
        </p>
      </div>
      <span className={`flex-shrink-0 whitespace-nowrap font-bold text-white ${primo ? 'text-display text-3xl leading-none' : 'font-mono text-sm'}`}>
        {valore(r, c)}
      </span>
    </li>
  )
}

function CardRecord({ c, n, periodo, stagioneAssist }) {
  const [tutti, setTutti] = useState(false)
  const fonte = periodo !== 'tutte' && c.periodi ? c.periodi[periodo] : c.righe
  const inPosizione = fonte.filter(r => r.pos <= n)
  // Con i pari merito sull'ultima posizione le righe possono superare n: le altre si aprono a richiesta
  const righe = tutti ? inPosizione : inPosizione.slice(0, n)
  const altri = inPosizione.length - righe.length
  return (
    <div className="card overflow-hidden min-w-0">
      <div className="px-4 pt-3 pb-2">
        <h3 className="text-sm font-semibold text-slate-200 flex items-center gap-2"><Award className="w-4 h-4 text-grass-400 flex-shrink-0" /> {c.titolo}</h3>
        <p className="text-[11px] text-slate-600 mt-0.5">{c.descrizione}{periodo !== 'tutte' && !c.periodi && ' · tutte le stagioni'}</p>
      </div>
      {righe.length === 0
        ? <p className="px-4 py-6 text-sm text-slate-600 text-center">Nessun dato.</p>
        : <ol>{righe.map((r, i) => <Riga key={i} r={r} c={c} assist={periodo === 'tutte' && !!c.periodi && r.stagione >= stagioneAssist} />)}</ol>}
      {(altri > 0 || (tutti && inPosizione.length > n)) && (
        <button type="button" onClick={() => setTutti(t => !t)} className="w-full px-4 py-2 text-[11px] text-slate-500 hover:text-slate-200 border-t border-white/[0.04]">
          {tutti ? 'Mostra meno' : `+ ${altri} a pari merito (${inPosizione[inPosizione.length - 1].pos}° posto)`}
        </button>
      )}
    </div>
  )
}

const intervallo = s => (s.length ? `${s.length} stagioni (${stagioneLabel(s[0])} – ${stagioneLabel(s[s.length - 1])})` : 'nessuna stagione')

export default function AreaRecordSquadre({ competizione }) {
  const [n, setN] = useState(3)
  const [periodo, setPeriodo] = useState('tutte')   // 'tutte' | 'pre' (senza assist) | 'post' (con assist)
  const { data, loading, error, refetch } = useFetch(() => getRecordSquadre(competizione), [competizione])
  const pronto = data && data.competizione === competizione
  const vuoto = pronto && data.record.every(c => c.righe.length === 0)

  return (
    <div className="space-y-6">
      <div className="card p-3 sm:p-4 space-y-3">
        <div className="flex items-start gap-3">
          <Medal className="w-4 h-4 text-gold-400 flex-shrink-0 mt-0.5" />
          <p className="text-sm text-slate-300">
            Record delle squadre
            {pronto && <span className="text-slate-500"> · {intervallo(data.stagioni_partite)}</span>}
          </p>
          {loading && <span className="text-[11px] text-slate-600 ml-auto">aggiornamento…</span>}
        </div>
        <div className="flex flex-col lg:flex-row gap-3">
          <Chips etichetta="Posizioni da mostrare" opzioni={MODI} value={n} onChange={setN} />
          {pronto && (
            <Chips etichetta="Periodo" value={periodo} onChange={setPeriodo} opzioni={[
              { value: 'tutte', label: 'Tutte le stagioni' },
              { value: 'pre',   label: `Senza assist (fino al ${stagioneLabel(data.stagione_assist - 1)})` },
              { value: 'post',  label: `Con assist (dal ${stagioneLabel(data.stagione_assist)})` },
            ]} />
          )}
        </div>
        {pronto && (
          <p className="text-[11px] text-slate-600">
            Il bonus assist, introdotto nel {stagioneLabel(data.stagione_assist)}, alza fantapunti e gol: il periodo si applica ai record di partita
            {competizione === 'CHAMP' ? ' e' : ', alle reti e'} alle fantamedie. Gli altri considerano sempre tutte le stagioni.
          </p>
        )}
        {pronto && data.stagione_in_corso !== null && (
          <p className="text-[11px] text-slate-600">
            La stagione in corso ({stagioneLabel(data.stagione_in_corso)}) non concorre ai record "minor numero di…" e alle fantamedie finché non è conclusa.
          </p>
        )}
      </div>

      {error && !pronto && <ErrorState message={error} onRetry={refetch} />}
      {!pronto && !error && <LoadingState label="Calcolo dei record..." />}
      {vuoto && <EmptyState label="Nessun record disponibile." />}

      {pronto && !vuoto && GRUPPI.map(g => {
        const lista = data.record.filter(c => c.gruppo === g.key)
        if (!lista.length) return null
        return (
          <div key={g.key} id={g.id} className="sezione-scroll">
            <Section title={g.titolo} icon={g.icon}
                     right={g.key === 'campionato' && data.stagioni_classifica.length !== data.stagioni_partite.length
                       ? intervallo(data.stagioni_classifica) : null}>
              <div className="p-3 grid grid-cols-1 lg:grid-cols-2 gap-3 items-start [&>*]:min-w-0">
                {lista.map(c => <CardRecord key={c.chiave} c={c} n={n} periodo={periodo} stagioneAssist={data.stagione_assist} />)}
              </div>
            </Section>
          </div>
        )
      })}
    </div>
  )
}
