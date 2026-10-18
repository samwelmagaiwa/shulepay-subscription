<?php

namespace App\Http\Controllers\Api\Exam;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\ClassResultsRequest;
use App\Models\Exam;
use App\Models\ExamComment;
use App\Services\Exam\ExamException;
use App\Services\Exam\ExamResultsService;
use App\Services\Exam\ExamScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The class teacher's and the head teacher's comments on each pupil's report card. The head's comment
 * can only be written by the people who publish results; everyone else keeps what is already there.
 */
class ExamCommentController extends Controller
{
    public function __construct(private readonly ExamResultsService $results) {}

    public function index(ClassResultsRequest $request, string $exam): JsonResponse
    {
        $exam = Exam::findOrFail($exam);
        $class = ExamScope::classes()->findOrFail($request->integer('school_class_id'));
        ExamScope::assertCovers($exam, $class);

        $enrolled = $this->results->enrolled($class);
        $comments = ExamComment::where('exam_id', $exam->id)->whereIn('student_id', $enrolled->pluck('student_id'))->get()->keyBy('student_id');

        return response()->json(['data' => [
            'can_head_comment' => $this->mayWriteHeadComment($request),
            'editable' => ! $exam->isPublished(),
            'students' => $enrolled->map(fn ($e) => [
                'student_id' => $e->student_id,
                'full_name' => ExamScope::personName($e->student),
                'admission_number' => $e->admission_number,
                'teacher_comment' => $comments->get($e->student_id)?->teacher_comment,
                'head_comment' => $comments->get($e->student_id)?->head_comment,
            ])->values(),
        ]]);
    }

    public function update(Request $request, string $exam): JsonResponse
    {
        $exam = Exam::findOrFail($exam);
        $data = $request->validate([
            'school_class_id' => ['required', 'integer'],
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.teacher_comment' => ['nullable', 'string', 'max:500'],
            'entries.*.head_comment' => ['nullable', 'string', 'max:500'],
        ], [
            'entries.*.teacher_comment.max' => __('exams.validation.comment_max'),
            'entries.*.head_comment.max' => __('exams.validation.comment_max'),
        ]);

        if ($exam->isPublished()) {
            throw ExamException::state(__('exams.state.results_published'), 'EXAM_PUBLISHED');
        }
        $class = ExamScope::classes()->findOrFail($data['school_class_id']);
        ExamScope::assertCovers($exam, $class);

        $enrolledIds = $this->results->enrolled($class)->pluck('student_id');
        $unknown = collect($data['entries'])->pluck('student_id')->diff($enrolledIds);
        if ($unknown->isNotEmpty()) {
            throw ExamException::invalid(__('exams.err.student_not_in_class', ['class' => ExamScope::classLabel($class)]), 'STUDENT_NOT_IN_CLASS');
        }

        $mayHead = $this->mayWriteHeadComment($request);
        foreach ($data['entries'] as $entry) {
            $row = ExamComment::firstOrNew(['exam_id' => $exam->id, 'student_id' => (int) $entry['student_id']]);
            $row->teacher_comment = $this->clean($entry['teacher_comment'] ?? null);
            if ($mayHead) {
                $row->head_comment = $this->clean($entry['head_comment'] ?? null);
            }
            $row->entered_by = $request->user()->id;

            if ($row->teacher_comment === null && $row->head_comment === null) {
                $row->exists && $row->delete();

                continue;
            }
            $row->save();
        }

        return response()->json(['message' => __('exams.comments.saved')]);
    }

    private function mayWriteHeadComment(Request $request): bool
    {
        return $request->user()->hasAnyRole([...UserRole::examPublishers(), UserRole::SuperAdmin->value]);
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
