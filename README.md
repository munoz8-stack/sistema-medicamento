# Sistema web móvil de inventario farmacéutico

Sistema para hacer el inventario físico de medicamentos de una posta de salud desde el celular. La cámara lee el código de barras (EAN-13 y otros GTIN) de cada caja cerrada y el sistema la cuenta automáticamente. Las unidades de las cajas abiertas se registran una por una y las existencias se calculan por presentación y lote.

**Tecnologías:** Laravel 12 · PHP 8.3 · PostgreSQL · Blade + HTML5/CSS3 · JavaScript · ZXing · PWA (manifest + Service Worker + IndexedDB) · DomPDF · PhpSpreadsheet.

---

## 1. Requisitos

| Componente | Versión |
|---|---|
| PHP | 8.2 o superior, con `pdo_pgsql`, `pgsql`, `mbstring`, `gd`, `zip`, `fileinfo`, `openssl` |
| Composer | 2.x |
| PostgreSQL | 15 o superior (se usa `NULLS NOT DISTINCT`); probado en 18 |
| Node.js | Solo si quiere ejecutar la prueba JavaScript (`tests/js`). La interfaz no requiere compilación. |

## 2. Instalación

```bash
composer install
cp .env.example .env          # en Windows: copy .env.example .env
php artisan key:generate
```

Edite `.env`: datos de PostgreSQL (`DB_*`), nombre del establecimiento, `ADMIN_EMAIL` y `ADMIN_PASSWORD` del administrador inicial, y la ruta de `pg_dump` para las copias de seguridad.

Cree la base de datos y las tablas:

```bash
# psql -U postgres -c "CREATE DATABASE farmacia_inventario ENCODING 'UTF8';"
php artisan migrate --seed
```

El *seeder* carga solo roles, permisos y el administrador inicial. **No se cargan medicamentos de ejemplo:** el catálogo se registra con los productos reales de la farmacia.

Para iniciar en desarrollo:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Abra `http://localhost:8000` e ingrese con el administrador (por defecto `admin@farmacia.local` / `CambiarClave2026!`). **Cambie esa contraseña** en *Configuración → Mi cuenta*.

## 3. HTTPS: obligatorio para usar la cámara del celular

Los navegadores solo permiten usar la cámara en `https://` o en `localhost`. Si abre el sistema desde el celular con `http://192.168.x.x`, la cámara no se activará; el ingreso manual del código sí funciona. Opciones:

