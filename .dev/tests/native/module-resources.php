<?php

/**
 * Check translated dictionary keys and class artwork in a released module.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

namespace BR\IonosCloud\Datamodel\Tests;

use PhpToken;
use RuntimeException;
use SimpleXMLElement;

/**
 * Check that each supported language defines every dictionary key exactly once.
 *
 * @param string $sDirectory Module directory containing its dictionaries.
 * @throws RuntimeException When a dictionary is missing, empty or has a missing or duplicate key.
 */
function VerifyDictionaryKeys(string $sDirectory): void
{
    $module = basename($sDirectory);
    $keys = [];
    foreach (['en', 'de', 'fr'] as $language) {
        $path = "$sDirectory/dictionaries/$language.dict.$module.php";
        if (!is_file($path)) {
            throw new RuntimeException("$module [$language]: missing dictionary $path");
        }
        $keys[$language] = [];
        $previous = null;
        // PHP overwrites duplicate array keys at runtime. Inspect the literal keys before evaluation.
        $source = file_get_contents($path);
        if ($source === false) {
            throw new RuntimeException("Cannot read dictionary $path");
        }
        foreach (PhpToken::tokenize($source, TOKEN_PARSE) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }
            if ($token->id === T_DOUBLE_ARROW) {
                if ($previous?->id !== T_CONSTANT_ENCAPSED_STRING) {
                    throw new RuntimeException(
                        "$module [$language]: expected a literal dictionary key on line $token->line"
                    );
                }
                $literal = $previous->text;
                $key = substr($literal, 1, -1);
                $key = $literal[0] === "'" ? strtr($key, ["\\'" => "'", "\\\\" => "\\"]) : stripcslashes($key);
                if (isset($keys[$language][$key])) {
                    throw new RuntimeException(
                        "$module [$language]: duplicate dictionary key '$key' on line $previous->line"
                    );
                }
                $keys[$language][$key] = true;
            }
            $previous = $token;
        }
    }

    $all = $keys['en'] + $keys['de'] + $keys['fr'];
    if (!$all) {
        throw new RuntimeException("$module: all three dictionaries are empty");
    }
    foreach ($keys as $language => $translated) {
        $missing = array_keys(array_diff_key($all, $translated));
        if ($missing) {
            throw new RuntimeException("$module [$language]: missing dictionary keys: ".implode(', ', $missing));
        }
    }
}

/**
 * Check module-local artwork for new classes and explicitly overridden class icons.
 *
 * @param string $sDirectory Module directory used to resolve relative image paths.
 * @param SimpleXMLElement $model Module's iTop XML design.
 * @throws RuntimeException When an icon declaration or the referenced SVG is invalid.
 */
function VerifyClassIcons(string $sDirectory, SimpleXMLElement $model): void
{
    $module = basename($sDirectory);
    $classes = $model->xpath('/itop_design/classes/class[@_delta="define" or properties/style/icon]');
    if (!is_array($classes)) {
        throw new RuntimeException('Cannot inspect class icons.');
    }
    foreach ($classes as $class) {
        $icon = trim((string) $class->properties->style->icon);
        if ($icon === '') {
            throw new RuntimeException("$module: missing class icon declaration for {$class['id']}");
        }
        if (!str_starts_with($icon, 'images/') || !is_file("$sDirectory/$icon")) {
            throw new RuntimeException("$module: missing class icon for {$class['id']}: $icon");
        }
        $svg = simplexml_load_file("$sDirectory/$icon", options: LIBXML_NONET);
        if ($svg === false || $svg->getName() !== 'svg' || (string) $svg['viewBox'] !== '0 0 48 48') {
            throw new RuntimeException("$module: invalid 48-unit SVG icon for {$class['id']}: $icon");
        }
    }
}
