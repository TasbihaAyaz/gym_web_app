<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Member;
use App\Models\Setting;
use App\Models\ZktecoPunch;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        // No date in the URL means a fresh visit: show today. An explicitly
        // cleared date (?date=) shows every record.
        $date = $request->has('date') ? $request->get('date') : now()->toDateString();
        $person = $request->get('person', ''); // '' = all members attendance, 'staff' = staff board
        $isStaffView = $person === 'staff';

        if ($isStaffView) {
            $staffDate = $date ?: now()->toDateString();
            $staffRows = $this->staffAttendanceBoard(
                $staffDate,
                $request->get('search'),
                $request->get('gender')
            );

            if ($request->boolean('partial')) {
                return response()->json([
                    'html' => view('attendance.partials.staff-rows', [
                        'staffRows' => $staffRows,
                        'date' => $staffDate,
                    ])->render(),
                    'next_page' => null,
                    'loaded' => $staffRows->count(),
                    'total' => $staffRows->count(),
                ]);
            }

            $filters = [
                'person' => 'staff',
                'search' => trim((string) $request->get('search', '')),
                'gender' => $request->get('gender'),
                'method' => null,
            ];
            $stats = $this->stats($staffDate, $filters);

            return view('attendance.index', [
                'attendances' => null,
                'staffRows' => $staffRows,
                'dayPunches' => collect(),
                'isStaffView' => true,
                'stats' => $stats,
                'date' => $staffDate,
                'staffCheckinTime' => $this->staffCheckinTime(),
            ]);
        }

        $search = trim((string) $request->get('search', ''));
        $gender = $request->get('gender');
        $method = $request->get('method');

        $query = Attendance::query()
            ->with(['member.activeSubscription.plan', 'member.trainer'])
            ->whereHas('member', function ($q) use ($search, $gender) {
                $q->where('is_staff', false);

                if ($gender && in_array($gender, ['male', 'female', 'other'], true)) {
                    $q->where('gender', $gender);
                }

                if ($search !== '') {
                    $q->where(function ($qq) use ($search) {
                        $qq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('member_code', 'like', "%{$search}%")
                            ->orWhere('device_user_id', 'like', "%{$search}%")
                            ->orWhereRaw("CONCAT(first_name, ' ', COALESCE(last_name, '')) like ?", ["%{$search}%"]);
                    });
                }
            })
            ->latest('attendance_date')
            ->latest('check_in');

        if ($date) {
            $query->whereDate('attendance_date', $date);
        }

        if ($method) {
            $query->where('method', $method);
        }

        // Date filter: show the full day on numbered pages (large page size).
        // No date: standard numbered pagination.
        $perPage = $date ? 500 : 50;
        $attendances = $query->paginate($perPage)->withQueryString();
        $dayPunches = $this->dayPunchesForAttendances($attendances->getCollection());

        $filters = [
            'person' => '',
            'search' => $search,
            'gender' => $gender,
            'method' => $method,
        ];

        return view('attendance.index', [
            'attendances' => $attendances,
            'staffRows' => collect(),
            'dayPunches' => $dayPunches,
            'isStaffView' => false,
            'stats' => $this->stats($date ?: now()->toDateString(), $filters),
            'date' => $date,
            'staffCheckinTime' => $this->staffCheckinTime(),
        ]);
    }

    public function create(): View
    {
        return view('attendance.create', [
            'members' => Member::where('status', 'active')->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Attendance::create($data);

        return redirect()->route('attendance.index')->with('success', 'Attendance recorded successfully.');
    }

    public function show(Attendance $attendance): View
    {
        $attendance->load('member');

        return view('attendance.show', compact('attendance'));
    }

    public function edit(Attendance $attendance): View
    {
        return view('attendance.edit', [
            'attendance' => $attendance,
            'members' => Member::orderBy('first_name')->get(),
        ]);
    }

    public function update(Request $request, Attendance $attendance): RedirectResponse
    {
        $attendance->update($this->validated($request, $attendance));

        return redirect()->route('attendance.index')->with('success', 'Attendance updated successfully.');
    }

    public function destroy(Attendance $attendance): RedirectResponse
    {
        $attendance->delete();

        return redirect()->route('attendance.index')->with('success', 'Attendance deleted successfully.');
    }

    /**
     * All biometric punches for the gym day of each attendance row.
     * Keyed as "{member_id}|{Y-m-d}".
     *
     * @param  Collection<int, Attendance>  $attendances
     * @return Collection<string, Collection<int, ZktecoPunch>>
     */
    private function dayPunchesForAttendances(Collection $attendances): Collection
    {
        if ($attendances->isEmpty()) {
            return collect();
        }

        $memberIds = $attendances->pluck('member_id')->unique()->filter()->values();
        $dates = $attendances
            ->pluck('attendance_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->values();

        $start = Carbon::parse($dates->min())->setTime(1, 0, 0);
        $end = Carbon::parse($dates->max())->addDay()->setTime(0, 59, 59);

        return ZktecoPunch::query()
            ->whereIn('member_id', $memberIds)
            ->whereBetween('punched_at', [$start, $end])
            ->orderBy('punched_at')
            ->get()
            ->groupBy(function (ZktecoPunch $punch) {
                $at = $punch->punched_at;
                $gymDate = ((int) $at->format('G') < 1)
                    ? $at->copy()->subDay()->toDateString()
                    : $at->toDateString();

                return $punch->member_id.'|'.$gymDate;
            });
    }

    /**
     * Staff / trainer day board: Present, Late, or Off (no punch).
     */
    private function staffAttendanceBoard(string $date, ?string $search = null, ?string $gender = null): Collection
    {
        $cutoff = $this->staffCheckinTime(); // H:i
        $staff = Member::query()
            ->where('is_staff', true)
            ->whereIn('status', ['active', 'leave'])
            ->when($gender && in_array($gender, ['male', 'female', 'other'], true), fn ($q) => $q->where('gender', $gender))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($qq) use ($search) {
                    $qq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('member_code', 'like', "%{$search}%")
                        ->orWhere('device_user_id', 'like', "%{$search}%");
                });
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $attendanceByMember = Attendance::query()
            ->whereDate('attendance_date', $date)
            ->whereIn('member_id', $staff->pluck('id'))
            ->get()
            ->keyBy('member_id');

        return $staff->map(function (Member $member) use ($attendanceByMember, $cutoff, $date) {
            $row = $attendanceByMember->get($member->id);
            $checkIn = $row?->check_in;
            $status = 'off';
            $statusLabel = 'Off';

            if ($checkIn) {
                $checkInTime = Carbon::parse($date.' '.$checkIn)->format('H:i');
                if ($checkInTime > $cutoff) {
                    $status = 'late';
                    $statusLabel = 'Late';
                } else {
                    $status = 'present';
                    $statusLabel = 'On time';
                }
            }

            return (object) [
                'member' => $member,
                'attendance' => $row,
                'check_in' => $checkIn,
                'check_out' => $row?->check_out,
                'method' => $row?->method,
                'status' => $status,
                'status_label' => $statusLabel,
            ];
        })->values();
    }

    private function staffCheckinTime(): string
    {
        $raw = (string) Setting::getValue('staff_checkin_time', '10:00');
        if (! preg_match('/^\d{1,2}:\d{2}$/', $raw)) {
            return '10:00';
        }

        [$h, $m] = array_map('intval', explode(':', $raw));

        return sprintf('%02d:%02d', min(23, max(0, $h)), min(59, max(0, $m)));
    }

    /**
     * Mini-stats follow the same filters as the table:
     * date, Gym Members / Staff, gender, method, and search.
     * One person counts as 1 per day even with multiple punches.
     *
     * @param  array{person?: string, search?: string, gender?: string|null, method?: string|null}  $filters
     */
    private function stats(?string $forDate = null, array $filters = []): array
    {
        $day = Carbon::parse($forDate ?: now()->toDateString())->startOfDay();
        $isToday = $day->isSameDay(now());
        $dayStr = $day->toDateString();
        $isStaff = ($filters['person'] ?? '') === 'staff';

        $applyFilters = function ($query) use ($filters, $isStaff) {
            $search = trim((string) ($filters['search'] ?? ''));
            $gender = $filters['gender'] ?? null;
            $method = $filters['method'] ?? null;

            $query->whereNotNull('check_in')
                ->whereHas('member', function ($q) use ($isStaff, $search, $gender) {
                    $q->where('is_staff', $isStaff);

                    if ($gender && in_array($gender, ['male', 'female', 'other'], true)) {
                        $q->where('gender', $gender);
                    }

                    if ($search !== '') {
                        $q->where(function ($qq) use ($search) {
                            $qq->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('member_code', 'like', "%{$search}%")
                                ->orWhere('device_user_id', 'like', "%{$search}%")
                                ->orWhereRaw("CONCAT(first_name, ' ', COALESCE(last_name, '')) like ?", ["%{$search}%"]);
                        });
                    }
                });

            if ($method && in_array($method, ['manual', 'biometric', 'app'], true)) {
                $query->where('method', $method);
            }

            return $query;
        };

        $uniqueMembersOnDay = (int) $applyFilters(Attendance::query())
            ->whereDate('attendance_date', $dayStr)
            ->distinct('member_id')
            ->count('member_id');

        $uniqueMemberDays = function ($query) use ($applyFilters) {
            return (int) $applyFilters($query)
                ->selectRaw('COUNT(DISTINCT CONCAT(member_id, "-", DATE(attendance_date))) as aggregate')
                ->value('aggregate');
        };

        $peopleLabel = $isStaff
            ? ($isToday ? 'Staff Today' : 'Staff that day')
            : ($isToday ? 'Members Today' : 'Members that day');

        return [
            'today' => $uniqueMembersOnDay,
            'week' => $uniqueMemberDays(
                Attendance::query()->whereBetween('attendance_date', [
                    $day->copy()->subDays(6)->toDateString(),
                    $dayStr,
                ])
            ),
            'month' => $uniqueMemberDays(
                Attendance::query()
                    ->whereMonth('attendance_date', $day->month)
                    ->whereYear('attendance_date', $day->year)
            ),
            'members_today' => $uniqueMembersOnDay,
            'is_today' => $isToday,
            'day_label' => $isToday ? 'Today' : $day->format('M j'),
            'week_label' => $isToday ? 'This Week' : 'Last 7 days',
            'month_label' => $isToday ? 'This Month' : $day->format('M Y'),
            'members_label' => $peopleLabel,
        ];
    }

    private function validated(Request $request, ?Attendance $attendance = null): array
    {
        return $request->validate([
            'member_id' => ['required', 'exists:members,id'],
            'attendance_date' => [
                'required',
                'date',
                Rule::unique('attendances', 'attendance_date')
                    ->where(fn ($q) => $q->where('member_id', $request->input('member_id')))
                    ->ignore($attendance?->id),
            ],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'],
            'method' => ['required', 'in:manual,biometric,app'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
