<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Jobs\ScanAttachment;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/** Kho tệp riêng ngoài thư mục công khai. Tệp chỉ dùng được khi scan_state là clean. */
class AttachmentStore
{
    public function store(UploadedFile $file, User $user, array $attributes): Attachment
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $name = $this->safeName($file->getClientOriginalName());
        if (! $file->isValid() || ! $this->matchesType($file->getRealPath(), $extension)) {
            throw new BusinessException("Tệp “{$name}” không được nhận. Chỉ nhận PNG, JPEG, WebP, PDF, DOCX, XLSX, TXT đúng định dạng.");
        }
        $key = now()->format('Ym').'/'.Str::random(40);
        Storage::disk('local')->putFileAs('attachments', $file, $key);
        $attachment = Attachment::create($attributes + [
            'original_name' => $name,
            'storage_key' => $key,
            'mime' => config("ticketing.attachments.types.$extension")[0],
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'scan_state' => config('ticketing.attachments.scanner') === 'signature' ? 'clean' : 'pending',
            'scan_detail' => 'Đã kiểm tra định dạng',
            'scope' => 'internal',
            'uploaded_by' => $user->id,
        ]);
        if ($attachment->scan_state === 'pending') {
            ScanAttachment::dispatch($attachment->id)->afterCommit();
        }
        // Giao dịch bị hoàn tác thì không để lại tệp mồ côi.
        DB::connection()->afterRollBack(fn () => Storage::disk('local')->delete("attachments/$key"));

        return $attachment;
    }

    public function path(Attachment $attachment): string
    {
        return Storage::disk('local')->path('attachments/'.$attachment->storage_key);
    }

    public function scan(Attachment $attachment): void
    {
        $result = Process::timeout(120)->run([config('ticketing.attachments.clamav_binary'), '--no-summary', '--fdpass', $this->path($attachment)]);
        // 0 là sạch, 1 là có mã độc, còn lại là lỗi bộ quét nên giữ tệp ở trạng thái chờ.
        match ($result->exitCode()) {
            0 => $attachment->update(['scan_state' => 'clean', 'scan_detail' => 'ClamAV: sạch']),
            1 => $attachment->update(['scan_state' => 'blocked', 'scan_detail' => 'ClamAV: phát hiện mã độc']),
            default => throw new \RuntimeException('ClamAV lỗi: mã '.$result->exitCode()),
        };
    }

    private function matchesType(string $path, string $extension): bool
    {
        $mimes = config("ticketing.attachments.types.$extension");
        if (! $mimes || ! in_array((new \finfo(FILEINFO_MIME_TYPE))->file($path), $mimes, true)) {
            return false;
        }
        $head = (string) file_get_contents($path, length: 1024 * 1024);

        return match ($extension) {
            'docx' => $this->isOfficeFile($path, 'word/document.xml'),
            'xlsx' => $this->isOfficeFile($path, 'xl/workbook.xml'),
            'png', 'jpg', 'jpeg', 'webp' => @getimagesize($path) !== false,
            'pdf' => str_starts_with($head, '%PDF-'),
            'txt' => ! str_contains($head, "\0") && mb_check_encoding(mb_strcut($head, 0, 1024 * 1024 - 4), 'UTF-8') && ! preg_match('/^\s*(<\?php|<!doctype|<html|<script|#!)/i', $head),
            default => false,
        };
    }

    private function isOfficeFile(string $path, string $main): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        $ok = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($main) !== false;
        for ($i = 0; $ok && $i < $zip->numFiles; $i++) {
            $ok = ! preg_match('/(vbaProject|\.(exe|dll|js|vbs|bat|ps1|php)$)/i', (string) $zip->getNameIndex($i));
        }
        $zip->close();

        return $ok;
    }

    private function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', basename($name)) ?: 'tep';
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        return mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 180).($extension ? ".$extension" : '');
    }
}
