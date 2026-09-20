<?php

use App\Http\Controllers\Api\AcademicController;
use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\AssignmentController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\ClassController;
use App\Http\Controllers\Api\CommunicationController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\GalleryController;
use App\Http\Controllers\Api\GradeController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MessengerController;
use App\Http\Controllers\Api\ParentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\TeacherController;
use App\Http\Controllers\Api\TransportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes — 1:1 mirror of the Node/Express backend
|--------------------------------------------------------------------------
| Same paths, same JSON shapes, same RBAC rules. The React frontend talks
| to this exactly as it did to Express, so nothing on the client changes.
| Laravel automatically prefixes this file with /api and applies the api
| middleware group.
*/

Route::middleware('throttle:api')->group(function () {

    /* ---------------- Auth (stricter rate limit) ---------------- */
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth');
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth.api');
        Route::post('refresh-token', [AuthController::class, 'refreshToken']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth');
        Route::get('me', [AuthController::class, 'me'])->middleware('auth.api');
    });

    /* ---------------- /me ---------------- */
    Route::prefix('me')->middleware('auth.api')->group(function () {
        Route::get('grades', [MeController::class, 'myGrades']);
        Route::get('attendance', [MeController::class, 'myAttendance']);
        Route::get('children', [MeController::class, 'myChildren']);
    });

    /* ---------------- Students ---------------- */
    Route::prefix('students')->middleware('auth.api')->group(function () {
        Route::get('/', [StudentController::class, 'list'])->middleware('permission:students,read');
        Route::get('options', [StudentController::class, 'options'])->middleware('permission:students,read');
        Route::get('{id}', [StudentController::class, 'getById'])->middleware('permission:students,read');
        Route::post('/', [StudentController::class, 'create'])->middleware('permission:students,create');
        Route::put('{id}', [StudentController::class, 'update'])->middleware('permission:students,update');
        Route::delete('{id}', [StudentController::class, 'remove'])->middleware('permission:students,delete');
        Route::get('grades/recent', [StudentController::class, 'recentGrades'])->middleware('permission:students,read');
        Route::get('attendance/recent', [StudentController::class, 'recentAttendance'])->middleware('permission:students,read');
        Route::get('{id}/grades', [StudentController::class, 'getGrades'])->middleware('permission:students,read');
        Route::get('{id}/attendance', [StudentController::class, 'getAttendance'])->middleware('permission:students,read');
        Route::post('bulk-import', [StudentController::class, 'bulkImport'])->middleware('permission:students,bulkImport');
    });

    /* ---------------- Teachers ---------------- */
    Route::prefix('teachers')->middleware('auth.api')->group(function () {
        Route::get('/', [TeacherController::class, 'list'])->middleware('permission:teachers,read');
        Route::get('{id}', [TeacherController::class, 'getById'])->middleware('permission:teachers,read');
        Route::post('/', [TeacherController::class, 'create'])->middleware('permission:teachers,create');
        Route::put('{id}', [TeacherController::class, 'update'])->middleware('permission:teachers,update');
        Route::delete('{id}', [TeacherController::class, 'remove'])->middleware('permission:teachers,delete');
        Route::get('{id}/classes', [TeacherController::class, 'getClasses'])->middleware('permission:teachers,read');
        Route::get('{id}/subjects', [TeacherController::class, 'getSubjects'])->middleware('permission:teachers,read');
    });

    /* ---------------- Classes ---------------- */
    Route::prefix('classes')->middleware('auth.api')->group(function () {
        Route::get('/', [ClassController::class, 'list'])->middleware('permission:classes,read');
        Route::get('{id}', [ClassController::class, 'getById'])->middleware('permission:classes,read');
        Route::post('/', [ClassController::class, 'create'])->middleware('permission:classes,create');
        Route::put('{id}', [ClassController::class, 'update'])->middleware('permission:classes,update');
        Route::delete('{id}', [ClassController::class, 'remove'])->middleware('permission:classes,delete');
        Route::get('{id}/students', [ClassController::class, 'getStudents'])->middleware('permission:classes,read');
        Route::get('{id}/schedule', [ClassController::class, 'getSchedule'])->middleware('permission:classes,read');
        Route::get('{id}/performance', [ClassController::class, 'getPerformance'])->middleware('permission:classes,read');
        Route::get('{id}/teachers', [ClassController::class, 'listClassTeachers'])->middleware('permission:classes,read');
        Route::post('{id}/teachers', [ClassController::class, 'addClassTeacher'])->middleware('permission:classes,update');
        Route::put('teachers/{id}', [ClassController::class, 'updateClassTeacher'])->middleware('permission:classes,update');
        Route::delete('teachers/{id}', [ClassController::class, 'removeClassTeacher'])->middleware('permission:classes,update');
    });

    /* ---------------- Subjects ---------------- */
    Route::prefix('subjects')->middleware('auth.api')->group(function () {
        Route::get('/', [SubjectController::class, 'list'])->middleware('permission:subjects,read');
        Route::post('/', [SubjectController::class, 'create'])->middleware('permission:subjects,create');
        Route::put('{id}', [SubjectController::class, 'update'])->middleware('permission:subjects,update');
        Route::delete('{id}', [SubjectController::class, 'remove'])->middleware('permission:subjects,delete');
    });

    /* ---------------- Grades ---------------- */
    Route::prefix('grades')->middleware('auth.api')->group(function () {
        Route::get('/', [GradeController::class, 'list'])->middleware('permission:grades,read');
        Route::post('/', [GradeController::class, 'create'])->middleware('permission:grades,create');
        Route::post('bulk', [GradeController::class, 'bulkEntry'])->middleware('permission:grades,create');
        Route::get('transcript/{studentId}', [GradeController::class, 'transcript'])->middleware('permission:grades,read');
        Route::get('class-performance/{classId}', [GradeController::class, 'classPerformance'])->middleware('permission:grades,read');
        Route::put('{id}', [GradeController::class, 'update'])->middleware('permission:grades,update');
        Route::delete('{id}', [GradeController::class, 'remove'])->middleware('permission:grades,delete');
    });

    /* ---------------- Attendance ---------------- */
    Route::prefix('attendance')->middleware('auth.api')->group(function () {
        Route::get('/', [AttendanceController::class, 'list'])->middleware('permission:attendance,read');
        Route::post('/', [AttendanceController::class, 'mark'])->middleware('permission:attendance,create');
        Route::get('student/{studentId}', [AttendanceController::class, 'forStudent'])->middleware('permission:attendance,read');
        Route::get('class/{classId}', [AttendanceController::class, 'classReport'])->middleware('permission:attendance,read');
        Route::get('analytics', [AttendanceController::class, 'analytics'])->middleware('permission:attendance,read');
    });

    /* ---------------- Assignments ---------------- */
    Route::prefix('assignments')->middleware('auth.api')->group(function () {
        Route::get('/', [AssignmentController::class, 'list'])->middleware('permission:assignments,read');
        Route::post('/', [AssignmentController::class, 'create'])->middleware('permission:assignments,create');
        Route::get('{id}/submissions', [AssignmentController::class, 'getSubmissions'])->middleware('permission:assignments,read');
        Route::post('{id}/submit', [AssignmentController::class, 'submit'])->middleware('permission:assignments,submit');
        Route::match(['post', 'put'], '{id}/grade/{submissionId?}', [AssignmentController::class, 'grade'])->middleware('permission:assignments,grade');
        Route::put('{id}', [AssignmentController::class, 'update'])->middleware('permission:assignments,update');
        Route::delete('{id}', [AssignmentController::class, 'remove'])->middleware('permission:assignments,delete');
    });

    /* ---------------- Communications (announcements, messages, notifications) ---------------- */
    Route::prefix('communications')->middleware('auth.api')->group(function () {
        Route::get('announcements', [CommunicationController::class, 'listAnnouncements'])->middleware('permission:announcements,read');
        Route::post('announcements', [CommunicationController::class, 'createAnnouncement'])->middleware('permission:announcements,create');
        Route::put('announcements/{id}', [CommunicationController::class, 'updateAnnouncement'])->middleware('permission:announcements,update');
        Route::delete('announcements/{id}', [CommunicationController::class, 'deleteAnnouncement'])->middleware('permission:announcements,delete');

        Route::get('messages', [CommunicationController::class, 'listMessages'])->middleware('permission:messages,read');
        Route::post('messages', [CommunicationController::class, 'createMessage'])->middleware('permission:messages,create');
        Route::get('recipients', [CommunicationController::class, 'searchRecipients'])->middleware('permission:messages,read');

        Route::get('notifications', [CommunicationController::class, 'listNotifications']);
        Route::put('notifications/{id}/read', [CommunicationController::class, 'markNotificationRead']);
    });

    /* ---------------- Reports ---------------- */
    Route::prefix('reports')->middleware('auth.api')->group(function () {
        Route::get('export', [ReportController::class, 'exportData'])->middleware('permission:reports,export');
        Route::get('class-performance', [ReportController::class, 'classPerformance'])->middleware('permission:reports,read');
        Route::get('student-progress', [ReportController::class, 'studentProgress'])->middleware('permission:reports,read');
        Route::get('grade-distribution', [ReportController::class, 'gradeDistribution'])->middleware('permission:reports,read');

        // Report-page analytics (shapes match frontend/src/api/reports.ts)
        Route::get('academic/summary', [ReportController::class, 'academicSummary'])->middleware('permission:reports,read');
        Route::get('academic/student-performance', [ReportController::class, 'studentPerformance'])->middleware('permission:reports,read');
        Route::get('academic/exam-results', [ReportController::class, 'examResults'])->middleware('permission:reports,read');
        Route::get('academic/attendance', [ReportController::class, 'attendanceReport'])->middleware('permission:reports,read');
        Route::get('academic/assignments', [ReportController::class, 'assignmentPerformance'])->middleware('permission:reports,read');
        Route::get('finance/summary', [ReportController::class, 'financeSummary'])->middleware('permission:finance,read');
        Route::get('finance/payments', [ReportController::class, 'financePayments'])->middleware('permission:finance,read');
        Route::get('finance/outstanding', [ReportController::class, 'financeOutstanding'])->middleware('permission:finance,read');
        Route::get('library/summary', [ReportController::class, 'librarySummary'])->middleware('permission:library,read');
        Route::get('transport/summary', [ReportController::class, 'transportSummary'])->middleware('permission:transport,read');
        Route::get('articles/summary', [ReportController::class, 'articlesSummary'])->middleware('permission:articles,read');
        Route::get('gallery/summary', [ReportController::class, 'gallerySummary'])->middleware('permission:gallery,read');
        Route::get('messaging/summary', [ReportController::class, 'messagingSummary'])->middleware('permission:messages,read');
    });

    /* ---------------- Settings ---------------- */
    Route::prefix('settings')->middleware('auth.api')->group(function () {
        Route::get('/', [SettingsController::class, 'get'])->middleware('permission:settings,read');
        Route::put('/', [SettingsController::class, 'update'])->middleware('permission:settings,update');
        Route::get('branding', [SettingsController::class, 'branding']);
        // Alias for the frontend client (settingsApi.public calls /settings/public).
        Route::get('public', [SettingsController::class, 'branding']);
        // Public label lookups (Constants::labelGroups) — every role can read.
        Route::get('labels', [SettingsController::class, 'labels']);
    });

    /* ================================================================= */
    /*  Enterprise modules — 1:1 mirror of the Node router mounts         */
    /* ================================================================= */

    /* ---------------- Academic (terms, exams, results, report cards) ---------------- */
    Route::prefix('academic')->middleware('auth.api')->group(function () {
        Route::get('terms', [AcademicController::class, 'listTerms'])->middleware('permission:terms,read');
        Route::post('terms', [AcademicController::class, 'createTerm'])->middleware('permission:terms,create');
        Route::put('terms/{id}', [AcademicController::class, 'updateTerm'])->middleware('permission:terms,update');
        Route::delete('terms/{id}', [AcademicController::class, 'deleteTerm'])->middleware('permission:terms,delete');
        Route::post('terms/{id}/activate', [AcademicController::class, 'setActiveTerm'])->middleware('permission:terms,update');

        Route::get('exams', [AcademicController::class, 'listExams'])->middleware('permission:exams,read');
        Route::get('exams/{id}', [AcademicController::class, 'getExam'])->middleware('permission:exams,read');
        Route::post('exams', [AcademicController::class, 'createExam'])->middleware('permission:exams,create');
        Route::put('exams/{id}', [AcademicController::class, 'updateExam'])->middleware('permission:exams,update');
        Route::delete('exams/{id}', [AcademicController::class, 'deleteExam'])->middleware('permission:exams,delete');
        Route::post('exams/{id}/publish', [AcademicController::class, 'publishExam'])->middleware('permission:exams,update');
        Route::post('exams/{id}/finalize', [AcademicController::class, 'finalizeExam'])->middleware('permission:exams,finalize');

        Route::get('exams/{examId}/results', [AcademicController::class, 'listExamResults'])->middleware('permission:examResults,read');
        Route::post('exam-results/bulk', [AcademicController::class, 'bulkEnterResults'])->middleware('permission:examResults,create');
        Route::put('exam-results/{id}', [AcademicController::class, 'updateResult'])->middleware('permission:examResults,update');
        Route::get('exams/{examId}/corrections', [AcademicController::class, 'listCorrections'])->middleware('permission:examResults,read');

        // Must be registered BEFORE /report-cards/{studentId}
        Route::get('report-cards/class', [AcademicController::class, 'classReportCard'])->middleware('permission:reportCards,read');
        Route::get('report-cards/{studentId}', [AcademicController::class, 'reportCard'])->middleware('permission:reportCards,read');
        Route::get('rankings', [AcademicController::class, 'rankings'])->middleware('permission:reportCards,read');
        Route::get('analytics', [AcademicController::class, 'analytics'])->middleware('permission:reportCards,read');
    });

    /* ---------------- Finance ---------------- */
    Route::prefix('finance')->middleware('auth.api')->group(function () {
        Route::get('dashboard', [FinanceController::class, 'dashboard'])->middleware('permission:finance,read');
        Route::get('reports', [FinanceController::class, 'reports'])->middleware('permission:finance,read');
        Route::get('ledger', [FinanceController::class, 'ledger'])->middleware('permission:finance,read');

        Route::get('fee-structures', [FinanceController::class, 'listFeeStructures'])->middleware('permission:finance,read');
        Route::post('fee-structures', [FinanceController::class, 'createFeeStructure'])->middleware('permission:finance,create');
        Route::put('fee-structures/{id}', [FinanceController::class, 'updateFeeStructure'])->middleware('permission:finance,update');
        Route::delete('fee-structures/{id}', [FinanceController::class, 'deleteFeeStructure'])->middleware('permission:finance,delete');
        Route::post('fee-structures/{id}/generate-invoices', [FinanceController::class, 'generateInvoices'])->middleware('permission:finance,create');
        Route::post('fee-structures/{id}/generate-invoice', [FinanceController::class, 'generateInvoiceForStudent'])->middleware('permission:finance,create');

        Route::get('scholarships', [FinanceController::class, 'listScholarships'])->middleware('permission:finance,read');
        Route::post('scholarships', [FinanceController::class, 'createScholarship'])->middleware('permission:finance,create');
        Route::put('scholarships/{id}', [FinanceController::class, 'updateScholarship'])->middleware('permission:finance,update');
        Route::delete('scholarships/{id}', [FinanceController::class, 'deleteScholarship'])->middleware('permission:finance,delete');

        Route::get('invoices', [FinanceController::class, 'listInvoices'])->middleware('permission:finance,read');
        Route::get('invoices/{id}', [FinanceController::class, 'getInvoice'])->middleware('permission:finance,read');
        Route::post('invoices', [FinanceController::class, 'createInvoice'])->middleware('permission:finance,create');
        Route::put('invoices/{id}', [FinanceController::class, 'updateInvoice'])->middleware('permission:finance,update');
        Route::post('invoices/{id}/issue', [FinanceController::class, 'issueInvoice'])->middleware('permission:finance,update');
        Route::post('invoices/{id}/cancel', [FinanceController::class, 'cancelInvoice'])->middleware('permission:finance,update');
        Route::delete('invoices/{id}', [FinanceController::class, 'deleteInvoice'])->middleware('permission:finance,delete');

        Route::get('payments', [FinanceController::class, 'listPayments'])->middleware('permission:finance,read');
        Route::post('payments', [FinanceController::class, 'recordPayment'])->middleware('permission:finance,create');
        Route::post('refunds', [FinanceController::class, 'recordRefund'])->middleware('permission:finance,create');

        Route::get('invoices/{id}/installments', [FinanceController::class, 'listInstallments'])->middleware('permission:finance,read');
        Route::post('invoices/{id}/installments', [FinanceController::class, 'createInstallmentPlan'])->middleware('permission:finance,create');
        Route::post('installments/{id}/pay', [FinanceController::class, 'payInstallment'])->middleware('permission:finance,create');

        Route::get('vendors', [FinanceController::class, 'listVendors'])->middleware('permission:finance,read');
        Route::post('vendors', [FinanceController::class, 'createVendor'])->middleware('permission:finance,create');
        Route::put('vendors/{id}', [FinanceController::class, 'updateVendor'])->middleware('permission:finance,update');
        Route::delete('vendors/{id}', [FinanceController::class, 'deleteVendor'])->middleware('permission:finance,delete');

        Route::get('expenses', [FinanceController::class, 'listExpenses'])->middleware('permission:finance,read');
        Route::post('expenses', [FinanceController::class, 'createExpense'])->middleware('permission:finance,create');
        Route::put('expenses/{id}', [FinanceController::class, 'updateExpense'])->middleware('permission:finance,update');
        Route::delete('expenses/{id}', [FinanceController::class, 'deleteExpense'])->middleware('permission:finance,delete');

        Route::get('budgets', [FinanceController::class, 'listBudgets'])->middleware('permission:finance,read');
        Route::get('budgets/report', [FinanceController::class, 'budgetReport'])->middleware('permission:finance,read');
        Route::post('budgets', [FinanceController::class, 'createBudget'])->middleware('permission:finance,create');
        Route::put('budgets/{id}', [FinanceController::class, 'updateBudget'])->middleware('permission:finance,update');
        Route::delete('budgets/{id}', [FinanceController::class, 'deleteBudget'])->middleware('permission:finance,delete');
    });

    /* ---------------- Articles ---------------- */
    Route::prefix('articles')->middleware('auth.api')->group(function () {
        Route::get('categories', [ArticleController::class, 'listCategories'])->middleware('permission:articles,read');
        Route::post('categories', [ArticleController::class, 'createCategory'])->middleware('permission:articles,create');
        Route::put('categories/{id}', [ArticleController::class, 'updateCategory'])->middleware('permission:articles,update');
        Route::delete('categories/{id}', [ArticleController::class, 'deleteCategory'])->middleware('permission:articles,delete');
        Route::get('tags', [ArticleController::class, 'listTags'])->middleware('permission:articles,read');
        Route::post('tags', [ArticleController::class, 'createTag'])->middleware('permission:articles,create');
        Route::delete('tags/{id}', [ArticleController::class, 'deleteTag'])->middleware('permission:articles,delete');

        // Static-ish paths must be declared BEFORE /{id}
        Route::get('/', [ArticleController::class, 'listArticles'])->middleware('permission:articles,read');
        Route::get('analytics', [ArticleController::class, 'analytics'])->middleware('permission:articles,read');
        Route::get('bookmarks/mine', [ArticleController::class, 'myBookmarks'])->middleware('permission:articles,read');
        Route::get('authors/{userId}', [ArticleController::class, 'authorProfile'])->middleware('permission:articles,read');
        Route::get('slug/{slug}', [ArticleController::class, 'getArticle'])->middleware('permission:articles,read');
        Route::post('/', [ArticleController::class, 'createArticle'])->middleware('permission:articles,create');
        Route::post('suggest', [ArticleController::class, 'suggest'])->middleware('permission:articles,create');
        Route::get('{id}', [ArticleController::class, 'getArticle'])->middleware('permission:articles,read');
        Route::get('{id}/related', [ArticleController::class, 'relatedArticles'])->middleware('permission:articles,read');
        Route::put('{id}', [ArticleController::class, 'updateArticle'])->middleware('permission:articles,update');
        Route::post('{id}/publish', [ArticleController::class, 'publishArticle'])->middleware('permission:articles,publish');
        Route::post('{id}/archive', [ArticleController::class, 'archiveArticle'])->middleware('permission:articles,update');
        Route::delete('{id}', [ArticleController::class, 'deleteArticle'])->middleware('permission:articles,delete');
        Route::get('{id}/revisions', [ArticleController::class, 'listRevisions'])->middleware('permission:articles,read');
        Route::post('{articleId}/reactions', [ArticleController::class, 'toggleReaction'])->middleware('permission:articles,read');
        Route::get('{articleId}/comments', [ArticleController::class, 'listComments'])->middleware('permission:articles,read');
        Route::post('{articleId}/comments', [ArticleController::class, 'createComment'])->middleware('permission:articles,read');
        Route::put('comments/{id}', [ArticleController::class, 'moderateComment'])->middleware('permission:articles,moderate');
        Route::delete('comments/{id}', [ArticleController::class, 'deleteComment'])->middleware('permission:articles,moderate');
        Route::post('{articleId}/bookmark', [ArticleController::class, 'toggleBookmark'])->middleware('permission:articles,read');
    });

    /* ---------------- Gallery ---------------- */
    Route::prefix('gallery')->middleware('auth.api')->group(function () {
        Route::get('albums', [GalleryController::class, 'listAlbums'])->middleware('permission:gallery,read');
        Route::get('albums/{id}', [GalleryController::class, 'getAlbum'])->middleware('permission:gallery,read');
        Route::post('albums', [GalleryController::class, 'createAlbum'])->middleware('permission:gallery,create');
        Route::put('albums/{id}', [GalleryController::class, 'updateAlbum'])->middleware('permission:gallery,update');
        Route::delete('albums/{id}', [GalleryController::class, 'deleteAlbum'])->middleware('permission:gallery,delete');

        Route::get('media', [GalleryController::class, 'listMedia'])->middleware('permission:gallery,read');
        Route::post('media/upload', [GalleryController::class, 'uploadMedia'])->middleware('permission:gallery,create');
        Route::get('media/favorites/mine', [GalleryController::class, 'myFavorites'])->middleware('permission:gallery,read');
        Route::get('media/{id}', [GalleryController::class, 'getMedia'])->middleware('permission:gallery,read');
        Route::put('media/{id}', [GalleryController::class, 'updateMedia'])->middleware('permission:gallery,update');
        Route::delete('media/{id}', [GalleryController::class, 'deleteMedia'])->middleware('permission:gallery,delete');
        Route::post('media/{id}/favorite', [GalleryController::class, 'toggleFavorite'])->middleware('permission:gallery,read');
        Route::get('media/{mediaId}/comments', [GalleryController::class, 'listComments'])->middleware('permission:gallery,read');
        Route::post('media/{mediaId}/comments', [GalleryController::class, 'createComment'])->middleware('permission:gallery,read');
        Route::delete('comments/{id}', [GalleryController::class, 'deleteComment'])->middleware('permission:gallery,delete');
        Route::get('stats', [GalleryController::class, 'stats'])->middleware('permission:gallery,read');
    });

    /* ---------------- Calendar ---------------- */
    Route::prefix('calendar')->middleware('auth.api')->group(function () {
        Route::get('rooms', [CalendarController::class, 'listRooms'])->middleware('permission:calendar,read');
        Route::post('rooms', [CalendarController::class, 'createRoom'])->middleware('permission:calendar,create');
        Route::put('rooms/{id}', [CalendarController::class, 'updateRoom'])->middleware('permission:calendar,update');
        Route::delete('rooms/{id}', [CalendarController::class, 'deleteRoom'])->middleware('permission:calendar,delete');

        Route::get('/', [CalendarController::class, 'listEvents'])->middleware('permission:calendar,read');
        Route::get('{id}', [CalendarController::class, 'getEvent'])->middleware('permission:calendar,read');
        Route::post('/', [CalendarController::class, 'createEvent'])->middleware('permission:calendar,create');
        Route::put('{id}', [CalendarController::class, 'updateEvent'])->middleware('permission:calendar,update');
        Route::delete('{id}', [CalendarController::class, 'deleteEvent'])->middleware('permission:calendar,delete');
        Route::post('{id}/attendees', [CalendarController::class, 'addAttendee'])->middleware('permission:calendar,update');
        Route::put('{id}/rsvp', [CalendarController::class, 'setAttendeeStatus'])->middleware('permission:calendar,read');
        Route::delete('{id}/attendees/{userId}', [CalendarController::class, 'removeAttendee'])->middleware('permission:calendar,update');
    });

    /* ---------------- Files ---------------- */
    // Public share-link access — no auth (works for recipients without an account).
    Route::get('files/share/{token}', [FileController::class, 'accessByToken']);

    Route::prefix('files')->middleware('auth.api')->group(function () {
        Route::get('folders', [FileController::class, 'listFolders'])->middleware('permission:files,read');
        Route::post('folders', [FileController::class, 'createFolder'])->middleware('permission:files,create');
        Route::put('folders/{id}', [FileController::class, 'updateFolder'])->middleware('permission:files,update');
        Route::post('folders/{id}/trash', [FileController::class, 'trashFolder'])->middleware('permission:files,update');
        Route::post('folders/{id}/restore', [FileController::class, 'restoreFolder'])->middleware('permission:files,update');

        // Static paths MUST be declared before /{id}
        Route::get('/', [FileController::class, 'listFiles'])->middleware('permission:files,read');
        Route::get('search', [FileController::class, 'searchFiles'])->middleware('permission:files,read');
        Route::get('storage', [FileController::class, 'storageStats'])->middleware('permission:files,read');
        Route::get('shares', [FileController::class, 'listShares'])->middleware('permission:files,share');
        Route::post('upload', [FileController::class, 'uploadFiles'])->middleware('permission:files,create');
        Route::get('{id}', [FileController::class, 'getFile'])->middleware('permission:files,read');
        Route::put('{id}', [FileController::class, 'updateFile'])->middleware('permission:files,update');
        Route::post('{id}/move', [FileController::class, 'moveFile'])->middleware('permission:files,update');
        Route::post('{id}/copy', [FileController::class, 'copyFile'])->middleware('permission:files,create');
        Route::post('{id}/favorite', [FileController::class, 'toggleFavorite'])->middleware('permission:files,read');
        Route::post('{id}/version', [FileController::class, 'uploadVersion'])->middleware('permission:files,update');
        Route::post('{id}/trash', [FileController::class, 'trashFile'])->middleware('permission:files,update');
        Route::post('{id}/restore', [FileController::class, 'restoreFile'])->middleware('permission:files,update');
        Route::delete('{id}', [FileController::class, 'deleteFile'])->middleware('permission:files,delete');
        Route::post('{fileId}/shares', [FileController::class, 'createShare'])->middleware('permission:files,share');
        Route::delete('shares/{id}', [FileController::class, 'revokeShare'])->middleware('permission:files,share');
    });

    /* ---------------- Achievements ---------------- */
    Route::prefix('achievements')->middleware('auth.api')->group(function () {
        Route::get('categories', [AchievementController::class, 'listCategories'])->middleware('permission:achievements,read');
        Route::post('categories', [AchievementController::class, 'createCategory'])->middleware('permission:achievements,create');
        Route::put('categories/{id}', [AchievementController::class, 'updateCategory'])->middleware('permission:achievements,update');
        Route::delete('categories/{id}', [AchievementController::class, 'deleteCategory'])->middleware('permission:achievements,delete');

        // Static paths must be declared BEFORE /{id}
        Route::get('/', [AchievementController::class, 'listAchievements'])->middleware('permission:achievements,read');
        Route::get('rankings', [AchievementController::class, 'rankings'])->middleware('permission:achievements,read');
        Route::get('mine', [AchievementController::class, 'myAchievements'])->middleware('permission:achievements,read');
        Route::get('students/{studentId}/timeline', [AchievementController::class, 'timeline'])->middleware('permission:achievements,read');
        Route::get('{id}', [AchievementController::class, 'getAchievement'])->middleware('permission:achievements,read');
        Route::post('/', [AchievementController::class, 'createAchievement'])->middleware('permission:achievements,create');
        Route::put('{id}', [AchievementController::class, 'updateAchievement'])->middleware('permission:achievements,update');
        Route::post('{id}/verify', [AchievementController::class, 'verifyAchievement'])->middleware('permission:achievements,verify');
        Route::delete('{id}', [AchievementController::class, 'deleteAchievement'])->middleware('permission:achievements,delete');
    });

    /* ---------------- Library ---------------- */
    Route::prefix('library')->middleware('auth.api')->group(function () {
        Route::get('dashboard', [LibraryController::class, 'dashboard'])->middleware('permission:library,read');
        Route::get('reports', [LibraryController::class, 'reports'])->middleware('permission:library,read');
        Route::get('members', [LibraryController::class, 'listMembers'])->middleware('permission:library,read');
        Route::post('refresh-overdue', [LibraryController::class, 'refreshOverdue'])->middleware('permission:library,lend');
        Route::get('recommendations', [LibraryController::class, 'recommendations'])->middleware('permission:library,read');

        Route::get('authors', [LibraryController::class, 'listAuthors'])->middleware('permission:library,read');
        Route::post('authors', [LibraryController::class, 'createAuthor'])->middleware('permission:library,create');
        Route::put('authors/{id}', [LibraryController::class, 'updateAuthor'])->middleware('permission:library,update');
        Route::delete('authors/{id}', [LibraryController::class, 'deleteAuthor'])->middleware('permission:library,delete');
        Route::get('categories', [LibraryController::class, 'listBookCategories'])->middleware('permission:library,read');
        Route::post('categories', [LibraryController::class, 'createBookCategory'])->middleware('permission:library,create');
        Route::put('categories/{id}', [LibraryController::class, 'updateBookCategory'])->middleware('permission:library,update');
        Route::delete('categories/{id}', [LibraryController::class, 'deleteBookCategory'])->middleware('permission:library,delete');

        Route::get('books', [LibraryController::class, 'listBooks'])->middleware('permission:library,read');
        Route::get('books/{id}', [LibraryController::class, 'getBook'])->middleware('permission:library,read');
        Route::post('books', [LibraryController::class, 'createBook'])->middleware('permission:library,create');
        Route::put('books/{id}', [LibraryController::class, 'updateBook'])->middleware('permission:library,update');
        Route::delete('books/{id}', [LibraryController::class, 'deleteBook'])->middleware('permission:library,delete');
        Route::get('books/{bookId}/copies', [LibraryController::class, 'listCopies'])->middleware('permission:library,read');
        Route::post('books/{bookId}/copies', [LibraryController::class, 'addCopy'])->middleware('permission:library,create');
        Route::put('copies/{copyId}', [LibraryController::class, 'updateCopy'])->middleware('permission:library,update');

        Route::get('loans', [LibraryController::class, 'listLoans'])->middleware('permission:library,read');
        Route::post('loans', [LibraryController::class, 'borrowBook'])->middleware('permission:library,lend');
        Route::post('loans/{id}/return', [LibraryController::class, 'returnBook'])->middleware('permission:library,lend');
        Route::post('loans/{id}/renew', [LibraryController::class, 'renewLoan'])->middleware('permission:library,lend');

        Route::get('reservations', [LibraryController::class, 'listReservations'])->middleware('permission:library,read');
        Route::post('reservations', [LibraryController::class, 'createReservation'])->middleware('permission:library,lend');
        Route::post('reservations/{id}/cancel', [LibraryController::class, 'cancelReservation'])->middleware('permission:library,lend');

        Route::get('fines', [LibraryController::class, 'listFines'])->middleware('permission:library,read');
        Route::post('fines/{id}/paid', [LibraryController::class, 'markFinePaid'])->middleware('permission:library,lend');
    });

    /* ---------------- Transport ---------------- */
    Route::prefix('transport')->middleware('auth.api')->group(function () {
        Route::get('dashboard', [TransportController::class, 'dashboard'])->middleware('permission:transport,read');
        Route::get('reports', [TransportController::class, 'reports'])->middleware('require.admin');
        Route::get('students/{studentId}', [TransportController::class, 'studentTransport'])->middleware('permission:transport,read');

        // Fleet management — admins only (PII: driver phones, stop addresses)
        Route::get('buses', [TransportController::class, 'listBuses'])->middleware('require.admin');
        Route::post('buses', [TransportController::class, 'createBus'])->middleware('require.admin');
        Route::put('buses/{id}', [TransportController::class, 'updateBus'])->middleware('require.admin');
        Route::delete('buses/{id}', [TransportController::class, 'deleteBus'])->middleware('require.admin');

        Route::get('drivers', [TransportController::class, 'listDrivers'])->middleware('require.admin');
        Route::post('drivers', [TransportController::class, 'createDriver'])->middleware('require.admin');
        Route::put('drivers/{id}', [TransportController::class, 'updateDriver'])->middleware('require.admin');
        Route::delete('drivers/{id}', [TransportController::class, 'deleteDriver'])->middleware('require.admin');

        Route::get('routes', [TransportController::class, 'listRoutes'])->middleware('require.admin');
        Route::post('routes', [TransportController::class, 'createRoute'])->middleware('require.admin');
        Route::put('routes/{id}', [TransportController::class, 'updateRoute'])->middleware('require.admin');
        Route::delete('routes/{id}', [TransportController::class, 'deleteRoute'])->middleware('require.admin');

        Route::get('stops', [TransportController::class, 'listStops'])->middleware('require.admin');
        Route::post('stops', [TransportController::class, 'createStop'])->middleware('require.admin');
        Route::put('stops/{id}', [TransportController::class, 'updateStop'])->middleware('require.admin');
        Route::delete('stops/{id}', [TransportController::class, 'deleteStop'])->middleware('require.admin');

        Route::get('assignments', [TransportController::class, 'listAssignments'])->middleware('require.admin');
        Route::post('assignments', [TransportController::class, 'assignStudent'])->middleware('require.admin');
        Route::delete('assignments/{id}', [TransportController::class, 'unassignStudent'])->middleware('require.admin');

        Route::get('maintenance', [TransportController::class, 'listMaintenance'])->middleware('require.admin');
        Route::post('maintenance', [TransportController::class, 'createMaintenance'])->middleware('require.admin');
        Route::put('maintenance/{id}', [TransportController::class, 'updateMaintenance'])->middleware('require.admin');
        Route::delete('maintenance/{id}', [TransportController::class, 'deleteMaintenance'])->middleware('require.admin');

        Route::get('fuel', [TransportController::class, 'listFuel'])->middleware('require.admin');
        Route::post('fuel', [TransportController::class, 'createFuel'])->middleware('require.admin');
        Route::delete('fuel/{id}', [TransportController::class, 'deleteFuel'])->middleware('require.admin');
    });

    /* ---------------- Parents ---------------- */
    Route::prefix('parents')->middleware('auth.api')->group(function () {
        Route::get('summary', [ParentController::class, 'myChildrenSummary'])->middleware('permission:reportCards,read');
        Route::get('my', [ParentController::class, 'mySummary'])->middleware('permission:reportCards,read');
        Route::get('children/{studentId}/summary', [ParentController::class, 'childSummary'])->middleware('permission:reportCards,read');
        Route::get('children/{studentId}/conversations', [ParentController::class, 'childConversations'])->middleware('permission:messages,read');

        Route::get('appointments', [ParentController::class, 'listAppointments'])->middleware('permission:appointments,read');
        Route::post('appointments', [ParentController::class, 'createAppointment'])->middleware('permission:appointments,create');
        Route::put('appointments/{id}', [ParentController::class, 'updateAppointmentStatus'])->middleware('permission:appointments,update');
        Route::delete('appointments/{id}', [ParentController::class, 'deleteAppointment'])->middleware('permission:appointments,delete');
    });

    /* ---------------- Messenger ---------------- */
    Route::prefix('messenger')->middleware(['auth.api', 'permission:messages,read'])->group(function () {
        /* conversations */
        Route::get('conversations', [MessengerController::class, 'listConversations']);
        Route::get('conversations/search', [MessengerController::class, 'globalSearch']);
        Route::get('conversations/school-groups', [MessengerController::class, 'schoolGroupTemplates']);
        Route::post('conversations/school-group', [MessengerController::class, 'createSchoolGroup']);
        Route::post('conversations', [MessengerController::class, 'createConversation']);
        Route::get('conversations/{id}', [MessengerController::class, 'getConversation']);
        Route::patch('conversations/{id}', [MessengerController::class, 'updateConversation']);
        Route::post('conversations/{id}/read', [MessengerController::class, 'markRead']);
        Route::post('conversations/{id}/unread', [MessengerController::class, 'markUnread']);
        Route::post('conversations/{id}/leave', [MessengerController::class, 'leaveConversation']);
        Route::delete('conversations/{id}', [MessengerController::class, 'deleteConversation']);
        Route::post('conversations/{id}/pin', [MessengerController::class, 'pinConversation']);
        Route::post('conversations/{id}/unpin', [MessengerController::class, 'unpinConversation']);
        Route::post('conversations/{id}/mute', [MessengerController::class, 'muteConversation']);
        Route::post('conversations/{id}/unmute', [MessengerController::class, 'unmuteConversation']);
        Route::post('conversations/{id}/archive', [MessengerController::class, 'archiveConversation']);
        Route::post('conversations/{id}/unarchive', [MessengerController::class, 'unarchiveConversation']);
        Route::post('conversations/{id}/sync-school-group', [MessengerController::class, 'syncSchoolGroup']);

        /* members */
        Route::post('conversations/{id}/members', [MessengerController::class, 'addMembers']);
        Route::delete('conversations/{id}/members/{userId}', [MessengerController::class, 'removeMember']);
        Route::patch('conversations/{id}/members/{userId}', [MessengerController::class, 'setMemberRole']);

        /* messages */
        Route::get('conversations/{id}/messages', [MessengerController::class, 'listMessages']);
        Route::get('conversations/{id}/messages/search', [MessengerController::class, 'searchInConversation']);
        Route::get('conversations/{id}/shared', [MessengerController::class, 'sharedMedia']);
        Route::get('conversations/{id}/pinned', [MessengerController::class, 'listPinnedMessages']);
        Route::post('conversations/{id}/messages', [MessengerController::class, 'sendMessage']);
        Route::post('conversations/{id}/typing', [MessengerController::class, 'typing']);
        Route::post('conversations/{id}/polls', [MessengerController::class, 'createPoll']);
        Route::post('conversations/{id}/scheduled', [MessengerController::class, 'createScheduled']);

        Route::post('messages/forward', [MessengerController::class, 'forwardMessages']);
        Route::put('messages/{id}', [MessengerController::class, 'editMessage']);
        Route::delete('messages/{id}', [MessengerController::class, 'deleteMessage']);
        Route::post('messages/{id}/react', [MessengerController::class, 'reactToMessage']);
        Route::get('messages/{id}/readers', [MessengerController::class, 'getMessageReaders']);
        Route::delete('messages/{id}/react', [MessengerController::class, 'unreactMessage']);
        Route::post('messages/{id}/pin', [MessengerController::class, 'pinMessage']);
        Route::delete('messages/{id}/pin', [MessengerController::class, 'unpinMessage']);
        Route::post('messages/{id}/report', [MessengerController::class, 'reportMessage']);

        /* saved / drafts / scheduled */
        Route::get('saved', [MessengerController::class, 'getSavedConversation']);
        Route::get('drafts', [MessengerController::class, 'getDrafts']);
        Route::put('drafts/{id}', [MessengerController::class, 'saveDraft']);
        Route::delete('drafts/{id}', [MessengerController::class, 'deleteDraft']);
        Route::get('scheduled', [MessengerController::class, 'listScheduled']);
        Route::patch('scheduled/{id}', [MessengerController::class, 'rescheduleScheduled']);
        Route::delete('scheduled/{id}', [MessengerController::class, 'cancelScheduled']);

        /* users / blocks / privacy */
        Route::get('users/search', [MessengerController::class, 'searchUsers']);
        Route::get('users/{id}', [MessengerController::class, 'getUserProfile']);
        Route::post('users/{id}/block', [MessengerController::class, 'blockUser']);
        Route::delete('users/{id}/block', [MessengerController::class, 'unblockUser']);
        Route::get('blocks', [MessengerController::class, 'listBlocked']);
        Route::get('privacy', [MessengerController::class, 'getPrivacySettings']);
        Route::put('privacy', [MessengerController::class, 'updatePrivacySettings']);

        /* polls */
        Route::post('polls/{id}/vote', [MessengerController::class, 'votePoll']);
        Route::post('polls/{id}/close', [MessengerController::class, 'closePoll']);

        /* reports (admin) */
        Route::get('reports', [MessengerController::class, 'listReports']);
        Route::patch('reports/{id}', [MessengerController::class, 'resolveReport']);

        /* presence */
        Route::get('presence', [MessengerController::class, 'getPresence']);
    });

    /* ---------------- Health ---------------- */
    Route::get('health', function () {
        return response()->json(['success' => true, 'message' => 'ok', 'time' => now()->format('Y-m-d\\TH:i:s.v\\Z')]);
    });
});

/*
|--------------------------------------------------------------------------
| Chess platform (Games Hub) — routes/chess.php
|--------------------------------------------------------------------------
| Loaded here so the routes inherit the /api prefix and api middleware
| group like every other API route. Each chess route applies its own
| auth/permission/throttle middleware (see routes/chess.php).
*/
require __DIR__.'/chess.php';


