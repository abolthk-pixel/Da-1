import { apiClient } from './client';
import type { ApiResponse, Grade, AttendanceRecord, Student } from '@/types';

export const meApi = {
  grades: () => apiClient.get<ApiResponse<Grade[]>>('/me/grades').then((r) => r.data),
  attendance: () => apiClient.get<ApiResponse<{ records: AttendanceRecord[]; rate: number }>>('/me/attendance').then((r) => r.data),
  children: () => apiClient.get<ApiResponse<Student[]>>('/me/children').then((r) => r.data),
};
