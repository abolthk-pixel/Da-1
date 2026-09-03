import { apiClient } from './client';
import type { ApiResponse, Announcement } from '@/types';

export const communicationsApi = {
  announcements: () => apiClient.get<ApiResponse<Announcement[]>>('/communications/announcements').then((r) => r.data),
  createAnnouncement: (payload: Partial<Announcement>) =>
    apiClient.post<ApiResponse<Announcement>>('/communications/announcements', payload).then((r) => r.data),
  updateAnnouncement: (id: number, payload: Partial<Announcement>) =>
    apiClient.put<ApiResponse<Announcement>>(`/communications/announcements/${id}`, payload).then((r) => r.data),
  removeAnnouncement: (id: number) => apiClient.delete(`/communications/announcements/${id}`),
  messages: (folder: 'inbox' | 'sent' = 'inbox') =>
    apiClient.get('/communications/messages', { params: { folder } }).then((r) => r.data),
  sendMessage: (payload: { recipientId: number; subject?: string; content: string }) =>
    apiClient.post('/communications/messages', payload).then((r) => r.data),
  notifications: () => apiClient.get('/communications/notifications').then((r) => r.data),
  markNotificationRead: (id: number) => apiClient.put(`/communications/notifications/${id}/read`).then((r) => r.data),
  searchRecipients: (q: string = '') =>
    apiClient.get<ApiResponse<{ id: number; firstName: string; lastName: string; role: string }[]>>('/communications/recipients', { params: { q } }).then((r) => r.data),
};
