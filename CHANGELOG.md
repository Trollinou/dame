# Changelog

## [Unreleased]

### Alignement des Identités & Saison Active (`API\REST\Identities`, `src/types/api/adherent.ts`)
- **Drapeau `is_active_season` & Dédoublonnage (`Identities.php`, `adherent.ts`)** :
  - Ajout du champ booléen `is_active_season` sur `MemberIdentity` et `AssociatedMember` (calculé via `Season_Service::get_valid_membership_season_ids()`, en laissant `already_registered` dédié à la réinscription).
  - Suppression de l'identité virtuelle `wp_virtual` pour les comptes privilégiés disposant déjà d'une fiche adhérent personnelle active, et suppression de `rep_*` pour les parents disposant de leur propre fiche adhérent (enfants et pré-inscriptions en attente rattachés en `associated_members`).
  - Exposition dédupliquée des enfants liés par `_dame_legal_rep_1/2_email` en profils `member_{id}` sélectionnables (y compris sans email personnel), avec mise à jour de `README.md` et `docs/spec-dame-offline-season-contract.md`.

### Contrat Saison & Adhérents Actifs Hors-Ligne (ROI / EEA)
- **Repository & Cache Objet Versionné (`Repositories\MemberRepository`)** :
  - Ajout de `get_active_member_ids_by_seasons()`, `get_active_members_groups_map()`, `is_member_active_in_seasons()` et `bump_active_members_cache_version()`.
  - Requêtes SQL préparées (`$wpdb->prepare`) en `O(1)` sans requêtes N+1, projection RGPD stricte `{id, name, slug}` sans aucune donnée personnelle, et cache objet versionné dans le groupe `dame_members` (TTL `1800` s).
- **Contrat Public Inter-Plugin (`Services\Offline_Season_Contract`, initialisé dans `Core\Plugin`)** :
  - Exposition des 4 filtres WordPress publics (`dame_current_season_info`, `dame_active_member_ids`, `dame_active_members_with_groups`, `dame_is_member_active`) s'appuyant sur la fenêtre de chevauchement `07-01` → `09-30` de `Season_Service`, sans couplage de classes PHP côté `ROI`.
  - Invalidation déterministe du cache sur mutations d'adhérents (`save_post_adherent` hors autosave/révision, `deleted_post`, `transition_post_status`), relations taxonomiques (`set_object_terms`, `deleted_term_relationships` sur `dame_saison_adhesion` et `dame_group`), termes de groupe (`edited_dame_group`, `delete_dame_group`) et option `dame_current_season_tag_id`.
- **Tests Unitaires TDD (`tests/Unit/`)** :
  - Ajout de `MemberRepositoryTest` et `OfflineSeasonContractTest` couvrant les scénarios T1 à T5 (14 tests, 66 assertions).

## [5.9.0] - 2026-11-22

### Synchronisation Saisonnière des Rôles PWA & Règle FFE au 30 Septembre
- **Service Centralisé de Synchronisation (`Services\Membership_Role_Sync`)** :
  - Promotion et rétrogradation automatiques du rôle WordPress (`membre` ↔ `subscriber`) en fonction des adhésions actives (`dame_saison_adhesion`) sur les saisons valides retournées par `Season_Service::get_valid_membership_season_ids()`.
  - **Temps réel** : écoute des hooks `set_object_terms` (`dame_saison_adhesion` sur `adherent`) ainsi que `added_post_meta` / `updated_post_meta` sur les e-mails (`_dame_email`, `_dame_legal_rep_1_email`, `_dame_legal_rep_2_email`).
  - **Gestion multi-adhérents & sécurité** : conserve le statut `membre` d'un parent/responsable légal tant qu'au moins une fiche `adherent` rattachée est active ; ne modifie jamais les rôles privilégiés (`administrator`, `editor`, `staff`, `entraineur`) ni les comptes non vérifiés (`_dame_is_verified !== '1'`).
- **Tâche Cron Quotidienne (`Core\Cron`)** :
  - Ajout de l'événement quotidien `dame_membership_role_sync_event` (exécuté à `03:00` heure locale) pour assurer la bascule automatique le **1er octobre** sans coupure manuelle.
- **Inscription REST (`API\REST\Registration`)** :
  - À la validation du lien e-mail, le passage en `membre` est conditionné à l'existence d'une adhésion active ; à défaut, l'utilisateur reste `subscriber` vérifié et sera promu automatiquement lors de l'activation de sa licence.
- **Administration (`Admin\Settings\Tabs\Saisons`)** :
  - Ajout du bouton « Synchroniser les rôles Membre / Abonné » permettant un recalcul manuel immédiat avec bilan chiffré.
- **Alignement FFE au 30 Septembre (`Services\Season_Service`, `Services\Birthday`)** :
  - Ajustement de la fenêtre de chevauchement annuelle du **1er juillet au 30 septembre** (`07-01` → `09-30`) et de la date d'expiration au **30 septembre 23:59:59** (impactant également les endpoints `/dame/v1/birthdays/today` et `/dame/v1/birthdays/upcoming`).

## [5.8.11] - 2026-11-11

### Filtre & Visibilité des Refus Mailing Adhérents
- **Filtre de Consentement Mailing (`Admin\Columns\Adherent`)** :
  - **Menu déroulant dédié** dans la barre de filtrage native de la liste des adhérents (`edit.php?post_type=adherent`) avec 3 options :
    - *Tous les consentements mailing* (par défaut).
    - *Avec refus mailing* : sélectionne les adhérents ayant au moins une adresse e-mail renseignée et marquée en refus (soit l'adhérent lui-même, soit le représentant légal 1, soit le représentant légal 2).
    - *Sans refus mailing* : exclut strictement tous les adhérents ayant au moins un refus effectif (conserve tous les autres, y compris ceux sans e-mail).
  - **Sous-requête `EXISTS` optimisée (`posts_where`)** :
    - Évalue conjointement la présence d'une adresse e-mail non vide et le flag de refus pour l'adhérent (`_dame_email` / `_dame_email_refuses_comms`) et ses représentants légaux (`_dame_legal_rep_{1,2}_email` / `_dame_legal_rep_{1,2}_email_refuses_comms`).
    - Compatible avec la pagination et combinable sans conflit avec les autres filtres (groupe, saison, civilité, catégorie d'âge, recherche).
- **Indicateurs Visuels dans la Colonne Email (`Admin\Columns\Adherent`, `src/scss/admin/_reports.scss`)** :
  - Conservation de l'adresse principale de l'adhérent (ou tiret `—` si absente).
  - Badges d'état stylisés (`.dame-status-badge--refused`) avec infobulle contextuelle :
    - `Refus mailing` si l'e-mail de l'adhérent est en refus.
    - `Refus rep. légal` si un représentant légal est en refus.
    - `Refus mailing & rep.` si les deux types sont en refus.

## [5.8.10] - 2026-11-07

### Billetterie HelloAsso, Synchronisation & Résolution Mailing
- **Colonne Email Dédiée & Repli Payeur (`Admin\Pages\Ticketing`, `src/js/admin-ticketing.ts`)** :
  - **Nouvelle colonne « Email »** dans le tableau d'administration des participants d'une campagne HelloAsso (`#dame-ticketing-table`).
  - **Affichage intelligent avec repli** : affiche l'e-mail du participant en lien `mailto:`, ou à défaut l'e-mail du payeur accompagné de la mention explicite `(Payeur : Nom Prénom)`, ou un tiret `—` si aucun e-mail n'est renseigné.
  - **Tri en direct** : colonne triable (`th.sortable[data-sort="email"]`) avec indicateur directionnel ▲/▼.
  - **Recherche instantanée enrichie** : inclusion des e-mails (participant et payeur) et du nom du payeur dans l'index de recherche rapide.
  - **Création de fiches contacts externes** : repli automatique vers l'e-mail du payeur si le participant externe n'a pas d'adresse propre.
- **Récupération des E-mails & Pagination API v5 (`Services\HelloAsso\WebhookProcessor`, `Services\HelloAsso\Synchronizer`)** :
  - **Détection des coordonnées payeur par article** : extraction de l'objet `$raw_item['payer']` renvoyé par l'endpoint `/items` d'HelloAsso (au lieu d'attendre uniquement un objet global de commande), permettant d'alimenter correctement `payer_email` en BDD et d'attribuer un e-mail de repli aux participants qui n'en ont pas.
  - **Gestion de la pagination par curseur (`continuationToken`)** : implémentation de l'exclusion mutuelle stricte entre `continuationToken` et `pageIndex` dans `sync_campaign_items()`. L'envoi combiné de ces deux paramètres provoquait un rejet `400 Bad Request` par l'API HelloAsso dès la page 2, bloquant la synchronisation à 100 inscrits. La pagination par curseur permet désormais de récupérer 100% des participants des campagnes de plus de 100 inscrits (ex: 157 inscrits).
  - **Filtrage des dons & pourboires annexes** : exclusion des lignes de type `Donation`, `Contribution`, `Bonus`, `Option` ou `Product` sur les formulaires d'événements/adhésions, évitant la création de faux participants fantômes (ex: contribution de fonctionnement HelloAsso ou don facultatif de 4 € avec nom du payeur et tarif par défaut « Standard »). Nettoyage automatique en BDD (`delete_item_by_ha_id`) des lignes de don/pourboire antérieures lors de la synchronisation.
- **Dédoublonnage & Métadonnées Mailing (`Admin\Pages\Mailing\RecipientResolver`)** :
  - Évite les libellés en doublon dans la prévisualisation des destinataires lorsque l'e-mail du participant et celui du payeur sont identiques.
  - Attribution des prénom et nom réels du payeur lors de la personnalisation des messages qui lui sont adressés.

## [5.8.9] - 2026-11-07

### Mailing, Renvoi de Messages & Filtres Destinataires
- **Réinitialisation Complète & Invalidation du Cache (`Admin\Actions\Message::handle_reset`)** :
  - Purge intégrale et déterministe de tous les marqueurs de réception `_dame_message_received` et dates d'envoi `_dame_message_{id}_sent_at` sur chaque adhérent et contact précédemment ciblé.
  - Invalidation immédiate du cache WordPress postmeta (`clean_post_cache`, `wp_cache_delete`) pour empêcher la persistance en mémoire des anciens marqueurs lors d'un réenvoi.
  - Réinitialisation complète des enregistrements de suivi SQL dans `{$wpdb->prefix}dame_message_opens` et remise à zéro de tous les critères enregistrés (`_dame_ha_method`, `_dame_recipient_ha_campaigns`, `_dame_manual_ha_items`, priorité, auteur).
- **Choix du Mode d'Envoi pour les Messages Déjà Expédiés (`Admin\Pages\Mailing\Processor`, `Admin\Pages\Mailing\FormRenderer`, `src/js/admin-mailing.ts`)** :
  - **Sélecteur de mode d'envoi dédié** affiché dynamiquement dès la sélection d'un message ayant le statut `sent` :
    - 🔘 **Envoi incrémental** *(par défaut)* : filtre automatiquement les destinataires pour n'expédier qu'aux nouveaux contacts / adhérents n'ayant pas encore reçu le message.
    - 🔘 **Renvoi complet / Rappel** : expédie le message à 100% de la sélection actuelle (adhérents, contacts, participants HelloAsso), y compris à ceux l'ayant déjà reçu lors d'une campagne précédente.
  - **Sécurité anti-erreur** : affichage d'une boîte de dialogue de confirmation native lors de la validation du formulaire si le mode *« Renvoi complet / Rappel »* est sélectionné, évitant tout renvoi massif involontaire.
- **Résolution Déterministe des Destinataires (`Admin\Pages\Mailing\RecipientResolver`)** :
  - Dans `filter_already_received` et `filter_already_sent_emails` : court-circuit immédiat si la table de suivi `dame_message_opens` ne contient aucun enregistrement pour le message (message neuf ou réinitialisé), garantissant qu'aucun reliquat de métadonnée orpheline ne bloque l'envoi.
  - Prévention des doublons de métadonnées `_dame_message_received` lors des renvois multiples.
  - Conformité stricte du filtrage géographique des contacts : lorsque des départements sont sélectionnés, la requête SQL cible exclusivement `_dame_contact_department IN (...)` avec tolérance sur le format (`01` / `1`) et n'applique aucune clause d'élargissement régional `OR _dame_contact_region`, respectant fidèlement les départements décochés par l'utilisateur.

## [5.8.8] - 2026-11-05

### Association Événements Agenda ⟷ Appels à Bénévoles
- **Administration & Liaison Bidirectionnelle (`Metaboxes\Agenda\BenevolatMetabox`, `Metaboxes\Benevolat\Manager`, `CPT\Agenda`, `CPT\Benevolat`)** :
  - **Nouvelle métabox sur l'Agenda (`Appel à bénévoles associé`)** : permet d'associer un appel à bénévoles à un événement d'agenda, affiche le nombre d'inscrits, les créneaux configurés et des boutons d'accès rapide (*Modifier l'appel ↗*, *Voir la page publique ↗*).
  - **Métabox miroir latérale sur le Bénévolat (`Événement Agenda associé`)** : permet de sélectionner un événement d'agenda avec rappel des dates et lieux.
  - **Synchronisation bidirectionnelle atomique** entre `_dame_linked_benevolat_id` (sur `dame_agenda`) et `_dame_linked_agenda_id` (sur `benevolat`), avec nettoyage déterministe lors des désaccouplements.
- **Expérience Front-Office pour les Adhérents (`CPT\Agenda`, `CPT\Benevolat`, `Shortcodes\Agenda`, `public-agenda.ts`, SCSS)** :
  - **Page d'événement (`is_singular('dame_agenda')`)** : encadré d'appel à bénévoles avec message explicatif et bouton direct `🤝 Participer comme bénévole →` redirigeant vers le formulaire d'inscription.
  - **Liste d'événements (`[dame_liste_agenda]`)** : badge interactif `🤝 Appel à bénévoles`.
  - **Calendrier interactif (`[dame_agenda]`)** : intégration dans la réponse AJAX `get_events_ajax()` et affichage de la mention dans le tooltip au survol d'un événement.
  - **Page de bénévolat (`is_singular('benevolat')`)** : bannière rappelant l'événement d'agenda associé avec lien de retour, suppression du doublon de description et masquage du sous-titre redondant avec le titre de page.
- **API REST & Contrats PWA (`API\REST\Post_Meta`, `src/types/api/`, `docs/PWA_AGENDA_BENEVOLAT_INTEGRATION.md`)** :
  - Exposition des post meta `_dame_linked_benevolat_id` et `_dame_linked_agenda_id` avec `show_in_rest => true`.
  - Champ personnalisé calculé `linked_benevolat` (`id`, `title`, `slug`, `url`, `is_active`) sur `/wp/v2/agenda`.
  - Champ personnalisé calculé `linked_agenda` (`id`, `title`, `start_date`, `end_date`, `location`, `url`) sur `/wp/v2/benevolats`.
  - Interfaces TypeScript strictes et document de conception technique TDD complet pour l'application mobile / PWA du club.


## [5.8.7] - 2026-11-04

