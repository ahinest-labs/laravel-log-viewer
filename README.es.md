# Laravel Log Viewer

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

[![CI](https://github.com/ahinest-labs/laravel-log-viewer/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravel-log-viewer/actions/workflows/tests.yml)
[![Última versión estable](https://img.shields.io/packagist/v/ahinest/laravel-log-viewer)](https://packagist.org/packages/ahinest/laravel-log-viewer)
[![Descargas totales](https://img.shields.io/packagist/dt/ahinest/laravel-log-viewer)](https://packagist.org/packages/ahinest/laravel-log-viewer)
[![Licencia MIT](https://img.shields.io/github/license/ahinest-labs/laravel-log-viewer)](https://github.com/ahinest-labs/laravel-log-viewer/blob/main/LICENSE)

## Guía de uso

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Log Viewer permite inspeccionar los logs de la aplicación con Blade, una página Inertia o una API JSON. Selecciona un archivo de `storage/logs`, filtra sus registros y consulta excepciones sin abrir el archivo en el servidor.

<p align="center">
    <img
        src="screenshots/dark-filter.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

## Características

- Seleccionar entre varios archivos `.log` y consultar su tamaño y fecha de modificación.
- Combinar filtros por nivel, canal, fecha y presencia de excepciones.
- Leer registros multilínea, el contexto JSON y el texto completo de cada registro.
- Controlar por separado la lectura y la limpieza mediante middleware de Laravel o Spatie Laravel Permission.
- Vaciar únicamente archivos autorizados de forma explícita. La limpieza está deshabilitada por defecto.

## Requisitos y compatibilidad

El paquete requiere PHP `>=8.1` y `laravel/framework` `^10.0|^11.0|^12.0|^13.0`. Composer aplica el mínimo de PHP de cada [versión de Laravel](https://laravel.com/docs/13.x/releases#support-policy). El paquete solo requiere las extensiones de PHP que exigen sus dependencias.

| Laravel | PHP mínimo | PHP probado en GitHub Actions | PHPUnit en CI |
| --- | --- | --- | --- |
| 10.x | 8.1 | 8.1, 8.2, 8.3 | 10.5 |
| 11.x | 8.2 | 8.2, 8.3, 8.4 | 11.5 |
| 12.x | 8.2 | 8.2, 8.3, 8.4, 8.5 | 11.5 |
| 13.x | 8.3 | 8.3, 8.4, 8.5 | 12.5 |

La tabla recoge los [13 trabajos de v1.1.1](https://github.com/ahinest-labs/laravel-log-viewer/actions/runs/49666586103). [PHPUnit](https://phpunit.de/supported-versions.html) y Orchestra Testbench solo se requieren para desarrollar el paquete. La interfaz Inertia requiere `inertiajs/inertia-laravel` en la aplicación.

**Laravel 10 y 11 ya no reciben parches de seguridad.** Composer puede bloquear su instalación. Consulta las excepciones de CI en [Seguridad](#seguridad).

## Instalación

```bash
composer require ahinest/laravel-log-viewer
```

Laravel descubre `Ahinest\LogViewer\LogViewerServiceProvider` automáticamente. Si la aplicación desactiva el descubrimiento de paquetes, registra el proveedor manualmente. La vista Blade predeterminada funciona sin publicar recursos.

## Configuración

Publica la configuración para personalizar los valores predeterminados.

```bash
php artisan vendor:publish --tag=logviewer-config
```

Edita el siguiente archivo. Los ejemplos de esta sección son entradas de su arreglo de configuración.

```php
config/logviewer.php
```

### Log por defecto

```php
'default_log' => 'laravel.log',
```

Elige el nombre de un archivo existente en `storage/logs`. El visor lo selecciona al omitir `log` y lo muestra primero en la lista.

Los controladores de registro `single` y `daily` de Laravel funcionan sin cambiar la configuración del visor. Selecciona el nombre real del archivo, por ejemplo `orders.log` o `payments-2026-12-17.log`. El filtro `channel` compara el canal del encabezado de cada registro, independientemente del controlador.

### Middleware de acceso

```php
'middleware' => [
    'web',
    'auth',
],
```

Para restringir el acceso, elige una de las siguientes alternativas. Las dos primeras usan los alias `permission` y `role` de Spatie Laravel Permission. La tercera usa la autorización de Laravel.

```php
'middleware' => [
    'web',
    'auth',
    'permission:view logs',
],
```

```php
'middleware' => [
    'web',
    'auth',
    'role:super-admin',
],
```

```php
'middleware' => [
    'web',
    'auth',
    'can:view logs',
],
```

### Middleware para limpieza

```php
'middleware_clear' => [
    'web',
    'auth',
],
```

La ruta de limpieza tiene su propia lista de middleware. No hereda los permisos de lectura. Por ejemplo, puedes exigir un permiso específico para vaciar logs.

```php
'middleware_clear' => [
    'web',
    'auth',
    'permission:clear logs',
],
```

### Habilitar limpieza

El valor predeterminado de `allow_clear` es `false`. En ese caso, una solicitud de limpieza válida devuelve HTTP 403. Para habilitarla, restringe primero el acceso a la ruta de limpieza y activa esta opción.

```php
'allow_clear' => true,
```

### Logs autorizados para limpieza

```php
'clearable_logs' => [
    'laravel.log',
],
```

Solo los archivos incluidos en esta lista podrán vaciarse. Usa nombres exactos con la extensión `.log`. Para un enlace simbólico interno, autoriza tanto el nombre del enlace como el destino relativo al directorio de logs. Así, cambiar el destino del enlace no permite vaciar otro log. Esta lista no restringe la lectura.

### Prefijo de rutas

```php
'route' => 'logs',
```

El prefijo predeterminado genera estas rutas.

```text
/logs/log-viewer
/logs/clear
```

### Tipo de interfaz

La configuración predeterminada usa `env('LOG_VIEWER_UI', 'blade')`. Define `LOG_VIEWER_UI` en el entorno o fija un valor en el archivo de configuración.

```php
'ui' => 'blade',
```

Elige uno de estos valores.

```php
'blade'
'inertia'
'api'
```

### Vista Blade

```php
'blade_view' => 'logviewer::index',
```

El visor utiliza esta vista cuando `ui = blade`.

### Página Inertia

```php
'inertia_page' => 'LogViewer/Index',
```

El visor renderiza esta página cuando `ui = inertia`.

### Canales permitidos

```php
'allowed_channels' => [
    'local',
    'stack',
    'daily',
],
```

Si utilizas canales personalizados, agrégalos aquí para admitirlos como filtros.

### Niveles permitidos

```php
'allowed_levels' => [
    'debug',
    'info',
    'notice',
    'warning',
    'error',
    'critical',
    'alert',
    'emergency',
],
```

El filtro admite los niveles estándar de Monolog en minúsculas.

## Uso y ejemplos

Inicia sesión con una cuenta autorizada para leer logs. Con la configuración predeterminada, abre `/logs/log-viewer`. Blade muestra los registros de `storage/logs/laravel.log`. Si el archivo predeterminado está vacío o no existe, la lista de registros estará vacía.

Por ejemplo, si el archivo contiene el siguiente registro, las dos primeras consultas devuelven el error. El analizador toma como contexto el primer objeto JSON válido en una línea independiente después del encabezado. Una clave `exception` con valor distinto de `null` marca el registro como excepción.

```text
[2026-06-12 10:00:00] local.ERROR: Payment failed
{"exception":"PaymentException"}
```

### Mostrar errores

```http
/logs/log-viewer?level=error
```

### Mostrar errores del canal local

```http
/logs/log-viewer?channel=local&level=error
```

### Mostrar registros de una fecha

```http
/logs/log-viewer?date=2026-06-12
```

### Mostrar únicamente excepciones

```http
/logs/log-viewer?has_exception=1
```

### Leer otro archivo

Selecciona `test.log` si existe en `storage/logs`.

```http
/logs/log-viewer?log=test.log
```

## Personalización

### Blade

Publica las vistas Blade en `resources/views/vendor/logviewer` para personalizar la plantilla predeterminada.

```bash
php artisan vendor:publish --tag=logviewer-views
```

### Inertia y Vue

Instala `inertiajs/inertia-laravel` y configura Inertia en la aplicación. El renderizador de Inertia devuelve HTTP 500 si falta el adaptador PHP. Para usar el ejemplo de Vue 3, publícalo en `resources/js/Pages/LogViewer/Index.vue`.

```bash
php artisan vendor:publish --tag=logviewer-vue
```

La página publicada es **únicamente una referencia**. Adapta el layout principal, los componentes de interfaz, el sistema de diseño y los estilos de Tailwind/Shadcn a la estructura de tu aplicación. Revisa las importaciones de `@inertiajs/vue3`, la función `route()` y las listas de canales y niveles antes de compilar los recursos. Al actualizar, compara los archivos publicados con los del paquete para conservar tus cambios.

Las capturas muestran una interfaz personalizada. La vista Blade incluida muestra los registros como texto.

<p align="center">
    <img
        src="screenshots/index.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

<p align="center">
    <img
        src="screenshots/errores.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

<p align="center">
    <img
        src="screenshots/show-error.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

### Compatibilidad con Spatie Laravel Permission

Si la aplicación utiliza Spatie Laravel Permission, registra los alias de middleware y configura permisos independientes.

```php
'middleware' => [
    'web',
    'auth',
    'permission:view logs',
],

'middleware_clear' => [
    'web',
    'auth',
    'permission:clear logs',
],
```

Crea los permisos una sola vez y asígnalos a los usuarios o roles correspondientes.

```php
use Spatie\Permission\Models\Permission;

Permission::create([
    'name' => 'view logs',
]);

Permission::create([
    'name' => 'clear logs',
]);
```

## API y rutas

### Visor de logs

```http
GET /logs/log-viewer
```

La ruta `log.index` utiliza `middleware`. En modo API, una solicitud satisfactoria devuelve HTTP 200 con un objeto JSON. Blade e Inertia reciben los mismos cuatro campos como datos de la vista o propiedades de la página.

| Campo | Contenido |
| --- | --- |
| `logs` | Registros coincidentes en el orden del archivo. Cada uno contiene `date`, `channel`, `level`, `message`, `context`, `hasException` y `fullText`. |
| `availableLogs` | Archivos con `name`, `size` en bytes, `size_human` y `modified_at`. |
| `selectedLog` | Nombre solicitado o `default_log`. |
| `currentFilters` | `log`, `level`, `channel`, `date` y `has_exception` de la solicitud. Los filtros omitidos tienen valor `null`. |

Envía `Accept: application/json` en GET para recibir los errores de autenticación y validación en JSON. El paquete solo fuerza esta cabecera en DELETE en modo API.

### Filtros disponibles

Combina los parámetros de consulta con `&`. Los registros deben cumplir todos los filtros indicados.

#### Archivo

```http
?log=laravel.log
```

#### Nivel

```http
?level=error
```

#### Canal

```http
?channel=local
```

#### Fecha

Usa `Y-m-d` para comparar el inicio de la marca de tiempo del registro.

```http
?date=2026-06-12
```

#### Con excepción

Usa `1` para los registros con excepción, `0` para los que no tienen excepción u omite el parámetro para incluir ambos.

```http
?has_exception=1
```

### Limpiar log

```http
DELETE /logs/clear
```

La ruta `log.clear` utiliza `middleware_clear`. Envía el nombre obligatorio del archivo en el cuerpo de la solicitud. Con el middleware `web` predeterminado, incluye la cookie de sesión y un token CSRF válido incluso en modo API.

```json
{
    "log": "laravel.log"
}
```

La limpieza vacía de forma irreversible el archivo seleccionado y lo conserva en su ubicación. Con `ui = api`, la ruta establece `Accept: application/json` antes de la autenticación y la validación, incluso si el cliente omite la cabecera.

| Estado HTTP | Resultado en modo API |
| --- | --- |
| `204 No Content` | Archivo vaciado, sin cuerpo, redirección, cabecera `Location` ni mensaje de estado en sesión. |
| `401` | Falló la autenticación. Laravel devuelve un error en JSON. |
| `403` | Acceso denegado, limpieza deshabilitada o nombre validado ausente de `clearable_logs`. |
| `422` | Error de validación en JSON. Falta el campo `log` o el nombre no figura en la lista de archivos detectados, por ejemplo cuando el archivo no existe. |
| `500` | El archivo no tiene permisos de escritura o la escritura falló. |

Tras una limpieza satisfactoria, Blade e Inertia redirigen a `log.index` y guardan un mensaje en la clave de sesión `status`. Si falla la validación de un formulario Blade convencional, Laravel redirige a la página anterior con los errores en sesión.

## Arquitectura

| Componente | Responsabilidad |
| --- | --- |
| `LogViewerServiceProvider` | Registra servicios, configuración, rutas, vistas y recursos publicables. |
| `LogViewerController` | Orquesta las peticiones HTTP, las acciones y las respuestas. |
| `FilterLogsRequest`, `ClearLogRequest` | Validan filtros y nombres de archivo antes de invocar las acciones. |
| `LogFilters`, `LogEntry` | Transportan los filtros seleccionados y los datos de cada registro como DTOs. |
| `ReadLogsAction` | Lee el archivo seleccionado y aplica los filtros en memoria. |
| `ClearLogAction` | Comprueba las reglas de limpieza y vacía el archivo. |
| `LogFileService` | Lista los archivos, obtiene sus metadatos y construye las rutas. |
| `LogParserService` | Separa registros multilínea y extrae mensajes, contexto JSON y excepciones. |
| `RendererFactory` | Selecciona `BladeRenderer`, `InertiaRenderer` o `ApiRenderer` según la interfaz configurada. |

## Pruebas del paquete

Desde la raíz del repositorio, por ejemplo con PHP 8.3 y Laravel 13, instala las dependencias de desarrollo y ejecuta PHPUnit.

```bash
composer install
php vendor/bin/phpunit tests
```

Las pruebas usan un directorio temporal por caso y caché en memoria. Comprueban la lectura, los filtros, las tres interfaces, los permisos y la limpieza sin utilizar los logs de la aplicación.

## Seguridad

- Restringe ambas rutas a usuarios de confianza. El middleware `auth` predeterminado exige iniciar sesión. Agrega reglas de autorización para limitar el acceso por rol o permiso. Los registros incluyen el texto completo del log y pueden exponer datos sensibles.
- Indica un nombre como `laravel.log`, sin punto inicial, directorio, prefijo de unidad, dos puntos ni caracteres de control. `LogFileService::path()` puede devolver una ruta para un nombre válido antes de que exista el archivo. Esa ruta no concede acceso. Ambas rutas HTTP validan los nombres explícitos contra la lista actual. La lectura directa de un archivo inexistente devuelve una lista vacía y la limpieza nunca lo crea.
- Si el directorio falta o no se puede leer, la lista de archivos queda vacía. Si un log desaparece o lo sustituye otro archivo regular en la misma ruta durante la apertura, el visor descarta esa lectura. Actualiza la página para leer el archivo actual. La limpieza se detiene si el archivo cambia durante la apertura. Los demás fallos de entrada y salida y los cambios inesperados de identidad siguen generando errores.
- El directorio `storage/logs` puede apuntar a otro volumen. Los enlaces simbólicos internos deben resolver a un archivo regular `.log` dentro del mismo directorio real. Se excluyen enlaces rotos, destinos externos, directorios y archivos con varios enlaces físicos. Estos últimos pueden tener otro nombre fuera del directorio autorizado.
- La limpieza requiere permisos de lectura y escritura. El servicio abre el archivo existente sin truncarlo, compara el dispositivo y el inodo del descriptor abierto con los del archivo en disco y luego trunca ese descriptor. Mantén bajo control de confianza el directorio, sus padres y los enlaces. PHP no permite resolver y abrir la ruta de forma atómica en todas las plataformas y el visor excluye archivos si el sistema de archivos informa un inodo igual a cero.
- El analizador carga el archivo completo en memoria antes de filtrar. Rota los logs grandes para limitar el consumo de memoria.
- Solo los trabajos de CI de Laravel 10 y 11 permiten identificadores concretos de avisos de `laravel/framework` durante la resolución de dependencias. Laravel 10 también requiere excepciones para `nesbot/carbon`. Estos avisos siguen visibles en la auditoría. Superar las pruebas no demuestra que estas versiones estén libres de vulnerabilidades. Usa preferentemente una [versión con soporte de seguridad](https://laravel.com/docs/13.x/releases#support-policy).
- Comunica posibles vulnerabilidades en privado al [autor del paquete](mailto:devvillegas@proton.me). Elimina las credenciales y los datos sensibles de los ejemplos.

## Hoja de ruta

Las características previstas incluyen paginación, búsqueda por texto, descarga de logs, detección automática de canales, soporte mejorado para logs rotados, estadísticas por nivel, visualización enriquecida del contexto JSON y exportación de registros. Estas funciones quedan fuera del alcance de v1.1.1.

## Historial de cambios

[Historial de versiones](CHANGELOG.es.md)

## Licencia

[MIT](LICENSE)
