<?php

declare(strict_types=1);

$aScripts = [
    'ProjectNative' => 'native/module-registration.php',
    'ProjectUnit' => 'native/model-contracts.php',
    'HandbookCodingStandards' => 'handbook/phpcs-rules.php',
    'ProjectIntegration' => 'integration/installed-extension.php',
];
$aAliases = [
    'Native' => 'ProjectNative',
    'Unit' => 'ProjectUnit',
    'Integration' => 'ProjectIntegration',
    'CodingStandards' => 'HandbookCodingStandards',
];
$aSuites = array_slice($argv, 1);
$sUsage = 'Usage: php .dev/tests/run.php ['.implode('|', array_keys($aScripts)).' ...]'.PHP_EOL
    .'Default: ProjectNative, ProjectUnit and HandbookCodingStandards (requires Composer dev dependencies).'.PHP_EOL
    .'ProjectIntegration requires the isolated iTop environment.'.PHP_EOL
    .'Previous names: '.implode(', ', array_keys($aAliases)).'.'.PHP_EOL;
if ($aSuites === ['--help']) {
    echo $sUsage;
    exit(0);
}
if ($aSuites === []) {
    $aSuites = ['ProjectNative', 'ProjectUnit', 'HandbookCodingStandards'];
}
foreach ($aSuites as $iIndex => $sSuite) {
    $sSuite = $aAliases[$sSuite] ?? $sSuite;
    if (!isset($aScripts[$sSuite])) {
        fwrite(STDERR, "Unknown suite: {$sSuite}".PHP_EOL.$sUsage);
        exit(2);
    }
    $aSuites[$iIndex] = $sSuite;
}

foreach (array_unique($aSuites) as $sSuite) {
    echo "[{$sSuite}]".PHP_EOL;
    $rProcess = proc_open([PHP_BINARY, __DIR__.'/'.$aScripts[$sSuite]], [STDIN, STDOUT, STDERR], $aPipes);
    $iStatus = is_resource($rProcess) ? proc_close($rProcess) : 1;
    if ($iStatus !== 0) {
        fwrite(STDERR, "{$sSuite} failed (exit {$iStatus}).".PHP_EOL);
        exit($iStatus > 0 ? $iStatus : 1);
    }
}
