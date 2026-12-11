import { Link } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import { ArrowLeft, Search, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import '../../../css/student-peers.css';
import '../../../css/student-profile-page.css';
import { studentHref } from './navigation';

const tints = ['sky', 'lilac', 'sand', 'mint', 'rose', 'lime'] as const;

// Teinte stable par personne, dérivée de sa clé opaque.
export function peerTint(key: string) {
    let hash = 0;
    for (const char of key) hash = (hash * 31 + char.charCodeAt(0)) >>> 0;
    return tints[hash % tints.length];
}

export function PeerPortrait({
    name,
    photo,
    tint,
    size = 'tile',
}: {
    name: string;
    photo: string | null;
    tint: string;
    size?: 'tile' | 'row' | 'sheet';
}) {
    const [broken, setBroken] = useState(false);
    const initials = name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toLocaleUpperCase('fr');
    return (
        <span className="peer-portrait" data-size={size} data-tint={tint}>
            {photo && !broken ? (
                <img src={photo} alt="" loading="lazy" onError={() => setBroken(true)} />
            ) : (
                <span aria-hidden="true">{initials}</span>
            )}
        </span>
    );
}

export function PeersHeading({ academic, title }: { academic: number; title: string }) {
    return (
        <header className="sp-subpage-heading">
            <Link href={studentHref('overview', academic)} aria-label="Retour à l’accueil">
                <ArrowLeft size={21} aria-hidden="true" />
            </Link>
            <h1>{title}</h1>
        </header>
    );
}

export function PeerSearch({ value, onChange, label }: { value: string; onChange: (value: string) => void; label: string }) {
    return (
        <label className="peers-search">
            <Search size={18} aria-hidden="true" />
            <span className="sr-only">{label}</span>
            <input type="search" value={value} placeholder={label} onChange={(event) => onChange(event.target.value)} />
        </label>
    );
}

export function matchesPeer(query: string, ...values: (string | null | undefined)[]) {
    const normalize = (text: string) =>
        text
            .normalize('NFD')
            .replace(/\p{Diacritic}/gu, '')
            .toLocaleLowerCase('fr');
    const needle = normalize(query.trim());
    return !needle || normalize(values.filter(Boolean).join(' ')).includes(needle);
}

export function PeerSheet({
    open,
    onClose,
    title,
    description,
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <Dialog.Root open={open} onOpenChange={(value) => !value && onClose()}>
            <Dialog.Portal>
                <Dialog.Overlay className="student-sheet-overlay" />
                <Dialog.Content className="student-sheet peer-sheet">
                    <div className="student-sheet-grip" aria-hidden="true" />
                    <Dialog.Close className="peer-sheet-close" aria-label="Fermer la fiche">
                        <X size={21} aria-hidden="true" />
                    </Dialog.Close>
                    <Dialog.Title className="sr-only">{title}</Dialog.Title>
                    <Dialog.Description className="sr-only">{description}</Dialog.Description>
                    {children}
                </Dialog.Content>
            </Dialog.Portal>
        </Dialog.Root>
    );
}
