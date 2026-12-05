<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class ApplicationDuplicate
{
    public static function period(string $type, array $data): string
    {
        $period = trim((string) ($data['Assistance period'] ?? ''));
        if ($period === '' && $type === 'student') $period = trim((string) ($data['School year'] ?? ''));

        return $period !== '' ? $period : 'Not specified';
    }

    public static function applyPeriod(array &$data, string $type): string
    {
        $period = self::period($type, $data);
        $data['Assistance period'] = $period;

        return $period;
    }

    public static function query(string $model, string $type, string $name, array $data, string $period): Builder
    {
        return $model::query()
            ->where('full_name', $name)
            ->where('assistance_period', $period)
            ->when(in_array($type, ['student', 'beneficiary'], true), fn (Builder $query) => $query
                ->whereDate('birth_date', $data['Birth date'])
                ->where('program', $data['Assistance program'] ?? $data['Support requested'] ?? $data['Requested support'] ?? null))
            ->when($type === 'livelihood', fn (Builder $query) => $query
                ->where('project_name', $data['Business / project name'])
                ->where('program', $data['Support requested'] ?? null));
    }
}
