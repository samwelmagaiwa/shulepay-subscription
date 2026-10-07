<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reading and writing the marks-entry grid for one class and one subject.
 */
class MarksService
{
    public function __construct(
        private readonly GradingService $grading,
        private readonly ExamResultsService $results,
        private readonly TeacherAssignmentService $assignments,
    ) {}

    public function grid(Exam $exam, SchoolClass $class, Subject $subject, ?User $actor = null): array
    {
        ExamScope::assertCovers($exam, $class);
        $this->assertSubjectTaught($class, $subject);
        if ($actor) {
            $this->assignments->assertMayEnter($actor, $class, $subject);
        }

        $grader = $this->grading->forExam($exam);
        $enrolled = $this->results->enrolled($class);

        $stored = ExamResult::query()
            ->where('exam_id', $exam->id)
            ->where('subject_id', $subject->id)
            ->whereIn('student_id', $enrolled->pluck('student_id'))
            ->get()
            ->keyBy('student_id');

        $students = $enrolled->map(function ($enrollment) use ($stored, $grader) {
            $result = $stored->get($enrollment->student_id);

            return [
                'student_id' => $enrollment->student_id,
                'full_name' => ExamScope::personName($enrollment->student),
                'admission_number' => $enrollment->admission_number,
                'marks' => $result?->marks,
                'absent' => (bool) $result?->is_absent,
                'grade' => $grader->gradeFor($result?->marks)?->grade,
                'remarks' => $result?->remarks,
            ];
        })->values();

        return [
            'exam' => $this->results->examSummary($exam),
            'class' => ['id' => $class->id, 'label' => ExamScope::classLabel($class)],
            'subject' => ['id' => $subject->id, 'name' => $subject->name, 'code' => $subject->code],
            'editable' => $exam->isOpen(),
            'students' => $students->all(),
            'progress' => [
                'total' => $students->count(),
                'entered' => $students->filter(fn ($s) => $s['marks'] !== null || $s['absent'])->count(),
            ],
        ];
    }

    /**
     * Save a batch of marks. Every entry is validated against the class roster
     * before anything is written, and the write is all-or-nothing.
     *
     * An entry with no mark, not absent and no remark clears any stored result,
     * which is how a teacher blanks a cell that was entered by mistake.
     *
     * @param  array<int, array{student_id: int, marks?: float|int|string|null, absent?: bool, remarks?: string|null}>  $entries
     * @return array{saved: int, cleared: int}
     */
    public function save(Exam $exam, SchoolClass $class, Subject $subject, array $entries, ?User $actor): array
    {
        $userId = $actor?->id;
        if (! $exam->isOpen()) {
            throw $exam->isPublished()
                ? ExamException::state(__('These results are published. Unpublish the exam before changing marks.'), 'EXAM_PUBLISHED')
                : ExamException::state(__('Marks can only be entered once the exam has been opened.'), 'EXAM_NOT_OPEN');
        }

        ExamScope::assertCovers($exam, $class);
        $this->assertSubjectTaught($class, $subject);
        if ($actor) {
            $this->assignments->assertMayEnter($actor, $class, $subject);
        }

        $studentIds = collect($entries)->pluck('student_id')->map(fn ($id) => (int) $id);

        if ($studentIds->count() !== $studentIds->unique()->count()) {
            throw ExamException::invalid(__('The same student appears more than once in this submission.'), 'DUPLICATE_STUDENT', [
                'student_ids' => $studentIds->duplicates()->unique()->values()->all(),
            ]);
        }

        $unknown = $studentIds->diff($this->results->enrolled($class)->pluck('student_id'));
        if ($unknown->isNotEmpty()) {
            throw ExamException::invalid(
                __('Some students are not enrolled in :class.', ['class' => ExamScope::classLabel($class)]),
                'STUDENT_NOT_IN_CLASS',
                ['student_ids' => $unknown->values()->all()],
            );
        }

        $grader = $this->grading->forExam($exam);
        $saved = $cleared = 0;

        DB::transaction(function () use ($entries, $exam, $subject, $userId, $grader, &$saved, &$cleared) {
            foreach ($entries as $entry) {
                $absent = (bool) ($entry['absent'] ?? false);
                $marks = $absent ? null : ($entry['marks'] ?? null);
                $marks = $marks === null || $marks === '' ? null : round((float) $marks, 2);
                $remarks = filled($entry['remarks'] ?? null) ? trim($entry['remarks']) : null;

                $key = ['exam_id' => $exam->id, 'student_id' => (int) $entry['student_id'], 'subject_id' => $subject->id];

                if ($marks === null && ! $absent && $remarks === null) {
                    $cleared += ExamResult::where($key)->delete();

                    continue;
                }

                ExamResult::updateOrCreate($key, [
                    'marks' => $marks,
                    'is_absent' => $absent,
                    'grade' => $grader->gradeFor($marks)?->grade,
                    'remarks' => $remarks,
                    'entered_by' => $userId,
                ]);
                $saved++;
            }
        });

        return ['saved' => $saved, 'cleared' => $cleared];
    }

    private function assertSubjectTaught(SchoolClass $class, Subject $subject): void
    {
        $taught = $class->subjects()->active()->whereKey($subject->id)->exists();

        if (! $taught) {
            throw ExamException::invalid(
                __(':subject is not taught in :class. Assign the subject to the class first.', ['subject' => $subject->name, 'class' => ExamScope::classLabel($class)]),
                'SUBJECT_NOT_IN_CLASS',
            );
        }
    }
}
