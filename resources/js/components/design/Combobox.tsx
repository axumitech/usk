import { Combobox as HeadlessCombobox, ComboboxInput, ComboboxOption, ComboboxOptions } from '@headlessui/react';
import { useMemo, useState } from 'react';

export type ComboboxItem = { value: string | number; label: string; hint?: string; disabled?: boolean };

const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();

/**
 * Liste déroulante avec recherche pour les longues listes (étudiants, enseignants, programmes…).
 * Les options sont fournies par le serveur ; aucune donnée n'est inventée côté client.
 * Le champ caché `name` garde la soumission classique des formulaires.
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
    'aria-invalid': invalid,
    'aria-describedby': describedBy,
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
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
}) {
    const [query, setQuery] = useState('');
    const selected = items.find((item) => String(item.value) === String(value ?? '')) ?? null;
    const filtered = useMemo(() => {
        const needle = normalize(query.trim());
        if (!needle) return items.slice(0, 200);
        return items.filter((item) => normalize(`${item.label} ${item.hint ?? ''}`).includes(needle)).slice(0, 200);
    }, [items, query]);

    return (
        <div className="ds-combobox">
            <HeadlessCombobox
                value={selected}
                by={(a: ComboboxItem | null, b: ComboboxItem | null) => String(a?.value) === String(b?.value)}
                onChange={(item: ComboboxItem | null) => onChange(item ? String(item.value) : '')}
                onClose={() => setQuery('')}
                disabled={disabled || loading}
                name={name}
                immediate
            >
                <ComboboxInput
                    id={id}
                    className="ds-input ds-combobox__input"
                    displayValue={(item: ComboboxItem | null) => item?.label ?? ''}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={loading ? 'Chargement…' : placeholder}
                    aria-invalid={invalid}
                    aria-describedby={describedBy}
                    required={required}
                    autoComplete="off"
                />
                <ComboboxOptions anchor="bottom start" className="ds-combobox__options" modal={false}>
                    {filtered.length === 0 ? (
                        <li className="ds-combobox__status" role="status">
                            {items.length === 0 ? emptyLabel : 'Aucun résultat pour cette recherche.'}
                        </li>
                    ) : (
                        filtered.map((item) => (
                            <ComboboxOption key={item.value} value={item} disabled={item.disabled} className="ds-combobox__option">
                                <span>{item.label}</span>
                                {item.hint && <small>{item.hint}</small>}
                            </ComboboxOption>
                        ))
                    )}
                </ComboboxOptions>
            </HeadlessCombobox>
        </div>
    );
}
