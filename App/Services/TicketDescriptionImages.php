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
    public const MAX_CONFIRMATION_NOTE_LENGTH = 4000;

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
        [$document, $body] = $this->safeRichText($html);

        return $this->rewriteImages($this->innerHtml($document, $body), function (string $src) use ($ticket): ?string {
            $name = $this->imageName($src, $ticket);

            return $name === null ? null : $this->imageUrl($ticket, $name);
        });
    }

    /** @return array{html: ?string, text: string, has_images: bool} */
    public function saveConfirmationNote(string $html, Ticket $ticket): array
    {
        [$document, $body] = $this->safeRichText($html);
        $uploads = [];
        $size = 0;
        $result = $this->rewriteImages($this->innerHtml($document, $body), function (string $source) use ($ticket, &$uploads, &$size): string {
            $field = 'confirmation_note';
            if (count($uploads) >= 5) {
                $this->imageLimitExceeded($field);
            }
            $image = $this->decodeImage($source, $field);
            $size += strlen($image['contents']);
            if ($size > self::MAX_IMAGE_BYTES) {
                $this->imageLimitExceeded($field);
            }

            $ticket->uuid ??= (string) Str::uuid();
            $name = Str::uuid().'.'.$image['extension'];
            $uploads[$this->directory($ticket).'/'.$name] = $image['contents'];

            return $this->imageUrl($ticket, $name);
        });
        validator(['confirmation_note' => $result], ['confirmation_note' => 'string|max:'.self::MAX_CONFIRMATION_NOTE_LENGTH])->validate();

        $disk = Storage::disk('local');
        foreach ($uploads as $path => $contents) {
            DB::afterRollBack(fn () => $this->deleteFiles([$path]));
            if (! $disk->put($path, $contents)) {
                $this->invalidImage(__('Gagal menyimpan gambar bukti konfirmasi.'), 'confirmation_note');
            }
        }

        $text = trim(str_replace("\u{00A0}", ' ', $body->textContent));

        return ['html' => $text !== '' || $uploads ? $result : null, 'text' => $text, 'has_images' => $uploads !== []];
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
        if ($path === null && preg_match('/\A'.self::FILE_PATTERN.'\z/', $name)
            && $ticket->confirmations()->where('note_html', 'like', '%<img src="'.$this->imageUrl($ticket, $name).'"%')->exists()) {
            $path = $this->directory($ticket).'/'.$name;
        }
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

        [$document, $body] = $this->htmlBody($html);
        foreach (iterator_to_array($body->getElementsByTagName('img')) as $image) {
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

        return $this->innerHtml($document, $body);
    }

    private function htmlBody(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return [$document, $document->getElementsByTagName('body')->item(0)];
    }

    private function safeRichText(string $html): array
    {
        [$document, $body] = $this->htmlBody(strip_tags($html,
            '<p><br><div><span><strong><b><em><i><u><s><mark><ol><ul><li><blockquote><pre><code><hr>'
            .'<h1><h2><h3><h4><a><table><thead><tbody><tr><th><td><figure><figcaption><img>'));
        foreach ($body->getElementsByTagName('*') as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $value = $attribute->value;
                $keep = match ($attribute->name) {
                    'src', 'alt' => $element->tagName === 'img',
                    'href' => $element->tagName === 'a' && preg_match('~\A(?:https?://|mailto:|#)~i', $value),
                    'class' => preg_match('/\Aql-(?:align-(?:center|right|justify)|indent-[1-8]|syntax)\z/', $value),
                    'colspan', 'rowspan' => in_array($element->tagName, ['td', 'th'], true) && preg_match('/\A[1-9]\d?\z/', $value),
                    default => false,
                };
                if (! $keep) {
                    $element->removeAttributeNode($attribute);
                }
            }
        }

        return [$document, $body];
    }

    private function innerHtml(DOMDocument $document, \DOMElement $body): string
    {
        return implode('', array_map(fn ($node) => $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    private function decodeImage(string $src, string $field = 'description'): array
    {
        $formatError = $field === 'description' ? __('Tempel gambar JPG atau PNG yang valid ke deskripsi.') : __('Tempel gambar JPG atau PNG yang valid ke keterangan.');
        if (! preg_match('#\Adata:image/(png|jpeg);base64,#i', $src, $match)) {
            $this->invalidImage($formatError, $field);
        }

        $contents = base64_decode(substr($src, strlen($match[0])), true);
        if ($contents === false || $contents === '') {
            $this->invalidImage($formatError, $field);
        }
        if (strlen($contents) > self::MAX_IMAGE_BYTES) {
            $this->imageLimitExceeded($field);
        }

        $info = @getimagesizefromstring($contents);
        $mime = 'image/'.strtolower($match[1]);
        if (! $info || $info['mime'] !== $mime || $info[0] * $info[1] > 25_000_000) {
            $this->invalidImage($formatError, $field);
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

    private function imageLimitExceeded(string $field = 'description'): never
    {
        $this->invalidImage($field === 'description'
            ? __('Maksimal 5 gambar dengan total ukuran 4 MB di deskripsi.')
            : __('Maksimal 5 gambar dengan total ukuran 4 MB di keterangan.'), $field);
    }

    private function invalidImage(string $message, string $field = 'description'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
