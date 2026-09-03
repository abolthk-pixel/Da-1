<?php

namespace App\Http\Controllers\Api;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\MaintenanceRecord;
use App\Models\Student;
use App\Models\StudentTransportAssignment;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransportController extends ApiController
{
    /* ================= Buses ================= */

    public function listBuses(Request $request)
    {
        return response()->json(['success' => true, 'data' => Bus::orderBy('bus_number')->get()]);
    }

    public function createBus(Request $request)
    {
        $data = $this->body([
            'busNumber' => 'required|string|max:20|unique:buses,bus_number',
            'plateNumber' => 'nullable|string|max:20',
            'model' => 'nullable|string|max:50',
            'capacity' => 'nullable|integer|min:1',
            'status' => 'nullable|in:active,maintenance,retired',
        ]);
        $row = Bus::create($this->snake($data));
        AuditLogger::log($request, 'bus.create', 'Bus', $row->id);

        return response()->json(['success' => true, 'message' => 'اتوبوس ثبت شد.', 'data' => $row], 201);
    }

    public function updateBus(Request $request, $id)
    {
        $row = Bus::find($id);
        if (! $row) {
            throw new AppError('اتوبوس یافت نشد.', 404);
        }
        $data = $this->body([
            'busNumber' => 'sometimes|string|max:20|unique:buses,bus_number,'.$id,
            'plateNumber' => 'nullable|string|max:20',
            'model' => 'nullable|string|max:50',
            'capacity' => 'nullable|integer|min:1',
            'status' => 'nullable|in:active,maintenance,retired',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'bus.update', 'Bus', $row->id);

        return response()->json(['success' => true, 'message' => 'اتوبوس به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteBus(Request $request, $id)
    {
        $row = Bus::find($id);
        if (! $row) {
            throw new AppError('اتوبوس یافت نشد.', 404);
        }
        $routes = TransportRoute::where('bus_id', $row->id)->count();
        $maintenance = MaintenanceRecord::where('bus_id', $row->id)->count();
        $fuel = FuelLog::where('bus_id', $row->id)->count();
        if ($routes || $maintenance || $fuel) {
            throw new AppError('این اتوبوس دارای مسیر یا سوابق سرویس/سوخت است و قابل حذف نیست؛ می‌توانید وضعیت آن را تغییر دهید.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'bus.delete', 'Bus', $id);

        return response()->json(['success' => true, 'message' => 'اتوبوس حذف شد.']);
    }

    /* ================= Drivers ================= */

    public function listDrivers(Request $request)
    {
        return response()->json(['success' => true, 'data' => Driver::orderBy('name')->get()]);
    }

    public function createDriver(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:100',
            'licenseNumber' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:20',
            'emergencyContact' => 'nullable|string|max:100',
            'emergencyPhone' => 'nullable|string|max:20',
            'status' => 'nullable|string|max:20',
        ]);
        $row = Driver::create($this->snake($data));
        AuditLogger::log($request, 'driver.create', 'Driver', $row->id);

        return response()->json(['success' => true, 'message' => 'راننده ثبت شد.', 'data' => $row], 201);
    }

    public function updateDriver(Request $request, $id)
    {
        $row = Driver::find($id);
        if (! $row) {
            throw new AppError('راننده یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:100',
            'licenseNumber' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:20',
            'emergencyContact' => 'nullable|string|max:100',
            'emergencyPhone' => 'nullable|string|max:20',
            'status' => 'nullable|string|max:20',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'driver.update', 'Driver', $row->id);

        return response()->json(['success' => true, 'message' => 'راننده به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteDriver(Request $request, $id)
    {
        $row = Driver::find($id);
        if (! $row) {
            throw new AppError('راننده یافت نشد.', 404);
        }
        $routes = TransportRoute::where('driver_id', $row->id)->count();
        if ($routes > 0) {
            throw new AppError('این راننده به مسیری اختصاص دارد و قابل حذف نیست.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'driver.delete', 'Driver', $id);

        return response()->json(['success' => true, 'message' => 'راننده حذف شد.']);
    }

    /* ================= Routes & stops ================= */

    private function assertBusDriverExist(array $body): void
    {
        if (! empty($body['busId'])) {
            $bus = Bus::find($body['busId']);
            if (! $bus) {
                throw new AppError('اتوبوس انتخاب‌شده یافت نشد.', 404);
            }
        }
        if (! empty($body['driverId'])) {
            $driver = Driver::find($body['driverId']);
            if (! $driver) {
                throw new AppError('راننده انتخاب‌شده یافت نشد.', 404);
            }
        }
    }

    public function listRoutes(Request $request)
    {
        $rows = TransportRoute::with(['bus', 'driver', 'stops'])->orderBy('name')->get();
        $assignments = StudentTransportAssignment::where('is_active', true)->get();
        $assignedByRoute = $assignments->groupBy('route_id')->map->count();

        $data = $rows->map(function ($r) use ($assignedByRoute) {
            $arr = $r->toArray();
            $arr['assignedStudents'] = (int) ($assignedByRoute[$r->id] ?? 0);
            $arr['capacity'] = $r->bus ? $r->bus->capacity : null;

            return $arr;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function createRoute(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
            'busId' => 'nullable|integer',
            'driverId' => 'nullable|integer',
            'startTime' => 'nullable|string',
            'endTime' => 'nullable|string',
            'status' => 'nullable|string|max:20',
        ]);
        $this->assertBusDriverExist($data);
        $row = TransportRoute::create($this->snake($data));
        AuditLogger::log($request, 'route.create', 'TransportRoute', $row->id);

        return response()->json(['success' => true, 'message' => 'مسیر ثبت شد.', 'data' => $row], 201);
    }

    public function updateRoute(Request $request, $id)
    {
        $row = TransportRoute::find($id);
        if (! $row) {
            throw new AppError('مسیر یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:150',
            'description' => 'nullable|string|max:500',
            'busId' => 'nullable|integer',
            'driverId' => 'nullable|integer',
            'startTime' => 'nullable|string',
            'endTime' => 'nullable|string',
            'status' => 'nullable|string|max:20',
        ]);
        $this->assertBusDriverExist($data);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'route.update', 'TransportRoute', $row->id);

        return response()->json(['success' => true, 'message' => 'مسیر به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteRoute(Request $request, $id)
    {
        $row = TransportRoute::find($id);
        if (! $row) {
            throw new AppError('مسیر یافت نشد.', 404);
        }
        $stops = TransportStop::where('route_id', $row->id)->count();
        $assignments = StudentTransportAssignment::where('route_id', $row->id)->count();
        if ($stops || $assignments) {
            throw new AppError('این مسیر دارای ایستگاه یا دانش‌آموز اختصاص‌یافته است و قابل حذف نیست.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'route.delete', 'TransportRoute', $id);

        return response()->json(['success' => true, 'message' => 'مسیر حذف شد.']);
    }

    public function listStops(Request $request)
    {
        $query = TransportStop::with('route:id,name');
        if ($request->query('routeId')) {
            $query->where('route_id', $request->query('routeId'));
        }
        $rows = $query->orderBy('route_id')->orderBy('order_index')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createStop(Request $request)
    {
        $data = $this->body([
            'routeId' => 'required|integer',
            'name' => 'required|string|max:150',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'orderIndex' => 'nullable|integer',
            'time' => 'nullable|string',
        ]);
        $route = TransportRoute::find($data['routeId']);
        if (! $route) {
            throw new AppError('مسیر انتخاب‌شده یافت نشد.', 404);
        }
        $row = TransportStop::create($this->snake($data));
        AuditLogger::log($request, 'stop.create', 'TransportStop', $row->id, ['routeId' => $row->route_id]);

        return response()->json(['success' => true, 'message' => 'ایستگاه ثبت شد.', 'data' => $row], 201);
    }

    public function updateStop(Request $request, $id)
    {
        $row = TransportStop::find($id);
        if (! $row) {
            throw new AppError('ایستگاه یافت نشد.', 404);
        }
        $data = $this->body([
            'routeId' => 'sometimes|integer',
            'name' => 'sometimes|string|max:150',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'orderIndex' => 'nullable|integer',
            'time' => 'nullable|string',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'stop.update', 'TransportStop', $row->id);

        return response()->json(['success' => true, 'message' => 'ایستگاه به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteStop(Request $request, $id)
    {
        $row = TransportStop::find($id);
        if (! $row) {
            throw new AppError('ایستگاه یافت نشد.', 404);
        }
        $assigned = StudentTransportAssignment::where('stop_id', $row->id)->count();
        if ($assigned > 0) {
            throw new AppError('این ایستگاه به دانش‌آموزی اختصاص دارد؛ ابتدا آن را تغییر دهید.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'stop.delete', 'TransportStop', $id);

        return response()->json(['success' => true, 'message' => 'ایستگاه حذف شد.']);
    }

    /* ================= Assignments ================= */

    public function listAssignments(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = StudentTransportAssignment::query();
        if ($request->query('routeId')) {
            $query->where('route_id', $request->query('routeId'));
        }
        if ($request->query('isActive') === 'true') {
            $query->where('is_active', true);
        }
        if ($request->query('studentId')) {
            $query->where('student_id', $request->query('studentId'));
        }

        $count = (clone $query)->count();
        $rows = $query->with([
            'student.user:id,first_name,last_name',
            'route.bus',
            'route.driver',
            'stop',
        ])->orderByDesc('created_at')->offset($offset)->limit($limit)->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    private function directionsOverlap($a, $b): bool
    {
        if ($a === $b) {
            return true;
        }

        return $a === 'both' || $b === 'both';
    }

    public function assignStudent(Request $request)
    {
        $data = $this->body([
            'studentId' => 'required|integer',
            'routeId' => 'required|integer',
            'stopId' => 'nullable|integer',
            'direction' => 'nullable|in:morning,evening,both',
            'isActive' => 'nullable|boolean',
        ]);
        $studentId = $data['studentId'];
        $routeId = $data['routeId'];
        $stopId = $data['stopId'] ?? null;
        $direction = $data['direction'] ?? 'both';
        $isActive = ($data['isActive'] ?? true) !== false;

        $student = Student::find($studentId);
        if (! $student) {
            throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
        }
        if ($student->status !== 'active') {
            throw new AppError('دانش‌آموز غیرفعال را نمی‌توان به سرویس اختصاص داد.', 422);
        }

        $route = TransportRoute::with('bus')->find($routeId);
        if (! $route) {
            throw new AppError('مسیر انتخاب‌شده یافت نشد.', 404);
        }
        if ($route->status !== 'active') {
            throw new AppError('مسیر انتخاب‌شده فعال نیست.', 409);
        }

        if ($stopId) {
            $stop = TransportStop::find($stopId);
            if (! $stop) {
                throw new AppError('ایستگاه انتخاب‌شده یافت نشد.', 404);
            }
            if ((string) $stop->route_id !== (string) $route->id) {
                throw new AppError('ایستگاه انتخاب‌شده متعلق به این مسیر نیست.', 409);
            }
        }

        $existing = StudentTransportAssignment::where('student_id', $studentId)->first();
        if ($existing && $this->directionsOverlap($existing->direction, $direction) && (string) $existing->route_id !== (string) $routeId) {
            throw new AppError('این دانش‌آموز قبلاً برای همین نوبت در مسیر دیگری ثبت شده است؛ ابتدا اختصاص قبلی را حذف کنید.', 409);
        }

        if ($route->bus) {
            $capacity = (int) ($route->bus->capacity ?? 0);
            $excludeId = ($existing && (string) $existing->route_id === (string) $routeId) ? $existing->id : null;
            $where = ['route_id' => $routeId, 'is_active' => true];
            if ($excludeId) {
                $where['id'] = ['!=', $excludeId];
            }
            $used = StudentTransportAssignment::where('route_id', $routeId)->where('is_active', true)
                ->when($excludeId, fn (Builder $q) => $q->where('id', '!=', $excludeId))
                ->count();
            if ($capacity > 0 && $used >= $capacity) {
                throw new AppError('ظرفیت اتوبوس این مسیر تکمیل شده است.', 409);
            }
        }

        try {
            $row = DB::transaction(function () use ($existing, $direction, $routeId, $studentId, $stopId, $isActive) {
                if ($existing && $this->directionsOverlap($existing->direction, $direction) && (string) $existing->route_id === (string) $routeId) {
                    $existing->update(['stop_id' => $stopId, 'is_active' => $isActive, 'direction' => $direction]);

                    return $existing;
                }

                return StudentTransportAssignment::create([
                    'student_id' => $studentId,
                    'route_id' => $routeId,
                    'stop_id' => $stopId,
                    'direction' => $direction,
                    'is_active' => $isActive,
                ]);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == 1062 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
                throw new AppError('این دانش‌آموز قبلاً برای همین نوبت اختصاص یافته است.', 409);
            }
            throw $e;
        }
        AuditLogger::log($request, 'transport.assign', 'StudentTransportAssignment', $row->id, ['studentId' => $studentId, 'routeId' => $routeId, 'stopId' => $stopId, 'direction' => $direction]);

        return response()->json(['success' => true, 'message' => 'دانش‌آموز به مسیر اختصاص یافت.', 'data' => $row], 201);
    }

    public function unassignStudent(Request $request, $id)
    {
        $row = StudentTransportAssignment::find($id);
        if (! $row) {
            throw new AppError('اختصاص یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'transport.unassign', 'StudentTransportAssignment', $id);

        return response()->json(['success' => true, 'message' => 'اختصاص حذف شد.']);
    }

    public function studentTransport(Request $request, $studentId)
    {
        $user = $request->user();
        if ($user->role === Constants::ROLES['parent']) {
            $childIds = AuthorizationService::getParentChildIds($user->id);
            if (! in_array((string) $studentId, array_map('strval', $childIds), true)) {
                throw new AppError('دسترسی غیرمجاز.', 403);
            }
        } elseif ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            if (! $self || (string) $self->id !== (string) $studentId) {
                throw new AppError('دسترسی غیرمجاز.', 403);
            }
        }
        $rows = StudentTransportAssignment::with(['route.bus', 'route.driver', 'stop'])
            ->where('student_id', $studentId)
            ->where('is_active', true)
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* ================= Maintenance & fuel ================= */

    private function assertBusExists($busId): void
    {
        if (! $busId) {
            return;
        }
        $bus = Bus::find($busId);
        if (! $bus) {
            throw new AppError('اتوبوس انتخاب‌شده یافت نشد.', 404);
        }
    }

    public function listMaintenance(Request $request)
    {
        $query = MaintenanceRecord::with('bus');
        if ($request->query('busId')) {
            $query->where('bus_id', $request->query('busId'));
        }
        $rows = $query->orderByDesc('date')->limit(200)->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createMaintenance(Request $request)
    {
        $data = $this->body([
            'busId' => 'required|integer',
            'date' => 'nullable|date',
            'type' => 'nullable|string|max:50',
            'cost' => 'nullable|numeric',
            'description' => 'nullable|string|max:500',
            'odometer' => 'nullable|integer',
            'nextDueDate' => 'nullable|date',
        ]);
        $this->assertBusExists($data['busId']);
        $row = MaintenanceRecord::create($this->snake($data));
        AuditLogger::log($request, 'maintenance.create', 'MaintenanceRecord', $row->id, ['cost' => $row->cost]);

        return response()->json(['success' => true, 'message' => 'سرویس ثبت شد.', 'data' => $row], 201);
    }

    public function updateMaintenance(Request $request, $id)
    {
        $row = MaintenanceRecord::find($id);
        if (! $row) {
            throw new AppError('سرویس یافت نشد.', 404);
        }
        $data = $this->body([
            'busId' => 'sometimes|integer',
            'date' => 'nullable|date',
            'type' => 'nullable|string|max:50',
            'cost' => 'nullable|numeric',
            'description' => 'nullable|string|max:500',
            'odometer' => 'nullable|integer',
            'nextDueDate' => 'nullable|date',
        ]);
        if (! empty($data['busId'])) {
            $this->assertBusExists($data['busId']);
        }
        $row->update($this->snake($data));
        AuditLogger::log($request, 'maintenance.update', 'MaintenanceRecord', $row->id);

        return response()->json(['success' => true, 'message' => 'سرویس به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteMaintenance(Request $request, $id)
    {
        $row = MaintenanceRecord::find($id);
        if (! $row) {
            throw new AppError('سرویس یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'maintenance.delete', 'MaintenanceRecord', $id);

        return response()->json(['success' => true, 'message' => 'سرویس حذف شد.']);
    }

    public function listFuel(Request $request)
    {
        $query = FuelLog::with('bus');
        if ($request->query('busId')) {
            $query->where('bus_id', $request->query('busId'));
        }
        $rows = $query->orderByDesc('date')->limit(200)->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createFuel(Request $request)
    {
        $data = $this->body([
            'busId' => 'required|integer',
            'date' => 'nullable|date',
            'liters' => 'required|numeric',
            'cost' => 'required|numeric',
            'odometer' => 'nullable|integer',
            'station' => 'nullable|string|max:100',
        ]);
        $this->assertBusExists($data['busId']);
        $row = FuelLog::create($this->snake($data));
        AuditLogger::log($request, 'fuel.create', 'FuelLog', $row->id, ['cost' => $row->cost, 'liters' => $row->liters]);

        return response()->json(['success' => true, 'message' => 'سوخت ثبت شد.', 'data' => $row], 201);
    }

    public function deleteFuel(Request $request, $id)
    {
        $row = FuelLog::find($id);
        if (! $row) {
            throw new AppError('ثبت سوخت یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'fuel.delete', 'FuelLog', $id);

        return response()->json(['success' => true, 'message' => 'ثبت سوخت حذف شد.']);
    }

    /* ================= Dashboard & reports ================= */

    public function dashboard(Request $request)
    {
        $buses = Bus::count();
        $routes = TransportRoute::where('status', 'active')->count();
        $assignedStudents = StudentTransportAssignment::where('is_active', true)->count();
        $maintenanceCost = MaintenanceRecord::sum('cost') ?: 0;
        $fuelCost = FuelLog::sum('cost') ?: 0;
        $activeBuses = Bus::where('status', 'active')->count();

        return response()->json(['success' => true, 'data' => [
            'buses' => $buses,
            'routes' => $routes,
            'assignedStudents' => $assignedStudents,
            'activeBuses' => $activeBuses,
            'maintenanceCost' => $maintenanceCost,
            'fuelCost' => $fuelCost,
        ]]);
    }

    public function reports(Request $request)
    {
        $routes = TransportRoute::with(['bus', 'driver', 'stops' => fn ($q) => $q->orderBy('order_index')])->orderBy('name')->get();
        $assignments = StudentTransportAssignment::with(['student.user:id,first_name,last_name', 'stop'])->where('is_active', true)->get();
        $maintenanceTotal = MaintenanceRecord::sum('cost') ?: 0;
        $fuelTotal = FuelLog::sum('cost') ?: 0;
        $fuelLiters = FuelLog::sum('liters') ?: 0;

        $data = $routes->map(function ($r) use ($assignments) {
            return [
                'id' => $r->id,
                'name' => $r->name,
                'status' => $r->status,
                'bus' => $r->bus ? ['id' => $r->bus->id, 'busNumber' => $r->bus->bus_number, 'capacity' => $r->bus->capacity] : null,
                'driver' => $r->driver ? ['id' => $r->driver->id, 'name' => $r->driver->name, 'phone' => $r->driver->phone] : null,
                'stops' => $r->stops->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'time' => $s->time, 'orderIndex' => $s->order_index]),
                'students' => $assignments->filter(fn ($a) => (string) $a->route_id === (string) $r->id)
                    ->map(fn ($a) => [
                        'studentId' => $a->student_id,
                        'studentName' => trim(($a->student->user->first_name ?? '').' '.($a->student->user->last_name ?? '')),
                        'stopName' => $a->stop?->name,
                        'direction' => $a->direction,
                    ])->values(),
            ];
        });

        return response()->json(['success' => true, 'data' => [
            'routes' => $data,
            'totals' => ['maintenanceCost' => $maintenanceTotal, 'fuelCost' => $fuelTotal, 'fuelLiters' => $fuelLiters],
        ]]);
    }
}
