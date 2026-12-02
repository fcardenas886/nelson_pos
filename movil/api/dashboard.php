<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../helpers/movil_helper.php';

if (empty($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$user = currentUser();
$esSupervisor = in_array($user['rol'], ['Administrador', 'Supervisor'], true);

try {
    $pdo = getDB();
    $hasOrigen = ensureOrigenVentaColumn($pdo);
    $origenExpr = $hasOrigen ? "COALESCE(v.OrigenVenta, 'POS')" : "'POS'";

    // Turnos abiertos actualmente en el local
    $sqlTurnos = "
        SELECT t.TurnoID, c.Nombre AS CajaNombre, u.Nombre AS Cajero, t.FechaApertura,
               COALESCE(SUM(CASE WHEN v.Estado = 'Completada' THEN v.MontoTotal ELSE 0 END), 0) AS TotalTurno,
               COALESCE(SUM(CASE WHEN v.Estado = 'Completada' AND $origenExpr = 'MOVIL' THEN v.MontoTotal ELSE 0 END), 0) AS TotalMovil,
               COUNT(CASE WHEN v.Estado = 'Completada' THEN 1 END) AS CantVentas,
               COUNT(CASE WHEN v.Estado = 'Completada' AND $origenExpr = 'MOVIL' THEN 1 END) AS CantMovil
        FROM turnos t
        JOIN cajas c ON t.CajaID = c.CajaID
        JOIN usuarios u ON t.UsuarioID = u.UsuarioID
        LEFT JOIN ventas v ON v.TurnoID = t.TurnoID
        WHERE t.Estado = 'Abierto'
        GROUP BY t.TurnoID, c.Nombre, u.Nombre, t.FechaApertura
        ORDER BY t.TurnoID DESC
    ";
    $turnosAbiertos = $pdo->query($sqlTurnos)->fetchAll(PDO::FETCH_ASSOC);

    if (!$esSupervisor) {
        echo json_encode([
            'success' => true,
            'es_supervisor' => false,
            'turnos_abiertos' => array_map(fn($t) => [
                'TurnoID' => (int)$t['TurnoID'],
                'CajaNombre' => $t['CajaNombre'],
                'Cajero' => $t['Cajero'],
                'FechaApertura' => $t['FechaApertura']
            ], $turnosAbiertos)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 1. Resumen de ventas de hoy
    $stmtHoy = $pdo->query("
        SELECT
            COUNT(*) AS cant_ventas,
            COALESCE(SUM(v.MontoTotal), 0) AS total_monto,
            COUNT(CASE WHEN $origenExpr = 'MOVIL' THEN 1 END) AS movil_cant,
            COALESCE(SUM(CASE WHEN $origenExpr = 'MOVIL' THEN v.MontoTotal ELSE 0 END), 0) AS movil_monto
        FROM ventas v
        WHERE DATE(v.FechaVenta) = CURRENT_DATE() AND v.Estado = 'Completada'
    ");
    $hoy = $stmtHoy->fetch(PDO::FETCH_ASSOC);
    $cantVentas = (int)$hoy['cant_ventas'];
    $totalMonto = (int)$hoy['total_monto'];
    $movilCant = (int)$hoy['movil_cant'];
    $movilMonto = (int)$hoy['movil_monto'];

    // 2. Desglose por medio de pago hoy
    $stmtPagos = $pdo->query("
        SELECT pv.MetodoPago, COALESCE(SUM(pv.Monto), 0) AS Total
        FROM ventas v
        JOIN pagosventa pv ON v.VentaID = pv.VentaID
        WHERE DATE(v.FechaVenta) = CURRENT_DATE() AND v.Estado = 'Completada'
        GROUP BY pv.MetodoPago
    ");
    $metodos = ['Efectivo' => 0, 'Tarjeta' => 0, 'Transferencia' => 0, 'Fiado' => 0, 'Otros' => 0];
    while ($p = $stmtPagos->fetch(PDO::FETCH_ASSOC)) {
        $m = $p['MetodoPago'];
        $val = (int)$p['Total'];
        if ($m === 'Efectivo') $metodos['Efectivo'] += $val;
        elseif (stripos($m, 'Tarjeta') !== false || $m === 'Transbank') $metodos['Tarjeta'] += $val;
        elseif ($m === 'Transferencia') $metodos['Transferencia'] += $val;
        elseif (in_array($m, ['Credito Interno', 'Credito', 'Fiado'], true)) $metodos['Fiado'] += $val;
        else $metodos['Otros'] += $val;
    }

    // 3. Productos bajo stock mínimo
    $bajoStock = (int)$pdo->query("
        SELECT COUNT(*) FROM productos
        WHERE Activo = TRUE AND COALESCE(ControlaStock, 1) = 1 AND Stock <= StockMinimo
    ")->fetchColumn();

    // 4. Últimas 12 ventas del día
    $stmtUltimas = $pdo->query("
        SELECT v.VentaID, DATE_FORMAT(v.FechaVenta, '%H:%i') AS Hora, v.MontoTotal, v.Estado,
               $origenExpr AS OrigenVenta, u.Nombre AS Cajero,
               COALESCE((SELECT GROUP_CONCAT(DISTINCT pv.MetodoPago SEPARATOR ' + ') FROM pagosventa pv WHERE pv.VentaID = v.VentaID), 'Efectivo') AS Metodos
        FROM ventas v
        JOIN turnos t ON v.TurnoID = t.TurnoID
        JOIN usuarios u ON t.UsuarioID = u.UsuarioID
        WHERE DATE(v.FechaVenta) = CURRENT_DATE()
        ORDER BY v.VentaID DESC
        LIMIT 12
    ");
    $ultimas = $stmtUltimas->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'es_supervisor' => true,
        'resumen' => [
            'total_monto' => $totalMonto,
            'cant_ventas' => $cantVentas,
            'ticket_promedio' => $cantVentas > 0 ? (int)round($totalMonto / $cantVentas) : 0,
            'movil_monto' => $movilMonto,
            'movil_cant' => $movilCant,
            'pos_monto' => max(0, $totalMonto - $movilMonto),
            'pos_cant' => max(0, $cantVentas - $movilCant),
            'bajo_stock' => $bajoStock
        ],
        'metodos_pago' => $metodos,
        'turnos_abiertos' => $turnosAbiertos,
        'ultimas_ventas' => $ultimas
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
