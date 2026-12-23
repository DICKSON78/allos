<?php

namespace App\Support;

/** A short name for a browser, such as "Chrome on Windows". */
class Device
{
    private const BROWSERS = ['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari'];

    private const SYSTEMS = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];

    public static function name(?string $agent): string
    {
        $find = function (array $list) use ($agent) {
            foreach ($list as $sign => $name) {
                if (str_contains((string) $agent, $sign)) {
                    return $name;
                }
            }

            return null;
        };
        $browser = $find(self::BROWSERS) ?? 'Unknown browser';
        $system = $find(self::SYSTEMS);

        return $system ? "{$browser} on {$system}" : $browser;
    }
}
