/* ==========================================================================
 * 📱 SoluTI Móvil - Controlador Principal (Dashboard + Cámara + POS Rápido)
 * ========================================================================== */

let mCart = [];
let mMetodoPago = 'Efectivo';
let mUltimoTicket = null;
let mTabActual = window.ES_SUPERVISOR ? 'tabDashboard' : 'tabVender';

// Estado de escáner de cámara
let mScannerInstance = null;
let mScannerModo = null; // 'venta' | 'precio' | null
let mScannerTorchOn = false;
let mUltimoCodigoScan = '';
let mUltimoCodigoTs = 0;

// Utilidades
function mFmt(n) {
  return '$' + new Intl.NumberFormat('es-CL').format(Math.round(Number(n) || 0));
}

function mEsc(str) {
  return String(str || '').replace(/[&<>"']/g, m => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  }[m]));
}

let mToastTimer = null;
function mToast(msg, tipo = 'info') {
  const el = document.getElementById('mToast');
  if (!el) return;
  const colores = {
    success: '#10b981',
    warn: '#f59e0b',
    error: '#ef4444',
    info: '#6366f1'
  };
  el.style.borderColor = colores[tipo] || colores.info;
  el.textContent = msg;
  el.style.display = 'block';
  clearTimeout(mToastTimer);
  mToastTimer = setTimeout(() => { el.style.display = 'none'; }, 2800);
}

function mBeep() {
  try {
    if (navigator.vibrate) navigator.vibrate(70);
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.setValueAtTime(1450, ctx.currentTime);
    gain.gain.setValueAtTime(0.12, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.09);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.09);
  } catch (e) {}
}

// ==========================================================================
// PWA Instalación y Service Worker
// ==========================================================================
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
}

let mDeferredPrompt = null;
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  mDeferredPrompt = e;
  const bHead = document.getElementById('btnHeaderInstall');
  const cardMas = document.getElementById('mInstallCard');
  if (bHead) bHead.style.display = 'inline-flex';
  if (cardMas) cardMas.style.display = 'block';
});

async function ejecutarInstalacionPWA() {
  if (mDeferredPrompt) {
    mDeferredPrompt.prompt();
    const choice = await mDeferredPrompt.userChoice;
    if (choice && choice.outcome === 'accepted') {
      mToast('✅ App instalada en tu pantalla de inicio', 'success');
      const bHead = document.getElementById('btnHeaderInstall');
      const cardMas = document.getElementById('mInstallCard');
      if (bHead) bHead.style.display = 'none';
      if (cardMas) cardMas.style.display = 'none';
    }
    mDeferredPrompt = null;
    return;
  }

  // Fallback guía paso a paso (iPhone Safari, o pruebas locales sin HTTPS)
  abrirModalInstalarMovil();
}

function abrirModalInstalarMovil() {
  const modal = document.getElementById('mModalInstalar');
  const body = document.getElementById('mModalInstalarBody');
  if (!modal || !body) return;

  const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
  const isEdge = /EdgA|Edg\//i.test(navigator.userAgent);
  const sinHttps = !window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1';

  let html = '';
  if (isIos) {
    html = `
      <div style="background:var(--m-card-sub); border:1px solid var(--m-border); border-radius:12px; padding:0.9rem;">
        <strong>En iPhone / iPad (Safari):</strong>
        <ol style="margin:0.5rem 0 0 1.2rem; padding:0;">
          <li>Toca el ícono <strong>Compartir</strong> (<i class="fa-solid fa-arrow-up-from-bracket"></i>) abajo en Safari.</li>
          <li>Desliza y selecciona <strong>"Agregar a inicio"</strong>.</li>
          <li>Toca <strong>Agregar</strong> arriba a la derecha.</li>
        </ol>
      </div>
    `;
  } else if (isEdge) {
    html = `
      <div style="background:var(--m-card-sub); border:1px solid var(--m-border); border-radius:12px; padding:0.9rem;">
        <strong>En Microsoft Edge (Android):</strong>
        <ol style="margin:0.5rem 0 0 1.2rem; padding:0;">
          <li>Toca el menú de las <strong>3 líneas (≡)</strong> abajo a la derecha en Edge.</li>
          <li>Elige <strong>"Agregar al teléfono"</strong> o <strong>"Instalar aplicación"</strong>.</li>
          <li>Confirma tocando <strong>Agregar / Instalar</strong>.</li>
        </ol>
      </div>
    `;
  } else {
    html = `
      <div style="background:var(--m-card-sub); border:1px solid var(--m-border); border-radius:12px; padding:0.9rem;">
        <strong>En Android (Google Chrome):</strong>
        <ol style="margin:0.5rem 0 0 1.2rem; padding:0;">
          <li>Toca el menú de los <strong>3 puntos (⋮)</strong> arriba a la derecha del navegador.</li>
          <li>Elige <strong>"Agregar a la pantalla principal"</strong> o <strong>"Instalar aplicación"</strong>.</li>
          <li>Confirma tocando <strong>Agregar / Instalar</strong>.</li>
        </ol>
      </div>
    `;
    if (sinHttps) {
      html += `
        <div style="margin-top:0.75rem; padding:0.7rem 0.85rem; border-radius:10px; background:rgba(245,158,11,0.14); border:1px solid rgba(245,158,11,0.35); color:#fde68a; font-size:0.8rem;">
          <i class="fa-solid fa-circle-info"></i> Estás probando por red local sin candado HTTPS (por eso Chrome pide usar el menú ⋮). Cuando esté en la VPS (<code>https://</code>), este botón abrirá la instalación directa en 1 toque.
        </div>
      `;
    }
  }

  body.innerHTML = html;
  modal.style.display = 'flex';
}

function cerrarModalInstalarMovil() {
  const modal = document.getElementById('mModalInstalar');
  if (modal) modal.style.display = 'none';
}

