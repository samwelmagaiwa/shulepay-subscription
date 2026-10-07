<?php

namespace App\Http\Requests\Exam;

use App\Services\Exam\ExamScope;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A batch of marks for one class and one subject.
 *
 * A blank mark that is not flagged absent clears that student's result, so the
 * payload can always be the whole grid as the teacher sees it.
 */
class SaveMarksRequest extends ExamFormRequest
{
    public function rules(): array
    {
        return [
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where(fn ($q) => ExamScope::whereSchool($q))],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where(fn ($q) => ExamScope::whereSchool($q))],
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.marks' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'entries.*.absent' => ['nullable', 'boolean'],
            'entries.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'school_class_id.required' => __('Choose the class.'),
            'school_class_id.exists' => __('The selected class does not exist.'),
            'subject_id.required' => __('Choose the subject.'),
            'subject_id.exists' => __('The selected subject does not exist.'),
            'entries.required' => __('There are no marks to save.'),
            'entries.min' => __('There are no marks to save.'),
            'entries.max' => __('You can save at most 500 students at a time.'),
            'entries.*.student_id.required' => __('Row :position: the student is missing.'),
            'entries.*.student_id.integer' => __('Row :position: the student is not valid.'),
            'entries.*.marks.numeric' => __('Row :position: marks must be a number.'),
            'entries.*.marks.between' => __('Row :position: marks must be between 0 and 100.'),
            'entries.*.marks.decimal' => __('Row :position: use at most 2 decimal places.'),
            'entries.*.absent.boolean' => __('Row :position: absent must be true or false.'),
            'entries.*.remarks.max' => __('Row :position: the remark may not be longer than 255 characters.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ($this->input('entries', []) as $index => $entry) {
                if (filter_var($entry['absent'] ?? false, FILTER_VALIDATE_BOOLEAN) && filled($entry['marks'] ?? null)) {
                    $validator->errors()->add(
                        "entries.{$index}.marks",
                        __('Row :position: a student marked absent cannot also have marks. Clear the marks or untick absent.', ['position' => $index + 1]),
                    );
                }
            }
        }];
    }
}
