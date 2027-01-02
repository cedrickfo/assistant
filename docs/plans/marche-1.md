# Marche 1 — Chat privé avec réponse en direct

Références — [Analyse](../analyse.md), [maquette du chat](../maquettes/CareerAssistant-maquette-chat.html) et [réponses en streaming de Laravel 13](https://laravel.com/docs/13.x/responses#consuming-streamed-responses).

## 1. Arriver sur le chat

- Dans Fortify, désactiver la confirmation par e-mail, retirer le contrat MustVerifyEmail du modèle User et les contrôles de vérification devenus inutiles. Retirer les invitations à confirmer son adresse.
- Diriger l’inscription et la connexion vers /chat. Mettre à jour les liens du kit vers le Dashboard. Protéger toutes les routes du chat par authentification.
- Reprendre la colonne des conversations récentes, le bouton « Nouvelle conversation », le fil privé et la zone « Écrivez votre message… » de la maquette. Prévoir un état vide et un envoi au clavier. Laisser de côté les fichiers, les coûts, le choix du modèle et les actions métier.

## 2. Créer et protéger les conversations

- Créer les tables du projet conversations (propriétaire, titre, dates) et messages (conversation, rôle, contenu, dates et état de génération pour une question). Déduire le propriétaire des messages de leur conversation. Fixer le propriétaire et les rôles côté serveur.
- Créer une conversation vide depuis le bouton et utiliser le début de la première question comme titre. Sur le chat vide, permettre aussi au premier envoi de créer la conversation et sa question ensemble.
- Limiter la liste à l’utilisateur connecté. Appliquer les policies avec Gate::authorize() avant toute création, lecture, écriture ou génération. Vérifier également que la question demandée appartient à la conversation ouverte. Un autre utilisateur reçoit un 403 avant toute lecture de contenu, écriture ou appel au modèle.
- Transmettre à la page Inertia uniquement les champs nécessaires à la liste et au fil chronologique. Conserver les conventions du projet avec JavaScript et `<script setup>` pour la nouvelle page Vue et TypeScript pour les fichiers du kit.

## 3. Enregistrer la question puis diffuser la réponse

1. Utiliser les formulaires Inertia <Form> avec Wayfinder et des Form Requests aux erreurs françaises. Refuser les questions vides. Enregistrer la question avant tout appel à l’agent et rediriger vers la conversation avec l’identifiant temporaire de la question à traiter.
2. Après succès, ouvrir une requête POST dédiée avec useStream de @laravel/stream-vue et l’URL générée par Wayfinder. Aucun fetch manuel. Bloquer les doubles envois dans la page et faire passer atomiquement la dernière question autorisée de l’état en attente à en cours pour empêcher un second lancement.
3. Créer la classe agent CareerAssistant. Elle répond en français et en Markdown comme un conseiller de carrière professionnel, bienveillant, dynamique et motivant. Elle aide à préparer la recherche de stage ou d’emploi sans prétendre avoir effectué des actions métier.
4. Utiliser OpenRouter, déjà configuré dans config/ai.php. Y définir le modèle par défaut openai/gpt-6-luna. Envoyer à l’agent uniquement le texte de la dernière question enregistrée. L’historique sert à l’affichage. Ne pas utiliser les tables de conversation du SDK ni RemembersConversations.
5. Comme au chapitre 4.05, appeler `stream()` sur l’agent pour diffuser la réponse et enchaîner `then()` sur le flux retourné. Transmettre immédiatement à la page les fragments de texte. Une fois le flux terminé avec succès, utiliser la réponse complète fournie au rappel de `then()` pour enregistrer le Markdown une seule fois et marquer la question comme terminée dans la même transaction. Réconcilier la bulle temporaire avec le fil enregistré sans doublon. Aucun worker ni WebSocket.
6. En cas d’échec détecté, conserver la question, signaler l’échec en français et réactiver la saisie. Ne jamais enregistrer une réponse tronquée comme terminée.

## 4. Afficher le Markdown en sécurité

Afficher les questions en texte brut. Pour chaque mise à jour de la réponse et à la relecture, convertir tout le Markdown accumulé avec le HTML brut désactivé et les images neutralisées dès la conversion. Nettoyer ensuite le HTML par liste de balises et d’attributs autorisés avant insertion. Exclure scripts, gestionnaires d’événements, images, SVG et URL dangereuses. Ne jamais injecter directement un fragment du modèle.

Les trois dépendances sont validées pour l’implémentation. Utiliser `@laravel/stream-vue` pour le flux, `markdown-it` pour la conversion et DOMPurify (`dompurify`) pour le nettoyage.

## 5. Vérifier la marche

- Avec PHPUnit et le faux fournisseur du SDK exclusivement, vérifier les redirections sans confirmation, la validation, la propriété, les 403 sur lecture, envoi et flux, ainsi que l’absence d’appel interdit.
- Simuler deux échanges et vérifier la question enregistrée avant génération, le seul dernier texte envoyé, l’ordre des fragments, la réponse finale unique, le refus d’un second lancement et le cas d’un flux interrompu. Exécuter les tests ciblés puis composer test.
- Dans le navigateur, observer plusieurs fragments avant la fin, recharger le fil et comparer le contenu. Essayer deux comptes. Vérifier le formatage, les scripts et images HTML ou Markdown, y compris les balises réparties entre fragments. Contrôler aussi dans l’onglet Réseau qu’aucune image du message n’est demandée.
