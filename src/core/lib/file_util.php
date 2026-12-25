<?php

class Dj_App_File_Util {
    const DEFAULT_DIR_PERM  = 0700;
    const DEFAULT_FILE_PERM = 0644;
    const SECURE_FILE_PERM  = 0600;

    // A lock's own file sits beside the one it guards, so nothing has to be configured and
    // two callers naming the same file always meet on the same lock.
    const LOCK_FILE_EXT = 'lock';

    // Taken without blocking and retried, so a stuck holder costs one caller a refusal it
    // can act on instead of holding a request open until it times out.
    const LOCK_RETRY_COUNT = 20;
    const LOCK_RETRY_WAIT_MS = 100;

    // Who holds a lock, written when it is taken and read back when it is refused, so a
    // busy file says WHO rather than only that it is busy. Bounded because it is read from
    // a file another process is writing.
    const LOCK_OWNER_MAX_LEN = 512;

    const CODE_LOCK_BUSY = 'app.file.lock_busy';
    const CODE_LOCK_FAILED = 'app.file.lock_failed';

    // Dot entries are config or metadata, and a caller listing a data dir almost never
    // means to act on one. Read by [isSkippable] and by [listFiles], which needs the same
    // answer to decide whether to prune dot dirs before descending.
    const SKIP_DOT_FILES_DEFAULT = 1;

    /**
     * Reads part of a file, its first 2 KB unless told otherwise, and never more than was asked.
     * Dj_App_File_Util::readPartially($file);
     * Dj_App_File_Util::readPartially($file, [ 'len_bytes' => 4096, 'seek_bytes' => 100, ]);
     * Dj_App_File_Util::readPartially($file, [ 'len_bytes' => 65536, 'until' => "\n\n", ]);
     *
     * `until` stops the read at the end of the block that holds that text, so a part of any
     * length costs one block when it is short, and len_bytes caps a file that never has it. The
     * output can run past the text, to the end of that block.
     *
     * @param string $file
     * @param array $params len_bytes (2048 unless passed), seek_bytes (0 unless passed), until
     * @return Dj_App_Result output: what was read
     */
    static function readPartially($file, $params = []) {
        $res_obj = new Dj_App_Result();
        $func_args = func_get_args();

        try {
            Dj_App_Util::microtime( __METHOD__, $func_args );

            // A caller still passing a byte count would otherwise get the 2 KB default, and a file
            // it meant to read whole would come back cut without a word. Refused, it shows at once.
            if (!is_array($params)) {
                throw new Dj_App_File_Util_Exception("Read options must be an array", [
                    'code' => 'app.core.file_util.read_partially.bad_params',
                    'file' => $file,
                ]);
            }

            $len_bytes = empty($params['len_bytes']) ? 2048 : (int) $params['len_bytes'];
            $seek_bytes = empty($params['seek_bytes']) ? 0 : (int) $params['seek_bytes'];
            $until = empty($params['until']) ? '' : (string) $params['until'];

            // is_readable() answers for a missing file as well, for the price of the check it
            // replaces, and fopen() warns on a file this user can't read.
            if (!is_readable($file)) {
                if (file_exists($file)) {
                    $error_msg = "File can't be read";
                } else {
                    $error_msg = "File not found";
                }

                throw new Dj_App_File_Util_Exception($error_msg, [ 'file' => $file ]);
            }

            $fp = fopen($file, 'rb');

            if (empty($fp)) {
                throw new Dj_App_File_Util_Exception("Couldn't open file for reading", [ 'file' => $file ]);
            }

            // Asked without waiting, and retried, so a writer that hangs while holding its lock costs
            // a reader a refusal it can report, not a request parked until the server kills it.
            $lock_flags = LOCK_SH | LOCK_NB;
            $retry_wait_us = self::LOCK_RETRY_WAIT_MS * 1000;
            $has_lock = false;

            for ($attempt = 0; $attempt < self::LOCK_RETRY_COUNT; $attempt++) {
                $has_lock = flock($fp, $lock_flags);

                if (!empty($has_lock)) {
                    break;
                }

                usleep($retry_wait_us);
            }

            if (empty($has_lock)) {
                throw new Dj_App_File_Util_Exception("The file is in use", [
                    'code' => self::CODE_LOCK_BUSY,
                    'file' => $file,
                ]);
            }

            if ($seek_bytes > 0) {
                if (fseek($fp, $seek_bytes) === -1) {
                    throw new Dj_App_File_Util_Exception("Couldn't seek to position", [ 'file' => $file, 'seek_bytes' => $seek_bytes ]);
                }
            }

            $buff = '';
            $buff_len = 0;
            $until_len = strlen($until);
            $buff_size = 8192;
            $ctx = [ 'file' => $file, 'len_bytes' => $len_bytes, 'seek_bytes' => $seek_bytes, 'until' => $until, ];
            $buff_size = Dj_App_Hooks::applyFilter('app.core.file_util.read_buffer_size', $buff_size, $ctx);

            while ($buff_len < $len_bytes && !feof($fp)) {
                // Never more than is still wanted, so a 2 KB read costs a 2 KB read.
                $bytes_wanted = $len_bytes - $buff_len;
                $read_size = min($buff_size, $bytes_wanted);
                $block = fread($fp, $read_size);

                if ($block === false) {
                    throw new Dj_App_File_Util_Exception("Couldn't read the file", [ 'file' => $file, ]);
                }

                if ($block === '') {
                    break;
                }

                $prev_len = $buff_len;
                $buff .= $block;
                $buff_len = strlen($buff);

                if ($until_len == 0) {
                    continue;
                }

                // The text can start at the end of one block and finish in the next, so the search
                // goes back that far into what was already read, and no further.
                $search_from = $prev_len - $until_len + 1;
                $search_from = max($search_from, 0);

                if (strpos($buff, $until, $search_from) !== false) {
                    break;
                }
            }

            $res_obj->output = $buff;
            $res_obj->status(true);
        } catch (Dj_App_File_Util_Exception $e) {
            $res_obj->populate($e);
        } finally {
            // Unlike a lock, a read handle is never handed to the caller, so it closes on
            // every path — including an Error that skips the catch. Closing is also what
            // drops the shared lock, and this is the most-travelled read there is, so no
            // unlock is spent ahead of it to buy something already done.
            if (!empty($fp)) {
                fclose($fp);
            }

            $res_obj->exec_time = Dj_App_Util::microtime( __METHOD__, $func_args );
        }

        return $res_obj;
    }

