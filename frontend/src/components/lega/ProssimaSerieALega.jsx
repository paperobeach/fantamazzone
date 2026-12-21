// ============================================================
// Dashboard lega > Prossima giornata > Serie A.
// Considera le formazioni INSERITE (11 titolari) delle squadre del turno e visibili a chi guarda
// (le formazioni nascoste restano tali fino alla prima partita di Serie A, come in "Prepara la
// prossima partita"). Widget:
//   - Incontri di Serie A: le partite della giornata con i giocatori schierati da ciascuna squadra
//     della lega, mappati sulla squadra di Serie A (quindi sull'avversaria); accanto a ogni giocatore
//     il logo della squadra fanta che lo schiera.
//   - Casa/Fuori casa: per ogni squadra, quanti giocatori hanno la squadra di Serie A in casa e in
//     trasferta (e quanti senza partita), come gli indicatori di "Serie A" della Dashboard squadra.
// Il selettore sceglie se contare anche la panchina (default: solo titolari). Dati: dashboard_lega_prossima.php.
// ============================================================
import { useMemo, useState } from 'react'
import { Calendar, Home, Plane, EyeOff, AlertCircle } from 'lucide-react'
import { RoleBadge } from '../ui'
import TeamLogo from '../TeamLogo'
import { Bandiera } from '../Bandiera'
import { Section, Vuoto, BarraPerc, parseDataOra } from '../dashboard/shared'

function fmtPartita(data, ora) {
  const d = parseDataOra(`${data} ${ora ?? '00:00:00'}`)
  if (!d) return ''
  const g = d.toLocaleDateString('it-IT', { weekday: 'short', day: '2-digit', month: 'short' })
  return ora ? `${g} · ${d.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' })}` : `${g} · orario da definire`
}

function Selettore({ soloTitolari, onChange }) {
  return (
    <span className="inline-flex gap-1">
      {[[false, 'Titolari e panchina'], [true, 'Solo titolari']].map(([v, l]) => (
        <button key={l} type="button" onClick={() => onChange(v)} aria-pressed={soloTitolari === v}
                className={`px-2 py-0.5 rounded-md border text-[11px] ${
                  soloTitolari === v ? 'border-grass-500/50 text-grass-400 bg-grass-500/10' : 'border-white/10 text-slate-500 hover:text-slate-300'}`}>
          {l}
        </button>
      ))}
    </span>
  )
}

// ── Stato delle formazioni ───────────────────────────────────

function StatoFormazioni({ data }) {
  const perId = new Map(data.squadre.map(s => [s.id, s]))
  const sq = data.serie_a.squadre
  const ins = sq.filter(s => s.stato === 'inserita')
  const nasc = sq.filter(s => s.stato === 'nascosta')
  const manc = sq.filter(s => s.stato === 'mancante')
  const nomi = l => l.map(s => perId.get(s.id)?.nome).filter(Boolean).join(', ')
  return (
    <div className="rounded-xl bg-pitch-900 border border-white/5 p-3 space-y-1.5 text-xs text-slate-400">
      <p>
        Formazioni inserite e visibili: <span className="font-mono text-grass-400 font-bold">{ins.length}</span> su {sq.length}.
      </p>
      {nasc.length > 0 && (
        <p className="flex items-start gap-1.5"><EyeOff className="w-3.5 h-3.5 mt-px flex-shrink-0 text-gold-400" />
          <span>Nascoste fino alla prima partita di Serie A: {nomi(nasc)}.</span></p>
      )}
      {manc.length > 0 && (
        <p className="flex items-start gap-1.5"><AlertCircle className="w-3.5 h-3.5 mt-px flex-shrink-0 text-slate-500" />
          <span>Non ancora inserite: {nomi(manc)}.</span></p>
      )}
    </div>
  )
}

// ── Incontri di Serie A ──────────────────────────────────────

function Giocatori({ lista, perId, allinea }) {
  if (!lista.length) return <p className={`text-xs text-slate-700 ${allinea}`}>—</p>
  return (
    <div className={`flex flex-col gap-1 ${allinea === 'text-right' ? 'items-end' : 'items-start'}`}>
      {lista.map(g => {
        const sq = perId.get(g.id_squadra)
        return (
          <span key={`${g.id_squadra}-${g.id_giocatore}`}
                title={`${g.nome} · ${sq?.nome ?? ''}${g.titolare ? '' : ' · panchina'}`}
                className={`inline-flex items-center gap-1 max-w-full px-1.5 py-0.5 rounded-md border text-[11px] ${
                  g.titolare ? 'bg-grass-500/10 border-grass-500/20 text-grass-300' : 'bg-pitch-900 border-white/10 text-slate-500'}`}>
            <RoleBadge ruolo={g.ruolo} /><Bandiera id={g.id_giocatore} size="xs" />
            <span className="truncate">{g.nome}</span>
            {sq && <span className="flex-shrink-0"><TeamLogo logo={sq.logo} nome={sq.nome} size="xs" /></span>}
          </span>
        )
      })}
    </div>
  )
}

