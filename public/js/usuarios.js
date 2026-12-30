(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var tabla = document.getElementById('tablaUsuarios');
        var modal = document.getElementById('modalUsuario');
        var form = document.getElementById('formUsuario');
        if (!tabla || !modal || !form) return;

        var tbody = tabla.querySelector('tbody');
        var titulo = document.getElementById('modalUsuarioTitulo');
        var method = document.getElementById('usuarioMethod');
        var btnAgregar = document.getElementById('btnAgregarUsuario');
        var btnEditar = document.getElementById('btnEditarUsuario');
        var btnEliminar = document.getElementById('btnEliminarUsuario');
        var btnGuardar = document.getElementById('guardarUsuario');
        var selectedInfo = document.getElementById('selectedUsuarioInfo');
        var search = document.getElementById('searchUsuarios');
        var selectedRow = null;
        var editando = false;

        function toast(message, type) {
            if (typeof window.mostrarToast === 'function') window.mostrarToast(message, type || 'success');
        }

        function showModal(show) {
            modal.setAttribute('aria-hidden', show ? 'false' : 'true');
            if (show) {
                var first = form.querySelector('[name="name"]');
                if (first) first.focus();
            }
        }

        function setSelectedRow(row) {
            if (selectedRow) selectedRow.classList.remove('seleccionado');
            selectedRow = row || null;
            if (selectedRow) selectedRow.classList.add('seleccionado');
            selectedInfo.textContent = selectedRow
                ? 'Usuario "' + selectedRow.dataset.name + '" seleccionado'
                : 'Ningún usuario seleccionado';
            btnEditar.disabled = !selectedRow;
            btnEliminar.disabled = !selectedRow;
        }

        function updateTypeFields() {
            var sucursal = form.querySelector('[name="tipo_usuario"]').value === 'sucursal';
            var personaField = form.querySelector('[data-solo-persona]');
            var sucursalField = form.querySelector('[data-solo-sucursal]');
            var nivelSucursal = form.querySelector('[data-nivel-sucursal]');
            var password = form.querySelector('[name="password"]');
            var confirmation = form.querySelector('[name="password_confirmation"]');

            personaField.hidden = sucursal;
            sucursalField.hidden = !sucursal;
            personaField.querySelector('select').disabled = sucursal;
            sucursalField.querySelector('select').disabled = !sucursal;
            nivelSucursal.disabled = !sucursal;
            password.required = !editando;
            confirmation.required = !editando;
        }

        function openCreate() {
            editando = false;
            form.reset();
            form.action = form.dataset.storeUrl;
            method.disabled = true;
            titulo.textContent = 'Agregar usuario';
            btnGuardar.textContent = 'Agregar';
            form.querySelector('[name="password"]').placeholder = 'Mínimo 12 caracteres';
            form.querySelector('[data-password-ayuda]').textContent = '(mínimo 12 caracteres)';
            updateTypeFields();
            showModal(true);
        }

        function openEdit(row) {
            if (!row) return;
            editando = true;
            form.reset();
            form.action = form.dataset.usersUrl + '/' + encodeURIComponent(row.dataset.userId);
            method.disabled = false;
            titulo.textContent = 'Editar usuario';
            btnGuardar.textContent = 'Guardar cambios';
            form.querySelector('[name="name"]').value = row.dataset.name || '';
            form.querySelector('[name="email"]').value = row.dataset.email || '';
            form.querySelector('[name="tipo_usuario"]').value = row.dataset.tipo || 'persona';
            form.querySelector('[data-nivel-persona]').value = row.dataset.nivel || '1';
            form.querySelector('[name="sucursal_codigo"]').value = row.dataset.sucursal || '';
            form.querySelector('[name="password"]').placeholder = 'Dejar vacía para conservarla';
            form.querySelector('[data-password-ayuda]').textContent = '(opcional)';
            updateTypeFields();
            showModal(true);
        }

        function displayType(user) {
            if ((user.tipo_usuario || 'persona') === 'sucursal') {
                return 'Sucursal · ' + (user.sucursal_codigo || '') + ' - ' + (user.sucursal_nombre || user.sucursal_codigo || '');
            }
            return 'Persona · Nivel ' + (user.nivel || 1);
        }

        function makeRow(user) {
            var row = document.createElement('tr');
            row.dataset.userId = user.id;
            row.dataset.name = user.name || '';
            row.dataset.email = user.email || '';
            row.dataset.tipo = user.tipo_usuario || 'persona';
            row.dataset.nivel = user.nivel || 1;
            row.dataset.sucursal = user.sucursal_codigo || '';
            row.dataset.sucursalNombre = user.sucursal_nombre || '';
            [user.id, user.name, user.email, displayType(user)].forEach(function (value) {
                var cell = document.createElement('td');
                cell.textContent = value == null ? '' : String(value);
                row.appendChild(cell);
            });
            return row;
        }

        function findRow(id) {
            return Array.from(tbody.querySelectorAll('tr[data-user-id]')).find(function (row) {
                return String(row.dataset.userId) === String(id);
            });
        }

        function refreshEmptyRow() {
            var rows = tbody.querySelectorAll('tr[data-user-id]');
            var empty = tbody.querySelector('.td-vacio');
            if (rows.length === 0 && !empty) {
                var row = document.createElement('tr');
                var cell = document.createElement('td');
                cell.colSpan = 4;
                cell.className = 'td-vacio';
                cell.textContent = 'Todavía no hay usuarios registrados. Usá “Agregar” para crear el primero.';
                row.appendChild(cell);
                tbody.appendChild(row);
            } else if (rows.length > 0 && empty) {
                empty.closest('tr').remove();
            }
        }

        function upsertUser(user) {
            var existing = findRow(user.id);
            var replacement = makeRow(user);
            if (existing) {
                existing.replaceWith(replacement);
                if (selectedRow === existing) setSelectedRow(replacement);
            } else {
                var empty = tbody.querySelector('.td-vacio');
                if (empty) empty.closest('tr').remove();
                tbody.appendChild(replacement);
            }
            applySearch();
            return replacement;
        }

        function errorMessage(data, fallback) {
            var errors = data && data.errors ? data.errors : {};
            var firstField = Object.keys(errors)[0];
            return (firstField && Array.isArray(errors[firstField]) ? errors[firstField][0] : null)
                || (data && data.message)
                || fallback;
        }

        function applySearch() {
            var term = search.value.trim().toLocaleLowerCase();
            Array.from(tbody.querySelectorAll('tr[data-user-id]')).forEach(function (row) {
                var visible = row.textContent.toLocaleLowerCase().includes(term);
                row.hidden = !visible;
                if (!visible && selectedRow === row) setSelectedRow(null);
            });
        }

        btnAgregar.addEventListener('click', openCreate);
        btnEditar.addEventListener('click', function () { if (selectedRow) openEdit(selectedRow); });
        document.getElementById('cerrarModalUsuario').addEventListener('click', function () { showModal(false); });
        document.getElementById('cancelarModalUsuario').addEventListener('click', function () { showModal(false); });
        form.querySelector('[name="tipo_usuario"]').addEventListener('change', updateTypeFields);
        search.addEventListener('input', applySearch);

        tbody.addEventListener('click', function (event) {
            var row = event.target.closest('tr[data-user-id]');
            if (row) setSelectedRow(row);
        });
        tbody.addEventListener('dblclick', function (event) {
            var row = event.target.closest('tr[data-user-id]');
            if (row) {
                setSelectedRow(row);
                openEdit(row);
            }
        });
        modal.addEventListener('click', function (event) {
            if (event.target === modal) showModal(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.getAttribute('aria-hidden') === 'false') showModal(false);
        });

        btnEliminar.addEventListener('click', async function () {
            if (!selectedRow) return;
            var row = selectedRow;
            if (!window.confirm('¿Eliminar el usuario "' + row.dataset.name + '"? Esta acción no se puede deshacer.')) return;
            btnEliminar.disabled = true;
            try {
                var response = await fetch(form.dataset.usersUrl + '/' + encodeURIComponent(row.dataset.userId), {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                    }
                });
                var data = await response.json();
                if (!response.ok || !data.success) throw new Error(errorMessage(data, 'No se pudo eliminar el usuario.'));
                row.remove();
                setSelectedRow(null);
                refreshEmptyRow();
                toast(data.message || 'Usuario eliminado correctamente.', 'success');
            } catch (error) {
                toast(error.message || 'Error al eliminar el usuario.', 'error');
            } finally {
                btnEliminar.disabled = !selectedRow;
            }
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            btnGuardar.disabled = true;
            try {
                var response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var data = await response.json();
                if (!response.ok || !data.success) throw new Error(errorMessage(data, 'No se pudo guardar el usuario.'));
                var row = upsertUser(data.usuario);
                setSelectedRow(row);
                showModal(false);
                toast(data.message || 'Usuario guardado correctamente.', 'success');
            } catch (error) {
                toast(error.message || 'Error al guardar el usuario.', 'error');
            } finally {
                btnGuardar.disabled = false;
            }
        });

        form.dataset.storeUrl = form.action;
        form.dataset.usersUrl = form.action.replace(/\/$/, '');
        updateTypeFields();
    });
})();
