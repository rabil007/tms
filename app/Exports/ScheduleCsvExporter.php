<?php

namespace App\Exports;

use App\Models\Schedule;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScheduleCsvExporter
{
    /**
     * @param  Builder<Schedule>  $query
     */
    public function download(Builder $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fprintf($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'ID',
                'Crew Count',
                'Crew Names',
                'Crew Contacts',
                'Date',
                'Pick Up Time',
                'Project',
                'Pick Up Location',
                'Drop Off Location',
                'Status',
                'Remarks',
                'Created By',
                'Created At',
            ]);

            $query
                ->with(['project:id,title', 'createdBy:id,name', 'crewMembers'])
                ->cursor()
                ->each(function (Schedule $schedule) use ($handle): void {
                    fputcsv($handle, $this->row($schedule));
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return list<int|string|null>
     */
    private function row(Schedule $schedule): array
    {
        $crewMembers = $schedule->crewMembers;

        $pickUpTime = $schedule->pick_up_time;

        return [
            $schedule->id,
            $crewMembers->count(),
            $crewMembers->pluck('name')->join('; '),
            $crewMembers->pluck('crew_contact')->join('; '),
            $schedule->scheduled_date->format('Y-m-d'),
            $pickUpTime instanceof \DateTimeInterface
                ? $pickUpTime->format('H:i')
                : substr((string) $pickUpTime, 0, 5),
            $schedule->project?->title,
            $schedule->pick_up_location,
            $schedule->drop_off_location,
            $schedule->status->value,
            $schedule->remarks,
            $schedule->createdBy?->name,
            $schedule->created_at?->format('Y-m-d H:i'),
        ];
    }
}
