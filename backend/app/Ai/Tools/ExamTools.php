<?php

namespace App\Ai\Tools;

class ExamTools
{
    public static function definitions(): array
    {
        return [
            [
                'name' => 'get_exam_list',
                'description' => 'List exams that have been created: name, class, status (draft/open/closed/published), date. Use when asked about what exams exist, upcoming exams, or exam status.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['draft', 'open', 'closed', 'published', 'all'], 'description' => 'Filter by exam status. Default: all.'],
                        'class_name' => ['type' => 'string', 'description' => 'Filter by class name (optional).'],
                        'limit' => ['type' => 'integer', 'description' => 'Max results. Default: 10.'],
                    ],
                ],
            ],
            [
                'name' => 'get_exam_results_summary',
                'description' => 'Get a summary of exam results for a specific exam: average score, highest/lowest score, pass rate, grade distribution. Use when asked how students performed in an exam.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'exam_id' => ['type' => 'integer', 'description' => 'The exam ID to get results for (required).'],
                        'class_name' => ['type' => 'string', 'description' => 'Filter by class name (optional).'],
                    ],
                    'required' => ['exam_id'],
                ],
            ],
            [
                'name' => 'get_top_students',
                'description' => 'List top-performing students in a given exam by score. Use when asked about best students, top scorers, or exam ranking.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'exam_id' => ['type' => 'integer', 'description' => 'The exam ID (required).'],
                        'limit' => ['type' => 'integer', 'description' => 'How many top students to return. Default: 10.'],
                    ],
                    'required' => ['exam_id'],
                ],
            ],
            [
                'name' => 'get_subject_averages',
                'description' => 'Get average scores per subject for an exam. Use when asked which subject students did best or worst in, or subject performance comparison.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'exam_id' => ['type' => 'integer', 'description' => 'The exam ID (required).'],
                        'class_name' => ['type' => 'string', 'description' => 'Filter by class name (optional).'],
                    ],
                    'required' => ['exam_id'],
                ],
            ],
        ];
    }
}
