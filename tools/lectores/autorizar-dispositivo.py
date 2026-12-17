#!/usr/bin/python3 -I
"""Instalado bajo propiedad de root. Autoriza un único lector USB confirmado."""
import hashlib
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
from tempfile import NamedTemporaryFile


def autorizar(ruta, huella):
    if os.geteuid() != 0 or not re.fullmatch(r"/dev/input/(?:by-id|by-path)/[^/]+-event-kbd", ruta):
        raise ValueError("Ruta de lector inválida.")
    nodo = Path(ruta).resolve(strict=True)
    if not re.fullmatch(r"/dev/input/event\d+", str(nodo)) or not stat.S_ISCHR(nodo.stat().st_mode):
        raise ValueError("El nodo de entrada no existe.")
    datos = subprocess.check_output(["/usr/bin/udevadm", "info", "--query=property", "--name", nodo], text=True)
    props = dict(linea.split("=", 1) for linea in datos.splitlines() if "=" in linea)
    fabricante = props.get("ID_VENDOR_ID", "")
    modelo = props.get("ID_MODEL_ID", "")
    serial = props.get("ID_SERIAL_SHORT", "")
    puerto = props.get("ID_PATH", "")
    if (props.get("ID_BUS") != "usb" or props.get("ID_INPUT_KEYBOARD") != "1"
            or not re.fullmatch(r"[0-9a-f]{4}", fabricante) or not re.fullmatch(r"[0-9a-f]{4}", modelo)):
        raise ValueError("El dispositivo no es una interfaz de teclado USB.")
    identidad = serial or puerto
    campo = "ID_SERIAL_SHORT" if serial else "ID_PATH"
    if not re.fullmatch(r"[a-zA-Z0-9_.:+-]{1,255}", identidad):
        raise ValueError("El identificador USB no se puede usar en una regla persistente.")
    calculada = hashlib.sha256("\0".join((ruta, fabricante, modelo, identidad)).encode()).hexdigest()
    if huella != calculada or Path(ruta).resolve(strict=True) != nodo:
        raise ValueError("El dispositivo cambió durante la autorización.")

    interfaz = props.get("ID_USB_INTERFACE_NUM", "")
    filtro_interfaz = ""
    if interfaz:
        if not re.fullmatch(r"[0-9a-f]{2}", interfaz):
            raise ValueError("La interfaz USB informada no es válida.")
        filtro_interfaz = f'ENV{{ID_USB_INTERFACE_NUM}}=="{interfaz}", '
    clave = hashlib.sha256("\0".join((fabricante, modelo, campo, identidad, interfaz)).encode()).hexdigest()[:32]
    carpeta = Path("/etc/udev/rules.d")
    regla = ('SUBSYSTEM=="input", KERNEL=="event*", ENV{ID_BUS}=="usb", ENV{ID_INPUT_KEYBOARD}=="1", '
             f'ENV{{ID_VENDOR_ID}}=="{fabricante}", ENV{{ID_MODEL_ID}}=="{modelo}", '
             f'{filtro_interfaz}ENV{{{campo}}}=="{identidad}", ENV{{TIENDA_LECTOR_AUTORIZADO}}="1", TAG+="uaccess"\n')
    with NamedTemporaryFile(mode="w", dir=carpeta, prefix=".tienda-lector-", delete=False) as temporal:
        temporal.write(regla)
    try:
        os.chmod(temporal.name, 0o644)
        os.replace(temporal.name, carpeta / f"71-tienda-lector-{clave}.rules")
    finally:
        Path(temporal.name).unlink(missing_ok=True)

    subprocess.run(["/usr/bin/udevadm", "control", "--reload-rules"], check=True)
    subprocess.run(["/usr/bin/udevadm", "trigger", "--action=change", "--subsystem-match=input",
                    "--sysname-match", nodo.name], check=True)


if __name__ == "__main__":
    try:
        if len(sys.argv) != 3:
            raise ValueError("Selecciona un lector desde el gestor de la tienda.")
        autorizar(*sys.argv[1:])
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        print(f"No se pudo autorizar el lector: {error}", file=sys.stderr)
        sys.exit(1)
