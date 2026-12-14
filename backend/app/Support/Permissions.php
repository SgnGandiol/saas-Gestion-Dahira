<?php

namespace App\Support;

/**
 * Catalogue des permissions du bureau et grille par défaut des rôles.
 * Source unique : seeder, contrôle des mutations, écran « Équipe dirigeante ».
 *
 * Un compte a un rôle (permissions par défaut) et, en option, des permissions
 * individuelles en plus (permissions directes Spatie). super_admin passe partout.
 */
final class Permissions
{
    public const MEMBERS_MANAGE       = 'members.manage';
    public const MEMBERS_COLLECTORS   = 'members.collectors';
    public const MEMBER_ACCESS_MANAGE = 'member_access.manage';
    public const CATEGORIES_MANAGE    = 'categories.manage';
    public const HOUSES_MANAGE        = 'houses.manage';
    public const TOURS_MANAGE         = 'tours.manage';
    public const AGENDA_MANAGE        = 'agenda.manage';
    public const EVENTS_MANAGE        = 'events.manage';
    public const TASKS_MANAGE         = 'tasks.manage';
    public const FINANCE_RECORD       = 'finance.record';
    public const FINANCE_CORRECT      = 'finance.correct';
    public const EXPENSES_MANAGE      = 'expenses.manage';
    public const NOTIFICATIONS_SEND   = 'notifications.send';
    public const DAHIRA_SETTINGS      = 'dahira.settings';
    public const USERS_MANAGE         = 'users.manage';

    /** Rôles du bureau attribuables par un administrateur (jamais super_admin). */
    public const STAFF_ROLES = ['admin', 'secretaire', 'tresorier', 'organisateur'];

    /** Tous les rôles connus (membre : ancien compte par invitation, aucun droit). */
    public const ROLES = ['super_admin', 'admin', 'tresorier', 'secretaire', 'organisateur', 'membre'];

    /** code => [groupe, libellé] */
    public const CATALOG = [
        self::MEMBERS_MANAGE       => ['Membres', 'Créer, modifier, archiver les membres ; invitations'],
        self::MEMBERS_COLLECTORS   => ['Membres', 'Désigner les membres financiers'],
        self::MEMBER_ACCESS_MANAGE => ['Membres', 'Accès des membres : liens, codes, appareils, journal du profil'],
        self::CATEGORIES_MANAGE    => ['Membres', 'Gérer les catégories'],
        self::HOUSES_MANAGE        => ['Tours', 'Gérer les maisons'],
        self::TOURS_MANAGE         => ['Tours', 'Planifier et modifier les tours'],
        self::TASKS_MANAGE         => ['Tours', 'Gérer les tâches'],
        self::AGENDA_MANAGE        => ['Agenda', 'Gérer l\'agenda et les dates des fêtes'],
        self::EVENTS_MANAGE        => ['Agenda', 'Gérer les événements, cotisations d\'événement et transport'],
        self::FINANCE_RECORD       => ['Finances', 'Enregistrer les paiements'],
        self::FINANCE_CORRECT      => ['Finances', 'Corriger ou annuler un paiement ; historique des saisies'],
        self::EXPENSES_MANAGE      => ['Finances', 'Enregistrer les dépenses'],
        self::NOTIFICATIONS_SEND   => ['Communication', 'Envoyer des notifications'],
        self::DAHIRA_SETTINGS      => ['Administration', 'Modifier les paramètres du dahira'],
        self::USERS_MANAGE         => ['Administration', 'Gérer les comptes de l\'équipe'],
    ];

    /** Grille par défaut rôle => permissions. */
    public const DEFAULTS = [
        'admin' => ['*'],
        'secretaire' => [
            self::MEMBERS_MANAGE, self::MEMBER_ACCESS_MANAGE, self::CATEGORIES_MANAGE,
            self::HOUSES_MANAGE, self::NOTIFICATIONS_SEND,
        ],
        'tresorier' => [
            self::MEMBERS_MANAGE, self::MEMBERS_COLLECTORS, self::FINANCE_RECORD,
            self::FINANCE_CORRECT, self::EXPENSES_MANAGE, self::EVENTS_MANAGE,
        ],
        'organisateur' => [
            self::TOURS_MANAGE, self::AGENDA_MANAGE, self::EVENTS_MANAGE, self::TASKS_MANAGE,
        ],
        'membre' => [],
        'super_admin' => [], // Gate::before
    ];

