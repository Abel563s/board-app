import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    Download,
    Eye,
    FileText,
    History,
    Pencil,
    Search,
    Trash2,
    Upload,
} from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Guideline = {
    id: number;
    title: string;
    description: string | null;
    category: string;
    version: number;
    status: 'Draft' | 'Published' | 'Archived';
    publication_date: string | null;
    updated_at: string;
    file_size: number;
    viewUrl: string;
    downloadUrl: string;
    versions: GuidelineVersion[];
};
type GuidelineStatus = 'Draft' | 'Published' | 'Archived';
type GuidelineVersion = {
    id: number;
    title: string;
    version: number;
    is_current: boolean;
    status: GuidelineStatus;
    publication_date: string | null;
    file_size: number;
    viewUrl: string;
    downloadUrl: string;
};

type PageLink = { url: string | null; label: string; active: boolean };
type PaginatedGuidelines = {
    data: Guideline[];
    links: PageLink[];
    total: number;
};
type Filters = {
    search: string;
    category: string;
    status: string;
    sort: string;
    direction: string;
};

export default function GuidelinesIndex({
    documents,
    filters,
    categories,
    canManage,
    stats,
}: {
    documents: PaginatedGuidelines;
    filters: Filters;
    categories: string[];
    canManage: boolean;
    stats: { published: number; latestUpdated: string | null };
}) {
    const [search, setSearch] = useState(filters.search);
    const [managingId, setManagingId] = useState<number | null>(null);
    const uploadForm = useForm({
        title: '',
        description: '',
        category: 'General',
        version: '1',
        publication_date: '',
        status: 'Draft',
        file: null as File | null,
    });
    const managingDocument =
        documents.data.find((document) => document.id === managingId) ?? null;

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/board/guidelines',
            { ...filters, search },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const upload = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        uploadForm.post('/board/guidelines', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.reset(),
        });
    };

    return (
        <>
            <Head title="Guidelines & Resources" />
            <div className="space-y-6 p-4 md:p-6">
                <header className="flex flex-col justify-between gap-5 rounded-2xl border border-[#E8EEF0] bg-white p-5 shadow-sm md:flex-row md:items-center md:p-7">
                    <div className="flex items-start gap-4">
                        <div className="rounded-xl bg-cyan-50 p-3 text-[#00515F]">
                            <BookOpen className="size-6" />
                        </div>
                        <div>
                            <p className="text-xs font-semibold tracking-[0.16em] text-[#00ADC5] uppercase">
                                Board resources
                            </p>
                            <h1 className="mt-1 text-2xl font-semibold tracking-tight text-[#00515F] md:text-3xl">
                                Guidelines &amp; Resources
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm text-slate-500">
                                Access official EEC board meeting guidelines,
                                procedures and reference documents.
                            </p>
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-3 md:min-w-64">
                        <div className="rounded-xl bg-[#F7F9FA] p-3">
                            <p className="text-xs text-slate-500">
                                Published documents
                            </p>
                            <p className="mt-1 text-2xl font-semibold text-[#00515F]">
                                {stats.published}
                            </p>
                        </div>
                        <div className="rounded-xl bg-[#F7F9FA] p-3">
                            <p className="text-xs text-slate-500">
                                Latest update
                            </p>
                            <p className="mt-2 text-sm font-semibold text-[#18343A]">
                                {stats.latestUpdated
                                    ? dateLabel(stats.latestUpdated)
                                    : '—'}
                            </p>
                        </div>
                    </div>
                </header>

                <Card className="border-[#E8EEF0] shadow-sm">
                    <CardContent className="p-4">
                        <form
                            onSubmit={submitSearch}
                            className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px_180px_auto]"
                        >
                            <div className="relative">
                                <Search className="absolute top-2.5 left-3 size-4 text-slate-400" />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="pl-9"
                                    placeholder="Search title or description"
                                    aria-label="Search guidelines"
                                />
                            </div>
                            <select
                                className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                aria-label="Filter by category"
                                value={filters.category}
                                onChange={(event) =>
                                    router.get(
                                        '/board/guidelines',
                                        {
                                            ...filters,
                                            category: event.target.value,
                                        },
                                        { preserveScroll: true, replace: true },
                                    )
                                }
                            >
                                <option value="">All categories</option>
                                {categories.map((category) => (
                                    <option key={category} value={category}>
                                        {category}
                                    </option>
                                ))}
                            </select>
                            {canManage && (
                                <select
                                    className="h-10 rounded-md border border-input bg-background px-3 text-sm"
                                    aria-label="Filter by publication status"
                                    value={filters.status}
                                    onChange={(event) =>
                                        router.get(
                                            '/board/guidelines',
                                            {
                                                ...filters,
                                                status: event.target.value,
                                            },
                                            {
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        )
                                    }
                                >
                                    <option value="">All statuses</option>
                                    {['Draft', 'Published', 'Archived'].map(
                                        (status) => (
                                            <option key={status}>
                                                {status}
                                            </option>
                                        ),
                                    )}
                                </select>
                            )}
                            <Button
                                type="submit"
                                className="bg-[#00515F] hover:bg-[#003e49]"
                            >
                                Search
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                {canManage && (
                    <Card className="border-[#E8EEF0] shadow-sm">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base text-[#00515F]">
                                <Upload className="size-4" />
                                Publish a guideline
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={upload}
                                className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                            >
                                <Field
                                    label="Document title"
                                    error={uploadForm.errors.title}
                                >
                                    <Input
                                        value={uploadForm.data.title}
                                        onChange={(event) =>
                                            uploadForm.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        maxLength={255}
                                    />
                                </Field>
                                <Field
                                    label="Category"
                                    error={uploadForm.errors.category}
                                >
                                    <Input
                                        value={uploadForm.data.category}
                                        onChange={(event) =>
                                            uploadForm.setData(
                                                'category',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        maxLength={120}
                                    />
                                </Field>
                                <Field
                                    label="Version number"
                                    error={uploadForm.errors.version}
                                >
                                    <Input
                                        type="number"
                                        min={1}
                                        step={1}
                                        value={uploadForm.data.version}
                                        onChange={(event) =>
                                            uploadForm.setData(
                                                'version',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    label="Publication date"
                                    error={uploadForm.errors.publication_date}
                                >
                                    <Input
                                        type="date"
                                        value={uploadForm.data.publication_date}
                                        onChange={(event) =>
                                            uploadForm.setData(
                                                'publication_date',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Status"
                                    error={uploadForm.errors.status}
                                >
                                    <select
                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                        value={uploadForm.data.status}
                                        onChange={(event) =>
                                            uploadForm.setData(
                                                'status',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option>Draft</option>
                                        <option>Published</option>
                                        <option>Archived</option>
                                    </select>
                                </Field>
                                <Field
                                    label="PDF file (max 25 MB)"
                                    error={uploadForm.errors.file}
                                >
                                    <Input
                                        type="file"
                                        accept="application/pdf,.pdf"
                                        onChange={(event) =>
                                            uploadForm.setData(
                                                'file',
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        required
                                    />
                                </Field>
                                <div className="sm:col-span-2 xl:col-span-3">
                                    <Field
                                        label="Description"
                                        error={uploadForm.errors.description}
                                    >
                                        <textarea
                                            className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                            value={uploadForm.data.description}
                                            onChange={(event) =>
                                                uploadForm.setData(
                                                    'description',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={5000}
                                        />
                                    </Field>
                                </div>
                                <div className="sm:col-span-2 xl:col-span-3">
                                    <Button
                                        disabled={uploadForm.processing}
                                        className="bg-[#00515F] hover:bg-[#003e49]"
                                    >
                                        {uploadForm.processing
                                            ? 'Uploading…'
                                            : 'Upload guideline'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <section className="space-y-3">
                    <div className="flex items-end justify-between gap-3">
                        <div>
                            <p className="text-xs font-semibold tracking-[0.15em] text-[#00ADC5] uppercase">
                                Document library
                            </p>
                            <h2 className="mt-1 text-xl font-semibold text-[#00515F]">
                                {canManage
                                    ? 'Guidelines'
                                    : 'Published guidelines'}
                            </h2>
                        </div>
                        <label className="flex items-center gap-2 text-xs text-slate-500">
                            Sort
                            <select
                                className="h-9 rounded-md border border-input bg-white px-2 text-sm text-slate-700"
                                value={`${filters.sort}:${filters.direction}`}
                                onChange={(event) => {
                                    const [sort, direction] =
                                        event.target.value.split(':');
                                    router.get(
                                        '/board/guidelines',
                                        { ...filters, sort, direction },
                                        { preserveScroll: true, replace: true },
                                    );
                                }}
                            >
                                <option value="publication_date:desc">
                                    Publication date
                                </option>
                                <option value="updated_at:desc">
                                    Recently updated
                                </option>
                                <option value="title:asc">Title A–Z</option>
                            </select>
                        </label>
                    </div>
                    {documents.data.length ? (
                        <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                            {documents.data.map((document) => (
                                <Card
                                    key={document.id}
                                    className="border-[#E8EEF0] shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                                >
                                    <CardContent className="flex h-full flex-col p-5">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="rounded-xl bg-rose-50 p-3 text-rose-700">
                                                <FileText className="size-5" />
                                            </div>
                                            {canManage && (
                                                <span
                                                    className={`rounded-full px-2.5 py-1 text-xs font-medium ${document.status === 'Published' ? 'bg-emerald-50 text-emerald-700' : document.status === 'Draft' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600'}`}
                                                >
                                                    {document.status}
                                                </span>
                                            )}
                                        </div>
                                        <h3 className="mt-4 text-lg leading-snug font-semibold text-[#18343A]">
                                            {document.title}
                                        </h3>
                                        <p className="mt-2 line-clamp-3 min-h-12 text-sm text-slate-500">
                                            {document.description ||
                                                'Official EEC board reference document.'}
                                        </p>
                                        <div className="mt-4 flex flex-wrap gap-2 text-xs">
                                            <span className="rounded-full bg-cyan-50 px-2.5 py-1 font-medium text-[#00515F]">
                                                {document.category}
                                            </span>
                                            <span className="rounded-full bg-slate-100 px-2.5 py-1 text-slate-600">
                                                Version {document.version}
                                            </span>
                                        </div>
                                        <div className="mt-4 space-y-1.5 border-t border-[#E8EEF0] pt-3 text-xs text-slate-500">
                                            <p className="flex items-center gap-2">
                                                <CalendarDays className="size-3.5" />
                                                Published{' '}
                                                {document.publication_date
                                                    ? dateLabel(
                                                          document.publication_date,
                                                      )
                                                    : 'date not set'}
                                            </p>
                                            <p>
                                                Updated{' '}
                                                {dateLabel(
                                                    document.updated_at.slice(
                                                        0,
                                                        10,
                                                    ),
                                                )}{' '}
                                                ·{' '}
                                                {formatSize(document.file_size)}
                                            </p>
                                        </div>
                                        <div className="mt-auto flex flex-wrap gap-2 pt-5">
                                            <Button
                                                asChild
                                                className="bg-[#00515F] hover:bg-[#003e49]"
                                            >
                                                <a
                                                    href={document.viewUrl}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    <Eye className="mr-2 size-4" />
                                                    View document
                                                </a>
                                            </Button>
                                            <Button asChild variant="outline">
                                                <a href={document.downloadUrl}>
                                                    <Download className="mr-2 size-4" />
                                                    Download
                                                </a>
                                            </Button>
                                            {canManage && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    aria-expanded={
                                                        managingId ===
                                                        document.id
                                                    }
                                                    onClick={() =>
                                                        setManagingId(
                                                            managingId ===
                                                                document.id
                                                                ? null
                                                                : document.id,
                                                        )
                                                    }
                                                >
                                                    <Pencil className="mr-2 size-4" />
                                                    {managingId === document.id
                                                        ? 'Close'
                                                        : 'Manage'}
                                                </Button>
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    ) : (
                        <Card className="border-dashed border-[#D7E3E6]">
                            <CardContent className="flex flex-col items-center py-14 text-center">
                                <BookOpen className="size-9 text-[#00ADC5]" />
                                <p className="mt-3 font-medium text-[#18343A]">
                                    No guidelines found
                                </p>
                                <p className="mt-1 text-sm text-slate-500">
                                    {filters.search
                                        ? 'Try another search or category.'
                                        : canManage
                                          ? 'Upload a guideline to get started.'
                                          : 'Published reference documents will appear here.'}
                                </p>
                            </CardContent>
                        </Card>
                    )}
                    {canManage && managingDocument && (
                        <GuidelineManagePanel
                            key={`${managingDocument.id}-${managingDocument.version}`}
                            document={managingDocument}
                        />
                    )}
                    {documents.links.length > 3 && (
                        <nav
                            className="flex flex-wrap justify-end gap-1"
                            aria-label="Guideline pages"
                        >
                            {documents.links.map((link, index) => {
                                const label = link.label
                                    .replace(/<[^>]*>/g, '')
                                    .replace('&laquo;', '‹')
                                    .replace('&raquo;', '›');
                                return link.url ? (
                                    <Link
                                        key={`${index}-${label}`}
                                        href={link.url}
                                        preserveScroll
                                        className={`rounded-md border px-3 py-2 text-sm ${link.active ? 'border-[#00515F] bg-[#00515F] text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'}`}
                                    >
                                        {label}
                                    </Link>
                                ) : (
                                    <span
                                        key={`${index}-${label}`}
                                        className="rounded-md border border-slate-100 px-3 py-2 text-sm text-slate-300"
                                    >
                                        {label}
                                    </span>
                                );
                            })}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}

function GuidelineManagePanel({ document }: { document: Guideline }) {
    const detailsForm = useForm({
        title: document.title,
        description: document.description ?? '',
        category: document.category,
        publication_date: document.publication_date ?? '',
        status: document.status,
    });
    const versionForm = useForm({
        title: document.title,
        description: document.description ?? '',
        category: document.category,
        version: String(document.version + 1),
        publication_date: document.publication_date ?? '',
        status: document.status,
        file: null as File | null,
    });
    const baseUrl = `/board/guidelines/${document.id}`;

    const updateDetails = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        detailsForm.patch(baseUrl, { preserveScroll: true });
    };

    const uploadVersion = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        versionForm.post(`${baseUrl}/versions`, {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const removeVersion = (version: GuidelineVersion) => {
        if (
            window.confirm(
                `Delete version ${version.version} of "${document.title}"?`,
            )
        ) {
            router.delete(`/board/guidelines/${version.id}`, {
                preserveScroll: true,
            });
        }
    };

    return (
        <Card className="border-[#B8DDE2] shadow-sm">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base text-[#00515F]">
                    <Pencil className="size-4" />
                    Manage {document.title}
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-6">
                <form
                    onSubmit={updateDetails}
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <Field
                        label="Document title"
                        error={detailsForm.errors.title}
                    >
                        <Input
                            value={detailsForm.data.title}
                            onChange={(event) =>
                                detailsForm.setData('title', event.target.value)
                            }
                            required
                            maxLength={255}
                        />
                    </Field>
                    <Field label="Category" error={detailsForm.errors.category}>
                        <Input
                            value={detailsForm.data.category}
                            onChange={(event) =>
                                detailsForm.setData(
                                    'category',
                                    event.target.value,
                                )
                            }
                            required
                            maxLength={120}
                        />
                    </Field>
                    <Field
                        label="Publication date"
                        error={detailsForm.errors.publication_date}
                    >
                        <Input
                            type="date"
                            value={detailsForm.data.publication_date}
                            onChange={(event) =>
                                detailsForm.setData(
                                    'publication_date',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field label="Status" error={detailsForm.errors.status}>
                        <select
                            className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                            value={detailsForm.data.status}
                            onChange={(event) =>
                                detailsForm.setData(
                                    'status',
                                    event.target.value as GuidelineStatus,
                                )
                            }
                        >
                            <option>Draft</option>
                            <option>Published</option>
                            <option>Archived</option>
                        </select>
                    </Field>
                    <div className="sm:col-span-2 xl:col-span-3">
                        <Field
                            label="Description"
                            error={detailsForm.errors.description}
                        >
                            <textarea
                                className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                value={detailsForm.data.description}
                                onChange={(event) =>
                                    detailsForm.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                maxLength={5000}
                            />
                        </Field>
                    </div>
                    <div className="sm:col-span-2 xl:col-span-3">
                        <Button
                            disabled={detailsForm.processing}
                            className="bg-[#00515F] hover:bg-[#003e49]"
                        >
                            Save details
                        </Button>
                    </div>
                </form>

                <div className="grid gap-6 border-t border-[#E8EEF0] pt-6 xl:grid-cols-2">
                    <form
                        onSubmit={uploadVersion}
                        className="grid gap-4 sm:grid-cols-2"
                    >
                        <h3 className="flex items-center gap-2 font-semibold text-[#18343A] sm:col-span-2">
                            <Upload className="size-4 text-[#00ADC5]" />
                            Upload a replacement version
                        </h3>
                        <Field
                            label="New version number"
                            error={versionForm.errors.version}
                        >
                            <Input
                                type="number"
                                min={document.version + 1}
                                step={1}
                                value={versionForm.data.version}
                                onChange={(event) =>
                                    versionForm.setData(
                                        'version',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field
                            label="PDF file (max 25 MB)"
                            error={versionForm.errors.file}
                        >
                            <Input
                                type="file"
                                accept="application/pdf,.pdf"
                                onChange={(event) =>
                                    versionForm.setData(
                                        'file',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field
                            label="Document title"
                            error={versionForm.errors.title}
                        >
                            <Input
                                value={versionForm.data.title}
                                onChange={(event) =>
                                    versionForm.setData(
                                        'title',
                                        event.target.value,
                                    )
                                }
                                required
                                maxLength={255}
                            />
                        </Field>
                        <Field
                            label="Category"
                            error={versionForm.errors.category}
                        >
                            <Input
                                value={versionForm.data.category}
                                onChange={(event) =>
                                    versionForm.setData(
                                        'category',
                                        event.target.value,
                                    )
                                }
                                required
                                maxLength={120}
                            />
                        </Field>
                        <Field
                            label="Publication date"
                            error={versionForm.errors.publication_date}
                        >
                            <Input
                                type="date"
                                value={versionForm.data.publication_date}
                                onChange={(event) =>
                                    versionForm.setData(
                                        'publication_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Status" error={versionForm.errors.status}>
                            <select
                                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                value={versionForm.data.status}
                                onChange={(event) =>
                                    versionForm.setData(
                                        'status',
                                        event.target.value as GuidelineStatus,
                                    )
                                }
                            >
                                <option>Draft</option>
                                <option>Published</option>
                                <option>Archived</option>
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field
                                label="Description"
                                error={versionForm.errors.description}
                            >
                                <textarea
                                    className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                    value={versionForm.data.description}
                                    onChange={(event) =>
                                        versionForm.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={5000}
                                />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Button
                                disabled={versionForm.processing}
                                className="bg-[#00515F] hover:bg-[#003e49]"
                            >
                                Upload new version
                            </Button>
                        </div>
                    </form>

                    <div className="space-y-3">
                        <h3 className="flex items-center gap-2 font-semibold text-[#18343A]">
                            <History className="size-4 text-[#00ADC5]" />
                            Version history
                        </h3>
                        <div className="space-y-2">
                            {document.versions.map((version) => (
                                <div
                                    key={version.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#E8EEF0] p-3"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-[#18343A]">
                                            Version {version.version}
                                            {version.is_current
                                                ? ' · Current'
                                                : ''}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {version.status}
                                            {version.publication_date
                                                ? ` · Published ${dateLabel(version.publication_date)}`
                                                : ''}
                                            {' · '}
                                            {formatSize(version.file_size)}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={version.viewUrl}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                <Eye className="mr-1.5 size-3.5" />
                                                View
                                            </a>
                                        </Button>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a href={version.downloadUrl}>
                                                <Download className="mr-1.5 size-3.5" />
                                                Download
                                            </a>
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={`Delete version ${version.version}`}
                                            onClick={() =>
                                                removeVersion(version)
                                            }
                                        >
                                            <Trash2 className="size-3.5 text-rose-600" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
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
        <div className="space-y-1.5">
            <Label>{label}</Label>
            {children}
            {error && <p className="text-xs text-rose-600">{error}</p>}
        </div>
    );
}

function dateLabel(value: string): string {
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);
    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleDateString(undefined, {
              year: 'numeric',
              month: 'short',
              day: 'numeric',
          });
}

function formatSize(bytes: number): string {
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
