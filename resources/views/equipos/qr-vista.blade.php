<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipo {{ $equipo->id }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 16px;
            background: #f5f5f5;
            color: #222;
        }
        .qr-card {
            max-width: 640px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 10px;
            padding: 16px;
        }
        .qr-title {
            margin: 0 0 4px;
            font-size: 24px;
        }
        .qr-subtitle {
            margin: 0 0 16px;
            color: #666;
        }
        .qr-buttons {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .qr-button {
            border: 1px solid #bbb;
            background: #fff;
            border-radius: 6px;
            padding: 8px 12px;
            cursor: pointer;
            font-weight: 600;
        }
        .qr-button.active {
            background: #2f2f2f;
            color: #fff;
            border-color: #2f2f2f;
        }
        .qr-pane {
            display: none;
            border-top: 1px solid #eee;
            padding-top: 12px;
        }
        .qr-pane.active {
            display: block;
        }
        .qr-dl {
            display: grid;
            grid-template-columns: 140px 1fr;
            gap: 8px;
            margin: 0;
        }
        .qr-dl dt {
            font-weight: 700;
            color: #444;
        }
        .qr-dl dd {
            margin: 0;
        }
        .qr-image {
            max-width: 100%;
            border-radius: 8px;
            border: 1px solid #ddd;
            display: block;
        }
        .qr-future {
            margin-top: 16px;
            color: #666;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <article class="qr-card">
        <h1 class="qr-title">Equipo #{{ $equipo->id }}</h1>
        <p class="qr-subtitle">{{ $equipo->serie ?: ('Equipo #' . $equipo->id) }}</p>

        <div class="qr-buttons">
            <button type="button" class="qr-button active" data-pane="detalle">Detalle del equipo</button>
            <button type="button" class="qr-button" data-pane="imagen">IMAGEN</button>
        </div>

        <section class="qr-pane active" data-pane-id="detalle">
            <dl class="qr-dl">
                <dt>ID</dt>
                <dd>{{ $equipo->id }}</dd>
                <dt>Nombre</dt>
                <dd>{{ $equipo->serie ?: ('Equipo #' . $equipo->id) }}</dd>
                <dt>Tipo</dt>
                <dd>{{ $equipo->tipo->nombreTipo ?? '—' }}</dd>
                <dt>Estado</dt>
                <dd>{{ $equipo->estado }}</dd>
            </dl>
        </section>

        <section class="qr-pane" data-pane-id="imagen">
            @if($equipo->imagen_url)
                <img class="qr-image" src="{{ $equipo->imagen_url }}" alt="Imagen del equipo {{ $equipo->id }}">
            @else
                <p>El equipo no tiene imagen cargada.</p>
            @endif
        </section>

        <p class="qr-future">Próximamente: Últimos movimientos y Servicio Técnico.</p>
    </article>

    <script>
        document.querySelectorAll('.qr-button').forEach(function(button) {
            button.addEventListener('click', function() {
                var pane = button.dataset.pane;
                document.querySelectorAll('.qr-button').forEach(function(b) {
                    b.classList.toggle('active', b === button);
                });
                document.querySelectorAll('.qr-pane').forEach(function(p) {
                    p.classList.toggle('active', p.dataset.paneId === pane);
                });
            });
        });
    </script>
</body>
</html>
