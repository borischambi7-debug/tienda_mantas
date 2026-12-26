<?php
declare(strict_types=1);
session_start();
require_once 'config/db.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

// ✅ Verificar método POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$action = $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'] ?? null;

try {
    // 💾 GUARDAR ESTADO CHAT
    if ($action === 'save_chat_state') {
        if (!$user_id) { echo json_encode(['success' => false]); exit; }
        $state = $_POST['state'] ?? 'null';
        $stmt = $pdo->prepare("UPDATE usuarios SET chat_state = ? WHERE id = ?");
        $stmt->execute([$state, $user_id]);
        echo json_encode(['success' => true]);
        exit;
    }

    // 🎨 COTIZAR PERSONALIZADO (Chatbot)
    if ($action === 'cotizar_personalizado') {
        if (!$user_id) throw new Exception("No autorizado");
        
        $chatData = json_decode($_POST['chat_data'] ?? '{}', true);
        if (empty($chatData['producto_nombre'])) throw new Exception("Datos incompletos");

        $pdo->beginTransaction();
        
        $total = (float)($chatData['precio_base'] ?? 0) + 500; // +500 personalización
        $desc = "Personalizado: {$chatData['producto_nombre']} - Medidas: {$chatData['ancho']}x{$chatData['largo']}cm, Bordado: {$chatData['bordado']}. Diseño: {$chatData['descripcion']}";
        
        // ✅ OBTENER NIT/CI
        $nit_ci = $chatData['nit_ci'] ?? '0';
        
        $nextId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM pedidos")->fetchColumn();
        $tracking = 'JH-' . date('y') . '-' . str_pad((string)$nextId, 4, '0', STR_PAD_LEFT);
        
        // ✅ ACTUALIZAR NIT DEL USUARIO SI ESTÁ LOGUEADO
        if ($user_id) {
            $stmt = $pdo->prepare("UPDATE usuarios SET nit_ci = ? WHERE id = ?");
            $stmt->execute([$nit_ci, $user_id]);
        }
        
        // ✅ INSERTAR PEDIDO CON NIT
        $stmt = $pdo->prepare("
            INSERT INTO pedidos (
                cliente_id, sucursal_id, vendedor_id, fecha, estado, total, 
                notas, tipo_pedido, descripcion_personalizado, fecha_entrega, 
                adelanto, tracking_code, nit_ci_cliente
            ) VALUES (?, ?, NULL, NOW(), 'pendiente', ?, ?, 'personalizado', ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $user_id, 
            (int)($chatData['sucursal_id'] ?? 1), 
            $total, 
            $desc, 
            $desc, 
            $chatData['fecha'] ?? null, 
            (float)($chatData['adelanto'] ?? 0), 
            $tracking,
            $nit_ci // ✅ Guardado aquí
        ]);

        $stmt = $pdo->prepare("UPDATE usuarios SET chat_state = NULL WHERE id = ?");
        $stmt->execute([$user_id]);

        $pdo->commit();
        echo json_encode(['success' => true, 'tracking' => $tracking]);
        exit;
    }

    //  RESERVAR PRODUCTO
    if ($action === 'reservar_producto') {
        if (!$user_id) throw new Exception("Debes iniciar sesión");
        
        $variantId = (int)($_POST['variant_id'] ?? 0);
        $sucursalId = (int)($_POST['sucursal_id'] ?? 0);
        $cantidad = (int)($_POST['cantidad'] ?? 1);
        $precio = (float)($_POST['precio'] ?? 0);
        $fechaRecogida = $_POST['fecha'] ?? '';
        $horaRecogida = $_POST['hora'] ?? '';
        $adelanto = (float)($_POST['adelanto'] ?? 0);
        
        if (!$variantId || !$sucursalId || !$fechaRecogida || !$horaRecogida) {
            throw new Exception('Datos incompletos para la reserva');
        }
        
        $pdo->beginTransaction();
        
        // 1️⃣ Verificar stock
        $stmt = $pdo->prepare("SELECT cantidad FROM stock WHERE variante_id = ? AND sucursal_id = ? FOR UPDATE");
        $stmt->execute([$variantId, $sucursalId]);
        $stockActual = $stmt->fetchColumn();
        
        if (!$stockActual || $stockActual < $cantidad) {
            throw new Exception('Stock insuficiente');
        }
        
        // 2️ Código reserva
        $nextId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM reservas")->fetchColumn();
        $code = 'RSV-' . date('y') . '-' . str_pad((string)$nextId, 4, '0', STR_PAD_LEFT);
        
        // 3️⃣ Insertar
        $stmt = $pdo->prepare("INSERT INTO reservas (code, cliente_id, variante_id, sucursal_id, cantidad, precio, adelanto, fecha_recogida, hora_recogida, estado, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Reserva Confirmada', NOW())");
        $stmt->execute([$code, $user_id, $variantId, $sucursalId, $cantidad, $precio, $adelanto, $fechaRecogida, $horaRecogida]);
        
        // 4️ Descontar Stock
        $stmt = $pdo->prepare("UPDATE stock SET cantidad = cantidad - ? WHERE variante_id = ? AND sucursal_id = ?");
        $stmt->execute([$cantidad, $variantId, $sucursalId]);
        
        // 5️⃣ Notificación
        $stmt = $pdo->prepare("INSERT INTO notificaciones (sucursal_id, tipo, titulo, mensaje, leido, fecha_creacion) VALUES (?, 'reserva', '🔔 Nueva Reserva', ?, 0, NOW())");
        $stmt->execute([$sucursalId, "Reserva {$code} apartada."]);
        
        $pdo->commit();
        echo json_encode(['success' => true, 'code' => $code]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Acción desconocida']);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}