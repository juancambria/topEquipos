const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const vm = require('node:vm');

function setup({listing = true} = {}) {
    const elements = new Map();
    let onScan;
    const scanner = {
        isScanning: false,
        async start(_camera, _options, callback) { this.isScanning = true; onScan = callback; },
        async stop() { this.isScanning = false; }
    };
    const Html5Qrcode = function () { return scanner; };
    const window = {isSecureContext: true, addEventListener() {}};
    window.Html5Qrcode = Html5Qrcode;
    window.Html5QrcodeSupportedFormats = {QR_CODE: 'QR_CODE'};
    function element(id) {
        if (!elements.has(id)) elements.set(id, {
            dataset: {}, listeners: {}, hidden: false, open: false, value: '', content: 'csrf-test',
            addEventListener(type, callback) { this.listeners[type] = callback; },
            showModal() { this.open = true; },
            close() { this.open = false; this.listeners.close?.(); },
            removeAttribute(name) { delete this[name]; },
            querySelector(selector) {
                if (!listing && selector.startsWith('[data-counter=')) return null;
                return element(selector);
            }
        });
        return elements.get(id);
    }
    element('vinculacionQr').dataset = {consultar: '/consultar', confirmar: '/confirmar'};
    const calls = [];
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    const context = {
        document: {
            getElementById: id => !listing && id === 'qrTabla' ? null : element(id),
            querySelector: element,
            addEventListener() {}
        },
        window,
        navigator: {mediaDevices: {getUserMedia() {}}},
        Html5Qrcode,
        Html5QrcodeSupportedFormats: window.Html5QrcodeSupportedFormats,
        URL,
        location: {href: '/equipos/vinculacion-qr'},
        fetch: async (url, options) => {
            calls.push({url, options});
            if (url === '/consultar') {
                await pending;
                return {ok: true, json: async () => ({codigo: '000025', id: 25, vinculado: false, detalle_url: '/equipo/25'})};
            }
            return {ok: true, json: async () => url === '/confirmar'
                ? {message: 'Vinculado', contadores: {total: 1, vinculados: 1, sin_vincular: 0}}
                : {tabla: '<table></table>', contadores: {total: 1, vinculados: 1, sin_vincular: 0}}};
        }
    };
    vm.runInNewContext(readFileSync('public/js/vinculacion-qr.js', 'utf8'), context);
    const submit = () => element('qrManual').listeners.submit({preventDefault() {}});
    const scan = () => element('qrEscanear').listeners.click();
    return {element, calls, release, submit, scan, scanned: value => onScan(value)};
}
const tick = () => new Promise(resolve => setImmediate(resolve));

test('Repeated readings query once and never confirm automatically', async () => {
    const app = setup();
    app.element('qrCodigo').value = '000025';
    app.submit(); app.submit();
    await tick();
    assert.deepEqual(app.calls.map(call => call.url), ['/consultar']);
    app.release(); await tick();
    assert.equal(app.element('qrConfirmar').hidden, false);
    assert.equal(app.element('qrFicha').src, '/equipo/25');
    assert.equal(app.calls.length, 1);
});

test('Confirmation requires a click and repeated clicks write once', async () => {
    const app = setup();
    app.element('qrCodigo').value = '000025';
    app.submit(); app.release(); await tick();
    const click = app.element('qrConfirmar').listeners.click;
    const first = click(); const second = click();
    await Promise.all([first, second]);
    assert.equal(app.calls.filter(call => call.url === '/confirmar').length, 1);
    assert.equal(app.element('qrConfirmar').hidden, true);
    assert.equal(app.element('qrAviso').textContent, 'Vinculado');
    assert.equal(app.element('[data-counter="vinculados"]').textContent, 1);
});

test('Mobile confirmation works without listing elements or a table refresh', async () => {
    const app = setup({listing: false});
    app.element('qrCodigo').value = '000025';
    app.submit(); app.release(); await tick();
    await app.element('qrConfirmar').listeners.click();
    assert.deepEqual(app.calls.map(call => call.url), ['/consultar', '/confirmar']);
    assert.equal(app.element('qrAviso').textContent, 'Vinculado');
});

test('Invalid manual code shows an error without contacting the server', async () => {
    const app = setup();
    app.element('qrCodigo').value = '000000';
    app.submit(); await tick();
    assert.equal(app.calls.length, 0);
    assert.match(app.element('qrResultado').textContent, /exactamente seis dígitos/);
});

test('Scanning the external consultation URL extracts the six-digit code without navigating', async () => {
    const app = setup();
    await app.scan();
    app.scanned('http://super-imperio.com.ar:90/consultaequipo.php?equipo=000025');
    await tick();
    assert.equal(app.calls.length, 1);
    assert.equal(app.calls[0].url, '/consultar');
    assert.equal(JSON.parse(app.calls[0].options.body).codigo, '000025');
    assert.equal(app.element('qrLeido').textContent, '000025');
    app.release();
    await tick();
    assert.equal(app.element('qrFicha').src, '/equipo/25');
    assert.equal(app.element('qrDetalle').open, true);
});

test('Scanning a URL from another host does not query an equipment', async () => {
    const app = setup();
    await app.scan();
    app.scanned('http://example.com/consultaequipo.php?equipo=000025');
    await tick();
    assert.equal(app.calls.length, 0);
    assert.match(app.element('qrResultado').textContent, /no es válido/);
});
