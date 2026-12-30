-- PROYECTO: SMARTMENU QR
-- BASE DE DATOS: smartmenu_qr

CREATE DATABASE IF NOT EXISTS smartmenu_qr
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE smartmenu_qr;

-- =====================================================
-- 1. TABLA: RESTAURANTES
-- Almacena la información de cada establecimiento.
-- =====================================================

CREATE TABLE restaurantes (
    id_restaurante INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    telefono VARCHAR(20),
    direccion VARCHAR(255),
    logo VARCHAR(255),
    fecha_ultimo_corte DATETIME NULL DEFAULT NULL,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- 2. TABLA: USUARIOS
-- Administradores y empleados del restaurante.
-- =====================================================

CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    id_restaurante INT NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    correo VARCHAR(150) NOT NULL,
    contrasena VARCHAR(255) NOT NULL,
    rol ENUM('administrador','empleado') DEFAULT 'empleado',
    activo BOOLEAN DEFAULT TRUE,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE (id_restaurante, correo),

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante)
) ENGINE=InnoDB;

-- =====================================================
-- 3. TABLA: CATEGORIAS
-- Clasificación de los productos del menú.
-- =====================================================

CREATE TABLE categorias (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    id_restaurante INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255),
    activa BOOLEAN DEFAULT TRUE,

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante)
) ENGINE=InnoDB;

-- =====================================================
-- 4. TABLA: PRODUCTOS
-- Información, precios y disponibilidad.
-- =====================================================

CREATE TABLE productos (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    id_restaurante INT NOT NULL,
    id_categoria INT NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT,
    precio DECIMAL(10,2) NOT NULL,
    imagen VARCHAR(255),

    controlar_stock BOOLEAN DEFAULT FALSE,
    stock_actual INT UNSIGNED DEFAULT 0,
    stock_minimo INT UNSIGNED DEFAULT 3,

    estado_manual ENUM('disponible','agotado')
        DEFAULT 'disponible',

    activo BOOLEAN DEFAULT TRUE,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante),

    FOREIGN KEY (id_categoria)
        REFERENCES categorias(id_categoria),

    CHECK (precio >= 0)
) ENGINE=InnoDB;

-- =====================================================
-- 5. TABLA: MESAS
-- Cada mesa tendrá un código QR único.
-- =====================================================

CREATE TABLE mesas (
    id_mesa INT AUTO_INCREMENT PRIMARY KEY,
    id_restaurante INT NOT NULL,
    numero_mesa VARCHAR(20) NOT NULL,
    token_qr CHAR(64) NOT NULL UNIQUE,
    activa BOOLEAN DEFAULT TRUE,

    UNIQUE (id_restaurante, numero_mesa),

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante)
) ENGINE=InnoDB;

-- =====================================================
-- 6. TABLA: CUENTAS
-- Cuentas compartidas o individuales.
-- =====================================================

CREATE TABLE cuentas (
    id_cuenta INT AUTO_INCREMENT PRIMARY KEY,
    id_mesa INT NOT NULL,

    modo_cuenta ENUM('compartida','individual') NOT NULL,

    estado ENUM('abierta','pendiente_pago','cerrada')
        DEFAULT 'abierta',

    fecha_apertura TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_cierre DATETIME NULL,

    FOREIGN KEY (id_mesa)
        REFERENCES mesas(id_mesa)
) ENGINE=InnoDB;

-- =====================================================
-- 7. TABLA: SESIONES_CLIENTE
-- Identifica a los clientes dentro de una cuenta.
-- =====================================================

CREATE TABLE sesiones_cliente (
    id_sesion INT AUTO_INCREMENT PRIMARY KEY,
    id_cuenta INT NOT NULL,
    token_sesion CHAR(64) NOT NULL UNIQUE,
    alias_cliente VARCHAR(80),

    estado ENUM('activa','cerrada') DEFAULT 'activa',

    fecha_inicio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_cuenta)
        REFERENCES cuentas(id_cuenta)
) ENGINE=InnoDB;

-- =====================================================
-- 8. TABLA: PEDIDOS
-- Registra los pedidos realizados por los clientes.
-- =====================================================

CREATE TABLE pedidos (
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    id_cuenta INT NOT NULL,
    id_sesion INT NULL,
    codigo_pedido VARCHAR(30) NOT NULL UNIQUE,

    estado ENUM(
        'pendiente',
        'preparando',
        'listo',
        'entregado',
        'cancelado'
    ) DEFAULT 'pendiente',

    instrucciones TEXT,
    fecha_pedido TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_cuenta)
        REFERENCES cuentas(id_cuenta),

    FOREIGN KEY (id_sesion)
        REFERENCES sesiones_cliente(id_sesion),

    INDEX idx_pedidos_estado (estado),
    INDEX idx_pedidos_fecha (fecha_pedido)
) ENGINE=InnoDB;

-- =====================================================
-- 9. TABLA: DETALLE_PEDIDO
-- Productos, cantidades y precios de cada pedido.
-- =====================================================

CREATE TABLE detalle_pedido (
    id_detalle INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_producto INT NOT NULL,

    nombre_producto VARCHAR(120) NOT NULL,
    cantidad INT UNSIGNED NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,

    estado ENUM('activo','cancelado') DEFAULT 'activo',

    FOREIGN KEY (id_pedido)
        REFERENCES pedidos(id_pedido),

    FOREIGN KEY (id_producto)
        REFERENCES productos(id_producto),

    CHECK (cantidad > 0),
    CHECK (precio_unitario >= 0)
) ENGINE=InnoDB;

