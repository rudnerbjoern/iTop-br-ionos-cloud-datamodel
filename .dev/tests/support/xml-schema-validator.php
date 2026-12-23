<?php

/** Resolve XML schema dependencies offline within the local schema tree. */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests\Support;

use DOMDocument;
use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Validate module XML against local schemas and their permitted dependencies.
 *
 * @since 0.4.0
 */
final class XmlSchemaValidator
{
    /** @var array<string, string> Schemas are cached in memory for this test process only. */
    private array $aSchemas = [];

    /**
     * @param array<string, string> $aModules Module IDs mapped to their runtime directories.
     * @throws \UnexpectedValueException If a directory cannot be traversed.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    public function ValidateModules(array $aModules): void
    {
        foreach ($aModules as $directory) {
            $this->ValidateTree($directory);
        }
    }

    /**
     * @return list<string> Files successfully checked against their referenced schemas.
     * @throws \UnexpectedValueException If a directory cannot be traversed.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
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

    /**
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    public function ValidateFile(string $sFile, ?string $sExpectedSchema = null, ?string $sLocalSchema = null): bool
    {
        $previousErrors = libxml_use_internal_errors(true);
        $previousLoader = libxml_get_external_entity_loader();
        libxml_clear_errors();
        // Do not resolve entities while reading the module document.
        libxml_set_external_entity_loader(static fn() => null);
        try {
            $document = new DOMDocument();
            if (preg_match('~^file:~i', $sFile)) {
                $sFile = $this->FilePath($sFile);
            }
            $xml = file_get_contents($sFile);
            if (
                $xml === false || $xml === '' || !$document->loadXML($xml, LIBXML_NONET)
                || $document->doctype !== null || !$document->documentElement
            ) {
                throw new RuntimeException('Invalid XML or prohibited DTD: '.$sFile.' '.$this->Errors());
            }
            $root = $document->documentElement;
            $xsi = 'http://www.w3.org/2001/XMLSchema-instance';
            $schema = trim($root->getAttributeNS($xsi, 'noNamespaceSchemaLocation'));
            $locations = trim($root->getAttributeNS($xsi, 'schemaLocation'));
            if ($schema === '' && $locations !== '') {
                $pairs = preg_split('/\\s+/', $locations);
                if ($pairs === false || count($pairs) % 2 !== 0) {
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
            if ($schema === '') {
                if (
                    preg_match('/^(?:extension|datamodel\..+)\.xml$/i', basename($sFile))
                    || $root->localName === 'itop_design'
                    || $root->hasAttributeNS($xsi, 'noNamespaceSchemaLocation')
                    || $root->hasAttributeNS($xsi, 'schemaLocation')
                ) {
                    throw new RuntimeException('Missing schema reference: '.$sFile);
                }
                return false;
            }
            if ($sExpectedSchema !== null) {
                if ($schema !== $sExpectedSchema || $sLocalSchema === null || !is_file($sLocalSchema)) {
                    throw new RuntimeException('Unexpected or unavailable schema for '.$sFile);
                }
                $schema = realpath($sLocalSchema)
                    ?: throw new RuntimeException('Cannot resolve local schema for '.$sFile);
            }
            $file = realpath($sFile) ?: $sFile;
            $schema = $this->Resolve($schema, str_replace('\\', '/', $file));
            $source = $this->LoadSchema($schema);
            libxml_set_external_entity_loader(function ($public, string $system) {
                $content = $this->LoadSchema($system);
                $stream = fopen('php://memory', 'r+');
                if (!$stream || fwrite($stream, $content) !== strlen($content)) {
                    throw new RuntimeException('Cannot buffer schema: '.$system);
                }
                rewind($stream);
                return $stream;
            });
            // Passing an encoded file URI to schemaValidate() can escape its percent signs again.
            if (!@$document->schemaValidateSource($source)) {
                throw new RuntimeException('XSD validation failed: '.$sFile.' '.$this->Errors());
            }
            return true;
        } finally {
            libxml_clear_errors();
            libxml_set_external_entity_loader($previousLoader);
            libxml_use_internal_errors($previousErrors);
        }
    }

    private function Resolve(string $sReference, string $sBase): string
    {
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $sReference) && !preg_match('~^[a-z]:[\\\\/]~i', $sReference)) {
            return $sReference;
        }
        if (preg_match('~^https?://[^/]+~i', $sBase, $origin)) {
            return str_starts_with($sReference, '/') ? $origin[0].$sReference : dirname($sBase).'/'.$sReference;
        }
        $path = str_replace('\\', '/', $sReference);
        if (!preg_match('~^(?:[a-z]:/|/)~i', $path)) {
            $path = dirname($sBase).'/'.$path;
        }
        // Only native path components need encoding. A literal %20 belongs to the filename.
        $uri = str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($path));
        return (str_starts_with($path, '/') ? 'file://' : 'file:///').$uri;
    }

    /**
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    private function FilePath(string $sUri): string
    {
        if (!preg_match('~^file://(?:localhost)?(/.*)$~iD', $sUri, $matches)) {
            throw new RuntimeException('Unsupported schema URI: '.$sUri);
        }
        $path = str_replace('\\', '/', rawurldecode($matches[1]));
        if (str_starts_with($path, '//') || str_contains($path, "\0")) {
            throw new RuntimeException('Unsupported schema URI: '.$sUri);
        }
        return preg_match('~^/[a-z]:/~i', $path) ? substr($path, 1) : $path;
    }

    /**
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    private function LoadSchema(string $sUri): string
    {
        if (isset($this->aSchemas[$sUri])) {
            return $this->aSchemas[$sUri];
        }
        $location = $this->FilePath($sUri);
        // All schema reads, including transitive dependencies, stay offline.
        $source = @file_get_contents($location);
        if ($source === false || $source === '' || str_contains($source, '<!DOCTYPE')) {
            throw new RuntimeException('Cannot load schema or prohibited schema DTD: '.$sUri);
        }
        $document = new DOMDocument();
        if (!$document->loadXML($source, LIBXML_NONET) || $document->doctype !== null) {
            throw new RuntimeException('Invalid schema XML: '.$sUri.' '.$this->Errors());
        }
        // Memory streams have no base URI. Resolve each dependency against its own schema.
        foreach (['include', 'import', 'redefine'] as $kind) {
            foreach ($document->getElementsByTagNameNS('http://www.w3.org/2001/XMLSchema', $kind) as $dependency) {
                $reference = $dependency->getAttribute('schemaLocation');
                if ($reference !== '') {
                    $dependency->setAttribute('schemaLocation', $this->Resolve($reference, $location));
                }
            }
        }
        return $this->aSchemas[$sUri] = $document->saveXML()
            ?: throw new RuntimeException('Cannot serialize schema: '.$sUri);
    }

    private function Errors(): string
    {
        return implode('; ', array_map(
            static fn($error): string => 'line '.$error->line.': '.trim($error->message),
            libxml_get_errors(),
        ));
    }
}
