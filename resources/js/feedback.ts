import { ref } from 'vue'
import Swal from 'sweetalert2'
import 'sweetalert2/dist/sweetalert2.min.css'

export const sonidoActivo = ref(localStorage.getItem('sonido-caja') !== '0')
let contexto: AudioContext | undefined
let sonidoError: HTMLAudioElement | undefined

export function alternarSonido() {
    sonidoActivo.value = !sonidoActivo.value
    localStorage.setItem('sonido-caja', sonidoActivo.value ? '1' : '0')
    if (sonidoActivo.value) avisoSonoro('success')
}

export function avisoSonoro(tipo: 'success' | 'error') {
    if (!sonidoActivo.value) return
    if (tipo === 'error') {
        sonidoError ??= new Audio('/audio/error-caja.wav?v=2')
        sonidoError.volume = 1
        sonidoError.currentTime = 0
        void sonidoError.play().catch(() => {})
        return
    }
    if (!window.AudioContext) return
    try {
        contexto ??= new AudioContext()
        void contexto.resume().catch(() => {})
        const inicio = contexto.currentTime
        const tono = contexto.createOscillator()
        const volumen = contexto.createGain()
        tono.frequency.setValueAtTime(520, inicio)
        tono.frequency.setValueAtTime(690, inicio + .085)
        volumen.gain.setValueAtTime(.045, inicio)
        volumen.gain.exponentialRampToValueAtTime(.001, inicio + .22)
        tono.connect(volumen).connect(contexto.destination)
        tono.start(inicio)
        tono.stop(inicio + .23)
    } catch {
        // La interfaz conserva los mensajes visuales cuando el audio está bloqueado.
    }
}

export async function confirmar(titulo: string, texto: string, accion = 'Confirmar') {
    const respuesta = await Swal.fire({
        title: titulo, text: texto, icon: 'question', showCancelButton: true,
        confirmButtonText: accion, cancelButtonText: 'Volver', focusCancel: true,
        confirmButtonColor: '#0f766e',
    })
    return respuesta.isConfirmed
}
