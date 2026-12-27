<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Decimal from 'decimal.js'
import Accion from './Accion.vue'
import BajaFiscalAcciones, { estadoBaja, type BajaFiscal } from './BajaFiscalAcciones.vue'
import ComprobanteAcciones from './ComprobanteAcciones.vue'

type Linea = { id: number; descripcion: string; cantidad: string; disponible: string; unidad: string; factor: string | null; fraccionable: boolean; importe_original: string; importe_disponible: string }
type RespuestaBeta = { resultado: string; codigo: string | null; mensaje: string | null; cdr: boolean; resumen?: number | null }
type Nota = { envio_por_cola?: boolean; baja_beta?: BajaFiscal | null; puede_baja_beta?: boolean; codigo_motivo: string; beta?: RespuestaBeta | null; id_nota: number; reembolso: string; serie: string; correlativo: number }
type Consulta = { enviable_beta: boolean; original: string; aceptado: boolean; lineas: Linea[]; notas: Nota[] }

const props = defineProps<{ comprobante: number }>()
const emit = defineEmits<{ registrada: [] }>()
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const url = computed(() => '/api/v1/comprobantes/' + props.comprobante + '/devoluciones')
const dialogo = ref<HTMLDialogElement>()
const ficha = ref<Consulta>()
const total = ref(false)
const anulacion = ref(false)
const porEnviar = ref<number>()
const motivos: Record<string, string> = { '01': 'Anulación de operación', '06': 'Devolución total', '07': 'Devolución parcial' }
const consultaNotas = ref(false)
const motivosAnulacion = ['Venta registrada por duplicado', 'Operación cancelada por el cliente', 'Venta registrada por error']
const motivosDevolucion = ['Producto en mal estado', 'Producto vencido', 'Producto equivocado', 'Devolución solicitada por el cliente']
const motivoSeleccionado = ref('')
const otroMotivo = ref('')
const motivo = computed(() => motivoSeleccionado.value === 'otro' ? otroMotivo.value.trim() : motivoSeleccionado.value)
const error = ref('')
const ocupado = ref(false)
const cantidades = ref<Record<number, string>>({})
const reponer = ref<Record<number, boolean>>({})
const confirmado = ref(false)
const ultimaNota = ref<number>()
const solicitud = ref<{ id: string; cuerpo: string }>()

const disponibles = computed(() => ficha.value?.lineas.filter(fila => new Decimal(fila.disponible).gt(0)) ?? [])
const seleccion = computed(() => disponibles.value.filter(fila => /^\d{1,9}(?:\.\d{1,3})?$/.test(cantidades.value[fila.id] ?? '')
    && new Decimal(cantidades.value[fila.id]!).gt(0)))
const importe = computed(() => seleccion.value.reduce((suma, fila) => {
    const acumulado = new Decimal(fila.cantidad).minus(fila.disponible).plus(cantidades.value[fila.id]!)
    const devolucionAcumulada = new Decimal(fila.importe_original).mul(acumulado).div(fila.cantidad).toDecimalPlaces(2)
    return suma.plus(devolucionAcumulada).minus(new Decimal(fila.importe_original).minus(fila.importe_disponible))
}, new Decimal(0)).toFixed(2))

watch(importe, () => { confirmado.value = false })

function uuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16))
    bytes[6] = (bytes[6]! & 15) | 64
    bytes[8] = (bytes[8]! & 63) | 128
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}

async function cargarFicha() {
    const respuesta = await fetch(url.value, { headers: { Accept: 'application/json' } })
    const datos = await respuesta.json()
    if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo consultar la venta.')
    ficha.value = datos
    return datos as Consulta
}

