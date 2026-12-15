<?php

namespace Tests;

use Ahinest\LogViewer\Actions\ReadLogsAction;
use Ahinest\LogViewer\DTOs\LogFilters;
use Ahinest\LogViewer\LogViewerServiceProvider;
use Ahinest\LogViewer\Services\LogFileService;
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
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])->assertUnauthorized();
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
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])->assertForbidden();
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
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])->assertForbidden();
        config(['logviewer.allow_clear' => true, 'logviewer.clearable_logs' => []]);
        $this->deleteJson('/logs/clear', ['log' => 'laravel.log'])->assertForbidden();
        $this->assertSame(self::SAMPLE, file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_clearing_truncates_only_the_authorized_file(): void
    {
        file_put_contents(storage_path('logs/other.log'), 'Conservar');
        config(['logviewer.allow_clear' => true]);
        $this->actingAs(new GenericUser(['id' => 1]))
            ->delete('/logs/clear', ['log' => 'laravel.log'])
            ->assertRedirect(route('log.index'))
            ->assertSessionHas('status', 'Log limpiado correctamente.');
        $this->assertSame('', file_get_contents(storage_path('logs/laravel.log')));
        $this->assertSame('Conservar', file_get_contents(storage_path('logs/other.log')));
    }
}
