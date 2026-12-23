<?php

/**
 * German labels for IONOS Cloud inventory.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

Dict::Add('DE DE', 'German', 'Deutsch', [
    'Cloud:IONOS' => 'IONOS',
    'Class:Cloud/Attribute:ionos_sec_auth_protection' => 'Zusätzlicher Zugriffsschutz',
    'Class:Cloud/Attribute:ionos_sec_auth_protection+' =>
        'Ist für den Zugriff eine zusätzliche Authentifizierung erforderlich?',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no' => 'Nein',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no+' =>
        'Für den Zugriff ist keine zusätzliche Authentifizierung erforderlich.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown' => 'Unbekannt',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown+' =>
        'IONOS hat keine Angabe zur zusätzlichen Authentifizierung geliefert.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes' => 'Ja',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes+' =>
        'Der Zugriff erfordert eine zusätzliche Authentifizierung.',

    'Class:CloudDatabaseService/Attribute:ionos_database_version' => 'Engine-Version',
    'Class:CloudDatabaseService/Attribute:ionos_database_version+' => 'Von IONOS gemeldete Engine-Version.',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count' => 'Anzahl der Instanzen',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count+' => 'Gesamtzahl einschließlich der Primärinstanz.',

    'Class:CloudVpnGateway/Attribute:ionos_tier' => 'IONOS-Tarifstufe',
    'Class:CloudVpnGateway/Attribute:ionos_tier+' => 'Von IONOS zugewiesene Leistungsstufe des VPN-Gateways.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED' => 'Enhanced',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED+' => 'VPN-Leistungsstufe Enhanced.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA' => 'Enhanced (Hochverfügbarkeit)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA+' =>
        'VPN-Leistungsstufe Enhanced mit Hochverfügbarkeit.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM' => 'Premium',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM+' => 'VPN-Leistungsstufe Premium.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA' => 'Premium (Hochverfügbarkeit)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA+' =>
        'VPN-Leistungsstufe Premium mit Hochverfügbarkeit.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD' => 'Standard',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD+' => 'VPN-Leistungsstufe Standard.',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA' => 'Standard (Hochverfügbarkeit)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA+' =>
        'VPN-Leistungsstufe Standard mit Hochverfügbarkeit.',

    'Class:VirtualMachine/Attribute:ionos_server_type' => 'IONOS-Servertyp',
    'Class:VirtualMachine/Attribute:ionos_server_type+' =>
        'Von IONOS gemeldeter Servertyp dieser virtuellen Maschine.',
]);