-- =====================================================
-- 10. TABLA: MOVIMIENTOS_INVENTARIO
-- Historial de entradas, ventas y ajustes de stock.
-- =====================================================

CREATE TABLE movimientos_inventario (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    id_producto INT NOT NULL,
    id_usuario INT NULL,
    id_detalle INT NULL,

    tipo_movimiento ENUM(
        'entrada',
        'venta',
        'ajuste',
        'devolucion'
    ) NOT NULL,

    cantidad INT UNSIGNED NOT NULL,
    existencia_anterior INT UNSIGNED NOT NULL,
    existencia_nueva INT UNSIGNED NOT NULL,

    motivo VARCHAR(255),
    fecha_movimiento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE (id_detalle, tipo_movimiento),

    FOREIGN KEY (id_producto)
        REFERENCES productos(id_producto),

    FOREIGN KEY (id_usuario)
        REFERENCES usuarios(id_usuario),

    FOREIGN KEY (id_detalle)
        REFERENCES detalle_pedido(id_detalle)
) ENGINE=InnoDB;

-- =====================================================
-- 11. TABLA: SOLICITUDES
-- Solicitudes de cuenta y asistencia.
-- =====================================================

CREATE TABLE solicitudes (
    id_solicitud INT AUTO_INCREMENT PRIMARY KEY,
    id_cuenta INT NOT NULL,
    id_sesion INT NULL,

    tipo ENUM('cuenta','asistencia') NOT NULL,

    estado ENUM(
        'pendiente',
        'atendida',
        'cancelada'
    ) DEFAULT 'pendiente',

    mensaje VARCHAR(255),
    fecha_solicitud TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_cuenta)
        REFERENCES cuentas(id_cuenta),

    FOREIGN KEY (id_sesion)
        REFERENCES sesiones_cliente(id_sesion)
) ENGINE=InnoDB;

-- =====================================================
-- 12. TABLA: PAGOS
-- Registra los pagos de las cuentas.
-- =====================================================

CREATE TABLE pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_cuenta INT NOT NULL,
    id_sesion INT NULL,

    monto DECIMAL(10,2) NOT NULL,

    metodo ENUM(
        'efectivo',
        'tarjeta',
        'transferencia',
        'otro'
    ) NOT NULL,

    estado ENUM(
        'pendiente',
        'completado',
        'cancelado'
    ) DEFAULT 'pendiente',

    fecha_pago TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_cuenta)
        REFERENCES cuentas(id_cuenta),

    FOREIGN KEY (id_sesion)
        REFERENCES sesiones_cliente(id_sesion),

    CHECK (monto > 0)
) ENGINE=InnoDB;

-- =====================================================
-- 13. TABLA: APLICACIONES_PAGO
-- Permite distribuir pagos entre cuentas o clientes.
-- =====================================================

CREATE TABLE aplicaciones_pago (
    id_aplicacion INT AUTO_INCREMENT PRIMARY KEY,
    id_pago INT NOT NULL,
    id_cuenta INT NOT NULL,
    id_sesion INT NULL,

    monto_aplicado DECIMAL(10,2) NOT NULL,

    FOREIGN KEY (id_pago)
        REFERENCES pagos(id_pago),

    FOREIGN KEY (id_cuenta)
        REFERENCES cuentas(id_cuenta),

    FOREIGN KEY (id_sesion)
        REFERENCES sesiones_cliente(id_sesion),

    CHECK (monto_aplicado > 0)
) ENGINE=InnoDB;

-- =====================================================
-- 14. CONFIGURACIÓN DE LIMPIEZA DE PEDIDOS
-- Retención automática por restaurante.
-- =====================================================

CREATE TABLE configuracion_limpieza_pedidos (
    id_restaurante INT PRIMARY KEY,
    limpieza_automatica BOOLEAN NOT NULL DEFAULT FALSE,
    dias_retencion SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante)
) ENGINE=InnoDB;

-- =====================================================
-- 15. CONFIGURACIÓN DE LIMPIEZA DE SOLICITUDES
-- Retención automática por restaurante.
-- =====================================================

CREATE TABLE configuracion_limpieza_solicitudes (
    id_restaurante INT PRIMARY KEY,
    limpieza_automatica BOOLEAN NOT NULL DEFAULT FALSE,
    dias_retencion SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (id_restaurante)
        REFERENCES restaurantes(id_restaurante)
) ENGINE=InnoDB;

-- =====================================================
-- FIN DEL SCRIPT DE CREACION
-- =====================================================


--datos de prueba

USE smartmenu_qr;

-- RESTAURANTE
INSERT INTO restaurantes (nombre, direccion, telefono)
VALUES ('Café Central', 'Dirección de prueba', '2220000000');

-- CATEGORIAS
INSERT INTO categorias (id_restaurante, nombre, descripcion)
VALUES
(1, 'Cafés calientes', 'Bebidas preparadas calientes'),
(1, 'Bebidas frías', 'Cafés y bebidas frías'),
(1, 'Alimentos', 'Sándwiches y panadería'),
(1, 'Postres', 'Postres y repostería');

-- MESAS
INSERT INTO mesas (id_restaurante, numero_mesa, token_qr)
VALUES
(1, '01', SHA2(UUID(), 256)),
(1, '02', SHA2(UUID(), 256)),
(1, '03', SHA2(UUID(), 256));
