<?php

/**
 * Exercise the local CycloneDX command against the release tree and disposable package fixtures.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel;

use JsonException;
use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../../scripts/sbom.php';

/**
 * Match packaged modules, declared dependencies and archive identity to the validated SBOM.
 *
 * @since 0.4.0
 */
final class SbomPackageTest extends TestCase
{
    private const PUBLIC_HOMEPAGE = 'https://vendor.example.com/home/product';

    /**
     * @return array<string,mixed>
     * @throws AssertionFailedError If the test output cannot be read.
     * @throws JsonException If the output is invalid JSON.
     */
    private function ReadTestBom(string $sPath): array
    {
        $json = file_get_contents($sPath);
        self::assertNotFalse($json);
        $bom = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        unset($bom['serialNumber'], $bom['metadata']['timestamp']);
        return $bom;
    }

    /** @throws AssertionFailedError If the expected error is absent. */
    private function ExpectSbomFailure(callable $fnCheck, string $sReason): void
    {
        try {
            $fnCheck();
        } catch (RuntimeException $error) {
            self::assertStringContainsString($sReason, $error->getMessage());
            return;
        }
        self::fail("Expected failure: $sReason");
    }

    /**
     * @throws AssertionFailedError If private evidence is accepted.
     * @throws RuntimeException If a public reference is rejected.
     */
    #[Test]
    public function PublicAndPrivateReferences(): void
    {
        $links = [
            'http://www.example.org/source.zip?path=/src/library',
            self::PUBLIC_HOMEPAGE,
            'https://github.com/example/library.git',
            'https://spdx.org/licenses/MIT.html',
        ];
        CheckSbomPrivacy(['externalReferences' => array_map(static fn ($url) => ['url' => $url], $links)]);
        $privateLinks = [
            'https://localhost/repo', 'http://192.168.10.1/source', 'https://[::1]/repo',
            'https://source.internal/module', 'https://user:pass@example.org/',
            'https://example.org/?access_token=test',
            'file:///local/package', '/home/example/code', 'C:\Users\example\repo', '\\\\server\share',
        ];
        foreach ($privateLinks as $private) {
            $this->ExpectSbomFailure(static fn () => CheckSbomPrivacy(['url' => $private]), 'Private');
        }
    }

