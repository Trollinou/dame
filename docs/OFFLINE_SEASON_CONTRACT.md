# Contrat Saison & Adhérents Actifs Hors-Ligne (`DAME` → `ROI` / `EEA`)

Ce document décrit l'implémentation de référence du contrat inter-plugin permettant à **ROI** / **EEA** d'interroger **DAME** sur la saison courante, les saisons d'adhésion valides, la liste des adhérents actifs et leurs groupes `dame_group` sans aucun couplage de classes PHP.

> **Spécification d'origine :** [spec-dame-offline-season-contract.md](./spec-dame-offline-season-contract.md)

---

## 1. Architecture & Séparation des Responsabilités

- **`DAME\Repositories\MemberRepository`** (`includes/Repositories/MemberRepository.php`) : requêtes SQL préparées, projection RGPD minimale et gestion du cache objet versionné dans le groupe `dame_members`.
- **`DAME\Services\Offline_Season_Contract`** (`includes/Services/Offline_Season_Contract.php`) : enregistrement des 4 filtres WordPress publics (priorité `10`) et des hooks d'invalidation déterministe du cache.
- **`DAME\Core\Plugin`** (`includes/Core/Plugin.php`) : instanciation globale dans `Plugin::run()` (hors `is_admin()` pour disponibilité en REST API, CLI et front).

### Fenêtre de chevauchement effective (`Season_Service`)
Conformément à `DAME\Services\Season_Service::is_in_membership_overlap()` (`includes/Services/Season_Service.php`), la fenêtre de chevauchement annuelle appliquée est du **1er juillet au 30 septembre** (`07-01` → `09-30`), et non jusqu'au 31 octobre (précision par rapport à la prose de la spécification initiale).

---

## 2. Filtres WordPress Publics

Lorsque `DAME` est actif, les 4 filtres retournent **toujours une valeur typée non-`null`** (même si aucune saison n'est configurée ou si aucun adhérent n'est actif) afin que `ROI` distingue une réponse métier vide d'un contrat non enregistré (`null`).

| Filtre | Arguments | Type de retour | Règles |
| :--- | :--- | :--- | :--- |
| `dame_current_season_info` | `mixed $value` (`null`) | `array{id: int, name: string, slug: string, valid_season_ids: list<int>}` | Retourne `{id: 0, name: '', slug: '', valid_season_ids: []}` si `dame_current_season_tag_id <= 0` (toute l'année). |
| `dame_active_member_ids` | `mixed $value`, `bool $include_overlap = true` | `list<int>` | IDs distincts triés `ID ASC` (`post_type = 'adherent'`, `post_status = 'publish'`, taxonomie `dame_saison_adhesion`). `[]` si aucune saison valide. |
| `dame_active_members_with_groups` | `mixed $value`, `bool $include_overlap = true` | `array<int, list<array{id: int, name: string, slug: string}>>` | Clés strictement égales à `dame_active_member_ids`. Un adhérent actif sans groupe vaut `[]`. Groupes triés `name ASC, term_id ASC`. |
| `dame_is_member_active` | `mixed $value`, `int $member_id = 0`, `bool $include_overlap = true` | `bool` | Retourne `false` immédiatement si `$member_id <= 0`. Réutilise le cache de `get_active_member_ids_by_seasons()`. |

---

## 3. Garanties RGPD & Performance

- **Aucune donnée personnelle (PII)** : seule la projection `{id: int, name: string, slug: string}` des termes `dame_group` est exposée (aucun e-mail, téléphone, adresse, date de naissance ni représentant légal).
- **Zéro requête N+1 (`O(1)`)** : à cache froid, `get_active_members_groups_map()` exécute au maximum **2 requêtes SQL préparées** (`$wpdb->prepare` avec `%i` et `%d`), indépendamment du nombre d'adhérents.
- **Protection `IN ()`** : toute liste de saisons ou de membres vide court-circuite avant la couche SQL.

---

## 4. Cache Objet (`dame_members`) & Invalidation Déterministe

- **Clés versionnées** (TTL `1800` s) :
  - Versionneur : `active_members_cache_version` (entier `>= 1` dans le groupe `dame_members`).
  - IDs : `active_ids_v{version}_{md5(ids)}`
  - Groupes : `active_groups_v{version}_{md5(ids)}`
- **`MemberRepository::bump_active_members_cache_version()`** invalide en `O(1)` toutes les combinaisons de saisons (mono-saison et chevauchement).

| Hook WordPress | Périmètre | Action |
| :--- | :--- | :--- |
| `save_post_adherent` | Hors autosave et révision | `MemberRepository::invalidate_member_cache( $post_id )` |
| `deleted_post` | `post_type === 'adherent'` | `MemberRepository::invalidate_member_cache( $post_id )` |
| `transition_post_status` | Changement de statut sur `adherent` | `MemberRepository::invalidate_member_cache( $post_id )` |
| `set_object_terms` / `deleted_term_relationships` | `dame_saison_adhesion` | `MemberRepository::invalidate_member_cache( $object_id )` |
| `set_object_terms` / `deleted_term_relationships` | `dame_group` | `MemberRepository::bump_active_members_cache_version()` |
| `edited_dame_group` / `delete_dame_group` | Tous termes `dame_group` | `MemberRepository::bump_active_members_cache_version()` |
| `{update,add,delete}_option_dame_current_season_tag_id` | Option saison courante | `MemberRepository::bump_active_members_cache_version()` |

---

## 5. Tests & Vérifications QA

- **Tests unitaires PHPUnit** (`tests/Unit/MemberRepositoryTest.php`, `tests/Unit/OfflineSeasonContractTest.php`) : couverture complète des scénarios **T1 à T5** (14 tests, 66 assertions, doubles en mémoire dans `tests/Unit/Support/`).
- **Commandes** :
  - `vendor/bin/phpunit` (ou ciblé `vendor/bin/phpunit tests/Unit/MemberRepositoryTest.php tests/Unit/OfflineSeasonContractTest.php`)
  - `vendor/bin/phpstan analyze --memory-limit=2G` (Level 8)
  - `vendor/bin/phpcs` (`WordPress-Core`, `WordPress-Extra`)
