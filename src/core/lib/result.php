<?php

class Dj_App_Result implements \JsonSerializable, \ArrayAccess {
    const OVERRIDE_FLAG = 2;
    const DONT_OVERRIDE_FLAG = 4;
    const CONVERT_DATA_KEYS_TO_LOWER_CASE = 8;
    const CONVERT_DATA_KEYS_TO_UPPER_CASE = 16;

    // Allowed extra chars when sanitizing the error code (alphanumeric + underscore).
    // NO LONGER READ: code() now formats via Dj_App_String_Util::formatStringId(), which
    // owns its own allowed-character set. Left in place rather than deleted — say the
    // word and it goes.
    const CODE_EXTRA_ALLOWED_CHARS = [ '_', ];

    // The envelope fields, as a LOOKUP MAP — the names are the KEYS, so the gate
    // is one hash lookup. in_array() would scan the list and the old regex spun
    // up the regex engine: ~74ns / ~111ns / ~312ns per check, PHP 8.4, no Xdebug.
    //
    // Case-sensitive now that the old regex's /i is gone. That is NOT a behavior
    // change: an off-case key like STATUS passed the old gate and then assigned
    // to an undefined property, which __set() routes into data — the very place
    // the case-sensitive gate puts it.
    //
    // A const and NOT a property: a private property still shows up in var_dump,
    // var_export, print_r and an (array) cast — var_export has no hook that can
    // hide it — which is how the old regex field leaked into the error logs.
    const SYSTEM_FIELDS = [ 'status' => 1, 'msg' => 1, 'code' => 1, 'data' => 1, ];

    // I put them as public even though I need them private.
    // reason: private fields don't appear in a JSON output
    public $msg = '';
    public $code = '';
    public $status = false;
    public $data = [];

    /**
     * Populates the internal variables from contr params.
     * @param int|string|array|object $inp
     */
    public function __construct($inp = '' ) {
        $json_arr = [];

        if ( ! empty( $inp ) ) {
            if ( is_scalar( $inp ) ) {
                if ( is_bool($inp) || is_numeric($inp)) {
                    $this->status = !empty($inp);
                } elseif ( is_string( $inp ) ) {
                    $json_arr = json_decode( $inp, true );
                }
            } elseif ( is_object( $inp ) ) {
                $json_arr = (array) $inp;
            }  elseif ( is_array( $inp ) ) {
                $json_arr = $inp;
            }

            if ( is_array( $json_arr ) ) {
                foreach ( $json_arr as $key => $value ) {
                    // Some recognized keys' values will go as internal fields
                    // and the rest as data.
                    if (isset(self::SYSTEM_FIELDS[$key])) {
                        $this->$key = $value;
                    } else {
                        $this->data[$key] = $value;
                    }
                }
            }
        }
    }

    /**
     * Cool method which is nicer than checking for a status value.
     * @return bool
     */
    public function isSuccess() {
        $is_success = !empty($this->status);

        return $is_success;
    }

    /**
     * Cool method which is nicer than checking for a status value.
     * @return bool
     */
    public function isError() {
        $is_success = $this->isSuccess();
        $is_error = !$is_success;

        return $is_error;
    }

    public function status( $new_status = null ) {
        if ( ! is_null( $new_status ) ) {
            $this->status = (bool) $new_status; // we want 0 or 1 and not just random 0, 1 and true or false
        }

        return $this->status;
    }

    /**
     * returns or sets a message
     * @param string $code
     * @return string
     */
    public function code( $code = '' ) {
        if ( ! empty( $code ) ) {
            // ONE shared formatter, not a hand-rolled sanitize/trim/case chain here.
            // formatStringId() already does every step a code needs: replaces anything
            // that is not allowed, collapses repeated separators, trims stray -_. from
            // the edges, and lowercases.
            //
            // ALLOW_DOT is the whole reason a flag is passed. Codes are written
            // app.<module>.<name> (app.oterm.dl.unknown_endpoint), so the dot is the
            // NAMESPACE SEPARATOR; without the flag every dot collapses to an underscore
            // and the boundary between namespace and name is lost.
            //
            // Lowercase is formatStringId's default and is the canonical form — it is
            // what the docs publish and what a client branches on.
            $code = Dj_App_String_Util::formatStringId( $code, Dj_App_String_Util::ALLOW_DOT );
            $this->code = $code;
        }

        return $this->code;
    }

