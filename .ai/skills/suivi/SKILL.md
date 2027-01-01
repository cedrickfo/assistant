---
name: suivi
description: Tenir l'état du projet dans le dépôt pour reprendre le travail d'une session à l'autre. À charger au début de chaque session, quand l'étudiant demande « où j'en suis », « reprends », « on continue », « note ça », et à la fin d'une tâche ou d'une session.
---

# Suivi : l'état du projet vit dans le dépôt

Une session d'agent oublie tout quand elle se ferme. Ce qui est écrit dans le dépôt reste. Le but : qu'une nouvelle session reprenne le travail en lisant deux fichiers.

## Les fichiers

```text
docs/
├── ETAT.md              où en est le projet, la prochaine action
├── journal/             un fichier par jour : AAAA-MM-JJ.md
└── plans/               un plan par fonctionnalité, écrit avant le code
```

## Au début d'une session

1. Lis `docs/ETAT.md`, puis le dernier fichier de `docs/journal/`.
2. Dis à l'étudiant, en trois lignes : où en est le projet, ce qui était en cours, la prochaine action prévue.
3. Demande-lui s'il continue par là.

Si `docs/ETAT.md` n'existe pas, crée-le avec l'étudiant : pose-lui deux questions (où en est-il, que veut-il faire aujourd'hui), puis écris le fichier.

## `docs/ETAT.md`

Trente lignes au plus, trois parties :

- **Où j'en suis** : trois phrases.
- **Les exigences** : un tableau de O1 à O10, une ligne par exigence, avec pour chacune « pas commencée », « en cours » ou « prouvée par un test ». Le détail des preuves est dans `docs/preuves.md` (skill `preuve-par-exigence`).
- **Prochaine action** : une liste numérotée que quelqu'un peut suivre sans rien savoir de la session.

Ce fichier se réécrit, il ne s'allonge pas. Ce qui est fini en sort : le journal en garde la trace.

## Le journal du jour

Quatre parties : **Fait**, **Décisions**, **Problèmes et solutions**, **À reprendre**.

- Dans **Décisions**, écris ce que l'étudiant a tranché et pourquoi, avec ses mots.
- Dans **Problèmes et solutions**, écris chaque erreur rencontrée, sa cause et ce qui l'a réglée.
- Complète le fichier du jour s'il existe. Ne réécris pas ce qui y est déjà.

## À la fin d'une tâche

1. Mets à jour `docs/ETAT.md` et le journal du jour.
2. Rappelle à l'étudiant ce qu'il doit vérifier lui-même avant le commit.
3. Ne fais le commit que s'il le demande.

N'écris dans ces fichiers aucun secret : ni clé, ni jeton, ni mot de passe.
