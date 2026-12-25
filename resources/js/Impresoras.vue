<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Swal from 'sweetalert2'
import Accion from './Accion.vue'

type Cola = { cola: string; problema: string | null }
type Preferencia = { cola: string; formato: string }

const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
const colas = ref<Cola[]>([])
const guardada = ref<Preferencia | null>(null)
const cola = ref('')
const formato = ref('pdf-a4')
const ocupado = ref(false)
const error = ref('')
const seleccion = computed(() => colas.value.find(item => item.cola === cola.value))
const cambios = computed(() => guardada.value?.cola !== cola.value || guardada.value?.formato !== formato.value)

async function consultar<T>(opciones: RequestInit = {}): Promise<T> {
    const respuesta = await fetch('/api/v1/impresoras', {
        ...opciones, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
    })
    const datos = await respuesta.json()
    if (!respuesta.ok) throw new Error(datos.message ?? 'No se pudo consultar la impresión.')
    return datos as T
}

async function cargar() {
    ocupado.value = true
    error.value = ''
    try {
        const datos = await consultar<{ colas: Cola[]; seleccion: Preferencia | null }>()
        colas.value = datos.colas
        guardada.value = datos.seleccion
        cola.value = datos.seleccion?.cola ?? ''
        formato.value = datos.seleccion?.formato ?? 'pdf-a4'
    } catch (fallo) {
        colas.value = []
        error.value = fallo instanceof Error ? fallo.message : 'No se pudo consultar CUPS.'
    } finally {
        ocupado.value = false
    }
}

async function guardar() {
    if (ocupado.value || !seleccion.value || !cambios.value) return
    ocupado.value = true
    try {
        const datos = await consultar<{ seleccion: Preferencia }>({
            method: 'PUT', body: JSON.stringify({ cola: cola.value, formato: formato.value }),
        })
        guardada.value = datos.seleccion
        await Swal.fire({ icon: 'success', title: 'Impresora guardada', timer: 1500, showConfirmButton: false })
    } catch (fallo) {
        await Swal.fire({ icon: 'warning', title: 'Impresora', text: fallo instanceof Error ? fallo.message : 'No se pudo guardar.' })
    } finally {
        ocupado.value = false
    }
}

onMounted(cargar)
</script>

<template>
    <main class="mx-auto pb-12">
        <header class="caja-cabecera">
            <h1>Impresoras</h1>
            <Accion icono="actualizar" etiqueta="Actualizar impresoras" texto :disabled="ocupado" @click="cargar" />
        </header>
        <form class="caja-panel mt-5 max-w-3xl space-y-4" @submit.prevent="guardar">
            <p class="text-sm text-slate-700">Elige la impresora que usará el botón de impresión directa de los comprobantes.</p>
            <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-red-900">{{ error }}</p>
            <p v-else-if="!ocupado && !colas.length" role="status" class="rounded-lg bg-amber-50 p-3 text-amber-950">
                Agrega la impresora en los ajustes de impresión de Linux y vuelve a actualizar.
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label>Impresora
                    <select v-model="cola" class="access-input mt-1" :disabled="ocupado || !colas.length" required>
                        <option value="" disabled>Selecciona una impresora</option>
                        <option v-if="cola && !seleccion" :value="cola" disabled>{{ cola }} · No disponible</option>
                        <option v-for="item in colas" :key="item.cola" :value="item.cola">
                            {{ item.cola }}{{ item.problema ? ' · Requiere atención' : '' }}
                        </option>
                    </select>
                </label>
                <label>Formato
                    <select v-model="formato" class="access-input mt-1" :disabled="ocupado">
                        <option value="pdf-a4">PDF A4</option>
                        <option value="pdf-58">PDF térmico de 58 mm</option>
                        <option value="pdf-80">PDF térmico de 80 mm</option>
                        <option value="escpos-58">ESC/POS de 58 mm</option>
                    </select>
                </label>
            </div>
            <p v-if="seleccion?.problema" role="status" class="rounded-lg bg-amber-50 p-3 text-amber-950">{{ seleccion.problema }}</p>
            <p v-if="formato === 'escpos-58'" class="text-sm text-slate-700">Usa este formato solo si tu impresora admite ESC/POS y tiene una cola CUPS configurada para recibirlo.</p>
            <p v-else-if="formato !== 'pdf-a4'" class="text-sm text-slate-700">Configura en CUPS el mismo ancho de papel que elegiste aquí.</p>
            <Accion icono="guardar" etiqueta="Guardar impresora" tipo="submit" estilo="primario" texto :disabled="ocupado || !seleccion || !cambios" />
        </form>
    </main>
</template>
