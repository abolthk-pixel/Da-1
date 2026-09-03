<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Core tables — 1:1 port of backend/migrations/001_init_schema.sql +
     * 003_add_school_settings.sql + 005_grading_and_class_teachers.sql +
     * 005_expand_school_settings.sql, written for MySQL (and SQLite for
     * local dev).
     */
    public function up(): void
    {
        /* ---------------- teachers ---------------- */
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('teacher_id', 20)->unique();
            $table->string('qualification', 100)->nullable();
            $table->integer('experience')->default(0);
            $table->string('specialization', 100)->nullable();
            $table->date('joining_date')->nullable();
            $table->enum('status', ['active', 'inactive', 'on_leave'])->default('active');
            $table->timestamps();
        });

        /* ---------------- classes ---------------- */
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('class_name', 10)->unique();
            $table->enum('grade', ['10', '11', '12']);
            $table->foreignId('class_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->integer('total_capacity')->default(32);
            $table->timestamps();
        });

        /* ---------------- students ---------------- */
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('student_id', 20)->unique();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 50)->nullable();
            $table->string('state', 50)->nullable();
            $table->string('zip_code', 20)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('parent_name', 100)->nullable();
            $table->string('parent_phone', 20)->nullable();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->date('enrollment_date')->nullable();
            $table->enum('status', ['active', 'inactive', 'graduated'])->default('active');
            $table->timestamps();

            $table->index('class_id');
            $table->index('status');
        });

        /* ---------------- subjects ---------------- */
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('subject_code', 20)->unique();
            $table->string('subject_name', 100);
            $table->integer('credit_hours')->default(1);
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        /* ---------------- class_subjects (schedule) ---------------- */
        Schema::create('class_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['class_id', 'subject_id']);
        });

        /* ---------------- class_teachers (roles) ---------------- */
        Schema::create('class_teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('role', 50)->default('معلم اصلی');
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->unique(['class_id', 'teacher_id', 'role', 'subject_id']);
            $table->index('teacher_id');
            $table->index('class_id');
        });

        /* ---------------- grades ---------------- */
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->enum('assessment_type', ['quiz', 'midterm', 'final', 'assignment', 'project']);
            $table->decimal('marks', 5, 2);
            $table->decimal('max_marks', 5, 2)->default(20);
            $table->string('basis', 120)->nullable();
            $table->string('source', 20)->default('manual');
            $table->unsignedBigInteger('source_exam_id')->nullable();
            $table->unsignedBigInteger('source_assignment_id')->nullable();
            $table->string('comments', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_date')->useCurrent();
            $table->timestamps();

            $table->index('student_id');
            $table->index(['class_id', 'subject_id']);
            $table->index('source_exam_id');
            $table->index('source_assignment_id');
            $table->unique(['student_id', 'subject_id', 'assessment_type', 'source'], 'grades_student_subject_type_source_uidx');
        });

        /* ---------------- attendance ---------------- */
        Schema::create('attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->enum('status', ['present', 'absent', 'leave']);
            $table->string('remarks', 255)->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'attendance_date']);
            $table->index(['class_id', 'attendance_date']);
        });

        /* ---------------- assignments ---------------- */
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 2000)->nullable();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date');
            $table->string('due_time', 10)->nullable();
            $table->string('attachment_url')->nullable();
            // MySQL 8 rejects literal defaults on JSON columns; the model
            // supplies the empty-object default on create instead.
            $table->json('rubric')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        /* ---------------- submissions ---------------- */
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('assignments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamp('submission_date')->nullable();
            $table->string('file_url')->nullable();
            $table->enum('status', ['submitted', 'late', 'not_submitted'])->default('not_submitted');
            $table->decimal('grade', 5, 2)->nullable();
            $table->string('basis', 120)->nullable();
            $table->string('feedback', 1000)->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_date')->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'student_id']);
        });

        /* ---------------- announcements ---------------- */
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('content', 3000);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('target_audience', ['all', 'grade', 'class', 'individual'])->default('all');
            $table->integer('target_grade')->nullable();
            $table->foreignId('target_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('attachment_url')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamp('publish_date')->useCurrent();
            $table->timestamps();
        });

        /* ---------------- messages ---------------- */
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject', 150)->nullable();
            $table->string('content', 3000);
            $table->string('attachment_url')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            $table->index('recipient_id');
        });

        /* ---------------- notifications ---------------- */
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('type', ['grade_posted', 'assignment_due', 'attendance_alert', 'message', 'announcement']);
            $table->string('title', 150);
            $table->string('message', 500)->nullable();
            $table->integer('related_entity_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
        });

        /* ---------------- audit_logs ---------------- */
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 50);
            $table->string('resource_type', 50);
            $table->string('resource_id', 50)->default('');
            $table->string('ip_address', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('user_id');
            $table->index('action');
        });

        /* ---------------- school_settings (single row, id = 1) ---------------- */
        Schema::create('school_settings', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('school_name', 150)->default('دبیرستان فرزانگان');
            $table->string('school_code', 30)->default('');
            $table->string('contact_email', 100)->default('');
            $table->string('contact_phone', 30)->default('');
            $table->string('address', 255)->default('');
            $table->string('logo_url', 255)->default('');
            $table->integer('current_academic_year')->nullable();
            $table->decimal('grading_max', 5, 2)->default(20);
            $table->decimal('passing_score', 5, 2)->default(50);
            $table->string('currency', 20)->default('تومان');
            $table->string('currency_symbol', 20)->default('تومان');
            $table->string('default_theme', 10)->default('light');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('attendance');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('class_teachers');
        Schema::dropIfExists('class_subjects');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('students');
        Schema::dropIfExists('classes');
        Schema::dropIfExists('teachers');
    }
};