    /**
     * Alias to msg
     * @param string $new_message
     * @return string
     */
    public function message( $new_message = null ) {
        return $this->msg($new_message);
    }

    /**
     * returns or sets a message
     * @param string $msg
     * @return string
     */
    public function msg($msg = '') {
        if (!empty($msg)) {
            $this->msg = Dj_App_String_Util::trim( $msg );
        }

        return $this->msg;
    }

    /**
     * Getter and setter
     * @param bool|int $new_status
     * @return bool
     */
    public function success($new_status = null) {
        $this->status($new_status);
        $is_success = $this->isSuccess();

        return $is_success;
    }

    /**
     * Getter and setter
     * @param type $new_status
     * @return bool
     */
    public function error($new_status = null) {
        $this->status($new_status);
        $is_error = $this->isError();

        return $is_error;
    }

    /**
     *
     * @param mixed $key_or_records
     * @param mixed $value
     * @return mixed
     */
    public function data($key = '', $val = null) {
        if (is_array($key)) { // when we pass an array -> override all
            if ( ! empty( $val ) && ( self::OVERRIDE_FLAG & $val ) ) { // full data overriding.
                $this->data = $key;
            } else {
                $this->data = empty($this->data) ? $key : array_replace_recursive($this->data, $key);
            }
        } elseif (!empty($key)) {
            if (!is_null($val)) { // add/update a value
                $this->data[$key] = $val;
            }

            $key_val = isset($this->data[$key]) ? $this->data[$key] : '';

            return $key_val;
        } else { // nothing return all data
            $val = $this->data;
        }

        return $val;
    }

    /**
     * Removes one or more keys from the data array.
     * @param string|array $key
     */
    public function deleteKey( $key = '' ) {
        $key_arr = (array) $key;

        foreach ( $key_arr as $key_to_del ) {
            unset( $this->data[ $key_to_del ] );
        }
    }

    /**
     * Renames a key in case the receiving api exects a given key name.
     *
     * @param string $key
     * @param string $new_key
     */
    public function renameKey( $key, $new_key ) {
        if ( empty( $key ) || empty( $new_key ) ) {
            return;
        }

        $val = $this->data( $key ); // get old val
        $this->deleteKey( $key );
        $this->data( $new_key, $val );
    }

    /**
     * Extracts data from the params and populates the internal data array.
     * It's useful when storing data from another request
     *
     * @param string|array|obj $json
     * @param int $flag
     */
    public function populateData( $json, $flag = self::DONT_OVERRIDE_FLAG ) {
        if ( empty( $json ) ) {
            return false;
        }

        if ( is_string( $json ) ) {
            $json = json_decode( $json, true );
        } else if ( is_object( $json ) ) {
            $json = (array) $json;
        }

        if ( is_array( $json ) ) {
            foreach ( $json as $key => $value ) {
                if ( isset( $this->data[ $key ] ) && ( $flag & self::DONT_OVERRIDE_FLAG ) ) {
                    continue;
                }

                // In case 'ID' we have 'id' in the data
                if ( is_array( $value ) ) {
                    if ( $flag & self::CONVERT_DATA_KEYS_TO_LOWER_CASE ) {
                        $value = array_change_key_case( $value, CASE_LOWER );
                    }

                    if ( $flag & self::CONVERT_DATA_KEYS_TO_UPPER_CASE ) {
                        $value = array_change_key_case( $value, CASE_UPPER );
                    }
                }

                // In case 'ID' we want to have it as 'id'.
                if ( ! is_numeric( $key ) && ( $flag & self::CONVERT_DATA_KEYS_TO_LOWER_CASE ) ) {
                    $key = strtolower( $key );
                }

                if (isset(self::SYSTEM_FIELDS[$key])) {
                    $this->$key = $value;
                } else {
                    $this->data[ $key ] = $value;
                }
            }
        }
    }

