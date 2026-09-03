import { apiClient } from './client';
import type { ApiResponse, Book, BookAuthor, BookCategory, BookCopy, Fine, Loan, PaginatedResponse, Reservation, Student } from '@/types';

export const libraryApi = {
  dashboard: () => apiClient.get<ApiResponse<{ books: number; copies: number; borrowed: number; overdue: number; members: number; reservations: number }>>('/library/dashboard').then((r) => r.data),
  reports: () => apiClient.get<ApiResponse<{ categories: { category: string; count: number }[]; topBooks: { title: string; times: number }[]; finesCollected: number; overdueCount: number }>>('/library/reports').then((r) => r.data),
  members: (params: { q?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Student & { activeLoans: number; unpaidFines: number }>>('/library/members', { params }).then((r) => r.data),
  refreshOverdue: () => apiClient.post('/library/refresh-overdue').then((r) => r.data),
  recommendations: () => apiClient.get<ApiResponse<Book[]>>('/library/recommendations').then((r) => r.data),

  authors: () => apiClient.get<ApiResponse<BookAuthor[]>>('/library/authors').then((r) => r.data),
  createAuthor: (payload: Partial<BookAuthor>) => apiClient.post('/library/authors', payload).then((r) => r.data),
  updateAuthor: (id: number, payload: Partial<BookAuthor>) => apiClient.put(`/library/authors/${id}`, payload).then((r) => r.data),
  removeAuthor: (id: number) => apiClient.delete(`/library/authors/${id}`),
  categories: () => apiClient.get<ApiResponse<BookCategory[]>>('/library/categories').then((r) => r.data),
  createCategory: (payload: Partial<BookCategory>) => apiClient.post('/library/categories', payload).then((r) => r.data),
  updateCategory: (id: number, payload: Partial<BookCategory>) => apiClient.put(`/library/categories/${id}`, payload).then((r) => r.data),
  removeCategory: (id: number) => apiClient.delete(`/library/categories/${id}`),

  books: (params: { q?: string; categoryId?: number; authorId?: number; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Book>>('/library/books', { params }).then((r) => r.data),
  book: (id: number) => apiClient.get<ApiResponse<Book>>(`/library/books/${id}`).then((r) => r.data),
  createBook: (payload: Partial<Book>) => apiClient.post('/library/books', payload).then((r) => r.data),
  updateBook: (id: number, payload: Partial<Book>) => apiClient.put(`/library/books/${id}`, payload).then((r) => r.data),
  removeBook: (id: number) => apiClient.delete(`/library/books/${id}`),
  copies: (bookId: number) => apiClient.get<ApiResponse<BookCopy[]>>(`/library/books/${bookId}/copies`).then((r) => r.data),
  addCopy: (bookId: number, payload: Partial<BookCopy>) => apiClient.post(`/library/books/${bookId}/copies`, payload).then((r) => r.data),
  updateCopy: (copyId: number, payload: Partial<BookCopy>) => apiClient.put(`/library/copies/${copyId}`, payload).then((r) => r.data),

  loans: (params: { status?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Loan>>('/library/loans', { params }).then((r) => r.data),
  borrow: (payload: { copyId: number; studentId: number; dueDate: string }) => apiClient.post('/library/loans', payload).then((r) => r.data),
  returnBook: (id: number) => apiClient.post(`/library/loans/${id}/return`).then((r) => r.data),
  renew: (id: number) => apiClient.post(`/library/loans/${id}/renew`).then((r) => r.data),

  reservations: () => apiClient.get<ApiResponse<Reservation[]>>('/library/reservations').then((r) => r.data),
  reserve: (payload: { bookId: number; studentId: number }) => apiClient.post('/library/reservations', payload).then((r) => r.data),
  cancelReservation: (id: number) => apiClient.post(`/library/reservations/${id}/cancel`).then((r) => r.data),

  fines: () => apiClient.get<ApiResponse<Fine[]>>('/library/fines').then((r) => r.data),
  markFinePaid: (id: number) => apiClient.post(`/library/fines/${id}/paid`).then((r) => r.data),
};
