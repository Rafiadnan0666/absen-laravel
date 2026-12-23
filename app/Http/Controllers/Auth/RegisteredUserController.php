<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\JobTitle;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register', [
            'departments' => Department::all(),
            'jobTitles' => JobTitle::all(),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * New self-registered accounts are always created as employees. Role,
     * salary, and join-date fields are managed by admins, never by the
     * registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('name') && ! $request->filled('nama_lengkap')) {
            $request->merge(['nama_lengkap' => $request->input('name')]);
        }

        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'no_hp' => ['nullable', 'string', 'max:20'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'job_title_id' => ['nullable', 'exists:job_titles,id'],
        ]);

        $employeeRoleId = Role::where('nama_role', 'employee')->value('id');

        $user = User::create([
            'name' => $validated['nama_lengkap'],
            'nama_lengkap' => $validated['nama_lengkap'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'no_hp' => $validated['no_hp'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? JobTitle::query()->value('id'),
            'department_id' => $validated['department_id'] ?? Department::query()->value('id'),
            'role_id' => $employeeRoleId,
            'tipe_gaji' => 'monthly',
            'jumlah_gaji' => 0,
            'tanggal_masuk' => now()->toDateString(),
            'status_akun' => 'active',
        ]);

        event(new Registered($user));

        Auth::login($user);

        session()->put('show_tour', true);

        return redirect(route('dashboard', absolute: false));
    }
}
