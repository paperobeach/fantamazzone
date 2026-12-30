// ============================================================
// Dashboard lega
// Stessa struttura della Dashboard squadra: intestazione con pannello a
// scomparsa (prossima giornata / LIVE della giornata in corso), navigazione
// a tab (nell'URL: ?tab=...) e barra fissa di navigazione per sezione
// all'interno del tab.
// Tab sviluppati: Statistiche, Prossima giornata, Record giocatori, Record Squadre,
// Analisi finanziaria. Gli altri sono segnaposto.
// ============================================================
import { useCallback, useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { BarChart3, CalendarClock, ListOrdered, Trophy as TrophyIcon, Medal, Repeat, Euro } from 'lucide-react'
import { useApp } from '../context/AppContext'
import HeaderLega from '../components/lega/HeaderLega'
import AreaRecord, { SEZIONI_RECORD } from '../components/lega/AreaRecord'
import AreaRecordSquadre, { sezioniRecordSquadre } from '../components/lega/AreaRecordSquadre'
import AreaFinanza, { SEZIONI_FINANZA } from '../components/lega/AreaFinanza'
import AreaStatisticheLega, { SEZIONI_STATISTICHE_LEGA } from '../components/lega/AreaStatisticheLega'
import AreaProssimaGiornataLega, { SEZIONI_PROSSIMA_LEGA } from '../components/lega/AreaProssimaGiornataLega'
import { BarraSezioni, CONFIG_DEFAULT, visteAttive, vistaPrincipale, vistaAlternativa } from '../components/dashboard/NavSezioni'
import { AreaInArrivo } from '../components/dashboard/AreeMinori'

const TAB = [
  { value: 'statistiche', label: 'Statistiche',     icon: BarChart3 },
  { value: 'prossima',    label: 'Prossima giornata', icon: CalendarClock },
  { value: 'classifiche', label: 'Classifiche',     icon: ListOrdered },
  { value: 'record',      label: 'Record giocatori', icon: TrophyIcon },
  { value: 'squadre',     label: 'Record Squadre',  icon: Medal },
  { value: 'finanza',     label: 'Analisi finanziaria', icon: Euro },
  { value: 'mercato',     label: 'Mercato',         icon: Repeat },
]
const TAB_DEFAULT = 'statistiche'

// Sezioni della barra fissa di ogni tab (id = elemento con classe sezione-scroll)
const SEZIONI_TAB = {
  statistiche: SEZIONI_STATISTICHE_LEGA, prossima: SEZIONI_PROSSIMA_LEGA, classifiche: [], mercato: [],
  record: SEZIONI_RECORD, finanza: SEZIONI_FINANZA,
}

function NavTab({ value, onChange }) {
  // Su schermi stretti la barra scorre: il tab attivo resta sempre in vista
  const ref = useRef(null)
  useEffect(() => {
    const cont = ref.current
    const btn = cont?.querySelector('[aria-current="page"]')
    if (!btn) return
    const c = cont.getBoundingClientRect()
    const b = btn.getBoundingClientRect()
    cont.scrollLeft += (b.left - c.left) - (c.width - b.width) / 2
  }, [value])

  return (
    <div ref={ref} className="overflow-x-auto -mx-1 px-1 pb-1">
      <div className="flex gap-2 w-max">
        {TAB.map(({ value: v, label, icon: Icon }) => (
          <button key={v} onClick={() => onChange(v)} aria-current={value === v ? 'page' : undefined}
                  className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-sm whitespace-nowrap transition-all duration-150 ${
                    value === v
                      ? 'bg-grass-500/15 border-grass-500/40 text-grass-300'
                      : 'bg-pitch-900 border-white/5 text-slate-400 hover:text-slate-200 hover:border-white/15'}`}>
            <Icon className="w-4 h-4" /> {label}
          </button>
        ))}
      </div>
    </div>
  )
}

const CHIAVE_CONFIG = 'fanta_lega_config'
function leggiConfig() {
  try {
    const c = JSON.parse(sessionStorage.getItem(CHIAVE_CONFIG) || 'null')
    return {
      competizione: c?.competizione === 'CHAMP' ? 'CHAMP' : CONFIG_DEFAULT.competizione,
      viste: visteAttive(c),
    }
  } catch { return CONFIG_DEFAULT }
}

export default function DashboardLega() {
  const { ultimaStagione } = useApp()

  // Il tab è nell'URL: il tasto indietro del browser torna al tab precedente
  const [params, setParams] = useSearchParams()
  const tabUrl = params.get('tab')
  const tab = TAB.some(t => t.value === tabUrl) ? tabUrl : TAB_DEFAULT
  const setTab = useCallback(v => setParams(v === TAB_DEFAULT ? {} : { tab: v }), [setParams])
  useEffect(() => { window.scrollTo(0, 0) }, [tab])

  const [config, setConfigState] = useState(leggiConfig)
  const setConfig = useCallback(c => {
    setConfigState(c)
    try { sessionStorage.setItem(CHIAVE_CONFIG, JSON.stringify(c)) } catch { /* storage non disponibile */ }
  }, [])

  const vista = vistaPrincipale(config)        // in modalità duale: SCHIERATI
  const vistaAlt = vistaAlternativa(config)    // in modalità duale: ROSA, affiancata alla principale

  const sezioni = tab === 'squadre' ? sezioniRecordSquadre(config.competizione) : SEZIONI_TAB[tab] ?? []
  const titolo = TAB.find(t => t.value === tab)?.label

  return (
    <div className="animate-fade-up min-w-0 max-w-full [&_.grid>*]:min-w-0">
      <HeaderLega stagione={ultimaStagione} />

      <div className="mt-4 mb-3"><NavTab value={tab} onChange={setTab} /></div>

      <BarraSezioni sezioni={sezioni} config={config} onConfig={setConfig} soloCompetizione={tab !== 'statistiche' && tab !== 'prossima'}
                    senzaConfig={tab === 'finanza'} />

      {tab === 'statistiche' && (
        <AreaStatisticheLega stagione={ultimaStagione} competizione={config.competizione} vista={vista} vistaAlt={vistaAlt} />
      )}
      {tab === 'prossima' && (
        <AreaProssimaGiornataLega stagione={ultimaStagione} competizione={config.competizione} vista={vista} vistaAlt={vistaAlt} />
      )}
      {tab === 'record' && <AreaRecord competizione={config.competizione} />}
      {tab === 'squadre' && <AreaRecordSquadre competizione={config.competizione} />}
      {tab === 'finanza' && <AreaFinanza />}
      {(tab === 'classifiche' || tab === 'mercato') && <AreaInArrivo titolo={titolo} />}
    </div>
  )
}
