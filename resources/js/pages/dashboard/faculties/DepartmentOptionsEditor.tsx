import AdminModal from '@/components/admin/AdminModal';
import Alert from '@/utils/sweetAlert';
import { useForm } from '@inertiajs/react';
import type { Row } from '../academicStructure/types';

export type OrientationLevel = {
    id: number;
    title: string;
    code: string;
    student_department_choice_enabled: boolean;
    department_options: { id: number; name: string }[];
};

export default function DepartmentOptionsEditor({
    level,
    departments,
    onClose,
}: {
    level: OrientationLevel;
    departments: Row[];
    onClose: () => void;
}) {
    const savedIds = level.department_options.map((department) => department.id);
    const form = useForm({
        student_department_choice_enabled: level.student_department_choice_enabled,
        department_ids: savedIds,
    });
    const availableDepartments = departments.filter((department) => department.is_active || savedIds.includes(department.id));

    return (
        <AdminModal
            title={`Choix de département · ${level.title}`}
            description="Ouvrez le choix uniquement aux niveaux où les étudiants doivent choisir un département. Le fermer conserve les rattachements existants."
            formId="department-options"
            submitLabel="Enregistrer les choix"
            onClose={onClose}
            busy={form.processing}
            errors={form.errors}
        >
            <form
                id="department-options"
                className="admin-modal-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (form.processing) return;

                    form.put(route('dashboard.admin.academic-structure.department-options.update', level.id), {
                        headers: { 'Content-Type': 'application/json' },
                        preserveScroll: true,
                        onSuccess: (page) => {
                            const flash = page.props.flash as { success?: string } | undefined;
                            if (page.component !== 'dashboard/faculties/Index' || !flash?.success) {
                                form.setError('department_ids', 'L’enregistrement des choix n’a pas été confirmé.');
                                return;
                            }

                            Alert.success(flash.success);
                            onClose();
                        },
                    });
                }}
            >
                <label className="flex items-center gap-2 font-semibold">
                    <input
                        type="checkbox"
                        checked={form.data.student_department_choice_enabled}
                        disabled={form.processing}
                        onChange={(event) => form.setData('student_department_choice_enabled', event.target.checked)}
                    />
                    Ouvrir le choix du département aux étudiants
                </label>
                {form.data.student_department_choice_enabled && (
                    <fieldset className="grid gap-3" disabled={form.processing}>
                        <legend className="mb-2 font-semibold">Départements proposés</legend>
                        {availableDepartments.length === 0 && <p>Aucun département actif dans cette faculté.</p>}
                        {availableDepartments.map((department) => (
                            <label className="flex items-center gap-2" key={department.id}>
                                <input
                                    type="checkbox"
                                    checked={form.data.department_ids.includes(department.id)}
                                    onChange={(event) =>
                                        form.setData(
                                            'department_ids',
                                            event.target.checked
                                                ? [...form.data.department_ids, department.id]
                                                : form.data.department_ids.filter((id) => id !== department.id),
                                        )
                                    }
                                />
                                {department.name}
                                {!department.is_active && ' (inactif)'}
                            </label>
                        ))}
                    </fieldset>
                )}
            </form>
        </AdminModal>
    );
}
