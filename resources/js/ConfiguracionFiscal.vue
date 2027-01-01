<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import Swal from 'sweetalert2'
import Accion from './Accion.vue'

const campos = [
    { clave: 'ruc', etiqueta: 'RUC', max: 11, patron: '[0-9]{11}', numerico: true },
    { clave: 'razon_social', etiqueta: 'Razón social', max: 255, ancho: true },
    { clave: 'direccion', etiqueta: 'Dirección fiscal', max: 255, ancho: true },
    { clave: 'departamento', etiqueta: 'Departamento', max: 100 },
    { clave: 'provincia', etiqueta: 'Provincia', max: 100 },
    { clave: 'distrito', etiqueta: 'Distrito', max: 100 },
    { clave: 'ubigeo', etiqueta: 'Ubigeo', max: 6, patron: '[0-9]{6}', numerico: true },
    { clave: 'codigo_establecimiento', etiqueta: 'Código de establecimiento', max: 4, patron: '[0-9]{4}', numerico: true },
    { clave: 'regimen', etiqueta: 'Régimen tributario', max: 100 },
] as const

type Emisor = Record<(typeof campos)[number]['clave'], string>
type Estado = {
    emisor: Emisor | null
    emisor_guardado: boolean
    certificado: { ruc: string; vence_en: string; disponible: boolean } | null
    sol_configurado: boolean
    base_produccion: boolean
    inicio: string
    fecha_habilitada: boolean
    ultimo_b001: number | null
    preparado_en: string | null
    siguientes: { B001: number | null; F001: number | null }
    produccion_activa: boolean
    activar_disponible: boolean
    motivo_activacion: string
}

const formatoInicial = Object.fromEntries(campos.map(campo => [campo.clave, ''])) as Emisor
const emisor = reactive({ ...formatoInicial })
const estado = ref<Estado>()
const certificado = ref<HTMLInputElement>()
const archivo = ref<File>()
const claveCertificado = ref('')
const usuarioSol = ref('')
const claveSol = ref('')
const ultimoBoleta = ref<number | ''>('')
const canalConfirmado = ref(false)
const ultimoRc = ref<number | ''>('')
const corteConfirmado = ref(false)
const ocupado = ref(false)
const error = ref('')
const mensaje = ref('')
const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const url = '/api/v1/configuracion/fiscal'
const autorizado = computed(() => !!estado.value?.base_produccion)
const siguienteBoleta = computed(() => typeof ultimoBoleta.value === 'number' ? ultimoBoleta.value + 1 : null)
const retrocedeBoleta = computed(() => !!(siguienteBoleta.value !== null && estado.value?.siguientes.B001
    && siguienteBoleta.value < estado.value.siguientes.B001))
const fechaCorte = computed(() => {
    const fecha = estado.value?.inicio
    return fecha ? fecha.split('-').reverse().join('/') : '—'
})

async function solicitar(ruta = '', metodo = 'GET', datos?: FormData | object) {
    const headers: Record<string, string> = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }
    if (datos && !(datos instanceof FormData)) headers['Content-Type'] = 'application/json'
    const respuesta = await fetch(url + ruta, {
        method: metodo, headers, body: datos instanceof FormData ? datos : datos ? JSON.stringify(datos) : undefined,
    })
    if (respuesta.redirected) throw new Error('Tu sesión ha terminado.')
    if (respuesta.status === 413) throw new Error('El archivo supera el límite de carga del servidor.')
    if (respuesta.status === 419) throw new Error('La sesión venció. Recarga la página e inicia sesión de nuevo.')
    if (!respuesta.headers.get('content-type')?.includes('application/json')) {
        throw new Error(`Respuesta inesperada del servidor (HTTP ${respuesta.status}). Recarga la página para comprobar el estado.`)
    }
    const resultado = await respuesta.json()
    if (!respuesta.ok) {
        const detalles = Object.values(resultado.errors ?? {}).flat().join(' ')
        throw new Error(detalles || resultado.message || 'No se pudo completar la operación.')
    }
    return resultado as Estado
}

async function cargar() {
    try {
        estado.value = await solicitar()
        Object.assign(emisor, estado.value.emisor ?? formatoInicial)
        ultimoBoleta.value = estado.value.ultimo_b001 ?? ''
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo abrir la configuración.'
    }
}

async function confirmar(ruta: string, metodo: string, titulo: string, datos: FormData | object, resultado: string, texto?: string) {
    if (ocupado.value) return false
    const confirmacion = await Swal.fire<string>({
        title: titulo, text: texto, input: 'password', inputAutoTrim: false,
        inputLabel: 'Contraseña con la que iniciaste sesión en esta aplicación de facturación',
        inputAttributes: { autocomplete: 'current-password', maxlength: '255' },
        inputValidator: valor => valor.length ? undefined : 'Ingresa tu contraseña para confirmar.',
        showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar',
    })
    if (!confirmacion.isConfirmed || !confirmacion.value) return false
    ocupado.value = true
    error.value = ''
    mensaje.value = ''
    try {
        if (datos instanceof FormData) datos.append('password', confirmacion.value)
        estado.value = await solicitar(ruta, metodo, datos instanceof FormData ? datos : { ...datos, password: confirmacion.value })
        mensaje.value = resultado
        return true
    } catch (fallo) {
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo guardar la configuración.'
        return false
    } finally {
        ocupado.value = false
    }
}

