-- Minimarket POS - esquema completo (17 modulos)
CREATE TABLE IF NOT EXISTS sucursales (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  direccion VARCHAR(255) DEFAULT '',
  telefono VARCHAR(50) DEFAULT '',
  activa TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  usuario VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('admin','cajero') NOT NULL DEFAULT 'cajero',
  sucursal_id INT UNSIGNED NULL,
  permisos JSON NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_usuarios_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS configuraciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sucursal_id INT UNSIGNED NOT NULL,
  clave VARCHAR(80) NOT NULL,
  valor TEXT,
  UNIQUE KEY uq_config (sucursal_id, clave),
  CONSTRAINT fk_config_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS departamentos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS proveedores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(160) NOT NULL,
  telefono VARCHAR(60) DEFAULT '',
  rfc VARCHAR(40) DEFAULT '',
  email VARCHAR(160) DEFAULT '',
  direccion VARCHAR(255) DEFAULT '',
  disponible_global TINYINT(1) NOT NULL DEFAULT 1,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS productos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo_barras VARCHAR(80) NULL,
  descripcion VARCHAR(255) NOT NULL,
  departamento_id INT UNSIGNED NULL,
  proveedor_id INT UNSIGNED NULL,
  precio_costo DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_venta DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_mayoreo DECIMAL(14,2) NOT NULL DEFAULT 0,
  tipo_venta ENUM('unidad','granel','paquete') NOT NULL DEFAULT 'unidad',
  usa_inventario TINYINT(1) NOT NULL DEFAULT 1,
  usa_vencimiento TINYINT(1) NOT NULL DEFAULT 0,
  imagen VARCHAR(255) DEFAULT '',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prod_codigo (codigo_barras),
  CONSTRAINT fk_prod_depto FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE SET NULL,
  CONSTRAINT fk_prod_proveedor FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS producto_sucursal (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  stock DECIMAL(16,3) NOT NULL DEFAULT 0,
  minimo DECIMAL(16,3) NOT NULL DEFAULT 0,
  maximo DECIMAL(16,3) NOT NULL DEFAULT 0,
  fecha_vencimiento DATE NULL,
  UNIQUE KEY uq_prod_sucursal (producto_id, sucursal_id),
  CONSTRAINT fk_ps_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  CONSTRAINT fk_ps_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS producto_precios_extra (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  multiplicador DECIMAL(10,4) NOT NULL DEFAULT 1,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_ppe_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS producto_componentes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paquete_id INT UNSIGNED NOT NULL,
  componente_id INT UNSIGNED NOT NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 1,
  CONSTRAINT fk_pcomp_paquete FOREIGN KEY (paquete_id) REFERENCES productos(id) ON DELETE CASCADE,
  CONSTRAINT fk_pcomp_componente FOREIGN KEY (componente_id) REFERENCES productos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS promociones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  tipo ENUM('porcentaje','monto') NOT NULL DEFAULT 'porcentaje',
  valor DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha_inicio DATE NULL,
  fecha_fin DATE NULL,
  activa TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_promo_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clientes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(180) NOT NULL,
  rfc VARCHAR(40) DEFAULT '',
  email VARCHAR(160) DEFAULT '',
  direccion VARCHAR(255) DEFAULT '',
  telefono VARCHAR(60) DEFAULT '',
  limite_credito DECIMAL(14,2) NOT NULL DEFAULT 0,
  saldo_actual DECIMAL(14,2) NOT NULL DEFAULT 0,
  puntos INT NOT NULL DEFAULT 0,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS caja_turnos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sucursal_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  estado ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
  fondo_inicial DECIMAL(14,2) NOT NULL DEFAULT 0,
  efectivo_esperado DECIMAL(14,2) NULL,
  efectivo_real DECIMAL(14,2) NULL,
  diferencia DECIMAL(14,2) NULL,
  total_ventas DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha_apertura TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  fecha_cierre TIMESTAMP NULL,
  CONSTRAINT fk_caja_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_caja_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ventas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  folio VARCHAR(40) NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  cajero_id INT UNSIGNED NOT NULL,
  cliente_id INT UNSIGNED NULL,
  metodo_pago ENUM('efectivo','qr','mixto','tarjeta','credito') NOT NULL DEFAULT 'efectivo',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  descuento DECIMAL(14,2) NOT NULL DEFAULT 0,
  iva_monto DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  pago_recibido DECIMAL(14,2) NOT NULL DEFAULT 0,
  cambio DECIMAL(14,2) NOT NULL DEFAULT 0,
  pago_efectivo DECIMAL(14,2) NOT NULL DEFAULT 0,
  pago_qr DECIMAL(14,2) NOT NULL DEFAULT 0,
  pago_tarjeta DECIMAL(14,2) NOT NULL DEFAULT 0,
  pago_credito DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado ENUM('completada','cancelada') NOT NULL DEFAULT 'completada',
  nota VARCHAR(255) DEFAULT '',
  caja_turno_id INT UNSIGNED NULL,
  cotizacion_id INT UNSIGNED NULL,
  puntos_usados INT NOT NULL DEFAULT 0,
  puntos_ganados INT NOT NULL DEFAULT 0,
  qr_id VARCHAR(80) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ventas_fecha (created_at),
  CONSTRAINT fk_venta_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_venta_cajero FOREIGN KEY (cajero_id) REFERENCES usuarios(id),
  CONSTRAINT fk_venta_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL,
  CONSTRAINT fk_venta_caja FOREIGN KEY (caja_turno_id) REFERENCES caja_turnos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS venta_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  venta_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NULL,
  descripcion VARCHAR(255) NOT NULL,
  codigo VARCHAR(80) DEFAULT '',
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0,
  descuento DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  tipo_venta VARCHAR(20) DEFAULT 'unidad',
  precio_extra_nombre VARCHAR(120) DEFAULT '',
  CONSTRAINT fk_vi_venta FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE,
  CONSTRAINT fk_vi_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS devoluciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  venta_id INT UNSIGNED NOT NULL,
  venta_item_id INT UNSIGNED NULL,
  producto_id INT UNSIGNED NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 0,
  monto DECIMAL(14,2) NOT NULL DEFAULT 0,
  metodo_pago VARCHAR(30) DEFAULT 'efectivo',
  motivo VARCHAR(180) DEFAULT '',
  usuario_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_dev_venta FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cotizaciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  folio VARCHAR(40) NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  cliente_id INT UNSIGNED NULL,
  cliente_nombre VARCHAR(180) DEFAULT '',
  vigencia_dias INT NOT NULL DEFAULT 7,
  condiciones VARCHAR(500) DEFAULT '',
  descuento_global DECIMAL(14,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado ENUM('pendiente','vendida','cancelada') NOT NULL DEFAULT 'pendiente',
  venta_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  vence_at DATE NULL,
  CONSTRAINT fk_cot_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_cot_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT fk_cot_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cotizacion_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cotizacion_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NULL,
  descripcion VARCHAR(255) NOT NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 1,
  precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0,
  descuento DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  tipo_precio VARCHAR(20) DEFAULT 'normal',
  CONSTRAINT fk_ci_cot FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS creditos_abonos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT UNSIGNED NOT NULL,
  venta_id INT UNSIGNED NULL,
  monto DECIMAL(14,2) NOT NULL DEFAULT 0,
  metodo_pago ENUM('efectivo','tarjeta','transferencia','qr') NOT NULL DEFAULT 'efectivo',
  referencia VARCHAR(80) DEFAULT '',
  usuario_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_abono_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_abono_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS qr_pagos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  qr_id VARCHAR(80) NOT NULL UNIQUE,
  sucursal_id INT UNSIGNED NOT NULL,
  monto DECIMAL(14,2) NOT NULL DEFAULT 0,
  tipo ENUM('dinamico','estatico') NOT NULL DEFAULT 'dinamico',
  estado ENUM('pendiente','pagado','expirado') NOT NULL DEFAULT 'pendiente',
  referencia VARCHAR(80) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  paid_at TIMESTAMP NULL,
  CONSTRAINT fk_qr_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gastos_categorias (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gastos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sucursal_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  categoria_id INT UNSIGNED NULL,
  concepto VARCHAR(255) NOT NULL,
  monto DECIMAL(14,2) NOT NULL DEFAULT 0,
  notas VARCHAR(500) DEFAULT '',
  afecta_caja TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_gasto_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_gasto_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
  CONSTRAINT fk_gasto_categoria FOREIGN KEY (categoria_id) REFERENCES gastos_categorias(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ordenes_compra (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  folio VARCHAR(40) NULL,
  proveedor_id INT UNSIGNED NOT NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  estado ENUM('pendiente','recibida','cancelada') NOT NULL DEFAULT 'pendiente',
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  recibida_at TIMESTAMP NULL,
  CONSTRAINT fk_oc_proveedor FOREIGN KEY (proveedor_id) REFERENCES proveedores(id),
  CONSTRAINT fk_oc_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_oc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS orden_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  orden_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 1,
  costo DECIMAL(14,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_oi_orden FOREIGN KEY (orden_id) REFERENCES ordenes_compra(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_producto FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compras (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  folio VARCHAR(40) NULL,
  proveedor_id INT UNSIGNED NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  orden_id INT UNSIGNED NULL,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  notas VARCHAR(500) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_compra_proveedor FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE SET NULL,
  CONSTRAINT fk_compra_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_compra_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compra_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compra_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 1,
  costo DECIMAL(14,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_cmpi_compra FOREIGN KEY (compra_id) REFERENCES compras(id) ON DELETE CASCADE,
  CONSTRAINT fk_cmpi_producto FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ajustes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  folio VARCHAR(40) NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(40) NOT NULL DEFAULT 'conteo_fisico',
  motivo VARCHAR(255) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_aj_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
  CONSTRAINT fk_aj_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ajuste_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ajuste_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  stock_anterior DECIMAL(16,3) NOT NULL DEFAULT 0,
  stock_nuevo DECIMAL(16,3) NOT NULL DEFAULT 0,
  diferencia DECIMAL(16,3) NOT NULL DEFAULT 0,
  CONSTRAINT fk_ai_ajuste FOREIGN KEY (ajuste_id) REFERENCES ajustes(id) ON DELETE CASCADE,
  CONSTRAINT fk_ai_producto FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS movimientos_kardex (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 0,
  stock_anterior DECIMAL(16,3) NOT NULL DEFAULT 0,
  stock_nuevo DECIMAL(16,3) NOT NULL DEFAULT 0,
  motivo VARCHAR(255) DEFAULT '',
  referencia VARCHAR(80) DEFAULT '',
  usuario_id INT UNSIGNED NULL,
  fecha_vencimiento DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_kardex_prod (producto_id, sucursal_id, created_at),
  CONSTRAINT fk_kardex_producto FOREIGN KEY (producto_id) REFERENCES productos(id),
  CONSTRAINT fk_kardex_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS traslados (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  folio VARCHAR(40) NULL,
  sucursal_origen_id INT UNSIGNED NOT NULL,
  sucursal_destino_id INT UNSIGNED NOT NULL,
  estado ENUM('enviado','recibido','cancelado') NOT NULL DEFAULT 'enviado',
  usuario_id INT UNSIGNED NOT NULL,
  comentarios VARCHAR(500) DEFAULT '',
  enviar_ahora TINYINT(1) NOT NULL DEFAULT 1,
  auto_recibir TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  recibido_at TIMESTAMP NULL,
  CONSTRAINT fk_tras_origen FOREIGN KEY (sucursal_origen_id) REFERENCES sucursales(id),
  CONSTRAINT fk_tras_destino FOREIGN KEY (sucursal_destino_id) REFERENCES sucursales(id),
  CONSTRAINT fk_tras_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS traslado_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  traslado_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  cantidad_enviada DECIMAL(16,3) NOT NULL DEFAULT 0,
  cantidad_recibida DECIMAL(16,3) NULL,
  CONSTRAINT fk_ti_traslado FOREIGN KEY (traslado_id) REFERENCES traslados(id) ON DELETE CASCADE,
  CONSTRAINT fk_ti_producto FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bajas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  sucursal_id INT UNSIGNED NOT NULL,
  cantidad DECIMAL(16,3) NOT NULL DEFAULT 0,
  motivo VARCHAR(255) DEFAULT '',
  costo_unitario DECIMAL(14,2) NOT NULL DEFAULT 0,
  monto_excedente_usado DECIMAL(14,2) NOT NULL DEFAULT 0,
  basado_en ENUM('costo','venta') NOT NULL DEFAULT 'costo',
  usuario_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_baja_producto FOREIGN KEY (producto_id) REFERENCES productos(id),
  CONSTRAINT fk_baja_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pantalla_sesiones (
  session_id VARCHAR(80) PRIMARY KEY,
  sucursal_id INT UNSIGNED NULL,
  payload LONGTEXT,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
