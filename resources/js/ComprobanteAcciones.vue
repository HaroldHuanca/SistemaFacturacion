<script setup lang="ts">
import Accion from './Accion.vue'
import ImprimirTicket from './ImprimirTicket.vue'

defineProps<{ comprobante: number; soloTicket?: boolean }>()
</script>

<template>
    <div class="acciones" role="group" aria-label="Archivos e impresión del comprobante">
        <ImprimirTicket :comprobante="comprobante" />
        <Accion v-if="!soloTicket" icono="pdf" etiqueta="Abrir PDF A4 para imprimir"
            :href="'/api/v1/comprobantes/' + comprobante + '/pdf-a4'" target="_blank" rel="noopener" />
        <Accion icono="ticket" etiqueta="Abrir PDF de 58 mm para imprimir"
            :href="'/api/v1/comprobantes/' + comprobante + '/pdf-58'" target="_blank" rel="noopener" />
        <Accion v-if="!soloTicket" icono="xml" etiqueta="Descargar XML"
            :href="'/api/v1/comprobantes/' + comprobante + '/xml'" />
    </div>
</template>
