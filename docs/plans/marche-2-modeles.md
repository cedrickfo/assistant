# Marche 2 — Choix du modèle et réflexion (O8)

Références — [Analyse, section 4](../analyse.md) et [maquette du chat](../maquettes/CareerAssistant-maquette-chat.html).

## État actuel

Le chat gère déjà la mémoire du fil et les instructions personnelles. `StoreMessageRequest` ne valide que le texte. Le contrôleur enregistre la question dans `ask`, puis `stream` appelle OpenRouter avec le modèle fixe `ai.chat_model`. Seuls les fragments de réponse sont diffusés et seul le texte est conservé comme contenu de la réponse.

## 1. Après accord, obtenir trois échecs avant de construire

Ajouter exactement trois tests dans `tests/Feature/ChatTest.php`. Utiliser le faux fournisseur du SDK avec blocage des appels imprévus. Pour les deux envois valides, passer par le formulaire côté serveur puis consommer le flux jusqu’au bout.

1. **Modèle appelé.** Choisir Qwen, différent du modèle actuel. Capturer l’identifiant reçu par le faux fournisseur au moment de l’appel et le comparer à l’identifiant demandé. Vérifier ensuite ce même identifiant sur la réponse enregistrée.
2. **Modèle interdit.** Envoyer une question valide avec un identifiant inconnu. Attendre une erreur de validation sur `model`, sans création de question ni appel au fournisseur.
3. **Réflexion enregistrée.** Simuler deux fragments de réflexion distincts puis une réponse. Vérifier sur le message assistant relu en base que les fragments sont réunis dans l’ordre et que le contenu ne contient que la réponse. Vérifier aussi la séparation dans le flux et les données de la page rechargée.

Lancer uniquement ces trois tests avec `php artisan test --compact --filter=ChatModel tests/Feature/ChatTest.php` en incluant `ChatModel` dans leurs noms. Vérifier que chacun échoue pour le comportement attendu. Corriger tout problème de simulation avant de conclure. **Coller la sortie d’échec intégrale telle quelle dans la conversation avant toute modification applicative.**

## 2. Conserver le choix entre les deux requêtes

Définir dans `config/ai.php` la liste unique utilisée par le menu et par la validation.

| Libellé | Identifiant |
| --- | --- |
| DeepSeek V4.1 Flash | `deepseek/deepseek-v4.1-flash-1017` |
| GPT-6 Luna | `openai/gpt-6-luna` |
| Qwen 3.7 Flash | `qwen/qwen3.7-flash` |

- Préselectionner GPT-6 Luna pour conserver le choix actuel. Transmettre uniquement les identifiants et libellés à `Chat.vue`. Ajouter le menu « Modèle » au formulaire Inertia existant et afficher les erreurs en français.
- Valider dans `StoreMessageRequest` tout choix fourni contre cette liste. Utiliser le modèle actuel si le champ est absent pour préserver les envois existants.
- Ajouter deux colonnes facultatives à `messages`, `model` et `reasoning`. Conserver le choix sur la question dès `ask`. Dans `stream`, reprendre ce choix y compris lors d’une nouvelle tentative, puis enregistrer le même identifiant sur la réponse. Préserver les droits, le verrou et les anciens messages.

## 3. Séparer la réflexion du texte visible

- Vérifier comment le SDK installé transmet la réflexion fournie par OpenRouter. Distinguer les événements `ReasoningDelta` et `TextDelta`. Enregistrer la réflexion fournie avec la réponse terminée, sans la réinjecter dans l’historique envoyé au modèle.
- Diffuser des lignes JSON typées. Côté Vue, conserver les lignes incomplètes entre deux lectures et accumuler séparément les deux textes. Adapter les assertions existantes qui lisent le flux brut.
- Exposer explicitement les nouveaux champs utiles lors du rechargement. Utiliser le même rendu en direct et dans l’historique. Au-dessus de `ChatAnswer`, afficher la réflexion comme texte échappé dans un bloc natif replié « Réflexion ». Le masquer si elle est vide et respecter son ouverture pendant le flux.

## 4. Vérifications finales

- Relancer les trois tests puis les tests du chat, le formatage PHP, la compilation du frontend et `composer test`. Rapporter la sortie réelle.
- Dans le navigateur, changer de modèle entre deux questions du même fil. Ouvrir la réflexion au clavier pendant le flux, vérifier qu’elle reste ouverte et distincte de la réponse, puis recharger et la retrouver repliée. Contrôler aussi une réponse sans réflexion et un ancien fil.
