# Extension checks

Use PHP 8.3 with DOM and SimpleXML, Composer 2.11.4, Git Bash or Bash, Node 26, npm 12.2.3 and xmllint with strict namespace support. Install Gitleaks 8.30.1 on the Git executable path. Check `git config --get core.hooksPath` before setting `git config --local core.hooksPath .githooks`. Preserve any existing hooks by integrating the staged scan instead of replacing their directory.

For native checks, set `ITOP_SCHEMA_DIR` to a local checkout of [iTop schemas](https://github.com/rudnerbjoern/iTop-schema/tree/4647cf294e76dc7302a7f80754b3d70c6306c29e) at that revision. The default is `.tmp/schemas`. Both `extension.xsd` and `3.3/itop_design.xsd` are required. The tests read their local copies offline.

## Local verification

In Bash at the repository root, install the locked dependencies and run the same checks as CI.

```bash
composer install --no-interaction --prefer-dist --no-progress
npm ci --include=dev --ignore-scripts --no-audit --no-fund
composer lint
composer lint:json
composer cs:check
composer analyse
for file in br-*/dictionaries/en.dict.*.php; do
    composer check:dictionaries -- "$file" "${file/en.dict./de.dict.}"
done
composer test
node --test .dev/ci/release.test.mjs
npm run lint:md
npm run lint:spelling
npm run format:json:check
for kind in js css scss; do
    npm run "lint:$kind"
    npm run "format:$kind:check"
done
npm run format:xml:check
npm run lint:xml -- extension.xml br-*/datamodel.*.xml br-*/data/*.xml
npm run validate:xml:xsd -- "$ITOP_SCHEMA_DIR/extension.xsd" --nonet extension.xml
npm run validate:xml:xsd -- "$ITOP_SCHEMA_DIR/3.3/itop_design.xsd" --nonet --path "$ITOP_SCHEMA_DIR/3.3" br-*/datamodel.*.xml
bash .dev/ci/verify.sh audit-composer
bash .dev/ci/verify.sh audit-npm
bash .dev/ci/verify.sh secrets
```

The history scan needs a full checkout. Review spelling findings before adding project terms. For deliberate edits use `composer cs:fix`, `npm run format:json` or the corresponding `format:js`, `format:css` and `format:scss` commands. Format XML with the locked Prettier XML plugin. Review the diff before staging.

## Request labels

The [PR labeler](../../.github/workflows/pr-labeler.yml) reads branch metadata for PRs targeting `main`. It never checks out PR code. It requires an Actions policy permitting `pull_request_target` with `pull-requests: write`. Preserve existing labels and skip missing labels or unmatched prefixes.

| Source branch | Existing label | Generated release section |
| --- | --- | --- |
| `feat/*` | `enhancement` | New features |
| `fix/*` | `bug` | Bug fixes |
| `doc/*` | `documentation` | Documentation |

[GitHub release categories](../../.github/release.yml) group remaining changes under maintenance. Labels have no effect on release eligibility.

## Release verification

**Merging an authorized same-repository `release/X.Y.Z` PR into protected `main` triggers automatic publication.** Complete local integration and functional acceptance before authorizing the merge. The [CI workflow](../../.github/workflows/ci.yml) runs static checks, dependency audits, Gitleaks, native tests and offline release tests. Installed-model tests run separately in the isolated local environment.

Require `PR checks` on `main`. Permit tag creation by the publishing job and prevent changes or deletion of release tags. Enable immutable releases.

The [release workflow](../../.github/workflows/release.yml) verifies the merged PR, successful `CI / PR checks`, release branch and bundle version. It reruns CI on the exact merge commit. Only the publishing job receives write access. It creates the annotated `vX.Y.Z` tag locally and verifies `br-ionos-cloud-datamodel-X.Y.Z.zip` and its SHA-256 checksum before pushing the tag. GitHub combines the installation instructions with the generated notes.

Retry an interrupted run or dispatch the workflow from `main` with the merged PR number (`request`) and full merge SHA (`commit`). A retry preserves matching uploads and replaces only incomplete uploads in a draft. Conflicting assets or tags stop publication.

To verify an existing annotated tag locally on Linux, run `bash .dev/ci/package-release.sh vX.Y.Z "$(git rev-parse HEAD)" dist` in a clean checkout of that tag without an existing `dist` directory. Run `sha256sum -c br-ionos-cloud-datamodel-X.Y.Z.zip.sha256` inside `dist`. The package includes the IONOS module, descriptor, licence, README and its illustration, and any root changelog.

## Provider regression tests

`composer test` runs `ProjectNative`, `ProjectUnit` and `HandbookCodingStandards`. The checks under `native/` cover registration, dictionaries, model fields, provider locations, XML validation and release preparation. The sample XML is data and has no model schema. Use the [release guide](../../scripts/README.md) for the branch and package checks.

## Installed model

Use the collector's existing PowerShell runner with the three sibling projects, a prepared iTop test environment and a local Collector Base checkout.

```powershell
..\iTop-br-ionos-cloud-collector\.dev\tests\Invoke-VdcSyncIntegration.ps1 -BasePath $base -Variant Both
```

Set `$base` to the Collector Base directory. The runner installs both models and exercises one import per profile, first without TeemIP and then with it. Run the combined acceptance only in the disposable `itop33-tests` environment.

The installed checks under `integration/` exercise the VPN forms, VM reservation defaults and storage of Cloud access protection. Reloading the sample must preserve IDs and locally maintained data, including matching location codes owned by another organization. The standalone `composer test:integration` command requires an isolated, installed test runtime. The database guard rejects other environments.
