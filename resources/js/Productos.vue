<script setup lang="ts">
import Accion from './Accion.vue'
import { nextTick, onMounted, ref } from 'vue'
import LectorUsb from './LectorUsb.vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { sugerirCatalogo, textoPresentacion, type FichaSugerida } from './sugerencias'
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
const searchInput = ref<{ focus: () => void }>()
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
    const query = new URLSearchParams({ q: appliedSearch.value, page: String(requestedPage) })
    const data = await request<{ data: ProductRow[]; current_page: number; last_page: number; total: number }>('?' + query)
    if (version !== cargaTabla) return
    results.value = data.data
    page.value = data.current_page
    lastPage.value = data.last_page
    return data
}

async function buscarPorLector(codigo: string) {
    const resultado = await request<{ data: ProductRow[] }>('?codigo_barras=' + encodeURIComponent(codigo))
    if (resultado.data[0]) await openProduct(resultado.data[0].id)
    else sinResultado(codigo)
}

function filtrarTabla(consulta: string) {
    appliedSearch.value = consulta
    error.value = ''
    void load(1).catch(fallo => { error.value = fallo instanceof Error ? fallo.message : 'No se pudo filtrar el catálogo.' })
}

function sinResultado(codigo: string) {
    const base = editor.value
    if (!busy.value && base?.id && admin && /^[\x20-\x7E]{1,64}$/.test(codigo)) {
        const ejemplo = base.presentaciones.find(item => item.activo && Number(item.factor_conversion) === 1)
            ?? base.presentaciones.find(item => item.activo) ?? base.presentaciones[0]
        editor.value = {
            ...base, id: undefined, codigo_interno: '', precio_compra: null,
            presentaciones: [{
                nombre: ejemplo?.nombre ?? '', precio_venta: ejemplo?.precio_venta ?? '',
                factor_conversion: ejemplo?.factor_conversion ?? '1', activo: true, codigo_barras: codigo,
            }],
        }
        error.value = ''
        status.value = 'Ficha nueva preparada con el código ' + codigo + '.'
        return
    }
    error.value = 'Producto no encontrado.'
    avisoSonoro('error')
}

function elegirProducto(item: FichaSugerida) {
    return openProduct(item.id_producto)
}

function openProduct(id: number) {
    return run(async () => {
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
    <main class="mx-auto pb-12">
        <header class="caja-cabecera">
            <h1>Productos</h1>
            <div class="acciones">
                <Accion icono="inventario" etiqueta="Inventario" href="/inventario" />
                <Accion v-if="admin" icono="agregar" etiqueta="Nuevo producto" texto estilo="primario" :disabled="busy" @click="openNew" />
            </div>
        </header>

        <div class="caja-panel mt-5 grid items-end gap-3 lg:grid-cols-[minmax(16rem,3fr)_1fr]">
            <BusquedaSugerida ref="searchInput" class="min-w-0" etiqueta="Buscar por descripción o código" :buscar="sugerirCatalogo"
                :texto="textoPresentacion" :disabled="busy" @seleccionar="elegirProducto" @resultados="filtrarTabla" @limpiar="filtrarTabla('')" @sin-resultados="sinResultado" @error="error = $event" />
            <LectorUsb modulo="PRODUCTOS" :procesar="buscarPorLector" @error="error = $event" />
        </div>
        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="status" role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-green-900">{{ status }}</p>

        <form v-if="editor" class="caja-panel mt-5 space-y-4" @submit.prevent="save">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ editor.id ? 'Ficha de producto' : 'Nuevo producto' }}</h2>
                <Accion icono="cancelar" etiqueta="Cerrar ficha" @click="editor = null" />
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
                <Accion icono="tachar" etiqueta="Quitar presentación nueva" estilo="peligro" v-if="admin && !item.id && editor.presentaciones.length > 1" @click="editor.presentaciones.splice(index, 1)" class="justify-self-start" />
            </fieldset>
            <div v-if="admin" class="flex flex-wrap items-center gap-4">
                <Accion icono="agregar" etiqueta="Añadir presentación" texto :disabled="busy" @click="editor.presentaciones.push(newPresentation())" />
                <Accion icono="guardar" etiqueta="Guardar producto" tipo="submit" texto estilo="primario" :disabled="busy" />
            </div>
        </form>

        <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="caja-tabla-lista w-full text-left">
                <thead class="bg-slate-200">
                    <tr><th scope="col" class="p-3">Producto</th><th scope="col" class="p-3">Categoría</th><th scope="col" class="p-3">Estado</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="row in results" :key="row.id">
                        <td class="p-3"><Accion icono="ver" class="caja-enlace-dato" :etiqueta="'Abrir producto: ' + row.descripcion" texto :disabled="busy" @click="openProduct(row.id)">{{ row.descripcion }}</Accion></td>
                        <td class="p-3">{{ catalogs.categorias.find(item => item.id === row.id_categoria)?.nombre }}</td>
                        <td class="p-3">{{ row.activo ? 'Activo' : 'Inactivo' }}</td>
                    </tr>
                    <tr v-if="results.length === 0"><td colspan="3" class="p-4">{{ busy ? 'Consultando…' : 'No se encontraron productos.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="lastPage > 1" aria-label="Páginas del catálogo" class="caja-paginacion mt-4 flex items-center gap-4">
            <Accion icono="anterior" etiqueta="Anterior" :disabled="busy || page <= 1" @click="run(() => load(page - 1))" />
            <span>Página {{ page }} de {{ lastPage }}</span>
            <Accion icono="siguiente" etiqueta="Siguiente" :disabled="busy || page >= lastPage" @click="run(() => load(page + 1))" />
        </nav>
    </main>
</template>
