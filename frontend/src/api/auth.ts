import { apiClient } from './client';
import type { ApiResponse, User } from '@/types';

export interface LoginPayload { email: string; password: string; }
export interface LoginResponseData { user: User; accessToken: string; refreshToken: string; }

export const authApi = {
  login: (payload: LoginPayload) => apiClient.post<ApiResponse<LoginResponseData>>('/auth/login', payload).then((r) => r.data),
  logout: () => apiClient.post('/auth/logout'),
  me: () => apiClient.get<ApiResponse<User>>('/auth/me').then((r) => r.data),
};
