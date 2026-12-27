# Preparar el emisor para SUNAT Beta

Usa esta guía durante la visita al local y al retomar el piloto en otra PC. La versión actual genera y descarga los comprobantes localmente. La sección final describe cómo habilitar el envío manual a SUNAT Beta.

## 1. Qué revisar en el local

Pide al dueño que abra **una boleta y una factura recientes** del sistema anterior. Revisa sus PDF o sus vistas de impresión. Si puede abrir o exportar el XML desde el historial, úsalo como referencia en esa PC. Copia a tus notas solo los datos necesarios del emisor.

| Dato | Dónde verificarlo |
| --- | --- |
| RUC y razón social | Encabezado de la boleta o factura. Compara ambos con la consulta oficial de RUC. |
| Dirección del local | Encabezado del documento y ficha RUC. Confirma con el dueño desde qué local venderá el piloto. |
| Departamento, provincia, distrito, ubigeo y código de establecimiento | Configuración de empresa o sucursal del sistema anterior, ficha RUC o registro de establecimientos. Si hay más de un local, consulta al dueño o al contador cuál corresponde. Conserva los ceros iniciales del código. |
| Régimen y modalidad de emisión | Pregunta al contador qué régimen aplica y cómo emiten hoy, por ejemplo portal SOL, sistema propio o mediante un proveedor. |
| Series y últimos correlativos usados | Historial de comprobantes del sistema anterior. Anota cada serie con el tipo de documento y su último número para coordinar una futura puesta en producción. |

