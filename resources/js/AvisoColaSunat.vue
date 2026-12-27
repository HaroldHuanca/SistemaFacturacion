<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue'
import { Bell } from 'lucide-vue-next'
import Swal from 'sweetalert2'
import { colaSunat, consultarColaSunat } from './colaSunat'

const pendientes = computed(() => {
    const cola = colaSunat.value
    return (cola?.pendientes ?? 0) + (cola?.revision ?? 0) + (cola?.lote ? cola.lote.total - cola.lote.procesados : 0)
})
let timer: number | undefined

async function revisar() {
    if (document.hidden) return
    try {
        await consultarColaSunat()
        const cola = colaSunat.value
        if (!cola?.mostrar_alerta || Swal.isVisible() || document.querySelector('dialog[open]')) return
        const motivo = cola.alerta_cierre ? 'cierre' : 'anteriores'
        const clave = 'sunat-beta-alerta:' + cola.dia + ':' + motivo
        if (sessionStorage.getItem(clave)) return

        sessionStorage.setItem(clave, '1')
        const accion = await Swal.fire({
            title: 'Comprobantes pendientes de SUNAT Beta', icon: 'warning',
            text: 'Por reenviar: ' + cola.pendientes + ' · Para revisión: ' + cola.revision + ' · En cola: ' + cola.en_cola,
            confirmButtonText: 'Ver historial', showCancelButton: true, cancelButtonText: 'Cerrar',
        })
        if (accion.isConfirmed && window.location.pathname !== '/ventas/historial') {
            window.location.assign('/ventas/historial')
        }
    } catch {
        // El siguiente ciclo recupera una desconexión temporal.
    }
}

function advertirSalida(evento: BeforeUnloadEvent) {
    const lote = colaSunat.value?.lote
    if (lote && lote.procesados < lote.total) {
        evento.preventDefault()
        evento.returnValue = ''
    }
}

onMounted(() => {
    void revisar()
    timer = window.setInterval(revisar, 5000)
    document.addEventListener('visibilitychange', revisar)
    window.addEventListener('beforeunload', advertirSalida)
})
onUnmounted(() => {
    window.clearInterval(timer)
    document.removeEventListener('visibilitychange', revisar)
    window.removeEventListener('beforeunload', advertirSalida)
})
</script>

<template>
    <a v-if="colaSunat?.habilitada" href="/ventas/historial" aria-live="polite"
        :aria-label="pendientes + ' comprobantes pendientes de SUNAT Beta. Ver historial'"
        title="Comprobantes pendientes de SUNAT Beta"
        class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-1 text-sm font-semibold"
        :class="pendientes ? 'bg-amber-100 text-amber-950' : 'bg-slate-100 text-slate-800'">
        <Bell :size="16" aria-hidden="true" /> {{ pendientes }}
    </a>
</template>
