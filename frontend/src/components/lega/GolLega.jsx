// ============================================================
// Dashboard lega > Statistiche > Gol.
// Widget: Segnati e subiti, Partite, Distribuzione per punteggio finale.
// I valori arrivano da dashboard_lega_statistiche.php (lib/StatisticheLega.php), che usa le
// stesse metriche della sezione Gol della Dashboard squadra (lib/MetricheSquadra.php):
// gol fatti/subiti a partita e totali, clean sheet, partite senza segnare, con gol segnato,
// con gol subito, con gol segnato e subito. Per ogni metrica: la squadra con il valore
// maggiore e quella con il valore minore, con lo scarto dalla media di lega (media dei
// valori delle squadre, come il benchmark della Dashboard squadra).
// ============================================================
import { useMemo } from 'react'
import { Goal, Percent, Hash } from 'lucide-react'
import { Section, Vuoto } from '../dashboard/shared'
import { fmtVal, fmtDelta, tonoDelta, mappaDef } from '../dashboard/metriche'
import { maggiorMinore, toniMaggiorMinore, CardMigliorePeggiore, NomiSquadre } from './EstremiLega'

const ETICHETTE = ['Maggiore', 'Minore']

// ── Widget Segnati e subiti ──────────────────────────────────

const METRICHE_GOL = [
  { k: 'gol_fatti',      titolo: 'Gol fatti a partita',  sub: 'Media dei gol segnati a partita' },
  { k: 'gol_subiti',     titolo: 'Gol subiti a partita', sub: 'Media dei gol subiti a partita' },
  { k: 'gol_fatti_tot',  titolo: 'Gol fatti (totale)',   sub: 'Gol segnati in tutte le partite' },
  { k: 'gol_subiti_tot', titolo: 'Gol subiti (totale)',  sub: 'Gol subiti in tutte le partite' },
]

function WidgetSegnatiSubiti({ data, squadre }) {
  const defs = useMemo(() => mappaDef(data), [data])
  return (
    <Section title="Segnati e subiti" icon={Goal} right="media di lega = media delle squadre">
      <div className="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3">
        {METRICHE_GOL.filter(m => defs[m.k]).map(m => (
          <CardMigliorePeggiore key={m.k} titolo={m.titolo} sub={m.sub}
                                r={maggiorMinore(defs[m.k], data.valori[m.k], data.benchmark[m.k], squadre)}
                                etichette={ETICHETTE} toni={toniMaggiorMinore(defs[m.k])} mostraMedia />
        ))}
      </div>
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        “Maggiore” e “minore” sono il valore più alto e più basso tra le squadre. Il colore dice se è un bene (verde) o un male (rosso):
        per i gol subiti il valore maggiore è quello peggiore. In Champions i gol sono quelli dei 90’.
      </p>
    </Section>
  )
}

// ── Widget Partite ───────────────────────────────────────────

// k = numero di partite (con spareggio sulla percentuale kPerc, che tiene conto delle partite giocate)
const METRICHE_PARTITE = [
  { k: 'n_clean_sheet',      kPerc: 'clean_sheet',      titolo: 'Clean sheet',                       sub: 'Partite senza gol subiti' },
  { k: 'n_senza_segnare',    kPerc: 'senza_segnare',    titolo: 'Partite senza segnare',             sub: 'Partite senza gol segnati' },
  { k: 'n_gol_segnato',      kPerc: 'gol_segnato',      titolo: 'Partite con gol segnato',           sub: 'Almeno un gol segnato' },
  { k: 'n_gol_subito',       kPerc: 'gol_subito',       titolo: 'Partite con gol subito',            sub: 'Almeno un gol subito' },
  { k: 'n_segnato_e_subito', kPerc: 'segnato_e_subito', titolo: 'Partite con gol segnato e subito',  sub: 'Almeno un gol segnato e uno subito' },
]

