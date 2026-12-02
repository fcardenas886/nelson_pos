<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin('../login.php?next=movil');
$user = currentUser();
$esSupervisor = in_array($user['rol'], ['Administrador', 'Supervisor'], true);

try {
    $pdo = getDB();
    $stmtCfg = $pdo->query("SELECT Clave, Valor FROM configuraciones WHERE Clave IN ('MINIMARKET_LOGO_URL', 'MINIMARKET_NOMBRE', 'BALANZA_PREFIJO_INDIVIDUAL', 'BALANZA_TIPO_EAN', 'BALANZA_MODO')");
    $cfg = [];
    while ($r = $stmtCfg->fetch(PDO::FETCH_ASSOC)) {
        $cfg[$r['Clave']] = $r['Valor'];
    }
} catch (Exception $e) {
    $cfg = [];
}
$nombreEmpresa = $cfg['MINIMARKET_NOMBRE'] ?? 'Minimarket POS';
$logoUrl = $cfg['MINIMARKET_LOGO_URL'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title><?= htmlspecialchars($nombreEmpresa) ?> - Móvil</title>
  <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="css/movil.css?v=<?= APP_VERSION ?>">
  <link rel="manifest" href="manifest.json">
  <meta name="theme-color" content="#0f172a">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="POS Móvil">
  <link rel="apple-touch-icon" href="../assets/icons/icon-192.png">
  <link rel="icon" type="image/png" href="../assets/icons/icon-192.png">
</head>
<body>

<header class="m-header">
  <div class="m-brand">
    <?php if (!empty($logoUrl)): ?>
      <img src="../<?= htmlspecialchars(ltrim($logoUrl, '/')) ?>" alt="Logo">
    <?php else: ?>
      <div class="m-brand-icon"><i class="fa-solid fa-store"></i></div>
    <?php endif; ?>
    <div style="min-width: 0;">
      <div class="m-brand-title"><?= htmlspecialchars($nombreEmpresa) ?></div>
      <div class="m-brand-sub">📱 <?= htmlspecialchars($user['nombre']) ?> · <?= htmlspecialchars($user['rol']) ?></div>
    </div>
  </div>
  <div class="m-header-actions">
    <button type="button" id="btnHeaderInstall" class="m-pill-btn install">
      <i class="fa-solid fa-download"></i> Instalar App
    </button>
    <a href="selector.php?modo=pc" class="m-pill-btn" title="Cambiar a Versión PC">
      <i class="fa-solid fa-desktop"></i> PC
    </a>
  </div>
</header>

<div id="mToast" class="m-toast"></div>

<main class="m-main">

  <?php if ($esSupervisor): ?>
  <!-- PESTAÑA 1: DASHBOARD EN VIVO -->
  <section id="tabDashboard" class="m-tab-panel active">
    <div class="m-hero-kpi">
      <div class="m-hero-label">
        <span><i class="fa-solid fa-chart-line"></i> Ventas Totales Hoy</span>
        <button type="button" onclick="cargarDashboard()" class="m-pill-btn" style="padding: 0.2rem 0.55rem; font-size: 0.7rem;">
          <i class="fa-solid fa-rotate" id="dashRefreshIcon"></i> Actualizar
        </button>
      </div>
      <div style="display: flex; align-items: baseline; gap: 0.6rem; flex-wrap: wrap;">
        <div class="m-hero-amount" id="dashTotalHoy">$0</div>
        <span id="dashVarAyerPill" class="m-var-pill flat" style="display: none;">0% vs ayer</span>
      </div>
      <div class="m-hero-sub">
        <span id="dashCantHoy">0 ventas</span>
        <span>&bull;</span>
        <span id="dashTicketProm">Ticket prom. $0</span>
      </div>
      <div style="margin-top: 0.65rem; padding-top: 0.55rem; border-top: 1px dashed rgba(255,255,255,0.2); display: flex; justify-content: space-between; font-size: 0.76rem; color: #e2e8f0; gap: 0.5rem; flex-wrap: wrap;">
        <span>🖥️ Caja PC: <strong id="dashPosTotal">$0</strong></span>
        <span>📱 App Móvil: <strong id="dashMovilTotal" style="color: #38bdf8;">$0</strong></span>
      </div>
      <div style="margin-top: 0.4rem; display: flex; justify-content: space-between; font-size: 0.74rem; color: #cbd5e1; gap: 0.5rem; flex-wrap: wrap;">
        <span>📅 Esta semana: <strong id="dashSemanaTotal">$0</strong></span>
        <span>🗓️ Este mes: <strong id="dashMesTotal">$0</strong></span>
      </div>
    </div>

    <!-- Utilidad y Fiados -->
    <div class="m-kpi-grid" style="margin-bottom: 0.65rem;">
      <div class="m-kpi-mini" style="border-color: rgba(16, 185, 129, 0.35);">
        <div class="m-kpi-mini-label"><i class="fa-solid fa-sack-dollar" style="color: #34d399;"></i> Ganancia Hoy (Est.)</div>
        <div class="m-kpi-mini-val" id="dashUtilidadHoy" style="color: #34d399;">$0</div>
        <div id="dashMargenHoy" style="font-size: 0.68rem; color: var(--m-muted); margin-top: 0.15rem;">Margen 0%</div>
      </div>
      <div class="m-kpi-mini" style="border-color: rgba(245, 158, 11, 0.35);">
        <div class="m-kpi-mini-label"><i class="fa-solid fa-handshake" style="color: #fbbf24;"></i> Fiados por Cobrar</div>
        <div class="m-kpi-mini-val" id="dashDeudaFiados" style="color: #fbbf24;">$0</div>
        <div id="dashDeudoresCount" style="font-size: 0.68rem; color: var(--m-muted); margin-top: 0.15rem;">0 clientes</div>
      </div>
    </div>

    <div class="m-kpi-grid">
      <div class="m-kpi-mini">
        <div class="m-kpi-mini-label"><i class="fa-solid fa-money-bill-wave" style="color: #10b981;"></i> Efectivo</div>
        <div class="m-kpi-mini-val" id="dashEfectivo" style="color: #34d399;">$0</div>
      </div>
      <div class="m-kpi-mini">
        <div class="m-kpi-mini-label"><i class="fa-solid fa-credit-card" style="color: #38bdf8;"></i> Tarjeta POS</div>
        <div class="m-kpi-mini-val" id="dashTarjeta" style="color: #38bdf8;">$0</div>
      </div>
      <div class="m-kpi-mini">
        <div class="m-kpi-mini-label"><i class="fa-solid fa-building-columns" style="color: #a78bfa;"></i> Transferencia</div>
        <div class="m-kpi-mini-val" id="dashTransf" style="color: #c084fc;">$0</div>
      </div>
      <div class="m-kpi-mini">
        <div class="m-kpi-mini-label"><i class="fa-solid fa-triangle-exclamation" style="color: #f87171;"></i> Stock Bajo</div>
        <div class="m-kpi-mini-val" id="dashStockBajo" style="color: #f87171;">0</div>
      </div>
    </div>

    <!-- Gráfico rápido por hora -->
    <div class="m-card" id="dashHorasCard">
      <div class="m-card-title">
        <span><i class="fa-solid fa-clock"></i> Ventas por Hora (Hoy)</span>
        <span id="dashHoraPeakBadge" style="font-size: 0.7rem; color: #34d399; font-weight: 700;"></span>
      </div>
      <div id="dashHorasChart" class="m-hour-chart">
        <div style="color: var(--m-muted); font-size: 0.82rem; align-self: center;">Cargando...</div>
      </div>
    </div>

    <!-- Top 5 Productos -->
    <div class="m-card">
      <div class="m-card-title">
        <span><i class="fa-solid fa-trophy" style="color: #fbbf24;"></i> Top Productos Vendidos</span>
        <span id="dashTopPeriodo" style="font-size: 0.68rem; color: var(--m-info);">Hoy</span>
      </div>
      <div id="dashTopList" style="font-size: 0.84rem; color: var(--m-muted);">Cargando...</div>
    </div>

    <!-- Stock Crítico Urgente -->
    <div class="m-card" id="dashCriticosCard" style="display: none; border-color: rgba(239, 68, 68, 0.35);">
      <div class="m-card-title">
        <span style="color: #f87171;"><i class="fa-solid fa-box-open"></i> Reponer Urgente (Stock Crítico)</span>
      </div>
      <div id="dashCriticosList" style="font-size: 0.82rem;"></div>
    </div>

    <div class="m-card">
      <div class="m-card-title">
        <span><i class="fa-solid fa-cash-register"></i> Cajas / Turnos Abiertos</span>
      </div>
      <div id="dashTurnosList" style="font-size: 0.84rem; color: var(--m-muted);">Cargando...</div>
    </div>

    <div class="m-card">
      <div class="m-card-title">
        <span><i class="fa-solid fa-receipt"></i> Últimas Ventas de Hoy</span>
      </div>
      <div id="dashUltimasList" style="font-size: 0.84rem; color: var(--m-muted);">Cargando...</div>
    </div>
  </section>
  <?php endif; ?>

  <!-- PESTAÑA 2: VENTA RÁPIDA + CÁMARA -->
  <section id="tabVender" class="m-tab-panel <?= $esSupervisor ? '' : 'active' ?>">
    <div id="turnoStatusBanner" class="m-card" style="padding: 0.6rem 0.85rem; margin-bottom: 0.75rem; display: flex; align-items: center; justify-content: space-between; font-size: 0.78rem; background: rgba(56, 189, 248, 0.08); border-color: rgba(56, 189, 248, 0.3);">
      <span><i class="fa-solid fa-bolt" style="color: #38bdf8;"></i> Venta rápida directa (sin abrir turno nuevo)</span>
      <span class="m-badge m-badge-movil">📱 Móvil</span>
    </div>

    <!-- Visor Cámara Escáner -->
    <div class="m-scanner-box">
      <div class="m-scanner-toolbar">
        <span style="font-size: 0.8rem; font-weight: 700;"><i class="fa-solid fa-barcode" style="color: #818cf8;"></i> Escáner con Cámara</span>
        <div style="display: flex; gap: 0.4rem;">
          <button type="button" id="btnToggleTorchVenta" onclick="toggleLinterna('venta')" class="m-pill-btn" style="display: none; padding: 0.25rem 0.6rem;">
            <i class="fa-solid fa-lightbulb"></i> Luz
          </button>
          <button type="button" id="btnToggleCamVenta" onclick="toggleCamara('venta')" class="m-pill-btn" style="background: #6366f1; border-color: #6366f1;">
            <i class="fa-solid fa-camera"></i> Activar Cámara
          </button>
        </div>
      </div>
      <div id="scannerViewportVenta" class="m-scanner-viewport">
        <div class="m-scanner-placeholder">
          <i class="fa-solid fa-camera" style="font-size: 1.8rem; margin-bottom: 0.4rem; display: block; opacity: 0.6;"></i>
          Toca <strong>"Activar Cámara"</strong> para escanear códigos de barra o usa el buscador manual.
        </div>
      </div>
    </div>

    <!-- Buscador Manual -->
    <div class="m-search-row">
      <input type="search" id="mSearchInput" class="m-input" placeholder="Buscar por nombre, código o PLU..." autocomplete="off">
      <button type="button" onclick="buscarManualVenta()" class="m-btn m-btn-primary" style="flex-shrink: 0;">
        <i class="fa-solid fa-magnifying-glass"></i>
      </button>
    </div>

    <div id="mSearchResults" class="m-search-results" style="display: none;"></div>

    <!-- Carrito Actual -->
    <div class="m-card">
      <div class="m-card-title">
        <span><i class="fa-solid fa-basket-shopping"></i> Carrito (<span id="mCartCountTitle">0</span>)</span>
        <button type="button" onclick="vaciarCarritoMovil()" class="m-pill-btn" style="color: #f87171; border-color: rgba(239,68,68,0.35); padding: 0.18rem 0.55rem; font-size: 0.72rem;">
          <i class="fa-solid fa-trash"></i> Vaciar
        </button>
      </div>
      <div id="mCartList">
        <div style="text-align: center; padding: 1.5rem 0.5rem; color: var(--m-muted); font-size: 0.86rem;">
          Escanea o busca un producto para comenzar la venta.
        </div>
      </div>
    </div>
  </section>

  <!-- PESTAÑA 3: VERIFICADOR DE PRECIOS -->
  <section id="tabPrecios" class="m-tab-panel">
    <div class="m-scanner-box">
      <div class="m-scanner-toolbar">
        <span style="font-size: 0.8rem; font-weight: 700;"><i class="fa-solid fa-tag" style="color: #34d399;"></i> Consultar Precio con Cámara</span>
        <div style="display: flex; gap: 0.4rem;">
          <button type="button" id="btnToggleTorchPrecio" onclick="toggleLinterna('precio')" class="m-pill-btn" style="display: none; padding: 0.25rem 0.6rem;">
            <i class="fa-solid fa-lightbulb"></i> Luz
          </button>
          <button type="button" id="btnToggleCamPrecio" onclick="toggleCamara('precio')" class="m-pill-btn" style="background: #10b981; color: #06281e; border-color: #10b981;">
            <i class="fa-solid fa-camera"></i> Activar Cámara
          </button>
        </div>
      </div>
      <div id="scannerViewportPrecio" class="m-scanner-viewport">
        <div class="m-scanner-placeholder">
          <i class="fa-solid fa-barcode" style="font-size: 1.8rem; margin-bottom: 0.4rem; display: block; opacity: 0.6;"></i>
          Escanea un producto en góndola para ver su precio, oferta vigente y stock real.
        </div>
      </div>
    </div>

    <div class="m-search-row">
      <input type="search" id="mPrecioSearchInput" class="m-input" placeholder="Escribir código o nombre..." autocomplete="off">
      <button type="button" onclick="buscarManualPrecio()" class="m-btn m-btn-success" style="flex-shrink: 0;">
        <i class="fa-solid fa-magnifying-glass"></i>
      </button>
    </div>

    <div id="mPrecioResultCard" class="m-card" style="display: none;"></div>
  </section>

  <!-- PESTAÑA 4: MÁS OPCIONES E INSTALACIÓN -->
  <section id="tabMas" class="m-tab-panel">
    <div id="mInstallCard" class="m-card" style="background: linear-gradient(135deg, rgba(16, 185, 129, 0.16), rgba(56, 189, 248, 0.08)); border-color: rgba(16, 185, 129, 0.4);">
      <h3 style="margin: 0 0 0.4rem 0; font-size: 1rem; color: #34d399;"><i class="fa-solid fa-mobile-screen"></i> Instalar como App en el Celular</h3>
      <p style="font-size: 0.83rem; color: #cbd5e1; margin: 0 0 0.85rem 0; line-height: 1.4;">
        Agrega un acceso directo en tu pantalla de inicio para abrir el sistema en pantalla completa con un toque.
      </p>
      <button type="button" id="btnMasInstall" class="m-btn m-btn-success" style="width: 100%;">
        <i class="fa-solid fa-download"></i> Instalar App Ahora
      </button>
    </div>

    <div id="mIosInstallHint" class="m-card" style="display: none; border-color: rgba(56, 189, 248, 0.4); background: rgba(56, 189, 248, 0.08);">
      <h3 style="margin: 0 0 0.4rem 0; font-size: 0.95rem; color: #38bdf8;"><i class="fa-solid fa-arrow-up-from-bracket"></i> Instalar en iPhone (Safari)</h3>
      <p style="font-size: 0.82rem; color: #cbd5e1; margin: 0; line-height: 1.45;">
        Toca el botón <strong>Compartir</strong> en la barra inferior de Safari y luego selecciona <strong>"Agregar a inicio"</strong>.
      </p>
    </div>

    <?php if ($esSupervisor): ?>
    <!-- Estadísticas por Venta y Detalle -->
    <div class="m-card">
      <div class="m-card-title">
        <span><i class="fa-solid fa-file-invoice-dollar" style="color: #818cf8;"></i> Estadísticas por Venta</span>
        <button type="button" onclick="cargarVentasStatsMovil()" class="m-pill-btn" style="padding: 0.18rem 0.55rem; font-size: 0.7rem;">
          <i class="fa-solid fa-rotate" id="mVentasRefreshIcon"></i> Actualizar
        </button>
      </div>

      <div class="m-filter-row" id="mVentasPeriodos">
        <button type="button" class="m-chip active" onclick="selPeriodoVentas('hoy', this)">Hoy</button>
        <button type="button" class="m-chip" onclick="selPeriodoVentas('ayer', this)">Ayer</button>
        <button type="button" class="m-chip" onclick="selPeriodoVentas('semana', this)">7 días</button>
        <button type="button" class="m-chip" onclick="selPeriodoVentas('mes', this)">Este mes</button>
      </div>

      <div class="m-filter-row" id="mVentasOrigenes">
        <button type="button" class="m-chip active" onclick="selOrigenVentas('TODOS', this)">Todas</button>
        <button type="button" class="m-chip" onclick="selOrigenVentas('MOVIL', this)">📱 Móvil</button>
        <button type="button" class="m-chip" onclick="selOrigenVentas('POS', this)">🖥️ Caja PC</button>
      </div>

      <div class="m-search-row" style="margin-bottom: 0.65rem;">
        <input type="search" id="mVentasSearch" class="m-input" placeholder="Buscar N° venta, producto o cajero..." style="padding: 0.55rem 0.75rem; font-size: 0.85rem;" onkeydown="if(event.key==='Enter'){event.preventDefault();cargarVentasStatsMovil();}">
        <button type="button" onclick="cargarVentasStatsMovil()" class="m-btn m-btn-primary" style="padding: 0.55rem 0.85rem;">
          <i class="fa-solid fa-magnifying-glass"></i>
        </button>
      </div>

      <div class="m-kpi-grid" style="margin-bottom: 0.65rem;">
        <div class="m-kpi-mini" style="background: var(--m-card-sub);">
          <div class="m-kpi-mini-label">Total Período</div>
          <div class="m-kpi-mini-val" id="mVStatsTotal" style="color: #34d399;">$0</div>
          <div id="mVStatsCant" style="font-size: 0.68rem; color: var(--m-muted);">0 ventas</div>
        </div>
        <div class="m-kpi-mini" style="background: var(--m-card-sub);">
          <div class="m-kpi-mini-label">Ganancia / Ticket Prom.</div>
          <div class="m-kpi-mini-val" id="mVStatsUtil" style="color: #38bdf8;">$0</div>
          <div id="mVStatsProm" style="font-size: 0.68rem; color: var(--m-muted);">Prom. $0</div>
        </div>
      </div>

      <div style="font-size: 0.72rem; color: var(--m-muted); margin-bottom: 0.35rem;">Toca cualquier venta para ver su detalle completo:</div>
      <div id="mVentasDetalleList" style="font-size: 0.83rem; color: var(--m-muted);">Cargando ventas...</div>
    </div>
    <?php endif; ?>

    <div class="m-card" style="display: flex; flex-direction: column; gap: 0.65rem;">
      <div class="m-card-title" style="margin-bottom: 0.25rem;">Accesos del Sistema</div>
      <?php if ($esSupervisor): ?>
      <a href="../inventario_express.php" class="m-btn m-btn-warn" style="justify-content: flex-start;">
        <i class="fa-solid fa-bolt"></i> Inventario Exprés (Conteo Rápido)
      </a>
      <?php endif; ?>
      <a href="selector.php?modo=pc" class="m-btn m-btn-secondary" style="justify-content: flex-start;">
        <i class="fa-solid fa-desktop"></i> Cambiar a Versión PC Completa
      </a>
      <a href="../logout.php?next=movil" class="m-btn m-btn-danger" style="justify-content: flex-start;">
        <i class="fa-solid fa-right-from-bracket"></i> Cerrar Sesión
      </a>
    </div>

    <div style="text-align: center; font-size: 0.75rem; color: var(--m-muted); padding: 0.5rem;">
      SoluTI · Minimarket POS Móvil <?= APP_VERSION ?>
    </div>
  </section>

</main>

<!-- Barra Flotante Cobrar -->
<div id="mCheckoutBar" class="m-checkout-bar">
  <div class="m-checkout-inner">
    <div>
      <div style="font-size: 0.72rem; color: var(--m-muted);">Total a Cobrar</div>
      <div id="mCheckoutBarTotal" style="font-size: 1.28rem; font-weight: 900; color: #34d399;">$0</div>
    </div>
    <button type="button" onclick="abrirModalCobroMovil()" class="m-btn m-btn-success" style="padding: 0.75rem 1.4rem; font-size: 0.98rem;">
      <i class="fa-solid fa-check-double"></i> Cobrar
    </button>
  </div>
</div>

<!-- Barra Inferior -->
<nav class="m-bottom-nav">
  <?php if ($esSupervisor): ?>
  <button type="button" class="m-nav-btn active" data-tab="tabDashboard" onclick="cambiarTabMovil('tabDashboard', this)">
    <i class="fa-solid fa-chart-pie"></i>
    <span>Resumen</span>
  </button>
  <?php endif; ?>
  <button type="button" class="m-nav-btn <?= $esSupervisor ? '' : 'active' ?>" data-tab="tabVender" onclick="cambiarTabMovil('tabVender', this)">
    <i class="fa-solid fa-barcode"></i>
    <span>Vender</span>
    <span id="mNavCartBadge" class="m-nav-badge">0</span>
  </button>
  <button type="button" class="m-nav-btn" data-tab="tabPrecios" onclick="cambiarTabMovil('tabPrecios', this)">
    <i class="fa-solid fa-tag"></i>
    <span>Precios</span>
  </button>
  <button type="button" class="m-nav-btn" data-tab="tabMas" onclick="cambiarTabMovil('tabMas', this)">
    <i class="fa-solid fa-bars"></i>
    <span>Más</span>
  </button>
</nav>

<!-- Modal Cobro Rápido -->
<div id="mModalCobro" class="m-modal-overlay" onclick="if(event.target===this) cerrarModalCobroMovil()">
  <div class="m-modal-sheet">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
      <h3 style="margin: 0; font-size: 1.15rem; font-weight: 800;">Cobrar Venta Rápida</h3>
      <button type="button" onclick="cerrarModalCobroMovil()" style="background: none; border: none; color: var(--m-muted); font-size: 1.2rem; cursor: pointer;">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <div style="text-align: center; background: var(--m-card-sub); border: 1px solid var(--m-border); border-radius: 12px; padding: 0.85rem; margin-bottom: 1rem;">
      <div style="font-size: 0.78rem; color: var(--m-muted);">Total de la Venta</div>
      <div id="mModalTotalCobrar" style="font-size: 1.9rem; font-weight: 900; color: #34d399;">$0</div>
    </div>

    <div style="font-size: 0.78rem; font-weight: 700; color: var(--m-muted); margin-bottom: 0.45rem;">MEDIO DE PAGO</div>
    <div class="m-pay-grid">
      <button type="button" class="m-pay-pill active" onclick="selMetodoMovil('Efectivo', this)">💵 Efectivo</button>
      <button type="button" class="m-pay-pill" onclick="selMetodoMovil('Tarjeta Debito', this)">💳 Tarjeta</button>
      <button type="button" class="m-pay-pill" onclick="selMetodoMovil('Transferencia', this)">🏦 Transf.</button>
    </div>

    <div id="mEfectivoBox" style="margin-bottom: 1rem;">
      <label style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--m-muted); margin-bottom: 0.35rem;">MONTO RECIBIDO (OPCIONAL)</label>
      <input type="number" id="mMontoRecibido" class="m-input" placeholder="Monto exacto" oninput="calcVueltoMovil()">
      <div style="display: flex; justify-content: space-between; margin-top: 0.5rem; font-size: 0.92rem;">
        <span style="color: var(--m-muted);">Vuelto:</span>
        <strong id="mVueltoTexto" style="color: #fbbf24;">$0</strong>
      </div>
    </div>

    <button type="button" id="btnConfirmarCobroMovil" onclick="confirmarVentaMovil()" class="m-btn m-btn-success" style="width: 100%; padding: 0.9rem; font-size: 1rem;">
      <i class="fa-solid fa-circle-check"></i> Confirmar Venta
    </button>
  </div>
