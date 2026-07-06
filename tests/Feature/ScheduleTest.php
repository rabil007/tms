<?php

use App\Enums\ScheduleStatus;
use App\Models\Project;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('guests are redirected from schedules index', function () {
    $response = $this->get(route('schedules.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated users can visit schedules index', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('schedules.index'));

    $response->assertOk();
});

test('authenticated users can visit schedules create page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('schedules.create'));

    $response->assertOk();
});

test('authenticated users can visit schedule show page', function () {
    $user = User::factory()->create();
    $schedule = Schedule::factory()->create();

    $response = $this->actingAs($user)->get(route('schedules.show', $schedule));

    $response
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/schedules/show')
            ->has('schedule.created_at')
            ->has('schedule.crew_members', 1)
        );
});

test('authenticated users can visit schedule edit page', function () {
    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->create();

    $response = $this->actingAs($user)->get(route('schedules.edit', $schedule));

    $response->assertOk();
});

test('authenticated users can store a valid schedule', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['title' => 'NMDC']);

    $response = $this->actingAs($user)->post(route('schedules.store'), validSchedulePayload($project));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('schedules.index'));

    $schedule = Schedule::query()->whereHas('crewMembers', fn ($query) => $query->where('name', 'John Smith'))->firstOrFail();

    $this->assertDatabaseHas('schedules', [
        'id' => $schedule->id,
        'project_id' => $project->id,
        'pick_up_location' => 'Dubai Airport Terminal 1',
        'status' => ScheduleStatus::Pending->value,
        'user_id' => $user->id,
        'created_by_id' => $user->id,
    ]);

    $this->assertDatabaseHas('schedule_crew_members', [
        'schedule_id' => $schedule->id,
        'name' => 'John Smith',
        'crew_contact' => '+971501234567',
        'sort_order' => 0,
    ]);
});

test('authenticated users can store a schedule with multiple crew members', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $payload = validSchedulePayload($project);
    $payload['crew_members'][] = [
        'name' => 'Jane Doe',
        'country_id' => $payload['crew_members'][0]['country_id'],
        'crew_phone' => '509876543',
    ];

    $response = $this->actingAs($user)->post(route('schedules.store'), $payload);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('schedules.index'));

    $schedule = Schedule::query()->whereHas('crewMembers', fn ($query) => $query->where('name', 'Jane Doe'))->firstOrFail();

    expect($schedule->crewMembers)->toHaveCount(2);
    expect($schedule->crew_name)->toBe('John Smith, Jane Doe');
});

test('admin users store schedules as completed', function () {
    $admin = adminUser();
    $project = Project::factory()->create(['title' => 'NMDC']);

    $response = $this->actingAs($admin)->post(route('schedules.store'), validSchedulePayload($project));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('schedules.index'));

    $this->assertDatabaseHas('schedules', [
        'status' => ScheduleStatus::Completed->value,
        'user_id' => $admin->id,
        'created_by_id' => $admin->id,
    ]);
});

test('regular user updating a completed schedule is forbidden', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->completed()->withCrewName('Jane Doe')->create([
        'user_id' => $user->id,
    ]);

    $payload = validSchedulePayload($schedule->project);
    $payload['crew_members'][0]['name'] = 'Jane Smith';

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response->assertForbidden();

    expect($schedule->fresh()->crew_name)->toBe('Jane Doe')
        ->and($schedule->fresh()->status)->toBe(ScheduleStatus::Completed);
});

test('regular user updating a pending schedule keeps status pending', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->pending()->withCrewName('Jane Doe')->create([
        'user_id' => $user->id,
    ]);

    $payload = validSchedulePayload($schedule->project);
    $payload['crew_members'][0]['name'] = 'Jane Smith';

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response->assertRedirect(route('schedules.index'));

    expect($schedule->fresh()->status)->toBe(ScheduleStatus::Pending);
});

test('admin updating a schedule does not change status', function () {
    $admin = adminUser();
    $schedule = Schedule::factory()->pending()->withCrewName('Jane Doe')->create();

    $payload = validSchedulePayload($schedule->project);
    $payload['crew_members'][0]['name'] = 'Jane Smith';

    $response = $this->actingAs($admin)->put(route('schedules.update', $schedule), $payload);

    $response->assertRedirect(route('schedules.index'));

    expect($schedule->fresh())
        ->crew_name->toBe('Jane Smith')
        ->status->toBe(ScheduleStatus::Pending);
});