document.addEventListener('DOMContentLoaded', () => {
  const bHead = document.getElementById('btnHeaderInstall');
  const bMas = document.getElementById('btnMasInstall');
  if (bHead) bHead.addEventListener('click', ejecutarInstalacionPWA);
  if (bMas) bMas.addEventListener('click', ejecutarInstalacionPWA);

  const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
  const iosCard = document.getElementById('mIosInstallHint');
  if (isStandalone) {
    if (bHead) bHead.style.display = 'none';
    const cardMas = document.getElementById('mInstallCard');
    if (cardMas) cardMas.style.display = 'none';
  } else if (isIos && iosCard) {
    iosCard.style.display = 'block';
  }

  // Buscador en tiempo real en Venta y Precios
  const inpVenta = document.getElementById('mSearchInput');
  if (inpVenta) {
    let tmr = null;
    inpVenta.addEventListener('input', () => {
      clearTimeout(tmr);
      const q = inpVenta.value.trim();
      if (!q) {
        document.getElementById('mSearchResults').style.display = 'none';
        return;
      }
      tmr = setTimeout(() => buscarManualVenta(), 240);
    });
    inpVenta.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        buscarCodigoExactoOLista(inpVenta.value.trim(), 'venta');
      }
    });
  }

  const inpPrecio = document.getElementById('mPrecioSearchInput');
  if (inpPrecio) {
    inpPrecio.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        buscarManualPrecio();
      }
    });
  }

  if (window.ES_SUPERVISOR) {
    cargarDashboard();
    setInterval(() => {
      if (mTabActual === 'tabDashboard') cargarDashboard(true);
    }, 30000);
  }

  renderCarritoMovil();
});

// ==========================================================================
// Navegación entre pestañas
// ==========================================================================
async function cambiarTabMovil(tabId, btnEl) {
  if (mTabActual === tabId) return;
  await detenerCamara();

  mTabActual = tabId;
  document.querySelectorAll('.m-tab-panel').forEach(p => p.classList.remove('active'));
  const target = document.getElementById(tabId);
  if (target) target.classList.add('active');

  document.querySelectorAll('.m-nav-btn').forEach(b => b.classList.remove('active'));
  if (btnEl) btnEl.classList.add('active');

  actualizarVisibilidadCheckoutBar();
  if (tabId === 'tabDashboard' && window.ES_SUPERVISOR) {
    cargarDashboard(true);
  } else if (tabId === 'tabMas' && window.ES_SUPERVISOR) {
    cargarVentasStatsMovil();
  }
}

// ==========================================================================
// Dashboard en Vivo
// ==========================================================================
async function cargarDashboard(silencioso = false) {
  const icon = document.getElementById('dashRefreshIcon');
  if (icon && !silencioso) icon.classList.add('fa-spin');

  try {
    const res = await fetch('api/dashboard.php?_t=' + Date.now());
    const data = await res.json();
    if (!data.success || !data.es_supervisor) return;

    const r = data.resumen;
    document.getElementById('dashTotalHoy').textContent = mFmt(r.total_monto);
    document.getElementById('dashCantHoy').textContent = `${r.cant_ventas} venta(s)`;
    document.getElementById('dashTicketProm').textContent = `Ticket prom. ${mFmt(r.ticket_promedio)}`;
    document.getElementById('dashPosTotal').textContent = `${mFmt(r.pos_monto)} (${r.pos_cant})`;
    document.getElementById('dashMovilTotal').textContent = `${mFmt(r.movil_monto)} (${r.movil_cant})`;
    document.getElementById('dashSemanaTotal').textContent = mFmt(r.total_semana);
    document.getElementById('dashMesTotal').textContent = mFmt(r.total_mes);

    const varPill = document.getElementById('dashVarAyerPill');
    if (varPill) {
      if (r.var_ayer_pct === null || r.var_ayer_pct === undefined) {
        varPill.style.display = 'none';
      } else {
        varPill.style.display = 'inline-flex';
        const pct = Number(r.var_ayer_pct);
        if (pct > 0) {
          varPill.className = 'm-var-pill up';
          varPill.textContent = `▲ +${pct}% vs ayer`;
        } else if (pct < 0) {
          varPill.className = 'm-var-pill down';
          varPill.textContent = `▼ ${pct}% vs ayer`;
        } else {
          varPill.className = 'm-var-pill flat';
          varPill.textContent = `= Igual que ayer`;
        }
      }
    }

    document.getElementById('dashUtilidadHoy').textContent = mFmt(r.utilidad_hoy);
    document.getElementById('dashMargenHoy').textContent = `Margen est. ${r.margen_hoy_pct}%`;
    document.getElementById('dashDeudaFiados').textContent = mFmt(r.deuda_fiados);
    document.getElementById('dashDeudoresCount').textContent = `${r.clientes_deudores} cliente(s)`;

    document.getElementById('dashEfectivo').textContent = mFmt(data.metodos_pago.Efectivo);
    document.getElementById('dashTarjeta').textContent = mFmt(data.metodos_pago.Tarjeta);
    document.getElementById('dashTransf').textContent = mFmt(data.metodos_pago.Transferencia);
    document.getElementById('dashStockBajo').textContent = r.bajo_stock;

    // Gráfico de barras por hora (CSS)
    const horasEl = document.getElementById('dashHorasChart');
    const peakBadge = document.getElementById('dashHoraPeakBadge');
    const horasData = data.ventas_por_hora || [];
    if (horasData.length === 0) {
      if (peakBadge) peakBadge.textContent = '';
      horasEl.innerHTML = `<div style="color: #94a3b8; font-size: 0.82rem; align-self: center;">Sin ventas registradas por hora hoy.</div>`;
    } else {
      const maxH = Math.max(...horasData.map(h => Number(h.Total) || 0), 1);
      const peakItem = horasData.reduce((a, b) => (Number(b.Total) > Number(a.Total) ? b : a), horasData[0]);
      if (peakBadge) {
        peakBadge.textContent = `Peak: ${String(peakItem.Hora).padStart(2, '0')}:00 (${mFmt(peakItem.Total)})`;
      }
      horasEl.innerHTML = horasData.map(h => {
        const val = Number(h.Total) || 0;
        const pct = Math.max(8, Math.round((val / maxH) * 66));
        const isPeak = Number(h.Hora) === Number(peakItem.Hora);
        return `
          <div class="m-hour-col" title="${String(h.Hora).padStart(2, '0')}:00 · ${mFmt(val)} (${h.Cant} vtas)" onclick="mToast('${String(h.Hora).padStart(2, '0')}:00 hrs → ${mFmt(val)} (${h.Cant} ventas)', 'info')">
            <div class="m-hour-bar ${isPeak ? 'peak' : ''}" style="height: ${pct}px;"></div>
            <div class="m-hour-lbl">${String(h.Hora).padStart(2, '0')}h</div>
          </div>
        `;
      }).join('');
    }

    // Top 5 productos vendidos
    const topEl = document.getElementById('dashTopList');
    const topPerEl = document.getElementById('dashTopPeriodo');
    if (topPerEl) {
      topPerEl.textContent = data.top_periodo === '7dias' ? 'Últimos 7 días' : 'Hoy';
    }
    const topData = data.top_productos || [];
    if (topData.length === 0) {
      topEl.innerHTML = `<div style="color: #94a3b8;">Aún no hay productos vendidos en este período.</div>`;
    } else {
      const maxTop = Math.max(...topData.map(t => Number(t.TotalVendido) || 0), 1);
      topEl.innerHTML = topData.map((tp, i) => {
        const w = Math.max(10, Math.round(((Number(tp.TotalVendido) || 0) / maxTop) * 100));
        return `
          <div class="m-top-item">
            <div class="m-top-head">
              <span style="color:#f8fafc; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                ${i + 1}. ${mEsc(tp.Nombre)}
              </span>
              <span style="white-space:nowrap; color:#34d399; font-weight:800;">
                ${tp.Unidades} u. · ${mFmt(tp.TotalVendido)}
              </span>
            </div>
            <div class="m-top-track"><div class="m-top-fill" style="width:${w}%;"></div></div>
          </div>
        `;
      }).join('');
    }

    // Top 5 stock crítico
    const critCard = document.getElementById('dashCriticosCard');
    const critList = document.getElementById('dashCriticosList');
    const criticos = data.criticos_top || [];
    if (critCard && critList) {
      if (criticos.length === 0) {
        critCard.style.display = 'none';
      } else {
        critCard.style.display = 'block';
        critList.innerHTML = criticos.map(c => `
          <div class="m-sale-row">
            <span style="color:#f8fafc; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; padding-right:0.5rem;">${mEsc(c.Nombre)}</span>
            <span style="color:#f87171; font-weight:800; white-space:nowrap;">${c.Stock} / mín ${c.StockMinimo}</span>
          </div>
        `).join('');
      }
    }

    const turnosEl = document.getElementById('dashTurnosList');
    if (!data.turnos_abiertos || data.turnos_abiertos.length === 0) {
      turnosEl.innerHTML = `<div style="color: #94a3b8;">No hay cajas abiertas en el PC. Si vendes desde aquí se abrirá la <strong>Caja Móvil</strong> automáticamente.</div>`;
    } else {
      turnosEl.innerHTML = data.turnos_abiertos.map(t => `
        <div class="m-sale-row">
          <div>
            <div style="font-weight: 700; color: #f8fafc;">${mEsc(t.CajaNombre)} <span class="m-badge m-badge-ok">Abierta</span></div>
            <div style="font-size: 0.74rem; color: #94a3b8;">Cajero: ${mEsc(t.Cajero)} · ${t.CantVentas} vtas (${t.CantMovil} móvil)</div>
          </div>
          <div style="text-align: right;">
            <div style="font-weight: 800; color: #34d399;">${mFmt(t.TotalTurno)}</div>
            ${Number(t.TotalMovil) > 0 ? `<div style="font-size: 0.72rem; color: #38bdf8;">📱 ${mFmt(t.TotalMovil)}</div>` : ''}
          </div>
        </div>
      `).join('');
    }

    const ultEl = document.getElementById('dashUltimasList');
    if (!data.ultimas_ventas || data.ultimas_ventas.length === 0) {
      ultEl.innerHTML = `<div style="color: #94a3b8;">Aún no hay ventas registradas hoy.</div>`;
    } else {
      ultEl.innerHTML = data.ultimas_ventas.map(v => {
        const esMovil = v.OrigenVenta === 'MOVIL';
        return `
          <div class="m-sale-row clickable" onclick="verDetalleVentaMovil(${v.VentaID})">
            <div>
              <div style="display: flex; align-items: center; gap: 0.4rem;">
                <strong style="color: #fff;">#${v.VentaID}</strong>
                <span class="m-badge ${esMovil ? 'm-badge-movil' : 'm-badge-pos'}">${esMovil ? '📱 Móvil' : '🖥️ Caja'}</span>
              </div>
              <div style="font-size: 0.74rem; color: #94a3b8;">${v.Hora} · ${mEsc(v.Metodos)} · ${mEsc(v.Cajero)}</div>
            </div>
            <div style="text-align: right;">
              <div style="font-weight: 800; color: ${v.Estado === 'Anulada' ? '#f87171' : '#34d399'};">
                ${mFmt(v.MontoTotal)}
              </div>
              <div style="font-size: 0.68rem; color: #818cf8;">Ver detalle &rsaquo;</div>
            </div>
          </div>
        `;
      }).join('');
    }
  } catch (err) {
    if (!silencioso) mToast('No se pudo actualizar el resumen.', 'error');
  } finally {
    if (icon) icon.classList.remove('fa-spin');
  }
}

