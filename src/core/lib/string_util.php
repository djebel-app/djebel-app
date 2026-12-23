<?php
/**
 * String related functions
 */
class Dj_App_String_Util
{
    /**
     * Dj_App_String_Util::trim();
     * Trims whitespace and optionally extra characters from string or array.
     *
     * @param string|array $data String or array to trim
     * @param string|array $extra_chars Extra characters to trim (string or array of chars)
     * @return string|array Trimmed data
     * Ideas gotten from: http://www.jonasjohn.de/snippets/php/trim-array.htm
     */
    public static function trim($data, $extra_chars = '') {
        if ( is_scalar( $data ) ) {
            if (strpos($data, "\0") !== false) {
                $data = str_replace( "\0", '', $data );
            }

            // Build character mask for trim
            $char_mask = " \t\n\r\0\x0B";

            if (!empty($extra_chars)) {
                if (is_array($extra_chars)) {
                    $extra_chars = implode('', $extra_chars);
                }

                $char_mask .= $extra_chars;
            }

            $data = trim( $data, $char_mask );
        } elseif (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = Dj_App_String_Util::trim($value, $extra_chars);
            }
        }

        return $data; // not sure what to do with this thing.
    }

    /**
     * Check if a string contains a substring (case-insensitive).
     * Uses str_contains() when available (PHP 8+), falls back to strpos().
     * Dj_App_String_Util::contains();
     *
     * @param string $haystack
     * @param string $needle
     * @return bool
     */
    public static function contains($haystack, $needle) {
        if (empty($haystack) || empty($needle)) {
            return false;
        }

        $needle = strtolower($needle);
        $haystack = strtolower($haystack);

        if (function_exists('str_contains')) {
            $result = str_contains($haystack, $needle);
            return $result;
        }

        $result = strpos($haystack, $needle) !== false;

        return $result;
    }

    /**
     * Format a string to camelCase
     * Dj_App_String_Util::toCamelCase();
     */
    public static function toCamelCase($str)
    {
        $str = Dj_App_String_Util::formatKey($str);

        if (empty($str)) {
            return '';
        }

        $str = str_replace('_', ' ', $str);
        $str = ucwords($str);
        $str = lcfirst($str);
        $str = str_replace(' ', '', $str);

        return $str;
    }

    /**
     * Converts text to nicely_formatted_key
     * Dj_App_String_Util::formatKey();
     * @param string $str
     * @return string
     * Ideas gotten from: http://www.jonasjohn.de/snippets/php/trim-array.htm
     */
    public static function formatKey($str)
    {
        if (empty($str)) {
            return '';
        }

        // substr() also turns a number into the text the char loop below reads by offset, so only
        // a string short enough skips it: 4.5 must become '4.5' before the loop, not stay a float
        if (!is_string($str) || (strlen($str) > 64)) {
            $str = substr($str, 0, 64); // let's work with small strings
        }

        // One scan for the four chars instead of str_replace()'s four passes: most keys have none
        if (strpbrk($str, "-:/\0") !== false) {
            $replace_chars = [ '-', ':', '/', "\0", ];
            $str = str_replace($replace_chars, '_', $str);
        }

        // check if it's alphanumeric before doing anything more resource intensive
        if (!Dj_App_String_Util::isAlphaNumericExt($str)) {
            // Keep alphanumeric chars, replace non-alphanumeric with _, prevent consecutive underscores
            $len = strlen($str);
            $chars = [];

            for ($i = 0; $i < $len; $i++) {
                $char = $str[$i];

                // Hot path: most chars are alphanumeric — append and move on, nothing
                // else is computed.
                if (ctype_alnum($char)) {
                    $chars[] = $char;
                    continue;
                }

                // '_' and any junk char both become a single '_' — skip when the
                // previous APPENDED char is already '_'. $chars can be shorter than $i
                // (skipped chars don't append), so read the END of $chars, never
                // $chars[$i - 1].
                $chars_count = count($chars);
                $prev_char = empty($chars_count) ? '' : $chars[$chars_count - 1];

                if ($prev_char == '_') {
                    continue;
                }

                $chars[] = '_';
            }

            $str = implode('', $chars);
        }

        $str = Dj_App_String_Util::trim($str, '_');
        $str = strtolower($str);

        return $str;
    }

    /**
     * Splits a buffer on the common list separators — comma, pipe, semicolon and
     * whitespace — into a trimmed, de-duplicated array; empty entries are dropped.
     * Polymorphic like [trim]: an ARRAY splits each element and merges the results,
     * so mixed specs (['a,b', 'c']) need no pre-splitting by the caller.
     * Dj_App_String_Util::splitOnSeparators();
     * @param string|array $buff
     * @return array
     * @throws Dj_App_Validation_Exception when $buff is neither scalar nor array
     */
    public static function splitOnSeparators($buff)
    {
        // Null is nothing to split. NOT an empty() test — that would take '0' with it, and a
        // caller naming the item '0' means it just as much as any other name.
        if (is_null($buff)) {
            return [];
        }

        if (is_array($buff)) {
            if (empty($buff)) {
                return [];
            }

            $items = [];

            foreach ($buff as $one_buff) {
                $one_items = Dj_App_String_Util::splitOnSeparators($one_buff);
                $items = array_merge($items, $one_items);
            }

            $items = array_unique($items);
            $items = array_values($items);

            return $items;
        }

        if (!is_scalar($buff)) {
            $buff_type = is_object($buff) ? get_class($buff) : gettype($buff);

            throw new Dj_App_Validation_Exception('splitOnSeparators buffer must be scalar or array', ['type' => $buff_type]);
        }

        // Length, not empty(), for the same reason as above — '' and false have nothing to
        // split, while '0' is a one-item list.
        if (strlen($buff) == 0) {
            return [];
        }

        // FAST PATH: strpbrk scans once — no separator anywhere means the answer
        // is the single trimmed item, skipping the replace/explode machinery.
        if (strpbrk($buff, Dj_App_String_Util::SPLIT_SEPARATOR_CHARS) === false) {
            $item = Dj_App_String_Util::trim($buff);

            if (!strlen($item)) {
                return [];
            }

            return [ $item, ];
        }

        $separator_chars = str_split(Dj_App_String_Util::SPLIT_SEPARATOR_CHARS);
        $buff = str_replace($separator_chars, ',', $buff);

        $items = explode(',', $buff);
        $items = Dj_App_String_Util::trim($items);

        // Filtered on LENGTH rather than truthiness: a bare array_filter() drops '0' along with
        // the blanks left by 'a,,b', so 'a, 0, b' silently came back two items long.
        $items = array_filter($items, 'strlen');
        $items = array_unique($items);
        $items = array_values($items);

        return $items;
    }

    /**
     * Match a value against a glob pattern: exact, starts-with ("val*"), ends-with ("*val"),
     * contains ("*val*"), or a pipe-OR list ("a|b|c" — matches if any alternative does). "*"
     * alone matches anything.
     * Dj_App_String_Util::matchesPattern('development', 'dev*');
     * @param string $value
     * @param string $pattern
     * @return bool
     * @throws Dj_App_Validation_Exception when $value or $pattern is not scalar
     */
    public static function matchesPattern($value, $pattern)
    {
        if (!is_scalar($value)) {
            $value_type = gettype($value);

            throw new Dj_App_Validation_Exception('matchesPattern value must be scalar', ['type' => $value_type]);
        }

        if (!is_scalar($pattern)) {
            $pattern_type = gettype($pattern);

            throw new Dj_App_Validation_Exception('matchesPattern pattern must be scalar', ['type' => $pattern_type]);
        }

        $value = (string) $value;
        $pattern = (string) $pattern;

        // Pipe = OR: "dev|staging" matches if any alternative matches.
        $has_pipe = strpos($pattern, '|') !== false;

        if ($has_pipe) {
            $alternatives = explode('|', $pattern);
            $alternatives = Dj_App_String_Util::trim($alternatives);

            foreach ($alternatives as $alternative) {
                if (Dj_App_String_Util::matchesPattern($value, $alternative)) {
                    return true;
                }
            }

            return false;
        }

        $has_leading_star = strpos($pattern, '*') === 0;
        $last_char = substr($pattern, -1);
        $has_trailing_star = $last_char == '*';
        $needle = trim($pattern, '*');

        // "*val*" = contains.
        if ($has_leading_star && $has_trailing_star) {
            if (str_contains($value, $needle)) {
                return true;
            }
        } elseif ($has_trailing_star) {
            // "val*" = starts with.
            if (str_starts_with($value, $needle)) {
                return true;
            }
        } elseif ($has_leading_star) {
            // "*val" = ends with.
            if (str_ends_with($value, $needle)) {
                return true;
            }
        } elseif ($value === $pattern) {
            // No wildcards = exact match.
            return true;
        }

        return false;
    }

    /**
     * Dj_App_String_Util::isAlphaNumeric();
     * Strict alphanumeric check (a-z, A-Z, 0-9 only — no underscores, no dashes).
     * Accepts any scalar input — int 42 is treated the same as string '42'.
     * @param string|int|float|bool $str
     * @return bool
     */
    public static function isAlphaNumeric($str)
    {
        if (empty($str) || !is_scalar($str)) {
            return false;
        }

        $str = (string) $str;

        return ctype_alnum($str);
    }

    /**
     * Dj_App_String_Util::isAlphaNumericExt();
     * a-z, A-Z, 0-9 plus extra allowed chars (default: _ and -).
     * Accepts any scalar input — int 42 is treated the same as string '42'.
     * Something alphanumeric must be left once the extra chars are taken out, and that is not
     * a lone 0: '__', '0' and '_0' are refused, '00' and 'a_0' pass.
     * @param string|int|float|bool $str
     * @param array|string $extra_chars Extra chars to allow. Default [ '_', '-', ]. Pass '_' or ['_'] for underscore only, [] for strict alphanumeric.
     * @return bool
     */
    public static function isAlphaNumericExt($str, $extra_chars = [ '_', '-', ])
    {
        if (empty($str) || !is_scalar($str)) {
            return false;
        }

        $str = (string) $str;

        // The default extras check against a ready mask. Other extras would need their mask built
        // on each call, which measured slower than taking the extras out, so they do that.
        // Strict: with == the list [ true, true ] matches too, and on PHP 7.4 [ 0, 0 ].
        // [ '-', '_' ] takes the path below with the same answers and measured as fast; matching
        // it here as well cost every other list about 30 ns.
        if ($extra_chars === [ '_', '-', ]) {
            $str_len = strlen($str);
            $allowed_len = strspn($str, Dj_App_String_Util::ID_CHARS);

            if ($allowed_len != $str_len) {
                return false;
            }

            // Only extra chars and zeros: valid when two or more zeros are left once the extras go
            $extra_zero_len = strspn($str, '_-0');

            if ($extra_zero_len == $str_len) {
                $zero_count = substr_count($str, '0');
                $is_valid = $zero_count > 1;

                return $is_valid;
            }

            return true;
        }

        $extra_chars = (array) $extra_chars;
        $clean = str_replace($extra_chars, '', $str);

        if (empty($clean)) {
            return false;
        }

        $is_valid = ctype_alnum($clean);

        return $is_valid;
    }

    /**
     * Dj_App_String_Util::isEmail();
     * Validates an email address using PHP's filter_var with FILTER_VALIDATE_EMAIL.
     * Accepts any scalar input — non-scalar / empty input returns false.
     * @param scalar $str
     * @return bool
     */
    public static function isEmail($str)
    {
        if (empty($str) || !is_scalar($str)) {
            return false;
        }

        $str = (string) $str;
        $filtered = filter_var($str, FILTER_VALIDATE_EMAIL);
        $is_valid = !empty($filtered);

        return $is_valid;
    }

    /**
     * Dj_App_String_Util::sanitizeAlphaNumericExt();
     * Replaces any char NOT in (alphanumeric + $extra_chars) with $replacement.
     * Fast-paths the common case where the input is already clean — skips the
     * regex entirely. The compiled regex pattern is cached per (extra_chars, replacement)
     * combination so repeat calls are pattern-build-free.
     *
     * Use this anywhere you'd write the pattern:
     *   if (!isAlphaNumericExt($str, $extra_chars)) {
     *       $str = preg_replace('#[^a-z\d'.$extra_chars_escaped.']+#i', $replacement, $str);
     *   }
     * The base class is [a-z\d] with the i flag, NOT \w — \w always includes the
     * underscore, so it would keep underscores even when they aren't in $extra_chars.
     *
     * @param string|int|float|bool $str
     * @param array|string $extra_chars Extra chars to allow. Default [ '_', '-', ].
     * @param string $replacement Replacement char/string for runs of bad chars. Default '_'.
     * @return string Sanitized string. Empty string for non-scalar/empty input.
     */
    public static function sanitizeAlphaNumericExt($str, $extra_chars = [ '_', '-', ], $replacement = '_')
    {
        if (empty($str) || !is_scalar($str)) {
            return '';
        }

        $str = (string) $str;

        // Fast path: already clean → return as-is, no regex.
        if (Dj_App_String_Util::isAlphaNumericExt($str, $extra_chars)) {
            return $str;
        }

        // Slow path: build (and cache) the regex pattern keyed by (extra_chars, replacement).
        // The cache is bounded — typical usage has 5-6 unique (extra_chars, replacement) pairs.
        // The pattern uses [a-z\d] + i flag (NOT \w) as the base because \w always includes _,
        // which would silently keep underscores even when extras=[]. The i flag makes [a-z]
        // case-insensitive (matches A-Z too) — same coverage as [a-zA-Z] but shorter pattern.
        // With empty extras it keeps only the ASCII letters and digits the fast path above allows.
        static $pattern_cache = [];

        $extra_chars = (array) $extra_chars;
        $extra_chars_str = implode('', $extra_chars);
        $cache_key = $extra_chars_str . "\0" . $replacement;

        if (!isset($pattern_cache[$cache_key])) {
            $extra_chars_quoted = preg_quote($extra_chars_str, '#');
            $pattern_cache[$cache_key] = '#[^a-z\d' . $extra_chars_quoted . ']+#i';
        }

        $pattern = $pattern_cache[$cache_key];
        $str = preg_replace($pattern, $replacement, $str);

        return $str;
    }

    // Every character splitOnSeparators treats as a list separator.
    const SPLIT_SEPARATOR_CHARS = "\t\n\r |;,";

    // The chars a clean id and a clean slug hold, as strspn() masks. strspn() checks each char
    // against the mask in order, so the chars ids use most come first and uppercase last.
    const ID_CHARS = 'abcdefghijklmnopqrstuvwxyz-_0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    const SLUG_CHARS = 'abcdefghijklmnopqrstuvwxyz-0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    const ALLOW_DOT = 2;
    const KEEP_CASE = 2**2;
    const KEEP_DASH = 2**3;
    const LOWERCASE = 2**4;
    const UPPERCASE = 2**5;
    const FORMAT_ALLOW_DOT = Dj_App_String_Util::ALLOW_DOT;
    const FORMAT_CONVERT_TO_DASHES = 2**7;
    const KEEP_LEADING_DASH = 2**8;
    const KEEP_TRAILING_DASH = 2**9;
    const SHORTEN_TO_MAX_SUBDOMAIN_LENGTH = 2**10;

    /**
     * Formats a string to not have any special chars: the id holds letters, digits, - and _ (only
     * - with FORMAT_CONVERT_TO_DASHES, and . too with ALLOW_DOT); every other character, a bracket
     * included, becomes the separator. Whatever the flags, a doubled separator is collapsed and one
     * at either end is trimmed, unless KEEP_LEADING_DASH or KEEP_TRAILING_DASH keeps that end.
     * KEEP_DASH and LOWERCASE name what it does with no flags (the dash stays, the case is
     * lowered): a caller may pass them to say so, and they change nothing. FORMAT_ALLOW_DOT is
     * another name for ALLOW_DOT.
     * Dj_App_String_Util::formatStringId();
     * @param string $tag
     * @param int $flags
     * @return string
     * Ideas gotten from: http://www.jonasjohn.de/snippets/php/trim-array.htm
     */
    public static function formatStringId($tag, $flags = 0) {
        if (empty($tag)) {
            if (is_null($tag)) {
                return '';
            }

            // The int 0 and the float 0.0 come back as the text '0' too, like every other id
            if (strcmp($tag, '0') == 0) { // 0 ???
                return '0';
            }

            return ''; // early return for empty values
        }

        if (!is_string($tag)) {
            if (is_scalar($tag)) { // a number or a bool is formatted as its text
                $tag = (string) $tag;
            } else {
                $tag = serialize($tag);
            }
        }

        // shorten so we operate on shorter string
        $max_len = ($flags & Dj_App_String_Util::SHORTEN_TO_MAX_SUBDOMAIN_LENGTH) ? 63 : 255;
        $tag_len = strlen($tag);

        if ($tag_len > $max_len) {
            $tag = substr($tag, 0, $max_len);
            $tag_len = $max_len;
        }

        // An id that is already clean skips the cleaning, since every step of it would hand the id
        // back unchanged. ALLOW_DOT is passed for dotted ids, which the masks (no '.') can never
        // clear, so it goes straight to the cleaning and its dot fix-ups.
        if ($flags & Dj_App_String_Util::ALLOW_DOT) {
            $needs_replacing = true;
        } else {
            if ($flags & Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES) {
                $id_chars_len = strspn($tag, Dj_App_String_Util::SLUG_CHARS);
            } else {
                $id_chars_len = strspn($tag, Dj_App_String_Util::ID_CHARS);
            }

            $needs_replacing = $id_chars_len != $tag_len;
        }

        $needs_cleaning = $needs_replacing;

        // The id's chars alone are not enough: the cleaning also trims a separator at either end
        // and collapses a doubled one. Each check runs only while the ones before it found nothing,
        // the two byte reads before the scans.
        if (empty($needs_cleaning)) {
            $first_char = $tag[0];
            $last_char = $tag[$tag_len - 1];
            $needs_cleaning = $first_char == '-' || $first_char == '_' || $last_char == '-' || $last_char == '_';
        }

        if (empty($needs_cleaning)) {
            $needs_cleaning = strpos($tag, '--') !== false;
        }

        // A slug's mask has no '_', so a slug that got this far holds none
        if (empty($needs_cleaning) && (($flags & Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES) == 0)) {
            $needs_cleaning = strpos($tag, '__') !== false;
        }

        if ($needs_cleaning) {
            $extra_allowed_chars = [];
            $extra_allowed_chars[] = '-'; // dash

            if ($flags & Dj_App_String_Util::ALLOW_DOT) {
                $extra_allowed_chars[] = '.';
            }

            if ($flags & Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES) {
                $replace_char = '-';
            } else {
                $replace_char = '_';
                $extra_allowed_chars[] = '_'; // underscore
            }

            // An id with only the mask's chars has nothing for the regex to replace: it is here
            // for its separators alone.
            if ($needs_replacing) {
                // Let's prefix the chars just in case so they are not that special like '.'
                $extra_allowed_chars_str = implode('', $extra_allowed_chars);
                $extra_allowed_chars_q_str = preg_quote($extra_allowed_chars_str, '/');

                // so all chars that are not allowed get replaced by - or _ (default).
                $tag = preg_replace('/[^a-z\d' . $extra_allowed_chars_q_str . ']/si', $replace_char, $tag);
            }

            // Collapse consecutive duplicate characters
            $tag = Dj_App_String_Util::singlefy($tag, $extra_allowed_chars);

            // fix the replacement char around the dot
            if ($flags & Dj_App_String_Util::ALLOW_DOT) {
                $tag = str_replace('.' . $replace_char, '.', $tag); // ._ -> .
                $tag = str_replace($replace_char . '.', '.', $tag); // _. -> .

                // Dropping the char between two dots puts them side by side: a._.b -> a..b -> a.b
                $tag = Dj_App_String_Util::singlefy($tag, '.');
            }

            if (($flags & Dj_App_String_Util::KEEP_LEADING_DASH) == 0) { // subdomain prefix?
                $tag = ltrim( $tag, '-_.' );
            }

            if (($flags & Dj_App_String_Util::KEEP_TRAILING_DASH) == 0) { // subdomain prefix?
                $tag = rtrim( $tag, '-_.' );
            }
        }

        if ($flags & Dj_App_String_Util::KEEP_CASE) {
            return $tag;
        }

        if ($flags & Dj_App_String_Util::UPPERCASE) {
            $tag = strtoupper($tag);
        } else {
            $tag = strtolower($tag);
        }

        return $tag;
    }

    /**
     * Format a string to a URL-friendly slug (converts underscores to dashes)
     * Dj_App_String_Util::formatSlug();
     * @param string $str
     * @param int $flags
     * @return string
     */
    public static function formatSlug($str, $flags = 0) {
        // Default to converting underscores to dashes for URL-friendly slugs
        if (($flags & Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES) == 0) {
            $flags |= Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES;
        }
        
        // For formatSlug, always convert dots to dashes (default behavior)
        // Remove ALLOW_DOT flag and let formatStringId handle dots as underscores
        $flags &= ~Dj_App_String_Util::ALLOW_DOT;
        
        // Use formatStringId with the modified flags
        $result = Dj_App_String_Util::formatStringId($str, $flags);
        
        return $result;
    }

    /**
     * Format a page slug segment - removes non-alphanumeric chars, collapses duplicates, and trims.
     * Dj_App_String_Util::formatPageSlug();
     *
     * @param string $page
     * @return string
     */
    public static function formatPageSlug($page)
    {
        if (empty($page) || $page == '/') {
            return '';
        }

        // Counted in bytes, and never cuts through a letter that takes more than one
        $page = mb_strcut($page, 0, 100, 'UTF-8');

        // A broken byte becomes ?, since the pattern below returns null for text that is not valid UTF-8
        $page = mb_scrub($page, 'UTF-8');

        // A plain Latin page, the most common one, needs no pattern
        if (!Dj_App_String_Util::isAlphaNumericExt($page)) {
            // Anything but a letter, its accents or a digit, of any alphabet, or _ and -:
            // "за нас!" becomes "за_нас_", "café" stays
            $page = preg_replace('#[^\p{L}\p{M}\p{N}_-]+#u', '_', $page);
        }

        $page = Dj_App_String_Util::singlefy($page, '_-');
        $page = Dj_App_String_Util::trim($page, '_-');

        return $page;
    }

    // App-wide default json_encode() flags — pretty + legible, and injection-safe
    // to inline into a <script> block or a single-quoted HTML attribute. (A
    // DOUBLE-quoted attribute still needs esc_attr: JSON's own structural " are
    // left literal by design — which also keeps substring/key searches on the
    // JSON matching.) Decode-identical. Pass 0 for a compact wire body. Every
    // flag below ships in PHP 5.3/5.4 — safe on the 7.4 floor.
    const APP_DEFAULT_JSON_ENCODE_FLAGS =
        // --- readable (PHP 5.4+) ---
        JSON_PRETTY_PRINT           // indentation + newlines
        | JSON_UNESCAPED_UNICODE    // unicode literal (Cyrillic readable; U+2028/9 still escaped)
        | JSON_UNESCAPED_SLASHES    // "/" literal (URLs clean; can't form </ without an unescaped <)
        // --- injection-proof (PHP 5.3+): hex-escape the HTML/JS metacharacters ---
        | JSON_HEX_TAG              // escape < and > so </script> / <!-- can't form
        | JSON_HEX_AMP              // escape & (no HTML-entity confusion)
        | JSON_HEX_APOS             // escape ' so it can't close a single-quoted attribute
        | JSON_HEX_QUOT;            // escape value " (defense-in-depth; structural " remain)

    // Deliberately NOT included: JSON_UNESCAPED_LINE_TERMINATORS (PHP 7.1+). It
    // emits U+2028 / U+2029 literally — those are JS line terminators, so one
    // landing in a value inlined into a <script> breaks the JS and reopens an
    // injection vector. Omitting it is EXACTLY why PHP keeps them escaped. Do
    // NOT add it "for readability" — the escaped form round-trips identically.

    /**
     * Dj_App_String_Util::jsonEncode();
     *
     * @param array|object $thing
     * @param int $flags  json_encode() bitmask. Defaults to
     *                    self::APP_DEFAULT_JSON_ENCODE_FLAGS (pretty + legible
     *                    unicode/slashes). Pass 0 for a compact wire body.
     * @return string|false false for a value JSON can't hold at all, such as INF or NAN
     */
    public static function jsonEncode( $thing, $flags = self::APP_DEFAULT_JSON_ENCODE_FLAGS ) {
        $res = json_encode( $thing, $flags );

        // With php7+ encoding can/will fail if contents are not utf8 encoded. The retry replaces
        // only the bad bytes, so valid text and value types come back as they went in. Strict:
        // encoding the number 0 gives "0", which empty() would read as a failure.
        if ( $res === false ) {
            $retry_flags = $flags | JSON_INVALID_UTF8_SUBSTITUTE;
            $res = json_encode( $thing, $retry_flags );
        }

        return $res;
    }

    /**
     * Dj_App_String_Util::jsonDecode();
     * @param mixed $thing
     * @param int $opts
     * @return array
     */
    public static function jsonDecode( $thing, $opts = 0 ) {
        $res = [];

        if ( is_scalar( $thing ) ) {
            $first_char = substr($thing, 0, 1);

            if ($first_char == '[' || $first_char == '{') {
                $opts = empty($opts) ? true : false; // array by default
                $res = json_decode($thing, $opts);
                $res = empty($res) ? [] : $res;
            }
        } else {
            $res = (array) $thing;
        }

        return $res;
    }

    /**
     * Parses a "key=val&key2=val2" string into an array. Config values that carry a few
     * params use this shape, as do query strings.
     * Dj_App_String_Util::parseQueryString();
     * Values are URL-decoded, so a literal & inside a value must be written %26 (# is
     * %23). Keys go through php's own mangling — a dot or a space becomes an underscore,
     * and a trailing [] builds a nested array — so don't rely on an exotic key surviving
     * verbatim.
     * @param string $str
     * @return array empty when there is nothing to parse
     */
    public static function parseQueryString($str)
    {
        $params = [];

        if (empty($str) || !is_scalar($str)) {
            return $params;
        }

        parse_str($str, $params);
        $params = empty($params) ? [] : $params;

        return $params;
    }

    /**
     * Any value as ONE compact line — key=value pairs joined by spaces, with nesting
     * flattened to a[b]=c. The counterpart of parseQueryString, which reads that shape
     * back into an array.
     * Dj_App_String_Util::export();
     *
     * An OBJECT contributes only its PUBLIC properties, so unlike an (array) cast — which
     * exports private ones under NUL-mangled keys — nothing internal can reach the output.
     * A null value is dropped and a bool renders as 1 / 0, both of which the builder
     * decides; an absent field says the same as an empty one.
     *
     * null and resources are neither array nor object and the builder rejects them, so
     * they fall back to a dump rather than throwing.
     *
     * @param mixed $data
     * @return string
     */
    public static function export($data)
    {
        if (is_scalar($data)) {
            $line = $data;
        } elseif (is_array($data) || is_object($data)) {
            // The builder makes the pairs and flattens the nesting; the separator joins
            // them with spaces instead of &. It escapes for a URL, which plain text does
            // not want, so decoding restores the original — the round trip is exact,
            // multibyte and % + & ( ) included.
            $line = http_build_query($data, '', ' ');
            $line = urldecode($line);
        } else {
            ob_start();
            var_dump($data);
            $line = ob_get_clean();
        }

        // Returned READY TO USE. A dump ends with a newline and a scalar may arrive padded;
        // either one breaks a one-entry-per-line log, so the trim belongs here rather than
        // at every caller — where one of them would eventually forget it.
        $line = Dj_App_String_Util::trim($line);

        return $line;
    }

    /**
     * Get the first character of a string
     * Dj_App_String_Util::getFirstChar();
     * @param string $str
     * @return string First character or empty string if input is empty
     */
    public static function getFirstChar($str)
    {
        if (empty($str)) {
            return '';
        }

        $first_char = substr($str, 0, 1);

        return $first_char;
    }

    /**
     * Get the last character of a string
     * Dj_App_String_Util::getLastChar();
     * @param string $str
     * @return string Last character or empty string if input is empty
     */
    public static function getLastChar($str)
    {
        if (empty($str)) {
            return '';
        }

        $last_char = substr($str, -1);

        return $last_char;
    }

    /**
     * Cut/extract a portion of a string
     * Dj_App_String_Util::cut();
     * @param string $string The input string
     * @param int $len The length to extract (default 512)
     * @param int $start_index The starting position (default 0)
     * @return string The extracted portion or empty string if input is empty
     */
    public static function cut($string, $len = 512, $start_index = 0)
    {
        if (empty($string)) {
            return '';
        }

        $result = substr($string, $start_index, $len);

        return $result;
    }

    /**
     * Truncate a string to a maximum number of characters (UTF-8 safe).
     * Dj_App_String_Util::truncate();
     *
     * Unlike PHP's built-in substr(), this cuts at CHARACTER boundaries,
     * not byte boundaries — so it never produces invalid UTF-8 in the
     * middle of a multi-byte sequence (Cyrillic, CJK, emoji, etc.).
     *
     * @param string $str Input string
     * @param int $max_length Maximum length in characters (not bytes)
     * @param string $suffix Suffix to append when truncated (e.g. '…')
     * @return string
     */
    public static function truncate($str, $max_length = 100, $suffix = '')
    {
        if (empty($str)) {
            return '';
        }

        // Encoding is passed explicitly so a plugin changing mb_internal_encoding()
        // can't silently alter where this cuts.
        $str_len = mb_strlen($str, 'UTF-8');

        if ($str_len <= $max_length) {
            return $str;
        }

        $truncated_str = mb_substr($str, 0, $max_length, 'UTF-8');

        if (!empty($suffix)) {
            $truncated_str .= $suffix;
        }

        return $truncated_str;
    }

    /**
     * Normalize newlines to Unix-style (\n) and remove null bytes
     * Dj_App_String_Util::normalizeNewLines();
     *
     * Converts all newlines to \n (Unix/Linux style):
     * - \r\n (Windows/CRLF) -> \n
     * - \r (old Mac/CR) -> \n
     * - Removes \0 (null bytes) for security
     *
     * This is useful for:
     * - Consistent text processing across platforms
     * - Parsing content that may come from different OS
     * - Security: removing null bytes that can cause issues
     *
     * @param string $str The input string to normalize
     * @return string Normalized string with Unix newlines and no null bytes
     *
     * Example:
     *   $windows_text = "Line 1\r\nLine 2\r\nLine 3";
     *   $normalized = Dj_App_String_Util::normalizeNewLines($windows_text);
     *   // Result: "Line 1\nLine 2\nLine 3"
     *
     *   $mixed_text = "Line 1\r\nLine 2\rLine 3\nLine 4";
     *   $normalized = Dj_App_String_Util::normalizeNewLines($mixed_text);
     *   // Result: "Line 1\nLine 2\nLine 3\nLine 4"
     *
     *   $with_nulls = "Text\0with\0nulls\r\nand\r\nlines";
     *   $normalized = Dj_App_String_Util::normalizeNewLines($with_nulls);
     *   // Result: "Textwithnulls\nand\nlines"
     */
    public static function normalizeNewLines($str)
    {
        if (empty($str)) {
            return '';
        }

        // Remove null bytes (security)
        $str = str_replace("\0", '', $str);

        // Normalize line endings (order matters: \r\n must be replaced before \r)
        $str = str_replace(["\r\n", "\r"], "\n", $str);

        return $str;
    }

    /**
     * Collapse consecutive duplicate characters in a string
     * Dj_App_String_Util::singlefy();
     *
     * Examples:
     *   singlefy('app///core', '/') => 'app/core'
     *   singlefy('my___hook', '_') => 'my_hook'
     *   singlefy('app///core___hook', ['/', '_']) => 'app/core_hook'
     *   singlefy('test', '/')  => 'test' (no change if char not found)
     *   singlefy('', '/') => '' (empty string returns empty)
     *
     * @param string $str The input string
     * @param string|array $chars Character(s) to collapse - can be a string or array
     * @return string String with consecutive duplicates collapsed to single occurrence
     */
    public static function singlefy($str, $chars) {
        if (empty($str) || empty($chars)) {
            return $str;
        }

        // Cast to array if it's a string
        if (is_string($chars)) {
            $chars = str_split($chars);
        }

        // Collapse consecutive duplicates for each character
        foreach ($chars as $char) {
            $double = $char . $char;

            while (strpos($str, $double) !== false) {
                $str = str_replace($double, $char, $str);
            }
        }

        return $str;
    }

    /**
     * Escape shortcode-like brackets in a string.
     * Only escapes [ when followed by a letter (shortcode pattern).
     * Leaves array syntax [0], [$var], etc. untouched.
     * Dj_App_String_Util::escapeShortcodeBrackets($str);
     *
     * @param string $str
     * @return string
     */
    public static function escapeShortcodeBrackets($str)
    {
        if (strpos($str, '[') === false) {
            return $str;
        }

        $len = strlen($str);
        $result = '';

        for ($i = 0; $i < $len; $i++) {
            $char = $str[$i];

            if ($char == '[') {
                $next_char = ($i + 1 < $len) ? $str[$i + 1] : '';

                if (ctype_alpha($next_char)) {
                    $result .= '&#91;';
                    continue;
                }
            }

            $result .= $char;
        }

        return $result;
    }

    /**
     * Generate a deterministic auth salt for code generation
     * Dj_App_String_Util::generateAuthSalt();
     *
     * @param array $params Options:
     *   'prefix' => string (default: 'dj_auth_')
     *   'context' => string (extra entropy, e.g., __FILE__)
     * @return string
     */
    public static function generateAuthSalt($params = [])
    {
        $prefix = empty($params['prefix']) ? 'dj_auth_' : $params['prefix'];
        $context = empty($params['context']) ? '' : $params['context'];

        $req_obj = Dj_App_Request::getInstance();
        $site_url = $req_obj->getSiteUrl();

        $raw = $site_url . $context;
        $hash = sha1($raw);
        $salt = $prefix . $hash;

        return $salt;
    }

    /**
     * Generate a deterministic numeric auth code valid for a time window
     * Dj_App_String_Util::generateAuthCode();
     *
     * Code is deterministic: same email + same time window + same salt = same code.
     * No storage needed for codes.
     *
     * Example:
     *   $params = [ 'email' => 'user@example.com', 'salt' => 'my_salt_abc', ];
     *   $code = Dj_App_String_Util::generateAuthCode($params);
     *   // Returns: '4829' (4-digit numeric string)
     *
     * @param array $params Options:
     *   'email' => string (required)
     *   'salt' => string (required - use generateAuthSalt())
     *   'action' => string (default: 'verify')
     *   'length' => int (default: 4, code digit count)
     *   'expiration' => int (default: 86400, time window in seconds)
     *   'timestamp' => int (default: time(), override for testing)
     * @return string N-digit numeric code or empty string on failure
     */
    public static function generateAuthCode($params = [])
    {
        $email = empty($params['email']) ? '' : $params['email'];

        if (empty($email)) {
            return '';
        }

        $salt = empty($params['salt']) ? '' : $params['salt'];

        if (empty($salt)) {
            return '';
        }

        $action = empty($params['action']) ? 'verify' : $params['action'];

        $length = empty($params['length']) ? 4 : $params['length'];
        $length = (int) $length;

        $expiration = empty($params['expiration']) ? 86400 : $params['expiration'];
        $expiration = (int) $expiration;

        $timestamp = empty($params['timestamp']) ? time() : $params['timestamp'];
        $timestamp = (int) $timestamp;

        // Deterministic time window
        $time_window = ceil($timestamp / $expiration);

        $raw_data = $email . $action . $time_window . $salt;
        $hash = sha1($raw_data);

        // Convert hex portion to decimal for numeric code
        $hex_part = substr($hash, 0, $length);
        $numeric = base_convert($hex_part, 16, 10);
        $code = substr($numeric, 0, $length);
        $code = str_pad($code, $length, '0', STR_PAD_LEFT);

        return $code;
    }

    /**
     * Verify a deterministic auth code against adjacent time windows
     * Dj_App_String_Util::verifyAuthCode();
     *
     * Checks current, previous, and next time windows to handle edge cases
     * where a code is generated near a window boundary.
     *
     * @param array $params Options:
     *   'email' => string (required)
     *   'code' => string (required, submitted code)
     *   'salt' => string (required)
     *   'action' => string (default: 'verify')
     *   'length' => int (default: 4)
     *   'expiration' => int (default: 86400)
     * @return bool
     */
    public static function verifyAuthCode($params = [])
    {
        $email = empty($params['email']) ? '' : $params['email'];
        $submitted_code = empty($params['code']) ? '' : $params['code'];

        if (empty($email) || empty($submitted_code)) {
            return false;
        }

        // Strip non-digits (spaces, dashes from formatted codes)
        $clean_params = [ 'code' => $submitted_code, ];
        $submitted_code = Dj_App_String_Util::cleanAuthCode($clean_params);

        if (empty($submitted_code)) {
            return false;
        }

        $salt = empty($params['salt']) ? '' : $params['salt'];

        if (empty($salt)) {
            return false;
        }

        $expiration = empty($params['expiration']) ? 86400 : $params['expiration'];
        $expiration = (int) $expiration;

        $timestamp = time();
        $current_window = ceil($timestamp / $expiration);

        // Check 3 consecutive windows: previous, current, next
        $windows = [
            $current_window - 1,
            $current_window,
            $current_window + 1,
        ];

        foreach ($windows as $window) {
            $test_timestamp = $window * $expiration;
            $gen_params = $params;
            $gen_params['timestamp'] = $test_timestamp;

            // Remove submitted code from gen params so it doesn't interfere
            unset($gen_params['code']);

            $generated = Dj_App_String_Util::generateAuthCode($gen_params);

            if ($generated === $submitted_code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Format an auth code with spaces for readability
     * Dj_App_String_Util::formatAuthCode();
     *
     * Example: '4829' => '48 29'
     *
     * @param array $params Options:
     *   'code' => string (required)
     *   'chunk_size' => int (default: 2)
     * @return string
     */
    public static function formatAuthCode($params = [])
    {
        $code = empty($params['code']) ? '' : $params['code'];

        if (empty($code)) {
            return '';
        }

        $chunk_size = empty($params['chunk_size']) ? 2 : $params['chunk_size'];
        $chunk_size = (int) $chunk_size;

        $formatted = chunk_split($code, $chunk_size, ' ');
        $formatted = Dj_App_String_Util::trim($formatted);

        return $formatted;
    }

    /**
     * Clean an auth code - remove everything that's not a digit
     * Dj_App_String_Util::cleanAuthCode();
     *
     * Example: '48 29' => '4829', '48-29' => '4829'
     *
     * @param array $params Options:
     *   'code' => string (required)
     * @return string digits only
     */
    public static function cleanAuthCode($params = [])
    {
        $code = empty($params['code']) ? '' : $params['code'];

        if (empty($code)) {
            return '';
        }

        $cleaned = preg_replace('#[^\d]#', '', $code);

        return $cleaned;
    }
}

// Polyfills for the PHP 8.0 str_* functions — thin backfills so code that
// calls the globals directly works on PHP < 8.0. Guarded, so PHP 8+ uses
// the native built-ins.

if (!function_exists('str_contains')) {
    /**
     * Polyfill for str_contains() on PHP < 8.0 — case-sensitive, native
     * semantics (an empty needle is always contained). Dj_App_String_Util
     * has a separate fuzzy, case-insensitive contains().
     *
     * @param string $haystack
     * @param string $needle
     * @return bool
     */
    function str_contains($haystack, $needle) {
        $result = $needle === '' || (strpos($haystack, $needle) !== false);

        return $result;
    }
}

if (!function_exists('str_starts_with')) {
    /**
     * Polyfill for str_starts_with() on PHP < 8.0.
     *
     * @param string $haystack
     * @param string $needle
     * @return bool
     */
    function str_starts_with($haystack, $needle) {
        $result = strncmp($haystack, $needle, strlen($needle)) === 0;

        return $result;
    }
}

if (!function_exists('str_ends_with')) {
    /**
     * Polyfill for str_ends_with() on PHP < 8.0.
     *
     * @param string $haystack
     * @param string $needle
     * @return bool
     */
    function str_ends_with($haystack, $needle) {
        $result = substr($haystack, -strlen($needle)) === $needle;

        return $result;
    }
}

