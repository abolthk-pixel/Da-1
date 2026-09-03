import { apiClient } from './client';
import type { ApiResponse, AcademicTerm, ClassReport, Exam, ExamResult, PaginatedResponse, RankingEntry, ReportCard } from '@/types';

export const academicApi = {
  /* terms */
  terms: () => apiClient.get<ApiResponse<AcademicTerm[]>>('/academic/terms').then((r) => r.data),
  createTerm: (payload: Partial<AcademicTerm>) => apiClient.post<ApiResponse<AcademicTerm>>('/academic/terms', payload).then((r) => r.data),
  updateTerm: (id: number, payload: Partial<AcademicTerm>) => apiClient.put<ApiResponse<AcademicTerm>>(`/academic/terms/${id}`, payload).then((r) => r.data),
  deleteTerm: (id: number) => apiClient.delete(`/academic/terms/${id}`),
  activateTerm: (id: number) => apiClient.post<ApiResponse<AcademicTerm>>(`/academic/terms/${id}/activate`).then((r) => r.data),

  /* exams */
  exams: (params: { termId?: number; classId?: number; subjectId?: number; status?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Exam>>('/academic/exams', { params }).then((r) => r.data),
  exam: (id: number) => apiClient.get<ApiResponse<Exam>>(`/academic/exams/${id}`).then((r) => r.data),
  createExam: (payload: Partial<Exam>) => apiClient.post<ApiResponse<Exam>>('/academic/exams', payload).then((r) => r.data),
  updateExam: (id: number, payload: Partial<Exam>) => apiClient.put<ApiResponse<Exam>>(`/academic/exams/${id}`, payload).then((r) => r.data),
  deleteExam: (id: number) => apiClient.delete(`/academic/exams/${id}`),
  publishExam: (id: number) => apiClient.post<ApiResponse<Exam>>(`/academic/exams/${id}/publish`).then((r) => r.data),
  finalizeExam: (id: number) => apiClient.post<ApiResponse<Exam>>(`/academic/exams/${id}/finalize`).then((r) => r.data),

  /* results */
  examResults: (examId: number) => apiClient.get<ApiResponse<ExamResult[]>>(`/academic/exams/${examId}/results`).then((r) => r.data),
  bulkResults: (payload: { examId: number; entries: { studentId: number; marks: number; maxMarks?: number; comments?: string; basis?: string | null }[] }) =>
    apiClient.post<ApiResponse<ExamResult[]>>('/academic/exam-results/bulk', payload).then((r) => r.data),
  updateResult: (id: number, payload: { marks: number; maxMarks?: number; comments?: string; reason?: string }) =>
    apiClient.put<ApiResponse<ExamResult>>(`/academic/exam-results/${id}`, payload).then((r) => r.data),
  corrections: (examId: number) => apiClient.get<ApiResponse<any[]>>(`/academic/exams/${examId}/corrections`).then((r) => r.data),

  /* report cards, rankings, analytics */
  reportCard: (studentId: number, termId?: number) =>
    apiClient.get<ApiResponse<ReportCard>>(`/academic/report-cards/${studentId}`, { params: { termId } }).then((r) => r.data),
  // Class-wide report card: every student of the class + per-subject rows.
  classReport: (params: { classId: number; termId?: number }) =>
    apiClient.get<ApiResponse<ClassReport>>('/academic/report-cards/class', { params }).then((r) => r.data),
  rankings: (params: { classId: number; termId?: number }) =>
    apiClient.get<ApiResponse<RankingEntry[]>>('/academic/rankings', { params }).then((r) => r.data),
  analytics: (classId: number) =>
    apiClient.get<ApiResponse<{ perSubject: { subjectId: number; subjectName: string; average: number; count: number; distribution: Record<string, number> }[]; trends: { termId: number; termName: string; average: number; count: number }[] }>>('/academic/analytics', { params: { classId } }).then((r) => r.data),
};
