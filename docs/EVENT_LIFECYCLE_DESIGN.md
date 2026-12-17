# Document de Conception — Orchestration du Cycle de Vie des Événements, Mise en Avant Automatique, HelloAsso, Bénévoles & Piwigo

> **Statut** : Document de conception validé (spécification fonctionnelle et technique)  
> **Périmètre** : **3 dépôts coordonnés** — Plugin WordPress **DAME** (`dame`), **PWA Mobile** (`dame-pwa`), et **EG Media Manager** (`eg-media`)  
> **Stack cible** : WordPress 7.1+, PHP 8.4 (`declare(strict_types=1);`), TypeScript strict, Interactivity API ESM

---

## 1. Contexte, Problèmes Actuels & Objectifs

### 1.1 Chronologie réelle des événements du club

Pour les événements organisés par le club (stages, tournois internes, tournois départementaux/régionaux, festivals internationaux), l'équipe suit un processus récurrent en 6 temps :

1. **Planification annuelle (début de saison / J-270 à J-90)** : création des événements dans l'Agenda DAME avec les dates arrêtées et une description sommaire (le lieu détaillé n'est pas toujours fixé).
2. **Préparation & ouverture (J-180 à J-30 selon l'envergure)** : précision du lieu et des modalités, homologation FFE, création de la page WordPress descriptive (parfois multi-pages et multilingue pour les festivals), création de l'affiche et de la bannière, ouverture de la billetterie HelloAsso, et campagne de promotion par emailing auprès des clubs (périmètre géographique variable selon la portée).
3. **Mobilisation interne (J-45 à J-15)** : mise en place de l'appel à bénévoles (installation de salle, buvette, crêpes, sandwichs, rangement) auprès des adhérents et parents.
4. **Mise en avant imminente (J-60 à J-15 jusqu'à J-0)** : affichage de la bannière en page d'accueil du site WordPress pointant vers la page descriptive, et ajout manuel dans le menu « Événements et Compétitions » ainsi que dans `Menu_PWA`.
5. **Pendant l'événement (J-0)** : prise de photos publiées dans Piwigo et affichées sur la page via la visionneuse `eg-media`.
6. **Après l'événement (J+1 et au-delà)** : retrait manuel de la bannière (ou remplacement par l'événement suivant), nettoyage manuel des menus, puis rédaction d'un article bilan remettant en avant les photos Piwigo.

À l'inverse, l'Agenda DAME recense aussi de nombreux événements **sans promotion ni organisation logistique** (interclubs nationaux/régionaux, déplacements en délégation, participation à des événements de la ville).

### 1.2 Irritants identifiés dans l'existant

| Zone | Constat dans l'existant | Conséquence |
| :--- | :--- | :--- |
| **Page vitrine & HelloAsso** | `DAME\CPT\Agenda::disable_block_editor()` désactive Gutenberg sur `dame_agenda`. `DAME\Metaboxes\Agenda\TicketingMetabox` permet de lier `_dame_linked_ha_campaign_id`, mais `DAME\CPT\Agenda::display_event_details()` n'exploite pas cette liaison. | Il faut coller manuellement le shortcode `[helloasso ...]` dans la description ; en cas d'oubli, aucun bouton d'inscription n'apparaît. |
| **Bannière d'accueil (WP & PWA)** | Placement/remplacement/retrait manuel d'une bannière sur la page d'accueil WordPress ; aucun mécanisme équivalent sur la page d'accueil de la PWA mobile. | Oublis fréquents d'activation, bannières périmées laissées après la fin d'un tournoi, aucune visibilité en tête d'accueil PWA. |
| **Menus & Page « Stages et Tournois »** | Ajout manuel dans le menu WordPress « Événements et Compétitions » et duplication manuelle dans `Menu_PWA` (consommé par `DAME\API\REST\Data_Endpoints::get_pwa_menu()`). | Oubli d'ajout dès que la page est prête, surcharge des menus par des événements passés non retirés. |
| **Appel à bénévoles** | Création séparée du CPT `benevolat` puis liaison manuelle depuis `DAME\Metaboxes\Agenda\BenevolatMetabox` ; aucune date d'expiration d'affichage sur la fiche agenda. | Manipulation en double et encadré « Appel à bénévoles » toujours affiché après la fin de l'événement. |
| **Suivi anti-oubli longue durée** | Aucune vue d'ensemble des jalons par type d'événement (un festival se prépare jusqu'à 9 mois à l'avance, un tournoi interne 2 à 4 semaines). | Oubli d'une option ou d'une étape critique au milieu de la saison. |

### 1.3 Objectifs de l'évolution

1. Faire de `dame_agenda` le **pivot opérationnel unique** tout en conservant la liberté de concevoir des Pages WordPress indépendantes (multi-pages / multilingues) pour les très grands événements.
2. Introduire des **gabarits / profils d'événement** paramétrables pour n'activer la checklist, les alertes et les automatismes que sur les événements organisés (zéro friction sur les événements simples/délégations).
3. **Automatiser intégralement** l'affichage des bannières en accueil (WordPress + PWA), la mise à jour des menus (« Événements et Compétitions » et `Menu_PWA`), la page hub « Stages et Tournois », les boutons/widgets HelloAsso et l'extinction post-événement à J+1.
4. Fluidifier par **actions en 1 clic** la création de l'appel à bénévoles, la préparation du brouillon de mailing promotionnel et la création de l'article bilan pré-équipé de la visionneuse Piwigo (`eg-media/viewer`).

---

## 2. Architecture Cible : Pivot Événement Hybride & Gabarits

### 2.1 Modèle hybride de « Page Vitrine » et URL canonique

Plutôt que d'imposer un modèle unique, le système distingue deux cas d'usage via un champ de liaison optionnel sur `dame_agenda` (`_dame_linked_landing_page_id`) :

- **Cas A — Événement simple / interne (`_dame_linked_landing_page_id = 0`)** : la fiche `dame_agenda` sert directement de page vitrine. `CPT\Agenda::display_event_details()` (et le template FSE `dame//single-dame_agenda`) enrichit automatiquement la page avec les détails, le bouton HelloAsso (`type="widget-bouton"`), l'appel à bénévoles actif et la galerie Piwigo.
- **Cas B — Grand événement / Festival (`_dame_linked_landing_page_id > 0`)** : une Page WordPress dédiée, conçue librement avec Gutenberg (pouvant disposer de sous-pages et de versions multilingues), est liée à l'événement. Dès que cette Page est au statut `publish`, son permalien devient l'**URL canonique** de l'événement.

Un service dédié (`DAME\Services\Agenda\EventResolver`) centralise la résolution de cette URL :

```php
public function get_canonical_url( int $event_id ): string
// Retourne get_permalink( $linked_page_id ) si _dame_linked_landing_page_id > 0
// et get_post_status( $linked_page_id ) === 'publish' ; sinon get_permalink( $event_id ).
```

Toutes les surfaces (calendrier `[dame_agenda]`, liste `[dame_liste_agenda]`, carrousel bannière WP, carrousel PWA, menu WordPress, `Menu_PWA`, page « Stages et Tournois », brouillon de mailing, et le champ REST `linked_agenda` sur le CPT `benevolat` dans `DAME\API\REST\Post_Meta`) utilisent systématiquement cette URL canonique afin que tout clic mène directement vers le point d'entrée unique de l'événement.

### 2.2 Gabarits / Profils d'Événement paramétrables

Les gabarits sont stockés dans une option WordPress dédiée `dame_event_profiles` enregistrée avec `'autoload' => false` (conformément aux règles de performance WordPress 7.1) et administrables depuis un **nouvel onglet dédié « Agenda »** dans les Réglages DAME (`DAME\Admin\Settings\Tabs\Agenda`, enregistré dans `DAME\Admin\Settings\Main::$tabs`), qui regroupe les gabarits d'événement (`dame_event_profiles`), le mappage des menus dynamiques (`dame_event_menu_settings`) et, lorsque `eg-media` est actif, les liaisons Piwigo / Album annuel de saison.

Chaque gabarit porte les propriétés suivantes :

| Champ du gabarit | Type | Description |
| :--- | :--- | :--- |
| `slug` | `string` | Identifiant technique immuable (`standard`, `stage`, `tournoi_interne`, `tournoi_open`, `festival`, ou personnalisé). |
| `label` | `string` | Libellé affiché dans le sélecteur de profil. |
| `is_promoted` | `bool` | Active la checklist, le widget d'alerte et l'éligibilité à la bannière d'accueil. |
| `show_in_tournaments_hub` | `bool` | Rend l'événement éligible aux menus dynamiques et à la page « Stages et Tournois ». |
| `preparation_horizon_days` | `int` | Horizon d'apparition dans le widget Tableau de bord (ex. `270` pour un Festival). |
| `default_banner_days_before` | `int` | Nombre de jours avant `_dame_start_date` pour démarrer automatiquement la bannière d'accueil (si non surchargé). |
| `menu_grace_days_after` | `int` | Nombre de jours après `_dame_end_date` avant disparition automatique des menus (défaut : `1`). |
| `steps` | `array<string, array>` | Liste des étapes activées pour ce profil avec leur jalon d'alerte (`days_before` ou `days_after`). |

#### Profils fournis par défaut (éditables et extensibles)

| Gabarit (`slug`) | Cas d'usage | Promu | Menu / Hub Tournois | Horizon préparation | Bannière auto par défaut | Étapes actives |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| `standard` | Interclubs, délégations, réunions, événements ville | Non | Non | `0` | — | Aucune (création rapide sans checklist) |
| `stage` | Stage club / vacances | Oui | Oui | `J-45` | `J-21` | Lieu, Fiche/Page prête, Bannière, HelloAsso, Promo, Piwigo, Bilan (Bénévoles optionnel / `N/A`) |
| `tournoi_interne` | Tournoi interne du club | Oui | Oui | `J-30` | `J-15` | Lieu, Fiche prête, Bannière, HelloAsso, Piwigo, Bilan |
| `tournoi_open` | Tournoi départemental / régional / rapide | Oui | Oui | `J-90` | `J-30` | Lieu, FFE, Page/Fiche prête, Bannière & Affiche, HelloAsso, Promo, Bénévoles, Piwigo, Bilan |
| `festival` | Festival international multi-jours | Oui | Oui | `J-270` (9 mois) | `J-60` | Toutes étapes avec jalons longs (ex. FFE & Page à `J-180`, HelloAsso à `J-120`, Promo à `J-90`, Bénévoles à `J-45`) |

> **Rétrocompatibilité** : tout événement existant sans `_dame_event_profile` prend automatiquement la valeur par défaut `'standard'`, garantissant zéro bruit rétroactif sur l'historique de l'agenda.

### 2.3 Diagramme du cycle de vie complet

```mermaid
flowchart LR
    A["J-270 à J-90 : Planification<br/>(Dates + Gabarit)"] --> B["Préparation<br/>(Lieu, FFE, Page WP, Médias)"]
    B --> C["Ouverture<br/>(HelloAsso + Case Prêt -> Menus + Hub)"]
    C --> D["Promotion & Mobilisation<br/>(Brouillon Mailing + Appel Bénévoles 1-clic)"]
    D --> E["Fenêtre J-X à J-0<br/>(Bannière Auto Accueil WP & PWA)"]
    E --> F["J-0 : Événement<br/>(Inscriptions + Photos Piwigo)"]
    F --> G["J+1 : Extinction Auto<br/>(Retrait Bannière, Menus & Bénévoles)"]
    G --> H["Après-Événement<br/>(Galerie Piwigo + Article Bilan 1-clic)"]
```

---

## 3. Modèle de Données & Relations

### 3.1 Schéma relationnel des entités

```mermaid
erDiagram
    DAME_AGENDA ||--o| WP_PAGE : "page vitrine dédiée (_dame_linked_landing_page_id)"
    DAME_AGENDA ||--o| DAME_HA_CAMPAIGNS : "billetterie (_dame_linked_ha_campaign_id)"
    DAME_AGENDA ||--o| BENEVOLAT : "appel bénévoles (_dame_linked_benevolat_id)"
    BENEVOLAT ||--o| WP_POST : "article sync (_dame_linked_article_id)"
    DAME_AGENDA ||--o{ DAME_MESSAGE : "campagnes promo (_dame_promo_message_ids)"
    DAME_AGENDA ||--o| EG_MEDIA_PIWIGO : "album photos (_dame_piwigo_album_id)"
    DAME_AGENDA ||--o| WP_POST_RECAP : "article bilan (_dame_linked_recap_post_id)"
```

### 3.2 Nouvelles Post Meta sur `dame_agenda`

Toutes les métadonnées ci-dessous sont enregistrées via `register_post_meta()` dans `DAME\API\REST\Post_Meta` avec `show_in_rest => true` et `auth_callback` restreint à `current_user_can( 'edit_posts' )` (sauf les champs publics en lecture exposés par l'API dédiée).

| Clé meta | Type | Défaut | Rôle métier |
| :--- | :--- | :--- | :--- |
| `_dame_event_profile` | `string` | `'standard'` | Slug du gabarit de cycle de vie appliqué à l'événement. |
| `_dame_linked_landing_page_id` | `integer` | `0` | ID d'une `page` WordPress indépendante servant de page vitrine principale. |
| `_dame_event_ready_for_listing` | `boolean` | `false` | Case explicite « Page / Fiche prête pour publication » conditionnant l'entrée dans les menus et le hub « Stages et Tournois » (auto-précochée si une Page WP liée passe au statut `publish`). |
| `_dame_event_banner_id` | `integer` | `0` | ID d'attachement WordPress de la bannière paysage unique (Desktop + PWA). **Règle stricte : si `0`, aucune mise en avant en accueil.** |
| `_dame_event_poster_id` | `integer` | `0` | ID d'attachement WordPress de l'affiche officielle (image ou PDF). |
| `_dame_featured_enabled` | `boolean` | `true` | Interrupteur explicite permettant de désactiver la mise en avant en accueil même si une bannière est renseignée. |
| `_dame_featured_start_date` | `string` (`Y-m-d`) | `''` | Date de début explicite de la bannière d'accueil. Si vide, calculée automatiquement : `_dame_start_date - default_banner_days_before`. |
| `_dame_featured_end_date` | `string` (`Y-m-d`) | `''` | Date de fin incluse de la bannière d'accueil. Si vide, égale à `_dame_end_date` (ou `_dame_start_date`), assurant l'extinction à **J+1**. |
| `_dame_ffe_registered` | `boolean` | `false` | Indique si l'homologation FFE est validée. |
| `_dame_ffe_url` | `string` | `''` | Lien optionnel vers la fiche tournoi sur le site FFE. |
| `_dame_promo_message_ids` | `array<object>` | `[]` | Journal des messages de promotion générés/envoyés : liste d'entrées `{ message_id: int, created_at: string, sent_at: ?string }`. |
| `_dame_piwigo_album_id` | `integer` | `0` | ID de l'album Piwigo sélectionné depuis `eg-media`. |
| `_dame_piwigo_source` | `string` | `'piwigo'` | Source de la visionneuse (`'piwigo'` ou `'local'`). |
| `_dame_piwigo_layout` | `string` | `'justified'` | Mise en page passée au bloc `eg-media/viewer` (`'justified'` ou `'viewer'`). |
| `_dame_linked_recap_post_id` | `integer` | `0` | ID de l'Article WordPress bilan généré/lié (lien réciproque `_dame_linked_agenda_id` sur l'article). |
| `_dame_checklist_skipped_steps` | `array<string>` | `[]` | Liste des clés d'étapes marquées manuellement comme `N/A` pour cet événement. |

### 3.3 Extension de la table `{$wpdb->prefix}dame_ha_campaigns`

Aujourd'hui, `DAME\Repositories\TicketingRepository` stocke notamment `form_slug`, `form_type`, `title`, `linked_agenda_id`, `start_date`, `end_date`. Afin de supprimer tout besoin de copier-coller l'URL de la campagne HelloAsso, une migration dans `DAME\Core\Upgrader` ajoute 4 colonnes à `{$wpdb->prefix}dame_ha_campaigns`, et les méthodes `get_or_create_campaign()` et `update_campaign()` de `TicketingRepository` étendent leur liste blanche de colonnes (avec stricte parité `$data` / `$format`) :

| Colonne | Type SQL | Alimentation via API HelloAsso v5 (`Synchronizer::sync_campaigns()`) |
| :--- | :--- | :--- |
| `public_url` | `VARCHAR(512) NULL` | Champ `url` de l'API `/organizations/{orgSlug}/forms` (ou reconstruit depuis `org_slug`, `form_type`, `form_slug` si absent). |
| `widget_button_url` | `VARCHAR(512) NULL` | Champ `widgetButtonUrl` retourné par HelloAsso v5. |
| `widget_full_url` | `VARCHAR(512) NULL` | Champ `widgetFullUrl` retourné par HelloAsso v5. |
| `ha_state` | `VARCHAR(32) NOT NULL DEFAULT ''` | Champ `state` (`Public`, `Private`, `Draft`, `Disabled`). |

---

## 4. Tableau de Bord Anti-Oubli, Checklist & Alertes Proactives

### 4.1 Panneau « Cycle de vie & Checklist » dans l'éditeur `dame_agenda`

Lorsque `_dame_event_profile` est différent de `'standard'`, une metabox prioritaire (en haut de colonne principale ou barre latérale dédiée) affiche le **tableau de bord de préparation** de l'événement.

#### Règles d'évaluation (zéro double saisie)

La checklist est **non-bloquante** et déduit l'état de chaque étape directement à partir des données réelles de l'événement :

| Clé d'étape | Condition pour `✓ Fait` | Calcul du jalon d'alerte (`⚠ En retard`) | Action rapide en 1 clic |
| :--- | :--- | :--- | :--- |
| `location` | `_dame_start_date` renseignée ET (`_dame_location_name` ou `_dame_city` non vide) | `today >= start_date - jalon` | Focus sur la metabox Détails / Lieu |
| `ffe` | `_dame_ffe_registered === true` | `today >= start_date - jalon` | Cocher / coller lien FFE inline |
| `landing_page` | `_dame_event_ready_for_listing === true` (ou Page liée en statut `publish`) | `today >= start_date - jalon` | « Créer la Page WP » / « Ouvrir la Page » |
| `media` | `_dame_event_banner_id > 0` (affiche optionnelle signalée en sous-indicateur) | `today >= start_date - jalon` | Ouverture directe de la Médiathèque WP |
| `helloasso` | `_dame_linked_ha_campaign_id > 0` (avec alerte si `ha_state !== 'Public'`) | `today >= start_date - jalon` | « Synchroniser HelloAsso » / lien Billetterie |
| `promo_mailing` | Au moins une entrée dans `_dame_promo_message_ids` avec `sent_at` non nul (sinon badge « Brouillon prêt ») | `today >= start_date - jalon` | **« Préparer la promo »** |
| `benevolat` | `_dame_linked_benevolat_id > 0` et statut `publish` | `today >= start_date - jalon` | **« Créer l'appel à bénévoles »** |
| `featured_home` | `_dame_event_banner_id > 0` ET `_dame_featured_enabled === true` (affiche la fenêtre calculée, ex. `15/04 → 30/04`) | `today >= effective_start_date` sans bannière | Rappel visuel de la fenêtre effective |
| `piwigo` | `_dame_piwigo_album_id > 0` | `today >= end_date + jalon` (post-événement) | Sélecteur d'album Piwigo inline |
| `recap_post` | `_dame_linked_recap_post_id > 0` et statut `publish` | `today >= end_date + jalon` (post-événement) | **« Créer l'article bilan »** |

Chaque ligne affiche 4 états possibles :
- `✓ Fait` (vert)
- `⚠ En retard` (orange/rouge — jalon du gabarit atteint et étape non complétée)
- `○ À venir` (gris — jalon pas encore atteint)
- `— N/A` (neutre — étape désactivée par le gabarit ou marquée « Non applicable » par l'utilisateur pour cet événement)

### 4.2 Colonne « Avancement » dans la liste Agenda (`DAME\Admin\ListTables\Agenda`)

Une colonne compacte **« Préparation »** s'ajoute dans la liste d'administration des événements :
- Profil `standard` : affiche `—` (discret, aucune alerte).
- Autres profils : badge synthétique `X/Y` (ex. `5/8`) accompagné d'un indicateur de statut :
  - Vert si toutes les étapes échues à la date du jour sont complètes ;
  - Orange/Rouge avec infobulle listant les étapes en retard (ex. `⚠ Bannière manquante, Bénévoles non créés`).

### 4.3 Widget Tableau de bord WordPress / DAME

Un widget intitulé **« Prochains événements majeurs à préparer »** consomme un service partagé `DAME\Services\Agenda\PreparationDashboardService` (appuyé sur `ChecklistEvaluator` et mis en cache dans le groupe `dame_agenda`), également utilisé par l'accueil administrateur de la PWA (section 4.4) pour garantir une stricte unicité des règles :

- **Événements exclus** :
  - Tout événement dont le profil n'est pas promu (`standard` / `is_promoted === false` : délégations, matchs nationaux/régionaux, événements de la ville).
  - Tout événement dont la liste de tâches applicables est vide (aucune tâche configurée dans le profil ou toutes marquées `N/A`).
  - Tout événement **terminé (`today > end_date`) dont toutes les tâches applicables sont achevées** (`done` ou `not_applicable`) : il disparaît automatiquement du tableau de bord.
- **Événements inclus** :
  1. **À venir ou en cours** (`post_status` dans `['publish', 'future']`, `today <= end_date`) dès l'entrée dans l'horizon propre au gabarit (`today >= start_date - profile.preparation_horizon_days`, pouvant atteindre **270 jours / 9 mois** pour un Festival) — les brouillons (`draft`) abandonnés sont exclus.
  2. **Terminés avec tâches restantes** (`post_status === 'publish'`, `today > end_date`) tant qu'il reste au moins une tâche applicable non terminée (ex. Photos Piwigo ou Article bilan en attente).
- **Affichage & tri** : liste triée par urgence (`overdue_count DESC`) puis par date de début croissante (`start_date ASC`), présentant l'état complet des tâches (fait / à faire / en retard) avec un lien direct vers l'édition de l'événement. Aucun e-mail automatique n'est envoyé.

### 4.4 Équivalent dans l'Accueil Administrateur de la PWA (`dame-pwa`)

La page d'accueil administrateur de la PWA intègre un widget pense-bête en **lecture seule** positionné **juste en dessous de la section « Prochains Anniversaires »** (masqué automatiquement si aucun événement n'est retourné).

#### Endpoint REST dédié (`GET /wp-json/dame/v1/events/preparation-dashboard`)

- **Permission** : `current_user_can( 'edit_posts' )` — alignée sur `/dame/v1/birthdays/today` et `/dame/v1/birthdays/upcoming` dans `DAME\API\REST\Data_Endpoints` et couvrant les 4 rôles d'encadrement définis dans `DAME\Core\Roles` (`administrator`, `editor`, `staff`, `entraineur`, `staff` héritant de `contributor` avec `edit_posts`). Le contrôle d'accès sera centralisé en cohérence avec `DAME\API\REST\Post_Meta::check_protected_routes_access()`.
- **Source métier** : délègue directement à `PreparationDashboardService` afin d'appliquer exactement les mêmes règles d'inclusion, d'exclusion et de disparition que le widget WordPress (4.3).

#### Contrat TypeScript (`src/types/api/event-preparation.ts`, ré-exporté par `src/types/index.ts`)

```typescript
export type EventChecklistStepStatus = 'done' | 'overdue' | 'upcoming' | 'not_applicable';

export interface EventPreparationTask {
	key: string;
	label: string;
	status: EventChecklistStepStatus;
	due_date: string | null; // YYYY-MM-DD (jalon calculé)
	is_post_event: boolean;
}

export interface EventPreparationSummary {
	id: number;
	title: string;
	profile: string;
	profile_label: string;
	start_date: string; // YYYY-MM-DD
	end_date: string; // YYYY-MM-DD
	days_delta: number; // négatif avant l'événement (ex: -14), positif après (ex: +2)
	is_finished: boolean;
	completed_count: number;
	total_applicable_count: number;
	overdue_count: number;
	tasks: EventPreparationTask[];
	canonical_url: string;
}

export interface EventPreparationDashboardResponse {
	items: EventPreparationSummary[];
	total_overdue_tasks: number;
	generated_at: string; // ISO 8601
}
```

#### Expérience mobile (Pense-bête visuel)

- **En-tête de section** : titre *« Préparation des événements »* avec badge compteur global des tâches en retard (`total_overdue_tasks` si `> 0`).
- **Carte compacte par événement** : affiche en un coup d'œil le titre, le badge gabarit (`Tournoi`, `Festival`, `Stage`), la date avec pastille relative (`J-14`, `J-0`, `J+2`), la jauge de progression (`X/Y`) et l'alerte immédiate (`⚠ N en retard`).
- **Vue complète des tâches** : affichage synthétique (puces de statut colorées) et liste dépliable au tap présentant **toutes les tâches** de l'événement avec leur état (`✓ Fait`, `⚠ En retard`, `○ À venir`, `— N/A`) pour identifier instantanément ce qui est fait, ce qui reste à faire et ce qui est en retard.
- **Navigation in-app pure (zéro redirection `wp-admin`)** : la PWA étant utilisée principalement sur smartphone où l'administration WordPress est impraticable, aucun lien vers `wp-admin` n'est affiché ; le tap sur l'en-tête d'un événement ouvre directement sa fiche détail dans l'administration PWA (et le tap sur le bloc tâches déplie/replie la checklist).

### 4.5 Vues Événements dans l'Administration PWA (`dame-pwa`)

#### 4.5.1 Enrichissement REST sans requête N+1 (`GET /wp/v2/agenda`)

Un champ REST conditionnel `preparation_summary` (de type `EventPreparationSummary | null`) est enregistré sur `dame_agenda` dans `DAME\API\REST\Post_Meta::register_custom_rest_fields()` :

- **Sécurité & sobriété** : le champ n'est calculé et retourné que si l'utilisateur authentifié possède la capacité `edit_posts` (ou appartient aux rôles autorisés `['administrator', 'editor', 'staff', 'entraineur']`) **et** `_dame_event_profile !== 'standard'`. Il retourne strictement `null` pour le grand public et pour les événements `standard`.
- **Source partagée** : réutilise `ChecklistEvaluator` / `PreparationDashboardService` (avec cache `dame_agenda`) afin de partager exactement le même contrat `EventPreparationSummary` entre le widget Tableau de bord PWA (4.4), la Liste des événements et la Fiche Détail.

#### 4.5.2 Uniformisation de la barre de filtres Admin PWA (`DataTableToolbar`) & Filtres Événements

Toutes les listes de l'administration `dame-pwa` (`EventsPage.vue`, `MembersPage.vue`, `ContactsPage.vue`, `MessagesPage.vue`, `HelloAssoPage.vue`) reposent déjà sur le composant partagé `@/components/shared/DataTable` (`pwa/src/components/shared/DataTable/DataTableToolbar.vue`). L'évolution est donc portée **une seule fois dans `DataTableToolbar.vue`** afin d'uniformiser la présentation sur l'ensemble des catégories d'administration tout en libérant un maximum de hauteur verticale sur smartphone.

##### Ergonomie responsive de `DataTableToolbar`

- **Sur mobile (`< 768px`) — Barre compacte + Bottom Sheet** :
  1. **Ligne principale unique (~48px)** : `[ 🔍 Recherche ]` + `[ 🎛 Filtres (N) ]` (affiché uniquement si `filters.length > 0`, avec badge compteur des filtres différant de leur `defaultValue`) + `[ ⬇ ]` (bouton icône compact `aria-label="Exporter CSV"` si `exportConfig` est défini). Ce format remplace l'empilement vertical des `ion-select` pleine largeur et du bouton texte CSV (~180 à 220 px économisés).
  2. **Ligne fine secondaire optionnelle (~32px, défilement horizontal)** : rendue uniquement si la vue déclare une pilule d'accès rapide (`quickFilter: true`, ex. *« À venir »* activée par défaut sur `EventsPage.vue`) et/ou s'il existe des filtres actifs (puces amovibles `×` ex. `Saison 2026-2027`, `Tournois ×`).
  3. **Bottom Sheet natif Ionic (`IonModal` avec `:breakpoints="[0, 0.6, 0.9]"` et `:initial-breakpoint="0.6"`)** : regroupe tous les filtres configurés (`select` existants et nouveau type `toggle` booléen), avec pied de tiroir fixe **« Réinitialiser »** et **« Appliquer »**.
- **Sur desktop / tablette large (`>= 768px`)** : conservation de la barre horizontale en ligne existante (sélecteurs visibles directement + bouton texte « Exporter CSV »).

##### Extension rétrocompatible de `DataTableFilterConfig` (`dame-pwa/pwa/src/components/shared/DataTable/types.ts`)

- `type?: 'select' | 'toggle'` (défaut `'select'`)
- `options?: SelectFilterOption[]` (rendu optionnel lorsque `type === 'toggle'`)
- `quickFilter?: boolean` (expose le contrôle en pilule rapide sur la ligne fine mobile)
- `defaultValue?: string | number | boolean` (élargissement du type existant `string | number` à `boolean`, permettant au badge `Filtres (N)` de ne compter que les critères modifiés par rapport à la vue initiale)

##### Couverture uniforme des 5 vues d'administration PWA

| Vue Admin PWA | Barre mobile (`< 768px`) | Ligne fine rapide / active | Contenu du Bottom Sheet (`IonModal`) |
| :--- | :--- | :--- | :--- |
| **`EventsPage.vue`** *(Événements)* | `[ Recherche \| Filtres (N) \| ⬇ ]` | Pilule **« À venir »** *(activée par défaut)* + puces actives | *Saison*, *Période* (`À venir` / `Tous` / `Passés`), *Catégorie* (`dame_agenda_category`), *Suivis par gabarit* (`toggle`) |
| **`MembersPage.vue`** *(Adhérents)* | `[ Recherche \| Filtres (N) \| ⬇ ]` | Puces filtres actifs | *Saison* et filtres existants |
| **`ContactsPage.vue`** *(Contacts)* | `[ Recherche \| Filtres (N) \| ⬇ ]` | Puces filtres actifs | *Type*, *Région*, *Département* (avec synchronisation Région ↔ Département préservée) |
| **`HelloAssoPage.vue`** *(Billetterie)* | `[ Recherche \| Filtres (N) \| ⬇ ]` | Puces filtres actifs | *Saison*, *Type / Catégorie* et filtres existants |
| **`MessagesPage.vue`** *(Messages)* | `[ Recherche \| ⬇ ]` | *(Masquée — aucun filtre)* | *(Aucun)* |

##### Spécificités techniques pour `EventsPage.vue`

- **Architecture TanStack Table & Store Pinia** : `DataTableToolbar.vue` pilote les filtres via les colonnes TanStack Table (`props.table.getColumn(filter.id)`) sur la collection `adminEvents` chargée par `useAgendaStore()`. `EventsPage.vue` ajoute donc les colonnes masquées (`period`, `category`, `tracked`) avec leurs `filterFn` dédiées (sur le même modèle que la colonne `season` déjà masquée via `:column-visibility="{ season: false }"`).
- **Chargement REST & filtrage local** : `DAME\API\REST\Post_Meta::filter_agenda_query()` supporte déjà `after_date` et `before_date` pour le chargement initial par saison, et la taxonomie `dame_agenda_category` expose déjà `rest_base => 'agenda-categories'`. Une fois la saison chargée dans le store Pinia, le basculement entre *À venir / Tous / Passés*, *Catégorie* et *Suivis par gabarit* s'exécute instantanément côté client via TanStack Table sans appel réseau.
- **Mini-badge discret sur chaque ligne** : affiché **uniquement** lorsque `event.preparation_summary !== null` (`X/Y` en vert si `overdue_count === 0`, ou `⚠ N` en orange/rouge si des tâches sont en retard), laissant les événements `standard` totalement épurés.

#### 4.5.3 Fiche Détail d'un événement sélectionné (Admin PWA)

Lorsqu'un administrateur sélectionne un événement géré selon un gabarit (`event.preparation_summary !== null`), la fiche détail affiche un bloc dédié **« Avancement de la préparation »** en **visualisation seule** (composant Vue partagé avec le widget Tableau de bord 4.4) :

- **En-tête** : badge du gabarit (`Stage`, `Tournoi`, `Festival`), jauge de progression (`X/Y`) et indicateur d'alerte en cas de retard ;
- **Liste complète des tâches** : affichage de toutes les étapes du gabarit et de leur état (`✓ Fait`, `⚠ En retard`, `○ À venir`, `— N/A`) pour connaître immédiatement l'avancement du dossier ;
- **Aucun lien vers `wp-admin`** : la fiche reste un pur outil de suivi mobile, totalement masqué pour les événements `standard`.

---

## 5. Mise en Avant Automatique : Bannière d'Accueil (WordPress + PWA)

### 5.1 Moteur d'éligibilité commun (`FeaturedEventService`)

Un service unique `DAME\Services\Agenda\FeaturedEventService` alimente à la fois le site WordPress et l'API REST de la PWA.

```mermaid
flowchart TD
    Q["Événements dame_agenda publiés"] --> F1{"Profil promu ET<br/>_dame_featured_enabled ?"}
    F1 -- Non --> OUT["Exclu"]
    F1 -- Oui --> F2{"_dame_event_banner_id > 0 ?"}
    F2 -- Non --> OUT
    F2 -- Oui --> F3{"effective_start <= today <= effective_end ?"}
    F3 -- Non --> OUT
    F3 -- Oui --> SORT["Tri par _dame_start_date ASC"]
    SORT --> RES["Liste des bannières actives (0, 1 ou N)"]
```

**Calcul exact de la fenêtre temporelle** (en heure locale WordPress via `current_datetime()`) :
- `effective_start` = `_dame_featured_start_date` si non vide ; sinon `_dame_start_date - profile.default_banner_days_before jours`.
- `effective_end` = `_dame_featured_end_date` si non vide ; sinon `_dame_end_date` (ou `_dame_start_date` si `_dame_end_date` est vide).
- Condition d'affichage : `effective_start <= today <= effective_end`. Dès le lendemain de `effective_end` (**J+1**), l'événement disparaît automatiquement sans intervention manuelle.

**Cache & Invalidation** :
- Le résultat des IDs/données éligibles pour la date du jour (`Y-m-d`) est mis en cache dans `wp_cache_get( 'featured_events_' . $today, 'dame_agenda' )` (TTL jusqu'à minuit local).
- Purge déterministe sur `save_post_dame_agenda`, `save_post_page` (si la page liée change d'URL ou de statut), `deleted_post` et mise à jour de l'option `dame_event_profiles`.

### 5.2 Rendu visuel sur WordPress (`[dame_featured_events]` & Bloc `dame/featured-events`)

- **Rendu sobre et direct** : la bannière paysage unique est affichée en **image cliquable directe** (`<a href="..."><img ...></a>`), le visuel portant déjà les informations graphiques. Aucun texte superposé ni fallback texte s'il n'y a pas de bannière.
- **Accessibilité & Performance** : attribut `alt` généré automatiquement (`"<Titre> — <Date formatée>"`), `loading="eager"` et `fetchpriority="high"` sur la première diapositive (car positionnée au-dessus de la ligne de flottaison), dimensions `width`/`height` explicites pour éviter tout CLS.
- **Comportement selon le nombre d'événements éligibles** :
  - **0 événement** : retourne une chaîne vide `''` (aucun markup ni espace réservé sur la page d'accueil).
  - **1 événement** : image cliquable statique, sans flèches ni puces de pagination.
  - **2+ événements** : carrousel léger piloté par un Script Module ESM (`@wordpress/interactivity`, `assets/js/modules/featured-events.js`) sans jQuery :
    - Trié par `_dame_start_date ASC` (le plus imminent en premier).
    - Transition fluide (CSS `scroll-snap-type: x mandatory` ou translation matérielle), boutons Précédent/Suivant, indicateurs cliquables, pause automatique au survol/focus et respect de `prefers-reduced-motion: reduce`.
- **Conformité chargement contextuel (`AGENTS.md`)** : styles et Script Module enregistrés globalement (`wp_register_style` / `wp_register_script_module`) et enfilés uniquement lorsque le shortcode/bloc rend au moins 1 événement.

### 5.3 Exposition PWA Mobile (`GET /wp-json/dame/v1/featured-events`)

#### Endpoint REST public

- **Route** : `GET /wp-json/dame/v1/featured-events`
- **Permission** : `'__return_true'` (contenu public d'accueil).
- **Paramètres** : aucun paramètre requis (retourne la liste ordonnée des événements éligibles du jour).

#### Contrat JSON & TypeScript (`src/types/api/featured-events.ts`)

Fichier strictement isolé sans dépendance WordPress ni DOM :

```typescript
export type FeaturedEventTargetType = 'wp_page' | 'agenda_event';

export interface DameFeaturedEventItem {
	id: number;
	title: string;
	profile: string;
	start_date: string; // YYYY-MM-DD
	end_date: string; // YYYY-MM-DD
	banner_url: string;
	banner_alt: string;
	banner_width: number;
	banner_height: number;
	target_url: string;
	target_type: FeaturedEventTargetType;
	target_post_id: number;
	helloasso_url: string | null;
	registration_open: boolean;
}

export interface DameFeaturedEventsResponse {
	items: DameFeaturedEventItem[];
	generated_at: string; // ISO 8601
}
```

#### Comportement côté PWA Mobile

- Un composant dédié (`FeaturedEventsBanner`) est monté **juste en dessous de la carte « Préinscription Saison »** dans `PublicHomePage.vue` (afin de ne pas repousser les inscriptions de rentrée ; pour les adhérents déjà inscrits, la carte étant masquée, la bannière apparaît en tête), au-dessus des listes d'articles, d'événements et d'appels à bénévoles.
- Si `items.length === 0`, le composant ne rend rien (`null`).
- Si `items.length === 1`, bannière paysage cliquable unique.
- Si `items.length >= 2`, carrousel tactile (swipe horizontal + indicateurs de pages).
- Au clic sur la bannière : navigation responsive intra-PWA alignée sur `useIsTabletLandscape` :
  - `target_type === 'wp_page'` → `/page/:id` (`GenericPage`) ;
  - `target_type === 'agenda_event'` → `/agenda/:id` (`AgendaDetail`) sur mobile, ou `/tabs/agenda?tab=agenda&id=:id` en desktop *split-view* ;
  - fallback vers `target_url` si la page est externe ou multilingue hors PWA.

---

## 6. Automatisation des Menus & Page Hub « Stages et Tournois »

### 6.1 Règle d'entrée et de sortie

Un événement est considéré comme **actif dans les menus de navigation** si et seulement si :

1. `post_status === 'publish'`
2. Son profil possède `show_in_tournaments_hub === true` (Stages, Tournois, Festivals)
3. `_dame_event_ready_for_listing === true` (case cochée manuellement, ou cochée automatiquement lors de la publication d'une Page WP liée via `_dame_linked_landing_page_id`)
4. Date courante : `today <= effective_menu_end_date`, où `effective_menu_end_date = end_date + profile.menu_grace_days_after` (défaut : `1` jour, soit disparition des menus à **J+1** pour ne pas les surcharger dès que l'événement est terminé et qu'un article bilan prend le relais).

### 6.2 Injection dynamique dans le menu WordPress

- Dans le nouvel onglet dédié **« Agenda »** des réglages DAME (`DAME\Admin\Settings\Tabs\Agenda`), l'administrateur désigne l'ID (ou le titre/slug) de l'élément de menu parent cible (ex. « Événements et Compétitions » ou le sous-item « Stages et Tournois »).
- Un filtre sur `wp_nav_menu_objects` (côté front-end) insère dynamiquement des objets `WP_Post`-like virtuels (`menu_item_parent = $target_parent_menu_item_id`), triés par `_dame_start_date ASC`, pointant vers `EventResolver::get_canonical_url( $event_id )`.
- Aucune écriture en base de données dans `wp_posts` (`nav_menu_item`) : le menu reste propre, sans résidus ni doublons, et se met à jour instantanément via le cache `dame_agenda`.

### 6.3 Injection dynamique dans la PWA (`GET /wp-json/dame/v1/pwa-menu`)

`DAME\API\REST\Data_Endpoints::get_pwa_menu()` conserve la lecture de `Menu_PWA` (items manuels de base : liens permanents, page hub « Stages et Tournois ») et y **fusionne automatiquement** les événements actifs éligibles sous l'item parent configuré (identifié dans les réglages DAME pour `Menu_PWA`) :

- **Rétrocompatibilité stricte via opt-in `?include_agenda_items=1`** :
  - Sans ce paramètre (anciennes versions de `dame-pwa` encore en cache, qui supposent que tout `object_id` est une `page`), seuls les événements liés à une Page WordPress publiée (`object_type: 'page'`) sont injectés — évitant ainsi toute erreur `404` sur `/wp/v2/pages/:id`.
  - Lorsque la nouvelle version de `dame-pwa` appelle `/dame/v1/pwa-menu?include_agenda_items=1`, les événements sans Page dédiée (`object_type: 'dame_agenda'`) sont également injectés et routés en interne vers `/agenda/:id` (route `AgendaDetail` existante dans `router/index.ts`).
- **Structure des items injectés** : chaque item virtuel utilise un **`id` négatif** (`-100000 - $event_id`) pour éviter toute collision avec un `ID` de `wp_posts`, et expose :
  - `id`, `object_id`, `parent`, `title`, `menu_order` (format existant) ;
  - `object_type`: `'page' | 'dame_agenda'` ;
  - `url`: URL canonique ;
  - `is_dynamic`: `true`.
- **Déduplication par `object_id`** : si un événement ou sa Page liée a exceptionnellement été ajouté à la main dans `Menu_PWA`, il n'est pas dupliqué.
- **Pré-chargement et routage côté `dame-pwa`** (`stores/tournament.ts` et `TournamentPage.vue`) :
  - `useTournamentStore` doit **exclure `object_type === 'dame_agenda'` du pré-chargement proactif `fetchPage(item.object_id)`** (évitant les requêtes `404` en arrière-plan vers `/wp/v2/pages/:id`), tout en conservant le pré-chargement différentiel pour les pages WordPress liées (`object_type === 'page'`).
  - `TournamentPage.vue` (`goToPage()`) route au clic les items `dame_agenda` vers `/agenda/:id` (ou `/tabs/agenda?tab=agenda&id=:id` en desktop *split-view*), en laissant `AgendaDetailPage.vue` / `useAgendaStore` charger la fiche.

### 6.4 Page Hub « Stages et Tournois » (`[dame_tournaments_hub]` / Bloc `dame/tournaments-hub`)

Remplace la mise à jour manuelle des liens sur la page « Stages et Tournois » tout en permettant à l'éditeur de conserver du texte libre au-dessus/au-dessous du bloc/shortcode :

- **Onglet / Section 1 — « À venir & Inscriptions ouvertes »** :
  - Liste les événements avec `show_in_tournaments_hub === true`, `_dame_event_ready_for_listing === true`, et `today <= end_date`.
  - Chaque carte affiche : vignette (bannière ou affiche), badge de profil (`Stage`, `Tournoi`, `Festival`), dates, ville/lieu, bouton **« Découvrir / Informations »** (vers l'URL canonique), et bouton direct **« S'inscrire (HelloAsso) »** si campagne publique liée.
- **Onglet / Section 2 — « Éditions passées & Bilans »** (filtrable par saison) :
  - Bascule automatique dès **J+1** (`today > end_date`).
  - Affiche l'événement avec lien vers **« Lire le bilan »** (si `_dame_linked_recap_post_id` publié) et/ou badge **« Photos disponibles »** (si `_dame_piwigo_album_id > 0`), ainsi que le lien vers la page descriptive si conservée en archive.

---

## 7. Intégration HelloAsso Sans Oubli

### 7.1 Synchronisation automatique des URLs (`Synchronizer`)

Lors de l'exécution de `DAME\Services\HelloAsso\Synchronizer::sync_campaigns()`, les champs `url`, `widgetButtonUrl`, `widgetFullUrl` et `state` retournés par l'API HelloAsso v5 sont systématiquement persistés dans `{$wpdb->prefix}dame_ha_campaigns` (via la liste blanche étendue de `TicketingRepository`). La méthode `sync_campaigns()` doit être complétée pour **paginer l'ensemble des formulaires** (elle est actuellement limitée à `pageIndex = 1`, `pageSize = 50`) en réutilisant le pattern d'**exclusion mutuelle stricte entre `continuationToken` et `pageIndex`** déjà implémenté dans `Synchronizer::sync_campaign_items()` (ne jamais envoyer `pageIndex` lorsqu'un `continuationToken` est fourni).

Un bouton **« Rafraîchir les campagnes HelloAsso »** est également accessible directement depuis la metabox `TicketingMetabox` de l'événement (en plus de la page Billetterie et du cron) pour lier une campagne nouvellement créée sans quitter la fiche.

### 7.2 Rendu différencié selon le type de page

| Contexte | Mécanisme d'affichage | Comportement si événement passé (`today > end_date`) ou campagne non `Public` |
| :--- | :--- | :--- |
| **Fiche standard `dame_agenda`** | Injection automatique dans `CPT\Agenda::display_event_details()` dès que `_dame_linked_ha_campaign_id > 0` (**garde anti-doublon** : ne pas injecter si `_dame_agenda_description` contient déjà un shortcode `[helloasso` via `has_shortcode()`).<br/>Si `shortcode_exists('helloasso')`, rendu exact via :<br/>`do_shortcode('[helloasso campaign="' . esc_url($public_url) . '" type="widget-bouton" height="70px"]')`.<br/>Sinon, fallback natif propre (bouton HTML vers `public_url`).<br/>En parallèle, la clé Block Binding existante `registration_url` de `dame/agenda-data` (`DAME\Blocks\Manager::get_agenda_binding_value()`) retourne `public_url` par repli si `_dame_registration_url` est vide, pour les blocs Bouton FSE natifs (hors template `single-dame_agenda` où `display_event_details()` injecte déjà le widget). | Masquage du widget bouton (ou bandeau discret *« Inscriptions clôturées »*). |
| **Page WordPress dédiée (grands événements)** | Nouveau shortcode `[dame_event_registration]` (et bloc Gutenberg associé) avec attributs `mode="widget|button"` (défaut `widget`) et `event_id="auto"`.<br/>En mode `auto`, le shortcode recherche l'événement `dame_agenda` dont `_dame_linked_landing_page_id === get_the_ID()` et injecte dynamiquement le widget complet ou le bouton HelloAsso correspondant à la campagne liée. | Affiche un message propre *« Les inscriptions pour cet événement sont closes »* sans exposer un formulaire expiré. |
| **PWA Mobile & Hub Tournois** | Champs `helloasso_url` et `registration_open` fournis par l'API REST. | Bouton CTA masqué ou désactivé avec mention « Clôturé ». |

---

## 8. Fluidification : Appel à Bénévoles, Mailing & Après-Événement (Piwigo + Bilan)

### 8.1 Appel à bénévoles : création en 1 clic et expiration automatique

1. **Création simplifiée depuis l'événement** :
   - Dans `BenevolatMetabox` (et la checklist), si `_dame_linked_benevolat_id === 0`, un bouton **« Créer l'appel à bénévoles »** déclenche une action admin sécurisée (`admin_post_dame_create_event_benevolat`, vérification nonce + `current_user_can('edit_posts')`).
   - L'action crée un brouillon CPT `benevolat` avec :
     - Titre pré-rempli : `Appel à bénévoles — <Titre de l'événement>`
     - Dates pré-remplies depuis `_dame_start_date` / `_dame_end_date` dans la structure `_dame_benevolat_data` (tableau de groupes `{ date: 'YYYY-MM-DD', time_slots: [] }`, sans gabarit de créneaux imposé)
     - Liaison bidirectionnelle immédiate : `_dame_linked_benevolat_id` sur `dame_agenda` et `_dame_linked_agenda_id` sur `benevolat`
   - La création initiale de ce brouillon inhibe temporairement `BenevolatArticleSync` (afin de ne pas générer un article `post` brouillon vide avant la saisie des créneaux) ; `BenevolatArticleSync::sync()` s'exécute ensuite normalement lors de l'enregistrement/publication par l'utilisateur.
   - Redirection directe vers l'écran d'édition du `benevolat` pour définir les créneaux horaires (buvette, crêpes, installation...) et publier.
2. **Masquage automatique post-événement** :
   - Dans `CPT\Agenda::display_event_details()`, dans `DAME\Blocks\Manager::get_agenda_binding_value()` (`has_benevolat`, `benevolat_url`), dans le champ REST `linked_benevolat` (`DAME\API\REST\Post_Meta`), dans les endpoints REST PWA, ainsi que pour le **badge « 🤝 Appel à bénévoles » dans le shortcode `[dame_agenda]`**, l'appel à bénévoles est **automatiquement masqué dès J+1** (`today > end_date`) — les événements passés restent bien affichés dans le calendrier `[dame_agenda]`, seul le badge bénévolat est masqué ; `[dame_liste_agenda]` ne listant déjà que les événements à venir.

### 8.2 Promotion Mailing : préparation du brouillon en 1 clic

1. Depuis la checklist ou une action dédiée sur `dame_agenda`, le bouton **« Préparer la promo »** déclenche `admin_post_dame_create_event_promo` (nonce + `edit_dame_messages`).
2. Création d'un brouillon CPT `dame_message` pré-rempli :
   - **Objet** : `<Titre de l'événement> — <Date formatée>`
   - **Corps HTML** : bannière (si renseignée, insérée en image centrée cliquable), bloc dates/horaires/lieu, résumé de l'événement, bouton d'action vers `EventResolver::get_canonical_url()`, et lien/bouton d'inscription HelloAsso si une campagne publique est liée.
3. Enregistrement de `{ message_id, created_at, sent_at: null }` dans `_dame_promo_message_ids` de l'événement.
4. Redirection vers l'éditeur WordPress du brouillon (`post.php?post=<ID>&action=edit`) pour relecture/personnalisation avant publication. Une fois le `dame_message` publié, il apparaît automatiquement dans `admin.php?page=dame-mailing` (`DAME\Admin\Pages\Mailing\FormRenderer` n'affichant que les messages publiés) où l'utilisateur choisit manuellement ses destinataires (clubs par départements, adhérents, etc.) avant d'envoyer.
5. **Suivi automatique d'envoi** : lorsque `DAME\Admin\Pages\Mailing\Processor::process()` envoie un `dame_message` référencé (via un meta inverse `_dame_linked_agenda_id` sur le message), il met à jour `sent_at` dans `_dame_promo_message_ids` sur l'événement. L'étape *Promotion Mailing* passe alors automatiquement à `✓ Fait` (tout en autorisant de générer d'autres messages pour des vagues de relance).

### 8.3 Intégration Piwigo (`eg-media`) & Création de l'Article Bilan en 1 clic

#### Couplage faible via façade publique & hooks (`[eg-media]`)

Sur le même modèle que l'intégration `eg_backup_registered_locations`, `eg-media` expose une façade publique documentée afin que DAME n'appelle jamais de mécanique interne ni de chaîne de bloc brute :

- **Détection non fatale** : `WP_Block_Type_Registry::get_instance()->is_registered( 'eg-media/viewer' )` et `apply_filters( 'eg_media_is_piwigo_ready', false )` (ou `class_exists( 'EG_MEDIA\Services\Piwigo' )`). Si `eg-media` est inactif, les champs Piwigo restent masqués proprement.
- **Préchargement propre des assets hors Gutenberg** : `eg-media` expose le filtre **`eg_media_should_enqueue_viewer`** (évalué sur `wp_enqueue_scripts`) permettant à DAME d'annoncer qu'un album est lié à la fiche `dame_agenda` courante (`is_singular( 'dame_agenda' )` et `_dame_piwigo_album_id > 0`). Les styles et le Script Module `@wordpress/interactivity` d'`eg-media/viewer` sont ainsi enregistrés dès `<head>`, éliminant tout FOUC.
- **Rendu programmatique sûr** : `EG_MEDIA\Blocks\Viewer::render_programmatic( array $attributes ): string` (et filtre `eg_media_render_viewer`) initialise proprement le contexte `WP_Block_Supports` requis par `get_block_wrapper_attributes()` avant d'exécuter `render.php` depuis `CPT\Agenda::display_event_details()`.
- **Façade Piwigo & cache ciblé** :
  - `eg_media_get_piwigo_albums` / `EG_MEDIA\Services\Piwigo::get_albums( bool $force_refresh = false )` ;
  - **`EG_MEDIA\Services\Piwigo::get_album_summary( int $album_id ): ?array`** (filtre `eg_media_get_album_summary`) retournant `{ id, name, nb_images, cover_url }` : utilisé par la **checklist DAME** pour afficher *« ✓ Album Piwigo lié (N photos) »* ou une alerte *« ⚠ Album lié mais 0 photo »*, et par le hub **« Stages et Tournois (Passés) »** pour afficher vignette et compteur ;
  - **`EG_MEDIA\Services\Piwigo::clear_album_cache( int $album_id ): void`** (déjà implémentée — purge `eg_media_piwigo_album_imgs_v2_{id}` et émet `eg_media_piwigo_album_cache_cleared`) : exposer en complément le hook entrant `eg_media_clear_album_cache` pour permettre de purger instantanément le cache transient d'1 heure d'un album pendant ou juste après l'événement via un bouton **« Rafraîchir le cache photos »** sur la fiche événement.

#### Sélecteur, Création d'album en 1 clic & Album annuel de saison

1. **Sélecteur d'album Piwigo & affichage sur `dame_agenda`** : dans la metabox Médias / Après-événement de `dame_agenda`, un sélecteur liste les albums Piwigo disponibles (avec bouton rafraîchir) et le mode d'affichage (`justified` par défaut ou `viewer`). Dès que `_dame_piwigo_album_id > 0`, `CPT\Agenda::display_event_details()` rend automatiquement la section **« Photos de l'événement »** via `Viewer::render_programmatic()`.
2. **Création d'album Piwigo en 1 clic (`pwg.categories.add`)** :
   - `EG_MEDIA\Services\Piwigo` ajoute la méthode **`create_album( string $name, ?int $parent_id = null ): int|\WP_Error`** appelant l'API Piwigo `pwg.categories.add` via `Piwigo::make_request()` (déjà en `POST` via `wp_safe_remote_post` avec l'en-tête `X-PIWIGO-API: key:secret`, nécessitant des droits d'écriture côté clé API Piwigo, avec invalidation du cache de liste d'albums).
   - Depuis la fiche `dame_agenda` (si `_dame_piwigo_album_id === 0`), un bouton **« Créer l'album Piwigo »** crée directement l'album sous l'album parent Piwigo de la saison configuré dans l'onglet Réglages « Agenda » (conditionnel à `eg-media`) et enregistre `_dame_piwigo_album_id`. **En cas d'échec** (droits API insuffisants ou Piwigo indisponible), une notice admin explicite est affichée sans bloquer et le sélecteur d'album manuel reste disponible.
3. **Rattachement automatique à l'Album WordPress de saison (`eg_media_album`)** :
   - `eg-media` crée le service **`EG_MEDIA\Services\AlbumService::attach_piwigo_gallery( int $eg_album_post_id, int $piwigo_id, string $album_name = '', string $image_sort = 'date_asc' ): bool`** (et l'action `eg_media_attach_piwigo_to_album`) ajoutant de façon idempotente (déduplication sur `(type, id)`) la galerie Piwigo à un CPT `eg_media_album` dans la post meta JSON `_eg_media_album_items` selon son schéma réel `[{ type: 'piwigo', id: int, name: string, image_sort: 'date_asc' }]` (avec nom par défaut issu de l'album Piwigo ou du titre de l'événement).
   - Dès qu'un album Piwigo est créé ou lié sur un événement DAME, celui-ci est automatiquement rattaché à l'Album annuel `eg_media_album` de la saison correspondante (également configuré dans l'onglet Réglages « Agenda »), évitant tout oubli dans la page rétrospective de la saison.

#### Endpoint REST public pour la PWA Mobile (`[eg-media]` + `[dame-pwa]`)

`includes/API/Piwigo.php` réservant `/eg-media/v1/piwigo/album-images` aux éditeurs authentifiés et `dame-pwa` n'exécutant pas `@wordpress/interactivity`, `eg-media` expose une nouvelle route REST publique mise en cache :

- **Route** : `GET /wp-json/eg-media/v1/public/piwigo/albums/(?P<id>\d+)/images`
- **Permission** : `'__return_true'`, filtrée par `eg_media_is_public_album` (vérifiant que l'album Piwigo est public / autorisé, sans jamais exposer la clé API Piwigo).
- **Contrat JSON** : `{ album_id: number, title: string, count: number, cover_url: string, images: Array<{ id: number, thumb_url: string, full_url: string, width: number, height: number, alt: string }> }`.
- **Consommation `dame-pwa`** : permet d'afficher une galerie photo native (grille + visionneuse modale Ionic/Vue) directement dans `AgendaDetailPage.vue` et `NewsDetailPage.vue` (articles bilan).

#### Bouton « Créer l'article bilan » en 1 clic

Lorsque l'événement approche de sa fin ou est terminé, le bouton **« Créer l'article bilan »** (`admin_post_dame_create_event_recap`) génère un brouillon WordPress standard (`post_type = 'post'`, `post_status = 'draft'`) pré-structuré en blocs Gutenberg natifs :

1. **Titre** : `Retour sur <Titre de l'événement>`
2. **Image mise en avant** : réutilise `_dame_event_banner_id` (ou `_dame_event_poster_id` à défaut).
3. **Contenu Gutenberg pré-généré** :
   - Paragraphe d'accroche pré-rempli avec les dates et le lieu (prêt à être complété par le récit et les classements) ;
   - Bloc Bouton pointant vers l'URL canonique de l'événement (ex. *« Revoir les informations de l'événement »*) ;
   - Si `_dame_piwigo_album_id > 0` : insertion directe du bloc natif `<!-- wp:eg-media/viewer {"galleryId":<ID>,"gallerySource":"piwigo","layout":"justified","sortBy":"date","sortOrder":"ASC"} /-->` (modifiable ensuite directement dans l'inspecteur Gutenberg du bloc `eg-media/viewer` si besoin).
4. **Liaison bidirectionnelle** : enregistre `_dame_linked_recap_post_id` sur `dame_agenda` et `_dame_linked_agenda_id` sur le `post`, puis redirige vers `post.php?post=<ID>&action=edit`.

---

## 9. Impacts Techniques, Cache, Sécurité & Conformité (`AGENTS.md`)

| Domaine | Exigences & Mesures d'architecture |
| :--- | :--- |
| **PHP 8.4 & Typage** | Tous les nouveaux services, DTO et contrôleurs utilisent `declare(strict_types=1);`, des DTO `readonly` (ex. `EventChecklistStatusDTO`, `FeaturedEventDTO`), des Enums typés pour les statuts d'étape (`Done`, `Overdue`, `Upcoming`, `NotApplicable`, alignés avec le contrat TypeScript), et des types nullables explicites (`?Type $param = null`). |
| **Options & Autoload** | La configuration des gabarits (`dame_event_profiles`) et le mapping des menus dynamiques (`dame_event_menu_settings`) sont enregistrés avec `'autoload' => false`. |
| **Object Cache (`wp_cache_*`)** | Les requêtes de `FeaturedEventService` et du calculateur de menus dynamiques interrogent le groupe `dame_agenda` avant toute requête SQL/`WP_Query` et sont purgées atomiquement sur `save_post_dame_agenda`, `save_post_page`, `save_post_benevolat`, `save_post` (si `_dame_linked_agenda_id` présent) et `deleted_post`. |
| **API REST (WP 7.1)** | Les nouveaux endpoints (`/dame/v1/featured-events`, `/dame/v1/events/preparation-dashboard`, `/eg-media/v1/public/piwigo/albums/{id}/images` et l'extension de `/dame/v1/pwa-menu`) déclarent `args` avec `type`, `sanitize_callback` et `validate_callback`. Le champ conditionnel `preparation_summary` sur `/wp/v2/agenda`, les routes admin et `/dame/v1/events/preparation-dashboard` sont strictement protégés selon la matrice de rôles `['administrator', 'editor', 'staff', 'entraineur']` / `edit_posts`. |
| **Actions Admin & Sécurité** | Chaque action en 1 clic (`create_event_benevolat`, `create_event_promo`, `create_event_recap`, création/purge d'album Piwigo) vérifie un nonce dédié (`check_admin_referer`), la capability utilisateur requise et valide les IDs via `absint()`. Toutes les sorties sont échappées (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`). |
| **Assets & Interactivity API** | Le carrousel `[dame_featured_events]` / bloc `dame/featured-events` est compilé en Script Module ESM dans `assets/js/modules/featured-events.js` (externalisant `@wordpress/interactivity`), enregistré via `wp_register_script_module()`, et chargé **uniquement** lorsqu'au moins une bannière est rendue. Côté `eg-media`, `eg_media_should_enqueue_viewer` assure le préchargement dès `<head>` sur `is_singular('dame_agenda')`. |
| **Safari / WebKit & Web Vitals** | Aucun `backdrop-filter: blur(...)` (notamment sur le Bottom Sheet de filtres PWA, qui utilise `overscroll-behavior: contain` sans `overflow: hidden` sur `body`) ; `content-visibility: auto; contain-intrinsic-size: ...;` appliqué sur les grilles de cartes du hub `[dame_tournaments_hub]`. |
| **Frontière multi-dépôts (`dame` / `dame-pwa` / `eg-media`)** | Dépôt **`dame`** : les contrats `DameFeaturedEventItem` (`src/types/api/featured-events.ts`), `EventPreparationSummary` (`src/types/api/event-preparation.ts`) et les champs étendus du menu PWA vivent dans `src/types/api/` (ré-exportés par `src/types/index.ts`) sans aucune dépendance WordPress ni DOM.<br/>Dépôt **`dame-pwa`** : les vues et composants Ionic/Vue résident dans `dame-pwa/pwa/src/` (`DataTableToolbar.vue`, `EventsPage.vue`, `FeaturedEventsBanner`, widget Tableau de bord, galerie Piwigo native).<br/>Dépôt **`eg-media`** : façade publique/hooks (`eg_media_should_enqueue_viewer`, `Viewer::render_programmatic()`, `get_album_summary()`, `clear_album_cache()`, `create_album()`, `AlbumService::attach_piwigo_gallery()`) et route REST publique `/eg-media/v1/public/piwigo/albums/{id}/images`. |
| **Gouvernance `AGENTS.md` & Versioning** | L'ajout des 3 nouveaux shortcodes/blocs (`dame_featured_events`, `dame_tournaments_hub`, `dame_event_registration`) implique la mise à jour du périmètre d'exhaustivité des shortcodes dans `dame/AGENTS.md` (passage de 6 à 9) ; `scripts/version-sync.cjs` découvre déjà récursivement tous les `block.json` du dépôt (`findBlockJsonFiles()`). |

---

## 10. Plan de Mise en Œuvre Incrémental (Lots)

Pour sécuriser le déploiement sans régression sur l'existant, l'implémentation est découpée en 4 lots autonomes (avec étiquetage du dépôt concerné : **`[dame]`** vs **`[dame-pwa]`**) :

1. **Lot 1 — Socle Données, Gabarits, Page Vitrine Hybride & HelloAsso Automatique `[dame]`**
   - Création de l'option `dame_event_profiles` + création du nouvel onglet Réglages « Agenda » (`DAME\Admin\Settings\Tabs\Agenda`, déclaré dans `DAME\Admin\Settings\Main::$tabs`) pour administrer les gabarits.
   - Enregistrement des nouvelles Post Meta sur `dame_agenda`, mise à jour du schéma `dame_ha_campaigns` (`Upgrader`) + pagination complète de `Synchronizer::sync_campaigns()` (avec exclusion mutuelle `continuationToken`/`pageIndex`) + extension de la liste blanche `TicketingRepository`.
   - Service `EventResolver` appliqué à toutes les surfaces (y compris `[dame_agenda]`, `[dame_liste_agenda]` et le champ REST `linked_agenda` sur `benevolat`), sélecteur Page WP liée, injection automatique du bouton HelloAsso dans `CPT\Agenda::display_event_details()` (avec garde `has_shortcode()`), branchement de `registration_url` dans `Blocks\Manager`, création de `[dame_event_registration]`, et masquage automatique de l'appel à bénévoles à J+1 (y compris du badge bénévolat sur événements passés dans `[dame_agenda]`, tout en conservant les événements dans le calendrier).

2. **Lot 2 — Mise en Avant Automatique & Menus Dynamiques `[dame]` + `[dame-pwa]`**
   - **`[dame]`** : `FeaturedEventService` avec cache `dame_agenda`, shortcode `[dame_featured_events]` + bloc `dame/featured-events`, endpoint REST `GET /dame/v1/featured-events`, contrat TypeScript `src/types/api/featured-events.ts`, injection dynamique dans le menu WordPress (`wp_nav_menu_objects`), extension de `/dame/v1/pwa-menu` (IDs négatifs + opt-in `?include_agenda_items=1`), hub `[dame_tournaments_hub]` / bloc `dame/tournaments-hub`.
   - **`[dame-pwa]`** : composant carrousel `FeaturedEventsBanner` monté juste sous la carte *Préinscription Saison* dans `PublicHomePage.vue` avec navigation responsive (`wp_page` → `/page/:id`, `agenda_event` → `/agenda/:id` ou desktop *split-view* `/tabs/agenda?tab=agenda&id=:id`), appel `/dame/v1/pwa-menu?include_agenda_items=1`, exclusion de `object_type === 'dame_agenda'` du pré-chargement `fetchPage()` dans `stores/tournament.ts`, et routage des items `dame_agenda` dans `TournamentPage.vue`.

3. **Lot 3 — Checklist Anti-Oubli, Actions 1-Clic & Tableaux de Bord `[dame]` + `[dame-pwa]`**
   - **`[dame]`** : calculateur de checklist (`ChecklistEvaluator`), metabox « Cycle de vie & Checklist » avec toggles `N/A`, colonne « Préparation » dans `ListTables\Agenda`, actions 1 clic (appel bénévoles sans synchro article prématurée, brouillon promo Mailing avec redirection vers l'éditeur puis suivi dans `Mailing\Processor`), service `PreparationDashboardService`, widget Tableau de bord WordPress, endpoint REST `GET /dame/v1/events/preparation-dashboard`, champ conditionnel `preparation_summary` sur `/wp/v2/agenda`, contrat TypeScript `src/types/api/event-preparation.ts`.
   - **`[dame-pwa]`** : widget pense-bête sous « Prochains Anniversaires » dans `views/admin/HomePage.vue`, refonte responsive transverse de `DataTableToolbar.vue` (uniformisation sur `EventsPage`, `MembersPage`, `ContactsPage`, `HelloAssoPage` et `MessagesPage` : barre mobile `[Recherche | Filtres (N) | ⬇ CSV]` + ligne fine rapide/puces actives + Bottom Sheet `IonModal`), filtres Événements (colonnes masquées `period` « À venir » par défaut, `category`, `tracked`), mini-badge en liste et bloc lecture seule « Avancement de la préparation » sur `AdminAgendaDetailPage.vue` (sans lien `wp-admin`).

4. **Lot 4 — Après-Événement : Intégration `eg-media` (Piwigo) & Article Bilan `[eg-media]` + `[dame]` + `[dame-pwa]`**
   - **`[eg-media]`** : façade publique et hooks (`eg_media_should_enqueue_viewer`, `Viewer::render_programmatic()`, `eg_media_get_piwigo_albums`), `Piwigo::get_album_summary()`, exposition du hook entrant `eg_media_clear_album_cache` sur `Piwigo::clear_album_cache()` existant, `Piwigo::create_album()` (`pwg.categories.add` avec gestion d'erreur non bloquante), création de `AlbumService::attach_piwigo_gallery()` respectant le schéma JSON `_eg_media_album_items` (`{ type: 'piwigo', id, name, image_sort: 'date_asc' }`) et route REST publique `GET /wp-json/eg-media/v1/public/piwigo/albums/{id}/images`.
   - **`[dame]`** : paramétrage de l'album parent Piwigo et de l'album annuel de saison dans l'onglet Réglages « Agenda », sélecteur et création 1-clic d'album Piwigo (repli gracieux vers le sélecteur manuel si Piwigo échoue), rattachement automatique à l'album annuel `eg_media_album`, préchargement des assets + rendu programmatique sur `dame_agenda`, affichage du compteur / alerte « 0 photo » et bouton de purge cache dans la checklist, et action 1-clic « Créer l'article bilan » générant le brouillon pré-rempli avec le bloc `eg-media/viewer`.
   - **`[dame-pwa]`** : consommation de `/eg-media/v1/public/piwigo/albums/{id}/images` pour l'affichage natif de la galerie photos dans les fiches événement (`AgendaDetailPage.vue`) et articles bilan (`NewsDetailPage.vue`).
