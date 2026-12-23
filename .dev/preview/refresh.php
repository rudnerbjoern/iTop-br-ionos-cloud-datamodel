<?php

/**
 * Recompile or upgrade the installed cloud data model in the local iTop preview.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

$root = realpath('/var/www/html');
if ($root === false) {
    throw new RuntimeException('The local iTop preview is unavailable.');
}
require $root.'/approot.inc.php';
require_once $root.'/application/utils.inc.php';
require_once $root.'/setup/runtimeenv.class.inc.php';

$configFile = utils::GetConfigFilePath('production');
$config = new Config($configFile);
if ($config->Get('db_name') !== 'itop_cloud_preview' || $config->Get('app_root_url') !== 'http://localhost:8081/') {
    throw new RuntimeException('Unexpected preview installation.');
}
$map = iTopExtensionsMap::GetExtensionsMap('production');
$installed = ModuleInstallationRepository::GetInstance()->ReadComputeInstalledModules($config);
unset($installed[ROOT_MODULE], $installed[DATAMODEL_MODULE]);
$required = ['br-cloud-datamodel', 'br-cloud-datamodel-bridge-for-teemip', 'br-ionos-cloud-datamodel',
    'teemip-ip-mgmt', 'teemip-ipv6-mgmt'];
if ($missing = array_diff($required, array_keys($installed))) {
    throw new RuntimeException('Missing preview modules: '.implode(', ', $missing));
}
$versions = [];
$selectedModules = $installed;
SetupInfo::SetSelectedModules($installed);
foreach ((new ModelFactory($map->GetScannedModulesRootDirs()))->FindModules() as $module) {
    $name = $module->GetName();
    $versions[$name] = $module->GetVersion();
    if (
        in_array($name, ['br-cloud-datamodel-storage', 'br-cloud-datamodel-storage-bridge-for-teemip'], true)
        && \Combodo\iTop\Setup\ModuleDependency\DependencyExpression::GetPhpExpressionEvaluator()
            ->ParseAndEvaluateBooleanExpression($module->GetAutoSelect())
    ) {
        $selectedModules[$name] = true;
    }
}
$upgrade = count($selectedModules) !== count($installed);
foreach ($installed as $name => $info) {
    if (!isset($versions[$name]) || version_compare($versions[$name], $info['version'], '<')) {
        throw new RuntimeException("Missing source or downgrade for $name.");
    }
    $upgrade = $upgrade || $versions[$name] !== $info['version'];
}
$choices = $map->GetChoicesFromDatabase($config) ?: [];
foreach ($map->GetAllExtensions() as $extension) {
    if (
        str_starts_with($extension->sSourceDir, APPROOT.'extensions/')
        && array_intersect_key($extension->aModuleVersion, $installed)
    ) {
        $choices[] = $extension->sCode;
    }
}
$choices = array_unique($choices);
if (!$upgrade) {
    // A checkout can change the XML while retaining the installed module version.
    $runtime = new RunTimeEnvironment('production');
    $runtime->DoCompile($choices, [], array_keys($installed), false);
    $runtime->InitDataModel($config);
    MetaModel::DBCreate();
    echo "Preview model compiled.\n";
    exit(0);
}

$setup = APPROOT.'setup/unattended-install/';
$params = simplexml_load_file($setup.'xml_setup/upgrade.xml');
if ($params === false) {
    throw new RuntimeException('Missing upstream upgrade template.');
}
unset($params->selected_modules, $params->selected_extensions);
foreach (['selected_modules' => array_keys($selectedModules), 'selected_extensions' => $choices] as $key => $items) {
    $list = $params->addChild($key);
    $list->addAttribute('type', 'array');
    foreach ($items as $item) {
        $list->addChild('item', $item);
    }
}
$params->optional_steps->{'log-parameters'} = '0';
$params->sample_data = '0';
$params->previous_configuration_file = $configFile;
$file = tempnam('/initialize-artifacts', 'upgrade-params-');
$log = tempnam('/initialize-artifacts', 'upgrade-log-');
if ($file === false || $log === false) {
    throw new RuntimeException('Cannot create preview upgrade artifacts.');
}
$mode = fileperms($configFile) & 0777;
try {
    if (!$params->asXML($file) || !chmod($configFile, $mode | 0200)) {
        throw new RuntimeException('Cannot prepare unattended preview upgrade.');
    }
    $output = fopen($log, 'w');
    if ($output === false) {
        throw new RuntimeException('Cannot open the preview upgrade log.');
    }
    try {
        $child = proc_open(
            [PHP_BINARY, $setup.'unattended-install.php', '--param-file='.$file, '--use_itop_config'],
            [0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => $output],
            $pipes,
            APPROOT
        );
    } finally {
        fclose($output);
    }
    if (!is_resource($child) || proc_close($child) !== 0) {
        throw new RuntimeException('Upgrade failed. Inspect .tmp/cloud-preview/initialize/'.basename($log));
    }
} finally {
    chmod($configFile, $mode);
    if (is_file($configFile.'.backup')) {
        chmod($configFile.'.backup', $mode);
    }
    unlink($file);
}
