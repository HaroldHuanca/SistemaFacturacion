<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Swal from 'sweetalert2'
import Accion from './Accion.vue'
import { confirmar } from './feedback'

type Resumen = {
    id: number; correlativo: number; fecha_referencia: string; fecha_generacion: string
    documentos: number; estado: string; ticket: string | null; codigo: string | null; mensaje: string | null; cdr: number
}
type Pagina = { habilitado: boolean; pendientes: number; data: Resumen[]; current_page: number; last_page: number }
const estados: Record<string, string> = {
    generado: 'Generado', en_proceso: 'En proceso', aceptado: 'Aceptado', observado: 'Aceptado con observaciones',
    rechazado: 'Rechazado', incierto: 'Envío por confirmar',
}
const produccion = document.getElementById('resumenes-diarios')?.dataset.produccion === '1'
const url = produccion ? '/api/v1/comprobantes/sunat-produccion/resumenes' : '/api/v1/comprobantes/sunat-beta/resumenes'
const confirmacion = produccion ? { confirmar_produccion: true } : { operacion_ficticia: true }
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const hoy = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Lima' }).format(new Date())
const solicitada = new URLSearchParams(window.location.search).get('fecha')
const fecha = ref(solicitada && /^\d{4}-\d{2}-\d{2}$/.test(solicitada) && solicitada <= hoy ? solicitada : hoy)
const fechaConsultada = ref(fecha.value)
const pagina = ref<Pagina>()
const ocupado = ref(false)
const error = ref('')

async function api<T>(ruta: string, datos?: object): Promise<T> {
    const respuesta = await fetch(url + ruta, {
        method: datos === undefined ? 'GET' : 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: datos === undefined ? undefined : JSON.stringify(datos),
    })
    if (respuesta.redirected) throw new Error('Tu sesión ha terminado.')
    const json = await respuesta.json()
    if (!respuesta.ok) throw new Error(json.message ?? 'No se pudo procesar el resumen.')
    return json
}

async function ejecutar(accion: () => Promise<void>) {
    ocupado.value = true
    error.value = ''
    try {
        await accion()
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo completar la acción.'
    } finally {
        ocupado.value = false
    }
}

async function cargar(numero = 1) {
    pagina.value = await api<Pagina>('?' + new URLSearchParams({ fecha: fechaConsultada.value, page: String(numero) }))
}

async function generar() {
    const aprobado = produccion
        ? await confirmar('Firmar resumen de producción', 'Se agruparán las boletas reales pendientes del ' + fechaConsultada.value + '. Revisa el XML antes de enviarlo.', 'Firmar resumen')
        : await confirmar('Generar resumen Beta', 'Confirma que el emisor, los receptores y los comprobantes de esta fecha son ficticios.', 'Generar XML')
    if (!aprobado) return
    await ejecutar(async () => {
        await api('', { fecha: fechaConsultada.value, ...confirmacion })
        await cargar()
    })
}

async function procesar(resumen: Resumen, accion: 'envio' | 'consulta') {
    const envio = accion === 'envio'
    if (envio && produccion && !await confirmar('Enviar a SUNAT Producción', 'Se transmitirán ' + resumen.documentos + ' boletas reales del ' + resumen.fecha_referencia + '. Confirma que revisaste el XML y que no las enviaste desde otro sistema.', 'Enviar a SUNAT')) return
    if (envio && !produccion && !await confirmar('Enviar resumen a SUNAT Beta', 'Confirma que todos los datos del resumen son ficticios.', 'Enviar a Beta')) return
    await ejecutar(async () => {
        const resultado = await api<{ estado: string; mensaje?: string }>(
            '/' + resumen.id + '/' + accion, envio ? confirmacion : {},
        )
        await cargar(pagina.value?.current_page)
        await Swal.fire({
            title: estados[resultado.estado], text: resultado.mensaje,
            icon: ['rechazado', 'incierto'].includes(resultado.estado) ? 'warning' : resultado.estado === 'aceptado' ? 'success' : 'info',
        })
    })
}

onMounted(() => ejecutar(cargar))
</script>

