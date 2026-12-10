# Maintaining Behat Toolkit

Use the monorepo for releases, issue triage and pull requests. The package repositories are generated for Packagist. The active GitHub settings are the reference for access and branch and tag protection.

## Repository access

- Keep the monorepo and mirrors under the maintainer's GitHub account. Personal repositories have a single owner and collaborators with write access. Contributors can use forks.
- Audit collaborators, installed apps, repository webhooks and deploy keys before changing repository protections. Keep one write-enabled deploy key on each mirror for the split. The monorepo stores the corresponding private keys as `SPLIT_SCENARIO_KEY`, `SPLIT_MCP_KEY` and `SPLIT_SYMFONY_KEY`.
- Use read permissions for the default Actions token and leave Actions approval of pull requests disabled. The release job gets `contents: write`. The split uses the deploy keys. Keep private vulnerability reporting enabled on the monorepo.
- Keep Issues, Discussions and Wiki disabled on the mirrors. Keep their repositories writable by the split workflow. If a mirror PR arrives, direct its author to the monorepo and close it there.

## Branch and tag rulesets

| Repository | Refs | Active rules | Bypass |
| --- | --- | --- | --- |
| Monorepo | `refs/heads/main` | Require an up-to-date pull request, the `Toolkit checks` check from GitHub Actions, linear history, and zero required approvals. Block deletion and force pushes. | Empty |
| Monorepo | `refs/tags/v*` | Restrict creation. | Repository owner |
| Each mirror | `refs/heads/main` | Restrict updates. | Deploy keys |
| Each mirror | `refs/heads/main` | Block deletion and force pushes. | Empty |
| Each mirror | `refs/tags/v*` | Restrict creation. | Deploy keys |
| All four repositories | `refs/tags/v*` | Restrict updates and deletions. | Empty |

On the monorepo, enable only **Rebase and merge** and turn on automatic deletion of merged branches. Activate the `main` ruleset and verify its required check and merge method before removing any older protection. Keep rules with different bypasses separate so the split can publish a tag while published tags stay protected.

For an emergency on `main`, record the reason, current ruleset and affected commit. Change only the rule required for the intervention. Restore it immediately afterward and verify that the ruleset is active and the required check is enforced again.

GitHub supports a bypass for the deploy keys of a repository as a group. To rotate a key, create a replacement specific to the mirror, add its public key with write access and replace the corresponding Actions secret. Confirm a split against the mirror using the replacement, then remove the retired key. If the old key is compromised, remove it first and restore publishing with the replacement.

## Publish a version

The repository owner prepares the changelog through a pull request, moves the applicable `Unreleased` entries under the chosen version, and waits for `Toolkit checks` on the resulting commit on `main`. Check the [public API decision](adr/0001-public-api.md) when choosing the version.

From a checkout with the monorepo as `origin`, replace `vX.Y.Z` with that version and `<green-sha>` with the tested commit on `main`:

```sh
toolkit_tag=vX.Y.Z
toolkit_commit="<green-sha>"

git fetch origin main &&
    git merge-base --is-ancestor "$toolkit_commit" origin/main &&
    git tag -a "$toolkit_tag" "$toolkit_commit" -m "Release $toolkit_tag" &&
    git push origin "refs/tags/$toolkit_tag"
```

The tag workflow runs the package matrix and verifies the commit is on `main`. It publishes the package tags by subtree split, then creates the GitHub release with generated notes. Verify the three split jobs, the release and the matching tags in Packagist's Composer index.

If publication fails, inspect the failing job and rerun it after correcting a transient error or a publishing credential. The split accepts an existing mirror tag only if it resolves to the same commit, so a partially published release can resume. If the tagged code needs fixing, publish a corrected version under a new tag.
