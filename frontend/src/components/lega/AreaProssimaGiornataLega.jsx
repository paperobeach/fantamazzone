// ============================================================
// Dashboard lega > Prossima giornata.
// Sezioni: Sintesi (Ultimi risultati, Storico incontri), Forma (Giocatori, Reparti) e Serie A
// (Incontri di Serie A, Casa/Fuori casa), per le squadre che giocano il prossimo turno della
// competizione scelta nella rotellina. Formule coerenti con l'area "Prepara la prossima partita"
// della Dashboard squadra: i valori arrivano da dashboard_lega_prossima.php
// (lib/ProssimaGiornataLega.php). Il filtro giocatori (Solo schierati / Intera rosa) vale per la
// sezione Forma.
// ============================================================
import { useState } from 'react'
import { useFetch } from '../../hooks/useFetch'
import { getDashboardLegaProssima } from '../../api/client'
import { LoadingState, ErrorState, EmptyState } from '../ui'
import { fmtDataOra } from '../dashboard/shared'
import { WidgetUltimiRisultati, WidgetStoricoIncontri, ULTIME_DEFAULT } from './ProssimaSintesiLega'
import SezioneFormaLega from './ProssimaFormaLega'
import SezioneSerieALega from './ProssimaSerieALega'

/** Sezioni della barra di navigazione fissa del tab (id = elemento con classe sezione-scroll). */
export const SEZIONI_PROSSIMA_LEGA = [
  { id: 'lpro-sintesi', label: 'Sintesi' },
  { id: 'lpro-forma',   label: 'Forma' },
  { id: 'lpro-serie_a', label: 'Serie A' },
]

function Blocco({ id, titolo, children }) {
  return (
    <div id={id} className="sezione-scroll space-y-3">
      <h2 className="text-xs uppercase tracking-widest text-slate-500">{titolo}</h2>
      {children}
    </div>
  )
}

export default function AreaProssimaGiornataLega({ stagione, competizione, vista = 'ROSA', vistaAlt = null }) {
  const champ = competizione === 'CHAMP'
  const { data, loading, error, refetch } = useFetch(
    stagione ? () => getDashboardLegaProssima(stagione, competizione) : null,
    [stagione, competizione]
  )
  const [nUltime, setNUltime] = useState(ULTIME_DEFAULT)

  const pronto = data && data.competizione === competizione
  if (error && !pronto) return <ErrorState message={error} onRetry={refetch} />
  if (!pronto) return <LoadingState label="Preparazione della prossima giornata..." />
  if (data.conclusa) return <EmptyState label="Campionato concluso: nessuna prossima giornata." />
  if (data.partite.length === 0) {
    return <EmptyState label={champ ? 'Nessun match di Champions in programma.' : 'Prossima giornata non disponibile.'} />
  }

  const scad = fmtDataOra(data.scadenza)
  return (
    <div className="space-y-6">
      <p className="text-xs text-slate-500 font-mono flex flex-wrap gap-x-3">
        <span>Giornata {data.giornata}{data.giornata_serie_a ? ` · ${data.giornata_serie_a}ª di Serie A` : ''}</span>
        {scad && <span>formazioni fino a {scad}</span>}
        {data.riposa.length > 0 && <span>riposa: {data.riposa.map(s => s.nome).join(', ')}</span>}
        {loading && <span className="text-slate-600">aggiornamento…</span>}
      </p>

      <Blocco id="lpro-sintesi" titolo="Sintesi">
        <div className="space-y-6">
          <WidgetUltimiRisultati data={data} n={nUltime} onN={setNUltime} champ={champ} />
          <WidgetStoricoIncontri data={data} champ={champ} />
        </div>
      </Blocco>
      <Blocco id="lpro-forma" titolo="Forma">
        <SezioneFormaLega data={data} vista={vista} vistaAlt={vistaAlt} champ={champ} />
      </Blocco>
      <Blocco id="lpro-serie_a" titolo="Serie A">
        <SezioneSerieALega data={data} />
      </Blocco>
    </div>
  )
}
