<?php

/**
 * Install the persistent local preview with the iTop Provider and ITIL modules.
 *
 * @copyright   Copyright (C) 2026 Björn Rudner
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 */

declare(strict_types=1);

$root = '/var/www/html';
$config = $root.'/conf/production/config-itop.php';
$marker = $root.'/data/.initialize-incomplete';
if (getenv('ITOP_AUTOMATIC_INSTALL') !== '1' || getcwd() !== $root) {
    fwrite(STDERR, "Run .dev/preview/Start-CloudPreview.ps1 from the IONOS model checkout.\n");
    exit(1);
}
if (is_file($marker)) {
    fwrite(STDERR, "An earlier installation did not complete. Inspect .tmp/cloud-preview/initialize "
        ."and the existing database; no automatic cleanup or retry is performed.\n");
    exit(1);
}
if (is_file($config)) {
    fwrite(STDOUT, "Existing iTop configuration preserved; administrator credentials are unchanged.\n");
    exit(0);
}
foreach (['ITOP_DB_NAME', 'ITOP_DB_PASSWORD', 'ITOP_ADMIN_USER', 'ITOP_ADMIN_PASSWORD'] as $name) {
    if (trim((string) getenv($name)) === '') {
        fwrite(STDERR, "Set $name in .env before running automatic installation.\n");
        exit(1);
    }
}
if (getenv('ITOP_DB_NAME') !== 'itop_cloud_preview') {
    fwrite(STDERR, "Expected the itop_cloud_preview database.\n");
    exit(1);
}

$parameterFile = null;
if (!is_dir('/initialize-artifacts') || !is_writable('/initialize-artifacts')) {
    fwrite(STDERR, "The .tmp/cloud-preview/initialize artifact directory must be writable by the container user.\n");
    exit(1);
}
$lock = fopen('/initialize-artifacts/install.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Cannot lock installation artifacts; another installation may be running.\n");
    exit(1);
}
$logFile = tempnam('/initialize-artifacts', 'install-log-');
if ($logFile === false || !chmod($logFile, 0600)) {
    fwrite(STDERR, "Cannot create the private installation log.\n");
    exit(1);
}
$exitCode = 1;
try {
    // Never let the upstream installer operate on an existing schema.
    $connection = new mysqli('db', 'itop', (string) getenv('ITOP_DB_PASSWORD'), (string) getenv('ITOP_DB_NAME'));
    $tables = $connection->query('SHOW TABLES');
    if (!$tables instanceof mysqli_result || $tables->num_rows !== 0) {
        throw new RuntimeException('Database is not empty. Refusing automatic installation.');
    }
    $connection->close();

    $parameters = simplexml_load_file($root.'/setup/unattended-install/xml_setup/fresh-install.xml');
    if ($parameters === false) {
        throw new RuntimeException('Missing upstream fresh installation template.');
    }
    $parameters->mode = 'install';
    $parameters->target_env = 'production';
    $parameters->source_dir = 'datamodels/2.x/';
    $parameters->previous_configuration_file = '';
    $parameters->database->server = 'db';
    $parameters->database->name = (string) getenv('ITOP_DB_NAME');
    $parameters->database->user = 'itop';
    $parameters->database->pwd = (string) getenv('ITOP_DB_PASSWORD');
    $parameters->database->prefix = '';
    $parameters->database->db_tls_enabled = '0';
    $parameters->database->db_tls_ca = '';
    $parameters->url = 'http://localhost:8081/';
    $parameters->graphviz_path = '/usr/bin/dot';
    $parameters->mysql_bindir = '/usr/bin';
    $parameters->language = 'EN US';
    $parameters->admin_account->user = (string) getenv('ITOP_ADMIN_USER');
    $parameters->admin_account->pwd = (string) getenv('ITOP_ADMIN_PASSWORD');
    $parameters->admin_account->language = 'EN US';
    $parameters->sample_data = '1';
    unset($parameters->selected_extensions);
    $selected = $parameters->addChild('selected_extensions');
    $selected->addAttribute('type', 'array');
    $profileJson = file_get_contents('/opt/installation-profile.json');
    if ($profileJson === false) {
        throw new RuntimeException('Cannot read the preview installation profile.');
    }
    $profile = json_decode($profileJson, true, 512, JSON_THROW_ON_ERROR);
    foreach ($profile['choices'] as $choice) {
        $selected->addChild('extension', $choice);
    }
    $parameterFile = tempnam('/initialize-artifacts', 'install-params-');
    if ($parameterFile === false || !chmod($parameterFile, 0600) || !$parameters->asXML($parameterFile)) {
        throw new RuntimeException('Cannot write private installation parameters.');
    }
    // Preserve evidence of a partial installation even if the child exits early.
    if (file_put_contents($marker, "Automatic installation in progress.\n") === false) {
        throw new RuntimeException('Cannot create installation marker.');
    }
    $process = proc_open([
        PHP_BINARY,
        $root.'/setup/unattended-install/unattended-install.php',
        '--param-file='.$parameterFile,
        '--installation_xml='.$root.'/datamodels/2.x/installation.xml',
    ], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']], $pipes, $root);
    if (
        !is_resource($process) || proc_close($process) !== 0 || !is_file($config)
        || !is_dir($root.'/env-production')
    ) {
        throw new RuntimeException('The upstream installer did not complete successfully.');
    }
    if (!chmod($config, 0440) || !unlink($marker)) {
        throw new RuntimeException('Cannot protect configuration or finish installation.');
    }
    fwrite(STDOUT, "iTop installed with the Provider/ITIL profile, English language, "
        ."sample data, and administrator credentials from .env.\n");
    $exitCode = 0;
} catch (Throwable $error) {
    file_put_contents($logFile, PHP_EOL.$error->getMessage().PHP_EOL, FILE_APPEND);
    fwrite(STDERR, 'Automatic installation stopped. Inspect .tmp/cloud-preview/initialize/'.basename($logFile)
        ." locally; logs may contain credentials. Existing data was not deleted.\n");
} finally {
    if (is_string($parameterFile) && is_file($parameterFile)) {
        unlink($parameterFile);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}
exit($exitCode);
