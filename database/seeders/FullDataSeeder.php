<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Full demo dataset — port of backend/seed/seed.js (Node) extended with the
 * enterprise modules, so every page of the React SPA is filled with
 * realistic data:
 *
 *   users (admin + 12 teachers + 261 students), 8 subjects, 9 classes,
 *   class_subjects + class_teachers, ~6.3k grades, ~10k attendance rows
 *   (last ~40 school days), assignments + submissions, announcements,
 *   messages, notifications, academic terms, exams + results, finance
 *   (fee structures / scholarships / invoices / payments / vendors /
 *   budgets / expenses / installments), articles, gallery, calendar,
 *   files, achievements, library, transport, appointments and messenger
 *   conversations with messages and a poll.
 *
 * Assumes a freshly migrated database (run: php artisan migrate:fresh --seed).
 * Idempotency guard: exits early when more than 50 students already exist.
 */
class FullDataSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('students')->count() > 50) {
            $this->command?->warn('FullDataSeeder: دانش‌آموزان قبلاً سید شده‌اند؛ برای اجرای دوباره ابتدا migrate:fresh کنید.');

            return;
        }

        mt_srand(1405);
        $ts = now()->format('Y-m-d H:i:s');

        /* ----------------------------------------------------------
         * helpers
         * -------------------------------------------------------- */
        $fnM = ['علی', 'محمد', 'حسین', 'امیرحسین', 'رضا', 'مهدی', 'سینا', 'آرمین', 'کیان', 'پارسا'];
        $fnF = ['فاطمه', 'زهرا', 'نگار', 'سارا', 'نیلوفر', 'الناز', 'مریم', 'آیدا', 'پارمیس', 'رها'];
        $ln = ['احمدی', 'محمدی', 'حسینی', 'رضایی', 'کریمی', 'موسوی', 'صادقی', 'نوری', 'رحیمی', 'قاسمی'];
        $cities = ['تهران', 'کرج', 'اصفهان', 'شیراز', 'مشهد', 'تبریز', 'قم', 'رشت'];
        $states = ['تهران', 'البرز', 'اصفهان', 'فارس', 'خراسان رضوی', 'آذربایجان شرقی', 'قم', 'گیلان'];
        $streets = ['امام خمینی', 'شریعتی', 'انقلاب', 'ولیعصر', 'بهشتی', 'میرداماد'];
        $rand = function (array $a) {
            return $a[mt_rand(0, count($a) - 1)];
        };
        $randDate = function ($from, $to) {
            $f = Carbon::parse($from);
            $t = Carbon::parse($to);

            return $f->addDays(mt_rand(0, max(0, $f->diffInDays($t))))->format('Y-m-d');
        };
        $randTs = function ($from, $to) use ($randDate) {
            return $randDate($from, $to).' '.str_pad((string) mt_rand(8, 17), 2, '0', STR_PAD_LEFT).':'
                .str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT).':00';
        };
        // Inserts the given rows (keeps $rows intact so callers can keep
        // referencing the dataset afterwards). SQLite requires every row of
        // a multi-row INSERT to share the same columns, so each batch is
        // normalized to the union of all columns first.
        $insert = function (string $table, array $rows, int $chunk = 500): void {
            foreach (array_chunk($rows, $chunk) as $batch) {
                $keys = [];
                foreach ($batch as $row) {
                    foreach (array_keys($row) as $k) {
                        $keys[$k] = true;
                    }
                }
                $keys = array_keys($keys);
                $normalized = [];
                foreach ($batch as $row) {
                    $normalized[] = array_merge(array_fill_keys($keys, null), $row);
                }
                DB::table($table)->insert($normalized);
            }
        };

        $adminHash = Hash::make('Admin@12345', ['rounds' => (int) config('jwt.bcrypt_rounds')]);
        $teacherHash = Hash::make('Teacher@123', ['rounds' => (int) config('jwt.bcrypt_rounds')]);
        $studentHash = Hash::make('Student@123', ['rounds' => (int) config('jwt.bcrypt_rounds')]);

        /* ==========================================================
         * SUBJECTS
         * ======================================================== */
        $subjects = [
            ['id' => 1, 'subject_code' => 'MTH101', 'subject_name' => 'ریاضی', 'credit_hours' => 4],
            ['id' => 2, 'subject_code' => 'PHY101', 'subject_name' => 'فیزیک', 'credit_hours' => 3],
            ['id' => 3, 'subject_code' => 'CHM101', 'subject_name' => 'شیمی', 'credit_hours' => 3],
            ['id' => 4, 'subject_code' => 'BIO101', 'subject_name' => 'زیست‌شناسی', 'credit_hours' => 3],
            ['id' => 5, 'subject_code' => 'LIT101', 'subject_name' => 'ادبیات فارسی', 'credit_hours' => 3],
            ['id' => 6, 'subject_code' => 'ENG101', 'subject_name' => 'زبان انگلیسی', 'credit_hours' => 2],
            ['id' => 7, 'subject_code' => 'HIS101', 'subject_name' => 'تاریخ', 'credit_hours' => 2],
            ['id' => 8, 'subject_code' => 'PE101', 'subject_name' => 'تربیت بدنی', 'credit_hours' => 1],
        ];
        $insert('subjects', $subjects);

        /* ==========================================================
         * USERS + TEACHERS
         * ======================================================== */
        $users = [[
            'id' => 1, 'username' => 'admin', 'email' => 'admin@madresan.ir',
            'password' => $adminHash, 'first_name' => 'مدیر', 'last_name' => 'سیستم',
            'role' => 'admin', 'phone' => null, 'is_active' => true,
            'created_at' => $ts, 'updated_at' => $ts,
        ]];
        $teachers = [];
        for ($i = 0; $i < 12; $i++) {
            $male = $i % 2 === 0;
            $firstName = $male ? $fnM[$i % 10] : $fnF[$i % 10];
            $lastName = $ln[($i * 3) % 10];
            $users[] = [
                'id' => 2 + $i, 'username' => 'teacher'.($i + 1),
                'email' => 'teacher'.($i + 1).'@madresan.ir', 'password' => $teacherHash,
                'first_name' => $firstName, 'last_name' => $lastName, 'role' => 'teacher',
                'phone' => '0912'.str_pad((string) (1000000 + $i * 9173), 7, '0', STR_PAD_LEFT),
                'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts,
            ];
            $teachers[] = [
                'id' => $i + 1, 'user_id' => 2 + $i, 'teacher_id' => 'TCH'.(1000 + $i),
                'qualification' => $i % 3 === 0 ? 'دکتری' : 'کارشناسی ارشد',
                'experience' => 3 + ($i % 12),
                'specialization' => $subjects[$i % 8]['subject_name'],
                'joining_date' => '2019-09-'.str_pad((string) (10 + $i), 2, '0', STR_PAD_LEFT),
                'status' => 'active', 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('users', $users);
        $insert('teachers', $teachers);

        /* ==========================================================
         * CLASSES
         * ======================================================== */
        $classes = [];
        $ci = 0;
        for ($g = 10; $g <= 12; $g++) {
            foreach (['A', 'B', 'C'] as $section) {
                $classes[] = [
                    'id' => $ci + 1, 'class_name' => $g.$section, 'grade' => (string) $g,
                    'class_teacher_id' => ($ci % 12) + 1, 'total_capacity' => 32,
                    'created_at' => $ts, 'updated_at' => $ts,
                ];
                $ci++;
            }
        }
        $insert('classes', $classes);

        /* ==========================================================
         * CLASS_SUBJECTS + CLASS_TEACHERS
         * ======================================================== */
        $classSubjects = [];
        $csId = 1;
        for ($classId = 1; $classId <= 9; $classId++) {
            for ($subjectId = 1; $subjectId <= 8; $subjectId++) {
                $classSubjects[] = [
                    'id' => $csId, 'class_id' => $classId, 'subject_id' => $subjectId,
                    'teacher_id' => ((($classId - 1) * 8 + ($subjectId - 1)) % 12) + 1,
                    'created_at' => $ts, 'updated_at' => $ts,
                ];
                $csId++;
            }
        }
        $insert('class_subjects', $classSubjects);

        $classTeachers = [];
        $ctId = 1;
        foreach ($classes as $klass) {
            $classTeachers[] = [
                'id' => $ctId++, 'class_id' => $klass['id'],
                'teacher_id' => $klass['class_teacher_id'], 'role' => 'معلم اصلی',
                'subject_id' => null, 'status' => 'active', 'start_date' => '2025-09-23',
                'created_at' => $ts, 'updated_at' => $ts,
            ];
            for ($subjectId = 1; $subjectId <= 8; $subjectId++) {
                $cs = $classSubjects[($klass['id'] - 1) * 8 + ($subjectId - 1)];
                $classTeachers[] = [
                    'id' => $ctId++, 'class_id' => $klass['id'],
                    'teacher_id' => $cs['teacher_id'], 'role' => 'دبیر',
                    'subject_id' => $subjectId, 'status' => 'active',
                    'start_date' => '2025-09-23', 'created_at' => $ts, 'updated_at' => $ts,
                ];
            }
        }
        $insert('class_teachers', $classTeachers);

        /* ==========================================================
         * STUDENTS (261 — 28/29/30 per class)
         * ======================================================== */
        $studentUsers = [];
        $students = [];
        $classRanges = [];
        $sid = 1;
        for ($classId = 1; $classId <= 9; $classId++) {
            $n = 28 + (($classId - 1) % 3);
            $classRanges[$classId] = [$sid, $sid + $n - 1];
            $grade = (int) $classes[$classId - 1]['grade'];
            for ($i = 0; $i < $n; $i++) {
                $male = ($sid + $i) % 2 === 0;
                $firstName = $male ? $fnM[($sid + $i) % 10] : $fnF[($sid + $i) % 10];
                $lastName = $ln[($sid * 2 + $i) % 10];
                $dob = (2010 - ($grade - 10)).'-'.str_pad((string) mt_rand(1, 12), 2, '0', STR_PAD_LEFT)
                    .'-'.str_pad((string) mt_rand(1, 28), 2, '0', STR_PAD_LEFT);
                $studentUsers[] = [
                    'id' => 13 + $sid, 'username' => 'student'.$sid,
                    'email' => 'student'.$sid.'@student.madresan.ir', 'password' => $studentHash,
                    'first_name' => $firstName, 'last_name' => $lastName, 'role' => 'student',
                    'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts,
                ];
                $students[] = [
                    'id' => $sid, 'user_id' => 13 + $sid, 'student_id' => 'STU'.(10000 + $sid),
                    'date_of_birth' => $dob, 'gender' => $male ? 'م' : 'ز',
                    'address' => 'خیابان '.$rand($streets).'، کوچه '.mt_rand(1, 30).'، پلاک '.mt_rand(1, 200),
                    'city' => $rand($cities), 'state' => $rand($states),
                    'zip_code' => (string) mt_rand(1000000000, 9999999999),
                    'parent_name' => 'والدین '.$lastName, 'parent_phone' => '0919'.(2000000 + $sid),
                    'class_id' => $classId,
                    'enrollment_date' => '2023-09-'.str_pad((string) mt_rand(1, 28), 2, '0', STR_PAD_LEFT),
                    'status' => 'active', 'created_at' => $ts, 'updated_at' => $ts,
                ];
                $sid++;
            }
        }
        $insert('users', $studentUsers);
        $insert('students', $students);

        /* ==========================================================
         * SCHOOL SETTINGS
         * ======================================================== */
        DB::table('school_settings')->insert([
            'id' => 1, 'school_name' => 'دبیرستان فرزانگان', 'school_code' => 'FRZ-1405',
            'contact_email' => 'info@madresan.ir', 'contact_phone' => '021-88776655',
            'address' => 'تهران، خیابان ولیعصر، کوچه فرزانگان، پلاک ۱۲',
            'current_academic_year' => 2026, 'grading_max' => 20, 'passing_score' => 50,
            'currency' => 'تومان', 'currency_symbol' => 'تومان', 'default_theme' => 'light',
            'created_at' => $ts, 'updated_at' => $ts,
        ]);

        /* ==========================================================
         * GRADES (~6.3k: student × subject × midterm/final/assignment)
         * ======================================================== */
        $grades = [];
        $commentPool = ['تلاش بیشتری لازم است', 'عالی بود، ادامه بده', 'پیشرفت خوبی داشت', 'به تمرین بیشتری نیاز دارد'];
        foreach ($students as $st) {
            foreach ($subjects as $sub) {
                foreach (['midterm', 'final', 'assignment'] as $type) {
                    $cs = $classSubjects[($st['class_id'] - 1) * 8 + ($sub['id'] - 1)];
                    $grades[] = [
                        'student_id' => $st['id'], 'subject_id' => $sub['id'], 'class_id' => $st['class_id'],
                        'assessment_type' => $type, 'marks' => round(mt_rand(105, 198) / 10, 1),
                        'max_marks' => 20, 'basis' => null, 'source' => 'manual',
                        'comments' => mt_rand(0, 3) === 0 ? $rand($commentPool) : null,
                        'recorded_by' => $cs['teacher_id'] + 1,
                        'recorded_date' => $randTs('2026-03-01', '2026-08-25'),
                        'created_at' => $ts, 'updated_at' => $ts,
                    ];
                    if (count($grades) >= 1000) {
                        $insert('grades', $grades);
                        $grades = [];
                    }
                }
            }
        }
        $insert('grades', $grades);

        /* ==========================================================
         * ATTENDANCE (last ~40 school days, ~10k rows)
         * ======================================================== */
        $schoolDays = [];
        $d = now()->startOfDay();
        while (count($schoolDays) < 40) {
            if ($d->dayOfWeek !== Carbon::FRIDAY) {
                $schoolDays[] = $d->copy();
            }
            $d->subDay();
        }
        sort($schoolDays);
        $attendance = [];
        foreach ($schoolDays as $day) {
            $date = $day->format('Y-m-d');
            foreach ($students as $st) {
                $roll = mt_rand(0, 99);
                $status = $roll < 87 ? 'present' : ($roll < 95 ? 'leave' : 'absent');
                $cs = $classSubjects[($st['class_id'] - 1) * 8];
                $attendance[] = [
                    'student_id' => $st['id'], 'class_id' => $st['class_id'],
                    'attendance_date' => $date, 'status' => $status,
                    'marked_by' => $cs['teacher_id'] + 1,
                    'created_at' => $ts, 'updated_at' => $ts,
                ];
                if (count($attendance) >= 1000) {
                    $insert('attendance', $attendance);
                    $attendance = [];
                }
            }
        }
        $insert('attendance', $attendance);

        /* ==========================================================
         * ASSIGNMENTS + SUBMISSIONS
         * ======================================================== */
        $assignments = [];
        $assignmentTitles = ['تمرین فصل', 'پروژه پایانی', 'کاربرگ هفتگی', 'تحقیق موضوعی', 'حل مسائل نمونه'];
        $asgId = 1;
        foreach ($classes as $klass) {
            for ($a = 0; $a < 3; $a++) {
                $subjectId = (($klass['id'] - 1) * 3 + $a) % 8 + 1;
                $cs = $classSubjects[($klass['id'] - 1) * 8 + ($subjectId - 1)];
                $assignments[] = [
                    'id' => $asgId,
                    'title' => $rand($assignmentTitles).' — '.$subjects[$subjectId - 1]['subject_name'],
                    'description' => 'این تکلیف برای دانش‌آموزان کلاس '.$klass['class_name']
                        .' ارسال شده است. پاسخ‌ها باید تا مهلت تعیین‌شده تحویل داده شوند.',
                    'class_id' => $klass['id'], 'subject_id' => $subjectId,
                    'created_by' => $cs['teacher_id'] + 1,
                    'due_date' => $randDate('2026-08-05', '2026-10-10'),
                    'due_time' => str_pad((string) mt_rand(12, 20), 2, '0', STR_PAD_LEFT).':00',
                    'rubric' => json_encode([['criterion' => 'صحیح بودن پاسخ', 'weight' => 70], ['criterion' => 'نظم و ارائه', 'weight' => 30]]),
                    'is_published' => true, 'created_at' => $ts, 'updated_at' => $ts,
                ];
                $asgId++;
            }
        }
        $insert('assignments', $assignments);

        $submissions = [];
        foreach ($assignments as $asg) {
            [$lo, $hi] = $classRanges[$asg['class_id']];
            for ($stId = $lo; $stId <= $hi; $stId++) {
                if (mt_rand(0, 99) < 78) {
                    $submissions[] = [
                        'assignment_id' => $asg['id'], 'student_id' => $stId,
                        'submission_date' => $randTs('2026-08-01', '2026-09-30'),
                        'status' => mt_rand(0, 9) === 0 ? 'late' : 'submitted',
                        'grade' => round(mt_rand(100, 198) / 10, 1),
                        'feedback' => mt_rand(0, 2) === 0 ? $rand(['خوب بود', 'کامل‌تر پاسخ بده', 'عالی']) : null,
                        'graded_by' => $asg['created_by'], 'graded_date' => $ts,
                        'created_at' => $ts, 'updated_at' => $ts,
                    ];
                } else {
                    $submissions[] = [
                        'assignment_id' => $asg['id'], 'student_id' => $stId,
                        'submission_date' => null, 'status' => 'not_submitted',
                        'grade' => null, 'feedback' => null,
                        'graded_by' => null, 'graded_date' => null,
                        'created_at' => $ts, 'updated_at' => $ts,
                    ];
                }
                if (count($submissions) >= 800) {
                    $insert('submissions', $submissions);
                    $submissions = [];
                }
            }
        }
        $insert('submissions', $submissions);

        /* ==========================================================
         * ANNOUNCEMENTS
         * ======================================================== */
        $announcements = [
            ['title' => 'ثبت‌نام ترم جدید آغاز شد', 'target' => 'all', 'grade' => null, 'class' => null],
            ['title' => 'برگزاری جشن روز دانش‌آموز', 'target' => 'all', 'grade' => null, 'class' => null],
            ['title' => 'اردوی علمی موزه علوم و فناوری', 'target' => 'grade', 'grade' => 10, 'class' => null],
            ['title' => 'آغاز امتحانات میان‌ترم', 'target' => 'all', 'grade' => null, 'class' => null],
            ['title' => 'کارگاه مهارت‌های مطالعه', 'target' => 'grade', 'grade' => 11, 'class' => null],
            ['title' => 'جلسه انجمن اولیا و مربیان', 'target' => 'all', 'grade' => null, 'class' => null],
            ['title' => 'مسابقات ورزشی درون‌مدرسه‌ای', 'target' => 'class', 'grade' => null, 'class' => 1],
            ['title' => 'توزیع کارنامه نیمسال اول', 'target' => 'all', 'grade' => null, 'class' => null],
            ['title' => 'بازدید از نمایشگاه کتاب', 'target' => 'grade', 'grade' => 12, 'class' => null],
            ['title' => 'شروع کلاس‌های آمادگی کنکور', 'target' => 'grade', 'grade' => 12, 'class' => null],
            ['title' => 'مسابقه قرآن و عترت مدرسه', 'target' => 'all', 'grade' => null, 'class' => null],
            ['title' => 'مراسم بزرگداشت هفته معلم', 'target' => 'all', 'grade' => null, 'class' => null],
        ];
        $annRows = [];
        foreach ($announcements as $i => $a) {
            $annRows[] = [
                'id' => $i + 1, 'title' => $a['title'],
                'content' => 'اطلاعیه «'.$a['title'].'» — متن کامل اطلاعیه در این بخش قرار می‌گیرد. لطفاً تاریخ‌های اعلام‌شده را در تقویم مدرسه پیگیری کنید.',
                'created_by' => 1, 'target_audience' => $a['target'],
                'target_grade' => $a['grade'], 'target_class_id' => $a['class'],
                'is_published' => true, 'publish_date' => $randTs('2026-06-01', '2026-08-25'),
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('announcements', $annRows);

        /* ==========================================================
         * MESSAGES (traditional inbox)
         * ======================================================== */
        $msgSubjects = ['دعوت به جلسه', 'برنامه هفتگی', 'نمرات میان‌ترم', 'هماهنگی اردو', 'گزارش پیشرفت کلاس', 'پیگیری تکالیف'];
        $messages = [];
        $msgId = 1;
        for ($i = 0; $i < 12; $i++) {
            $messages[] = [
                'id' => $msgId++, 'sender_id' => 1, 'recipient_id' => 2 + $i,
                'subject' => $rand($msgSubjects),
                'content' => 'با سلام و احترام، لطفاً در رابطه با «'.$rand($msgSubjects).'» هماهنگی‌های لازم را انجام دهید. با تشکر.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-06-01', '2026-08-20'),
                'updated_at' => $ts,
            ];
        }
        for ($i = 0; $i < 8; $i++) {
            $teacherUser = 2 + ($i % 12);
            $messages[] = [
                'id' => $msgId++, 'sender_id' => $teacherUser, 'recipient_id' => 1,
                'subject' => $rand($msgSubjects),
                'content' => 'سلام، گزارش عملکرد دانش‌آموزان کلاس را ارسال می‌کنم. در صورت نیاز آماده توضیح بیشتر هستم.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-06-01', '2026-08-20'),
                'updated_at' => $ts,
            ];
        }
        for ($i = 0; $i < 8; $i++) {
            $messages[] = [
                'id' => $msgId++, 'sender_id' => 2 + ($i % 12), 'recipient_id' => 14 + $i * 10,
                'subject' => $rand($msgSubjects),
                'content' => 'سلام، لطفاً تکلیف این هفته را از سامانه دریافت و تا مهلت مقرر تحویل دهید.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-06-01', '2026-08-20'),
                'updated_at' => $ts,
            ];
        }
        $insert('messages', $messages);

        /* ==========================================================
         * NOTIFICATIONS
         * ======================================================== */
        $notifications = [];
        $notifId = 1;
        for ($i = 0; $i < 20; $i++) {
            $studentUserId = 14 + mt_rand(0, 260);
            $subject = $rand($subjects);
            $notifications[] = [
                'id' => $notifId++, 'user_id' => $studentUserId, 'type' => 'grade_posted',
                'title' => 'نمره جدید ثبت شد',
                'message' => 'نمره '.$subject['subject_name'].' شما در سامانه ثبت شد.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-07-01', '2026-08-25'),
                'updated_at' => $ts,
            ];
        }
        for ($i = 0; $i < 10; $i++) {
            $notifications[] = [
                'id' => $notifId++, 'user_id' => 14 + mt_rand(0, 260), 'type' => 'assignment_due',
                'title' => 'مهلت تکلیف نزدیک است',
                'message' => 'تکلیف '.$rand(['ریاضی', 'فیزیک', 'شیمی', 'ادبیات فارسی']).' تا پایان هفته باید تحویل داده شود.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-07-01', '2026-08-25'),
                'updated_at' => $ts,
            ];
        }
        for ($i = 0; $i < 10; $i++) {
            $notifications[] = [
                'id' => $notifId++, 'user_id' => 2 + mt_rand(0, 11), 'type' => 'announcement',
                'title' => 'اطلاعیه جدید منتشر شد',
                'message' => 'اطلاعیه جدیدی در سامانه منتشر شده است.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-07-01', '2026-08-25'),
                'updated_at' => $ts,
            ];
        }
        for ($i = 0; $i < 10; $i++) {
            $notifications[] = [
                'id' => $notifId++, 'user_id' => 14 + mt_rand(0, 260), 'type' => 'attendance_alert',
                'title' => 'پیام حضور و غیاب',
                'message' => 'غیبت یا مرخصی شما در روز '.$randDate('2026-07-01', '2026-08-20').' ثبت شده است.',
                'is_read' => mt_rand(0, 1) === 0, 'created_at' => $randTs('2026-07-01', '2026-08-25'),
                'updated_at' => $ts,
            ];
        }
        $insert('notifications', $notifications);

        /* ==========================================================
         * ACADEMIC TERMS + EXAMS + RESULTS
         * ======================================================== */
        DB::table('academic_terms')->insert([
            ['id' => 1, 'name' => 'نیمسال اول ۱۴۰۴-۱۴۰۵', 'start_date' => '2025-09-23', 'end_date' => '2026-01-20', 'is_active' => false, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'name' => 'نیمسال دوم ۱۴۰۴-۱۴۰۵', 'start_date' => '2026-01-21', 'end_date' => '2026-06-20', 'is_active' => false, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'name' => 'ترم تابستان ۱۴۰۵', 'start_date' => '2026-06-21', 'end_date' => '2026-09-20', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        $exams = [];
        $examId = 1;
        foreach ($classes as $klass) {
            for ($e = 0; $e < 4; $e++) {
                $subjectId = (($klass['id'] - 1) * 4 + $e) % 8 + 1;
                $type = $e % 2 === 0 ? 'midterm' : 'final';
                $cs = $classSubjects[($klass['id'] - 1) * 8 + ($subjectId - 1)];
                $exams[] = [
                    'id' => $examId, 'term_id' => 3,
                    'title' => ($type === 'midterm' ? 'آزمون میان‌ترم' : 'آزمون نهایی').' '.$subjects[$subjectId - 1]['subject_name'],
                    'class_id' => $klass['id'], 'subject_id' => $subjectId,
                    'exam_type' => $type, 'exam_date' => $randDate('2026-07-05', '2026-10-12'),
                    'start_time' => str_pad((string) mt_rand(8, 10), 2, '0', STR_PAD_LEFT).':00',
                    'end_time' => str_pad((string) mt_rand(11, 13), 2, '0', STR_PAD_LEFT).':00',
                    'duration_minutes' => 90, 'max_marks' => 20, 'weight' => 100,
                    'status' => $type === 'final' ? 'graded' : 'published',
                    'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
                ];
                $examId++;
            }
        }
        $insert('exams', $exams);

        $examResults = [];
        foreach ($exams as $ex) {
            [$lo, $hi] = $classRanges[$ex['class_id']];
            $cs = $classSubjects[($ex['class_id'] - 1) * 8 + ($ex['subject_id'] - 1)];
            $finalized = $ex['status'] === 'graded';
            for ($stId = $lo; $stId <= $hi; $stId++) {
                $examResults[] = [
                    'exam_id' => $ex['id'], 'student_id' => $stId,
                    'marks' => round(mt_rand(105, 198) / 10, 1), 'max_marks' => 20,
                    'is_finalized' => $finalized,
                    'finalized_by' => $finalized ? 1 : null,
                    'finalized_at' => $finalized ? $ts : null,
                    'graded_by' => $cs['teacher_id'] + 1,
                    'created_at' => $ts, 'updated_at' => $ts,
                ];
                if (count($examResults) >= 800) {
                    $insert('exam_results', $examResults);
                    $examResults = [];
                }
            }
        }
        $insert('exam_results', $examResults);

        /* ==========================================================
         * FINANCE
         * ======================================================== */
        $fees = [];
        foreach ($classes as $klass) {
            $amount = (12 + ((int) $klass['grade'] - 10) * 2 + (($klass['id'] - 1) % 3)) * 1000000;
            $fees[] = [
                'id' => $klass['id'],
                'title' => 'شهریه سالانه پایه '.$klass['grade'].' — '.$klass['class_name'],
                'class_id' => $klass['id'], 'amount' => $amount, 'recurrence' => 'yearly',
                'academic_year' => 2026,
                'description' => 'شهریه یک سال تحصیلی ۱۴۰۴-۱۴۰۵',
                'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('fee_structures', $fees);

        $scholarships = [];
        for ($i = 0; $i < 6; $i++) {
            $scholarships[] = [
                'id' => $i + 1, 'title' => $rand(['تسهیلات استعداد درخشان', 'تخفیف خانواده‌های ایثارگر', 'حمایت تحصیلی', 'تخفیف شهریه']),
                'type' => 'percent', 'value' => [10, 15, 20, 25, 30, 50][$i],
                'student_id' => 14 + $i * 40, 'is_active' => true,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('scholarships', $scholarships);

        $invoices = [];
        $invId = 1;
        foreach ($students as $st) {
            $fee = $fees[$st['class_id'] - 1];
            $discount = 0;
            $scholarshipId = null;
            foreach ($scholarships as $sch) {
                if ($sch['student_id'] === $st['id']) {
                    $discount = (int) round($fee['amount'] * $sch['value'] / 100);
                    $scholarshipId = $sch['id'];
                    break;
                }
            }
            $statusRoll = mt_rand(0, 99);
            $status = $statusRoll < 75 ? 'paid' : ($statusRoll < 92 ? 'partial' : 'overdue');
            $invoices[] = [
                'id' => $invId, 'invoice_no' => 'INV-1404-'.str_pad((string) $invId, 5, '0', STR_PAD_LEFT),
                'student_id' => $st['id'], 'title' => 'شهریه '.$fee['title'],
                'amount' => $fee['amount'], 'discount_amount' => $discount, 'scholarship_id' => $scholarshipId,
                'due_date' => '2026-10-15', 'status' => $status, 'is_recurring' => false,
                'fee_structure_id' => $fee['id'], 'academic_year' => 2026,
                'issued_by' => 1, 'issued_at' => $randTs('2026-05-15', '2026-08-01'),
                'created_at' => $ts, 'updated_at' => $ts,
            ];
            $invId++;
        }
        $insert('invoices', $invoices);

        $payments = [];
        $pmtId = 1;
        foreach ($invoices as $inv) {
            $net = $inv['amount'] - $inv['discount_amount'];
            if ($inv['status'] === 'paid') {
                $payments[] = [
                    'id' => $pmtId, 'invoice_id' => $inv['id'], 'student_id' => $inv['student_id'],
                    'amount' => $net, 'method' => $rand(['cash', 'card', 'transfer', 'online']),
                    'type' => 'payment', 'receipt_no' => 'RCP-'.str_pad((string) $pmtId, 5, '0', STR_PAD_LEFT),
                    'paid_at' => $randTs('2026-06-01', '2026-09-01'), 'received_by' => 1,
                    'created_at' => $ts,
                ];
                $pmtId++;
            } elseif ($inv['status'] === 'partial') {
                $payments[] = [
                    'id' => $pmtId, 'invoice_id' => $inv['id'], 'student_id' => $inv['student_id'],
                    'amount' => (int) round($net / 2), 'method' => $rand(['cash', 'card']),
                    'type' => 'payment', 'receipt_no' => 'RCP-'.str_pad((string) $pmtId, 5, '0', STR_PAD_LEFT),
                    'paid_at' => $randTs('2026-06-01', '2026-08-01'), 'received_by' => 1,
                    'created_at' => $ts,
                ];
                $pmtId++;
            }
        }
        $insert('payments', $payments);

        $installments = [];
        foreach ($invoices as $inv) {
            if ($inv['status'] === 'partial' || mt_rand(0, 2) === 0) {
                $partAmount = (int) round(($inv['amount'] - $inv['discount_amount']) / 2);
                $installments[] = [
                    'invoice_id' => $inv['id'], 'part_no' => 1, 'amount' => $partAmount,
                    'due_date' => '2026-07-15', 'is_paid' => true, 'paid_at' => '2026-07-10 10:00:00',
                    'paid_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
                ];
                $installments[] = [
                    'invoice_id' => $inv['id'], 'part_no' => 2, 'amount' => $partAmount,
                    'due_date' => '2026-10-15', 'is_paid' => false, 'paid_at' => null,
                    'paid_by' => null, 'created_at' => $ts, 'updated_at' => $ts,
                ];
            }
        }
        $insert('installments', $installments);

        $vendorNames = ['لوازم‌التحریر البرز', 'شرکت تأسیسات آریا', 'چاپ و نشر دانش', 'تجهیزات ورزشی پارس', 'بوفه مدرسه', 'خدمات نظافتی پاکیزه', 'کتابفروشی فرهنگ', 'تعمیرات و نگهداری ساختمان'];
        $vendors = [];
        foreach ($vendorNames as $i => $name) {
            $vendors[] = [
                'id' => $i + 1, 'name' => $name, 'category' => $rand(['تجهیزات', 'خدمات', 'لوازم تحریر', 'نگهداری']),
                'contact_person' => $rand($ln).' '.$rand(['مهندس', 'آقای', 'خانم']),
                'phone' => '021-'.str_pad((string) mt_rand(10000000, 99999999), 8, '0', STR_PAD_LEFT),
                'email' => 'vendor'.($i + 1).'@example.ir',
                'address' => 'تهران، '.$rand($streets),
                'notes' => null, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('vendors', $vendors);

        $budgetDefs = [['تجهیزات آموزشی', 250000000], ['کتاب و منابع', 80000000], ['ورزشی', 60000000], ['نگهداری ساختمان', 150000000], ['فناوری اطلاعات', 120000000], ['فرهنگی و هنری', 50000000]];
        $budgets = [];
        foreach ($budgetDefs as $i => [$cat, $amt]) {
            $budgets[] = [
                'id' => $i + 1, 'title' => 'بودجه '.$cat.' سال ۱۴۰۴', 'category' => $cat,
                'year' => 2026, 'amount' => $amt, 'notes' => null,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('budgets', $budgets);

        $expenses = [];
        $expenseCats = ['تجهیزات', 'خدمات', 'لوازم تحریر', 'نگهداری', 'ایاب و ذهاب'];
        for ($i = 0; $i < 25; $i++) {
            $expenses[] = [
                'id' => $i + 1, 'title' => $rand(['خرید لوازم تحریر', 'تعمیر سیستم سرمایشی', 'شارژ کارتریج', 'خرید تجهیزات ورزشی', 'سرویس ایاب و ذهاب', 'خرید کتاب کتابخانه', 'نظافت و بهداشت']),
                'category' => $rand($expenseCats),
                'amount' => mt_rand(500000, 30000000),
                'vendor_id' => mt_rand(1, count($vendors)),
                'budget_id' => mt_rand(1, count($budgets)),
                'expense_date' => $randDate('2026-04-01', '2026-08-20'),
                'notes' => null, 'paid_by' => 1,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('expenses', $expenses);

        /* ==========================================================
         * ARTICLES / KNOWLEDGE CENTER
         * ======================================================== */
        DB::table('article_categories')->insert([
            ['id' => 1, 'name' => 'آموزشی', 'slug' => 'educational', 'created_at' => $ts],
            ['id' => 2, 'name' => 'تربیتی', 'slug' => 'upbringing', 'created_at' => $ts],
            ['id' => 3, 'name' => 'اخبار مدرسه', 'slug' => 'news', 'created_at' => $ts],
            ['id' => 4, 'name' => 'علمی', 'slug' => 'science', 'created_at' => $ts],
            ['id' => 5, 'name' => 'فرهنگی', 'slug' => 'cultural', 'created_at' => $ts],
        ]);
        DB::table('article_tags')->insert([
            ['id' => 1, 'name' => 'مطالعه', 'slug' => 'study'],
            ['id' => 2, 'name' => 'امتحانات', 'slug' => 'exams'],
            ['id' => 3, 'name' => 'برنامه‌ریزی', 'slug' => 'planning'],
            ['id' => 4, 'name' => 'سلامت', 'slug' => 'health'],
            ['id' => 5, 'name' => 'مشاوره', 'slug' => 'counseling'],
            ['id' => 6, 'name' => 'رویداد', 'slug' => 'event'],
            ['id' => 7, 'name' => 'کتابخوانی', 'slug' => 'reading'],
            ['id' => 8, 'name' => 'فناوری', 'slug' => 'tech'],
        ]);

        $articleTitles = [
            'روش‌های مؤثر مطالعه در ایام امتحانات',
            'اهمیت خواب کافی برای یادگیری',
            'نکات طلایی مدیریت زمان',
            'آشنایی با رشته‌های دانشگاهی',
            'برگزاری جشن روز دانش‌آموز',
            'گزارش اردوی علمی موزه علوم',
            'تغذیه سالم برای دانش‌آموزان',
            'چگونه با استرس امتحان کنار بیاییم',
            'برنامه‌ریزی درسی هفتگی',
            'آسیب‌های فضای مجازی',
            'خبر: افتتاح کتابخانه جدید مدرسه',
            'همکاری اولیا و مدرسه',
            'معرفی باشگاه‌های فوق‌برنامه مدرسه',
            'مسابقات قرآن و عترت مدرسه',
            'یادداشت مدیر مدرسه',
        ];
        $articles = [];
        foreach ($articleTitles as $i => $t) {
            $articles[] = [
                'id' => $i + 1, 'title' => $t, 'slug' => 'article-'.($i + 1),
                'excerpt' => 'خلاصه‌ای از «'.$t.'» برای نمایش در فهرست مقالات.',
                'content' => json_encode([
                    ['type' => 'paragraph', 'text' => 'متن کامل «'.$t.'» در این بخش قرار می‌گیرد. این یک متن نمونه برای نمایش در صفحه مرکز دانش است.'],
                    ['type' => 'heading', 'text' => 'بخش اول'],
                    ['type' => 'paragraph', 'text' => 'می‌توانید بخش‌های مختلفی به مقاله اضافه کنید: تیتر، پاراگراف، تصویر و فهرست. این ساختار با بلاک‌های JSON ذخیره می‌شود.'],
                ]),
                'category_id' => ($i % 5) + 1, 'author_id' => 2 + ($i % 12),
                'status' => $i % 12 === 0 ? 'draft' : 'published',
                'published_at' => $i % 12 === 0 ? null : $randTs('2026-05-01', '2026-08-25'),
                'view_count' => mt_rand(50, 1500), 'reading_time' => mt_rand(2, 12),
                'is_featured' => $i < 3, 'is_commentable' => true,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('articles', $articles);

        $tagLinks = [];
        $tlId = 1;
        foreach ($articles as $art) {
            $tagLinks[] = ['id' => $tlId++, 'article_id' => $art['id'], 'tag_id' => ($art['id'] % 8) + 1];
            $tagLinks[] = ['id' => $tlId++, 'article_id' => $art['id'], 'tag_id' => (($art['id'] + 3) % 8) + 1];
        }
        $insert('article_tag_links', $tagLinks);

        $articleComments = [];
        $acId = 1;
        for ($i = 0; $i < 30; $i++) {
            $articleComments[] = [
                'id' => $acId++, 'article_id' => mt_rand(1, count($articles)),
                'user_id' => 2 + mt_rand(0, 11), 'content' => 'مطلب بسیار مفیدی بود، ممنون از تیم مدرسه.',
                'is_approved' => true, 'created_at' => $randTs('2026-05-01', '2026-08-20'),
            ];
        }
        $insert('article_comments', $articleComments);

        $bookmarks = [];
        $bmId = 1;
        $seen = [];
        while (count($bookmarks) < 25) {
            $a = mt_rand(1, count($articles));
            $u = 14 + mt_rand(0, 260);
            $key = $a.'-'.$u;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $bookmarks[] = ['id' => $bmId++, 'article_id' => $a, 'user_id' => $u, 'created_at' => $randTs('2026-05-01', '2026-08-20')];
        }
        $insert('article_bookmarks', $bookmarks);

        $reactions = [];
        $rxId = 1;
        $seen = [];
        while (count($reactions) < 30) {
            $a = mt_rand(1, count($articles));
            $u = 14 + mt_rand(0, 260);
            $key = $a.'-'.$u;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $reactions[] = ['id' => $rxId++, 'article_id' => $a, 'user_id' => $u, 'reaction' => 'like', 'created_at' => $randTs('2026-05-01', '2026-08-20')];
        }
        $insert('article_reactions', $reactions);

        /* ==========================================================
         * GALLERY
         * ======================================================== */
        $albums = [
            ['id' => 1, 'title' => 'اردوی علمی', 'description' => 'تصاویر اردوی علمی موزه علوم', 'is_public' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'title' => 'جشن‌ها و مراسم', 'description' => 'جشن روز دانش‌آموز و مناسبت‌ها', 'is_public' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'title' => 'مسابقات ورزشی', 'description' => 'مسابقات درون‌مدرسه‌ای', 'is_public' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'title' => 'افتخارات', 'description' => 'لحظه‌های افتخارآفرین دانش‌آموزان', 'is_public' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'title' => 'فضای آموزشی', 'description' => 'کلاس‌ها و فضای مدرسه', 'is_public' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
        ];
        $insert('albums', $albums);

        $mediaItems = [];
        for ($i = 0; $i < 18; $i++) {
            $mediaItems[] = [
                'id' => $i + 1, 'album_id' => ($i % 5) + 1,
                'title' => $rand(['تصویر '.($i + 1), 'گزارش تصویری', 'لحظه‌های به یادماندنی']),
                'type' => 'image', 'url' => 'https://picsum.photos/seed/gallery'.($i + 1).'/800/600',
                'thumbnail_url' => 'https://picsum.photos/seed/gallery'.($i + 1).'/400/300',
                'mime_type' => 'image/jpeg', 'size_bytes' => mt_rand(120000, 1500000),
                'width' => 800, 'height' => 600, 'is_public' => true,
                'uploaded_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('media_items', $mediaItems);

        $mediaComments = [];
        for ($i = 0; $i < 12; $i++) {
            $mediaComments[] = [
                'id' => $i + 1, 'media_item_id' => mt_rand(1, 18), 'user_id' => 2 + mt_rand(0, 11),
                'content' => 'چه خاطرات خوبی!', 'created_at' => $randTs('2026-05-01', '2026-08-20'),
            ];
        }
        $insert('media_comments', $mediaComments);

        $mediaFavorites = [];
        $mfId = 1;
        $seen = [];
        while (count($mediaFavorites) < 20) {
            $m = mt_rand(1, 18);
            $u = 14 + mt_rand(0, 260);
            $key = $m.'-'.$u;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $mediaFavorites[] = ['id' => $mfId++, 'media_item_id' => $m, 'user_id' => $u, 'created_at' => $randTs('2026-05-01', '2026-08-20')];
        }
        $insert('media_favorites', $mediaFavorites);

        /* ==========================================================
         * CALENDAR / ROOMS / EVENTS
         * ======================================================== */
        $rooms = [
            ['id' => 1, 'name' => 'کلاس ۱۰۱', 'location' => 'طبقه اول', 'capacity' => 32, 'room_type' => 'classroom', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'name' => 'کلاس ۱۰۲', 'location' => 'طبقه اول', 'capacity' => 32, 'room_type' => 'classroom', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'name' => 'آزمایشگاه فیزیک', 'location' => 'طبقه دوم', 'capacity' => 24, 'room_type' => 'lab', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'name' => 'سالن اجتماعات', 'location' => 'طبقه همکف', 'capacity' => 200, 'room_type' => 'auditorium', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'name' => 'کتابخانه', 'location' => 'طبقه دوم', 'capacity' => 40, 'room_type' => 'library', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'name' => 'سالن ورزش', 'location' => 'زیرزمین', 'capacity' => 80, 'room_type' => 'gym', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ];
        $insert('rooms', $rooms);

        $eventTitles = ['جلسه شورای دبیران', 'آزمون آزمایشی', 'روز درختکاری', 'اردوی تفریحی', 'جلسه اولیا', 'برگزاری مسابقات', 'مراسم صبحگاهی', 'کارگاه برنامه‌نویسی', 'بازدید موزه', 'جشن پایان سال', 'امتحان میان‌ترم', 'روز مادر', 'نمایشگاه دستاوردها', 'مسابقه خوشنویسی', 'جلسه هماهنگی اردو'];
        $events = [];
        for ($i = 0; $i < 22; $i++) {
            $events[] = [
                'id' => $i + 1, 'title' => $rand($eventTitles), 'description' => null,
                'event_type' => $rand(['general', 'meeting', 'holiday', 'deadline', 'exam', 'class']),
                'start_at' => now()->addDays(mt_rand(0, 60))->format('Y-m-d').' '.str_pad((string) mt_rand(8, 16), 2, '0', STR_PAD_LEFT).':00:00',
                'end_at' => null, 'all_day' => mt_rand(0, 3) === 0,
                'recurring_rule' => null, 'color' => $rand(['#2563EB', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6']),
                'location' => mt_rand(0, 2) === 0 ? $rand(['سالن اجتماعات', 'حیاط مدرسه', 'کلاس ۱۰۱', 'کتابخانه']) : null,
                'room_id' => mt_rand(0, 2) === 0 ? mt_rand(1, 6) : null,
                'class_id' => mt_rand(0, 1) === 0 ? mt_rand(1, 9) : null,
                'is_public' => true, 'created_by' => 1,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('events', $events);

        $attendees = [];
        $atId = 1;
        $seenAtt = [];
        while (count($attendees) < 30) {
            $eventId = mt_rand(1, 22);
            $userId = 2 + mt_rand(0, 11);
            $key = $eventId.'-'.$userId;
            if (isset($seenAtt[$key])) {
                continue;
            }
            $seenAtt[$key] = true;
            $attendees[] = ['id' => $atId++, 'event_id' => $eventId, 'user_id' => $userId, 'status' => 'invited'];
        }
        $insert('event_attendees', $attendees);

        /* ==========================================================
         * FILES & DOCUMENTS
         * ======================================================== */
        $fileFolders = [
            ['id' => 1, 'name' => 'مستندات اداری', 'parent_id' => null, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'name' => 'برنامه هفتگی', 'parent_id' => null, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'name' => 'بخشنامه‌ها', 'parent_id' => 1, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'name' => 'آرشیو آزمون‌ها', 'parent_id' => null, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'name' => 'پروژه‌های دانش‌آموزی', 'parent_id' => null, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
        ];
        $insert('file_folders', $fileFolders);

        $fileItems = [];
        $fileNames = ['آیین‌نامه انضباطی.pdf', 'برنامه هفتگی پایه دهم.xlsx', 'فرم ثبت‌نام.pdf', 'بخشنامه امتحانات نهایی.pdf', 'آزمون ریاضی میان‌ترم.pdf', 'پروژه علوم - انرژی خورشیدی.docx', 'گزارش عملکرد سالانه.pdf', 'تقویم آموزشی ۱۴۰۴-۱۴۰۵.pdf', 'نمرات نوبت اول.xlsx', 'آزمون فیزیک نهایی.pdf', 'شیوه‌نامه انتخاب رشته.pdf', 'لیست کتاب‌های پیشنهادی.pdf', 'کارنامه نمونه.pdf', 'جزوه ادبیات فارسی.pdf'];
        foreach ($fileNames as $i => $name) {
            $fileItems[] = [
                'id' => $i + 1, 'name' => $name, 'folder_id' => ($i % 5) + 1,
                'url' => '/uploads/demo/'.str_replace(' ', '-', $name),
                'size_bytes' => mt_rand(20000, 3000000),
                'mime_type' => $rand(['application/pdf', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/msword']),
                'version' => 1, 'is_trashed' => false, 'is_favorite' => mt_rand(0, 4) === 0,
                'uploaded_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('file_items', $fileItems);

        $fileShares = [];
        foreach ($fileItems as $i => $item) {
            if (mt_rand(0, 2) === 0) {
                $fileShares[] = [
                    'file_item_id' => $item['id'], 'shared_with_user_id' => 2 + mt_rand(0, 11),
                    'permission' => 'view', 'token' => bin2hex(random_bytes(16)),
                    'created_by' => 1, 'created_at' => $ts,
                ];
            }
        }
        $insert('file_shares', $fileShares);

        /* ==========================================================
         * ACHIEVEMENTS
         * ======================================================== */
        DB::table('achievement_categories')->insert([
            ['id' => 1, 'name' => 'علمی', 'icon' => 'award', 'color' => '#10B981', 'created_at' => $ts],
            ['id' => 2, 'name' => 'ورزشی', 'icon' => 'trophy', 'color' => '#F59E0B', 'created_at' => $ts],
            ['id' => 3, 'name' => 'هنری', 'icon' => 'palette', 'color' => '#8B5CF6', 'created_at' => $ts],
            ['id' => 4, 'name' => 'فرهنگی', 'icon' => 'book', 'color' => '#2563EB', 'created_at' => $ts],
            ['id' => 5, 'name' => 'پژوهشی', 'icon' => 'flask', 'color' => '#EF4444', 'created_at' => $ts],
        ]);

        $achievementTitles = [
            'رتبه اول المپیاد ریاضی', 'مدال نقره مسابقات شنا', 'مقام برگزیده جشنواره خوارزمی', 'رتبه دوم مسابقات قرآن', 'کسب مقام در مسابقات دوومیدانی',
            'مقاله برگزیده جشنواره پژوهش', 'رتبه اول نقاشی', 'حفظ کل قرآن کریم', 'مقام سوم شطرنج', 'برگزیده جشنواره فیلم کوتاه',
            'رتبه اول رباتیک', 'مدال برنز تکواندو', 'مقام اول خوشنویسی', 'برگزیده جشنواره شعر', 'رتبه دوم المپیاد فیزیک',
            'مقام اول بسکتبال', 'رتبه اول انشا', 'گواهی شرکت در اردوی علمی', 'رتبه سوم المپیاد شیمی', 'مقام برگزیده جشنواره سرود',
        ];
        $achievements = [];
        foreach ($achievementTitles as $i => $title) {
            $achievements[] = [
                'id' => $i + 1, 'student_id' => 14 + $i * 9, 'teacher_id' => ($i % 12) + 1,
                'category_id' => ($i % 5) + 1, 'title' => $title,
                'description' => 'افتخارآفرینی دانش‌آموز در «'.$title.'» در سطح مدرسه/منطقه.',
                'achievement_type' => $rand(['academic', 'sports', 'artistic', 'scientific', 'extracurricular']),
                'level' => $rand(['school', 'district', 'province', 'national']),
                'date' => $randDate('2026-03-01', '2026-08-15'),
                'issuer' => 'اداره آموزش و پرورش منطقه',
                'is_public' => true, 'is_verified' => mt_rand(0, 1) === 0,
                'verified_by' => mt_rand(0, 1) === 0 ? 1 : null,
                'verified_at' => mt_rand(0, 1) === 0 ? $ts : null,
                'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('achievements', $achievements);

        /* ==========================================================
         * LIBRARY
         * ======================================================== */
        $authors = ['صادق هدایت', 'نیما یوشیج', 'سهراب سپهری', 'احمد شاملو', 'محمدعلی جمال‌زاده', 'بزرگ علوی', 'جلال آل‌احمد', 'فروغ فرخزاد', 'هوشنگ مرادی کرمانی', 'عباس معروفی'];
        $bookCats = ['رمان', 'شعر', 'داستان کوتاه', 'تاریخی', 'علمی', 'مذهبی', 'کودک و نوجوان'];
        $authorRows = [];
        foreach ($authors as $i => $name) {
            $authorRows[] = ['id' => $i + 1, 'name' => $name, 'bio' => 'نویسنده معاصر ایرانی', 'created_at' => $ts];
        }
        $insert('book_authors', $authorRows);
        $catRows = [];
        foreach ($bookCats as $i => $name) {
            $catRows[] = ['id' => $i + 1, 'name' => $name, 'description' => 'کتاب‌های دسته '.$name, 'created_at' => $ts];
        }
        $insert('book_categories', $catRows);

        $bookTitles = [
            'بوف کور', 'سمفونی مردگان', 'کلیدر', 'چشم‌هایش', 'مدیر مدرسه', 'شازده کوچولو', 'فیزیک برای کنکور', 'تاریخ ایران باستان',
            'شعرهای سهراب سپهری', 'چراغ‌ها را من خاموش می‌کنم', 'همسایه‌ها', 'جزیره', 'شما که غریبه نیستید', 'قصه‌های مجید', 'مدار صفر درجه',
            'دایی جان ناپلئون', 'تاریخ مشروطه', 'زیست‌شناسی پایه دهم', 'ریاضیات گسسته', 'آموزش قرآن کریم',
        ];
        $books = [];
        $copies = [];
        $copyId = 1;
        foreach ($bookTitles as $i => $title) {
            $bookId = $i + 1;
            $totalCopies = mt_rand(1, 3);
            $books[] = [
                'id' => $bookId, 'title' => $title, 'isbn' => '978-964-'.str_pad((string) mt_rand(100, 999), 3, '0', STR_PAD_LEFT).'-'.str_pad((string) mt_rand(100, 999), 3, '0', STR_PAD_LEFT).'-'.mt_rand(1, 9),
                'author_id' => ($i % 10) + 1, 'category_id' => ($i % 7) + 1,
                'publisher' => $rand(['انتشارات امیرکبیر', 'نشر نی', 'انتشارات مدرسه', 'نشر چشمه', 'انتشارات قلم']),
                'publish_year' => mt_rand(1990, 2024), 'language' => 'fa',
                'description' => 'کتاب «'.$title.'» از منابع پیشنهادی کتابخانه مدرسه.',
                'total_copies' => $totalCopies, 'shelf' => 'قفسه '.chr(65 + $i % 6), 'is_digital' => false,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
            for ($c = 1; $c <= $totalCopies; $c++) {
                $copies[] = [
                    'id' => $copyId, 'book_id' => $bookId, 'copy_code' => 'BK'.str_pad((string) $bookId, 3, '0', STR_PAD_LEFT).'-'.$c,
                    'status' => 'available', 'acquired_date' => $randDate('2023-01-01', '2026-01-01'), 'created_at' => $ts,
                ];
                $copyId++;
            }
        }
        $insert('books', $books);
        $insert('book_copies', $copies);

        $loans = [];
        for ($i = 0; $i < 60; $i++) {
            $copy = $copies[mt_rand(0, count($copies) - 1)];
            $loanDate = $randDate('2026-04-01', '2026-08-10');
            $due = Carbon::parse($loanDate)->addDays(mt_rand(7, 21))->format('Y-m-d');
            $returned = mt_rand(0, 2) !== 0;
            $status = $returned ? 'returned' : (Carbon::parse($due)->lt(now()) ? 'overdue' : 'borrowed');
            $loans[] = [
                'id' => $i + 1, 'copy_id' => $copy['id'], 'student_id' => 1 + mt_rand(0, 260),
                'loan_date' => $loanDate, 'due_date' => $due,
                'return_date' => $returned ? Carbon::parse($due)->subDays(mt_rand(0, 5))->format('Y-m-d') : null,
                'status' => $status, 'renewed_count' => mt_rand(0, 1), 'fine_amount' => 0,
                'issued_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('loans', $loans);

        $reservations = [];
        for ($i = 0; $i < 8; $i++) {
            $reservations[] = [
                'id' => $i + 1, 'book_id' => mt_rand(1, count($books)), 'student_id' => 1 + mt_rand(0, 260),
                'status' => $rand(['waiting', 'ready', 'cancelled']),
                'reserved_at' => $ts, 'expires_at' => now()->addDays(7)->format('Y-m-d H:i:s'), 'created_at' => $ts,
            ];
        }
        $insert('reservations', $reservations);

        $fines = [];
        foreach ($loans as $i => $loan) {
            if ($loan['status'] === 'overdue' && $i < 15) {
                $fines[] = [
                    'id' => $i + 1, 'loan_id' => $loan['id'], 'student_id' => $loan['student_id'],
                    'amount' => mt_rand(5000, 50000), 'reason' => 'تأخیر در بازگرداندن کتاب',
                    'is_paid' => mt_rand(0, 1) === 0, 'paid_at' => null, 'created_at' => $ts,
                ];
            }
        }
        if ($fines) {
            $insert('fines', $fines);
        }

        /* ==========================================================
         * TRANSPORT
         * ======================================================== */
        $buses = [];
        for ($i = 0; $i < 4; $i++) {
            $buses[] = [
                'id' => $i + 1, 'bus_number' => 'اتوبوس '.($i + 1), 'plate_number' => '۱۲ ب '.($i + 1).'-۲۴',
                'model' => $rand(['تویوتا کستر', 'هیوندای کانتی', 'بنز اسپلینتر']), 'capacity' => 30,
                'status' => 'active', 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('buses', $buses);

        $drivers = [];
        for ($i = 0; $i < 5; $i++) {
            $drivers[] = [
                'id' => $i + 1, 'name' => $rand($ln).' '.$rand(['رضایی', 'کریمی', 'موسوی', 'قاسمی']),
                'license_number' => 'ل'.$rand(['الف', 'ب', 'ج']).' '.mt_rand(100000, 999999),
                'phone' => '0912'.mt_rand(1000000, 9999999),
                'emergency_contact' => $rand($ln), 'emergency_phone' => '0912'.mt_rand(1000000, 9999999),
                'status' => 'active', 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('drivers', $drivers);

        $routes = [];
        for ($i = 0; $i < 5; $i++) {
            $routes[] = [
                'id' => $i + 1, 'name' => 'خط '.($i + 1).' — '.$rand(['میدان آزادی', 'پونک', 'تجریش', 'نارمک', 'یوسف‌آباد']),
                'description' => 'مسیر سرویس مدرسه خط '.($i + 1),
                'bus_id' => ($i % 4) + 1, 'driver_id' => ($i % 5) + 1,
                'start_time' => '07:00:00', 'end_time' => '16:00:00', 'status' => 'active',
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('transport_routes', $routes);

        $stops = [];
        $stopId = 1;
        foreach ($routes as $route) {
            $nStops = mt_rand(3, 5);
            for ($s = 0; $s < $nStops; $s++) {
                $stops[] = [
                    'id' => $stopId++, 'route_id' => $route['id'],
                    'name' => $rand(['میدان', 'خیابان', 'فلکه', 'میدانگاه', 'تقاطع']).' '.$rand($streets),
                    'address' => null, 'order_index' => $s,
                    'time' => str_pad((string) (7 + $s), 2, '0', STR_PAD_LEFT).':'.str_pad((string) ($s * 10 % 60), 2, '0', STR_PAD_LEFT).':00',
                    'created_at' => $ts,
                ];
            }
        }
        $insert('transport_stops', $stops);

        $assignments = [];
        $seen = [];
        while (count($assignments) < 80) {
            $stId = 1 + mt_rand(0, 260);
            $dir = $rand(['morning', 'evening', 'both']);
            $key = $stId.'-'.$dir;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $route = $routes[mt_rand(0, 4)];
            $routeStops = array_values(array_filter($stops, fn ($s) => $s['route_id'] === $route['id']));
            $assignments[] = [
                'student_id' => $stId, 'route_id' => $route['id'],
                'stop_id' => $routeStops ? $routeStops[mt_rand(0, count($routeStops) - 1)]['id'] : null,
                'direction' => $dir, 'is_active' => true, 'created_at' => $ts,
            ];
        }
        $insert('student_transport_assignments', $assignments);

        $maintenance = [];
        for ($i = 0; $i < 8; $i++) {
            $maintenance[] = [
                'bus_id' => mt_rand(1, 4), 'date' => $randDate('2026-03-01', '2026-08-20'),
                'type' => $rand(['routine', 'repair', 'tire', 'brake']), 'cost' => mt_rand(200000, 8000000),
                'description' => 'سرویس دوره‌ای خودرو', 'odometer' => mt_rand(20000, 120000),
                'next_due_date' => now()->addMonths(3)->format('Y-m-d'), 'created_at' => $ts,
            ];
        }
        $insert('maintenance_records', $maintenance);

        $fuelLogs = [];
        for ($i = 0; $i < 12; $i++) {
            $fuelLogs[] = [
                'bus_id' => mt_rand(1, 4), 'date' => $randDate('2026-05-01', '2026-08-20'),
                'liters' => mt_rand(3000, 9000) / 100, 'cost' => mt_rand(500000, 2500000),
                'odometer' => mt_rand(20000, 120000), 'station' => 'پمپ بنزین '.$rand($streets),
                'created_at' => $ts,
            ];
        }
        $insert('fuel_logs', $fuelLogs);

        /* ==========================================================
         * PARENTS — APPOINTMENTS
         * ======================================================== */
        $appointments = [];
        for ($i = 0; $i < 12; $i++) {
            $appointments[] = [
                'id' => $i + 1, 'parent_id' => null, 'student_id' => 1 + mt_rand(0, 260),
                'teacher_id' => mt_rand(1, 12),
                'date_time' => now()->addDays(mt_rand(1, 30))->format('Y-m-d').' '.str_pad((string) mt_rand(9, 15), 2, '0', STR_PAD_LEFT).':00:00',
                'duration_minutes' => 30,
                'topic' => $rand(['پیگیری وضعیت تحصیلی', 'رفتار دانش‌آموز', 'برنامه پیشرفت', 'هماهنگی برنامه امتحانی']),
                'status' => $rand(['requested', 'confirmed', 'completed']),
                'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts,
            ];
        }
        $insert('appointments', $appointments);

        /* ==========================================================
         * MESSENGER
         * ======================================================== */
        $conversations = [
            ['id' => 1, 'type' => 'direct', 'name' => null, 'description' => null, 'is_public' => false, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'type' => 'direct', 'name' => null, 'description' => null, 'is_public' => false, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'type' => 'direct', 'name' => null, 'description' => null, 'is_public' => false, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'type' => 'direct', 'name' => null, 'description' => null, 'is_public' => false, 'created_by' => 3, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'type' => 'group', 'name' => 'گروه معلمان', 'description' => 'گفتگوی عمومی کادر آموزشی', 'is_public' => false, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'type' => 'group', 'name' => 'کلاس ۱۰آ', 'description' => 'گروه اطلاع‌رسانی کلاس ۱۰آ', 'is_public' => false, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
        ];
        $insert('conversations', $conversations);

        $members = [];
        $addMember = function (&$members, $convId, $userId, $role = 'member') use ($ts) {
            $members[] = [
                'conversation_id' => $convId, 'user_id' => $userId, 'role' => $role,
                'joined_at' => $ts, 'is_muted' => false, 'is_archived' => false, 'is_pinned' => false,
            ];
        };
        // direct conversations: admin ↔ teacher1 / teacher5 / teacher9; teacher2 ↔ student
        $addMember($members, 1, 1);
        $addMember($members, 1, 2);
        $addMember($members, 2, 1);
        $addMember($members, 2, 6);
        $addMember($members, 3, 1);
        $addMember($members, 3, 10);
        $addMember($members, 4, 3);
        $addMember($members, 4, 23);
        // teachers group: admin + all 12 teachers
        $addMember($members, 5, 1, 'admin');
        for ($u = 2; $u <= 13; $u++) {
            $addMember($members, 5, $u);
        }
        // class 10A group: admin + class teacher + students 1..28
        $addMember($members, 6, 1, 'admin');
        $addMember($members, 6, $classes[0]['class_teacher_id'] + 1);
        for ($stId = 1; $stId <= 28; $stId++) {
            $addMember($members, 6, 13 + $stId);
        }
        $insert('conversation_members', $members);

        $convMsgs = [];
        $cmId = 1;
        $chatLines = [
            'سلام، وقت بخیر', 'در جریان باشید جلسه فردا ساعت ۹ برگزار می‌شود', 'لطفاً مدارک را تا پایان هفته تحویل دهید',
            'نمرات میان‌ترم ثبت شد', 'کارنامه‌ها آماده توزیع است', 'اردوی علمی هفته آینده است، همراه‌ها فراموش نشود',
            'ممنون از همکاری شما', 'برنامه جدید اعلام شد', 'آزمون فردا طبق برنامه برگزار می‌شود',
            'برای سوالات بیشتر به دفتر مراجعه کنید', 'گزارش جلسه ارسال شد', 'به‌زودی اطلاع‌رسانی می‌کنیم',
        ];
        foreach (range(1, 6) as $convId) {
            $n = mt_rand(8, 18);
            $memberUsers = array_values(array_filter($members, fn ($m) => $m['conversation_id'] === $convId));
            $memberUserIds = array_map(fn ($m) => $m['user_id'], $memberUsers);
            for ($i = 0; $i < $n; $i++) {
                $sender = $memberUserIds ? $memberUserIds[mt_rand(0, count($memberUserIds) - 1)] : 1;
                $convMsgs[] = [
                    'id' => $cmId++, 'conversation_id' => $convId, 'sender_id' => $sender,
                    'reply_to_id' => null, 'forwarded_from_id' => null, 'poll_id' => null,
                    'kind' => 'text', 'content' => $chatLines[mt_rand(0, count($chatLines) - 1)],
                    'is_edited' => false, 'silent' => false, 'scheduled_for' => null,
                    'created_at' => $randTs('2026-06-01', '2026-08-25'), 'updated_at' => $ts,
                ];
            }
        }
        $insert('conversation_messages', $convMsgs);

        // a poll in the teachers group + options + votes
        DB::table('polls')->insert([
            'id' => 1, 'conversation_id' => 5, 'created_by' => 1,
            'question' => 'زمان برگزاری جلسه شورای دبیران کدام بهتر است؟',
            'is_anonymous' => false, 'multiple_choice' => false, 'is_closed' => false,
            'closes_at' => now()->addDays(7)->format('Y-m-d H:i:s'),
            'created_at' => $ts, 'updated_at' => $ts,
        ]);
        DB::table('poll_options')->insert([
            ['id' => 1, 'poll_id' => 1, 'text' => 'صبح شنبه'],
            ['id' => 2, 'poll_id' => 1, 'text' => 'ظهر دوشنبه'],
            ['id' => 3, 'poll_id' => 1, 'text' => 'عصر چهارشنبه'],
        ]);
        $votes = [];
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10] as $i) {
            $votes[] = ['poll_id' => 1, 'option_id' => mt_rand(1, 3), 'user_id' => 2 + $i, 'created_at' => $ts];
        }
        $insert('poll_votes', $votes);

        $this->command?->info('سید کامل انجام شد: ۱ مدیر، ۱۲ معلم، ۹ کلاس، '.count($students).' دانش‌آموز، '.count($subjects).' درس، '.count($grades).' نمره، '.count($attendance).' ردیف حضور و غیاب.');
        $this->command?->info('ورود مدیر: admin@madresan.ir / Admin@12345');
    }
}
