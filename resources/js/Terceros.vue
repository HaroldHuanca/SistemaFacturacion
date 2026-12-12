<script setup lang="ts">
import { onMounted, ref } from 'vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { avisoSonoro } from './feedback'

type Tercero = { id?: number; nombre: string; tipo_documento: number; documento: string | null; telefono?: string | null; direccion?: string | null; activo: boolean }
type Page = { data: Tercero[]; current_page: number; last_page: number }
const props = defineProps<{ catalogo: string; editar: boolean }>()
const clientes = props.catalogo === 'clientes'
const titulo = clientes ? 'Clientes' : 'Proveedores'
const unidad = clientes ? 'cliente' : 'proveedor'
const path = '/api/v1/' + props.catalogo
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const tipos = ref<{ id: number; descripcion: string }[]>([])
const resultados = ref<Page>()
const ficha = ref<Tercero>()
const filtro = ref('')
const filtroEstado = ref('activos')
const ocupado = ref(false)
const error = ref('')
const estado = ref('')

async function api<T>(url: string, method = 'GET', data?: object): Promise<T> {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        signal: AbortSignal.timeout(15000),
        body: data ? JSON.stringify(data) : undefined,
    })
    if (response.status === 401) window.location.assign('/acceso')
    if (response.status === 419) throw new Error('Recarga la página para renovar la sesión.')
    const result = await response.json()
    if (!response.ok) throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || result.message || 'No se pudo completar la operación.')
    return result as T
}

async function run(action: () => Promise<void>) {
    ocupado.value = true
    error.value = ''
    estado.value = ''
    try {
        await action()
    } catch (failure) {
        avisoSonoro('error')
        error.value = failure instanceof Error ? failure.message : 'No se pudo completar la operación.'
    } finally {
        ocupado.value = false
    }
}

async function sugerir(q: string, signal: AbortSignal) {
    const response = await fetch(path + '?' + new URLSearchParams({ q, estado: filtroEstado.value }), { signal, headers: { Accept: 'application/json' } })
    if (!response.ok) throw new Error('No se pudo consultar el catálogo.')
    return ((await response.json()) as Page).data.slice(0, 8)
}

function seleccionar(item: Tercero) {
    filtro.value = item.documento ?? item.nombre
    return run(async () => {
        await cargar()
        if (props.editar) abrir(item)
    })
}

async function cargar(page = 1) {
    resultados.value = await api<Page>(path + '?' + new URLSearchParams({ q: filtro.value, estado: filtroEstado.value, page: String(page) }))
}

function abrir(registro?: Tercero) {
    error.value = ''
    estado.value = ''
    ficha.value = registro ? { ...registro } : {
        nombre: '', tipo_documento: 0, documento: '', telefono: '', direccion: '', activo: true,
    }
}

function guardar() {
    const actual = ficha.value
    if (!actual) return
    return run(async () => {
        const { id, activo, ...campos } = actual
        ficha.value = await api<Tercero>(id ? path + '/' + id : path, id ? 'PUT' : 'POST', id ? { ...campos, activo } : campos)
        if (!props.editar) ficha.value = undefined
        await cargar()
        estado.value = 'Registro guardado.'
        avisoSonoro('success')
    })
}

onMounted(() => run(async () => {
    tipos.value = await api('/api/v1/tipos-documento')
    await cargar()
}))
</script>

