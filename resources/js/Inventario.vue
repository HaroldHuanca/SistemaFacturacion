<script setup lang="ts">
import Accion from './Accion.vue'
import { onMounted, ref } from 'vue'
import { avisoSonoro } from './feedback'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { sugerirCatalogo, textoPresentacion, type FichaSugerida } from './sugerencias'

type Stock = { id: number; descripcion: string; unidad: string; cantidad: string | null; stock_minimo: string | null }
type ProductoStock = Pick<Stock, 'id' | 'descripcion' | 'unidad'>
type Movement = { id: number; tipo: string; nombre_usuario: string; cantidad: string; stock_anterior: string; stock_posterior: string; motivo: string; fecha_hora: string }
type Page<T> = { data: T[]; current_page: number; last_page: number }
type Detail = { cantidad: string; ultimo_movimiento: number; movimientos: Page<Movement> }

const admin = document.querySelector<HTMLMetaElement>('meta[name="inventory-admin"]')?.content === '1'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const warehouse = ref<{ id: number; nombre: string }>()
const stocks = ref<Page<Stock>>()
const detail = ref<Detail>()
const selected = ref<ProductoStock>()
const applied = ref('')
const quantity = ref('')
const reason = ref('')
const busy = ref(false)
const error = ref('')
const status = ref('')

async function request<T>(path = '', body?: object): Promise<T> {
    const response = await fetch('/api/v1/inventario' + path, {
        method: body ? 'POST' : 'GET',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: body ? JSON.stringify(body) : undefined,
    })
    if (response.status === 401) window.location.assign('/acceso')
    if (response.status === 419) throw new Error('Recarga la página antes de guardar.')
    const data = await response.json()
    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'No se pudo completar la operación.')
    return data as T
}

async function run(action: () => Promise<void>) {
    busy.value = true
    error.value = ''
    status.value = ''
    try {
        await action()
    } catch (failure) {
        error.value = failure instanceof Error ? failure.message : 'No se pudo completar la operación.'
    } finally {
        busy.value = false
    }
}

async function load(page = 1) {
    const params = new URLSearchParams({ q: applied.value, page: String(page) })
    const response = await request<{ almacen: { id: number; nombre: string }; existencias: Page<Stock> }>('?' + params)
    warehouse.value = response.almacen
    stocks.value = response.existencias
}

async function open(row: ProductoStock, page = 1, resetForm = true) {
    const result = await request<Detail>('/' + row.id + '?almacen=' + warehouse.value?.id + '&page=' + page)
    selected.value = row
    detail.value = result
    if (resetForm) {
        quantity.value = result.cantidad
        reason.value = ''
    }
}

function elegirProducto(item: FichaSugerida) {
    return run(() => open({ id: item.id_producto, descripcion: item.descripcion, unidad: item.unidad }))
}

function save() {
    if (!selected.value || !detail.value || !warehouse.value) return
    const row = selected.value
    const body = { almacen: warehouse.value.id, ultimo_movimiento: detail.value.ultimo_movimiento, cantidad: quantity.value, motivo: reason.value }
    return run(async () => {
        const result = await request<{ stock_negativo: boolean }>('/' + row.id + '/ajustes', body)
        status.value = result.stock_negativo ? 'Ajuste guardado. El saldo quedó negativo.' : 'Ajuste guardado.'
        await open(row)
        await load(stocks.value?.current_page)
    })
}

onMounted(() => run(() => load()))
</script>

