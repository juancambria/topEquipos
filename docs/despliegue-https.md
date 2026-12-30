# Despliegue de topEquipos en la LAN

## Diagnóstico del 23 de octubre de 2026

- Local: Laravel 12.47.0, PHP CLI 8.3.6. Servidor: Ubuntu 22.04.5,
  Apache 2.4.52, PHP 8.2.32 mediante mod_php; no hay PHP-FPM instalado.
- Destino aprobado: `/var/www/html/ProyectosJuan/topEquipos`.
  No usar `topEquiposServidor`, que es otra copia anterior.
- Antes del cambio Apache publicaba la página predeterminada y el alias `/equipos`
  hacia la copia anterior. Solo existe un VirtualHost HTTP habilitado.
  El puerto 443 escuchaba, pero la negociación TLS fallaba (`wrong version number`).
- Apache y MySQL tienen inicio automático habilitado. UFW está inactivo;
  no se modificó el firewall. MySQL remoto escucha únicamente en loopback:3306.
- La copia elegida apuntaba a MySQL loopback:3307. Sus credenciales no conectaban
  en 3307 ni en 3306. Se creó una base/cuenta independiente para el despliegue.
- Tras la autorización de dejar el sistema operativo en 3306, se trasladó la
  base local (0 equipos, 2 usuarios) a `top_equipos_https`, sin sobrescribir la
  base existente `top_equipos` (0 equipos, 1 usuario). Se compararon los conteos
  de 40 tablas de negocio: todos coinciden entre origen y destino.
- El Docker Compose local solo incluye MySQL y phpMyAdmin; no despliega Laravel.
  Sus puertos publicados no se modificaron para evitar afectar el entorno local.
- Vite está declarado, pero las pantallas activas usan CSS/JS estáticos en `public`.
  No hay `public/hot` local. `welcome` es la vista estándar con soporte Vite.
- No se encontraron URLs HTTP de recursos en las vistas activas, JS o CSS.
  Los namespaces SVG HTTP no son solicitudes de recursos.
- `localhost` de bases, Redis, correo y configuración de desarrollo se conserva.
  La IP antigua de `QR_PUBLIC_BASE_URL` en `.env.example` se eliminó.
- Los assets usan `asset()`: reciben HTTPS cuando Apache termina TLS directamente.
  No se añadió `forceScheme` ni confianza indiscriminada en proxies.
- Sesiones de base de datos, cookie HttpOnly y SameSite=lax. Login regenera la
  sesión; logout la invalida y regenera CSRF. Los middleware web/auth se conservan.
- `/equipo/{id}` permanece pública: muestra identificación y detalle del equipo.
  Los IDs son enumerables por diseño; consulta y confirmación de vinculación
  siguen detrás de autenticación y CSRF.
- El lector usa html5-qrcode local; solo acepta seis dígitos distintos de 000000,
  convierte a entero en Laravel y requiere confirmación para escribir.
  Tiene manejo de contexto inseguro, permisos denegados, cámara ausente y cierre.
  Las URLs escaneadas se rechazan, nunca se abren.

## Arquitectura aprobada para TLS

El usuario eligió CA local, sin dominio propio, para `https://192.168.19.207`.
Las CA públicas no emiten certificados para IP privadas:
https://cabforum.org/working-groups/server/baseline-requirements/requirements/

`deploy/certificates/topequipos-root-ca.crt` es el certificado público de confianza.
La clave de esa CA queda en `storage/app/private/topequipos-tls/root-ca.key`,
fuera de Git, con permisos restringidos; no copiarla al servidor ni a clientes.
Respaldarla en almacenamiento privado fuera de línea para renovar certificados.
La clave de servidor también está en ese directorio privado; solo ella y el
certificado de servidor deben llegar a `/etc/ssl/topequipos`, con clave 0600/root.

El certificado de servidor contiene `subjectAltName=IP:192.168.19.207`, uso
serverAuth y vence el 23 de octubre de 2027 a las 22:25:37 UTC. Renovar antes.
La CA vence en 2036. No se configuró todavía renovación automática.

