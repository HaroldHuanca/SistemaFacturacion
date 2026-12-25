<script setup lang="ts">
import Accion from './Accion.vue'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { confirmar } from './feedback'

type Lector = { id: number; identificador: string; nombre: string; activo: boolean; operador_asignado?: boolean }
type Candidato = { huella: string; nombre: string; ruta: string; clase: 'escaner' | 'teclado'; permitido: boolean; id_lector: number | null; puerto_dedicado?: boolean; accesible?: boolean; lector_activo?: boolean; autorizado_linux?: boolean; autorizacion?: string | null }
const lectores = ref<Lector[]>([])
const detectados = ref<{ agente_conectado: boolean; dispositivos: Candidato[] }>()
const mostrarTeclados = ref(true)
const dispositivosVisibles = computed(() => (detectados.value?.dispositivos ?? [])
    .filter(item => item.id_lector !== null || mostrarTeclados.value || item.clase === 'escaner'))
const lectoresSinConexion = computed(() => {
    const idsDetectados = new Set(detectados.value?.dispositivos.map(item => item.id_lector))
    return lectores.value.filter(lector => !idsDetectados.has(lector.id))
})

let temporizador: number | undefined
const ficha = ref<Lector>()
const prueba = ref<{ token: string; candidato: Candidato; codigo?: string }>()
const reemplaza = ref<number>()
let comprobando = false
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

function nombreEquipo(item: Candidato) {
    return lectores.value.find(lector => lector.id === item.id_lector)?.nombre ?? item.nombre
}