    /**
     * @desc read function using flock
     * Dj_App_File_Util::read();
     * @param string $file
     * @return Dj_App_Result
     */
    static public function read($file) {
        $max_bytes = 1 * 1024 * 1024 * 1024; // 1GB
        $read_params = [ 'len_bytes' => $max_bytes, ];

        $res_obj = Dj_App_File_Util::readPartially($file, $read_params);

        return $res_obj;
    }

    /**
     * A unique temp NAME. Nothing is created, so the caller writes it when it is ready —
     * and a caller that wanted a directory passes an empty ext and gets a name it can
     * mkdir. One generator rather than a hand-rolled uniqid concat at every call site.
     *
     * Dj_App_File_Util::generateTempFile();
     * Dj_App_File_Util::generateTempFile([ 'prefix' => 'dj_log', 'ext' => 'log', ]);
     * Dj_App_File_Util::generateTempFile([ 'ext' => '', ]);        // a dir-shaped name
     *
     * @param array $extra_opts prefix, ext (empty for none), dir
     * @return string
     */
    public static function generateTempFile($extra_opts = [])
    {
        $prefix = empty($extra_opts['prefix']) ? 'dj_app' : $extra_opts['prefix'];
        $dir = empty($extra_opts['dir']) ? sys_get_temp_dir() : $extra_opts['dir'];

        // An empty ext is a REQUEST for no extension, not an absent option, so presence
        // decides here rather than emptiness.
        $ext = 'tmp';

        if (array_key_exists('ext', $extra_opts)) {
            $ext = $extra_opts['ext'];
        }

        // The pid separates parallel processes; uniqid separates calls inside one of them.
        // Both are needed — a suite running in parallel collides on either alone.
        $name = $prefix . '_' . getmypid() . '_' . uniqid();

        if (!empty($ext)) {
            $ext = ltrim($ext, '.');
            $name = $name . '.' . $ext;
        }

        $dir = rtrim($dir, '/');
        $file = $dir . '/' . $name;

        return $file;
    }

    /**
     * The state a list of files is in, as a hash: it changes when one is edited, added, renamed or
     * deleted. Made from each file's name, time and size, so no file is opened. The order
     * of the list doesn't matter, since a dir is not always read in the same one.
     * Dj_App_File_Util::generateFilesStamp();
     *
     * @param array $files
     * @return string
     */
    public static function generateFilesStamp($files)
    {
        sort($files);

        // Starts with a word, since an empty text, and '0' counts as one, would get a random hash
        $state = 'files';

        foreach ($files as $file) {
            $state .= "\n" . $file;

            // Deleted since it was listed
            if (!is_file($file)) {
                continue;
            }

            $file_time = filemtime($file);
            $file_size = filesize($file);
            $state .= ':' . $file_time . ':' . $file_size;
        }

        $stamp = Dj_App_Util::generateHash($state, 40);

        return $stamp;
    }

    /**
     * Writes to a file and creates the dir if it doesn't exist.
     * Uses temp file + rename for atomic writes and permission preservation.
     * An append adds to the file in place, under a lock, so what several processes append at the
     * same moment all stays; one that fails midway reports it and may leave part of its data.
     * Dj_App_File_Util::write();
     * @param string $file
     * @param string|mixed $data
     * @param array $params - ['flags' => FILE_APPEND] to pass custom flags
     * @return Dj_App_Result
     */
    static public function write($file, $data, $extra_opts = [])
    {
        $res_obj = new Dj_App_Result();
        $tmp_file = '';

        try {
            $dir = dirname($file);
            $mk_res = Dj_App_File_Util::mkdir($dir);

            if ($mk_res->isError()) {
                throw new Dj_App_File_Util_Exception("Couldn't create dir", ['dir' => $dir]);
            }

            $buff = is_scalar($data) ? $data : Dj_App_String_Util::jsonEncode($data);
            $flags = LOCK_EX;
            $input_flags = empty($extra_opts['flags']) ? 0 : $extra_opts['flags'];

            if (!empty($input_flags)) {
                $flags |= $input_flags;
            }

            $secure = !empty($extra_opts['secure']);
            $file_perm = $secure ? self::SECURE_FILE_PERM : self::DEFAULT_FILE_PERM;

            $is_existing_file = file_exists($file);

            // Use temp file approach for existing files. An append adds to the file in place
            // instead: a copy misses what others append meanwhile, and the rename drops it.
            if ($is_existing_file && !($input_flags & FILE_APPEND)) {
                $perms = fileperms($file);

                // Exactly 4 fraction digits zero-filled on the RIGHT: a float cast drops
                // trailing zeros (.0930 prints as .093), so left-padding that string would
                // read .093 as .0093. sprintf also keeps the width independent of the
                // precision ini. e.g. 1790605036.0930
                $microtime_fmt = microtime(true);
                $microtime_fmt = sprintf('%.4f', $microtime_fmt);

                $tmp_file = $file . '.dj_tmp.' . $microtime_fmt;

                // file_put_contents answers with the bytes written, or false. ONE comparison
                // settles every outcome: false, a SHORT count that leaves a truncated file,
                // and 0 for empty content — which is a success and must not be rejected.
                // Strict, against the loose default, for the single case loose gets wrong:
                // false == 0, so != would pass a FAILED write of empty content as success.
                $written_bytes = file_put_contents($tmp_file, $buff, $flags);
                $expected_bytes = strlen($buff);

                if ($written_bytes !== $expected_bytes) {
                    throw new Dj_App_File_Util_Exception("Couldn't write to temp file", [
                        'tmp_file' => $tmp_file,
                        'written_bytes' => $written_bytes,
                        'expected_bytes' => $expected_bytes,
                    ]);
                }

                // Rename temp to target
                $rename_res = rename($tmp_file, $file);

                if (!$rename_res) {
                    throw new Dj_App_File_Util_Exception("Couldn't rename temp file", ['tmp_file' => $tmp_file, 'file' => $file]);
                }

                // Secure writes force owner-only; otherwise keep the file's own perms.
                $target_perm = $secure ? $file_perm : $perms;

                if (!empty($target_perm)) {
                    $chmod_res = chmod($file, $target_perm);
                }
            } else {
                // A new file, or an append: write directly. Same one comparison as the temp path.
                $written_bytes = file_put_contents($file, $buff, $flags);
                $expected_bytes = strlen($buff);

                if ($written_bytes !== $expected_bytes) {
                    throw new Dj_App_File_Util_Exception("Couldn't write to file", [
                        'file' => $file,
                        'written_bytes' => $written_bytes,
                        'expected_bytes' => $expected_bytes,
                    ]);
                }

                // Secure writes force owner-only; otherwise an appended file keeps its own perms.
                if (!$is_existing_file || $secure) {
                    $chmod_res = chmod($file, $file_perm);
                }
            }

            $res_obj->status = true;
        } catch (Dj_App_File_Util_Exception $e) {
            $res_obj->populate($e);
        } finally {
            // A success renamed the temp away, so only a failure can still have one — and
            // an Error that skips the catch leaves one too, which is why this is here and
            // not there. is_file() is the right check because it admits exactly what
            // unlink() can delete: file_exists() also says yes to a directory, and unlink
            // on one only raises a warning. The stat cache merges this call with the
            // unlink, so the pair costs one filesystem stat.
            if (!empty($tmp_file) && is_file($tmp_file)) {
                $unlink_res = unlink($tmp_file);

                // The return value can lie — a cached stat, a filesystem that reports
                // success while the entry survives — so a failure is confirmed against
                // the end state and reported instead of being swallowed.
                if (empty($unlink_res)) {
                    clearstatcache(true, $tmp_file);
                    $res_obj->temp_file_left_behind = is_file($tmp_file);
                }
            }
        }

        return $res_obj;
    }

