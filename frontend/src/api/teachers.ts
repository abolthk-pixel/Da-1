import { apiClient } from './client';
import type { ApiResponse, PaginatedResponse, Teacher } from '@/types';

export const teachersApi = {
  list: (params: { page?: number; limit?: number } = {}) =>
    apiClient.get<PaginatedResponse<Teacher>>('/teachers', { params }).then((r) => r.data),
  getById: (id: number) => apiClient.get<ApiResponse<Teacher>>(`/teachers/${id}`).then((r) => r.data),
  create: (payload: Partial<Teacher> & { firstName: string; lastName: string; email: string }) =>
    apiClient.post<ApiResponse<Teacher>>('/teachers', payload).then((r) => r.data),
  update: (id: number, payload: Partial<Teacher>) => apiClient.put<ApiResponse<Teacher>>(`/teachers/${id}`, payload).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/teachers/${id}`),
};
