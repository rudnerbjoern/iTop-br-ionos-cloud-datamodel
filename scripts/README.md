# Release preparation

Work on `release/X.Y.Z` in this repository. [Set up the local schemas](../.dev/tests/README.md#extension-checks) first. Replace the version and date with the intended values.

```bash
php scripts/prepare-release.php X.Y.Z YYYY-MM-DD
php scripts/release-version.php release/X.Y.Z
node --test .dev/ci/release.test.mjs
```

Preparation updates the descriptor and the IONOS module registration, then runs the native and unit suites. Review the date and release version. Confirm that the dependency on `br-cloud-datamodel` is unchanged. Record the results of local technical and functional acceptance in the release PR.

Run `composer sbom` to inspect the committed release inputs. Use `composer test:sbom` to verify the inventory and the validator failure cases. The release workflow generates the separate CycloneDX JSON from the checksummed release ZIP. Verify the commit, ZIP hash and external Cloud dependency before distribution.

**Merging an authorized release PR into protected `main` triggers automatic publication.** See [release verification and recovery](../.dev/tests/README.md#release-verification) for the required checks and retry procedure.
