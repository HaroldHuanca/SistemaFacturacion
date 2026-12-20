package pe.tienda.caja

import okhttp3.Cookie
import okhttp3.CookieJar
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.ResponseBody
import org.json.JSONArray
import org.json.JSONObject
import retrofit2.Call
import retrofit2.Retrofit
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.Header
import retrofit2.http.POST
import retrofit2.http.Query
import retrofit2.http.Url
import java.util.concurrent.TimeUnit

class FalloApi(val estado: Int, mensaje: String, val intentos: Int = 0, val limite: Int = 0, val espera: Int = 0) :
    RuntimeException(mensaje)

private val verificadorLan = OkHttpClient.Builder().followRedirects(false).followSslRedirects(false)
    .callTimeout(2, TimeUnit.SECONDS).build()

internal fun comprobarServidorLan(direccion: String, id: String): Boolean = runCatching {
    val solicitud = Request.Builder().url(direccion + "api/v1/health").header("Accept", "application/json").build()
    verificadorLan.newCall(solicitud).execute().use {
        it.isSuccessful && it.header("X-Tienda-Caja") == id
    }
}.getOrDefault(false)

fun direccionCaja(direccion: String): String {
    val entrada = direccion.trim()
    val url = (if ("://" in entrada) entrada else "http://$entrada").toHttpUrlOrNull()
        ?: throw IllegalArgumentException("Escribe la IP y el puerto, por ejemplo 192.168.1.20:8000.")
    require(url.username.isEmpty() && url.password.isEmpty() && url.encodedPath == "/" &&
        url.query == null && url.fragment == null) { "Introduce la dirección del servidor, sin una ruta ni credenciales." }
    if (!url.isHttps) {
        val partes = url.host.split('.').mapNotNull(String::toIntOrNull)
        require(partes.size == 4 && partes.all { it in 0..255 } && (
            partes[0] in listOf(10, 127) || (partes[0] == 172 && partes[1] in 16..31)
                || (partes[0] == 192 && partes[1] == 168)
            )) { "Para HTTP usa una IP privada de la red local. Para otros servidores usa HTTPS." }
    }
    return url.toString()
}

class CajaApi(url: String) {
    private interface Servicio {
        @GET fun get(@Url ruta: String, @Query("q") q: String?, @Query("codigo_barras") codigo: String?,
                     @Query("fecha") fecha: String?, @Query("page") pagina: Int?): Call<ResponseBody>
        @POST fun post(@Url ruta: String, @Header("X-CSRF-TOKEN") csrf: String, @Body datos: RequestBody): Call<ResponseBody>
        @DELETE fun delete(@Url ruta: String, @Header("X-CSRF-TOKEN") csrf: String): Call<ResponseBody>
    }

    private val base = direccionCaja(url)
    private val cookies = object : CookieJar {
        private val almacen = mutableMapOf<String, Cookie>()
        @Synchronized override fun saveFromResponse(url: HttpUrl, cookies: List<Cookie>) {
            cookies.forEach { almacen[it.name] = it }
        }
        @Synchronized override fun loadForRequest(url: HttpUrl): List<Cookie> =
            almacen.values.filter { it.expiresAt > System.currentTimeMillis() && it.matches(url) }
        @Synchronized fun limpiar() { almacen.clear() }
    }
    private val servicio = Retrofit.Builder().baseUrl(base)
        .client(OkHttpClient.Builder().cookieJar(cookies).followRedirects(false).followSslRedirects(false)
            .callTimeout(12, TimeUnit.SECONDS).addInterceptor { cadena ->
                cadena.proceed(cadena.request().newBuilder().header("Accept", "application/json").build())
            }.build())
        .build().create(Servicio::class.java)
    private var csrf = ""

    fun iniciar(usuario: String, clave: String): JSONObject {
        csrf = get("sesion/csrf").getString("csrf_token")
        val respuesta = post("sesion", JSONObject().put("nombre_usuario", usuario).put("password", clave))
        csrf = respuesta.getString("csrf_token")
        return respuesta.getJSONObject("usuario")
    }

    fun salir() {
        try { leer(servicio.delete("api/v1/sesion", csrf)) }
        finally { cookies.limpiar(); csrf = "" }
    }

    fun get(ruta: String, fecha: String? = null, pagina: Int? = null): JSONObject =
        JSONObject(leer(servicio.get("api/v1/$ruta", null, null, fecha, pagina)))

    fun sugerencias(consulta: String, exacta: Boolean = false): List<Presentacion> {
        val datos = JSONArray(leer(servicio.get("api/v1/productos/presentaciones/sugerencias",
            consulta.takeUnless { exacta }, consulta.takeIf { exacta }, null, null)))
        return List(datos.length()) { Presentacion(datos.getJSONObject(it)) }
    }

    fun post(ruta: String, datos: JSONObject): JSONObject = JSONObject(leer(servicio.post(
        "api/v1/$ruta", csrf, datos.toString().toRequestBody("application/json; charset=utf-8".toMediaType())
    )))

    private fun leer(llamada: Call<ResponseBody>): String {
        val respuesta = llamada.execute()
        if (respuesta.isSuccessful) return respuesta.body()?.use { it.string() } ?: "{}"
        val error = respuesta.errorBody()?.use { it.string() }.orEmpty()
        val datos = runCatching { JSONObject(error) }.getOrNull()
        val mensaje = datos?.optString("message").orEmpty()
        throw FalloApi(respuesta.code(), mensaje.ifBlank { "El servidor respondió HTTP ${respuesta.code()}." },
            datos?.optInt("intentos_sesion") ?: 0, datos?.optInt("limite_intentos") ?: 0, datos?.optInt("reintentar_en") ?: 0)
    }
}

data class Presentacion(val id: Int, val producto: String, val nombre: String, val precio: String, val fraccionable: Boolean, val codigo: String?) {
    constructor(j: JSONObject) : this(j.getInt("id"), j.getString("descripcion"), j.getString("nombre"),
        j.getString("precio_venta"), j.getBoolean("unidad_fraccionable"), if (j.isNull("codigo")) null else j.getString("codigo"))

    val sugerencia: String get() {
        val importe = precio.toBigDecimal().stripTrailingZeros()
        return "${codigo ?: "Sin código"} · $this · S/ ${importe.setScale(maxOf(2, importe.scale())).toPlainString()}"
    }

    override fun toString(): String = "$producto · $nombre"
}

data class Venta(
    val id: Long, val producto: String, val hora: String, val cantidad: String, val importe: String,
    val seleccionable: Boolean, val anulable: Boolean, val cobrada: Boolean, val anulada: Boolean,
    val totalAnulacion: String, val lineasAnulacion: Int,
) {
    constructor(j: JSONObject) : this(
        j.getLong("id"), "${j.getString("descripcion_producto")} · ${j.getString("nombre_presentacion")}",
        j.getString("fecha_hora").drop(11).take(8), j.getString("cantidad"), j.getString("importe"),
        j.optBoolean("seleccionable"), j.optInt("anulable") == 1, j.optInt("cobrada") == 1, j.optInt("anulada") == 1,
        j.optString("importe_anulacion", j.getString("importe")), j.optInt("lineas_anulacion", 1),
    )
}
