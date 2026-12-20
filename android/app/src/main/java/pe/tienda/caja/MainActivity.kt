package pe.tienda.caja

import android.app.AlertDialog
import android.app.DatePickerDialog
import android.media.AudioAttributes
import android.media.SoundPool
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.SystemClock
import android.text.InputType
import android.text.method.PasswordTransformationMethod
import android.view.Gravity
import android.view.View
import android.view.WindowInsets
import android.widget.*
import androidx.activity.ComponentActivity
import androidx.core.widget.doAfterTextChanged
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import org.json.JSONArray
import org.json.JSONObject
import java.math.BigDecimal
import java.time.LocalDate
import java.util.UUID
import java.util.concurrent.Executors

class MainActivity : ComponentActivity() {
    private val estilo by lazy { EstiloCaja(this) }
    private val descubrimiento by lazy { BuscarServidorLan(this) }
    private var dialogoBusqueda: AlertDialog? = null
    private var instalaLan: String? = null
    private var nombreServidor: String? = null
    private var intentos: Intentos? = null
    private var marcarBloqueo: Runnable? = null

    private data class Intentos(val usuario: String, val cantidad: Int, val limite: Int, val hasta: Long)

    private val preferencias by lazy { getSharedPreferences("caja-piloto", MODE_PRIVATE) }
    private val reloj = Handler(Looper.getMainLooper())
    private val red = Executors.newSingleThreadExecutor()
    private val busquedas = Executors.newSingleThreadExecutor()
    private lateinit var raiz: LinearLayout
    private lateinit var mensaje: TextView
    private lateinit var estadoSeleccion: TextView
    private lateinit var filas: LinearLayout
    private lateinit var resultados: LinearLayout
    private lateinit var buscador: EditText
    private lateinit var barraPago: LinearLayout
    private lateinit var indicadorPagina: TextView
    private lateinit var botonPago: Button
    private lateinit var botonReintento: Button
    private lateinit var anterior: Button
    private lateinit var siguiente: Button
    private var api: CajaApi? = null
    private var usuario: JSONObject? = null
    private var direccion = ""
    private var ocupado = false
    private var consultando = false
    private var pagina = 1
    private var ultimaPagina = 1
    private var fecha: String? = null
    private var busquedaActual = 0
    private var ultimoAviso: Int? = null
    private var ultimaLista: Triple<String?, Int, String>? = null
    private val seleccion = linkedMapOf<Long, BigDecimal>()
    private var audio: SoundPool? = null
    private var errorId = 0
    private var pistaLista = false

    private val escaner = registerForActivityResult(ScanContract()) { lectura ->
        lectura.contents?.let { codigo ->
            val caja = api ?: return@let
            if (usuario == null || pendiente() != null) return@let
            ejecutar({ caja.sugerencias(codigo, exacta = true).firstOrNull() }) { encontrada ->
                if (encontrada == null) mostrar("Producto no encontrado.", true) else elegir(encontrada)
            }
        }
    }

    private val refresco = object : Runnable {
        override fun run() {
            if (usuario != null && !ocupado) cargarVentas()
            reloj.postDelayed(this, 1500)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        direccion = preferencias.getString("servidor", "").orEmpty()
        instalaLan = preferencias.getString("servidor_lan_id", null)
        nombreServidor = preferencias.getString("servidor_lan_nombre", null)
        if (direccion.isNotEmpty()) api = runCatching { CajaApi(direccion) }.getOrNull()
        audio = SoundPool.Builder().setMaxStreams(2).setAudioAttributes(
            AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ASSISTANCE_SONIFICATION).build()
        ).build().also { pool ->
            pool.setOnLoadCompleteListener { _, _, estado -> pistaLista = estado == 0 }
            errorId = pool.load(this, R.raw.error_caja, 1)
        }
        acceso()
    }

    override fun onStart() {
        super.onStart()
        reloj.post(refresco)
        marcarBloqueo?.run()
        if (usuario == null && instalaLan != null && dialogoBusqueda == null) buscarServidor(recordado = true)
    }

    override fun onStop() {
        reloj.removeCallbacks(refresco)
        marcarBloqueo?.let(reloj::removeCallbacks)
        dialogoBusqueda?.dismiss()
        descubrimiento.detener()
        super.onStop()
    }

    override fun onDestroy() {
        reloj.removeCallbacksAndMessages(null)
        red.shutdownNow()
        busquedas.shutdownNow()
        descubrimiento.cerrar()
        audio?.release()
        super.onDestroy()
    }

