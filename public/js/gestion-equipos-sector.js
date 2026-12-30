(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var tablaUbicaciones = document.getElementById('tablaGesUbicaciones');
        var tablaSectores = document.getElementById('tablaGesSectores');
        var tablaPuestos = document.getElementById('tablaGesPuestos');
        var tablaDisponibles = document.getElementById('tablaGesTiposDisponibles');
        var tablaAsignados = document.getElementById('tablaGesTiposAsignados');
        var infoSeleccion = document.getElementById('infoSeleccionGES');
        var btnAsignar = document.getElementById('btnGesAsignar');
        var btnQuitar = document.getElementById('btnGesQuitar');
        var vistaSectores = document.getElementById('gesVistaSectores');
        var vistaAsignados = document.getElementById('gesVistaAsignados');
        var btnVolverSectores = document.getElementById('btnGesVolverSectores');
        var tituloAsignados = document.getElementById('gesTituloAsignados');
        var btnNuevoSector = document.getElementById('btnGesNuevoSector');
        var btnNuevoPuesto = document.getElementById('btnGesNuevoPuesto');
        var btnNuevoTipo = document.getElementById('btnGesNuevoTipo');
        var modalPuesto = document.getElementById('modalGesPuesto');
        var formPuesto = document.getElementById('formGesPuesto');
        var inputPuestoNombre = document.getElementById('gesPuestoNombre');
        var inputPuestoUbicacion = document.getElementById('gesPuestoUbicacionId');
        var inputPuestoSector = document.getElementById('gesPuestoSectorId');
        var btnCerrarPuesto = document.getElementById('btnCerrarGesPuesto');
        var btnCancelarPuesto = document.getElementById('btnCancelarGesPuesto');
        var btnGuardarPuesto = document.getElementById('btnGuardarGesPuesto');

        if (!tablaUbicaciones || !tablaSectores || !tablaPuestos || !tablaDisponibles || !tablaAsignados || !vistaSectores || !vistaAsignados) {
            return;
        }

        var state = {
            ubicacionId: null,
            ubicacionNombre: '',
            sectorId: null,
            sectorNombre: '',
            puestoId: null,
            puestoNombre: '',
            usaPuestos: false,
            tipoDisponibleId: null,
            tipoAsignadoId: null,
        };
        var activeTbody = null;
        var tableNavigation = [];
        var sortState = {
            tablaGesUbicaciones: { key: null, order: 'asc' },
            tablaGesSectores: { key: null, order: 'asc' },
        };

        function csrfToken() {
            var tokenMeta = document.querySelector('meta[name="csrf-token"]');
            return tokenMeta ? tokenMeta.getAttribute('content') : '';
        }

        function notify(message, type) {
            if (typeof mostrarToast === 'function') {
                mostrarToast(message, type || 'success');
                return;
            }
            if (type === 'error') {
                console.error(message);
            } else {
                console.log(message);
            }
        }

        function updateInfo() {
            if (!state.ubicacionId) {
                infoSeleccion.textContent = 'Seleccione una ubicación y un sector.';
                return;
            }

            if (!state.sectorId) {
                infoSeleccion.textContent = 'Ubicación: ' + state.ubicacionNombre + '. Seleccione un sector.';
                return;
            }

            if (state.usaPuestos && !state.puestoId) {
                infoSeleccion.textContent = 'Ubicación: ' + state.ubicacionNombre + ' | Sector: ' + state.sectorNombre + '. Seleccione un puesto.';
                return;
            }

            if (state.usaPuestos && state.puestoId) {
                infoSeleccion.textContent = 'Ubicación: ' + state.ubicacionNombre + ' | Sector: ' + state.sectorNombre + ' | Puesto: ' + state.puestoNombre;
                return;
            }

            infoSeleccion.textContent = 'Ubicación: ' + state.ubicacionNombre + ' | Sector: ' + state.sectorNombre;
        }

        function updateButtons() {
            var habilitar = state.ubicacionId && state.sectorId;
            if (habilitar && state.usaPuestos && !state.puestoId) {
                habilitar = false;
            }
            btnAsignar.disabled = !(habilitar && state.tipoDisponibleId);
            btnQuitar.disabled = !(habilitar && state.tipoAsignadoId);
            if (btnNuevoSector) {
                btnNuevoSector.disabled = !state.ubicacionId;
            }
            if (btnNuevoPuesto) {
                btnNuevoPuesto.disabled = !(state.ubicacionId && state.sectorId);
            }
            if (btnNuevoTipo) {
                btnNuevoTipo.disabled = !habilitar;
            }
        }

        function clearSelection(tbody) {
            tbody.querySelectorAll('tr.seleccionado').forEach(function (tr) {
                tr.classList.remove('seleccionado');
            });
        }

        function setPlaceholder(tbody, message, colspan) {
            tbody.innerHTML = '';
            var tr = document.createElement('tr');
            var td = document.createElement('td');
            td.className = 'td-vacio';
            td.colSpan = colspan;
            td.textContent = message;
            tr.appendChild(td);
            tbody.appendChild(tr);
        }

        function insertarSectorCreado(sector) {
            if (!sector || !sector.id || Number(sector.ubicacion_id) !== Number(state.ubicacionId)) {
                return;
            }

            var tbody = tablaSectores.querySelector('tbody');
            var existing = Array.from(tbody.querySelectorAll('tr[data-id]'))
                .find(function (row) { return String(row.dataset.id) === String(sector.id); });
            if (existing) {
                existing.dataset.nombre = sector.nombre || '';
                existing.children[1].textContent = sector.nombre || '';
                return;
            }

            var empty = tbody.querySelector('.td-vacio');
            if (empty) empty.closest('tr').remove();

            var row = document.createElement('tr');
            row.dataset.id = sector.id;
            row.dataset.nombre = sector.nombre || '';
            row.innerHTML = '<td></td><td></td>';
            row.children[0].textContent = sector.id;
            row.children[1].textContent = sector.nombre || '';
            tbody.appendChild(row);
            if (sortState.tablaGesSectores && sortState.tablaGesSectores.key) {
                reapplyCurrentSort(tablaSectores);
            } else {
                sortTbodyByIdAsc(tbody);
            }
        }

        function mostrarVistaSectores() {
            vistaSectores.classList.remove('ges-oculto');
            vistaAsignados.classList.add('ges-oculto');
        }

        function mostrarVistaAsignados() {
            vistaSectores.classList.add('ges-oculto');
            vistaAsignados.classList.remove('ges-oculto');
        }

        function seleccionarFila(tbody, row, onSelect) {
            if (!tbody || !row) {
                return;
            }

            activeTbody = tbody;
            clearSelection(tbody);
            row.classList.add('seleccionado');
            row.scrollIntoView({ block: 'nearest' });
            onSelect(row);
        }

        function bindRowSelection(tbody, onSelect) {
            tableNavigation.push({ tbody: tbody, onSelect: onSelect });
            tbody.addEventListener('click', function (event) {
                var row = event.target.closest('tr[data-id]');
                if (!row) {
                    return;
                }

                seleccionarFila(tbody, row, onSelect);
            });
        }

        function moverSeleccionTabla(direccion) {
            if (!activeTbody) {
                return false;
            }
            if (!activeTbody.closest('.ges-tabla-wrap') || activeTbody.closest('.ges-oculto')) {
                return false;
            }

            var config = tableNavigation.find(function (item) {
                return item.tbody === activeTbody;
            });
            if (!config) {
                return false;
            }

            var rows = Array.from(activeTbody.querySelectorAll('tr[data-id]'));
            if (!rows.length) {
                return false;
            }

            var actual = activeTbody.querySelector('tr.seleccionado[data-id]');
            var index = actual ? rows.indexOf(actual) : -1;
            var nextIndex = index + direccion;
            if (index === -1) {
                nextIndex = direccion > 0 ? 0 : rows.length - 1;
            }
            nextIndex = Math.max(0, Math.min(rows.length - 1, nextIndex));

            seleccionarFila(activeTbody, rows[nextIndex], config.onSelect);
            return true;
        }

        function sortTbodyByIdAsc(tbody) {
            if (!tbody) {
                return;
            }
            var rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
            if (rows.length <= 1) {
                return;
            }
            rows.sort(function (a, b) {
                return Number(a.dataset.id || 0) - Number(b.dataset.id || 0);
            });
            rows.forEach(function (row) {
                tbody.appendChild(row);
            });
        }

        function normalizeValue(value, type) {
            if (type === 'number') {
                var numeric = Number(value);
                return Number.isNaN(numeric) ? 0 : numeric;
            }
            return String(value || '').toLowerCase();
        }

        function updateSortIcons(table, activeKey, order) {
            table.querySelectorAll('th.ges-sortable').forEach(function (th) {
                var icon = th.querySelector('.ges-sort-icon');
                if (!icon) {
                    return;
                }
                if (th.dataset.sortKey === activeKey) {
                    icon.textContent = order === 'asc' ? '▲' : '▼';
                } else {
                    icon.textContent = '↕';
                }
            });
        }

        function sortTableRows(table, key, type, order) {
            var tbody = table.querySelector('tbody');
            if (!tbody) {
                return;
            }

            var rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
            if (rows.length <= 1) {
                updateSortIcons(table, key, order);
                return;
            }

            rows.sort(function (a, b) {
                var aValue = normalizeValue(a.dataset[key], type);
                var bValue = normalizeValue(b.dataset[key], type);

                if (aValue < bValue) {
                    return order === 'asc' ? -1 : 1;
                }
                if (aValue > bValue) {
                    return order === 'asc' ? 1 : -1;
                }
                return 0;
            });

            rows.forEach(function (row) {
                tbody.appendChild(row);
            });

            updateSortIcons(table, key, order);
        }

        function initTableSorting(table) {
            if (!table || !table.id) {
                return;
            }

            table.querySelectorAll('th.ges-sortable').forEach(function (th) {
                th.addEventListener('click', function () {
                    var key = th.dataset.sortKey;
                    var type = th.dataset.sortType || 'string';
                    if (!key) {
                        return;
                    }

                    var tableState = sortState[table.id] || { key: null, order: 'asc' };
                    var nextOrder = 'asc';

                    if (tableState.key === key) {
                        nextOrder = tableState.order === 'asc' ? 'desc' : 'asc';
                    }

                    sortState[table.id] = { key: key, order: nextOrder };
                    sortTableRows(table, key, type, nextOrder);
                });
            });
        }

        function reapplyCurrentSort(table) {
            if (!table || !table.id) {
                return;
            }
            var tableState = sortState[table.id];
            if (!tableState || !tableState.key) {
                return;
            }
            var th = table.querySelector('th.ges-sortable[data-sort-key="' + tableState.key + '"]');
            var type = th ? th.dataset.sortType || 'string' : 'string';
            sortTableRows(table, tableState.key, type, tableState.order);
        }

        function renderSectores(sectores) {
            var tbody = tablaSectores.querySelector('tbody');
            tbody.innerHTML = '';
            state.sectorId = null;
            state.sectorNombre = '';
            state.puestoId = null;
            state.puestoNombre = '';
            state.usaPuestos = false;
            state.tipoDisponibleId = null;
            state.tipoAsignadoId = null;

            if (!sectores.length) {
                setPlaceholder(tbody, 'No hay sectores para esta ubicación.', 2);
                setPlaceholder(tablaPuestos.querySelector('tbody'), 'No hay puestos para mostrar.', 2);
                setPlaceholder(tablaDisponibles.querySelector('tbody'), 'No hay tipos para mostrar.', 2);
                setPlaceholder(tablaAsignados.querySelector('tbody'), 'No hay tipos asignados.', 3);
                updateInfo();
                updateButtons();
                return;
            }

            sectores.forEach(function (sector) {
                var tr = document.createElement('tr');
                tr.dataset.id = sector.id;
                tr.dataset.nombre = sector.nombre || '';
                tr.innerHTML = '<td>' + sector.id + '</td><td>' + (sector.nombre || '') + '</td>';
                tbody.appendChild(tr);
            });
            if (sortState.tablaGesSectores && sortState.tablaGesSectores.key) {
                reapplyCurrentSort(tablaSectores);
            } else {
                sortTbodyByIdAsc(tbody);
            }

            setPlaceholder(tablaDisponibles.querySelector('tbody'), 'Seleccione un sector.', 2);
            setPlaceholder(tablaAsignados.querySelector('tbody'), 'Seleccione un sector.', 3);
            setPlaceholder(tablaPuestos.querySelector('tbody'), 'Seleccione un sector.', 2);
            updateInfo();
            updateButtons();
        }

        function renderPuestos(puestos, selectedPuestoId) {
            var tbody = tablaPuestos.querySelector('tbody');
            tbody.innerHTML = '';
            state.puestoId = null;
            state.puestoNombre = '';

            if (!state.usaPuestos) {
                setPlaceholder(tbody, 'Este sector no usa puestos.', 2);
                return;
            }

            if (!Array.isArray(puestos) || !puestos.length) {
                setPlaceholder(tbody, 'No hay puestos creados para este sector.', 2);
                return;
            }

            puestos.forEach(function (puesto) {
                var tr = document.createElement('tr');
                tr.dataset.id = puesto.id;
                tr.dataset.nombre = puesto.nombre || '';
                tr.innerHTML = '<td>' + puesto.id + '</td><td>' + (puesto.nombre || '') + '</td>';
                if (selectedPuestoId && Number(selectedPuestoId) === Number(puesto.id)) {
                    tr.classList.add('seleccionado');
                    state.puestoId = Number(puesto.id);
                    state.puestoNombre = puesto.nombre || '';
                }
                tbody.appendChild(tr);
            });
            sortTbodyByIdAsc(tbody);
        }

        function renderTipos(payload) {
            var tbodyDisponibles = tablaDisponibles.querySelector('tbody');
            var tbodyAsignados = tablaAsignados.querySelector('tbody');

            tbodyDisponibles.innerHTML = '';
            tbodyAsignados.innerHTML = '';
            state.tipoDisponibleId = null;
            state.tipoAsignadoId = null;
            state.usaPuestos = !!payload.usa_puestos;
            var puestoSeleccionado = payload.puesto_id || state.puestoId;
            renderPuestos(payload.puestos || [], puestoSeleccionado);

            if (state.usaPuestos && !state.puestoId) {
                setPlaceholder(tbodyDisponibles, 'Seleccione un puesto.', 2);
                setPlaceholder(tbodyAsignados, 'Seleccione un puesto.', 3);
                updateInfo();
                updateButtons();
                return;
            }

            if (!payload.disponibles || payload.disponibles.length === 0) {
                setPlaceholder(tbodyDisponibles, 'No hay tipos disponibles.', 2);
            } else {
                payload.disponibles.forEach(function (tipo) {
                    var tr = document.createElement('tr');
                    tr.dataset.id = tipo.idTipo;
                    tr.dataset.nombre = tipo.nombreTipo || '';
                    tr.innerHTML = '<td>' + tipo.idTipo + '</td><td>' + (tipo.nombreTipo || '') + '</td>';
                    tbodyDisponibles.appendChild(tr);
                });
                sortTbodyByIdAsc(tbodyDisponibles);
            }

            if (!payload.asignados || payload.asignados.length === 0) {
                setPlaceholder(tbodyAsignados, 'No hay tipos asignados al sector.', 3);
            } else {
                payload.asignados.forEach(function (tipo) {
                    var tr = document.createElement('tr');
                    tr.dataset.id = tipo.idTipo;
                    tr.dataset.nombre = tipo.nombreTipo || '';

                    var cantidad = tipo.CANTIDAD === null || typeof tipo.CANTIDAD === 'undefined'
                        ? ''
                        : tipo.CANTIDAD;

                    tr.innerHTML =
                        '<td>' + tipo.idTipo + '</td>' +
                        '<td>' + (tipo.nombreTipo || '') + '</td>' +
                        '<td><input class="ges-cantidad-input" type="number" min="1" step="1" value="' + cantidad + '" data-prev="' + cantidad + '" data-tipo-id="' + tipo.idTipo + '"></td>';

                    tbodyAsignados.appendChild(tr);
                });
                sortTbodyByIdAsc(tbodyAsignados);
            }

            updateButtons();
        }

        async function fetchSectores() {
            if (!state.ubicacionId) {
                return;
            }

            try {
                var response = await fetch('/lugares/equipos-sector/ubicaciones/' + state.ubicacionId + '/sectores', {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                var data = await response.json();

                if (!response.ok) {
                    throw new Error('No se pudieron cargar los sectores.');
                }

                renderSectores(data);
            } catch (error) {
                notify(error.message || 'Error al cargar sectores.', 'error');
            }
        }

        async function fetchTipos() {
            if (!state.ubicacionId || !state.sectorId) {
                return;
            }

            try {
                var response = await fetch(
                    '/lugares/equipos-sector/ubicaciones/' + state.ubicacionId + '/sectores/' + state.sectorId + '/tipos' + (state.puestoId ? ('?puesto_id=' + state.puestoId) : ''),
                    {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    }
                );
                var data = await response.json();

                if (!response.ok || !data.success) {
                    throw new Error(data.message || 'No se pudieron cargar los tipos.');
                }

                renderTipos(data);
            } catch (error) {
                notify(error.message || 'Error al cargar tipos.', 'error');
            }
        }

        async function postJson(url, body) {
            var response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify(body),
            });

            var data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Operación no completada.');
            }
            return data;
        }

        function contextoListo() {
            if (!state.ubicacionId || !state.sectorId) {
                return false;
            }
            return !(state.usaPuestos && !state.puestoId);
        }

        async function asignarTipo(tipoId) {
            if (!tipoId || !contextoListo()) {
                return;
            }

            try {
                await postJson('/lugares/equipos-sector/asignar', {
                    ubicacion_id: state.ubicacionId,
                    sector_id: state.sectorId,
                    puesto_id: state.puestoId,
                    tipo_id: tipoId,
                });

                notify('Tipo asignado correctamente.', 'success');
                await fetchTipos();
            } catch (error) {
                notify(error.message || 'No se pudo asignar el tipo.', 'error');
            }
        }

        async function quitarTipo(tipoId) {
            if (!tipoId || !contextoListo()) {
                return;
            }

            try {
                await postJson('/lugares/equipos-sector/quitar', {
                    ubicacion_id: state.ubicacionId,
                    sector_id: state.sectorId,
                    puesto_id: state.puestoId,
                    tipo_id: tipoId,
                });

                notify('Tipo quitado correctamente.', 'success');
                await fetchTipos();
            } catch (error) {
                notify(error.message || 'No se pudo quitar el tipo.', 'error');
            }
        }

        function upsertHidden(form, name, value) {
            if (!form) {
                return;
            }
            var input = form.querySelector('input[name="' + name + '"]');
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.appendChild(input);
            }
            input.value = value == null ? '' : String(value);
        }

        function abrirNuevoSector() {
            if (!state.ubicacionId || typeof window.abrirModalSector !== 'function') {
                return;
            }

            window.abrirModalSector('crear');
            var formSector = document.getElementById('formSector');
            upsertHidden(formSector, 'ubicacion_id', state.ubicacionId);
        }

        function abrirNuevoTipo() {
            if (btnNuevoTipo && btnNuevoTipo.disabled) {
                return;
            }
            if (typeof window.abrirModalTipo === 'function') {
                window.abrirModalTipo('crear');
            }
        }

        function abrirNuevoPuesto() {
            if (!modalPuesto || !formPuesto || !state.ubicacionId || !state.sectorId) {
                return;
            }

            formPuesto.reset();
            formPuesto.action = '/puestos/crear';
            inputPuestoUbicacion.value = state.ubicacionId;
            inputPuestoSector.value = state.sectorId;
            modalPuesto.classList.add('show');
            modalPuesto.setAttribute('aria-hidden', 'false');
            setTimeout(function () {
                inputPuestoNombre.focus();
            }, 0);
        }

        function cerrarNuevoPuesto() {
            if (!modalPuesto || !formPuesto) {
                return;
            }

            modalPuesto.classList.remove('show');
            modalPuesto.setAttribute('aria-hidden', 'true');
            formPuesto.reset();
        }

        btnAsignar.addEventListener('click', function () {
            asignarTipo(state.tipoDisponibleId);
        });

        btnQuitar.addEventListener('click', function () {
            quitarTipo(state.tipoAsignadoId);
        });

        tablaAsignados.addEventListener('change', async function (event) {
            var input = event.target.closest('.ges-cantidad-input');
            if (!input) {
                return;
            }

            if (!state.ubicacionId || !state.sectorId) {
                return;
            }

            var cantidad = input.value === '' ? null : Number(input.value);
            if (cantidad !== null && (!Number.isInteger(cantidad) || cantidad < 1)) {
                notify('La cantidad debe ser un número entero mayor o igual a 1.', 'error');
                input.value = input.dataset.prev || '';
                return;
            }

            try {
                await postJson('/lugares/equipos-sector/cantidad', {
                    ubicacion_id: state.ubicacionId,
                    sector_id: state.sectorId,
                    puesto_id: state.puestoId,
                    tipo_id: Number(input.dataset.tipoId),
                    cantidad: cantidad,
                });
                input.dataset.prev = input.value;
                notify('Cantidad actualizada.', 'success');
            } catch (error) {
                input.value = input.dataset.prev || '';
                notify(error.message || 'No se pudo actualizar la cantidad.', 'error');
            }
        });

        if (btnNuevoSector) {
            btnNuevoSector.addEventListener('click', abrirNuevoSector);
        }

        if (btnNuevoPuesto) {
            btnNuevoPuesto.addEventListener('click', abrirNuevoPuesto);
        }

        if (btnNuevoTipo) {
            btnNuevoTipo.addEventListener('click', abrirNuevoTipo);
        }

        if (btnCerrarPuesto) {
            btnCerrarPuesto.addEventListener('click', cerrarNuevoPuesto);
        }

        if (btnCancelarPuesto) {
            btnCancelarPuesto.addEventListener('click', cerrarNuevoPuesto);
        }

        if (modalPuesto) {
            modalPuesto.addEventListener('click', function (event) {
                if (event.target === modalPuesto) {
                    cerrarNuevoPuesto();
                }
            });
        }

        if (formPuesto) {
            formPuesto.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (btnGuardarPuesto) {
                    btnGuardarPuesto.disabled = true;
                }

                try {
                    var response = await fetch(formPuesto.action, {
                        method: 'POST',
                        body: new FormData(formPuesto),
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    var data = await response.json();
                    if (!response.ok || !data.success) {
                        var errors = data && data.errors ? data.errors : {};
                        var firstField = Object.keys(errors)[0];
                        var message = (firstField && Array.isArray(errors[firstField]) ? errors[firstField][0] : null)
                            || data?.message
                            || 'No se pudo crear el puesto.';
                        throw new Error(message);
                    }

                    notify(data.message || 'Puesto creado correctamente.', 'success');
                    cerrarNuevoPuesto();
                    if (data.id) {
                        state.puestoId = Number(data.id);
                        state.puestoNombre = data.nombre || '';
                    }
                    await fetchTipos();
                } catch (error) {
                    notify(error.message || 'No se pudo crear el puesto.', 'error');
                } finally {
                    if (btnGuardarPuesto) {
                        btnGuardarPuesto.disabled = false;
                    }
                }
            });
        }

        window.addEventListener('gesSectorCreado', function (event) {
            insertarSectorCreado(event.detail);
        });

        window.addEventListener('gesTipoCreado', function () {
            fetchTipos();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
                return;
            }
            if (document.querySelector('.modal-overlay.show, .modal-overlay[aria-hidden="false"]')) {
                return;
            }
            if (event.target.closest('input, textarea, select, button')) {
                return;
            }

            var direccion = event.key === 'ArrowDown' ? 1 : -1;
            if (moverSeleccionTabla(direccion)) {
                event.preventDefault();
            }
        });

        bindRowSelection(tablaUbicaciones.querySelector('tbody'), function (row) {
            state.ubicacionId = Number(row.dataset.id);
            state.ubicacionNombre = row.dataset.nombre || '';
            state.sectorId = null;
            state.sectorNombre = '';
            state.puestoId = null;
            state.puestoNombre = '';
            state.usaPuestos = false;
            state.tipoDisponibleId = null;
            state.tipoAsignadoId = null;
            mostrarVistaSectores();
            setPlaceholder(tablaPuestos.querySelector('tbody'), 'Seleccione un sector.', 2);
            setPlaceholder(tablaDisponibles.querySelector('tbody'), 'Seleccione un sector.', 2);
            setPlaceholder(tablaAsignados.querySelector('tbody'), 'Seleccione un sector.', 3);
            updateInfo();
            updateButtons();
            fetchSectores();
        });

        bindRowSelection(tablaSectores.querySelector('tbody'), function (row) {
            state.sectorId = Number(row.dataset.id);
            state.sectorNombre = row.dataset.nombre || '';
            state.puestoId = null;
            state.puestoNombre = '';
            state.usaPuestos = false;
            state.tipoDisponibleId = null;
            state.tipoAsignadoId = null;
            if (tituloAsignados) {
                tituloAsignados.textContent = 'Equipos del sector: ' + state.sectorNombre;
            }
            mostrarVistaAsignados();
            updateInfo();
            updateButtons();
            fetchTipos();
        });

        bindRowSelection(tablaDisponibles.querySelector('tbody'), function (row) {
            state.tipoDisponibleId = Number(row.dataset.id);
            state.tipoAsignadoId = null;
            clearSelection(tablaAsignados.querySelector('tbody'));
            updateButtons();
        });

        bindRowSelection(tablaAsignados.querySelector('tbody'), function (row) {
            state.tipoAsignadoId = Number(row.dataset.id);
            state.tipoDisponibleId = null;
            clearSelection(tablaDisponibles.querySelector('tbody'));
            updateButtons();
        });

        tablaDisponibles.querySelector('tbody').addEventListener('dblclick', function (event) {
            var row = event.target.closest('tr[data-id]');
            if (!row) {
                return;
            }

            asignarTipo(Number(row.dataset.id));
        });

        tablaAsignados.querySelector('tbody').addEventListener('dblclick', function (event) {
            if (event.target.closest('.ges-cantidad-input')) {
                return;
            }

            var row = event.target.closest('tr[data-id]');
            if (!row) {
                return;
            }

            quitarTipo(Number(row.dataset.id));
        });

        bindRowSelection(tablaPuestos.querySelector('tbody'), function (row) {
            state.puestoId = Number(row.dataset.id);
            state.puestoNombre = row.dataset.nombre || '';
            state.tipoDisponibleId = null;
            state.tipoAsignadoId = null;
            clearSelection(tablaDisponibles.querySelector('tbody'));
            clearSelection(tablaAsignados.querySelector('tbody'));
            updateInfo();
            updateButtons();
            fetchTipos();
        });

        if (btnVolverSectores) {
            btnVolverSectores.addEventListener('click', function () {
                state.sectorId = null;
                state.sectorNombre = '';
                state.puestoId = null;
                state.puestoNombre = '';
                state.usaPuestos = false;
                state.tipoDisponibleId = null;
                state.tipoAsignadoId = null;
                clearSelection(tablaSectores.querySelector('tbody'));
                clearSelection(tablaPuestos.querySelector('tbody'));
                setPlaceholder(tablaPuestos.querySelector('tbody'), 'Seleccione un sector.', 2);
                setPlaceholder(tablaDisponibles.querySelector('tbody'), 'Seleccione un sector.', 2);
                setPlaceholder(tablaAsignados.querySelector('tbody'), 'Seleccione un sector.', 3);
                mostrarVistaSectores();
                updateInfo();
                updateButtons();
            });
        }

        initTableSorting(tablaUbicaciones);
        initTableSorting(tablaSectores);
        sortTbodyByIdAsc(tablaUbicaciones.querySelector('tbody'));
        mostrarVistaSectores();
        updateInfo();
        updateButtons();
    });
})();
