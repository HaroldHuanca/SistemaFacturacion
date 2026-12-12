<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import Decimal from 'decimal.js'
import LectorUsb from './LectorUsb.vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import 'bootstrap/dist/css/bootstrap-grid.min.css'
import Swal from 'sweetalert2'
import { avisoSonoro, confirmar } from './feedback'

type Producto = { id: number; descripcion: string; activo: boolean }
type Presentacion = { id: number; nombre: string; codigo_barras: string | null; precio_venta: string; activo: boolean }
type Cliente = { id: number; nombre: string; documento: string | null }
type Fila = Presentacion & { producto: string; cantidad: string }
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const tipo = ref<'boleta' | 'factura'>('boleta')
type Serie = { id: number; tipo: number; serie: string; emisor: string; siguiente: number | null; demostracion?: boolean }
const series = ref<Serie[]>([])
const demostracion = ref<Serie[]>([
    { id: -3, tipo: 3, serie: 'B001', emisor: 'Demostración', siguiente: 1, demostracion: true },
    { id: -1, tipo: 1, serie: 'F001', emisor: 'Demostración', siguiente: 1, demostracion: true },
])
const serieId = ref<number>()
const disponibles = computed(() => series.value.filter(item => item.tipo === (tipo.value === 'boleta' ? 3 : 1)))
const serie = computed(() => disponibles.value.find(item => item.id === serieId.value))
watch(disponibles, opciones => { if (!opciones.some(item => item.id === serieId.value)) serieId.value = opciones[0]?.id })
const buscador = ref<{ focus: () => void }>()
const clientes = ref<Cliente[]>([])
const cliente = ref<Cliente>()
const opciones = ref<Presentacion[]>([])
const elegido = ref<Producto>()
const filas = ref<Fila[]>([])
const ocupado = ref(false)
const error = ref('')
const salida = ref('')

function importe(fila: Fila) {
    return new Decimal(/^\d{1,6}(?:\.\d{1,3})?$/.test(fila.cantidad) ? fila.cantidad : 0)
        .mul(fila.precio_venta).toDecimalPlaces(2)
}

const total = computed(() => filas.value.reduce((sum, fila) => sum.plus(importe(fila)), new Decimal(0)).toFixed(2))

async function api<T>(url: string, body?: object): Promise<T> {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: body ? JSON.stringify(body) : undefined,
    })
    if (response.status === 401) window.location.assign('/acceso')
    const data = await response.json()
    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'No se pudo completar la operación.')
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

async function sugerirProductos(consulta: string, signal: AbortSignal) {
    const resultado = await fetch('/api/v1/productos?' + new URLSearchParams({ q: consulta }), { signal, headers: { Accept: 'application/json' } })
    if (!resultado.ok) throw new Error('No se pudo consultar productos.')
    return ((await resultado.json()) as { data: Producto[] }).data.filter(item => item.activo).slice(0, 8)
}

async function buscarPorLector(codigo: string) {
    const resultado = await api<{ data: Producto[] }>('/api/v1/productos?codigo_barras=' + encodeURIComponent(codigo))
    if (!resultado.data[0]?.activo) {
        error.value = 'No se encontró un producto activo para ' + codigo + '.'
        avisoSonoro('error')
        return
    }
    await seleccionar(resultado.data[0], codigo)
}

async function seleccionar(producto: Producto, codigo: string) {
    let directa: Presentacion | undefined
    await run(async () => {
        const data = await api<Producto & { presentaciones: Presentacion[] }>('/api/v1/productos/' + producto.id)
        elegido.value = data
        opciones.value = data.presentaciones.filter(item => item.activo)
        directa = opciones.value.find(item => item.codigo_barras === codigo) ?? (opciones.value.length === 1 ? opciones.value[0] : undefined)
    })
    if (directa) {
        opciones.value = []
        agregar(directa)
    }
}

function agregar(presentacion: Presentacion) {
    if (!elegido.value) return
    const existente = filas.value.find(item => item.id === presentacion.id)
    if (existente && /^\d{1,6}(?:\.\d{1,3})?$/.test(existente.cantidad)) {
        existente.cantidad = new Decimal(existente.cantidad).plus(1).toString()
    } else {
        filas.value.push({ ...presentacion, producto: elegido.value.descripcion, cantidad: '1' })
    }
    void nextTick(() => buscador.value?.focus())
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
    const configuradas = await api<Serie[]>('/api/v1/ventas/series')
    series.value = configuradas.length ? configuradas : demostracion.value
}

async function simular() {
    if (!filas.value.length || !serie.value?.siguiente) return
    if (filas.value.some(fila => !/^\d{1,6}(?:\.\d{1,3})?$/.test(fila.cantidad) || new Decimal(fila.cantidad).lte(0))) {
        error.value = 'Revisa las cantidades de la venta.'
        avisoSonoro('error')
        return
    }
    const id = serie.value.id
    await cargarSeries()
    const actual = series.value.find(item => item.id === id && item.siguiente)
    if (!actual?.siguiente) { error.value = 'Selecciona una serie activa con numeración disponible.'; return }
    if (!await confirmar('Cerrar venta de prueba', 'Se simulará la generación del comprobante por S/ ' + total.value + '.', 'Simular')) return
    const documento = tipo.value === 'boleta' ? 'Boleta' : 'Factura'
    salida.value = documento + ' ' + actual.serie + '-' + actual.siguiente + ' · S/ ' + total.value + ' · generación simulada'
    if (actual.demostracion) actual.siguiente += 1
    await Swal.fire({
        icon: 'info', title: 'Simulación completada',
        text: salida.value + '. El envío a SUNAT queda pendiente de la integración fiscal.',
    })
}

