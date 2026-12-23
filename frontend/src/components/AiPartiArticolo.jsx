import { useEffect, useState } from 'react'
import { Spinner } from './ui'
import { Avviso, BTN_PRIMARY } from './AiUi'
import { Save, CheckCircle2 } from 'lucide-react'

// Ulteriori istruzioni per le 4 parti del racconto di ogni partita
// (scheda "Parti dell'articolo" di "Profili ed episodi").
export default function AiPartiArticolo({ chiama }) {
  const [parti, setParti] = useState(null)
  const [testi, setTesti] = useState({})
  const [max, setMax] = useState(1500)
  const [busy, setBusy] = useState(null)      // codice della parte in salvataggio
  const [salvata, setSalvata] = useState(null)
  const [errore, setErrore] = useState(null)

  useEffect(() => {
    chiama('parti', 'elenco')
      .then(r => {
        setParti(r.parti)
        setMax(r.max_caratteri)
        setTesti(Object.fromEntries(r.parti.map(p => [p.parte, p.testo])))
      })
      .catch(e => setErrore(e.message))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const salva = async (parte) => {
    setBusy(parte); setErrore(null); setSalvata(null)
    try {
      const r = await chiama('parti', 'salva', { parte, testo: testi[parte] })
      setParti(r.parti)       // le bozze non salvate delle altre parti restano
      setSalvata(parte)
    } catch (e) {
      setErrore(e.message)
    } finally {
      setBusy(null)
    }
  }

  return (
    <div className="space-y-4">
      <p className="text-xs text-slate-500">
        Ogni partita viene raccontata in quattro parti, di seguito e senza titoli. Qui puoi aggiungere
        istruzioni per ciascuna: valgono per tutti i prossimi articoli e prevalgono su quelle di base.
      </p>
      {errore && <Avviso tono="red">{errore}</Avviso>}
      {!parti && !errore && <Spinner />}
      {parti?.map(p => (
        <div key={p.parte} className="card p-5 space-y-3">
          <h4 className="font-semibold text-slate-200">{p.titolo}</h4>
          <details>
            <summary className="cursor-pointer text-xs text-slate-500 hover:text-slate-300 select-none">
              Vedi le indicazioni di base
            </summary>
            <pre className="mt-2 whitespace-pre-wrap break-words text-[11px] leading-relaxed text-slate-500">{p.base}</pre>
          </details>
          <textarea
            aria-label={`Ulteriori istruzioni: ${p.titolo}`} rows={4} maxLength={max}
            value={testi[p.parte] ?? ''}
            onChange={e => { setTesti(t => ({ ...t, [p.parte]: e.target.value })); setSalvata(null) }}
            placeholder="Ulteriori istruzioni (facoltative)" className="fanta-input"
          />
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="text-[11px] text-slate-600">{(testi[p.parte] ?? '').length} / {max} caratteri</span>
            <button type="button" className={BTN_PRIMARY} onClick={() => salva(p.parte)}
              disabled={!!busy || (testi[p.parte] ?? '') === p.testo}>
              {busy === p.parte ? <Spinner size="sm" /> : <Save className="w-4 h-4" />} Salva
            </button>
          </div>
          {salvata === p.parte && <Avviso tono="green" icona={CheckCircle2}>Istruzioni salvate.</Avviso>}
        </div>
      ))}
    </div>
  )
}
