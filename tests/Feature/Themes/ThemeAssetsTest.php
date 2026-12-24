<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Magna\Themes\ThemeManager;
use Symfony\Component\Filesystem\Filesystem;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->root = storage_path('framework/testing/theme-assets-'.uniqid());
    config(['magna.themes_path' => $this->root]);
    $dir = $this->root.'/acme/site';
    (new Filesystem)->mkdir([$dir.'/assets/css']);
    file_put_contents($dir.'/theme.json', json_encode(['name' => 'acme/site', 'version' => '1.0.0']));
    file_put_contents($dir.'/assets/css/site.css', 'body{color:red}');
    file_put_contents($dir.'/secret.php', '<?php echo 1;');
    file_put_contents($this->root.'/acme/outside.css', 'x{}');
});

afterEach(function (): void {
    (new Filesystem)->remove($this->root);
});

it('serves a theme stylesheet with immutable cache headers', function (): void {
    $response = $this->get('/theme-assets/acme/site/assets/css/site.css');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('text/css');
    expect($response->headers->get('Cache-Control'))->toContain('max-age=31536000')->toContain('immutable')->toContain('public');
    expect($response->headers->getCookies())->toBe([]);
});

it('404s for unknown themes, missing files and non-whitelisted extensions', function (): void {
    $this->get('/theme-assets/acme/nope/assets/css/site.css')->assertNotFound();
    $this->get('/theme-assets/acme/site/assets/css/missing.css')->assertNotFound();
    $this->get('/theme-assets/acme/site/secret.php')->assertNotFound();
    $this->get('/theme-assets/acme/site/theme.json')->assertNotFound();
});

it('refuses path traversal out of the theme directory', function (): void {
    $this->get('/theme-assets/acme/site/%2e%2e/outside.css')->assertNotFound();
    $this->get('/theme-assets/acme/site/assets/../../outside.css')->assertNotFound();
    $this->get('/theme-assets/acme/site/assets%2f..%2f..%2foutside.css')->assertNotFound();
});

it('builds a content-hashed url for the active theme', function (): void {
    app(ThemeManager::class)->activate('acme/site');

    $url = magna_theme_asset('assets/css/site.css');
    $hash = substr(md5('body{color:red}'), 0, 12);

    expect($url)->toBe('/theme-assets/acme/site/assets/css/site.css?v='.$hash);

    file_put_contents($this->root.'/acme/site/assets/css/site.css', 'body{color:blue}');
    expect(magna_theme_asset('assets/css/site.css'))->not->toBe($url);
});

it('is detectable by name', function (): void {
    expect(Route::has('magna.theme-assets'))->toBeTrue();
});
