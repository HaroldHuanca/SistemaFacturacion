<script setup lang="ts">
import BusquedaSugerida from './BusquedaSugerida.vue'
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import Decimal from 'decimal.js'
import { avisoSonoro, confirmar } from './feedback'

type Product = { id: number; descripcion: string; activo: boolean }
type Presentation = { id: number; nombre: string; codigo_barras: string | null; precio_venta: string; activo: boolean }
type Sale = { id: number; descripcion_producto: string; nombre_presentacion: string; cantidad: string; importe: string; fecha_hora: string; estado: number; cobrada: number; anulada: number; anulable: number; seleccionable: boolean }
type Page<T> = { data: T[]; current_page: number; last_page: number; total: number }
type Group = { ventas: number[]; solicitud_id: string }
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
const reason = ref('')
const refunded = ref(false)

const buscador = ref<{ focus: () => void }>()
const product = ref<Product>()
const presentations = ref<Presentation[]>([])
const selected = ref<number>()
const quantity = ref('1')
const receipt = ref<'pendiente' | 'si' | 'no'>('pendiente')
const date = ref('')
const appliedDate = ref('')
const sales = ref<Page<Sale>>()
const pending = ref<Pending>()
const busy = ref(false)
const message = ref('')
const warning = ref('')
const error = ref('')

class RequestError extends Error {
    constructor(public status: number, message: string) {
        super(message)
    }
}

