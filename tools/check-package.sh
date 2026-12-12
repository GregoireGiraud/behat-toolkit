#!/usr/bin/env bash
set -euo pipefail

package=${1:?Expected a package name}
mode=${2:?Expected lowest, highest, quality or test}
root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
cd "$root"
case "$package" in
    behat-scenario-variables|behat-mcp-extension|behat-symfony-testing) ;;
    *) echo "Unknown package: $package" >&2; exit 2 ;;
esac
case "$mode" in
    lowest|highest|quality|test) ;;
    *) echo "Unknown check mode: $mode" >&2; exit 2 ;;
esac

if [[ $mode == quality ]]; then
    composer normalize --dry-run --no-update-lock "packages/$package/composer.json"
fi
if [[ $mode != test ]]; then
    php tools/prepare-package-ci.php "$package"
fi
cd "packages/$package"
if [[ $mode == quality ]]; then
    composer validate --strict --no-check-lock
fi

export COMPOSER=composer.ci.json
if [[ $mode == test ]]; then
    if [[ $package == behat-scenario-variables ]]; then
        echo "No PHPUnit suite for $package."
    else
        composer test
    fi
    exit 0
fi

flags=()
if [[ $mode == lowest ]]; then
    flags+=(--prefer-lowest)
fi
composer update --no-interaction --no-progress "${flags[@]}"
composer check-platform-reqs

if [[ $mode == quality ]]; then
    "$root/vendor/bin/phpstan" analyse --no-progress --level=5 --autoload-file=vendor/autoload.php src
    "$root/vendor/bin/php-cs-fixer" fix --dry-run --diff --config="$root/.php-cs-fixer.dist.php" src
    "$root/vendor/bin/rector" process --dry-run --no-progress-bar --config="$root/rector.php" src
    exit 0
fi

if [[ $package != behat-scenario-variables ]]; then
    composer audit --locked
    composer licenses --format=json | php "$root/tools/check-licenses.php"
    composer test
    "$root/vendor/bin/composer-dependency-analyser" --composer-json "$COMPOSER" \
        --config "$root/tools/composer-dependency-analyser.php"
fi

if [[ $package == behat-symfony-testing && $mode == lowest ]]; then
    composer install --no-dev --no-interaction --no-progress
    php "$root/tools/smoke-symfony.php" "$PWD/vendor/autoload.php"
    # Restore the development dependencies so local make test remains usable.
    composer install --no-interaction --no-progress
fi
