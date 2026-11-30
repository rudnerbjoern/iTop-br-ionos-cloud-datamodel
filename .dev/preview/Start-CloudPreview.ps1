<# Start the persistent iTop acceptance instance with both local Cloud models and TeemIP. #>
#Requires -Version 7.4
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$ionos = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$root = (Resolve-Path (Join-Path $ionos '../itop-development-3-3')).Path
$preview = Join-Path $ionos '.tmp/cloud-preview'
$envFile = Join-Path $preview '.env'
$project = 'itop33-cloud-preview'
$lock = $null
$legacyLock = $null

function Invoke-PreviewDocker {
    & docker --context desktop-linux @args
    if ($LASTEXITCODE -ne 0) { throw "Docker failed during '$($args[0])' (exit $LASTEXITCODE)." }
}

function Invoke-PreviewCompose {
    Invoke-PreviewDocker compose -p $project --env-file $envFile --project-directory $root -f "$root/compose.yaml" -f "$PSScriptRoot/compose.cloud-preview.yaml" @args
}

function New-PreviewPassword {
    [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(24))
}

Push-Location $root
try {
    $null = New-Item -ItemType Directory -Force "$preview/initialize", "$preview/mounts"
    # Coordinate with the existing Symphony publisher if this host uses it.
    $legacy = Join-Path $root '.tmp/cloud-preview'
    if (Test-Path -LiteralPath "$legacy/symphony.lock") {
        $legacyLock = [IO.File]::Open("$legacy/symphony.lock", 'Open', 'Read', 'None')
    }
    $lock = [IO.File]::Open("$preview/preview.lock", 'OpenOrCreate', 'ReadWrite', 'None')
    foreach ($bundle in 'br-cloud-datamodel', 'br-ionos-cloud-datamodel') {
        $source = Join-Path (Split-Path $root -Parent) "iTop-$bundle"
        $descriptor = Join-Path $source 'extension.xml'
        $metadata = [xml](Get-Content -Raw -LiteralPath $descriptor)
        foreach ($module in $metadata.extension.modules.module.id) {
            if (!(Test-Path -LiteralPath "$source/$module/module.$module.php" -PathType Leaf)) {
                throw "Missing runtime module $source/$module."
            }
            $null = New-Item -ItemType Directory -Force "$preview/mounts/$bundle/$module"
        }
        Copy-Item -LiteralPath $descriptor -Destination "$preview/mounts/$bundle/extension.xml"
    }
    if (!(Test-Path 'extensions/teemip-core-ip-mgmt/extension.xml' -PathType Leaf)) {
        throw 'Prepare extensions/teemip-core-ip-mgmt as described in docs/initial-installation.md.'
    }
    $null = New-Item -ItemType Directory -Force "$preview/mounts/teemip-core-ip-mgmt"
    if (!(Test-Path -LiteralPath $envFile) -and (Test-Path -LiteralPath "$legacy/.env" -PathType Leaf)) {
        [IO.File]::Copy("$legacy/.env", $envFile, $false)
    }
    if (!(Test-Path -LiteralPath "$root/itop/web/index.php" -PathType Leaf)) {
        throw 'Prepare the iTop distribution under itop-development-3-3/itop/web first.'
    }
    $volumes = @(Invoke-PreviewDocker volume ls --format '{{.Name}}')
    if (!(Test-Path -LiteralPath $envFile)) {
        if ($volumes -contains "${project}_database" -or $volumes -contains "${project}_application") {
            throw "Restore the original $envFile for the existing preview volumes."
        }
        @('ITOP_DB_NAME=itop_cloud_preview', 'ITOP_ADMIN_USER=admin',
            "ITOP_ADMIN_PASSWORD=$(New-PreviewPassword)", "ITOP_DB_PASSWORD=$(New-PreviewPassword)",
            "MARIADB_ROOT_PASSWORD=$(New-PreviewPassword)") | Set-Content -LiteralPath $envFile -Encoding utf8NoBOM
    }
    # Host environment variables take precedence over a Compose env-file.
    foreach ($key in 'ITOP_ADMIN_USER','ITOP_ADMIN_PASSWORD','ITOP_DB_NAME','ITOP_DB_PASSWORD','MARIADB_ROOT_PASSWORD') {
        if (Test-Path "Env:$key") { throw "Unset $key in this shell so Docker uses the preview .env." }
    }
    if (!(Select-String -LiteralPath $envFile -Pattern '^ITOP_DB_NAME=itop_cloud_preview$' -Quiet)) {
        throw 'The preview .env must select the itop_cloud_preview database.'
    }
    Invoke-PreviewCompose --profile tools config --quiet
    if (!(Invoke-PreviewDocker image ls --quiet itop33-dev-web)) { Invoke-PreviewCompose build web }
    $state = Invoke-PreviewCompose run --rm --no-deps --user 33:33 --entrypoint sh initialize -c (
        'if test -f /target/index.php; then echo populated; elif test -z "$(ls -A /target)"; then echo empty; else echo incomplete; fi')
    switch ($state) {
        empty {
            if (!(Test-Path 'itop/web/index.php') -or (Test-Path 'itop/web/conf/production/config-itop.php')) {
                throw 'An unpacked, unconfigured iTop 3.3 distribution is required under itop/web.'
            }
            Invoke-PreviewCompose run --rm --no-deps initialize
        }
        populated { Write-Host 'Using the existing preview application volume.' }
        default { throw 'The preview application volume is incomplete. Inspect it before retrying.' }
    }
    Invoke-PreviewCompose up -d --wait db
    Invoke-PreviewCompose run --rm --no-deps install
    Invoke-PreviewCompose run --rm --no-deps --entrypoint php install /opt/cloud-preview/refresh.php
    Invoke-PreviewCompose run --rm --no-deps --entrypoint php install /opt/cloud-preview/examples.php
    Invoke-PreviewCompose up -d --no-build --wait web
    Invoke-PreviewCompose exec -T web apache2ctl graceful
    $page = Invoke-WebRequest 'http://localhost:8081/pages/UI.php' -MaximumRetryCount 4 -RetryIntervalSec 2
    if ($page.Content -notmatch 'id="login_form"') { throw 'The iTop sign-in form is unavailable on port 8081.' }
    Write-Host "Cloud preview ready at http://localhost:8081/ (administrator credentials in $envFile)."
}
finally {
    if ($lock) { $lock.Dispose() }
    if ($legacyLock) { $legacyLock.Dispose() }
    Pop-Location
}
