// ============================================================
// Dashboard lega > Statistiche > Reparti.
// Un widget per reparto (Portieri, Difensori, Centrocampisti, Attaccanti) con le metriche di
// reparto di tutte le squadre: per ciascuna, la squadra con il valore migliore/peggiore (o
// maggiore/minore) e lo scarto dalla media di lega. Formule come la Dashboard squadra
// (lib/StatisticheLegaReparti.php): media voto e fantavoto = media delle medie di partita del
// reparto; gol dei portieri = gol SUBITI dal portiere; clean sheet = partite del portiere
// senza gol subiti; giocatori con voto = media a partita dei giocatori del reparto con voto.
//
// Il dettaglio (stessi grafici del dettaglio della Dashboard squadra, stesso meccanismo
// "Apri dettaglio" / "Chiudi dettaglio") è contestualizzato sull'intera lega e si carica solo
// all'apertura (dashboard_lega_reparti.php).
// La rotellina (Solo schierati / Intera rosa) sceglie la vista; in modalità duale le due viste
// sono affiancate, come nel widget Voti.
// ============================================================
import { useEffect, useMemo, useRef, useState } from 'react'
import { Goal, Activity, Users, Gauge, Grid3x3, SlidersHorizontal, Shield, X } from 'lucide-react'
import { useFetch } from '../../hooks/useFetch'
import { getDashboardLegaReparti } from '../../api/client'
import { LoadingState, ErrorState, EmptyState, RoleBadge } from '../ui'
import TeamLogo from '../TeamLogo'
import { Section, Vuoto, BadgeVista, Indicatore, BarraPerc, fmt } from '../dashboard/shared'
import { fmtVal, mappaDef } from '../dashboard/metriche'
import { Istogramma, BarreGiornata, LineaVoti, fmtMod } from '../dashboard/AreaRuoli'
import { migliorePeggiore, maggiorMinore, toniMaggiorMinore, CardMigliorePeggiore } from './EstremiLega'

const REPARTI = [
  { ruolo: 1, nome: 'Portieri' },
  { ruolo: 2, nome: 'Difensori' },
  { ruolo: 3, nome: 'Centrocampisti' },
  { ruolo: 4, nome: 'Attaccanti' },
]

const ETICHETTE_MM = ['Maggiore', 'Minore']

// ── Metriche del widget ──────────────────────────────────────

/** Le quattro card di un reparto in una vista (schierati o rosa). */
function BloccoReparto({ ruolo, dati, squadre, vista, duale }) {
  const defs = useMemo(() => mappaDef(dati), [dati])
  const portiere = ruolo === 1
  const kv = `rep_${ruolo}_voto`
  const kf = `rep_${ruolo}_fantavoto`
  const kg = `rep_${ruolo}_gol`
  const k4 = portiere ? 'rep_1_clean' : `rep_${ruolo}_con_voto`
  const bp = k => migliorePeggiore(defs[k], dati.valori[k], dati.benchmark[k], squadre)
  const mm = (k, opz) => maggiorMinore(defs[k], dati.valori[k], dati.benchmark[k], squadre, opz)

  // Giocatori con voto: accanto alla media a partita, il totale della squadra
  const kTot = `rep_${ruolo}_con_voto_tot`
  const extraConVoto = e => (
    <p className="text-[11px] font-mono text-slate-500">
      totale: <span className="text-slate-300">{fmtVal(defs[kTot], dati.valori[kTot]?.[e.squadre[0].id])}</span> presenze con voto
    </p>
  )

  return (
    <div className="p-4 space-y-4 min-w-0">
      {duale && <BadgeVista vista={vista} />}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
        <CardMigliorePeggiore titolo="Media voto" sub="Voto base senza bonus/malus, media delle medie di partita" r={bp(kv)} mostraMedia />
        <CardMigliorePeggiore titolo="Media fantavoto" sub="Voto con bonus/malus, media delle medie di partita" r={bp(kf)} mostraMedia />
        {portiere ? (
          <>
            <CardMigliorePeggiore titolo="Gol subiti" sub="Gol subiti dal portiere: migliore = meno gol"
                                  r={mm(kg)} etichette={ETICHETTE_MM} toni={toniMaggiorMinore(defs[kg])} mostraMedia />
            <CardMigliorePeggiore titolo="Clean sheet" sub="Partite del portiere senza gol subiti"
                                  r={mm(k4)} etichette={ETICHETTE_MM} toni={toniMaggiorMinore(defs[k4])} mostraMedia />
          </>
        ) : (
          <>
            <CardMigliorePeggiore titolo="Gol fatti" sub="Gol segnati dai giocatori del reparto"
                                  r={mm(kg)} etichette={ETICHETTE_MM} toni={toniMaggiorMinore(defs[kg])} mostraMedia />
            <CardMigliorePeggiore titolo="Giocatori con voto" sub="Media a partita dei giocatori del reparto con voto"
                                  r={mm(k4, { spareggio: dati.valori[kTot] })} etichette={ETICHETTE_MM}
                                  toni={toniMaggiorMinore(defs[k4])} mostraMedia extra={extraConVoto} />
          </>
        )}
      </div>
    </div>
  )
}

