package pe.tienda.caja

import android.app.AlertDialog
import android.app.DatePickerDialog
import android.content.res.ColorStateList
import android.graphics.Color
import android.media.AudioAttributes
import android.media.SoundPool
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.text.InputType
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
    }

    override fun onStop() {
        reloj.removeCallbacks(refresco)
        super.onStop()
    }

    override fun onDestroy() {
        reloj.removeCallbacksAndMessages(null)
        red.shutdownNow()
        busquedas.shutdownNow()
        audio?.release()
        super.onDestroy()
    }

    private fun estructura(titulo: String) {
        raiz = columna(16).apply { setBackgroundColor(Color.rgb(248, 250, 250)) }
        raiz.setOnApplyWindowInsetsListener { vista, insets ->
            if (Build.VERSION.SDK_INT >= 30) {
                val borde = insets.getInsets(WindowInsets.Type.systemBars() or WindowInsets.Type.displayCutout() or WindowInsets.Type.ime())
                vista.setPadding(dp(16) + borde.left, dp(12) + borde.top, dp(16) + borde.right, dp(12) + borde.bottom)
            } else {
                @Suppress("DEPRECATION")
                vista.setPadding(dp(16), dp(12) + insets.systemWindowInsetTop, dp(16), dp(12) + insets.systemWindowInsetBottom)
            }
            insets
        }
        setContentView(raiz)
        val cabecera = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        cabecera.addView(texto(titulo, 21), LinearLayout.LayoutParams(0, -2, 1f))
        cabecera.addView(boton("Servidor") { configurarServidor() })
        raiz.addView(cabecera)
        mensaje = texto("", 15)
        raiz.addView(mensaje)
    }

    private fun configurarServidor() {
        if (ocupado) return
        val campo = entrada("IP o URL del servidor").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI
            setText(direccion)
        }
        val dialogo = AlertDialog.Builder(this).setTitle("Servidor de caja").setView(campo)
            .setNegativeButton("Cancelar", null).setPositiveButton("Guardar", null).create()
        dialogo.setOnShowListener {
            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val nueva = try { direccionCaja(campo.text.toString()) } catch (e: IllegalArgumentException) {
                    campo.error = e.message
                    return@setOnClickListener
                }
                if (direccion != nueva) {
                    val anterior = api
                    if (usuario != null && anterior != null) red.execute { runCatching { anterior.salir() } }
                    usuario = null
                    api = CajaApi(nueva)
                    direccion = nueva
                    preferencias.edit().putString("servidor", nueva).apply()
                }
                dialogo.dismiss()
                if (usuario == null) acceso()
                mostrar("Servidor guardado.")
            }
        }
        dialogo.show()
    }

    private fun acceso() {
        estructura("Tienda · Caja")
        raiz.addView(texto(if (direccion.isBlank()) "Configura la dirección del servidor." else direccion, 14))
        val nombre = entrada("Usuario")
        val clave = entrada("Contraseña").apply {
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD
        }
        raiz.addView(nombre)
        raiz.addView(clave)
        raiz.addView(boton("Iniciar sesión") {
            val caja = api ?: return@boton configurarServidor()
            val login = nombre.text.toString().trim()
            val password = clave.text.toString()
            if (login.isBlank() || password.isEmpty()) return@boton mostrar("Completa el usuario y la contraseña.", true)
            ejecutar({ caja.iniciar(login, password) }) {
                clave.text.clear()
                usuario = it
                pagina = 1
                fecha = null
                ultimoAviso = null
                seleccion.clear()
                pantallaCaja()
                cargarVentas()
            }
        })
    }

    private fun pantallaCaja() {
        estructura("Ventas individuales")
        val barra = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        barra.addView(texto(usuario?.optString("nombre_usuario").orEmpty(), 15), LinearLayout.LayoutParams(0, -2, 1f))
        barra.addView(boton("Cerrar sesión") {
            val caja = api ?: return@boton
            ejecutar({ caja.salir() }) {
                usuario = null
                acceso()
            }
        })
        raiz.addView(barra)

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
        raiz.addView(buscador)
        val acciones = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        acciones.addView(boton("Escanear") {
            if (ocupado || pendiente() != null) return@boton mostrar("Resuelve primero la operación pendiente.")
            escaner.launch(ScanOptions().setDesiredBarcodeFormats(ScanOptions.ONE_D_CODE_TYPES)
                .setCaptureActivity(EscanerCajaActivity::class.java)
                .setPrompt("Centra el código de barras dentro del recuadro")
                .setBeepEnabled(false).setOrientationLocked(false))
        })
        acciones.addView(boton("Fecha") { elegirFecha() })
        acciones.addView(boton("Hoy") { cambiarFecha(null) })
        raiz.addView(acciones)

        botonReintento = boton("Reintentar operación") { pendiente()?.let { enviar(it) } }
        raiz.addView(botonReintento)
        botonReintento.visibility = if (pendiente() == null) View.GONE else View.VISIBLE
        estadoSeleccion = texto("", 15)
        raiz.addView(estadoSeleccion)
        botonPago = boton("Pago recibido") { pagar() }
        raiz.addView(botonPago)
        seleccionActual()

        val scroll = ScrollView(this)
        val contenido = columna(0)
        resultados = columna(0)
        filas = columna(0)
        contenido.addView(resultados)
        contenido.addView(filas)
        scroll.addView(contenido)
        raiz.addView(scroll, LinearLayout.LayoutParams(-1, 0, 1f))

        val navegacion = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        anterior = boton("Anterior") { if (pagina > 1 && !consultando) { pagina--; cargarVentas() } }
        siguiente = boton("Siguiente") { if (pagina < ultimaPagina && !consultando) { pagina++; cargarVentas() } }
        navegacion.addView(anterior)
        navegacion.addView(siguiente)
        raiz.addView(navegacion)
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
                        resultados.addView(boton("$item · S/ ${item.precio}") { if (!ocupado) elegir(item) })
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
        filas.removeAllViews()
        filas.addView(texto(fecha?.let { "Ventas del $it" } ?: "Ventas de hoy", 18))
        if (lista.length() == 0) filas.addView(texto("Sin ventas para mostrar.", 15))
        for (i in 0 until lista.length()) {
            val venta = Venta(lista.getJSONObject(i))
            if (!venta.seleccionable) seleccion.remove(venta.id)
            val fila = columna(8).apply { setBackgroundColor(Color.WHITE) }
            if (venta.seleccionable) fila.addView(CheckBox(this).apply {
                text = venta.texto
                isChecked = seleccion.containsKey(venta.id)
                setOnCheckedChangeListener { _, marcada ->
                    if (marcada) seleccion[venta.id] = venta.importe.toBigDecimal() else seleccion.remove(venta.id)
                    seleccionActual()
                }
            }) else fila.addView(texto(venta.texto, 15))
            if (venta.anulable && usuario?.optInt("rol") == 1) fila.addView(boton("Anular") { anular(venta) })
            filas.addView(fila, LinearLayout.LayoutParams(-1, -2).apply { bottomMargin = dp(6) })
        }
        ultimaPagina = datos.optInt("last_page", 1)
        anterior.isEnabled = pagina > 1
        siguiente.isEnabled = pagina < ultimaPagina
        seleccionActual()
    }

    private fun seleccionActual() {
        val total = seleccion.values.fold(BigDecimal.ZERO, BigDecimal::add)
        estadoSeleccion.text = "${seleccion.size} seleccionadas · S/ $total"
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

    private fun clavePendiente(): String = "operacion:$direccion:${usuario?.optInt("id")}"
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
                "cobro" -> { seleccion.clear(); mostrar("Pago recibido · S/ ${respuesta.optString("total")}") }
                else -> mostrar("Anulación registrada.")
            }
            cargarVentas()
        }
    }

    private fun <T> ejecutar(accion: () -> T, finalizado: () -> Unit = {}, listo: (T) -> Unit) {
        if (ocupado) return
        ocupado = true
        red.execute {
            val resultado = runCatching(accion)
            runOnUiThread {
                if (isDestroyed) return@runOnUiThread
                ocupado = false
                resultado.onSuccess(listo).onFailure { informar(it) }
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
        mensaje.setTextColor(if (fallo) Color.rgb(147, 30, 30) else Color.rgb(16, 75, 65))
        if (fallo && pistaLista) audio?.play(errorId, 1f, 1f, 0, 0, 1f)
    }

    private fun dp(valor: Int) = (valor * resources.displayMetrics.density).toInt()
    private fun columna(padding: Int) = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(dp(padding), dp(padding), dp(padding), dp(padding))
    }
    private fun texto(contenido: String, tamano: Int) = TextView(this).apply {
        text = contenido
        textSize = tamano.toFloat()
        setTextColor(Color.rgb(32, 47, 46))
        setPadding(0, dp(5), 0, dp(5))
    }
    private fun entrada(etiqueta: String) = EditText(this).apply { hint = etiqueta; contentDescription = etiqueta }
    private fun boton(etiqueta: String, accion: () -> Unit) = Button(this).apply {
        text = etiqueta
        isAllCaps = false
        backgroundTintList = ColorStateList.valueOf(Color.rgb(227, 242, 236))
        setTextColor(Color.rgb(19, 64, 51))
        setOnClickListener { accion() }
    }
}
