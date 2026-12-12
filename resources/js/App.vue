<script setup lang="ts">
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
        <section class="rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <h1 class="text-2xl font-semibold tracking-tight">Sistema de facturación</h1>
            <p class="mt-4 text-slate-700" role="status">{{ message }}</p>
            <a class="mt-4 inline-block font-medium text-blue-800 underline" href="/acceso">Acceder al sistema</a>
            <button
                class="mt-6 rounded-lg bg-slate-900 px-4 py-2 text-white disabled:opacity-50"
                type="button"
                :disabled="checking"
                @click="checkHealth"
            >
                Volver a comprobar
            </button>
        </section>
    </main>
</template>