    /**
     * Holds a lock across a read, a decision and a write — which a single read or a single
     * write cannot do, because each releases as soon as it returns and two callers then
     * both act on what they read before either wrote.
     *
     * The lock is its own file beside the one being guarded, so the operating system
     * releases it however the process ends, including a crash.
     *
     * Who is holding it is BOTH halves opt-in, because a caller that only needs mutual
     * exclusion should pay for nothing else. 'data' writes the record on the way in — that
     * write costs several times what taking the lock does, and an empty array still opts
     * in and records the process alone. 'read_lock' reads it back on a refusal, which is
     * the only moment there is anyone to name.
     *
     * Dj_App_File_Util::acquireLock([ 'file' => $file, ]);
     *
     * @param array $inp_params file, and optionally data, read_lock, retry_count,
     *                          retry_wait_ms, shared
     * @return Dj_App_Result lock_handle, lock_file, and lock_owner when it was asked for
     */
    public static function acquireLock($inp_params = []) {
        $res_obj = new Dj_App_Result();
        $res_obj->lock_handle = null;
        $res_obj->lock_file = '';

        $lock_handle = null;
        $fail_code = self::CODE_LOCK_FAILED;

        try {
            $file = Dj_App_Util::getField('file', $inp_params);

            if (empty($file)) {
                throw new Dj_App_File_Util_Exception("No file to lock");
            }

            $lock_file = $file . '.' . self::LOCK_FILE_EXT;
            $dir = dirname($lock_file);
            $mkdir_res_obj = Dj_App_File_Util::mkdir($dir);

            if ($mkdir_res_obj->isError()) {
                throw new Dj_App_File_Util_Exception("Couldn't create dir", [ 'dir' => $dir, ]);
            }

            // 'c+' creates the file when it is missing and, unlike 'w', never truncates —
            // and it READS as well as writes, which is what lets a refused caller find out
            // who is holding the file.
            $lock_handle = fopen($lock_file, 'c+');

            if (empty($lock_handle)) {
                throw new Dj_App_File_Util_Exception("Couldn't open the lock file", [ 'file' => $lock_file, ]);
            }

            $is_shared = Dj_App_Util::getField('shared', $inp_params, 0);
            $lock_flags = empty($is_shared) ? LOCK_EX : LOCK_SH;

            // Without LOCK_NB a busy file parks the request until the web server kills it,
            // and the caller never learns why.
            $lock_flags = $lock_flags | LOCK_NB;

            $retry_count = Dj_App_Util::getField('retry_count', $inp_params, self::LOCK_RETRY_COUNT);
            $retry_wait_ms = Dj_App_Util::getField('retry_wait_ms', $inp_params, self::LOCK_RETRY_WAIT_MS);
            $retry_wait_us = $retry_wait_ms * 1000;
            $has_lock = false;

            for ($attempt = 0; $attempt < $retry_count; $attempt++) {
                $has_lock = flock($lock_handle, $lock_flags);

                if (!empty($has_lock)) {
                    break;
                }

                usleep($retry_wait_us);
            }

            if (empty($has_lock)) {
                $fail_code = self::CODE_LOCK_BUSY;

                // Most callers only need to know the file is busy, so who holds it is
                // fetched only for one that asked — and only here, on the path where there
                // is something to tell.
                //
                // Read from OUR OWN handle: no second open and no lock of any kind, so
                // asking who holds the file cannot itself wait on the holder. That is also
                // why it happens here instead of in the caller, where a plain read would
                // take a shared lock and block on the very lock it is asking about. A torn
                // read is possible and harmless — this is for a person reading a log, and
                // NEVER for deciding to take a lock somebody else holds.
                if (!empty($inp_params['read_lock'])) {
                    rewind($lock_handle);
                    $owner_info = fread($lock_handle, self::LOCK_OWNER_MAX_LEN);
                    $res_obj->lock_owner = empty($owner_info) ? '' : $owner_info;
                }

                throw new Dj_App_File_Util_Exception("The file is in use", [ 'file' => $lock_file, ]);
            }

            $res_obj->lock_handle = $lock_handle;
            $res_obj->lock_file = $lock_file;

            // Recording the holder costs several times what taking the lock does, and the
            // write is what dominates — so it happens only for a caller that asked, by
            // passing data. An empty array still asks, and gets the system half alone.
            if (array_key_exists('data', $inp_params)) {
                // Neither can change while the process lives, and both are syscalls — read
                // once and reuse. The time is NOT cached: every lock is taken at its own.
                static $pid = null;
                static $host = null;

                if (is_null($pid)) {
                    $pid = getmypid();
                    $host = gethostname();
                    $host = empty($host) ? '' : $host;
                }

                $taken_at = gmdate('Y-m-d\TH:i:s\Z');

                // The request that took it, so a stuck lock leads straight to that
                // request's own log lines rather than to a pid and a guess.
                $req_id = Dj_App_Util::reqId();

                $owner_meta = [
                    'pid' => $pid,
                    'host' => $host,
                    'req_id' => $req_id,
                    'taken_at' => $taken_at,
                ];

                $lock_data = Dj_App_Util::getField('data', $inp_params, []);

                $owner_rec = [
                    'meta' => $owner_meta,
                    'data' => $lock_data,
                ];

                $owner_info = Dj_App_String_Util::jsonEncode($owner_rec);
                $owner_info_len = strlen($owner_info);

                // The read side is bounded, so an oversized payload would come back
                // truncated and decode to nothing — losing the system half with it.
                // Dropping the caller's half keeps what says WHO.
                if ($owner_info_len > self::LOCK_OWNER_MAX_LEN) {
                    $owner_rec['data'] = [];
                    $owner_info = Dj_App_String_Util::jsonEncode($owner_rec);
                }

                // Truncate first: a shorter owner than the last one would otherwise leave
                // that one's tail behind and read back as nonsense.
                $truncate_res = ftruncate($lock_handle, 0);

                if (!empty($truncate_res)) {
                    rewind($lock_handle);
                    $write_res = fwrite($lock_handle, $owner_info);

                    if (!empty($write_res)) {
                        fflush($lock_handle);
                    }
                }

                $res_obj->lock_owner = $owner_info;
            }

            // Last, so that nothing which can still throw runs after the success flip and
            // the cleanup below can trust it.
            $res_obj->status(true);
        } catch (Dj_App_File_Util_Exception $e) {
            $res_obj->populate($e);
            $res_obj->code($fail_code);
        } finally {
            // The handle IS the lock, so letting it go is what releases it — and on
            // success the caller is holding it, which is the point of the call. It is
            // released here only where nobody is getting it: every failure, and an Error
            // that skips the catch.
            //
            // No LOCK_UN before it: closing drops the lock on its own, since every lock
            // on a file goes when the process closes a descriptor for it. Measured on
            // 7.4 and 8.4. Windows emulates flock and is not covered by that, and this
            // runs on servers, which are Linux — so the syscall is not spent guarding a
            // case that does not arise. Deliberately unchecked: nothing is left to report.
            if ($res_obj->isError() && !empty($lock_handle)) {
                fclose($lock_handle);
                $res_obj->lock_handle = null;
            }
        }

        return $res_obj;
    }

