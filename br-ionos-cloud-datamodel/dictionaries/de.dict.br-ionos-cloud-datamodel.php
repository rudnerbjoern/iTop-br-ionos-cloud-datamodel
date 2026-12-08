<?php

/**
 * German labels for IONOS Cloud inventory.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

Dict::Add('DE DE', 'German', 'Deutsch', [
    'Cloud:IONOS' => 'IONOS',
    'Class:VirtualMachine/Attribute:ionos_server_type' => 'IONOS-Servertyp',
    'Class:Cloud/Attribute:ionos_sec_auth_protection' => 'Zusätzlicher Zugriffsschutz',
    'Class:Cloud/Attribute:ionos_sec_auth_protection+' => 'Gibt an, ob IONOS für dieses virtuelle Datacenter eine zusätzliche Authentifizierung verlangt.',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:unknown' => 'Unbekannt',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:yes' => 'Ja',
    'Class:Cloud/Attribute:ionos_sec_auth_protection/Value:no' => 'Nein',


    'Class:CloudVpnGateway/Attribute:ionos_tier' => 'IONOS-Tarifstufe',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD' => 'Standard',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:STANDARD_HA' => 'Standard (Hochverfügbarkeit)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED' => 'Enhanced',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:ENHANCED_HA' => 'Enhanced (Hochverfügbarkeit)',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM' => 'Premium',
    'Class:CloudVpnGateway/Attribute:ionos_tier/Value:PREMIUM_HA' => 'Premium (Hochverfügbarkeit)',

    'Class:CloudDatabaseService/Attribute:ionos_database_version' => 'Datenbankversion',
    'Class:CloudDatabaseService/Attribute:ionos_database_version+' => 'Von IONOS gemeldete Version der Datenbank-Engine des Datenbankdienstes.',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count' => 'Anzahl der Instanzen',
    'Class:CloudDatabaseService/Attribute:ionos_instance_count+' => 'Gesamtzahl der Datenbankinstanzen einschließlich der Primärinstanz.',
]);
