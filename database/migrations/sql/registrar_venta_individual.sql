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
END
