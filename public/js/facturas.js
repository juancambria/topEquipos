(() => {
  'use strict';

  if (window.__facturasScriptLoaded) return;
  window.__facturasScriptLoaded = true;

  const state = {
    equiposPendientes: [],
    altasPendientes: [],
    indiceEquipoActual: 0,
    indiceAltaActual: 0,
    creandoEquipo: false,
    creandoAlta: false,
    datosEquipoAnterior: null,
    datosAltaAnterior: null,
    renglonPendienteActualIndex: null,
    confirmFilaPendiente: null,
    filaVinculoEquipo: null,
    filaVinculoSucursal: null,
    equiposVinculoRequestId: 0,
    equipoVinculoSeleccionado: null,
    ubicacionesVinculoRequestId: 0,
    ubicacionVinculoSeleccionada: null,
    sectorVinculoSeleccionado: null,
    selectedFacturaId: null,
    pdfsLocalesCola: [],
    pdfsLocalesUrls: [],
    pdfsServidorEnModal: [],
    facturaIdParaPdfsServidor: null,
    numeroFacturaParaPdfsServidor: null,
    facturaCotizacionDolarGuardada: null,
    facturaTotalUsdGuardado: null,
    cargandoDetallesFactura: false,
  };

  const FACTURA_MAX_PDFS = 5;
  const FACTURA_MAX_PDF_BYTES = 16 * 1024 * 1024;
  const FACTURA_ROW_SELECTOR = '#tablaFacturas tbody tr[data-id]';
  const FACTURA_SELECTION_KEY = `crud-selection::${window.location.pathname}::${FACTURA_ROW_SELECTOR}`;
  const FACTURA_PENDING_NUMERO_KEY = `crud-pending-created::${window.location.pathname}::factura-numero`;
  const estadoDetectorRenglones = new WeakMap();

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const toast = (msg, type = 'info') => {
    if (typeof window.mostrarToast === 'function') window.mostrarToast(msg, type);
    else console.log(`[${type}] ${msg}`);
  };

  const csrfToken = () => CrudCommon.getCsrfToken();

  const toNum = (value) => {
    const n = typeof window.parseMoneyInput === 'function'
      ? window.parseMoneyInput(value)
      : parseFloat(value);
    return Number.isFinite(n) ? n : 0;
  };

  const formatMoney = (n) => (Number.isFinite(n) ? n : 0).toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

  const toDateSafe = (iso) => {
    if (!iso) return null;
    const d = new Date(`${iso}T00:00:00`);
    return Number.isNaN(d.getTime()) ? null : d;
  };

  const formatDateAr = (iso) => {
    const d = toDateSafe(iso);
    return d ? d.toLocaleDateString('es-AR') : '—';
  };

  function persistFacturaSelection(id) {
    try {
      if (!id) {
        sessionStorage.removeItem(FACTURA_SELECTION_KEY);
        return;
      }
      sessionStorage.setItem(FACTURA_SELECTION_KEY, String(id));
    } catch (_) {}
  }

  function readPersistedFacturaId() {
    try {
      return sessionStorage.getItem(FACTURA_SELECTION_KEY) || '';
    } catch (_) {
      return '';
    }
  }

  function savePendingFacturaNumero(numero) {
    try {
      const val = String(numero || '').trim();
      if (!val) {
        sessionStorage.removeItem(FACTURA_PENDING_NUMERO_KEY);
        return;
      }
      sessionStorage.setItem(FACTURA_PENDING_NUMERO_KEY, val);
    } catch (_) {}
  }

  function applyPendingFacturaNumeroSelection() {
    let numero = '';
    try {
      numero = (sessionStorage.getItem(FACTURA_PENDING_NUMERO_KEY) || '').trim();
    } catch (_) {
      numero = '';
    }
    if (!numero) return null;

    const row = $$(FACTURA_ROW_SELECTOR).find((it) => String(it.dataset.numero || '').trim() === numero) || null;
    try { sessionStorage.removeItem(FACTURA_PENDING_NUMERO_KEY); } catch (_) {}
    return row || null;
  }

  function formatPrecioEquipoPanel(v) {
    if (v === '' || v == null) return '—';
    const n = typeof window.parseMoneyInput === 'function'
      ? window.parseMoneyInput(v)
      : Number(String(v).replace(',', '.'));
    if (!Number.isFinite(n)) return String(v);
    return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function refreshEquipoFacturaPanelLateral() {
    const num = document.getElementById('equipoFacturaNumeroFactura')?.value?.trim() || '';
    const fecha = document.getElementById('fecha')?.value?.trim() || '';
    const equipoActual = state.equiposPendientes[state.indiceEquipoActual] || null;
    const precioFacturaEquipo = Number(equipoActual?.precioPorEquipo);
    const precioEquipoTxt = Number.isFinite(precioFacturaEquipo) && precioFacturaEquipo > 0
      ? precioFacturaEquipo
      : (document.getElementById('equipoFacturaPrecio')?.value?.trim() || '');
    const provSel = document.getElementById('equipoFacturaIdProveedor');
    let provText = '—';
    if (provSel && provSel.selectedIndex >= 0) {
      provText = (provSel.options[provSel.selectedIndex].text || '').trim() || '—';
    }
    const provId = provSel?.value?.trim() || '';
    if (provId && provText !== '—') {
      provText = `${provId} - ${provText}`;
    }
    if (provText === '—' || provText === '— Sin especificar —' || /^Sin especificar/i.test(provText)) {
      provText = '—';
    }
    const elF = document.getElementById('equipoFacturaPanelFecha');
    const elP = document.getElementById('equipoFacturaPanelPrecio');
    const elPr = document.getElementById('equipoFacturaPanelProveedor');
    const elN = document.getElementById('equipoFacturaPanelNumero');
    if (elF) elF.textContent = fecha ? formatDateAr(fecha) : '—';
    if (elP) elP.textContent = formatPrecioEquipoPanel(precioEquipoTxt);
    if (elPr) elPr.textContent = provText;
    if (elN) elN.textContent = num || '—';
  }

  function parseJsonObjectSafe(raw) {
    if (!raw) return {};
    try {
      const parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (_e) {
      return {};
    }
  }

  function getRutaAtributosTipoFactura(idTipo) {
    const modal = document.getElementById('modalEquipoFactura');
    const template = modal?.dataset?.routeAtributosTipo || '/equipos/tipos/__ID__/atributos';
    return String(template).replace('__ID__', String(idTipo));
  }

  function abrirGestionAtributosDesdeFactura() {
    const tipo = document.getElementById('equipoFacturaIdTipo');
    if (!tipo?.value) {
      toast('Seleccioná primero un tipo para crear atributos', 'warning');
      return;
    }
    window.abrirModalAtributoEquipoFactura();
  }

  function getRutaCrearAtributoFactura(idTipo) {
    const modal = document.getElementById('modalEquipoFactura');
    const template = modal?.dataset?.routeCrearAtributoTipo || '/atributos-tipos-equipos/tipos/__TIPO__/atributos/crear';
    return String(template).replace('__TIPO__', String(idTipo));
  }

  function getRutaCrearOpcionFactura(idTipo, idAtributo) {
    const modal = document.getElementById('modalEquipoFactura');
    const template = modal?.dataset?.routeCrearOpcionAtributo || '/atributos-tipos-equipos/tipos/__TIPO__/atributos/__ATTR__/opciones/crear';
    return String(template)
      .replace('__TIPO__', String(idTipo))
      .replace('__ATTR__', String(idAtributo));
  }

  function cerrarModalAuxFactura(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove('show');
    modal.classList.add('modal-oculto');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');

    const modalEquipoFactura = document.getElementById('modalEquipoFactura');
    if (window.__overlayEquipoFacturaOculto && modalEquipoFactura) {
      modalEquipoFactura.style.display = 'flex';
      modalEquipoFactura.classList.add('show');
      modalEquipoFactura.classList.remove('modal-oculto');
      modalEquipoFactura.setAttribute('aria-hidden', 'false');
      window.__overlayEquipoFacturaOculto = false;
    }
  }

  function bindStrictTabTrapFactura(modal) {
    if (!modal || modal.dataset.strictTrapBound === '1') return;
    modal.dataset.strictTrapBound = '1';
    modal.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const focusables = Array.from(modal.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      )).filter((el) => {
        const st = window.getComputedStyle(el);
        return st.display !== 'none' && st.visibility !== 'hidden' && el.getClientRects().length > 0;
      });
      if (!focusables.length) return;
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
        return;
      }
      if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }, true);
  }

  window.cerrarModalAtributoEquipoFactura = function() {
    const form = document.getElementById('formAtributoEquipoFactura');
    if (form) form.reset();
    cerrarModalAuxFactura('modalAtributoEquipoFactura');
  };

  window.cerrarModalOpcionAtributoEquipoFactura = function() {
    const form = document.getElementById('formOpcionAtributoEquipoFactura');
    if (form) form.reset();
    cerrarModalAuxFactura('modalOpcionAtributoEquipoFactura');
  };

  window.abrirModalAtributoEquipoFactura = function() {
    const modal = document.getElementById('modalAtributoEquipoFactura');
    const input = document.getElementById('equipoFacturaNuevoAtributoNombre');
    if (!modal) return;
    window.__overlayEquipoFacturaOculto = false;

    modal.classList.add('show');
    modal.classList.remove('modal-oculto');
    modal.style.display = 'flex';
    modal.style.zIndex = '130000';
    modal.setAttribute('aria-hidden', 'false');
    if (input) input.value = '';
    if (typeof window.__refocusModal === 'function') {
      window.__refocusModal(modal);
    }
    if (typeof window.__scheduleModalFooterAccents === 'function') {
      window.__scheduleModalFooterAccents();
    }
    if (input) {
      setTimeout(() => {
        input.focus();
        input.select();
      }, 10);
    }
  };

  window.abrirModalOpcionAtributoEquipoFactura = function(idAtributo, nombreAtributo) {
    const modal = document.getElementById('modalOpcionAtributoEquipoFactura');
    const titulo = document.getElementById('modalOpcionAtributoEquipoFacturaTitulo');
    const inputId = document.getElementById('equipoFacturaOpcionAtributoId');
    const inputNombre = document.getElementById('equipoFacturaOpcionAtributoNombre');
    const inputValor = document.getElementById('equipoFacturaNuevaOpcionAtributoValor');
    if (!modal) return;
    window.__overlayEquipoFacturaOculto = false;

    if (inputId) inputId.value = String(idAtributo || '');
    if (inputNombre) inputNombre.value = String(nombreAtributo || '');
    if (titulo) {
      const nombreLimpio = String(nombreAtributo || '').trim();
      titulo.textContent = nombreLimpio
        ? `Nuevo valor para "${nombreLimpio}"`
        : 'Nuevo valor para atributo';
    }
    if (inputValor) inputValor.value = '';
    modal.classList.add('show');
    modal.classList.remove('modal-oculto');
    modal.style.display = 'flex';
    modal.style.zIndex = '130000';
    modal.setAttribute('aria-hidden', 'false');
    if (typeof window.__refocusModal === 'function') {
      window.__refocusModal(modal);
    }
    if (typeof window.__scheduleModalFooterAccents === 'function') {
      window.__scheduleModalFooterAccents();
    }
  };

  function snapshotAtributosEquipoFactura() {
    const container = document.getElementById('equipoFacturaAtributosContainer');
    if (!container) return {};
    const out = {};
    container.querySelectorAll('select[data-atributo-id]').forEach((sel) => {
      const id = String(sel.dataset.atributoId || '').trim();
      const val = String(sel.value || '').trim();
      if (id && val) out[id] = val;
    });
    return out;
  }

  function renderAtributosEquipoFactura(atributos, valoresIniciales) {
    const block = document.getElementById('equipoFacturaAtributosBlock');
    const container = document.getElementById('equipoFacturaAtributosContainer');
    if (!block || !container) return;

    const list = Array.isArray(atributos) ? atributos : [];
    const tipoActual = String(document.getElementById('equipoFacturaIdTipo')?.value || '').trim();
    if (!list.length) {
      block.hidden = !tipoActual;
      container.innerHTML = '';
      return;
    }

    block.hidden = false;
    container.innerHTML = '';
    const valores = valoresIniciales && typeof valoresIniciales === 'object' ? valoresIniciales : {};

    list.forEach((attr) => {
      const row = document.createElement('div');
      row.className = 'equipo-atributo-item';

      const label = document.createElement('div');
      label.className = 'equipo-atributo-label';
      label.textContent = String(attr.nombre || ('Atributo #' + attr.idAtributo));

      const btnOpcion = document.createElement('button');
      btnOpcion.type = 'button';
      btnOpcion.className = 'btn btn-agregar-entidad equipo-atributo-add-opcion';
      btnOpcion.textContent = '+';
      btnOpcion.title = 'Crear opción para este atributo';
      btnOpcion.addEventListener('click', () => {
        window.abrirModalOpcionAtributoEquipoFactura(attr.idAtributo, attr.nombre || ('Atributo #' + attr.idAtributo));
      });

      const select = document.createElement('select');
      select.className = 'form-control';
      select.name = 'atributo_valores[' + String(attr.idAtributo) + ']';
      select.dataset.atributoId = String(attr.idAtributo);

      const empty = document.createElement('option');
      empty.value = '';
      empty.textContent = '— Seleccionar opción —';
      select.appendChild(empty);

      const opciones = Array.isArray(attr.opciones) ? attr.opciones : [];
      opciones.forEach((op) => {
        const option = document.createElement('option');
        option.value = String(op);
        option.textContent = String(op);
        select.appendChild(option);
      });

      const preset = valores[String(attr.idAtributo)] || '';
      if (preset) select.value = String(preset);

      const controlRow = document.createElement('div');
      controlRow.className = 'equipo-atributo-control-row';
      controlRow.appendChild(select);
      controlRow.appendChild(btnOpcion);

      row.appendChild(label);
      row.appendChild(controlRow);
      container.appendChild(row);
    });
  }

  function cargarAtributosFacturaPorTipo(idTipo, valoresIniciales = {}) {
    if (!idTipo) {
      renderAtributosEquipoFactura([], {});
      return Promise.resolve();
    }
    return fetch(getRutaAtributosTipoFactura(idTipo), {
      headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
    })
      .then((response) => response.json())
      .then((data) => {
        if (!data || !data.success) {
          renderAtributosEquipoFactura([], {});
          return;
        }
        renderAtributosEquipoFactura(data.atributos || [], valoresIniciales || {});
      })
      .catch(() => {
        renderAtributosEquipoFactura([], {});
      });
  }

  function resetImagenEquipoFactura() {
    const input = document.getElementById('equipoFacturaImagen');
    const preview = document.getElementById('previewImagenFactura');
    const img = document.getElementById('previewImgTagFactura');
    const ph = document.getElementById('previewPlaceholderFactura');
    const btn = document.getElementById('btnEliminarImagenFactura');
    if (input) input.value = '';
    if (img) img.src = '';
    if (preview) preview.classList.remove('has-image');
    if (ph) ph.style.display = '';
    if (btn) btn.style.display = 'none';
  }

  function initImagenPreviewEquipoFactura() {
    const input = document.getElementById('equipoFacturaImagen');
    const preview = document.getElementById('previewImagenFactura');
    const img = document.getElementById('previewImgTagFactura');
    const ph = document.getElementById('previewPlaceholderFactura');
    const btn = document.getElementById('btnEliminarImagenFactura');
    if (!input || !preview || input.dataset.facturaPreviewBound === '1') return;
    input.dataset.facturaPreviewBound = '1';
    const showFile = (file) => {
      if (!file || !file.type.startsWith('image/')) return;
      const rd = new FileReader();
      rd.onload = () => {
        if (img) img.src = rd.result;
        preview.classList.add('has-image');
        if (ph) ph.style.display = 'none';
        if (btn) btn.style.display = 'flex';
      };
      rd.readAsDataURL(file);
    };
    input.addEventListener('change', function () {
      showFile(this.files && this.files[0]);
    });
    preview.addEventListener('click', () => input.click());
    if (btn) {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        resetImagenEquipoFactura();
      });
    }
  }

  function formatBytesFacturaPdf(n) {
    const num = typeof n === 'number' ? n : parseInt(n, 10);
    if (!Number.isFinite(num) || num <= 0) return '';
    const u = ['B', 'KB', 'MB', 'GB'];
    let v = num;
    let i = 0;
    while (v >= 1024 && i < u.length - 1) {
      v /= 1024;
      i += 1;
    }
    return `(${v < 10 && i > 0 ? v.toFixed(1) : Math.round(v)} ${u[i]})`;
  }

  function formatBytesFacturaPdfSinParentesis(n) {
    const s = formatBytesFacturaPdf(n);
    return s.replace(/^\(/, '').replace(/\)$/, '');
  }

  /** Último segmento de URL alineado con FacturaController::slugNombrePdfParaUrl (título de pestaña). */
  function slugNombrePdfParaUrlFactura(nombreOriginal, numeroFactura, idPdf) {
    const numRaw =
      numeroFactura != null && String(numeroFactura).trim() !== '' ? String(numeroFactura).trim() : '';
    const numSlug = numRaw !== '' ? numRaw.replace(/[^\w.-]+/gu, '-') : 'sin-numero';
    const fallback = `Factura-${numSlug}-${idPdf}.pdf`;
    if (!nombreOriginal || !/\.pdf$/i.test(String(nombreOriginal))) return fallback;
    let base = String(nombreOriginal)
      .trim()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '');
    base = base.replace(/\s+/g, '_').replace(/[^a-zA-Z0-9._-]/g, '');
    if (base.length < 5 || !/\.pdf$/i.test(base)) return fallback;
    const nombreSinExtension = base.replace(/\.pdf$/i, '');
    return `${nombreSinExtension.slice(0, 116)}.pdf`;
  }

  async function abrirVistaPreviaPdfDesdeArchivoLocal(file, anchor) {
    if (!file || !esPdfValidoArchivo(file)) {
      toast('Archivo PDF no válido', 'error');
      return;
    }
    if (anchor?.dataset?.pdfPreviewLoading === '1') return;

    const previewWin = window.open('about:blank', '_blank');
    if (!previewWin) {
      toast('Permita ventanas emergentes para ver el PDF', 'warning');
      return;
    }

    try {
      if (anchor) anchor.dataset.pdfPreviewLoading = '1';

      const fd = new FormData();
      fd.append('pdf', file, file.name || 'documento.pdf');
      const num = ($('#numero')?.value || '').trim();
      if (num) fd.append('numero_factura', num);

      /** Sin Accept: application/json para que extensiones del navegador no alteren el FormData */
      const r = await fetch('/facturas/pdfs/vista-previa', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken(),
        },
        credentials: 'same-origin',
        body: fd,
      });

      const rawText = await r.text();
      let data = null;
      if (rawText.trim()) {
        try {
          data = JSON.parse(rawText);
        } catch (_) {
          /* ignore */
        }
      }

      if (!r.ok) {
        const msg =
          (data && typeof data.message === 'string' && data.message) ||
          (Array.isArray(data?.errors?.pdf) && data.errors.pdf[0] ? String(data.errors.pdf[0]) : '') ||
          `Error ${r.status}`;
        throw new Error(msg);
      }

      if (!data?.url) throw new Error('Respuesta inválida del servidor');

      previewWin.location.href = data.url;
    } catch (e) {
      try {
        previewWin.close();
      } catch (_) {
        /* ignore */
      }
      toast(`No se pudo abrir la vista previa: ${e.message}`, 'error');
    } finally {
      if (anchor) delete anchor.dataset.pdfPreviewLoading;
    }
  }

  function renderAdjuntosExistentesFactura(pdfs, facturaId, numeroFactura) {
    const idNum = Number(facturaId);
    if (!Number.isFinite(idNum) || !Array.isArray(pdfs) || pdfs.length === 0) {
      state.pdfsServidorEnModal = [];
      state.facturaIdParaPdfsServidor = null;
      state.numeroFacturaParaPdfsServidor = null;
    } else {
      state.pdfsServidorEnModal = pdfs.map((p) => ({
        idFacturaPdf: p.idFacturaPdf,
        nombre_original: p.nombre_original,
        tamano_bytes: p.tamano_bytes,
      }));
      state.facturaIdParaPdfsServidor = idNum;
      state.numeroFacturaParaPdfsServidor =
        numeroFactura != null && String(numeroFactura).trim() !== ''
          ? String(numeroFactura).trim()
          : null;
    }
    pintarMosaicoPdfsFacturaModal();
  }

  async function eliminarAdjuntoPdfFactura(facturaId, pdfId) {
    const ok = await confirmarAccion({
      titulo: 'Quitar PDF',
      texto: '¿Eliminar este archivo adjunto de la factura?',
      textoAceptar: 'Eliminar',
      textoCancelar: 'Cancelar',
      peligro: true,
    });

    if (!ok) return;

    try {
      const r = await fetch(`/facturas/${facturaId}/pdfs/${pdfId}`, {
        method: 'DELETE',
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }),
      });
      const data = r.headers.get('content-type')?.includes('application/json') ? await r.json() : null;
      if (!r.ok && !data?.success) {
        throw new Error(`Error ${r.status}`);
      }

      toast('Adjunto eliminado', 'success');
      state.pdfsServidorEnModal = state.pdfsServidorEnModal.filter(
        (x) => Number(x.idFacturaPdf) !== Number(pdfId),
      );
      pintarMosaicoPdfsFacturaModal();
    } catch (e) {
      toast(`No se pudo eliminar: ${e.message}`, 'error');
    }
  }

  function countPdfAdjuntosServidor() {
    return state.pdfsServidorEnModal.length;
  }

  function cupoPdfsRestante() {
    return Math.max(0, FACTURA_MAX_PDFS - countPdfAdjuntosServidor() - state.pdfsLocalesCola.length);
  }

  function esPdfValidoArchivo(f) {
    if (!f || !f.size) return false;
    if (f.size > FACTURA_MAX_PDF_BYTES) return false;
    return f.type === 'application/pdf' || /\.pdf$/i.test(f.name);
  }

  function syncInputFilesDesdeColaFactura() {
    const input = document.getElementById('factura_pdfs');
    if (!input) return;
    const dt = new DataTransfer();
    state.pdfsLocalesCola.forEach((f) => dt.items.add(f));
    input.files = dt.files;
  }

  function vaciarColaPdfsLocalesSinRepintado() {
    state.pdfsLocalesUrls.forEach((u) => URL.revokeObjectURL(u));
    state.pdfsLocalesCola = [];
    state.pdfsLocalesUrls = [];
    syncInputFilesDesdeColaFactura();
  }

  function crearTilePdfServidorFactura(p, idFactura) {
    const wrap = document.createElement('div');
    wrap.className = 'factura-pdf-tile-wrap';

    const a = document.createElement('a');
    a.className = 'factura-pdf-tile';
    const slug = slugNombrePdfParaUrlFactura(
      p.nombre_original,
      state.numeroFacturaParaPdfsServidor,
      p.idFacturaPdf,
    );
    a.href = `/facturas/${idFactura}/pdfs/${p.idFacturaPdf}/${encodeURIComponent(slug)}`;
    a.target = '_blank';
    a.rel = 'noopener';
    a.title = `Abrir: ${p.nombre_original || 'PDF'}`;

    const badge = document.createElement('span');
    badge.className = 'factura-pdf-tile-badge';
    badge.textContent = 'Guardado';

    const icon = document.createElement('span');
    icon.className = 'factura-pdf-tile-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = '📄';

    const name = document.createElement('span');
    name.className = 'factura-pdf-tile-name';
    name.textContent = p.nombre_original || 'PDF';

    const meta = document.createElement('span');
    meta.className = 'factura-pdf-tile-meta';
    meta.textContent = formatBytesFacturaPdfSinParentesis(p.tamano_bytes);

    a.appendChild(badge);
    a.appendChild(icon);
    a.appendChild(name);
    a.appendChild(meta);

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'factura-pdf-tile-remove';
    btn.textContent = '×';
    btn.setAttribute('aria-label', 'Quitar PDF');
    btn.title = 'Quitar';
    btn.addEventListener('click', (ev) => {
      ev.preventDefault();
      ev.stopPropagation();
      eliminarAdjuntoPdfFactura(idFactura, p.idFacturaPdf);
    });

    wrap.appendChild(a);
    wrap.appendChild(btn);
    return wrap;
  }

  function crearTilePdfLocalFactura(file, idx) {
    const wrap = document.createElement('div');
    wrap.className = 'factura-pdf-tile-wrap';

    const a = document.createElement('a');
    a.className = 'factura-pdf-tile';
    a.href = '#';
    a.target = '_blank';
    a.rel = 'noopener';
    a.title = 'Abrir en otra pestaña';
    a.addEventListener('click', (ev) => {
      ev.preventDefault();
      void abrirVistaPreviaPdfDesdeArchivoLocal(file, a);
    });

    const badge = document.createElement('span');
    badge.className = 'factura-pdf-tile-badge factura-pdf-tile-badge--nuevo';
    badge.textContent = 'Nuevo';

    const icon = document.createElement('span');
    icon.className = 'factura-pdf-tile-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = '📄';

    const name = document.createElement('span');
    name.className = 'factura-pdf-tile-name';
    name.textContent = file.name;

    const meta = document.createElement('span');
    meta.className = 'factura-pdf-tile-meta';
    meta.textContent = formatBytesFacturaPdfSinParentesis(file.size);

    a.appendChild(badge);
    a.appendChild(icon);
    a.appendChild(name);
    a.appendChild(meta);

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'factura-pdf-tile-remove';
    btn.textContent = '×';
    btn.setAttribute('aria-label', 'Quitar de la selección');
    btn.addEventListener('click', (ev) => {
      ev.preventDefault();
      ev.stopPropagation();
      quitarPdfLocalFactura(idx);
    });

    wrap.appendChild(a);
    wrap.appendChild(btn);
    return wrap;
  }

  function crearTileAnadirPdfFactura() {
    const lab = document.createElement('label');
    lab.className = 'factura-pdf-tile factura-pdf-tile--add';
    lab.setAttribute('for', 'factura_pdfs');
    lab.tabIndex = 0;
    lab.innerHTML = `
      <span class="factura-pdf-tile-add-plus">+</span>
      <span class="factura-pdf-tile-add-txt">Añadir PDF</span>`;
    return lab;
  }

  function pintarMosaicoPdfsFacturaModal() {
    const grid = document.getElementById('facturaPdfTilesMerged');
    const addHit = document.getElementById('facturaPdfZoneAddHit');
    const zoneBody = document.getElementById('facturaPdfZoneBody');
    if (!grid || !addHit) return;

    grid.innerHTML = '';

    const idFactura = state.facturaIdParaPdfsServidor;
    if (idFactura != null && idFactura !== '') {
      state.pdfsServidorEnModal.forEach((p) => {
        grid.appendChild(crearTilePdfServidorFactura(p, idFactura));
      });
    }

    state.pdfsLocalesCola.forEach((file, idx) => {
      grid.appendChild(crearTilePdfLocalFactura(file, idx));
    });

    const total = state.pdfsServidorEnModal.length + state.pdfsLocalesCola.length;
    const cupo = cupoPdfsRestante();

    if (total === 0) {
      addHit.hidden = false;
      zoneBody?.classList.add('factura-pdf-zone-body--empty');
    } else {
      addHit.hidden = true;
      zoneBody?.classList.remove('factura-pdf-zone-body--empty');
      if (cupo > 0) {
        grid.appendChild(crearTileAnadirPdfFactura());
      }
    }

    actualizarCapacidadTextoFacturaPdfs();
  }

  function limpiarColaPdfsLocalesFactura() {
    vaciarColaPdfsLocalesSinRepintado();
    pintarMosaicoPdfsFacturaModal();
  }

  function agregarPdfsALaColaFactura(fileListOrArray) {
    const arr = Array.from(fileListOrArray || []);
    const invalidosTam = arr.filter((f) => f && f.size > FACTURA_MAX_PDF_BYTES);
    if (invalidosTam.length) toast('Uno o más archivos superan 16 MB.', 'warning');

    const validos = arr.filter(esPdfValidoArchivo);
    const noPdf = arr.filter((f) => f && f.size > 0 && f.size <= FACTURA_MAX_PDF_BYTES && !esPdfValidoArchivo(f));
    if (noPdf.length) toast('Solo se admiten archivos PDF.', 'warning');

    let cupo = cupoPdfsRestante();
    if (cupo <= 0) {
      if (validos.length) toast(`Ya alcanzaste el máximo de ${FACTURA_MAX_PDFS} PDF por factura.`, 'warning');
      return;
    }

    if (validos.length > cupo) {
      toast(`Solo se agregaron ${cupo} archivo(s): el máximo es ${FACTURA_MAX_PDFS} PDF por factura (total).`, 'warning');
    }

    validos.slice(0, cupo).forEach((f) => {
      state.pdfsLocalesCola.push(f);
      state.pdfsLocalesUrls.push(URL.createObjectURL(f));
    });

    syncInputFilesDesdeColaFactura();
    pintarMosaicoPdfsFacturaModal();
  }

  function quitarPdfLocalFactura(idx) {
    const u = state.pdfsLocalesUrls[idx];
    if (u) URL.revokeObjectURL(u);
    state.pdfsLocalesCola.splice(idx, 1);
    state.pdfsLocalesUrls.splice(idx, 1);
    syncInputFilesDesdeColaFactura();
    pintarMosaicoPdfsFacturaModal();
  }

  function actualizarCapacidadTextoFacturaPdfs() {
    const el = document.getElementById('facturaPdfsCapacidadTexto');
    const zone = document.getElementById('facturaPdfDropzone');
    const input = document.getElementById('factura_pdfs');

    const usados = countPdfAdjuntosServidor() + state.pdfsLocalesCola.length;
    if (el) {
      el.textContent = `${usados} / ${FACTURA_MAX_PDFS} PDF · hasta 16 MB c/u`;
    }

    const lleno = cupoPdfsRestante() <= 0;
    if (zone) {
      zone.classList.toggle('factura-pdf-zone--disabled', lleno);
    }
    if (input) {
      input.disabled = lleno;
    }
  }

  function initFacturaPdfZona() {
    const input = document.getElementById('factura_pdfs');
    const zone = document.getElementById('facturaPdfDropzone');
    if (!input || !zone || zone.dataset.facturasPdfBound === '1') return;
    zone.dataset.facturasPdfBound = '1';

    input.addEventListener('change', () => {
      if (input.files?.length) {
        agregarPdfsALaColaFactura(input.files);
      }
    });

    ['dragenter', 'dragover'].forEach((ev) => {
      zone.addEventListener(
        ev,
        (e) => {
          if (cupoPdfsRestante() <= 0) return;
          e.preventDefault();
          e.stopPropagation();
          zone.classList.add('factura-pdf-zone--active');
        },
        true
      );
    });

    ['dragleave'].forEach((ev) => {
      zone.addEventListener(
        ev,
        (e) => {
          e.preventDefault();
          e.stopPropagation();
          zone.classList.remove('factura-pdf-zone--active');
        },
        true
      );
    });

    zone.addEventListener(
      'drop',
      (e) => {
        e.preventDefault();
        e.stopPropagation();
        zone.classList.remove('factura-pdf-zone--active');
        if (cupoPdfsRestante() <= 0) {
          toast(`Máximo ${FACTURA_MAX_PDFS} PDF por factura.`, 'warning');
          return;
        }
        const files = e.dataTransfer?.files;
        if (files?.length) agregarPdfsALaColaFactura(files);
      },
      true
    );

    actualizarCapacidadTextoFacturaPdfs();
  }

  const addDaysToISO = (baseIso, days) => {
    const d = toDateSafe(baseIso);
    if (!d) return '';
    d.setDate(d.getDate() + Math.max(0, Math.trunc(days)));
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  };

  const diffDaysIso = (baseIso, targetIso) => {
    const a = toDateSafe(baseIso);
    const b = toDateSafe(targetIso);
    if (!a || !b) return 0;
    return Math.max(0, Math.round((b - a) / 86400000));
  };

  const getAddRowButton = () => $('#btnAgregarRenglon') || $('.section-header button[onclick*="agregarDetalleFila"]');

  function updateGarantiaFacturaFromDias() {
    const diasInput = document.getElementById('equipoFacturaGarantiaDias');
    const baseInput = document.getElementById('equipoFacturaGarantiaBase');
    const vtoInput = document.getElementById('equipoFacturaVtoGarantia');
    const preview = document.getElementById('equipoFacturaGarantiaPreview');
    if (!diasInput || !baseInput || !vtoInput || !preview) return;

    if (!String(baseInput.value || '').trim()) {
      baseInput.value = document.getElementById('fecha')?.value || new Date().toISOString().slice(0, 10);
    }

    const raw = String(diasInput.value || '').replace(/\D/g, '').slice(0, 3);
    const dias = raw === '' ? 0 : parseInt(raw, 10);
    diasInput.value = raw;
    const vto = addDaysToISO(baseInput.value, dias);
    vtoInput.value = vto;
    preview.textContent = '(vence: ' + formatDateAr(vto) + ')';
  }

