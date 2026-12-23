<?php

/** Discover the four runtime modules from the extension descriptor. */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use RuntimeException;

/**
 * Resolve registered runtime directories from the bundle descriptor.
 *
 * @since 0.4.0
 */
final class BundleFiles
{
    /**
     * @return array<string, string> Module IDs mapped to their runtime directory.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    public static function Modules(string $sBundle): array
    {
        $descriptor = simplexml_load_file($sBundle.'/extension.xml');
        if ($descriptor === false) {
            throw new RuntimeException('Cannot read the bundle descriptor.');
        }
        $modules = [];
        foreach ($descriptor->modules->module as $module) {
            $id = (string) $module->id;
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) || isset($modules[$id])) {
                throw new RuntimeException('Invalid or duplicate bundled module ID.');
            }
            $directory = $sBundle.'/'.$id;
            if (!is_file($directory.'/module.'.$id.'.php')) {
                throw new RuntimeException('Missing module registration: '.$id);
            }
            $modules[$id] = $directory;
        }
        if (!isset($modules[(string) $descriptor->extension_code])) {
            throw new RuntimeException('The bundle must declare a module with the same ID as the extension.');
        }
        if (count(glob($sBundle.'/*/module.*.php') ?: []) !== count($modules)) {
            throw new RuntimeException('The descriptor must list every bundled module.');
        }
        return $modules;
    }
}
