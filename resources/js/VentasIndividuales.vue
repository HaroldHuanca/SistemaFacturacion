<script setup lang="ts">
import Accion from './Accion.vue'
import ComprobanteAcciones from './ComprobanteAcciones.vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import Swal from 'sweetalert2'
import Decimal from 'decimal.js'
import { avisoSonoro, confirmar } from './feedback'
import { sugerirPresentaciones, textoPresentacion, type PresentacionSugerida } from './sugerencias'

type Sale = { id_venta: number | null; id: number; descripcion_producto: string; nombre_presentacion: string; cantidad: string; importe: string; fecha_hora: string; estado: number; cobrada: number; anulada: number; anulable: number; importe_anulacion: string; lineas_anulacion: number; seleccionable: boolean; afectacion: number; id_cobro: number | null; folio: string | null }
type Page<T> = { hoy: boolean; aviso_usb: number | null; audio_aviso_usb: boolean; data: T[]; current_page: number; last_page: number; total: number }
type Group = { total_confirmado?: string; ventas: number[]; solicitud_id: string }
type Pending = { lectura_usb?: number; presentacion: number; cantidad: string; solicita_comprobante: boolean | null; solicitud_id: string }

const salePath = '/api/v1/ventas-individuales'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const operator = document.querySelector<HTMLMetaElement>('meta[name="operador-id"]')?.content ?? ''
const storageKey = 'venta-pendiente:' + operator
const groupKey = 'cobro-pendiente:' + operator
const group = ref<Group>()
const marks = ref<Record<number, string>>({})
const selectedTotal = computed(() => Object.values(marks.value).reduce((sum, value) => sum.plus(value), new Decimal(0)).toFixed(2))
const selectedCount = computed(() => Object.keys(marks.value).length)
let timer: number | undefined
let background = false
let salesRequest = 0
const canVoid = document.querySelector<HTMLMetaElement>('meta[name="puede-anular"]')?.content === '1'
const voiding = ref<Sale>()
const voidContent = document.createElement('div')
const motivosAnulacion = ['Producto en mal estado', 'No pagó', 'Producto equivocado', 'Digitación incorrecta']
const motivoSeleccionado = ref('')
const reason = ref('')
const refunded = ref(false)

const buscador = ref<{ focus: () => void }>()
const date = ref('')
const appliedDate = ref('')
const sales = ref<Page<Sale>>()
const pending = ref<Pending>()
const busy = ref(false)
const message = ref('')
const comprobanteCobro = ref<number>()
const warning = ref('')
const error = ref('')
const claveAviso = 'ultimo-aviso-usb:' + operator
let ultimoAviso = Number(sessionStorage.getItem(claveAviso) ?? 0)

function productoNoEncontrado() {
    error.value = 'Producto no encontrado.'
    avisoSonoro('error')
}

class RequestError extends Error {
    constructor(public status: number, message: string) {
        super(message)
    }
}

async function request<T>(path: string, body?: { cantidad: string; anterior: string } | Pending | Group | { efectivo_confirmado: true } | { reembolso_confirmado?: true; motivo: string }): Promise<T> {
    const response = await fetch(path, {
        method: body ? 'POST' : 'GET',
        signal: AbortSignal.timeout(15000),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf,
            'X-Caja-Visible': document.hidden ? '0' : '1' },
        body: body ? JSON.stringify(body) : undefined,
    })
    if (response.status === 401) window.location.assign('/acceso')
    if (response.status === 419) throw new RequestError(419, 'Recarga la página y reintenta la misma solicitud.')
    const data = await response.json()
    if (!response.ok) {
        throw new RequestError(response.status, Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'No se pudo completar la operación.')
    }
    return data as T
}

async function run(action: () => Promise<void>) {
    busy.value = true
    message.value = ''
    comprobanteCobro.value = undefined
    warning.value = ''
    error.value = ''
    try {
        await action()
    } catch (failure) {
        avisoSonoro('error')
        error.value = failure instanceof Error ? failure.message : 'No se pudo completar la operación.'
    } finally {
        busy.value = false
    }
}

