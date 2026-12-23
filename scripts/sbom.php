<?php

/**
 * Add native iTop registrations to the CycloneDX document produced by Syft.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel;

use JsonException;
use RuntimeException;
use BR\IonosCloud\Datamodel\Tests\BundleFiles;

require_once __DIR__.'/release-version.php';
require_once __DIR__.'/../.dev/tests/support/bundle-files.php';

/**
 * Run a pinned binary without a shell and propagate scanner and validator failures.
 *
 * @param list<string> $aCommand Executable and its arguments.
 * @throws RuntimeException If the tool cannot complete successfully.
 */
function RunSbomTool(array $aCommand): void
{
    $aCommand[0] = realpath($aCommand[0]) ?: throw new RuntimeException('Missing SBOM tool.');
    $process = proc_open($aCommand, [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException(basename($aCommand[0]).' failed.');
    }
}

/**
 * Capture only the native registration data from one trusted package file in a fresh PHP process.
 *
 * @return array{string,string,list<string>,string} Identity, iTop minimum, dependencies and installer condition.
 * @throws RuntimeException If the registration cannot be captured.
 * @throws JsonException If the registration output is invalid JSON.
 */
function ReadSbomRegistration(string $sFile): array
{
    $stub = realpath(__DIR__.'/../.dev/tests/support/module-capture.php');
    $file = realpath($sFile);
    if (!$stub || !$file) {
        throw new RuntimeException('Missing module capture input.');
    }
    $capture = <<<'PHP'
        require $argv[1];
        require $argv[2];
        if (count(SetupWebPage::$aModules) !== 1) {
            exit(1);
        }
        $id = array_key_first(SetupWebPage::$aModules);
        $data = SetupWebPage::$aModules[$id];
        echo json_encode([
            $id, $data['itop_version'] ?? '', $data['dependencies'] ?? [], $data['auto_select'] ?? '',
        ], JSON_THROW_ON_ERROR);
        PHP;
    $process = proc_open([
        PHP_BINARY, '-n', '-d', 'open_basedir="'.dirname($stub).PATH_SEPARATOR.dirname($file).'"',
        '-d', 'allow_url_fopen=0', '-r', $capture, '--', $stub, $file,
    ], [STDIN, ['pipe', 'w'], STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start module capture.');
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0 || !$output) {
        throw new RuntimeException('Cannot capture '.basename($sFile));
    }
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Validate the descriptor independently of how the PHP registration is written.
 *
 * @throws RuntimeException If the bundle descriptor is invalid.
 */
function SbomVersion(\SimpleXMLElement $oXml): string
{
    $version = (string) $oXml->version;
    $date = (string) $oXml->release_date;
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (
        $oXml->getName() !== 'extension' || (string) $oXml->extension_code !== IONOS_MODULE
        || count($oXml->extension_code) !== 1 || count($oXml->version) !== 1 || count($oXml->release_date) !== 1
        || !$parsed || $parsed->format('Y-m-d') !== $date
        || count($oXml->modules) !== 1 || (string) $oXml->modules['type'] !== 'array'
    ) {
        throw new RuntimeException('Invalid bundle descriptor.');
    }
    $ids = [];
    foreach ($oXml->modules->module as $entry) {
        $ids[] = (string) $entry->id;
        if (count($entry->id) !== 1 || count($entry->version) !== 1 || (string) $entry->version !== $version) {
            throw new RuntimeException('Inconsistent module version.');
        }
    }
    sort($ids);
    if ($ids !== [IONOS_MODULE]) {
        throw new RuntimeException('Expected the IONOS module.');
    }
    return ReleaseBranchVersion('release/'.$version);
}

/**
 * Collect positive module references without evaluating versions or choosing an alternative.
 * The original expression remains authoritative. Negated tests do not require installation.
 *
 * @return array<string,string> Module names mapped to their CycloneDX scope.
 * @throws RuntimeException If the dependency groups are unbalanced.
 */
function SbomModuleTargets(string $sExpression): array
{
    $targets = $stack = [];
    $negative = $negate = $alternative = false;
    preg_match_all('/\|\||[()]|[^()&|\s]+/', $sExpression, $tokens);
    foreach ($tokens[0] as $token) {
        if ($token === '!') {
            $negate = !$negate;
            continue;
        }
        if ($token === '(') {
            $stack[] = [$targets, $negative, $alternative];
            $negative = $negative !== $negate;
            $targets = [];
            $alternative = false;
        } elseif ($token === ')') {
            $group = $targets;
            $optional = $alternative;
            $context = array_pop($stack) ?? throw new RuntimeException('Unbalanced iTop dependency expression.');
            [$targets, $negative, $alternative] = $context;
            foreach ($group as $name => $scope) {
                if (($targets[$name] ?? null) !== 'required') {
                    $targets[$name] = $optional ? 'optional' : $scope;
                }
            }
        } elseif (in_array(strtolower($token), ['||', 'or', 'xor'], true)) {
            $alternative = true;
        } elseif ($negative === $negate && str_contains($token, '/')) {
            $targets[explode('/', $token, 2)[0]] = 'required';
        }
        $negate = false;
    }
    if ($stack !== []) {
        throw new RuntimeException('Unbalanced iTop dependency expression.');
    }
    return $alternative ? array_fill_keys(array_keys($targets), 'optional') : $targets;
}

/**
 * Reject local paths, private endpoints and credentials without rewriting public links.
 *
 * @param array<string,mixed> $aBom CycloneDX document.
 * @throws RuntimeException If private content is found.
 */
function CheckSbomPrivacy(array $aBom): void
{
    array_walk_recursive($aBom, static function ($value): void {
        if (!is_string($value)) {
            return;
        }
        $text = rawurldecode($value);
        $link = '~(?:[a-z][a-z0-9+.-]*:)?//[^\s<>"\']+~i';
        $plain = preg_replace($link, '', $text) ?? throw new RuntimeException('Cannot inspect SBOM links.');
        $credential = '~(?:^|[?&;\s])(?:[\w-]*token|api[_-]?key|password|(?:x-amz-)?signature|secret)=[^&\s]~i';
        if (
            preg_match('~\bfile:/{1,3}|(?:^|[/\\\\])(?:itop-)?architecture-handbook(?:[./\\\\]|$)~i', $text)
            || preg_match('~(?:^|[\s=(])(?:[a-z]:[\\\\/]|\\\\\\\\|/(?!/|\s|$)|\.tmp/)~i', $plain)
            || preg_match('~(?:^|authorization:\s*)(?:bearer|basic)\s+[a-z0-9+/_=-]{8,}~i', $text)
            || preg_match($credential, $text)
        ) {
            throw new RuntimeException('Private reference, credential or local path in SBOM.');
        }
        preg_match_all($link, $text, $urls);
        foreach ($urls[0] as $url) {
            $parts = parse_url($url);
            $host = strtolower(trim($parts['host'] ?? '', '[].'));
            if (
                isset($parts['user']) || isset($parts['pass'])
                || preg_match('/(?:^|\.)(?:localhost|local|internal|intranet|lan|corp)$/', $host)
                || (filter_var($host, FILTER_VALIDATE_IP)
                    && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE))
            ) {
                throw new RuntimeException('Private endpoint or credentials in SBOM link.');
            }
        }
    });
}

/**
 * Index native edges once, translating only references for the bundle and merged lock evidence.
 *
 * @param list<array{ref:string,dependsOn?:list<string>,provides?:list<string>}> $aDependencies Scanner edges.
 * @param array<string,string> $aAliases Reference aliases.
 * @return array<string,array{ref:string,dependsOn?:list<string>,provides?:list<string>}>
 */
function SbomRelationships(array $aDependencies, array $aAliases): array
{
    $graph = [];
    foreach ($aDependencies as $row) {
        $ref = $aAliases[$row['ref']] ?? $row['ref'];
        $graph[$ref] ??= ['ref' => $ref];
        foreach (['dependsOn', 'provides'] as $field) {
            if (isset($row[$field])) {
                $graph[$ref][$field] ??= [];
                foreach ($row[$field] as $target) {
                    $graph[$ref][$field][] = $aAliases[$target] ?? $target;
                }
            }
        }
    }
    return $graph;
}

/**
 * Never silently overwrite a duplicate reference, including those outside the package list.
 *
 * @param array<string,mixed> $aBom CycloneDX document.
 * @throws RuntimeException If any reference is missing or duplicated.
 */
function CheckSbomReferences(array $aBom): void
{
    $seen = [];
    array_walk_recursive($aBom, static function ($value, $key) use (&$seen): void {
        if ($key === 'bom-ref') {
            if (!is_string($value) || $value === '' || isset($seen[$value])) {
                throw new RuntimeException('Duplicate or missing BOM reference.');
            }
            $seen[$value] = true;
        }
    });
}

/**
 * Merge declared requirements with scanner relationships and verify the resulting runtime graph.
 *
 * @param array<string,mixed> $aBom CycloneDX document.
 * @param array<string,list<string>> $aEdges Additional dependencies.
 * @throws RuntimeException If graph validation fails.
 */
function CompleteSbomGraph(array &$aBom, array $aEdges): void
{
    CheckSbomReferences($aBom);
    $refs = ['bundle' => true];
    foreach ($aBom['components'] as $component) {
        if (empty($component['bom-ref'])) {
            throw new RuntimeException('Missing component reference.');
        }
        $refs[$component['bom-ref']] = true;
    }
    $graph = $aBom['dependencies'];
    foreach ($aEdges as $ref => $targets) {
        $graph[$ref] ??= ['ref' => $ref];
        $graph[$ref]['dependsOn'] = [...($graph[$ref]['dependsOn'] ?? []), ...$targets];
    }
    foreach ($graph as $ref => $row) {
        foreach (['dependsOn', 'provides'] as $field) {
            if (isset($row[$field])) {
                $graph[$ref][$field] = array_values(array_unique($row[$field]));
            }
        }
        foreach ([$ref, ...($row['dependsOn'] ?? []), ...($row['provides'] ?? [])] as $endpoint) {
            if (!isset($refs[$endpoint])) {
                throw new RuntimeException('Unknown dependency endpoint.');
            }
        }
    }
    $pending = ['bundle'];
    $seen = [];
    while ($pending) {
        $ref = array_pop($pending);
        if (!isset($seen[$ref])) {
            $seen[$ref] = true;
            array_push($pending, ...($graph[$ref]['dependsOn'] ?? []));
        }
    }
    foreach ($aBom['components'] as $component) {
        if ($component['type'] !== 'file' && !isset($seen[$component['bom-ref']])) {
            throw new RuntimeException('Unreachable dependency: '.$component['name']);
        }
    }
    $aBom['dependencies'] = array_values($graph);
}

/**
 * Read the package evidence or generated inventory.
 *
 * @throws RuntimeException If the file cannot be read.
 */
function ReadSbomFile(string $sPath): string
{
    $contents = file_get_contents($sPath);
    if ($contents === false) {
        throw new RuntimeException('Cannot read '.basename($sPath).'.');
    }
    return $contents;
}

/**
 * Keep installed Syft components by reference, using package manifests only to fill missing edges.
 *
 * @param array<string,mixed> $aBom CycloneDX document.
 * @param array<string,string> $aModules Packaged module directories.
 * @param array<string,list<string>> $aEdges Additional dependencies keyed by BOM reference.
 * @return list<array<string,mixed>> Libraries, external requirements and their supporting file evidence.
 * @throws RuntimeException If the package evidence is ambiguous.
 * @throws JsonException If the package evidence is invalid JSON.
 */
function ShippedLibraries(string $sRoot, array &$aBom, array &$aEdges, array $aModules): array
{
    CheckSbomReferences($aBom);
    $product = $aBom['metadata']['component']['bom-ref'] ?? throw new RuntimeException('Missing product reference.');
    $aliases = [$product => 'bundle'];
    $components = $packages = $requires = $owners = $declared = [];
    foreach ($aBom['components'] ?? [] as $component) {
        $directory = null;
        $ref = $component['bom-ref'] ?? throw new RuntimeException('Missing Syft component reference.');
        if (
            !is_string($ref) || str_starts_with($ref, 'external:') || str_starts_with($ref, 'module:')
            || $ref === 'bundle'
        ) {
            throw new RuntimeException('Conflicting scanner reference.');
        }
        if ($component['type'] === 'file') {
            $component['name'] = ltrim($component['name'], '/');
            $components[$ref] = $component;
            continue;
        }
        if (($component['version'] ?? '') === 'UNKNOWN') {
            unset($component['version']);
        }
        $component['properties'] ??= [];
        foreach ($component['properties'] as &$property) {
            if (str_starts_with($property['name'], 'syft:location:')) {
                $property['value'] = ltrim($property['value'], '/');
            }
        }
        unset($property);
        $properties = array_column($component['properties'], 'value', 'name');
        $catalog = $properties['syft:package:foundBy'] ?? '';
        $path = ltrim($properties['syft:location:0:path'] ?? '', '/');
        if ($path === '' || str_contains($path, '..') || !is_file("$sRoot/$path")) {
            throw new RuntimeException('Missing package evidence for '.$component['name']);
        }
        $module = explode('/', $path)[0];
        $owner = isset($aModules[$module]) ? "module:$module" : 'bundle';
        $name = $component['name'];
        if (isset($component['group']) && str_starts_with($component['group'], '@')) {
            $name = $component['group'].'/'.$name;
        }
        $key = ($properties['syft:package:type'] ?? '').':'.$name;
        if (in_array($catalog, ['php-composer-lock-cataloger', 'javascript-lock-cataloger'], true)) {
            $declared[$ref] = [$key, $component['version'] ?? null, $owner];
            continue;
        }
        $packages[$key][] = $ref;
        $owners[$ref] = $owner;
        if ($catalog === 'php-composer-installed-cataloger') {
            $installed = json_decode(ReadSbomFile("$sRoot/$path"), true, 512, JSON_THROW_ON_ERROR);
            $entries = array_column($installed['packages'] ?? $installed, null, 'name');
            $directory = dirname("$sRoot/$path", 2).'/'.$name;
            if (!isset($entries[$name]) || !is_dir($directory) || str_contains($name, '..')) {
                throw new RuntimeException("Missing installed Composer package: $name");
            }
            $requires[$ref] = ['php-composer', $entries[$name]['require'] ?? []];
        } elseif ($catalog === 'javascript-package-cataloger') {
            $manifest = json_decode(ReadSbomFile("$sRoot/$path"), true, 512, JSON_THROW_ON_ERROR);
            $requires[$ref] = ['npm', $manifest['dependencies'] ?? []];
            $directory = dirname("$sRoot/$path");
        }
        if ($directory !== null) {
            $shipped = false;
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->isFile() && !in_array($file->getFilename(), ['package.json', 'composer.json'], true)) {
                    $shipped = true;
                    break;
                }
            }
            if (!$shipped) {
                throw new RuntimeException("No shipped files for $name");
            }
        }
        $component['properties'][] = ['name' => 'itop:delivery', 'value' => 'bundled'];
        $components[$ref] = $component;
    }

    // A lock entry is evidence about a version, not a second copy of the installed library.
    foreach ($declared as $ref => [$key, $version, $owner]) {
        $matches = [];
        foreach ($packages[$key] ?? [] as $candidate) {
            if ($owners[$candidate] === $owner && ($components[$candidate]['version'] ?? null) === $version) {
                $matches[] = $candidate;
            }
        }
        if (count($matches) !== 1) {
            throw new RuntimeException("No unique installation evidence for lock entry $key $version.");
        }
        $aliases[$ref] = $matches[0];
    }
    $graph = SbomRelationships($aBom['dependencies'] ?? [], $aliases);
    $aBom['dependencies'] = $graph;

    // A module may depend on separately supplied libraries even when it ships no vendor directory.
    foreach (['bundle' => $sRoot, ...$aModules] as $name => $directory) {
        if (is_file("$directory/composer.json")) {
            $manifest = json_decode(ReadSbomFile("$directory/composer.json"), true, 512, JSON_THROW_ON_ERROR);
            $owner = $name === 'bundle' ? 'bundle' : "module:$name";
            $requires[$owner] = ['php-composer', $manifest['require'] ?? []];
        }
    }
    foreach ($requires as $ref => [$type, $requirements]) {
        foreach ($requirements as $name => $constraint) {
            $key = "$type:$name";
            $candidates = $packages[$key] ?? [];
            $native = array_intersect($graph[$ref]['dependsOn'] ?? [], $candidates);
            if ($native) {
                continue;
            }
            $owner = $owners[$ref] ?? $ref;
            $local = array_filter($candidates, static fn ($id) => $owners[$id] === $owner);
            $matches = $local ?: $candidates;
            if (count($matches) > 1 || preg_match('/^\d+\.\d+\.\d+$/D', $constraint)) {
                $matches = array_filter(
                    $matches,
                    static fn ($id) => ($components[$id]['version'] ?? null) === $constraint
                );
            }
            if (!$candidates) {
                $target = "external:$key";
                $components[$target] ??= [
                    'type' => 'library', 'bom-ref' => $target, 'name' => $name, 'scope' => 'required',
                    'properties' => [['name' => 'itop:delivery', 'value' => 'external']],
                ];
                $components[$target]['properties'][] = [
                    'name' => 'itop:dependency', 'value' => "$ref requires $key $constraint",
                ];
            } elseif (count($matches) === 1) {
                $target = reset($matches) ?: throw new RuntimeException('Missing dependency reference.');
            } else {
                throw new RuntimeException("Ambiguous dependency for $ref: $key.");
            }
            $aEdges[$ref][] = $target;
        }
    }
    $linked = [];
    foreach ([...array_values($aEdges), ...array_column($graph, 'dependsOn')] as $targets) {
        foreach ($targets as $target) {
            $linked[$target] = true;
        }
    }
    foreach (array_diff_key($owners, $linked) as $ref => $owner) {
        $aEdges[$owner][] = $ref;
    }
    return array_values($components);
}

