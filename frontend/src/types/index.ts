export type Role = 'admin' | 'teacher' | 'student' | 'parent';

export interface User {
  id: number;
  username: string;
  email: string;
  firstName: string;
  lastName: string;
  role: Role;
  avatarUrl?: string | null;
}

export interface Student {
  id: number;
  studentId: string;
  userId: number;
  User?: { firstName: string; lastName: string; email: string; phone?: string; avatarUrl?: string };
  classId: number;
  Class?: { id: number; className: string; grade: string };
  gender?: string;
  dateOfBirth?: string;
  address?: string;
  parentName?: string;
  parentPhone?: string;
  status: 'active' | 'inactive' | 'graduated';
  /** Persian label provided by the backend (Constants::STUDENT_STATUS_LABEL). */
  statusLabel?: string;
  enrollmentDate?: string;
}

export interface Teacher {
  id: number;
  teacherId: string;
  userId: number;
  User?: { firstName: string; lastName: string; email: string; phone?: string };
  qualification?: string;
  specialization: string;
  experience: number;
  status: 'active' | 'inactive' | 'on_leave';
}

export interface SchoolClass {
  id: number;
  className: string;
  grade: string;
  classTeacherId?: number | null;
  classTeacher?: Teacher;
  totalCapacity: number;
  studentCount?: number;
  teacherAssignments?: ClassTeacherAssignment[];
}

export type ClassTeacherRole = 'معلم اصلی' | 'معلم درس' | 'معلم کمکی' | 'معلم جایگزین' | 'مشاور' | 'سایر';

export interface ClassTeacherAssignment {
  id: number;
  classId: number;
  teacherId: number;
  role: string;
  subjectId?: number | null;
  Subject?: Subject | null;
  Teacher?: Teacher;
  status: 'active' | 'inactive';
  startDate?: string | null;
  endDate?: string | null;
  notes?: string | null;
}

export interface Subject {
  id: number;
  subjectCode: string;
  subjectName: string;
  creditHours: number;
  description?: string;
}

export interface Grade {
  id: number;
  studentId: number;
  subjectId: number;
  classId: number;
  assessmentType: 'quiz' | 'midterm' | 'final' | 'assignment' | 'project';
  /** Persian label provided by the backend (Constants::ASSESSMENT_TYPE_LABEL). */
  assessmentTypeLabel?: string;
  basis?: string | null;
  marks: number;
  maxMarks: number;
  comments?: string;
  source?: 'manual' | 'exam' | 'assignment';
  sourceExamId?: number | null;
  sourceAssignmentId?: number | null;
  recordedDate?: string;
  Subject?: Subject;
}

export interface AttendanceRecord {
  id: number;
  studentId: number;
  classId: number;
  attendanceDate: string;
  status: 'present' | 'absent' | 'leave';
  /** Persian label provided by the backend (Constants::ATTENDANCE_STATUS_LABEL). */
  statusLabel?: string;
  remarks?: string;
}

export interface Assignment {
  id: number;
  title: string;
  description?: string;
  classId: number;
  subjectId: number;
  dueDate: string;
  dueTime?: string;
  isPublished: boolean;
}

export interface Announcement {
  id: number;
  title: string;
  content: string;
  targetAudience: 'all' | 'grade' | 'class' | 'individual';
  targetGrade?: number | null;
  targetClassId?: number | null;
  targetUserId?: number | null;
  publishDate: string;
}

export interface PaginatedResponse<T> {
  success: boolean;
  data: T[];
  pagination: { page: number; limit: number; total: number; totalPages: number };
}

export interface ApiResponse<T> {
  success: boolean;
  message?: string;
  data: T;
}

/* ================= Academic (Exams & Grades) ================= */

export interface AcademicTerm {
  id: number;
  name: string;
  startDate: string;
  endDate: string;
  isActive: boolean;
}

export interface Exam {
  id: number;
  termId?: number | null;
  title: string;
  description?: string | null;
  classId: number;
  subjectId: number;
  examType: 'midterm' | 'final' | 'quiz' | 'practical';
  /** Persian label provided by the backend (Constants::EXAM_TYPE_LABEL). */
  examTypeLabel?: string;
  examDate: string;
  startTime?: string | null;
  endTime?: string | null;
  durationMinutes: number;
  maxMarks: number;
  weight: number;
  status: 'draft' | 'published' | 'in_progress' | 'graded' | 'finalized';
  /** Persian label provided by the backend (Constants::EXAM_STATUS_LABEL). */
  statusLabel?: string;
  Class?: SchoolClass;
  Subject?: Subject;
  AcademicTerm?: AcademicTerm;
}

