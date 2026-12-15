<?php

/**
 * Validate the IONOS provider and location sample before installation.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use RuntimeException;
use SimpleXMLElement;

/**
 * Verify the provider and location codes shipped in the optional setup sample.
 *
 * @param string $sPath Sample file registered by the module.
 * @throws RuntimeException When a location, owner or sample identifier is invalid.
 */
function CheckProviderLocationSample(string $sPath): void
{
    $sample = simplexml_load_file($sPath, SimpleXMLElement::class, LIBXML_NONET);
    if (
        $sample === false || $sample->getName() !== 'Set' || count($sample->Organization) !== 1
        || (string) $sample->Organization->name !== 'IONOS' || (string) $sample->Organization->code !== 'IONOS'
    ) {
        throw new RuntimeException('Expected the IONOS provider in the optional sample file.');
    }
    $providerId = (string) $sample->Organization['id'];
    $seenIds = [$providerId => true];
    $codes = [];
    foreach ($sample->Location as $location) {
        $id = (string) $location['id'];
        $code = (string) $location->name;
        if (
            !ctype_digit($id) || isset($seenIds[$id]) || isset($codes[$code])
            || (string) $location->org_id !== $providerId
            || (string) $location->city === '' || (string) $location->country === ''
        ) {
            throw new RuntimeException("Invalid sample location $code.");
        }
        $seenIds[$id] = $codes[$code] = true;
    }
    $expectedCodes = ['de/fra', 'de/fra/1', 'de/fra/2', 'de/txl', 'es/vit', 'fr/par',
        'gb/bhx', 'gb/lhr', 'us/ewr', 'us/las', 'us/mci'];
    ksort($codes);
    if (array_keys($codes) !== $expectedCodes || count($sample->children()) !== count($codes) + 1) {
        throw new RuntimeException('Sample objects differ from the public location snapshot.');
    }
}
