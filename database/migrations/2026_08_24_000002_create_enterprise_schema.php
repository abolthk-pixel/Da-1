<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enterprise modules — 1:1 port of backend/migrations/004_enterprise_modules.sql
     * + 005_messaging_and_modules.sql + 006_finance_linkage.sql.
     * All columns snake_case (the CamelCaseSerialization trait re-exposes
     * camelCase keys in JSON, matching the Sequelize contract).
     */
    public function up(): void
    {
        /* ================= 1. ACADEMIC — TERMS & EXAMS ================= */
        Schema::create('academic_terms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->nullable()->constrained('academic_terms')->nullOnDelete();
            $table->string('title', 150);
            $table->string('description', 1000)->nullable();
            $table->foreignId('class_id')->nullable()->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->cascadeOnDelete();
            $table->enum('exam_type', ['midterm', 'final', 'quiz', 'practical'])->default('midterm');
            $table->date('exam_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->integer('duration_minutes')->default(90);
            $table->decimal('max_marks', 5, 2)->default(20);
            $table->decimal('weight', 5, 2)->default(100);
            $table->enum('status', ['draft', 'published', 'in_progress', 'graded', 'finalized'])->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['class_id', 'exam_date']);
            $table->index('term_id');
        });

        Schema::create('exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('marks', 5, 2);
            $table->decimal('max_marks', 5, 2)->nullable();
            $table->string('comments', 500)->nullable();
            $table->boolean('is_finalized')->default(false);
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['exam_id', 'student_id']);
            $table->index('exam_id');
            $table->index('student_id');
        });

        Schema::create('grade_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_result_id')->nullable()->constrained('exam_results')->cascadeOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->cascadeOnDelete();
            $table->decimal('old_marks', 5, 2)->nullable();
            $table->decimal('new_marks', 5, 2)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        /* ================= 2. FINANCE ================= */
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->foreignId('class_id')->nullable()->constrained('classes')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('recurrence', 20)->default('yearly');
            $table->integer('academic_year')->nullable();
            $table->foreignId('academic_term_id')->nullable()->constrained('academic_terms')->nullOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('academic_year');
        });

        Schema::create('scholarships', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('type', 10)->default('percent');
            $table->decimal('value', 12, 2);
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 30)->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('title', 200);
            $table->decimal('amount', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->foreignId('scholarship_id')->nullable()->constrained('scholarships')->nullOnDelete();
            $table->date('due_date');
            $table->enum('status', ['draft', 'issued', 'partial', 'paid', 'overdue', 'cancelled'])->default('draft');
            $table->boolean('is_recurring')->default(false);
            $table->string('recurring_period', 20)->nullable();
            $table->foreignId('fee_structure_id')->nullable()->constrained('fee_structures')->nullOnDelete();
            $table->integer('academic_year')->nullable();
            $table->foreignId('academic_term_id')->nullable()->constrained('academic_terms')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->index('student_id');
            $table->index('status');
            $table->index('fee_structure_id');
            $table->index('academic_year');
            $table->unique(['student_id', 'fee_structure_id', 'academic_year', 'academic_term_id'], 'invoices_fee_dedup_uidx');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->enum('method', ['cash', 'card', 'transfer', 'cheque', 'online'])->default('cash');
            $table->enum('type', ['payment', 'refund'])->default('payment');
            $table->string('receipt_no', 30)->nullable()->unique();
            $table->string('reference', 100)->nullable();
            $table->timestamp('paid_at')->useCurrent();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('refund_reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('invoice_id');
            $table->index('student_id');
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('category', 50)->nullable();
            $table->string('contact_person', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('category', 50);
            $table->integer('year');
            $table->decimal('amount', 12, 2);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('category', 50);
            $table->decimal('amount', 12, 2);
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('budget_id')->nullable()->constrained('budgets')->nullOnDelete();
            $table->date('expense_date')->nullable();
            $table->string('receipt_url', 255)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('expense_date');
        });

        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->integer('part_no')->default(1);
            $table->decimal('amount', 12, 2);
            $table->date('due_date');
            $table->boolean('is_paid')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('invoice_id');
            $table->index('is_paid');
        });

        /* ================= 3. ARTICLES / KNOWLEDGE CENTER ================= */
        Schema::create('article_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->nullable()->unique();
            $table->string('description', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('article_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 80)->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 220)->nullable()->unique();
            $table->string('excerpt', 500)->nullable();
            $table->json('content')->nullable();
            $table->string('cover_image', 255)->nullable();
            $table->foreignId('category_id')->nullable()->constrained('article_categories')->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['draft', 'published', 'scheduled', 'archived'])->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->integer('view_count')->default(0);
            $table->integer('reading_time')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_commentable')->default(true);
            $table->timestamps();

            $table->index('status');
            $table->index('category_id');
        });

        Schema::create('article_tag_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('article_tags')->cascadeOnDelete();
            $table->unique(['article_id', 'tag_id']);
        });

        Schema::create('article_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('content', 2000);
            $table->boolean('is_approved')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('article_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['article_id', 'user_id']);
        });

        Schema::create('article_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('title', 200)->nullable();
            $table->json('content')->nullable();
            $table->foreignId('revision_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('article_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reaction', 20)->default('like');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['article_id', 'user_id']);
        });

        /* ================= 4. GALLERY ================= */
        Schema::create('albums', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->unsignedBigInteger('cover_media_id')->nullable();
            $table->boolean('is_public')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_id')->nullable()->constrained('albums')->cascadeOnDelete();
            $table->string('title', 200)->nullable();
            $table->string('description', 500)->nullable();
            $table->enum('type', ['image', 'video', 'document'])->default('image');
            $table->string('url', 255);
            $table->string('thumbnail_url', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->bigInteger('size_bytes')->default(0);
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->json('tags')->nullable();
            $table->json('metadata')->nullable();
            $table->boolean('is_public')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('album_id');
        });

        Schema::create('media_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained('media_items')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('content', 1000);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('media_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained('media_items')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['media_item_id', 'user_id']);
        });

        /* ================= 5. CALENDAR & EVENTS ================= */
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('location', 150)->nullable();
            $table->integer('capacity')->default(30);
            $table->string('room_type', 50)->default('classroom');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('description', 2000)->nullable();
            $table->enum('event_type', ['general', 'class', 'exam', 'meeting', 'holiday', 'deadline', 'assignment'])->default('general');
            $table->timestamp('start_at');
            $table->timestamp('end_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('recurring_rule', 100)->nullable();
            $table->string('color', 20)->default('#2563EB');
            $table->string('location', 150)->nullable();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('related_exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->foreignId('related_assignment_id')->nullable()->constrained('assignments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index('start_at');
        });

        Schema::create('event_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('invited');
            $table->unique(['event_id', 'user_id']);
        });

        /* ================= 6. FILES & DOCUMENTS ================= */
        Schema::create('file_folders', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('parent_id')->nullable()->constrained('file_folders')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_trashed')->default(false);
            $table->timestamp('trashed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('file_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->foreignId('folder_id')->nullable()->constrained('file_folders')->nullOnDelete();
            $table->string('url', 255);
            $table->bigInteger('size_bytes')->default(0);
            $table->string('mime_type', 100)->nullable();
            $table->integer('version')->default(1);
            $table->boolean('is_trashed')->default(false);
            $table->timestamp('trashed_at')->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('folder_id');
            $table->index('is_favorite');
        });

        Schema::create('file_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_item_id')->constrained('file_items')->cascadeOnDelete();
            $table->integer('version');
            $table->string('url', 255);
            $table->bigInteger('size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('file_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_item_id')->constrained('file_items')->cascadeOnDelete();
            $table->foreignId('shared_with_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('permission', 10)->default('view');
            $table->string('token', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        /* ================= 7. ACHIEVEMENTS & AWARDS ================= */
        Schema::create('achievement_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('icon', 50)->default('award');
            $table->string('color', 20)->default('#10B981');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('achievement_categories')->nullOnDelete();
            $table->string('title', 200);
            $table->string('description', 1000)->nullable();
            $table->enum('achievement_type', ['academic', 'sports', 'artistic', 'scientific', 'extracurricular'])->default('academic');
            $table->enum('level', ['school', 'district', 'province', 'national', 'international'])->default('school');
            $table->date('date')->nullable();
            $table->string('issuer', 150)->nullable();
            $table->string('attachment_url', 255)->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('is_verified')->default(false);
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('student_id');
        });

        /* ================= 8. LIBRARY ================= */
        Schema::create('book_authors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('bio', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('book_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('isbn', 30)->nullable()->unique();
            $table->foreignId('author_id')->nullable()->constrained('book_authors')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('book_categories')->nullOnDelete();
            $table->string('publisher', 150)->nullable();
            $table->integer('publish_year')->nullable();
            $table->string('edition', 30)->nullable();
            $table->string('language', 30)->default('fa');
            $table->string('description', 2000)->nullable();
            $table->string('cover_url', 255)->nullable();
            $table->integer('total_copies')->default(1);
            $table->string('shelf', 50)->nullable();
            $table->boolean('is_digital')->default(false);
            $table->string('digital_url', 255)->nullable();
            $table->decimal('digital_size_mb', 8, 2)->nullable();
            $table->timestamps();

            $table->index('title');
            $table->index('isbn');
        });

        Schema::create('book_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->string('copy_code', 50)->nullable()->unique();
            $table->enum('status', ['available', 'borrowed', 'reserved', 'lost', 'damaged'])->default('available');
            $table->date('acquired_date')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('book_id');
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('copy_id')->constrained('book_copies')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('loan_date')->nullable();
            $table->date('due_date');
            $table->date('return_date')->nullable();
            $table->enum('status', ['borrowed', 'returned', 'overdue', 'lost'])->default('borrowed');
            $table->integer('renewed_count')->default(0);
            $table->decimal('fine_amount', 8, 2)->default(0);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('student_id');
            $table->index('status');
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 20)->default('waiting');
            $table->timestamp('reserved_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('fines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('amount', 8, 2);
            $table->string('reason', 255)->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        /* ================= 9. TRANSPORTATION ================= */
        Schema::create('buses', function (Blueprint $table) {
            $table->id();
            $table->string('bus_number', 20)->unique();
            $table->string('plate_number', 20)->nullable();
            $table->string('model', 50)->nullable();
            $table->integer('capacity')->default(30);
            $table->enum('status', ['active', 'maintenance', 'retired'])->default('active');
            $table->timestamps();
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('license_number', 50)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('emergency_contact', 100)->nullable();
            $table->string('emergency_phone', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('transport_routes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('description', 500)->nullable();
            $table->foreignId('bus_id')->nullable()->constrained('buses')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('transport_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('address', 255)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->integer('order_index')->default(0);
            $table->time('time')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('student_transport_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
            $table->foreignId('stop_id')->nullable()->constrained('transport_stops')->cascadeOnDelete();
            $table->enum('direction', ['morning', 'evening', 'both'])->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['student_id', 'direction']);
        });

        Schema::create('maintenance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bus_id')->constrained('buses')->cascadeOnDelete();
            $table->date('date')->nullable();
            $table->string('type', 50)->default('routine');
            $table->decimal('cost', 12, 2)->default(0);
            $table->string('description', 500)->nullable();
            $table->integer('odometer')->nullable();
            $table->date('next_due_date')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('fuel_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bus_id')->constrained('buses')->cascadeOnDelete();
            $table->date('date')->nullable();
            $table->decimal('liters', 8, 2);
            $table->decimal('cost', 12, 2);
            $table->integer('odometer')->nullable();
            $table->string('station', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        /* ================= 10. PARENTS & GUARDIANS ================= */
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->timestamp('date_time');
            $table->integer('duration_minutes')->default(30);
            $table->string('topic', 200)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->enum('status', ['requested', 'confirmed', 'cancelled', 'completed'])->default('requested');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('parent_id');
        });

        /* ================= 11. MESSENGER ================= */
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('direct');
            $table->string('name', 150)->nullable();
            $table->string('avatar_url', 255)->nullable();
            $table->string('description', 500)->nullable();
            $table->boolean('is_public')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_type', 20)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index('type');
        });

        Schema::create('conversation_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 10)->default('member');
            $table->timestamp('last_read_at')->nullable();
            $table->timestamp('joined_at')->useCurrent();
            $table->boolean('is_muted')->default(false);
            $table->timestamp('muted_until')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->integer('pin_order')->default(0);
            $table->json('notify_settings')->nullable();

            $table->unique(['conversation_id', 'user_id']);
            $table->index('user_id');
            $table->index('conversation_id');
        });

        // polls must exist before conversation_messages references them
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('question', 500);
            $table->boolean('is_anonymous')->default(false);
            $table->boolean('multiple_choice')->default(false);
            $table->boolean('is_closed')->default(false);
            $table->timestamp('closes_at')->nullable();
            $table->timestamps();

            $table->index('conversation_id');
        });

        Schema::create('poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->string('text', 300);
            $table->index('poll_id');
        });

        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('poll_options')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['poll_id', 'option_id', 'user_id']);
        });

        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reply_to_id')->nullable()->constrained('conversation_messages')->nullOnDelete();
            $table->foreignId('forwarded_from_id')->nullable()->constrained('conversation_messages')->nullOnDelete();
            $table->foreignId('poll_id')->nullable()->constrained('polls')->nullOnDelete();
            $table->string('client_key', 64)->nullable();
            $table->string('kind', 20)->default('text');
            $table->text('content')->nullable();
            $table->json('attachments')->nullable();
            $table->boolean('is_edited')->default(false);
            $table->boolean('silent')->default(false);
            $table->timestamp('scheduled_for')->nullable();
            $table->unsignedBigInteger('deleted_for_user_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index('sender_id');
        });

        Schema::create('conversation_pinned_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('message_id')->constrained('conversation_messages')->cascadeOnDelete();
            $table->foreignId('pinned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('conversation_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('conversation_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('emoji', 16);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['message_id', 'user_id', 'emoji']);
        });

        Schema::create('drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('content')->nullable();
            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::create('scheduled_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('content')->nullable();
            $table->json('attachments')->nullable();
            $table->foreignId('reply_to_id')->nullable()->constrained('conversation_messages')->nullOnDelete();
            $table->string('kind', 20)->default('text');
            $table->boolean('silent')->default(false);
            $table->boolean('send_when_online')->default(false);
            $table->timestamp('scheduled_for');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('scheduled_for');
            $table->index('conversation_id');
        });

        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('conversation_messages')->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 500);
            $table->string('status', 20)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('message_id');
        });

        // NOTE: blocked_users + user_privacy are created by migration
        // 2026_08_24_000003 (added when the messenger module was ported).
    }

    public function down(): void
    {
        $tables = [
            'message_reports',
            'poll_votes', 'poll_options', 'polls',
            'scheduled_messages', 'drafts', 'conversation_reactions',
            'conversation_pinned_messages', 'conversation_messages',
            'conversation_members', 'conversations',
            'appointments', 'fuel_logs', 'maintenance_records',
            'student_transport_assignments', 'transport_stops',
            'transport_routes', 'drivers', 'buses',
            'fines', 'reservations', 'loans', 'book_copies', 'books',
            'book_categories', 'book_authors',
            'achievements', 'achievement_categories',
            'file_shares', 'file_versions', 'file_items', 'file_folders',
            'event_attendees', 'events', 'rooms',
            'media_favorites', 'media_comments', 'media_items', 'albums',
            'article_reactions', 'article_revisions', 'article_bookmarks',
            'article_comments', 'article_tag_links', 'articles',
            'article_tags', 'article_categories',
            'installments', 'expenses', 'budgets', 'vendors', 'payments',
            'invoices', 'scholarships', 'fee_structures',
            'grade_corrections', 'exam_results', 'exams', 'academic_terms',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }
    }
};
