# IONOS Cloud data model for iTop

This extension adds IONOS-specific inventory to the provider-neutral Cloud data
model for iTop 3.3. The IONOS collector uses both modules to import virtual
datacenters, virtual machines, LANs, NAT and VPN gateways, and network load balancers.

See the [shared cloud inventory architecture](https://github.com/rudnerbjoern/iTop-br-cloud-datamodel/blob/main/docs/architecture/README.md) for the boundaries between the base model, this extension and the collector.

## Installation

1. Install the Cloud data model from the separate `iTop-br-cloud-datamodel`
   project. The required runtime module is `br-cloud-datamodel` version
   `0.3.0` or later. That project also provides the optional TeemIP bridge.
2. Extract the IONOS release ZIP and copy its outer `br-ionos-cloud-datamodel/`
   directory, containing `extension.xml`, into `<itop>/extensions/`.
3. Run iTop Setup and select the IONOS extension.

## IONOS datacenter attributes

`Cloud.ionos_sec_auth_protection` records whether the IONOS VDC requires
additional authentication. It defaults to **Unknown**.

## IONOS virtual machines

The neutral `VirtualMachine.provider_resource_id` holds the IONOS server UUID.
The IONOS section of the VM shows its server type. The linked Cloud holds the
virtual datacenter UUID in its own `provider_resource_id`. Native CPU and RAM
fields show the reported core count and memory in MB. A manual reservation can
leave the provider ID and server type empty. iTop tracks the import on its replica.

## Managed database services

Open a MariaDB or PostgreSQL service to see its reported **Database version** and
**Instance count** alongside the engine. The count includes the primary and
all secondary instances. A three-instance cluster has one managed service
and one logical iTop database server. An unreported value stays blank.
The service's **Network** section shows its Cloud LAN, host address and DNS name.

In the database server's **DB schemas** tab, PostgreSQL shows the database
name returned with the regional cluster's provisioning credentials. Additional
databases can be documented manually on the same server.

## NAT gateways and network load balancers

NAT gateways, their LAN attachments, network load balancers and their address
assignments use the neutral Cloud classes and the optional TeemIP bridge.
iTop tracks each imported record through its synchronization replica.

## VPN gateways

The collector synchronizes the IONOS service tier of VPN gateways.
Open the gateway's Cloud to view its native iTop location.
The Cloud and IONOS gateway ID identify the gateway across both classes.
`CloudIpsecGateway` records the IKE version. `CloudWireGuardGateway` records
the listen port and links its interface addresses.
iTop tracks the gateway, LAN attachments, LAN addresses and interface
addresses through the replicas of their respective synchronization sources.

## Optional provider and location samples

When installing a fresh iTop instance with the IONOS module, enable sample data to create the provider
organization `IONOS` (code `IONOS`) and its 11 public Compute API locations.
Each location uses its exact API identifier as its name, including `de/fra`,
`de/fra/1` and `de/fra/2`. City and country describe the location. Multiple
identifiers can refer to the same city. The snapshot was checked on
2026-11-26 against the [IONOS Cloud API location catalog](https://docs.ionos.com/cloud/api-reference/cloud-api-v6/locations/get-locations).

The XML uses local source identifiers. iTop assigns the database keys and
resolves each location's organization reference during setup. Existing CMDBs
with provider records should keep sample loading disabled and use their own
records. iTop's initial sample import can create duplicates if matching records
already exist. Ordinary upgrades do not refresh this snapshot.

## Development

See [local checks](.dev/tests/README.md) and [release preparation](scripts/README.md).
Run the Markdown and spelling checks from the repository root:

```sh
npm ci --cache .tmp/npm-cache
npm run lint:md
npm run lint:spelling
```
