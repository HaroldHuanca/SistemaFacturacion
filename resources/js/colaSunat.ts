import { ref } from 'vue'

export type LoteReenvio = { id: number; total: number; procesados: number; aceptados: number }
type EstadoCola = {
    habilitada: boolean
    pendientes: number
    revision: number
    en_cola: number
    anteriores: number
    dia: string
    alerta_cierre: boolean
    mostrar_alerta: boolean
    lote: LoteReenvio | null
}

const ruta = '/api/v1/comprobantes/sunat-beta/cola'
export const colaSunat = ref<EstadoCola>()
let consulta: Promise<void> | undefined

export function consultarColaSunat() {
    consulta ??= fetch(ruta, { headers: { Accept: 'application/json' } })
        .then(async respuesta => {
            if (respuesta.ok && !respuesta.redirected) colaSunat.value = await respuesta.json()
        })
        .finally(() => { consulta = undefined })

    return consulta
}

export async function reenviarColaSunat() {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
    const respuesta = await fetch(ruta, {
        method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ datos_ficticios: true }),
    })
    if (respuesta.redirected) throw new Error('Tu sesión ha terminado.')
    const datos = await respuesta.json()
    if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudieron encolar los pendientes.')
    if (colaSunat.value) colaSunat.value = { ...colaSunat.value, lote: datos.lote }
    await consultarColaSunat()

    return datos.lote as LoteReenvio | null
}
