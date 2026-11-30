# Intégration Behat pour Symfony

Le paquet exécute les requêtes dans le kernel Symfony de Behat. `KernelHttpClient` est un client PSR-18 basé sur BrowserKit. `RestContext` raccorde Imbo au même transport via le handler Guzzle.

## Configuration

Installez le paquet comme dépendance de développement, puis activez les deux bundles dans `config/bundles.php`.

```php
FriendsOfBehat\SymfonyExtension\Bundle\FriendsOfBehatSymfonyExtensionBundle::class => ['test' => true],
Ggiraud\BehatSymfony\BehatSymfonyTestingBundle::class => ['test' => true],
```

Activez `framework.test` dans la configuration Symfony de test. Déclarez `SymfonyExtension` et `BehatApiExtension` dans le profil Behat. Ajoutez `AuthenticationContext` et `RestContext` à la suite REST. Le [profil autonome](tests/scenarios/behat.php) montre le câblage avec DAMA et MCP.

Sélectionnez un acteur avec `I log in as "tester@example.test"` ou `I am unauthenticated`. Le client envoie l'adresse dans `X-Email`. Un en-tête `Authorization` fourni par le scénario ou par l'option Guzzle `auth` a priorité. Pour que le firewall utilise l'adresse, ajoutez `Ggiraud\BehatSymfony\TestHeaderAuthenticator` à ses `custom_authenticators` en environnement de test. Il charge l'utilisateur via le fournisseur du firewall.

Le contexte REST applique `application/ld+json`, avec `application/merge-patch+json` pour PATCH. Un en-tête `Content-Type` fourni par le scénario a priorité. Les options `json_content_type`, `patch_content_type`, `authentication_header` et `require_authentication_selection` sous `behat_symfony_testing` permettent de changer les valeurs par défaut.

## MCP et isolation

Installez le [paquet MCP](../behat-mcp-extension/README.md), puis renseignez l'URL dans la configuration de test. Rendez `McpContext` et, pour la découverte, `McpDiscoveryContext` disponibles à la suite.

```yaml
behat_symfony_testing:
    mcp_endpoint: 'http://localhost/mcp'
```

Le kernel Symfony fournit une même instance de `KernelHttpClient` et de `ScenarioVariables` aux contextes REST et MCP. Les placeholders `%nom%` servent à transmettre une valeur obtenue pendant le scénario, par exemple l'identifiant d'une ressource créée. FriendsOfBehat renouvelle le conteneur après chaque scénario. Pour annuler les écritures, activez le bundle DAMA et son extension Behat, puis préparez le schéma et les fixtures avant de lancer les scénarios.

Lancez `composer install` puis `composer test` dans ce répertoire. Le test autonome utilise SQLite et couvre le partage de l'acteur et des écritures entre REST et MCP, le rollback DAMA et le renouvellement des variables.