<template>
    <main class="mx-auto max-w-5xl px-5 py-10">
        <a class="text-sm font-medium text-blue-800 underline" href="/acceso">Mi sesión</a>
        <a v-if="!clientes" class="ml-4 text-sm font-medium text-blue-800 underline" href="/compras">Compras</a>
        <header class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-3xl font-semibold">{{ titulo }}</h1>
            <button class="access-button" type="button" :disabled="ocupado || !tipos.length" @click="abrir()">Nuevo {{ unidad }}</button>
        </header>

        <div class="mt-5 flex flex-wrap items-end gap-3">
            <BusquedaSugerida class="min-w-60 grow" etiqueta="Buscar por nombre o documento" :buscar="sugerir"
                :texto="item => item.nombre + (item.documento ? ' · ' + item.documento : '')" :disabled="ocupado"
                @seleccionar="seleccionar" @sin-resultados="error = 'No se encontraron registros.'" @error="error = $event"
                @limpiar="filtro = ''; run(() => cargar())" />
            <label v-if="editar">Estado
                <select v-model="filtroEstado" class="access-input mt-1" @change="filtro = ''; run(() => cargar())">
                    <option value="activos">Activos</option><option value="inactivos">Inactivos</option><option value="todos">Todos</option>
                </select>
            </label>
            <button v-if="filtro" class="mt-2 underline" type="button" @click="filtro = ''; run(() => cargar())">Ver todos</button>
        </div>
        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="estado" role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-green-900">{{ estado }}</p>

        <form v-if="ficha" class="mt-5 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="guardar">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ ficha.id ? 'Editar ' + unidad : 'Nuevo ' + unidad }}</h2>
                <button type="button" class="underline" :disabled="ocupado" @click="ficha = undefined">Cerrar</button>
            </div>
            <fieldset class="mt-4 grid gap-3 sm:grid-cols-2" :disabled="ocupado">
                <label class="sm:col-span-2">Nombre o razón social<input v-model="ficha.nombre" class="access-input mt-1" maxlength="255" required></label>
                <label>Tipo de documento<select v-model="ficha.tipo_documento" class="access-input mt-1" @change="ficha.documento = ''">
                    <option v-for="tipo in tipos" :key="tipo.id" :value="tipo.id">{{ tipo.descripcion }}</option>
                </select></label>
                <label v-if="ficha.tipo_documento !== 0">Número de documento<input v-model="ficha.documento" class="access-input mt-1" maxlength="20" required></label>
                <label>Teléfono (opcional)<input v-model="ficha.telefono" type="tel" class="access-input mt-1" maxlength="30"></label>
                <label>Dirección (opcional)<input v-model="ficha.direccion" class="access-input mt-1" maxlength="255"></label>
                <label v-if="ficha.id" class="flex items-center gap-2"><input v-model="ficha.activo" type="checkbox"> Registro activo</label>
                <button class="access-button justify-self-start">Guardar</button>
            </fieldset>
        </form>

        <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left">
                <thead class="bg-slate-200"><tr><th scope="col" class="p-3">Nombre</th><th scope="col" class="p-3">Documento</th><th v-if="editar" scope="col" class="p-3">Estado</th></tr></thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="fila in resultados?.data" :key="fila.id">
                        <td class="p-3">
                            <button v-if="editar" type="button" class="text-left font-medium text-blue-800 underline" :disabled="ocupado" @click="abrir(fila)">{{ fila.nombre }}</button>
                            <span v-else>{{ fila.nombre }}</span>
                        </td>
                        <td class="p-3">{{ fila.documento ?? 'Sin documento' }}</td>
                        <td v-if="editar" class="p-3">{{ fila.activo ? 'Activo' : 'Inactivo' }}</td>
                    </tr>
                    <tr v-if="!resultados?.data.length"><td :colspan="editar ? 3 : 2" class="p-4">{{ ocupado ? 'Consultando…' : 'No se encontraron registros.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="resultados && resultados.last_page > 1" aria-label="Páginas del catálogo" class="mt-4 flex items-center gap-4">
            <button class="access-button" type="button" :disabled="ocupado || resultados.current_page === 1" @click="run(() => cargar(resultados!.current_page - 1))">Anterior</button>
            <span>Página {{ resultados.current_page }} de {{ resultados.last_page }}</span>
            <button class="access-button" type="button" :disabled="ocupado || resultados.current_page >= resultados.last_page" @click="run(() => cargar(resultados!.current_page + 1))">Siguiente</button>
        </nav>
    </main>
</template>
