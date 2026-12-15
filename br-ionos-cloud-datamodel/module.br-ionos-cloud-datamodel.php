<?php

/**
 * Register IONOS-specific fields and sample records for the Cloud data model.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

SetupWebPage::AddModule(__FILE__, 'br-ionos-cloud-datamodel/0.4.0', [
    'label' => 'IONOS Cloud data model',
    'category' => 'business',
    'itop_version' => '3.3.0',
    'dependencies' => [
        'br-cloud-datamodel/0.4.0',
    ],
    'mandatory' => false,
    'visible' => true,
    'datamodel' => [],
    'webservice' => [],
    'data.struct' => [],
    'data.sample' => ['data/data.sample.ionos.xml'],
    'doc.manual_setup' => '',
    'doc.more_information' => '',
    'settings' => [],
]);
