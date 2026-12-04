<?php

namespace App\Support;

/**
 * Job search typed in Hindi or Marathi. The job index is English, so
 * "प्लंबर", "नलसाजी" or "वेल्डर" found nothing while "plumber" found 15
 * (QA 4 Dec 2026). Known trade words become their English name
 * (config/trade_words_hi.php); any other Devanagari word is written in Roman
 * letters ("प्लंबर" → "plambar"), which the index's typo tolerance matches.
 */
class DevanagariQuery
{
    public static function toLatin(string $query): string
    {
        if (! preg_match('/\p{Devanagari}/u', $query)) {
            return $query;
        }

        $words = [];
        $rest = ' '.$query.' ';
        foreach ((array) config('trade_words_hi', []) as $hindi => $english) {
            if (mb_strpos($rest, (string) $hindi) !== false) {
                $words[] = (string) $english;
                $rest = str_replace((string) $hindi, ' ', $rest);
            }
        }

        // Filler words the index doesn't have ("काम चाहिए", "की नौकरी").
        $filler = ['काम', 'का', 'की', 'के', 'में', 'मे', 'नौकरी', 'जॉब', 'चाहिए', 'वाला', 'वाली', 'वाले', 'नोकरी', 'हवी', 'आहे'];

        foreach (preg_split('/\s+/u', trim($rest)) ?: [] as $token) {
            if ($token === '' || in_array($token, $filler, true)) {
                continue;
            }
            $words[] = preg_match('/\p{Devanagari}/u', $token) ? self::transliterate($token) : $token;
        }

        return trim(implode(' ', array_unique(array_filter($words))));
    }

    private const VOWELS = [
        'अ' => 'a', 'आ' => 'aa', 'इ' => 'i', 'ई' => 'ee', 'उ' => 'u', 'ऊ' => 'oo', 'ऋ' => 'ri',
        'ए' => 'e', 'ऐ' => 'ai', 'ओ' => 'o', 'औ' => 'au', 'ऑ' => 'o', 'ॲ' => 'e',
    ];

    private const MATRAS = [
        'ा' => 'a', 'ि' => 'i', 'ी' => 'ee', 'ु' => 'u', 'ू' => 'oo', 'ृ' => 'ri',
        'े' => 'e', 'ै' => 'ai', 'ो' => 'o', 'ौ' => 'au', 'ॉ' => 'o', 'ॅ' => 'e',
    ];

    private const CONSONANTS = [
        'क' => 'k', 'ख' => 'kh', 'ग' => 'g', 'घ' => 'gh', 'ङ' => 'n',
        'च' => 'ch', 'छ' => 'chh', 'ज' => 'j', 'झ' => 'jh', 'ञ' => 'n',
        'ट' => 't', 'ठ' => 'th', 'ड' => 'd', 'ढ' => 'dh', 'ण' => 'n',
        'त' => 't', 'थ' => 'th', 'द' => 'd', 'ध' => 'dh', 'न' => 'n',
        'प' => 'p', 'फ' => 'ph', 'ब' => 'b', 'भ' => 'bh', 'म' => 'm',
        'य' => 'y', 'र' => 'r', 'ल' => 'l', 'ळ' => 'l', 'व' => 'v',
        'श' => 'sh', 'ष' => 'sh', 'स' => 's', 'ह' => 'h',
        'क़' => 'q', 'ख़' => 'kh', 'ग़' => 'g', 'ज़' => 'z', 'ड़' => 'r', 'ढ़' => 'rh', 'फ़' => 'f',
    ];

    /**
     * Rough Hindi-style romanisation: a consonant carries "a" unless a vowel
     * sign or virama follows, and the last consonant drops it ("प्लंबर" →
     * "plambar", "मिस्त्री" → "mistri").
     */
    private static function transliterate(string $word): string
    {
        // Precomposed nukta letters first.
        $word = \Normalizer::normalize($word, \Normalizer::FORM_C) ?: $word;
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $count = count($chars);

        for ($i = 0; $i < $count; $i++) {
            $char = $chars[$i];
            if ($i + 1 < $count && $chars[$i + 1] === '़') {
                $char .= '़';
                $i++;
            }

            if (isset(self::CONSONANTS[$char])) {
                $out .= self::CONSONANTS[$char];
                $next = $chars[$i + 1] ?? null;
                if ($next === '्') {
                    $i++;
                } elseif ($next !== null && isset(self::MATRAS[$next])) {
                    $out .= self::MATRAS[$next];
                    $i++;
                } elseif ($next !== null) {
                    // The inherent "a"; the word's last consonant has none.
                    $out .= 'a';
                }
            } elseif (isset(self::VOWELS[$char])) {
                $out .= self::VOWELS[$char];
            } elseif (in_array($char, ['ं', 'ँ'], true)) {
                // "m" before p/b/m ("प्लंबर" → "plambar"), else "n".
                $out .= in_array($chars[$i + 1] ?? '', ['प', 'फ', 'ब', 'भ', 'म'], true) ? 'm' : 'n';
            } elseif ($char === 'ः') {
                $out .= 'h';
            } elseif (preg_match('/[0-9a-z]/i', $char)) {
                $out .= $char;
            } elseif (preg_match('/[०-९]/u', $char)) {
                $out .= (string) (mb_ord($char) - mb_ord('०'));
            }
        }

        return strtolower($out);
    }
}
