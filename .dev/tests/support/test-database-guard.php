<?php

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests\Support;

use RuntimeException;

final class TestDatabaseGuard
{
    public static function AssertIsolated(string $sMode, string $sHost, string $sDatabase, string $sUser): void
    {
        if ($sMode !== '1' || $sHost !== 'test-db' || $sDatabase !== 'itop_test' || $sUser !== 'itop_test') {
            throw new RuntimeException('Refusing database access outside the dedicated iTop test environment.');
        }
    }
}
