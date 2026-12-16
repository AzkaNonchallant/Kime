<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Konversi waktu antara zona pengguna dan penyimpanan UTC.
 *
 * Brief §9: timestamp disimpan UTC, ditampilkan di zona IANA pengguna, dan
 * tanggal murni (DATE) tidak pernah dikonversi.
 */
final class Clock
{
    public static function zone(?string $timeZone): string
    {
        return $timeZone ?: config('app.timezone');
    }

    /**
     * Ubah input waktu dari klien menjadi UTC siap simpan.
     *
     * Input tanpa offset dianggap waktu lokal pengguna, input ber-offset
     * dihormati apa adanya.
     */
    public static function toStorage(mixed $value, ?string $timeZone): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value, self::zone($timeZone))
            ->setTimezone(config('app.timezone'));
    }

    /**
     * Batas hari lokal pengguna, dikembalikan sebagai instant UTC.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayRange(string $date, ?string $timeZone): array
    {
        $day = CarbonImmutable::parse($date, self::zone($timeZone));

        return [
            $day->startOfDay()->setTimezone(config('app.timezone')),
            $day->endOfDay()->setTimezone(config('app.timezone')),
        ];
    }
}