function setGarantiaFactura(baseIso, vtoIso = '') {
    const baseInput = document.getElementById('equipoFacturaGarantiaBase');
    const diasInput = document.getElementById('equipoFacturaGarantiaDias');
    if (!baseInput || !diasInput) return;

    baseInput.value = baseIso || new Date().toISOString().slice(0, 10);
    if (vtoIso) {
      const dias = diffDaysIso(baseInput.value, vtoIso);
      diasInput.value = String(dias);
    } else {
      diasInput.value = '';
    }
    updateGarantiaFacturaFromDias();
  }


  function initGarantiaFactura() {
    const diasInput = document.getElementById('equipoFacturaGarantiaDias');
    if (!diasInput || diasInput.dataset.facturasBound === '1') return;
    diasInput.dataset.facturasBound = '1';
    diasInput.addEventListener('input', updateGarantiaFacturaFromDias);
    diasInput.addEventListener('change', updateGarantiaFacturaFromDias);
    const fechaFactura = document.getElementById('fecha')?.value || new Date().toISOString().slice(0, 10);
    setGarantiaFactura(fechaFactura, document.getElementById('equipoFacturaVtoGarantia')?.value || '');
  }

  const setModalVisible = (id, visible, asOverlay = false) => {
    const modal = document.getElementById(id);
    if (!modal) return;

    if (asOverlay) {
      modal.classList.toggle('show', visible);
      modal.classList.toggle('modal-oculto', !visible);
      modal.style.display = visible ? 'flex' : 'none';
    } else {
      modal.classList.toggle('show', visible);
      modal.style.display = visible ? 'block' : 'none';
    }

    modal.setAttribute('aria-hidden', visible ? 'false' : 'true');
  };

  function ensureConfirmModal() {
    let modal = document.getElementById('modalConfirmFacturasAccion');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'modalConfirmFacturasAccion';
    modal.className = 'modal-overlay';
    modal.setAttribute('data-modal-focus', '#confirmAccionAceptar');
    modal.setAttribute('aria-hidden', 'true');
    modal.setAttribute('data-static', 'true');
    modal.style.zIndex = '130000';
    modal.innerHTML = `
      <div class="modal-sector modal-confirm-accion">
        <div class="modal-sector-header">
          <h2 id="confirmAccionTitulo">Confirmación</h2>
          <button type="button" class="modal-cerrar" id="confirmAccionCerrar" aria-label="Cerrar" title="Alt+Mayús+C o Esc para cerrar">&times;</button>
        </div>
        <div class="modal-sector-body">
          <p id="confirmAccionTexto" style="margin: 0; white-space: pre-line;"></p>
        </div>
        <div class="modal-sector-footer">
          <button type="button" class="btn btn-secundario" id="confirmAccionCancelar">Cancelar</button>
          <button type="button" class="btn btn-danger" id="confirmAccionAceptar">Guardar</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);
    return modal;
  }

  function ensureFacturaDetalleModal() {
    let modal = document.getElementById('modalVerFacturaDynamic');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'modalVerFacturaDynamic';
    modal.className = 'modal-overlay';
    modal.setAttribute('data-modal-focus', '#facturaDetalleCerrarFooter');
    modal.setAttribute('aria-hidden', 'true');
    modal.setAttribute('data-static', 'true');
    modal.innerHTML = `
      <div class="modal-sector modal-factura-detalle-dialog">
        <div class="modal-sector-header">
          <h2>Detalles de Factura</h2>
          <button type="button" class="modal-cerrar" id="facturaDetalleCerrar" aria-label="Cerrar" title="Alt+Mayús+C o Esc para cerrar">&times;</button>
        </div>
        <div class="modal-sector-body" id="facturaDetalleContentDynamic" style="overflow:auto;"></div>
        <div class="modal-sector-footer">
          <button type="button" class="btn btn-secundario" id="facturaDetalleCerrarFooter">Cancelar</button>
        </div>
      </div>
    `;

    document.body.appendChild(modal);

    const close = () => forceCerrarModal('modalVerFacturaDynamic');
    modal.querySelector('#facturaDetalleCerrar')?.addEventListener('click', close);
    modal.querySelector('#facturaDetalleCerrarFooter')?.addEventListener('click', close);

    return modal;
  }

  function confirmarAccion({
    titulo = 'Confirmación',
    texto = 'Estás por comenzar a crear una nueva factura. ¿Desea continuar?',
    textoAceptar = 'Guardar',
    textoCancelar = 'Cancelar',
    peligro = true,
  } = {}) {
    const modal = ensureConfirmModal();
    if (!modal) return Promise.resolve(false);

    const titleEl = document.getElementById('confirmAccionTitulo');
    const textEl = document.getElementById('confirmAccionTexto');
    const btnOk = document.getElementById('confirmAccionAceptar');
    const btnCancel = document.getElementById('confirmAccionCancelar');
    const btnClose = document.getElementById('confirmAccionCerrar');

    if (titleEl) titleEl.textContent = titulo;
    if (textEl) textEl.textContent = texto;
    if (btnOk) {
      btnOk.textContent = textoAceptar;
      btnOk.classList.toggle('btn-danger', !!peligro);
      btnOk.classList.toggle('btn-primario', !peligro);
    }
    if (btnCancel) btnCancel.textContent = textoCancelar;

    return new Promise((resolve) => {
      let done = false;
      const finish = (result) => {
        if (done) return;
        done = true;
        setModalVisible('modalConfirmFacturasAccion', false, true);
        document.removeEventListener('keydown', onKeyDown);
        btnOk?.removeEventListener('click', onConfirm);
        btnCancel?.removeEventListener('click', onCancel);
        btnClose?.removeEventListener('click', onCancel);
        resolve(result);
      };
      const onConfirm = () => finish(true);
      const onCancel = () => finish(false);
      const onKeyDown = () => {};

      btnOk?.addEventListener('click', onConfirm, { once: true });
      btnCancel?.addEventListener('click', onCancel, { once: true });
      btnClose?.addEventListener('click', onCancel, { once: true });
      document.addEventListener('keydown', onKeyDown);
      setModalVisible('modalConfirmFacturasAccion', true, true);
      if (typeof window.__scheduleModalFooterAccents === 'function') {
        window.__scheduleModalFooterAccents();
      }
      setTimeout(() => btnOk?.focus(), 30);
    });
  }

  function obtenerRutaFactura(tipo) {
    const modal = document.getElementById('modalFactura');
    return modal?.getAttribute(`data-route-${tipo}`) || `/facturas/${tipo}`;
  }

  function obtenerRutaEquiposVinculables() {
    return obtenerRutaFactura('equipos-vinculables');
  }

  function obtenerRutaUbicacionesVinculables() {
    return obtenerRutaFactura('ubicaciones-vinculables');
  }

  function marcarRenglonVinculoPendiente(fila, pendiente = true) {
    if (!fila) return;
    fila.dataset.vinculoEquipoPendiente = pendiente ? 'true' : 'false';
    fila.classList.toggle('renglon-vinculo-pendiente', pendiente);
    actualizarAccionAltaRenglon(fila);
    verificarPendientesRestantes();
  }

  function renderResumenEquipoVinculado(fila, equipo) {
    if (!fila || !equipo) return;
    const index = fila.dataset.index;
    let resumen = fila.nextElementSibling;
    if (!resumen?.classList.contains('detalle-row-equipo-vinculado') || resumen.dataset.parentIndex !== index) {
      resumen = document.createElement('tr');
      resumen.className = 'detalle-row-equipos detalle-row-equipo-vinculado';
      resumen.dataset.parentIndex = index;
      fila.parentNode.insertBefore(resumen, fila.nextSibling);
    }

    resumen.innerHTML = `
      <td colspan="10">
        <div class="equipos-resumen-wrap">
          <div class="equipos-resumen-head">
            <span class="equipos-resumen-col col-id">ID</span>
            <span class="equipos-resumen-col col-tipo">Tipo</span>
            <span class="equipos-resumen-col col-serie">Serie</span>
          </div>
          <div class="equipos-resumen-row">
            <span class="equipos-resumen-col col-id">${escapeHtml(equipo.id)}</span>
            <span class="equipos-resumen-col col-tipo">${escapeHtml(equipo.tipo || '—')}</span>
            <span class="equipos-resumen-col col-serie">${escapeHtml(equipo.serie || '—')}</span>
          </div>
        </div>
      </td>
    `;
  }

  function limpiarResumenEquipoVinculado(fila) {
    const resumen = fila?.nextElementSibling;
    if (resumen?.classList.contains('detalle-row-equipo-vinculado')) resumen.remove();
  }

  function renderResumenManoObraSucursal(fila, ubicacion, sectorNombre = '') {
    if (!fila || !ubicacion) return;
    const index = fila.dataset.index;
    let resumen = fila.nextElementSibling;
    if (!resumen?.classList.contains('detalle-row-equipo-vinculado') || resumen.dataset.parentIndex !== index) {
      resumen = document.createElement('tr');
      resumen.className = 'detalle-row-equipos detalle-row-equipo-vinculado detalle-row-mano-obra-sucursal';
      resumen.dataset.parentIndex = index;
      fila.parentNode.insertBefore(resumen, fila.nextSibling);
    }

    const ubicacionTexto = `${ubicacion.codigo ? `${ubicacion.codigo} - ` : ''}${ubicacion.nombre}`;
    const sectorTexto = sectorNombre ? ` | ${sectorNombre}` : '';
    resumen.innerHTML = `
      <td colspan="10">
        <div class="mano-obra-sucursal-resumen">
          Mano de obra vinculada a: ${escapeHtml(ubicacionTexto)}${escapeHtml(sectorTexto)}
        </div>
      </td>
    `;
  }

  function renderEquiposVinculables(equipos) {
    const body = document.getElementById('equiposVincularFacturaBody');
    if (!body) return;
    if (!equipos.length) {
      body.innerHTML = '<tr><td colspan="6" class="td-vacio">No se encontraron equipos.</td></tr>';
      return;
    }

    body.innerHTML = equipos.map((equipo) => `
      <tr data-equipo-id="${escapeHtml(equipo.id)}">
        <td><input type="radio" name="equipoVincularFactura" value="${escapeHtml(equipo.id)}" aria-label="Seleccionar equipo ${escapeHtml(equipo.id)}"></td>
        <td>${escapeHtml(equipo.id)}</td>
        <td>${escapeHtml(equipo.serie)}</td>
        <td>${escapeHtml(equipo.tipo)}</td>
        <td>${escapeHtml(equipo.marca)}</td>
        <td>${escapeHtml(equipo.modelo)}</td>
      </tr>
    `).join('');
  }

  async function cargarEquiposVinculables() {
    const body = document.getElementById('equiposVincularFacturaBody');
    const lista = body?.closest('.tabla-vincular-equipo-wrap');
    const inputBuscar = document.getElementById('buscarEquipoVincularFactura');
    const confirmar = document.getElementById('confirmarVincularEquipoFactura');
    const seleccionInfo = document.getElementById('equipoVincularFacturaSeleccionado');
    if (!body) return;

    body.innerHTML = '<tr><td colspan="6" class="td-vacio">Cargando equipos...</td></tr>';
    if (lista) lista.scrollTop = 0;
    state.equipoVinculoSeleccionado = null;
    const requestId = ++state.equiposVinculoRequestId;
    if (confirmar) confirmar.disabled = true;
    if (seleccionInfo) seleccionInfo.textContent = 'Seleccioná un equipo de la lista.';

    const url = new URL(obtenerRutaEquiposVinculables(), window.location.origin);
    url.searchParams.set('q', inputBuscar?.value?.trim() || '');

    try {
      const response = await fetch(url.toString(), {
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
      });
      if (!response.ok) throw new Error(`Error HTTP ${response.status}`);
      const payload = await response.json();
      if (!Array.isArray(payload.data)) throw new Error('Respuesta inválida al cargar equipos.');
      if (requestId !== state.equiposVinculoRequestId) return;

      renderEquiposVinculables(payload.data);
    } catch (error) {
      if (requestId !== state.equiposVinculoRequestId) return;
      console.error('Error al cargar equipos para vincular:', error);
      body.innerHTML = '<tr><td colspan="6" class="td-vacio">No se pudieron cargar los equipos. Intentá nuevamente.</td></tr>';
      toast(`No se pudieron cargar los equipos: ${error.message}`, 'error');
    }
  }

  function cerrarModalVincularEquipoFactura() {
    setModalVisible('modalVincularEquipoFactura', false, true);
    state.filaVinculoEquipo = null;
  }

  async function abrirModalVincularEquipoFactura(fila) {
    if (!fila?.isConnected) return;
    state.filaVinculoEquipo = fila;
    if (!rowHasLinkedEquipment(fila)) marcarRenglonVinculoPendiente(fila, true);
    const inputBuscar = document.getElementById('buscarEquipoVincularFactura');
    if (inputBuscar) inputBuscar.value = '';
    setModalVisible('modalVincularEquipoFactura', true, true);
    await cargarEquiposVinculables();
    setTimeout(() => inputBuscar?.focus(), 30);
  }

  async function solicitarVinculoEquipoFactura(fila) {
    if (!fila?.isConnected || fila.dataset.solicitandoVinculoEquipo === 'true') return;
    fila.dataset.solicitandoVinculoEquipo = 'true';
    marcarRenglonVinculoPendiente(fila, true);
    const confirmado = await confirmarAccion({
      titulo: 'Vincular equipo',
      texto: '¿Desea vincular un equipo a este renglón?',
      textoAceptar: 'Confirmar',
      textoCancelar: 'Cancelar',
      peligro: false,
    });
    fila.dataset.solicitandoVinculoEquipo = 'false';
    if (!fila.isConnected) return;
    if (confirmado) {
      await abrirModalVincularEquipoFactura(fila);
    } else {
      toast('El renglón quedó pendiente de vincular a un equipo.', 'warning');
    }
  }

  async function cargarUbicacionesVinculables() {
    const body = document.getElementById('ubicacionesVincularFacturaBody');
    const buscar = document.getElementById('buscarUbicacionVincularFactura');
    const confirmar = document.getElementById('confirmarVincularSucursalFactura');
    const seleccionInfo = document.getElementById('ubicacionVincularFacturaSeleccionada');
    if (!body) return;

    body.innerHTML = '<tr><td colspan="3" class="td-vacio">Cargando ubicaciones...</td></tr>';
    state.ubicacionVinculoSeleccionada = null;
    state.sectorVinculoSeleccionado = null;
    if (confirmar) confirmar.disabled = true;
    if (seleccionInfo) seleccionInfo.textContent = 'Seleccioná una ubicación de la lista.';
    const sectoresBody = document.getElementById('sectoresVincularFacturaBody');
    if (sectoresBody) {
      sectoresBody.innerHTML = '<tr data-sector-id=""><td><input type="radio" name="sector_vincular_factura" checked></td><td>Ubicación general (sin sector)</td></tr>';
    }

    const requestId = ++state.ubicacionesVinculoRequestId;
    const url = new URL(obtenerRutaUbicacionesVinculables(), window.location.origin);
    url.searchParams.set('q', buscar?.value?.trim() || '');

    try {
      const response = await fetch(url.toString(), { headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }) });
      if (!response.ok) throw new Error(`Error HTTP ${response.status}`);
      const payload = await response.json();
      if (!Array.isArray(payload.data)) throw new Error('Respuesta inválida al cargar ubicaciones.');
      if (requestId !== state.ubicacionesVinculoRequestId) return;

      if (!payload.data.length) {
        body.innerHTML = '<tr><td colspan="3" class="td-vacio">No se encontraron ubicaciones.</td></tr>';
        return;
      }
      body.innerHTML = payload.data.map((ubicacion) => `
        <tr data-ubicacion-id="${escapeHtml(ubicacion.id)}">
          <td><input type="radio" name="ubicacion_vincular_factura"></td>
          <td>${escapeHtml(ubicacion.codigo || '—')}</td>
          <td>${escapeHtml(ubicacion.nombre)}</td>
        </tr>
      `).join('');
    } catch (error) {
      if (requestId !== state.ubicacionesVinculoRequestId) return;
      body.innerHTML = '<tr><td colspan="3" class="td-vacio">No se pudieron cargar las ubicaciones.</td></tr>';
      toast(`No se pudieron cargar las ubicaciones: ${error.message}`, 'error');
    }
  }

  async function cargarSectoresVinculables(ubicacionId) {
    const sectoresBody = document.getElementById('sectoresVincularFacturaBody');
    if (!sectoresBody) return;
    sectoresBody.innerHTML = '<tr><td colspan="2" class="td-vacio">Cargando sectores...</td></tr>';
    state.sectorVinculoSeleccionado = null;

    try {
      const response = await fetch(`/facturas/ubicaciones/${encodeURIComponent(ubicacionId)}/sectores-vinculables`, {
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
      });
      if (!response.ok) throw new Error(`Error HTTP ${response.status}`);
      const payload = await response.json();
      if (!Array.isArray(payload.data)) throw new Error('Respuesta inválida al cargar sectores.');

      sectoresBody.innerHTML = '<tr data-sector-id=""><td><input type="radio" name="sector_vincular_factura" checked></td><td>Ubicación general (sin sector)</td></tr>' +
        payload.data.map((sector) => `
          <tr data-sector-id="${escapeHtml(sector.id)}">
            <td><input type="radio" name="sector_vincular_factura"></td>
            <td>${escapeHtml(sector.nombre)}</td>
          </tr>
        `).join('');
      state.sectorVinculoSeleccionado = null;
    } catch (error) {
      sectoresBody.innerHTML = '<tr><td colspan="2" class="td-vacio">No se pudieron cargar los sectores.</td></tr>';
      toast(`No se pudieron cargar los sectores: ${error.message}`, 'error');
    }
  }

  function cerrarModalVincularSucursalFactura() {
    setModalVisible('modalVincularSucursalFactura', false, true);
    state.filaVinculoSucursal = null;
    state.ubicacionVinculoSeleccionada = null;
    state.sectorVinculoSeleccionado = null;
  }

  async function abrirModalVincularSucursalFactura(fila) {
    if (!fila?.isConnected) return;
    state.filaVinculoSucursal = fila;
    marcarRenglonVinculoPendiente(fila, true);
    const buscar = document.getElementById('buscarUbicacionVincularFactura');
    if (buscar) buscar.value = '';
    setModalVisible('modalVincularSucursalFactura', true, true);
    await cargarUbicacionesVinculables();
    setTimeout(() => buscar?.focus(), 30);
  }

  function confirmarVinculoSucursalFactura() {
    const fila = state.filaVinculoSucursal;
    const ubicacion = state.ubicacionVinculoSeleccionada;
    if (!fila?.isConnected || !ubicacion) return;

    const sector = state.sectorVinculoSeleccionado;
    const sectorId = sector?.id ? String(sector.id) : '';
    const sectorNombre = sector?.nombre || '';

    const inputUbicacion = $('.input-ubicacion-id', fila);
    const inputSector = $('.input-sector-id', fila);
    if (inputUbicacion) inputUbicacion.value = String(ubicacion.id);
    if (inputSector) inputSector.value = sectorId;

    fila.dataset.vinculoSucursalConfirmado = 'true';
    fila.dataset.ubicacionVinculoResumen = `${ubicacion.codigo ? ubicacion.codigo + ' - ' : ''}${ubicacion.nombre}`;
    fila.dataset.sectorVinculoResumen = sectorNombre;
    marcarRenglonVinculoPendiente(fila, false);
    renderResumenManoObraSucursal(fila, ubicacion, sectorNombre);

    const button = getAltaButton(fila);
    if (button) {
      button.disabled = true;
      button.classList.add('btn-alta-equipo-disabled');
      button.title = 'Ubicación y sector ya vinculados';
      button.setAttribute('aria-disabled', 'true');
    }
    cerrarModalVincularSucursalFactura();
    toast(sectorId ? `Ubicación y sector vinculados al renglón.` : `Ubicación vinculada al renglón.`, 'success');
  }

  function inicializarModalVincularSucursalFactura() {
    const modal = document.getElementById('modalVincularSucursalFactura');
    if (!modal || modal.dataset.facturasBound === '1') return;
    modal.dataset.facturasBound = '1';

    const buscar = document.getElementById('buscarUbicacionVincularFactura');
    let timer = null;
    buscar?.addEventListener('input', () => {
      if (timer) clearTimeout(timer);
      timer = setTimeout(() => cargarUbicacionesVinculables(), 250);
    });

    document.getElementById('ubicacionesVincularFacturaBody')?.addEventListener('click', (event) => {
      const row = event.target.closest('tr[data-ubicacion-id]');
      if (!row) return;
      const radio = $('input[type="radio"]', row);
      if (radio) radio.checked = true;
      $$('#ubicacionesVincularFacturaBody tr').forEach((item) => item.classList.toggle('seleccionado', item === row));
      const cells = $$('td', row);
      state.ubicacionVinculoSeleccionada = {
        id: row.dataset.ubicacionId,
        codigo: cells[1]?.textContent?.trim() === '—' ? '' : (cells[1]?.textContent?.trim() || ''),
        nombre: cells[2]?.textContent?.trim() || '',
      };
      const confirmar = document.getElementById('confirmarVincularSucursalFactura');
      if (confirmar) confirmar.disabled = false;
      const seleccionInfo = document.getElementById('ubicacionVincularFacturaSeleccionada');
      if (seleccionInfo) seleccionInfo.textContent = `Ubicación seleccionada: ${state.ubicacionVinculoSeleccionada.nombre}`;
      void cargarSectoresVinculables(state.ubicacionVinculoSeleccionada.id);
    });

    document.getElementById('sectoresVincularFacturaBody')?.addEventListener('click', (event) => {
      const row = event.target.closest('tr[data-sector-id]');
      if (!row) return;
      const radio = $('input[type="radio"]', row);
      if (radio) radio.checked = true;
      $$('#sectoresVincularFacturaBody tr').forEach((item) => item.classList.toggle('seleccionado', item === row));
      const sectorId = row.dataset.sectorId || '';
      const sectorNombre = $$('td', row)[1]?.textContent?.trim() || '';
      state.sectorVinculoSeleccionado = sectorId ? { id: sectorId, nombre: sectorNombre } : null;
      const seleccionInfo = document.getElementById('ubicacionVincularFacturaSeleccionada');
      if (seleccionInfo && state.ubicacionVinculoSeleccionada) {
        seleccionInfo.textContent = sectorId
          ? `Ubicación: ${state.ubicacionVinculoSeleccionada.nombre}. Sector: ${sectorNombre}.`
          : `Ubicación: ${state.ubicacionVinculoSeleccionada.nombre}. Sin sector seleccionado.`;
      }
    });

    document.getElementById('confirmarVincularSucursalFactura')?.addEventListener('click', confirmarVinculoSucursalFactura);
    document.getElementById('cancelarVincularSucursalFactura')?.addEventListener('click', cerrarModalVincularSucursalFactura);
    document.getElementById('cerrarModalVincularSucursalFactura')?.addEventListener('click', cerrarModalVincularSucursalFactura);
    modal.addEventListener('click', (event) => {
      if (event.target === modal) cerrarModalVincularSucursalFactura();
    });
  }

  function confirmarVinculoEquipoFactura() {
    const fila = state.filaVinculoEquipo;
    const equipo = state.equipoVinculoSeleccionado;
    if (!fila?.isConnected || !equipo) return;

    const inputId = $('.input-id-codigo-codigo', fila);
    if (inputId) inputId.value = String(equipo.id);
    fila.dataset.createdEntityId = String(equipo.id);
    fila.dataset.vinculoEquipoConfirmado = 'true';
    fila.dataset.equipoVinculoResumen = `${equipo.id} - ${equipo.serie}`;
    fila.dataset.equipoVinculoTipo = equipo.tipo || '';
    renderResumenEquipoVinculado(fila, equipo);
    marcarRenglonVinculoPendiente(fila, false);
    fila.classList.add('renglon-completado');

    const button = getAltaButton(fila);
    if (button) {
      button.disabled = false;
      button.classList.remove('btn-alta-equipo-disabled');
      button.title = 'Cambiar equipo vinculado';
    }
    cerrarModalVincularEquipoFactura();
    toast(`Equipo ${equipo.id} vinculado al renglón.`, 'success');
  }

  function inicializarModalVincularEquipoFactura() {
    const modal = document.getElementById('modalVincularEquipoFactura');
    if (!modal || modal.dataset.facturasBound === '1') return;
    modal.dataset.facturasBound = '1';

    const buscar = document.getElementById('buscarEquipoVincularFactura');
    let timer = null;
    buscar?.addEventListener('input', () => {
      if (timer) clearTimeout(timer);
      timer = setTimeout(() => cargarEquiposVinculables(), 250);
    });

    document.getElementById('equiposVincularFacturaBody')?.addEventListener('click', (event) => {
      const row = event.target.closest('tr[data-equipo-id]');
      if (!row) return;
      const radio = $('input[type="radio"]', row);
      if (radio) radio.checked = true;
      $$('#equiposVincularFacturaBody tr').forEach((item) => item.classList.toggle('seleccionado', item === row));
      const cells = $$('td', row);
      state.equipoVinculoSeleccionado = {
        id: row.dataset.equipoId,
        serie: cells[2]?.textContent?.trim() || '',
        tipo: cells[3]?.textContent?.trim() || '',
      };
      const confirmar = document.getElementById('confirmarVincularEquipoFactura');
      if (confirmar) confirmar.disabled = false;
      const seleccionInfo = document.getElementById('equipoVincularFacturaSeleccionado');
      if (seleccionInfo) seleccionInfo.textContent = `Equipo seleccionado: ${state.equipoVinculoSeleccionado.id} - ${state.equipoVinculoSeleccionado.serie}`;
    });

    document.getElementById('confirmarVincularEquipoFactura')?.addEventListener('click', confirmarVinculoEquipoFactura);
    document.getElementById('cancelarVincularEquipoFactura')?.addEventListener('click', cerrarModalVincularEquipoFactura);
    document.getElementById('cerrarModalVincularEquipoFactura')?.addEventListener('click', cerrarModalVincularEquipoFactura);
    modal.addEventListener('click', (event) => {
      if (event.target === modal) cerrarModalVincularEquipoFactura();
    });
  }

  function obtenerRutaEquiposCrear() {
    const modal = document.getElementById('modalEquipoFactura');
    return modal?.getAttribute('data-route-equipos-crear') || '/equipos/crear';
  }

  function obtenerRutaEquiposEliminarLote() {
    return '/equipos/eliminar-lote';
  }

  function forceCerrarModal(modalId) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    modal.classList.remove('show');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
  }

  async function solicitarCierreModal(modalId, texto = 'Estás por cerrar la creación de una nueva factura. ¿Desea continuar?') {
    const confirmado = await confirmarAccion({
      titulo: 'Cerrar modal',
      texto,
      textoAceptar: 'Sí, cerrar',
      textoCancelar: 'Seguir editando',
      peligro: false,
    });
    if (!confirmado) return false;
    forceCerrarModal(modalId);
    return true;
  }

  function cerrarModal(modalId) {
    return solicitarCierreModal(modalId);
  }

  function forceCerrarTodosLosModales() {
    ['modalFactura', 'modalVerFactura', 'modalVerFacturaDynamic', 'modalBajaFactura', 'modalProveedor', 'modalConfirmAltaEquiposFactura', 'modalConfirmFacturasAccion', 'modalVincularEquipoFactura', 'modalVincularSucursalFactura'].forEach((id) => {
      setModalVisible(id, false);
    });
    setModalVisible('modalEquipoFactura', false, true);
    const temporal = document.getElementById('modalEquipoTemporal');
    if (temporal) temporal.remove();
  }

  function cerrarTodosLosModales() {
    forceCerrarTodosLosModales();
  }

  function cerrarModalFactura() {
    return solicitarCierreModal('modalFactura');
  }

  function soloDigitosNumeroFactura(str) {
    return String(str ?? '').replace(/\D/g, '');
  }

  function facturaModalEsCreacion() {
    const id = document.getElementById('factura_id')?.value;
    return !id || String(id).trim() === '';
  }

  /** Mientras escribís: sin guion solo dígitos (máx. 5). Con guion, izquierda siempre rellenada a 5 ceros y hasta 8 dígitos a la derecha. */
  function formatearNumeroFacturaAlEscribir(raw) {
    const s = String(raw);
    const idx = s.indexOf('-');
    const hasHyphen = idx >= 0;

    if (hasHyphen) {
      const izqDigits = soloDigitosNumeroFactura(s.slice(0, idx)).slice(0, 5);
      const derDigits = soloDigitosNumeroFactura(s.slice(idx + 1)).slice(0, 8);
      const izq = izqDigits.padStart(5, '0').slice(-5);
      return derDigits.length ? `${izq}-${derDigits}` : `${izq}-`;
    }

    const all = soloDigitosNumeroFactura(s).slice(0, 13);
    const izqRaw = all.slice(0, 5);
    const derRaw = all.slice(5);
    if (!derRaw.length) return izqRaw;
    const izq = izqRaw.padStart(5, '0').slice(-5);
    return `${izq}-${derRaw}`;
  }

  /** #####-######## con ceros a la izquierda; si hay más dígitos de los cuenta, se toman los últimos del tramo. */
  function normalizarNumeroFacturaCompleto(raw) {
    const hasHyphen = String(raw).includes('-');
    let izq;
    let der;
    if (hasHyphen) {
      const parts = String(raw).split('-');
      izq = soloDigitosNumeroFactura(parts[0]);
      der = soloDigitosNumeroFactura(parts.slice(1).join(''));
    } else {
      const all = soloDigitosNumeroFactura(raw);
      izq = all.slice(0, 5);
      der = all.slice(5);
    }
    izq = izq.padStart(5, '0').slice(-5);
    der = der.padStart(8, '0').slice(-8);
    return `${izq}-${der}`;
  }

  function numeroFacturaFormatoLegacyYyMmDd(str) {
    return /^\d{6}-\d{8}$/.test(String(str || '').trim());
  }

  function aplicarNormalizacionNumeroFacturaSiCorresponde() {
    const input = document.getElementById('numero');
    if (!input) return;
    const v = input.value.trim();
    if (!v) return;
    if (numeroFacturaFormatoLegacyYyMmDd(v)) return;
    input.value = normalizarNumeroFacturaCompleto(v);
  }

  function initNumeroFacturaMascara() {
    const input = document.getElementById('numero');
    if (!input || input.dataset.numeroMaskBound === '1') return;
    input.dataset.numeroMaskBound = '1';

    input.addEventListener('input', () => {
      if (!facturaModalEsCreacion()) return;
      input.value = formatearNumeroFacturaAlEscribir(input.value);
    });

    input.addEventListener('paste', (ev) => {
      if (!facturaModalEsCreacion()) return;
      ev.preventDefault();
      const t = ev.clipboardData?.getData('text') || '';
      input.value = formatearNumeroFacturaAlEscribir(t);
    });

    input.addEventListener('blur', () => {
      const v = input.value.trim();
      if (!v) return;
      if (numeroFacturaFormatoLegacyYyMmDd(v)) return;
      input.value = normalizarNumeroFacturaCompleto(v);
    });
  }

  function generarNumeroFactura() {
    const inputNumero = document.getElementById('numero');
    if (!inputNumero) return;

    fetch(obtenerRutaFactura('siguiente-numero'), {
      headers: CrudCommon.jsonHeaders(),
    })
      .then((r) => r.json())
      .then((data) => {
        inputNumero.value = data.numero || '';
      })
      .catch(() => {
        const d = new Date();
        const ymd = `${String(d.getFullYear()).slice(-2)}${String(d.getMonth() + 1).padStart(2, '0')}${String(d.getDate()).padStart(2, '0')}`;
        const prefijoIzq = ymd.slice(1);
        inputNumero.value = `${prefijoIzq}-00000001`;
      });
  }

  function formatearNumero(numero) {
    return formatMoney(toNum(numero));
  }

  function formatearCotizacionDolar(numero) {
    const n = Number(numero);
    if (!Number.isFinite(n) || n <= 0) return '—';
    return n.toLocaleString('es-AR', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 6,
    });
  }

  function obtenerCotizacionDolarVentaActualCliente() {
    if (typeof window.getCotizacionDolarVentaActual !== 'function') return null;
    const venta = Number(window.getCotizacionDolarVentaActual());
    return Number.isFinite(venta) && venta > 0 ? venta : null;
  }

  function esModoEdicionFactura() {
    return (document.getElementById('form_method')?.value || '').toUpperCase() === 'PUT';
  }

  function limitarLongitud(input, maxDigitos) {
    if (input && input.value.length > maxDigitos) input.value = input.value.slice(0, maxDigitos);
  }

  function validarCantidad(input) {
    if (!input) return;
    const v = input.value;
    if (!v || v === '.') return;
    const n = parseFloat(v);
    if (Number.isNaN(n) || n < 0) return;
    if (v.includes('.')) {
      const [, dec = ''] = v.split('.');
      if (dec.length > 1) input.value = v.slice(0, -1);
    }
    if (parseFloat(input.value) > 99.9) input.value = v.slice(0, -1);
  }

  function deOptionsByOperacion(operacion) {
    if (operacion === 'compra') {
      return ['Equipo', 'Herramienta', 'Material'];
    }
    if (operacion === 'mano_obra') {
      return ['Sucursal', 'Equipo'];
    }
    return [];
  }

  function cambiarOperacion(select) {
    const fila = select?.closest('tr');
    if (!fila) return;

    if (select.value !== 'mano_obra') {
      fila.dataset.lastVinculoTriggerHash = '';
      if (fila.dataset.vinculoEquipoConfirmado === 'true') {
        fila.dataset.vinculoEquipoConfirmado = 'false';
        fila.dataset.createdEntityId = '';
        fila.dataset.equipoVinculoResumen = '';
        fila.dataset.equipoVinculoTipo = '';
        limpiarResumenEquipoVinculado(fila);
        const inputEquipo = $('.input-id-codigo-codigo', fila);
        if (inputEquipo) inputEquipo.value = '';
      }
      if (fila.dataset.vinculoSucursalConfirmado === 'true') {
        limpiarResumenEquipoVinculado(fila);
      }
      fila.dataset.vinculoEquipoPendiente = 'false';
      fila.dataset.vinculoSucursalConfirmado = 'false';
      const inputUbicacion = $('.input-ubicacion-id', fila);
      const inputSector = $('.input-sector-id', fila);
      if (inputUbicacion) inputUbicacion.value = '';
      if (inputSector) inputSector.value = '';
      fila.classList.remove('renglon-vinculo-pendiente', 'renglon-completado');
    }

    const deSelect = $('.input-de', fila);
    if (!deSelect) return;

    const opciones = deOptionsByOperacion(select.value);
    deSelect.innerHTML = '<option value="">--</option>' + opciones.map((o) => `<option value="${o}">${o}</option>`).join('');
    deSelect.disabled = opciones.length === 0;

    if (!opciones.includes(deSelect.value)) deSelect.value = '';
    actualizarAccionAltaRenglon(fila);
    verificarPendientesRestantes();
  }

  function calcularSubtotalFila(input) {
    const fila = input?.closest('tr');
    if (!fila) return;

    const cantidad = toNum($('.input-cantidad', fila)?.value);
    const precio = toNum($('.input-precio', fila)?.value);
    const bonif = toNum($('.input-bonif', fila)?.value);

    let subtotal = cantidad * precio;
    if (bonif > 0) subtotal -= subtotal * (bonif / 100);

    const subtotalInput = $('.input-subtotal', fila);
    const subtotalHidden = $('.input-subtotal-hidden', fila);

    if (subtotalInput) subtotalInput.value = formatearNumero(subtotal);
    if (subtotalHidden) subtotalHidden.value = subtotal.toFixed(4);

    recalcularTotales();
  }

  function resetearTotales() {
    const idsTexto = ['importeBonificacionDisplay', 'iva105Display', 'iva21Display', 'netoDisplay', 'totalDisplay', 'totalUsdDisplay'];
    const idsHidden = ['importeBonificacion'];

    idsTexto.forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.textContent = '0,00';
    });

    idsHidden.forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.value = '0.0000';
    });

    const cotizacionEl = document.getElementById('cotizacionDolarDisplay');
    if (cotizacionEl) cotizacionEl.textContent = '—';
  }

  function recalcularTotales() {
    const filas = $$('#detallesBody tr.detalle-row');

    let subtotalGeneral = 0;
    let iva105 = 0;
    let iva21 = 0;

    filas.forEach((fila) => {
      const subtotal = toNum($('.input-subtotal-hidden', fila)?.value);
      const iva = toNum($('.input-iva', fila)?.value);

      subtotalGeneral += subtotal;
      if (Math.abs(iva - 10.5) < 0.01) iva105 += subtotal * 0.105;
      if (Math.abs(iva - 21) < 0.01) iva21 += subtotal * 0.21;
    });

    const porcentajeBonificacion = toNum(document.getElementById('porcentajeBonificacion')?.value);
    const importeBonif = subtotalGeneral * (porcentajeBonificacion / 100);
    const neto = subtotalGeneral - importeBonif;
    const total = neto + iva105 + iva21;

    let totalUsd = null;
    let cotizacionDolar = null;

    if (esModoEdicionFactura()) {
      const cotGuardada = Number(state.facturaCotizacionDolarGuardada);
      const totalUsdGuardado = Number(state.facturaTotalUsdGuardado);
      cotizacionDolar = Number.isFinite(cotGuardada) && cotGuardada > 0 ? cotGuardada : null;
      totalUsd = Number.isFinite(totalUsdGuardado) ? totalUsdGuardado : null;
    } else {
      cotizacionDolar = obtenerCotizacionDolarVentaActualCliente();
      totalUsd = cotizacionDolar ? (total / cotizacionDolar) : null;
    }

    const assignText = (id, v) => {
      const el = document.getElementById(id);
      if (el) el.textContent = formatearNumero(v);
    };

    const assignHidden = (id, v) => {
      const el = document.getElementById(id);
      if (el) el.value = v.toFixed(4);
    };

    assignText('importeBonificacionDisplay', importeBonif);
    assignText('iva105Display', iva105);
    assignText('iva21Display', iva21);
    assignText('netoDisplay', neto);
    assignText('totalDisplay', total);
    assignText('totalUsdDisplay', totalUsd ?? 0);
    assignHidden('importeBonificacion', importeBonif);

    const totalUsdEl = document.getElementById('totalUsdDisplay');
    if (totalUsdEl && totalUsd == null) totalUsdEl.textContent = '—';

    const cotizacionEl = document.getElementById('cotizacionDolarDisplay');
    if (cotizacionEl) cotizacionEl.textContent = formatearCotizacionDolar(cotizacionDolar);
  }

  function prepararCamposFacturaParaSubmit() {
    aplicarNormalizacionNumeroFacturaSiCorresponde();

    if (typeof window.normalizeMoneyInputValue === 'function') {
      $$('#detallesBody tr.detalle-row [data-money-input]').forEach((input) => {
        input.value = window.normalizeMoneyInputValue(
          input.value,
          Number(input.dataset.moneyDecimals)
        );
      });
    }

    $$('#detallesBody tr.detalle-row [name]').forEach((el) => {
      if (el.disabled) {
        el.disabled = false;
        el.dataset.facturaTemporarilyEnabled = '1';
      }
    });
  }

  function sincronizarDetallesFacturaEnFormulario(form) {
    if (!form) return;
    form.querySelectorAll('.factura-detalle-mirror').forEach((el) => el.remove());

    $$('#detallesBody tr.detalle-row').forEach((fila) => {
      const idCodigoInput = $('.input-id-codigo-codigo', fila);
      const valor = fila.dataset.createdEntityId || '';

      if (idCodigoInput) {
        idCodigoInput.value = valor;
        return;
      }

      const index = fila.dataset.index;
      if (index == null) return;

      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = `detalles[${index}][idCodigoCodigo]`;
      input.value = valor;
      input.className = 'factura-detalle-mirror input-id-codigo-codigo';
      fila.appendChild(input);
    });
  }

  function getAltaEntityType(fila) {
    const operacion = $('.input-operacion', fila)?.value || '';
    const de = $('.input-de', fila)?.value || '';
    if (operacion !== 'compra') return '';
    if (de === 'Equipo' || de === 'Herramienta' || de === 'Material') return de;
    return '';
  }

  function verificarRenglonCompletoParaAlta(inputs) {
    const de = inputs.de?.value || '';
    if (inputs.operacion?.value !== 'compra') return false;
    if (!['Equipo', 'Herramienta', 'Material'].includes(de)) return false;
    if (toNum(inputs.cantidad?.value) < 1) return false;
    if (toNum(inputs.precio?.value) <= 0) return false;
    if (de === 'Equipo') return true;

    const fila = inputs.de?.closest('tr');
    if (!String($('.input-concepto', fila)?.value || '').trim()) return false;
    if (toNum($('.input-iva', fila)?.value) <= 0) return false;
    return true;
  }

  function rowIsPending(fila) {
    return fila?.dataset.pendiente === 'true';
  }

  function rowRequiresAlta(fila) {
    return fila?.dataset.requierealta === 'true';
  }

  function getAltaButton(fila) {
    return fila ? fila.querySelector('.btn-alta-equipo') : null;
  }

  function rowIsCompleted(fila) {
    return !!fila?.classList.contains('renglon-completado');
  }

  function rowHasLinkedEquipment(fila) {
    return Number(fila?.dataset.createdEntityId || 0) > 0;
  }

  function bloquearRenglonCompletado(fila) {
    if (!fila || !rowIsCompleted(fila)) return;
    fila.classList.add('renglon-bloqueado');
    const bloquear = (el) => {
      if (!el) return;
      if (el.tagName === 'SELECT') {
        el.style.pointerEvents = 'none';
        el.tabIndex = -1;
        el.setAttribute('aria-disabled', 'true');
        return;
      }
      if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
        if (el.type === 'hidden') return;
        el.readOnly = true;
        el.setAttribute('aria-readonly', 'true');
      }
    };

    bloquear($('.input-operacion', fila));
    bloquear($('.input-de', fila));
    bloquear($('.input-cantidad', fila));

    const btnAlta = getAltaButton(fila);
    if (btnAlta) {
      btnAlta.disabled = true;
      btnAlta.classList.add('btn-alta-equipo-disabled');
      btnAlta.title = 'Renglón ya dado de alta';
      btnAlta.setAttribute('aria-disabled', 'true');
    }
  }

  function aplicarBloqueoRenglonesCompletados() {
    $$('#detallesBody tr.detalle-row.renglon-completado').forEach(bloquearRenglonCompletado);
  }

  function actualizarAccionAltaRenglon(fila) {
    const btn = getAltaButton(fila);
    if (!btn) return;
    const pendiente = rowIsPending(fila);
    const requiere = rowRequiresAlta(fila);
    const vinculoPendiente = fila.dataset.vinculoEquipoPendiente === 'true';
    const operacion = $('.input-operacion', fila)?.value || '';
    const de = $('.input-de', fila)?.value || '';
    const equipoVinculado = de === 'Equipo' && rowHasLinkedEquipment(fila) && operacion === 'mano_obra';
    const sucursalVinculada = de === 'Sucursal' && fila.dataset.vinculoSucursalConfirmado === 'true' && operacion === 'mano_obra';
    if (sucursalVinculada) {
      btn.disabled = true;
      btn.classList.add('btn-alta-equipo-disabled');
      btn.title = 'Ubicación y sector ya vinculados';
      btn.setAttribute('aria-disabled', 'true');
      return;
    }

    const habilitado = pendiente || requiere || vinculoPendiente || equipoVinculado;
    btn.disabled = !habilitado;
    btn.title = equipoVinculado
      ? 'Cambiar equipo vinculado'
      : (vinculoPendiente
      ? (de === 'Sucursal'
        ? 'Vincular ubicación al renglón'
        : 'Vincular equipo al renglón')
      : (pendiente
      ? 'Continuar alta de equipos pendiente'
      : (requiere ? 'Dar de alta equipo' : 'Disponible cuando el renglón requiera alta')));
    btn.classList.toggle('btn-alta-equipo-disabled', !habilitado);
    if (habilitado) btn.removeAttribute('aria-disabled');
    else btn.setAttribute('aria-disabled', 'true');
  }

  function marcarRenglonRequiereAlta(fila, requiere = true) {
    if (!fila) return;
    fila.dataset.requierealta = requiere ? 'true' : 'false';
    fila.classList.toggle('renglon-requiere-alta', !!requiere);
    actualizarAccionAltaRenglon(fila);
  }

  function verificarPendientesRestantes() {
    const filas = $$('#detallesBody tr.detalle-row');
    const hayPendiente = filas.some((fila) => rowIsPending(fila));
    const hayRequiereAlta = filas.some((fila) => rowRequiresAlta(fila));
    const hayVinculoEquipoPendiente = filas.some((fila) => {
      const operacion = $('.input-operacion', fila)?.value || '';
      const de = $('.input-de', fila)?.value || '';
      if (operacion !== 'mano_obra' || de === '') return false;
      if (de === 'Sucursal') return fila.dataset.vinculoSucursalConfirmado !== 'true';
      return de === 'Equipo' && !rowHasLinkedEquipment(fila);
    });
    const bloqueado = hayPendiente || hayRequiereAlta || hayVinculoEquipoPendiente;
    const btn = getAddRowButton();
    if (btn) {
      btn.disabled = bloqueado;
      btn.title = bloqueado ? 'No podés agregar renglones hasta completar el alta o vincular el equipo del renglón actual' : '';
    }
    return bloqueado;
  }

  function marcarRenglonCompletado(index) {
    const fila = $(`#detallesBody tr.detalle-row[data-index="${index}"]`);
    if (!fila) return;

    fila.dataset.pendiente = 'false';
    fila.classList.remove('renglon-pendiente');
    fila.classList.add('renglon-completado');

    bloquearRenglonCompletado(fila);

    const proxy = fila.dataset.iddetalleproxy;
    if (proxy && window.equiposCreadosPorDetalle) delete window.equiposCreadosPorDetalle[proxy];

    marcarRenglonRequiereAlta(fila, false);
    verificarPendientesRestantes();
    toast(`Renglón ${index + 1} completado`, 'success');
  }

  function cerrarConfirmAltaEquiposFactura() {
    if (state.confirmFilaPendiente?.isConnected) {
      marcarRenglonRequiereAlta(state.confirmFilaPendiente, true);
      verificarPendientesRestantes();
      toast('Renglón pendiente de alta de equipo. Usá el botón verde para continuar.', 'warning');
    }
    state.confirmFilaPendiente = null;
    setModalVisible('modalConfirmAltaEquiposFactura', false, true);
  }

  async function iniciarAltaParaFila(fila) {
    if (!fila || !fila.isConnected) return;

    const rowIndex = parseInt(fila.dataset.index || '0', 10);
    const cantidadRaw = toNum($('.input-cantidad', fila)?.value);
    const cantidad = Math.max(1, Math.trunc(cantidadRaw));
    const precioRenglon = toNum($('.input-precio', fila)?.value);
    const porcentajeIva = toNum($('.input-iva', fila)?.value);
    const precioPorEquipo = precioRenglon * (1 + Math.max(0, porcentajeIva) / 100);
    const concepto = ($('.input-concepto', fila)?.value || '').trim();
    const entityType = getAltaEntityType(fila);
    if (!entityType) return;
    const tieneSeries = entityType === 'Material' ? await preguntarMaterialTieneSeries() : false;

    const proxy = `detalle_row_${rowIndex}_${Date.now()}`;
    window.equiposCreadosPorDetalle = window.equiposCreadosPorDetalle || {};
    window.equiposCreadosPorDetalle[proxy] = { creados: 0, total: entityType === 'Equipo' ? cantidad : 1, entityType };

    fila.dataset.pendiente = 'true';
    fila.dataset.iddetalleproxy = proxy;
    fila.dataset.materialTieneSeries = tieneSeries ? 'true' : 'false';
    fila.classList.add('renglon-pendiente');
    marcarRenglonRequiereAlta(fila, false);

    $$('input:not([readonly]), select', fila).forEach((el) => {
      el.disabled = true;
    });

    state.renglonPendienteActualIndex = rowIndex;
    state.equiposPendientes = Array.from({ length: entityType === 'Equipo' ? cantidad : 0 }, (_, i) => ({
      idDetalle: proxy,
      concepto,
      index: i,
      precioPorEquipo: precioPorEquipo > 0 ? Number(precioPorEquipo.toFixed(4)) : 0,
    }));
    state.indiceEquipoActual = 0;
    state.altasPendientes = entityType !== 'Equipo' ? [{
      idDetalle: proxy,
      entityType,
      concepto,
      cantidad,
      precioUnitario: precioRenglon,
      tieneSeries,
    }] : [];
    state.indiceAltaActual = 0;

    verificarPendientesRestantes();
    toast(`Renglón ${rowIndex + 1} pendiente. Iniciá el alta de ${entityType === 'Equipo' ? cantidad + ' equipos' : entityType.toLowerCase()}.`, 'warning');
    if (entityType === 'Equipo') mostrarModalEquipoActual(true);
    else mostrarModalAltaActual(true);
  }

  async function reanudarAltaParaFila(fila) {
    if (!fila || !fila.isConnected || !rowIsPending(fila)) return false;

    const proxy = fila.dataset.iddetalleproxy;
    if (!proxy) return false;

    const tracker = window.equiposCreadosPorDetalle?.[proxy];
    const resumenCount = Array.isArray(obtenerMapResumenEquipos()[proxy]) ? obtenerMapResumenEquipos()[proxy].length : 0;
    const resumenAltas = Array.isArray(obtenerMapResumenAltas()[proxy]) ? obtenerMapResumenAltas()[proxy].length : 0;
    const concepto = ($('.input-concepto', fila)?.value || '').trim();
    const entityType = tracker?.entityType || getAltaEntityType(fila);
    const total = Math.max(1, Math.trunc(tracker?.total || toNum($('.input-cantidad', fila)?.value) || 1));
    const precioRenglon = toNum($('.input-precio', fila)?.value);
    const porcentajeIva = toNum($('.input-iva', fila)?.value);
    const precioPorEquipo = precioRenglon * (1 + Math.max(0, porcentajeIva) / 100);
    const creados = Math.max(0, Math.trunc(Math.max(tracker?.creados || 0, entityType === 'Equipo' ? resumenCount : resumenAltas)));
    const tieneSeries = fila.dataset.materialTieneSeries === 'true';

    state.renglonPendienteActualIndex = parseInt(fila.dataset.index || '0', 10);
    state.equiposPendientes = Array.from({ length: entityType === 'Equipo' ? total : 0 }, (_, i) => ({
      idDetalle: proxy,
      concepto,
      index: i,
      precioPorEquipo: precioPorEquipo > 0 ? Number(precioPorEquipo.toFixed(4)) : 0,
    }));
    state.indiceEquipoActual = Math.min(creados, Math.max(total - 1, 0));
    state.altasPendientes = entityType !== 'Equipo' ? [{
      idDetalle: proxy,
      entityType,
      concepto,
      cantidad: Math.max(1, Math.trunc(toNum($('.input-cantidad', fila)?.value) || 1)),
      precioUnitario: precioRenglon,
      tieneSeries,
    }] : [];
    state.indiceAltaActual = 0;

    marcarRenglonRequiereAlta(fila, false);
    verificarPendientesRestantes();
    if (entityType === 'Equipo') mostrarModalEquipoActual(true);
    else mostrarModalAltaActual(true);
    return true;
  }

  function confirmarAltaEquiposFactura() {
    const fila = state.confirmFilaPendiente;
    if (!fila || !fila.isConnected) {
      cerrarConfirmAltaEquiposFactura();
      return;
    }

    setModalVisible('modalConfirmAltaEquiposFactura', false, true);
    state.confirmFilaPendiente = null;
    void iniciarAltaParaFila(fila);
  }

  function mostrarAlertaCrearEntidad(fila) {
    const rowIndex = parseInt(fila.dataset.index || '0', 10) + 1;
    const cantidadRaw = toNum($('.input-cantidad', fila)?.value);
    const cantidad = Math.max(1, Math.trunc(cantidadRaw));
    const concepto = ($('.input-concepto', fila)?.value || '').trim();
    const entityType = getAltaEntityType(fila);
    const etiqueta = entityType === 'Equipo'
      ? `${cantidad} equipos`
      : `${entityType.toLowerCase()}`;

    marcarRenglonRequiereAlta(fila, true);
    verificarPendientesRestantes();
    state.confirmFilaPendiente = fila;

    const txt = document.getElementById('confirmAltaEquiposTexto');
    if (txt) {
      txt.textContent = `El renglón ${rowIndex} requiere dar de alta ${etiqueta} de "${concepto}".`;
    }

    const btn = document.getElementById('btnConfirmAltaEquiposFactura');
    if (btn) btn.onclick = confirmarAltaEquiposFactura;

    setModalVisible('modalConfirmAltaEquiposFactura', true, true);
  }

  function inicializarDetectorRenglon(fila) {
    const inputs = {
      operacion: $('.input-operacion', fila),
      de: $('.input-de', fila),
      cantidad: $('.input-cantidad', fila),
      precio: $('.input-precio', fila),
      concepto: $('.input-concepto', fila),
      iva: $('.input-iva', fila),
    };

    const getHash = () => [
      inputs.operacion?.value || '',
      inputs.de?.value || '',
      toNum(inputs.cantidad?.value || 0),
      toNum(inputs.precio?.value || 0),
      (inputs.concepto?.value || '').trim(),
      toNum(inputs.iva?.value || 0),
    ].join('|');
    const detectorState = { alertaTimer: null, vinculoTimer: null };
    estadoDetectorRenglones.set(fila, detectorState);

    const trigger = () => {
      const operacion = inputs.operacion?.value || '';
      if (operacion === 'mano_obra') {
        verificarPendientesRestantes();
        const deActual = inputs.de?.value || '';
        if (deActual === 'Equipo' && fila.dataset.vinculoSucursalConfirmado === 'true') {
          fila.dataset.vinculoSucursalConfirmado = 'false';
          const inputUbicacion = $('.input-ubicacion-id', fila);
          const inputSector = $('.input-sector-id', fila);
          if (inputUbicacion) inputUbicacion.value = '';
          if (inputSector) inputSector.value = '';
          limpiarResumenEquipoVinculado(fila);
        }
        if (deActual === 'Sucursal' && rowHasLinkedEquipment(fila)) {
          fila.dataset.createdEntityId = '';
          fila.dataset.vinculoEquipoConfirmado = 'false';
          const inputEquipo = $('.input-id-codigo-codigo', fila);
          if (inputEquipo) inputEquipo.value = '';
          limpiarResumenEquipoVinculado(fila);
        }
        if (deActual === 'Equipo' && rowHasLinkedEquipment(fila)) return;
        if (deActual === 'Sucursal' && fila.dataset.vinculoSucursalConfirmado === 'true') return;
        if (!inputs.de?.value) {
          if (detectorState.vinculoTimer) clearTimeout(detectorState.vinculoTimer);
          fila.dataset.lastVinculoTriggerHash = '';
          if (fila.dataset.vinculoEquipoPendiente === 'true') {
            marcarRenglonVinculoPendiente(fila, false);
          }
          verificarPendientesRestantes();
          return;
        }
        if (fila.dataset.vinculoEquipoPendiente === 'true') return;
        const completa = Boolean(
          String(inputs.concepto?.value || '').trim()
          && toNum(inputs.cantidad?.value) >= 1
          && toNum(inputs.precio?.value) > 0
        );
        if (!completa) {
          if (detectorState.vinculoTimer) clearTimeout(detectorState.vinculoTimer);
          fila.dataset.lastVinculoTriggerHash = '';
          verificarPendientesRestantes();
          return;
        }

        const hash = getHash();
        if (fila.dataset.lastVinculoTriggerHash === hash) return;
        fila.dataset.lastVinculoTriggerHash = hash;
        if (detectorState.vinculoTimer) clearTimeout(detectorState.vinculoTimer);
        detectorState.vinculoTimer = setTimeout(() => {
          if (!fila.isConnected) return;
          if (inputs.de?.value === 'Equipo' && rowHasLinkedEquipment(fila)) return;
          if (inputs.de?.value === 'Sucursal' && fila.dataset.vinculoSucursalConfirmado === 'true') return;
          if (fila.dataset.lastVinculoTriggerHash !== hash) return;
          if (inputs.de?.value === 'Sucursal') {
            void abrirModalVincularSucursalFactura(fila);
          } else {
            void solicitarVinculoEquipoFactura(fila);
          }
        }, 700);
        return;
      }

      if (detectorState.vinculoTimer) clearTimeout(detectorState.vinculoTimer);
      if (rowIsCompleted(fila) || rowIsPending(fila)) return;
      const cumple = verificarRenglonCompletoParaAlta(inputs);
      if (!cumple) {
        if (detectorState.alertaTimer) clearTimeout(detectorState.alertaTimer);
        fila.dataset.lastTriggerHash = '';
        marcarRenglonRequiereAlta(fila, false);
        verificarPendientesRestantes();
        return;
      }
      const hash = getHash();
      if (fila.dataset.lastTriggerHash === hash) return;
      fila.dataset.lastTriggerHash = hash;
      if (detectorState.alertaTimer) clearTimeout(detectorState.alertaTimer);
      // Timeout para no interrumpir cuando el usuario recién termina de cargar precio.
      detectorState.alertaTimer = setTimeout(() => {
        if (!fila.isConnected || rowIsPending(fila)) return;
        if (fila.dataset.lastTriggerHash !== hash) return;
        mostrarAlertaCrearEntidad(fila);
      }, 2500);
    };

    // Flexible: no disparar mientras escribe, solo al confirmar/terminar el campo.
    [inputs.operacion, inputs.de, inputs.cantidad, inputs.precio, inputs.concepto, inputs.iva].forEach((el) => {
      if (!el) return;
      el.addEventListener('change', trigger);
      if (el === inputs.cantidad || el === inputs.precio || el === inputs.concepto) el.addEventListener('blur', trigger);
    });
  }

  function detalleRowHtml(index) {
    return `
      <td>
        <select name="detalles[${index}][operacion]" class="form-control input-operacion" onchange="cambiarOperacion(this)">
          <option value="">--</option>
          <option value="compra">Compra</option>
          <option value="mano_obra">Mano de obra</option>
        </select>
      </td>
      <td>
        <select name="detalles[${index}][de]" class="form-control input-de" disabled>
          <option value="">--</option>
        </select>
      </td>
      <td>
        <input type="number" name="detalles[${index}][cantidad]" value="1" min="0.1" step="0.1"
          class="form-control input-cantidad text-right"
          onchange="calcularSubtotalFila(this)" oninput="validarCantidad(this); calcularSubtotalFila(this)" required>
      </td>
      <td>
        <input type="text" name="detalles[${index}][concepto]" maxlength="150" class="form-control input-concepto" required>
      </td>
      <td>
        <input type="text" inputmode="decimal" name="detalles[${index}][precioUnitario]" value="" data-money-input="true" data-money-decimals="4"
          class="form-control input-precio text-right" required>
      </td>
      <td>
        <select name="detalles[${index}][porcentajeIva]" class="form-control input-iva" onchange="recalcularTotales()" oninput="recalcularTotales()">
          <option value="">--</option>
          <option value="10.5">10.5%</option>
          <option value="21">21%</option>
        </select>
      </td>
      <td>
        <input type="number" name="detalles[${index}][porcentajeDto]" value="0" min="0" max="100" step="0.0001"
          class="form-control input-bonif text-right"
          onchange="calcularSubtotalFila(this)" oninput="calcularSubtotalFila(this)">
      </td>
      <td>
        <input type="text" name="detalles[${index}][obra]" maxlength="100" class="form-control input-obra">
        <input type="hidden" name="detalles[${index}][idCodigoCodigo]" class="input-id-codigo-codigo" value="">
        <input type="hidden" name="detalles[${index}][ubicacion_id]" class="input-ubicacion-id" value="">
        <input type="hidden" name="detalles[${index}][sector_id]" class="input-sector-id" value="">
      </td>
      <td>
        <input type="text" class="form-control input-subtotal text-right" value="0,00" readonly>
        <input type="hidden" name="detalles[${index}][subtotal]" class="input-subtotal-hidden" value="0">
      </td>
      <td class="text-center">
        <div class="acciones-renglon">
        <button type="button" class="btn-icon btn-delete" onclick="eliminarDetalleFila(this)" title="Eliminar">
          <i class="fas fa-times"></i>
        </button>
        <button type="button" class="btn-icon btn-alta-equipo btn-alta-equipo-disabled" onclick="abrirAltaEquipoPendiente(this)" title="Disponible cuando el renglón requiera alta o esté pendiente" disabled>
          <i class="fas fa-check"></i>
        </button>
        </div>
      </td>
    `;
  }

  function agregarDetalleFila() {
    if (!state.cargandoDetallesFactura && verificarPendientesRestantes()) {
      toast('Complete equipos del renglón pendiente primero', 'warning');
      return false;
    }

    const filas = $$('#detallesBody tr.detalle-row');
    const primeraIncompleta = filas.find((fila) => {
      if (rowIsCompleted(fila)) return false;
      const operacion = $('.input-operacion', fila)?.value || '';
      const de = $('.input-de', fila)?.value || '';
      const cantidad = toNum($('.input-cantidad', fila)?.value);
      const concepto = ($('.input-concepto', fila)?.value || '').trim();
      const precio = toNum($('.input-precio', fila)?.value);

      if (!operacion || !concepto || cantidad < 1 || precio <= 0) return true;
      if (operacion === 'compra' && ['Equipo', 'Herramienta', 'Material'].includes(de)) return !rowIsCompleted(fila);
      return false;
    });
    if (primeraIncompleta) {
      const idx = parseInt(primeraIncompleta.dataset.index || '0', 10) + 1;
      toast(`Completá el renglón ${idx} antes de agregar otro`, 'warning');
      return false;
    }

    const tbody = document.getElementById('detallesBody');
    if (!tbody) return false;

    const index = filas.length;
    const fila = document.createElement('tr');
    fila.className = 'detalle-row';
    fila.dataset.index = String(index);
    fila.innerHTML = detalleRowHtml(index);

    tbody.appendChild(fila);
    inicializarDetectorRenglon(fila);
    recalcularTotales();
    return true;
  }

  function renumerarIndicesFilas() {
    $$('#detallesBody tr.detalle-row').forEach((fila, index) => {
      fila.dataset.index = String(index);
      $$('[name^="detalles["]', fila).forEach((el) => {
        el.name = el.name.replace(/detalles\[\d+\]/, `detalles[${index}]`);
      });
      const resumenVinculado = fila.nextElementSibling;
      if (resumenVinculado?.classList.contains('detalle-row-equipo-vinculado')) {
        resumenVinculado.dataset.parentIndex = String(index);
      }
    });
    aplicarBloqueoRenglonesCompletados();
  }

  async function eliminarDetalleFila(btn) {
    const fila = btn?.closest('tr');
    if (!fila) return;

    const pending = rowIsPending(fila);
    const proxy = fila.dataset.iddetalleproxy;
    const mapResumen = obtenerMapResumenEquipos();
    const resumenCount = Array.isArray(mapResumen[proxy]) ? mapResumen[proxy].length : 0;
    const mapResumenAltas = obtenerMapResumenAltas();
    const resumenAltasCount = Array.isArray(mapResumenAltas[proxy]) ? mapResumenAltas[proxy].length : 0;
    const tracker = proxy && window.equiposCreadosPorDetalle ? window.equiposCreadosPorDetalle[proxy] : null;
    const totalAsociados = Math.max(
      tracker?.total || 0,
      tracker?.creados || 0,
      resumenCount,
      resumenAltasCount,
    );
    const creados = Math.max(tracker?.creados || 0, resumenCount, resumenAltasCount);
    const pendientes = Math.max(0, totalAsociados - creados);
    const entityType = tracker?.entityType || getAltaEntityType(fila) || 'Equipo';
    const entityLabel = entityType === 'Equipo' ? 'equipo(s)' : `${entityType.toLowerCase()}(s)`;
    const mensaje = totalAsociados > 0
      ? `Este renglón tiene ${totalAsociados} ${entityLabel} asociado(s).\nCreados: ${creados} | Pendientes: ${pendientes}\nSi continuás, se eliminará el renglón y su referencia.`
      : '¿Seguro que querés eliminar este renglón?';

    const confirmado = await confirmarAccion({
      titulo: 'Eliminar renglón',
      texto: mensaje,
      textoAceptar: 'Sí, eliminar',
      textoCancelar: 'No, mantener',
      peligro: true,
    });
    if (!confirmado) return;

    try {
      if (entityType === 'Equipo') {
        const res = await eliminarEquiposRealesPorProxy(proxy);
        if (res.deleted > 0) toast(`Se eliminaron ${res.deleted} equipo(s) asociados`, 'info');
      } else {
        const res = await eliminarAltasRealesPorProxy(proxy, entityType);
        if (res.deleted > 0) toast(`Se eliminaron ${res.deleted} ${entityType.toLowerCase()}(s) asociado(s)`, 'info');
      }
    } catch (e) {
      toast(`No se puede eliminar el renglón: ${e.message}`, 'error');
      return;
    }

    if (pending && proxy && window.equiposCreadosPorDetalle) {
      delete window.equiposCreadosPorDetalle[proxy];
      state.equiposPendientes = state.equiposPendientes.filter((e) => e.idDetalle !== proxy);
      state.altasPendientes = state.altasPendientes.filter((e) => e.idDetalle !== proxy);
      if (state.indiceEquipoActual >= state.equiposPendientes.length) state.indiceEquipoActual = 0;
    }
    if (proxy) limpiarResumenEquiposPorProxy(proxy);
    if (proxy) limpiarResumenAltasPorProxy(proxy);
    limpiarResumenEquipoVinculado(fila);

    fila.remove();
    renumerarIndicesFilas();
    if (state.confirmFilaPendiente === fila) state.confirmFilaPendiente = null;
    verificarPendientesRestantes();
    recalcularTotales();
    toast('Renglón eliminado correctamente', 'success');
  }

  function abrirAltaEquipoPendiente(btn) {
    const fila = btn?.closest('tr');
    if (!fila) return;
    if ($('.input-operacion', fila)?.value === 'mano_obra') {
      if ($('.input-de', fila)?.value === 'Sucursal') {
        if (fila.dataset.vinculoSucursalConfirmado === 'true') return;
        void abrirModalVincularSucursalFactura(fila);
      } else {
        void abrirModalVincularEquipoFactura(fila);
      }
      return;
    }
    if (rowIsPending(fila)) {
      void reanudarAltaParaFila(fila);
      return;
    }
    state.confirmFilaPendiente = null;
    void iniciarAltaParaFila(fila);
  }

  function abrirModalCrear() {
    forceCerrarTodosLosModales();

    const form = document.getElementById('formFactura');
    if (!form) return;

    form.reset();
    form.action = obtenerRutaFactura('crear');

    const facturaId = document.getElementById('factura_id');
    const method = document.getElementById('form_method');
    const title = document.getElementById('modalFacturaTitle');
    const submit = document.getElementById('btnSubmitFactura');
    const tbody = document.getElementById('detallesBody');

    if (facturaId) facturaId.value = '';
    if (method) method.value = '';
    if (title) title.textContent = 'Nueva Factura';
    if (submit) submit.textContent = 'Guardar';
    if (tbody) tbody.innerHTML = '';
    state.cargandoDetallesFactura = false;

    state.equiposPendientes = [];
    state.altasPendientes = [];
    state.indiceEquipoActual = 0;
    state.indiceAltaActual = 0;
    state.datosEquipoAnterior = null;
    state.datosAltaAnterior = null;
    state.facturaCotizacionDolarGuardada = null;
    state.facturaTotalUsdGuardado = null;

    window.equiposPorCrear = [];
    window.idFacturaActual = null;
    window.idProveedorActual = null;

    agregarDetalleFila();
    resetearTotales();

    const inputNumero = document.getElementById('numero');
    if (inputNumero) inputNumero.value = '';

    vaciarColaPdfsLocalesSinRepintado();
    renderAdjuntosExistentesFactura([], null, null);

    setModalVisible('modalFactura', true);
  }

  function cargarDatosFacturaEnFormulario(data, id) {
    const setVal = (idEl, val) => {
      const el = document.getElementById(idEl);
      if (el) el.value = val ?? '';
    };

    setVal('factura_id', data.idFactura);
    setVal('form_method', 'PUT');
    setVal('numero', data.numero);
    setVal('fecha', data.fecha);
    setVal('observacion', data.observacion);
    setVal('idOrdenDeCompra', data.idOrdenDeCompra);
    setVal('idPresupuesto', data.idPresupuesto);
    setVal('obra', data.obra);
    setVal('descripcion_contenido', data.descripcion_contenido);
    setVal('porcentajeBonificacion', data.porcentajeBonificacion || 0);
    setVal('idProveedor', data.idProveedor);

    const cotizacionGuardada = Number(data.cotizacionDolar);
    const totalUsdGuardado = Number(data.totalUsd);
    state.facturaCotizacionDolarGuardada = Number.isFinite(cotizacionGuardada) && cotizacionGuardada > 0
      ? cotizacionGuardada
      : null;
    state.facturaTotalUsdGuardado = Number.isFinite(totalUsdGuardado) ? totalUsdGuardado : null;

    const tbody = document.getElementById('detallesBody');
    if (!tbody) return;
    tbody.innerHTML = '';
    state.cargandoDetallesFactura = true;
    window.equiposCreadosPorDetalle = {};
    window.equiposResumenPorDetalle = {};
    window.altasResumenPorDetalle = {};

    const detallesConAltas = Array.isArray(data.detalles_con_altas) ? data.detalles_con_altas : [];
    const detallesConAltasMap = {};
    detallesConAltas.forEach((item) => {
      const key = item?.detalle?.idFacturaDet;
      if (key != null) detallesConAltasMap[String(key)] = item;
    });

    (data.detalles || []).forEach((detalle, idx) => {
      agregarDetalleFila();
      const fila = tbody.lastElementChild;
      if (!fila) return;

      const operacion = $('.input-operacion', fila);
      if (operacion) {
        operacion.value = detalle.operacion || '';
        cambiarOperacion(operacion);
      }

      const assign = (cls, val) => {
        const el = $(cls, fila);
        if (el) el.value = val ?? '';
      };

      assign('.input-de', detalle.de || '');
      assign('.input-cantidad', detalle.cantidad || 1);
      assign('.input-concepto', detalle.concepto || '');
      assign('.input-precio', detalle.precioUnitario || 0);
      if (typeof window.formatMoneyInput === 'function') {
        window.formatMoneyInput($('.input-precio', fila));
      }
      assign('.input-iva', detalle.porcentajeIva || '');
      assign('.input-bonif', detalle.porcentajeDto || 0);
      assign('.input-obra', detalle.obra || '');
      assign('.input-ubicacion-id', detalle.ubicacionVinculada?.id || '');
      assign('.input-sector-id', detalle.sectorVinculado?.id || '');
      const idEquipoVinculado = Number(detalle.idCodigoCodigo || 0);
      if (idEquipoVinculado > 0) {
        fila.dataset.createdEntityId = String(detalle.idCodigoCodigo);
        if (detalle.operacion === 'mano_obra') {
          fila.dataset.vinculoEquipoConfirmado = 'true';
          fila.classList.add('renglon-completado');
          if (detalle.equipoVinculado) {
            fila.dataset.equipoVinculoResumen = `${detalle.equipoVinculado.id} - ${detalle.equipoVinculado.serie}`;
            fila.dataset.equipoVinculoTipo = detalle.equipoVinculado.tipo || '';
            renderResumenEquipoVinculado(fila, detalle.equipoVinculado);
          }
        }
      } else if (detalle.operacion === 'mano_obra' && detalle.de === 'Sucursal') {
        if (detalle.ubicacionVinculada) {
          fila.dataset.vinculoSucursalConfirmado = 'true';
          fila.dataset.ubicacionVinculoResumen = `${detalle.ubicacionVinculada.codigo ? detalle.ubicacionVinculada.codigo + ' - ' : ''}${detalle.ubicacionVinculada.nombre}`;
          fila.dataset.sectorVinculoResumen = detalle.sectorVinculado?.nombre || '';
          renderResumenManoObraSucursal(
            fila,
            detalle.ubicacionVinculada,
            detalle.sectorVinculado?.nombre || ''
          );
        } else {
          marcarRenglonVinculoPendiente(fila, true);
        }
      } else if (detalle.operacion === 'mano_obra' && detalle.de) {
        marcarRenglonVinculoPendiente(fila, true);
      }

      calcularSubtotalFila($('.input-cantidad', fila));

      const detalleAlta = detallesConAltasMap[String(detalle.idFacturaDet)] || null;
      const proxy = `detalle_existente_${detalle.idFacturaDet || idx}`;
      const itemsEquipos = Array.isArray(detalleAlta?.equipos) ? detalleAlta.equipos : [];
      const itemsHerramientas = Array.isArray(detalleAlta?.herramientas) ? detalleAlta.herramientas : [];
      const itemsMateriales = Array.isArray(detalleAlta?.materiales) ? detalleAlta.materiales : [];
      const totalAltas = itemsEquipos.length + itemsHerramientas.length + itemsMateriales.length;

      if (totalAltas > 0) {
        fila.dataset.iddetalleproxy = proxy;
        window.equiposCreadosPorDetalle[proxy] = {
          creados: totalAltas,
          total: totalAltas,
          entityType: detalle.de || '',
        };

        if (itemsEquipos.length) {
          obtenerMapResumenEquipos()[proxy] = itemsEquipos.map((e) => ({
            id: e.id,
            serie: e.serie,
            tipo: e.tipo,
          }));
          renderResumenEquiposPorProxy(proxy);
        }

        const altas = [];
        itemsHerramientas.forEach((h) => {
          altas.push({
            id: h.id,
            entityLabel: 'Herramienta',
            descripcion: h.descripcion,
            familia: h.familia,
            marca: h.marca,
            modelo: h.modelo,
          });
        });
        itemsMateriales.forEach((m) => {
          altas.push({
            id: m.id,
            entityLabel: 'Material',
            descripcion: m.descripcion,
            familia: m.familia,
            marca: m.marca,
            modelo: m.modelo,
            stock: m.cantidad_alta ?? m.stock,
          });
        });
        if (altas.length) {
          obtenerMapResumenAltas()[proxy] = altas;
          renderResumenAltasPorProxy(proxy);
        }

        const rowIdx = parseInt(fila.dataset.index || '-1', 10);
        if (rowIdx >= 0) marcarRenglonCompletado(rowIdx);
      }
    });

    state.cargandoDetallesFactura = false;
    $$('#detallesBody tr.detalle-row').forEach((fila) => {
      actualizarAccionAltaRenglon(fila);
      const operacion = $('.input-operacion', fila)?.value || '';
      const de = $('.input-de', fila)?.value || '';
      if (operacion === 'mano_obra' && de !== '') {
        if (de === 'Sucursal' && fila.dataset.vinculoSucursalConfirmado !== 'true') {
          marcarRenglonVinculoPendiente(fila, true);
        } else if (de === 'Equipo' && !rowHasLinkedEquipment(fila)) {
          marcarRenglonVinculoPendiente(fila, true);
        }
      }
    });

    aplicarBloqueoRenglonesCompletados();
    verificarPendientesRestantes();

    recalcularTotales();

    vaciarColaPdfsLocalesSinRepintado();
    renderAdjuntosExistentesFactura(data.pdfs || [], id, data.numero);

    const title = document.getElementById('modalFacturaTitle');
    const form = document.getElementById('formFactura');
    const submit = document.getElementById('btnSubmitFactura');

    if (title) title.textContent = 'Editar Factura';
    if (form) form.action = `/facturas/${id}/actualizar`;
    if (submit) submit.textContent = 'Guardar';
  }

  function abrirModalEditar(id) {
    forceCerrarTodosLosModales();

    fetch(`/facturas/${id}`, {
      headers: CrudCommon.jsonHeaders(),
    })
      .then((r) => {
        if (!r.ok) throw new Error(`Error ${r.status}`);
        return r.json();
      })
      .then((data) => {
        if (data.error) throw new Error(data.message || data.error);
        cargarDatosFacturaEnFormulario(data, id);
        setModalVisible('modalFactura', true);
      })
      .catch((e) => toast(`Error al cargar factura: ${e.message}`, 'error'));
  }

  function verDetalles(id) {
    forceCerrarTodosLosModales();

    const modal = ensureFacturaDetalleModal();
    const content = document.getElementById('facturaDetalleContentDynamic');

    if (!modal) {
      toast('No se encontró el modal de detalle de factura.', 'error');
      return;
    }

    if (!content) {
      toast('No se encontró el contenedor del detalle de factura.', 'error');
      return;
    }

    fetch(`/facturas/${id}`, {
      headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
    })
      .then((r) => {
        if (!r.ok) throw new Error(`Error ${r.status}`);
        return r.json();
      })
      .then((data) => {
        if (data.error) throw new Error(data.message || data.error);

        const listaPdfs = Array.isArray(data.pdfs) ? data.pdfs : [];
        const pdfDetalleMosaicoHtml =
          listaPdfs.length === 0
            ? ''
            : (() => {
                const tiles = listaPdfs
                  .map((p) => {
                    const peso = formatBytesFacturaPdfSinParentesis(p.tamano_bytes);
                    const meta = [peso, p.created_at ? String(p.created_at) : ''].filter(Boolean).join(' · ');
                    const tit = escapeHtml(p.nombre_original || 'PDF');
                    const slug = slugNombrePdfParaUrlFactura(p.nombre_original, data.numero, p.idFacturaPdf);
                    const pdfHref = `/facturas/${data.idFactura}/pdfs/${p.idFacturaPdf}/${encodeURIComponent(slug)}`;
                    return `
                    <a class="factura-pdf-tile factura-pdf-tile--detalle" href="${pdfHref}" target="_blank" rel="noopener" title="Abrir en otra pestaña">
                      <span class="factura-pdf-tile-icon" aria-hidden="true">📄</span>
                      <span class="factura-pdf-tile-name">${tit}</span>
                      <span class="factura-pdf-tile-meta">${escapeHtml(meta)}</span>
                    </a>`;
                  })
                  .join('');
                return `
                <div class="factura-upload-pdfs-card factura-upload-pdfs-card--solo-mosaico">
                  <span class="factura-pdf-list-label">PDF de la factura</span>
                  <div class="factura-pdf-tiles-grid factura-pdf-tiles-grid--detalle">${tiles}</div>
                </div>`;
              })();

        let detailsReadonly = '';
        const detallesConAltas = Array.isArray(data.detalles_con_altas) ? data.detalles_con_altas : [];
        const detallesConAltasMap = {};
        detallesConAltas.forEach((item) => {
          const key = item?.detalle?.idFacturaDet;
          if (key != null) detallesConAltasMap[String(key)] = item;
        });
        
        (data.detalles || []).forEach((d) => {
          const item = detallesConAltasMap[String(d.idFacturaDet)] || {};
          const equipos = item.equipos || [];
          const herramientas = item.herramientas || [];
          const materiales = item.materiales || [];
          const operacionLabel = d.operacion === 'mano_obra'
            ? 'Mano de obra'
            : (d.operacion === 'compra' ? 'Compra' : d.operacion || '');
          
          detailsReadonly += `
            <tr class="detalle-row factura-detalle-readonly-row">
              <td><input type="text" class="form-control" value="${escapeHtml(operacionLabel)}" readonly></td>
              <td><input type="text" class="form-control" value="${escapeHtml(d.de || '')}" readonly></td>
              <td><input type="text" class="form-control text-right" value="${escapeHtml(d.cantidad || 0)}" readonly></td>
              <td><input type="text" class="form-control" value="${escapeHtml(d.concepto || '')}" readonly></td>
              <td><input type="text" class="form-control text-right" value="${formatearNumero(d.precioUnitario)}" readonly></td>
              <td><input type="text" class="form-control text-right" value="${escapeHtml(d.porcentajeIva || 0)}%" readonly></td>
              <td><input type="text" class="form-control text-right" value="${escapeHtml(d.porcentajeDto || 0)}%" readonly></td>
              <td><input type="text" class="form-control" value="${escapeHtml(d.obra || '')}" readonly></td>
              <td><input type="text" class="form-control text-right" value="${formatearNumero(d.subtotal)}" readonly></td>
            </tr>
          `;
          
          // Resumen altas (verde como en edición)
          if (equipos.length > 0) {
            const equiposHtml = equipos.map((e) => `
              <div style="padding: 2px 0;">
                <strong>Equipo:</strong> ID ${escapeHtml(e.id)} - ${escapeHtml(e.serie)} - ${escapeHtml(e.tipo)}
              </div>
            `).join('');

            detailsReadonly += `
              <tr class="detalle-row-equipos-readonly">
                <td colspan="9">
                  ${equiposHtml}
                </td>
              </tr>
            `;
          }

          if (d.operacion === 'mano_obra' && d.equipoVinculado) {
            const equipo = d.equipoVinculado;
            detailsReadonly += `
              <tr class="detalle-row-equipos-readonly">
                <td colspan="9">
                  <div style="padding: 2px 0;">
                    <strong>Equipo vinculado:</strong> ID ${escapeHtml(equipo.id)} - ${escapeHtml(equipo.serie)} - ${escapeHtml(equipo.tipo)}
                  </div>
                </td>
              </tr>
            `;
          }

          if (herramientas.length > 0) {
            let herramientasHtml = herramientas.map(h => `
              <div style="padding: 2px 0;">
                <strong>Herramienta:</strong> ID ${h.id} - ${escapeHtml(h.descripcion)} - ${escapeHtml(h.familia)} / ${escapeHtml(h.marca)} / ${escapeHtml(h.modelo)}
              </div>
            `).join('');

            detailsReadonly += `
              <tr class="detalle-row-equipos-readonly">
                <td colspan="9" style="padding: 5px 10px; background: #e8f5e8; font-size: 0.85em;">
                  ${herramientasHtml}
                </td>
              </tr>
            `;
          }

          if (materiales.length > 0) {
            let materialesHtml = materiales.map(m => `
              <div style="padding: 2px 0;">
                <strong>Material:</strong> ID ${m.id} - ${escapeHtml(m.descripcion)} - ${escapeHtml(m.familia)} / ${escapeHtml(m.marca)} / ${escapeHtml(m.modelo)} - Cantidad: ${escapeHtml(m.cantidad_alta ?? '')}
              </div>
            `).join('');

            detailsReadonly += `
              <tr class="detalle-row-equipos-readonly">
                <td colspan="9" style="padding: 5px 10px; background: #e8f5e8; font-size: 0.85em;">
                  ${materialesHtml}
                </td>
              </tr>
            `;
          }
        });

        const html = `
          <div class="factura-detalle factura-detalle-readonly">
            <div class="datos-factura">
              <div class="form-row">
                <div class="form-group">
                  <label>ID</label>
                  <input type="text" class="form-control" value="${escapeHtml(data.idFactura)}" readonly>
                </div>
                <div class="form-group">
                  <label>Número de Factura</label>
                  <input type="text" class="form-control" value="${escapeHtml(data.numero)}" readonly>
                </div>
                <div class="form-group">
                  <label>Fecha</label>
                  <input type="text" class="form-control" value="${formatDateAr(data.fecha)}" readonly>
                </div>
                <div class="form-group flex-2">
                  <label>Proveedor</label>
                  <input type="text" class="form-control" value="${escapeHtml(data.proveedor || 'N/A')}" readonly>
                </div>
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label>Orden de Compra</label>
                  <input type="text" class="form-control" value="${escapeHtml(data.idOrdenDeCompra || '')}" readonly>
                </div>
                <div class="form-group">
                  <label>Presupuesto</label>
                  <input type="text" class="form-control" value="${escapeHtml(data.idPresupuesto || '')}" readonly>
                </div>
                <div class="form-group">
                  <label>Obra</label>
                  <input type="text" class="form-control" value="${escapeHtml(data.obra || '')}" readonly>
                </div>
              </div>
              <div class="form-group">
                <label>Descripción del Contenido</label>
                <textarea class="form-control" rows="2" readonly>${escapeHtml(data.descripcion_contenido || '')}</textarea>
              </div>
            </div>

            <div class="detalles-section">
              <div class="section-header">
                <h6>Equipos/Items de la Factura</h6>
              </div>
              ${detailsReadonly ? `
                <table class="detalles-table factura-detalle-readonly-table">
                  <thead>
                    <tr>
                      <th width="100">Operación</th>
                      <th width="120">De...</th>
                      <th width="70">Cantidad</th>
                      <th>Concepto</th>
                      <th width="100">Precio Unit.</th>
                      <th width="80">% IVA</th>
                      <th width="70">% Bonif</th>
                      <th width="100">Obra</th>
                      <th width="100">SubTotal</th>
                    </tr>
                  </thead>
                  <tbody>${detailsReadonly}</tbody>
                </table>
              ` : '<div class="factura-detalle-vacio">Esta factura no tiene renglones cargados.</div>'}
            </div>

            <div class="totales-panel-redisenado factura-detalle-totales">
              <div class="totales-grid">
                <div class="totales-item bonificacion">
                  <div class="totales-item-header"><label>Bonificación</label></div>
                  <div class="totales-item-content">
                    <div class="totales-input-group">
                      <span class="label">% Bon. Vuelta</span>
                      <input type="text" class="form-control" value="${formatearNumero(data.porcentajeBonificacion)}" readonly>
                    </div>
                    <div class="totales-display">
                      <span class="label">Importe</span>
                      <span class="valor">${formatearNumero(data.importeBonificacion)}</span>
                    </div>
                  </div>
                </div>
                <div class="totales-item iva">
                  <div class="totales-item-header"><label>IVA</label></div>
                  <div class="totales-item-content">
                    <div class="totales-display">
                      <span class="label">IVA 10.5%</span>
                      <span class="valor">${formatearNumero(data.iva105)}</span>
                    </div>
                    <div class="totales-display">
                      <span class="label">IVA 21%</span>
                      <span class="valor">${formatearNumero(data.iva21)}</span>
                    </div>
                  </div>
                </div>
                <div class="totales-item totales">
                  <div class="totales-item-header"><label>Totales</label></div>
                  <div class="totales-item-content">
                    <div class="totales-display neto">
                      <span class="label">Neto</span>
                      <span class="valor">${formatearNumero(data.neto)}</span>
                    </div>
                    <div class="totales-display total-final">
                      <span class="label">TOTAL</span>
                      <span class="valor">${formatearNumero(data.total)}</span>
                    </div>
                    <div class="totales-display total-final">
                      <span class="label">TOTAL USD</span>
                      <span class="valor">${data.totalUsd != null ? formatearNumero(data.totalUsd) : '—'}</span>
                    </div>
                    <div class="totales-display">
                      <span class="label">Cotización USD</span>
                      <span class="valor">${data.cotizacionDolar != null ? formatearCotizacionDolar(data.cotizacionDolar) : '—'}</span>
                    </div>
                  </div>
                </div>
              </div>
              <div class="observacion-section">
                <div class="form-group">
                  <label>Observación General</label>
                  <textarea class="form-control" rows="2" readonly>${escapeHtml(data.observacion || '')}</textarea>
                </div>
              </div>
              ${pdfDetalleMosaicoHtml}
            </div>
          </div>
        `;

        content.innerHTML = html;
        setModalVisible('modalVerFacturaDynamic', true, true);
        setTimeout(() => modal.querySelector('.modal-cerrar, .btn')?.focus(), 30);
      })
      .catch((e) => toast(`Error al ver detalles: ${e.message}`, 'error'));
  }

  function abrirModalBaja(id, numero) {
    forceCerrarTodosLosModales();
    const form = document.getElementById('formBajaFactura');
    const idInput = document.getElementById('baja_id');
    const nro = document.getElementById('baja_numero');
    const obs = document.getElementById('baja_observacion');

    if (form) form.action = `/facturas/${id}/baja`;
    if (idInput) idInput.value = id;
    if (nro) nro.textContent = numero;
    if (obs) obs.value = '';

    setModalVisible('modalBajaFactura', true);
    return false;
  }

  function getSelectedFacturaRow() {
    if (!state.selectedFacturaId) return null;
    return document.querySelector(`#tablaFacturas tbody tr[data-id="${state.selectedFacturaId}"]`);
  }

  function updateFacturaToolbarState() {
    const row = getSelectedFacturaRow();
    const info = document.getElementById('selectedFacturaInfo');
    const btnDetalle = document.getElementById('btnVerDetalleFactura');
    const btnBaja = document.getElementById('btnBajaFacturaToolbar');
    const enabled = !!row;

    if (info) {
      info.textContent = row
        ? `Factura "${row.dataset.numero}" (${row.dataset.id}) seleccionada`
        : 'Ninguna factura seleccionada';
    }

    if (btnDetalle) btnDetalle.disabled = !enabled;
    if (btnBaja) btnBaja.disabled = !enabled;
  }

  function selectFacturaRow(row) {
    $$(FACTURA_ROW_SELECTOR).forEach((tr) => tr.classList.remove('seleccionado'));
    if (!row) {
      state.selectedFacturaId = null;
      persistFacturaSelection(null);
      updateFacturaToolbarState();
      return;
    }

    row.classList.add('seleccionado');
    state.selectedFacturaId = row.dataset.id || null;
    persistFacturaSelection(state.selectedFacturaId);
    updateFacturaToolbarState();
  }

  function actualizarFilaFactura(factura, crear) {
    const tbody = document.querySelector('#tablaFacturas tbody');
    if (!tbody) return null;
    let row = Array.from(tbody.querySelectorAll('tr[data-id]')).find((candidate) =>
      String(candidate.dataset.id) === String(factura.idFactura)
    );

    if (!row && crear) {
      tbody.querySelector('.td-vacio')?.closest('tr')?.remove();
      row = document.createElement('tr');
      ['id', 'numero', 'fecha', 'proveedor', 'total', 'observacion'].forEach((field) => {
        const cell = document.createElement('td');
        cell.dataset.field = field;
        if (field === 'numero' || field === 'total') {
          cell.appendChild(document.createElement('strong'));
        }
        row.appendChild(cell);
      });
      row.addEventListener('click', () => selectFacturaRow(row));
      row.addEventListener('dblclick', () => verDetalles(row.dataset.id));
      tbody.appendChild(row);
    }
    if (!row) return null;

    row.dataset.id = factura.idFactura;
    row.dataset.numero = factura.numero || '';
    row.dataset.proveedor = factura.proveedor || 'N/A';
    row.dataset.estado = factura.estado || '';
    row.dataset.fecha = factura.fecha || '';
    row.dataset.total = factura.total ?? 0;
    row.dataset.observacion = factura.observacion || '';
    row.dataset.idProveedor = factura.idProveedor || '';

    const fecha = factura.fecha ? formatDateAr(factura.fecha) : '-';
    const total = Number(factura.total || 0).toLocaleString('es-AR', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
    const observacion = Array.from(String(factura.observacion || ''));
    const observacionLimitada = observacion.length > 30
      ? `${observacion.slice(0, 27).join('')}...`
      : observacion.join('');
    const values = {
      id: factura.idFactura,
      numero: factura.numero || '',
      fecha,
      proveedor: factura.proveedor || 'N/A',
      total,
      observacion: observacionLimitada,
    };
    Object.entries(values).forEach(([field, value]) => {
      const cell = row.querySelector(`[data-field="${field}"]`);
      if (!cell) return;
      const strong = cell.querySelector('strong');
      if (strong) strong.textContent = value;
      else cell.textContent = value;
    });

    const params = new URLSearchParams(window.location.search);
    const column = params.get('column') || 'idFactura';
    const direction = params.get('order') || 'desc';
    const rowValue = (candidate) => {
      if (column === 'numero') return candidate.dataset.numero || '';
      if (column === 'fecha') return candidate.dataset.fecha || '';
      if (column === 'total') return Number(candidate.dataset.total || 0);
      return Number(candidate.dataset.id || 0);
    };
    const rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
    rows.sort((a, b) => {
      const aValue = rowValue(a);
      const bValue = rowValue(b);
      const compare = typeof aValue === 'number' && typeof bValue === 'number'
        ? aValue - bValue
        : String(aValue).localeCompare(String(bValue), 'es');
      return direction === 'asc' ? compare : -compare;
    }).forEach((sortedRow) => tbody.appendChild(sortedRow));
    return row;
  }

  function initFacturaToolbar() {
    const page = document.querySelector('.facturas-container');
    if (!page || page.dataset.facturaToolbarBound === '1') return;
    page.dataset.facturaToolbarBound = '1';

    const rows = $$(FACTURA_ROW_SELECTOR);

    rows.forEach((row) => {
      if (!row.hasAttribute('tabindex')) row.setAttribute('tabindex', '-1');
      if (row.dataset.facturaRowBound === '1') return;
      row.dataset.facturaRowBound = '1';

      row.addEventListener('click', () => selectFacturaRow(row));
    });

    const restoredByNumero = applyPendingFacturaNumeroSelection();
    if (restoredByNumero) {
      selectFacturaRow(restoredByNumero);
    } else {
      const persistedId = readPersistedFacturaId();
      if (persistedId) {
        const restoredById = $$(FACTURA_ROW_SELECTOR).find((it) => String(it.dataset.id || '') === String(persistedId)) || null;
        if (restoredById) selectFacturaRow(restoredById);
      }
    }

    const btnDetalle = document.getElementById('btnVerDetalleFactura');
    const btnBaja = document.getElementById('btnBajaFacturaToolbar');

    btnDetalle?.addEventListener('click', () => {
      const row = getSelectedFacturaRow();
      if (row) verDetalles(row.dataset.id);
    });

    btnBaja?.addEventListener('click', async () => {
      const row = getSelectedFacturaRow();
      if (!row) return;
      
      // Chequeo AJAX de equipos vinculados
      try {
        const response = await fetch(`/facturas/${row.dataset.id}/tiene-equipos`, {
          headers: CrudCommon.jsonHeaders(),
        });
        const data = await response.json();

        let confirmarEliminarEquipos = false;
        let mensaje = `¿Eliminar permanentemente la factura ${row.dataset.numero || row.dataset.id}?`;

        if (data.tieneEquipos) {
          const n = typeof data.cantidad === 'number' ? data.cantidad : 0;
          mensaje += `\n\nHay ${n} renglón(es) tipo compra de equipo. Podés elegir borrar también los equipos vinculados por número de factura.`;
          confirmarEliminarEquipos = true;
        }

        mensaje += `\n\nEsta acción no se puede deshacer.`;
        
        const confirmado = await confirmarAccion({
          titulo: 'Eliminar factura',
          texto: mensaje,
          textoAceptar: confirmarEliminarEquipos ? 'Sí, eliminar factura y equipos' : 'Sí, eliminar factura',
          textoCancelar: 'Cancelar',
          peligro: true,
        });
        
        if (!confirmado) return;

        const deleteResponse = await fetch(`/facturas/${row.dataset.id}/baja`, {
          method: 'DELETE',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({ eliminar_equipos: confirmarEliminarEquipos }),
        });
        const result = await deleteResponse.json();
        if (!deleteResponse.ok || !result.success) {
          throw new Error(result.message || 'No se pudo eliminar la factura');
        }
        row.remove();
        selectFacturaRow(null);
        document.querySelector('#tablaFacturas tbody .td-vacio')?.remove();
        if (!document.querySelector('#tablaFacturas tbody tr[data-id]')) {
          const emptyRow = document.createElement('tr');
          emptyRow.innerHTML = '<td colspan="6" class="td-vacio">No hay facturas registradas. Comienza creando una nueva factura.</td>';
          document.querySelector('#tablaFacturas tbody')?.appendChild(emptyRow);
        }
        toast(result.message || 'Factura eliminada correctamente', 'success');
      } catch (error) {
        toast('Error: ' + (error.message || 'No se pudo procesar la factura'), 'error');
      }
    });

    updateFacturaToolbarState();

    if (window.CrudCommon && typeof window.CrudCommon.bindArrowRowNavigation === 'function') {
      window.CrudCommon.bindArrowRowNavigation({
        rowSelector: '#tablaFacturas tbody tr[data-id]',
        getSelectedRow: getSelectedFacturaRow,
        onSelectRow: (row) => selectFacturaRow(row),
      });
    }
  }

  let equipoFacturaMarcasRequestId = 0;
  let equipoFacturaModelosRequestId = 0;

  function cargarMarcasFacturaPorTipoYSeleccionar(idTipo, idMarca = null, callback = null) {
    const select = document.getElementById('equipoFacturaIdMarca');
    if (!select) return;

    const requestId = ++equipoFacturaMarcasRequestId;
    let url = '/marcas/api';
    if (idTipo) {
      url += `?idTipo=${encodeURIComponent(idTipo)}`;
    }

    select.innerHTML = '<option value="">— Seleccionar marca —</option>';
    select.dataset.loading = '1';

    fetch(url, { headers: CrudCommon.jsonHeaders() })
      .then((r) => r.json())
      .then((rows) => {
        if (requestId !== equipoFacturaMarcasRequestId) return;
        rows.forEach((m) => {
          const opt = document.createElement('option');
          opt.value = m.idMarca;
          opt.textContent = m.marca;
          select.appendChild(opt);
        });
        if (idMarca) select.value = String(idMarca);
        select.dataset.loading = '0';
        if (typeof callback === 'function') callback();
      })
      .catch(() => {
        if (requestId !== equipoFacturaMarcasRequestId) return;
        select.dataset.loading = '0';
        toast('Error al cargar marcas', 'error');
      });
  }

  function cargarModelosPorMarcaYTipoYSeleccionar(idMarca, idTipo, idModelo = null) {
    const select = document.getElementById('equipoFacturaIdModelo');
    if (!select) return;

    const requestId = ++equipoFacturaModelosRequestId;
    select.innerHTML = '<option value="">— Seleccionar modelo —</option>';

    if (!idMarca || !idTipo) {
      select.dataset.loading = '0';
      return;
    }

    select.dataset.loading = '1';
    fetch(`/modelos/marca/${idMarca}/tipo/${idTipo}`, { headers: CrudCommon.jsonHeaders() })
      .then((r) => r.json())
      .then((rows) => {
        if (requestId !== equipoFacturaModelosRequestId) return;
        rows.forEach((m) => {
          const opt = document.createElement('option');
          opt.value = m.idModelo;
          opt.textContent = m.modelo;
          select.appendChild(opt);
        });
        if (idModelo) select.value = String(idModelo);
        select.dataset.loading = '0';
      })
      .catch(() => {
        if (requestId !== equipoFacturaModelosRequestId) return;
        select.dataset.loading = '0';
        toast('Error al cargar modelos', 'error');
      });
  }

  function cargarSectoresPorUbicacionYSeleccionar(idUbicacion, idSector = null, callback = null) {
    const select = document.getElementById('equipoFacturaSectorId');
    if (!select) return;

    select.innerHTML = '<option value="">— Sin especificar —</option>';
    if (!idUbicacion) {
      cargarPuestosFacturaPorUbicacionSector('', '', null);
      if (typeof callback === 'function') callback();
      return;
    }

    fetch(`/api/sectores/ubicacion/${idUbicacion}`, { headers: CrudCommon.jsonHeaders() })
      .then((r) => r.json())
      .then((rows) => {
        rows.forEach((s) => {
          const opt = document.createElement('option');
          opt.value = s.id;
          opt.textContent = s.nombre;
          select.appendChild(opt);
        });
        if (idSector) select.value = String(idSector);
        cargarPuestosFacturaPorUbicacionSector(idUbicacion, select.value || '', null);
        if (typeof callback === 'function') callback();
      })
      .catch(() => toast('Error al cargar sectores', 'error'));
  }

  function cargarPuestosFacturaPorUbicacionSector(idUbicacion, idSector, idPuesto = null) {
    const select = document.getElementById('equipoFacturaPuestoId');
    const hint = document.getElementById('equipoFacturaPuestoHint');
    if (!select) return;

    const setHint = (text, required) => {
      if (hint) hint.textContent = text;
      select.required = !!required;
    };

    select.innerHTML = '<option value="">— Sin especificar —</option>';
    select.value = '';
    select.disabled = true;
    setHint('Seleccione ubicación y sector para ver puestos.', false);

    if (!idUbicacion || !idSector) return;

    fetch(`/api/puestos/ubicacion/${encodeURIComponent(idUbicacion)}/sector/${encodeURIComponent(idSector)}`, {
      headers: CrudCommon.jsonHeaders(),
    })
      .then((r) => r.json())
      .then((rows) => {
        const puestos = Array.isArray(rows) ? rows : [];
        if (!puestos.length) {
          setHint('Este sector no tiene puestos creados.', false);
          return;
        }

        puestos.forEach((puesto) => {
          const opt = document.createElement('option');
          opt.value = puesto.id;
          opt.textContent = puesto.nombre || `Puesto #${puesto.id}`;
          select.appendChild(opt);
        });

        select.disabled = false;
        setHint('Seleccione el puesto donde se ubicará el equipo.', true);
        if (idPuesto && Array.from(select.options).some((o) => String(o.value) === String(idPuesto))) {
          select.value = String(idPuesto);
        }
      })
      .catch(() => setHint('No se pudieron cargar los puestos.', false));
  }

  function cargarModelosFactura(idMarca) {
    const idTipo = document.getElementById('equipoFacturaIdTipo')?.value || '';
    cargarModelosPorMarcaYTipoYSeleccionar(idMarca, idTipo, null);
  }

  function cargarSectoresFactura(idUbicacion) {
    cargarSectoresPorUbicacionYSeleccionar(idUbicacion, null);
  }

  function cargarModelosFacturaPorMarcaYSeleccionar(idMarca, idModelo = null) {
    const idTipo = document.getElementById('equipoFacturaIdTipo')?.value || '';
    cargarModelosPorMarcaYTipoYSeleccionar(idMarca, idTipo, idModelo);
  }

  function cargarModelosPorMarcaYSeleccionar(idMarca, idModelo = null) {
    cargarModelosFacturaPorMarcaYSeleccionar(idMarca, idModelo);
  }

  function cargarSectoresFacturaPorUbicacionYSeleccionar(idUbicacion, idSector = null) {
    cargarSectoresPorUbicacionYSeleccionar(idUbicacion, idSector);
  }

  function recargarSelectProveedores(idSeleccionar = null) {
    const target = document.getElementById('idProveedor');
    if (!target) return;

    fetch('/proveedores/api', { headers: CrudCommon.jsonHeaders() })
      .then((r) => r.json())
      .then((rows) => {
        target.innerHTML = '<option value="">Seleccionar proveedor...</option>';
        rows.forEach((p) => {
          const opt = document.createElement('option');
          opt.value = p.idProveedor;
          opt.textContent = p.proveedor;
          target.appendChild(opt);
        });
        if (idSeleccionar) target.value = String(idSeleccionar);
      })
      .catch(() => toast('Error al actualizar proveedores', 'error'));
  }

  function obtenerMapResumenEquipos() {
    window.equiposResumenPorDetalle = window.equiposResumenPorDetalle || {};
    return window.equiposResumenPorDetalle;
  }

  function limpiarResumenEquiposPorProxy(proxy) {
    if (!proxy) return;
    const map = obtenerMapResumenEquipos();
    delete map[proxy];
    const row = document.querySelector(`#detallesBody tr.detalle-row-equipos[data-parent-proxy="${proxy}"]`);
    if (row) row.remove();
  }

  function obtenerMapResumenAltas() {
    window.altasResumenPorDetalle = window.altasResumenPorDetalle || {};
    return window.altasResumenPorDetalle;
  }

  function limpiarResumenAltasPorProxy(proxy) {
    if (!proxy) return;
    const map = obtenerMapResumenAltas();
    delete map[proxy];
    const row = document.querySelector(`#detallesBody tr.detalle-row-altas[data-parent-proxy="${proxy}"]`);
    if (row) row.remove();
  }

  async function eliminarEquiposRealesPorProxy(proxy) {
    if (!proxy) return { ok: true, deleted: 0 };

    const map = obtenerMapResumenEquipos();
    const items = Array.isArray(map[proxy]) ? map[proxy] : [];
    const ids = items
      .map((it) => parseInt(String(it?.id || ''), 10))
      .filter((id) => Number.isInteger(id) && id > 0);

    if (!ids.length) return { ok: true, deleted: 0 };

    const response = await fetch(obtenerRutaEquiposEliminarLote(), {
      method: 'POST',
      headers: CrudCommon.jsonHeaders({
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      }),
      body: JSON.stringify({ ids }),
    });

    let data = null;
    try {
      data = await response.json();
    } catch (e) {
      data = null;
    }

    if (!response.ok || !data?.success) {
      throw new Error(data?.message || `Error HTTP ${response.status}`);
    }

    return { ok: true, deleted: Number(data.deleted || 0) };
  }

  async function eliminarAltasRealesPorProxy(proxy, entityType) {
    if (!proxy || !entityType || entityType === 'Equipo') return { ok: true, deleted: 0 };
    const items = Array.isArray(obtenerMapResumenAltas()[proxy]) ? obtenerMapResumenAltas()[proxy] : [];
    const ids = items
      .map((it) => parseInt(String(it?.id || ''), 10))
      .filter((id) => Number.isInteger(id) && id > 0);
    if (!ids.length) return { ok: true, deleted: 0 };

    let deleted = 0;
    const base = entityType === 'Herramienta' ? '/herramientas' : '/materiales';
    for (const id of ids) {
      const response = await fetch(`${base}/${id}/baja`, {
        method: 'POST',
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
      });
      const data = await response.json().catch(() => null);
      if (!response.ok || !data?.success) {
        throw new Error(data?.message || `Error HTTP ${response.status}`);
      }
      deleted += 1;
    }
    return { ok: true, deleted };
  }

  function renderResumenEquiposPorProxy(proxy) {
    if (!proxy) return;
    const map = obtenerMapResumenEquipos();
    const items = Array.isArray(map[proxy]) ? map[proxy] : [];
    const parentRow = document.querySelector(`#detallesBody tr.detalle-row[data-iddetalleproxy="${proxy}"]`);
    if (!parentRow) return;

    let infoRow = parentRow.nextElementSibling;
    if (!infoRow || !infoRow.classList.contains('detalle-row-equipos') || infoRow.dataset.parentProxy !== proxy) {
      infoRow = document.createElement('tr');
      infoRow.className = 'detalle-row-equipos';
      infoRow.dataset.parentProxy = proxy;
      parentRow.parentNode.insertBefore(infoRow, parentRow.nextSibling);
    }

    if (!items.length) {
      infoRow.remove();
      return;
    }

    const htmlItems = items.map((it) => `
      <div class="equipos-resumen-row">
        <span class="equipos-resumen-col col-id">${escapeHtml(it.id)}</span>
        <span class="equipos-resumen-col col-tipo">${escapeHtml(it.tipo)}</span>
        <span class="equipos-resumen-col col-serie">${escapeHtml(it.serie)}</span>
      </div>
    `).join('');
    infoRow.innerHTML = `
      <td colspan="10">
        <div class="equipos-resumen-wrap">
          <div class="equipos-resumen-head">
            <span class="equipos-resumen-col col-id">ID</span>
            <span class="equipos-resumen-col col-tipo">Tipo</span>
            <span class="equipos-resumen-col col-serie">Serie</span>
          </div>
          ${htmlItems}
        </div>
      </td>
    `;
  }

  function registrarEquipoCreado(proxy, item) {
    if (!proxy) return;
    const map = obtenerMapResumenEquipos();
    map[proxy] = map[proxy] || [];
    map[proxy].push(item);
    renderResumenEquiposPorProxy(proxy);
  }

  function renderResumenAltasPorProxy(proxy) {
    if (!proxy) return;
    const map = obtenerMapResumenAltas();
    const items = Array.isArray(map[proxy]) ? map[proxy] : [];
    const parentRow = document.querySelector(`#detallesBody tr.detalle-row[data-iddetalleproxy="${proxy}"]`);
    if (!parentRow) return;

    let infoRow = parentRow.nextElementSibling;
    while (infoRow && !infoRow.classList.contains('detalle-row') && infoRow.dataset.parentProxy !== proxy) {
      infoRow = infoRow.nextElementSibling;
    }
    if (!infoRow || !infoRow.classList.contains('detalle-row-altas') || infoRow.dataset.parentProxy !== proxy) {
      infoRow = document.createElement('tr');
      infoRow.className = 'detalle-row-altas';
      infoRow.dataset.parentProxy = proxy;
      parentRow.parentNode.insertBefore(infoRow, parentRow.nextSibling);
    }

    if (!items.length) {
      infoRow.remove();
      return;
    }

    const rowsHtml = items.map((it) => {
      const titulo = escapeHtml(it.entityLabel || 'Alta');
      const descripcion = escapeHtml(it.descripcion || '—');
      const familia = escapeHtml(it.familia || '—');
      const marca = escapeHtml(it.marca || '—');
      const modelo = escapeHtml(it.modelo || '—');
      const stock = it.stock == null ? '' : ` | Stock: ${escapeHtml(it.stock)}`;
      return `<div style="padding: 2px 0;"><strong>${titulo}:</strong> ID ${escapeHtml(it.id)} - ${descripcion} - ${familia} / ${marca} / ${modelo}${stock}</div>`;
    }).join('');

    infoRow.innerHTML = `<td colspan="10" style="padding: 5px 10px; background: #e8f5e8; font-size: 0.85em;">${rowsHtml}</td>`;
  }

  function registrarAltaCreada(proxy, item) {
    if (!proxy) return;
    const map = obtenerMapResumenAltas();
    map[proxy] = map[proxy] || [];
    map[proxy].push(item);
    const parentRow = document.querySelector(`#detallesBody tr.detalle-row[data-iddetalleproxy="${proxy}"]`);
    if (parentRow && item?.id != null) {
      parentRow.dataset.createdEntityId = String(item.id);
    }
    renderResumenAltasPorProxy(proxy);
  }

  function abrirModalProveedor(mode = 'crear') {
    const modal = document.getElementById('modalProveedor');
    const titulo = document.getElementById('modalProveedorTitulo');
    const submit = document.getElementById('modalProveedorSubmit');
    const form = document.getElementById('formProveedor');

    if (!modal || !form) return;
    form.reset();
    if (titulo) titulo.textContent = mode === 'crear' ? 'Nuevo Proveedor' : 'Editar Proveedor';
    if (submit) submit.textContent = mode === 'crear' ? 'Crear' : 'Actualizar';
    setModalVisible('modalProveedor', true, true);
  }

  function formProveedorEstaVacio() {
    const ids = [
      'proveedorNombre',
      'proveedorMail',
      'proveedorDireccion',
      'proveedorCiudad',
      'proveedorProvincia',
      'proveedorCodigoPostal',
    ];
    return ids.every((id) => {
      const el = document.getElementById(id);
      return !el || String(el.value || '').trim() === '';
    });
  }

  function cerrarModalProveedor() {
    if (formProveedorEstaVacio()) {
      forceCerrarModal('modalProveedor');
      return Promise.resolve(true);
    }
    return solicitarCierreModal(
      'modalProveedor',
      '¿Cerrar sin guardar el nuevo proveedor?'
    );
  }

  function debugClick(tipo) {
    if (String(tipo || '').toLowerCase() === 'atributo') {
      abrirGestionAtributosDesdeFactura();
      return;
    }
    const modalEquipoFactura = document.getElementById('modalEquipoFactura');
    if (modalEquipoFactura?.classList.contains('show')) {
      modalEquipoFactura.style.display = 'none';
      window.__overlayEquipoFacturaOculto = true;
    }

    const fn = window[`abrirModal${tipo}`];
    if (typeof fn === 'function') {
      fn('crear');
      return;
    }
    toast(`No se encontró abrirModal${tipo}`, 'warning');
  }

  function initRestoreModalEquipoFacturaTrasEntidad() {
    const closeFns = ['cerrarModalMarca', 'cerrarModalModelo', 'cerrarModalUbicacion', 'cerrarModalSector', 'cerrarModalTipo'];

    closeFns.forEach((name) => {
      const original = window[name];
      if (typeof original !== 'function' || original.__wrappedForFactura) return;

      const wrapped = function(...args) {
        const res = original.apply(this, args);
        const modalEquipoFactura = document.getElementById('modalEquipoFactura');
        if (window.__overlayEquipoFacturaOculto && modalEquipoFactura) {
          modalEquipoFactura.style.display = 'flex';
          modalEquipoFactura.classList.add('show');
          modalEquipoFactura.classList.remove('modal-oculto');
          modalEquipoFactura.setAttribute('aria-hidden', 'false');
          window.__overlayEquipoFacturaOculto = false;
        }
        return res;
      };
      wrapped.__wrappedForFactura = true;
      window[name] = wrapped;
    });
  }

  function completarFilaSiCorresponde(idDetalleProxy) {
    if (!idDetalleProxy || !window.equiposCreadosPorDetalle?.[idDetalleProxy]) return;

    const tracker = window.equiposCreadosPorDetalle[idDetalleProxy];
    tracker.creados += 1;

    if (tracker.creados < tracker.total) return;

    const fila = $(`#detallesBody tr.detalle-row[data-iddetalleproxy="${idDetalleProxy}"]`);
    if (!fila) return;

    const idx = parseInt(fila.dataset.index || '-1', 10);
    if (idx >= 0) marcarRenglonCompletado(idx);
  }

  function finalizarColaEquipos() {
    state.equiposPendientes = [];
    state.altasPendientes = [];
    state.indiceEquipoActual = 0;
    state.indiceAltaActual = 0;
    state.creandoEquipo = false;
    state.creandoAlta = false;

    window.equiposPorCrear = [];
    window.idFacturaActual = null;
    window.idProveedorActual = null;

    // Marcar como completado
    localStorage.setItem('equiposFacturaCompletados', 'true');
    
    setModalVisible('modalEquipoFactura', false, true);
    setModalVisible('modalHerramientaFactura', false, true);
    setModalVisible('modalMaterialFactura', false, true);

    fetch('/facturas/limpiar-sesion-equipos', {
      method: 'POST',
      headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
    }).catch(() => {});

    verificarPendientesRestantes();
  }

  function omitirEquipoActualFactura() {
    state.indiceEquipoActual += 1;
    if (state.indiceEquipoActual >= state.equiposPendientes.length) {
      toast('Equipos omitidos. Podés crearlos manualmente luego.', 'info');
      finalizarColaEquipos();
      return;
    }
    mostrarModalEquipoActual(true);
  }

  async function cerrarModalEquipoDesdeFactura() {
    if (state.equiposPendientes.length > state.indiceEquipoActual) {
      const confirmado = await confirmarAccion({
        titulo: 'Cerrar alta de equipos',
        texto: 'Hay equipos pendientes. Si cerrás ahora, se omitirán los restantes. ¿Querés continuar?',
        textoAceptar: 'Sí, cerrar',
        textoCancelar: 'Seguir cargando',
        peligro: false,
      });
      if (!confirmado) return false;
      toast('Equipos pendientes omitidos', 'info');
      finalizarColaEquipos();
      return true;
    }

    const confirmado = await confirmarAccion({
      titulo: 'Cerrar modal',
      texto: '¿Querés cerrar este modal de carga de equipos?',
      textoAceptar: 'Sí, cerrar',
      textoCancelar: 'Seguir editando',
      peligro: false,
    });
    if (!confirmado) return false;
    setModalVisible('modalEquipoFactura', false, true);
    return true;
  }

  function obtenerConfigAltaFactura(entityType) {
    if (entityType === 'Herramienta') {
      return {
        entityType,
        modalId: 'modalHerramientaFactura',
        formId: 'formHerramientaFactura',
        titleInfoId: 'herramientaFacturaRowInfo',
        submitId: 'btnHerramientaFacturaGuardar',
        familiaId: 'herramientaFacturaFamilia',
        marcaId: 'herramientaFacturaMarca',
        modeloId: 'herramientaFacturaModelo',
        descripcionId: 'herramientaFacturaDescripcion',
        stockId: null,
        createUrl: '/herramientas/crear',
        apiFamilias: '/herramientas/api/familias',
        apiMarcas: '/herramientas/api/marcas',
        apiModelos: '/herramientas/api/modelos',
        createFamilyUrl: '/herramientas/familias/crear',
        createBrandUrl: '/herramientas/marcas/crear',
        createModelUrl: '/herramientas/modelos/crear',
        familyParam: 'herramienta_familia_id',
        brandParam: 'herramienta_marca_id',
        entityLabel: 'Herramienta',
      };
    }

    return {
      entityType: 'Material',
      modalId: 'modalMaterialFactura',
      formId: 'formMaterialFactura',
      titleInfoId: 'materialFacturaRowInfo',
      submitId: 'btnMaterialFacturaGuardar',
      familiaId: 'materialFacturaFamilia',
      tipificacionId: 'materialFacturaTipificacion',
      marcaId: 'materialFacturaMarca',
      modeloId: 'materialFacturaModelo',
      stockId: 'materialFacturaStock',
      facturaIdField: 'materialFacturaIdFactura',
      facturaNumeroField: 'materialFacturaNumeroFactura',
      facturaFechaField: 'materialFacturaFechaFactura',
      proveedorIdField: 'materialFacturaProveedorId',
      proveedorNombreField: 'materialFacturaProveedorNombre',
      precioUnitarioField: 'materialFacturaPrecioUnitario',
      tieneSeriesField: 'materialFacturaTieneSeries',
      seriesGroupId: 'materialFacturaSeriesGrupo',
      seriesField: 'materialFacturaSeries',
      createUrl: '/materiales/crear',
      apiFamilias: '/materiales/api/familias',
      apiTipificaciones: '/materiales/api/tipificaciones',
      apiMarcas: '/materiales/api/marcas',
      apiModelos: '/materiales/api/modelos',
      createFamilyUrl: '/materiales/familias/crear',
      createTipificationUrl: '/materiales/tipificaciones/crear',
      createBrandUrl: '/materiales/marcas/crear',
      createModelUrl: '/materiales/modelos/crear',
      familyParam: 'material_familia_id',
      tipificationParam: 'material_tipificacion_id',
      brandParam: 'material_marca_id',
      entityLabel: 'Material',
    };
  }

  async function cargarOpcionesAltaFactura(config, tipo, selected = '') {
    let url = config.apiFamilias;
    if (tipo === 'tipificaciones') {
      const family = document.getElementById(config.familiaId)?.value || '';
      const u = new URL(config.apiTipificaciones, window.location.origin);
      if (family) u.searchParams.set(config.familyParam, family);
      url = u.toString();
    }
    if (tipo === 'marcas') {
      const family = document.getElementById(config.familiaId)?.value || '';
      const u = new URL(config.apiMarcas, window.location.origin);
      if (family) u.searchParams.set(config.familyParam, family);
      url = u.toString();
    }
    if (tipo === 'modelos') {
      const family = document.getElementById(config.familiaId)?.value || '';
      const brand = document.getElementById(config.marcaId)?.value || '';
      const u = new URL(config.apiModelos, window.location.origin);
      if (family) u.searchParams.set(config.familyParam, family);
      if (brand) u.searchParams.set(config.brandParam, brand);
      url = u.toString();
    }

    const data = await window.HMCommon.fetchJson(url);
    const rows = data.data || [];
    const targetId = tipo === 'familias'
      ? config.familiaId
      : (tipo === 'tipificaciones' ? config.tipificacionId : (tipo === 'marcas' ? config.marcaId : config.modeloId));
    const placeholder = tipo === 'familias'
      ? '— Seleccionar familia —'
      : (tipo === 'tipificaciones'
        ? '— Seleccionar —'
        : (tipo === 'marcas' ? '— Seleccionar marca —' : '— Seleccionar modelo —'));
    window.HMCommon.fillSelect(document.getElementById(targetId), rows, placeholder, selected);
  }

  async function crearRapidoAltaFactura(config, tipo) {
    const family = document.getElementById(config.familiaId);
    const tipification = document.getElementById(config.tipificacionId);
    const brand = document.getElementById(config.marcaId);
    if (tipo !== 'familia' && !window.HMCommon.requireSelect(family)) return;
    if (tipo === 'modelo' && !window.HMCommon.requireSelect(brand)) return;

    const creada = await window.HMCommon.createQuickEntity({
      modalId: `${config.modalId}${tipo}Quick`,
      title: tipo === 'familia' ? 'Nueva Familia' : (tipo === 'tipificacion' ? 'Nueva Tipificación' : (tipo === 'marca' ? 'Nueva Marca' : 'Nuevo Modelo')),
      bodyHtml: `<div class="form-grupo"><label for="${config.modalId}${tipo}Nombre">Nombre</label><input type="text" id="${config.modalId}${tipo}Nombre" maxlength="120" required></div>`,
      confirmTitle: tipo === 'familia' ? 'Crear familia' : (tipo === 'tipificacion' ? 'Crear tipificación' : (tipo === 'marca' ? 'Crear marca' : 'Crear modelo')),
      confirmMessage: '¿Desea continuar?',
      successMessage: `${tipo === 'familia' ? 'Familia' : tipo === 'tipificacion' ? 'Tipificación' : tipo === 'marca' ? 'Marca' : 'Modelo'} creada correctamente`,
      url: tipo === 'familia' ? config.createFamilyUrl : (tipo === 'tipificacion' ? config.createTipificationUrl : (tipo === 'marca' ? config.createBrandUrl : config.createModelUrl)),
      onBeforeOpen: function() {
        const input = document.getElementById(`${config.modalId}${tipo}Nombre`);
        if (input) input.value = '';
      },
      buildPayload: function() {
        const payload = { nombre: document.getElementById(`${config.modalId}${tipo}Nombre`)?.value || '' };
        if (tipo !== 'familia') payload[config.familyParam] = family.value;
        if (tipo === 'modelo') payload[config.brandParam] = brand.value;
        return payload;
      },
    });

    if (!creada?.id) return;
    await cargarOpcionesAltaFactura(config, 'familias', tipo === 'familia' ? creada.id : family.value);
    if (tipo === 'familia') {
      if (tipification) {
        await cargarOpcionesAltaFactura(config, 'tipificaciones', '');
      }
      await cargarOpcionesAltaFactura(config, 'marcas', '');
      window.HMCommon.fillSelect(document.getElementById(config.modeloId), [], '— Seleccionar modelo —', '');
      return;
    }
    if (tipo === 'tipificacion') {
      await cargarOpcionesAltaFactura(config, 'tipificaciones', creada.id);
      return;
    }
    await cargarOpcionesAltaFactura(config, 'marcas', tipo === 'marca' ? creada.id : brand.value);
    await cargarOpcionesAltaFactura(config, 'modelos', tipo === 'modelo' ? creada.id : '');
  }

  function contarSeriesMaterialFactura(value) {
    return String(value || '').split(/-+/).map((s) => s.trim()).filter(Boolean).length;
  }

  function configurarModalMaterialSeries(alta, config) {
    if (config.entityType !== 'Material') return;

    const tieneSeries = !!alta?.tieneSeries;
    const stock = document.getElementById(config.stockId);
    const tipificacion = document.getElementById(config.tipificacionId);
    const seriesGroup = document.getElementById(config.seriesGroupId);
    const series = document.getElementById(config.seriesField);
    const hidden = document.getElementById(config.tieneSeriesField);

    if (hidden) hidden.value = tieneSeries ? '1' : '0';
    if (seriesGroup) seriesGroup.hidden = !tieneSeries;
    if (series) {
      series.required = tieneSeries;
      series.value = '';
    }
    if (stock) {
      stock.readOnly = tieneSeries;
      stock.value = tieneSeries ? '0' : Number(alta?.cantidad || 0).toFixed(4);
    }
    if (tipificacion) {
      tipificacion.required = !tieneSeries;
    }
  }

  async function preguntarMaterialTieneSeries() {
    return confirmarAccion({
      titulo: 'Series de materiales',
      texto: '¿Estos materiales contienen número de serie?',
      textoAceptar: 'Sí',
      textoCancelar: 'No',
      peligro: false,
    });
  }

  async function mostrarModalAltaActual(forceOpen = false) {
    if (!state.altasPendientes.length || state.indiceAltaActual >= state.altasPendientes.length) {
      if (forceOpen) finalizarColaEquipos();
      return;
    }

    const alta = state.altasPendientes[state.indiceAltaActual];
    const config = obtenerConfigAltaFactura(alta.entityType);
    const modal = document.getElementById(config.modalId);
    const form = document.getElementById(config.formId);
    if (!modal || !form) return;

    form.reset();
    form.action = config.createUrl;
    if (config.stockId) document.getElementById(config.stockId).value = Number(alta.cantidad || 0).toFixed(4);
    if (config.facturaIdField) {
      const proveedorSelect = document.getElementById('idProveedor');
      const proveedorNombre = proveedorSelect?.selectedOptions?.[0]?.textContent?.trim() || '';
      const setVal = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.value = value || '';
      };
      setVal(config.facturaIdField, document.getElementById('factura_id')?.value || window.idFacturaActual || '');
      setVal(config.facturaNumeroField, document.getElementById('numero')?.value || '');
      setVal(config.facturaFechaField, document.getElementById('fecha')?.value || '');
      setVal(config.proveedorIdField, proveedorSelect?.value || window.idProveedorActual || '');
      setVal(config.proveedorNombreField, proveedorNombre);
      setVal(config.precioUnitarioField, alta?.precioUnitario || '');
    }
    await cargarOpcionesAltaFactura(config, 'familias', '');
    if (config.tipificacionId) {
      window.HMCommon.fillSelect(document.getElementById(config.tipificacionId), [], '— Seleccionar —', '');
    }
    configurarModalMaterialSeries(alta, config);
    window.HMCommon.fillSelect(document.getElementById(config.marcaId), [], '— Seleccionar marca —', '');
    window.HMCommon.fillSelect(document.getElementById(config.modeloId), [], '— Seleccionar modelo —', '');

    const rowInfo = document.getElementById(config.titleInfoId);
    if (rowInfo) {
      const rowLabel = Number.isInteger(state.renglonPendienteActualIndex) ? ` (Renglón ${state.renglonPendienteActualIndex + 1})` : '';
      rowInfo.textContent = rowLabel;
    }
    const submit = document.getElementById(config.submitId);
    if (submit) submit.textContent = `Guardar ${config.entityLabel.toLowerCase()}`;

    setModalVisible(config.modalId, true, true);
    setTimeout(() => document.getElementById(config.familiaId)?.focus(), 80);
  }

  function omitirAltaActualFactura(entityType) {
    state.indiceAltaActual += 1;
    if (state.indiceAltaActual >= state.altasPendientes.length) {
      toast(`${entityType} omitido. Podés crearlo manualmente luego.`, 'info');
      finalizarColaEquipos();
      return;
    }
    mostrarModalAltaActual(true);
  }

  async function cerrarModalAltaDesdeFactura(entityType) {
    const config = obtenerConfigAltaFactura(entityType);
    const modal = document.getElementById(config.modalId);
    if (!modal) return true;

    const confirmado = await confirmarAccion({
      titulo: `Cerrar alta de ${entityType.toLowerCase()}`,
      texto: `Hay ${entityType.toLowerCase()}s pendientes. Si cerrás ahora, se omitirán los restantes. ¿Querés continuar?`,
      textoAceptar: 'Sí, cerrar',
      textoCancelar: 'Seguir editando',
      peligro: false,
    });
    if (!confirmado) return false;
    finalizarColaEquipos();
    return true;
  }

  function aplicarAutoCompletarEquipo(equipoActual, callback = null) {
    if (!state.datosEquipoAnterior || state.datosEquipoAnterior.idDetalle !== equipoActual.idDetalle) {
      if (callback) callback();
      return;
    }

    const d = state.datosEquipoAnterior;
    const set = (id, value) => {
      const el = document.getElementById(id);
      if (el) {
        el.value = value || '';
        if (typeof window.formatMoneyInput === 'function') window.formatMoneyInput(el);
      }
    };

    set('equipoFacturaIdProveedor', d.idProveedor);
    set('equipoFacturaIdProveedorHidden', d.idProveedor);
    set('equipoFacturaIdTipo', d.idTipo);
    if (d.idTipo) {
      cargarMarcasFacturaPorTipoYSeleccionar(d.idTipo, d.idMarca || null, () => {
        if (d.idMarca) {
          cargarModelosPorMarcaYTipoYSeleccionar(d.idMarca, d.idTipo, d.idModelo || null);
        }
      });
      cargarAtributosFacturaPorTipo(d.idTipo, d.atributosValores || {});
    } else {
      set('equipoFacturaIdMarca', d.idMarca);
      if (d.idMarca) cargarModelosFacturaPorMarcaYSeleccionar(d.idMarca, d.idModelo || null);
      cargarAtributosFacturaPorTipo('', {});
    }
    const precioFacturaEquipo = Number(equipoActual?.precioPorEquipo);
    if (Number.isFinite(precioFacturaEquipo) && precioFacturaEquipo > 0) {
      set('equipoFacturaPrecio', precioFacturaEquipo.toFixed(2));
    } else {
      set('equipoFacturaPrecio', d.precio);
    }
    if (typeof window.syncPrecioDolarDesdePesos === 'function') {
      window.syncPrecioDolarDesdePesos('equipoFacturaPrecio', 'equipoFacturaPrecioUsd', 'equipoFacturaPrecioCotizacion');
    }
    set('equipoFacturaObservacion', d.observacion);
    setGarantiaFactura(document.getElementById('equipoFacturaGarantiaBase')?.value || document.getElementById('fecha')?.value || new Date().toISOString().slice(0, 10), d.vtoGarantia || '');

    if (d.imagenFile instanceof File) {
      const inputImagen = document.getElementById('equipoFacturaImagen');
      if (inputImagen) {
        const dt = new DataTransfer();
        dt.items.add(d.imagenFile);
        inputImagen.files = dt.files;
      }
      const preview = document.getElementById('previewImagenFactura');
      const img = document.getElementById('previewImgTagFactura');
      const ph = document.getElementById('previewPlaceholderFactura');
      const btn = document.getElementById('btnEliminarImagenFactura');
      const rd = new FileReader();
      rd.onload = () => {
        if (img) img.src = rd.result;
        preview?.classList.add('has-image');
        if (ph) ph.style.display = 'none';
        if (btn) btn.style.display = 'flex';
      };
      rd.readAsDataURL(d.imagenFile);
    }

    const checkSeguro = document.getElementById('equipoFacturaInformaSeguro');
    if (checkSeguro) checkSeguro.checked = d.informaSeguro || false;
  }

  function mostrarModalEquipoActual(forceOpen = false) {
    if (!state.equiposPendientes.length || state.indiceEquipoActual >= state.equiposPendientes.length) {
      if (forceOpen) finalizarColaEquipos();
      return;
    }

    const modal = document.getElementById('modalEquipoFactura');
    const equipo = state.equiposPendientes[state.indiceEquipoActual];
    if (!modal || !equipo) return;

    resetImagenEquipoFactura();

    const total = state.equiposPendientes.length;

    const set = (id, value) => {
      const el = document.getElementById(id);
      if (el) {
        el.value = value || '';
        if (typeof window.formatMoneyInput === 'function') window.formatMoneyInput(el);
      }
    };

    const facturaId = window.idFacturaActual || document.getElementById('factura_id')?.value || '';
    const numeroFactura = document.getElementById('numero')?.value || '';

    set('equipoFacturaIdFactura', facturaId);
    set('equipoFacturaNumeroFactura', numeroFactura);
    set('equipoFacturaIdDetalleFactura', equipo.idDetalle || '');
    const qrGrande = document.getElementById('equipoFacturaQrGrande');
    const qrPequeno = document.getElementById('equipoFacturaQrPequeno');
    if (qrGrande) qrGrande.checked = true;
    if (qrPequeno) qrPequeno.checked = true;
    refrescarIdQrEquipoFactura();
    set('equipoFacturaSerie', '');
    set('equipoFacturaObservacion', `Creado desde factura - ${equipo.concepto || 'Equipo'}`);
    const precioPorEquipo = Number.isFinite(Number(equipo.precioPorEquipo)) ? Number(equipo.precioPorEquipo) : 0;
    set('equipoFacturaPrecio', precioPorEquipo > 0 ? precioPorEquipo.toFixed(2) : '');
    if (typeof window.syncPrecioDolarDesdePesos === 'function') {
      window.syncPrecioDolarDesdePesos('equipoFacturaPrecio', 'equipoFacturaPrecioUsd', 'equipoFacturaPrecioCotizacion');
    }
    set('equipoFacturaIdTipo', '');
    cargarMarcasFacturaPorTipoYSeleccionar('', null);
    cargarAtributosFacturaPorTipo('', {});
    set('equipoFacturaPuestoId', '');
    cargarPuestosFacturaPorUbicacionSector('', '', null);
    const selectModelo = document.getElementById('equipoFacturaIdModelo');
    if (selectModelo) {
      selectModelo.innerHTML = '<option value="">— Seleccionar modelo —</option>';
    }
    const checkSeguro = document.getElementById('equipoFacturaInformaSeguro');
    if (checkSeguro) checkSeguro.checked = true;

    const rowInfo = document.getElementById('equipoFacturaRowInfo');
    const submit = document.getElementById('modalEquipoFacturaSubmit');

    if (rowInfo) {
      const rowLabel = Number.isInteger(state.renglonPendienteActualIndex) ? ` (Renglón ${state.renglonPendienteActualIndex + 1})` : '';
      rowInfo.textContent = `${rowLabel} (${state.indiceEquipoActual + 1}/${total})`;
    }
    if (submit) submit.textContent = 'Guardar';

    const btnCerrar = modal.querySelector('.modal-cerrar');
    const btnCancelar = modal.querySelector('.btn-secundario');
    if (btnCerrar) btnCerrar.onclick = cerrarModalEquipoDesdeFactura;
    if (btnCancelar) {
      btnCancelar.textContent = 'Cancelar';
      btnCancelar.onclick = omitirEquipoActualFactura;
    }

    // Autocomplete proveedor desde factura seleccionada
    const proveedorFactura = document.getElementById('idProveedor')?.value || window.idProveedorActual || '';
    if (!proveedorFactura) {
      toast('Seleccioná primero un proveedor en la factura para dar de alta equipos', 'warning');
      return;
    }
    set('equipoFacturaIdProveedor', proveedorFactura);
    set('equipoFacturaIdProveedorHidden', proveedorFactura);
    const fechaFactura = document.getElementById('fecha')?.value || new Date().toISOString().slice(0, 10);
    const filaOrigen = document.querySelector(`#detallesBody tr.detalle-row[data-index="${state.renglonPendienteActualIndex}"]`);
    const esCompraEquipo = $('.input-operacion', filaOrigen)?.value === 'compra'
      && $('.input-de', filaOrigen)?.value === 'Equipo';
    setGarantiaFactura(fechaFactura, esCompraEquipo ? addDaysToISO(fechaFactura, 365) : '');

    if (esCompraEquipo) {
      const normalize = (txt) => String(txt || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
      const selectUbicacion = document.getElementById('equipoFacturaUbicacionId');
      const selectSector = document.getElementById('equipoFacturaSectorId');
      set('equipoFacturaUbicacionId', '');
      set('equipoFacturaSectorId', '');
      set('equipoFacturaPuestoId', '');
      const opcionUbicacion = Array.from(selectUbicacion?.options || []).find((op) => {
        const txt = normalize(op.textContent);
        return normalize(op.textContent).includes('centro de distribucion')
          || (/^90\s*-/.test(txt));
      }) || null;
      if (opcionUbicacion) {
        selectUbicacion.value = opcionUbicacion.value;
        cargarSectoresPorUbicacionYSeleccionar(opcionUbicacion.value, null, () => {
          const opcionSector = Array.from(selectSector?.options || []).find((op) =>
            normalize(op.textContent).includes('reposicion')
          ) || null;
          if (opcionSector) {
            selectSector.value = opcionSector.value;
            cargarPuestosFacturaPorUbicacionSector(
              opcionUbicacion.value,
              opcionSector.value,
              null
            );
          }
        });
      }
    }

    aplicarAutoCompletarEquipo(equipo);
    refreshEquipoFacturaPanelLateral();

    setModalVisible('modalEquipoFactura', true, true);
    setTimeout(() => document.getElementById('equipoFacturaIdTipo')?.focus(), 80);
  }

  function initDatosEquiposDesdeSession() {
    const contenedor = document.getElementById('datos-equipos');
    if (!contenedor) return;

    try {
      const decoded = (() => {
        const raw = contenedor.dataset.equipos;
        if (!raw) return [];
        const txt = document.createElement('textarea');
        txt.innerHTML = raw;
        const value = txt.value?.trim();
        if (!value || value === 'null' || value === '[]' || value === '""') return [];
        return JSON.parse(value);
      })();

      if (!Array.isArray(decoded) || decoded.length === 0) return;

      // Solo abrir si NO están completados (localStorage flag)
      if (localStorage.getItem('equiposFacturaCompletados') === 'true') {
        fetch('/facturas/limpiar-sesion-equipos', {
          method: 'POST',
          headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
        });
        return;
      }

      window.equiposPorCrear = decoded;
      window.idFacturaActual = contenedor.dataset.factura || null;
      window.idProveedorActual = contenedor.dataset.proveedor || null;

      state.equiposPendientes = decoded;
      state.indiceEquipoActual = 0;

      setTimeout(() => mostrarModalEquipoActual(true), 250);
    } catch (e) {
      console.error('Error leyendo sesión de equipos:', e);
    }
  }

  function initFormularioFactura() {
    const form = document.getElementById('formFactura');
    if (!form || form.dataset.facturasBound === '1') return;
    form.dataset.facturasBound = '1';

    const detallesBody = document.getElementById('detallesBody');
    if (detallesBody && detallesBody.dataset.priceCalculationBound !== '1') {
      detallesBody.dataset.priceCalculationBound = '1';
      const actualizarPrecioDetalle = (event) => {
        const input = event.target instanceof HTMLInputElement && event.target.matches('.input-precio')
          ? event.target
          : null;
        if (!input) return;

        if (typeof window.formatMoneyInput === 'function') {
          window.formatMoneyInput(input);
        }
        calcularSubtotalFila(input);
      };

      detallesBody.addEventListener('input', actualizarPrecioDetalle);
      detallesBody.addEventListener('change', actualizarPrecioDetalle);
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      const ordenDeCompra = document.getElementById('idOrdenDeCompra');
      if (ordenDeCompra?.value && String(ordenDeCompra.value).length > 6) {
        toast('La orden de compra debe tener máximo 6 dígitos', 'warning');
        ordenDeCompra.focus();
        return;
      }

      const filas = $$('#detallesBody tr.detalle-row');
      if (!filas.length) {
        toast('Debe agregar al menos un renglón', 'warning');
        return;
      }

      if (verificarPendientesRestantes()) {
        toast('Hay renglones pendientes de equipos por resolver', 'warning');
        return;
      }

      const total = document.getElementById('totalDisplay')?.textContent?.trim() || '0,00';
      const totalUsd = document.getElementById('totalUsdDisplay')?.textContent?.trim() || '—';
      const isEdit = (document.getElementById('form_method')?.value || '').toUpperCase() === 'PUT';
      const accion = isEdit ? 'guardar cambios de la factura' : 'crear la factura';
      const confirmado = await confirmarAccion({
        titulo: isEdit ? 'Confirmar cambios de factura' : 'Confirmar creación de factura',
        texto: `Se va a ${accion} con ${filas.length} renglón(es).\nTotal estimado: $${total} (USD ${totalUsd})\n¿Deseás continuar?`,
        textoAceptar: isEdit ? 'Sí, guardar cambios' : 'Sí, crear factura',
        textoCancelar: 'Revisar datos',
        peligro: false,
      });

      if (!confirmado) {
        toast('Creación cancelada. Podés seguir editando.', 'info');
        return;
      }

      prepararCamposFacturaParaSubmit();
      sincronizarDetallesFacturaEnFormulario(form);

      const submit = document.getElementById('btnSubmitFactura');
      const submitText = submit?.textContent || 'Guardar';
      if (submit) {
        submit.disabled = true;
        submit.textContent = 'Guardando...';
      }

      try {
        const response = await fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });
        const data = await response.json();
        if (!response.ok || !data.success || !data.factura) {
          const validationErrors = Object.values(data.errors || {}).flat().join('\n');
          throw new Error(validationErrors || data.message || 'No se pudo guardar la factura');
        }

        const row = actualizarFilaFactura(data.factura, !isEdit);
        if (!row) throw new Error('La factura se guardó, pero no se pudo actualizar su fila.');
        selectFacturaRow(row);
        setModalVisible('modalFactura', false);

        const pendientes = Array.isArray(data.equiposPorCrear) ? data.equiposPorCrear : [];
        if (!isEdit && pendientes.length) {
          state.equiposPendientes = pendientes;
          state.indiceEquipoActual = 0;
          window.equiposPorCrear = pendientes;
          window.idFacturaActual = data.factura.idFactura;
          window.idProveedorActual = data.factura.idProveedor;
          localStorage.removeItem('equiposFacturaCompletados');
          if (data.warning) toast(data.warning, 'warning');
          setTimeout(() => mostrarModalEquipoActual(true), 150);
        } else {
          toast(data.warning || data.message, data.warning ? 'warning' : 'success');
        }
      } catch (error) {
        toast(error.message || 'Error al guardar la factura', 'error');
      } finally {
        if (submit) {
          submit.disabled = false;
          submit.textContent = submitText;
        }
      }
    });
  }

  function initFormularioProveedorFactura() {
    const form = document.getElementById('formProveedor');
    if (!form || form.dataset.facturasBound === '1') return;
    form.dataset.facturasBound = '1';

    form.addEventListener('submit', (e) => {
      e.preventDefault();

      const submit = document.getElementById('modalProveedorSubmit');
      const prev = submit?.textContent || 'Crear';
      if (submit) {
        submit.textContent = 'Guardar';
        submit.disabled = true;
      }

      fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
      })
        .then((r) => r.json())
        .then((data) => {
          if (!(data.success || data.idProveedor || data.id)) {
            throw new Error(data.message || 'No se pudo crear proveedor');
          }

          const id = data.idProveedor || data.id;
          recargarSelectProveedores(id);
          forceCerrarModal('modalProveedor');
          toast('Proveedor creado correctamente', 'success');
        })
        .catch((err) => toast(`Error al crear proveedor: ${err.message}`, 'error'))
        .finally(() => {
          if (submit) {
            submit.textContent = prev;
            submit.disabled = false;
          }
        });
    });
  }

  async function serieExisteFactura(serie) {
    if (!serie || !serie.trim()) return false;
    try {
      const response = await fetch('/equipos/serie-existe?serie=' + encodeURIComponent(serie.trim()), {
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
      });
      if (!response.ok) return false;
      const data = await response.json();
      return Boolean(data.exists);
    } catch (error) {
      console.error('Error comprobando serie existente (factura):', error);
      return false;
    }
  }

  function setSerieErrorFactura(msg) {
    const errorEl = document.getElementById('equipoFacturaSerieError');
    if (errorEl) {
      errorEl.textContent = msg;
      errorEl.style.display = 'block';
    }
  }

  function clearSerieErrorFactura() {
    const errorEl = document.getElementById('equipoFacturaSerieError');
    if (errorEl) {
      errorEl.textContent = '';
      errorEl.style.display = 'none';
    }
  }

  function manejarSerieExistenteFactura() {
    const input = document.getElementById('equipoFacturaSerie');
    toast('Número de serie ya existente', 'error');
    setSerieErrorFactura('Número de serie ya existente');
    if (input) {
      input.classList.add('input-error');
      input.focus();
      input.select();
    }
  }

  function initFormularioAltaDesdeFactura(entityType) {
    const config = obtenerConfigAltaFactura(entityType);
    const form = document.getElementById(config.formId);
    if (!form || form.dataset.facturasBound === '1') return;
    form.dataset.facturasBound = '1';

    document.getElementById(config.familiaId)?.addEventListener('change', async function() {
      if (config.tipificacionId) {
        await cargarOpcionesAltaFactura(config, 'tipificaciones', '');
      }
      await cargarOpcionesAltaFactura(config, 'marcas', '');
      window.HMCommon.fillSelect(document.getElementById(config.modeloId), [], '— Seleccionar modelo —', '');
    });

    document.getElementById(config.marcaId)?.addEventListener('change', async function() {
      await cargarOpcionesAltaFactura(config, 'modelos', '');
    });

    const quickButtons = {
      familia: document.getElementById(entityType === 'Herramienta' ? 'btnHerramientaFacturaNuevaFamilia' : 'btnMaterialFacturaNuevaFamilia'),
      tipificacion: entityType === 'Herramienta' ? null : document.getElementById('btnMaterialFacturaNuevaTipificacion'),
      marca: document.getElementById(entityType === 'Herramienta' ? 'btnHerramientaFacturaNuevaMarca' : 'btnMaterialFacturaNuevaMarca'),
      modelo: document.getElementById(entityType === 'Herramienta' ? 'btnHerramientaFacturaNuevoModelo' : 'btnMaterialFacturaNuevoModelo'),
    };

    quickButtons.familia?.addEventListener('click', () => { void crearRapidoAltaFactura(config, 'familia'); });
    quickButtons.tipificacion?.addEventListener('click', () => { void crearRapidoAltaFactura(config, 'tipificacion'); });
    quickButtons.marca?.addEventListener('click', () => { void crearRapidoAltaFactura(config, 'marca'); });
    quickButtons.modelo?.addEventListener('click', () => { void crearRapidoAltaFactura(config, 'modelo'); });

    if (config.seriesField && config.stockId) {
      const seriesInput = document.getElementById(config.seriesField);
      const stockInput = document.getElementById(config.stockId);
      seriesInput?.addEventListener('input', () => {
        const alta = state.altasPendientes[state.indiceAltaActual];
        if (!alta?.tieneSeries || !stockInput) return;
        stockInput.value = String(contarSeriesMaterialFactura(seriesInput.value));
      });
      seriesInput?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        const alta = state.altasPendientes[state.indiceAltaActual];
        if (!alta?.tieneSeries) return;
        event.preventDefault();
        const value = String(seriesInput.value || '').trim();
        if (value && !value.endsWith('-')) {
          seriesInput.value = value + '-';
          seriesInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
      });
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!state.altasPendientes.length) return;
      if (state.creandoAlta) return;
      state.creandoAlta = true;

      try {
        const alta = state.altasPendientes[state.indiceAltaActual];
        if (config.entityType === 'Material' && alta?.tieneSeries) {
          const cantidadEsperada = Math.max(1, Math.trunc(Number(alta.cantidad || 0)));
          const seriesCount = contarSeriesMaterialFactura(document.getElementById(config.seriesField)?.value || '');
          if (seriesCount !== cantidadEsperada) {
            toast(`La cantidad de STOCK (${seriesCount}) debe ser igual a la cantidad del renglón (${cantidadEsperada})`, 'warning');
            document.getElementById(config.seriesField)?.focus();
            state.creandoAlta = false;
            return;
          }
          const stockInput = document.getElementById(config.stockId);
          if (stockInput) stockInput.value = String(seriesCount);
        }
        const res = await window.HMCommon.postForm(config.createUrl, form);
        const id = res?.data?.id ?? '-';
        const familiaTxt = document.getElementById(config.familiaId)?.selectedOptions?.[0]?.textContent?.trim() || '—';
        const tipificacionTxt = config.tipificacionId
          ? (document.getElementById(config.tipificacionId)?.selectedOptions?.[0]?.textContent?.trim() || '—')
          : '';
        const marcaTxt = document.getElementById(config.marcaId)?.selectedOptions?.[0]?.textContent?.trim() || '—';
        const modeloTxt = document.getElementById(config.modeloId)?.selectedOptions?.[0]?.textContent?.trim() || '—';
        const descripcion = tipificacionTxt && tipificacionTxt !== '—' ? tipificacionTxt : (alta?.concepto || '');
        const stock = config.stockId ? (res?.data?.stock ?? (document.getElementById(config.stockId)?.value || '')) : null;

        registrarAltaCreada(alta?.idDetalle, {
          id,
          entityLabel: config.entityLabel,
          descripcion,
          familia: familiaTxt,
          marca: marcaTxt,
          modelo: modeloTxt,
          stock,
        });
        completarFilaSiCorresponde(alta?.idDetalle);
        state.indiceAltaActual += 1;
        form.reset();
        setModalVisible(config.modalId, false, true);
        toast(`${config.entityLabel} creada correctamente`, 'success');

        if (state.indiceAltaActual >= state.altasPendientes.length) {
          finalizarColaEquipos();
        } else {
          mostrarModalAltaActual(true);
        }
      } catch (err) {
        toast(err.message || `No se pudo crear ${config.entityLabel.toLowerCase()}`, 'error');
      } finally {
        state.creandoAlta = false;
      }
    });
  }

  function initFormularioEquipoDesdeFactura() {
    const form = document.getElementById('formEquipoFactura');
    const inputSerie = document.getElementById('equipoFacturaSerie');
    if (!form || form.dataset.facturasBound === '1') return;
    form.dataset.facturasBound = '1';

    ['equipoFacturaQrGrande', 'equipoFacturaQrPequeno'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', refrescarIdQrEquipoFactura);
    });

    initImagenPreviewEquipoFactura();
    const precioPanelInp = document.getElementById('equipoFacturaPrecio');
    if (precioPanelInp && precioPanelInp.dataset.equipoFacturaPanelBound !== '1') {
      precioPanelInp.dataset.equipoFacturaPanelBound = '1';
      precioPanelInp.addEventListener('input', refreshEquipoFacturaPanelLateral);
    }

    if (inputSerie) {
      inputSerie.addEventListener('input', () => {
        inputSerie.classList.remove('input-error');
        clearSerieErrorFactura();
      });
    }

    form.addEventListener('submit', async (e) => {
      if (!state.equiposPendientes.length) return;
      e.preventDefault();

      if (state.creandoEquipo) return;
      state.creandoEquipo = true;

      const equipoActual = state.equiposPendientes[state.indiceEquipoActual];
      const serieCreada = document.getElementById('equipoFacturaSerie')?.value?.trim() || '-';

      if (!serieCreada || serieCreada === '-') {
        toast('Ingrese un número de serie válido', 'warning');
        setSerieErrorFactura('Número de serie inválido');
        inputSerie?.classList.add('input-error');
        inputSerie?.focus();
        state.creandoEquipo = false;
        return;
      }

      clearSerieErrorFactura();
      inputSerie?.classList.remove('input-error');

      updateGarantiaFacturaFromDias();

      if (await serieExisteFactura(serieCreada)) {
        manejarSerieExistenteFactura();
        state.creandoEquipo = false;
        return;
      }

      const tipoSelect = document.getElementById('equipoFacturaIdTipo');
      const tipoCreado = tipoSelect?.options?.[tipoSelect.selectedIndex]?.text?.trim() || '-';
      const formData = new FormData(form);
      if (typeof window.normalizeMoneyInputValue === 'function') {
        const precioInput = document.getElementById('equipoFacturaPrecio');
        if (precioInput) {
          formData.set('precio', window.normalizeMoneyInputValue(
            precioInput.value,
            Number(precioInput.dataset.moneyDecimals)
          ));
        }
      }
      const detalleReal = String(equipoActual?.idDetalle || formData.get('idDetalleFactura') || '').trim();
      if (/^\d+$/.test(detalleReal)) {
        formData.set('idDetalleFactura', detalleReal);
      } else {
        formData.delete('idDetalleFactura');
      }
      Object.entries(snapshotAtributosEquipoFactura()).forEach(([idAtributo, valor]) => {
        formData.set(`atributo_valores[${idAtributo}]`, valor);
      });

      state.datosEquipoAnterior = {
        idDetalle: equipoActual?.idDetalle || null,
        idProveedor: document.getElementById('equipoFacturaIdProveedorHidden')?.value || '',
        idTipo: document.getElementById('equipoFacturaIdTipo')?.value || '',
        idMarca: document.getElementById('equipoFacturaIdMarca')?.value || '',
        idModelo: document.getElementById('equipoFacturaIdModelo')?.value || '',
        ubicacion_id: document.getElementById('equipoFacturaUbicacionId')?.value || '',
        sector_id: document.getElementById('equipoFacturaSectorId')?.value || '',
        puesto_id: document.getElementById('equipoFacturaPuestoId')?.value || '',
        vtoGarantia: document.getElementById('equipoFacturaVtoGarantia')?.value || '',
        precio: document.getElementById('equipoFacturaPrecio')?.value || '',
        observacion: document.getElementById('equipoFacturaObservacion')?.value || '',
        informaSeguro: document.getElementById('equipoFacturaInformaSeguro')?.checked || false,
        imagenFile: document.getElementById('equipoFacturaImagen')?.files?.[0] || null,
        atributosValores: snapshotAtributosEquipoFactura(),
      };

      fetch(obtenerRutaEquiposCrear(), {
        method: 'POST',
        body: formData,
        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
      })
        .then(async (r) => {
          const contentType = r.headers.get('content-type') || '';
          if (contentType.includes('application/json')) {
            const data = await r.json();
            if (!r.ok) {
              const errores = data?.errors && typeof data.errors === 'object'
                ? Object.values(data.errors).flat().filter(Boolean)
                : [];
              const mensaje = errores[0] || data?.message || `Error ${r.status}`;
              throw new Error(mensaje);
            }
            return data;
          }
          if (!r.ok) throw new Error(`Error ${r.status}`);
          return { success: true };
        })
        .then((data) => {
          if (!data.success) throw new Error(data.message || 'No se pudo crear equipo. Revisá los campos obligatorios.');

          const idCreado = data.id || data.equipo?.id || '-';
          registrarEquipoCreado(equipoActual?.idDetalle, {
            id: idCreado,
            serie: serieCreada,
            tipo: tipoCreado,
          });

          completarFilaSiCorresponde(equipoActual?.idDetalle);

          state.indiceEquipoActual += 1;
          form.reset();
          toast('Equipo creado correctamente', 'success');

          if (state.indiceEquipoActual >= state.equiposPendientes.length) {
            toast('Proceso de equipos completado', 'success');
            finalizarColaEquipos();
          } else {
            mostrarModalEquipoActual(true);
          }
        })
        .catch((err) => toast(`Error al crear equipo: ${err.message}`, 'error'))
        .finally(() => {
          state.creandoEquipo = false;
        });
    });
  }

  function refrescarIdQrEquipoFactura() {
    const grande = document.getElementById('equipoFacturaQrGrande');
    const pequeno = document.getElementById('equipoFacturaQrPequeno');
    const input = document.getElementById('equipoFacturaIdVisual');
    if (!input) return;
    input.value = 'Cargando...';
    if (typeof window.obtenerSiguienteIdEquipoVisual !== 'function') {
      input.value = '—';
      return;
    }
    window.obtenerSiguienteIdEquipoVisual(grande ? grande.checked : true, pequeno ? pequeno.checked : true)
      .then((id) => { input.value = String(id); })
      .catch(() => { input.value = '—'; });
  }

  function initFiltrosTabla() {
    $$('#tablaFacturas th.sortable').forEach((th) => {
      if (th.dataset.facturasBound === '1') return;
      th.dataset.facturasBound = '1';

      th.style.cursor = 'pointer';
      th.title = 'Click para ordenar';
      th.addEventListener('click', () => {
        const column = th.dataset.column;
        const current = th.dataset.order || 'desc';
        const next = current === 'desc' ? 'asc' : 'desc';
        const url = new URL(window.location.href);
        url.searchParams.set('column', column);
        url.searchParams.set('order', next);
        window.location.href = url.toString();
      });
    });

    const search = document.getElementById('buscar');
    if (search && search.dataset.facturasBound !== '1') {
      search.dataset.facturasBound = '1';
      let timeout;
      search.addEventListener('input', () => {
        clearTimeout(timeout);
        timeout = setTimeout(() => {
          window.facturasApplyToolbarFilters();
        }, 450);
      });
    }

    const proveedor = document.getElementById('proveedor');
    if (proveedor && proveedor.dataset.facturasBound !== '1') {
      proveedor.dataset.facturasBound = '1';
      proveedor.addEventListener('change', () => {
        window.facturasApplyToolbarFilters();
      });
    }
  }

  function initBuscadorSelect(inputId, selectId) {
    const input = document.getElementById(inputId);
    const select = document.getElementById(selectId);
    if (!input || !select || input.dataset.facturasBound === '1') return;
    input.dataset.facturasBound = '1';

    const normalize = (txt) => String(txt || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();

    let originales = Array.from(select.options).map((o) => ({ value: o.value, text: o.textContent }));

    const render = (filtro = '') => {
      const q = normalize(filtro);
      const prev = select.value;

      const filtered = !q ? originales : originales
        .filter((o) => normalize(o.text).includes(q))
        .sort((a, b) => {
          const an = normalize(a.text);
          const bn = normalize(b.text);
          const as = an.startsWith(q) ? 0 : 1;
          const bs = bn.startsWith(q) ? 0 : 1;
          return as - bs || an.localeCompare(bn);
        });

      select.innerHTML = '';
      filtered.forEach((o) => {
        const opt = document.createElement('option');
        opt.value = o.value;
        opt.textContent = o.text;
        select.appendChild(opt);
      });

      if (Array.from(select.options).some((o) => o.value === prev)) {
        select.value = prev;
      } else if (filtered.length && q) {
        select.value = filtered[0].value;
      }

      // Modo sugerencias en vivo mientras escribe.
      select.size = q ? Math.min(Math.max(filtered.length, 1), 7) : 1;
    };

    let timeout;
    input.addEventListener('input', () => {
      clearTimeout(timeout);
      timeout = setTimeout(() => render(input.value), 180);
    });
    input.addEventListener('focus', () => render(input.value));
    input.addEventListener('blur', () => setTimeout(() => { select.size = 1; }, 150));

    const observer = new MutationObserver(() => {
      originales = Array.from(select.options).map((o) => ({ value: o.value, text: o.textContent }));
      if (input.value.trim()) render(input.value);
    });
    observer.observe(select, { childList: true, subtree: false });
  }

  function initBuscadoresModalEquipoFactura() {
    initBuscadorSelect('buscarEquipoFacturaTipo', 'equipoFacturaIdTipo');
    initBuscadorSelect('buscarEquipoFacturaMarca', 'equipoFacturaIdMarca');
    initBuscadorSelect('buscarEquipoFacturaModelo', 'equipoFacturaIdModelo');
    initBuscadorSelect('buscarEquipoFacturaUbicacion', 'equipoFacturaUbicacionId');
    initBuscadorSelect('buscarEquipoFacturaSector', 'equipoFacturaSectorId');
    initBuscadorSelect('buscarEquipoFacturaPuesto', 'equipoFacturaPuestoId');

    const selectTipo = document.getElementById('equipoFacturaIdTipo');
    const selectMarca = document.getElementById('equipoFacturaIdMarca');
    const selectModelo = document.getElementById('equipoFacturaIdModelo');

    if (selectTipo && selectTipo.dataset.facturaTipoMarcaBound !== '1') {
      selectTipo.dataset.facturaTipoMarcaBound = '1';
      selectTipo.addEventListener('change', () => {
        const modeloSelect = document.getElementById('equipoFacturaIdModelo');
        if (modeloSelect) modeloSelect.innerHTML = '<option value="">— Seleccionar modelo —</option>';
        cargarMarcasFacturaPorTipoYSeleccionar(selectTipo.value || '', null, () => {});
        cargarAtributosFacturaPorTipo(selectTipo.value || '', {});
      });
    }

    if (selectMarca && selectMarca.dataset.facturaMarcaModeloBound !== '1') {
      selectMarca.dataset.facturaMarcaModeloBound = '1';
      selectMarca.addEventListener('change', () => {
        const modeloSelect = document.getElementById('equipoFacturaIdModelo');
        if (modeloSelect) modeloSelect.innerHTML = '<option value="">— Seleccionar modelo —</option>';
        cargarModelosFacturaPorMarcaYSeleccionar(selectMarca.value || '', null);
      });
    }

    const selectUbicacion = document.getElementById('equipoFacturaUbicacionId');
    if (selectUbicacion && selectUbicacion.dataset.facturaPuestoBound !== '1') {
      selectUbicacion.dataset.facturaPuestoBound = '1';
      selectUbicacion.addEventListener('change', () => {
        cargarSectoresPorUbicacionYSeleccionar(selectUbicacion.value || '', null);
      });
    }

    const selectSector = document.getElementById('equipoFacturaSectorId');
    if (selectSector && selectSector.dataset.facturaPuestoBound !== '1') {
      selectSector.dataset.facturaPuestoBound = '1';
      selectSector.addEventListener('change', () => {
        const idUbicacion = document.getElementById('equipoFacturaUbicacionId')?.value || '';
        cargarPuestosFacturaPorUbicacionSector(idUbicacion, selectSector.value || '', null);
      });
    }

    const btnGestor = document.getElementById('btnAbrirGestorAtributosEquipoFactura');
    if (btnGestor && btnGestor.dataset.facturaBound !== '1') {
      btnGestor.dataset.facturaBound = '1';
      btnGestor.addEventListener('click', abrirGestionAtributosDesdeFactura);
    }

    const modalCrearAtributo = document.getElementById('modalAtributoEquipoFactura');
    if (modalCrearAtributo && modalCrearAtributo.dataset.bound !== '1') {
      modalCrearAtributo.dataset.bound = '1';
      bindStrictTabTrapFactura(modalCrearAtributo);
      modalCrearAtributo.addEventListener('click', (e) => {
        if (e.target === modalCrearAtributo) {
          window.cerrarModalAtributoEquipoFactura();
        }
      });
    }

    const modalCrearOpcion = document.getElementById('modalOpcionAtributoEquipoFactura');
    if (modalCrearOpcion && modalCrearOpcion.dataset.bound !== '1') {
      modalCrearOpcion.dataset.bound = '1';
      modalCrearOpcion.addEventListener('click', (e) => {
        if (e.target === modalCrearOpcion) {
          window.cerrarModalOpcionAtributoEquipoFactura();
        }
      });
    }

    const formAtributo = document.getElementById('formAtributoEquipoFactura');
    if (formAtributo && formAtributo.dataset.bound !== '1') {
      formAtributo.dataset.bound = '1';
      formAtributo.addEventListener('submit', async (e) => {
        e.preventDefault();
        const tipoSel = document.getElementById('equipoFacturaIdTipo');
        const input = document.getElementById('equipoFacturaNuevoAtributoNombre');
        const idTipo = String(tipoSel?.value || '').trim();
        const nombre = String(input?.value || '').slice(0, 30).trim();
        if (!idTipo) {
          toast('Seleccioná un tipo antes de crear atributos', 'warning');
          return;
        }
        if (!nombre) {
          toast('Ingresá un nombre de atributo', 'warning');
          return;
        }

        try {
          const response = await fetch(getRutaCrearAtributoFactura(idTipo), {
            method: 'POST',
            headers: CrudCommon.jsonHeaders({
              'X-Requested-With': 'XMLHttpRequest',
              'Content-Type': 'application/json',
            }),
            body: JSON.stringify({ nombre }),
          });
          const data = await response.json();
          if (!data?.success) {
            const errorNombre = Array.isArray(data?.errors?.nombre) ? data.errors.nombre[0] : '';
            toast(errorNombre || data?.message || 'No se pudo crear el atributo', 'error');
            return;
          }
          toast(data?.message || 'Atributo creado correctamente', 'success');
          window.cerrarModalAtributoEquipoFactura();
          if (tipoSel?.value) {
            await cargarAtributosFacturaPorTipo(tipoSel.value, snapshotAtributosEquipoFactura());
          }
        } catch (_error) {
          toast('Error al crear el atributo', 'error');
        }
      });
    }

    const formOpcion = document.getElementById('formOpcionAtributoEquipoFactura');
    if (formOpcion && formOpcion.dataset.bound !== '1') {
      formOpcion.dataset.bound = '1';
      formOpcion.addEventListener('submit', async (e) => {
        e.preventDefault();
        const tipoSel = document.getElementById('equipoFacturaIdTipo');
        const inputIdAtributo = document.getElementById('equipoFacturaOpcionAtributoId');
        const inputValor = document.getElementById('equipoFacturaNuevaOpcionAtributoValor');
        const idTipo = String(tipoSel?.value || '').trim();
        const idAtributo = String(inputIdAtributo?.value || '').trim();
        const valor = String(inputValor?.value || '').slice(0, 30).trim();

        if (!idTipo || !idAtributo) {
          toast('No se pudo identificar el atributo seleccionado', 'error');
          return;
        }
        if (!valor) {
          toast('Ingresá una opción válida', 'warning');
          return;
        }

        try {
          const response = await fetch(getRutaCrearOpcionFactura(idTipo, idAtributo), {
            method: 'POST',
            headers: CrudCommon.jsonHeaders({
              'X-Requested-With': 'XMLHttpRequest',
              'Content-Type': 'application/json',
            }),
            body: JSON.stringify({ valor }),
          });
          const data = await response.json();
          if (!data?.success) {
            const errorValor = Array.isArray(data?.errors?.valor) ? data.errors.valor[0] : '';
            toast(errorValor || data?.message || 'No se pudo crear la opción', 'error');
            return;
          }
          toast(data?.message || 'Opción creada correctamente', 'success');
          window.cerrarModalOpcionAtributoEquipoFactura();
          const snapshot = snapshotAtributosEquipoFactura();
          snapshot[String(idAtributo)] = valor;
          if (tipoSel?.value) {
            await cargarAtributosFacturaPorTipo(tipoSel.value, snapshot);
          }
        } catch (_error) {
          toast('Error al crear la opción', 'error');
        }
      });
    }
  }

  function initGlobalClosures() {
    if (window.__facturasClosuresBound) return;
    window.__facturasClosuresBound = true;

    window.addEventListener('beforeunload', (e) => {
      const modal = document.getElementById('modalEquipoFactura');
      const modalHerramienta = document.getElementById('modalHerramientaFactura');
      const modalMaterial = document.getElementById('modalMaterialFactura');
      const hasPending = (
        (state.equiposPendientes.length > 0 && state.indiceEquipoActual < state.equiposPendientes.length)
        || (state.altasPendientes.length > 0 && state.indiceAltaActual < state.altasPendientes.length)
      );
      if ((modal?.classList.contains('show') || modalHerramienta?.getAttribute('aria-hidden') === 'false' || modalMaterial?.getAttribute('aria-hidden') === 'false') && hasPending) {
        e.preventDefault();
        e.returnValue = '';
      }
    });

  }

  function applyToolbarFilters() {
    const url = new URL(window.location.href);
    const buscar = document.getElementById('buscar')?.value?.trim() || '';
    const proveedor = document.getElementById('proveedor')?.value || '';

    if (buscar) url.searchParams.set('buscar', buscar);
    else url.searchParams.delete('buscar');

    if (proveedor) url.searchParams.set('proveedor', proveedor);
    else url.searchParams.delete('proveedor');

    window.location.href = url.toString();
  }

  function confirmarAbrirCrearFactura() {
    // Chequear si hay modales abiertos con cambios
    const modalesAbiertos = ['modalFactura', 'modalEquipoFactura', 'modalHerramientaFactura', 'modalMaterialFactura', 'modalProveedor'].some(id => {
      const modal = document.getElementById(id);
      return modal && (modal.classList.contains('show') || modal.style.display !== 'none');
    });

    if (!modalesAbiertos) {
      abrirModalCrear();
      return;
    }

    confirmarAccion({
      titulo: 'Crear nueva factura',
      // texto: 'Hay modales abiertos con posibles cambios no guardados. Se cerrarán todos.\n\n¿Querés continuar y crear nueva factura?',
      textoAceptar: 'Sí, nueva factura',
      textoCancelar: 'Cancelar',
      peligro: false,
    }).then(confirmado => {
      if (confirmado) {
        forceCerrarTodosLosModales();
        abrirModalCrear();
      }
    });
  }

  function initConfirmacionFormBaja() {
    const form = document.getElementById('formBajaFactura');
    if (!form || form.dataset.confirmBound === '1') return;
    form.dataset.confirmBound = '1';

    form.addEventListener('submit', async (e) => {
      if (form.dataset.bajaConfirmed === '1') {
        form.dataset.bajaConfirmed = '0';
        return;
      }
      e.preventDefault();
      const id = document.getElementById('baja_id')?.value;
      const numero = document.getElementById('baja_numero')?.textContent || id;
      const obs = document.getElementById('baja_observacion')?.value?.trim();
      const obsLine = obs ? `\n\nNota: ${obs}` : '';

      const confirmado = await confirmarAccion({
        titulo: 'Confirmar eliminación',
        texto: `¿Confirmás eliminar permanentemente la factura ${numero}?${obsLine}`,
        textoAceptar: 'Sí, eliminar',
        textoCancelar: 'Cancelar',
        peligro: true,
      });

      if (confirmado) {
        form.dataset.bajaConfirmed = '1';
        form.requestSubmit();
      }
    });
  }

  function initFacturasPage() {
    const page = document.querySelector('.facturas-container');
    if (!page) return;

    const btnAgregar = getAddRowButton();
    if (btnAgregar && !btnAgregar.id) btnAgregar.id = 'btnAgregarRenglon';

    window.equiposPorCrear = window.equiposPorCrear || [];
    window.idFacturaActual = window.idFacturaActual || null;
    window.idProveedorActual = window.idProveedorActual || null;

    initFormularioFactura();
    inicializarModalVincularEquipoFactura();
    inicializarModalVincularSucursalFactura();
    initNumeroFacturaMascara();
    initFacturaPdfZona();
    initFormularioProveedorFactura();
    initFormularioEquipoDesdeFactura();
    initFormularioAltaDesdeFactura('Herramienta');
    initFormularioAltaDesdeFactura('Material');
    initConfirmacionFormBaja();
    initGarantiaFactura();
    initRestoreModalEquipoFacturaTrasEntidad();
    initBuscadoresModalEquipoFactura();
    initDatosEquiposDesdeSession();
    initFiltrosTabla();
    initFacturaToolbar();
    initGlobalClosures();

    verificarPendientesRestantes();
    recalcularTotales();
    aplicarBloqueoRenglonesCompletados();
  }

  Object.assign(window, {
    confirmarAbrirCrearFactura,
    obtenerRutaFactura,
    obtenerRutaEquiposCrear,
    cerrarTodosLosModales,
    cerrarModalFactura,
    cerrarModal,
    abrirModalCrear,
    abrirModalEditar,
    verDetalles,
    abrirModalBaja,
    agregarDetalleFila,
    eliminarDetalleFila,
    renumerarIndicesFilas,
    cambiarOperacion,
    validarCantidad,
    limitarLongitud,
    calcularSubtotalFila,
    recalcularTotales,
    resetearTotales,
    generarNumeroFactura,
    inicializarDetectorRenglon,
    verificarRenglonCompletoParaAlta,
    verificarRenglonCompletoParaEquipos: verificarRenglonCompletoParaAlta,
    verificarPendientesRestantes,
    marcarRenglonCompletado,
    debugClick,
    abrirModalProveedor,
    cerrarModalProveedor,
    recargarSelectProveedores,
    cargarModelosFactura,
    cargarSectoresFactura,
    cargarModelosFacturaPorMarcaYSeleccionar,
    cargarSectoresFacturaPorUbicacionYSeleccionar,
    cargarModelosPorMarcaYSeleccionar,
    cargarSectoresPorUbicacionYSeleccionar,
    mostrarModalEquipoActual,
    mostrarModalAltaActual,
    abrirAltaEquipoPendiente,
    omitirEquipoActualFactura,
    omitirHerramientaActualFactura: () => omitirAltaActualFactura('Herramienta'),
    omitirMaterialActualFactura: () => omitirAltaActualFactura('Material'),
    cerrarConfirmAltaEquiposFactura,
    cerrarModalEquipoDesdeFactura,
    cerrarModalEquipoFactura: cerrarModalEquipoDesdeFactura,
    cerrarModalHerramientaFactura: () => cerrarModalAltaDesdeFactura('Herramienta'),
    cerrarModalMaterialFactura: () => cerrarModalAltaDesdeFactura('Material'),
    facturasApplyToolbarFilters: applyToolbarFilters,
  });

  window.cerrarModalEquipo = cerrarModalEquipoDesdeFactura;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFacturasPage, { once: true });
  } else {
    initFacturasPage();
  }
})();
