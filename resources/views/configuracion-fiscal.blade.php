<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.caja-meta')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Configuración fiscal · Sistema de facturación</title>
    @vite('resources/js/app.ts')
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <div id="configuracion-fiscal"></div>
</body>
</html>
