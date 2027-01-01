<script setup lang="ts">
import Accion from './Accion.vue'
import ComprobanteAcciones from './ComprobanteAcciones.vue'
import Devoluciones from './Devoluciones.vue'
import BajaFiscalAcciones, { estadoBaja, type BajaFiscal } from './BajaFiscalAcciones.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { Hourglass } from 'lucide-vue-next'
import { colaSunat, reenviarColaSunat } from './colaSunat'
import Swal from 'sweetalert2'
import { confirmar } from './feedback'

type RespuestaBeta = { fecha_resumen?: string | null; resultado: string; codigo: string | null; mensaje: string | null }
type Individual = { resultado: string; codigo?: string; mensaje: string; cdr?: boolean }
type Venta = { individual?: Individual; puede_enviar_individual?: boolean; envio_por_cola?: boolean; baja_beta: BajaFiscal | null; puede_baja_beta: boolean; folio: string | null; motivo_nota: string | null; id: number; id_cierre: number | null; fecha_hora: string; cliente: string | null; estado: string; estado_fiscal: string; lineas: number; directa_vigente: number; enviable_beta: number; beta_producto_no_admitido: boolean; total: string; cobrado: string; reembolsado: string; comprobante: number | null; respuesta_beta: RespuestaBeta | null }
const columnas = ['Venta', 'Comprobante', 'Fecha', 'Cliente', 'Líneas', 'Total', 'Cobrado', 'Estado', 'Estado fiscal', 'Acciones']
const estadosBeta: Record<string, { titulo: string; icono: 'success' | 'warning' | 'error' | 'info'; clase: string }> = {
    aceptado: { titulo: 'Enviado a SUNAT Beta', icono: 'success', clase: 'text-teal-800' },
    observado: { titulo: 'Aceptado en Beta con observaciones', icono: 'warning', clase: 'text-amber-900' },
    rechazado: { titulo: 'Rechazado en SUNAT Beta', icono: 'error', clase: 'text-red-800' },
    error_soap: { titulo: 'Error devuelto por SUNAT Beta', icono: 'error', clase: 'text-red-800' },
    sin_conexion: { titulo: 'Sin conexión con SUNAT Beta', icono: 'warning', clase: 'text-amber-900' },
    incierto: { titulo: 'Resultado de SUNAT Beta por confirmar', icono: 'warning', clase: 'text-amber-900' },
    generado: { titulo: 'Incluido en resumen pendiente de envío', icono: 'info', clase: 'text-slate-700' },
    en_proceso: { titulo: 'Resumen en proceso en SUNAT Beta', icono: 'info', clase: 'text-slate-700' },
    en_curso: { titulo: 'Envío a SUNAT Beta en curso', icono: 'info', clase: 'text-slate-700' },
}
const estadoBeta = (resultado: string) => estadosBeta[resultado] ?? { titulo: 'Respuesta de SUNAT Beta', icono: 'info' as const, clase: 'text-slate-700' }
const puedeCerrar = document.querySelector<HTMLMetaElement>('meta[name="puede-cerrar-caja"]')?.content === '1'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const resultadoCobro = ref('')
const fecha = ref('')
const filtro = ref('')
const historial = ref<{ data: Venta[]; current_page: number; last_page: number; sunat_beta: boolean }>()
const ocupado = ref(false)
const error = ref('')
const preparandoReenvio = ref(false)
const lote = computed(() => colaSunat.value?.lote)
const reenviando = computed(() => !!lote.value && lote.value.procesados < lote.value.total)

async function reenviarPendientes() {
    if (!await confirmar('Reenviar pendientes', 'Confirma que todos los comprobantes del piloto son ficticios. Se incluirán también los pendientes de días anteriores.', 'Reenviar')) return
    preparandoReenvio.value = true
    try {
        if (!await reenviarColaSunat()) {
            await Swal.fire('Sin pendientes de reenvío', 'Revisa por separado los comprobantes que requieren verificación.', 'info')
        }
    } catch (fallo) {
        await Swal.fire('SUNAT Beta', fallo instanceof Error ? fallo.message : 'No se pudo iniciar el reenvío.', 'error')
    } finally {
        preparandoReenvio.value = false
    }
}

