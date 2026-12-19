<script setup lang="ts">
import { ref } from 'vue'
import VozCaja from './VozCaja.vue'
import AvisoColaSunat from './AvisoColaSunat.vue'
import { Boxes, ClipboardList, Menu, ScanBarcode, Package, Receipt, ShoppingBag, Store, Truck, Users, Volume2, VolumeX } from 'lucide-vue-next'
import { sonidoActivo, alternarSonido } from './feedback'

const abierto = ref(false)
const usuario = document.querySelector<HTMLMetaElement>('meta[name="usuario-caja"]')?.content ?? ''
const administrador = document.querySelector<HTMLMetaElement>('meta[name="rol-caja"]')?.content === '1'
const ruta = window.location.pathname
const items = [
    { url: '/ventas-individuales', texto: 'Ventas individuales', icono: ShoppingBag },
    { url: '/ventas', texto: 'Ventas', icono: Receipt },
    { url: '/ventas/historial', texto: 'Historial de ventas', icono: ClipboardList, secundario: true },
    { url: '/compras', texto: 'Compras', icono: Truck, administrador: true },
    { url: '/compras/historial', texto: 'Historial de compras', icono: ClipboardList, secundario: true, administrador: true },
    { url: '/productos', texto: 'Productos', icono: Package },
    { url: '/inventario', texto: 'Inventario', icono: Boxes, secundario: true },
    { url: '/clientes', texto: 'Clientes', icono: Users },
    { url: '/lectores', texto: 'Lectores USB', icono: ScanBarcode, administrador: true },
    { url: '/proveedores', texto: 'Proveedores', icono: ClipboardList, administrador: true },
].filter(item => !item.administrador || administrador)
</script>

<template>
    <div class="caja-layout min-h-screen">
        <aside class="caja-sidebar" :class="{ 'caja-sidebar-visible': abierto }">
            <a class="caja-brand" href="/ventas-individuales"><Store :size="22" aria-hidden="true" /> <span>Tienda</span></a>
            <nav aria-label="Módulos" class="mt-6 grid gap-1">
                <a v-for="item in items" :key="item.url" :href="item.url" :aria-current="ruta === item.url ? 'page' : undefined"
                    class="caja-nav-link" :class="{ 'caja-nav-sub': item.secundario }">
                    <component :is="item.icono" :size="17" aria-hidden="true" />
                    <span>{{ item.texto }}</span>
                </a>
            </nav>
        </aside>
        <div class="min-w-0">
            <header class="caja-header">
                <button class="caja-menu" type="button" :aria-expanded="abierto" aria-label="Menú" @click="abierto = !abierto"><Menu :size="22" /></button>
                <span class="font-semibold">{{ items.find(item => item.url === ruta)?.texto }}</span>
                <div class="ml-auto flex min-w-0 items-center gap-3">
                    <VozCaja :administrador="administrador" />
                    <button type="button" :aria-label="sonidoActivo ? 'Silenciar sonidos' : 'Activar sonidos'" :aria-pressed="sonidoActivo"
                        class="rounded-lg p-2 text-slate-600 hover:bg-slate-100" @click="alternarSonido">
                        <Volume2 v-if="sonidoActivo" :size="19" /><VolumeX v-else :size="19" />
                    </button>
                    <a href="/acceso" class="truncate rounded-lg bg-slate-100 px-3 py-2 text-sm font-semibold text-slate-800">{{ usuario }}</a>
                </div>
            </header>
            <AvisoColaSunat v-if="administrador" />
            <slot />
        </div>
    </div>
</template>
