<script setup lang="ts">
import { ref, useSlots, watch } from 'vue'
import {
    ArrowLeft, ArrowRight, AudioLines, Banknote, Check, CircleMinus, CirclePlus, ClipboardList, CloudUpload,
    Download, ExternalLink, FileCheck, FileCode, FileText, Gift, History, KeyRound, LogIn, LogOut, Menu,
    Package, Pencil, Play, Power, Printer, Receipt, RefreshCw, RotateCcw, Save, ScanBarcode,
    Search, ShieldCheck, ShoppingBag, Store, Trash2, Truck, Undo2, UserPlus, UserRound, Users,
    Volume2, VolumeX, X,
} from 'lucide-vue-next'

defineOptions({ inheritAttrs: false })
const iconos = {
    acceder: LogIn, actualizar: RefreshCw, agregar: CirclePlus, anterior: ArrowLeft, buscar: Search,
    caja: ShoppingBag, cancelar: X, cliente: UserRound, clientes: Users, clave: KeyRound,
    compra: Truck, descargar: Download, devolver: Undo2, editar: Pencil, enviar: CloudUpload,
    estado: FileCheck, guardar: Save, historial: History, imprimir: Printer, inventario: ClipboardList,
    lector: ScanBarcode, menu: Menu, nuevoUsuario: UserPlus, pago: Banknote, parcial: CircleMinus,
    poder: Power, producto: Package, regalo: Gift, reintentar: RotateCcw, reproducir: Play,
    salir: LogOut, seguridad: ShieldCheck, siguiente: ArrowRight, silenciar: VolumeX, sonido: Volume2,
    pdf: FileText, tachar: Trash2, ticket: Receipt, tienda: Store, ver: ExternalLink, verificar: Check, voz: AudioLines, xml: FileCode,
}
const props = withDefaults(defineProps<{
    icono: keyof typeof iconos
    etiqueta: string
    href?: string
    tipo?: 'button' | 'submit'
    estilo?: 'primario' | 'secundario' | 'peligro'
    texto?: boolean
    disabled?: boolean
}>(), { tipo: 'button', estilo: 'secundario' })

const aviso = ref<{ destino: HTMLElement; x: number; y: number; arriba: boolean }>()
const slots = useSlots()
let sobre = false
let foco = false

function mostrar(evento: Event) {
    if ((props.texto && !slots.default) || props.disabled) return
    const elemento = evento.currentTarget as HTMLElement
    const limite = elemento.getBoundingClientRect()
    const arriba = limite.top > 54
    aviso.value = {
        destino: elemento.closest('dialog') ?? document.body,
        x: limite.left + limite.width / 2,
        y: arriba ? limite.top - 8 : limite.bottom + 8,
        arriba,
    }
}

function ocultar() {
    aviso.value = undefined
}

function entrar(evento: PointerEvent) {
    sobre = evento.pointerType !== 'touch'
    if (sobre) mostrar(evento)
}

function salir() {
    sobre = false
    if (!foco) ocultar()
}

function enfocar(evento: FocusEvent) {
    foco = evento.target instanceof HTMLElement && evento.target.matches(':focus-visible')
    if (foco) mostrar(evento)
}

function desenfocar() {
    foco = false
    if (!sobre) ocultar()
}

watch(aviso, (visible, _, limpiar) => {
    if (!visible) return
    window.addEventListener('scroll', ocultar, true)
    window.addEventListener('resize', ocultar)
    limpiar(() => {
        window.removeEventListener('scroll', ocultar, true)
        window.removeEventListener('resize', ocultar)
    })
})
watch(() => props.disabled, disabled => { if (disabled) ocultar() })
</script>

<template>
    <component :is="href ? 'a' : 'button'" v-bind="$attrs" :href="href" :type="href ? undefined : tipo"
        :disabled="href ? undefined : disabled" :aria-label="etiqueta"
        class="accion" :class="['accion--' + estilo, { 'accion--texto': texto }]"
        @pointerenter="entrar" @pointerleave="salir" @focus="enfocar" @blur="desenfocar"
        @keydown.esc="ocultar" @click="ocultar">
        <component :is="iconos[icono]" :size="18" :stroke-width="1.9" aria-hidden="true" />
        <span v-if="texto"><slot>{{ etiqueta }}</slot></span>
    </component>
    <Teleport v-if="aviso" :to="aviso.destino">
        <span class="accion-tooltip" :class="{ 'accion-tooltip--arriba': aviso.arriba }"
            :style="{ '--tooltip-x': aviso.x + 'px', top: aviso.y + 'px' }" aria-hidden="true">{{ etiqueta }}</span>
    </Teleport>
</template>
