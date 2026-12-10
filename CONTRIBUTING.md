# Contributing

Send changes to the [Behat Toolkit monorepo](https://github.com/GregoireGiraud/behat-toolkit). Contributions are licensed under MIT, the same license as the project.

## Questions, bugs and proposals

- Ask usage questions in [Q&A](https://github.com/GregoireGiraud/behat-toolkit/discussions/categories/q-a). If a question reveals a bug or a change worth tracking, open an issue and link the discussion.
- Use the [issue chooser](https://github.com/GregoireGiraud/behat-toolkit/issues/new/choose) for bugs, feature requests and documentation proposals. Include the affected package or page. Provide a small reproduction for a bug when possible.
- Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

The maintainer labels issues by type and affected package. Documentation proposals use `documentation` in place of `enhancement`. If you open a pull request on a package mirror, the maintainer will point you to the monorepo and close the mirror PR.

## Pull requests

1. Fork the monorepo and create a topic branch from `main`. A focused fix can go straight to a pull request. Open an issue first for a feature whose behavior still needs discussion or a change to a public contract.
2. Cover behavior changes through the affected public entry point. Follow the [public API decision](docs/adr/0001-public-api.md) and run the matching checks below.
3. Explain why the change is needed, link the issue if there is one, and record your verification results and any compatibility impact in the pull request. Add a line under `Unreleased` in [CHANGELOG.md](CHANGELOG.md) for user-visible changes.
4. Use Conventional Commit titles for the pull request and each commit you want to keep. For example, use `fix(mcp): preserve typed scenario values` or `docs: clarify the release procedure`. Group work-in-progress commits on your branch before asking for a merge. The maintainer selects **Rebase and merge** once the required checks pass.

## Local checks

With PHP 8.5 and Composer 2, run `composer install` from the monorepo root. Then run both commands for each affected package, using the name of its directory under `packages/`:

```sh
bash tools/check-package.sh <package> lowest
bash tools/check-package.sh <package> highest
```

The check script uses the working tree for unpublished sibling packages. To rerun only the PHPUnit suite for the MCP or Symfony package after those dependencies are installed, run `COMPOSER=composer.ci.json composer test` from that package's directory. The Symfony checks require PDO SQLite.

For GitHub settings and publication, see the [maintainer guide](docs/maintainers.md).
