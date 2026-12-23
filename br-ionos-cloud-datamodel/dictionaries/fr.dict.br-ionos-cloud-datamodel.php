<?php

/**
 * French labels for IONOS Cloud inventory.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

Dict::Add('FR FR', 'French', 'Français', [
    'Cloud:IONOS' => 'IONOS',
    'Class:Cloud/Attribute:ionos_sec_auth_protection' => 'Protection supplémentaire des accès',
    'Class:Cloud/Attribute:ionos_sec_auth_protection+' =>
        'L’accès nécessite-t-il une authentification supplémentaire ?',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no' => 'Non',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no+' => 'Aucune authentification supplémentaire requise.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown' => 'Inconnue',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown+' =>
        'IONOS ne précise pas si une authentification supplémentaire est requise.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes' => 'Oui',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes+' =>
        'L’accès nécessite une authentification supplémentaire.',

    'Class:CloudDatabaseService/Attribute:ionos_database_version' => 'Version du moteur',
    'Class:CloudDatabaseService/Attribute:ionos_database_version+' => 'Version du moteur indiquée par IONOS.',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count' => 'Nombre d’instances',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count+' => 'Nombre total, instance principale comprise.',

    'Class:CloudVpnGateway/Attribute:ionos_tier' => 'Niveau de service IONOS',
    'Class:CloudVpnGateway/Attribute:ionos_tier+' => 'Niveau de service attribué par IONOS à la passerelle VPN.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED' => 'Enhanced',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED+' => 'Niveau VPN Enhanced.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA' => 'Enhanced (haute disponibilité)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA+' =>
        'Niveau VPN Enhanced avec haute disponibilité.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM' => 'Premium',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM+' => 'Niveau VPN Premium.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA' => 'Premium (haute disponibilité)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA+' => 'Niveau VPN Premium avec haute disponibilité.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD' => 'Standard',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD+' => 'Niveau VPN Standard.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA' => 'Standard (haute disponibilité)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA+' =>
        'Niveau VPN Standard avec haute disponibilité.',

    'Class:VirtualMachine/Attribute:ionos_server_type' => 'Type de serveur IONOS',
    'Class:VirtualMachine/Attribute:ionos_server_type+' =>
        'Type de serveur indiqué par IONOS pour cette machine virtuelle.',
]);
