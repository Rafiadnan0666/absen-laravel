<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\LeaveController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\JobTitleController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\UserShiftController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\AttendanceLogController;
use App\Http\Controllers\Admin\FaceLogController;
use App\Http\Controllers\Admin\ReimbursementController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\SalaryRuleController;
use App\Http\Controllers\Admin\OvertimeRuleController;
use App\Http\Controllers\HR\DashboardController as HRDashboardController;
use App\Http\Controllers\HR\AttendanceController as HRAttendanceController;
use App\Http\Controllers\HR\LeaveController as HRLeaveController;
use App\Http\Controllers\HR\PayrollController as HRPayrollController;
use App\Http\Controllers\HR\ReimbursementController as HRReimbursementController;
use App\Http\Controllers\Admin\PayrollDetailController;
use App\Http\Controllers\OnboardingController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    $user = auth()->user();
    if ($user->role && $user->role->nama_role === 'admin') {
        return redirect()->route('admin.dashboard');
    } elseif ($user->role && $user->role->nama_role === 'hr') {
        return redirect()->route('hr.dashboard');
    }
    return redirect()->route('employee.dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
    Route::post('/onboarding/skip', [OnboardingController::class, 'skip'])->name('onboarding.skip');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/settings', [App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/general', [App\Http\Controllers\Admin\SettingsController::class, 'general'])->name('settings.general');
    Route::post('/settings/clear-cache', [App\Http\Controllers\Admin\SettingsController::class, 'clearCache'])->name('settings.clearCache');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::resource('users', UserController::class);
    Route::resource('attendances', AttendanceController::class);
    Route::resource('leaves', LeaveController::class)->parameters(['leaves' => 'leave']);
    Route::resource('payrolls', PayrollController::class);
    Route::resource('departments', DepartmentController::class);
    Route::resource('job-titles', JobTitleController::class);
    Route::resource('roles', RoleController::class);
    Route::resource('permissions', PermissionController::class);
    Route::resource('shifts', ShiftController::class);
    Route::resource('user-shifts', UserShiftController::class);
    Route::resource('locations', LocationController::class);
    Route::resource('holidays', HolidayController::class);
    Route::resource('attendance-logs', AttendanceLogController::class)->only(['index', 'show', 'destroy']);
    Route::resource('face-logs', FaceLogController::class)->only(['index', 'show', 'destroy']);
    Route::resource('reimbursements', ReimbursementController::class);
    Route::resource('announcements', AnnouncementController::class);
    Route::resource('salary-rules', SalaryRuleController::class);
    Route::resource('overtime-rules', OvertimeRuleController::class);
    Route::resource('payroll-details', PayrollDetailController::class);

    Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
    Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');
    Route::post('reimbursements/{reimbursement}/approve', [ReimbursementController::class, 'approve'])->name('reimbursements.approve');
    Route::post('reimbursements/{reimbursement}/reject', [ReimbursementController::class, 'reject'])->name('reimbursements.reject');
    Route::post('payrolls/{payroll}/confirm', [PayrollController::class, 'confirm'])->name('payrolls.confirm');
    Route::post('payrolls/{payroll}/reject', [PayrollController::class, 'reject'])->name('payrolls.reject');
    Route::post('payrolls/{payroll}/mark-paid', [PayrollController::class, 'markPaid'])->name('payrolls.markPaid');
    Route::get('payrolls/bulk-create', [PayrollController::class, 'bulkCreate'])->name('payrolls.bulkCreate');
    Route::post('payrolls/bulk-store', [PayrollController::class, 'bulkStore'])->name('payrolls.bulkStore');
    Route::resource('audit-logs', AuditLogController::class)->only(['index']);
});

Route::middleware(['auth'])->prefix('employee')->name('employee.')->group(function () {
    Route::get('/dashboard', [App\Http\Controllers\Employee\DashboardController::class, 'index'])->name('dashboard');
    Route::resource('attendances', App\Http\Controllers\Employee\AttendanceController::class)->only(['index', 'create', 'store']);
    Route::post('attendances/checkout', [App\Http\Controllers\Employee\AttendanceController::class, 'checkout'])->name('attendances.checkout');
    Route::get('attendances/logs', [App\Http\Controllers\Employee\AttendanceController::class, 'logs'])->name('attendances.logs');
    Route::get('attendances/location/{location}', [App\Http\Controllers\Employee\AttendanceController::class, 'getLocationData'])->name('attendances.location');
    Route::resource('leaves', App\Http\Controllers\Employee\LeaveController::class)->parameters(['leaves' => 'leave']);
    Route::resource('reimbursements', App\Http\Controllers\Employee\ReimbursementController::class);
    Route::resource('payrolls', App\Http\Controllers\Employee\PayrollController::class)->only(['index', 'show']);
    Route::resource('announcements', App\Http\Controllers\Employee\AnnouncementController::class)->only(['index', 'show']);
});

Route::middleware(['auth', 'hr'])->prefix('hr')->name('hr.')->group(function () {
    Route::get('/dashboard', [HRDashboardController::class, 'index'])->name('dashboard');
    Route::resource('attendances', HRAttendanceController::class)->only(['index']);
    Route::resource('leaves', HRLeaveController::class)->only(['index']);
    Route::post('leaves/{leave}/approve', [HRLeaveController::class, 'approve'])->name('leaves.approve');
    Route::post('leaves/{leave}/reject', [HRLeaveController::class, 'reject'])->name('leaves.reject');
    Route::resource('payrolls', HRPayrollController::class)->only(['index']);
    Route::resource('reimbursements', HRReimbursementController::class)->only(['index']);
    Route::post('reimbursements/{reimbursement}/approve', [HRReimbursementController::class, 'approve'])->name('reimbursements.approve');
    Route::post('reimbursements/{reimbursement}/reject', [HRReimbursementController::class, 'reject'])->name('reimbursements.reject');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

require __DIR__.'/auth.php';
