import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, FileUp, LockKeyhole } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';

type DocumentRecord = {
    id: number;
    reference_number: string;
    title: string;
    category: string;
    confidentiality: string;
    original_name: string;
    file_size: number;
    created_at: string;
};

export default function MeetingDocuments({ meeting, documents, canManage, canManageConfidential }: { meeting: { id: number; title: string; reference_number: string }; documents: DocumentRecord[]; canManage: boolean; canManageConfidential: boolean }) {
    const form = useForm({ title: '', category: 'Board Papers', agenda_id: '', department: '', confidentiality: 'Internal', file: null as File | null });
    const upload = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(`/board/meetings/${meeting.id}/documents`, { forceFormData: true, onSuccess: () => form.reset() });
    };

    return (
        <>
            <Head title={`Documents · ${meeting.title}`} />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center gap-3">
                    <Button asChild size="icon" variant="ghost"><Link href={`/board/meetings/${meeting.id}`}><ArrowLeft className="size-4" /></Link></Button>
                    <div><p className="font-mono text-xs text-muted-foreground">{meeting.reference_number}</p><h1 className="text-2xl font-semibold text-[#00515F]">Meeting Papers</h1></div>
                </div>
                <Card>
                    <CardHeader><CardTitle>Secure document repository</CardTitle></CardHeader>
                    <CardContent className="space-y-3">
                        {documents.map((document) => (
                            <div key={document.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-md bg-cyan-50 p-2 text-[#00515F]"><LockKeyhole className="size-4" /></div>
                                    <div><p className="font-medium">{document.title}</p><p className="text-xs text-muted-foreground">{document.reference_number} · {document.category} · {(document.file_size / 1024 / 1024).toFixed(1)} MB</p></div>
                                </div>
                                <div className="flex items-center gap-2"><Badge variant={document.confidentiality === 'Confidential' ? 'destructive' : 'secondary'}>{document.confidentiality}</Badge><Button asChild variant="outline" size="sm"><a href={`/board/documents/${document.id}/download`}><Download className="mr-2 size-4" />Download</a></Button></div>
                            </div>
                        ))}
                        {!documents.length && <p className="py-5 text-center text-sm text-muted-foreground">No authorized documents are available for this meeting.</p>}
                    </CardContent>
                </Card>
                {canManage && <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><FileUp className="size-4" />Upload board paper</CardTitle></CardHeader>
                    <CardContent>
                        <form onSubmit={upload} className="grid gap-4 md:grid-cols-2">
                            <UploadField label="Document title" error={form.errors.title}><Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required /></UploadField>
                            <UploadField label="Category" error={form.errors.category}><select className="h-9 rounded-md border bg-transparent px-3 text-sm" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>{['Board Papers','Management Reports','Financial Reports','Strategic Documents','Project Reports','Risk Reports','Legal Documents','Previous Meeting Minutes','Presentations','Other Supporting Documents'].map((value) => <option key={value}>{value}</option>)}</select></UploadField>
                            <UploadField label="Department" error={form.errors.department}><Input value={form.data.department} onChange={(e) => form.setData('department', e.target.value)} /></UploadField>
                            <UploadField label="Confidentiality" error={form.errors.confidentiality}><select className="h-9 rounded-md border bg-transparent px-3 text-sm" value={form.data.confidentiality} onChange={(e) => form.setData('confidentiality', e.target.value)}>{['Internal', ...(canManageConfidential ? ['Restricted','Confidential'] : [])].map((value) => <option key={value}>{value}</option>)}</select></UploadField>
                            <div className="md:col-span-2"><UploadField label="PDF, Word, Excel or PowerPoint (max 25 MB)" error={form.errors.file}><Input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} required /></UploadField></div>
                            <div className="md:col-span-2"><Button type="submit" disabled={form.processing} className="bg-[#00515F]">{form.processing ? 'Uploading...' : 'Upload securely'}</Button></div>
                        </form>
                    </CardContent>
                </Card>}
            </div>
        </>
    );
}

function UploadField({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return <div className="space-y-2"><Label>{label}</Label>{children}{error && <p className="text-xs text-red-600">{error}</p>}</div>;
}
