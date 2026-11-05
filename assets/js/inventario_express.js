/**
 * Nelson POS - Módulo de Inventario Exprés (Conteo y Ajuste Inmediato)
 * Diseñado para escaneo continuo y ajuste concurrente seguro producto a producto.
 */

let productoActivo = null;
let sessionAjustes = [];
let audioCtx = null;

// Formateador de moneda chilena CLP
function fmtCLP(n) {
  return new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 }).format(n);
}

// Formateador de números decimales/enteros
function fmtNum(n) {
  return new Intl.NumberFormat('es-CL', { maximumFractionDigits: 3 }).format(n);
}

function escHTML(s) {
  return String(s || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
}

// Inicialización de Web Audio API para feedback sonoro inmediato
function initAudio() {
  if (!audioCtx) {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (AudioContext) audioCtx = new AudioContext();
  }
}

function playSuccessBeep() {
  try {
    initAudio();
    if (!audioCtx) return;
    if (audioCtx.state === 'suspended') audioCtx.resume();
    
    const osc = audioCtx.createOscillator();
    const gain = audioCtx.createGain();
    osc.connect(gain);
    gain.connect(audioCtx.destination);
    
    osc.type = 'sine';
    osc.frequency.setValueAtTime(880, audioCtx.currentTime); // A5
    osc.frequency.exponentialRampToValueAtTime(1320, audioCtx.currentTime + 0.08); // E6
    
    gain.gain.setValueAtTime(0.18, audioCtx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.09);
    
    osc.start(audioCtx.currentTime);
    osc.stop(audioCtx.currentTime + 0.09);
  } catch (e) {}
}

function playAlertBeep() {
  try {
    initAudio();
    if (!audioCtx) return;
    if (audioCtx.state === 'suspended') audioCtx.resume();
    
    const osc = audioCtx.createOscillator();
    const gain = audioCtx.createGain();
    osc.connect(gain);
    gain.connect(audioCtx.destination);
    
    osc.type = 'sawtooth';
    osc.frequency.setValueAtTime(320, audioCtx.currentTime);
    osc.frequency.setValueAtTime(240, audioCtx.currentTime + 0.08);
    
    gain.gain.setValueAtTime(0.2, audioCtx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.16);
    
    osc.start(audioCtx.currentTime);
    osc.stop(audioCtx.currentTime + 0.16);
  } catch (e) {}
}

// Inicialización al cargar la página
document.addEventListener('DOMContentLoaded', () => {
  const scanInput = document.getElementById('scanInput');
  if (scanInput) {
    scanInput.focus();
    configurarBuscador(scanInput);
  }

  // Cargar sesión guardada en sessionStorage
  cargarSesionLocal();

  // Atajo global de teclado
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      cancelarProductoActivo();
      if (scanInput) scanInput.focus();
    }
  });
});

/* =====================================================================
 * CONFIGURACIÓN DEL BUSCADOR / ESCÁNER DE CÓDIGO DE BARRAS
 * ===================================================================== */
function configurarBuscador(input) {
  let debounceTimer = null;

  input.addEventListener('input', () => {
    const q = input.value.trim();
    document.getElementById('btnLimpiarScan').style.display = q ? 'block' : 'none';

    clearTimeout(debounceTimer);
    if (q.length < 2) {
      ocultarDropdown();
      return;
    }

    // Debounce para búsquedas de texto
    debounceTimer = setTimeout(() => {
      buscarProductos(q, false);
    }, 220);
  });

  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      const q = input.value.trim();
      if (!q) return;
      // Al presionar Enter (típico de pistola lectora), buscar de inmediato
      clearTimeout(debounceTimer);
      buscarProductos(q, true);
    }
  });
}

function limpiarBuscador() {
  const input = document.getElementById('scanInput');
  input.value = '';
  document.getElementById('btnLimpiarScan').style.display = 'none';
  ocultarDropdown();
  input.focus();
}

