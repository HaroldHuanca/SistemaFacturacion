<script setup lang="ts">
import Accion from './Accion.vue'
import { onMounted, onUnmounted, ref } from 'vue'

defineProps<{ administrador: boolean }>()

type Voz = { id: string; nombre: string; muestra: boolean }
const voces = ref<Voz[]>([])
const activa = ref('')
const seleccion = ref('')
const abierta = ref(false)
const ocupada = ref(false)
const error = ref('')
let audio: HTMLAudioElement | undefined
const ruta = '/api/v1/voz-caja'

onMounted(async () => {
    try {
        const respuesta = await fetch(ruta, { headers: { Accept: 'application/json' } })
        if (!respuesta.ok) return
        const datos = await respuesta.json() as { voces: Voz[]; activa: string | null }
        voces.value = datos.voces
        activa.value = seleccion.value = datos.activa ?? ''
    } catch { /* La caja sigue operativa si el selector no está disponible. */ }
})

async function probar() {
    audio?.pause()
    error.value = ''
    audio = new Audio(ruta + '/' + encodeURIComponent(seleccion.value) + '/muestra')
    try { await audio.play() }
    catch { error.value = 'No se pudo reproducir la muestra.' }
}

async function guardar() {
    ocupada.value = true
    error.value = ''
    try {
        const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
        const respuesta = await fetch(ruta, {
            method: 'PUT',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ voz: seleccion.value }),
        })
        if (!respuesta.ok) throw new Error()
        const datos = await respuesta.json() as { activa: string }
        activa.value = datos.activa
    } catch {
        error.value = 'No se pudo cambiar la voz de caja.'
    } finally {
        ocupada.value = false
    }
}

onUnmounted(() => audio?.pause())
</script>

<template>
    <div v-if="voces.length" class="relative" @keydown.esc="abierta = false">
        <Accion icono="voz" etiqueta="Voz de caja" :aria-expanded="abierta" aria-controls="voces-caja" @click="abierta = !abierta" />
        <div v-if="abierta" id="voces-caja" class="absolute -right-12 z-40 sm:right-0 mt-2 grid w-64 gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-lg">
            <p class="text-sm">Activa: {{ voces.find(voz => voz.id === activa)?.nombre }}</p>
            <label class="text-sm">Voz
                <select v-model="seleccion" class="access-input mt-1" :disabled="ocupada">
                    <option v-for="voz in voces" :key="voz.id" :value="voz.id">{{ voz.nombre }}</option>
                </select>
            </label>
            <div class="flex gap-2">
                <Accion icono="reproducir" etiqueta="Escuchar muestra" :disabled="!voces.some(voz => voz.id === seleccion && voz.muestra)" @click="probar" />
                <Accion icono="verificar" etiqueta="Usar voz" texto estilo="primario" v-if="administrador" :disabled="ocupada || seleccion === activa" @click="guardar" />
            </div>
            <p v-if="error" role="alert" class="text-sm text-red-800">{{ error }}</p>
        </div>
    </div>
</template>
