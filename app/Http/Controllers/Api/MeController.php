<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuthorizationService;
use App\Support\Constants;
use Illuminate\Http\Request;

class MeController extends ApiController
{
    public function myGrades(Request $request)
    {
        if ($request->user()->role !== Constants::ROLES['student']) {
            throw new AppError('این مسیر فقط برای دانش‌آموزان است.', 403);
        }
        $self = AuthorizationService::getStudentRecord($request->user()->id);
        if (! $self) {
            throw new AppError('حساب دانش‌آموزی یافت نشد.', 404);
        }
        $grades = Grade::with('subject')->where('student_id', $self->id)->get();

        return response()->json(['success' => true, 'data' => $grades]);
    }

    public function myAttendance(Request $request)
    {
        if ($request->user()->role !== Constants::ROLES['student']) {
            throw new AppError('این مسیر فقط برای دانش‌آموزان است.', 404);
        }
        $self = AuthorizationService::getStudentRecord($request->user()->id);
        if (! $self) {
            throw new AppError('حساب دانش‌آموزی یافت نشد.', 404);
        }
        $records = Attendance::where('student_id', $self->id)
            ->orderBy('attendance_date', 'DESC')
            ->limit(90)
            ->get();
        $present = $records->filter(fn ($r) => $r->status === 'present')->count();

        return response()->json([
            'success' => true,
            'data' => [
                'records' => $records,
                'rate' => $records->count() ? (int) round($present / $records->count() * 100) : 0,
            ],
        ]);
    }

    public function myChildren(Request $request)
    {
        if ($request->user()->role !== Constants::ROLES['parent']) {
            throw new AppError('این مسیر فقط برای والدین است.', 403);
        }
        $children = Student::with(['user:id,first_name,last_name', 'klass'])
            ->where('parent_id', $request->user()->id)
            ->get();

        return response()->json(['success' => true, 'data' => $children]);
    }
}
