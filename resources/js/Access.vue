<script setup lang="ts">
import Accion from './Accion.vue'
import { onMounted, ref } from 'vue'

type User = { id: number; nombre_usuario: string; rol: number }
type Seller = { id: number; nombre_usuario: string; correo: string | null; activo: boolean }

const adminRole = 1
const user = ref<User | null>(null)
const sellers = ref<Seller[]>([])
const ready = ref(false)
const busy = ref(false)
const message = ref('')
const login = ref({ nombre_usuario: '', password: '' })
const newSeller = ref({ nombre_usuario: '', correo: '', password: '', password_confirmation: '' })
const resetFor = ref<Seller | null>(null)
const reset = ref({ password: '', password_confirmation: '' })
let csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''

async function request<T>(path: string, method = 'GET', body?: object): Promise<T> {
    const response = await fetch('/api/v1' + path, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: body ? JSON.stringify(body) : undefined,
        cache: 'no-store',
    })
    if (response.status === 204) return undefined as T

    const data = await response.json()
    if (response.status === 419 || (response.status === 401 && user.value)) {
        window.location.reload()
        throw new Error('La sesión ha vencido.')
    }
    if (!response.ok) {
        throw new Error(data.errors ? (Object.values(data.errors)[0] as string[])[0] : data.message ?? 'No se pudo completar la operación.')
    }
    if (data.csrf_token) csrf = data.csrf_token
    return data as T
}

async function run(action: () => Promise<void>) {
    busy.value = true
    message.value = ''
    try {
        await action()
    } catch (error) {
        message.value = error instanceof Error ? error.message : 'No se pudo completar la operación.'
    } finally {
        busy.value = false
    }
}

async function loadSellers() {
    if (user.value?.rol === adminRole) sellers.value = await request<Seller[]>('/vendedores')
}

onMounted(async () => {
    await run(async () => {
        const response = await fetch('/api/v1/sesion', { headers: { Accept: 'application/json' }, cache: 'no-store' })
        if (response.status === 401) return
        if (!response.ok) throw new Error('No se pudo consultar la sesión.')
        user.value = (await response.json()).usuario
        await loadSellers()
    })
    ready.value = true
})

function signIn() {
    return run(async () => {
        try {
            await request('/sesion', 'POST', login.value)
            window.location.assign('/ventas-individuales')
        } finally {
            login.value.password = ''
        }
    })
}

function signOut() {
    return run(async () => {
        await request('/sesion', 'DELETE')
        user.value = null
        sellers.value = []
        resetFor.value = null
        login.value.nombre_usuario = ''
        newSeller.value = { nombre_usuario: '', correo: '', password: '', password_confirmation: '' }
        reset.value = { password: '', password_confirmation: '' }
    })
}

function createSeller() {
    return run(async () => {
        await request('/vendedores', 'POST', newSeller.value)
        newSeller.value = { nombre_usuario: '', correo: '', password: '', password_confirmation: '' }
        await loadSellers()
        message.value = 'Cuenta creada.'
    })
}

function toggleSeller(seller: Seller) {
    return run(async () => {
        const updated = await request<Seller>('/vendedores/' + seller.id, 'PATCH', { activo: !seller.activo })
        seller.activo = updated.activo
        message.value = updated.activo ? 'Cuenta activada.' : 'Cuenta desactivada.'
    })
}

function selectReset(seller: Seller | null) {
    resetFor.value = seller
    reset.value = { password: '', password_confirmation: '' }
}

function resetPassword(seller: Seller) {
    return run(async () => {
        await request('/vendedores/' + seller.id + '/contrasena', 'PUT', reset.value)
        selectReset(null)
        message.value = 'Contraseña restablecida.'
    })
}
</script>

