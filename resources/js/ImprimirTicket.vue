<script setup lang="ts">
import { ref } from 'vue'
import Accion from './Accion.vue'
import Swal from 'sweetalert2'

const props = defineProps<{ comprobante: number }>()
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
        if (datos.seguimiento) {
            for (const espera of [1800, 3200]) {
                await new Promise(resolve => window.setTimeout(resolve, espera))
                const estado = await fetch(datos.seguimiento, { headers: { Accept: 'application/json' } })
                if (!estado.ok) throw new Error('Seguimiento no disponible.')
                const seguimiento = await estado.json() as { pendiente: boolean; problema: string | null }
                if (seguimiento.problema) {
                    await Swal.fire({
                        icon: 'warning', title: 'Revisa la impresora',
                        text: seguimiento.problema + ' El comprobante ya está en cola. Evita enviarlo otra vez.',
                    })
                    return
                }
                if (!seguimiento.pendiente) break
            }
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
    <Accion icono="imprimir" estilo="primario"
        :etiqueta="enviando ? 'Enviando a la impresora…' : 'Imprimir ticket directamente'"
        :disabled="enviando" @click="imprimir" />
</template>
