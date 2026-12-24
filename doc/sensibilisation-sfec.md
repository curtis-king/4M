# Sensibilisation à la facturation SFEC : sources du guide

> Rubrique : « Comprendre la facturation SFEC » (`resources/views/guide/_sfec.blade.php`)
> Dernière vérification des sources : 24 décembre 2026

## 1. Sources

| Information du guide | Source |
|---|---|
| Obligation pour chaque transaction, dispenses | Décret n° 2026-101 du 31 mars 2026, art. 2 et 19 |
| Affichage obligatoire, délai de 3 jours, pannes, interdiction de modifier les données | Même décret, art. 19 et 29 |
| Responsabilité des accès | Même décret, art. 32 |
| Amende de 50 000 000 FCFA | Article 34 bis de la loi sur la TVA (loi n° 47-2024, loi de finances 2025), auquel renvoie l'art. 24 du décret |
| Dépense et TVA non déductibles | Loi de finances 2025, FAQ officielle |
| Sanctions au 31 octobre 2026 et entreprises visées, y compris leurs fournisseurs | Communiqué DGID n° 1475 du 29 octobre 2026 |
| Échéances par taille d'entreprise | Page d'accueil de sfec.gouv.cg |
| Paiement non nécessaire, avoirs, pro forma, sandbox, fournisseurs | FAQ officielle : https://sfec.gouv.cg/faq |

Textes officiels : https://sfec.gouv.cg/conformite

## 2. Points à surveiller

- **Montant de l'amende :** le Journal officiel n'a pas pu être ouvert directement. Le montant et le texte
  viennent de trois publications concordantes (Deloitte Avocats, CLG, Lookuptax).
- **Fournisseurs :** la FAQ demande de rejeter les factures non certifiées, mais admet celles des fournisseurs
  qui ne sont pas encore soumis à l'obligation. Le guide retient cette distinction.
- **Avoirs :** l'application n'en émet pas. Mettre à jour le guide si cette fonction est ajoutée.
- **NIU d'une entreprise :** la FAQ le dit « pas systématiquement obligatoire », mais l'API le refuse vide
  pour une entreprise (voir `champs-clients-configurables.md`).

## 3. Mise à jour

Revoir la rubrique à chaque loi de finances ou communiqué de la DGID, puis changer la date de consultation dans
le guide et dans ce document. Écrire « la facturation SFEC ».

`doc/guide-utilisation-client-4M.pdf` reprend le guide : le régénérer après chaque modification.
