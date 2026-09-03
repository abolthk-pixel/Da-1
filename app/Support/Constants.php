<?php

namespace App\Support;

/**
 * Central source of truth for roles & permissions.
 * Ported verbatim from the Node backend (utils/constants.js) so the RBAC
 * matrix is identical: every route's access rule is derived from here.
 */
class Constants
{
    public const ROLES = [
        'admin' => 'admin',
        'teacher' => 'teacher',
        'student' => 'student',
        'parent' => 'parent',
    ];

    public const ALL_ROLES = ['admin', 'teacher', 'student', 'parent'];

    /**
     * Resource-level permission matrix: resource => action => allowed roles.
     * 'scoped' actions are further narrowed in controllers (a teacher only
     * sees classes they teach, a parent only their children, ...).
     */
    public const PERMISSIONS = [
        'students' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin'],
            'delete' => ['admin'],
            'bulkImport' => ['admin'],
        ],
        'teachers' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher'],
            'update' => ['admin'],
            'delete' => ['admin'],
        ],
        'classes' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin'],
            'delete' => ['admin'],
        ],
        'subjects' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin'],
            'delete' => ['admin'],
        ],
        'grades' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
        ],
        'attendance' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
        ],
        'assignments' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin', 'teacher'],
            'submit' => ['student'],
            'grade' => ['admin', 'teacher'],
        ],
        'announcements' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin'],
            'delete' => ['admin'],
        ],
        'messages' => [
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'create' => ['admin', 'teacher', 'student', 'parent'],
            'send' => ['admin', 'teacher', 'student', 'parent'],
            'edit' => ['admin', 'teacher', 'student', 'parent'],
            'delete' => ['admin', 'teacher', 'student', 'parent'],
            'schoolGroupCreate' => ['admin', 'teacher', 'student', 'parent'],
            'moderate' => ['admin'],
        ],
        'reports' => [
            'read' => ['admin', 'teacher'],
            'export' => ['admin', 'teacher'],
        ],
        'settings' => [
            'read' => ['admin'],
            'update' => ['admin'],
        ],
        'auditLogs' => [
            'read' => ['admin'],
        ],
        'terms' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher'],
            'update' => ['admin'],
            'delete' => ['admin'],
        ],
        'exams' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
            'finalize' => ['admin', 'teacher'],
            'grade' => ['admin', 'teacher'],
        ],
        'examResults' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
        ],
        'reportCards' => [
            'read' => ['admin', 'teacher', 'student', 'parent'],
        ],
        'finance' => [
            'read' => ['admin', 'parent'],
            'create' => ['admin'],
            'update' => ['admin'],
            'delete' => ['admin'],
            'approve' => ['admin'],
        ],
        'articles' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
            'publish' => ['admin'],
            'moderate' => ['admin'],
        ],
        'gallery' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
        ],
        'calendar' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
        ],
        'files' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
            'share' => ['admin', 'teacher'],
        ],
        'achievements' => [
            'create' => ['admin', 'teacher'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin', 'teacher'],
            'delete' => ['admin'],
            'verify' => ['admin'],
        ],
        'library' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin'],
            'delete' => ['admin'],
            'lend' => ['admin'],
        ],
        'transport' => [
            'create' => ['admin'],
            'read' => ['admin', 'teacher', 'student', 'parent'],
            'update' => ['admin'],
            'delete' => ['admin'],
        ],
        'appointments' => [
            'create' => ['admin', 'teacher', 'parent'],
            'read' => ['admin', 'teacher', 'parent'],
            'update' => ['admin', 'teacher', 'parent'],
            'delete' => ['admin'],
        ],
    ];

    /** Grading scale — every score must satisfy 0 <= score <= 20. */
    public const GRADING_MAX = 20;
    public const GRADING_MIN = 0;

    /** Exam type → unified assessment type (for the grades sync). */
    public const EXAM_TO_ASSESSMENT_TYPE = [
        'midterm' => 'midterm',
        'final' => 'final',
        'quiz' => 'quiz',
        'practical' => 'project',
    ];

    /** Default «مبنای ارزیابی» per assessment type. */
    public const BASIS_BY_ASSESSMENT = [
        'midterm' => 'امتحان میان‌ترم',
        'final' => 'امتحان پایان‌ترم',
        'assignment' => 'تکلیف',
        'quiz' => 'آزمون کلاسی',
        'project' => 'پروژه',
    ];

    public const CLASS_TEACHER_ROLES = [
        'معلم اصلی',
        'معلم درس',
        'معلم کمکی',
        'معلم جایگزین',
        'مشاور',
        'سایر',
    ];

    /** Predefined «مبنای ارزیابی» reasons shown in the grade/assignment
     * forms. Any basis string is also accepted server-side (max 120 chars),
     * so «سایر» is a shortcut that reveals a free-text custom reason. */
    public const GRADE_BASIS = [
        'امتحان میان‌ترم',
        'امتحان پایان‌ترم',
        'تکلیف',
        'فعالیت کلاسی',
        'پروژه',
        'آزمون کلاسی',
        'مشارکت',
        'حضور و فعالیت',
        'ارزیابی عملی',
        'سایر',
    ];

    public const ATTENDANCE_STATUSES = ['present', 'absent', 'leave'];
    public const ASSESSMENT_TYPES = ['quiz', 'midterm', 'final', 'assignment', 'project'];

    /** Persian label per assessment type — mirrored by the frontend map
     * (constants/academic.ts) and serialized on every Grade as
     * `assessmentTypeLabel` so UIs don't need their own lookup. */
    public const ASSESSMENT_TYPE_LABEL = [
        'quiz' => 'کوئیز',
        'midterm' => 'میان‌ترم',
        'final' => 'پایان‌ترم',
        'assignment' => 'تکلیف',
        'project' => 'پروژه',
    ];

    /** Persian label per exam type — serialized on every Exam as
     * `examTypeLabel` (mirrors the frontend EXAM_TYPE_LABEL map). */
    public const EXAM_TYPE_LABEL = [
        'midterm' => 'میان‌ترم',
        'final' => 'پایان‌ترم',
        'quiz' => 'کوئیز',
        'practical' => 'عملی',
    ];

    /** Persian label per exam status — serialized on every Exam as
     * `statusLabel` so UIs don't need their own label lookup. */
    public const EXAM_STATUS_LABEL = [
        'draft' => 'پیش‌نویس',
        'published' => 'منتشرشده',
        'in_progress' => 'در حال برگزاری',
        'graded' => 'نمره‌دهی‌شده',
        'finalized' => 'نهایی',
    ];

    /** Persian label per article status — serialized on every Article as
     * `statusLabel` so UIs don't need their own label lookup. */
    public const ARTICLE_STATUS_LABEL = [
        'draft' => 'پیش‌نویس',
        'published' => 'منتشرشده',
        'scheduled' => 'زمان‌بندی‌شده',
        'archived' => 'بایگانی',
    ];

    /** Persian label per student status — serialized on every Student as
     * `statusLabel` so UIs don't need their own label lookup. */
    public const STUDENT_STATUS_LABEL = [
        'active' => 'فعال',
        'inactive' => 'غیرفعال',
        'graduated' => 'فارغ‌التحصیل',
    ];

    /** Persian label per attendance status — serialized on every Attendance
     * record as `statusLabel` so UIs don't need their own label lookup. */
    public const ATTENDANCE_STATUS_LABEL = [
        'present' => 'حاضر',
        'absent' => 'غایب',
        'leave' => 'مرخصی',
    ];

    /** Persian label per invoice status (finance module). */
    public const INVOICE_STATUS_LABEL = [
        'draft' => 'پیش‌نویس',
        'issued' => 'صادرشده',
        'partial' => 'پرداخت جزئی',
        'paid' => 'پرداخت‌شده',
        'overdue' => 'سررسید گذشته',
        'cancelled' => 'لغوشده',
    ];

    /** Persian label per payment method (validated in FinanceController:
     * in:cash,card,transfer,cheque,online). */
    public const PAYMENT_METHOD_LABEL = [
        'cash' => 'نقدی',
        'card' => 'کارت',
        'transfer' => 'انتقال بانکی',
        'cheque' => 'چک',
        'online' => 'آنلاین',
    ];

    /** Persian label per payment type (FinanceController createMoneyMovement). */
    public const PAYMENT_TYPE_LABEL = [
        'payment' => 'پرداخت',
        'refund' => 'استرداد',
    ];

    /** Persian label per assignment submission status — submissions are
     * created as `submitted`/`late` on submit (AssignmentController) and
     * `not_submitted` placeholders are seeded per assignment/student. */
    public const SUBMISSION_STATUS_LABEL = [
        'submitted' => 'ارسال‌شده',
        'late' => 'دیرارسال',
        'not_submitted' => 'ارسال‌نشده',
    ];

    /** Persian label per calendar event type (validated in CalendarController:
     * in:general,class,exam,meeting,holiday,deadline,assignment). */
    public const CALENDAR_EVENT_TYPE_LABEL = [
        'general' => 'عمومی',
        'class' => 'کلاس',
        'exam' => 'آزمون',
        'meeting' => 'جلسه',
        'holiday' => 'تعطیل',
        'deadline' => 'مهلت',
        'assignment' => 'تکلیف',
    ];

    /** Persian label per achievement type (achievements.achievement_type
     * DB enum: academic,sports,artistic,scientific,extracurricular). */
    public const ACHIEVEMENT_TYPE_LABEL = [
        'academic' => 'آموزشی',
        'sports' => 'ورزشی',
        'artistic' => 'هنری',
        'scientific' => 'علمی',
        'extracurricular' => 'فوق‌برنامه',
    ];

    /** Persian label per achievement level (validated in AchievementController:
     * in:school,district,province,national,international). */
    public const ACHIEVEMENT_LEVEL_LABEL = [
        'school' => 'مدرسه',
        'district' => 'منطقه',
        'province' => 'استان',
        'national' => 'کشوری',
        'international' => 'بین‌المللی',
    ];

    /** Persian label per appointment status (validated in ParentController:
     * in:requested,confirmed,cancelled,completed). */
    public const APPOINTMENT_STATUS_LABEL = [
        'requested' => 'درخواست‌شده',
        'confirmed' => 'تأییدشده',
        'cancelled' => 'لغوشده',
        'completed' => 'انجام‌شده',
    ];

    /**
     * Every Persian label map above, grouped under stable camelCase keys for
     * the public GET /settings/labels endpoint. That endpoint is the single
     * runtime lookup a frontend page can fetch instead of copying any of these
     * maps — individual rows already carry their own serialized *Label field,
     * these groups serve filters, dropdown options and per-key summaries.
     */
    public static function labelGroups(): array
    {
        return [
            'assessmentTypes' => self::ASSESSMENT_TYPE_LABEL,
            'assessmentBasis' => self::BASIS_BY_ASSESSMENT,
            'gradeBasis' => self::GRADE_BASIS,
            'examTypes' => self::EXAM_TYPE_LABEL,
            'examStatuses' => self::EXAM_STATUS_LABEL,
            'articleStatuses' => self::ARTICLE_STATUS_LABEL,
            'studentStatuses' => self::STUDENT_STATUS_LABEL,
            'attendanceStatuses' => self::ATTENDANCE_STATUS_LABEL,
            // classroom/assignment/finance modules
            'classTeacherRoles' => self::CLASS_TEACHER_ROLES,
            'submissionStatuses' => self::SUBMISSION_STATUS_LABEL,
            'invoiceStatuses' => self::INVOICE_STATUS_LABEL,
            'paymentMethods' => self::PAYMENT_METHOD_LABEL,
            'paymentTypes' => self::PAYMENT_TYPE_LABEL,
            // calendar / achievements / appointments
            'calendarEventTypes' => self::CALENDAR_EVENT_TYPE_LABEL,
            'achievementTypes' => self::ACHIEVEMENT_TYPE_LABEL,
            'achievementLevels' => self::ACHIEVEMENT_LEVEL_LABEL,
            'appointmentStatuses' => self::APPOINTMENT_STATUS_LABEL,
        ];
    }
}
