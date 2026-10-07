<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\SchoolNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The exam lifecycle: draft -> open (teachers enter marks) -> published
 * (heads approve; parents can see results). Publishing is reversible so a
 * mistake can be corrected, at the cost of hiding results from parents again.
 */
class ExamWorkflowService
{
    public function __construct(
        private readonly GradingService $grading,
        private readonly ExamResultsService $results,
    ) {}

    public function open(Exam $exam): Exam
    {
        if (! $exam->isDraft()) {
            throw ExamException::state($exam->isPublished()
                ? __('This exam is already published.')
                : __('This exam is already open for marks entry.'));
        }

        $covered = ExamScope::classesFor($exam)->get();
        if ($covered->every(fn ($class) => $this->results->subjectsFor($class)->isEmpty())) {
            throw ExamException::invalid(
                __('None of the classes in this exam has subjects yet. Assign subjects to the classes in Exam setup first.'),
                'EXAM_NO_SUBJECTS',
            );
        }

        $this->grading->ensureDefaults();
        $exam->update(['status' => Exam::STATUS_OPEN]);

        return $exam->refresh();
    }

    public function publish(Exam $exam, ?int $userId): Exam
    {
        if ($exam->isPublished()) {
            throw ExamException::state(__('This exam is already published.'));
        }
        if ($exam->isDraft()) {
            throw ExamException::state(__('Open the exam and enter marks before publishing.'), 'EXAM_NOT_OPEN');
        }

        $completeness = $this->results->completeness($exam);

        if ($completeness['expected'] === 0) {
            throw ExamException::invalid(
                __('No class has both subjects assigned and enrolled students, so there is nothing to publish.'),
                'EXAM_NO_CLASSES',
            );
        }

        if ($completeness['entered'] === 0) {
            throw ExamException::invalid(__('No marks have been entered for this exam yet.'), 'EXAM_EMPTY');
        }

        if ($completeness['missing'] > 0) {
            throw ExamException::invalid(
                __(':count mark(s) are still missing. Enter every mark, or mark the student absent, before publishing.', ['count' => $completeness['missing']]),
                'EXAM_INCOMPLETE',
                $completeness,
            );
        }

        DB::transaction(function () use ($exam, $userId) {
            $this->grading->bands();
            $snapshot = $this->grading->snapshot();

            // Stored grades were written against whatever scale was live at entry
            // time; bring them in line with the scale being frozen now.
            $exam->results()->whereNotNull('marks')->get()->each(function (ExamResult $result) {
                $grade = $this->grading->gradeFor($result->marks)?->grade;
                if ($result->grade !== $grade) {
                    $result->update(['grade' => $grade]);
                }
            });

            $exam->update([
                'status' => Exam::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by' => $userId,
                'grading_snapshot' => $snapshot,
            ]);
        });

        $this->notifyStaff($exam, $userId);

        return $exam->refresh();
    }

    public function unpublish(Exam $exam): Exam
    {
        if (! $exam->isPublished()) {
            throw ExamException::state(__('Only a published exam can be unpublished.'));
        }

        $exam->update([
            'status' => Exam::STATUS_OPEN,
            'published_at' => null,
            'published_by' => null,
            'grading_snapshot' => null,
        ]);

        return $exam->refresh();
    }

    /**
     * Narrowing an exam must not silently orphan marks: a class that already has
     * marks stays in the exam until those marks are cleared.
     *
     * @param  array<int, int>  $classIds  the classes the exam will be limited to
     */
    public function assertClassesCanBeDropped(Exam $exam, bool $allClasses, array $classIds): void
    {
        if ($allClasses) {
            return;
        }

        $marked = ExamScope::classes()
            ->whereNotIn('school_classes.id', $classIds)
            ->get()
            ->filter(fn ($class) => ExamResult::query()
                ->where('exam_id', $exam->id)
                ->whereIn('student_id', $this->results->enrolled($class)->pluck('student_id'))
                ->exists());

        if ($marked->isNotEmpty()) {
            throw ExamException::invalid(
                __('Marks were already entered for :classes. Keep these classes in the exam, or clear their marks first.', [
                    'classes' => $marked->map(fn ($c) => ExamScope::classLabel($c))->join(', ', ' '.__('and').' '),
                ]),
                'CLASS_HAS_MARKS',
                ['class_ids' => $marked->pluck('id')->all()],
            );
        }
    }

    /** Structural edits (name, term, dates, deletion) are locked once published. */
    public function assertNotPublished(Exam $exam, string $action = 'changed'): void
    {
        if ($exam->isPublished()) {
            throw ExamException::state("A published exam cannot be {$action}. Unpublish it first.", 'EXAM_PUBLISHED');
        }
    }

    /**
     * Tell staff the results are out. Parents are not sent an in-app notice: the
     * notifications endpoints are staff-only, and they find results in their portal.
     */
    private function notifyStaff(Exam $exam, ?int $userId): void
    {
        try {
            $exam->loadMissing('term');
            $publisher = $userId ? User::find($userId)?->name : null;

            SchoolNotification::create([
                'school_id' => ExamScope::school()?->id,
                'type' => 'exam_published',
                'title' => "Matokeo ya {$exam->name} yametangazwa",
                'body' => "Matokeo ya mtihani wa {$exam->name}".($exam->term ? " ({$exam->term->name})" : '')
                    .($publisher ? " yamechapishwa na {$publisher}." : ' yamechapishwa.')
                    .' Wazazi sasa wanaweza kuyaona kwenye akaunti zao.',
                'data' => ['exam_id' => $exam->id],
                'recipient_role' => 'all',
                'is_read' => false,
            ]);
        } catch (\Throwable $e) {
            // The results are already published; a failed notice must not undo that.
            Log::warning('[Exam] publish notification failed: '.$e->getMessage(), ['exam_id' => $exam->id]);
        }
    }
}