    private fun estructura(titulo: String, scroll: Boolean = false) {
        marcarBloqueo?.let(reloj::removeCallbacks)
        marcarBloqueo = null
        raiz = columna(0)
        val base = if (scroll) ScrollView(this).apply {
            isFillViewport = true
            addView(raiz)
        } else raiz
        base.setBackgroundColor(estilo.fondo)
        base.setOnApplyWindowInsetsListener { vista, insets ->
            if (Build.VERSION.SDK_INT >= 30) {
                val borde = insets.getInsets(WindowInsets.Type.systemBars() or WindowInsets.Type.displayCutout() or WindowInsets.Type.ime())
                vista.setPadding(dp(16) + borde.left, dp(12) + borde.top, dp(16) + borde.right, dp(10) + borde.bottom)
            } else {
                @Suppress("DEPRECATION")
                vista.setPadding(dp(16), dp(12) + insets.systemWindowInsetTop, dp(16), dp(10) + insets.systemWindowInsetBottom)
            }
            insets
        }
        setContentView(base)
        base.requestApplyInsets()

        val cabecera = LinearLayout(this).apply {
            gravity = Gravity.CENTER_VERTICAL
            background = estilo.forma(0xff142c3c.toInt(), 18)
            setPadding(dp(12), dp(12), dp(12), dp(12))
        }
        cabecera.addView(ImageView(this).apply { setImageResource(R.drawable.ic_caja_marca) },
            LinearLayout.LayoutParams(dp(30), dp(30)).apply { marginEnd = dp(10) })
        cabecera.addView(estilo.texto(titulo, 20, estilo.superficie, fuerte = true).apply {
            isAccessibilityHeading = true
        }, LinearLayout.LayoutParams(0, -2, 1f))
        cabecera.addView(boton("Servidor") { buscarServidor() })
        raiz.addView(cabecera, margen(inferior = 10))
        mensaje = estilo.texto("", 14).apply {
            visibility = View.GONE
            accessibilityLiveRegion = View.ACCESSIBILITY_LIVE_REGION_POLITE
            setPadding(dp(12), dp(9), dp(12), dp(9))
        }
        raiz.addView(mensaje, margen(inferior = 8))
    }

    private fun elegirServidor(nueva: String, descubierto: ServidorLan? = null, redibujar: Boolean = true) {
        val id = descubierto?.id
        if (direccion == nueva && instalaLan == id) {
            if (descubierto != null && nombreServidor != descubierto.nombre) {
                nombreServidor = descubierto.nombre
                preferencias.edit().putString("servidor_lan_nombre", nombreServidor).apply()
                if (usuario == null && redibujar) acceso()
            }
            return
        }
        val anterior = api
        if (usuario != null && anterior != null) red.execute { runCatching { anterior.salir() } }
        val cambios = preferencias.edit().putString("servidor", nueva)
            .putString("servidor_lan_id", id).putString("servidor_lan_nombre", descubierto?.nombre)
        if (id != null && instalaLan == null && direccion == nueva) {
            val prefijo = "operacion:$direccion:"
            preferencias.all.filterKeys { it.startsWith(prefijo) }.forEach { (clave, valor) ->
                val destino = "operacion:lan:$id:" + clave.removePrefix(prefijo)
                if (valor is String && !preferencias.contains(destino)) cambios.putString(destino, valor).remove(clave)
            }
        }
        cambios.apply()
        usuario = null
        intentos = null
        api = CajaApi(nueva)
        direccion = nueva
        instalaLan = id
        nombreServidor = descubierto?.nombre
        if (redibujar) acceso() else marcarBloqueo?.run()
    }

