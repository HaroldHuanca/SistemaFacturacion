<!doctype html>
<html lang="es">
<head>
    @include('partials.icono')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Acceso · Sistema de facturación</title>
    @vite('resources/js/app.ts')
</head>
<body class="caja-acceso">
    <div id="acceso"></div>
</body>
</html>
