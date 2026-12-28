import '../css/app.css'
import { createApp, h, type Component } from 'vue'
import App from './App.vue'
import Access from './Access.vue'
import CajaLayout from './CajaLayout.vue'
import VentasIndividuales from './VentasIndividuales.vue'
import Ventas from './Ventas.vue'
import NotasCredito from './NotasCredito.vue'
import ResumenesDiarios from './ResumenesDiarios.vue'
import HistorialVentas from './HistorialVentas.vue'
import Inventario from './Inventario.vue'
import Compras from './Compras.vue'
import Terceros from './Terceros.vue'
import GestionLectores from './GestionLectores.vue'
import Productos from './Productos.vue'
import Impresoras from './Impresoras.vue'
import ConfiguracionFiscal from './ConfiguracionFiscal.vue'

const pantallas: Record<string, Component> = {
    'configuracion-fiscal': ConfiguracionFiscal,
    'resumenes-diarios': ResumenesDiarios,
    'notas-credito': NotasCredito,
    'ventas-individuales': VentasIndividuales, 'historial-ventas': HistorialVentas, ventas: Ventas, inventario: Inventario,
    compras: Compras, terceros: Terceros, productos: Productos, lectores: GestionLectores, impresoras: Impresoras,
}
const destino = document.querySelector<HTMLElement>(Object.keys(pantallas).map(id => '#' + id).join(', '))
const pantalla = destino ? pantallas[destino.id] : undefined

if (destino && pantalla) {
    const propiedades = destino.id === 'terceros'
        ? { catalogo: destino.dataset.catalogo, editar: destino.dataset.editar === '1' }
        : {}
    createApp({ render: () => h(CajaLayout, {}, { default: () => h(pantalla, propiedades) }) }).mount(destino)
} else if (document.querySelector('#acceso')) {
    createApp(Access).mount('#acceso')
} else {
    createApp(App).mount('#app')
}
