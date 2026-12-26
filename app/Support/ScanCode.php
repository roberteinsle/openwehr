<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds the record of a scanned or typed code. The exact code always wins; in the second round of
 * the ScanRegistry ($loose) upper and lower case are the same, as long as only one record fits.
 */
class ScanCode
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    public static function find(Builder $query, string $code, bool $loose = false): ?Model
    {
        if (! $loose) {
            return $query->where('code', $code)->first();
        }
        $matches = $query->whereRaw('lower(code) = lower(?)', [$code])->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** Our QR labels hold the whole /i/{code} address, which a hand scanner types into the field; barcodes only the code */
    public static function fromLabel(string $text): string
    {
        $code = preg_match('~/i/([^/?#]+)~', $text, $match) ? rawurldecode($match[1]) : $text;

        return mb_substr(trim(mb_scrub($code)), 0, 200);
    }
}
