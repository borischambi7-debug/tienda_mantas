<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['cliente']);

$usuario_id = $_SESSION['user_id'];
if (!isset($_SESSION['carrito'])) $_SESSION['carrito'] = [];

// =============================================================================
// 🏢 CARGAR SUCURSALES
// =============================================================================
$sucursales = [];
try {
    $sucursales = $pdo->query("SELECT id, nombre, direccion FROM sucursales WHERE estado='activo' ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { error_log("Sucursales: " . $e->getMessage()); }

// =============================================================================
// 🛒 Agregar producto
// =============================================================================
if (isset($_GET['add'])) {
    $pid = (int)$_GET['add'];
    try {
        $stmt = $pdo->prepare("SELECT p.id, p.nombre, p.precio_base, p.imagen_url, v.talla, v.color, v.id as vid 
                               FROM productos p JOIN variantes v ON p.id = v.producto_id 
                               WHERE p.id = ? AND p.estado_sistema = 'activo' LIMIT 1");
        $stmt->execute([$pid]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($p) {
            $k = $p['vid'];
            if (isset($_SESSION['carrito'][$k])) {
                $_SESSION['carrito'][$k]['cant']++;
            } else {
                $_SESSION['carrito'][$k] = [
                    'pid' => $p['id'], 'vid' => $k, 'nombre' => $p['nombre'],
                    'precio' => (float)$p['precio_base'], 'talla' => $p['talla'],
                    'color' => $p['color'], 'img' => $p['imagen_url'], 'cant' => 1
                ];
            }
            $_SESSION['flash'] = ['msg' => '✅ Agregado a tu reserva', 'type' => 'success'];
        }
    } catch (Exception $e) {
        $_SESSION['flash'] = ['msg' => '❌ ' . $e->getMessage(), 'type' => 'danger'];
    }
    header('Location: carrito.php'); exit;
}

// =============================================================================
// 🗑️ Eliminar producto
// =============================================================================
if (isset($_GET['remove'])) {
    unset($_SESSION['carrito'][$_GET['remove']]);
    header('Location: carrito.php'); exit;
}

// =============================================================================
// 🔄 Actualizar cantidades
// =============================================================================
if (isset($_POST['update'])) {
    foreach ($_POST['cant'] as $k => $v) {
        if (isset($_SESSION['carrito'][$k])) {
            $_SESSION['carrito'][$k]['cant'] = max(1, (int)$v);
        }
    }
    header('Location: carrito.php'); exit;
}

// =============================================================================
// 💳 Confirmar Reserva (✅ CON DESCUENTO DE STOCK + SUCURSAL + KARDEX)
// =============================================================================
if (isset($_POST['confirmar']) && !empty($_SESSION['carrito'])) {
    $metodo_pago = $_POST['metodo_pago'] ?? 'transferencia';
    $sucursal_id = (int)($_POST['sucursal_id'] ?? 0);

    if (!in_array($metodo_pago, ['transferencia', 'qr'])) {
        $_SESSION['flash'] = ['msg' => '⚠️ Selecciona un método de pago válido.', 'type' => 'warning'];
    } elseif ($sucursal_id <= 0) {
        $_SESSION['flash'] = ['msg' => '⚠️ Selecciona la sucursal donde recogerás tu pedido.', 'type' => 'warning'];
    } else {
        try {
            $pdo->beginTransaction();

            // ✅ PASO 1: VALIDAR STOCK DISPONIBLE EN ESA SUCURSAL
            $faltantes = [];
            foreach ($_SESSION['carrito'] as $i) {
                $stmt_stock = $pdo->prepare("SELECT COALESCE(cantidad, 0) FROM stock WHERE variante_id = ? AND sucursal_id = ?");
                $stmt_stock->execute([$i['vid'], $sucursal_id]);
                $stock_actual = (int)($stmt_stock->fetchColumn() ?: 0);

                if ($stock_actual < $i['cant']) {
                    $faltantes[] = "{$i['nombre']} (disponible: {$stock_actual}, solicitado: {$i['cant']})";
                }
            }

            if (!empty($faltantes)) {
                $pdo->rollBack();
                $_SESSION['flash'] = ['msg' => '❌ Stock insuficiente: ' . implode(' | ', $faltantes), 'type' => 'danger'];
            } else {
                // ✅ PASO 2: CREAR EL PEDIDO CON SUCURSAL REAL
                $total = array_sum(array_map(fn($i) => $i['precio'] * $i['cant'], $_SESSION['carrito']));
                $adelanto_total = $total * 0.20;
                $codigo_reserva = 'RES-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));

                $_SESSION['reserva_metodo_pago'] = $metodo_pago;

                $stmt = $pdo->prepare("INSERT INTO pedidos 
                    (cliente_id, sucursal_id, sucursal_recogida_id, estado, total, adelanto, tipo_pedido, fecha, tracking_code, activo, notas) 
                    VALUES (?, ?, ?, 'pendiente', ?, ?, 'personalizado', NOW(), ?, 1, ?)");
                $stmt->execute([
                    $usuario_id,
                    $sucursal_id,
                    $sucursal_id,
                    $total,
                    $adelanto_total,
                    $codigo_reserva,
                    "Reserva online. Método de adelanto: " . strtoupper($metodo_pago)
                ]);
                $pedido_id = (int)$pdo->lastInsertId();

                // ✅ PASO 3: DETALLES + DESCUENTO DE STOCK + KARDEX
                foreach ($_SESSION['carrito'] as $i) {
                    // Insertar detalle
                    $stmt_det = $pdo->prepare("INSERT INTO pedido_detalles 
                        (pedido_id, variante_id, cantidad, precio_unitario) VALUES (?, ?, ?, ?)");
                    $stmt_det->execute([$pedido_id, $i['vid'], $i['cant'], $i['precio']]);

                    // ✅ DESCUENTAR STOCK
                    $stmt_upd = $pdo->prepare("UPDATE stock SET cantidad = cantidad - ? 
                                               WHERE variante_id = ? AND sucursal_id = ?");
                    $stmt_upd->execute([$i['cant'], $i['vid'], $sucursal_id]);

                    // ✅ REGISTRAR EN KARDEX
                    try {
                        $stmt_saldo = $pdo->prepare("SELECT cantidad FROM stock WHERE variante_id = ? AND sucursal_id = ?");
                        $stmt_saldo->execute([$i['vid'], $sucursal_id]);
                        $nuevo_saldo = (int)($stmt_saldo->fetchColumn() ?: 0);

                        $pdo->prepare("INSERT INTO kardex 
                            (producto_id, tipo_movimiento, cantidad, precio_unitario, total_movimiento, entidad, referencia, descripcion, saldo_cantidad, saldo_valor, usuario_id, fecha) 
                            VALUES (?, 'SALIDA', ?, ?, ?, 'Reserva Online', ?, ?, ?, ?, ?, NOW())")
                            ->execute([
                                $i['pid'],
                                $i['cant'],
                                $i['precio'],
                                $i['precio'] * $i['cant'],
                                $codigo_reserva,
                                "Reserva: {$i['nombre']} x{$i['cant']}",
                                $nuevo_saldo,
                                $nuevo_saldo * $i['precio'],
                                $usuario_id
                            ]);
                    } catch (Exception $e) {
                        error_log("Kardex reserva: " . $e->getMessage());
                    }
                }

                $_SESSION['carrito'] = [];
                $pdo->commit();

                header('Location: ticket-reserva.php?id=' . $pedido_id);
                exit;
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['flash'] = ['msg' => '❌ Error al reservar: ' . $e->getMessage(), 'type' => 'danger'];
        }
    }
}

// =============================================================================
// ⚙️ CONFIGURACIÓN (QR + Banco)
// =============================================================================
$config = [];
try {
    $s = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN 
        ('nombre_empresa','banco_nombre','banco_numero_cuenta','banco_titular','qr_pago_url')");
    while ($r = $s->fetch(PDO::FETCH_ASSOC)) $config[$r['clave']] = $r['valor'];
} catch (Exception $e) {}

$nombre        = $config['nombre_empresa'] ?? 'JHUNTITU';
$banco_nombre  = $config['banco_nombre'] ?? 'Banco Unión';
$banco_cuenta  = $config['banco_numero_cuenta'] ?? '';
$banco_titular = $config['banco_titular'] ?? $nombre;
$qr_image      = $config['qr_pago_url'] ?? '';

$total    = array_sum(array_map(fn($i) => $i['precio'] * $i['cant'], $_SESSION['carrito']));
$adelanto = $total * 0.20;
$saldo    = $total - $adelanto;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalizar Reserva | <?= e($nombre) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;}
        body{background:linear-gradient(135deg,var(--bg-dark)0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar{background:rgba(15,23,42,0.95);border-bottom:1px solid var(--border-light);padding:0.75rem 0;}
        .reserva-box{max-width:1000px;margin:2rem auto;padding:0 1rem;}@media(min-width:768px){.reserva-box{padding:0 2rem;}}
        .item-row{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1rem;margin-bottom:1rem;display:flex;gap:1rem;align-items:center;}@media(max-width:767px){.item-row{flex-direction:column;text-align:center;}}
        .item-row img,.item-row .ph{width:80px;height:80px;object-fit:cover;border-radius:8px;}
        .item-row .ph{background:rgba(255,255,255,0.05);display:flex;align-items:center;justify-content:center;color:var(--text-secondary);}
        .summary{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1.5rem;position:sticky;top:2rem;}@media(max-width:991px){.summary{position:static;margin-top:2rem;}}
        .horarios-box{background:rgba(59,130,246,0.1);border:1px solid rgba(59,130,246,0.3);border-radius:8px;padding:1rem;margin-bottom:1.5rem;}
        .horarios-box ul{padding-left:1.2rem;margin-bottom:0;}
        .pago-option{background:rgba(255,255,255,0.03);border:2px solid var(--border-light);border-radius:10px;padding:0.75rem;cursor:pointer;transition:0.2s;}
        .pago-option:hover{border-color:var(--accent);background:rgba(255,255,255,0.06);}
        .pago-option.active{border-color:var(--accent);background:rgba(59,130,246,0.15);}
        .pago-option input{display:none;}
        .pago-option i{font-size:1.5rem;margin-bottom:4px;display:block;}
        .banco-box{background:rgba(16,185,129,0.1);border:1px solid rgba(16,185,129,0.3);border-radius:8px;padding:1rem;margin-top:1rem;font-size:0.9rem;}
        .qr-container{text-align:center;margin-top:1rem;background:rgba(255,255,255,0.03);border-radius:12px;padding:1.5rem;border:1px dashed var(--border-light);}
        .qr-img{max-width:180px;background:#fff;padding:8px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.2);}
        .btn-confirm{background:var(--success);color:#fff;border:none;padding:1rem;border-radius:8px;font-weight:600;width:100%;transition:0.3s;}
        .btn-confirm:hover{background:#059669;color:#fff;}
        .empty{text-align:center;padding:4rem 2rem;color:var(--text-secondary);}
        .form-control{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;}
        .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
        /* ✅ Selector de sucursal */
        .sucursal-card{background:rgba(255,255,255,0.03);border:2px solid var(--border-light);border-radius:12px;padding:1rem;cursor:pointer;transition:0.2s;display:block;}
        .sucursal-card:hover{border-color:var(--accent);background:rgba(59,130,246,0.08);transform:translateY(-2px);}
        .sucursal-card.active{border-color:var(--accent);background:rgba(59,130,246,0.15);box-shadow:0 0 15px rgba(59,130,246,0.2);}
        .sucursal-card input{display:none;}
        .sucursal-card .name{font-weight:700;font-size:0.95rem;}
        .sucursal-card .dir{font-size:0.78rem;color:var(--text-secondary);margin-top:3px;}
    </style>
</head>
<body>
<nav class="navbar navbar-dark">
    <div class="container-fluid px-3">
        <a class="navbar-brand fw-bold" href="../index.php"><?= e($nombre) ?></a>
        <a href="../catalogo.php" class="btn btn-sm btn-outline-light"><i class="bi bi-arrow-left me-1"></i>Seguir Comprando</a>
    </div>
</nav>

<div class="reserva-box">
    <?php if (isset($_SESSION['flash'])): ?>
        <div class="alert alert-<?= e($_SESSION['flash']['type']) ?> alert-dismissible fade show mb-4">
            <?= e($_SESSION['flash']['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash']); endif; ?>

    <h2 class="mb-3"><i class="bi bi-clipboard-check me-2"></i>Tu Reserva</h2>

    <?php if (empty($_SESSION['carrito'])): ?>
        <div class="empty">
            <i class="bi bi-clipboard-x" style="font-size:4rem;opacity:0.3;"></i>
            <h4 class="mt-3">Tu reserva está vacía</h4>
            <a href="../catalogo.php" class="btn btn-primary mt-3"><i class="bi bi-grid me-2"></i>Ver Catálogo</a>
        </div>
    <?php else: ?>
    <form method="POST" id="formCarrito">
        <div class="row g-4">
            <div class="col-lg-7">
                <?php foreach ($_SESSION['carrito'] as $k => $i): ?>
                <div class="item-row">
                    <?php if (!empty($i['img']) && file_exists(__DIR__ . '/../' . $i['img'])): ?>
                        <img src="<?= e($i['img']) ?>" alt="<?= e($i['nombre']) ?>">
                    <?php else: ?>
                        <div class="ph"><i class="bi bi-image fs-2"></i></div>
                    <?php endif; ?>
                    <div class="flex-grow-1">
                        <h5 class="mb-1"><?= e($i['nombre']) ?></h5>
                        <p class="text-secondary mb-2 small">
                            <?php if (!empty($i['talla'])): ?>Talla: <?= e($i['talla']) ?><?php endif; ?>
                            <?php if (!empty($i['color'])): ?> • Color: <?= e($i['color']) ?><?php endif; ?>
                        </p>
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <div class="input-group input-group-sm" style="max-width:120px;">
                                <button type="button" class="btn btn-outline-secondary" onclick="aj(<?= $k ?>,-1)">-</button>
                                <input type="number" name="cant[<?= $k ?>]" value="<?= $i['cant'] ?>" min="1" class="form-control text-center" id="q<?= $k ?>">
                                <button type="button" class="btn btn-outline-secondary" onclick="aj(<?= $k ?>,1)">+</button>
                            </div>
                            <div class="fw-bold">Bs. <?= number_format($i['precio'] * $i['cant'], 2) ?></div>
                        </div>
                    </div>
                    <a href="carrito.php?remove=<?= $k ?>" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></a>
                </div>
                <?php endforeach; ?>

                <!-- ✅ SELECTOR DE SUCURSAL (OBLIGATORIO) -->
                <div class="mb-3">
                    <h6 class="mb-2"><i class="bi bi-geo-alt me-1"></i>¿Dónde recogerás tu pedido? *</h6>
                    <div class="row g-2">
                        <?php foreach ($sucursales as $s): ?>
                        <div class="col-md-6">
                            <label class="sucursal-card w-100" id="suc-<?= $s['id'] ?>" onclick="selectSucursal(<?= $s['id'] ?>)">
                                <input type="radio" name="sucursal_id" value="<?= $s['id'] ?>">
                                <div class="name"><i class="bi bi-shop me-1 text-primary"></i><?= e($s['nombre']) ?></div>
                                <div class="dir"><i class="bi bi-geo-alt-fill me-1"></i><?= e($s['direccion'] ?? 'Sin dirección') ?></div>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="horarios-box">
                    <h5 class="mb-2"><i class="bi bi-clock me-2"></i>Horarios de Recogida</h5>
                    <ul class="small mb-2">
                        <li><strong>Tiendas:</strong> Lunes a Viernes | 08:00 - 17:00</li>
                        <li><strong>Sucursal El Alto:</strong> Jueves y Domingos | 07:00 - 18:00</li>
                    </ul>
                    <p class="text-secondary mb-0" style="font-size:0.85rem;">
                        <i class="bi bi-info-circle me-1"></i>Tu pedido estará listo en 24-48 horas.
                    </p>
                </div>

                <button type="submit" name="update" class="btn btn-outline-primary w-100 mb-3"><i class="bi bi-arrow-repeat me-2"></i>Actualizar Cantidades</button>
            </div>

            <div class="col-lg-5">
                <div class="summary">
                    <h4 class="mb-3">Resumen de Pago</h4>
                    <div class="d-flex justify-content-between mb-2"><span class="text-secondary">Total Productos:</span><span>Bs. <?= number_format($total, 2) ?></span></div>
                    <hr class="border-secondary my-2">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Adelanto (20%):</span>
                        <span class="fw-bold text-warning">Bs. <?= number_format($adelanto, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-secondary">Saldo en tienda:</span>
                        <span class="fw-bold text-success">Bs. <?= number_format($saldo, 2) ?></span>
                    </div>

                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-shield-check me-1"></i>Realiza el pago del adelanto con uno de estos métodos:
                    </div>

                    <label class="form-label fw-bold mb-2">Método de Pago del Adelanto</label>
                    <div class="d-flex gap-2 mb-3">
                        <label class="pago-option active flex-fill text-center" id="opt-transferencia" onclick="selectPayment('transferencia')">
                            <input type="radio" name="metodo_pago" value="transferencia" checked>
                            <i class="bi bi-bank text-info"></i><span class="small">Transferencia</span>
                        </label>
                        <label class="pago-option flex-fill text-center" id="opt-qr" onclick="selectPayment('qr')">
                            <input type="radio" name="metodo_pago" value="qr">
                            <i class="bi bi-qr-code text-primary"></i><span class="small">Código QR</span>
                        </label>
                    </div>

                    <div id="info-transferencia" class="banco-box">
                        <strong><i class="bi bi-bank me-1"></i>Datos para Transferencia:</strong>
                        <p class="mb-1 mt-2">Banco: <strong><?= e($banco_nombre) ?></strong></p>
                        <p class="mb-1">Cuenta N°: 
                            <strong class="text-info" style="cursor:pointer;" onclick="copiarCuenta('<?= e($banco_cuenta) ?>')" title="Click para copiar">
                                <?= e($banco_cuenta ?: 'Consultar en tienda') ?> <i class="bi bi-clipboard small"></i>
                            </strong>
                        </p>
                        <p class="mb-0">Titular: <strong><?= e($banco_titular) ?></strong></p>
                        <div class="form-text mt-2">Transfiere <strong>Bs. <?= number_format($adelanto, 2) ?></strong> y guarda el comprobante.</div>
                    </div>

                    <div id="info-qr" class="qr-container" style="display:none;">
                        <?php if (!empty($qr_image) && file_exists(__DIR__ . '/../' . $qr_image)): ?>
                            <img src="../<?= e($qr_image) ?>" alt="QR de Pago" class="qr-img mx-auto">
                            <p class="small mt-3 mb-0 text-secondary">Escanea con tu app bancaria.<br>Monto: <strong class="text-white">Bs. <?= number_format($adelanto, 2) ?></strong></p>
                        <?php else: ?>
                            <div style="padding:2rem;color:var(--text-secondary);">
                                <i class="bi bi-qr-code" style="font-size:3rem;"></i>
                                <p class="mb-0">⚠️ QR no configurado. Usa Transferencia.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" name="confirmar" class="btn btn-confirm mt-4"><i class="bi bi-check-circle me-2"></i>Confirmar y Generar Ticket</button>
                </div>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function aj(k,c){let i=document.getElementById('q'+k),v=parseInt(i.value)+c;if(v<1)v=1;i.value=v;}

function selectPayment(m){
    document.getElementById('opt-transferencia').classList.remove('active');
    document.getElementById('opt-qr').classList.remove('active');
    document.getElementById('info-transferencia').style.display='none';
    document.getElementById('info-qr').style.display='none';
    if(m==='transferencia'){
        document.getElementById('opt-transferencia').classList.add('active');
        document.getElementById('info-transferencia').style.display='block';
    }else{
        document.getElementById('opt-qr').classList.add('active');
        document.getElementById('info-qr').style.display='block';
    }
}

// ✅ SELECCIÓN DE SUCURSAL
function selectSucursal(id){
    document.querySelectorAll('.sucursal-card').forEach(c=>c.classList.remove('active'));
    const card = document.getElementById('suc-'+id);
    if(card){
        card.classList.add('active');
        card.querySelector('input').checked = true;
    }
}

// ✅ VALIDAR SUCURSAL ANTES DE CONFIRMAR
document.getElementById('formCarrito').addEventListener('submit', function(e){
    const esConfirmar = e.submitter && e.submitter.name === 'confirmar';
    if(esConfirmar && !document.querySelector('input[name="sucursal_id"]:checked')){
        e.preventDefault();
        alert('⚠️ Por favor selecciona la sucursal donde recogerás tu pedido');
        document.querySelector('.sucursal-card')?.scrollIntoView({behavior:'smooth'});
    }
});

function copiarCuenta(t){
    if(!t) return;
    navigator.clipboard.writeText(t).then(()=>alert('✅ Cuenta copiada'));
}
</script>
</body>
</html>