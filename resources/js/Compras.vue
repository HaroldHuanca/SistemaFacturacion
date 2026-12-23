<script setup lang="ts">
import Accion from './Accion.vue'
import { computed, nextTick, onMounted, ref } from 'vue'
import Decimal from 'decimal.js'
import LectorUsb from './LectorUsb.vue'
import BusquedaSugerida from './BusquedaSugerida.vue'
import { presentacionPorBarras, sugerirPresentaciones, textoPresentacion, type PresentacionSugerida } from './sugerencias'
import { avisoSonoro, confirmar } from './feedback'

type Option = { id: number; nombre: string; documento?: string }
type Catalogs = { almacenes: Option[]; proveedores: Option[]; sustentos: Option[]; documentos: Option[] }
type Page<T> = { data: T[]; current_page: number; last_page: number }
type Product = { id: number; descripcion: string; activo: boolean; afectacion?: number; precio_compra?: string | null }
type Presentation = { id: number; nombre: string; activo: boolean; codigo_barras: string | null; factor_conversion: string }
type Row = { id_presentacion: number; cantidad: string; precio_compra?: string; descuento?: string; producto: string; presentacion: string; importe?: string; afectacion?: number }
type Purchase = { id?: number; id_proveedor: number | null; id_almacen: number; sustento: number; numero_documento: string | null; observaciones: string | null; estado: number; total?: string; detalles: Row[]; bonificaciones: Row[]; costos_pendientes?: number[] }
type Entry = { id: number; proveedor: string | null; fecha_hora: string; estado: number; total: string }

const historial = window.location.pathname === '/compras/historial'
const path = '/api/v1/compras'
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const catalogs = ref<Catalogs>({ almacenes: [], proveedores: [], sustentos: [], documentos: [] })
const purchases = ref<Page<Entry>>()
const form = ref<Purchase>()
const bonificacionPorPresentacion = ref<Record<number, string>>({})
const buscador = ref<{ focus: () => void }>()
const detalleCompra = ref<HTMLElement>()
const modoBonificacion = ref(false)
const newSupplier = ref(false)
const supplier = ref({ nombre: '', tipo_documento: 0, documento: '' })
const dirty = ref(false)
const busy = ref(false)
const error = ref('')
const status = ref('')

async function api<T>(url: string, verb = 'GET', data?: object): Promise<T> {
    const response = await fetch(url, {
        method: verb,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        signal: AbortSignal.timeout(15000),
        body: data ? JSON.stringify(data) : undefined,
    })
    if (response.status === 401) window.location.assign('/acceso')
    if (response.status === 419) throw new Error('Recarga la página para renovar la sesión.')
    const result = await response.json()
    if (!response.ok) throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || result.message || 'No se pudo completar la operación.')
    return result as T
}

async function run(action: () => Promise<void>) {
    busy.value = true
    error.value = ''
    status.value = ''
    try {
        await action()
    } catch (failure) {
        avisoSonoro('error')
        error.value = failure instanceof Error ? failure.message : 'No se pudo completar la operación.'
    } finally {
        busy.value = false
    }
}

function newPurchase() {
    if (dirty.value && !window.confirm('¿Descartar los cambios del borrador actual?')) return
    form.value = {
        id_almacen: catalogs.value.almacenes[0]?.id ?? 0, id_proveedor: catalogs.value.proveedores.find(item => item.nombre.toLowerCase() === 'proveedorhabitual')?.id ?? null, sustento: 5,
        numero_documento: '', observaciones: '', estado: 1, detalles: [], bonificaciones: [],
    }
    bonificacionPorPresentacion.value = {}
    dirty.value = false
    newSupplier.value = false
    modoBonificacion.value = false
}

async function load(page = 1) {
    purchases.value = await api<Page<Entry>>(path + '?page=' + page)
}

function selectPurchase(id: number) {
    if (dirty.value && !window.confirm('¿Descartar los cambios del borrador actual?')) return
    return run(() => open(id))
}

async function open(id: number) {
    form.value = await api<Purchase>(path + '/' + id)
    bonificacionPorPresentacion.value = {}
    for (const bono of form.value.bonificaciones) {
        const id = bono.id_presentacion
        bonificacionPorPresentacion.value[id] = numero(bonificacionPorPresentacion.value[id]).plus(bono.cantidad).toString()
    }
    dirty.value = false
    newSupplier.value = false
    modoBonificacion.value = false
}

