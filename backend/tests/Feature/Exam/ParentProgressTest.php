<?php

namespace Tests\Feature\Exam;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Invoice;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * A parent can see how their child moved between exams: a subject failed in
 * Term 1 and passed in Term 2 shows up as an improvement.
 */
class ParentProgressTest extends ExamTestCase
{
    private Term $term2;

    private Exam $first;

    private Exam $second;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assignSubjects();
        $this->term2 = Term::create(['academic_year_id' => $this->year->id, 'name' => 'Muhula 2', 'number' => 2, 'start_date' => '2026-05-01', 'end_date' => '2026-08-31', 'is_current' => false]);

        // Ali fails Mathematics in term 1 and passes it in term 2; English barely moves.
        $this->first = $this->published('Term 1 Terminal', $this->term, ['ali' => ['math' => 15, 'english' => 70], 'baraka' => ['math' => 90, 'english' => 90]]);
        $this->second = $this->published('Term 2 Terminal', $this->term2, ['ali' => ['math' => 70, 'english' => 71], 'baraka' => ['math' => 50, 'english' => 50]]);

        $this->parent = $this->makeParent($this->students['ali']);
    }

    private function published(string $name, Term $term, array $marks, array $overrides = []): Exam
    {
        $exam = $this->makeExam(Exam::STATUS_OPEN, ['name' => $name, 'term_id' => $term->id] + $overrides);
        $this->seedMarks($exam, $marks);
        $exam->update(['status' => Exam::STATUS_PUBLISHED, 'published_at' => now()]);

        return $exam;
    }

    private function progress(string $student = 'ali', ?User $as = null): TestResponse
    {
        return $this->actingAsUser($as ?? $this->parent)
            ->getJson('/api/parent/exam-progress?student_id='.$this->students[$student]->id);
    }

    private function subject(TestResponse $response, string $name): array
    {
        return collect($response->json('data.subjects'))->firstWhere('name', $name);
    }

    public function test_a_subject_failed_in_term_one_and_passed_in_term_two_shows_as_recovered(): void
    {
        $response = $this->progress()->assertOk()->assertJsonPath('student.name', 'Ali Juma');

        $this->assertSame(['Term 1 Terminal', 'Term 2 Terminal'], collect($response->json('data.exams'))->pluck('name')->all());

        $math = $this->subject($response, 'Mathematics');
        $this->assertEquals([15, 70], collect($math['cells'])->pluck('marks')->all());
        $this->assertEquals(55, $math['change']);
        $this->assertSame('up', $math['trend']);
        $this->assertTrue($math['recovered']);
        $this->assertSame(['E', 'B'], collect($math['cells'])->pluck('grade')->all());
    }

    public function test_a_steady_subject_is_neither_up_nor_down_nor_recovered(): void
    {
        $english = $this->subject($this->progress(), 'English');

        $this->assertSame('steady', $english['trend']);
        $this->assertFalse($english['recovered']);
    }

    public function test_a_drop_is_reported_as_down(): void
    {
        $baraka = $this->makeParent($this->students['baraka']);

        $math = $this->subject($this->progress('baraka', $baraka)->assertOk(), 'Mathematics');

        $this->assertSame('down', $math['trend']);
        $this->assertEquals(-40, $math['change']);
        $this->assertFalse($math['recovered']);
    }

    public function test_the_overall_average_movement_is_included(): void
    {
        $response = $this->progress()->assertOk();

        $this->assertEquals([42.5, 70.5], collect($response->json('data.exams'))->pluck('average')->all());
        $this->assertSame('up', $response->json('data.overall.trend'));
    }

    public function test_a_single_exam_has_no_movement_yet(): void
    {
        $this->second->update(['status' => Exam::STATUS_DRAFT]);

        $response = $this->progress()->assertOk();

        $this->assertCount(1, $response->json('data.exams'));
        $this->assertNull($this->subject($response, 'Mathematics')['trend']);
        $this->assertNull($response->json('data.overall'));
    }

    public function test_unpublished_exams_do_not_appear(): void
    {
        $draft = $this->makeExam(Exam::STATUS_OPEN, ['name' => 'Still marking', 'term_id' => $this->term2->id]);
        $this->seedMarks($draft, ['ali' => ['math' => 99]]);

        $names = collect($this->progress()->json('data.exams'))->pluck('name')->all();

        $this->assertNotContains('Still marking', $names);
    }

    public function test_an_exam_held_for_unpaid_fees_is_left_out(): void
    {
        $this->second->update(['hold_for_fees' => true]);
        Invoice::create([
            'school_id' => $this->school->id, 'student_id' => $this->students['ali']->id, 'term_id' => $this->term->id,
            'academic_year_id' => $this->year->id, 'invoice_number' => 'INV-HOLD', 'total_amount_cents' => 100000,
            'discount_cents' => 0, 'arrears_cents' => 0, 'status' => 'unpaid', 'generated_at' => now(),
            'generated_by' => User::factory()->create(['school_id' => $this->school->id])->id,
        ]);

        $response = $this->progress()->assertOk();

        $this->assertSame(['Term 1 Terminal'], collect($response->json('data.exams'))->pluck('name')->all());
        $this->assertStringNotContainsString('70', json_encode($this->subject($response, 'Mathematics')['cells']));
    }

    public function test_it_only_carries_the_childs_own_marks(): void
    {
        $body = $this->progress()->assertOk()->getContent();

        // Baraka sat the same exams with 90 and 50; none of that may reach Ali's parent.
        $this->assertStringNotContainsString('Baraka', $body);
        $this->assertStringNotContainsString('class_average', $body);
        $this->assertStringNotContainsString('position', $body);
        $this->assertStringNotContainsString('90', $body);
    }

    public function test_it_keeps_working_after_the_child_moves_to_another_class(): void
    {
        $next = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Darasa la 6', 'sort_order' => 6]);
        Enrollment::where('student_id', $this->students['ali']->id)->update(['school_class_id' => $next->id]);

        $math = $this->subject($this->progress()->assertOk(), 'Mathematics');

        $this->assertEquals([15, 70], collect($math['cells'])->pluck('marks')->all());
    }

    public function test_exams_of_another_school_never_appear(): void
    {
        $foreignYear = AcademicYear::where('school_id', $this->otherSchool->id)->firstOrFail();
        $foreignTerm = Term::create(['academic_year_id' => $foreignYear->id, 'name' => 'Term A', 'number' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-04-30', 'is_current' => true]);
        $foreign = Exam::create([
            'school_id' => $this->otherSchool->id, 'academic_year_id' => $foreignYear->id, 'term_id' => $foreignTerm->id, 'name' => 'Foreign exam', 'type' => 'terminal',
            'status' => Exam::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $this->seedMarks($foreign, ['ali' => ['math' => 99]]);

        $names = collect($this->progress()->json('data.exams'))->pluck('name')->all();

        $this->assertNotContains('Foreign exam', $names);
    }

    public function test_a_parent_cannot_read_another_familys_child(): void
    {
        $this->progress('baraka')->assertForbidden();
    }

    public function test_the_student_id_is_required(): void
    {
        $this->actingAsUser($this->parent)->getJson('/api/parent/exam-progress')
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
    }

    public function test_staff_and_anonymous_visitors_are_refused(): void
    {
        $this->actingAsRole('head_teacher')
            ->getJson('/api/parent/exam-progress?student_id='.$this->students['ali']->id)
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])
            ->getJson('/api/parent/exam-progress?student_id=1')->assertUnauthorized();
    }

    public function test_a_user_without_a_guardian_record_is_refused(): void
    {
        $orphan = User::factory()->create(['school_id' => $this->school->id]);
        $orphan->assignRole('parent');

        $this->progress('ali', $orphan)->assertForbidden();
    }
}
