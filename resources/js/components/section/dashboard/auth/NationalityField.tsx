import { Globe } from 'lucide-react';
import { useId } from 'react';
import LineSelect from './LineSelect';

type NationalityFieldProps = {
    nationalities: Record<string, string>;
    value: string;
    onChange: (value: string) => void;
    error?: string;
};

export default function NationalityField({ nationalities, value, onChange, error }: NationalityFieldProps) {
    const id = useId();
    return (
        <div className="min-w-0 text-left">
            <label htmlFor={id} className="sr-only">
                Nationalité
            </label>
            <LineSelect
                id={id}
                icon={Globe}
                name="nationality_code"
                required
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={Boolean(error)}
                aria-describedby={error ? `${id}-help ${id}-error` : `${id}-help`}
            >
                <option value="" disabled>
                    Nationalité
                </option>
                {Object.entries(nationalities).map(([code, label]) => (
                    <option key={code} value={code}>
                        {label}
                    </option>
                ))}
            </LineSelect>
            <p id={`${id}-help`} className="mt-1 text-xs text-gray-600">
                La nationalité détermine le barème des frais académiques. La RDC relève du tarif national.
            </p>
            {error && (
                <p id={`${id}-error`} className="mt-1 text-sm text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}
