/**
 * Lecture seule de la règle « choix du département » pour l'affichage.
 * Reproduit l'ordre de priorité du serveur (DepartmentOrientation::choiceYear / open) :
 * niveau, puis programme, puis établissement ; L3 lorsque l'établissement n'est pas configuré.
 * Ne décide rien : le serveur reste la seule source de vérité.
 */
export const DEFAULT_CHOICE_YEAR = 3;

export type OrientationOrigin = 'level' | 'program' | 'department' | 'institution' | 'default';

export type OrientationRule = {
    year: number | null;
    origin: OrientationOrigin;
    label: string;
    originLabel: string;
};

type ProgramLike = { department_choice_year?: number | null; academic_department_id?: number | null };
type InstitutionLike = { department_choice_year?: number | null } | null | undefined;
type LevelLike = { student_department_choice_overridden?: boolean | null; student_department_choice_enabled?: boolean | null };

const ordinal = (year: number) => (year === 1 ? '1ʳᵉ année' : `${year}ᵉ année`);

export function programOrientation(program: ProgramLike | null | undefined, institution: InstitutionLike): OrientationRule {
    const own = program?.department_choice_year;
    if (own !== null && own !== undefined) {
        return own > 0
            ? { year: own, origin: 'program', label: `Choix à partir de la ${ordinal(own)}`, originLabel: 'Règle propre au programme' }
            : { year: null, origin: 'program', label: 'Aucun choix de département', originLabel: 'Règle propre au programme' };
    }
    if (program?.academic_department_id) {
        return {
            year: null,
            origin: 'department',
            label: 'Aucun choix de département',
            originLabel: 'Programme rattaché à un seul département',
        };
    }
    if (!institution) {
        return {
            year: DEFAULT_CHOICE_YEAR,
            origin: 'default',
            label: `Choix à partir de la ${ordinal(DEFAULT_CHOICE_YEAR)}`,
            originLabel: 'Valeur par défaut (établissement non configuré)',
        };
    }
    const year = institution.department_choice_year ?? null;
    return year
        ? { year, origin: 'institution', label: `Choix à partir de la ${ordinal(year)}`, originLabel: 'Hérité de l’établissement' }
        : { year: null, origin: 'institution', label: 'Aucun choix de département', originLabel: 'Hérité de l’établissement' };
}

/** Règle effective d'un niveau à une position donnée du programme. */
export function levelOrientation(
    level: LevelLike,
    position: number | null,
    program: ProgramLike | null | undefined,
    institution: InstitutionLike,
): { open: boolean; origin: OrientationOrigin; originLabel: string } {
    if (level.student_department_choice_overridden) {
        return { open: Boolean(level.student_department_choice_enabled), origin: 'level', originLabel: 'Décision propre au niveau' };
    }
    const rule = programOrientation(program, institution);
    return {
        open: rule.year !== null && position !== null && position >= rule.year,
        origin: rule.origin,
        originLabel: rule.originLabel,
    };
}

export function institutionOrientationLabel(institution: InstitutionLike): string {
    if (!institution) return `Choix à partir de la ${ordinal(DEFAULT_CHOICE_YEAR)} (valeur par défaut)`;
    const year = institution.department_choice_year;
    return year ? `Choix à partir de la ${ordinal(year)}` : 'Aucun choix de département par défaut';
}
