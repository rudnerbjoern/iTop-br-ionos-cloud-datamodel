<?php

/** Compare paired language registrations and numbered placeholders. */

declare(strict_types=1);

/**
 * Collects one owned language file in an isolated CLI process.
 * @since 0.4.0
 */
final class DictionaryCapture
{
    private static string $sExpectedLocale;
    /** @var array<string, string> */
    private static array $aEntries;

    /**
     * @return array<string, string> Entries in registration order.
     * @throws RuntimeException If the input cannot be read or its registration is invalid.
     */
    public static function ReadFile(string $sPath, string $sLocale): array
    {
        if (!is_file($sPath) || !is_readable($sPath)) {
            throw new RuntimeException("Cannot read dictionary file {$sPath}.");
        }
        self::$sExpectedLocale = $sLocale;
        self::$aEntries = [];
        require realpath($sPath);
        return self::$aEntries;
    }

    /**
     * @param array<array-key, mixed> $aEntries Unvalidated entries supplied by one Dict::Add call.
     * @throws RuntimeException For a wrong locale, non-text entry or duplicate key.
     */
    public static function Add(
        string $sLanguageCode,
        string $sEnglishLanguageDesc,
        string $sLocalizedLanguageDesc,
        array $aEntries
    ): void {
        if ($sLanguageCode !== self::$sExpectedLocale) {
            throw new RuntimeException("Unexpected registration language {$sLanguageCode}.");
        }
        foreach ($aEntries as $sKey => $sText) {
            if (array_key_exists($sKey, self::$aEntries)) {
                throw new RuntimeException("Duplicate registration of {$sKey} in {$sLanguageCode}.");
            }
            if (!is_string($sKey) || !is_string($sText)) {
                throw new RuntimeException("Expected a text key and translation in {$sLanguageCode}.");
            }
            self::$aEntries[$sKey] = $sText;
        }
    }
}

/**
 * @return list<string> Distinct argument positions and conversions, independent of sentence order.
 */
function NumberedPlaceholders(string $sText, string $sContext): array
{
    $sConversions = '[bcdeEfFgGhHosuxX]';
    $sPattern = '~%%|%([1-9][0-9]*)\$(?:[-+ 0]|\'.)*[0-9]*(?:\.[0-9]+)?('.$sConversions.')'
        .'|%(?:[0-9]+\$|\*|[-+0]*[0-9]*(?:\.[0-9]+)?'.$sConversions.'\b)~s';
    preg_match_all($sPattern, $sText, $aMatches, PREG_SET_ORDER);
    $aSignature = [];
    foreach ($aMatches as $aMatch) {
        if (isset($aMatch[1], $aMatch[2])) {
            $aSignature[$aMatch[1].':'.$aMatch[2]] = true;
        } elseif ($aMatch[0] !== '%%') {
            fwrite(STDERR, "Review format {$aMatch[0]} at its call site ({$sContext}).\n");
        }
    }
    ksort($aSignature);
    return array_keys($aSignature);
}

/**
 * @param array<string, string> $aEntries One module's contributions in source order.
 * @throws RuntimeException If locally defined entries violate the required grouping.
 */
