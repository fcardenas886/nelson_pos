<?php
/**
 * Helpers compartidos para el módulo Móvil (SoluTI Móvil).
 * Mantiene compatibilidad segura con el esquema de base de datos existente.
 */

if (!function_exists('ensureOrigenVentaColumn')) {
    function ensureOrigenVentaColumn(PDO $pdo): bool {
        static $checked = null;
        if ($checked !== null) {
            return $checked;
        }
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM ventas LIKE 'OrigenVenta'");
            $exists = (bool)$stmt->fetch();
            if (!$exists) {
                $pdo->exec("ALTER TABLE ventas ADD COLUMN OrigenVenta VARCHAR(20) NOT NULL DEFAULT 'POS' AFTER Estado");
            }
            $checked = true;
        } catch (Exception $e) {
            $checked = false;
        }
        return $checked;
    }
}

if (!function_exists('resolverTurnoMovil')) {
    /**
     * Resuelve el TurnoID para una venta móvil sin obligar a abrir un turno nuevo:
     * 1. Si el usuario actual ya tiene un turno abierto, usa ese.
     * 2. Si hay otro turno abierto en el local (ej. Caja Principal), acopla la venta ahí.
     * 3. Si no hay ningún turno abierto en el sistema, crea/usa una 'Caja Móvil' automática.
     */
    function resolverTurnoMovil(PDO $pdo, int $userId): array {
        // 1. Turno abierto del mismo usuario
        $stmtPropio = $pdo->prepare("
            SELECT t.TurnoID, c.Nombre AS CajaNombre
            FROM turnos t
            JOIN cajas c ON t.CajaID = c.CajaID
            WHERE t.UsuarioID = :uid AND t.Estado = 'Abierto'
            ORDER BY t.TurnoID DESC LIMIT 1
        ");
        $stmtPropio->execute([':uid' => $userId]);
        $propio = $stmtPropio->fetch(PDO::FETCH_ASSOC);
        if ($propio) {
            return [
                'TurnoID' => (int)$propio['TurnoID'],
                'CajaNombre' => $propio['CajaNombre'],
                'acoplado' => false,
                'auto_creado' => false
            ];
        }

        // 2. Cualquier turno abierto en el local (ej. Caja del mesón)
        $stmtLocal = $pdo->query("
            SELECT t.TurnoID, c.Nombre AS CajaNombre
            FROM turnos t
            JOIN cajas c ON t.CajaID = c.CajaID
            WHERE t.Estado = 'Abierto'
            ORDER BY t.TurnoID DESC LIMIT 1
        ");
        $activoLocal = $stmtLocal->fetch(PDO::FETCH_ASSOC);
        if ($activoLocal) {
            return [
                'TurnoID' => (int)$activoLocal['TurnoID'],
                'CajaNombre' => $activoLocal['CajaNombre'],
                'acoplado' => true,
                'auto_creado' => false
            ];
        }

        // 3. No hay ningún turno abierto: buscar o crear 'Caja Móvil' y abrir turno automático
        $stmtCaja = $pdo->prepare("SELECT CajaID, Nombre FROM cajas WHERE Nombre = 'Caja Móvil' LIMIT 1");
        $stmtCaja->execute();
        $cajaMovil = $stmtCaja->fetch(PDO::FETCH_ASSOC);
        if (!$cajaMovil) {
            $pdo->exec("INSERT INTO cajas (Nombre, Activa) VALUES ('Caja Móvil', 1)");
            $cajaId = (int)$pdo->lastInsertId();
            $cajaNombre = 'Caja Móvil';
        } else {
            $cajaId = (int)$cajaMovil['CajaID'];
            $cajaNombre = $cajaMovil['Nombre'];
        }

        $stmtNuevo = $pdo->prepare("
            INSERT INTO turnos (CajaID, UsuarioID, MontoApertura, Estado, Observaciones)
            VALUES (:cid, :uid, 0, 'Abierto', 'Turno automático creado desde App Móvil')
        ");
        $stmtNuevo->execute([':cid' => $cajaId, ':uid' => $userId]);

        return [
            'TurnoID' => (int)$pdo->lastInsertId(),
            'CajaNombre' => $cajaNombre,
            'acoplado' => false,
            'auto_creado' => true
        ];
    }
}
