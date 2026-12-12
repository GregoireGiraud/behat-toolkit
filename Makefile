SHELL := /bin/bash
.DEFAULT_GOAL := help
.PHONY: help no-docker build install test test-lowest test-highest lint format php

PHP_VERSION ?= 8.5.13
COMPOSER_VERSION ?= 2
export PHP_VERSION COMPOSER_VERSION
PACKAGES := behat-scenario-variables behat-mcp-extension behat-symfony-testing
PACKAGE ?= $(PACKAGES)
COMPOSE := LOCAL_UID=$(shell id -u) LOCAL_GID=$(shell id -g) docker compose
RUN = $(COMPOSE) run --rm --build php

help: ## List developer commands
	@grep -E '^[a-z-]+:.*## ' $(firstword $(MAKEFILE_LIST)) | awk 'BEGIN {FS = ":.*## "}{printf "%-18s %s\n", $$1, $$2}'

no-docker: ## Execute the subsequent targets in the current runtime
	$(eval RUN =)

build: ## Refresh the PHP and Composer base images
	$(COMPOSE) build --pull php

install: ## Install locked root development tooling
	$(RUN) composer install --no-interaction --no-progress

test: ## Run tests using the installed package resolution
	$(RUN) bash -ec 'for package in $(PACKAGE); do bash tools/check-package.sh "$$package" test; done'

test-lowest: ## Resolve and test the lowest compatible dependencies
	$(RUN) bash -ec 'for package in $(PACKAGE); do bash tools/check-package.sh "$$package" lowest; done'

test-highest: ## Resolve and test the highest compatible dependencies
	$(RUN) bash -ec 'for package in $(PACKAGE); do bash tools/check-package.sh "$$package" highest; done'

lint: ## Run grouped quality checks with the highest resolution
	$(RUN) bash -ec 'composer validate --strict --no-check-publish; for package in $(PACKAGE); do bash tools/check-package.sh "$$package" quality; done'

format: ## Normalize package manifests and fix PHP style
	$(RUN) bash -ec 'for package in $(PACKAGE); do composer normalize --no-update-lock "packages/$$package/composer.json"; vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php "packages/$$package/src"; done'

php: ## Open a PHP CLI container shell
	$(RUN) bash