    /** Permissions par défaut d'un rôle (codes). */
    public static function forRole(string $role): array
    {
        $perms = self::DEFAULTS[$role] ?? [];

        return $perms === ['*'] ? array_keys(self::CATALOG) : $perms;
    }

    /**
     * Mutation => permission requise (hors super_admin).
     * Toute mutation doit figurer ici ou dans une liste de MutationAccessDirective
     * (test PermissionsTest::test_every_mutation_is_classified).
     */
    public const MUTATIONS = [
        // Membres
        'createMember' => self::MEMBERS_MANAGE, 'updateMember' => self::MEMBERS_MANAGE,
        'deleteMember' => self::MEMBERS_MANAGE, 'updateMemberAvailability' => self::MEMBERS_MANAGE,
        'sendMemberInvitation' => self::MEMBERS_MANAGE, 'generateInvitationLink' => self::MEMBERS_MANAGE,
        'setMemberCollector' => self::MEMBERS_COLLECTORS,
        'generateMemberLoginLink' => self::MEMBER_ACCESS_MANAGE, 'generateMemberLoginLinks' => self::MEMBER_ACCESS_MANAGE,
        'revokeMemberDevice' => self::MEMBER_ACCESS_MANAGE,
        'createMemberCategory' => self::CATEGORIES_MANAGE, 'updateMemberCategory' => self::CATEGORIES_MANAGE,
        'deleteMemberCategory' => self::CATEGORIES_MANAGE,
        // Tours
        'createHouse' => self::HOUSES_MANAGE, 'updateHouse' => self::HOUSES_MANAGE, 'deleteHouse' => self::HOUSES_MANAGE,
        'scheduleRotation' => self::TOURS_MANAGE, 'schedulePeriodRotations' => self::TOURS_MANAGE,
        'autoScheduleRotation' => self::TOURS_MANAGE, 'reorderRotations' => self::TOURS_MANAGE,
        'rescheduleRotation' => self::TOURS_MANAGE, 'cancelRotation' => self::TOURS_MANAGE,
        'updateRotationStatus' => self::TOURS_MANAGE, 'applyRebuild' => self::TOURS_MANAGE,
        'cancelRebuild' => self::TOURS_MANAGE, 'applyRotationSolution' => self::TOURS_MANAGE,
        'planCustomRotations' => self::TOURS_MANAGE,
        'createAssignment' => self::TASKS_MANAGE, 'deleteAssignment' => self::TASKS_MANAGE,
        'toggleAssignment' => self::TASKS_MANAGE,
        // Agenda / événements
        'createAgendaEntry' => self::AGENDA_MANAGE, 'updateAgendaEntry' => self::AGENDA_MANAGE,
        'deleteAgendaEntry' => self::AGENDA_MANAGE, 'moveAgendaItem' => self::AGENDA_MANAGE,
        'confirmReligiousDate' => self::AGENDA_MANAGE, 'resetReligiousDate' => self::AGENDA_MANAGE,
        'createEvent' => self::EVENTS_MANAGE, 'updateEvent' => self::EVENTS_MANAGE,
        'deleteEvent' => self::EVENTS_MANAGE, 'closeEvent' => self::EVENTS_MANAGE,
        'configureZiarTransport' => self::EVENTS_MANAGE, 'setEventTravelers' => self::EVENTS_MANAGE,
        'markEventTravelersReviewed' => self::EVENTS_MANAGE,
        // Finances
        'recordContribution' => self::FINANCE_RECORD,
        'updateContribution' => self::FINANCE_CORRECT, 'cancelContribution' => self::FINANCE_CORRECT,
        'createExpense' => self::EXPENSES_MANAGE,
        // Communication / administration
        'sendNotification' => self::NOTIFICATIONS_SEND,
        'updateDahira' => self::DAHIRA_SETTINGS,
        'linkMemberUser' => self::USERS_MANAGE,
        'createStaffUser' => self::USERS_MANAGE, 'updateStaffUser' => self::USERS_MANAGE,
        'setStaffUserActive' => self::USERS_MANAGE,
    ];
}