export interface ExamResult {
  id: number;
  examId: number;
  studentId: number;
  marks: number;
  maxMarks: number;
  comments?: string | null;
  isFinalized: boolean;
  Student?: Student;
  Exam?: Exam;
}

export interface ReportCardRow {
  subjectId: number;
  subject?: Subject;
  teacher?: { firstName: string; lastName: string } | null;
  gradesCount: number;
  examsCount: number;
  examAverage: number | null;
  gradeAverage: number | null;
  overall: number | null;
  comments?: string | null;
}

export interface ReportCard {
  student: Student;
  subjects: ReportCardRow[];
  overallAverage: number | null;
  classRank: number;
  classSize: number;
}

export interface ClassReportSubject {
  subjectId: number;
  subjectName: string;
  teacherName?: string | null;
}

export interface ClassReportStudentSubject {
  subjectId: number;
  subjectName: string;
  teacherName?: string | null;
  gradesCount: number;
  examsCount: number;
  examAverage: number | null;
  gradeAverage: number | null;
  overall: number | null;
  comments?: string | null;
}

export interface ClassReportStudent {
  studentId: number;
  studentName: string;
  overallAverage: number | null;
  rank: number | null;
  subjects: ClassReportStudentSubject[];
}

export interface ClassReport {
  classId: number;
  className: string;
  grade?: string;
  subjects: ClassReportSubject[];
  students: ClassReportStudent[];
}

export interface RankingEntry {
  rank: number;
  studentId: number;
  studentName: string;
  average: number | null;
}

/* ================= Finance ================= */

export interface FeeStructure {
  id: number;
  title: string;
  classId?: number | null;
  Class?: SchoolClass;
  amount: number;
  recurrence: 'monthly' | 'termly' | 'yearly' | 'one_time';
  academicYear?: number | null;
  academicTermId?: number | null;
  AcademicTerm?: AcademicTerm;
  description?: string | null;
  isActive: boolean;
}

export interface Scholarship {
  id: number;
  title: string;
  type: 'percent' | 'fixed';
  value: number;
  studentId?: number | null;
  Student?: Student;
  description?: string | null;
  isActive: boolean;
}

export interface Invoice {
  id: number;
  invoiceNo: string;
  studentId: number;
  Student?: Student;
  title: string;
  amount: number;
  discountAmount: number;
  scholarshipId?: number | null;
  Scholarship?: Scholarship;
  feeStructureId?: number | null;
  feeStructure?: FeeStructure | null;
  academicYear?: number | null;
  academicTermId?: number | null;
  dueDate: string;
  status: 'draft' | 'issued' | 'partial' | 'paid' | 'overdue' | 'cancelled';
  isRecurring: boolean;
  recurringPeriod?: string | null;
  notes?: string | null;
  paid?: number;
  due?: number;
  Payments?: Payment[];
  Installments?: Installment[];
}

export interface Payment {
  id: number;
  invoiceId?: number | null;
  Invoice?: Invoice;
  studentId: number;
  Student?: Student;
  amount: number;
  method: 'cash' | 'card' | 'transfer' | 'cheque' | 'online';
  type: 'payment' | 'refund';
  receiptNo?: string | null;
  reference?: string | null;
  paidAt: string;
  refundReason?: string | null;
  receiver?: { firstName: string; lastName: string } | null;
}

/** One dated part of an invoice's structured payment plan (اقساط). */
export interface Installment {
  id: number;
  invoiceId: number;
  partNo: number;
  amount: number;
  dueDate: string;
  isPaid: boolean;
  paidAt?: string | null;
  paidBy?: number | null;
}

export interface Vendor {
  id: number;
  name: string;
  category?: string | null;
  contactPerson?: string | null;
  phone?: string | null;
  email?: string | null;
  address?: string | null;
  notes?: string | null;
}

export interface Expense {
  id: number;
  title: string;
  category: string;
  amount: number;
  vendorId?: number | null;
  budgetId?: number | null;
  Budget?: Budget;
  Vendor?: Vendor;
  expenseDate: string;
  receiptUrl?: string | null;
  notes?: string | null;
}

export interface Budget {
  id: number;
  title: string;
  category: string;
  year: number;
  amount: number;
  spent?: number;
  remaining?: number;
  overSpent?: boolean;
  notes?: string | null;
}

/* ================= Articles ================= */

export interface ArticleCategory {
  id: number;
  name: string;
  slug?: string | null;
  description?: string | null;
}

