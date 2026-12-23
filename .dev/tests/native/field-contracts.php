<?php

/**
 * Verify the provider-specific database, VM and VPN field declarations.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use RuntimeException;
use SimpleXMLElement;

/**
 * Check the provider field types, enum values and placement declared by the extension.
 *
 * @param SimpleXMLElement $model IONOS iTop design document.
 * @throws RuntimeException When a field declaration or its presentation differs from the model contract.
 */
function CheckProviderFields(SimpleXMLElement $model): void
{
    $service = $model->xpath("classes/class[@id='CloudDatabaseService']")[0] ?? null;
    $types = ['ionos_database_version' => 'AttributeString', 'ionos_instance_count' => 'AttributeInteger'];
    foreach ($types as $code => $type) {
        $field = $service?->xpath("fields/field[@id='$code']")[0] ?? null;
        if (
            $field === null || (string) $field->attributes('xsi', true)->type !== $type
            || (string) $field->is_null_allowed !== 'true' || (string) $field->default_value !== ''
            || !$service->xpath(
                "presentation/details//item[@id='fieldset:Virtualization:moreinfo']/items/item[@id='$code']"
            )
            || !$service->xpath("presentation/search/items/item[@id='$code']")
            || !$service->xpath("presentation/list/items/item[@id='$code']")
        ) {
            throw new RuntimeException("Expected optional provider field $code beside the database engine.");
        }
    }
    $vm = $model->xpath("classes/class[@id='VirtualMachine']")[0] ?? null;
    $type = $vm?->xpath("fields/field[@id='ionos_server_type']")[0] ?? null;
    if (
        $type === null || (string) $type->attributes('xsi', true)->type !== 'AttributeString'
        || (string) $type->is_null_allowed !== 'true'
        || !$vm->xpath("presentation/details//item[@id='ionos_server_type']")
    ) {
        throw new RuntimeException('Missing optional IONOS server type on the VM.');
    }
    $vpn = $model->xpath("classes/class[@id='CloudVpnGateway']")[0] ?? null;
    $tier = $vpn?->xpath("fields/field[@id='ionos_tier']")[0] ?? null;
    $expectedTiers = ['STANDARD', 'STANDARD_HA', 'ENHANCED', 'ENHANCED_HA', 'PREMIUM', 'PREMIUM_HA'];
    if (
        $tier === null || (string) $tier->attributes('xsi', true)->type !== 'AttributeEnum'
        || (string) $tier->is_null_allowed !== 'true' || (string) $tier->default_value !== ''
        || array_map('strval', $tier->xpath('values/value/code') ?: []) !== $expectedTiers
    ) {
        throw new RuntimeException('Expected an optional VPN tier with the six IONOS service tiers.');
    }
    foreach (['CloudVpnGateway', 'CloudIpsecGateway', 'CloudWireGuardGateway'] as $class) {
        $gateway = $model->xpath("classes/class[@id='$class']")[0] ?? null;
        $tierInDetails = $gateway?->xpath("presentation/details/items/item[@id='col:col1']"
            ."/items/item[@id='fieldset:Virtualization:moreinfo']/items/item[@id='ionos_tier']");
        if (count($tierInDetails ?? []) !== 1) {
            throw new RuntimeException("Expected one VPN tier in the inventory fieldset on $class.");
        }
    }
}
