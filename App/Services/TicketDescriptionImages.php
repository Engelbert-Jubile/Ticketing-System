<?php

namespace App\Services;

use App\Models\Ticket;
use Closure;
use DOMDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TicketDescriptionImages
{
    public const MAX_DESCRIPTION_LENGTH = 20000;

    private const MAX_IMAGE_BYTES = 4 * 1024 * 1024;

    public const MAX_REQUEST_LENGTH = 6 * 1024 * 1024;

    public const FILE_PATTERN = '[0-9a-f-]{36}\.(?:jpg|png)';

    public function transaction(Closure $save): mixed
    {
        $written = [];

        try {
            return DB::transaction(function () use ($save, &$written) {
                return $save(function (string $path) use (&$written) {
                    $written[] = $path;
                });
            });
        } catch (Throwable $error) {
            $this->deleteFiles($written);

            throw $error;
        }
    }

    public function save(string $html, Ticket $ticket, Closure $trackWrite): string
    {
        $previous = $this->imagePaths($ticket);
        $kept = [];
        $uploads = [];
        $bytes = 0;
        $count = 0;
        $disk = Storage::disk('local');
        $result = $this->rewriteImages($html, function (string $src) use ($ticket, $previous, $disk, &$kept, &$uploads, &$bytes, &$count): string {
            if (++$count > 5) {
                $this->imageLimitExceeded();
            }
            $name = $this->imageName($src, $ticket);
            if ($name !== null && isset($previous[$name])) {
                $kept[$name] = true;
                $path = $previous[$name];
                $bytes += $disk->exists($path) ? $disk->size($path) : 0;
            } else {
                $data = $this->decodeImage($src);
                $bytes += strlen($data['contents']);
                if (! $ticket->uuid) {
                    $ticket->uuid = (string) Str::uuid();
                }
                $name = Str::uuid().'.'.$data['extension'];
                $uploads[$this->directory($ticket).'/'.$name] = $data['contents'];
            }

            if ($bytes > self::MAX_IMAGE_BYTES) {
                $this->imageLimitExceeded();
            }

            return $this->imageUrl($ticket, $name);
        });

        validator(['description' => $result], ['description' => 'string|max:'.self::MAX_DESCRIPTION_LENGTH])->validate();

        foreach ($uploads as $path => $contents) {
            $trackWrite($path);
            if (! $disk->put($path, $contents)) {
                $this->invalidImage(__('Gagal menyimpan gambar deskripsi. Coba lagi.'));
            }
        }

        $removed = array_values(array_diff_key($previous, $kept));
        if ($removed) {
            DB::afterCommit(fn () => $this->deleteFiles($removed));
        }

        return $result;
    }

    public function forWeb(string $html, Ticket $ticket): string
    {
        return $this->rewriteImages($html, function (string $src) use ($ticket): ?string {
            $name = $this->imageName($src, $ticket);

            return $name === null ? null : $this->imageUrl($ticket, $name);
        });
    }

    public function forPdf(string $html, Ticket $ticket): string
    {
        $paths = $this->imagePaths($ticket);

        return $this->rewriteImages($html, function (string $src) use ($ticket, $paths): ?string {
            $path = $paths[$this->imageName($src, $ticket)] ?? null;
            $data = $path === null ? null : Storage::disk('local')->get($path);

            return $data === null ? null : 'data:'.$this->mimeType($path).';base64,'.base64_encode($data);
        });
    }

    public function response(Ticket $ticket, string $name)
    {
        $path = $this->imagePaths($ticket)[$name] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => $this->mimeType($path),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function deleteForTicket(Ticket $ticket): void
    {
        if ($ticket->uuid) {
            Storage::disk('local')->deleteDirectory($this->directory($ticket));
        }
    }

    private function imagePaths(Ticket $ticket): array
    {
        $paths = [];
        $this->rewriteImages((string) $ticket->getRawOriginal('description'), function (string $src) use ($ticket, &$paths): ?string {
            $name = $this->imageName($src, $ticket);
            if ($name !== null) {
                $paths[$name] = $this->directory($ticket).'/'.$name;
            }

            return null;
        });

        return $paths;
    }

    private function rewriteImages(string $html, Closure $resolve): string
    {
        if (! preg_match('/<img(?=[\s\/>])/i', $html)) {
            return $html;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        foreach (iterator_to_array($document->getElementsByTagName('img')) as $image) {
            $src = $resolve($image->getAttribute('src'));
            if ($src === null) {
                $image->remove();

                continue;
            }
            $replacement = $document->createElement('img');
            $replacement->setAttribute('src', $src);
            $replacement->setAttribute('alt', $image->getAttribute('alt'));
            $image->replaceWith($replacement);
        }

        $body = $document->getElementsByTagName('body')->item(0);

        return implode('', array_map(fn ($node) => $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    private function decodeImage(string $src): array
    {
        if (! preg_match('#\Adata:image/(png|jpeg);base64,#i', $src, $match)) {
            $this->invalidImage(__('Tempel gambar JPG atau PNG yang valid ke deskripsi.'));
        }

        $contents = base64_decode(substr($src, strlen($match[0])), true);
        if ($contents === false || $contents === '') {
            $this->invalidImage(__('Tempel gambar JPG atau PNG yang valid ke deskripsi.'));
        }
        if (strlen($contents) > self::MAX_IMAGE_BYTES) {
            $this->imageLimitExceeded();
        }

        $info = @getimagesizefromstring($contents);
        $mime = 'image/'.strtolower($match[1]);
        if (! $info || $info['mime'] !== $mime || $info[0] * $info[1] > 25_000_000) {
            $this->invalidImage(__('Tempel gambar JPG atau PNG yang valid ke deskripsi.'));
        }

        return ['contents' => $contents, 'extension' => $mime === 'image/png' ? 'png' : 'jpg'];
    }

    private function imageUrl(Ticket $ticket, string $name): string
    {
        return route('tickets.description-image', ['ticket' => $ticket->uuid, 'image' => $name], false);
    }

    private function imageName(string $src, Ticket $ticket): ?string
    {
        if (! $ticket->uuid || ! str_starts_with($src, '/')) {
            return null;
        }

        $name = basename($src);

        return preg_match('/\A'.self::FILE_PATTERN.'\z/', $name) && $src === $this->imageUrl($ticket, $name) ? $name : null;
    }

    private function directory(Ticket $ticket): string
    {
        return 'ticket-description-images/'.$ticket->uuid;
    }

    private function mimeType(string $path): string
    {
        return str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';
    }

    private function deleteFiles(array $paths): void
    {
        if ($paths) {
            try {
                Storage::disk('local')->delete($paths);
            } catch (Throwable $error) {
                report($error);
            }
        }
    }

    private function imageLimitExceeded(): never
    {
        $this->invalidImage(__('Maksimal 5 gambar dengan total ukuran 4 MB di deskripsi.'));
    }

    private function invalidImage(string $message): never
    {
        throw ValidationException::withMessages(['description' => $message]);
    }
}
