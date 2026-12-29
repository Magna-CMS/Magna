<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Facade;
use Magna\Updater\RuntimeRefresh;
use Tests\TestCase;

uses(TestCase::class);

/*
 * `config:cache` boots a second application to read the fresh configuration
 * and never puts the global one back, so everything after it in the same
 * request — request(), the facades, the container — belongs to a console
 * application that has never seen the request. A core update finishing inside
 * the admin's progress poll hit exactly that, and Livewire answered the poll
 * with the themed 404. The fakes below swap the globals the way it does.
 */
function swappingCommand(string $name): Command
{
    return new class($name) extends Command
    {
        /** @var list<string> */
        public static array $ran = [];

        public function __construct(string $name)
        {
            $this->name = $name;

            parent::__construct();
        }

        public function handle(): int
        {
            self::$ran[] = (string) $this->name;

            $fresh = new Application(base_path());
            Container::setInstance($fresh);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($fresh);

            return self::SUCCESS;
        }
    };
}

it('puts the running application back after a cache command swaps it', function (): void {
    $app = app();
    $request = request();
    expect($request)->toBeInstanceOf(Request::class);

    $config = swappingCommand('config:cache');
    $routes = swappingCommand('route:cache');
    Artisan::registerCommand($config);
    Artisan::registerCommand($routes);

    app(RuntimeRefresh::class)->rewarm(['config' => true, 'routes' => true]);

    // Both ran: had the first left the global application swapped, the
    // Artisan facade would not have resolved for the second.
    expect($config::$ran)->toBe(['config:cache', 'route:cache'])
        ->and(Container::getInstance())->toBe($app)
        ->and(Facade::getFacadeApplication())->toBe($app)
        ->and(app())->toBe($app)
        ->and(request())->toBe($request);
});

it('re-warms only what was warm before the update', function (): void {
    $config = swappingCommand('config:cache');
    $routes = swappingCommand('route:cache');
    Artisan::registerCommand($config);
    Artisan::registerCommand($routes);

    $config::$ran = [];

    app(RuntimeRefresh::class)->rewarm(['config' => false, 'routes' => true]);

    expect($config::$ran)->toBe(['route:cache']);

    $config::$ran = [];

    app(RuntimeRefresh::class)->rewarm([]);

    expect($config::$ran)->toBe([]);
});
