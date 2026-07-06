<?php

namespace App\Concerns;

use App\Models\Country;

trait MergesScheduleContact
{
    protected function prepareForValidation(): void
    {
        $crewMembers = $this->input('crew_members');

        if (! is_array($crewMembers)) {
            return;
        }

        $countryIds = collect($crewMembers)
            ->pluck('country_id')
            ->filter()
            ->unique()
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $countries = Country::query()
            ->whereIn('id', $countryIds)
            ->get()
            ->keyBy('id');

        $merged = [];

        foreach ($crewMembers as $index => $member) {
            if (! is_array($member)) {
                $merged[$index] = $member;

                continue;
            }

            $countryId = isset($member['country_id']) ? (int) $member['country_id'] : null;
            $crewPhone = $member['crew_phone'] ?? null;
            $country = $countryId !== null ? $countries->get($countryId) : null;

            if ($country !== null && filled($crewPhone)) {
                $member['crew_contact'] = $country->dial_code.$crewPhone;
            }

            $merged[$index] = $member;
        }

        $this->merge(['crew_members' => $merged]);
    }
}
