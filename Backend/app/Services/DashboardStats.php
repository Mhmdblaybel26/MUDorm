<?php

namespace App\Services;

use App\Models\EmergencyCase;
use App\Models\HealthRequest;
use App\Models\HousingApplication;
use App\Models\LeaveRequest;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomSwapRequest;
use App\Models\Student;

/**
 * The figures of the admin dashboard and the sidebar badges, calculated from the
 * database (same shape as the frontend's former data.stats()).
 * Closed rooms (maintenance, unavailable, uninhabitable) count no beds.
 */
class DashboardStats
{
    public function wings(): array
    {
        $rooms = Room::query()->withCount('activeAssignments')->whereNotIn('status', config('dorm.closed_room_states'))->get();

        return array_map(function ($wing) use ($rooms) {
            $inWing = $rooms->where('wing', $wing);
            $beds = (int) $inWing->sum('capacity');
            $used = (int) $inWing->sum('active_assignments_count');

            return ['wing' => $wing, 'beds' => $beds, 'used' => $used, 'rate' => $beds ? $used / $beds : 0];
        }, config('dorm.wings'));
    }

    public function all(): array
    {
        $wings = $this->wings();
        $beds = array_sum(array_column($wings, 'beds'));
        $used = array_sum(array_column($wings, 'used'));
        $tickets = MaintenanceRequest::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $closed = config('dorm.closed_room_states');

        return [
            'residents' => RoomAssignment::query()->where('status', 'active')->count(),
            'beds' => $beds,
            'occupancy' => $beds ? $used / $beds : 0,
            'rooms' => Room::query()->count(),
            'emptyRooms' => Room::query()->whereNotIn('status', $closed)->doesntHave('activeAssignments')->count(),
            'maintenanceRooms' => Room::query()->whereIn('status', $closed)->count(),
            'students' => Student::query()->count(),
            'pendingTickets' => (int) ($tickets['pending'] ?? 0),
            'inProgressTickets' => (int) ($tickets['in_progress'] ?? 0),
            'pendingApplications' => HousingApplication::query()->where('status', 'pending')->count(),
            'waitingForRoom' => Student::query()->active()->doesntHave('activeAssignment')->count(),
            'pendingLeaves' => LeaveRequest::query()->where('status', 'pending')->count(),
            'pendingSwaps' => RoomSwapRequest::query()->where('status', 'pending')->count(),
            'pendingHealth' => HealthRequest::query()->where('status', 'pending')->count(),
            'openEmergencies' => EmergencyCase::query()->where('status', '!=', 'resolved')->count(),
            'complaintsByStatus' => [
                'pending' => (int) ($tickets['pending'] ?? 0),
                'in_progress' => (int) ($tickets['in_progress'] ?? 0),
                'resolved' => (int) ($tickets['resolved'] ?? 0),
            ],
            'wings' => $wings,
        ];
    }
}
