<?php

namespace Tests\Feature;

use Database\Seeders\IndexDbSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IndexDbSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_adds_every_index_and_is_safe_to_run_again(): void
    {
        $this->seed(IndexDbSeeder::class);

        foreach (IndexDbSeeder::INDEXES as [$table, $columns]) {
            $this->assertTrue(
                collect(Schema::getIndexes($table))->contains(fn ($i) => array_slice($i['columns'], 0, count($columns)) === $columns),
                "{$table}(".implode(', ', $columns).') is missing'
            );
        }

        $count = collect(IndexDbSeeder::INDEXES)->pluck(0)->unique()->sum(fn ($t) => count(Schema::getIndexes($t)));
        $this->artisan('db:seed', ['--class' => IndexDbSeeder::class, '--force' => true])
            ->expectsOutputToContain('All indexes were already in place.')
            ->assertSuccessful();
        $this->assertSame($count, collect(IndexDbSeeder::INDEXES)->pluck(0)->unique()->sum(fn ($t) => count(Schema::getIndexes($t))));
    }
}
