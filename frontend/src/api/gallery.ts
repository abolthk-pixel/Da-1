import { apiClient } from './client';
import type { Album, ApiResponse, MediaItem, PaginatedResponse } from '@/types';

export const galleryApi = {
  albums: () => apiClient.get<ApiResponse<Album[]>>('/gallery/albums').then((r) => r.data),
  album: (id: number) => apiClient.get<ApiResponse<Album>>(`/gallery/albums/${id}`).then((r) => r.data),
  createAlbum: (payload: Partial<Album>) => apiClient.post('/gallery/albums', payload).then((r) => r.data),
  updateAlbum: (id: number, payload: Partial<Album>) => apiClient.put(`/gallery/albums/${id}`, payload).then((r) => r.data),
  deleteAlbum: (id: number) => apiClient.delete(`/gallery/albums/${id}`),

  media: (params: { albumId?: number; type?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<MediaItem>>('/gallery/media', { params }).then((r) => r.data),
  getMedia: (id: number) => apiClient.get<ApiResponse<MediaItem>>(`/gallery/media/${id}`).then((r) => r.data),
  upload: (files: File[], albumId?: number) => {
    const form = new FormData();
    files.forEach((f) => form.append('files', f));
    if (albumId) form.append('albumId', String(albumId));
    return apiClient.post('/gallery/media/upload', form, { headers: { 'Content-Type': 'multipart/form-data' } }).then((r) => r.data);
  },
  updateMedia: (id: number, payload: Partial<MediaItem>) => apiClient.put(`/gallery/media/${id}`, payload).then((r) => r.data),
  deleteMedia: (id: number) => apiClient.delete(`/gallery/media/${id}`),
  toggleFavorite: (id: number) => apiClient.post(`/gallery/media/${id}/favorite`).then((r) => r.data),
  myFavorites: () => apiClient.get<ApiResponse<MediaItem[]>>('/gallery/media/favorites/mine').then((r) => r.data),
  comments: (mediaId: number) => apiClient.get<ApiResponse<any[]>>(`/gallery/media/${mediaId}/comments`).then((r) => r.data),
  addComment: (mediaId: number, content: string) => apiClient.post(`/gallery/media/${mediaId}/comments`, { content }).then((r) => r.data),
  stats: () => apiClient.get<ApiResponse<{ albums: number; items: number; favorites: number; storageBytes: number }>>('/gallery/stats').then((r) => r.data),
};
