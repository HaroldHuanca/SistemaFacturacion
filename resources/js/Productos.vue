<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import LectorUsb from './LectorUsb.vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { sugerencias } from './sugerencias'
import { avisoSonoro } from './feedback'

type ProductRow = { id: number; descripcion: string; codigo_interno: string | null; id_categoria: number; activo: boolean }
type Presentation = { id?: number; nombre: string; codigo_barras: string | null; factor_conversion: string; precio_venta: string; activo: boolean }
type Product = Omit<ProductRow, 'id'> & { id?: number; id_unidad: number | ''; afectacion: number | ''; motivo_revision: string | null; precio_compra?: string | null; presentaciones: Presentation[] }
type Lookup = { id: number; nombre: string; activo?: boolean }
type Catalogs = { categorias: Lookup[]; unidades: Lookup[]; afectaciones: { id: number; descripcion: string }[] }

const admin = document.querySelector<HTMLMetaElement>('meta[name="catalog-admin"]')?.content === '1'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const catalogs = ref<Catalogs>({ categorias: [], unidades: [], afectaciones: [] })
const results = ref<ProductRow[]>([])
const page = ref(1)
const lastPage = ref(1)
const entrada = ref<'buscar' | 'lector'>('buscar')
const searchInput = ref<{ focus: () => void }>()
const codigoNuevo = ref('')
const appliedSearch = ref('')
let cargaTabla = 0
const editor = ref<Product | null>(null)
const busy = ref(false)
const error = ref('')
const status = ref('')

function newPresentation(): Presentation {
    return { nombre: '', codigo_barras: '', factor_conversion: '1', precio_venta: '', activo: true }
}

function openNew() {
    error.value = ''
    status.value = ''
    codigoNuevo.value = ''
    editor.value = {
        descripcion: '', codigo_interno: '', id_categoria: 0, id_unidad: '',
        afectacion: 4, motivo_revision: '', activo: true, presentaciones: [newPresentation()],
    }
}

async function request<T>(path = '', method = 'GET', body?: Product): Promise<T> {
    const response = await fetch('/api/v1/productos' + path, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: body ? JSON.stringify(body) : undefined,
    })
    if (response.status === 401) {
        window.location.assign('/acceso')
        throw new Error('Inicia sesión nuevamente.')
    }
    if (response.status === 419) throw new Error('Recarga la página antes de volver a guardar.')
    const data = await response.json()
    if (!response.ok) {
        const messages = Object.values(data.errors ?? {}).flat().join(' ')
        throw new Error(messages || 'No se pudo completar la operación.')
    }
    return data as T
}

async function run(action: () => Promise<unknown>) {
    busy.value = true
    error.value = ''
    status.value = ''
    try {
        await action()
    } catch (failure) {
        avisoSonoro('error')
        error.value = failure instanceof Error ? failure.message : 'No se pudo completar la operación.'
    } finally {
        busy.value = false
    }
}

async function load(requestedPage: number) {
    const version = ++cargaTabla
    const clave = entrada.value === 'lector' && appliedSearch.value ? 'codigo_barras' : 'q'
    const query = new URLSearchParams({ [clave]: appliedSearch.value, page: String(requestedPage) })
    const data = await request<{ data: ProductRow[]; current_page: number; last_page: number; total: number }>('?' + query)
    if (version !== cargaTabla) return
    results.value = data.data
    page.value = data.current_page
    lastPage.value = data.last_page
    return data
}

async function buscarProductos(consulta: string, signal: AbortSignal) {
    const clave = entrada.value === 'lector' ? 'codigo_barras' : 'q'
    return (await sugerencias<ProductRow>('/api/v1/productos', consulta, signal, clave)).slice(0, 8)
}

async function buscarPorLector(codigo: string) {
    const resultado = await request<{ data: ProductRow[] }>('?codigo_barras=' + encodeURIComponent(codigo))
    if (resultado.data[0]) await openProduct(resultado.data[0].id)
    else if (editor.value?.id && admin) {
        codigoNuevo.value = codigo
        avisoSonoro('error')
    } else {
        error.value = 'Producto no encontrado.'
        avisoSonoro('error')
    }
}

