<?php

namespace App\Http\Controllers\Api;

use App\Models\ClassSubject;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TeacherController extends ApiController
{
    public function list(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $count = Teacher::count();
        $rows = Teacher::with('user:id,first_name,last_name,email,phone,avatar_url')
            ->orderBy('id', 'ASC')
            ->offset($offset)
            ->limit($limit)
            ->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function getById(Request $request, $id)
    {
        $teacher = Teacher::with(['user', 'homeroomClasses'])->find($id);
        if (! $teacher) {
            throw new AppError('معلم یافت نشد.', 404);
        }

        return response()->json(['success' => true, 'data' => $teacher]);
    }

    public function create(Request $request)
    {
        $data = $this->body([
            'firstName' => 'required|string|min:2|max:50',
            'lastName' => 'required|string|min:2|max:50',
            'email' => 'required|email|max:100',
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{7,15}$/'],
            'qualification' => 'nullable|string|max:100',
            'specialization' => 'required|string|max:100',
            'experience' => 'sometimes|integer|min:0|max:60',
        ], $request);

        $exists = User::where('email', $data['email'])->first();
        if ($exists) {
            throw new AppError('این ایمیل قبلاً ثبت شده است.', 409);
        }

        $user = User::create([
            'username' => explode('@', $data['email'])[0].now()->getTimestampMs(),
            'email' => $data['email'],
            'password' => Hash::make(base64_encode(random_bytes(9)), ['rounds' => (int) config('jwt.bcrypt_rounds')]),
            'first_name' => $data['firstName'],
            'last_name' => $data['lastName'],
            'phone' => $data['phone'] ?? null,
            'role' => 'teacher',
        ]);

        $teacher = Teacher::create([
            'user_id' => $user->id,
            'teacher_id' => 'TCH'.(1000 + random_int(0, 8999)),
            'qualification' => $data['qualification'] ?? null,
            'specialization' => $data['specialization'],
            'experience' => $data['experience'] ?? 0,
        ]);

        AuditLogger::log($request, 'teacher.create', 'Teacher', $teacher->id);

        return response()->json([
            'success' => true,
            'message' => 'معلم با موفقیت افزوده شد.',
            'data' => $teacher,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $teacher = Teacher::with('user')->find($id);
        if (! $teacher) {
            throw new AppError('معلم یافت نشد.', 404);
        }

        $data = $this->body([
            'firstName' => 'required|string|min:2|max:50',
            'lastName' => 'required|string|min:2|max:50',
            'email' => 'required|email|max:100',
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{7,15}$/'],
            'qualification' => 'nullable|string|max:100',
            'specialization' => 'required|string|max:100',
            'experience' => 'sometimes|integer|min:0|max:60',
        ], $request);

        if ($teacher->user) {
            $exists = User::where('email', $data['email'])->where('id', '!=', $teacher->user->id)->first();
            if ($exists) {
                throw new AppError('این ایمیل قبلاً ثبت شده است.', 409);
            }
            $teacher->user->update([
                'first_name' => $data['firstName'],
                'last_name' => $data['lastName'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
            ]);
        }
        $teacher->update([
            'qualification' => $data['qualification'] ?? null,
            'specialization' => $data['specialization'],
            'experience' => $data['experience'] ?? $teacher->experience,
        ]);

        AuditLogger::log($request, 'teacher.update', 'Teacher', $teacher->id);

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات معلم به‌روزرسانی شد.',
            'data' => $teacher,
        ]);
    }

    public function remove(Request $request, $id)
    {
        $teacher = Teacher::find($id);
        if (! $teacher) {
            throw new AppError('معلم یافت نشد.', 404);
        }

        $homeroomCount = SchoolClass::where('class_teacher_id', $teacher->id)->count();
        $subjectLinkCount = ClassSubject::where('teacher_id', $teacher->id)->count();
        if ($homeroomCount > 0 || $subjectLinkCount > 0) {
            throw new AppError('این معلم دارای کلاس یا برنامه درسی است و قابل حذف نیست.', 409);
        }

        if ($teacher->user_id) {
            User::where('id', $teacher->user_id)->update(['is_active' => false]);
        }
        $teacher->delete();
        AuditLogger::log($request, 'teacher.delete', 'Teacher', $id);

        return response()->json(['success' => true, 'message' => 'معلم حذف شد.']);
    }

    public function getClasses(Request $request, $id)
    {
        $classes = SchoolClass::where('class_teacher_id', $id)->get();

        return response()->json(['success' => true, 'data' => $classes]);
    }

    public function getSubjects(Request $request, $id)
    {
        $assignments = ClassSubject::with(['subject', 'klass'])->where('teacher_id', $id)->get();

        return response()->json(['success' => true, 'data' => $assignments]);
    }
}
