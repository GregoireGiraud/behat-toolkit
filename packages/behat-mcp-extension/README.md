# Extension Behat MCP

Ce paquet ajoute des steps Behat 4 pour tester un serveur MCP sur Streamable HTTP. Il utilise le comparateur JSON d’Imbo et un client PSR-18. Le serveur de test tourne dans un processus PHP séparé et peut être remplacé par tout serveur qui implémente les échanges MCP utilisés.

## Configuration

Installez ce paquet et son module local de placeholders `behat-scenario-values`, puis enregistrez `BehatApiExtension` dans le profil Behat pour charger les matchers Imbo. Ajoutez `Ggiraud\BehatMcp\McpContext` à la suite avec l’argument `endpoint`. L’argument `headers` accepte les en-têtes à transmettre à chaque requête. Pour envoyer les requêtes par un transport de test, injectez un `Psr\Http\Client\ClientInterface` via l’argument `http`.

```gherkin
When I call the MCP tool "create" with:
  """
  {"title":"Fixture"}
  """
Then the MCP tool should succeed
And I store the MCP "structured content" at "/id" as "created-id"
When I call the MCP tool "read" with:
  """
  {"id":"%created-id%"}
  """
Then the MCP "text JSON" should contain JSON:
  """
  {"id":"%created-id%","title":"Fixture"}
  """
```

Les sources d’assertion sont `structured content`, `text JSON` et `raw response`. Le chemin utilise JSON Pointer. Une variable écrite comme valeur JSON complète conserve son type. Le contexte réutilise la session pendant le scénario et demande sa fermeture lorsqu’un identifiant a été fourni.

Exécutez `composer install` puis `composer test` dans ce répertoire. Le test démarre un serveur de test sur une adresse locale et lance Behat avec l’autoload de ce paquet.
