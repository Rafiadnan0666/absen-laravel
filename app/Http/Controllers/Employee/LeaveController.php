<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Leave;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    private function normalizeLeaveRequest(Request $request): void
    {
        if (! $request->filled('jenis_cuti') && $request->filled('tipe_cuti')) {
            $request->merge(['jenis_cuti' => $request->input('tipe_cuti')]);
        }

        if (! $request->filled('tanggal_selesai') && $request->filled('tanggal_akhir')) {
            $request->merge(['tanggal_selesai' => $request->input('tanggal_akhir')]);
        }
    }

    public function index(Request $request)
    {
        $query = Leave::where('user_id', auth()->id());

        if ($request->filled('date_from')) {
            $query->whereDate('tanggal_mulai', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('tanggal_selesai', '<=', $request->date_to);
        }
        if ($request->filled('status')) {
            $query->where('status_pengajuan', $request->status);
        }
        if ($request->filled('jenis_cuti')) {
            $query->where('jenis_cuti', $request->jenis_cuti);
        }

        $leaves = $query->latest()->paginate(10)->withQueryString();

        return view('employee.leaves.index', compact('leaves'));
    }

    public function create()
    {
        return view('employee.leaves.create');
    }

    public function store(Request $request)
    {
        $this->normalizeLeaveRequest($request);

        $validated = $request->validate([
            'jenis_cuti' => 'required|in:sick,annual,unpaid',
            'tanggal_mulai' => 'required|date|after_or_equal:today',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'alasan' => 'required|string|min:10',
            'bukti' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        Leave::create([
            'user_id' => auth()->id(),
            'jenis_cuti' => $validated['jenis_cuti'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'alasan' => $validated['alasan'],
            'status_pengajuan' => 'pending',
        ]);

        return redirect()->route('employee.leaves.index')->with('success', 'Leave request submitted successfully!');
    }

    public function show(Leave $leave)
    {
        if ($leave->user_id !== auth()->id()) {
            abort(403);
        }

        return view('employee.leaves.show', compact('leave'));
    }

    public function edit(Leave $leave)
    {
        if ($leave->user_id !== auth()->id()) {
            abort(403);
        }

        if ($leave->status_pengajuan != 'pending') {
            return redirect()->route('employee.leaves.index')
                ->with('error', 'Cannot edit leave that is already processed.');
        }

        return view('employee.leaves.edit', compact('leave'));
    }

    public function update(Request $request, Leave $leave)
    {
        if ($leave->user_id !== auth()->id()) {
            abort(403);
        }

        if ($leave->status_pengajuan != 'pending') {
            return redirect()->route('employee.leaves.index')
                ->with('error', 'Cannot edit leave that is already processed.');
        }

        $this->normalizeLeaveRequest($request);

        $validated = $request->validate([
            'jenis_cuti' => 'required|in:sick,annual,unpaid',
            'tanggal_mulai' => 'required|date|after_or_equal:today',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'alasan' => 'required|string|min:10|max:500',
        ]);

        $leave->update($validated);

        return redirect()->route('employee.leaves.index')
            ->with('success', 'Leave request updated successfully!');
    }

    public function destroy(Leave $leave)
    {
        if ($leave->user_id !== auth()->id()) {
            abort(403);
        }

        if ($leave->status_pengajuan !== 'pending') {
            return redirect()->route('employee.leaves.index')
                ->with('error', 'Cannot cancel leave that is already processed.');
        }

        $leave->delete();

        return redirect()->route('employee.leaves.index')
            ->with('success', 'Leave request cancelled successfully!');
    }
}