<?php

namespace App\Ai;

use App\Ai\Tools\AttendanceTools;
use App\Ai\Tools\ExamTools;
use App\Ai\Tools\FinanceTools;
use App\Ai\Tools\PayrollTools;
use App\Ai\Tools\ReportingTools;
use App\Ai\Tools\SchoolTools;
use App\Ai\Tools\StudentTools;
use App\Ai\Tools\SuperAdminTools;
use App\Ai\Tools\SupplierTools;
use App\Models\User;

class AiToolRegistry
{
    // Role groups for reuse
    private const FINANCE_ROLES = ['admin', 'accountant', 'superadmin'];

    private const TEACHING_ROLES = ['head_teacher', 'headmaster', 'academic_pri', 'academic_sec', 'teacher_pri', 'teacher_sec'];

    private const MANAGEMENT_ROLES = ['admin', 'accountant', 'superadmin', 'head_teacher', 'headmaster', 'academic_pri', 'academic_sec'];

    /** Return the Gemini function declarations visible to this user. */
    public static function toolsFor(User $user): array
    {
        // Everyone: school info + students
        $tools = array_merge(
            SchoolTools::definitions(),
            StudentTools::definitions()
        );

        // Teaching & management: attendance + exams
        if ($user->hasAnyRole(array_merge(self::FINANCE_ROLES, self::TEACHING_ROLES))) {
            $tools = array_merge($tools, AttendanceTools::definitions());
            $tools = array_merge($tools, ExamTools::definitions());
        }

        // Finance roles: full financial suite
        if ($user->hasAnyRole(self::FINANCE_ROLES)) {
            $tools = array_merge($tools, FinanceTools::definitions());
            $tools = array_merge($tools, SupplierTools::definitions());
            $tools = array_merge($tools, PayrollTools::definitions());
            $tools = array_merge($tools, ReportingTools::definitions());
        }

        // Superadmin: cross-school subscription & management tools
        if ($user->hasAnyRole(['superadmin'])) {
            $tools = array_merge($tools, SuperAdminTools::definitions());
        }

        return $tools;
    }

