<?php
declare(strict_types=1);
namespace App\Core;
final class ResponseMetrics
{
    public static function headers(): void
    {
        if (PHP_SAPI==='cli' || headers_sent() || !isset($GLOBALS['request_started'])) return;
        $ms=(microtime(true)-$GLOBALS['request_started'])*1000;
        header('X-Response-Time: '.number_format($ms,2,'.',''));
        header('X-DB-Queries: '.CountedPDO::$queries);
        if ($ms>(float)(getenv('SLOW_MS')?:500)) {
            error_log(sprintf('МЕДЛЕННЫЙ ЗАПРОС %s %s %.2f ms SQL=%d',$_SERVER['REQUEST_METHOD'],parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),$ms,CountedPDO::$queries));
        }
    }
}