    /**
     * Gives a lock back. Does nothing when handed a Result that never took one, so a
     * caller's finally needs no guard of its own.
     *
     * Dj_App_File_Util::releaseLock($lock_res_obj);
     *
     * @param Dj_App_Result $lock_res_obj the held lock, carrying its lock_handle
     * @return Dj_App_Result
     */
    public static function releaseLock($lock_res_obj) {
        $res_obj = new Dj_App_Result();

        if (empty($lock_res_obj)) {
            return $res_obj;
        }

        $lock_handle = $lock_res_obj->lock_handle;

        if (empty($lock_handle)) {
            return $res_obj;
        }

        $unlock_res = flock($lock_handle, LOCK_UN);
        $close_res = fclose($lock_handle);

        // Cleared so a second release is a no-op rather than an operation on a dead handle.
        $lock_res_obj->lock_handle = null;

        $is_released = !empty($unlock_res) && !empty($close_res);
        $res_obj->status($is_released);

        return $res_obj;
    }

    /**
     * Creates a folder recursively if it doesn't exist.
     * @param string $dir
     * @param int $perm
     * @return Dj_App_Result
     */
    public static function mkdir($dir, $perm = self::DEFAULT_DIR_PERM) {
        $res_obj = new Dj_App_Result();

        try {
            $old_mask = umask();
            umask(0);

            // ONLY a dir this call created gets its permissions set. One that was already
            // there belongs to somebody else — a shared upload dir, a cache dir the web
            // server also reads, the system temp dir — and since write() calls this for the
            // parent of every file it writes, an unconditional chmod would narrow those to
            // owner-only from an ordinary write, with nothing in the logs pointing back here.
            //
            // The umask above is what makes the DEPTH correct: the recursive create masks
            // $perm on every level, and the chmod below only ever reaches the last one.
            if (!is_dir($dir)) {
                // PHP's mkdir() warns when a file stands where the dir or a parent should be, or
                // when the nearest parent that exists is not writable. That parent is found first,
                // so both cases are refused with a code and no warning reaches the log.
                $existing_dir = $dir;

                while (!file_exists($existing_dir)) {
                    $parent_dir = dirname($existing_dir);

                    // dirname() of the root is the root: nothing above it to look at
                    if ($parent_dir == $existing_dir) {
                        break;
                    }

                    $existing_dir = $parent_dir;
                }

                if (!is_dir($existing_dir)) {
                    throw new Dj_App_File_Util_Exception('A file is in the way of the dir', [ 'code' => 'app.core.file_util.mkdir.blocked_by_file', 'dir' => $dir, 'blocking_file' => $existing_dir, ]);
                }

                if (!is_writable($existing_dir)) {
                    throw new Dj_App_File_Util_Exception('No write access to make the dir', [ 'code' => 'app.core.file_util.mkdir.not_writable', 'dir' => $dir, 'parent_dir' => $existing_dir, ]);
                }

                $is_created = mkdir($dir, $perm, true);

                // Another request can make the dir between the check above and mkdir(), which then
                // fails. The dir the caller asked for is there all the same, so that is success;
                // it is not this call's dir, so it gets no chmod either.
                if ($is_created) {
                    $chmod_res = chmod($dir, $perm); // jic
                    $res_obj->chmod_res = $chmod_res;
                } elseif (!is_dir($dir)) {
                    throw new Dj_App_File_Util_Exception("Couldn't create dir", [ 'code' => 'app.core.file_util.mkdir.failed', 'dir' => $dir, ]);
                }
            }

            $res_obj->status = true;
        } catch (Dj_App_File_Util_Exception $e) {
            $res_obj->populate($e);
        } finally {
            // umask is process-global, so it is restored on every path — including an
            // Error that skips the catch. Leaving it changed would silently reshape the
            // permissions of every file created later in this request.
            umask($old_mask);
        }

        return $res_obj;
    }