// ── Dettaglio sull'intera lega ───────────────────────────────

/** Matrice squadra × giornata: gol del reparto di ciascuna squadra in ogni giornata. */
function MatriceSquadre({ giornate, squadre, portiere }) {
  if (!squadre?.length) return <Vuoto>Nessuna squadra con dati per il reparto.</Vuoto>
  const tinta = portiere ? 'bg-red-500/25 text-red-300' : 'bg-green-500/25 text-green-300'
  return (
    <div className="overflow-x-auto">
      <table className="text-xs border-separate border-spacing-0 min-w-full">
        <thead>
          <tr>
            <th className="sticky left-0 z-10 bg-pitch-900 text-left font-medium text-slate-500 px-3 py-2 border-b border-white/5 min-w-[9rem]">Squadra</th>
            {giornate.map(g => (
              <th key={g.giornata} className="font-mono font-normal text-slate-600 px-1.5 py-2 border-b border-white/5 text-center">{g.giornata}</th>
            ))}
            <th className="font-mono text-slate-400 px-3 py-2 border-b border-white/5 text-center">Tot</th>
          </tr>
        </thead>
        <tbody>
          {squadre.map(s => (
            <tr key={s.id}>
              <td className="sticky left-0 z-10 bg-pitch-900 px-3 py-1.5 border-b border-white/[0.03] text-slate-300 whitespace-nowrap">
                <span className="inline-flex items-center gap-1.5 align-middle">
                  <TeamLogo logo={s.logo} nome={s.nome} size="xs" />{s.nome}
                </span>{' '}
                <span className="text-slate-600 font-mono">· {s.partite} part.</span>
              </td>
              {giornate.map(g => {
                const v = s.per_giornata[g.giornata]
                return (
                  <td key={g.giornata} className="px-1 py-1 border-b border-white/[0.03] text-center">
                    {v === undefined ? null : (
                      <span className={`inline-flex w-6 h-6 items-center justify-center rounded font-mono ${
                        v > 0 ? `${tinta} font-bold` : 'text-slate-600'}`}>
                        {v > 0 ? v : '·'}
                      </span>
                    )}
                  </td>
                )
              })}
              <td className="px-3 py-1.5 border-b border-white/[0.03] text-center font-mono font-bold text-slate-200">{s.gol}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function ContenutoDettaglio({ r, ruolo, vista }) {
  const rosa = vista === 'ROSA'
  const nSchierati = rosa ? 'Con voto' : 'Schierati'
  const portiere = ruolo === 1
  const nomeGol = portiere ? 'Gol subiti' : 'Gol fatti'
  const nomeReparto = REPARTI.find(x => x.ruolo === ruolo)?.nome.toLowerCase()
  const m = r.modificatore
  const rs = r.riepilogo

  if (r.non_disponibile) return <EmptyState label={r.non_disponibile} />
  if (r.partite === 0) return <EmptyState label={`Nessun dato sui ${nomeReparto} per questa competizione.`} />

  const fasce = f => f.map(x => ({ etichetta: `${fmt(x.da)}–${fmt(x.a)}`, n: x.n }))
  const distGol = r.distribuzione_gol.map(x => ({ etichetta: String(x.valore), n: x.n }))
  const distN = r.schierati.map(x => ({ etichetta: String(x.schierati), n: x.partite }))
  const distMod = m ? m.distribuzione.map(x => ({ etichetta: fmtMod(x.valore), n: x.n })) : []

  return (
    <div className="space-y-6">
      {/* Indicatori */}
      <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <Indicatore label="Partite di reparto" value={r.partite} sub={`${r.n_squadre} squadre`} />
        <Indicatore label="Media voto" value={fmt(rs.media_voto, 2)} sub="base, senza bonus/malus" tono="text-grass-400" />
        <Indicatore label="Media fantavoto" value={fmt(rs.media_fantavoto, 2)} sub="con bonus/malus" tono="text-gold-400" />
        <Indicatore label={`${nomeGol} (tot.)`} value={rs.gol_totali} tono={portiere ? 'text-red-400' : 'text-white'} />
        <Indicatore label={`${nomeGol} a partita`} value={fmt(rs.media_gol, 2)} />
        {portiere
          ? <Indicatore label="Clean sheet del portiere" value={rs.clean_sheet ?? 0} sub="partite senza gol subiti" />
          : <Indicatore label={`${nSchierati} (media)`} value={fmt(rs.media_schierati, 1)} sub="giocatori a partita" />}
      </div>

      {/* Gol per giornata */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Section title={`${nomeGol} per giornata`} icon={Goal} right="totale della lega">
          <BarreGiornata giornate={r.giornate} campo="gol" nome={nomeGol} titolo={`${nomeGol} per giornata (totale della lega)`}
                         colore={portiere ? '#f87171' : '#4ade80'} />
        </Section>
        <Section title={`Partite per numero di ${nomeGol.toLowerCase()}`} icon={Goal} right="partite di reparto della lega">
          <Istogramma data={distGol} titolo={`Partite per numero di ${nomeGol.toLowerCase()}`} colore={portiere ? '#f87171' : '#4ade80'} />
        </Section>
      </div>

      {/* Matrice */}
      <Section title={`${nomeGol} per squadra e per giornata`} icon={Grid3x3}
               right={portiere ? 'gol subiti dal portiere' : 'gol segnati'}>
        <MatriceSquadre giornate={r.giornate} squadre={r.squadre} portiere={portiere} />
      </Section>

      {/* Voti */}
      <Section title="Media voto del reparto per giornata" icon={Activity} right="media delle squadre">
        <LineaVoti giornate={r.giornate} titolo="Media voto del reparto per giornata (media di lega)" />
      </Section>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Section title="Partite per fascia di media voto" icon={Gauge}>
          <Istogramma data={fasce(r.fasce_voto)} titolo="Partite per fascia di media voto" colore="#4ade80" />
        </Section>
        <Section title="Partite per fascia di media fantavoto" icon={Gauge}>
          <Istogramma data={fasce(r.fasce_fantavoto)} titolo="Partite per fascia di media fantavoto" colore="#fbbf24" />
        </Section>
      </div>

      {/* Numero di giocatori (solo reparti di movimento) */}
      {!portiere && (
        <Section title={rosa ? 'Giocatori con voto e media voto' : 'Giocatori schierati e media voto'} icon={Users}
                 right="partite per numero di giocatori">
          <div className="grid grid-cols-1 lg:grid-cols-2">
            <Istogramma data={distN} titolo={rosa ? 'Partite per numero di giocatori con voto' : 'Partite per numero di giocatori schierati'} colore="#38bdf8" />
            <div className="overflow-x-auto p-4">
              <table className="fanta-table">
                <thead>
                  <tr>
                    <th className="text-center">{nSchierati}</th>
                    <th className="text-center">Partite</th>
                    <th className="text-center">Voto</th>
                    <th className="text-center">Fantavoto</th>
                  </tr>
                </thead>
                <tbody>
                  {r.schierati.map(x => (
                    <tr key={x.schierati}>
                      <td className="text-center font-mono font-bold text-slate-200">{x.schierati}</td>
                      <td className="text-center font-mono text-slate-400">{x.partite}</td>
                      <td className="text-center font-mono text-grass-400">{fmt(x.media_voto, 2)}</td>
                      <td className="text-center font-mono text-gold-400">{fmt(x.media_fantavoto, 2)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </Section>
      )}

      {/* Modificatore (solo reparti di movimento; dipende dallo schieramento: non nella vista rosa) */}
      {!portiere && !rosa && (
        m ? (
          <>
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
              <Indicatore label="Modificatore medio" value={fmtMod(m.medio)} sub={`${m.campione} partite`}
                          tono={m.medio > 0 ? 'text-green-400' : m.medio < 0 ? 'text-red-400' : 'text-white'} />
              <Indicatore label="Modificatore totale" value={fmtMod(m.totale)} />
              <Indicatore label="Positivo" value={`${fmt(m.perc_positivi, 0)}%`} sub={`${m.positivi} partite`} tono="text-green-400" />
              <Indicatore label="Negativo" value={`${fmt(m.perc_negativi, 0)}%`} sub={`${m.negativi} partite`} tono="text-red-400" />
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
              <Section title="Modificatore per giornata" icon={SlidersHorizontal} right="media per squadra · verde = favorevole">
                <BarreGiornata giornate={r.giornate.filter(g => g.modificatore !== null)} campo="modificatore"
                               nome="Modificatore medio" titolo="Modificatore medio per giornata" segno />
              </Section>
              <Section title="Partite per valore del modificatore" icon={SlidersHorizontal}>
                <Istogramma data={distMod} titolo="Partite per valore del modificatore" colore="#a78bfa" />
                <div className="px-4 pb-4 space-y-1.5">
                  <BarraPerc label="Positivo" valore={m.positivi} totale={m.campione} colore="bg-green-500" />
                  <BarraPerc label="Nullo"    valore={m.nulli}    totale={m.campione} colore="bg-slate-500" />
                  <BarraPerc label="Negativo" valore={m.negativi} totale={m.campione} colore="bg-red-500" />
                </div>
              </Section>
            </div>
          </>
        ) : (
          <Section title="Modificatore" icon={SlidersHorizontal}>
            <Vuoto>Nessun modificatore registrato per questo reparto.</Vuoto>
          </Section>
        )
      )}

      <p className="text-[11px] text-slate-600 leading-relaxed">
        Dati dell’intera lega: ogni “partita di reparto” è la partita di una squadra in una giornata. Voto = voto base senza bonus/malus;
        fantavoto = voto con bonus/malus. La media è la media delle medie di partita di tutte le squadre.{' '}
        {portiere && 'I gol subiti sono quelli del portiere (malus “gol subito”), non il punteggio fanta della partita. '}
        Gol per giornata = somma di tutte le squadre. La matrice mostra, per ogni squadra, i gol del reparto nelle giornate in cui ha giocato.{' '}
        {!portiere && !rosa && 'Il modificatore è visto da ciascuna squadra (positivo = favorevole); il valore per giornata è la media delle squadre. '}
        {rosa
          ? 'Conta ogni giocatore della rosa che ha preso voto nella giornata, anche se non schierato o sostituito: un giocatore compare solo nelle giornate in cui faceva parte della rosa della squadra. Il fantavoto dei non schierati è calcolato con le regole bonus/malus della stagione; il modificatore, che dipende dallo schieramento, non è mostrato.'
          : 'Conta chi ha concorso al punteggio, riserve d’ufficio comprese.'}
      </p>
    </div>
  )
}

function DettaglioRepartoLega({ stagione, competizione, ruolo, vista }) {
  const { data: r, loading, error, refetch } = useFetch(
    () => getDashboardLegaReparti(stagione, ruolo, competizione, vista),
    [stagione, ruolo, competizione, vista]
  )
  const attesa = loading || (!r && !error)
  return attesa ? <LoadingState label="Analisi del reparto..." />
    : error ? <ErrorState message={error} onRetry={refetch} />
    : r.ruolo !== ruolo || r.vista !== vista || r.competizione !== competizione ? <LoadingState label="Analisi del reparto..." />
    : <ContenutoDettaglio r={r} ruolo={ruolo} vista={vista} />
}

// ── Widget di un reparto ─────────────────────────────────────

function WidgetReparto({ reparto, reparti, squadre, stagione, competizione, vista, vistaAlt }) {
  const [aperto, setAperto] = useState(false)
  const dettaglioRef = useRef(null)

  // Come il widget Voti: se la vista "rosa" non è calcolabile ricade sui soli schierati
  const richieste = vistaAlt ? [vista, vistaAlt] : [vista]
  const rosaOk = !!reparti?.rosa
  const viste = [...new Set(richieste.map(v => (v === 'ROSA' && !rosaOk ? 'SCHIERATI' : v)))]
  const dati = viste.map(v => ({ vista: v, d: v === 'ROSA' ? reparti?.rosa : reparti?.schierati })).filter(x => x.d)
  const nota = richieste.includes('ROSA') && !rosaOk ? reparti?.rosa_non_disponibile : null
  const duale = dati.length > 1

  // Il dettaglio compare sotto le card: lo si porta in vista, altrimenti (soprattutto da mobile)
  // sembra che il pulsante non faccia nulla.
  useEffect(() => {
    if (!aperto) return
    const t = setTimeout(() => dettaglioRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50)
    return () => clearTimeout(t)
  }, [aperto])

  if (dati.length === 0) {
    return <Section title={reparto.nome} icon={Shield}><Vuoto>Nessun dato disponibile.</Vuoto></Section>
  }

  return (
    <Section title={reparto.nome} icon={Shield}
             right={duale ? undefined : <BadgeVista vista={dati[0].vista} />}>
      <div className="flex items-center gap-2 px-4 pt-3 -mb-1"><RoleBadge ruolo={reparto.ruolo} />
        <span className="text-[11px] text-slate-600">{aperto ? 'Dettaglio aperto' : 'Metriche di reparto di tutte le squadre'}</span>
      </div>
      <div className={duale ? 'grid grid-cols-1 2xl:grid-cols-2 divide-y 2xl:divide-y-0 2xl:divide-x divide-white/5' : ''}>
        {dati.map(x => (
          <BloccoReparto key={x.vista} ruolo={reparto.ruolo} dati={x.d} squadre={squadre} vista={x.vista} duale={duale} />
        ))}
      </div>
      {nota && <p className="px-4 pb-3 text-[11px] text-gold-400">{nota} Vengono mostrati i soli schierati.</p>}

      <div className="px-4 pb-4">
        <button type="button" onClick={() => setAperto(a => !a)} aria-expanded={aperto}
                className="w-full text-xs rounded-lg border border-white/10 py-1.5 text-slate-400 hover:text-white hover:border-white/25 transition-colors">
          {aperto ? 'Chiudi dettaglio' : 'Apri dettaglio'}
        </button>
      </div>

      {aperto && (
        <div ref={dettaglioRef} className="sezione-scroll border-t border-white/5">
          <div className="px-4 py-3 flex items-center gap-2 border-b border-white/5">
            <Shield className="w-4 h-4 text-grass-400 flex-shrink-0" />
            <h3 className="font-semibold text-slate-200 text-sm">Dettaglio {reparto.nome.toLowerCase()} · intera lega</h3>
            <button type="button" onClick={() => setAperto(false)}
                    className="ml-auto inline-flex items-center gap-1 text-xs text-slate-500 hover:text-slate-300">
              <X className="w-3.5 h-3.5" /> Chiudi
            </button>
          </div>
          <div className={`p-4 ${duale ? 'grid grid-cols-1 2xl:grid-cols-2 gap-6' : ''}`}>
            {dati.map(x => (
              <div key={x.vista} className="min-w-0 space-y-3">
                {duale && <BadgeVista vista={x.vista} />}
                <DettaglioRepartoLega stagione={stagione} competizione={competizione} ruolo={reparto.ruolo} vista={x.vista} />
              </div>
            ))}
          </div>
        </div>
      )}
    </Section>
  )
}

// ── Sezione ──────────────────────────────────────────────────

export default function SezioneReparti({ data, stagione, competizione, vista, vistaAlt }) {
  const squadre = data.squadre
  return (
    <div className="space-y-6">
      {REPARTI.map(rep => (
        <WidgetReparto key={`${rep.ruolo}-${competizione}`} reparto={rep} reparti={data.reparti} squadre={squadre}
                       stagione={stagione} competizione={competizione} vista={vista} vistaAlt={vistaAlt} />
      ))}
      <p className="text-[11px] text-slate-600">
        Voto = voto base senza bonus/malus; fantavoto = voto con bonus/malus; per ogni squadra è la media delle medie di partita del reparto.
        “Maggiore” e “minore” sono il valore più alto e più basso tra le squadre (per i gol subiti dal portiere il maggiore è il peggiore).
        Lo scarto è rispetto alla media delle squadre della lega. Il filtro giocatori è nella rotellina.
      </p>
    </div>
  )
}
