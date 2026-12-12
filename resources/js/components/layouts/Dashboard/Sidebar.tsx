import { activeAdminDestination, visibleAdminNavigation } from '@/components/layouts/Dashboard/adminNavigation';
import { visiblePlatformSections } from '@/components/platform/platformNavigation';
import { studentHref, studentModules, studentSectionAccess } from '@/components/student/navigation';
import type { Permission } from '@/components/student/types';
import { useModuleAccess } from '@/lib/modules';
import Alert from '@/utils/sweetAlert';
import { router, usePage } from '@inertiajs/react';
import { BookOpen, ChevronRight, ClipboardCheck, GraduationCap, Home, LogOut, Wrench, X } from 'lucide-react';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { route } from 'ziggy-js';
import '../../../../css/dashboard/admin-sidebar.css';

// Types pour les rôles
type UserRole = string;

// Configuration des permissions par rôle
const rolePermissions: Record<UserRole, string[]> = {
    user: ['enrollments'],
    candidate: ['enrollments'],
    student: ['dashboard', 'enrollments'],
    professor: ['teaching'],
    admin: [],
    'super-admin': ['platform'],
};

const Sidebar = ({
    onButtonClick,
    onCloseMenu,
    onNavigate = onCloseMenu,
    onLogout,
    loggingOut = false,
    isMobile,
    isMobileSidebarOpen,
    currentActiveMenu,
    userRole,
}: {
    onButtonClick: (e: React.MouseEvent, menuId: string) => void;
    onCloseMenu: () => void;
    onNavigate?: () => void;
    onLogout: () => void;
    loggingOut?: boolean;
    isMobile: boolean;
    isMobileSidebarOpen: boolean;
    currentActiveMenu: string | null;
    userRole?: UserRole | UserRole[] | null;
}) => {
    const roles = Array.isArray(userRole) ? userRole : [userRole];
    const page = usePage<{
        studentPortalActive?: boolean;
        teachingProfileActive?: boolean;
        academic?: { id: number };
        permissions?: Record<string, Permission>;
        auth?: {
            user?: { administration?: boolean; permissions?: string[]; hasAcademicFacultyScope?: boolean; delegatedAreas?: string[] | null } | null;
        };
    }>();
    const isAdministration = page.props.auth?.user?.administration ?? roles.includes('admin');
    const isOpen = useModuleAccess();
    const adminGroups = isAdministration ? visibleAdminNavigation(page.props.auth?.user) : [];
    const adminActive = isAdministration ? activeAdminDestination(adminGroups, page.url) : null;
    const expandedMenu = isAdministration && isMobile && !isMobileSidebarOpen ? null : currentActiveMenu;
    const portalActive = Boolean(page.props.studentPortalActive);
    const isStudentPortal = portalActive && !isAdministration && !page.url?.startsWith('/app/dashboard/teacher');
    const sidebarRef = useRef<HTMLDivElement>(null);
    const menuRefs = useRef<{ [key: string]: HTMLDivElement | null }>({});
    const [menuAnimations, setMenuAnimations] = useState<{ [key: string]: boolean }>({});

    const handleCloseMenu = useCallback(
        (restoreFocus = false) => {
            if (restoreFocus && currentActiveMenu) {
                sidebarRef.current?.querySelector<HTMLButtonElement>(`[data-menu="${currentActiveMenu}"]`)?.focus();
            }
            onCloseMenu();
        },
        [currentActiveMenu, onCloseMenu],
    );

    // Fermeture au clic en dehors
    useEffect(() => {
        const handleClickOutside = (event: MouseEvent) => {
            if (currentActiveMenu && menuRefs.current[currentActiveMenu]) {
                const menuElement = menuRefs.current[currentActiveMenu];
                if (menuElement && !menuElement.contains(event.target as Node) && !sidebarRef.current?.contains(event.target as Node)) {
                    handleCloseMenu();
                }
            }
        };

        const handleEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && currentActiveMenu && !event.defaultPrevented) handleCloseMenu(true);
        };
        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleEscape);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleEscape);
        };
    }, [currentActiveMenu, handleCloseMenu]);

    // Animation d'entrée des menus
    useEffect(() => {
        if (expandedMenu) {
            setMenuAnimations((prev) => ({ ...prev, [expandedMenu]: true }));
            menuRefs.current[expandedMenu]?.querySelector<HTMLButtonElement>('button')?.focus({ preventScroll: true });
        }
    }, [expandedMenu]);

    const handleLogout = async () => {
        const result = await Alert.confirm('Êtes-vous sûr de vouloir vous déconnecter?');

        if (result.isConfirmed) onLogout();
    };

    const visitMenuPage = (event: React.MouseEvent<HTMLAnchorElement>) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const destination = new URL(event.currentTarget.href);
        if (destination.origin !== window.location.origin || !/^\/app\/dashboard(?:\/|$)/.test(destination.pathname)) return;

        event.preventDefault();
        onNavigate();

        const { pathname, search, hash } = window.location;
        if (destination.hash && destination.pathname === pathname && (!destination.search || destination.search === search)) {
            const anchor = document.getElementById(destination.hash.slice(1));
            if (anchor) {
                if (destination.hash === hash) anchor.scrollIntoView({ block: 'start' });
                else window.location.hash = destination.hash;
                return;
            }
        }
        router.visit(destination.href);
    };

    const hasPermission = (menuId: string): boolean => {
        if (isAdministration) return adminGroups.some((group) => group.id === menuId);
        if (isStudentPortal) return studentModules.some((module) => module.id === menuId);
        // Un étudiant activé retrouve son dossier dans son espace unique,
        // même lorsqu’il conserve également le rôle candidat « user ».
        if (menuId === 'enrollments' && (portalActive || isAdministration)) return false;
        return roles.some((role) => role && rolePermissions[role]?.includes(menuId));
    };

    const menuItems = [
        {
            id: 'dashboard',
            label: 'Étudiant',
            ariaLabel: 'Espace étudiant',
            icon: <GraduationCap size={22} />,
        },
        {
            id: 'teaching',
            label: 'Enseignant',
            ariaLabel: 'Espace enseignant',
            icon: <BookOpen size={22} />,
        },
        {
            id: 'enrollments',
            label: 'Inscriptions',
            ariaLabel: 'Gestion des inscriptions',
            icon: <BookOpen size={22} />,
        },
        {
            id: 'platform',
            label: 'Plateforme',
            ariaLabel: 'Console plateforme',
            icon: <Wrench size={22} />,
        },
    ];

    const visibleMenuItems = isAdministration
        ? adminGroups.map((item) => ({
              id: item.id,
              label: item.shortLabel,
              ariaLabel: item.title,
              icon: <item.icon size={22} />,
          }))
        : isStudentPortal
          ? studentModules.map((module) => ({
                id: module.id,
                label: module.title,
                ariaLabel: module.title,
                icon: <module.icon size={22} />,
            }))
          : menuItems.filter((item) => hasPermission(item.id));

    // Configuration des sous-menus
    const allSubMenus: Record<
        string,
        {
            title: string;
            description?: string;
            items: { id: string; label: string; icon: React.ReactNode; href?: string; status?: string }[];
        }
    > = isAdministration
        ? Object.fromEntries(
              adminGroups.map((menu) => [
                  menu.id,
                  {
                      title: menu.title,
                      items: menu.items.map(([label, destination]) => ({
                          id: label,
                          label,
                          icon: <menu.icon size={18} />,
                          href: destination.href,
                      })),
                  },
              ]),
          )
        : isStudentPortal
          ? Object.fromEntries(
                studentModules.map((module) => [
                    module.id,
                    {
                        title: module.title,
                        description: module.description,
                        items: module.items.flatMap((item, index) => {
                            const access = studentSectionAccess(item.section, page.props.permissions, isOpen);
                            return access.visible
                                ? [
                                      {
                                          id: `${module.id}-${index}`,
                                          label: item.label,
                                          icon: <module.icon size={18} />,
                                          href: access.allowed ? studentHref(item.section, page.props.academic?.id, item.hash) : undefined,
                                          status: access.reason ?? undefined,
                                      },
                                  ]
                                : [];
                        }),
                    },
                ]),
            )
          : {
                dashboard: {
                    title: 'Espace étudiant',
                    items: [{ id: 'home', label: 'Mon espace', icon: <Home size={18} />, href: '/app/dashboard' }],
                },
                teaching: {
                    title: 'Espace enseignant',
                    description: 'Vos enseignements, supports et évaluations',
                    items: [
                        { id: 'courses', label: 'Mes cours', icon: <BookOpen size={18} />, href: route('dashboard.teaching.index') },
                        ...(page.props.teachingProfileActive
                            ? [
                                  {
                                      id: 'resources',
                                      label: 'Supports pédagogiques',
                                      icon: <BookOpen size={18} />,
                                      href: route('dashboard.teaching.learning.index'),
                                  },
                              ]
                            : []),
                        ...(page.props.teachingProfileActive && page.props.auth?.user?.permissions?.includes('manage courses')
                            ? [
                                  {
                                      id: 'assessments',
                                      label: 'Évaluations',
                                      icon: <ClipboardCheck size={18} />,
                                      href: route('dashboard.teaching.assessments.index'),
                                  },
                              ]
                            : []),
                    ],
                },
                platform: {
                    title: 'Console plateforme',
                    description: 'Supervision technique de l’installation',
                    items: visiblePlatformSections(page.props.auth?.user?.permissions).map((section) => ({
                        id: `platform-${section.id}`,
                        label: section.label,
                        icon: <section.icon size={18} />,
                        href: section.href,
                    })),
                },
                enrollments: {
                    title: 'Inscriptions',
                    items: [
                        { id: 'my-enrollments', label: 'Mes inscriptions', icon: <BookOpen size={18} />, href: route('dashboard.enrollments.index') },
                    ],
                },
            };
    // Les entrées d’un module désactivé depuis la console plateforme disparaissent ; un groupe vidé disparaît aussi.
    const subMenuConfig = Object.fromEntries(
        Object.entries(allSubMenus).map(([id, menu]) => [id, { ...menu, items: menu.items.filter((item) => isOpen(item.href)) }]),
    );

    return (
        <>
            {/* Sidebar principale avec design compact et animations fluides */}
            <nav
                className={`usk-rail fixed top-0 left-0 z-[60] flex h-dvh w-20 flex-col overflow-hidden border-r border-slate-700/50 bg-slate-900 text-slate-300 transition-transform duration-200 ease-out md:translate-x-0 ${isMobile && !isMobileSidebarOpen ? '-translate-x-full' : 'translate-x-0'} ${isMobile && currentActiveMenu ? 'opacity-30' : 'opacity-100'}`}
                ref={sidebarRef}
                data-dashboard-rail
                data-admin-sidebar={isAdministration ? 'rail' : undefined}
                aria-label="Navigation principale"
                inert={isMobile && !isMobileSidebarOpen}
            >
                <div className="relative flex flex-shrink-0 items-center justify-center border-b border-slate-700/50 px-2 py-3">
                    <div className="flex h-11 w-11 items-center justify-center rounded-lg bg-emerald-600">
                        <img src="/assets/usk/logo.png" alt="Université Simon Kimbangu" className="h-full w-full object-contain p-1" />
                    </div>
                </div>

                {/* Modules : seule cette zone défile, la déconnexion reste visible même à faible hauteur. */}
                <div
                    className="relative flex min-h-0 flex-1 [scrollbar-width:thin] flex-col gap-1 overflow-y-auto overscroll-contain px-1.5 py-2"
                    data-admin-sidebar-scroll={isAdministration ? '' : undefined}
                >
                    {visibleMenuItems
                        .filter((item) => subMenuConfig[item.id]?.items.length)
                        .map((item) => {
                            const isExpanded = expandedMenu === item.id;
                            const isCurrentGroup = isAdministration && adminActive?.groupId === item.id;
                            const isActive = isExpanded || isCurrentGroup;

                            return (
                                <div key={item.id} className="relative">
                                    <span
                                        aria-hidden="true"
                                        className={`absolute top-1/2 -left-1.5 h-8 w-1 -translate-y-1/2 rounded-r-full bg-amber-300 transition-opacity duration-150 ${isActive ? 'opacity-100' : 'opacity-0'}`}
                                    />
                                    <button
                                        type="button"
                                        className={`relative flex min-h-[58px] w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-none px-0.5 py-2 font-medium transition-colors duration-150 ${
                                            isActive ? 'bg-white/10 text-white' : 'bg-transparent text-slate-300 hover:bg-white/5 hover:text-white'
                                        }`}
                                        data-menu={item.id}
                                        aria-label={isAdministration ? item.ariaLabel : item.label}
                                        title={item.ariaLabel}
                                        aria-expanded={isExpanded}
                                        aria-current={isCurrentGroup ? 'location' : undefined}
                                        aria-controls={`sidebar-panel-${item.id}`}
                                        onClick={(e) => {
                                            e.preventDefault();
                                            e.stopPropagation();
                                            onButtonClick(e, item.id);
                                        }}
                                    >
                                        <span aria-hidden="true">{item.icon}</span>
                                        <span className="max-w-full truncate text-center text-[11px] leading-tight font-semibold tracking-[-0.01em]">
                                            {item.label}
                                        </span>
                                    </button>
                                </div>
                            );
                        })}
                </div>

                {roles.some(Boolean) && (
                    <div className="flex-shrink-0 border-t border-slate-700/50 px-1.5 py-2">
                        <button
                            type="button"
                            className="flex min-h-[54px] w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-none bg-transparent font-medium text-slate-300 transition-colors duration-150 hover:bg-red-500/10 hover:text-red-300"
                            data-menu="logout"
                            onClick={handleLogout}
                            disabled={loggingOut}
                        >
                            <LogOut size={20} aria-hidden="true" />
                            <span className="text-[11.5px] leading-tight font-semibold">{loggingOut ? 'Sortie…' : 'Sortir'}</span>
                            <span className="sr-only">{loggingOut ? ' : déconnexion en cours' : ' : déconnexion'}</span>
                        </button>
                    </div>
                )}
            </nav>

            {/* Menus secondaires avec comportement différent selon l'écran */}
            {Object.entries(subMenuConfig).map(([menuId, config]) => {
                if (!hasPermission(menuId) || !config.items.length) return null;

                const isActive = expandedMenu === menuId;
                const hasAnimation = isActive && menuAnimations[menuId];

                return (
                    <div
                        key={menuId}
                        id={`sidebar-panel-${menuId}`}
                        data-admin-sidebar={isAdministration ? 'panel' : undefined}
                        ref={(el) => {
                            menuRefs.current[menuId] = el;
                        }}
                        className={`fixed top-0 z-[70] flex h-screen flex-col border-r border-slate-200 bg-white shadow-xl transition-[transform,opacity,visibility] duration-200 ease-out ${isMobile ? 'left-0 w-full' : 'left-20 w-80'} ${
                            isActive
                                ? 'visible translate-x-0 opacity-100'
                                : isMobile
                                  ? 'pointer-events-none invisible -translate-x-full opacity-0'
                                  : 'pointer-events-none invisible -translate-x-8 opacity-0'
                        }`}
                        inert={!isActive}
                        aria-hidden={!isActive}
                    >
                        {/* Header du menu avec design amélioré */}
                        <div className={`relative flex-shrink-0 border-b border-slate-200 bg-white px-5 py-5 pr-14`}>
                            {/* Bouton de fermeture avec animation */}
                            <button
                                onClick={() => handleCloseMenu(true)}
                                className={`absolute ${isMobile ? 'top-3 right-3 p-2' : 'top-4 right-4 p-2.5'} group z-10 rounded-lg transition-colors duration-150 hover:bg-slate-100`}
                                aria-label="Fermer le menu"
                            >
                                <X size={isMobile ? 18 : 20} className="text-slate-400 transition-colors duration-200 group-hover:text-slate-600" />
                            </button>

                            <div className={`flex items-center ${isMobile ? 'gap-3' : 'gap-4'}`}>
                                <div className={`transition-opacity duration-200 ${hasAnimation ? 'opacity-100' : 'opacity-0'}`}>
                                    <h3 className={`text-xl font-semibold text-slate-900`}>{config.title}</h3>
                                    {!isAdministration && (
                                        <p className="mt-1 text-sm text-slate-500">
                                            {config.description ??
                                                (menuId === 'dashboard'
                                                    ? isAdministration
                                                        ? 'Gestion et suivi des étudiants du campus'
                                                        : 'Votre parcours et vos services étudiants'
                                                    : menuId === 'enrollments'
                                                      ? 'Vos candidatures et leur suivi'
                                                      : menuId === 'reports'
                                                        ? 'Formations, calendrier et contenus'
                                                        : `Manage your ${menuId} settings`)}
                                        </p>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Navigation items avec animations d'entrée */}
                        <nav aria-label={config.title} className={submenuPanelClass(isMobile)}>
                            <div className="space-y-1">
                                {config.items.map((item) => (
                                    <a
                                        key={item.id}
                                        href={item.href}
                                        onClick={item.href ? visitMenuPage : undefined}
                                        aria-disabled={!item.href || undefined}
                                        aria-current={
                                            isAdministration
                                                ? adminActive?.groupId === menuId && adminActive.href === item.href
                                                    ? 'page'
                                                    : undefined
                                                : item.href && isCurrentDestination(item.href, page.url)
                                                  ? 'page'
                                                  : undefined
                                        }
                                        tabIndex={item.href ? undefined : -1}
                                        className={submenuRowClass}
                                    >
                                        <SubmenuRowContent
                                            icon={item.icon}
                                            isMobile={isMobile}
                                            status={item.status ?? (!item.href ? 'À venir' : undefined)}
                                        >
                                            {item.label}
                                        </SubmenuRowContent>
                                    </a>
                                ))}
                            </div>
                        </nav>
                    </div>
                );
            })}
        </>
    );
};

const submenuPanelClass = (isMobile: boolean) => `flex-1 overflow-y-auto ${isMobile ? 'p-3' : 'p-4'}`;

function isCurrentDestination(href: string, pageUrl: string | undefined): boolean {
    if (!pageUrl) return false;
    const current = new URL(pageUrl, 'https://navigation.invalid');
    const destination = new URL(href, current);
    current.searchParams.sort();
    destination.searchParams.sort();
    return current.pathname === destination.pathname && current.search === destination.search && current.hash === destination.hash;
}

const submenuRowClass = `group relative flex min-h-[48px] items-center gap-3 rounded-lg border border-transparent px-3 py-2.5 text-slate-700 transition-colors duration-150 hover:bg-emerald-50 hover:text-slate-900 aria-[current=page]:border-emerald-200 aria-[current=page]:bg-emerald-50 aria-[current=page]:font-semibold aria-[current=page]:text-emerald-900 focus-visible:outline-2 focus-visible:outline-emerald-600`;

function SubmenuRowContent({
    icon,
    isMobile,
    children,
    status,
}: {
    icon: React.ReactNode;
    isMobile: boolean;
    children: React.ReactNode;
    status?: string;
}) {
    return (
        <>
            <span
                aria-hidden="true"
                className={`flex size-9 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-600 group-hover:bg-emerald-100 group-hover:text-emerald-800`}
            >
                {icon}
            </span>
            <span className="min-w-0 flex-1 text-[15px] leading-snug font-medium">
                {children}
                {status && <small className="ml-2 text-xs text-slate-500">{status}</small>}
            </span>
            {!status && (
                <ChevronRight size={isMobile ? 16 : 18} aria-hidden="true" className="shrink-0 text-slate-400 group-hover:text-emerald-700" />
            )}
        </>
    );
}

export default Sidebar;