// ==========================================================================
// Escáner de Cámara (Html5Qrcode con soporte de linterna y beep)
// ==========================================================================
async function toggleCamara(modo) {
  if (mScannerInstance && mScannerModo === modo) {
    await detenerCamara();
    return;
  }
  await detenerCamara();

  if (typeof Html5Qrcode === 'undefined') {
    mToast('No se pudo cargar el lector de cámara.', 'error');
    return;
  }

  const viewportId = modo === 'venta' ? 'scannerViewportVenta' : 'scannerViewportPrecio';
  const btn = document.getElementById(modo === 'venta' ? 'btnToggleCamVenta' : 'btnToggleCamPrecio');
  const vp = document.getElementById(viewportId);

  if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
    mToast('La cámara requiere conexión segura HTTPS (o localhost).', 'warn');
  }

  vp.innerHTML = `<div id="${viewportId}_inner" style="width:100%;"></div>`;
  mScannerInstance = new Html5Qrcode(`${viewportId}_inner`, { verbose: false });
  mScannerModo = modo;
  mScannerTorchOn = false;

  if (btn) {
    btn.innerHTML = '<i class="fa-solid fa-stop"></i> Detener';
    btn.style.background = '#ef4444';
    btn.style.borderColor = '#ef4444';
    btn.style.color = '#fff';
  }

  const config = {
    fps: 12,
    qrbox: { width: 250, height: 120 },
    aspectRatio: 1.6
  };

  try {
    await mScannerInstance.start(
      { facingMode: 'environment' },
      config,
      (decodedText) => onCodigoEscaneado(decodedText, modo),
      () => {}
    );

    // Mostrar botón de linterna si la cámara lo soporta
    try {
      const caps = mScannerInstance.getRunningTrackCameraCapabilities();
      const torchBtn = document.getElementById(modo === 'venta' ? 'btnToggleTorchVenta' : 'btnToggleTorchPrecio');
      if (torchBtn && caps && caps.torchFeature && caps.torchFeature().isSupported()) {
        torchBtn.style.display = 'inline-flex';
      }
    } catch (e) {}
  } catch (err) {
    mToast('No se pudo acceder a la cámara: ' + (err?.message || err), 'error');
    await detenerCamara();
  }
}