function WidgetPartite({ data, squadre }) {
  const defs = useMemo(() => mappaDef(data), [data])
  return (
    <Section title="Partite" icon={Percent} right="numero di partite (e %)">
      <div className="p-4 grid grid-cols-1 lg:grid-cols-2 gap-3">
        {METRICHE_PARTITE.filter(m => defs[m.k] && defs[m.kPerc]).map(m => {
          const defP = defs[m.kPerc]
          const mediaP = data.benchmark[m.kPerc]?.media ?? null
          // Percentuale sulle partite giocate dalla squadra e scarto (in punti) dalla media di lega delle percentuali
          const extra = e => {
            const s = e.squadre[0]
            const perc = data.valori[m.kPerc]?.[s.id] ?? null
            const delta = perc !== null && mediaP !== null ? perc - mediaP : null
            const n = data.partite[s.id]?.length ?? 0
            return (
              <p className="text-[11px] font-mono text-slate-500">
                <span className="text-slate-300">{fmtVal(defP, perc)}</span> su {n} partite ·{' '}
                <span className={tonoDelta(defP, delta)}>{fmtDelta(defP, delta)}</span> vs media lega
                {mediaP !== null && <span className="text-slate-600"> ({fmtVal(defP, mediaP)})</span>}
              </p>
            )
          }
          return (
            <CardMigliorePeggiore key={m.k} titolo={m.titolo} sub={m.sub}
                                  r={maggiorMinore(defs[m.k], data.valori[m.k], data.benchmark[m.k], squadre, { spareggio: data.valori[m.kPerc] })}
                                  etichette={ETICHETTE} toni={toniMaggiorMinore(defs[m.k])} mostraMedia extra={extra} />
          )
        })}
      </div>
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Il valore grande è il numero di partite, sotto la percentuale sulle partite giocate dalla squadra (a parità di numero
        decide la percentuale). Lo scarto in alto è sul numero medio di partite delle squadre, quello in basso sulla percentuale media.
        Verde = favorevole, rosso = sfavorevole.
      </p>
    </Section>
  )
}

// ── Widget Distribuzione per punteggio finale ────────────────

/** Squadra (o squadre, a pari merito) che ha giocato più e meno partite con quel punteggio. */
function frequenze(riga, squadre) {
  const lista = squadre
    .map(s => ({ s, n: riga.per_squadra?.[s.id] ?? 0 }))
    .filter(x => x.n > 0)
  if (!lista.length) return null
  const max = Math.max(...lista.map(x => x.n))
  const min = Math.min(...lista.map(x => x.n))
  return {
    piu:  { n: max, squadre: lista.filter(x => x.n === max).map(x => x.s) },
    meno: { n: min, squadre: lista.filter(x => x.n === min).map(x => x.s) },
    tutte: max === min,
  }
}

function Frequenza({ etichetta, f, tono }) {
  return (
    <div className="min-w-0 space-y-1.5 sm:px-3 sm:first:pl-0 sm:last:pr-0">
      <p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p>
      <NomiSquadre squadre={f.squadre} />
      <p className="text-[11px] font-mono text-slate-500">
        <span className={tono}>{f.n}×</span> con questo punteggio
      </p>
    </div>
  )
}

function WidgetDistribuzione({ punteggi, squadre }) {
  const tot = punteggi?.partite ?? 0
  const righe = punteggi?.righe ?? []
  return (
    <Section title="Distribuzione per punteggio finale" icon={Hash} right={`${tot} partite`}>
      {righe.length === 0 ? <Vuoto>Nessuna partita giocata.</Vuoto> : (
        <div className="p-4 space-y-3 max-h-[36rem] overflow-y-auto">
          {righe.map(r => {
            const perc = tot > 0 ? (r.n / tot) * 100 : 0
            const f = frequenze(r, squadre)
            return (
              <div key={`${r.golf}-${r.gols}`} className="rounded-xl bg-pitch-900 border border-white/5 p-3 space-y-3">
                <div className="flex items-center gap-3 text-xs">
                  <span className="w-14 flex-shrink-0 font-mono font-bold text-base text-slate-100">{r.golf} - {r.gols}</span>
                  <div className="flex-1 h-2.5 rounded-full bg-pitch-800 overflow-hidden">
                    <div className={`h-full rounded-full ${r.pareggio ? 'bg-yellow-400' : 'bg-green-500'}`} style={{ width: `${perc}%` }} />
                  </div>
                  <span className="w-24 text-right text-slate-300 font-mono flex-shrink-0">{r.n}× · {perc.toFixed(1)}%</span>
                </div>
                {f && (
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 divide-y sm:divide-y-0 sm:divide-x divide-white/5 [&>*:not(:first-child)]:pt-3 sm:[&>*:not(:first-child)]:pt-0">
                    <Frequenza etichetta="Più frequente" f={f.piu} tono="text-green-400" />
                    <Frequenza etichetta="Meno frequente" f={f.meno} tono="text-red-400" />
                  </div>
                )}
              </div>
            )
          })}
        </div>
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Tutte le partite della lega, ciascuna contata una volta. Il punteggio è scritto con il risultato più alto per primo
        (2 - 1 vale sia per 2-1 sia per 1-2); i pareggi sono in giallo. Per ogni punteggio, “più” e “meno frequente” sono la squadra
        che ha disputato più e meno partite con quel punteggio, tra quelle che ne hanno disputata almeno una (a parità: pari merito).
      </p>
    </Section>
  )
}

// ── Sezione ──────────────────────────────────────────────────

export default function SezioneGol({ data }) {
  const squadre = data.squadre
  return (
    <div className="space-y-6">
      <WidgetSegnatiSubiti data={data} squadre={squadre} />
      <WidgetPartite data={data} squadre={squadre} />
      <WidgetDistribuzione punteggi={data.punteggi} squadre={squadre} />
    </div>
  )
}
