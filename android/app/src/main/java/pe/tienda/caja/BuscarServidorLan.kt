package pe.tienda.caja

import android.content.Context
import android.net.nsd.NsdManager
import android.net.nsd.NsdServiceInfo
import android.net.wifi.WifiManager
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.os.ext.SdkExtensions
import java.net.Inet4Address
import java.util.concurrent.Executors

internal data class ServidorLan(val id: String, val nombre: String, val direccion: String)

@Suppress("DEPRECATION")
internal class BuscarServidorLan(contexto: Context) {
    private val contexto = contexto.applicationContext
    private val nsd = this.contexto.getSystemService(NsdManager::class.java)
    private val principal = Handler(Looper.getMainLooper())
    private val verificacion = Executors.newFixedThreadPool(2)
    private var actual: Busqueda? = null

    fun iniciar(encontrado: (ServidorLan) -> Unit, terminado: () -> Unit) {
        detener()
        val busqueda = Busqueda(encontrado, terminado)
        actual = busqueda
        busqueda.iniciar()
    }

    fun detener() {
        val previa = actual ?: return
        actual = null
        previa.detener()
    }

    fun cerrar() {
        detener()
        verificacion.shutdownNow()
    }

    private inner class Busqueda(
        private val encontrado: (ServidorLan) -> Unit,
        private val terminado: () -> Unit,
    ) : NsdManager.DiscoveryListener {
        private val servicios = linkedMapOf<String, NsdServiceInfo>()
        private val publicados = mutableSetOf<String>()
        private val fin = Runnable { terminar() }
        private var resolviendo = false
        private var escucha = false
        private var multicast: WifiManager.MulticastLock? = null

        fun iniciar() {
            try {
                if (Build.VERSION.SDK_INT < 33 || SdkExtensions.getExtensionVersion(33) < 7) {
                    multicast = contexto.getSystemService(WifiManager::class.java)
                        ?.createMulticastLock("tienda-descubrimiento")?.apply {
                            setReferenceCounted(false)
                            acquire()
                        }
                }
                nsd.discoverServices(TIPO, NsdManager.PROTOCOL_DNS_SD, this)
                escucha = true
                principal.postDelayed(fin, 8000)
            } catch (_: RuntimeException) {
                terminar()
            }
        }

        fun detener() {
            principal.removeCallbacks(fin)
            if (escucha) runCatching { nsd.stopServiceDiscovery(this) }
            multicast?.let { if (it.isHeld) it.release() }
            escucha = false
        }

        private fun terminar() {
            if (actual !== this) return
            this@BuscarServidorLan.detener()
            terminado()
        }

        override fun onDiscoveryStarted(tipo: String) = Unit
        override fun onDiscoveryStopped(tipo: String) = Unit
        override fun onStartDiscoveryFailed(tipo: String, error: Int) { principal.post { terminar() } }
        override fun onStopDiscoveryFailed(tipo: String, error: Int) = Unit

        override fun onServiceLost(info: NsdServiceInfo) {
            principal.post { servicios.remove(info.serviceName) }
        }

        override fun onServiceFound(info: NsdServiceInfo) {
            principal.post {
                if (actual !== this || info.serviceType.trimEnd('.') != TIPO || !publicados.add(info.serviceName)) return@post
                servicios[info.serviceName] = info
                resolver()
            }
        }

        private fun resolver() {
            if (resolviendo || actual !== this) return
            val nombre = servicios.keys.firstOrNull() ?: return
            val servicio = servicios.remove(nombre) ?: return
            resolviendo = true
            try {
                nsd.resolveService(servicio, object : NsdManager.ResolveListener {
                    override fun onResolveFailed(info: NsdServiceInfo, error: Int) {
                        principal.post { continuar() }
                    }

                    override fun onServiceResolved(info: NsdServiceInfo) {
                        principal.post {
                            if (actual !== this@Busqueda) return@post
                            verificar(info)
                            continuar()
                        }
                    }
                })
            } catch (_: RuntimeException) {
                principal.post { continuar() }
            }
        }

        private fun continuar() {
            resolviendo = false
            resolver()
        }

        private fun verificar(info: NsdServiceInfo) {
            val id = info.attributes["id"]?.toString(Charsets.UTF_8)
                ?.takeIf { it.matches(Regex("[0-9a-f]{32}")) } ?: return
            val direcciones = if (Build.VERSION.SDK_INT >= 34) info.hostAddresses else listOfNotNull(info.host)
            val candidatas = direcciones.filterIsInstance<Inet4Address>().filterNot { it.isLoopbackAddress }
                .mapNotNull {
                    runCatching { direccionCaja("http://${it.hostAddress}:${info.port}") }.getOrNull()
                }.distinct()
            val nombre = info.serviceName
            if (candidatas.isEmpty()) return
            verificacion.execute {
                val direccion = candidatas.firstOrNull { comprobarServidorLan(it, id) } ?: return@execute
                principal.post {
                    if (actual === this@Busqueda) encontrado(ServidorLan(id, nombre, direccion))
                }
            }
        }
    }

    private companion object {
        const val TIPO = "_tienda-caja._tcp"
    }
}
