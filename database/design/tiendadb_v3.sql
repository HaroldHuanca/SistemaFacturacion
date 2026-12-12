-- Esquema nuevo, no modifica tiendadb. MySQL 8.0.16+ / MariaDB 10.6+.
-- Ejecutar una vez en una instancia de desarrollo. No contiene datos reales.
CREATE DATABASE tiendadb_v3 CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
USE tiendadb_v3;
SET time_zone = '-05:00';
-- El modo estricto impide truncamientos y desbordamientos silenciosos.
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

-- Catalogos especializados: identificadores estables de un byte. No renumerar.
CREATE TABLE tbl_roles (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_roles(id,codigo,descripcion) VALUES
(1,'ADMINISTRADOR','Administrador'),
(2,'VENDEDOR','Vendedor');

CREATE TABLE tbl_tipos_documento (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_tipos_documento(id,codigo,descripcion) VALUES
(0,'SIN_DOCUMENTO','Sin documento'),
(1,'DNI','DNI'),
(2,'RUC','RUC'),
(3,'CE','Carnet de extranjeria');

CREATE TABLE tbl_afectaciones (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_afectaciones(id,codigo,descripcion) VALUES
(1,'GRAVADO','Gravado'),
(2,'EXONERADO','Exonerado'),
(3,'INAFECTO','Inafecto'),
(4,'POR_REVISAR','Clasificacion pendiente de revision');

CREATE TABLE tbl_estados_venta (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_estados_venta(id,codigo,descripcion) VALUES
(1,'REGISTRADA','Venta registrada'),
(2,'ANULADA','Venta anulada');

CREATE TABLE tbl_estados_compra (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_estados_compra(id,codigo,descripcion) VALUES
(1,'BORRADOR','Compra pendiente de recepcion'),
(2,'RECIBIDA','Mercaderia recibida'),
(3,'ANULADA','Compra anulada');

CREATE TABLE tbl_tipos_sustento (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_tipos_sustento(id,codigo,descripcion) VALUES
(1,'FACTURA','Factura'),
(2,'BOLETA','Boleta'),
(3,'NOTA_PEDIDO','Nota de pedido sin valor tributario'),
(4,'LIQUIDACION_COMPRA','Liquidacion de compra'),
(5,'SIN_SUSTENTO','Sin sustento tributario');

CREATE TABLE tbl_tipos_comprobante (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_tipos_comprobante(id,codigo,descripcion) VALUES
(1,'01','Factura'),
(3,'03','Boleta'),
(7,'07','Nota de credito'),
(8,'08','Nota de debito');

CREATE TABLE tbl_estados_fiscales (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_estados_fiscales(id,codigo,descripcion) VALUES
(1,'PENDIENTE','Pendiente de emision'),
(2,'EMITIDO','Comprobante emitido'),
(3,'REVISION','Requiere revision');

CREATE TABLE tbl_estados_envio (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_estados_envio(id,codigo,descripcion) VALUES
(1,'PENDIENTE','Pendiente'),
(2,'ENVIANDO','En proceso'),
(3,'POR_CONFIRMAR','Resultado incierto'),
(4,'ACEPTADO','Aceptado'),
(5,'OBSERVADO','Aceptado con observaciones'),
(6,'RECHAZADO','Rechazado'),
(7,'ERROR','Error temporal');

CREATE TABLE tbl_medios_pago (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL, habilitado BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB;
INSERT INTO tbl_medios_pago(id,codigo,descripcion,habilitado) VALUES
(1,'EFECTIVO','Efectivo',TRUE),
(2,'YAPE','Yape',FALSE),
(3,'PLIN','Plin',FALSE),
(4,'TARJETA','Tarjeta',FALSE),
(5,'TRANSFERENCIA','Transferencia',FALSE);

CREATE TABLE tbl_tipos_movimiento (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;
INSERT INTO tbl_tipos_movimiento(id,codigo,descripcion) VALUES
(1,'VENTA','Salida por venta'),
(2,'COMPRA','Entrada por compra'),
(3,'BONIFICACION','Entrada por bonificacion'),
(4,'AJUSTE','Ajuste de inventario'),
(5,'INICIAL','Saldo inicial'),
(6,'REVERSO','Reversion de movimiento');

CREATE TABLE tbl_usuarios (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre_usuario VARCHAR(50) NOT NULL UNIQUE,
 contrasena VARCHAR(255) NOT NULL COMMENT 'Hash Argon2id o bcrypt, nunca texto plano',
 correo VARCHAR(254) UNIQUE,
 intentos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 bloqueado_hasta DATETIME(6),
 rol TINYINT UNSIGNED NOT NULL DEFAULT 2,
 activo BOOLEAN NOT NULL DEFAULT TRUE,
 creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK(activo IN (0,1)),
 FOREIGN KEY(rol) REFERENCES tbl_roles(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_unidades (
 id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(100) NOT NULL UNIQUE,
 codigo VARCHAR(8) NOT NULL UNIQUE, fraccionable BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB;
INSERT INTO tbl_unidades(nombre,codigo,fraccionable) VALUES ('Unidad','NIU',0),('Kilogramo','KGM',1),('Litro','LTR',1);
CREATE TABLE tbl_categorias (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(100) NOT NULL UNIQUE, activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;
CREATE TABLE tbl_productos (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 codigo_interno VARCHAR(50) UNIQUE, descripcion VARCHAR(200) NOT NULL,
 id_unidad TINYINT UNSIGNED NOT NULL, id_categoria SMALLINT UNSIGNED NOT NULL,
 precio_compra DECIMAL(10,4) NULL COMMENT 'Ultimo costo de adquisicion por unidad base; NULL si desconocido',
 fecha_ultimo_costo DATETIME(6),
 afectacion TINYINT UNSIGNED NOT NULL DEFAULT 4,
 motivo_revision VARCHAR(255), activo BOOLEAN NOT NULL DEFAULT TRUE,
 fecha_actualizacion DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
 CHECK(precio_compra>=0),
 FOREIGN KEY(id_unidad) REFERENCES tbl_unidades(id), FOREIGN KEY(id_categoria) REFERENCES tbl_categorias(id),
 FOREIGN KEY(afectacion) REFERENCES tbl_afectaciones(id), INDEX idx_descripcion(descripcion)
) ENGINE=InnoDB;
CREATE TABLE tbl_presentaciones (
 id MEDIUMINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_producto SMALLINT UNSIGNED NOT NULL,
 nombre VARCHAR(100) NOT NULL, codigo_barras VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
 factor_conversion DECIMAL(9,3) NOT NULL, precio_venta DECIMAL(10,4) NOT NULL,
 activo BOOLEAN NOT NULL DEFAULT TRUE,
 CHECK(codigo_barras IS NULL OR CHAR_LENGTH(TRIM(codigo_barras))>0),
 UNIQUE(id_producto,nombre), UNIQUE(id,id_producto), CHECK(factor_conversion>0), CHECK(precio_venta>=0),
 FOREIGN KEY(id_producto) REFERENCES tbl_productos(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_almacenes (
 id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(100) NOT NULL UNIQUE, activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;
INSERT INTO tbl_almacenes(nombre) VALUES ('Tienda principal');
CREATE TABLE tbl_existencias (
 id_producto SMALLINT UNSIGNED NOT NULL, id_almacen TINYINT UNSIGNED NOT NULL,
 cantidad DECIMAL(9,3) NOT NULL DEFAULT 0, stock_minimo DECIMAL(9,3) NOT NULL DEFAULT 0,
 PRIMARY KEY(id_producto,id_almacen), CHECK(stock_minimo>=0),
 FOREIGN KEY(id_producto) REFERENCES tbl_productos(id), FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_clientes (
 id MEDIUMINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(255) NOT NULL,
 tipo_documento TINYINT UNSIGNED NOT NULL DEFAULT 0,
 documento VARCHAR(20), telefono VARCHAR(30), direccion VARCHAR(255), activo BOOLEAN NOT NULL DEFAULT TRUE,
 CHECK((tipo_documento=0 AND documento IS NULL) OR (tipo_documento<>0 AND documento IS NOT NULL AND CHAR_LENGTH(documento)>0)),
 UNIQUE(tipo_documento,documento), FOREIGN KEY(tipo_documento) REFERENCES tbl_tipos_documento(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_proveedores (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(255) NOT NULL,
 tipo_documento TINYINT UNSIGNED NOT NULL DEFAULT 0,
 documento VARCHAR(20), telefono VARCHAR(30), direccion VARCHAR(255), activo BOOLEAN NOT NULL DEFAULT TRUE,
 CHECK((tipo_documento=0 AND documento IS NULL) OR (tipo_documento<>0 AND documento IS NOT NULL AND CHAR_LENGTH(documento)>0)),
 UNIQUE(tipo_documento,documento), FOREIGN KEY(tipo_documento) REFERENCES tbl_tipos_documento(id)
) ENGINE=InnoDB;

-- Dispositivos: clientes LAN, lectores fisicos y su enrutamiento temporal.
CREATE TABLE tbl_dispositivos (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identificador VARCHAR(128) NOT NULL UNIQUE,
 nombre VARCHAR(100) NOT NULL, tipo ENUM('PC','ANDROID','LECTOR_USB') NOT NULL,
 id_almacen TINYINT UNSIGNED NOT NULL, id_usuario SMALLINT UNSIGNED NULL, activo BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id), FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_lector_rutas (
 id_lector SMALLINT UNSIGNED PRIMARY KEY, id_dispositivo_destino SMALLINT UNSIGNED NOT NULL,
 id_usuario SMALLINT UNSIGNED NOT NULL, modulo ENUM('PRODUCTOS','COMPRAS','INVENTARIO','VENTAS') NOT NULL,
 token_reserva CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 vence_en DATETIME(6) NOT NULL,
 FOREIGN KEY(id_lector) REFERENCES tbl_dispositivos(id), FOREIGN KEY(id_dispositivo_destino) REFERENCES tbl_dispositivos(id), FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id)
) ENGINE=InnoDB;

-- Ventas comerciales: TODAS las operaciones reales, no solo las facturadas.
-- Cobro de caja y cierre interno incorporados después del diseño inicial.
CREATE TABLE tbl_cobros_agrupados (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, solicitud_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 id_usuario SMALLINT UNSIGNED NOT NULL, total DECIMAL(12,2) NOT NULL DEFAULT 0,
 fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id)
) ENGINE=InnoDB;

CREATE TABLE tbl_ventas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_usuario SMALLINT UNSIGNED NOT NULL,
 id_cliente MEDIUMINT UNSIGNED, id_almacen TINYINT UNSIGNED NOT NULL,
 fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 estado TINYINT UNSIGNED NOT NULL DEFAULT 1,
 estado_fiscal TINYINT UNSIGNED NOT NULL DEFAULT 1,
 solicita_comprobante BOOLEAN NULL COMMENT 'NULL si todavia no se conoce',
 total DECIMAL(12,2) NOT NULL DEFAULT 0, motivo_anulacion VARCHAR(255),
 CHECK(total>=0),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id), FOREIGN KEY(id_cliente) REFERENCES tbl_clientes(id), FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id),
 FOREIGN KEY(estado) REFERENCES tbl_estados_venta(id), FOREIGN KEY(estado_fiscal) REFERENCES tbl_estados_fiscales(id), INDEX(fecha_hora,id)
) ENGINE=InnoDB;
-- Una fila es una linea comercial real, no una segunda venta.
CREATE TABLE tbl_venta_individual (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_venta INT UNSIGNED NOT NULL,
 id_producto SMALLINT UNSIGNED NOT NULL, id_presentacion MEDIUMINT UNSIGNED NOT NULL,
 id_usuario SMALLINT UNSIGNED NOT NULL, id_dispositivo SMALLINT UNSIGNED NOT NULL,
 solicitud_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 descripcion_producto VARCHAR(200) NOT NULL, nombre_presentacion VARCHAR(100) NOT NULL,
 cantidad DECIMAL(9,3) NOT NULL, factor_conversion DECIMAL(9,3) NOT NULL,
 cantidad_base DECIMAL(9,3) NOT NULL, precio_venta DECIMAL(10,4) NOT NULL,
 descuento DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'Descuento monetario total de la linea',
 importe DECIMAL(10,2) NOT NULL, costo_unitario DECIMAL(10,4),
 tipo_operacion ENUM('ONEROSA','GRATUITA') NOT NULL DEFAULT 'ONEROSA',
 valor_referencial DECIMAL(10,4) NULL,
 CHECK((tipo_operacion='ONEROSA' AND importe>0) OR (tipo_operacion='GRATUITA' AND importe=0 AND valor_referencial IS NOT NULL AND valor_referencial>=0)),
 afectacion TINYINT UNSIGNED NOT NULL,
 fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 anulada BOOLEAN NOT NULL DEFAULT FALSE,
 UNIQUE(id_dispositivo,solicitud_id), CHECK(cantidad>0), CHECK(factor_conversion>0), CHECK(cantidad_base>0), CHECK(cantidad_base=cantidad*factor_conversion), CHECK(precio_venta>=0), CHECK(descuento>=0), CHECK(importe=ROUND(cantidad*precio_venta,2)-descuento), CHECK(importe>=0), FOREIGN KEY(id_venta) REFERENCES tbl_ventas(id), FOREIGN KEY(id_producto) REFERENCES tbl_productos(id), FOREIGN KEY(id_presentacion,id_producto) REFERENCES tbl_presentaciones(id,id_producto),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id), FOREIGN KEY(id_dispositivo) REFERENCES tbl_dispositivos(id), FOREIGN KEY(afectacion) REFERENCES tbl_afectaciones(id), INDEX(fecha_hora,id), INDEX(id_venta)
) ENGINE=InnoDB;
-- Compatibilidad conceptual: los detalles son las mismas filas, no se duplican.
CREATE ALGORITHM=TEMPTABLE VIEW tbl_venta_detalles AS SELECT * FROM tbl_venta_individual;
CREATE TABLE tbl_pagos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_venta INT UNSIGNED NOT NULL,
 medio TINYINT UNSIGNED NOT NULL DEFAULT 1,
 importe DECIMAL(10,2) NOT NULL, referencia VARCHAR(150), fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 revertido BOOLEAN NOT NULL DEFAULT FALSE, CHECK(importe>0),
 FOREIGN KEY(id_venta) REFERENCES tbl_ventas(id), FOREIGN KEY(medio) REFERENCES tbl_medios_pago(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_compras (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_usuario SMALLINT UNSIGNED NOT NULL, id_proveedor SMALLINT UNSIGNED,
 id_almacen TINYINT UNSIGNED NOT NULL, fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), recibido_en DATETIME(6),
 estado TINYINT UNSIGNED NOT NULL DEFAULT 1,
 sustento TINYINT UNSIGNED NOT NULL DEFAULT 5,
 numero_documento VARCHAR(40), observaciones VARCHAR(500), total DECIMAL(12,2) NOT NULL DEFAULT 0,
 CHECK(total>=0),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id), FOREIGN KEY(id_proveedor) REFERENCES tbl_proveedores(id), FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id),
 FOREIGN KEY(estado) REFERENCES tbl_estados_compra(id), FOREIGN KEY(sustento) REFERENCES tbl_tipos_sustento(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_compras_detalles (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_compra INT UNSIGNED NOT NULL,
 id_producto SMALLINT UNSIGNED NOT NULL, id_presentacion MEDIUMINT UNSIGNED NOT NULL,
 cantidad DECIMAL(9,3) NOT NULL, factor_conversion DECIMAL(9,3) NOT NULL, cantidad_base DECIMAL(9,3) NOT NULL,
 precio_compra DECIMAL(10,4) NOT NULL COMMENT 'Costo por presentacion', descuento DECIMAL(10,2) NOT NULL DEFAULT 0,
 importe DECIMAL(10,2) NOT NULL,
 afectacion TINYINT UNSIGNED NOT NULL DEFAULT 4,
 codigo_afectacion_documento VARCHAR(4),
 FOREIGN KEY(afectacion) REFERENCES tbl_afectaciones(id),
 CHECK(cantidad>0), CHECK(factor_conversion>0), CHECK(cantidad_base>0), CHECK(cantidad_base=cantidad*factor_conversion), CHECK(precio_compra>=0), CHECK(descuento>=0), CHECK(importe=ROUND(cantidad*precio_compra,2)-descuento), CHECK(importe>=0),
 FOREIGN KEY(id_compra) REFERENCES tbl_compras(id), FOREIGN KEY(id_presentacion,id_producto) REFERENCES tbl_presentaciones(id,id_producto)
) ENGINE=InnoDB;
CREATE TABLE tbl_bonificaciones (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_compra INT UNSIGNED NOT NULL,
 id_producto SMALLINT UNSIGNED NOT NULL, id_presentacion MEDIUMINT UNSIGNED NOT NULL,
 cantidad DECIMAL(9,3) NOT NULL, factor_conversion DECIMAL(9,3) NOT NULL, cantidad_base DECIMAL(9,3) NOT NULL,
 CHECK(cantidad>0), CHECK(factor_conversion>0), CHECK(cantidad_base>0), CHECK(cantidad_base=cantidad*factor_conversion),
 FOREIGN KEY(id_compra) REFERENCES tbl_compras(id), FOREIGN KEY(id_presentacion,id_producto) REFERENCES tbl_presentaciones(id,id_producto)
) ENGINE=InnoDB;
CREATE TABLE tbl_movimientos_inventario (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_producto SMALLINT UNSIGNED NOT NULL, id_almacen TINYINT UNSIGNED NOT NULL,
 id_usuario SMALLINT UNSIGNED NOT NULL, tipo TINYINT UNSIGNED NOT NULL,
 cantidad DECIMAL(9,3) NOT NULL COMMENT 'Firmada: positiva entrada, negativa salida',
 stock_anterior DECIMAL(9,3) NOT NULL, stock_posterior DECIMAL(9,3) NOT NULL,
 id_venta_individual INT UNSIGNED UNIQUE, id_compra_detalle INT UNSIGNED UNIQUE, id_bonificacion INT UNSIGNED UNIQUE, id_reverso_de INT UNSIGNED UNIQUE,
 motivo VARCHAR(255) NOT NULL, fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK(cantidad<>0), CHECK(stock_posterior=stock_anterior+cantidad),
 CHECK((tipo=1 AND cantidad<0 AND id_venta_individual IS NOT NULL AND id_compra_detalle IS NULL AND id_bonificacion IS NULL AND id_reverso_de IS NULL) OR
 (tipo=2 AND cantidad>0 AND id_compra_detalle IS NOT NULL AND id_venta_individual IS NULL AND id_bonificacion IS NULL AND id_reverso_de IS NULL) OR
 (tipo=3 AND cantidad>0 AND id_bonificacion IS NOT NULL AND id_venta_individual IS NULL AND id_compra_detalle IS NULL AND id_reverso_de IS NULL) OR
 (tipo=6 AND id_reverso_de IS NOT NULL AND id_venta_individual IS NULL AND id_compra_detalle IS NULL AND id_bonificacion IS NULL) OR
 (tipo IN (4,5) AND id_venta_individual IS NULL AND id_compra_detalle IS NULL AND id_bonificacion IS NULL AND id_reverso_de IS NULL)),
 FOREIGN KEY(id_producto,id_almacen) REFERENCES tbl_existencias(id_producto,id_almacen), FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id),
 FOREIGN KEY(tipo) REFERENCES tbl_tipos_movimiento(id), FOREIGN KEY(id_venta_individual) REFERENCES tbl_venta_individual(id),
 FOREIGN KEY(id_compra_detalle) REFERENCES tbl_compras_detalles(id), FOREIGN KEY(id_bonificacion) REFERENCES tbl_bonificaciones(id), FOREIGN KEY(id_reverso_de) REFERENCES tbl_movimientos_inventario(id), INDEX(id_producto,id_almacen,fecha_hora,id)
) ENGINE=InnoDB;

-- Facturacion: estructura base, no constituye un motor tributario homologado.
-- Rutas relativas ASCII a un directorio privado de Linux; hashes SHA-256 binarios.
-- El backend debe escribir archivos durables antes de publicar sus referencias.
CREATE TABLE tbl_empresa (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ruc CHAR(11) NOT NULL UNIQUE, razon_social VARCHAR(255) NOT NULL,
 direccion VARCHAR(255), regimen VARCHAR(100), activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;
CREATE TABLE tbl_series (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_empresa SMALLINT UNSIGNED NOT NULL,
 tipo TINYINT UNSIGNED NOT NULL, serie CHAR(4) NOT NULL,
 contador INT UNSIGNED NOT NULL DEFAULT 0, activo BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE(id_empresa,tipo,serie), UNIQUE(id,id_empresa,tipo),
 FOREIGN KEY(id_empresa) REFERENCES tbl_empresa(id), FOREIGN KEY(tipo) REFERENCES tbl_tipos_comprobante(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_comprobantes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_empresa SMALLINT UNSIGNED NOT NULL, id_serie SMALLINT UNSIGNED NOT NULL,
 tipo TINYINT UNSIGNED NOT NULL, correlativo INT UNSIGNED NOT NULL,
 id_cliente MEDIUMINT UNSIGNED, receptor_documento VARCHAR(20), receptor_nombre VARCHAR(255),
 fecha_emision DATETIME(6) NOT NULL, moneda CHAR(3) NOT NULL DEFAULT 'PEN',
 total DECIMAL(12,2) NOT NULL, total_igv DECIMAL(12,2) NOT NULL,
 ruta_xml VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin, hash_xml BINARY(32), tamano_xml INT UNSIGNED, ruta_pdf VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin, hash_pdf BINARY(32), tamano_pdf INT UNSIGNED, id_comprobante_referencia INT UNSIGNED,
 estado TINYINT UNSIGNED NOT NULL DEFAULT 1,
 CHECK((ruta_xml IS NULL AND hash_xml IS NULL AND tamano_xml IS NULL) OR (ruta_xml IS NOT NULL AND hash_xml IS NOT NULL AND tamano_xml IS NOT NULL AND tamano_xml>0)), CHECK((ruta_pdf IS NULL AND hash_pdf IS NULL AND tamano_pdf IS NULL) OR (ruta_pdf IS NOT NULL AND hash_pdf IS NOT NULL AND tamano_pdf IS NOT NULL AND tamano_pdf>0)), CHECK(correlativo>0), CHECK(total>=0), CHECK(total_igv>=0),
 UNIQUE(id_serie,correlativo), FOREIGN KEY(id_serie,id_empresa,tipo) REFERENCES tbl_series(id,id_empresa,tipo),
 FOREIGN KEY(id_cliente) REFERENCES tbl_clientes(id), FOREIGN KEY(id_comprobante_referencia) REFERENCES tbl_comprobantes(id), FOREIGN KEY(estado) REFERENCES tbl_estados_envio(id)
) ENGINE=InnoDB;
-- Solo operaciones completas, con agrupacion validada segun normativa.
-- Una venta tiene una unica asignacion de emision original; notas referencian el comprobante original.
CREATE TABLE tbl_comprobante_ventas (
 id_venta INT UNSIGNED PRIMARY KEY, id_comprobante INT UNSIGNED NOT NULL,
 FOREIGN KEY(id_venta) REFERENCES tbl_ventas(id), FOREIGN KEY(id_comprobante) REFERENCES tbl_comprobantes(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_comprobante_detalles (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_comprobante INT UNSIGNED NOT NULL,
 id_venta_individual INT UNSIGNED NULL, descripcion VARCHAR(255) NOT NULL, codigo_unidad VARCHAR(8) NOT NULL,
 cantidad DECIMAL(16,6) NOT NULL, valor_unitario DECIMAL(16,6) NOT NULL, precio_unitario DECIMAL(16,6) NOT NULL,
 valor_referencial DECIMAL(16,6) NULL,
 descuento DECIMAL(10,2) NOT NULL DEFAULT 0, codigo_afectacion_sunat VARCHAR(4) NOT NULL,
 base_imponible DECIMAL(10,2) NOT NULL, igv DECIMAL(10,2) NOT NULL, importe DECIMAL(10,2) NOT NULL,
 CHECK(cantidad>0), FOREIGN KEY(id_comprobante) REFERENCES tbl_comprobantes(id), FOREIGN KEY(id_venta_individual) REFERENCES tbl_venta_individual(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_envios_sunat (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_comprobante INT UNSIGNED NOT NULL,
 intento INT UNSIGNED NOT NULL, enviado_en DATETIME(6), recibido_en DATETIME(6), ticket VARCHAR(100),
 codigo_respuesta VARCHAR(40), mensaje TEXT, ruta_cdr VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin, hash_cdr BINARY(32), tamano_cdr INT UNSIGNED, ruta_zip_envio VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin, hash_zip_envio BINARY(32), tamano_zip_envio INT UNSIGNED,
 CHECK((ruta_cdr IS NULL AND hash_cdr IS NULL AND tamano_cdr IS NULL) OR (ruta_cdr IS NOT NULL AND hash_cdr IS NOT NULL AND tamano_cdr IS NOT NULL AND tamano_cdr>0)),
 CHECK((ruta_zip_envio IS NULL AND hash_zip_envio IS NULL AND tamano_zip_envio IS NULL) OR (ruta_zip_envio IS NOT NULL AND hash_zip_envio IS NOT NULL AND tamano_zip_envio IS NOT NULL AND tamano_zip_envio>0)),
 UNIQUE(id_comprobante,intento), FOREIGN KEY(id_comprobante) REFERENCES tbl_comprobantes(id)
) ENGINE=InnoDB;
CREATE TABLE tbl_cola_envios (
 id_comprobante INT UNSIGNED PRIMARY KEY, siguiente_intento DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 reservado_hasta DATETIME(6), intentos INT UNSIGNED NOT NULL DEFAULT 0, ultimo_error TEXT,
 FOREIGN KEY(id_comprobante) REFERENCES tbl_comprobantes(id), INDEX(siguiente_intento)
) ENGINE=InnoDB;
CREATE TABLE tbl_auditoria (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_usuario SMALLINT UNSIGNED, id_dispositivo SMALLINT UNSIGNED,
 entidad VARCHAR(60) NOT NULL, id_entidad VARCHAR(80) NOT NULL, accion VARCHAR(50) NOT NULL,
 detalle TEXT, fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id), FOREIGN KEY(id_dispositivo) REFERENCES tbl_dispositivos(id), INDEX(entidad,id_entidad,fecha_hora)
) ENGINE=InnoDB;

CREATE VIEW vw_estados AS
SELECT 'rol' AS dominio, id, codigo, descripcion FROM tbl_roles
UNION ALL
SELECT 'documento' AS dominio, id, codigo, descripcion FROM tbl_tipos_documento
UNION ALL
SELECT 'afectacion' AS dominio, id, codigo, descripcion FROM tbl_afectaciones
UNION ALL
SELECT 'venta' AS dominio, id, codigo, descripcion FROM tbl_estados_venta
UNION ALL
SELECT 'compra' AS dominio, id, codigo, descripcion FROM tbl_estados_compra
UNION ALL
SELECT 'sustento' AS dominio, id, codigo, descripcion FROM tbl_tipos_sustento
UNION ALL
SELECT 'comprobante' AS dominio, id, codigo, descripcion FROM tbl_tipos_comprobante
UNION ALL
SELECT 'fiscal' AS dominio, id, codigo, descripcion FROM tbl_estados_fiscales
UNION ALL
SELECT 'envio' AS dominio, id, codigo, descripcion FROM tbl_estados_envio
UNION ALL
SELECT 'pago' AS dominio, id, codigo, descripcion FROM tbl_medios_pago
UNION ALL
SELECT 'movimiento' AS dominio, id, codigo, descripcion FROM tbl_tipos_movimiento;

CREATE TABLE tbl_cierres_caja (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 fecha DATE NOT NULL,
 id_almacen TINYINT UNSIGNED NOT NULL,
 id_usuario SMALLINT UNSIGNED NOT NULL,
 arrastre DECIMAL(12,2) NOT NULL DEFAULT 0,
 creados INT UNSIGNED NOT NULL DEFAULT 0,
 creados_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE(fecha,id_almacen),
 FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id)
) ENGINE=InnoDB;

ALTER TABLE tbl_ventas
 ADD COLUMN id_cierre INT UNSIGNED NULL,
 ADD FOREIGN KEY (id_cierre) REFERENCES tbl_cierres_caja(id);

ALTER TABLE tbl_venta_individual
 MODIFY COLUMN id_venta INT UNSIGNED NULL,
 ADD COLUMN id_almacen TINYINT UNSIGNED NULL,
 ADD COLUMN solicita_comprobante BOOLEAN NULL,
 ADD FOREIGN KEY (id_almacen) REFERENCES tbl_almacenes(id);

UPDATE tbl_venta_individual i JOIN tbl_ventas v ON v.id=i.id_venta
 SET i.id_almacen=v.id_almacen,i.solicita_comprobante=v.solicita_comprobante;

ALTER TABLE tbl_venta_individual
 ADD CHECK (id_venta IS NOT NULL OR id_almacen IS NOT NULL),
 ADD INDEX idx_linea_cierre (id_almacen,id_venta,fecha_hora,id);

-- Asociación histórica para los cobros que se confirmaron sobre cabeceras anteriores.
CREATE TABLE tbl_cobro_ventas (
 id_venta INT UNSIGNED PRIMARY KEY, id_cobro INT UNSIGNED NOT NULL,
 FOREIGN KEY(id_venta) REFERENCES tbl_ventas(id),
 FOREIGN KEY(id_cobro) REFERENCES tbl_cobros_agrupados(id)
) ENGINE=InnoDB;

CREATE TABLE tbl_cobro_lineas (
 id_linea INT UNSIGNED PRIMARY KEY,
 id_cobro INT UNSIGNED NOT NULL,
 FOREIGN KEY(id_linea) REFERENCES tbl_venta_individual(id),
 FOREIGN KEY(id_cobro) REFERENCES tbl_cobros_agrupados(id)
) ENGINE=InnoDB;

ALTER TABLE tbl_pagos
 MODIFY COLUMN id_venta INT UNSIGNED NULL,
 ADD COLUMN id_cobro INT UNSIGNED NULL UNIQUE,
 ADD FOREIGN KEY (id_cobro) REFERENCES tbl_cobros_agrupados(id),
 ADD CHECK ((id_venta IS NULL) <> (id_cobro IS NULL));

CREATE VIEW vw_ventas_individuales_hoy AS
 SELECT vi.*, COALESCE(v.estado, IF(vi.anulada,2,1)) AS estado, v.estado_fiscal
 FROM tbl_venta_individual vi LEFT JOIN tbl_ventas v ON v.id=vi.id_venta
 WHERE vi.fecha_hora>=CURRENT_DATE AND vi.fecha_hora<CURRENT_DATE+INTERVAL 1 DAY;
CREATE VIEW vw_stock_alertas AS
 SELECT e.*, p.descripcion, (e.cantidad<0) AS stock_negativo, (e.cantidad<=e.stock_minimo) AS stock_bajo
 FROM tbl_existencias e JOIN tbl_productos p ON p.id=e.id_producto;
CREATE VIEW vw_ventas_pendientes_emision AS
 SELECT v.* FROM tbl_ventas v LEFT JOIN tbl_comprobante_ventas cv ON cv.id_venta=v.id
 WHERE v.estado=1 AND v.id_cierre IS NULL AND cv.id_venta IS NULL;

-- Operacion atomica de referencia para el caso de UNA venta real de una sola linea.
-- El backend solo debe invocarla tras confirmar que el escaneo representa una venta pagada.
-- Para una compra del cliente con varias lineas, usar una unica cabecera y transaccion
-- en el backend; no invocar este procedimiento por cada linea de esa misma operacion.
-- Las rutas de lector hacia otros modulos NO deben invocar este procedimiento.
DELIMITER $$
CREATE PROCEDURE sp_registrar_venta_individual(
 IN p_usuario SMALLINT UNSIGNED, IN p_dispositivo SMALLINT UNSIGNED,
 IN p_presentacion MEDIUMINT UNSIGNED, IN p_cantidad DECIMAL(9,3),
 IN p_solicitud CHAR(36), IN p_solicita_comprobante BOOLEAN
)
principal: BEGIN
 DECLARE v_almacen TINYINT UNSIGNED;
 DECLARE v_producto SMALLINT UNSIGNED;
 DECLARE v_venta INT UNSIGNED;
 DECLARE v_linea INT UNSIGNED;
 DECLARE v_factor DECIMAL(9,3);
 DECLARE v_precio DECIMAL(10,4);
 DECLARE v_costo DECIMAL(10,4);
 DECLARE v_base DECIMAL(9,3);
 DECLARE v_importe DECIMAL(10,2);
 DECLARE v_stock DECIMAL(9,3);
 DECLARE v_stock_final DECIMAL(9,3);
 DECLARE v_descripcion VARCHAR(200);
 DECLARE v_presentacion VARCHAR(100);
 DECLARE v_afectacion TINYINT UNSIGNED;
 DECLARE v_fraccionable BOOLEAN;
 DECLARE v_fecha DATETIME(6);
 DECLARE v_existing_p MEDIUMINT UNSIGNED;
 DECLARE v_existing_q DECIMAL(9,3);
 DECLARE v_existing_u SMALLINT UNSIGNED;
 DECLARE v_existing_solicita BOOLEAN;
 DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
 IF p_usuario IS NULL OR p_dispositivo IS NULL OR p_presentacion IS NULL OR p_cantidad IS NULL OR p_cantidad<=0 OR p_solicitud IS NULL OR CHAR_LENGTH(TRIM(p_solicitud))<>36 THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cantidad o identificador de solicitud invalido';
 END IF;
 START TRANSACTION;
 SET v_fecha=CURRENT_TIMESTAMP(6);
 -- Serializa solicitudes del mismo dispositivo; reintentos conservan la misma clave.
 SELECT id_almacen INTO v_almacen FROM tbl_dispositivos WHERE id=p_dispositivo AND activo=TRUE FOR UPDATE;
 IF v_almacen IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Dispositivo no habilitado'; END IF;
 IF NOT EXISTS(SELECT 1 FROM tbl_usuarios WHERE id=p_usuario AND activo=TRUE AND (bloqueado_hasta IS NULL OR bloqueado_hasta<=v_fecha)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Usuario no habilitado';
 END IF;
 SELECT MAX(id) INTO v_linea FROM tbl_venta_individual WHERE id_dispositivo=p_dispositivo AND solicitud_id=p_solicitud;
 IF v_linea IS NOT NULL THEN
  SELECT vi.id_presentacion,vi.cantidad,vi.id_usuario,v.solicita_comprobante INTO v_existing_p,v_existing_q,v_existing_u,v_existing_solicita
   FROM tbl_venta_individual vi JOIN tbl_ventas v ON v.id=vi.id_venta WHERE vi.id=v_linea;
  IF v_existing_p<>p_presentacion OR v_existing_q<>p_cantidad OR v_existing_u<>p_usuario OR NOT (v_existing_solicita <=> p_solicita_comprobante) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Clave de solicitud ya usada con otros datos';
  END IF;
  COMMIT;
  SELECT vi.id,vi.id_venta,vi.importe,m.stock_posterior,(m.stock_posterior<0) AS advertencia_stock,TRUE AS repetida
   FROM tbl_venta_individual vi JOIN tbl_movimientos_inventario m ON m.id_venta_individual=vi.id WHERE vi.id=v_linea;
  LEAVE principal;
 END IF;
 IF EXISTS(SELECT 1 FROM tbl_lector_rutas WHERE id_lector=p_dispositivo) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Lector reservado; resolver su ruta antes de registrar una venta';
 END IF;
 SELECT pr.id_producto,pr.factor_conversion,pr.precio_venta,pr.nombre,p.descripcion,p.precio_compra,p.afectacion,u.fraccionable
 INTO v_producto,v_factor,v_precio,v_presentacion,v_descripcion,v_costo,v_afectacion,v_fraccionable
 FROM tbl_presentaciones pr JOIN tbl_productos p ON p.id=pr.id_producto JOIN tbl_unidades u ON u.id=p.id_unidad
 WHERE pr.id=p_presentacion AND pr.activo=TRUE AND p.activo=TRUE FOR UPDATE;
 IF v_producto IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Presentacion no habilitada'; END IF;
 SET v_base=ROUND(p_cantidad*v_factor,3);
 IF v_base<>p_cantidad*v_factor OR v_base<=0 OR (v_fraccionable=FALSE AND v_base<>TRUNCATE(v_base,0)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cantidad incompatible con la unidad base';
 END IF;
 SET v_importe=ROUND(p_cantidad*v_precio,2);
 IF v_importe<=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Una entrega gratuita requiere un flujo explicito, no una venta pagada'; END IF;
 INSERT INTO tbl_existencias(id_producto,id_almacen,cantidad) VALUES(v_producto,v_almacen,0)
 ON DUPLICATE KEY UPDATE id_producto=VALUES(id_producto);
 SELECT cantidad INTO v_stock FROM tbl_existencias WHERE id_producto=v_producto AND id_almacen=v_almacen FOR UPDATE;
 SET v_stock_final=v_stock-v_base;
 INSERT INTO tbl_ventas(id_usuario,id_almacen,fecha_hora,estado_fiscal,solicita_comprobante,total)
 VALUES(p_usuario,v_almacen,v_fecha,IF(v_afectacion=4,3,1),p_solicita_comprobante,v_importe);
 SET v_venta=LAST_INSERT_ID();
 INSERT INTO tbl_venta_individual(id_venta,id_producto,id_presentacion,id_usuario,id_dispositivo,solicitud_id,descripcion_producto,nombre_presentacion,cantidad,factor_conversion,cantidad_base,precio_venta,importe,costo_unitario,afectacion,fecha_hora)
 VALUES(v_venta,v_producto,p_presentacion,p_usuario,p_dispositivo,p_solicitud,v_descripcion,v_presentacion,p_cantidad,v_factor,v_base,v_precio,v_importe,v_costo,v_afectacion,v_fecha);
 SET v_linea=LAST_INSERT_ID();
 IF NOT EXISTS(SELECT 1 FROM tbl_medios_pago WHERE id=1 AND habilitado=TRUE) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Medio efectivo deshabilitado';
 END IF;
 IF v_importe>0 THEN INSERT INTO tbl_pagos(id_venta,medio,importe,fecha_hora) VALUES(v_venta,1,v_importe,v_fecha); END IF;
 UPDATE tbl_existencias SET cantidad=v_stock_final WHERE id_producto=v_producto AND id_almacen=v_almacen;
 INSERT INTO tbl_movimientos_inventario(id_producto,id_almacen,id_usuario,tipo,cantidad,stock_anterior,stock_posterior,id_venta_individual,motivo,fecha_hora)
 VALUES(v_producto,v_almacen,p_usuario,1,-v_base,v_stock,v_stock_final,v_linea,'Venta individual registrada',v_fecha);
 COMMIT;
 SELECT v_linea AS id,v_venta AS id_venta,v_importe AS importe,v_stock_final AS stock_posterior,(v_stock_final<0) AS advertencia_stock,FALSE AS repetida;
END$$
DELIMITER ;

-- Captura vigente para caja: conserva la línea y el stock sin crear cabecera ni pago.
DELIMITER $$
CREATE PROCEDURE sp_registrar_linea_caja(
 IN p_usuario SMALLINT UNSIGNED, IN p_dispositivo SMALLINT UNSIGNED,
 IN p_presentacion MEDIUMINT UNSIGNED, IN p_cantidad DECIMAL(9,3),
 IN p_solicitud CHAR(36), IN p_solicita_comprobante BOOLEAN
)
principal: BEGIN
 DECLARE v_almacen TINYINT UNSIGNED;
 DECLARE v_producto SMALLINT UNSIGNED;
 DECLARE v_linea INT UNSIGNED;
 DECLARE v_factor DECIMAL(9,3);
 DECLARE v_precio DECIMAL(10,4);
 DECLARE v_costo DECIMAL(10,4);
 DECLARE v_base DECIMAL(9,3);
 DECLARE v_importe DECIMAL(10,2);
 DECLARE v_stock DECIMAL(9,3);
 DECLARE v_stock_final DECIMAL(9,3);
 DECLARE v_descripcion VARCHAR(200);
 DECLARE v_presentacion VARCHAR(100);
 DECLARE v_afectacion TINYINT UNSIGNED;
 DECLARE v_fraccionable BOOLEAN;
 DECLARE v_fecha DATETIME(6);
 DECLARE v_existing_p MEDIUMINT UNSIGNED;
 DECLARE v_existing_q DECIMAL(9,3);
 DECLARE v_existing_u SMALLINT UNSIGNED;
 DECLARE v_existing_solicita BOOLEAN;
 DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
 IF p_usuario IS NULL OR p_dispositivo IS NULL OR p_presentacion IS NULL OR p_cantidad IS NULL OR p_cantidad<=0 OR p_solicitud IS NULL OR CHAR_LENGTH(TRIM(p_solicitud))<>36 THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cantidad o identificador de solicitud invalido';
 END IF;
 START TRANSACTION;
 SET v_fecha=CURRENT_TIMESTAMP(6);
 -- Serializa solicitudes del mismo dispositivo; reintentos conservan la misma clave.
 SELECT id_almacen INTO v_almacen FROM tbl_dispositivos WHERE id=p_dispositivo AND activo=TRUE FOR UPDATE;
 IF v_almacen IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Dispositivo no habilitado'; END IF;
 IF NOT EXISTS(SELECT 1 FROM tbl_usuarios WHERE id=p_usuario AND activo=TRUE AND (bloqueado_hasta IS NULL OR bloqueado_hasta<=v_fecha)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Usuario no habilitado';
 END IF;
 SELECT MAX(id) INTO v_linea FROM tbl_venta_individual WHERE id_dispositivo=p_dispositivo AND solicitud_id=p_solicitud;
 IF v_linea IS NOT NULL THEN
  SELECT vi.id_presentacion,vi.cantidad,vi.id_usuario,vi.solicita_comprobante INTO v_existing_p,v_existing_q,v_existing_u,v_existing_solicita
   FROM tbl_venta_individual vi WHERE vi.id=v_linea;
  IF v_existing_p<>p_presentacion OR v_existing_q<>p_cantidad OR v_existing_u<>p_usuario OR NOT (v_existing_solicita <=> p_solicita_comprobante) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Clave de solicitud ya usada con otros datos';
  END IF;
  COMMIT;
  SELECT vi.id,vi.id_venta,vi.importe,m.stock_posterior,(m.stock_posterior<0) AS advertencia_stock,TRUE AS repetida
   FROM tbl_venta_individual vi JOIN tbl_movimientos_inventario m ON m.id_venta_individual=vi.id WHERE vi.id=v_linea;
  LEAVE principal;
 END IF;
 IF EXISTS(SELECT 1 FROM tbl_lector_rutas WHERE id_lector=p_dispositivo) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Lector reservado; resolver su ruta antes de registrar una venta';
 END IF;
 SELECT pr.id_producto,pr.factor_conversion,pr.precio_venta,pr.nombre,p.descripcion,p.precio_compra,p.afectacion,u.fraccionable
 INTO v_producto,v_factor,v_precio,v_presentacion,v_descripcion,v_costo,v_afectacion,v_fraccionable
 FROM tbl_presentaciones pr JOIN tbl_productos p ON p.id=pr.id_producto JOIN tbl_unidades u ON u.id=p.id_unidad
 WHERE pr.id=p_presentacion AND pr.activo=TRUE AND p.activo=TRUE FOR UPDATE;
 IF v_producto IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Presentacion no habilitada'; END IF;
 SET v_base=ROUND(p_cantidad*v_factor,3);
 IF v_base<>p_cantidad*v_factor OR v_base<=0 OR (v_fraccionable=FALSE AND v_base<>TRUNCATE(v_base,0)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cantidad incompatible con la unidad base';
 END IF;
 SET v_importe=ROUND(p_cantidad*v_precio,2);
 IF v_importe<=0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Una entrega gratuita requiere un flujo explicito, no una venta pagada'; END IF;
 INSERT INTO tbl_existencias(id_producto,id_almacen,cantidad) VALUES(v_producto,v_almacen,0)
 ON DUPLICATE KEY UPDATE id_producto=VALUES(id_producto);
 SELECT cantidad INTO v_stock FROM tbl_existencias WHERE id_producto=v_producto AND id_almacen=v_almacen FOR UPDATE;
 SET v_stock_final=v_stock-v_base;
 INSERT INTO tbl_venta_individual(id_almacen,solicita_comprobante,id_producto,id_presentacion,id_usuario,id_dispositivo,solicitud_id,descripcion_producto,nombre_presentacion,cantidad,factor_conversion,cantidad_base,precio_venta,importe,costo_unitario,afectacion,fecha_hora)
 VALUES(v_almacen,p_solicita_comprobante,v_producto,p_presentacion,p_usuario,p_dispositivo,p_solicitud,v_descripcion,v_presentacion,p_cantidad,v_factor,v_base,v_precio,v_importe,v_costo,v_afectacion,v_fecha);
 SET v_linea=LAST_INSERT_ID();
 UPDATE tbl_existencias SET cantidad=v_stock_final WHERE id_producto=v_producto AND id_almacen=v_almacen;
 INSERT INTO tbl_movimientos_inventario(id_producto,id_almacen,id_usuario,tipo,cantidad,stock_anterior,stock_posterior,id_venta_individual,motivo,fecha_hora)
 VALUES(v_producto,v_almacen,p_usuario,1,-v_base,v_stock,v_stock_final,v_linea,'Venta individual registrada',v_fecha);
 COMMIT;
 SELECT v_linea AS id,NULL AS id_venta,v_importe AS importe,v_stock_final AS stock_posterior,(v_stock_final<0) AS advertencia_stock,FALSE AS repetida;
END$$
DELIMITER ;
