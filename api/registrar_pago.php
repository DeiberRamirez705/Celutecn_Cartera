<?php
date_default_timezone_set('America/Bogota');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa POST.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$credito_id = isset($input['credito_id']) ? (int)$input['credito_id'] : 0;
$monto      = isset($input['monto']) ? (int)$input['monto'] : 0;
$fecha_pago = trim($input['fecha_pago'] ?? '');
$referencia = trim($input['referencia'] ?? '');

// --- 1. VALIDACIONES BÁSICAS ---
if ($credito_id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ID de crédito inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($monto <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El monto del pago debe ser un número entero positivo.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($referencia === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La referencia del pago es obligatoria.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$dtPago = DateTime::createFromFormat('Y-m-d', $fecha_pago);
if (!$dtPago || $dtPago->format('Y-m-d') !== $fecha_pago) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La fecha de pago debe tener formato YYYY-MM-DD.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$hoy = new DateTime('today');
if ($dtPago > $hoy) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La fecha de pago no puede ser futura.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// --- 2. PROCESAR PAGO CON TRANSACCIÓN ---
try {
    $pdo->beginTransaction();

    // Verificar que el crédito exista (FOR UPDATE bloquea la fila mientras dura la transacción)
    $stmt = $pdo->prepare('SELECT id FROM creditos WHERE id = ? FOR UPDATE');
    $stmt->execute([$credito_id]);
    if (!$stmt->fetch()) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'El crédito no existe.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Verificar que la referencia no exista ya (evitar duplicados)
    $stmt = $pdo->prepare('SELECT id FROM pagos WHERE referencia = ?');
    $stmt->execute([$referencia]);
    if ($stmt->fetch()) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Ya existe un pago registrado con esa referencia.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Obtener cuotas ordenadas de la más antigua a la más reciente con lo ya abonado
    $stmtCuotas = $pdo->prepare(
        'SELECT
            cu.id,
            cu.numero_cuota,
            cu.fecha_vencimiento,
            cu.valor_cuota,
            COALESCE(SUM(ap.monto_aplicado), 0) AS total_abonado
         FROM cuotas cu
         LEFT JOIN aplicaciones_pago ap ON ap.cuota_id = cu.id
         WHERE cu.credito_id = ?
         GROUP BY cu.id, cu.numero_cuota, cu.fecha_vencimiento, cu.valor_cuota
         ORDER BY cu.numero_cuota ASC'
    );
    $stmtCuotas->execute([$credito_id]);
    $cuotas = $stmtCuotas->fetchAll();

    // Calcular saldo total pendiente
    $saldo_total = 0;
    foreach ($cuotas as $cu) {
        $saldo_total += ((int)$cu['valor_cuota'] - (int)$cu['total_abonado']);
    }

    if ($saldo_total === 0) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Este crédito ya está terminado (saldo cero).'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($monto > $saldo_total) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => "El pago ($monto) supera el saldo total pendiente ($saldo_total)."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Insertar el pago
    $stmtPago = $pdo->prepare(
        'INSERT INTO pagos (credito_id, monto, fecha_pago, referencia)
         VALUES (?, ?, ?, ?)'
    );
    $stmtPago->execute([$credito_id, $monto, $fecha_pago, $referencia]);
    $pago_id = (int)$pdo->lastInsertId();

    // Distribuir el pago desde la cuota pendiente más antigua
    $restante = $monto;
    $distribucion = [];
    $stmtApp = $pdo->prepare(
        'INSERT INTO aplicaciones_pago (pago_id, cuota_id, monto_aplicado)
         VALUES (?, ?, ?)'
    );

    foreach ($cuotas as $cu) {
        if ($restante <= 0) {
            break;
        }

        $pendiente_cuota = (int)$cu['valor_cuota'] - (int)$cu['total_abonado'];
        if ($pendiente_cuota <= 0) {
            continue;
        }

        $a_aplicar = min($restante, $pendiente_cuota);
        $stmtApp->execute([$pago_id, (int)$cu['id'], $a_aplicar]);

        $distribucion[] = [
            'numero_cuota'   => (int)$cu['numero_cuota'],
            'monto_aplicado' => $a_aplicar,
            'saldo_cuota'    => $pendiente_cuota - $a_aplicar
        ];

        $restante -= $a_aplicar;
    }

    $pdo->commit();

    echo json_encode([
        'ok'           => true,
        'pago_id'      => $pago_id,
        'credito_id'   => $credito_id,
        'monto_pagado' => $monto,
        'referencia'   => $referencia,
        'nuevo_saldo'  => $saldo_total - $monto,
        'distribucion' => $distribucion
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'error'   => 'No se pudo registrar el pago.',
        'detalle' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}