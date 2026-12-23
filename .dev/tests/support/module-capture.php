<?php

/** Provide isolated metadata and language registration doubles. */

declare(strict_types=1);

// This stub is loaded only in an isolated test process, never by iTop.
/**
 * Capture registrations without running the iTop installer.
 *
 * @since 0.4.0
 */
final class SetupWebPage
{
    /** @var array<string, array<string, mixed>> */
    public static array $aModules = [];

    /** @param array<string, mixed> $aMetadata */
    public static function AddModule(string $sFile, string $sId, array $aMetadata): void
    {
        self::$aModules[$sId] = $aMetadata;
    }
}

/**
 * Collect language entries in registration order for offline assertions.
 *
 * @since 0.4.0
 */
final class Dict
{
    /** @var array<string, array<string, string>> */
    public static array $aLanguages = [];

    public static function Reset(): void
    {
        self::$aLanguages = [];
    }

    /** @param array<string, string> $aEntries */
    public static function Add(string $sLocale, string $sLabel, string $sNativeLabel, array $aEntries): void
    {
        self::$aLanguages[$sLocale] = array_replace(self::$aLanguages[$sLocale] ?? [], $aEntries);
    }
}
