package pe.tienda.caja

import android.graphics.Color
import android.view.Gravity
import android.view.ViewGroup.LayoutParams.MATCH_PARENT
import android.view.ViewGroup.LayoutParams.WRAP_CONTENT
import android.widget.Button
import android.widget.LinearLayout
import com.journeyapps.barcodescanner.CaptureActivity
import com.journeyapps.barcodescanner.DecoratedBarcodeView
import com.journeyapps.barcodescanner.Size

class EscanerCajaActivity : CaptureActivity() {
    override fun initializeContent(): DecoratedBarcodeView {
        val densidad = resources.displayMetrics.density
        val ancho = (resources.configuration.screenWidthDp * densidad).toInt()
        val alto = (resources.configuration.screenHeightDp * densidad).toInt()
        val vista = DecoratedBarcodeView(this)
        vista.barcodeView.framingRectSize = Size(ancho / 2, (ancho / 6).coerceAtMost(alto / 5))

        val contenido = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            setBackgroundColor(Color.BLACK)
            addView(vista, LinearLayout.LayoutParams(MATCH_PARENT, minOf(ancho * 3 / 4, alto / 2)))
            addView(Button(context).apply {
                text = getString(android.R.string.cancel)
                setOnClickListener { finish() }
            }, LinearLayout.LayoutParams(WRAP_CONTENT, WRAP_CONTENT))
        }
        setContentView(contenido)
        return vista
    }
}
