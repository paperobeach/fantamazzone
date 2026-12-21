// ============================================================
// Dashboard lega > Prossima giornata > Sintesi.
// Widget:
//   - Ultimi risultati: i risultati di ciascuna squadra del turno nelle ultime 5 o 10 partite
//     (scelta utente), come "Ultimi risultati" dell'area "Prepara la prossima partita" della
//     Dashboard squadra (stesse partite, stessi pallini V/N/P, stesso riepilogo).
//   - Storico incontri: per ciascuna partita del turno gli scontri diretti, in campionato e in
//     Champions, di tutte le stagioni (come "Storico in campionato / in Champions").
// I dati arrivano da dashboard_lega_prossima.php (lib/ProssimaGiornataLega.php).
// ============================================================
import { useState } from 'react'
import { ClipboardList, History, Trophy, Crown, Home, Plane } from 'lucide-react'
import TeamLogo from '../TeamLogo'
import { Section, Vuoto, PallinoForma, RigaRisultato, EsitoIcon, fmt } from '../dashboard/shared'

export const OPZIONI_ULTIME = [5, 10]
export const ULTIME_DEFAULT = 5

/** Selettore "ultime 5 / ultime 10" (stesso aspetto di Ultimi risultati della Dashboard squadra). */
export function SelettoreUltime({ n, onChange, etichetta = 'ultime' }) {
  return (
    <span className="inline-flex gap-1">
      {OPZIONI_ULTIME.map(k => (
        <button key={k} type="button" onClick={() => onChange(k)} aria-pressed={n === k}
                className={`px-2 py-0.5 rounded-md border text-[11px] ${
                  n === k ? 'border-grass-500/50 text-grass-400 bg-grass-500/10' : 'border-white/10 text-slate-500 hover:text-slate-300'}`}>
          {etichetta} {k}
        </button>
      ))}
    </span>
  )
}

// ── Ultimi risultati ─────────────────────────────────────────

function SchedaForma({ squadra, partite, n, champ }) {
  const [aperta, setAperta] = useState(false)
  const lista = partite.slice(0, n)   // dalla più recente
  const punti = lista.reduce((t, p) => t + p.punti, 0)
  const golf = lista.reduce((t, p) => t + p.golf, 0)
  const gols = lista.reduce((t, p) => t + p.gols, 0)
  const mediaFp = lista.length ? lista.reduce((t, p) => t + p.ftotale, 0) / lista.length : null

  return (
    <div className="rounded-xl bg-pitch-900 border border-white/5 min-w-0">
      <div className="p-3 space-y-2.5">
        <div className="flex items-center gap-2 min-w-0">
          <div className="max-w-[3rem] flex-shrink-0"><TeamLogo logo={squadra.logo} nome={squadra.nome} size="sm" /></div>
          <p className="text-sm font-semibold text-slate-200 truncate">{squadra.nome}</p>
        </div>
        {lista.length === 0 ? (
          <p className="text-xs text-slate-600">{champ ? 'Nessuna partita di Champions giocata.' : 'Nessuna partita giocata.'}</p>
        ) : (
          <>
            <div className="flex flex-wrap gap-1.5">
              {[...lista].reverse().map(p => (
                <PallinoForma key={`${p.giornata}-${p.turno ?? ''}`} segno={p.segno} size="w-7 h-7 text-xs"
                              title={`G${p.giornata} · ${p.avversario} ${p.golf}-${p.gols}`} />
              ))}
            </div>
            <p className="text-[11px] font-mono text-slate-500">
              {punti} pt in {lista.length} partite · gol {golf}-{gols} · fanta medio {fmt(mediaFp)}
            </p>
            <button type="button" onClick={() => setAperta(a => !a)} aria-expanded={aperta}
                    className="text-[11px] text-slate-500 hover:text-slate-200 underline underline-offset-2">
              {aperta ? 'Nascondi dettaglio' : 'Mostra dettaglio'}
            </button>
          </>
        )}
      </div>
      {aperta && lista.length > 0 && (
        <div className="border-t border-white/5">
          {lista.map(p => <RigaRisultato key={`${p.giornata}-${p.turno ?? ''}`} p={p} mostraTurno={champ} />)}
        </div>
      )}
    </div>
  )
}