test('admin can approve a pending schedule', function () {
    $admin = adminUser();
    $schedule = Schedule::factory()->pending()->create();

    $response = $this->actingAs($admin)->post(route('schedules.approve', $schedule));

    $response->assertRedirect();

    expect($schedule->fresh()->status)->toBe(ScheduleStatus::Completed);
});

test('regular users cannot approve schedules', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->pending()->create();

    $response = $this->actingAs($user)->post(route('schedules.approve', $schedule));

    $response->assertForbidden();

    expect($schedule->fresh()->status)->toBe(ScheduleStatus::Pending);
});

test('approving an already completed schedule returns an error', function () {
    $admin = adminUser();
    $schedule = Schedule::factory()->completed()->create();

    $response = $this->actingAs($admin)->post(route('schedules.approve', $schedule));

    $response->assertStatus(422);

    expect($schedule->fresh()->status)->toBe(ScheduleStatus::Completed);
});

test('schedules index includes pending count', function () {
    $user = User::factory()->create();
    Schedule::factory()->pending()->count(2)->create();
    Schedule::factory()->completed()->create();

    $response = $this->actingAs($user)->get(route('schedules.index'));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->loadDeferredProps(fn ($reload) => $reload
            ->where('pendingCount', 2)));
});

test('schedules index can filter by pending status', function () {
    $user = User::factory()->create();
    $pending = Schedule::factory()->pending()->withCrewName('Pending Crew')->create();
    Schedule::factory()->completed()->withCrewName('Completed Crew')->create();

    $response = $this->actingAs($user)->get(route('schedules.index', ['status' => 'pending']));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.id', $pending->id));
});

test('store validation fails for missing fields', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->from(route('schedules.create'))->post(route('schedules.store'), []);

    $response
        ->assertSessionHasErrors([
            'crew_members',
            'scheduled_date',
            'project_id',
            'pick_up_location',
            'drop_off_location',
            'pick_up_time',
        ])
        ->assertRedirect(route('schedules.create'));
});

test('store validation fails for invalid phone', function () {
    $user = User::factory()->create();
    $payload = validSchedulePayload();
    $payload['crew_members'][0]['crew_phone'] = '12';

    $response = $this->actingAs($user)->from(route('schedules.create'))->post(route('schedules.store'), $payload);

    $response
        ->assertSessionHasErrors('crew_members.0.crew_phone')
        ->assertRedirect(route('schedules.create'));
});

test('store validation fails for invalid project', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->from(route('schedules.create'))->post(route('schedules.store'), [
        ...validSchedulePayload(),
        'project_id' => 99999,
    ]);

    $response
        ->assertSessionHasErrors('project_id')
        ->assertRedirect(route('schedules.create'));
});

test('authenticated users can update a schedule', function () {
    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->withCrewName('Jane Doe')->create();

    $payload = validSchedulePayload($schedule->project);
    $payload['crew_members'][0]['name'] = 'Jane Smith';

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('schedules.index'));

    expect($schedule->fresh()->crew_name)->toBe('Jane Smith');
});

test('authenticated users can update crew members on a schedule', function () {
    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->withCrewName('Jane Doe')->create();
    $payload = validSchedulePayload($schedule->project);
    $payload['crew_members'][0]['name'] = 'Jane Smith';
    $payload['crew_members'][] = [
        'name' => 'Alex Crew',
        'country_id' => $payload['crew_members'][0]['country_id'],
        'crew_phone' => '507654321',
    ];

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response->assertRedirect(route('schedules.index'));

    $schedule->refresh()->load('crewMembers');

    expect($schedule->crewMembers)->toHaveCount(2)
        ->and($schedule->crew_name)->toBe('Jane Smith, Alex Crew');
});

test('regular users cannot edit completed schedules', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->completed()->create();

    $response = $this->actingAs($user)->get(route('schedules.edit', $schedule));

    $response->assertForbidden();
});

