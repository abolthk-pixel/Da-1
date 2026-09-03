import { apiClient } from './client';
import type { Achievement, AchievementCategory, ApiResponse, PaginatedResponse } from '@/types';

export const achievementsApi = {
  categories: () => apiClient.get<ApiResponse<AchievementCategory[]>>('/achievements/categories').then((r) => r.data),
  createCategory: (payload: Partial<AchievementCategory>) => apiClient.post('/achievements/categories', payload).then((r) => r.data),

  list: (params: { studentId?: number; teacherId?: number; categoryId?: number; type?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Achievement>>('/achievements', { params }).then((r) => r.data),
  create: (payload: Partial<Achievement>) => apiClient.post('/achievements', payload).then((r) => r.data),
  update: (id: number, payload: Partial<Achievement>) => apiClient.put(`/achievements/${id}`, payload).then((r) => r.data),
  verify: (id: number, isVerified: boolean) => apiClient.post(`/achievements/${id}/verify`, { isVerified }).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/achievements/${id}`),
  timeline: (studentId: number) => apiClient.get<ApiResponse<Achievement[]>>(`/achievements/students/${studentId}/timeline`).then((r) => r.data),
  rankings: () => apiClient.get<ApiResponse<{ rank: number; studentId: number; studentName: string; count: number }[]>>('/achievements/rankings').then((r) => r.data),
};
