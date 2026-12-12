<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.caja-meta')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="puede-cerrar-caja" content="{{ auth()->user()->can('ajustar-inventario') ? '1' : '0' }}">
    <title>Historial de ventas · Sistema de facturación</title>
    @vite('resources/js/app.ts')
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <div id="historial-ventas"></div>
</body>
</html>
