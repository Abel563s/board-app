import { Head, Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Result = Record<string, Array<Record<string, string | number>>>;

export default function BoardSearch({ query, results }: { query: string; results: Result }) {
    const groups = [
        { key: 'meetings', title: 'Meetings', href: (item: Record<string, string | number>) => `/board/meetings/${item.id}`, label: (item: Record<string, string | number>) => `${item.title} · ${item.reference_number}` },
        { key: 'members', title: 'Board Members', href: () => '/board/members', label: (item: Record<string, string | number>) => `${item.full_name} · ${item.member_id}` },
        { key: 'resolutions', title: 'Resolutions', href: () => '/board/resolutions', label: (item: Record<string, string | number>) => `${item.title} · ${item.reference_number}` },
        { key: 'actions', title: 'Action Items', href: () => '/board/actions', label: (item: Record<string, string | number>) => `${item.description} · ${item.reference_number}` },
        { key: 'documents', title: 'Documents', href: (item: Record<string, string | number>) => `/board/meetings/${item.meeting_id}/documents`, label: (item: Record<string, string | number>) => `${item.title} · ${item.reference_number}` },
    ];

    return (
        <>
            <Head title="Global Search" />
            <div className="space-y-5 p-4 md:p-6">
                <div><h1 className="text-2xl font-semibold text-[#00515F]">Global Search</h1><p className="text-sm text-muted-foreground">Search is filtered to records you are authorized to access.</p></div>
                <form action="/board/search" method="get" className="relative max-w-2xl"><Search className="absolute left-3 top-2.5 size-4 text-muted-foreground" /><Input name="q" defaultValue={query} placeholder="Meetings, members, agendas, decisions, actions, documents..." className="pl-9" /></form>
                {query && groups.map((group) => {
                    const items = results[group.key] ?? [];
                    return <Card key={group.key}><CardHeader><CardTitle className="text-base">{group.title} <span className="text-sm font-normal text-muted-foreground">({items.length})</span></CardTitle></CardHeader><CardContent className="space-y-2">{items.map((item, index) => <Link key={item.id ?? index} href={group.href(item)} className="block rounded-md border p-3 text-sm hover:bg-muted/40">{group.label(item)}</Link>)}{!items.length && <p className="text-sm text-muted-foreground">No matching records.</p>}</CardContent></Card>;
                })}
                {!query && <Card><CardContent className="py-12 text-center text-sm text-muted-foreground">Enter a search term to find authorized board records.</CardContent></Card>}
            </div>
        </>
    );
}
