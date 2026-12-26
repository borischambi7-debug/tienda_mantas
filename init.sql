-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 20-07-2026 a las 04:57:15
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `tienda_mantas_andinas`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `almacenes`
--

CREATE TABLE `almacenes` (
  `id` int(11) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `ubicacion` varchar(100) DEFAULT NULL,
  `capacidad_maxima` int(11) DEFAULT NULL,
  `estado` enum('activo','cerrado','mantenimiento') DEFAULT 'activo'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `almacenes`
--

INSERT INTO `almacenes` (`id`, `nombre`, `ubicacion`, `capacidad_maxima`, `estado`) VALUES
(1, 'Central La Paz', 'Av. 16 de Julio #1234, El Alto', NULL, 'activo');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `auditoria`
--

CREATE TABLE `auditoria` (
  `id` bigint(20) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `tabla` varchar(50) NOT NULL,
  `registro_id` int(11) NOT NULL,
  `accion` enum('INSERT','UPDATE','DELETE','LOGIN','FACTURAR','RESERVAR') NOT NULL,
  `datos_anteriores` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`datos_anteriores`)),
  `datos_nuevos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`datos_nuevos`)),
  `fecha` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `categorias`
--

CREATE TABLE `categorias` (
  `id` int(11) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `descripcion` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `categorias`
--

INSERT INTO `categorias` (`id`, `nombre`, `descripcion`) VALUES
(1, 'Vicuña', 'Fibra premium CITES'),
(2, 'Alpaca', 'Fibra versátil y cálida'),
(3, 'Huanaco', 'Fibra rústica andina');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `certificaciones`
--

CREATE TABLE `certificaciones` (
  `id` int(11) NOT NULL,
  `variante_id` int(11) NOT NULL,
  `tipo` enum('CITES','denominacion_origen','analisis_fibra','comercio_justo') NOT NULL,
  `numero_certificado` varchar(50) NOT NULL,
  `fecha_emision` date DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `archivo_pdf` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `clientes`
--

CREATE TABLE `clientes` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `nombre_completo` varchar(100) NOT NULL,
  `documento` varchar(20) DEFAULT NULL,
  `tipo_documento` enum('CI','NIT','Pasaporte') DEFAULT 'CI',
  `telefono` varchar(20) DEFAULT NULL,
  `razon_social` varchar(150) DEFAULT NULL,
  `puntos_fidelidad` int(11) DEFAULT 0,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `clientes`
--

INSERT INTO `clientes` (`id`, `usuario_id`, `nombre_completo`, `documento`, `tipo_documento`, `telefono`, `razon_social`, `puntos_fidelidad`, `creado_en`, `actualizado_en`) VALUES
(1, 3, 'Jenny Cruz', '31253256', 'CI', '65192638', 'Cruz', 0, '2026-05-02 04:02:14', '2026-05-06 03:06:58'),
(2, 4, 'Veronica Choque', '1384955', 'CI', '67119125', 'Choque', 0, '2026-05-02 04:15:02', '2026-05-06 03:07:24'),
(3, 5, 'Rogelio Celis', '4243839011', 'NIT', '75226675', 'Celis', 0, '2026-05-02 17:29:39', '2026-05-06 03:07:18');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `compras`
--

CREATE TABLE `compras` (
  `id` int(11) NOT NULL,
  `proveedor_id` int(11) NOT NULL,
  `fecha` datetime DEFAULT current_timestamp(),
  `total` decimal(10,2) NOT NULL,
  `estado` enum('ordenado','recibido','parcial','anulado') DEFAULT 'ordenado'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `configuracion_sistema`
--

CREATE TABLE `configuracion_sistema` (
  `id` int(11) NOT NULL,
  `clave` varchar(50) NOT NULL,
  `valor` text DEFAULT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `fecha_actualizacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `configuracion_sistema`
--

INSERT INTO `configuracion_sistema` (`id`, `clave`, `valor`, `descripcion`, `fecha_actualizacion`) VALUES
(1, 'nombre_empresa', 'Casa de Moda JHUNTITU', 'Nombre principal del sistema', '2026-07-10 21:31:41'),
(2, 'nit_empresa', '13373151425', 'NIT de la empresa', '2026-07-10 21:31:41'),
(3, 'telefono_empresa', '59173039715', 'Teléfono de contacto principal', '2026-07-10 21:31:41'),
(4, 'email_empresa', 'borischambi23@gmail.com', 'Correo de notificaciones', '2026-07-10 21:31:41'),
(5, 'logo_url', 'assets/images/logo.jpeg', 'Ruta del logo principal', '2026-07-10 21:31:41'),
(6, 'whatsapp_bot_activo', '0', '1=Activo, 0=Inactivo', '2026-07-10 21:31:41'),
(7, 'modo_mantenimiento', '0', '1=Sistema en mantenimiento, 0=Activo', '2026-07-10 19:26:49');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `config_sistema`
--

