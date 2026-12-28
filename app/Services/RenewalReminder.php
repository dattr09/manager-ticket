<?php

namespace App\Services;

use App\Mail\RenewalDigest;
use App\Models\Renewal;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/** Gom các hạn vừa chạm mốc nhắc vào một thư gửi team Support. */
class RenewalReminder
{
    /** @return list<string> */
    public function recipients(): array
    {
        $custom = preg_split('/[\s,;]+/', (string) Setting::read('reminder_emails'), -1, PREG_SPLIT_NO_EMPTY);

        return $custom ?: User::support()->orderBy('id')->pluck('email')->all();
    }

    /** Lỗi gửi thư được ném ra ngoài, mốc chưa ghi nhận nên lượt chạy sau gửi lại. */
    public function run(): int
    {
        $due = Renewal::due()->with('customer')->orderBy('expires_on')->get()->filter->needsNotice()->values();
        $to = $this->recipients();
        if ($due->isEmpty() || $to === []) {
            return 0;
        }
        Mail::to($to)->send(new RenewalDigest($due));
        $due->each(fn (Renewal $r) => $r->update(['notified_stage' => $r->stage()]));

        return $due->count();
    }
}
