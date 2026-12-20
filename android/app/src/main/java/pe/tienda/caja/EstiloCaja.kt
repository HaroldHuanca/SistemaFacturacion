package pe.tienda.caja

import android.content.Context
import android.content.res.ColorStateList
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.graphics.drawable.RippleDrawable
import android.view.Gravity
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import kotlin.math.roundToInt

internal class EstiloCaja(private val contexto: Context) {
    val fondo = 0xffedf3f6.toInt()
    val superficie = 0xffffffff.toInt()
    val tinta = 0xff172c3b.toInt()
    val secundaria = 0xff465e6e.toInt()
    val borde = 0xffc4d3dc.toInt()
    val marca = 0xff0d685f.toInt()
    val claro = 0xffe2f4ed.toInt()
    val aviso = 0xff8a4c0b.toInt()
    val avisoFondo = 0xfffff1d6.toInt()
    val peligro = 0xff902633.toInt()
    val peligroFondo = 0xffffeaeb.toInt()

    fun dp(n: Int) = (contexto.resources.displayMetrics.density * n).roundToInt()

    fun forma(color: Int, radio: Int = 14, linea: Int? = null) = GradientDrawable().apply {
        setColor(color)
        cornerRadius = dp(radio).toFloat()
        if (linea != null) setStroke(dp(1), linea)
    }

    fun panel(relleno: Int, separado: Int = 0) = LinearLayout(contexto).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(dp(relleno), dp(relleno), dp(relleno), dp(relleno))
        if (separado > 0) background = forma(superficie, separado, borde)
    }

    fun texto(contenido: String, tamano: Int, color: Int = tinta, fuerte: Boolean = false) = TextView(contexto).apply {
        text = contenido
        textSize = tamano.toFloat()
        setTextColor(color)
        if (fuerte) typeface = Typeface.create("sans-serif-medium", Typeface.NORMAL)
    }

    fun entrada(etiqueta: String) = EditText(contexto).apply {
        hint = etiqueta
        contentDescription = etiqueta
        textSize = 16f
        setHintTextColor(secundaria)
        setTextColor(tinta)
        setSingleLine(true)
        minHeight = dp(50)
        setPadding(dp(13), dp(10), dp(13), dp(10))
        fun actualizar(foco: Boolean) { background = forma(superficie, 12, if (foco) marca else borde) }
        actualizar(false)
        setOnFocusChangeListener { _, enfocado -> actualizar(enfocado) }
    }

    fun boton(etiqueta: String, principal: Boolean = false, icono: Int? = null, accion: () -> Unit) = Button(contexto).apply {
        text = etiqueta
        textSize = 14f
        isAllCaps = false
        gravity = Gravity.CENTER
        typeface = Typeface.create("sans-serif-medium", Typeface.NORMAL)
        minHeight = dp(48)
        minimumHeight = dp(48)
        minWidth = 0
        minimumWidth = 0
        setPadding(dp(10), dp(7), dp(10), dp(7))
        val estados = arrayOf(intArrayOf(-android.R.attr.state_enabled), intArrayOf())
        val colores = intArrayOf(secundaria, if (principal) superficie else marca)
        val fondos = ColorStateList(estados, intArrayOf(0xffe7eef2.toInt(), if (principal) marca else superficie))
        val placa = forma(superficie, 12, if (principal) null else borde).apply { setColor(fondos) }
        backgroundTintList = null
        background = RippleDrawable(ColorStateList.valueOf(0x300d685f), placa, null)
        setTextColor(ColorStateList(estados, colores))
        icono?.let {
            setCompoundDrawablesRelativeWithIntrinsicBounds(it, 0, 0, 0)
            compoundDrawablePadding = dp(5)
            compoundDrawableTintList = textColors
        }
        setOnClickListener { accion() }
    }
}
