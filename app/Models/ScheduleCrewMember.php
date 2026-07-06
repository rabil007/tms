<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $schedule_id
 * @property string $name
 * @property string $crew_contact
 * @property int $sort_order
 * @property-read Schedule|null $schedule
 */
#[Fillable([
    'schedule_id',
    'name',
    'crew_contact',
    'sort_order',
])]
class ScheduleCrewMember extends Model
{
    /**
     * @return BelongsTo<Schedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
