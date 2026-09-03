<?php

namespace App\Http\Controllers\Api;

use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\Subject;
use App\Support\AppError;
use App\Support\AuditLogger;
use Illuminate\Http\Request;

class SubjectController extends ApiController
{
    public function list(Request $request)
    {
        $subjects = Subject::orderBy('subject_name', 'ASC')->get();

        return response()->json(['success' => true, 'data' => $subjects]);
    }

    public function create(Request $request)
    {
        $data = $this->body([
            'subjectCode' => 'required|string|max:20',
            'subjectName' => 'required|string|max:100',
            'creditHours' => 'required|integer|min:1|max:10',
            'description' => 'nullable|string|max:500',
        ], $request);

        $subject = Subject::create([
            'subject_code' => $data['subjectCode'],
            'subject_name' => $data['subjectName'],
            'credit_hours' => $data['creditHours'],
            'description' => $data['description'] ?? null,
        ]);

        AuditLogger::log($request, 'subject.create', 'Subject', $subject->id);

        return response()->json([
            'success' => true,
            'message' => 'درس با موفقیت افزوده شد.',
            'data' => $subject,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $subject = Subject::find($id);
        if (! $subject) {
            throw new AppError('درس یافت نشد.', 404);
        }

        $data = $this->body([
            'subjectCode' => 'required|string|max:20',
            'subjectName' => 'required|string|max:100',
            'creditHours' => 'required|integer|min:1|max:10',
            'description' => 'nullable|string|max:500',
        ], $request);

        $subject->update([
            'subject_code' => $data['subjectCode'],
            'subject_name' => $data['subjectName'],
            'credit_hours' => $data['creditHours'],
            'description' => $data['description'] ?? null,
        ]);

        AuditLogger::log($request, 'subject.update', 'Subject', $subject->id);

        return response()->json([
            'success' => true,
            'message' => 'درس به‌روزرسانی شد.',
            'data' => $subject,
        ]);
    }

    public function remove(Request $request, $id)
    {
        $subject = Subject::find($id);
        if (! $subject) {
            throw new AppError('درس یافت نشد.', 404);
        }

        $gradeCount = Grade::where('subject_id', $subject->id)->count();
        $assignmentCount = Assignment::where('subject_id', $subject->id)->count();
        $linkCount = ClassSubject::where('subject_id', $subject->id)->count();
        if ($gradeCount > 0 || $assignmentCount > 0 || $linkCount > 0) {
            throw new AppError('این درس دارای نمره، تکلیف یا برنامه درسی است و قابل حذف نیست.', 409);
        }

        $subject->delete();
        AuditLogger::log($request, 'subject.delete', 'Subject', $id);

        return response()->json(['success' => true, 'message' => 'درس حذف شد.']);
    }
}
