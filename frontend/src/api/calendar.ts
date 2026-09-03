import { apiClient } from './client';
import type { ApiResponse, Room, SchoolEvent } from '@/types';

export const calendarApi = {
  rooms: () => apiClient.get<ApiResponse<Room[]>>('/calendar/rooms').then((r) => r.data),
  createRoom: (payload: Partial<Room>) => apiClient.post('/calendar/rooms', payload).then((r) => r.data),
  updateRoom: (id: number, payload: Partial<Room>) => apiClient.put(`/calendar/rooms/${id}`, payload).then((r) => r.data),
  deleteRoom: (id: number) => apiClient.delete(`/calendar/rooms/${id}`),

  events: (params: { start?: string; end?: string; eventType?: string; classId?: number }) =>
    apiClient.get<ApiResponse<SchoolEvent[]>>('/calendar', { params }).then((r) => r.data),
  event: (id: number) => apiClient.get<ApiResponse<SchoolEvent>>(`/calendar/${id}`).then((r) => r.data),
  createEvent: (payload: Partial<SchoolEvent>) => apiClient.post('/calendar', payload).then((r) => r.data),
  updateEvent: (id: number, payload: Partial<SchoolEvent>) => apiClient.put(`/calendar/${id}`, payload).then((r) => r.data),
  deleteEvent: (id: number) => apiClient.delete(`/calendar/${id}`),
};
