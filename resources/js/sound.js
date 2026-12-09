/*
 * Bangla / English / Banglish matching in the browser: "borishal", "barisal" and
 * "বরিশাল" sound the same. Ported from the owner's KarbarX (public/js/kx-sound-match.js,
 * the mirror of App\Support\Search\SoundKey). A key is only compared, never shown.
 */

const LATIN_JOINED = {
    chh: 'C', ch: 'C', kh: 'k', gh: 'g', jh: 'j', th: 't', dh: 'd',
    ph: 'f', bh: 'b', sh: 's', ck: 'k', qu: 'k', ee: 'i', oo: 'u', ou: 'u',
};
const LATIN = { q: 'k', x: 'ks', z: 'j', v: 'b', o: '' };
const BANGLA = {
    'ক্ষ': 'k', 'জ্ঞ': 'g', 'ওয়': 'w', '্য': '', 'ড়': 'r', 'ঢ়': 'r', 'য়': 'i',
    'অ': '', 'আ': 'a', 'া': 'a', 'ই': 'i', 'ঈ': 'i', 'ি': 'i', 'ী': 'i',
    'উ': 'u', 'ঊ': 'u', 'ু': 'u', 'ূ': 'u', 'ঋ': 'ri', 'ৃ': 'ri',
    'এ': 'e', 'ে': 'e', 'ঐ': 'i', 'ৈ': 'i', 'ও': '', 'ো': '', 'ঔ': 'u', 'ৌ': 'u',
    'ক': 'k', 'খ': 'k', 'গ': 'g', 'ঘ': 'g', 'ঙ': 'ng',
    'চ': 'c', 'ছ': 'c', 'জ': 'j', 'ঝ': 'j', 'য': 'j', 'ঞ': 'n',
    'ট': 't', 'ঠ': 't', 'ত': 't', 'থ': 't', 'ৎ': 't',
    'ড': 'd', 'ঢ': 'd', 'দ': 'd', 'ধ': 'd', 'ণ': 'n', 'ন': 'n',
    'প': 'p', 'ফ': 'f', 'ব': 'b', 'ভ': 'b', 'ম': 'm',
    'র': 'r', 'ল': 'l', 'শ': 's', 'ষ': 's', 'স': 's', 'হ': 'h', 'ং': 'ng',
};

/** PHP strtr() with an array: at each place the longest key wins. */
function translator(map) {
    const keys = Object.keys(map).sort((a, b) => b.length - a.length);
    const re = new RegExp(keys.map((k) => k.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'), 'g');

    return (s) => s.replace(re, (m) => map[m]);
}

const joined = translator(LATIN_JOINED);
const latin = translator(LATIN);
const bangla = translator(BANGLA);

/** Lower case, and ড় ঢ় য় written one way (letter + dot). */
export function plain(text) {
    return String(text ?? '').trim().toLowerCase()
        .replace(/ড়/g, 'ড়').replace(/ঢ়/g, 'ঢ়').replace(/য়/g, 'য়');
}

/** How a word sounds, in a few Latin letters. */
export function soundOf(word) {
    let w = plain(word);

    if (/[a-z]/.test(w)) {
        w = joined(w).replace(/c(?=[eiy])/g, 's').replace(/c/g, 'k').replace(/y/g, 'i');
        w = latin(w).replace(/C/g, 'c');
    }

    return bangla(w).replace(/[^a-z]/g, '').replace(/(.)\1+/g, '$1');
}

const consonants = (key) => key.replace(/[aeiu]/g, '').replace(/(.)\1+/g, '$1');
const isBangla = (word) => /[ঀ-৿]/.test(word);

function analyse(word) {
    const k = soundOf(word);

    return { k, bare: k.replace(/a/g, ''), cons: consonants(k), bn: isBangla(word) };
}

/** KarbarX's "sure" rules (same sound, same without "a", still typing, same consonants across scripts), plus a consonant prefix. */
function soundsLike(t, o) {
    if (t.k.length < 2 || o.k.length < 2) {
        return false;
    }

    return o.k === t.k
        || (t.k.length >= 3 && t.bare.length >= 2 && o.bare === t.bare)
        || (t.k.length >= 3 && o.k.startsWith(t.k))
        || (t.bare.length >= 3 && o.bare.startsWith(t.bare))
        || (o.bn !== t.bn && t.cons.length >= 3 && o.cons === t.cons)
        /* OtitBD: still typing with loose vowels ("bakor" → Bakerganj). */
        || (t.cons.length >= 3 && o.cons.startsWith(t.cons));
}

const words = (text) => plain(text).split(/[^\p{L}\p{M}\p{N}]+/u).filter(Boolean);

/**
 * Does the text answer what was typed? Every typed word must start a word of the
 * text as typed, or sound like one of its words.
 */
export function heard(term, text) {
    const typed = words(term);

    if (typed.length === 0) {
        return true;
    }

    const own = words(text);
    const sounds = own.map(analyse);

    return typed.every((word) => {
        if (own.some((w) => w.startsWith(word))) {
            return true;
        }

        const t = analyse(word);

        return sounds.some((o) => soundsLike(t, o));
    });
}
