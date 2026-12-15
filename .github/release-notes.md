# Install the IONOS Cloud data model

Install the provider-neutral [Cloud data model](https://github.com/rudnerbjoern/iTop-br-cloud-datamodel#installation) version 0.4.0 or later on iTop 3.3 first.

## Verify the download

Download the ZIP and its matching `.zip.sha256` file to the same directory. Replace `X.Y.Z` with the release version. Stop if verification fails.

### Linux

```bash
sha256sum -c br-ionos-cloud-datamodel-X.Y.Z.zip.sha256
```

### Windows PowerShell

```powershell
$zip = 'br-ionos-cloud-datamodel-X.Y.Z.zip'
$expected = (Get-Content -LiteralPath "$zip.sha256" -Raw).Split(' ')[0]
if ((Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash -ne $expected) {
    throw 'SHA-256 mismatch'
}
```

## Installation

1. Extract the verified ZIP into the iTop `extensions/` directory. Keep the single `br-ionos-cloud-datamodel/` folder containing `extension.xml`, the module directories, `README.md` and `LICENSE`.
2. Run iTop Setup, select **IONOS Cloud data model** and complete the installation. On a fresh installation, optional sample data creates the IONOS provider and its Compute locations.
