import { apiClient } from './client';
import type { ApiResponse, Grade } from '@/types';

export const gradesApi = {
  list: (params: { classId?: number; subjectId?: number; studentId?: number }) =>
    apiClient.get<ApiResponse<Grade[]>>('/grades', { params }).then((r) => r.data),
  bulkEntry: (payload: { classId: number; subjectId: number; assessmentType: string; basis?: string | null; entries: { studentId: number; marks: number; maxMarks?: number; basis?: string | null }[] }) =>
    apiClient.post('/grades/bulk-entry', payload).then((r) => r.data),
  update: (id: number, payload: Partial<Grade>) => apiClient.put(`/grades/${id}`, payload).then((r) => r.data),
};
