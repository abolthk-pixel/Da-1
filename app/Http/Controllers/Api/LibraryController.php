<?php

namespace App\Http\Controllers\Api;

use App\Models\Book;
use App\Models\BookAuthor;
use App\Models\BookCategory;
use App\Models\BookCopy;
use App\Models\Fine;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\Student;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LibraryController extends ApiController
{
    private const DAY_FINE = 5000;

    private function today(): string
    {
        return now()->format('Y-m-d');
    }

    private function overdueDays($dueDate): int
    {
        return max(0, (int) ceil((strtotime($this->today()) - strtotime($dueDate)) / 86400));
    }

    private function fineFor($dueDate): float
    {
        return $this->overdueDays($dueDate) * self::DAY_FINE;
    }

    /* ================= Authors & categories ================= */

    public function listAuthors(Request $request)
    {
        return response()->json(['success' => true, 'data' => BookAuthor::orderBy('name')->get()]);
    }

    public function createAuthor(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:150',
            'bio' => 'nullable|string|max:1000',
        ]);
        $row = BookAuthor::create($this->snake($data));
        AuditLogger::log($request, 'author.create', 'BookAuthor', $row->id);

        return response()->json(['success' => true, 'message' => 'نویسنده ثبت شد.', 'data' => $row], 201);
    }

    public function updateAuthor(Request $request, $id)
    {
        $row = BookAuthor::find($id);
        if (! $row) {
            throw new AppError('نویسنده یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:150',
            'bio' => 'nullable|string|max:1000',
        ]);
        $row->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'نویسنده به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteAuthor(Request $request, $id)
    {
        $row = BookAuthor::find($id);
        if (! $row) {
            throw new AppError('نویسنده یافت نشد.', 404);
        }
        $used = Book::where('author_id', $row->id)->count();
        if ($used > 0) {
            throw new AppError('این نویسنده برای کتاب‌هایی ثبت شده است و قابل حذف نیست.', 409);
        }
        $row->delete();

        return response()->json(['success' => true, 'message' => 'نویسنده حذف شد.']);
    }

    public function listBookCategories(Request $request)
    {
        return response()->json(['success' => true, 'data' => BookCategory::orderBy('name')->get()]);
    }

    public function createBookCategory(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
        ]);
        $row = BookCategory::create($this->snake($data));

        return response()->json(['success' => true, 'message' => 'دسته‌بندی کتاب ثبت شد.', 'data' => $row], 201);
    }

    public function updateBookCategory(Request $request, $id)
    {
        $row = BookCategory::find($id);
        if (! $row) {
            throw new AppError('دسته‌بندی یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:100',
            'description' => 'nullable|string|max:500',
        ]);
        $row->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'دسته‌بندی به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteBookCategory(Request $request, $id)
    {
        $row = BookCategory::find($id);
        if (! $row) {
            throw new AppError('دسته‌بندی یافت نشد.', 404);
        }
        $used = Book::where('category_id', $row->id)->count();
        if ($used > 0) {
            throw new AppError('کتاب‌هایی در این دسته ثبت شده‌اند و قابل حذف نیست.', 409);
        }
        $row->delete();

        return response()->json(['success' => true, 'message' => 'دسته‌بندی حذف شد.']);
    }

    /* ================= Books & copies ================= */

    public function listBooks(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Book::query();
        if ($request->query('categoryId')) {
            $query->where('category_id', $request->query('categoryId'));
        }
        if ($request->query('authorId')) {
            $query->where('author_id', $request->query('authorId'));
        }
        if ($request->query('q')) {
            $query->where(function (Builder $q) use ($request) {
                $q->where('title', 'like', '%'.$request->query('q').'%')
                    ->orWhere('isbn', 'like', '%'.$request->query('q').'%')
                    ->orWhere('publisher', 'like', '%'.$request->query('q').'%')
                    ->orWhereHas('author', fn ($a) => $a->where('name', 'like', '%'.$request->query('q').'%'));
            });
        }

        $count = (clone $query)->count();
        $rows = $query->with(['author', 'category', 'copies'])
            ->orderBy('title')
            ->offset($offset)->limit($limit)
            ->get();

        $data = $rows->map(function ($b) {
            $arr = $b->toArray();
            $copies = $b->copies ?? collect();
            $arr['availableCopies'] = $copies->where('status', 'available')->count();
            $arr['borrowedCopies'] = $copies->whereIn('status', ['borrowed', 'reserved'])->count();

            return $arr;
        });

        return response()->json(Helpers::paginated($data, $count, $page, $limit));
    }

    public function getBook(Request $request, $id)
    {
        $book = Book::with(['author', 'category', 'copies'])->find($id);
        if (! $book) {
            throw new AppError('کتاب یافت نشد.', 404);
        }
        $arr = $book->toArray();
        $copies = $book->copies ?? collect();
        $arr['availableCopies'] = $copies->where('status', 'available')->count();
        $arr['borrowedCopies'] = $copies->whereIn('status', ['borrowed', 'reserved'])->count();

        return response()->json(['success' => true, 'data' => $arr]);
    }

    public function createBook(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:200',
            'isbn' => 'nullable|string|max:30|unique:books,isbn',
            'authorId' => 'nullable|integer',
            'categoryId' => 'nullable|integer',
            'publisher' => 'nullable|string|max:150',
            'publishYear' => 'nullable|integer',
            'edition' => 'nullable|string|max:30',
            'language' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:2000',
            'coverUrl' => 'nullable|string|max:255',
            'totalCopies' => 'nullable|integer|min:1',
            'shelf' => 'nullable|string|max:50',
            'isDigital' => 'nullable|boolean',
            'digitalUrl' => 'nullable|string|max:255',
            'digitalSizeMb' => 'nullable|numeric',
        ]);

        $totalCopies = $data['totalCopies'] ?? 1;
        $book = DB::transaction(function () use ($data, $totalCopies) {
            $book = Book::create(array_merge($this->snake($data), ['total_copies' => $totalCopies]));
            for ($i = 1; $i <= $totalCopies; $i++) {
                BookCopy::create([
                    'book_id' => $book->id,
                    'copy_code' => $book->id.'-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                ]);
            }

            return $book;
        });
        AuditLogger::log($request, 'book.create', 'Book', $book->id, ['title' => $book->title, 'copies' => $totalCopies]);

        return response()->json(['success' => true, 'message' => 'کتاب ثبت شد.', 'data' => $book], 201);
    }

    public function updateBook(Request $request, $id)
    {
        $book = Book::find($id);
        if (! $book) {
            throw new AppError('کتاب یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:200',
            'isbn' => 'nullable|string|max:30|unique:books,isbn,'.$id,
            'authorId' => 'nullable|integer',
            'categoryId' => 'nullable|integer',
            'publisher' => 'nullable|string|max:150',
            'publishYear' => 'nullable|integer',
            'edition' => 'nullable|string|max:30',
            'language' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:2000',
            'coverUrl' => 'nullable|string|max:255',
            'totalCopies' => 'nullable|integer|min:1',
            'shelf' => 'nullable|string|max:50',
            'isDigital' => 'nullable|boolean',
            'digitalUrl' => 'nullable|string|max:255',
            'digitalSizeMb' => 'nullable|numeric',
        ]);
        $book->update($this->snake($data));
        AuditLogger::log($request, 'book.update', 'Book', $book->id);

        return response()->json(['success' => true, 'message' => 'کتاب به‌روزرسانی شد.', 'data' => $book]);
    }

    public function deleteBook(Request $request, $id)
    {
        $book = Book::find($id);
        if (! $book) {
            throw new AppError('کتاب یافت نشد.', 404);
        }
        $copyIds = BookCopy::where('book_id', $book->id)->pluck('id')->all();
        $loanCount = $copyIds
            ? Loan::whereIn('copy_id', $copyIds)->where('status', '!=', 'returned')->count()
            : 0;
        if ($loanCount > 0) {
            throw new AppError('این کتاب نسخه‌های امانت‌گرفته‌شده دارد و قابل حذف نیست.', 409);
        }
        $book->delete();
        AuditLogger::log($request, 'book.delete', 'Book', $id);

        return response()->json(['success' => true, 'message' => 'کتاب حذف شد.']);
    }

    public function addCopy(Request $request, $bookId)
    {
        $data = $this->body([
            'copyCode' => 'nullable|string|max:50',
            'status' => 'nullable|in:available,borrowed,reserved,lost,damaged',
        ]);
        $book = Book::find($bookId);
        if (! $book) {
            throw new AppError('کتاب یافت نشد.', 404);
        }
        try {
            $copy = DB::transaction(function () use ($book, $data) {
                $copy = BookCopy::create([
                    'book_id' => $book->id,
                    'copy_code' => $data['copyCode'] ?? $book->id.'-'.substr((string) time(), -4),
                    'status' => $data['status'] ?? 'available',
                ]);
                $book->increment('total_copies');

                return $copy;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == 1062 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                throw new AppError('کد این نسخه قبلاً ثبت شده است.', 409);
            }
            throw $e;
        }

        return response()->json(['success' => true, 'message' => 'نسخه اضافه شد.', 'data' => $copy], 201);
    }

    public function updateCopy(Request $request, $copyId)
    {
        $data = $this->body(['status' => 'required|in:available,borrowed,reserved,lost,damaged']);
        $copy = BookCopy::find($copyId);
        if (! $copy) {
            throw new AppError('نسخه یافت نشد.', 404);
        }
        $nextStatus = $data['status'];
        if ($nextStatus === 'borrowed' || $nextStatus === 'reserved') {
            throw new AppError('این وضعیت‌ها فقط از طریق فرایند امانت/رزرو اعمال می‌شوند.', 409);
        }
        if ($copy->status === 'borrowed') {
            throw new AppError('نسخه در حال امانت است؛ ابتدا آن را بازگردانید.', 409);
        }
        $copy->update(['status' => $nextStatus]);
        AuditLogger::log($request, 'copy.update', 'BookCopy', $copy->id, ['status' => $nextStatus]);

        return response()->json(['success' => true, 'message' => 'وضعیت نسخه به‌روزرسانی شد.', 'data' => $copy]);
    }

    public function listCopies(Request $request, $bookId)
    {
        $rows = BookCopy::with(['loans' => function ($q) {
            $q->whereIn('status', ['borrowed', 'overdue'])
                ->with('student.user:id,first_name,last_name');
        }])->where('book_id', $bookId)->orderBy('copy_code')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* ================= Loans ================= */

    private function scopeStudentId(Request $request)
    {
        $user = $request->user();
        if ($user->role === Constants::ROLES['admin']) {
            return null;
        }
        if ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);

            return $self ? $self->id : -1;
        }
        $childIds = AuthorizationService::getParentChildIds($user->id);

        return $childIds ? $childIds : -1;
    }

    public function listLoans(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Loan::query();
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }
        $scoped = $this->scopeStudentId($request);
        if ($scoped !== null) {
            $query->whereIn('student_id', is_array($scoped) ? $scoped : [$scoped]);
        }

        $count = (clone $query)->count();
        $rows = $query->with(['copy.book', 'student.user:id,first_name,last_name'])
            ->orderByDesc('loan_date')
            ->offset($offset)->limit($limit)
            ->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function refreshOverdue(Request $request)
    {
        $overdue = Loan::where('status', 'borrowed')->where('due_date', '<', $this->today())->get();
        $finesCreated = 0;
        foreach ($overdue as $loan) {
            $loan->update(['status' => 'overdue']);
            $amount = $this->fineFor($loan->due_date);
            $existing = Fine::where('loan_id', $loan->id)->exists();
            if (! $existing && $amount > 0) {
                Fine::create([
                    'loan_id' => $loan->id,
                    'student_id' => $loan->student_id,
                    'amount' => $amount,
                    'reason' => 'تأخیر '.$this->overdueDays($loan->due_date).' روزه',
                ]);
                $finesCreated++;
            }
        }

        return response()->json(['success' => true, 'data' => ['updated' => count($overdue), 'finesCreated' => $finesCreated]]);
    }

    public function borrowBook(Request $request)
    {
        $data = $this->body([
            'copyId' => 'required|integer',
            'studentId' => 'required|integer',
            'dueDate' => 'required|date',
        ]);
        $student = Student::find($data['studentId']);
        if (! $student) {
            throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
        }
        if ($student->status !== 'active') {
            throw new AppError('دانش‌آموز غیرفعال نمی‌تواند امانت بگیرد.', 422);
        }
        if (strtotime($data['dueDate']) < strtotime($this->today())) {
            throw new AppError('سررسید نمی‌تواند در گذشته باشد.', 422);
        }

        try {
            $loan = DB::transaction(function () use ($data, $request, $student) {
                $copy = BookCopy::where('id', $data['copyId'])->lockForUpdate()->first();
                if (! $copy) {
                    throw new AppError('نسخه یافت نشد.', 404);
                }
                if ($copy->status !== 'available') {
                    throw new AppError('این نسخه در دسترس نیست.', 409);
                }
                $activeLoans = Loan::where('student_id', $data['studentId'])
                    ->whereIn('status', ['borrowed', 'overdue'])
                    ->count();
                if ($activeLoans >= 5) {
                    throw new AppError('سقف امانت همزمان (۵ کتاب) پر است.', 409);
                }
                $loan = Loan::create([
                    'copy_id' => $data['copyId'],
                    'student_id' => $data['studentId'],
                    'due_date' => $data['dueDate'],
                    'issued_by' => $request->user()->id,
                ]);
                $copy->update(['status' => 'borrowed']);
                Reservation::where('book_id', $copy->book_id)
                    ->where('student_id', $data['studentId'])
                    ->where('status', 'waiting')
                    ->update(['status' => 'fulfilled']);

                return $loan;
            });
        } catch (AppError $e) {
            throw $e;
        }
        AuditLogger::log($request, 'loan.create', 'Loan', $loan->id, ['copyId' => $data['copyId'], 'studentId' => $data['studentId']]);

        return response()->json(['success' => true, 'message' => 'امانت ثبت شد.', 'data' => $loan], 201);
    }

    public function returnBook(Request $request, $id)
    {
        $loan = Loan::find($id);
        if (! $loan) {
            throw new AppError('امانت یافت نشد.', 404);
        }
        if ($loan->status === 'returned') {
            throw new AppError('این کتاب قبلاً بازگردانده شده است.', 409);
        }
        $fineAmount = $loan->status === 'overdue' ? $this->fineFor($loan->due_date) : 0;

        DB::transaction(function () use ($loan, $fineAmount) {
            $copy = BookCopy::find($loan->copy_id);
            $loan->update(['status' => 'returned', 'return_date' => $this->today(), 'fine_amount' => $fineAmount]);
            if ($copy) {
                $copy->update(['status' => 'available']);
            }
            if ($fineAmount > 0) {
                Fine::create([
                    'loan_id' => $loan->id,
                    'student_id' => $loan->student_id,
                    'amount' => $fineAmount,
                    'reason' => 'تأخیر در بازگرداندن',
                ]);
            }
        });
        AuditLogger::log($request, 'loan.return', 'Loan', $loan->id, ['fineAmount' => $fineAmount]);

        return response()->json(['success' => true, 'message' => 'کتاب بازگردانده شد.', 'data' => $loan]);
    }

    public function renewLoan(Request $request, $id)
    {
        $loan = Loan::find($id);
        if (! $loan) {
            throw new AppError('امانت یافت نشد.', 404);
        }
        if ($loan->status === 'returned') {
            throw new AppError('کتاب بازگردانده شده است.', 409);
        }
        if ($loan->status === 'overdue') {
            throw new AppError('امانت تأخیردار قابل تمدید نیست؛ ابتدا بازگردانده شود.', 409);
        }
        if ($loan->renewed_count >= 2) {
            throw new AppError('سقف تمدید (۲ بار) پر است.', 409);
        }
        $due = \Carbon\Carbon::parse($loan->due_date)->addDays(14);
        $loan->update(['due_date' => $due->format('Y-m-d'), 'renewed_count' => $loan->renewed_count + 1, 'status' => 'borrowed']);
        AuditLogger::log($request, 'loan.renew', 'Loan', $loan->id, ['newDueDate' => $loan->due_date]);

        return response()->json(['success' => true, 'message' => 'امانت تمدید شد.', 'data' => $loan]);
    }

    /* ================= Reservations ================= */

    public function listReservations(Request $request)
    {
        $query = Reservation::query();
        $scoped = $this->scopeStudentId($request);
        if ($scoped !== null) {
            $query->whereIn('student_id', is_array($scoped) ? $scoped : [$scoped]);
        }
        $rows = $query->with(['book', 'student.user:id,first_name,last_name'])
            ->orderByDesc('reserved_at')
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createReservation(Request $request)
    {
        $data = $this->body([
            'bookId' => 'required|integer',
            'studentId' => 'required|integer',
        ]);
        $book = Book::find($data['bookId']);
        if (! $book) {
            throw new AppError('کتاب یافت نشد.', 404);
        }
        $student = Student::find($data['studentId']);
        if (! $student) {
            throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
        }
        if ($student->status !== 'active') {
            throw new AppError('دانش‌آموز غیرفعال نمی‌تواند رزرو کند.', 422);
        }
        $available = BookCopy::where('book_id', $data['bookId'])->where('status', 'available')->count();
        if ($available > 0) {
            throw new AppError('نسخه‌ی موجود است؛ ابتدا امانت بگیرید.', 409);
        }
        $existing = Reservation::where('book_id', $data['bookId'])->where('student_id', $data['studentId'])->where('status', 'waiting')->exists();
        if ($existing) {
            throw new AppError('قبلاً برای این کتاب رزرو کرده‌اید.', 409);
        }
        $reservation = Reservation::create([
            'book_id' => $data['bookId'],
            'student_id' => $data['studentId'],
            'expires_at' => now()->addDays(7),
        ]);
        AuditLogger::log($request, 'reservation.create', 'Reservation', $reservation->id, ['bookId' => $data['bookId'], 'studentId' => $data['studentId']]);

        return response()->json(['success' => true, 'message' => 'رزرو ثبت شد.', 'data' => $reservation], 201);
    }

    public function cancelReservation(Request $request, $id)
    {
        $reservation = Reservation::find($id);
        if (! $reservation) {
            throw new AppError('رزرو یافت نشد.', 404);
        }
        $reservation->update(['status' => 'cancelled']);

        return response()->json(['success' => true, 'message' => 'رزرو لغو شد.']);
    }

    /* ================= Fines ================= */

    public function listFines(Request $request)
    {
        $query = Fine::query();
        $scoped = $this->scopeStudentId($request);
        if ($scoped !== null) {
            $query->whereIn('student_id', is_array($scoped) ? $scoped : [$scoped]);
        }
        $rows = $query->with([
            'student.user:id,first_name,last_name',
            'loan.copy.book:id,title',
        ])->orderByDesc('created_at')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function markFinePaid(Request $request, $id)
    {
        $fine = Fine::find($id);
        if (! $fine) {
            throw new AppError('جریمه یافت نشد.', 404);
        }
        $fine->update(['is_paid' => true, 'paid_at' => now()]);
        AuditLogger::log($request, 'fine.paid', 'Fine', $fine->id);

        return response()->json(['success' => true, 'message' => 'جریمه تسویه شد.', 'data' => $fine]);
    }

    /* ================= Members, recommendations & dashboard ================= */

    public function listMembers(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Student::where('status', 'active');
        if ($request->query('q')) {
            $query->where(function (Builder $q) use ($request) {
                $q->where('student_id', 'like', '%'.$request->query('q').'%')
                    ->orWhereHas('user', function ($u) use ($request) {
                        $u->where('first_name', 'like', '%'.$request->query('q').'%')
                            ->orWhere('last_name', 'like', '%'.$request->query('q').'%');
                    });
            });
        }

        $count = (clone $query)->count();
        $rows = $query->with('user:id,first_name,last_name,email')->orderBy('id')->offset($offset)->limit($limit)->get();

        $ids = $rows->pluck('id')->all();
        $loans = $ids ? Loan::whereIn('student_id', $ids)->whereIn('status', ['borrowed', 'overdue'])->get() : collect();
        $fines = $ids ? Fine::whereIn('student_id', $ids)->where('is_paid', false)->get() : collect();
        $loanCounts = $loans->groupBy('student_id')->map->count();
        $fineTotals = $fines->groupBy('student_id')->map(fn ($g) => (float) $g->sum('amount'));

        $data = $rows->map(function ($s) use ($loanCounts, $fineTotals) {
            $arr = $s->toArray();
            $arr['activeLoans'] = (int) ($loanCounts[$s->id] ?? 0);
            $arr['unpaidFines'] = round((float) ($fineTotals[$s->id] ?? 0), 2);

            return $arr;
        });

        return response()->json(Helpers::paginated($data, $count, $page, $limit));
    }

    public function recommendations(Request $request)
    {
        $self = AuthorizationService::getStudentRecord($request->user()->id);
        if (! $self) {
            throw new AppError('حساب دانش‌آموزی یافت نشد.', 404);
        }
        $pastLoans = Loan::with('copy.book')->where('student_id', $self->id)->get();
        $categoryIds = $pastLoans->pluck('copy.book.category_id')->filter()->unique()->values()->all();
        $borrowedBookIds = $pastLoans->pluck('copy.book.id')->filter()->unique()->values()->all();

        if ($categoryIds) {
            $recs = Book::with(['author', 'category', 'copies'])
                ->whereIn('category_id', $categoryIds)
                ->whereNotIn('id', $borrowedBookIds)
                ->limit(10)
                ->get();
        } else {
            $recs = Book::with(['author', 'category', 'copies'])->orderBy('title')->limit(10)->get();
        }

        $data = $recs->map(function ($b) {
            $arr = $b->toArray();
            $arr['availableCopies'] = $b->copies->where('status', 'available')->count();

            return $arr;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function reports(Request $request)
    {
        $booksByCategory = Book::select('book_categories.id', 'book_categories.name', DB::raw('COUNT(books.id) as count'))
            ->leftJoin('book_categories', 'books.category_id', '=', 'book_categories.id')
            ->groupBy('book_categories.id', 'book_categories.name')
            ->get();
        $categories = $booksByCategory->map(fn ($r) => ['category' => $r->name ?: 'بدون دسته', 'count' => (int) $r->count]);

        $topLoans = Loan::select('books.id', 'books.title', DB::raw('COUNT(loans.id) as times'))
            ->join('book_copies', 'loans.copy_id', '=', 'book_copies.id')
            ->join('books', 'book_copies.book_id', '=', 'books.id')
            ->groupBy('books.id', 'books.title')
            ->orderByDesc('times')
            ->limit(5)
            ->get();
        $topBooks = $topLoans->map(fn ($l) => ['title' => $l->title ?: '—', 'times' => (int) $l->times]);

        $finesCollected = Fine::where('is_paid', true)->sum('amount') ?: 0;
        $overdueCount = Loan::where('status', 'overdue')->count();

        return response()->json(['success' => true, 'data' => [
            'categories' => $categories,
            'topBooks' => $topBooks,
            'finesCollected' => $finesCollected,
            'overdueCount' => $overdueCount,
        ]]);
    }

    public function dashboard(Request $request)
    {
        $books = Book::count();
        $copies = BookCopy::count();
        $borrowed = Loan::where('status', 'borrowed')->count();
        $overdue = Loan::where('status', 'overdue')->count();
        $members = Student::where('status', 'active')->count();
        $reservations = Reservation::where('status', 'waiting')->count();

        return response()->json(['success' => true, 'data' => [
            'books' => $books,
            'copies' => $copies,
            'borrowed' => $borrowed,
            'overdue' => $overdue,
            'members' => $members,
            'reservations' => $reservations,
        ]]);
    }
}
