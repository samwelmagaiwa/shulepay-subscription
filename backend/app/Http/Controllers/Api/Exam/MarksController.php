<?php

namespace App\Http\Controllers\Api\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\MarksGridRequest;
use App\Http\Requests\Exam\SaveMarksRequest;
use App\Models\Exam;
use App\Models\Subject;
use App\Services\Exam\ExamScope;
use App\Services\Exam\MarksService;
use Illuminate\Http\JsonResponse;

/** The marks-entry grid for one exam, class and subject. */
class MarksController extends Controller
{
    public function __construct(private readonly MarksService $marks) {}

    public function show(MarksGridRequest $request, string $exam): JsonResponse
    {
        return response()->json(['data' => $this->marks->grid(
            Exam::findOrFail($exam),
            ExamScope::classes()->findOrFail($request->integer('school_class_id')),
            Subject::findOrFail($request->integer('subject_id')),
            $request->user(),
        )]);
    }

    public function update(SaveMarksRequest $request, string $exam): JsonResponse
    {
        // Not route-model bound: binding runs before the active school is set.
        $exam = Exam::findOrFail($exam);
        $class = ExamScope::classes()->findOrFail($request->integer('school_class_id'));
        $subject = Subject::findOrFail($request->integer('subject_id'));

        $outcome = $this->marks->save($exam, $class, $subject, $request->validated('entries'), $request->user());

        return response()->json([
            'message' => $this->summary($outcome, $subject),
            'saved' => $outcome['saved'],
            'cleared' => $outcome['cleared'],
            'data' => $this->marks->grid($exam, $class, $subject),
        ]);
    }

    private function summary(array $outcome, Subject $subject): string
    {
        $parts = [];
        if ($outcome['saved']) {
            $parts[] = __(':count mark(s) saved', ['count' => $outcome['saved']]);
        }
        if ($outcome['cleared']) {
            $parts[] = __(':count cleared', ['count' => $outcome['cleared']]);
        }

        return __(':changes for :subject.', [
            'changes' => $parts ? implode(', ', $parts) : __('Nothing to change'),
            'subject' => $subject->name,
        ]);
    }
}
