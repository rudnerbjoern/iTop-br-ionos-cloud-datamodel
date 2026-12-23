<?php

/**
 * Populate the local iTop preview with sample IONOS cloud resources.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

$root = realpath('/var/www/html');
if ($root === false) {
    throw new RuntimeException('The local iTop preview is unavailable.');
}
require $root.'/approot.inc.php';
require_once $root.'/application/startup.inc.php';

if (
    MetaModel::GetConfig()->Get('db_name') !== 'itop_cloud_preview'
    || MetaModel::GetConfig()->Get('app_root_url') !== 'http://localhost:8081/'
) {
    throw new RuntimeException('Unexpected preview installation.');
}

/**
 * Find a preview object by its key or insert it using the initial field values.
 *
 * On replay, fill selected empty fields. For a matching DBServer fixture, also refresh
 * its software reference and normalize the legacy MariaDB demo name.
 *
 * @param string $sClass iTop class of the preview object.
 * @param array<string,mixed> $aKey Attribute values that together identify the fixture.
 * @param array<string,mixed> $aDefaults Optional initial values. Key fields take precedence on insertion.
 *     For an existing DBServer, supply name, status and software_id for the refresh.
 * @return int Persistent ID of the existing or inserted object.
 * @throws RuntimeException If the key matches multiple objects.
 * @throws CoreException If iTop rejects insertion or update of the fixture.
 */
function Example(string $sClass, array $aKey, array $aDefaults = []): int
{
    $query = new DBObjectSearch($sClass);
    foreach ($aKey as $field => $value) {
        $query->AddCondition($field, $value, '=');
    }
    $rows = new DBObjectSet($query);
    if ($rows->Count() > 1) {
        throw new RuntimeException("Ambiguous preview example for $sClass.");
    }
    if (!$row = $rows->Fetch()) {
        $row = MetaModel::NewObject($sClass);
        foreach ($aKey + $aDefaults as $field => $value) {
            $row->Set($field, $value);
        }
        $row->DBInsert();
    } else {
        foreach (
            ['move2production', 'description', 'hostname', 'dns_name', 'capacity_gib', 'cloud_lan_id',
            'ipaddress_id', 'ionos_database_version', 'ionos_instance_count',
            'backup_location', 'backup_retention_days', 'snapshot_hours_utc', 'backup_unit_id'] as $field
        ) {
            if (isset($aDefaults[$field]) && MetaModel::GetAttributeDef($sClass, $field)->IsNull($row->Get($field))) {
                $row->Set($field, $aDefaults[$field]);
            }
        }
        if ($sClass === 'DBServer') {
            if ($aDefaults['name'] === 'MariaDB' && $row->Get('name') === 'Frankfurt Demo MariaDB') {
                $row->Set('name', 'MariaDB');
            }
            if ($row->Get('name') === $aDefaults['name']) {
                if (MetaModel::GetAttributeDef('DBServer', 'status')->IsNull($row->Get('status'))) {
                    $row->Set('status', $aDefaults['status']);
                }
                $row->Set('software_id', $aDefaults['software_id']);
            }
        }
        if ($row->IsModified()) {
            $row->DBUpdate();
        }
    }
    return (int) $row->GetKey();
}

/**
 * Seed a managed NAS cluster and its NFS export and print their persistent IDs.
 *
 * Use a TeemIP IPv4Address when the installed CloudNAS model exposes ipaddress_id.
 * Otherwise store the IPv4 literal in address. Repeated runs reuse the cluster and export.
 *
 * @param array{org_id:int} $aOwner Organization key for the cluster and, with TeemIP, its service address.
 * @param int $iCloud ID of the Cloud that owns the cluster.
 * @param int $iLan ID of the service LAN in that Cloud.
 * @param string $sHost IPv4 service address in dotted-decimal notation.
 * @param string $sClusterUuid Provider resource ID identifying the cluster within its Cloud.
 * @param array<string,mixed> $aCluster Cluster attributes, including the name printed in the preview output.
 * @param string $sShareUuid Provider resource ID identifying the file system within this NAS.
 * @param array<string,mixed> $aShare File system attributes. These can override the default name and export path.
 * @return void
 * @throws RuntimeException If a fixture lookup matches multiple objects.
 * @throws CoreException If iTop rejects a fixture write.
 */
function ExampleCloudNas(
    array $aOwner,
    int $iCloud,
    int $iLan,
    string $sHost,
    string $sClusterUuid,
    array $aCluster,
    string $sShareUuid,
    array $aShare
): void {
    $address = MetaModel::IsValidAttCode('CloudNAS', 'ipaddress_id')
        ? ['ipaddress_id' => Example('IPv4Address', $aOwner + ['ip' => $sHost])]
        : ['address' => $sHost];
    $nas = Example(
        'CloudNAS',
        ['cloud_id' => $iCloud, 'provider_resource_id' => $sClusterUuid],
        $aOwner + $aCluster + $address + ['cloud_lan_id' => $iLan, 'nfs_min_version' => '4.2', 'status' => 'production']
    );
    $filesystem = Example(
        'NASFileSystem',
        ['nas_id' => $nas, 'provider_resource_id' => $sShareUuid],
        $aShare + ['name' => 'orders-archive', 'export_path' => $sShareUuid]
    );
    echo "CloudNAS $nas ({$aCluster['name']}), orders-archive file system $filesystem.\n";
}

