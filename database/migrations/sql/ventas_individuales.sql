CREATE TABLE tbl_tipos_documento (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO tbl_tipos_documento(id,codigo,descripcion) VALUES
(0,'SIN_DOCUMENTO','Sin documento'),
(1,'DNI','DNI'),
(2,'RUC','RUC'),
(3,'CE','Carnet de extranjeria');

CREATE TABLE tbl_estados_venta (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO tbl_estados_venta(id,codigo,descripcion) VALUES
(1,'REGISTRADA','Venta registrada'),
(2,'ANULADA','Venta anulada');

CREATE TABLE tbl_estados_fiscales (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO tbl_estados_fiscales(id,codigo,descripcion) VALUES
(1,'PENDIENTE','Pendiente de emision'),
(2,'EMITIDO','Comprobante emitido'),
(3,'REVISION','Requiere revision');

CREATE TABLE tbl_medios_pago (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL, habilitado BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO tbl_medios_pago(id,codigo,descripcion,habilitado) VALUES
(1,'EFECTIVO','Efectivo',TRUE),
(2,'YAPE','Yape',FALSE),
(3,'PLIN','Plin',FALSE),
(4,'TARJETA','Tarjeta',FALSE),
(5,'TRANSFERENCIA','Transferencia',FALSE);

CREATE TABLE tbl_clientes (
 id MEDIUMINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(255) NOT NULL,
 tipo_documento TINYINT UNSIGNED NOT NULL DEFAULT 0,
 documento VARCHAR(20), telefono VARCHAR(30), direccion VARCHAR(255), activo BOOLEAN NOT NULL DEFAULT TRUE,
 CHECK((tipo_documento=0 AND documento IS NULL) OR (tipo_documento<>0 AND documento IS NOT NULL AND CHAR_LENGTH(documento)>0)),
 UNIQUE(tipo_documento,documento), FOREIGN KEY(tipo_documento) REFERENCES tbl_tipos_documento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE tbl_dispositivos (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identificador VARCHAR(128) NOT NULL UNIQUE,
 nombre VARCHAR(100) NOT NULL, tipo ENUM('PC','ANDROID','LECTOR_USB') NOT NULL,
 id_almacen TINYINT UNSIGNED NOT NULL, id_usuario SMALLINT UNSIGNED NULL, activo BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id), FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE tbl_lector_rutas (
 id_lector SMALLINT UNSIGNED PRIMARY KEY, id_dispositivo_destino SMALLINT UNSIGNED NOT NULL,
 id_usuario SMALLINT UNSIGNED NOT NULL, modulo ENUM('PRODUCTOS','COMPRAS','INVENTARIO','VENTAS') NOT NULL,
 token_reserva CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 vence_en DATETIME(6) NOT NULL,
 FOREIGN KEY(id_lector) REFERENCES tbl_dispositivos(id), FOREIGN KEY(id_dispositivo_destino) REFERENCES tbl_dispositivos(id), FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE tbl_pagos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_venta INT UNSIGNED NOT NULL,
 medio TINYINT UNSIGNED NOT NULL DEFAULT 1,
 importe DECIMAL(10,2) NOT NULL, referencia VARCHAR(150), fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 revertido BOOLEAN NOT NULL DEFAULT FALSE, CHECK(importe>0),
 FOREIGN KEY(id_venta) REFERENCES tbl_ventas(id), FOREIGN KEY(medio) REFERENCES tbl_medios_pago(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE ALGORITHM=TEMPTABLE VIEW tbl_venta_detalles AS SELECT * FROM tbl_venta_individual;

CREATE VIEW vw_ventas_individuales_hoy AS
 SELECT vi.*, v.estado, v.estado_fiscal, v.id_almacen
 FROM tbl_venta_individual vi JOIN tbl_ventas v ON v.id=vi.id_venta
 WHERE vi.fecha_hora>=CURRENT_DATE AND vi.fecha_hora<CURRENT_DATE+INTERVAL 1 DAY;

ALTER TABLE tbl_movimientos_inventario ADD CONSTRAINT fk_movimiento_venta_individual FOREIGN KEY (id_venta_individual) REFERENCES tbl_venta_individual(id);
