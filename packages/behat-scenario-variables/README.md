# Variables de scénario

`ScenarioVariables` dépend uniquement de PHP. Injectez la même instance dans le chargeur Alice et dans les contextes REST et MCP pour réutiliser une référence de fixture ou une réponse pendant le scénario.

`expand()` remplace une chaîne exactement égale à `%nom%` en conservant le type JSON de la valeur. `expandPath()` encode les valeurs de chemin et conserve les séquences déjà encodées comme `%20`. Lorsqu'une séquence encodée chevauche un `%nom%` déjà défini, la variable est prioritaire. Un nom commence par une lettre ou un souligné.

Créez une instance par scénario. Avec FriendsOfBehat, les services du kernel sont recréés entre les scénarios.
