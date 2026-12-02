<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin('../login.php');
$user = currentUser();

// Si el usuario eligió explícitamente PC Normal
if (($_GET['modo'] ?? '') === 'pc') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('nelson_prefer_pc', '1', [
        'expires' => time() + 86400 * 7,
        'path' => rememberCookiePath(),
        'secure' => $secure,
        'httponly' => false,
        'samesite' => 'Lax'
    ]);
    header('Location: ../index.php');
    exit;
}

if (($_GET['modo'] ?? '') === 'movil') {
    setcookie('nelson_prefer_pc', '', [
        'expires' => time() - 3600,
        'path' => rememberCookiePath()
    ]);
    header('Location: index.php');
    exit;
}

try {
    $pdo = getDB();
    $stmtCfg = $pdo->query("SELECT Clave, Valor FROM configuraciones WHERE Clave IN ('TEMA_MODO', 'TEMA_COLOR_ACENTO', 'MINIMARKET_LOGO_URL', 'MINIMARKET_NOMBRE')");
    $cfg = [];
    while ($r = $stmtCfg->fetch(PDO::FETCH_ASSOC)) {
        $cfg[$r['Clave']] = $r['Valor'];
    }
    $temaModo = $cfg['TEMA_MODO'] ?? 'dark';
    $temaAcento = $cfg['TEMA_COLOR_ACENTO'] ?? 'indigo';
    $logoUrl = $cfg['MINIMARKET_LOGO_URL'] ?? '';
    $nombreEmpresa = $cfg['MINIMARKET_NOMBRE'] ?? 'Minimarket POS';
} catch (Exception $e) {
    $temaModo = 'dark';
    $temaAcento = 'indigo';
    $logoUrl = '';
    $nombreEmpresa = 'Minimarket POS';
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= htmlspecialchars($temaModo) ?>" data-accent="<?= htmlspecialchars($temaAcento) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title><?= htmlspecialchars($nombreEmpresa) ?> - Elegir Modo</title>
  <link rel="stylesheet" href="../assets/css/style.css?v=<?= APP_VERSION ?>">
  <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
  <link rel="manifest" href="manifest.json">
  <meta name="theme-color" content="#0f172a">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <link rel="apple-touch-icon" href="../assets/icons/icon-192.png">
  <style>
    .selector-wrap {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.25rem;
      background: radial-gradient(circle at top, rgba(99, 102, 241, 0.16), transparent 60%), var(--bg-dark, #0f172a);
    }
    .selector-card {
      width: 100%;
      max-width: 440px;
      background: var(--card-bg, #1e293b);
      border: 1px solid var(--border-dark, #334155);
      border-radius: 18px;
      padding: 1.75rem 1.4rem;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
    }
    .mode-option {
      display: flex;
      align-items: center;
      gap: 1rem;
      padding: 1.15rem;
      border-radius: 14px;
      border: 1.5px solid var(--border-dark, #334155);
      background: rgba(255, 255, 255, 0.03);
      text-decoration: none;
      color: var(--text-main, #f8fafc);
      transition: transform 0.15s ease, border-color 0.2s ease, background 0.2s ease;
    }
    .mode-option:active {
      transform: scale(0.98);
    }
    .mode-option.primary-mode {
      border-color: #6366f1;
      background: linear-gradient(135deg, rgba(99, 102, 241, 0.18), rgba(56, 189, 248, 0.08));
    }
    .mode-icon {
      width: 52px;
      height: 52px;
      border-radius: 14px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.45rem;
      flex-shrink: 0;
    }
    .install-banner {
      margin-top: 1rem;
      padding: 0.9rem 1rem;
      border-radius: 12px;
      background: rgba(16, 185, 129, 0.12);
      border: 1px solid rgba(16, 185, 129, 0.35);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
    }
  </style>
</head>
<body>
  <div class="selector-wrap">
    <div class="selector-card">
      <div style="text-align: center; margin-bottom: 1.5rem;">
        <?php if (!empty($logoUrl)): ?>
          <img src="../<?= htmlspecialchars(ltrim($logoUrl, '/')) ?>" alt="Logo" style="height: 48px; margin-bottom: 0.6rem; border-radius: 10px;">
        <?php else: ?>
          <div style="width: 52px; height: 52px; border-radius: 14px; background: rgba(99, 102, 241, 0.18); color: #818cf8; display: inline-flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 0.6rem;">
            <i class="fa-solid fa-mobile-screen-button"></i>
          </div>
        <?php endif; ?>
        <h1 style="font-size: 1.25rem; font-weight: 800; margin: 0 0 0.3rem 0;">Hola, <?= htmlspecialchars($user['nombre']) ?></h1>
        <p style="font-size: 0.88rem; color: var(--text-muted); margin: 0;">Detectamos que estás desde un celular. ¿Cómo deseas ingresar?</p>
      </div>

      <div style="display: flex; flex-direction: column; gap: 0.9rem;">
        <a href="selector.php?modo=movil" class="mode-option primary-mode">
          <div class="mode-icon" style="background: rgba(99, 102, 241, 0.25); color: #a5b4fc;">
            <i class="fa-solid fa-mobile-screen"></i>
          </div>
          <div style="flex: 1;">
            <div style="display: flex; align-items: center; gap: 0.45rem; font-weight: 800; font-size: 1.02rem;">
              <span>Versión Móvil</span>
              <span style="font-size: 0.65rem; background: #6366f1; color: #fff; padding: 0.12rem 0.45rem; border-radius: 999px;">Recomendado</span>
            </div>
            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.2rem; line-height: 1.35;">
              Dashboard en vivo, escáner con cámara y venta rápida sin abrir turno.
            </div>
          </div>
          <i class="fa-solid fa-chevron-right" style="color: #818cf8;"></i>
        </a>

        <a href="selector.php?modo=pc" class="mode-option">
          <div class="mode-icon" style="background: rgba(148, 163, 184, 0.15); color: #cbd5e1;">
            <i class="fa-solid fa-desktop"></i>
          </div>
          <div style="flex: 1;">
            <div style="font-weight: 700; font-size: 1rem;">Versión Normal (PC)</div>
            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.2rem; line-height: 1.35;">
              Sistema completo de escritorio (reportes, compras, mantenedores).
            </div>
          </div>
          <i class="fa-solid fa-chevron-right" style="color: var(--text-muted);"></i>
        </a>
      </div>

      <!-- Botón Instalar App PWA -->
      <div id="selectorInstallBox" class="install-banner">
        <div style="font-size: 0.82rem; color: #d1fae5; line-height: 1.3;">
          <strong>📲 Instalar como App</strong><br>
          <span style="opacity: 0.85;">Ábrela directo desde tu pantalla de inicio.</span>
        </div>
        <button type="button" id="btnSelectorInstall" class="btn btn-success" style="padding: 0.5rem 0.9rem; font-size: 0.82rem; font-weight: 700; white-space: nowrap;">
          Instalar
        </button>
      </div>

      <div id="selectorIosHint" style="display: none; margin-top: 1rem; padding: 0.8rem 0.95rem; border-radius: 12px; background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.3); font-size: 0.8rem; color: #bae6fd; line-height: 1.4;">
        <i class="fa-solid fa-arrow-up-from-bracket"></i> <strong>¿Usas iPhone?</strong> Toca el botón <strong>Compartir</strong> abajo en Safari y elige <strong>"Agregar a inicio"</strong> para instalarla como app.
      </div>

      <div style="margin-top: 1.25rem; text-align: center;">
        <a href="../logout.php" style="font-size: 0.82rem; color: var(--text-muted); text-decoration: none;">
          <i class="fa-solid fa-right-from-bracket"></i> Cerrar sesión
        </a>
      </div>
    </div>
  </div>

  <script>
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('sw.js').catch(() => {});
    }

    let deferredPrompt = null;
    const installBox = document.getElementById('selectorInstallBox');
    const btnInstall = document.getElementById('btnSelectorInstall');
    const iosHint = document.getElementById('selectorIosHint');

    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;

    if (isStandalone && installBox) {
      installBox.style.display = 'none';
    }

    if (isIos && !isStandalone && iosHint) {
      iosHint.style.display = 'block';
    }

    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      deferredPrompt = e;
      if (installBox) installBox.style.display = 'flex';
    });

    if (btnInstall) {
      btnInstall.addEventListener('click', async () => {
        if (deferredPrompt) {
          deferredPrompt.prompt();
          await deferredPrompt.userChoice;
          deferredPrompt = null;
          if (installBox) installBox.style.display = 'none';
          return;
        }
        if (isIos) {
          alert('En iPhone (Safari): toca el botón Compartir abajo y elige "Agregar a inicio".');
        } else {
          alert('En Android (Chrome): toca los 3 puntos (⋮) arriba a la derecha y elige "Agregar a la pantalla principal" o "Instalar aplicación".');
        }
      });
    }
  </script>
</body>
</html>
