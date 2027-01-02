# Marche 2 — Coût des réponses et des conversations (O9)

[Analyse, section 4](../analyse.md) · [Maquette du chat](../maquettes/CareerAssistant-maquette-chat.html)

## Point de départ

ChatController enregistre déjà le modèle et la réflexion à la fin du flux. Les jetons et les coûts manquent. Le banc d’essai de routes/console.php lit les compteurs du SDK et utilise des prix par jeton. Le laisser intact. Pour O9, utiliser des prix par million et placer le total en tête du fil comme demandé.

## 1. Prouver les deux calculs avant de construire

Après validation du plan, relever dans le catalogue public OpenRouter les tarifs des trois identifiants de config/ai.php. Multiplier les prix par jeton par 1 000 000. Dater le relevé et figer dans le premier test les deux prix vérifiés d’un modèle et le résultat calculé à la main. Aucun accès réseau pendant les tests.

1. Tester le coût de 1 000 jetons en entrée et 500 en sortie. La formule en dollars est (1 000 × prix d’entrée + 500 × prix de sortie) / 1 000 000. Exemple arithmétique avec des tarifs fictifs de 2 et 8 dollars par million, à remplacer par le relevé avant le premier lancement : 0,002000 + 0,004000 = 0,006000 $.
2. Tester la consultation d’un fil contenant deux réponses à 0,006000 $ et 0,001250 $. Attendre exactement 0,007250 $ dans les données de la page. Intercaler une question et créer une réponse dans un autre fil pour détecter un double comptage ou un mélange de conversations.

Lancer les deux tests avec php artisan test --compact --filter=ChatCostTest. Reproduire intégralement leur sortie d’échec dans la conversation avant toute migration ou modification du code applicatif. Vérifier que les deux échecs concernent bien O9.

## 2. Enregistrer et calculer côté serveur

- Ajouter dans config/ai.php une table de tarifs par identifiant à côté de chat_models. Conserver les libellés existants. Garder les prix côté serveur.
- Ajouter à messages trois entiers nullables, input_tokens, output_tokens et cost_micro_usd. Dans la transaction de fin de flux de ChatController, enregistrer avec la réponse les compteurs inputTokens et outputTokens de usage, contexte compris.
- Appliquer les deux prix du modèle de la réponse en arithmétique décimale exacte. Arrondir une seule fois au microdollar le plus proche, demi vers le haut. Conserver ce montant pour préserver le coût historique.
- Additionner les microdollars des seules réponses terminées du fil autorisé. Une question ou un flux échoué ne contribue pas au total. Pour une ancienne réponse sans données ou un tarif manquant, afficher « Coût indisponible » et qualifier le total de « Total partiel ». Un fil vide vaut 0,000000 $.

## 3. Afficher et vérifier

- Transmettre explicitement les compteurs et le coût de chaque réponse ainsi que le total du fil. Inclure le total dans le rechargement Inertia de fin de flux de Chat.vue.
- Sous chaque réponse, afficher le nom du modèle, les jetons en entrée et en sortie et le coût. En tête, afficher le total. Utiliser six décimales, une virgule et le symbole $ pour tous les montants.
- Avec le faux fournisseur du SDK, vérifier que les compteurs du flux sont enregistrés et restitués. Relancer les tests ciblés, puis composer test.
- Dans le navigateur, envoyer deux demandes avec des modèles différents. Vérifier les lignes de détail et leur somme dès la fin de chaque réponse, puis après réouverture du fil. Vérifier aussi un ancien fil sans compteurs.