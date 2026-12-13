#!/usr/bin/env bash
#
# Builds the signed Android release: an AAB for Google Play and an APK for
# direct installs / testing.
#
#   cp env/production.example.json env/production.json   # set API_BASE_URL
#   tool/build_release.sh [--build-number N] [--skip-checks]
#
# Outputs (plus obfuscation symbols for de-obfuscating crash stacks):
#   build/app/outputs/bundle/release/app-release.aab
#   build/app/outputs/flutter-apk/app-release.apk
#   build/symbols/<version>/
#
set -euo pipefail

cd "$(dirname "$0")/.."

ENV_FILE="env/production.json"
BUILD_NUMBER=""
SKIP_CHECKS=0

while [[ $# -gt 0 ]]; do
    case "$1" in
        --build-number) BUILD_NUMBER="$2"; shift 2 ;;
        --env) ENV_FILE="$2"; shift 2 ;;
        --skip-checks) SKIP_CHECKS=1; shift ;;
        -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
        *) echo "Unknown option: $1" >&2; exit 2 ;;
    esac
done

die() { echo "ERROR: $*" >&2; exit 1; }

[[ -f "$ENV_FILE" ]] || die "$ENV_FILE missing. Copy env/production.example.json and set API_BASE_URL."
api_url="$(sed -n 's/.*"API_BASE_URL"[^"]*"\([^"]*\)".*/\1/p' "$ENV_FILE")"
[[ "$api_url" == https://* ]] || die "API_BASE_URL in $ENV_FILE must start with https:// (got '$api_url')."
[[ "$api_url" != *example.com* ]] || die "API_BASE_URL in $ENV_FILE is still the example domain."

[[ -f android/key.properties ]] || die "android/key.properties missing: release must be signed with the upload key."
store_file="$(sed -n 's/^storeFile=//p' android/key.properties)"
[[ -f "$store_file" ]] || die "Keystore '$store_file' from android/key.properties not found."

if grep -q '"ENABLE_FIREBASE"[^"]*"true"' "$ENV_FILE"; then
    [[ -f android/app/google-services.json ]] || die "ENABLE_FIREBASE=true but android/app/google-services.json is missing."
fi

version="$(sed -n 's/^version: *//p' pubspec.yaml)"
build_name="${version%%+*}"
build_number="${BUILD_NUMBER:-${version#*+}}"
full_version="$build_name+$build_number"
symbols="build/symbols/$full_version"

echo "Building $full_version against $api_url"

flutter pub get

if [[ $SKIP_CHECKS -eq 0 ]]; then
    flutter analyze
    flutter test
fi

common=(
    --release
    --dart-define-from-file="$ENV_FILE"
    --dart-define=APP_VERSION="$full_version"
    --build-name="$build_name"
    --build-number="$build_number"
    --obfuscate
    --split-debug-info="$symbols"
)

flutter build appbundle "${common[@]}"
flutter build apk "${common[@]}"

aab="build/app/outputs/bundle/release/app-release.aab"
apk="build/app/outputs/flutter-apk/app-release.apk"

if command -v keytool >/dev/null; then
    if keytool -printcert -jarfile "$aab" 2>/dev/null | grep -qi 'CN=Android Debug'; then
        die "$aab is signed with the debug key."
    fi
fi

sha256sum "$aab" "$apk"
echo
echo "Upload $aab to Google Play (Play App Signing)."
echo "Keep $symbols to de-obfuscate crash stack traces for this version."
