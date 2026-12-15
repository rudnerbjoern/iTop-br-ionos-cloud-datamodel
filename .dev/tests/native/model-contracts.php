<?php

/**
 * Verify provider field contracts, location samples, release metadata and schema validation.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use RuntimeException;
use SimpleXMLElement;
use BR\IonosCloud\Datamodel\Tests\Support\XmlSchemaValidator;

use function BR\IonosCloud\Datamodel\Tests\Support\RunSchemaRegressions;

require_once __DIR__.'/../../../scripts/release-version.php';
require_once __DIR__.'/module-resources.php';
require_once __DIR__.'/field-contracts.php';
require_once __DIR__.'/location-sample.php';

$root = dirname(__DIR__, 3);
$ionos = IONOS_MODULE;
$model = simplexml_load_file("$root/$ionos/datamodel.$ionos.xml", SimpleXMLElement::class, LIBXML_NONET);
if ($model === false) {
    throw new RuntimeException('Cannot read the IONOS data model.');
}
VerifyClassIcons("$root/$ionos", $model);
CheckProviderFields($model);
CheckProviderLocationSample("$root/$ionos/data/data.sample.ionos.xml");
echo "Provider fields, icons and location samples passed.\n";

require __DIR__.'/release-preparation.php';

$temporary = getenv('ITOP_EXTENSION_TEST_TMP') ?: $root.'/.tmp/tests';
require __DIR__.'/../support/xml-schema-validator.php';
require __DIR__.'/../support/xml-schema-cases.php';
$validator = new XmlSchemaValidator();
$schemaCases = RunSchemaRegressions(
    $validator->ValidateFile(...),
    $validator->ValidateTree(...),
    $temporary,
);
echo $schemaCases." offline schema validation regressions passed.\n";
