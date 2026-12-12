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

Use Docker Compose and Make from the monorepo root:

```sh
make build
make install
make lint
make test-lowest
make test-highest
```

Select an affected package with `PACKAGE=behat-mcp-extension` and use `PHP_VERSION=8.6.0` to test the second supported PHP branch. The default PHP patch is 8.5.13; `COMPOSER_VERSION` defaults to stable 2. Run `make build` with the selected versions to refresh the image. Commands use an ephemeral container; `make no-docker` is available inside an already prepared runtime. The root tooling lock is committed, but package resolution files and vendors are generated locally. Lowest/highest replace the selected package's installed resolution. Run `make test PACKAGE=behat-mcp-extension` to rerun tests on that installed resolution. The check script uses the working tree for unpublished siblings; the Symfony smoke check requires PDO SQLite.

For GitHub settings and publication, see the [maintainer guide](docs/maintainers.md).
