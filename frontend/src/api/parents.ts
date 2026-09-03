import { apiClient } from './client';
import type { ApiResponse, Appointment, ChildSummary } from '@/types';
import type { MessengerConversation } from './messenger';

export const parentsApi = {
  mySummary: () => apiClient.get<ApiResponse<ChildSummary[]>>('/parents/summary').then((r) => r.data),
  myOwnSummary: () => apiClient.get<ApiResponse<ChildSummary>>('/parents/my').then((r) => r.data),
  childSummary: (studentId: number) => apiClient.get<ApiResponse<ChildSummary>>(`/parents/children/${studentId}/summary`).then((r) => r.data),
  childConversations: (studentId: number) =>
    apiClient.get<ApiResponse<(MessengerConversation & { messages: any[] })[]>>(`/parents/children/${studentId}/conversations`).then((r) => r.data),

  appointments: () => apiClient.get<ApiResponse<Appointment[]>>('/parents/appointments').then((r) => r.data),
  createAppointment: (payload: Partial<Appointment>) => apiClient.post('/parents/appointments', payload).then((r) => r.data),
  updateAppointment: (id: number, payload: { status: string }) => apiClient.put(`/parents/appointments/${id}`, payload).then((r) => r.data),
  deleteAppointment: (id: number) => apiClient.delete(`/parents/appointments/${id}`),
};
