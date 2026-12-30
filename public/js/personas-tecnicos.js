(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('modalTecnico');
        var form = document.getElementById('formTecnico');
        var tbody = document.querySelector('#tablaTecnicos tbody');
        if (!modal || !form) return;

        var selectedId = null;

        if (typeof CrudCommon !== 'undefined') {
            CrudCommon.initSearchInput({ selector: '#searchInput' });
            CrudCommon.initSortableHeaders('#tablaTecnicos .sortable');
        }

        document.getElementById('btnAnadir')?.addEventListener('click', function () {
            document.getElementById('modalTecnicoTitulo').textContent = 'Nuevo técnico';
            form.reset();
            form.dataset.mode = 'crear';
            abrirModal();
        });

        document.getElementById('btnEditar')?.addEventListener('click', function () {
            if (!selectedId) return;
            var tr = tbody.querySelector('tr[data-id="' + selectedId + '"]');
            if (!tr) return;
            document.getElementById('modalTecnicoTitulo').textContent = 'Editar técnico';
            document.getElementById('tecnicoNombre').value = tr.dataset.nombre || '';
            form.dataset.mode = 'editar';
            form.dataset.id = selectedId;
            abrirModal();
        });

        document.getElementById('btnEliminar')?.addEventListener('click', function () {
            if (!selectedId || !confirm('¿Eliminar el técnico seleccionado?')) return;
            fetch('/personas-tecnicos/' + selectedId + '/baja', {
                method: 'POST',
                headers: jsonHeaders(),
            })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (!json.success) throw new Error(json.message);
                    mostrarToast(json.message, 'success');
                    quitarFilaSeleccionada();
                })
                .catch(function (err) { mostrarToast(err.message, 'error'); });
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var mode = form.dataset.mode;
            var url = mode === 'editar'
                ? '/personas-tecnicos/' + form.dataset.id + '/actualizar'
                : '/personas-tecnicos/crear';

            fetch(url, {
                method: 'POST',
                headers: jsonHeaders({ 'Content-Type': 'application/json' }),
                body: JSON.stringify({ nombre: document.getElementById('tecnicoNombre').value.trim() }),
            })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); })
                .then(function (res) {
                    if (!res.ok || !res.json.success) throw new Error(res.json.message || 'Error');
                    mostrarToast(res.json.message, 'success');
                    var tecnico = res.json.data;
                    actualizarFila(tecnico);
                    cerrarModalTecnico();
                })
                .catch(function (err) { mostrarToast(err.message, 'error'); });
        });

        if (tbody) {
            tbody.addEventListener('click', function (e) {
                var tr = e.target.closest('tr[data-id]');
                if (!tr) return;
                tbody.querySelectorAll('tr').forEach(function (r) { r.classList.remove('selected'); });
                tr.classList.add('selected');
                selectedId = tr.dataset.id;
                document.getElementById('selectedInfo').textContent = tr.dataset.nombre + ' seleccionado';
                document.getElementById('btnEditar').disabled = false;
                document.getElementById('btnEliminar').disabled = false;
            });
        }

        function actualizarFila(tecnico) {
            if (!tbody || !tecnico) return;
            var existente = tbody.querySelector('tr[data-id="' + tecnico.id + '"]');
            var busqueda = (new URLSearchParams(window.location.search).get('search') || '').trim().toLocaleLowerCase();
            var visible = !busqueda || String(tecnico.nombre || '').toLocaleLowerCase().includes(busqueda);
            if (!visible) {
                if (existente) existente.remove();
                if (String(selectedId) === String(tecnico.id)) limpiarSeleccion();
                renderVacioSiCorresponde();
                return;
            }

            var fila = existente || document.createElement('tr');
            fila.dataset.id = tecnico.id;
            fila.dataset.nombre = tecnico.nombre || '';
            fila.replaceChildren();
            [tecnico.id, tecnico.nombre || ''].forEach(function (valor) {
                var celda = document.createElement('td');
                celda.textContent = String(valor);
                fila.appendChild(celda);
            });
            if (!existente) tbody.appendChild(fila);
            ordenarFilas();
            renderVacioSiCorresponde();
            seleccionarFila(fila);
        }

        function ordenarFilas() {
            var params = new URLSearchParams(window.location.search);
            var columna = params.get('column') || 'nombre';
            var descendente = params.get('order') === 'desc';
            Array.prototype.slice.call(tbody.querySelectorAll('tr[data-id]'))
                .sort(function (a, b) {
                    var av = columna === 'id' ? Number(a.dataset.id) : a.dataset.nombre.toLocaleLowerCase();
                    var bv = columna === 'id' ? Number(b.dataset.id) : b.dataset.nombre.toLocaleLowerCase();
                    var cmp = av < bv ? -1 : (av > bv ? 1 : 0);
                    return descendente ? -cmp : cmp;
                })
                .forEach(function (fila) { tbody.appendChild(fila); });
        }

        function seleccionarFila(fila) {
            tbody.querySelectorAll('tr').forEach(function (r) { r.classList.remove('selected'); });
            fila.classList.add('selected');
            selectedId = fila.dataset.id;
            document.getElementById('selectedInfo').textContent = fila.dataset.nombre + ' seleccionado';
            document.getElementById('btnEditar').disabled = false;
            document.getElementById('btnEliminar').disabled = false;
        }

        function limpiarSeleccion() {
            selectedId = null;
            tbody?.querySelectorAll('tr').forEach(function (r) { r.classList.remove('selected'); });
            document.getElementById('selectedInfo').textContent = 'Ningún técnico seleccionado';
            document.getElementById('btnEditar').disabled = true;
            document.getElementById('btnEliminar').disabled = true;
        }

        function quitarFilaSeleccionada() {
            if (!tbody) return;
            var fila = tbody.querySelector('tr[data-id="' + selectedId + '"]');
            if (fila) fila.remove();
            limpiarSeleccion();
            renderVacioSiCorresponde();
        }

        function renderVacioSiCorresponde() {
            var vacio = tbody && tbody.querySelector('.td-vacio');
            if (!tbody) return;
            if (tbody.querySelector('tr[data-id]')) {
                if (vacio) vacio.closest('tr').remove();
            } else if (!vacio) {
                var fila = document.createElement('tr');
                var celda = document.createElement('td');
                celda.colSpan = 2;
                celda.className = 'td-vacio';
                celda.textContent = 'No hay técnicos registrados.';
                fila.appendChild(celda);
                tbody.appendChild(fila);
            }
        }

        window.cerrarModalTecnico = function () {
            modal.setAttribute('aria-hidden', 'true');
        };

        function abrirModal() {
            modal.setAttribute('aria-hidden', 'false');
        }

        function getCsrf() {
            var m = document.querySelector('meta[name="csrf-token"]');
            return m ? m.content : '';
        }

        function jsonHeaders(extra) {
            return Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': getCsrf() }, extra || {});
        }
    });
})();
