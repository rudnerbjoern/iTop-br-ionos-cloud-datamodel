<?php

/**
 * Verify IONOS Cloud attributes, provider samples and their native iTop behavior in the disposable installation.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

// The environment dispatcher starts this file in a separate PHP process.

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use Config;
use RuntimeException;

/**
 * Guard the integration fixtures against running outside the disposable iTop database.
 *
 * @param string $host Database hostname from the test runner or installed iTop configuration.
 * @param string $name Database name to compare with the reserved test database.
 * @param string $user Database account to compare with the reserved test user.
 * @return void
 * @throws RuntimeException If test mode is disabled or any of the three connection values differs from the test settings.
 */
function requireTestDatabase(string $host, string $name, string $user): void
{
    if (getenv('ITOP_TEST_MODE') !== '1' || $host !== 'test-db' || $name !== 'itop_test' || $user !== 'itop_test') {
        throw new RuntimeException('This check requires the isolated iTop database.');
    }
}

requireTestDatabase((string) getenv('ITOP_TEST_DB_HOST'), (string) getenv('ITOP_TEST_DB_NAME'), (string) getenv('ITOP_TEST_DB_USER'));
$root = '/var/www/html/';
require $root . 'approot.inc.php';
require_once $root . 'core/config.class.inc.php';
$config = new Config($root . 'conf/production/config-itop.php');
requireTestDatabase($config->Get('db_host'), $config->Get('db_name'), $config->Get('db_user'));
require_once $root . 'application/startup.inc.php';

$installed = GetModulesInfo();
foreach (['br-cloud-datamodel', 'br-ionos-cloud-datamodel'] as $module) {
    if (!isset($installed[$module])) {
        throw new RuntimeException("Required module missing from compiled model: $module");
    }
}

require_once $root . 'setup/xmldataloader.class.inc.php';
require_once __DIR__ . '/Integration/provider-locations.php';
require_once __DIR__ . '/Integration/provider-fields.php';

$samplePath = dirname(__DIR__, 2) . '/br-ionos-cloud-datamodel/data/data.sample.ionos.xml';
[$providerId, $locationIds] = sampleKeys($samplePath);
checkInstalledProviderFields($providerId);
checkLocationReload($samplePath, $providerId, $locationIds);
echo "Compiled provider fields and location reconciliation passed.\n";
