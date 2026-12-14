// ============================================================
// Dashboard lega > Statistiche: mattoni comuni ai widget.
// Per ogni metrica: squadra migliore e peggiore (o con il valore maggiore e minore),
// con lo scarto dalla media di lega (media dei valori delle squadre, come il benchmark
// della Dashboard squadra).
// ============================================================
import TeamLogo from '../TeamLogo'
import { fmtVal, fmtDelta, tonoDelta } from '../dashboard/metriche'

export const EPS = 1e-9

// ── Calcolo di migliore / peggiore ───────────────────────────

/**
 * Squadre ordinate dalla migliore alla peggiore per una metrica (dir 'down': prima il valore più basso;
 * 'up' e 'neutral': prima il più alto). `spareggio` = mappa id -> valore usato a parità (più alto = meglio).
 */
export function classifica(def, valori, squadre, spareggio = null) {
  const lista = squadre
    .map(s => ({ s, v: valori?.[s.id] ?? null, t: spareggio?.[s.id] ?? null }))
    .filter(x => x.v !== null && x.v !== undefined)
  const segno = def.dir === 'down' ? 1 : -1
  lista.sort((a, b) => segno * (a.v - b.v) || (b.t ?? 0) - (a.t ?? 0) || a.s.nome.localeCompare(b.s.nome))
  return lista
}

/** Primo (e eventuali pari merito) di una classifica, con lo scarto dalla media di lega. */
export function estremo(lista, def, bench) {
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
export function migliorePeggiore(def, valori, bench, squadre, { spareggio = null, defPeggiore = null, valoriPeggiore = null, benchPeggiore = null } = {}) {
  const cl = classifica(def, valori, squadre, spareggio)
  const best = estremo(cl, def, bench)
  // Il peggiore può venire da un'altra metrica (es. miglior fantapunteggio = massimo dei massimi,
  // peggior fantapunteggio = minimo dei minimi)
  const dW = defPeggiore ?? def
  const clW = classifica(dW, valoriPeggiore ?? valori, squadre, spareggio).reverse()
  const worst = estremo(clW, dW, benchPeggiore ?? bench)
  return { best, worst }
}

/**
 * Squadra con il valore maggiore e squadra con il valore minore di una metrica, a prescindere
 * dal verso (per i gol subiti il "maggiore" è il peggiore). `spareggio` = mappa id -> valore usato
 * a parità di valore (es. la percentuale, a parità di numero di partite).
 * Ritorna { best: maggiore, worst: minore } (stesso formato di migliorePeggiore).
 */
export function maggiorMinore(def, valori, bench, squadre, { spareggio = null } = {}) {
  const lista = squadre
    .map(s => ({ s, v: valori?.[s.id] ?? null, t: spareggio?.[s.id] ?? null }))
    .filter(x => x.v !== null && x.v !== undefined)
  lista.sort((a, b) => (b.v - a.v) || (b.t ?? 0) - (a.t ?? 0) || a.s.nome.localeCompare(b.s.nome))
  return { best: estremo(lista, def, bench), worst: estremo(lista.slice().reverse(), def, bench) }
}

/** Colori dei valori (maggiore, minore) di una metrica: verde = bene, rosso = male, bianco = neutra. */
export function toniMaggiorMinore(def) {
  if (def?.dir === 'down') return ['text-red-400', 'text-green-400']
  if (def?.dir === 'neutral') return ['text-white', 'text-white']
  return ['text-green-400', 'text-red-400']
}

// ── Componenti di presentazione ──────────────────────────────

export function NomiSquadre({ squadre }) {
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

/**
 * Un estremo (migliore o peggiore) di una metrica: valore, squadra, scarto dalla media di lega.
 * `extra` (opzionale) = funzione (e) => nodo, mostrato sotto lo scarto.
 */
export function Estremo({ etichetta, e, tono = 'text-white', mostraMedia = false, extra = null }) {
  if (!e) {
    return (
      <div className="min-w-0 space-y-1">
        <p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p>
        <p className="text-sm text-slate-600">–</p>
      </div>
    )
  }
  // Conteggi (0 decimali): lo scarto dalla media di lega ha un decimale, altrimenti +1,67 diventerebbe +2
  const defDelta = e.def?.dec === 0 && e.def?.unita !== '%' ? { ...e.def, dec: 1 } : e.def
  return (
    <div className="min-w-0 space-y-1.5">
      <p className="text-[10px] uppercase tracking-widest text-slate-500">{etichetta}</p>
      <p className={`text-display text-2xl font-bold leading-none ${tono}`}>{fmtVal(e.def, e.valore)}</p>
      <NomiSquadre squadre={e.squadre} />
      <p className="text-[11px] font-mono text-slate-500">
        <span className={tonoDelta(e.def, e.delta)}>{fmtDelta(defDelta, e.delta)}</span> vs media lega
        {mostraMedia && e.media !== null && <span className="text-slate-600"> ({fmtVal(defDelta, e.media)})</span>}
      </p>
      {extra && extra(e)}
    </div>
  )
}

/**
 * Card con due estremi affiancati.
 *   etichette  testo sopra i due valori
 *   toni       classi di colore dei due valori (default: verde per il primo, rosso per il secondo)
 *   extra      funzione (e) => nodo mostrata sotto lo scarto di ciascun estremo
 *   mostraMedia  riporta anche la media di lega accanto allo scarto
 */
export function CardMigliorePeggiore({ titolo, sub, r, etichette = ['Migliore', 'Peggiore'], toni = ['text-green-400', 'text-red-400'], extra = null, mostraMedia = false }) {
  return (
    <div className="rounded-xl bg-pitch-900 border border-white/5 p-3 space-y-3 min-w-0">
      <div>
        <p className="text-xs uppercase tracking-widest text-slate-400">{titolo}</p>
        {sub && <p className="text-[10px] text-slate-600 mt-0.5">{sub}</p>}
      </div>
      <div className="grid grid-cols-2 gap-3 divide-x divide-white/5 [&>*:last-child]:pl-3">
        <Estremo etichetta={etichette[0]} e={r.best} tono={toni[0]} extra={extra} mostraMedia={mostraMedia} />
        <Estremo etichetta={etichette[1]} e={r.worst} tono={toni[1]} extra={extra} mostraMedia={mostraMedia} />
      </div>
    </div>
  )
}