<template>
    <main class="mx-auto pb-12">
        <header class="caja-cabecera"><h1>Inventario</h1><Accion icono="producto" etiqueta="Productos" href="/productos" /></header>
        <p v-if="warehouse" class="mt-1 text-slate-700">{{ warehouse.nombre }}</p>
        <BusquedaSugerida class="caja-buscador mt-5" etiqueta="Buscar producto por descripción o código"
            :buscar="sugerirCatalogo"
            :texto="textoPresentacion" :disabled="busy || !warehouse"
            @seleccionar="elegirProducto" @sin-resultados="error = 'Producto no encontrado.'; avisoSonoro('error')" @error="error = $event" />

        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="status" role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-green-900">{{ status }}</p>

        <section v-if="selected && detail" class="mt-5 space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            <div class="flex items-start justify-between gap-4">
                <div><h2 class="text-xl font-semibold">{{ selected.descripcion }}</h2><p>Saldo actual {{ detail.cantidad }} · {{ selected.unidad }}</p></div>
                <Accion icono="cancelar" etiqueta="Cerrar" :disabled="busy" @click="selected = undefined" />
            </div>
            <form v-if="admin" class="flex flex-wrap items-end gap-3" @submit.prevent="save">
                <label>Nuevo saldo<input v-model="quantity" class="access-input mt-1" inputmode="decimal" pattern="-?[0-9]{1,6}(\.[0-9]{1,3})?" required></label>
                <label class="grow">Motivo<input v-model="reason" class="access-input mt-1" maxlength="255" required></label>
                <Accion icono="guardar" etiqueta="Registrar ajuste" tipo="submit" texto estilo="primario" :disabled="busy" />
            </form>
            <h3 class="font-semibold">Movimientos</h3>
            <p v-if="!detail.movimientos.data.length">Este producto aún no tiene movimientos.</p>
            <ul v-else class="divide-y divide-slate-200">
                <li v-for="movement in detail.movimientos.data" :key="movement.id" class="py-2">
                    <strong>{{ movement.tipo }} · {{ movement.stock_anterior }} → {{ movement.stock_posterior }}</strong>
                    <p>{{ movement.motivo }}</p>
                    <p class="text-sm text-slate-600">{{ movement.fecha_hora }} · {{ movement.nombre_usuario }}</p>
                </li>
            </ul>
            <nav v-if="detail.movimientos.last_page > 1" class="flex gap-3" aria-label="Páginas de movimientos">
                <Accion icono="anterior" etiqueta="Anterior" :disabled="busy || detail.movimientos.current_page <= 1" @click="run(() => open(selected!, detail!.movimientos.current_page - 1, false))" />
                <Accion icono="siguiente" etiqueta="Siguiente" :disabled="busy || detail.movimientos.current_page >= detail.movimientos.last_page" @click="run(() => open(selected!, detail!.movimientos.current_page + 1, false))" />
            </nav>
        </section>

        <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="caja-tabla-lista w-full text-left">
                <thead class="bg-slate-200"><tr><th class="p-3">Producto</th><th class="p-3">Cantidad</th><th class="p-3">Mínimo</th><th class="p-3">Estado</th></tr></thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="row in stocks?.data" :key="row.id">
                        <td class="p-3"><Accion icono="ver" class="caja-enlace-dato" :etiqueta="'Ver existencias de ' + row.descripcion" texto :disabled="busy" @click="run(() => open(row))">{{ row.descripcion }}</Accion></td>
                        <td class="p-3">{{ row.cantidad ?? '0.000' }} · {{ row.unidad }}</td><td class="p-3">{{ row.stock_minimo ?? '0.000' }}</td>
                        <td class="p-3">
                            <span v-if="row.cantidad === null">Sin saldo inicial</span>
                            <span v-else-if="row.cantidad.startsWith('-')" class="font-medium text-red-800">Negativo</span>
                            <span v-else-if="Number(row.cantidad) <= Number(row.stock_minimo)" class="font-medium text-amber-800">Stock bajo</span>
                        </td>
                    </tr>
                    <tr v-if="!stocks?.data.length"><td colspan="4" class="p-4">{{ busy ? 'Consultando…' : 'No se encontraron productos.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="stocks && stocks.last_page > 1" class="caja-paginacion mt-4 flex items-center gap-3" aria-label="Páginas de inventario">
            <Accion icono="anterior" etiqueta="Anterior" :disabled="busy || stocks.current_page <= 1" @click="run(() => load(stocks!.current_page - 1))" />
            <span>Página {{ stocks.current_page }} de {{ stocks.last_page }}</span>
            <Accion icono="siguiente" etiqueta="Siguiente" :disabled="busy || stocks.current_page >= stocks.last_page" @click="run(() => load(stocks!.current_page + 1))" />
        </nav>
    </main>
</template>