$provider = Example('Organization', ['name' => 'IONOS'], ['code' => 'IONOS']);
$owner = ['org_id' => Example('Organization', ['code' => 'CLOUD-DEMO'], ['name' => 'Cloud Preview'])];
$location = Example(
    'Location',
    ['org_id' => $provider, 'name' => 'de/fra'],
    ['city' => 'Frankfurt am Main', 'country' => 'Germany', 'status' => 'active']
);
$vdc = Example(
    'Cloud',
    ['provider_id' => $provider, 'provider_resource_id' => '99464394-900c-461e-ad4c-3dc5804b4412'],
    $owner + ['name' => 'Demo VDC Frankfurt', 'move2production' => '2024-03-04',
    'description' => 'Hosts the Frankfurt application, its gateways and the public and private LANs.',
    'location_id' => $location]
);
$peerVdc = Example(
    'Cloud',
    ['provider_id' => $provider, 'provider_resource_id' => 'cf8c5c92-8136-431c-b7c1-9698efaaa0b5'],
    $owner + ['name' => 'Demo VDC Frankfurt Services', 'move2production' => '2025-03-17',
    'description' => 'Hosts shared services for the Frankfurt application.',
    'location_id' => $location]
);
$crossConnect = Example(
    'CloudPrivateCrossConnect',
    ['provider_resource_id' => 'b36c8c0b-f29a-49e9-9834-b4166537d487'],
    $owner + ['name' => 'Frankfurt Shared Services', 'status' => 'production', 'move2production' => '2025-03-18',
    'description' => 'Connects the private application LAN and the shared services LAN across the two Frankfurt VDCs.']
);
$privateLans = [];
foreach ([$vdc => 'Application', $peerVdc => 'Services'] as $cloudId => $workload) {
    $privateLans[$cloudId] = Example(
        'CloudLan',
        ['cloud_id' => $cloudId, 'provider_resource_id' => '1'],
        $owner + ['name' => "Frankfurt $workload LAN", 'public' => false, 'status' => 'production',
            'cross_connect_id' => $crossConnect, 'move2production' => '2025-03-18',
        'description' => "Private $workload LAN on the Frankfurt Shared Services cross connect."]
    );
}
if (MetaModel::IsValidClass('CloudNAS')) {
    ExampleCloudNas($owner, $vdc, $privateLans[$vdc], '10.77.1.40', '26d230fe-5ea7-4050-bd82-c35e58fdda0e', [
        'name' => 'Frankfurt Application NAS', 'capacity_gib' => 2048,
        'move2production' => '2025-03-19', 'description' => 'Stores order archives for the Frankfurt application.',
    ], '702e7522-5d28-47ca-9c2c-aaa4047ed1ab', [
        'quota_mib' => 524288,
        'description' => 'Order archive for the application with a 512 GiB quota.',
    ]);
    ExampleCloudNas($owner, $peerVdc, $privateLans[$peerVdc], '10.77.1.41', '229ac1b2-8b10-470b-ac3c-f452ff3b0f31', [
        'name' => 'Frankfurt Services NAS', 'capacity_gib' => 4096,
        'move2production' => '2025-03-24', 'description' => 'Stores shared order archives for Frankfurt services.',
    ], '3179eff6-e4b1-4142-9fa3-e74a9d10ed69', [
        'quota_mib' => 0,
        'description' => 'Independent order archive on the services cluster with quota enforcement disabled.',
    ]);
}
$cloud = ['cloud_id' => $vdc];
$front = Example(
    'CloudLan',
    $cloud + ['provider_resource_id' => '3'],
    $owner + ['name' => 'Frankfurt Public frontend', 'move2production' => '2024-03-05',
    'description' => 'Public listener LAN for incoming traffic to the Frankfurt network load balancer.',
    'public' => true,
    'status' => 'production']
);
$back = Example('CloudLan', $cloud + ['provider_resource_id' => '7'], $owner + ['name' => 'Frankfurt Transit LAN 7',
        'move2production' => '2024-03-06',
        'description' => 'Private transit LAN shared by the NAT gateway, the load balancer '
            .'backend and the IPsec gateway.',
        'status' => 'production']);
Example('CloudLan', $cloud + ['provider_resource_id' => '80'], $owner + ['name' => 'Frankfurt Planned LAN',
        'move2production' => '2027-03-01',
        'description' => 'Reserved for a second application tier. The production date is the planned cutover.']);