function ocultarDropdown() {
  const dd = document.getElementById('searchDropdown');
  if (dd) {
    dd.style.display = 'none';
    dd.innerHTML = '';
  }
}

async function buscarProductos(query, esEnter) {
  try {
    const res = await fetch(`api/inventario_express.php?action=buscar&q=${encodeURIComponent(query)}`);
    const data = await res.json();

    if (!data.success) {
      toast(data.error || 'Error al buscar productos', 'error');
      playAlertBeep();
      return;
    }

    const prods = data.productos || [];

    if (prods.length === 0) {
      if (esEnter) {
        toast(`No se encontró ningún producto con el código o nombre: "${query}"`, 'warn');
        playAlertBeep();
        ocultarDropdown();
      }
      return;
    }

    // Si se presionó Enter (pistola) o hay coincidencia exacta de código de barras
    if (esEnter || (prods.length === 1 && (prods[0].CodigoBarras === query || prods[0].CodigoAltMatch === query))) {
      ocultarDropdown();
      seleccionarProducto(prods[0]);
      return;
    }

    // Mostrar dropdown predictivo si hay varios resultados
    renderDropdown(prods);

  } catch (err) {
    console.error(err);
    toast('Error de conexión al consultar producto', 'error');
  }
}

function renderDropdown(productos) {
  const dd = document.getElementById('searchDropdown');
  if (!dd) return;

  if (productos.length === 0) {
    dd.style.display = 'none';
    return;
  }

  dd.innerHTML = productos.map((p, idx) => `
    <div class="dropdown-item-prod" onclick="seleccionarProductoPorIndex(${idx})" 
         style="padding: 0.75rem 1rem; border-bottom: 1px solid rgba(255,255,255,0.06); cursor: pointer; display: flex; justify-content: space-between; align-items: center; transition: background 0.15s;"
         onmouseover="this.style.background='rgba(56, 189, 248, 0.1)'" onmouseout="this.style.background='transparent'">
      <div>
        <div style="font-weight: 600; color: #fff; font-size: 0.95rem;">${escHTML(p.Nombre)}</div>
        <div style="font-size: 0.8rem; color: var(--text-muted); display: flex; gap: 0.6rem; margin-top: 0.15rem;">
          <code>${escHTML(p.CodigoBarras || 'S/C')}</code>
          <span>${escHTML(p.CategoriaNombre || 'Sin Cat.')}</span>
          ${p.CodigoAltMatch ? `<span class="badge badge-warning" style="font-size:0.7rem;">Pack: ${escHTML(p.AltDescripcion || '')} (${p.AltCantidad}u)</span>` : ''}
        </div>
      </div>
      <div style="text-align: right;">
        <div style="font-weight: 700; color: #38bdf8;">Stock: ${fmtNum(p.Stock)} ${escHTML(p.UnidadMedida || 'u.')}</div>
        <div style="font-size: 0.8rem; color: var(--text-muted);">${fmtCLP(p.PrecioVenta)}</div>
      </div>
    </div>
  `).join('');

  window._prodsDropdownCache = productos;
  dd.style.display = 'block';
}

function seleccionarProductoPorIndex(idx) {
  if (window._prodsDropdownCache && window._prodsDropdownCache[idx]) {
    seleccionarProducto(window._prodsDropdownCache[idx]);
    ocultarDropdown();
  }
}

/* =====================================================================
 * SELECCIÓN Y ACTIVACIÓN DE PRODUCTO PARA AJUSTE INMEDIATO
 * ===================================================================== */
