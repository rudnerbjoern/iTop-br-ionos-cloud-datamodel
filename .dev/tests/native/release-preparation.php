<?php

/**
 * Verify that preparing an IONOS release preserves the external Cloud dependency.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use RuntimeException;
use SimpleXMLElement;

require_once __DIR__.'/../../../scripts/prepare-release.php';

$root = dirname(__DIR__, 3);
$version = ProjectVersion($root);
if (ReleaseBranchVersion("release/$version") !== $version) {
    throw new RuntimeException('Cannot read the current release branch.');
}
foreach (['', 'main', 'release/01.2.3', 'release/v1.2.3', 'release/1.2.3-rc1'] as $branch) {
    try {
        ReleaseBranchVersion($branch);
    } catch (RuntimeException) {
        continue;
    }
    throw new RuntimeException("Accepted an invalid release branch $branch.");
}
$manifest = file_get_contents($root.'/extension.xml');
$name = IONOS_MODULE;
$source = file_get_contents("$root/$name/module.$name.php");
[$major, $minor, $patch] = explode('.', $version);
$next = "$major.$minor.".((int) $patch + 1);
[$updated, $registration] = PrepareReleaseContents($manifest, $source, $next, '2028-02-29');
$xml = simplexml_load_string($updated, SimpleXMLElement::class, LIBXML_NONET);
if (
    $xml === false || ReleaseMetadataVersion($xml, $registration) !== $next
    || (string) $xml->release_date !== '2028-02-29'
    || str_replace("'$name/$next'", "'$name/$version'", $registration, $count) !== $source || $count !== 1
) {
    throw new RuntimeException('A release must update only the IONOS metadata and preserve external dependencies.');
}
$invalidDate = clone $xml;
$invalidDate->release_date = '2027-02-29';
$duplicateId = clone $xml;
$duplicateId->modules->module[0]->addChild('id', IONOS_MODULE);
foreach ([$invalidDate, $duplicateId] as $invalidManifest) {
    try {
        ReleaseMetadataVersion($invalidManifest, $registration);
    } catch (RuntimeException) {
        continue;
    }
    throw new RuntimeException('Accepted an ambiguous or invalid release descriptor.');
}
echo "Independent IONOS release preparation passed.\n";
