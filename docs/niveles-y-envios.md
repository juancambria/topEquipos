# Niveles de usuario y envíos

## Niveles

- **Nivel 1 — Envíos:** consulta el listado de equipos y puede registrar movimientos e imprimir/reimprimir remitos. No tiene acceso a otras secciones.
- **Sucursal:** cuenta exclusiva de nivel 1 con consulta limitada a los equipos activos de su sucursal. Puede crear pedidos de artículos por tipo y texto libre (sin consultar el inventario general), consultar el estado de sus pedidos, confirmar remitos destinados a su sucursal y reimprimir remitos propios anteriores. No crea remitos de salida hacia el Centro.
- **Nivel 2 — Consulta:** acceso de solo lectura a General, Lugares, Operaciones, Proveedores y Contactos. No puede abrir Facturas ni ejecutar operaciones de escritura, salvo confirmar la recepción de remitos.
- **Nivel 3 — Administrador:** acceso completo, incluida la administración de usuarios.

Las rutas se autorizan en el servidor; ocultar acciones en la interfaz es complementario. Al crear un usuario se elige Persona o Sucursal. Las personas conservan los niveles habituales; las sucursales requieren una ubicación de la lista predefinida y el nivel 1 se fuerza desde el servidor. La migración asigna nivel 3 a las cuentas que ya existían, para conservar el acceso actual, y el nivel predeterminado para cuentas nuevas es 1. Revisá las cuentas existentes después de migrar.

El usuario de desarrollo `test@example.com` creado por el seeder conserva el nivel predeterminado 1. Para habilitar una cuenta de confianza como administradora, ejecutá en el entorno de la aplicación:

```sh
php artisan tinker --execute="App\Models\User::where('email', 'admin@tu-dominio')->update(['nivel' => 3]);"
```

Reemplazá el correo por el de la cuenta que corresponda. Desde **Usuarios** (disponible para nivel 3) se pueden crear cuentas, cambiar niveles y restablecer contraseñas. Las contraseñas nuevas requieren al menos 12 caracteres.

## Pedidos, envíos e historial

Un pedido de sucursal es independiente del remito. La sucursal indica el tipo/descripción, el uso y la cantidad solicitada. Usuarios Persona de niveles 1, 2 y 3 ven la bandeja del Centro; nivel 2 conserva permisos de solo lectura para pedidos y los niveles 1 y 3 pueden resolverlos. La resolución registra quién la realizó, permite aprobar cantidades parciales o rechazar el pedido. Los remitos de salida del Centro se generan desde las cantidades aprobadas, se vinculan al pedido y pueden despacharse en varias entregas. Los remitos vinculados quedan visibles para la sucursal destino y para usuarios Persona de niveles 1, 2 y 3, quienes pueden confirmar su recepción. El pedido pasa a Recibido cuando todas las cantidades aprobadas fueron despachadas y todos sus remitos confirmados.

El inventario actual de materiales es global, no está separado por ubicación. En este flujo se considera stock del Centro: se valida y descuenta al registrar el remito de salida. Los artículos pedidos por texto libre no modifican cantidades de stock. La ubicación de equipos identificados se actualiza al confirmar la recepción, como en el flujo de remitos existente.

Cada envío genera un remito numerado y conserva el origen de cada equipo. Los destinos con código de sucursal `01`, `02`, `05`, `06`, `08`, `09`, `10`, `11`, `12`, `15`, `18`, `19`, `20`, `21`, `23`, `24` o `25`, y el Centro de Distribución (`90`), quedan **En tránsito**: no se actualiza la ubicación, sector ni puesto del equipo hasta que un usuario autorizado confirme la recepción. Las cuentas de sucursal ven los remitos destinados a su sucursal y los remitos propios anteriores; las cuentas Persona ven los destinados al código `90` y los vinculados a pedidos de sucursal. Al confirmar, la ubicación se actualiza y se registra una fila `MOVIMIENTO` por cada equipo, asociada al usuario que recibió y al remito. Los demás destinos mantienen el movimiento inmediato. El error de impresión no revierte ni duplica el movimiento; el remito queda disponible para volver a imprimirlo.

El remito A4 replica el estilo de referencia: encabezado de Super Imperio, número, destino, detalle de equipos, solicitante, autorización, observaciones y marca opcional de frágil. Los datos del encabezado y punto de venta se pueden configurar con `REMITO_*` en el entorno.

## Lexmark por IP

Configurar `LEXMARK_PRINTER_IP` con la dirección de la Lexmark MX611 visible desde el servidor de la aplicación. La impresión automática envía el PDF A4 por TCP al puerto JetDirect `9100` (configurable con `LEXMARK_PRINTER_PORT`). El servidor debe tener conectividad de red con la impresora y el puerto habilitado. Si la IP no está configurada, el envío igualmente se registra y se puede abrir el PDF desde **Ver remito**; una reimpresión podrá enviarse luego a la impresora configurada.

Después de cambiar variables de entorno, limpiar la caché de configuración:

```sh
php artisan config:clear
```

Aplicar los cambios de base de datos con:

```sh
php artisan migrate
```