Example(
    'CloudLan',
    $cloud + ['provider_resource_id' => '81'],
    $owner + ['name' => 'Frankfurt Retired LAN', 'move2production' => '2024-03-07',
    'description' => 'Former staging LAN, retired after the application moved to the private transit LAN.',
    'public' => false,
    'status' => 'obsolete']
);
$nat = Example(
    'CloudNatGateway',
    $cloud + ['provider_resource_id' => '82778f8b-7a74-46b6-aaf4-1dc5f2753e96'],
    $owner + ['name' => 'Demo NAT Gateway',
        'move2production' => '2024-03-11',
        'description' => 'Provides outbound IPv4 connectivity for workloads on the private transit LAN.']
);
$balancer = Example(
    'CloudNetworkLoadBalancer',
    $cloud + ['provider_resource_id' => '0edf1f9a-7338-4fc4-8c1e-a3dea7631760'],
    $owner + ['name' => 'GH-3 Demo Network Load Balancer', 'move2production' => '2024-03-14',
    'description' => 'Accepts connections on the public frontend LAN and forwards them to the private backend LAN.',
    'listener_lan_id' => $front,
    'backend_lan_id' => $back]
);
$block = Example(
    'IPv4Block',
    $owner + ['name' => 'Demo public egress block'],
    ['firstip' => '203.0.113.0', 'lastip' => '203.0.113.255']
);
$subnet = Example(
    'IPv4Subnet',
    ['block_id' => $block, 'ip' => '203.0.113.0'],
    $owner + ['name' => 'Demo public egress subnet', 'mask' => '255.255.255.0']
);
$ip = Example('IPv4Address', ['subnet_id' => $subnet, 'ip' => '203.0.113.10'], $owner);
Example('lnkCloudToIPObject', $cloud + ['ipobject_id' => $subnet]);
$ipv6Block = Example(
    'IPv6Block',
    $owner + ['name' => 'Demo Frankfurt IPv6 block'],
    ['firstip' => '2001:db8:84:1000::', 'lastip' => '2001:db8:84:10ff:ffff:ffff:ffff:ffff']
);
Example('lnkCloudToIPObject', $cloud + ['ipobject_id' => $ipv6Block]);
$publicAssignment = Example('CloudNatGatewayPublicAddress', ['nat_gateway_id' => $nat, 'ipaddress_id' => $ip]);
$ruleFields = ['rule_type' => 'snat', 'source_cidr' => '10.77.7.0/24', 'public_address_id' => $publicAssignment];
$httpsRule = Example(
    'CloudNatGatewayRule',
    ['nat_gateway_id' => $nat, 'provider_resource_id' => '42d25d17-748e-4375-b1dd-6f02a25bf782'],
    $ruleFields + ['name' => 'Partner API egress', 'protocol' => 'tcp', 'destination_cidr' => '198.51.100.0/24',
    'destination_port_start' => 8443,
    'destination_port_end' => 8445]
);
$icmpRule = Example(
    'CloudNatGatewayRule',
    ['nat_gateway_id' => $nat, 'provider_resource_id' => 'c59dea9f-5097-4a64-a5c1-7882e37e8fb3'],
    $ruleFields + ['name' => 'Diagnostic ICMP egress', 'protocol' => 'icmp']
);
echo "NAT gateway $nat: TCP rule $httpsRule, ICMP rule $icmpRule.\n";
$attachment = Example('CloudNatGatewayLan', ['nat_gateway_id' => $nat, 'cloud_lan_id' => $back]);
$transitBlock = Example(
    'IPv4Block',
    $owner + ['name' => 'Demo NAT transit block'],
    ['firstip' => '10.77.7.0', 'lastip' => '10.77.7.255']
);
$transitSubnet = Example(
    'IPv4Subnet',
    ['block_id' => $transitBlock, 'ip' => '10.77.7.0'],
    $owner + ['name' => 'Demo NAT transit subnet', 'mask' => '255.255.255.0']
);
// Use the same synthetic service as the neutral database, engine and LAN example.
$mariaDbIp = Example('IPv4Address', $owner + ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.44']);
$mariaDb = Example('CloudDatabaseService', $owner + [
    'provider_id' => $provider, 'engine' => 'MariaDB', 'provider_resource_id' => 'f22b69e6-550f-4d4e-9fd8-ecd78d504dd7',
], [
    'name' => 'Frankfurt Demo Managed Database', 'location_id' => $location, 'status' => 'production',
    'move2production' => '2025-02-04',
    'description' => 'Managed database service for the Frankfurt demo ordering application.',
    'cloud_lan_id' => $back, 'ipaddress_id' => $mariaDbIp,
    'backup_location' => 'eu-central-2', 'backup_retention_days' => 30,
    'dns_name' => 'orders.mariadb.de-fra.example.org', 'ionos_database_version' => '11.4', 'ionos_instance_count' => 3,
]);
$mariaDbSoftware = Example(
    'Software',
    ['name' => 'MariaDB', 'version' => '11.4', 'vendor' => 'MariaDB', 'type' => 'DBServer']
);
$mariaDbServer = Example('DBServer', $owner + ['system_id' => $mariaDb], [
    'name' => 'MariaDB', 'status' => 'active', 'software_id' => $mariaDbSoftware, 'move2production' => '2025-02-04',
    'description' => 'Database engine hosted on the managed service.',
]);
$initialDatabase = Example('DatabaseSchema', ['dbserver_id' => $mariaDbServer, 'name' => 'initial_orders'], $owner + [
    'move2production' => '2025-02-04',
    'description' => 'Initial database reported when the MariaDB cluster was provisioned.',
]);
echo "MariaDB: CloudDatabaseService $mariaDb, DBServer $mariaDbServer, initial DatabaseSchema $initialDatabase.\n";
$pgSoftware = Example('Software', [
    'name' => 'PostgreSQL', 'version' => '16', 'vendor' => 'PostgreSQL Global Development Group', 'type' => 'DBServer',
]);
// Both regional PostgreSQL clusters report the same provisioned database name.
foreach (
    [
    ['26077ff0-0cd1-4e8d-a227-13bd3e80af2b', 'Orders', '10.77.7.60'],
    ['86524e45-e30f-48e1-a0f6-67155458625e', 'Reporting', '10.77.7.61'],
    ] as [$uuid, $workload, $host]
) {
    $ipAddress = Example('IPv4Address', $owner + ['subnet_id' => $transitSubnet, 'ip' => $host]);
    $service = Example('CloudDatabaseService', $owner + [
        'provider_id' => $provider, 'engine' => 'PostgreSQL', 'provider_resource_id' => $uuid,
    ], [
        'name' => "Frankfurt Demo PostgreSQL $workload", 'location_id' => $location, 'status' => 'production',
        'move2production' => '2025-03-03', 'description' => "Managed PostgreSQL cluster for $workload.",
        'cloud_lan_id' => $back, 'ipaddress_id' => $ipAddress,
        'backup_location' => 'eu-central-2', 'backup_retention_days' => 14,
        'ionos_database_version' => '16', 'ionos_instance_count' => 2,
    ]);
    $engine = Example('DBServer', $owner + ['system_id' => $service], [
        'name' => 'PostgreSQL', 'status' => 'active', 'software_id' => $pgSoftware,
        'move2production' => '2025-03-03', 'description' => "PostgreSQL engine for $workload.",
    ]);
    $schema = Example(
        'DatabaseSchema',
        $owner + ['dbserver_id' => $engine, 'name' => 'erp'],
        ['move2production' => '2025-03-03',
        'description' => "Database named in the provisioning credentials for $workload."]
    );
    echo "PostgreSQL $workload: CloudDatabaseService $service, DBServer $engine, DatabaseSchema $schema.\n";
}
$mongoIp = Example('IPv4Address', $owner + ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.62']);
$mongo = Example('CloudDatabaseService', $owner + ['provider_id' => $provider, 'engine' => 'MongoDB',
    'provider_resource_id' => '0dd9ab34-a41a-4022-aacb-9ea0705cb780'], [
    'name' => 'Frankfurt Demo MongoDB Catalog', 'status' => 'production', 'location_id' => $location,
    'cloud_lan_id' => $back, 'ipaddress_id' => $mongoIp, 'dns_name' => 'catalog.mongodb.de-fra.example.org',
    'backup_location' => 'eu-central-2', 'backup_retention_days' => 7,
    'ionos_database_version' => '8.0', 'ionos_instance_count' => 1, 'move2production' => '2025-03-10',
    'description' => 'Single-instance MongoDB cluster for the demonstration product catalog.',
]);
$mongoSoftware = Example(
    'Software',
    ['name' => 'MongoDB', 'version' => '8.0', 'vendor' => 'MongoDB, Inc.', 'type' => 'DBServer']
);
$mongoServer = Example('DBServer', $owner + ['system_id' => $mongo], ['name' => 'MongoDB', 'status' => 'active',
    'software_id' => $mongoSoftware, 'move2production' => '2025-03-10', 'description' => 'Catalog database engine.']);
$mongoSchema = Example(
    'DatabaseSchema',
    $owner + ['dbserver_id' => $mongoServer, 'name' => 'catalog'],
    ['move2production' => '2025-03-10', 'description' => 'Database provisioned with the catalog service.']
);
echo "MongoDB: CloudDatabaseService $mongo, DBServer $mongoServer, DatabaseSchema $mongoSchema.\n";
$valkeyIp = Example('IPv4Address', $owner + ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.63']);
$valkey = Example('CloudDatabaseService', $owner + ['provider_id' => $provider, 'engine' => 'Valkey',
    'provider_resource_id' => '2c1fe3f7-d86e-4894-be58-652fa93c41e7'], [
    'name' => 'Frankfurt Demo Session Cache', 'status' => 'production', 'location_id' => $location,
    'cloud_lan_id' => $back, 'ipaddress_id' => $valkeyIp,
    'dns_name' => '2c1fe3f7-d86e-4894-be58-652fa93c41e7.in-memory-db.de-fra.example.org',
    'backup_location' => 'eu-central-2', 'backup_retention_days' => 30,
    'snapshot_hours_utc' => '00:00, 08:00, 16:00',
    'ionos_database_version' => '8.1', 'ionos_instance_count' => 3, 'move2production' => '2025-10-14',
    'description' => 'Valkey cluster with a primary and two passive replicas for application sessions.',
]);
$valkeySoftware = Example(
    'Software',
    ['name' => 'Valkey', 'version' => '8.1', 'vendor' => 'Valkey', 'type' => 'DBServer']
);
$valkeyServer = Example('DBServer', $owner + ['system_id' => $valkey], ['name' => 'Valkey', 'status' => 'active',
    'software_id' => $valkeySoftware, 'move2production' => '2025-10-14', 'description' => 'Session cache engine.']);
echo "Valkey: CloudDatabaseService $valkey, DBServer $valkeyServer.\n";
$transitIp = Example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.10'], $owner);
Example('CloudNatGatewayLanAddress', ['attachment_id' => $attachment, 'ipaddress_id' => $transitIp]);
$applicationBalancer = Example(
    'CloudApplicationLoadBalancer',
    $cloud + ['provider_resource_id' => 'f625005d-1ffe-46b4-b009-85e6d841e3c2'],
    $owner + ['name' => 'Frankfurt Demo Application Load Balancer', 'move2production' => '2025-03-24',
        'description' =>
            'Accepts application traffic on the public frontend and reaches its service through the '
            .'private transit LAN.',
    'listener_lan_id' => $front,
    'backend_lan_id' => $back]
);
$applicationListener = Example('IPv4Address', $owner + ['subnet_id' => $subnet, 'ip' => '203.0.113.66']);
$applicationBackend = Example('IPv4Address', $owner + ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.24']);
$applicationListenerAssignment = Example(
    'CloudNetworkLoadBalancerListenerAddress',
    ['load_balancer_id' => $applicationBalancer, 'ipaddress_id' => $applicationListener]
);
Example(
    'CloudNetworkLoadBalancerBackendAddress',
    ['load_balancer_id' => $applicationBalancer, 'ipaddress_id' => $applicationBackend]
);
$ordersGroup = Example(
    'CloudLoadBalancerTargetGroup',
    $owner + ['provider_resource_id' => '61257338-e8e4-4718-be42-b46ee70a9c05'],
    ['name' => 'Frankfurt Orders Pool', 'status' => 'production', 'algorithm' => 'round_robin',
        'protocol' => 'HTTP', 'protocol_version' => 'HTTP1',
    'move2production' => '2025-03-24',
    'description' => 'Shared backend group for the HTTP and HTTPS orders listeners.']
);
$ordersHttp = Example(
    'CloudApplicationLoadBalancerForwardingRule',
    ['load_balancer_id' => $applicationBalancer, 'provider_resource_id' => 'deab617c-476e-42ae-83a4-f36d6ce67329'],
    ['name' => 'Orders public HTTP', 'listener_address_id' => $applicationListenerAssignment,
        'listener_port' => 80, 'protocol' => 'http']
);
$ordersHttps = Example(
    'CloudApplicationLoadBalancerForwardingRule',
    ['load_balancer_id' => $applicationBalancer, 'provider_resource_id' => 'dea39e15-ddb0-49d4-a508-dc753b844681'],
    ['name' => 'Orders public HTTPS', 'listener_address_id' => $applicationListenerAssignment,
        'listener_port' => 443, 'protocol' => 'https']
);
Example(
    'CloudApplicationLoadBalancerHttpRule',
    ['forwarding_rule_id' => $ordersHttp, 'name' => 'Redirect legacy orders'],
    ['position' => 1, 'action' => 'redirect', 'redirect_location' => 'https://orders.example.org/',
        'status_code' => 301,
    'conditions' => 'HOST EQUALS legacy-orders.example.org']
);
Example(
    'CloudApplicationLoadBalancerHttpRule',
    ['forwarding_rule_id' => $ordersHttp, 'name' => 'Forward HTTP orders'],
    ['position' => 2, 'action' => 'forward', 'target_group_id' => $ordersGroup]
);
Example(
    'CloudApplicationLoadBalancerHttpRule',
    ['forwarding_rule_id' => $ordersHttps, 'name' => 'Readiness response'],
    ['position' => 1, 'action' => 'static', 'status_code' => 200,
        'conditions' => "METHOD EQUALS GET\nPATH EQUALS /ready"]
);
Example(
    'CloudApplicationLoadBalancerHttpRule',
    ['forwarding_rule_id' => $ordersHttps, 'name' => 'Forward HTTPS orders'],
    ['position' => 2, 'action' => 'forward', 'target_group_id' => $ordersGroup]
);
$listener = Example(
    'CloudNetworkLoadBalancerListenerAddress',
    ['load_balancer_id' => $balancer, 'ipaddress_id' => $ip]
);
$ordersRule = Example(
    'CloudNetworkLoadBalancerForwardingRule',
    ['load_balancer_id' => $balancer, 'provider_resource_id' => '365660da-3f0b-4864-852e-4764b7f9fdc4'],
    ['name' => 'Orders HTTPS', 'listener_address_id' => $listener,
        'listener_port' => 443, 'protocol' => 'tcp', 'algorithm' => 'round_robin']
);
$adminRule = Example(
    'CloudNetworkLoadBalancerForwardingRule',
    ['load_balancer_id' => $balancer, 'provider_resource_id' => '7f84a4c6-c1f2-4c48-b730-2a5765d2f7e1'],
    ['name' => 'Orders administration', 'listener_address_id' => $listener,
        'listener_port' => 8080, 'protocol' => 'http', 'algorithm' => 'source_ip']
);
$ordersIp = Example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.71'], $owner);
$standbyIp = Example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.72'], $owner);
foreach ([[$ordersIp, 100, 'disabled'], [$standbyIp, 0, 'enabled']] as [$addressId, $weight, $maintenance]) {
    Example(
        'CloudLoadBalancerTargetGroupMember',
        ['target_group_id' => $ordersGroup, 'ipaddress_id' => $addressId, 'port' => 8080],
        ['weight' => $weight, 'maintenance_enabled' => $maintenance]
    );
}
$ruleTargets = [[$ordersRule, $ordersIp, 100], [$ordersRule, $standbyIp, 0], [$adminRule, $ordersIp, 1]];
foreach ($ruleTargets as [$rule, $host, $weight]) {
    Example(
        'CloudNetworkLoadBalancerRuleTarget',
        ['rule_id' => $rule, 'ipaddress_id' => $host, 'port' => 8443],
        ['weight' => $weight]
    );
}
$backendIp = Example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.20'], $owner);
Example('lnkCloudToIPObject', $cloud + ['ipobject_id' => $transitSubnet]);
$ipsec = Example(
    'CloudIpsecGateway',
    $cloud + ['provider_resource_id' => 'bbc5101f-11cb-4fa2-a9a3-2faea98b77ca'],
    $owner + ['name' => 'Demo GH-5 IPsec', 'move2production' => '2024-04-08',
    'description' => 'Connects the branch office network to the Frankfurt transit LAN over IPsec.',
    'ionos_tier' => 'STANDARD',
    'ike_version' => 'IKEv2',
    'public_endpoint_id' => $ip]
);
$vpnLan = Example('CloudVpnGatewayLan', ['vpn_gateway_id' => $ipsec, 'cloud_lan_id' => $back]);
$vpnIp = Example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.30'], $owner);
Example('CloudVpnGatewayLanAddress', ['attachment_id' => $vpnLan, 'ipaddress_id' => $vpnIp]);
$wireguard = Example(
    'CloudWireGuardGateway',
    $cloud + ['provider_resource_id' => '91af3980-6c79-493a-abce-deaa717d4b9e'],
    $owner + ['name' => 'Frankfurt Demo WireGuard', 'move2production' => '2024-04-15',
    'description' => 'Provides a WireGuard endpoint for remote access to the Frankfurt environment.',
    'ionos_tier' => 'STANDARD_HA',
    'listen_port' => 51820,
    'public_endpoint_id' => $ip]
);
Example(
    'CloudIpsecTunnel',
    ['vpn_gateway_id' => $ipsec, 'provider_resource_id' => 'cc2a44d4-ce20-47aa-aa95-c77275cd8ace'],
    [
        'name' => 'Frankfurt branch tunnel',
        'description' => 'Connects the transit LAN to the branch office over IPsec.',
        'endpoint_host' => 'branch-vpn.example.org',
        'local_cidrs' => '10.77.7.0/24', 'remote_cidrs' => '198.51.100.0/24',
    ]
);
Example(
    'CloudWireGuardPeer',
    ['vpn_gateway_id' => $wireguard, 'provider_resource_id' => '9614d15b-4d05-4d59-93ff-bc0536e7d389'],
    [
        'name' => 'Frankfurt remote peer',
        'description' => 'Provides dual-stack WireGuard access for the remote office.',
        'endpoint_host' => 'remote-vpn.example.org', 'endpoint_port' => 51820,
        'remote_cidrs' => "198.51.100.0/24\n2001:db8:1::/64",
    ]
);
$interfaceIp = Example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.31'], $owner);
Example('CloudVpnGatewayInterfaceAddress', ['vpn_gateway_id' => $wireguard, 'ipaddress_id' => $interfaceIp]);
Example('CloudNetworkLoadBalancerBackendAddress', ['load_balancer_id' => $balancer, 'ipaddress_id' => $backendIp]);
$vm = Example(
    'VirtualMachine',
    ['virtualhost_id' => $vdc, 'provider_resource_id' => '40f853d7-e6d2-4f80-ae49-843e5f5fe8d5'],
    $owner + ['name' => 'Frankfurt Demo VM', 'hostname' => 'fra-app-01', 'move2production' => '2024-03-12',
    'description' => 'Runs the application service in the Frankfurt virtual datacenter.',
    'ionos_server_type' => 'ENTERPRISE']
);
$gpuSlots = ['617e0332-a7d1-47bb-a54d-1995b6958740' => '1', '7819c6eb-f646-4dcf-97da-6f9d419d138c' => '2'];
foreach ($gpuSlots as $gpuId => $slot) {
    Example(
        'CloudGpu',
        ['virtualmachine_id' => $vm, 'provider_resource_id' => $gpuId],
        $owner + ['name' => "Frankfurt compute GPU $slot", 'vendor' => 'NVIDIA', 'model' => 'A100',
            'attachment_mode' => 'passthrough', 'status' => 'production', 'move2production' => '2025-03-19',
        'description' => 'Accelerates parallel workloads on the Frankfurt demo VM.']
    );
}
$transitNic = Example(
    'LogicalInterface',
    ['virtualmachine_id' => $vm, 'provider_resource_id' => 'f71c04b8-8ee8-48df-a1e6-b821504e31dc'],
    ['name' => 'Frankfurt Demo VM transit NIC', 'macaddress' => '02:00:5e:10:07:01', 'cloud_lan_id' => $back]
);
$managementNic = Example(
    'LogicalInterface',
    ['virtualmachine_id' => $vm, 'provider_resource_id' => '343b1ccc-9e97-4bf1-8cda-7669224e5e07'],
    ['name' => 'Frankfurt Demo VM management NIC', 'macaddress' => '02:00:5e:10:07:02', 'cloud_lan_id' => $back]
);
$vmGroup = Example(
    'CloudSecurityGroup',
    $cloud + ['provider_resource_id' => '6f8cab2d-bdbc-444a-b00e-4ab80ce21456'],
    $owner + ['name' => 'Frankfurt VM baseline', 'status' => 'production', 'move2production' => '2025-03-19',
    'description' => 'Assigned directly to the Frankfurt demo VM.']
);
$nicGroup = Example(
    'CloudSecurityGroup',
    $cloud + ['provider_resource_id' => '0cca02e7-ec6b-4745-b03f-523334524777'],
    $owner + ['name' => 'Frankfurt transit ingress', 'status' => 'production', 'move2production' => '2025-03-19',
    'description' => 'Assigned directly to the transit interface.']
);
Example('lnkCloudSecurityGroupToVirtualMachine', ['security_group_id' => $vmGroup, 'virtualmachine_id' => $vm]);
Example(
    'lnkCloudSecurityGroupToLogicalInterface',
    ['security_group_id' => $nicGroup, 'logicalinterface_id' => $transitNic]
);
Example(
    'CloudFirewallRule',
    ['security_group_id' => $nicGroup, 'provider_resource_id' => '0011263a-faca-4777-a2d4-04279905fb35'],
    ['name' => 'HTTPS from partner network', 'direction' => 'ingress', 'protocol' => 'tcp', 'ip_version' => 'ipv4',
    'source_ip' => '198.51.100.0/24',
    'port_range_start' => 443,
    'port_range_end' => 443]
);
Example(
    'CloudFirewallRule',
    ['logicalinterface_id' => $transitNic, 'provider_resource_id' => 'a27fd1ca-4955-40f3-b3f0-075d2998122b'],
    ['name' => 'Outbound DNS', 'direction' => 'egress', 'protocol' => 'udp', 'ip_version' => 'ipv4',
    'port_range_start' => 53,
    'port_range_end' => 53]
);
Example(
    'CloudFirewallRule',
    ['logicalinterface_id' => $managementNic, 'provider_resource_id' => '54a4ea30-48f0-4281-a5bb-4a2d39854043'],
    ['name' => 'Management echo requests', 'direction' => 'ingress', 'protocol' => 'icmp', 'ip_version' => 'ipv4',
    'icmp_type' => 8,
    'icmp_code' => 0]
);
// Audit examples describe synthetic rules only. No live firewall is contacted.
Example(
    'CloudFirewallRule',
    ['logicalinterface_id' => $managementNic, 'provider_resource_id' => 'b5ea2065-ea1c-4c84-9592-8eb979038ee1'],
    ['name' => 'Demo SSH review', 'direction' => 'ingress', 'protocol' => 'tcp', 'ip_version' => 'ipv4',
        'source_ip' => '0.0.0.0/0', 'port_range_start' => 22, 'port_range_end' => 22]
);
Example(
    'CloudFirewallRule',
    ['security_group_id' => $nicGroup, 'provider_resource_id' => '3dabdf0a-cfa3-4f2a-bfb3-eecff9574abf'],
    ['name' => 'Demo Remote Desktop review', 'direction' => 'ingress', 'protocol' => 'tcp', 'ip_version' => 'ipv6',
        'source_ip' => '::/0', 'port_range_start' => 3389, 'port_range_end' => 3389]
);

$classic = Example(
    'CloudClassicLoadBalancer',
    $cloud + ['provider_resource_id' => 'fb948f38-b018-455e-96db-b66111fa6df8'],
    $owner + ['name' => 'Frankfurt Classic A', 'status' => 'production', 'move2production' => '2025-03-20',
        'description' => 'Balances traffic to the transit interface of the Frankfurt demo VM.',
    'dhcp' => false,
    'ip_address_id' => Example(
        'IPv4Address',
        ['subnet_id' => $subnet, 'ip' => '203.0.113.64'],
        $owner
    )]
);
Example(
    'CloudClassicLoadBalancer',
    $cloud + ['provider_resource_id' => 'b051ddc2-e03a-4362-b983-42e83fcb8268'],
    $owner + ['name' => 'Frankfurt Classic B', 'status' => 'production', 'move2production' => '2025-03-21',
        'description' => 'Second balancer available for the application, currently without member interfaces.',
    'dhcp' => true,
    'ip_address_id' => Example(
        'IPv4Address',
        ['subnet_id' => $subnet, 'ip' => '203.0.113.65'],
        $owner
    )]
);
Example(
    'lnkCloudClassicLoadBalancerToLogicalInterface',
    ['load_balancer_id' => $classic, 'logicalinterface_id' => $transitNic]
);
Example(
    'CloudObjectStorageBucket',
    ['provider_id' => $provider, 'owner_type' => 'contract',
    'owner_identifier' => '83472901', 'name' => 'example-contract-archive'],
    $owner + ['region' => 'eu-central-4', 'status' => 'production', 'move2production' => '2025-03-19',
    'description' => 'Contract-owned archive for the Frankfurt demo applications.']
);
Example(
    'CloudObjectStorageBucket',
    ['provider_id' => $provider, 'owner_type' => 'user',
    'owner_identifier' => '732e4c40e86368c5de87a87f0ef82909c6a9ec96d410193fe482504e7681787c',
    'name' => 'example-user-exports'],
    $owner + ['region' => 'eu-central-2', 'status' => 'production', 'move2production' => '2025-03-20',
    'description' => 'User-owned storage for exported demo reports.']
);
$applicationBackup = Example(
    'CloudBackupUnit',
    $owner + ['provider_resource_id' => 'f32e9845-1057-49ca-a556-5a9ee16737af'],
    ['name' => 'Application backups', 'email' => 'backups@example.org', 'status' => 'production',
    'move2production' => '2024-03-15',
    'description' => 'Backup unit selected when provisioning the application disks.']
);
$archiveBackup = Example(
    'CloudBackupUnit',
    $owner + ['provider_resource_id' => '5b0d5fdf-ec04-4ac7-a500-98129cd095a4'],
    ['name' => 'Archive backups', 'status' => 'production', 'move2production' => '2024-03-18',
    'description' => 'Backup unit available to the customer for future archive volumes.']
);
$dataDisk = Example(
    'CloudBlockVolume',
    $cloud + ['provider_resource_id' => '20db1189-d878-4f4b-936d-f3931baf88ab'],
    $owner + ['name' => 'Frankfurt application data', 'backup_unit_id' => $applicationBackup,
        'capacity_gb' => 80, 'storage_class' => 'SSD',
        'status' => 'production', 'move2production' => '2024-03-19',
    'description' => 'Detachable data disk for the application on the Frankfurt demo VM.']
);
Example('lnkCloudBlockVolumeToVirtualMachine', ['volume_id' => $dataDisk, 'virtualmachine_id' => $vm]);
Example(
    'CloudBlockVolume',
    $cloud + ['provider_resource_id' => 'be613897-200f-4030-bc9f-b9e63f4712b1'],
    $owner + ['name' => 'Frankfurt spare volume', 'backup_unit_id' => $applicationBackup,
        'capacity_gb' => 160, 'storage_class' => 'HDD',
        'status' => 'production', 'move2production' => '2024-03-20',
    'description' => 'Spare volume held in the Frankfurt VDC and available for attachment.']
);
$scratchDisk = Example(
    'CloudBlockVolume',
    $cloud + ['provider_resource_id' => 'd58eda2f-b72d-4cfd-a9b2-ab7a35a17543'],
    $owner + ['name' => 'Frankfurt scratch volume', 'capacity_gb' => 40, 'storage_class' => 'HDD',
        'status' => 'production', 'move2production' => '2024-03-21',
    'description' => 'Temporary workspace provisioned without a backup unit.']
);
echo "Backup units: Application backups $applicationBackup, Archive backups $archiveBackup; "
    ."application volume $dataDisk, scratch volume $scratchDisk.\n";
// One renewal, two overlapping issues and an independent upload in the customer's certificate inventory.
$certificateOwner = $owner + ['provider_id' => $provider, 'status' => 'production'];
$certificateKey = ['provider_id' => $provider, 'org_id' => $owner['org_id']];
$issuer = Example(
    'CloudCertificateProvider',
    $certificateKey + ['provider_resource_id' => 'f731ea8c-f2b6-4813-a3bd-2799ecae731a'],
    $certificateOwner + ['name' => 'Demo ACME account', 'move2production' => '2025-01-02',
    'description' => 'ACME account used by the example certificate renewal.']
);
$portalNames = ['common_name' => 'portal.example.org', 'subject_alternative_names' => 'www.example.org'];
$renewal = Example(
    'CloudCertificateAutomation',
    $certificateKey + ['provider_resource_id' => '4abc6be2-055d-4430-b3ad-2fb302acda04'],
    $certificateOwner + $portalNames + ['name' => 'Portal certificate renewal', 'certificate_provider_id' => $issuer,
    'key_algorithm' => 'rsa2048',
    'move2production' => '2025-01-03',
    'description' => 'Automatic renewal for the example portal.']
);
$portalCertificate = $certificateOwner + $portalNames + ['automation_id' => $renewal];
Example(
    'CloudCertificate',
    $certificateKey + ['provider_resource_id' => '2c252b9f-ddb9-4358-8efe-cb272e2657db'],
    $portalCertificate + ['name' => 'Portal certificate 2025', 'valid_from' => '2025-01-03 00:00:00',
        'valid_until' => '2026-01-03 23:59:59', 'serial_number' => '00:9A:01', 'move2production' => '2025-01-03',
    'description' => 'Previous issue, still listed after its validity period.']
);
Example(
    'CloudCertificate',
    $certificateKey + ['provider_resource_id' => 'edd026e4-b48e-4abf-b496-6d3e76f042d2'],
    $portalCertificate + ['name' => 'Portal certificate 2026', 'valid_from' => '2025-12-20 12:00:00',
        'valid_until' => '2026-12-20 12:00:00', 'serial_number' => '00:9A:02', 'move2production' => '2025-12-20',
    'description' => 'Renewed certificate for the example portal.']
);
Example(
    'CloudCertificate',
    $certificateKey + ['provider_resource_id' => '0fd285fc-cec7-461a-a2b9-1a89748f413b'],
    $certificateOwner + ['name' => 'Uploaded mail certificate', 'common_name' => 'mail.example.org',
        'valid_from' => '2026-01-18 00:00:00', 'valid_until' => '2027-01-18 00:00:00', 'serial_number' => '00:B4:19',
    'move2production' => '2026-01-18',
    'description' => 'Standalone certificate uploaded to Certificate Manager.']
);
echo "Certificate renewal $renewal has two issued certificates.\n";
// Shared operational context for the Frankfurt network examples.
$team = Example('Team', $owner + ['name' => 'Frankfurt Demo Network Operations']);
$document = Example(
    'DocumentWeb',
    $owner + ['name' => 'Frankfurt Demo Network Runbook'],
    ['description' => 'Operating instructions for the Frankfurt LANs, gateways and load balancer.',
        'url' => 'https://example.org/frankfurt-network-runbook']
);
$application = Example(
    'ApplicationSolution',
    $owner + ['name' => 'Frankfurt Demo Application'],
    ['move2production' => '2024-03-18',
        'description' => 'Application service hosted in Frankfurt and reached through the public load balancer.']
);
$group = Example(
    'Group',
    $owner + ['name' => 'Frankfurt Demo Network'],
    ['description' => 'Groups the Frankfurt network resources maintained by the network operations team.',
        'status' => 'production']
);
foreach ([$back, $crossConnect, $nat, $balancer, $applicationBalancer, $ipsec, $wireguard] as $ci) {
    Example('lnkContactToFunctionalCI', ['functionalci_id' => $ci, 'contact_id' => $team]);
    Example('lnkDocumentToFunctionalCI', ['functionalci_id' => $ci, 'document_id' => $document]);
    Example(
        'lnkApplicationSolutionToFunctionalCI',
        ['functionalci_id' => $ci, 'applicationsolution_id' => $application]
    );
    Example('lnkGroupToCI', ['ci_id' => $ci, 'group_id' => $group]);
}
echo "Cloud, VM, block volume, LAN, gateway, load balancer and IP address examples are available.\n";
