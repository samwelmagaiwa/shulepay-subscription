<?php

namespace App\Services\Exam;

use App\Models\AcademicYear;
use App\Models\Subject;
use App\Models\Term;

/**
 * The order the exam module has to be set up in. Each step needs the one before
 * it, so the first unfinished step is what the user should do next.
 */
class ExamReadinessService
{
    public function __construct(private readonly ExamResultsService $results) {}

    /**
     * @return array{steps: array<int, array>, next: ?string, ready: bool}
     */
    public function check(): array
    {
        $classes = ExamScope::classes()->get();
        $withSubjects = $classes->filter(fn ($class) => $this->results->subjectsFor($class)->isNotEmpty())->count();

        $terms = Term::query()->when(
            ExamScope::centralSchoolId(),
            fn ($q, $id) => $q->whereHas('academicYear', fn ($y) => $y->where('school_id', $id)),
        );

        $steps = [
            $this->step('academic_year', ExamScope::whereSchool(AcademicYear::query())->count()),
            $this->step('term', $terms->count()),
            $this->step('classes', $classes->count()),
            $this->step('subjects', Subject::query()->active()->count()),
            // One class with subjects is enough to start; the rest can follow.
            $this->step('class_subjects', $withSubjects, $classes->count()),
        ];

        // A step is locked until every step before it is done.
        $locked = false;
        foreach ($steps as &$step) {
            $step['locked'] = $locked;
            $locked = $locked || ! $step['done'];
        }
        unset($step);

        $next = collect($steps)->firstWhere('done', false);

        return ['steps' => $steps, 'next' => $next['key'] ?? null, 'ready' => $next === null];
    }

    private function step(string $key, int $count, ?int $total = null): array
    {
        return ['key' => $key, 'done' => $count >= 1, 'count' => $count, 'total' => $total];
    }
}
