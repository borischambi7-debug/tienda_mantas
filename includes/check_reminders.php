<?php
// Verificar pedidos por vencer
function verificarEntregasProximas($pdo) {
    try {
        // Buscar pedidos cuya fecha de entrega sea HOY o MAÑANA y que NO estén entregados ni cancelados
        $stmt = $pdo->prepare("
            SELECT id, tracking_code, fecha_entrega, cliente_id 
            FROM pedidos 
            WHERE fecha_entrega IS NOT NULL 
            AND fecha_entrega <= DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            AND estado NOT IN ('entregado', 'cancelado')
            ORDER BY fecha_entrega ASC
        ");
        $stmt->execute();
        $pedidos = $stmt->fetchAll();

        if (count($pedidos) > 0) {
            // Retornar datos para el frontend
            return [
                'count' => count($pedidos),
                'pedidos' => $pedidos
            ];
        }
        return ['count' => 0, 'pedidos' => []];
    } catch (Exception $e) {
        return ['count' => 0, 'pedidos' => []];
    }
}

// Endpoint AJAX para el JS
if (isset($_GET['action']) && $_GET['action'] === 'check_reminders') {
    // Nota: $pdo debe estar disponible (vienen de config/db.php)
    // Si este archivo se llama standalone, incluye config/db.php
    // Si se incluye en pedidos.php, $pdo ya existe.
    
    $result = verificarEntregasProximas($pdo);
    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}
?>