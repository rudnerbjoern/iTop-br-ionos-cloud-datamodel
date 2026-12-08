<?php

/**
 * English labels for IONOS Cloud inventory.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

Dict::Add('EN US', 'English', 'English', [
    'Cloud:IONOS' => 'IONOS',
    'Class:Cloud/Attribute:ionos_sec_auth_protection' => 'Additional access protection',
    'Class:Cloud/Attribute:ionos_sec_auth_protection+' => 'Whether IONOS requires additional authentication for this virtual datacenter.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown' => 'Unknown',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes' => 'Yes',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no' => 'No',

    'Class:VirtualMachine/Attribute:ionos_server_type' => 'IONOS server type',


    'Class:CloudVpnGateway/Attribute:ionos_tier' => 'IONOS tier',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD' => 'Standard',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA' => 'Standard (high availability)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED' => 'Enhanced',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA' => 'Enhanced (high availability)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM' => 'Premium',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA' => 'Premium (high availability)',

    'Class:CloudDatabaseService/Attribute:ionos_database_version' => 'Database version',
    'Class:CloudDatabaseService/Attribute:ionos_database_version+' => 'Database engine version reported by IONOS for the managed database service.',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count' => 'Instance count',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count+' => 'Total number of database instances, including the primary.',
]);
