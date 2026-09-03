import { apiClient } from './client';
import type { ApiResponse, Bus, Driver, FuelLog, MaintenanceRecord, PaginatedResponse, TransportAssignment, TransportRoute, TransportStop } from '@/types';

export const transportApi = {
  dashboard: () => apiClient.get<ApiResponse<{ buses: number; routes: number; assignedStudents: number; activeBuses: number; maintenanceCost: number; fuelCost: number }>>('/transport/dashboard').then((r) => r.data),
  reports: () => apiClient.get<ApiResponse<{ routes: { id: number; name: string; status: string; bus: { id: number; busNumber: string; capacity: number } | null; driver: { id: number; name: string; phone: string } | null; stops: { id: number; name: string; time: string | null; orderIndex: number }[]; students: { studentId: number; studentName: string; stopName: string | null; direction: string }[] }[]; totals: { maintenanceCost: number; fuelCost: number; fuelLiters: number } }>>('/transport/reports').then((r) => r.data),

  buses: () => apiClient.get<ApiResponse<Bus[]>>('/transport/buses').then((r) => r.data),
  createBus: (payload: Partial<Bus>) => apiClient.post('/transport/buses', payload).then((r) => r.data),
  updateBus: (id: number, payload: Partial<Bus>) => apiClient.put(`/transport/buses/${id}`, payload).then((r) => r.data),
  deleteBus: (id: number) => apiClient.delete(`/transport/buses/${id}`),

  drivers: () => apiClient.get<ApiResponse<Driver[]>>('/transport/drivers').then((r) => r.data),
  createDriver: (payload: Partial<Driver>) => apiClient.post('/transport/drivers', payload).then((r) => r.data),
  updateDriver: (id: number, payload: Partial<Driver>) => apiClient.put(`/transport/drivers/${id}`, payload).then((r) => r.data),
  deleteDriver: (id: number) => apiClient.delete(`/transport/drivers/${id}`),

  routes: () => apiClient.get<ApiResponse<TransportRoute[]>>('/transport/routes').then((r) => r.data),
  createRoute: (payload: Partial<TransportRoute>) => apiClient.post('/transport/routes', payload).then((r) => r.data),
  updateRoute: (id: number, payload: Partial<TransportRoute>) => apiClient.put(`/transport/routes/${id}`, payload).then((r) => r.data),
  deleteRoute: (id: number) => apiClient.delete(`/transport/routes/${id}`),

  stops: (routeId?: number) => apiClient.get<ApiResponse<TransportStop[]>>('/transport/stops', { params: { routeId } }).then((r) => r.data),
  createStop: (payload: Partial<TransportStop>) => apiClient.post('/transport/stops', payload).then((r) => r.data),
  updateStop: (id: number, payload: Partial<TransportStop>) => apiClient.put(`/transport/stops/${id}`, payload).then((r) => r.data),
  deleteStop: (id: number) => apiClient.delete(`/transport/stops/${id}`),

  assignments: (params: { routeId?: number; page?: number; limit?: number }) =>
    apiClient.get<PaginatedResponse<TransportAssignment>>('/transport/assignments', { params }).then((r) => r.data),
  assignStudent: (payload: Partial<TransportAssignment>) => apiClient.post('/transport/assignments', payload).then((r) => r.data),
  unassignStudent: (id: number) => apiClient.delete(`/transport/assignments/${id}`),
  studentTransport: (studentId: number) => apiClient.get<ApiResponse<TransportAssignment[]>>(`/transport/students/${studentId}`).then((r) => r.data),

  maintenance: (busId?: number) => apiClient.get<ApiResponse<MaintenanceRecord[]>>('/transport/maintenance', { params: { busId } }).then((r) => r.data),
  createMaintenance: (payload: Partial<MaintenanceRecord>) => apiClient.post('/transport/maintenance', payload).then((r) => r.data),
  updateMaintenance: (id: number, payload: Partial<MaintenanceRecord>) => apiClient.put(`/transport/maintenance/${id}`, payload).then((r) => r.data),
  deleteMaintenance: (id: number) => apiClient.delete(`/transport/maintenance/${id}`),

  fuel: (busId?: number) => apiClient.get<ApiResponse<FuelLog[]>>('/transport/fuel', { params: { busId } }).then((r) => r.data),
  createFuel: (payload: Partial<FuelLog>) => apiClient.post('/transport/fuel', payload).then((r) => r.data),
  deleteFuel: (id: number) => apiClient.delete(`/transport/fuel/${id}`),
};
