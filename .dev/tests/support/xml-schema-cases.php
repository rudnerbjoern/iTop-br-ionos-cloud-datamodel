<?php

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests\Support;

use RuntimeException;

/** Exercise both validator copies using local schemas; Native/Unit require no network. */
function RunSchemaRegressions(callable $validate, callable $validateTree, string $sTemporary): int
{
    $directory = $sTemporary.'/schemas-'.bin2hex(random_bytes(6));
    mkdir($directory, 0770, true);
    $xsi = 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"';
    $document = '<item '.$xsi.' xsi:noNamespaceSchemaLocation="item.xsd"><name>Example</name></item>';
    $cases = [
        [$document, true],
        [str_replace('<name>Example</name>', '', $document), 'XSD validation failed'],
        [str_replace('<name>', '<unknown>', str_replace('</name>', '</unknown>', $document)), 'XSD validation failed'],
        [str_replace('item.xsd', 'missing.xsd', $document), 'Cannot load schema'],
        [str_replace('item.xsd', 'broken.xsd', $document), 'Invalid schema XML'],
        [str_replace('item.xsd', 'invalid.xsd', $document), 'XSD validation failed'],
        ['<item/>', false],
        ['<!DOCTYPE item [<!ENTITY example "test">]><item/>', 'prohibited DTD'],
        ['<item', 'Invalid XML'],
        ['<item '.$xsi.' xsi:schemaLocation="urn:example"/>', 'Invalid schemaLocation pairs'],
    ];
    try {
        file_put_contents($directory.'/item.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            .'<xs:include schemaLocation="fields.xsd"/><xs:element name="item" type="ItemType"/></xs:schema>');
        file_put_contents($directory.'/fields.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            .'<xs:complexType name="ItemType"><xs:sequence><xs:element name="name" type="xs:string"/>'
            .'</xs:sequence></xs:complexType></xs:schema>');
        file_put_contents($directory.'/broken.xsd', '<invalid');
        file_put_contents($directory.'/invalid.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
            .'<xs:element name="item" type="UnknownType"/></xs:schema>');
        foreach ($cases as [$xml, $expected]) {
            file_put_contents($directory.'/item.xml', $xml);
            $error = null;
            try {
                $actual = $validate($directory.'/item.xml');
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }
            if (
                is_string($expected)
                    ? ($error === null || !str_contains($error, $expected))
                    : ($error !== null || $actual !== $expected)
            ) {
                throw new RuntimeException('Schema regression failed: '.($error ?? 'unexpected validation result'));
            }
        }
        file_put_contents(
            $directory.'/namespaced.xsd',
            '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:example">'
            .'<xs:element name="item" type="xs:string"/></xs:schema>'
        );
        file_put_contents(
            $directory.'/item.xml',
            '<item xmlns="urn:example" '.$xsi.' xsi:schemaLocation="urn:example namespaced.xsd">Example</item>'
        );
        if (!$validate($directory.'/item.xml')) {
            throw new RuntimeException('Namespaced schema reference was not checked.');
        }
        file_put_contents($directory.'/plain.xml', '<item/>');
        mkdir($directory.'/.dev');
        file_put_contents($directory.'/.dev/ignored.xml', '<invalid');
        if (count($validateTree($directory)) !== 1) {
            throw new RuntimeException('Discover every schema reference, skip unreferenced files and private tests.');
        }
    } finally {
        foreach (glob($directory.'/.dev/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($directory.'/.dev')) {
            rmdir($directory.'/.dev');
        }
        foreach (glob($directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
    return count($cases) + 2;
}
