<?php

declare(strict_types=1);

/*
 * A hierarchical content type indexes (path, locale) so nested URLs resolve in
 * one read. `path` is varchar(2048), which under utf8mb4 is an 8 KB key that
 * MySQL and MariaDB refuse with `1071 Specified key was too long` — Magna
 * Pages could not be enabled on either (seen live on core 1.7.4). MySQL-family
 * servers now get a prefix index; Postgres and SQLite keep the plain one.
 *
 * The suite runs on SQLite only, so the MySQL shape is proven from the SQL the
 * MySQL and MariaDB grammars generate in pretend mode, not from a server.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Magna\Content\ContentType;
use Magna\Content\FieldTypeRegistry;
use Magna\Content\TableGenerator;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function hierarchicalPageType(): ContentType
{
    return ContentType::fromArray([
        'handle' => 'nested_page',
        'displayName' => 'Nested Page',
        'hierarchical' => true,
        'fields' => [
            ['handle' => 'title', 'type' => 'text'],
            ['handle' => 'slug', 'type' => 'slug', 'from' => 'title'],
        ],
    ], app(FieldTypeRegistry::class));
}

/**
 * The statements createTable() would send to a server of $driver.
 *
 * @return list<string>
 */
function createTableSqlFor(string $driver): array
{
    config(["database.connections.pretend_{$driver}" => ['driver' => $driver, 'database' => 'magna', 'prefix' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci']]);
    $default = config('database.default');
    config(['database.default' => "pretend_{$driver}"]);

    try {
        $queries = DB::connection()->pretend(fn () => app(TableGenerator::class)->createTable(hierarchicalPageType()));
    } finally {
        config(['database.default' => $default]);
        DB::purge("pretend_{$driver}");
    }

    return array_map(fn (array $query): string => (string) $query['query'], $queries);
}

it('indexes a prefix of path on MySQL and MariaDB, inside the InnoDB key limit', function (string $driver): void {
    $sql = implode("\n", createTableSqlFor($driver));

    expect($sql)->toContain('add index `magna_entries_nested_page_path_locale_index`(`path`(180), `locale`)')
        ->and($sql)->toContain('`path` varchar(2048) null')
        ->and($sql)->not->toContain('(`path`, `locale`)');

    // utf8mb4 is four bytes a character. 767 is the legacy COMPACT/REDUNDANT
    // limit; the modern DYNAMIC limit is 3072.
    expect((TableGenerator::MYSQL_PATH_INDEX_PREFIX + 10) * 4)->toBeLessThanOrEqual(767);
})->with(['mysql', 'mariadb']);

it('keeps the plain (path, locale) index on Postgres', function (): void {
    $sql = implode("\n", createTableSqlFor('pgsql'));

    expect($sql)->toContain('create index "magna_entries_nested_page_path_locale_index" on "magna_entries_nested_page" ("path", "locale")');
});

it('creates the (path, locale) index on SQLite', function (): void {
    $type = hierarchicalPageType();

    app(TableGenerator::class)->createTable($type);

    expect(Schema::hasIndex($type->tableName(), ['path', 'locale']))->toBeTrue();
});

it('repairs a hierarchical table whose create died before the path index', function (): void {
    $type = hierarchicalPageType();
    $generator = app(TableGenerator::class);
    $generator->createTable($type);

    // The state a MySQL install was left in: DDL is not transactional there,
    // so the table survived the 1071 failure with every column, but without
    // the path index or the single-column indexes Laravel queued after it.
    Schema::table($type->tableName(), function ($table): void {
        $table->dropIndex(['path', 'locale']);
        $table->dropIndex(['status']);
        $table->dropIndex(['draft_of']);
        $table->dropIndex(['parent_id']);
    });
    expect(Schema::hasIndex($type->tableName(), ['path', 'locale']))->toBeFalse();

    $generator->addHierarchyColumns($type);
    $generator->addHierarchyColumns($type);

    foreach ([['path', 'locale'], ['status'], ['draft_of'], ['parent_id'], ['locale']] as $columns) {
        expect(Schema::hasIndex($type->tableName(), $columns))->toBeTrue(implode(', ', $columns).' is still unindexed');
    }
});
