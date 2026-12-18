<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { confirmar } from './feedback'

type Venta = { id: number; id_cierre: number | null; fecha_hora: string; cliente: string | null; estado: string; estado_fiscal: string; lineas: number; directa_vigente: number; total: string; cobrado: string; comprobante: number | null }
const columnas = ['Venta', 'Fecha', 'Cliente', 'Líneas', 'Total', 'Cobrado', 'Estado', 'Estado fiscal']
const puedeCerrar = document.querySelector<HTMLMetaElement>('meta[name="puede-cerrar-caja"]')?.content === '1'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const resultadoCierre = ref('')
const fecha = ref('')
const filtro = ref('')
const historial = ref<{ data: Venta[]; current_page: number; last_page: number }>()
const ocupado = ref(false)
const error = ref('')

async function cargar(pagina = 1) {
    ocupado.value = true
    error.value = ''
    try {
        const query = new URLSearchParams({ fecha: filtro.value, page: String(pagina) })
        const respuesta = await fetch('/api/v1/ventas?' + query, { headers: { Accept: 'application/json' } })
        if (respuesta.status === 401) window.location.assign('/acceso')
        if (!respuesta.ok) throw new Error('No se pudo consultar el historial de ventas.')
        historial.value = await respuesta.json()
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo consultar el historial.'
    } finally {
        ocupado.value = false
    }
}

async function cobrar(venta: Venta) {
    if (!await confirmar('Pago recibido', 'Confirma la recepción de S/ ' + venta.total + ' en efectivo.', 'Pago recibido')) return
    ocupado.value = true
    error.value = ''
    try {
        const respuesta = await fetch('/api/v1/ventas/' + venta.id + '/cobro', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ efectivo_confirmado: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo confirmar el cobro.')
        resultadoCierre.value = 'Cobro registrado para la venta #' + venta.id + '.'
        await cargar(historial.value?.current_page)
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo confirmar el cobro.'
    } finally {
        ocupado.value = false
    }
}

async function cerrar() {
    const dia = fecha.value
    if (!await confirmar('Cerrar caja', 'Procesar las operaciones elegibles hasta ' + (dia || 'hoy') + '.', 'Cerrar caja')) return
    ocupado.value = true
    error.value = ''
    resultadoCierre.value = ''
    try {
        const respuesta = await fetch('/api/v1/ventas/cierre', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ fecha: dia || null, confirmado: true }),
        })
        const datos = await respuesta.json()
        if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo cerrar la caja.')
        resultadoCierre.value = (datos.repetido ? 'Cierre existente' : 'Cierre registrado') + ' · '
            + datos.creados + ' lote(s) · S/ ' + datos.arrastre + ' para el siguiente cierre.'
        filtro.value = dia
        await cargar()
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo cerrar la caja.'
    } finally {
        ocupado.value = false
    }
}
onMounted(() => cargar())
</script>

<template>
    <main class="mx-auto max-w-6xl px-5 py-10">
        <h1 class="text-2xl font-semibold">Historial de ventas</h1>
        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="filtro = fecha; cargar()">
            <label>Fecha de venta (opcional)<input v-model="fecha" type="date" class="access-input mt-1"></label>
            <button class="access-button" :disabled="ocupado">Consultar</button>
            <button v-if="puedeCerrar" type="button" class="access-button" :disabled="ocupado" @click="cerrar">Cerrar caja</button>
        </form>
        <p v-if="resultadoCierre" role="status" class="mt-3 text-teal-800">{{ resultadoCierre }}</p>
        <p v-if="error" role="alert" class="mt-3 text-red-800">{{ error }}</p>
        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left">
                <thead class="bg-slate-100">
                    <tr>
                        <th v-for="label in columnas" :key="label" scope="col" class="p-3">{{ label }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="venta in historial?.data" :key="venta.id">
                        <td class="p-3 font-medium">#{{ venta.id }} <span v-if="venta.id_cierre" class="text-xs text-slate-600">Cierre interno</span></td><td class="whitespace-nowrap p-3">{{ venta.fecha_hora.slice(0, 19) }}</td>
                        <td class="p-3">{{ venta.cliente ?? 'Sin cliente identificado' }}</td><td class="p-3">{{ venta.lineas }}</td>
                        <td class="whitespace-nowrap p-3">S/ {{ venta.total }}</td><td class="whitespace-nowrap p-3">S/ {{ venta.cobrado }}
                            <button v-if="Number(venta.directa_vigente) && Number(venta.cobrado) === 0" type="button"
                                class="block underline" :disabled="ocupado" @click="cobrar(venta)">Pago recibido</button>
                        </td>
                        <td class="p-3">{{ venta.estado }}</td>
                        <td class="p-3">
                            <template v-if="venta.comprobante">
                                <span class="block">Vista previa local</span>
                                <a :href="'/api/v1/comprobantes/' + venta.comprobante + '/pdf-a4'" target="_blank" rel="noopener" class="mr-2 underline">PDF A4</a>
                                <a :href="'/api/v1/comprobantes/' + venta.comprobante + '/pdf-58'" target="_blank" rel="noopener" class="mr-2 underline">PDF 58 mm</a>
                                <a :href="'/api/v1/comprobantes/' + venta.comprobante + '/xml'" class="underline">XML</a>
                            </template>
                            <template v-else>{{ venta.estado_fiscal }}</template>
                        </td>
                    </tr>
                    <tr v-if="!historial?.data.length"><td colspan="8" class="p-4">{{ ocupado ? 'Consultando…' : 'No hay ventas para mostrar.' }}</td></tr>
                </tbody>
            </table>
        </div>
        <nav v-if="historial && historial.last_page > 1" class="mt-4 flex items-center gap-3" aria-label="Páginas del historial">
            <button class="access-button" type="button" :disabled="ocupado || historial.current_page <= 1" @click="cargar(historial.current_page - 1)">Anterior</button>
            <span>Página {{ historial.current_page }} de {{ historial.last_page }}</span>
            <button class="access-button" type="button" :disabled="ocupado || historial.current_page >= historial.last_page" @click="cargar(historial.current_page + 1)">Siguiente</button>
        </nav>
    </main>
</template>
