import { apiClient } from './client';
import type { ApiResponse, Subject } from '@/types';

export const subjectsApi = {
  list: () => apiClient.get<ApiResponse<Subject[]>>('/subjects').then((r) => r.data),
  create: (payload: Partial<Subject>) => apiClient.post<ApiResponse<Subject>>('/subjects', payload).then((r) => r.data),
  update: (id: number, payload: Partial<Subject>) => apiClient.put<ApiResponse<Subject>>(`/subjects/${id}`, payload).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/subjects/${id}`),
};
