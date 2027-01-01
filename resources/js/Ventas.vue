<script setup lang="ts">
import Accion from './Accion.vue'
import { UserPlus } from 'lucide-vue-next'
import ComprobanteAcciones from './ComprobanteAcciones.vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import Decimal from 'decimal.js'
import LectorUsb from './LectorUsb.vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { avisoSonoro, confirmar } from './feedback'
import { presentacionPorBarras, sugerirPresentaciones, textoPresentacion, type PresentacionSugerida } from './sugerencias'

type Producto = { id: number; descripcion: string; activo: boolean }
type Presentacion = { id: number; nombre: string; codigo_barras: string | null; precio_venta: string; activo: boolean }
type Cliente = { id: number; nombre: string; documento: string | null; tipo_documento: number }
type Fila = Presentacion & { producto: string; cantidad: string }
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const produccion = document.getElementById('ventas')?.dataset.produccion === '1'
const tipo = ref<'boleta' | 'factura'>('boleta')
type Serie = { id: number; tipo: number; serie: string; emisor: string; siguiente: number | null }
type SolicitudVenta = { solicitud_id: string; cliente: number | null; tipo: number; serie: number | null;
    lineas: { presentacion: number; cantidad: string; precio: string }[] }
const series = ref<Serie[]>([])
const serieId = ref<number>()
const disponibles = computed(() => series.value.filter(item => item.tipo === (tipo.value === 'boleta' ? 3 : 1)))
const serie = computed(() => disponibles.value.find(item => item.id === serieId.value))
watch(disponibles, opciones => { if (!opciones.some(item => item.id === serieId.value)) serieId.value = opciones[0]?.id })
const buscador = ref<{ focus: () => void }>()
const clientes = ref<Cliente[]>([])
const cliente = ref<Cliente>()
const filas = ref<Fila[]>([])
const ocupado = ref(false)
const error = ref('')
const salida = ref('')
const comprobante = ref<number | null>(null)
const operario = document.querySelector<HTMLMetaElement>('meta[name="usuario-caja"]')?.content ?? ''
const clavePendiente = 'venta-directa-pendiente:' + operario
const pendiente = ref<SolicitudVenta>()

class ErrorApi extends Error {
    constructor(public estado: number, mensaje: string) { super(mensaje) }
}

function importe(fila: Fila) {
    return new Decimal(/^\d{1,6}(?:\.\d{1,3})?$/.test(fila.cantidad) ? fila.cantidad : 0)
        .mul(fila.precio_venta).toDecimalPlaces(2)
}

const total = computed(() => filas.value.reduce((sum, fila) => sum.plus(importe(fila)), new Decimal(0)).toFixed(2))

async function api<T>(url: string, body?: object): Promise<T> {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        signal: AbortSignal.timeout(15000),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: body ? JSON.stringify(body) : undefined,
    })
    if (response.status === 401) window.location.assign('/acceso')
    const data = await response.json()
    if (!response.ok) throw new ErrorApi(response.status, Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'No se pudo completar la operación.')
    return data as T
}

async function run(work: () => Promise<void>) {
    ocupado.value = true
    error.value = ''
    try { await work() } catch (failure) {
        error.value = failure instanceof Error ? failure.message : 'No se pudo completar la operación.'
        avisoSonoro('error')
    } finally { ocupado.value = false }
}

async function buscarClientes(consulta: string, signal?: AbortSignal) {
    const resultado = await fetch('/api/v1/clientes?' + new URLSearchParams({ q: consulta }), { signal, headers: { Accept: 'application/json' } })
    if (!resultado.ok) throw new Error('No se pudo consultar clientes.')
    return ((await resultado.json()) as { data: Cliente[] }).data.slice(0, 8)
}

async function buscarPorLector(codigo: string) {
    if (ocupado.value || pendiente.value) throw new Error('Resuelve primero la operación de venta en curso.')
    const [item] = await presentacionPorBarras(codigo, AbortSignal.timeout(15000))
    if (!item) {
        error.value = 'No se encontró un producto activo para ' + codigo + '.'
        avisoSonoro('error')
        return
    }
    await seleccionar(item)
}

async function seleccionar(item: PresentacionSugerida) {
    if (ocupado.value || pendiente.value) return
    await run(async () => {
        const producto = await api<Producto & { afectacion: number; presentaciones: Presentacion[] }>('/api/v1/productos/' + item.id_producto)
        const presentacion = producto.presentaciones.find(row => row.id === item.id && row.activo)
        if (!producto.activo || !presentacion) throw new Error('La presentación ya no está activa.')
        if (![1, 2, 3].includes(Number(producto.afectacion))) {
            throw new Error('El producto «' + producto.descripcion + '» tiene una afectación pendiente. Consulta al contador.')
        }
        agregar(presentacion, producto.descripcion)
    })
    await nextTick()
    buscador.value?.focus()
}

