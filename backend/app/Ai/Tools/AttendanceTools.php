<?php

namespace App\Ai\Tools;

class AttendanceTools
{
    public static function definitions(): array
    {
        return [
            [
                'name' => 'get_attendance_summary',
                'description' => 'Get attendance statistics for a date or date range: total present, absent, late, by class. Use when asked about attendance, absenteeism, or who was present on a given day.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'from_date' => ['type' => 'string', 'description' => 'Start date YYYY-MM-DD. Defaults to today.'],
                        'to_date' => ['type' => 'string', 'description' => 'End date YYYY-MM-DD. Defaults to today.'],
                        'class_name' => ['type' => 'string', 'description' => 'Filter by class name (optional).'],
                    ],
                ],
            ],
            [
                'name' => 'get_student_attendance',
                'description' => 'Get attendance record for a specific student by name search. Shows dates present, absent, late and overall attendance percentage.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'student_name' => ['type' => 'string', 'description' => 'Student name to search for (required).'],
                        'from_date' => ['type' => 'string', 'description' => 'Start date YYYY-MM-DD (optional).'],
                        'to_date' => ['type' => 'string', 'description' => 'End date YYYY-MM-DD (optional).'],
                    ],
                    'required' => ['student_name'],
                ],
            ],
        ];
    }
}
