"""Devanagari (Hindi / Marathi) place names in everyday English spelling:
रामपुर → Rampur, मोहनपुर → Mohanpur, कमला नगर → Kamla Nagar. The inherent
"a" is dropped at the end of a word and between a vowel and a consonant that
has its own vowel (the usual Hindi schwa-deletion rule)."""

CONS = {
    'क': 'k', 'ख': 'kh', 'ग': 'g', 'घ': 'gh', 'ङ': 'n',
    'च': 'ch', 'छ': 'chh', 'ज': 'j', 'झ': 'jh', 'ञ': 'n',
    'ट': 't', 'ठ': 'th', 'ड': 'd', 'ढ': 'dh', 'ण': 'n',
    'त': 't', 'थ': 'th', 'द': 'd', 'ध': 'dh', 'न': 'n',
    'प': 'p', 'फ': 'ph', 'ब': 'b', 'भ': 'bh', 'म': 'm',
    'य': 'y', 'र': 'r', 'ल': 'l', 'ळ': 'l', 'व': 'v',
    'श': 'sh', 'ष': 'sh', 'स': 's', 'ह': 'h',
    'क़': 'q', 'ख़': 'kh', 'ग़': 'gh', 'ज़': 'z', 'ड़': 'r', 'ढ़': 'rh', 'फ़': 'f', 'य़': 'y',
}
NUKTA = {'क': 'क़', 'ख': 'ख़', 'ग': 'ग़', 'ज': 'ज़', 'ड': 'ड़', 'ढ': 'ढ़', 'फ': 'फ़', 'य': 'य़'}
VOWELS = {'अ': 'a', 'आ': 'a', 'इ': 'i', 'ई': 'i', 'उ': 'u', 'ऊ': 'u', 'ऋ': 'ri',
          'ए': 'e', 'ऐ': 'ai', 'ओ': 'o', 'औ': 'au', 'ऑ': 'o', 'ऍ': 'e'}
MATRAS = {'ा': 'a', 'ि': 'i', 'ी': 'i', 'ु': 'u', 'ू': 'u', 'ृ': 'ri',
          'े': 'e', 'ै': 'ai', 'ो': 'o', 'ौ': 'au', 'ॉ': 'o', 'ॅ': 'e'}
VIRAMA, NUKTA_SIGN = '्', '़'
DIGITS = {chr(0x966 + i): str(i) for i in range(10)}
LABIALS = {'p', 'ph', 'b', 'bh', 'm'}


def is_devanagari(text):
    return any('ऀ' <= ch <= 'ॿ' for ch in text)


def _syllables(word):
    """[consonant or '', vowel or None (None = inherent a), nasal]"""
    out, i = [], 0
    chars = list(word)
    while i < len(chars):
        ch = chars[i]
        if i + 1 < len(chars) and chars[i + 1] == NUKTA_SIGN and ch in NUKTA:
            ch = NUKTA[ch]
            i += 1
        if ch in CONS:
            out.append([CONS[ch], None, ''])
            nxt = chars[i + 1] if i + 1 < len(chars) else ''
            if nxt == VIRAMA:
                out[-1][1] = ''
                i += 1
            elif nxt in MATRAS:
                out[-1][1] = MATRAS[nxt]
                i += 1
        elif ch in VOWELS:
            out.append(['', VOWELS[ch], ''])
        elif ch == 'ं' and out:
            out[-1][2] = 'N'
        elif ch == 'ँ' and out:
            out[-1][2] = 'n'
        elif ch == 'ः' and out:
            out[-1][2] = 'h'
        elif ch in DIGITS:
            out.append([DIGITS[ch], '', ''])
        elif ch.isascii() and ch.isalnum():
            out.append([ch, '', ''])
        i += 1
    return out


def word(text):
    syl = _syllables(text)
    if not syl:
        return ''
    # Right to left: drop the final inherent a (unless the word is one
    # letter), then any inherent a between a vowel and a consonant + vowel.
    n = len(syl)
    if n > 1 and syl[-1][1] is None and syl[-1][0] and not syl[-1][2]:
        syl[-1][1] = ''
    for k in range(n - 2, 0, -1):
        if syl[k][1] is None and not syl[k][2] and syl[k][0]:
            # After a vowel, or after a cluster (गोविन्दपुर → Govindpur).
            prev_has_vowel = syl[k - 1][1] != '' or (k >= 2 and syl[k - 2][1] != '')
            nxt = syl[k + 1]
            if prev_has_vowel and nxt[0] and nxt[1] != '':
                syl[k][1] = ''
    parts = []
    for k, (c, v, nasal) in enumerate(syl):
        v = 'a' if v is None else v
        if nasal == 'N':
            follow = syl[k + 1][0] if k + 1 < n else ''
            nasal = 'm' if follow in LABIALS else 'n'
        parts.append(c + v + nasal)
    out = ''.join(parts)
    return out[:1].upper() + out[1:]


def romanize(text):
    return ' '.join(w for w in (word(t) for t in text.replace('-', ' ').split()) if w)


if __name__ == '__main__':
    for sample in ['रामपुर', 'मोहनपुर', 'कमला नगर', 'बिलासपुर', 'सीतापुर', 'गाँव', 'चम्पारण', 'अकबरपुर',
                   'नवाबगंज', 'शाहजहाँपुर', 'खेड़ा', 'मुज़फ़्फ़रपुर', 'लक्ष्मीपुर', 'देवरिया', 'हरदोई', 'बड़ागाँव',
                   'सिकन्दरपुर', 'गोविन्दपुर', 'भरतपुर', 'जगदीशपुर', 'मानिकपुर', 'पटना', 'कटरा', 'इटावा']:
        print(sample, '→', romanize(sample))
