(function () {
    'use strict';

    var DOLAR_API_URL = '/api/dolar/oficial';
    var REFRESH_MS = 60000;
    var state = {
        compra: null,
        venta: null,
        fechaActualizacion: '',
        fetchedAtMs: 0,
        pending: null,
    };
    var pairRegistry = {};

    function isFiniteNumber(value) {
        return Number.isFinite(value);
    }

    function normalizeMoneyString(raw, decimals) {
        var value = String(raw == null ? '' : raw).replace(/\s/g, '').replace(/,/g, '').replace(/[^\d.]/g, '');
        var decimalIndex = value.indexOf('.');
        var integer = decimalIndex >= 0 ? value.slice(0, decimalIndex) : value;
        var fraction = decimalIndex >= 0 ? value.slice(decimalIndex + 1).replace(/\./g, '') : '';
        var hasDecimal = decimalIndex >= 0;

        integer = integer.replace(/^0+(?=\d)/, '');
        if (!integer && (hasDecimal || fraction)) {
            integer = '0';
        }
        if (Number.isFinite(decimals) && decimals >= 0) {
            fraction = fraction.slice(0, decimals);
        }

        return integer + (hasDecimal ? '.' + fraction : '');
    }

    function formatMoneyInput(input) {
        if (!input || !input.matches('[data-money-input]')) {
            return;
        }

        var value = String(input.value || '');
        var caret = typeof input.selectionStart === 'number' ? input.selectionStart : value.length;
        var charsBeforeCaret = value.slice(0, caret).replace(/,/g, '').replace(/[^\d.]/g, '').length;
        var decimals = Number(input.dataset.moneyDecimals);
        var normalized = normalizeMoneyString(value, Number.isFinite(decimals) ? decimals : undefined);
        var parts = normalized.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        var formatted = parts.join('.');

        if (formatted === value) {
            return;
        }

        input.value = formatted;
        if (document.activeElement === input && typeof input.setSelectionRange === 'function') {
            var nextCaret = 0;
            var seen = 0;
            while (nextCaret < formatted.length && seen < charsBeforeCaret) {
                if (formatted[nextCaret] !== ',') {
                    seen++;
                }
                nextCaret++;
            }
            input.setSelectionRange(nextCaret, nextCaret);
        }
    }

    function parseMoneyInput(raw) {
        var normalized = normalizeMoneyString(raw);
        if (!normalized || normalized === '.') {
            return null;
        }
        var parsed = Number(normalized);
        return isFiniteNumber(parsed) ? parsed : null;
    }

    window.parseMoneyInput = parseMoneyInput;
    window.formatMoneyInput = formatMoneyInput;
    window.normalizeMoneyInputValue = normalizeMoneyString;

    document.addEventListener('input', function (event) {
        formatMoneyInput(event.target);
    }, true);
    document.addEventListener('change', function (event) {
        formatMoneyInput(event.target);
    }, true);
    document.addEventListener('formdata', function (event) {
        var form = event.target;
        if (!form || typeof form.querySelectorAll !== 'function') {
            return;
        }
        form.querySelectorAll('[data-money-input][name]').forEach(function (input) {
            var value = normalizeMoneyString(input.value, Number(input.dataset.moneyDecimals));
            event.formData.set(input.name, value);
        });
    });

    function parseLocaleNumber(raw) {
        return parseMoneyInput(raw);
    }

    function formatMoney(value) {
        if (!isFiniteNumber(value)) {
            return '—';
        }
        return value.toLocaleString('es-AR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function formatUpdatedDate(isoDate) {
        var raw = String(isoDate || '').trim();
        if (!raw) {
            return '—';
        }
        var date = new Date(raw);
        if (!isFiniteNumber(date.getTime())) {
            return raw;
        }
        return date.toLocaleString('es-AR', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    }

    function fetchDolar(force) {
        if (force === void 0) {
            force = false;
        }

        if (!force && state.pending) {
            return state.pending;
        }

        var freshEnough = (Date.now() - state.fetchedAtMs) < REFRESH_MS;
        if (!force && freshEnough && isFiniteNumber(state.venta)) {
            return Promise.resolve(state);
        }

        state.pending = fetch(DOLAR_API_URL, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('No se pudo obtener la cotización');
                }
                return response.json();
            })
            .then(function (json) {
                if (!json || !json.success || !json.data) {
                    throw new Error('Respuesta de cotización inválida');
                }

                state.compra = Number(json.data.compra);
                state.venta = Number(json.data.venta);
                state.fechaActualizacion = String(json.data.fechaActualizacion || '');
                state.fetchedAtMs = Date.now();

                if (!isFiniteNumber(state.compra) || !isFiniteNumber(state.venta) || state.venta <= 0) {
                    throw new Error('Cotización incompleta');
                }

                return state;
            })
            .catch(function () {
                return state;
            })
            .finally(function () {
                state.pending = null;
            });

        return state.pending;
    }

    function updateTickerUI() {
        var compraEl = document.getElementById('dolarTickerCompra');
        var ventaEl = document.getElementById('dolarTickerVenta');
        var updatedEl = document.getElementById('dolarTickerUpdated');
        var wrapper = document.getElementById('dolarTicker');

        if (!compraEl || !ventaEl || !wrapper) {
            return;
        }

        compraEl.textContent = formatMoney(state.compra);
        ventaEl.textContent = formatMoney(state.venta);
        if (updatedEl) {
            updatedEl.textContent = 'Actualizado: ' + formatUpdatedDate(state.fechaActualizacion);
        }

        if (state.fechaActualizacion) {
            wrapper.title = 'Cotización dólar oficial. Actualizado: ' + state.fechaActualizacion;
        }
    }

    function setCotizacionLegend(legendId) {
        var legend = document.getElementById(legendId);
        if (!legend) {
            return;
        }
        var ventaTxt = isFiniteNumber(state.venta) ? ('$ ' + formatMoney(state.venta)) : '—';
        legend.textContent = 'Cotización dólar oficial (venta): ' + ventaTxt;
    }

    function convertArsToUsd(arsValue) {
        if (!isFiniteNumber(arsValue) || !isFiniteNumber(state.venta) || state.venta <= 0) {
            return null;
        }
        return arsValue / state.venta;
    }

    function convertUsdToArs(usdValue) {
        if (!isFiniteNumber(usdValue) || !isFiniteNumber(state.venta) || state.venta <= 0) {
            return null;
        }
        return usdValue * state.venta;
    }

    function bindPricePair(config) {
        var arsInput = document.getElementById(config.arsId);
        var usdInput = document.getElementById(config.usdId);
        if (!arsInput || !usdInput) {
            return;
        }

        var syncLock = false;
        var lastEdited = 'ars';

        function setArsFromUsd() {
            if (syncLock) {
                return;
            }
            var usd = parseLocaleNumber(usdInput.value);
            if (usd == null) {
                syncLock = true;
                arsInput.value = '';
                syncLock = false;
                return;
            }
            var ars = convertUsdToArs(usd);
            if (ars == null) {
                return;
            }
            syncLock = true;
            arsInput.value = ars.toFixed(2);
            formatMoneyInput(arsInput);
            syncLock = false;
        }

        function setUsdFromArs() {
            if (syncLock) {
                return;
            }
            var ars = parseLocaleNumber(arsInput.value);
            if (ars == null) {
                syncLock = true;
                usdInput.value = '';
                syncLock = false;
                return;
            }
            var usd = convertArsToUsd(ars);
            if (usd == null) {
                return;
            }
            syncLock = true;
            usdInput.value = usd.toFixed(2);
            formatMoneyInput(usdInput);
            syncLock = false;
        }

        arsInput.addEventListener('input', function () {
            lastEdited = 'ars';
            setUsdFromArs();
        });
        arsInput.addEventListener('change', function () {
            lastEdited = 'ars';
            setUsdFromArs();
        });
        usdInput.addEventListener('input', function () {
            lastEdited = 'usd';
            setArsFromUsd();
        });
        usdInput.addEventListener('change', function () {
            lastEdited = 'usd';
            setArsFromUsd();
        });

        pairRegistry[config.arsId + '::' + config.usdId] = {
            legendId: config.legendId,
            setUsdFromArs: setUsdFromArs,
            setArsFromUsd: setArsFromUsd,
        };

        function syncPairAfterRateUpdate() {
            setCotizacionLegend(config.legendId);
            if (lastEdited === 'usd') {
                setArsFromUsd();
                return;
            }
            setUsdFromArs();
        }

        config.syncPairAfterRateUpdate = syncPairAfterRateUpdate;
    }

    var pairs = [
        { arsId: 'equipoPrecio', usdId: 'equipoPrecioUsd', legendId: 'equipoPrecioCotizacion' },
        { arsId: 'equipoFacturaPrecio', usdId: 'equipoFacturaPrecioUsd', legendId: 'equipoFacturaPrecioCotizacion' },
    ];

    function updateAllAfterRate() {
        updateTickerUI();
        pairs.forEach(function (pair) {
            if (typeof pair.syncPairAfterRateUpdate === 'function') {
                pair.syncPairAfterRateUpdate();
            } else {
                setCotizacionLegend(pair.legendId);
            }
        });
        if (typeof window.recalcularTotales === 'function') {
            window.recalcularTotales();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        window.getCotizacionDolarVentaActual = function () {
            if (!isFiniteNumber(state.venta) || state.venta <= 0) {
                return null;
            }
            return state.venta;
        };

        window.syncPrecioDolarDesdePesos = function (arsId, usdId, legendId) {
            var pair = pairRegistry[String(arsId || '') + '::' + String(usdId || '')];
            if (!pair) {
                return;
            }
            setCotizacionLegend(legendId || pair.legendId);
            pair.setUsdFromArs();
        };

        window.syncPrecioPesosDesdeDolar = function (arsId, usdId, legendId) {
            var pair = pairRegistry[String(arsId || '') + '::' + String(usdId || '')];
            if (!pair) {
                return;
            }
            setCotizacionLegend(legendId || pair.legendId);
            pair.setArsFromUsd();
        };

        pairs.forEach(function (pair) {
            bindPricePair(pair);
            formatMoneyInput(document.getElementById(pair.arsId));
            formatMoneyInput(document.getElementById(pair.usdId));
        });

        fetchDolar(false).then(function () {
            updateAllAfterRate();
        });

        setInterval(function () {
            fetchDolar(true).then(function () {
                updateAllAfterRate();
            });
        }, REFRESH_MS);
    });
})();
