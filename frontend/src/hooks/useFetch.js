import { useState, useEffect, useCallback, useRef } from 'react'

/**
 * Hook generico per fetch asincroni.
 *
 * @param {Function|null} fetcher  Funzione che restituisce una Promise
 * @param {Array}         deps     Dipendenze (come useEffect)
 *
 * @returns {{ data, loading, error, refetch }}
 *
 * `error` è una stringa già pronta da mostrare all'utente: i messaggi vengono
 * costruiti da api/client.js (che traduce anche "Failed to fetch" & simili).
 *
 * Se una richiesta viene superata da una più recente (cambio filtro/stagione,
 * "Riprova" ripetuti) o il componente viene smontato, il suo esito viene
 * ignorato: così una risposta lenta e vecchia non sovrascrive quella nuova e
 * non compaiono errori fuori contesto.
 */
export function useFetch(fetcher, deps = []) {
  const [data,    setData]    = useState(null)
  const [loading, setLoading] = useState(false)
  const [error,   setError]   = useState(null)
  const reqId = useRef(0)

  const run = useCallback(async () => {
    if (!fetcher) return

    const id = ++reqId.current
    setLoading(true)
    setError(null)

    try {
      const result = await fetcher()
      if (id === reqId.current) setData(result)
    } catch (e) {
      if (id === reqId.current && e.name !== 'AbortError') setError(e.message ?? 'Errore sconosciuto')
    } finally {
      if (id === reqId.current) setLoading(false)
    }
  }, deps) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    run()
    // Smontaggio / cambio dipendenze: invalida la richiesta in corso
    return () => { reqId.current++ }
  }, [run])

  return { data, loading, error, refetch: run }
}
