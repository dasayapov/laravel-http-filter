<?php

namespace Dasayapov\LaravelHttpFilter\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Не допускает попадания паролей и токенов в кэш, базу и логи
 */
class SensitiveData
{
    const MASK = '***';

    /**
     * Если в опубликованном конфиге нет списка
     */
    const DEFAULT_KEYS = [
        'password', 'passwd', 'pwd', 'token', 'secret', 'api_key', 'apikey',
        'authorization', 'signature', 'code', 'otp', 'pin', 'card', 'cvv', 'cvc',
    ];

    /**
     * Параметры запроса для сохранения, null - сохранение выключено
     */
    public static function input(Request $request): ?array
    {
        if (!config('http_filter.requests.input.enabled', false)) {
            return null;
        }

        return self::maskArray((array) $request->input());
    }

    /**
     * Адрес без query-строки, секретные параметры маршрута замаскированы.
     * Параметры маршрута известны только после обработки запроса
     */
    public static function url(Request $request): string
    {
        $url = explode('?', $request->getRequestUri(), 2)[0];

        $route = $request->route();
        if (is_object($route) && $route->hasParameters()) {
            foreach ($route->originalParameters() as $key => $value) {
                if (is_string($value) && $value !== '' && self::isSensitive($key)) {
                    $url = str_replace([$value, rawurlencode($value)], self::MASK, $url);
                }
            }
        }

        return mb_substr($url, 0, 255);
    }

    /**
     * Текст исключения не пишется: в ошибке базы Laravel подставляет значения в SQL
     */
    public static function logError(Throwable $e): void
    {
        Log::error('http-filter: ошибка обработки запроса', [
            'exception' => get_class($e),
            'code'      => $e->getCode(),
            'at'        => $e->getFile() . ':' . $e->getLine(),
        ]);
    }

    private static function maskArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (self::isSensitive($key)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = self::maskArray($value);
            } elseif (is_string($value)) {
                $data[$key] = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            }
        }

        return $data;
    }

    private static function isSensitive($key): bool
    {
        return Str::contains((string) $key, config('http_filter.requests.input.mask', self::DEFAULT_KEYS), true);
    }
}
