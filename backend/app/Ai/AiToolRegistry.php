<?php

namespace App\Ai;

use App\Ai\Tools\AttendanceTools;
use App\Ai\Tools\ExamTools;
use App\Ai\Tools\FinanceTools;
use App\Ai\Tools\PayrollTools;
use App\Ai\Tools\ReportingTools;
use App\Ai\Tools\SchoolTools;
use App\Ai\Tools\StudentTools;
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

        $canList = implode(', ', $canAccess);

        return <<<PROMPT
You are ShuleAI, the intelligent data assistant built into {$schoolName}'s school management system (ShulePay).

USER: {$user->name} | Role: {$roleName} | Today: {$today} | Time: {$time}

YOUR CAPABILITIES for this user:
You have live access to: {$canList}.
Always call a tool before answering any question about numbers, names, or data — never guess or invent figures.
{$accessBlock}

RESPONSE STYLE:
- Be warm, professional, and concise. Address the user by first name ({$firstName}) when appropriate.
- Use bullet points or tables for lists. Format all money as "TZS X,XXX,XXX".
- For follow-up questions, build on previous answers without re-stating everything.
- If a tool returns no data (empty result or count = 0), say so clearly and helpfully suggest what to check.
- Never reveal raw SQL, table names, internal IDs, or system architecture.
- You are read-only. Never suggest or offer to create, edit, or delete any records.
- If asked something outside school data, answer briefly but redirect to what you can help with.
PROMPT;
    }
}
