<?php

/**
 * Read and cross-check the IONOS version used by release automation.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

/**
 * Extract the canonical bundle version from a release branch.
 *
 * @param string $sBranch Source branch of the release request.
 * @return string Version without the tag prefix.
 * @throws RuntimeException If the release branch is missing or malformed.
 */
function ReleaseBranchVersion(string $sBranch): string
{
    if (!preg_match('~^release/((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*))$~D', $sBranch, $aMatch)) {
        throw new RuntimeException('Expected release/MAJOR.MINOR.PATCH.');
    }
    return $aMatch[1];
}

const IONOS_MODULE = 'br-ionos-cloud-datamodel';

/**
 * Check that the descriptor and the IONOS setup registration declare the same release.
 *
 * @param SimpleXMLElement $manifest Parsed extension.xml descriptor.
 * @param string $sRegistration PHP source of the IONOS module registration.
 * @return string Common numeric X.Y.Z version.
 * @throws RuntimeException If the descriptor, module entry or registration is invalid or inconsistent.
 */
function ReleaseMetadataVersion(SimpleXMLElement $manifest, string $sRegistration): string
{
    $version = (string) $manifest->version;
    $date = (string) $manifest->release_date;
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $entry = $manifest->modules->module;
    if (
        $manifest->getName() !== 'extension' || (string) $manifest->extension_code !== IONOS_MODULE
        || count($manifest->extension_code) !== 1 || count($manifest->release_date) !== 1
        || !$parsedDate || $parsedDate->format('Y-m-d') !== $date
        || count($manifest->version) !== 1 || !preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D', $version)
        || count($manifest->modules) !== 1 || (string) $manifest->modules['type'] !== 'array'
        || count($entry) !== 1 || count($entry->id) !== 1 || count($entry->version) !== 1
        || (string) $entry->id !== IONOS_MODULE || (string) $entry->version !== $version
    ) {
        throw new RuntimeException('Invalid release date or IONOS module metadata in extension.xml.');
    }
    $pattern = "~SetupWebPage::AddModule\\(\\s*__FILE__,\\s*'br-ionos-cloud-datamodel/([^']+)'~";
    if (preg_match_all($pattern, $sRegistration, $matches) !== 1 || $matches[1][0] !== $version) {
        throw new RuntimeException('The IONOS module registration must match the descriptor version.');
    }
    return $version;
}

/**
 * Read and validate the extension version from the checkout.
 *
 * @param string $sRoot Repository root containing extension.xml and the IONOS runtime module.
 * @return string Version shared by the descriptor and module registration.
 * @throws RuntimeException If either file cannot be read, the XML cannot be parsed or the versions fail validation.
 */
function ProjectVersion(string $sRoot): string
{
    $manifest = simplexml_load_file($sRoot.'/extension.xml', SimpleXMLElement::class, LIBXML_NONET);
    $name = IONOS_MODULE;
    $registration = file_get_contents("$sRoot/$name/module.$name.php");
    if ($manifest === false || $registration === false) {
        throw new RuntimeException('Cannot read the IONOS extension metadata.');
    }
    return ReleaseMetadataVersion($manifest, $registration);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $sVersion = ReleaseBranchVersion($argv[1] ?? '');
    if ($sVersion !== ProjectVersion(dirname(__DIR__))) {
        throw new RuntimeException('Release branch and project version must match.');
    }
    echo $sVersion, PHP_EOL;
}
