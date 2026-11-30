import { useState } from 'react'
import { useApp } from '../context/AppContext'
import { useFetch } from '../hooks/useFetch'
import { getGenerale } from '../api/client'
import { PageHeader, LoadingState, ErrorState, EmptyState, SignBadge, TrendIcon } from '../components/ui'
import { ChevronUp, ChevronDown } from 'lucide-react'
import { Link } from 'react-router-dom'
import TeamLogo from '../components/TeamLogo'

// Badge di posizione: campione (1°), secondo posto (2°), maglia nera (ultimo)
function posizioneInfo(i, totale) {
  const isLast = totale > 2 && i === totale - 1
  if (i === 0) {
    return {
      label: 'Campione',
      badgeClass: 'bg-gradient-to-br from-gold-300 to-gold-500 text-pitch-900 ring-1 ring-gold-300/60',
      rowBorderClass: 'border-l-2 border-l-gold-400',
    }
  }
  if (i === 1) {
    return {
      label: 'Secondo posto',
      badgeClass: 'bg-gradient-to-br from-slate-200 to-slate-400 text-pitch-900 ring-1 ring-slate-100/60',
      rowBorderClass: 'border-l-2 border-l-slate-300',
    }
  }
  if (isLast) {
    return {
      label: 'Maglia nera',
      badgeClass: 'bg-black text-white ring-1 ring-white/30',
      rowBorderClass: 'border-l-2 border-l-white/20 bg-black/20',
    }
  }
  return null
}