async function guardarCertificado() {
    if (!archivo.value || ocupado.value) return
    error.value = ''
    mensaje.value = ''
    const datos = new FormData()
    datos.append('certificado', archivo.value)
    datos.append('password_certificado', claveCertificado.value)
    const guardado = await confirmar('/certificado', 'POST', 'Guardar certificado', datos, 'Certificado guardado.')
    claveCertificado.value = ''
    if (guardado) {
        archivo.value = undefined
        if (certificado.value) certificado.value.value = ''
        const actual = estado.value?.certificado
        await Swal.fire(actual?.disponible
            ? { icon: 'success', title: 'Certificado guardado', text: 'Vence el ' + actual.vence_en.slice(0, 10) + '.' }
            : { icon: 'warning', title: 'Certificado sin verificar', text: 'El servidor no encuentra el archivo guardado.' })
    } else if (error.value) {
        await Swal.fire({ icon: 'error', title: 'No se pudo confirmar la carga', text: error.value })
    }
}

async function guardarSol() {
    const datos = { usuario_sol: usuarioSol.value, password_sol: claveSol.value }
    if (await confirmar('/sol', 'PUT', 'Guardar acceso SOL', datos, 'Credenciales guardadas.')) usuarioSol.value = ''
    claveSol.value = ''
}

