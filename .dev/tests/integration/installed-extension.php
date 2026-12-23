<?php

/**
 * Run the installed IONOS model checks against the isolated iTop database.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use Config;
use RuntimeException;
use BR\IonosCloud\Datamodel\Tests\Support\TestDatabaseGuard;

require __DIR__.'/../support/test-database-guard.php';
TestDatabaseGuard::AssertIsolated(
    (string) getenv('ITOP_TEST_MODE'),
    (string) getenv('ITOP_TEST_DB_HOST'),
    (string) getenv('ITOP_TEST_DB_NAME'),
    (string) getenv('ITOP_TEST_DB_USER')
);
$root = realpath('/var/www/html');
if ($root === false) {
    throw new RuntimeException('The installed iTop test runtime is unavailable.');
}
$root .= '/';
require $root.'approot.inc.php';
require_once $root.'core/config.class.inc.php';
$config = new Config($root.'conf/production/config-itop.php');
TestDatabaseGuard::AssertIsolated(
    (string) getenv('ITOP_TEST_MODE'),
    $config->Get('db_host'),
    $config->Get('db_name'),
    $config->Get('db_user')
);
require_once $root.'application/startup.inc.php';

$installed = GetModulesInfo();
foreach (['br-cloud-datamodel', 'br-ionos-cloud-datamodel'] as $module) {
    if (!isset($installed[$module])) {
        throw new RuntimeException("Required module missing from compiled model: $module");
    }
}

require_once $root.'setup/xmldataloader.class.inc.php';
require_once __DIR__.'/location-reload.php';
require_once __DIR__.'/installed-fields.php';

$samplePath = dirname(__DIR__, 3).'/br-ionos-cloud-datamodel/data/data.sample.ionos.xml';
[$providerId, $locationIds] = SampleKeys($samplePath);
CheckInstalledProviderFields($providerId);
CheckLocationReload($samplePath, $providerId, $locationIds);
echo "Compiled provider fields and location reconciliation passed.\n";
