<?php
declare(strict_types=1);
header('Content-Type: application/json');

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

try {
    $pdo->beginTransaction();
    
    // Recibir datos JSON
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (!$data) {
        throw new Exception('Datos inválidos');
    }
    
    // Validar campos obligatorios
    $required = ['producto', 'total', 'cantidad', 'fecha', 'cliente', 'telefono', 'sucursal'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            throw new Exception("Falta el campo: $field");
        }
    }
    
    // Buscar ID de cliente (si está logueado o por email)
    $cliente_id = $_SESSION['user_id'] ?? null;
    
    if (!$cliente_id && !empty($data['cliente_email'])) {
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? LIMIT 1");
        $stmt->execute([$data['cliente_email']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $cliente_id = $user ? $user['id'] : null;
    }
    
    // Si no hay cliente, crear uno temporal o usar ID 1
    if (!$cliente_id) {
        // Opción: Crear cliente temporal o usar ID existente
        // Aquí usamos un fallback simple
        $stmt = $pdo->query("SELECT id FROM usuarios ORDER BY id ASC LIMIT 1");
        $firstUser = $stmt->fetch(PDO::FETCH_ASSOC);
        $cliente_id = $firstUser ? $firstUser['id'] : 1;
    }
    
    // Buscar ID de sucursal por nombre
    $sucursal_id = 1; // Default
    $stmt = $pdo->prepare("SELECT id FROM sucursales WHERE nombre = ? LIMIT 1");
    $stmt->execute([$data['sucursal']]);
    $suc = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($suc) {
        $sucursal_id = $suc['id'];
    }
    
    // Generar código único
    $tracking_code = 'RES-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));
    
    // Insertar Pedido
    $stmt = $pdo->prepare("
        INSERT INTO pedidos 
        (cliente_id, sucursal_id, estado, total, tipo_pedido, fecha, tracking_code, activo, notas) 
        VALUES (?, ?, 'pendiente', ?, 'reserva_chat', NOW(), ?, 1, ?)
    ");
    
    $notas = "Sucursal recogida: {$data['sucursal']}";
    if (!empty($data['detalles_personalizacion'])) {
        $notas .= " | Personalización: {$data['detalles_personalizacion']}";
    }
    
    $stmt->execute([
        $cliente_id, 
        $sucursal_id, 
        floatval($data['total']), 
        $tracking_code,
        $notas
    ]);
    
    $pedido_id = $pdo->lastInsertId();
    
    // Buscar producto por nombre para obtener su ID
    $stmt_prod = $pdo->prepare("SELECT id, precio_base FROM productos WHERE nombre LIKE ? AND estado_sistema = 'activo' LIMIT 1");
    $stmt_prod->execute(['%' . $data['producto'] . '%']);
    $prod = $stmt_prod->fetch(PDO::FETCH_ASSOC);
    
    if ($prod) {
        $cantidad = intval($data['cantidad']);
        $precio_unitario = floatval($prod['precio_base']);
        $subtotal = $precio_unitario * $cantidad;
        
        // Insertar detalle del pedido
        $stmt_det = $pdo->prepare("
            INSERT INTO pedido_detalles 
            (pedido_id, producto_id, cantidad, precio_unitario, subtotal) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt_det->execute([$pedido_id, $prod['id'], $cantidad, $precio_unitario, $subtotal]);
    } else {
        // Si no encuentra el producto exacto, insertar sin producto_id pero con nombre en notas
        $stmt_det = $pdo->prepare("
            INSERT INTO pedido_detalles 
            (pedido_id, producto_id, cantidad, precio_unitario, subtotal) 
            VALUES (?, NULL, ?, ?, ?)
        ");
        $stmt_det->execute([$pedido_id, intval($data['cantidad']), floatval($data['total']) / max(1, intval($data['cantidad'])), floatval($data['total'])]);
    }
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true, 
        'tracking_code' => $tracking_code,
        'pedido_id' => $pedido_id,
        'message' => 'Pedido registrado correctamente'
    ]);
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => $e->getMessage()
    ]);
}
?>