---
name: preuve-par-exigence
description: Prouver chaque exigence de l'examen (O1 à O10) par un test Pest et tenir la liste des preuves. À charger quand on écrit ou relit un test, quand l'étudiant demande « est-ce que O3 est faite », « qu'est-ce qui me manque », « où en sont mes preuves », et avant de dire qu'une fonctionnalité est terminée.
---

# Une preuve par exigence

À l'examen, une exigence compte quand on peut la montrer : à l'écran, et par un test. Ton travail est d'écrire le test qui la prouve, puis de noter où il se trouve.

## Les exigences

| N° | Ce que l'assistant fait | Le test qui le prouve |
| --- | --- | --- |
| O1 | Chacun s'inscrit et ne voit que ses conversations. | La conversation d'un autre répond 403, à la lecture comme à l'écriture. |
| O2 | La réponse s'écrit en direct, mise en forme sans danger, puis elle est enregistrée. | Avec le faux fournisseur : la question et la réponse sont en base après l'appel. |
| O3 | L'assistant se souvient de la conversation, a sa personnalité, accepte les instructions de l'utilisateur. | Le faux fournisseur reçoit les messages précédents et les instructions de l'utilisateur. |
| O4 | On joint une image ou un PDF, privé, supprimé avec sa conversation. | Le fichier d'un autre répond 403. Un fichier de plus de 5 Mo est refusé. |
| O5 | La vitrine est en ligne : accueil, cookies et confidentialité, mentions légales, chat au clavier. | Les trois pages publiques répondent 200 sans connexion. Le reste se vérifie en ligne, à la main. |
| O6 | Deux tables au moins, montrées et modifiables dans des pages. | Les données d'un autre répondent 403. |
| O7 | Quatre tools au moins : lire, ajouter, modifier, supprimer. Chaque appel se voit dans le chat. | Un test par tool. Un test prouve qu'un tool ne touche que les données de l'utilisateur connecté. |
| O8 | Choix entre trois modèles au moins. La réflexion s'affiche à part, repliée. | Le modèle choisi est celui que le faux fournisseur reçoit. Un modèle hors liste est refusé. |
| O9 | Chaque message et chaque conversation affichent leur coût en dollars. | Le coût enregistré vaut les jetons entrés et sortis multipliés par leurs prix. |
| O10 | Quand l'appel au modèle échoue, l'écran le dit en français. | Le faux fournisseur lance une erreur : la page reçoit le message, pas une erreur 500. |

## Écrire un test

1. Lis le skill `testing-best-practices`, puis la partie « Testing » du skill `ai-sdk-development`.
2. Un test n'appelle jamais le vrai modèle : il utilise le faux fournisseur du SDK. Un appel réel coûte de l'argent et rend le test instable.
3. Un test prouve une seule chose, et son nom la dit en français : `it('refuse la conversation d'un autre', …)`.
4. Pour un droit, écris toujours les deux cas : le propriétaire réussit, un autre utilisateur reçoit 403.
5. Lance le test seul (`php artisan test --compact --filter=…`), puis `composer test`.
6. Un test qui échoue se lit avant de se corriger. Ne modifie pas un test pour qu'il passe : dis à l'étudiant ce que le test a trouvé.

## Tenir la liste des preuves

Après chaque test ajouté, mets à jour `docs/preuves.md` :

```text
| N° | État | Où le voir à l'écran | Le test |
| --- | --- | --- | --- |
| O1 | prouvée | /conversations | tests/Feature/ChatTest.php, « refuse la conversation d'un autre » |
| O2 | en cours | /conversations/1 | — |
```

Ce tableau sert deux fois : à l'étudiant, pour savoir ce qui lui manque, et à son rapport, dont la rubrique « Où voir chaque exigence » le reprend.

N'écris « prouvée » que si le test existe et que tu l'as vu passer dans cette session. Sinon écris « en cours », et dis ce qui manque.
