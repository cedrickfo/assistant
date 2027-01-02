# Où j’en suis

La marche 2 du chapitre 4.06 est réalisée et O3 a été vérifiée dans le navigateur, y compris l’isolation entre Cedrick Test et Fotso Test. Le modèle reçoit les échanges terminés du fil dans l’ordre et les instructions personnelles du compte connecté. Le [journal du 2 janvier 2027](journal/2027-01-02.md) détaille les preuves et les limites techniques (51 tests réussis, 434 assertions, 9 tests ignorés).

## Les exigences

| Réf. | Exigence résumée | État |
| --- | --- | --- |
| O1 | Inscription, connexion et accès limité à ses propres conversations | prouvée par un test |
| O2 | Réponses en direct, Markdown sécurisé et historique | prouvée par un test |
| O3 | Personnalité de l’agent, contexte et instructions personnalisées | prouvée par un test |
| O4 | Images et PDF privés de 5 Mo maximum, supprimés avec la conversation | pas commencée |
| O5 | Accueil en ligne, mentions légales, confidentialité et chat au clavier | en cours |
| O6 | Gestion des données de carrière dans les pages | pas commencée |
| O7 | Gestion des données par l’assistant et actions visibles dans le chat | pas commencée |
| O8 | Choix entre trois modèles au moins et affichage de la réflexion disponible | pas commencée |
| O9 | Coût en dollars par message et par conversation | pas commencée |
| O10 | Messages d’erreur de l’IA en français | en cours |

## Prochaine action

1. Vérifier dans le navigateur qu’après une interruption ou une limitation 429, une nouvelle question conserve les échanges terminés et ignore la question abandonnée.
2. Attendre les consignes de l’étudiant avant de commencer la demande 2.
