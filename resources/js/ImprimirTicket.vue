<script setup lang="ts">
import { ref } from 'vue'
import Accion from './Accion.vue'
import Swal from 'sweetalert2'

const props = defineProps<{ comprobante: number }>()
const habilitada = document.querySelector('meta[name="impresora-ticket"]') !== null
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const enviando = ref(false)

async function imprimir() {
    if (enviando.value) return
    enviando.value = true
    try {
        const respuesta = await fetch('/api/v1/comprobantes/' + props.comprobante + '/ticket', {
            method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) {
            await Swal.fire({ icon: 'warning', title: 'Imprimir ticket', text: datos.message ?? 'Revisa la cola de impresión.' })
            return
        }
        await Swal.fire({ icon: 'success', title: datos.mensaje, timer: 1800, showConfirmButton: false })
    } catch {
        await Swal.fire({ icon: 'warning', title: 'Envío sin confirmar', text: 'Revisa la cola de impresión antes de repetir.' })
    } finally {
        enviando.value = false
    }
}
</script>

<template>
    <Accion v-if="habilitada" icono="imprimir" estilo="primario"
        :etiqueta="enviando ? 'Enviando a la impresora…' : 'Enviar a la impresora térmica'"
        :disabled="enviando" @click="imprimir" />
</template>
