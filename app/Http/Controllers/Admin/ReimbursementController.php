<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\HandlesApproval;
use App\Http\Controllers\Controller;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReimbursementController extends Controller
{
    use HandlesApproval;

    public function index()
    {
        $reimbursements = Reimbursement::with('user', 'approvedBy')->latest()->paginate(20);
        return view('admin.reimbursements.index', compact('reimbursements'));
    }

    public function create()
    {
        $users = User::where('status_akun', 'active')->get();
        return view('admin.reimbursements.create', compact('users'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'kategori' => 'required|string|max:100',
            'jumlah' => 'required|numeric|min:0',
            'deskripsi' => 'required|string',
            'status' => 'required|in:pending,approved,rejected',
        ]);

        if ($validated['status'] !== 'pending') {
            if ((int) $validated['user_id'] === (int) auth()->id()) {
                throw ValidationException::withMessages([
                    'status' => 'You cannot approve or reject your own reimbursement request.',
                ]);
            }
            $validated['approved_by'] = auth()->id();
        } else {
            $validated['approved_by'] = null;
        }

        Reimbursement::create($validated);
        return redirect()->route('admin.reimbursements.index')->with('success', 'Reimbursement created');
    }

    public function show(Reimbursement $reimbursement)
    {
        return view('admin.reimbursements.show', compact('reimbursement'));
    }

    public function edit(Reimbursement $reimbursement)
    {
        $users = User::where('status_akun', 'active')->get();
        return view('admin.reimbursements.edit', compact('reimbursement', 'users'));
    }

    public function update(Request $request, Reimbursement $reimbursement)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'kategori' => 'required|string|max:100',
            'jumlah' => 'required|numeric|min:0',
            'deskripsi' => 'required|string',
            'status' => 'required|in:pending,approved,rejected',
        ]);

        $newStatus = $validated['status'];
        $statusChanged = $newStatus !== $reimbursement->status;

        if ($statusChanged && in_array($newStatus, ['approved', 'rejected'], true)) {
            if ((int) $reimbursement->user_id === (int) auth()->id()) {
                throw ValidationException::withMessages([
                    'status' => 'You cannot approve or reject your own reimbursement request.',
                ]);
            }
            $validated['approved_by'] = auth()->id();
        } elseif ($newStatus === 'pending') {
            $validated['approved_by'] = null;
        }

        $reimbursement->update($validated);
        return redirect()->route('admin.reimbursements.index')->with('success', 'Reimbursement updated');
    }

    public function destroy(Reimbursement $reimbursement)
    {
        $reimbursement->delete();
        return redirect()->route('admin.reimbursements.index')->with('success', 'Reimbursement deleted');
    }

    public function approve(Reimbursement $reimbursement)
    {
        $this->approveRecord($reimbursement);
        return redirect()->route('admin.reimbursements.index')->with('success', 'Reimbursement approved');
    }

    public function reject(Reimbursement $reimbursement)
    {
        $this->rejectRecord($reimbursement);
        return redirect()->route('admin.reimbursements.index')->with('success', 'Reimbursement rejected');
    }
}