1. **Producción (recomendado):** un servidor con dominio y certificado (Let's Encrypt), con `APP_ENV=production` y `APP_URL=https://...`. En producción el sistema fuerza HTTPS y envía la cabecera HSTS.
2. **Red local con XAMPP:** active `mod_ssl` en Apache, genere un certificado para la IP del servidor e instálelo como confiable en los celulares. Apunte el `DocumentRoot` a la carpeta `public/`.
3. **Pruebas rápidas:** un túnel HTTPS (por ejemplo `cloudflared tunnel --url http://localhost:8000`) da una URL segura temporal.

## 4. Copias de seguridad

- Manual: *Configuración → Generar copia ahora*, o `php artisan farmacia:backup`.
- Automática diaria (23:30): ejecute el programador de Laravel (`php artisan schedule:work`) o una tarea programada de Windows o cron que llame a `php artisan schedule:run` cada minuto.
- Las copias se guardan en `storage/app/backups` en formato *custom* y se restauran con `pg_restore -d farmacia_inventario archivo.dump`.

## 5. Recuperación de contraseña

Configure el correo en `.env` (`MAIL_MAILER=smtp`, `MAIL_HOST`, etc.). Con `MAIL_MAILER=log`, el enlace de recuperación queda en `storage/logs/laravel.log`.

## 6. Flujo de trabajo

1. **Catálogo:** el administrador registra cada medicamento con su presentación, unidades por caja y código de barras. Si se escanea un código desconocido, el sistema lo indica y ofrece registrarlo. El código EAN **no** contiene nombre, concentración, lote ni vencimiento: esos datos se toman del envase.
2. **Lotes:** se registran con número, vencimiento y stock inicial. El stock oficial solo cambia mediante *movimientos* o *ajustes autorizados*.
3. **Inventario:** *Nuevo inventario* (general o parcial) → **Cajas cerradas:** se escanea cada caja; la primera vez que un producto tiene varios lotes, el sistema pregunta de qué lote es → **Cajas abiertas:** se registran las unidades restantes de cada caja, indicando su lote → **Resumen:** `(cajas cerradas × unidades por caja) + unidades abiertas`, por presentación y lote.
4. **Finalizar:** guarda el stock registrado del momento y calcula `diferencia = físico − registrado`. El inventario pasa a *Pendiente de revisión*.
5. **Revisión:** un supervisor o el administrador lo aprueba u observa. Quien hizo el conteo no puede aprobarlo, salvo el administrador. Al aprobarse, el inventario queda bloqueado y las diferencias se convierten en **ajustes pendientes**: el stock no cambia hasta que un administrador los autoriza.
6. **Reportes** en pantalla, PDF y Excel: inventario general, por medicamento, por lote, próximos a vencer, vencidos, stock bajo, diferencias e historial.

### Control de lecturas repetidas
- En el celular, el mismo código debe leerse en 2 cuadros seguidos para aceptarse. Después queda bloqueado hasta que pase la pausa configurada **y** la caja salga del encuadre. Mantener una caja frente a la cámara cuenta una sola vez.
- En el servidor, cada lectura lleva un `uuid` único: si llega dos veces (reintentos, reconexión), no se vuelve a contar.
- El botón **Deshacer último** revierte la última lectura.

### Lote y vencimiento con la cámara
- En **Registrar lote** y en el diálogo *Registrar un lote nuevo* del conteo, el botón **Leer lote y vencimiento con la cámara** reconoce el texto impreso en la caja (`LOTE 2022476`, `VCTO 02.2029`, `F. VENC.`, `EXP`, `FAB`, `MFG`…) con Tesseract.js, en el propio celular. Ningún dato sale del dispositivo.
- Si la caja trae un código cuadrado **GS1 DataMatrix**, se lee de ahí: lote (AI 10), vencimiento (AI 17) y fabricación (AI 11).
- Un dato solo se propone si se leyó igual en dos variantes de imagen distintas y con confianza suficiente. Si no se logra, queda vacío para escribirlo a mano: nunca se inventa.
- Si el envase indica solo mes y año, el vencimiento se toma como el último día de ese mes. Antes de copiar los datos al formulario el usuario los revisa, y siempre puede corregirlos.
- La primera vez se descargan unos 7 MB (`public/vendor/ocr`); después funciona sin conexión.

### Funcionamiento sin conexión
- La pantalla de conteo, los recursos estáticos y el catálogo (códigos → presentaciones → lotes) quedan guardados en el celular.
- Cada escaneo o caja abierta se guarda primero en IndexedDB y se envía al servidor. Si no hay conexión, queda en cola y la pantalla muestra cuántas operaciones están pendientes.
- Al volver la conexión, la cola se envía en orden. El servidor aplica cada `uuid` una sola vez y rechaza como *conflicto* cualquier operación que llegue después de cerrado el inventario; los conflictos se muestran en el detalle del inventario.
- No se puede finalizar (ni por tanto aprobar) un inventario mientras el celular tenga operaciones sin sincronizar.

## 7. Roles

| Permiso | Administrador | Supervisor | Personal de farmacia |
|---|:-:|:-:|:-:|
| Consultar catálogo y lotes | ✔ | ✔ | ✔ |
| Registrar/editar medicamentos | ✔ | | |
| Registrar lotes encontrados en el conteo | ✔ | | ✔ |
| Editar lotes y movimientos de stock | ✔ | | |
| Realizar inventarios (escanear, cajas abiertas) | ✔ | | ✔ |
| Ver todos los inventarios | ✔ | ✔ | solo los propios o en los que participó |
| Aprobar/observar inventarios | ✔ | ✔ | |
| Autorizar ajustes de stock | ✔ | | |
| Reportes | ✔ | ✔ | |
| Usuarios, configuración, copias de seguridad | ✔ | | |
| Auditoría | ✔ | ✔ | |

Los permisos están en la base de datos (`roles`, `permissions`, `permission_role`) y se comprueban con middleware (`permiso:...`), Gates y la política `InventarioPolicy`.

## 8. Estructura

```
app/
  Http/Controllers/     controladores delgados (delegan en servicios)
  Http/Requests/        validación de formularios en el backend
  Http/Middleware/      permisos, usuario activo, cabeceras de seguridad
  Policies/             InventarioPolicy (ver, operar, finalizar, revisar, reabrir, anular)
  Services/             lógica de negocio:
    InventarioService     escaneo idempotente, cajas abiertas, cálculos, estados, comparación
    StockService          movimientos y ajustes (transacciones + bloqueo de filas)
    BarcodeService        validación GS1 y búsqueda de códigos
    ReporteService / ExportService / DashboardService / BackupService / AuditoriaService
  Models/               17 modelos Eloquent
database/migrations/    esquema PostgreSQL (claves, índices, CHECK, únicos)
database/seeders/       roles, permisos y administrador inicial
resources/views/        vistas Blade (mobile first)
public/js/              app.js, barcode.js (ZXing), scan-filter.js, conteo.js
public/sw.js, public/manifest.json, public/icons/   PWA
tests/                  pruebas PHPUnit (Feature/Unit) y tests/js
```

### Base de datos (principales relaciones)
`laboratorios 1─N medicamentos 1─N presentaciones 1─N codigos_barras` · `presentaciones 1─N lotes 1─N movimientos_stock` · `inventarios N─M medicamentos` (alcance) · `inventarios 1─N inventario_detalles` (uno por presentación + lote; único con `NULLS NOT DISTINCT`) `1─N cajas_abiertas` · `inventarios 1─N escaneos` · `operaciones_sync` (idempotencia por uuid) · `ajustes_stock` · `auditoria` · `users N─1 roles N─M permissions` · `configuraciones`.

Restricciones relevantes: `total_unidades = cajas_cerradas × unidades_por_caja + unidades_abiertas` (CHECK), stock nunca negativo, `stock_resultante = stock_anterior + cantidad` en cada movimiento, código de barras único y lote único por presentación.

## 9. Pruebas

```bash
php artisan test                    # usa la BD farmacia_inventario_test (ver phpunit.xml)
node tests/js/scan-filter.test.cjs  # filtro de lecturas repetidas de la cámara
node tests/js/lote-ocr.test.cjs     # lectura de lote/vencimiento (texto y GS1)
```

Casos obligatorios cubiertos (`tests/Feature/InventarioFlujoTest.php`):

| # | Caso | Resultado verificado |
|---|---|---|
| 1 | 5 escaneos del mismo medicamento | 5 cajas |
| 2 | Cajas abiertas de 35 y 20 | 55 unidades |
| 3 | 15 cajas × 100 + 55 | 1555 unidades |
| 4 | Código no registrado / dígito de control erróneo | "no registrado" / "inválido"; no cuenta |
| 5 | Misma lectura repetida | 1 caja (servidor: uuid; cámara: `scan-filter`) |
| 6 | Mismo medicamento, dos lotes | cantidades separadas; pide el lote si hay varios |
| 7 | Escaneos sin conexión y reenvío | sincroniza sin duplicar; no finaliza con pendientes |
| 8 | Aprobar sin autorización | 403; solo el supervisor o el administrador aprueban |

Además se prueba que la aprobación genera ajustes sin tocar el stock, que un inventario aprobado no admite cambios, la validación de las cajas abiertas, el deshacer, que todas las pantallas se rendericen por rol, y la generación de los 8 reportes en PDF y Excel.

## 10. Privacidad

El sistema no almacena datos de pacientes: su finalidad es exclusivamente el inventario de medicamentos. Las acciones importantes (accesos, cambios de catálogo, conteos corregidos, aprobaciones, ajustes, copias de seguridad) quedan en la tabla `auditoria`.
