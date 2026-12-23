<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa POST.']);
    exit;
}

// Recibir datos JSON (o formulario POST si se envía desde un form normal)
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$cedula        = trim($input['cedula'] ?? '');
$nombre        = trim($input['nombre'] ?? '');
$valor_equipo  = isset($input['valor_equipo']) ? (int)$input['valor_equipo'] : 0;
$cuota_inicial = isset($input['cuota_inicial']) ? (int)$input['cuota_inicial'] : -1;
$numero_cuotas = isset($input['numero_cuotas']) ? (int)$input['numero_cuotas'] : 0;
$fecha_inicio  = trim($input['fecha_inicio'] ?? '');

// --- 1. VALIDACIONES ---
if (!preg_match('/^\d{6,10}$/', $cedula)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La cédula debe tener entre 6 y 10 dígitos numéricos.']);
    exit;
}
if ($nombre === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El nombre del cliente es obligatorio.']);
    exit;
}
if ($valor_equipo <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El valor del equipo debe ser mayor a 0.']);
    exit;
}
if ($cuota_inicial < 0 || $cuota_inicial >= $valor_equipo) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La cuota inicial debe ser mayor o igual a 0 y menor que el valor del equipo.']);
    exit;
}
if ($numero_cuotas < 1 || $numero_cuotas > 12) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'El número de cuotas debe estar entre 1 y 12.']);
    exit;
}

$dtInicio = DateTime::createFromFormat('Y-m-d', $fecha_inicio);
if (!$dtInicio || $dtInicio->format('Y-m-d') !== $fecha_inicio) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La fecha de inicio debe tener formato YYYY-MM-DD.']);
    exit;
}

// --- 2. CÁLCULOS FINANCIEROS (pesos enteros) ---
$monto_financiado = $valor_equipo - $cuota_inicial;
$total_pagar      = (int) round($monto_financiado * (1 + 0.02 * $numero_cuotas));
$cuota_base       = intdiv($total_pagar, $numero_cuotas);
$resto            = $total_pagar - ($cuota_base * $numero_cuotas);

// Función para sumar meses conservando el día o usando el último día del mes
function calcularVencimiento(DateTime $inicio, int $meses): string {
    $diaOriginal = (int)$inicio->format('d');
    $anio = (int)$inicio->format('Y');
    $mes  = (int)$inicio->format('m') + $meses;

    $anio += intdiv($mes - 1, 12);
    $mes   = (($mes - 1) % 12) + 1;

    $ultimoDiaMes = (int) date('t', strtotime(sprintf('%04d-%02d-01', $anio, $mes)));
    $diaFinal = min($diaOriginal, $ultimoDiaMes);

    return sprintf('%04d-%02d-%02d', $anio, $mes, $diaFinal);
}

// --- 3. GUARDAR EN BASE DE DATOS CON TRANSACCIÓN ---
try {
    $pdo->beginTransaction();

    // Buscar si el cliente ya existe por cédula; si no, crearlo
    $stmt = $pdo->prepare('SELECT id FROM clientes WHERE cedula = ?');
    $stmt->execute([$cedula]);
    $cliente = $stmt->fetch();

    if ($cliente) {
        $cliente_id = (int)$cliente['id'];
    } else {
        $stmt = $pdo->prepare('INSERT INTO clientes (cedula, nombre) VALUES (?, ?)');
        $stmt->execute([$cedula, $nombre]);
        $cliente_id = (int)$pdo->lastInsertId();
    }

    // Insertar crédito
    $stmt = $pdo->prepare(
        'INSERT INTO creditos (cliente_id, valor_equipo, cuota_inicial, monto_financiado, numero_cuotas, total_pagar, fecha_inicio)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $cliente_id,
        $valor_equipo,
        $cuota_inicial,
        $monto_financiado,
        $numero_cuotas,
        $total_pagar,
        $fecha_inicio
    ]);
    $credito_id = (int)$pdo->lastInsertId();

    // Insertar cuotas
    $stmtCuota = $pdo->prepare(
        'INSERT INTO cuotas (credito_id, numero_cuota, fecha_vencimiento, valor_cuota)
         VALUES (?, ?, ?, ?)'
    );

    $plan = [];
    for ($i = 1; $i <= $numero_cuotas; $i++) {
        $valor_cuota = ($i === $numero_cuotas) ? ($cuota_base + $resto) : $cuota_base;
        $fecha_venc  = calcularVencimiento($dtInicio, $i);

        $stmtCuota->execute([$credito_id, $i, $fecha_venc, $valor_cuota]);
        $plan[] = [
            'numero_cuota'      => $i,
            'fecha_vencimiento' => $fecha_venc,
            'valor_cuota'       => $valor_cuota
        ];
    }

    $pdo->commit();

    http_response_code(201);
    echo json_encode([
        'ok' => true,
        'credito_id'       => $credito_id,
        'cliente_id'       => $cliente_id,
        'monto_financiado' => $monto_financiado,
        'total_pagar'      => $total_pagar,
        'cuotas'           => $plan
    ]);
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'No se pudo crear el crédito.',
        'detalle' => $e->getMessage()
    ]);
}