# Laravel Log Viewer — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## [1.1.2] - 2026-12-17

### Correcciones

- `LogFileService::path()` conserva la posibilidad de construir una ruta para un nombre válido antes de que exista el log.
- El visor devuelve una lista vacía si falta el directorio de logs o no se puede leer y descarta las lecturas interrumpidas por rotación.

### Seguridad

- La lectura y la limpieza vuelven a validar los archivos regulares dentro del directorio real de logs. Los listados obsoletos, los enlaces externos y los enlaces físicos múltiples no autorizan el acceso. La limpieza de enlaces simbólicos internos requiere ambos nombres en `clearable_logs`.
- La limpieza comprueba el archivo abierto antes de truncarlo. Requiere permisos de lectura y escritura y nunca crea archivos inexistentes.
- Las excepciones de CI de Laravel 10 y 11 se limitan a identificadores de avisos concretos. La CI verifica las versiones instaladas y los requisitos de plataforma y falla si se omiten pruebas.

## [1.1.1] - 2026-12-15

### Correcciones

- Se corrigió la limpieza en modo API para devolver HTTP 204 sin cuerpo ni redirección al vaciar el archivo. Los errores de autenticación y validación se solicitan en JSON incluso si el cliente omite la cabecera `Accept`.

## [1.1.0] - 2026-12-15

### Novedades

- Se admite Laravel 13 con PHP 8.3 o superior y se mantiene la compatibilidad con Laravel 10, 11 y 12.
- Se agregaron pruebas con archivos temporales para lectura, filtros, registros multilínea, listado, validación de rutas de archivo, autorización y limpieza.
- GitHub Actions ejecuta PHPUnit con las combinaciones de Laravel y PHP indicadas en el [README](README.es.md#requisitos-y-compatibilidad).

### Correcciones

- Se corrigieron el comando de instalación y el enlace a las pruebas.

## [1.0.0] - 2026-06-13

### Novedades

- Compatibilidad con Laravel 10, 11 y 12 y descubrimiento automático del paquete.
- Visualización con Blade, Inertia y API.
- Lectura y selección de múltiples archivos de log.
- Filtros por nivel, canal, fecha y presencia de excepciones.
- Detección de contexto JSON y excepciones.
- Middleware configurable y compatibilidad con Spatie Laravel Permission.
- Limpieza de logs con permisos configurables.
- Publicación de configuración, vistas Blade y componentes Vue/Inertia.

### Seguridad

- Validación de acceso a los archivos de log.
- Lista de archivos autorizados para limpieza.
- Protección de rutas con middleware.
