<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reimbursement;
use Illuminate\Http\Request;

class ReimbursementController extends Controller
{
    public function index(Request $request)
    {
        $query = Reimbursement::with('user:id,nama_lengkap,email', 'approver:id,nama_lengkap');

        if (!$request->user()->isStaff()) {
            $query->where('user_id', $request->user()->id);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $reimbursements = $query->latest()->paginate($request->per_page ?? 15);

        return response()->json($reimbursements);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'jumlah' => 'required|numeric|min:0',
            'deskripsi' => 'required|string',
            'kategori' => 'required|string',
        ]);

        abort_unless($request->user()->isStaff() || (int) $validated['user_id'] === $request->user()->id, 403);

        $validated['status'] = 'pending';
        $reimbursement = Reimbursement::create($validated);

        return response()->json($reimbursement->load('user'), 201);
    }

    public function show(Reimbursement $reimbursement)
    {
        abort_unless(auth()->user()->isStaff() || $reimbursement->user_id === auth()->id(), 403);

        return response()->json($reimbursement->load('user', 'approver'));
    }

    public function update(Request $request, Reimbursement $reimbursement)
    {
        $isOwner = $reimbursement->user_id === $request->user()->id;
        abort_unless($isOwner || $request->user()->isStaff(), 403);
        // Nobody decides their own request, and owners can only edit while it is pending.
        abort_if($isOwner && ($request->has('status') || $reimbursement->status !== 'pending'), 403);

        $validated = $request->validate([
            'status' => 'sometimes|in:pending,approved,rejected',
            'deskripsi' => 'sometimes|string',
            'jumlah' => 'sometimes|numeric|min:0',
        ]);

        if (in_array($validated['status'] ?? '', ['approved', 'rejected'])) {
            $validated['approved_by'] = auth()->id();
        }

        $reimbursement->update($validated);

        return response()->json($reimbursement->load('user', 'approver'));
    }

    public function destroy(Reimbursement $reimbursement)
    {
        $isOwner = $reimbursement->user_id === auth()->id();
        abort_unless($isOwner || auth()->user()->isStaff(), 403);
        abort_if($isOwner && $reimbursement->status !== 'pending', 403);

        $reimbursement->delete();

        return response()->json(['message' => 'Reimbursement deleted']);
    }
}
