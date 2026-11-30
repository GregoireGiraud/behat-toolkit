# Extension Behat MCP

Ce paquet fournit des steps Behat 4 pour tester un serveur MCP sur Streamable HTTP à l'aide d'un client PSR-18. Le SDK PHP fournit les métadonnées et les en-têtes de la révision `2026-07-28`. La réponse HTTP et l'enveloppe JSON-RPC restent accessibles aux assertions.

## Configuration

Ajoutez le paquet et `behat-scenario-variables` à Composer. Dans le profil Behat, enregistrez `BehatApiExtension` pour charger les matchers Imbo. Les deux contextes prennent le même `McpClient`. Voici le câblage d'une suite avec un client Guzzle.

```php
use Behat\Config\Suite;
use Ggiraud\BehatMcp\McpClient;
use Ggiraud\BehatMcp\McpContext;
use Ggiraud\BehatMcp\McpDiscoveryContext;
use GuzzleHttp\Client;

$client = new McpClient(new Client(['timeout' => 10, 'stream' => true]), 'http://localhost/mcp');
$suite = new Suite('mcp')
    ->withPaths(__DIR__.'/features')
    ->addContext(McpContext::class, ['client' => $client])
    ->addContext(McpDiscoveryContext::class, ['client' => $client]);
```

Installez Guzzle si vous utilisez cet exemple. L'argument `headers` de `McpClient` définit les en-têtes communs aux requêtes. Exécutez `I list the MCP tools` avant d'appeler un outil qui déclare des arguments `x-mcp-header`. Le client reprend les annotations publiées pour renseigner les en-têtes correspondants.

Le constructeur utilise `2026-07-28` par défaut. Pour tester un serveur de la révision `2025-11-25`, passez `protocolVersion: '2025-11-25'`. `request()` effectue alors le handshake lors du premier appel. Un handshake bloqué lève `McpInitializationException` avant d'envoyer l'opération. Le step `I initialize the MCP session` permet d'inspecter directement la réponse d'initialisation.

```gherkin
When I call the MCP tool "create" with:
"""json
{
    "title": "Fixture"
}
"""
Then the MCP tool should succeed
And I store the MCP "structured content" at "/id" as "created-id"
When I call the MCP tool "read" with:
"""json
{
    "id": "%created-id%"
}
"""
Then the MCP "structured content" should contain JSON:
"""json
{
    "id": "%created-id%",
    "title": "Fixture"
}
"""
```

Les assertions acceptent `structured content`, `text JSON` et `raw response`. Les extractions utilisent JSON Pointer. Une variable utilisée comme valeur JSON complète conserve son type. `contains JSON` suit les règles d'Imbo sur les tableaux associatifs, où `{}` et `[]` ont la même forme. `equal JSON` distingue les deux formes et vérifie l'ordre des listes.

L'assertion de succès vérifie le statut HTTP 200 et le résultat de l'outil. Avec MCP `2026-07-28`, elle exige aussi `resultType: complete` et un tableau `content`. Le step avec `at` vérifie en plus la valeur exacte d'un scalaire JSON au pointeur indiqué. Écrivez `1` pour un nombre et `"1"` pour une chaîne.

```gherkin
Then the MCP tool should succeed with 1 at "/count" in "structured content"
Then the MCP request should be rejected as invalid parameters
Then the MCP tool should fail with error code "domain/rejected"
Then the MCP tool should fail with error code "domain/rejected" in "text JSON"
```

Le rejet des paramètres vérifie le code JSON-RPC `-32602` et le statut HTTP 400 avec la révision `2026-07-28` ou 200 avec la révision `2025-11-25`. L'assertion d'erreur d'outil vérifie `isError: true` et le code métier dans `structured content` par défaut. Les assertions sur le statut, le code JSON-RPC et le contenu brut restent disponibles pour les tests techniques.

Lancez `composer install` puis `composer test` dans ce répertoire. Le test réseau lance Behat et un serveur HTTP local dans deux processus distincts.
