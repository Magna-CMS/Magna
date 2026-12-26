<?php

declare(strict_types=1);

use Magna\Updater\RootForwarderRepair;
use Magna\Updater\UpdatePaths;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The forwarder a site already has. No update swaps the file, so this is the
 * only way a correction reaches an installed site, and it must take nothing
 * else in the file with it.
 */
const DENYING_HTACCESS = 'RewriteRule ^(app|bootstrap|config|database|lang|resources|routes|schemas|src|storage|tests|vendor)(/|$) - [F,L]';
const DENYING_WEB_CONFIG = '<match url="^(app|bootstrap|config|database|lang|resources|routes|schemas|src|storage|tests|vendor|\.env|\.git)(/|$)" />';

function forwarderSite(): UpdatePaths
{
    $base = sys_get_temp_dir().'/magna-forwarder-repair-'.bin2hex(random_bytes(6));
    mkdir($base.'/storage', 0777, true);

    return new UpdatePaths($base, $base.'/storage');
}

function repairForwarder(UpdatePaths $paths): array
{
    return (new RootForwarderRepair(new Filesystem, $paths))->repair();
}

afterEach(function (): void {
    foreach (glob(sys_get_temp_dir().'/magna-forwarder-repair-*') ?: [] as $site) {
        (new Filesystem)->remove($site);
    }
});

it('takes storage off the deny list and leaves the operator\'s own rules', function (): void {
    $paths = forwarderSite();
    file_put_contents($paths->base('.htaccess'), "# BEGIN host rules\nHeader set X-Host yes\r\n# END host rules\n    ".DENYING_HTACCESS."\n    RewriteRule ^(.*)$ public/$1 [L]\n");

    expect(repairForwarder($paths))->toBe(['repaired' => ['.htaccess'], 'failed' => []]);

    $contents = (string) file_get_contents($paths->base('.htaccess'));

    expect($contents)->toBe("# BEGIN host rules\nHeader set X-Host yes\r\n# END host rules\n    RewriteRule ^(app|bootstrap|config|database|lang|resources|routes|schemas|src|tests|vendor)(/|$) - [F,L]\n    RewriteRule ^(.*)$ public/$1 [L]\n");
});

it('corrects web.config the same way', function (): void {
    $paths = forwarderSite();
    file_put_contents($paths->base('web.config'), "<rule>\n    ".DENYING_WEB_CONFIG."\n</rule>\n");

    expect(repairForwarder($paths))->toBe(['repaired' => ['web.config'], 'failed' => []])
        ->and((string) file_get_contents($paths->base('web.config')))->not->toContain('storage');
});

it('writes what a fresh archive ships', function (): void {
    $paths = forwarderSite();
    file_put_contents($paths->base('.htaccess'), DENYING_HTACCESS);
    file_put_contents($paths->base('web.config'), DENYING_WEB_CONFIG);

    repairForwarder($paths);

    $builder = (string) file_get_contents(dirname(__DIR__, 3).'/bin/build-release.php');

    expect($builder)->toContain((string) file_get_contents($paths->base('.htaccess')))
        ->and($builder)->toContain((string) file_get_contents($paths->base('web.config')))
        ->and($builder)->not->toContain(DENYING_HTACCESS)
        ->and($builder)->not->toContain(DENYING_WEB_CONFIG);
});

it('does nothing a second time', function (): void {
    $paths = forwarderSite();
    file_put_contents($paths->base('.htaccess'), DENYING_HTACCESS);

    repairForwarder($paths);

    expect(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []]);
});

it('leaves a deny list the operator rewrote', function (): void {
    $paths = forwarderSite();
    $rewritten = 'RewriteRule ^(app|storage|vendor)(/|$) - [F,L]';
    file_put_contents($paths->base('.htaccess'), $rewritten);

    expect(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []])
        ->and((string) file_get_contents($paths->base('.htaccess')))->toBe($rewritten);
});

it('has nothing to do on a site with no forwarder', function (): void {
    expect(repairForwarder(forwarderSite()))->toBe(['repaired' => [], 'failed' => []]);
});