function mostrarRespuestaBeta(respuesta: RespuestaBeta) {
    const estado = estadoBeta(respuesta.resultado)
    return Swal.fire({ title: estado.titulo, icon: estado.icono, text: [respuesta.codigo, respuesta.mensaje].filter(Boolean).join(' · ') })
}

function mostrarIndividual(folio: string | null, respuesta: Individual) {
    const titulos: Record<string, string> = {
        aceptado: 'Aceptada sin observaciones en el CDR', observado: 'Aceptada con observaciones',
        rechazado: 'Rechazada', error_soap: 'Error SOAP sin CDR', incierto: 'Envío por confirmar',
    }
    return Swal.fire({
        titleText: folio + ' · ' + (titulos[respuesta.resultado] ?? 'Revisar respuesta'),
        icon: respuesta.resultado === 'aceptado' ? 'success' : 'warning',
        text: [respuesta.codigo, respuesta.mensaje].filter(Boolean).join(' · '),
    })
}

async function enviarIndividual(venta: Venta) {
    if (!venta.puede_enviar_individual || ocupado.value) return
    if (!await confirmar('Enviar boleta real a SUNAT', venta.folio + ' · S/ ' + venta.total +
        '. Confirma que revisaste el XML y que esta venta no se emitió en otro sistema.', 'Enviar solo esta boleta')) return
    ocupado.value = true
    try {
        const respuesta = await fetch('/api/v1/comprobantes/' + venta.comprobante + '/sunat-produccion', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ confirmar_produccion: true, folio: venta.folio }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'Revisa el estado de la boleta.')
        await mostrarIndividual(venta.folio, datos)
    } catch (fallo) {
        await Swal.fire({ title: 'Verifica el historial antes de repetir', icon: 'warning',
            text: fallo instanceof Error ? fallo.message : 'No se pudo confirmar el envío.' })
    } finally {
        ocupado.value = false
        await cargar(historial.value?.current_page)
    }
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
        resultadoCobro.value = 'Cobro registrado para la venta #' + venta.id + '.'
        await cargar(historial.value?.current_page)
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo confirmar el cobro.'
    } finally {
        ocupado.value = false
    }
}

onMounted(() => { void cargar() })
watch(() => [colaSunat.value?.pendientes, colaSunat.value?.en_cola, colaSunat.value?.revision, lote.value?.procesados].join('/'), () => {
    if (!ocupado.value && !document.hidden) void cargar(historial.value?.current_page)
})
</script>

