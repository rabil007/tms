import { Plus, X } from 'lucide-react';
import React, { useId } from 'react';
import { FormField, formInputClassName } from '@/components/forms/form-page';
import type { CountryPhoneOption } from '@/components/forms/phone-input';
import { PhoneInput } from '@/components/forms/phone-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type ScheduleCrewMemberFormData = {
    name: string;
    country_id: string;
    crew_phone: string;
};

type ScheduleCrewMembersFieldProps = {
    members: ScheduleCrewMemberFormData[];
    countries: CountryPhoneOption[];
    errors: Record<string, string | undefined>;
    onChange: (members: ScheduleCrewMemberFormData[]) => void;
};

function memberError(
    errors: Record<string, string | undefined>,
    index: number,
    field: keyof ScheduleCrewMemberFormData | 'crew_contact',
): string | undefined {
    return (
        errors[`crew_members.${index}.${field}`] ??
        errors[`crew_members.${index}.country_id`]
    );
}

export function ScheduleCrewMembersField({
    members,
    countries,
    errors,
    onChange,
}: ScheduleCrewMembersFieldProps) {
    const baseId = useId();

    const updateMember = (
        index: number,
        field: keyof ScheduleCrewMemberFormData,
        value: string,
    ) => {
        onChange(
            members.map((member, memberIndex) =>
                memberIndex === index ? { ...member, [field]: value } : member,
            ),
        );
    };

    const addMember = () => {
        onChange([
            ...members,
            { name: '', country_id: members[0]?.country_id ?? '', crew_phone: '' },
        ]);
    };

    const removeMember = (index: number) => {
        if (members.length <= 1) {
            return;
        }

        onChange(members.filter((_, memberIndex) => memberIndex !== index));
    };

    const listError =
        errors.crew_members ??
        (typeof errors['crew_members.0.name'] === 'string'
            ? undefined
            : undefined);

    return (
        <FormField
            id={`${baseId}-crew-members`}
            label="Crew members"
            hint="Add each crew member's name and contact number"
            error={listError}
        >
            <div className="space-y-4">
                {members.map((member, index) => {
                    const nameError = memberError(errors, index, 'name');
                    const phoneError =
                        memberError(errors, index, 'crew_phone') ??
                        memberError(errors, index, 'crew_contact');

                    return (
                        <div
                            key={`${baseId}-${index}`}
                            className={cn(
                                'rounded-xl border border-border/60 bg-muted/20 p-4',
                                (nameError || phoneError) &&
                                    'border-destructive/40',
                            )}
                        >
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <p className="text-[13px] font-semibold text-foreground">
                                    Crew member {index + 1}
                                </p>
                                {members.length > 1 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => removeMember(index)}
                                        className="h-8 rounded-lg px-2 text-muted-foreground hover:text-destructive"
                                        aria-label={`Remove crew member ${index + 1}`}
                                    >
                                        <X className="size-4" />
                                        Remove
                                    </Button>
                                )}
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <FormField
                                    id={`${baseId}-name-${index}`}
                                    label="Name"
                                    error={nameError}
                                >
                                    <Input
                                        id={`${baseId}-name-${index}`}
                                        value={member.name}
                                        onChange={(event) =>
                                            updateMember(
                                                index,
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter') {
                                                event.preventDefault();
                                            }
                                        }}
                                        className={formInputClassName(!!nameError)}
                                        placeholder="John Smith"
                                        autoComplete="name"
                                        autoFocus={index === 0}
                                        aria-invalid={!!nameError}
                                    />
                                </FormField>

                                <FormField
                                    id={`${baseId}-phone-${index}`}
                                    label="Contact"
                                    error={phoneError}
                                >
                                    <PhoneInput
                                        countries={countries}
                                        countryId={member.country_id}
                                        phone={member.crew_phone}
                                        onCountryChange={(value) =>
                                            updateMember(
                                                index,
                                                'country_id',
                                                value,
                                            )
                                        }
                                        onPhoneChange={(value) =>
                                            updateMember(
                                                index,
                                                'crew_phone',
                                                value,
                                            )
                                        }
                                        phoneId={`${baseId}-crew-phone-${index}`}
                                        countryError={memberError(
                                            errors,
                                            index,
                                            'country_id',
                                        )}
                                        phoneError={phoneError}
                                    />
                                </FormField>
                            </div>
                        </div>
                    );
                })}

                {members.length < 20 && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={addMember}
                        className="h-11 w-full rounded-xl border-dashed border-border/70 bg-background/40 text-[14px] font-semibold sm:w-auto"
                    >
                        <Plus className="size-4" />
                        Add another crew member
                    </Button>
                )}
            </div>
        </FormField>
    );
}