</div>

<!-- Modal Comprobante Post-Venta -->
<div id="mModalTicket" class="m-modal-overlay" onclick="if(event.target===this) cerrarModalTicketMovil()">
  <div class="m-modal-sheet">
    <div style="text-align: center; margin-bottom: 1rem;">
      <div style="width: 52px; height: 52px; border-radius: 50%; background: rgba(16, 185, 129, 0.2); color: #34d399; display: inline-flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 0.5rem;">
        <i class="fa-solid fa-check"></i>
      </div>
      <h3 style="margin: 0; font-size: 1.15rem; font-weight: 800;">¡Venta Registrada!</h3>
      <div id="mTicketSub" style="font-size: 0.8rem; color: var(--m-info); margin-top: 0.25rem;"></div>
    </div>

    <div id="mTicketDetalle" style="background: var(--m-card-sub); border: 1px solid var(--m-border); border-radius: 12px; padding: 0.85rem; margin-bottom: 1rem; font-size: 0.86rem;"></div>

    <div style="display: flex; gap: 0.65rem;">
      <button type="button" onclick="enviarTicketWhatsapp()" class="m-btn m-btn-success" style="flex: 1;">
        <i class="fa-brands fa-whatsapp"></i> WhatsApp
      </button>
      <button type="button" onclick="cerrarModalTicketMovil()" class="m-btn m-btn-primary" style="flex: 1;">
        Listo
      </button>
    </div>
  </div>
