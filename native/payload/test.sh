#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
build=$(mktemp -d)
trap 'rm -rf "$build"' EXIT
cp native/payload/{config.m4,kariricode_payload.c} "$build/"
(
    cd "$build"
    phpize
    ./configure --enable-kariricode-payload
    make -j2
)
module="$build/modules/kariricode_payload.so"
php -d "extension=$module" native/payload/check.php
php -d "extension=$module" .kcode/vendor/bin/phpunit --no-coverage tests/Unit/Core/State
