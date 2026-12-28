<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một khách hoặc một website. Mỗi khách có một phiếu gồm nhiều ý, dev được giao đăng nhập rồi mở bằng link. */
class Customer extends BaseModel
{
    protected $attributes = ['is_active' => true];

    protected $hidden = ['accounts'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'accounts' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $customer) {
            if (! $customer->share_token) {
                $customer->renewShare();
            }
        });
        static::saving(function (self $customer) {
            $customer->domain = self::domainOf($customer->website_url);
        });
    }

    /** Đặt link mới. Link cũ ngừng hoạt động ngay. */
    public function renewShare(): void
    {
        $this->share_token = self::newShareToken();
    }

    /** 8 ký tự ngẫu nhiên, khoảng 850 tỷ khả năng, bỏ các ký tự dễ nhầm như 0, o, 1, l, i. Luôn có chữ số để không trùng đường dẫn của website. */
    public static function newShareToken(): string
    {
        $alphabet = '23456789abcdefghjkmnpqrstuvwxyz';
        do {
            $token = implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 8)));
        } while (! preg_match('/\d/', $token) || static::where('share_token', $token)->exists());

        return $token;
    }

    public function shareUrl(): string
    {
        return route('dev.show', $this->share_token);
    }

    /** Tên miền trong một link: bỏ giao thức, www, cổng và đường dẫn. Trả null nếu chuỗi không giống link, ví dụ tên khách. */
    public static function domainOf(?string $input): ?string
    {
        $host = mb_strtolower(trim((string) $input));
        $host = preg_replace('~^https?://~', '', $host);
        $host = preg_replace('~^[^/?#@]*@~', '', $host);
        $host = preg_replace('~^www\\.~', '', rtrim(preg_split('~[/?#:]~', $host)[0], '.'));
        $host = $host === '' ? '' : (idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: '');

        return preg_match('/^(?=.{4,191}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\\.)+(?=[a-z0-9-]*[a-z])[a-z0-9-]{2,63}$/', $host) ? $host : null;
    }

    /** Nhận ra khách từ link bất kỳ trên website của khách, kể cả trang con và tên miền phụ, hoặc từ đúng tên khách. */
    public static function locate(string $input): ?self
    {
        $domain = self::domainOf($input);
        if ($domain === null) {
            return self::named($input);
        }
        $path = self::pathOf($input);
        for ($labels = explode('.', $domain); count($labels) >= 2; array_shift($labels)) {
            $found = static::where('domain', implode('.', $labels))->orderByDesc('is_active')->orderBy('id')->get();
            if ($found->isNotEmpty()) {
                // Hai khách chung tên miền, khác thư mục: lấy khách có đường dẫn khớp dài nhất.
                return $found->filter(fn (self $c) => str_starts_with($path, self::pathOf($c->website_url)))
                    ->sortByDesc(fn (self $c) => strlen(self::pathOf($c->website_url)))->first() ?? $found->first();
            }
        }

        // Tên khách cũng có thể trông giống tên miền.
        return self::named($input);
    }

    /** Khách khác đang dùng đúng địa chỉ này. */
    public function sameWebsite(string $url): ?self
    {
        return static::where('domain', self::domainOf($url))->whereKeyNot($this->id ?? 0)->get()->first(fn (self $c) => self::pathOf($c->website_url) === self::pathOf($url));
    }

    private static function pathOf(?string $url): string
    {
        $rest = preg_replace('~^(https?://)?[^/?#]*~i', '', trim((string) $url));

        return rtrim(preg_split('~[?#]~', $rest)[0], '/').'/';
    }

    /** @return list<string> */
    public function devNames(): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\\r\\n]+/', (string) $this->devs)))));
    }

    /** Tìm đúng tên, phân biệt dấu tiếng Việt nhưng không phân biệt hoa thường. */
    public static function named(string $name): ?self
    {
        $key = mb_strtolower(trim($name));

        return static::where('name', trim($name))->get()->first(fn (self $c) => mb_strtolower($c->name) === $key);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(Renewal::class);
    }
}