    /**
     * Fills this Result from what it is handed, so a catch block or a data copy needs one call.
     * A caught exception becomes the failure: the status turns false, even after an earlier
     * status(true), the message is the exception's, and a Dj_App_Exception's code is kept
     * (another exception carries none). The message goes out as given, so a throw keeps it
     * generic and puts the details in its data array. Anything else is data, filled the way
     * populateData() fills it.
     * Dj_App_Result::populate();
     * @param Throwable|string|array|object $inp a caught exception, or data (JSON, an array, an object)
     * @param int $flag for data, as populateData() takes it
     * @return bool the status after filling
     */
    public function populate($inp, $flag = self::DONT_OVERRIDE_FLAG) {
        if ($inp instanceof Throwable) {
            $this->status = false;

            $exception_msg = $inp->getMessage();
            $this->msg($exception_msg);

            if ($inp instanceof Dj_App_Exception) {
                $error_code = $inp->getErrorCode();
                $this->code($error_code);
            }

            return $this->status;
        }

        $this->populateData($inp, $flag);

        // Data can carry the status as given (1, '1'), so the answer is read as a bool.
        $is_success = $this->isSuccess();

        return $is_success;
    }

    /**
     * @param string $name
     * @param mixed $value
     */
    public function __set($name, $value) {
        if (property_exists($this, $name)) {
            $this->$name = $value;
        } else {
            $this->data[$name] = $value;
        }
    }

    /**
     * Returns member data or a key from data. It's easier e.g. $data_res->output
     * @param string $name
     * @return mixed|null
     */
    public function __get($name) {
        if (property_exists($this, $name) && isset($this->$name)) {
            return $this->$name;
        }

        if (isset($this->data[$name])) {
            return $this->data[$name];
        }

        return null;
    }

    /**
     * Checks if a data property exists
     * @param string $key Property key
     */
    public function __isset($key) {
        $key_val = $this->__get($key);
        $is_set = !is_null($key_val);

        return $is_set;
    }

    /**
     * When we have a is_X -> this automagically checks for a field in data that has a boolean value
     * e.g. calling $res_obj->is_disposable_email() -> checks if $this->data['disposable_email'] ->
     * e.g. calling $res_obj->isDisposableEmail() -> checks if $this->data['disposable_email'] ->
     * @param string $name
     * @param $arguments
     * @return void|mixed
     */
    public function __call($name, $arguments) {
        $first_chars = substr($name, 0, 2);

        if (strcasecmp($first_chars, 'is') == 0) {
            $key_fmt = $this->convertFuncNameToDataKey($name);

            if (isset($this->data[$key_fmt])) {
                return $this->data[$key_fmt];
            }

            $is_key_fmt = 'is_' . $key_fmt;

            if (isset($this->data[$is_key_fmt])) {
                return $this->data[$is_key_fmt];
            }

            // Now. Let's check if there's a class field
            if (isset($this->$key_fmt)) {
                return $this->$key_fmt;
            }

            if (isset($this->$is_key_fmt)) {
                return $this->$is_key_fmt;
            }

            return false;
        }
    }

