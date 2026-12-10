<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Feature tests: the Laravel application (HTTP, database on in-memory SQLite,
 * see phpunit.xml), reset before each test, with the roles seeded.
 * Unit tests: plain PHP, no application (actions are tested with fakes).
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class))
    ->in('Feature');
