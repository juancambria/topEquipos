# Vinculación QR en celular

El celular reutiliza la vista y el lector originales de la PC. No hay una estética
ni un lector alternativos.

## Uso

1. Abrir https://192.168.19.207 e ingresar con la cuenta habitual.
2. Se muestra Inicio, con un único botón «Vinculación QR» y cierre de sesión.
3. Abrir el botón para acceder a la pantalla de vinculación, que ofrece únicamente
   escaneo con cámara e ingreso manual del código. Después de consultar un equipo,
   se puede revisar su detalle y confirmar la vinculación.

Direcciones: `/movil` y `/movil/vinculacion-qr`.

## Estilo y funcionamiento

- Se conservan las hojas originales dashboard.css, crud-entities.css, toast.css,
  facturas.css, equipos.css, herramientas-materiales-shared.css, imprimir-qr.css
  y vinculacion-qr.css: mismos colores, Tahoma, botones verdes/grises, logo,
  cabecera oscura y tablas.
- mobile-qr.css solo ajusta distribución, anchos, tamaños táctiles y desplazamiento.
  Solo se carga en la interfaz móvil; no afecta a la PC.
- El ingreso usa `auth.login`, con ajustes de tamaño exclusivamente en teléfonos.
- La pantalla reutiliza `equipos.vinculacion-qr` y `js/vinculacion-qr.js`, y el
  controlador móvil delega en VinculacionQrController::index. En celular solo se
  muestran el escaneo con cámara y el ingreso manual; no se muestran contadores,
  filtros ni la tabla de equipos. La vista de PC conserva esos elementos.
- Consulta y confirmación usan los endpoints existentes, conservando seis dígitos,
  ceros iniciales, CSRF, autenticación, confirmación explícita e idempotencia.
- La selección del layout móvil es condicional. En PC continúa layouts.dashboard;
  el botón «Volver a Equipos» y todas las pantallas mantienen su comportamiento.
- Los teléfonos se identifican por User-Agent/Sec-CH-UA-Mobile. Una PC con ventana
  pequeña permanece en PC. Con modo de escritorio en el celular se puede abrir
  `/movil` directamente. Esta selección no sustituye los permisos de usuario.
- `/equipo/{id}` público sigue funcionando y se conserva el detalle en iframe.
- Se retiraron las vistas y el lector independientes de la primera propuesta.

## Verificación del 24 de octubre de 2026

Suite PHP completa en copia aislada del servidor, dependencias propias,
APP_BASE_PATH explícito y SQLite en memoria: 25 pruebas, 182 aserciones, todas
pasan. En local se omiten 6 casos por falta de pdo_sqlite. La suite Node del lector
original también pasa. Las pruebas adicionales verifican filtros, paginación,
refresco JSON y que la PC no cargue CSS móvil.

Solicitudes HTTPS reales con CA validada: login/logout correctos en PC y con
identificación de iPhone/Android; home móvil con botón QR; vista móvil limitada a
los controles de cámara y código manual; PC conserva dashboard y Vinculación QR
originales.
No se hicieron escrituras en equipos ni vinculaciones. Los estilos globales,
JS original, controladores de negocio y .env permanecen sin cambios.

Previews locales bajo docs/previews/. La comprobación física de permisos, cámara
y enfoque corresponde al teléfono con la CA instalada y un equipo existente.

## Respaldos y reversión

No usar git reset: existen muchos cambios previos del usuario.

- Antes de la primera interfaz: respaldo local
  `storage/app/private/mobile-qr-rollback-20261024/` y remoto
  `/home/usuario/topequipos-mobile-backup-20261024/`.
- Antes de esta corrección: respaldo local
  `storage/app/private/mobile-qr-revision2-20261024/` y remoto
  `/home/usuario/topequipos-mobile-revision2-backup-20261024/`.

Los manifiestos remotos y originales permiten detectar cambios posteriores antes
de restaurar. Para retirar toda la adaptación móvil, restaurar bootstrap/app.php
 y routes/web.php del primer respaldo, y las vistas auth/login y equipos/vinculacion-qr
 del segundo respaldo, luego retirar los archivos exclusivos móviles y regenerar
las cachés. No tocar .env, base de datos, TLS ni cambios ajenos a esta tarea.
