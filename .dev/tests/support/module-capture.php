<?php

declare(strict_types=1);

// This stub is loaded only in an isolated test process, never by iTop.
final class SetupWebPage
{
    public static array $aModules = [];

    public static function AddModule(string $sFile, string $sId, array $aMetadata): void
    {
        self::$aModules[$sId] = $aMetadata;
    }
}

final class Dict
{
    public static array $aLanguages = [];

    public static function Add(string $sLocale, string $sLabel, string $sNativeLabel, array $aEntries): void
    {
        self::$aLanguages[$sLocale] = array_replace(self::$aLanguages[$sLocale] ?? [], $aEntries);
    }
}