    /**
     * @throws AssertionFailedError If the package evidence fails an assertion.
     * @throws RuntimeException If the tools or fixture fail.
     * @throws JsonException If the package inventory cannot be read.
     */
    #[Test]
    public function ReleaseInventoryAndLibraryEvidence(): void
    {
        $work = getenv('SBOM_WORK');
        $sCommit = getenv('SBOM_COMMIT');
        $sScanner = getenv('SBOM_SCANNER');
        $sValidator = getenv('SBOM_VALIDATOR');
        self::assertNotFalse($work);
        self::assertNotFalse($sCommit);
        self::assertNotFalse($sScanner);
        self::assertNotFalse($sValidator);
        $sRoot = "$work/package/".IONOS_MODULE;
        $sZip = "$work/package.zip";
        $sOutput = "$work/result.json";
        BuildSbom($sRoot, $sZip, $sCommit, $sScanner, $sValidator, $sOutput);

        $first = $this->ReadTestBom($sOutput);
        $components = array_column($first['components'], null, 'bom-ref');
        $edges = array_column($first['dependencies'], 'dependsOn', 'ref');
        $product = $first['metadata']['component'];
        $descriptorXml = simplexml_load_file("$sRoot/extension.xml");
        self::assertNotFalse($descriptorXml);
        $version = SbomVersion($descriptorXml);
        self::assertTrue($product['name'] === IONOS_MODULE && $product['version'] === $version, 'Wrong product');
        self::assertTrue($product['hashes'][0]['content'] === hash_file('sha256', $sZip), 'Wrong archive hash');
        self::assertTrue($product['pedigree']['commits'][0]['uid'] === $sCommit, 'Wrong source revision');
        self::assertCount(3, $components);
        $ref = 'module:'.IONOS_MODULE;
        self::assertSame($version, $components[$ref]['version']);
        self::assertContains($ref, $edges['bundle']);
        self::assertFileExists("$sRoot/docs/images/ionos-service.svg");
        self::assertFileExists($sRoot.'/'.IONOS_MODULE.'/data/data.sample.ionos.xml');
        foreach (['external:itop', 'external:br-cloud-datamodel'] as $required) {
            self::assertContains($required, $edges[$ref]);
            self::assertSame('required', $components[$required]['scope']);
            self::assertArrayNotHasKey('version', $components[$required]);
            self::assertArrayNotHasKey('licenses', $components[$required]);
        }
        self::assertContains('br-cloud-datamodel/0.4.0', array_column($components[$ref]['properties'], 'value'));
        BuildSbom($sRoot, $sZip, $sCommit, $sScanner, $sValidator, $sOutput);
        self::assertTrue($this->ReadTestBom($sOutput) === $first, 'Non-repeatable inventory');

        // Exercise the actual CLI error status, independent of any PHP assertions.
        file_put_contents("$work/invalid.json", '{"bomFormat":"CycloneDX","specVersion":"1.7","components":false}');
        $process = proc_open([
            $sValidator, 'validate', '--input-file', "$work/invalid.json", '--input-format', 'json',
            '--input-version', 'v1_7', '--fail-on-errors',
        ], [STDIN, ['file', "$work/invalid.log", 'w'], STDERR], $pipes);
        self::assertTrue(
            is_resource($process) && proc_close($process) !== 0
            && str_contains(ReadSbomFile("$work/invalid.log"), 'Validation failed'),
            'Expected a CycloneDX schema failure'
        );

        $descriptor = file_get_contents("$sRoot/extension.xml");
        self::assertNotFalse($descriptor);
        foreach (['', '<version>invalid</version>'] as $replacement) {
            $invalidDescriptor = preg_replace('~<version>.*?</version>~', $replacement, $descriptor, 1);
            self::assertNotNull($invalidDescriptor);
            file_put_contents("$sRoot/extension.xml", $invalidDescriptor);
            try {
                $descriptorXml = simplexml_load_file("$sRoot/extension.xml");
                self::assertNotFalse($descriptorXml);
                SbomVersion($descriptorXml);
            } catch (RuntimeException) {
                continue;
            }
            throw new RuntimeException('Invalid bundle metadata accepted');
        }
        file_put_contents("$sRoot/extension.xml", $descriptor);

        // Only these package files exist. The dev packages are deliberately absent.
        $base = $sRoot.'/'.IONOS_MODULE;
        // Use a disposable registration with different PHP syntax and native dependency expressions.
        $registration = "$base/module.".IONOS_MODULE.'.php';
        $alternative = '(first-module/<=3.3.0||second-module/>2.0) && !(excluded-module/0.0.0) && must/1';
        $optional = 'extra-module/3.2 || true';
        $fixture = <<<'PHP'
            <?php
            \SetupWebPage::AddModule(
                __FILE__,
                "%s/%s",
                array(
                    "itop_version" => "3.3.0",
                    "dependencies" => array("%s", "%s", "required-module/=1.0", "required-module/<2.0"),
                )
            );
            PHP;
        file_put_contents($registration, sprintf($fixture, IONOS_MODULE, $version, $alternative, $optional));

        $php = [
            ['name' => 'example/direct', 'version' => '1.2.0', 'require' => ['example/child' => '^2']],
            ['name' => 'example/child', 'version' => '2.0.0', 'license' => ['MIT']],
        ];
        mkdir("$base/vendor/composer", 0700, true);
        file_put_contents("$base/vendor/composer/installed.json", json_encode(['packages' => $php]));
        file_put_contents("$base/composer.json", json_encode([
            'require' => ['example/direct' => '^1', 'example/runtime' => '^4'], 'require-dev' => ['example/dev' => '*'],
        ]));
        file_put_contents("$base/composer.lock", json_encode([
            'packages' => $php, 'packages-dev' => [['name' => 'example/dev', 'version' => '1.0.0']],
        ]));
        foreach ($php as $package) {
            $directory = "$base/vendor/".$package['name'];
            mkdir($directory, 0700, true);
            file_put_contents("$directory/composer.json", json_encode($package));
            file_put_contents("$directory/index.php", '<?php return 1;');
        }
        foreach (['direct', 'child', 'unversioned'] as $name) {
            $directory = "$base/assets/$name";
            mkdir($directory, 0700, true);
            $manifest = ['name' => "js-$name", 'version' => '2.1.0'];
            if ($name === 'unversioned') {
                unset($manifest['version']);
            }
            if ($name === 'direct') {
                $manifest['homepage'] = self::PUBLIC_HOMEPAGE;
                $manifest['dependencies'] = ['js-child' => '2.1.0', 'js-runtime' => '^5'];
                $manifest['devDependencies'] = ['js-dev' => '*'];
            }
            file_put_contents("$directory/package.json", json_encode($manifest));
            file_put_contents("$directory/index.js", 'export const value = 42;');
        }
        // Two versions in one module, with a precise requirement and an independently provided runtime.
        $directory = "$base/assets/other";
        mkdir($directory, 0700, true);
        file_put_contents("$directory/package.json", '{"name":"js-child","version":"1.0.0"}');
        file_put_contents("$directory/index.js", 'export default 1;');
        $archive = new \PharData("$work/libraries.zip");
        $archive->buildFromDirectory($sRoot);
        unset($archive);
        $fixtureOutput = "$work/libraries.json";
        BuildSbom($sRoot, "$work/libraries.zip", $sCommit, $sScanner, $sValidator, $fixtureOutput);
        $withLibraries = $this->ReadTestBom($fixtureOutput);
        self::assertSame($first, $this->ReadTestBom($sOutput), 'The library fixture changed the package SBOM.');
        $byName = array_column($withLibraries['components'], null, 'name');
        $graph = array_column($withLibraries['dependencies'], 'dependsOn', 'ref');
        $byRef = array_column($withLibraries['components'], null, 'bom-ref');
        $children = array_filter($byRef, static fn ($item) => $item['name'] === 'js-child');
        $versions = array_column($children, 'bom-ref', 'version');
        self::assertTrue(
            count($versions) === 2 && isset($versions['1.0.0'], $versions['2.1.0']),
            'Lost library version'
        );
        foreach (['example/', 'js-'] as $prefix) {
            $direct = $byName[$prefix.'direct']['bom-ref'];
            $child = $prefix === 'js-' ? $versions['2.1.0'] : $byName['example/child']['bom-ref'];
            self::assertTrue(in_array($direct, $graph['module:'.IONOS_MODULE], true), "Missing direct $prefix");
            self::assertTrue(in_array($child, $graph[$direct], true), "Missing transitive $prefix");
            self::assertTrue(!isset($byName[$prefix.'dev']), "Unexpected dev package $prefix");
        }
        self::assertTrue($byName['example/child']['licenses'][0]['license']['id'] === 'MIT', 'Missing package licence');
        self::assertTrue(!isset($byName['js-child']['licenses']), 'Invented package licence');
        self::assertTrue(
            isset($byName['js-unversioned']) && !isset($byName['js-unversioned']['version']),
            'Unknown version'
        );
        $baseRef = 'module:'.IONOS_MODULE;
        $values = array_column($byRef[$baseRef]['properties'], 'value');
        self::assertTrue(
            in_array($alternative, $values, true) && in_array($optional, $values, true),
            'Altered expression'
        );
        foreach (['first-module', 'second-module', 'extra-module'] as $name) {
            self::assertTrue(in_array("external:$name", $graph[$baseRef], true), 'Missing alternative');
            self::assertTrue($byRef["external:$name"]['scope'] === 'optional', 'Mandatory alternative');
        }
        self::assertTrue($byName['must']['scope'] === 'required', 'Conjunction outside an alternative');
        self::assertTrue(!isset($byName['excluded-module']), 'Negative dependency treated as installed');
        self::assertTrue($byName['required-module']['scope'] === 'required', 'Incorrect scope');
        self::assertTrue(count($byRef) === count($withLibraries['components']), 'Duplicate reference');
        self::assertTrue(count($graph) === count($withLibraries['dependencies']), 'Duplicate dependency source');
        $js = $byName['js-direct']['bom-ref'];
        self::assertTrue(in_array($versions['2.1.0'], $graph[$js], true), 'Wrong library version');
        self::assertTrue(!in_array($versions['1.0.0'], $graph[$js], true), 'Unexpected library version');
        self::assertTrue(in_array($versions['1.0.0'], $graph[$baseRef], true), 'Missing second library');
        $urls = array_column($byName['js-direct']['externalReferences'], 'url');
        self::assertTrue(in_array(self::PUBLIC_HOMEPAGE, $urls, true), 'Lost public homepage');
        $externalLibraries = [
            'external:npm:js-runtime' => $js,
            'external:php-composer:example/runtime' => $baseRef,
        ];
        foreach ($externalLibraries as $ref => $from) {
            self::assertTrue(in_array($ref, $graph[$from], true), 'Missing separately supplied dependency');
            self::assertTrue(!isset($byRef[$ref]['version']), 'Guessed external library version');
            self::assertTrue(
                in_array('external', array_column($byRef[$ref]['properties'], 'value'), true),
                'Wrong delivery'
            );
        }

        // Exercise scanner edges independently of which relationships a particular catalog emits.
        $scan = [
            'metadata' => ['component' => ['bom-ref' => 'original']],
            'components' => [$byName['js-direct'], ...array_values($children)],
            'dependencies' => [
                ['ref' => 'original', 'dependsOn' => [$js]],
                ['ref' => $js, 'dependsOn' => [$versions['1.0.0']]],
                ['ref' => $js, 'dependsOn' => [$versions['1.0.0']], 'provides' => [$versions['2.1.0']]],
            ],
        ];
        file_put_contents("$base/assets/direct/package.json", '{"name":"js-direct","dependencies":{"js-child":"*"}}');
        $edges = [];
        $merged = $scan;
        $merged['components'] = ShippedLibraries($sRoot, $merged, $edges, []);
        $merged['metadata']['component']['bom-ref'] = 'bundle';
        CompleteSbomGraph($merged, $edges);
        $native = array_column($merged['dependencies'], null, 'ref');
        self::assertTrue(in_array($js, $native['bundle']['dependsOn'], true), 'Lost original root edge');
        self::assertTrue($native[$js]['dependsOn'] === [$versions['1.0.0']], 'Lost or duplicated scanner edge');
        self::assertTrue($native[$js]['provides'] === [$versions['2.1.0']], 'Lost provided component');
        $aliases = ['locked' => 'installed', 'product' => 'bundle'];
        $relations = SbomRelationships([
            ['ref' => 'product', 'dependsOn' => ['locked']],
            ['ref' => 'locked', 'dependsOn' => ['runtime']],
        ], $aliases);
        self::assertTrue(($relations['bundle']['dependsOn'] ?? null) === ['installed'], 'Lost lock target');
        self::assertTrue(($relations['installed']['dependsOn'] ?? null) === ['runtime'], 'Lost lock source');

        $scan['dependencies'] = [];
        $this->ExpectSbomFailure(static function () use ($scan, $sRoot): void {
            $edges = [];
            ShippedLibraries($sRoot, $scan, $edges, []);
        }, 'Ambiguous dependency');
        $scan['components'][] = $scan['components'][0];
        $this->ExpectSbomFailure(static fn () => CheckSbomReferences($scan), 'Duplicate');
        $invalidGraphTargets = ['Unknown dependency endpoint.' => ['missing'], 'Unreachable dependency' => []];
        foreach ($invalidGraphTargets as $reason => $targets) {
            $this->ExpectSbomFailure(static function () use ($merged, $targets): void {
                $merged['dependencies'] = [];
                CompleteSbomGraph($merged, ['bundle' => $targets]);
            }, $reason);
        }
    }
}
