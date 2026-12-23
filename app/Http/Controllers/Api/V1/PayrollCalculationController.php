<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payroll;
use App\Models\User;
use App\Services\PayrollCalculationService;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PayrollCalculationController extends Controller
{
    public function __construct(
        private readonly PayrollCalculationService $calculationService,
        private readonly PayrollService $payrollService
    ) {}

    public function myPayrolls(Request $request)
    {
        $this->ensurePermission($request, 'payrolls', 'view');

        $user = $request->user();

        $query = Payroll::where('user_id', $user->id);

        if ($request->filled('date_from')) {
            $query->whereDate('periode_mulai', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('periode_selesai', '<=', $request->date_to);
        }
        if ($request->filled('status_pembayaran')) {
            $query->where('status_pembayaran', $request->status_pembayaran);
        }

        $payrolls = $query->latest('periode_mulai')->paginate(15)->withQueryString();

        return response()->json($payrolls);
    }

    public function calculateMyPayroll(Request $request)
    {
        $this->ensurePermission($request, 'payrolls', 'view');

        $request->validate([
            'periode_mulai' => 'required|date',
            'periode_selesai' => 'required|date|after_or_equal:periode_mulai',
        ]);

        $user = $request->user();
        $calculation = $this->calculationService->calculate(
            $user,
            $request->periode_mulai,
            $request->periode_selesai
        );

        return response()->json([
            'user' => $user->only(['id', 'nama_lengkap', 'email', 'tipe_gaji', 'jumlah_gaji']),
            'period' => [
                'periode_mulai' => $request->periode_mulai,
                'periode_selesai' => $request->periode_selesai,
            ],
            'calculation' => $calculation,
        ]);
    }

    public function calculate(Request $request)
    {
        $this->ensurePermission($request, 'payrolls', 'view');

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'periode_mulai' => 'required|date',
            'periode_selesai' => 'required|date|after_or_equal:periode_mulai',
        ]);

        $user = User::findOrFail($request->user_id);
        $calculation = $this->calculationService->calculate(
            $user,
            $request->periode_mulai,
            $request->periode_selesai
        );

        return response()->json([
            'user' => $user->only(['id', 'nama_lengkap', 'email', 'tipe_gaji', 'jumlah_gaji']),
            'period' => [
                'periode_mulai' => $request->periode_mulai,
                'periode_selesai' => $request->periode_selesai,
            ],
            'calculation' => $calculation,
        ]);
    }

    public function bulkCalculate(Request $request)
    {
        $this->ensurePermission($request, 'payrolls', 'view');

        $request->validate([
            'user_ids' => 'required|array',
            'user_ids.*' => 'exists:users,id',
            'periode_mulai' => 'required|date',
            'periode_selesai' => 'required|date|after_or_equal:periode_mulai',
        ]);

        $users = User::whereIn('id', $request->user_ids)->get();
        $calculations = $this->calculationService->calculateForMultipleUsers(
            $users,
            $request->periode_mulai,
            $request->periode_selesai
        );

        $results = [];
        foreach ($calculations as $userId => $calculation) {
            $user = $users->firstWhere('id', $userId);
            $results[] = [
                'user' => $user?->only(['id', 'nama_lengkap', 'email', 'tipe_gaji', 'jumlah_gaji']),
                'period' => [
                    'periode_mulai' => $request->periode_mulai,
                    'periode_selesai' => $request->periode_selesai,
                ],
                'calculation' => $calculation,
            ];
        }

        return response()->json($results);
    }

    public function generateFromCalculation(Request $request)
    {
        $this->ensurePermission($request, 'payrolls', 'create');

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'periode_mulai' => 'required|date',
            'periode_selesai' => 'required|date|after_or_equal:periode_mulai',
        ]);

        $periodeMulai = Carbon::parse($validated['periode_mulai'])->toDateString();
        $periodeSelesai = Carbon::parse($validated['periode_selesai'])->toDateString();

        $existingPayroll = Payroll::where('user_id', $validated['user_id'])
            ->whereDate('periode_mulai', $periodeMulai)
            ->whereDate('periode_selesai', $periodeSelesai)
            ->first();

        if ($existingPayroll) {
            return response()->json([
                'message' => 'Payroll already exists for this period and user',
                'payroll' => $existingPayroll
            ], 409);
        }

        $user = User::findOrFail($validated['user_id']);

        try {
            // Always calculate server-side; client-supplied amounts are ignored.
            $payroll = $this->payrollService->createFromCalculation($user, $periodeMulai, $periodeSelesai);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Payroll created from calculation',
            'payroll' => $payroll->load('user', 'details'),
        ], 201);
    }

    private function ensurePermission(Request $request, string $permission, string $action): void
    {
        if (! $request->user()->role?->hasPermission($permission, $action)) {
            abort(403);
        }
    }
}
