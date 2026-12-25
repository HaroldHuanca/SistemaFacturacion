"""Adaptador local para lectores USB que se anuncian como teclado en Linux."""

import argparse
import asyncio
import collections
import contextlib
import hashlib
import json
import os
import re
import shutil
import signal
import sys
import urllib.error
import urllib.request
import uuid
from pathlib import Path

import pyudev

from evdev import InputDevice, ecodes


HTTP_LOCAL = urllib.request.build_opener(urllib.request.ProxyHandler({}))


async def avisar_codigo_desconocido(reproductor):
    archivo = Path(__file__).resolve().parents[2] / "public/audio/error-caja.wav"
    try:
        salida = await asyncio.create_subprocess_exec(reproductor, archivo, stdout=asyncio.subprocess.DEVNULL,
                                                      stderr=asyncio.subprocess.DEVNULL)
        await asyncio.wait_for(salida.wait(), timeout=2)
    except TimeoutError:
        if salida.returncode is None:
            salida.kill()
        await salida.wait()
    except OSError:
        print("No se pudo reproducir el aviso del lector.", file=sys.stderr)


async def enviar(puerto, token, identificador, cola):
    url = f"http://127.0.0.1:{puerto}/api/v1/lectores/local/lecturas"
    reproductor = shutil.which("pw-play") or shutil.which("aplay")
    aviso = None
    while True:
        codigo = await cola.get()
        cuerpo = json.dumps({
            "lector": identificador, "codigo": codigo, "solicitud_id": str(uuid.uuid4()),
        }).encode()
        solicitud = urllib.request.Request(url, cuerpo, {
            "Authorization": f"Bearer {token}", "Content-Type": "application/json",
        })

        def enviar_local():
            with HTTP_LOCAL.open(solicitud, timeout=2) as respuesta:
                return json.load(respuesta)

        # Mantener el mismo UUID durante el único reintento inmediato.
        for intento in range(2):
            try:
                respuesta = await asyncio.to_thread(enviar_local)
                if respuesta.get("resultado") == "codigo_no_encontrado":
                    print(f"{identificador}: código sin producto activo.", file=sys.stderr)
                    if not respuesta.get("audio_navegador") and reproductor and (aviso is None or aviso.done()):
                        aviso = asyncio.create_task(avisar_codigo_desconocido(reproductor))
                break
            except urllib.error.HTTPError as error:
                if error.code >= 500 and intento == 0:
                    continue
                print(f"{identificador}: lectura rechazada (HTTP {error.code}).", file=sys.stderr)
                break
            except OSError:
                if intento == 1:
                    print(f"{identificador}: conexión perdida; vuelve a escanear tras verificar la bandeja.", file=sys.stderr)


def caracter(tecla, shift):
    if tecla.startswith("KEY_KP") and tecla[6:].isdigit():
        return tecla[6:]
    if re.fullmatch(r"KEY_[A-Z]", tecla):
        return tecla[-1] if shift else tecla[-1].lower()
    if re.fullmatch(r"KEY_[0-9]", tecla):
        return ")!@#$%^&*("[int(tecla[-1])] if shift else tecla[-1]
    signos = {"KEY_MINUS": "-_", "KEY_EQUAL": "=+", "KEY_DOT": ".>", "KEY_SLASH": "/?",
              "KEY_COMMA": ",<", "KEY_SPACE": "  ", "KEY_COLON": ";:", "KEY_SEMICOLON": ";:",
              "KEY_APOSTROPHE": "'\"", "KEY_LEFTBRACE": "[{", "KEY_RIGHTBRACE": "]}"}
    return signos.get(tecla, "")[int(shift):int(shift) + 1]


