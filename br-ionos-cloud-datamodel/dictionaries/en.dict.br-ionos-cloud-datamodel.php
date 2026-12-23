<?php

/**
 * English labels for IONOS Cloud inventory.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

Dict::Add('EN US', 'English', 'English', [
    'Cloud:IONOS' => 'IONOS',
    'Class:Cloud/Attribute:ionos_sec_auth_protection' => 'Additional access protection',
    'Class:Cloud/Attribute:ionos_sec_auth_protection+' => 'Does access require additional authentication?',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no' => 'No',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no+' => 'No additional authentication is required.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown' => 'Unknown',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown+' =>
        'IONOS has not reported the authentication requirement.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes' => 'Yes',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes+' => 'Access requires additional authentication.',

    'Class:CloudDatabaseService/Attribute:ionos_database_version' => 'Engine version',
    'Class:CloudDatabaseService/Attribute:ionos_database_version+' => 'Engine version reported by IONOS.',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count' => 'Instance count',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count+' => 'Total instances, including the primary.',

    'Class:CloudVpnGateway/Attribute:ionos_tier' => 'IONOS tier',
    'Class:CloudVpnGateway/Attribute:ionos_tier+' => 'Service tier assigned to the VPN gateway by IONOS.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED' => 'Enhanced',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED+' => 'Enhanced VPN tier.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA' => 'Enhanced (high availability)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA+' => 'Enhanced VPN tier with high availability.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM' => 'Premium',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM+' => 'Premium VPN tier.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA' => 'Premium (high availability)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA+' => 'Premium VPN tier with high availability.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD' => 'Standard',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD+' => 'Standard VPN tier.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA' => 'Standard (high availability)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA+' => 'Standard VPN tier with high availability.',

    'Class:VirtualMachine/Attribute:ionos_server_type' => 'IONOS server type',
    'Class:VirtualMachine/Attribute:ionos_server_type+' => 'Server type reported by IONOS for this virtual machine.',
]);
