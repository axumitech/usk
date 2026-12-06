import { DashboardDepartureContext } from '@/components/system/DashboardDeparture';
import { Link, usePage } from '@inertiajs/react';
import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import { BookOpenText, ChevronDown, LogOut, UserRound } from 'lucide-react';
import { useContext, type ReactNode } from 'react';

type Identity = { role: string; roles: string[]; affiliation: string | null; initials: string };
type AuthUser = { first_name?: string; last_name?: string; post_name?: string | null; email?: string; identity?: Identity } | null;

/** Who is signed in, on every page: initials, name, function badge, and the account menu. */
/** `trigger` replaces the default button content (the student header keeps its photo). */
export default function UserMenu({
    profileHref = '/app/dashboard/account',
    compact = false,
    trigger,
}: {
    profileHref?: string;
    compact?: boolean;
    trigger?: ReactNode;
}) {
    const user = usePage<{ auth: { user: AuthUser } }>().props.auth?.user;
    const { logout } = useContext(DashboardDepartureContext);
    if (!user) return null;
    const identity = user.identity;
    const name = [user.first_name, user.last_name].filter(Boolean).join(' ') || user.email;
    return (
        <DropdownMenu.Root modal={false}>
            <DropdownMenu.Trigger
                className={trigger ? 'usk-user-menu-bare' : `usk-user-menu${compact ? 'is-compact' : ''}`}
                aria-label={`Compte de ${name}`}
            >
                {trigger ?? (
                    <>
                        <span className="usk-user-menu__avatar" aria-hidden="true">
                            {identity?.initials ?? 'U'}
                        </span>
                        <span className="usk-user-menu__who">
                            <strong>{name}</strong>
                            <span>{identity?.role}</span>
                        </span>
                        <ChevronDown size={16} aria-hidden="true" />
                    </>
                )}
            </DropdownMenu.Trigger>
            <DropdownMenu.Portal>
                <DropdownMenu.Content className="usk-user-menu__panel" align="end" sideOffset={8}>
                    <div className="usk-user-menu__card">
                        <span className="usk-user-menu__avatar is-large" aria-hidden="true">
                            {identity?.initials ?? 'U'}
                        </span>
                        <div>
                            <strong>{name}</strong>
                            <small>{user.email}</small>
                            <div className="usk-user-menu__badges">
                                {(identity?.roles ?? []).map((role) => (
                                    <span key={role}>{role}</span>
                                ))}
                            </div>
                            {identity?.affiliation && <small>{identity.affiliation}</small>}
                        </div>
                    </div>
                    <DropdownMenu.Item asChild>
                        <Link href={profileHref} className="usk-user-menu__item">
                            <UserRound size={17} aria-hidden="true" /> Mon profil
                        </Link>
                    </DropdownMenu.Item>
                    <DropdownMenu.Item asChild>
                        <a href="/app/dashboard/guide" target="_blank" rel="noopener" className="usk-user-menu__item">
                            <BookOpenText size={17} aria-hidden="true" /> Aide / Guide
                        </a>
                    </DropdownMenu.Item>
                    <DropdownMenu.Separator className="usk-user-menu__sep" />
                    <DropdownMenu.Item className="usk-user-menu__item is-danger" onSelect={() => logout(true)}>
                        <LogOut size={17} aria-hidden="true" /> Se déconnecter
                    </DropdownMenu.Item>
                </DropdownMenu.Content>
            </DropdownMenu.Portal>
        </DropdownMenu.Root>
    );
}
