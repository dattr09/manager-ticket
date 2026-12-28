<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** Kho tệp riêng ngoài thư mục công khai. */
class AttachmentStore
{
    /** Biểu mẫu không còn nhận tệp, ảnh lưu ở công cụ ngoài và dán link. Hàm này giữ cho các tệp cũ và kiểm thử. */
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
            'uploaded_by' => $user->id,
        ]);
        // Giao dịch bị hoàn tác thì không để lại tệp mồ côi.
        DB::connection()->afterRollBack(fn () => Storage::disk('local')->delete("attachments/$key"));

        return $attachment;
    }

    public function path(Attachment $attachment): string
    {
        return Storage::disk('local')->path('attachments/'.$attachment->storage_key);
    }

    /** Ảnh mở ngay trong trang, tệp khác tải về. */
    public function respond(Attachment $attachment): BinaryFileResponse
    {
        $headers = ['Content-Type' => $attachment->mime, 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store'];

        return $attachment->isImage()
            ? response()->file($this->path($attachment), $headers)
            : response()->download($this->path($attachment), $attachment->original_name, $headers);
    }

    public function delete(Attachment $attachment): void
    {
        $attachment->delete();
        Storage::disk('local')->delete('attachments/'.$attachment->storage_key);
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
