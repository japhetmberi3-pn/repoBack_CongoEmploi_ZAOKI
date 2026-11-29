# Dossier de conception — ZAOKI (backend)

Dossier Merise et UML du backend V1, établi à partir du cahier des charges backend v1.0 et de la base réellement en place. Les diagrammes sont écrits en [Mermaid](https://mermaid.js.org) : ils s'affichent sur GitHub et GitLab, et dans VS Code avec l'extension « Markdown Preview Mermaid Support ».

| Document | Contenu |
| --- | --- |
| [01 — Règles de gestion](01-regles-de-gestion.md) | 32 règles de gestion reliées au cahier des charges, au rapport de mise à jour ZAOKI et au code ; dictionnaire des données |
| [02 — MCD (Merise)](02-merise-mcd.md) | Entités, associations, cardinalités (min,max) |
| [03 — MLD (Merise)](03-merise-mld.md) | Schéma relationnel : clés primaires et étrangères (généré) |
| [04 — MPD (Merise)](04-merise-mpd.md) | Types MySQL, index, contraintes, règles de suppression (généré) |
| [05 — Cas d'utilisation (UML)](05-uml-cas-utilisation.md) | Acteurs et fonctionnalités |
| [06 — Classes (UML)](06-uml-classes.md) | Modèles du domaine et services métier |
| [07 — États-transitions (UML)](07-uml-etats.md) | Cycles de vie : offre, candidature, entretien, entreprise, justificatif, signalement, abonnement, facture |
| [08 — Séquences (UML)](08-uml-sequences.md) | Postuler, publier une offre, vérifier une entreprise, tâches automatiques |

## Garder le dossier à jour

Le MLD et le MPD sont générés depuis la base locale. Après chaque nouvelle migration :

```bash
php artisan migrate
php docs/conception/generer-schema.php
```

Le script lit la base `congo_emploi` sur `127.0.0.1:3307` (MySQL de XAMPP, utilisateur `root`). Une nouvelle table doit être rangée dans un groupe en haut du script, sinon il s'arrête en la signalant. Les autres documents se mettent à jour à la main.
