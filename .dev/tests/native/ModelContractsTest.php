<?php

/**
 * Check the IONOS class deltas, field placement and provider location samples.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../scripts/release-version.php';
require_once __DIR__.'/module-resources.php';
require_once __DIR__.'/field-contracts.php';
require_once __DIR__.'/location-sample.php';

/**
 * Verify provider fields on existing classes and the optional location snapshot.
 *
 * @since 0.4.0
 */
final class ModelContractsTest extends TestCase
{
    /**
     * @throws \PHPUnit\Framework\Exception If the test cannot verify the expected result.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function ProviderFieldsAndPresentation(): void
    {
        $id = IONOS_MODULE;
        $module = dirname(__DIR__, 3).'/'.$id;
        $model = simplexml_load_file("$module/datamodel.$id.xml", options: LIBXML_NONET);
        self::assertNotFalse($model);
        self::assertSame('3.3', (string) $model['version']);
        self::assertCount(6, $model->classes->class);
        self::assertCount(6, $model->xpath('classes/class[@_delta="must_exist"]') ?: []);
        self::assertCount(5, $model->xpath('classes/class/fields/field[@_delta="define"]') ?: []);
        $cloud = $model->xpath('classes/class[@id="Cloud"]')[0] ?? null;
        self::assertNotNull($cloud);
        $field = $cloud->xpath('fields/field[@id="ionos_sec_auth_protection"]')[0] ?? null;
        self::assertNotNull($field);
        self::assertSame('AttributeEnum', (string) $field->attributes('xsi', true)->type);
        self::assertSame('unknown', (string) $field->default_value);
        self::assertSame('false', (string) $field->is_null_allowed);
        self::assertSame(['unknown', 'yes', 'no'], array_map('strval', $field->xpath('values/value/code') ?: []));
        self::assertCount(1, $cloud->xpath('presentation/details//item[@id="ionos_sec_auth_protection"]') ?: []);
        VerifyClassIcons($module, $model);
        CheckProviderFields($model);
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function ProviderLocationSample(): void
    {
        $path = dirname(__DIR__, 3).'/'.IONOS_MODULE.'/data/data.sample.ionos.xml';
        self::assertFileExists($path);
        CheckProviderLocationSample($path);
    }
}
