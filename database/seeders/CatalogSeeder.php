<?php

namespace Database\Seeders;

use App\Models\BusinessCalendar;
use App\Models\Category;
use App\Models\EmailTemplate;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Quyền mặc định, 7 nhóm, loại yêu cầu, checklist, mẫu thư. Chạy lại không ghi đè phần đã chỉnh. */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::table('role_permissions')->doesntExist()) {
                foreach (config('ticketing.default_role_permissions') as $role => $permissions) {
                    DB::table('role_permissions')->insert(array_map(fn ($permission) => ['role' => $role, 'permission' => $permission], $permissions));
                }
            }
            foreach (config('ticketing.teams') as $code => [$name, $description]) {
                Team::firstOrCreate(['code' => $code], ['name' => $name, 'description' => $description]);
            }
            $teams = Team::pluck('id', 'code');
            foreach (require database_path('data_categories.php') as $code => [$name, $team, $form, $steps, $evidence]) {
                $category = Category::firstOrCreate(['code' => $code], ['name' => $name, 'form_kind' => $form, 'suggested_team_id' => $teams[$team]]);
                if ($category->templates()->doesntExist()) {
                    $category->templates()->create(['steps' => $steps, 'evidence' => $evidence]);
                }
            }
            foreach (require database_path('data_email_templates.php') as $code => [$name, $kind, $body]) {
                EmailTemplate::firstOrCreate(['code' => $code], ['name' => $name, 'kind' => $kind, 'body' => $body]);
            }
            $shift = [['08:30', '12:00'], ['13:00', '17:00']];
            BusinessCalendar::firstOrCreate(['name' => 'Giờ hành chính (mẫu)'], ['weekly_hours' => array_fill_keys(range(1, 5), $shift) + [6 => [], 7 => []]]);
        });
    }
}
