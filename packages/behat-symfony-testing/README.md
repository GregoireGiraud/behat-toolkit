# Intégration Behat pour Symfony

Le paquet exécute les requêtes dans le kernel Symfony de Behat. `KernelHttpClient` est un client PSR-18 basé sur BrowserKit. `RestContext` raccorde Imbo au même transport via le handler Guzzle.

## Configuration

Installez le paquet comme dépendance de développement, puis activez les deux bundles dans `config/bundles.php`.

```php
FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle::class => ['test' => true],
Ggiraud\BehatSymfony\BehatSymfonyTestingBundle::class => ['test' => true],
```

Activez `framework.test` dans la configuration Symfony de test. Déclarez `SymfonyExtension` et `BehatApiExtension` dans le profil Behat. Ajoutez `AuthenticationContext` et `RestContext` à la suite REST. Le [profil autonome](tests/scenarios/behat.php) montre le câblage avec DAMA et MCP.

Sélectionnez un acteur avec `I log in as "tester@example.test"`, `I log in as "tester@example.test" with all scopes`, `I log in as "tester@example.test" with scopes "read write"` ou `I log in as "tester@example.test" without scopes`. Sans suffixe et avec `with all scopes`, le step accorde les scopes connus de l'application de test ; leur liste est résolue depuis l'enum du domaine. `with scopes` sélectionne exactement la liste fournie et `without scopes` n'en accorde aucun. Le client envoie l'adresse dans `X-Email` et les scopes simulés dans `X-Test-Scopes`. Un en-tête `Authorization` fourni par le scénario ou par l'option Guzzle `auth` a priorité. Pour que le firewall utilise l'adresse, ajoutez `Ggiraud\BehatSymfony\TestHeaderAuthenticator` à ses `custom_authenticators` en environnement de test. Il charge l'utilisateur via le fournisseur du firewall.

Le contexte REST applique `application/ld+json`, avec `application/merge-patch+json` pour PATCH. Un en-tête `Content-Type` fourni par le scénario a priorité. Les options `json_content_type`, `patch_content_type`, `authentication_header` et `require_authentication_selection` sous `behat_symfony_testing` permettent de changer les valeurs par défaut.

`the response code is 200 and the property "total" is equal to 3` vérifie le statut HTTP et une propriété JSON entière. `the response code is 422 with the following violations:` compare toutes les violations dans l'ordre avec les colonnes `field`, `code` et `message`. Une cellule `code` vide attend la valeur JSON `null`.

Le step Problem Details vérifie le statut HTTP, le type de problème et le média `application/problem+json`. Il vérifie aussi le statut du document lorsqu'il est présent. La docstring facultative accepte des propriétés standard et des extensions, avec les mêmes comparaisons partielles qu'Imbo. [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457.html#section-3)

```gherkin
Then the response code is 403 with problem type "/errors/operation/unavailable":
"""json
{ "detail": "This operation is not available for this resource in its current state." }
"""
```

## MCP et isolation

Installez le [paquet MCP](../behat-mcp-extension/README.md), puis renseignez l'URL dans la configuration de test. Rendez `McpContext` et, pour la découverte, `McpDiscoveryContext` disponibles à la suite.

```yaml
behat_symfony_testing:
    mcp_endpoint: 'http://localhost/mcp'
```

Le kernel Symfony fournit une même instance de `KernelHttpClient` et de `ScenarioVariables` aux contextes REST et MCP. Les placeholders `%nom%` servent à transmettre une valeur obtenue pendant le scénario, par exemple l'identifiant d'une ressource créée. FriendsOfBehat renouvelle le conteneur après chaque scénario. Pour annuler les écritures, activez le bundle DAMA et son extension Behat, puis préparez le schéma et les fixtures avant de lancer les scénarios.

Lancez `composer install` puis `composer test` dans ce répertoire. Le test autonome utilise SQLite et couvre le partage de l'acteur et des écritures entre REST et MCP, le rollback DAMA et le renouvellement des variables.

## Couverture MCP et REST

Pour la convention API Platform, enregistrer `Ggiraud\BehatSymfony\Command\ApiPlatformMcpCoverageCommand` et `Ggiraud\BehatSymfony\Command\ApiPlatformRestCoverageCommand` comme services autowirés et autoconfigurés en environnement de test.

- `bin/console --env=test ops:mcp:coverage` lit les métadonnées via le chargeur MCP d'API Platform et analyse les features dans `tests/Behat/Mcp`.
- `bin/console --env=test ops:api:coverage` lit le document OpenAPI d'API Platform et analyse les features dans `tests/Behat/Http`.

Les deux commandes partagent leurs options (`--features`, `--format`, `--json`, `--junit`, `--tag`, `--access`, `--inventory`, `--export-inventory`, `--no-fail`, `--no-timestamp`), leur enveloppe de rapport et leur verdict : un élément de l'inventaire sans appel fait échouer la commande. Dans le rapport JSON, les champs propres au protocole sont regroupés dans l'objet `details` des éléments et des appels. `--inventory` accepte un fichier issu de `--export-inventory`. Les options propres à REST et les règles d'appariement sont décrites dans [le guide des tests du projet](../../docs/testing.md#couverture-mcp-et-rest).

`FeatureScenarios` lit les features et déroule les scénarios, leurs exemples, leurs tags et leurs étapes communes. Les analyses MCP et REST consomment ces scénarios pour reconnaître les appels et leur rattacher les assertions. `Coverage\Report` contient le modèle et les rapporteurs communs.