<template>
    <main class="mx-auto pb-12">
        <h1 class="text-2xl font-semibold">Historial de ventas</h1>
        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="filtro = fecha; cargar()">
            <label>Fecha de venta (opcional)<input v-model="fecha" type="date" class="access-input mt-1"></label>
            <Accion icono="buscar" etiqueta="Consultar" tipo="submit" texto estilo="primario" :disabled="ocupado" />
        </form>
        <div v-if="colaSunat?.habilitada" class="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <span>Por reenviar {{ colaSunat.pendientes }} · En cola {{ colaSunat.en_cola }} · Para revisión {{ colaSunat.revision }}</span>
            <Accion icono="reintentar" etiqueta="Reenviar pendientes" texto estilo="primario"
                :disabled="preparandoReenvio || reenviando || colaSunat.pendientes === 0" @click="reenviarPendientes" />
        </div>
        <div v-if="lote && colaSunat?.habilitada" role="status" aria-live="polite"
            class="mt-3 max-w-xl space-y-2 rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-800">
            <p class="flex items-center gap-2 font-semibold">
                <Hourglass v-if="reenviando" :size="16" class="motion-safe:animate-spin" aria-hidden="true" />
                {{ reenviando ? 'Reenvío en curso' : 'Último reenvío finalizado' }} · {{ lote.procesados }}/{{ lote.total }} procesados
            </p>
            <progress class="block w-full accent-teal-700" aria-label="Avance del reenvío" :value="lote.procesados" :max="lote.total" />
            <p v-if="reenviando">Mantén encendido el servidor hasta que terminen los envíos.</p>
            <p v-else>{{ lote.aceptados }} aceptados · {{ lote.total - lote.aceptados }} pendientes o para revisión</p>
        </div>
        <p v-if="resultadoCobro" role="status" class="mt-3 text-teal-800">{{ resultadoCobro }}</p>
        <p v-if="error" role="alert" class="mt-3 text-red-800">{{ error }}</p>
        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="caja-tabla-ancha caja-tabla-movil w-full text-left" role="table">
                <thead role="rowgroup" class="bg-slate-100">
                    <tr role="row">
                        <th role="columnheader" v-for="label in columnas" :key="label" scope="col" class="p-3">{{ label }}</th>
                    </tr>
                </thead>
                <tbody role="rowgroup" class="divide-y divide-slate-200">
                    <tr role="row" v-for="venta in historial?.data" :key="venta.id">
                        <td role="cell" class="p-3 font-medium" data-etiqueta="Venta">#{{ venta.id }} <span v-if="venta.id_cierre" class="text-xs text-slate-600">Cierre interno</span></td>
                        <td role="cell" class="whitespace-nowrap p-3" data-etiqueta="Comprobante"><strong>{{ venta.folio ?? 'Sin emitir' }}</strong></td>
                        <td role="cell" class="whitespace-nowrap p-3" data-etiqueta="Fecha">{{ venta.fecha_hora.slice(0, 19) }}</td>
                        <td role="cell" class="p-3" data-etiqueta="Cliente">{{ venta.cliente ?? 'Sin cliente identificado' }}</td>
                        <td role="cell" class="p-3" data-etiqueta="Líneas">{{ venta.lineas }}</td>
                        <td role="cell" class="whitespace-nowrap p-3" data-etiqueta="Total">S/ {{ venta.total }}</td>
                        <td role="cell" class="whitespace-nowrap p-3" data-etiqueta="Cobrado">S/ {{ venta.cobrado }}
                            <span v-if="Number(venta.reembolsado) > 0" class="block text-sm text-amber-900">Devuelto S/ {{ venta.reembolsado }}</span>
                        </td>
                        <td role="cell" class="p-3" data-etiqueta="Estado">
                            {{ venta.motivo_nota === '01' ? 'Operación anulada por nota' :
                                venta.motivo_nota === '06' ? 'Devolución total' :
                                venta.motivo_nota === '07' ? 'Devolución por ítem' : venta.estado }}
                        </td>
                        <td role="cell" class="min-w-48 p-3" data-etiqueta="Estado fiscal">
                            <template v-if="venta.baja_beta">
                                <strong>{{ estadoBaja(venta.baja_beta.estado) }}</strong>
                                <p class="break-words text-sm">
                                    {{ venta.baja_beta.tipo }}-{{ venta.baja_beta.fecha_folio.replaceAll('-', '') }}-{{ venta.baja_beta.correlativo }}
                                    <template v-if="venta.baja_beta.ticket"> · Ticket {{ venta.baja_beta.ticket }}</template>
                                </p>
                                <p v-if="venta.baja_beta.mensaje" class="break-words text-sm">
                                    {{ [venta.baja_beta.codigo, venta.baja_beta.mensaje].filter(Boolean).join(' · ') }}
                                </p>
                            </template>
                            <template v-else-if="venta.respuesta_beta">
                                <strong :class="estadoBeta(venta.respuesta_beta.resultado).clase">{{ estadoBeta(venta.respuesta_beta.resultado).titulo }}</strong>
                                <p v-if="venta.respuesta_beta.codigo || venta.respuesta_beta.mensaje" class="whitespace-pre-line break-words text-sm">
                                    {{ [venta.respuesta_beta.codigo, venta.respuesta_beta.mensaje].filter(Boolean).join(' · ') }}
                                </p>
                                <a v-if="venta.respuesta_beta.fecha_resumen" class="block text-sm text-teal-800 underline"
                                    :href="'/ventas/resumenes?fecha=' + venta.respuesta_beta.fecha_resumen">Ver resumen diario</a>
                            </template>
                            <template v-else-if="historial?.sunat_beta && venta.comprobante && (venta.beta_producto_no_admitido || Number(venta.enviable_beta))">
                                <strong class="block text-slate-800">Comprobante generado localmente</strong>
                                <span v-if="venta.beta_producto_no_admitido" class="block text-sm text-amber-900">
                                    Envío a Beta bloqueado. Todas las líneas deben usar productos ficticios con código PILOTO-.
                                </span>
                                <span v-else class="block text-sm text-slate-600">Sin enviar a SUNAT Beta</span>
                            </template>
                            <span v-else-if="venta.envio_por_cola">En la cola de SUNAT Beta</span>
                            <template v-else>{{ venta.estado_fiscal }}</template>
                        </td>
                        <td role="cell" class="caja-celda-ancha p-3" data-etiqueta="Acciones">
                            <div class="caja-historial-acciones">
                                <Accion v-if="Number(venta.directa_vigente) && Number(venta.cobrado) === 0"
                                    icono="pago" etiqueta="Pago recibido" texto :disabled="ocupado" @click="cobrar(venta)" />
                                <template v-if="venta.comprobante">
                                    <Accion v-if="venta.puede_enviar_individual" icono="enviar" etiqueta="Enviar individual a SUNAT" texto
                                        :disabled="ocupado" @click="enviarIndividual(venta)" />
                                    <Accion v-if="venta.individual" icono="estado" etiqueta="Ver respuesta SUNAT" texto
                                        @click="mostrarIndividual(venta.folio, venta.individual)" />
                                    <Accion v-if="venta.individual?.cdr" icono="descargar" etiqueta="Descargar CDR" texto
                                        :href="'/api/v1/comprobantes/' + venta.comprobante + '/sunat-produccion/cdr'" />
                                    <ComprobanteAcciones :comprobante="venta.comprobante" />
                                    <div class="acciones">
                                        <BajaFiscalAcciones :comprobante="venta.comprobante" :baja="venta.baja_beta" :elegible="venta.puede_baja_beta"
                                            @actualizada="cargar(historial?.current_page)" />
                                        <Devoluciones v-if="puedeCerrar && (!venta.baja_beta || venta.baja_beta.estado === 'rechazado')" :comprobante="venta.comprobante" @registrada="cargar(historial?.current_page)" />
                                        <Accion v-if="venta.respuesta_beta && ['aceptado', 'observado'].includes(venta.respuesta_beta.resultado)"
                                            icono="estado" etiqueta="Ver respuesta de Beta" @click="mostrarRespuestaBeta(venta.respuesta_beta)" />
                                        <Accion v-else-if="historial?.sunat_beta && Number(venta.enviable_beta)" icono="enviar"
                                            etiqueta="Enviar a SUNAT Beta" texto :disabled="ocupado" @click="enviarBeta(venta.comprobante)" />
                                    </div>
                                </template>
                            </div>
                        </td>
                    </tr>
                    <tr role="row" v-if="!historial?.data.length"><td role="cell" :colspan="columnas.length" class="caja-celda-ancha p-4">{{ ocupado ? 'Consultando…' : 'No hay ventas para mostrar.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="historial && historial.last_page > 1" class="caja-paginacion mt-4 flex items-center gap-3" aria-label="Páginas del historial">
            <Accion icono="anterior" etiqueta="Anterior" :disabled="ocupado || historial.current_page <= 1" @click="cargar(historial.current_page - 1)" />
            <span>Página {{ historial.current_page }} de {{ historial.last_page }}</span>
            <Accion icono="siguiente" etiqueta="Siguiente" :disabled="ocupado || historial.current_page >= historial.last_page" @click="cargar(historial.current_page + 1)" />
        </nav>
    </main>
</template>