Huella SHA-256 de la CA para verificar antes de instalar:

```
AB:6A:05:4E:44:7A:12:B2:EF:2F:AB:93:FA:03:F2:EB:76:D9:6A:DB:85:A4:05:DE:5A:FD:B3:F7:EC:97:92:E3
```

Instalar solo `topequipos-root-ca.crt` como CA confiable en cada cliente:

- Windows: importar en Autoridades de certificación raíz de confianza.
- Android: Ajustes > Seguridad > Cifrado y credenciales > Instalar certificado
  > Certificado de CA (los nombres varían por fabricante).
- iPhone/iPad: instalar el perfil de certificado y luego activar su confianza
  completa en Ajustes > General > Información > Ajustes de confianza certificados.
- Linux: instalar en el almacén del sistema; comprobar también el almacén del
  navegador, especialmente Firefox si no utiliza el del sistema.

Cerrar y volver a abrir el navegador. No aceptar excepciones de certificado.
Validar en cada navegador real: la confianza no se garantiza solo con OpenSSL.

## Configuración aplicada

`deploy/apache-topequipos.conf` usa el Apache/mod_php existente. Raíz exclusiva
`public`, TLS directo, cámara solo mismo origen, sin índices, PHP bloqueado en
archivos subidos y phpMyAdmin denegado en este sitio. Se instaló en
`/etc/apache2/sites-available/topequipos-https.conf` y se habilitó solo para 443.
El usuario pidió conservar todos los accesos HTTP: `000-default.conf` permanece
idéntico al respaldo. No se redirige globalmente HTTP. La protección global
`/etc/apache2/conf-available/topequipos-protect.conf` impide servir el código de
esta copia por el sitio HTTP general; HTTPS concede acceso a public y uploads.

El `.env` remoto quedó con `APP_URL=https://192.168.19.207`, production,
debug false, cookies seguras, SESSION_DOMAIN=null y ASSET_URL=null. Usa la cookie
exclusiva `topequipos_session`. APP_KEY se preservó, sin regenerarla.
MySQL usa 127.0.0.1:3306, base `top_equipos_https` y una cuenta nueva limitada
a esa base, con contraseña aleatoria guardada exclusivamente en el `.env` remoto.
No se alteraron las cuentas existentes. El `.env` local de desarrollo se conserva.
La generación de URL para los QR usa el destino fijo `http://super-imperio.com.ar:90/consultaequipo.php`; no depende del host desde el que se ejecuta la aplicación.

Procedimiento ejecutado:

1. Respaldo remoto privado en `/home/usuario/topequipos-backup-20261023/`:
   código completo previo, MySQL previo, MySQL importado y configuración Apache.
2. Comparación de código: solo diferían los cuatro archivos de aplicación
   corregidos en esta tarea. No hubo cambios remotos ajenos que sobrescribir.
   Se transfirieron fuentes sin `.env`, Git, node_modules ni cachés locales.
   Se conservaron las dependencias instaladas (mismo composer.lock).
3. Dump transaccional local importado en una base nueva, con comprobación previa
   de que no existía. No se ejecutaron migraciones: todas figuran aplicadas.
4. `public/storage` se cambió de enlace roto absoluto a `../storage/app/public`.
   Se copiaron los uploads locales sin sobrescribir archivos remotos existentes.
5. Código con directorios 0755 y archivos 0644. storage/bootstrap-cache con grupo
   www-data, directorios 2770 y archivos 0660; `.env` 0640 usuario:www-data.
6. Clave TLS root:root 0600 bajo `/etc/ssl/topequipos`; certificado público 0644.
   `a2enmod headers ssl rewrite`, `a2enconf topequipos-protect`,
   `a2ensite topequipos-https`, `apache2ctl configtest` (Syntax OK),
   `systemctl reload apache2`. Apache y MySQL activos y habilitados al arranque.