export function WidgetUltimiRisultati({ data, n, onN, champ }) {
  const perId = new Map(data.squadre.map(s => [s.id, s]))
  const ordine = data.ordine.map(id => perId.get(id)).filter(Boolean)
  return (
    <Section title="Ultimi risultati" icon={ClipboardList} right={<SelettoreUltime n={n} onChange={onN} />}>
      {ordine.length === 0 ? <Vuoto>Nessuna squadra in campo.</Vuoto> : (
        <div className="p-4 grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-3">
          {ordine.map(s => (
            <SchedaForma key={s.id} squadra={s} partite={data.ultimi_risultati[s.id] ?? []} n={n} champ={champ} />
          ))}
        </div>
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Risultati delle ultime {n} partite giocate {champ ? 'in Champions' : 'in campionato'} da ciascuna squadra del turno
        (i pallini vanno dalla meno alla più recente). Il fanta medio è la media dei fantapunti fatti nelle partite considerate.
      </p>
    </Section>
  )
}

// ── Storico incontri ─────────────────────────────────────────

const PARTITE_VISIBILI = 5

function BloccoStorico({ titolo, icona: Icona, dati, casa, ospite }) {
  const [tutte, setTutte] = useState(false)
  const r = dati?.riepilogo
  return (
    <div className="space-y-2 min-w-0">
      <p className="text-[10px] uppercase tracking-widest text-slate-500 flex items-center gap-1.5">
        <Icona className="w-3 h-3" /> {titolo}{r && r.giocate > 0 && <span className="normal-case tracking-normal text-slate-600"> · {r.giocate} incontri</span>}
      </p>
      {!r || r.giocate === 0 ? <p className="text-xs text-slate-600">Nessun precedente.</p> : (
        <>
          <div className="grid grid-cols-3 gap-px bg-white/5 rounded-lg overflow-hidden">
            {[
              [casa.nome, r.vinte, 'text-green-400'],
              ['Pari', r.nulle, 'text-yellow-400'],
              [ospite.nome, r.perse, 'text-red-400'],
            ].map(([l, v, c], i) => (
              <div key={i} className="bg-pitch-950 py-2 px-1 text-center min-w-0">
                <p className={`text-display text-xl font-bold ${c}`}>{v}</p>
                <p className="text-[10px] uppercase tracking-wider text-slate-600 truncate" title={l}>{i === 1 ? l : `vittorie ${l}`}</p>
              </div>
            ))}
          </div>
          <p className="text-[11px] font-mono text-slate-500">
            Gol {r.golf}-{r.gols} · fantapunti medi {fmt(r.media_fp)} vs {fmt(r.media_fp_avv)}
          </p>
          <div>
            {(tutte ? dati.partite : dati.partite.slice(0, PARTITE_VISIBILI)).map((p, i) => (
              <div key={i} className="flex items-center gap-2 py-1.5 border-b border-white/[0.03] last:border-0">
                <EsitoIcon segno={p.segno} className="w-4 h-4" />
                <span className="text-[11px] font-mono text-slate-600 flex-shrink-0">{p.stagione} · G{p.giornata}</span>
                {p.turno && <span className="text-[11px] text-slate-600 truncate">{p.turno}</span>}
                <span className="ml-auto font-mono text-sm font-bold text-slate-300">{p.golf} - {p.gols}</span>
                <span className="text-[10px] font-mono text-slate-600 w-20 text-right flex-shrink-0">{fmt(p.ftotale)} / {fmt(p.ftotale_a)}</span>
              </div>
            ))}
          </div>
          {dati.partite.length > PARTITE_VISIBILI && (
            <button type="button" onClick={() => setTutte(t => !t)}
                    className="text-[11px] text-slate-500 hover:text-slate-200 underline underline-offset-2">
              {tutte ? 'Mostra meno' : `Mostra tutti (${dati.partite.length})`}
            </button>
          )}
        </>
      )}
    </div>
  )
}

export function WidgetStoricoIncontri({ data, champ }) {
  const perId = new Map(data.squadre.map(s => [s.id, s]))
  return (
    <Section title="Storico incontri" icon={History} right={`Giornata ${data.giornata} · ${data.storico.length} partite`}>
      {data.storico.length === 0 ? <Vuoto>Nessuna partita in programma.</Vuoto> : (
        <div className="p-4 grid grid-cols-1 xl:grid-cols-2 gap-4">
          {data.storico.map(m => {
            const casa = perId.get(m.id_casa)
            const ospite = perId.get(m.id_ospite)
            if (!casa || !ospite) return null
            return (
              <div key={`${m.id_casa}-${m.id_ospite}`} className="rounded-xl bg-pitch-900 border border-white/5 p-3 space-y-3 min-w-0">
                <div className="flex items-center gap-2 min-w-0">
                  <div className="max-w-[3rem] flex-shrink-0"><TeamLogo logo={casa.logo} nome={casa.nome} size="sm" /></div>
                  <span className="text-sm font-semibold text-slate-200 truncate">{casa.nome}</span>
                  <span className="text-[11px] text-slate-600 font-mono flex items-center gap-1 flex-shrink-0">
                    <Home className="w-3 h-3" /> vs <Plane className="w-3 h-3" />
                  </span>
                  <div className="max-w-[3rem] flex-shrink-0"><TeamLogo logo={ospite.logo} nome={ospite.nome} size="sm" /></div>
                  <span className="text-sm font-semibold text-slate-200 truncate">{ospite.nome}</span>
                  {champ && m.turno && <span className="ml-auto text-[11px] text-sky-400 flex-shrink-0">{m.turno}</span>}
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <BloccoStorico titolo="In campionato" icona={Trophy} dati={m.campionato} casa={casa} ospite={ospite} />
                  <BloccoStorico titolo="In Champions" icona={Crown} dati={m.champions} casa={casa} ospite={ospite} />
                </div>
              </div>
            )
          })}
        </div>
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Scontri diretti di tutte le stagioni, dal punto di vista della squadra di casa (le vittorie sono quelle della squadra
        indicata). L’elenco mostra i più recenti; fantapunti: squadra di casa / avversaria.
      </p>
    </Section>
  )
}
