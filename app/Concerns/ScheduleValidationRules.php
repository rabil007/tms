<?php

namespace App\Concerns;

trait ScheduleValidationRules
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function scheduleRules(): array
    {
        return [
            'crew_members' => ['required', 'array', 'min:1', 'max:20'],
            'crew_members.*.name' => ['required', 'string', 'max:255'],
            'crew_members.*.country_id' => ['required', 'integer', 'exists:countries,id'],
            'crew_members.*.crew_phone' => ['required', 'string', 'regex:/^\d{6,12}$/'],
            'crew_members.*.crew_contact' => ['required', 'string', 'max:20', 'regex:/^\+?\d{7,15}$/'],
            'scheduled_date' => ['required', 'date'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'pick_up_location' => ['required', 'string', 'max:255'],
            'drop_off_location' => ['required', 'string', 'max:255'],
            'pick_up_time' => ['required', 'date_format:H:i'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'remove_attachment' => ['sometimes', 'boolean'],
        ];
    }
}
