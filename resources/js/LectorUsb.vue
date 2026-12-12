<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'

const props = defineProps<{ modulo: 'VENTAS' | 'PRODUCTOS' | 'COMPRAS' | 'INVENTARIO'; procesar: (codigo: string) => Promise<void> }>()
const emit = defineEmits<{ error: [mensaje: string] }>()
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const lectores = ref<{ id: number; nombre: string; activo: boolean; disponible: boolean }[]>([])
const seleccionado = ref(0)
const ocupado = ref(false)
let reserva: { id: number; token: string } | undefined
let atendida: number | null = null
let consultando = false
let temporizador: number | undefined
let cambio: Promise<void> | undefined
let liberacion: Promise<void> | undefined
let saliendo = false

async function api<T>(ruta: string, datos?: object, keepalive = false) {
    const respuesta = await fetch('/api/v1/lectores' + ruta, {
        method: datos ? 'POST' : 'GET', keepalive,
        signal: keepalive ? undefined : AbortSignal.timeout(5000),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: datos ? JSON.stringify(datos) : undefined,
    })
    const json = await respuesta.json()
    if (!respuesta.ok) throw new Error(json.message ?? 'No se pudo utilizar el lector.')
    return json as T
}

function liberar(keepalive = false): Promise<void> {
    if (liberacion) return liberacion
    const actual = reserva
    if (!actual) return Promise.resolve()
    atendida = null
    liberacion = api('/' + actual.id + '/liberar', { token: actual.token }, keepalive)
        .then(() => {
            reserva = undefined
            seleccionado.value = 0
        })
        .finally(() => { liberacion = undefined })
    return liberacion
}

function salir() {
    saliendo = true
    void liberar(true).catch(() => {})
}

function restaurar() {
    saliendo = false
}

async function navegar(event: MouseEvent) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
        || event.shiftKey || event.altKey || (!reserva && !cambio && !liberacion)) return
    const enlace = event.target instanceof Element ? event.target.closest('a[href]') : null
    if (!(enlace instanceof HTMLAnchorElement) || enlace.origin !== location.origin
        || (enlace.target && enlace.target !== '_self') || enlace.hasAttribute('download')
        || (enlace.pathname === location.pathname && enlace.search === location.search && enlace.hash)) return

    event.preventDefault()
    if (saliendo) return
    saliendo = true
    try {
        await cambio
        await liberar()
        location.assign(enlace.href)
    } catch (error) {
        saliendo = false
        emit('error', error instanceof Error ? error.message : 'No se pudo liberar el lector. Intenta salir de nuevo.')
    }
}

async function cambiar(event: Event) {
    const selector = event.target as HTMLSelectElement
    const id = Number(selector.value)
    ocupado.value = true
    const operacion = (async () => {
        await liberar()
        if (id && !saliendo) {
            const resultado = await api<{ token: string }>('/' + id + '/reserva', { modulo: props.modulo })
            reserva = { id, token: resultado.token }
            if (saliendo) await liberar()
        }
        seleccionado.value = reserva?.id ?? 0
        selector.value = String(seleccionado.value)
    })()
    cambio = operacion
    try {
        await operacion
    } catch (error) {
        seleccionado.value = reserva?.id ?? 0
        selector.value = String(seleccionado.value)
        emit('error', error instanceof Error ? error.message : 'Lector no disponible.')
    } finally {
        cambio = undefined
        ocupado.value = false
    }
}

async function consultar() {
    if (!reserva || consultando || ocupado.value || saliendo || liberacion) return
    const actual = reserva
    consultando = true
    try {
        const respuesta = await api<{ lectura: { id: number; codigo: string } | null }>('/' + actual.id + '/lecturas', { token: actual.token, atendida })
        if (reserva !== actual || saliendo || liberacion) return
        if (respuesta.lectura) {
            await props.procesar(respuesta.lectura.codigo)
            if (reserva === actual) atendida = respuesta.lectura.id
        }
    } catch (error) {
        if (reserva === actual) emit('error', error instanceof Error ? error.message : 'No se pudo leer el código.')
    } finally {
        consultando = false
    }
}

onMounted(async () => {
    document.addEventListener('click', navegar)
    window.addEventListener('pagehide', salir)
    window.addEventListener('pageshow', restaurar)
    temporizador = window.setInterval(() => void consultar(), 800)
    try {
        lectores.value = (await api<typeof lectores.value>('')).filter(item => item.disponible)
    } catch (error) {
        emit('error', error instanceof Error ? error.message : 'No se pudieron consultar los lectores.')
    }
})
onUnmounted(() => {
    document.removeEventListener('click', navegar)
    window.removeEventListener('pagehide', salir)
    window.removeEventListener('pageshow', restaurar)
    window.clearInterval(temporizador)
    salir()
})
</script>

<template>
    <label class="block text-sm font-medium">Lector
        <select :value="seleccionado" class="access-input mt-1" :disabled="ocupado" @change="cambiar">
            <option :value="0">{{ lectores.length ? 'Sin reserva' : 'Sin lectores conectados' }}</option>
            <option v-for="lector in lectores" :key="lector.id" :value="lector.id">{{ lector.nombre }}</option>
        </select>
    </label>
</template>
