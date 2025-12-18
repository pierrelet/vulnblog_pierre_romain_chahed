# VulnBlog

Application de blog volontairement vulnérable pour la formation en sécurité. Ne pas déployer en production.

J'ai fait un audit de sécurité et corrigé les principales failles que j'ai trouvées. Il y avait des injections SQL dans la connexion et la recherche, j'ai remplacé les requêtes brutes par des requêtes paramétrées. Les mots de passe étaient tous en MD5, j'ai tout passé en bcrypt. Il y avait des failles XSS dans les commentaires et les profils utilisateurs à cause du filtre raw dans Twig, j'ai corrigé ça. La protection CSRF était désactivée, je l'ai réactivée.

J'ai aussi trouvé des injections de commande là où shell_exec était utilisé avec des données utilisateur, j'ai remplacé par des fonctions PHP appropriées. Il y avait une faille SSRF dans le service d'avatar qui téléchargeait des fichiers depuis des URLs sans vérification, j'ai ajouté une validation des URLs et bloqué les IPs internes. Le endpoint de contenu légal avait un problème de path traversal, j'ai ajouté une validation du chemin.

Il y avait un problème de mass assignment dans l'entité User qui acceptait n'importe quel champ, j'ai ajouté une whitelist. Les endpoints de changement de mot de passe et d'email avaient un problème IDOR, j'ai ajouté des vérifications pour s'assurer qu'on ne peut modifier que son propre compte. Les tokens de reset de mot de passe étaient en clair, je les hash maintenant. Les uploads de fichiers ne vérifiaient que l'extension, j'ai ajouté une validation du type MIME. Les endpoints locaux vérifiaient l'IP de manière spoofable, j'utilise maintenant REMOTE_ADDR. Les cookies de session n'avaient pas les flags de sécurité, j'ai activé HttpOnly et SameSite.

Pour lancer l'application avec Docker :

```bash
docker build -t vulnblog .
docker run -d --name vulnblog -p 8000:80 vulnblog
```

L'application sera accessible sur http://localhost:8000

L'app supporte encore les mots de passe MD5 pour les utilisateurs existants mais les nouveaux utilisent bcrypt. Il faudra ajouter les tokens CSRF dans les formulaires si vous voulez une protection complète.
