import { apiClient } from './client';
import type { ApiResponse, AttendanceRecord, Grade, PaginatedResponse, Student } from '@/types';

export interface StudentListParams { page?: number; limit?: number; q?: string; grade?: string; classId?: number; status?: string; }

export const studentsApi = {
  list: (params: StudentListParams) => apiClient.get<PaginatedResponse<Student>>('/students', { params }).then((r) => r.data),
  // Dropdown options — the paginated list caps at 100 rows, which is why
  // student pickers (transport, finance, library) never showed everyone.
  options: (params?: { classId?: number }) => apiClient.get<ApiResponse<Student[]>>('/students/options', { params }).then((r) => r.data),
  getById: (id: number) => apiClient.get<ApiResponse<Student>>(`/students/${id}`).then((r) => r.data),
  create: (payload: Partial<Student> & { firstName: string; lastName: string; email: string }) =>
    apiClient.post<ApiResponse<Student>>('/students', payload).then((r) => r.data),
  update: (id: number, payload: Partial<Student>) => apiClient.put<ApiResponse<Student>>(`/students/${id}`, payload).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/students/${id}`),
  grades: (id: number) => apiClient.get(`/students/${id}/grades`).then((r) => r.data),
  // Latest grades for many students in ONE request (studentId => most-recent
  // grades), used to warm the profile modal from the page-level list.
  recentGrades: (studentIds: number[], limit = 6) =>
    apiClient.get<ApiResponse<Record<string, Grade[]>>>('/students/grades/recent', { params: { studentIds: studentIds.join(','), limit } }).then((r) => r.data),
  // Latest attendance for many students in ONE request, same idea as
  // recentGrades — keeps the profile modal request-free.
  recentAttendance: (studentIds: number[], limit = 6) =>
    apiClient.get<ApiResponse<Record<string, AttendanceRecord[]>>>('/students/attendance/recent', { params: { studentIds: studentIds.join(','), limit } }).then((r) => r.data),
  attendance: (id: number) => apiClient.get(`/students/${id}/attendance`).then((r) => r.data),
};