async function detenerCamara() {
  if (mScannerInstance) {
    try {
      if (mScannerInstance.isScanning) {
        await mScannerInstance.stop();
      }
      await mScannerInstance.clear();
    } catch (e) {}
    mScannerInstance = null;
  }

  ['venta', 'precio'].forEach(m => {
    const vp = document.getElementById(m === 'venta' ? 'scannerViewportVenta' : 'scannerViewportPrecio');
    const btn = document.getElementById(m === 'venta' ? 'btnToggleCamVenta' : 'btnToggleCamPrecio');
    const torchBtn = document.getElementById(m === 'venta' ? 'btnToggleTorchVenta' : 'btnToggleTorchPrecio');
    if (vp) {
      vp.innerHTML = `<div class="m-scanner-placeholder"><i class="fa-solid fa-camera" style="font-size: 1.8rem; margin-bottom: 0.4rem; display: block; opacity: 0.6;"></i>Toca <strong>"Activar Cámara"</strong> para escanear códigos de barra.</div>`;
    }
    if (btn) {
      btn.innerHTML = '<i class="fa-solid fa-camera"></i> Activar Cámara';
      btn.style.background = m === 'venta' ? '#6366f1' : '#10b981';
      btn.style.borderColor = m === 'venta' ? '#6366f1' : '#10b981';
      btn.style.color = m === 'venta' ? '#fff' : '#06281e';
    }
    if (torchBtn) {
      torchBtn.style.display = 'none';
      torchBtn.style.background = '';
    }
  });

  mScannerModo = null;
  mScannerTorchOn = false;
}

async function toggleLinterna(modo) {
  if (!mScannerInstance) return;
  try {
    mScannerTorchOn = !mScannerTorchOn;
    await mScannerInstance.applyVideoConstraints({
      advanced: [{ torch: mScannerTorchOn }]
    });
    const torchBtn = document.getElementById(modo === 'venta' ? 'btnToggleTorchVenta' : 'btnToggleTorchPrecio');
    if (torchBtn) {
      torchBtn.style.background = mScannerTorchOn ? '#f59e0b' : '';
      torchBtn.style.color = mScannerTorchOn ? '#1e1200' : '';
    }
  } catch (e) {
    mToast('Tu dispositivo no permite controlar la linterna desde el navegador.', 'warn');
  }
}

async function onCodigoEscaneado(codigo, modo) {
  const ahora = Date.now();
  const clean = String(codigo || '').trim();
  if (!clean) return;
  if (clean === mUltimoCodigoScan && (ahora - mUltimoCodigoTs) < 1600) {
    return;
  }
  mUltimoCodigoScan = clean;
  mUltimoCodigoTs = ahora;
  mBeep();

  await buscarCodigoExactoOLista(clean, modo);
}

// ==========================================================================
// Búsqueda de Productos (Venta y Verificador de Precios)
// ==========================================================================
async function buscarCodigoExactoOLista(code, modo) {
  if (!code) return;

  // Soporte de códigos de barra de balanza EAN-13 (ej: 20PPPPXXXXX...)
  let q = code;
  let cantidadBalanza = null;
  const pref = window.BALANZA_PREFIJO || '20';
  if (window.BALANZA_MODO !== 'manual' && code.length === 13 && code.startsWith(pref)) {
    q = code.substring(2, 6);
    const bruta = parseInt(code.substring(6, 11)) || 0;
    cantidadBalanza = { bruta };
  }

  try {
    const res = await fetch('api/buscar.php?q=' + encodeURIComponent(q));
    const data = await res.json();
    if (!data.success || !data.productos || data.productos.length === 0) {
      mToast(`Código "${code}" no encontrado`, 'error');
      return;
    }

    const match = data.productos[0];
    if (modo === 'precio') {
      mostrarResultadoPrecio(match);
      return;
    }

    // Modo Venta: agregar directo si es coincidencia exacta o único resultado
    if (data.productos.length === 1 || match.CodigoBarras === code || match.CodigoAltMatch === code || match.CodigoPLU === q) {
      let cant = 1;
      if (cantidadBalanza) {
        if (window.BALANZA_TIPO_EAN === 'plu_peso') {
          cant = cantidadBalanza.bruta / 1000;
        } else {
          const pv = parseInt(match.PrecioVenta) || 1;
          cant = Math.round((cantidadBalanza.bruta / pv) * 1000) / 1000;
        }
      }
      agregarProductoMovil(match, cant, code);
      const inp = document.getElementById('mSearchInput');
      if (inp) inp.value = '';
      document.getElementById('mSearchResults').style.display = 'none';
    } else {
      renderResultadosBusquedaVenta(data.productos);
    }
  } catch (err) {
    mToast('Error al buscar producto.', 'error');
  }
}

async function buscarManualVenta() {
  const inp = document.getElementById('mSearchInput');
  const q = (inp?.value || '').trim();
  const resBox = document.getElementById('mSearchResults');
  if (!q) {
    if (resBox) resBox.style.display = 'none';
    return;
  }
  try {
    const res = await fetch('api/buscar.php?q=' + encodeURIComponent(q));
    const data = await res.json();
    if (data.success && data.productos && data.productos.length > 0) {
      renderResultadosBusquedaVenta(data.productos);
    } else {
      resBox.innerHTML = `<div style="padding: 0.8rem; text-align: center; color: #94a3b8; font-size: 0.84rem;">Sin coincidencias para "${mEsc(q)}".</div>`;
      resBox.style.display = 'block';
    }
  } catch (e) {}
}

function renderResultadosBusquedaVenta(lista) {
  const resBox = document.getElementById('mSearchResults');
  window._mSearchCache = lista;
  resBox.innerHTML = lista.map((p, idx) => `
    <div class="m-result-item" onclick="seleccionarResultadoVenta(${idx})">
      <div style="min-width: 0; padding-right: 0.5rem;">
        <div style="font-weight: 700; font-size: 0.9rem; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${mEsc(p.Nombre)}</div>
        <div style="font-size: 0.74rem; color: #94a3b8;">
          ${p.CodigoBarras ? '#' + mEsc(p.CodigoBarras) : 'Sin código'} · Stock: ${parseInt(p.ControlaStock) === 0 ? 'Fijo' : p.Stock}
        </div>
      </div>
      <div style="font-weight: 800; color: #34d399; white-space: nowrap;">${mFmt(p.PrecioVenta)}</div>
    </div>
  `).join('');
  resBox.style.display = 'block';
}