async def leer(identificador, candidato, permitidos, puerto, token, puertos):
    ruta = candidato["ruta"]
    while True:
        dispositivo = None
        capturado = False
        try:
            dispositivo = InputDevice(ruta)
            real = os.path.realpath(ruta)
            actual = describir(pyudev.Devices.from_device_file(pyudev.Context(), real), permitidos, puertos)
            capacidades = dispositivo.capabilities().get(ecodes.EV_KEY, [])
            if (actual != candidato or os.fstat(dispositivo.fd).st_rdev != os.stat(real).st_rdev
                    or (ecodes.KEY_ENTER not in capacidades and ecodes.KEY_KPENTER not in capacidades)
                    or (ecodes.KEY_1 not in capacidades and ecodes.KEY_KP1 not in capacidades)):
                print(f"{identificador}: identidad o capacidades inesperadas; se mantiene libre.", file=sys.stderr)
                return

            dispositivo.grab()
            capturado = True
            cola = asyncio.Queue(maxsize=32)
            envio = asyncio.create_task(enviar(puerto, token, identificador, cola))
            try:
                datos = collections.deque(maxlen=65)
                teclas_shift = set()
                ultima_tecla = 0.0
                async for evento in dispositivo.async_read_loop():
                    if evento.type != ecodes.EV_KEY:
                        continue
                    tecla = ecodes.KEY.get(evento.code, "")
                    if not isinstance(tecla, str):
                        continue
                    if tecla in ("KEY_LEFTSHIFT", "KEY_RIGHTSHIFT"):
                        if evento.value == 1:
                            teclas_shift.add(tecla)
                        elif evento.value == 0:
                            teclas_shift.discard(tecla)
                    elif evento.value == 1:
                        actual = asyncio.get_running_loop().time()
                        if actual - ultima_tecla > 1:
                            datos.clear()
                        ultima_tecla = actual
                        if tecla in ("KEY_ENTER", "KEY_KPENTER"):
                            if 0 < len(datos) <= 64 and not cola.full():
                                cola.put_nowait("".join(datos))
                            elif cola.full():
                                print(f"{identificador}: cola local llena; lectura omitida.", file=sys.stderr)
                            datos.clear()
                        elif letra := caracter(tecla, bool(teclas_shift)):
                            datos.append(letra)
                        else:
                            datos.clear()
            finally:
                envio.cancel()
                await asyncio.gather(envio, return_exceptions=True)
        except (OSError, pyudev.DeviceNotFoundError):
            print(f"{identificador}: lector no disponible; se reintentará.", file=sys.stderr)
        finally:
            if dispositivo is not None:
                if capturado:
                    with contextlib.suppress(OSError):
                        dispositivo.ungrab()
                dispositivo.close()
        await asyncio.sleep(3)


