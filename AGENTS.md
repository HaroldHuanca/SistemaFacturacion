# AGENTS.md

## 1. Contexto del proyecto

Sistema integral de gestión comercial, inventario y facturación electrónica para pequeños establecimientos comerciales de Perú.

El sistema funcionará bajo una arquitectura cliente-servidor en una red LAN, utilizando una computadora convencional con Linux como servidor y terminal principal.

Las operaciones comerciales deberán funcionar sin internet. La comunicación tributaria externa se realizará mediante un componente desacoplado.

## 2. Stack tecnológico

Stack inicialmente aprobado para el proyecto:

- Backend: PHP y Laravel.
- Frontend: Vue 3, TypeScript y Tailwind CSS.
- Base de datos: MySQL o MariaDB.
- Comunicación: API REST versionada.
- Tiempo real: Laravel Reverb o una alternativa justificada.
- Facturación electrónica: Greenter.
- Lectores USB: servicio Python con evdev cuando corresponda.
- Android: Kotlin y Retrofit.
- Sistema operativo: Linux.
- Control de versiones: Git.

Utilizar versiones estables y compatibles. No cambiar el stack sin justificarlo y obtener aprobación.

## 3. Fuentes de información

Consultar los siguientes documentos según el alcance de cada tarea:

- `database/design/tiendadb_v3.sql`: diseño físico de referencia.
- `docs/base_datos/tiendadb_v3_reglas.md`: reglas de negocio y restricciones.
- `docs/ARQUITECTURA.md`: arquitectura del sistema.
- `docs/ROADMAP.md`: planificación y dependencias.
- `docs/ESTADO_PROYECTO.md`: estado actual.
- `docs/DECISIONES_TECNICAS.md`: decisiones arquitectónicas.
- `docs/HANDOFF.md`: contexto para continuar el desarrollo.

Si alguno de estos documentos no existe, identificarlo como pendiente.

No asumir que una funcionalidad está implementada únicamente porque aparece en la documentación. Contrastar con el código y las pruebas existentes.

## 4. Arquitectura

- Monolito modular con capas internas.
- Separación entre presentación, lógica comercial y persistencia.
- Organización del código por módulos funcionales.
- API REST compartida por los clientes web y Android.
- Backend como fuente central de verdad.
- Comunicación tributaria desacoplada mediante tareas persistentes.
- Evitar microservicios y abstracciones innecesarias.

Utilizar las convenciones propias de Laravel siempre que sean compatibles con la arquitectura.

## 5. Estrategia de desarrollo

Aplicar desarrollo iterativo e incremental mediante cortes verticales.

Cada incremento deberá incluir, cuando corresponda:

1. Revisión de requisitos.
2. Migraciones.
3. Modelos y relaciones.
4. Lógica de negocio.
5. Validaciones.
6. Endpoints REST.
7. Interfaz gráfica.
8. Pruebas automatizadas.
9. Actualización de documentación.

Respetar las dependencias entre módulos.

No implementar funcionalidades fuera del alcance de la sesión.

No inventar requisitos comerciales. Registrar las ambigüedades y solicitar aprobación cuando afecten la integridad del sistema.

## 6. Base de datos

El esquema V3 constituye la referencia inicial del diseño físico.

- Respetar los tipos de datos especificados.
- Preservar los identificadores dimensionados según la entidad.
- No sustituir automáticamente identificadores pequeños por BIGINT.
- Mantener los catálogos numéricos especializados.
- Utilizar claves foráneas con tipos compatibles.
- Evitar índices redundantes.
- Utilizar DECIMAL para cantidades, precios e importes.
- No utilizar FLOAT ni DOUBLE para operaciones monetarias.
- Utilizar transacciones para operaciones comerciales críticas.
- Considerar concurrencia, bloqueos y reintentos.
- Crear migraciones progresivamente según el roadmap.
- Documentar cualquier desviación del esquema V3 antes de implementarla.

No ejecutar operaciones destructivas sobre bases de datos existentes.

Las pruebas que modifiquen información deberán ejecutarse exclusivamente sobre una base de datos aislada de pruebas.

