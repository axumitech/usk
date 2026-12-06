<?php

namespace App\Modules\Level\Infrastructure\Http\Requests;

use App\Models\AcademicStructure\AcademicProgram;
use App\Modules\Teaching\Application\Services\TeachingScope;
use Illuminate\Foundation\Http\FormRequest;

class StoreLevelRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $faculty = $this->integer('faculty_id');

        return $this->user()->can('manage', AcademicProgram::class)
            && ($faculty < 1 || TeachingScope::allows($this->user(), $faculty));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    protected function prepareForValidation(): void
    {
        if (trim((string) $this->input('code')) === '') {
            $this->merge(['code' => \App\Support\CodeGenerator::from($this->input('title'), 'levels', 10)]);
        }
    }

    public function rules(): array
    {
        return [
            'faculty_id'   => 'required|exists:faculties,id',
            'title'        => 'required|string|max:255',
            'code'         => 'required|string|max:10',
            'image'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'tag'          => 'nullable|string|max:50',
            'description'  => 'nullable|string',
            'is_active'    => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
          'faculty_id.required' => 'La faculté est obligatoire.',
          'title.required' => 'Le nom du niveau est obligatoire.',
          'code.required' => 'Le code du niveau est obligatoire.',
          'code.exists' => 'Le code du niveau n\'existe pas.',
          'image.image' => 'L\'image doit être une image.',
          'image.max' => 'L’image ne doit pas dépasser 2 Mo.',
        ];
    }
}
