#!/usr/bin/env bash
# Build the local SBOM from the committed release inputs. No tag or publication is needed.
set -euo pipefail
export LC_ALL=C TZ=UTC
fail() { echo "$1" >&2; exit 1; }
case ${1:-} in
  ''|--test) [[ $# -le 1 ]] || fail 'Unexpected arguments.' ;;
  --zip) [[ $# == 2 && $2 == *.zip ]] || fail 'Expected a verified release ZIP.' ;;
  --release)
    [[ $# == 4 && $2 == *.zip && $3 =~ ^[0-9a-f]{40}$ && $4 == *.cdx.json ]] || fail 'Expected ZIP, revision and SBOM destination.'
    ;;
  *) fail 'Usage: bash scripts/sbom.sh [--test | --zip ZIP | --release ZIP COMMIT DESTINATION]' ;;
esac
tools=.tmp/sbom-tools
mkdir -p "$tools"
work=$(mktemp -d .tmp/sbom.XXXXXXXX)
trap 'rm -rf -- "$work"' EXIT
export TMPDIR="$PWD/$work"
export DOTNET_CLI_HOME="$TMPDIR"
export DOTNET_CLI_TELEMETRY_OPTOUT=1
export DOTNET_BUNDLE_EXTRACT_BASE_DIR="$PWD/$work/dotnet"

# Recheck the cached distribution on every run, including offline runs.
fetch() {
  local url=$1 file=$tools/${1##*/} sha=$2
  [[ $sha =~ ^[0-9a-f]{64}$ && ! -L $file ]] || fail 'Invalid tool checksum or cache entry.'
  if [[ ! -f $file ]]; then
    curl -fsSL --retry 2 --proto '=https' "$url" -o "$work/download"
    echo "$sha  $work/download" | sha256sum -c -
    mv "$work/download" "$file"
  fi
  echo "$sha  $file" | sha256sum -c -
}

syft=1.57.2
cli=0.33.1
case $(uname -sm) in
  MINGW*' x86_64'|MSYS*' x86_64')
    archive=syft_${syft}_windows_amd64.zip
    syft_hash=0a10e03ffd124c304fd7e7491262dba2e5f68eb12378b106d7525146675b2e3a
    validator=cyclonedx-win-x64.exe
    cli_hash=9b360974c41a5d612eb026fb5e3bb1fa28e08865f7a4f915665b8bc94bd3bc31
    ;;
  'Linux x86_64')
    archive=syft_${syft}_linux_amd64.tar.gz
    syft_hash=ad92bd3ec1b94a3df01d4d0aec199afa9c42b72e86da436ff5f837914d32706b
    validator=cyclonedx-linux-x64
    cli_hash=bfc8b2538da86fe239bc53658bbb63c1c8c510a293c1e6891aa5bea5d3c58746
    ;;
  *) echo 'Expected x86-64 Linux or Git Bash on Windows.' >&2; exit 1 ;;
esac
fetch "https://github.com/anchore/syft/releases/download/v$syft/$archive" "$syft_hash"
fetch "https://github.com/CycloneDX/cyclonedx-cli/releases/download/v$cli/$validator" "$cli_hash"
if [[ $archive == *.zip ]]; then
  unzip -q "$tools/$archive" syft.exe -d "$work"
  scanner=$work/syft.exe
else
  tar -xzf "$tools/$archive" -C "$work" syft
  scanner=$work/syft
  # The self-contained .NET validator needs invariant mode on minimal images without ICU.
  export DOTNET_SYSTEM_GLOBALIZATION_INVARIANT=1
  chmod +x "$tools/$validator"
fi

commit=$(git rev-parse --verify "${3:-HEAD}^{commit}")
id=$(php -r 'require "scripts/release-version.php"; echo IONOS_MODULE;')
if [[ ${1:-} == --release || ${1:-} == --zip ]]; then
  name=$(basename -- "$2")
  [[ $name =~ ^${id}-[0-9]+\.[0-9]+\.[0-9]+\.zip$ ]] || fail 'Unexpected package name.'
  cp -- "$2" "$work/package.zip"
  digest=$(sha256sum "$work/package.zip")
  checksum=$(cat "$2.sha256")
  [[ $checksum == "${digest%% *}  $name" || $checksum == "${digest%% *} *$name" ]] || fail 'Package checksum mismatch.'
  [[ $(unzip -z "$work/package.zip" | tail -1) == "$commit" ]] || fail 'Unexpected ZIP revision.'
else
  # Mirror the git archive inputs in .dev/ci/package-release.sh without invoking the tag-only release job.
  paths=(extension.xml LICENSE README.md docs/images/ionos-service.svg "$id")
  if git cat-file -e "$commit:CHANGELOG.md" 2>/dev/null; then paths+=(CHANGELOG.md); fi
  git ls-tree -r "$commit" -- "${paths[@]}" > "$work/tree"
  if grep -Eq '^(120000|160000) ' "$work/tree"; then echo 'Linked package input.' >&2; exit 1; fi
  # Apply local export rules during qualification, including uncommitted .gitattributes changes.
  git archive --worktree-attributes --format=zip -0 --prefix="$id/" -o "$work/package.zip" "$commit" -- "${paths[@]}"
fi
unzip -tq "$work/package.zip"
unzip -qq "$work/package.zip" -d "$work/package"
bash .dev/ci/check-package-paths.sh "$work/package/$id"
if [[ ${1:-} == --release || ${1:-} == --zip ]]; then
  version=$(php -r '
      require "scripts/sbom.php";
      $xml = simplexml_load_file($argv[1], SimpleXMLElement::class, LIBXML_NONET);
      if (!$xml) {
          exit(1);
      }
      echo BR\IonosCloud\Datamodel\SbomVersion($xml);
  ' -- "$work/package/$id/extension.xml")
  [[ $name == "$id-$version.zip" ]] || fail 'Package filename does not match the descriptor.'
fi
if [[ ${1:-} == --test ]]; then
  export SBOM_WORK="$work" SBOM_COMMIT="$commit" SBOM_SCANNER="$scanner" SBOM_VALIDATOR="$tools/$validator"
  php vendor/bin/phpunit --testsuite SBOM
  if [[ ${PR_SBOM:-} == true ]]; then
    test -s "$work/result.json"
    mkdir -p build
    mv "$work/result.json" build/pr-sbom.cdx.json
  fi
else
  php scripts/sbom.php "$work" "$id" "$commit" "$scanner" "$tools/$validator" "${4:-}"
fi
