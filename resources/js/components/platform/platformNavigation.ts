import {
    Building2,
    FileWarning,
    Gauge,
    LayoutDashboard,
    LifeBuoy,
    Palette,
    PauseCircle,
    ShieldCheck,
    SlidersHorizontal,
    UserCog,
    Users,
    Wrench,
    type LucideIcon,
} from 'lucide-react';

export type PlatformSection = { id: string; label: string; description: string; href: string; icon: LucideIcon; permission: string };

const base = '/app/dashboard/platform';

/**
 * Sections de la console plateforme, dans l'ordre de la barre latérale. Chaque section n'apparaît que si le compte
 * détient sa permission ; le serveur applique la même permission sur la route (le menu n'est jamais une protection).
 * Les sections du cahier des charges encore à livrer (paramètres) s'ajoutent ici.
 */
export const platformSections: PlatformSection[] = [
    {
        id: 'overview',
        label: 'Vue d’ensemble',
        description: 'État de la plateforme et activité récente',
        href: base,
        icon: LayoutDashboard,
        permission: 'view platform',
    },
    {
        id: 'institution',
        label: 'Établissement',
        description: 'Fiche, statut et chiffres clés',
        href: `${base}/institution`,
        icon: Building2,
        permission: 'configure platform institution',
    },
    {
        id: 'branding',
        label: 'Identité visuelle',
        description: 'Couleurs et devise, aperçu, publication',
        href: `${base}/branding`,
        icon: Palette,
        permission: 'manage platform branding',
    },
    {
        id: 'modules',
        label: 'Modules',
        description: 'Mise en pause pendant une réparation',
        href: `${base}/modules`,
        icon: PauseCircle,
        permission: 'view platform',
    },
    {
        id: 'security',
        label: 'Centre de sécurité',
        description: 'Connexions, audit et incidents',
        href: `${base}/security`,
        icon: ShieldCheck,
        permission: 'view platform security',
    },
    {
        id: 'accounts',
        label: 'Comptes et sessions',
        description: 'Comptes, sessions, suspensions',
        href: `${base}/accounts`,
        icon: Users,
        permission: 'supervise platform accounts',
    },
    {
        id: 'monitoring',
        label: 'Monitoring',
        description: 'Serveur, requêtes, base, files',
        href: `${base}/monitoring`,
        icon: Gauge,
        permission: 'view platform monitoring',
    },
    {
        id: 'logs',
        label: 'Journal technique',
        description: 'Erreurs et avertissements de l’application',
        href: `${base}/logs`,
        icon: FileWarning,
        permission: 'view platform monitoring',
    },
    {
        id: 'administrators',
        label: 'Administrateurs',
        description: 'Administrateur de l’université',
        href: `${base}/administrators`,
        icon: UserCog,
        permission: 'delegate institutional administration',
    },
    {
        id: 'operations',
        label: 'Opérations',
        description: 'Sauvegardes, tâches, déploiements',
        href: `${base}/operations`,
        icon: Wrench,
        permission: 'maintain permission cache',
    },
    {
        id: 'support',
        label: 'Accès d’assistance',
        description: 'Lecture seule, approuvée par l’université',
        href: `${base}/support`,
        icon: LifeBuoy,
        permission: 'supervise platform accounts',
    },
    {
        id: 'settings',
        label: 'Paramètres',
        description: 'Seuils d’alerte, destinataires, secrets',
        href: `${base}/settings`,
        icon: SlidersHorizontal,
        permission: 'configure platform settings',
    },
];

export const visiblePlatformSections = (permissions: readonly string[] | undefined) =>
    platformSections.filter((section) => permissions?.includes(section.permission));