function seleccionarProducto(prod) {
  if (!prod) return;

  if (Number(prod.ControlaStock) === 0) {
    toast(`"${prod.Nombre}" está marcado como 'Sin Control de Stock'. No requiere ajustes físicos.`, 'warn');
    playAlertBeep();
    return;
  }

  productoActivo = prod;
  playSuccessBeep();

  // Llenar datos de la tarjeta interactiva
  document.getElementById('prodIdActivo').value = prod.ProductoID;
  document.getElementById('prodNombre').textContent = prod.Nombre;
  document.getElementById('prodCodigoBadge').textContent = prod.CodigoBarras || (prod.CodigoPLU ? `PLU: ${prod.CodigoPLU}` : 'Sin código');
  document.getElementById('prodCategoriaBadge').textContent = prod.CategoriaNombre || 'Sin categoría';
  document.getElementById('prodUnidadBadge').textContent = prod.EsPesable ? 'Pesable (kg)' : (prod.UnidadMedida || 'Unidad');
  
  document.getElementById('prodPrecioVenta').textContent = fmtCLP(prod.PrecioVenta);
  document.getElementById('prodCostoCompra').textContent = fmtCLP(prod.CostoCompra);

  document.getElementById('prodStockActual').textContent = fmtNum(prod.Stock);
  document.getElementById('prodStockUnidad').textContent = prod.EsPesable ? 'kg' : (prod.UnidadMedida || 'u.');

  // Campo de entrada de cantidad física
  const inputFisica = document.getElementById('inputCantidadFisica');
  // Dejarlo listo para tipear
  inputFisica.value = '';
  inputFisica.placeholder = String(prod.Stock);

  calcularDiferenciaEnVivo();

  // Mostrar tarjeta interactiva y ocultar mensaje de espera
  document.getElementById('scannerHelpBox').style.display = 'none';
  document.getElementById('tarjetaProductoActivo').style.display = 'block';

  // Foco inmediato en el campo de cantidad física
  setTimeout(() => {
    inputFisica.focus();
    inputFisica.select();
  }, 50);
}

function cancelarProductoActivo() {
  productoActivo = null;
  document.getElementById('tarjetaProductoActivo').style.display = 'none';
  document.getElementById('scannerHelpBox').style.display = 'block';
  limpiarBuscador();
}

function modificarCantidadFisica(delta) {
  const input = document.getElementById('inputCantidadFisica');
  let val = parseFloat(input.value);
  if (isNaN(val)) {
    val = parseFloat(productoActivo ? productoActivo.Stock : 0);
  }
  val = Math.max(0, val + delta);
  input.value = val;
  calcularDiferenciaEnVivo();
  input.focus();
}

function calcularDiferenciaEnVivo() {
  if (!productoActivo) return;

  const input = document.getElementById('inputCantidadFisica');
  const valStr = input.value.trim();
  const stockSistema = parseFloat(productoActivo.Stock) || 0;
  const costoUnitario = parseFloat(productoActivo.CostoCompra) || 0;

  const valFisica = (valStr === '') ? stockSistema : parseFloat(valStr);
  const dif = Math.round((valFisica - stockSistema) * 1000) / 1000;

  const valorEl = document.getElementById('prodDiferenciaValor');
  const badgeEl = document.getElementById('prodDiferenciaBadge');
  const impactoEl = document.getElementById('prodImpactoTexto');

  if (isNaN(dif) || dif === 0) {
    valorEl.textContent = '0';
    valorEl.style.color = '#94a3b8';
    badgeEl.className = 'badge badge-secondary';
    badgeEl.textContent = 'Sin diferencia';
    impactoEl.textContent = 'Impacto: $0';
    impactoEl.style.color = 'var(--text-muted)';
  } else if (dif > 0) {
    valorEl.textContent = `+${fmtNum(dif)}`;
    valorEl.style.color = '#34d399';
    badgeEl.className = 'badge badge-success';
    badgeEl.textContent = 'Sobrante (+)';
    const impacto = Math.round(dif * costoUnitario);
    impactoEl.textContent = `Impacto en costo: +${fmtCLP(impacto)}`;
    impactoEl.style.color = '#34d399';
  } else {
    valorEl.textContent = fmtNum(dif);
    valorEl.style.color = '#f87171';
    badgeEl.className = 'badge badge-danger';
    badgeEl.textContent = 'Faltante (-)';
    const impacto = Math.round(Math.abs(dif) * costoUnitario);
    impactoEl.textContent = `Pérdida en costo: -${fmtCLP(impacto)}`;
    impactoEl.style.color = '#f87171';
  }
}

