<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Values an administrator edits in the office. Anything not saved yet comes from config/office.php. */
class Setting extends Model
{
    public const MAIL = ['mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from'];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    /** @param array<string, string|null> $values */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    /** @return array<string, string|null> */
    public static function company(): array
    {
        $defaults = config('office.company');

        return [...$defaults, ...static::whereIn('key', array_keys($defaults))->pluck('value', 'key')->all()];
    }

    /** @return array{quotes: string|null, quotes_from: string|null, order_terms: string|null} */
    public static function purchasing(): array
    {
        $defaults = config('office.purchasing');

        return [...$defaults, ...static::whereIn('key', array_keys($defaults))->pluck('value', 'key')->all()];
    }

    /** @return array<string, string|null> hours, address and mailbox of support */
    public static function support(): array
    {
        $defaults = config('office.support.settings');

        return [...$defaults, ...static::whereIn('key', array_keys($defaults))->pluck('value', 'key')->all()];
    }

    /** @return array<string, string|null> mailbox of sales, and how fast campaigns go out */
    public static function crm(): array
    {
        $defaults = config('office.crm.settings');

        return [...$defaults, ...static::whereIn('key', array_keys($defaults))->pluck('value', 'key')->all()];
    }

    public static function twoFactor(): string
    {
        return static::whereKey('two_factor')->value('value') ?? config('office.two_factor');
    }

    /** A password that is kept to be used again, so it is encrypted and not hashed. */
    public static function secret(string $key): ?string
    {
        $value = static::whereKey($key)->value('value');

        return $value ? rescue(fn () => Crypt::decryptString($value), report: false) : null;
    }

    /** What visitors may see. Tax and bank details stay on invoices. */
    public static function publicCompany(): array
    {
        return array_diff_key(static::company(), array_flip(['tin', 'vrn', 'bank_details', 'leads_email']));
    }

    /** Uses the mail server saved in the office, when there is one, instead of the MAIL_* values in .env. */
    public static function applyMail(): void
    {
        $mail = static::whereIn('key', self::MAIL)->pluck('value', 'key');

        if (! $mail->get('mail_host')) {
            return;
        }

        try {
            $password = $mail->get('mail_password') ? Crypt::decryptString($mail['mail_password']) : null;
        } catch (DecryptException) {
            $password = null; // APP_KEY changed: the password has to be entered again.
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                ...config('mail.mailers.smtp'), 'url' => null,
                'scheme' => (int) $mail->get('mail_port') === 465 ? 'smtps' : 'smtp',
                'host' => $mail['mail_host'], 'port' => (int) $mail->get('mail_port', 587),
                'username' => $mail->get('mail_username'), 'password' => $password, 'timeout' => 15,
            ],
            'mail.from' => ['address' => $mail->get('mail_from') ?: config('mail.from.address'), 'name' => config('office.company.name')],
        ]);
    }

    /** With the "log" mailer, messages are only written to a file on the server. */
    public static function canSendMail(): bool
    {
        return config('mail.default') !== 'log' || static::whereKey('mail_host')->whereNotNull('value')->exists();
    }
}