function filtrarTabla(consulta: string) {
    appliedSearch.value = consulta
    codigoNuevo.value = ''
    error.value = ''
    void load(1).catch(fallo => { error.value = fallo instanceof Error ? fallo.message : 'No se pudo filtrar el catálogo.' })
}

function sinResultado(consulta: string) {
    if (entrada.value === 'lector' && editor.value?.id && admin) codigoNuevo.value = consulta
    else error.value = 'Producto no encontrado.'
    avisoSonoro('error')
}

function elegirProducto(item: ProductRow) {
    return openProduct(item.id)
}

function duplicarConCodigo() {
    const base = editor.value
    if (!base?.id || !codigoNuevo.value) return
    const ejemplo = base.presentaciones.find(item => item.activo) ?? base.presentaciones[0]
    editor.value = {
        ...base, id: undefined, codigo_interno: '', precio_compra: null,
        presentaciones: [{
            nombre: ejemplo?.nombre ?? '', precio_venta: ejemplo?.precio_venta ?? '',
            factor_conversion: ejemplo?.factor_conversion ?? '1', activo: true, codigo_barras: codigoNuevo.value,
        }],
    }
    codigoNuevo.value = ''
}

function openProduct(id: number) {
    return run(async () => {
        codigoNuevo.value = ''
        editor.value = await request<Product>('/' + id)
    })
}

async function save() {
    if (!editor.value) return
    const draft = editor.value
    await run(async () => {
        const presentations = draft.presentaciones.map(({ id, nombre, codigo_barras, factor_conversion, precio_venta, activo }) => ({
            id, nombre, codigo_barras, factor_conversion, precio_venta, activo,
        }))
        editor.value = await request<Product>(draft.id ? '/' + draft.id : '', draft.id ? 'PUT' : 'POST', {
            ...draft, presentaciones: presentations,
        })
        await load(page.value)
        if (entrada.value === 'lector' && editor.value.presentaciones[0]?.codigo_barras) {
            appliedSearch.value = editor.value.presentaciones[0].codigo_barras
            await load(1)
        }
        status.value = 'Producto guardado.'
        avisoSonoro('success')
    })
    if (status.value) {
        await nextTick()
        searchInput.value?.focus()
    }
}

onMounted(() => run(async () => {
    catalogs.value = await request<Catalogs>('/catalogos')
    await load(1)
}))
</script>

