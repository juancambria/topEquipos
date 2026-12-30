(() => {
    const root = document.getElementById('vinculacionQr');
    if (!root) return;
    const el = id => document.getElementById(id);
    const camera = el('qrCamara'), detail = el('qrDetalle');
    let scanner, starting, stopping, busy = false, code = null;
    const invalid = 'El código QR escaneado no es válido. Debe contener exactamente seis dígitos numéricos.';
    function codigoDesdeLectura(value) {
        if (typeof value !== 'string') return null;
        if (/^[0-9]{6}$/.test(value)) return value !== '000000' ? value : null;
        try {
            const url = new URL(value);
            if (url.protocol !== 'http:' || url.hostname !== 'super-imperio.com.ar' || url.port !== '90' || url.pathname !== '/consultaequipo.php') return null;
            const codigos = url.searchParams.getAll('equipo');
            return codigos.length === 1 && /^[0-9]{6}$/.test(codigos[0]) && codigos[0] !== '000000' ? codigos[0] : null;
        } catch {
            return null;
        }
    }
    async function post(url, codigo) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
            body: JSON.stringify({codigo})
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.errors?.codigo?.[0] || data.message || 'No se pudo completar la consulta. Revisá la sesión e intentá nuevamente.');
        return data;
    }
    async function stop() {
        if (stopping) return stopping;
        stopping = (async () => {
            if (starting) await starting.catch(() => {});
            if (scanner?.isScanning) await scanner.stop();
        })();
        try { await stopping; } finally { stopping = null; }
    }
    function counters(values) {
        Object.entries(values).forEach(([key, value]) => {
            const counter = root.querySelector(`[data-counter="${key}"]`);
            if (counter) counter.textContent = value;
        });
    }
    async function refresh() {
        const table = el('qrTabla');
        if (!table) return;
        const response = await fetch(location.href, {headers: {Accept: 'application/json'}, credentials: 'same-origin'});
        if (!response.ok) throw new Error('La vinculación se guardó, pero no se pudo actualizar la tabla. Volvé a aplicar los filtros.');
        const data = await response.json();
        table.innerHTML = data.tabla;
        counters(data.contadores);
    }
    async function lookup(value) {
        if (busy) return;
        const codigo = codigoDesdeLectura(value);
        busy = true;
        code = null;
        el('qrConfirmar').hidden = true;
        el('qrFicha').hidden = true;
        el('qrFicha').removeAttribute('src');
        el('qrEstado').textContent = '';
        el('qrLeido').textContent = codigo ?? value;
        el('qrResultado').textContent = 'Consultando equipo…';
        try {
            await stop();
            if (camera.open) camera.close();
            if (!detail.open) detail.showModal();
            if (!codigo) throw new Error(invalid);
            const data = await post(root.dataset.consultar, codigo);
            if (!detail.open) return;
            code = data.codigo;
            el('qrResultado').textContent = `Equipo #${data.id}`;
            el('qrFicha').src = data.detalle_url;
            el('qrFicha').hidden = false;
            el('qrEstado').textContent = data.vinculado ? 'Este equipo ya tiene su código QR vinculado.' : 'Sin vincular. Revisá los datos antes de confirmar.';
            el('qrConfirmar').hidden = data.vinculado;
        } catch (error) {
            el('qrResultado').textContent = error.message;
        } finally { busy = false; }
    }
    async function scan() {
        if (busy || starting || stopping) return;
        if (detail.open) detail.close();
        camera.showModal();
        el('qrCamaraMensaje').textContent = '';
        try {
            if (!window.isSecureContext) throw new Error('La cámara requiere HTTPS o localhost. Podés introducir el código manualmente.');
            if (!window.Html5Qrcode || !navigator.mediaDevices?.getUserMedia) throw new Error('La cámara no está disponible en este navegador. Usá el código manual.');
            scanner ??= new Html5Qrcode('qrReader', {formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE], verbose: false});
            starting = scanner.start({facingMode: 'environment'}, {fps: 10, qrbox: (w, h) => { const size = Math.floor(Math.min(w, h) * 0.7); return {width: size, height: size}; }}, value => {
                if (camera.open && !busy) void lookup(value);
            }, () => {});
            await starting;
        } catch (error) {
            const name = error?.name || String(error);
            el('qrCamaraMensaje').textContent = /NotAllowed|Permission|denied/i.test(name)
                ? 'No se concedió permiso para usar la cámara. Habilitalo en el navegador o introducí el código manualmente.'
                : /NotFound|DevicesNotFound/i.test(name) ? 'No hay una cámara disponible. Introducí el código manualmente.'
                : error.message || 'No se pudo iniciar la cámara. Comprobá que no esté en uso o introducí el código manualmente.';
        } finally { starting = null; }
        if (!camera.open) await stop();
    }
    el('qrEscanear').addEventListener('click', scan);
    el('qrOtro').addEventListener('click', scan);
    el('qrCancelar').addEventListener('click', () => camera.close());
    camera.addEventListener('close', () => { void stop().catch(() => { el('qrAviso').textContent = 'No se pudo detener la cámara. Cerrá esta pestaña.'; }); });
    el('qrCerrar').addEventListener('click', () => detail.close());
    detail.addEventListener('close', () => { code = null; el('qrFicha').removeAttribute('src'); });
    el('qrManual').addEventListener('submit', event => { event.preventDefault(); void lookup(el('qrCodigo').value); });
    el('qrTabla')?.addEventListener('click', event => {
        const button = event.target.closest('[data-qr]');
        if (button) void lookup(button.dataset.qr);
    });
    el('qrConfirmar').addEventListener('click', async () => {
        if (busy || !code) return;
        busy = true;
        el('qrConfirmar').disabled = true;
        try {
            const data = await post(root.dataset.confirmar, code);
            el('qrEstado').textContent = data.message;
            el('qrAviso').textContent = data.message;
            el('qrConfirmar').hidden = true;
            counters(data.contadores);
            if (el('qrTabla')) await refresh();
        } catch (error) { el('qrAviso').textContent = error.message; el('qrEstado').textContent = error.message; }
        finally { busy = false; el('qrConfirmar').disabled = false; }
    });
    document.addEventListener('visibilitychange', () => { if (document.hidden && camera.open) camera.close(); });
    window.addEventListener('pagehide', () => { void stop(); });
})();