onMounted(() => run(async () => {
    await cargarSeries()
    clientes.value = await buscarClientes('clientehabitual')
    cliente.value = clientes.value.find(item => item.nombre.toLowerCase() === 'clientehabitual')
}))
</script>

<template>
    <main class="mx-auto max-w-6xl px-5 pb-12">
        <h1 class="text-2xl font-semibold">Ventas</h1>
        <p class="mt-2 rounded-lg bg-amber-100 px-4 py-3 text-sm text-amber-950">Simulación de factura y boleta. Las operaciones de esta pantalla son de prueba.</p>
        <p v-if="error" role="alert" class="mt-3 text-red-800">{{ error }}</p>
        <p v-if="salida" role="status" class="mt-3 rounded-lg bg-white p-3">{{ salida }}</p>
        <div class="row g-3 mt-2">
            <div class="col-12 col-lg-4"><section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
                <label>Comprobante
                    <select v-model="tipo" class="access-input">
                        <option value="boleta">Boleta</option><option value="factura">Factura</option>
                    </select>
                </label>
                <label>Serie
                    <select v-model="serieId" class="access-input">
                        <option v-if="!disponibles.length" :value="undefined">Sin series activas</option>
                        <option v-for="item in disponibles" :key="item.id" :value="item.id">{{ item.serie }} · {{ item.emisor }}</option>
                    </select>
                </label>
                <p class="text-sm">Correlativo previsto: <strong>{{ serie?.siguiente ?? '—' }}</strong></p>
                <p v-if="serie?.demostracion" class="text-sm text-slate-600">Serie de demostración. Su contador es temporal y se reinicia al recargar.</p>
                <p v-else-if="!disponibles.length" class="text-sm text-slate-600">No hay una serie activa de este tipo para el emisor configurado.</p>
                <BusquedaSugerida etiqueta="Buscar cliente" :buscar="buscarClientes" :texto="item => item.nombre + (item.documento ? ' · ' + item.documento : '')"
                    @seleccionar="cliente = $event" @error="error = $event" />
                <p class="text-sm">Cliente: <strong>{{ cliente?.nombre ?? 'clientehabitual' }}</strong>
                    <button v-if="cliente && cliente.nombre !== 'clientehabitual'" type="button" class="ml-2 underline" @click="cliente = undefined">Usar habitual</button>
                </p>
                <details><summary class="cursor-pointer font-medium">Añadir cliente</summary>
                    <form class="mt-2 space-y-2" @submit.prevent="altaCliente">
                        <label>Nombre<input name="nombre" maxlength="255" class="access-input" required></label>
                        <label>Tipo de documento<select name="tipo_documento" class="access-input"><option value="0">Sin documento</option><option value="1">DNI</option><option value="2">RUC</option><option value="3">CE</option></select></label>
                        <label>Documento<input name="documento" maxlength="20" class="access-input"></label>
                        <button class="access-button" :disabled="ocupado">Guardar cliente</button>
                    </form>
                </details>
            </section></div>
            <section class="col-12 col-lg-8 min-w-0 space-y-3">
                <div class="grid items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-[1fr_auto]">
                    <BusquedaSugerida ref="buscador" etiqueta="Producto o código" :buscar="sugerirProductos" :texto="item => item.descripcion" :disabled="ocupado"
                        @seleccionar="seleccionar" @sin-resultados="error = 'Producto no encontrado.'; avisoSonoro('error')" @error="error = $event" />
                    <LectorUsb modulo="VENTAS" :procesar="buscarPorLector" @error="error = $event" />
                </div>
                <div v-if="opciones.length" class="flex flex-wrap gap-2">
                    <button v-for="item in opciones" :key="item.id" class="rounded-lg border border-teal-300 bg-teal-50 px-3 py-1" type="button" @click="agregar(item)">{{ item.nombre }} · S/ {{ item.precio_venta }}</button>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table class="w-full text-left">
                        <thead class="bg-slate-100"><tr><th class="p-3">Producto</th><th class="p-3">Cantidad</th><th class="p-3 text-right">Total</th><th class="p-3"><span class="sr-only">Acciones</span></th></tr></thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="(fila, index) in filas" :key="fila.id">
                                <td class="p-3">{{ fila.producto }} · {{ fila.nombre }}</td>
                                <td class="p-3"><input v-model="fila.cantidad" class="access-input max-w-28" inputmode="decimal" :aria-label="'Cantidad de ' + fila.producto"></td>
                                <td class="p-3 text-right tabular-nums">S/ {{ importe(fila).toFixed(2) }}</td>
                                <td class="p-3"><button type="button" class="text-red-800 underline" @click="filas.splice(index, 1)">Quitar</button></td>
                            </tr>
                            <tr v-if="!filas.length"><td colspan="4" class="p-4 text-slate-600">Añade un producto a la venta.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-4">
                    <strong>Total S/ {{ total }}</strong>
                    <button class="access-button" type="button" :disabled="!filas.length || ocupado || !serie?.siguiente" @click="run(simular)">Cerrar venta de prueba</button>
                </div>
            </section>
        </div>
    </main>
</template>
