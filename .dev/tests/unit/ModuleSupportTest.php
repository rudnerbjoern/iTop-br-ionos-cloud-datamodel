<?php

/** Test module discovery and language registration without iTop. */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use BR\IonosCloud\Datamodel\Tests\BundleFiles;
use BR\IonosCloud\Datamodel\Tests\Support\XmlSchemaValidator;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercise isolated registrations and discovery of sibling runtime modules.
 *
 * @since 0.4.0
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleSupportTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__.'/../support/module-capture.php';
        require_once __DIR__.'/../support/bundle-files.php';
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     */
    #[Test]
    public function DictionaryRegistrationMergesByLocale(): void
    {
        Dict::Reset();
        Dict::Add('EN US', 'English', 'English', ['Fixture:First' => 'First', 'Fixture:Shared' => 'Original']);
        Dict::Add('EN US', 'English', 'English', ['Fixture:Second' => 'Second', 'Fixture:Shared' => 'Updated']);
        Dict::Add('EN US', 'English', 'English', []);
        Dict::Add('DE DE', 'German', 'Deutsch', ['Fixture:First' => 'First translated']);
        self::assertTrue(
            Dict::$aLanguages['EN US'] === [
                'Fixture:First' => 'First',
                'Fixture:Shared' => 'Updated',
                'Fixture:Second' => 'Second',
            ],
            'Dictionary capture must merge registrations, replace repeated keys, '
            .'and preserve entries after empty registrations.'
        );
        self::assertTrue(
            Dict::$aLanguages['DE DE'] === ['Fixture:First' => 'First translated'],
            'Dictionary locales must remain independent.'
        );
        Dict::Reset();
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function SiblingModulesShareBundle(): void
    {
        $temporary = getenv('ITOP_EXTENSION_TEST_TMP') ?: dirname(__DIR__, 3).'/.tmp/tests';
        $fixture = $temporary.'/multi-module-'.bin2hex(random_bytes(6));
        mkdir($fixture, 0770, true);
        try {
            $xml = '<extension><extension_code>cloud-fixture</extension_code><modules/></extension>';
            $model = new SimpleXMLElement($xml);
            foreach (['cloud-fixture', 'cloud-fixture-reporting'] as $id) {
                mkdir($fixture.'/'.$id);
                file_put_contents($fixture.'/'.$id.'/module.'.$id.'.php', '<?php // fixture');
                $model->modules->addChild('module')->addChild('id', $id);
            }
            $model->asXML($fixture.'/extension.xml');
            require_once __DIR__.'/../support/xml-schema-validator.php';
            $directory = $fixture.'/cloud-fixture-reporting';
            file_put_contents(
                $directory.'/item.xsd',
                '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
                .'<xs:element name="item" type="xs:string"/></xs:schema>'
            );
            $path = $directory.'/item.xml';
            file_put_contents(
                $path,
                '<item xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="item.xsd"/>'
            );
            $validator = new XmlSchemaValidator();
            $validator->ValidateModules(BundleFiles::Modules($fixture));
            self::assertTrue(
                array_keys(BundleFiles::Modules($fixture)) === ['cloud-fixture', 'cloud-fixture-reporting'],
                'Sibling modules must share one bundle.'
            );
            self::assertTrue(
                !is_dir($fixture.'/cloud-fixture-reporting/.dev'),
                'Nested modules must not own separate test projects.'
            );
            file_put_contents($path, '<broken');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Invalid XML');
            $validator->ValidateModules(BundleFiles::Modules($fixture));
        } finally {
            foreach (glob($fixture.'/*/*') ?: [] as $file) {
                unlink($file);
            }
            foreach (glob($fixture.'/*', GLOB_ONLYDIR) ?: [] as $directory) {
                rmdir($directory);
            }
            if (is_file($fixture.'/extension.xml')) {
                unlink($fixture.'/extension.xml');
            }
            rmdir($fixture);
        }
    }
}
