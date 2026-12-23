<?php

/** Verify the disposable database target before running scenarios. */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests\Support;

use RuntimeException;

/**
 * Reject database targets outside the disposable iTop test installation.
 *
 * @since 0.4.0
 */
final class TestDatabaseGuard
{
    /**
     * @throws \RuntimeException If a required fixture or installed model assertion fails.
     */
    public static function AssertIsolated(string $sMode, string $sHost, string $sDatabase, string $sUser): void
    {
        if ($sMode !== '1' || $sHost !== 'test-db' || $sDatabase !== 'itop_test' || $sUser !== 'itop_test') {
            throw new RuntimeException('Refusing database access outside the dedicated iTop test environment.');
        }
    }
}
