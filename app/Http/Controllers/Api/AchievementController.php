<?php

namespace App\Http\Controllers\Api;

use App\Models\Achievement;
use App\Models\AchievementCategory;
use App\Models\Student;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Http\Request;

class AchievementController extends ApiController
{
    /* ================= Categories ================= */

    public function listCategories(Request $request)
    {
        $rows = AchievementCategory::orderBy('name')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createCategory(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:100',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:20',
        ]);
        $row = AchievementCategory::create($this->snake($data));

        return response()->json(['success' => true, 'message' => 'دسته‌بندی ایجاد شد.', 'data' => $row], 201);
    }

    public function updateCategory(Request $request, $id)
    {
        $row = AchievementCategory::find($id);
        if (! $row) {
            throw new AppError('دسته‌بندی یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:100',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:20',
        ]);
        $row->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'دسته‌بندی به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteCategory(Request $request, $id)
    {
        $row = AchievementCategory::find($id);
        if (! $row) {
            throw new AppError('دسته‌بندی یافت نشد.', 404);
        }
        $row->delete();

        return response()->json(['success' => true, 'message' => 'دسته‌بندی حذف شد.']);
    }

    /* ================= Achievements ================= */

    public function listAchievements(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Achievement::query();
        if ($request->query('studentId')) {
            $query->where('student_id', $request->query('studentId'));
        }
        if ($request->query('teacherId')) {
            $query->where('teacher_id', $request->query('teacherId'));
        }
        if ($request->query('categoryId')) {
            $query->where('category_id', $request->query('categoryId'));
        }
        if ($request->query('type')) {
            $query->where('achievement_type', $request->query('type'));
        }
        $user = $request->user();
        if ($user->role === Constants::ROLES['student'] || $user->role === Constants::ROLES['parent']) {
            $query->where('is_public', true)->where('is_verified', true);
        }

        $count = (clone $query)->count();
        $rows = $query->with([
            'student.user:id,first_name,last_name',
            'teacher.user:id,first_name,last_name',
            'category',
        ])->orderBy('date', 'DESC')->offset($offset)->limit($limit)->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function getAchievement(Request $request, $id)
    {
        $row = Achievement::with([
            'student.user:id,first_name,last_name',
            'teacher.user:id,first_name,last_name',
            'category',
        ])->find($id);
        if (! $row) {
            throw new AppError('افتخار یافت نشد.', 404);
        }

        return response()->json(['success' => true, 'data' => $row]);
    }

    public function createAchievement(Request $request)
    {
        $data = $this->body([
            'studentId' => 'required|integer',
            'teacherId' => 'nullable|integer',
            'categoryId' => 'nullable|integer',
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:1000',
            'achievementType' => 'nullable|in:academic,sports,artistic,scientific,extracurricular',
            'level' => 'nullable|in:school,district,province,national,international',
            'date' => 'nullable|date',
            'issuer' => 'nullable|string|max:150',
            'attachmentUrl' => 'nullable|string|max:255',
            'isPublic' => 'nullable|boolean',
        ]);
        if (isset($data['studentId'])) {
            AuthorizationService::assertCanViewStudent($request, $data['studentId']);
        }
        $row = Achievement::create(array_merge($this->snake($data), ['created_by' => $request->user()->id]));
        AuditLogger::log($request, 'achievement.create', 'Achievement', $row->id, ['title' => $row->title]);

        return response()->json(['success' => true, 'message' => 'افتخار ثبت شد.', 'data' => $row], 201);
    }

    public function updateAchievement(Request $request, $id)
    {
        $row = Achievement::find($id);
        if (! $row) {
            throw new AppError('افتخار یافت نشد.', 404);
        }
        $data = $this->body([
            'studentId' => 'sometimes|integer',
            'teacherId' => 'nullable|integer',
            'categoryId' => 'nullable|integer',
            'title' => 'sometimes|string|max:200',
            'description' => 'nullable|string|max:1000',
            'achievementType' => 'nullable|in:academic,sports,artistic,scientific,extracurricular',
            'level' => 'nullable|in:school,district,province,national,international',
            'date' => 'nullable|date',
            'issuer' => 'nullable|string|max:150',
            'attachmentUrl' => 'nullable|string|max:255',
            'isPublic' => 'nullable|boolean',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'achievement.update', 'Achievement', $row->id);

        return response()->json(['success' => true, 'message' => 'افتخار به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteAchievement(Request $request, $id)
    {
        $row = Achievement::find($id);
        if (! $row) {
            throw new AppError('افتخار یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'achievement.delete', 'Achievement', $id);

        return response()->json(['success' => true, 'message' => 'افتخار حذف شد.']);
    }

    public function verifyAchievement(Request $request, $id)
    {
        $data = $this->body(['isVerified' => 'required|boolean']);
        $row = Achievement::find($id);
        if (! $row) {
            throw new AppError('افتخار یافت نشد.', 404);
        }
        $row->update([
            'is_verified' => $data['isVerified'] !== false,
            'verified_by' => $data['isVerified'] === false ? null : $request->user()->id,
            'verified_at' => $data['isVerified'] === false ? null : now(),
        ]);
        AuditLogger::log($request, 'achievement.verify', 'Achievement', $row->id, ['isVerified' => $row->is_verified]);

        return response()->json(['success' => true, 'message' => 'وضعیت تأیید افتخار به‌روزرسانی شد.', 'data' => $row]);
    }

    public function timeline(Request $request, $studentId)
    {
        AuthorizationService::assertCanViewStudent($request, $studentId);
        $rows = Achievement::with('category')->where('student_id', $studentId)->orderBy('date', 'DESC')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function rankings(Request $request)
    {
        $rows = Achievement::where('is_verified', true)
            ->selectRaw('student_id, COUNT(*) as count')
            ->groupBy('student_id')
            ->orderByDesc('count')
            ->limit(20)
            ->get();
        $studentIds = $rows->pluck('student_id')->filter()->all();
        $students = $studentIds
            ? Student::with('user:id,first_name,last_name')->whereIn('id', $studentIds)->get()
            : collect();
        $studentMap = $students->keyBy('id');

        $data = [];
        $rank = 1;
        foreach ($rows as $r) {
            if (! $r->student_id) {
                continue;
            }
            $student = $studentMap->get($r->student_id);
            $name = $student && $student->user
                ? trim(($student->user->first_name ?? '').' '.($student->user->last_name ?? ''))
                : '';
            $data[] = [
                'rank' => $rank++,
                'studentId' => $r->student_id,
                'studentName' => $name !== '' ? $name : '—',
                'count' => (int) $r->count,
            ];
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function myAchievements(Request $request)
    {
        $self = AuthorizationService::getStudentRecord($request->user()->id);
        $rows = Achievement::with('category')
            ->where('student_id', $self ? $self->id : -1)
            ->orderBy('date', 'DESC')
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }
}
