import { useEffect, useState } from 'react'
import { Spinner } from './ui'
import { Avviso, BTN_PRIMARY, BTN_DANGER } from './AiUi'
import { Save, Trash2, Plus, ArrowLeft, CheckCircle2, AlertTriangle } from 'lucide-react'

// Sezioni del racconto di ogni partita (scheda "Sezioni dell'articolo" di
// "Impostazioni articoli"): titolo, istruzioni, ordine e attivazione stanno
// tutti sul DB (NEW_AI_ISTRUZIONI_PARTI); se ne possono creare di nuove.
export default function AiPartiArticolo({ chiama }) {
  const [dati, setDati] = useState(null)       // { parti[], max_istruzioni, max_caratteri }
  const [form, setForm] = useState(null)       // sezione in modifica (parte '' = nuova)
  const [busy, setBusy] = useState(false)
  const [conferma, setConferma] = useState(false)
  const [msg, setMsg] = useState(null)
  const [errore, setErrore] = useState(null)

  useEffect(() => {
    chiama('parti', 'elenco').then(setDati).catch(e => setErrore(e.message))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const apri = (s) => {
    setMsg(null); setErrore(null); setConferma(false)
    setForm(s ? { ...s } : {
      parte: '', titolo: '', istruzioni: '', testo: '', attivo: 'Y',
      ordine: Math.min(9999, Math.max(0, ...dati.parti.map(p => p.ordine)) + 10),
    })
  }
  const chiudi = () => { setForm(null); setErrore(null); setConferma(false) }
  const campo = (k, v) => setForm(f => ({ ...f, [k]: v }))

  const esegui = async (azione, corpo, messaggio) => {
    setBusy(true); setErrore(null); setMsg(null)
    try {
      setDati(await chiama('parti', azione, corpo))
      setForm(null)
      setMsg(messaggio)
    } catch (e) {
      setErrore(e.message)
    } finally {
      setBusy(false); setConferma(false)
    }
  }

  const attive = dati?.parti.filter(p => p.attivo === 'Y') ?? []

  return (
    <div className="space-y-4">
      {msg && <Avviso tono="green" icona={CheckCircle2}>{msg}</Avviso>}
      {errore && <Avviso tono="red">{errore}</Avviso>}
      {!dati && !errore && <Spinner />}

      {/* ───────── ELENCO ───────── */}
      {dati && !form && (
        <div className="space-y-2">
          <div className="flex items-start justify-between gap-3">
            <p className="text-xs text-slate-500">
              Ogni partita viene raccontata seguendo queste sezioni, nell'ordine indicato, in un unico testo senza
              titoli. Le modifiche valgono per tutti i prossimi articoli.
            </p>
            <button type="button" onClick={() => apri(null)} className={`${BTN_PRIMARY} flex-shrink-0`}>
              <Plus className="w-4 h-4" /> Nuova
            </button>
          </div>
          {dati.parti.map(p => (
            <button
              key={p.parte} type="button" onClick={() => apri(p)}
              className={`card w-full text-left p-4 hover:border-white/20 transition-colors ${p.attivo === 'N' ? 'opacity-60' : ''}`}
            >
              <div className="flex flex-wrap items-center gap-2">
                <p className="font-medium text-slate-200">
                  {p.attivo === 'Y' && `${attive.indexOf(p) + 1}. `}{p.titolo}
                </p>
                {p.attivo === 'N' && <span className="stat-pill">Disattivata</span>}
              </div>
              <p className="text-xs text-slate-500 mt-1 line-clamp-2">{p.istruzioni}</p>
              <p className="text-[11px] text-slate-600 mt-1">
                ordine {p.ordine}{p.testo && ' · con ulteriori istruzioni'}
              </p>
            </button>
          ))}
        </div>
      )}

      {/* ───────── MODIFICA / NUOVA ───────── */}
      {dati && form && (
        <div className="space-y-4">
          <button type="button" onClick={chiudi} className="inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-300">
            <ArrowLeft className="w-4 h-4" /> Torna alle sezioni
          </button>
          <div className="card p-5 space-y-4">
            <h3 className="font-semibold text-slate-200">{form.parte ? 'Modifica sezione' : 'Nuova sezione'}</h3>
            <div>
              <label htmlFor="s-titolo" className="text-xs text-slate-600 mb-1 block">Titolo (guida l'AI, non compare nell'articolo)</label>
              <input id="s-titolo" type="text" maxLength={100} value={form.titolo}
                onChange={e => campo('titolo', e.target.value)} className="fanta-input" />
            </div>
            <div>
              <label htmlFor="s-istruzioni" className="text-xs text-slate-600 mb-1 block">Istruzioni</label>
              <textarea id="s-istruzioni" rows={12} maxLength={dati.max_istruzioni} value={form.istruzioni}
                onChange={e => campo('istruzioni', e.target.value)}
                placeholder="Una indicazione per riga, preceduta da un trattino" className="fanta-input leading-relaxed" />
              <p className="text-[11px] text-slate-600 mt-1">{form.istruzioni.length} / {dati.max_istruzioni} caratteri</p>
            </div>
            <div>
              <label htmlFor="s-testo" className="text-xs text-slate-600 mb-1 block">
                Ulteriori istruzioni (facoltative: prevalgono su quelle qui sopra)
              </label>
              <textarea id="s-testo" rows={4} maxLength={dati.max_caratteri} value={form.testo}
                onChange={e => campo('testo', e.target.value)} className="fanta-input leading-relaxed" />
              <p className="text-[11px] text-slate-600 mt-1">{form.testo.length} / {dati.max_caratteri} caratteri</p>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
              <div>
                <label htmlFor="s-ordine" className="text-xs text-slate-600 mb-1 block">Ordine (i numeri bassi vengono prima)</label>
                <input id="s-ordine" type="number" min={0} max={9999} value={form.ordine}
                  onChange={e => campo('ordine', e.target.value)} className="fanta-input" />
              </div>
              <label className="flex items-center gap-2 text-sm text-slate-300 pb-2 cursor-pointer">
                <input type="checkbox" checked={form.attivo === 'Y'}
                  onChange={e => campo('attivo', e.target.checked ? 'Y' : 'N')} />
                Attiva (inclusa nel racconto)
              </label>
            </div>
            <p className="text-[11px] text-slate-600">
              L'AI usa solo i dati già forniti per ogni partita: una sezione su dati non disponibili viene saltata.
              La lunghezza del racconto non cambia aggiungendo sezioni.
            </p>
          </div>
          <div className="flex flex-wrap gap-3">
            <button type="button" disabled={busy || !form.titolo.trim() || !form.istruzioni.trim()}
              onClick={() => esegui('salva', { ...form, ordine: Number(form.ordine) }, 'Sezione salvata.')} className={BTN_PRIMARY}>
              {busy ? <Spinner size="sm" /> : <Save className="w-4 h-4" />} Salva sezione
            </button>
            {form.parte && (!conferma ? (
              <button type="button" disabled={busy} onClick={() => setConferma(true)} className={BTN_DANGER}>
                <Trash2 className="w-4 h-4" /> Elimina
              </button>
            ) : (
              <button type="button" disabled={busy} className={BTN_DANGER}
                onClick={() => esegui('elimina', { parte: form.parte }, 'Sezione eliminata.')}>
                <AlertTriangle className="w-4 h-4" /> Conferma eliminazione
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  )
}
