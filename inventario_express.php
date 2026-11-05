<?php
require_once __DIR__ . '/includes/header.php';
checkRole(['Administrador', 'Supervisor']);

$pdo = getDB();
$stmtCat = $pdo->query("SELECT CategoriaID, Nombre FROM categorias ORDER BY Nombre ASC");
$categorias = $stmtCat ? $stmtCat->fetchAll(PDO::FETCH_ASSOC) : [];

include __DIR__ . '/views/inventario_express.view.php';
require_once __DIR__ . '/includes/footer.php';