async function refreshSales(page = 1, automatic = false) {
    const parameters = new URLSearchParams({ page: String(page) })
    if (appliedDate.value) parameters.set('fecha', appliedDate.value)
    const fecha = appliedDate.value
    const version = ++salesRequest
    const data = await request<Page<Sale>>(salePath + '?' + parameters)
    if (version !== salesRequest || fecha !== appliedDate.value || (automatic && busy.value)) return
    sales.value = data
    if (data.aviso_usb && data.aviso_usb !== ultimoAviso && !document.hidden) {
        ultimoAviso = data.aviso_usb
        sessionStorage.setItem(claveAviso, String(ultimoAviso))
        error.value = 'Producto no encontrado.'
        if (data.audio_aviso_usb) avisoSonoro('error')
    }
    if (!group.value) {
        for (const venta of data.data) {
            if (!venta.seleccionable) delete marks.value[venta.id]
            else if (Object.hasOwn(marks.value, venta.id)) marks.value[venta.id] = venta.importe
        }
    }
}

function uuid(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16))
    bytes[6] = (bytes[6]! & 15) | 64
    bytes[8] = (bytes[8]! & 63) | 128
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}

function clearPending() {
    sessionStorage.removeItem(storageKey)
    pending.value = undefined
}

function submit(item?: PresentacionSugerida) {
    return run(async () => {
        const retrying = !!pending.value
        if (!pending.value) {
            if (!item) return
            const payload: Pending = {
                presentacion: item.id, cantidad: '1.00',
                solicita_comprobante: null,
                solicitud_id: uuid(),
            }
            sessionStorage.setItem(storageKey, JSON.stringify(payload))
            pending.value = payload
        }

        let result: { id: number; importe: string; advertencia_stock: boolean; stock_posterior: string }
        try {
            result = await request(salePath, pending.value)
        } catch (failure) {
            if (!retrying && failure instanceof RequestError && [409, 422].includes(failure.status)) {
                clearPending()
            }
            throw failure
        }
        clearPending()
        message.value = 'Venta #' + result.id + ' registrada por S/ ' + result.importe + '.'
        avisoSonoro('success')
        date.value = appliedDate.value = ''
        if (result.advertencia_stock) warning.value = 'El saldo quedó negativo (' + result.stock_posterior + ').'
        await refreshSales()
    }).finally(async () => { await nextTick(); buscador.value?.focus() })
}

function selectable(sale: Sale) {
    return !group.value && !busy.value && sale.seleccionable
}

function toggle(sale: Sale) {
    if (!selectable(sale)) return
    if (Object.hasOwn(marks.value, sale.id)) delete marks.value[sale.id]
    else marks.value[sale.id] = sale.importe
}

function selectAll() {
    return run(async () => {
        const params = new URLSearchParams({ pendientes: '1', fecha: appliedDate.value })
        const rows = await request<Pick<Sale, 'id' | 'importe'>[]>(salePath + '?' + params)
        marks.value = Object.fromEntries(rows.map(row => [row.id, row.importe]))
        if (!rows.length) message.value = 'No hay capturas pendientes de hoy.'
    })
}

async function editQuantity(sale: Sale) {
    if (!selectable(sale)) return
    const result = await Swal.fire({
        title: 'Cambiar cantidad', text: sale.descripcion_producto + ' · ' + sale.nombre_presentacion,
        input: 'text', inputValue: new Decimal(sale.cantidad).toString(),
        inputAttributes: { inputmode: 'decimal', maxlength: '10' },
        showCancelButton: true, cancelButtonText: 'Cancelar', confirmButtonText: 'Guardar',
        didOpen: () => Swal.getInput()?.select(),
        inputValidator: value => /^\d{1,6}([.,]\d{1,3})?$/.test(value) && Number(value.replace(',', '.')) > 0
            ? undefined : 'Ingresa una cantidad positiva con hasta tres decimales.',
    })
    if (!result.isConfirmed) return
    await run(async () => {
        const data = await request<{ importe: string; advertencia_stock: boolean; stock_posterior?: string }>(
            salePath + '/' + sale.id + '/cantidad', { cantidad: result.value.replace(',', '.'), anterior: sale.cantidad })
        if (Object.hasOwn(marks.value, sale.id)) marks.value[sale.id] = data.importe
        if (data.advertencia_stock) warning.value = 'El saldo quedó negativo (' + data.stock_posterior + ').'
        message.value = 'Cantidad actualizada · S/ ' + data.importe
        await refreshSales(sales.value?.current_page)
    })
}