export interface ArticleTag {
  id: number;
  name: string;
  slug?: string | null;
}

export interface ArticleBlock {
  type: 'paragraph' | 'heading' | 'quote' | 'image' | 'video' | 'list' | 'callout' | 'table' | 'embed' | 'divider';
  text?: string;
  level?: number;
  items?: string[];
  url?: string;
  caption?: string;
  rows?: string[][];
  tone?: 'info' | 'warning' | 'success';
}

export interface Article {
  id: number;
  title: string;
  slug?: string | null;
  excerpt?: string | null;
  content: ArticleBlock[];
  coverImage?: string | null;
  categoryId?: number | null;
  ArticleCategory?: ArticleCategory;
  authorId?: number | null;
  author?: { id: number; firstName: string; lastName: string };
  status: 'draft' | 'published' | 'scheduled' | 'archived';
  /** Persian label provided by the backend (Constants::ARTICLE_STATUS_LABEL). */
  statusLabel?: string;
  scheduledAt?: string | null;
  publishedAt?: string | null;
  viewCount: number;
  readingTime: number;
  isFeatured: boolean;
  isCommentable: boolean;
  bookmarked?: boolean;
  myReaction?: string | null;
  reactionCounts?: Record<string, number>;
  ArticleTags?: ArticleTag[];
}

export interface ArticleComment {
  id: number;
  articleId: number;
  userId: number;
  content: string;
  isApproved: boolean;
  commenter?: { id: number; firstName: string; lastName: string };
  createdAt: string;
}

/* ================= Gallery ================= */

export interface Album {
  id: number;
  title: string;
  description?: string | null;
  coverMediaId?: number | null;
  cover?: MediaItem | null;
  isPublic: boolean;
  mediaCount?: number;
}

export interface MediaItem {
  id: number;
  albumId?: number | null;
  Album?: Album;
  title?: string | null;
  description?: string | null;
  type: 'image' | 'video' | 'document';
  url: string;
  thumbnailUrl?: string | null;
  mimeType?: string | null;
  sizeBytes: number;
  tags?: string[];
  isPublic: boolean;
  isFavorite?: boolean;
  uploader?: { firstName: string; lastName: string };
  createdAt: string;
}

/* ================= Calendar ================= */

export interface Room {
  id: number;
  name: string;
  location?: string | null;
  capacity: number;
  roomType?: string;
  isActive: boolean;
}

export interface SchoolEvent {
  id: number;
  title: string;
  description?: string | null;
  eventType: 'general' | 'class' | 'exam' | 'meeting' | 'holiday' | 'deadline' | 'assignment';
  startAt: string;
  endAt?: string | null;
  allDay: boolean;
  recurringRule?: string | null;
  color: string;
  location?: string | null;
  roomId?: number | null;
  Room?: Room;
  classId?: number | null;
  Class?: SchoolClass;
  relatedExamId?: number | null;
  relatedAssignmentId?: number | null;
  isPublic: boolean;
}

/* ================= Files ================= */

export interface FileFolder {
  id: number;
  name: string;
  parentId?: number | null;
  isTrashed: boolean;
}

export interface FileItem {
  id: number;
  name: string;
  folderId?: number | null;
  url: string;
  sizeBytes: number;
  mimeType?: string | null;
  version: number;
  isTrashed: boolean;
  isFavorite?: boolean;
  uploadedBy?: number | null;
  fileUploader?: { firstName: string; lastName: string };
  createdAt: string;
  FileShares?: FileShare[];
}

export interface FileShare {
  id: number;
  fileItemId: number;
  sharedWithUserId?: number | null;
  permission: 'view' | 'edit';
  token: string;
  FileItem?: FileItem;
  shareCreator?: { firstName: string; lastName: string };
}

/* ================= Achievements ================= */

export interface AchievementCategory {
  id: number;
  name: string;
  icon?: string;
  color?: string;
}

export interface Achievement {
  id: number;
  studentId?: number | null;
  Student?: Student;
  teacherId?: number | null;
  Teacher?: Teacher;
  categoryId?: number | null;
  AchievementCategory?: AchievementCategory;
  title: string;
  description?: string | null;
  achievementType: 'academic' | 'sports' | 'artistic' | 'scientific' | 'extracurricular';
  level: 'school' | 'district' | 'province' | 'national' | 'international';
  date: string;
  issuer?: string | null;
  attachmentUrl?: string | null;
  isPublic: boolean;
  isVerified: boolean;
}

/* ================= Library ================= */