Si solo tienen el nombre o el RUC, puedes buscarlo en la consulta pública. Si necesitan la ficha, el titular puede descargarla desde **Mi RUC y otros registros** en SUNAT Operaciones en Línea y mostrarte los campos de la tienda. [Consulta pública de RUC](https://e-consultaruc.sunat.gob.pe/cl-ti-itmrconsruc/FrameCriterioBusquedaWeb.jsp) · [Ficha RUC electrónica](https://www.gob.pe/7475-obtener-ficha-ruc-electr-nica)

Si revisas el XML anterior, busca los datos bajo `AccountingSupplierParty`. Allí puedes ubicar el RUC en `PartyIdentification/ID`, la razón social en `PartyLegalEntity/RegistrationName` y la dirección en `RegistrationAddress`. El identificador del comprobante aparece como `ID` en la raíz. Deja como pendiente cualquier dato que difiera de la ficha o que el dueño no pueda confirmar. Evita trasladar XML o PDF de ventas reales a Git, chats o al piloto.

## 2. Preparar la otra PC

1. Si aún no está instalado, sigue la guía de [Arch Linux](PILOTO_ARCH_LINUX.md) o [Linux Mint](PILOTO_LINUX_MINT.md). Si ya está instalado, sigue la [guía de actualización](ACTUALIZAR_PC_PILOTO.md).
2. Verifica que el commit de esa PC incluya la generación de comprobantes. Puedes revisar la versión con `git log -1 --oneline`.
3. Configura el `.env` de esa PC con su propia base **de pruebas**, por ejemplo `tienda_piloto`. Las bases locales y los archivos `.env` de los equipos se configuran por separado.
4. Desde la raíz del proyecto ejecuta lo siguiente. Antes de migrar, revisa que el nombre mostrado por Laravel sea el de la base aislada.

```sh
composer install
php artisan config:clear
php artisan db:show
php artisan migrate
npm ci
npm run build
```

## 3. Registrar el emisor y sus series

Actualmente la configuración se guarda en MariaDB. Carga en `tbl_empresa` el RUC, la razón social, la dirección y el régimen confirmado. Anota el ubigeo, el código de establecimiento y la modalidad de emisión. El XML usa `0000` como código de local. La sección final indica cómo cargar los cambios geográficos para nuevos documentos.

Conéctate a **la misma base de pruebas** desde tu cliente MariaDB. Puedes usar el siguiente comando reemplazando el host y el usuario por los que corresponden a esa PC. La terminal te pedirá la contraseña.

```sh
mariadb -h 127.0.0.1 -u tienda_app -p tienda_piloto
```

Primero ejecuta la consulta de comprobación. Si muestra la base anterior del negocio, cierra la sesión y vuelve a conectarte a la base del piloto.

```sql
SELECT DATABASE() AS base_actual;
```

El bloque siguiente usa valores ficticios. Sustituye las cuatro variables por los valores confirmados si vas a preparar el emisor de esa tienda en la base aislada. Si el régimen sigue pendiente, deja `NULL`. Dentro de un valor SQL, escribe dos comillas simples si el texto contiene una, por ejemplo `'Comercial D''Ávila'`.

```sql
SET @ruc = '20123456786';
SET @razon_social = 'Emisor ficticio de pruebas';
SET @direccion = 'Av. Ficticia 123';
SET @regimen = NULL;

START TRANSACTION;

INSERT INTO tbl_empresa (ruc, razon_social, direccion, regimen, activo)
VALUES (@ruc, @razon_social, @direccion, @regimen, 1)
ON DUPLICATE KEY UPDATE razon_social = VALUES(razon_social),
    direccion = VALUES(direccion), regimen = VALUES(regimen), activo = 1;

SET @id_empresa = (SELECT id FROM tbl_empresa WHERE ruc = @ruc);

INSERT INTO tbl_series (id_empresa, tipo, serie, activo)
VALUES (@id_empresa, 3, 'B001', 1), (@id_empresa, 1, 'F001', 1)
ON DUPLICATE KEY UPDATE activo = 1;

SELECT s.serie, s.tipo, s.contador, e.razon_social
FROM tbl_series s
JOIN tbl_empresa e ON e.id = s.id_empresa
WHERE e.id = @id_empresa
ORDER BY s.tipo;

COMMIT;
```

`B001` corresponde a boleta y `F001` a factura. Las series nuevas empiezan con contador cero. Repetir el bloque conserva el contador de las series existentes. Si la pantalla presenta dos opciones con el mismo código de serie, elige la que muestra la razón social del emisor que acabas de configurar. Las numeraciones anotadas del sistema anterior se conservan como referencia para el cambio futuro.

## 4. Verificar antes de conectar con Beta

1. Inicia la aplicación con `php artisan tienda:iniciar`.
2. En **Ventas**, elige **Boleta** y verifica que `B001` muestre la razón social prevista. Registra una operación ficticia con un producto apto y descarga el XML.
3. Cambia a **Factura**, selecciona `F001` y usa un receptor ficticio con RUC. Repite el registro y la descarga.
4. Abre los XML y verifica que el emisor y la dirección coincidan con tus notas. Comprueba el identificador con serie y correlativo, el tipo `03` para boleta o `01` para factura y el importe total. Si el local necesita un código distinto de `0000`, anótalo como ajuste pendiente.
5. Guarda en privado el commit, el motor de base de datos, los casos probados y cualquier diferencia. Comparte en Git únicamente datos ficticios, instrucciones y resultados sin información comercial.

## 5. Datos para el siguiente corte

El entorno Beta usa `<RUC>MODDATOS` como usuario y `MODDATOS` como contraseña de prueba según SUNAT. El servicio permite probar la estructura de boletas y facturas sin un certificado registrado. Deja el usuario SOL real y el certificado de producción a cargo del titular. La configuración privada de un certificado de pruebas para firma local está en la [guía de comprobantes locales](COMPROBANTES_LOCALES.md). [Pautas de SUNAT Beta](https://orientacion.sunat.gob.pe/12-pautas-servicio-beta) · [Alcance del servicio Beta](https://cpe.sunat.gob.pe/noticias/servicio-beta-para-realizar-pruebas-ubl-21)

## 6. Habilitar el envío manual en el piloto

El botón está disponible para administradores sobre ventas directas vigentes con XML local. Aplica la migración en la base aislada. Registra los datos geográficos del emisor en esa misma base. El código de local se conserva en `0000`; verifica que coincide con el establecimiento. Para el local de Wanchaq, configura `080108`, distrito Wanchaq, provincia Cusco, departamento Cusco y el régimen confirmado en `tbl_empresa`. El régimen es información interna. El Facturador SUNAT anterior conserva sus propias credenciales y series.

```sql
-- Sustituye el RUC ficticio por el del emisor configurado en el piloto.
UPDATE tbl_empresa
SET ubigeo = '080108', distrito = 'WANCHAQ', provincia = 'CUSCO',
    departamento = 'CUSCO', regimen = 'Régimen Especial'
WHERE ruc = '20123456786';
```

Configura `SUNAT_BETA_BASE=tienda_piloto` en el `.env` privado con el nombre exacto de tu base de pruebas, que debe incluir `piloto` o `prueba` como componente. Ejecuta `php artisan config:clear`, `npm run build` y reinicia el servidor. Genera una boleta o factura nueva con receptor, productos e importes ficticios. Los XML ya guardados mantienen la dirección que tenían al crearse.

En **Historial de ventas**, pulsa **Enviar a SUNAT Beta** y confirma el uso de datos ficticios. El diálogo indica si recibiste aceptación, observaciones, rechazo, una falla SOAP o un resultado incierto. Se envía un XML individual por intento mediante `sendBill`. Si Beta requiere otro flujo para boletas, su respuesta quedará registrada para preparar el Resumen Diario. Una respuesta de Beta se guarda separada del estado tributario de la venta. [Alcance del servicio Beta](https://cpe.sunat.gob.pe/noticias/servicio-beta-para-realizar-pruebas-ubl-21)

La tabla `tbl_envios_sunat_beta` conserva el operador, comprobante, hora, código y mensaje de cada intento. Cuando llega un CDR se guarda el ZIP en el directorio privado de comprobantes junto al comprobante en `beta/<RUC>/<año>/<mes>/<serie-correlativo>/cdr/intento-<id>/` con su SHA-256. La columna **Estado fiscal** muestra el último resultado Beta con su código y mensaje. En **Acciones**, **Ver respuesta de Beta** abre una aceptación registrada. Tras un resultado incierto, revisa el intento antes de volver a enviarlo manualmente. Si el proceso quedó interrumpido en estado `en_curso`, comprueba primero que el proceso terminó y revisa el intento antes de desbloquearlo operativamente. El [Resumen Diario Beta](RESUMEN_DIARIO_BETA.md) usa un ticket y consulta su propio CDR. El envío de producción y la aplicación fiscal de CDR quedan pendientes.

## Cola y aviso al cierre

```dotenv
SUNAT_BETA_BASE=tienda_piloto
SUNAT_BETA_AUTOMATICO=true
SUNAT_HORA_ALERTA=22:00
SUNAT_BETA_EMISOR_FICTICIO=20123456786
SUNAT_BETA_RECEPTORES_FICTICIOS=
```

Usa el nombre de tu base piloto. Para probar una factura o boleta con receptor identificado, registra en `SUNAT_BETA_RECEPTORES_FICTICIOS` los documentos de prueba autorizados, separados por comas, y usa un nombre de receptor ficticio. El cliente habitual puede usarse sin documento. Aplica las migraciones, actualiza la configuración y reinicia con `php artisan tienda:iniciar`. El lanzador supervisa la cola en otro proceso. Quien use otro lanzador puede supervisar `php artisan sunat:procesar-beta --continuo`.

Cuando se guarda el XML firmado de una boleta, factura o nota de crédito elegible, se encola un primer intento en la misma transacción. El trabajador toma la entrada después de confirmarse la emisión. La cola valida integridad del XML, el emisor de prueba y que las líneas correspondan al catálogo `PILOTO-`. Al arrancar recupera como pendientes manuales los XML elegibles de hoy que no tienen cola ni intentos previos.

Si falla la conexión antes de enviar, queda **Por reenviar**. Usa **Reenviar pendientes** desde Historial de ventas para intentar los pendientes de hoy y de días anteriores. El reloj de arena y la barra muestran cuántos intentos terminó el servidor y cuántos comprobantes fueron aceptados. Un rechazo o una respuesta incierta queda **Para revisión**, porque puede requerir revisar el XML o confirmar si SUNAT recibió el documento. Un reinicio conserva el historial y el avance.

El encabezado muestra los fallos pendientes para todas las cuentas de caja. A las **22:00 de Lima** aparece un recordatorio si quedan documentos en cola, pendientes o para revisar. Si quedó algún fallo de días anteriores, el aviso aparece al abrir la interfaz. Los comprobantes incluidos en un lote fiscal activo quedan fuera del reenvío individual.

La cola automática queda desactivada por defecto y solo utiliza SUNAT Beta. El estado y los datos de producción permanecen independientes.

### Firma de boletas, facturas y notas de crédito en la instancia de prueba

El servicio devolvió 2335 con el detalle «No signature in message!» para un XML sin firma. El mismo comprobante ficticio con firma XMLDSig RSA-SHA256 fue aceptado con código 0. La prueba corresponde a Beta y no valida la emisión en producción.

Para los tipos 01, 03 y 07, si la base coincide con SUNAT_BETA_BASE y el entorno es Beta, el backend busca un directorio privado `storage/certificates/beta/<base>/<RUC>/`. Si existe, usa el PKCS#12 autofirmado de pruebas `test.p12` y lee su contraseña del archivo privado `clave` sin salto de línea. El directorio debe ser exclusivo de la cuenta del servidor. Mantén ambos archivos fuera de Git y respáldalos de forma segura. Si el directorio existe pero falta alguno de los archivos o el certificado venció, la emisión se detiene para evitar producir XML sin firma. Renueva el certificado antes del vencimiento.

Firmar localmente no transmite documentos. Para enviar, comprueba que todos los datos sean ficticios y confirma la acción en Historial de ventas.
