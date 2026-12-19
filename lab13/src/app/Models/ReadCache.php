<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class ReadCache
{
    public static function classes(array $filters, ?int $trainer, ?int $page, int $limit): array
    {
        ksort($filters);
        $scope = [actor()['role'], $trainer, actor()['client_id']];
        $params = hash('sha256', json_encode([$scope, $filters, $page, $limit], JSON_THROW_ON_ERROR));
        $version = Cache::version('classes:list:version');
        $result = Cache::remember("classes:list:v$version:$params", self::ttl(30),
            fn() => (new ClassRepository())->page($filters, $trainer, $page, $limit));
        $now = self::localTime();
        foreach ($result['rows'] as &$row) self::refreshUpcoming($row, $now);
        return $result;
    }

    public static function card(int $id, ?int $client): array
    {
        $trainerVersion = Cache::version('trainers:version');
        $cardVersion = Cache::version("classes:item:$id:version");
        $scope = $client === null ? 'shared' : "client:$client";
        $row = Cache::remember("classes:item:$id:t$trainerVersion:v$cardVersion:$scope", self::ttl(30),
            fn() => (new ClassRepository())->find($id, $client));
        self::refreshUpcoming($row, self::localTime());
        return $row;
    }

    public static function trainers(): array
    {
        $version = Cache::version('trainers:version');
        return Cache::remember("trainers:all:v$version", self::ttl(180),
            fn() => (new PeopleRepository('trainers'))->all());
    }

    public static function classChanged(int $id): void
    {
        Cache::bump("classes:item:$id:version");
        Cache::bump('classes:list:version');
    }

    public static function trainersChanged(): void
    {
        Cache::bump('trainers:version');
        Cache::bump('classes:list:version');
    }

    private static function localTime(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow')))->format('Y-m-d H:i');
    }

    private static function refreshUpcoming(array &$row, string $now): void
    {
        $row['upcoming'] = $row['status'] === 'active' && $row['date'] . ' ' . $row['startTime'] > $now;
    }

    private static function ttl(int $base): int
    {
        // Дополнительное задание: записи, созданные вместе, истекают в разное время.
        return $base + random_int(0, intdiv($base * 15, 100));
    }
}
