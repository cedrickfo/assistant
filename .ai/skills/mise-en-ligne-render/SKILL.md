---
name: mise-en-ligne-render
description: Préparer le projet Laravel pour sa mise en ligne chez Render (image Docker), avec la base chez Turso et les fichiers dans un bucket privé Backblaze B2, puis diagnostiquer une panne en ligne. À charger dès que l'utilisateur parle de mettre en ligne, déployer, « deploy », héberger, Render, Turso, Backblaze, Docker, ou d'une erreur de l'application en ligne.
---

# Mettre en ligne sur Render, avec Turso et Backblaze

Un service gratuit de Render s'endort après 15 minutes sans visite et perd tous ses fichiers à chaque redémarrage. La base vit donc chez Turso, et les fichiers téléversés dans un bucket privé Backblaze B2. Ce skill te fait préparer le projet pour ces trois services, et seulement pour eux : ne propose aucun autre hébergeur, aucune autre base, aucun autre stockage.

## Les secrets

- Tu n'ouvres jamais `.env`.
- Tu ne demandes, n'affiches et n'écris jamais une clé, un jeton ou un mot de passe : ni dans un fichier, ni dans `.env.example`, ni dans une réponse.
- Tu nommes les variables. L'étudiant saisit leurs valeurs lui-même chez Render.
- Si l'étudiant veut te donner un secret, rappelle-lui qu'un secret ne va jamais dans une conversation avec une IA.

## Qui fait quoi

| Toi, l'agent | L'étudiant, seul |
|---|---|
| les fichiers du projet (étapes 1 à 9) | créer les comptes Turso, Backblaze et Render |
| les vérifications sur la machine | créer la base, le jeton, le bucket et la clé d'application |
| la liste des variables à saisir | lancer `php artisan key:generate --show` et garder la clé affichée |
| lire avec lui le journal de Render | créer le service et saisir les valeurs dans la page **Environment** de Render |

Aucune de tes étapes ne change le comportement de l'application sur la machine. Le travail se fait sur une branche `mise-en-ligne`. Ne fais pas de commit sans qu'on te le demande.

## Préparer le projet

Les blocs de code à coller sont dans `assets/extraits.md`, numérotés comme les étapes 2 à 5. Colle-les tels quels.

1. Lance `php artisan test`. Note le nombre de tests verts : c'est la référence.
2. Lance `composer require mis3085/turso-laravel league/flysystem-aws-s3-v3`. Résultat attendu : les deux paquets entrent dans `composer.json` et `composer.lock`. Le message « Found … security vulnerability advisories » parle des dépendances déjà là, pas de ces deux paquets.
3. Dans `config/database.php`, colle le bloc 1 (la connexion `turso`) juste après le `],` qui ferme `sqlite`. Relis le fichier : la connexion est entre `sqlite` et `mysql`. Garde la ligne `db_url` telle quelle : le pilote refuse les adresses en `libsql://`.
4. Dans `config/filesystems.php`, remplace le disque `public` par le bloc 2. Relis le fichier : les disques `local` et `s3` n'ont pas changé. Si le projet range des fichiers téléversés sur un autre disque, applique-lui la même transformation.
5. Tout en bas de `routes/web.php`, colle le bloc 3, la route `fichiers/{path}`. Vérifie que `use Illuminate\Support\Facades\Storage;` est en haut du fichier.
6. Dans `bootstrap/app.php`, colle le bloc 4 (la ligne `trustProxies`) sur la première ligne de la fonction passée à `withMiddleware`.
7. Copie `assets/Dockerfile` à la racine du projet, sous le nom `Dockerfile`. Copie `assets/dockerignore` à la racine, sous le nom `.dockerignore`. Crée le dossier `docker` à la racine, puis copie `assets/start.sh` dans `docker/start.sh`. Ne modifie aucun des trois.
8. Lance `php artisan test`. Résultat attendu : le même nombre de tests verts qu'à l'étape 1.
9. Demande à l'étudiant de lancer l'application et d'ouvrir une page qui affiche un fichier téléversé. Résultat attendu : rien n'a changé.

