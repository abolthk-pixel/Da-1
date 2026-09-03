import { apiClient } from './client';
import type { ApiResponse, AttendanceRecord } from '@/types';

export const attendanceApi = {
  list: (params: { classId?: number; date?: string }) =>
    apiClient.get<ApiResponse<AttendanceRecord[]>>('/attendance', { params }).then((r) => r.data),
  mark: (payload: { classId: number; attendanceDate: string; entries: { studentId: number; status: string }[] }) =>
    apiClient.post('/attendance/mark', payload).then((r) => r.data),
  classReport: (classId: number) => apiClient.get(`/attendance/class/${classId}/report`).then((r) => r.data),
};
