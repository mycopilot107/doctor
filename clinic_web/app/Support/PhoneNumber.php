<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Convert a stored mobile number to the digits-only international format
     * WhatsApp expects (e.g. "98765 43210" -> "919876543210"). Returns null
     * when the number cannot be a valid international number.
     */
    public static function toWhatsAppId(?string $mobile): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $mobile) ?? '';

        if ($digits === '') {
            return null;
        }

        $country = (string) config('services.whatsapp.default_country_code', '91');

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = $country.ltrim($digits, '0');
        } elseif (strlen($digits) === 10) {
            $digits = $country.$digits;
        }

        return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : null;
    }

    /**
     * Last ten digits, used to match inbound WhatsApp ids against stored
     * mobiles regardless of how they were formatted at registration.
     */
    public static function nationalSignificant(string $digits): string
    {
        return substr(preg_replace('/\D+/', '', $digits) ?? '', -10);
    }
}
