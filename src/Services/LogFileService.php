<?php

namespace Ahinest\LogViewer\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Descubre y abre logs locales bajo la raíz real de storage/logs.
 * El listado es informativo. Cada operación vuelve a comprobar el archivo.
 */
class LogFileService
{
    /** @return array<int, string> Nombres válidos en el momento de la consulta. */
    public function allowed(): array
    {
        return array_column($this->all(), 'name');
    }

    /**
     * Lista archivos regulares y coloca primero el configurado por defecto.
     *
     * @return array<int, array{name: string, size: int, size_human: string, modified_at: string}>
     */
    public function all(): array
    {
        $default = config('logviewer.default_log');
        $directory = storage_path('logs');
        $logs = [];

        clearstatcache(true);
        if (!is_dir($directory) || !is_readable($directory)) {
            return [];
        }

        try {
            $names = scandir($directory);
        } catch (\ErrorException $error) {
            clearstatcache(true);
            if (!is_dir($directory) || !is_readable($directory)) {
                return [];
            }
            throw new RuntimeException('No se pudo listar el directorio de logs.', 0, $error);
        }
        if ($names === false) {
            throw new RuntimeException('No se pudo listar el directorio de logs.');
        }

        foreach ($names as $name) {
            $file = $this->resolve($name);
            if ($file === null) {
                continue;
            }

            $logs[] = [
                'name' => $name,
                'size' => $file['size'],
                'size_human' => $this->formatBytes($file['size']),
                'modified_at' => date('Y-m-d H:i:s', $file['mtime']),
            ];
        }

        return collect($logs)
            ->sortByDesc(fn ($file) => $file['name'] === $default)
            ->values()
            ->all();
    }

    public function exists(string $file): bool
    {
        return $this->resolve($file) !== null;
    }

    /**
     * Construye la ruta incluso antes de que exista el log. La ruta no autoriza
     * la apertura. Los destinos existentes deben superar la validación.
     *
     * @throws InvalidArgumentException Si el nombre no identifica un log permitido.
     */
    public function path(string $file): string
    {
        $path = storage_path('logs/' . $file);
        if (!$this->validName($file) || (!$this->missing($path) && !$this->exists($file))) {
            throw new InvalidArgumentException('Archivo de log no válido.');
        }

        return $path;
    }

    /** Un enlace roto sigue siendo una entrada de directorio y debe rechazarse. */
    private function missing(string $path): bool
    {
        clearstatcache(true);
        return !file_exists($path) && !is_link($path);
    }

    /**
     * Lee una ruta absoluta del visor. Un archivo ausente o inválido no aporta registros.
     */
    public function read(string $path): string
    {
        $name = basename($path);
        $directory = storage_path('logs');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = str_replace('/', '\\', $path);
            $directory = str_replace('/', '\\', $directory);
        }

        $suffix = DIRECTORY_SEPARATOR . $name;
        if ($path !== $directory . $suffix) {
            clearstatcache(true);
            $root = realpath($directory);
            if ($root === false || $path !== $root . $suffix) {
                return '';
            }
        }

        $stream = $this->open($name, false);
        if ($stream === null) {
            return '';
        }

