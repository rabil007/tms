export const SCHEDULE_ROUTES = {
    index: '/schedules',
    export: '/schedules/export',
    create: '/schedules/create',
    show: (id: number) => `/schedules/${id}`,
    edit: (id: number) => `/schedules/${id}/edit`,
    destroy: (id: number) => `/schedules/${id}`,
    approve: (id: number) => `/schedules/${id}/approve`,
} as const;

export type ScheduleStatus = 'pending' | 'completed';

export type ScheduleCrewMember = {
    id: number;
    name: string;
    crew_contact: string;
    sort_order: number;
};

export type ScheduleRow = {
    id: number;
    crew_name: string;
    crew_members: ScheduleCrewMember[];
    scheduled_date: string;
    crew_contact: string;
    project_id: number;
    pick_up_location: string;
    drop_off_location: string;
    pick_up_time: string;
    remarks: string | null;
    created_at: string | null;
    status: ScheduleStatus;
    attachment_url: string | null;
    attachment_name: string | null;
    attachment_mime: string | null;
    has_attachment: boolean;
    project?: { id: number; title: string };
    created_by?: { id: number; name: string } | null;
};

export function formatCrewNames(
    members: Pick<ScheduleCrewMember, 'name'>[],
): string {
    if (members.length === 0) {
        return '—';
    }

    return members.map((member) => member.name).join(', ');
}

export function formatCrewNamesShort(
    members: Pick<ScheduleCrewMember, 'name'>[],
): string {
    if (members.length === 0) {
        return '—';
    }

    if (members.length === 1) {
        return members[0].name;
    }

    return `${members[0].name} +${members.length - 1}`;
}

export function formatCrewCountLabel(count: number): string {
    if (count <= 0) {
        return '0 crew';
    }

    return count === 1 ? '1 crew' : `${count} crew`;
}

export function scheduleStatusLabel(status: ScheduleStatus): string {
    return status === 'pending' ? 'Pending' : 'Completed';
}

export function canUserModifySchedule(
    isAdmin: boolean,
    status: ScheduleStatus,
): boolean {
    return isAdmin || status !== 'completed';
}

export function formatScheduleDate(value: string): string {
    if (!value) {
        return '—';
    }

    const date = value.includes('T')
        ? new Date(value)
        : new Date(`${value}T00:00:00`);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

function parsePickUpTime(value: string): Date | null {
    if (!value) {
        return null;
    }

    const timeMatch = value.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);

    if (timeMatch) {
        const date = new Date();
        date.setHours(
            Number(timeMatch[1]),
            Number(timeMatch[2]),
            Number(timeMatch[3] ?? 0),
            0,
        );

        return date;
    }

    if (value.includes('T')) {
        const date = new Date(value);

        return Number.isNaN(date.getTime()) ? null : date;
    }

    return null;
}

export function formatPickUpTime(value: string): string {
    const date = parsePickUpTime(value);

    if (!date) {
        return value;
    }

    return date.toLocaleTimeString(undefined, {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

export function toTimeInputValue(value: string): string {
    const date = parsePickUpTime(value);

    if (!date) {
        return value.slice(0, 5);
    }

    return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}

export function formatCreatedAt(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}
