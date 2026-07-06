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
                'Date',
                'Crew Name',
                'Project',
                'Destination From',
                'Destination To',
                'Time',
                'Remarks',
                'Charge (Waiting Charge)',
                'Charge (DARB and SALIK)',
                'Charge (Parking)',
                'Amount',
            ]);

            $query
                ->with(['project:id,title', 'crewMembers'])
                ->cursor()
                ->each(function (Schedule $schedule) use ($handle): void {
                    foreach ($this->rows($schedule) as $row) {
                        fputcsv($handle, $row);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return list<list<string|null>>
     */
    private function rows(Schedule $schedule): array
    {
        $crewMembers = $schedule->crewMembers;

        if ($crewMembers->isEmpty()) {
            return [
                [
                    $schedule->scheduled_date->format('d-m-Y'),
                    null,
                    $schedule->project?->title,
                    $schedule->pick_up_location,
                    $schedule->drop_off_location,
                    $schedule->pick_up_time->format('h:i A'),
                    $schedule->remarks,
                    null,
                    null,
                    null,
                    null,
                ],
            ];
        }

        $rows = [];

        foreach ($crewMembers as $crewMember) {
            $rows[] = [
                $schedule->scheduled_date->format('d-m-Y'),
                $crewMember->name,
                $schedule->project?->title,
                $schedule->pick_up_location,
                $schedule->drop_off_location,
                $schedule->pick_up_time->format('h:i A'),
                $schedule->remarks,
                null,
                null,
                null,
                null,
            ];
        }

        return $rows;
    }
}
