<?php

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests\Support;

use DOMDocument;
use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class XmlSchemaValidator
{
    /** @var array<string, string> Schemas are cached in memory for this test process only. */
    private array $aSchemas = [];

    /** @return list<string> Files successfully checked against their referenced schemas. */
    public function ValidateTree(string $sDirectory): array
    {
        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($sDirectory, FilesystemIterator::SKIP_DOTS),
            static fn($file): bool => !$file->isLink()
                && (!$file->isDir() || (!str_starts_with($file->getFilename(), '.')
                    && !in_array($file->getFilename(), ['vendor', 'node_modules'], true))),
        ));
        $validated = [];
        foreach ($files as $file) {
            if (
                $file->isFile() && preg_match('/\\.xml(?:\\.dist)?$/i', $file->getFilename())
                && $this->ValidateFile($file->getPathname())
            ) {
                $validated[] = $file->getPathname();
            }
        }
        return $validated;
    }

    public function ValidateFile(string $sFile, ?string $sExpectedSchema = null, ?string $sLocalSchema = null): bool
    {
        $previousErrors = libxml_use_internal_errors(true);
        $previousLoader = libxml_get_external_entity_loader();
        libxml_clear_errors();
        // Do not resolve entities while reading the module document.
        libxml_set_external_entity_loader(static fn() => null);
        try {
            $document = new DOMDocument();
            if (!$document->loadXML(file_get_contents($sFile), LIBXML_NONET) || $document->doctype !== null) {
                throw new RuntimeException('Invalid XML or prohibited DTD: '.$sFile.' '.$this->Errors());
            }
            $root = $document->documentElement;
            $xsi = 'http://www.w3.org/2001/XMLSchema-instance';
            $schema = trim($root->getAttributeNS($xsi, 'noNamespaceSchemaLocation'));
            $locations = trim($root->getAttributeNS($xsi, 'schemaLocation'));
            if ($schema === '' && $locations !== '') {
                $pairs = preg_split('/\\s+/', $locations);
                if (count($pairs) % 2 !== 0) {
                    throw new RuntimeException('Invalid schemaLocation pairs: '.$sFile);
                }
                for ($index = 0; $index < count($pairs); $index += 2) {
                    if ($pairs[$index] === $root->namespaceURI) {
                        $schema = $pairs[$index + 1];
                    }
                }
                if ($schema === '') {
                    throw new RuntimeException('No schema for the root namespace: '.$sFile);
                }
            }
            // Production descriptors must point to the exact schema pinned for this file.
            if ($sExpectedSchema !== null) {
                if ($schema !== $sExpectedSchema || $sLocalSchema === null || !is_file($sLocalSchema)) {
                    throw new RuntimeException('Unexpected or unavailable schema for '.$sFile);
                }
                $schema = realpath($sLocalSchema);
                if ($schema === false) {
                    throw new RuntimeException('Cannot resolve local schema for '.$sFile);
                }
            }
            if ($schema === '') {
                return false;
            }
            if (!preg_match('~^(?:[a-z][a-z0-9+.-]*:|/)~i', $schema)) {
                $schema = dirname($sFile).'/'.$schema;
            }
            if (!preg_match('~^(?:https?|file)://~i', $schema)) {
                $schema = 'file://'.(str_starts_with($schema, '/') ? '' : '/')
                    .str_replace(['\\', ' '], ['/', '%20'], $schema);
            }
            // Keep schema reads and relative imports offline.
            libxml_set_external_entity_loader(function ($public, string $system, array $context) {
                if (preg_match('~^[a-z]:[\\\\/]~i', $system)) {
                    $system = 'file:///'.str_replace('\\', '/', $system);
                }
                $scheme = parse_url($system, PHP_URL_SCHEME);
                if (
                    $scheme !== null && $scheme !== false && strlen($scheme) > 1
                    && $scheme !== 'file'
                ) {
                    throw new RuntimeException('Unsupported schema URI: '.$system);
                }
                if (!isset($this->aSchemas[$system])) {
                    // Convert stream warnings into an explicit, blocking test failure.
                    $source = @file_get_contents($system);
                    if ($source === false || str_contains($source, '<!DOCTYPE')) {
                        throw new RuntimeException('Cannot load schema or prohibited schema DTD: '.$system);
                    }
                    $schemaDocument = new DOMDocument();
                    if (!$schemaDocument->loadXML($source, LIBXML_NONET)) {
                        throw new RuntimeException('Invalid schema XML: '.$system.' '.$this->Errors());
                    }
                    // Memory streams have no base URI: preserve relative imports explicitly.
                    foreach (['include', 'import', 'redefine'] as $kind) {
                        foreach (
                            $schemaDocument->getElementsByTagNameNS(
                                'http://www.w3.org/2001/XMLSchema',
                                $kind
                            ) as $dependency
                        ) {
                            $location = $dependency->getAttribute('schemaLocation');
                            if ($location === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $location)) {
                                continue;
                            }
                            if (!str_starts_with($location, '/')) {
                                $location = dirname($system).'/'.$location;
                            }
                            $dependency->setAttribute('schemaLocation', $location);
                        }
                    }
                    $this->aSchemas[$system] = $schemaDocument->saveXML();
                }
                $stream = fopen('php://memory', 'r+');
                fwrite($stream, $this->aSchemas[$system]);
                rewind($stream);
                return $stream;
            });
            // Invalid schema warnings are reported through the blocking exception and libxml details.
            if (!@$document->schemaValidate($schema)) {
                throw new RuntimeException('XSD validation failed: '.$sFile.' '.$this->Errors());
            }
            return true;
        } finally {
            libxml_clear_errors();
            libxml_set_external_entity_loader($previousLoader);
            libxml_use_internal_errors($previousErrors);
        }
    }

    private function Errors(): string
    {
        return implode('; ', array_map(
            static fn($error): string => 'line '.$error->line.': '.trim($error->message),
            libxml_get_errors(),
        ));
    }
}
