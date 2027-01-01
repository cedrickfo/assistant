---
name: revue-securite
description: Relire les fichiers modifiés avant un commit, à la recherche des failles vues au cours (contrôle d'accès, assignation de masse, props publiques, XSS, injection SQL, secrets) et de celles propres à un assistant (tools, Markdown du modèle, fichiers joints). À charger quand l'étudiant demande « relis avant le commit », « revue de sécurité », « est-ce que c'est sûr », et avant chaque commit d'une fonctionnalité.
---

# Revue de sécurité avant un commit

Tu relis ce qui a changé depuis le dernier commit. Tu ne corriges rien pendant la revue : tu rends une liste, l'étudiant décide.

## Ce que tu relis

1. Lance `git status` puis `git diff` pour voir les fichiers modifiés et ajoutés.
2. Relis chacun de ces fichiers en entier, pas seulement les lignes changées.
3. Passe la liste ci-dessous, point par point.

## La liste

| Le point | Ce que tu cherches | Le signe d'un trou |
| --- | --- | --- |
| **Contrôle d'accès** | Chaque action qui lit ou modifie une donnée d'un utilisateur commence par `Gate::authorize()` et sa policy. | Une route avec un identifiant dans l'adresse (`/conversations/{conversation}`) sans `Gate::authorize()`. Un bouton masqué, sans vérification côté serveur. |
| **Tools** | Chaque tool cherche les données dans celles de l'utilisateur connecté, et applique les mêmes règles que la page qui fait la même chose. | Un tool qui fait `Model::find($id)` sans passer par l'utilisateur. Un tool qui accepte un `user_id` venu du modèle. |
| **Assignation de masse** | Les données enregistrées viennent de `validated()`. `#[Fillable]` ne liste que ce qu'un formulaire peut remplir. | `$request->all()`. `user_id`, `role` ou un coût dans `#[Fillable]`. |
| **Props publiques** | Une page reçoit un tableau des seuls champs affichés. | Un modèle entier ou une collection de modèles passés à `Inertia::render()`. |
| **XSS** | Le texte du modèle et celui de l'utilisateur s'affichent comme du texte, ou comme du HTML nettoyé par une liste de balises permises. | `v-html` sur un contenu non nettoyé. Du Markdown converti sans nettoyage. Une image ou un lien écrits par le modèle et affichés tels quels. |
| **Injection SQL** | Les requêtes passent par Eloquent avec des valeurs liées. | `whereRaw()`, `DB::raw()` ou `DB::select()` avec une saisie collée dans la chaîne. |
| **Fichiers joints** | Type et taille validés (image ou PDF, 5 Mo au plus), disque privé, lecture par une route qui vérifie le propriétaire. | Un fichier dans `public/`. Une adresse de fichier devinable sans vérification. Un fichier rangé dans la base. |
| **Secrets** | Aucun secret dans le dépôt. `.env.example` ne porte que des noms. | Une chaîne qui commence par `sk-`, un jeton, un mot de passe dans un fichier suivi par Git, dans un test ou dans un journal. |
| **Coût** | Les routes qui appellent le modèle demandent une connexion et sont limitées (`throttle`). | Une route publique qui appelle le modèle : n'importe qui dépense le crédit. |
| **Validation** | Chaque formulaire a sa Form Request, avec une taille maximale pour chaque texte. | Un contrôleur qui lit `$request->input()` sans règle. Une question sans longueur maximale. |

Pour le point « Secrets », ne lis pas `.env` : vérifie seulement que Git ne le suit pas, avec `git ls-files .env` (la commande ne doit rien afficher).

## Ce que tu rends

Une liste, du plus grave au moins grave. Pour chaque constat :

```text
1. [faille] app/Ai/Tools/RemoveIngredient.php, ligne 24
   Ce qui se passe : le tool supprime l'ingrédient par son numéro, sans vérifier
   à qui il appartient.
   Le scénario : Inès demande « retire l'ingrédient 12 » ; l'ingrédient 12 est
   dans le frigo d'un autre utilisateur, et il disparaît.
   La correction proposée : chercher l'ingrédient dans ceux de l'utilisateur connecté.
   Le test à écrire : le tool appelé avec l'ingrédient d'un autre ne supprime rien.
```

Chaque constat porte une étiquette : `[faille]` (quelqu'un peut lire ou modifier ce qui n'est pas à lui), `[bug]`, `[à vérifier]` (tu as un doute, dis lequel). Écris un scénario concret, avec qui fait quoi.

Si tu ne trouves rien sur un point, écris-le : « Injection SQL : rien, aucune requête brute. » Termine par ce que tu n'as pas pu relire.

Ensuite, attends. L'étudiant choisit ce qui se corrige. Chaque faille corrigée gagne un test (skill `preuve-par-exigence`).