export interface BookAuthor {
  id: number;
  name: string;
  bio?: string | null;
}

export interface BookCategory {
  id: number;
  name: string;
  description?: string | null;
}

export interface Book {
  id: number;
  title: string;
  isbn?: string | null;
  authorId?: number | null;
  BookAuthor?: BookAuthor;
  categoryId?: number | null;
  BookCategory?: BookCategory;
  publisher?: string | null;
  publishYear?: number | null;
  edition?: string | null;
  language?: string;
  description?: string | null;
  coverUrl?: string | null;
  totalCopies: number;
  availableCopies?: number;
  borrowedCopies?: number;
  shelf?: string | null;
  isDigital: boolean;
  BookCopies?: BookCopy[];
}

export interface BookCopy {
  id: number;
  bookId: number;
  copyCode: string;
  status: 'available' | 'borrowed' | 'reserved' | 'lost' | 'damaged';
  Book?: Book;
  Loans?: (Loan & { Student?: Student })[];
}

export interface Loan {
  id: number;
  copyId: number;
  BookCopy?: BookCopy;
  studentId: number;
  Student?: Student;
  loanDate: string;
  dueDate: string;
  returnDate?: string | null;
  status: 'borrowed' | 'returned' | 'overdue' | 'lost';
  renewedCount: number;
  fineAmount: number;
}

export interface Reservation {
  id: number;
  bookId: number;
  Book?: Book;
  studentId: number;
  Student?: Student;
  status: 'waiting' | 'fulfilled' | 'cancelled' | 'expired';
  reservedAt: string;
}

export interface Fine {
  id: number;
  loanId: number;
  studentId: number;
  Student?: Student;
  Loan?: Loan & { BookCopy?: BookCopy & { Book?: Book } };
  amount: number;
  reason?: string | null;
  isPaid: boolean;
  paidAt?: string | null;
}

/* ================= Transport ================= */

export interface Bus {
  id: number;
  busNumber: string;
  plateNumber?: string | null;
  model?: string | null;
  capacity: number;
  status: 'active' | 'maintenance' | 'retired';
}

export interface Driver {
  id: number;
  name: string;
  licenseNumber?: string | null;
  phone?: string | null;
  emergencyContact?: string | null;
  emergencyPhone?: string | null;
  status: string;
}

export interface TransportRoute {
  id: number;
  name: string;
  description?: string | null;
  busId?: number | null;
  Bus?: Bus;
  driverId?: number | null;
  Driver?: Driver;
  startTime?: string | null;
  endTime?: string | null;
  status: string;
  TransportStops?: TransportStop[];
  assignedStudents?: number;
  capacity?: number | null;
}

export interface TransportStop {
  id: number;
  routeId: number;
  name: string;
  address?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  orderIndex: number;
  time?: string | null;
}

export interface TransportAssignment {
  id: number;
  studentId: number;
  Student?: Student;
  routeId: number;
  TransportRoute?: TransportRoute;
  stopId?: number | null;
  TransportStop?: TransportStop;
  direction: 'morning' | 'evening' | 'both';
  isActive: boolean;
}

export interface MaintenanceRecord {
  id: number;
  busId: number;
  Bus?: Bus;
  date: string;
  type: string;
  cost: number;
  description?: string | null;
  odometer?: number | null;
  nextDueDate?: string | null;
}

export interface FuelLog {
  id: number;
  busId: number;
  Bus?: Bus;
  date: string;
  liters: number;
  cost: number;
  odometer?: number | null;
  station?: string | null;
}

/* ================= Parents ================= */

export interface Appointment {
  id: number;
  parentId: number;
  parent?: { firstName: string; lastName: string };
  studentId: number;
  Student?: Student;
  teacherId?: number | null;
  Teacher?: Teacher;
  dateTime: string;
  durationMinutes: number;
  topic?: string | null;
  notes?: string | null;
  status: 'requested' | 'confirmed' | 'cancelled' | 'completed';
}

export interface ChildSummary {
  id: number;
  studentId: string;
  User?: { firstName: string; lastName: string; avatarUrl?: string | null };
  Class?: SchoolClass;
  academic: { average: number | null; gradesCount: number; attendanceRate: number | null; examsTaken: number };
  finance: { unpaidInvoices: number; dueAmount: number };
  transport: { routeName?: string; direction?: string; stopName?: string; stopTime?: string | null; startTime?: string | null; endTime?: string | null }[];
  achievements: { verifiedCount: number };
  upcomingEvents: SchoolEvent[];
}