CREATE TABLE `config_sistema` (
  `clave` varchar(50) NOT NULL,
  `valor` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `config_sistema`
--

INSERT INTO `config_sistema` (`clave`, `valor`) VALUES
('direccion', 'Av. 16 de Julio #1234, El Alto'),
('iva', '13'),
('mantenimiento', '0'),
('nit', '1337315165'),
('nombre_empresa', 'Casa de Moda JHUNTITU'),
('telefono', '+591 65107419');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `detalle_compras`
--

CREATE TABLE `detalle_compras` (
  `id` int(11) NOT NULL,
  `compra_id` int(11) NOT NULL,
  `variante_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `costo_unitario` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `detalle_pedidos`
--

CREATE TABLE `detalle_pedidos` (
  `id` int(11) NOT NULL,
  `pedido_id` int(11) NOT NULL,
  `variante_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) GENERATED ALWAYS AS (`cantidad` * `precio_unitario`) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `detalle_pedidos`
--

INSERT INTO `detalle_pedidos` (`id`, `pedido_id`, `variante_id`, `cantidad`, `precio_unitario`) VALUES
(1, 1, 1, 2, 1500.00),
(2, 2, 1, 1, 1500.00),
(4, 4, 1, 1, 1500.00),
(5, 5, 1, 1, 1500.00),
(6, 6, 3, 1, 3800.00),
(7, 7, 2, 1, 18000.00),
(8, 8, 3, 1, 3800.00),
(9, 9, 1, 1, 1500.00),
(10, 10, 3, 1, 3800.00),
(11, 11, 2, 1, 18000.00),
(12, 12, 3, 1, 3800.00),
(13, 14, 1, 1, 1500.00),
(14, 14, 1, 1, 1500.00),
(15, 17, 4, 2, 3800.00),
(16, 18, 4, 1, 3800.00),
(17, 19, 2, 1, 18000.00),
(18, 26, 4, 1, 3800.00),
(19, 30, 1, 1, 1500.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `direcciones`
--

CREATE TABLE `direcciones` (
  `id` int(11) NOT NULL,
  `cliente_id` int(11) NOT NULL,
  `sucursal_id` int(11) DEFAULT NULL,
  `tipo` enum('facturacion','envio','ambas') DEFAULT 'envio',
  `pais` varchar(50) DEFAULT 'Bolivia',
  `departamento` varchar(50) DEFAULT NULL,
  `ciudad` varchar(50) DEFAULT NULL,
  `distrito` varchar(50) DEFAULT NULL,
  `codigo_postal` varchar(10) DEFAULT NULL,
  `direccion_linea1` varchar(150) NOT NULL,
  `direccion_linea2` varchar(150) DEFAULT NULL,
  `es_principal` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `direcciones`
--

INSERT INTO `direcciones` (`id`, `cliente_id`, `sucursal_id`, `tipo`, `pais`, `departamento`, `ciudad`, `distrito`, `codigo_postal`, `direccion_linea1`, `direccion_linea2`, `es_principal`) VALUES
(1, 1, NULL, 'facturacion', 'Bolivia', 'La Paz', 'El Alto', NULL, NULL, 'Av. Arica C. 11y12 Nro 52', NULL, 0),
(2, 2, NULL, 'envio', 'Bolivia', 'Oruro', 'Oruro', NULL, NULL, 'z. aurora c. 1', 'Plaza casco del minero', 0);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `facturas`
--

CREATE TABLE `facturas` (
  `id` int(11) NOT NULL,
  `cuf` varchar(50) DEFAULT NULL,
  `pedido_id` int(11) DEFAULT NULL,
  `reserva_id` bigint(20) DEFAULT NULL,
  `punto_expedicion` varchar(10) NOT NULL,
  `numero` int(11) NOT NULL,
  `fecha_emision` date NOT NULL,
  `nit_empresa` varchar(20) DEFAULT '4049438015',
  `numero_autorizacion` varchar(50) DEFAULT NULL,
  `nit_ci_cliente` varchar(20) DEFAULT NULL,
  `nombre_cliente` varchar(100) DEFAULT NULL,
  `codigo_control` varchar(50) DEFAULT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `iva` decimal(10,2) DEFAULT 0.00,
  `total` decimal(10,2) NOT NULL,
  `metodo_pago` enum('efectivo','transferencia_bancaria','tarjeta_credito_debito','qr_banco','otro') DEFAULT NULL,
  `estado` enum('emitida','pagada','anulada','en_proceso') DEFAULT 'emitida'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `facturas`
--

INSERT INTO `facturas` (`id`, `cuf`, `pedido_id`, `reserva_id`, `punto_expedicion`, `numero`, `fecha_emision`, `nit_empresa`, `numero_autorizacion`, `nit_ci_cliente`, `nombre_cliente`, `codigo_control`, `subtotal`, `iva`, `total`, `metodo_pago`, `estado`) VALUES
(1, NULL, 1, NULL, '001', 1, '2026-05-02', '4049438015', '2904002000003', NULL, NULL, 'ADBD-65E8-067F-EDF3', 2654.87, 345.13, 3000.00, NULL, 'emitida'),
(2, NULL, 2, NULL, '001', 2, '2026-05-02', '4049438015', '2904002000003', NULL, NULL, '8058-2CCB-7EB4-4CC2', 1327.43, 172.57, 1500.00, NULL, 'emitida'),
(3, NULL, 6, NULL, '002', 1, '2026-05-02', '4049438015', '2904002000003', NULL, NULL, '28AE-CED2-4449-E88D', 3362.83, 437.17, 3800.00, NULL, 'emitida'),
(4, NULL, 11, NULL, '001', 3, '2026-05-06', '4049438015', '123456789012345', NULL, NULL, 'CB05-54D1-33BB-DF24', 15929.20, 2070.80, 18000.00, NULL, 'emitida'),
(5, NULL, 7, NULL, '001', 4, '2026-05-29', '4049438015', '123456789012345', NULL, NULL, '913E-F7AE-22F6-A31D', 15929.20, 2070.80, 18000.00, NULL, 'emitida'),
(6, NULL, 26, NULL, '001', 5, '2026-07-01', '4049438015', '123456789012345', NULL, NULL, '1BA2-19E3-0C0A-3EDE', 3362.83, 437.17, 3800.00, NULL, 'emitida');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `kardex`
--

CREATE TABLE `kardex` (
  `id` bigint(20) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `tipo_movimiento` enum('INGRESO','SALIDA','AJUSTE','TRANSFERENCIA') NOT NULL,
  `cantidad` decimal(10,2) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_movimiento` decimal(12,2) NOT NULL DEFAULT 0.00,
  `entidad` varchar(100) DEFAULT NULL COMMENT 'Proveedor, Cliente o Sucursal',
  `referencia` varchar(50) DEFAULT NULL COMMENT 'N° Pedido, Factura o Guía',
  `descripcion` text DEFAULT NULL,
  `saldo_cantidad` decimal(10,2) NOT NULL DEFAULT 0.00,
  `saldo_valor` decimal(12,2) NOT NULL DEFAULT 0.00,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notificaciones`
--

CREATE TABLE `notificaciones` (
  `id` bigint(20) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `tipo` enum('reserva','pedido','stock','general') DEFAULT 'general',
  `titulo` varchar(100) NOT NULL,
  `mensaje` text DEFAULT NULL,
  `leido` tinyint(1) DEFAULT 0,
  `fecha_creacion` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `notificaciones`
--

INSERT INTO `notificaciones` (`id`, `sucursal_id`, `tipo`, `titulo`, `mensaje`, `leido`, `fecha_creacion`) VALUES
(1, 3, 'reserva', '🔔 Nueva Reserva Confirmada', 'Reserva RSV-26-0001: 1x \'Manta Sauta\' apartada. Recogida: 2026-08-08 15:00. Cliente ID: 4', 1, '2026-07-14 15:23:35');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pagos`
--

CREATE TABLE `pagos` (
  `id` int(11) NOT NULL,
  `factura_id` int(11) DEFAULT NULL,
  `pedido_id` int(11) DEFAULT NULL,
  `metodo` enum('efectivo','transferencia_bancaria','tarjeta_credito_debito','qr_banco','tigo_money','billetera_digital','otro') NOT NULL,
  `estado` enum('pendiente','confirmado','rechazado','devuelto') DEFAULT 'pendiente',
  `monto` decimal(10,2) NOT NULL,
  `fecha` datetime DEFAULT current_timestamp(),
  `referencia` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `pagos`
--

INSERT INTO `pagos` (`id`, `factura_id`, `pedido_id`, `metodo`, `estado`, `monto`, `fecha`, `referencia`) VALUES
(1, NULL, 2, 'tarjeta_credito_debito', 'pendiente', 1500.00, '2026-05-02 00:11:35', 'Checkout web'),
(2, NULL, 4, 'qr_banco', 'pendiente', 1500.00, '2026-05-02 00:36:51', 'QR - Confirmado'),
(3, NULL, 5, 'transferencia_bancaria', 'pendiente', 1500.00, '2026-05-02 00:37:21', 'Transferencia - '),
(4, NULL, 8, 'qr_banco', 'pendiente', 3800.00, '2026-05-02 13:37:37', 'QR - Confirmado'),
(5, NULL, 10, 'efectivo', 'pendiente', 3800.00, '2026-05-05 16:13:49', ''),
(6, NULL, 11, 'efectivo', 'pendiente', 18000.00, '2026-05-05 16:14:31', ''),
(7, NULL, 14, 'qr_banco', 'pendiente', 3000.00, '2026-05-06 12:36:15', 'QR - Confirmado'),
(8, NULL, 18, 'qr_banco', 'pendiente', 3800.00, '2026-05-09 14:16:53', 'QR - Confirmado'),
(9, NULL, 19, 'qr_banco', 'pendiente', 18000.00, '2026-05-23 12:46:27', 'QR - Confirmado'),
(10, NULL, 26, 'qr_banco', 'pendiente', 3800.00, '2026-06-13 13:17:05', 'QR - Confirmado');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pedidos`
--

CREATE TABLE `pedidos` (
  `id` int(11) NOT NULL,
  `tracking_code` varchar(20) DEFAULT NULL,
  `cliente_id` int(11) NOT NULL,
  `sucursal_id` int(11) DEFAULT NULL,
  `sucursal_recogida_id` int(11) DEFAULT NULL,
  `vendedor_id` int(11) DEFAULT NULL,
  `fecha` datetime DEFAULT current_timestamp(),
  `estado` enum('pendiente','confirmado','en proceso','terminando detalles','listo para recoger','cancelado') DEFAULT 'pendiente',
  `tipo_pedido` enum('normal','personalizado') DEFAULT 'normal',
  `descripcion_personalizado` text DEFAULT NULL,
  `fecha_entrega` datetime DEFAULT NULL,
  `adelanto` decimal(10,2) DEFAULT 0.00,
  `notificado_entrega` tinyint(1) DEFAULT 0,
  `total` decimal(10,2) NOT NULL,
  `ancho_cm` decimal(5,2) DEFAULT NULL,
  `largo_cm` decimal(5,2) DEFAULT NULL,
  `tipo_bordado` enum('liso','hilo','relieve') DEFAULT 'liso',
  `descripcion_bordado` text DEFAULT NULL,
  `imagen_referencia_url` varchar(255) DEFAULT NULL,
  `direccion_envio_id` int(11) DEFAULT NULL,
  `notas` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `pedidos`
--

INSERT INTO `pedidos` (`id`, `tracking_code`, `cliente_id`, `sucursal_id`, `sucursal_recogida_id`, `vendedor_id`, `fecha`, `estado`, `tipo_pedido`, `descripcion_personalizado`, `fecha_entrega`, `adelanto`, `notificado_entrega`, `total`, `ancho_cm`, `largo_cm`, `tipo_bordado`, `descripcion_bordado`, `imagen_referencia_url`, `direccion_envio_id`, `notas`) VALUES
(1, 'JH-26-0001', 1, 4, NULL, 1, '2026-05-02 00:02:34', 'confirmado', 'normal', NULL, NULL, 0.00, 1, 3000.00, NULL, NULL, 'liso', NULL, NULL, 2, 'Venta directa - Mostrador'),
(2, 'JH-26-0002', 1, 5, NULL, 1, '2026-05-02 00:11:35', '', 'normal', NULL, '2026-05-16 13:40:51', 0.00, 1, 1500.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago desde checkout cliente'),
(4, 'JH-26-0004', 2, 5, NULL, 1, '2026-05-02 00:36:51', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 1500.00, NULL, NULL, 'liso', NULL, NULL, 2, 'Pago: qr_banco'),
(5, 'JH-26-0005', 2, 4, NULL, 1, '2026-05-02 00:37:21', '', 'normal', NULL, '2026-06-13 13:25:06', 0.00, 1, 1500.00, NULL, NULL, 'liso', NULL, NULL, 2, 'Pago: transferencia_bancaria'),
(6, 'JH-26-0006', 3, 4, NULL, 1, '2026-05-02 13:30:28', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Venta directa - Mostrador'),
(7, 'JH-26-0007', 1, 5, NULL, 2, '2026-05-02 13:34:55', '', 'normal', NULL, '2026-05-23 12:49:01', 0.00, 1, 18000.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Venta directa - Mostrador'),
(8, 'JH-26-0008', 1, 5, NULL, 1, '2026-05-02 13:37:37', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago: qr_banco'),
(9, 'JH-26-0009', 3, 4, NULL, 1, '2026-05-02 13:44:04', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 1500.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Venta directa - Mostrador'),
(10, 'JH-26-0010', 1, 6, NULL, NULL, '2026-05-05 16:13:49', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago: efectivo'),
(11, 'JH-26-0011', 1, 3, NULL, NULL, '2026-05-05 16:14:31', 'pendiente', 'normal', NULL, '2026-05-05 16:32:58', 0.00, 1, 18000.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago: efectivo'),
(12, 'JH-26-0012', 3, 5, NULL, 1, '2026-05-05 16:43:12', 'pendiente', 'normal', NULL, NULL, 0.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Venta directa - Sucursal El Alto'),
(14, 'JH-26-0014', 1, 3, NULL, NULL, '2026-05-06 12:36:14', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 3000.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago: qr_banco'),
(17, 'JH-26-0017', 3, 6, NULL, 1, '2026-05-09 13:08:44', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 7600.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Venta directa - Sucursal Zona Sur'),
(18, 'JH-26-0018', 1, 6, NULL, NULL, '2026-05-09 14:16:53', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago: qr_banco'),
(19, 'JH-26-0019', 1, 3, NULL, NULL, '2026-05-23 12:46:27', '', 'normal', NULL, '2026-05-23 12:49:20', 0.00, 1, 18000.00, NULL, NULL, 'liso', NULL, NULL, 1, 'Pago: qr_banco'),
(22, 'JH-26-0022', 3, 4, NULL, NULL, '2026-05-29 00:49:48', 'confirmado', 'personalizado', '{\"modelo_base\":\"Manta Sauta\",\"material\":\"Alpaca\",\"talla\":\"150x70\",\"color\":\"Blanco\",\"cantidad\":1,\"detalles\":\"Jenny\",\"fecha_entrega\":\"2026-08-29\"}', '2026-08-29 00:00:00', 0.00, 0, 2000.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Cotización Chatbot'),
(23, 'JH-26-0023', 4, 5, NULL, NULL, '2026-05-29 01:00:14', 'confirmado', 'personalizado', '{\"material\":\"Alpaca\",\"talla\":\"150x70\",\"color\":\"Vicuña\",\"cantidad\":1,\"detalles\":\"Ninguno\"}', NULL, 1300.00, 0, 4300.00, NULL, NULL, 'liso', NULL, NULL, NULL, ''),
(24, 'JH-26-0024', 3, 4, NULL, NULL, '2026-06-13 12:27:11', 'en proceso', 'personalizado', '{\"modelo_base\":\"Manta Bordado Sobrepuesto\",\"material\":\"Vicuña\",\"talla\":\"150x70\",\"color\":\"Vicuña\",\"cantidad\":1,\"detalles\":\"sin detalle\",\"fecha_entrega\":\"2026-08-15\"}', '2026-08-15 00:00:00', 6000.00, 0, 18500.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Cotización Chatbot'),
(25, 'JH-26-0025', 4, 4, NULL, NULL, '2026-06-13 13:14:01', 'confirmado', 'personalizado', '{\"modelo_base\":\"Manta Sauta\",\"material\":\"Alpaca\",\"talla\":\"150x70\",\"color\":\"Vicuña Abellano\",\"cantidad\":1,\"detalles\":\"Bordado en 3D \\\"BORIS\\\"\",\"fecha_entrega\":\"2026-08-15\"}', '2026-08-15 00:00:00', 700.00, 0, 2000.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Cotización Chatbot'),
(26, 'JH-26-0026', 2, 4, NULL, NULL, '2026-06-13 13:17:05', '', 'normal', NULL, '2026-06-13 13:25:38', 0.00, 1, 3800.00, NULL, NULL, 'liso', NULL, NULL, 2, 'Pago: qr_banco'),
(27, 'JH-26-0027', 4, 4, NULL, NULL, '2026-07-01 00:26:51', 'confirmado', 'personalizado', '{\"modelo_id\":\"1\",\"modelo_nombre\":\"Manta Sauta\",\"material\":\"Alpaca\",\"talla\":\"150x70\",\"color\":\"Cartón\",\"cantidad\":\"1\",\"detalles\":\"Bordado en 3D (boris)\",\"fecha\":\"2026-09-05\",\"sucursal\":4,\"precio_base\":1500,\"precio_total\":2000,\"adelanto\":600}', '2026-09-05 00:00:00', 600.00, 0, 2000.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Chatbot'),
(30, NULL, 2, 4, NULL, 1, '2026-07-01 13:47:22', 'pendiente', 'normal', NULL, NULL, 0.00, 0, 1500.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'Venta directa - Sucursal El Alto'),
(31, 'JH-26-0031', 5, 4, NULL, 1, '2026-07-01 14:42:36', '', 'normal', 'Telar Ajedrez (x1)', '2026-07-08 00:00:00', 0.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, NULL, 'gracias por la prenda'),
(32, 'JH-26-0032', 4, 3, NULL, NULL, '2026-07-01 15:37:15', 'confirmado', 'normal', NULL, NULL, 0.00, 0, 18000.00, NULL, NULL, 'liso', NULL, NULL, NULL, ''),
(33, 'JH-26-0033', 4, 4, NULL, NULL, '2026-07-01 16:00:51', 'en proceso', 'normal', NULL, NULL, 1200.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, NULL, ''),
(34, 'JH-26-0034', 4, 4, NULL, 1, '2026-07-15 00:00:50', '', 'normal', 'Telar Ajedrez (x1)', '2026-07-22 00:00:00', 3800.00, 0, 3800.00, NULL, NULL, 'liso', NULL, NULL, NULL, '');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pedido_detalles`
--

CREATE TABLE `pedido_detalles` (
  `id` bigint(20) NOT NULL,
  `pedido_id` int(11) NOT NULL,
  `variante_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 1,
  `precio_unitario` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) GENERATED ALWAYS AS (`cantidad` * `precio_unitario`) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productos`
--

CREATE TABLE `productos` (
  `id` int(11) NOT NULL,
  `categoria_id` int(11) DEFAULT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `precio_base` decimal(10,2) NOT NULL,
  `imagen_url` varchar(255) DEFAULT NULL,
  `ancho_cm` decimal(5,2) DEFAULT NULL,
  `largo_cm` decimal(5,2) DEFAULT NULL,
  `tipo_bordado` enum('liso','hilo','relieve') DEFAULT 'liso',
  `descripcion_bordado` text DEFAULT NULL,
  `imagen_ia_url` varchar(255) DEFAULT NULL,
  `estado` enum('activo','inactivo','descatalogado') DEFAULT 'activo',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `estado_sistema` enum('activo','inactivo') DEFAULT 'activo',
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_modificacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `productos`
--

INSERT INTO `productos` (`id`, `categoria_id`, `nombre`, `descripcion`, `precio_base`, `imagen_url`, `ancho_cm`, `largo_cm`, `tipo_bordado`, `descripcion_bordado`, `imagen_ia_url`, `estado`, `creado_en`, `estado_sistema`, `fecha_creacion`, `fecha_modificacion`) VALUES
(1, 2, 'Manta Sauta', NULL, 1500.00, NULL, NULL, NULL, 'liso', NULL, NULL, 'activo', '2026-05-02 04:01:53', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(2, 1, 'Manta Bordado Sobrepuesto', NULL, 18000.00, NULL, NULL, NULL, 'liso', NULL, NULL, 'activo', '2026-05-02 16:57:11', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(3, 3, 'Manta Telar Ajedrez', NULL, 3800.00, NULL, NULL, NULL, 'liso', NULL, NULL, 'activo', '2026-05-02 17:27:38', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(4, 2, 'Telar Ajedrez', NULL, 3800.00, NULL, NULL, NULL, 'liso', NULL, NULL, 'activo', '2026-05-09 16:59:31', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productos_proveedores`
--

CREATE TABLE `productos_proveedores` (
  `id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `proveedor_id` int(11) NOT NULL,
  `telefono` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `productos_proveedores`
--

INSERT INTO `productos_proveedores` (`id`, `producto_id`, `proveedor_id`, `telefono`) VALUES
(1, 1, 3, '59165107419'),
(2, 4, 1, '59173039715'),
(3, 2, 1, '59173039715');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `proveedores`
--

CREATE TABLE `proveedores` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `contacto` varchar(100) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `whatsapp` varchar(20) DEFAULT NULL,
  `documento` varchar(20) DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `latitud` decimal(10,8) DEFAULT NULL,
  `longitud` decimal(11,8) DEFAULT NULL,
  `estado` enum('activo','inactivo') DEFAULT 'activo',
  `estado_sistema` enum('activo','inactivo') DEFAULT 'activo',
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_modificacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `proveedores`
--

INSERT INTO `proveedores` (`id`, `nombre`, `contacto`, `telefono`, `whatsapp`, `documento`, `direccion`, `email`, `latitud`, `longitud`, `estado`, `estado_sistema`, `fecha_creacion`, `fecha_modificacion`) VALUES
(1, 'Textiles Andinos La Paz', 'Juan Mamani', '59173039715', NULL, '100200300', 'Av. 16 de Julio #1234, Sopocachi, La Paz', 'juan@textileslp.bo', -16.49800000, -68.13300000, 'activo', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(2, 'Alpacas del Sur Oruro', 'María Quispe', '59165107419', NULL, '400500600', 'Calle Bolívar #567, Centro, Oruro', 'maria@alpacasoruro.bo', -17.96300000, -67.11300000, 'activo', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(3, 'Artesanías del Titicaca', 'Carlos Condori', '+591 70055666', NULL, '700800900', 'Calle Bolívar #89, Copacabana', 'carlos@titicaca.bo', -16.16600000, -69.08700000, 'activo', 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `reservas`
--

CREATE TABLE `reservas` (
  `id` bigint(20) NOT NULL,
  `code` varchar(20) NOT NULL,
  `cliente_id` int(11) NOT NULL,
  `variante_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 1,
  `precio` decimal(10,2) NOT NULL,
  `adelanto` decimal(10,2) NOT NULL DEFAULT 0.00,
  `fecha_recogida` date NOT NULL,
  `hora_recogida` time NOT NULL,
  `estado` enum('pendiente','Reserva Confirmada','recogida','cancelada') DEFAULT 'pendiente',
  `fecha_creacion` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `reservas`
--

INSERT INTO `reservas` (`id`, `code`, `cliente_id`, `variante_id`, `sucursal_id`, `cantidad`, `precio`, `adelanto`, `fecha_recogida`, `hora_recogida`, `estado`, `fecha_creacion`) VALUES
(1, 'RSV-26-0001', 4, 1, 3, 1, 1500.00, 600.00, '2026-07-14', '15:00:00', 'recogida', '2026-07-14 15:23:35');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `permisos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`permisos`)),
  `descripcion` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `roles`
--

INSERT INTO `roles` (`id`, `nombre`, `permisos`, `descripcion`) VALUES
(1, 'Superadmin', NULL, 'Acceso total al sistema'),
(2, 'Vendedor', NULL, 'Gestión de ventas y pedidos'),
(3, 'Almacenista', NULL, 'Control de stock'),
(4, 'Cliente', NULL, 'Usuario final');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `stock`
--

CREATE TABLE `stock` (
  `id` int(11) NOT NULL,
  `variante_id` int(11) NOT NULL,
  `sucursal_id` int(11) NOT NULL,
  `almacen_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 0,
  `stock_minimo` int(11) NOT NULL DEFAULT 5,
  `stock_maximo` int(11) NOT NULL DEFAULT 500,
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `stock`
--

INSERT INTO `stock` (`id`, `variante_id`, `sucursal_id`, `almacen_id`, `cantidad`, `stock_minimo`, `stock_maximo`, `actualizado_en`) VALUES
(1, 1, 3, 1, 4, 5, 500, '2026-07-14 19:23:35'),
(2, 2, 3, 1, 2, 5, 500, '2026-05-23 16:46:27'),
(3, 3, 3, 1, 4, 5, 500, '2026-05-16 15:27:48'),
(4, 4, 3, 1, 3, 5, 500, '2026-06-13 17:17:05'),
(11, 4, 4, 0, 2, 5, 500, '2026-07-20 01:38:45'),
(39, 4, 5, 5, 1, 5, 500, '2026-07-20 01:55:38'),
(40, 4, 6, 6, 2, 5, 500, '2026-07-20 01:55:38');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sucursales`
--

CREATE TABLE `sucursales` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `direccion` text DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `coordenadas` varchar(50) DEFAULT NULL COMMENT 'Lat,Lng para Google Maps',
  `estado` enum('activo','inactivo') DEFAULT 'activo',
  `latitud` decimal(10,8) DEFAULT NULL,
  `longitud` decimal(11,8) DEFAULT NULL,
  `direccion_completa` varchar(255) DEFAULT NULL,
  `imagen_url` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `sucursales`
--

INSERT INTO `sucursales` (`id`, `nombre`, `direccion`, `telefono`, `coordenadas`, `estado`, `latitud`, `longitud`, `direccion_completa`, `imagen_url`) VALUES
(3, 'Sucursal La Paz 2', 'Av. Busch #890, Sopocachi, La Paz', '+591 2 9876543', '-16.5100,-68.1200', 'activo', -16.49119300, -68.15424400, 'Avenida Apumalla, Calle Republica', 'Lapaz2.jpeg'),
(4, 'Sucursal El Alto', NULL, NULL, NULL, 'activo', -16.49290100, -68.17508000, 'Calle Fournier, Distrito 6, El Alto, Bolivia', 'Elalto.jpeg'),
(5, 'Sucursal La Paz Centro', NULL, NULL, NULL, 'activo', -16.49800000, -68.13300000, 'Calle Comercio #567, La Paz', 'Lapaz.jpeg'),
(6, 'Sucursal Zona Sur', NULL, NULL, NULL, 'activo', -16.52859400, -68.10390500, 'Calle 14 - Guillermo Viscarra Fabre, Obrajes, La Paz, Bolivia', 'Lapaz3.jpeg');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL,
  `nombre_completo` varchar(150) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `nit_ci` varchar(50) DEFAULT '0',
  `telefono` varchar(20) DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `persona_contacto` varchar(100) DEFAULT NULL,
  `codigo_verificacion` varchar(6) DEFAULT NULL,
  `email_verificado` tinyint(1) DEFAULT 0,
  `password_hash` varchar(255) NOT NULL,
  `rol_id` int(11) DEFAULT NULL,
  `sucursal_id` int(11) DEFAULT NULL,
  `tipo` enum('admin','vendedor','cliente') NOT NULL DEFAULT 'cliente',
  `estado` enum('activo','inactivo','suspendido','pendiente_verificacion') DEFAULT 'pendiente_verificacion',
  `verificado_en` datetime DEFAULT NULL,
  `ultimo_acceso` datetime DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `chat_state` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`chat_state`)),
  `estado_sistema` enum('activo','inactivo') DEFAULT 'activo',
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_modificacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id`, `nombre_completo`, `email`, `nit_ci`, `telefono`, `direccion`, `persona_contacto`, `codigo_verificacion`, `email_verificado`, `password_hash`, `rol_id`, `sucursal_id`, `tipo`, `estado`, `verificado_en`, `ultimo_acceso`, `creado_en`, `actualizado_en`, `chat_state`, `estado_sistema`, `fecha_creacion`, `fecha_modificacion`) VALUES
(1, NULL, 'admin@mantasbo.com', '0', NULL, NULL, NULL, NULL, 0, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, NULL, 'admin', 'activo', NULL, '2026-07-10 15:01:52', '2026-05-02 04:01:09', '2026-07-10 19:01:52', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(2, NULL, 'vendedor@mantasbo.com', '0', NULL, NULL, NULL, NULL, 0, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 5, 'vendedor', 'activo', NULL, '2026-05-16 13:40:38', '2026-05-02 04:01:09', '2026-05-16 17:40:38', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(3, NULL, 'jenny@gmail.com', '0', NULL, NULL, NULL, NULL, 0, '$2y$10$UX97aZuO2gntym6e3NSrfuAgbhFrkH992RmtoGBodQwKO21sLKWNK', NULL, NULL, 'cliente', 'activo', NULL, '2026-06-13 12:25:50', '2026-05-02 04:02:14', '2026-06-13 16:25:50', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(4, 'Veronica Choque', 'veronica@gmail.com', '123456789', '65107419', '', '', NULL, 0, '$2y$10$qAMYmdkGoAG6SYHEOHZ2p.NcfubzIsj8GrdMq/gXS.GOkM8j6SClG', NULL, NULL, 'cliente', 'activo', NULL, '2026-07-08 14:13:50', '2026-05-02 04:15:02', '2026-07-15 02:04:00', '{\"chatData\":{\"modelo_id\":null,\"modelo_nombre\":\"\",\"material\":\"\",\"talla\":\"150x200\",\"color\":\"\",\"cantidad\":1,\"detalles\":\"\",\"fecha\":\"\",\"sucursal\":4,\"precio_base\":0,\"precio_total\":0,\"adelanto\":0,\"extras\":0},\"currentStep\":0,\"precioUnitario\":0,\"timestamp\":1783540085956}', 'activo', '2026-07-10 19:26:49', '2026-07-15 02:04:00'),
(5, NULL, 'fer3005@gmail.com', '0', NULL, NULL, NULL, NULL, 0, '$2y$10$T6vCb35g.eljRNUvghAtJuxvmAjaOwq2rqxGDMz2EWME6sgH.9TdG', NULL, NULL, 'cliente', 'activo', NULL, NULL, '2026-05-02 17:29:39', '2026-05-02 17:29:39', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(6, NULL, 'vendedorlpz@jhuntitu.bo', '0', NULL, NULL, NULL, NULL, 0, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 4, 'vendedor', 'activo', NULL, '2026-05-06 11:13:43', '2026-05-05 20:31:04', '2026-06-13 17:24:15', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(7, NULL, 'vendedorlpz2@jhuntitu.bo', '0', NULL, NULL, NULL, NULL, 0, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, 3, 'vendedor', 'activo', NULL, '2026-05-05 16:32:45', '2026-05-05 20:31:04', '2026-05-16 17:44:28', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 19:26:49'),
(8, 'Elvis Choque', 'vendedor2@mantasbo.com', '0', '', '', '', NULL, 0, '$2y$10$K1qOmBSbcUJGb9yhS4DjcuqjQ3.yXKaqxHOeZTDNk5/t4FXkWkmJu', 2, 6, 'vendedor', 'activo', NULL, '2026-05-09 12:56:49', '2026-05-09 16:40:30', '2026-07-10 21:30:42', NULL, 'activo', '2026-07-10 19:26:49', '2026-07-10 21:30:42'),
(10, 'Eliezer Roca', 'borischambi0@gmail.com', '0', '67119125', 'AV. Satelite n°25', '65107419', '549984', 0, '$2y$10$SnOmJaj0Nxb7zzXQehuFCOQu3YGGRQnRqk0rGApeaq6haPvOjfw0C', NULL, NULL, 'cliente', 'activo', NULL, NULL, '2026-07-10 21:29:46', '2026-07-10 21:29:46', NULL, 'activo', '2026-07-10 21:29:46', '2026-07-10 21:29:46');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `variantes`
--

CREATE TABLE `variantes` (
  `id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `sku` varchar(30) NOT NULL,
  `talla` varchar(20) DEFAULT NULL,
  `color` varchar(50) DEFAULT NULL,
  `imagen_url` varchar(255) DEFAULT NULL,
  `estado` enum('activo','inactivo') DEFAULT 'activo',
  `precio_adicional` decimal(10,2) DEFAULT 0.00,
  `fecha_creacion` datetime DEFAULT current_timestamp(),
  `fecha_modificacion` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `variantes`
--

INSERT INTO `variantes` (`id`, `producto_id`, `sku`, `talla`, `color`, `imagen_url`, `estado`, `precio_adicional`, `fecha_creacion`, `fecha_modificacion`) VALUES
(1, 1, 'ALP-80X150CM-NAT-c5fc', '80x150cm', 'Natural', '1777740309_4223cfa0.jpeg', 'activo', 0.00, '2026-07-14 23:15:54', NULL),
(2, 2, 'VIC-70X180CM-CAN-425b', '70x180cm', 'Canela', '', 'activo', 0.00, '2026-07-14 23:15:54', NULL),
(3, 3, 'HUA-60X170CM-CAN-5b71', '60x170cm', 'Canela', '1777742877_b61f60b3.jpeg', 'activo', 0.00, '2026-07-14 23:15:54', NULL),
(4, 4, 'ALP-80X150CM-NAT-26ff', '80x150cm', 'Natural', '', 'activo', 0.00, '2026-07-14 23:15:54', '2026-07-19 21:55:38');

-- --------------------------------------------------------

--
-- Estructura Stand-in para la vista `vw_stock_disponible`
-- (Véase abajo para la vista actual)
--
CREATE TABLE `vw_stock_disponible` (
`variante_id` int(11)
,`sku` varchar(30)
,`producto` varchar(100)
,`stock_fisico` int(11)
,`stock_reservado` decimal(32,0)
,`stock_disponible` decimal(33,0)
,`stock_minimo` int(11)
,`stock_maximo` int(11)
,`almacen` varchar(50)
);

-- --------------------------------------------------------

--
-- Estructura para la vista `vw_stock_disponible`
--
DROP TABLE IF EXISTS `vw_stock_disponible`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_stock_disponible`  AS SELECT `v`.`id` AS `variante_id`, `v`.`sku` AS `sku`, `p`.`nombre` AS `producto`, `s`.`cantidad` AS `stock_fisico`, coalesce(sum(`r`.`cantidad`),0) AS `stock_reservado`, `s`.`cantidad`- coalesce(sum(`r`.`cantidad`),0) AS `stock_disponible`, `s`.`stock_minimo` AS `stock_minimo`, `s`.`stock_maximo` AS `stock_maximo`, `a`.`nombre` AS `almacen` FROM ((((`stock` `s` join `variantes` `v` on(`s`.`variante_id` = `v`.`id`)) join `productos` `p` on(`v`.`producto_id` = `p`.`id`)) join `almacenes` `a` on(`s`.`almacen_id` = `a`.`id`)) left join `reservas` `r` on(`r`.`variante_id` = `v`.`id` and `r`.`estado` = 'pendiente_pago')) GROUP BY `v`.`id`, `s`.`id` ;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `almacenes`
--
ALTER TABLE `almacenes`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `auditoria`
--
ALTER TABLE `auditoria`
  ADD PRIMARY KEY (`id`),
  ADD KEY `usuario_id` (`usuario_id`);

--
-- Indices de la tabla `categorias`
--
ALTER TABLE `categorias`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nombre` (`nombre`);

--
-- Indices de la tabla `certificaciones`
--
ALTER TABLE `certificaciones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_certificado` (`numero_certificado`),
  ADD KEY `variante_id` (`variante_id`);

--
-- Indices de la tabla `clientes`
--
ALTER TABLE `clientes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `usuario_id` (`usuario_id`),
  ADD UNIQUE KEY `documento` (`documento`);

--
-- Indices de la tabla `compras`
--
ALTER TABLE `compras`
  ADD PRIMARY KEY (`id`),
  ADD KEY `proveedor_id` (`proveedor_id`);

--
-- Indices de la tabla `configuracion_sistema`
--
ALTER TABLE `configuracion_sistema`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `clave` (`clave`);

--
-- Indices de la tabla `config_sistema`
--
ALTER TABLE `config_sistema`
  ADD PRIMARY KEY (`clave`);

--
-- Indices de la tabla `detalle_compras`
--
ALTER TABLE `detalle_compras`
  ADD PRIMARY KEY (`id`),
  ADD KEY `compra_id` (`compra_id`),
  ADD KEY `variante_id` (`variante_id`);

--
-- Indices de la tabla `detalle_pedidos`
--
ALTER TABLE `detalle_pedidos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pedido_id` (`pedido_id`),
  ADD KEY `variante_id` (`variante_id`);

--
-- Indices de la tabla `direcciones`
--
ALTER TABLE `direcciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cliente_id` (`cliente_id`),
  ADD KEY `sucursal_id` (`sucursal_id`);

--
-- Indices de la tabla `facturas`
--
ALTER TABLE `facturas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pedido_id` (`pedido_id`),
  ADD UNIQUE KEY `cuf` (`cuf`);

--
-- Indices de la tabla `kardex`
--
ALTER TABLE `kardex`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prod_fecha` (`producto_id`,`fecha`),
  ADD KEY `idx_fecha` (`fecha`),
  ADD KEY `usuario_id` (`usuario_id`);

--
-- Indices de la tabla `notificaciones`
--
ALTER TABLE `notificaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sucursal_leido` (`sucursal_id`,`leido`);

--
-- Indices de la tabla `pagos`
--
ALTER TABLE `pagos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `factura_id` (`factura_id`),
  ADD KEY `pedido_id` (`pedido_id`);

--
-- Indices de la tabla `pedidos`
--
ALTER TABLE `pedidos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `tracking_code` (`tracking_code`),
  ADD KEY `vendedor_id` (`vendedor_id`),
  ADD KEY `direccion_envio_id` (`direccion_envio_id`),
  ADD KEY `sucursal_id` (`sucursal_id`),
  ADD KEY `fk_pedidos_usuario` (`cliente_id`);

--
-- Indices de la tabla `pedido_detalles`
--
ALTER TABLE `pedido_detalles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pedido` (`pedido_id`),
  ADD KEY `idx_variante` (`variante_id`);

--
-- Indices de la tabla `productos`
--
ALTER TABLE `productos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `categoria_id` (`categoria_id`);

--
-- Indices de la tabla `productos_proveedores`
--
ALTER TABLE `productos_proveedores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_producto` (`producto_id`);

--
-- Indices de la tabla `proveedores`
--
ALTER TABLE `proveedores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `documento` (`documento`);

--
-- Indices de la tabla `reservas`
--
ALTER TABLE `reservas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `cliente_id` (`cliente_id`),
  ADD KEY `variante_id` (`variante_id`),
  ADD KEY `sucursal_id` (`sucursal_id`);

--
-- Indices de la tabla `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nombre` (`nombre`);

--
-- Indices de la tabla `stock`
--
ALTER TABLE `stock`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_variante_almacen` (`variante_id`,`almacen_id`),
  ADD UNIQUE KEY `unique_variant_branch` (`variante_id`,`sucursal_id`),
  ADD UNIQUE KEY `idx_variant_branch` (`variante_id`,`sucursal_id`),
  ADD KEY `almacen_id` (`almacen_id`),
  ADD KEY `fk_stock_sucursal` (`sucursal_id`);

--
-- Indices de la tabla `sucursales`
--
ALTER TABLE `sucursales`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `rol_id` (`rol_id`),
  ADD KEY `sucursal_id` (`sucursal_id`);

--
-- Indices de la tabla `variantes`
--
ALTER TABLE `variantes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD KEY `producto_id` (`producto_id`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `almacenes`
--
ALTER TABLE `almacenes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `auditoria`
--
ALTER TABLE `auditoria`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `categorias`
--
ALTER TABLE `categorias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `certificaciones`
--
ALTER TABLE `certificaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `clientes`
--
ALTER TABLE `clientes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `compras`
--
ALTER TABLE `compras`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `configuracion_sistema`
--
ALTER TABLE `configuracion_sistema`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=52;

--
-- AUTO_INCREMENT de la tabla `detalle_compras`
--
ALTER TABLE `detalle_compras`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `detalle_pedidos`
--
ALTER TABLE `detalle_pedidos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT de la tabla `direcciones`
--
ALTER TABLE `direcciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `facturas`
--
ALTER TABLE `facturas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `kardex`
--
ALTER TABLE `kardex`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `notificaciones`
--
ALTER TABLE `notificaciones`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `pagos`
--
ALTER TABLE `pagos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT de la tabla `pedidos`
--
ALTER TABLE `pedidos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT de la tabla `pedido_detalles`
--
ALTER TABLE `pedido_detalles`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `productos`
--
ALTER TABLE `productos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `productos_proveedores`
--
ALTER TABLE `productos_proveedores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `proveedores`
--
ALTER TABLE `proveedores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `reservas`
--
ALTER TABLE `reservas`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `stock`
--
ALTER TABLE `stock`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT de la tabla `sucursales`
--
ALTER TABLE `sucursales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT de la tabla `variantes`
--
ALTER TABLE `variantes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `auditoria`
--
ALTER TABLE `auditoria`
  ADD CONSTRAINT `auditoria_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `certificaciones`
--
ALTER TABLE `certificaciones`
  ADD CONSTRAINT `certificaciones_ibfk_1` FOREIGN KEY (`variante_id`) REFERENCES `variantes` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `clientes`
--
ALTER TABLE `clientes`
  ADD CONSTRAINT `clientes_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `compras`
--
ALTER TABLE `compras`
  ADD CONSTRAINT `compras_ibfk_1` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`);

--
-- Filtros para la tabla `detalle_compras`
--
ALTER TABLE `detalle_compras`
  ADD CONSTRAINT `detalle_compras_ibfk_1` FOREIGN KEY (`compra_id`) REFERENCES `compras` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detalle_compras_ibfk_2` FOREIGN KEY (`variante_id`) REFERENCES `variantes` (`id`);

--
-- Filtros para la tabla `detalle_pedidos`
--
ALTER TABLE `detalle_pedidos`
  ADD CONSTRAINT `detalle_pedidos_ibfk_1` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detalle_pedidos_ibfk_2` FOREIGN KEY (`variante_id`) REFERENCES `variantes` (`id`);

--
-- Filtros para la tabla `direcciones`
--
ALTER TABLE `direcciones`
  ADD CONSTRAINT `direcciones_ibfk_1` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `direcciones_ibfk_2` FOREIGN KEY (`sucursal_id`) REFERENCES `sucursales` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `facturas`
--
ALTER TABLE `facturas`
  ADD CONSTRAINT `facturas_ibfk_1` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`);

--
-- Filtros para la tabla `kardex`
--
ALTER TABLE `kardex`
  ADD CONSTRAINT `kardex_ibfk_1` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`),
  ADD CONSTRAINT `kardex_ibfk_2` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `notificaciones`
--
ALTER TABLE `notificaciones`
  ADD CONSTRAINT `notificaciones_ibfk_1` FOREIGN KEY (`sucursal_id`) REFERENCES `sucursales` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `pagos`
--
ALTER TABLE `pagos`
  ADD CONSTRAINT `pagos_ibfk_1` FOREIGN KEY (`factura_id`) REFERENCES `facturas` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pagos_ibfk_2` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `pedidos`
--
ALTER TABLE `pedidos`
  ADD CONSTRAINT `fk_pedidos_usuario` FOREIGN KEY (`cliente_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pedidos_ibfk_2` FOREIGN KEY (`vendedor_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pedidos_ibfk_3` FOREIGN KEY (`direccion_envio_id`) REFERENCES `direcciones` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pedidos_ibfk_4` FOREIGN KEY (`sucursal_id`) REFERENCES `sucursales` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `pedido_detalles`
--
ALTER TABLE `pedido_detalles`
  ADD CONSTRAINT `fk_detalle_pedido` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_detalle_variante` FOREIGN KEY (`variante_id`) REFERENCES `variantes` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `productos`
--
ALTER TABLE `productos`
  ADD CONSTRAINT `productos_ibfk_1` FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `reservas`
--
ALTER TABLE `reservas`
  ADD CONSTRAINT `reservas_ibfk_1` FOREIGN KEY (`cliente_id`) REFERENCES `usuarios` (`id`),
  ADD CONSTRAINT `reservas_ibfk_2` FOREIGN KEY (`variante_id`) REFERENCES `variantes` (`id`),
  ADD CONSTRAINT `reservas_ibfk_3` FOREIGN KEY (`sucursal_id`) REFERENCES `sucursales` (`id`);

--
-- Filtros para la tabla `stock`
--
ALTER TABLE `stock`
  ADD CONSTRAINT `fk_stock_sucursal` FOREIGN KEY (`sucursal_id`) REFERENCES `sucursales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_ibfk_1` FOREIGN KEY (`variante_id`) REFERENCES `variantes` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD CONSTRAINT `usuarios_ibfk_1` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `usuarios_ibfk_2` FOREIGN KEY (`sucursal_id`) REFERENCES `sucursales` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `variantes`
--
ALTER TABLE `variantes`
  ADD CONSTRAINT `variantes_ibfk_1` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
