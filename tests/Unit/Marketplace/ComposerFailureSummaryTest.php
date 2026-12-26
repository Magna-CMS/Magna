<?php

declare(strict_types=1);

use Magna\Marketplace\ComposerFailureSummary;

/**
 * What the admin used to be handed on a failed update: the whole Composer
 * transcript, led by PHP deprecation notices from Composer's own phar, with
 * the one line that says why somewhere in the middle.
 */
function pathRepoFailureOutput(): string
{
    return implode("\n", [
        'PHP Deprecated:  Return type of Composer\\Autoload\\ClassLoader::foo() should be compatible in phar:///usr/bin/composer/src/x.php on line 12',
        'Deprecated: Return type of Composer\\Util\\Bar::baz() should be compatible in phar:///usr/bin/composer/src/y.php on line 7',
        './composer.json has been updated',
        'Running composer update magna-cms/blog',
        'Loading composer repositories with package information',
        'Updating dependencies',
        'Your requirements could not be resolved to an installable set of packages.',
        '',
        '  Problem 1',
        '    - Root composer.json requires magna-cms/blog v1.7.3, it could not be found in the locked packages.',
        '    - magna-cms/blog[dev-main] from path repo (plugins-dev/magna/blog) has higher repository priority than packagist.org. That repository is canonical so the lower priority repo\'s packages are not installable.',
    ]);
}

it('leads with one human sentence and the decisive line', function (): void {
    $failure = ComposerFailureSummary::from(pathRepoFailureOutput(), update: true);

    expect($failure->headline)->toBe('The update could not be installed; nothing was changed.')
        ->and($failure->decisiveLine)->toContain('has higher repository priority')
        ->and($failure->decisiveLine)->not->toContain('Problem')
        ->and($failure->summary())->toStartWith('The update could not be installed; nothing was changed.'."\n\n")
        ->and($failure->summary())->toContain($failure->decisiveLine);
});

it('words an install failure as an install', function (): void {
    expect(ComposerFailureSummary::from('boom', update: false)->headline)
        ->toBe('The plugin could not be installed; nothing was changed.');
});

it("strips Composer's own deprecation notices but keeps the rest of the log", function (): void {
    $failure = ComposerFailureSummary::from(pathRepoFailureOutput(), update: true);

    expect($failure->details)->not->toContain('Deprecated')
        ->and($failure->details)->not->toContain('phar://')
        ->and($failure->details)->toContain('Updating dependencies')
        ->and($failure->details)->toContain('has higher repository priority');
});

it('reads the message under a thrown exception header', function (): void {
    $output = "In Foo.php line 1:\n\n  [RuntimeException]\n  Could not reach the package host.\n\nrequire [--dev] [packages]";

    expect(ComposerFailureSummary::from($output, update: true)->decisiveLine)->toBe('Could not reach the package host.');
});

it('falls back to the last line, shortened, when nothing looks like a reason', function (): void {
    $failure = ComposerFailureSummary::from("first\n".str_repeat('x', 500), update: true);

    expect(mb_strlen((string) $failure->decisiveLine))->toBe(300)
        ->and($failure->decisiveLine)->toEndWith('…');
});

it('lets a caller who knows the cause better take the decisive line\'s place', function (): void {
    $failure = ComposerFailureSummary::from(pathRepoFailureOutput(), update: true);

    expect($failure->summary('The listing is stale.'))->toBe("The update could not be installed; nothing was changed.\n\nThe listing is stale.");
});

it('keeps a failure with no output to a single sentence', function (): void {
    $failure = ComposerFailureSummary::from("PHP Deprecated:  nothing else\n", update: true);

    expect($failure->decisiveLine)->toBeNull()
        ->and($failure->summary())->toBe('The update could not be installed; nothing was changed.');
});

it('folds the log behind a details section and escapes it', function (): void {
    $body = ComposerFailureSummary::notificationBody('Short sentence.', '<script>alert(1)</script> & more');

    expect($body)->toContain('Short sentence.')
        ->and($body)->toContain('<details')
        ->and($body)->toContain('Show technical details')
        ->and($body)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; &amp; more')
        ->and($body)->not->toContain('<script>');
});

it('shows no details section when there is no log', function (): void {
    expect(ComposerFailureSummary::notificationBody('Short sentence.', null))->toBe('Short sentence.');
});

it('keeps only the end of a very long log', function (): void {
    $failure = ComposerFailureSummary::from(str_repeat("noise line\n", 2000).'THE REAL END', update: true);

    expect(mb_strlen($failure->details))->toBeLessThan(8100)
        ->and($failure->details)->toStartWith('… (earlier output omitted)')
        ->and($failure->details)->toEndWith('THE REAL END');
});
