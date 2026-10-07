<?php

namespace App\Http\Controllers\Api\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\ExamRequest;
use App\Http\Resources\Exam\ExamResource;
use App\Models\Exam;
use App\Models\Term;
use App\Services\Exam\ExamReadinessService;
use App\Services\Exam\ExamResultsService;
use App\Services\Exam\ExamWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExamController extends Controller
{
    public function __construct(
        private readonly ExamWorkflowService $workflow,
        private readonly ExamResultsService $results,
    ) {}

    /** Which setup steps are done, and which one comes next. */
    public function readiness(ExamReadinessService $readiness): JsonResponse
    {
        return response()->json(['data' => $readiness->check()]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'term_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(Exam::STATUSES)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $exams = Exam::query()
            ->with(['term.academicYear', 'classes'])
            ->withCount('results')
            ->when($filters['term_id'] ?? null, fn ($q, $termId) => $q->where('term_id', $termId))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'))
            ->latest('id')
            ->paginate(20);

        return ExamResource::collection($exams);
    }

    public function store(ExamRequest $request): JsonResponse
    {
        $data = $request->validated();
        $term = Term::findOrFail($data['term_id']);

        $exam = DB::transaction(function () use ($data, $term, $request) {
            $exam = Exam::create(Arr::except($data, 'class_ids') + [
                'academic_year_id' => $term->academic_year_id,
                'status' => Exam::STATUS_DRAFT,
                'created_by' => $request->user()->id,
            ]);
            $exam->classes()->sync($data['all_classes'] ? [] : $data['class_ids']);

            return $exam;
        });

        return response()->json([
            'message' => __('Exam ":name" was created. Open it when you are ready for teachers to enter marks.', ['name' => $exam->name]),
            'data' => new ExamResource($exam->load(['term.academicYear', 'classes'])),
        ], 201);
    }

    public function show(string $exam): JsonResponse
    {
        $exam = $this->find($exam);
        $completeness = $this->results->completeness($exam);

        return response()->json([
            'data' => new ExamResource($exam->load(['term.academicYear', 'classes'])),
            'completeness' => $completeness,
            'can_publish' => $exam->isOpen() && $completeness['entered'] > 0 && $completeness['missing'] === 0,
        ]);
    }

    public function update(ExamRequest $request, string $exam): JsonResponse
    {
        $exam = $this->find($exam);
        $this->workflow->assertNotPublished($exam, 'edited');

        $data = $request->validated();
        $term = Term::findOrFail($data['term_id']);

        DB::transaction(function () use ($exam, $data, $term) {
            $classIds = $data['all_classes'] ? [] : $data['class_ids'];
            $this->workflow->assertClassesCanBeDropped($exam, $data['all_classes'], $classIds);

            $exam->update(Arr::except($data, 'class_ids') + ['academic_year_id' => $term->academic_year_id]);
            $exam->classes()->sync($classIds);
        });

        return response()->json([
            'message' => __('Exam ":name" was updated.', ['name' => $exam->name]),
            'data' => new ExamResource($exam->load(['term.academicYear', 'classes'])),
        ]);
    }

    public function destroy(string $exam): JsonResponse
    {
        $exam = $this->find($exam);
        $this->workflow->assertNotPublished($exam, 'deleted');

        $name = $exam->name;
        $exam->delete();

        return response()->json(['message' => __('Exam ":name" and its marks were deleted.', ['name' => $name])]);
    }

    public function open(string $exam): JsonResponse
    {
        $exam = $this->workflow->open($this->find($exam));

        return $this->transition($exam, __('Exam ":name" is now open. Teachers can enter marks.', ['name' => $exam->name]));
    }

    public function publish(Request $request, string $exam): JsonResponse
    {
        $exam = $this->workflow->publish($this->find($exam), $request->user()->id);

        return $this->transition($exam, __('Exam ":name" was published. Parents can now see the results.', ['name' => $exam->name]));
    }

    public function unpublish(string $exam): JsonResponse
    {
        $exam = $this->workflow->unpublish($this->find($exam));

        return $this->transition($exam, __('Exam ":name" was unpublished. Parents can no longer see the results and marks can be corrected.', ['name' => $exam->name]));
    }

    /**
     * Looked up here rather than by route-model binding: binding runs before the
     * active school is set, so it would resolve another school's exam.
     */
    private function find(string $id): Exam
    {
        return Exam::findOrFail($id);
    }

    private function transition(Exam $exam, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => new ExamResource($exam->load('term.academicYear')),
        ]);
    }
}
