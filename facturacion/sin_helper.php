<?php
declare(strict_types=1);

/**
 * 🇧🇴 Calcula Subtotal e IVA según normativa Bolivia (IVA 13% incluido en precio final)
 */
function calcularImpuestosSIN(float $total): array {
    $subtotal = $total / 1.13;
    $iva      = $total - $subtotal;
    return ['subtotal' => round($subtotal, 2), 'iva' => round($iva, 2)];
}

/**
 * 🔢 Obtiene el siguiente número de factura por punto de expedición
 */
function obtenerSiguienteNumero(PDO $pdo, string $punto): int {
    $stmt = $pdo->prepare("SELECT MAX(numero) as max_num FROM facturas WHERE punto_expedicion = ?");
    $stmt->execute([$punto]);
    $max = $stmt->fetchColumn();
    return ($max === null || $max === false) ? 1 : (int)$max + 1;
}

/**
 * 🔐 Genera Código de Control (Simulación compatible con estructura SIN)
 * ⚠️ Para producción real, usar SDK oficial SIN o API SEN.
 */
function generarCodigoControl(string $autorizacion, int $numero, string $nit, string $fecha, float $total): string {
    $fechaFmt = str_replace('-', '', $fecha);
    $totalFmt = number_format($total, 2, '.', '');
    $base     = $autorizacion . $numero . $nit . $fechaFmt . $totalFmt;
    
    // Algoritmo simplificado tipo SIN (módulo 11 con pesos)
    $pesos = [7, 1, 3, 7, 1, 3];
    $sum   = 0;
    for ($i = 0; $i < strlen($base); $i++) {
        $char = ord($base[$i]);
        $sum += $char * $pesos[$i % 6];
    }
    $resto  = $sum % 11;
    $digito = ($resto < 2) ? $resto : 11 - $resto;
    
    // Formato tipo SIN: F2A1-B3C4-D5E6-7F8G
    $hash   = strtoupper(substr(md5($base . $digito), 0, 16));
    return implode('-', str_split($hash, 4));
}

/**
 * 📱 Genera URL QR oficial SEN Bolivia
 */
function generarURLQR(string $nitEmpresa, string $cuf, string $monto, string $codigoControl): string {
    return "https://facturacion.sen.gob.bo/qr?nit={$nitEmpresa}&cuf={$cuf}&monto={$monto}&codigoControl={$codigoControl}";
}
?>