<?php

/** Compare localized labels and help text with the XML declarations. */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Match localized labels and explanations to the IONOS module definition.
 *
 * @since 0.4.0
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TranslationTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function Languages(): iterable
    {
        foreach (['en' => 'EN US', 'de' => 'DE DE', 'fr' => 'FR FR'] as $language => $locale) {
            yield $locale => [$language, $locale];
        }
    }

    /**
     * @throws \PHPUnit\Framework\Exception If the test cannot verify the expected result.
     */
    #[Test]
    #[DataProvider('Languages')]
    public function FieldAndValueDescriptions(string $sLanguage, string $sLocale): void
    {
        require_once __DIR__.'/../support/module-capture.php';
        require_once __DIR__.'/../../../scripts/release-version.php';
        $id = IONOS_MODULE;
        $dir = dirname(__DIR__, 3).'/'.$id;
        Dict::Reset();
        require "$dir/dictionaries/$sLanguage.dict.$id.php";
        self::assertArrayHasKey($sLocale, Dict::$aLanguages);
        $dictionary = Dict::$aLanguages[$sLocale];

        $model = simplexml_load_file("$dir/datamodel.$id.xml", options: LIBXML_NONET);
        self::assertNotFalse($model);
        $keys = [];
        foreach ($model->classes->class as $class) {
            foreach ($class->xpath('fields/field[@_delta="define"]') ?: [] as $field) {
                $attribute = 'Class:'.$class['id'].'/Attribute:'.$field['id'];
                $keys[] = $attribute;
                foreach ($field->xpath('values/value') ?: [] as $value) {
                    $keys[] = $attribute.'/Value:'.(string) ($value->code ?? $value['id']);
                }
            }
        }
        self::assertNotEmpty($keys);
        foreach ($keys as $key) {
            self::assertNotSame('', trim($dictionary[$key] ?? ''), $key);
            self::assertNotSame('', trim($dictionary[$key.'+'] ?? ''), $key.'+');
        }
    }
}
