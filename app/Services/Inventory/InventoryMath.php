<?php

namespace App\Services\Inventory;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Aritmetika decimal FT-07/FT-08.
 *
 * Seluruh nilai uang dan kuantitas dihitung dengan Brick\Math; tidak ada
 * `float` atau `double` di jalur ini. Aturan pembulatan mengikuti keputusan
 * Project Owner (2026-12-06):
 *
 * - HALF_UP secara konsisten.
 * - Biaya per unit (HPP) pada skala 8.
 * - Nilai persediaan dan `value_delta` pada skala 4.
 *
 * `inventory_value` adalah sumber kebenaran nilai persediaan. HPP berjalan
 * diturunkan darinya, tidak pernah dihitung ulang lalu dipakai untuk
 * menentukan nilai.
 */
final class InventoryMath
{
    /** Skala kuantitas pada ERD (`numeric(20,6)`). */
    public const QTY_SCALE = 6;

    /** Skala nilai persediaan (`numeric(20,4)`). */
    public const VALUE_SCALE = 4;

    /** Skala biaya per unit (`numeric(24,8)`). */
    public const UNIT_COST_SCALE = 8;

    public const MODE = RoundingMode::HalfUp;

    /**
     * Mengubah nilai masukan menjadi BigDecimal tanpa melewati float.
     *
     * Nilai dari request berupa string; `numeric` Laravel sudah menjamin
     * bentuknya angka. Casting ke float dilarang karena kehilangan digit.
     */
    public static function of(string|int|float|BigDecimal|BigRational $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }

        if ($value instanceof BigRational) {
            return BigDecimal::of($value)->toScale(self::UNIT_COST_SCALE, self::MODE);
        }

        if (is_float($value)) {
            // Hanya untuk data lama yang sudah tersimpan sebagai float. Bentuk
            // string memakai representasi terpendek agar tidak menambah derau.
            return BigDecimal::of((string) $value);
        }

        return BigDecimal::of((string) $value);
    }

    /**
     * Kuantitas pada skala kolom, HALF_UP.
     */
    public static function qty(string|int|float|BigDecimal $value): BigDecimal
    {
        return self::of($value)->toScale(self::QTY_SCALE, self::MODE);
    }

    /**
     * Nilai persediaan / value_delta pada skala kolom, HALF_UP.
     */
    public static function value(string|int|float|BigDecimal $value): BigDecimal
    {
        return self::of($value)->toScale(self::VALUE_SCALE, self::MODE);
    }

    /**
     * Biaya per unit pada skala kolom, HALF_UP.
     */
    public static function unitCost(string|int|float|BigDecimal $value): BigDecimal
    {
        return self::of($value)->toScale(self::UNIT_COST_SCALE, self::MODE);
    }

    /**
     * HPP berjalan dari nilai dan kuantitas.
     *
     * Mengembalikan nol saat kuantitas nol atau negatif: pembagian dengan
     * penyebut nol tidak didefinisikan, dan nilai yang tersisa setelah
     * kuantitas habis sudah diserap mutasi terakhir.
     *
     * `dividedBy()` dipakai, bukan `exactlyDividedBy()`: pembagian nilai
     * persediaan dengan kuantitas hampir selalu tidak berakhir (mis.
     * 100 / 3), dan `exactlyDividedBy()` melempar Error untuk kasus itu.
     */
    public static function averageCost(BigDecimal $value, BigDecimal $quantity): BigDecimal
    {
        if ($quantity->isLessThanOrEqualTo(0)) {
            return BigDecimal::zero()->toScale(self::UNIT_COST_SCALE);
        }

        return $value->toScale(self::VALUE_SCALE, self::MODE)
            ->dividedBy($quantity->toScale(self::QTY_SCALE, self::MODE), self::UNIT_COST_SCALE, self::MODE);
    }

    /**
     * Nilai keluar untuk sejumlah kuantitas.
     *
     * Saat pengeluaran menghabiskan seluruh kuantitas, seluruh nilai yang
     * tersisa diserap agar `inventory_value` tepat nol dan total
     * `value_delta` ledger tetap sama dengan nilai persediaan.
     */
    public static function outgoingValue(BigDecimal $quantity, BigDecimal $amount, BigDecimal $value, BigDecimal $unitCost): BigDecimal
    {
        if ($quantity->isEqualTo($amount)) {
            return $value->toScale(self::VALUE_SCALE, self::MODE);
        }

        return $unitCost->multipliedBy($quantity)->toScale(self::VALUE_SCALE, self::MODE);
    }
}
