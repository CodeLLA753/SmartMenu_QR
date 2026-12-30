<?php

function validarPeriodoConsumo($periodo): string
{
    if (
        !is_string($periodo) ||
        !in_array($periodo, ['hoy', 'semana', 'mes', 'historico'], true)
    ) {
        return 'hoy';
    }

    return $periodo;
}

function consultarConsumoPeriodo(
    PDO $pdo,
    int $idRestaurante,
    string $periodo
): float {
    $periodo = validarPeriodoConsumo($periodo);

    $rangos = [
        'hoy' => 'c.fecha_apertura >= CURDATE()',
        'semana' => 'c.fecha_apertura >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)',
        'mes' => "c.fecha_apertura >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
        'historico' => '1 = 1'
    ];

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(c.total), 0)
        FROM cuentas c
        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa
        INNER JOIN restaurantes r
            ON m.id_restaurante = r.id_restaurante
        WHERE m.id_restaurante = ?
          AND {$rangos[$periodo]}
          AND (
              r.fecha_ultimo_corte IS NULL
              OR c.fecha_apertura > r.fecha_ultimo_corte
          )
    ");

    $stmt->execute([$idRestaurante]);

    return (float) $stmt->fetchColumn();
}