test('regular users cannot update completed schedules', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->completed()->withCrewName('Jane Doe')->create();

    $payload = validSchedulePayload($schedule->project);
    $payload['crew_members'][0]['name'] = 'Jane Smith';

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response->assertForbidden();

    expect($schedule->fresh()->crew_name)->toBe('Jane Doe');
});

test('regular users cannot delete completed schedules', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->completed()->create();

    $response = $this->actingAs($user)->delete(route('schedules.destroy', $schedule));

    $response->assertForbidden();

    $this->assertDatabaseHas('schedules', ['id' => $schedule->id]);
});

test('regular users can still edit pending schedules', function () {
    $user = regularUser();
    $schedule = Schedule::factory()->pending()->create();

    $response = $this->actingAs($user)->get(route('schedules.edit', $schedule));

    $response->assertOk();
});

test('admins can edit completed schedules', function () {
    $admin = adminUser();
    $schedule = Schedule::factory()->completed()->create();

    $response = $this->actingAs($admin)->get(route('schedules.edit', $schedule));

    $response->assertOk();
});

test('authenticated users can delete a schedule', function () {
    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->create();
    $crewMemberId = $schedule->crewMembers()->first()->id;

    $response = $this->actingAs($user)->delete(route('schedules.destroy', $schedule));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('schedules.index'));

    $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
    $this->assertDatabaseMissing('schedule_crew_members', ['id' => $crewMemberId]);
});

test('schedules index loads without sort query param', function () {
    $user = User::factory()->create();
    Schedule::factory()->withCrewName('Alpha Crew')->create();

    $response = $this->actingAs($user)->get(route('schedules.index'));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.crew_name', 'Alpha Crew')
        ->has('schedules.data.0.crew_members', 1)
        ->has('schedules.data.0.created_at')
        ->has('schedules.data.0.created_by.name'));
});

test('schedules index defaults to newest created first', function () {
    $user = User::factory()->create();
    $older = Schedule::factory()->withCrewName('Older Crew')->create([
        'created_at' => now()->subDay(),
    ]);
    $latest = Schedule::factory()->withCrewName('Latest Crew')->create([
        'created_at' => now(),
    ]);

    $response = $this->actingAs($user)->get(route('schedules.index'));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 2)
        ->where('schedules.data.0.id', $latest->id)
        ->where('schedules.data.1.id', $older->id));
});

test('schedules index search returns matching crew name', function () {
    $user = User::factory()->create();
    $schedule = Schedule::factory()->withCrewName('Alpha Crew')->create();
    Schedule::factory()->withCrewName('Beta Crew')->create();

    $response = $this->actingAs($user)->get(route('schedules.index', ['q' => 'Alpha']));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.id', $schedule->id));
});

test('schedules index search returns matching project title', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['title' => 'CREWING']);
    $schedule = Schedule::factory()->create(['project_id' => $project->id]);
    Schedule::factory()->create();

    $response = $this->actingAs($user)->get(route('schedules.index', ['q' => 'CREWING']));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.id', $schedule->id));
});

test('schedules index can filter by project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['title' => 'AMC']);
    $otherProject = Project::factory()->create(['title' => 'NMDC']);
    $schedule = Schedule::factory()->create(['project_id' => $project->id]);
    Schedule::factory()->create(['project_id' => $otherProject->id]);

    $response = $this->actingAs($user)->get(route('schedules.index', ['project_id' => $project->id]));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.id', $schedule->id));
});

test('schedules index includes total and today counts', function () {
    $user = User::factory()->create();
    Schedule::factory()->create(['scheduled_date' => today()->toDateString()]);
    Schedule::factory()->create(['scheduled_date' => today()->addDay()->toDateString()]);

    $response = $this->actingAs($user)->get(route('schedules.index'));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->where('todayDate', today()->toDateString())
        ->loadDeferredProps(fn ($reload) => $reload
            ->where('totalCount', 2)
            ->where('todayCount', 1)));
});

test('schedules index can filter to today only', function () {
    $user = User::factory()->create();
    $today = today()->toDateString();
    $todaySchedule = Schedule::factory()->create(['scheduled_date' => $today]);
    Schedule::factory()->create(['scheduled_date' => today()->addDay()->toDateString()]);

    $response = $this->actingAs($user)->get(route('schedules.index', [
        'date_from' => $today,
        'date_to' => $today,
    ]));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.id', $todaySchedule->id)
        ->loadDeferredProps(fn ($reload) => $reload
            ->where('totalCount', 2)
            ->where('todayCount', 1)));
});

