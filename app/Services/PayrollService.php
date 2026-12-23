<?php

namespace App\Services;

use App\Mail\PayrollStatusMail;
use App\Models\AuditLog;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function __construct(
        private readonly PayrollCalculationService $calculationService
    ) {}

    public function create(array $data): Payroll
    {
        $data = $this->normalize($data);
        $data['status_pembayaran'] = 'pending';

        try {
            $payroll = Payroll::create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'payroll' => 'A payroll already exists for this employee and period.',
            ]);
        }

        $this->syncDetails($payroll, $data);

        AuditLog::record('payroll.created', $payroll, [], $payroll->fresh()->toArray());

        return $payroll;
    }

    public function update(Payroll $payroll, array $data): Payroll
    {
        $this->ensure(! $payroll->isPaid(), 'Paid payrolls are locked and cannot be edited.');

        $old = $payroll->toArray();

        if (! array_key_exists('reimbursements', $data) || $data['reimbursements'] === null) {
            $data['reimbursements'] = $payroll->reimbursements ?? 0;
        }

        $data = $this->normalize($data);
        unset($data['status_pembayaran']);

        try {
            $payroll->update($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'payroll' => 'A payroll already exists for this employee and period.',
            ]);
        }

        $this->syncDetails($payroll, $data);

        AuditLog::record('payroll.updated', $payroll, $old, $payroll->fresh()->toArray());

        return $payroll;
    }

    public function confirm(Payroll $payroll): void
    {
        $this->ensure($payroll->canBeConfirmed(), 'Payroll is already confirmed or paid.');

        $old = $this->workflowSnapshot($payroll);

        $payroll->update([
            'confirmed_by' => auth()->id(),
            'confirmed_at' => now(),
            'rejection_reason' => null,
        ]);

        AuditLog::record('payroll.confirmed', $payroll, $old, $this->workflowSnapshot($payroll));
        $this->queueStatusMail($payroll, 'confirmed');
    }

    public function reject(Payroll $payroll, string $reason): void
    {
        $this->ensure($payroll->canBeConfirmed(), 'Payroll is already confirmed or paid.');

        $old = $this->workflowSnapshot($payroll);

        $payroll->update([
            'confirmed_by' => auth()->id(),
            'confirmed_at' => null,
            'rejection_reason' => $reason,
        ]);

        AuditLog::record('payroll.rejected', $payroll, $old, $this->workflowSnapshot($payroll));
        $this->queueStatusMail($payroll, 'rejected');
    }

    public function markPaid(Payroll $payroll): void
    {
        $this->ensure($payroll->canBePaid(), 'Payroll must be confirmed before it can be marked as paid.');

        $old = $this->workflowSnapshot($payroll);

        $payroll->update([
            'status_pembayaran' => 'paid',
            'paid_at' => now(),
        ]);

        AuditLog::record('payroll.paid', $payroll, $old, $this->workflowSnapshot($payroll));
        $this->queueStatusMail($payroll, 'paid');
    }

    public function delete(Payroll $payroll): void
    {
        $this->ensure(! $payroll->isPaid(), 'Paid payrolls are locked and cannot be deleted.');

        AuditLog::record('payroll.deleted', $payroll, $payroll->toArray(), []);

        $payroll->delete();
    }

    public function createFromCalculation(User $user, string $periodeMulai, string $periodeSelesai, array $overrides = []): Payroll
    {
        $calculation = $this->calculationService->calculate($user, $periodeMulai, $periodeSelesai);

        $data = array_merge([
            'user_id' => $user->id,
            'periode_mulai' => $periodeMulai,
            'periode_selesai' => $periodeSelesai,
            'gaji_pokok' => $calculation['gaji_pokok'],
            'total_lembur' => $calculation['total_lembur'],
            'total_potongan' => $calculation['total_potongan'],
            'bonus' => $calculation['bonus'],
            'reimbursements' => $calculation['reimbursements'],
            'total_gaji' => $calculation['total_gaji'],
            'status_pembayaran' => 'pending',
        ], $overrides);

        return $this->create($data);
    }

    public function bulkCreateFromCalculations(array $users, string $periodeMulai, string $periodeSelesai): array
    {
        $results = [];
        foreach ($users as $user) {
            try {
                $payroll = $this->createFromCalculation($user, $periodeMulai, $periodeSelesai);
                $results[] = ['success' => true, 'payroll' => $payroll, 'user_id' => $user->id];
            } catch (\Throwable $e) {
                $results[] = ['success' => false, 'error' => $e->getMessage(), 'user_id' => $user->id];
            }
        }
        return $results;
    }

    private function normalize(array $data): array
    {
        if ((! isset($data['gaji_pokok']) || $data['gaji_pokok'] === '' || $data['gaji_pokok'] === null)
            && ! empty($data['user_id'])) {
            $user = User::find($data['user_id']);
            $data['gaji_pokok'] = $user?->jumlah_gaji ?? 0;
        }

        $data['gaji_pokok'] = (float) ($data['gaji_pokok'] ?? 0);
        $data['total_lembur'] = (float) ($data['total_lembur'] ?? 0);
        $data['total_potongan'] = (float) ($data['total_potongan'] ?? 0);
        $data['bonus'] = (float) ($data['bonus'] ?? 0);
        $data['reimbursements'] = (float) ($data['reimbursements'] ?? 0);
        $data['status_pembayaran'] = $data['status_pembayaran'] ?? 'pending';
        $data['total_gaji'] = round(
            $data['gaji_pokok']
            + $data['total_lembur']
            + $data['bonus']
            + $data['reimbursements']
            - $data['total_potongan'],
            2
        );

        return $data;
    }

    private function syncDetails(Payroll $payroll, array $data): void
    {
        $payroll->details()->delete();

        $details = [
            'base' => [$data['gaji_pokok'], 'Basic salary'],
            'overtime' => [$data['total_lembur'], 'Overtime pay'],
            'bonus' => [$data['bonus'], 'Bonus'],
            'reimbursement' => [$data['reimbursements'] ?? 0, 'Reimbursements'],
            'penalty' => [-$data['total_potongan'], 'Deductions'],
        ];

        foreach ($details as $tipe => [$amount, $description]) {
            if ($amount == 0) {
                continue;
            }

            $payroll->details()->create([
                'tipe' => $tipe,
                'jumlah' => $amount,
                'deskripsi' => $description,
            ]);
        }
    }

    private function workflowSnapshot(Payroll $payroll): array
    {
        return [
            'status_pembayaran' => $payroll->status_pembayaran,
            'confirmed_by' => $payroll->confirmed_by,
            'confirmed_at' => $payroll->confirmed_at?->toDateTimeString(),
            'paid_at' => $payroll->paid_at?->toDateTimeString(),
            'rejection_reason' => $payroll->rejection_reason,
        ];
    }

    private function queueStatusMail(Payroll $payroll, string $status): void
    {
        $payroll->loadMissing('user');

        if ($payroll->user) {
            Mail::to($payroll->user)->queue(new PayrollStatusMail($payroll, $status));
        }
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['payroll' => $message]);
        }
    }
}
