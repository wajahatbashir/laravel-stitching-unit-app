<?php

namespace Tests;

use App\Services\DataReset;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /**
     * For the few tests that rebuild the test database themselves (migrate:fresh / TRUNCATE commit, so nothing is rolled back):
     * empty the business tables when they finish, so the tests that run after them start from a clean database whatever the file order.
     * Refuses to run on any database but lumiere_test.
     */
    protected function wipeBusinessTables(): void
    {
        if (config('database.connections.mysql.database') !== 'lumiere_test') {
            throw new \RuntimeException('wipeBusinessTables() only runs on the lumiere_test database');
        }
        Schema::disableForeignKeyConstraints();
        try {
            foreach (DataReset::WIPE as $table) {
                DB::table($table)->truncate();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
}
