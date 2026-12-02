<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (empty($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autorizado']);
    exit;
}

$q = trim($_GET['q'] ?? '');
if ($q === '') {
    echo json_encode(['success' => true, 'productos' => []]);
    exit;
}

try {
    $pdo = getDB();

    $selectCols = "
        p.ProductoID, p.CodigoBarras, p.Nombre, p.PrecioVenta, p.CostoCompra,
        p.Stock, p.StockMinimo, p.UnidadMedida,
        COALESCE(p.ControlaStock, 1) AS ControlaStock,
        COALESCE(p.EsPesable, 0) AS EsPesable,
        COALESCE(p.EsPrecioVariable, 0) AS EsPrecioVariable,
        p.CodigoPLU,
        COALESCE(cat.Nombre, 'General') AS CategoriaNombre,
        pr.PromocionID, pr.Tipo AS PromoTipo, pr.CantidadMinima AS PromoCantMin,
        pr.DescuentoPorcentaje AS PromoDescPorc, pr.PrecioOferta AS PromoPrecioOf
    ";

    $joins = "
        LEFT JOIN categorias cat ON p.CategoriaID = cat.CategoriaID
        LEFT JOIN promociones pr ON pr.ProductoID = p.ProductoID
            AND pr.Activa = TRUE AND pr.FechaInicio <= NOW() AND pr.FechaFin >= NOW()
    ";

    // 1. Coincidencia exacta por código alternativo (pack / caja)
    $stmtAlt = $pdo->prepare("
        SELECT $selectCols,
               pc.CodigoBarras AS CodigoAltMatch,
               pc.Descripcion AS AltDescripcion,
               COALESCE(pc.Cantidad, 1.000) AS AltCantidad,
               pc.PrecioVenta AS AltPrecioVenta
        FROM productoscodigos pc
        INNER JOIN productos p ON pc.ProductoID = p.ProductoID
        $joins
        WHERE p.Activo = TRUE AND pc.CodigoBarras = :code
        LIMIT 1
    ");
    $stmtAlt->execute([':code' => $q]);
    $altMatch = $stmtAlt->fetch(PDO::FETCH_ASSOC);

    if ($altMatch) {
        echo json_encode(['success' => true, 'productos' => [$altMatch]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Coincidencia exacta por código de barra o PLU
    $stmtExact = $pdo->prepare("
        SELECT $selectCols,
               NULL AS CodigoAltMatch, NULL AS AltDescripcion, 1.000 AS AltCantidad, NULL AS AltPrecioVenta
        FROM productos p
        $joins
        WHERE p.Activo = TRUE AND (p.CodigoBarras = :code OR p.CodigoPLU = :code)
        LIMIT 1
    ");
    $stmtExact->execute([':code' => $q]);
    $exactMatch = $stmtExact->fetch(PDO::FETCH_ASSOC);

    if ($exactMatch) {
        echo json_encode(['success' => true, 'productos' => [$exactMatch]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Búsqueda por texto (nombre o código parcial)
    $stmtLike = $pdo->prepare("
        SELECT $selectCols,
               NULL AS CodigoAltMatch, NULL AS AltDescripcion, 1.000 AS AltCantidad, NULL AS AltPrecioVenta
        FROM productos p
        $joins
        WHERE p.Activo = TRUE AND (p.Nombre LIKE :likeq OR p.CodigoBarras LIKE :likeq OR p.CodigoPLU LIKE :likeq)
        ORDER BY p.Nombre ASC
        LIMIT 25
    ");
    $stmtLike->execute([':likeq' => '%' . $q . '%']);
    $productos = $stmtLike->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'productos' => $productos], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
