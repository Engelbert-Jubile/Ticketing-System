<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\SecurityPolicy;
use App\Support\UserUnitOptions;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SimpleXMLElement;
use Spatie\Permission\Models\Role;
use ZipArchive;

class ImportDummyAccounts extends Command
{
    use ConfirmableTrait;

    protected $signature = 'tickme:import-dummy {file : File XLSX registrasi Tickme}
        {--apply : Simpan baris yang lolos validasi}';

    protected $description = 'Periksa akun dummy dan unit tanpa mengubah akun yang sudah ada';

    private const HEADER = ['Username', 'First Name', 'Last Name', 'Email', 'Unit/Plant', 'Password', 'Confirm Password'];

    public function handle(): int
    {
        $rows = $this->readWorkbook($this->argument('file'));
        $accepted = [];
        $issues = [];
        $reserved = array_fill_keys(array_map(fn ($row) => strtolower(trim($row[0])), $rows), true);
        $names = [];
        $emails = [];
        foreach ($rows as $number => $row) {
            [$username, $first, $last, $email, $unit, $password, $confirmation] = $row;
            $email = strtolower(trim($email));
            $originalName = trim($username);
            $username = $originalName;
            $alias = false;
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && preg_match('/@(gmail\.com|kftd\.biz)$/', $email)) {
                $email = 'tickme-test-'.substr(hash('sha256', $email), 0, 12).'@kftd.co.id';
                $alias = true;
            }
            if ($username !== '' && mb_strlen($username) <= 10 && isset($names[strtolower($username)])) {
                $suffix = 2;
                do {
                    $username = mb_substr($originalName, 0, 10 - strlen((string) $suffix)).$suffix++;
                } while (isset($reserved[strtolower($username)]));
                $reserved[strtolower($username)] = true;
            }
            $names[strtolower($username)] = true;
            $unit = $this->resolveUnit(trim($unit));
            $data = [
                'username' => $username,
                'first_name' => trim($first),
                'last_name' => trim($last) ?: null,
                'email' => $email,
                'unit' => $unit,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ];

            $validator = validator($data, SecurityPolicy::registrationRules());
            $errors = $validator->errors()->keys();
            if (isset($emails[$email])) {
                $errors[] = 'email duplikat';
            }
            $emails[$email] = true;
            if ($errors) {
                foreach ($errors as $error) {
                    $issues[$error][] = $number;
                }

                continue;
            }

            if ($alias) {
                $this->line("Baris {$number} — alias {$email}");
            }
            if ($username !== $originalName) {
                $this->line("Baris {$number} — username {$username}");
            }
            $accepted[$number] = $validator->validated();
        }

        foreach ($issues as $field => $numbers) {
            $this->warn($field.' ('.count($numbers).') — baris '.implode(', ', $numbers));
        }
        foreach (array_count_values(array_column($accepted, 'unit')) as $unit => $total) {
            $this->line($unit.' — '.$total);
        }
        $this->info(count($accepted).' dari '.count($rows).' akun siap diimpor.');
        if (! $accepted) {
            return self::FAILURE;
        }
        if (! $this->option('apply')) {
            $this->line('Simulasi selesai. Tambahkan --apply untuk menyimpan.');

            return self::SUCCESS;
        }

        if (! $this->confirmToProceed('Impor akun dummy ke database '.DB::connection()->getDatabaseName().'. Pastikan ini database pengujian.')) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($accepted) {
            $role = Role::findOrCreate('user', 'web');
            foreach ($accepted as $data) {
                $user = new User($data);
                $user->dummy_import_email = $data['email'];
                $user->saveOrFail();
                $user->assignRole($role);
            }
        });
        $this->info(count($accepted).' akun dummy dibuat. Pengaturan OTP di Settings > Security berlaku global.');

        return self::SUCCESS;
    }

    private function resolveUnit(string $label): string
    {
        $label = match (strtolower($label)) {
            'penjualan cabang' => 'UNIT PENJUALAN',
            'logistik cabang' => 'UNIT LOGISTIK',
            default => $label,
        };

        foreach (UserUnitOptions::assignableValues() as $unit) {
            if (strcasecmp($unit, $label) === 0 || strcasecmp($unit, 'UNIT '.$label) === 0) {
                return $unit;
            }
        }

        return $label;
    }

    private function readWorkbook(string $path): array
    {
        $zip = new ZipArchive;
        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('File XLSX tidak bisa dibuka.');
        }

        try {
            $strings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml($zip, 'xl/sharedStrings.xml')->si as $item) {
                    $strings[] = (string) $item->t;
                }
            }
            $sheet = $this->xml($zip, 'xl/worksheets/sheet1.xml');
        } finally {
            $zip->close();
        }

        $rows = [];
        $number = 0;
        foreach ($sheet->sheetData->row as $row) {
            $number = isset($row['r']) ? (int) $row['r'] : $number + 1;
            $values = array_fill_keys(range('A', 'G'), '');
            $column = 'A';
            foreach ($row->c as $cell) {
                if (isset($cell['r'])) {
                    $column = rtrim((string) $cell['r'], '0123456789');
                }
                if (! isset($values[$column])) {
                    break;
                }
                if (isset($cell->f)) {
                    throw new RuntimeException('Gunakan nilai tanpa rumus pada baris '.$number);
                }
                $values[$column] = match ((string) $cell['t']) {
                    's' => $strings[(int) $cell->v] ?? '',
                    'inlineStr' => (string) $cell->is->t,
                    default => (string) $cell->v,
                };
                $column++;
            }
            if (array_filter($values, 'strlen')) {
                $rows[$number] = array_values($values);
            }
        }
        if (($rows[1] ?? []) !== self::HEADER) {
            throw new RuntimeException('Kolom A–G harus berurutan sesuai format registrasi Tickme.');
        }
        unset($rows[1]);

        return $rows;
    }

    private function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $xml = $zip->getFromName($entry, 4 * 1024 * 1024);
        if (! $xml || str_contains($xml, '<!DOCTYPE')) {
            throw new RuntimeException('Struktur XLSX tidak valid.');
        }

        return new SimpleXMLElement($xml, LIBXML_NONET);
    }
}
