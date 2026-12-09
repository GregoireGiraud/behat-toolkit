# Contributing

Open issues and pull requests in the monorepo. Include the affected package and a small reproduction for a behavior change. Cover the affected public entry point and run the matching workflow checks. Contributions are licensed under MIT, the same license as the project.

From the monorepo root, run `php tools/prepare-package-ci.php <package>`. Then run `COMPOSER=composer.ci.json composer update` from the package directory to test unpublished siblings. Run `COMPOSER=composer.ci.json composer test` for the MCP or Symfony package.
