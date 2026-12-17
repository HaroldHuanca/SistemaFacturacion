from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from tempfile import TemporaryDirectory
from threading import Event
import unittest
from unittest.mock import Mock

import numpy as np

from tools.audio.anunciar import CachePrecios, wav_valido


class PruebasPrecios(unittest.TestCase):
    def setUp(self):
        carpeta = TemporaryDirectory()
        self.addCleanup(carpeta.cleanup)
        self.ruta = Path(carpeta.name)
        self.cache = CachePrecios(self.ruta)
        self.pool = ThreadPoolExecutor(2)
        self.addCleanup(self.pool.shutdown)
        self.voz = Mock()
        self.fragmentos = [Mock(sample_rate=22050, audio_int16_array=np.ones(2205, dtype=np.int16))]
        self.voz.synthesize.return_value = self.fragmentos

    def preparar(self, modelo="voz", locutora=0, **datos):
        evento = dict(precio_venta="2.50", cantidad="1", voz=dict(locutora=locutora))
        return self.cache.preparar(self.pool, (self.voz, modelo), evento | datos)

    def test_reutiliza_entre_productos_y_reinicios(self):
        self.assertFalse(list(self.ruta.iterdir()))
        archivo = self.preparar(producto=1).result()
        self.assertTrue(wav_valido(archivo))
        self.cache = CachePrecios(self.ruta)
        self.assertEqual(archivo, self.preparar(producto=2, precio_venta="2.5000").result())
        self.voz.synthesize.assert_called_once()

    def test_separa_precio_total_y_voz(self):
        archivos = {self.preparar(**datos).result() for datos in [
            {}, dict(precio_venta="3"), dict(locutora=1), dict(modelo="otra"),
            dict(cantidad="2", importe="5"), dict(cantidad="3", importe="7.50"),
        ]}
        self.assertEqual(len(archivos), 6)

    def test_regenera_truncado_y_reintenta_si_falla(self):
        archivo = self.preparar().result()
        archivo.write_bytes(archivo.read_bytes()[:-10])
        self.voz.synthesize.side_effect = [ValueError(), self.fragmentos]
        with self.assertRaises(ValueError):
            self.preparar().result()
        self.assertTrue(wav_valido(self.preparar().result()))

    def test_sintesis_simultaneas_comparten_trabajo(self):
        continuar = Event()
        self.voz.synthesize.side_effect = lambda *a, **kw: (continuar.wait(3), self.fragmentos)[1]
        primera = self.preparar(producto=1)
        segunda = self.preparar(producto=2)
        continuar.set()
        self.assertIs(primera, segunda)
        self.assertTrue(wav_valido(primera.result()))
        self.voz.synthesize.assert_called_once()
