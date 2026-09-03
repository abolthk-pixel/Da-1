import { apiClient } from './client';
import type { ApiResponse } from '@/types';

export interface SchoolSettings {
  id: number;
  schoolName: string;
  schoolCode: string;
  contactEmail: string;
  contactPhone: string;
  address: string;
  logoUrl: string;
  currentAcademicYear: number | null;
  gradingMax: number;
  passingScore: number;
  currency: string;
  currencySymbol: string;
  defaultTheme: 'light' | 'dark';
}

/** Non-sensitive school identity + formatting, available to every role. */
export interface SchoolBranding {
  schoolName: string;
  logoUrl: string;
  contactEmail: string;
  contactPhone: string;
  address: string;
  currentAcademicYear: number;
  currency: string;
  currencySymbol: string;
  gradingMax: number;
  passingScore: number;
  defaultTheme: 'light' | 'dark';
}

/**
 * Every Persian status/type label map from GET /settings/labels — the one
 * lookup new pages fetch instead of copying label maps. Display rows already
 * carry serialized *Label fields; these groups serve filters, dropdown
 * options and per-key summaries.
 */
export interface LabelMaps {
  /** assessment type (quiz/midterm/…) → Persian name */
  assessmentTypes: Record<string, string>;
  /** assessment type → default «مبنای ارزیابی» Persian reason */
  assessmentBasis: Record<string, string>;
  /** predefined «مبنای ارزیابی» reasons (dropdown options, incl. «سایر») */
  gradeBasis: string[];
  /** exam type (midterm/final/…) → Persian name */
  examTypes: Record<string, string>;
  /** exam status (draft/published/…) → Persian name */
  examStatuses: Record<string, string>;
  /** article status (draft/published/…) → Persian name */
  articleStatuses: Record<string, string>;
  /** student status (active/inactive/…) → Persian name */
  studentStatuses: Record<string, string>;
  /** attendance status (present/absent/…) → Persian name */
  attendanceStatuses: Record<string, string>;
  /** class↔teacher roles («معلم اصلی»…) — the option values ARE the labels */
  classTeacherRoles: string[];
  /** assignment submission status (submitted/late/…) → Persian name */
  submissionStatuses: Record<string, string>;
  /** invoice status (draft/issued/partial/…) → Persian name */
  invoiceStatuses: Record<string, string>;
  /** payment method (cash/card/…) → Persian name */
  paymentMethods: Record<string, string>;
  /** payment type (payment/refund) → Persian name */
  paymentTypes: Record<string, string>;
  /** calendar event type (general/class/exam/…) → Persian name */
  calendarEventTypes: Record<string, string>;
  /** achievement type (academic/sports/…) → Persian name */
  achievementTypes: Record<string, string>;
  /** achievement level (school/district/…) → Persian name */
  achievementLevels: Record<string, string>;
  /** appointment status (requested/confirmed/…) → Persian name */
  appointmentStatuses: Record<string, string>;
}

export const settingsApi = {
  get: () => apiClient.get<ApiResponse<SchoolSettings>>('/settings').then((r) => r.data),
  update: (payload: Partial<SchoolSettings>) => apiClient.put<ApiResponse<SchoolSettings>>('/settings', payload).then((r) => r.data),
  public: () => apiClient.get<ApiResponse<SchoolBranding>>('/settings/public').then((r) => r.data),
  labels: () => apiClient.get<ApiResponse<LabelMaps>>('/settings/labels').then((r) => r.data),
};
