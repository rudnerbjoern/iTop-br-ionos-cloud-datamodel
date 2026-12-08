<?php

/**
 * Validate the bundle descriptor, module registration and iTop data model schemas.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use DOMDocument;
use RuntimeException;
use SimpleXMLElement;

require_once __DIR__ . '/../../scripts/release-version.php';

$root = dirname(__DIR__, 2);
$schemas = getenv('ITOP_SCHEMA_DIR') ?: $root . '/.tmp/schemas';
$ionos = IONOS_MODULE;
projectVersion($root);
foreach (['extension.xml' => 'extension.xsd', "$ionos/datamodel.$ionos.xml" => '3.3/itop_design.xsd'] as $file => $schema) {
    $xml = new DOMDocument();
    if (!$xml->load("$root/$file", LIBXML_NONET) || !$xml->schemaValidate("$schemas/$schema")) {
        throw new RuntimeException("Schema validation failed for $file using $schemas/$schema");
    }
}
/** Capture the real setup registration during a native check without loading the iTop runtime. */
final class RegistrationCapture
{
    /** @var array<string,mixed> Module metadata passed to the installer. */
    public static array $metadata = [];

    /**
     * Capture the most recent module registration for the native setup assertions.
     *
     * @param string $file Registration file path supplied by iTop's setup interface.
     * @param string $id Module identifier and version supplied by the same interface.
     * @param array<string,mixed> $metadata Registration properties saved for inspection by the test.
     * @return void
     */
    public static function AddModule(string $file, string $id, array $metadata): void
    {
        self::$metadata = $metadata;
    }
}

class_alias(RegistrationCapture::class, 'SetupWebPage');
require "$root/$ionos/module.$ionos.php";
$addon = RegistrationCapture::$metadata;
if ($addon['mandatory'] !== false || $addon['dependencies'] !== ['br-cloud-datamodel/0.3.0']
    || $addon['data.sample'] !== ['data/data.sample.ionos.xml']) {
    throw new RuntimeException('Unexpected IONOS module registration.');
}
$model = simplexml_load_file("$root/$ionos/datamodel.$ionos.xml", SimpleXMLElement::class, LIBXML_NONET);
if ($model->xpath("//*[@id='prefix_length']")) {
    throw new RuntimeException('IONOS host addresses must leave network prefixes to IPAM subnets.');
}
$service = $model->xpath("classes/class[@id='CloudDatabaseService']")[0];
foreach (['ionos_database_version' => 'AttributeString', 'ionos_instance_count' => 'AttributeInteger'] as $code => $type) {
    $field = $service->xpath("fields/field[@id='$code']")[0] ?? null;
    if ($field === null || (string) $field->attributes('xsi', true)->type !== $type
        || (string) $field->is_null_allowed !== 'true' || (string) $field->default_value !== ''
        || !$service->xpath("presentation/details//item[@id='fieldset:Virtualization:moreinfo']/items/item[@id='$code']")
        || !$service->xpath("presentation/search/items/item[@id='$code']") || !$service->xpath("presentation/list/items/item[@id='$code']")) {
        throw new RuntimeException("Expected optional provider field $code beside the database engine.");
    }
}
$vm = $model->xpath("classes/class[@id='VirtualMachine']")[0] ?? null;
if ($vm?->xpath("fields/field[@id='ionos_source_key'] | presentation/details//item[@id='ionos_source_key']")) {
    throw new RuntimeException('The VM import source belongs to the native synchronization replica.');
}
if ($vm?->xpath("fields/field[@id='ionos_vdc_id'] | presentation/details//item[@id='ionos_vdc_id']")) {
    throw new RuntimeException('The linked Cloud holds the virtual datacenter ID.');
}
if ($vm->xpath("fields/field[@id='ionos_server_id' or @id='provider_resource_id'] | presentation//item[@id='ionos_server_id' or @id='provider_resource_id']")) {
    throw new RuntimeException('The VM identifier belongs to the neutral Cloud module.');
}
$type = $vm->xpath("fields/field[@id='ionos_server_type']")[0] ?? null;
if ($type === null || (string) $type->attributes('xsi', true)->type !== 'AttributeString'
    || (string) $type->is_null_allowed !== 'true' || !$vm->xpath("presentation/details//item[@id='ionos_server_type']")) {
    throw new RuntimeException('Missing optional IONOS server type on the VM.');
}
foreach (['CloudNatGateway', 'CloudNatGatewayLan', 'CloudNatGatewayLanAddress', 'CloudNatGatewayPublicAddress',
    'CloudNetworkLoadBalancer', 'CloudNetworkLoadBalancerListenerAddress', 'CloudNetworkLoadBalancerBackendAddress',
    'CloudVpnGateway', 'CloudVpnGatewayLan', 'CloudVpnGatewayLanAddress', 'CloudVpnGatewayInterfaceAddress'] as $class) {
    if ($model->xpath("classes/class[@id='$class']/fields/field[@id='ionos_source_key' or @id='ionos_synced_ip_id']")) {
        throw new RuntimeException("Synchronization metadata belongs to the native replica for $class.");
    }
}
$vpn = $model->xpath("classes/class[@id='CloudVpnGateway']")[0] ?? null;
if ($vpn?->xpath("fields/field[@id='ionos_region'] | presentation/details//item[@id='ionos_region']")) {
    throw new RuntimeException('The linked Cloud holds the location of a VPN gateway.');
}
$tier = $vpn?->xpath("fields/field[@id='ionos_tier']")[0] ?? null;
$expectedTiers = ['STANDARD', 'STANDARD_HA', 'ENHANCED', 'ENHANCED_HA', 'PREMIUM', 'PREMIUM_HA'];
if ($tier === null || (string) $tier->attributes('xsi', true)->type !== 'AttributeEnum'
    || (string) $tier->is_null_allowed !== 'true' || (string) $tier->default_value !== ''
    || array_map('strval', $tier->xpath('values/value/code')) !== $expectedTiers) {
    throw new RuntimeException('Expected an optional VPN tier with the six IONOS service tiers.');
}
foreach (['CloudVpnGateway', 'CloudIpsecGateway', 'CloudWireGuardGateway'] as $class) {
    $gateway = $model->xpath("classes/class[@id='$class']")[0];
    $tierInDetails = $gateway->xpath("presentation/details/items/item[@id='col:col1']"
        . "/items/item[@id='fieldset:Virtualization:moreinfo']/items/item[@id='ionos_tier']");
    if (count($tierInDetails) !== 1
        || $gateway->xpath("fields/field[@id='ionos_status'] | presentation//item[@id='ionos_status']")) {
        throw new RuntimeException("Unexpected VPN inventory fields on $class.");
    }
}

$sample = simplexml_load_file("$root/$ionos/" . $addon['data.sample'][0], SimpleXMLElement::class, LIBXML_NONET);
if ($sample === false || $sample->getName() !== 'Set' || count($sample->Organization) !== 1
    || (string) $sample->Organization->name !== 'IONOS' || (string) $sample->Organization->code !== 'IONOS') {
    throw new RuntimeException('Expected the IONOS provider in the optional sample file.');
}
$providerId = (string) $sample->Organization['id'];
$seenIds = [$providerId => true];
$codes = [];
foreach ($sample->Location as $location) {
    $id = (string) $location['id'];
    $code = (string) $location->name;
    if (!ctype_digit($id) || isset($seenIds[$id]) || isset($codes[$code]) || (string) $location->org_id !== $providerId
        || (string) $location->city === '' || (string) $location->country === '') {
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
echo "Module registration, XML schemas and optional provider samples passed.\n";
