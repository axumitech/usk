import { Combobox as HeadlessCombobox, ComboboxButton, ComboboxInput, ComboboxOption, ComboboxOptions } from '@headlessui/react';
import { Check, ChevronDown, X } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { filterComboboxItems, MAX_VISIBLE_OPTIONS, type ComboboxItem } from './comboboxFilter';

export type { ComboboxItem } from './comboboxFilter';

/**
 * Liste déroulante avec recherche pour les longues listes (étudiants, enseignants, enseignements, programmes…).
 *
 * - Recherche insensible à la casse et aux accents, sur le libellé et l'indication.
 * - Clavier : flèches, Entrée pour choisir, Échap pour fermer (Headless UI).
 * - Dans une modale, la liste s'ouvre dans le flux du formulaire : elle n'est ni coupée ni rendue hors du dialogue
 *   (une liste rendue hors d'une modale Radix ne reçoit pas les clics et ferme la modale).
 * - Au plus 200 options sont rendues ; au-delà, l'utilisateur affine sa recherche.
 * - Le champ caché `name` garde la soumission classique des formulaires ; `onChange` sert les formulaires Inertia.
 * Les options sont fournies par le serveur, déjà filtrées selon les droits de l'utilisateur.
 */
export default function Combobox({
    items,
    value,
    onChange,
    name,
    id,
    placeholder = 'Rechercher…',
    disabled = false,
    loading = false,
    emptyLabel = 'Aucune option disponible.',
    required,
    clearable = !required,
    inline,
    'aria-invalid': invalid,
    'aria-describedby': describedBy,
    'aria-label': ariaLabel,
}: {
    items: ComboboxItem[];
    value: string | number | null | '';
    onChange: (value: string) => void;
    name?: string;
    id?: string;
    placeholder?: string;
    disabled?: boolean;
    loading?: boolean;
    emptyLabel?: string;
    required?: boolean;
    /** Affiche un bouton pour vider la sélection (par défaut quand le champ n'est pas obligatoire). */
    clearable?: boolean;
    /** Force l'ouverture dans le flux ; détecté automatiquement dans un dialogue. */
    inline?: boolean;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
    'aria-label'?: string;
}) {
    const [query, setQuery] = useState('');
    const root = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLInputElement>(null);
    // Headless UI réserve aria-describedby à ses propres descriptions : on relie l'aide et l'erreur du champ après rendu.
    useEffect(() => {
        if (!input.current) return;
        if (describedBy) input.current.setAttribute('aria-describedby', describedBy);
        else input.current.removeAttribute('aria-describedby');
    }, [describedBy]);
    const [inDialog, setInDialog] = useState(Boolean(inline));
    useLayoutEffect(() => {
        if (inline === undefined) setInDialog(Boolean(root.current?.closest('[role="dialog"]')));
    }, [inline]);
    const selected = items.find((item) => String(item.value) === String(value ?? '')) ?? null;
    const { visible, hidden } = useMemo(() => filterComboboxItems(items, query), [items, query]);
    const unavailable = disabled || loading;

    return (
        <div ref={root} className={`ds-combobox ${inDialog ? 'ds-combobox--inline' : ''}`} data-disabled={unavailable || undefined}>
            <HeadlessCombobox
                value={selected}
                by={(a: ComboboxItem | null, b: ComboboxItem | null) => String(a?.value) === String(b?.value)}
                onChange={(item: ComboboxItem | null) => onChange(item ? String(item.value) : '')}
                onClose={() => setQuery('')}
                disabled={unavailable}
                immediate
            >
                {/* Valeur simple pour la soumission classique : Headless UI sérialiserait l'objet (name[value], name[label]…). */}
                {name && <input type="hidden" name={name} value={selected ? String(selected.value) : ''} />}
                <div className="ds-combobox__control">
                    <ComboboxInput
                        ref={input}
                        id={id}
                        className="ds-input ds-combobox__input"
                        displayValue={(item: ComboboxItem | null) => item?.label ?? ''}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder={loading ? 'Chargement…' : items.length === 0 ? emptyLabel : placeholder}
                        aria-invalid={invalid}
                        aria-label={ariaLabel}
                        aria-required={required || undefined}
                        required={required}
                        autoComplete="off"
                    />
                    {clearable && selected && !unavailable && (
                        <button type="button" className="ds-combobox__clear" aria-label="Vider la sélection" onClick={() => onChange('')}>
                            <X size={16} aria-hidden="true" />
                        </button>
                    )}
                    <ComboboxButton className="ds-combobox__toggle" aria-label="Afficher les options">
                        <ChevronDown size={18} aria-hidden="true" />
                    </ComboboxButton>
                </div>
                <ComboboxOptions
                    {...(inDialog ? { portal: false } : { anchor: 'bottom start' as const })}
                    className="ds-combobox__options"
                    modal={false}
                >
                    {visible.length === 0 ? (
                        <li className="ds-combobox__status" role="status">
                            {items.length === 0 ? emptyLabel : 'Aucun résultat pour cette recherche.'}
                        </li>
                    ) : (
                        <>
                            {visible.map((item) => (
                                <ComboboxOption key={item.value} value={item} disabled={item.disabled} className="ds-combobox__option">
                                    {({ selected: active }) => (
                                        <>
                                            <span className="ds-combobox__label">
                                                {item.label}
                                                {active && <Check size={15} aria-hidden="true" />}
                                            </span>
                                            {item.hint && <small>{item.hint}</small>}
                                        </>
                                    )}
                                </ComboboxOption>
                            ))}
                            {hidden > 0 && (
                                <li className="ds-combobox__status" role="status">
                                    {hidden} autre{hidden > 1 ? 's' : ''} résultat{hidden > 1 ? 's' : ''} : précisez la recherche (au plus{' '}
                                    {MAX_VISIBLE_OPTIONS} affichés).
                                </li>
                            )}
                        </>
                    )}
                </ComboboxOptions>
            </HeadlessCombobox>
        </div>
    );
}
