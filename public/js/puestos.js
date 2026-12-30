(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var tabla = document.getElementById('tablaPuestos');
        if (!tabla) return;

        var modal = document.getElementById('modalPuesto');
        var form = document.getElementById('formPuesto');
        var titulo = document.getElementById('modalPuestoTitulo');
        var ubicacion = document.getElementById('puestoUbicacionId');
        var sector = document.getElementById('puestoSectorId');
        var nombre = document.getElementById('puestoNombre');
        var info = document.getElementById('selectedPuestoInfo');
        var btnEditar = document.getElementById('btnEditarPuesto');
        var btnEliminar = document.getElementById('btnEliminarPuesto');
        var btnGuardar = document.getElementById('modalPuestoSubmit');
        var tbody = tabla.querySelector('tbody');
        var selectedRow = null;

        function showModal(show) {
            modal.classList.toggle('show', show);
            modal.setAttribute('aria-hidden', show ? 'false' : 'true');
        }

        function cargarSectores(ubicacionId, selectedId) {
            sector.innerHTML = '<option value="">— Seleccionar sector —</option>';
            if (!ubicacionId) return Promise.resolve();
            return fetch('/api/sectores/ubicacion/' + encodeURIComponent(ubicacionId), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then(function (response) { return response.json(); })
                .then(function (sectores) {
                    sectores.forEach(function (s) {
                        var option = document.createElement('option');
                        option.value = s.id;
                        option.textContent = s.nombre;
                        sector.appendChild(option);
                    });
                    if (selectedId) sector.value = selectedId;
                });
        }

        window.abrirModalPuesto = function (mode, row) {
            var dataset = row ? row.dataset : null;
            titulo.textContent = mode === 'editar' ? 'Editar Puesto' : 'Nuevo Puesto';
            form.action = mode === 'editar' && dataset ? '/puestos/' + dataset.id + '/actualizar' : '/puestos/crear';
            nombre.value = dataset ? dataset.nombre || '' : '';
            ubicacion.value = dataset ? dataset.ubicacionId || '' : '';
            cargarSectores(ubicacion.value, dataset ? dataset.sectorId || '' : '').then(function () {
                showModal(true);
            });
        };

        window.cerrarModalPuesto = function () {
            showModal(false);
        };

        function setSelectedRow(row) {
            if (selectedRow) selectedRow.classList.remove('seleccionado');
            selectedRow = row || null;
            if (selectedRow) selectedRow.classList.add('seleccionado');
            info.textContent = selectedRow
                ? 'Puesto "' + selectedRow.dataset.nombre + '" seleccionado'
                : 'Ningún puesto seleccionado';
            btnEditar.disabled = !selectedRow;
            btnEliminar.disabled = !selectedRow;
        }

        function createRow(puesto, ubicacionData, sectorData) {
            var row = document.createElement('tr');
            row.dataset.id = puesto.id;
            row.dataset.nombre = puesto.nombre || '';
            row.dataset.ubicacionId = puesto.ubicacion_id || (ubicacionData && ubicacionData.id) || '';
            row.dataset.sectorId = puesto.sector_id || (sectorData && sectorData.id) || '';
            [puesto.id, '', '', puesto.nombre || ''].forEach(function (value) {
                var cell = document.createElement('td');
                cell.textContent = value == null ? '' : String(value);
                row.appendChild(cell);
            });
            var ubicacionNombre = [
                ubicacionData && ubicacionData.codigo ? ubicacionData.codigo + ' - ' : '',
                ubicacionData && ubicacionData.nombre ? ubicacionData.nombre : '—'
            ].join('');
            row.children[1].textContent = ubicacionNombre;
            row.children[2].textContent = (sectorData && sectorData.nombre) || '—';
            return row;
        }

        function findRow(id) {
            return Array.from(tbody.querySelectorAll('tr[data-id]'))
                .find(function (row) { return String(row.dataset.id) === String(id); });
        }

        function upsertPuesto(puesto, ubicacionData, sectorData) {
            var row = findRow(puesto.id);
            var replacement = createRow(puesto, ubicacionData, sectorData);
            if (row) {
                row.replaceWith(replacement);
                if (selectedRow === row) setSelectedRow(replacement);
                return replacement;
            }
            var empty = tbody.querySelector('.td-vacio');
            if (empty) empty.closest('tr').remove();
            tbody.appendChild(replacement);
            return replacement;
        }

        function errorMessage(data, fallback) {
            var errors = data && data.errors ? data.errors : {};
            var firstField = Object.keys(errors)[0];
            return (firstField && Array.isArray(errors[firstField]) ? errors[firstField][0] : null)
                || (data && data.message)
                || fallback;
        }

        ubicacion.addEventListener('change', function () {
            cargarSectores(ubicacion.value, '');
        });

        tbody.addEventListener('click', function (event) {
            var row = event.target.closest('tr[data-id]');
            if (!row) return;
            setSelectedRow(row);
        });

        tbody.addEventListener('dblclick', function (event) {
            var row = event.target.closest('tr[data-id]');
            if (row) window.abrirModalPuesto('editar', row);
        });

        btnEditar.addEventListener('click', function () {
            if (selectedRow) window.abrirModalPuesto('editar', selectedRow);
        });

        btnEliminar.addEventListener('click', function () {
            if (!selectedRow) return;
            if (!window.confirm('Dar de baja este puesto. ¿Desea continuar?')) return;
            var row = selectedRow;
            btnEliminar.disabled = true;
            fetch('/puestos/' + row.dataset.id + '/baja', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                }
            }).then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok || !data.success) throw new Error(errorMessage(data, 'No se pudo dar de baja el puesto.'));
                    row.remove();
                    setSelectedRow(null);
                    if (!tbody.querySelector('tr[data-id]')) {
                        var empty = document.createElement('tr');
                        var cell = document.createElement('td');
                        cell.colSpan = 4;
                        cell.className = 'td-vacio';
                        cell.appendChild(document.createTextNode('No hay puestos. '));
                        var createButton = document.createElement('button');
                        createButton.type = 'button';
                        createButton.className = 'btn btn-link';
                        createButton.textContent = 'Crear el primero';
                        createButton.addEventListener('click', function () { window.abrirModalPuesto('crear'); });
                        cell.appendChild(createButton);
                        empty.appendChild(cell);
                        tbody.appendChild(empty);
                    }
                    mostrarToast(data.message || 'Puesto eliminado correctamente', 'success');
                });
            }).catch(function (error) {
                mostrarToast(error.message || 'Error al eliminar el puesto', 'error');
            }).finally(function () {
                btnEliminar.disabled = !selectedRow;
            });
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (btnGuardar) btnGuardar.disabled = true;
            try {
                var response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                var data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(errorMessage(data, 'No se pudo guardar el puesto.'));
                }

                if (data.puesto) {
                    var editedRow = upsertPuesto(data.puesto, data.puesto.ubicacion, data.puesto.sector);
                    setSelectedRow(editedRow);
                } else {
                    var createdRows = data.puestos || [];
                    var firstRow = null;
                    createdRows.forEach(function (puesto) {
                        var row = upsertPuesto(puesto, data.ubicacion, data.sector);
                        if (!firstRow) firstRow = row;
                    });
                    if (firstRow) setSelectedRow(firstRow);
                }
                window.cerrarModalPuesto();
                mostrarToast(data.message || 'Puesto guardado correctamente', 'success');
            } catch (error) {
                mostrarToast(error.message || 'Error al guardar el puesto', 'error');
            } finally {
                if (btnGuardar) btnGuardar.disabled = false;
            }
        });
    });
})();