<template>
    <main class="mx-auto max-w-4xl px-5 py-10 sm:py-16">
        <Accion icono="tienda" etiqueta="Sistema de facturación" texto href="/" />
        <h1 class="mt-3 text-3xl font-semibold tracking-tight">{{ user ? 'Mi sesión' : 'Acceso al sistema' }}</h1>
        <p v-if="!ready" role="status" class="mt-4">Consultando sesión…</p>
        <p v-if="message" role="status" class="mt-4 rounded-lg bg-white px-4 py-3 text-slate-800">{{ message }}</p>

        <form v-if="ready && !user" class="caja-panel mt-6 grid max-w-md gap-4" @submit.prevent="signIn">
            <label class="block">
                Usuario
                <input v-model="login.nombre_usuario" class="access-input mt-1" autocomplete="username" maxlength="50" required>
            </label>
            <label class="block">
                Contraseña
                <input v-model="login.password" class="access-input mt-1" type="password" autocomplete="current-password" maxlength="255" required>
            </label>
            <Accion icono="acceder" etiqueta="Iniciar sesión" tipo="submit" texto estilo="primario" :disabled="busy" />
        </form>

        <template v-if="user">
            <div class="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                    <p class="font-semibold">{{ user.nombre_usuario }}</p>
                    <p class="text-sm text-slate-600">{{ user.rol === adminRole ? 'Administrador' : 'Vendedor' }}</p>
                    <div class="acciones mt-3">
                        <Accion icono="producto" etiqueta="Ver productos" texto href="/productos" />
                        <Accion icono="inventario" etiqueta="Inventario" texto href="/inventario" />
                        <Accion icono="caja" etiqueta="Ventas individuales" texto href="/ventas-individuales" />
                        <Accion icono="compra" etiqueta="Compras" texto v-if="user.rol === adminRole" href="/compras" />
                        <Accion icono="clientes" etiqueta="Clientes" texto href="/clientes" />
                        <Accion icono="compra" etiqueta="Proveedores" texto v-if="user.rol === adminRole" href="/proveedores" />
                    </div>
                </div>
                <Accion icono="salir" etiqueta="Cerrar sesión" texto :disabled="busy" @click="signOut" />
            </div>

            <section v-if="user.rol === adminRole" class="mt-8 space-y-5">
                <h2 class="text-xl font-semibold">Vendedores</h2>
                <form class="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2" @submit.prevent="createSeller">
                    <h3 class="font-semibold sm:col-span-2">Crear vendedor</h3>
                    <label>Usuario<input v-model="newSeller.nombre_usuario" class="access-input mt-1" autocomplete="off" maxlength="50" required></label>
                    <label>Correo (opcional)<input v-model="newSeller.correo" class="access-input mt-1" type="email" maxlength="254"></label>
                    <label>Contraseña (12–128 caracteres)<input v-model="newSeller.password" class="access-input mt-1" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></label>
                    <label>Confirmar contraseña<input v-model="newSeller.password_confirmation" class="access-input mt-1" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></label>
                    <Accion icono="nuevoUsuario" etiqueta="Crear cuenta" tipo="submit" texto estilo="primario" :disabled="busy" class="justify-self-start" />
                </form>
                <p v-if="sellers.length === 0" class="text-slate-600">Aún no hay vendedores.</p>
                <ul v-else class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">
                    <li v-for="seller in sellers" :key="seller.id" class="p-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-semibold">{{ seller.nombre_usuario }}</p>
                                <p class="text-sm text-slate-600">{{ seller.activo ? 'Activo' : 'Inactivo' }}<template v-if="seller.correo"> · {{ seller.correo }}</template></p>
                            </div>
                            <div class="flex flex-wrap gap-3 text-sm font-medium text-blue-800">
                                <Accion icono="poder" :etiqueta="seller.activo ? 'Desactivar cuenta' : 'Activar cuenta'" :disabled="busy" @click="toggleSeller(seller)" />
                                <Accion icono="clave" etiqueta="Restablecer contraseña" :disabled="busy" @click="selectReset(seller)" />
                            </div>
                        </div>
                        <form v-if="resetFor?.id === seller.id" class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="resetPassword(seller)">
                            <label>Nueva contraseña<input v-model="reset.password" class="access-input mt-1" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></label>
                            <label>Confirmar contraseña<input v-model="reset.password_confirmation" class="access-input mt-1" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></label>
                            <div class="flex gap-3 sm:col-span-2">
                                <Accion icono="guardar" etiqueta="Guardar contraseña" tipo="submit" texto estilo="primario" :disabled="busy" />
                                <Accion icono="cancelar" etiqueta="Cancelar" texto :disabled="busy" @click="selectReset(null)" />
                            </div>
                        </form>
                    </li>
                </ul>
            </section>
        </template>
    </main>
</template>