    private fun buscarServidor(recordado: Boolean = false) {
        if (ocupado || isFinishing) return
        if (recordado) {
            val esperado = instalaLan ?: return
            descubrimiento.iniciar({ servidor ->
                if (!ocupado && usuario == null && dialogoBusqueda == null && servidor.id == esperado) {
                    descubrimiento.detener()
                    elegirServidor(servidor.direccion, servidor, redibujar = false)
                }
            }, {})
            return
        }
        if (dialogoBusqueda != null) return
        val panel = columna(20)
        val estado = estilo.texto("Buscando cajas en la red local…", 15, estilo.secundaria)
        estado.accessibilityLiveRegion = View.ACCESSIBILITY_LIVE_REGION_POLITE
        val opciones = columna(0)
        panel.addView(estado, margen(inferior = 10))
        panel.addView(ScrollView(this).apply {
            addView(opciones)
            isFillViewport = false
        }, LinearLayout.LayoutParams(-1, dp(180)))
        val dialogo = AlertDialog.Builder(this).setTitle("Buscar servidor").setView(panel)
            .setNeutralButton("Ingresar dirección", null)
            .setNegativeButton("Cerrar", null)
            .setPositiveButton("Buscar de nuevo", null).create()
        dialogoBusqueda = dialogo
        dialogo.setOnDismissListener {
            dialogoBusqueda = null
            descubrimiento.detener()
        }
        fun buscar() {
            estado.text = "Buscando cajas en la red local…"
            opciones.removeAllViews()
            descubrimiento.iniciar({ servidor ->
                estado.text = "Elige la caja a la que quieres conectarte."
                opciones.addView(boton("${servidor.nombre} · " + servidor.direccion.removePrefix("http://").trimEnd('/'),
                    icono = R.drawable.ic_caja_red) {
                    dialogo.dismiss()
                    elegirServidor(servidor.direccion, servidor)
                    mostrar("Servidor seleccionado: ${servidor.nombre}")
                }, margen(inferior = 6))
            }, {
                if (opciones.childCount == 0) estado.text =
                    "No se encontraron cajas. Comprueba que el teléfono y el servidor estén en la misma red."
            })
        }
        dialogo.show()
        dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener { buscar() }
        dialogo.getButton(AlertDialog.BUTTON_NEUTRAL).setOnClickListener {
            dialogo.dismiss()
            configurarDireccion()
        }
        buscar()
    }