async function collectSelection() {
    if (!group.value) {
        const ids = Object.keys(marks.value).map(Number)
        const total = selectedTotal.value
        if (!ids.length || !await confirmar('Pago recibido', 'Confirma que recibiste S/ ' + total + ' en efectivo por esta venta.', 'Pago recibido')) return
        group.value = { ventas: ids, total_confirmado: total, solicitud_id: uuid() }
        sessionStorage.setItem(groupKey, JSON.stringify(group.value))
    }

    await run(async () => {
        if (!group.value) return
        try {
            const data = await request<{ total: string; comprobante?: number; boleta_estado?: string; lineas_por_revisar?: number }>(salePath + '/cobros', group.value)
            sessionStorage.removeItem(groupKey)
            group.value = undefined
            marks.value = {}
            message.value = 'Pago recibido · S/ ' + data.total
            comprobanteCobro.value = data.comprobante
            if (data.comprobante) message.value += ' · Boleta generada'
            if (data.boleta_estado === 'pendiente_diaria') message.value += ' · Pendiente de boleta diaria'
            if (data.boleta_estado === 'sin_importe') message.value += ' · Sin importe para emitir boleta'
            if (data.boleta_estado === 'identificar_receptor') warning.value = 'El cobro se guardó. Identifica al cliente para revisar la emisión.'
            if (data.lineas_por_revisar) {
                warning.value += (warning.value ? ' ' : '') + data.lineas_por_revisar + ' línea(s) con afectación pendiente en el cobro.'
            }
            avisoSonoro('success')
            await refreshSales(sales.value?.current_page)
        } catch (failure) {
            if (failure instanceof RequestError && [409, 422].includes(failure.status)) {
                sessionStorage.removeItem(groupKey)
                group.value = undefined
                marks.value = {}
                await refreshSales(sales.value?.current_page)
            }
            throw failure
        }
    })
}

async function beginVoid(sale: Sale) {
    voiding.value = sale
    motivoSeleccionado.value = ''
    reason.value = ''
    refunded.value = false
    await nextTick()

    const result = await Swal.fire({
        titleText: 'Anular venta #' + sale.id,
        html: voidContent,
        showCancelButton: true,
        cancelButtonText: 'Cancelar',
        confirmButtonText: 'Anular venta',
        confirmButtonColor: '#b91c1c',
        focusConfirm: false,
        allowEnterKey: false,
        didOpen: () => voidContent.querySelector('select')?.focus(),
        preConfirm: () => {
            const motivo = motivoSeleccionado.value === 'otro' ? reason.value.trim() : motivoSeleccionado.value
            if (!motivo) {
                Swal.showValidationMessage(motivoSeleccionado.value === 'otro' ? 'Describe el motivo.' : 'Selecciona un motivo.')
                return false
            }
            if (sale.cobrada && !refunded.value) {
                Swal.showValidationMessage('Confirma la devolución del efectivo.')
                return false
            }
            return motivo
        },
    })
    voiding.value = undefined
    if (!result.isConfirmed) return
    const motivo = result.value

    return run(async () => {
        const resultado = await request<{ lineas_anuladas?: number }>(salePath + '/' + sale.id + '/anulacion', {
            motivo, reembolso_confirmado: sale.cobrada ? true : undefined,
        })
        message.value = (resultado.lineas_anuladas ?? 1) > 1
            ? 'Cobro conjunto anulado. Se repuso el inventario de todas las líneas.'
            : 'Venta #' + sale.id + ' anulada. Se repuso el inventario.'
        await refreshSales(sales.value?.current_page)
    })
}

onMounted(() => {
    void run(async () => {
        const saved = sessionStorage.getItem(storageKey)
        if (saved) pending.value = JSON.parse(saved) as Pending
        const savedGroup = sessionStorage.getItem(groupKey)
        if (savedGroup) group.value = JSON.parse(savedGroup) as Group
        await refreshSales()
    })
    timer = window.setInterval(async () => {
        if (document.hidden || busy.value || background) return
        background = true
        try { await refreshSales(sales.value?.current_page, true) }
        catch { /* La consulta se vuelve a intentar en la siguiente actualización. */ }
        finally { background = false }
    }, 750)
})
onUnmounted(() => window.clearInterval(timer))
</script>

