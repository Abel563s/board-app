import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

type Meeting = { id: number; title: string; reference_number: string; meeting_date: string; start_time: string; status: string; format: string; committee: { name: string } | null };

export default function BoardCalendar({ month, meetings }: { month: string; meetings: Meeting[] }) {
    const first = new Date(`${month}-01T00:00:00`);
    const firstDay = new Date(first.getFullYear(), first.getMonth(), 1).getDay();
    const daysInMonth = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    const cells = [...Array(firstDay).fill(null), ...Array.from({ length: daysInMonth }, (_, index) => index + 1)];
    while (cells.length % 7) cells.push(null);
    const byDate = new Map<string, Meeting[]>();
    meetings.forEach((meeting) => {
        const key = meeting.meeting_date.slice(0, 10);
        byDate.set(key, [...(byDate.get(key) ?? []), meeting]);
    });

    const shiftMonth = (amount: number) => {
        const next = new Date(first.getFullYear(), first.getMonth() + amount, 1);
        const value = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`;
        router.get('/board/calendar', { month: value }, { preserveState: true });
    };

    return (
        <>
            <Head title="Board Calendar" />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <div><h1 className="text-2xl font-semibold text-[#00515F]">Board Calendar</h1><p className="text-sm text-muted-foreground">Authorized board and committee meeting schedule.</p></div>
                    <div className="flex items-center gap-2"><Button variant="outline" size="icon" onClick={() => shiftMonth(-1)} aria-label="Previous month"><ChevronLeft className="size-4" /></Button><span className="min-w-36 text-center font-medium">{first.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}</span><Button variant="outline" size="icon" onClick={() => shiftMonth(1)} aria-label="Next month"><ChevronRight className="size-4" /></Button></div>
                </div>
                <Card><CardHeader><CardTitle className="text-base">Monthly schedule</CardTitle></CardHeader><CardContent>
                    <div className="grid grid-cols-7 border-l border-t text-xs">
                        {['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'].map((day) => <div key={day} className="border-b border-r p-2 text-center font-medium text-white" style={{ background: "#00ADC5" }}>{day.slice(0, 3)}</div>)}
                        {cells.map((day, index) => {
                            const key = day ? `${month}-${String(day).padStart(2, '0')}` : '';
                            const dayMeetings = byDate.get(key) ?? [];
                            return <div key={`${key}-${index}`} className="min-h-28 border-b border-r p-1.5 sm:min-h-36"><span className={`text-xs ${day === new Date().getDate() && month === new Date().toISOString().slice(0, 7) ? 'rounded-full bg-[#00515F] px-2 py-1 text-white' : 'text-muted-foreground'}`}>{day ?? ''}</span><div className="mt-1 space-y-1">{dayMeetings.map((meeting) => <a key={meeting.id} href={`/board/meetings/${meeting.id}`} className="block rounded border border-cyan-100 bg-cyan-50 p-1 text-[10px] leading-tight text-[#00515F] sm:text-xs"><span className="font-semibold">{meeting.start_time.slice(0, 5)}</span> {meeting.title}<Badge variant="secondary" className="mt-1 hidden text-[9px] sm:inline-flex">{meeting.status}</Badge></a>)}</div></div>;
                        })}
                    </div>
                </CardContent></Card>
            </div>
        </>
    );
}
