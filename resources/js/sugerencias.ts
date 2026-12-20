import Decimal from 'decimal.js'

export type FichaSugerida = {
    id: number | null
    id_producto: number
    descripcion: string
    nombre: string | null
    codigo: string | null
    precio_venta: string | null
    unidad: string
    unidad_fraccionable: boolean
}
export type PresentacionSugerida = FichaSugerida & { id: number; nombre: string; precio_venta: string }

export function sugerirPresentaciones(q: string, signal: AbortSignal): Promise<PresentacionSugerida[]> {
    return consultar({ q }, signal)
}

export function sugerirCatalogo(q: string, signal: AbortSignal): Promise<FichaSugerida[]> {
    return consultar({ q, catalogo: '1' }, signal)
}

export function presentacionPorBarras(codigo: string, signal?: AbortSignal): Promise<PresentacionSugerida[]> {
    return consultar({ codigo_barras: codigo }, signal)
}

async function consultar<T extends FichaSugerida>(parametros: Record<string, string>, signal?: AbortSignal): Promise<T[]> {
    const query = new URLSearchParams(parametros)
    const respuesta = await fetch('/api/v1/productos/presentaciones/sugerencias?' + query, {
        signal, headers: { Accept: 'application/json' },
    })
    if (respuesta.status === 401) window.location.assign('/acceso')
    if (!respuesta.ok) throw new Error('No se pudo consultar el catálogo.')
    return await respuesta.json() as T[]
}

export function textoPresentacion(item: FichaSugerida): string {
    const precio = item.precio_venta == null ? null : new Decimal(item.precio_venta)
    return [
        item.codigo ?? 'Sin código',
        item.descripcion,
        item.nombre,
        precio ? 'S/ ' + precio.toFixed(Math.max(2, precio.decimalPlaces())) : 'Sin precio de venta',
    ].filter(Boolean).join(' · ')
}
