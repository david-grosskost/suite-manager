<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Feature tests: the Laravel application (HTTP, database on in-memory SQLite,
 * see phpunit.xml), reset before each test.
 * Unit tests: plain PHP, no application (actions are tested with fakes).
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
