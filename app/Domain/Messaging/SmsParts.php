<?php

namespace App\Domain\Messaging;

/** How many SMS a text is charged as: 160 letters in one, 70 as soon as it holds one Bangla letter or a sign such as ৳. */
final class SmsParts
{
    private const BASIC = '@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'."\n\r";

    /** These take the room of two letters. */
    private const DOUBLE = '^{}\\[~]|€';

    public static function count(string $text): int
    {
        $length = 0;
        foreach (mb_str_split($text) as $letter) {
            if (mb_strpos(self::BASIC, $letter) !== false) {
                $length++;
            } elseif (mb_strpos(self::DOUBLE, $letter) !== false) {
                $length += 2;
            } else {
                $length = intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);

                return $length <= 70 ? 1 : (int) ceil($length / 67);
            }
        }

        return $length <= 160 ? 1 : (int) ceil($length / 153);
    }

    public static function isPlain(string $text): bool
    {
        foreach (mb_str_split($text) as $letter) {
            if (mb_strpos(self::BASIC.self::DOUBLE, $letter) === false) {
                return false;
            }
        }

        return true;
    }
}
