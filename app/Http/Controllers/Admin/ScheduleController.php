<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ScheduleStatus;
use App\Exports\ScheduleCsvExporter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreScheduleRequest;
use App\Http\Requests\Admin\UpdateScheduleRequest;
use App\Models\Country;
use App\Models\Project;
use App\Models\Schedule;
use App\Models\ScheduleCrewMember;
use App\Services\ScheduleAdminNotifier;
use App\Services\ScheduleUserNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ScheduleController extends Controller
{
    /**
     * @var list<string>
     */
    private const SORTABLE_COLUMNS = [
        'crew_name',
        'scheduled_date',
        'pick_up_time',
        'pick_up_location',
        'drop_off_location',
        'created_at',
        'status',
    ];

    /**
     * @var list<string>
     */
    private const SEARCHABLE_COLUMNS = [
        'pick_up_location',
        'drop_off_location',
        'remarks',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $sort = in_array($request->input('sort'), self::SORTABLE_COLUMNS, true)
            ? $request->input('sort')
            : 'created_at';

        $dir = $this->sortDirection($request);

        $schedules = $this->filteredSchedulesQuery($request, $sort, $dir)
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        $filters = array_filter(
            $request->only(['q', 'sort', 'dir', 'per_page', 'project_id', 'date_from', 'date_to', 'status']),
            fn (mixed $value): bool => $value !== null && $value !== '',
        );

        return Inertia::render('admin/schedules/index', [
            'schedules' => $schedules,
            'filters' => (object) $filters,
            'projects' => Inertia::defer(fn (): array => $this->projectOptions()),
            'totalCount' => Inertia::defer(fn (): int => Schedule::query()->count()),
            'todayCount' => Inertia::defer(fn (): int => Schedule::query()->whereDate('scheduled_date', today())->count()),
            'pendingCount' => Inertia::defer(fn (): int => Schedule::query()->where('status', ScheduleStatus::Pending)->count()),
            'todayDate' => today()->toDateString(),
        ]);
    }

    /**
     * Export filtered schedules as an Excel-compatible CSV file.
     */
    public function export(Request $request, ScheduleCsvExporter $exporter): StreamedResponse
    {
        $sort = in_array($request->input('sort'), self::SORTABLE_COLUMNS, true)
            ? $request->input('sort')
            : 'created_at';

        $dir = $this->sortDirection($request);

        $filename = 'schedules-'.now()->format('Y-m-d-His').'.csv';

        return $exporter->download(
            $this->filteredSchedulesQuery($request, $sort, $dir),
            $filename,
        );
    }

    /**
     * @param  'asc'|'desc'  $dir
     * @return Builder<Schedule>
     */
    private function filteredSchedulesQuery(Request $request, string $sort, string $dir): Builder
    {
        return Schedule::query()
            ->with(['project', 'createdBy:id,name', 'crewMembers'])
            ->when($request->q, function ($query) use ($request): void {
                $search = '%'.$request->q.'%';

                $query->where(function ($query) use ($search): void {
                    foreach (self::SEARCHABLE_COLUMNS as $index => $column) {
                        if ($index === 0) {
                            $query->where($column, 'like', $search);
                        } else {
                            $query->orWhere($column, 'like', $search);
                        }
                    }

                    $query->orWhereHas('crewMembers', function ($query) use ($search): void {
                        $query->where('name', 'like', $search)
                            ->orWhere('crew_contact', 'like', $search);
                    });

                    $query->orWhereHas('project', function ($query) use ($search): void {
                        $query->where('title', 'like', $search);
                    });
                });
            })
            ->when($request->filled('project_id'), function ($query) use ($request): void {
                $query->where('project_id', $request->integer('project_id'));
            })
            ->when($request->filled('date_from'), function ($query) use ($request): void {
                $query->whereDate('scheduled_date', '>=', $request->date('date_from'));
            })
            ->when($request->filled('date_to'), function ($query) use ($request): void {
                $query->whereDate('scheduled_date', '<=', $request->date('date_to'));
            })
            ->when(
                in_array($request->input('status'), [ScheduleStatus::Pending->value, ScheduleStatus::Completed->value], true),
                fn ($query) => $query->where('status', $request->input('status')),
            )
            ->when(
                $sort === 'crew_name',
                function ($query) use ($dir): void {
                    $query->orderBy(
                        ScheduleCrewMember::query()
                            ->select('name')
                            ->whereColumn('schedule_crew_members.schedule_id', 'schedules.id')
                            ->orderBy('sort_order')
                            ->limit(1),
                        $dir,
                    );
                },
                fn ($query) => $query->orderBy($sort, $dir),
            );
    }

    /**
     * @return 'asc'|'desc'
     */
    private function sortDirection(Request $request): string
    {
        return $request->input('dir', 'desc') === 'asc' ? 'asc' : 'desc';
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('admin/schedules/create', [
            'projects' => $this->projectOptions(),
            'countries' => $this->countryOptions(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreScheduleRequest $request, ScheduleAdminNotifier $notifier): RedirectResponse
    {
        $schedule = DB::transaction(function () use ($request): Schedule {
            $schedule = Schedule::query()->create([
                ...$this->validatedScheduleAttributes($request),
                'user_id' => $request->user()->id,
                'created_by_id' => $request->user()->id,
                'status' => $request->user()->isAdmin()
                    ? ScheduleStatus::Completed
                    : ScheduleStatus::Pending,
            ]);

            $this->syncCrewMembers($request, $schedule);

            return $schedule;
        });

        $this->storeScheduleAttachment($request, $schedule);

        $notifier->notify($schedule, $request->user(), 'created');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Schedule created.')]);

        return to_route('schedules.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(Schedule $schedule): Response
    {
        $schedule->load(['project', 'createdBy:id,name', 'crewMembers']);

        return Inertia::render('admin/schedules/show', [
            'schedule' => $schedule,
        ]);
    }

    /**
     * Ensure non-admin users cannot modify completed schedules.
     */
    private function ensureUserCanModifySchedule(Request $request, Schedule $schedule): void
    {
        if ($request->user()->isAdmin()) {
            return;
        }

        if ($schedule->status === ScheduleStatus::Completed) {
            abort(403);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Schedule $schedule): Response
    {
        $this->ensureUserCanModifySchedule($request, $schedule);

        $schedule->load(['project', 'createdBy:id,name', 'crewMembers']);

        return Inertia::render('admin/schedules/edit', [
            'schedule' => $schedule,
            'projects' => $this->projectOptions(),
            'countries' => $this->countryOptions(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateScheduleRequest $request, Schedule $schedule, ScheduleAdminNotifier $notifier): RedirectResponse
    {
        $this->ensureUserCanModifySchedule($request, $schedule);

        DB::transaction(function () use ($request, $schedule): void {
            $schedule->update($this->validatedScheduleAttributes($request));
            $this->syncCrewMembers($request, $schedule);
        });

        $this->syncScheduleAttachment($request, $schedule);

        if (! $request->user()->isAdmin()) {
            $schedule->status = ScheduleStatus::Pending;
            $schedule->save();
        }

        $notifier->notify($schedule, $request->user(), 'updated');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Schedule updated.')]);

        return to_route('schedules.index');
    }

    /**
     * Approve a pending schedule.
     */
    public function approve(Request $request, Schedule $schedule, ScheduleUserNotifier $notifier): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            abort(403);
        }

        if ($schedule->status === ScheduleStatus::Completed) {
            throw new UnprocessableEntityHttpException(__('Schedule is already completed.'));
        }

        $schedule->update(['status' => ScheduleStatus::Completed]);

        $notifier->notifyApproved($schedule, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Schedule approved.')]);

        return back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Schedule $schedule): RedirectResponse
    {
        $this->ensureUserCanModifySchedule($request, $schedule);

        $this->deleteScheduleAttachment($schedule);
        $schedule->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Schedule deleted.')]);

        return to_route('schedules.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedScheduleAttributes(StoreScheduleRequest|UpdateScheduleRequest $request): array
    {
        return collect($request->validated())
            ->except(['attachment', 'remove_attachment', 'crew_members'])
            ->all();
    }

    private function syncCrewMembers(StoreScheduleRequest|UpdateScheduleRequest $request, Schedule $schedule): void
    {
        $crewMembers = $request->validated('crew_members');

        $schedule->crewMembers()->delete();

        foreach ($crewMembers as $index => $member) {
            $schedule->crewMembers()->create([
                'name' => $member['name'],
                'crew_contact' => $member['crew_contact'],
                'sort_order' => $index,
            ]);
        }

        $schedule->unsetRelation('crewMembers');
    }

    private function storeScheduleAttachment(Request $request, Schedule $schedule): void
    {
        if (! $request->hasFile('attachment')) {
            return;
        }

        $file = $request->file('attachment');

        if (! $file instanceof UploadedFile) {
            return;
        }

        $path = $file->store("schedules/{$schedule->id}", 'public');

        $schedule->update([
            'attachment_path' => $path,
            'attachment_name' => $file->getClientOriginalName(),
            'attachment_mime' => $file->getMimeType(),
        ]);
    }

    private function syncScheduleAttachment(Request $request, Schedule $schedule): void
    {
        if ($request->boolean('remove_attachment')) {
            $this->deleteScheduleAttachment($schedule);
            $schedule->update([
                'attachment_path' => null,
                'attachment_name' => null,
                'attachment_mime' => null,
            ]);

            return;
        }

        if ($request->hasFile('attachment')) {
            $this->deleteScheduleAttachment($schedule);
            $this->storeScheduleAttachment($request, $schedule);
        }
    }

    private function deleteScheduleAttachment(Schedule $schedule): void
    {
        if ($schedule->attachment_path === null) {
            return;
        }

        Storage::disk('public')->delete($schedule->attachment_path);
    }

    /**
     * @return list<array{id: int, title: string}>
     */
    private function projectOptions(): array
    {
        return array_values(
            Project::query()
                ->orderBy('title')
                ->get(['id', 'title'])
                ->map(fn (Project $project): array => [
                    'id' => $project->id,
                    'title' => $project->title,
                ])
                ->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string, iso2: string, dial_code: string}>
     */
    private function countryOptions(): array
    {
        return array_values(
            Country::query()
                ->orderBy('name')
                ->get(['id', 'name', 'iso2', 'dial_code'])
                ->map(fn (Country $country): array => [
                    'id' => $country->id,
                    'name' => $country->name,
                    'iso2' => $country->iso2,
                    'dial_code' => $country->dial_code,
                ])
                ->all(),
        );
    }
}
