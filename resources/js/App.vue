<script setup lang="ts">
import Accion from './Accion.vue'
import { onMounted, ref } from 'vue'

const checking = ref(true)
const message = ref('Comprobando la conexión…')

async function checkHealth() {
    checking.value = true
    message.value = 'Comprobando la conexión…'
    try {
        const response = await fetch('/api/v1/health', {
            headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(5000),
        })
        const data = await response.json()
        message.value = response.ok && data.status === 'ok'
            ? 'API y base de datos disponibles.'
            : 'El servicio no está disponible.'
    } catch {
        message.value = 'No se pudo comprobar el estado del servicio.'
    } finally {
        checking.value = false
    }
}

onMounted(checkHealth)
</script>

<template>
    <main class="mx-auto max-w-xl px-6 py-20">
        <section class="caja-panel">
            <h1 class="text-2xl font-semibold tracking-tight">Sistema de facturación</h1>
            <p class="mt-4 text-slate-700" role="status">{{ message }}</p>
            <div class="acciones mt-5">
                <Accion icono="acceder" etiqueta="Acceder al sistema" texto estilo="primario" href="/acceso" />
                <Accion icono="actualizar" etiqueta="Volver a comprobar" texto :disabled="checking" @click="checkHealth" />
            </div>
        </section>
    </main>
</template>
