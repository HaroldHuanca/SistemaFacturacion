<script setup lang="ts">
import { ref } from 'vue'
import Accion from './Accion.vue'
import VozCaja from './VozCaja.vue'
import AvisoColaSunat from './AvisoColaSunat.vue'
import { Boxes, ClipboardList, ScanBarcode, Package, Printer, Receipt, Settings, ShoppingBag, Store, Truck, Users } from 'lucide-vue-next'
import { sonidoActivo, alternarSonido } from './feedback'

const abierto = ref(false)
const usuario = document.querySelector<HTMLMetaElement>('meta[name="usuario-caja"]')?.content ?? ''
const administrador = document.querySelector<HTMLMetaElement>('meta[name="rol-caja"]')?.content === '1'
const ruta = window.location.pathname
const items = [
    { url: '/ventas-individuales', texto: 'Ventas individuales', icono: ShoppingBag },
    { url: '/ventas', texto: 'Ventas', icono: Receipt },
    { url: '/ventas/historial', texto: 'Historial de ventas', icono: ClipboardList, secundario: true },
    { url: '/ventas/resumenes', texto: 'Resúmenes diarios', icono: ClipboardList, secundario: true, administrador: true },
    { url: '/ventas/notas', texto: 'Notas de crédito', icono: Receipt, secundario: true, administrador: true },
    { url: '/compras', texto: 'Compras', icono: Truck, administrador: true },
    { url: '/compras/historial', texto: 'Historial de compras', icono: ClipboardList, secundario: true, administrador: true },
    { url: '/productos', texto: 'Productos', icono: Package },
    { url: '/inventario', texto: 'Inventario', icono: Boxes, secundario: true },
    { url: '/clientes', texto: 'Clientes', icono: Users },
    { url: '/lectores', texto: 'Lectores USB', icono: ScanBarcode, administrador: true },
    { url: '/configuracion/fiscal', texto: 'Configuración fiscal', icono: Settings, administrador: true },
    { url: '/impresoras', texto: 'Impresoras', icono: Printer, administrador: true },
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
                <Accion class="caja-menu" icono="menu" etiqueta="Menú de módulos" :aria-expanded="abierto" @click="abierto = !abierto" />
                <span class="caja-titulo-actual min-w-0 truncate font-semibold">{{ items.find(item => item.url === ruta)?.texto }}</span>
                <div class="ml-auto flex min-w-0 items-center gap-2 sm:gap-3">
                    <AvisoColaSunat />
                    <VozCaja :administrador="administrador" />
                    <Accion :icono="sonidoActivo ? 'sonido' : 'silenciar'" :etiqueta="sonidoActivo ? 'Silenciar sonidos' : 'Activar sonidos'"
                        :aria-pressed="sonidoActivo" @click="alternarSonido" />
                    <Accion href="/acceso" icono="cliente" :etiqueta="'Mi sesión: ' + usuario" texto class="caja-usuario min-w-0">{{ usuario }}</Accion>
                </div>
            </header>
            <slot />
        </div>
    </div>
</template>