    /**
     * Removes a folder and everything in it.
     * Dj_App_File_Util::rmdir();
     *
     * A missing dir counts as SUCCESS: the caller asked for it to be gone.
     * Check $res_obj->deleted when you need to know whether anything was there.
     *
     * Symlinks are UNLINKED, never followed. Recursing into one would delete the
     * contents of whatever it points at, which is how a delete of a scratch folder
     * turns into a delete of someone's home dir.
     *
     * @param string $dir
     * @return Dj_App_Result
     */
    /**
     * The entries inside a directory, narrowed by $filters.
     *
     * One lister rather than a glob() at every call site, each with its own idea of what
     * to skip. Flat by default; pass recursive to walk the tree.
     *
     * The name-based filters are applied BEFORE the type ones, so an entry rejected by
     * its name never costs a filesystem call.
     *
     * Filters, all optional and ANDed:
     *   recursive      walk sub-directories too (default: off)
     *   dirs_only      only directories
     *   files_only     only files
     *   ext            extension, or a list of them, matched case-insensitively
     *   exclude_ext    the deny counterpart of ext — same shape, dropped instead of kept.
     *                  Both may be given; a name has to pass each
     *   name_pattern   a preg pattern the NAME must match — the strict one, for a caller
     *                  that knows the shape it expects (a version, an id, a date)
     *   skip_dot_files drop names beginning with a dot (default: on)
     *   skip_callback  a NAMED callable — 'my_func' or [ $obj, 'method' ], never a
     *                  closure — receiving ($name, $full_path) and returning true to drop
     *                  the entry. For what the filters above cannot express: an in-flight
     *                  upload temp, a lock file, anything the caller alone recognises.
     *                  Runs LAST, on the survivors only.
     *
     * @param string $dir
     * @param array $filters
     * @return Dj_App_Result ->files as [ key => full path ], keyed by NAME when flat and
     *         by the path RELATIVE to $dir when recursive, since a basename repeats
     *         across directories. An unreadable dir is an ERROR; a readable one that
     *         matched nothing is a SUCCESS with none, so the two are never confused.
     */
    /**
     * Whether an entry is skipped on its NAME alone.
     *
     * THE one place that rule lives, so the flat listing and the recursive prune cannot
     * disagree — and the place to grow it when there is a second thing worth skipping
     * everywhere. Name-only on purpose: it must be answerable without touching the
     * filesystem, which is what lets a caller reject an entry before paying for a stat.
     *
     * Takes the same $filters [listFiles] was given, so the DECISION lives here and a
     * caller never has to test a flag before asking.
     *
     * @param string $name a basename, not a path
     * @param array $filters skip_dot_files (absent = on)
     * @return bool
     */
    public static function isSkippable($name, $filters = [])
    {
        if (empty($name)) {
            return true;
        }

        $skip_dot_files = self::SKIP_DOT_FILES_DEFAULT;

        if (array_key_exists('skip_dot_files', $filters)) {
            $skip_dot_files = empty($filters['skip_dot_files']) ? 0 : 1;
        }

        if (empty($skip_dot_files)) {
            return false;
        }

        $is_dot_entry = $name[0] === '.';

        return $is_dot_entry;
    }

    /**
     * Whether the recursive scan keeps an entry: TRUE admits it, FALSE drops it and
     * everything below it.
     *
     * A named method because a closure is not allowed as a callback here.
     *
     * @param SplFileInfo $file_info
     * @param string $key
     * @param Iterator $iterator
     * @return bool
     */
    public static function isEntryAllowed($file_info, $key, $iterator)
    {
        $name = $file_info->getFilename();
        $is_skippable = Dj_App_File_Util::isSkippable($name);
        $is_allowed = !$is_skippable;

        return $is_allowed;
    }