async function choose(item: PresentacionSugerida) {
    if (busy.value || form.value?.estado !== 1) return
    let agregada = false
    await run(async () => {
        const producto = await api<Product & { presentaciones: Presentation[] }>('/api/v1/productos/' + item.id_producto)
        const presentacion = producto.presentaciones.find(row => row.id === item.id && row.activo)
        if (!producto.activo || !presentacion) throw new Error('La presentación ya no está activa.')
        addLine(producto, presentacion, modoBonificacion.value)
        agregada = true
    })
    await nextTick()
    const [primeraCantidad] = agregada ? camposCompra('cantidad') : []
    if (primeraCantidad) enfocarCampo(primeraCantidad)
    else buscador.value?.focus()
}

async function buscarPorLector(codigo: string) {
    if (busy.value || form.value?.estado !== 1) throw new Error('Espera a que el borrador de compra esté disponible.')
    const [item] = await presentacionPorBarras(codigo, AbortSignal.timeout(15000))
    if (!item) {
        error.value = 'No se encontró un producto activo para ' + codigo + '.'
        avisoSonoro('error')
        return
    }
    await choose(item)
}

function addLine(producto: Product, presentation: Presentation, bonus: boolean) {
    if (!form.value) return
    const row = { id_presentacion: presentation.id, cantidad: '1', producto: producto.descripcion, presentacion: presentation.nombre, afectacion: producto.afectacion }
    const previo = producto.precio_compra
    if (bonus) {
        const existente = form.value.bonificaciones.find(item => item.id_presentacion === presentation.id)
        if (!existente) form.value.bonificaciones.push(row)
        bonificacionPorPresentacion.value[presentation.id] = numero(bonificacionPorPresentacion.value[presentation.id]).plus(1).toString()
    } else {
        const existente = form.value.detalles.find(item => item.id_presentacion === presentation.id)
        if (existente) existente.cantidad = numero(existente.cantidad).plus(1).toString()
        else form.value.detalles.push({
            ...row, precio_compra: previo != null && new Decimal(previo).gt(0)
                ? new Decimal(previo).mul(presentation.factor_conversion).toFixed(4)
                : '', descuento: '0.00',
        })
    }
    modoBonificacion.value = false
    dirty.value = true
}

function numero(valor: string | undefined) {
    return new Decimal(valor && /^\d+(?:\.\d+)?$/.test(valor) ? valor : 0)
}

function impuesto(row: Row) {
    return row.afectacion === 1 ? '1.18' : '1'
}

function totalLinea(row: Row) {
    return Decimal.max(0, numero(row.cantidad).mul(numero(row.precio_compra)).toDecimalPlaces(2).minus(numero(row.descuento)))
}

function editarImporte(row: Row, evento: Event, desdeSubtotal: boolean) {
    const input = evento.target as HTMLInputElement
    if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(input.value) || numero(row.cantidad).lte(0)) {
        error.value = 'Ingresa un importe válido y una cantidad positiva para recalcular el costo.'
        avisoSonoro('error')
        input.value = (desdeSubtotal ? totalLinea(row).div(impuesto(row)) : totalLinea(row)).toFixed(2)
        return
    }
    const total = numero(input.value).mul(desdeSubtotal ? impuesto(row) : '1').toDecimalPlaces(2)
    row.precio_compra = total.plus(numero(row.descuento)).div(numero(row.cantidad)).toFixed(4)
    const efectivo = totalLinea(row)
    input.value = (desdeSubtotal ? efectivo.div(impuesto(row)) : efectivo).toFixed(2)
    if (!efectivo.eq(total)) error.value = 'El importe se ajustó al redondear el costo unitario a cuatro decimales.'
    dirty.value = true
}

function camposCompra(columna: string) {
    return Array.from(detalleCompra.value?.querySelectorAll<HTMLInputElement>(`input[data-columna-compra="${columna}"]:enabled`) ?? [])
}

function enfocarCampo(campo: HTMLInputElement) {
    campo.focus()
    campo.select()
}

function avanzarEnColumna(evento: KeyboardEvent) {
    const actual = evento.target
    if (evento.isComposing || !(actual instanceof HTMLInputElement) || !actual.dataset.columnaCompra) return

    const columna = actual.dataset.columnaCompra
    const campos = camposCompra(columna)
    const indice = campos.indexOf(actual)
    if (indice < 0) return

    evento.preventDefault()
    const siguiente = campos[indice + 1]
    if (!siguiente && columna !== 'cantidad') actual.blur()
    enfocarCampo(siguiente ?? actual)
}