def describir(dispositivo, permitidos, puertos=()):
    props = dispositivo.properties
    excluir = ("ID_INPUT_MOUSE", "ID_INPUT_TOUCHPAD", "ID_INPUT_TOUCHSCREEN", "ID_INPUT_JOYSTICK", "ID_INPUT_SWITCH")
    if (props.get("ID_BUS") != "usb" or props.get("ID_INPUT_KEYBOARD") != "1"
            or any(props.get(prop) == "1" for prop in excluir)):
        return None
    if not props.get("ID_VENDOR_ID") or not props.get("ID_MODEL_ID"):
        return None
    enlaces = sorted(link for link in dispositivo.device_links
                     if re.fullmatch(r"/dev/input/(?:by-id|by-path)/[^/]+-event-kbd", link))
    rutas = [link for link in enlaces
             if not os.path.lexists(link) or os.path.realpath(link) == dispositivo.device_node]
    if not rutas:
        return None
    # La identidad usa el serial si existe y el puerto físico para equipos sin serial.
    identidad = props.get("ID_SERIAL_SHORT") or props.get("ID_PATH")
    if not identidad:
        return None
    serial = props.get("ID_SERIAL_SHORT")
    ruta = rutas[0] if serial else next((link for link in rutas if "/by-path/" in link), rutas[0])
    nombre = props.get("ID_MODEL_FROM_DATABASE") or props.get("ID_MODEL") or "Teclado USB"
    nombre = nombre.replace("_", " ")[:120]
    if re.search(r"\b(?:mouse|touchpad|trackball)\b", nombre, re.IGNORECASE):
        return None
    escaner = props.get("ID_INPUT_BARCODE_SCANNER") == "1" or bool(
        re.search(r"\b(?:barcode|scanner|imager)\b", nombre, re.IGNORECASE)
    )
    fabricante, modelo = props["ID_VENDOR_ID"], props["ID_MODEL_ID"]
    interfaz = props.get("ID_USB_INTERFACE_NUM", "")
    # La ruta de captura puede cambiar sin que cambie la interfaz física.
    tipo_identidad = "serial" if serial else "puerto"
    huella = huella_usb("lector", fabricante, modelo, tipo_identidad, identidad, interfaz)
    anteriores = [huella_usb(enlace, fabricante, modelo, identidad)
                  for enlace in [ruta, *[link for link in enlaces if link != ruta][:15]]]
    puerto = re.sub(r":\d+\.\d+$", "", props.get("ID_PATH", ""))
    dedicado = puerto in puertos
    autorizado = props.get("TIENDA_LECTOR_AUTORIZADO") == "1"
    accesible = os.access(dispositivo.device_node, os.R_OK)
    return {"huella": huella, "huellas_anteriores": anteriores, "nombre": nombre, "ruta": ruta,
            "clase": "escaner" if escaner else "teclado", "permitido": escaner or any(enlace in permitidos for enlace in rutas) or dedicado or autorizado,
            "puerto_dedicado": dedicado, "accesible": accesible, "puerto_usb": puerto, "autorizado_linux": autorizado}


def huella_usb(*partes):
    return hashlib.sha256("\0".join(partes).encode()).hexdigest()


def descubrir(permitidos, puertos=()):
    resultados = {}
    ambiguos = set()
    for dispositivo in pyudev.Context().list_devices(subsystem="input"):
        if not re.fullmatch(r"/dev/input/event\d+", dispositivo.device_node or ""):
            continue
        candidato = describir(dispositivo, permitidos, puertos)
        if candidato:
            huella = candidato["huella"]
            if huella in resultados:
                # Si Linux informa la misma identidad para dos nodos, no elegir uno al azar.
                ambiguos.add(huella)
                resultados.pop(huella)
            elif huella not in ambiguos:
                resultados[huella] = candidato
        if len(resultados) >= 64:
            break
    return resultados


def sincronizar(puerto, token, candidatos, resultados):
    solicitud = urllib.request.Request(
        f"http://127.0.0.1:{puerto}/api/v1/lectores/local/dispositivos",
        json.dumps({"dispositivos": list(candidatos.values()), "resultados": resultados}).encode(),
        {"Authorization": f"Bearer {token}", "Content-Type": "application/json"},
    )
    with HTTP_LOCAL.open(solicitud, timeout=2) as respuesta:
        return json.load(respuesta)


async def solicitar_permiso(huella, token, ruta, huella_auxiliar):
    auxiliar = Path("/usr/local/libexec/tienda-autorizar-lector")
    estado = "sin_asistente"
    proceso = None
    try:
        if auxiliar.is_file() and Path("/usr/bin/pkexec").is_file():
            proceso = await asyncio.create_subprocess_exec("/usr/bin/pkexec", "--disable-internal-agent",
                                                           auxiliar, ruta, huella_auxiliar)
            codigo = await asyncio.wait_for(proceso.wait(), timeout=100)
            estado = {0: "autorizado", 126: "cancelado", 127: "sin_asistente"}.get(codigo, "error")
    except (OSError, TimeoutError):
        estado = "error"
    finally:
        if proceso is not None and proceso.returncode is None:
            with contextlib.suppress(ProcessLookupError):
                proceso.terminate()
            await proceso.wait()
    return {"huella": huella, "token": token, "estado": estado}