Le commit contient les fichiers modifiés, `Dockerfile`, `.dockerignore`, `docker/start.sh`, `composer.json` et `composer.lock`. Render construit ce qui est sur la branche `main` du dépôt GitHub : la branche `mise-en-ligne` y est fusionnée quand `composer test` est vert.

Un fichier réservé à certains rôles (par exemple un fichier joint à une conversation) ne passe pas par la route `/fichiers/` : elle renvoie un fichier à qui connaît son adresse. Il lui faut sa propre route, qui appelle `Gate::authorize()` puis renvoie `Storage::disk(...)->response(...)`.

## Les variables à saisir chez Render

L'étudiant colle ces lignes `NOM=valeur` dans **Environment Variables**, bouton **Add from .env**, au moment de créer le service. Il les prépare dans un fichier hors du projet. Tu donnes les noms et la source, jamais une valeur secrète.

| Variable | D'où vient la valeur |
|---|---|
| `APP_NAME` | le nom de l'application, sans guillemets |
| `APP_ENV`, `APP_DEBUG` | fixes : `production` et `false` |
| `APP_KEY` | la clé affichée par `php artisan key:generate --show` sur sa machine (pas le bouton **Generate** de Render) |
| `APP_URL` | l'adresse du service : `https://` + le nom du service + `.onrender.com` |
| `LOG_CHANNEL` | fixe : `stderr` (le journal part dans l'onglet **Logs**) |
| `DB_CONNECTION` | fixe : `turso` |
| `TURSO_DATABASE_URL` | la **Database URL** de la base, chez Turso (en `libsql://`, telle quelle) |
| `TURSO_AUTH_TOKEN` | le jeton créé par **Create Token**, chez Turso |
| `SESSION_DRIVER`, `CACHE_STORE` | fixes : `cookie` et `file` |
| `QUEUE_CONNECTION`, `MAIL_MAILER` | fixes : `sync` et `log` |
| `PUBLIC_DISK` | fixe : `s3` |
| `AWS_BUCKET` | le nom du bucket, chez Backblaze |
| `AWS_ENDPOINT` | le **Point de terminaison** (Endpoint) du bucket, précédé de `https://` |
| `AWS_DEFAULT_REGION` | la région, lue dans l'Endpoint (par exemple le morceau `eu-central-003`) |
| `AWS_ACCESS_KEY_ID` | le `keyID` de la clé d'application Backblaze, limitée au bucket |
| `AWS_SECRET_ACCESS_KEY` | l'`applicationKey` de cette clé |
| `OPENROUTER_API_KEY` | la clé OpenRouter que le professeur a donnée à l'étudiant |

Ces vingt variables sont les dix-neuf du tutoriel de mise en ligne du cours, plus `OPENROUTER_API_KEY`. Pour un changement après la création, l'étudiant passe par **Environment**, **Edit**, puis **Save, rebuild, and deploy**. `OPENROUTER_API_KEY` est en plus : l'assistant appelle un modèle de langage par OpenRouter.

Réglages du service : **Language** Docker, **Branch** `main`, **Region** Frankfurt (EU Central), **Compute** la ligne **$0 / month** marquée **Free** (Render présélectionne une formule payante). Pour Turso, Location **AWS EU Central (Frankfurt)**. Le bucket reste **Privé**.

## Vérifier en ligne

L'étudiant ouvre l'adresse du service dans une fenêtre de navigation privée.

1. L'accueil s'affiche avec ses couleurs, en `https`, sans erreur dans la console du navigateur.
2. Un compte de démonstration du seeder se connecte. L'inscription d'un nouveau compte n'envoie pas d'e-mail.
3. Un fichier envoyé par un formulaire s'affiche depuis une adresse en `/fichiers/` et apparaît dans le bucket, sur le site de Backblaze.
4. Dans Render, menu **Manual Deploy**, **Restart service**. Quand **Events** affiche « Service restarted », les données et le fichier sont toujours là.
5. Après 20 minutes sans visite, la première page met environ une minute à venir.
6. Dans le chat, une question reçoit sa réponse, et la réponse s'écrit morceau par morceau. Si elle arrive d'un bloc, dis-le à l'étudiant : c'est à signaler au professeur.

## La panne, sa cause, la correction

Ouvre d'abord avec l'étudiant l'onglet **Logs** du service : Laravel y écrit le détail des erreurs.

| La panne | La cause | La correction |
|---|---|---|
| la construction s'arrête sur `composer install` | `composer.lock` pas à jour dans `main`, ou PHP de la machine plus récent que 8.4 | relancer le `composer require` de l'étape 2 et pousser le fichier ; si l'erreur parle de la version de PHP, remplacer `php8.4` par la version de la machine dans la ligne `FROM` |
| `exec: frankenphp: Operation not permitted`, puis `Exited with status 126` | la ligne `setcap` manque | remettre `RUN setcap -r /usr/local/bin/frankenphp` juste avant `CMD` |
| `The scheme 'libsql' is not supported` | ligne `db_url` modifiée | reprendre le bloc 1 de `assets/extraits.md` |
| `status code 401` dans le journal | `TURSO_AUTH_TOKEN` vide ou mal recopié | l'étudiant corrige la valeur dans **Environment** |
| une autre erreur de base | `TURSO_DATABASE_URL` mal recopié, ou `DB_CONNECTION` oublié | l'étudiant corrige la valeur dans **Environment** |
| page sans couleurs ni images | `APP_URL` n'est pas l'adresse en `https://`, ou `trustProxies` manque | corriger `APP_URL`, ou reprendre l'étape 6 |
| erreur 500 au téléversement | une des cinq variables `AWS_` est fausse, ou la clé n'a pas le droit d'écrire dans ce bucket | l'étudiant vérifie les variables et la clé chez Backblaze |
| téléversement refusé avec « Unsupported header x-amz-checksum » | contrôle de sommes du stockage | ajouter chez Render `AWS_REQUEST_CHECKSUM_CALCULATION` et `AWS_RESPONSE_CHECKSUM_VALIDATION`, toutes deux à `when_required` |
| erreur 419 à l'envoi d'un formulaire | `APP_KEY` vide ou changée depuis l'ouverture de la page | vérifier `APP_KEY`, puis recharger la page |
| le seeder échoue au premier démarrage | erreur dans le seeder | corriger le seeder ; il ne tourne que sur une base vide : l'étudiant supprime et recrée la base chez Turso, puis remplace l'adresse et le jeton chez Render |
| une image du seeder manque en ligne | fichier ni versionné dans `storage/app/public`, ni envoyé sur le disque `public` par le seeder | versionner le fichier ou le faire envoyer par le seeder |
| `start.sh` refusé au démarrage | fins de ligne Windows | garder la ligne `sed` du `Dockerfile` fourni |

Si le pilote Turso lui-même casse, arrête-toi et préviens le professeur : ne change pas de base.

## À la fin

Dis à l'étudiant, en phrases courtes :

1. Ce que tu as modifié, fichier par fichier, et la sortie de `php artisan test`.
2. Ce qu'il fait seul, dans l'ordre : fusionner la branche dans `main` et la pousser, créer la base et le jeton chez Turso, le bucket et la clé chez Backblaze, puis le service chez Render avec la liste des variables.
3. Que chaque fusion dans `main` relance la mise en ligne, sans rien faire de plus.
4. Qu'il ouvre l'application cinq minutes avant de la présenter, et qu'une base Turso sans activité pendant dix jours est archivée et se réveille depuis le site de Turso.
5. Ce que tu n'as pas vérifié : tout ce qui se passe en ligne.