const totalBorrador = computed(() => (form.value?.detalles ?? []).reduce((sum, row) => sum.plus(totalLinea(row)), new Decimal(0)).toFixed(2))

const soloBonificaciones = computed(() => form.value?.bonificaciones.filter(bono =>
    !form.value?.detalles.some(item => item.id_presentacion === bono.id_presentacion)
    && form.value?.bonificaciones.find(item => item.id_presentacion === bono.id_presentacion) === bono
) ?? [])

function quitarDetalle(indice: number) {
    const fila = form.value?.detalles[indice]
    if (!fila || !form.value) return
    form.value.detalles.splice(indice, 1)
    if (!form.value.detalles.some(item => item.id_presentacion === fila.id_presentacion)) {
        const cantidad = bonificacionPorPresentacion.value[fila.id_presentacion]
        if (cantidad && !form.value.bonificaciones.some(item => item.id_presentacion === fila.id_presentacion)) {
            form.value.bonificaciones.push({ ...fila, cantidad })
        }
    }
    dirty.value = true
}

function quitarBonificacion(id: number) {
    if (!form.value) return
    form.value.bonificaciones = form.value.bonificaciones.filter(item => item.id_presentacion !== id)
    delete bonificacionPorPresentacion.value[id]
    dirty.value = true
}

function save() {
    if (!form.value) return
    const draft = form.value
    return run(async () => {
        const { id, id_almacen, id_proveedor, sustento, numero_documento, observaciones, detalles } = draft
        const bonificaciones = Object.entries(bonificacionPorPresentacion.value)
            .filter(([, cantidad]) => cantidad.trim() !== '' && !/^0+(?:\.0+)?$/.test(cantidad))
            .map(([id, cantidad]) => ({ id_presentacion: Number(id), cantidad }))
        const response = await api<{ id: number }>(id ? path + '/' + id : path, id ? 'PUT' : 'POST', {
            id_almacen, id_proveedor, sustento, numero_documento, observaciones,
            detalles: detalles.map(({ id_presentacion, cantidad, precio_compra, descuento }) => ({ id_presentacion, cantidad, precio_compra, descuento })),
            bonificaciones,
        })
        draft.id = response.id
        dirty.value = false
        await open(response.id)
        await load()
        status.value = 'Borrador guardado.'
    })
}

async function receive() {
    const id = form.value?.id
    if (!id || dirty.value || !form.value) return
    if (!await confirmar('Cerrar compra', 'Confirma que recibiste todas las cantidades de esta compra.', 'Cerrar compra')) return
    return run(async () => {
        await api(path + '/' + id + '/recepcion', 'POST', { recepcion_confirmada: true })
        await open(id)
        await load()
        status.value = 'Compra recibida. Se actualizaron las existencias.'
        avisoSonoro('success')
    })
}

function createSupplier() {
    return run(async () => {
        const response = await api<{ id: number }>(path + '/proveedores', 'POST', supplier.value)
        catalogs.value = await api<Catalogs>(path + '/catalogos')
        if (form.value) form.value.id_proveedor = response.id
        supplier.value = { nombre: '', tipo_documento: 0, documento: '' }
        newSupplier.value = false
        dirty.value = true
        avisoSonoro('success')
    })
}

onMounted(() => run(async () => {
    catalogs.value = await api<Catalogs>(path + '/catalogos')
    if (historial) await load()
    else newPurchase()
}))
</script>