function editar(id: number) {
    const lector = lectores.value.find(item => item.id === id)
    if (!lector) return
    ficha.value = { ...lector }
    asignarme.value = false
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

async function autorizar(candidato: Candidato) {
    if (!await confirmar('Autorizar lector', 'Confirma que ' + candidato.nombre + ' es el lector dedicado. Linux abrirá su propio diálogo de autorización en la PC de caja.', 'Solicitar permiso')) return
    await ejecutar(async () => {
        await api('/detectados/autorizar', 'POST', { huella: candidato.huella, dedicado_confirmado: true })
        await cargar()
    })
}

async function iniciarPrueba(candidato: Candidato) {
    if (!await confirmar('Probar lector', 'Confirma que este equipo es un lector dedicado conectado al puerto de caja.', 'Iniciar prueba')) return
    await ejecutar(async () => {
        const resultado = await api<{ token: string }>('/detectados/pruebas', 'POST', {
            huella: candidato.huella, dedicado_confirmado: true,
        })
        reemplaza.value = undefined
        prueba.value = { token: resultado.token, candidato }
    })
}

async function consultarPrueba() {
    const actual = prueba.value
    if (!actual || actual.codigo || comprobando) return
    comprobando = true
    try {
        const resultado = await api<{ codigo: string | null }>('/detectados/pruebas/' + actual.token)
        if (resultado.codigo && prueba.value === actual) actual.codigo = resultado.codigo
    } catch (fallo) {
        if (prueba.value === actual) {
            prueba.value = undefined
            error.value = fallo instanceof Error ? fallo.message : 'La prueba terminó.'
        }
    } finally { comprobando = false }
}

function cerrarPrueba() {
    const actual = prueba.value
    if (!actual) return
    return ejecutar(async () => {
        await api('/detectados/pruebas/' + actual.token, 'DELETE')
        prueba.value = undefined
    })
}

function activarPrueba() {
    const actual = prueba.value
    if (!actual?.codigo) return
    return ejecutar(async () => {
        await api('/detectados', 'POST', { huella: actual.candidato.huella, nombre: actual.candidato.nombre.slice(0, 100),
            dedicado_confirmado: true, prueba: actual.token, reemplaza: reemplaza.value })
        prueba.value = undefined
        lectores.value = await api<Lector[]>()
        await cargar()
        mensaje.value = 'Lector activado.'
    })
}

function guardar() {
    if (!ficha.value) return
    const { id, ...datos } = ficha.value
    return ejecutar(async () => {
        await api('/' + id, 'PUT', { nombre: datos.nombre, identificador: datos.identificador,
            activo: datos.activo, asignarme: asignarme.value })
        lectores.value = await api<Lector[]>()
        ficha.value = undefined
        await cargar()
        mensaje.value = 'Lector guardado.'
    })
}
onMounted(() => {
    void ejecutar(async () => { lectores.value = await api<Lector[]>(); await cargar() })
    temporizador = window.setInterval(() => {
        if (!ocupado.value) {
            if (prueba.value) void consultarPrueba()
            else void cargar().catch(() => { detectados.value = undefined })
        }
    }, 1500)
})
onUnmounted(() => window.clearInterval(temporizador))
</script>

<template>
    <main class="mx-auto pb-12">
        <h1 class="text-2xl font-semibold">Lectores USB</h1>
        <section class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Dispositivos conectados</h2>
                <Accion icono="actualizar" etiqueta="Actualizar detección" texto :disabled="ocupado" @click="ejecutar(cargar)" />
            </div>
            <p v-if="!detectados?.agente_conectado" class="text-slate-700">El adaptador Linux no está conectado. Inicia el sistema con php artisan tienda:iniciar.</p>
            <template v-else>
                <label class="flex gap-2"><input v-model="mostrarTeclados" type="checkbox"> Mostrar también teclados USB</label>
                <p v-if="!dispositivosVisibles.length">No se encontraron candidatos con este filtro.</p>
                <ul v-else class="divide-y divide-slate-200">
                    <li v-for="item in dispositivosVisibles" :key="item.huella" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0"><p class="font-medium">{{ nombreEquipo(item) }} · {{ item.clase === 'escaner' ? 'Posible escáner' : 'Teclado USB' }}</p>
                            <p class="break-all text-xs text-slate-600">{{ item.ruta }}</p></div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Accion v-if="item.id_lector !== null" icono="editar" :etiqueta="'Editar lector ' + nombreEquipo(item)"
                                :disabled="ocupado" @click="editar(item.id_lector)" />
                            <Accion v-if="(item.autorizado_linux || item.puerto_dedicado) && item.accesible && !item.lector_activo"
                                icono="lector" etiqueta="Probar lector" texto :disabled="ocupado || !!prueba" @click="iniciarPrueba(item)" />
                            <span v-else-if="(item.autorizado_linux || item.puerto_dedicado) && !item.accesible" class="text-sm">Falta permiso de Linux</span>
                            <span v-else-if="item.autorizacion === 'pendiente'" role="status">Confirma el permiso en el escritorio de Linux.</span>
                            <span v-else-if="item.autorizacion === 'sin_asistente'" role="status">El asistente local de Linux no está disponible.</span>
                            <span v-else-if="item.autorizacion === 'cancelado'" role="status">Autorización cancelada.</span>
                            <span v-else-if="item.autorizacion === 'error'" role="status">Linux no pudo autorizar el dispositivo.</span>
                            <span v-else-if="item.id_lector && item.lector_activo && item.permitido && item.accesible" class="text-sm">Vinculado</span>
                            <Accion v-else-if="!item.permitido || !item.accesible || item.id_lector" icono="seguridad" etiqueta="Autorizar dispositivo"
                                texto :disabled="ocupado || !!prueba" @click="autorizar(item)" />
                            <Accion v-else icono="guardar" :etiqueta="item.permitido ? 'Vincular' : 'Guardar inactivo'"
                                texto :disabled="ocupado" @click="registrar(item)" />
                        </div>
                    </li>
                </ul>
            </template>
        </section>
        <section v-if="prueba" class="mt-4 grid gap-3 rounded-xl border border-slate-200 bg-white p-4">
            <h2 class="font-semibold">Prueba de {{ prueba.candidato.nombre }}</h2>
            <p v-if="!prueba.codigo" role="status">Escanea un código dentro de los próximos 45 segundos.</p>
            <template v-else>
                <p role="status">Código recibido {{ prueba.codigo }}</p>
                <label>Reemplazar lector
                    <select v-model="reemplaza" class="access-input mt-1" :disabled="ocupado">
                        <option :value="undefined">Añadir como lector independiente</option>
                        <option v-for="lector in lectores.filter(item => item.id !== prueba?.candidato.id_lector)"
                            :key="lector.id" :value="lector.id">{{ lector.nombre }}</option>
                    </select>
                </label>
                <Accion icono="verificar" etiqueta="Activar lector" texto estilo="primario" :disabled="ocupado" @click="activarPrueba" class="justify-self-start" />
            </template>
            <Accion icono="cancelar" etiqueta="Cerrar prueba" :disabled="ocupado" @click="cerrarPrueba" class="justify-self-start" />
        </section>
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
            <Accion icono="guardar" etiqueta="Guardar lector" tipo="submit" texto estilo="primario" :disabled="ocupado" />
            <Accion icono="cancelar" etiqueta="Cerrar" @click="ficha = undefined" />
        </form>
        <details v-if="lectoresSinConexion.length" class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
            <summary class="cursor-pointer font-semibold">Vínculos sin dispositivo detectado ({{ lectoresSinConexion.length }})</summary>
            <ul class="mt-2 divide-y divide-slate-200">
                <li v-for="lector in lectoresSinConexion" :key="lector.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span>{{ lector.nombre }} · {{ lector.activo ? 'Activo' : 'Inactivo' }}</span>
                    <Accion icono="editar" :etiqueta="'Editar lector ' + lector.nombre" @click="editar(lector.id)" />
                </li>
            </ul>
        </details>
    </main>
</template>