<template>
    <main class="mx-auto pb-32">
        <h1 class="mt-3 text-3xl font-semibold">Ventas individuales</h1>
        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <div v-if="message" role="status" class="caja-resumen mt-4 flex flex-wrap items-center gap-3 rounded-xl p-3">
            <span>{{ message }}</span>
            <ComprobanteAcciones v-if="comprobanteCobro" :comprobante="comprobanteCobro" solo-ticket />
        </div>
        <p v-if="warning" role="status" class="mt-4 rounded-lg bg-amber-50 p-3 text-amber-900">{{ warning }}</p>

        <BusquedaSugerida ref="buscador" class="caja-buscador mt-4" etiqueta="Buscar producto por nombre o código"
            :buscar="sugerirPresentaciones" :texto="textoPresentacion" :disabled="busy || !!pending"
            @seleccionar="submit" @sin-resultados="productoNoEncontrado" @error="error = $event" />
        <section v-if="pending" class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="text-xl font-semibold">Confirmación pendiente</h2>
            <p class="my-3">Reintenta la misma solicitud para confirmar el resultado antes de registrar otra venta en esta pestaña.</p>
            <Accion icono="reintentar" etiqueta="Reintentar solicitud" texto :disabled="busy" @click="submit()" />
        </section>

        <section class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ appliedDate ? 'Ventas del ' + appliedDate : 'Ventas de hoy' }}</h2>
                <Accion v-if="sales?.hoy && !group" icono="verificar" etiqueta="Seleccionar todas las pendientes" texto :disabled="busy" @click="selectAll" />
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="run(async () => { if (appliedDate !== date) marks = {}; appliedDate = date; await refreshSales() })">
                    <label>Fecha (opcional)<input v-model="date" class="access-input mt-1" type="date"></label>
                    <Accion icono="actualizar" etiqueta="Actualizar" tipo="submit" :disabled="busy" />
                </form>
            </div>
            <Teleport v-if="voiding" :to="voidContent">
                <div class="space-y-3 text-left text-base text-slate-800">
                    <p v-if="voiding.lineas_anulacion > 1">Se anularán las {{ voiding.lineas_anulacion }} líneas del cobro.</p>
                    <label class="block">Motivo de anulación
                        <select v-model="motivoSeleccionado" class="access-input mt-1" required>
                            <option value="" disabled>Selecciona un motivo</option>
                            <option v-for="motivo in motivosAnulacion" :key="motivo" :disabled="motivo === 'No pagó' && !!voiding.cobrada">{{ motivo }}</option>
                            <option value="otro">Otro motivo</option>
                        </select>
                    </label>
                    <label v-if="motivoSeleccionado === 'otro'" class="block">Describe el motivo
                        <input v-model="reason" class="access-input mt-1" maxlength="255" required>
                    </label>
                    <label v-if="voiding.cobrada" class="flex items-center gap-2"><input v-model="refunded" type="checkbox" required> Confirmo que devolví los S/ {{ voiding.importe_anulacion }} en efectivo.</label>
                </div>
            </Teleport>
            <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="caja-tabla-lista caja-tabla-movil w-full text-left" role="table">
                    <thead role="rowgroup" class="bg-slate-200"><tr role="row"><th role="columnheader" class="p-3"><span class="sr-only">Seleccionar</span></th><th role="columnheader" class="p-3">Hora</th><th role="columnheader" class="p-3">Producto</th><th role="columnheader" class="p-3">Cantidad</th><th role="columnheader" class="p-3">Importe</th><th role="columnheader" class="p-3">Estado</th><th role="columnheader" class="p-3">Acción</th></tr></thead>
                    <tbody role="rowgroup" class="divide-y divide-slate-200">
                        <tr role="row" v-for="sale in sales?.data" :key="sale.id" :class="{ 'cursor-pointer hover:bg-teal-50': selectable(sale), 'bg-teal-100': marks[sale.id] !== undefined }" @click="toggle(sale)">
                            <td role="cell" class="p-3" data-etiqueta="Seleccionar"><input v-if="selectable(sale) || marks[sale.id] !== undefined" type="checkbox" :checked="marks[sale.id] !== undefined" :disabled="!selectable(sale)" :aria-label="'Seleccionar venta ' + sale.id" @click.stop @change="toggle(sale)"></td>
                            <td role="cell" class="p-3" data-etiqueta="Hora">{{ sale.fecha_hora.slice(11, 19) }}</td>
                            <td role="cell" class="caja-celda-ancha p-3" data-etiqueta="Producto"><strong class="font-semibold">{{ sale.descripcion_producto }}</strong> · {{ sale.nombre_presentacion }}
                                <span v-if="Number(sale.afectacion) === 4" class="block text-xs text-amber-900">Afectación por revisar<span v-if="sale.id_cobro"> · Cobro #{{ sale.id_cobro }}</span></span>
                            </td>
                            <td role="cell" class="p-3" data-etiqueta="Cantidad">{{ sale.cantidad }}</td><td role="cell" class="p-3 font-semibold" data-etiqueta="Importe">S/ {{ sale.importe }}</td>
                            <td role="cell" class="p-3" data-etiqueta="Estado"><span class="whitespace-nowrap rounded-full px-2 py-1 text-xs font-semibold" :class="sale.anulada || sale.estado === 2 ? 'bg-slate-100 text-slate-700' : sale.cobrada ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900'">{{ sale.anulada || sale.estado === 2 ? 'Anulada' : sale.cobrada ? 'Cobrada' : 'Pendiente' }}</span></td>
                            <td role="cell" class="p-3" data-etiqueta="Acción">
                                <Accion v-if="sale.seleccionable && sale.id_venta === null && !sale.id_cobro" icono="editar" etiqueta="Cambiar cantidad" :disabled="busy || !!group" @click.stop="editQuantity(sale)" />
                                <Accion icono="tachar" etiqueta="Quitar captura" estilo="peligro" v-if="canVoid && sale.anulable && !sale.cobrada" :disabled="busy" @click.stop="beginVoid(sale)" />
                                <Accion icono="historial" :etiqueta="'Ver comprobante ' + sale.folio + ' en el historial'" texto v-else-if="sale.folio" href="/ventas/historial" @click.stop>{{ sale.folio }}</Accion>
                                <span v-else-if="selectable(sale)" class="text-xs text-slate-600">Seleccionar para cobrar</span>
                            </td>
                        </tr>
                        <tr role="row" v-if="!sales?.data.length"><td role="cell" colspan="7" class="caja-celda-ancha p-4">{{ busy ? 'Consultando…' : 'Sin ventas para mostrar.' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="sales && sales.last_page > 1" class="caja-paginacion mt-4 flex items-center gap-3" aria-label="Páginas de ventas">
                <Accion icono="anterior" etiqueta="Anterior" :disabled="busy || sales.current_page <= 1" @click="run(() => refreshSales(sales!.current_page - 1))" />
                <span>Página {{ sales.current_page }} de {{ sales.last_page }}</span>
                <Accion icono="siguiente" etiqueta="Siguiente" :disabled="busy || sales.current_page >= sales.last_page" @click="run(() => refreshSales(sales!.current_page + 1))" />
            </nav>
        </section>
        <div v-if="selectedCount || group" class="caja-bar z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-300 bg-teal-50 p-4 shadow-sm">
            <strong v-if="!group" class="text-lg tabular-nums">{{ selectedCount }} seleccionadas · S/ {{ selectedTotal }}</strong>
            <span v-else>Hay un cobro pendiente de confirmación.</span>
            <Accion v-if="!group" icono="cancelar" etiqueta="Limpiar selección" texto :disabled="busy" @click="marks = {}" />
            <span v-if="selectedCount > 100" role="alert">El cobro admite hasta 100 filas. Desmarca las restantes.</span>
            <Accion icono="pago" :etiqueta="group ? 'Reintentar cobro' : 'Pago recibido'" texto estilo="primario" :disabled="busy || selectedCount > 100" @click="collectSelection" />
        </div>
    </main>
</template>
