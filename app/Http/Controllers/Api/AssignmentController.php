<?php

namespace App\Http\Controllers\Api;

use App\Models\Assignment;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Submission;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssignmentController extends ApiController
{
    protected function assertTeacherOwnsAssignmentClass(Request $request, $classId): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        $classIds = AuthorizationService::getTeacherClassIds($request->user()->id);
        if (! in_array((string) $classId, array_map('strval', $classIds), true)) {
            throw new AppError('شما فقط برای کلاس‌های خودتان می‌توانید این عملیات را انجام دهید.', 403);
        }
    }

    protected function assertCanManageAssignment(Request $request, Assignment $assignment): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        if ($request->user()->role === Constants::ROLES['teacher'] && (int) $assignment->created_by === (int) $request->user()->id) {
            return;
        }
        throw new AppError('شما اجازه ویرایش یا حذف این تکلیف را ندارید.', 403);
    }

    public function list(Request $request)
    {
        $q = Assignment::query();
        if ($request->query('classId')) {
            $q->where('class_id', $request->query('classId'));
        }
        if ($request->query('subjectId')) {
            $q->where('subject_id', $request->query('subjectId'));
        }

        $user = $request->user();
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($user->id);
            if ($request->query('classId') && ! in_array((string) $request->query('classId'), array_map('strval', $classIds), true)) {
                throw new AppError('شما دسترسی لازم برای مشاهده تکالیف این کلاس را ندارید.', 403);
            }
            $q->whereIn('class_id', $classIds ?: [-1]);
        } elseif ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            $q->where('class_id', $self->class_id ?? -1);
        } elseif ($user->role === Constants::ROLES['parent']) {
            $childIds = Student::where('parent_id', $user->id)->pluck('id')->all();
            $classIds = Student::whereIn('id', $childIds ?: [-1])->pluck('class_id')->all();
            $q->whereIn('class_id', array_values(array_unique($classIds)) ?: [-1]);
        }

        $assignments = $q->orderBy('due_date', 'ASC')->get();

        return response()->json(['success' => true, 'data' => $assignments]);
    }

    public function create(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|min:3|max:150',
            'description' => 'nullable|string|max:2000',
            'classId' => 'required|integer',
            'subjectId' => 'required|integer',
            'dueDate' => 'required|string',
            'dueTime' => 'nullable|string',
        ], $request);

        if ($request->user()->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($request->user()->id);
            if (! in_array((string) $data['classId'], array_map('strval', $classIds), true)) {
                throw new AppError('شما فقط برای کلاس‌های خودتان می‌توانید تکلیف تعریف کنید.', 403);
            }
        }

        $assignment = Assignment::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'class_id' => $data['classId'],
            'subject_id' => $data['subjectId'],
            'due_date' => $data['dueDate'],
            'due_time' => $data['dueTime'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log($request, 'assignment.create', 'Assignment', $assignment->id);

        return response()->json([
            'success' => true,
            'message' => 'تکلیف با موفقیت منتشر شد.',
            'data' => $assignment,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $assignment = Assignment::find($id);
        if (! $assignment) {
            throw new AppError('تکلیف یافت نشد.', 404);
        }
        $this->assertCanManageAssignment($request, $assignment);

        $data = $this->body([
            'title' => 'sometimes|string|min:3|max:150',
            'description' => 'nullable|string|max:2000',
            'dueDate' => 'sometimes|string',
            'dueTime' => 'nullable|string',
            'attachmentUrl' => 'nullable|string',
            'isPublished' => 'sometimes|boolean',
        ], $request);

        $assignment->update([
            'title' => $data['title'] ?? $assignment->title,
            'description' => array_key_exists('description', $data) ? ($data['description'] ?? null) : $assignment->description,
            'due_date' => $data['dueDate'] ?? $assignment->due_date,
            'due_time' => array_key_exists('dueTime', $data) ? ($data['dueTime'] ?? null) : $assignment->due_time,
            'attachment_url' => array_key_exists('attachmentUrl', $data) ? ($data['attachmentUrl'] ?? null) : $assignment->attachment_url,
            'is_published' => array_key_exists('isPublished', $data) ? (bool) $data['isPublished'] : $assignment->is_published,
        ]);

        AuditLogger::log($request, 'assignment.update', 'Assignment', $assignment->id);

        return response()->json([
            'success' => true,
            'message' => 'تکلیف به‌روزرسانی شد.',
            'data' => $assignment,
        ]);
    }

    public function remove(Request $request, $id)
    {
        $assignment = Assignment::find($id);
        if (! $assignment) {
            throw new AppError('تکلیف یافت نشد.', 404);
        }
        $this->assertCanManageAssignment($request, $assignment);
        $assignment->delete();
        AuditLogger::log($request, 'assignment.delete', 'Assignment', $id);

        return response()->json(['success' => true, 'message' => 'تکلیف حذف شد.']);
    }

    public function getSubmissions(Request $request, $id)
    {
        $assignment = Assignment::find($id);
        if (! $assignment) {
            throw new AppError('تکلیف یافت نشد.', 404);
        }
        $this->assertTeacherOwnsAssignmentClass($request, $assignment->class_id);

        $submissions = Submission::with('student.user')->where('assignment_id', $id)->get();

        return response()->json(['success' => true, 'data' => $submissions]);
    }

    public function submit(Request $request, $id)
    {
        $self = AuthorizationService::getStudentRecord($request->user()->id);
        if (! $self) {
            throw new AppError('حساب دانش‌آموزی یافت نشد.', 403);
        }

        $assignment = Assignment::find($id);
        if (! $assignment) {
            throw new AppError('تکلیف یافت نشد.', 404);
        }
        if ((string) $assignment->class_id !== (string) $self->class_id) {
            throw new AppError('شما فقط می‌توانید تکالیف کلاس خودتان را ارسال کنید.', 403);
        }

        $isLate = now()->gt($assignment->due_date->endOfDay());
        $fileUrl = $request->input('fileUrl');

        $submission = Submission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $self->id],
            ['submission_date' => now(), 'file_url' => $fileUrl, 'status' => $isLate ? 'late' : 'submitted']
        );

        AuditLogger::log($request, 'assignment.submit', 'Submission', $submission->id);

        return response()->json([
            'success' => true,
            'message' => 'تکلیف با موفقیت ارسال شد.',
            'data' => $submission,
        ], 201);
    }

    public function grade(Request $request, $submissionId)
    {
        $data = $this->body([
            'submissionId' => 'nullable|integer|min:1',
            'grade' => 'required|numeric|min:0|max:20',
            'basis' => 'nullable|string|max:120',
            'feedback' => 'nullable|string|max:1000',
        ], $request);

        $submission = Submission::find($submissionId ?? $data['submissionId'] ?? null);
        if (! $submission) {
            throw new AppError('ارسال یافت نشد.', 404);
        }

        $assignment = Assignment::find($submission->assignment_id);
        if (! $assignment) {
            throw new AppError('تکلیف یافت نشد.', 404);
        }
        $this->assertTeacherOwnsAssignmentClass($request, $assignment->class_id);

        $basis = $data['basis'] ?? Constants::BASIS_BY_ASSESSMENT['assignment'] ?? 'تکلیف';

        DB::transaction(function () use ($submission, $assignment, $data, $basis, $request) {
            $submission->update([
                'grade' => $data['grade'],
                'basis' => $basis,
                'feedback' => $data['feedback'] ?? null,
                'graded_by' => $request->user()->id,
                'graded_date' => now(),
            ]);
            Grade::updateOrCreate(
                [
                    'student_id' => $submission->student_id,
                    'subject_id' => $assignment->subject_id,
                    'class_id' => $assignment->class_id,
                    'assessment_type' => 'assignment',
                    'source' => 'assignment',
                ],
                [
                    'basis' => $basis,
                    'marks' => $data['grade'],
                    'max_marks' => 20,
                    'comments' => $data['feedback'] ?? null,
                    'recorded_by' => $request->user()->id,
                    'source_assignment_id' => $assignment->id,
                ]
            );
        });

        AuditLogger::log($request, 'assignment.grade', 'Submission', $submission->id, ['grade' => $data['grade']]);

        return response()->json([
            'success' => true,
            'message' => 'نمره تکلیف ثبت شد.',
            'data' => $submission,
        ]);
    }
}