function seleccionarResultadoVenta(idx) {
  const p = (window._mSearchCache || [])[idx];
  if (!p) return;
  agregarProductoMovil(p, 1);
  document.getElementById('mSearchInput').value = '';
  document.getElementById('mSearchResults').style.display = 'none';
}

async function buscarManualPrecio() {
  const inp = document.getElementById('mPrecioSearchInput');
  const q = (inp?.value || '').trim();
  if (!q) return;
  try {
    const res = await fetch('api/buscar.php?q=' + encodeURIComponent(q));
    const data = await res.json();
    if (!data.success || !data.productos || data.productos.length === 0) {
      mToast(`No se encontró "${q}"`, 'error');
      return;
    }
    mostrarResultadoPrecio(data.productos[0]);
  } catch (e) {
    mToast('Error al consultar precio.', 'error');
  }
}

function mostrarResultadoPrecio(p) {
  const card = document.getElementById('mPrecioResultCard');
  window._mLastPrecioProd = p;

  let promoHtml = '';
  if (p.PromoTipo === 'DESCUENTO_UNIT' && parseFloat(p.PromoDescPorc) > 0) {
    const pOferta = Math.round(parseInt(p.PrecioVenta) * (1 - parseFloat(p.PromoDescPorc) / 100));
    promoHtml = `<div style="margin-top: 0.5rem; padding: 0.45rem 0.7rem; border-radius: 10px; background: rgba(16, 185, 129, 0.16); color: #34d399; font-weight: 700; font-size: 0.85rem;">🏷️ Oferta ${p.PromoDescPorc}% DCTO → ${mFmt(pOferta)}</div>`;
  } else if (p.PromoTipo === 'MULTIBUY') {
    promoHtml = `<div style="margin-top: 0.5rem; padding: 0.45rem 0.7rem; border-radius: 10px; background: rgba(245, 158, 11, 0.16); color: #fbbf24; font-weight: 700; font-size: 0.85rem;">🔥 Promo ${parseInt(p.PromoCantMin)} x ${mFmt(p.PromoPrecioOf)}</div>`;
  }

  card.innerHTML = `
    <div style="font-size: 0.74rem; color: #38bdf8; font-weight: 700; text-transform: uppercase;">${mEsc(p.CategoriaNombre)}</div>
    <h3 style="margin: 0.25rem 0 0.4rem 0; font-size: 1.2rem; font-weight: 800; color: #fff;">${mEsc(p.Nombre)}</h3>
    <div style="font-size: 0.78rem; color: #94a3b8; margin-bottom: 0.75rem;">
      Código: ${mEsc(p.CodigoBarras || p.CodigoPLU || 'Sin código')} &bull;
      Stock: <strong style="color: ${parseFloat(p.Stock) <= parseFloat(p.StockMinimo) && parseInt(p.ControlaStock) === 1 ? '#f87171' : '#fff'};">${parseInt(p.ControlaStock) === 0 ? 'Fijo' : p.Stock + ' ' + mEsc(p.UnidadMedida || '')}</strong>
    </div>
    <div style="background: var(--m-card-sub); border: 1px solid var(--m-border); border-radius: 12px; padding: 0.9rem; text-align: center;">
      <div style="font-size: 0.75rem; color: #94a3b8;">PRECIO DE VENTA</div>
      <div style="font-size: 2.25rem; font-weight: 900; color: #34d399;">${parseInt(p.EsPrecioVariable) === 1 ? 'Variable' : mFmt(p.PrecioVenta)}</div>
      ${promoHtml}
    </div>
    <button type="button" onclick="agregarDesdeVerificador()" class="m-btn m-btn-primary" style="width: 100%; margin-top: 0.85rem;">
      <i class="fa-solid fa-cart-plus"></i> Agregar a Venta Rápida
    </button>
  `;
  card.style.display = 'block';
}

function agregarDesdeVerificador() {
  if (!window._mLastPrecioProd) return;
  agregarProductoMovil(window._mLastPrecioProd, 1);
  const btnVender = document.querySelector('.m-nav-btn[data-tab="tabVender"]');
  cambiarTabMovil('tabVender', btnVender);
}

// ==========================================================================
// Lógica de Carrito y Promociones
// ==========================================================================
function agregarProductoMovil(prod, cantidad = 1, rawCode = '') {
  let precio = parseInt(prod.PrecioVenta) || 0;
  let factor = 1;
  let descPack = '';

  if (parseInt(prod.EsPrecioVariable) === 1) {
    const val = prompt(`Ingresa el precio para "${prod.Nombre}":`, precio > 0 ? String(precio) : '');
    if (val === null) return;
    const pNum = parseInt(val) || 0;
    if (pNum <= 0) {
      mToast('Precio inválido.', 'error');
      return;
    }
    precio = pNum;
  } else if (rawCode && prod.CodigoAltMatch === rawCode) {
    factor = parseFloat(prod.AltCantidad || 1);
    descPack = prod.AltDescripcion || (factor > 1 ? `Pack x${factor}` : '');
    if (prod.AltPrecioVenta && parseInt(prod.AltPrecioVenta) > 0) {
      precio = parseInt(prod.AltPrecioVenta);
    } else {
      precio = Math.round(precio * factor);
    }
  } else if (parseInt(prod.EsPesable) === 1 && cantidad === 1) {
    const valKg = prompt(`Ingresa el peso en KG para "${prod.Nombre}" ($${precio}/kg):`, '1');
    if (valKg === null) return;
    const kg = parseFloat(valKg.replace(',', '.')) || 0;
    if (kg <= 0) {
      mToast('Peso inválido.', 'error');
      return;
    }
    cantidad = kg;
  }

  const existente = mCart.find(i =>
    i.ProductoID == prod.ProductoID &&
    i.factor === factor &&
    (parseInt(prod.EsPrecioVariable) !== 1 || i.PrecioVenta === precio)
  );

  if (existente) {
    existente.cantidad = Math.round((existente.cantidad + cantidad) * 1000) / 1000;
  } else {
    mCart.push({
      ProductoID: prod.ProductoID,
      Nombre: prod.Nombre,
      PrecioVenta: precio,
      cantidad: cantidad,
      factor: factor,
      descPack: descPack,
      EsPesable: parseInt(prod.EsPesable) || 0,
      EsPrecioVariable: parseInt(prod.EsPrecioVariable) || 0,
      PromoTipo: prod.PromoTipo || null,
      PromoCantMin: parseFloat(prod.PromoCantMin) || 0,
      PromoDescPorc: parseFloat(prod.PromoDescPorc) || 0,
      PromoPrecioOf: parseInt(prod.PromoPrecioOf) || 0
    });
  }

  mToast(`+ ${prod.Nombre}`, 'success');
  renderCarritoMovil();
}

