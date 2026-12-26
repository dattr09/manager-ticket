<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index()
    {
        return view('admin.teams', ['teams' => Team::with(['members' => fn ($q) => $q->orderBy('name')])->orderBy('id')->get()]);
    }

    public function save(Request $request, ?Team $team = null)
    {
        $team ??= new Team;
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_]+$/', Rule::unique('teams')->ignore($team->id)], 'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:500'],
            'default_assignee_id' => ['nullable', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', $team->id ?? 0)], 'is_active' => ['boolean'],
        ]);
        $team->fill(['is_active' => ! empty($data['is_active'])] + $data)->save();
        Audit::changes('team_saved', $team);

        return $this->done($request, ['message' => 'Đã lưu nhóm.']);
    }

    public function roles()
    {
        return view('admin.roles', ['matrix' => DB::table('role_permissions')->get()->groupBy('role')->map(fn ($rows) => $rows->pluck('permission')->all())]);
    }

    public function saveRoles(Request $request)
    {
        $data = $request->validate(['permissions' => ['nullable', 'array'], 'permissions.*' => ['array'], 'permissions.*.*' => [Rule::in(array_keys(config('ticketing.permissions')))]]);
        $new = [];
        foreach (array_keys(config('ticketing.roles')) as $role) {
            foreach (array_unique($data['permissions'][$role] ?? []) as $permission) {
                $new[] = compact('role', 'permission');
            }
        }
        // Luôn giữ một đường vào trang quản trị.
        if (! in_array(['role' => 'admin', 'permission' => 'admin.users'], $new, true)) {
            $new[] = ['role' => 'admin', 'permission' => 'admin.users'];
        }
        DB::transaction(function () use ($new) {
            $key = fn ($r) => "{$r['role']}:{$r['permission']}";
            $old = DB::table('role_permissions')->get()->map(fn ($r) => "{$r->role}:{$r->permission}")->all();
            DB::table('role_permissions')->delete();
            DB::table('role_permissions')->insert($new);
            Audit::log('roles_saved', null, ['added' => array_values(array_diff(array_map($key, $new), $old)), 'removed' => array_values(array_diff($old, array_map($key, $new)))]);
        });

        return $this->done($request, ['message' => 'Đã lưu ma trận quyền.']);
    }
}
