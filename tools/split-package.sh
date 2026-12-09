#!/usr/bin/env bash
set -euo pipefail

package=$1
ref=$2
remote=$3
prefix="packages/$package"
split=$(git subtree split --prefix="$prefix" "$ref")
[[ $(git rev-parse "$ref:$prefix") == "$(git rev-parse "$split^{tree}")" ]]

if [[ $ref == refs/tags/* ]]; then
    tag=${ref#refs/tags/}
    published=$(git ls-remote --refs "$remote" "$ref" | cut -f1)
    if [[ -n $published ]]; then
        [[ $published == "$split" ]] || { printf 'Mirror tag %s differs\n' "$tag" >&2; exit 1; }
    else
        git push "$remote" "$split:$ref"
    fi
else
    git push "$remote" "$split:refs/heads/main"
fi
