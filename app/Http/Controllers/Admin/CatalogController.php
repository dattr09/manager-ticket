<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\EmailTemplate;
use App\Models\Mailbox;
use App\Models\Team;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CatalogController extends Controller
{
    public function index()
    {
        return view('admin.catalog', [
            'categories' => Category::with(['templates', 'suggestedTeam'])->orderBy('code')->get(), 'teams' => Team::where('is_active', true)->get(), 'mailboxes' => Mailbox::all(),
            'templates' => EmailTemplate::where('is_active', true)->orderBy('code')->orderByDesc('version')->get()->unique('code'),
        ]);
    }

    public function saveCategory(Request $request, ?Category $category = null)
    {
        $category ??= new Category;
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/', Rule::unique('categories')->ignore($category->id)], 'name' => ['required', 'string', 'max:255'],
            'form_kind' => ['required', Rule::in(array_keys(config('ticketing.detail_forms')))], 'suggested_team_id' => ['nullable', 'integer', 'exists:teams,id'], 'is_active' => ['boolean'],
            'steps' => ['nullable', 'string', 'max:20000'], 'evidence' => ['nullable', 'string', 'max:5000'],
        ]);
        DB::transaction(function () use ($category, $data) {
            $category->fill(['is_active' => ! empty($data['is_active'])] + array_diff_key($data, ['steps' => 1, 'evidence' => 1]))->save();
            $steps = array_values(array_filter(array_map('trim', explode("\n", $data['steps'] ?? ''))));
            $current = $category->currentTemplate();
            if ($steps !== ($current?->steps ?? []) || ($data['evidence'] ?? null) !== $current?->evidence) {
                $category->templates()->update(['is_active' => false]);
                $category->templates()->create(['version' => (int) $category->templates()->max('version') + 1, 'steps' => $steps, 'evidence' => $data['evidence'] ?? null]);
            }
            Audit::changes('category_saved', $category);
        });

        return $this->done($request, ['message' => 'Đã lưu loại yêu cầu. Ticket cũ giữ checklist đã chép.']);
    }

    public function saveTemplate(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', 'regex:/^M\d{2}$/'], 'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in([...array_keys(config('ticketing.outbound_kinds')), 'assignment'])], 'body' => ['required', 'string', 'max:20000'],
        ]);
        DB::transaction(function () use ($data) {
            $version = (int) EmailTemplate::where('code', $data['code'])->lockForUpdate()->max('version') + 1;
            EmailTemplate::where('code', $data['code'])->update(['is_active' => false]);
            Audit::changes('email_template_saved', EmailTemplate::create($data + ['version' => $version]));
        });

        return $this->done($request, ['message' => 'Đã lưu mẫu thư thành phiên bản mới.']);
    }

    public function saveMailbox(Request $request)
    {
        $data = $request->validate(['address' => ['required', 'email:rfc', 'max:255'], 'name' => ['required', 'string', 'max:255'], 'is_active' => ['boolean']]);
        $mailbox = Mailbox::updateOrCreate(['address' => strtolower($data['address'])], ['name' => $data['name'], 'is_active' => ! empty($data['is_active'])]);
        Audit::changes('mailbox_saved', $mailbox);

        return $this->done($request, ['message' => 'Đã lưu hộp thư.']);
    }
}
