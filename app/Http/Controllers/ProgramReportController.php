<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProgramReportController extends Controller
{
    public function summary(Request $request)
    {
        return response()->json($this->reportData($this->validatedFilters($request)));
    }

    public function exportCsv(Request $request)
    {
        $report = $this->reportData($this->validatedFilters($request));
        $filename = 'paglaum-program-report_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Paglaum Program Report']);
            fputcsv($output, ['Applications submitted from', $report['filters']['from'] ?? 'All dates', 'to', $report['filters']['to'] ?? 'All dates']);
            fputcsv($output, ['Releases recorded from', $report['filters']['from'] ?? 'All dates', 'to', $report['filters']['to'] ?? 'All dates']);
            fputcsv($output, ['Generated at', $report['generated_at']]);
            fputcsv($output, []);
            fputcsv($output, ['Section', 'Program', 'Applications', 'Pending', 'Approved', 'Ready for Release', 'Rejected', 'Released status', 'Releases in date range', 'Amount released (PHP)']);

            foreach ($report['programs'] as $program) {
                fputcsv($output, [
                    $program['section'], $this->safeCsvCell($program['program']), $program['total'],
                    $program['statuses']['Pending'] ?? 0, $program['statuses']['Approved'] ?? 0,
                    $program['statuses']['Ready for Release'] ?? 0, $program['statuses']['Rejected'] ?? 0,
                    $program['statuses']['Released'] ?? 0, $program['releases'], number_format($program['released_amount'], 2, '.', ''),
                ]);
            }

            fputcsv($output, [
                'All programs', 'TOTAL', $report['totals']['applications'], $report['totals']['pending'],
                $report['totals']['approved'], $report['totals']['readyForRelease'], $report['totals']['rejected'],
                $report['totals']['released'], $report['totals']['releasesInPeriod'], number_format($report['totals']['releasedAmount'], 2, '.', ''),
            ]);
            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
    }

    private function reportData(array $filters): array
    {
        $tables = [
            'student' => ['table' => 'student_applications', 'section' => 'Student assistance', 'program_sql' => "COALESCE(NULLIF(program, ''), 'Unspecified')", 'group_columns' => ['program']],
            'beneficiary' => ['table' => 'beneficiary_applications', 'section' => 'Beneficiary assistance', 'program_sql' => "COALESCE(NULLIF(program, ''), 'Unspecified')", 'group_columns' => ['program']],
            'livelihood' => ['table' => 'livelihood_applications', 'section' => 'Livelihood', 'program_sql' => "COALESCE(NULLIF(program, ''), NULLIF(project_name, ''), 'Unspecified')", 'group_columns' => ['program', 'project_name']],
        ];
        $applicationCounts = [];
        $programs = [];
        $releasedAmount = 0.0;
        $releasesInPeriod = 0;
        $pendingOverSevenDays = 0;

        foreach ($tables as $type => $definition) {
            $table = $definition['table'];
            $query = DB::table($table);
            if (! empty($filters['from'])) $query->whereDate('submitted_at', '>=', $filters['from']);
            if (! empty($filters['to'])) $query->whereDate('submitted_at', '<=', $filters['to']);

            $counts = ['total' => (clone $query)->count(), 'pending' => 0, 'approved' => 0, 'ready_for_release' => 0, 'released' => 0, 'rejected' => 0];
            $grouped = (clone $query)
                ->selectRaw($definition['program_sql'] . ' as program_name, status, COUNT(*) as total');
            foreach ($definition['group_columns'] as $column) $grouped->groupBy($column);
            $grouped
                ->groupBy('status');
            $grouped = $grouped->get();
            foreach ($grouped as $row) {
                $status = (string) $row->status;
                $programName = (string) $row->program_name;
                $key = $type . '|' . $programName;
                $programs[$key] ??= [
                    'section' => $definition['section'], 'program' => $programName, 'total' => 0,
                    'statuses' => [], 'releases' => 0, 'released_amount' => 0.0,
                ];
                $amount = (int) $row->total;
                $programs[$key]['total'] += $amount;
                $programs[$key]['statuses'][$status] = ($programs[$key]['statuses'][$status] ?? 0) + $amount;
                $statusKey = match ($status) {
                    'Pending' => 'pending', 'Approved' => 'approved', 'Ready for Release' => 'ready_for_release',
                    'Released' => 'released', 'Rejected' => 'rejected', default => null,
                };
                if ($statusKey !== null) $counts[$statusKey] += $amount;
            }

            $releaseQuery = DB::table($table)->where('status', 'Released')->whereNotNull('release_date');
            if (! empty($filters['from'])) $releaseQuery->whereDate('release_date', '>=', $filters['from']);
            if (! empty($filters['to'])) $releaseQuery->whereDate('release_date', '<=', $filters['to']);
            $releaseRows = (clone $releaseQuery)
                ->selectRaw($definition['program_sql'] . ' as program_name, COUNT(*) as total, COALESCE(SUM(release_amount), 0) as amount');
            foreach ($definition['group_columns'] as $column) $releaseRows->groupBy($column);
            $releaseRows = $releaseRows->get();
            foreach ($releaseRows as $row) {
                $programName = (string) $row->program_name;
                $key = $type . '|' . $programName;
                $programs[$key] ??= [
                    'section' => $definition['section'], 'program' => $programName, 'total' => 0,
                    'statuses' => [], 'releases' => 0, 'released_amount' => 0.0,
                ];
                $programs[$key]['releases'] = (int) $row->total;
                $programs[$key]['released_amount'] = (float) $row->amount;
                $releasesInPeriod += (int) $row->total;
                $releasedAmount += (float) $row->amount;
            }

            $oldPending = DB::table($table)->where('status', 'Pending')->whereDate('submitted_at', '<', now()->subDays(7));
            if (! empty($filters['from'])) $oldPending->whereDate('submitted_at', '>=', $filters['from']);
            if (! empty($filters['to'])) $oldPending->whereDate('submitted_at', '<=', $filters['to']);
            $pendingOverSevenDays += $oldPending->count();
            $applicationCounts[$type] = $counts;
        }

        $activityQuery = function (string $type) use ($filters) {
            $query = DB::table('program_records')->where('type', $type);
            if (! empty($filters['from'])) $query->whereDate('data->date', '>=', $filters['from']);
            if (! empty($filters['to'])) $query->whereDate('data->date', '<=', $filters['to']);
            return $query;
        };
        $attendance = $activityQuery('attendance');
        $training = $activityQuery('training');
        $totals = [
            'applications' => array_sum(array_column($applicationCounts, 'total')),
            'pending' => array_sum(array_column($applicationCounts, 'pending')),
            'approved' => array_sum(array_column($applicationCounts, 'approved')),
            'readyForRelease' => array_sum(array_column($applicationCounts, 'ready_for_release')),
            'released' => array_sum(array_column($applicationCounts, 'released')),
            'rejected' => array_sum(array_column($applicationCounts, 'rejected')),
            'pendingOverSevenDays' => $pendingOverSevenDays,
            'releasesInPeriod' => $releasesInPeriod,
            'releasedAmount' => round($releasedAmount, 2),
            'livelihoodParticipants' => $applicationCounts['livelihood']['total'],
            'attendance' => (clone $attendance)->count(),
            'present' => (clone $attendance)->whereIn('status', ['Attended', 'Present'])->count(),
            'absent' => (clone $attendance)->where('status', 'Absent')->count(),
            'trainings' => (clone $training)->count(),
        ];

        return [
            'filters' => ['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null],
            'applications' => $applicationCounts,
            'programs' => array_values($programs),
            'totals' => $totals,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[\s]*[=+@-]/u', $value) ? "'" . $value : $value;
    }
}
