<?php

namespace App\Modules\Facturacion\Application;

use Illuminate\Support\Str;

class TicketTermico
{
    private const COLUMNAS = 32;

    public function formatear(array $doc, array $detalles): string
    {
        // ESC @, tabla PC850, centrado y negrita. Los datos del XML nunca aportan comandos.
        $salida = "\x1b@\x1bt\x02\x1ba\x01\x1bE\x01";
        $salida .= $this->linea($doc['emisor'])."\x1bE\x00";
        $salida .= $this->linea('RUC '.$doc['ruc']).$this->linea($doc['direccion']);
        $tipo = match ($doc['tipo']) {
            1 => 'FACTURA', 7 => 'NOTA DE CREDITO', default => 'BOLETA DE VENTA'
        };
        $salida .= "\x1bE\x01".$this->linea($tipo.' '.$doc['serie'].'-'.$doc['correlativo']);
        if ($doc['tipo'] === 7) {
            $salida .= $this->linea('Referencia: '.$doc['folio_original']).$this->linea($doc['motivo']);
        }
        $salida .= (! empty($doc['produccion']) ? "VISTA PREVIA - VER HISTORIAL" : "VISTA PREVIA - SIN ENVIO A SUNAT")."\n\x1bE\x00\x1ba\x00";
        $salida .= $doc['fecha']->format('d/m/Y H:i')."\n";
        $salida .= $this->linea('Cliente: '.$doc['receptor']['nombre']);
        if ($doc['receptor']['tipo'] !== '0') {
            $salida .= $this->linea('Documento: '.$doc['receptor']['documento']);
        }
        $separador = str_repeat('-', self::COLUMNAS)."\n";
        $salida .= $separador;
        foreach ($detalles as $fila) {
            $salida .= $this->linea($fila['descripcion']);
            $salida .= $this->columnas($fila['cantidad'].' '.$fila['codigo_unidad'].' x '.$fila['precio_unitario'], $fila['importe']);
        }
        $salida .= $separador;
        foreach ([10 => 'Gravado', 20 => 'Exonerado', 30 => 'Inafecto'] as $codigo => $nombre) {
            $salida .= $this->columnas($nombre, $doc['bases'][$codigo]);
        }
        $salida .= $this->columnas('IGV', $doc['igv']);

        return $salida."\x1bE\x01".$this->columnas('TOTAL S/', $doc['total'])."\x1bE\x00\n\n\n";
    }

    private function linea(string $texto): string
    {
        return wordwrap($this->texto($texto), self::COLUMNAS, "\n", true)."\n";
    }

    private function columnas(string $etiqueta, string $importe): string
    {
        $izquierda = $this->texto($etiqueta);
        $derecha = $this->texto($importe);
        if (strlen($izquierda) + strlen($derecha) >= self::COLUMNAS) {
            return $this->linea($etiqueta).str_pad($derecha, self::COLUMNAS, ' ', STR_PAD_LEFT)."\n";
        }

        return str_pad($izquierda, self::COLUMNAS - strlen($derecha)).$derecha."\n";
    }

    private function texto(string $texto): string
    {
        $limpio = trim(preg_replace('/[\p{C}\s]+/u', ' ', $texto));

        $bytes = iconv('UTF-8', 'CP850//TRANSLIT', $limpio);
        if ($bytes === false) {
            $bytes = Str::ascii($limpio);
        }

        return preg_replace('/[\x00-\x1f\x7f]/', '', $bytes);
    }
}
