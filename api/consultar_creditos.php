<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa GET.']);
    exit;
}

$cedula = trim($_GET['cedula'] ?? '');

if (!preg_match('/^\d{6,10}$/', $cedula)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'La cédula debe tener entre 6 y 10 dígitos numéricos.']);
    exit;
}

try {
    // 1. Buscar cliente
    $stmt = $pdo->prepare('SELECT id, cedula, nombre FROM clientes WHERE cedula = ?');
    $stmt->execute([$cedula]);
    $cliente = $stmt->fetch();

    if (!$cliente) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'No se encontró ningún cliente con esa cédula.']);
        exit;
    }

    // 2. Buscar todos los créditos del cliente
    $stmt = $pdo->prepare(
        'SELECT id, valor_equipo, cuota_inicial, monto_financiado, numero_cuotas, total_pagar, fecha_inicio
         FROM creditos
         WHERE cliente_id = ?
         ORDER BY id DESC'
    );
    $stmt->execute([$cliente['id']]);
    $creditosRaw = $stmt->fetchAll();

    // Fecha de hoy para evaluar mora (más de 3 días de vencimiento)
    $hoy = new DateTime('today');
    $creditos = [];

    foreach ($creditosRaw as $c) {
        $credito_id = (int)$c['id'];

        // 3. Consultar cuotas con lo abonado a cada una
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
        $cuotasRaw = $stmtCuotas->fetchAll();

        $saldo_credito = 0;
        $tiene_mora    = false;
        $cuotas        = [];

        foreach ($cuotasRaw as $cu) {
            $valor_cuota   = (int)$cu['valor_cuota'];
            $total_abonado = (int)$cu['total_abonado'];
            $pendiente     = $valor_cuota - $total_abonado;

            $saldo_credito += $pendiente;

            if ($pendiente > 0) {
                $venc = new DateTime($cu['fecha_vencimiento']);
                // Si hoy es mayor que la fecha de vencimiento + 3 días -> en mora
                $limiteMora = (clone $venc)->modify('+3 days');
                if ($hoy > $limiteMora) {
                    $tiene_mora = true;
                }
            }

            $cuotas[] = [
                'id'                => (int)$cu['id'],
                'numero_cuota'      => (int)$cu['numero_cuota'],
                'fecha_vencimiento' => $cu['fecha_vencimiento'],
                'valor_cuota'       => $valor_cuota,
                'total_abonado'     => $total_abonado,
                'saldo_cuota'       => $pendiente
            ];
        }

        // Calcular estado dinámicamente
        if ($saldo_credito === 0) {
            $estado = 'terminado';
        } elseif ($tiene_mora) {
            $estado = 'en mora';
        } else {
            $estado = 'al día';
        }

        // 4. Consultar pagos registrados del crédito
        $stmtPagos = $pdo->prepare(
            'SELECT id, monto, fecha_pago, referencia, created_at
             FROM pagos
             WHERE credito_id = ?
             ORDER BY fecha_pago ASC, id ASC'
        );
        $stmtPagos->execute([$credito_id]);
        $pagos = $stmtPagos->fetchAll();

        $creditos[] = [
            'id'               => $credito_id,
            'valor_equipo'     => (int)$c['valor_equipo'],
            'cuota_inicial'    => (int)$c['cuota_inicial'],
            'monto_financiado' => (int)$c['monto_financiado'],
            'numero_cuotas'    => (int)$c['numero_cuotas'],
            'total_pagar'      => (int)$c['total_pagar'],
            'saldo_pendiente'  => $saldo_credito,
            'estado'           => $estado,
            'fecha_inicio'     => $c['fecha_inicio'],
            'cuotas'           => $cuotas,
            'pagos'            => $pagos
        ];
    }

    echo json_encode([
        'ok'       => true,
        'cliente'  => $cliente,
        'creditos' => $creditos
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'error'   => 'No se pudieron consultar los créditos.',
        'detalle' => $e->getMessage()
    ]);
}
