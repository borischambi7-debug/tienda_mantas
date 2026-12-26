<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['cliente']);

// =============================================================================
// ✅ CARGAR CONFIGURACIÓN DE PAGO (QR y Banco)
// =============================================================================
$config_pago = [];
try {
    $stmt_cfg = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'banco_nombre', 'banco_numero_cuenta', 'banco_titular', 'qr_pago_url')");
    while ($row = $stmt_cfg->fetch(PDO::FETCH_ASSOC)) {
        $config_pago[$row['clave']] = $row['valor'];
    }
} catch (Exception $e) {}

$nombre_empresa = $config_pago['nombre_empresa'] ?? 'JHUNTITU';
$banco_nombre = $config_pago['banco_nombre'] ?? 'Banco Unión';
$banco_cuenta = $config_pago['banco_numero_cuenta'] ?? '';
$banco_titular = $config_pago['banco_titular'] ?? $nombre_empresa;
$qr_image = $config_pago['qr_pago_url'] ?? '';

// =============================================================================
// LÓGICA DEL CHECKOUT
// =============================================================================
$uid = $_SESSION['user_id'];

// Obtener cliente_id (con fallback por si la tabla 'clientes' no existe o usa el mismo ID)
try {
    $cid = $pdo->prepare("SELECT id FROM clientes WHERE usuario_id = ?"); 
    $cid->execute([$uid]); 
    $clienteId = $cid->fetchColumn();
    if (!$clienteId) $clienteId = $uid; 
} catch (Exception $e) {
    $clienteId = $uid;
}

