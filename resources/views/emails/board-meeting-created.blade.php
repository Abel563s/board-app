@php
    $chairpersonNames = $meeting->chairpersons->pluck('name')->filter()->all();

    if ($meeting->chairperson?->full_name) {
        $chairpersonNames[] = $meeting->chairperson->full_name;
    }

    $chairpersonNames = array_values(array_unique($chairpersonNames));
    $venue = $meeting->venue ?: $meeting->location;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New Board Meeting Scheduled</title>
</head>
<body style="margin:0;padding:24px;background-color:#f3f7f8;font-family:Arial,Helvetica,sans-serif;color:#20373b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:680px;margin:0 auto;background:#ffffff;border:1px solid #dce8e9;border-radius:12px;overflow:hidden;">
        <tr>
            <td style="padding:24px 32px;background:#00515f;color:#ffffff;">
                <p style="margin:0;font-size:12px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:#b9edf2;">Ethiopian Engineering Corporation</p>
                <h1 style="margin:10px 0 0;font-size:24px;line-height:1.3;">Board Meeting Notice</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 32px 12px;font-size:15px;line-height:1.7;">
                <p style="margin:0 0 14px;">Dear {{ $recipientName }},</p>
                <p style="margin:0 0 14px;">You are hereby notified that a new board meeting has been scheduled. Please find the meeting details below.</p>
                <p style="margin:0 0 14px;">Kindly review the meeting information and make the necessary arrangements to attend.</p>
                <p style="margin:0;">We look forward to your participation.</p>
            </td>
        </tr>
        <tr>
            <td style="padding:16px 32px 24px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #dce8e9;border-radius:8px;">
                    <tr>
                        <td colspan="2" style="padding:16px 18px;background:#f3fafb;border-bottom:1px solid #dce8e9;">
                            <h2 style="margin:0;color:#00515f;font-size:19px;line-height:1.4;">{{ $meeting->title }}</h2>
                        </td>
                    </tr>
                    @if ($meeting->reference_number)
                        <tr><td style="width:34%;padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Reference</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ $meeting->reference_number }}</td></tr>
                    @endif
                    <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Date</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ $meeting->meeting_date->format('l, F j, Y') }}</td></tr>
                    <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Time</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ \Illuminate\Support\Carbon::parse($meeting->start_time)->format('g:i A') }}@if ($meeting->end_time) – {{ \Illuminate\Support\Carbon::parse($meeting->end_time)->format('g:i A') }}@endif</td></tr>
                    @if ($meeting->sub_committee)
        <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Sub Committee</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ $meeting->sub_committee }}</td></tr>
    @endif
    @if ($meeting->meeting_type)
                        <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Meeting type</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ $meeting->meeting_type }}</td></tr>
                    @endif
                    @if ($venue)
                        <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Venue / location</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ $venue }}</td></tr>
                    @endif
                    @if ($meeting->committee?->name)
                        <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Board / committee</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ $meeting->committee->name }}</td></tr>
                    @endif
                    @if (count($chairpersonNames))
                        <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;border-bottom:1px solid #edf2f2;">Chairperson(s)</td><td style="padding:11px 18px;font-size:14px;border-bottom:1px solid #edf2f2;">{{ implode(', ', $chairpersonNames) }}</td></tr>
                    @endif
                    @if ($meeting->secretary?->name)
                        <tr><td style="padding:11px 18px;color:#64777a;font-size:13px;">Organizer</td><td style="padding:11px 18px;font-size:14px;">{{ $meeting->secretary->name }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
        @if ($meeting->description)
            <tr>
                <td style="padding:0 32px 20px;">
                    <h3 style="margin:0 0 6px;color:#00515f;font-size:15px;">Meeting description</h3>
                    <p style="margin:0;font-size:14px;line-height:1.7;white-space:pre-line;">{{ $meeting->description }}</p>
                </td>
            </tr>
        @endif
        @if ($meeting->agendas->isNotEmpty())
            <tr>
                <td style="padding:0 32px 20px;">
                    <h3 style="margin:0 0 6px;color:#00515f;font-size:15px;">Agenda</h3>
                    <ul style="margin:0;padding-left:20px;font-size:14px;line-height:1.7;">
                        @foreach ($meeting->agendas as $agenda)
                            <li>{{ $agenda->title }}</li>
                        @endforeach
                    </ul>
                </td>
            </tr>
        @endif
        @if ($meeting->special_instructions)
            <tr>
                <td style="padding:0 32px 20px;">
                    <h3 style="margin:0 0 6px;color:#00515f;font-size:15px;">Additional information</h3>
                    <p style="margin:0;font-size:14px;line-height:1.7;white-space:pre-line;">{{ $meeting->special_instructions }}</p>
                </td>
            </tr>
        @endif
        <tr>
            <td align="center" style="padding:8px 32px 30px;">
                <a href="{{ $meetingUrl }}" style="display:inline-block;padding:13px 22px;background:#00adc5;border-radius:6px;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;">View Meeting Details</a>
            </td>
        </tr>
        <tr>
            <td style="padding:18px 32px;background:#f3f7f8;border-top:1px solid #dce8e9;font-size:13px;line-height:1.6;color:#53686c;">
                <p style="margin:0;">Best regards,<br><strong style="color:#00515f;">Ethiopian Engineering Corporation (EEC)</strong><br>Board Meeting Management System</p>
            </td>
        </tr>
    </table>
</body>
</html>
