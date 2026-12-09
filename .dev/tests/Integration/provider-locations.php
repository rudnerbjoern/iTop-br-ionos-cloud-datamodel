<?php

/**
 * Verify installed provider locations and repeated loading of the same sample.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use CMDBObject;
use DBObjectSearch;
use DBObjectSet;
use MetaModel;
use RuntimeException;
use XMLDataLoader;

/**
 * Return the installed provider and its public locations, keyed by the exact API identifier.
 *
 * @param string $samplePath Provider sample installed by iTop Setup.
 * @return array{int,array<string,int>} Database IDs of the provider and its locations.
 * @throws RuntimeException When setup produced missing, unexpected or duplicate records.
 */
function sampleKeys(string $samplePath): array
{
    $organizations = new DBObjectSet(DBObjectSearch::FromOQL("SELECT Organization WHERE name = 'IONOS' AND code = 'IONOS'"));
    if ($organizations->Count() !== 1) {
        throw new RuntimeException('Expected one sample provider after setup.');
    }
    $providerId = (int) $organizations->Fetch()->GetKey();
    $locations = new DBObjectSet(DBObjectSearch::FromOQL('SELECT Location WHERE org_id = :provider'), [], ['provider' => $providerId]);
    $sample = simplexml_load_file($samplePath);
    if ($sample === false || $locations->Count() !== count($sample->Location)) {
        throw new RuntimeException('Provider location count differs from the sample.');
    }
    $byCode = [];
    while ($location = $locations->Fetch()) {
        $byCode[$location->Get('name')] = $location;
    }
    $ids = [];
    foreach ($sample->Location as $entry) {
        $code = (string) $entry->name;
        $location = $byCode[$code] ?? null;
        if ($location === null || $location->Get('city') !== (string) $entry->city
            || $location->Get('country') !== (string) $entry->country || $location->Get('status') !== 'active') {
            throw new RuntimeException("Unexpected installed location: $code");
        }
        $ids[$code] = (int) $location->GetKey();
    }
    return [$providerId, $ids];
}

/**
 * Exercise native sample reconciliation in the presence of a second provider with the same location code.
 *
 * @param string $samplePath Sample to reload through iTop.
 * @param int $providerId Original provider ID.
 * @param array<string,int> $locationIds Original location IDs keyed by API code.
 * @throws RuntimeException When reloading changes an identity or overwrites local data.
 */
function checkLocationReload(string $samplePath, int $providerId, array $locationIds): void
{
    $berlin = MetaModel::GetObject('Location', $locationIds['de/txl']);
    $berlin->Set('postal_code', '10115');
    $berlin->DBUpdate();

    // A local organization may use the same location name. Exercise the installer's reconciliation mode.
    $otherProvider = MetaModel::NewObject('Organization');
    $otherProvider->Set('name', 'Other integration test provider');
    $otherProvider->DBInsert();
    $otherBerlin = MetaModel::NewObject('Location');
    $otherBerlin->Set('org_id', $otherProvider->GetKey());
    $otherBerlin->Set('name', 'de/txl');
    $otherBerlin->DBInsert();

    $loader = new XMLDataLoader();
    $loader->StartSession(CMDBObject::GetCurrentChange());
    $loader->LoadFile($samplePath, false, true);
    if (!$loader->EndSession(true) || $loader->GetCountCreated() !== 0
        || sampleKeys($samplePath) !== [$providerId, $locationIds]
        || MetaModel::GetObject('Location', $locationIds['de/txl'])->Get('postal_code') !== '10115'
        || (int) MetaModel::GetObject('Location', $otherBerlin->GetKey())->Get('org_id') !== (int) $otherProvider->GetKey()) {
        throw new RuntimeException('Native key reconciliation failed to preserve existing records.');
    }
}
