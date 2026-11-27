# SGD — Priorisation des tâches

> Mis à jour : 8 septembre 2026 — Blocs A→G + J + K + L complétés. BLOC P (Notifications) et BLOC M (Auto-inscription) implémentés en code, migrations backend BLOC M pas encore exécutées.
> Stack : Laravel 12 · GraphQL · Next.js 16

## ⚠️ À faire avant de reprendre (après redémarrage machine)

```
docker compose up -d
docker compose exec app php artisan migrate
docker compose exec frontend npm install
docker compose restart frontend
```

- Migrations BLOC P (`notifications`, réglages rappels sur `dahiras`) : ✅ confirmées passées par l'utilisateur.
- Migrations BLOC M (`account_status` sur `members`, table `member_invitations`) : ⬜ **pas encore exécutées** — lancer `php artisan migrate` ci-dessus.
- `npm install` requis côté frontend pour la dépendance `qrcode` (BLOC M, QR code d'invitation) — pas encore installée.
- Test d'envoi de notification (BLOC P) reporté par l'utilisateur — à refaire une fois les identifiants Twilio disponibles.
- Test du flow d'inscription par invitation (BLOC M) pas encore effectué.

---

## Légende

| Symbole | Status |
|---------|--------|
| ✅ | Terminé |
| 🔄 | En cours |
| ⬜ | À faire |
| ⛔ | Bloqué |

---

## BLOC A — Backend : Logique métier manquante

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| A1 | `RotationService.php` — algorithme 6 critères | CRITIQUE | ✅ |
| A2 | `RotationMutation.php` — `autoScheduleRotation` + `updateRotationStatus` | CRITIQUE | ✅ |
| A3 | `DashboardQuery.php` — stats agrégées (KPIs) | HAUTE | ✅ |
| A4 | `schema.graphql` — ajout `suggestNextHouse`, `autoScheduleRotation`, `dashboardStats` | HAUTE | ✅ |

---

## BLOC B — Frontend : Pages manquantes

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| B1 | `/dashboard/rotations/page.tsx` — liste + planification auto/manuelle | CRITIQUE | ✅ |
| B2 | `/dashboard/families/page.tsx` — CRUD familles + maisons | HAUTE | ✅ |
| B3 | `/dashboard/finance/page.tsx` — cotisations + dépenses + solde | HAUTE | ✅ |
| B4 | `/dashboard/assignments/page.tsx` — tâches par rotation | MOYENNE | ✅ |
| B5 | `/dashboard/settings/page.tsx` — profil Dahira | MOYENNE | ✅ |

---

## BLOC C — Frontend : KPIs Dashboard dynamiques

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| C1 | Query `GET_DASHBOARD_STATS` | HAUTE | ✅ |
| C2 | `dashboard/page.tsx` — connecter KPIs réels | HAUTE | ✅ |

---

## BLOC D — GraphQL Frontend : queries/mutations manquantes

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| D1 | `graphql/queries/rotations.ts` | HAUTE | ✅ |
| D2 | `graphql/queries/families.ts` | HAUTE | ✅ |
| D3 | `graphql/queries/finance.ts` | HAUTE | ✅ |
| D4 | `graphql/mutations/rotations.ts` | HAUTE | ✅ |
| D5 | `graphql/mutations/families.ts` | HAUTE | ✅ |
| D6 | `graphql/mutations/finance.ts` | HAUTE | ✅ |

---

## BLOC E — Phase 3 Multi-tenant

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| E1 | Middleware `ResolveTenantMiddleware` (sous-domaine / header X-Tenant-ID) | HAUTE | ✅ |
| E2 | `TenantManager` singleton + `TenantScope` Eloquent (7 modèles) | HAUTE | ✅ |
| E3 | Migration PostgreSQL Row-Level Security | MOYENNE | ✅ |
| E4 | Page d'accueil publique + `/register` onboarding Dahira | HAUTE | ✅ |
| E5 | `AppServiceProvider` singleton + `bootstrap/app.php` middleware | HAUTE | ✅ |
| E6 | CORS wildcard `*.sgd.sn` + `X-Tenant-ID` dans Apollo headers | HAUTE | ✅ |
| E7 | `TenantIsolationTest.php` — tests isolation cross-tenant | HAUTE | ✅ |
| E8 | Invitation membres (lien / SMS) | BASSE | ⬜ |

---

## BLOC F — Phase 4 Production DevOps

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| F1 | `docker-compose.prod.yml` + images multi-stage | HAUTE | ⬜ |
| F2 | Nginx wildcard SSL (`*.sgd.sn`) | HAUTE | ⬜ |
| F3 | Script backup PostgreSQL → S3 / B2 | HAUTE | ⬜ |
| F4 | CI/CD GitHub Actions (test → build → deploy) | MOYENNE | ⬜ |
| F5 | Monitoring Sentry + alertes | MOYENNE | ⬜ |

---

## Ordre d'exécution recommandé

```
BLOC A (backend logique métier)
  → BLOC D (queries/mutations frontend)
    → BLOC B (pages frontend)
      → BLOC C (dashboard KPIs)
        → BLOC E (multi-tenant)
          → BLOC F (devops)
```

---

## Dépendances critiques

- `B1` (rotations frontend) dépend de `A1` + `A2` + `A4`
- `C2` (dashboard KPIs) dépend de `A3` + `A4` + `C1`
- `E1`→`E3` doivent être faites avant tout déploiement multi-dahira
- `F1`→`F5` requiert que Phase 2 soit complète à 100%

---

## BLOC G — Code Review Backend (2026-04-20)

> Corrections issues du code review complet du backend Laravel/GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| G1 | ✅ Supprimer credentials hardcodés du seeder → lire `SUPER_ADMIN_EMAIL/PASSWORD` depuis `.env` | 🔴 CRITIQUE | ✅ |
| G2 | ✅ Désactiver introspection GraphQL automatiquement en `production` | 🔴 CRITIQUE | ✅ |
| G3 | Ajouter contrainte unique `(house_id, scheduled_date)` en migration (doublons rotations) | 🔴 CRITIQUE | ⬜ |
| G4 | ✅ Ajouter `@rules` validation sur tous les inputs GraphQL (email, phone, montants, enums) | 🟠 HAUTE | ✅ |
| G5 | ✅ Fixer pagination Lighthouse : `max_count: 100`, `default_count: 20` (était `null` = DoS) | 🟠 HAUTE | ✅ |
| G6 | ✅ Ajouter rate limiting `throttle:graphql` 60 req/min sur la route `/graphql` | 🟠 HAUTE | ✅ |
| G7 | ✅ Désactiver debug Lighthouse (`INCLUDE_TRACE`) hors environnement local | 🟠 HAUTE | ✅ |
| G8 | Ajouter `SoftDeletes` au modèle `Member` (incohérence avec les autres modèles) | 🟠 HAUTE | ⬜ |
| G9 | Ajouter contrainte unique sur `dahiras.slug` en migration (race condition inscription) | 🟠 HAUTE | ⬜ |
| G10 | Ajouter cascade delete `assignments` → quand un `Member` est supprimé | 🟠 HAUTE | ⬜ |
| G11 | Écrire tests PHPUnit : auth, tenant scoping, algorithme de rotation | 🟡 MOYEN | ⬜ |
| G12 | Optimiser `dashboardStats` : cache + éviter N+1 queries | 🟡 MOYEN | ⬜ |
| G13 | Sanitiser messages d'erreur de `autoScheduleRotation` (ne pas exposer logique interne) | 🟡 MOYEN | ⬜ |
| G14 | Ajouter gestion des timezones (casts Carbon explicites sur les champs date) | 🟡 MOYEN | ⬜ |
| G15 | Vérifier `.env` dans `.gitignore`, ajouter `@description` aux types GraphQL | 🟢 BAS | ⬜ |

---

## BLOC H — Code Review Frontend (2026-04-20)

> Corrections issues du code review complet du frontend Next.js/React/Apollo

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| H1 | ✅ Supprimer `NEXTAUTH_SECRET` hardcodé de `.env.local`, créer `.env.example` avec placeholder | 🔴 CRITIQUE | ✅ |
| H2 | ✅ Créer `middleware.ts` Next.js pour protéger `/dashboard/*` côté serveur | 🔴 CRITIQUE | ✅ |
| H3 | ✅ Token écrit en cookie `SameSite=Strict` en plus du localStorage (middleware peut le lire) | 🔴 CRITIQUE | ✅ |
| H4 | Ajouter `error.tsx` dans `/dashboard/` (Error Boundary) — crash total sans fallback UI | 🟠 HAUTE | ⬜ |
| H5 | Remplacer tous les `alert()` par des toasts Radix UI (déjà installé) | 🟠 HAUTE | ⬜ |
| H6 | Implémenter RBAC côté front : masquer Finance/Settings/Assignments selon le rôle | 🟠 HAUTE | ⬜ |
| H7 | Implémenter pagination UI sur toutes les listes (membres, familles, finances) — bloqué page 1 | 🟠 HAUTE | ⬜ |
| H8 | Remplacer tous les types `any` par les types de `types/index.ts` | 🟡 MOYEN | ⬜ |
| H9 | Créer composant `<Toast>` global (succès, erreur, confirmation) | 🟡 MOYEN | ⬜ |
| H10 | Ajouter skeleton loaders pour les chargements initiaux de pages | 🟡 MOYEN | ⬜ |
| H11 | Implémenter `optimisticResponse` Apollo sur les mutations (delete, update) | 🟡 MOYEN | ⬜ |
| H12 | Extraire l'état des formulaires modaux (8+ `useState` dans Finance) en custom hooks | 🟡 MOYEN | ⬜ |
| H13 | Gérer les erreurs réseau dans `lib/apollo.ts` avec feedback utilisateur | 🟡 MOYEN | ⬜ |
| H14 | Validation client : montants (min 0.01), capacités (min 1), dates futures pour rotations | 🟡 MOYEN | ⬜ |
| H15 | Remplacer `confirm()` natifs par modales Radix Dialog accessibles | 🟡 MOYEN | ⬜ |
| H16 | Écrire tests Playwright E2E : login, créer membre, planifier rotation, contribution | 🟢 BAS | ⬜ |
| H17 | Ajouter Firefox/Safari dans `playwright.config.ts` | 🟢 BAS | ⬜ |
| H18 | Supprimer dépendances inutilisées : `clsx`, `@radix-ui/react-avatar` | 🟢 BAS | ⬜ |
| H19 | Ajouter `aria-label` sur les inputs de recherche et icônes interactives | 🟢 BAS | ⬜ |
| H20 | Navigation clavier dans les modales (Escape, Tab order logique) | 🟢 BAS | ⬜ |

---

## BLOC J — Finance v2 : Module complet multi-onglets

> Refonte totale de la page Finance pour couvrir les cotisations de tours, le Ziar Annuel, les événements (Thiant, Petit Ziar…) et le Social.  
> Référence : `exemple rotation.md`

### J — Backend Laravel / GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| J1 | Ajouter `category` (grand / petit) + `weekly_amount` sur `members` — migration + fillable + GraphQL type | 🔴 CRITIQUE | ⬜ |
| J2 | Créer migration `finance_events` (id, dahira_id, name, type, target_amount, collected_amount, deadline, status) | 🔴 CRITIQUE | ⬜ |
| J3 | Refactorer migration `contributions` → `finance_transactions` : ajouter `event_id nullable`, `rotation_id nullable`, `type` enum (tour / ziar / thiant / social / autre) | 🔴 CRITIQUE | ⬜ |
| J4 | Créer modèles `FinanceEvent` + `FinanceTransaction` avec relations Dahira / Member / Rotation | 🔴 CRITIQUE | ⬜ |
| J5 | GraphQL mutations : `createFinanceEvent`, `updateFinanceEvent`, `deleteFinanceEvent`, `recordTourPayments` (bulk — valider plusieurs membres d'un tour en une requête) | 🔴 CRITIQUE | ⬜ |
| J6 | GraphQL queries : `financeEvents`, `tourPaymentStatus(rotation_id)`, `ziarAnnuelStats`, `socialStats` | 🔴 CRITIQUE | ⬜ |
| J7 | Logique métier : quand un paiement de tour est validé → créer automatiquement une transaction `type=ziar` qui crédite le Ziar Annuel | 🟠 HAUTE | ⬜ |
| J8 | Logique métier : calculer `collected_amount` sur `finance_events` en temps réel (trigger ou accessor Eloquent) | 🟠 HAUTE | ⬜ |
| J9 | GraphQL query `financeStats` : top cotisant, maison la plus régulière, taux global paiement, montant annuel prévisionnel, retards actuels | 🟡 MOYEN | ⬜ |

### J — Frontend Next.js
| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| J10 | Mettre à jour `types/index.ts` : `MemberCategory` → fait dans BLOC K | 🔴 CRITIQUE | ✅ |
| J11 | Créer `graphql/queries/finance-v2.ts` (voir BLOC K + rotations query enrichie) | 🔴 CRITIQUE | 🔄 |
| J12 | Créer `graphql/mutations/finance-v2.ts` : `RECORD_TOUR_PAYMENTS` bulk → backend à faire (J5) | 🔴 CRITIQUE | ⬜ |
| J13 | Refactorer `/dashboard/finance/page.tsx` → layout 5 onglets : **Tours · Ziar Annuel · Événements · Social · Statistiques** | 🔴 CRITIQUE | ✅ |
| J14 | **Onglet Tours** : liste des rotations cliquables → drawer avec tableau membres (catégorie, montant attendu, payé ✅/❌, saisie rapide, « Tout valider ») | 🔴 CRITIQUE | ✅ |
| J15 | **Onglet Ziar Annuel** : KPIs (total caisse, tours effectués, membres cotisants, en attente) + liste des cotisations | 🟠 HAUTE | ✅ |
| J16 | **Onglet Événements** : exemples statiques + message "bientôt" — backend `finance_events` requis pour version complète | 🟠 HAUTE | 🔄 |
| J17 | **Onglet Social** : filtre adiya/don + KPIs + table | 🟠 HAUTE | ✅ |
| J18 | **Onglet Statistiques** : top cotisants, taux paiement, prévisionnel IA, chart barres | 🟡 MOYEN | ✅ |
| J19 | UX saisie rapide mobile : inline edit, auto-save, navigation Tab entre cellules, snackbar succès | 🟡 MOYEN | ⬜ |
| J20 | Filtres transversaux : Mois / Maison / Membre / Type événement / Payé–Non payé + recherche instantanée | 🟡 MOYEN | ⬜ |

---

## BLOC K — Module Catégories de Membres

> Permet d'associer une cotisation hebdomadaire attendue par membre (Grand=200, Moyen=100, Petit=50 FCFA)

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| K1 | Migration `create_member_categories_table` (dahira_id, name, label, weekly_amount, color, is_default, sort_order) | 🔴 CRITIQUE | ✅ |
| K2 | Migration `add_member_category_id_to_members` (FK nullable → nullOnDelete) | 🔴 CRITIQUE | ✅ |
| K3 | Modèle `MemberCategory.php` avec TenantScope + fillable + casts | 🔴 CRITIQUE | ✅ |
| K4 | `Member.php` → ajouter `member_category_id` au fillable + relation `category()` | 🔴 CRITIQUE | ✅ |
| K5 | `DahiraMutation.php` → seed 3 catégories par défaut (Grand/Moyen/Petit) à la création d'une Dahira | 🟠 HAUTE | ✅ |
| K6 | `schema.graphql` → type `MemberCategory`, query `memberCategories`, mutations CRUD, inputs, `category` sur `Member`, `member_category_id` sur inputs | 🔴 CRITIQUE | ✅ |
| K7 | Frontend `types/index.ts` → interface `MemberCategory`, champ `category?` sur `Member` | 🔴 CRITIQUE | ✅ |
| K8 | Frontend `graphql/queries/categories.ts` + `mutations/categories.ts` | 🔴 CRITIQUE | ✅ |
| K9 | Frontend `/dashboard/categories/page.tsx` — CRUD catégories avec color picker | 🟠 HAUTE | ✅ |
| K10 | Sidebar → lien "Catégories" | 🟠 HAUTE | ✅ |
| K11 | `MemberForm.tsx` / `MemberModal.tsx` → sélecteur catégorie + `member_category_id` dans mutations | 🟠 HAUTE | ✅ |
| K12 | Liste membres → badge coloré catégorie (mobile + desktop colonne) | 🟡 MOYEN | ✅ |
| K13 | `GET_MEMBERS` query → inclure `category { id name label color weekly_amount }` | 🟡 MOYEN | ✅ |

---

## BLOC J — Finance v2 : Module complet multi-onglets

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| I1 | Export CSV/PDF : membres, contributions, dépenses | 🟡 MOYEN | ⬜ |
| I2 | Notifications email/SMS lors d'une rotation planifiée | 🟡 MOYEN | ⬜ |
| I3 | Logs d'audit (qui a modifié quoi et quand) | 🟡 MOYEN | ⬜ |
| I4 | Import en masse de membres via CSV | 🟡 MOYEN | ⬜ |
| I5 | Rotations récurrentes automatiques (planning multi-semaines) | 🟢 BAS | ⬜ |
| I6 | Filtres avancés sur les listes (quartier, statut, période) | 🟢 BAS | ⬜ |
| I7 | Graphiques dashboard (évolution cotisations, taux de présence) | 🟢 BAS | ⬜ |

---

## BLOC L — Moteur de Rotation Intelligent

> Implémentation du moteur complet : score composite, replanning, rebuild, logs  
> Référence : `# 🎯 Solution globale à implémenter pour.md` + `prompt_amelioration_algo.md`

### L — Backend Laravel

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| L1 | Migration : `availability_status`, `absence_frequency`, `priority_score` sur `members` · `is_headquarters` sur `houses` · table `rotation_logs` · tables `rotation_rebuilds` + `rotation_rebuild_items` | 🔴 CRITIQUE | ✅ |
| L2 | `RotationService.php` — score composite membre (35% jours sans tour · 25% dispo · 20% absences · 15% récence · 5% suspension) remplace le tri simple | 🔴 CRITIQUE | ✅ |
| L3 | `RotationReplannerService.php` — `detectProblem` · `classifyGravity` · `generateSolutions` (swap/siège/report/smart_swap) · `scoreSolution` · `suggestBestSolution` | 🔴 CRITIQUE | ✅ |
| L4 | `RotationPlannerService.php` — `previewRebuild` · `applyRebuild` · `cancelRebuild` · zones verrouillée (<2 sem) / flexible | 🔴 CRITIQUE | ✅ |
| L5 | `RotationLogService.php` — `logChange` · `getHistory` · traçabilité complète | 🟠 HAUTE | ✅ |
| L6 | Statuts enrichis : Rotation (+`ongoing` `rescheduled` `headquarters`) · Member (`availability_status`: available/unavailable/travel/sick/suspended) | 🟠 HAUTE | ✅ |
| L7 | `schema.graphql` — nouveaux types/enums/mutations : `suggestSolution` · `previewRebuild` · `applyRebuild` · `cancelRebuild` · `setMemberAvailability` | 🟠 HAUTE | ✅ |

### L — Frontend Next.js

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| L8 | Page Membres — badge + selector `availability_status` (disponible / absent / voyage / malade / suspendu) | 🟠 HAUTE | ⬜ |
| L9 | Page Rotations — bouton "Siège / Solution" sur chaque tour : modal avec solutions scorées et confirmation | 🟠 HAUTE | ⬜ |
| L10 | Page Rotations — bouton "🔄 Recréer le planning" : modal prévisualisation diff avant/après + modes + apply | 🟠 HAUTE | ⬜ |
| L11 | Page Rotations — historique des modifications par tour (onglet ou drawer) | 🟡 MOYEN | ⬜ |

---

## BLOC M — Auto-inscription & invitations membres

> Lien d'inscription unique par Dahira (+ QR code), formulaire public, membre "en attente" avant activation de compte
> Référence : vision "Application intelligente de gestion de Dahira" (2026-09-07)

### M — Backend Laravel / GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| M1 | Migration `member_invitations` (token unique, dahira_id, member_id nullable, expires_at, used_at, max_uses, uses_count) | 🔴 CRITIQUE | ✅ |
| M2 | Modèle `MemberInvitation` + génération token sécurisé (`Str::random(40)`) | 🔴 CRITIQUE | ✅ |
| M3 | Colonne `account_status` sur `members` (pending/invited/active), backfill des membres déjà liés à un compte | 🔴 CRITIQUE | ✅ |
| M4 | Mutation `generateInvitationLink(dahira_id)` → lien général réutilisable (find-or-create) | 🔴 CRITIQUE | ✅ |
| M5 | Query publique `invitationInfo(token)` — nom/logo dahira, prefill si invitation individuelle, sans auth | 🟠 HAUTE | ✅ |
| M6 | Mutation publique `registerViaInvitation(token, input)` → crée/active le compte, connecte automatiquement (retourne un `AuthPayload`) | 🔴 CRITIQUE | ✅ |
| M7 | Mutation `sendMemberInvitation(member_id, channel)` — envoie le lien à un membre créé manuellement via `TwilioService` | 🟡 MOYEN | ✅ |
| M8 | Rate limiting dédié sur `registerViaInvitation` (5 tentatives/min/IP via `RateLimiter`) | 🟠 HAUTE | ✅ *(pas de CAPTCHA — à durcir si abus constaté)* |

### M — Frontend Next.js

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| M9 | Page publique `/join/[token]` — formulaire d'inscription, connexion automatique après création | 🔴 CRITIQUE | ✅ |
| M10 | Génération QR code (lib `qrcode`, à installer) + bouton "Copier le lien" / "Partager WhatsApp" | 🟠 HAUTE | ✅ |
| M11 | Page Membres → bouton "Inviter des membres" (lien général) + bouton par ligne "Envoyer une invitation" (membre individuel) | 🟠 HAUTE | ✅ |
| M12 | Liste membres → badge statut compte (pending/invited/active) | 🟡 MOYEN | 🔄 *(badge fait, filtre dédié pas encore ajouté)* |

---

## BLOC N — Familles & relations entre membres

> Modélise la structure familiale/foyer pour informer le moteur de rotation (ne pas planifier deux membres de la même famille sur des tours rapprochés, regrouper par foyer)

### N — Backend Laravel / GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| N1 | Migration `member_relationships` (member_id, related_member_id, relation_type, dahira_id) | 🔴 CRITIQUE | ⬜ |
| N2 | Modèle `MemberRelationship` + relations bidirectionnelles sur `Member` | 🔴 CRITIQUE | ⬜ |
| N3 | `schema.graphql` — enum `RelationType` (pere/mere/enfant/frere/soeur/epoux/epouse/autre), type `MemberRelationship` | 🔴 CRITIQUE | ⬜ |
| N4 | Mutations `createMemberRelationship`, `deleteMemberRelationship` | 🔴 CRITIQUE | ⬜ |
| N5 | Query `memberRelationships(member_id)` + `familyGroups(dahira_id)` (regroupement par foyer) | 🟠 HAUTE | ⬜ |
| N6 | `RotationService`/`RotationPlannerService` — pénalité score si 2 membres même famille sur tours proches | 🟠 HAUTE | ⬜ |

### N — Frontend Next.js

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| N7 | Fiche membre → section "Famille" (liste des liens + ajout relation, recherche membre) | 🟠 HAUTE | ⬜ |
| N8 | Vue "Foyers" (regroupement famille) — lecture seule pour commencer | 🟡 MOYEN | ⬜ |

---

## BLOC O — Géolocalisation & proximité

> `House` a déjà `latitude`/`longitude` en base — `Member` ne les a pas encore, et le mode `geographic` de `RotationPlannerService` est un stub (filtre juste par disponibilité, aucun vrai calcul de distance)

### O — Backend Laravel / GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| O1 | Migration : ajouter `latitude`, `longitude`, `geocoded_at` sur `members` | 🔴 CRITIQUE | ⬜ |
| O2 | Service `GeocodingService` (API géocodage adresse → lat/lng, ex Nominatim) | 🟠 HAUTE | ⬜ |
| O3 | Utilitaire distance Haversine + méthode `nearbyMembers(member_id, radius_km)` | 🟠 HAUTE | ⬜ |
| O4 | Implémenter réellement le mode `geographic` dans `RotationPlannerService` (score basé sur distance domicile↔maison, regroupement voisins) | 🔴 CRITIQUE | ⬜ |
| O5 | Règles de confidentialité : exposer `distance_km`/quartier calculés, jamais lat/lng brut aux autres membres via GraphQL | 🔴 CRITIQUE | ⬜ |

### O — Frontend Next.js

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| O6 | Formulaire membre → bouton "Utiliser ma position" (Geolocation API navigateur) | 🟡 MOYEN | ⬜ |
| O7 | Carte optionnelle (Leaflet) — maisons + zones approximatives (pas de point exact par membre) | 🟢 BAS | ⬜ |

---

## BLOC P — Centre de notifications WhatsApp/SMS

> `TwilioService.sendWhatsApp` existe déjà mais n'est utilisé que pour l'OTP de reset password — ce bloc le généralise en vrai centre de communication avec audiences, rappels programmés et historique

### P — Backend Laravel / GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| P1 | `TwilioService` → ajouter `sendSms` (fallback), généraliser au-delà de l'OTP | 🔴 CRITIQUE | ✅ |
| P2 | Migration `notifications` (dahira_id, channel, recipient_type, recipient_id, template, message, status, sent_at, delivered_at, error) | 🔴 CRITIQUE | ✅ |
| P3 | Modèle `Notification` + templates de message (variables `{member_name}`, `{date}`, `{house_label}`, `{dahira_name}`…) | 🔴 CRITIQUE | ✅ *(templates codés en dur dans `NotificationService`, pas de CRUD DB — à revoir si un éditeur visuel est voulu, cf BLOC Q)* |
| P4 | Service `NotificationService` — résolution audience (tous/tour/maison/groupe perso — famille & quartier différés, dépendent BLOC N/O) + envoi + fallback SMS si WhatsApp échoue | 🔴 CRITIQUE | ✅ |
| P5 | Commande Artisan `SendScheduledReminders` + `Schedule::command()` (routes/console.php) — rappels 24h/2h avant tour, activables par Dahira. Nécessite le nouveau service docker `scheduler` (`php artisan schedule:work`) | 🟠 HAUTE | ✅ |
| P6 | Webhook Twilio statut de livraison (`POST /api/webhooks/twilio/status`) → mise à jour `notifications.status` | 🟠 HAUTE | ✅ *(actif seulement si `APP_URL` est une URL publique, pas localhost)* |
| P7 | Mutation `sendNotification(audience, channel, template, custom_message)` + Query `notifications`, `notificationStats` | 🔴 CRITIQUE | ✅ |
| P8 | Réglages par Dahira : `default_tour_time`, `reminders_24h_enabled`, `reminders_2h_enabled` (étend `updateDahira` existant) | 🟡 MOYEN | ✅ |

### P — Frontend Next.js

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| P9 | Page `/dashboard/notifications` — composer message, sélection audience, aperçu | 🔴 CRITIQUE | ✅ *(pas d'aperçu d'affiche — c'est BLOC Q)* |
| P10 | Historique envois avec statuts (délivré/échec/en attente) + filtres canal/statut | 🟠 HAUTE | ✅ |
| P11 | Paramètres → toggle rappels automatiques 24h/2h + heure habituelle des tours | 🟡 MOYEN | ✅ |
| P12 | Dashboard — KPI communication (envoyés/délivrés/échecs par canal) | 🟡 MOYEN | 🔄 *(fait sur la page Notifications elle-même, pas encore remonté sur `/dashboard`)* |

---

## BLOC Q — Affiches & annonces générées (templates)

> Génération automatique d'une affiche numérique à partir d'un template personnalisable par Dahira, à chaque création de tour/événement

### Q — Backend Laravel / GraphQL

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| Q1 | Migration `announcement_templates` (dahira_id, name, config JSON : couleurs/logo/police/layout) | 🟠 HAUTE | ⬜ |
| Q2 | Service de génération d'image (Intervention Image / GD, ou rendu HTML→image) | 🟠 HAUTE | ⬜ |
| Q3 | Mutation `generateAnnouncement(rotation_id ou event_id, template_id)` → image + texte prêts à partager | 🟠 HAUTE | ⬜ |

### Q — Frontend Next.js

| # | Tâche | Priorité | Status |
|---|-------|----------|--------|
| Q4 | Éditeur de template simple — `/dashboard/settings/templates` (logo, couleurs, position texte) | 🟡 MOYEN | ⬜ |
| Q5 | Bouton "Générer l'affiche" sur un tour/événement → preview + téléchargement/partage WhatsApp | 🟡 MOYEN | ⬜ |

---

## Ordre d'exécution recommandé (nouveaux blocs M→Q)

```
BLOC P (notifications — s'appuie sur Twilio déjà branché, indépendant)
  → BLOC M (auto-inscription — grossit la base de membres)
    → BLOC N (familles — prérequis pour le scoring social)
      → BLOC O (géolocalisation — le plus complexe, dépend d'un vrai jeu de données membres)
        → BLOC Q (affiches — cosmétique, peut venir à tout moment après P)
```

Dépendances notables :
- `O4` (mode `geographic` réel) a plus de valeur une fois `N` (familles) fait — les deux nourrissent le même score composite de `RotationService`
- `P5` (rappels programmés) nécessite un worker de queue actif (Redis déjà présent dans `docker-compose.yml`)
- `M7` (envoi d'invitation) dépend de `P1` (généralisation Twilio)

---

## CHECKLIST AVANT MISE EN PRODUCTION

- [ ] `NEXTAUTH_SECRET` changé et injecté via CI/CD
- [ ] `LIGHTHOUSE_SECURITY_DISABLE_INTROSPECTION=true` en production
- [ ] `SUPER_ADMIN_EMAIL/PASSWORD` définis dans `.env` de production
- [ ] HTTPS activé sur le serveur
- [ ] CORS backend restreint au domaine frontend uniquement
- [ ] Backups base de données configurés et testés
- [ ] Monitoring d'erreurs configuré (Sentry recommandé)
- [ ] Protection DDoS active (Cloudflare)
- [ ] Tests E2E passent sur staging
- [ ] Variables d'environnement vérifiées (aucun `.env.local` commité)
