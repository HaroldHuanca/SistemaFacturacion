<script setup lang="ts">
import Accion from './Accion.vue'
import { onMounted, onUnmounted, ref } from 'vue'
import Swal from 'sweetalert2'

const visible = ref(false)
let timer: number | undefined

async function revisar() {
    try {
        const respuesta = await fetch('/api/v1/comprobantes/sunat-beta/cola', { headers: { Accept: 'application/json' } })
        if (!respuesta.ok) return
        const cola = await respuesta.json()
        visible.value = !!cola.mostrar_alerta
        const clave = 'sunat-beta-alerta:' + cola.dia
        if (!visible.value || localStorage.getItem(clave) || Swal.isVisible() || document.hidden) return

        localStorage.setItem(clave, '1')
        const accion = await Swal.fire({
            title: 'Boletas pendientes de SUNAT Beta', icon: 'warning',
            text: 'Por reenviar: ' + cola.pendientes + ' · En cola: ' + cola.en_cola + ' · Para revisión: ' + cola.revision,
            confirmButtonText: 'Ver historial', showCancelButton: true, cancelButtonText: 'Cerrar',
        })
        if (accion.isConfirmed) window.location.assign('/ventas/historial')
    } catch {
        // El siguiente ciclo permite recuperar una desconexión temporal.
    }
}

onMounted(() => {
    void revisar()
    timer = window.setInterval(revisar, 30_000)
})
onUnmounted(() => window.clearInterval(timer))
</script>

<template>
    <aside v-if="visible" class="bg-amber-100 px-4 py-2 text-sm text-amber-950">
        Hay boletas pendientes en SUNAT Beta. <Accion icono="historial" etiqueta="Ver historial" texto href="/ventas/historial" />
    </aside>
</template>
