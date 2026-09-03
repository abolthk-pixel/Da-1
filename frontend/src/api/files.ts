import { apiClient } from './client';
import type { ApiResponse, FileFolder, FileItem, FileShare, PaginatedResponse } from '@/types';

export const filesApi = {
  folders: (params: { parentId?: number; root?: boolean }) =>
    apiClient.get<ApiResponse<FileFolder[]>>('/files/folders', { params }).then((r) => r.data),
  createFolder: (payload: { name: string; parentId?: number | null }) => apiClient.post('/files/folders', payload).then((r) => r.data),
  renameFolder: (id: number, payload: { name: string }) => apiClient.put(`/files/folders/${id}`, payload).then((r) => r.data),
  trashFolder: (id: number) => apiClient.post(`/files/folders/${id}/trash`).then((r) => r.data),
  restoreFolder: (id: number) => apiClient.post(`/files/folders/${id}/restore`).then((r) => r.data),

  files: (params: { folderId?: number; root?: boolean; trash?: boolean; favorites?: boolean; sort?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<FileItem>>('/files', { params }).then((r) => r.data),
  upload: (files: File[], folderId?: number) => {
    const form = new FormData();
    files.forEach((f) => form.append('files', f));
    if (folderId) form.append('folderId', String(folderId));
    return apiClient.post('/files/upload', form, { headers: { 'Content-Type': 'multipart/form-data' } }).then((r) => r.data);
  },
  rename: (id: number, payload: { name?: string; folderId?: number | null }) =>
    apiClient.put(`/files/${id}`, payload).then((r) => r.data),
  newVersion: (id: number, file: File) => {
    const form = new FormData();
    form.append('file', file);
    return apiClient.post(`/files/${id}/version`, form, { headers: { 'Content-Type': 'multipart/form-data' } }).then((r) => r.data);
  },
  move: (id: number, folderId?: number | null) => apiClient.post(`/files/${id}/move`, { folderId: folderId ?? null }).then((r) => r.data),
  copy: (id: number, folderId?: number | null) => apiClient.post(`/files/${id}/copy`, { folderId: folderId ?? null }).then((r) => r.data),
  favorite: (id: number) => apiClient.post(`/files/${id}/favorite`).then((r) => r.data),
  trash: (id: number) => apiClient.post(`/files/${id}/trash`).then((r) => r.data),
  restore: (id: number) => apiClient.post(`/files/${id}/restore`).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/files/${id}`),

  shares: () => apiClient.get<ApiResponse<FileShare[]>>('/files/shares').then((r) => r.data),
  createShare: (fileId: number, payload: { sharedWithUserId?: number | null; permission?: string }) =>
    apiClient.post(`/files/${fileId}/shares`, payload).then((r) => r.data),
  revokeShare: (id: number) => apiClient.delete(`/files/shares/${id}`),
  search: (q: string) => apiClient.get<ApiResponse<{ files: FileItem[]; folders: FileFolder[] }>>('/files/search', { params: { q } }).then((r) => r.data),
  storage: () => apiClient.get<ApiResponse<{ totalFiles: number; totalSize: number; trashedFiles: number; sharedFiles: number; totalFolders: number }>>('/files/storage').then((r) => r.data),
};
