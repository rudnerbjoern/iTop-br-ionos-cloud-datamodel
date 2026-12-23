<?php

/** Check the IONOS setup contract without loading iTop. */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use BR\IonosCloud\Datamodel\Tests\BundleFiles;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use BR\IonosCloud\Datamodel\Tests\Support\XmlSchemaValidator;

require_once __DIR__.'/../../../scripts/release-version.php';
require_once __DIR__.'/module-resources.php';

/**
 * Match setup metadata, resources and schemas to the extension descriptor.
 *
 * @since 0.4.0
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__.'/../support/module-capture.php';
        require_once __DIR__.'/../support/bundle-files.php';
    }

    /**
     * @throws \PHPUnit\Framework\AssertionFailedError If a required contract is violated.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function RegistrationAndRuntimeLayout(): void
    {
        $root = dirname(__DIR__, 3);
        $descriptor = simplexml_load_file($root.'/extension.xml', options: LIBXML_NONET);
        if ($descriptor === false) {
            self::fail('Invalid XML document.');
        }
        self::assertSame('false', (string) $descriptor->mandatory);
        self::assertSame('3.3.0', (string) $descriptor->itop_version_min);
        $aVersions = [];
        foreach ($descriptor->modules->module as $entry) {
            $aVersions[(string) $entry->id] = (string) $entry->version;
        }
        self::assertSame([IONOS_MODULE => ProjectVersion($root)], $aVersions);
        $modules = BundleFiles::Modules($root);
        self::assertSame([IONOS_MODULE], array_keys($modules));
        foreach ($modules as $id => $module) {
            require $module.'/module.'.$id.'.php';
            $metadata = SetupWebPage::$aModules[$id.'/'.$aVersions[$id]] ?? null;
            self::assertNotNull($metadata, $id);
            // Required keys from ModuleDiscovery::$m_aModuleArgs in iTop 3.3.
            $missing = array_diff([
                'label', 'dependencies', 'mandatory', 'visible', 'datamodel',
                'data.struct', 'data.sample', 'doc.manual_setup', 'doc.more_information',
            ], array_keys($metadata));
            self::assertSame([], $missing, $id);
            self::assertFalse($metadata['mandatory']);
            foreach (['datamodel', 'webservice', 'data.struct', 'settings'] as $key) {
                self::assertSame([], $metadata[$key], $key);
            }
            self::assertTrue($metadata['visible']);
            self::assertSame('3.3.0', $metadata['itop_version']);
            self::assertSame(['br-cloud-datamodel/0.4.0'], $metadata['dependencies']);
            self::assertSame(['data/data.sample.ionos.xml'], $metadata['data.sample']);
            self::assertFileExists($module.'/'.$metadata['data.sample'][0]);
            foreach (['dictionaries', 'images', 'src', 'data'] as $directory) {
                self::assertDirectoryExists($module.'/'.$directory);
            }
        }
    }

    /**
     * @throws \PHPUnit\Framework\Exception If the test cannot verify the expected result.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function DictionariesAndLanguageParity(): void
    {
        $aDictionaryFiles = [];
        foreach (BundleFiles::Modules(dirname(__DIR__, 3)) as $module) {
            $id = basename($module);
            \BR\IonosCloud\Datamodel\Tests\VerifyDictionaryKeys($module);
            Dict::Reset();
            foreach (['en', 'de', 'fr'] as $sLanguage) {
                $sFile = $module.'/dictionaries/'.$sLanguage.'.dict.'.$id.'.php';
                if ($sLanguage !== 'fr') {
                    $aDictionaryFiles[] = $sFile;
                }
                require $sFile;
            }
            self::assertNotEmpty(Dict::$aLanguages['EN US']);
            foreach (['DE DE', 'FR FR'] as $sLocale) {
                self::assertArrayHasKey($sLocale, Dict::$aLanguages);
                self::assertSame(array_keys(Dict::$aLanguages['EN US']), array_keys(Dict::$aLanguages[$sLocale]));
            }
        }
        $sChecker = __DIR__.'/../handbook/check-dictionaries.php';
        $rProcess = proc_open([PHP_BINARY, $sChecker, ...$aDictionaryFiles], [STDIN, STDOUT, STDERR], $aPipes);
        self::assertIsResource($rProcess);
        self::assertSame(0, proc_close($rProcess));
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function PublishedSchemaReferencesAndLocalValidation(): void
    {
        require_once __DIR__.'/../support/xml-schema-validator.php';
        $root = dirname(__DIR__, 3);
        $schemas = getenv('ITOP_SCHEMA_DIR') ?: $root.'/.tmp/schemas';
        $id = IONOS_MODULE;
        $validator = new XmlSchemaValidator();
        $files = ['extension.xml' => 'extension.xsd', "$id/datamodel.$id.xml" => '3.3/itop_design.xsd'];
        foreach ($files as $file => $schema) {
            self::assertFileExists("$schemas/$schema");
            $url = "https://rudnerbjoern.github.io/iTop-schema/$schema";
            self::assertTrue($validator->ValidateFile("$root/$file", $url, "$schemas/$schema"));
        }
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     */
    #[Test]
    public function BundleFiles(): void
    {
        foreach (['README.md', 'extension.xml', '.dev/requirements/README.md', 'phpunit.xml.dist'] as $path) {
            self::assertFileExists(dirname(__DIR__, 3).'/'.$path);
        }
    }
}
