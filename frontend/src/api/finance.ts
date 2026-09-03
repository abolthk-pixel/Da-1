import { apiClient } from './client';
import type { ApiResponse, Budget, Expense, FeeStructure, Installment, Invoice, Payment, PaginatedResponse, Scholarship, Vendor } from '@/types';

export const financeApi = {
  dashboard: () => apiClient.get<ApiResponse<{ collected: number; outstanding: number; overdueCount: number; invoiceCount: number; expenseTotal: number; netCash: number; monthlyInvoices: number }>>('/finance/dashboard').then((r) => r.data),
  reports: (year?: number) =>
    apiClient.get<ApiResponse<{ year: number; months: { month: string; revenue: number; refunds: number; expenses: number; net: number }[]; expenseByCategory: { category: string; total: number }[] }>>('/finance/reports', { params: { year } }).then((r) => r.data),

  feeStructures: () => apiClient.get<ApiResponse<FeeStructure[]>>('/finance/fee-structures').then((r) => r.data),
  createFeeStructure: (payload: Partial<FeeStructure>) => apiClient.post('/finance/fee-structures', payload).then((r) => r.data),
  updateFeeStructure: (id: number, payload: Partial<FeeStructure>) => apiClient.put(`/finance/fee-structures/${id}`, payload).then((r) => r.data),
  deleteFeeStructure: (id: number) => apiClient.delete(`/finance/fee-structures/${id}`),
  generateInvoices: (feeStructureId: number, payload: { dueDate: string; academicYear?: number }) =>
    apiClient.post(`/finance/fee-structures/${feeStructureId}/generate-invoices`, payload).then((r) => r.data),
  generateInvoiceForStudent: (feeStructureId: number, payload: { studentId: number; dueDate: string; academicYear?: number }) =>
    apiClient.post(`/finance/fee-structures/${feeStructureId}/generate-invoice`, payload).then((r) => r.data),

  scholarships: () => apiClient.get<ApiResponse<Scholarship[]>>('/finance/scholarships').then((r) => r.data),
  createScholarship: (payload: Partial<Scholarship>) => apiClient.post('/finance/scholarships', payload).then((r) => r.data),
  updateScholarship: (id: number, payload: Partial<Scholarship>) => apiClient.put(`/finance/scholarships/${id}`, payload).then((r) => r.data),
  deleteScholarship: (id: number) => apiClient.delete(`/finance/scholarships/${id}`),

  invoices: (params: { status?: string; studentId?: number; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Invoice>>('/finance/invoices', { params }).then((r) => r.data),
  invoice: (id: number) => apiClient.get<ApiResponse<Invoice>>(`/finance/invoices/${id}`).then((r) => r.data),
  createInvoice: (payload: Partial<Invoice>) => apiClient.post('/finance/invoices', payload).then((r) => r.data),
  updateInvoice: (id: number, payload: Partial<Invoice>) => apiClient.put(`/finance/invoices/${id}`, payload).then((r) => r.data),
  issueInvoice: (id: number) => apiClient.post(`/finance/invoices/${id}/issue`).then((r) => r.data),
  cancelInvoice: (id: number) => apiClient.post(`/finance/invoices/${id}/cancel`).then((r) => r.data),
  deleteInvoice: (id: number) => apiClient.delete(`/finance/invoices/${id}`),

  payments: (params: { studentId?: number; type?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Payment>>('/finance/payments', { params }).then((r) => r.data),
  ledger: (studentId: number) => apiClient.get<ApiResponse<{ invoices: Invoice[]; payments: Payment[] }>>('/finance/ledger', { params: { studentId } }).then((r) => r.data),
  recordPayment: (payload: { invoiceId: number; amount: number; method: string; reference?: string; paidAt?: string }) =>
    apiClient.post('/finance/payments', payload).then((r) => r.data),
  recordRefund: (payload: { invoiceId: number; amount: number; method: string; reason?: string }) =>
    apiClient.post('/finance/refunds', payload).then((r) => r.data),

  installments: (invoiceId: number) => apiClient.get<ApiResponse<Installment[]>>(`/finance/invoices/${invoiceId}/installments`).then((r) => r.data),
  createInstallmentPlan: (invoiceId: number, payload: { parts: { amount: number; dueDate: string }[] }) =>
    apiClient.post(`/finance/invoices/${invoiceId}/installments`, payload).then((r) => r.data),
  payInstallment: (id: number, payload: { method: string; reference?: string }) =>
    apiClient.post(`/finance/installments/${id}/pay`, payload).then((r) => r.data),

  vendors: () => apiClient.get<ApiResponse<Vendor[]>>('/finance/vendors').then((r) => r.data),
  createVendor: (payload: Partial<Vendor>) => apiClient.post('/finance/vendors', payload).then((r) => r.data),
  updateVendor: (id: number, payload: Partial<Vendor>) => apiClient.put(`/finance/vendors/${id}`, payload).then((r) => r.data),
  deleteVendor: (id: number) => apiClient.delete(`/finance/vendors/${id}`),

  expenses: (params: { category?: string; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<Expense>>('/finance/expenses', { params }).then((r) => r.data),
  createExpense: (payload: Partial<Expense>) => apiClient.post('/finance/expenses', payload).then((r) => r.data),
  updateExpense: (id: number, payload: Partial<Expense>) => apiClient.put(`/finance/expenses/${id}`, payload).then((r) => r.data),
  deleteExpense: (id: number) => apiClient.delete(`/finance/expenses/${id}`),

  budgets: () => apiClient.get<ApiResponse<Budget[]>>('/finance/budgets').then((r) => r.data),
  budgetReport: (year?: number) =>
    apiClient.get<ApiResponse<{ year: number; monthly: { month: string; spent: number }[]; byBudget: (Budget & { percent: number; monthly: { month: string; spent: number }[] })[]; totals: { amount: number; spent: number; remaining: number; percent: number } }>>('/finance/budgets/report', { params: { year } }).then((r) => r.data),
  createBudget: (payload: Partial<Budget>) => apiClient.post('/finance/budgets', payload).then((r) => r.data),
  updateBudget: (id: number, payload: Partial<Budget>) => apiClient.put(`/finance/budgets/${id}`, payload).then((r) => r.data),
  deleteBudget: (id: number) => apiClient.delete(`/finance/budgets/${id}`),
};
