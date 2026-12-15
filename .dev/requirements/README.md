# Requirements

Install iTop 3.3 and the provider-neutral `br-cloud-datamodel` module, version `0.4.0` or later. The IONOS fields require a base model that includes `CloudDatabaseService`. See the [installation instructions](../../README.md#installation).

The IONOS module supplies VDC access protection, VM server type, VPN tier, database version and instance count. The optional setup sample supplies the provider organization and locations. Use native iTop synchronization replicas for imported records.

The [verification guide](../tests/README.md) lists development tools and the additional dependencies for installed tests.
