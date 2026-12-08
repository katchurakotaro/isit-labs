<?php
declare(strict_types=1);

namespace App\Models;

final class FitnessStore
{
    private string $file;
    private string $seed;

    public function __construct()
    {
        $this->seed = BASE_PATH . '/storage/seed.json';
        $this->file = getenv('ISIT6_STORAGE') ?: BASE_PATH . '/storage/fitness.json';
    }

    public function read(): array
    {
        return $this->locked(LOCK_SH, fn() => $this->load());
    }

    public function change(callable $mutation): mixed
    {
        return $this->locked(LOCK_EX, function () use ($mutation) {
            $data = $this->load();
            $result = $mutation($data);
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
            $temporary = tempnam(dirname($this->file), 'fit-');
            if ($temporary === false) throw new \RuntimeException('Cannot create data file');
            try {
                if (file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $this->file)) {
                    throw new \RuntimeException('Cannot replace data file');
                }
            } finally {
                if (is_file($temporary)) unlink($temporary);
            }
            return $result;
        });
    }

    private function locked(int $mode, callable $operation): mixed
    {
        $lock = fopen($this->file . '.lock', 'c');
        if ($lock === false) throw new \RuntimeException('Cannot open storage lock');
        try {
            if (!flock($lock, $mode)) throw new \RuntimeException('Cannot lock storage');
            return $operation();
        } finally {
            fclose($lock);
        }
    }

    private function load(): array
    {
        if (is_file($this->file)) {
            return json_decode(file_get_contents($this->file), true, 512, JSON_THROW_ON_ERROR);
        }
        $data = json_decode(file_get_contents($this->seed), true, 512, JSON_THROW_ON_ERROR);
        $today = new \DateTimeImmutable('today');
        $date = static fn(int $offset) => $today->modify(sprintf('%+d days', $offset))->format('Y-m-d');
        foreach ($data['schedule'] as &$slot) {
            $slot['date'] = $date($slot['dayOffset']);
            unset($slot['dayOffset']);
        }
        unset($slot);
        foreach ($data['memberships'] as &$pass) {
            $pass['startDate'] = $date($pass['startOffset']);
            $pass['endDate'] = $date($pass['endOffset']);
            unset($pass['startOffset'], $pass['endOffset']);
        }
        unset($pass);
        foreach ($data['bookings'] as &$booking) {
            $booking['createdAt'] = $date($booking['dayOffset']) . 'T09:00:00+03:00';
            unset($booking['dayOffset']);
        }
        return $data;
    }
}