</div>

<!-- Modal Detalle de Venta Histórica -->
<div id="mModalDetalleVenta" class="m-modal-overlay" onclick="if(event.target===this) cerrarModalDetalleVentaMovil()">
  <div class="m-modal-sheet">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem;">
      <div>
        <h3 style="margin: 0; font-size: 1.12rem; font-weight: 800;" id="mDetVentaTitulo">Detalle Venta</h3>
        <div id="mDetVentaSub" style="font-size: 0.76rem; color: var(--m-muted); margin-top: 0.15rem;"></div>
      </div>
      <button type="button" onclick="cerrarModalDetalleVentaMovil()" style="background: none; border: none; color: var(--m-muted); font-size: 1.25rem; cursor: pointer;">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
    <div id="mDetVentaBody" style="font-size: 0.85rem;">Cargando...</div>
  </div>
</div>

<!-- Modal Guía de Instalación PWA -->
<div id="mModalInstalar" class="m-modal-overlay" onclick="if(event.target===this) cerrarModalInstalarMovil()">
  <div class="m-modal-sheet">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem;">
      <h3 style="margin: 0; font-size: 1.1rem; font-weight: 800; color: #34d399;"><i class="fa-solid fa-mobile-screen-button"></i> Instalar App en tu Celular</h3>
      <button type="button" onclick="cerrarModalInstalarMovil()" style="background: none; border: none; color: var(--m-muted); font-size: 1.25rem; cursor: pointer;">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
    <div id="mModalInstalarBody" style="font-size: 0.86rem; color: #cbd5e1; line-height: 1.5; margin-bottom: 1rem;"></div>
    <button type="button" onclick="cerrarModalInstalarMovil()" class="m-btn m-btn-primary" style="width: 100%;">Entendido</button>
  </div>
</div>

<script>
  window.CSRF_TOKEN = "<?= htmlspecialchars(csrfToken()) ?>";
  window.EMPRESA_NOMBRE = "<?= htmlspecialchars($nombreEmpresa) ?>";
  window.ES_SUPERVISOR = <?= $esSupervisor ? 'true' : 'false' ?>;
  window.BALANZA_PREFIJO = "<?= htmlspecialchars($cfg['BALANZA_PREFIJO_INDIVIDUAL'] ?? '20') ?>";
  window.BALANZA_TIPO_EAN = "<?= htmlspecialchars($cfg['BALANZA_TIPO_EAN'] ?? 'plu_peso') ?>";
  window.BALANZA_MODO = "<?= htmlspecialchars($cfg['BALANZA_MODO'] ?? 'etiqueta') ?>";
</script>
<script src="vendor/html5-qrcode.min.js?v=<?= APP_VERSION ?>"></script>
<script src="js/movil.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
