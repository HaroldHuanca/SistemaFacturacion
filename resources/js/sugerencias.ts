export async function sugerencias<T>(url: string, q: string, signal: AbortSignal, campo = 'q'): Promise<T[]> {
    const query = new URLSearchParams({ [campo]: q })
    const response = await fetch(url + '?' + query, { signal, headers: { Accept: 'application/json' } })
    if (response.status === 401) window.location.assign('/acceso')
    if (!response.ok) throw new Error('No se pudo completar la búsqueda.')
    const content = await response.json() as { data?: T[]; existencias?: { data: T[] } }
    return content.data ?? content.existencias?.data ?? []
}
