(function() {
    'use strict';

    // Esperar a que el DOM esté listo
    document.addEventListener('DOMContentLoaded', function() {

    var overlay = document.getElementById('modalTipo');
    var form = document.getElementById('formTipo');
    var titulo = document.getElementById('modalTipoTitulo');
    var inputNombre = document.getElementById('tipoNombre');
    var submitBtn = document.getElementById('modalTipoSubmit');
    var tipoOriginalNombre = '';
    var tipoHasChanges = false;
    var tipoEditMode = false;
    var tipoIsSubmitting = false;

    if (!overlay || !form) return;
    if (form.dataset.boundBy && form.dataset.boundBy !== 'tipos') return;
    form.dataset.boundBy = 'tipos';

    function actualizarEstadoSubmitTipo() {
        if (!submitBtn) return;
        if (!tipoEditMode) {
            tipoHasChanges = inputNombre.value.trim() !== '';
            submitBtn.disabled = !tipoHasChanges;
            submitBtn.classList.toggle('disabled', !tipoHasChanges);
            if (tipoHasChanges) {
                submitBtn.removeAttribute('title');
            } else {
                submitBtn.title = 'Bloqueado: completa el nombre para habilitar';
            }
            return;
        }

        tipoHasChanges = inputNombre.value.trim() !== tipoOriginalNombre.trim();
        submitBtn.disabled = !tipoHasChanges;
        submitBtn.classList.toggle('disabled', !tipoHasChanges);
        if (tipoHasChanges) {
            submitBtn.removeAttribute('title');
        } else {
            submitBtn.title = 'Bloqueado: haz un cambio para habilitar';
        }
    }

    async function ejecutarSubmitTipo() {
        tipoIsSubmitting = true;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Guardar';
        
        try {
            const formData = new FormData(form);
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' })
            });
            const text = await response.text();
            var data;
            try {
                data = text ? JSON.parse(text) : {};
            } catch (parseErr) {
                mostrarToast('Respuesta inválida del servidor', 'error');
                return;
            }
            if (!response.ok || !data.success) {
                var msg = 'Error al guardar';
                if (data.errors) {
                    var vals = Object.values(data.errors);
                    var flat = vals.length ? vals.flat() : [];
                    if (flat.length) msg = String(flat[0]);
                } else if (data.message) {
                    msg = data.message;
                }
                mostrarToast(msg, 'error');
                return;
            }
            mostrarToast(data.message || 'Operación completada correctamente', 'success');
            if (data.id != null) actualizarFilaTipo(data, data.id);
            forceCerrarModalTipo();
            if (document.querySelector('.pagina-gestion-equipos-sector')) {
                window.dispatchEvent(new CustomEvent('gesTipoCreado', { detail: data }));
                return;
            }
        } catch (error) {
            console.error('Submit error:', error);
            mostrarToast('Error al guardar', 'error');
        } finally {
            tipoIsSubmitting = false;
            submitBtn.disabled = false;
            submitBtn.textContent = 'Guardar';
        }
    }

    // Guarda y actualiza la fila sin salir de la vista actual.
    form.addEventListener('submit', async function(e) {
        e.preventDefault();
        if (submitBtn.disabled || tipoIsSubmitting) return;
        var esCrear = form.action.includes('/crear');
        var nombreActual = inputNombre.value.trim();

        abrirModalConfirmacion(
            esCrear ? 'Crear tipo' : 'Actualizar tipo',
            esCrear
                ? '¿Desea crear el tipo "' + nombreActual + '"?'
                : '¿Desea actualizar el tipo a "' + nombreActual + '"?',
            function() {
                ejecutarSubmitTipo();
            },
            false,
            false
        );
    });

    window.abrirModalTipo = function(mode, id, nombre) {
        if (mode === 'crear') {
            titulo.textContent = 'Nuevo Tipo';
            form.action = '/tipos/crear';
            inputNombre.value = '';
            submitBtn.textContent = 'Guardar';
            tipoOriginalNombre = '';
            tipoHasChanges = false;
            tipoEditMode = false;
        } else {
            titulo.textContent = 'Editar Tipo';
            form.action = '/tipos/' + id + '/actualizar';
            inputNombre.value = nombre || '';
            submitBtn.textContent = 'Guardar';
            tipoOriginalNombre = nombre || '';
            tipoHasChanges = false;
            tipoEditMode = true;
        }
        actualizarEstadoSubmitTipo();
        overlay.setAttribute('aria-hidden', 'false');
    };

    function forceCerrarModalTipo() {
        tipoOriginalNombre = '';
        tipoHasChanges = false;
        tipoEditMode = false;
        overlay.setAttribute('aria-hidden', 'true');
    }

    window.cerrarModalTipo = function() {
        if (tipoIsSubmitting) {
            forceCerrarModalTipo();
            return;
        }
        if (!tipoHasChanges) {
            forceCerrarModalTipo();
            return;
        }
        abrirModalConfirmacion(
            'Cerrar tipo',
            'Se van a perder los cambios realizados. ¿Desea continuar?',
            forceCerrarModalTipo,
            false,
            true
        );
    };

    inputNombre.addEventListener('input', actualizarEstadoSubmitTipo);

    overlay.addEventListener('click', function(e) { if (e.target === overlay) cerrarModalTipo(); });

    var btnEliminarTipo = document.getElementById('btnEliminarTipo');
    var formEliminarTipo = document.getElementById('formEliminarTipo');
    var selectedTipoInfo = document.getElementById('selectedTipoInfo');

    var btnEditarTipo = document.getElementById('btnEditarTipo');
    var seleccion = CrudCommon.createRowSelection({
        rowSelector: '#tablaTipos tbody tr[data-id]',
        selectedInfo: selectedTipoInfo,
        buttons: [btnEliminarTipo, btnEditarTipo],
        outsideIgnoreSelectors: ['#btnEliminarTipo', '#btnEditarTipo'],
        formatInfo: function(row) {
            return row
                ? 'Tipo seleccionado: ' + row.dataset.nombre + ' (ID ' + row.dataset.id + ')'
                : 'Ningún tipo seleccionado';
        },
        onDoubleClick: function(row) {
            abrirModalTipo('editar', row.dataset.id, row.dataset.nombre);
        },
    });

    function bindTipoRow(row) {
        row.tabIndex = 0;
        row.addEventListener('click', function() { seleccion.select(row); });
        row.addEventListener('dblclick', function() {
            if (seleccion.getSelectedRow() !== row) seleccion.select(row);
            abrirModalTipo('editar', row.dataset.id, row.dataset.nombre);
        });
    }

    function actualizarFilaTipo(data, id) {
        var tbody = document.querySelector('#tablaTipos tbody');
        if (!tbody) return null;
        var row = tbody.querySelector('tr[data-id="' + id + '"]');
        if (!row) {
            var empty = tbody.querySelector('.td-vacio');
            if (empty) empty.closest('tr').remove();
            row = document.createElement('tr');
            row.dataset.id = String(id);
            row.innerHTML = '<td></td><td></td>';
            tbody.appendChild(row);
            bindTipoRow(row);
        }
        row.dataset.nombre = data.nombre || '';
        row.cells[0].textContent = String(id);
        row.cells[1].textContent = data.nombre || '';
        var search = document.getElementById('searchInput');
        if (search) row.style.display = !search.value || row.textContent.toLocaleLowerCase().indexOf(search.value.trim().toLocaleLowerCase()) >= 0 ? '' : 'none';
        if (seleccion.getSelectedRow() !== row) seleccion.select(row);
        return row;
    }

    if (btnEditarTipo) {
        btnEditarTipo.addEventListener('click', function() {
            var row = seleccion.getSelectedRow();
            if (!row) return;
            abrirModalTipo('editar', row.dataset.id, row.dataset.nombre);
        });
    }

    if (btnEliminarTipo) {
        btnEliminarTipo.addEventListener('click', function() {
            CrudCommon.confirmSelectedRow({
                getRow: seleccion.getSelectedRow,
                emptyMessage: 'Selecciona un tipo válido primero',
                alertType: 'toast',
                title: 'Eliminar tipo',
                message: function(row) {
                    return '¿Estás seguro de eliminar el tipo "' + row.dataset.nombre + '"?';
                },
                onConfirm: function(row) {
                    mostrarToast('Eliminando el tipo...', 'warning');
                    var target = '/tipos/' + parseInt(row.dataset.id, 10) + '/baja';
                    fetch(target, {
                        method: 'POST',
                        headers: CrudCommon.jsonHeaders({ 'X-Requested-With': 'XMLHttpRequest' }),
                        body: new FormData(formEliminarTipo)
                    }).then(function(response) {
                        return response.json().then(function(data) {
                            if (!response.ok || !data.success) throw new Error(data.message || 'No se pudo eliminar el tipo');
                            row.remove();
                            seleccion.clear();
                            var tbody = document.querySelector('#tablaTipos tbody');
                            if (tbody && !tbody.querySelector('tr[data-id]')) {
                                tbody.innerHTML = '<tr><td colspan="2" class="td-vacio">No hay tipos. <button type="button" class="btn btn-link" onclick="abrirModalTipo(&quot;crear&quot;)">Crear el primero</button></td></tr>';
                            }
                            mostrarToast(data.message || 'Tipo eliminado correctamente', 'success');
                        });
                    }).catch(function(error) { mostrarToast(error.message || 'No se pudo eliminar el tipo', 'error'); });
                },
            });
        });
    }

    CrudCommon.initSearchInput();
    CrudCommon.initSortableHeaders('#tablaTipos th.sortable');
    CrudCommon.bindConfirmForms('#tablaTipos .form-baja', {
        title: 'Eliminar tipo',
        message: function(form) {
            var tipoNombre = form.closest('tr').querySelector('td:nth-child(2)').textContent;
            return '¿Estás seguro de eliminar el tipo "' + tipoNombre + '"?';
        },
        onConfirm: function(form) {
            mostrarToast('Eliminando el tipo...', 'warning');
            form.submit();
        },
    });

    }); // Fin DOMContentLoaded

})();