## 7. Reglas comerciales fundamentales

- Las ventas individuales se registran pendientes de cobro. Un usuario autorizado confirma el cobro cuando verifica que recibió el efectivo.
- Los registros del día estarán disponibles para todos los clientes autorizados.
- Las ventas individuales se mostrarán de la más reciente a la más antigua.
- El inventario se actualizará al registrar la venta individual.
- Se permitirá stock negativo con advertencia.
- Toda variación del inventario deberá generar un movimiento.
- Las presentaciones comerciales compartirán el inventario del producto base.
- El costo de adquisición actual representará el último costo de compra.
- El efectivo será el medio de pago habilitado inicialmente.
- Una solicitud repetida no deberá generar ventas ni movimientos duplicados.
- La emisión de comprobantes no deberá volver a descontar inventario ni registrar ingresos.
- No excluir operaciones de obligaciones tributarias por falta de sustento documental de adquisición.

El procedimiento de agrupación de productos de una misma operación comercial deberá validarse antes de implementar la facturación.

## 8. Lectores y comunicación LAN

- Los lectores USB podrán identificarse independientemente.
- El destino predeterminado será el registro de ventas individuales.
- Las interfaces podrán reservar temporalmente un lector para otros módulos.
- Una lectura deberá procesarse una sola vez y en el destino correcto.
- Las pérdidas de conexión no deberán provocar ventas accidentales.
- Android utilizará la API REST y no accederá directamente a la base de datos.
- Las notificaciones de tiempo real no sustituirán la persistencia.
- Los recursos necesarios para operar en LAN deberán estar disponibles localmente.

## 9. Documentos tributarios

Los XML, ZIP, CDR y PDF se almacenarán mediante el sistema de archivos de Linux.

La base de datos conservará las referencias y metadatos necesarios.

- Utilizar rutas relativas administradas por el backend.
- Verificar integridad mediante SHA-256.
- Proteger certificados digitales y credenciales.
- No almacenar documentos tributarios como BLOB.
- Mantener consistencia entre archivos y registros.
- Contemplar respaldos y recuperación de documentos.
- Verificar las reglas tributarias utilizando fuentes oficiales vigentes de SUNAT.

## 10. Seguridad y entorno

- Utilizar las credenciales configuradas en `.env` exclusivamente para las operaciones autorizadas.
- No mostrar, copiar ni registrar secretos en respuestas, documentación o logs.
- No incluir `.env`, certificados, credenciales ni información comercial sensible en Git.
- Mantener `.env.example` con valores ficticios.
- No enviar información privada a servicios externos.
- No ejecutar el sistema como root.
- No solicitar permisos superiores a los necesarios.
- Respetar la configuración de sandbox y aprobación de comandos.
- Solicitar autorización antes de instalar dependencias del sistema operativo, modificar servicios o cambiar permisos.

## 11. Pruebas

Toda funcionalidad deberá contar con pruebas proporcionales a su complejidad.

Priorizar:

- Integridad referencial.
- Precisión monetaria.
- Validaciones.
- Transacciones.
- Concurrencia.
- Idempotencia.
- Seguridad.
- Cumplimiento de reglas comerciales.

No declarar una prueba superada si no fue ejecutada.

No utilizar información real del negocio como datos de prueba.

## 12. Git

- Inspeccionar `git status` antes de trabajar.
- Preservar los cambios existentes del usuario.
- No ejecutar comandos destructivos de Git.
- No sobrescribir el historial.
- No realizar push sin autorización.
- Mantener cambios pequeños y coherentes.
- Revisar los archivos antes de incorporarlos a un commit.

## 13. Finalización de tareas

Al finalizar cada incremento:

1. Ejecutar las pruebas pertinentes.
2. Revisar los cambios realizados.
3. Actualizar el estado del proyecto.
4. Documentar nuevas decisiones técnicas.
5. Registrar problemas pendientes.
6. Identificar la siguiente tarea recomendada.

Informar los archivos modificados, comandos ejecutados, resultados de pruebas y limitaciones encontradas.

Mantener la documentación en español y utilizar terminología consistente con el dominio del negocio.