it('reports a file it cannot write instead of throwing', function (): void {
    $paths = forwarderSite();
    file_put_contents($paths->base('.htaccess'), DENYING_HTACCESS);

    $readOnly = new class extends Filesystem
    {
        public function dumpFile(string $filename, $content): void
        {
            throw new IOException('Permission denied');
        }
    };

    expect((new RootForwarderRepair($readOnly, $paths))->repair())->toBe(['repaired' => [], 'failed' => ['.htaccess']])
        ->and((string) file_get_contents($paths->base('.htaccess')))->toBe(DENYING_HTACCESS);
});

/** The forwarder a fresh archive ships, cut out of the builder's heredoc. */
function shippedForwarder(string $label): string
{
    $builder = (string) file_get_contents(dirname(__DIR__, 3).'/bin/build-release.php');

    preg_match("/<<<'{$label}'\n(.*?)\n{$label};/s", $builder, $heredoc);

    return $heredoc[1] ?? throw new RuntimeException("No {$label} heredoc in the builder.");
}

/** A forwarder exactly as a published archive shipped it, named by the first version to carry it. */
function releasedForwarder(string $fixture): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/RootForwarder/'.$fixture.'.txt');
}

/** From the top of the rule list to the end of the deny list, which is all a repair may change. */
function forwarderRules(string $file, string $contents): string
{
    $pattern = $file === '.htaccess'
        ? '/^    RewriteEngine On\n.*?\|vendor\)\(\/\|\$\) - \[F,L\]$/ms'
        : '/^            <rules>\n.*?\|\\\\\.git\)\(\/\|\$\)" \/>$/ms';

    expect(preg_match($pattern, $contents, $rules))->toBe(1);

    return $rules[0];
}

dataset('released forwarders', [
    '.htaccess up to 1.3.22' => ['.htaccess', 'htaccess-1.3.0', 'HT'],
    '.htaccess 1.3.23 to 1.4.6' => ['.htaccess', 'htaccess-1.3.23', 'HT'],
    '.htaccess 1.4.8 to 1.7.2' => ['.htaccess', 'htaccess-1.4.8', 'HT'],
    '.htaccess 1.7.3 to 1.7.5' => ['.htaccess', 'htaccess-1.7.3', 'HT'],
    'web.config up to 1.7.2' => ['web.config', 'web-config-1.3.0', 'XML'],
    'web.config 1.7.3 to 1.7.5' => ['web.config', 'web-config-1.7.3', 'XML'],
]);

it('gives every forwarder a release ever shipped the rules of a fresh archive', function (string $file, string $fixture, string $label): void {
    $paths = forwarderSite();
    $released = releasedForwarder($fixture);
    file_put_contents($paths->base($file), $released);

    expect($released)->not->toContain('acme-challenge')
        ->and(repairForwarder($paths))->toBe(['repaired' => [$file], 'failed' => []]);

    $repaired = (string) file_get_contents($paths->base($file));
    $rules = forwarderRules($file, $repaired);

    // The rest of the file comes out byte for byte as it went in, bar the DirectorySlash block an
    // older .htaccess gains, and a second run finds nothing.
    $restored = str_replace($rules, forwarderRules($file, $released), $repaired);

    if (! str_contains($released, 'DirectorySlash')) {
        $restored = str_replace("<IfModule mod_dir.c>\n    DirectorySlash Off\n</IfModule>\n\n", '', $restored);
    }

    expect($rules)->toContain('acme-challenge')
        ->and($rules)->toBe(forwarderRules($file, shippedForwarder($label)))
        ->and($restored)->toBe($released)
        ->and(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []])
        ->and((string) file_get_contents($paths->base($file)))->toBe($repaired);
})->with('released forwarders');

it('turns the last released forwarder into exactly what a fresh archive writes', function (string $file, string $fixture, string $label): void {
    $paths = forwarderSite();
    file_put_contents($paths->base($file), releasedForwarder($fixture));

    repairForwarder($paths);

    expect(rtrim((string) file_get_contents($paths->base($file)), "\n"))->toBe(shippedForwarder($label));
})->with([
    ['.htaccess', 'htaccess-1.7.3', 'HT'],
    ['web.config', 'web-config-1.7.3', 'XML'],
]);

