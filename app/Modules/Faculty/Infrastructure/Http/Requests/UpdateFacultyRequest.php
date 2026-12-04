<?php

namespace App\Modules\Faculty\Infrastructure\Http\Requests;

use App\Models\AcademicStructure\AcademicProgram;
use App\Modules\Teaching\Application\Services\TeachingScope;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFacultyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->delegatedAreas() === null && $this->user()->can('manage', AcademicProgram::class) && TeachingScope::allows($this->user(), (int) $this->route('id'));
    }

    public function rules(): array
    {
        $facultyId = $this->route('faculty'); // récupère l'id depuis la route

        return [
            'name'           => "required|string|max:255",
            'code'           => "required|string|max:10",
            'description'    => 'nullable|string|max:1000',
            'duration_years' => 'required|integer|min:1|max:10',
            'is_active'      => 'required|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'           => 'Le nom est obligatoire.',
            'name.unique'             => 'Le nom de la faculté existe déjà.',
            'code.required'           => 'Le code est obligatoire.',
            'code.unique'             => 'Le code de la faculté existe déjà.',
            'description.max'         => 'La description ne peut pas contenir plus de 1000 caractères.',
            'duration_years.required' => 'La durée des études est obligatoire.',
            'duration_years.min'      => 'La durée des études doit être d’au moins une année.',
            'duration_years.max'      => 'La durée des études ne peut pas dépasser dix années.',
            'is_active.boolean'       => 'Le statut doit être un booléen.',
        ];
    }
}