/* =====================================================================
 * EJECUTAR AJUSTE INMEDIATO EN EL SERVIDOR
 * ===================================================================== */
async function ejecutarAjusteInmediato(e) {
  if (e) e.preventDefault();
  if (!productoActivo) return;

  const inputFisica = document.getElementById('inputCantidadFisica');
  let valStr = inputFisica.value.trim();
  if (valStr === '') {
    // Si no digitó nada, asumimos el stock sugerido o advertimos
    valStr = inputFisica.placeholder;
  }

  const cantidadFisica = parseFloat(valStr);
  if (isNaN(cantidadFisica) || cantidadFisica < 0) {
    toast('Ingresa una cantidad física válida (0 o superior).', 'warn');
    inputFisica.focus();
    playAlertBeep();
    return;
  }

  const motivo = document.getElementById('selectMotivoAjuste').value;
  const btn = document.getElementById('btnConfirmarAjuste');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Guardando...';

  try {
    const res = await fetch('api/inventario_express.php?action=ajustar_inmediato', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': window.CSRF_TOKEN
      },
      body: JSON.stringify({
        producto_id: productoActivo.ProductoID,
        cantidad_fisica: cantidadFisica,
        motivo: motivo
      })
    });

    const data = await res.json();
    if (!data.success) {
      throw new Error(data.error || 'No se pudo guardar el ajuste');
    }

    // Éxito
    playSuccessBeep();

    if (Number(data.diferencia) === 0) {
      toast(`Stock verificado: "${data.nombre}" continúa en ${fmtNum(data.stock_nuevo)} u. (Sin diferencia).`, 'info');
    } else {
      const signo = (data.diferencia > 0) ? '+' : '';
      toast(`Ajuste registrado: "${data.nombre}" actualizado a ${fmtNum(data.stock_nuevo)} u. (${signo}${fmtNum(data.diferencia)} u.)`, 'success');
    }

    // Agregar a la tabla de sesión
    agregarAjusteASesion(data);

    // Cancelar producto activo y volver a enfocar el buscador
    cancelarProductoActivo();

  } catch (err) {
    console.error(err);
    toast(err.message, 'error');
    playAlertBeep();
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-check"></i> <span>Ajustar Stock Inmediatamente (Enter)</span>';
  }
}

/* =====================================================================
 * GESTIÓN DE LA TABLA Y ESTADÍSTICAS DE LA SESIÓN
 * ===================================================================== */
function agregarAjusteASesion(item) {
  sessionAjustes.unshift(item);
  guardarSesionLocal();
  renderHistorialSesion();
  actualizarMetricas();
}