it('keeps what a host wrote around the challenge rule', function (): void {
    $paths = forwarderSite();
    $before = "# BEGIN host rules\nRewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]\n# END host rules\n\n";
    $after = "\n\n# php -- BEGIN handler\nAddHandler application/x-httpd-php84 .php\n# php -- END handler\n";
    file_put_contents($paths->base('.htaccess'), $before.releasedForwarder('htaccess-1.7.3').$after);

    expect(repairForwarder($paths))->toBe(['repaired' => ['.htaccess'], 'failed' => []])
        ->and((string) file_get_contents($paths->base('.htaccess')))->toBe($before.shippedForwarder('HT').$after);
});

/**
 * Rules the operator put inside the forwarder's own block could be the very
 * exemption this adds, or a condition that would attach itself to the new
 * rule. Either way the file is theirs now.
 */
it('leaves rules the operator edited', function (string $file, string $fixture, string $from, string $to): void {
    $paths = forwarderSite();
    $edited = str_replace($from, $to, releasedForwarder($fixture));
    file_put_contents($paths->base($file), $edited);

    expect($edited)->not->toBe(releasedForwarder($fixture))
        ->and(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []])
        ->and((string) file_get_contents($paths->base($file)))->toBe($edited);
})->with([
    'their own exemption' => ['.htaccess', 'htaccess-1.7.3', "    RewriteEngine On\n", "    RewriteEngine On\n    RewriteRule ^\\.well-known/ - [L]\n"],
    'a condition on the deny list' => ['.htaccess', 'htaccess-1.7.3', "    # Block direct access to sensitive top-level paths.\n", "    RewriteCond %{REMOTE_ADDR} !=192.0.2.1\n"],
    'a longer deny list' => ['.htaccess', 'htaccess-1.7.3', '|tests|vendor)', '|tests|vendor|private)'],
    'their own IIS rule' => ['web.config', 'web-config-1.7.3', "            <rules>\n", "            <rules>\n                <rule name=\"Mine\" stopProcessing=\"true\"><match url=\"^mine$\" /><action type=\"None\" /></rule>\n"],
]);

/** An installed forwarder from before DirectorySlash Off, already past the storage fix. */
const FORWARDER_WITHOUT_DIRECTORY_SLASH = "Options -Indexes\n\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteRule ^(.*)$ public/$1 [L]\n</IfModule>\n";

it('turns off mod_dir slash redirects, so /themes stops looping once a theme is installed', function (): void {
    $paths = forwarderSite();
    file_put_contents($paths->base('.htaccess'), FORWARDER_WITHOUT_DIRECTORY_SLASH);

    expect(repairForwarder($paths))->toBe(['repaired' => ['.htaccess'], 'failed' => []])
        ->and((string) file_get_contents($paths->base('.htaccess')))->toBe(
            "Options -Indexes\n\n<IfModule mod_dir.c>\n    DirectorySlash Off\n</IfModule>\n\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteRule ^(.*)$ public/$1 [L]\n</IfModule>\n",
        );

    // The block is what a fresh archive writes, and a second run adds nothing.
    $builder = (string) file_get_contents(dirname(__DIR__, 3).'/bin/build-release.php');
    expect($builder)->toContain("<IfModule mod_dir.c>\n    DirectorySlash Off\n</IfModule>")
        ->and(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []]);
});

it('leaves an .htaccess that is not Magna\'s forwarder, or already decides DirectorySlash', function (): void {
    $paths = forwarderSite();

    file_put_contents($paths->base('.htaccess'), "<IfModule mod_rewrite.c>\n    RewriteRule ^ index.php [L]\n</IfModule>\n");
    expect(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []]);

    $own = "DirectorySlash On\n".FORWARDER_WITHOUT_DIRECTORY_SLASH;
    file_put_contents($paths->base('.htaccess'), $own);
    expect(repairForwarder($paths))->toBe(['repaired' => [], 'failed' => []])
        ->and((string) file_get_contents($paths->base('.htaccess')))->toBe($own);
});
