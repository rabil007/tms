import { Head, useForm } from '@inertiajs/react';
import React from 'react';
import { defaultCountryId } from '@/components/forms/phone-input';
import type { CountryPhoneOption } from '@/components/forms/phone-input';
import { ModulePageLayout } from '@/components/layout/module-page-layout';
import type { ProjectOption } from '@/pages/admin/schedules/schedule-form';
import { ScheduleForm } from '@/pages/admin/schedules/schedule-form';

const ROUTES = {
    index: '/schedules',
    store: '/schedules',
} as const;

export default function SchedulesCreate({
    projects,
    countries,
}: {
    projects: ProjectOption[];
    countries: CountryPhoneOption[];
}) {
    const { data, setData, post, processing, errors, transform } = useForm({
        crew_members: [
            {
                name: '',
                country_id: defaultCountryId(countries),
                crew_phone: '',
            },
        ],
        scheduled_date: '',
        project_id: '',
        pick_up_location: '',
        drop_off_location: '',
        pick_up_time: '',
        remarks: '',
        attachment: null as File | null,
        remove_attachment: false,
    });

    transform((formData) => ({
        ...formData,
        project_id: formData.project_id ? Number(formData.project_id) : '',
        crew_members: formData.crew_members.map((member) => ({
            ...member,
            country_id: member.country_id ? Number(member.country_id) : '',
        })),
    }));

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(ROUTES.store, { forceFormData: true });
    };

    return (
        <ModulePageLayout backHref={ROUTES.index} backLabel="Schedules">
            <Head title="New Schedule" />

            <ScheduleForm
                data={data}
                errors={errors}
                processing={processing}
                submitLabel="Create Schedule"
                title="New Schedule"
                description="Schedule crew transport with pick-up and drop-off details."
                cancelHref={ROUTES.index}
                projects={projects}
                countries={countries}
                onChange={setData}
                onSubmit={submit}
            />
        </ModulePageLayout>
    );
}