test('schedules index can filter by date range', function () {
    $user = User::factory()->create();
    $inRange = Schedule::factory()->create(['scheduled_date' => '2026-07-10']);
    Schedule::factory()->create(['scheduled_date' => '2026-06-01']);

    $response = $this->actingAs($user)->get(route('schedules.index', [
        'date_from' => '2026-07-01',
        'date_to' => '2026-07-31',
    ]));

    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('admin/schedules/index')
        ->has('schedules.data', 1)
        ->where('schedules.data.0.id', $inRange->id));
});

test('authenticated users can create a schedule with an image attachment', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $payload = validSchedulePayload();
    $payload['attachment'] = UploadedFile::fake()->image('crew-photo.jpg');

    $response = $this->actingAs($user)->post(route('schedules.store'), $payload);

    $response->assertRedirect(route('schedules.index'));

    $schedule = Schedule::query()->whereHas('crewMembers', fn ($query) => $query->where('name', 'John Smith'))->firstOrFail();

    expect($schedule->attachment_path)->not->toBeNull();
    expect($schedule->attachment_name)->toBe('crew-photo.jpg');
    expect($schedule->attachment_mime)->toStartWith('image/');
    expect($schedule->has_attachment)->toBeTrue();
    Storage::disk('public')->assertExists($schedule->attachment_path);

    $showResponse = $this->actingAs($user)->get(route('schedules.show', $schedule));

    $showResponse->assertOk();
    $showResponse->assertInertia(fn ($page) => $page
        ->component('admin/schedules/show')
        ->where('schedule.has_attachment', true)
        ->where('schedule.attachment_name', 'crew-photo.jpg'));
});

test('authenticated users can create a schedule without an attachment', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('schedules.store'), validSchedulePayload());

    $response->assertRedirect(route('schedules.index'));

    $schedule = Schedule::query()->whereHas('crewMembers', fn ($query) => $query->where('name', 'John Smith'))->firstOrFail();

    expect($schedule->attachment_path)->toBeNull();
    expect($schedule->has_attachment)->toBeFalse();
    Storage::disk('public')->assertDirectoryEmpty('schedules');
});

test('authenticated users can replace a schedule attachment', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->create();
    $originalPath = UploadedFile::fake()->image('original.jpg')->store("schedules/{$schedule->id}", 'public');

    $schedule->update([
        'attachment_path' => $originalPath,
        'attachment_name' => 'original.jpg',
        'attachment_mime' => 'image/jpeg',
    ]);

    $payload = validSchedulePayload($schedule->project);
    $payload['attachment'] = UploadedFile::fake()->image('replacement.jpg');

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response->assertRedirect(route('schedules.index'));

    $schedule->refresh();

    expect($schedule->attachment_name)->toBe('replacement.jpg');
    Storage::disk('public')->assertMissing($originalPath);
    Storage::disk('public')->assertExists($schedule->attachment_path);
});

test('authenticated users can remove a schedule attachment', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->create();
    $path = UploadedFile::fake()->image('remove-me.jpg')->store("schedules/{$schedule->id}", 'public');

    $schedule->update([
        'attachment_path' => $path,
        'attachment_name' => 'remove-me.jpg',
        'attachment_mime' => 'image/jpeg',
    ]);

    $payload = validSchedulePayload($schedule->project);
    $payload['remove_attachment'] = true;

    $response = $this->actingAs($user)->put(route('schedules.update', $schedule), $payload);

    $response->assertRedirect(route('schedules.index'));

    $schedule->refresh();

    expect($schedule->attachment_path)->toBeNull();
    expect($schedule->attachment_name)->toBeNull();
    expect($schedule->attachment_mime)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('schedule attachment validation rejects invalid file types', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $payload = validSchedulePayload();
    $payload['attachment'] = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

    $response = $this->actingAs($user)->post(route('schedules.store'), $payload);

    $response->assertSessionHasErrors('attachment');
});

