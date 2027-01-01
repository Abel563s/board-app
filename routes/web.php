<?php

use App\Http\Controllers\BoardCalendarController;
use App\Http\Controllers\BoardDashboardController;
use App\Http\Controllers\BoardDocumentController;
use App\Http\Controllers\BoardGuidelineController;
use App\Http\Controllers\BoardMeetingController;
use App\Http\Controllers\BoardMemberController;
use App\Http\Controllers\BoardNotificationController;
use App\Http\Controllers\BoardReportController;
use App\Http\Controllers\BoardSearchController;
use App\Http\Controllers\MeetingAgendaController;
use App\Http\Controllers\MeetingAttendanceController;
use App\Http\Controllers\MeetingMinuteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if ($request->user()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', BoardDashboardController::class)
        ->middleware('can:dashboard.view')
        ->name('dashboard');

    Route::prefix('board')->name('board.')->group(function () {
        Route::get('guidelines', [BoardGuidelineController::class, 'index'])
            ->middleware('can:guidelines.view')->name('guidelines.index');
        Route::post('guidelines', [BoardGuidelineController::class, 'store'])
            ->middleware('can:guidelines.manage')->name('guidelines.store');
        Route::get('guidelines/{guideline}/view', [BoardGuidelineController::class, 'viewer'])
            ->middleware('can:guidelines.view')->name('guidelines.viewer');
        Route::get('guidelines/{guideline}/file', [BoardGuidelineController::class, 'file'])
            ->middleware('can:guidelines.view')->name('guidelines.file');
        Route::get('guidelines/{guideline}/download', [BoardGuidelineController::class, 'download'])
            ->middleware('can:guidelines.view')->name('guidelines.download');
        Route::post('guidelines/{guideline}/versions', [BoardGuidelineController::class, 'storeVersion'])
            ->middleware('can:guidelines.manage')->name('guidelines.versions.store');
        Route::patch('guidelines/{guideline}', [BoardGuidelineController::class, 'update'])
            ->middleware('can:guidelines.manage')->name('guidelines.update');
        Route::delete('guidelines/{guideline}', [BoardGuidelineController::class, 'destroy'])
            ->middleware('can:guidelines.manage')->name('guidelines.destroy');

        Route::get('calendar', BoardCalendarController::class)->middleware('can:calendar.view')->name('calendar.index');
        Route::get('search', BoardSearchController::class)->middleware('can:meetings.view')->name('search');
        Route::get('reports', [BoardReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
        Route::get('reports/export', [BoardReportController::class, 'export'])->middleware('can:reports.view')->name('reports.export');
        Route::get('notifications', [BoardNotificationController::class, 'index'])
            ->middleware('can:notifications.view')->name('notifications.index');
        Route::patch('notifications/{notification}/read', [BoardNotificationController::class, 'markRead'])
            ->middleware('can:notifications.view')->name('notifications.read');
        Route::post('notifications/read-all', [BoardNotificationController::class, 'markAllRead'])
            ->middleware('can:notifications.view')->name('notifications.read-all');
        Route::get('meetings', [BoardMeetingController::class, 'index'])
            ->middleware('can:meetings.view')->name('meetings.index');
        Route::get('meetings/create', [BoardMeetingController::class, 'create'])
            ->middleware('can:meetings.manage')->name('meetings.create');
        Route::post('meetings', [BoardMeetingController::class, 'store'])
            ->middleware('can:meetings.manage')->name('meetings.store');
        Route::get('meetings/{meeting}', [BoardMeetingController::class, 'show'])
            ->middleware('can:meetings.view')->name('meetings.show');
        Route::patch('meetings/{meeting}/invitation', [BoardMeetingController::class, 'respondToInvitation'])
            ->middleware('can:meetings.view')->name('meetings.invitation.respond');
        Route::patch('meetings/{meeting}', [BoardMeetingController::class, 'update'])
            ->middleware('can:meetings.manage')->name('meetings.update');
        Route::delete('meetings/{meeting}', [BoardMeetingController::class, 'destroy'])
            ->middleware('can:meetings.manage')->name('meetings.destroy');

        Route::get('meetings/{meeting}/agenda', [MeetingAgendaController::class, 'index'])
            ->middleware('can:meetings.view')->name('meetings.agenda.index');
        Route::post('meetings/{meeting}/agenda', [MeetingAgendaController::class, 'store'])
            ->middleware('can:agendas.manage')->name('meetings.agenda.store');
        Route::patch('meetings/{meeting}/agenda/reorder', [MeetingAgendaController::class, 'reorder'])
            ->middleware('can:agendas.manage')->name('meetings.agenda.reorder');
        Route::patch('meetings/{meeting}/agenda/{agenda}', [MeetingAgendaController::class, 'update'])
            ->middleware('can:agendas.manage')->name('meetings.agenda.update');
        Route::delete('meetings/{meeting}/agenda/{agenda}', [MeetingAgendaController::class, 'destroy'])
            ->middleware('can:agendas.manage')->name('meetings.agenda.destroy');

        Route::get('meetings/{meeting}/documents', [BoardDocumentController::class, 'index'])
            ->middleware('can:documents.view')->name('meetings.documents.index');
        Route::post('meetings/{meeting}/documents', [BoardDocumentController::class, 'store'])
            ->middleware('can:documents.manage')->name('meetings.documents.store');
        Route::delete('meetings/{meeting}/documents/{document}', [BoardDocumentController::class, 'destroy'])
            ->middleware('can:documents.manage')->name('meetings.documents.destroy');
        Route::get('documents/{document}/download', [BoardDocumentController::class, 'download'])
            ->middleware('can:documents.view')->name('documents.download');

        Route::get('meetings/{meeting}/attendance', [MeetingAttendanceController::class, 'index'])
            ->middleware('can:attendance.manage')->name('meetings.attendance.index');
        Route::put('meetings/{meeting}/attendance', [MeetingAttendanceController::class, 'update'])
            ->middleware('can:attendance.manage')->name('meetings.attendance.update');

        Route::get('meetings/{meeting}/minutes', [MeetingMinuteController::class, 'index'])
            ->middleware('can:minutes.view')->name('meetings.minutes.index');
        Route::post('meetings/{meeting}/minutes', [MeetingMinuteController::class, 'save'])
            ->middleware('can:minutes.manage')->name('meetings.minutes.save');
        Route::post('meetings/{meeting}/minutes/submit', [MeetingMinuteController::class, 'submit'])
            ->middleware('can:minutes.manage')->name('meetings.minutes.submit');
        Route::post('meetings/{meeting}/minutes/review', [MeetingMinuteController::class, 'review'])
            ->middleware('can:minutes.review')->name('meetings.minutes.review');

        Route::get('members', [BoardMemberController::class, 'index'])
            ->middleware('can:roles.manage')->name('members.index');
        Route::post('members', [BoardMemberController::class, 'store'])
            ->middleware('can:roles.manage')->name('members.store');
        Route::patch('members/{member}', [BoardMemberController::class, 'update'])
            ->middleware('can:roles.manage')->name('members.update');
        Route::delete('members/{id}', [BoardMemberController::class, 'destroy'])
            ->middleware('can:roles.manage')->name('members.destroy');
    });
});

require __DIR__.'/settings.php';