<template>
    <main class="mx-auto pb-12">
        <header class="caja-cabecera">
            <h1 class="text-3xl font-semibold">{{ historial ? "Historial de compras" : "Compras" }}</h1>
            <div class="acciones">
                <Accion icono="compra" etiqueta="Proveedores" href="/proveedores" />
                <Accion v-if="historial" icono="agregar" etiqueta="Nueva compra" texto estilo="primario" href="/compras" />
                <Accion v-else icono="agregar" etiqueta="Nueva compra" texto estilo="primario" :disabled="busy" @click="newPurchase" />
            </div>
        </header>
        <p v-if="error" role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="status" role="status" class="mt-4 rounded-lg bg-green-50 p-3 text-green-900">{{ status }}</p>

        <section v-if="form" class="caja-panel mt-5 space-y-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ form.id ? 'Compra #' + form.id : 'Nueva compra' }}</h2>
                <p v-if="form.total != null">{{ form.estado === 2 ? 'Recibida' : 'Borrador' }} · S/ {{ form.total }}</p>
            </div>
            <p v-if="form.costos_pendientes?.length" role="status" class="rounded-lg bg-amber-50 p-3 text-amber-900">
                Último costo pendiente de revisión en {{ form.costos_pendientes.length }} producto(s).
            </p>
            <fieldset :disabled="busy || form.estado !== 1" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" @input="dirty = true">
                <label>Almacén<select v-model="form.id_almacen" class="access-input mt-1">
                    <option v-for="item in catalogs.almacenes" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                </select></label>
                <label>Proveedor<select v-model="form.id_proveedor" class="access-input mt-1">
                    <option :value="null">Sin proveedor indicado</option>
                    <option v-for="item in catalogs.proveedores" :key="item.id" :value="item.id">{{ item.nombre }}{{ item.documento ? ' · ' + item.documento : '' }}</option>
                </select></label>
                <label>Sustento<select v-model="form.sustento" class="access-input mt-1">
                    <option v-for="item in catalogs.sustentos" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                </select></label>
                <label>Número de documento<input v-model="form.numero_documento" class="access-input mt-1" maxlength="40"></label>
                <label class="sm:col-span-2 xl:col-span-4">Observaciones<textarea v-model="form.observaciones" class="access-input mt-1" maxlength="500" rows="2"></textarea></label>
            </fieldset>

            <Accion icono="nuevoUsuario" :etiqueta="newSupplier ? 'Cerrar formulario de proveedor' : 'Registrar proveedor'" texto v-if="form.estado === 1" :disabled="busy" @click="newSupplier = !newSupplier" />
            <form v-if="newSupplier && form.estado === 1" class="grid gap-3 rounded-lg border border-slate-200 p-4 sm:grid-cols-2" @submit.prevent="createSupplier">
                <label>Nombre<input v-model="supplier.nombre" maxlength="255" class="access-input mt-1" required></label>
                <label>Tipo de documento<select v-model="supplier.tipo_documento" class="access-input mt-1" @change="supplier.documento = ''">
                    <option v-for="item in catalogs.documentos" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                </select></label>
                <label v-if="supplier.tipo_documento !== 0">Documento<input v-model="supplier.documento" maxlength="20" class="access-input mt-1" required></label>
                <Accion icono="guardar" etiqueta="Guardar proveedor" tipo="submit" texto estilo="primario" :disabled="busy" class="self-end justify-self-start" />
            </form>

            <div v-if="form.estado === 1" class="grid items-end gap-3 border-t border-slate-200 pt-4 lg:grid-cols-[minmax(12rem,2fr)_auto_minmax(9rem,1fr)]">
                <BusquedaSugerida ref="buscador" etiqueta="Buscar producto por descripción o código" :buscar="sugerirPresentaciones" :texto="textoPresentacion" :disabled="busy"
                    @seleccionar="choose" @sin-resultados="error = 'Producto no encontrado.'; avisoSonoro('error')" @error="error = $event" />
                <Accion icono="regalo" :etiqueta="modoBonificacion ? 'Añadiendo solo bonificaciones' : 'Buscar producto solo para bonificar'"
                    texto :aria-pressed="modoBonificacion" @click="modoBonificacion = !modoBonificacion" />
                <LectorUsb class="max-w-xs" modulo="COMPRAS" :procesar="buscarPorLector" @error="error = $event" />
            </div>

            <form class="space-y-4" @submit.prevent="save">
                <section ref="detalleCompra" class="space-y-3" @keydown.enter="avanzarEnColumna">
                    <h3 class="font-semibold">Detalle de compra</h3>
                    <p v-if="!form.detalles.length && !soloBonificaciones.length" class="text-sm text-slate-600">Sin líneas.</p>
                    <fieldset v-for="(row, index) in form.detalles" :key="index" :disabled="busy || form.estado !== 1" class="grid gap-3 rounded-lg border border-slate-200 p-4 sm:grid-cols-3 xl:grid-cols-4" @input="dirty = true">
                        <legend class="px-1 font-medium">{{ row.producto }} · {{ row.presentacion }}</legend>
                        <label>Cantidad comprada<input v-model="row.cantidad" class="access-input mt-1" inputmode="decimal" data-columna-compra="cantidad" required></label>
                        <label v-if="form.detalles.findIndex(item => item.id_presentacion === row.id_presentacion) === index">
                            Cantidad bonificada<input v-model="bonificacionPorPresentacion[row.id_presentacion]" class="access-input mt-1" inputmode="decimal" placeholder="0">
                        </label>
                        <label>Costo por presentación (S/)<input v-model="row.precio_compra" class="access-input mt-1" inputmode="decimal" required></label>
                        <label>Descuento de la línea (S/)<input v-model="row.descuento" class="access-input mt-1" inputmode="decimal"></label>
                        <label>Subtotal sin IGV (S/)<input :value="totalLinea(row).div(impuesto(row)).toFixed(2)" class="access-input mt-1" inputmode="decimal"
                            data-columna-compra="subtotal" @change="editarImporte(row, $event, true)"></label>
                        <label>Total de línea (S/)<input :value="totalLinea(row).toFixed(2)" class="access-input mt-1" inputmode="decimal"
                            data-columna-compra="total" @change="editarImporte(row, $event, false)"></label>
                        <span class="self-end text-sm text-slate-600">{{ row.afectacion === 1 ? 'Gravado · IGV 18%' : 'Sin IGV en el cálculo' }}</span>
                        <Accion icono="tachar" etiqueta="Quitar línea" estilo="peligro" v-if="form.estado === 1" @click="quitarDetalle(index)" class="justify-self-start" />
                    </fieldset>
                    <fieldset v-for="row in soloBonificaciones" :key="row.id_presentacion" :disabled="busy || form.estado !== 1" class="grid gap-3 rounded-lg border border-slate-200 p-4 sm:grid-cols-3 xl:grid-cols-4" @input="dirty = true">
                        <legend class="px-1 font-medium">{{ row.producto }} · {{ row.presentacion }} · Solo bonificación</legend>
                        <label>Cantidad bonificada<input v-model="bonificacionPorPresentacion[row.id_presentacion]" class="access-input mt-1" inputmode="decimal" data-columna-compra="cantidad" required></label>
                        <Accion icono="tachar" etiqueta="Quitar bonificación" estilo="peligro" v-if="form.estado === 1" @click="quitarBonificacion(row.id_presentacion)" class="self-end justify-self-start" />
                    </fieldset>
                </section>
                <div v-if="form.estado === 1" class="caja-resumen flex flex-wrap items-center gap-3 rounded-xl p-4">
                    <strong class="grow text-xl tabular-nums">Total de compra S/ {{ totalBorrador }}</strong>
                    <Accion icono="guardar" etiqueta="Guardar borrador" tipo="submit" texto estilo="primario" :disabled="busy || !form.detalles.length" />
                    <Accion icono="verificar" etiqueta="Cerrar compra" texto estilo="primario" v-if="form.id" :disabled="busy || dirty" @click="receive" />
                </div>
            </form>
        </section>

        <section v-if="historial" class="mt-6">
            <h2 class="text-xl font-semibold">Compras registradas</h2>
            <ul v-if="purchases?.data.length" class="mt-3 divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">
                <li v-for="entry in purchases.data" :key="entry.id" class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <Accion icono="ver" class="caja-enlace-dato" :etiqueta="'Abrir compra #' + entry.id" texto :disabled="busy" @click="selectPurchase(entry.id)">
                        Compra #{{ entry.id }} · {{ entry.proveedor || 'Sin proveedor indicado' }}
                    </Accion>
                    <span>{{ entry.fecha_hora.slice(0, 10) }} · {{ entry.estado === 2 ? 'Recibida' : entry.estado === 1 ? 'Borrador' : 'Anulada' }} · S/ {{ entry.total }}</span>
                </li>
            </ul>
            <p v-else class="mt-3">{{ busy ? 'Consultando…' : 'Aún no hay compras registradas.' }}</p>
            <nav v-if="purchases && purchases.last_page > 1" class="caja-paginacion mt-4 flex items-center gap-3" aria-label="Páginas de compras">
                <Accion icono="anterior" etiqueta="Anterior" :disabled="busy || purchases.current_page <= 1" @click="run(() => load(purchases!.current_page - 1))" />
                <span>Página {{ purchases.current_page }} de {{ purchases.last_page }}</span>
                <Accion icono="siguiente" etiqueta="Siguiente" :disabled="busy || purchases.current_page >= purchases.last_page" @click="run(() => load(purchases!.current_page + 1))" />
            </nav>
        </section>
    </main>
</template>