    public static function listFiles($dir, $filters = [])
    {
        $res_obj = new Dj_App_Result();
        $res_obj->files = [];

        if (empty($dir)) {
            $res_obj->msg = 'Empty dir';

            return $res_obj;
        }

        if (!is_dir($dir)) {
            $res_obj->msg = 'No such dir: ' . $dir;

            return $res_obj;
        }

        // ONE seam for the whole set rather than a hook per value: a site can add an
        // extension, force recursion off, or attach a skip_callback for a kind of file
        // it never wants listed, wherever the call was made from.
        $filter_ctx = [
            'dir' => $dir,
        ];

        $filters = Dj_App_Hooks::applyFilter('app.core.file_util.list_files_filters', $filters, $filter_ctx);
        $filters = empty($filters) ? [] : (array) $filters;

        $dirs_only = empty($filters['dirs_only']) ? 0 : 1;
        $files_only = empty($filters['files_only']) ? 0 : 1;
        $name_pattern = empty($filters['name_pattern']) ? '' : $filters['name_pattern'];
        $skip_callback = empty($filters['skip_callback']) ? '' : $filters['skip_callback'];

        // On unless the caller says otherwise: a dot file is config or metadata, and a
        // caller listing a data dir almost never means to act on one.
        $skip_dot_files = self::SKIP_DOT_FILES_DEFAULT;

        if (array_key_exists('skip_dot_files', $filters)) {
            $skip_dot_files = empty($filters['skip_dot_files']) ? 0 : 1;
        }

        $recursive = empty($filters['recursive']) ? 0 : 1;

        // CSV or array, dotted or not, any case — the SPEC arrives however reads
        // best at the call site and lands here as one clean lookup list.
        $allowed_extensions = [];

        if (!empty($filters['ext'])) {
            $allowed_extensions = Dj_App_File_Util::normalizeExtList($filters['ext']);
        }

        $skipped_extensions = [];

        if (!empty($filters['exclude_ext'])) {
            $skipped_extensions = Dj_App_File_Util::normalizeExtList($filters['exclude_ext']);
        }

        // SPL, not glob(): glob('*') silently omits dot entries, so honouring
        // skip_dot_files=0 meant a SECOND glob for '.[!.]*' and merging the two.
        // SKIP_DOTS drops only '.' and '..', so real dot files arrive like anything else.
        $flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO;

        // Filterable for the cases the filters above cannot reach — FOLLOW_SYMLINKS on a
        // tree of links, or UNIX_PATHS on Windows. CURRENT_AS_FILEINFO is what the loop
        // below is written against, so a listener that drops it breaks the walk.
        $flags_ctx = $filter_ctx;
        $flags_ctx['filters'] = $filters;

        $flags = Dj_App_Hooks::applyFilter('app.core.file_util.list_files_flags', $flags, $flags_ctx);
        $flags = (int) $flags;

        $base_dir = rtrim($dir, '/');
        $entries = [];

        try {
            if (empty($recursive)) {
                $dir_iterator = new FilesystemIterator($base_dir, $flags);
            } else {
                $child_iterator = new RecursiveDirectoryIterator($base_dir, $flags);

                // PRUNE dot directories before descending, rather than dropping their
                // contents afterwards. Skipping `.git` from the listing while still
                // walking it leaked `.git/config`, whose own name starts with no dot —
                // and it cost a full walk of a tree nobody asked about.
                if (!empty($skip_dot_files)) {
                    $child_iterator = new RecursiveCallbackFilterIterator($child_iterator, [ __CLASS__, 'isEntryAllowed', ]);
                }

                $dir_iterator = new RecursiveIteratorIterator($child_iterator);
            }

            foreach ($dir_iterator as $file_info) {
                $name = $file_info->getFilename();

                // NAME FIRST, every time. These are string tests on something already in
                // hand; the isDir/isFile below reach the filesystem. Rejecting by name
                // first means the entries that lose never cost a stat at all.
                // NAME FIRST, and through the shared rule so this and the recursive prune
                // above cannot drift apart. The filters go WITH it — whether dot entries
                // count is its decision, not something to test before asking.
                if (Dj_App_File_Util::isSkippable($name, $filters)) {
                    continue;
                }

                if (!empty($name_pattern) && !preg_match($name_pattern, $name)) {
                    continue;
                }

                // Read once when either extension filter is in play, since both ask the
                // same question of the same name.
                if (!empty($allowed_extensions) || !empty($skipped_extensions)) {
                    $ext = Dj_App_File_Util::getExt($name);
                    $ext = Dj_App_File_Util::normalizeExt($ext);

                    if (!empty($allowed_extensions) && !in_array($ext, $allowed_extensions)) {
                        continue;
                    }

                    if (!empty($skipped_extensions) && in_array($ext, $skipped_extensions)) {
                        continue;
                    }
                }

                // Only now, on what survived the free tests.
                if (!empty($dirs_only) && !$file_info->isDir()) {
                    continue;
                }

                if (!empty($files_only) && !$file_info->isFile()) {
                    continue;
                }

                $full_file = $file_info->getPathname();

                // LAST: the only test that costs a call into the caller's own code.
                if (!empty($skip_callback) && call_user_func($skip_callback, $name, $full_file)) {
                    continue;
                }

                // Flat listing keys by name. A RECURSIVE one cannot: two dirs may hold
                // the same basename and one would quietly overwrite the other, so the key
                // is the path relative to $dir, which is unique by construction.
                $key = $name;

                if (!empty($recursive)) {
                    $key = substr($full_file, strlen($base_dir) + 1);
                }

                $entries[$key] = $full_file;
            }
        } catch (Exception $e) {
            // An unreadable dir throws rather than returning nothing — report it as the
            // error it is instead of an empty listing that reads like "nothing here".
            //
            // Broad on purpose, and NOT to be narrowed to this file's own exception like
            // its siblings: nothing here throws: the throw comes from the iterators, as
            // an SPL UnexpectedValueException. Narrowing would let an unreadable dir take
            // the request down.
            $res_obj->populate($e);

            return $res_obj;
        }

        $res_obj->files = $entries;
        $res_obj->status = true;

        return $res_obj;
    }