// 📦 Obtener reservas pendientes (✅ CORREGIDO: Sin fecha_expiracion)
try {
    $reservas = $pdo->prepare("
        SELECT r.id as reserva_id, r.variante_id, r.cantidad, 
               v.sku, CONCAT(p.nombre, ' (', COALESCE(v.color, ''), ' ', COALESCE(v.talla, ''), ')') as producto, 
               p.precio_base 
        FROM reservas r 
        JOIN variantes v ON r.variante_id = v.id 
        JOIN productos p ON v.producto_id = p.id 
        WHERE r.cliente_id = ? AND r.estado = 'pendiente_pago'
        ORDER BY r.id DESC
    ");
    $reservas->execute([$clienteId]); 
    $items = $reservas->fetchAll();
} catch (Exception $e) {
    $items = [];
    error_log("Error al obtener reservas: " . $e->getMessage());
}

// 🏢 Obtener sucursales activas
try {
    $sucursales = $pdo->query("SELECT id, nombre, direccion FROM sucursales WHERE estado = 'activo' ORDER BY nombre")->fetchAll();
} catch (Exception $e) {
    $sucursales = [];
}

// 💳 Procesar pago
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirmar']) && !empty($items)) {
    verifyCSRF();
    
    $total = array_sum(array_map(fn($i) => $i['precio_base'] * $i['cantidad'], $items));
    $dirId = (int)($_POST['direccion_id'] ?? 0);
    $sucursalId = (int)($_POST['sucursal_id'] ?? 0);
    $metodoInput = $_POST['metodo'] ?? 'qr_banco';
    $pagoConfirmado = isset($_POST['pago_confirmado']) ? (int)$_POST['pago_confirmado'] : 0;
    
    if ($sucursalId <= 0) {
        setFlash('❌ Selecciona la sucursal de retiro.', 'danger');
        header('Location: checkout.php'); exit;
    }
    
    $mapMetodos = [
        'qr_banco' => 'qr_banco',
        'transferencia' => 'transferencia_bancaria',
        'efectivo' => 'efectivo',
        'tarjeta' => 'tarjeta_credito_debito'
    ];
    $metodoDB = $mapMetodos[$metodoInput] ?? 'efectivo';

    if ($metodoInput === 'tarjeta') {
        if (empty($_POST['tarjeta_numero']) || empty($_POST['tarjeta_fecha']) || empty($_POST['tarjeta_cvv']) || empty($_POST['tarjeta_titular'])) {
            setFlash('❌ Completa todos los datos de la tarjeta.', 'danger');
            header('Location: checkout.php'); exit;
        }
    }
    
    if (in_array($metodoInput, ['qr_banco', 'transferencia']) && $pagoConfirmado !== 1) {
        setFlash('⚠️ Debes confirmar si realizaste el pago.', 'warning');
        header('Location: checkout.php'); exit;
    }
    
    $pdo->beginTransaction();
    try {
        $notas = 'Pago: ' . $metodoDB;

        // 1. Crear pedido
        $pdo->prepare("INSERT INTO pedidos (cliente_id, sucursal_id, vendedor_id, estado, total, direccion_envio_id, notas) 
                       VALUES (?, ?, NULL, 'pendiente', ?, ?, ?)")
            ->execute([$clienteId, $sucursalId, $total, $dirId, $notas]);
        $pid = $pdo->lastInsertId();
        
        // 2. Procesar items
        foreach($items as $i) {
            $pdo->prepare("INSERT INTO pedido_detalles (pedido_id, variante_id, cantidad, precio_unitario) 
                           VALUES (?, ?, ?, ?)")
                ->execute([$pid, $i['variante_id'], $i['cantidad'], $i['precio_base']]);
            
            $pdo->prepare("UPDATE reservas SET estado = 'confirmada' WHERE id = ?")
                ->execute([$i['reserva_id']]);
            
            // Nota: Si tu tabla usa 'sucursal_id' en lugar de 'almacen_id', cámbialo aquí:
            $pdo->prepare("UPDATE stock SET cantidad = cantidad - ? WHERE variante_id = ? AND sucursal_id = ?")
                ->execute([$i['cantidad'], $i['variante_id'], $sucursalId]);
        }
        
        // 3. Registrar pago
        $referencia = '';
        if ($metodoInput === 'tarjeta') {
            $num = preg_replace('/\D/', '', $_POST['tarjeta_numero']);
            $referencia = 'Tarjeta ****' . substr($num, -4);
        } elseif ($metodoInput === 'qr_banco') {
            $referencia = 'QR - ' . ($_POST['qr_confirmacion'] ?? 'Pendiente');
        } elseif ($metodoInput === 'transferencia') {
            $referencia = 'Transferencia - ' . ($_POST['transferencia_ref'] ?? 'Pendiente');
        }
        
        $pdo->prepare("INSERT INTO pagos (pedido_id, factura_id, metodo, monto, referencia) 
                       VALUES (?, NULL, ?, ?, ?)")
            ->execute([$pid, $metodoDB, $total, $referencia]);
            
        $pdo->commit();
        setFlash('✅ Pedido #' . $pid . ' creado exitosamente. ' . ($metodoInput === 'efectivo' ? 'Paga al recoger en sucursal.' : 'Pago registrado, esperando validación.'));
        header('Location: historial.php'); exit;
        
    } catch(Exception $e) { 
        $pdo->rollBack(); 
        setFlash('❌ Error al procesar el pedido: ' . $e->getMessage(), 'danger'); 
    }
}

// 📍 Obtener direcciones del cliente
try {
    $dirsStmt = $pdo->prepare("SELECT id, direccion_linea1, ciudad, departamento FROM direcciones WHERE cliente_id = ? ORDER BY es_principal DESC LIMIT 5"); 
    $dirsStmt->execute([$clienteId]); 
    $direcciones = $dirsStmt->fetchAll();
} catch (Exception $e) {
    $direcciones = [];
}

$total = array_sum(array_map(fn($i) => $i['precio_base'] * $i['cantidad'], $items));

// Fallback de formato de moneda
if (!function_exists('formatBOB')) {
    function formatBOB($amount): string {
        return 'Bs. ' . number_format((float)$amount, 2, ',', '.');
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | <?= e($nombre_empresa) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #e2e8f0; min-height: 100vh; font-family: system-ui, sans-serif; }
        .card-glass { background: rgba(255,255,255,0.04); backdrop-filter: blur(12px); border: 1px solid rgba(255,255,255,0.08); color: #fff; border-radius: 16px; overflow: hidden; }
        .card-glass .card-header { background: rgba(255,255,255,0.03); border-bottom: 1px solid rgba(255,255,255,0.08); padding: 1rem 1.5rem; }
        .form-control, .form-select { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; }
        .form-control:focus, .form-select:focus { background: rgba(255,255,255,0.1); border-color: #3b82f6; color: #fff; box-shadow: 0 0 0 0.25rem rgba(59,130,246,0.2); }
        .form-label { color: #cbd5e1; font-weight: 500; }
        
        .payment-method { display: none; animation: fadeIn 0.3s ease; }
        .payment-method.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        
        .qr-container, .bank-details { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; }
        .qr-img-dynamic { max-width: 200px; background: #fff; padding: 12px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.2); }
        
        .btn-primary { background: #3b82f6; border: none; border-radius: 8px; font-weight: 600; }
        .btn-primary:hover { background: #2563eb; }
        .btn-success { background: #10b981; border: none; border-radius: 8px; font-weight: 600; }
        .btn-success:hover { background: #059669; }
        
        #paymentModal .modal-content { background: rgba(15,23,42,0.95); border: 1px solid rgba(255,255,255,0.1); color: #fff; text-align: center; padding: 2rem; border-radius: 16px; backdrop-filter: blur(10px); }
        .loader { border: 4px solid rgba(255,255,255,0.1); border-top: 4px solid #3b82f6; border-radius: 50%; width: 48px; height: 48px; animation: spin 1s linear infinite; margin: 0 auto 1rem; }
        @keyframes spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body>
<nav class="navbar navbar-dark px-3 mb-4" style="background: rgba(15,23,42,0.8); backdrop-filter: blur(10px); border-bottom: 1px solid rgba(255,255,255,0.08);">
    <div class="container-fluid">
        <span class="navbar-brand fw-bold">💳 Finalizar Compra | <?= e($nombre_empresa) ?></span>
        <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-house me-1"></i> Mi Cuenta</a>
    </div>
</nav>

<div class="container mt-2 mb-5">
    <?php if($f = getFlash()): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show"><?= e($f['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    
    <?php if(empty($items)): ?>
        <div class="card-glass p-5 text-center">
            <i class="bi bi-basket text-muted" style="font-size: 3rem;"></i>
            <h4 class="mt-3">No tienes reservas pendientes</h4>
            <a href="../catalogo.php" class="btn btn-outline-info mt-3">🧶 Hacer una nueva reserva</a>
        </div>
    <?php else: ?>
    <form method="POST" id="checkoutForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="confirmar" value="1">
        <input type="hidden" name="pago_confirmado" id="pagoConfirmado" value="0">
        <input type="hidden" name="is_retiro" value="1">
        
        <div class="row g-4">
            <!-- 📦 Resumen -->
            <div class="col-lg-5">
                <div class="card-glass h-100">
                    <div class="card-header"><h5 class="mb-0">📦 Resumen del Pedido</h5></div>
                    <div class="card-body p-4">
                        <table class="table table-borderless text-light mb-0">
                            <thead class="border-bottom border-secondary"><tr><th>Producto</th><th class="text-center">Cant</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                            <?php foreach($items as $i): $sub = $i['precio_base'] * $i['cantidad']; ?>
                                <tr>
                                    <td class="align-middle"><small><?= e($i['producto']) ?></small></td>
                                    <td class="text-center align-middle"><?= $i['cantidad'] ?></td>
                                    <td class="text-end align-middle fw-bold"><?= formatBOB($sub) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot class="border-top border-secondary pt-2">
                                <tr>
                                    <th colspan="2" class="text-end fs-5">TOTAL:</th>
                                    <th class="text-end fs-4 text-success"><?= formatBOB($total) ?></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 💳 Datos de Pago y Ubicación -->
            <div class="col-lg-7">
                <div class="card-glass">
                    <div class="card-header"><h5 class="mb-0">📍 Ubicación y Pago</h5></div>
                    <div class="card-body p-4">
                        <!-- 🏢 SUCURSAL -->
                        <div class="mb-4">
                            <label class="form-label">🏪 Sucursal de Retiro *</label>
                            <select name="sucursal_id" class="form-select form-select-lg" required>
                                <option value="">Seleccionar sucursal...</option>
                                <?php foreach($sucursales as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['nombre']) ?> - <?= e($s['direccion']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 📍 DIRECCIÓN (Opcional) -->
                        <div class="mb-4">
                            <label class="form-label">🏠 Dirección de Envío (Opcional)</label>
                            <select name="direccion_id" class="form-select">
                                <option value="0">Retiro en sucursal seleccionada (Sin envío)</option>
                                <?php foreach($direcciones as $d): ?>
                                    <option value="<?= $d['id'] ?>"><?= e($d['direccion_linea1']) ?>, <?= e($d['ciudad']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 💳 MÉTODOS DE PAGO -->
                        <div class="mb-3">
                            <label class="form-label mb-3">💳 Método de Pago del Adelanto</label>
                            
                            <div class="form-check p-3 mb-2 rounded border border-secondary" style="background: rgba(255,255,255,0.03); cursor: pointer;" onclick="document.getElementById('qr_banco').click()">
                                <input class="form-check-input mt-1" type="radio" name="metodo" id="qr_banco" value="qr_banco" onchange="showPayment('qr')" checked>
                                <label class="form-check-label ms-2 w-100" for="qr_banco">
                                    <strong>📱 QR Bancario</strong>
                                    <div class="small text-muted">Escanea el código con tu app bancaria</div>
                                </label>
                            </div>

                            <div class="form-check p-3 mb-2 rounded border border-secondary" style="background: rgba(255,255,255,0.03); cursor: pointer;" onclick="document.getElementById('transferencia').click()">
                                <input class="form-check-input mt-1" type="radio" name="metodo" id="transferencia" value="transferencia" onchange="showPayment('transferencia')">
                                <label class="form-check-label ms-2 w-100" for="transferencia">
                                    <strong>🏦 Transferencia Bancaria</strong>
                                    <div class="small text-muted">Realiza una transferencia a nuestra cuenta</div>
                                </label>
                            </div>

                            <div class="form-check p-3 mb-2 rounded border border-secondary" style="background: rgba(255,255,255,0.03); cursor: pointer;" onclick="document.getElementById('efectivo').click()">
                                <input class="form-check-input mt-1" type="radio" name="metodo" id="efectivo" value="efectivo" onchange="showPayment('efectivo')">
                                <label class="form-check-label ms-2 w-100" for="efectivo">
                                    <strong>💵 Efectivo</strong>
                                    <div class="small text-muted">Paga el total al momento de recoger en sucursal</div>
                                </label>
                            </div>

                            <div class="form-check p-3 rounded border border-secondary" style="background: rgba(255,255,255,0.03); cursor: pointer;" onclick="document.getElementById('tarjeta').click()">
                                <input class="form-check-input mt-1" type="radio" name="metodo" id="tarjeta" value="tarjeta" onchange="showPayment('tarjeta')">
                                <label class="form-check-label ms-2 w-100" for="tarjeta">
                                    <strong>💳 Tarjeta de Crédito/Débito</strong>
                                    <div class="small text-muted">Pago seguro con tarjeta</div>
                                </label>
                            </div>
                        </div>

                        <hr class="border-secondary my-4">

                        <!-- ✅ QR DINÁMICO -->
                        <div id="pay-qr" class="payment-method active">
                            <div class="qr-container text-center p-4">
                                <h6 class="mb-3 text-white"><i class="bi bi-qr-code-scan me-2"></i>Escanea para pagar</h6>
                                <?php if(!empty($qr_image) && file_exists($baseDir . $qr_image)): ?>
                                    <img src="<?= e($qr_image) ?>" alt="QR de Pago" class="qr-img-dynamic mb-3">
                                    <p class="small text-muted mb-3">Total a pagar: <strong class="text-white fs-5"><?= formatBOB($total) ?></strong></p>
                                <?php else: ?>
                                    <div class="p-4 text-muted">
                                        <i class="bi bi-qr-code" style="font-size: 3.5rem; opacity: 0.5;"></i>
                                        <p class="mt-2 mb-0">El código QR no está configurado en el sistema.<br>Por favor, selecciona Transferencia o Efectivo.</p>
                                    </div>
                                <?php endif; ?>
                                <div class="d-grid gap-2 col-10 mx-auto mt-2">
                                    <button type="button" class="btn btn-success" onclick="confirmPay(true)"><i class="bi bi-check-circle me-2"></i>Ya realicé el pago</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="confirmPay(false)">⏳ Lo haré más tarde</button>
                                </div>
                                <input type="hidden" name="qr_confirmacion" id="qrConf" value="Pendiente">
                            </div>
                        </div>

                        <!-- ✅ TRANSFERENCIA DINÁMICA -->
                        <div id="pay-transferencia" class="payment-method">
                            <div class="bank-details p-4">
                                <h6 class="mb-3 text-white"><i class="bi bi-bank me-2"></i>Datos para Transferencia</h6>
                                <div class="mb-3 d-flex justify-content-between align-items-center p-3 rounded" style="background: rgba(255,255,255,0.05);">
                                    <span class="text-muted small text-uppercase">Banco</span>
                                    <strong class="text-white fs-6"><?= e($banco_nombre) ?></strong>
                                </div>
                                <div class="mb-3 d-flex justify-content-between align-items-center p-3 rounded" style="background: rgba(255,255,255,0.05);">
                                    <span class="text-muted small text-uppercase">N° de Cuenta</span>
                                    <strong class="text-info fs-6" style="cursor: pointer;" onclick="navigator.clipboard.writeText('<?= e($banco_cuenta) ?>'); alert('✅ Cuenta copiada al portapapeles')" title="Click para copiar">
                                        <?= e($banco_cuenta ?: 'Consultar en tienda') ?> <i class="bi bi-clipboard ms-2 small"></i>
                                    </strong>
                                </div>
                                <div class="mb-3 d-flex justify-content-between align-items-center p-3 rounded" style="background: rgba(255,255,255,0.05);">
                                    <span class="text-muted small text-uppercase">Titular</span>
                                    <strong class="text-white fs-6"><?= e($banco_titular) ?></strong>
                                </div>
                                <hr class="border-secondary my-3">
                                <label class="form-label small text-muted">Número de referencia o comprobante</label>
                                <input type="text" name="transferencia_ref" class="form-control mb-3" placeholder="Ej: 123456789">
                                <div class="d-grid gap-2">
                                    <button type="button" class="btn btn-success" onclick="confirmPay(true)"><i class="bi bi-check-circle me-2"></i>Ya transferí</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="confirmPay(false)">⏳ Pendiente</button>
                                </div>
                            </div>
                        </div>

                        <!-- Efectivo -->
                        <div id="pay-efectivo" class="payment-method">
                            <div class="alert alert-info py-3 mb-0 border-0" style="background: rgba(59,130,246,0.1); color: #93c5fd;">
                                <i class="bi bi-info-circle me-2"></i> Paga el total en efectivo al momento de recoger tu pedido en la sucursal seleccionada.
                            </div>
                            <button type="button" class="btn btn-primary w-100 mt-3" onclick="confirmPay(true)">🛒 Confirmar para recoger</button>
                        </div>

                        <!-- Tarjeta -->
                        <div id="pay-tarjeta" class="payment-method">
                            <div class="p-3 rounded" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08);">
                                <div class="row g-3 mb-3">
                                    <div class="col-12">
                                        <label class="form-label small">Número de Tarjeta</label>
                                        <input type="text" name="tarjeta_numero" id="t-num" class="form-control" placeholder="0000 0000 0000 0000" maxlength="19">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small">Vencimiento</label>
                                        <input type="text" name="tarjeta_fecha" id="t-fech" class="form-control" placeholder="MM/AA" maxlength="5">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small">CVV</label>
                                        <input type="text" name="tarjeta_cvv" id="t-cvv" class="form-control" placeholder="123" maxlength="3">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small">Nombre del Titular</label>
                                        <input type="text" name="tarjeta_titular" id="t-tit" class="form-control" placeholder="Como aparece en la tarjeta">
                                    </div>
                                </div>
                                <button type="button" class="btn btn-primary w-100" onclick="confirmPay(true)">💳 Pagar ahora</button>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 text-center">
            <button type="submit" class="btn btn-success btn-lg px-5 shadow-lg" id="btnFinalizar" disabled style="transition: all 0.3s;">
                ✅ Confirmar Pedido
            </button>
            <p class="text-muted small mt-2">Al confirmar, aceptas nuestros términos y condiciones de compra.</p>
        </div>
    </form>
    <?php endif; ?>
</div>

<!-- 🟦 MODAL DE PROCESAMIENTO -->
<div class="modal fade" id="paymentModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="loader"></div>
            <h5 class="mb-2">Procesando Pago...</h5>
            <p class="text-muted small mb-3">Validando transacción de forma segura</p>
            <div class="progress" style="height: 6px; background: rgba(255,255,255,0.1); border-radius: 3px;">
                <div id="payProgress" class="progress-bar bg-success" style="width: 0%; transition: width 0.1s linear;"></div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleReq(id, enable) {
    const el = document.getElementById(id);
    if(el) {
        el.querySelectorAll('input').forEach(i => enable ? i.setAttribute('required','') : i.removeAttribute('required'));
    }
}

function showPayment(m) {
    document.querySelectorAll('.payment-method').forEach(e => e.classList.remove('active'));
    const target = document.getElementById('pay-'+m);
    if(target) target.classList.add('active');
    
    ['qr','transferencia','efectivo','tarjeta'].forEach(x => toggleReq('pay-'+x, false));
    if(m === 'tarjeta') toggleReq('pay-tarjeta', true);
}

function confirmPay(ok) {
    if(ok) {
        document.getElementById('pagoConfirmado').value = '1';
        document.getElementById('qrConf').value = 'Confirmado';
        const btn = document.getElementById('btnFinalizar');
        btn.disabled = false;
        btn.classList.remove('btn-success');
        btn.classList.add('btn-primary');
        btn.scrollIntoView({behavior:'smooth', block:'center'});
    }
}

// ✅ MODAL DE PROCESAMIENTO (Simulación de 4-8 seg)
document.getElementById('checkoutForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const duracion = Math.floor(Math.random() * 4) + 4; 
    const modal = new bootstrap.Modal(document.getElementById('paymentModal'));
    modal.show();
    
    let prog = 0;
    const step = 100 / (duracion * 10);
    const bar = document.getElementById('payProgress');
    const timer = setInterval(() => {
        prog += step;
        if(prog >= 100) { 
            prog = 100; 
            clearInterval(timer); 
        }
        bar.style.width = prog + '%';
        if(prog === 100) {
            setTimeout(() => {
                modal.hide();
                e.target.submit(); 
            }, 500);
        }
    }, 100);
});

// Formateo automático de tarjetas
document.getElementById('t-num')?.addEventListener('input', e => {
    e.target.value = e.target.value.replace(/\s/g,'').replace(/(\d{4})/g,'$1 ').trim();
});
document.getElementById('t-fech')?.addEventListener('input', e => { 
    let v = e.target.value.replace(/\D/g,''); 
    if(v.length >= 2) v = v.slice(0,2) + '/' + v.slice(2,4); 
    e.target.value = v; 
});

document.addEventListener('DOMContentLoaded', () => showPayment('qr'));
</script>
</body>
</html>