function calcDescuentoItemMovil(item) {
  if (item.factor > 1) return 0;
  if (item.PromoTipo === 'DESCUENTO_UNIT' && item.PromoDescPorc > 0) {
    const dUnit = Math.round(item.PrecioVenta * (item.PromoDescPorc / 100));
    return Math.round(item.cantidad * dUnit);
  }
  if (item.PromoTipo === 'MULTIBUY' && item.PromoCantMin > 0 && item.cantidad >= item.PromoCantMin) {
    const packs = Math.floor(item.cantidad / item.PromoCantMin);
    const resto = item.cantidad % item.PromoCantMin;
    const subPromo = (packs * item.PromoPrecioOf) + (resto * item.PrecioVenta);
    return Math.max(0, Math.round((item.cantidad * item.PrecioVenta) - subPromo));
  }
  return 0;
}

function calcTotalMovil() {
  return mCart.reduce((s, i) => {
    const sub = Math.max(0, Math.round((i.cantidad * i.PrecioVenta) - calcDescuentoItemMovil(i)));
    return s + sub;
  }, 0);
}

function cambiarCantMovil(idx, delta) {
  const item = mCart[idx];
  if (!item) return;
  const paso = item.EsPesable ? 0.25 : 1;
  const nueva = Math.round((item.cantidad + (delta * paso)) * 1000) / 1000;
  if (nueva <= 0) {
    mCart.splice(idx, 1);
  } else {
    item.cantidad = nueva;
  }
  renderCarritoMovil();
}

function vaciarCarritoMovil() {
  if (mCart.length === 0) return;
  mCart = [];
  renderCarritoMovil();
}

function renderCarritoMovil() {
  const listEl = document.getElementById('mCartList');
  const countTitle = document.getElementById('mCartCountTitle');
  const navBadge = document.getElementById('mNavCartBadge');

  const totalItems = mCart.reduce((s, i) => s + (i.EsPesable ? 1 : i.cantidad), 0);
  if (countTitle) countTitle.textContent = Math.round(totalItems * 100) / 100;
  if (navBadge) {
    navBadge.textContent = Math.ceil(totalItems);
    navBadge.style.display = mCart.length > 0 ? 'flex' : 'none';
  }

  if (mCart.length === 0) {
    listEl.innerHTML = `<div style="text-align: center; padding: 1.5rem 0.5rem; color: var(--m-muted); font-size: 0.86rem;">Escanea o busca un producto para comenzar la venta.</div>`;
  } else {
    listEl.innerHTML = mCart.map((item, idx) => {
      const desc = calcDescuentoItemMovil(item);
      const sub = Math.max(0, Math.round((item.cantidad * item.PrecioVenta) - desc));
      return `
        <div class="m-cart-item">
          <div style="flex: 1; min-width: 0;">
            <div style="font-weight: 700; font-size: 0.9rem; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
              ${mEsc(item.Nombre)} ${item.descPack ? '<span style="color:#fbbf24;font-size:0.75rem;">(' + mEsc(item.descPack) + ')</span>' : ''}
            </div>
            <div style="font-size: 0.76rem; color: #94a3b8;">
              ${mFmt(item.PrecioVenta)} c/u ${desc > 0 ? `<span style="color:#34d399;">(-${mFmt(desc)})</span>` : ''}
            </div>
          </div>
          <div class="m-qty-ctrl">
            <button type="button" class="m-qty-btn" onclick="cambiarCantMovil(${idx}, -1)">-</button>
            <span class="m-qty-val">${item.cantidad}</span>
            <button type="button" class="m-qty-btn" onclick="cambiarCantMovil(${idx}, 1)">+</button>
          </div>
          <div style="font-weight: 800; color: #34d399; min-width: 62px; text-align: right;">${mFmt(sub)}</div>
        </div>
      `;
    }).join('');
  }

  actualizarVisibilidadCheckoutBar();
}

function actualizarVisibilidadCheckoutBar() {
  const bar = document.getElementById('mCheckoutBar');
  const totEl = document.getElementById('mCheckoutBarTotal');
  if (!bar) return;
  if (mTabActual === 'tabVender' && mCart.length > 0) {
    if (totEl) totEl.textContent = mFmt(calcTotalMovil());
    bar.style.display = 'block';
  } else {
    bar.style.display = 'none';
  }
}

// ==========================================================================
// Cobro y Comprobante Móvil
// ==========================================================================
function abrirModalCobroMovil() {
  if (mCart.length === 0) return;
  const total = calcTotalMovil();
  document.getElementById('mModalTotalCobrar').textContent = mFmt(total);
  document.getElementById('mMontoRecibido').value = '';
  document.getElementById('mVueltoTexto').textContent = '$0';
  document.getElementById('mModalCobro').style.display = 'flex';
}

function cerrarModalCobroMovil() {
  document.getElementById('mModalCobro').style.display = 'none';
}

function selMetodoMovil(metodo, btnEl) {
  mMetodoPago = metodo;
  document.querySelectorAll('.m-pay-pill').forEach(p => p.classList.remove('active'));
  if (btnEl) btnEl.classList.add('active');
  document.getElementById('mEfectivoBox').style.display = (metodo === 'Efectivo') ? 'block' : 'none';
}

function calcVueltoMovil() {
  const total = calcTotalMovil();
  const rec = parseInt(document.getElementById('mMontoRecibido').value) || 0;
  const vuelto = rec > total ? (rec - total) : 0;
  document.getElementById('mVueltoTexto').textContent = mFmt(vuelto);
}

