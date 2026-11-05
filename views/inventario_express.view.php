<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
  <div>
    <h1 class="page-title" style="display: flex; align-items: center; gap: 0.6rem; margin: 0; font-size: 1.6rem;">
      <i class="fa-solid fa-bolt" style="color: #f59e0b;"></i> Inventario Exprés
      <span class="badge badge-success" style="font-size: 0.75rem; vertical-align: middle; background: rgba(16, 185, 129, 0.2); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.4);">Ajuste Inmediato</span>
    </h1>
    <p style="color: var(--text-muted); font-size: 0.88rem; margin: 0.25rem 0 0 0;">
      Conteo rápido producto a producto. Escanea el código, digita el stock real y se ajusta al instante en base de datos y Kardex.
    </p>
  </div>
  <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
    <a href="inventario.php" class="btn btn-secondary" style="font-size: 0.85rem;">
      <i class="fa-solid fa-clipboard-list"></i> Toma Tradicional
    </a>
    <a href="kardex.php" class="btn btn-secondary" style="font-size: 0.85rem;">
      <i class="fa-solid fa-arrow-right-arrow-left"></i> Ver Kardex
    </a>
  </div>
</div>

<!-- Barra de Estadísticas de la Sesión Actual -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
  
  <div style="background: var(--card-bg); border: 1px solid var(--border-dark); border-radius: 14px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 1rem; box-shadow: var(--shadow-sm);">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(59, 130, 246, 0.15); color: #60a5fa; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
      <i class="fa-solid fa-boxes-stacked"></i>
    </div>
    <div>
      <div style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase;">Ajustados en Sesión</div>
      <div id="statTotalItems" style="font-size: 1.45rem; font-weight: 700; color: #fff;">0</div>
    </div>
  </div>

  <div style="background: var(--card-bg); border: 1px solid var(--border-dark); border-radius: 14px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 1rem; box-shadow: var(--shadow-sm);">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(16, 185, 129, 0.15); color: #34d399; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
      <i class="fa-solid fa-arrow-trend-up"></i>
    </div>
    <div>
      <div style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase;">Sobrantes (Entrada)</div>
      <div id="statEntradas" style="font-size: 1.45rem; font-weight: 700; color: #34d399;">0 u.</div>
    </div>
  </div>

  <div style="background: var(--card-bg); border: 1px solid var(--border-dark); border-radius: 14px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 1rem; box-shadow: var(--shadow-sm);">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(239, 68, 68, 0.15); color: #f87171; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
      <i class="fa-solid fa-arrow-trend-down"></i>
    </div>
    <div>
      <div style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase;">Faltantes (Salida)</div>
      <div id="statSalidas" style="font-size: 1.45rem; font-weight: 700; color: #f87171;">0 u.</div>
    </div>
  </div>

  <div style="background: var(--card-bg); border: 1px solid var(--border-dark); border-radius: 14px; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 1rem; box-shadow: var(--shadow-sm);">
    <div style="width: 44px; height: 44px; border-radius: 10px; background: rgba(245, 158, 11, 0.15); color: #fbbf24; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
      <i class="fa-solid fa-scale-balanced"></i>
    </div>
    <div>
      <div style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase;">Impacto Económico</div>
      <div id="statImpactoNeto" style="font-size: 1.35rem; font-weight: 700; color: #fbbf24;">$0</div>
    </div>
  </div>

</div>

