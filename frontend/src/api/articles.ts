import { apiClient } from './client';
import type { ApiResponse, Article, ArticleCategory, ArticleComment, ArticleTag, PaginatedResponse } from '@/types';

export const articlesApi = {
  categories: () => apiClient.get<ApiResponse<ArticleCategory[]>>('/articles/categories').then((r) => r.data),
  createCategory: (payload: Partial<ArticleCategory>) => apiClient.post('/articles/categories', payload).then((r) => r.data),
  tags: () => apiClient.get<ApiResponse<ArticleTag[]>>('/articles/tags').then((r) => r.data),
  createTag: (payload: { name: string }) => apiClient.post('/articles/tags', payload).then((r) => r.data),

  list: (params: { status?: string; categoryId?: number; tagId?: number; authorId?: number; q?: string; featured?: boolean; sort?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Article>>('/articles', { params }).then((r) => r.data),
  get: (idOrSlug: number | string) => apiClient.get<ApiResponse<Article>>(`/articles/${idOrSlug}`).then((r) => r.data),
  related: (id: number) => apiClient.get<ApiResponse<Article[]>>(`/articles/${id}/related`).then((r) => r.data),
  author: (userId: number) => apiClient.get<ApiResponse<any>>(`/articles/authors/${userId}`).then((r) => r.data),
  react: (articleId: number, reaction: string) => apiClient.post(`/articles/${articleId}/reactions`, { reaction }).then((r) => r.data),
  suggest: (payload: { title?: string; content: any[] }) => apiClient.post<ApiResponse<{ suggestedTitle: string; suggestedTags: string[]; suggestedExcerpt: string }>>('/articles/suggest', payload).then((r) => r.data),
  create: (payload: Partial<Article> & { tagIds?: number[] }) => apiClient.post<ApiResponse<Article>>('/articles', payload).then((r) => r.data),
  update: (id: number, payload: Partial<Article> & { tagIds?: number[] }) => apiClient.put<ApiResponse<Article>>(`/articles/${id}`, payload).then((r) => r.data),
  publish: (id: number) => apiClient.post(`/articles/${id}/publish`).then((r) => r.data),
  archive: (id: number) => apiClient.post(`/articles/${id}/archive`).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/articles/${id}`),
  revisions: (id: number) => apiClient.get<ApiResponse<any[]>>(`/articles/${id}/revisions`).then((r) => r.data),

  comments: (articleId: number) => apiClient.get<ApiResponse<ArticleComment[]>>(`/articles/${articleId}/comments`).then((r) => r.data),
  addComment: (articleId: number, content: string) => apiClient.post(`/articles/${articleId}/comments`, { content }).then((r) => r.data),
  moderateComment: (id: number, isApproved: boolean) => apiClient.put(`/articles/comments/${id}`, { content: 'x', isApproved }).then((r) => r.data),
  deleteComment: (id: number) => apiClient.delete(`/articles/comments/${id}`),
  toggleBookmark: (articleId: number) => apiClient.post(`/articles/${articleId}/bookmark`).then((r) => r.data),
  myBookmarks: () => apiClient.get<ApiResponse<Article[]>>('/articles/bookmarks/mine').then((r) => r.data),
  analytics: () => apiClient.get<ApiResponse<any>>('/articles/analytics').then((r) => r.data),
};
