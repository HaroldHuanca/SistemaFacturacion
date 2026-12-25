import asyncio
import unittest
from types import SimpleNamespace
from unittest.mock import patch

from tools.lectores import capturar


class IdentidadUsbTest(unittest.TestCase):
    def dispositivo(self, puerto, enlaces, serial=None):
        propiedades = {
            "ID_BUS": "usb", "ID_INPUT_KEYBOARD": "1", "ID_VENDOR_ID": "a564",
            "ID_MODEL_ID": "f219", "ID_PATH": puerto, "ID_USB_INTERFACE_NUM": "00",
        }
        if serial:
            propiedades["ID_SERIAL_SHORT"] = serial
        return SimpleNamespace(properties=propiedades, device_links=enlaces, device_node="/dev/input/event42")

    @patch.object(capturar.os, "access", return_value=True)
    @patch.object(capturar.os.path, "lexists", return_value=False)
    def test_huella_estable_y_compatibilidad_con_rutas_anteriores(self, _lexists, _access):
        por_id = "/dev/input/by-id/lector-event-kbd"
        por_puerto = "/dev/input/by-path/lector-event-kbd"
        primero = capturar.describir(self.dispositivo("puerto-1", [por_id, por_puerto]), [por_id])
        mismo = capturar.describir(self.dispositivo("puerto-1", [por_puerto]), [por_puerto])
        segundo = capturar.describir(self.dispositivo("puerto-2", [por_puerto]), [por_puerto])
        self.assertEqual(primero["huella"], mismo["huella"])
        self.assertNotEqual(primero["huella"], segundo["huella"])
        self.assertIn(capturar.huella_usb(por_id, "a564", "f219", "puerto-1"), primero["huellas_anteriores"])
        self.assertEqual(primero["huellas_anteriores"][0], capturar.huella_usb(por_puerto, "a564", "f219", "puerto-1"))

        con_serial = capturar.describir(self.dispositivo("puerto-1", [por_id], "SERIAL"), [por_id])
        movido = capturar.describir(self.dispositivo("puerto-2", [por_puerto], "SERIAL"), [por_puerto])
        self.assertEqual(con_serial["huella"], movido["huella"])


class RecuperacionUsbTest(unittest.IsolatedAsyncioTestCase):
    async def test_recupera_la_captura_con_el_mismo_vinculo(self):
        eventos = []

        async def leer(identificador, equipo, *_):
            eventos.append(("abrir", identificador, equipo["ruta"]))
            try:
                await asyncio.Future()
            finally:
                eventos.append(("cerrar", identificador, equipo["ruta"]))

        activos = {}
        detenida = asyncio.Event()

        async def sincronizar(deseados, candidatos):
            await capturar.actualizar_capturas(activos, deseados, candidatos, [], 8000, "fixture", [], detenida)
            await asyncio.sleep(0)

        vinculo = {"huella": "lector-original"}
        anterior = {"huella": {"ruta": "enlace-inicial", "accesible": True}}
        nuevo = {"huella": {"ruta": "enlace-nuevo", "accesible": True}}

        with patch.object(capturar, "leer", leer):
            try:
                await sincronizar(vinculo, anterior)
                await sincronizar(vinculo, anterior)
                await sincronizar({}, {})
                await sincronizar(vinculo, nuevo)
                self.assertEqual(eventos, [
                    ("abrir", "lector-original", "enlace-inicial"),
                    ("cerrar", "lector-original", "enlace-inicial"),
                    ("abrir", "lector-original", "enlace-nuevo"),
                ])
            finally:
                await sincronizar({}, {})
