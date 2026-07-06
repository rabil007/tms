import { Head, useForm } from '@inertiajs/react';
import React from 'react';
import { parsePhoneNumber } from '@/components/forms/phone-input';
import type { CountryPhoneOption } from '@/components/forms/phone-input';
import { ModulePageLayout } from '@/components/layout/module-page-layout';
import type { ProjectOption } from '@/pages/admin/schedules/schedule-form';
import { ScheduleForm } from '@/pages/admin/schedules/schedule-form';
import { formatCrewNames } from '@/pages/admin/schedules/schedule-format';
import { toTimeInputValue } from '@/pages/admin/schedules/schedule-views';

const ROUTES = {
    index: '/schedules',
    update: (id: number) => `/schedules/${id}`,
} as const;

type ScheduleCrewMember = {
    id: number;
    name: string;
    crew_contact: string;
    sort_order: number;
};

type Schedule = {
    id: number;
    crew_name: string;
    crew_members: ScheduleCrewMember[];
    scheduled_date: string;
    project_id: number;
    pick_up_location: string;
    drop_off_location: string;
    pick_up_time: string;
    remarks: string | null;
    attachment_url: string | null;
    attachment_name: string | null;
    attachment_mime: string | null;
};

function toFormDate(value: string): string {
    return value.slice(0, 10);
}

export default function SchedulesEdit({
    schedule,
    projects,
    countries,
}: {
    schedule: Schedule;
    projects: ProjectOption[];
    countries: CountryPhoneOption[];
}) {
    const { data, setData, put, processing, errors, transform } = useForm({
        crew_members: schedule.crew_members.map((member) => {
            const parsedContact = parsePhoneNumber(
                member.crew_contact,
                countries,
            );

            return {
                name: member.name,
                country_id: parsedContact.countryId,
                crew_phone: parsedContact.phone,
            };
        }),
        scheduled_date: toFormDate(schedule.scheduled_date),
        project_id: String(schedule.project_id),
        pick_up_location: schedule.pick_up_location,
        drop_off_location: schedule.drop_off_location,
        pick_up_time: toTimeInputValue(schedule.pick_up_time),
        remarks: schedule.remarks ?? '',
        attachment: null as File | null,
        remove_attachment: false,
    });

    const existingAttachment =
        schedule.attachment_url &&
        schedule.attachment_name &&
        schedule.attachment_mime
            ? {
                  url: schedule.attachment_url,
                  name: schedule.attachment_name,
                  mime: schedule.attachment_mime,
              }
            : null;

    transform((formData) => ({
        ...formData,
        project_id: Number(formData.project_id),
        crew_members: formData.crew_members.map((member) => ({
            ...member,
            country_id: member.country_id ? Number(member.country_id) : '',
        })),
    }));

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(ROUTES.update(schedule.id), { forceFormData: true });
    };

    return (
        <ModulePageLayout backHref={ROUTES.index} backLabel="Schedules">
            <Head title="Edit Schedule" />

            <ScheduleForm
                data={data}
                errors={errors}
                processing={processing}
                submitLabel="Save Changes"
                title="Edit Schedule"
                description={`Update transport details for ${formatCrewNames(schedule.crew_members)}.`}
                cancelHref={ROUTES.index}
                projects={projects}
                countries={countries}
                existingAttachment={existingAttachment}
                onChange={setData}
                onSubmit={submit}
            />
        </ModulePageLayout>
    );
}
