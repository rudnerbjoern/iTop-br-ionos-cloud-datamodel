<?php

declare(strict_types=1);

require '/var/www/html/approot.inc.php';
require_once APPROOT.'application/startup.inc.php';

if (MetaModel::GetConfig()->Get('db_name') !== 'itop_cloud_preview'
    || MetaModel::GetConfig()->Get('app_root_url') !== 'http://localhost:8081/') {
    throw new RuntimeException('Unexpected preview installation.');
}

/** Return the existing example or create it with its initial field values. */
function example(string $class, array $key, array $defaults = []): int
{
    $query = new DBObjectSearch($class);
    foreach ($key as $field => $value) {
        $query->AddCondition($field, $value, '=');
    }
    $rows = new DBObjectSet($query);
    if ($rows->Count() > 1) {
        throw new RuntimeException("Ambiguous preview example for $class.");
    }
    if (!$row = $rows->Fetch()) {
        $row = MetaModel::NewObject($class);
        foreach ($key + $defaults as $field => $value) {
            $row->Set($field, $value);
        }
        $row->DBInsert();
    }
    return (int) $row->GetKey();
}

$provider = example('Organization', ['name' => 'IONOS'], ['code' => 'IONOS']);
$owner = ['org_id' => example('Organization', ['code' => 'CLOUD-DEMO'], ['name' => 'Cloud Preview'])];
$location = example('Location', ['org_id' => $provider, 'name' => 'de/fra'],
    ['city' => 'Frankfurt am Main', 'country' => 'Germany', 'status' => 'active']);
$vdc = example('Cloud', ['provider_id' => $provider, 'provider_resource_id' => 'demo-vdc-01'],
    $owner + ['name' => 'Demo VDC Frankfurt', 'location_id' => $location]);
$cloud = ['cloud_id' => $vdc];
$front = example('CloudLan', $cloud + ['provider_resource_id' => '3'],
    $owner + ['name' => 'Frankfurt Public frontend', 'public' => true]);
$back = example('CloudLan', $cloud + ['provider_resource_id' => '7'], $owner + ['name' => 'Frankfurt Transit LAN 7']);
$nat = example('CloudNatGateway', $cloud + ['provider_resource_id' => 'demo-nat-01'], $owner + ['name' => 'Demo NAT Gateway']);
$balancer = example('CloudNetworkLoadBalancer', $cloud + ['provider_resource_id' => 'demo-gh3-nlb-01'],
    $owner + ['name' => 'GH-3 Demo Network Load Balancer', 'listener_lan_id' => $front, 'backend_lan_id' => $back]);
$block = example('IPv4Block', $owner + ['name' => 'Demo public egress block'],
    ['firstip' => '203.0.113.0', 'lastip' => '203.0.113.255']);
$subnet = example('IPv4Subnet', ['block_id' => $block, 'ip' => '203.0.113.0'],
    $owner + ['name' => 'Demo public egress subnet', 'mask' => '255.255.255.0']);
$ip = example('IPv4Address', ['subnet_id' => $subnet, 'ip' => '203.0.113.10'], $owner);
example('lnkCloudToIPObject', $cloud + ['ipobject_id' => $subnet]);
$ipv6Block = example('IPv6Block', $owner + ['name' => 'Demo Frankfurt IPv6 block'],
    ['firstip' => '2001:db8:84:1000::', 'lastip' => '2001:db8:84:10ff:ffff:ffff:ffff:ffff']);
example('lnkCloudToIPObject', $cloud + ['ipobject_id' => $ipv6Block]);
example('CloudNatGatewayPublicAddress', ['nat_gateway_id' => $nat, 'ipaddress_id' => $ip]);
$attachment = example('CloudNatGatewayLan', ['nat_gateway_id' => $nat, 'cloud_lan_id' => $back]);
$transitBlock = example('IPv4Block', $owner + ['name' => 'Demo NAT transit block'],
    ['firstip' => '10.77.7.0', 'lastip' => '10.77.7.255']);
$transitSubnet = example('IPv4Subnet', ['block_id' => $transitBlock, 'ip' => '10.77.7.0'],
    $owner + ['name' => 'Demo NAT transit subnet', 'mask' => '255.255.255.0']);
$transitIp = example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.10'], $owner);
example('CloudNatGatewayLanAddress', ['attachment_id' => $attachment, 'ipaddress_id' => $transitIp], ['prefix_length' => 24]);
example('CloudNetworkLoadBalancerListenerAddress', ['load_balancer_id' => $balancer, 'ipaddress_id' => $ip]);
$backendIp = example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.20'], $owner);
example('lnkCloudToIPObject', $cloud + ['ipobject_id' => $transitSubnet]);
$ipsec = example('CloudIpsecGateway', $cloud + ['provider_resource_id' => 'demo-gh5-ipsec'],
    $owner + ['name' => 'Demo GH-5 IPsec', 'ionos_tier' => 'STANDARD', 'ike_version' => 'IKEv2', 'public_endpoint_id' => $ip]);
$vpnLan = example('CloudVpnGatewayLan', ['vpn_gateway_id' => $ipsec, 'cloud_lan_id' => $back]);
$vpnIp = example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.30'], $owner);
example('CloudVpnGatewayLanAddress', ['attachment_id' => $vpnLan, 'ipaddress_id' => $vpnIp], ['prefix_length' => 24]);
$wireguard = example('CloudWireGuardGateway', $cloud + ['provider_resource_id' => 'demo-vpn-wireguard'],
    $owner + ['name' => 'Frankfurt Demo WireGuard', 'ionos_tier' => 'STANDARD_HA', 'listen_port' => 51820, 'public_endpoint_id' => $ip]);
$interfaceIp = example('IPv4Address', ['subnet_id' => $transitSubnet, 'ip' => '10.77.7.31'], $owner);
example('CloudVpnGatewayInterfaceAddress', ['vpn_gateway_id' => $wireguard, 'ipaddress_id' => $interfaceIp], ['prefix_length' => 24]);
example('CloudNetworkLoadBalancerBackendAddress', ['load_balancer_id' => $balancer, 'ipaddress_id' => $backendIp], ['prefix_length' => 24]);
example('VirtualMachine', ['virtualhost_id' => $vdc, 'provider_resource_id' => '00000000-0000-4000-8000-000000000010'],
    $owner + ['name' => 'Frankfurt Demo VM', 'ionos_server_type' => 'ENTERPRISE']);
echo "Cloud, VM, LAN, gateway, load balancer and IP address examples are available.\n";
