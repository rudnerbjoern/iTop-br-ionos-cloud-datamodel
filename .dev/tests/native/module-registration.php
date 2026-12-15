<?php

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use BR\IonosCloud\Datamodel\Tests\Support\XmlSchemaValidator;
use Dict;
use RuntimeException;
use SetupWebPage;

require_once __DIR__.'/../../../scripts/release-version.php';
require __DIR__.'/../support/xml-schema-validator.php';
require __DIR__.'/module-resources.php';
require __DIR__.'/../support/module-capture.php';
require __DIR__.'/../support/bundle-files.php';
$root = dirname(__DIR__, 3);
$schemas = getenv('ITOP_SCHEMA_DIR') ?: $root.'/.tmp/schemas';
$ionos = IONOS_MODULE;
ProjectVersion($root);
$validator = new XmlSchemaValidator();
$schemaFiles = ['extension.xml' => 'extension.xsd', "$ionos/datamodel.$ionos.xml" => '3.3/itop_design.xsd'];
foreach ($schemaFiles as $file => $schema) {
    $validator->ValidateFile("$root/$file", "https://rudnerbjoern.github.io/iTop-schema/$schema", "$schemas/$schema");
}
$descriptor = simplexml_load_file($root.'/extension.xml');
$aVersions = [];
foreach ($descriptor->modules->module as $entry) {
    $aVersions[(string) $entry->id] = (string) $entry->version;
}
$aDictionaryFiles = [];
foreach (BundleFiles::Modules($root) as $id => $module) {
    require $module.'/module.'.$id.'.php';
    $metadata = SetupWebPage::$aModules[$id.'/'.$aVersions[$id]] ?? null;
    if ($metadata === null) {
        throw new RuntimeException('Missing registered module: '.$id);
    }
    // Required keys from ModuleDiscovery::$m_aModuleArgs in iTop 3.3.
    $missing = array_diff([
        'label', 'dependencies', 'mandatory', 'visible', 'datamodel',
        'data.struct', 'data.sample', 'doc.manual_setup', 'doc.more_information',
    ], array_keys($metadata));
    if ($missing !== []) {
        throw new RuntimeException('Module '.$id.': missing required metadata: '.implode(', ', $missing));
    }
    if (
        $metadata['mandatory'] !== false || $metadata['dependencies'] !== ['br-cloud-datamodel/0.4.0']
        || $metadata['data.sample'] !== ['data/data.sample.ionos.xml']
    ) {
        throw new RuntimeException('Unexpected IONOS module registration.');
    }
    foreach (['dictionaries', 'images'] as $directory) {
        if (!is_dir($module.'/'.$directory)) {
            throw new RuntimeException('Missing module-owned directory: '.$id.'/'.$directory);
        }
    }
    VerifyDictionaryKeys($module);
    Dict::$aLanguages = [];
    foreach (['en' => 'EN US', 'de' => 'DE DE', 'fr' => 'FR FR'] as $language => $locale) {
        $file = $module.'/dictionaries/'.$language.'.dict.'.$id.'.php';
        require $file;
        if (empty(Dict::$aLanguages[$locale])) {
            throw new RuntimeException('Missing registered dictionary for '.$locale);
        }
        if ($language !== 'fr') {
            $aDictionaryFiles[] = $file;
        }
    }
    $englishKeys = array_keys(Dict::$aLanguages['EN US']);
    sort($englishKeys);
    foreach (['DE DE', 'FR FR'] as $locale) {
        $keys = array_keys(Dict::$aLanguages[$locale]);
        sort($keys);
        if ($keys !== $englishKeys) {
            throw new RuntimeException('Registered dictionary keys differ for '.$locale);
        }
    }
}
// The standalone checker has its own Dict implementation.
$sChecker = __DIR__.'/../handbook/check-dictionaries.php';
$rProcess = proc_open([PHP_BINARY, $sChecker, ...$aDictionaryFiles], [STDIN, STDOUT, STDERR], $aPipes);
if (!is_resource($rProcess) || proc_close($rProcess) !== 0) {
    throw new RuntimeException('Dictionary validation failed.');
}
foreach (['README.md', 'extension.xml', '.dev/requirements/README.md', '.dev/tests/run.php'] as $path) {
    if (!is_file($root.'/'.$path)) {
        throw new RuntimeException('Missing bundle-owned project file: '.$path);
    }
}
echo "Module registration, XML schemas and dictionaries passed.\n";
