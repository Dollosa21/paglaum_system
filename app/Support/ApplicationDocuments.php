<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class ApplicationDocuments
{
    public static function available(array $documents): array
    {
        $disk = Storage::disk('local');

        return array_values(array_filter($documents, static function ($document) use ($disk): bool {
            return is_array($document)
                && isset($document['path'])
                && is_string($document['path'])
                && $document['path'] !== ''
                && $disk->exists($document['path']);
        }));
    }

    public static function filterApplicationData(?array $details): ?array
    {
        if ($details !== null && array_key_exists('Uploaded documents', $details)) {
            $details['Uploaded documents'] = self::available($details['Uploaded documents']);
        }

        return $details;
    }
}
