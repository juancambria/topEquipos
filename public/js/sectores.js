(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        var overlay = document.getElementById('modalSector');
        var form = document.getElementById('formSector');
        var titulo = document.getElementById('modalSectorTitulo');
        var inputNombre = document.getElementById('sectorNombre');
        var submitBtn = document.getElementById('modalSectorSubmit');

        var overlayUbicaciones = document.getElementById('modalUbicacionesSector');
        var tituloUbicaciones = document.getElementById('tituloUbicacionesSector');
        var bodyUbicaciones = document.getElementById('bodyUbicacionesSector');
        var btnAgregarUbicacion = document.getElementById('btnAgregarUbicacionDesdeSector');
        var selectAllUbicaciones = document.getElementById('selectAllUbicacionesSector');

        var btnEditar = document.getElementById('btnEditarSector');
        var btnEliminar = document.getElementById('btnEliminarSector');
        var btnVerUbicaciones = document.getElementById('btnVerUbicacionesSector');
        var selectedInfo = document.getElementById('selectedSectorInfo');

        if (!overlay || !form || !inputNombre || !submitBtn) {
            return;
        }
        if (form.dataset.boundBy && form.dataset.boundBy !== 'sectores') {
            return;
        }
        form.dataset.boundBy = 'sectores';

        var sectorOriginalNombre = '';
        var sectorHasChanges = false;
        var sectorEditMode = false;
        var sectorSubmitting = false;
        var currentSector = { id: null, nombre: '' };
        var ubicacionesEstadoInicial = {};

        function actualizarEstadoSubmit() {
            if (sectorSubmitting) {
                submitBtn.disabled = true;
                return;
            }

            if (!sectorEditMode) {
                sectorHasChanges = inputNombre.value.trim() !== '';
                submitBtn.disabled = !sectorHasChanges;
                submitBtn.classList.toggle('disabled', !sectorHasChanges);
                return;
            }

            sectorHasChanges = inputNombre.value.trim() !== sectorOriginalNombre.trim();
            submitBtn.disabled = !sectorHasChanges;
            submitBtn.classList.toggle('disabled', !sectorHasChanges);
        }

        function forceCerrarModalSector() {
            overlay.setAttribute('aria-hidden', 'true');
            sectorOriginalNombre = '';
            sectorHasChanges = false;
            sectorEditMode = false;
            sectorSubmitting = false;
            submitBtn.textContent = 'Guardar';
            submitBtn.classList.remove('disabled');
        }

        function responseError(data, fallback) {
            var errors = data && data.errors ? data.errors : {};
            var firstField = Object.keys(errors)[0];
            return (firstField && Array.isArray(errors[firstField]) ? errors[firstField][0] : null)
                || (data && data.message)
                || fallback;
        }

        async function guardarSector() {
            sectorSubmitting = true;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Guardar';
            var estabaEditando = sectorEditMode;

            try {
                var formData = new FormData(form);
                formData.set('_token', CrudCommon.getCsrfToken());

                var response = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                var data = await response.json();
                if (!response.ok || !data.success) {
                    var errorMessage = responseError(data, 'No se pudo guardar el sector');
                    mostrarToast(errorMessage, 'error');
                    return;
                }

                mostrarToast(data.message || 'Sector guardado correctamente', 'success');
                upsertSectorRow(data, !estabaEditando);
                forceCerrarModalSector();

                if (document.querySelector('.pagina-gestion-equipos-sector')) {
                    window.dispatchEvent(new CustomEvent('gesSectorCreado', { detail: data }));
                    return;
                }

                if (overlayUbicaciones && overlayUbicaciones.getAttribute('aria-hidden') === 'false' && currentSector.id) {
                    setTimeout(function() {
                        abrirModalUbicacionesSector(currentSector.id, currentSector.nombre);
                    }, 100);
                    return;
                }

                var modalSectoresUbicacion = document.getElementById('modalSectores');
                if (!estabaEditando && modalSectoresUbicacion && modalSectoresUbicacion.style.display === 'flex') {
                    window.dispatchEvent(new CustomEvent('sectorCreado'));
                    return;
                }
            } catch (error) {
                console.error(error);
                mostrarToast('Error al guardar el sector', 'error');
            } finally {
                sectorSubmitting = false;
                submitBtn.textContent = 'Guardar';
                actualizarEstadoSubmit();
            }
        }

        window.abrirModalSector = function(mode, id, nombre) {
            sectorEditMode = mode === 'editar';
            sectorOriginalNombre = sectorEditMode ? (nombre || '') : '';
            sectorHasChanges = false;
            sectorSubmitting = false;

            if (sectorEditMode) {
                titulo.textContent = 'Editar Sector';
                form.action = '/sectores/' + id + '/actualizar';
                inputNombre.value = sectorOriginalNombre;
                submitBtn.textContent = 'Guardar';
            } else {
                titulo.textContent = 'Nuevo Sector';
                form.action = '/sectores/crear';
                inputNombre.value = '';
                submitBtn.textContent = 'Guardar';
            }

            actualizarEstadoSubmit();
            overlay.setAttribute('aria-hidden', 'false');
            inputNombre.focus();
            inputNombre.select();
        };

        window.cerrarModalSector = function() {
            if (sectorSubmitting) {
                return;
            }

            if (!sectorHasChanges) {
                forceCerrarModalSector();
                return;
            }

            abrirModalConfirmacion(
                sectorEditMode ? 'Cerrar edición de sector' : 'Cerrar creación de sector',
                'Se van a perder los cambios realizados. ¿Desea continuar?',
                forceCerrarModalSector,
                false,
                true
            );
        };

        inputNombre.addEventListener('input', actualizarEstadoSubmit);

        function upsertSectorRow(data, created) {
            var tbody = document.querySelector('#tablaSectores tbody');
            if (!tbody || !data || data.id == null) return;

            var row = Array.from(tbody.querySelectorAll('tr[data-id]'))
                .find(function(item) { return String(item.dataset.id) === String(data.id); });
            if (row) {
                row.dataset.nombre = data.nombre || '';
                row.querySelector('td:nth-child(2)').textContent = data.nombre || '';
                ordenarSectorRow(row, false);
                seleccion.update();
                return;
            }
            if (!created) return;

            var empty = tbody.querySelector('.td-vacio');
            if (empty) empty.closest('tr').remove();

            row = document.createElement('tr');
            row.dataset.id = data.id;
            row.dataset.nombre = data.nombre || '';
            row.tabIndex = -1;
            row.innerHTML = '<td></td><td></td>';
            row.children[0].textContent = data.id;
            row.children[1].textContent = data.nombre || '';
            row.addEventListener('click', function() { seleccion.select(row); });
            row.addEventListener('dblclick', function() {
                window.abrirModalSector('editar', row.dataset.id, row.dataset.nombre);
            });

            if (created) ordenarSectorRow(row, true);
            seleccion.update();
            seleccion.select(row);
        }

        function ordenarSectorRow(row, appendDefault) {
            var tbody = row && row.parentElement;
            if (!tbody) return;
            var activeHeader = Array.from(document.querySelectorAll('#tablaSectores th.sortable'))
                .find(function(header) { return header.querySelector('.sort-icon')?.textContent.trim() !== '↕'; });
            if (!activeHeader) {
                if (appendDefault) tbody.appendChild(row);
                return;
            }

            var column = activeHeader.dataset.column;
            var order = activeHeader.dataset.order || 'asc';
            var before = Array.from(tbody.querySelectorAll('tr[data-id]')).find(function(item) {
                if (item === row) return false;
                var comparison = column === 'id'
                    ? Number(row.dataset.id) - Number(item.dataset.id)
                    : String(row.dataset.nombre || '').localeCompare(String(item.dataset.nombre || ''), undefined, { sensitivity: 'base' });
                return order === 'desc' ? comparison > 0 : comparison < 0;
            });
            tbody.insertBefore(row, before || null);
        }

        overlay.addEventListener('click', function(event) {
            if (event.target === overlay) {
                window.cerrarModalSector();
            }
        });

        form.addEventListener('submit', function(event) {
            event.preventDefault();

            if (submitBtn.disabled || sectorSubmitting) {
                return;
            }

            var nombreActual = inputNombre.value.trim();
            var tituloConfirmacion = sectorEditMode ? 'Actualizar sector' : 'Crear sector';
            var mensaje = sectorEditMode
                ? '¿Desea actualizar el sector a "' + nombreActual + '"?'
                : '¿Desea crear el sector "' + nombreActual + '"?';

            abrirModalConfirmacion(
                tituloConfirmacion,
                mensaje,
                guardarSector,
                false,
                false
            );
        });

        var seleccion = CrudCommon.createRowSelection({
            rowSelector: '#tablaSectores tbody tr[data-id]',
            selectedInfo: selectedInfo,
            buttons: [btnEditar, btnEliminar, btnVerUbicaciones],
            outsideIgnoreSelectors: ['#btnEditarSector', '#btnEliminarSector', '#btnVerUbicacionesSector'],
            formatInfo: function(row) {
                return row
                    ? 'Sector seleccionado: ' + row.dataset.nombre + ' (ID ' + row.dataset.id + ')'
                    : 'Ningún sector seleccionado';
            },
            onDoubleClick: function(row) {
                window.abrirModalSector('editar', row.dataset.id, row.dataset.nombre);
            }
        });

        if (btnEditar) {
            btnEditar.addEventListener('click', function() {
                var row = seleccion.getSelectedRow();
                if (!row) {
                    return;
                }
                window.abrirModalSector('editar', row.dataset.id, row.dataset.nombre);
            });
        }

        if (btnEliminar) {
            btnEliminar.addEventListener('click', function() {
                CrudCommon.confirmSelectedRow({
                    getRow: seleccion.getSelectedRow,
                    emptyMessage: 'Selecciona un sector primero',
                    alertType: 'toast',
                    title: 'Eliminar sector',
                    message: function(row) {
                        return '¿Desea eliminar el sector "' + row.dataset.nombre + '"?';
                    },
                    onConfirm: async function(row) {
                        try {
                            var response = await fetch('/sectores/' + row.dataset.id + '/baja', {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': CrudCommon.getCsrfToken()
                                }
                            });
                            var data = await response.json();

                            if (!response.ok || !data.success) {
                                mostrarToast(data.message || 'No se pudo eliminar el sector', 'error');
                                return;
                            }

                            mostrarToast(data.message || 'Sector eliminado correctamente', 'success');
                            row.remove();
                            seleccion.clear();
                            var tbody = document.querySelector('#tablaSectores tbody');
                            if (tbody && !tbody.querySelector('tr[data-id]')) {
                                var emptyRow = document.createElement('tr');
                                var cell = document.createElement('td');
                                cell.colSpan = 2;
                                cell.className = 'td-vacio';
                                cell.appendChild(document.createTextNode('No hay sectores. '));
                                var createButton = document.createElement('button');
                                createButton.type = 'button';
                                createButton.className = 'btn btn-link';
                                createButton.textContent = 'Crear el primero';
                                createButton.addEventListener('click', function() { window.abrirModalSector('crear'); });
                                cell.appendChild(createButton);
                                emptyRow.appendChild(cell);
                                tbody.appendChild(emptyRow);
                            }
                        } catch (error) {
                            console.error(error);
                            mostrarToast('Error al eliminar el sector', 'error');
                        }
                    }
                });
            });
        }

        function forceCerrarModalUbicacionesSector() {
            if (overlayUbicaciones) {
                overlayUbicaciones.setAttribute('aria-hidden', 'true');
            }
            if (bodyUbicaciones) {
                bodyUbicaciones.innerHTML = '';
            }
            if (selectAllUbicaciones) {
                selectAllUbicaciones.checked = false;
                selectAllUbicaciones.indeterminate = false;
            }
        }
        function actualizarEstadoSeleccionTodoUbicaciones() {
            if (!selectAllUbicaciones || !bodyUbicaciones) {
                return;
            }

            var checkboxes = bodyUbicaciones.querySelectorAll('.ubicacion-checkbox');
            var total = checkboxes.length;
            var marcados = bodyUbicaciones.querySelectorAll('.ubicacion-checkbox:checked').length;

            if (total === 0 || marcados === 0) {
                selectAllUbicaciones.indeterminate = false;
                selectAllUbicaciones.checked = false;
                return;
            }

            if (marcados === total) {
                selectAllUbicaciones.indeterminate = false;
                selectAllUbicaciones.checked = true;
                return;
            }

            selectAllUbicaciones.indeterminate = true;
            selectAllUbicaciones.checked = false;
        }


        window.cerrarModalUbicacionesSector = function() {
            forceCerrarModalUbicacionesSector();
        };

        async function syncUbicaciones() {
            var ids = Array.from(bodyUbicaciones.querySelectorAll('.ubicacion-checkbox:checked')).map(function(input) {
                return input.value;
            });

            try {
                var response = await fetch('/sectores/' + currentSector.id + '/sync-ubicaciones', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': CrudCommon.getCsrfToken()
                    },
                    body: JSON.stringify({ ubicacion_ids: ids })
                });
                var data = await response.json();

                if (!response.ok || !data.success) {
                    mostrarToast(data.message || 'No se pudieron actualizar las ubicaciones', 'error');
                    return false;
                }

                //mostrarToast(data.message || 'Ubicaciones actualizadas', 'success');
                return true;
            } catch (error) {
                console.error(error);
                mostrarToast('Error al actualizar ubicaciones', 'error');
                return false;
            }
        }

        async function abrirModalUbicacionesSector(sectorId, sectorNombre) {
            currentSector.id = sectorId;
            currentSector.nombre = sectorNombre || '';
            tituloUbicaciones.textContent = 'Ubicaciones del sector: ' + currentSector.nombre;
            overlayUbicaciones.setAttribute('aria-hidden', 'false');
            bodyUbicaciones.innerHTML = '<tr><td colspan="2">Cargando...</td></tr>';

            try {
                var response = await fetch('/sectores/' + sectorId + '/ubicaciones', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var ubicaciones = await response.json();

                if (!response.ok) {
                    throw new Error('Error al cargar ubicaciones');
                }

                ubicacionesEstadoInicial = {};
                bodyUbicaciones.innerHTML = '';

                if (!ubicaciones.length) {
                    bodyUbicaciones.innerHTML = '<tr><td colspan="2">No hay ubicaciones disponibles.</td></tr>';
                    actualizarEstadoSeleccionTodoUbicaciones();
                    if (typeof window.__refocusModal === 'function') {
                        window.__refocusModal(overlayUbicaciones);
                    }
                    return;
                }

                ubicaciones.forEach(function(ubicacion) {
                    ubicacionesEstadoInicial[String(ubicacion.id)] = !!ubicacion.asociado;

                    var tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>
                            <input
                                type="checkbox"
                                class="ubicacion-checkbox"
                                value="${ubicacion.id}"
                                ${ubicacion.asociado ? 'checked' : ''}
                            >
                        </td>
                        <td>${(ubicacion.codigo || '—')} - ${(ubicacion.nombre || '')}</td>
                    `;
                    bodyUbicaciones.appendChild(tr);
                });
                actualizarEstadoSeleccionTodoUbicaciones();
            } catch (error) {
                console.error(error);
                bodyUbicaciones.innerHTML = '<tr><td colspan="2">No se pudieron cargar las ubicaciones.</td></tr>';
                actualizarEstadoSeleccionTodoUbicaciones();
            }
            if (typeof window.__refocusModal === 'function') {
                window.__refocusModal(overlayUbicaciones);
            }
        }

        if (btnVerUbicaciones) {
            btnVerUbicaciones.addEventListener('click', function() {
                var row = seleccion.getSelectedRow();
                if (!row) {
                    return;
                }
                abrirModalUbicacionesSector(row.dataset.id, row.dataset.nombre);
            });
        }

        if (overlayUbicaciones) {
            overlayUbicaciones.addEventListener('click', function(event) {
                if (event.target === overlayUbicaciones) {
                    forceCerrarModalUbicacionesSector();
                }
            });
        }

        if (btnAgregarUbicacion) {
            btnAgregarUbicacion.addEventListener('click', function() {
                if (typeof window.abrirModalUbicacion !== 'function') {
                    mostrarToast('No se pudo abrir el modal de ubicación', 'error');
                    return;
                }
                window.abrirModalUbicacion('crear');
            });
        }

        window.addEventListener('ubicacionCreada', function() {
            if (overlayUbicaciones && overlayUbicaciones.getAttribute('aria-hidden') === 'false' && currentSector.id) {
                abrirModalUbicacionesSector(currentSector.id, currentSector.nombre);
            }
        });

        if (bodyUbicaciones) {
            bodyUbicaciones.addEventListener('change', function(event) {
                if (!event.target.classList.contains('ubicacion-checkbox')) {
                    return;
                }
                actualizarEstadoSeleccionTodoUbicaciones();
                syncUbicaciones();
            });
        }

        if (selectAllUbicaciones) {
            selectAllUbicaciones.addEventListener('change', function() {
                if (!bodyUbicaciones) {
                    return;
                }

                var checkboxes = bodyUbicaciones.querySelectorAll('.ubicacion-checkbox');
                checkboxes.forEach(function(checkbox) {
                    checkbox.checked = selectAllUbicaciones.checked;
                });
                actualizarEstadoSeleccionTodoUbicaciones();
                syncUbicaciones();
            });
        }

        CrudCommon.initSearchInput();
        CrudCommon.initSortableHeaders('#tablaSectores th.sortable');
    });
})();