    private fun configurarDireccion() {
        val campo = entrada("IP o URL del servidor").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI
            setText(direccion)
        }
        val panel = columna(20).apply { addView(campo) }
        val dialogo = AlertDialog.Builder(this).setTitle("Dirección del servidor").setView(panel)
            .setNegativeButton("Cancelar", null).setPositiveButton("Guardar", null).create()
        dialogo.setOnShowListener {
            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val nueva = try { direccionCaja(campo.text.toString()) } catch (e: IllegalArgumentException) {
                    campo.error = e.message
                    return@setOnClickListener
                }
                dialogo.dismiss()
                if (direccion != nueva) elegirServidor(nueva)
                mostrar("Servidor guardado.")
            }
        }
        dialogo.show()
    }

    private fun acceso() {
        estructura("Tienda · Caja", scroll = true)
        val conexion = estilo.panel(14, 16)
        conexion.addView(estilo.texto(nombreServidor ?: if (direccion.isBlank()) "Selecciona el servidor" else "Servidor guardado", 17, fuerte = true))
        val detalle = when {
            direccion.isBlank() -> "Conecta el teléfono a la red de la tienda."
            instalaLan != null -> "Busca esta caja en la red al abrir la app."
            else -> direccion.removePrefix("http://").trimEnd('/')
        }
        conexion.addView(estilo.texto(detalle, 14, estilo.secundaria), margen(superior = 4, inferior = 10))
        conexion.addView(boton("Buscar servidor", principal = direccion.isBlank(), icono = R.drawable.ic_caja_red) { buscarServidor() })
        raiz.addView(conexion, margen(inferior = 12))

        val formulario = estilo.panel(16, 16)
        formulario.addView(estilo.texto("Iniciar sesión", 24, fuerte = true).apply {
            isAccessibilityHeading = true
        }, margen(inferior = 12))
        val nombre = entrada("Usuario").apply { setAutofillHints(View.AUTOFILL_HINT_USERNAME) }
        val clave = entrada("Contraseña").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
            setAutofillHints(View.AUTOFILL_HINT_PASSWORD)
            typeface = android.graphics.Typeface.DEFAULT
        }
        formulario.addView(nombre, margen(inferior = 10))
        formulario.addView(clave)
        formulario.addView(CheckBox(this).apply {
            text = "Mostrar contraseña"
            setTextColor(estilo.tinta)
            minHeight = dp(48)
            setOnCheckedChangeListener { _, marcada ->
                val posicion = clave.selectionEnd
                clave.transformationMethod = if (marcada) null else PasswordTransformationMethod.getInstance()
                clave.setSelection(posicion.coerceIn(0, clave.length()))
            }
        })
        val estado = estilo.texto("", 14, estilo.aviso).apply {
            setPadding(dp(10), dp(8), dp(10), dp(8))
            background = estilo.forma(estilo.avisoFondo, 10)
            visibility = View.GONE
        }
        formulario.addView(estado, margen(inferior = 10))
        val entrar = boton("Iniciar sesión", principal = true) {
            val caja = api ?: return@boton buscarServidor()
            val login = nombre.text.toString().trim()
            val password = clave.text.toString()
            if (login.isBlank() || password.isEmpty()) return@boton mostrar("Completa el usuario y la contraseña.", true)
            val destino = direccion
            val id = instalaLan
            ejecutar({
                if (id != null && !comprobarServidorLan(destino, id)) {
                    throw IllegalStateException("La caja guardada no responde. Usa Buscar servidor para verificar su dirección.")
                }
                caja.iniciar(login, password)
            }, finalizado = {
                marcarBloqueo?.run()
            }, fallo = { error ->
                if (error is FalloApi && error.estado == 401 && error.limite > 0) {
                    intentos = Intentos(login, error.intentos, error.limite, SystemClock.elapsedRealtime() + error.espera * 1000L)
                }
                informar(error)
            }) {
                clave.text.clear()
                intentos = null
                usuario = it
                pagina = 1
                fecha = null
                ultimoAviso = null
                seleccion.clear()
                pantallaCaja()
                cargarVentas()
            }
        }
        formulario.addView(entrar)
        raiz.addView(formulario)
        marcarBloqueo = object : Runnable {
            override fun run() {
                reloj.removeCallbacks(this)
                val actual = intentos?.takeIf { it.usuario.equals(nombre.text.toString().trim(), ignoreCase = true) }
                val segundos = actual?.let { ((it.hasta - SystemClock.elapsedRealtime() + 999) / 1000).coerceAtLeast(0) } ?: 0
                estado.visibility = if (actual != null) View.VISIBLE else View.GONE
                estado.text = when {
                    actual == null -> ""
                    segundos > 0 -> "Intentos en esta sesión: ${actual.cantidad} de ${actual.limite}. Espera sugerida: ${segundos / 60} min ${segundos % 60} s."
                    actual.cantidad >= actual.limite -> "Ya puedes volver a intentar."
                    else -> "Intentos fallidos en esta sesión: ${actual.cantidad} de ${actual.limite}."
                }
                entrar.isEnabled = !ocupado
                if (segundos > 0) reloj.postDelayed(this, 1000)
            }
        }
        nombre.doAfterTextChanged { marcarBloqueo?.run() }
        marcarBloqueo?.run()
    }

    private fun pantallaCaja() {
        estructura("Ventas individuales")
        ultimaLista = null
        val barra = LinearLayout(this).apply { gravity = Gravity.CENTER_VERTICAL }
        barra.addView(estilo.texto(usuario?.optString("nombre_usuario").orEmpty(), 14, estilo.secundaria, fuerte = true),
            LinearLayout.LayoutParams(0, -2, 1f))
        barra.addView(boton("Cerrar sesión") {
            val caja = api ?: return@boton
            ejecutar({ caja.salir() }) {
                usuario = null
                acceso()
            }
        })
        raiz.addView(barra, margen(inferior = 8))

        buscador = entrada("Producto, presentación o código")
        buscador.isSingleLine = true
        buscador.imeOptions = android.view.inputmethod.EditorInfo.IME_ACTION_SEARCH
        buscador.doAfterTextChanged { texto ->
            val version = ++busquedaActual
            val q = texto.toString().trim()
            resultados.removeAllViews()
            if (q.isNotEmpty()) reloj.postDelayed({ if (version == busquedaActual) buscar(q, version) }, 250)
        }
        buscador.setOnEditorActionListener { _, accion, _ ->
            if (accion != android.view.inputmethod.EditorInfo.IME_ACTION_SEARCH) false
            else {
                buscar(buscador.text.toString().trim(), ++busquedaActual, primero = true)
                true
            }
        }
        val controles = estilo.panel(10, 16)
        controles.addView(buscador, margen(inferior = 8))
        val acciones = LinearLayout(this).apply { gravity = Gravity.CENTER_VERTICAL }
        acciones.addView(boton("Escanear", principal = true, icono = R.drawable.ic_caja_scan) {
            if (ocupado || pendiente() != null) return@boton mostrar("Resuelve primero la operación pendiente.")
            escaner.launch(ScanOptions().setDesiredBarcodeFormats(ScanOptions.ONE_D_CODE_TYPES)
                .setCaptureActivity(EscanerCajaActivity::class.java)
                .setPrompt("Centra el código de barras dentro del recuadro")
                .setBeepEnabled(false).setOrientationLocked(false))
        }, LinearLayout.LayoutParams(0, -2, 1f))
        acciones.addView(boton("Fecha") { elegirFecha() }, LinearLayout.LayoutParams(-2, -2).apply { marginStart = dp(6) })
        acciones.addView(boton("Hoy") { cambiarFecha(null) }, LinearLayout.LayoutParams(-2, -2).apply { marginStart = dp(6) })
        controles.addView(acciones)
        raiz.addView(controles, margen(inferior = 8))

        botonReintento = boton("Reintentar operación") { pendiente()?.let { enviar(it) } }
        raiz.addView(botonReintento, margen(inferior = 6))
        botonReintento.visibility = if (pendiente() == null) View.GONE else View.VISIBLE

        val scroll = ScrollView(this).apply { isFillViewport = false }
        val contenido = columna(0)
        resultados = columna(0)
        filas = columna(0)
        contenido.addView(resultados)
        contenido.addView(filas)
        scroll.addView(contenido)
        raiz.addView(scroll, LinearLayout.LayoutParams(-1, 0, 1f))

        val navegacion = LinearLayout(this).apply { gravity = Gravity.CENTER_VERTICAL }
        anterior = boton("Anterior") { if (pagina > 1 && !consultando) { pagina--; cargarVentas() } }
        siguiente = boton("Siguiente") { if (pagina < ultimaPagina && !consultando) { pagina++; cargarVentas() } }
        navegacion.addView(anterior)
        indicadorPagina = estilo.texto("Página 1", 14, estilo.secundaria).apply { gravity = Gravity.CENTER }
        navegacion.addView(indicadorPagina, LinearLayout.LayoutParams(0, -2, 1f))
        navegacion.addView(siguiente)
        anterior.isEnabled = false
        siguiente.isEnabled = false
        raiz.addView(navegacion, margen(superior = 4))
        barraPago = LinearLayout(this).apply {
            gravity = Gravity.CENTER_VERTICAL
            background = estilo.forma(estilo.claro, 14, estilo.borde)
            setPadding(dp(10), dp(8), dp(8), dp(8))
        }
        estadoSeleccion = estilo.texto("", 15, estilo.marca, fuerte = true)
        barraPago.addView(estadoSeleccion, LinearLayout.LayoutParams(0, -2, 1f))
        botonPago = boton("Pago recibido", principal = true) { pagar() }
        barraPago.addView(botonPago)
        raiz.addView(barraPago, margen(superior = 6))
        seleccionActual()
    }

    private fun buscar(consulta: String, version: Int, primero: Boolean = false) {
        val caja = api ?: return
        if (consulta.isBlank() || usuario == null || pendiente() != null) return
        busquedas.execute {
            val coincidencias = runCatching { caja.sugerencias(consulta) }
            runOnUiThread {
                if (isDestroyed || version != busquedaActual || caja !== api || usuario == null) return@runOnUiThread
                resultados.removeAllViews()
                coincidencias.onSuccess { opciones ->
                    if (opciones.isEmpty()) {
                        resultados.addView(texto("Sin coincidencias", 15))
                        if (primero) mostrar("Producto no encontrado.", true)
                    } else if (primero && !ocupado) {
                        elegir(opciones.first())
                    } else opciones.forEach { item ->
                        resultados.addView(boton(item.sugerencia) { if (!ocupado) elegir(item) })
                    }
                }.onFailure { informar(it) }
            }
        }
    }

    private fun elegir(item: Presentacion) {
        if (ocupado || pendiente() != null) return
        buscador.text.clear()
        if (!item.fraccionable) {
            vender(item, "1", null)
            return
        }
        val formulario = columna(18)
        val cantidad = entrada("Cantidad").apply {
            inputType = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL
        }
        val comprobante = Spinner(this)
        comprobante.adapter = ArrayAdapter(this, android.R.layout.simple_spinner_dropdown_item,
            listOf("Comprobante por confirmar", "Solicitó comprobante", "Sin solicitud de comprobante"))
        formulario.addView(cantidad)
        formulario.addView(comprobante)
        val dialogo = AlertDialog.Builder(this).setTitle(item.toString()).setView(formulario)
            .setNegativeButton("Cancelar", null).setPositiveButton("Registrar", null).create()
        dialogo.setOnShowListener {
            cantidad.requestFocus()
            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val valor = cantidad.text.toString().trim().replace(',', '.')
                if (!Regex("[0-9]{1,6}(\\.[0-9]{1,3})?").matches(valor) || valor.toBigDecimal().signum() <= 0) {
                    cantidad.error = "Usa una cantidad mayor a cero, con hasta tres decimales."
                    return@setOnClickListener
                }
                dialogo.dismiss()
                vender(item, valor, when (comprobante.selectedItemPosition) { 1 -> true; 2 -> false; else -> null })
            }
        }
        dialogo.show()
    }

    private fun vender(item: Presentacion, cantidad: String, comprobante: Boolean?) {
        guardarYEnviar("alta", "ventas-individuales", JSONObject().put("presentacion", item.id).put("cantidad", cantidad)
            .put("solicita_comprobante", comprobante ?: JSONObject.NULL).put("solicitud_id", UUID.randomUUID().toString()))
    }

    private fun elegirFecha() {
        val dia = fecha?.let(LocalDate::parse) ?: LocalDate.now()
        DatePickerDialog(this, { _, anio, mes, fechaDia -> cambiarFecha(LocalDate.of(anio, mes + 1, fechaDia).toString()) },
            dia.year, dia.monthValue - 1, dia.dayOfMonth).show()
    }

    private fun cambiarFecha(nueva: String?) {
        fecha = nueva
        pagina = 1
        seleccion.clear()
        ultimaLista = null
        seleccionActual()
        cargarVentas()
    }

    private fun cargarVentas() {
        val caja = api ?: return
        if (usuario == null || consultando) return
        val dia = fecha
        val numero = pagina
        consultando = true
        red.execute {
            val respuesta = runCatching { caja.get("ventas-individuales", dia, numero) }
            runOnUiThread {
                consultando = false
                if (isDestroyed || caja !== api || usuario == null) return@runOnUiThread
                if (dia != fecha || numero != pagina) { cargarVentas(); return@runOnUiThread }
                respuesta.onSuccess(::dibujarVentas).onFailure { informar(it) }
            }
        }
    }

    private fun dibujarVentas(datos: JSONObject) {
        val lista = datos.getJSONArray("data")
        if (datos.optInt("aviso_usb") > 0 && datos.optInt("aviso_usb") != ultimoAviso && hasWindowFocus()) {
            ultimoAviso = datos.optInt("aviso_usb")
            mostrar("Producto no encontrado.", true)
        }
        val vista = Triple(fecha, pagina, datos.optInt("last_page", 1).toString() + ":" + lista.toString())
        if (vista == ultimaLista) return
        ultimaLista = vista
        filas.removeAllViews()
        filas.addView(estilo.texto(fecha?.let { "Ventas del $it" } ?: "Ventas de hoy", 19, fuerte = true),
            margen(superior = 5, inferior = 7))
        if (lista.length() == 0) {
            filas.addView(estilo.panel(14, 14).apply {
                addView(estilo.texto("Sin ventas para mostrar.", 15, estilo.secundaria))
            })
        }
        for (i in 0 until lista.length()) {
            val venta = Venta(lista.getJSONObject(i))
            if (!venta.seleccionable) seleccion.remove(venta.id)
            val marcada = seleccion.containsKey(venta.id)
            val fila = estilo.panel(12, 14).apply {
                if (marcada) background = estilo.forma(estilo.claro, 14, estilo.marca)
            }
            val cabecera = LinearLayout(this).apply { gravity = Gravity.CENTER_VERTICAL }
            if (venta.seleccionable) cabecera.addView(CheckBox(this).apply {
                contentDescription = "Seleccionar ${venta.producto}, venta ${venta.id}"
                isChecked = marcada
                setOnCheckedChangeListener { _, elegida ->
                    if (elegida) seleccion[venta.id] = venta.importe.toBigDecimal() else seleccion.remove(venta.id)
                    fila.background = estilo.forma(if (elegida) estilo.claro else estilo.superficie,
                        14, if (elegida) estilo.marca else estilo.borde)
                    seleccionActual()
                }
                fila.setOnClickListener { toggle() }
            })
            cabecera.addView(estilo.texto(venta.producto, 16, fuerte = true), LinearLayout.LayoutParams(0, -2, 1f))
            cabecera.addView(estilo.texto("S/ ${venta.importe}", 17, fuerte = true).apply {
                setPadding(dp(8), 0, 0, 0)
            })
            fila.addView(cabecera)
            val detalle = LinearLayout(this).apply { gravity = Gravity.CENTER_VERTICAL }
            detalle.addView(estilo.texto("${venta.hora} · Cant. ${venta.cantidad}", 13, estilo.secundaria),
                LinearLayout.LayoutParams(0, -2, 1f))
            val rotulo = when {
                venta.anulada -> "Anulada"
                venta.cobrada -> "Cobrada"
                else -> "Pendiente"
            }
            val color = when {
                venta.anulada -> estilo.peligro
                venta.cobrada -> estilo.marca
                else -> estilo.aviso
            }
            detalle.addView(estilo.texto(rotulo, 13, color, fuerte = true).apply {
                setPadding(dp(8), dp(4), dp(8), dp(4))
                background = estilo.forma(when {
                    venta.anulada -> estilo.peligroFondo
                    venta.cobrada -> estilo.claro
                    else -> estilo.avisoFondo
                }, 12)
            })
            fila.addView(detalle, margen(superior = 5))
            if (venta.anulable && usuario?.optInt("rol") == 1) fila.addView(boton("Anular") { anular(venta) },
                LinearLayout.LayoutParams(-2, -2).apply { gravity = Gravity.END; topMargin = dp(6) })
            filas.addView(fila, margen(inferior = 8))
        }
        ultimaPagina = datos.optInt("last_page", 1)
        indicadorPagina.text = "Página $pagina de $ultimaPagina"
        anterior.isEnabled = pagina > 1
        siguiente.isEnabled = pagina < ultimaPagina
        navegacionVisible(ultimaPagina > 1)
        seleccionActual()
    }

    private fun navegacionVisible(visible: Boolean) {
        (indicadorPagina.parent as View).visibility = if (visible) View.VISIBLE else View.GONE
    }

    private fun seleccionActual() {
        val total = seleccion.values.fold(BigDecimal.ZERO, BigDecimal::add)
        estadoSeleccion.text = "${seleccion.size} seleccionadas · S/ $total"
        barraPago.visibility = if (seleccion.isEmpty()) View.GONE else View.VISIBLE
        botonPago.isEnabled = seleccion.isNotEmpty() && pendiente() == null
    }

    private fun pagar() {
        if (seleccion.isEmpty() || pendiente() != null || ocupado) return
        val ids = JSONArray(seleccion.keys.toList())
        AlertDialog.Builder(this).setTitle("Pago recibido").setMessage(estadoSeleccion.text)
            .setNegativeButton("Cancelar", null).setPositiveButton("Confirmar efectivo") { _, _ ->
                guardarYEnviar("cobro", "ventas-individuales/cobros",
                    JSONObject().put("ventas", ids).put("solicitud_id", UUID.randomUUID().toString()))
            }.show()
    }

    private fun anular(venta: Venta) {
        if (ocupado || pendiente() != null) return
        val formulario = columna(18)
        val motivos = mutableListOf("Producto en mal estado", "Producto equivocado", "Digitación incorrecta")
        if (!venta.cobrada) motivos.add("No pagó")
        motivos.add("Otro motivo")
        val selector = Spinner(this).apply { adapter = ArrayAdapter(this@MainActivity, android.R.layout.simple_spinner_dropdown_item, motivos) }
        formulario.addView(selector)
        val detalle = entrada("Detalle si eliges Otro motivo").apply {
            filters = arrayOf(android.text.InputFilter.LengthFilter(255))
        }
        formulario.addView(detalle)
        val reembolso = CheckBox(this).apply { text = "Confirmo la devolución de S/ ${venta.totalAnulacion} en efectivo." }
        if (venta.cobrada) formulario.addView(reembolso)
        val dialogo = AlertDialog.Builder(this).setTitle(
            if (venta.lineasAnulacion > 1) "Anular ${venta.lineasAnulacion} líneas del cobro" else "Anular venta #${venta.id}"
        ).setView(formulario).setNegativeButton("Cerrar", null).setPositiveButton("Anular", null).create()
        dialogo.setOnShowListener {
            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val elegido = motivos[selector.selectedItemPosition]
                val motivo = if (elegido == "Otro motivo") detalle.text.toString().trim() else elegido
                if (motivo.isBlank()) { detalle.error = "Describe el motivo."; return@setOnClickListener }
                if (venta.cobrada && !reembolso.isChecked) { reembolso.error = "Confirma la devolución completa."; return@setOnClickListener }
                val datos = JSONObject().put("motivo", motivo)
                if (venta.cobrada) datos.put("reembolso_confirmado", true)
                dialogo.dismiss()
                guardarYEnviar("anulacion", "ventas-individuales/${venta.id}/anulacion", datos)
            }
        }
        dialogo.show()
    }

    private fun clavePendiente(): String {
        val destino = instalaLan?.let { "lan:$it" } ?: direccion
        return "operacion:$destino:${usuario?.optInt("id")}"
    }
    private fun pendiente(): JSONObject? = if (usuario == null) null else
        preferencias.getString(clavePendiente(), null)?.let(::JSONObject)

    private fun guardarYEnviar(tipo: String, ruta: String, datos: JSONObject) {
        if (ocupado || pendiente() != null) return
        val solicitud = JSONObject().put("tipo", tipo).put("ruta", ruta).put("datos", datos)
        if (!preferencias.edit().putString(clavePendiente(), solicitud.toString()).commit()) {
            mostrar("No se pudo guardar el reintento de forma local.", true)
            return
        }
        botonReintento.visibility = View.VISIBLE
        seleccionActual()
        enviar(solicitud)
    }

    private fun enviar(solicitud: JSONObject) {
        val caja = api ?: return
        val clave = clavePendiente()
        ejecutar({
            try {
                val resultado = caja.post(solicitud.getString("ruta"), solicitud.getJSONObject("datos"))
                preferencias.edit().remove(clave).commit()
                resultado
            } catch (fallo: FalloApi) {
                if (fallo.estado in listOf(403, 404, 409, 422)) preferencias.edit().remove(clave).commit()
                throw fallo
            }
        }, finalizado = {
            if (usuario != null) {
                botonReintento.visibility = if (pendiente() != null) View.VISIBLE else View.GONE
                seleccionActual()
            }
        }) { respuesta ->
            when (solicitud.getString("tipo")) {
                "alta" -> {
                    fecha = null
                    pagina = 1
                    buscador.requestFocus()
                    mostrar("Venta registrada · S/ ${respuesta.optString("importe")}" +
                        if (respuesta.optBoolean("advertencia_stock")) " · Stock negativo" else "")
                }
                "cobro" -> {
                    seleccion.clear()
                    ultimaLista = null
                    seleccionActual()
                    mostrar("Pago recibido · S/ ${respuesta.optString("total")}")
                }
                else -> mostrar("Anulación registrada.")
            }
            cargarVentas()
        }
    }

    private fun <T> ejecutar(accion: () -> T, finalizado: () -> Unit = {}, fallo: (Throwable) -> Unit = ::informar, listo: (T) -> Unit) {
        if (ocupado) return
        ocupado = true
        red.execute {
            val resultado = runCatching(accion)
            runOnUiThread {
                if (isDestroyed) return@runOnUiThread
                ocupado = false
                resultado.onSuccess(listo).onFailure(fallo)
                finalizado()
            }
        }
    }

    private fun informar(error: Throwable) {
        if (error is FalloApi && error.estado in listOf(401, 419) && usuario != null) {
            usuario = null
            busquedaActual++
            api = CajaApi(direccion)
            acceso()
            mostrar("Vuelve a iniciar sesión. Las operaciones pendientes se conservan.", true)
        } else {
            val texto = if (error is java.io.IOException) "No hay conexión con el servidor. Revisa la red y la dirección." else
                error.message ?: "No se pudo completar la operación."
            mostrar(texto, true)
        }
    }

    private fun mostrar(texto: String, fallo: Boolean = false) {
        mensaje.text = texto
        mensaje.visibility = View.VISIBLE
        mensaje.setTextColor(if (fallo) estilo.peligro else estilo.marca)
        mensaje.background = estilo.forma(if (fallo) estilo.peligroFondo else estilo.claro, 12)
        if (fallo && pistaLista) audio?.play(errorId, 1f, 1f, 0, 0, 1f)
    }

    private fun dp(valor: Int) = estilo.dp(valor)
    private fun columna(padding: Int) = estilo.panel(padding)
    private fun texto(contenido: String, tamano: Int) = estilo.texto(contenido, tamano)
    private fun entrada(etiqueta: String) = estilo.entrada(etiqueta)
    private fun boton(etiqueta: String, principal: Boolean = false, icono: Int? = null, accion: () -> Unit) =
        estilo.boton(etiqueta, principal, icono, accion)

    private fun margen(superior: Int = 0, inferior: Int = 0) = LinearLayout.LayoutParams(-1, -2).apply {
        topMargin = dp(superior)
        bottomMargin = dp(inferior)
    }
}
