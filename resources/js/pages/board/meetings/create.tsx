import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type BoardMemberUser = {
    id: number;
    name: string;
    email: string;
    board_member_id: number | null;
};

export default function CreateMeeting({
    boardMembers,
    submissionToken,
}: {
    boardMembers: BoardMemberUser[];
    submissionToken: string;
}) {
    const form = useForm({
        submission_token: submissionToken,
        title: '',
        meeting_type: 'Ordinary Board Meeting',
        category: '',
        sub_committee: '',
        description: '',
        meeting_date: '',
        start_time: '',
        end_time: '',
        venue: '',
        location: '',
        format: 'Physical',
        meeting_link: '',
        chairperson_ids: [] as number[],
        priority: 'Normal',
        status: 'Draft',
        special_instructions: '',
        participant_ids: [] as number[],
    });
    const selectedChairpersons = boardMembers.filter((member) =>
        form.data.chairperson_ids.includes(member.id),
    );
    const chairpersonError =
        form.errors.chairperson_ids ??
        Object.entries(form.errors).find(([field]) =>
            field.startsWith('chairperson_ids.'),
        )?.[1];

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post('/board/meetings', {
            onError: (errors) => {
                console.error('Validation errors:', errors);
            },
        });
    };

    return (
        <>
            <Head title="Create Board Meeting" />
            <div className="p-4 md:p-6">
                <div className="mb-5 flex items-center gap-3">
                    <Button asChild variant="ghost" size="icon">
                        <Link href="/board/meetings">
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-semibold text-[#00515F]">
                            Create Board Meeting
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            A unique reference number is generated
                            automatically.
                        </p>
                    </div>
                </div>
                <form onSubmit={submit}>
                    <Card>
                        <CardHeader>
                            <CardTitle>Meeting Details</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-5 md:grid-cols-2">
                            <Field
                                label="Meeting title"
                                error={form.errors.title}
                            >
                                <Input
                                    value={form.data.title}
                                    onChange={(e) =>
                                        form.setData('title', e.target.value)
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                label="Meeting type"
                                error={form.errors.meeting_type}
                            >
                                <Select
                                    value={form.data.meeting_type}
                                    onValueChange={(value) =>
                                        form.setData('meeting_type', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {[
                                            'Ordinary Board Meeting',
                                            'Extraordinary Board Meeting',
                                            'Annual General Meeting',
                                            'Special Board Meeting',
                                            'Board Committee Meeting',
                                            'Emergency Meeting',
                                            'Other',
                                        ].map((value) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {value}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                            <Field
                                label="Meeting date"
                                error={form.errors.meeting_date}
                            >
                                <Input
                                    type="date"
                                    value={form.data.meeting_date}
                                    onChange={(e) =>
                                        form.setData(
                                            'meeting_date',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                            <div className="grid grid-cols-2 gap-3">
                                <Field
                                    label="Start time"
                                    error={form.errors.start_time}
                                >
                                    <Input
                                        type="time"
                                        value={form.data.start_time}
                                        onChange={(e) =>
                                            form.setData(
                                                'start_time',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    label="End time"
                                    error={form.errors.end_time}
                                >
                                    <Input
                                        type="time"
                                        value={form.data.end_time}
                                        onChange={(e) =>
                                            form.setData(
                                                'end_time',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                            <Field label="Format" error={form.errors.format}>
                                <Select
                                    value={form.data.format}
                                    onValueChange={(value) =>
                                        form.setData('format', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {['Physical', 'Virtual', 'Hybrid'].map(
                                            (value) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {value}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            </Field>
                            <Field label="Priority" error={form.errors.priority}>
                                <Select
                                    value={form.data.priority}
                                    onValueChange={(value) =>
                                        form.setData('priority', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {[
                                            'Low',
                                            'Normal',
                                            'High',
                                            'Urgent',
                                        ].map((value) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {value}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                            <Field
                                label="Venue"
                                error={form.errors.venue}
                            >
                                <Input
                                    value={form.data.venue}
                                    onChange={(e) =>
                                        form.setData('venue', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Location"
                                error={form.errors.location}
                            >
                                <Input
                                    value={form.data.location}
                                    onChange={(e) =>
                                        form.setData('location', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Virtual meeting link"
                                error={form.errors.meeting_link}
                            >
                                <Input
                                    type="url"
                                    value={form.data.meeting_link}
                                    onChange={(e) =>
                                        form.setData(
                                            'meeting_link',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <div className="grid grid-cols-2 gap-3">
                                <Field
                                    label="Board Members"
                                    error={chairpersonError}
                                >
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="w-full justify-between font-normal"
                                            >
                                                <span className="truncate">
                                                    {selectedChairpersons.length
                                                        ? selectedChairpersons
                                                          .map(
                                                            (member) =>
                                                                member.name,
                                                          )
                                                          .join(', ')
                                                        : 'Select board members'}
                                                </span>
                                                <ChevronDown className="ml-2 size-4 shrink-0 opacity-50" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="start"
                                            className="max-h-60 w-72 overflow-y-auto"
                                        >
                                            {boardMembers.length ? (
                                                boardMembers.map((member) => (
                                                    <DropdownMenuCheckboxItem
                                                        key={member.id}
                                                        checked={form.data.chairperson_ids.includes(
                                                            member.id,
                                                        )}
                                                        onSelect={(event) =>
                                                            event.preventDefault()
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            form.setData(
                                                                'chairperson_ids',
                                                                checked
                                                                    ? [
                                                                          ...form
                                                                              .data
                                                                              .chairperson_ids,
                                                                      member.id,
                                                                  ]
                                                                    : form.data.chairperson_ids.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              member.id,
                                                                      ),
                                                                )
                                                            }
                                                        >
                                                        <span className="grid">
                                                            <span>
                                                                {member.name}
                                                            </span>
                                                            <span className="text-xs text-muted-foreground">
                                                                {member.email}
                                                            </span>
                                                        </span>
                                                    </DropdownMenuCheckboxItem>
                                                ))
                                            ) : (
                                                <div className="px-2 py-1.5 text-sm text-muted-foreground">
                                                    No Board Member accounts
                                                    found
                                                </div>
                                            )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </Field>
                                <Field
                                    label="Status"
                                    error={form.errors.status}
                                >
                                    <Select
                                        value={form.data.status}
                                        onValueChange={(value) =>
                                            form.setData('status', value)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {[
                                                'Draft',
                                                'Pending Approval',
                                                'Approved',
                                                'Scheduled',
                                                'Invitations Sent',
                                                'In Progress',
                                                'Completed',
                                                'Postponed',
                                                'Cancelled',
                                            ].map((value) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {value}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                            <Field
                                label="Sub Committee"
                                error={form.errors.sub_committee}
                            >
                                <Select
                                    value={form.data.sub_committee}
                                    onValueChange={(value) =>
                                        form.setData('sub_committee', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select sub committee" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {[
                                            'Finance, Risk & Audit',
                                            'People & Culture',
                                            'Strategic Sub Committee',
                                        ].map((value) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {value}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                            <div className="md:col-span-2">
                                <Field label="Description" error={form.errors.description}>
                                    <textarea
                                        className="min-h-24 w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                                        value={form.data.description}
                                        onChange={(e) =>
                                            form.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                            <div className="md:col-span-2">
                                <Field
                                    label="Special instructions"
                                    error={form.errors.special_instructions}
                                >
                                    <textarea
                                        className="min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                                        value={form.data.special_instructions}
                                        onChange={(e) =>
                                            form.setData(
                                                'special_instructions',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </CardContent>
                    </Card>
                    <div className="mt-4 flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => form.reset()}
                        >
                            Reset
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="bg-[#00515F] hover:bg-[#003D47]"
                        >
                            {form.processing ? 'Creating...' : 'Create Meeting'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="space-y-2">
            <Label>{label}</Label>
            {children}
            {error && <p className="text-xs text-red-600">{error}</p>}
        </div>
    );
}