async function confirmarVentaMovil() {
  if (mCart.length === 0) return;
  const btn = document.getElementById('btnConfirmarCobroMovil');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Procesando...';

  const rec = parseInt(document.getElementById('mMontoRecibido').value) || 0;

  try {
    const res = await fetch('api/registrar_venta.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': window.CSRF_TOKEN || ''
      },
      body: JSON.stringify({
        items: mCart.map(i => ({
          producto_id: i.ProductoID,
          cantidad: i.cantidad,
          factor: i.factor,
          precio_unitario: i.PrecioVenta,
          nombre_item: i.Nombre
        })),
        metodo_pago: mMetodoPago,
        monto_pagado: rec
      })
    });
    const data = await res.json();
    if (!data.success) {
      throw new Error(data.error || 'No se pudo registrar la venta.');
    }

    mUltimoTicket = data;
    cerrarModalCobroMovil();
    mCart = [];
    renderCarritoMovil();
    mostrarModalTicketMovil(data);
  } catch (err) {
    mToast(err.message, 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-circle-check"></i> Confirmar Venta';
  }
}

function mostrarModalTicketMovil(data) {
  const subEl = document.getElementById('mTicketSub');
  const detEl = document.getElementById('mTicketDetalle');

  const cajaTxt = data.acoplado
    ? `Acoplada a turno activo (${data.caja_nombre})`
    : `${data.caja_nombre}`;
  subEl.textContent = `Venta #${data.venta_id} · ${cajaTxt}`;

  const itemsHtml = (data.items || []).map(it => `
    <div style="display:flex; justify-content:space-between; margin-bottom:0.25rem;">
      <span>${it.cantidad}x ${mEsc(it.nombre)}</span>
      <strong>${mFmt(it.subtotal)}</strong>
    </div>
  `).join('');

  detEl.innerHTML = `
    ${itemsHtml}
    <div style="border-top: 1px dashed var(--m-border); margin-top: 0.55rem; padding-top: 0.55rem; display:flex; justify-content:space-between; font-size:1.05rem;">
      <span>Total (${mEsc(data.metodo_pago)})</span>
      <strong style="color:#34d399;">${mFmt(data.monto_total)}</strong>
    </div>
    ${data.vuelto > 0 ? `<div style="display:flex; justify-content:space-between; color:#fbbf24; margin-top:0.25rem;"><span>Vuelto:</span><strong>${mFmt(data.vuelto)}</strong></div>` : ''}
  `;

  document.getElementById('mModalTicket').style.display = 'flex';
}

function cerrarModalTicketMovil() {
  document.getElementById('mModalTicket').style.display = 'none';
}

function enviarTicketWhatsapp() {
  if (!mUltimoTicket) return;
  const d = mUltimoTicket;
  let txt = `*${window.EMPRESA_NOMBRE}*\nComprobante Venta #${d.venta_id}\nFecha: ${d.fecha}\n--------------------\n`;
  (d.items || []).forEach(it => {
    txt += `• ${it.cantidad}x ${it.nombre}: ${mFmt(it.subtotal)}\n`;
  });
  txt += `--------------------\n*TOTAL: ${mFmt(d.monto_total)}*\nMedio: ${d.metodo_pago}`;
  if (d.vuelto > 0) txt += `\nVuelto: ${mFmt(d.vuelto)}`;
  txt += `\n¡Gracias por su compra!`;

  window.open('https://wa.me/?text=' + encodeURIComponent(txt), '_blank');
}

// ==========================================================================
// Estadísticas por Venta y Detalle Individual (Pestaña Más + Dashboard)
// ==========================================================================
let mVentasPeriodo = 'hoy';
let mVentasOrigen = 'TODOS';
let mDetalleVentaActual = null;

function selPeriodoVentas(periodo, btnEl) {
  mVentasPeriodo = periodo;
  document.querySelectorAll('#mVentasPeriodos .m-chip').forEach(c => c.classList.remove('active'));
  if (btnEl) btnEl.classList.add('active');
  cargarVentasStatsMovil();
}

function selOrigenVentas(origen, btnEl) {
  mVentasOrigen = origen;
  document.querySelectorAll('#mVentasOrigenes .m-chip').forEach(c => c.classList.remove('active'));
  if (btnEl) btnEl.classList.add('active');
  cargarVentasStatsMovil();
}

async function cargarVentasStatsMovil() {
  if (!window.ES_SUPERVISOR) return;
  const listEl = document.getElementById('mVentasDetalleList');
  const icon = document.getElementById('mVentasRefreshIcon');
  const q = (document.getElementById('mVentasSearch')?.value || '').trim();
  if (icon) icon.classList.add('fa-spin');

  try {
    const url = `api/ventas_detalle.php?periodo=${encodeURIComponent(mVentasPeriodo)}&origen=${encodeURIComponent(mVentasOrigen)}&q=${encodeURIComponent(q)}&_t=${Date.now()}`;
    const res = await fetch(url);
    const data = await res.json();
    if (!data.success) throw new Error(data.error || 'Error al cargar ventas.');

    const st = data.stats;
    document.getElementById('mVStatsTotal').textContent = mFmt(st.total_monto);
    document.getElementById('mVStatsCant').textContent = `${st.total_cant} venta(s)` + (st.anuladas_cant > 0 ? ` · ${st.anuladas_cant} anul.` : '');
    document.getElementById('mVStatsUtil').textContent = mFmt(st.utilidad_total);
    document.getElementById('mVStatsProm').textContent = `Prom. ${mFmt(st.ticket_promedio)}`;

    if (!data.ventas || data.ventas.length === 0) {
      listEl.innerHTML = `<div style="text-align:center; padding:1.25rem 0.5rem; color:#94a3b8;">No hay ventas con estos filtros.</div>`;
      return;
    }

    listEl.innerHTML = data.ventas.map(v => {
      const esMovil = v.OrigenVenta === 'MOVIL';
      const anulada = v.Estado === 'Anulada';
      return `
        <div class="m-sale-row clickable" onclick="verDetalleVentaMovil(${v.VentaID})">
          <div style="min-width:0; padding-right:0.5rem;">
            <div style="display:flex; align-items:center; gap:0.35rem; flex-wrap:wrap;">
              <strong style="color:#fff;">#${v.VentaID}</strong>
              <span class="m-badge ${esMovil ? 'm-badge-movil' : 'm-badge-pos'}">${esMovil ? '📱 Móvil' : '🖥️ Caja'}</span>
              ${anulada ? '<span class="m-badge" style="background:rgba(239,68,68,0.2);color:#f87171;">Anulada</span>' : ''}
            </div>
            <div style="font-size:0.74rem; color:#94a3b8; margin-top:0.15rem;">
              ${mEsc(v.FechaFmt)} · ${v.CantItems} ítem(s) · ${mEsc(v.Metodos)}
            </div>
          </div>
          <div style="text-align:right; flex-shrink:0;">
            <div style="font-weight:800; color:${anulada ? '#f87171' : '#34d399'};">${mFmt(v.MontoTotal)}</div>
            <div style="font-size:0.7rem; color:#38bdf8;">Util. ${mFmt(v.UtilidadEst)}</div>
          </div>
        </div>
      `;
    }).join('');
  } catch (err) {
    if (listEl) listEl.innerHTML = `<div style="color:#f87171;">${mEsc(err.message)}</div>`;
  } finally {
    if (icon) icon.classList.remove('fa-spin');
  }
}