function agregar(presentacion: Presentacion, descripcion: string) {
    const existente = filas.value.find(item => item.id === presentacion.id)
    if (existente && /^\d{1,6}(?:\.\d{1,3})?$/.test(existente.cantidad)) {
        existente.cantidad = new Decimal(existente.cantidad).plus(1).toString()
    } else {
        filas.value.push({ ...presentacion, producto: descripcion, cantidad: '1' })
    }
}

function altaCliente(event: Event) {
    const data = new FormData(event.target as HTMLFormElement)
    return run(async () => {
        const registro = await api<Cliente>('/api/v1/clientes', {
            nombre: data.get('nombre'), tipo_documento: Number(data.get('tipo_documento')),
            documento: data.get('documento') || null,
        })
        clientes.value = [registro, ...clientes.value]
        cliente.value = registro
        avisoSonoro('success')
        const form = event.target as HTMLFormElement
        form.reset()
    })
}

async function cargarSeries() {
    series.value = await api<Serie[]>('/api/v1/ventas/series')
}

async function registrar() {
    if (!pendiente.value) {
        if (!filas.value.length || filas.value.some(fila => !/^\d{1,6}(?:\.\d{1,3})?$/.test(fila.cantidad)
            || new Decimal(fila.cantidad).lte(0))) {
            error.value = 'Revisa las cantidades de la venta.'
            avisoSonoro('error')
            return
        }

        const bytes = crypto.getRandomValues(new Uint8Array(16))
        bytes[6] = (bytes[6]! & 15) | 64
        bytes[8] = (bytes[8]! & 63) | 128
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')
        const folio = [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
        const solicitud = {
            solicitud_id: folio, cliente: cliente.value?.id ?? null, tipo: tipo.value === 'boleta' ? 3 : 1,
            serie: serie.value?.id ?? null,
            lineas: filas.value.map(fila => ({ presentacion: fila.id, cantidad: fila.cantidad, precio: fila.precio_venta })),
        }
        if (!await confirmar(produccion ? 'Registrar venta y firmar boleta real' : 'Registrar venta', 'Confirma que recibiste S/ ' + total.value + ' en efectivo.', 'Registrar venta')) return
        sessionStorage.setItem(clavePendiente, JSON.stringify(solicitud))
        pendiente.value = solicitud
    }

    try {
        const venta = await api<{ id: number; total: string; comprobante: number | null; cobrada: boolean; advertencia_stock?: boolean }>('/api/v1/ventas', pendiente.value)
        sessionStorage.removeItem(clavePendiente)
        pendiente.value = undefined
        filas.value = []
        salida.value = 'Venta #' + venta.id + ' registrada por S/ ' + venta.total + (venta.cobrada ? ' · Pagada en efectivo.' : ' · Pendiente de cobro.')
        comprobante.value = venta.comprobante
        if (venta.advertencia_stock) salida.value += ' Hay productos con stock negativo.'
        avisoSonoro('success')
        await cargarSeries()
        await nextTick()
    } catch (fallo) {
        if (fallo instanceof ErrorApi && [409, 422].includes(fallo.estado)) {
            sessionStorage.removeItem(clavePendiente)
            pendiente.value = undefined
        }
        throw fallo
    }
}

onMounted(() => run(async () => {
    const anterior = sessionStorage.getItem(clavePendiente)
    if (anterior) pendiente.value = JSON.parse(anterior) as SolicitudVenta
    await cargarSeries()
    clientes.value = await buscarClientes('clientehabitual')
    cliente.value = clientes.value.find(item => item.nombre.toLowerCase() === 'clientehabitual')
}))
</script>

<template>
    <main class="mx-auto pb-12">
        <h1 class="text-2xl font-semibold">Ventas</h1>
        <p class="mt-2 text-sm text-slate-600">Registra la venta cuando recibas el efectivo.</p>
        <p v-if="error" role="alert" class="mt-3 text-red-800">{{ error }}</p>
        <div v-if="salida" role="status" class="caja-resumen mt-3 flex flex-wrap items-center gap-3 rounded-xl p-3"><span>{{ salida }}</span>
            <ComprobanteAcciones v-if="comprobante" :comprobante="comprobante" />
            <Accion icono="historial" etiqueta="Ver historial" texto href="/ventas/historial" />
        </div>
        <p v-if="pendiente" role="status" class="mt-3 rounded-lg bg-amber-50 p-3">Reintenta el registro para verificar el resultado de la última venta.</p>
        <div class="caja-venta mt-4">
            <section class="caja-panel grid gap-3">
                <label>Comprobante
                    <select v-model="tipo" class="access-input">
                        <option value="boleta">Boleta</option><option v-if="!produccion" value="factura">Factura</option>
                    </select>
                </label>
                <label>Serie
                    <select v-model="serieId" class="access-input">
                        <option :value="undefined">Sin serie asignada</option>
                        <option v-for="item in disponibles" :key="item.id" :value="item.id">{{ item.serie }} · {{ item.emisor }}</option>
                    </select>
                </label>
                <p v-if="serie?.siguiente != null" class="text-sm text-slate-600">
                    Próximo correlativo al emitir <strong>{{ serie.siguiente }}</strong>
                </p>
                <p class="text-sm text-slate-600">{{ produccion ? 'Boleta real. Registra solo ventas que no estén ingresadas en otro sistema. El administrador puede enviarla individualmente desde Historial de ventas o incluirla en un resumen.' : 'Se genera una vista previa local del comprobante.' }}</p>
                <p v-if="!serie" class="text-sm text-red-800">Activa una serie del tipo seleccionado para registrar.</p>
                <BusquedaSugerida etiqueta="Buscar cliente" :buscar="buscarClientes" :texto="item => item.nombre + (item.documento ? ' · ' + item.documento : '')"
                    @seleccionar="cliente = $event" @error="error = $event" />
                <p class="text-sm">Cliente: <strong>{{ cliente?.nombre ?? 'clientehabitual' }}</strong>
                    <Accion icono="cliente" etiqueta="Usar habitual" texto v-if="cliente && cliente.nombre !== 'clientehabitual'" @click="cliente = undefined" />
                </p>
                <details><summary class="accion accion--secundario accion--texto"><UserPlus :size="18" aria-hidden="true" />Añadir cliente</summary>
                    <form class="mt-2 space-y-2" @submit.prevent="altaCliente">
                        <label>Nombre<input name="nombre" maxlength="255" class="access-input" required></label>
                        <label>Tipo de documento<select name="tipo_documento" class="access-input"><option value="0">Sin documento</option><option value="1">DNI</option><option value="2">RUC</option><option value="3">CE</option></select></label>
                        <label>Documento<input name="documento" maxlength="20" class="access-input"></label>
                        <Accion icono="guardar" etiqueta="Guardar cliente" tipo="submit" texto estilo="primario" :disabled="ocupado" />
                    </form>
                </details>
            </section>
            <section class="min-w-0 space-y-3">
                <div class="grid items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-[1fr_auto]">
                    <BusquedaSugerida ref="buscador" etiqueta="Producto o código" :buscar="sugerirPresentaciones" :texto="textoPresentacion" :disabled="ocupado || !!pendiente"
                        @seleccionar="seleccionar" @sin-resultados="error = 'Producto no encontrado.'; avisoSonoro('error')" @error="error = $event" />
                    <LectorUsb modulo="VENTAS" :procesar="buscarPorLector" @error="error = $event" />
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table class="caja-tabla-venta w-full text-left">
                        <thead class="bg-slate-100"><tr><th class="p-3">Producto</th><th class="p-3">Cantidad</th><th class="p-3 text-right">Total</th><th class="p-3" aria-label="Acciones"></th></tr></thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="(fila, index) in filas" :key="fila.id">
                                <td class="p-3">{{ fila.producto }} · {{ fila.nombre }}</td>
                                <td class="p-3"><input v-model="fila.cantidad" :disabled="ocupado || !!pendiente" class="access-input max-w-28" inputmode="decimal" :aria-label="'Cantidad de ' + fila.producto"></td>
                                <td class="p-3 text-right tabular-nums">S/ {{ importe(fila).toFixed(2) }}</td>
                                <td class="p-3"><Accion icono="tachar" etiqueta="Quitar" estilo="peligro" :disabled="ocupado || !!pendiente" @click="filas.splice(index, 1)" /></td>
                            </tr>
                            <tr v-if="!filas.length"><td colspan="4" class="p-4 text-slate-600">Añade un producto a la venta.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="caja-resumen flex flex-wrap items-center justify-between gap-3 rounded-xl p-4">
                    <strong class="text-xl tabular-nums">Total S/ {{ total }}</strong>
                    <Accion icono="verificar" :etiqueta="pendiente ? 'Reintentar registro' : 'Registrar venta'" texto estilo="primario" :disabled="ocupado || (!pendiente && (!filas.length || !serie || serie.siguiente === null))" @click="run(registrar).then(() => nextTick(() => buscador?.focus()))" />
                </div>
            </section>
        </div>
    </main>
</template>
