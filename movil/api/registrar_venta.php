<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/precios_helper.php';
require_once __DIR__ . '/../helpers/movil_helper.php';

if (empty($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}
verifyCsrfApi();

$user = currentUser();
$input = json_decode(file_get_contents('php://input'), true);

if (empty($input['items']) || !is_array($input['items'])) {
    echo json_encode(['success' => false, 'error' => 'El carrito está vacío.']);
    exit;
}

$metodoPago = trim($input['metodo_pago'] ?? 'Efectivo');
if (!in_array($metodoPago, ['Efectivo', 'Tarjeta Debito', 'Tarjeta Credito', 'Transferencia'], true)) {
    $metodoPago = 'Efectivo';
}
$tipoDocumento = 'Ticket';
$montoPagadoInput = (int)($input['monto_pagado'] ?? 0);

try {
    $pdo = getDB();
    $hasOrigen = ensureOrigenVentaColumn($pdo);

    $cfgStmt = $pdo->query("SELECT Valor FROM configuraciones WHERE Clave = 'PERMITIR_STOCK_NEGATIVO' LIMIT 1");
    $permitirStockNegativo = ($cfgStmt->fetchColumn() ?? 'false') === 'true';

    // Resolver turno automáticamente (acoplar al turno abierto o crear Caja Móvil)
    $turnoInfo = resolverTurnoMovil($pdo, (int)$user['id']);
    $turnoID = $turnoInfo['TurnoID'];

    $pdo->beginTransaction();

    $subtotalBruto = 0;
    $itemsProcesados = [];
    $unidadesPorProducto = [];

    foreach ($input['items'] as $item) {
        $pid = (int)($item['producto_id'] ?? 0);
        $cant = (float)($item['cantidad'] ?? 0);
        $factor = isset($item['factor']) && (float)$item['factor'] > 0 ? (float)$item['factor'] : 1.0;
        $nombreItem = !empty($item['nombre_item']) ? trim($item['nombre_item']) : null;
        $unidadesFisicas = $cant * $factor;

        if ($pid <= 0 || $cant <= 0) {
            throw new Exception("Cantidad inválida para producto ID $pid.");
        }

        $stmtP = $pdo->prepare("SELECT ProductoID, Nombre, PrecioVenta, CostoCompra, Stock, ControlaStock, EsAfecto, EsPrecioVariable FROM productos WHERE ProductoID = :pid FOR UPDATE");
        $stmtP->execute([':pid' => $pid]);
        $prod = $stmtP->fetch(PDO::FETCH_ASSOC);

        if (!$prod) {
            throw new Exception("Producto ID $pid no encontrado.");
        }

        $controlaStock = (int)($prod['ControlaStock'] ?? 1);
        $unidadesPorProducto[$pid] = ($unidadesPorProducto[$pid] ?? 0) + $unidadesFisicas;
        if ($controlaStock === 1 && !$permitirStockNegativo && $prod['Stock'] < $unidadesPorProducto[$pid]) {
            throw new Exception("Stock insuficiente para '{$prod['Nombre']}'. Disponible: {$prod['Stock']}.");
        }

        $promo = obtenerPromoActiva($pdo, $pid);
        $precioUnitario = resolverPrecioUnitario($pdo, $prod, $factor, $item['precio_unitario'] ?? 0, $promo);

        $descItem = 0;
        if ($promo && $factor <= 1) {
            if ($promo['Tipo'] === 'DESCUENTO_UNIT') {
                $descUnit = (int)round($precioUnitario * ((float)$promo['DescuentoPorcentaje'] / 100));
                $descItem = (int)round($cant * $descUnit);
            } elseif ($promo['Tipo'] === 'MULTIBUY') {
                $cantMin = (int)$promo['CantidadMinima'];
                $precioOf = (int)$promo['PrecioOferta'];
                if ($cant >= $cantMin && $cantMin > 0) {
                    $packs = (int)floor($cant / $cantMin);
                    $resto = $cant % $cantMin;
                    $subtotalConPromo = ($packs * $precioOf) + ($resto * $precioUnitario);
                    $descItem = max(0, (int)round(($cant * $precioUnitario) - $subtotalConPromo));
                }
            }
        }

        $subtotalItem = max(0, (int)round(($cant * $precioUnitario) - $descItem));
        $subtotalBruto += $subtotalItem;

        $itemsProcesados[] = [
            'prod' => $prod,
            'cant' => $cant,
            'factor' => $factor,
            'nombre_item' => $nombreItem,
            'precio' => $precioUnitario,
            'costo' => (int)round(($prod['CostoCompra'] ?? 0) * $factor),
            'descuento' => $descItem,
            'subtotal' => $subtotalItem
        ];
    }

    $montoTotal = max(0, $subtotalBruto);
    $montoPagado = ($metodoPago === 'Efectivo' && $montoPagadoInput >= $montoTotal) ? $montoPagadoInput : $montoTotal;
    $vuelto = max(0, $montoPagado - $montoTotal);

    $montoNeto = (int)round($montoTotal / 1.19);
    $montoIva = $montoTotal - $montoNeto;

    if ($hasOrigen) {
        $stmtVenta = $pdo->prepare("
            INSERT INTO ventas (TurnoID, ClienteID, TipoDocumento, MontoNeto, MontoIva, DescuentoGlobal, MontoTotal, MontoPagado, Vuelto, PuntosGanados, Estado, OrigenVenta)
            VALUES (:turno, NULL, :tipo, :neto, :iva, 0, :total, :pagado, :vuelto, 0, 'Completada', 'MOVIL')
        ");
    } else {
        $stmtVenta = $pdo->prepare("
            INSERT INTO ventas (TurnoID, ClienteID, TipoDocumento, MontoNeto, MontoIva, DescuentoGlobal, MontoTotal, MontoPagado, Vuelto, PuntosGanados, Estado)
            VALUES (:turno, NULL, :tipo, :neto, :iva, 0, :total, :pagado, :vuelto, 0, 'Completada')
        ");
    }

    $stmtVenta->execute([
        ':turno' => $turnoID,
        ':tipo' => $tipoDocumento,
        ':neto' => $montoNeto,
        ':iva' => $montoIva,
        ':total' => $montoTotal,
        ':pagado' => $montoPagado,
        ':vuelto' => $vuelto
    ]);
    $ventaID = (int)$pdo->lastInsertId();

    $stmtDetalle = $pdo->prepare("
        INSERT INTO detalleventas (VentaID, ProductoID, NombreItem, Cantidad, FactorConversion, PrecioUnitario, CostoUnitario, Descuento, EsAfecto, Subtotal)
        VALUES (:vid, :pid, :nombre_item, :cant, :factor, :precio, :costo, :desc, :afecto, :subtotal)
    ");
    $stmtUpdStock = $pdo->prepare("UPDATE productos SET Stock = Stock - :cant_fisica WHERE ProductoID = :pid");
    $stmtKardex = $pdo->prepare("
        INSERT INTO kardex (ProductoID, TipoTransaccion, VentaID, CantidadSalida, StockSaldo, ValorUnitario)
        VALUES (:pid, 'VENTA', :vid, :cant_fisica, :saldo, :val)
    ");

    $stockCorriente = [];
    $resumenItems = [];
    foreach ($itemsProcesados as $item) {
        $p = $item['prod'];
        $pid = (int)$p['ProductoID'];
        $cant = $item['cant'];
        $factor = $item['factor'];
        $unidadesFisicas = $cant * $factor;

        $stmtDetalle->execute([
            ':vid' => $ventaID,
            ':pid' => $pid,
            ':nombre_item' => $item['nombre_item'],
            ':cant' => $cant,
            ':factor' => $factor,
            ':precio' => $item['precio'],
            ':costo' => $item['costo'],
            ':desc' => $item['descuento'],
            ':afecto' => $p['EsAfecto'],
            ':subtotal' => $item['subtotal']
        ]);

        if ((int)($p['ControlaStock'] ?? 1) === 1) {
            if (!isset($stockCorriente[$pid])) {
                $stockCorriente[$pid] = (float)$p['Stock'];
            }
            $nuevoSaldo = $stockCorriente[$pid] - $unidadesFisicas;
            $stockCorriente[$pid] = $nuevoSaldo;

            $stmtUpdStock->execute([':cant_fisica' => $unidadesFisicas, ':pid' => $pid]);
            $stmtKardex->execute([
                ':pid' => $pid,
                ':vid' => $ventaID,
                ':cant_fisica' => $unidadesFisicas,
                ':saldo' => $nuevoSaldo,
                ':val' => $item['precio']
            ]);
        }

        $resumenItems[] = [
            'nombre' => $item['nombre_item'] ?: $p['Nombre'],
            'cantidad' => $cant,
            'subtotal' => $item['subtotal']
        ];
    }

    $stmtPago = $pdo->prepare("INSERT INTO pagosventa (VentaID, MetodoPago, Monto) VALUES (:vid, :metodo, :monto)");
    $stmtPago->execute([':vid' => $ventaID, ':metodo' => $metodoPago, ':monto' => $montoTotal]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'venta_id' => $ventaID,
        'fecha' => date('d/m/Y H:i'),
        'turno_id' => $turnoID,
        'caja_nombre' => $turnoInfo['CajaNombre'],
        'acoplado' => $turnoInfo['acoplado'],
        'auto_creado' => $turnoInfo['auto_creado'],
        'origen' => 'MOVIL',
        'metodo_pago' => $metodoPago,
        'monto_total' => $montoTotal,
        'monto_pagado' => $montoPagado,
        'vuelto' => $vuelto,
        'items' => $resumenItems
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
