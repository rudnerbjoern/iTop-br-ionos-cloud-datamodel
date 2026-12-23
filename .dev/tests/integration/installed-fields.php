<?php

/**
 * Exercise the compiled VPN forms, VM reservations and Cloud access protection.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use CoreException;
use MetaModel;
use RuntimeException;

/**
 * Verify provider attributes after iTop has compiled the neutral and IONOS models.
 *
 * @param int $iProviderId Installed sample provider used to own the test Cloud.
 * @throws CoreException When iTop rejects a fixture write.
 * @throws RuntimeException When a compiled form, default or persisted value differs from the contract.
 */
function CheckInstalledProviderFields(int $iProviderId): void
{
    foreach (['CloudVpnGateway', 'CloudIpsecGateway', 'CloudWireGuardGateway'] as $class) {
        $form = MetaModel::GetZListItems($class, 'details');
        $fields = MetaModel::FlattenZList($form);
        $moreInfo = $form['col:col1']['fieldset:Virtualization:moreinfo'] ?? [];
        $endpoint = MetaModel::IsValidAttCode($class, 'public_endpoint_id') ? 'public_endpoint_id' : 'public_endpoint';
        if (array_diff(['ionos_tier', $endpoint], $moreInfo) || count(array_keys($fields, 'ionos_tier', true)) !== 1) {
            throw new RuntimeException("Unexpected compiled VPN inventory fields on $class.");
        }
    }
    $vm = MetaModel::NewObject('VirtualMachine');
    $vmDetails = MetaModel::FlattenZList(MetaModel::GetZListItems('VirtualMachine', 'details'));
    foreach (['provider_resource_id', 'ionos_server_type'] as $code) {
        if ((string) $vm->Get($code) !== '' || !in_array($code, $vmDetails, true)) {
            throw new RuntimeException("Native VM reservations must expose a blank $code field.");
        }
    }
    $details = MetaModel::FlattenZList(MetaModel::GetZListItems('Cloud', 'details'));
    if (!in_array('ionos_sec_auth_protection', $details, true)) {
        throw new RuntimeException('The Cloud details must include IONOS access protection.');
    }
    $cloud = MetaModel::NewObject('Cloud');
    $cloud->Set('name', 'IONOS test VDC');
    $cloud->Set('org_id', $iProviderId);
    $cloud->Set('provider_id', $iProviderId);
    $cloud->Set('provider_resource_id', '6d947532-5782-48f4-a69a-e8858ce91871');
    $cloud->DBInsert();
    $cloud->Reload();
    if ($cloud->Get('ionos_sec_auth_protection') !== 'unknown') {
        throw new RuntimeException('A new Cloud must default to unknown IONOS access protection.');
    }
    foreach (['yes', 'no', 'unknown'] as $protection) {
        $cloud->Set('ionos_sec_auth_protection', $protection);
        $cloud->DBUpdate();
        $cloud->Reload();
        if ($cloud->Get('ionos_sec_auth_protection') !== $protection) {
            throw new RuntimeException("Cloud round trip failed for protection value $protection.");
        }
    }
}
