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
if (!$esSupervisor) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acceso reservado para Administrador o Supervisor.']);
    exit;
}

try {
    $pdo = getDB();
    $hasOrigen = ensureOrigenVentaColumn($pdo);
    $origenExpr = $hasOrigen ? "COALESCE(v.OrigenVenta, 'POS')" : "'POS'";

    // MODO 1: Detalle completo de una venta específica (?id=123)
    $ventaId = (int)($_GET['id'] ?? 0);
    if ($ventaId > 0) {
        $stmtV = $pdo->prepare("
            SELECT v.VentaID, v.FechaVenta, v.TipoDocumento, v.Folio,
                   v.MontoNeto, v.MontoIva, v.DescuentoGlobal, v.MontoTotal,
                   v.MontoPagado, v.Vuelto, v.Estado, $origenExpr AS OrigenVenta,
                   u.Nombre AS Cajero, c.Nombre AS CajaNombre,
                   cl.Nombre AS ClienteNombre
            FROM ventas v
            JOIN turnos t ON v.TurnoID = t.TurnoID
            JOIN cajas c ON t.CajaID = c.CajaID
            JOIN usuarios u ON t.UsuarioID = u.UsuarioID
            LEFT JOIN clientes cl ON v.ClienteID = cl.ClienteID
            WHERE v.VentaID = :id
            LIMIT 1
        ");
        $stmtV->execute([':id' => $ventaId]);
        $venta = $stmtV->fetch(PDO::FETCH_ASSOC);

        if (!$venta) {
            echo json_encode(['success' => false, 'error' => 'Venta no encontrada.']);
            exit;
        }

        $stmtDet = $pdo->prepare("
            SELECT dv.ProductoID,
                   COALESCE(NULLIF(dv.NombreItem, ''), p.Nombre) AS Nombre,
                   dv.Cantidad, dv.FactorConversion, dv.PrecioUnitario,
                   COALESCE(NULLIF(dv.CostoUnitario, 0), p.CostoCompra, 0) AS CostoUnitario,
                   dv.Descuento, dv.Subtotal
            FROM detalleventas dv
            JOIN productos p ON dv.ProductoID = p.ProductoID
            WHERE dv.VentaID = :id
            ORDER BY dv.DetalleVentaID ASC
        ");
        $stmtDet->execute([':id' => $ventaId]);
        $items = $stmtDet->fetchAll(PDO::FETCH_ASSOC);

        $costoTotalVenta = 0;
        foreach ($items as &$it) {
            $costoLinea = (float)$it['Cantidad'] * (float)$it['CostoUnitario'];
            $costoTotalVenta += $costoLinea;
            $it['UtilidadLinea'] = (int)round(((float)$it['Subtotal']) - $costoLinea);
        }
        unset($it);

        $stmtPagos = $pdo->prepare("SELECT MetodoPago, Monto FROM pagosventa WHERE VentaID = :id ORDER BY PagoVentaID ASC");
        $stmtPagos->execute([':id' => $ventaId]);
        $pagos = $stmtPagos->fetchAll(PDO::FETCH_ASSOC);
        if (empty($pagos)) {
            $pagos = [['MetodoPago' => 'Efectivo', 'Monto' => (int)$venta['MontoTotal']]];
        }

        $venta['CostoTotal'] = (int)round($costoTotalVenta);
        $venta['UtilidadEstimada'] = (int)round(((int)$venta['MontoTotal']) - $costoTotalVenta);
        $venta['FechaFmt'] = date('d/m/Y H:i', strtotime($venta['FechaVenta']));

        echo json_encode([
            'success' => true,
            'venta' => $venta,
            'items' => $items,
            'pagos' => $pagos
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // MODO 2: Listado + estadísticas rápidas por período
    $periodo = trim($_GET['periodo'] ?? 'hoy');
    $origenFiltro = trim($_GET['origen'] ?? 'TODOS');
    $q = trim($_GET['q'] ?? '');

    $where = ["1=1"];
    $params = [];

    switch ($periodo) {
        case 'ayer':
            $where[] = "DATE(v.FechaVenta) = DATE_SUB(CURRENT_DATE(), INTERVAL 1 DAY)";
            break;
        case 'semana':
            $where[] = "v.FechaVenta >= DATE_SUB(CURRENT_DATE(), INTERVAL 6 DAY)";
            break;
        case 'mes':
            $where[] = "YEAR(v.FechaVenta) = YEAR(CURRENT_DATE()) AND MONTH(v.FechaVenta) = MONTH(CURRENT_DATE())";
            break;
        case 'hoy':
        default:
            $where[] = "DATE(v.FechaVenta) = CURRENT_DATE()";
            break;
    }

    if ($origenFiltro === 'MOVIL' && $hasOrigen) {
        $where[] = "v.OrigenVenta = 'MOVIL'";
    } elseif ($origenFiltro === 'POS' && $hasOrigen) {
        $where[] = "COALESCE(v.OrigenVenta, 'POS') = 'POS'";
    }

    if ($q !== '') {
        $cleanQ = ltrim($q, '#');
        $where[] = "(v.VentaID = :qid OR u.Nombre LIKE :qtxt OR EXISTS (SELECT 1 FROM detalleventas dv2 JOIN productos p2 ON dv2.ProductoID = p2.ProductoID WHERE dv2.VentaID = v.VentaID AND p2.Nombre LIKE :qtxt))";
        $params[':qid'] = is_numeric($cleanQ) ? (int)$cleanQ : 0;
        $params[':qtxt'] = '%' . $q . '%';
    }

    $whereSql = implode(' AND ', $where);

    // Totales estadísticos del rango (solo Completadas)
    $stmtStats = $pdo->prepare("
        SELECT
            COUNT(CASE WHEN v.Estado = 'Completada' THEN 1 END) AS total_cant,
            COALESCE(SUM(CASE WHEN v.Estado = 'Completada' THEN v.MontoTotal ELSE 0 END), 0) AS total_monto,
            COUNT(CASE WHEN v.Estado = 'Completada' AND $origenExpr = 'MOVIL' THEN 1 END) AS movil_cant,
            COALESCE(SUM(CASE WHEN v.Estado = 'Completada' AND $origenExpr = 'MOVIL' THEN v.MontoTotal ELSE 0 END), 0) AS movil_monto,
            COUNT(CASE WHEN v.Estado = 'Anulada' THEN 1 END) AS anuladas_cant
        FROM ventas v
        JOIN turnos t ON v.TurnoID = t.TurnoID
        JOIN usuarios u ON t.UsuarioID = u.UsuarioID
        WHERE $whereSql
    ");
    $stmtStats->execute($params);
    $st = $stmtStats->fetch(PDO::FETCH_ASSOC);

    $stmtUtilStats = $pdo->prepare("
        SELECT COALESCE(SUM(dv.Subtotal - (dv.Cantidad * COALESCE(NULLIF(dv.CostoUnitario, 0), p.CostoCompra, 0))), 0) AS UtilidadTotal
        FROM detalleventas dv
        JOIN ventas v ON dv.VentaID = v.VentaID
        JOIN turnos t ON v.TurnoID = t.TurnoID
        JOIN usuarios u ON t.UsuarioID = u.UsuarioID
        JOIN productos p ON dv.ProductoID = p.ProductoID
        WHERE $whereSql AND v.Estado = 'Completada'
    ");
    $stmtUtilStats->execute($params);
    $utilTotal = (int)round((float)$stmtUtilStats->fetchColumn());

    $stmtList = $pdo->prepare("
        SELECT v.VentaID,
               DATE_FORMAT(v.FechaVenta, '%d/%m %H:%i') AS FechaFmt,
               v.MontoTotal, v.Estado, v.TipoDocumento,
               $origenExpr AS OrigenVenta,
               u.Nombre AS Cajero,
               (SELECT COUNT(*) FROM detalleventas dv WHERE dv.VentaID = v.VentaID) AS CantItems,
               COALESCE((SELECT GROUP_CONCAT(DISTINCT pv.MetodoPago SEPARATOR ' + ') FROM pagosventa pv WHERE pv.VentaID = v.VentaID), 'Efectivo') AS Metodos,
               COALESCE((SELECT SUM(dv.Subtotal - (dv.Cantidad * COALESCE(NULLIF(dv.CostoUnitario, 0), p.CostoCompra, 0)))
                         FROM detalleventas dv JOIN productos p ON dv.ProductoID = p.ProductoID
                         WHERE dv.VentaID = v.VentaID), 0) AS UtilidadEst
        FROM ventas v
        JOIN turnos t ON v.TurnoID = t.TurnoID
        JOIN usuarios u ON t.UsuarioID = u.UsuarioID
        WHERE $whereSql
        ORDER BY v.VentaID DESC
        LIMIT 50
    ");
    $stmtList->execute($params);
    $ventas = $stmtList->fetchAll(PDO::FETCH_ASSOC);

    $cantOk = (int)$st['total_cant'];
    $montoOk = (int)$st['total_monto'];

    echo json_encode([
        'success' => true,
        'stats' => [
            'total_cant' => $cantOk,
            'total_monto' => $montoOk,
            'ticket_promedio' => $cantOk > 0 ? (int)round($montoOk / $cantOk) : 0,
            'utilidad_total' => $utilTotal,
            'movil_cant' => (int)$st['movil_cant'],
            'movil_monto' => (int)$st['movil_monto'],
            'anuladas_cant' => (int)$st['anuladas_cant']
        ],
        'ventas' => $ventas
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
