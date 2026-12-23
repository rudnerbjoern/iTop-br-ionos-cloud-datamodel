# IONOS Cloud in iTop

Your CMDB says “MariaDB.” Before a maintenance window, you also want to know **which version runs there and how many instances the cluster contains**. This extension puts those IONOS details on the managed service in iTop, alongside its LAN, endpoint and database server. It does the same for the provider details that matter on datacenters, VMs and VPN gateways.

![Example IONOS service in Frankfurt. The orders database runs MariaDB 11.4 across three instances.](docs/images/ionos-service.svg)

[See what the extension adds](#what-ionos-adds-to-your-inventory) · [Install for iTop 3.3](#installation) · [Download the extension](https://github.com/rudnerbjoern/iTop-br-ionos-cloud-datamodel/releases)

## What IONOS adds to your inventory

**One cluster, one service record.** The example above appears as a single **Cloud database service** with a database version and an instance count that includes the primary. Open its **Software** tab to reach the logical **DB Server** and its documented schemas. The people preparing a database upgrade and the people tracing a network dependency can start from the same record.

Three other places are worth exploring under **Configuration Management → Cloud infrastructure**:

- On a **Cloud**, **Additional access protection** tells you whether IONOS requires additional authentication for the virtual datacenter. An **Unknown** value makes a gap in the inventory visible.
- On a **Virtual Machine**, **IONOS server type** sits alongside its provider resource ID and hostname. Follow the hosting Cloud to identify its datacenter.
- On an **IPsec** or **WireGuard gateway**, **IONOS tier** shows the service level, including high availability where reported. From there you can inspect the endpoint and the gateway's tunnels or peers.

## Installation

1. Install the provider-neutral [Cloud data model](https://github.com/rudnerbjoern/iTop-br-cloud-datamodel#installation) version 0.4.0 or later on iTop 3.3. It supplies the dashboard, classes and relationships used by this extension.
2. Download the [IONOS release ZIP](https://github.com/rudnerbjoern/iTop-br-ionos-cloud-datamodel/releases). Verify the ZIP against its SHA-256 checksum. The separate CycloneDX 1.7 inventory identifies the release commit and the ZIP hash. Copy its outer `br-ionos-cloud-datamodel/` directory, including `extension.xml`, into `<itop>/extensions/`. Run iTop Setup and select **IONOS Cloud data model**.
3. On a fresh installation, optional sample data creates the **IONOS** provider organization and its Compute locations. In an existing CMDB, reuse your provider and locations. For imports, name each provider location with its exact API code, such as `de/fra`.

You can maintain the fields manually as soon as Setup finishes. To have your account populate them, use version 0.4.0 or later of both model extensions and connect the collector. [Set up the IONOS collector](https://github.com/rudnerbjoern/iTop-br-ionos-cloud-collector#configuration)

## Contributing

To check a local installation or propose a change, see the [requirements](https://github.com/rudnerbjoern/iTop-br-ionos-cloud-datamodel/blob/main/.dev/requirements/README.md) and [verification guide](https://github.com/rudnerbjoern/iTop-br-ionos-cloud-datamodel/blob/main/.dev/tests/README.md).

### Development and troubleshooting

The extension adds five fields to existing classes. It needs no API credentials or network connection to IONOS. If a field is missing, check both installed module versions and the iTop Setup log. For a missing value, compare the record with the provider inventory and check the collector mapping. Remove credentials and customer data from diagnostic examples.

Use PHP 8.3, install the locked dependencies with `composer install` and `npm ci` and prepare the local schemas as described in the verification guide. Run `composer test` for offline checks. The [release guide](https://github.com/rudnerbjoern/iTop-br-ionos-cloud-datamodel/blob/main/scripts/README.md) covers versioning and package verification.

The project is distributed under the [GNU General Public License, version 3](LICENSE).

## Local software bill of materials

Run `composer sbom` from the checkout to generate `.tmp/sbom/<extension-id>-<version>.cdx.json`.
The command scans the unpacked ZIP built from `HEAD` with the local Git export rules.
It leaves the installable ZIP unchanged. External iTop requirements are listed separately from shipped modules.
Minimum versions describe compatibility. The installed versions of external modules remain unknown.

Use PHP 8.3, Composer, Bash (Git Bash on Windows), Git, curl, sha256sum, tar and unzip on x86-64 Windows or Linux.
The first run downloads pinned Syft and CycloneDX CLI releases from GitHub to `.tmp/sbom-tools/`.
Subsequent runs verify the cached files and can work offline. Run `composer test:sbom` for the local regression checks.