async def cancelar(tareas):
    for tarea in tareas:
        tarea.cancel()
    if tareas:
        await asyncio.gather(*tareas, return_exceptions=True)


async def actualizar_capturas(activos, deseados, candidatos, permitidos, puerto, token, puertos, detenida):
    liberar = [huella for huella, (identificador, candidato, tarea) in activos.items()
               if tarea.done() or deseados.get(huella) != identificador or candidatos.get(huella) != candidato]
    await cancelar([activos.pop(huella)[2] for huella in liberar])
    for huella, identificador in deseados.items():
        candidato = candidatos[huella]
        if huella not in activos and candidato["accesible"] and not detenida.is_set():
            tarea = asyncio.create_task(leer(identificador, candidato, permitidos, puerto, token, puertos))
            activos[huella] = identificador, candidato, tarea


def argumentos():
    parser = argparse.ArgumentParser()
    parser.add_argument("--puerto", type=int, default=8000)
    parser.add_argument("--permitir-teclado", action="append", default=[], metavar="/dev/input/by-id/…-event-kbd")
    parser.add_argument("--listar", action="store_true", help="Muestra candidatos sin abrir dispositivos ni conectar con Laravel.")
    parser.add_argument("--puerto-usb", action="append", default=[])
    return parser.parse_args()


async def main():
    args = argumentos()
    if args.listar:
        candidatos = descubrir(set())
        print(json.dumps(list(candidatos.values()), ensure_ascii=False, indent=2))
        return
    token = os.environ.get("LECTORES_TOKEN_LOCAL", "")
    if len(token) < 32 or not 1 <= args.puerto <= 65535:
        raise SystemExit("Configura el token local y un puerto válido.")
    permitidos = set(args.permitir_teclado)
    if any(not re.fullmatch(r"/dev/input/(?:by-id|by-path)/[^/]+-event-kbd", ruta) for ruta in permitidos):
        raise SystemExit("Autoriza únicamente rutas estables de /dev/input/by-id o /dev/input/by-path.")

    detenida = asyncio.Event()
    for senal in (signal.SIGTERM, signal.SIGINT):
        asyncio.get_running_loop().add_signal_handler(senal, detenida.set)
    activos = {}
    permisos = {}
    resultados = []
    disponible = True
    try:
        while not detenida.is_set():
            candidatos = {}
            try:
                candidatos = await asyncio.to_thread(descubrir, permitidos, args.puerto_usb)
                for clave, tarea in list(permisos.items()):
                    if tarea.done():
                        resultados.append(tarea.result())
                        del permisos[clave]
                aprobados = await asyncio.to_thread(sincronizar, args.puerto, token, candidatos, resultados)
                resultados.clear()
                for item in aprobados:
                    clave = item.get("autorizacion")
                    huella = item["huella"]
                    if clave and clave not in permisos and huella in candidatos:
                        candidato = candidatos[huella]
                        permisos[clave] = asyncio.create_task(solicitar_permiso(
                            huella, clave, candidato["ruta"], candidato["huellas_anteriores"][0]
                        ))
                deseados = {item["huella"]: item["identificador"] for item in aprobados
                            if "identificador" in item and item["huella"] in candidatos and candidatos[item["huella"]]["permitido"]}
                disponible = True
            except (OSError, ValueError):
                deseados = {}
                if disponible:
                    print("Sistema no disponible; se liberan los lectores.", file=sys.stderr)
                disponible = False
            await actualizar_capturas(activos, deseados, candidatos, permitidos, args.puerto, token, args.puerto_usb, detenida)
            with contextlib.suppress(TimeoutError):
                await asyncio.wait_for(detenida.wait(), timeout=3)
    finally:
        await cancelar([tarea for _, _, tarea in activos.values()] + list(permisos.values()))


if __name__ == "__main__":
    if os.geteuid() == 0:
        raise SystemExit("Ejecuta el adaptador como usuario sin privilegios de administrador.")
    asyncio.run(main())
