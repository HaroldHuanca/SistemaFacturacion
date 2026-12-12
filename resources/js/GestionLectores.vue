<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { confirmar } from './feedback'

type Lector = { id?: number; identificador: string; nombre: string; activo: boolean; operador_asignado?: boolean }
type Candidato = { huella: string; nombre: string; ruta: string; clase: 'escaner' | 'teclado'; permitido: boolean; id_lector: number | null }
const lectores = ref<Lector[]>([])
const detectados = ref<{ agente_conectado: boolean; dispositivos: Candidato[] }>()
const mostrarTeclados = ref(true)
let temporizador: number | undefined
const ficha = ref<Lector>()
const asignarme = ref(false)
const ocupado = ref(false)
const error = ref('')
const mensaje = ref('')
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''

async function api<T>(ruta = '', metodo = 'GET', datos?: object) {
    const respuesta = await fetch('/api/v1/lectores' + ruta, {
        method: metodo,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: datos ? JSON.stringify(datos) : undefined,
    })
    const resultado = await respuesta.json()
    if (!respuesta.ok) throw new Error(Object.values(resultado.errors ?? {}).flat().join(' ') || resultado.message || 'No se pudo actualizar el lector.')
    return resultado as T
}

async function ejecutar(accion: () => Promise<void>) {
    ocupado.value = true
    error.value = mensaje.value = ''
    try { await accion() } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo completar la operación.'
    } finally { ocupado.value = false }
}

async function cargar() {
    detectados.value = await api<typeof detectados.value>('/detectados')
}

async function registrar(candidato: Candidato) {
    const texto = candidato.permitido
        ? 'Confirma que ' + candidato.nombre + ' se usará exclusivamente como lector de códigos. Verifica que no sea tu teclado de trabajo.'
        : candidato.nombre + ' quedará registrado como inactivo y seguirá disponible para el sistema operativo.'
    if (!await confirmar('Vincular dispositivo', texto, candidato.permitido ? 'Vincular' : 'Guardar inactivo')) return
    return ejecutar(async () => {
        await api('/detectados', 'POST', { huella: candidato.huella, nombre: candidato.nombre.slice(0, 100), dedicado_confirmado: true })
        lectores.value = await api<Lector[]>()
        await cargar()
        mensaje.value = candidato.permitido ? 'Lector vinculado.' : 'Dispositivo guardado como inactivo. Para usarlo como lector, autoriza su ruta en el servidor.'
    })
}

function guardar() {
    if (!ficha.value) return
    const { id, ...datos } = ficha.value
    return ejecutar(async () => {
        if (!id) return
        await api('/' + id, 'PUT', { nombre: datos.nombre, identificador: datos.identificador,
            activo: datos.activo, asignarme: asignarme.value })
        lectores.value = await api<Lector[]>()
        ficha.value = undefined
        mensaje.value = 'Lector guardado.'
    })
}
onMounted(() => {
    void ejecutar(async () => { lectores.value = await api<Lector[]>(); await cargar() })
    temporizador = window.setInterval(() => {
        if (!ocupado.value) void cargar().catch(() => { detectados.value = undefined })
    }, 5000)
})
onUnmounted(() => window.clearInterval(temporizador))
</script>

<template>
    <main class="mx-auto max-w-5xl p-5">
        <h1 class="text-2xl font-semibold">Lectores USB</h1>
        <section class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Dispositivos detectados en el servidor</h2>
                <button type="button" class="access-button" :disabled="ocupado" @click="ejecutar(cargar)">Actualizar detección</button>
            </div>
            <p v-if="!detectados?.agente_conectado" class="text-slate-700">El adaptador Linux no está conectado. En el servidor, ejecuta php artisan lectores:adaptador.</p>
            <template v-else>
                <label class="flex gap-2"><input v-model="mostrarTeclados" type="checkbox"> Mostrar también teclados USB</label>
                <p v-if="!detectados.dispositivos.some(item => mostrarTeclados || item.clase === 'escaner')">No se encontraron candidatos con este filtro.</p>
                <ul v-else class="divide-y divide-slate-200">
                    <li v-for="item in detectados.dispositivos.filter(item => mostrarTeclados || item.clase === 'escaner')" :key="item.huella" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0"><p class="font-medium">{{ item.nombre }} · {{ item.clase === 'escaner' ? 'Posible escáner' : 'Teclado USB' }}</p>
                            <p class="break-all text-xs text-slate-600">{{ item.ruta }}</p></div>
                        <span v-if="item.id_lector" class="text-sm">Vinculado</span>
                        <button v-else type="button" class="access-button" :disabled="ocupado" @click="registrar(item)">
                            {{ item.permitido ? 'Vincular' : 'Guardar inactivo' }}
                        </button>
                    </li>
                </ul>
            </template>
        </section>
        <h2 class="mt-6 text-lg font-semibold">Lectores vinculados</h2>
        <p v-if="error" role="alert" class="mt-3 text-red-800">{{ error }}</p>
        <p v-if="mensaje" role="status" class="mt-3 text-teal-800">{{ mensaje }}</p>
        <form v-if="ficha" class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-white p-4" @submit.prevent="guardar">
            <label class="block">Nombre<input v-model="ficha.nombre" class="access-input" maxlength="100" required></label>
            <label class="block">Identificador del adaptador<input :value="ficha.identificador" class="access-input" readonly></label>
            <label class="block"><input v-model="ficha.activo" type="checkbox"> Activo</label>
            <label class="block"><input v-model="asignarme" type="checkbox">
                Atribuir a mi cuenta las ventas automáticas de este lector
            </label>
            <p v-if="!ficha.operador_asignado" class="text-sm">El lector todavía no tiene un operador asignado.</p>
            <button class="access-button" :disabled="ocupado">Guardar lector</button>
            <button type="button" class="ml-3 underline" @click="ficha = undefined">Cerrar</button>
        </form>
        <ul v-if="lectores.length" class="mt-4 divide-y divide-slate-200 rounded-xl bg-white">
            <li v-for="lector in lectores" :key="lector.id" class="flex justify-between gap-3 p-4">
                <button type="button" class="font-medium underline" @click="ficha = { ...lector }; asignarme = false">{{ lector.nombre }}</button>
                <span>{{ lector.identificador }} · {{ lector.activo ? 'Activo' : 'Inactivo' }}</span>
            </li>
        </ul>
        <p v-else class="mt-4">No hay lectores registrados.</p>
    </main>
</template>
