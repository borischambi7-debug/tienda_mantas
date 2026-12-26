<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

class FacturacionService {
    
    /**
     * Genera una factura electrónica (simulada) para una reserva o pedido.
     *
     * @param string $tipo 'reserva' o 'pedido'
     * @param int $origen_id ID de la reserva o del pedido
     * @param array $datos_cliente ['nombre' => string, 'nit_ci' => string]
     * @param float $total Monto total de la factura
     * @return array ['success' => bool, 'factura_id' => int|null, 'numero' => string|null, 'cuf' => string|null, 'error' => string|null]
     */
    public static function generarFactura(string $tipo, int $origen_id, array $datos_cliente, float $total): array {
        global $pdo;
        
        // ✅ 1. VALIDACIÓN DE SEGURIDAD: Evitar inyección SQL en el nombre de la columna dinámica
        if (!in_array($tipo, ['reserva', 'pedido'], true)) {
            return ['success' => false, 'error' => 'Tipo de documento inválido. Debe ser "reserva" o "pedido".'];
        }
        
        try {
            $pdo->beginTransaction();

            $numero = self::obtenerSiguienteNumero();
            $cuf = self::generarCUF($numero);
            $codigo_control = self::generarCodigoControl($cuf);
            
            // ✅ 2. NOMBRE DE COLUMNA SEGURO (ya validado arriba)
            $columna_origen = $tipo . '_id'; // Será 'reserva_id' o 'pedido_id'
            
            $stmt = $pdo->prepare("
                INSERT INTO facturas (
                    cuf, codigo_control, numero, fecha_emision, 
                    nombre_cliente, nit_ci_cliente, total, {$columna_origen}
                ) VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $cuf,
                $codigo_control,
                (int)$numero,
                trim($datos_cliente['nombre'] ?? 'Cliente General'),
                trim($datos_cliente['nit_ci'] ?? '0'),
                $total,
                $origen_id
            ]);

            $factura_id = (int)$pdo->lastInsertId();

            // ✅ 3. ACTUALIZAR ESTADO DEL ORIGEN
            if ($tipo === 'reserva') {
                $pdo->prepare("UPDATE reservas SET estado = 'facturado' WHERE id = ?")->execute([$origen_id]);
            } elseif ($tipo === 'pedido') {
                // Descomenta la siguiente línea si también quieres marcar los pedidos como facturados
                // $pdo->prepare("UPDATE pedidos SET estado = 'facturado' WHERE id = ?")->execute([$origen_id]);
            }

            $pdo->commit();
            return [
                'success' => true, 
                'factura_id' => $factura_id, 
                'numero' => (string)$numero, 
                'cuf' => $cuf
            ];

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // ✅ 4. LOG DE ERRORES: Para depuración en servidor sin exponer datos al usuario
            error_log("Error al generar factura (ID: {$origen_id}): " . $e->getMessage());
            return ['success' => false, 'error' => 'Error interno al generar la factura. Intente nuevamente.'];
        }
    }

    /**
     * Genera un CUF (Código Único de Facturación) simulado.
     * Nota: En producción real con la SIN, esto se obtiene de la API de Impuestos.
     */
    private static function generarCUF(int $numero): string {
        $fecha = date('Ymd');
        // Formato simulado: 290 (código de autorización) + número de factura + fecha + aleatorio
        return '290' . str_pad((string)$numero, 6, '0', STR_PAD_LEFT) . $fecha . rand(100000, 999999);
    }

    /**
     * Genera un Código de Control simulado.
     * Nota: En producción real, implementar el algoritmo Verhoeff + Dígito Verificador de la SIN.
     */
    private static function generarCodigoControl(string $cuf): string {
        return strtoupper(substr(md5($cuf . '_JHUNTITU_SECRET_KEY_2026'), 0, 10));
    }

    /**
     * Obtiene el siguiente número de factura de forma segura.
     */
    private static function obtenerSiguienteNumero(): int {
        global $pdo;
        // ✅ 5. PREVENCIÓN DE RACE CONDITIONS: FOR UPDATE bloquea la tabla temporalmente 
        // para que dos pedidos simultáneos no obtengan el mismo número de factura.
        $stmt = $pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 as next_num FROM facturas FOR UPDATE");
        return (int)$stmt->fetchColumn();
    }

    /**
     * Genera el string de datos para el QR oficial de la SIN (Servicio de Impuestos Nacionales).
     */
    public static function obtenerTextoQR(string $cuf, string $nit_empresa, float $total, string $fecha, int $numero): string {
        $url_base = "https://boletos.impuestos.gob.bo/qr?";
        $params = [
            'nit' => $nit_empresa,
            'cuf' => $cuf,                                // Código Único de Facturación
            'cd' => 'N/A',                                // Código de control (a veces va integrado)
            't' => number_format($total, 2, '.', ''),     // Total sin comas (ej: 3800.00)
            'id' => (string)$numero,                      // Número de factura
            'f' => date('Ymd', strtotime($fecha)),        // Fecha en formato AAAAMMDD
            'p' => 0                                      // 0 para factura, 1 para nota de crédito
        ];
        return $url_base . http_build_query($params);
    }
}