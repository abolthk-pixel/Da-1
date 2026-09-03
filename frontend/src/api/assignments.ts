import { apiClient } from './client';
import type { ApiResponse, Assignment } from '@/types';

export const assignmentsApi = {
  list: (params: { classId?: number; subjectId?: number } = {}) =>
    apiClient.get<ApiResponse<Assignment[]>>('/assignments', { params }).then((r) => r.data),
  create: (payload: Partial<Assignment>) => apiClient.post<ApiResponse<Assignment>>('/assignments', payload).then((r) => r.data),
  remove: (id: number) => apiClient.delete(`/assignments/${id}`),
  submissions: (id: number) => apiClient.get(`/assignments/${id}/submissions`).then((r) => r.data),
  submit: (id: number, payload: { fileUrl?: string }) => apiClient.post(`/assignments/${id}/submit`, payload).then((r) => r.data),
  // Note: the backend route is PUT /assignments/:id/grade, but the controller
  // actually reads the submission to grade from the request BODY
  // (submissionId), not the URL param — so :id here is the assignment id
  // for URL clarity only; submissionId in the body is what actually matters.
  gradeSubmission: (assignmentId: number, submissionId: number, payload: { grade: number; basis?: string | null; feedback?: string }) =>
    apiClient.put(`/assignments/${assignmentId}/grade`, { submissionId, ...payload }).then((r) => r.data),
};
