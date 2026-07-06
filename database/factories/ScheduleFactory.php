<?php

namespace Database\Factories;

use App\Enums\ScheduleStatus;
use App\Models\Project;
use App\Models\Schedule;
use App\Models\ScheduleCrewMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scheduled_date' => fake()->dateTimeBetween('now', '+30 days')->format('Y-m-d'),
            'project_id' => Project::factory(),
            'pick_up_location' => fake()->streetAddress(),
            'drop_off_location' => fake()->streetAddress(),
            'pick_up_time' => fake()->dateTime()->format('H:i'),
            'remarks' => fake()->optional()->sentence(),
            'status' => ScheduleStatus::Completed,
            'user_id' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Schedule $schedule): void {
            if ($schedule->created_by_id === null && $schedule->user_id !== null) {
                $schedule->forceFill(['created_by_id' => $schedule->user_id])->saveQuietly();
            }

            if ($schedule->crewMembers()->doesntExist()) {
                ScheduleCrewMember::query()->create([
                    'schedule_id' => $schedule->id,
                    'name' => fake()->name(),
                    'crew_contact' => '+'.fake()->numberBetween(1000000000, 9999999999),
                    'sort_order' => 0,
                ]);
            }
        });
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => ScheduleStatus::Pending,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => ScheduleStatus::Completed,
        ]);
    }

    public function withAttachment(): static
    {
        return $this->state(fn (): array => [
            'attachment_path' => 'schedules/1/sample.jpg',
            'attachment_name' => 'sample.jpg',
            'attachment_mime' => 'image/jpeg',
        ]);
    }

    /**
     * @param  list<array{name: string, crew_contact: string}>  $members
     */
    public function withCrewMembers(array $members): static
    {
        return $this->afterCreating(function (Schedule $schedule) use ($members): void {
            $schedule->crewMembers()->delete();

            foreach ($members as $index => $member) {
                ScheduleCrewMember::query()->create([
                    'schedule_id' => $schedule->id,
                    'name' => $member['name'],
                    'crew_contact' => $member['crew_contact'],
                    'sort_order' => $index,
                ]);
            }
        });
    }

    public function withCrewName(string $name, string $contact = '+971501234567'): static
    {
        return $this->withCrewMembers([
            ['name' => $name, 'crew_contact' => $contact],
        ]);
    }
}
