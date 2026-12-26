<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Magna\MagnaServiceProvider;
use Tests\TestCase;

uses(TestCase::class);

/**
 * magna:plugin:make writes into the app's base path (and edits its
 * composer.json), so run it against a throwaway base path.
 */
beforeEach(function (): void {
    $this->originalBasePath = base_path();
    $this->scratch = sys_get_temp_dir().'/magna-plugin-make-'.bin2hex(random_bytes(4));
    mkdir($this->scratch, 0755, true);
    file_put_contents($this->scratch.'/composer.json', "{}\n");
    app()->setBasePath($this->scratch);
});

afterEach(function (): void {
    app()->setBasePath($this->originalBasePath);

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($this->scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($this->scratch);
});

it('scaffolds a manifest test that asserts the running core version', function (): void {
    expect(Artisan::call('magna:plugin:make', ['name' => 'acme/dating']))->toBe(0);

    $stub = (string) file_get_contents($this->scratch.'/plugins-dev/acme/dating/tests/ManifestTest.php');

    expect($stub)->toContain("isCompatibleWith('".MagnaServiceProvider::VERSION."')")
        ->and($stub)->not->toContain("isCompatibleWith('1.0.0')");
});

it('scaffolds a compat.magna constraint the running core satisfies', function (): void {
    Artisan::call('magna:plugin:make', ['name' => 'acme/dating']);

    /** @var array{compat: array{magna: string}} $manifest */
    $manifest = json_decode((string) file_get_contents($this->scratch.'/plugins-dev/acme/dating/magna.json'), true);

    [$major, $minor] = explode('.', MagnaServiceProvider::VERSION);

    expect($manifest['compat']['magna'])->toBe("^{$major}.{$minor}");
});
