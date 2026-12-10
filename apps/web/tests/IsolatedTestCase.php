<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * The default base for tests that touch the database. The first test of a run rebuilds kancil_test with
 * migrate:fresh; every test then runs inside a transaction that is rolled back, so nothing it writes
 * outlives it and test order does not matter.
 *
 * Tests that cannot live in one transaction extend TestCase directly and say why: DDL commits implicitly,
 * and the audit connection writes rows that are committed at once and cannot be changed afterwards.
 */
abstract class IsolatedTestCase extends TestCase
{
    use RefreshDatabase;
}
