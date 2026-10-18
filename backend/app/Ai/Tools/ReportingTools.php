<?php

namespace App\Ai\Tools;

class ReportingTools
{
    public static function definitions(): array
    {
        return [
            [
                'name' => 'get_revenue_trend',
                'description' => 'Show monthly fee collection totals for the last N months. Use when asked about revenue trends, monthly income, collection performance over time, or how collections compare month to month.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'months' => ['type' => 'integer', 'description' => 'How many months back to show. Default: 6.'],
                    ],
                ],
            ],
            [
                'name' => 'get_budget_summary',
                'description' => 'Show budget vs actual spending for the current or a specific academic year. Use when asked about the budget, planned vs actual expenses, or budget performance.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'academic_year_id' => ['type' => 'integer', 'description' => 'Academic year ID (optional, defaults to current year).'],
                    ],
                ],
            ],
            [
                'name' => 'get_discount_summary',
                'description' => 'Show discounts applied to student fees: total amount discounted, count of students with discounts. Use when asked about waivers, concessions, discounts, or fee reductions.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'academic_year_id' => ['type' => 'integer', 'description' => 'Filter by academic year (optional).'],
                    ],
                ],
            ],
            [
                'name' => 'get_refund_summary',
                'description' => 'Show refunds issued to students: total amount refunded, count of refunds. Use when asked about refunds, money returned, or overpayments.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'from_date' => ['type' => 'string', 'description' => 'Start date YYYY-MM-DD (optional).'],
                        'to_date' => ['type' => 'string', 'description' => 'End date YYYY-MM-DD (optional).'],
                    ],
                ],
            ],
            [
                'name' => 'get_student_financial_summary',
                'description' => 'Get financial summary for a specific student: total invoiced, total paid, outstanding balance, and list of invoices. Use when asked how much a student owes, their payment history, or fee status.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'student_name' => ['type' => 'string', 'description' => 'Student full name or partial name to search (required).'],
                    ],
                    'required' => ['student_name'],
                ],
            ],
            [
                'name' => 'get_guardian_list',
                'description' => 'List guardians/parents of students with their contact information. Use when asked about parents, guardians, or emergency contacts.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'student_name' => ['type' => 'string', 'description' => 'Filter by student name (optional).'],
                        'limit' => ['type' => 'integer', 'description' => 'Max results. Default: 15.'],
                    ],
                ],
            ],
        ];
    }
}
