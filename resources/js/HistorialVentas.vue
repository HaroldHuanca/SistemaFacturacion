<script setup lang="ts">
import ImprimirTicket from './ImprimirTicket.vue'
import { onMounted, onUnmounted, ref } from 'vue'
import Swal from 'sweetalert2'
import { confirmar } from './feedback'

type RespuestaBeta = { resultado: string; codigo: string | null; mensaje: string | null }
type Venta = { id: number; id_cierre: number | null; fecha_hora: string; cliente: string | null; estado: string; estado_fiscal: string; lineas: number; directa_vigente: number; enviable_beta: number; total: string; cobrado: string; comprobante: number | null; respuesta_beta: RespuestaBeta | null }
const columnas = ['Venta', 'Fecha', 'Cliente', 'Líneas', 'Total', 'Cobrado', 'Estado', 'Estado fiscal', 'Acciones']
const estadosBeta: Record<string, { titulo: string; icono: 'success' | 'warning' | 'error' | 'info'; clase: string }> = {
    aceptado: { titulo: 'Enviado a SUNAT Beta', icono: 'success', clase: 'text-teal-800' },
    observado: { titulo: 'Aceptado en Beta con observaciones', icono: 'warning', clase: 'text-amber-900' },
    rechazado: { titulo: 'Rechazado en SUNAT Beta', icono: 'error', clase: 'text-red-800' },
    error_soap: { titulo: 'Error devuelto por SUNAT Beta', icono: 'error', clase: 'text-red-800' },
    sin_conexion: { titulo: 'Sin conexión con SUNAT Beta', icono: 'warning', clase: 'text-amber-900' },
    incierto: { titulo: 'Resultado de SUNAT Beta por confirmar', icono: 'warning', clase: 'text-amber-900' },
    en_curso: { titulo: 'Envío a SUNAT Beta en curso', icono: 'info', clase: 'text-slate-700' },
}
const estadoBeta = (resultado: string) => estadosBeta[resultado] ?? { titulo: 'Respuesta de SUNAT Beta', icono: 'info' as const, clase: 'text-slate-700' }
const puedeCerrar = document.querySelector<HTMLMetaElement>('meta[name="puede-cerrar-caja"]')?.content === '1'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const resultadoCierre = ref('')
const fecha = ref('')
const filtro = ref('')
const historial = ref<{ data: Venta[]; current_page: number; last_page: number; sunat_beta: boolean }>()
const ocupado = ref(false)
const error = ref('')
const cola = ref<{ habilitada: boolean; pendientes: number; revision: number; en_cola: number }>()
let timer: number | undefined

async function consultarCola() {
    const respuesta = await fetch('/api/v1/comprobantes/sunat-beta/cola', { headers: { Accept: 'application/json' } })
    if (!respuesta.ok) return
    const anterior = cola.value
    const actual = await respuesta.json()
    cola.value = actual
    if (anterior?.habilitada && (['pendientes', 'en_cola', 'revision'] as const).some(clave => anterior[clave] !== actual[clave])) {
        await cargar(historial.value?.current_page)
    }
}

