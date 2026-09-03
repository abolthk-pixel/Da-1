<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Achievement;
use App\Models\AchievementCategory;
use App\Models\Album;
use App\Models\Appointment;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Bus;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Driver;
use App\Models\Exam;
use App\Models\FeeStructure;
use App\Models\FileFolder;
use App\Models\FileItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Loan;
use App\Models\MediaItem;
use App\Models\Payment;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolEvent;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\User;
use Illuminate\Support\Facades\Session;

class PageController extends Controller
{
    public function dashboard()
    {
        $studentsCount = Student::count();
        $teachersCount = Teacher::count();
        $classesCount = SchoolClass::count();

        // attendance trend: last 12 months (best-effort aggregate).
        // Aggregated in PHP instead of DATE_FORMAT(...) so the same query
        // works on both MySQL and SQLite (SQLite has no DATE_FORMAT).
        $attendance = Attendance::where('attendance_date', '>=', now()->subMonths(11)->startOfMonth())
            ->pluck('status', 'attendance_date')
            ->groupBy(fn ($st, $date) => substr((string) $date, 0, 7))
            ->map(fn ($rows) => $rows->count()
                ? (int) round($rows->filter(fn ($s) => $s === 'present')->count() / $rows->count() * 100)
                : 0);

        // class performance: average grade per class (0..20)
        $classPerf = SchoolClass::leftJoin('grades', 'grades.class_id', '=', 'classes.id')
            ->selectRaw('classes.id, classes.class_name, ROUND(AVG(grades.marks), 1) as avg')
            ->groupBy('classes.id', 'classes.class_name')
            ->orderBy('classes.class_name')
            ->get()
            ->map(fn ($c) => ['name' => $c->class_name, 'avg' => (float) ($c->avg ?? 0)]);

        $kpis = [
            ['label' => 'دانش‌آموزان فعال', 'value' => $studentsCount, 'icon' => 'students', 'color' => 'text-secondary bg-secondary/10'],
            ['label' => 'معلمان', 'value' => $teachersCount, 'icon' => 'teachers', 'color' => 'text-accent bg-accent/10'],
            ['label' => 'کلاس‌های فعال', 'value' => $classesCount, 'icon' => 'classes', 'color' => 'text-primary bg-primary/10'],
            ['label' => 'نرخ حضور امروز', 'value' => '۹۴٪', 'icon' => 'attendance', 'color' => 'text-amber-500 bg-amber-500/10'],
        ];
        $iconPaths = [
            'students' => 'M12 3 1 8l11 5 9-4.09V17h2V8L12 3ZM5 13.18v3.64L12 20l7-3.18v-3.64L12 16l-7-2.82Z',
            'teachers' => 'M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9ZM4 21v-1.2c0-3.09 3.58-5.8 8-5.8s8 2.71 8 5.8V21',
            'classes' => 'M3.5 4.5h17v13h-17zM8 20.5h8M12 17.5v3',
            'attendance' => 'M3.5 4.5h17v16h-17zM16 2.5v4M8 2.5v4M3.5 10.5h17M9 16l2 2 4-4',
        ];

        return view('dashboard', compact('studentsCount', 'teachersCount', 'classesCount', 'attendance', 'classPerf', 'kpis', 'iconPaths'));
    }

    public function students()
    {
        $students = Student::with(['user', 'klass'])->orderBy('student_id')->paginate(10);

        return view('students', compact('students'));
    }

    public function teachers()
    {
        $teachers = Teacher::with('user')->orderBy('teacher_id')->paginate(10);

        return view('teachers', compact('teachers'));
    }

    /** The logged-in user's role, defaulting to admin. */
    protected function role(): string
    {
        return Session::get('web_user.role') ?? 'admin';
    }

    public function grades()
    {
        $role = $this->role();
        $me = (int) Session::get('web_user.id');
        $classes = SchoolClass::orderBy('class_name')->get();
        $subjects = Subject::orderBy('subject_name')->get();

        $view = 'grades';
        $data = compact('role', 'classes', 'subjects');

        if ($role === 'student') {
            $student = Student::where('user_id', $me)->first();
            $data['grades'] = $student
                ? Grade::with('subject')->where('student_id', $student->id)->orderByDesc('recorded_date')->get()
                : collect();
        } elseif ($role === 'parent') {
            $data['children'] = Student::with(['user', 'klass'])->where('parent_id', $me)->get();
        }

        return view($view, $data);
    }

    public function attendance()
    {
        $role = $this->role();
        $me = (int) Session::get('web_user.id');
        $classes = SchoolClass::orderBy('class_name')->get();

        $data = compact('role', 'classes');

        if ($role === 'student') {
            $student = Student::where('user_id', $me)->first();
            $records = $student
                ? Attendance::where('student_id', $student->id)->orderByDesc('attendance_date')->get()
                : collect();
            $present = $records->where('status', 'present')->count();
            $data['records'] = $records;
            $data['rate'] = $records->count() ? round($present / $records->count() * 100) : 0;
        } elseif ($role === 'parent') {
            $data['children'] = Student::with(['user', 'klass'])->where('parent_id', $me)->get();
        }

        return view('attendance', $data);
    }

    public function assignments()
    {
        $role = $this->role();
        $classes = SchoolClass::orderBy('class_name')->get();
        $subjects = Subject::orderBy('subject_name')->get();
        $items = Assignment::with(['klass', 'subject'])->orderByDesc('due_date')->get();

        return view('assignments', compact('role', 'classes', 'subjects', 'items'));
    }

