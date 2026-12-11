# Instagram — première intégration, désactivée par défaut

Utilise Instagram API with Instagram Login, permission instagram_business_basic, compte professionnel autorisé. Source : https://developers.facebook.com/docs/instagram/platform/instagram-api/changelog/

Configurer dans l'environnement privé de production : INSTAGRAM_ACCESS_TOKEN, INSTAGRAM_ACCOUNT_ID (ID numérique), INSTAGRAM_API_VERSION (version autorisée par l'application Meta, format vNN.N). Ne jamais committer le jeton ni le coller dans un ticket. L'administrateur doit autoriser l'application et vérifier les droits et la durée du jeton.

L'écran Administration > Communication > Instagram permet de synchroniser et prévisualiser les 25 dernières publications. Aucun appel réseau sur les pages publiques. INSTAGRAM_FEED_PUBLIC=1 active les six plus récentes sur l'accueil et les actualités ; laisser désactivé jusqu'à la validation du contenu. Le cache var/instagram/feed.json est privé, indépendant du cache Symfony, conservé en cas de panne et masqué publiquement après 48h sans synchronisation. Ne stocke ni jeton ni URL CDN. Les légendes sont échappées, les liens limités à instagram.com.

Commande app:instagram:sync disponible. Elle ne modifie aucun article et ne déclenche aucun email. Le CRON LWS installé ne l'appelle pas encore : prévoir installation contrôlée d'un dispatcher mis à jour avec cadence horaire et opt-in. Pour l'instant l'écran admin permet une synchronisation manuelle. Reste à implémenter l'autorisation/renouvellement Meta, la modération par publication, les médias locaux et carrousels, l'historique et plusieurs comptes. Aucun changement de schéma.

## Modération et cadence

Les publications présentes dans le cache peuvent être masquées, réaffichées, épinglées ou désépinglées depuis l’administration. Les préférences sont conservées dans var/instagram/moderation.json, séparément du cache, pour survivre aux synchronisations. Une publication épinglée reste soumise à la fenêtre des 25 derniers posts. Le flux public est suspendu si ce fichier est illisible. La commande app:instagram:sync --if-due ignore les appels lorsque le cache a moins d’une heure ; le verrou PHP empêche les écritures concurrentes. L’appel par le dispatcher LWS doit encore être installé et validé séparément.
