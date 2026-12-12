CREATE TABLE tbl_estados_compra (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO tbl_estados_compra(id,codigo,descripcion) VALUES
(1,'BORRADOR','Compra pendiente de recepcion'),
(2,'RECIBIDA','Mercaderia recibida'),
(3,'ANULADA','Compra anulada');

CREATE TABLE tbl_tipos_sustento (
 id TINYINT UNSIGNED PRIMARY KEY, codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO tbl_tipos_sustento(id,codigo,descripcion) VALUES
(1,'FACTURA','Factura'),
(2,'BOLETA','Boleta'),
(3,'NOTA_PEDIDO','Nota de pedido sin valor tributario'),
(4,'LIQUIDACION_COMPRA','Liquidacion de compra'),
(5,'SIN_SUSTENTO','Sin sustento tributario');

CREATE TABLE tbl_proveedores (
 id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(255) NOT NULL,
 tipo_documento TINYINT UNSIGNED NOT NULL DEFAULT 0,
 documento VARCHAR(20), telefono VARCHAR(30), direccion VARCHAR(255), activo BOOLEAN NOT NULL DEFAULT TRUE,
 CHECK((tipo_documento=0 AND documento IS NULL) OR (tipo_documento<>0 AND documento IS NOT NULL AND CHAR_LENGTH(documento)>0)),
 UNIQUE(tipo_documento,documento), FOREIGN KEY(tipo_documento) REFERENCES tbl_tipos_documento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE tbl_compras (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_usuario SMALLINT UNSIGNED NOT NULL, id_proveedor SMALLINT UNSIGNED,
 id_almacen TINYINT UNSIGNED NOT NULL, fecha_hora DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), recibido_en DATETIME(6),
 estado TINYINT UNSIGNED NOT NULL DEFAULT 1,
 sustento TINYINT UNSIGNED NOT NULL DEFAULT 5,
 numero_documento VARCHAR(40), observaciones VARCHAR(500), total DECIMAL(12,2) NOT NULL DEFAULT 0,
 CHECK(total>=0),
 FOREIGN KEY(id_usuario) REFERENCES tbl_usuarios(id), FOREIGN KEY(id_proveedor) REFERENCES tbl_proveedores(id), FOREIGN KEY(id_almacen) REFERENCES tbl_almacenes(id),
 FOREIGN KEY(estado) REFERENCES tbl_estados_compra(id), FOREIGN KEY(sustento) REFERENCES tbl_tipos_sustento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE tbl_bonificaciones (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_compra INT UNSIGNED NOT NULL,
 id_producto SMALLINT UNSIGNED NOT NULL, id_presentacion MEDIUMINT UNSIGNED NOT NULL,
 cantidad DECIMAL(9,3) NOT NULL, factor_conversion DECIMAL(9,3) NOT NULL, cantidad_base DECIMAL(9,3) NOT NULL,
 CHECK(cantidad>0), CHECK(factor_conversion>0), CHECK(cantidad_base>0), CHECK(cantidad_base=cantidad*factor_conversion),
 FOREIGN KEY(id_compra) REFERENCES tbl_compras(id), FOREIGN KEY(id_presentacion,id_producto) REFERENCES tbl_presentaciones(id,id_producto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

ALTER TABLE tbl_movimientos_inventario ADD CONSTRAINT fk_movimiento_compra_detalle FOREIGN KEY (id_compra_detalle) REFERENCES tbl_compras_detalles(id), ADD CONSTRAINT fk_movimiento_bonificacion FOREIGN KEY (id_bonificacion) REFERENCES tbl_bonificaciones(id);
