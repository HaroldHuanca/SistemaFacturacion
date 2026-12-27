<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Accion from './Accion.vue'
import ComprobanteAcciones from './ComprobanteAcciones.vue'

type Nota = {
    id: number; serie: string; correlativo: number; fecha_hora: string; codigo_motivo: string; motivo: string
    original: number; tipo: number; serie_original: string; numero_original: number; reembolso: string
    resultado: string | null; cdr: number; resumen?: number
}
type Pagina = { data: Nota[]; current_page: number; last_page: number; total: number; beta: boolean }
const motivos: Record<string, string> = { '01': 'Anulación', '06': 'Devolución total', '07': 'Devolución parcial' }
const pagina = ref<Pagina>()
const folio = ref('')
const error = ref('')
const ocupado = ref(false)
let filtro = ''

async function cargar(numero = 1) {
    if (ocupado.value) return
    ocupado.value = true
    error.value = ''
    try {
        const query = new URLSearchParams({ folio: filtro, page: String(numero) })
        const respuesta = await fetch('/api/v1/ventas/notas?' + query, { headers: { Accept: 'application/json' } })
        if (!respuesta.ok || respuesta.redirected) throw new Error()
        pagina.value = await respuesta.json()
    } catch {
        pagina.value = undefined
        error.value = 'No se pudieron consultar las notas. Verifica tu sesión y vuelve a intentarlo.'
    } finally {
        ocupado.value = false
    }
}
onMounted(() => cargar())
</script>

<template>
    <main class="pb-12">
        <h1 class="text-2xl font-semibold">Notas de crédito</h1>
        <form class="my-4 flex flex-wrap items-end gap-3" @submit.prevent="filtro = folio; cargar()">
            <label>Serie o folio de la nota, boleta o factura
                <input v-model.trim="folio" class="access-input mt-1 uppercase" placeholder="BC01, BC01-1 o B001-2"
                    pattern="[A-Za-z0-9]{4}(-[0-9]{1,8})?" title="Escribe la serie o el folio completo, por ejemplo B001-2">
            </label>
            <Accion icono="buscar" etiqueta="Buscar" tipo="submit" texto estilo="primario" :disabled="ocupado" />
            <Accion icono="historial" etiqueta="Ver todas" texto :disabled="ocupado" @click="folio = filtro = ''; cargar()" />
        </form>
        <p v-if="error" role="alert" class="text-red-800">{{ error }}</p>
        <p v-else role="status">{{ ocupado ? 'Consultando…' : pagina?.total ? 'Notas encontradas · ' + pagina.total : 'No hay notas para mostrar.' }}</p>
        <div v-if="pagina?.data.length" class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="caja-tabla-movil w-full text-left text-sm" role="table">
                <thead class="bg-slate-100"><tr>
                    <th v-for="titulo in ['Nota', 'Comprobante original', 'Motivo', 'Reembolso', 'SUNAT Beta', 'Archivos']" :key="titulo" scope="col" class="p-3">{{ titulo }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="n in pagina.data" :key="n.id" class="border-t border-slate-200">
                        <td data-etiqueta="Nota" class="p-3">
                            <a class="font-semibold text-teal-800 underline" :href="'/api/v1/comprobantes/' + n.id + '/pdf-a4'" target="_blank" rel="noopener">{{ n.serie }}-{{ n.correlativo }}</a>
                            <div class="text-xs text-slate-600">{{ n.fecha_hora.slice(0,19) }}</div>
                        </td>
                        <td data-etiqueta="Comprobante original" class="p-3">
                            <a class="text-teal-800 underline" :href="'/api/v1/comprobantes/' + n.original + '/pdf-a4'" target="_blank" rel="noopener">{{ Number(n.tipo) === 3 ? 'Boleta' : 'Factura' }} {{ n.serie_original }}-{{ n.numero_original }}</a>
                        </td>
                        <td data-etiqueta="Motivo" class="max-w-xs p-3 wrap-anywhere"><strong>{{ n.codigo_motivo }} · {{ motivos[n.codigo_motivo] }}</strong><div>{{ n.motivo }}</div></td>
                        <td data-etiqueta="Reembolso" class="whitespace-nowrap p-3">S/ {{ n.reembolso }}</td>
                        <td data-etiqueta="SUNAT Beta" class="p-3">
                            {{ n.resultado ?? (pagina.beta ? 'Sin envío' : '—') }}
                            <Accion v-if="pagina.beta && Number(n.cdr)" icono="descargar" etiqueta="Descargar CDR" :href="n.resumen ? '/api/v1/comprobantes/sunat-beta/resumenes/' + n.resumen + '/cdr' : '/api/v1/comprobantes/' + n.id + '/sunat-beta/cdr'" />
                        </td>
                        <td data-etiqueta="Archivos" class="p-3"><ComprobanteAcciones :comprobante="n.id" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="pagina && pagina.last_page > 1" class="mt-4 flex items-center gap-3" aria-label="Páginas de notas">
            <Accion icono="anterior" etiqueta="Anterior" :disabled="ocupado || pagina.current_page <= 1" @click="cargar(pagina.current_page - 1)" />
            Página {{ pagina.current_page }} de {{ pagina.last_page }}
            <Accion icono="siguiente" etiqueta="Siguiente" :disabled="ocupado || pagina.current_page >= pagina.last_page" @click="cargar(pagina.current_page + 1)" />
        </nav>
    </main>
</template>