    /**
     * Dj_App_File_Util::rmdir();
     * Recursively removes [dir]. Already gone is success. Symlinks inside are
     * unlinked, never followed; a filesystem root is refused outright.
     * @param string $dir
     * @param array $extra_opts within_dir — when passed, refuses to remove a
     *                          dir that does not RESOLVE to somewhere inside it
     * @return Dj_App_Result data {deleted}
     */
    public static function rmdir($dir, $extra_opts = []) {
        $res_obj = new Dj_App_Result();
        $res_obj->deleted = false;

        try {
            if (empty($dir)) {
                throw new Dj_App_File_Util_Exception("Empty dir");
            }

            // A recursive delete of / or a drive root is never a real request, and it
            // is the one mistake with no undo. Checked on the RESOLVED location so a
            // link or a '..' cannot walk up to it.
            $real_dir = realpath($dir);

            if (empty($real_dir)) { // gone already: nothing to do
                $res_obj->status = true;

                return $res_obj;
            }

            $parent_dir = dirname($real_dir);

            if ($parent_dir === $real_dir) {
                throw new Dj_App_File_Util_Exception("Refusing to remove a filesystem root", [ 'dir' => $real_dir ]);
            }

            if (!is_dir($real_dir)) {
                throw new Dj_App_File_Util_Exception("Not a dir", [ 'dir' => $real_dir ]);
            }

            $within_dir = empty($extra_opts['within_dir']) ? '' : $extra_opts['within_dir'];

            if (!empty($within_dir)) {
                // Resolved, so a link is judged by where it actually leads.
                $real_within_dir = realpath($within_dir);

                if (empty($real_within_dir)) {
                    throw new Dj_App_File_Util_Exception("Allowed dir does not resolve", [ 'within_dir' => $within_dir ]);
                }

                // Trailing separator on the haystack so '/x/dist-other' cannot
                // pass a prefix test against '/x/dist'.
                $allowed_prefix = $real_within_dir . '/';

                if (strpos($real_dir, $allowed_prefix) !== 0) {
                    throw new Dj_App_File_Util_Exception("Refusing to remove outside the allowed dir", [ 'dir' => $real_dir, 'within_dir' => $within_dir ]);
                }
            }

            $dir_it_obj = new RecursiveDirectoryIterator($real_dir, FilesystemIterator::SKIP_DOTS);
            $it_obj = new RecursiveIteratorIterator($dir_it_obj, RecursiveIteratorIterator::CHILD_FIRST);

            foreach ($it_obj as $entry_obj) {
                $entry = $entry_obj->getPathname();

                // isDir() FOLLOWS a link, so the link test comes first — otherwise a
                // symlink to a dir is rmdir'd (which fails) instead of unlinked.
                if ($entry_obj->isLink() || !$entry_obj->isDir()) {
                    $unlink_res = unlink($entry);

                    if (!$unlink_res) {
                        throw new Dj_App_File_Util_Exception("Couldn't remove file", [ 'file' => $entry ]);
                    }

                    continue;
                }

                $rmdir_res = rmdir($entry);

                if (!$rmdir_res) {
                    throw new Dj_App_File_Util_Exception("Couldn't remove dir", [ 'dir' => $entry ]);
                }
            }

            $rmdir_res = rmdir($real_dir);

            if (!$rmdir_res) {
                throw new Dj_App_File_Util_Exception("Couldn't remove dir", [ 'dir' => $real_dir ]);
            }

            $res_obj->deleted = true;
            $res_obj->status = true;
        } catch (Dj_App_File_Util_Exception $e) {
            $res_obj->populate($e);
        }

        return $res_obj;
    }

    /**
     * Dj_App_File_Util::delete();
     * Removes [target] if it is there, so the next step writes a FRESH one.
     * Takes a file, a symlink or a DIRECTORY and does the right removal for
     * each — the caller says WHAT to remove, not how. ALREADY GONE is success:
     * the point is that the name is free, not that this call did the freeing.
     * It REPORTS a failed removal rather than throwing — cleanup callers run
     * in finally blocks where a throw would REPLACE the real failure; a caller
     * that cannot continue with a leftover checks the Result and stops.
     * @param string $target file, symlink or dir
     * @param array $extra_opts within_dir — when passed, confines a DIRECTORY
     *                          removal to that root
     * @return Dj_App_Result data {target, deleted} — deleted says whether one was there
     */
    public static function delete($target, $extra_opts = [])
    {
        $res_obj = new Dj_App_Result();
        $res_obj->target = $target;
        $res_obj->deleted = false;

        // is_link FIRST, and the ordering is load-bearing: is_dir() FOLLOWS a
        // symlink, so a link pointing at a directory would otherwise take the
        // directory branch and delete what it POINTS AT rather than the link.
        if (is_link($target) || is_file($target)) {
            $is_deleted = unlink($target);

            // Still there after unlink means the removal genuinely failed, and
            // the next step would otherwise UPDATE that stale file.
            if (empty($is_deleted) || is_file($target)) {
                $res_obj->msg = 'Cannot remove: ' . $target;

                return $res_obj;
            }

            $res_obj->status = true;
            $res_obj->deleted = true;

            return $res_obj;
        }

        if (is_dir($target)) {
            $rmdir_res_obj = Dj_App_File_Util::rmdir($target, $extra_opts);

            return $rmdir_res_obj;
        }

        // Nothing there — the name is free, which is what the caller wanted.
        $res_obj->status = true;

        return $res_obj;
    }

    /**
     * Dj_App_File_Util::normalizePath();
     * Normalize a filesystem/web path:
     *  - convert "\" to "/" on Windows and in drive-letter paths only
     *  - collapse multiple "/" to single "/"
     *  - trim spaces
     *  - keep "/" for root; remove trailing slashes otherwise, with Dj_App_Util::removeSlash()
     *
     * @param string|null $path
     * @return string
     */
    public static function normalizePath($path)
    {
        // empty() would swallow a dir literally named '0', which is a legal name.
        if (!is_scalar($path)) {
            return '';
        }

        $path = (string) $path;
        $path = Dj_App_String_Util::trim($path);
        $path_len = strlen($path);

        if ($path_len == 0) {
            return '';
        }

        // A backslash is a legal filename character on POSIX, so it's a separator only
        // on Windows or in a drive-letter path such as C:\Users\test. A 1-char path has
        // no second char to read, so it can never be a drive path.
        if (DIRECTORY_SEPARATOR == '\\') {
            $convert_backslashes = true;
        } elseif ($path_len == 1) {
            $convert_backslashes = false;
        } else {
            $first_char = $path[0];
            $second_char = $path[1];
            $convert_backslashes = $second_char == ':' && ctype_alpha($first_char);
        }

        if ($convert_backslashes) {
            $path = str_replace('\\', '/', $path);
        }

        // Collapse duplicate slashes
        $path = Dj_App_String_Util::singlefy($path, '/');

        if (strlen($path) > 1) {
            $path = Dj_App_Util::removeSlash($path);
        }

        return $path;
    }

    /**
     * Remove file extension from a filename or path
     * Examples:
     *   removeExt('file.md') => 'file'
     *   removeExt('/path/to/file.php') => '/path/to/file'
     *   removeExt('file.tar.gz') => 'file.tar'
     *   removeExt('file') => 'file'
     * @param string $file
     * @return string
     */
    public static function removeExt($file)
    {
        if (empty($file)) {
            return '';
        }

        $file = (string) $file;
        $ext = pathinfo($file, PATHINFO_EXTENSION);

        if (empty($ext)) {
            return $file;
        }

        $ext_len = strlen($ext);
        $dot_and_ext_len = $ext_len + 1;
        $result = substr($file, 0, -$dot_and_ext_len);

        return $result;
    }

