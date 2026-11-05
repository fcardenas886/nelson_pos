<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (empty($_SESSION['usuario'])) {
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$user = currentUser();
if (!in_array($user['rol'], ['Administrador', 'Supervisor'], true)) {
    echo json_encode(['success' => false, 'error' => 'Acceso denegado. Se requiere perfil Administrador o Supervisor.']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'buscar';

try {
    $pdo = getDB();

    // ---------------------------------------------------------
    // 1. BUSCAR PRODUCTO POR CÓDIGO (EAN, ALTERNATIVO, PLU O NOMBRE)
    // ---------------------------------------------------------
    if ($action === 'buscar') {
        $q = trim($_GET['q'] ?? '');
        if ($q === '') {
            echo json_encode(['success' => true, 'productos' => []]);
            exit;
        }

        // Búsqueda priorizada: Código de barras exacto primero, luego código alternativo, luego PLU, luego LIKE en Nombre
        $stmt = $pdo->prepare("
            SELECT p.ProductoID, p.CodigoBarras, p.Nombre, p.PrecioVenta, p.CostoCompra, 
                   p.Stock, p.StockMinimo, p.UnidadMedida, COALESCE(p.ControlaStock, 1) AS ControlaStock,
                   p.EsPesable, p.CodigoPLU, p.CategoriaID,
                   COALESCE(cat.Nombre, 'Sin categoría') AS CategoriaNombre,
                   pc.CodigoBarras AS CodigoAltMatch,
                   pc.Descripcion AS AltDescripcion,
                   COALESCE(pc.Cantidad, 1.000) AS AltCantidad
            FROM productos p
            LEFT JOIN categorias cat ON p.CategoriaID = cat.CategoriaID
            LEFT JOIN productoscodigos pc ON pc.ProductoID = p.ProductoID AND pc.CodigoBarras = :q_alt
            WHERE p.Activo = TRUE AND (
                p.CodigoBarras = :q1
                OR p.CodigoPLU = :plu
                OR pc.CodigoBarras IS NOT NULL
                OR p.Nombre LIKE :like_q
            )
            ORDER BY 
                (p.CodigoBarras = :q2) DESC,
                (pc.CodigoBarras IS NOT NULL) DESC,
                (p.CodigoPLU = :plu2) DESC,
                p.Nombre ASC
            LIMIT 25
        ");

        $stmt->execute([
            ':q_alt' => $q,
            ':q1' => $q,
            ':plu' => $q,
            ':like_q' => "%$q%",
            ':q2' => $q,
            ':plu2' => $q
        ]);

        $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'productos' => $productos
        ]);
        exit;
    }

    // ---------------------------------------------------------
    // 2. AJUSTAR INMEDIATO (CONCURRENCIA SEGURA CON FOR UPDATE)
    // ---------------------------------------------------------
    if ($action === 'ajustar_inmediato') {
        verifyCsrfApi();

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $productoID = (int)($input['producto_id'] ?? 0);
        $cantidadFisica = isset($input['cantidad_fisica']) ? (float)$input['cantidad_fisica'] : null;
        $motivo = trim($input['motivo'] ?? 'Ajuste Inmediato');

        if ($productoID <= 0) {
            echo json_encode(['success' => false, 'error' => 'Identificador de producto inválido.']);
            exit;
        }

        if ($cantidadFisica === null || $cantidadFisica < 0) {
            echo json_encode(['success' => false, 'error' => 'Debes ingresar una cantidad física válida (mayor o igual a 0).']);
            exit;
        }

        if ($motivo === '') {
            $motivo = 'Ajuste Inmediato';
        }

        $pdo->beginTransaction();

        // Bloqueo de fila para evitar condiciones de carrera si justo hay una venta en caja
        $stmtLock = $pdo->prepare("
            SELECT ProductoID, Nombre, CodigoBarras, Stock, CostoCompra, PrecioVenta, 
                   COALESCE(ControlaStock, 1) AS ControlaStock, UnidadMedida
            FROM productos 
            WHERE ProductoID = :pid AND Activo = TRUE 
            FOR UPDATE
        ");
        $stmtLock->execute([':pid' => $productoID]);
        $prod = $stmtLock->fetch(PDO::FETCH_ASSOC);

        if (!$prod) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'El producto no existe o está inactivo.']);
            exit;
        }

        if ((int)$prod['ControlaStock'] === 0) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'error' => "El producto '{$prod['Nombre']}' está configurado como 'Sin Control de Stock'. No requiere ajustes de inventario."
            ]);
            exit;
        }

        $stockAnterior = (float)$prod['Stock'];
        $costoUnitario = (int)($prod['CostoCompra'] ?? 0);
        $precioVenta = (int)($prod['PrecioVenta'] ?? 0);
        
        // Redondear a 3 decimales para pesables o enteros para unidades
        $diferencia = round($cantidadFisica - $stockAnterior, 3);
        $ajusteID = null;

        if ($diferencia != 0.0) {
            $tipoMovimiento = ($diferencia > 0) ? 'ENTRADA' : 'SALIDA';
            $cantidadMov = abs($diferencia);

            // 1. Cabecera de Ajuste
            $stmtAjuste = $pdo->prepare("
                INSERT INTO ajustesstock (UsuarioID, Motivo, DocReferencia) 
                VALUES (:uid, :motivo, :doc)
            ");
            $docRef = 'INV-EXP-' . date('Ymd-His');
            $stmtAjuste->execute([
                ':uid' => $user['id'],
                ':motivo' => $motivo . " (Stock anterior: {$stockAnterior} -> Físico: {$cantidadFisica})",
                ':doc' => $docRef
            ]);
            $ajusteID = (int)$pdo->lastInsertId();

            // 2. Detalle de Ajuste
            $stmtDetalle = $pdo->prepare("
                INSERT INTO detalleajustesstock (AjusteStockID, ProductoID, Cantidad, CostoUnitario, TipoMovimiento)
                VALUES (:aid, :pid, :cant, :costo, :tipo)
            ");
            $stmtDetalle->execute([
                ':aid' => $ajusteID,
                ':pid' => $productoID,
                ':cant' => $cantidadMov,
                ':costo' => $costoUnitario,
                ':tipo' => $tipoMovimiento
            ]);

            // 3. Actualizar Stock en Productos
            $stmtUpd = $pdo->prepare("UPDATE productos SET Stock = :stockNuevo WHERE ProductoID = :pid");
            $stmtUpd->execute([
                ':stockNuevo' => $cantidadFisica,
                ':pid' => $productoID
            ]);

            // 4. Registrar en Kardex
            $tipoTransaccionKardex = ($tipoMovimiento === 'ENTRADA') ? 'AJUSTE_ENTRADA' : 'AJUSTE_SALIDA';
            $stmtKardex = $pdo->prepare("
                INSERT INTO kardex (ProductoID, TipoTransaccion, AjusteStockID, CantidadEntrada, CantidadSalida, StockSaldo, ValorUnitario)
                VALUES (:pid, :tipoTrans, :aid, :cantEnt, :cantSal, :saldo, :valor)
            ");
            $stmtKardex->execute([
                ':pid' => $productoID,
                ':tipoTrans' => $tipoTransaccionKardex,
                ':aid' => $ajusteID,
                ':cantEnt' => ($tipoMovimiento === 'ENTRADA') ? $cantidadMov : 0,
                ':cantSal' => ($tipoMovimiento === 'SALIDA') ? $cantidadMov : 0,
                ':saldo' => $cantidadFisica,
                ':valor' => $precioVenta
            ]);
        }

        $pdo->commit();

        echo json_encode([
            'success' => true,
            'ajuste_id' => $ajusteID,
            'producto_id' => $productoID,
            'nombre' => $prod['Nombre'],
            'codigo' => $prod['CodigoBarras'],
            'stock_anterior' => $stockAnterior,
            'stock_nuevo' => $cantidadFisica,
            'diferencia' => $diferencia,
            'costo_unitario' => $costoUnitario,
            'impacto_valorizado' => round($diferencia * $costoUnitario),
            'motivo' => $motivo,
            'fecha_hora' => date('d/m/Y H:i:s'),
            'usuario' => $user['nombre'] ?? 'Usuario'
        ]);
        exit;
    }

    // ---------------------------------------------------------
    // 3. HISTORIAL DE AJUSTES EXPRÉS RECIENTES (DE LA JORNADA)
    // ---------------------------------------------------------
    if ($action === 'historial_reciente') {
        $stmtH = $pdo->prepare("
            SELECT a.AjusteStockID, a.FechaAjuste, a.Motivo, a.DocReferencia,
                   u.Nombre AS Usuario,
                   d.ProductoID, p.Nombre AS ProductoNombre, p.CodigoBarras,
                   d.Cantidad, d.TipoMovimiento, d.CostoUnitario,
                   k.StockSaldo
            FROM ajustesstock a
            JOIN detalleajustesstock d ON a.AjusteStockID = d.AjusteStockID
            JOIN productos p ON d.ProductoID = p.ProductoID
            JOIN usuarios u ON a.UsuarioID = u.UsuarioID
            LEFT JOIN kardex k ON k.AjusteStockID = a.AjusteStockID AND k.ProductoID = d.ProductoID
            WHERE a.DocReferencia LIKE 'INV-EXP-%'
               OR a.Motivo LIKE 'Inventario Exprés%'
            ORDER BY a.AjusteStockID DESC
            LIMIT 50
        ");
        $stmtH->execute();
        $historial = $stmtH->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'historial' => $historial
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Acción no reconocida.']);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