function CheckGrouping(array $aEntries): void
{
    $aClassesWithStimuli = [];
    $aKeys = array_keys($aEntries);
    $aPositions = array_flip($aKeys);
    $aClassesWithAttributes = [];
    $sSection = '';
    foreach ($aKeys as $iIndex => $sKey) {
        $sPrevious = $aKeys[$iIndex - 1] ?? '';
        if (preg_match('~^(Class:[^/]+)/Stimulus:~', $sKey, $aClass) === 1) {
            if (isset($aClassesWithAttributes[$aClass[1]]) && $sSection !== $aClass[1]) {
                throw new RuntimeException("Group {$sKey} with the attributes of {$aClass[1]}.");
            }
            $aClassesWithStimuli[$aClass[1]] = true;
        }
        if (preg_match('~^(Class:[^/]+)/Attribute:~', $sKey, $aClass) === 1) {
            $aClassesWithAttributes[$aClass[1]] = true;
            if (isset($aClassesWithStimuli[$aClass[1]])) {
                throw new RuntimeException("Place {$sKey} before the stimuli of {$aClass[1]}.");
            }
        }
        preg_match('~^(Class:[^/+]+)~', $sKey, $aClass);
        $sSection = $aClass[1] ?? '';
        if (preg_match('~^(Class:[^/]+/Attribute:[^/]+)/Value:([^/+]+)(\+?)$~D', $sKey, $aValue) === 1) {
            $sAttribute = $aValue[1];
            $sLabel = $sAttribute.'/Value:'.$aValue[2];
            if ($aValue[3] === '+' && isset($aEntries[$sLabel]) && $sPrevious !== $sLabel) {
                throw new RuntimeException("Place {$sKey} immediately after {$sLabel}.");
            }
            if (isset($aEntries[$sAttribute])) {
                $sGroupStart = isset($aEntries[$sAttribute.'+']) ? $sAttribute.'+' : $sAttribute;
                if ($sGroupStart !== $sAttribute && $aPositions[$sGroupStart] !== $aPositions[$sAttribute] + 1) {
                    throw new RuntimeException("Keep the label and description of {$sAttribute} together.");
                }
                if (
                    $iIndex <= $aPositions[$sGroupStart]
                    || ($sPrevious !== $sGroupStart && !str_starts_with($sPrevious, $sAttribute.'/Value:'))
                ) {
                    throw new RuntimeException("Keep {$sKey} in the value group of {$sAttribute}.");
                }
            }
        }
    }
}

class_alias(DictionaryCapture::class, 'Dict');

if (!isset($argc, $argv) || $argc < 3 || ($argc - 1) % 2 !== 0) {
    fwrite(STDERR, "Supply the English and German file paths for each module, in pairs.\n");
    exit(1);
}

try {
    $aProviders = [];
    for ($i = 1; $i < $argc; $i += 2) {
        $aPair = [];
        foreach (['EN US' => $argv[$i], 'DE DE' => $argv[$i + 1]] as $sLocale => $sFile) {
            $aEntries = DictionaryCapture::ReadFile($sFile, $sLocale);
            CheckGrouping($aEntries);
            if ($aEntries === []) {
                fwrite(STDERR, "Review empty dictionary contribution in {$sFile}.\n");
            }
            foreach (array_keys($aEntries) as $sKey) {
                if (isset($aProviders[$sLocale][$sKey])) {
                    $sOther = $aProviders[$sLocale][$sKey];
                    fwrite(STDERR, "Review possible override of {$sKey} ({$sLocale}) in {$sOther} and {$sFile}.\n");
                }
                $aProviders[$sLocale][$sKey] = $sFile;
            }
            $aPair[$sLocale] = $aEntries;
        }
        $aEnglish = $aPair['EN US'];
        $aGerman = $aPair['DE DE'];
        foreach (array_diff_key($aEnglish, $aGerman) as $sKey => $sText) {
            fwrite(STDERR, "Review DE DE provider for {$sKey} ({$sFile}).\n");
        }
        foreach (array_diff_key($aGerman, $aEnglish) as $sKey => $sText) {
            fwrite(STDERR, "Review EN US provider for {$sKey} ({$argv[$i]}).\n");
        }
        foreach (array_intersect_key($aEnglish, $aGerman) as $sKey => $sEnglish) {
            $aExpected = NumberedPlaceholders($sEnglish, "EN US {$sKey}");
            if ($aExpected !== NumberedPlaceholders($aGerman[$sKey], "DE DE {$sKey}")) {
                throw new RuntimeException("Numbered placeholder mismatch for {$sKey} against {$argv[$i]}.");
            }
        }
    }
} catch (RuntimeException $oError) {
    fwrite(STDERR, "{$sFile}: {$oError->getMessage()}\n");
    exit(1);
}
