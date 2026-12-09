#!/usr/bin/env bash
set -euo pipefail

package=$1
resolution=$2
root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
cd "$root"
php tools/prepare-package-ci.php "$package"
composer normalize --dry-run --no-update-lock "packages/$package/composer.json"
cd "packages/$package"
composer validate --strict --no-check-lock

export COMPOSER=composer.ci.json
flags=()
if [[ $resolution == lowest ]]; then
    flags+=(--prefer-lowest)
fi
composer update --no-interaction --no-progress "${flags[@]}"
if [[ $package != behat-scenario-variables ]]; then
    composer audit --locked
    composer licenses --format=json | php "$root/tools/check-licenses.php"
    composer test
    "$root/vendor/bin/composer-dependency-analyser" --composer-json "$COMPOSER" \
        --config "$root/tools/composer-dependency-analyser.php" \
        --ignore-unused-deps
fi

if [[ $resolution == highest ]]; then
    "$root/vendor/bin/phpstan" analyse --no-progress --level=5 --autoload-file=vendor/autoload.php src
    "$root/vendor/bin/php-cs-fixer" fix --dry-run --diff --config="$root/.php-cs-fixer.dist.php" src
    "$root/vendor/bin/rector" process --dry-run --no-progress-bar --config="$root/rector.php" src
fi

if [[ $package == behat-symfony-testing && $resolution == lowest ]]; then
    composer install --no-dev --no-interaction --no-progress
    php "$root/tools/smoke-symfony.php" "$PWD/vendor/autoload.php"
fi
