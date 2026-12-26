<?php
declare(strict_types=1);

// ️ IMPORTANTE: Asegúrate de que las constantes y la conexión $pdo estén disponibles
if (!defined('DB_HOST') && file_exists(__DIR__ . '/../config/db.php')) {
    require_once __DIR__ . '/../config/db.php';
}

// 🔔 CONFIGURACIÓN (Edita estos valores según necesites)
define('WHATSAPP_API_TOKEN', ''); // Deja vacío para usar el modo enlace wa.me
define('WHATSAPP_PHONE_ID', '');  // ID del teléfono en Meta Developers
define('SUPPORT_WHATSAPP', '59173039715'); // Número de soporte
define('SITE_URL', 'http://localhost/tienda_mantas'); // URL de tu sitio

class NotificationService {
    
    // Envía WhatsApp (API oficial o enlace fallback)
    public static function sendWhatsApp($to_phone, $message) {
        if (defined('WHATSAPP_API_TOKEN') && !empty(WHATSAPP_API_TOKEN) && defined('WHATSAPP_PHONE_ID')) {
            // MODO API REAL
            $url = "https://graph.facebook.com/v17.0/" . WHATSAPP_PHONE_ID . "/messages";
            $data = [
                'messaging_product' => 'whatsapp',
                'to' => $to_phone,
                'type' => 'text',
                'text' => ['body' => $message]
            ];
            
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . WHATSAPP_API_TOKEN,
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            $response = curl_exec($ch);
            curl_close($ch);
            return json_decode($response, true);
        }
        
        // MODO ENLACE (Fallback)
        return [
            'status' => 'link_generated',
            'url' => "https://wa.me/{$to_phone}?text=" . urlencode($message)
        ];
    }

    // Envía Email
    public static function sendEmail($to_email, $subject, $body) {
        $headers = "From: JHUNTITU <no-reply@jhuntitu.com>\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        return mail($to_email, $subject, $body, $headers);
    }

    // Lógica principal de notificación
    public static function notifyStatusChange($pedido_id, $new_status, $client_phone, $client_email) {
        global $pdo;
        
        try {
            $stmt = $pdo->prepare("SELECT tracking_code, total, adelanto FROM pedidos WHERE id = ?");
            $stmt->execute([$pedido_id]);
            $pedido = $stmt->fetch();
            
            if (!$pedido) return;

            $status_labels = [
                'pendiente' => '⏳ Pendiente',
                'confirmado' => '✅ Confirmado',
                'en proceso' => '🔨 En Proceso',
                'terminando detalles' => ' Terminando Detalles',
                'listo para recoger' => '📦 Listo para Recoger',
                'entregado' => '🚚 Entregado',
                'cancelado' => '❌ Cancelado'
            ];

            $status_text = $status_labels[$new_status] ?? $new_status;
            $message = " *JHUNTITU - Actualización de Pedido*\n\n";
            $message .= "Tu pedido *{$pedido['tracking_code']}* ha cambiado a: *{$status_text}*\n";
            $message .= "💰 Total: Bs. {$pedido['total']}\n";
            
            if ($pedido['adelanto'] > 0) {
                $restante = $pedido['total'] - $pedido['adelanto'];
                $message .= "💵 Restante por pagar: Bs. {$restante}\n";
            }
            
            $message .= "\n🔗 Ver detalles: " . SITE_URL . "/clientes/index.php";
            $message .= "\n\n¿Dudas? Contáctanos al soporte.";

            // Enviar WhatsApp
            if (!empty($client_phone)) {
                $phone = preg_match('/^591/', $client_phone) ? $client_phone : '591' . $client_phone;
                self::sendWhatsApp($phone, $message);
            }

            // Enviar Email
            if (!empty($client_email)) {
                $subject = "JHUNTITU: Tu pedido {$pedido['tracking_code']} está {$status_text}";
                $html_body = nl2br($message);
                self::sendEmail($client_email, $subject, $html_body);
            }
        } catch (Exception $e) {
            // Log de error opcional
            error_log("Error enviando notificación: " . $e->getMessage());
        }
    }
}