export default function Classifica() {
  const { stagione } = useApp()
  const [sortBy, setSortBy] = useState('punti')

  const { data, loading, error, refetch } = useFetch(
    () => getGenerale(stagione),
    [stagione]
  )

  if (loading) return <LoadingState label="Caricamento classifica..." />
  if (error)   return <ErrorState message={error} onRetry={refetch} />
  if (!data?.length) return <EmptyState label="Nessun dato per questa stagione" />

  const squadre = [...data].sort((a, b) => {
    if (sortBy === 'punti') return (b.punti - a.punti) || (b.golf - a.golf)
    if (sortBy === 'media') return b.media - a.media
    if (sortBy === 'golf')  return b.golf - a.golf
    return 0
  })

  // Miglior e peggior media (confronto sul valore reale, non su quello arrotondato).
  // Senza almeno due valori diversi non si evidenzia nulla.
  const medie = data.map(sq => Number(sq.media))
  const mediaMax = Math.max(...medie)
  const mediaMin = Math.min(...medie)
  const evidenziaMedie = mediaMax !== mediaMin

  const SortBtn = ({ col, label }) => (
    <button
      onClick={() => setSortBy(col)}
      className={`flex items-center gap-1 text-xs font-mono tracking-widest uppercase transition-colors ${
        sortBy === col ? 'text-grass-400' : 'text-slate-600 hover:text-slate-400'
      }`}
    >
      {label}
      {sortBy === col
        ? <ChevronDown className="w-3 h-3" />
        : <ChevronUp className="w-3 h-3 opacity-30" />}
    </button>
  )

  return (
    <div className="animate-fade-up">
      <PageHeader
        label="Campionato"
        title="Classifica Generale"
        subtitle={`Stagione ${stagione} / ${stagione + 1}`}
      />

      {/* Table */}
      <div className="card overflow-hidden">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-3 border-b border-white/5">
          <h2 className="text-sm font-semibold text-slate-300">Squadre</h2>
          <div className="flex items-center gap-4 flex-wrap">
            <span className="text-xs text-slate-600">Ordina per:</span>
            <SortBtn col="punti" label="Punti" />
            <SortBtn col="media" label="Media" />
            <SortBtn col="golf"  label="Gol" />
          </div>
        </div>

        <div className="overflow-x-auto">
        <table className="fanta-table sticky-2 min-w-[1240px]">
          <thead>
            <tr>
              <th className="w-10">#</th>
              <th>Squadra</th>
              <th className="text-center">PG</th>
              <th className="text-center bg-grass-500/10">Pts</th>
              <th className="text-center">V</th>
              <th className="text-center">P</th>
              <th className="text-center">S</th>
              <th className="text-center">GF</th>
              <th className="text-center">GS</th>
              <th className="text-center bg-sky-500/10 !text-sky-300">Media</th>
              <th className="text-center">Media A</th>
              <th className="text-center" title="Media punteggio squadra senza modificatori (difesa, centrocampo, attacco) e fattore casa">Media pura</th>
              <th className="text-center" title="Media punteggio avversarie senza modificatori (difesa, centrocampo, attacco) e fattore casa">Media A pura</th>
              <th className="text-center">Max</th>
              <th className="text-center">Min</th>
              <th className="text-center">Mod D</th>
              <th className="text-center">Mod C</th>
              <th className="text-center">Mod A</th>
              <th className="text-center">Trend</th>
            </tr>
          </thead>
          <tbody>
            {squadre.map((sq, i) => {
              const pos = posizioneInfo(i, squadre.length)
              return (
                <tr
                  key={sq.id_squadra}
                  className={`border-b border-white/[0.03] transition-colors hover:bg-white/[0.02] ${
                    pos ? pos.rowBorderClass : ''
                  }`}
                >
                  <td className="px-4 py-3 text-center">
                    {pos ? (
                      <span
                        title={pos.label}
                        className={`inline-flex items-center justify-center w-7 h-7 rounded-full text-sm font-bold text-display ${pos.badgeClass}`}
                      >
                        {i + 1}
                      </span>
                    ) : (
                      <span className="text-display font-bold text-lg text-slate-600">{i + 1}</span>
                    )}
                  </td>
                  <td className="px-4 py-3">
                    <Link
                      to={`/squadre/${sq.id_squadra}`}
                      className="flex items-center gap-3 group"
                    >
                      <TeamLogo logo={sq.logo} nome={sq.squadra} size="sm" />
                      <span className="font-medium text-slate-200 group-hover:text-grass-400 transition-colors text-sm">
                        {sq.squadra}
                      </span>
                    </Link>
                  </td>
                  <td className="px-4 py-3 text-center text-slate-400 text-sm">{sq.partiteg}</td>
                  <td className="px-3 py-3 text-center bg-grass-500/10 border-x border-grass-500/20">
                    <span className="text-display font-extrabold text-2xl text-grass-400">{sq.punti}</span>
                  </td>
                  <td className="px-4 py-3 text-center text-slate-400 text-sm">{sq.vinte}</td>
                  <td className="px-4 py-3 text-center text-slate-400 text-sm">{sq.nulle}</td>
                  <td className="px-4 py-3 text-center text-slate-400 text-sm">{sq.perse}</td>
                  <td className="px-4 py-3 text-center text-slate-300 text-sm">{sq.golf}</td>
                  <td className="px-4 py-3 text-center text-slate-500 text-sm">{sq.gols}</td>
                  <td className="px-3 py-3 text-center bg-sky-500/10 border-x border-sky-500/20">
                    {(() => {
                      const m = Number(sq.media)
                      const migliore = evidenziaMedie && m === mediaMax
                      const peggiore = evidenziaMedie && m === mediaMin
                      return (
                        <span
                          title={migliore ? 'Miglior media' : peggiore ? 'Peggior media' : undefined}
                          className={`inline-block min-w-[3.75rem] rounded-md px-2 py-0.5 text-display font-extrabold text-xl ${
                            migliore ? 'bg-grass-500/20 text-grass-300 ring-1 ring-grass-400/50'
                            : peggiore ? 'bg-red-500/20 text-red-400 ring-1 ring-red-400/50'
                            : 'text-sky-300'
                          }`}
                        >
                          {m.toFixed(2)}
                        </span>
                      )
                    })()}
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.media_a).toFixed(1)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-300">{Number(sq.media_pura).toFixed(2)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.media_a_pura).toFixed(2)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.maxp).toFixed(1)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.minp).toFixed(1)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.media_mod_dif).toFixed(2)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.media_mod_cc).toFixed(2)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <span className="font-mono text-xs text-slate-400">{Number(sq.media_mod_att).toFixed(2)}</span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <div className="flex justify-center">
                      <TrendIcon segno={sq.segno} />
                    </div>
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
        </div>
      </div>

      {/* Legend */}
      <div className="flex flex-wrap items-center gap-x-6 gap-y-2 mt-4 px-1">
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-gradient-to-br from-gold-300 to-gold-500 ring-1 ring-gold-300/60" />
          <span className="text-xs text-slate-600">Campione</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-gradient-to-br from-slate-200 to-slate-400 ring-1 ring-slate-100/60" />
          <span className="text-xs text-slate-600">Secondo posto</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-black ring-1 ring-white/30" />
          <span className="text-xs text-slate-600">Maglia nera</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-sm bg-grass-500/30 ring-1 ring-grass-400/60" />
          <span className="text-xs text-slate-600">Miglior media</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-sm bg-red-500/30 ring-1 ring-red-400/60" />
          <span className="text-xs text-slate-600">Peggior media</span>
        </div>
      </div>
    </div>
  )
}
