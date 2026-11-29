<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stockage privé des CV et justificatifs : jamais d'URL publique permanente,
 * les fichiers sont servis par un contrôleur après vérification des droits.
 */
class PrivateFileService
{
    public const DISK = 'private';

    /** @return array{disk:string,path:string,original_name:string,mime_type:string,size:int} */
    public function store(UploadedFile $file, string $directory): array
    {
        // Nom aléatoire : le nom d'origine n'est jamais utilisé comme chemin
        $name = Str::uuid().'.'.strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs($directory, $name, self::DISK);

        return [
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ];
    }

    public function download(string $disk, string $path, string $downloadName): StreamedResponse
    {
        abort_unless(Storage::disk($disk)->exists($path), 404, 'Fichier introuvable.');

        return Storage::disk($disk)->download($path, $downloadName, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(string $disk, string $path): void
    {
        Storage::disk($disk)->delete($path);
    }

    public function copy(string $disk, string $from, string $to): string
    {
        Storage::disk($disk)->copy($from, $to);

        return $to;
    }
}
