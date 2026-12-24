<?php

class Dj_App {
    const NAME = 'Djebel';
    const VERSION = '0.0.1';
    const SITE_URL = 'https://djebel.com';

    /**
     * Exit the application
     * Proxy to PHP exit() for testability and future hooks
     *
     * @param array $params Optional parameters
     *   - code: Exit code (default: 0)
     *   - message: Optional message to output before exit
     * @return void
     */
    public static function exit($params = [])
    {
        $code = empty($params['code']) ? 0 : (int) $params['code'];
        $message = empty($params['message']) ? '' : $params['message'];

        if (!empty($message)) {
            echo $message;
        }

        $ctx = [
            'code' => $code,
            'message' => $message,
        ];

        Dj_App_Hooks::doAction('app.exit', $ctx);

        exit($code);
    }
}

class Dj_App_Util {
    static $times = [];

    const INJECT_BEFORE = 1;
    const INJECT_AFTER = 2;

    // How deep each() will follow nested arrays before refusing. A PHP array can hold a
    // REFERENCE to itself, and walking one of those never ends — the stack blows and the
    // process dies without an error page or a log line. Records decoded from JSON cannot
    // contain a cycle at all and real data is two or three levels deep, so this is far above
    // anything legitimate and only ever meets a structure that was never going to terminate.
    const EACH_MAX_DEPTH = 16;

    // PHP's OWN name for a buffer opened with no callback — the literal string it puts in
    // ob_get_status()['name'], spaces and all. Not a name this chose and not something to
    // prefix: it is matched against what the engine reports, so it has to stay byte-identical
    // to PHP's. Every plain ob_start() reports it, including the one php.ini's output_buffering
    // opens, so a level named anything ELSE carries a handler that can rewrite what it passes.
    const PHP_DEFAULT_OUTPUT_HANDLER = 'default output handler';

    protected static $registry = [];

