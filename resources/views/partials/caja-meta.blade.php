<meta name="usuario-caja" content="{{ auth()->user()->nombre_usuario }}">
<meta name="rol-caja" content="{{ auth()->user()->rol }}">
@if (filled(config('comprobantes.impresora_ticket')))
    <meta name="impresora-ticket" content="1">
@endif
