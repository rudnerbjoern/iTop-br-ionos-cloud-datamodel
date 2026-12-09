# Extension checks

Run `php .dev/tests/run.php` with PHP 8.3, DOM and SimpleXML. Set `ITOP_SCHEMA_DIR` to a directory containing `extension.xsd` and the standalone `3.3/itop_design.xsd` from the [iTop schemas](https://rudnerbjoern.github.io/iTop-schema/). CI downloads these into `.tmp/schemas/`. The default run checks module registration and the XML schemas in `native.php`, then exercises release preparation in memory in `unit.php`.
The domain checks in `Native/` validate provider field declarations and the public location sample.

## Compiled model integration test

From the sibling iTop development environment, run the isolated test with the Cloud base repository as a dependency:

```powershell
.\scripts\tests\Invoke-Tests.ps1 -Suite Extensions `
    -ExtensionPath ../iTop-br-ionos-cloud-datamodel -ExtensionSuite Integration `
    -Profile Vanilla -DependencyPath ../iTop-br-cloud-datamodel
```

The `integration.php` entry point checks the disposable database before loading the scenarios in `Integration/`.
The provider field scenario exercises the compiled VPN forms, VM reservation defaults and storage of Cloud access protection.
The location scenario reloads the setup sample and verifies that IDs and locally maintained data survive, including a matching location code owned by a different organization.