async function verDetalleVentaMovil(ventaId) {
  const modal = document.getElementById('mModalDetalleVenta');
  const titulo = document.getElementById('mDetVentaTitulo');
  const sub = document.getElementById('mDetVentaSub');
  const body = document.getElementById('mDetVentaBody');
  if (!modal) return;

  titulo.textContent = `Venta #${ventaId}`;
  sub.textContent = 'Cargando detalle...';
  body.innerHTML = '<div style="text-align:center;padding:1.5rem;color:#94a3b8;"><i class="fa-solid fa-spinner fa-spin"></i> Cargando...</div>';
  modal.style.display = 'flex';

  try {
    const res = await fetch(`api/ventas_detalle.php?id=${ventaId}&_t=${Date.now()}`);
    const data = await res.json();
    if (!data.success) throw new Error(data.error || 'No se pudo cargar el detalle.');

    const v = data.venta;
    mDetalleVentaActual = data;
    const esMovil = v.OrigenVenta === 'MOVIL';

    titulo.innerHTML = `Venta #${v.VentaID} <span class="m-badge ${esMovil ? 'm-badge-movil' : 'm-badge-pos'}">${esMovil ? '📱 Móvil' : '🖥️ Caja'}</span>`;
    sub.textContent = `${v.FechaFmt} · ${v.CajaNombre} · Cajero: ${v.Cajero}`;

    const itemsHtml = (data.items || []).map(it => `
      <div style="display:flex; justify-content:space-between; gap:0.5rem; padding:0.45rem 0; border-bottom:1px solid rgba(51,65,85,0.45);">
        <div style="min-width:0;">
          <div style="font-weight:700; color:#f8fafc;">${it.Cantidad}x ${mEsc(it.Nombre)}</div>
          <div style="font-size:0.73rem; color:#94a3b8;">
            ${mFmt(it.PrecioUnitario)} c/u ${Number(it.Descuento) > 0 ? `<span style="color:#fbbf24;">(-${mFmt(it.Descuento)})</span>` : ''}
            · Ganancia: <span style="color:#38bdf8;">${mFmt(it.UtilidadLinea)}</span>
          </div>
        </div>
        <strong style="color:#fff; white-space:nowrap;">${mFmt(it.Subtotal)}</strong>
      </div>
    `).join('');

    const pagosHtml = (data.pagos || []).map(p => `
      <div style="display:flex; justify-content:space-between; font-size:0.8rem; color:#cbd5e1;">
        <span>${mEsc(p.MetodoPago)}</span>
        <strong>${mFmt(p.Monto)}</strong>
      </div>
    `).join('');

    body.innerHTML = `
      ${v.ClienteNombre ? `<div style="margin-bottom:0.65rem; font-size:0.8rem; color:#bae6fd;"><i class="fa-solid fa-user"></i> Cliente: <strong>${mEsc(v.ClienteNombre)}</strong></div>` : ''}
      <div style="background:var(--m-card-sub); border:1px solid var(--m-border); border-radius:12px; padding:0.75rem; margin-bottom:0.75rem; max-height:240px; overflow-y:auto;">
        ${itemsHtml}
      </div>
      <div style="background:var(--m-card-sub); border:1px solid var(--m-border); border-radius:12px; padding:0.75rem; margin-bottom:0.9rem;">
        ${Number(v.DescuentoGlobal) > 0 ? `<div style="display:flex; justify-content:space-between; font-size:0.82rem; color:#fbbf24; margin-bottom:0.25rem;"><span>Descuento Global:</span><strong>-${mFmt(v.DescuentoGlobal)}</strong></div>` : ''}
        <div style="display:flex; justify-content:space-between; font-size:1.05rem; margin-bottom:0.4rem;">
          <span>Total (${mEsc(v.TipoDocumento)})</span>
          <strong style="color:${v.Estado === 'Anulada' ? '#f87171' : '#34d399'};">${mFmt(v.MontoTotal)}</strong>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:0.82rem; color:#38bdf8; margin-bottom:0.45rem; padding-bottom:0.45rem; border-bottom:1px dashed var(--m-border);">
          <span>Utilidad Estimada:</span>
          <strong>${mFmt(v.UtilidadEstimada)}</strong>
        </div>
        ${pagosHtml}
        ${Number(v.Vuelto) > 0 ? `<div style="display:flex; justify-content:space-between; font-size:0.8rem; color:#fbbf24; margin-top:0.25rem;"><span>Vuelto:</span><strong>${mFmt(v.Vuelto)}</strong></div>` : ''}
      </div>
      <div style="display:flex; gap:0.6rem;">
        <button type="button" onclick="enviarDetalleWhatsapp()" class="m-btn m-btn-success" style="flex:1;">
          <i class="fa-brands fa-whatsapp"></i> WhatsApp
        </button>
        <button type="button" onclick="cerrarModalDetalleVentaMovil()" class="m-btn m-btn-secondary" style="flex:1;">Cerrar</button>
      </div>
    `;
  } catch (err) {
    body.innerHTML = `<div style="color:#f87171; padding:1rem; text-align:center;">${mEsc(err.message)}</div>`;
  }
}

function cerrarModalDetalleVentaMovil() {
  const modal = document.getElementById('mModalDetalleVenta');
  if (modal) modal.style.display = 'none';
}

function enviarDetalleWhatsapp() {
  if (!mDetalleVentaActual) return;
  const v = mDetalleVentaActual.venta;
  let txt = `*${window.EMPRESA_NOMBRE}*\nDetalle Venta #${v.VentaID}\nFecha: ${v.FechaFmt}\n--------------------\n`;
  (mDetalleVentaActual.items || []).forEach(it => {
    txt += `• ${it.Cantidad}x ${it.Nombre}: ${mFmt(it.Subtotal)}\n`;
  });
  txt += `--------------------\n*TOTAL: ${mFmt(v.MontoTotal)}*\n¡Gracias por su compra!`;
  window.open('https://wa.me/?text=' + encodeURIComponent(txt), '_blank');
}

