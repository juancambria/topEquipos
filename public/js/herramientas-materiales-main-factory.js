(function() {
  'use strict';

  function createHMMain(config) {
    var c = window.HMCommon;
    if (!c || !config) return;

    function page() { return c.$(config.pageId); }
    var state = { selectedRow: null, editId: null, initial: '{}', touched: false, mode: 'create' };

    function syncStockPanelLayout(showPanel) {
      var modal = c.$(config.modalId);
      if (!modal) return;
      modal.classList.toggle('hm-modal-stock-active', !!showPanel);
    }

    function escapeHtml(value) {
      return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function renderItemRow(item) {
      var tbody = document.querySelector(config.rowSelector.replace(/\s+tr.*$/, ''));
      var tableSelector = config.rowSelector.replace(/\s+tbody.*$/, '');
      var row = tbody.querySelector('tr[data-id="' + item.id + '"]');
      if (!row) {
        var empty = tbody.querySelector('.td-vacio');
        if (empty) empty.closest('tr').remove();
        row = document.createElement('tr');
        var columnCount = document.querySelectorAll(tableSelector + ' thead th').length;
        for (var i = 0; i < columnCount; i++) row.appendChild(document.createElement('td'));
        row.tabIndex = 0;
        row.addEventListener('click', function() { selectRow(row); });
        row.addEventListener('dblclick', function() { selectRow(row); abrirModal('edit', row); });
        row.addEventListener('keydown', function(e) {
          if (e.key === 'Enter') {
            e.preventDefault();
            selectRow(row);
            abrirModal('edit', row);
          }
        });
        tbody.appendChild(row);
      }

      var family = item.familia && item.familia.nombre || item.familia_nombre || '';
      var brand = item.marca && item.marca.nombre || item.marca_nombre || '';
      var model = item.modelo && item.modelo.nombre || item.modelo_nombre || '';
      var name = config.descriptionField
        ? (item.descripcion || '')
        : (item.tipificacion && item.tipificacion.nombre || item.tipificacion_nombre || item.descripcion || '');
      row.dataset.id = String(item.id);
      row.dataset.familiaId = String(item[config.familyParam] || '');
      row.dataset.descripcion = name;
      row.dataset.marcaId = String(item[config.brandParam] || '');
      row.dataset.modeloId = String(item[config.modelParam] || '');
      if (config.tipificationParam) row.dataset.tipificacionId = String(item[config.tipificationParam] || '');
      if (config.stockField) {
        row.dataset.stock = String(item.stock || 0);
        row.dataset.tieneSeries = item.tiene_series ? 'true' : 'false';
        var stock = Number(item.stock || 0).toLocaleString('es-AR', { minimumFractionDigits: 4, maximumFractionDigits: 4 });
        [item.id, family || '—', name || '—', brand || '—', model || '—', stock].forEach(function(value, index) {
          row.cells[index].textContent = String(value);
        });
      } else {
        [item.id, family || '—', name || '—', brand || '—', model || '—'].forEach(function(value, index) {
          row.cells[index].textContent = String(value);
        });
      }
      var search = c.$('searchInput');
      if (search) row.style.display = !search.value || row.textContent.toLocaleLowerCase().indexOf(search.value.trim().toLocaleLowerCase()) >= 0 ? '' : 'none';
      selectRow(row);
      return row;
    }

    function removeItemRow(row) {
      if (!row) return;
      var tbody = row.parentElement;
      row.remove();
      selectRow(null);
      if (tbody.querySelector(config.rowSelector.split(' ').pop())) return;
      var empty = document.createElement('tr');
      var cell = document.createElement('td');
      cell.colSpan = document.querySelectorAll(config.rowSelector.replace(/\s+tbody.*$/, '') + ' thead th').length;
      cell.className = 'td-vacio';
      cell.appendChild(document.createTextNode('No hay registros. '));
      var create = document.createElement('button');
      create.type = 'button';
      create.className = 'btn btn-link';
      create.id = config.createEmptyButtonId;
      create.textContent = 'Crear el primero';
      create.addEventListener('click', function() { abrirModal('create'); });
      cell.appendChild(create);
      empty.appendChild(cell);
      tbody.appendChild(empty);
    }

    function updateSubmit() {
      var btn = c.$(config.saveButtonId);
      var form = c.$(config.formId);
      if (!btn || !form) return;
      var seriesEnabled = isSeriesEnabled();
      var complete = (config.requiredFields || []).every(function(id) {
        if (seriesEnabled && id === config.tipificationField) return true;
        var el = c.$(id);
        return !!el && String(el.value || '').trim() !== '';
      });
      if (complete && seriesEnabled && getSeriesCount() < 1) {
        complete = false;
      }
      if (state.mode === 'edit') {
        btn.disabled = !(complete && c.formSnapshot(form) !== state.initial);
        return;
      }
      btn.disabled = !complete;
    }

    function getSeriesCount() {
      if (!config.seriesField) return 0;
      return String(c.$(config.seriesField)?.value || '')
        .split(/-+/)
        .map(function(v) { return String(v || '').trim(); })
        .filter(Boolean)
        .length;
    }

    function isSeriesEnabled() {
      if (!config.seriesToggleField) return false;
      return String(c.$(config.seriesToggleField)?.value || '') === '1';
    }

    function applySeriesMode(enabled) {
      var hidden = c.$(config.seriesToggleField || '');
      var group = c.$(config.seriesGroupField || '');
      var series = c.$(config.seriesField || '');
      var stock = c.$(config.stockField || '');
      var tipificacion = c.$(config.tipificationField || '');

      if (hidden) hidden.value = enabled ? '1' : '0';
      if (group) group.hidden = !enabled;
      if (series) {
        series.required = !!enabled;
        if (!enabled) {
          series.value = '';
        }
      }
      if (stock) {
        stock.readOnly = !!enabled;
        if (enabled) {
          stock.value = String(getSeriesCount());
        }
      }
      if (tipificacion) {
        tipificacion.required = !enabled;
      }
      updateSubmit();
    }

    async function preguntarTieneSeriesCreate() {
      if (!config.seriesToggleField) return false;
      return c.openConfirm('Series de materiales', '¿Estos materiales contienen número de serie?', false);
    }

    async function cargarFamilias(selected) {
      var data = await c.fetchJson(page().dataset.apiFamilias);
      c.fillSelect(c.$(config.familyField), data.data, '— Seleccionar familia —', selected);
    }

    async function cargarTipificaciones(familiaId, selected) {
      var target = c.$(config.tipificationField);
      if (!target || !page().dataset.apiTipificaciones) return;
      var u = new URL(page().dataset.apiTipificaciones, window.location.origin);
      if (familiaId) u.searchParams.set(config.familyParam, familiaId);
      var data = await c.fetchJson(u.toString());
      c.fillSelect(target, data.data, '— Seleccionar —', selected);
    }

    async function cargarMarcas(familiaId, selected) {
      var u = new URL(page().dataset.apiMarcas, window.location.origin);
      if (familiaId) u.searchParams.set(config.familyParam, familiaId);
      var data = await c.fetchJson(u.toString());
      c.fillSelect(c.$(config.brandField), data.data, '— Seleccionar marca —', selected);
    }

    async function cargarModelos(familiaId, marcaId, selected) {
      var u = new URL(page().dataset.apiModelos, window.location.origin);
      if (familiaId) u.searchParams.set(config.familyParam, familiaId);
      if (marcaId) u.searchParams.set(config.brandParam, marcaId);
      var data = await c.fetchJson(u.toString());
      c.fillSelect(c.$(config.modelField), data.data, '— Seleccionar modelo —', selected);
    }

    async function cargarMovimientosStock(itemId) {
      var panel = c.$(config.stockPanelId || '');
      var list = c.$(config.stockInfoListId || '');
      if (!panel || !list || !page().dataset.movimientosStockBase || !itemId) {
        if (panel) panel.hidden = true;
        return;
      }

      panel.hidden = false;
      list.innerHTML = '<p class="hm-stock-panel-empty">Cargando información de stock...</p>';

      try {
        var url = page().dataset.movimientosStockBase.replace(/\/$/, '') + '/' + itemId + '/movimientos-stock';
        var data = await c.fetchJson(url);
        var rows = Array.isArray(data.data) ? data.data : [];
        if (!rows.length) {
          list.innerHTML = '<p class="hm-stock-panel-empty">Sin movimientos registrados.</p>';
          return;
        }

        list.innerHTML = rows.map(function(row) {
          return ''
            + '<section class="equipo-panel-factura hm-stock-card">'
            + '  <h3 class="equipo-panel-factura-titulo">' + escapeHtml(row.titulo || 'Datos') + '</h3>'
            + '  <dl class="equipo-panel-factura-dl">'
            + '    <div class="equipo-panel-factura-fila"><dt>Fecha</dt><dd>' + escapeHtml(row.fecha || '—') + '</dd></div>'
            + '    <div class="equipo-panel-factura-fila"><dt>Proveedor</dt><dd>' + escapeHtml(row.proveedor || 'Sin proveedor') + '</dd></div>'
            + '    <div class="equipo-panel-factura-fila"><dt>N° factura</dt><dd>' + escapeHtml(row.factura || 'Sin numero de factura') + '</dd></div>'
            + '    <div class="equipo-panel-factura-fila"><dt>Precio</dt><dd>' + escapeHtml(row.precio || 'Sin precio') + '</dd></div>'
            + '    <div class="equipo-panel-factura-fila"><dt>Unidades</dt><dd>' + escapeHtml(row.unidades || '0') + '</dd></div>'
            + '  </dl>'
            + '</section>';
        }).join('');
      } catch (err) {
        list.innerHTML = '<p class="hm-stock-panel-empty">' + String(err.message || 'No se pudo cargar el historial de stock.') + '</p>';
      }
    }

    async function abrirSeriesStock() {
      if (!state.selectedRow || !config.seriesButtonId || !config.seriesModalId || !config.seriesBodyId) return;
      var body = c.$(config.seriesBodyId);
      if (!body) return;
      body.innerHTML = '<tr><td colspan="3" class="td-vacio">Cargando series...</td></tr>';
      c.setModal(config.seriesModalId, true);

      try {
        var url = page().dataset.seriesStockBase.replace(/\/$/, '') + '/' + state.selectedRow.dataset.id + '/series-stock';
        var data = await c.fetchJson(url);
        var rows = Array.isArray(data.data) ? data.data : [];
        if (!rows.length) {
          body.innerHTML = '<tr><td colspan="3" class="td-vacio">Sin series en stock.</td></tr>';
          return;
        }
        body.innerHTML = rows.map(function(row) {
          return '<tr>'
            + '<td>' + escapeHtml(row.numero_serie || '') + '</td>'
            + '<td>' + escapeHtml(row.fecha_compra || '—') + '</td>'
            + '<td>' + escapeHtml(row.factura_numero || 'Sin numero de factura') + '</td>'
            + '</tr>';
        }).join('');
      } catch (err) {
        body.innerHTML = '<tr><td colspan="3" class="td-vacio">' + escapeHtml(err.message || 'No se pudieron cargar las series.') + '</td></tr>';
      }
    }

    function selectRow(row) {
      if (state.selectedRow) state.selectedRow.classList.remove('seleccionado');
      state.selectedRow = row || null;
      if (state.selectedRow) state.selectedRow.classList.add('seleccionado');
      if (c.$(config.editButtonId)) c.$(config.editButtonId).disabled = !state.selectedRow;
      if (c.$(config.deleteButtonId)) c.$(config.deleteButtonId).disabled = !state.selectedRow;
      if (c.$(config.seriesButtonId || '')) {
        var showSeries = !!state.selectedRow && state.selectedRow.dataset.tieneSeries === 'true';
        c.$(config.seriesButtonId).hidden = !showSeries;
        c.$(config.seriesButtonId).disabled = !showSeries;
      }
      if (c.$(config.selectedInfoId)) {
        c.$(config.selectedInfoId).textContent = state.selectedRow
          ? ('Seleccionado: ' + (row.dataset.descripcion || '') + ' (ID ' + row.dataset.id + ')')
          : 'Ningún registro seleccionado';
      }
      c.persistSelection(config.rowSelector, state.selectedRow ? row.dataset.id : '');
    }

    async function abrirModal(mode, row) {
      var form = c.$(config.formId);
      if (!form) return;
      form.reset();
      state.editId = null;

      if (mode === 'edit' && row) {
        state.mode = 'edit';
        state.editId = Number(row.dataset.id);
        c.$(config.modalTitleId).textContent = config.editModalTitle;
        form.action = page().dataset.actualizarBase.replace(/\/$/, '') + '/' + state.editId + '/actualizar';
        applySeriesMode(false);
        if (config.stockField) c.$(config.stockField).value = row.dataset.stock || '';
        await cargarFamilias(row.dataset.familiaId || '');
        await cargarTipificaciones(c.$(config.familyField).value, row.dataset.tipificacionId || '');
        await cargarMarcas(c.$(config.familyField).value, row.dataset.marcaId || '');
        await cargarModelos(c.$(config.familyField).value, c.$(config.brandField).value, row.dataset.modeloId || '');
        syncStockPanelLayout(true);
        await cargarMovimientosStock(state.editId);
      } else {
        state.mode = 'create';
        c.$(config.modalTitleId).textContent = config.createModalTitle;
        form.action = page().dataset.crearItem;
        await cargarFamilias('');
        await cargarTipificaciones('', '');
        c.fillSelect(c.$(config.brandField), [], '— Seleccionar marca —', '');
        c.fillSelect(c.$(config.modelField), [], '— Seleccionar modelo —', '');
        if (config.stockField) c.$(config.stockField).value = '';
        syncStockPanelLayout(false);
        if (c.$(config.stockPanelId || '')) c.$(config.stockPanelId).hidden = true;
        if (c.$(config.stockInfoListId || '')) c.$(config.stockInfoListId).innerHTML = '<p class="hm-stock-panel-empty">Sin movimientos registrados.</p>';
        applySeriesMode(false);
        if (config.seriesToggleField) {
          var tieneSeries = await preguntarTieneSeriesCreate();
          applySeriesMode(!!tieneSeries);
        }
      }

      state.initial = c.formSnapshot(form);
      state.touched = false;
      updateSubmit();
      c.setModal(config.modalId, true);
    }

    async function cerrarModal() {
      var form = c.$(config.formId);
      if (!form) return;
      var dirty = state.mode === 'create' ? state.touched : c.formSnapshot(form) !== state.initial;
      if (!dirty) return c.setModal(config.modalId, false);
      var ok = await c.openConfirm(config.closeTitle, 'Cerrar sin guardar cambios. ¿Desea continuar?', true);
      if (ok) c.setModal(config.modalId, false);
    }

    function bindQuickCreateButtons() {
      if (config.quickButtons.family) {
        c.$(config.quickButtons.family)?.addEventListener('click', async function() {
          var creada = await c.createQuickEntity({
            modalId: config.quickModalIds.family,
            title: 'Nueva Familia',
            bodyHtml: '<div class="form-grupo"><label for="' + config.quickInputIds.family + '">Nombre</label><input type="text" id="' + config.quickInputIds.family + '" maxlength="120" required></div>',
            confirmTitle: 'Crear familia',
            confirmMessage: 'Crear familia. ¿Desea continuar?',
            successMessage: 'Familia creada correctamente',
            url: page().dataset.crearFamilia,
            onBeforeOpen: function() { c.$(config.quickInputIds.family).value = ''; },
            buildPayload: function() { return { nombre: c.$(config.quickInputIds.family).value }; },
          });
          if (creada?.id) {
            await cargarFamilias(creada.id);
            await cargarTipificaciones(c.$(config.familyField).value, '');
            await cargarMarcas(c.$(config.familyField).value, '');
            c.fillSelect(c.$(config.modelField), [], '— Seleccionar modelo —', '');
            state.touched = true;
            updateSubmit();
          }
        });
      }

      if (config.quickButtons.tipification) {
        c.$(config.quickButtons.tipification)?.addEventListener('click', async function() {
          if (!c.requireSelect(c.$(config.familyField))) return;
          var creada = await c.createQuickEntity({
            modalId: config.quickModalIds.tipification,
            title: 'Nueva Tipificación',
            bodyHtml: '<div class="form-grupo"><label for="' + config.quickInputIds.tipification + '">Nombre</label><input type="text" id="' + config.quickInputIds.tipification + '" maxlength="120" required></div>',
            confirmTitle: 'Crear tipificación',
            confirmMessage: 'Crear tipificación. ¿Desea continuar?',
            successMessage: 'Tipificación creada correctamente',
            url: page().dataset.crearTipificacion,
            onBeforeOpen: function() { c.$(config.quickInputIds.tipification).value = ''; },
            buildPayload: function() {
              var p = { nombre: c.$(config.quickInputIds.tipification).value };
              p[config.familyParam] = c.$(config.familyField).value;
              return p;
            },
          });
          if (creada?.id) {
            await cargarTipificaciones(c.$(config.familyField).value, creada.id);
            state.touched = true;
            updateSubmit();
          }
        });
      }

      if (config.quickButtons.brand) {
        c.$(config.quickButtons.brand)?.addEventListener('click', async function() {
          if (!c.requireSelect(c.$(config.familyField))) return;
          var creada = await c.createQuickEntity({
            modalId: config.quickModalIds.brand,
            title: 'Nueva Marca',
            bodyHtml: '<div class="form-grupo"><label for="' + config.quickInputIds.brand + '">Nombre</label><input type="text" id="' + config.quickInputIds.brand + '" maxlength="120" required></div>',
            confirmTitle: 'Crear marca',
            confirmMessage: 'Crear marca. ¿Desea continuar?',
            successMessage: 'Marca creada correctamente',
            url: page().dataset.crearMarca,
            onBeforeOpen: function() { c.$(config.quickInputIds.brand).value = ''; },
            buildPayload: function() {
              var p = { nombre: c.$(config.quickInputIds.brand).value };
              p[config.familyParam] = c.$(config.familyField).value;
              return p;
            },
          });
          if (creada?.id) {
            await cargarMarcas(c.$(config.familyField).value, creada.id);
            await cargarModelos(c.$(config.familyField).value, c.$(config.brandField).value, '');
            state.touched = true;
            updateSubmit();
          }
        });
      }

      if (config.quickButtons.model) {
        c.$(config.quickButtons.model)?.addEventListener('click', async function() {
          if (!c.requireSelect(c.$(config.familyField)) || !c.requireSelect(c.$(config.brandField))) return;
          var creada = await c.createQuickEntity({
            modalId: config.quickModalIds.model,
            title: 'Nuevo Modelo',
            bodyHtml: '<div class="form-grupo"><label for="' + config.quickInputIds.model + '">Nombre</label><input type="text" id="' + config.quickInputIds.model + '" maxlength="120" required></div>',
            confirmTitle: 'Crear modelo',
            confirmMessage: 'Crear modelo. ¿Desea continuar?',
            successMessage: 'Modelo creado correctamente',
            url: page().dataset.crearModelo,
            onBeforeOpen: function() { c.$(config.quickInputIds.model).value = ''; },
            buildPayload: function() {
              var p = { nombre: c.$(config.quickInputIds.model).value };
              p[config.familyParam] = c.$(config.familyField).value;
              p[config.brandParam] = c.$(config.brandField).value;
              return p;
            },
          });
          if (creada?.id) {
            await cargarModelos(c.$(config.familyField).value, c.$(config.brandField).value, creada.id);
            state.touched = true;
            updateSubmit();
          }
        });
      }
    }

    function initForm() {
      var form = c.$(config.formId);
      if (!form || form.dataset.bound === '1') return;
      form.dataset.bound = '1';

      ['input', 'change'].forEach(function(evt) {
        form.addEventListener(evt, function() { state.touched = true; updateSubmit(); });
      });

      c.$(config.familyField).addEventListener('change', async function() {
        try {
          await cargarTipificaciones(this.value, '');
          await cargarMarcas(this.value, '');
          c.fillSelect(c.$(config.modelField), [], '— Seleccionar modelo —', '');
          updateSubmit();
        } catch (e) { c.toast(e.message, 'error'); }
      });
      c.$(config.brandField).addEventListener('change', async function() {
        try {
          await cargarModelos(c.$(config.familyField).value, this.value, '');
          updateSubmit();
        } catch (e) { c.toast(e.message, 'error'); }
      });

      if (config.seriesField && config.stockField) {
        var seriesInput = c.$(config.seriesField);
        var stockInput = c.$(config.stockField);
        seriesInput?.addEventListener('input', function() {
          if (!isSeriesEnabled() || !stockInput) return;
          stockInput.value = String(getSeriesCount());
          updateSubmit();
        });
        seriesInput?.addEventListener('keydown', function(event) {
          if (event.key !== 'Enter' || !isSeriesEnabled()) return;
          event.preventDefault();
          var value = String(seriesInput.value || '').trim();
          if (value && !value.endsWith('-')) {
            seriesInput.value = value + '-';
            seriesInput.dispatchEvent(new Event('input', { bubbles: true }));
          }
        });
      }

      bindQuickCreateButtons();

      form.addEventListener('submit', async function(e) {
        e.preventDefault();
        var isEdit = !!state.editId;
        var ok = await c.openConfirm(
          isEdit ? config.updateTitle : config.createTitle,
          (isEdit ? 'Actualizar' : 'Crear') + ' ' + config.entityLabel + '. ¿Desea continuar?',
          false
        );
        if (!ok) return;
        try {
          if (state.mode === 'create' && isSeriesEnabled()) {
            var seriesCount = getSeriesCount();
            if (seriesCount < 1) {
              c.toast('Ingresá al menos un número de serie.', 'warning');
              c.$(config.seriesField || '')?.focus();
              return;
            }
            if (c.$(config.stockField || '')) {
              c.$(config.stockField).value = String(seriesCount);
            }
          }
          var res = await c.postForm(form.action, form);
          if (res?.data?.id != null) renderItemRow(res.data);
          c.toast(res?.message || (isEdit ? 'Registro actualizado correctamente' : 'Registro creado correctamente'), 'success');
          c.setModal(config.modalId, false);
        } catch (err) {
          c.toast(err.message, 'error');
        }
      });
    }

    function initTable() {
      var rows = Array.from(document.querySelectorAll(config.rowSelector));
      rows.forEach(function(row) {
        row.tabIndex = 0;
        row.addEventListener('click', function() { selectRow(row); });
        row.addEventListener('dblclick', function() { selectRow(row); abrirModal('edit', row); });
        row.addEventListener('keydown', function(e) {
          if (e.key === 'Enter') {
            e.preventDefault();
            selectRow(row);
            abrirModal('edit', row);
          }
        });
      });

      CrudCommon.bindArrowRowNavigation({
        rowSelector: config.rowSelector,
        getSelectedRow: function() { return state.selectedRow; },
        onSelectRow: function(row) { selectRow(row); },
      });

      var pid = c.readPersistedSelection(config.rowSelector);
      if (pid) {
        var row = rows.find(function(r) { return String(r.dataset.id) === String(pid); });
        if (row) {
          selectRow(row);
          row.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
      }
    }

    function initToolbar() {
      c.$(config.createButtonId)?.addEventListener('click', function() { abrirModal('create'); });
      if (config.createEmptyButtonId) c.$(config.createEmptyButtonId)?.addEventListener('click', function() { abrirModal('create'); });
      c.$(config.editButtonId)?.addEventListener('click', function() { if (state.selectedRow) abrirModal('edit', state.selectedRow); });
      c.$(config.seriesButtonId || '')?.addEventListener('click', abrirSeriesStock);
      c.$(config.deleteButtonId)?.addEventListener('click', function() {
        if (!state.selectedRow) return;
        var row = state.selectedRow;
        abrirModalConfirmacion(config.deleteTitle, config.deleteMessage, async function() {
          try {
            await c.postJson(page().dataset.bajaBase.replace(/\/$/, '') + '/' + row.dataset.id + '/baja', {});
            c.toast('Registro eliminado correctamente', 'success');
            removeItemRow(row);
          } catch (e) {
            c.toast(e.message, 'error');
          }
        }, false, false);
      });

      document.addEventListener('keydown', function(e) {
        if (!page() || !e.altKey || e.ctrlKey || e.metaKey || e.repeat) return;
        var k = (e.key || '').toLowerCase();
        var map = {};
        map[config.shortcuts.create] = config.createButtonId;
        map[config.shortcuts.edit] = config.editButtonId;
        map[config.shortcuts.delete] = config.deleteButtonId;
        var btn = c.$(map[k] || '');
        if (!btn || btn.disabled) return;
        e.preventDefault();
        e.stopPropagation();
        btn.click();
      }, true);
    }

    function init() {
      if (!page()) return;
      initForm();
      initToolbar();
      initTable();
      CrudCommon.initSearchInput();
      CrudCommon.initSortableHeaders(config.sortableHeaderSelector);
    }

    document.addEventListener('DOMContentLoaded', init);
    window[config.closeFunctionName] = cerrarModal;
    if (config.seriesModalId) {
      window.cerrarModalMaterialSeries = function() { c.setModal(config.seriesModalId, false); };
    }
  }

  window.createHMMain = createHMMain;
})();