<template>
    <main class="pb-12">
        <h1 class="text-2xl font-semibold">Resúmenes diarios · {{ produccion ? 'SUNAT Producción' : 'Beta' }}</h1>
        <p v-if="pagina?.habilitado === false" class="mt-4">{{ produccion ? 'Activa B001 en Configuración fiscal antes de enviar.' : 'Disponible en la base configurada para SUNAT Beta.' }}</p>
        <template v-else>
            <form class="my-4 flex flex-wrap items-end gap-3"
                @submit.prevent="fechaConsultada = fecha; ejecutar(() => cargar())">
                <label>Fecha de emisión de los comprobantes
                    <input v-model="fecha" type="date" :max="hoy" required class="access-input mt-1">
                </label>
                <Accion icono="buscar" etiqueta="Consultar fecha" tipo="submit" texto :disabled="ocupado" />
                <Accion icono="guardar" :etiqueta="produccion ? 'Firmar resumen' : 'Generar resumen Beta'" texto estilo="primario"
                    :disabled="ocupado || !pagina?.pendientes || fecha !== fechaConsultada" @click="generar" />
            </form>
            <p v-if="pagina?.habilitado" role="status">{{ pagina.pendientes }} comprobantes pendientes para {{ fechaConsultada }}.</p>
        </template>
        <p v-if="error" class="mt-3 text-red-800" role="alert">{{ error }}</p>
        <div v-if="pagina?.data?.length" class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="caja-tabla-movil w-full text-left text-sm">
                <thead class="bg-slate-100"><tr>
                    <th v-for="titulo in ['Resumen', 'Comprobantes', 'Estado', 'Acciones']" :key="titulo" class="p-3" scope="col">{{ titulo }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="resumen in pagina.data" :key="resumen.id" class="border-t border-slate-200">
                        <td data-etiqueta="Resumen" class="p-3">
                            <strong>RC-{{ resumen.fecha_referencia.replaceAll('-', '') }}-{{ resumen.correlativo }}</strong>
                            <div class="text-xs text-slate-600">Generado el {{ resumen.fecha_generacion }}</div>
                        </td>
                        <td data-etiqueta="Comprobantes" class="p-3">{{ resumen.documentos }}</td>
                        <td data-etiqueta="Estado" class="max-w-md p-3 wrap-anywhere">
                            <strong>{{ estados[resumen.estado] }}</strong>
                            <div v-if="resumen.ticket" class="text-xs">Ticket {{ resumen.ticket }}</div>
                            <div v-if="resumen.mensaje">{{ resumen.codigo ? resumen.codigo + ' · ' : '' }}{{ resumen.mensaje }}</div>
                        </td>
                        <td data-etiqueta="Acciones" class="p-3">
                            <div class="flex flex-wrap gap-2">
                                <Accion v-if="resumen.estado === 'generado'" icono="enviar" :etiqueta="produccion ? 'Enviar a SUNAT Producción' : 'Enviar a SUNAT Beta'" texto
                                    :disabled="ocupado" @click="procesar(resumen, 'envio')" />
                                <Accion v-if="resumen.estado === 'en_proceso'" icono="actualizar" etiqueta="Consultar ticket" texto
                                    :disabled="ocupado" @click="procesar(resumen, 'consulta')" />
                                <Accion icono="descargar" etiqueta="Descargar XML" texto :href="url + '/' + resumen.id + '/xml'" />
                                <Accion icono="descargar" etiqueta="Descargar ZIP" texto :href="url + '/' + resumen.id + '/zip'" />
                                <Accion v-if="Number(resumen.cdr)" icono="descargar" etiqueta="Descargar CDR" texto :href="url + '/' + resumen.id + '/cdr'" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="pagina && pagina.last_page > 1" class="mt-4 flex items-center gap-3" aria-label="Páginas de resúmenes">
            <Accion icono="anterior" etiqueta="Anterior" :disabled="ocupado || pagina.current_page <= 1" @click="ejecutar(() => cargar(pagina!.current_page - 1))" />
            Página {{ pagina.current_page }} de {{ pagina.last_page }}
            <Accion icono="siguiente" etiqueta="Siguiente" :disabled="ocupado || pagina.current_page >= pagina.last_page" @click="ejecutar(() => cargar(pagina!.current_page + 1))" />
        </nav>
    </main>
</template>
