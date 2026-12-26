<?php
declare(strict_types=1);
/**
 * 📊 Genera y fuerza descarga de archivo CSV compatible con Excel
 */
function descargarCSV(string $filename, array $headers, array $data): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '_' . date('Y-m-d') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo "\xEF\xBB\xBF"; // BOM UTF-8 para Excel
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($data as $row) fputcsv($out, $row);
    fclose($out);
    exit;
}