function WidgetIncontri({ data, soloTitolari, onSolo }) {
  const perId = useMemo(() => new Map(data.squadre.map(s => [s.id, s])), [data.squadre])
  const filtra = l => (soloTitolari ? l.filter(g => g.titolare) : l)
  const { incontri, giornata_serie_a: gSA } = data.serie_a
  return (
    <Section title="Incontri di Serie A" icon={Calendar}
             right={<span className="inline-flex items-center gap-2 flex-wrap justify-end">
               <Selettore soloTitolari={soloTitolari} onChange={onSolo} />{gSA ? `${gSA}ª giornata` : null}</span>}>
      {incontri.length === 0 ? <Vuoto>Calendario Serie A non disponibile per questa giornata.</Vuoto> : (
        incontri.map(p => (
          <div key={p.n_partita} className="px-4 py-3 border-b border-white/[0.03] last:border-0">
            <p className="text-[10px] font-mono text-slate-600 mb-1.5">{fmtPartita(p.data, p.ora)}</p>
            <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] gap-3 items-start">
              <div className="min-w-0 space-y-1.5">
                <p className="text-sm font-semibold text-slate-200 truncate">{p.casa}</p>
                <Giocatori lista={filtra(p.giocatori_casa)} perId={perId} allinea="text-left" />
              </div>
              <span className="text-xs text-slate-600 font-mono pt-0.5">vs</span>
              <div className="min-w-0 space-y-1.5">
                <p className="text-sm font-semibold text-slate-200 truncate">{p.ospite}</p>
                <Giocatori lista={filtra(p.giocatori_ospite)} perId={perId} allinea="text-right" />
              </div>
            </div>
          </div>
        ))
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Giocatori delle formazioni inserite dalle squadre del turno, raggruppati per partita di Serie A: quelli di una squadra
        affrontano i giocatori dell’altra. In verde i titolari, in grigio la panchina; a destra del nome il logo della squadra fanta che lo schiera.
      </p>
    </Section>
  )
}

// ── Casa / fuori casa ────────────────────────────────────────

function WidgetCasaFuori({ data, soloTitolari, onSolo }) {
  const perId = new Map(data.squadre.map(s => [s.id, s]))
  const righe = data.serie_a.squadre.map(s => {
    const g = soloTitolari ? s.giocatori.filter(x => x.titolare) : s.giocatori
    const casa = g.filter(x => x.casa === true).length
    const tras = g.filter(x => x.casa === false).length
    return { s, squadra: perId.get(s.id), tot: g.length, casa, tras, senza: g.length - casa - tras }
  }).filter(r => r.squadra)

  return (
    <Section title="Casa / fuori casa" icon={Home} right={<Selettore soloTitolari={soloTitolari} onChange={onSolo} />}>
      {righe.length === 0 ? <Vuoto>Nessuna squadra in campo.</Vuoto> : (
        <div className="p-4 space-y-4">
          {righe.map(r => (
            <div key={r.s.id} className="space-y-1.5">
              <div className="flex items-center gap-2 min-w-0">
                <TeamLogo logo={r.squadra.logo} nome={r.squadra.nome} size="xs" />
                <span className="text-sm text-slate-200 font-medium truncate">{r.squadra.nome}</span>
              </div>
              {r.s.stato !== 'inserita' ? (
                <p className="text-xs text-slate-600 pl-7">
                  {r.s.stato === 'nascosta' ? 'Formazione nascosta fino alla prima partita di Serie A.' : 'Formazione non ancora inserita.'}
                </p>
              ) : (
                <div className="pl-7 space-y-1.5">
                  <BarraPerc label="In casa" valore={r.casa} totale={r.tot} colore="bg-grass-500" dx={`${r.casa}`} />
                  <BarraPerc label="Trasferta" valore={r.tras} totale={r.tot} colore="bg-sky-500" dx={`${r.tras}`} />
                  <p className="text-[11px] text-slate-600 flex items-center gap-1.5">
                    <Home className="w-3 h-3" /> {r.casa} <span>·</span> <Plane className="w-3 h-3" /> {r.tras}
                    {r.senza > 0 && <span>· {r.senza} senza partita (riposo o squadra non determinata)</span>}
                    <span>· {r.tot} giocatori</span>
                  </p>
                </div>
              )}
            </div>
          ))}
        </div>
      )}
      <p className="px-4 pb-3 text-[11px] text-slate-600">
        Per ogni formazione inserita, quanti giocatori hanno la propria squadra di Serie A in casa e quanti in trasferta nella giornata.
      </p>
    </Section>
  )
}

export default function SezioneSerieALega({ data }) {
  const [soloTitolari, setSoloTitolari] = useState(true)
  return (
    <div className="space-y-6">
      <StatoFormazioni data={data} />
      <WidgetIncontri data={data} soloTitolari={soloTitolari} onSolo={setSoloTitolari} />
      <WidgetCasaFuori data={data} soloTitolari={soloTitolari} onSolo={setSoloTitolari} />
    </div>
  )
}