### Appels à Bénévoles (`benevolat`)
- **Publication & Synchronisation Automatique dans le Flux d'Articles (`Services\BenevolatArticleSync`, `Metaboxes\Benevolat\Manager`, `Admin\Settings\Tabs\Benevolat`)** :
  - **Génération automatique d'un article WordPress standard (`post`)** lors de la création ou mise à jour d'un appel à bénévoles, éliminant la tâche manuelle de copier/coller le shortcode.
  - **Nouvel onglet Réglages globaux (`Options DAME > Bénévolat`)** :
    - Activation/désactivation par défaut de l'auto-publication (`benevolat_auto_publish`).
    - Choix de la catégorie d'articles WordPress par défaut (`benevolat_default_category`).
    - Sélection d'une image de mise en avant par défaut via la médiathèque WordPress `wp.media` (`benevolat_default_thumbnail_id`), avec script dédié `src/js/admin-benevolat-settings.ts`.
  - **Métabox latérale dédiée sur chaque appel (`Flux d'actualités & Article lié`)** :
    - Option de publication par appel et sélection d'une catégorie spécifique.
    - Liens directs et badges de statut vers l'article lié (*« Voir l'article en ligne »*, *« Modifier l'article »*).
  - **Slug sémantique & Contenu épuré** :
    - Reprise stricte du slug textuel de l'appel pour l'article (ex: `/appel-a-benevoles-chaussin/`).
    - Contenu de l'article restreint au seul shortcode `[dame_benevolat]` pour éviter tout dédoublement du texte de description.
  - **Support d'image native & Affichage Single direct (`CPT\Benevolat`)** :
    - Ajout du support `'thumbnail'` au CPT `benevolat` pour définir une couverture spécifique par événement (avec repli sur l'image par défaut des réglages si omise).
    - Filtre `the_content` automatique sur `is_singular('benevolat')` pour afficher le formulaire de vote directement sur la vue détaillée.
    - Synchronisation automatique du cycle de vie (mise à la corbeille, restauration et suppression définitive de l'article lié).
  - **Colonne d'administration (`Admin\ListTables\Benevolat`)** : Ajout d'une colonne *« Article lié »* permettant d'accéder à l'article en 1 clic.
  - **Shortcode étendu (`Shortcodes\Benevolat`)** : Prise en charge combinée des attributs `slug` et `id` pour une identification instantanée et pérenne de l'appel.

## [5.8.6] - 2026-11-04

### Appels à Bénévoles (`benevolat`)
- **Gestion du Nombre de Bénévoles Souhaités par Créneau (`needed`)** :
  - **Configuration Admin (`Metaboxes\Benevolat\Manager`, `admin-benevolat.ts`)** : Ajout d'un champ numérique optionnel *« Bénévoles souhaités »* sur chaque plage horaire, avec synchronisation dynamique du DOM et ré-indexation automatique.
  - **Tableau Récapitulatif Admin** : Affichage d'un indicateur de complétion visuel (`X inscrit(s) / Y souhaité(s)`) avec différenciation colorimétrique selon que le besoin est comblé ou non.
  - **Formulaire & Shortcode Public (`Shortcodes\Benevolat`)** : Affichage transparent du besoin pour les volontaires (`(X inscrit(s) / Y souhaité(s))`), sans blocage ni quota restrictif d'inscription.
  - **Repository & Optimisation SQL (`BenevolatRepository`)** : Ajout de la méthode `get_choice_counts()` pour extraire directement le décompte des participants par créneau (`choice_key => count`) via une requête groupée unique.
  - **API REST WordPress & PWA (`API\REST\Post_Meta`, `API\REST\Benevolat`, `types/api/benevolat.ts`)** :
    - Exposition de `needed` dans le schéma REST et dans `dame_benevolat_data`.
    - Exposition du champ calculé `dame_benevolat_counts` sur le CPT `benevolat` (`/wp/v2/benevolats`).
    - Enregistrement du nouvel endpoint public `GET /dame/v1/benevolats/{id}/stats` calculant l'état d'avancement détaillé de chaque tranche horaire (`choice_key`, `date`, `start`, `end`, `needed`, `registered_count`, `is_fulfilled`).
    - Mise à jour des contrats TypeScript (`BenevolatTimeSlot`, `Benevolat`, `BenevolatSlotStat`, `BenevolatStatsResponse`).

## [5.8.5] - 2026-10-29

### Intégration HelloAsso dans le Mailing & Refonte UX de l'Écran d'Envoi
- **Règles Booléennes Précises pour le Ciblage des Adhérents (`RecipientResolver`, `Utils`)** :
  - Implémentation stricte de la formule `Sexe AND ( Groupe Permanent OR (Saisons AND Groupe Saisonnier) )`.
  - Condition préalable obligatoire d'au moins une saison ou un groupe permanent sélectionné.
  - Ciblage de l'ensemble de la saison lorsqu'aucun groupe saisonnier n'est spécifié.
  - Neutralisation de la branche saisonnière si un groupe saisonnier est sélectionné sans saison.
- **Filtrage Géographique Strict des Contacts & Sélecteur Régional Tri-State (`RecipientResolver`, TypeScript)** :
  - Filtrage géographique des contacts basé strictement sur les départements explicitement cochés (`_dame_contact_department IN (...)`), supprimant la fuite d'e-mails vers des contacts de départements décochés d'une même région.
  - Comportement tri-state (`indeterminate`) pour les cases à cocher de régions : cochée si tous les départements sont sélectionnés, indéterminée (`[-]`) si une partie seulement est cochée, décochée si aucun ne l'est.
  - Prérequis obligatoire d'au moins une catégorie de contact (`dame_contact_type`) pour tout ciblage par critères.
  - Réorganisation dynamique de la liste (éléments cochés et indéterminés remontés en tête) et mise à jour synchronisée des compteurs et du pré-cochage en sélection manuelle.
- **Union des Destinataires & Ciblage des Inscrits HelloAsso (`DAME\Admin\Pages\Mailing\RecipientResolver`, `DAME\Repositories\TicketingRepository`)** :
  - Intégration des participants et payeurs HelloAsso comme 3ᵉ source de destinataires aux côtés des Adhérents et des Contacts.
  - Double mode de sélection : par campagnes d'événements (mode critères) ou sélection individuelle par inscrit (mode manuel) avec pré-cochage synchronisé.
  - Double adressage systématique : routage vers l'e-mail du participant et vers l'e-mail du payeur.
  - Inclusion automatique des représentants légaux 1 et 2 (`_dame_legal_rep_1_email`, `_dame_legal_rep_2_email`) pour tout participant HelloAsso réconcilié avec un adhérent mineur (< 18 ans).
- **Dédoublonnage Intelligent Conditionné par les Balises de Personnalisation** :
  - Détection automatique des balises (`[NOM]`, `[PRENOM]`, `[AGE]`, `[CIVILITE]`).
  - En présence de balises : conservation d'un envoi distinct par participant pour qu'un responsable légal ayant inscrit plusieurs enfants reçoive un e-mail personnalisé pour chacun.
  - En l'absence de balises : dédoublonnage strict par adresse e-mail pour éviter les doublons génériques.
  - Attribution systématique de `[NOM]` et `[PRENOM]` au nom du participant inscrit.
- **Refonte Ergonomique & Optimisation UX de la Page d'Envoi (`FormRenderer`, SCSS, TypeScript)** :
  - Répartition visuelle responsive équilibrée : 25% Adhérents, 50% Contacts, 25% HelloAsso.
  - Grille compacte 2×2 pour les réglages supérieurs : Ligne 1 (Message + Pièce jointe) et Ligne 2 (Priorité d'envoi + Date programmée), divisant la hauteur par deux tout en conservant 100% des textes d'aide explicatifs.
  - Barre d'action sticky dockée en bas d'écran avec rappel dynamique du message sélectionné et de sa priorité, gardant le bouton « Envoyer le message » toujours accessible sans défilement.
- **Couverture de Tests & Assurance Qualité** :
  - Ajout des tests unitaires `tests/Unit/MailingRecipientPersonalizationTest.php`.
  - Conformité stricte PHPStan Level 7, PHPCS/WPCS et ESLint.

## [5.8.4] - 2026-10-29

### Ergonomie de l'Administration & Refonte du Menu DAME
- **Simplification Majeure du Menu Latéral (Réduction de 17 à 11 Entrées Déterministes)** :
  - Raccourcissement des libellés (suppression des préfixes redondants *« Tous les / Toutes les »*) tenant désormais sur une seule ligne.
  - Renommage de l'entrée *« Billetterie »* en *« HelloAsso »*.
  - Réorganisation ordonnée et logique : *Tableau de bord*, *Préinscriptions*, *Adhérents*, *Contacts*, *Évènements*, *HelloAsso*, *Appels à bénévoles*, *Messages*, *Catégories & Flux*, *Imports & Sauvegardes*, *Réglages*.
  - Permissions et capacités étanches : accès à *Catégories & Flux* pour les rôles Éditeur et Administrateur (`manage_categories`), et réservation stricte des *Imports & Sauvegardes* et *Réglages* aux Administrateurs (`manage_options`).
- **Hubs Horizontaux par Onglets (« Catégories & Flux » et « Imports & Sauvegardes »)** :
  - **Catégories & Flux** : regroupement de 5 écrans sous une barre d'onglets unifiée (`nav-tab-wrapper`) : *Groupes d'Adhérents*, *Groupes de Contacts*, *Groupes d'Évènements*, *Saisons d'adhésion* et *Flux d'agenda (iCal)*, avec préservation de l'entrée active en surbrillance.
  - **Imports & Sauvegardes** : centralisation des outils d'importation CSV/FFE et des sauvegardes/restaurations sous 2 onglets horizontaux clairs.
- **Fluidification du Workflow d'Envoi de Messages** :
  - Intégration directe de l'envoi depuis la liste des messages sans entrée redondante dans le menu latéral.
  - Bouton d'action **« Envoyer un message »** en haut de page à côté de *« Ajouter un nouveau message »*.
  - Ajout d'une colonne dédiée **« Actions »** avec bouton bleu WordPress **« Envoyer »** pour chaque message publié.
  - Action rapide au survol sous le titre repositionnée en tête des actions de ligne.
  - Pré-sélection automatique du message cible dans le formulaire d'envoi (`admin.php?page=dame-mailing&message_id=XX`) et bouton de retour rapide vers la liste des messages.
  - Conservation sécurisée des sous-pages dans le tableau `$submenu` pour garantir l'autorisation d'accès native WordPress (`user_can_access_admin_page`).
- **Harmonisation de la Barre d'Outils Supérieure (Toolbar)** :
  - Alignement strict du menu DAME de l'Admin Bar pour refléter fidèlement les items 2 à 8 du menu principal (*Préinscriptions*, *Adhérents*, *Contacts*, *Évènements*, *HelloAsso*, *Appels à bénévoles*, *Messages*).
  - Épuration des actions obsolètes pour une barre d'outils plus légère.

## [5.8.3] - 2026-10-29

### HelloAsso & Normalisation des Dates (Fuseaux Horaires)
- **Normalisation Robuste des Dates ISO 8601 (`DAME\Core\Utils::normalize_iso_datetime`)** :
  - Correction du décalage de date induit par la conversion UTC stricte (`gmdate`) des dates d'événements HelloAsso (ex: `2026-05-08T00:00:00+02:00` qui basculait au 7 mai à 22:00:00 UTC).
  - Prise en compte rigoureuse du décalage horaire source (`+02:00`, `+01:00`, `Z`) converti dans le fuseau horaire officiel du site WordPress (`wp_timezone()`, Europe/Paris).
  - Préservation du jour et de l'heure réels de début et de fin d'événement (`start_date`, `end_date`) ainsi que de la date d'enregistrement des commandes (`order_date`).
- **Synchronisation & Webhook HelloAsso (`DAME\Services\HelloAsso\Synchronizer`, `DAME\Services\HelloAsso\WebhookProcessor`)** :
  - Normalisation systématique à l'ingestion API et à la réception des webhooks de formulaires et commandes.
  - Diffusion cohérente au format standard `YYYY-MM-DD HH:MM:SS` dans les endpoints REST PWA (`/dame/v1/ticketing/*`).
- **Couverture de Tests Unitaires (`tests/Unit/IsoDateTimeTest.php`)** :
  - Ajout d'une suite complète de tests validant la conversion des dates d'été (+02:00), d'hiver (+01:00), UTC (Z) et les cas d'erreur.

## [5.8.2] - 2026-10-29

### Import de Contacts & Synchronisation FFE
- **Support Universel Encodage CSV (UTF-8, BOM & Windows-1252)** :
  - Détection automatique et transparente de l'encodage des fichiers CSV importés (`ContactBackup::import_csv`).
  - Suppression sans régression du Byte Order Mark (`\xEF\xBB\xBF`) généré par Microsoft Excel.
  - Préservation intégrale des caractères accentués français en UTF-8 natif tout en maintenant la rétrocompatibilité avec les exports historiques en Windows-1252 / ANSI.
- **Rapprochement Intelligent Multi-Critères en Cascade** :
  - Priorisation de l'adresse e-mail (`_dame_contact_email`) pour réconcilier les adresses institutionnelles et de contact.
  - Détection par organisation (`_dame_contact_organization`) pour mettre à jour la fiche du club même en cas de changement de président ou de correspondant.
  - Détection de repli par couple Nom + Prénom pour les contacts individuels sans organisation.
- **Gestion des Contacts Absents & Synchronisation de Catégorie** :
  - Ajout d'une option par case à cocher sur le formulaire d'importation : *« Retirer de la catégorie les contacts absents du fichier »*.
  - Déréférencement sécurisé des contacts obsolètes de la catégorie cible (`wp_remove_object_terms`) sans perte de données ni suppression en base.
  - Restitution détaillée dans le bilan d'administration du nombre de contacts créés, mis à jour et retirés ou absents.

## [5.8.1] - 2026-10-29

### Billetterie & Événements HelloAsso (Ergonomie & Émargement)
- **Refonte Ergonomique de l'Écran d'Événement (`DAME\Admin\Pages\Ticketing`, `src/scss/admin/_ticketing.scss`)** :
  - Dégagement visuel complet de la page : remplacement des 3 grandes boîtes par un bandeau de KPIs compacts intégré en ligne sous le titre.
  - Déplacement des actions techniques (resynchronisation HelloAsso, synchronisation des contacts) dans un menu d'outils secondaire compact `⚙️ Outils ▾`.
  - Intégration de l'inscription sur place dans une modale dédiée accessible et fluide (optimisée Safari/WebKit sans backdrop-filter blur).
- **Sélecteur Déroulant Multi-Tarifs (`src/js/admin-ticketing.ts`)** :
  - Remplacement de la ligne de boutons horizontaux débordante par un sélecteur déroulant multi-critères avec recherche rapide, cases à cocher, compteurs d'inscrits et actions « Tout sélectionner / Tout effacer ».
  - Possibilité de combiner plusieurs tarifs en un clic (ex: *Open A Adulte* + *Open A U20*).
- **Export Sharly Chess Avancé & Synchronisé** :
  - Bouton combiné dynamique indiquant en direct le nombre de joueurs concernés : `📥 Exporter Sharly (X) ▾`.
  - 3 options de téléchargement direct :
    1. *Exporter la sélection filtrée* (respecte les tarifs cochés et les filtres de présence).
    2. *Exporter les pointés filtrés* (uniquement les présents parmi les tarifs sélectionnés).
    3. *Exporter l'intégralité (Tous)* : ignore les filtres et télécharge l'ensemble des inscrits de la campagne.
  - Prise en charge des tableaux de tarifs multiples côté repository (`TicketingRepository::get_campaign_items` avec `tier_name IN (...)`).
- **Pointage en Direct (AJAX) & Recherche Instantanée** :
  - Bascule de présence immédiate en 1 clic sans rechargement de page (`wp_ajax_dame_toggle_checkin_ajax`), avec mise à jour temps réel des compteurs et préservation des filtres actifs.
  - Recherche instantanée multicritère (Nom, Prénom, Licence FFE, Club) et tri interactif des colonnes en direct.
- **Création de Catégorie de Contact à la Volée** :
  - Possibilité de créer un nouveau type de contact directement depuis la modale de synchronisation sans quitter l'écran.

## [5.8.0] - 2026-10-27

### Billetterie & Inscriptions HelloAsso
- **Module Billetterie & Inscriptions HelloAsso (`DAME\Services\HelloAsso\*`, `DAME\Repositories\TicketingRepository`, `DAME\Admin\Pages\Ticketing`)** :
  - Client API HelloAsso v5 robuste avec gestion automatique du cycle de vie des jetons OAuth 2.0 (`grant_type=client_credentials` et `grant_type=refresh_token`).
  - Contournement du blocage Cloudflare WAF d'HelloAsso (erreur HTTP 404 sur les User-Agents contenant "WordPress") par la définition systématique du header personnalisé `DAME-HelloAsso-Client/5.8.0`.
  - Normalisation automatique du slug de l'organisation et mécanisme d'auto-découverte de secours via `/v5/users/me/organizations` en cas de 404.
  - Support de l'environnement Bac à sable (Sandbox) paramétrable dans l'onglet des réglages HelloAsso.
  - Ingestion, normalisation et stockage des dates de réalisation (`startDate` et `endDate`) au format standard MySQL `datetime`.
  - Tableau d'administration réactif `DAME > Billetterie` avec onglets de filtrage par type (`Tous`, `Événements`, `Adhésions`, `Dons`, `Boutique`, `Paiement direct`), colonne des dates de réalisation et tri chronologique cliquable (avec indicateurs `▲` / `▼`).
  - Écran de pointage et d'émargement en direct avec bascule de présence instantanée, filtre de recherche par nom/licence/tarif et export CSV normalisé pour le logiciel d'appariement d'échecs Sharly Chess.
  - Moteur de réconciliation automatique (`Matcher`) associant les participants aux fiches adhérents, préinscriptions et contacts.
  - Possibilité d'inscription manuelle sur place (paiement en espèces ou par chèque) avec pointage automatique.
- **API REST & Contrat PWA (`DAME\API\REST\Ticketing_REST`, `src/types/api/ticketing.ts`, `docs/PWA_TICKETING_INTEGRATION.md`)** :
  - Authentification transparente avec l'extension Simple JWT Login pour la PWA du club et contrôle d'accès sur `manage_dame_ticketing` et `edit_posts`.
  - Endpoints REST : `/dame/v1/ticketing/campaigns` (supportant les paramètres `form_type`, `orderby`, `order`), `/dame/v1/ticketing/campaigns/{id}/items`, `/dame/v1/ticketing/items/{id}/checkin` et `/dame/v1/ticketing/campaigns/{id}/items`.
  - Endpoint Webhook `/dame/v1/helloasso/webhook` pour l'ingestion temps réel des notifications de paiement.
  - Guide d'intégration PWA complet avec types TypeScript et service API client.

## [5.7.1] - 2026-10-26

## [5.7.0] - 2026-10-26

### Mailing & Ciblage des Destinataires
- **Purge de la File d'Envoi sur le Rapport de Message (`DAME\Admin\Pages\MessageReport`)** :
  - Ajout d'un bouton d'action sécurisé (avec dialogue de confirmation) affiché lorsqu'il reste des messages non expédiés, permettant de purger les e-mails en attente (`sent_at IS NULL`).
  - Déprogrammation automatique des réessais et lots planifiés résiduels dans WP-Cron (`dame_cron_send_batch`).
  - Préservation intégrale des e-mails déjà expédiés et de l'historique d'ouverture.
  - Mise à jour du statut du message (`sent` si envoi partiel, ou `draft` si aucun envoi) et des compteurs de lots pour débloquer tout blocage dans l'interface de mailing.
- **Résolution géographique des contacts (`DAME\Admin\Pages\Mailing\RecipientResolver`)** :
  - Correction d'une régression critique où la sélection combinée d'un type de contact (ex: "Club d'échecs") et de régions envoyait le message à l'ensemble des contacts du type sans filtre géographique.
  - Dérivation automatique des départements associés aux régions ciblées côté serveur via `Data_Provider::get_departments_by_region()`.
  - Construction d'une `meta_query` étanche combinant `_dame_contact_region` et `_dame_contact_department` (relation `OR`) associée à la `tax_query` du type de contact (`dame_contact_type`).
  - Déduplication stricte des identifiants adhérents et contacts (`array_unique`).
- **Synchronisation et Normalisation snake_case des Données Globales JS (`DAME\Admin\Pages\Mailing`, `DAME\Admin\Assets`, `DAME\Shortcodes\Newsletter`, `src/js/*`, `src/types/globals.d.ts`)** :
  - Correction du nom de variable `dame_mailing_data` pour la synchronisation automatique des régions vers les départements dans le formulaire de mailing.
  - Harmonisation complète de l'ensemble des dictionnaires JS injectés en `snake_case` historique (`dame_mailing_data`, `dame_admin_commands`, `dame_attestation_data`, `dame_newsletter_data`) avec alias rétrocompatibles.
  - Nettoyage et suppression des déclarations et interfaces fantômes dans `src/types/globals.d.ts`.
  - Prise en compte de la région dans le pré-cochage lors du basculement en mode manuel dans `admin-mailing.ts`.
- **Tests Unitaires & Règles Projet (`tests/Unit/DataProviderTest.php`, `AGENTS.md`)** :
  - Ajout du test unitaire `DataProviderTest::test_get_departments_by_region` validant le mapping des régions et départements.
  - Enregistrement des directives strictes de nommage `snake_case` et d'étanchéité géographique serveur dans `AGENTS.md`.

### Sécurité & Contrôle d'Accès PWA / REST API
- **Sécurisation des Collections REST Sensibles (`DAME\API\REST\Post_Meta`)** :
  - Interception via `rest_pre_dispatch` sur les routes de collections CPT non publiques (`/wp/v2/adherents`, `/wp/v2/contacts`, `/wp/v2/messages`, `/wp/v2/pre-inscriptions`, `/wp/v2/benevolat-reponses`, `/wp/v2/ical-feeds`) pour exiger une authentification et un rôle autorisé (`administrator`, `editor`, `staff`, `entraineur`).
  - Maintien de l'accès public libre pour l'agenda, les appels à bénévoles et les endpoints de soumission/téléchargement légitimes (`/dame/v1/pre-inscription`, `/dame/v1/pre-inscriptions/*/pdf/*`).
- **Validation Sécurisée des Jetons de Téléchargement (`DAME\API\REST\PreInscription`)** :
  - Utilisation de `hash_equals()` pour la comparaison du jeton de téléchargement temporaire (`_dame_download_token`).

### Performance & Cache
- **Éradication des Requêtes N+1 (`DAME\Services\Birthday`)** :
  - Amorçage préventif du cache objet WordPress avec `_prime_post_caches( $ids, false, true )` avant la boucle de chargement des métadonnées d'anniversaires.
- **Invalidation Atomique du Cache Objet (`DAME\Repositories\MemberRepository`, `DAME\API\REST\PreInscription`, `DAME\Shortcodes\RegistrationForm\SubmissionHandler`)** :
  - Correction du groupe de taxonomie d'invalidation dans `invalidate_member_cache()` (`dame_saison_adhesion`).
  - Purge déterministe `wp_cache_delete( $post_id, 'post_meta' )` après les requêtes SQL `INSERT INTO {$wpdb->postmeta}` d'enregistrement en masse.
- **Réduction des Écritures BDD au Bootstrap (`DAME\Core\Roles`, `DAME\Core\Cron`)** :
  - Vérification de la version des rôles (`dame_roles_version`) pour éviter les appels `add_role()` / `add_cap()` répétés sur chaque hook `init`.
  - Contrôle `wp_next_scheduled()` avant toute réinscription d'événements WP-Cron sur `admin_init`.

### Architecture & Standards
- **Suppression des Déclarations de Métadonnées Redondantes (`DAME\CPT\Adherent`, `DAME\CPT\Agenda`, `DAME\CPT\Benevolat`)** :
  - Centralisation exclusive de l'enregistrement des champs meta via `DAME\API\REST\Post_Meta::register_all_meta`.
  - Harmonisation des liaisons de blocs (`DAME\Blocks\Manager`) pour supporter les clés canoniques (`_dame_license_number`, `_dame_elo_standard`).
- **Unicité des Écouteurs d'Événements Front-End (`DAME\Shortcodes\Agenda`)** :
  - Élimination des directives d'écouteurs réactifs doubles en front-end pour la navigation mensuelle du calendrier.


## [5.6.5] - 2026-10-13

### Sauvegarde & Intégration API Hooks EG Backup
- **Référencement du Répertoire Documentaire (`DAME\Services\Document_Storage`)** :
  - Déclaration officielle du répertoire des pièces jointes et justificatifs (`wp-content/uploads/dame-documents/`) via le filtre `eg_backup_registered_locations` de l'extension **EG Backup & Restore**.
  - Enregistrement sous la catégorie `'documents'`, présélectionné par défaut (`'recommended' => true`), pour garantir la sauvegarde physique des questionnaires de santé signés numériquement, autorisations parentales, certificats médicaux et pièces téléversées manuellement.
  - Exclusion préventive des fichiers temporaires (`*.tmp`, `temp`).
- **Initialisation au Bootstrap (`DAME\Core\Plugin`)** :
  - Connexion du service `Document_Storage::init()` au démarrage du plugin, assurant la prise en compte de l'emplacement lors des scans d'administration, requêtes AJAX et commandes WP-CLI (`wp eg-backup`).
- **Interfaces d'Administration & Traçabilité (`DAME\Admin\Pages\Backups`, `DAME\Admin\Settings\Tabs\Sauvegarde`)** :
  - Ajout d'une notice explicative dans la page Sauvegardes & Restaurations clarifiant le périmètre des exports de métadonnées internes (`.json.gz`) par rapport à la sauvegarde physique sur disque.
  - Détection dynamique de l'extension EG Backup avec lien d'accès direct vers le module de création de sauvegarde.
  - Note d'information dans l'onglet des réglages de sauvegarde.
- **Couverture de Tests Unitaires (`tests/Unit/DocumentStorageTest.php`)** :
  - Ajout d'un test validant la conformité du contrat de données selon la spécification de l'API de hooks.

### Optimisations & Performance (WordPress 7.1)
- **Séparation Stricte Enregistrement vs Mise en file d'attente (Register vs Enqueue)** :
  - Pré-enregistrement centralisé des styles, scripts et Script Modules ESM dans `DAME\Frontend\Assets::register_assets` et `DAME\Admin\Assets::register_admin_assets` (priorité 5 sur `wp_enqueue_scripts` et `admin_enqueue_scripts`).
  - Suppression de tout appel inconditionnel ou global à `wp_enqueue_*()`.
- **Stratégie de Chargement Différée (`defer`)** :
  - Remplacement systématique du paramètre booléen `$in_footer = true` par le tableau de configuration `array( 'strategy' => 'defer', 'in_footer' => true )` pour tous les scripts du plugin (front-end, pages d'administration, onglets de réglages et métaboxes) afin d'éliminer les ressources bloquantes au premier affichage (FCP / LCP).
- **Chargement Contextuel Front-End & Élimination des Doublons Réactifs** :
  - Feuilles de style `dame-public-styles` et script GPS `dame-public-single-event` chargés uniquement sur les vues singulières pertinentes (`is_singular(...)`).
  - Rétablissement de la mise en file d'attente de `dame-public-agenda` et des données AJAX associées (`dame_agenda_ajax`) dans le shortcode `dame_agenda` pour assurer le rendu complet de la grille du calendrier, la navigation mensuelle et le chargement asynchrone des événements.
  - Rétablissement de la mise en file d'attente de `dame-public-newsletter` et de ses paramètres localisés (`dameNewsletterData`) dans le shortcode `dame_newsletter` pour garantir l'ouverture de la modale au clic, le piégeage du focus accessible et la soumission asynchrone AJAX.
  - Chargement conditionnel de la police d'icônes `dashicons` dans le shortcode `dame_newsletter` uniquement lorsque l'icône de bouton est expressément demandée (`show_icon => true`).
  - Consommation exclusive des identifiants (handles) pré-enregistrés dans tous les shortcodes (`Agenda`, `Benevolat`, `Contact`, `Newsletter`, `RegistrationForm\FormView`).
- **Isolation Back-End / Admin & Données Sérialisées** :
  - Restriction de la palette de commandes (`dame-admin-command-palette`) aux seuls écrans du plugin exploitant l'API `wp-commands`.
  - Chargement du script d'autocomplétion `dame-admin-common`, de ses styles et de la sérialisation volumineuse du dictionnaire des départements français (`dept_region_map`) strictement circonscrit aux formulaires d'édition comportant des champs d'adresses (`adherent`, `dame_agenda`, `dame_pre_inscription`, onglet `association`).
  - Suppression des réinjections dupliquées de scripts et de données communes dans `DAME\Metaboxes\Agenda\Manager`.
- **Intégration Thème Blocksy & Harmonisation Formulaires (`src/scss/`)** :
  - Optimisation des styles SCSS pour les formulaires, cases à cocher / boutons radio natifs Blocksy (`.ct-checkbox-container`) et la boîte de signature électronique manuscrite.
- **Directives Agents & Règles Projet (`AGENTS.md`)** :
  - Formalisation des règles de performance et de cycle de vie des assets adaptées au socle minimal WordPress 7.1.

## [5.6.4] - 2026-10-10

### Correctifs & Robustesse
- **Détection des Adresses E-mail pour les Attestations (`DAME\Services\Data_Provider`, `DAME\Core\Utils`, `src/js/admin-attestation.ts`)** :
  - Réindexation systématique avec `array_values( array_unique(...) )` des listes d'e-mails d'adhérents et de représentants légaux dans `Data_Provider::get_emails_for_adherent` et `Utils::get_emails_for_adherent`.
  - Résolution d'une anomalie où un adhérent partageant la même adresse e-mail qu'un représentant légal provoquait la sérialisation d'un objet JSON associatif (`{"0":"...", "2":"..."}`) au lieu d'un tableau indexé, causant l'affichage erroné « Aucune adresse enregistrée » dans la modale d'attestation.
  - Normalisation défensive côté TypeScript dans `src/js/admin-attestation.ts` pour supporter indifféremment les structures sous forme de tableau ou de dictionnaire.


## [5.6.3] - 2026-10-09

### Attestations PDF & Mise en Page
- **Harmonisation Visuelle de l'En-tête PDF & Signatures (`DAME\Services\PDF_Generator`)** :
  - Contrainte proportionnelle du logo dans une boîte englobante maximale (32 mm de large × 26 mm de haut) pour préserver strictement son ratio sans empiéter sur le document.
  - Centrage vertical automatique du bloc textuel de l'association par rapport au logo.
  - Positionnement dynamique de la ligne de séparation sous l'en-tête en fonction de la hauteur réelle du bloc ($Y = \text{max}(\text{fin\_logo}, \text{fin\_texte}) + 4\text{ mm}$) et ajustement fluide des sections subséquentes (titre et déclaration).
  - Élimination automatique de la redondance « Saison » dans l'intitulé de saison sportive (« Saison sportive 2026/2027 » au lieu de « Saison sportive Saison 2026/2027 »).
  - Boîte englobante maximale proportionnelle pour l'image du cachet et de la signature officielle (largeur max 60 mm × hauteur max 35 mm), prévenant tout débordement en bas de page A4 ou étirement visuel indésirable.

## [5.6.2] - 2026-10-09

### Attestations d'Adhésion et de Paiement (PDF & Envoi par E-mail)
- **Génération Dématérialisée PDF (`DAME\Services\PDF_Generator`)** :
  - Génération conforme aux exigences administratives françaises des attestations d'adhésion et de paiement (pour comités d'entreprise, CSE, mutuelles santé, participation employeur, Pass'Sport).
  - Conversion automatique et normalisée des montants en toutes lettres en français (`DAME\Core\Utils::number_to_french_words`) couverte par une suite de tests unitaires PHPUnit 11 (`tests/UtilsTest.php`).
  - Incrustation dynamique du logo du club, du cachet officiel, de la signature du représentant légal, et des mentions légales obligatoires (RNA, SIREN, siège social).
  - Encodage Windows-1252 (CP1252) pour FPDF assurant un affichage parfait du symbole euro `€` et des caractères accentués français, avec translittération des tirets cadratins et guillemets typographiques.
  - Récupération prioritaire du numéro de licence officielle (`_dame_license_number`) avec repli défensif sur `_dame_ffe_licence`.
  - Prise en charge des téléchargements unitaires ou groupés multipages (`generate_bulk_attestation_pdf`) via les actions groupées de la liste d'administration des adhérents.
- **Routage de l'Envoi par E-mail via la File d'Attente Globale (`DAME\Services\BatchSender`)** :
  - Intégration de l'envoi des attestations avec pièce jointe PDF dans la file d'attente FIFO asynchrone de `BatchSender` pour respecter rigoureusement le quota d'envoi par minute (`smtp_batch_size`).
  - Stockage persistant et isolé des fichiers PDF générés dans `wp-content/uploads/dame-documents/` via `DAME\Services\Document_Storage`.
  - Normalisation multi-plateforme des chemins de fichiers avec `wp_normalize_path` pour prévenir la perte des séparateurs Windows sous `update_post_meta`.
  - Modèle de courriel personnalisable avec balises dynamiques (`{prenom}`, `{nom}`, `{saison}`, `{montant}`, `{date_paiement}`, `{mode_paiement}`, `{association}`, `{site_web}`) géré dans les réglages.
- **Interface & Expérience Utilisateur (`src/js/admin-attestation.ts`, `_attestation-modal.scss`)** :
  - Ajout d'une action de ligne « Attestation » et d'un bouton d'en-tête « Attestation » sur la vue détaillée de l'adhérent.
  - Modale interactive accessible avec pré-remplissage AJAX (`dame_get_attestation_data`), permettant de vérifier ou d'ajuster le montant, la date, le statut et le mode de règlement avant génération ou expédition.
  - Boutons distincts « Télécharger le PDF » et « Envoyer par e-mail » avec retours visuels immédiats et protection anti-rebond.
- **Tarification Simplifiée des Saisons (`DAME\Services\Data_Provider`, `DAME\Taxonomies\Season`)** :
  - Gestion des tarifs de référence (Licence A, Licence B, réduction féminine, majoration première inscription) directement dans les métadonnées de la taxonomie `dame_saison_adhesion` et dans l'onglet Saisons.
  - Métaboxe de paiement dédiée par saison sur chaque fiche adhérent pour enregistrer et mémoriser le statut de règlement, la date, le montant effectif et le mode de paiement.
  - Intégration complète dans les procédures de sauvegarde et restauration JSON / GZ (`DAME\Services\Backup\AdherentBackup`).

### Refonte de l'Onglet Association (`DAME\Admin\Settings\Tabs\Association`, `_association.scss`)
- **Agencement en 4 Cartes Thématiques Délimitées** :
  - Restructuration visuelle de l'onglet Association en encadrés distincts avec en-têtes Dashicons : *1. Identité légale & Contact*, *2. Siège social (Documents & Attestations)*, *3. Salle de jeu (Trajets & Itinéraires)*, et *4. Représentant(e) & Cachet officiel*.
  - Séparation stricte de l'adresse officielle du siège social (utilisée sur les documents légaux et attestations) et de l'adresse de la salle de jeu (utilisée pour les calculs d'itinéraires et temps de trajet des événements).
  - Ajout d'une case à cocher interactive *« La salle de jeu est située à la même adresse que le siège social »* avec synchronisation en temps réel dans `src/js/admin-association.ts`.

## [5.6.1] - 2026-10-08

### Mailing, Suivi d'Ouverture & Filtrage Incrémental
- **Fiabilisation du filtrage incrémental lors des renvois de messages (`DAME\Admin\Pages\Mailing\RecipientResolver`, `DAME\Admin\Pages\Mailing\Processor`)** :
  - Interrogation directe de la table de suivi SQL `{$wpdb->prefix}dame_message_opens` dans `RecipientResolver::filter_already_received` pour exclure automatiquement tout adhérent ou contact (`recipient_id`) ayant déjà reçu ou programmé le message, tout en conservant le repli sur les métadonnées postmeta existantes.
  - Ajout de la méthode `RecipientResolver::filter_already_sent_emails` pour exclure les adresses e-mails déjà destinataires lors d'envois incrémentaux par critères (évite les réexpéditions intempestives sur les adresses partagées / représentants légaux de fratries).
  - Préservation intégrale de l'historique et des dates de lecture (`opened_at`) dans `register_tracking_records` en restreignant la suppression préalable aux seuls enregistrements non expédiés (`sent_at IS NULL`).
- **Synchronisation du Batch d'Envoi & Rapport de Message (`DAME\Services\BatchSender`, `DAME\Admin\Pages\MessageReport`)** :
  - Maintien automatique du marqueur postmeta `_dame_message_received` et de l'horodatage `_dame_message_{id}_sent_at` avec invalidation de cache lors du traitement de la file d'attente par `BatchSender::process_queue`.
  - Récupération directe du champ `opened_at` au niveau des lignes de destinataires dans `MessageReport::get_formatted_recipients` garantissant la cohérence des badges de statut de lecture (« Ouvert le... » / « Non lu »).

## [5.6.0] - 2026-10-04

### Sauvegardes, Export/Import & Taxonomies
- **Persistance et Restauration du Type de Groupe d'Adhérents (`_dame_group_type`)** :
  - Correction de l'importation des métadonnées de taxonomie dans `DAME\Services\Backup\AdherentBackup` et `DAME\Services\Backup\SiteBackup` : déballage des tableaux de valeurs lors de la restauration pour éviter l'insertion de structures sérialisées en base de données `wp_termmeta`.
  - Purge préalable des métadonnées existantes du terme (`$wpdb->delete`) pour garantir la cohérence et l'idempotence des restaurations successives.
  - Ajout d'une tolérance d'auto-guérison dans `DAME\Taxonomies\Group` et `DAME\Admin\Pages\Mailing\FormRenderer` pour normaliser automatiquement les valeurs de `_dame_group_type` si elles ont été précédemment importées sous forme de tableau.

### Modernisation Architecture, Performance & Standards (WordPress 7.1 & PHP 8.4)
- **Pipeline de Build & Consolidation des Scripts** :
  - Parallélisation asynchrone de la compilation TypeScript / esbuild dans `build-js.js` via `Promise.all` et l'API `esbuild.build` (temps de compilation réduit à ~24ms).
  - Consolidation de tous les scripts d'outillage dans le dossier `scripts/` (déplacement de `scripts/package.cjs` et suppression du répertoire `script/`).
  - Ajout d'une étape de validation QA automatique (`typecheck`, `lint:js`, `phpstan`) dans le script de release `scripts/package.cjs` avant toute génération d'archive de distribution.
- **Autoloading PSR-4 & Composer** :
  - Déclaration de l'espace de noms `"autoload": { "psr-4": { "DAME\\": "includes/" } }` dans `composer.json` et génération de la classmap optimisée via `composer dump-autoload -o`.
- **Cycle de Vie Événementiel & Lazy Loading REST / Admin** :
  - Encapsulation de l'instanciation des contrôleurs de routes REST (`Data_Endpoints`, `Identities`, `Benevolat_REST`, `PreInscription_REST`, `Tracker`) dans le hook `rest_api_init` au sein de `DAME\Core\Plugin`, allégeant significativement le bootstrap sur chaque requête HTTP frontend.
  - Isolation du service d'administration `Backup` sous la condition `if ( is_admin() )`.
- **Options API & Autoload (WP 7.1)** :
  - Spécification explicite du paramètre `'autoload' => false` lors de l'enregistrement de l'option de configuration principale (`register_setting`) dans `DAME\Admin\Settings\Main` pour préserver la mémoire système.
- **Repositories, Object Cache (`wp_cache_*`) & Invalidation Déterministe** :
  - Intégration de l'Object Cache WordPress avec mise en cache mémoire des résultats SQL complexes (`dame_members`, `dame_agenda`) dans `DAME\Repositories\MemberRepository` et `DAME\Repositories\AgendaRepository`.
  - Invalidation atomique du cache (`wp_cache_delete`) via les méthodes `invalidate_member_cache()` et `invalidate_agenda_cache()` branchées sur les hooks de mutation (`save_post_dame_adherent`, `save_post_dame_agenda`, `deleted_post`, `set_object_terms`).
- **Templates FSE & Template Registration API (WP 7.1)** :
  - Déclaration et enregistrement formels des modèles de blocs FSE `single-dame_agenda` et `archive-dame_agenda` via `register_block_template()` dans `DAME\Blocks\Manager`.
- **Performance Frontend, Web Vitals & Assets** :
  - Application des règles de rendu virtuel et INP (`content-visibility: auto; contain-intrinsic-size: auto 65px;`) sur les listes d'événements (`src/scss/views/_agenda.scss`).
  - Enregistrement des feuilles de style via `wp_register_style()` dans `DAME\Frontend\Assets` et chargement conditionnel de `dame-public-styles` sur les vues de CPT et pages pertinentes.
  - Suppression définitive du script classique redondant `src/js/public-contact-form.ts` et allègement du shortcode `[dame_contact]`.
  - **Modernisation UI & Restauration de l'agencement vertical (`dame_benevolat`)** :
    - Suppression du conteneur fermé à fond gris et bordures lourdes (`.dame-benevolat-wrapper`) pour une intégration native et transparente dans le thème actif.
    - Épuration du tableau de disponibilités (`.dame-benevolat-table`) avec séparateurs horizontaux légers, colonnes harmonisées et intégration des styles de boutons standards (`.dame-btn--primary`).
    - Enqueue explicite de la feuille de style `dame-public-styles` lors du rendu de `[dame_benevolat]` dans `DAME\Shortcodes\Benevolat`.
    - Encapsulation des créneaux horaires dans un conteneur dédié `.benevolat-timeslots-list` avec disposition flexbox en colonne (`flex-direction: column; gap: 8px;`) dans `src/scss/views/_benevolat.scss`, restaurant l'affichage vertical fluide des choix par date.
- **Conformité & Contrôle Qualité (QA)** :
  - Correction de l'utilisation de mots-clés réservés PHP en noms de paramètres (`$default` $\rightarrow$ `$default_value`) dans `Metaboxes/Adherent/Legal.php` et `Metaboxes/Agenda/DetailsMetabox.php`.
  - Résolution de l'ensemble des 16 avertissements ESLint sur les modules TypeScript (0 erreur, 0 warning).
  - Ajout du fichier de configuration des tests unitaires `phpunit.xml.dist` et exclusion du cache `.phpunit.cache` dans `.gitignore`.
  - Mise à jour et formalisation des règles de l'art dans `AGENTS.md` et `ARCHITECTURE.md`.

## [5.5.2] - 2026-10-03

### Formulaire de Préinscription (`dame_fiche_inscription`) & Interactivity API
- **Modernisation & Unification de la soumission Interactivity API (`dame/registration`)** :
  - Centralisation de la soumission dans le module TypeScript réactif `src/js/modules/registration-store.ts` avec gestion des données de retour (`fullName`, `healthQuestionnaire`, `hasSignedHealth`, `hasSignedParental`, `postId`, `nonce`, `parentalAuthNonce`, `paymentUrl`, `senderEmail`).
  - Suppression de l'écouteur `submit` redondant et de la requête AJAX concurrente dans le script classique `src/js/public-pre-inscription-form.ts` (éliminant la double expédition d'e-mails).
  - Ajout d'une protection synchrone anti double-clic (`if (ctx.isSubmitting) return;` + désactivation immédiate du bouton DOM + `event.stopPropagation()`).
  - Ajout d'un verrou d'idempotence serveur par transient (15 secondes) dans `DAME\Shortcodes\RegistrationForm\SubmissionHandler` pour garantir l'unicité de la création de fiche et des e-mails lors de requêtes concurrentes.
  - Déclaration réactive de l'écran de succès et des liens de téléchargement de documents signés (`data-wp-bind--hidden`, `data-wp-text`) dans `DAME\Shortcodes\RegistrationForm\FormView`.
- **Correction de la file d'attente d'expédition des e-mails (`DAME\Services\PreInscription_Mailer`)** :
  - Alignement strict du nombre de colonnes avec les spécificateurs de format dans `$wpdb->insert()` au sein de `PreInscription_Mailer` (résolution de l'échec d'insertion silencieux dans `wp_dame_message_opens` qui empêchait l'expédition du mail de confirmation adhérent par `BatchSender` via WP-Cron).
- **Rappel du certificat médical & règlement dans le courriel de confirmation (`DAME\Services\PreInscription_Mailer`)** :
  - Conditionnement du message selon la réponse au questionnaire de santé : en cas de réponse « OUI », le courriel rappelle explicitement que l'adhésion ne pourra être définitivement validée qu'après obtention conjointe du certificat médical et du règlement.
  - Enregistrement systématique de la métadonnée `_dame_health_questionnaire` dans `DAME\Shortcodes\RegistrationForm\SubmissionHandler` pour assurer la persistance et l'alignement avec l'API REST.

### Formulaire de Contact (`dame_contact`) & Retours Utilisateur (Feedback)
- **Restauration de l'affichage du feedback & Interactivity API (`dame/contact`)** :
  - Ajout des directives réactives `data-wp-bind--hidden`, `data-wp-class--dame-feedback--*`, `data-wp-text` et `data-wp-bind--disabled` sur le conteneur de message et le bouton d'envoi dans `DAME\Shortcodes\Contact`.
  - Implémentation des getters d'état réactifs (`hasMessage`, `isSuccess`, `isError`, `isBusy`) dans `src/js/modules/contact-store.ts`.
  - Unicité stricte du gestionnaire de soumission : neutralisation totale du script classique `src/js/public-contact-form.ts` en simple espace réservé inerte, et suppression de tout écouteur doublon.
  - Verrouillage anti-rebond client (`if (ctx.isSubmitting) return;` + désactivation immédiate du bouton submit DOM + `event.stopPropagation()`).
  - Verrouillage atomique serveur MySQL (`GET_LOCK(..., 0)`) couplé à un transient d'idempotence de 15 secondes dans `DAME\Shortcodes\Contact` pour neutraliser immédiatement toute concurrence au niveau du moteur de base de données avant l'appel à `wp_mail`.
  - Normalisation de l'en-tête de courriel `Reply-To:` pour assurer la conformité SPF/DKIM et la compatibilité avec les serveurs SMTP stricts.
  - Enqueue systématique de la feuille de styles `dame-public-styles` lors du rendu du shortcode de contact.
  - Renforcement du contraste et de la spécificité des classes BEM `.dame-feedback` (`--success`, `--error`) dans `src/scss/components/_notices.scss` et styles de boutons dans `src/scss/components/_forms.scss` pour garantir une lisibilité optimale sur tous les thèmes (Blocksy, FSE).
  - Optimisations Safari / WebKit : déplacement du honeypot anti-spam en fin de formulaire avec `display: none !important;` et désactivation de l'autocorrection / autocomplétion intempestive.

### Inscription Newsletter (`dame_newsletter`) & Bénévolat (`dame_benevolat`)
- **Appels à Bénévoles (`dame_benevolat`) — Correction de l'enregistrement et persistance des votes** :
  - **Correction du verrouillage des dates du jour (`$info['date'] < $today`)** : Remplacement de la comparaison `<=` par `< $today` dans l'affichage du shortcode et le traitement backend `handle_submission()` dans `DAME\Shortcodes\Benevolat`. Les événements ayant lieu le jour même restent sélectionnables et leurs votes ne sont plus filtrés ni ignorés.
  - **Unification AJAX & Interactivity API (`dame/benevolat`)** : Enregistrement des hooks `wp_ajax_dame_submit_benevolat` et `wp_ajax_nopriv_dame_submit_benevolat` dans `DAME\Shortcodes\Benevolat` avec réponses JSON normalisées (`wp_send_json_success()`, `wp_send_json_error()`), résolvant le blocage des soumissions pour les visiteurs non connectés.
  - **Décodage JSON réactif frontend (`src/js/modules/benevolat-store.ts`)** : Prise en charge des réponses JSON dans le store Interactivity API et affichage immédiat du message de confirmation serveur via les directives `data-wp-text` et `data-wp-bind--hidden`.
  - **Intégrité de la persistance SQL (`{$wpdb->prefix}dame_benevolat_votes`)** : Spécification stricte des formats `$format` sur `$wpdb->insert()` et `$wpdb->delete()` dans `DAME\Shortcodes\Benevolat` et ajout du champ horodaté `voted_at` dans `DAME\Repositories\BenevolatRepository::save_choice()` garantissant la stricte conformité au schéma de table MySQL.
- **Sécurisation Anti-Rebond & Idempotence des Formulaires Publics** :
  - `dame/newsletter` (`src/js/modules/newsletter-store.ts`, `DAME\Services\Newsletter`) : verrou synchrone client, garde anti-doublon dans `public-newsletter.ts`, désactivation immédiate du bouton submit et verrou d'idempotence serveur immédiat par transient (15 secondes) sur `handle_subscription()`.
  - `dame/benevolat` (`src/js/modules/benevolat-store.ts`, `DAME\Shortcodes\Benevolat`) : verrou synchrone client, désactivation immédiate du bouton de soumission et verrou d'idempotence serveur par transient (15 secondes) sur `handle_submission()`.

### Administration & Navigation
- **Masquage du sous-menu Rapport de message** :
  - Enregistrement de la page de rapport d'ouverture et d'envoi (`dame-message-report`) avec un slug parent vide (`''`) dans `DAME\Admin\Menu` pour éviter l'apparition d'une entrée orpheline dans le menu latéral d'administration tout en conservant l'accès direct via les statistiques de la liste des messages.

### Architecture SCSS Modulaire & Uniformisation Thème WordPress (FSE & Blocksy)
- **Ajustements Visuels du Shortcode Liste Agenda (`dame_liste_agenda`)** :
  - Ajustement de la taille du macaron circulaire de date (`.date-circle`) à 58px de diamètre avec espacement interne (`padding: 4px`) et typographie équilibrée (`day-of-week` et `month-abbr` à 0.56rem, `day-number` à 1.2rem avec `font-weight: 700` pour accentuer le contraste du chiffre) pour assurer une marge respirante avec les bords du cercle tout en s'alignant sur les 3 lignes de texte.
- **Architecture SCSS Modulaire (`src/scss/`)** :
  - Découpage en sous-dossiers thématiques : `abstracts/` (`_variables`, `_mixins`, `_wp-theme`), `components/` (`_buttons`, `_forms`, `_tables`, `_modal`, `_notices`, `_autocomplete`, `_signature`), `views/` (`_agenda`, `_single-event`, `_benevolat`, `_newsletter`, `_registration`), et `admin/` (`_dashboard`, `_metaboxes`, `_mailing`, `_backups`, `_view-adherent`, `_reports`, `_reconciliation`, `_hidden-menus`).
  - Compilation Dart Sass optimisée vers `assets/css/` (`admin-styles.css`, `admin-common.css`, `public-styles.css`, `public-agenda.css`).
  - Harmonisation du suivi Git des assets compilés : exclusion de `/assets/css/` dans `.gitignore` (au même titre que `/assets/js/`), les styles étant compilés dynamiquement à partir des sources `src/scss/`.
- **Harmonisation avec le Thème Actif & WordPress Standards (Blocksy & Block Themes)** :
  - Utilisation des CSS Custom Properties WordPress et thèmes (`--wp--preset--color--*`, `--wp--preset--font-*`, `--theme-palette-color-*`, `--theme-button-*`) avec fallbacks fluides.
  - Adaptation native des formulaires (inputs, selects, textareas), boutons (`.dame-btn`, `.nav-button`), modales, tableaux et badges de statut au thème actif.
- **Éradication Totale du CSS Inline (`<style>` et attributs `style="..."`)** :
  - Suppression de l'intégralité des balises `<style>` dans les fichiers PHP (`MessageReport`, `ViewAdherent`, shortcode `Benevolat`, métaboxes `Contact`, `Adherent`, `Benevolat`, `Message`, `Agenda`).
  - Remplacement de tous les attributs `style="..."` résiduels par des classes BEM et utilitaires CSS (`_dashboard.scss`, `_backups.scss`, `_metaboxes.scss`, `_reports.scss`).
  - Enqueue et enregistrement centralisés des feuilles de styles dans `Admin\Assets` et `Frontend\Assets`.

### Modernisation WordPress 7.x & Script Modules (Interactivity API)
- **Migration vers l'Interactivity API et les Script Modules ESM (`@wordpress/interactivity`)** :
  - **Stores réactifs d'état (`src/js/modules/`)** :
    - `agenda-store.ts` : Navigation fluide par mois, filtrage instantané par catégorie/recherche et ouverture de modale d'événement via signaux réactifs (`dame/agenda`).
    - `benevolat-store.ts` : Sélection réactive des créneaux et soumission asynchrone des disponibilités sans rechargement (`dame/benevolat`).
    - `contact-store.ts` : Soumission de message en temps réel avec indicateur d'état et validation (`dame/contact`).
    - `newsletter-store.ts` : Contrôle réactif de la modale d'inscription et intégration du cycle double opt-in (`dame/newsletter`).
    - `registration-store.ts` : Calcul dynamique de minorité à la saisie de la date de naissance et bascule des représentants légaux (`dame/registration`).
  - **Enregistrement des Script Modules ESM** : Déclaration via `wp_register_script_module()` et injection ciblée dans les 6 shortcodes (`dame_agenda`, `dame_liste_agenda`, `dame_fiche_inscription`, `dame_contact`, `dame_newsletter`, `dame_benevolat`).
  - **Types TypeScript Ambiants (`src/types/interactivity.d.ts`)** : Contrat de typage pour `store()`, `getContext()` et `getElement()` assurant la compatibilité `tsc --noEmit`.

### Blocs Gutenberg & Block Bindings API
- **Block Bindings API (`DAME\Blocks\Manager`)** :
  - Sources de données déclarées pour lier les attributs de blocs natifs (titres, paragraphes, boutons) aux métadonnées des CPTs DAME (`dame/agenda-data`, `dame/adherent-data`).
- **Enregistrement des blocs natifs hybrides (`blocks/`)** :
  - Blocs conformes `block.json` pour tous les composants publics avec catégorie Gutenberg dédiée `dame`.
- **Modèles FSE (`templates/`)** :
  - Gabarits de blocs `single-dame_agenda.html` et `archive-dame_agenda.html`.

### Palette de Commandes WordPress (Ctrl+K / Cmd+K)
- **Intégration Command Palette (`src/js/admin-command-palette.ts`)** :
  - Raccourcis d'administration rapides pour la création d'adhérents, événements, appels à bénévolat, envoi de mailings, synchronisation FFE et accès aux réglages.

### Contrôles Qualité & Conformité (PHPStan, WPCS & ESLint)
- **PHPStan Level 7** : Résolution intégrale de toutes les alertes (122 fichiers vérifiés, 0 erreur).
- **PHP CodeSniffer / WPCS** : Résolution de l'intégralité des 101 erreurs de standards (remplacement des ternaires courts, échappements stricts `esc_html`, `gmdate`, validation nonces).
- **ESLint & TypeScript** : Nettoyage et formatage strict Prettier/WordPress, élimination des variables d'exceptions inutilisées et réorganisation séquentielle des affectations de contexte.

### Conformité CSP & Élimination du JavaScript Inline
- **Élimination intégrale du code JavaScript inline (balises `<script>` et attributs `on*`)** :
  - **Délégation d'événements globale (`src/js/admin-common.ts`)** :
    - Gestionnaire universel `[data-confirm]` pour intercepter et sécuriser les demandes de confirmation sans attributs `onclick`.
    - Gestionnaire universel `.dame-auto-select` pour la sélection automatique des champs au focus/clic sans attributs `onclick` / `onfocus`.
  - **Gestionnaires dédiés par composant** :
    - Déportation de la gestion de sélection multiple des doublons dans `src/js/admin-backups-adherent.ts`.
    - Déportation de la fermeture de notice de confirmation dans `src/js/public-newsletter.ts`.
  - **Sécurisation & Hooks PHP natifs** :
    - Remplacement de la balise `<script>` d'injection `enctype="multipart/form-data"` dans `DAME\Metaboxes\Adherent\Documents` par le hook WordPress natif `add_action('post_edit_form_tag', ...)`.
    - Remplacement de tous les attributs `onclick` et `onfocus` dans les métaboxes, colonnes, tableaux et pages d'administration (`includes/Admin/Actions/Message.php`, `includes/Taxonomies/Group.php`, `includes/Metaboxes/Benevolat/Manager.php`, `includes/Metaboxes/Adherent/Actions.php`, `includes/Admin/Pages/ImportFFE.php`, `includes/Admin/ListTables/Benevolat.php`, `includes/Admin/Columns/ICalFeed.php`, `includes/Services/ICalFeed.php`, `includes/Metaboxes/ICalFeed/Info.php`, `includes/Services/Newsletter.php`).

## [5.5.1] - 2026-10-01

### Migration TypeScript Strict & Typage Partagé (DAME ↔ PWA)
- **Conversion intégrale des scripts vers TypeScript en mode strict (`strict: true`, ES2021)** :
  - **Migration des 21 scripts du plugin (`src/js/*.ts`)** : Conversion et typage strict des scripts publics et d'administration (`admin-common.ts`, `admin-main.ts`, `admin-agenda-manager.ts`, `admin-mailing.ts`, `admin-adherent.ts`, `admin-benevolat.ts`, `public-agenda.ts`, `public-pre-inscription-form.ts`, `public-newsletter.ts`, `public-contact-form.ts`, `public-ign-autocomplete.ts`, `public-geo-autocomplete.ts`, `public-single-event.ts`, etc.) sans aucune dépendance jQuery.
  - **Modélisation et Contrats de Données (`src/types/`)** : Définition des DTOs et interfaces partagées en miroir du backend PHP 8.4 (`AgendaEvent`, `MemberProfileDTOData`, `PreInscriptionDTOData`, `PreInscriptionFormData`, `Benevolat`, `BenevolatDay`, `BenevolatTimeSlot`, `BenevolatReponse`, `BenevolatMission`, `BenevolatPresence`, `Tracker`, `Enums`, `globals.d.ts`).
  - **Exposition et intégration PWA** : Export des définitions TypeScript via `package.json` (`"types"`, `"import"`, `"default"`) avec export de type pur des déclarations globales (`export type * from './globals'`) et consommation directe dans la PWA (`dame-pwa`) via `dame-types: file:../dame`.
  - **Pipeline de Build & Packaging (`build-js.js`)** : Compilation et minification ultra-rapides via `esbuild` vers `assets/js/*.js`, exclusion des artefacts compilés de Git (`.gitignore`) et synchronisation de `.distignore`.

### Préinscriptions & Notifications par Courriel
- **Confirmation par e-mail avec pièces jointes signées et régulation FIFO (`DAME\Services\PreInscription_Mailer`, `DAME\Services\BatchSender`, `includes/API/REST/PreInscription.php`, `includes/Shortcodes/RegistrationForm.php`, `DAME\CPT\Message`)** :
  - **Accusé de réception automatique** : Envoi d'un courriel de confirmation aux adresses e-mails de l'adhérent et de ses représentants légaux (dédoublonnage automatique) lors de la soumission d'une préinscription (nouvelle ou mise à jour), que celle-ci provienne de l'API REST (PWA) ou du shortcode Web `[dame_fiche_inscription]`.
  - **Pièces jointes sécurisées** : Rattachement automatique de la copie des documents PDF complétés et signés électroniquement (attestation de santé FFE et/ou autorisation parentale).
  - **Régulation et file d'attente FIFO** : Injection des courriels de confirmation dans la file d'attente globale de `BatchSender` (`wp_dame_message_opens`) respectant le quota de cadence d'envois par minute (`smtp_batch_size`) avec exécution d'arrière-plan immédiate via WP-Cron (`dame_cron_process_queue`).
### Découpage Modulaire & Séparation des Responsabilités
- **Refactorisation et modularisation des composants à forte complexité** :
  - **Service de Sauvegarde (`includes/Services/Backup/`)** :
    - `ContactBackup` (`includes/Services/Backup/ContactBackup.php`) : Export et import CSV des contacts, import HelloAsso avec réconciliation multi-critères, indexation et suppression des doublons.
    - `AdherentBackup` (`includes/Services/Backup/AdherentBackup.php`) : Export et import CSV adhérents, sauvegarde et restauration JSON intégrale.
    - `AgendaBackup` (`includes/Services/Backup/AgendaBackup.php`) : Sauvegarde et restauration JSON des événements, catégories et votes de bénévolat.
    - `SiteBackup` (`includes/Services/Backup/SiteBackup.php`) : Sauvegarde et restauration JSON du contenu du site et exécution de la sauvegarde journalière planifiée.
    - `NoticeTrait` (`includes/Services/Backup/NoticeTrait.php`) : Trait partagé pour la gestion standardisée des notifications d'administration.
    - `Backup` (`includes/Services/Backup.php`) : Façade orchestratrice allégée (~160 lignes).
  - **Module d'Envoi de Courriels & Campagnes (`includes/Admin/Pages/Mailing/`)** :
    - `RecipientResolver` (`includes/Admin/Pages/Mailing/RecipientResolver.php`) : Résolution des adhérents/contacts, filtrage incrémental, dédoublonnage et priorisation des adresses, enregistrement du tracking SQL.
    - `AttachmentHandler` (`includes/Admin/Pages/Mailing/AttachmentHandler.php`) : Validation MIME stricte et traitement des téléversements de pièces jointes.
    - `FormRenderer` (`includes/Admin/Pages/Mailing/FormRenderer.php`) : Rendu HTML de l'interface d'envoi en deux colonnes et listes avec filtres de recherche instantanée.
    - `Processor` (`includes/Admin/Pages/Mailing/Processor.php`) : Traitement de la soumission POST, gestion du state transient et mise en file d'attente WP-Cron.
    - `Mailing` (`includes/Admin/Pages/Mailing.php`) : Façade allégée (~100 lignes).
  - **Métaboxes de l'Agenda (`includes/Metaboxes/Agenda/`)** :
    - `DescriptionMetabox` (`includes/Metaboxes/Agenda/DescriptionMetabox.php`) : Rendu de la description et des paramètres de compétition.
    - `DetailsMetabox` (`includes/Metaboxes/Agenda/DetailsMetabox.php`) : Rendu des dates, horaires, lieux et calcul d'itinéraire/géolocalisation.
    - `ParticipantsMetabox` (`includes/Metaboxes/Agenda/ParticipantsMetabox.php`) : Rendu de la sélection filtrable des participants de la saison active.
    - `SaveHandler` (`includes/Metaboxes/Agenda/SaveHandler.php`) : Validation, assainissement des métadonnées, assignation des participants et génération des séries récurrentes.
    - `SeriesActions` (`includes/Metaboxes/Agenda/SeriesActions.php`) : Suppression ciblée ou intégrale de séries et messages d'administration.
    - `Manager` (`includes/Metaboxes/Agenda/Manager.php`) : Façade d'enregistrement et d'orchestration (~180 lignes).
  - **Formulaire Public de Préinscription (`includes/Shortcodes/RegistrationForm/`)** :
    - `FormView` (`includes/Shortcodes/RegistrationForm/FormView.php`) : Rendu HTML complet du formulaire (adulte, mineur, représentants, signature électronique, questionnaire de santé).
    - `SubmissionValidator` (`includes/Shortcodes/RegistrationForm/SubmissionValidator.php`) : Validation stricte des règles de saisie et des contraintes conditionnelles.
    - `SubmissionHandler` (`includes/Shortcodes/RegistrationForm/SubmissionHandler.php`) : Assainissement, création du post, métadonnées, génération des PDFs signés et notifications e-mails.
    - `RegistrationForm` (`includes/Shortcodes/RegistrationForm.php`) : Contrôleur et façade du shortcode (`[dame_fiche_inscription]`).

### Modernisation JavaScript ES2021 Vanilla (Suppression de la dépendance jQuery)
- **Migration intégrale vers ES2021 Vanilla (`src/js/public-agenda.js`, `src/js/public-single-event.js`, `src/js/admin-agenda-manager.js`, `src/js/admin-benevolat.js`, `src/js/admin-anniversaires.js`, `src/js/admin-test-send.js`)** :
  - Remplacement complet de jQuery (`$`, `$.ajax`, `$.post`, sélecteurs et manipulation DOM) par les APIs natives JavaScript standards (`fetch`, `FormData`, `querySelector`, `addEventListener`, `dataset`, `classList`, `Map`).
  - Suppression de la dépendance `jquery` dans les déclarations `wp_enqueue_script` PHP associées (`includes/Frontend/Assets.php`, `includes/Shortcodes/Agenda.php`, `includes/Shortcodes/Contact.php`, `includes/Metaboxes/Agenda/Manager.php`, `includes/Metaboxes/Benevolat/Manager.php`, `includes/Metaboxes/Message/TestSend.php`, `includes/Admin/Settings/Tabs/Anniversaires.php`, `includes/Admin/Pages/Mailing.php`).
  - Validation stricte ESLint WP / Prettier et régénération des fichiers minifiés dans `assets/js/`.

### Couche d'Accès aux Données & Repositories (`includes/Repositories/`)
- **Création et intégration du pattern Repository (`DAME\Repositories\`)** :
  - **`BenevolatRepository`** : Abstraction et centralisation des accès SQL à la table `{$wpdb->prefix}dame_benevolat_votes` (comptage distinct des inscrits, sauvegarde et suppression des choix), injecté dans l'API REST `Benevolat` et la liste d'administration `Admin\ListTables\Benevolat`.
  - **`TrackingRepository`** : Abstraction des accès à la table de suivi `{$wpdb->prefix}dame_message_opens` (enregistrement des pixels d'ouverture, statistiques uniques et cartographie d'ouvertures), injecté dans l'API REST `Tracker` et la page d'administration `MessageReport`.
  - **`AgendaRepository`** : Abstraction des requêtes SQL de relations de séries récurrentes (`_dame_recurrence_group_id`), injecté dans le service `Series_Manager`.
  - **`MemberRepository`** : Requêtes ciblées de résolution d'adhérents (recherche par code FFE, comptage par saison).

### Enums & DTOs PHP 8.4 (`includes/Enums/`, `includes/DTO/`)
- **Énumérations typées (Backed Enums)** :
  - **`Gender`** (`M`, `F`, `Autre`) : Gestion et normalisation de la civilité et du sexe.
  - **`HealthDocumentStatus`** (`none`, `attestation`, `certificate`) : Statut des attestations et certificats médicaux, intégré dans l'API REST `PreInscription` et la soumission du formulaire public.
  - **`CompetitionType`** (`non`, `individuel`, `equipe`) : Type de compétition d'agenda.
  - **`CompetitionLevel`** (`departemental`, `regional`, `national`, `international`) : Niveaux de compétition.
  - **`RecurrenceFrequency`** (`weekly`, `monthly`) : Fréquence de récurrence d'agenda.
- **Data Transfer Objects (`readonly class`) & Sérialisation** :
  - **`MemberProfileDTO`** : Encapsulation immuable et typée d'une fiche adhérent avec résolveur statique `from_post()` et méthode `to_array()`, intégré dans l'endpoint REST `Identities`.
  - **`AgendaEventDTO`** : Encapsulation immuable des événements d'agenda avec typage strict (coordonnées GPS, dates, Enums associés), méthode `to_array()`, intégré dans le contrôleur AJAX de l'Agenda `Shortcodes\Agenda`.
  - **`PreInscriptionDTO`** : Encapsulation immuable d'un dossier de préinscription avec méthode `to_array()`.

### Désinstallation & Cohérence des Données
- **Nettoyage complet à la désinstallation (`uninstall.php`, `includes/Admin/ListTables/Benevolat.php`)** :
  - Prise en compte des CPT `benevolat` et `benevolat_reponse` ainsi que de la table SQL `{$wpdb->prefix}dame_benevolat_votes` lors du nettoyage optionnel des données.
  - Suppression automatique du rôle personnalisé `staff` lors de la désinstallation (en complément de `membre` et `entraineur`).
  - Harmonisation des clés de colonnes dans la table d'administration du Bénévolat (`benevolat_votes`, `benevolat_shortcode`).

## [5.5.0] - 2026-09-27

### Agenda & Événements
- **Export des événements au format Excel Français (`DAME\Services\Agenda\Export`)** :
  - **Format Excel Français** : Génération de fichiers CSV compatibles Microsoft Excel avec encodage UTF-8 et BOM (`\xEF\xBB\xBF`), séparateur point-virgule (`;`), formatage des dates (`JJ/MM/AAAA`), des heures (`HH:MM`) et des décimales avec virgule (distances kilométriques).
  - **Sécurité anti-injection de formules** : Neutralisation systématique des cellules débutant par des caractères de commande (`=`, `+`, `-`, `@`).
  - **Données complètes exportées** : ID, Titre, Statut, Catégories, Date et heure de début/fin, Journée entière, Type et niveau de compétition, Intitulé et adresse complète du lieu (avec code postal et ville), Coordonnées GPS (Latitude/Longitude), Distance (km) et temps de trajet, Description nettoyée de balises HTML, Nombre et noms des participants inscrits, Indicateur de série récurrente et Auteur.
  - **Export dynamique depuis la liste d'administration (`includes/Admin/ListTables/Agenda.php`, `includes/Admin/Actions/Agenda.php`)** : Bouton « Exporter (Excel) » intégré à la barre d'outils et de filtres avec prise en compte instantanée des critères de sélection actifs (catégorie, plage mensuelle début et fin).
  - **Export global depuis la page Sauvegardes (`includes/Admin/Pages/Backups.php`, `includes/Services/Backup.php`)** : Ajout du formulaire d'export CSV dans la section Agenda.

### Préinscriptions & Adhésions
- **Calcul automatique des champs Département et Région (`_dame_department`, `_dame_region`)** :
  - **Validation & Basculement (`includes/Metaboxes/PreInscription/Actions.php`)** : Lors du basculement d'une préinscription en adhésion (création ou mise à jour), les champs département et région sont désormais automatiquement calculés et enregistrés sur la fiche adhérent à partir du code postal.
  - **Helpers centralisés (`includes/Services/Data_Provider.php`)** : Ajout des méthodes `get_department_from_postal_code()`, `get_region_for_department()` et `get_region_from_postal_code()` pour résoudre les codes départements (avec prise en charge des spécificités 2A/2B pour la Corse, 97X/988 pour l'Outre-mer et 06 pour Monaco) et leurs régions associées.
  - **Enregistrement & API REST (`includes/API/REST/PreInscription.php`, `includes/Metaboxes/PreInscription/Details.php`)** : Enrichissement automatique des métadonnées de préinscription dès la soumission via l'API REST ou l'enregistrement dans le back-office.
  - **Refactorisation des imports (`includes/Services/Backup.php`)** : Réutilisation des helpers `Data_Provider` pour l'enrichissement des contacts et adhérents importés via CSV.
  - **Nettoyage (`includes/Metaboxes/PreInscription/Reconciliation.php`)** : Suppression d'une balise fermante PHP superflue.

### Migration WordPress 7.1 & Qualité PHP 8.4 Strict
- **Passage aux Prérequis WordPress 7.1 & PHP 8.4 Strict (`dame.php`, `phpcs.xml`, `phpstan.neon`)** :
  - Rehaussement du prérequis WordPress à la version 7.1 (`Requires at least: 7.1` et `minimum_wp_version: 7.1`).
  - Déclaration stricte `declare(strict_types=1);` appliquée systématiquement sur 100% des fichiers PHP (54 fichiers normalisés).
  - Niveau d'analyse statique PHPStan rehaussé au niveau 7 (`level: 7`) avec zéro erreur sur l'ensemble du plugin.
  - Conformité PHPCS totale validée sur l'ensemble du plugin sans contournement de règles.
- **Optimisations Modernes WordPress 7.1** :
  - **HTML API / WP_HTML_Processor (`includes/Shortcodes/Agenda.php`)** : Traitement structuré et sécurisé des descriptions HTML tronquées sans regex fragile.
  - **Amorçage Groupé du Cache REST (`includes/API/REST/Identities.php`)** : Utilisation de `_prime_post_caches( $ids, true, true )` pour précharger en requêtes groupées les objets, métadonnées et termes associés des adhérents et préinscriptions (élimination des requêtes N+1).
  - **Délestage du Cache d'Options (`includes/Taxonomies/AgendaCategory.php`)** : Enregistrement des options de taxonomie avec `autoload: false` pour alléger la table d'options système `alloptions`.

## [5.4.1] - 2026-09-20

### Sauvegardes & Interopérabilité
- **Filtre d'extension des sauvegardes automatiques (`dame_scheduled_backup_attachments`)** :
  - Ajout du filtre `dame_scheduled_backup_attachments` permettant aux modules complémentaires (notamment ROI) d'attacher automatiquement leurs fichiers de sauvegarde au courriel quotidien envoyé par DAME.
  - Nettoyage automatique et dynamique de l'ensemble des pièces jointes temporaires après expédition de l'email.

## [5.4.0] - 2026-09-12

### Dématérialisation & Signature Électronique des Documents
- **Signature manuscrite intégrée au formulaire de préinscription (`[dame_fiche_inscription]`)** :
  - Intégration d'un canvas tactile et souris HTML5 pour recueillir la signature manuscrite lors des réponses négatives au questionnaire de santé FFE.
  - Cases à cocher d'engagement obligatoires (attestation sur l'honneur pour majeur, accord du responsable légal pour mineur).
  - Validation dynamique côté client et serveur empêchant la soumission si la signature ou les consentements requis sont manquants.
  - Incrustation haute précision de la signature manuscrite, de l'identité, de la date, de la commune et de l'empreinte d'audit (horodatage UTC et IP) sur le formulaire officiel FFE (`ffe_attestation_sante.pdf`) et sur l'autorisation parentale pour mineurs.
  - Téléchargement immédiat de l'exemplaire signé sur l'écran de confirmation post-soumission.
- **Gestion documentaire & Stockage sécurisé (`Document_Storage`)** :
  - Création du service `Document_Storage` isolant tous les PDFs générés dans `wp-content/uploads/dame-documents/` avec protection automatique `.htaccess` et `index.php`.
  - Duplication physique des fichiers signés (`Document_Storage::duplicate_file`) lors du transfert d'une préinscription vers la fiche adhérent, garantissant l'indépendance des cycles de vie et la pérennité des documents rattachés à la saison sportive (`_dame_doc_health_attestation_path_{season_id}`).
  - Nettoyage automatique des documents sur le serveur (`before_delete_post`) lors de la suppression d'une préinscription non retenue (conformité RGPD).
  - Consultation directe et téléchargement sécurisé des documents signés depuis l'administration dans les boîtes de métadonnées de la préinscription et de la fiche adhérent (`dame_download_doc`).
  - Possibilité pour l'administrateur d'importer manuellement des documents (PDF, JPG, PNG) pour remplacer ou compléter les attestations de la saison courante.

## [5.3.1] - 2026-09-11

### Correctifs & API REST
- **Rétablissement de l'exposition REST des métadonnées (`dame_agenda`, `adherent`, `dame_contact`)** :
  - Restauration du support `'custom-fields'` dans la définition des Custom Post Types afin de garantir la présence de l'objet `meta` dans les réponses JSON de l'API REST WordPress (`/wp-json/wp/v2/agenda`, `/wp-json/wp/v2/adherents`, `/wp-json/wp/v2/contacts`).
  - Résolution du bug d'affichage dans la PWA où les événements de l'agenda n'apparaissaient plus en mode liste ou calendrier en raison de métadonnées de dates manquantes.
  - Masquage propre de la métabox native superflue via `remove_meta_box( 'postcustom', ..., 'normal' )` dans les gestionnaires d'administration sans perturber le fonctionnement de l'API REST.

## [5.3.0] - 2026-09-11

### Ergonomie & Administration (Adhérents & Contacts)
- **Bouton de retour filtré (`edit_form_top`)** :
  - **Adhérents (`adherent`)** : Déplacement du bouton « Retour à la liste filtrée » au sommet de la page d'édition (`edit_form_top`), en dehors du panneau « Informations sur l'adhérent ».
  - **Contacts (`dame_contact`)** : Déplacement du bouton « Retour à la liste filtrée » au sommet de la page d'édition (`edit_form_top`), en dehors du panneau « Détails du contact ».

### Flux iCalendar (`dame_ical_feed`)
- **Gestion et personnalisation des flux iCalendar** :
  - **Identifiant / Slug personnalisable** : Ajout d'un champ dédié dans la métabox de configuration et support natif du slug pour définir précisément l'URL du flux (`/feed/agenda/{slug}.ics`).
  - **Indentation hiérarchique des catégories** : Affichage arborescent avec décalage visuel des sous-catégories dans la sélection de la métabox de configuration.
  - **Colonnes administratives personnalisées (`Admin\Columns\ICalFeed`)** : Affichage direct de l'URL d'abonnement (champ copiable en un clic) et de la liste des catégories incluses dans la liste d'administration des flux.
  - **Amélioration UX** : Message informatif guidant l'utilisateur lors de la création d'un nouveau flux (explication du nom et génération automatique de l'URL).

### Agenda & Événements Récurrents
- **Planification par lot d'événements récurrents (`dame_agenda`)** :
  - **Saisie de récurrences (Hebdomadaire & Mensuelle)** :
    - Mode hebdomadaire : intervalle de répétition personnalisable (toutes les $X$ semaines) avec sélection des jours de la semaine (Lundi à Dimanche).
    - Mode mensuel : règle ordinale (ex: *1er vendredi du mois*, *dernier samedi du mois*) ou jour fixe (ex: *le 15 de chaque mois*).
  - **Gestion stricte de la saison sportive (1er septembre au 31 août)** :
    - Calcul automatique de la date butoir maximale de la saison à partir de la date de début de l'événement initial.
    - Support complet de la planification anticipée au mois d'août de l'année $X$ pour la saison débutant en septembre $X$ et s'achevant le 31 août $X+1$.
    - Double condition d'arrêt : à la date de fin choisie par l'utilisateur (ou au nombre de séances demandé), plafonnée strictement à la fin de saison.
  - **Génération unitaire & Duplication intégrale** :
    - **Cycle de vie Brouillon / Publication** : L'enregistrement en brouillon (`draft`) ne sauvegarde que l'événement modèle et mémorise la configuration de récurrence sans générer de doublons. La création par lot des occurrences indépendantes (`Batch_Creator`) est déclenchée uniquement lors de la publication finale (`publish`).
    - Création de véritables posts `dame_agenda` indépendants dans la base de données lors de la publication, permettant de déplacer ou de supprimer des séances isolées (vacances scolaires, jours fériés) sans affecter la série.
    - Duplication fidèle de toutes les métadonnées : catégories `dame_agenda_category`, horaires, lieu, coordonnées GPS, calculs d'itinéraires et temps de trajet, participants et descriptions WYSIWYG.
    - Permaliens optimisés avec suffixe date `YYYYMMDD` (ex: `entrainement-jeunes-20240904`).
  - **Suppression sélective & Gestion de série (`Series_Manager`)** :
    - Rattachement de groupe via `_dame_recurrence_group_id`.
    - Action « Supprimer cet événement et les suivants » : supprime l'intégralité de la série si déclenchée depuis le premier événement, ou supprime uniquement les séances futures si déclenchée en cours d'année afin de préserver l'historique des séances passées.
    - Option de suppression globale de toute la série.
  - **Ergonomie & Nettoyage du formulaire d'édition (`dame_agenda`)** :
    - **Bouton de retour filtré** : Déplacement du bouton « Retour à la liste filtrée » au sommet de la page d'édition (`edit_form_top`), en dehors du panneau « Description ».
    - **Type de compétition obligatoire** : Validation stricte (indicateur visuel `*`, validation HTML5/JS et contrôle serveur PHP) et suppression de la pré-sélection par défaut.
    - **Suppression des Champs personnalisés natifs** : Retrait du support `'custom-fields'` pour masquer la métabox native superflue tout en préservant l'exposition des métadonnées via l'API REST.
  - **Architecture & Composants dédiés** :
    - Service de calcul pur : `DAME\Services\Agenda\Recurrence_Calculator`.
    - Service de création par lot : `DAME\Services\Agenda\Batch_Creator`.
    - Service de gestion/suppression : `DAME\Services\Agenda\Series_Manager`.
    - Composant d'interface métabox : `DAME\Metaboxes\Agenda\Recurrence_Metabox`.

## [5.2.2] - 2026-09-07

### Groupes d'adhérents & Apprentissage
- **Interopérabilité avec le module LMS ROI** :
  - **Helper `Group::get_groups_for_adherent`** : Exposition d'une méthode statique pour récupérer de façon optimisée les groupes actifs (`dame_group`) rattachés à un adhérent, facilitant l'assignation de cours ciblés par les entraîneurs.
- **Filtrage des participants insensible aux accents (`admin-agenda-manager.js`)** :
  - Normalisation Unicode NFD des caractères accentués dans le champ de recherche `#dame_participant_filter`, permettant par exemple de retrouver « Maëlle » en tapant « maelle ».

## [5.2.1] - 2026-09-04

### Préinscriptions & Responsables Légaux
- **Gestion des enfants devenus majeurs lors de la préinscription** :
  - **Rechargement et modification pour le responsable légal** : Résolution du cas où un parent ayant initié la préinscription d'un enfant atteignant la majorité (18 ans ou plus) ne pouvait plus recharger ni modifier sa fiche en raison de la suppression des métadonnées de représentant légal sur la préinscription.
  - **Autorisation par la fiche adhérent** : L'accès à la préinscription en attente (`find_pending_pre_inscription`) vérifie désormais si l'utilisateur connecté est autorisé sur la fiche `adherent` d'origine (en tant qu'adhérent ou représentant légal 1 ou 2), permettant ainsi de récupérer directement la préinscription liée (`_dame_adherent_id`).
  - **Enregistrement du dépositaire (`_dame_submitted_by_email` & `_dame_submitted_by_user_id`)** : Mémorisation systématique du compte connecté ayant soumis la préinscription, garantissant la visibilité et la reprise de la saisie par le parent dépositaire.
  - **Récupération optimisée dans `GET /dame/v1/my-identities`** : Prise en compte dans la requête de recherche des identifiants d'adhérents accessibles ainsi que du champ `_dame_submitted_by_email`, assurant que la préinscription apparaît bien comme saisie (`has_pre_inscription: true`) sur le profil du responsable légal.

## [5.2.0] - 2026-09-04

### Préinscriptions & API REST
- **Reprise et mise à jour des préinscriptions existantes (Anti-doublons PWA)** :
  - **Endpoint `POST /dame/v1/pre-inscription`** : Détection intelligente des préinscriptions en attente (`pending`). En cas de re-soumission pour un même adhérent ou un même enfant d'un foyer, le post existant est mis à jour (`wp_update_post`) avec actualisation de toutes les métadonnées au lieu de créer un doublon. Un e-mail spécifique de notification de mise à jour est envoyé au club.
  - **Enregistrement de `_dame_adherent_id`** : Les nouvelles préinscriptions enregistrent explicitement l'identifiant de l'adhérent rattaché, garantissant un lien direct et univoque.
  - **Rétrocompatibilité totale** : Les préinscriptions déjà présentes en base (sans `_dame_adherent_id`) sont automatiquement identifiées par le triplet (prénom, date de naissance, nom) associé à l'e-mail du compte connecté. Aucune préinscription existante n'est altérée ou perdue.
  - **Endpoint `GET /dame/v1/adherent-details`** : Lorsqu'une préinscription `pending` existe pour l'adhérent ciblé, les données renvoyées sont celles de sa préinscription récente (questionnaire santé, coordonnées actualisées, préférences) avec les indicateurs `is_pre_inscription: true` et `pre_inscription_id`.
  - **Endpoint `GET /dame/v1/my-identities`** : Détection globale en une seule requête des préinscriptions en cours. Enrichissement de chaque identité et membre associé avec `has_pre_inscription` et `pre_inscription_id`. Rattachement automatique des nouvelles fiches enfants en attente au profil du responsable légal.

## [5.1.0] - 2026-08-18

### Événements & Géolocalisation
- **Correction du calcul d'itinéraire et de distance dans l'Agenda** :
  - Rétablissement de l'écouteur d'événement sur le bouton « Calculer » dans l'écran d'édition d'événement (`dame-js-calc`, `admin-common.js`).
  - Prise en compte correcte des distances et durées nulles (`0.00 km`, `0 min`) lorsque l'événement a lieu à l'adresse du club.
  - Ajout du géocodage à la volée lors du clic sur « Calculer » si les coordonnées GPS ne sont pas encore renseignées mais qu'une adresse est saisie.
  - Amélioration des retours utilisateurs (état « Calcul en cours... », alertes en cas de coordonnées du club manquantes ou d'adresse introuvable).

### Imports & Contacts
- **Création du menu unifié « Import Manuel »** :
  - Renommage du menu *Import FFE* en *Import Manuel*.
  - Centralisation de l'ensemble des modules d'import CSV au même endroit :
    - Mise à jour des licences & classements FFE.
    - Importation des fiches adhérents (CSV).
    - Importation des contacts externes (CSV standard).
    - Importation des participants HelloAsso (CSV) avec exclusion automatique des adhérents.
    - Outil de détection et nettoyage sélectif des doublons Contacts / Adhérents.
- **Import HelloAsso des participants aux tournois (CSV)** :
  - Formulaire dédié avec choix de la catégorie cible (`dame_contact_type`).
  - Système de matching multicritère pour identifier et exclure automatiquement les adhérents du club lors de l'import :
    - Vérification de l'adresse email (adhérent ou représentant légal 1 et 2).
    - Normalisation et comparaison du couple Nom + Prénom (participant et payeur) avec les adhérents et leurs représentants légaux via `Utils::normalize_name()`.
    - Détection et extraction des numéros de licence FFE et FIDE via `Utils::extract_license_numbers()` depuis le texte saisi dans le formulaire HelloAsso.
  - Gestion multi-catégories des contacts existants : conservation des groupes/catégories précédents lors du rattachement à un nouveau groupe de tournoi.
- **Outil de Détection & Nettoyage sélectif des Doublons Contacts / Adhérents** :
  - Tableau interactif dans la page *Import Manuel*.
  - Détection automatique des contacts externes correspondant à un adhérent publié (par Email ou Nom/Prénom).
  - Affichage précis du motif de correspondance (distinction adhérent / représentant légal 1 / représentant légal 2) et lien direct vers la fiche adhérent correspondante.
  - Sélection unitaire ou groupée par cases à cocher et suppression sécurisée des contacts superflus.
- **Recentrage de la page « Sauvegardes et Restaurations »** :
  - Simplification de l'interface dédiée exclusivement aux sauvegardes / restaurations globales (`.json.gz`), exports CSV et sauvegardes d'agenda/site.

## Newsletter & Inscription Visiteurs
- **Système d'inscription à la Newsletter avec Double Opt-In** :
  - Ajout des shortcodes `[dame_newsletter]` et `[newsletter]` avec affichage en bouton déclencheur ouvrant une boîte modale accessible (Vanilla JS ES2021) ou formulaire en ligne (`layout="inline"`).
  - Validation sécurisée par email (Double Opt-In, durée de validité 48h) et protections anti-spam (Honeypot invisible, Nonce WP, assainissement strict).
  - Vérification automatique et intelligente des doublons :
    - Détection des adresses emails déjà enregistrées chez les adhérents ou leurs responsables légaux (1 et 2) avec message d'information immédiat.
    - Détection des contacts existants avec ajout automatique au groupe Newsletter sans duplication de fiche.
  - Création et mise à jour automatique des fiches `dame_contact` avec rattachement au groupe de contact cible et réactivation du consentement emailing.
- **Réglages Newsletter dans l'onglet Emails** :
  - Section dédiée dans *Options DAME > Emails* pour configurer le groupe de contact assigné (`dame_contact_type`), l'activation du Double Opt-In et la personnalisation des textes (sujet, contenu du mail de validation avec balises dynamiques, message de succès).

### Contacts & Sauvegardes / Imports
- **Import HelloAsso des participants aux tournois (CSV)** :
  - Ajout d'un formulaire dédié d'importation CSV des participants HelloAsso avec attribution d'une catégorie cible (`dame_contact_type`).
  - Système de matching multicritère pour identifier et exclure automatiquement les adhérents du club lors de l'import :
    - Vérification de l'adresse email (adhérent ou représentant légal 1 et 2).
    - Normalisation et comparaison du couple Nom + Prénom (participant et payeur) avec les adhérents et leurs représentants légaux via `Utils::normalize_name()`.
    - Détection et extraction des numéros de licence FFE et FIDE via `Utils::extract_license_numbers()` depuis le texte saisi dans le formulaire HelloAsso.
  - Gestion multi-catégories des contacts existants : conservation des groupes/catégories précédents lors du rattachement à un nouveau groupe de tournoi.
- **Outil de Détection & Nettoyage sélectif des Doublons Contacts / Adhérents** :
  - Intégration d'un tableau récapitulatif interactif dans la page *Sauvegardes et Import*.
  - Détection automatique des contacts externes correspondant à un adhérent publié (par Email ou Nom/Prénom).
  - Affichage précis du motif de correspondance (distinction adhérent / représentant légal 1 / représentant légal 2) et lien direct vers la fiche adhérent correspondante.
  - Sélection unitaire ou groupée par cases à cocher et suppression sécurisée des contacts superflus.

## [5.0.0] - 2026-08-14

### Qualité du Code & Conformité Standards
- **PHP CodeSniffer (PHPCS & PHPCBF)** :
  - Mise en conformité complète avec les règles `WordPress-Core`, `WordPress-Extra` et `WordPress-Docs`.
  - Refactorisation intégrale de `includes/Services/Backup.php` (élimination des 68 erreurs et des avertissements masqués).
  - Suppression du masquage d'erreurs artificiel au profit d'une sécurisation réelle à la source (`wp_unslash()`, `sanitize_key()`, `wp_json_encode()`, `WP_Filesystem`).
  - Utilisation systématique du placeholder `%i` avec `$wpdb->prepare()` pour la gestion sécurisée des noms de tables dynamiques (compatibilité WP 6.2+).
  - Documentation explicite et légitime de tous les cas d'utilisation directe de `$wpdb` (restaurations de sauvegardes nécessitant la préservation des identifiants d'origine).
  - Ajout des commentaires `/* translators: ... */` pour l'internationalisation des chaînes dynamiques.
  - Ajout de la déclaration des capacités personnalisées dans `phpcs.xml` (`edit_dame_messages`, `manage_dame_options`).
  - Sanitisation renforcée des entrées superglobales (`$_GET`, `$_POST`, `$_REQUEST`) avec `wp_unslash()`.
  - Échappement des affichages via `esc_html_e()` et sécurisation des redirections HTTP avec `wp_safe_redirect()`.
  - Normalisation des requêtes SQL complexes préparées et des annotations `phpcs:ignore`.
  - Remplacement des appels `date()` par `gmdate()` et typage strict des comparaisons dans `Upgrader.php`.
- **PHPStan** :
  - Validation du code au Niveau 6 (`phpstan.neon`) sur l'ensemble des 80 fichiers du projet sans aucune erreur (`0 error`).

### Packaging & Architecture
- **Transfert de l'installeur PWA vers `dame-pwa`** :
  - Suppression de l'enfilement des scripts/styles `public-pwa-installer` dans `includes/Frontend/Assets.php`.
  - Nettoyage des fichiers d'assets d'installation PWA devenus obsolètes dans `assets/` et `src/`.
- **Suppression du module Application Mobile (PWA)** :
  - Retrait des tâches de compilation et de bundling PWA du script de packaging (`script/package.cjs`).
  - Nettoyage des motifs et règles PWA obsolètes dans `.distignore` et `.gitignore`.

## [4.8.6] - 2026-08-09

### Application Mobile (PWA)
- **Composant d'En-tête Unifié d'Exercice (`ExerciseHeader.vue`)** :
  - Harmonisation de l'affichage supérieur des exercices (Types 1 à 16) avec métadonnées compactes (titre, type humain, chapitre/niveau) et panneau consigne/question avec badge de progression `x / N`.
  - Intégration du helper `formatChapitreNiveauLabel()` dans `stringUtils.ts` et tests unitaires Vitest associés.
- **Exercice Type 8 (Vision'checs) — Refonte Multi-Diagrammes & Rendu Responsive** :
  - Support de la structure API `config.diagrammes` (série de 4 diagrammes par exercice) avec rétrocompatibilité automatique.
  - Déduction dynamique du coup attendu depuis la flèche bleue FEN, orientation dynamique de l'échiquier selon le trait, et extraction des pièces via `fenUtils.ts`.
  - Grille compacte 4 colonnes sur mobile (`<=768px`) sous forme de badges de pièces horizontaux avec fond neutre uniforme et icônes SVG natives.
  - Dimensionnement dynamique de l'échiquier (`max-width: min(100%, calc(100vh - 230px))`) garantissant l'affichage sans défilement vertical sur mobile.
  - Tests unitaires Vitest dans `TypeVisionChecs.spec.ts`.
- **Exercice Type 1 (100 Commandements) — Support Séries QCM** :
  - Gestion des séries `config.qcms` avec rétrocompatibilité et validation de fin de série.
- **Affichage du type d'exercice dans la playlist des cours (`CoursPage.vue`)** :
  - Remplacement des labels de statut par le type de contenu (ex: "100 Commandements", "Vision'checs", "Cap ou pas Cap ?", "Leçon") via `getContenuTypeLabel()`.
- **Correctifs PWA** :
  - Élimination des entités HTML brutes (`decodeHtmlEntities()`) dans les titres.
  - Réinitialisation de l'état de réussite lors de la relecture d'un exercice dans `ContenuPage.vue`.

## [4.8.4] - 2026-07-31

### Back-office Admin
- **Agenda / Évènements (`dame_agenda`)** :
  - Tri par défaut systématiquement défini en ordre chronologique croissant (`ASC`) selon la date de début de l'évènement (`_dame_start_date`).
  - Pré-sélection automatique des filtres de dates :
    - **Mois et année de début** : positionnés sur le mois et l'année en cours (`wp_date('m')`, `wp_date('Y')`).
    - **Mois et année de fin** : positionnés sur le mois et l'année de l'évènement qui se déroulera le plus loin dans le futur.

### Application Mobile (PWA) & API REST Agenda
- **Agenda / Évènements** :
  - **Correction du chargement et de la pagination** :
    - Découplage de la gestion de l'en-tête HTTP `X-WP-TotalPages` (support majuscule/minuscule et fallback dynamique sur `data.length >= perPage`) afin de prévenir les blocages prématurés du défilement infini en mode authentifié.
    - Repositionnement de l'incrémentation de `upcomingPage` dans `AgendaPage.vue` après la récupération des données pour éviter de sauter les pages d'événements futurs.
    - Retrait de la restriction `status=publish` pour restituer l'intégralité des événements accessibles à l'utilisateur.
    - Exposition des en-têtes `X-WP-Total` et `X-WP-TotalPages` via le filtre `rest_pre_serve_request` dans `Post_Meta.php` pour le CORS REST API.
    - Amélioration de l'ancrage et du recentrage automatique (`scrollToCurrentEvent`) à l'ouverture de l'onglet sur l'événement le plus proche de la date du jour.
- **Audits Stores & En-têtes REST** :
  - Généralisation de la vérification insensible à la casse de l'en-tête `X-WP-TotalPages` dans `members.ts` et `contacts.ts`.
  - Migration de `fetch()` natif vers `safeFetch()` dans `NewsPage.vue` pour assurer le suivi transparent des sessions et jetons JWT.

- **Santé du Code & Consolidation des Utilitaires PWA** :
  - Centralisation et réutilisation du type `ExportColumn` entre `csvExport.ts` et `DataTable/types.ts`.
  - Typage strict `unknown` avec détection `error instanceof Error` dans le bloc `catch` de `safeFetch.ts`.
  - Suppression du fichier d'artéfact Windows obsolète `pwa/src/utils/desktop.ini`.
  - Structuration et extension des suites de tests unitaires Vitest : renommage d'`example.spec.ts` en `stringUtils.spec.ts`, et ajout des suites de tests `csvExport.spec.ts` (génération BOM UTF-8 `\uFEFF`, échappement guillemets, déclenchement téléchargement) et `safeFetch.spec.ts` (fetch HTTP, timeout `AbortController`, rafraîchissement silencieux JWT 401).
- **Standardisation des requêtes HTTP & Rafraîchissement JWT (`safeFetch`) dans les stores Pinia** :
  - Remplacement des appels `fetch` natifs restants par `safeFetch` dans `referenceData.ts` et `chess.ts` pour appliquer systématiquement la gestion des timeouts, le rafraîchissement transparent des jetons JWT et la prise en charge hors-ligne.
  - Suppression des vérifications manuelles `response.status === 401` et des déconnexions directes (`authStore.logout()`) dans `dashboard.ts`, `benevolat.ts`, `agenda.ts` et `apprentissage.ts` (5 blocs), afin d'autoriser la tentative de rafraîchissement automatique des jetons conformément à la Règle 6 de `AGENTS.md`.
  - Nettoyage des imports inutilisés (`useAuthStore`) dans `agenda.ts`.
- **Qualité du Code & Pagination WP REST (`wpApi.ts`)** :
  - Création du module utilitaire `src/utils/wpApi.ts` fournissant la fonction générique `fetchWpCollection<T>(path)`.
  - Gestion automatique des jetons JWT, détection et téléchargement multi-pages via `X-WP-TotalPages`, validation stricte du statut HTTP (`res.ok`), et suppression de ~120 lignes de code dupliqué dans les stores Pinia (`members.ts`, `contacts.ts`, `messages.ts`).
  - Implémentation d'une suite de tests unitaires Vitest dédiée dans `tests/unit/wpApi.spec.ts`.
- **Qualité du Code & Suite de Tests (`stringUtils`)** :
  - Extraction de la fonction d'élimination des accents `removeAccents` et création de `includesNormalized` dans le module utilitaire centralisé `src/utils/stringUtils.ts`.
  - Élimination de la duplication dans `DataTable.vue` et `AgendaPage.vue`.
  - Réparation et mise à niveau de la suite de tests unitaires `vitest` (`tests/unit/example.spec.ts`) pour valider la gestion des diacritiques français (`é`, `è`, `ê`, `à`, `ù`, `ç`, `ô`) et la recherche normalisée.
- **Nouveau Type d'Exercice (Echec'éval - Type 10)** :
  - Création du composant partagé `EvalViewer.vue` orchestrant 3 phases (questions interactives `yesno`/`evaluation` sur échiquier statique, exercice tactique via `<PuzzleViewer>`, et correction annotée via `<PgnViewer>`).
  - Création du composant d'aiguillage `TypeEchecEval.vue`.
  - Prise en charge et routage du type 10 dans `ContenuPage.vue`.
- **Nouveau Type d'Exercice (Destination finale - Type 16)** :
  - Création du composant partagé `TextOrderViewer.vue` s'appuyant sur `<ion-reorder-group>` native Ionic pour le réordonnancement par glisser-déposer de séquences de texte.
  - Création du composant d'aiguillage `TypeDestinationFinale.vue`.
  - Prise en charge et routage du type 16 dans `ContenuPage.vue`.
- **Nouveau Type d'Exercice (Jugement final - Type 15)** :
  - Création du composant partagé `JugementFinalViewer.vue` gérant la disposition adaptative (FLEX/GRID), l'animation en boucle de 3 plans PGN via `chess.js` (1 coup/1000ms avec pause de 2500ms et réinitialisation), la sélection interactive avec Toasts, et la bascule en phase d'explication via `PgnViewer`.
  - Création du composant d'aiguillage `TypeJugementFinal.vue`.
  - Prise en charge et routage du type 15 dans `ContenuPage.vue`.
- **Nouveau Type d'Exercice (Cap ou pas cap ? - Type 14)** :
  - Création du composant partagé `CapOuPasCapViewer.vue` supportant les modes QCM (lecture seule) et Move (interactif avec validation SAN et annulation du coup).
  - Création du composant d'aiguillage `TypeCapOuPasCap.vue`.
  - Prise en charge et routage du type 14 dans `ContenuPage.vue`.
- **Nouveau Type d'Exercice (Ouvre'boîte - Type 13)** :
  - Création du composant `TypeOuvreBoite.vue` adaptant les données d'exercice à une question unique pour les injecter dans le composant partagé `InteractiveQcmViewer`.
  - Prise en charge du type 13 dans `ContenuPage.vue`.
- **Nouveau Type d'Exercice (Qui suis-je ? - Type 12)** :
  - Création du composant partagé `QuiSuisJeViewer.vue` gérant la révélation progressive des indices et l'affichage adaptatif des 3 modes de réponse (Palette flex 2x6 avec rendu de pièces `chessground`, Échiquier vide interactif respectant le design plat strict `border-radius: 0; box-shadow: none;`, et QCM).
  - Création du composant aiguilleur `TypeQuiSuisJe.vue`.
  - Prise en charge du type 12 dans `ContenuPage.vue`.
- **Nouveau Type d'Exercice (Class'échecs - Type 11)** :
  - Création du composant `TypeClassEchecs.vue` transmettant les positions FEN et la consigne au composant partagé `OrderViewer`.
  - Prise en charge du type 11 dans `ContenuPage.vue`.

## [4.8.3] - 2026-07-27

### Application Mobile (PWA)
- **Intégration d'`eg-chessboard` v1.2.0 & Refonte de l'Encapsulation :**
  - **PGN & Historique** : Remplacement des accès privés `(boardApi as any).state` dans `PgnViewer.vue` par les méthodes publiques réactives `getCurrentComment()` et `getHistoryViewerState()`.
  - **Nettoyage & Lifecycle** : Utilisation de la méthode native `destroy()` de `BoardCore` lors du démontage de `DiagramViewer.vue` et appui sur l'auto-cleanup de `TheChessboard.vue`.
  - **Diagnostic & Échéphile** : Utilisation directe de `boardApi.getGameOverReason('fr')` et `getInCheckColor()` dans `boardApiWrapper.ts` et `PlayPage.vue`, éliminant les ré-instanciations redondantes de `new Chess(fen)`.
  - **Persistance des Formes & Exercices** : Activation déclarative de `:preserve-shapes-on-position-change="true"` sur `<eg-chessboard>` dans `ParcoursViewer.vue` pour maintenir les masques d'obstacles et objectifs pendant toute la séquence de coups.
  - **Disposition Responsive Paysage** : Utilisation de la prop `fit-container` (`fitContainer`) sur `<TheChessboard>` dans `PlayPage.vue` et `AnalysisPage.vue`, permettant de supprimer toutes les règles CSS invasives `:deep(.cg-wrap)`.
  - **Configuration Stockfish WASM** : Transmission propre de `wasmUrl` dans `StockfishConfig` (suppression de `(window as any).dameWasmUrl`).
  - **Typage Strict** : Utilisation des types racine ré-exportés (`Key`, `DrawShape`) pour éliminer tous les casts `as any` dans `PlacementViewer.vue`, `PuzzleViewer.vue` et `TypeMarcheHeros.vue`.

## [4.8.2] - 2026-07-22

### Application Mobile (PWA)
- **Intégration TanStack Table (`@tanstack/vue-table`) :**
  - Refonte complète des grilles d'administration (Adhérents `MembersPage`, Contacts `ContactsPage`, Messages `MessagesPage`, Bénévolat `BenevolatPage`) en composants réutilisables (`DataTable.vue`, `DataTableToolbar.vue`, `DataTablePagination.vue`).
  - Implémentation du moteur d'exportation universel CSV/Excel avec support UTF-8 BOM (`csvExport.ts`).
  - Intégration de la recherche multi-critères insensible aux accents et des filtres facettés dynamiques.
  - Tri spécialisé des catégories d'âge FFE (U8 -> Vétéran) et des statistiques d'ouverture de messages.
- **Navigation & Authentification :**
  - Remplacement du rechargement web (`window.location.reload()`) par `ionRouter.navigate('/tabs/home', 'root', 'replace')` lors du retour à l'espace public dans `AdminLayout.vue` pour réinitialiser la pile d'onglets Ionic sans détruire la SPA.
  - Sécurisation de `validateSession()` et `tryRefreshToken()` dans `auth.ts` pour empêcher les déconnexions automatiques intempestives lors d'interruptions réseau temporaires.
- **Optimisation de Build :**
  - Restructuration des paquets de vendeurs (`manualChunks` dans `vite.config.ts`) pour isoler `vue-vendor`, `ionic-vendor` et `tanstack-vendor`.

## [4.8.1] - 2026-07-18

### Application Mobile (PWA)
- **Nouveau Types d'Exercices :** 
  - Implénetation du type 7 : La Marche du Héros.


## [4.8.0] - 2026-07-18

### Application Mobile (PWA)
- **Apprentissage (Restriction & Isolation par Identité) :**
  - Restructuration de l'accès au module Apprentissage basé sur le rôle de l'utilisateur connecté via un appel découplé à `/roi/v1/config` (Option A).
  - Envoi automatique du header HTTP `X-Selected-Identity` dans toutes les requêtes d'Apprentissage (parcours, progression, contenu, validation) pour isoler les progressions de chaque membre ou parent au sein d'un même compte.
  - Masquage dynamique de l'onglet et restriction d'accès aux URLs d'apprentissage dans le routeur via un garde de navigation (`beforeEach`).
  - Correction de l'affichage du Hub d'apprentissage pour les testeurs / administrateurs autorisés (remplacement de la vérification stricte `isAdherent` par `canAccessApprentissage`).
- **Type d'exercice Partie Héros :** Création du composant `TypePartieHeros.vue` (Type 4) permettant de lire et de résoudre un scénario composé d'étapes de visualisation de parties (PGN) avec barre de contrôle de navigation (Début, Précédent, Suivant) et d'étapes de questions à choix multiples (QCM) sur des positions spécifiques avec validation par Toasts.
- **Progression d'apprentissage :** Implémentation de l'envoi de la progression des exercices terminés avec succès au backend WordPress (requête POST vers `/roi/v1/progression`). Ajout d'un tableau réactif `exercicesValides` dans le store `apprentissage` pour suivre et mettre à jour localement les exercices réussis sans rechargement.
- **Authentification & Redirection :** Correction du flux de connexion en restaurant l'écran de sélection de profil (`SelectPersonPage.vue`) en dehors de la structure des onglets (Tabs). L'API redirige maintenant vers `/select-person` si plusieurs identités sont détectées, ou directement vers `/tabs/profil` si un seul profil est rattaché au compte.
- **Profil Utilisateur :** Optimisation de l'affichage de la page de profil pour économiser de l'espace vertical (avatar et marges réduits), permettant aux boutons d'actions d'être visibles sur mobile sans défilement. Intégration d'un bouton de changement de profil dynamique qui s'affiche si le compte dispose de plusieurs identités.
- **Onglet Le Club (Navigation & Actualités) :**
  - Ajout d'un nouvel onglet « Actualités » en première position.
  - Renommage de la sous-section « Général » en « Agenda ».
  - Titre de la page dynamique s'adaptant à l'onglet actif.
  - Correction des redirections de détails et boutons de retour pour les actualités, l'agenda, les tournois et le bénévolat.
  - Liaison automatique des boutons de la page d'accueil vers les onglets correspondants via paramètres de requête (`tab`).
- **Espace Administration :**
  - Intégration d'un bouton de menu latéral (`ion-menu-button`) sur mobile pour toutes les pages d'administration.
  - Correction du surlignement de l'onglet actif pour les sous-pages et fiches de détails.
  - Synchronisation et réinitialisation de la pile de navigation de l'outlet lors des transitions entre l'espace public et l'administration pour éviter les conflits d'affichage.

## [4.7.5] - 2026-07-03

### Plugin WordPress (Backend)
- **E-mails d'anniversaire (Transition de saison) :** Alignement du moteur d'envoi d'e-mails (`send_wishes()`) sur la même logique de filtrage des saisons d'adhésion (`get_filtered_season_ids()`) lors de la période de transition (du 1er juillet au 31 octobre).

## [4.7.4] - 2026-07-03

### Plugin WordPress (Backend)
- **Anniversaires (Transition de saison) :** Prise en compte de la période de transition de saison d'adhésion (du 1er juillet au 30 octobre inclus) afin de remonter et combiner les anniversaires des membres des saisons `Saison XXXX-1/XXXX` et `Saison XXXX/XXXX+1` tout en assurant leur déduplication s'ils sont inscrits dans les deux.

## [4.7.3] - 2026-06-30

### Plugin WordPress (Backend)
- **Agenda (Synchronisation de date) :** Correction du bug de synchronisation entre la date de début et la date de fin lors de la saisie clavier en écoutant uniquement l'événement `blur` au lieu de `change` (évitant ainsi le format tronqué sur les années).
- **Agenda (Saisie des heures) :** Remplacement des listes déroulantes de choix de l'heure par des champs de saisie natifs HTML5 `<input type="time" step="900">` pour une saisie plus moderne et ergonomique par pas de 15 minutes.
- **Appel à bénévoles (Date par défaut) :** Pré-remplissage automatique lors de l'ajout d'une nouvelle date avec le lendemain de la date la plus récente déjà saisie.

## [4.7.2] - 2026-06-30

### Plugin WordPress & PWA
- **Mentions Légales :** Ajout de la mention de protection des données personnelles et de l'exercice des droits sous le bouton de validation du formulaire de préinscription (shortcode WordPress et PWA).

### Plugin WordPress (Backend)
- **Gestion des Consentements (Opt-out) :** Remplacement de l'opt-in de communication par e-mail par des cases d'opposition individuelles décochées par défaut pour l'adhérent (`dame_email_refuses_comms`) et ses représentants légaux (`dame_legal_rep_1_email_refuses_comms` / `dame_legal_rep_2_email_refuses_comms`).
- **Métabox PreInscription :** Ajout et prise en charge des cases à cocher d'opposition e-mail dans la métabox WordPress pour la visualisation et l'édition administrative.

### Application Mobile (PWA)
- **Formulaire de Préinscription :** Intégration de cases à cocher d'opposition (opt-out) pour l'adhérent et les représentants légaux avec support du retour à la ligne automatique (`ion-text-wrap`) pour éviter la troncature du texte.

## [4.7.1] - 2026-06-30

### Plugin WordPress (Backend)
- **Configuration REST PWA :** Ajout de la clé `current_season` (nom de la saison d'adhésion active) dans la réponse de l'API `/pwa-config`.

### Application Mobile (PWA)
- **Affichage Saison Active :** Intégration de la saison active sur les en-têtes de la page de préinscription et dans la carte d'action de la page d'accueil (ex: `Préinscription Saison 2026/2027`).
- **Correction Liens PDF Questionnaire :** Résolution d'un bug d'URL 404 en éliminant le suffixe `/wp-json` pour pointer proprement vers les documents de questionnaire de santé physiques du plugin.

## [4.7.0] - 2026-06-29

### Plugin WordPress (Backend)
- **API REST (Préinscription) :** Création du contrôleur REST `PreInscription.php` gérant la soumission du formulaire, le chargement sécurisé des détails d'un adhérent et les téléchargements des PDF (attestations de santé et autorisations parentales).
- **Vérification d'Adhésion en cours :** Ajout de la clé `already_registered` (basée sur la saison active) dans la réponse de l'API `/my-identities` pour filtrer les membres déjà à jour.

### Application Mobile (PWA)
- **Formulaire de Préinscription :** Recréation du formulaire WordPress au sein de la PWA (`PreInscriptionPage.vue`) avec gestion dynamique Majeurs/Mineurs et autocomplétion des adresses (GéoPortail/IGN) et des lieux de naissance (geo.api.gouv.fr).
- **Gestion Unifiée des Cibles :** Proposition d'une liste unique fusionnant l'utilisateur connecté et l'ensemble de ses enfants associés avec indication d'état (`✅ Rempli`).
- **Nommage des Documents :** Personnalisation automatique des noms des PDF téléchargés intégrant le NOM et le Prénom de l'adhérent.
- **Optimisation Interface & Filtres :** Résolution des erreurs de sessions expirées (refresh automatique en cas de 401), suppression de l'effet de clignotement de la carte d'action sur la page d'accueil, et masquage automatique si tout le foyer est déjà inscrit pour la saison active.

## [4.6.2] - 2026-06-24

### Plugin WordPress (Backend)
- **Barre d'outils d'administration (Toolbar) :** Correction de l'erreur de permissions (« droit insuffisant ») sur le raccourci « Envoyer un message » en rectifiant son URL (`admin.php?page=dame-mailing`). Transition des vérifications de rôles codés en dur vers l'utilisation de la capacité `edit_dame_messages`, et sécurisation du bouton de sauvegarde manuelle en le masquant si l'utilisateur n'a pas la capacité `manage_options`.

### Application Mobile (PWA)
- **Authentification (Renouvellement de session) :** Implémentation du rafraîchissement silencieux du jeton JWT (`/auth/refresh`) lorsque l'application revient au premier plan ou est relancée. Cela permet d'éviter les déconnexions intempestives et répétitives après l'expiration de la session courte de base (ex: 60 minutes) tout en s'appuyant sur la fenêtre de rafraîchissement globale (ex: 2 semaines) configurée côté serveur.

## [4.6.1] - 2026-06-21

### Plugin WordPress (Backend)
- **Manifest Dynamique :** Interception de `/dame-manifest.json` pour générer à la volée le manifest de la PWA à partir du titre et du logo du site WordPress.
- **Invitation à l'installation (Bannière) :** Ajout d'un système d'invitation à l'installation sur tout le site WordPress avec bannière premium (effet glassmorphism, support du mode sombre).
- **Logique d'installation :**
  - **Android/Chromium :** Interception de l'événement `beforeinstallprompt` avec bouton « Installer ».
  - **iOS/Safari :** Infobulle d'aide étape par étape (Partage -> Sur l'écran d'accueil) avec cooldown de 7 jours (sauvegardé en `localStorage`).
  - **Service Worker :** Enregistrement automatique du Service Worker de la PWA sur le frontend WordPress.

### Application Mobile (PWA)
- **TanStack Query (Vue Query) :** Migration complète des requêtes et de la mise en cache réseau (news, agenda, bénévolat, dashboard, adhérents, contacts, messages, reference data) avec persistance locale pour un mode hors-ligne fluide.
- **Sécurité (Connexion) :** Remplacement des requêtes par le SDK `simple-jwt-login`, déconnexion automatique en cas de token expiré ou invalide, et blocage d'accès immédiat (avec révocation du token) pour les comptes n'ayant pas validé leur e-mail (rôle `subscriber` unique).
- **Correctifs :** Correction de l'affichage vide des onglets d'administration (adhérents, contacts, messages) et des actualités/bénévolats en mode déconnecté en supprimant les blocages liés à `initialData`. Résolution de l'erreur d'injection de contexte lors de l'appel du client de requête TanStack hors setup Vue.

## [4.6.0] - 2026-06-04

### Plugin WordPress (Backend)
- **Détection du module ROI :** Ajout de l'endpoint REST `/dame/v1/pwa-config` permettant de savoir si le plugin ROI (apprentissage) est actif et d'exposer l'URL absolue de ses assets.
- **Optimisation de la taille du plugin :** Externalisation de Stockfish vers le plugin ROI. Allègement du livrable DAME de 7,3 Mo par la suppression des fichiers physiques WASM et JS.
- **API REST (Identités) :** Correction de l'absence du champ `member_id` dans la réponse de l'endpoint `/dame/v1/my-identities` pour les membres physiques.

### Application Mobile (PWA)
- **Migration JWT (Simple JWT Login) :** Adaptation du store d'authentification PWA pour supporter la transition vers le plugin *Simple JWT Login*. Mise à jour de l'endpoint d'authentification (`/simple-jwt-login/v1/auth`) et fiabilisation de la récupération du profil utilisateur et des rôles depuis l'API WordPress native.
- **Configuration API Locale :** Remplacement de l'adresse de l'API locale par `dev.local` dans la configuration de développement.
- **Gestion dynamique de l'Échiquier :** Masquage complet du bouton d'accès au jeu "Jouer une partie" si le module ROI n'est pas actif sur le site.
- **Chargement dynamique de Stockfish :** Modification de `PlayPage.vue` pour instancier les Workers Web en utilisant l'URL d'assets fournie dynamiquement par le plugin ROI.
- **Cache dynamique Workbox :** Configuration de la stratégie `CacheFirst` (`runtimeCaching`) dans le Service Worker pour intercepter et stocker localement le binaire de Stockfish issu du plugin ROI lors de la première connexion en ligne.
- **Garde de navigation (Router) :** Sécurisation des routes `/play` et `/analysis` en interdisant leur accès si le module ROI est inactif.
- **Sauvegarde et suivi des parties d'échecs :** Intégration de la sauvegarde automatique des parties d'échecs terminées vers le plugin ROI pour les profils adhérents (type `member`), avec gestion de file d'attente locale (`localStorage`) pour le mode hors ligne et synchronisation automatique.
- **Fin de partie définitive :** Blocage de l'annulation de coups (bouton Oups) dès que la partie est terminée.

### Outillage & Automatisation
- **Script de Packaging Node.js :** Remplacement du script shell obsolète `package.sh` par un script Node.js multiplateforme moderne `script/package.cjs`.
- **Intégration LocalWP :** Auto-détection intelligente et support automatique des environnements de développement PHP et Composer de l'application *Local* (LocalWP) sur Windows et macOS.
- **Chargement dynamique d'extensions :** Résolution des erreurs d'environnement PHP (notamment l'absence d'OpenSSL CLI sur Windows) via le chargement à la volée des extensions PHP de l'instance LocalWP lors de la phase de packaging.
- **Gestion d'exclusions :** Amélioration du mécanisme d'exclusion de dossiers (ex: exclusion récursive propre du dossier `pwa/node_modules/` via l'extension du support des motifs `.distignore` se terminant par `/`).

## [4.5.8] - 2026-06-01

### Plugin WordPress (Backend)
- **Conservation des Filtres :** Implémentation du mécanisme de retour à la liste filtrée pour les Adhérents, Événements, Appels à bénévoles et Messages. Mémorisation de l'URL dans le profil utilisateur (`user_meta`).
- **Bouton de retour :** Rendu visuel d'un bouton moderne et premium avec effet de survol dynamique et micro-animations.
- **Colonnes & Filtres :**
  - Ajout de la colonne "Civ." (Civilité) pour les listes Adhérents et Contacts.
  - Ajout d'un filtre par civilité ("Monsieur", "Madame", "Non précisé") pour les listes Adhérents et Contacts.
  - Suppression du filtre obsolète de statut d'adhésion sur les Adhérents.
  - Suppression du filtre obsolète de date sur les Contacts.

## [4.5.7] - 2026-06-01

### Plugin WordPress (Backend)
- **Personnalisation :** Ajout du tag `[CIVILITE]` qui se résout en "Monsieur" ou "Madame" selon le sexe.
- **Contacts :** Ajout du champ "Sexe" (Masculin, Féminin, Non précisé) dans les fiches contact.
- **Migration :** Initialisation automatique du sexe des contacts existants à "Non précisé" lors de la mise à jour en version 4.5.7.

### Application Mobile (PWA)
- **Fiche Contact :** Affichage dynamique du sexe (genre) au-dessus du prénom et du nom du contact si renseigné.

## [4.5.6] - 2026-05-27

### Plugin WordPress (Backend)
- **Version Bump :** Passage du plugin en version 4.5.6 pour s'aligner sur les évolutions majeures de l'application mobile.

### Application Mobile (PWA)
- **Progressive Web App (PWA) :** Implémentation complète via `vite-plugin-pwa` permettant l'installation sur l'écran d'accueil et la mise en cache de l'interface et du moteur de jeu.
- **Mode Hors-Ligne (Jeu) :** L'espace de jeu et l'analyse fonctionnent désormais à 100% hors connexion grâce au moteur Stockfish WASM local.
- **Persistance des Données :** Intégration de `pinia-plugin-persistedstate` pour sauvegarder localement les sessions, le contenu de l'agenda, les contacts et l'état des parties en cours.
- **Espace de Jeu (Échecs) :** Nouveau layout responsive optimisé pour iPad et iPhone (mode paysage) avec panneau latéral d'action et mini-interface.
- **Suivi de Performance :** Les compteurs d'aide ("Aide") et d'annulation ("Oups !") sont sauvegardés en temps réel.
- **Cache de Page Intelligent :** Téléchargement proactif du contenu HTML des tournois pour garantir une disponibilité "zéro délai" hors-ligne.
- **Sécurité et Stabilité :** Utilitaire `safeFetch` avec timeout, blocage des appels réseau en mode déconnecté et correction des bugs de rotation d'écran sur l'échiquier.

## [4.5.5] - 2026-05-26

### Plugin WordPress (Backend)
- **Sécurité (Inscription) :** [security fix] Correction d'une faille critique permettant de contourner la vérification d'e-mail. Les nouveaux inscrits reçoivent désormais le rôle `subscriber` par défaut et sont promus au rôle `membre` uniquement après validation du jeton envoyé par e-mail.
- **Logique Métier (Catégories) :** Correction de l'oubli du suffixe "F" pour les catégories d'âge adultes (SéniorF, Sénior+F, VétéranF) pour les membres de sexe féminin. Mise à jour automatique des filtres admin et de l'API REST associée.
- **API REST (Données) :** Nouvel endpoint `department-region-mapping` permettant de récupérer la relation complète entre départements et régions pour optimiser les filtres dynamiques côté client.

### Application Mobile (PWA)
- **Tri des Adhérents :** Nouveau sélecteur de tri par Nom (A-Z/Z-A) et par Catégorie d'âge (respectant l'ordre sportif U8 -> Vétéran) sur la page des adhérents.
- **Filtrage des Contacts :** Ajout de filtres par Région et par Département sur la page des contacts.
- **Données de Référence :** Intégration d'un nouveau store `referenceData` pour récupérer dynamiquement les régions, départements et leur mapping depuis WordPress.
- **Mapping Intelligent :** Filtrage dynamique de la liste des départements en fonction de la région sélectionnée et vice-versa.
- **Interface des Filtres :** Passage des sélecteurs (Saison, Tri, Région, etc.) en mode `action-sheet` pour une meilleure lisibilité sur mobile des intitulés longs.
- **Uniformisation UI :** Utilisation d'une grille Ionic (`ion-grid`) pour aligner tous les filtres sur une seule ligne dans le header, optimisant l'espace vertical.
- **Sécurité (XSS) :** Migration massive de `v-html` vers une nouvelle directive personnalisée `v-safe-html` utilisant `DOMPurify` pour prévenir l'injection de scripts malveillants tout en préservant les composants Ionic autorisés.
- **Sécurité (Accès) :** Renforcement du contrôle d'accès sur les routes administratives via le router Vue (`requiresAdmin`), empêchant les utilisateurs non autorisés d'accéder aux données sensibles.
- **Optimisation de Rendu :** Amélioration de la directive `v-safe-html` avec une détection de changement de valeur, supprimant les recalculs et manipulations du DOM inutiles.

## [4.5.4] - 2026-05-25

### Plugin WordPress (Backend)
- **API REST (Adhérent) :** Exposition de nouveaux champs méta (`_dame_fide_id`, `_dame_elo_standard`, `_dame_elo_rapide`, `_dame_elo_blitz`) pour consommation par la PWA.
- **API REST (Catégorie d'Âge) :** Ajout d'un champ calculé `dame_age_category` utilisant la logique métier centralisée pour une cohérence parfaite entre Web et Mobile.
- **Qualité de Code :** Correction de l'intégralité des erreurs PHPStan (Level 6) : typage strict des itérables, suppression de code mort et sécurisation des manipulations DOM.

### Application Mobile (PWA)
- **Section Licence :** Création d'une nouvelle section dédiée dans la fiche adhérent regroupant les informations sportives.
- **Classements ELO :** Affichage stylisé des indices Standard, Rapide et Blitz sur une seule ligne via une grille de badges.
- **Données FFE & FIDE :** Intégration du numéro de licence FFE (avec type) et de l'identifiant FIDE côte à côte.
- **Catégorie d'Âge :** Affichage de la catégorie (ex: U12, Sénior) dans la section Identité et ajout de badges visuels dans la liste globale.
- **Organisation de la Fiche :** Extraction des données de licence de la section Identité pour clarifier le profil sportif.

## [4.5.3] - 2026-05-22

### Plugin WordPress (Backend)
- **Correction ELO :** Fiabilisation de l'extraction des classements sur le site FFE (remplacement des espaces insécables au lieu de la troncature) pour préserver la lettre d'indice (ex: "1299 E").
- **Optimisation Batch :** Ajout d'une limite de sécurité à 10 recherches d'ID FIDE par exécution quotidienne pour prévenir les timeouts PHP.

### Application Mobile (PWA)
- **Espace de Jeu (Échecs) :** Intégration complète d'un échiquier interactif contre l'IA (Stockfish 18).
- **Moteur Stockfish :** Support via Web Worker avec force ajustable de 1320 à 2800 ELO.
- **Système de Suggestion :** Nouveau moteur d'IA proposant le meilleur coup via une flèche visuelle.
- **Suivi de Performance :** Compteurs d'annulations et de coups parfaits ; affichage dynamique du matériel capturé.
- **Vue d'Analyse :** Page dédiée pour consulter l'historique complet des coups (tableau 3 tours par ligne) avec navigation interactive.
- **UI/UX :** Stabilisation de l'échiquier (layout Flexbox) et retrait du plugin legacy (cibles es2022).

## [4.5.2] - 2026-05-22

### Application Mobile (PWA)
- **Agenda (Infinite Scroll) :** Correction d'une boucle infinie d'appels API lors du défilement. Détection automatique de fin de liste pour désactiver le chargement.

## [4.5.1] - 2026-05-22

### Plugin WordPress (Backend)
- **Synchronisation FFE Automatisée :** Création d'un service de batch (`FFESyncBatch`) remplaçant les scripts externes. Synchronisation quotidienne à 12:00 via WP-Cron (ELOs, Licences, ID FIDE).
- **Import CSV FFE :** Nouvel outil d'import manuel avec algorithme de correspondance à double niveau (Licence, puis Nom normalisé).
- **API REST (Identités) :** Refonte complète de la logique `my-identities` appliquant 4 règles métier pour supporter les comptes familiaux (un seul email pour plusieurs profils).
- **API REST (Données Sportives) :** Inclusion systématique des 3 classements ELO et du prénom du joueur.
- **Interface Adhérent :** Mise à jour de la metabox "Classification" intégrant les champs ELO et FIDE en lecture seule.
- **Réglages :** Ajout de l'identifiant de référence du club (ID FFE) dans l'onglet Association.
- **Corrections :** Suppression d'erreurs de syntaxe PHP et mise en conformité PHP 8.4 des appels `fgetcsv`.

### Application Mobile (PWA)
- **Classements ELO Dynamiques :** Affichage des indices Standard, Rapide et Blitz sur la page d'accueil pour les adhérents connectés.
- **Gestion des Familles (ELO) :** Support de l'imbrication des membres rattachés permettant aux responsables légaux de voir les classements de tous leurs enfants.
- **Interface Adaptive :** Double mode d'affichage (Grille horizontale pour les joueurs seuls, Liste alignée pour les familles).
- **Sécurité des Sessions :** Purge systématique de toutes les données privées lors de la déconnexion.
- **Robustesse Bénévolat :** Refonte de la détection de participation avec vérification stricte des identités.
- **UI/UX :** Optimisation du cycle de vie des pages Ionic et condensation de l'affichage famille.

## [4.5.0] - 2026-05-18

## 4.4.6a - 2026-05-17
### Ajout
- **REST API (Agenda) :** Amélioration du filtrage par date pour inclure les événements "en cours" (ceux ayant commencé dans le passé mais finissant aujourd'hui ou plus tard).
- **Application Mobile (PWA) :** Support complet pour les événements "en cours" et système de dédoublonnage automatique dans l'Agenda.

### Modifié
- **Application Mobile (PWA) :** Refonte de la fusion des données (store) pour une meilleure stabilité du cache et persistance globale de l'état de la pagination.

## 4.4.6 - 2026-05-16
### Ajout
- **Système d'Inscription (REST API) :** Implémentation d'un nouvel endpoint `POST /dame/v1/register` permettant aux membres du club de créer leur propre compte utilisateur WordPress.
- **Vérification par Email :** Mise en place d'un système de jetons de vérification envoyés par e-mail avec redirection automatique vers la PWA après validation.
- **Sécurité (Connexion) :** Restriction de l'accès aux comptes non vérifiés via le filtre `wp_authenticate_user`, avec une exception pour les rôles `Membre` ou supérieurs.
- **Gestion Multi-Identités (REST API) :** Création de l'endpoint `GET /dame/v1/my-identities` permettant à un utilisateur de récupérer toutes les fiches adhérents liées à son adresse e-mail.
- **Application Mobile (PWA) :** Implémentation d'un système de sélection de profil pour les comptes familiaux (un email pour plusieurs adhérents/responsables).
- **Application Mobile (PWA) :** Création de `SelectPersonPage.vue` permettant de choisir l'identité active après la connexion.
- **Application Mobile (PWA) :** Ajout de la fonctionnalité de rafraîchissement par tirage vers le bas (Pull-to-refresh) sur la page d'accueil.
- **Application Mobile (PWA) :** Création de la page `RegisterPage.vue` liée au nouvel endpoint d'inscription.
- **Application Mobile (PWA) :** Mise en place d'un système de synchronisation automatique rafraîchissant les données lors des changements de session.

### Modifié
- **Sécurité des Rôles (PWA) :** Refonte de la détection des droits incluant le rôle `Entraineur` et isolant strictement le rôle `Membre` des fonctions de gestion.
- **Stabilité API REST (PWA) :** Forçage du contexte `view` pour l'Agenda et les Sondages afin d'éliminer les erreurs 403 Forbidden.
- **Interface (PWA) :** Optimisation du header pour l'affichage dynamique de l'identité (nom et rôle) avec support des noms longs et suppression des dépendances restrictives.
- **Sécurité (Toolbar) :** Restriction de l'affichage de la barre d'outils DAME aux seuls rôles d'encadrement (Staff, Entraineur, Admin), masquage pour les Abonnés et Membres.

### Correction
- **Qualité Code (Adherent Matcher) :** Fiabilisation de la recherche d'adhérents par email et conformité stricte PHP 8.4.
- **REST API (Validation) :** Correction d'une erreur fatale `ArgumentCountError` dans les callbacks de validation des routes REST.
- **Sauvegardes (Restauration) :** Correction critique de la restauration des rôles utilisateurs (mapping dynamique du préfixe de base de données) garantissant la conservation des droits après import.
- **Redirection PWA :** Refonte de la redirection après vérification d'email pour utiliser l'URL dynamique du site au lieu d'une URL locale.
- **Application Mobile (PWA) :** Résolution du bug de masquage des titres de sondages pour les utilisateurs non connectés.
- **Application Mobile (PWA) :** Correction de l'absence de nom pour les comptes administrateurs purs via une récupération forcée du profil complet.
- **Application Mobile (PWA) :** Suppression d'un fallback de sécurité qui accordait par erreur des droits d'administration au rôle "Membre".
- **Application Mobile (PWA) :** Correction du bug de l'état persistant sur la page d'inscription après deconnexion.

## 4.4.5 - 2026-05-15
### Ajout
- **Optimisation REST API (Agenda) :** Implémentation du filtrage par date côté serveur via les nouveaux paramètres `after_date` et `before_date` pour l'endpoint `/wp-json/wp/v2/agenda`.
- **Tri Chronologique (REST) :** Autorisation du paramètre `orderby=meta_value` pour l'agenda, permettant un tri précis basé sur la date de début de l'événement (`_dame_start_date`).
- **Application Mobile (PWA) :** Implémentation d'une pagination réelle et bidirectionnelle (Infinite Scroll Top/Bottom) pour l'Agenda.
- **Application Mobile (PWA) :** Optimisation réseau exploitant les nouveaux filtres backend pour minimiser les transferts de données.

### Modifié
- **Application Mobile (PWA) :** Amélioration de l'UX avec repositionnement automatique sur "Aujourd'hui" et mémorisation intelligente de la position de défilement au retour des détails.
- **Application Mobile (PWA) :** Optimisation des performances DOM avec limitation de l'affichage initial à 20 événements.

### Correction
- **Application Mobile (PWA) :** Résolution d'erreurs critiques (`ReferenceError`, warnings Vue `IonButtons`) et nettoyage complet des imports inutilisés.

## 4.4.4 - 2026-05-14
### Ajout
- **API REST (PWA Menu) :** Création d'un nouvel endpoint `dame/v1/pwa-menu` permettant de récupérer les éléments du menu "Menu_PWA" avec support de la hiérarchie (ID, Parent, Object ID, Title, Order).
- **Application Mobile (PWA) :** Refonte complète de la navigation avec séparation des accès Public (Actualités, Agenda, Tournois) et Privé (Staff).
- **Application Mobile (PWA) :** Mode "Administration" permettant au staff de basculer vers les outils de gestion via un interrupteur dans la barre d'onglets.
- **Application Mobile (PWA) :** Nouveau Dashboard Public offrant une vue synthétique des nouvelles, événements et sondages.
- **Application Mobile (PWA) :** Module d'Actualités (`NewsPage` et `NewsDetailPage`) avec recherche et filtrage par catégorie.
- **Application Mobile (PWA) :** Affichage dynamique des pages WordPress (`GenericPage`) avec interception intelligente des liens internes.
- **Application Mobile (PWA) :** Menu des Tournois dynamique basé sur l'endpoint REST `pwa-menu`.
- **Application Mobile (PWA) :** Intégration native des formulaires d'inscription HelloAsso.

### Modifié
- **Application Mobile (PWA) :** Migration des actions de profil vers le header global et mise à jour des actifs (icônes maskables, splash screens).
- **Application Mobile (PWA) :** Gestion fine des rôles (`administrator`, `editor`, `staff`) pour la sécurisation du mode Admin.

### Correction
- **Qualité Code (Data Endpoints) :** Correction de plusieurs erreurs PHPDoc et types de retour dans la classe `Data_Endpoints` pour une conformité totale avec PHPStan Level 6.
- **Application Mobile (PWA) :** Correction de bugs critiques de navigation, de stabilité (TypeError au logout) et de réactivité de l'interface.
- **Application Mobile (PWA) :** Nettoyage de l'interface (suppression des boutons d'ajout non fonctionnels).

## 4.4.3 - 2026-05-10
### Ajout
- **Mailing (Envois cumulés) :** Conservation de l'historique complet des destinataires lors d'envois multiples pour un même message, permettant un suivi précis sur le long terme.

### Modifié
- **Mailing (Personnalisation) :** Amélioration de la gestion des balises `[NOM]`, `[PRENOM]` et `[AGE]` dans la file d'attente globale SMTP avec récupération intelligente des données (distinction entre l'adhérent et son représentant légal selon l'e-mail).
- **Mailing (Formatage) :** Utilisation systématique des utilitaires de formatage `Utils` pour les noms et prénoms dans tous les contextes d'envoi et de génération de documents (PDF).

### Correction
- **Fiabilité de l'identité :** Ajout d'un fallback automatique sur le "Nom de naissance" si le "Nom d'usage" est manquant pour éviter les titres de fiches et les balises de mailing vides.
- **Rapports de Mailing :** Correction de la perte d'historique des destinataires lors de renvois successifs d'un même message.
- **Mailing (Filtrage) :** Fiabilisation du marquage des messages reçus (`_dame_message_received`) pour le bon fonctionnement du filtrage incrémental lors des envois groupés.
- **Authentification** : Correction du bug de "Silent Fetching" qui ne se déclenchait plus après une nouvelle connexion (migration du pré-chargement vers le hook `onIonViewWillEnter` d'Ionic).
- **Sécurité & Cache** : Implémentation d'un nettoyage complet de tous les stores Pinia (`clearData`) lors de la déconnexion pour éviter la persistance de données entre deux sessions.
- **Gestion des Sessions** : Centralisation de la logique de déconnexion (`authStore.logout()`) lors de la détection d'une session expirée (erreur 401) dans tous les stores de données.

## 4.4.2 - 2026-05-09
### Ajout
- **Application Mobile (PWA) :** Création des vues détaillées pour l'Agenda (carte GPS intelligente), les Contacts (actions directes), les Sondages (système d'accordéons) et les Messages (rapports statistiques).
- **Application Mobile (PWA) :** Implémentation d'un système de pré-chargement global et mise en cache via Pinia (`DashboardStore`) pour une navigation fluide.
- **Application Mobile (PWA) :** Intégration de l'identité visuelle (Logo Queen SVG) et harmonisation des en-têtes fixes.
- **Optimisation de l'Agenda (REST) :** Ajout du champ `_dame_agenda_description_html` pour le type `dame_agenda`, fournissant une version auto-formatée (via `wpautop`) de la description pour un affichage direct dans la PWA.

### Modifié
- **Application Mobile (PWA) :** Migration complète de l'architecture vers Pinia avec gestion du "Silent Refresh" et mémorisation de la position de défilement.

### Sécurité
- **Protection des données (Sauvegardes) :** Exclusion automatique du mot de passe SMTP (`smtp_password`) des fichiers de sauvegarde JSON afin de renforcer la sécurité des identifiants serveurs.

### Correction
- **Application Mobile (PWA) :** Résolution d'un bug de blocage du chargement (spinner infini) et support multi-ligne pour les titres longs sur iOS.

## 4.4.1 - 2026-05-09
### Modifié
- **Application Mobile (PWA) :** Harmonisation visuelle des icônes de contact et réorganisation des cartes (adhérents et représentants légaux) pour donner la priorité aux informations de communication.
- **Application Mobile (PWA) :** Fiabilisation du déploiement en sous-dossier WordPress via l'utilisation de chemins relatifs et du mode `HashHistory`.

### Correction
- **Application Mobile (PWA) :** Correction de l'affichage des icônes de contact pour les représentants légaux.

## 4.4.0 - 2026-05-09
### Ajout
- **API REST Native (Support PWA) :** Activation du support de l'API REST WordPress pour tous les Custom Post Types (`adherents`, `agenda`, `contacts`, `ical-feeds`, `messages`, `pre-inscriptions`, `sondages`) et Taxonomies (`saisons`, `groupes`, `catégories agenda`, `types contact`).
- **Application Mobile (PWA) :** Sortie de la première version de l'interface d'administration mobile ( consultation des fiches adhérents, gestion des contacts et représentants légaux).
- **Support des Custom Fields :** Ajout du support `'custom-fields'` pour les Adhérents, l'Agenda, les Contacts, les Sondages et les Réponses, permettant l'exposition des métadonnées via l'API REST.
- **Endpoints de Données de Référence :** Création de nouveaux points de terminaison personnalisés sous `/wp-json/dame/v1/data/` pour exposer les données statiques (pays, régions, départements, académies, etc.).
- **Gestion des Anniversaires via REST :** Ajout d'endpoints dédiés pour récupérer les anniversaires du jour (`/birthdays/today`) et les prochains anniversaires à venir (`/birthdays/upcoming`).
- **Synchronisation des Titres :** Mise en place de hooks REST (`rest_after_insert`) pour la régénération automatique des titres normalisés ("NOM Prénom") lors des créations ou modifications via l'API.
- **Redirection PWA simplifiée :** Mise en place d'une redirection automatique de `/pwa` vers le point d'entrée physique de l'application mobile (`pwa/dist/index.html`).

### Sécurité
- **Contrôle d'Accès REST :** Sécurisation de tous les nouveaux endpoints personnalisés via la capacité `edit_posts`.
- **Protection des Métadonnées :** Enregistrement sécurisé de plus de 80 clés de métadonnées avec `register_meta` et `auth_callback`.

### Optimisation
- **Mise en cache intelligente :** Implémentation d'une stratégie de cache via l'API Transients de WordPress pour les données d'anniversaires.

### Nettoyage & Refactoring
- **Découplage Architecturel :** Migration de la logique métier et de caching des contrôleurs REST vers un service `Birthday` spécialisé (SRP).
- **Normalisation :** Centralisation de la génération des titres dans la classe `Utils`.
- **Nettoyage Administration (Sondages) :** Suppression du support `'custom-fields'` pour le type `sondage` afin d'éviter les conflits visuels, tout en conservant l'accès API via `register_rest_field`.
- **Restauration de l'Éditeur Classique (Sondages) :** Désactivation de Gutenberg pour préserver la disposition des metaboxes personnalisées.

## 4.3.7 - 2026-05-07
### Correction
- **Intégrité des Sondages (Doublons) :** Correction d'un bug dans la migration v4.3.2 qui pouvait entraîner la duplication des votes en base de données dans certaines conditions de mise à jour ou de restauration.
- **Robustesse de l'affichage :** Sécurisation des requêtes SQL (DISTINCT et COUNT DISTINCT) pour garantir des résultats corrects même en présence de données redondantes.
- **Nettoyage automatique :** Ajout d'un script de migration pour purger les doublons existants dans la table `dame_poll_votes`.
