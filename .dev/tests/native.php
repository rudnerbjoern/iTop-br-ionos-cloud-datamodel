<?php

/**
 * Validate the bundle descriptor, module registration and iTop data model schemas.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use DOMDocument;
use RuntimeException;
use SimpleXMLElement;

require_once __DIR__ . '/../../scripts/release-version.php';

$root = dirname(__DIR__, 2);
$schemas = getenv('ITOP_SCHEMA_DIR') ?: $root . '/.tmp/schemas';
$ionos = IONOS_MODULE;
projectVersion($root);
foreach (['extension.xml' => 'extension.xsd', "$ionos/datamodel.$ionos.xml" => '3.3/itop_design.xsd'] as $file => $schema) {
    $xml = new DOMDocument();
    if (!$xml->load("$root/$file", LIBXML_NONET) || !$xml->schemaValidate("$schemas/$schema")) {
        throw new RuntimeException("Schema validation failed for $file using $schemas/$schema");
    }
}
/** Capture the real setup registration during a native check without loading the iTop runtime. */
final class RegistrationCapture
{
    /** @var array<string,mixed> Module metadata passed to the installer. */
    public static array $metadata = [];

    /**
     * Capture the most recent module registration for the native setup assertions.
     *
     * @param string $file Registration file path supplied by iTop's setup interface.
     * @param string $id Module identifier and version supplied by the same interface.
     * @param array<string,mixed> $metadata Registration properties saved for inspection by the test.
     * @return void
     */
    public static function AddModule(string $file, string $id, array $metadata): void
    {
        self::$metadata = $metadata;
    }
}

class_alias(RegistrationCapture::class, 'SetupWebPage');
require "$root/$ionos/module.$ionos.php";
$addon = RegistrationCapture::$metadata;
if ($addon['mandatory'] !== false || $addon['dependencies'] !== ['br-cloud-datamodel/0.3.0']
    || $addon['data.sample'] !== ['data/data.sample.ionos.xml']) {
    throw new RuntimeException('Unexpected IONOS module registration.');
}
$model = simplexml_load_file("$root/$ionos/datamodel.$ionos.xml", SimpleXMLElement::class, LIBXML_NONET);
if ($model === false) {
    throw new RuntimeException('Cannot read the IONOS data model.');
}
require_once __DIR__ . '/Native/module-assets.php';
require_once __DIR__ . '/Native/provider-fields.php';
require_once __DIR__ . '/Native/provider-locations.php';

verifyDictionaryKeys("$root/$ionos");
verifyClassIcons("$root/$ionos", $model);
checkProviderFields($model);
checkProviderLocationSample("$root/$ionos/" . $addon['data.sample'][0]);
echo "Module registration, XML schemas, provider fields and location samples passed.\n";
