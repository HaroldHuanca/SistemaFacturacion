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
