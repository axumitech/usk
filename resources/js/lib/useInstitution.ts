import { usePage } from '@inertiajs/react';

/** Identité de l'établissement partagée par le serveur (prop `branding`, publiée depuis la console plateforme). */
export type InstitutionIdentity = { name: string; motto: string; logo: string; phone: string; email: string; address: string };

const fallback: InstitutionIdentity = { name: '', motto: '', logo: '/assets/usk/logo.png', phone: '', email: '', address: '' };

export function useInstitution(): InstitutionIdentity {
    const { branding, publicSettings } = usePage<{ branding?: InstitutionIdentity; publicSettings?: { identity?: Partial<InstitutionIdentity> } }>()
        .props;
    return { ...fallback, ...branding, ...publicSettings?.identity };
}