    /**
     * Converts a test to snake_case.
     * @param string $name
     * @return string
     */
    public function convertFuncNameToDataKey($name) {
        $key_fmt = $name;
        $key_fmt = str_replace(['-', '_', ' ', '\t'], '_', $key_fmt);
        $key_fmt = preg_replace('#^is[\-\_]*#si', '', $key_fmt);

        // let's put an underscore before each uppercase letter
        $key_fmt = preg_replace('#([A-Z])#s', '_${1}', $key_fmt);
        $key_fmt = Dj_App_String_Util::trim($key_fmt, '_'); // rm trailing
        $key_fmt = Dj_App_String_Util::singlefy($key_fmt, '_'); // single
        $key_fmt = strtolower($key_fmt);

        return $key_fmt;
    }

    /**
     * In case this is used in a string context it should return something meaningful.
     * @return string
     */
    public function __toString() {
        $prefix = $this->status() ? 'Success: ' : 'Error: ';
        $msg = $this->msg();
        $result_str = $prefix . $msg;

        return $result_str;
    }

    /**
     * Removes data
     */
    public function clearData() {
        $this->data = [];
    }

    /**
     * JsonSerializable — a Result serializes to the STRICT STRUCT and nothing else.
     * A WHITELIST (not get_object_vars) is deliberate: only these system keys ever
     * reach the wire, so no private/helper member (the keys regex, or any field added
     * later) can leak — visibility stops mattering and there is no per-field unset to
     * maintain. In PHP, a private property is already excluded by json_encode; the old
     * get_object_vars($this) re-introduced it, which this avoids entirely.
     * PHP 8.1+ expects a mixed return type; #[ReturnTypeWillChange] keeps PHP 7.x compat.
     * @return array
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize() {
        $struct = [
            'status' => $this->status,
            'msg' => $this->msg,
            'code' => $this->code,
            'data' => $this->data,
        ];

        return $struct;
    }

    /**
     * Dj_App_Result::toJson();
     *
     * The Result as a JSON string — the same STRICT STRUCT jsonSerialize() defines, so
     * a Result written to a log, a CLI's STDOUT or an API body is the one shape
     * everywhere and cannot drift per call site.
     *
     * WHY IT EXISTS rather than each caller writing json_encode( $res_obj ): a caller
     * that reaches for the raw function also has to pick flags, and picking them
     * per-site is how one endpoint ends up escaping unicode while another does not.
     * Worse, a plain json_encode() returns FALSE on non-UTF8 input and the caller
     * silently echoes an empty body — jsonEncode() re-encodes and recovers instead.
     * Delegating keeps that single decision in one place.
     *
     * NOT a replacement for json_encode( $res_obj ) elsewhere — that still works,
     * because the JsonSerializable contract is what both go through. This is the
     * shorthand for the common case.
     *
     * @param int $flags json_encode() bitmask, defaulting to the app-wide flags.
     *                   Pass 0 for a compact wire body.
     * @return string
     */
    public function toJson( $flags = Dj_App_String_Util::APP_DEFAULT_JSON_ENCODE_FLAGS ) {
        $json = Dj_App_String_Util::jsonEncode( $this, $flags );

        return $json;
    }

    // ArrayAccess interface methods
    #[\ReturnTypeWillChange]
    public function offsetExists($offset) {
        $is_set = isset($this->data[$offset]);

        return $is_set;
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset) {
        $offset_val = isset($this->data[$offset]) ? $this->data[$offset] : null;

        return $offset_val;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value) {
        if (is_null($offset)) {
            $this->data[] = $value;
        } else {
            $this->data[$offset] = $value;
        }
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset) {
        unset($this->data[$offset]);
    }

    // Serialization methods (PHP 8.1+)
    public function __serialize() {
        $serialized = [
            'status' => $this->status,
            'msg' => $this->msg,
            'code' => $this->code,
            'data' => $this->data,
        ];

        return $serialized;
    }

    public function __unserialize($data) {
        $this->status = empty($data['status']) ? false : $data['status'];
        $this->msg = empty($data['msg']) ? '' : $data['msg'];
        $this->code = empty($data['code']) ? '' : $data['code'];
        $this->data = empty($data['data']) ? [] : $data['data'];
    }
}
