import { apiClient } from './client';
import type { ApiResponse, ClassTeacherAssignment, SchoolClass, Student } from '@/types';

export const classesApi = {
  list: () => apiClient.get<ApiResponse<SchoolClass[]>>('/classes').then((r) => r.data),
  getById: (id: number) => apiClient.get<ApiResponse<SchoolClass>>(`/classes/${id}`).then((r) => r.data),
  students: (id: number) => apiClient.get<ApiResponse<Student[]>>(`/classes/${id}/students`).then((r) => r.data),
  create: (payload: Partial<SchoolClass>) => apiClient.post<ApiResponse<SchoolClass>>('/classes', payload).then((r) => r.data),
  update: (id: number, payload: Partial<SchoolClass>) => apiClient.put<ApiResponse<SchoolClass>>(`/classes/${id}`, payload).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/classes/${id}`),

  /* Class ↔ Teacher assignments (multiple teachers per class with roles) */
  classTeachers: (id: number) => apiClient.get<ApiResponse<ClassTeacherAssignment[]>>(`/classes/${id}/teachers`).then((r) => r.data),
  addClassTeacher: (id: number, payload: Partial<ClassTeacherAssignment>) =>
    apiClient.post<ApiResponse<ClassTeacherAssignment>>(`/classes/${id}/teachers`, payload).then((r) => r.data),
  updateClassTeacher: (assignmentId: number, payload: Partial<ClassTeacherAssignment>) =>
    apiClient.put<ApiResponse<ClassTeacherAssignment>>(`/classes/teachers/${assignmentId}`, payload).then((r) => r.data),
  removeClassTeacher: (assignmentId: number) => apiClient.delete(`/classes/teachers/${assignmentId}`).then((r) => r.data),
};
