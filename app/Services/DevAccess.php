<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Normalizer;

/** Dev được mở phiếu của khách nào. So theo tên, vì Support giao việc bằng cách ghi tên dev. */
class DevAccess
{
    /** Support mở được mọi khách. Dev phải có tên trong Dev của khách, hoặc đang được giao một ý còn mở. */
    public function allows(User $user, Customer $customer): bool
    {
        return ! $user->is_dev || $this->owns($user, $customer)
            || $customer->tickets()->open()->whereNotNull('assignee')->pluck('assignee')->contains(fn (string $name) => $this->same($user->name, $name));
    }

    public function owns(User $user, Customer $customer): bool
    {
        return collect($customer->devNames())->contains(fn (string $name) => $this->same($user->name, $name));
    }

    /** Khách đang chăm sóc mà dev này mở được, kèm các ý còn mở. @return Collection<int, Customer> */
    public function customers(User $user): Collection
    {
        return Customer::where('is_active', true)->with(['tickets' => fn ($q) => $q->open()->with('group')->orderBy('number')])->orderBy('name')->get()
            ->filter(fn (Customer $c) => $this->owns($user, $c) || $c->tickets->contains(fn (Ticket $t) => $this->assigned($user, $t)))->values();
    }

    public function assigned(User $user, Ticket $ticket): bool
    {
        return $ticket->assignee !== null && $this->same($user->name, $ticket->assignee);
    }

    /** Tên trên các tài khoản dev đang dùng, là danh sách để chọn ở khách và yêu cầu. @return list<string> */
    public function accountNames(): array
    {
        return User::active()->where('is_dev', true)->orderBy('name')->pluck('name')->all();
    }

    /** Dev của khách còn nhận việc được, bỏ người đã khóa tài khoản. @return list<string> */
    public function assignable(?Customer $customer): array
    {
        return $customer ? $this->missing($customer->devNames(), User::where('is_dev', true)->where('is_active', false)->pluck('name'), sort: false) : [];
    }

    /** Đổi tên dev ở mọi khách và yêu cầu cho khớp tên tài khoản. @return int số khách và yêu cầu đã đổi */
    public function rename(string $from, string $to): int
    {
        $count = 0;
        foreach (Customer::whereNotNull('devs')->lockForUpdate()->get() as $customer) {
            $names = implode(', ', array_unique(array_map(fn (string $name) => $this->same($name, $from) ? $to : $name, $customer->devNames())));
            if ($names !== $customer->devs) {
                $customer->update(['devs' => $names]);
                $count++;
            }
        }
        // So tên bằng PHP vì cơ sở dữ liệu coi An và Ân là một. Không đụng updated_at để người đang sửa yêu cầu không bị báo trùng.
        $ids = Ticket::whereNotNull('assignee')->pluck('assignee', 'id')->filter(fn (string $name) => $name !== $to && $this->same($name, $from))->keys();
        foreach ($ids->chunk(1000) as $chunk) {
            $count += DB::table('tickets')->whereIn('id', $chunk)->update(['assignee' => $to]);
        }

        return $count;
    }

    /** Tên dev Support đã ghi ở khách và yêu cầu mà chưa có tài khoản nào. @return list<string> */
    public function namesWithoutAccount(): array
    {
        $names = Customer::where('is_active', true)->whereNotNull('devs')->get()->flatMap(fn (Customer $c) => $c->devNames())
            ->concat(Ticket::open()->whereNotNull('assignee')->distinct()->pluck('assignee'));

        return $this->missing($names, User::active()->pluck('name'));
    }

    /** @return list<string> những tên không khớp tài khoản nào */
    public function missing(iterable $names, iterable $accounts, bool $sort = true): array
    {
        $known = collect($accounts)->map(fn (string $name) => $this->key($name))->flip();

        return collect($names)->unique(fn (string $name) => $this->key($name))->reject(fn (string $name) => $known->has($this->key($name)))->when($sort, fn ($left) => $left->sort())->values()->all();
    }

    /** Không phân biệt hoa thường và khoảng trắng thừa, nhưng phân biệt dấu tiếng Việt. */
    public function same(string $a, string $b): bool
    {
        return $this->key($a) === $this->key($b);
    }

    private function key(string $name): string
    {
        // Cùng một chữ có dấu có thể gõ bằng hai cách mã hóa Unicode.
        return mb_strtolower(Str::squish(Normalizer::normalize($name, Normalizer::FORM_C) ?: $name));
    }
}