async function enviar(nota: Nota) {
    if (ocupado.value || porEnviar.value !== nota.id_nota) return
    ocupado.value = true
    error.value = ''
    porEnviar.value = undefined
    try {
        const respuesta = await fetch('/api/v1/comprobantes/' + nota.id_nota + '/sunat-beta', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ datos_ficticios: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo enviar la nota.')
        await cargarFicha()
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'Revisa el estado de la nota antes de reintentar.'
    } finally {
        ocupado.value = false
    }
}

async function abrir(modo: 'total' | 'parcial' | 'notas' | 'anular') {
    ocupado.value = true
    anulacion.value = modo === 'anular'
    total.value = modo === 'total' || anulacion.value
    porEnviar.value = undefined
    consultaNotas.value = modo === 'notas'
    ficha.value = undefined
    error.value = ''
    motivoSeleccionado.value = ''
    otroMotivo.value = ''
    confirmado.value = false
    ultimaNota.value = undefined
    solicitud.value = undefined
    if (!dialogo.value?.open) dialogo.value?.showModal()
    try {
        const consulta = await cargarFicha()
        cantidades.value = Object.fromEntries(disponibles.value.map(fila =>
            [fila.id, total.value ? new Decimal(fila.disponible).toFixed(3) : '']))
        reponer.value = {}
        if (!consultaNotas.value && !disponibles.value.length) error.value = 'La operación ya no tiene cantidades disponibles.'
        else if (total.value && consulta.notas.length) error.value = 'Ya se registraron devoluciones. Usa Devolución parcial para el saldo restante.'
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo consultar la venta.'
    } finally {
        ocupado.value = false
    }
}

async function registrar() {
    if (ocupado.value || !confirmado.value || !motivo.value) return
    error.value = ''
    if (disponibles.value.some(fila => cantidades.value[fila.id] && !/^\d{1,9}(?:\.\d{1,3})?$/.test(cantidades.value[fila.id]!))) {
        error.value = 'Usa cantidades con un máximo de tres decimales.'
        return
    }
    if (seleccion.value.some(fila => new Decimal(cantidades.value[fila.id]!).gt(fila.disponible))) {
        error.value = 'Una cantidad supera el saldo disponible.'
        return
    }
    if (seleccion.value.some(fila => !fila.factor || new Decimal(cantidades.value[fila.id]!).mul(fila.factor).decimalPlaces() > (fila.fraccionable ? 3 : 0))) {
        error.value = 'Revisa la cantidad. Las unidades indivisibles deben regresar enteras.'
        return
    }
    const cuerpo = JSON.stringify({
        anulacion: anulacion.value,
        total: total.value, motivo: motivo.value, importe_confirmado: importe.value, reembolso_confirmado: true,
        lineas: seleccion.value.map(fila => ({ id: fila.id, cantidad: cantidades.value[fila.id], reponer: !!reponer.value[fila.id] })),
    })
    if (solicitud.value?.cuerpo !== cuerpo) solicitud.value = { id: uuid(), cuerpo }
    ocupado.value = true
    try {
        const respuesta = await fetch(url.value, {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ ...JSON.parse(cuerpo), solicitud_id: solicitud.value.id }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo registrar la devolución.')
        ultimaNota.value = datos.nota
        emit('registrada')
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo confirmar si se registró. Reintenta con los mismos datos.'
    } finally {
        ocupado.value = false
    }
}
</script>

<template>
    <div class="acciones" role="group" aria-label="Devoluciones y notas de crédito">
        <Accion icono="tachar" etiqueta="Anular operación" estilo="peligro" @click="abrir('anular')" />
        <Accion icono="devolver" etiqueta="Devolución total" @click="abrir('total')" />
        <Accion icono="parcial" etiqueta="Devolución parcial" @click="abrir('parcial')" />
        <Accion icono="historial" etiqueta="Ver notas de crédito" @click="abrir('notas')" />
    </div>
    <dialog ref="dialogo" class="m-auto w-[min(95vw,40rem)] rounded-xl bg-white p-5 shadow-xl backdrop:bg-slate-900/50"
        @cancel="ocupado && $event.preventDefault()">
        <h2 class="text-lg font-semibold">{{ consultaNotas ? 'Notas de crédito' : anulacion ? 'Anular operación' : total ? 'Devolución total' : 'Devolución parcial' }} {{ ficha?.original }}</h2>
        <p v-if="ocupado" role="status" class="mt-2">Procesando…</p>
        <p v-if="error" role="alert" class="mt-2 text-red-800">{{ error }}</p>
        <div v-if="ultimaNota" class="mt-3 space-y-2">
            <p role="status">Devolución registrada. Nota de crédito lista para imprimir.</p>
            <ComprobanteAcciones :comprobante="ultimaNota" />
            <Accion icono="historial" texto etiqueta="Ver notas y envío a Beta" @click="abrir('notas')" />
        </div>
        <div v-else-if="ficha && consultaNotas" class="mt-3 space-y-2">
            <p v-if="!ficha.notas.length">Sin notas de crédito.</p>
            <div v-for="nota in ficha.notas" :key="nota.id_nota" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3">
                <p class="font-semibold">{{ nota.serie }}-{{ nota.correlativo }} <span class="ml-1 font-normal">· S/ {{ nota.reembolso }}</span></p>
                <span>{{ motivos[nota.codigo_motivo] }}</span>
                <ComprobanteAcciones :comprobante="nota.id_nota" />
                <p v-if="nota.baja_beta" class="w-full break-words text-sm">
                    {{ estadoBaja(nota.baja_beta.estado) }} · {{ nota.baja_beta.motivo_baja }}
                </p>
                <BajaFiscalAcciones :comprobante="nota.id_nota" :baja="nota.baja_beta" :elegible="nota.puede_baja_beta"
                    @actualizada="abrir('notas')" />
                <p v-if="nota.beta" class="w-full break-words text-sm">Beta · {{ nota.beta.resultado }} {{ nota.beta.codigo }} {{ nota.beta.mensaje }}</p>
                <Accion v-if="nota.beta?.cdr" icono="descargar" texto etiqueta="Descargar CDR"
                    :href="nota.beta.resumen ? '/api/v1/comprobantes/sunat-beta/resumenes/' + nota.beta.resumen + '/cdr' : '/api/v1/comprobantes/' + nota.id_nota + '/sunat-beta/cdr'" />
                <template v-if="ficha.enviable_beta && !nota.envio_por_cola && (!nota.baja_beta || nota.baja_beta.estado === 'rechazado') && !nota.beta?.resumen && !['aceptado', 'observado', 'en_curso', 'incierto'].includes(nota.beta?.resultado ?? '')">
                    <div v-if="porEnviar === nota.id_nota" class="w-full space-y-2 rounded-lg bg-amber-50 p-3">
                        <p>Confirma que todos los datos de esta nota y del comprobante original son ficticios.</p>
                        <Accion icono="enviar" texto etiqueta="Confirmar envío a Beta" :disabled="ocupado" @click="enviar(nota)" />
                        <Accion icono="cancelar" texto etiqueta="Cancelar" @click="porEnviar = undefined" />
                    </div>
                    <Accion v-else icono="enviar" texto etiqueta="Enviar nota a SUNAT Beta" :disabled="ocupado" @click="porEnviar = nota.id_nota" />
                </template>
            </div>
        </div>
        <p v-else-if="ficha && !ficha.aceptado" class="my-2">La boleta o factura necesita una aceptación fiscal confirmada.</p>
        <form v-else-if="ficha && disponibles.length && (!total || !ficha.notas.length)" class="mt-3 space-y-3" @submit.prevent="registrar">
            <p v-if="anulacion" class="rounded-lg bg-amber-50 p-3">Anulación íntegra con nota de crédito (motivo 01). Se conserva el original. Para una devolución de mercadería usa Devolución total o parcial.</p>
            <div v-for="fila in disponibles" :key="fila.id" class="grid items-center gap-2 border-b pb-2 sm:grid-cols-[1fr_7rem_auto]">
                <div>{{ fila.descripcion }} <span class="block text-xs">Disponible {{ fila.disponible }} {{ fila.unidad }}</span></div>
                <input v-model="cantidades[fila.id]" :disabled="total || ocupado" class="access-input"
                    inputmode="decimal" :aria-label="'Cantidad a devolver de ' + fila.descripcion">
                <label class="text-sm"><input v-model="reponer[fila.id]" type="checkbox" :disabled="ocupado"> Reponer al stock</label>
            </div>
            <label class="block">{{ anulacion ? 'Motivo de anulación' : 'Motivo' }}
                <select v-model="motivoSeleccionado" class="access-input mt-1" required :disabled="ocupado">
                    <option value="" disabled>Selecciona un motivo</option>
                    <option v-for="opcion in (anulacion ? motivosAnulacion : motivosDevolucion)" :key="opcion" :value="opcion">{{ opcion }}</option>
                    <option value="otro">Otro motivo</option>
                </select>
            </label>
            <label v-if="motivoSeleccionado === 'otro'" class="block">Describe el motivo
                <input v-model.trim="otroMotivo" maxlength="255" class="access-input mt-1" required :disabled="ocupado">
            </label>
            <label class="block"><input v-model="confirmado" type="checkbox" :disabled="ocupado"> Confirmo que devolví S/ {{ importe }} en efectivo</label>
            <Accion icono="verificar" :etiqueta="anulacion ? 'Confirmar anulación' : 'Registrar devolución'" tipo="submit" estilo="primario" texto
                :disabled="ocupado || !confirmado || !motivo || !Number(importe)" />
        </form>
        <Accion class="mt-4" icono="cancelar" etiqueta="Cerrar" :disabled="ocupado" @click="dialogo?.close()" />
    </dialog>
</template>
