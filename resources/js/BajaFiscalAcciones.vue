<script lang="ts">
export type BajaFiscal = {
    id: number; tipo: 'RA' | 'RC'; fecha_folio: string; correlativo: number; estado: string
    motivo_baja: string; ticket: string | null; codigo: string | null; mensaje: string | null; cdr: number
}

export function estadoBaja(estado: string) {
    const estados: Record<string, string> = {
        generado: 'Baja preparada', en_proceso: 'Baja pendiente', aceptado: 'Dado de baja',
        observado: 'Dado de baja con observaciones', rechazado: 'Baja rechazada', incierto: 'Envío de baja por confirmar',
    }
    return estados[estado] ?? estado
}
</script>

<script setup lang="ts">
import { ref } from 'vue'
import Swal from 'sweetalert2'
import Accion from './Accion.vue'

const props = defineProps<{ comprobante: number; baja?: BajaFiscal | null; elegible?: boolean }>()
const emit = defineEmits<{ actualizada: [] }>()
const ocupado = ref(false)
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const lotes = '/api/v1/comprobantes/sunat-beta/resumenes/'
const destinoAlerta = () => document.querySelector<HTMLElement>('dialog[open]') ?? document.body

async function registrar() {
    const confirmacion = await Swal.fire<string>({
        target: destinoAlerta(),
        title: 'Preparar baja en SUNAT Beta',
        input: 'text',
        inputLabel: 'Motivo de la baja',
        inputAttributes: { maxlength: '100' },
        inputValidator: valor => valor.trim().length < 5 ? 'Escribe un motivo de al menos 5 caracteres.' : undefined,
        text: 'Al confirmar declaras que el documento es ficticio y que nunca se entregó ni se puso a disposición del cliente.',
        confirmButtonText: 'Confirmo y preparo la baja',
        cancelButtonText: 'Cancelar',
        showCancelButton: true,
    })
    if (!confirmacion.isConfirmed || !confirmacion.value) return
    await ejecutar('/api/v1/comprobantes/' + props.comprobante + '/baja-beta', {
        motivo: confirmacion.value.trim(), no_otorgado: true, operacion_ficticia: true,
    })
}

async function procesar(accion: 'envio' | 'consulta') {
    const baja = props.baja
    if (!baja) return
    if (accion === 'envio') {
        const confirmacion = await Swal.fire({
            target: destinoAlerta(), title: 'Enviar baja a SUNAT Beta',
            text: 'Confirma que todos los datos del lote son ficticios.',
            showCancelButton: true, confirmButtonText: 'Enviar baja', cancelButtonText: 'Cancelar',
        })
        if (!confirmacion.isConfirmed) return
    }
    await ejecutar(lotes + baja.id + '/' + accion, accion === 'envio' ? { operacion_ficticia: true } : {})
}

async function ejecutar(url: string, datos: object) {
    ocupado.value = true
    try {
        const respuesta = await fetch(url, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(datos),
        })
        if (respuesta.redirected) throw new Error('Tu sesión ha terminado.')
        const resultado = await respuesta.json()
        if (!respuesta.ok) throw new Error(resultado.message ?? 'No se pudo completar la baja.')
        emit('actualizada')
        await Swal.fire({
            target: destinoAlerta(),
            title: resultado.estado ? estadoBaja(resultado.estado) : 'Baja preparada',
            text: resultado.mensaje ?? 'Revisa el XML antes de enviarlo a SUNAT Beta.',
            icon: ['incierto', 'rechazado'].includes(resultado.estado) ? 'warning' : 'info',
        })
    } catch (error) {
        await Swal.fire({ target: destinoAlerta(), title: 'No se completó la acción',
            text: error instanceof Error ? error.message : 'Vuelve a intentarlo.', icon: 'error' })
    } finally {
        ocupado.value = false
    }
}
</script>

<template>
    <Accion v-if="elegible" icono="tachar" etiqueta="Preparar baja Beta" texto :disabled="ocupado" @click="registrar" />
    <template v-if="baja">
        <Accion v-if="baja.estado === 'generado'" icono="enviar" etiqueta="Enviar baja a Beta" texto
            :disabled="ocupado" @click="procesar('envio')" />
        <Accion v-if="baja.estado === 'en_proceso'" icono="actualizar" etiqueta="Consultar ticket de baja" texto
            :disabled="ocupado" @click="procesar('consulta')" />
        <Accion icono="xml" etiqueta="Descargar XML de baja" :href="lotes + baja.id + '/xml'" />
        <Accion v-if="Number(baja.cdr)" icono="descargar" etiqueta="Descargar CDR de baja" :href="lotes + baja.id + '/cdr'" />
    </template>
</template>