    /**
     * Get file extension, in the case it is written. A caller that compares it passes it
     * through normalizeExt() first, so `page.PHP` is still a php file.
     * Dj_App_File_Util::getExt();
     *
     * Examples:
     *   getExt('file.MD') => 'MD'
     *   getExt('/path/to/file.php') => 'php'
     *   getExt('file.tar.gz') => 'gz'
     *   getExt('file') => ''
     *   getExt('.htaccess') => 'htaccess'
     *
     * @param string $file
     * @return string
     */
    public static function getExt($file)
    {
        if (empty($file)) {
            return '';
        }

        $file = (string) $file;
        $ext = pathinfo($file, PATHINFO_EXTENSION);

        return $ext;
    }

    /**
     * Normalize file extension to canonical form
     * Dj_App_File_Util::normalizeExt();
     *
     * Examples:
     *   normalizeExt('jpeg') => 'jpg'
     *   normalizeExt('JPEG') => 'jpg'
     *   normalizeExt('jpg') => 'jpg'
     *   normalizeExt('png') => 'png'
     *
     * @param string $ext
     * @return string
     */
    public static function normalizeExt($ext)
    {
        if (empty($ext)) {
            return '';
        }

        $ext = (string) $ext;
        $ext = strtolower($ext);

        // Cheap first-char check before string compare
        if ($ext[0] === 'j' && $ext === 'jpeg') {
            return 'jpg';
        }

        return $ext;
    }

    /** Spellings of the SAME format — a spec naming one matches files with either. */
    const EXT_ALIASES = [
        'jpg' => 'jpeg',
        'jpeg' => 'jpg',
    ];

    /**
     * An extension SPEC — CSV or array, dotted, any case — as one clean lowercase
     * lookup list. Known alias spellings EXPAND: a 'jpeg' spec matches .jpg files
     * too — the sibling is ADDED, nothing the caller asked for is rewritten.
     * Dj_App_File_Util::normalizeExtList();
     * @param string|array $input
     * @return array
     */
    public static function normalizeExtList($input)
    {
        if (empty($input)) {
            return [];
        }

        // The splitter takes both shapes and hands back trimmed strings, so the
        // loop below only strips dots and folds case.
        $items = Dj_App_String_Util::splitOnSeparators($input);
        $extensions = [];

        foreach ($items as $item) {
            $item = ltrim($item, '.');
            $item = strtolower($item);

            if (!strlen($item)) {
                continue;
            }

            $extensions[] = $item;

            if (isset(Dj_App_File_Util::EXT_ALIASES[$item])) {
                $extensions[] = Dj_App_File_Util::EXT_ALIASES[$item];
            }
        }

        return $extensions;
    }

    /**
     * Get basename (filename without directory)
     * Dj_App_File_Util::getBasename();
     *
     * Examples:
     *   getBasename('/path/to/file.php') => 'file.php'
     *   getBasename('file.md') => 'file.md'
     *   getBasename('C:\\Users\\test\\file.txt') => 'file.txt'
     *   getBasename('/path/to/') => 'to'
     *   getBasename('') => ''
     *
     * @param string $path
     * @return string
     */
    public static function getBasename($path)
    {
        if (empty($path)) {
            return '';
        }

        $path = Dj_App_File_Util::normalizePath($path);

        // Cut at the last slash here, not with basename(): on PHP 7.4 basename() follows the
        // locale and drops a name's leading non-Latin letters, so Отчет.pdf came back as .pdf.
        $slash_pos = strrpos($path, '/');

        if ($slash_pos === false) {
            $basename = $path;
        } else {
            $basename = substr($path, $slash_pos + 1);
        }

        return $basename;
    }

    /**
     * Format a byte count into a human-readable size ('1.5 GB', '10 MB',
     * '512 B').
     * Dj_App_File_Util::formatSize();
     *
     * @param int $bytes
     * @return string
     */
    public static function formatSize($bytes)
    {
        $bytes = (int) $bytes;

        if ($bytes >= 1024 * 1024 * 1024) {
            $gb = round($bytes / (1024 * 1024 * 1024), 1);
            $size_fmt = "{$gb} GB";

            return $size_fmt;
        }

        if ($bytes >= 1024 * 1024) {
            $mb = round($bytes / (1024 * 1024), 1);
            $size_fmt = "{$mb} MB";

            return $size_fmt;
        }

        if ($bytes >= 1024) {
            $kb = round($bytes / 1024, 1);
            $size_fmt = "{$kb} KB";

            return $size_fmt;
        }

        $size_fmt = "{$bytes} B";

        return $size_fmt;
    }

    /**
     * Resolve home directory placeholders in a path
     * Supports $HOME, ${HOME}, and ~/
     * Returns the path with placeholders replaced by the actual home directory
     *
     * Dj_App_File_Util::resolvePath('$HOME/site/htdocs')
     * Dj_App_File_Util::resolvePath('${HOME}/site/htdocs')
     * Dj_App_File_Util::resolvePath('~/site/htdocs')
     *
     * @param string $path
     * @return string Resolved path (unchanged if no placeholders or HOME not set)
     */
    public static function resolvePath($path) {
        if (empty($path)) {
            return '';
        }

        // Normalize ~/ to $HOME/ so one str_replace handles all cases
        if (strpos($path, '~/') === 0) {
            $path = '$HOME' . substr($path, 1);
        }

        // Expand $HOME and ${HOME} placeholders
        if (strpos($path, '$') !== false) {
            $home_dir = getenv('HOME');

            if (!empty($home_dir)) {
                $home_placeholders = [ '${HOME}', '$HOME', ];
                $path = str_replace($home_placeholders, $home_dir, $path);
            }
        }

        // Only resolve if relative path or symlink (skip for absolute non-symlinks)
        $path_first_char = substr($path, 0, 1);

        if ($path_first_char !== '/' || is_link($path)) {
            $resolved_path = realpath($path);

            if (!empty($resolved_path)) {
                return $resolved_path;
            }
        }

        return $path;
    }
}

class Dj_App_File_Util_Exception extends Dj_App_Exception {}
