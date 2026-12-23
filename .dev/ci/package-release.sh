#!/usr/bin/env bash
# Run in an extension checkout. All package inputs are regular blobs in the tagged tree.
set -euo pipefail
export LC_ALL=C TZ=UTC
fail() { echo "$1" >&2; exit 1; }
tag=${1:?expected annotated release tag}
revision=${2:?expected pipeline revision}
output=${3:-dist}
number='(0|[1-9][0-9]*)'
[[ $tag =~ ^v$number\.$number\.$number$ ]] || fail 'Expected vMAJOR.MINOR.PATCH.'
ref="refs/tags/$tag"
[[ $(git cat-file -t "$ref") == tag ]] || fail 'An annotated tag is required.'
commit=$(git rev-parse --verify "$ref^{commit}")
[[ $commit == "$(git rev-parse --verify "$revision^{commit}")" && $commit == "$(git rev-parse HEAD)" ]] || fail 'Wrong release revision.'
[[ $(git for-each-ref --format='%(tag) %(*objecttype)' "$ref") == "$tag commit" ]] || fail 'Tag name or target type mismatch.'
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
git show "$commit:extension.xml" | php -r '
    $xml = simplexml_load_file("php://stdin");
    if (!$xml || (string) $xml->version !== $argv[1]) {
        throw new RuntimeException("Extension descriptor version differs from release tag or XML is invalid.");
    }
    foreach ([$xml->extension_code, ...$xml->xpath("/extension/modules/module/id")] as $id) {
        if (!preg_match("/^[a-z0-9]+(?:-[a-z0-9]+)*$/D", (string) $id)) {
            throw new RuntimeException("Invalid extension or module ID.");
        }
        echo $id, PHP_EOL;
    }
' "${tag#v}" > "$work/ids"
mapfile -t ids < "$work/ids"
id=${ids[0]}
modules=("${ids[@]:1}")
name="$id-${tag#v}.zip"
paths=(extension.xml LICENSE README.md docs/images/ionos-service.svg "${modules[@]}")
changelog=$(git ls-tree "$commit" -- CHANGELOG.md)
if [[ -n $changelog ]]; then
    [[ $changelog == 100* ]] || fail 'Expected a regular CHANGELOG.md file.'
    paths+=(CHANGELOG.md)
fi
git ls-tree -r "$commit" -- "${paths[@]}" > "$work/tree"
if grep -Eq '^(120000|160000) ' "$work/tree"; then fail 'Release paths contain a symbolic link or submodule.'; fi
git archive --format=zip -0 --prefix="$id/" -o "$work/$name" "$commit" -- "${paths[@]}"
unzip -tq "$work/$name"
unzip -qq "$work/$name" -d "$work/package"
root="$work/package/$id"
bash .dev/ci/check-package-paths.sh "$root"
for doc in extension.xml LICENSE README.md docs/images/ionos-service.svg; do [[ -s "$root/$doc" ]] || fail "Missing or empty $doc"; done
if grep -RIlE 'architecture-handbook' "$root" | grep .; then
  fail 'Remove internal handbook references from release content.'
fi
# Read the actual packaged registrations with the same native registration capture as the project tests.
php /dev/stdin "$root" <<'PHP'
<?php
require '.dev/tests/support/module-capture.php';
$root = $argv[1];
$xml = simplexml_load_file("$root/extension.xml");
$primary = (string) $xml->extension_code;
$seen = [];
foreach ($xml->modules->module as $module) {
    $id = (string) $module->id;
    $version = (string) $module->version;
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) || isset($seen[$id]) || $version === '') {
        throw new RuntimeException('Invalid module declaration.');
    }
    $seen[$id] = $version;
    SetupWebPage::$aModules = [];
    require "$root/$id/module.$id.php";
    if (array_keys(SetupWebPage::$aModules) !== ["$id/$version"]) {
        throw new RuntimeException("Module registration differs from descriptor: $id");
    }
    foreach (['datamodel', 'webservice', 'data.struct', 'data.sample'] as $key) {
        if (!is_array(SetupWebPage::$aModules["$id/$version"][$key] ?? null)) {
            throw new RuntimeException("Invalid registration metadata: $id/$key");
        }
        foreach (SetupWebPage::$aModules["$id/$version"][$key] as $path) {
            $resolved = realpath("$root/$id/$path");
            if ($resolved === false || !str_starts_with($resolved, $root.'/') || !is_file($resolved)) {
                throw new RuntimeException("Missing registered runtime file: $id/$path");
            }
        }
    }
}
if (($seen[$primary] ?? null) !== (string) $xml->version) {
    throw new RuntimeException('Primary module version differs from extension version.');
}
foreach (glob("$root/*/module.*.php") as $registration) {
    $module = basename(dirname($registration));
    if (!isset($seen[$module]) || basename($registration) !== "module.$module.php") {
        throw new RuntimeException('Unexpected module registration in archive.');
    }
}
PHP
(cd "$work" && sha256sum "$name" > "$name.sha256" && sha256sum -c "$name.sha256")
sbom=${name%.zip}.cdx.json
bash scripts/sbom.sh --release "$work/$name" "$commit" "$work/$sbom"
git rev-parse "$ref" > "$work/tag-object"
[[ ! -e $output ]] || fail "Output already exists: $output"
mkdir -p "$output"
cp "$work/$name" "$work/$name.sha256" "$work/$sbom" "$work/tag-object" "$output/"