/**
 * Generate, enrich and validate the BOM before it can become a local artifact.
 *
 * @param string $sRoot Extracted package directory.
 * @param string $sZip Exact package archive.
 * @param string $sCommit Git revision archived by the caller.
 * @param string $sScanner Verified Syft executable.
 * @param string $sValidator Verified CycloneDX CLI executable.
 * @param string $sOutput Temporary JSON output file.
 * @return string Validated bundle version.
 * @throws RuntimeException If package metadata, references or validation fail.
 * @throws JsonException If the CycloneDX document is invalid JSON.
 */
function BuildSbom(
    string $sRoot,
    string $sZip,
    string $sCommit,
    string $sScanner,
    string $sValidator,
    string $sOutput
): string {
    $start = hrtime(true);
    $hash = is_file($sZip) ? hash_file('sha256', $sZip) : false;
    if ($hash === false) {
        throw new RuntimeException('Missing package archive.');
    }
    $xml = simplexml_load_file("$sRoot/extension.xml", \SimpleXMLElement::class, LIBXML_NONET);
    if (!$xml) {
        throw new RuntimeException('Cannot read the bundle descriptor.');
    }
    $version = SbomVersion($xml);
    $id = (string) $xml->extension_code;
    $minimum = (string) $xml->itop_version_min;
    if (count($xml->itop_version_min) !== 1 || !preg_match('/^\d+\.\d+\.\d+$/D', $minimum)) {
        throw new RuntimeException('Invalid minimum iTop version.');
    }
    $modules = BundleFiles::Modules($sRoot);
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($sRoot)) as $registration) {
        if (fnmatch('module.*.php', $registration->getFilename())) {
            $module = basename($registration->getPath());
            if (
                !isset($modules[$module])
                || realpath("$sRoot/$module/module.$module.php") !== $registration->getRealPath()
            ) {
                throw new RuntimeException('Undeclared registration in package.');
            }
        }
    }
    RunSbomTool([
        $sScanner, 'scan', "dir:$sRoot", '--config', '.dev/syft.yaml', '--quiet',
        '--source-name', $id, '--source-version', $version, '-o', 'cyclonedx-json@1.7='.$sOutput,
    ]);
    $bom = json_decode(ReadSbomFile($sOutput), true, 512, JSON_THROW_ON_ERROR);
    $product = &$bom['metadata']['component'];
    if (
        $bom['specVersion'] !== '1.7' || $product['name'] !== $id || $product['version'] !== $version
        || !preg_match('/^[a-f0-9]{40}$/D', $sCommit)
    ) {
        throw new RuntimeException('Unexpected scan identity or revision.');
    }
    $aEdges = ['bundle' => ['external:itop']];
    $components = ShippedLibraries($sRoot, $bom, $aEdges, $modules);
    $product['type'] = 'application';
    $product['bom-ref'] = 'bundle';
    $product['hashes'] = [['alg' => 'SHA-256', 'content' => $hash]];
    $product['pedigree'] = ['commits' => [['uid' => $sCommit]]];
    $product['properties'] = [['name' => 'itop:minimumVersion', 'value' => $minimum]];
    $licence = 'https://www.gnu.org/licenses/gpl-3.0.en.html';
    if (preg_match('/GNU GENERAL PUBLIC LICENSE\s+Version 3, 29 June 2007/', ReadSbomFile("$sRoot/LICENSE"))) {
        $product['licenses'] = [['license' => ['name' => 'GNU General Public License v3.0', 'url' => $licence]]];
    }
    $external = ['itop' => 'required'];
    foreach ($modules as $name => $directory) {
        $sFile = "$directory/module.$name.php";
        [$identity, $itop, $dependencies, $autoSelect] = ReadSbomRegistration($sFile);
        if ($identity !== "$name/$version") {
            throw new RuntimeException("Unexpected registration in $name.");
        }
        $ref = "module:$name";
        $aEdges['bundle'][] = $ref;
        $aEdges[$ref][] = 'external:itop';
        $module = [
            'type' => 'library', 'bom-ref' => $ref, 'name' => $name, 'version' => $version,
            'properties' => [
                ['name' => 'itop:delivery', 'value' => 'bundled'],
                ['name' => 'itop:minimumVersion', 'value' => $itop],
            ],
        ];
        if (
            isset($product['licenses'])
            && preg_match('~@license\s+'.preg_quote($licence, '~').'~', ReadSbomFile($sFile))
        ) {
            $module['licenses'] = $product['licenses'];
        }
        if ($autoSelect !== '') {
            $module['properties'][] = ['name' => 'itop:autoSelect', 'value' => $autoSelect];
        }
        foreach ($dependencies as $expression) {
            $module['properties'][] = ['name' => 'itop:dependency', 'value' => $expression];
            foreach (SbomModuleTargets($expression) as $target => $scope) {
                if (isset($modules[$target])) {
                    $aEdges[$ref][] = "module:$target";
                } else {
                    if (($external[$target] ?? null) !== 'required') {
                        $external[$target] = $scope;
                    }
                    $aEdges[$ref][] = "external:$target";
                }
            }
        }
        $components[] = $module;
    }
    foreach ($external as $name => $scope) {
        $components[] = [
            'type' => $name === 'itop' ? 'framework' : 'library',
            'bom-ref' => "external:$name", 'name' => $name, 'scope' => $scope,
            'properties' => [['name' => 'itop:delivery', 'value' => 'external']],
        ];
    }
    $bom['components'] = $components;
    CompleteSbomGraph($bom, $aEdges);
    CheckSbomPrivacy($bom);
    $json = json_encode($bom, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (file_put_contents($sOutput, $json."\n") === false) {
        throw new RuntimeException('Cannot write the CycloneDX document.');
    }
    $validation = hrtime(true);
    $validatedOutput = realpath($sOutput) ?: throw new RuntimeException('Missing CycloneDX output.');
    RunSbomTool([
        $sValidator, 'validate', '--input-file', $validatedOutput, '--input-format', 'json',
        '--input-version', 'v1_7', '--fail-on-errors',
    ]);
    if (ReadSbomFile($sOutput) !== $json."\n" || hash_file('sha256', $sZip) !== $hash) {
        throw new RuntimeException('Inventory or archive changed during validation.');
    }
    printf("Generation %.3f s, validation %.3f s\n", ($validation - $start) / 1e9, (hrtime(true) - $validation) / 1e9);
    return $version;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    [, $work, $id, $sCommit, $sScanner, $sValidator, $mode] = $argv;
    $sRoot = "$work/package/$id";
    $sZip = "$work/package.zip";
    $sOutput = "$work/result.json";
    $version = BuildSbom($sRoot, $sZip, $sCommit, $sScanner, $sValidator, $sOutput);
    if ($mode === '') {
        $directory = '.tmp/sbom';
        if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
            throw new RuntimeException('Cannot create the local SBOM output directory.');
        }
        $mode = "$directory/$id-$version.cdx.json";
    }
    if (!rename($sOutput, $mode)) {
        throw new RuntimeException('Cannot publish the validated SBOM.');
    }
    echo $mode.PHP_EOL;
}