<!-- Panel de Escaneo y Ajuste Rápido -->
<div style="background: var(--card-bg); border: 1px solid var(--border-dark); border-radius: 16px; padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: var(--shadow-md);">
  
  <!-- Buscador Principal con Escáner -->
  <div style="position: relative; margin-bottom: 1.25rem;">
    <label for="scanInput" style="display: flex; align-items: center; justify-content: space-between; font-size: 0.82rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; margin-bottom: 0.4rem;">
      <span><i class="fa-solid fa-barcode" style="color: #f59e0b;"></i> Escáner de Código de Barras / Búsqueda</span>
      <span style="font-weight: normal; text-transform: none; color: #94a3b8; font-size: 0.75rem;">Atajo: Presiona <code>ESC</code> para limpiar o reenfocar</span>
    </label>
    <div style="position: relative;">
      <i class="fa-solid fa-barcode" style="position: absolute; left: 1.15rem; top: 50%; transform: translateY(-50%); font-size: 1.35rem; color: #f59e0b;"></i>
      <input type="text" id="scanInput" class="form-control" 
             placeholder="Escanear código de barras con la pistola o escribir nombre del producto (Enter)..." 
             style="height: 54px; padding-left: 3.3rem; padding-right: 2.8rem; font-size: 1.05rem; font-weight: 600; border-radius: 12px; border: 2px solid rgba(245, 158, 11, 0.45); background: rgba(15, 23, 42, 0.5);" 
             autofocus autocomplete="off">
      <button type="button" id="btnLimpiarScan" onclick="limpiarBuscador()" style="display: none; position: absolute; right: 0.85rem; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-muted); cursor: pointer; font-size: 1.1rem; padding: 0.4rem;">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
    <!-- Dropdown de resultados predictivos -->
    <div id="searchDropdown" style="display: none; position: absolute; top: 78px; left: 0; right: 0; background: var(--card-bg); border: 1px solid var(--border-dark); border-radius: 12px; max-height: 280px; overflow-y: auto; z-index: 50; box-shadow: var(--shadow-lg);"></div>
  </div>

  <!-- Tarjeta de Producto Activo para Ajuste Inmediato -->
  <div id="tarjetaProductoActivo" style="display: none; border: 2px solid #38bdf8; background: rgba(56, 189, 248, 0.04); border-radius: 14px; padding: 1.35rem; animation: fadeIn 0.2s ease-in-out;">
    
    <!-- Encabezado del Producto -->
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.75rem; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 0.85rem; margin-bottom: 1rem;">
      <div>
        <div style="display: flex; align-items: center; gap: 0.6rem; margin-bottom: 0.25rem;">
          <span id="prodCodigoBadge" class="badge badge-secondary" style="font-family: monospace; font-size: 0.85rem; background: rgba(255,255,255,0.1);">780123456789</span>
          <span id="prodCategoriaBadge" class="badge" style="background: rgba(129, 140, 248, 0.2); color: #818cf8; font-size: 0.78rem;">Abarrotes</span>
          <span id="prodUnidadBadge" class="badge" style="background: rgba(52, 211, 153, 0.15); color: #34d399; font-size: 0.78rem;">Unidad</span>
        </div>
        <h2 id="prodNombre" style="font-size: 1.35rem; font-weight: 700; color: #fff; margin: 0 0 0.2rem 0;">Nombre del Producto</h2>
        <div id="prodPreciosInfo" style="font-size: 0.85rem; color: var(--text-muted);">
          Precio Venta: <strong id="prodPrecioVenta" style="color: #38bdf8;">$0</strong> | Costo Compra: <strong id="prodCostoCompra" style="color: #94a3b8;">$0</strong>
        </div>
      </div>
      <button type="button" onclick="cancelarProductoActivo()" class="btn btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.82rem;">
        <i class="fa-solid fa-xmark"></i> Omitir (Esc)
      </button>
    </div>

    <!-- Formulario de Ajuste Rápido -->
    <form id="formAjusteInmediato" onsubmit="ejecutarAjusteInmediato(event)">
      <input type="hidden" id="prodIdActivo" value="0">
      
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1.25rem; align-items: center; margin-bottom: 1.25rem;">
        
        <!-- Stock Actual en Sistema -->
        <div style="background: rgba(15, 23, 42, 0.4); border: 1px solid var(--border-dark); border-radius: 10px; padding: 0.85rem 1rem;">
          <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; display: block; margin-bottom: 0.25rem;">
            Stock en Sistema
          </label>
          <div style="display: flex; align-items: baseline; gap: 0.4rem;">
            <span id="prodStockActual" style="font-size: 1.8rem; font-weight: 800; color: #94a3b8;">0</span>
            <span id="prodStockUnidad" style="font-size: 0.85rem; color: var(--text-muted);">u.</span>
          </div>
          <div style="font-size: 0.75rem; color: #64748b;">Leído en tiempo real</div>
        </div>

        <!-- Entrada de Stock Físico Real -->
        <div style="background: rgba(56, 189, 248, 0.08); border: 2px solid #0284c7; border-radius: 12px; padding: 0.85rem 1rem;">
          <label for="inputCantidadFisica" style="font-size: 0.8rem; color: #38bdf8; font-weight: 800; text-transform: uppercase; display: block; margin-bottom: 0.25rem;">
            <i class="fa-solid fa-hand-pointer"></i> Stock Físico Real *
          </label>
          <div style="display: flex; align-items: center; gap: 0.5rem;">
            <input type="number" step="any" min="0" id="inputCantidadFisica" class="form-control" 
                   style="height: 48px; font-size: 1.6rem; font-weight: 800; text-align: center; color: #fff; background: rgba(15, 23, 42, 0.8); border: 2px solid #38bdf8; border-radius: 8px;"
                   oninput="calcularDiferenciaEnVivo()" required autocomplete="off">
            <div style="display: flex; flex-direction: column; gap: 3px;">
              <button type="button" onclick="modificarCantidadFisica(1)" class="btn btn-secondary" style="padding: 0.2rem 0.5rem; font-size: 0.8rem; line-height: 1;" title="+1"><i class="fa-solid fa-plus"></i></button>
              <button type="button" onclick="modificarCantidadFisica(-1)" class="btn btn-secondary" style="padding: 0.2rem 0.5rem; font-size: 0.8rem; line-height: 1;" title="-1"><i class="fa-solid fa-minus"></i></button>
            </div>
          </div>
        </div>

        <!-- Diferencia Resultante e Impacto -->
        <div style="background: rgba(15, 23, 42, 0.4); border: 1px solid var(--border-dark); border-radius: 10px; padding: 0.85rem 1rem;">
          <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; display: block; margin-bottom: 0.25rem;">
            Diferencia a Ajustar
          </label>
          <div id="boxDiferencia" style="display: flex; align-items: baseline; gap: 0.4rem;">
            <span id="prodDiferenciaValor" style="font-size: 1.8rem; font-weight: 800; color: #94a3b8;">0</span>
            <span id="prodDiferenciaBadge" class="badge badge-secondary" style="font-size: 0.75rem;">Sin cambio</span>
          </div>
          <div id="prodImpactoTexto" style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.2rem;">Impacto: $0</div>
        </div>

        <!-- Motivo del Ajuste (Fijo: Ajuste Inmediato) -->
        <div style="background: rgba(15, 23, 42, 0.4); border: 1px solid var(--border-dark); border-radius: 10px; padding: 0.85rem 1rem;">
          <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; display: block; margin-bottom: 0.25rem;">
            Tipo de Movimiento
          </label>
          <div style="display: flex; align-items: center; gap: 0.5rem; height: 38px;">
            <span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; font-size: 0.88rem; font-weight: 700; border: 1px solid rgba(245, 158, 11, 0.35); padding: 0.4rem 0.75rem; border-radius: 8px;">
              <i class="fa-solid fa-bolt"></i> Ajuste Inmediato
            </span>
          </div>
          <input type="hidden" id="selectMotivoAjuste" value="Ajuste Inmediato">
        </div>

      </div>

      <!-- Barra de Botones de Confirmación -->
      <div style="display: flex; justify-content: flex-end; align-items: center; gap: 0.85rem; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 1rem;">
        <button type="button" onclick="cancelarProductoActivo()" class="btn btn-secondary" style="height: 46px; padding: 0 1.25rem;">
          Cancelar (Esc)
        </button>
        <button type="submit" id="btnConfirmarAjuste" class="btn btn-success" style="height: 46px; padding: 0 1.75rem; font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.6rem; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.4);">
          <i class="fa-solid fa-check"></i>
          <span>Ajustar Stock Inmediatamente (Enter)</span>
        </button>
      </div>

    </form>
  </div>

  <!-- Mensaje de estado inicial cuando no hay producto seleccionado -->
  <div id="scannerHelpBox" style="text-align: center; padding: 1.75rem 1rem; color: var(--text-muted);">
    <i class="fa-solid fa-barcode" style="font-size: 2.2rem; color: rgba(245, 158, 11, 0.6); margin-bottom: 0.6rem;"></i>
    <div style="font-size: 0.95rem; font-weight: 600; color: #cbd5e1;">Listo para escanear con la pistola o buscar por teclado</div>
    <div style="font-size: 0.82rem; margin-top: 0.25rem;">Al leer el código, el cursor irá directo al campo de cantidad para que digites el número y pulses Enter.</div>
  </div>