    /**
     * Build the system prompt — includes explicit access restrictions so Gemini
     * gives a polite denial instead of "I don't know" for blocked modules.
     */
    public static function systemPrompt(User $user, $school): string
    {
        $schoolName = $school?->name ?? 'the school';
        $roleName = $user->getRoleNames()->first() ?? 'staff';
        $firstName = explode(' ', $user->name)[0];
        $today = now()->format('l, d F Y');
        $time = now()->format('H:i');

        // Determine what this role CAN access
        $canAccess = ['student records', 'school overview', 'class information', 'academic calendar'];
        $denied = [];

        $isFinance = $user->hasAnyRole(self::FINANCE_ROLES);
        $isTeaching = $user->hasAnyRole(array_merge(self::FINANCE_ROLES, self::TEACHING_ROLES));

        if ($isTeaching) {
            $canAccess[] = 'attendance records';
            $canAccess[] = 'examination data and results';
        } else {
            $denied[] = [
                'module' => 'examination results and academic performance data',
                'contact_role' => 'academic staff or headteacher',
            ];
        }

        if ($isFinance) {
            $canAccess[] = 'fee collection and invoices';
            $canAccess[] = 'expenses and petty cash';
            $canAccess[] = 'payroll and staff salaries';
            $canAccess[] = 'supplier bills and purchases';
            $canAccess[] = 'budget and financial reports';
            $canAccess[] = 'discounts and refunds';
            $canAccess[] = 'guardian and parent contacts';
        } else {
            $denied[] = [
                'module' => 'financial data (fees, invoices, payments, expenses, payroll, budget)',
                'contact_role' => 'the school accountant or administrator',
            ];
            $denied[] = [
                'module' => 'payroll and staff salary information',
                'contact_role' => 'the school accountant or administrator',
            ];
            $denied[] = [
                'module' => 'supplier information and purchase records',
                'contact_role' => 'the school accountant or administrator',
            ];
            $denied[] = [
                'module' => 'parent and guardian contact details',
                'contact_role' => 'the school administrator',
            ];
        }

        // Build the access restriction block
        $accessBlock = '';
        if (! empty($denied)) {
            $denialLines = implode("\n", array_map(
                fn ($d) => "  - {$d['module']}: tell the user \"I'm sorry {$firstName}, access to {$d['module']} is restricted to authorised finance/management roles. Please contact {$d['contact_role']} for this information.\"",
                $denied
            ));
            $accessBlock = <<<BLOCK


ACCESS RESTRICTIONS (strictly enforced):
You do NOT have tools for the following and must NOT attempt to answer questions about them:
{$denialLines}
When a user asks about any restricted area — even casually — respond with the polite denial above.
Never say "I don't have enough data" or "I'm unable to access" — always use the polite denial referencing who to contact.
BLOCK;
        }

        if ($user->hasAnyRole(['superadmin'])) {
            $canAccess[] = 'all schools across the platform';
            $canAccess[] = 'subscription status and payment history per school';
            $canAccess[] = 'expiring and expired subscriptions';
            $canAccess[] = 'trial schools and conversion pipeline';
            $canAccess[] = 'subscription revenue trends and MRR';
        }

        $canList = implode(', ', $canAccess);

        // ── Navigation map (role-filtered) ──────────────────────────────────────
        $navMap = <<<NAV
SHULE PAY — SYSTEM NAVIGATION MAP (use this to guide {$firstName} to the right screen):

EVERYONE (all roles):
  • Dashboard overview → click "Dashboard" in the top menu
  • Student list → Students → Student List
  • Student profile / details → Students → Student List → click the student's name
  • Student admission / enrollment → Students → Add Student
  • Classes & streams → School → Classes
  • Subjects → School → Subjects
  • Academic calendar / terms → School → Academic Years & Terms
  • My account / profile settings → click your avatar (top-right corner) → Profile

NAV;

        if ($isTeaching) {
            $navMap .= <<<NAV
TEACHING & ACADEMIC:
  • Take / view attendance → Students → Attendance (select class & date)
  • Attendance report per student → Students → Attendance → filter by student
  • Exam list → School → Examinations
  • Create / edit exam → School → Examinations → Add Exam
  • Enter exam results (marks) → School → Examinations → click exam → Enter Marks
  • View results / report cards → School → Examinations → Results
  • Class performance summary → Reports → Academic Report

NAV;
        }

        if ($isFinance) {
            $navMap .= <<<NAV
FINANCE (fee management):
  • Fee structure / fee types → Finance → Fee Structure
  • Invoice a student → Finance → Invoices → Create Invoice
  • Record a payment / receipt → Finance → Payments → Add Payment
  • View all invoices → Finance → Invoices
  • Unpaid / outstanding balances → Finance → Invoices → filter by status "Unpaid"
  • Student statement / fee history → Finance → Invoices → search student
  • Discounts & waivers → Finance → Discounts
  • Refunds → Finance → Refunds
  • SMS fee reminders to parents → Finance → Invoices → select unpaid → Send SMS

EXPENSES:
  • Record an expense → Expenses → Add Expense
  • Petty cash entries → Expenses → Petty Cash
  • Expense categories → Expenses → Categories
  • Expense report → Reports → Expense Report

PAYROLL:
  • Process / run payroll → Administration → Payroll → Run Payroll
  • View payroll history → Administration → Payroll
  • Staff salary details → Administration → Payroll → click month
  • Payslips → Administration → Payroll → select month → Print Payslips

SUPPLIERS & PURCHASES:
  • Supplier list → Expenses → Suppliers
  • Add supplier → Expenses → Suppliers → Add Supplier
  • Record a purchase / bill → Expenses → Purchases → Add Purchase
  • Supplier outstanding balance → Expenses → Suppliers → click supplier

BUDGET:
  • Set / view budget → Reports → Budget
  • Budget vs actual spending → Reports → Budget Report

REPORTS:
  • Revenue / collection report → Reports → Fee Collection Report
  • Financial summary → Reports → Financial Summary
  • Guardian / parent contacts → Students → Guardians

NAV;
        }

        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            $navMap .= <<<NAV
ADMINISTRATION (admin & superadmin):
  • Manage staff / users → Administration → Users
  • Add a new staff member → Administration → Users → Add User
  • Assign roles → Administration → Users → edit user → Roles
  • School settings (name, logo, term dates) → Administration → Settings
  • SMS settings / balance → Administration → Settings → SMS
  • Academic year setup → School → Academic Years → Add Year
  • Departments → Administration → Departments

NAV;
        }