<template>
    <main class="mx-auto max-w-6xl px-5 py-10">
        <a class="text-sm font-medium text-blue-800 underline" href="/acceso">Mi sesión</a>
        <a class="ml-4 text-sm font-medium text-blue-800 underline" href="/inventario">Inventario</a>
        <header class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-3xl font-semibold">Productos</h1>
            <button v-if="admin" class="access-button" type="button" :disabled="busy" @click="openNew">Nuevo producto</button>
        </header>

        <div class="mt-5 flex flex-wrap items-end gap-3">
            <BusquedaSugerida ref="searchInput" class="min-w-60 grow" etiqueta="Buscar por descripción o código" :buscar="buscarProductos"
                :texto="item => item.descripcion" :disabled="busy" @seleccionar="elegirProducto" @resultados="filtrarTabla" @limpiar="filtrarTabla('')" @sin-resultados="sinResultado" @error="error = $event" />
            <label>Entrada<select v-model="entrada" :disabled="busy" class="access-input mt-1" @change="filtrarTabla(''); searchInput?.focus()">
                <option value="buscar">Búsqueda general</option><option value="lector">Código de barras / modo teclado</option>
            </select></label>
        </div>
        <LectorUsb class="mt-3 max-w-xs" modulo="PRODUCTOS" :procesar="buscarPorLector" @error="error = $event" />
        <div v-if="codigoNuevo" class="mt-4 flex flex-wrap items-center gap-3 rounded-lg bg-amber-100 p-3">
            <span>Código {{ codigoNuevo }} no encontrado.</span>
            <button type="button" class="access-button" @click="duplicarConCodigo">Crear nuevo producto con este código</button>
        </div>
        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="status" role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-green-900">{{ status }}</p>

        <form v-if="editor" class="mt-5 space-y-4 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="save">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ editor.id ? 'Ficha de producto' : 'Nuevo producto' }}</h2>
                <button type="button" class="underline" @click="editor = null">Cerrar ficha</button>
            </div>
            <fieldset :disabled="!admin || busy" class="grid gap-3 sm:grid-cols-2">
                <label>Descripción<input v-model="editor.descripcion" class="access-input mt-1" maxlength="200" required></label>
                <label>Código interno<input v-model="editor.codigo_interno" class="access-input mt-1" maxlength="50"></label>
                <label>Categoría<select v-model="editor.id_categoria" class="access-input mt-1" required>
                    <option :value="0" disabled>Selecciona una categoría</option>
                    <option v-for="item in catalogs.categorias" :key="item.id" :value="item.id" :disabled="!item.activo && item.id !== editor.id_categoria">{{ item.nombre }}</option>
                </select></label>
                <label>Unidad base<select v-model="editor.id_unidad" class="access-input mt-1" required :disabled="!!editor.id">
                    <option value="" disabled>Selecciona una unidad</option>
                    <option v-for="item in catalogs.unidades" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                </select></label>
                <label>Afectación<select v-model="editor.afectacion" class="access-input mt-1" required>
                    <option v-for="item in catalogs.afectaciones" :key="item.id" :value="item.id">{{ item.descripcion }}</option>
                </select></label>
                <label>Motivo de revisión<input v-model="editor.motivo_revision" class="access-input mt-1" maxlength="255"></label>
                <label class="flex items-center gap-2"><input v-model="editor.activo" type="checkbox"> Producto activo</label>
                <p v-if="editor.precio_compra != null" class="text-sm text-slate-700">Último costo registrado S/ {{ editor.precio_compra }}</p>
            </fieldset>

            <h3 class="font-semibold">Presentaciones</h3>
            <fieldset v-for="(item, index) in editor.presentaciones" :key="item.id ?? 'new-' + index" :disabled="!admin || busy" class="grid gap-3 rounded-lg border border-slate-200 p-4 sm:grid-cols-2">
                <label>Nombre<input v-model="item.nombre" class="access-input mt-1" maxlength="100" required></label>
                <label>Código de barras<input v-model="item.codigo_barras" class="access-input mt-1" maxlength="64"></label>
                <label>Equivalencia en unidad base<input v-model="item.factor_conversion" class="access-input mt-1" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,3})?" required></label>
                <label>Precio de venta (S/)<input v-model="item.precio_venta" class="access-input mt-1" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,4})?" required></label>
                <label class="flex items-center gap-2"><input v-model="item.activo" type="checkbox"> Presentación activa</label>
                <button v-if="admin && !item.id && editor.presentaciones.length > 1" type="button" class="justify-self-start underline" @click="editor.presentaciones.splice(index, 1)">Quitar presentación nueva</button>
            </fieldset>
            <div v-if="admin" class="flex flex-wrap items-center gap-4">
                <button type="button" class="text-blue-800 underline" :disabled="busy" @click="editor.presentaciones.push(newPresentation())">Añadir presentación</button>
                <button class="access-button" :disabled="busy">Guardar producto</button>
            </div>
        </form>

        <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left">
                <thead class="bg-slate-200">
                    <tr><th scope="col" class="p-3">Producto</th><th scope="col" class="p-3">Categoría</th><th scope="col" class="p-3">Estado</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="row in results" :key="row.id">
                        <td class="p-3"><button class="text-left font-medium text-blue-800 underline" :disabled="busy" @click="openProduct(row.id)">{{ row.descripcion }}</button></td>
                        <td class="p-3">{{ catalogs.categorias.find(item => item.id === row.id_categoria)?.nombre }}</td>
                        <td class="p-3">{{ row.activo ? 'Activo' : 'Inactivo' }}</td>
                    </tr>
                    <tr v-if="results.length === 0"><td colspan="3" class="p-4">{{ busy ? 'Consultando…' : 'No se encontraron productos.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="lastPage > 1" aria-label="Páginas del catálogo" class="mt-4 flex items-center gap-4">
            <button type="button" class="access-button" :disabled="busy || page <= 1" @click="run(() => load(page - 1))">Anterior</button>
            <span>Página {{ page }} de {{ lastPage }}</span>
            <button type="button" class="access-button" :disabled="busy || page >= lastPage" @click="run(() => load(page + 1))">Siguiente</button>
        </nav>
    </main>
</template>