async function preparar() {
    if (siguienteBoleta.value === null || !estado.value?.siguientes.F001 || !corteConfirmado.value || retrocedeBoleta.value) return
    if (await confirmar('/preparar', 'POST', 'Preparar series fiscales', {
        ultimo_b001: ultimoBoleta.value, corte_confirmado: corteConfirmado.value,
    }, 'Series preparadas. El envío de producción sigue desactivado.',
    'Próxima boleta B001-' + siguienteBoleta.value + ' y próxima factura F001-' + estado.value.siguientes.F001 + '.')) {
        corteConfirmado.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <main class="mx-auto max-w-6xl space-y-5 pb-12">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">Configuración fiscal</h1>
            <span v-if="estado" class="rounded-full bg-amber-100 px-3 py-1 text-sm font-medium text-amber-950">{{ estado.produccion_activa ? 'Producción B001 activa' : 'Producción desactivada' }}</span>
        </header>
        <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
        <p v-if="mensaje" role="status" class="rounded-lg bg-teal-50 p-3 text-teal-900">{{ mensaje }}</p>
        <template v-if="estado">
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-lg font-semibold">Datos del emisor</h2>
                <p v-if="estado.emisor && !estado.emisor_guardado" class="mb-4 mt-1 text-sm text-slate-600">
                    Datos precargados del emisor activo. Revisa los campos y guarda la ficha para confirmar.
                    <template v-if="!estado.emisor.codigo_establecimiento">Confirma el código de establecimiento de la ficha RUC.</template>
                </p>
                <p v-else class="mb-4 mt-1 text-sm text-slate-600">Los datos guardados se aplican al preparar las series.</p>
                <form @submit.prevent="confirmar('/emisor', 'PUT', 'Guardar datos del emisor', emisor, 'Datos del emisor guardados.')">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label v-for="campo in campos" :key="campo.clave" class="block text-sm"
                            :class="'ancho' in campo ? 'sm:col-span-2' : undefined">
                            {{ campo.etiqueta }}
                            <input v-model.trim="emisor[campo.clave]" class="access-input mt-1" :maxlength="campo.max"
                                :pattern="'patron' in campo ? campo.patron : undefined" :inputmode="'numerico' in campo ? 'numeric' : undefined" required>
                        </label>
                    </div>
                    <Accion class="mt-5" icono="guardar" tipo="submit" etiqueta="Guardar datos del emisor" texto estilo="primario" :disabled="ocupado" />
                </form>
            </section>

            <p v-if="!autorizado" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-950">Para cargar las credenciales o preparar las series, abre la base autorizada de producción.</p>

            <div class="grid gap-5 lg:grid-cols-2">
                <section class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-lg font-semibold">Certificado digital</h2>
                    <p class="mb-4 mt-1 text-sm text-slate-600">
                        {{ estado.certificado?.disponible ? 'RUC ' + estado.certificado.ruc + ' · vence ' + estado.certificado.vence_en.slice(0, 10) : 'Falta cargar el certificado.' }}
                    </p>
                    <p v-if="estado.certificado && estado.emisor?.ruc !== estado.certificado.ruc" class="mb-3 text-sm text-amber-900">
                        Carga el certificado del RUC actual.
                    </p>
                    <form class="space-y-4" @submit.prevent="guardarCertificado">
                        <label class="block text-sm">Archivo PKCS#12
                            <input ref="certificado" type="file" accept=".p12,.pfx" class="access-input mt-1" :disabled="!autorizado"
                                required @change="archivo = ($event.target as HTMLInputElement).files?.[0]">
                        </label>
                        <label class="block text-sm">Contraseña del certificado
                            <input v-model="claveCertificado" type="password" autocomplete="new-password" class="access-input mt-1"
                                maxlength="255" required :disabled="!autorizado">
                        </label>
                        <Accion icono="seguridad" tipo="submit" etiqueta="Guardar certificado" texto
                            :disabled="ocupado || !autorizado || !estado.emisor_guardado" />
                    </form>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-lg font-semibold">Acceso a SUNAT</h2>
                    <p class="mb-4 mt-1 text-sm text-slate-600">{{ estado.sol_configurado ? 'Usuario secundario guardado.' : 'Falta configurar el usuario secundario.' }}</p>
                    <form class="space-y-4" @submit.prevent="guardarSol">
                        <label class="block text-sm">Usuario secundario SOL
                            <input v-model.trim="usuarioSol" class="access-input mt-1" autocomplete="off" pattern="[A-Za-z0-9]{1,50}" maxlength="50"
                                required :disabled="!autorizado">
                        </label>
                        <label class="block text-sm">Contraseña SOL
                            <input v-model="claveSol" type="password" autocomplete="new-password" class="access-input mt-1"
                                maxlength="255" required :disabled="!autorizado">
                        </label>
                        <Accion icono="clave" tipo="submit" etiqueta="Guardar acceso SOL" texto
                            :disabled="ocupado || !autorizado || !estado.emisor_guardado" />
                    </form>
                </section>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-lg font-semibold">Series y correlativos</h2>
                <p class="my-2 text-sm text-slate-600">Fecha prevista de inicio {{ fechaCorte }}. Confirma el último número asignado cuando termine la emisión en el sistema anterior.</p>
                <p v-if="estado.preparado_en" class="my-2 text-sm font-medium text-teal-800">Series preparadas el {{ estado.preparado_en }}.</p>
                <form v-if="!estado.produccion_activa" class="space-y-4" @submit.prevent="preparar">
                    <div class="grid items-end gap-4 sm:grid-cols-3">
                        <label class="block text-sm">Último número asignado en B001
                            <input v-model.number="ultimoBoleta" class="access-input mt-1" type="number" min="0" max="99999998" step="1"
                                required :disabled="!autorizado">
                        </label>
                        <div class="rounded-lg bg-slate-100 p-3 text-sm">Siguiente boleta <strong class="block"> {{ siguienteBoleta === null ? '—' : 'B001-' + siguienteBoleta }} </strong></div>
                        <div class="rounded-lg bg-slate-100 p-3 text-sm">Siguiente factura <strong class="block"> {{ estado.siguientes.F001 ? 'F001-' + estado.siguientes.F001 : 'Serie agotada' }} </strong></div>
                    </div>
                    <p v-if="retrocedeBoleta" class="text-sm text-red-800">El número propuesto es menor al siguiente correlativo registrado, B001-{{ estado.siguientes.B001 }}.</p>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="corteConfirmado" type="checkbox" :disabled="!autorizado">
                        Confirmo que concilié los folios de B001 y F001 y que el sistema anterior dejará de usar estas series.
                    </label>
                    <Accion icono="verificar" tipo="submit" etiqueta="Preparar producción" texto estilo="primario"
                        :disabled="ocupado || !autorizado || !estado.fecha_habilitada || !estado.emisor_guardado || !corteConfirmado || retrocedeBoleta" />
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-lg font-semibold">Envío a producción</h2>
                <p class="my-2 text-sm text-slate-600">{{ estado.motivo_activacion }}</p>
                <div v-if="estado.produccion_activa" class="flex flex-wrap gap-4 text-teal-800 underline">
                    <a href="/ventas/historial">Enviar boletas individuales</a>
                    <a href="/ventas/resumenes">Revisar resúmenes diarios</a>
                </div>
                <div v-else-if="estado.activar_disponible" class="space-y-4">
                    <label class="block">Último correlativo RC de hoy en el sistema anterior (0 si no hubo)
                        <input v-model.number="ultimoRc" class="access-input" type="number" min="0" max="99998" required>
                    </label>
                    <label class="flex gap-2"><input type="checkbox" v-model="canalConfirmado">
                        Confirmo que puedo usar SEE del contribuyente directo sin OSE, que concilié los pendientes del Facturador y que la próxima boleta es B001-{{ estado.siguientes.B001 }}.
                    </label>
                    <Accion icono="enviar" etiqueta="Activar producción B001" texto estilo="peligro"
                        :disabled="ocupado || !canalConfirmado || ultimoRc === '' || !estado.siguientes.B001"
                        @click="confirmar('/activar', 'POST', 'Activar boletas reales', { see_directo: canalConfirmado, ultimo_rc: ultimoRc, siguiente: estado.siguientes.B001 }, 'Producción activada.', 'El envío individual se confirma en Historial de ventas.')" />
                </div>
            </section>
        </template>
    </main>
</template>