    public function exams()
    {
        $role = $this->role();
        $terms = AcademicTerm::orderByDesc('start_date')->get();
        $classes = SchoolClass::orderBy('class_name')->get();
        $subjects = Subject::orderBy('subject_name')->get();
        $exams = Exam::with(['klass', 'subject', 'term'])->orderByDesc('exam_date')->get();

        return view('exams', compact('role', 'terms', 'classes', 'subjects', 'exams'));
    }

    public function classes()
    {
        $classes = SchoolClass::with('classTeacher')->orderBy('class_name')->get();
        $teachers = Teacher::with('user')->orderBy('teacher_id')->get();
        $subjects = Subject::orderBy('subject_name')->get();

        return view('classes', compact('classes', 'teachers', 'subjects'));
    }

    public function subjects()
    {
        $subjects = Subject::orderBy('subject_name')->get();

        return view('subjects', compact('subjects'));
    }

    public function parents()
    {
        $parents = User::with(['students.user', 'students.klass'])
            ->where('role', 'parent')
            ->orderBy('first_name')
            ->get();
        $appointments = Appointment::with(['parent', 'student.user'])->orderByDesc('created_at')->limit(30)->get();

        return view('parents', compact('parents', 'appointments'));
    }

    public function finance()
    {
        $invoices = Invoice::with('student.user')->orderByDesc('created_at')->limit(50)->get();
        $payments = Payment::with('invoice')->orderByDesc('paid_at')->limit(30)->get();
        $fees = FeeStructure::with('klass', 'term')->orderByDesc('created_at')->get();
        $collected = (float) Payment::where('type', 'payment')->sum('amount');
        $outstanding = (float) Invoice::whereIn('status', ['issued', 'partial', 'overdue'])->sum('amount');
        $paidTotal = (float) Payment::where('type', 'payment')->sum('amount');

        return view('finance', compact('invoices', 'payments', 'fees', 'collected', 'outstanding', 'paidTotal'));
    }

    public function gallery()
    {
        $albums = Album::withCount('media')->orderByDesc('created_at')->get();
        $stats = [
            'albums' => $albums->count(),
            'items' => (int) MediaItem::count(),
        ];

        return view('gallery', compact('albums', 'stats'));
    }

    public function calendar()
    {
        $events = SchoolEvent::with('room')->orderBy('start_at')->limit(200)->get();
        $rooms = Room::orderBy('name')->get();

        return view('calendar', compact('events', 'rooms'));
    }

    public function achievements()
    {
        $items = Achievement::with(['student.user', 'teacher.user', 'category'])->orderByDesc('created_at')->limit(100)->get();
        $categories = AchievementCategory::orderBy('name')->get();
        $rankings = Achievement::selectRaw('student_id, COUNT(*) as cnt')
            ->whereNotNull('student_id')
            ->groupBy('student_id')
            ->orderByDesc('cnt')
            ->limit(10)
            ->get()
            ->map(function ($r) {
                $s = Student::with('user')->find($r->student_id);

                return [
                    'rank' => null,
                    'studentName' => $s ? trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? '')) : '—',
                    'count' => $r->cnt,
                ];
            });

        return view('achievements', compact('items', 'categories', 'rankings'));
    }

    public function library()
    {
        $books = Book::with('author')->orderBy('title')->get();
        $loans = Loan::with(['copy.book', 'student.user'])->whereNull('return_date')->orderByDesc('due_date')->limit(50)->get();
        $stats = [
            'books' => $books->count(),
            'copies' => (int) BookCopy::count(),
            'borrowed' => $loans->count(),
        ];

        return view('library', compact('books', 'loans', 'stats'));
    }

    public function transport()
    {
        $buses = Bus::orderBy('bus_number')->get();
        $drivers = Driver::orderBy('name')->get();
        $routes = TransportRoute::with(['bus', 'driver'])->orderBy('name')->get();
        $stops = TransportStop::orderBy('name')->get();

        return view('transport', compact('buses', 'drivers', 'routes', 'stops'));
    }

    public function files()
    {
        $folders = FileFolder::whereNull('parent_id')->orderBy('name')->get();
        $items = FileItem::whereNull('folder_id')->orderByDesc('created_at')->limit(100)->get();

        return view('files', compact('folders', 'items'));
    }

    public function messenger()
    {
        $me = (int) Session::get('web_user.id');
        $token = Session::get('web_token');

        $conversations = Conversation::whereHas('members', fn ($q) => $q->where('user_id', $me))
            ->with(['members.user', 'messages' => fn ($q) => $q->latest()->limit(1)])
            ->get()
            ->map(function ($c) use ($me) {
                $mine = $c->members->firstWhere('user_id', $me);
                $other = $c->type === 'direct'
                    ? $c->members->reject(fn ($m) => $m->user_id === $me)->first()?->user
                    : null;
                $last = $c->messages->first();

                return (object) [
                    'id' => $c->id,
                    'type' => $c->type,
                    'name' => $c->type === 'saved'
                        ? 'پیام‌های ذخیره‌شده'
                        : ($c->type === 'direct' ? ($other ? trim(($other->first_name ?? '').' '.($other->last_name ?? '')) : 'گفتگو') : ($c->name ?? 'گروه')),
                    'initial' => mb_substr($c->type === 'saved' ? 'ذ' : ($c->name && $c->type !== 'direct' ? $c->name : ($other->first_name ?? '؟')), 0, 1),
                    'isPinned' => (bool) ($mine->is_pinned ?? false),
                    'lastMessage' => $last ? ($last->content ?: ($last->kind === 'poll' ? 'نظرخواهی' : 'پیوست')) : null,
                    'lastAt' => $last?->created_at,
                ];
            })
            ->sortByDesc('isPinned')
            ->values();

        $contacts = User::where('id', '!=', $me)->orderBy('first_name')->limit(50)->get();

        return view('messenger', compact('conversations', 'contacts', 'me', 'token'));
    }
}
