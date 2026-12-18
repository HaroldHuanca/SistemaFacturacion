CREATE TABLE IF NOT EXISTS tbl_tipos_comprobante (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

INSERT INTO tbl_tipos_comprobante(id,codigo,descripcion) VALUES
(1,'01','Factura'),
(3,'03','Boleta'),
(7,'07','Nota de credito'),
(8,'08','Nota de debito') ON DUPLICATE KEY UPDATE id=id;

CREATE TABLE IF NOT EXISTS tbl_estados_envio (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

INSERT INTO tbl_estados_envio(id,codigo,descripcion) VALUES
(1,'PENDIENTE','Pendiente'),
(2,'ENVIANDO','En proceso'),
(3,'POR_CONFIRMAR','Resultado incierto'),
(4,'ACEPTADO','Aceptado'),
(5,'OBSERVADO','Aceptado con observaciones'),
(6,'RECHAZADO','Rechazado'),
(7,'ERROR','Error temporal') ON DUPLICATE KEY UPDATE id=id;

CREATE TABLE IF NOT EXISTS tbl_empresa (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ruc CHAR(11) NOT NULL UNIQUE, razon_social VARCHAR(255) NOT NULL,
 direccion VARCHAR(255), regimen VARCHAR(100), activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tbl_series (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_empresa SMALLINT UNSIGNED NOT NULL,
 tipo TINYINT UNSIGNED NOT NULL, serie CHAR(4) NOT NULL,
 contador INT UNSIGNED NOT NULL DEFAULT 0, activo BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE(id_empresa,tipo,serie), UNIQUE(id,id_empresa,tipo),
 FOREIGN KEY(id_empresa) REFERENCES tbl_empresa(id), FOREIGN KEY(tipo) REFERENCES tbl_tipos_comprobante(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tbl_comprobantes (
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

CREATE TABLE IF NOT EXISTS tbl_comprobante_ventas (
 id_venta INT UNSIGNED PRIMARY KEY, id_comprobante INT UNSIGNED NOT NULL,
 FOREIGN KEY(id_venta) REFERENCES tbl_ventas(id), FOREIGN KEY(id_comprobante) REFERENCES tbl_comprobantes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tbl_comprobante_detalles (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_comprobante INT UNSIGNED NOT NULL,
 id_venta_individual INT UNSIGNED NULL, descripcion VARCHAR(255) NOT NULL, codigo_unidad VARCHAR(8) NOT NULL,
 cantidad DECIMAL(16,6) NOT NULL, valor_unitario DECIMAL(16,6) NOT NULL, precio_unitario DECIMAL(16,6) NOT NULL,
 valor_referencial DECIMAL(16,6) NULL,
 descuento DECIMAL(10,2) NOT NULL DEFAULT 0, codigo_afectacion_sunat VARCHAR(4) NOT NULL,
 base_imponible DECIMAL(10,2) NOT NULL, igv DECIMAL(10,2) NOT NULL, importe DECIMAL(10,2) NOT NULL,
 CHECK(cantidad>0), FOREIGN KEY(id_comprobante) REFERENCES tbl_comprobantes(id), FOREIGN KEY(id_venta_individual) REFERENCES tbl_venta_individual(id)
) ENGINE=InnoDB;

CREATE OR REPLACE VIEW vw_ventas_pendientes_emision AS
 SELECT v.* FROM tbl_ventas v
 WHERE v.estado=1 AND v.id_cierre IS NULL AND v.estado_fiscal<>2;
