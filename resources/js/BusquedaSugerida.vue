<script setup lang="ts" generic="T extends { id?: number | null }">
import { Search } from 'lucide-vue-next'
import { getCurrentInstance, onUnmounted, ref, shallowRef } from 'vue'

const props = defineProps<{
    etiqueta: string
    buscar: (consulta: string, signal: AbortSignal) => Promise<T[]>
    texto: (item: T) => string
    disabled?: boolean
}>()
const emit = defineEmits<{
    seleccionar: [item: T, consulta: string]
    sinResultados: [consulta: string]
    limpiar: []
    resultados: [consulta: string]
    error: [mensaje: string]
}>()
const id = 'sugerencias-' + getCurrentInstance()!.uid
const campo = ref<HTMLInputElement>()
const consulta = ref('')
const filas = shallowRef<T[]>([])
const abierta = ref(false)
const lista = ref(false)
const activa = ref(0)
let timer: number | undefined
let peticion: AbortController | undefined

function cancelar() {
    window.clearTimeout(timer)
    peticion?.abort()
}

async function cargar(texto: string) {
    cancelar()
    const actual = new AbortController()
    peticion = actual
    lista.value = false
    try {
        const datos = await props.buscar(texto, actual.signal)
        if (actual.signal.aborted || consulta.value.trim() !== texto) return
        filas.value = datos
        activa.value = 0
        lista.value = true
        emit('resultados', texto)
    } catch (error) {
        if (!actual.signal.aborted) emit('error', error instanceof Error ? error.message : 'No se pudo buscar.')
    }
}

function programar() {
    cancelar()
    filas.value = []
    lista.value = false
    const texto = consulta.value.trim()
    abierta.value = !!texto
    if (texto) timer = window.setTimeout(() => void cargar(texto), 180)
    else emit('limpiar')
}

function elegir(item: T) {
    if (props.disabled) return
    const texto = consulta.value.trim()
    cancelar()
    abierta.value = false
    consulta.value = ''
    filas.value = []
    emit('seleccionar', item, texto)
    campo.value?.focus()
}

async function enter() {
    if (props.disabled) return
    const texto = consulta.value.trim()
    if (!texto) return
    if (!lista.value) await cargar(texto)
    if (texto !== consulta.value.trim() || !lista.value) return
    const item = filas.value[activa.value] ?? filas.value[0]
    if (item) elegir(item)
    else emit('sinResultados', texto)
}

function mover(paso: number) {
    if (!filas.value.length) return
    abierta.value = true
    activa.value = (activa.value + paso + filas.value.length) % filas.value.length
}

defineExpose({ focus: () => campo.value?.focus() })
onUnmounted(cancelar)
</script>

<template>
    <div class="relative">
        <label :for="id + '-input'" class="text-sm font-medium">{{ etiqueta }}</label>
        <div class="caja-busqueda-campo relative mt-1">
            <Search :size="18" aria-hidden="true" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-slate-600" />
            <input :id="id + '-input'" ref="campo" v-model="consulta" class="access-input" type="search"
                role="combobox" autocomplete="off" maxlength="200" aria-autocomplete="list" :aria-expanded="abierta && lista"
                :aria-controls="id" :aria-activedescendant="abierta && filas.length ? id + '-' + activa : undefined"
                :disabled="disabled" @input="programar" @focus="abierta = !!consulta" @blur="abierta = false"
                @keydown.enter.prevent="enter" @keydown.down.prevent="mover(1)" @keydown.up.prevent="mover(-1)" @keydown.esc.prevent="abierta = false">
        </div>
        <ul v-if="abierta && lista" :id="id" role="listbox" class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg">
            <li v-for="(item, indice) in filas" :id="id + '-' + indice" :key="item.id ?? 'sin-presentacion-' + indice" role="option" :aria-selected="indice === activa"
                class="cursor-pointer px-3 py-2 hover:bg-teal-50" :class="{ 'bg-teal-100': indice === activa }"
                @mousemove="activa = indice" @mousedown.prevent @click="elegir(item)">{{ texto(item) }}</li>
            <li v-if="!filas.length" class="px-3 py-2 text-slate-600" role="presentation">Sin coincidencias</li>
        </ul>
    </div>
</template>