test('deleting a schedule removes its attachment from storage', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $schedule = Schedule::factory()->pending()->create();
    $path = UploadedFile::fake()->image('delete-with-schedule.jpg')->store("schedules/{$schedule->id}", 'public');

    $schedule->update([
        'attachment_path' => $path,
        'attachment_name' => 'delete-with-schedule.jpg',
        'attachment_mime' => 'image/jpeg',
    ]);

    $response = $this->actingAs($user)->delete(route('schedules.destroy', $schedule));

    $response->assertRedirect(route('schedules.index'));
    Storage::disk('public')->assertMissing($path);
    expect(Schedule::query()->find($schedule->id))->toBeNull();
});

test('guests are redirected from schedules export', function () {
    $response = $this->get(route('schedules.export'));

    $response->assertRedirect(route('login'));
});

test('admin users can export schedules as csv', function () {
    $admin = adminUser();
    Schedule::factory()->withCrewName('Alpha Crew')->create([
        'scheduled_date' => '2026-07-15',
        'pick_up_time' => '14:30:00',
        'pick_up_location' => 'Dubai Airport',
    ]);

    $response = $this->actingAs($admin)->get(route('schedules.export'));

    $response
        ->assertOk()
        ->assertDownload()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $content = $response->streamedContent();

    expect($content)->toContain('Crew Name')
        ->and($content)->toContain('Destination From')
        ->and($content)->toContain('Charge (DARB and SALIK)')
        ->and($content)->toContain('Alpha Crew')
        ->and($content)->toContain('Dubai Airport')
        ->and($content)->toContain('15-07-2026')
        ->and($content)->toContain('02:30 PM');
});

test('regular users cannot export schedules as csv', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('schedules.export'));

    $response->assertForbidden();
});

test('schedules export respects active filters', function () {
    $admin = adminUser();
    Schedule::factory()->withCrewName('Alpha Crew')->create(['scheduled_date' => '2026-07-10']);
    Schedule::factory()->withCrewName('Beta Crew')->create(['scheduled_date' => '2026-06-01']);

    $response = $this->actingAs($admin)->get(route('schedules.export', [
        'q' => 'Alpha',
    ]));

    $response->assertOk();

    $content = $response->streamedContent();

    expect($content)->toContain('Alpha Crew')
        ->and($content)->not->toContain('Beta Crew');
});

test('schedules export splits multiple crew members into separate rows', function () {
    $admin = adminUser();
    Schedule::factory()->withCrewMembers([
        ['name' => 'John Smith', 'crew_contact' => '+971501234567'],
        ['name' => 'Jane Doe', 'crew_contact' => '+971509876543'],
    ])->create([
        'scheduled_date' => '2026-07-15',
        'pick_up_location' => 'Dubai Airport',
        'drop_off_location' => 'Abu Dhabi Port',
    ]);

    $response = $this->actingAs($admin)->get(route('schedules.export'));

    $content = $response->streamedContent();

    expect($content)->toContain('John Smith')
        ->and($content)->toContain('Jane Doe')
        ->and($content)->not->toContain('John Smith; Jane Doe');

    $lines = array_filter(explode("\n", trim($content)));
    expect($lines)->toHaveCount(3);
});

test('schedules export orders data chronologically with oldest on top', function () {
    $admin = adminUser();
    Schedule::factory()->withCrewName('Newest Crew')->create([
        'scheduled_date' => '2026-07-25',
        'pick_up_time' => '10:00:00',
    ]);
    Schedule::factory()->withCrewName('Oldest Morning Crew')->create([
        'scheduled_date' => '2026-07-05',
        'pick_up_time' => '08:00:00',
    ]);
    Schedule::factory()->withCrewName('Oldest Evening Crew')->create([
        'scheduled_date' => '2026-07-05',
        'pick_up_time' => '18:00:00',
    ]);

    $response = $this->actingAs($admin)->get(route('schedules.export'));

    $content = $response->streamedContent();

    expect(strpos($content, 'Oldest Morning Crew'))->toBeLessThan(strpos($content, 'Oldest Evening Crew'))
        ->and(strpos($content, 'Oldest Evening Crew'))->toBeLessThan(strpos($content, 'Newest Crew'));
});
