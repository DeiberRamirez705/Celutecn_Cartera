USE celutecn_cartera;

-- ============================================================
-- B2(a): Saldo pendiente total por estado del crédito
-- ============================================================
SELECT
    estado,
    COUNT(*) AS cantidad_creditos,
    SUM(saldo_pendiente) AS saldo_pendiente_total
FROM (
    SELECT
        cr.id,
        SUM(cu.valor_cuota - COALESCE(ap.total_abonado, 0)) AS saldo_pendiente,
        CASE
            WHEN SUM(cu.valor_cuota - COALESCE(ap.total_abonado, 0)) = 0 THEN 'terminado'
            WHEN MAX(
                CASE
                    WHEN (cu.valor_cuota - COALESCE(ap.total_abonado, 0)) > 0
                         AND DATEDIFF(CURDATE(), cu.fecha_vencimiento) > 3
                    THEN 1 ELSE 0
                END
            ) = 1 THEN 'en mora'
            ELSE 'al día'
        END AS estado
    FROM creditos cr
    INNER JOIN cuotas cu ON cu.credito_id = cr.id
    LEFT JOIN (
        SELECT cuota_id, SUM(monto_aplicado) AS total_abonado
        FROM aplicaciones_pago
        GROUP BY cuota_id
    ) ap ON ap.cuota_id = cu.id
    GROUP BY cr.id
) AS resumen_creditos
GROUP BY estado
ORDER BY estado;


-- ============================================================
-- B2(b): Clientes con cuotas vencidas hace más de 30 días,
--        con los días de atraso y el valor vencido
-- ============================================================
SELECT
    cl.cedula,
    cl.nombre,
    cr.id AS credito_id,
    MAX(DATEDIFF(CURDATE(), cu.fecha_vencimiento)) AS dias_atraso_max,
    SUM(cu.valor_cuota - COALESCE(ap.total_abonado, 0)) AS valor_vencido
FROM clientes cl
INNER JOIN creditos cr ON cr.cliente_id = cl.id
INNER JOIN cuotas cu ON cu.credito_id = cr.id
LEFT JOIN (
    SELECT cuota_id, SUM(monto_aplicado) AS total_abonado
    FROM aplicaciones_pago
    GROUP BY cuota_id
) ap ON ap.cuota_id = cu.id
WHERE (cu.valor_cuota - COALESCE(ap.total_abonado, 0)) > 0
  AND DATEDIFF(CURDATE(), cu.fecha_vencimiento) > 30
GROUP BY cl.id, cl.cedula, cl.nombre, cr.id
ORDER BY dias_atraso_max DESC;


-- ============================================================
-- B2(c): Recaudo por mes
-- ============================================================
SELECT
    DATE_FORMAT(fecha_pago, '%Y-%m') AS mes,
    COUNT(*) AS cantidad_pagos,
    SUM(monto) AS total_recaudado
FROM pagos
GROUP BY DATE_FORMAT(fecha_pago, '%Y-%m')
ORDER BY mes ASC;