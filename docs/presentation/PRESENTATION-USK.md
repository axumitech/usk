# Présentation USK — scénario, changements, mini-guides

Données : base de démonstration (`php artisan migrate:fresh --seed --force`, environ 1 minute). En local, tous les comptes ont le mot de passe `password` ; la page de connexion les liste dans **« Comptes de démonstration »** (un clic remplit le formulaire). Le tableau complet est dans le [README](../../README.md#comptes-de-démonstration).

**Ordre de remplissage, vocabulaire (maquette, programme, niveau…) et qui publie quoi :** voir [WORKFLOW.md](WORKFLOW.md). Dans l’application, « Aide et guide » (menu du compte) ouvre le guide PDF du rôle de la personne connectée.

## 1. Le workflow en une phrase par étape

1. **Établissement** : université, facultés, départements, programmes (Licence puis Master), niveaux « L1 Droit ».
2. **Année académique** : ouverture de l’année, semestres, calendrier.
3. **Frais** : barème par niveau, mis en vigueur.
4. **Admissions** : campagne ouverte → candidature → examen des pièces → admis ou refusé (avec motif).
5. **Paiement** : l’étudiant paie ou envoie un justificatif → la comptabilité valide → l’inscription est confirmée.
6. **Enseignement** : cours de l’année, horaires, présences, travaux, notes.
7. **Résultats** : jury → décision par étudiant → publication par le doyen.
8. **Passage** : réussite → année supérieure ; échec → redoublement ; L3 réussie → M1 du Master.
9. **Documents** : cartes, attestations, vérifiables par QR code.

Règle du département : L1 et L2 = tronc commun de la faculté ; le département se choisit en L3 (réglable par l’établissement, le programme ou le niveau).

## 2. Changements, écran par écran

| Écran | Avant | Maintenant |
|---|---|---|
| Campagnes d’admission | « Modifier » ne semblait rien faire | Liste en cartes avec état (Ouverte, Programmée, Terminée, Fermée) ; Modifier ouvre un formulaire prérempli ; Ouvrir/Fermer ; Supprimer avec confirmation (refusé si des candidatures existent) ; message de réussite |
| Paiements (étudiant) | Message rouge après l’envoi d’un justificatif réussi | Message vert « Justificatif envoyé. En attente de validation par la comptabilité. » ; badges En attente (orange), Validé (vert), Rejeté (rouge) avec motif et bouton « Renvoyer un justificatif » |
| E-mails | Justificatif rejeté, inscription confirmée, résultats publiés : cloche seulement | E-mail en plus de la cloche pour ces trois moments (voir [EMAILS.md](EMAILS.md)) |
| Toutes les pages | Pas de menu de compte | Menu en haut à droite pour tous les rôles : initiales, nom, fonction, faculté ou département ; Mon profil (infos, mot de passe), Aide / Guide (PDF), Se déconnecter |
| Mon compte | — | Nouvelle page : identité, fonctions, changement de mot de passe |
| Connexion | — | Encadré repliable « Comptes de démonstration » (base de démo seulement) |
| Dossier étudiant (admin) | « Résumé financier » en texte simple | Cartes cliquables (survol, chevron, « Voir le détail ») : reste à payer, payé ; carte étudiante ; « Tronc commun » au lieu de « Non renseigné » |
| Résultats | « Comment publier » en liste | 3 cartes numérotées (couleur, icône, phrase courte) — composant réutilisable |
| Badges | Attente parfois en bleu | Vert validé, orange attente, rouge rejeté, gris brouillon/fermé |
| Formulaires de structure | Code obligatoire à inventer | Code facultatif, créé à partir du nom (« Licence en Droit » → LD), unique |
| Espace étudiant | « L3 Droit · Groupe A — L3 Droit 2026-2027 » | « L3 Droit » ; le groupe reste dans la fiche (« Groupe (classe) ») |
| Chef de département | « Aucun programme rattaché » | Programmes qui proposent son département et nombre de ses étudiants |
| Menu | Jargon | Cours de l’année, Cours par niveau (maquettes), Notes envoyées au jury, Passage en année supérieure, Inscriptions de l’année, Dossiers à compléter, Accès aux services étudiants |
| Données | 5 facultés, 262 comptes | 2 facultés, Licence + Master, comptes nommés par scénario |

Choix faits (option la plus simple) :
- **Licence et Master = deux programmes** ; le passage L3 → M1 se fait vers le Master de la même faculté.
- **Groupe** : sert à diviser une promotion nombreuse (horaires, salles). Avec un seul groupe par niveau, il n’est plus affiché à côté du niveau.
- **Toasts** : toute l’application utilise le même toast à 4 variantes (succès, info, attention, erreur), au même endroit, avec la même durée ; le rouge est réservé aux vraies erreurs. Les anciens bandeaux de réussite propres à chaque page ont été remplacés.

## 3. Scénario de présentation (15 minutes)

| Min. | Compte | Montrer |
|---|---|---|
| 0–1 | Page de connexion | L’encadré « Comptes de démonstration » : un compte par fonction |
| 1–3 | `admin@usk.test` | Menu de gauche dans l’ordre du travail ; menu de compte en haut à droite ; Établissement → programmes « Licence en Droit » puis « Master en Droit », niveaux « L1 Droit » ; règle du département en L3 |
| 3–5 | `admin@usk.test` | Admissions → Campagnes : modifier une campagne (formulaire prérempli, message vert), la fermer puis la rouvrir |
| 5–6 | `candidat.refuse@usk.test` puis `candidat.admis@usk.test` | Suivi de la candidature : refus avec motif ; admission et frais à payer |
| 6–7 | `admissions-officer.dr@usk.test` | Examiner et admettre `candidat.attente` |
| 7–9 | `etudiant.justificatif@usk.test` puis `finance-officer.dr@usk.test` | Justificatif « En attente » → la comptabilité le valide → l’étudiant voit « Validé » |
| 9–10 | `etudiant.rejete@usk.test` | Justificatif « Rejeté » avec motif ; bouton « Renvoyer un justificatif » |
| 10–11 | `etudiant.dette@usk.test` / `etudiant.paye@usk.test` | Dette contre solde à zéro |
| 11–12 | `vice-dean.dr@usk.test` | Résultats › « Maquettes et règlements » › cliquer « Licence en Droit » › encadré « Règle de passage (crédits) » : modèle 60 / 45, soumettre pour approbation |
| 12–14 | `dean.dr@usk.test` | Approuver le règlement ; les 3 étapes en cartes ; jurys publiés ; `etudiant.echec` ajourné, `etudiant.reussi` passé en M1 |
| 14–15 | `professeur.dpu@usk.test` | Cours, présences, travaux ; menu de compte et guide PDF |

## 4. Mini-guides par fonction (formation des formateurs)

Guides illustrés complets (Word et PDF, une action par page avec captures annotées) : [docs/guides](../guides/) — administrateur, super administrateur, recteur, secrétaire général académique, doyen, chargé des admissions, appariteur, agent financier, enseignant, étudiant, candidat.

**Administrateur** — Met en place l’université dans l’ordre du menu : établissement, année, frais, campagnes. Crée les comptes du personnel (Système › Comptes et fonctions). Les codes se créent seuls : laisser le champ vide. Chaque décision demande un motif court, gardé dans l’historique.

**Recteur** — Lecture seule : indicateurs de l’université par année (effectifs, résultats, encaissements par devise). Aucune saisie.

**Secrétaire général académique** — Programmes et cours par niveau, résultats et documents officiels de toute l’université. Vérifie que chaque niveau a sa maquette avant l’ouverture des cours.

**Doyen** — Sa faculté seulement. Prépare et préside les jurys, approuve les décisions, publie les résultats (Résultats › Délibérations). Signe les documents officiels.

**Chef de département** — Voit les programmes qui proposent son département (à partir de la L3 et en Master) et le nombre de ses étudiants. Pas de modification de structure.

**Chargé des admissions** — Admissions › Toutes les candidatures : ouvrir le dossier, accepter ou refuser chaque pièce, puis admettre ou refuser avec motif. Le candidat est prévenu par e-mail.

**Appariteur** — Dossiers étudiants, cartes (photo, impression, remise) et attestations. Suit les demandes des étudiants.

**Agent financier** — Finances › Justificatifs : valider ou rejeter (motif obligatoire, l’étudiant le voit). Comptes et paiements : enregistrer un versement à la caisse. Une saisie erronée s’annule, elle ne se supprime pas.

**Enseignant** — Ses cours de l’année : horaire, appel des présences, supports, travaux, correction et notes envoyées au jury.

**Étudiant / candidat** — Candidature en ligne et suivi pas à pas ; paiements et envoi du justificatif ; cours, horaire, résultats, documents ; menu de compte pour changer le mot de passe.
