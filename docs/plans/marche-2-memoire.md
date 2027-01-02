# Marche 2 — Mémoire et instructions personnelles (O3)

Références — [Analyse, sections 4 et 5](../analyse.md) et [maquette du chat](../maquettes/CareerAssistant-maquette-chat.html).

Le chat privé enregistre déjà les échanges. Dans `ChatController::stream`, seul le texte de la question courante part vers le modèle. La consigne de `CareerAssistant` indique même que l’agent ne voit aucun échange précédent.

L’historique appartient à une conversation. Les instructions appartiennent au compte et s’appliquent dès la question suivante dans tous ses fils, anciens et nouveaux.

## 1. Après validation du plan, prouver les deux manques

Ajouter d’abord exactement deux tests PHPUnit dans `tests/Feature/ChatTest.php`. Utiliser le faux fournisseur de `CareerAssistant`, bloquer les appels imprévus et consommer les flux comme dans les tests existants. Capturer les données au moment de chaque appel, avant l’enregistrement de la réponse.

1. **Mémoire.** Envoyer « Je vise un stage chez Digital Solutions. » et faire répondre le faux modèle « Quel poste visez-vous ? ». Envoyer ensuite « Développeur web. Quelle entreprise ai-je citée ? ». Vérifier que le premier historique est vide et que le second contient exactement la première question puis sa réponse, avec leurs rôles et textes. Placer un échange témoin dans un autre fil pour détecter un mélange. La deuxième question doit apparaître une seule fois, comme demande courante.
2. **Instructions privées.** Donner à deux comptes des préférences distinctes. Avant la migration, les porter en mémoire sur les utilisateurs authentifiés du test pour pouvoir atteindre le faux modèle. Interroger deux fils du premier compte puis un du second. Vérifier à chaque appel que la consigne conserve la personnalité permanente, contient la préférence du compte actif et exclut celle de l’autre.

Lancer les deux tests seuls. Vérifier que les échecs portent sur le contexte et la consigne reçus. Corriger tout problème de montage du test avant de conclure. **Communiquer la sortie d’échec intégrale, telle quelle, avant toute modification du code applicatif.**

## 2. Transmettre le contexte du fil autorisé

- Conserver les contrôles de propriété par policy et `Gate::authorize()`, le verrou, la diffusion en direct et la sauvegarde existante.
- Construire un agent par demande. Alimenter son historique via `Conversational` à partir des messages du projet dans la seule conversation autorisée, par identifiant croissant et strictement avant la question courante. Conserver les rôles utilisateur et assistant. Ne pas dupliquer la question lors d’une reprise ni inventer de réponse après un échec.
- Retirer de la consigne la négation de l’accès aux échanges du fil. Conserver le ton, le français, le vouvoiement et les limites sur les dossiers et les actions métier.

## 3. Enregistrer et appliquer les instructions

- Ajouter un champ facultatif `custom_instructions` sur `users`. Lire sa valeur à chaque demande sur le compte connecté. Ajouter le texte non vide dans une section distincte après la consigne permanente. Un champ vidé rétablit la consigne seule.
- Ajouter « Mes instructions » au menu du chat et créer la page Vue en JavaScript à l’adresse `/mes-instructions`. Préremplir une zone de texte avec la seule valeur utile. Utiliser le composant Inertia `<Form>` avec Wayfinder, indiquer la limite de 500 caractères et afficher les erreurs en français.
- Protéger la lecture et la mise à jour par authentification, policy et `Gate::authorize()` avec refus 403. Déduire le compte de la session, sans accepter d’identifiant cible. Valider côté serveur par Form Request, y compris la limite de 500 caractères. Ne pas partager le texte dans les données Inertia globales.

## 4. Vérifier O3

- Rejouer les deux preuves avec les préférences persistées. Couvrir aussi la relecture, les limites de 500 caractères acceptés et 501 refusés, l’effacement et l’isolation des comptes. Exécuter les tests ciblés, Pint puis `composer test`.
- Dans le navigateur, reprendre l’exemple de Digital Solutions après rechargement. Vérifier que la réponse nomme l’entreprise. Le faux modèle prouve ce qui est transmis, la réponse réelle se vérifie dans le chat.
- Enregistrer « Répondez en deux puces », essayer un fil existant puis un nouveau. Vérifier que le nouveau fil ignore l’entreprise, que le deuxième compte ne voit ni ne reprend la préférence et que l’effacement persiste après rechargement.

## Amélioration future — Taille de l’historique

Chaque question transmet tous les messages précédents du fil dont le statut est `completed`, sans limite de taille. Sur un fil très long, le coût augmente et la demande peut dépasser la capacité de contexte du modèle. Une prochaine étape pourra évaluer comment maîtriser cette taille tout en conservant le contexte utile. La marche 2 ne tronque aucun échange terminé.
