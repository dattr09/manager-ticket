<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Xác thực hai lớp bằng ứng dụng TOTP và mã khôi phục dùng một lần. */
class Mfa
{
    public function __construct(private readonly Google2FA $totp) {}

    public function start(User $user): void
    {
        $user->forceFill(['mfa_secret' => $this->totp->generateSecretKey(32), 'mfa_confirmed_at' => null, 'mfa_last_step' => null, 'mfa_recovery_codes' => null])->save();
    }

    /** Ảnh QR dạng data URI để dùng trong thẻ img. */
    public function qrCode(User $user): string
    {
        $url = $this->totp->getQRCodeUrl('Cánh Cam Ticket', $user->email, $user->mfa_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** @return list<string>|null Mã khôi phục, chỉ hiển thị một lần. */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->mfa_secret || ! $this->checkTotp($user, $code)) {
            return null;
        }
        $codes = array_map(fn () => strtolower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['mfa_confirmed_at' => now(), 'mfa_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes)])->save();

        return $codes;
    }

    public function verify(User $user, string $code): bool
    {
        $code = strtolower(trim($code));
        if (preg_match('/^\d{3}\s?\d{3}$/', $code)) {
            return $this->checkTotp($user, str_replace(' ', '', $code));
        }

        return DB::transaction(function () use ($user, $code) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            foreach ($locked->mfa_recovery_codes ?? [] as $index => $hash) {
                if (Hash::check($code, $hash)) {
                    $rest = $locked->mfa_recovery_codes;
                    unset($rest[$index]);
                    $locked->forceFill(['mfa_recovery_codes' => array_values($rest)])->save();

                    return true;
                }
            }

            return false;
        });
    }

    /** Mỗi mã chỉ dùng một lần: bước thời gian phải lớn hơn bước đã dùng gần nhất. */
    private function checkTotp(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            $step = $this->totp->verifyKeyNewer($locked->mfa_secret, $code, (int) $locked->mfa_last_step, 1);
            if ($step === false) {
                return false;
            }
            $locked->forceFill(['mfa_last_step' => $step === true ? $this->totp->getTimestamp() : $step])->save();

            return true;
        });
    }

    public function disable(User $user): void
    {
        $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_last_step' => null, 'mfa_recovery_codes' => null])->save();
    }
}
