<?php

namespace App\Http\Requests\Exam;

use App\Models\Exam;
use App\Models\Term;
use App\Services\Exam\ExamScope;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create or update an exam (the route's {exam}, if any, is ignored for uniqueness). */
class ExamRequest extends ExamFormRequest
{
    public function rules(): array
    {
        // The controller takes the raw id (see ExamController::find), so the route
        // parameter is the id itself.
        $examId = $this->route('exam');

        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('exams', 'name')
                    ->where(fn ($query) => ExamScope::whereSchool($query)->where('term_id', $this->input('term_id')))
                    ->ignore($examId),
            ],
            'type' => ['required', Rule::in(Exam::TYPES)],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'all_classes' => ['required', 'boolean'],
            'class_ids' => ['exclude_if:all_classes,true', 'required', 'array', 'min:1'],
            'class_ids.*' => [
                'integer', 'distinct',
                Rule::exists('school_classes', 'id')->where(fn ($query) => ExamScope::whereSchool($query)),
            ],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter the exam name (for example "Term 1 Mid-term").',
            'name.max' => 'The exam name may not be longer than 255 characters.',
            'name.unique' => 'An exam with this name already exists in the selected term.',
            'type.required' => 'Choose the exam type.',
            'type.in' => 'The exam type must be one of: '.implode(', ', Exam::TYPES).'.',
            'term_id.required' => 'Choose the term this exam belongs to.',
            'term_id.integer' => 'The term is not valid.',
            'term_id.exists' => 'The selected term does not exist.',
            'all_classes.required' => 'Choose whether the exam is for the whole school or for specific classes.',
            'class_ids.required' => 'Select at least one class, or switch the exam to the whole school.',
            'class_ids.min' => 'Select at least one class, or switch the exam to the whole school.',
            'class_ids.*.exists' => 'One of the selected classes does not exist.',
            'class_ids.*.distinct' => 'A class was selected twice.',
            'start_date.date' => 'The start date is not a valid date.',
            'end_date.date' => 'The end date is not a valid date.',
            'end_date.after_or_equal' => 'The end date cannot be before the start date.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('term_id') || ! $this->filled('term_id')) {
                return;
            }

            $term = Term::with('academicYear')->find($this->input('term_id'));
            $schoolId = ExamScope::centralSchoolId();

            // Terms carry no school_id of their own; they belong to a school through
            // their academic year. Reject a term from someone else's school.
            if ($term && $schoolId && (int) $term->academicYear?->school_id !== $schoolId) {
                $validator->errors()->add('term_id', 'The selected term does not exist.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        // Omitted means the classic behaviour: the exam is school-wide.
        $this->mergeIfMissing(['all_classes' => true]);

        if (is_string($this->name)) {
            $this->merge(['name' => trim($this->name)]);
        }
    }
}