</div>

<!-- Tabla de Historial de Ajustes Realizados en esta Sesión -->
<div class="table-card">
  <div class="table-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
    <div>
      <h2 style="font-size: 1.1rem; font-weight: 700; display: flex; align-items: center; gap: 0.5rem; margin: 0;">
        <i class="fa-solid fa-clock-rotate-left" style="color: #818cf8;"></i> Ajustes Realizados en esta Sesión
      </h2>
      <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0.15rem 0 0 0;">
        Registro cronológico de los ajustes procesados en tiempo real (los más recientes arriba).
      </p>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center;">
      <button type="button" onclick="imprimirResumenSesion()" id="btnImprimirSesion" class="btn btn-secondary" style="padding: 0.35rem 0.85rem; font-size: 0.82rem;" disabled>
        <i class="fa-solid fa-print"></i> Imprimir Comprobante
      </button>
      <button type="button" onclick="limpiarHistorialSesion()" id="btnLimpiarSesion" class="btn btn-secondary" style="padding: 0.35rem 0.85rem; font-size: 0.82rem;" disabled>
        <i class="fa-solid fa-trash-can"></i> Limpiar Tabla
      </button>
    </div>
  </div>

  <table class="table">
    <thead>
      <tr>
        <th style="width: 85px;">Hora</th>
        <th>Código</th>
        <th>Producto</th>
        <th style="text-align: center;">Stock Anterior</th>
        <th style="text-align: center; color: #38bdf8;">Stock Físico (Nuevo)</th>
        <th style="text-align: center;">Diferencia</th>
        <th style="text-align: right;">Costo Unit.</th>
        <th style="text-align: right;">Impacto ($)</th>
        <th>Motivo / Ref</th>
      </tr>
    </thead>
    <tbody id="tbodyHistorialSesion">
      <tr>
        <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">
          Aún no has realizado ajustes en esta sesión. Escanea un producto para comenzar.
        </td>
      </tr>
    </tbody>
  </table>
</div>

<script>
  window.CSRF_TOKEN = window.CSRF_TOKEN || document.querySelector('meta[name="csrf-token"]').content;
</script>
<script src="assets/js/inventario_express.js?v=<?= APP_VERSION ?>"></script>
