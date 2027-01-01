<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: {{ $papel === 'a4' ? '16mm' : ($papel === '58' ? '3mm' : '4mm') }}; }
        body { font: 9pt "DejaVu Sans", sans-serif; }
        header { text-align: center; }
        h1 { font-size: 12pt; margin: 4px 0; }
        p { margin: 4px 0; overflow-wrap: break-word; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 3px 0; border-bottom: 1px solid #aaa; vertical-align: top; }
        th { text-align: left; }
        .importe { text-align: right; white-space: nowrap; }
        .aviso { font-weight: bold; border: 1px solid #222; padding: 4px; text-align: center; }
    </style>
</head>
<body>
    <header>
        <p>{{ $doc['emisor'] }}<br>RUC {{ $doc['ruc'] }}</p>
        <p>{{ $doc['direccion'] }}</p>
        <h1>{{ match ($doc['tipo']) { 1 => 'Factura', 7 => 'Nota de crédito', default => 'Boleta de venta' } }} {{ $doc['serie'] }}-{{ $doc['correlativo'] }}</h1>
        @if ($doc['tipo'] === 7)
            <p>Comprobante original {{ $doc['folio_original'] }}<br>{{ $doc['motivo'] }}</p>
        @endif
        <p class="aviso">{{ !empty($doc['produccion']) ? 'VISTA PREVIA · CONSULTA EL ESTADO EN EL HISTORIAL' : 'VISTA PREVIA · NO ENVIADO A SUNAT' }}</p>
    </header>
    <p>Fecha {{ $doc['fecha']->format('d/m/Y H:i') }}<br>Cliente {{ $doc['receptor']['nombre'] }}
        @if ($doc['receptor']['tipo'] !== '0')
            <br>Documento {{ $doc['receptor']['documento'] }}
        @endif
    </p>
    <table style="table-layout: fixed">
        <thead><tr><th>Descripción</th><th class="importe" style="width: {{ $papel === 'a4' ? '24mm' : '18mm' }}">S/</th></tr></thead>
        <tbody>
            @foreach ($detalles as $fila)
                <tr>
                    <td style="overflow-wrap: break-word">{{ $fila['descripcion'] }}<br>{{ $fila['cantidad'] }} {{ $fila['codigo_unidad'] }} × S/ {{ $fila['precio_unitario'] }}</td>
                    <td class="importe">{{ $fila['importe'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="importe">Gravado S/ {{ $doc['bases']['10'] }}<br>
        Exonerado S/ {{ $doc['bases']['20'] }}<br>
        Inafecto S/ {{ $doc['bases']['30'] }}<br>
        IGV S/ {{ $doc['igv'] }}<br>
        <strong>Total S/ {{ $doc['total'] }}</strong>
    </p>
</body>
</html>
