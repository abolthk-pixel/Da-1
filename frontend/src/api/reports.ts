import { apiClient } from './client';
import type { ApiResponse, PaginatedResponse } from '@/types';

/* ================= Academic ================= */

export interface AcademicSummary {
  classAverages: { classId: number; className: string; average: number | null; gradeCount: number }[];
  subjectAverages: { subjectId: number; subjectName: string; average: number | null; gradeCount: number }[];
  gradeDistribution: { A: number; B: number; C: number; D: number; F: number };
  overall: { totalGrades: number; passing: number; passRate: number | null; passingScore: number; gradingMax: number };
  termId?: number | null;
}

export interface StudentPerformanceRow {
  studentId: number;
  studentCode: string;
  studentName: string;
  className: string | null;
  average: number | null;
  gradeCount: number;
  rank: number | null;
}

export interface ExamResultRow {
  examResultId: number;
  examId: number;
  examTitle: string;
  subjectName: string;
  className: string;
  examType: string;
  examDate: string;
  studentId: number;
  studentCode: string;
  studentName: string;
  marks: number;
  maxMarks: number;
  percentage: number;
  isFinalized: boolean;
  comments: string | null;
}

export interface AttendanceReport {
  summary: { present: number; absent: number; leave: number; total: number };
  students: {
    studentId: number; studentName: string; studentCode: string;
    present: number; absent: number; leave: number; total: number; attendanceRate: number | null;
  }[];
}

export interface AssignmentPerformanceRow {
  assignmentId: number; title: string; subjectName: string; className: string;
  dueDate: string; submitted: number; late: number; onTime: number; graded: number; averageGrade: number | null;
}

/* ================= Finance ================= */

export interface FinanceSummary {
  year: number;
  currency: string;
  currencySymbol: string;
  revenue: number; refunds: number; expenses: number; netCash: number;
  tuitionBilled: number; discounts: number; scholarshipsFixed: number;
  collectedAllTime: number; outstanding: number; outstandingInvoices: number;
  monthlyRevenue: { month: string; value: number }[];
  monthlyExpenses: { month: string; value: number }[];
}

export interface OutstandingBalance {
  studentId: number; studentCode: string; studentName: string; className: string | null;
  openInvoices: number; due: number; overdue: boolean;
}

export interface PaymentRow {
  id: number; receiptNo: string | null; type: 'payment' | 'refund'; amount: number; paidAt: string;
  Student?: { User?: { firstName: string; lastName: string } };
}

/* ================= Library / Transport / Articles / Gallery / Messaging ================= */

export interface LibrarySummary {
  totalBooks: number; totalCopies: number; borrowed: number; available: number;
  overdue: number; returned: number; totalLoans: number;
  finesCollected: number; finesOutstanding: number; activeReservations: number;
  popularBooks: { bookId: number; title: string; loanCount: number }[];
  copiesByStatus: { status: string; n: number }[];
}

export interface TransportSummary {
  busCount: number; activeBuses: number; routeCount: number; drivers: number; stops: number;
  assignedStudents: number; maintenanceCost: number; fuelLiters: number; fuelCost: number;
  buses: { busId: number; busNumber: string; capacity: number; status: string; routes: number; utilization: number }[];
  routes: { routeId: number; name: string; assigned: number }[];
}

export interface ArticlesSummary {
  total: number; published: number; drafts: number; totalViews: number;
  comments: number; bookmarks: number; reactions: number;
  topArticles: { id: number; title: string; viewCount: number; publishedAt: string | null }[];
  authors: { authorId: number; name: string; articleCount: number; totalViews: number }[];
}

export interface GallerySummary {
  albums: number; media: number; images: number; videos: number; documents: number;
  comments: number; favorites: number; totalSizeBytes: number;
  albumsDetail: { albumId: number; title: string; mediaCount: number }[];
  monthlyUploads: { ym: string; n: number }[];
}

export interface MessagingSummary {
  conversations: number; direct: number; group: number; messages: number; members: number;
  topConversations: { conversationId: number; type: string; messageCount: number }[];
}

export interface ReportFilters {
  classId?: number;
  subjectId?: number;
  termId?: number;
  examId?: number;
  from?: string;
  to?: string;
  year?: number;
  method?: string;
  type?: string;
  page?: number;
  limit?: number;
  sort?: string;
  order?: 'asc' | 'desc';
}

export const reportsApi = {
  academicSummary: (params: ReportFilters = {}) => apiClient.get<ApiResponse<AcademicSummary>>('/reports/academic/summary', { params }).then((r) => r.data),
  studentPerformance: (params: ReportFilters = {}) => apiClient.get<PaginatedResponse<StudentPerformanceRow>>('/reports/academic/student-performance', { params }).then((r) => r.data),
  examResults: (params: ReportFilters = {}) => apiClient.get<ApiResponse<ExamResultRow[]>>('/reports/academic/exam-results', { params }).then((r) => r.data),
  attendance: (params: ReportFilters = {}) => apiClient.get<ApiResponse<AttendanceReport>>('/reports/academic/attendance', { params }).then((r) => r.data),
  assignmentPerformance: (params: ReportFilters = {}) => apiClient.get<ApiResponse<AssignmentPerformanceRow[]>>('/reports/academic/assignments', { params }).then((r) => r.data),

  financeSummary: (params: ReportFilters = {}) => apiClient.get<ApiResponse<FinanceSummary>>('/reports/finance/summary', { params }).then((r) => r.data),
  financePayments: (params: ReportFilters = {}) => apiClient.get<PaginatedResponse<PaymentRow>>('/reports/finance/payments', { params }).then((r) => r.data),
  financeOutstanding: (params: ReportFilters = {}) => apiClient.get<ApiResponse<OutstandingBalance[]>>('/reports/finance/outstanding', { params }).then((r) => r.data),

  librarySummary: () => apiClient.get<ApiResponse<LibrarySummary>>('/reports/library/summary').then((r) => r.data),
  transportSummary: () => apiClient.get<ApiResponse<TransportSummary>>('/reports/transport/summary').then((r) => r.data),
  articlesSummary: () => apiClient.get<ApiResponse<ArticlesSummary>>('/reports/articles/summary').then((r) => r.data),
  gallerySummary: () => apiClient.get<ApiResponse<GallerySummary>>('/reports/gallery/summary').then((r) => r.data),
  messagingSummary: () => apiClient.get<ApiResponse<MessagingSummary>>('/reports/messaging/summary').then((r) => r.data),

  /** Downloads a real CSV file (blob response) with the auth token attached. */
  exportCsv: async (type: 'students' | 'grades' | 'attendance') => {
    const res = await apiClient.get('/reports/export', { params: { type }, responseType: 'blob' });
    const url = URL.createObjectURL(res.data as Blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${type}-export.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  },
};
