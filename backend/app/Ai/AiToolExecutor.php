<?php

namespace App\Ai;

use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Expense;
use App\Models\FeeStructure;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Payroll;
use App\Models\PettyCash;
use App\Models\Student;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AiToolExecutor
{
    public function __construct(private User $user) {}

    public function execute(string $name, array $args): array
    {
        try {
            return match ($name) {
                'get_payment_summary' => $this->paymentSummary($args),
                'get_unpaid_invoices' => $this->unpaidInvoices($args),
                'get_invoice_stats' => $this->invoiceStats($args),
                'get_expense_summary' => $this->expenseSummary($args),
                'get_petty_cash_summary' => $this->pettyCashSummary($args),
                'get_recent_payments' => $this->recentPayments($args),
                'get_fee_structures' => $this->feeStructures($args),
                'get_student_stats' => $this->studentStats($args),
                'get_class_distribution' => $this->classDistribution($args),
                'get_student_list' => $this->studentList($args),
                'get_new_enrollments' => $this->newEnrollments($args),
                'get_academic_years' => $this->academicYears(),
                'get_exam_list' => $this->examList($args),
                'get_exam_results_summary' => $this->examResultsSummary($args),
                'get_top_students' => $this->topStudents($args),
                'get_subject_averages' => $this->subjectAverages($args),
                'get_payroll_summary' => $this->payrollSummary($args),
                'get_employee_list' => $this->employeeList($args),
                'get_supplier_outstanding' => $this->supplierOutstanding($args),
                'get_supplier_spend' => $this->supplierSpend($args),
                'get_recent_purchases' => $this->recentPurchases($args),
                default => ['error' => "Unknown tool: {$name}"],
            };
        } catch (\Throwable $e) {
            return ['error' => 'Could not retrieve data: '.$e->getMessage()];
        }
    }

    // ─── Finance ────────────────────────────────────────────────────────────────

    private function paymentSummary(array $a): array
    {
        $from = $a['from_date'] ?? now()->startOfMonth()->toDateString();
        $to = $a['to_date'] ?? now()->toDateString();

        $q = Payment::whereBetween('paid_at', [$from, $to.' 23:59:59']);
        $total = $q->sum('amount_cents') / 100;
        $count = $q->count();

        $byMethod = Payment::whereBetween('paid_at', [$from, $to.' 23:59:59'])
            ->selectRaw('method, SUM(amount_cents)/100 as total, COUNT(*) as count')
            ->groupBy('method')
            ->get()
            ->map(fn ($r) => [
                'method' => $r->method instanceof \BackedEnum ? $r->method->value : $r->method,
                'total' => 'TZS '.number_format($r->total),
                'count' => $r->count,
            ])->values()->toArray();

        return [
            'period' => "{$from} to {$to}",
            'total_collected' => 'TZS '.number_format($total),
            'transaction_count' => $count,
            'by_method' => $byMethod,
        ];
    }

    private function unpaidInvoices(array $a): array
    {
        $statuses = match ($a['status'] ?? 'both') {
            'unpaid' => ['unpaid'],
            'partial' => ['partial'],
            default => ['unpaid', 'partial'],
        };

        $q = Invoice::with(['student', 'student.enrollments.schoolClass'])
            ->whereIn('status', $statuses)
            ->latest();

        if (! empty($a['class_name'])) {
            $q->whereHas('student.enrollments.schoolClass', fn ($c) => $c->where('name', 'like', '%'.$a['class_name'].'%'));
        }

        $rows = $q->limit($a['limit'] ?? 20)->get()->map(fn ($inv) => [
            'student' => optional($inv->student)->first_name.' '.optional($inv->student)->last_name,
            'class' => $inv->student?->enrollments?->last()?->schoolClass?->name,
            'balance' => 'TZS '.number_format($inv->balanceDueCents() / 100),
            'status' => $inv->status instanceof \BackedEnum ? $inv->status->value : $inv->status,
            'due_date' => optional($inv->due_date)->format('d M Y'),
        ])->toArray();

        return ['count' => count($rows), 'invoices' => $rows];
    }

    private function invoiceStats(array $a): array
    {
        $q = Invoice::query();
        if (! empty($a['term_id'])) {
            $q->where('term_id', $a['term_id']);
        }
        if (! empty($a['academic_year_id'])) {
            $q->where('academic_year_id', $a['academic_year_id']);
        }

        $stats = $q->selectRaw(
            'COUNT(*) as total,
             SUM(CASE WHEN status="paid"    THEN 1 ELSE 0 END) as paid_count,
             SUM(CASE WHEN status="unpaid"  THEN 1 ELSE 0 END) as unpaid_count,
             SUM(CASE WHEN status="partial" THEN 1 ELSE 0 END) as partial_count,
             SUM(total_amount_cents)/100 as total_invoiced'
        )->first();

        $collected = Payment::sum('amount_cents') / 100;

        return [
            'total_invoices' => (int) $stats->total,
            'paid' => (int) $stats->paid_count,
            'unpaid' => (int) $stats->unpaid_count,
            'partial' => (int) $stats->partial_count,
            'total_invoiced' => 'TZS '.number_format($stats->total_invoiced ?? 0),
            'total_collected' => 'TZS '.number_format($collected),
            'total_outstanding' => 'TZS '.number_format(max(0, ($stats->total_invoiced ?? 0) - $collected)),
        ];
    }

    private function expenseSummary(array $a): array
    {
        $from = $a['from_date'] ?? now()->startOfMonth()->toDateString();
        $to = $a['to_date'] ?? now()->toDateString();

        $rows = Expense::with('category')
            ->whereBetween('spent_at', [$from, $to])
            ->selectRaw('expense_category_id, SUM(amount_cents)/100 as total, COUNT(*) as count')
            ->groupBy('expense_category_id')
            ->get()
            ->map(fn ($r) => [
                'category' => $r->category?->name ?? 'Uncategorised',
                'total' => 'TZS '.number_format($r->total),
                'count' => $r->count,
            ])->values()->toArray();

        $grandTotal = Expense::whereBetween('spent_at', [$from, $to])->sum('amount_cents') / 100;

        return [
            'period' => "{$from} to {$to}",
            'grand_total' => 'TZS '.number_format($grandTotal),
            'by_category' => $rows,
        ];
    }

    private function pettyCashSummary(array $a): array
    {
        $q = PettyCash::query();
        if (! empty($a['from_date'])) {
            $q->where('date', '>=', $a['from_date']);
        }
        if (! empty($a['to_date'])) {
            $q->where('date', '<=', $a['to_date']);
        }

        $spend = $q->where('type', 'debit')->sum('amount_cents') / 100;
        $top = $q->where('type', 'credit')->sum('amount_cents') / 100;

        return [
            'total_topups' => 'TZS '.number_format($top),
            'total_spent' => 'TZS '.number_format($spend),
            'balance' => 'TZS '.number_format(max(0, $top - $spend)),
        ];
    }

    private function recentPayments(array $a): array
    {
        $q = Payment::with('student')->latest('paid_at');

        if (! empty($a['date'])) {
            $date = $a['date'] === 'today' ? now()->toDateString() : $a['date'];
            $q->whereDate('paid_at', $date);
        }

        $rows = $q->limit($a['limit'] ?? 10)->get()->map(fn ($p) => [
            'student' => optional($p->student)->first_name.' '.optional($p->student)->last_name,
            'amount' => 'TZS '.number_format($p->amount_cents / 100),
            'method' => $p->method instanceof \BackedEnum ? $p->method->value : $p->method,
            'date' => optional($p->paid_at)->format('d M Y H:i'),
        ])->toArray();

        return ['payments' => $rows, 'count' => count($rows)];
    }

    private function feeStructures(array $a): array
    {
        $q = FeeStructure::with('items.primaryCategory');
        if (! empty($a['term_id'])) {
            $q->where('term_id', $a['term_id']);
        }

        $structures = $q->get()->map(fn ($fs) => [
            'name' => $fs->name,
            'total' => 'TZS '.number_format(($fs->items->sum('amount_cents')) / 100),
            'fee_items' => $fs->items->map(fn ($i) => [
                'name' => $i->name ?? $i->primaryCategory?->name,
                'amount' => 'TZS '.number_format($i->amount_cents / 100),
            ])->toArray(),
        ])->toArray();

        return ['fee_structures' => $structures, 'count' => count($structures)];
    }

    // ─── Students ───────────────────────────────────────────────────────────────

    private function studentStats(array $a): array
    {
        $q = Enrollment::with('student');
        if (! empty($a['academic_year_id'])) {
            $q->where('academic_year_id', $a['academic_year_id']);
        }

        $total = $q->count();
        $active = $q->where('status', 'active')->count();
        $boys = (clone $q)->whereHas('student', fn ($s) => $s->where('gender', 'male'))->count();
        $girls = (clone $q)->whereHas('student', fn ($s) => $s->where('gender', 'female'))->count();

        return [
            'total_enrolled' => $total,
            'active' => $active,
            'boys' => $boys,
            'girls' => $girls,
        ];
    }

    private function classDistribution(array $a): array
    {
        $q = Enrollment::select('school_class_id', DB::raw('COUNT(*) as count'))
            ->groupBy('school_class_id')
            ->with('schoolClass');

        if (! empty($a['academic_year_id'])) {
            $q->where('academic_year_id', $a['academic_year_id']);
        }

        $classes = $q->get()->map(fn ($r) => [
            'class' => $r->schoolClass?->name ?? 'Unknown',
            'count' => $r->count,
        ])->sortByDesc('count')->values()->toArray();

        return ['classes' => $classes, 'total_classes' => count($classes)];
    }

    private function studentList(array $a): array
    {
        $q = Student::with(['enrollments.schoolClass'])
            ->where('status', $a['status'] ?? 'active');

        if (! empty($a['search'])) {
            $q->where(fn ($s) => $s
                ->where('first_name', 'like', '%'.$a['search'].'%')
                ->orWhere('last_name', 'like', '%'.$a['search'].'%'));
        }

        if (! empty($a['class_name'])) {
            $q->whereHas('enrollments.schoolClass', fn ($c) => $c->where('name', 'like', '%'.$a['class_name'].'%'));
        }

        $students = $q->limit($a['limit'] ?? 15)->get()->map(fn ($s) => [
            'name' => $s->first_name.' '.$s->last_name,
            'class' => $s->enrollments->last()?->schoolClass?->name,
            'gender' => $s->gender,
            'status' => $s->status,
        ])->toArray();

        return ['students' => $students, 'count' => count($students)];
    }

    private function newEnrollments(array $a): array
    {
        $from = $a['from_date'] ?? now()->startOfMonth()->toDateString();
        $to = $a['to_date'] ?? now()->toDateString();

        $rows = Enrollment::with(['student', 'schoolClass'])
            ->whereBetween('admitted_at', [$from, $to])
            ->latest('admitted_at')
            ->limit($a['limit'] ?? 20)
            ->get()
            ->map(fn ($e) => [
                'student' => optional($e->student)->first_name.' '.optional($e->student)->last_name,
                'class' => $e->schoolClass?->name,
                'admitted_at' => optional($e->admitted_at)->format('d M Y'),
            ])->toArray();

        return ['period' => "{$from} to {$to}", 'count' => count($rows), 'enrollments' => $rows];
    }

    private function academicYears(): array
    {
        $years = AcademicYear::with('terms')->orderByDesc('start_date')->get()->map(fn ($y) => [
            'name' => $y->name,
            'is_current' => (bool) $y->is_current,
            'terms' => $y->terms->map(fn ($t) => [
                'name' => $t->name,
                'is_current' => (bool) $t->is_current,
                'start' => optional($t->start_date)->format('d M Y'),
                'end' => optional($t->end_date)->format('d M Y'),
            ])->toArray(),
        ])->toArray();

        return ['academic_years' => $years, 'count' => count($years)];
    }

    // ─── Exams ──────────────────────────────────────────────────────────────────

    private function examList(array $a): array
    {
        $q = Exam::with('schoolClass')->latest();
        if (! empty($a['status']) && $a['status'] !== 'all') {
            $q->where('status', $a['status']);
        }
        if (! empty($a['class_name'])) {
            $q->whereHas('schoolClass', fn ($c) => $c->where('name', 'like', '%'.$a['class_name'].'%'));
        }

        $exams = $q->limit($a['limit'] ?? 10)->get()->map(fn ($e) => [
            'id' => $e->id,
            'name' => $e->name,
            'class' => $e->schoolClass?->name,
            'status' => $e->status,
            'date' => optional($e->exam_date)->format('d M Y'),
        ])->toArray();

        return ['exams' => $exams, 'count' => count($exams)];
    }

    private function examResultsSummary(array $a): array
    {
        $examId = $a['exam_id'];
        $q = ExamResult::where('exam_id', $examId);

        if (! empty($a['class_name'])) {
            $q->whereHas('student.enrollments.schoolClass', fn ($c) => $c->where('name', 'like', '%'.$a['class_name'].'%'));
        }

        $stats = $q->selectRaw(
            'COUNT(*) as total,
             AVG(total_marks) as average,
             MAX(total_marks) as highest,
             MIN(total_marks) as lowest,
             SUM(CASE WHEN grade != "F" AND grade IS NOT NULL THEN 1 ELSE 0 END) as passed'
        )->first();

        $exam = Exam::find($examId);

        return [
            'exam' => $exam?->name,
            'total_results' => (int) $stats->total,
            'average_score' => round($stats->average ?? 0, 1),
            'highest_score' => (float) $stats->highest,
            'lowest_score' => (float) $stats->lowest,
            'passed' => (int) $stats->passed,
            'pass_rate' => $stats->total > 0 ? round(($stats->passed / $stats->total) * 100, 1).'%' : 'N/A',
        ];
    }

    private function topStudents(array $a): array
    {
        $students = ExamResult::with('student')
            ->where('exam_id', $a['exam_id'])
            ->orderByDesc('total_marks')
            ->limit($a['limit'] ?? 10)
            ->get()
            ->map(fn ($r) => [
                'rank' => null,
                'student' => optional($r->student)->first_name.' '.optional($r->student)->last_name,
                'score' => $r->total_marks,
                'grade' => $r->grade,
            ])
            ->values()
            ->map(fn ($r, $i) => array_merge($r, ['rank' => $i + 1]))
            ->toArray();

        return ['top_students' => $students, 'count' => count($students)];
    }

    private function subjectAverages(array $a): array
    {
        // ExamResults are stored per student. Get per-subject breakdown via exam_submissions.
        $rows = DB::table('exam_submissions as es')
            ->join('class_subjects as cs', 'es.class_subject_id', '=', 'cs.id')
            ->join('subjects as s', 'cs.subject_id', '=', 's.id')
            ->where('es.exam_id', $a['exam_id'])
            ->selectRaw('s.name as subject, AVG(es.score) as average, MAX(es.score) as highest, MIN(es.score) as lowest, COUNT(*) as students')
            ->groupBy('s.id', 's.name')
            ->orderByDesc('average')
            ->get()
            ->map(fn ($r) => [
                'subject' => $r->subject,
                'average' => round($r->average, 1),
                'highest' => (float) $r->highest,
                'lowest' => (float) $r->lowest,
                'students' => (int) $r->students,
            ])->toArray();

        return ['subject_averages' => $rows];
    }

    // ─── Payroll ────────────────────────────────────────────────────────────────

    private function payrollSummary(array $a): array
    {
        $month = $a['month'] ?? now()->format('Y-m');
        [$year, $mon] = explode('-', $month);

        $rows = Payroll::whereYear('period_start', $year)
            ->whereMonth('period_start', $mon);

        $gross = $rows->sum('gross_salary_cents') / 100;
        $net = $rows->sum('net_salary_cents') / 100;
        $count = $rows->count();

        return [
            'month' => $month,
            'employees_paid' => $count,
            'total_gross_salary' => 'TZS '.number_format($gross),
            'total_net_salary' => 'TZS '.number_format($net),
            'total_deductions' => 'TZS '.number_format(max(0, $gross - $net)),
        ];
    }

    private function employeeList(array $a): array
    {
        $q = Employee::query();
        if (! empty($a['department'])) {
            $q->where('department', 'like', '%'.$a['department'].'%');
        }

        $employees = $q->limit($a['limit'] ?? 20)->get()->map(fn ($e) => [
            'name' => $e->name,
            'department' => $e->department,
            'employment_type' => $e->employment_type,
            'position' => $e->position,
        ])->toArray();

        return ['employees' => $employees, 'count' => count($employees)];
    }

    // ─── Suppliers ──────────────────────────────────────────────────────────────

    private function supplierOutstanding(array $a): array
    {
        $rows = SupplierBill::with('supplier')
            ->whereIn('status', ['unpaid', 'partial'])
            ->selectRaw('supplier_id, SUM(total_cents)/100 as total_owed, COUNT(*) as bill_count')
            ->groupBy('supplier_id')
            ->orderByDesc('total_owed')
            ->limit($a['limit'] ?? 10)
            ->get()
            ->map(fn ($r) => [
                'supplier' => $r->supplier?->name,
                'total_owed' => 'TZS '.number_format($r->total_owed),
                'bill_count' => $r->bill_count,
            ])->toArray();

        return ['outstanding' => $rows, 'count' => count($rows)];
    }

    private function supplierSpend(array $a): array
    {
        $from = $a['from_date'] ?? now()->startOfMonth()->toDateString();
        $to = $a['to_date'] ?? now()->toDateString();

        $total = SupplierPayment::whereBetween('paid_at', [$from, $to])->sum('amount_cents') / 100;

        $bySupplier = SupplierPayment::with('bill.supplier')
            ->whereBetween('paid_at', [$from, $to])
            ->selectRaw('supplier_bill_id, SUM(amount_cents)/100 as total')
            ->groupBy('supplier_bill_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'supplier' => $r->bill?->supplier?->name,
                'paid' => 'TZS '.number_format($r->total),
            ])->toArray();

        return [
            'period' => "{$from} to {$to}",
            'total_paid' => 'TZS '.number_format($total),
            'top_suppliers' => $bySupplier,
        ];
    }

    private function recentPurchases(array $a): array
    {
        $rows = GoodsReceipt::with('supplier')
            ->latest('received_at')
            ->limit($a['limit'] ?? 10)
            ->get()
            ->map(fn ($r) => [
                'supplier' => $r->supplier?->name,
                'description' => $r->notes,
                'amount' => 'TZS '.number_format($r->total_cents / 100),
                'received_at' => optional($r->received_at)->format('d M Y'),
            ])->toArray();

        return ['purchases' => $rows];
    }
}
