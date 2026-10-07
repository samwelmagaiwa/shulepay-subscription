<?php

namespace App\Http\Requests\Exam;

use App\Services\Exam\ExamScope;
use Illuminate\Validation\Rule;

/** Query parameters selecting a class for the results views. */
class ClassResultsRequest extends ExamFormRequest
{
    public function rules(): array
    {
        return [
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where(fn ($q) => ExamScope::whereSchool($q))],
        ];
    }

    public function messages(): array
    {
        return [
            'school_class_id.required' => __('Choose a class.'),
            'school_class_id.integer' => __('The class is not valid.'),
            'school_class_id.exists' => __('The selected class does not exist.'),
        ];
    }
}
