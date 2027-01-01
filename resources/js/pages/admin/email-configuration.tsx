import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    CircleAlert,
    Mail,
    Pencil,
    Plus,
    RefreshCw,
    Send,
    Server,
    ShieldCheck,
    TestTube2,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

type Provider = 'smtp' | 'microsoft_graph' | 'gmail_api';

type EmailConnection = {
    id: number;
    name: string;
    provider: Provider;
    sender_email: string;
    sender_name: string;
    configuration: Record<string, string | number | null>;
    configuration_presence: Record<string, boolean>;
    enabled: boolean;
    is_primary: boolean;
};

type DeliveryAttempt = {
    attempt_number: number;
    status: string;
    provider_name: string | null;
    error_code: string | null;
    started_at: string;
};

type EmailNotification = {
    id: number;
    meeting_reference: string | null;
    meeting_title: string | null;
    recipient_name: string;
    recipient_email: string | null;
    status: string;
    attempts: number;
    provider_name: string | null;
    last_error: string | null;
    sent_at: string | null;
    delivery_attempts: DeliveryAttempt[];
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type ConnectionForm = {
    name: string;
    provider: Provider;
    sender_email: string;
    sender_name: string;
    host: string;
    port: string;
    encryption: 'tls' | 'ssl' | 'none';
    username: string;
    password: string;
    tenant_id: string;
    client_id: string;
    client_secret: string;
    refresh_token: string;
    enabled: boolean;
    is_primary: boolean;
};

const emptyForm: ConnectionForm = {
    name: '',
    provider: 'smtp',
    sender_email: '',
    sender_name: 'Ethiopian Engineering Corporation',
    host: '',
    port: '587',
    encryption: 'tls',
    username: '',
    password: '',
    tenant_id: '',
    client_id: '',
    client_secret: '',
    refresh_token: '',
    enabled: true,
    is_primary: false,
};

const providerNames: Record<Provider, string> = {
    smtp: 'SMTP',
    microsoft_graph: 'Microsoft Graph',
    gmail_api: 'Gmail API (OAuth)',
};

export default function EmailConfiguration({
    connections,
    notifications,
}: {
    connections: EmailConnection[];
    notifications: { data: EmailNotification[]; links: PaginationLink[] };
}) {
    const form = useForm<ConnectionForm>({
        ...emptyForm,
        is_primary: connections.length === 0,
    });
    const testForm = useForm({ recipient_email: '' });
    const [editing, setEditing] = useState<EmailConnection | null>(null);
    const [testConnection, setTestConnection] =
        useState<EmailConnection | null>(null);
    const [activeAction, setActiveAction] = useState<string | null>(null);

    const startCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({ ...emptyForm, is_primary: connections.length === 0 });
    };

    const startEdit = (connection: EmailConnection) => {
        setEditing(connection);
        form.clearErrors();
        form.setData({
            ...emptyForm,
            name: connection.name,
            provider: connection.provider,
            sender_email: connection.sender_email,
            sender_name: connection.sender_name,
            host: String(connection.configuration.host ?? ''),
            port: String(connection.configuration.port ?? '587'),
            encryption:
                (connection.configuration
                    .encryption as ConnectionForm['encryption']) ?? 'tls',
            username: String(connection.configuration.username ?? ''),
            tenant_id: String(connection.configuration.tenant_id ?? ''),
            client_id: String(connection.configuration.client_id ?? ''),
            enabled: connection.enabled,
            is_primary: connection.is_primary,
        });
    };

    const submitConnection = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                form.setData({ ...emptyForm, is_primary: false });
            },
        };

        if (editing) {
            form.put(`/admin/email/connections/${editing.id}`, options);
        } else {
            form.post('/admin/email/connections', options);
        }
    };

    const runConnectionTest = (connection: EmailConnection) => {
        setActiveAction(`test-${connection.id}`);
        router.post(
            `/admin/email/connections/${connection.id}/test`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setActiveAction(null),
            },
        );
    };

    const submitTestEmail = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!testConnection) return;

        testForm.post(
            `/admin/email/connections/${testConnection.id}/test-email`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setTestConnection(null);
                    testForm.reset();
                },
            },
        );
    };

    const retryNotification = (notification: EmailNotification) => {
        setActiveAction(`retry-${notification.id}`);
        router.post(
            `/admin/email/notifications/${notification.id}/retry`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setActiveAction(null),
            },
        );
    };

    return (
        <>
            <Head title="Email Configuration" />
            <div className="space-y-6 p-4 md:p-6">
                <header className="space-y-1">
                    <h1 className="text-2xl font-semibold text-[#00515F]">
                        Email Configuration
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Configure authorized sending accounts and review
                        individual meeting notification delivery status.
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Credentials are write-only. A “sent” status means the
                        provider accepted the message; recipient inbox delivery
                        is outside the application's control.
                    </p>
                </header>

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(360px,0.9fr)]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-[#00515F]">
                                <Server className="size-5 text-[#00ADC5]" />
                                Sending connections
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {connections.length === 0 && (
                                <div className="rounded-lg border border-dashed p-5 text-sm text-muted-foreground">
                                    No provider is configured. Add a sending
                                    account before expecting meeting emails to
                                    be delivered.
                                </div>
                            )}
                            {connections.map((connection) => (
                                <article
                                    key={connection.id}
                                    className="rounded-lg border border-[#DCE8E9] p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h2 className="font-semibold text-[#00515F]">
                                                    {connection.name}
                                                </h2>
                                                {connection.is_primary && (
                                                    <span className="rounded-full bg-[#E3F8FA] px-2 py-0.5 text-xs font-medium text-[#00515F]">
                                                        Primary
                                                    </span>
                                                )}
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-xs ${connection.enabled ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}
                                                >
                                                    {connection.enabled
                                                        ? 'Enabled'
                                                        : 'Disabled'}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {
                                                    providerNames[
                                                        connection.provider
                                                    ]
                                                }{' '}
                                                · {connection.sender_email}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {connection.provider ===
                                                    'smtp' &&
                                                    `${connection.configuration.host}:${connection.configuration.port} · ${connection.configuration.encryption}`}
                                                {connection.provider ===
                                                    'microsoft_graph' &&
                                                    'Microsoft Entra OAuth application'}
                                                {connection.provider ===
                                                    'gmail_api' &&
                                                    'Google OAuth refresh-token connection'}
                                            </p>
                                            {Object.values(
                                                connection.configuration_presence,
                                            ).some(Boolean) && (
                                                <p className="mt-2 inline-flex items-center gap-1 text-xs text-[#00515F]">
                                                    <ShieldCheck className="size-3.5" />{' '}
                                                    Credentials saved securely
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    startEdit(connection)
                                                }
                                            >
                                                <Pencil className="mr-1.5 size-3.5" />{' '}
                                                Edit
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    activeAction ===
                                                    `test-${connection.id}`
                                                }
                                                onClick={() =>
                                                    runConnectionTest(
                                                        connection,
                                                    )
                                                }
                                            >
                                                <TestTube2 className="mr-1.5 size-3.5" />
                                                {activeAction ===
                                                `test-${connection.id}`
                                                    ? 'Testing...'
                                                    : 'Test connection'}
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="bg-[#00515F] hover:bg-[#003F49]"
                                                onClick={() => {
                                                    testForm.reset();
                                                    setTestConnection(
                                                        connection,
                                                    );
                                                }}
                                            >
                                                <Send className="mr-1.5 size-3.5" />{' '}
                                                Test email
                                            </Button>
                                        </div>
                                    </div>
                                </article>
                            ))}
                            <Button
                                type="button"
                                onClick={startCreate}
                                className="bg-[#00515F] hover:bg-[#003F49]"
                            >
                                <Plus className="mr-2 size-4" /> Add sending
                                connection
                            </Button>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-[#00515F]">
                                <Mail className="size-5 text-[#00ADC5]" />
                                {editing
                                    ? `Edit ${editing.name}`
                                    : 'Configure a connection'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={submitConnection}
                                className="space-y-4"
                            >
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field
                                        label="Connection name"
                                        error={form.errors.name}
                                    >
                                        <Input
                                            value={form.data.name}
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        label="Provider"
                                        error={form.errors.provider}
                                    >
                                        <select
                                            className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                            value={form.data.provider}
                                            onChange={(event) => {
                                                const provider =
                                                    event.target.value;
                                                if (
                                                    provider === 'smtp' ||
                                                    provider ===
                                                        'microsoft_graph' ||
                                                    provider === 'gmail_api'
                                                ) {
                                                    form.setData(
                                                        'provider',
                                                        provider,
                                                    );
                                                }
                                            }}
                                        >
                                            <option value="smtp">SMTP</option>
                                            <option value="microsoft_graph">
                                                Microsoft Graph (OAuth 2.0)
                                            </option>
                                            <option value="gmail_api">
                                                Gmail API (OAuth 2.0)
                                            </option>
                                        </select>
                                    </Field>
                                    <Field
                                        label="Sender email"
                                        error={form.errors.sender_email}
                                    >
                                        <Input
                                            type="email"
                                            autoComplete="email"
                                            value={form.data.sender_email}
                                            onChange={(event) =>
                                                form.setData(
                                                    'sender_email',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                    </Field>
                                    <Field
                                        label="Sender name"
                                        error={form.errors.sender_name}
                                    >
                                        <Input
                                            value={form.data.sender_name}
                                            onChange={(event) =>
                                                form.setData(
                                                    'sender_name',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                    </Field>
                                </div>

                                {form.data.provider === 'smtp' && (
                                    <div className="space-y-3 rounded-lg bg-muted/40 p-3">
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <Field
                                                label="SMTP host"
                                                error={form.errors.host}
                                            >
                                                <Input
                                                    value={form.data.host}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'host',
                                                            event.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                            </Field>
                                            <Field
                                                label="Port"
                                                error={form.errors.port}
                                            >
                                                <Input
                                                    type="number"
                                                    min="1"
                                                    max="65535"
                                                    value={form.data.port}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'port',
                                                            event.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                            </Field>
                                            <Field
                                                label="Encryption"
                                                error={form.errors.encryption}
                                            >
                                                <select
                                                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                                    value={form.data.encryption}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'encryption',
                                                            event.target
                                                                .value as ConnectionForm['encryption'],
                                                        )
                                                    }
                                                >
                                                    <option value="tls">
                                                        STARTTLS
                                                    </option>
                                                    <option value="ssl">
                                                        Implicit TLS
                                                    </option>
                                                    <option value="none">
                                                        Automatic / none
                                                    </option>
                                                </select>
                                            </Field>
                                            <Field
                                                label="SMTP username"
                                                error={form.errors.username}
                                            >
                                                <Input
                                                    autoComplete="username"
                                                    value={form.data.username}
                                                    placeholder={
                                                        editing?.provider ===
                                                            form.data
                                                                .provider &&
                                                        editing
                                                            .configuration_presence
                                                            .username
                                                            ? 'Saved securely - leave blank to keep current value'
                                                            : ''
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'username',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        </div>
                                        <SecretField
                                            label="SMTP password"
                                            value={form.data.password}
                                            configured={
                                                editing?.provider ===
                                                    form.data.provider &&
                                                editing.configuration_presence
                                                    .password === true
                                            }
                                            error={form.errors.password}
                                            onChange={(value) =>
                                                form.setData('password', value)
                                            }
                                        />
                                    </div>
                                )}

                                {form.data.provider === 'microsoft_graph' && (
                                    <div className="space-y-3 rounded-lg bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Requires a Microsoft Entra
                                            application with admin-consented
                                            Microsoft Graph Mail.Send
                                            application permission.
                                        </p>
                                        <Field
                                            label="Tenant ID"
                                            error={form.errors.tenant_id}
                                        >
                                            <Input
                                                value={form.data.tenant_id}
                                                placeholder={
                                                    editing?.provider ===
                                                        form.data.provider &&
                                                    editing
                                                        .configuration_presence
                                                        .tenant_id
                                                        ? 'Saved securely - leave blank to keep current value'
                                                        : ''
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'tenant_id',
                                                        event.target.value,
                                                    )
                                                }
                                                required={
                                                    editing?.provider !==
                                                        form.data.provider ||
                                                    !editing
                                                        .configuration_presence
                                                        .tenant_id
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Application client ID"
                                            error={form.errors.client_id}
                                        >
                                            <Input
                                                value={form.data.client_id}
                                                placeholder={
                                                    editing?.provider ===
                                                        form.data.provider &&
                                                    editing
                                                        .configuration_presence
                                                        .client_id
                                                        ? 'Saved securely - leave blank to keep current value'
                                                        : ''
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'client_id',
                                                        event.target.value,
                                                    )
                                                }
                                                required={
                                                    editing?.provider !==
                                                        form.data.provider ||
                                                    !editing
                                                        .configuration_presence
                                                        .client_id
                                                }
                                            />
                                        </Field>
                                        <SecretField
                                            label="Application client secret"
                                            value={form.data.client_secret}
                                            configured={
                                                editing?.provider ===
                                                    form.data.provider &&
                                                editing.configuration_presence
                                                    .client_secret === true
                                            }
                                            error={form.errors.client_secret}
                                            onChange={(value) =>
                                                form.setData(
                                                    'client_secret',
                                                    value,
                                                )
                                            }
                                        />
                                    </div>
                                )}

                                {form.data.provider === 'gmail_api' && (
                                    <div className="space-y-3 rounded-lg bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Requires Google Gmail API access and
                                            an OAuth refresh token authorized
                                            for this sender mailbox.
                                        </p>
                                        <Field
                                            label="OAuth client ID"
                                            error={form.errors.client_id}
                                        >
                                            <Input
                                                value={form.data.client_id}
                                                placeholder={
                                                    editing?.provider ===
                                                        form.data.provider &&
                                                    editing
                                                        .configuration_presence
                                                        .client_id
                                                        ? 'Saved securely - leave blank to keep current value'
                                                        : ''
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'client_id',
                                                        event.target.value,
                                                    )
                                                }
                                                required={
                                                    editing?.provider !==
                                                        form.data.provider ||
                                                    !editing
                                                        .configuration_presence
                                                        .client_id
                                                }
                                            />
                                        </Field>
                                        <SecretField
                                            label="OAuth client secret"
                                            value={form.data.client_secret}
                                            configured={
                                                editing?.provider ===
                                                    form.data.provider &&
                                                editing.configuration_presence
                                                    .client_secret === true
                                            }
                                            error={form.errors.client_secret}
                                            onChange={(value) =>
                                                form.setData(
                                                    'client_secret',
                                                    value,
                                                )
                                            }
                                        />
                                        <SecretField
                                            label="OAuth refresh token"
                                            value={form.data.refresh_token}
                                            configured={
                                                editing?.provider ===
                                                    form.data.provider &&
                                                editing.configuration_presence
                                                    .refresh_token === true
                                            }
                                            error={form.errors.refresh_token}
                                            onChange={(value) =>
                                                form.setData(
                                                    'refresh_token',
                                                    value,
                                                )
                                            }
                                        />
                                    </div>
                                )}

                                <div className="flex flex-wrap gap-5 rounded-lg border p-3 text-sm">
                                    <label className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="accent-[#00515F]"
                                            checked={form.data.enabled}
                                            onChange={(event) => {
                                                const enabled =
                                                    event.target.checked;
                                                form.setData((current) => ({
                                                    ...current,
                                                    enabled,
                                                    is_primary: enabled
                                                        ? current.is_primary
                                                        : false,
                                                }));
                                            }}
                                        />
                                        Enable this connection
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="accent-[#00515F]"
                                            checked={form.data.is_primary}
                                            onChange={(event) => {
                                                const isPrimary =
                                                    event.target.checked;
                                                form.setData((current) => ({
                                                    ...current,
                                                    is_primary: isPrimary,
                                                    enabled:
                                                        isPrimary ||
                                                        current.enabled,
                                                }));
                                            }}
                                        />
                                        Use as primary sender
                                    </label>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Recipients are sent through the configured
                                    primary connection regardless of whether
                                    their address is hosted by Outlook, Gmail,
                                    cPanel, or another provider.
                                </p>
                                <div className="flex gap-2">
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                        className="bg-[#00515F] hover:bg-[#003F49]"
                                    >
                                        {form.processing
                                            ? 'Saving...'
                                            : editing
                                              ? 'Save connection'
                                              : 'Add connection'}
                                    </Button>
                                    {editing && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={startCreate}
                                        >
                                            Cancel edit
                                        </Button>
                                    )}
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-[#00515F]">
                            <Mail className="size-5 text-[#00ADC5]" />
                            Meeting notification history
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[900px] text-left text-sm">
                                <thead className="bg-[#F3FAFA] text-xs text-[#496267] uppercase">
                                    <tr>
                                        <th className="px-3 py-2">Meeting</th>
                                        <th className="px-3 py-2">Recipient</th>
                                        <th className="px-3 py-2">Status</th>
                                        <th className="px-3 py-2">Provider</th>
                                        <th className="px-3 py-2">Attempts</th>
                                        <th className="px-3 py-2">
                                            Last activity
                                        </th>
                                        <th className="px-3 py-2">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {notifications.data.map((notification) => (
                                        <tr
                                            key={notification.id}
                                            className="align-top"
                                        >
                                            <td className="px-3 py-3">
                                                <div className="font-medium">
                                                    {notification.meeting_reference ??
                                                        'Meeting removed'}
                                                </div>
                                                {notification.meeting_title && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {
                                                            notification.meeting_title
                                                        }
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <div>
                                                    {
                                                        notification.recipient_name
                                                    }
                                                </div>
                                                {notification.recipient_email && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {
                                                            notification.recipient_email
                                                        }
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <StatusBadge
                                                    status={notification.status}
                                                />
                                            </td>
                                            <td className="px-3 py-3">
                                                {notification.provider_name ??
                                                    '—'}
                                            </td>
                                            <td className="px-3 py-3">
                                                <div>
                                                    {notification.attempts}
                                                </div>
                                                {notification.delivery_attempts
                                                    .length > 0 && (
                                                    <div className="mt-1 space-y-0.5 text-xs text-muted-foreground">
                                                        {notification.delivery_attempts.map(
                                                            (attempt) => (
                                                                <div
                                                                    key={
                                                                        attempt.attempt_number
                                                                    }
                                                                >
                                                                    #
                                                                    {
                                                                        attempt.attempt_number
                                                                    }{' '}
                                                                    {
                                                                        attempt.status
                                                                    }
                                                                    {attempt.error_code
                                                                        ? ` · ${attempt.error_code}`
                                                                        : ''}
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="max-w-[260px] px-3 py-3">
                                                {notification.sent_at
                                                    ? new Date(
                                                          notification.sent_at,
                                                      ).toLocaleString()
                                                    : (notification.last_error ??
                                                      '—')}
                                            </td>
                                            <td className="px-3 py-3">
                                                {notification.status ===
                                                    'failed' && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            activeAction ===
                                                            `retry-${notification.id}`
                                                        }
                                                        onClick={() =>
                                                            retryNotification(
                                                                notification,
                                                            )
                                                        }
                                                    >
                                                        <RefreshCw className="mr-1.5 size-3.5" />
                                                        {activeAction ===
                                                        `retry-${notification.id}`
                                                            ? 'Queueing...'
                                                            : 'Retry'}
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                    {notifications.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={7}
                                                className="px-3 py-10 text-center text-muted-foreground"
                                            >
                                                No meeting email notifications
                                                have been recorded.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        {notifications.links.length > 3 && (
                            <nav
                                aria-label="Email notification history pages"
                                className="mt-4 flex flex-wrap justify-center gap-1 border-t pt-3"
                            >
                                {notifications.links.map((item, index) =>
                                    item.url ? (
                                        <Link
                                            key={`${item.label}-${index}`}
                                            href={item.url}
                                            preserveScroll
                                            className={`rounded-md border px-3 py-1.5 text-sm ${item.active ? 'border-[#00515F] bg-[#00515F] text-white' : 'border-border hover:bg-muted'}`}
                                        >
                                            {item.label
                                                .replace(/&laquo;|&raquo;/g, '')
                                                .trim()}
                                        </Link>
                                    ) : (
                                        <span
                                            key={`${item.label}-${index}`}
                                            aria-disabled="true"
                                            className="rounded-md border px-3 py-1.5 text-sm opacity-50"
                                        >
                                            {item.label
                                                .replace(/&laquo;|&raquo;/g, '')
                                                .trim()}
                                        </span>
                                    ),
                                )}
                            </nav>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={testConnection !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setTestConnection(null);
                        testForm.reset();
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Send a test email</DialogTitle>
                        <DialogDescription>
                            This sends one real test message using{' '}
                            {testConnection?.name ?? 'the selected connection'}.
                            It does not resend a meeting invitation.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitTestEmail} className="space-y-4">
                        <Field
                            label="Test recipient email"
                            error={testForm.errors.recipient_email}
                        >
                            <Input
                                type="email"
                                autoComplete="email"
                                value={testForm.data.recipient_email}
                                onChange={(event) =>
                                    testForm.setData(
                                        'recipient_email',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setTestConnection(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={testForm.processing}
                                className="bg-[#00515F] hover:bg-[#003F49]"
                            >
                                {testForm.processing
                                    ? 'Sending...'
                                    : 'Send test email'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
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
    children: ReactNode;
}) {
    return (
        <div>
            <label className="block space-y-1.5 text-sm font-medium">
                <span>{label}</span>
                {children}
            </label>
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}

function SecretField({
    label,
    value,
    configured,
    error,
    onChange,
}: {
    label: string;
    value: string;
    configured: boolean;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field label={label} error={error}>
            <Input
                type="password"
                autoComplete="new-password"
                value={value}
                placeholder={
                    configured
                        ? 'Saved securely — leave blank to keep current value'
                        : 'Enter secret'
                }
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}

function StatusBadge({ status }: { status: string }) {
    const sent = status === 'sent';
    const failed = status === 'failed';
    const skipped = status === 'skipped';

    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ${
                sent
                    ? 'bg-emerald-50 text-emerald-700'
                    : failed
                      ? 'bg-red-50 text-red-700'
                      : skipped
                        ? 'bg-slate-100 text-slate-600'
                        : 'bg-amber-50 text-amber-700'
            }`}
        >
            {sent ? (
                <CheckCircle2 className="size-3.5" />
            ) : failed ? (
                <CircleAlert className="size-3.5" />
            ) : (
                <RefreshCw className="size-3.5" />
            )}
            {status}
        </span>
    );
}
