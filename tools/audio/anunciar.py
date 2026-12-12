"""Sintetiza importes en paralelo y reproduce cada anuncio en cuanto está listo."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from decimal import Decimal, ROUND_HALF_UP
import json
from pathlib import Path
import subprocess
import sys
import wave

import numpy as np
import onnxruntime
from num2words import num2words
from piper import PiperVoice, SynthesisConfig
from tempfile import TemporaryDirectory
from threading import BoundedSemaphore


def cardinal_masculino(entero):
    texto = num2words(entero, lang="es")
    if texto.endswith("veintiuno"):
        return texto.removesuffix("veintiuno") + "veintiún"
    if texto.endswith("uno"):
        return texto.removesuffix("uno") + "un"
    return texto


def soles(valor):
    centimos = int((Decimal(valor) * 100).quantize(Decimal("1"), rounding=ROUND_HALF_UP))
    entero, resto = divmod(centimos, 100)
    if resto and not entero:
        return "un céntimo" if resto == 1 else f"{cardinal_masculino(resto)} céntimos"
    texto = f"{cardinal_masculino(entero)} {'sol' if entero == 1 else 'soles'}"
    if resto:
        texto += f" con {cardinal_masculino(resto)} {'céntimo' if resto == 1 else 'céntimos'}"
    return texto


def suavizar_bordes(muestras, frecuencia):
    ventana = frecuencia // 50  # 20 ms para distinguir voz de picos breves.
    relleno = (-len(muestras)) % ventana
    bloques = np.pad(muestras.astype(np.float32), (0, relleno)).reshape(-1, ventana)
    rms = np.sqrt(np.mean(bloques ** 2, axis=1))
    activas = rms >= max(140, rms.max(initial=0) * 0.06)
    sostenidas = np.flatnonzero(activas[:-1] & activas[1:])
    if not len(sostenidas):
        return muestras

    margen = frecuencia * 35 // 1000
    inicio = max(0, sostenidas[0] * ventana - margen)
    fin = min(len(muestras), (sostenidas[-1] + 2) * ventana + margen)
    audio = muestras[inicio:fin].copy()
    rampa = min(frecuencia * 8 // 1000, len(audio) // 2)
    if rampa:
        curva = np.linspace(0, 1, rampa)
        audio[:rampa] = audio[:rampa] * curva
        audio[-rampa:] = audio[-rampa:] * curva[::-1]
    return audio


def sintetizar(voz, locutora, archivo, evento):
    texto = soles(evento["precio_venta"])
    if Decimal(evento["cantidad"]) != 1:
        texto = f"Precio unitario: {texto}. Total: {soles(evento['importe'])}"
    fragmentos = list(voz.synthesize(texto + ".", syn_config=SynthesisConfig(speaker_id=locutora)))
    if not fragmentos:
        raise ValueError("La voz no generó audio.")
    frecuencia = fragmentos[0].sample_rate
    muestras = np.concatenate([fragmento.audio_int16_array for fragmento in fragmentos])
    if not len(muestras):
        raise ValueError("La voz no generó muestras.")
    audio = suavizar_bordes(muestras, frecuencia)
    with wave.open(str(archivo), "wb") as salida:
        salida.setparams((1, 2, frecuencia, 0, "NONE", "not compressed"))
        salida.writeframes(audio.astype("<i2", copy=False).tobytes())
    return archivo


def reproducir(trabajo, reproductor, cupos):
    archivo = None
    try:
        archivo = trabajo.result()
        subprocess.run([reproductor, archivo], check=True, timeout=12)
    except Exception as error:
        print(f"No se pudo anunciar el importe ({type(error).__name__}).", file=sys.stderr)
    finally:
        if archivo is not None:
            archivo.unlink(missing_ok=True)
        cupos.release()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--modelo", required=True)
    parser.add_argument("--locutora", type=int, default=0)
    parser.add_argument("--muestra", type=Path)
    parser.add_argument("--reproductor", default="pw-play")
    args = parser.parse_args()
    onnxruntime.disable_telemetry_events()
    modelos = {args.modelo: PiperVoice.load(args.modelo)}
    if args.muestra:
        sintetizar(modelos[args.modelo], args.locutora, args.muestra,
                   {"precio_venta": "2.50", "cantidad": "1"})
        return

    cupos = BoundedSemaphore(32)
    with (TemporaryDirectory(prefix="tienda-audio-") as carpeta,
          ThreadPoolExecutor(max_workers=12) as salidas,
          ThreadPoolExecutor(max_workers=2) as sintesis):
        for linea in sys.stdin:
            evento = json.loads(linea)
            seleccion = evento["voz"]
            ruta = seleccion["modelo"]
            if ruta not in modelos:
                modelos[ruta] = PiperVoice.load(ruta)
            archivo = Path(carpeta) / f"{int(evento['id'])}.wav"
            cupos.acquire()
            trabajo = sintesis.submit(sintetizar, modelos[ruta], seleccion["locutora"], archivo, evento)
            trabajo.add_done_callback(lambda hecho: salidas.submit(reproducir, hecho, args.reproductor, cupos))


if __name__ == "__main__":
    main()
