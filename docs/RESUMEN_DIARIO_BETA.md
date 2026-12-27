# Resumen diario de boletas en SUNAT Beta

## Probar en caja

1. Ejecuta `php artisan migrate` y compila el frontend con `npm run build`.
2. Usa una base de pruebas configurada en `SUNAT_BETA_BASE`. Para probar el flujo por resumen, mantén `SUNAT_BETA_AUTOMATICO=false`. Configura el [certificado del emisor ficticio](PREPARAR_EMISOR_SUNAT_BETA.md#firma-de-boletas-facturas-y-notas-de-crédito-en-la-instancia-de-prueba).
3. Emite una boleta con productos ficticios `PILOTO-`. En **Ventas → Resúmenes diarios**, elige su fecha de emisión y pulsa **Generar resumen Beta**. Revisa el XML y el ZIP. Generar no llama a SUNAT.
4. Si todos los datos son ficticios, pulsa **Enviar a SUNAT Beta**. Guarda el ticket y usa **Consultar ticket** hasta obtener un resultado final. Descarga el CDR y verifica el estado de la boleta en **Historial de ventas**.

Cada lote reúne hasta 500 boletas y notas de crédito de boleta del mismo emisor y día de emisión. Las notas requieren que su boleta original ya esté aceptada en Beta, por envío individual o por resumen. Si quedan comprobantes pendientes, vuelve a pulsar **Generar resumen Beta**. Una boleta aceptada individualmente no vuelve a incluirse. El resumen no altera el cobro ni el inventario.

El folio `RC-AAAAMMDD-N` toma la fecha de emisión de los comprobantes. El XML incluye por separado la fecha en que se generó el resumen. Los correlativos se asignan por emisor y fecha de referencia, independientemente de las series de las boletas. Se conservan el XML firmado, el ZIP y el CDR en `beta/<RUC>/<AAAA-MM>/resumenes/<AAAA-MM-DD>/`, bajo el directorio configurado para los comprobantes.

Si hay ticket, vuelve a consultarlo sin reenviar el ZIP. Si se perdió la respuesta al enviar y no se obtuvo un ticket, el resumen queda **Envío por confirmar**. Hay que verificar el resultado antes de repetir la operación. Si el CDR confirma un rechazo, corrige la causa y genera un nuevo resumen para ese día. En Beta, la respuesta SOAP 2992 por falta de la tasa de IGV también se registra como rechazo explícito. Si incluyó un número de ticket, queda como referencia del intento. El XML informa la tasa del tributo 1000 también para resúmenes de 2026. El lote rechazado conserva sus archivos y correlativo.

Este corte solo se habilita en Beta. Queda pendiente probar la aceptación remota con datos ficticios y verificar el XML con fechas de generación y referencia distintas. Las comunicaciones de baja y el envío automático vía resumen quedan para cortes posteriores. [Guía SUNAT](https://cpe.sunat.gob.pe/sites/default/files/inline-files/GUIA_Resumen_de_Boletas_11-01-2018%20%282%29_2_0%20%281%29_0.pdf) · [Manual del programador](https://cpe.sunat.gob.pe/sites/default/files/inline-files/manual_programador%20%281%29.pdf).