    /**
     * Push the response out and hand the client back, so PHP can keep working unheard.
     * Useful for deferring slow tasks (e.g., push notifications, email) after the response.
     *
     * Supports: PHP-FPM (fastcgi_finish_request), LiteSpeed, mod_php (Connection: close).
     *
     * Named for the half that ALWAYS happens. Whether the client is actually released is
     * conditional: that needs the response framed with a byte count, and under a foreign output
     * handler the count is not settled until that handler runs — which happens during the very
     * flush below. Where mod_php is the SAPI those two headers ARE the whole release mechanism,
     * so a site running such a handler — an asset optimizer on auto_prepend_file, say — keeps
     * the connection open until the script ends. Correct beats early: a length that undershoots
     * is a page cut off mid-character.
     *
     * Only worth calling when something is queued to run afterwards; with nothing waiting it
     * spends gzip and keep-alive on an idle gap that never happens.
     *
     * @return void
     */
    public static function flushResponse()
    {
        // Restarts the clock rather than capping the request: the shutdown phase gets these
        // seconds whatever rendering already spent. Long enough for a batch of mails or API
        // calls, short enough that a stuck listener frees its worker in minutes, not hours.
        $time_limit = Dj_App_Config::cfg('app.request.finish_request_time_limit', 120);
        $time_limit = Dj_App_Hooks::applyFilter('app/request/finish_request_time_limit', $time_limit);
        set_time_limit($time_limit);
        ignore_user_abort(true);

        // PHP must never compress — it burns a request worker on work the web server does
        // in C and can cache.
        // zlib.output_compression is INI_ALL but PHP locks it once headers go out;
        // calling ini_set() after that raises a warning that lands in error_log even
        // with the @ operator. Guard with !headers_sent() to be silent in production.
        if (!headers_sent()) {
            ini_set('zlib.output_compression', 'Off');

            // NOT "no compression" — this RELOCATES it. Leaving the body uncompressed on
            // this hop keeps the Content-Length below intact, so a proxy in front can
            // release the client early and compress there (faster, and it can cache the
            // compressed copy). Let Apache gzip instead and it strips the length, falls
            // back to chunked, and the early close is gone. A direct-Apache site with no
            // proxy therefore gets no compression — that is the tradeoff this line makes.
            if (function_exists('apache_setenv')) {
                apache_setenv('no-gzip', 1);
            }

            // Both headers below FRAME the body, and framing it wrong is worse than not framing
            // it: a length that undershoots is cut to fit, mid-character, and 'Connection: close'
            // tells the client that whatever arrived was all of it. Somebody else's handler
            // rewrites what passes through it when its buffer closes — which happens in the
            // flush BELOW — so under one the real size is not known here and neither header is
            // claimed. The SAPI falls back to chunked, which needs no size and cannot be short.
            // Everything after this block still runs: the body goes out either way, so deferred
            // work still happens after the client has the page.
            if (!Dj_App_Util::hasForeignOutputHandler()) {
                // Tell the client to close the TCP connection after this response so the
                // browser stops waiting and disconnects. Combined with an explicit
                // Content-Length below, this lets PHP keep running in the background
                // (e.g. for deferred actions / cleanup) without holding the user's request open.
                header('Connection: close', true);

                // A zero total means nothing is pending to frame — either the body already
                // left the buffers or there is none. Emitting Content-Length: 0 there tells
                // the client (or the proxy in front) the body ended before it began, so it
                // truncates whatever actually follows.
                $content_length = Dj_App_Util::getBufferedContentLength();

                if (!empty($content_length)) {
                    header('Content-Length: ' . $content_length, true);
                }
            }
        }

        // Flush all output buffer levels. ob_end_flush() both flushes AND closes
        // each buffer, so after the loop ob_get_level() === 0. Do NOT call ob_flush()
        // here — there's no buffer left to flush and PHP raises a notice ("No buffer
        // to flush"). flush() below is the system-level flush — independent of PHP's
        // output buffer stack — and is still needed.
        //
        // Check ob_get_status()['flags'] for PHP_OUTPUT_HANDLER_REMOVABLE BEFORE
        // calling ob_end_flush(). Some buffers (e.g., locked by output_buffering ini
        // or zlib.output_handler) are non-removable and ob_end_flush() would raise
        // "Failed to delete buffer" — captured by error_log even with @. The flag
        // check is the cheap, correct way to bail out cleanly without any warning.
        while (ob_get_level() > 0) {
            $buffer_status = ob_get_status();

            if (empty($buffer_status['flags']) || !($buffer_status['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE)) {
                // Top buffer is locked — can't be removed. Stop trying.
                break;
            }

            ob_end_flush();
        }

        flush();

        // SAPI-specific finish — called after flushing
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }

    /**
     * Run a callback over a value whatever SHAPE it arrives in — one value, or a list of them.
     *
     * A caller holding something that may be either has to branch on it before doing anything,
     * and that branch gets written at every such call site. This is that branch, once.
     *
     *   $trimmed = Dj_App_Util::each($val, 'trim');   // $val scalar OR array, either way
     *
     * Keys survive: array_map over ONE array keeps them, string keys included, so a record
     * comes back with the fields it went in with. Nesting is the CALLBACK's business — an
     * inner array is passed to it as-is, which is what lets a callback that handles arrays
     * (the escapers do) recurse all the way down while a plain one like trim() does not.
     *
     * Every PHP callable form works, verified on both branches: a function name ('trim'), the
     * static string form ('Dj_App_HTML::escHtml'), [Class::class, 'method'], ['Class', 'method']
     * and [$obj, 'method']. Named callables only — this codebase does not use closures.
     *
     * REFUSES rather than guesses, because the likeliest caller is an escaper. A mapper that
     * hands its input back when it cannot map it returns RAW values to code that asked for them
     * to be made safe, and those go straight to the page — so a typo'd callback name would
     * become an XSS hole that logs nothing and looks like it worked. Both refusals below are
     * caller BUGS, which is what this codebase throws for; neither can happen on live input.
     *
     * @param mixed $value A scalar, an array of them, or null for nothing to process
     * @param callable $callback Any named callable form
     * @param int $depth Recursion bookkeeping — callers leave this alone
     * @return mixed The callback's answer shaped like what came in; null stays null
     * @throws Dj_App_Validation_Exception When the callback is not callable, the value is an
     *   object or a resource, or the nesting runs past EACH_MAX_DEPTH
     */
    public static function each($value, $callback, $depth = 0)
    {
        // Ordered by cost AND by how often each is the answer, cheapest first: is_scalar is the
        // cheapest of the type checks and also the overwhelmingly common input, so the usual
        // call settles on ONE test. is_callable is the dear one — measured at roughly four
        // times a type check — so it is asked only here, where the callback is about to be
        // used. A run that maps nothing never pays for it, and recursion below only reaches it
        // once per leaf rather than once per level.
        //
        // Booleans belong here: a callback may legitimately want one, and is_scalar says yes.
        if (is_scalar($value)) {
            if (!is_callable($callback)) {
                $err_data = [ 'code' => 'app.core.util.each.callback_not_callable', ];

                throw new Dj_App_Validation_Exception('A callable is required', $err_data);
            }

            $mapped_value = $callback($value);

            return $mapped_value;
        }

        // Nothing to process, so nothing is processed — and the callback is NOT run, because a
        // string function handed a null is a deprecation on PHP 8.1+. Null goes back out as
        // null: it carries no text, prints as nothing, and the caller's own empty() still reads
        // it the way it did going in. Unlike the refusal below there is no value here to leak,
        // only the absence of one.
        if (is_null($value)) {
            return null;
        }

        // Each element goes back through THIS method rather than straight to the callback, so
        // every rule here applies at every depth. array_map() would hand the callback each
        // element raw: a null inside the list would hit the same deprecation the check above
        // exists to avoid, and a nested list would arrive at a callback that expects a string.
        // Keys are written back as they came, string keys included.
        if (is_array($value)) {
            // Checked HERE rather than at the top so the scalar path — every leaf — never pays
            // for it. An array is the only thing that can go deeper.
            if ($depth >= Dj_App_Util::EACH_MAX_DEPTH) {
                $err_data = [ 'code' => 'app.core.util.each.max_depth_reached', ];

                throw new Dj_App_Validation_Exception('Nesting is too deep', $err_data);
            }

            $next_depth = $depth + 1;
            $mapped_values = [];

            foreach ($value as $key => $item) {
                $mapped_values[$key] = Dj_App_Util::each($item, $callback, $next_depth);
            }

            return $mapped_values;
        }

        // Whatever is left is an object or a resource. An object can carry a __toString that
        // returns markup, so letting one past untouched would put attacker-shaped text on the
        // page — it is refused rather than guessed at.
        $err_data = [ 'code' => 'app.core.util.each.value_not_mappable', ];

        throw new Dj_App_Validation_Exception('A scalar or an array is required', $err_data);
    }

    /**
     * Release the session lock, if one is held.
     *
     * PHP keeps the session file locked until the script ends, and a held lock serialises every
     * other request from the SAME visitor behind this one. Once the page is built nothing reads
     * or writes the session, so from that point the lock is pure contention.
     *
     * Worth doing on EVERY request, which is why it stands apart from finishing the response
     * early — that only pays off when there is background work to overlap with. Writes are lost
     * after this, so anything that needs $_SESSION must run before it.
     *
     * @return bool Whether a session was open to close
     */
    public static function closeSession()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        session_write_close();

        return true;
    }

    /**
     * Total bytes pending across EVERY output buffer level.
     *
     * ob_get_length() reports only the TOPMOST buffer while a response is flushed from all of
     * them, so on a nested buffer it under-reports the body and whatever consumes the resulting
     * Content-Length truncates the response mid-byte.
     *
     * Only meaningful while hasForeignOutputHandler() is false: a handler rewrites what passes
     * through it when its buffer closes, so anything counted before that describes the body as
     * it stands rather than as it will leave.
     *
     * @return int Byte count; 0 when nothing is buffered.
     */
    public static function getBufferedContentLength()
    {
        $buffer_statuses = ob_get_status(true);

        if (empty($buffer_statuses)) {
            return 0;
        }

        $content_length = 0;

        foreach ($buffer_statuses as $buffer_status) {
            $content_length += $buffer_status['buffer_used'];
        }

        return $content_length;
    }

    /**
     * Is any output buffer in the stack owned by something that REWRITES what passes through it?
     *
     * A plain buffer hands bytes along untouched, so a total measured across the stack is what
     * the client ends up receiving. A buffer opened WITH a callback does not: the handler runs
     * when that buffer closes and may return anything, so neither the body nor its length is
     * settled until after it has. An asset optimizer installed through auto_prepend_file and
     * zlib compression are both this.
     *
     * Asked at the point of use rather than remembered from bootstrap on purpose — a handler
     * can be installed at any moment in the request, so the only reading that is true is the
     * one taken just before the answer is acted on.
     *
     * @return bool
     */
    public static function hasForeignOutputHandler()
    {
        $buffer_statuses = ob_get_status(true);

        if (empty($buffer_statuses)) {
            return false;
        }

        foreach ($buffer_statuses as $buffer_status) {
            $handler_name = empty($buffer_status['name']) ? '' : $buffer_status['name'];

            if ($handler_name != Dj_App_Util::PHP_DEFAULT_OUTPUT_HANDLER) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the start time when an operation takes place so you can later do a delta.
     *
     * If it's called twice with the same parameter.
     * The second time it will return the time delta.
     * Smart, eh?
     *
     * Usage 1:
     * $time_ms = Dj_App_Util::microtime();
     * sprintf( "%.02f", abs( $time_ms - Dj_App_Util::microtime() ) );
     *
     * Usage 2:
     * Dj_App_Util::microtime( 'setup_vhost' );
     * ......
     * $time_delta = Dj_App_Util::microtime( 'setup_vhost' );
     *
     * if you don't want the time formatted (to 2 decimals) pass 0 as 2nd param.
     * $time_delta = Dj_App_Util::microtime( 'setup_vhost', 0 );
     * sprintf( "%.02f", $time_delta );
     *
     * @param string $marker optional
     * @return float|string
     */
    public static function microtime($marker = '', $fmt = 1, $precision = 6)
    {
        if (!is_scalar($marker)) {
            $marker = serialize($marker);
            $marker_hash = sha1($marker);
            $marker = substr($marker_hash, 0, 8);
        }

        $marker = substr($marker, 0, 100);
        $len = strlen($marker);

        $result = '';
        $last_was_underscore = false;
        
        // Convert non-alphanumeric chars to underscores
        for ($i = 0; $i < $len; $i++) {
            $char = $marker[$i];

            if (ctype_alnum($char)) {
                $result .= $char;
                $last_was_underscore = false;
            } elseif (!$last_was_underscore) { // ... avoid consecutive underscores
                $result .= '_';
                $last_was_underscore = true;
            }
        }
        
        $marker = $result;
        
        $marker = trim($marker, '_');
        $marker = strtolower($marker);

        // calc diff from another timestamp
        if (!empty($marker) && is_numeric($marker) && $marker > 100000) {
            $inp_time_ms = floatval($marker);

            list ( $usec, $sec ) = explode( " ", microtime() );
            $time_ms = ( (float) $usec ) + ( (float) $sec );

            $diff = $time_ms - $inp_time_ms;
            $diff = abs($diff); // jic
            $diff = sprintf("%.0{$precision}f", $diff);
            return $diff;
        }

        list ( $usec, $sec ) = explode( " ", microtime() );
        $inp_time_ms = ( (float) $usec ) + ( (float) $sec );

        $marker = empty($marker) ? __METHOD__ : $marker;
        $marker = is_scalar($marker) ? $marker : substr(sha1(serialize($marker)), 0, 10);

        // just log the value and bye
        if (empty(self::$times[$marker])) {
            self::$times[$marker] = $inp_time_ms;
            return $inp_time_ms;
        }

        $diff = $inp_time_ms - self::$times[$marker];
        $diff = abs($diff); // jic
        $diff = sprintf("%.0{$precision}f", $diff);

        return $diff;
    }

    /**
     * Generate SHA1-based hash (optionally partial, defaults to 12 chars)
     *
     * @param mixed $data
     * @param int $length Desired length (1-40); defaults to full SHA1
     * @return string
     */
    public static function generateHash($data = '', $length = 12)
    {
        $data_str = '';

        if (empty($data)) {
            $data = [];
            $data['t'] = self::microtime(true);
            $data['r'] = mt_rand(999, 99999);
            $data['_env'] = $_ENV;
            $data['_server'] = $_SERVER;
        }

        $filter_ctx = [ 'length' => $length, ];
        $data = Dj_App_Hooks::applyFilter('app.util.generate_hash.data', $data, $filter_ctx);

        if (is_scalar($data)) {
            $data_str = $data;
        } elseif (is_array($data)) {
            $normalized = Dj_App_Util::normalizeForSerialization($data);
            ksort($normalized); // ensure consistent keys order
            $data_str = Dj_App_Util::serialize($normalized);
        } else {
            $data_str = Dj_App_Util::serialize($data);
        }

        $hash = sha1($data_str);
        $length = (int) $length;

        if ($length <= 0 || $length >= 40) {
            return $hash;
        }

        $hash = substr($hash, 0, $length);

        return $hash;
    }

    // Lets anything supply the run's id instead of one being generated — a proxy's
    // X-Request-Id, a fleet's own scheme. Consulted once per run.
    const FILTER_REQ_ID = 'app.core.log.req_id';

    // Where the run's id lives, read and written both ways: a host that loads the framework
    // inside a bigger app sets it before loading, and code outside the framework reads it back.
    const REQ_ID_ENV_KEY = 'DJEBEL_APP_REQ_ID';

    /**
     * The id for the current run — the one value everything uses to tie a line back to the
     * request, CLI invocation or cron run that produced it. NEVER empty.
     *
     * Owned here rather than by the request object on purpose: a CLI tool, a cron run and a
     * consumer that loads the framework as a library never construct one, and every one of
     * them still needs an id.
     *
     * Resolved ONCE and remembered — an id that changed halfway through a run would
     * correlate nothing, so the first ask settles it. Order: a value a caller set, then the
     * DJEBEL_APP_REQ_ID env var a host set before loading, then the filter, then a generated
     * one. The id it settles on, or one a caller sets, is written to that env var too, so code
     * outside the framework reads the same id.
     *
     * The answer is normalized because an id carrying a newline would break the log line it
     * gets written into. Real ids are unaffected: a hex trace id survives untouched.
     *
     * Dj_App_Util::reqId();          // read
     * Dj_App_Util::reqId($req_id);   // set, e.g. from an upstream header; '' clears it
     *
     * @param string|null $req_id Optional. A value SETS the id; omit to read.
     * @return string
     */
    public static function reqId($req_id = null)
    {
        static $current_req_id = '';

        if (!is_null($req_id)) {
            $current_req_id = Dj_App_String_Util::formatStringId($req_id);
            Dj_App_Env::set(Dj_App_Util::REQ_ID_ENV_KEY, $current_req_id);

            return $current_req_id;
        }

        // strlen, not empty(): a caller is free to set an id of '0'.
        if (strlen($current_req_id)) {
            return $current_req_id;
        }

        $env_req_id = Dj_App_Env::getEnv(Dj_App_Util::REQ_ID_ENV_KEY);
        $current_req_id = Dj_App_String_Util::formatStringId($env_req_id);

        if (strlen($current_req_id)) {
            return $current_req_id;
        }

        $filtered_req_id = Dj_App_Hooks::applyFilter(Dj_App_Util::FILTER_REQ_ID, '');
        $current_req_id = Dj_App_String_Util::formatStringId($filtered_req_id);

        if (!strlen($current_req_id)) {
            $current_req_id = Dj_App_Util::generateHash();
        }

        Dj_App_Env::set(Dj_App_Util::REQ_ID_ENV_KEY, $current_req_id);

        return $current_req_id;
    }

    /**
     * Timezone-aware time() - returns current Unix timestamp in configured timezone
     * Falls back to server timezone if not configured in site.timezone
     *
     * Usage:
     * $timestamp = Dj_App_Util::time();
     *
     * @return int Unix timestamp
     */
    public static function time()
    {
        $timezone = self::getTimezone();

        if ($timezone) {
            $dt = new DateTime('now', $timezone);
            return $dt->getTimestamp();
        }

        return time();
    }

    /**
     * Timezone-aware strtotime() - converts string to Unix timestamp in configured timezone
     * Falls back to server timezone if not configured in site.timezone
     *
     * Usage:
     * $timestamp = Dj_App_Util::strtotime('2025-01-01 12:00:00');
     * $timestamp = Dj_App_Util::strtotime('+1 day');
     *
     * @param string $datetime Date/time string to parse
     * @param int|null $base_timestamp Optional anchor for a RELATIVE $datetime (default: now)
     * @return int|false Unix timestamp or false on failure
     */
    public static function strtotime($datetime, $base_timestamp = null)
    {
        if (empty($datetime)) {
            return false;
        }

        $result = false;
        $timezone = self::getTimezone();

        try {
            if ($timezone) {
                if (is_null($base_timestamp)) {
                    // The CONSTRUCTOR parses the string in $timezone, which is what makes
                    // an absolute date land on midnight the way strtotime() does. Building
                    // 'now' and calling modify() instead is WRONG: modify() sets only the
                    // fields the string names, so '2026-08-01' would keep the current clock
                    // time. It parses relative strings ('+1 day') just as well.
                    $dt = new DateTime($datetime, $timezone);
                } else {
                    // A base timestamp exists to anchor a RELATIVE string, and modify()
                    // applies it inside $timezone so DST shifts are handled. An absolute
                    // string here keeps the base's time-of-day rather than resetting it.
                    $dt = new DateTime('@' . $base_timestamp);
                    $dt->setTimezone($timezone);
                    $dt->modify($datetime);
                }

                $result = $dt->getTimestamp();

                return $result;
            }

            // Fallback to PHP's strtotime
            $result = is_null($base_timestamp) ? strtotime($datetime) : strtotime($datetime, $base_timestamp);
        } catch (Exception $e) {
            // relax
        }

        return $result;
    }

    /**
     * Timezone-aware date() - formats a timestamp in the configured timezone
     * Falls back to server timezone if not configured in site.timezone
     *
     * This is the OTHER HALF of strtotime(). A timestamp parsed in the configured zone
     * and then formatted by PHP's date() in the SERVER zone shifts the result — enough
     * to move '2026-08-01' back into July. Parse and format through the same pair or
     * through neither; mixing them is the bug.
     *
     * Usage:
     * $today = Dj_App_Util::date('Y-m-d');
     * $day = Dj_App_Util::date('Y-m-d', $timestamp);
     *
     * @param string $format date() format string
     * @param int|null $timestamp Unix timestamp (default: now)
     * @return string Formatted date, or '' when no format was given
     */
    public static function date($format, $timestamp = null)
    {
        if (empty($format)) {
            return '';
        }

        if (is_null($timestamp)) {
            $timestamp = time();
        }

        $timezone = Dj_App_Util::getTimezone();

        if (empty($timezone)) {
            $formatted = date($format, $timestamp);

            return $formatted;
        }

        // '@' builds the instant in UTC; setTimezone moves the WALL CLOCK to the
        // configured zone without changing the instant it points at.
        $dt = new DateTime('@' . $timestamp);
        $dt->setTimezone($timezone);
        $formatted = $dt->format($format);

        return $formatted;
    }

    /**
     * Get configured timezone or server default
     * Returns DateTimeZone object or null if using server default
     *
     * @return DateTimeZone|null
     */
    protected static function getTimezone()
    {
        static $timezone = false;

        if ($timezone !== false) {
            return $timezone;
        }

        $options_obj = Dj_App_Options::getInstance();
        $timezone_str = $options_obj->get('site.timezone');

        if (empty($timezone_str)) {
            $timezone = null;
            return $timezone;
        }

        try {
            $timezone = new DateTimeZone($timezone_str);
            return $timezone;
        } catch (Exception $e) {
            $timezone = null;
            return $timezone;
        }
    }

    /**
     * That's dj-content
     * Dj_App_Util::getContentDirName();
     * @return string
     */
    public static function getContentDirName()
    {
        $dir = 'dj-content';
        $dir = Dj_App_Hooks::applyFilter( 'app.config.content_dir_name', $dir );
        return $dir;
    }

    /**
     * That's the folder that contains /plugins and /themes/ and files/
     * Dj_App_Util::getContentDir();
     * @return string
     */
    public static function getContentDir()
    {
        $dir = Dj_App_Env::getEnvConst('DJEBEL_APP_CONTENT_DIR');

        if (empty($dir)) {
            $app_base_dir = Dj_App_Env::getEnvConst('DJEBEL_APP_CONTENT_PARENT_DIR');

            if (empty($app_base_dir)) {
                $app_base_dir = Dj_App_Util::getScriptDir();
            }

            if (empty($app_base_dir)) {
                $app_base_dir = Dj_App_Util::getDocRootDir();
            }

            $app_base_dir = empty($app_base_dir) ? Dj_App_Config::cfg(Dj_App_Config::APP_BASE_DIR) : $app_base_dir;
            $dir = $app_base_dir . '/' . Dj_App_Util::getContentDirName();
        }

        $dir = Dj_App_Hooks::applyFilter( 'app.config.content_dir', $dir );
        $dir = self::removeSlash($dir);
        return $dir;
    }

    /**
     * Get public content data directory with optional plugin/theme parameter
     * Creates organized directories for plugins in the public dj-content/data/app/ area
     * Similar to getCorePrivateDataDir but for public content
     *
     * Usage:
     * Dj_App_Util::getContentDataDir(['plugin' => 'my-plugin']);
     * Returns: /path/to/site/dj-content/data/app/plugins/my-plugin
     *
     * @param array $params Optional parameters (plugin or theme)
     * @return string The content data directory path
     */
    public static function getContentDataDir($params = [])
    {
        $dir = Dj_App_Util::getContentDir();

        if (empty($dir)) {
            return '';
        }

        $dir .= '/data/app';

        $ctx = [];
        $dir = Dj_App_Hooks::applyFilter('app.config.content_data_dir', $dir, $ctx);

        if (!empty($params['plugin'])) {
            $slug = $params['plugin'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $dir .= '/plugins/' . $slug;
            $dir = Dj_App_Hooks::applyFilter('app.config.content_data_plugin_dir', $dir, $ctx);
        } elseif (!empty($params['theme'])) {
            $slug = $params['theme'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $dir .= '/themes/' . $slug;
            $dir = Dj_App_Hooks::applyFilter('app.config.content_data_theme_dir', $dir, $ctx);
        }

        return $dir;
    }

    /**
     * The public URL of the content dir, optionally narrowed to one plugin or theme.
     * The URL half of getContentDataDir(), and it takes the same ['plugin' => …] /
     * ['theme' => …] shape. Never has a trailing slash.
     *
     * Dj_App_Util::getContentUrl();                        // …/dj-content
     * Dj_App_Util::getContentUrl([ 'plugin' => 'aaa', ]);  // …/dj-content/plugins/aaa
     * Dj_App_Util::getContentUrl([ 'theme' => 'bbb', ]);   // …/dj-content/themes/bbb
     *
     * The slug is formatted, so a caller cannot climb out of plugins/ or themes/ with it.
     *
     * @param array $params Optional plugin or theme slug
     * @return string
     */
    public static function getContentUrl($params = [])
    {
        $req_obj = Dj_App_Request::getInstance();
        $site_url = $req_obj->getSiteUrl();
        $site_url = Dj_App_Util::removeSlash($site_url);
        $content_dir_name = Dj_App_Util::getContentDirName();

        $url_parts = [ $site_url, ];
        $url_parts[] = $content_dir_name;

        if (!empty($params['plugin'])) {
            $slug = $params['plugin'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $url_parts[] = 'plugins';
            $url_parts[] = $slug;
        } elseif (!empty($params['theme'])) {
            $slug = $params['theme'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $url_parts[] = 'themes';
            $url_parts[] = $slug;
        }

        $content_url = implode('/', $url_parts);
        $content_url = Dj_App_Hooks::applyFilter('app.config.content_url', $content_url);

        return $content_url;
    }

    /**
     * Gets the content directory URL (site URL + content dir name)
     * Dj_App_Util::getContentDirUrl();
     *
     * Example: https://example.com/dj-content
     *
     * @return string Content directory URL
     */
    public static function getContentDirUrl()
    {
        static $content_dir_url = null;

        if (is_null($content_dir_url)) {
            $content_dir_url = Dj_App_Util::getContentUrl();
        }

        return $content_dir_url;
    }

    /**
     * Dj_App_Util::getDocRootDir();
     * @return string
     */
    public static function getDocRootDir()
    {
        $site_doc_root = empty($_SERVER['DOCUMENT_ROOT']) ? '' : $_SERVER['DOCUMENT_ROOT'];
        $site_doc_root = Dj_App_Config::cfg('app_doc_root_dir', $site_doc_root);
        $site_doc_root = Dj_App_Hooks::applyFilter( 'app.config.doc_root', $site_doc_root );
        $site_doc_root = self::removeSlash($site_doc_root);
        return $site_doc_root;
    }

    /**
     * Dj_App_Util::getScriptDir();
     * @return string
     */
    public static function getScriptDir()
    {
        if (empty($_SERVER['SCRIPT_FILENAME'])) { // apache
            return '';
        }

        $dir = dirname($_SERVER['SCRIPT_FILENAME']);

        return $dir;
    }

    /**
     * Gets the folder that's right above the document root or the script
     * Dj_App_Util::getSiteRootDir();
     * @return string
     */
    public static function getSiteRootDir()
    {
        $site_root_dir = Dj_App_Env::getEnvConst('DJEBEL_APP_SITE_ROOT_DIR');

        if (empty($site_root_dir)) {
            $site_doc_root = Dj_App_Util::getScriptDir();

            if (empty($site_doc_root)) {
                $site_doc_root = Dj_App_Util::getDocRootDir();
            }

            $site_root_dir = dirname($site_doc_root); // 1 level up usually!
            $site_root_dir = Dj_App_Config::cfg('app_site_root_dir', $site_root_dir);
        }

        $site_root_dir = Dj_App_Hooks::applyFilter( 'app.config.site_root_dir', $site_root_dir );
        $site_root_dir = self::removeSlash($site_root_dir);
        return $site_root_dir;
    }

    /**
     * Private djebel dir [e.g. .ht_djebel] for config, logs, data, cache. Can be in doc root but recommended outside.
     * Example: /home/user/mysite/.ht_djebel/ (contains conf/, logs/, data/, cache/)
     * On dev can be at same level as public/ e.g. /mysite/public/ and /mysite/.ht_djebel/
     * Detection: env DJEBEL_APP_PRIVATE_DIR > auto-scan from SCRIPT_FILENAME up > fallback to getSiteRootDir()
     * Dir name configurable via env DJEBEL_APP_CORE_PRIVATE_DIR_NAME (default: .ht_djebel)
     * Paths resolved via Dj_App_File_Util::resolvePath() ($HOME, ~/, symlinks, relative)
     * Dj_App_Util::getCorePrivateDir();
     * @param array $params
     * @return string
     */
    public static function getCorePrivateDir($params = [])
    {
        static $base_dir = null;

        // Resolve the base private dir once (the expensive scan/realpath); cache it.
        if (is_null($base_dir)) {
            $dir = Dj_App_Env::getEnvConst('DJEBEL_APP_PRIVATE_DIR');

            if (empty($dir)) {
                $priv_dir_name = Dj_App_Config::cfg('app.core.private_dir_name', '.ht_djebel');
                $script_dir = Dj_App_Util::getScriptDir();

                // Scan from script dir up to find private dir (handles symlinks)
                if (!empty($script_dir)) {
                    $check_dirs = [
                        $script_dir => 1,              // Script dir itself
                        dirname($script_dir) => 1,     // One level up (site root)
                        dirname($script_dir, 2) => 1,  // Two levels up
                    ];

                    foreach ($check_dirs as $candidate_dir => $enabled) {
                        if (empty($enabled)) {
                            continue;
                        }

                        $check_path = $candidate_dir . '/' . $priv_dir_name;

                        if (is_dir($check_path)) {
                            $dir = $check_path;
                            break;
                        }
                    }
                }

                // Fallback to original hardcoded path
                if (empty($dir)) {
                    $dir = Dj_App_Util::getSiteRootDir() . '/' . $priv_dir_name;
                }
            }

            // Resolve $HOME, ~/, symlinks etc.
            $dir = Dj_App_File_Util::resolvePath($dir);
            $base_dir = Dj_App_Hooks::applyFilter( 'app.config.djebel_private_dir', $dir );
        }

        $dir = $base_dir;

        // Smart sub-location under app/, sanitized — ['app' => 'lib'] -> .ht_djebel/app/lib
        if (!empty($params['app'])) {
            $sub = Dj_App_String_Util::formatStringId($params['app']);
            $dir = $base_dir . '/app/' . $sub;
        }

        return $dir;
    }

    /**
     * @param array $params
     * @return string
     */
    public static function getCorePrivateDataDir($params = [])
    {
        $dir = Dj_App_Util::getCorePrivateDir();

        if (empty($dir)) {
            return '';
        }

        $dir .= '/data/app';

        $ctx = [];
        $dir = Dj_App_Hooks::applyFilter( 'app.config.djebel_private_data_dir', $dir, $ctx );

        if (!empty($params['plugin'])) {
            $slug = $params['plugin'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $dir .= '/plugins/' . $slug;
            $dir = Dj_App_Hooks::applyFilter( 'app.config.djebel_private_data_plugin_dir', $dir, $ctx );
        } else if (!empty($params['theme'])) {
            $slug = $params['theme'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $dir .= '/themes/' . $slug;
            $dir = Dj_App_Hooks::applyFilter( 'app.config.djebel_private_data_theme_dir', $dir, $ctx );
        }

        return $dir;
    }

    /**
     * Get core cache directory with optional plugin parameter
     * @param array $params
     * @return string
     */
    public static function getCoreCacheDir($params = [])
    {
        $dir = Dj_App_Util::getCorePrivateDir();

        if (empty($dir)) {
            return '';
        }

        $dir .= '/data/cache';

        $ctx = [];
        $dir = Dj_App_Hooks::applyFilter('app.config.djebel_cache_dir', $dir, $ctx);

        if (!empty($params['plugin'])) {
            $slug = $params['plugin'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $dir .= '/plugins/' . $slug;
            $dir = Dj_App_Hooks::applyFilter('app.config.djebel_cache_plugin_dir', $dir, $ctx);
        }

        return $dir;
    }

    /**
     * Get core temporary directory with optional plugin parameter
     * @param array $params
     * @return string
     */
    public static function getCoreTempDir($params = [])
    {
        $dir = Dj_App_Util::getCorePrivateDir();

        if (empty($dir)) {
            return '';
        }

        $dir .= '/data/tmp';

        $ctx = [];
        $dir = Dj_App_Hooks::applyFilter('app.config.djebel_temp_dir', $dir, $ctx);

        if (!empty($params['plugin'])) {
            $slug = $params['plugin'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $dir .= '/plugins/' . $slug;
            $dir = Dj_App_Hooks::applyFilter('app.config.djebel_temp_plugin_dir', $dir, $ctx);
        }

        return $dir;
    }

    /**
     * @param array $params
     * @return string
     */
    public static function getCoreConfDir($params = [])
    {
        $config_dir_env = Dj_App_Env::getEnvConst('DJEBEL_APP_CONF_DIR');

        if (!empty($config_dir_env)) {
            return $config_dir_env;
        }

        $config_dir = Dj_App_Config::cfg('app.core.conf_dir');

        if (!empty($config_dir)) {
            return $config_dir;
        }

        $config_dir = Dj_App_Util::getCorePrivateDir() . '/conf';
        $config_dir = Dj_App_Hooks::applyFilter( 'app.config.djebel_conf_dir', $config_dir );

        if (!empty($params['plugin'])) {
            $slug = $params['plugin'];
            $slug = Dj_App_String_Util::formatStringId($slug);
            $config_dir .= '/plugins/' . $slug;
            $ctx = [ 'plugin' => $slug, ];
            $config_dir = Dj_App_Hooks::applyFilter( 'app.config.plugin_conf_dir', $config_dir, $ctx );
        }

        return $config_dir;
    }

    /**
     * Prints output and stops processing.
     * Dj_App_Util::die('Error message', 'Error title', ['code' => 500]);
     * Dj_App_Util::die('Error message', ['code' => 404]);
     * @param string $content
     * @param string|array $title Smart param: the title or the $args array
     * @param array $args
     * @return void
     */
    public static function die($content, $title = '', $args = []) {
        // Smart params: the 2nd arg may carry the args array instead of a title.
        if (is_array($title)) {
            $args = $title;
            $title = empty($args['title']) ? '' : $args['title'];
        }

        $code = empty($args['code']) ? 500 : (int) $args['code'];
        $content = Dj_App_Hooks::applyFilter('app.page.die.content', $content);
        
        $options = [
            'status_code' => $code,
        ];

        Dj_App_HTML::renderPage($content, $title ?: 'Application Error', $options);
    }

    /**
     * Returns the times that were logged.
     * @return array
     */
    public static function getTimes() {
        return self::$times;
    }

    /**
     * Dj_App_Util::getAdminDir();
     * @return string
     */
    public static function getAdminDir()
    {
        $dir = Dj_App_Env::getEnvConst('DJEBEL_APP_CORE_DIR') . '/admin';
        $dir = Dj_App_Env::getEnvConst('DJEBEL_APP_ADMIN_DIR', $dir);
        $dir = Dj_App_Hooks::applyFilter( 'app.admin.dir', $dir );
        return $dir;
    }

    /**
     * Dj_App_Util::sortByPriority();
     * Sorts two arrays by priority. Could be used for tabs, plugins, etc.
     * @param array $a
     * @param array $b
     * @return int
     * @throws Dj_App_Exception
     */
    // create a static function to sort by priority.
    public static function sortByPriority( $a, $b ) {
        if (!is_array($a) || !is_array($b)) {
            throw new Dj_App_Exception('Both sort arguments must be arrays');
        }

        $a_prio = 50;
        $b_prio = 50;

        if (isset($a['priority'])) {
            $a_prio = $a['priority'];
        } elseif (isset($a['dj_load_priority'])) {
            $a_prio = $a['dj_load_priority'];
        }

        if (isset($b['priority'])) {
            $b_prio = $b['priority'];
        } elseif (isset($b['dj_load_priority'])) {
            $b_prio = $b['dj_load_priority'];
        }

        $a_prio = (int) $a_prio;
        $b_prio = (int) $b_prio;

        return $a_prio - $b_prio;
    }


    /**
     *
     * Receives a small buffer and parses meta info in the plugin or theme file's header.
     * A value written whole in brackets, `tags: [php, web]`, comes back as a list; any other
     * value is its trimmed text, a bracket inside it included.
     * Dj_App_Util::extractMetaInfo()
     * @param string $buff
     * @return Dj_App_Result the parsed header under `meta_info`. It is also still spread across
     *                       the data bag for callers written before the key existed; read the
     *                       key, because the bag carries this method's own timing beside it.
     */
    public static function extractMetaInfo($buff)
    {
        $res_obj = new Dj_App_Result();
        Dj_App_Util::microtime( __METHOD__ );

        try {
            if (empty($buff)) {
                throw new Dj_App_Exception('Empty buffer.');
            }

            $small_buff = substr($buff, 0, 50);

            if (strpos($small_buff, ':') === false) {
                throw new Dj_App_Exception('Missing field separator : in meta data');
            }

            $meta = [];
            $lines = explode("\n", $buff);
            $lines = array_filter($lines);

            foreach ($lines as $line) {
                $line = Dj_App_String_Util::trim($line);

                if (empty($line)) {
                    continue;
                }

                $first_char = substr($line, 0, 1);

                // Let's get the last chars and remove any leading/trailing spaces to see if it's a ;
                // if it is that means that the code starts and we need to stop processing the meta info.
                $last_chars = substr($line, -2);
                $last_chars = trim($last_chars);

                // skip comments, empty lines and non-alphabetic lines
                if ($first_char == '#'
                    || $first_char == ';'
                    || $last_chars == '*/' // closing comment
                    || !ctype_alpha($first_char)
                    || ($first_char == '/' && in_array(substr($line, 1, 1), ['/', '*']))
                ) {
                    continue;
                }

                // Find position of first colon
                $pos = strpos($line, ':');

                if ($pos === false) {
                    continue;
                }

                // We're done processing the meta info
                if ($last_chars == ';' // code?
                    || (stripos($line, 'addFilter(') !== false)
                    || (stripos($line, 'addAction(') !== false)
                    || (stripos($line, 'define(') !== false)
                ) {
                    break;
                }

                $key = substr($line, 0, $pos);
                $value = substr($line, $pos + 1);

                $key = Dj_App_String_Util::formatKey($key);
                $value = Dj_App_String_Util::trim($value);

                // Array notation is a whole value in brackets, as in YAML: [item1, item2, item3].
                // A bracket anywhere else is text: "Why do I see [200~ when I paste?" stays a string.
                $is_list = !empty($value) && $value[0] == '[' && substr($value, -1) == ']';

                if ($is_list) {
                    $value = Dj_App_String_Util::trim($value, '[]');

                    if (strpos($value, ',') !== false) {
                        $items = explode(',', $value);
                        $items = Dj_App_String_Util::trim($items, '\'"');
                        $value = array_filter($items);
                    } else {
                        $value = empty($value) ? [] : (array) $value;
                    }
                }

                $meta[$key] = $value;
            }

            $meta['type']  = '';

            if (!empty($meta['dj_plugin_name'])) {
                $meta['type'] = 'plugin';
            } else if (!empty($meta['dj_theme_name'])) {
                $meta['type'] = 'theme';
            }

            $res_obj->status(true);
            $res_obj->meta_info = $meta;

            // The parsed fields spread across the bag as well: callers predating meta_info read
            // them that way. Dropped once none are left.
            $res_obj->data($meta);
        } catch (Exception $e) {
            $res_obj->populate($e);
        } finally {
            $res_obj->exec_time = Dj_App_Util::microtime( __METHOD__ );
        }

        return $res_obj;
    }

    const MSG_ERROR = 0;
    const MSG_SUCCESS = 1;
    const MSG_NOTICE = 2;

    /**
     * Dj_App_Util::msg();
     * Dj_App_Util::msg('', Dj_App_Util::MSG_ERROR);
     * Dj_App_Util::msg('', Dj_App_Util::MSG_SUCCESS);
     * Dj_App_Util::msg('', Dj_App_Util::MSG_NOTICE);
     * a simple status message, no formatting except color
     *
     * The text is escaped here, so a caller passes it as it is: an exception's message or a
     * visitor's input shows as text, never as markup. A list shows one line per item. A caller
     * that built its own markup, and escaped what went into it, says so with is_html.
     *
     * @param string|array $msg plain text, or a list of lines
     * @param int|bool $status one of the MSG_* constants
     * @param int|array $use_inline_css 1 for inline colors, or an array of data attributes
     * @param array $params is_html: the text is markup the caller made safe, shown as it is
     * @return string the box's HTML
     */
    public static function msg($msg, $status = self::MSG_ERROR, $use_inline_css = 0, $params = []) {
        $id = 'dj-app';
        $cls = $extra = $inline_css = $extra_attribs = '';
        $msg_lines = is_array($msg) ? $msg : [ $msg, ];

        // Each line is escaped before the join, so the break between two lines stays markup.
        if (empty($params['is_html'])) {
            $msg_lines = Dj_App_HTML::escHtml($msg_lines);
        }

        $msg_text_html = join("\n<br/>", $msg_lines);
        $icon = 'exclamation-sign';

        if ( $status === 2 || $status == self::MSG_NOTICE) { // notice
            $cls = 'dj-app-info alert alert-info';
        } elseif ( $status === 6 ) { // dismissable notice
            $cls = 'dj-app-info alert alert-danger alert-dismissable';
            $extra = " <button type='button' class='close' data-dismiss='alert' aria-hidden='false'><span aria-hidden='true'>&times;</span><span class='__sr-only'>Close</span></button>";
            //$extra = " <button type='button' class='close' data-dismiss='alert' aria-hidden='false'>X</button>";
        } elseif ( $status === 4 ) { // dismissable notice
            $cls = 'dj-app-info alert alert-info alert-dismissable';
            $extra = " <button type='button' class='close' data-dismiss='alert' aria-hidden='false'><span aria-hidden='true'>&times;</span><span class='__sr-only'>Close</span></button>";
            //$extra = " <button type='button' class='close' data-dismiss='alert' aria-hidden='false'>X</button>";
        } elseif ( $status == 0 || $status === false || $status === self::MSG_ERROR ) {
            $cls = 'dj-app-error alert alert-danger';
            $icon = 'remove';
        } elseif ( $status == 1 || $status === true || $status === self::MSG_SUCCESS ) {
            $cls = 'dj-app-success alert alert-success';
            $icon = 'ok';
        }

        if (is_array($use_inline_css)) {
            $extra_attribs = Dj_App_Util::convertArrayToDataAttr($use_inline_css);
        } elseif (!empty($use_inline_css)) {
            $inline_css = empty($status) ? 'background-color:red;' : 'background-color:green;';
            $inline_css .= 'text-align:center;margin-left: auto; margin-right:auto; padding-bottom:10px;color:white;';
        }

        $icon_tpl = "<span class='glyphicon glyphicon-{icon}' aria-hidden='true'></span>";

        $icon_map = [
            'icon' => $icon,
        ];

        $msg_icon = Dj_App_Util::replaceTags($icon_tpl, $icon_map);
        $msg_html = $msg_icon . ' ' . $msg_text_html;

        $msg_tpl = "\n<div id='{id}-notice' class='{cls}' style='{inline_css}' {extra_attribs}>{msg} {extra}</div>\n";

        $replace_map = [
            'id' => $id,
            'cls' => $cls,
            'inline_css' => $inline_css,
            'extra_attribs' => $extra_attribs,
            'msg' => $msg_html,
            'extra' => $extra,
        ];

        $str = Dj_App_Util::replaceTags($msg_tpl, $replace_map);

        return $str;
    }

    /**
     * Convert array to HTML5 data attributes
     * Dj_App_Util::convertArrayToDataAttr(['user_id' => '123', 'action' => 'delete'])
     * Returns: data-user-id='123' data-action='delete'
     *
     * Values are escaped with ENT_QUOTES, which covers the single quote too, so
     * a value can never close the attribute it sits in.
     *
     * @param array $data
     * @return string
     */
    public static function convertArrayToDataAttr($data) {
        if (empty($data) || !is_array($data)) {
            return '';
        }

        $attributes = [];

        foreach ($data as $key => $value) {
            $key = Dj_App_String_Util::formatKey($key);
            $key = str_replace('_', '-', $key);
            $value_esc = dj_esc_attr($value);
            $attributes[] = "data-{$key}='{$value_esc}'";
        }

        $result = implode(' ', $attributes);

        return $result;
    }

    /**
     * Quick check if it's an HTML for some tags. With no params it looks for a whole page: <html
     * or <head in the first 1 KB, or <body in the first 50 KB. any_tag counts any tag instead, so
     * a fragment such as <p>Hi</p> is HTML too; len_bytes is how much of the start is read.
     * Dj_App_Util::isHTML($buff);
     * Dj_App_Util::isHTML($buff, [ 'len_bytes' => 100, 'any_tag' => 1, ]);
     * @param string $buff
     * @param array $params len_bytes (the windows above unless passed), any_tag (off unless passed)
     * @return bool
     */
    public static function isHTML($buff, $params = []) {
        if (empty($buff) || !is_string($buff)) {
            return false;
        }

        $len_bytes = 0;
        $is_any_tag = false;

        // Every page render asks with no params, and two field reads cost it more than the check
        if (!empty($params)) {
            $len_bytes = Dj_App_Util::getField('len_bytes', $params, 0, Dj_App_Util::CAST_ABS_INT);
            $is_any_tag = Dj_App_Util::getField('any_tag', $params, false);
        }

        $head_len = empty($len_bytes) ? 1024 : $len_bytes;
        $small_buff = substr($buff, 0, $head_len); // first ? KB

        if ($is_any_tag) {
            if (strpos($small_buff, '<') === false) {
                return false;
            }

            // A tag that opens or closes an element, or starts a doctype or a comment, as in <p>,
            // </div>, <br/>, <a href="x">, <!DOCTYPE html> or <!-- note -->. Not a tag: "a < b",
            // <john@example.com>, <https://example.com>
            if (preg_match('#<(?:!doctype\s|!--|/?[a-z][a-z\d]*(?:\s[^<>]*)?/?>)#i', $small_buff)) {
                return true;
            }

            return false;
        }

        if (stripos($small_buff, '<html') !== false) {
            return true;
        }

        if (stripos($small_buff, '<head') !== false) {
            return true;
        }

        $body_len = empty($len_bytes) ? 50 * 1024 : $len_bytes;
        $small_buff = substr($buff, 0, $body_len); // first ? KB

        if (stripos($small_buff, '<body') !== false) {
            return true;
        }

        return false;
    }

    /**
     * Runs some hooks in case the theme didn't run them and inject the content automatically.
     * Dj_App_Util::autoInjectSysHookContent($buff);
     * @param string $buff
     * @return string
     */
    public static function autoInjectSysHookContent($buff)
    {
        if (!Dj_App_Util::isHTML($buff)) {
            return $buff;
        }

        $auto_inject_hook_content = [
            'app.page.html.head' => '</head>',
            'app.page.html.body.start' => '<body',
            'app.page.html.body.end' => '</body>',
        ];

        foreach ($auto_inject_hook_content as $hook => $content) {
            if (Dj_App_Hooks::hasRun($hook)) {
                continue;
            }

            $hook_content = Dj_App_Hooks::captureHookOutput($hook);

            if (empty($hook_content)) {
                continue;
            }

            $new_buff = Dj_App_Util::injectContent($hook_content, $buff, $content);

            if (!empty($new_buff)) {
                $buff = $new_buff;
            }
        }

        return $buff;
    }

    /**
     * Injects body classes into the buffer.
     * Dj_App_Util::injectBodyClasses($buff);
     * @param string $buff
     * @return string
     */
    public static function injectBodyClasses($buff) {
        if (!Dj_App_Util::isHTML($buff)) {
            return $buff;
        }

        $body_start_pos = stripos($buff, '<body');

        if ($body_start_pos === false) {
            return $buff;
        }

        $body_end_pos = stripos($buff, '>', $body_start_pos);

        // this contains just the <body ...> tag
        $body_chunk = substr($buff, $body_start_pos, $body_end_pos - $body_start_pos + 1);

        // Initialize body classes array
        $body_classes = [];

        // First try to find class attribute directly
        $class_start_pos = stripos($body_chunk, 'class=');

        if ($class_start_pos !== false) {
            // Found class attribute, extract using string functions
            // Move position after 'class=' (6 chars: 5 for 'class' + 1 for '=')
            $pos_after_equals = $class_start_pos + 6;
            $next_char = substr($body_chunk, $pos_after_equals, 1);
            
            // Handle quoted and unquoted class values
            if ($next_char === '"' || $next_char === "'") {
                // For quoted values: skip quote char and find matching end quote
                $class_end_pos = strpos($body_chunk, $next_char, $pos_after_equals + 1);
                $class_start_offset = $pos_after_equals + 1;
                $removal_end = $class_end_pos + 1; // Include the closing quote
            } else {
                // For unquoted values: find next space or closing bracket
                $class_end_pos = strpos($body_chunk, ' ', $pos_after_equals);

                if ($class_end_pos === false) {
                    $class_end_pos = strpos($body_chunk, '>', $pos_after_equals);
                }

                $class_start_offset = $pos_after_equals;
                $removal_end = $class_end_pos;
            }
            
            if ($class_end_pos !== false) {
                $existing_classes = substr($body_chunk, $class_start_offset, $class_end_pos - $class_start_offset);
                $existing_classes = explode(' ', $existing_classes);
                $body_classes = $existing_classes;
                
                // Remove just the class="..." attribute, preserving other attributes
                $removal_start = $class_start_pos - 1; // Include the space before class=
                $buff = substr($buff, 0, $body_start_pos + $removal_start) . 
                        substr($buff, $body_start_pos + $removal_end);
            }
        }

        $req_obj = Dj_App_Request::getInstance();
        $req_url = $req_obj->getCleanRequestUrl();
        $req_url = trim($req_url, '/'); // remove leading/trailing slashes so we don't end up with empty elements later

        // the $req_url should be look like e.g. contact or services or products/product123
        if (!empty($req_url)) {
            $page_slugs = [];
            $page_slugs = explode('/', $req_url);
            $page_slugs[] = 'dj-app-page-body'; // Add our new classes after collecting all others
            $page_slugs[] = $req_url; // let's put the full link too and not just its parts

            foreach ($page_slugs as $page_slug) {
                $page_slug = 'dj-app-page-' . $page_slug;
                $page_slug = Dj_App_String_Util::formatStringId($page_slug, Dj_App_String_Util::FORMAT_CONVERT_TO_DASHES);
                $body_classes[] = $page_slug;
            }
        }

        $body_classes = array_filter($body_classes); // rm empty elements just in case
        $body_classes = array_unique($body_classes); // everybody is unique
        natsort($body_classes);

        $body_classes = Dj_App_Hooks::applyFilter("app.page.body_class", $body_classes);

        if (empty($body_classes)) {
            return $buff;
        }

        // Replace <body with new class attribute
        $body_class_str = implode(' ', $body_classes);
        $replace_body_with_classes = sprintf('<body class="%s"', $body_class_str);
        $buff = str_ireplace('<body', $replace_body_with_classes, $buff);

        return $buff;
    }

    /**
     * Recursively converts data to arrays.
     * Supports only: scalars, arrays, and objects with public properties.
     * All empty values and unsupported types become empty arrays.
     * Cycles are safe — the depth cap bottoms a self-referencing object out as [].
     * Dj_App_Util::toArray();
     * @param mixed $data The data to convert
     * @param int $depth Internal recursion level — omit it.
     * @return array
     */
    public static function toArray($data, $depth = 0)
    {
        if ($depth > 100) {
            return [];
        }

        // Handle empty values consistently
        if (empty($data)) {
            return [];
        }

        // Handle scalar values as single-element arrays
        if (is_scalar($data)) {
            return [ $data, ];
        }

        if (is_array($data)) {
            $result = [];
            $next_depth = $depth + 1;

            foreach ($data as $key => $value) {
                $result[$key] = Dj_App_Util::toArray($value, $next_depth);
            }

            return $result;
        }

        // Objects: public properties only — get_object_vars sees exactly what the old
        // ReflectionProperty::IS_PUBLIC loop saw, without instantiating a reflector.
        if (is_object($data)) {
            $props = get_object_vars($data);
            $result = [];
            $next_depth = $depth + 1;

            foreach ($props as $prop_name => $value) {
                // A callable stored in a property isn't data (same skip as before).
                if (is_callable($value)) {
                    continue;
                }

                $result[$prop_name] = Dj_App_Util::toArray($value, $next_depth);
            }

            return $result;
        }

        // Everything else becomes an empty array
        return [];
    }

    const FLAG_LEADING = 2;
    const FLAG_TRAILING = 4;
    const FLAG_BOTH = self::FLAG_LEADING | self::FLAG_TRAILING;

    /**
     * Dj_App_Util::addSlash();
     * @param string $url
     * @param int $flags FLAG_LEADING and/or FLAG_TRAILING (default: FLAG_TRAILING)
     * @return string
     */
    static public function addSlash($url, $flags = self::FLAG_TRAILING)
    {
        if (empty($url) || empty($flags)) {
            return empty($url) ? '/' : $url;
        }

        // Add leading slash
        if ($flags & self::FLAG_LEADING) {
            $first_char = substr($url, 0, 1);
            
            if ($first_char != '/') {
                $url = '/' . $url;
            }
        }

        // Add trailing slash
        if ($flags & self::FLAG_TRAILING) {
            $last_char = substr($url, -1);
            
            if ($last_char != '/') {
                $url .= '/';
            }
        }

        return $url;
    }

    /**
     * Dj_App_Util::removeSlash();
     * @param string $url
     * @param int $flags FLAG_LEADING and/or FLAG_TRAILING (default: FLAG_TRAILING)
     * @return string
     */
    static public function removeSlash($url = '', $flags = self::FLAG_TRAILING) {
        if (empty($url) || empty($flags)) {
            return empty($url) ? '' : $url;
        }

        // Remove leading slashes
        if ($flags & self::FLAG_LEADING) {
            $first_char = substr($url, 0, 1);

            if ($first_char == '/' || $first_char == '\\') {
                $url = ltrim($url, '/\\');
            }
        }

        // Remove trailing slashes
        if ($flags & self::FLAG_TRAILING) {
            $last_char = substr($url, -1);

            if ($last_char == '/' || $last_char == '\\') {
                $url = rtrim($url, '/\\');
            }
        }

        return $url;
    }

    /**
     * Injects content relative to a specified HTML tag in the buffer.
     * Automatically detects injection position based on tag type:
     * - Closing tags (</tag>): injects before
     * - Opening tags (<tag>): injects after
     * 
     * Usage:
     * ```php
     * // Auto-detects to inject before </body>
     * $buff = Dj_App_Util::injectContent(
     *     '<script>console.log("hello")</script>',
     *     $buff,
     *     '</body>'
     * );
     * 
     * // Auto-detects to inject after <body
     * $buff = Dj_App_Util::injectContent(
     *     '<div class="wrapper">',
     *     $buff,
     *     '<body'
     * );
     * 
     * // Override auto-detection
     * $buff = Dj_App_Util::injectContent(
     *     '<meta charset="utf-8">',
     *     $buff,
     *     '<head',
     *     Dj_App_Util::INJECT_BEFORE
     * );
     * ```
     * 
     * @param string $content The content to inject
     * @param string $buff The HTML buffer to inject content into
     * @param string $tag The HTML tag to target
     * @param int|null $where Optional override for injection position (INJECT_BEFORE or INJECT_AFTER)
     * @return string Modified buffer with injected content
     */
    public static function injectContent($content, $buff, $tag, $where = null) {
        if (empty($buff) || empty($tag) || empty($content)) {
            return $buff;
        }

        // Auto-detect injection position if not specified
        if ($where === null) {
            $where = (substr($tag, 0, 2) === '</') ? self::INJECT_BEFORE : self::INJECT_AFTER;
        }

        // Find the tag position case-insensitively
        $tag_pos = stripos($buff, $tag);

        if ($tag_pos === false) {
            return $buff;
        }

        // For opening tags without '>', find where the tag ends
        if ($where === self::INJECT_AFTER && substr($tag, -1) !== '>') {
            $tag_end_pos = strpos($buff, '>', $tag_pos);
            
            if ($tag_end_pos === false) {
                return $buff;
            }
            
            $insertion_point = $tag_end_pos + 1;
        } else {
            $insertion_point = $where === self::INJECT_BEFORE ? $tag_pos : $tag_pos + strlen($tag);
        }

        // Insert the content at the determined position
        return substr_replace($buff, $content, $insertion_point, 0);
    }

    /**
     * Get/Set/Delete data in the registry
     * MERGES arrays by default when setting data with an existing key
     *
     * Usage:
     * // Set data (merges if key exists and both values are arrays)
     * Dj_App_Util::data('key', 'value');
     * Dj_App_Util::data('page_data', ['title' => 'Test']);
     * Dj_App_Util::data('page_data', ['author' => 'John']); // Merges with existing
     *
     * // Get data
     * $value = Dj_App_Util::data('key');
     *
     * // Delete data
     * Dj_App_Util::data('key', null);
     *
     * @param string $key The key to get/set/delete
     * @param mixed $val The value to set (null to delete)
     * @return mixed The value if getting, empty string if not found, or the value that was set
     */
    public static function data($key, $val = null)
    {
        // Delete mode
        if (func_num_args() === 2 && $val === null) {
            unset(self::$registry[$key]);
            return null;
        }

        // Set mode (with merge support for arrays)
        if (func_num_args() === 2) {
            // If both existing and new values are arrays, merge them
            if (is_array($val) && isset(self::$registry[$key]) && is_array(self::$registry[$key])) {
                self::$registry[$key] = array_merge(self::$registry[$key], $val);
                return self::$registry[$key];
            }

            // Otherwise, just set the value
            self::$registry[$key] = $val;
            return $val;
        }

        // Get mode
        return isset(self::$registry[$key]) ? self::$registry[$key] : '';
    }

    /**
     * Set data in the registry (OVERRIDES existing value, does not merge)
     * Use this when you want to replace data completely instead of merging
     *
     * Usage:
     * // Set data (replaces any existing value)
     * Dj_App_Util::setData('key', 'value');
     * Dj_App_Util::setData('page_data', ['title' => 'New']); // Replaces all existing data
     *
     * @param string $key The key to set
     * @param mixed $val The value to set
     * @return mixed The value that was set
     */
    public static function setData($key, $val)
    {
        self::$registry[$key] = $val;
        return $val;
    }

    const CAST_INT = 2;
    const CAST_ABS_INT = 4;
    const PARTIAL_MATCH = 32;

    // How many parsed field names getField() remembers. A field name is a code literal at
    // nearly every call site, so the real population is a few dozen for the life of a process
    // — the cap only exists so a caller that BUILDS names cannot grow the map without end.
    const FIELD_CACHE_MAX = 512;

    /**
     * Gets field from the params. The key can partially match internal vars —
     * the dash and underscore forms of a key are interchangeable in BOTH
     * directions, and casting follows the default's TYPE (int / float / array / bool) or
     * the explicit flags (CAST_INT, CAST_ABS_INT).
     * Dj_App_Util::getField();
     * @param string|array $field Field name(s) to search for (can be comma/pipe separated)
     * @param array $params Array to search in
     * @param mixed $default_val Default value if field not found. Its type decides the read: 0 an
     *                           int, 1.5 a float, [] a list, and true or false a yes or no.
     * @param int $flags Optional flags (CAST_INT, CAST_ABS_INT, PARTIAL_MATCH)
     * @return string|array|object|int|float|bool
     */
    public static function getField($field, $params = [], $default_val = '', $flags = 0) {
        if (empty($field)) {
            return $default_val;
        }

        if (empty($params)) {
            return $default_val;
        }

        $params = (array) $params;

        // Fast path: a plain single-token field that's a direct key hit — the
        // overwhelmingly common call. Skips the split/clean pipeline (~80% of the
        // cost) and the fuzzy machinery. strpbrk guards it — a field carrying a
        // separator/whitespace (which the full path would split or trim) or a
        // non-direct hit (nested-only / fuzzy) falls through to the full path.
        if (is_string($field)
            && isset($params[$field])
            && (strpbrk($field, "|,; \t\n\r\0\x0B") === false)
            && $params[$field] !== '') {

            $field_val = $params[$field];

            // Nearly every read asks for text, so it doesn't even pay for the call.
            if ($default_val !== '' || !empty($flags)) {
                $field_val = Dj_App_Util::castField($field_val, $default_val, $flags);
            }

            return $field_val;
        }

        // Parsing a field NAME is pure — the same name always yields the same tokens — and at
        // nearly every call site the name is a code literal, so a handful of them repeat for
        // the life of the process. Remembered once, which takes the split/trim/unique pipeline
        // off every MISS, where it used to run in full before the fuzzy pass below.
        static $field_tokens_cache = [];

        $field_cache_key = is_string($field) ? $field : '';
        $multiple_fields = [];

        if (strlen($field_cache_key) > 0 && isset($field_tokens_cache[$field_cache_key])) {
            $multiple_fields = $field_tokens_cache[$field_cache_key];
        }

        if (empty($multiple_fields)) {
            if (is_array($field)) {
                $multiple_fields = $field;
            } elseif (is_scalar($field)) {
                $alias_separator_chars = [ '|', ';', ];
                $field_tokens_str = str_replace($alias_separator_chars, ',', $field);
                $multiple_fields = explode(',', $field_tokens_str);
            } else {
                $field_type = is_object($field) ? get_class($field) : gettype($field);

                throw new Dj_App_Exception('Bad variable type for field', [
                    'code' => 'app.core.lib.util.get_field.bad_field_type',
                    'field_type' => $field_type,
                ]);
            }

            // Skip non-scalar keys and trim
            $multiple_fields = array_filter($multiple_fields, 'is_scalar');
            $multiple_fields = Dj_App_String_Util::trim($multiple_fields);
            $multiple_fields = array_unique($multiple_fields);
            $multiple_fields = array_filter($multiple_fields);

            if (strlen($field_cache_key) > 0 && count($field_tokens_cache) < Dj_App_Util::FIELD_CACHE_MAX) {
                $field_tokens_cache[$field_cache_key] = $multiple_fields;
            }
        }

        // The spellings a token can wear depend on the TOKEN and nothing else, so they are
        // remembered with it. A token that throws below is never reached by the cache and
        // throws every time, exactly as before.
        static $option_variants_cache = [];

        // Try each field option
        foreach ($multiple_fields as $one_option) {
            $option_variants = [];

            if (isset($option_variants_cache[$one_option])) {
                $option_variants = $option_variants_cache[$one_option];
            }

            if (empty($option_variants)) {
                // A key name never contains whitespace (surrounding spaces were trimmed above); a
                // token that STILL has whitespace is a caller bug. strpbrk (not preg) — C byte scan.
                if (strpbrk($one_option, " \t\n\r\0\x0B") !== false) {
                    throw new Dj_App_Exception('Field name contains whitespace', [
                        'code' => 'app.core.lib.util.get_field.field_has_whitespace',
                        'field' => $one_option,
                    ]);
                }

                // The spelling variants, probed in PRIORITY order: the exact form, then
                // the fully dashed / fully underscored forms, then the COLLAPSED form —
                // so when a params bag carries several spellings, the one closest to
                // what the caller asked for wins deterministically.
                $option_variants = [ $one_option, ];
                $has_separator = strpbrk($one_option, '-_') !== false;

                if ($has_separator) {
                    $strip_separator_chars = [ '-', '_', ];

                    $option_variants[] = str_replace('_', '-', $one_option);
                    $option_variants[] = str_replace('-', '_', $one_option);
                    $option_variants[] = str_replace($strip_separator_chars, '', $one_option);
                    $option_variants = array_unique($option_variants);
                }

                if (count($option_variants_cache) < Dj_App_Util::FIELD_CACHE_MAX) {
                    $option_variants_cache[$one_option] = $option_variants;
                }
            }

            foreach ($option_variants as $option_variant) {
                // Resolve from the direct key, then the nested 'data' array.
                if (isset($params[$option_variant]) && $params[$option_variant] !== '') {
                    $field_val = $params[$option_variant];
                } elseif (isset($params['data'][$option_variant]) && $params['data'][$option_variant] !== '') {
                    $field_val = $params['data'][$option_variant];
                } else {
                    continue;
                }

                $field_val = Dj_App_Util::castField($field_val, $default_val, $flags);

                return $field_val;
            }
        }

        // Try fuzzy matching if no exact match found. Build the candidate key
        // list keeping every PRESENT value — drop only '' / null, NOT via
        // array_filter() which would also discard a legitimate '0' value and
        // make a 0-valued dash/underscore key invisible to the match below.
        $params_filtered = [];

        foreach ($params as $param_key => $param_val) {
            if ($param_val === '' || is_null($param_val)) {
                continue;
            }

            $params_filtered[$param_key] = $param_val;
        }

        $keys = array_keys($params_filtered);
        rsort($keys);

        // The pattern is built from the field NAME and the partial-match flag and nothing else,
        // so it is remembered against them — a miss used to quote, fold and compile a fresh
        // regex on every single call. The folded lookup name rides along, because it is what
        // stands in when the grep below matches nothing.
        static $field_search_cache = [];

        $partial_match = $flags & Dj_App_Util::PARTIAL_MATCH;
        $search_cache_key = $field_cache_key . '#' . $partial_match;
        $search_pattern = '';
        $lookup_field = '';

        if (strlen($field_cache_key) > 0 && isset($field_search_cache[$search_cache_key])) {
            $search_pattern = $field_search_cache[$search_cache_key]['pattern'];
            $lookup_field = $field_search_cache[$search_cache_key]['lookup_field'];
        }

        if (strlen($search_pattern) == 0) {
            $lookup_field = implode('__PIPE__', $multiple_fields);

            // Bound the lookup key length — field names are short; this caps the
            // regex built below so a pathological input can't blow it up.
            $lookup_field = substr($lookup_field, 0, 100);

            // Fold the lookup key's dashes to underscores up front so the dash and
            // underscore forms are interchangeable in BOTH directions ('verify-email'
            // lookup matches a 'verify_email' key, not just the reverse). Folded
            // FIRST on purpose: the leading-strip below would otherwise drop a
            // leading '-' (a word-char '_' survives it), and preg_quote escapes '-'
            // to '\-' which the [-_] expansion further down would corrupt.
            $lookup_field = str_replace('-', '_', $lookup_field);

            $lookup_field = preg_replace('#^[^\w]+#si', '', $lookup_field);

            $field_esc = preg_quote($lookup_field, '#');
            $field_esc = str_replace('__PIPE__', '|', $field_esc);

            // Expand each underscore to a [-_]* class so the key matches either form —
            // or the COLLAPSED form with no separator at all ('new_line' finds 'newline').
            $field_esc = str_replace('_', '[\-\_]*', $field_esc);

            $multi_field_search_prefix = empty($partial_match) ? '^' : '';
            $search_pattern = '#' . $multi_field_search_prefix . '[\-\_]*(' . $field_esc . ')$#si';

            if (strlen($field_cache_key) > 0 && count($field_search_cache) < Dj_App_Util::FIELD_CACHE_MAX) {
                $cache_entry = [
                    'pattern' => $search_pattern,
                    'lookup_field' => $lookup_field,
                ];

                $field_search_cache[$search_cache_key] = $cache_entry;
            }
        }

        $actual_field_name_arr = preg_grep($search_pattern, $keys);
        $actual_field_name = $lookup_field;

        if (!empty($actual_field_name_arr)) {
            $actual_field_name = array_shift($actual_field_name_arr);
        }

        // Resolve from nested 'data', then top-level, else the default. Tested
        // with isset + !== '' (NOT empty()) so a present '0' resolved via the
        // fuzzy match is returned, and a caller's non-empty default survives a
        // '' value instead of collapsing to 0.
        if (isset($params['data'][$actual_field_name]) && $params['data'][$actual_field_name] !== '') {
            $result = $params['data'][$actual_field_name];
        } elseif (isset($params[$actual_field_name]) && $params[$actual_field_name] !== '') {
            $result = $params[$actual_field_name];
        } else {
            $result = $default_val;
        }

        $result = Dj_App_Util::castField($result, $default_val, $flags);

        return $result;
    }

    /**
     * Casts a value to the type of the default it is read with, or to an int when a flag says so.
     * A text or null default leaves the value as it is.
     * Dj_App_Util::castField();
     * @param mixed $val
     * @param mixed $default_val 0 gives an int, 1.5 a float, [] a list, true or false a yes or no
     * @param int $flags CAST_INT, CAST_ABS_INT
     * @return mixed
     */
    public static function castField($val, $default_val = '', $flags = 0) {
        if (is_array($default_val)) {
            $val = (array) $val;
        } elseif (is_bool($default_val)) { // a plain cast would read the word false as true
            $val = Dj_App_Util::isEnabled($val);
        } elseif (is_int($default_val) || ($flags & (self::CAST_INT | self::CAST_ABS_INT))) {
            $val = (int) $val;

            if ($flags & self::CAST_ABS_INT) {
                $val = abs($val);
            }
        } elseif (is_float($default_val)) {
            $val = (float) $val;
        }

        return $val;
    }

    /**
     * Checks if a value represents an enabled state.
     * 
     * Returns true for:
     * - Boolean true
     * - Positive numeric values (including string representations)
     * - String 'true' (case-insensitive, whitespace is trimmed)
     * - String 'yes' (case-insensitive, whitespace is trimmed)
     * - String 'on' (case-insensitive, whitespace is trimmed)
     * - String 'enabled' (case-insensitive, whitespace is trimmed)
     * 
     * Returns false for:
     * - Empty values (null, '', 0, '0', false, empty arrays)
     * - Zero values
     * - Any other values
     * 
     * @param mixed $val The value to check (string values are trimmed of whitespace)
     * @return bool True if the value represents an enabled state, false otherwise
     */

    /**
     * Checks if a value represents an enabled state.
     * 
     * Returns true for:
     * - Boolean true
     * - Positive numeric values (including string representations)
     * - String 'true' (case-insensitive, whitespace is trimmed)
     * - String 'yes' (case-insensitive, whitespace is trimmed)
     * - String 'on' (case-insensitive, whitespace is trimmed)
     * - String 'enabled' (case-insensitive, whitespace is trimmed)
     * 
     * Returns false for:
     * - Empty values (null, '', 0, '0', false, empty arrays)
     * - Zero values
     * - Any other values
     * 
     * @param mixed $val The value to check (string values are trimmed of whitespace)
     * @return bool True if the value represents an enabled state, false otherwise
     */
    public static function isEnabled($val) {
        // OPTIMIZATION: Handle most common cases first (true, 1, "1")
        if ($val === true || $val === 1 || $val === '1') {
            return true;
        }

        if (empty($val) || !is_scalar($val)) {
            return false;
        }

        if (is_numeric($val)) {
            $val_int = (int) $val;
            return $val_int !== 0;
        }

        // OPTIMIZATION: Use hash map for O(1) lookup instead of O(n) loop
        if (is_string($val)) {
            $val = trim($val);
            $val_lower = strtolower($val);

            // Hash map for enabled values (O(1) lookup)
            $enabled_map = [
                'on' => true,
                'yes' => true,
                'true' => true,
                'enabled' => true,
            ];

            return isset($enabled_map[$val_lower]);
        }

        return false;
    }

    /**
     * Checks if a value represents a disabled state.
     * It must be a clearly disabled state: an empty value says nothing, so the caller's own
     * default stands.
     *
     * Returns true for:
     * - Boolean false
     * - Zero values (0, '0')
     * - String 'false' (case-insensitive, whitespace is trimmed)
     * - String 'no' (case-insensitive, whitespace is trimmed)
     * - String 'off' (case-insensitive, whitespace is trimmed)
     * - String 'disabled' (case-insensitive, whitespace is trimmed)
     *
     * Returns false for:
     * - Empty strings ('')
     * - Null values
     * - Non-scalar values (arrays, objects, etc.)
     * - Boolean true
     * - Non-zero numeric values
     * - String 'true' (case-insensitive, whitespace is trimmed)
     * - String 'yes' (case-insensitive, whitespace is trimmed)
     * - String 'on' (case-insensitive, whitespace is trimmed)
     * - String 'enabled' (case-insensitive, whitespace is trimmed)
     * - Any other values
     * 
     * @param mixed $val The value to check (string values are trimmed of whitespace)
     * @return bool True if the value represents a disabled state, false otherwise
     */
    public static function isDisabled($val) {
        // OPTIMIZATION: Handle most common cases first (false, 0, "0")
        if ($val === false || $val === 0 || $val === '0') {
            return true;
        }

        if ($val === '') {
            return false; // clear value
        }

        if (is_null($val) || !is_scalar($val)) {
            return false;
        }

        // Handle numeric values - zero should be disabled, positive numbers should not
        if (is_numeric($val)) {
            $val_int = (int) $val;
            return $val_int === 0;
        }

        // OPTIMIZATION: Use hash map for O(1) lookup instead of O(n) loop
        if (is_string($val)) {
            $val = trim($val);
            $val_lower = strtolower($val);

            // Hash map for disabled values (O(1) lookup)
            $disabled_map = [
                'no' => true,
                'off' => true,
                'false' => true,
                'disabled' => true,
            ];

            return isset($disabled_map[$val_lower]);
        }

        return false;
    }

    /**
     * Replaces content between tags or adds new tag with content if not found
     * Dj_App_Util::replaceTagContent('title', 'New Title', $buff);
     * 
     * @param string $tag Tag name without brackets
     * @param string $new_content New content to insert
     * @param string $buff Buffer to modify
     * @return string Modified buffer
     */
    public static function replaceTagContent($tag, $new_content, $buff) 
    {
        if (empty($tag) || empty($buff)) {
            return $buff;
        }

        // Clean tag name from any brackets
        $tag = trim($tag, '<>/ ');
        $tag_lower = strtolower($tag);

        $start_tag = "<$tag";
        $end_tag = "</$tag>";

        // Find start tag position
        $start_pos = stripos($buff, $start_tag);

        if ($start_pos === false) {
            // Special handling for title tag - insert into head
            if ($tag_lower === 'title') {
                $head_end = stripos($buff, '</head>');

                if ($head_end !== false) {
                    // When adding new title tag to head, add newline since it's a new tag
                    $buff = substr_replace($buff, "$start_tag>$new_content$end_tag\n", $head_end, 0);
                    return $buff;
                }
            }

            // Tag not found, add it at the end with newline since it's a new tag
            return $buff . "\n$start_tag>$new_content$end_tag";
        }
        
        // Find where the start tag ends
        $content_start = strpos($buff, '>', $start_pos);

        if ($content_start === false) {
            return $buff;
        }
        
        $content_start++; // Move past '>'

        // Find the end tag
        $content_end = stripos($buff, $end_tag, $content_start);

        if ($content_end === false) {
            return $buff;
        }
        
        // Replace content between existing tags (no newline needed)
        $buff = substr_replace($buff, $new_content, $content_start, $content_end - $content_start);

        return $buff;
    }

    /**
     * Replaces {tag}, %%tag%% and %tag% placeholders in a string (case-insensitive). Pass
     * BARE tag names as keys — every delimiter form is matched, so a template may use any.
     * Dj_App_Util::replaceTags('data_{YYYY}-%%MM%%-%DD%.csv', ['YYYY' => '2026', 'MM' => '07', 'DD' => '03']);
     *
     * @param string $buff The string containing the tags
     * @param array $tags Map of bare-tag-name => replacement value
     * @return string
     */
    public static function replaceTags($buff, $tags = [])
    {
        if (empty($buff) || empty($tags)) {
            return $buff;
        }

        // Every tag form opens with { or %, so a buffer carrying neither has nothing to
        // replace — bail before building the search arrays rather than after.
        if (strpbrk($buff, '{%') === false) {
            return $buff;
        }

        $search_arr = [];
        $replace_arr = [];

        // %%TAG%% is queued BEFORE %TAG% deliberately: str_ireplace walks the search list in
        // order, and %%TAG%% CONTAINS %TAG%, so replacing the single-% form first would eat
        // the inner part of a %%TAG%% and leave a stray % on each side.
        foreach ($tags as $tag => $val) {
            $search_arr[] = '{' . $tag . '}';
            $replace_arr[] = $val;
            $search_arr[] = '%%' . $tag . '%%';
            $replace_arr[] = $val;
            $search_arr[] = '%' . $tag . '%';
            $replace_arr[] = $val;
        }

        $buff = str_ireplace($search_arr, $replace_arr, $buff);

        return $buff;
    }

    /**
     * Replaces or adds meta tag content efficiently by working on the head section only.
     * Searches for meta tags by name attribute and replaces the content value while preserving other attributes.
     * If the tag doesn't exist, it will be added to the head section.
     * Dj_App_Util::replaceMetaTagContent('title', 'New Title', $buff);
     *
     * Examples:
     * - <meta name="author" content="John Doe"/>
     * - <meta name="description" content="Page description" property="og:description">
     * 
     * @param string $tag_name The name attribute value (e.g., 'author', 'description')
     * @param string $content The new content value
     * @param string $buff The HTML buffer to modify
     * @return string Modified buffer or original buffer if no changes needed
     */
    public static function replaceMetaTagContent($tag_name, $content, $buff) 
    {
        if (empty($tag_name) || empty($buff)) {
            return $buff;
        }

        // Check first 100 bytes for HTML indicators
        $check_buff = substr($buff, 0, 100);

        if (strpos($check_buff, '<') === false) {
            return $buff;
        }

        // Find head section (case insensitive)
        $head_start = stripos($buff, '<head');

        if ($head_start === false) {
            return $buff;
        }

        // Find where <head> tag ends
        $head_tag_end = strpos($buff, '>', $head_start);

        if ($head_tag_end === false) {
            return $buff;
        }

        $head_tag_end++; // Move past '>'

        // Find </head> closing tag
        $head_end = stripos($buff, '</head>', $head_tag_end);

        if ($head_end === false) {
            return $buff;
        }

        // Extract head content between <head> and </head>
        $head_content = substr($buff, $head_tag_end, $head_end - $head_tag_end);
        $original_head_content = $head_content;

        // Quick check: if content already exists, do more precise check
        if (strpos($head_content, $content) !== false) {
            $escaped_content = preg_quote($content, '#');
            $content_pattern = '#content\s*=\s*["\'\s]+' . $escaped_content . '["\'\s]#i';

            // already added somehow?
            if (preg_match($content_pattern, $head_content)) {
                return $buff;
            }
        }

        // Escape tag name for regex
        $escaped_tag_name = preg_quote($tag_name, '#');

        // Pattern to match meta tag with specified name attribute
        $pattern = '#<meta\s+([^>]*\s+)?name\s*=\s*["\']' . $escaped_tag_name . '["\']([^>]*?)>#i';

        if (preg_match($pattern, $head_content, $matches)) {
            // Tag exists, replace content attribute
            $full_tag = $matches[0];
            $before_name = empty($matches[1]) ? '' : $matches[1];
            $after_name = empty($matches[2]) ? '' : $matches[2];

            // Remove existing content attribute if present
            $attributes = $before_name . $after_name;
            $attributes = preg_replace('#\s*content\s*=\s*["\'][^"\']*["\']#i', '', $attributes);

            // Clean up extra spaces
            $attributes = preg_replace('#\s+#', ' ', trim($attributes));

            // Build new tag with updated content
            $before_attrs = !empty($before_name) ? ' ' . trim($before_name) : '';
            $after_attrs = !empty($attributes) ? ' ' . $attributes : '';
            $encoded_content = Dj_App_HTML::encodeEntities($content);

            $new_tag = sprintf('<meta%s name="%s"%s content="%s">', 
                $before_attrs, 
                $tag_name, 
                $after_attrs, 
                $encoded_content
            );

            // Replace the old tag with new one
            $head_content = str_replace($full_tag, $new_tag, $head_content);
        } else {
            // Tag doesn't exist, add it before </head>
            $encoded_content = Dj_App_HTML::encodeEntities($content);
            $new_tag = sprintf('<meta name="%s" content="%s">%s', $tag_name, $encoded_content, "\n");
            $head_content .= $new_tag;
        }

        // Return early if no changes made
        if ($head_content === $original_head_content) {
            return $buff;
        }

        // Reconstruct buffer with modified head content
        $buff = substr($buff, 0, $head_tag_end) . $head_content . substr($buff, $head_end);

        return $buff;
    }

    /**
     * Replaces magic variables in content with their actual values
     * Example: __THEME_URL__, __SITE_URL__, etc.
     * 
     * @param string $buff Content buffer
     * @param array $params Required parameters (theme_url, theme_dir)
     * @return string Modified buffer
     */
    public static function replaceMagicVars($buff, $params = []) 
    {
        if (empty($buff) || (stripos($buff, '__') === false)) {
            return $buff;
        }

        $req_obj = Dj_App_Request::getInstance();

        // quick correct in case somebody uses _uri
        $buff = self::cleanMagicVars($buff);

        $web_path = $req_obj->getWebPath();
        $site_url = $req_obj->getSiteUrl();
        $content_dir_url = Dj_App_Util::getContentDirUrl();
        $site_web_path = Dj_App_Util::removeSlash($web_path);
        $site_content_web_path = Dj_App_Util::removeSlash($web_path) . '/' . Dj_App_Util::getContentDirName();

        $options_obj = Dj_App_Options::getInstance();
        $site_title = $options_obj->get('site.site_title');
        $site_title_esc = Dj_App_HTML::encodeEntities($site_title);

        $site_url_esc = Dj_App_HTML::escUrl($site_url);
        $site_web_path_esc = Dj_App_HTML::escUrl($site_web_path);
        $content_dir_url_esc = Dj_App_HTML::escUrl($content_dir_url);
        $site_content_web_path_esc = Dj_App_HTML::escUrl($site_content_web_path);

        // Define magic variables and their values
        $search_magic_vars = [
            '__SITE_URL__' => $site_url_esc,
            '__SITE_WEB_PATH__' => $site_web_path_esc,
            '__SITE_TITLE__' => $site_title_esc,
            '__SITE_CONTENT_DIR_URL__' => $content_dir_url_esc,
            '__SITE_CONTENT_WEB_PATH__' => $site_content_web_path_esc,
            '__CONTENT_URL__' => $content_dir_url_esc,
        ];

        // allows others to add other magic vars
        $ctx = [];
        $search_magic_vars = Dj_App_Hooks::applyFilter( 'app.page.content.magic_vars', $search_magic_vars, $ctx );

        // Replace magic variables
        $buff = str_ireplace(
            array_keys($search_magic_vars), 
            array_values($search_magic_vars), 
            $buff
        );

        // Process theme URLs separately (needs versioning)
        if (stripos($buff, '__THEME_URL__') !== false) {
            $theme_dir = empty($params['theme_dir']) ? '' : $params['theme_dir'];
            $theme_url = empty($params['theme_url']) ? '' : $params['theme_url'];

            // Matches href/src/srcset attrs whose value contains __THEME_URL__/<asset>:
            // capture 1 = the attr name, 2 = the full attr value, 3 = the asset after the token.
            $matched = preg_match_all(
                '~(href|srcset|src)\h*=\h*[\'"](.*?__THEME_URL__/([^\'"]+))[\'"]~i',
                $buff,
                $theme_url_matches,
                PREG_SET_ORDER
            );

            if (!empty($matched)) {
                $replace_map = [];

                foreach ($theme_url_matches as $match) {
                    $full_match = $match[0];

                    // The same asset referenced multiple times resolves once.
                    if (isset($replace_map[$full_match])) {
                        continue;
                    }

                    $asset_rel_file = $match[3];
                    $asset_file = $theme_dir . '/' . $asset_rel_file;
                    $url = str_ireplace('__THEME_URL__', $theme_url, $match[2]);

                    if (file_exists($asset_file)) {
                        $version = filemtime($asset_file);
                        $url = Dj_App_Request::addQueryParam('v', $version, $url);
                    }

                    $replace_map[$full_match] = str_replace($match[2], $url, $full_match);
                }

                // One pass over the buffer with the whole map — no callback re-entry.
                $buff = strtr($buff, $replace_map);
            }
        }

        return $buff;
    }

    /**
     * Cleans up magic variable format
     * Converts variations to the expected format
     * 
     * @param string $buff Content buffer
     * @return string Cleaned buffer
     */
    public static function cleanMagicVars($buff) 
    {
        if (empty($buff)) {
            return $buff;
        }

        // quick check if we need to do anything
        if ((stripos($buff, 'URL_') === false) && (stripos($buff, 'URL-') === false)) {
            return $buff;
        }

        $magic_vars = [
            'SITE_URL',
            'SITE_URI',
            'SITE_WEB_PATH',
            'THEME_URL',
            'THEME_URI',
            'CONTENT_URL',
            'CONTENT_URI',
        ];

        // let's check if those exist in the buffer
        // of they don't exist reduce the params in the regex.
        foreach ($magic_vars as $idx => $magic_var) {
            if (stripos($buff, $magic_var) === false) {
                unset($magic_vars[$idx]);
            }
        }

        if (empty($magic_vars)) {
            return $buff;
        }

        $pattern = '~[_\-]{2,}(' . join('|', $magic_vars) . ')[_\-]{2,}~si';
        $buff = preg_replace($pattern, '__${1}__', $buff);
        $buff = str_ireplace('_URI__', '_URL__', $buff);

        return $buff;
    }

    /**
     * Return the user's home directory.
     * Dj_App_Util::getUserHome()
     * @see https://stackoverflow.com/questions/1894917/how-to-get-the-home-directory-from-a-php-cli-script
     */
    public static function getUserHome() {
        $home = '';
        
        // Try environment variable first (most reliable on Unix-like systems)
        if (!empty(getenv('HOME'))) {
            $home = getenv('HOME');
        }
        // Try $_SERVER superglobal (fallback for some environments)
        elseif (!empty($_SERVER['HOME'])) {
            $home = $_SERVER['HOME'];
        }
        // Windows-specific home directory detection
        elseif (!empty($_SERVER['HOMEDRIVE']) && !empty($_SERVER['HOMEPATH'])) {
            $home = $_SERVER['HOMEDRIVE'] . $_SERVER['HOMEPATH'];
        }
        // Try POSIX functions as last resort
        elseif (function_exists('posix_getuid') && function_exists('posix_getpwuid')) {
            $os_uid = posix_getuid();
            $os_user_rec = posix_getpwuid($os_uid);

            if (!empty($os_user_rec['dir'])) {
                $home = $os_user_rec['dir'];
            }
        }

        if (!empty($home)) {
            $home = self::removeSlash($home);
        }

        return $home;
    }

    /**
     * Safe serialize - converts objects to arrays to prevent exploits
     * Dj_App_Util::serialize();
     *
     * @param mixed $data Data to serialize
     * @return string|false Serialized data or false on failure
     */
    public static function serialize($data)
    {
        $data = self::normalizeForSerialization($data);
        $result = serialize($data);
        return $result;
    }

    /**
     * Safe unserialize: a value holding an object anywhere fails, so no class is ever built from
     * the data, and decoding reaches no __wakeup, __unserialize or __destruct. An enum entry still
     * makes PHP 8.1+ ask a registered autoloader for its class name; the value fails either way.
     * Meant for data the site wrote itself: a visitor's input goes through JSON instead, since
     * PHP's own parser is not built to take hostile data.
     * Dj_App_Util::unserialize();
     *
     * @param string $data Serialized data
     * @return mixed|false Unserialized data or false on failure
     */
    public static function unserialize($data)
    {
        if (empty($data) || !is_string($data)) {
            return false;
        }

        // First char must be valid type, second must be ':'
        $first_char = $data[0];
        $valid_types = ['b', 'i', 'd', 's', 'a', 'N']; // bool, int, double, string, array, null

        if (!in_array($first_char, $valid_types)) {
            return false;
        }

        if (empty($data[1]) || $data[1] != ':') {
            return false;
        }

        // allowed_classes => false decodes every object as an inert __PHP_Incomplete_Class, so no
        // constructor or magic method runs while decoding.
        $unserialize_opts = [ 'allowed_classes' => false, ];
        $result = @unserialize($data, $unserialize_opts);

        // An object anywhere fails the whole value, so the caller never holds one. A value decoded
        // from N bytes holds fewer than N values unless references repeat parts of it, so counting
        // past N means a reference loop, which fails the value too instead of looping forever.
        $values_left = strlen($data);
        $pending = [ $result, ];

        while (!empty($pending)) {
            $current = array_pop($pending);

            if (is_object($current)) {
                return false;
            }

            if (!is_array($current)) {
                continue;
            }

            $values_left -= count($current);

            if ($values_left < 0) {
                return false;
            }

            foreach ($current as $value) {
                if (is_array($value) || is_object($value)) {
                    $pending[] = $value;
                }
            }
        }

        return $result;
    }

    /**
     * Normalize data for safe serialization
     * Converts objects to arrays to prevent __wakeup/__unserialize exploits
     * Dj_App_Util::normalizeForSerialization();
     *
     * @param mixed $data Data to normalize
     * @return mixed Normalized data (scalars, arrays only - no objects)
     */
    public static function normalizeForSerialization($data)
    {
        if (is_scalar($data)) {
            return $data;
        } else if (is_null($data) || is_resource($data)) {
            return null;
        }

        if (is_array($data)) {
            $normalized = [];

            foreach ($data as $key => $value) {
                $normalized[$key] = self::normalizeForSerialization($value);
            }

            return $normalized;
        }

        if (is_object($data)) { // convert to array
            if (method_exists($data, 'toArray')) {
                $array_data = $data->toArray();
            } else {
                $array_data = (array) $data;
            }

            $array_data = self::normalizeForSerialization($array_data);

            return $array_data;
        }

        return null;
    }
}

// https://stackoverflow.com/questions/22113541/using-additional-data-in-php-exceptions
class Dj_App_Exception extends \Exception
{
    private $_msg = '';
    private $_error_code = '';
    private $_data = [];

    /**
     * The code rides in the data bag by convention, so it is lifted onto its own property here
     * and every throw gets a working getErrorCode() without changing a single call site.
     *
     * @param string $message
     * @param array|object|Dj_App_Result $data
     */
    public function __construct($message, $data = [])
    {
        $this->_data = $data;
        $this->_msg = $message;

        // Only an array can be indexed — a caller may hand over a Result object instead, and
        // reading an offset off one would fatal. Such a throw simply carries no code.
        if (is_array($data) && !empty($data['code'])) {
            $this->_error_code = $data['code'];
        }

        parent::__construct($message, 0, null);
    }

    const INJECT_EXCEPTION_IN_DATA = true;
    const DONT_INJECT_EXCEPTION_IN_DATA = false;

    /**
     * @return array|object|Dj_App_Result
     */
    public function getData($inject_exc = self::DONT_INJECT_EXCEPTION_IN_DATA)
    {
        $data = $this->_data;

        if ($inject_exc === self::INJECT_EXCEPTION_IN_DATA) {
            if (is_array($data)) {
                $data['_exception'] = $this->getMessage();
            } elseif (is_object($data)) {
                if (is_a($data, 'Dj_App_Result')) {
                    $data->data('_exception', $this->getMessage());
                } else {
                    $data->_exception = $this->getMessage();
                }
            }
        }

        return $data;
    }

    /**
     * @return string
     */
    public function getErrorCode()
    {
        return $this->_error_code;
    }

    /**
     * @param string $error_code
     */
    public function setErrorCode($error_code)
    {
        $this->_error_code = $error_code;
    }

    /**
     * @return string
     */
    public function getMsg()
    {
        return $this->_msg;
    }
}

/**
 * A validation failure whose MESSAGE is SAFE to show the client (e.g. "Invalid
 * channel", "Missing signature"). This is the ONLY exception type whose
 * getMessage() may be surfaced to users — EVERY other exception must be answered
 * with a GENERIC message, its real detail kept to the log. Carry a stable `code`
 * (and any `http_code`) in the $data array, same as Dj_App_Exception.
 */
class Dj_App_Validation_Exception extends Dj_App_Exception {}
