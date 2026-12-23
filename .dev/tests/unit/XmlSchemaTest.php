<?php

/** Exercise local XML validation with disposable schema fixtures. */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use BR\IonosCloud\Datamodel\Tests\Support\XmlSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Check schema resolution, dependency boundaries and loader restoration offline.
 *
 * @since 0.4.0
 */
final class XmlSchemaTest extends TestCase
{
    private string $sDirectory;

    protected function setUp(): void
    {
        require_once __DIR__.'/../support/xml-schema-validator.php';
        $temporary = getenv('ITOP_EXTENSION_TEST_TMP') ?: dirname(__DIR__, 3).'/.tmp/tests';
        $directory = $this->sDirectory = $temporary.'/schemas-'.bin2hex(random_bytes(6));
        mkdir($directory, 0770, true);
        file_put_contents($directory.'/item.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            .'<xs:include schemaLocation="fields.xsd"/><xs:element name="item" type="ItemType"/></xs:schema>');
        file_put_contents($directory.'/fields.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            .'<xs:complexType name="ItemType"><xs:sequence><xs:element name="name" type="xs:string"/>'
            .'</xs:sequence></xs:complexType></xs:schema>');
        file_put_contents($directory.'/broken.xsd', '<invalid');
        file_put_contents($directory.'/invalid.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            .'<xs:element name="item" type="UnknownType"/></xs:schema>');
    }

    /**
     * @throws \UnexpectedValueException If a directory cannot be traversed.
     */
    protected function tearDown(): void
    {
        $directory = $this->sDirectory;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }

    /** @return iterable<array{string, string}> */
    public static function Paths(): iterable
    {
        yield ['simple/item.xsd', 'relative'];
        yield ['with spaces/item.xsd', 'relative'];
        yield ['first folder/second folder/item.xsd', 'relative'];
        yield ['simple/item name.xsd', 'relative'];
        yield ['ÄÖÜ/äöü.xsd', 'absolute'];
        yield ['東京/資料.xsd', 'relative'];
        yield ['simple/100%.xsd', 'absolute'];
        yield ['simple/item%20name.xsd', 'relative'];
        yield ['50% shared/item %20.xsd', 'uri'];
        yield ['with spaces/item name.xsd', 'uri'];
        yield ['with spaces/item.xsd', 'absolute'];
        yield ['with spaces/item.xsd', 'backslash'];
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    #[DataProvider('Paths')]
    public function LocalSchema(string $sPath, string $sKind): void
    {
        $path = str_replace('\\', '/', $this->sDirectory).'/'.$sPath;
        mkdir(dirname($path), 0770, true);
        copy($this->sDirectory.'/fields.xsd', dirname($path).'/fields.xsd');
        copy($this->sDirectory.'/item.xsd', $path);
        $reference = match ($sKind) {
            'absolute' => $path,
            'backslash' => str_replace('/', '\\', $path),
            'uri' => (str_starts_with($path, '/') ? 'file://' : 'file:///')
                .str_replace(['%', ' '], ['%25', '%20'], $path),
            default => $sPath,
        };
        $file = $this->sDirectory.'/item.xml';
        file_put_contents($file, '<item xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            .' xsi:noNamespaceSchemaLocation="'.$reference.'"><name>Example</name></item>');
        if ($sKind === 'uri') {
            $file = (str_starts_with($file, '/') ? 'file://' : 'file:///')
                .str_replace(['\\', '%', ' '], ['/', '%25', '%20'], $file);
        }
        self::assertTrue((new XmlSchemaValidator())->ValidateFile($file));
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function SchemaDtdAndLoaderRestoration(): void
    {
        $file = $this->sDirectory.'/item.xml';
        file_put_contents($file, '<item xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            .' xsi:noNamespaceSchemaLocation="item.xsd"/>');
        file_put_contents($this->sDirectory.'/item.xsd', '<!DOCTYPE schema><schema/>');
        $loader = libxml_get_external_entity_loader();
        $errors = libxml_use_internal_errors();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('prohibited schema DTD');
        try {
            (new XmlSchemaValidator())->ValidateFile($file);
        } finally {
            self::assertSame($loader, libxml_get_external_entity_loader());
            self::assertSame($errors, libxml_use_internal_errors());
        }
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function NestedDependencies(): void
    {
        $directory = $this->sDirectory;
        mkdir($directory.'/type library');
        $start = '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"';
        file_put_contents($directory.'/item.xsd', $start.'><xs:include schemaLocation="type library/root.xsd"/>'
            .'</xs:schema>');
        file_put_contents($directory.'/type library/root.xsd', $start.'><xs:include schemaLocation="../model.xsd"/>'
            .'</xs:schema>');
        file_put_contents($directory.'/model.xsd', $start.' xmlns:t="urn:types">'
            .'<xs:import namespace="urn:types" schemaLocation="type library/types.xsd"/>'
            .'<xs:element name="item" type="t:Name"/></xs:schema>');
        file_put_contents($directory.'/type library/types.xsd', $start
            .' targetNamespace="urn:types" xmlns:v="urn:values">'
            .'<xs:import namespace="urn:values" schemaLocation="../values.xsd"/>'
            .'<xs:simpleType name="Name"><xs:restriction base="v:Value"/></xs:simpleType></xs:schema>');
        file_put_contents($directory.'/values.xsd', $start.' targetNamespace="urn:values">'
            .'<xs:simpleType name="Value"><xs:restriction base="xs:string"/></xs:simpleType></xs:schema>');
        $file = $directory.'/item.xml';
        file_put_contents($file, '<item xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            .' xsi:noNamespaceSchemaLocation="item.xsd">Example</item>');
        $validator = new XmlSchemaValidator();
        self::assertTrue($validator->ValidateFile($file));
        unlink($directory.'/values.xsd');
        self::assertTrue($validator->ValidateFile($file));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot load schema');
        (new XmlSchemaValidator())->ValidateFile($file);
    }

    /** @return iterable<array{string, bool|string}> */
    public static function Documents(): iterable
    {
        $xsi = 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"';
        $document = '<item '.$xsi.' xsi:noNamespaceSchemaLocation="item.xsd"><name>Example</name></item>';
        return [
            [$document, true],
            [str_replace('<name>Example</name>', '', $document), 'XSD validation failed'],
            [str_replace('name>', 'unknown>', $document), 'XSD validation failed'],
            [str_replace('item.xsd', 'missing.xsd', $document), 'Cannot load schema'],
            [str_replace('item.xsd', 'broken.xsd', $document), 'Invalid schema XML'],
            [str_replace('item.xsd', 'invalid.xsd', $document), 'XSD validation failed'],
            ['<item/>', false],
            [str_replace('item.xsd', 'php://memory', $document), 'Unsupported schema URI'],
            ['<item xmlns="urn:item" '.$xsi.' xsi:schemaLocation="urn:other item.xsd"/>',
                'No schema for the root namespace'],
            ['<!DOCTYPE item [<!ENTITY example "test">]><item/>', 'prohibited DTD'],
            ['<item', 'Invalid XML'],
            ['<item '.$xsi.' xsi:schemaLocation="urn:example"/>', 'Invalid schemaLocation pairs'],
        ];
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[DataProvider('Documents')]
    #[Test]
    public function SchemaReference(string $sXml, bool|string $mExpected): void
    {
        $file = $this->sDirectory.'/item.xml';
        file_put_contents($file, $sXml);
        $validator = new XmlSchemaValidator();
        if (is_string($mExpected)) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage($mExpected);
        }
        self::assertSame($mExpected, $validator->ValidateFile($file));
    }

    /**
     * @throws \PHPUnit\Framework\Exception If the test cannot verify the expected result.
     * @throws \UnexpectedValueException If a directory cannot be traversed.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function ModulesWithoutSchemaDocuments(): void
    {
        $validator = new XmlSchemaValidator();
        $directory = $this->sDirectory;
        self::assertSame([], $validator->ValidateTree($directory));
        file_put_contents($directory.'/plain.xml', '<item/>');
        self::assertSame([], $validator->ValidateTree($directory));
        file_put_contents(
            $directory.'/datamodel.example.xml',
            '<item xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            .' xsi:noNamespaceSchemaLocation="item.xsd"><name>Example</name></item>'
        );
        self::assertCount(1, $validator->ValidateTree($directory));
    }

    /** @return iterable<array{string, string}> */
    public static function RequiredSchemas(): iterable
    {
        yield ['extension.xml', '<extension/>'];
        yield ['datamodel.example.xml', '<itop_design/>'];
        yield ['other.xml', '<item xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            .' xsi:noNamespaceSchemaLocation=""/>'];
    }

    /**
     * @throws \UnexpectedValueException If a directory cannot be traversed.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    #[DataProvider('RequiredSchemas')]
    public function MissingSchema(string $sFilename, string $sXml): void
    {
        file_put_contents($this->sDirectory.'/'.$sFilename, $sXml);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing schema reference');
        (new XmlSchemaValidator())->ValidateTree($this->sDirectory);
    }

    /**
     * @throws \PHPUnit\Framework\Exception If the test cannot verify the expected result.
     * @throws \RuntimeException If a required project input is missing or invalid.
     * @throws \UnexpectedValueException If a directory cannot be traversed.
     */
    #[Test]
    public function NamespaceAndTreeSelection(): void
    {
        $directory = $this->sDirectory;
        $validator = new XmlSchemaValidator();
        $xsi = 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"';
        file_put_contents(
            $directory.'/namespaced.xsd',
            '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:example">'
            .'<xs:element name="item" type="xs:string"/></xs:schema>'
        );
        file_put_contents(
            $directory.'/item.xml',
            '<item xmlns="urn:example" '.$xsi.' xsi:schemaLocation="urn:example namespaced.xsd">Example</item>'
        );
        self::assertTrue($validator->ValidateFile($directory.'/item.xml'));
        file_put_contents($directory.'/plain.xml', '<item/>');
        mkdir($directory.'/.dev');
        file_put_contents($directory.'/.dev/ignored.xml', '<invalid');
        self::assertCount(1, $validator->ValidateTree($directory));
    }
}