async function reenviarPendientes() {
    if (!await confirmar('Enviar todos los pendientes', 'Las boletas de prueba pendientes volverán a la cola. Revisa aparte las que tienen resultado incierto.', 'Encolar pendientes')) return
    ocupado.value = true
    try {
        const respuesta = await fetch('/api/v1/comprobantes/sunat-beta/cola', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ datos_ficticios: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudieron encolar los pendientes.')
        await consultarCola()
        await Swal.fire({ title: 'Boletas en cola', text: String(datos.encolados), icon: 'success' })
    } catch (fallo) {
        await Swal.fire({ title: 'SUNAT Beta', text: fallo instanceof Error ? fallo.message : 'No se pudo encolar.', icon: 'error' })
    } finally {
        ocupado.value = false
    }
}

function mostrarRespuestaBeta(respuesta: RespuestaBeta) {
    const estado = estadoBeta(respuesta.resultado)
    return Swal.fire({ title: estado.titulo, icon: estado.icono, text: [respuesta.codigo, respuesta.mensaje].filter(Boolean).join(' · ') })
}

async function enviarBeta(comprobante: number) {
    if (!await confirmar('Enviar a SUNAT Beta', 'Confirma que el cliente, los productos y los importes de esta operación son ficticios.', 'Enviar a Beta')) return
    ocupado.value = true
    try {
        const respuesta = await fetch('/api/v1/comprobantes/' + comprobante + '/sunat-beta', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ datos_ficticios: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo enviar el comprobante a Beta.')
        await cargar(historial.value?.current_page)
        await mostrarRespuestaBeta(datos)
    } catch (fallo) {
        await Swal.fire({ title: 'SUNAT Beta', icon: 'error', text: fallo instanceof Error ? fallo.message : 'No se pudo confirmar el envío.' })
    } finally {
        ocupado.value = false
    }
}

async function cargar(pagina = 1) {
    ocupado.value = true
    error.value = ''
    try {
        const query = new URLSearchParams({ fecha: filtro.value, page: String(pagina) })
        const respuesta = await fetch('/api/v1/ventas?' + query, { headers: { Accept: 'application/json' } })
        if (respuesta.status === 401) window.location.assign('/acceso')
        if (!respuesta.ok) throw new Error('No se pudo consultar el historial de ventas.')
        historial.value = await respuesta.json()
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo consultar el historial.'
    } finally {
        ocupado.value = false
    }
}

async function cobrar(venta: Venta) {
    if (!await confirmar('Pago recibido', 'Confirma la recepción de S/ ' + venta.total + ' en efectivo.', 'Pago recibido')) return
    ocupado.value = true
    error.value = ''
    try {
        const respuesta = await fetch('/api/v1/ventas/' + venta.id + '/cobro', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ efectivo_confirmado: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo confirmar el cobro.')
        resultadoCierre.value = 'Cobro registrado para la venta #' + venta.id + '.'
        await cargar(historial.value?.current_page)
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo confirmar el cobro.'
    } finally {
        ocupado.value = false
    }
}

async function cerrar() {
    const dia = fecha.value
    if (!await confirmar('Cerrar caja', 'Procesar las operaciones elegibles hasta ' + (dia || 'hoy') + '.', 'Cerrar caja')) return
    ocupado.value = true
    error.value = ''
    resultadoCierre.value = ''
    try {
        const respuesta = await fetch('/api/v1/ventas/cierre', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ fecha: dia || null, confirmado: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo cerrar la caja.')
        resultadoCierre.value = (datos.repetido ? 'Cierre existente' : 'Cierre registrado') + ' · '
            + datos.creados + ' lote(s) · S/ ' + datos.arrastre + ' para el siguiente cierre.'
        filtro.value = dia
        await cargar()
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo cerrar la caja.'
    } finally {
        ocupado.value = false
    }
}
onMounted(() => {
    void cargar()
    if (puedeCerrar) {
        void consultarCola().catch(() => {})
        timer = window.setInterval(() => {
            if (!ocupado.value && !document.hidden) void consultarCola().catch(() => {})
        }, 15_000)
    }
})
onUnmounted(() => window.clearInterval(timer))
</script>

<template>
    <main class="mx-auto max-w-6xl px-5 py-10">
        <h1 class="text-2xl font-semibold">Historial de ventas</h1>
        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="filtro = fecha; cargar()">
            <label>Fecha de venta (opcional)<input v-model="fecha" type="date" class="access-input mt-1"></label>
            <button class="access-button" :disabled="ocupado">Consultar</button>
            <button v-if="puedeCerrar" type="button" class="access-button" :disabled="ocupado" @click="cerrar">Cerrar caja</button>
        </form>
        <div v-if="cola?.habilitada" class="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <span>Pendientes de reenvío {{ cola.pendientes }} · En cola {{ cola.en_cola }} · Para revisión {{ cola.revision }}</span>
            <button type="button" class="access-button" :disabled="ocupado || cola.pendientes === 0" @click="reenviarPendientes">
                Enviar todos los pendientes
            </button>
        </div>
        <p v-if="resultadoCierre" role="status" class="mt-3 text-teal-800">{{ resultadoCierre }}</p>
        <p v-if="error" role="alert" class="mt-3 text-red-800">{{ error }}</p>
        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left">
                <thead class="bg-slate-100">
                    <tr>
                        <th v-for="label in columnas" :key="label" scope="col" class="p-3">{{ label }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="venta in historial?.data" :key="venta.id">
                        <td class="p-3 font-medium">#{{ venta.id }} <span v-if="venta.id_cierre" class="text-xs text-slate-600">Cierre interno</span></td><td class="whitespace-nowrap p-3">{{ venta.fecha_hora.slice(0, 19) }}</td>
                        <td class="p-3">{{ venta.cliente ?? 'Sin cliente identificado' }}</td><td class="p-3">{{ venta.lineas }}</td>
                        <td class="whitespace-nowrap p-3">S/ {{ venta.total }}</td><td class="whitespace-nowrap p-3">S/ {{ venta.cobrado }}</td>
                        <td class="p-3">{{ venta.estado }}</td>
                        <td class="min-w-48 p-3">
                            <template v-if="venta.respuesta_beta">
                                <strong :class="estadoBeta(venta.respuesta_beta.resultado).clase">{{ estadoBeta(venta.respuesta_beta.resultado).titulo }}</strong>
                                <p v-if="venta.respuesta_beta.codigo || venta.respuesta_beta.mensaje" class="whitespace-pre-line break-words text-sm">
                                    {{ [venta.respuesta_beta.codigo, venta.respuesta_beta.mensaje].filter(Boolean).join(' · ') }}
                                </p>
                            </template>
                            <template v-else>{{ venta.estado_fiscal }}</template>
                        </td>
                        <td class="p-3">
                            <button v-if="Number(venta.directa_vigente) && Number(venta.cobrado) === 0" type="button"
                                class="block underline" :disabled="ocupado" @click="cobrar(venta)">Pago recibido</button>
                            <template v-if="venta.comprobante">
                                <ImprimirTicket :comprobante="venta.comprobante" />
                                <a :href="'/api/v1/comprobantes/' + venta.comprobante + '/pdf-a4'" target="_blank" rel="noopener" class="mr-2 underline">PDF A4</a>
                                <a :href="'/api/v1/comprobantes/' + venta.comprobante + '/pdf-58'" target="_blank" rel="noopener" class="mr-2 underline">PDF 58 mm</a>
                                <a :href="'/api/v1/comprobantes/' + venta.comprobante + '/xml'" class="underline">XML</a>
                                <button v-if="venta.respuesta_beta && ['aceptado', 'observado'].includes(venta.respuesta_beta.resultado)" type="button"
                                    class="mt-2 block underline" @click="mostrarRespuestaBeta(venta.respuesta_beta)">
                                    Ver respuesta de Beta
                                </button>
                                <button v-else-if="historial?.sunat_beta && Number(venta.enviable_beta)" type="button"
                                    class="access-button mt-2 block" :disabled="ocupado" @click="enviarBeta(venta.comprobante)">
                                    Enviar a SUNAT Beta
                                </button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="!historial?.data.length"><td :colspan="columnas.length" class="p-4">{{ ocupado ? 'Consultando…' : 'No hay ventas para mostrar.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="historial && historial.last_page > 1" class="mt-4 flex items-center gap-3" aria-label="Páginas del historial">
            <button class="access-button" type="button" :disabled="ocupado || historial.current_page <= 1" @click="cargar(historial.current_page - 1)">Anterior</button>
            <span>Página {{ historial.current_page }} de {{ historial.last_page }}</span>
            <button class="access-button" type="button" :disabled="ocupado || historial.current_page >= historial.last_page" @click="cargar(historial.current_page + 1)">Siguiente</button>
        </nav>
    </main>
</template>