7. `php artisan config:clear`, `config:cache`, `view:cache`, `migrate:status`.
   Para regenerar cachés como usuario de despliegue, usar `umask 0007` y verificar
   permisos de grupo. No se usó Artisan serve, key:generate ni composer setup.

El certificado público se puede descargar desde:
`http://192.168.19.207/topequipos-ca.crt`. Se verificó que es idéntico al local.
Comparar la huella de arriba antes de confiar; nunca distribuir claves privadas.

Si se usa un proxy en el futuro, evaluar sus IP y cabeceras exactas antes de
configurar `trustProxies`; esta arquitectura no lo necesita.

## Validación realizada y pendiente

Ejecutado: `php -v`, `php artisan --version`, inspección de archivos/configuración
con valores sensibles omitidos, `php artisan route:list --path=equipo
--except-vendor`, `php -l` en los PHP modificados, `php vendor/bin/phpunit`,
`node --test tests/Browser/vinculacion-qr.test.cjs`, consultas SELECT de diagnóstico,
inspección SSH, `apache2ctl -S`, `systemctl is-enabled`, `ss -ltn`, `ufw status`,
curl HTTP/HTTPS y OpenSSL para emitir/verificar certificados.

PHPUnit local: 20 casos, 83 aserciones, 16 pasan y 4 omitidos por falta de
pdo_sqlite. Se ejecutó después toda la suite en una copia temporal aislada del
servidor, con SQLite en memoria y sin `.env` de producción: 20 pasan, 115
aserciones, ninguna omitida. Incluye consulta QR, confirmación idempotente y
detalle público. La prueba Node pasa; es simulada, no una prueba de cámara real.

Verificación HTTP real con la CA explícita: login, healthcheck, CSS, JS, logo y
biblioteca QR devuelven 200; no hay recursos HTTP en el HTML de login. Dashboard
y vinculación redirigen a login sin sesión. Cookie propia Secure/HttpOnly/Lax.
Login inválido y logout con token CSRF válido se procesan sin 419; sin token,
POST devuelve 419. `.env` HTTPS/HTTP y phpMyAdmin HTTPS: 403; composer.json: 404.
MySQL también conecta ejecutando Laravel como www-data. Se comparó el
VirtualHost HTTP original con su respaldo: idéntico. La página HTTP raíz sigue
en 200. El alias anterior `/equipos/` devuelve 404 en la copia antigua, cuyo
código y configuración no se modificaron; no se verificó su estado previo.
`/equipo/25` devuelve 404 porque no hay equipos, no por ausencia de la ruta.

Archivos de proyecto modificados por esta tarea: `.env.example`,
`app/Http/Controllers/EquipoController.php` (solo lectura de config QR),
`app/Http/Controllers/VinculacionQrController.php` y
`resources/views/equipos/vinculacion-qr.blade.php` (rutas relativas),
`config/qr.php`, archivos bajo `deploy/` y este documento. Los otros cambios
locales previos se preservaron. No se hicieron commits.

Después de activar, comprobar con CA explícita, sin `-k`:

```
curl --cacert deploy/certificates/topequipos-root-ca.crt -I https://192.168.19.207/login
```

Validación manual obligatoria desde PC y celular con CA instalada: certificado
sin advertencias; `window.isSecureContext === true` y
`typeof navigator.mediaDevices?.getUserMedia === 'function'`; Network/Console sin
Mixed Content; imágenes/CSS/scripts; login/logout y persistencia de sesión;
formularios sin 419; lector con permisos permitidos y denegados; etiqueta
000025 consulta equipo 25 y solo vincula al confirmar; `/equipo/{id}` pública;
reinicio del servidor sin Artisan ni terminal abierta. No escribir datos de
prueba en producción sin coordinar un equipo real para esa validación.

HTTPS no se considera finalizado hasta que el certificado sea confiable en
los dispositivos reales y se verifique el flujo con la base vigente.
