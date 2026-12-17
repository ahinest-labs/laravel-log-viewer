<?php

namespace Tests;

use Ahinest\LogViewer\Actions\ClearLogAction;
use Ahinest\LogViewer\Actions\ReadLogsAction;
use Ahinest\LogViewer\DTOs\LogFilters;
use Ahinest\LogViewer\LogViewerServiceProvider;
use Ahinest\LogViewer\Services\LogFileService;
use Ahinest\LogViewer\Services\LogParserService;
use Illuminate\Auth\GenericUser;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Gate;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class LogViewerTest extends TestCase
{
    private const SAMPLE = '[2026-06-12 09:00:00] local.INFO: Inicio';

    protected function getPackageProviders($app): array
    {
        return [LogViewerServiceProvider::class, InertiaServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $storage = sys_get_temp_dir().'/logviewer-'.bin2hex(random_bytes(12));
        mkdir($storage.'/logs', 0700, true);
        $this->app->useStoragePath($storage);
        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($storage));

        config([
            'app.key' => str_repeat('a', 32),
            'cache.default' => 'array',
            'session.driver' => 'array',
            'logviewer.ui' => 'api',
        ]);
        file_put_contents(storage_path('logs/laravel.log'), self::SAMPLE);
    }

    public function test_reads_multiline_entries_and_preserves_the_original_block(): void
    {
        $block = "[2026-06-12 10:00:00] stack.ERROR:\r\nFallo\r\n{\"exception\":\"Error\"}\r\n#0 origen";
        file_put_contents(storage_path('logs/laravel.log'), $block."\r\n".self::SAMPLE);

        $logs = app(ReadLogsAction::class)->handle(new LogFilters());

        $this->assertCount(2, $logs);
        $this->assertSame([
            'date' => '2026-06-12 10:00:00',
            'channel' => 'stack',
            'level' => 'error',
            'message' => 'Fallo',
            'context' => ['exception' => 'Error'],
            'hasException' => true,
            'fullText' => $block,
        ], $logs[0]);
        $this->assertSame('Inicio', $logs[1]['message']);
        $this->assertFalse($logs[1]['hasException']);
    }

    public function test_missing_and_empty_files_return_no_entries(): void
    {
        $reader = app(ReadLogsAction::class);
        $this->assertSame([], $reader->handle(new LogFilters(log: 'absent.log')));
        touch(storage_path('logs/empty.log'));
        $this->assertSame([], $reader->handle(new LogFilters(log: 'empty.log')));
    }

    public function test_path_preserves_valid_missing_names_without_authorizing_access(): void
    {
        $files = app(LogFileService::class);
        $name = 'orders-2026-12-17.log';
        $path = storage_path('logs/'.$name);
        $this->assertSame($path, $files->path($name));
        $this->assertRejectedLog($name);
        $this->assertFileDoesNotExist($path);

        $this->expectException(\InvalidArgumentException::class);
        $files->path('../missing.log');
    }

    public function test_missing_log_directory_gives_an_empty_viewer_without_creating_it(): void
    {
        unlink(storage_path('logs/laravel.log'));
        rmdir(storage_path('logs'));
        $this->assertSame(storage_path('logs/laravel.log'), app(LogFileService::class)->path('laravel.log'));
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->getJson('/logs/log-viewer')->assertOk()->assertJsonPath('logs', [])->assertJsonPath('availableLogs', []);
        $this->assertRejectedLog('laravel.log');
        $this->assertDirectoryDoesNotExist(storage_path('logs'));
    }

    public function test_temporarily_inaccessible_log_directory_recovers_on_the_next_request(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
            $this->markTestSkipped('La prueba requiere permisos POSIX sin privilegios de root.');
        }

        $this->actingAs(new GenericUser(['id' => 1]));
        $directory = storage_path('logs');
        chmod($directory, 0000);
        try {
            $this->getJson('/logs/log-viewer')->assertOk()->assertJsonPath('logs', [])->assertJsonPath('availableLogs', []);
            $this->getJson('/logs/log-viewer?log=laravel.log')->assertUnprocessable();
        } finally {
            chmod($directory, 0700);
        }

        $this->getJson('/logs/log-viewer')->assertOk()->assertJsonPath('logs.0.message', 'Inicio');
    }

    public function test_single_and_daily_drivers_work_with_the_default_viewer_configuration(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        foreach (['single' => 'orders', 'daily' => 'payments'] as $driver => $base) {
            $logger = app('log')->build(['driver' => $driver, 'path' => storage_path("logs/$base.log")]);
            $logger->info("From $driver");
            $logger->getLogger()->close();

            $names = glob(storage_path("logs/$base*.log"));
            $this->assertCount(1, $names);
            $name = basename($names[0]);
            $this->assertMatchesRegularExpression(
                $driver === 'daily' ? '/^payments-\d{4}-\d{2}-\d{2}\.log$/' : '/^orders\.log$/',
                $name
            );
            $this->getJson('/logs/log-viewer?log='.$name.'&level=info')->assertOk()
                ->assertJsonPath('selectedLog', $name)->assertJsonPath('logs.0.message', "From $driver");
        }
    }

    public function test_rotation_during_open_discards_the_snapshot_and_reads_the_next_file(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        $files = $this->rotatingFiles('[2026-12-17 09:00:00] local.INFO: Nuevo');
        $this->app->instance(LogFileService::class, $files);

        $this->getJson('/logs/log-viewer')->assertOk()->assertJsonPath('logs', []);
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log.old')));
        $this->getJson('/logs/log-viewer')->assertOk()->assertJsonPath('logs.0.message', 'Nuevo');
    }

    public function test_rotation_gap_before_open_does_not_create_the_missing_file(): void
    {
        $files = $this->rotatingFiles(null);

        $path = $files->path('laravel.log');
        $this->assertSame('', $files->read($path));
        $this->assertFileDoesNotExist($path);
        $this->assertSame(self::SAMPLE, file_get_contents($path.'.old'));
    }

    public function test_replacement_during_clear_never_truncates_either_file(): void
    {
        $files = $this->rotatingFiles('Conservar');

        config(['logviewer.allow_clear' => true]);
        $this->expectException(\RuntimeException::class);
        try {
            $files->clear('laravel.log');
        } finally {
            $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log.old')));
            $this->assertSame('Conservar', file_get_contents(storage_path('logs/laravel.log')));
        }
    }

    public function test_open_failure_on_an_unchanged_file_is_not_treated_as_rotation(): void
    {
        $files = new class extends LogFileService {
            protected function openStream(string $path, string $mode)
            {
                throw new \ErrorException('Acceso denegado');
            }
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No se pudo abrir el log.');
        $files->read($files->path('laravel.log'));
    }

    /** Simula una única rotación entre la resolución de la ruta y la apertura. */
    private function rotatingFiles(?string $replacement): LogFileService
    {
        return new class ($replacement) extends LogFileService {
            private bool $rotated = false;

            public function __construct(private ?string $replacement)
            {
            }

            protected function openStream(string $path, string $mode)
            {
                if (!$this->rotated) {
                    $this->rotated = true;
                    rename($path, $path.'.old');
                    if ($this->replacement !== null) {
                        file_put_contents($path, $this->replacement);
                    }
                }

                return parent::openStream($path, $mode);
            }
        };
    }

    public function test_lists_only_logs_with_default_first_and_file_metadata(): void
    {
        file_put_contents(storage_path('logs/a.log'), str_repeat('x', 1024));
        touch(storage_path('logs/b.log'));
        touch(storage_path('logs/ignore.txt'));

        $files = app(LogFileService::class);
        $logs = $files->all();
        $this->assertSame(['laravel.log', 'a.log', 'b.log'], array_column($logs, 'name'));
        $this->assertSame(array_column($logs, 'name'), $files->allowed());
        $this->assertSame(1024, $logs[1]['size']);
        $this->assertSame('1 KB', $logs[1]['size_human']);
        $this->assertSame('0 B', $logs[2]['size_human']);
    }

    public static function filters(): array
    {
        return [
            'level' => ['level=error', ['Fallo', 'Otro']],
            'channel' => ['channel=local', ['Inicio', 'Otro']],
            'date' => ['date=2026-06-13', ['Otro']],
            'exception' => ['has_exception=1', ['Fallo']],
            'no exception' => ['has_exception=0', ['Inicio', 'Otro']],
            'combined' => ['level=error&channel=local&date=2026-06-12', []],
        ];
    }

    #[DataProvider('filters')]
    public function test_api_filters_the_selected_file(string $query, array $expected): void
    {
        file_put_contents(storage_path('logs/test.log'), implode("\n", [
            self::SAMPLE,
            '[2026-06-12 10:00:00] stack.ERROR: Fallo',
            '{"exception":"Error"}',
            '[2026-06-13 10:00:00] local.ERROR: Otro',
        ]));

        $response = $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson('/logs/log-viewer?log=test.log&'.$query)
            ->assertOk()
            ->assertJsonPath('selectedLog', 'test.log')
            ->assertJsonPath('currentFilters.log', 'test.log')
            ->assertJsonCount(2, 'availableLogs');

        $this->assertSame($expected, array_column($response->json('logs'), 'message'));
    }

    public function test_blade_renders_the_default_log(): void
    {
        config(['logviewer.ui' => 'blade']);
        $this->actingAs(new GenericUser(['id' => 1]))->get('/logs/log-viewer')
            ->assertOk()->assertViewIs('logviewer::index')->assertSee('Inicio');
    }

    public function test_inertia_receives_the_page_and_props(): void
    {
        config(['logviewer.ui' => 'inertia']);
        $this->actingAs(new GenericUser(['id' => 1]))
            ->get('/logs/log-viewer', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('component', 'LogViewer/Index')
            ->assertJsonPath('props.logs.0.message', 'Inicio')
            ->assertJsonPath('props.selectedLog', 'laravel.log')
            ->assertJsonPath('props.availableLogs.0.name', 'laravel.log')
            ->assertJsonPath('props.currentFilters.level', null);
    }

    public function test_both_routes_require_authentication_by_default(): void
    {
        config(['logviewer.allow_clear' => true]);
        $this->getJson('/logs/log-viewer')->assertUnauthorized();
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])
            ->assertUnauthorized()->assertHeaderMissing('Location');
        $this->delete('/logs/clear', ['log' => 'laravel.log'])
            ->assertUnauthorized()->assertHeaderMissing('Location');
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    protected function restrictClearing($app): void
    {
        $app['config']->set('logviewer.middleware_clear', ['web', 'auth', 'can:clear-logs']);
    }

    #[DefineEnvironment('restrictClearing')]
    public function test_clear_middleware_can_deny_an_authenticated_reader(): void
    {
        config(['logviewer.allow_clear' => true]);
        Gate::define('clear-logs', fn () => false);
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->getJson('/logs/log-viewer')->assertOk();
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])
            ->assertForbidden()->assertHeaderMissing('Location');
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_requests_reject_traversal_for_reading_and_clearing(): void
    {
        file_put_contents(storage_path('outside.log'), 'Privado');
        $this->actingAs(new GenericUser(['id' => 1]));
        config(['logviewer.allow_clear' => true]);
        foreach (['../outside.log', '..\\outside.log', storage_path('outside.log')] as $path) {
            $this->getJson('/logs/log-viewer?log='.rawurlencode($path))
                ->assertUnprocessable()->assertJsonValidationErrors('log');
            $this->deleteJson('/logs/clear', ['log' => $path])
                ->assertUnprocessable()->assertJsonValidationErrors('log');
        }
        $this->assertSame('Privado', file_get_contents(storage_path('outside.log')));
    }

    public function test_clearing_requires_explicit_enablement_and_an_allowed_file(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])
            ->assertForbidden()->assertHeaderMissing('Location');
        config(['logviewer.allow_clear' => true, 'logviewer.clearable_logs' => []]);
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])
            ->assertForbidden()->assertHeaderMissing('Location');
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public static function webInterfaces(): array
    {
        return [['blade'], ['inertia']];
    }

    #[DataProvider('webInterfaces')]
    public function test_web_clear_redirects_with_the_status_message(string $ui): void
    {
        file_put_contents(storage_path('logs/other.log'), 'Conservar');
        config(['logviewer.ui' => $ui, 'logviewer.allow_clear' => true]);
        $this->actingAs(new GenericUser(['id' => 1]))
            ->delete('/logs/clear', ['log' => 'laravel.log'])
            ->assertRedirect(route('log.index'))
            ->assertSessionHas('status', 'Log limpiado correctamente.');
        $this->assertSame('', file_get_contents(storage_path('logs/laravel.log')));
        $this->assertSame('Conservar', file_get_contents(storage_path('logs/other.log')));
    }

    public function test_web_clear_keeps_validation_errors_in_the_session(): void
    {
        config(['logviewer.ui' => 'blade', 'logviewer.allow_clear' => true]);
        $this->actingAs(new GenericUser(['id' => 1]))
            ->from('/logs/log-viewer')
            ->delete('/logs/clear', ['log' => 'missing.log'])
            ->assertRedirect('/logs/log-viewer')->assertSessionHasErrors('log');
    }

    public function test_api_clear_returns_no_content_without_redirecting(): void
    {
        config(['logviewer.allow_clear' => true]);
        $this->actingAs(new GenericUser(['id' => 1]))
            ->deleteJson('/logs/clear', ['log' => 'laravel.log'])
            ->assertNoContent()
            ->assertHeaderMissing('Location')
            ->assertSessionMissing('status');
        $this->assertSame('', file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_api_clear_respects_custom_names_without_a_json_accept_header(): void
    {
        $name = 'payments-2026-12-15.log';
        file_put_contents(storage_path('logs/'.$name), self::SAMPLE);
        config(['logviewer.allow_clear' => true, 'logviewer.clearable_logs' => [$name]]);
        $this->actingAs(new GenericUser(['id' => 1]));

        $this->delete('/logs/clear', ['log' => 'laravel.log'])
            ->assertForbidden()->assertHeaderMissing('Location');
        $this->delete('/logs/clear', ['log' => $name])
            ->assertNoContent()->assertHeaderMissing('Location');

        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
        $this->assertSame('', file_get_contents(storage_path('logs/'.$name)));
        $this->getJson('/logs/log-viewer?log='.$name)->assertOk()
            ->assertJsonPath('logs', [])
            ->assertJsonPath('selectedLog', $name)
            ->assertJsonPath('currentFilters.log', $name)
            ->assertJsonCount(2, 'availableLogs');
    }

    public function test_api_clear_rejects_a_missing_file_without_redirecting(): void
    {
        config(['logviewer.allow_clear' => true, 'logviewer.clearable_logs' => ['missing.log']]);
        $this->actingAs(new GenericUser(['id' => 1]))
            ->delete('/logs/clear', ['log' => 'missing.log'])
            ->assertUnprocessable()->assertJsonValidationErrors('log')->assertHeaderMissing('Location');
        $this->assertFileDoesNotExist(storage_path('logs/missing.log'));
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_api_clear_does_not_report_success_when_the_write_fails(): void
    {
        config(['logviewer.allow_clear' => true]);
        $action = $this->createStub(ClearLogAction::class);
        $action->method('handle')->willReturn(false);
        $this->app->instance(ClearLogAction::class, $action);

        $this->actingAs(new GenericUser(['id' => 1]))
            ->deleteJson('/logs/clear', ['log' => 'laravel.log'])
            ->assertStatus(500)->assertHeaderMissing('Location');
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_direct_calls_reject_paths_and_invalid_names_even_if_configured(): void
    {
        $external = storage_path('outside.log');
        file_put_contents($external, self::SAMPLE);
        $this->assertSame([], app(LogParserService::class)->parse($external));

        $names = [
            '../outside.log', '..\\outside.log', $external, 'C:\\private.log', 'dir/name.log',
            'file:stream.log', "bad\0.log", 'bad.txt', '.log', '.private.log', '',
        ];
        foreach ($names as $name) {
            $this->assertFalse(app(LogFileService::class)->exists($name));
            $this->assertSame([], app(ReadLogsAction::class)->handle(new LogFilters(log: $name)));
            $this->assertCannotClear($name);
        }

        config(['logviewer.default_log' => '../outside.log']);
        $this->assertSame([], app(ReadLogsAction::class)->handle(new LogFilters()));
        $this->assertSame(self::SAMPLE, file_get_contents($external));
    }

    public function test_non_string_log_names_fail_validation_without_clearing(): void
    {
        config(['logviewer.allow_clear' => true]);
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->getJson('/logs/log-viewer?log[]=laravel.log')
            ->assertUnprocessable()->assertJsonValidationErrors('log');
        $this->deleteJson('/logs/clear', ['log' => ['laravel.log']])
            ->assertUnprocessable()->assertJsonValidationErrors('log');
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_directory_and_deleted_log_are_rejected_after_listing(): void
    {
        $files = app(LogFileService::class);
        $this->assertSame(['laravel.log'], $files->allowed());
        cache()->put('logviewer.allowed_logs', ['laravel.log', 'directory.log'], 60);
        unlink(storage_path('logs/laravel.log'));
        mkdir(storage_path('logs/directory.log'));

        $this->assertSame([], $files->all());
        $this->assertRejectedLog('directory.log');
        $this->assertRejectedLog('laravel.log');
        $this->assertFileDoesNotExist(storage_path('logs/laravel.log'));
        $this->assertDirectoryExists(storage_path('logs/directory.log'));
    }

    public function test_daily_log_can_be_read_and_cleared_without_changing_other_files(): void
    {
        $name = 'payments-2026-12-15.log';
        file_put_contents(storage_path('logs/'.$name), self::SAMPLE);
        config([
            'logviewer.default_log' => $name,
            'logviewer.allow_clear' => true,
            'logviewer.clearable_logs' => [$name],
        ]);

        $this->assertSame('Inicio', app(ReadLogsAction::class)->handle(new LogFilters())[0]['message']);
        $this->assertTrue(app(ClearLogAction::class)->handle($name));
        $this->assertSame('', file_get_contents(storage_path('logs/'.$name)));
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_cached_filename_replaced_by_an_external_link_is_rejected(): void
    {
        $files = app(LogFileService::class);
        $path = $files->path('laravel.log');
        $this->assertSame(['laravel.log'], $files->allowed());
        cache()->put('logviewer.allowed_logs', ['laravel.log'], 60);
        mkdir(storage_path('logs-other'));
        $external = storage_path('logs-other/private.log');
        file_put_contents($external, self::SAMPLE);
        unlink($path);
        $this->makeSymlink($external, $path);

        $this->assertRejectedLog('laravel.log');
        $this->assertSame([], app(LogParserService::class)->parse($path));
        $this->assertSame(self::SAMPLE, file_get_contents($external));
    }

    public function test_broken_symlink_is_not_listed_or_created_by_clearing(): void
    {
        $target = storage_path('logs/gone.log');
        touch($target);
        $this->makeSymlink($target, storage_path('logs/link.log'));
        unlink($target);

        $this->assertRejectedLog('link.log');
        $this->assertFileDoesNotExist($target);
        $this->expectException(\InvalidArgumentException::class);
        app(LogFileService::class)->path('link.log');
    }

    public function test_link_to_a_non_log_inside_the_directory_is_rejected(): void
    {
        $target = storage_path('logs/private.txt');
        file_put_contents($target, self::SAMPLE);
        $this->makeSymlink($target, storage_path('logs/alias.log'));
        $this->assertRejectedLog('alias.log');
        $this->assertSame(self::SAMPLE, file_get_contents($target));
    }

    public function test_internal_link_requires_permission_for_its_current_target(): void
    {
        $link = storage_path('logs/alias.log');
        $this->makeSymlink(storage_path('logs/laravel.log'), $link);
        $this->assertContains('alias.log', app(LogFileService::class)->allowed());
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->getJson('/logs/log-viewer?log=alias.log')->assertOk()->assertJsonPath('logs.0.message', 'Inicio');
        config(['logviewer.allow_clear' => true, 'logviewer.clearable_logs' => ['alias.log', 'laravel.log']]);
        $this->deleteJson('/logs/clear', ['log' => 'alias.log'])->assertNoContent();

        $other = storage_path('logs/other.log');
        file_put_contents($other, self::SAMPLE);
        unlink($link);
        $this->makeSymlink($other, $link);
        $this->deleteJson('/logs/clear', ['log' => 'alias.log'])->assertForbidden();
        $this->assertSame(self::SAMPLE, file_get_contents($other));
        $this->assertSame('', file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_storage_logs_may_be_a_link_to_another_volume(): void
    {
        $directory = storage_path('logs');
        $parent = is_dir('/dev/shm') && is_writable('/dev/shm') ? '/dev/shm' : sys_get_temp_dir();
        $target = $parent.'/logviewer-volume-'.bin2hex(random_bytes(12));
        mkdir($target, 0700);
        rename($directory, storage_path('original'));
        try {
            $this->makeSymlink($target, $directory);
            file_put_contents($target.'/laravel.log', self::SAMPLE);
            $this->assertSame(['laravel.log'], app(LogFileService::class)->allowed());
            $this->assertCount(1, app(LogParserService::class)->parse($target.'/laravel.log'));
            $this->assertSame('Inicio', app(ReadLogsAction::class)->handle(new LogFilters())[0]['message']);
            config(['logviewer.allow_clear' => true]);
            $this->assertTrue(app(ClearLogAction::class)->handle('laravel.log'));
            $this->assertSame('', file_get_contents($target.'/laravel.log'));
            $this->assertSame(self::SAMPLE, file_get_contents(storage_path('original/laravel.log')));
        } finally {
            if (is_link($directory)) {
                if (PHP_OS_FAMILY === 'Windows') {
                    rmdir($directory);
                } else {
                    unlink($directory);
                }
            }
            (new Filesystem)->deleteDirectory($target);
        }
    }

    public function test_multiple_hard_links_cannot_expose_an_external_log(): void
    {
        $external = storage_path('outside.log');
        file_put_contents($external, self::SAMPLE);
        $this->assertTrue(link($external, storage_path('logs/link.log')));
        $this->assertRejectedLog('link.log');
        $this->assertSame(self::SAMPLE, file_get_contents($external));
    }

    private function assertRejectedLog(string $name): void
    {
        $this->assertNotContains($name, app(LogFileService::class)->allowed());
        $this->assertSame([], app(ReadLogsAction::class)->handle(new LogFilters(log: $name)));
        $this->assertCannotClear($name);
        $this->actingAs(new GenericUser(['id' => 1]));
        $this->getJson('/logs/log-viewer?log='.rawurlencode($name))
            ->assertUnprocessable()->assertJsonValidationErrors('log');
        $this->delete('/logs/clear', ['log' => $name])
            ->assertUnprocessable()->assertJsonValidationErrors('log')->assertHeaderMissing('Location');
    }

    private function assertCannotClear(string $name): void
    {
        config(['logviewer.allow_clear' => true, 'logviewer.clearable_logs' => [$name]]);
        try {
            app(ClearLogAction::class)->handle($name);
            $this->fail('Se aceptó un archivo no válido para limpieza.');
        } catch (\RuntimeException $error) {
            $this->assertSame('El log no está disponible para limpieza.', $error->getMessage());
        }
    }

    private function makeSymlink(string $target, string $link): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (!@symlink($target, $link)) {
                $this->markTestSkipped('Windows no permitió crear el enlace simbólico temporal.');
            }
            return;
        }

        $this->assertTrue(symlink($target, $link));
    }
}
