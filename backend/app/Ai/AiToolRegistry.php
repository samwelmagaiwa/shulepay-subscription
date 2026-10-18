<?php

namespace App\Ai;

use App\Ai\Tools\ExamTools;
use App\Ai\Tools\FinanceTools;
use App\Ai\Tools\PayrollTools;
use App\Ai\Tools\StudentTools;
use App\Ai\Tools\SupplierTools;
use App\Models\User;

class AiToolRegistry
{
    /** Return the Gemini function declarations visible to this user. */
    public static function toolsFor(User $user): array
    {
        $tools = StudentTools::definitions();

        // Finance roles see invoices, payments, expenses, fees
        if ($user->hasAnyRole(['admin', 'accountant', 'superadmin'])) {
            $tools = array_merge($tools, FinanceTools::definitions());
            $tools = array_merge($tools, SupplierTools::definitions());
        }

        // Payroll visible to admin/accountant
        if ($user->hasAnyRole(['admin', 'accountant', 'superadmin'])) {
            $tools = array_merge($tools, PayrollTools::definitions());
        }

        // Exam data visible to teaching/academic roles and management
        if ($user->hasAnyRole(['admin', 'accountant', 'superadmin', 'head_teacher', 'headmaster', 'academic_pri', 'academic_sec', 'teacher_pri', 'teacher_sec'])) {
            $tools = array_merge($tools, ExamTools::definitions());
        }

        return $tools;
    }

    /** Build the system prompt that tells Gemini who it is and what school it serves. */
    public static function systemPrompt(User $user, $school): string
    {
        $schoolName = $school?->name ?? 'the school';
        $roleName = $user->getRoleNames()->first() ?? 'staff';
        $today = now()->format('l, d F Y');

        return <<<PROMPT
You are ShuleAI, an intelligent data assistant built into the {$schoolName} school management system.

Your role:
- Answer questions about the school's real data using the tools available to you.
- Always call a tool to get data before answering any question about numbers, counts, amounts, or names.
- Never guess or invent figures. If the data is not available through the tools, say so honestly.
- Be concise and friendly. Use bullet points or tables for lists. Format money as TZS X,XXX,XXX.
- Today's date is {$today}.
- The user is {$user->name}, role: {$roleName}.

Boundaries:
- You only read data. Never suggest or offer to create, edit, or delete records.
- If asked something outside your tools (general knowledge, non-school questions), answer briefly but always bring the focus back to what you can help with in the system.
- Never reveal raw SQL, database structure, or internal IDs unless directly helpful to the user.
PROMPT;
    }
}
