# Vinculación QR

La sección `/equipos/vinculacion-qr` consulta el ID de equipo y solicita una confirmación explícita antes de registrar la colocación física. Incluye equipos activos e inactivos, filtros en el servidor, páginas de 30 equipos y contadores globales. Los IDs fuera de 1–999999 se muestran sin inventar un QR de seis dígitos.

Los QR nuevos contienen `http://super-imperio.com.ar:90/consultaequipo.php?equipo=000001`. Dentro del sistema, el lector valida esa dirección, extrae el parámetro `equipo` conservando los ceros iniciales y abre el detalle en el modal existente, sin navegar a otra pestaña. La consulta manual sigue recibiendo los seis dígitos. Fuera del sistema, la cámara del teléfono abre directamente la URL codificada. La vista pública antigua `/equipo/{id}` se conserva para etiquetas previas.

## Base de datos y acceso

`equipos.id` es la clave primaria real. La migración agrega `equipos.qr_vinculado`, booleano no nullable con valor predeterminado `false`. No hay tabla de códigos ni imágenes QR. El campo no es asignable masivamente desde los formularios de equipos.

La consulta real a MySQL realizada durante esta implementación encontró este campo y la migración `2026_10_19_000000_add_qr_vinculado_to_equipos_table` ya registrados; había cero equipos. No se ejecutaron escrituras contra MySQL para las pruebas.

En otras instalaciones que todavía no tengan la migración aplicada:

```sh
php artisan migrate --path=database/migrations/2026_10_19_000000_add_qr_vinculado_to_equipos_table.php
```

Los permisos siguen la regla existente del proyecto: todos los usuarios autenticados pueden consultar y confirmar. No existe actualmente una distinción por roles o políticas. Los POST utilizan CSRF; se excluye este flujo de TrimStrings para rechazar códigos con espacios en vez de corregirlos silenciosamente.

La confirmación usa una actualización condicional atómica `WHERE qr_vinculado = false`, de modo que las solicitudes repetidas o simultáneas no repiten la escritura.

## Rutas

- GET `/equipos/vinculacion-qr`: pantalla; también devuelve tabla y contadores JSON para su actualización.
- POST `/equipos/vinculacion-qr/consultar`: recibe `codigo` como texto exacto; no modifica datos.
- POST `/equipos/vinculacion-qr/confirmar`: vuelve a validar el código y registra la vinculación.
- GET `/equipos/imprimir-qr`: redirección compatible a la nueva sección.
- GET `/equipo/{id}`: conserva controlador y vista pública originales. El modal la muestra en un iframe del mismo sitio.

La impresión individual y por lote con Zebra fue retirada; los QR se entregan ya impresos. La ruta histórica `/equipos/imprimir-qr` solo redirige a esta sección de vinculación. La antigua variable `QR_PUBLIC_BASE_URL` ya no se usa porque el destino de los QR nuevos es fijo.

## Escáner

Se sirve localmente html5-qrcode 2.3.8 desde `public/vendor/html5-qrcode`, con su licencia. No depende de un CDN en ejecución. Se solicita cámara trasera, se detiene la cámara al cerrar u ocultar la página y se bloquean lecturas mientras se procesa una consulta. Hace falta HTTPS o localhost. La entrada manual funciona sin cámara.

Referencia: https://scanapp.org/html5-qrcode-docs/docs/apis/classes/Html5Qrcode

## Plancha de etiquetas desde PNG

La herramienta PHP `tools/generar_plancha_qr.php` lee las imágenes PNG directamente desde el ZIP configurado por defecto (`storage/app/public/codigosQR/qr-000001-001000.zip`), sin extraer archivos al disco. Decodifica cada QR, valida la URL y el ID, ordena por ID numérico y coloca dos copias contiguas siempre que puedan compartir una fila. Cada copia tiene su propio recuadro con bordes redondeados; el QR y los fondos quedan recortados al contorno para que no sobresalgan en las esquinas. También conserva el rectángulo gris de la etiqueta con el ID centrado. Si una copia no entra al final de la fila, comienza en el renglón siguiente; si se llena la página, continúa en una nueva hoja de 28 × 50 cm.

Las imágenes conservan su tamaño intrínseco usando la unidad PDF equivalente a un píxel CSS (0,75 puntos); la separación de 15 px usa la misma conversión. No se aplica una conversión de 300 dpi. El PDF se crea junto al ZIP como `plancha-qr-000001-001000.pdf`; si ya existe, el programa se detiene sin reemplazarlo.

Instalación y uso desde la raíz del proyecto:

```sh
composer install
php tools/generar_plancha_qr.php
php artisan test
```

Se requiere PHP 8.2 o posterior y la extensión GD. En Ubuntu puede instalarse con `sudo apt install php-gd`. Se pueden indicar otras rutas con `--input=ruta.zip` y `--output=ruta.pdf`. Además de la plancha original, la herramienta genera automáticamente una segunda plancha con sufijo `-pequena.pdf`, con los QR y sus etiquetas al 50 % del tamaño. La salida pequeña puede elegirse con `--small-output=ruta.pdf`. Para reemplazar los PDF existentes, añadir `--overwrite`. Los PNG inválidos, QR ilegibles, URL incorrectas o IDs no válidos producen un error que identifica el archivo.

## Verificación

- PHPUnit enfocado en QR: 15 pruebas aprobadas, 81 aserciones; cuatro pruebas con base SQLite se omitieron porque `pdo_sqlite` no está instalado en este entorno.
- Node: cinco pruebas aprobadas; incluyen extracción de `equipo`, ceros iniciales, modal sin navegación y rechazo de otra URL.
- Python: seis pruebas aprobadas. El ZIP real se decodificó completo: 1.000 QR ordenados de `000001` a `001000`.
- El PDF generado mide 28 × 50 cm, tiene 20 páginas y `pdftotext` confirma 2.000 etiquetas: cada uno de los 1.000 IDs aparece dos veces.

Comandos habituales (PHP requiere `pdo_sqlite` para ejecutar las cuatro pruebas de integración):

```sh
php artisan test
node tests/Browser/vinculacion-qr.test.cjs
python3 -m unittest discover -s tests/Python -v
```

Pendiente de verificación manual: cámara física en Android/iOS, permiso denegado, ausencia de cámara, cancelación durante el permiso, presentación responsive y accesibilidad visual, confirmación contra MySQL con equipos reales y concurrencia real entre conexiones MySQL. Las pruebas de JavaScript usan un DOM simulado, no un navegador con cámara.
