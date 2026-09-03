<?php

namespace App\Support;

use App\Models\ClassSubject;
use App\Models\ClassTeacher;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;

/**
 * Scoping helpers used INSIDE controllers after RequirePermission has
 * passed, so a teacher only ever sees their own classes and a
 * student/parent only ever sees their own records. This is what actually
 * prevents cross-account data leaks — ported from the Node backend's
 * middleware/authorization.js.
 */
class AuthorizationService
{
    /** Class ids a teacher is attached to (homeroom, class_subjects, or class_teachers). */
    public static function getTeacherClassIds(int $userId): array
    {
        $teacher = Teacher::where('user_id', $userId)->first();
        if (! $teacher) {
            return [];
        }

        $ids = [];
        foreach (SchoolClass::where('class_teacher_id', $teacher->id)->pluck('id') as $id) {
            $ids[(string) $id] = true;
        }
        foreach (ClassSubject::where('teacher_id', $teacher->id)->pluck('class_id') as $id) {
            $ids[(string) $id] = true;
        }
        foreach (ClassTeacher::where('teacher_id', $teacher->id)->where('status', 'active')->pluck('class_id') as $id) {
            $ids[(string) $id] = true;
        }

        return array_map('intval', array_keys($ids));
    }

    public static function getStudentRecord(int $userId): ?Student
    {
        return Student::where('user_id', $userId)->first();
    }

    public static function getParentChildIds(int $userId): array
    {
        return Student::where('parent_id', $userId)->pluck('id')->all();
    }

    /**
     * Class ids a requester may see, per role:
     *  - admin: null (no restriction)
     *  - teacher: classes they teach
     *  - student: their own class
     *  - parent: classes their children attend
     */
    public static function getAccessibleClassIds(Request $request): ?array
    {
        $user = $request->user();
        if ($user->role === Constants::ROLES['admin']) {
            return null;
        }
        if ($user->role === Constants::ROLES['teacher']) {
            return self::getTeacherClassIds($user->id);
        }
        if ($user->role === Constants::ROLES['student']) {
            $self = self::getStudentRecord($user->id);

            return $self ? [$self->class_id] : [];
        }
        if ($user->role === Constants::ROLES['parent']) {
            return array_values(array_unique(Student::where('parent_id', $user->id)->pluck('class_id')->all()));
        }

        return [];
    }

    /** Throws 403 unless the requester may access the given class. */
    public static function assertCanViewClass(Request $request, $classId): void
    {
        $accessible = self::getAccessibleClassIds($request);
        if ($accessible === null) {
            return;
        }
        if (! in_array((string) $classId, array_map('strval', $accessible), true)) {
            throw new AppError('شما دسترسی لازم برای مشاهده این کلاس را ندارید.', 403);
        }
    }

    /**
     * Throws 403 unless the requester may access the given student's record.
     */
    public static function assertCanViewStudent(Request $request, $studentId): void
    {
        $user = $request->user();

        if ($user->role === Constants::ROLES['admin']) {
            return;
        }
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = self::getTeacherClassIds($user->id);
            $student = Student::find($studentId);
            if (! $student || ! in_array((string) $student->class_id, array_map('strval', $classIds), true)) {
                throw new AppError('شما دسترسی لازم برای مشاهده این دانش‌آموز را ندارید.', 403);
            }

            return;
        }
        if ($user->role === Constants::ROLES['student']) {
            $self = self::getStudentRecord($user->id);
            if (! $self || (string) $self->id !== (string) $studentId) {
                throw new AppError('دسترسی غیرمجاز.', 403);
            }

            return;
        }
        if ($user->role === Constants::ROLES['parent']) {
            $childIds = array_map('strval', self::getParentChildIds($user->id));
            if (! in_array((string) $studentId, $childIds, true)) {
                throw new AppError('دسترسی غیرمجاز.', 403);
            }

            return;
        }

        throw new AppError('دسترسی غیرمجاز.', 403);
    }
}