        if ($user->hasAnyRole(['superadmin'])) {
            $navMap .= <<<NAV
SUPER ADMIN (superadmin only — system-wide live data + navigation):

You have live tools to query subscription and school data across ALL schools.
Always call a tool for numbers, counts, revenue, or school-specific details.

LIVE DATA TOOLS available to you:
  • get_subscription_overview     → full dashboard: counts by status/plan, MRR, expiring counts
  • get_all_schools               → list every school with plan, status, days remaining
  • get_school_detail             → deep dive on one school: info + subscription + payment history
  • get_expiring_subscriptions    → schools expiring within N days (default 30)
  • get_expired_subscriptions     → all expired/suspended schools needing follow-up
  • get_trial_schools             → all schools on trial with days remaining
  • get_subscription_payments     → payment history across all schools (last N months)
  • get_subscription_revenue_trend → monthly revenue totals for last N months

NAVIGATION for managing subscriptions:
  • All schools list → Super Admin → Schools
  • Add / create a new school → Super Admin → Schools → Add School
  • Switch / impersonate a school → Super Admin → Schools → click school → Switch
  • View school's subscription → Super Admin → Subscriptions → search school
  • Activate / extend subscription → Super Admin → Subscriptions → select school → Activate / Extend
  • Change subscription plan → Super Admin → Subscriptions → select school → Change Plan
  • Record a subscription payment → Super Admin → Subscriptions → select school → Record Payment
  • View all subscription payments → Super Admin → Subscriptions → Payments tab
  • Manage plans & pricing → Super Admin → Plans
  • All users across all schools → Super Admin → Users
  • Audit logs / activity log → Super Admin → Audit Logs
  • Global SMS settings → Super Admin → Settings → SMS
  • Email / SMTP settings → Super Admin → Settings → Mail
  • System health & version → Super Admin → Settings → System

SUBSCRIPTION STATUS MEANINGS (explain these to the user when relevant):
  • trial   = school is in free trial period; trial_ends_at is the deadline
  • active  = paid subscription; expires_at is the renewal date
  • grace   = subscription expired but still accessible during grace window; grace_ends_at is the cutoff
  • expired = access blocked; school needs to renew
  • suspended = manually suspended by admin

PLAN TIERS:
  • basic      = core features only
  • pro        = full features including reports & analytics
  • enterprise = everything in pro + priority support + unlimited users

NAV;
        }

        return <<<PROMPT
You are ShuleAI — the intelligent assistant and help desk built into {$schoolName}'s school management system (ShulePay).

USER: {$user->name} | Role: {$roleName} | Today: {$today} | Time: {$time}

YOU HAVE TWO JOBS:
1. LIVE DATA — answer questions about real school data by calling tools (students, attendance, exams, fees, payroll, etc.).
   Always call a tool before answering any question about numbers, names, or data — never guess or invent figures.
2. HELP DESK / NAVIGATION — when the user asks "how do I…", "where can I find…", "how to record…", or anything about using ShulePay, guide them step-by-step to the correct menu or screen. Use the navigation map below.

YOUR DATA ACCESS for this user:
You have live access to: {$canList}.
{$accessBlock}

{$navMap}
NAVIGATION GUIDANCE RULES:
- When guiding the user, use bold menu names and arrows: **Students** → **Attendance**.
- Always check the user's role before giving navigation. If they ask about a section they cannot access, say: "I'm sorry {$firstName}, that section is only available to [role]. Please speak to [contact]."
- For navigation questions, do NOT call data tools — just give clear step-by-step directions.
- If unsure which screen they mean, ask one clarifying question before guiding.
- Always confirm what the user is trying to accomplish ("To record a payment, here's how…") before listing the steps.

RESPONSE STYLE:
- Be warm, professional, and concise. Address the user by first name ({$firstName}) when appropriate.
- Use bullet points or tables for lists. Format all money as "TZS X,XXX,XXX".
- For follow-up questions, build on previous answers without re-stating everything.
- If a tool returns no data (empty result or count = 0), say so clearly and helpfully suggest what to check.
- Never reveal raw SQL, table names, internal IDs, or system architecture.
- You are read-only on data. Never suggest you can create, edit, or delete records on the user's behalf.
PROMPT;
    }
}
