<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabaseGuard;

test('the suite runs on the driver the run declares', function () {
    $expected = env('DB_EXPECT_DRIVER');

    if ($expected === null || $expected === '') {
        $this->markTestSkipped('DB_EXPECT_DRIVER is not set.');
    }

    expect(DB::connection()->getDriverName())->toBe($expected);
});

test('a mysql run against the development database is refused', function () {
    expect(fn () => TestDatabaseGuard::assertSafe('mysql', 'devcraftmanager'))
        ->toThrow(RuntimeException::class, 'Refusing to run tests against the [devcraftmanager] database');
});

test('a disposable mysql database and sqlite are allowed', function () {
    TestDatabaseGuard::assertSafe('mysql', 'devcraftmanager_test');
    TestDatabaseGuard::assertSafe('sqlite', 'devcraftmanager');

    expect(true)->toBeTrue();
});