        try {
            $content = stream_get_contents($stream);
            if ($content === false) {
                throw new RuntimeException('No se pudo leer el log.');
            }

            return $content;
        } finally {
            fclose($stream);
        }
    }

    /**
     * Vacía el descriptor comprobado sin crear archivos ni reabrir la ruta.
     *
     * @throws RuntimeException Si el archivo desaparece o no se puede abrir.
     */
    public function clear(string $file): bool
    {
        $stream = $this->open($file, true);
        if ($stream === null) {
            throw new RuntimeException('El log no está disponible para limpieza.');
        }

        try {
            return ftruncate($stream, 0);
        } finally {
            fclose($stream);
        }
    }

    /**
     * La raíz puede ser un enlace a otro volumen. Los destinos deben quedar dentro
     * de ella. Los enlaces físicos múltiples carecen de un destino único verificable.
     *
     * @return array{path: string, target: string, identity: array{int, int}, size: int, mtime: int}|null
     */
    private function resolve(string $name): ?array
    {
        if (!$this->validName($name)) {
            return null;
        }

        clearstatcache(true);
        $root = realpath(storage_path('logs'));
        if ($root === false || !is_dir($root)) {
            return null;
        }

        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $path = realpath($prefix . $name);
        if ($path === false || !str_starts_with($path, $prefix) || !$this->validName(basename($path))) {
            return null;
        }

        // En Windows realpath puede expandir un solo nivel de enlaces de directorio.
        // Si un destino interno aún atraviesa una unión, no se puede asumir su ubicación.
        if (PHP_OS_FAMILY === 'Windows' && realpath(dirname($path)) !== dirname($path)) {
            return null;
        }

        try {
            $stat = lstat($path);
        } catch (\ErrorException $error) {
            if ($this->missing($path)) {
                return null;
            }
            throw new RuntimeException('No se pudo comprobar el log.', 0, $error);
        }
        if ($stat === false || !$this->regularFile($stat)) {
            return null;
        }

        return [
            'path' => $path,
            'target' => substr($path, strlen($prefix)),
            'identity' => [$stat['dev'], $stat['ino']],
            'size' => $stat['size'],
            'mtime' => $stat['mtime'],
        ];
    }

    private function validName(string $name): bool
    {
        return !str_starts_with($name, '.')
            && str_ends_with($name, '.log')
            && preg_match('~[\\\\/:\x00-\x1f\x7f]~', $name) === 0;
    }

    private function regularFile(array $stat): bool
    {
        return ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1 && $stat['ino'] !== 0;
    }

    /**
     * El modo r+b exige un archivo existente y no lo trunca al abrirlo.
     * Se compara la identidad antes y después de abrir, y se opera sobre el
     * mismo descriptor. PHP no ofrece una apertura relativa atómica portable.
     *
     * @return resource|null
     */
    private function open(string $name, bool $clear)
    {
        $file = $this->resolve($name);
        if ($file === null) {
            return null;
        }

        if ($clear) {
            $allowed = config('logviewer.clearable_logs', []);
            abort_unless(
                config('logviewer.allow_clear')
                && in_array($name, $allowed, true)
                && in_array($file['target'], $allowed, true),
                403
            );
        }

        $failure = null;
        try {
            $stream = $this->openStream($file['path'], $clear ? 'r+b' : 'rb');
        } catch (\ErrorException $error) {
            $stream = false;
            $failure = $error;
        }
        if ($stream === false) {
            if (!$clear && $this->rotated($name, $file, $this->resolve($name))) {
                return null;
            }
            throw new RuntimeException('No se pudo abrir el log.', 0, $failure);
        }

        try {
            $current = $this->resolve($name);
            $opened = fstat($stream);
            if (
                $current !== null
                && $opened !== false
                && $this->regularFile($opened)
                && $file['path'] === $current['path']
                && $file['target'] === $current['target']
                && $file['identity'] === $current['identity']
                && $file['identity'] === [$opened['dev'], $opened['ino']]
            ) {
                return $stream;
            }
        } catch (\Throwable $error) {
            fclose($stream);
            throw $error;
        }

        fclose($stream);
        if (
            !$clear && $opened !== false
            && in_array([$opened['dev'], $opened['ino']], [$file['identity'], $current['identity'] ?? null], true)
            && $this->rotated($name, $file, $current)
        ) {
            return null;
        }
        throw new RuntimeException('El log cambió durante la apertura.');
    }

    /**
     * Una rotación puede dejar el nombre libre o sustituir el archivo por otro
     * regular en la misma ruta. Descartar la lectura, sin seguir otro destino.
     */
    private function rotated(string $name, array $file, ?array $current): bool
    {
        if ($current === null) {
            return $this->missing(storage_path('logs/' . $name));
        }

        return $current['path'] === $file['path']
            && $current['target'] === $file['target']
            && $current['identity'] !== $file['identity'];
    }

    /** @return resource|false Descriptor pendiente de verificar antes de usarlo. */
    protected function openStream(string $path, string $mode)
    {
        return fopen($path, $mode);
    }

    /**
     * Convierte una cantidad de bytes a un formato
     * legible para humanos.
     *
     * Ejemplos:
     *
     * 1024 => 1 KB
     * 1048576 => 1 MB
     * 1073741824 => 1 GB
     *
     * @param int $bytes
     * @param int $precision
     *
     * @return string
     */
    protected function formatBytes(
        int $bytes,
        int $precision = 2
    ): string {

        $units = [
            'B',
            'KB',
            'MB',
            'GB',
            'TB',
        ];

        $bytes = max($bytes, 0);

        $pow = floor(
            ($bytes
                ? log($bytes)
                : 0
            ) / log(1024)
        );

        $pow = min(
            $pow,
            count($units) - 1
        );

        $bytes /= pow(
            1024,
            $pow
        );

        return round(
            $bytes,
            $precision
        ) . ' ' . $units[$pow];
    }
}