async function request<T>(path: string, body?: Pending | Group | { efectivo_confirmado: true } | { reembolso_confirmado: true; motivo: string }): Promise<T> {
    const response = await fetch(path, {
        method: body ? 'POST' : 'GET',
        signal: AbortSignal.timeout(15000),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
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

async function sugerirProductos(consulta: string, signal: AbortSignal) {
    const respuesta = await fetch('/api/v1/productos?' + new URLSearchParams({ q: consulta }), { signal, headers: { Accept: 'application/json' } })
    if (!respuesta.ok) throw new Error('No se pudo consultar el catálogo.')
    const datos = await respuesta.json() as Page<Product>
    return datos.data.filter(item => item.activo).slice(0, 8)
}

async function elegirProducto(item: Product, consulta: string) {
    await run(async () => {
        const detalle = await request<Product & { presentaciones: Presentation[]; unidad_fraccionable: boolean }>('/api/v1/productos/' + item.id)
        product.value = detalle
        presentations.value = detalle.presentaciones.filter(fila => fila.activo)
        const exacta = presentations.value.find(fila => fila.codigo_barras === consulta)
        selected.value = exacta?.id ?? (presentations.value.length === 1 ? presentations.value[0]?.id : undefined)
        quantity.value = detalle.unidad_fraccionable ? '' : '1'
        receipt.value = 'pendiente'
    })
    if (!error.value && selected.value && quantity.value === '1') await submit()
}

async function refreshSales(page = 1, automatic = false) {
    const parameters = new URLSearchParams({ page: String(page) })
    if (appliedDate.value) parameters.set('fecha', appliedDate.value)
    const fecha = appliedDate.value
    const version = ++salesRequest
    const data = await request<Page<Sale>>(salePath + '?' + parameters)
    if (version !== salesRequest || fecha !== appliedDate.value || (automatic && busy.value)) return
    sales.value = data
    if (!group.value) {
        for (const venta of data.data) {
            if (!venta.seleccionable) delete marks.value[venta.id]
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

function submit() {
    return run(async () => {
        const retrying = !!pending.value
        if (!pending.value) {
            if (!selected.value) return
            const payload: Pending = {
                presentacion: selected.value, cantidad: quantity.value,
                solicita_comprobante: receipt.value === 'pendiente' ? null : receipt.value === 'si',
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
        product.value = undefined
        selected.value = undefined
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

async function collectSelection() {
    if (!group.value) {
        const ids = Object.keys(marks.value).map(Number)
        if (!ids.length || !await confirmar('Pago recibido', 'Confirma que recibiste S/ ' + selectedTotal.value + ' en efectivo por esta venta.', 'Pago recibido')) return
        group.value = { ventas: ids, solicitud_id: uuid() }
        sessionStorage.setItem(groupKey, JSON.stringify(group.value))
    }

    await run(async () => {
        if (!group.value) return
        try {
            const data = await request<{ total: string }>(salePath + '/cobros', group.value)
            sessionStorage.removeItem(groupKey)
            group.value = undefined
            marks.value = {}
            message.value = 'Pago recibido · S/ ' + data.total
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

function beginVoid(sale: Sale) {
    voiding.value = sale
    reason.value = ''
    refunded.value = false
}

function voidSale() {
    if (!voiding.value || !refunded.value) return
    const sale = voiding.value

    return run(async () => {
        await request(salePath + '/' + sale.id + '/anulacion', { reembolso_confirmado: true, motivo: reason.value })
        voiding.value = undefined
        message.value = 'Venta #' + sale.id + ' anulada. La devolución quedó registrada.'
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
    <main class="mx-auto max-w-6xl px-5 pt-6 pb-28">
        <h1 class="mt-3 text-3xl font-semibold">Ventas individuales</h1>
        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="message" role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-green-900">{{ message }}</p>
        <p v-if="warning" role="status" class="mt-4 rounded-lg bg-amber-50 p-3 text-amber-900">{{ warning }}</p>

        <BusquedaSugerida ref="buscador" class="mt-3 max-w-xl" etiqueta="Buscar producto por nombre o código"
            :buscar="sugerirProductos" :texto="item => item.descripcion" :disabled="busy || !!pending"
            @seleccionar="elegirProducto" @sin-resultados="error = 'Producto no encontrado.'; avisoSonoro('error')" @error="error = $event" />
        <section v-if="pending" class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="text-xl font-semibold">Confirmación pendiente</h2>
            <p class="my-3">Reintenta la misma solicitud para confirmar el resultado antes de registrar otra venta en esta pestaña.</p>
            <button class="access-button" type="button" :disabled="busy" @click="submit()">Reintentar solicitud</button>
        </section>

        <section v-else-if="product" class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
            <div class="flex items-center justify-between"><h2 class="font-semibold">Completar venta</h2>
                <button type="button" class="underline" @click="product = undefined">Cerrar</button></div>
            <form v-if="product" class="grid gap-4 border-t border-slate-200 pt-4 sm:grid-cols-2" @submit.prevent="submit()">
                <h3 class="font-semibold sm:col-span-2">{{ product.descripcion }}</h3>
                <label>Presentación
                    <select v-model="selected" class="access-input mt-1" required>
                        <option :value="undefined" disabled>Selecciona una presentación</option>
                        <option v-for="item in presentations" :key="item.id" :value="item.id">{{ item.nombre }} · S/ {{ item.precio_venta }}</option>
                    </select>
                </label>
                <label>Cantidad<input v-model="quantity" class="access-input mt-1" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,3})?" required></label>
                <label>¿Solicitó comprobante?
                    <select v-model="receipt" class="access-input mt-1">
                        <option value="pendiente">Por confirmar</option><option value="si">Sí</option><option value="no">No</option>
                    </select>
                </label>
                <button class="access-button justify-self-start" :disabled="busy || !presentations.length">Registrar venta</button>
            </form>
        </section>

        <section class="mt-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ appliedDate ? 'Ventas del ' + appliedDate : 'Ventas de hoy' }}</h2>
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="run(async () => { if (appliedDate !== date) marks = {}; appliedDate = date; await refreshSales() })">
                    <label>Fecha (opcional)<input v-model="date" class="access-input mt-1" type="date"></label>
                    <button class="access-button" :disabled="busy">Actualizar</button>
                </form>
            </div>
            <form v-if="voiding" class="mt-4 space-y-3 rounded-xl border border-slate-300 bg-white p-5" @submit.prevent="voidSale">
                <h3 class="font-semibold">Anular venta #{{ voiding.id }}</h3>
                <label class="block">Motivo de anulación
                    <input v-model="reason" class="access-input mt-1" maxlength="255" required>
                </label>
                <label class="flex items-center gap-2"><input v-model="refunded" type="checkbox" required> Confirmo que devolví los S/ {{ voiding.importe }} en efectivo.</label>
                <div class="flex gap-3">
                    <button class="access-button" :disabled="busy || !refunded">Anular venta</button>
                    <button type="button" class="underline" :disabled="busy" @click="voiding = undefined">Cerrar</button>
                </div>
            </form>
            <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-left">
                    <thead class="bg-slate-200"><tr><th class="p-3"><span class="sr-only">Seleccionar</span></th><th class="p-3">Hora</th><th class="p-3">Producto</th><th class="p-3">Cantidad</th><th class="p-3">Importe</th><th class="p-3">Estado</th><th class="p-3">Acción</th></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="sale in sales?.data" :key="sale.id" :class="{ 'cursor-pointer hover:bg-teal-50': selectable(sale), 'bg-teal-100': marks[sale.id] !== undefined }" @click="toggle(sale)">
                            <td class="p-3"><input v-if="selectable(sale) || marks[sale.id] !== undefined" type="checkbox" :checked="marks[sale.id] !== undefined" :disabled="!selectable(sale)" :aria-label="'Seleccionar venta ' + sale.id" @click.stop @change="toggle(sale)"></td>
                            <td class="p-3">{{ sale.fecha_hora.slice(11, 19) }}</td>
                            <td class="p-3">{{ sale.descripcion_producto }} · {{ sale.nombre_presentacion }}</td>
                            <td class="p-3">{{ sale.cantidad }}</td><td class="p-3">S/ {{ sale.importe }}</td>
                            <td class="p-3"><span class="whitespace-nowrap rounded-full px-2 py-1 text-xs font-semibold" :class="sale.anulada || sale.estado === 2 ? 'bg-slate-100 text-slate-700' : sale.cobrada ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900'">{{ sale.anulada || sale.estado === 2 ? 'Anulada' : sale.cobrada ? 'Cobrada' : 'Pendiente' }}</span></td>
                            <td class="p-3">
                                <button v-if="canVoid && sale.anulable" type="button" class="text-red-800 underline" :disabled="busy" @click.stop="beginVoid(sale)">Anular</button>
                                <span v-else-if="selectable(sale)" class="text-xs text-slate-600">Seleccionar para cobrar</span>
                            </td>
                        </tr>
                        <tr v-if="!sales?.data.length"><td colspan="7" class="p-4">{{ busy ? 'Consultando…' : 'Sin ventas para mostrar.' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="sales && sales.last_page > 1" class="mt-4 flex items-center gap-3" aria-label="Páginas de ventas">
                <button class="access-button" :disabled="busy || sales.current_page <= 1" @click="run(() => refreshSales(sales!.current_page - 1))">Anterior</button>
                <span>Página {{ sales.current_page }} de {{ sales.last_page }}</span>
                <button class="access-button" :disabled="busy || sales.current_page >= sales.last_page" @click="run(() => refreshSales(sales!.current_page + 1))">Siguiente</button>
            </nav>
        </section>
        <div v-if="selectedCount || group" class="caja-bar z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-300 bg-teal-50 p-4 shadow-sm">
            <strong v-if="!group">{{ selectedCount }} seleccionadas · S/ {{ selectedTotal }}</strong>
            <span v-else>Hay un cobro pendiente de confirmación.</span>
            <button type="button" class="access-button" :disabled="busy" @click="collectSelection">{{ group ? 'Reintentar cobro' : 'Pago recibido' }}</button>
        </div>
    </main>
</template>
