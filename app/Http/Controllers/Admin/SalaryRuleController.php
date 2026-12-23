<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SalaryRule;
use Illuminate\Http\Request;

class SalaryRuleController extends Controller
{
    public function index()
    {
        $salaryRules = SalaryRule::paginate(10);
        return view('admin.salary-rules.index', compact('salaryRules'));
    }

    public function create()
    {
        return view('admin.salary-rules.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateRule($request);
        SalaryRule::create($this->normalizeRule($validated));
        return redirect()->route('admin.salary-rules.index')->with('success', 'Salary Rule created');
    }

    public function show(SalaryRule $salaryRule)
    {
        return view('admin.salary-rules.show', compact('salaryRule'));
    }

    public function edit(SalaryRule $salaryRule)
    {
        return view('admin.salary-rules.edit', compact('salaryRule'));
    }

    public function update(Request $request, SalaryRule $salaryRule)
    {
        $validated = $this->validateRule($request);
        $salaryRule->update($this->normalizeRule($validated));
        return redirect()->route('admin.salary-rules.index')->with('success', 'Salary Rule updated');
    }

    public function destroy(SalaryRule $salaryRule)
    {
        $salaryRule->delete();
        return redirect()->route('admin.salary-rules.index')->with('success', 'Salary Rule deleted');
    }

    private function validateRule(Request $request): array
    {
        return $request->validate([
            'tipe_gaji' => 'required|in:hourly,daily,monthly',
            'rate_lembur' => 'required|numeric|min:0',
            'gaji_per_hari' => 'nullable|numeric|min:0',
            'gaji_per_jam' => 'nullable|numeric|min:0',
            'penalti_telat_per_menit' => 'required|numeric|min:0',
            'penalti_tidak_hadir' => 'required|numeric|min:0',
            'penalti_pulang_cepat_per_menit' => 'nullable|numeric|min:0',
        ]);
    }

    private function normalizeRule(array $validated): array
    {
        // `penalti_tidak_hadir` is the canonical field used by payroll
        // calculations; keep the legacy `penalti_alfa_per_hari` column in sync.
        return [
            'tipe_gaji' => $validated['tipe_gaji'],
            'rate_lembur' => $validated['rate_lembur'],
            'gaji_per_hari' => $validated['gaji_per_hari'] ?? null,
            'gaji_per_jam' => $validated['gaji_per_jam'] ?? null,
            'penalti_telat_per_menit' => $validated['penalti_telat_per_menit'],
            'penalti_tidak_hadir' => $validated['penalti_tidak_hadir'],
            'penalti_alfa_per_hari' => $validated['penalti_tidak_hadir'],
            'penalti_pulang_cepat_per_menit' => $validated['penalti_pulang_cepat_per_menit'] ?? 0,
        ];
    }
}