function renderHistorialSesion() {
  const tbody = document.getElementById('tbodyHistorialSesion');
  const btnImprimir = document.getElementById('btnImprimirSesion');
  const btnLimpiar = document.getElementById('btnLimpiarSesion');

  if (sessionAjustes.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">
          Aún no has realizado ajustes en esta sesión. Escanea un producto para comenzar.
        </td>
      </tr>`;
    if (btnImprimir) btnImprimir.disabled = true;
    if (btnLimpiar) btnLimpiar.disabled = true;
    return;
  }

  if (btnImprimir) btnImprimir.disabled = false;
  if (btnLimpiar) btnLimpiar.disabled = false;

  tbody.innerHTML = sessionAjustes.map((it, idx) => {
    const dif = Number(it.diferencia);
    let badgeDif = '<span class="badge badge-secondary">0</span>';
    if (dif > 0) {
      badgeDif = `<span class="badge badge-success" style="font-size:0.85rem; font-weight:700;">+${fmtNum(dif)}</span>`;
    } else if (dif < 0) {
      badgeDif = `<span class="badge badge-danger" style="font-size:0.85rem; font-weight:700;">${fmtNum(dif)}</span>`;
    }

    const impacto = Number(it.impacto_valorizado) || 0;
    const impactoColor = (impacto > 0) ? '#34d399' : ((impacto < 0) ? '#f87171' : 'var(--text-muted)');
    const impactoTexto = (impacto > 0 ? '+' : '') + fmtCLP(impacto);

    return `
      <tr style="${idx === 0 ? 'background: rgba(56, 189, 248, 0.06);' : ''}">
        <td style="color: var(--text-muted); font-size: 0.8rem;">${escHTML((it.fecha_hora || '').slice(-8))}</td>
        <td><code>${escHTML(it.codigo || 'S/C')}</code></td>
        <td style="font-weight: 600; color: #fff;">${escHTML(it.nombre)}</td>
        <td style="text-align: center; color: var(--text-muted);">${fmtNum(it.stock_anterior)}</td>
        <td style="text-align: center; font-weight: 700; color: #38bdf8; font-size: 1.05rem;">${fmtNum(it.stock_nuevo)}</td>
        <td style="text-align: center;">${badgeDif}</td>
        <td style="text-align: right; color: var(--text-muted);">${fmtCLP(it.costo_unitario)}</td>
        <td style="text-align: right; font-weight: 700; color: ${impactoColor};">${impactoTexto}</td>
        <td style="font-size: 0.82rem; color: var(--text-muted);">
          <div><span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; font-size: 0.72rem; padding: 0.2rem 0.5rem; border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 6px;"><i class="fa-solid fa-bolt"></i> ${escHTML(it.motivo || 'Ajuste Inmediato')}</span></div>
          ${it.ajuste_id ? `<span style="font-size:0.72rem; color:#64748b; margin-top:0.15rem; display:inline-block;">Ajuste #${it.ajuste_id}</span>` : ''}
        </td>
      </tr>
    `;
  }).join('');
}

function actualizarMetricas() {
  let totalItems = sessionAjustes.length;
  let entradas = 0;
  let salidas = 0;
  let impactoNeto = 0;

  sessionAjustes.forEach(it => {
    const dif = Number(it.diferencia) || 0;
    if (dif > 0) entradas += dif;
    else if (dif < 0) salidas += Math.abs(dif);
    impactoNeto += Number(it.impacto_valorizado) || 0;
  });

  document.getElementById('statTotalItems').textContent = totalItems;
  document.getElementById('statEntradas').textContent = `+${fmtNum(entradas)} u.`;
  document.getElementById('statSalidas').textContent = `-${fmtNum(salidas)} u.`;

  const impactoEl = document.getElementById('statImpactoNeto');
  impactoEl.textContent = (impactoNeto > 0 ? '+' : '') + fmtCLP(impactoNeto);
  impactoEl.style.color = (impactoNeto > 0) ? '#34d399' : ((impactoNeto < 0) ? '#f87171' : '#fbbf24');
}

function guardarSesionLocal() {
  try {
    sessionStorage.setItem('inv_express_session', JSON.stringify(sessionAjustes.slice(0, 100)));
  } catch (e) {}
}

function cargarSesionLocal() {
  try {
    const raw = sessionStorage.getItem('inv_express_session');
    if (raw) {
      sessionAjustes = JSON.parse(raw) || [];
      renderHistorialSesion();
      actualizarMetricas();
    }
  } catch (e) {
    sessionAjustes = [];
  }
}

function limpiarHistorialSesion() {
  if (sessionAjustes.length === 0) return;
  if (!confirm('¿Deseas vaciar la tabla de ajustes de esta sesión? (Los ajustes ya quedaron grabados en el sistema y Kardex)')) return;

  sessionAjustes = [];
  try { sessionStorage.removeItem('inv_express_session'); } catch (e) {}
  renderHistorialSesion();
  actualizarMetricas();
  toast('Tabla de sesión reiniciada', 'info');
}

/* =====================================================================
 * IMPRESIÓN DE COMPROBANTE DE SESIÓN EXPRÉS
 * ===================================================================== */
function imprimirResumenSesion() {
  if (sessionAjustes.length === 0) {
    toast('No hay ajustes en la sesión para imprimir', 'warn');
    return;
  }

  const w = window.open('', '_blank', 'width=780,height=800');
  if (!w) {
    alert('Por favor habilita las ventanas emergentes para imprimir.');
    return;
  }

  let totalEntradas = 0;
  let totalSalidas = 0;
  let impactoTotal = 0;

  sessionAjustes.forEach(it => {
    const dif = Number(it.diferencia) || 0;
    if (dif > 0) totalEntradas += dif;
    else if (dif < 0) totalSalidas += Math.abs(dif);
    impactoTotal += Number(it.impacto_valorizado) || 0;
  });

  const filas = sessionAjustes.map(it => `
    <tr>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; font-size:11px;">${escHTML((it.fecha_hora || '').slice(-8))}</td>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; font-family:monospace; font-size:11px;">${escHTML(it.codigo || '-')}</td>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; font-weight:600; font-size:12px;">${escHTML(it.nombre)}</td>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; text-align:center;">${fmtNum(it.stock_anterior)}</td>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; text-align:center; font-weight:700;">${fmtNum(it.stock_nuevo)}</td>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; text-align:center; font-weight:700; color:${it.diferencia > 0 ? 'green' : (it.diferencia < 0 ? 'red' : '#666')}">
        ${it.diferencia > 0 ? '+' : ''}${fmtNum(it.diferencia)}
      </td>
      <td style="padding:4px 6px; border-bottom:1px solid #ddd; text-align:right;">${fmtCLP(it.impacto_valorizado)}</td>
    </tr>
  `).join('');

  w.document.write(`
    <!DOCTYPE html>
    <html>
    <head>
      <meta charset="utf-8">
      <title>Comprobante de Inventario Exprés</title>
      <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; margin: 20px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 4px 0; }
        .meta { font-size: 12px; color: #666; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 10px; }
        th { background: #f1f5f9; padding: 6px; text-align: left; border-bottom: 2px solid #cbd5e1; font-size: 11px; }
        .resumen { margin-top: 18px; padding: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 13px; }
        @media print { button { display: none; } }
      </style>
    </head>
    <body>
      <div style="display:flex; justify-content:space-between; align-items:center;">
        <div>
          <h1>Comprobante de Conteo - Inventario Exprés</h1>
          <div class="meta">Fecha de emisión: ${new Date().toLocaleString('es-CL')}</div>
        </div>
        <button onclick="window.print()" style="padding:8px 16px; background:#0284c7; color:#fff; border:none; border-radius:4px; font-weight:bold; cursor:pointer;">
          Imprimir Comprobante
        </button>
      </div>

      <div class="resumen">
        <strong>Total SKUs Ajustados:</strong> ${sessionAjustes.length} &nbsp;|&nbsp;
        <strong>Sobrantes (+):</strong> +${fmtNum(totalEntradas)} u. &nbsp;|&nbsp;
        <strong>Faltantes (-):</strong> -${fmtNum(totalSalidas)} u. &nbsp;|&nbsp;
        <strong>Impacto Económico Neto:</strong> ${(impactoTotal > 0 ? '+' : '') + fmtCLP(impactoTotal)}
      </div>

      <table>
        <thead>
          <tr>
            <th>Hora</th>
            <th>Código</th>
            <th>Producto</th>
            <th style="text-align:center;">Stock Ant.</th>
            <th style="text-align:center;">Físico</th>
            <th style="text-align:center;">Diferencia</th>
            <th style="text-align:right;">Impacto Costo</th>
          </tr>
        </thead>
        <tbody>
          ${filas}
        </tbody>
      </table>
    </body>
    </html>
  `);
  w.document.close();
}
