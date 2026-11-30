# Intégration Behat pour Symfony

Le paquet envoie les requêtes de test au vrai kernel Symfony dans le processus Behat. Il expose `KernelHttpClient`, un client PSR-18 basé sur BrowserKit. Imbo peut utiliser le même client grâce au contexte optionnel `RestContext`, qui branche le handler Guzzle.

## Configuration

- Activez `FriendsOfBehatSymfonyExtensionBundle` en environnement de test et configurez `SymfonyExtension` puis `SymfonyTestingExtension` dans le profil Behat. Enregistrez `KernelHttpClient` comme service du kernel de test. Le kernel des contextes et des requêtes est le même.
- Pour REST, installez Imbo et Guzzle, activez `BehatApiExtension` et déclarez `RestContext` comme service et contexte de suite. Pour un client PSR-18, injectez directement `KernelHttpClient`.
- Pour isoler les écritures Doctrine, activez le bundle DAMA et son extension Behat. Préparez le schéma avant Behat. Pour charger des fixtures dans la transaction DAMA, déclarez `DatabaseContext` avec une fonction qui reçoit la liste des fichiers du scénario. Le kernel peut être redémarré par FriendsOfBehat entre scénarios.
- `AuthenticationContext` pose ou retire `X-Email`. Configurez dans l’application un authentificateur de test associé au fournisseur d’utilisateurs de votre firewall. Un en-tête `Authorization` explicite prend le dessus. Déclarez `I am unauthenticated` pour une requête REST anonyme.
- Si l’application utilise Symfony Notifier, déclarez `RecordingNotifier` comme service de test, associez-le à `NotifierInterface` et ajoutez `NotificationContext` pour vérifier le nombre et le sujet des notifications.

Les corps JSON et les chemins REST acceptent les placeholders `%nom%`. Le contexte peut recevoir un handler Guzzle via sa configuration et une fermeture pour modifier les options de requête. `ClockContext` fige l’horloge Symfony et la restaure après le scénario.

Exécutez `composer install` puis `composer test` dans ce répertoire. Le test charge un kernel Symfony minimal et vérifie les chemins Imbo, PSR-18 et les notifications.
