<?php

class Dj_App_Request {
    const INT = 2;
    const FLOAT = 4;
    const ESC_ATTR = 8;
    const JS_ESC_ATTR = 16;
    const EMPTY_STR = 32; // when int/float nubmers are 0 make it an empty str
    const STRIP_SOME_TAGS = 64;
    const STRIP_ALL_TAGS = 128;
    const SKIP_STRIP_ALL_TAGS = 256;
    const REDIRECT_EXTERNAL_SITE = 2;

    /**
     * @var array
     * @see https://codex.wordpress.org/Function_Reference/wp_kses
     */
    private $allowed_permissive_html_tag_attribs = [
        'id' => [],
        'title' => [],
        'style' => [],
        'class' => [],
    ];

    /**
     * @var array
     * @see https://codex.wordpress.org/Function_Reference/wp_kses
     */
    private $allowed_permissive_html_tags = [
        'a' => [
            'href' => [],
            'target' => [],
        ],
        'br' => [],
        'em' => [],
        'i' => [],
        'b' => [],
        'p' => [],
        'img' => [
            'src' => [],
            'data-src' => [],
            'data-srcset' => [],
            'border' => [],
        ],
        'code' => [],
        'blockquote' => [],
        'ins' => [],
        'del' => [],
        'div' => [],
        'pre' => [],
        'span' => [],
        'link' => [ 'rel' => [], 'type' => [], 'media' => [], 'href' => [], ],
        'style' => [],
        'strong' => [],
        'hr' => [],
        'ul' => [],
        'ol' => [],
        'li' => [],
        'h1' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'h5' => [],
        'h6' => [],
    ];

    protected $data = null;
    protected $raw_data = [];

    private $request_data = [];

    /**
     * Some sections of the code may pass state so it can be pulled from another spot.
     * @var array
     */
    private $state = [];

    public function __construct() {
        $this->init();
        $this->parseRequest();

        // we want to wait until the system plugins have been loaded to parse request
        Dj_App_Hooks::addAction( 'app.core.system_plugins.loaded', [ $this, 'hookActionsAfterSystemPluginLoaded'] );
    }

    public function hookActionsAfterSystemPluginLoaded()
    {
        $this->parseRequest();
    }

    /**
     * @return array
     * @throws Exception
     */
    public function parseRequest()
    {
        $req_url = $this->getCleanRequestUrl();
        $ctx = [];
        $ctx['req_url'] = $req_url;

        // Detect the web path with multiple fallback methods
        $web_path = $this->getWebPath();
        $ctx['web_path'] = $web_path;

        // We want to skip the web path and then get the segments
        $trimmed_url = $req_url;

        if (!empty($web_path)) {
            $prefix_position = strpos($trimmed_url, $web_path);

            if ($prefix_position !== false) {
                $trimmed_url = substr($req_url, $prefix_position + strlen($web_path));
            }
        }

        $trimmed_url = Dj_App_Util::removeSlash($trimmed_url);
        $trimmed_url = empty($trimmed_url) ? '/' : $trimmed_url;

        // Split the web path into segments
        $segments = explode('/', $trimmed_url);

        // ensure the segments are good alphanumeric strings
        foreach ($segments as $idx => $segment) {
            $segment = urldecode($segment);
            $segment = Dj_App_String_Util::formatPageSlug($segment);
            $segments[$idx] = $segment;
        }

        $segments = $this->segments($segments);
        $ctx['segments'] = $segments;
        $ctx['trimmed_url'] = $trimmed_url;

        $data = $ctx;
        $data = Dj_App_Hooks::applyFilter('app.core.request.parse', $data, $ctx);
        $this->request_data = $data;

        return $data;
    }

    /**
     * Gets the web path
     * @param array $ctx Optional context array for filters
     * @return string The web path
     */
    public function getWebPath($ctx = [])
    {
        // Get current web path or detect if not set
        if (empty($this->request_data['web_path'])) {
            $web_path = $this->detectWebPath();
            $this->request_data['web_path'] = $web_path;
        } else {
            $web_path = $this->request_data['web_path'];
        }

        $web_path = Dj_App_Hooks::applyFilter('app.core.request.web_path', $web_path, $ctx);

        return $web_path;
    }

    /**
     * @param string $web_path
     * @return string
     */
    public function contentUrlPrefix($ctx = [])
    {
        $ctx['context'] = 'content_url';
        $content_web_path = $this->getWebPath($ctx);
        $content_dir = Dj_App_Util::getContentDir();
        $content_web_path = $content_web_path . '/' . basename($content_dir);
        $content_web_path = Dj_App_Hooks::applyFilter('app.core.request.content_web_path', $content_web_path, $ctx);

        return $content_web_path;
    }

    /**
     * Get a more reliable web path by considering multiple detection methods
     * @return string
     */
    public function detectWebPath()
    {
        $ctx = [];

        // Method 1: Simple filter to tell what the web path is
        $web_path = Dj_App_Hooks::applyFilter('app.core.request.detect_web_path', '', $ctx);

        if (!empty($web_path)) {
            return $web_path;
        }

        // Get optional strip segment from config (e.g., 'public' for public directory setups)
        $options_obj = Dj_App_Options::getInstance();
        $strip_segment = $options_obj->get('site.strip_url_segment');
        $strip_segment = empty($strip_segment) ? '' : Dj_App_String_Util::trim($strip_segment);

        // Normalize to /segment/ format for consistent replacement
        if (!empty($strip_segment)) {
            $strip_segment = '/' . Dj_App_Util::removeSlash($strip_segment, Dj_App_Util::FLAG_BOTH) . '/';
        }

        // Multiple proxies may append multiple values in the X-Forwarded-Prefix header and it can be comma-separated paths; taking the first hop is common for mount-path logic.
        $prefix_to_web_prefix = empty($_SERVER['HTTP_X_FORWARDED_PREFIX']) ? '' : $_SERVER['HTTP_X_FORWARDED_PREFIX'];

        if (!empty($prefix_to_web_prefix)) {
            // multiple web prefix values?
            if (strpos($prefix_to_web_prefix, ',') !== false) {
                $parts_from_web_prefix = explode(',', $prefix_to_web_prefix);
                $prefix_to_web_prefix = $parts_from_web_prefix[0];
            }

            $prefix_to_web_prefix = Dj_App_File_Util::normalizePath($prefix_to_web_prefix);
            $prefix_to_web_prefix = Dj_App_Hooks::applyFilter('app.core.request.detect_web_path_web_prefix', $prefix_to_web_prefix, $ctx);

            // quick check if it's all good i.e. / and alpha nums
            $prefix_to_web_prefix_sanitized = str_replace('/', '', $prefix_to_web_prefix);

            if (!Dj_App_String_Util::isAlphaNumericExt($prefix_to_web_prefix_sanitized)) {
                $prefix_to_web_prefix = '';
            }
        }

        // Simple prefix detection when SCRIPT_NAME is stripped
        $script_name = empty($_SERVER['SCRIPT_NAME']) ? '' : $_SERVER['SCRIPT_NAME'];

        // Traditional detection from SCRIPT_NAME
        if (!empty($script_name)) {
            // Strip configured segment from path (e.g., /public/ for public directory setups)
            if (!empty($strip_segment) && (strpos($script_name, $strip_segment) !== false)) {
                $script_name = str_replace($strip_segment, '/', $script_name);
            }

            $web_path = dirname($script_name);
            $web_path = Dj_App_Util::removeSlash($web_path);

            if (empty($web_path) || $web_path == '.') {
                $web_path = '/';
            }
        }

        if (empty($web_path)) {
            $php_self = empty($_SERVER['PHP_SELF']) ? '' : $_SERVER['PHP_SELF'];

            if (!empty($php_self)) {
                // Strip configured segment from path (e.g., /public/ for public directory setups)
                if (!empty($strip_segment) && (strpos($php_self, $strip_segment) !== false)) {
                    $php_self = str_replace($strip_segment, '/', $php_self);
                }

                $web_path = dirname($php_self);
                $web_path = Dj_App_Util::removeSlash($web_path);

                if (empty($web_path) || $web_path == '.') {
                    $web_path = '/';
                }
            }
        }

        if (empty($web_path)) { // Fallback to document root detection
            $script_path = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
            $document_root = empty($_SERVER['DOCUMENT_ROOT']) ? '' : $_SERVER['DOCUMENT_ROOT'];

            if (!empty($document_root) && !empty($script_path)) {
                $relative_path = str_replace($document_root, '', $script_path);
                $relative_path = dirname($relative_path);
                $relative_path = Dj_App_Util::removeSlash($relative_path);

                if (empty($relative_path) || $relative_path == '.') {
                    $web_path = $relative_path;
                }
            }
        }

        // Simple concatenation: prefix + web_path
        $prefix_clean = empty($prefix_to_web_prefix) ? '' : Dj_App_Util::removeSlash($prefix_to_web_prefix);
        $web_path_clean = empty($web_path) ? '' : Dj_App_Util::removeSlash($web_path);
        
        $result = $prefix_clean . $web_path_clean;
        $result = empty($result) ? '/' : $result;

        return $result;
    }

    /**
     * Returns all segments or an empty array if no segments are available.
     * @return array
     */
    public function segments($segments = null) {
        if (!is_null($segments)) {
            $segments = empty($segments) ? [] : $segments;
            $segments = array_filter($segments); // rm empty elements
            $segments = array_values($segments); // reorder indexes to start from 0
            $this->request_data['segments'] = $segments;
        }

        $segments = empty($this->request_data['segments']) ? [] : $this->request_data['segments'];
        $segments = Dj_App_Hooks::applyFilter( 'app.core.request.segments', $segments );

        return $segments;
    }

    /**
     * Gets the request path relative to web path (URL after web path is stripped).
     * This value is already calculated during parseRequest().
     * Example: For URL /myapp/en/docs/intro with web path /myapp, returns /en/docs/intro
     * @return string Relative path (trimmed_url)
     */
    public function getRelWebPath()
    {
        $relative_path = empty($this->request_data['trimmed_url']) ? '/' : $this->request_data['trimmed_url'];
        $relative_path = Dj_App_Hooks::applyFilter('app.core.request.relative_web_path', $relative_path);

        return $relative_path;
    }

    /**
     * Build an app URL by prepending the web path to a module-relative path. getWebPath()
     * returns '/myapp' for a subdir but '/' for the domain root, so the web path's trailing
     * slash is stripped (a no-op for a subdir; '/' -> '' for root) and the module path's
     * leading slash ensured — exactly one slash between them.
     *   url('/stats/daily') -> '/stats/daily' (root) or '/myapp/stats/daily' (web path /myapp)
     *   url()               -> '/' (root) or '/myapp/' (web path /myapp), the site's own root
     * @param string $rel_path Module-relative path, e.g. '/stats/daily'. Defaults to the site root.
     * @param array $ctx
     * @return string
     */
    public function url($rel_path = '/', $ctx = [])
    {
        $web_path = $this->getWebPath($ctx);
        $web_path = Dj_App_Util::removeSlash($web_path);

        $rel_path = Dj_App_Util::addSlash($rel_path, Dj_App_Util::FLAG_LEADING);

        $url = $web_path . $rel_path;
        $url = Dj_App_Hooks::applyFilter('app.core.request.url', $url, $ctx);

        return $url;
    }

    /**
     * Magic method to handle dynamic method calls.
     * @param string $name
     * @param array $arguments
     * @return mixed
     * @throws Dj_App_Request_Exception
     */
    public function __call($name, $arguments) {
        if ((strpos($name, 'segment') !== false)
            && preg_match('/^segments?(\d+)$/', $name, $matches)
        ) {
            $index = (int)$matches[1] - 1; // Convert to zero-based index
            $segments = $this->segments();

            // duplicate of __get
            $ctx = [];
            $ctx['index'] = $index;
            $val = empty($segments[$index]) ? '': $segments[$index];
            $val = Dj_App_Hooks::applyFilter( 'app.core.request.get_segment', $val, $ctx );
            return $val;
        }

        throw new Dj_App_Request_Exception("Method [$name] does not exist", [
            'method' => $name,
            'arguments' => $arguments,
        ]);
    }

    /**
     * Singleton pattern i.e. we have only one instance of this obj
     *
     * @staticvar static $instance
     * @return static
     */
    public static function getInstance() {
        static $instance = null;

        // This will make the calling class to be instantiated.
        // no need each sub class to define this method.
        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    /**
     * if a key exists in the request
     * @param $key
     * @return bool
     */
    public function has( $key) {
        return isset($this->data[$key]);
    }

    /**
     * if a key exists in the request
     * @param $key
     * @return bool
     */
    public function hasPostKey($key) {
        return isset($_POST[$key]);
    }

    /**
     * Gets a request variable mostly unchanged. Only spaces are removed.
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function getRaw( $key, $default = '') {
        $val = empty($this->raw_data[$key]) ? $default : $this->raw_data[$key];
        $val = Dj_App_String_Util::trim($val);
        return $val;
    }

    /**
     * @param string $key
     * @param mixed $val
     * @return mixed
     */
    public function set($key, $val) {
        if (is_null($val)) {
            unset($this->data[$key]);
        } else {
            if ($key == 'redirect_to') {
                $val = $this->parseCustomRedirectString($val);
            }

            $this->data[$key] = $val;
        }

        return $val;
    }

    /**
     * Checks a request val and compares it to a value or a list of a values separated by comma, ; or |
     * The whole value has to match, as text and ignoring case.
     * $req_obj->valueMatches('action', 'lostpassword,lp')
     * @param string $key
     * @param string $checked_val
     * @param mixed $default
     * @return bool
     */
    public function valueMatches($key = '', $checked_val = '', $default = '') {
        // null asks for the value as sent: a text read would call ?x[]=1 blank, and blank matches blank.
        $val = $this->get($key, null);

        if (is_null($val)) {
            $val = $default;
        }

        // ?x[]=1 arrives as an array, which equals no text and would throw in strcasecmp().
        if (is_array($val) || is_array($checked_val)) {
            return false;
        }

        $val = (string) $val;
        $checked_val = (string) $checked_val;

        // Only a blank means nothing here: ?x=0 sent a value, and empty('0') would call it blank.
        if ($val === '' || $checked_val === '') {
            $are_both_blank = $val === $checked_val;

            return $are_both_blank;
        }

        if (strcasecmp($val, $checked_val) == 0) {
            return true;
        }

        $sep = $this->getSep($checked_val);

        // One accepted value, which the compare above already refused.
        if (empty($sep)) {
            return false;
        }

        $vals = explode($sep, $checked_val);
        $vals = Dj_App_String_Util::trim($vals);

        foreach ($vals as $loop_val) {
            if (strcasecmp($val, $loop_val) == 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * $req_obj->getSeparators();
     * @param string $key
     * @return mixed
     */
    public function getSeparators() {
        return [ ',', ';', '|', ];
    }

    /**
     * $req_obj->getSep();
     * @param string $key
     * @return mixed
     */
    public function getSep($checked_val = '') {
        foreach ($this->getSeparators() as $loop_sep) {
            if (strpos($checked_val, $loop_sep) !== false) {
                return $loop_sep;
            }
        }

        return '';
    }

    /**
     * $req_obj = Dj_App_Request::getInstance();
     * $req_obj->get();
     * check for multiple fields and return when once matches.
     * ->get('contact_form_msg|msg|message')
     * The default states the type that comes back, whatever was sent:
     *   ->get('name')         text; '' when nothing was sent
     *   ->get('tags', [])     a list; a single value comes back as a list of one
     *   ->get('page', 1)      an int
     *   ->get('price', 1.5)   a float
     *   ->get('agree', false) true or false, read by Dj_App_Util::isEnabled()
     *   ->get('filter', null) the value as it was sent, text or a list; null when there is none
     * A missing or blank field gives the default, and so does a list sent to a read that takes
     * none: ?name[]=x is no name.
     * @param string $key
     * @param mixed $default
     * @param int $force_type self::INT, self::FLOAT; a type named here wins over the default's
     * @return mixed
     */
    public function get( $key = '', $default = '', $force_type = 0 ) {
        if (empty($key)) {
            return $this->data;
        }

        $key = Dj_App_String_Util::trim($key);
        $sep = $this->getSep($key);
        $req_keys = [ $key, ];

        // ->get('contact_form_msg|msg|message')
        if (!empty($sep)) { // checking for multiple keys
            $separators = $this->getSeparators();

            // Replace all separators with comma, then split by comma
            $normalized_key = str_replace($separators, ',', $key);
            $req_keys = explode(',', $normalized_key);
            $req_keys = Dj_App_String_Util::trim($req_keys);
            $req_keys = array_unique($req_keys);
        }

        $val = $default;

        foreach ($req_keys as $req_key) {
            if (!isset($this->data[$req_key])) {
                continue;
            }

            $req_val = $this->data[$req_key];

            // A visitor can turn any field into a list, and as a number that list would read as 1.
            if (is_array($req_val)) {
                $takes_list = empty($force_type) && ( is_array($default) || is_null($default) );

                if (!$takes_list) {
                    continue;
                }
            }

            // Ahead of the casts: the trim hands back text, so after them a number would be a string again.
            $req_val = Dj_App_String_Util::trim($req_val);

            // A zero is a value the visitor sent (?enabled=0 means off); only a blank field takes the default.
            if (!empty($req_val) || is_numeric($req_val)) {
                $val = $req_val;
                break;
            }
        }

        // Only a read that names no type follows its default: get('price', 0, self::FLOAT) stays a float.
        if (empty($force_type)) {
            // Nearly every read asks for text, so it doesn't even pay for the call.
            if ($default !== '') {
                $val = Dj_App_Util::castField($val, $default);
            }

            return $val;
        }

        if ( $force_type & self::INT ) {
            $val = intval($val);

            if ( $val == 0 && $force_type & self::EMPTY_STR ) {
                $val = "";
            }
        }

        if ( $force_type & self::FLOAT ) {
            $val = floatval($val);

            if ( $val == 0 && $force_type & self::EMPTY_STR ) {
                $val = "";
            }
        }

        if (is_array($default)) { // smart cast to array if the default val is array.
            $val = (array) $val;
        }

        return $val;
    }

    /**
     * WP puts slashes in the values so we need to remove them.
     * @param array $data
     */
    public function init( $data = null ) {
        // see https://codex.wordpress.org/Function_Reference/stripslashes_deep
        if ( is_null( $this->data ) ) {
            if ( empty( $data ) ) {
                $data = $_REQUEST;

                // A JSON body is read only when the request says it sent one, so every
                // other request costs a header lookup and nothing more. Query and form
                // values win over the body, the same precedence $_REQUEST already has.
                $content_type = empty($_SERVER['CONTENT_TYPE']) ? '' : $_SERVER['CONTENT_TYPE'];

                if (stripos($content_type, 'application/json') === 0) {
                    $json_buff = file_get_contents('php://input');

                    if (!empty($json_buff)) {
                        $json_data = Dj_App_String_Util::jsonDecode($json_buff);
                        $data = array_replace($json_data, $data);
                    }
                }
            }

            $this->raw_data = $data;

            if (function_exists('stripslashes_deep')) {
                $data = stripslashes_deep($data);
            }

            $data = Dj_App_Hooks::applyFilter( 'app.core.request.pre_sanitize_data', $data );
            $data = $this->sanitizeData( $data );
            $data = Dj_App_Hooks::applyFilter( 'app.core.request.post_sanitize_data', $data );
            $this->data = $data;
        }
    }

    /**
     * Add or get a cookie.
     * @param $key
     * @param $val
     * @return void
     */
    public function cookie( $key, $val = null ) {
        if (is_null($val)) {
            $val = empty($_COOKIE[$key]) ? '' : $_COOKIE[$key];
            return $val;
        }

        $_COOKIE[$key] = $val;
    }

    /**
     * Takes the HTML tags out of a request value, or out of every value in a list. A "<" that can't
     * open a tag is text and stays: "I <3 you".
     * @param string|array $data
     * @return string|array
     * @throws Dj_App_Request_Exception
     */
    public function sanitizeData( $data = null ) {
        $use_wp_kees = function_exists('wp_kses');

        if ( is_scalar( $data ) ) {
            // A JSON body can send a real false. As text it is blank, which reads as never sent.
            if ($data === false) {
                $data = '0';
            }

            // rm null char jic
            $data = str_replace( chr(0), '', $data );

            //$data = wp_strip_all_tags( $data ); // this really cleans stuff
            //$data = sanitize_text_field( $data ); // <- this breaks urls passed as url params such as next_link
            //$data = wp_kses_data( $data ); // <- this encodes & -> &amp; and breaks the links with params.
            $allowed_tags = [];

            // Let's merge the tags with the default allowed attribs
            foreach ($this->allowed_permissive_html_tags as $tag => $allowed_attribs) {
                $allowed_attribs = array_replace_recursive($allowed_attribs, $this->allowed_permissive_html_tag_attribs);
                $allowed_tags[$tag] = $allowed_attribs;
            }

            // wp_kses() breaks URLs and adds &amp; stuff
            if ($use_wp_kees) {
                $data = wp_kses($data, $allowed_tags);

                if (strpos($data, '&amp;') !== false) {
                    $data = str_replace('&amp;', '&', $data);
                }
            } elseif (strpos($data, '<') !== false) {
                // strip_tags() takes "<3" or "<500" for a tag and drops all the text after it. A browser
                // opens a tag only when a letter, "/", "!" or "?" follows, so any other "<" waits as
                // chr(1) and is put back. A typed chr(1) goes first, or it would come back as a "<".
                $held_char = chr(1);
                $data = str_replace($held_char, '', $data);
                $data = preg_replace('#<(?![a-z/!?])#i', $held_char, $data);
                $data = strip_tags($data, join('', array_keys($allowed_tags)));

                // Once a tag is gone, a held "<" can stand right before a letter: "<<b>img" would come
                // back as "<img". Those ones are dropped.
                $data = preg_replace('#(?<!\x01)\x01++(?=[a-z/!?])#i', '', $data);
                $data = str_replace($held_char, '<', $data);
            }

            $data = trim( $data );
        } elseif ( is_array( $data ) ) {
            $data = array_map( [ $this, 'sanitizeData' ], $data );
        } elseif (is_null($data)) { // maybe it's run from the command line
            $data = '';
        } else {
            throw new Dj_App_Request_Exception( "Invalid data type passed for sanitization", [
                'type' => gettype($data),
                'data' => $data,
            ]);
        }

        return $data;
    }

    /**
     *
     * @param array/void $params
     * @return bool
     */
    public function validate($params = []) {
        return !empty($_POST);
    }

    /**
     * Current HTTP request method, upper-cased (GET / POST / HEAD / ...).
     * Empty string when not set (e.g. CLI). The is*() helpers below check
     * for a specific method; use this when you need the raw method value.
     *
     * @return string
     */
    public function getRequestMethod()
    {
        if (empty($_SERVER['REQUEST_METHOD'])) {
            return '';
        }

        $req_method = $_SERVER['REQUEST_METHOD'];
        $req_method = strtoupper($req_method);

        return $req_method;
    }

    /**
     * Checks if current request is HEAD
     * Uses early returns for efficiency
     *
     * @return bool True if HEAD request
     */
    public function isHead()
    {
        if (empty($_SERVER['REQUEST_METHOD'])) {
            return false;
        }

        $req_method = $_SERVER['REQUEST_METHOD'];

        $is_head = strcasecmp($req_method, 'head') == 0;

        return $is_head;
    }

    /**
     *
     * @param void
     * @return bool
     */
    public function isGet() {
        if (empty($_SERVER['REQUEST_METHOD'])) {
            return false;
        }

        $req_method = $_SERVER['REQUEST_METHOD'];

        $is_get = strcasecmp($req_method, 'get') == 0;

        return $is_get;
    }

    /**
     * If post field is passed we want request to be POST and that field to have been passed.
     * @param string $post_field
     * @return bool
     */
    public function isPost($post_field = '') {
        if (empty($_SERVER['REQUEST_METHOD'])) {
            return false;
        }

        $req_method = $_SERVER['REQUEST_METHOD'];

        if (strcasecmp($req_method, 'post') != 0) {
            return false;
        }

        if (!empty($post_field)) {
            if (!$this->hasPostKey($post_field)) {
                return false;
            }
        }

        return true;
    }


    const REDIRECT_FORCE = 1;
    const REDIRECT_DEFAULT = 0;

    /**
     * Do a redirect without asking too many questions or doing too many regular redirect loop checks. Use wisely.
     * Redirects and exits. Outputs HTML code if there was some output
     * $params go into the address as query params:
     * $req_obj->redirectNow('/login', [ 'next' => '/app', ]); // -> /login?next=%2Fapp
     * @param string $url
     * @param array $params
     * @return void
     */
    public function redirectNow($url, $params = []) {
        if (defined('WP_CLI') || empty($url)) {
            // don't do anything if WP-CLI is running.
            return;
        }

        if (defined('DOING_CRON') && DOING_CRON) { // wp cron
            return;
        }

        // Don't do anything for ajax requests
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return;
        }

        if (!empty($params) && is_array($params)) {
            $url = static::addQueryParam($params, $url);
        }

        $loading_text = "Loading ...";
        $loading_text_esc_as_attrib = Dj_App_HTML::encodeEntities($loading_text);
        $url_esc = Dj_App_HTML::encodeEntities($url); // esc_attr breaks stuff the wp_safe redir does this

        // there's some html output. Add JS redirect and html redirect the same time.
        if ( headers_sent() ) { // if we encode it twice data won't be transferred.
            echo sprintf('<meta http-equiv="refresh" content="0;URL=\'%s\'" />', $url_esc);

            // we want any previous content to be removed, so it doesn't confuse the user
            // for some reason the escaped url doesn't work. When the app redirects apache returns 404
            echo <<<CLEAR_AND_REDIRECT_HTML
<script type='text/javascript'>
    document.body.innerHTML = ''; // Clear the body
    let loadingMessage = document.createElement('h3');
    loadingMessage.innerText = '$loading_text_esc_as_attrib';
    loadingMessage.style.backgroundColor = '#FFFDD0'; // Set yellow background
    loadingMessage.style.paddingLeft = '10px'; // Set 10px left padding
    loadingMessage.style.paddingRight = '10px'; // Set 10px right padding
    document.body.appendChild(loadingMessage);
    window.parent.location = '$url_esc';
</script>

<noscript>
	<h3><a href="$url_esc">Continue</a></h3>
</noscript>

CLEAR_AND_REDIRECT_HTML;
        } else {
            $redir_code = 302;
            header("X-Djebel-Redirect: $url");
            header("Location: $url", 302, $redir_code);
        }

        Dj_App::exit();
    }

    /**
     * Smart redirect method. Sends header redirect or HTTP meta redirect.
     * $params are the query params for the address, plus the force option, which never goes into it:
     * $req_obj->redirect('/login', [ 'next' => '/app', ]); // -> /login?next=%2Fapp
     * $req_obj->redirect('/login', [ 'force' => Dj_App_Request::REDIRECT_FORCE, ]);
     * The older call with the force flag in that slot still works:
     * $req_obj->redirect('/login', Dj_App_Request::REDIRECT_FORCE);
     * @param string $url
     * @param array|int $params
     * @return void
     */
    public function redirect($url = '', $params = []) {
        if (defined('WP_CLI') || empty($url)) {
            // don't do anything if WP-CLI is running.
            return;
        }

        if (defined('DOING_CRON') && DOING_CRON) { // wp cron
            return;
        }

        // Don't do anything for ajax requests
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return;
        }

        // Smart params: an older caller passes its force flag in this slot, which becomes the params array.
        $redirect_params = is_array($params) ? $params : [ 'force' => $params, ];
        $force = empty($redirect_params['force']) ? self::REDIRECT_DEFAULT : $redirect_params['force'];

        $local_ips = [ '::1', '127.0.0.1' ];

        if ($force == self::REDIRECT_DEFAULT
            && (!empty($_SERVER['REMOTE_ADDR'])
                && !in_array($_SERVER['REMOTE_ADDR'], $local_ips)
                && $_SERVER['REMOTE_ADDR'] == $_SERVER['SERVER_ADDR'])
        ) { // internal req or dev machine
            return;
        }

        // force decides whether to redirect at all, so it never goes into the address. The params
        // join the address before the filter, so a listener sees what will actually be sent.
        $query_params = $redirect_params;
        unset($query_params['force']);

        if (!empty($query_params)) {
            $url = static::addQueryParam($query_params, $url);
        }

        $url = Dj_App_Hooks::applyFilter( 'app.request.redirect_url', $url );
        $req_url = $this->getRequestUrl();
        $future_redirect_url = $url;
        $future_redirect_url_web_path = parse_url($future_redirect_url, PHP_URL_PATH);

        // Already on that page — redirecting a GET to itself would just loop, so skip.
        // A POST to the same URL is the Post-Redirect-Get pattern (e.g. a login form
        // posting to the page it protects) — that one goes through.
        if (!$this->isPost() && $req_url == $future_redirect_url_web_path) {
            return;
        }

        $this->redirectNow($url);
    }

    /**
     * @return string
     */
    public function getRequestUrl() {
        static $req_url = '';

        if (!empty($req_url)) { // let's save some ns
            return $req_url;
        }

        // $_SERVER, not filter_input(INPUT_SERVER): the latter is empty under CGI, FastCGI and the
        // CLI. The same sanitizer runs on it.
        $req_url = empty($_SERVER['REQUEST_URI']) ? '' : $_SERVER['REQUEST_URI'];
        $req_url = filter_var($req_url, FILTER_SANITIZE_URL);
        $req_url = empty($req_url) ? '/' : $req_url;

        return $req_url;
    }

    /**
     * returns URL without any request params e.g. ?x=y
     * @param string
     * @return string
     */
    public function getCleanRequestUrl($url = '') {
        static $cache = [];

        $cache_key = empty($url) ? '__req_url__' : $url;

        if (isset($cache[$cache_key])) {
            return $cache[$cache_key];
        }

        $clean_url = empty($url) ? $this->getRequestUrl() : $url;

        // OPTIMIZATION: Only strip_tags if URL contains '<' (99.9% of URLs don't have HTML)
        // trim() already handles: \0, \n, \r (null bytes, newlines, carriage returns)
        if (strpos($clean_url, '<') !== false) {
            $clean_url = strip_tags($clean_url);
        }

        $clean_url = Dj_App_String_Util::trim($clean_url);

        if (empty($clean_url)) {
            $cache[$cache_key] = '';
            return '';
        }

        $question_mark_pos = strpos($clean_url, '?');

        if ($question_mark_pos !== false) {
            $clean_url = substr($clean_url, 0, $question_mark_pos);
        }

        $cache[$cache_key] = $clean_url;

        return $clean_url;
    }

    /**
     * Is the request on a given page? A case-insensitive substring test of the url, so
     * '/login' answers yes on '/login', '/login/' and '/user/login'. Several pages separated
     * with '|' — any one of them answers yes; the parts are trimmed, since a hand-written list
     * carries spaces around the bars. Regex characters mean nothing here.
     *
     * @param string $page One page, or several separated with '|'
     * @param string $req_url Defaults to the current request url
     * @return bool
     * @throws Dj_App_Validation_Exception when $page is not scalar
     */
    public function requestUrlMatches($page, $req_url = '') {
        if (!is_scalar($page)) {
            $page_type = gettype($page);

            throw new Dj_App_Validation_Exception('requestUrlMatches page must be scalar', [
                'code' => 'app.core.request.request_url_matches.not_scalar',
                'type' => $page_type,
            ]);
        }

        // strlen, not empty(): '0' is a substring like any other. Nothing to look for is not a
        // match — an empty needle would answer yes to every url.
        if (strlen($page) == 0) {
            return false;
        }

        $req_url = empty($req_url) ? $this->getRequestUrl() : $req_url;

        // The whole thing first, because that is the common answer: a single page is found or
        // not right here, and only a list has anything left to split.
        if (stripos($req_url, $page) !== false) {
            return true;
        }

        if (strpos($page, '|') === false) {
            return false;
        }

        $pages = explode('|', $page);

        // Trimmed only when there is something to trim: a list typed by hand carries spaces
        // around the bars, one built by code does not, and the scan for them is a byte walk.
        if (strpbrk($page, " \t\n\r\0\x0B") !== false) {
            $pages = Dj_App_String_Util::trim($pages);
        }

        foreach ($pages as $one_page) {
            if (strlen($one_page) == 0) {
                continue;
            }

            if (stripos($req_url, $one_page) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Quick method for checking if we're on a given page.
     * @return string
     */
    public function getHost() {
        $host = '';

        if (!empty($_SERVER['SERVER_NAME'])) {
            $host = $_SERVER['SERVER_NAME'];
        } elseif (!empty($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
        } else {
            // should we check all headers?
        }

        $host = strip_tags($host);
        $host = trim($host);

        return $host;
    }

    /**
     * Get user agent.
     * @return string
     */
    public function getUserAgent() {
        $user_agent = '';

        if (!empty($_SERVER['HTTP_USER_AGENT'])) {
            $user_agent = $_SERVER['HTTP_USER_AGENT'];
            $user_agent = strip_tags($user_agent);
            $user_agent = trim($user_agent);
        }

        return $user_agent;
    }

    /**
     * The visitor's IP address. The web server, or the proxy in front of it, puts it in REMOTE_ADDR,
     * so that is the one value read: a forwarded header is sent by the client and can name any
     * address. A site whose proxy leaves its own address there supplies the visitor's through the
     * app.core.request.user_ip filter. The result is validated either way, so '' means no usable
     * address.
     * Dj_App_Request::getInstance()->getUserIP();
     * @return string
     */
    public function getUserIP() {
        $remote_addr = empty($_SERVER['REMOTE_ADDR']) ? '' : $_SERVER['REMOTE_ADDR'];
        $filtered_ip = Dj_App_Hooks::applyFilter('app.core.request.user_ip', $remote_addr);
        $valid_ip = filter_var($filtered_ip, FILTER_VALIDATE_IP);
        $user_ip = empty($valid_ip) ? '' : $valid_ip;

        return $user_ip;
    }

    /**
     * Efficiently checks if the current request is AJAX
     * Checks both standard XMLHttpRequest and custom headers
     * 
     * @return bool True if AJAX request
     */
    public function isAjax() 
    {
        static $is_ajax = null;

        if (!is_null($is_ajax)) {
            return $is_ajax;
        }

        $is_ajax = false;

        // Standard XMLHttpRequest check
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            $first_char = substr($_SERVER['HTTP_X_REQUESTED_WITH'], 0, 1);
            $first_char_lc = strtolower($first_char);

            if ($first_char_lc == 'x' && strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'xmlhttprequest') == 0) {
                $is_ajax = true;
                return true;
            }
        }

        // Check for common AJAX request indicators
        $ajax_indicators = [
            'HTTP_X_AJAX',           // Custom header some frameworks use
            'HTTP_X_PJAX',           // PJAX requests
            'HTTP_X_FETCH',          // Fetch API requests
        ];

        foreach ($ajax_indicators as $header) {
            if (!empty($_SERVER[$header])) {
                $is_ajax = true;
                return true;
            }
        }

        // somehow WP was loaded?
        if (defined( 'DOING_AJAX' ) && DOING_AJAX) {
            return true;
        }

        return false;
    }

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

        if ((strpos($name, 'segment') !== false)
            && preg_match('/^segments?(\d+)$/', $name, $matches)
        ) {
            $index = (int)$matches[1] - 1; // Convert to zero-based index
            $index = abs($index);
            $index = $index <= 0 ? 0 : $index;

            $ctx = [];
            $ctx['index'] = $index;
            $segments = $this->segments();
            $val = empty($segments[$index]) ? '': $segments[$index];
            $val = Dj_App_Hooks::applyFilter( 'app.core.request.get_segment', $val, $ctx );
            return $val;
        }

        return null;
    }

    /**
     * Checks if a data property exists
     * @param string $key Property key
     */
    public function __isset($key) {
        return !is_null($this->__get($key));
    }

    /**
     * Sends JSON and exits.
     *
     * [http_code] sets the HTTP status. Without it this always replied 200, so every
     * caller needing a 4xx/5xx had to call http_response_code() itself right before —
     * which is how two sibling plugins each grew their own sendJson()/sendError()
     * wrapper whose entire job was that one line. $params was already declared for
     * options like this and had no implementation.
     *
     * [headers] is a plain name => value map applied as-is, so a caller sends whatever
     * the response needs — Cache-Control, ETag, Last-Modified — without this method
     * growing a named parameter per header. An empty value is SKIPPED, so a caller can
     * build the map unconditionally and let the blanks fall out. Content-Type is not
     * among them: json() owns that.
     *
     * json() sends plain JSON and never reads a callback param: a JSONP answer can be read
     * by a page on any other site through a <script> tag, together with the visitor's
     * cookies. The encoded buffer passes through the app.core.request.json_output filter
     * (ctx: struct, params) before anything is echoed. A plugin that must answer JSONP
     * wraps it there, for a public route whose answer carries nothing per-visitor, and
     * sends its own Content-Type.
     *
     * Both are applied ONLY while the headers can still change. Once output has begun
     * the status is fixed at 200, so a failure reported after that point reaches the
     * client looking like a success; callers that can detect it should say so, because
     * this method cannot.
     * @param array|\JsonSerializable $struct
     * @param array $params http_code, headers
     * @return void
     */
    public function json($struct = [], $params = []) {
        $default_struct = [
            'status' => false,
            'msg' => '',
            'data' => [],
        ];

        // A Result (or any JsonSerializable) serializes through jsonSerialize() — its
        // STRICT struct only, no private members. A raw (array) cast would export the
        // private properties too (mangled "\0Class\0prop" keys — e.g. an internal
        // regex), which has no business on the wire.
        if ($struct instanceof \JsonSerializable) {
            $struct = (array) $struct->jsonSerialize();
        }

        $struct = array_replace_recursive($default_struct, $struct);
        $struct['status'] = (bool) $struct['status'];

        // An empty PHP array encodes as [], so a client reading data as a map would get a list.
        if (empty($struct['data'])) {
            $struct['data'] = new stdClass();
        }

        $headers = empty($params['headers']) ? [] : $params['headers'];
        $http_code = empty($params['http_code']) ? 0 : (int) $params['http_code'];

        if (!headers_sent()) {
            $this->sendCORS();

            // 0 means the caller did not ask for one — leave the status alone rather than
            // forcing a 200, so a status set earlier by the caller still stands.
            if ($http_code > 0) {
                http_response_code($http_code);
            }

            // Applied BEFORE the Content-Type below, so json() keeps the last word on the
            // one header it owns. A value with a newline cannot smuggle a second header:
            // PHP's header() rejects CRLF outright rather than emitting it.
            foreach ($headers as $header_name => $header_value) {
                // empty() on the NAME is fine — a header called "0" is not a thing.
                if (empty($header_name)) {
                    continue;
                }

                // ...but NOT on the VALUE: empty('0') is true, and "0" is a legitimate
                // header value — Expires: 0 is the classic no-cache idiom, plus Age: 0
                // and Content-Length: 0. empty() here would silently drop them. Only a
                // blank or unset value means "the caller left this one out".
                if (is_null($header_value) || $header_value === '') {
                    continue;
                }

                header($header_name . ': ' . $header_value);
            }

            // Only live gets the JSON Content-Type: with it, the debugger does not start a
            // session on a dev box.
            if (Dj_App_Env::isLive()) {
                header('Content-Type: application/json;charset=UTF-8');
            }
        }

        $struct['status'] = !empty($struct['status']); // force bool

        $response_res_obj = $this->getResult();
        $response_res_obj->status($struct['status']);

        if (empty($struct['code'])) {
            unset($struct['code']);
        }

        $json_buff = Dj_App_String_Util::jsonEncode($struct);

        $ctx = [];
        $ctx['struct'] = $struct;
        $ctx['params'] = $params;

        $json_buff = Dj_App_Hooks::applyFilter('app.core.request.json_output', $json_buff, $ctx);
        echo $json_buff;

        Dj_App::exit();
    }

    /**
     * Whether a page at the given origin may read this site's answers: the origin must use the
     * scheme of the current request, and its host must be the site host or a subdomain of it.
     *
     * The host is compared on the origin's parsed host, never on the raw string, so an origin
     * that only contains the site host — evilexample.com, example.com.evil.net,
     * example.com@evil.com — is refused. A plain http page can be rewritten in transit, so it
     * never reads what an https site answers.
     *
     * $req_obj->isOriginAllowed([ 'origin' => 'https://www.example.com', 'host' => 'example.com', ]);
     * @param array $params origin (default: the request's Origin header), host (default: the site host)
     * @return bool
     */
    public function isOriginAllowed($params = [])
    {
        if (isset($params['origin'])) {
            $origin = $params['origin'];
        } else {
            $origin = empty($_SERVER['HTTP_ORIGIN']) ? '' : $_SERVER['HTTP_ORIGIN'];
        }

        if (empty($origin)) {
            return false;
        }

        // A wrong scheme is settled on a few bytes, before the site host is resolved or the
        // origin is parsed.
        $scheme_prefix = $this->isHttps() ? 'https://' : 'http://';
        $scheme_prefix_len = strlen($scheme_prefix);

        if (strncasecmp($origin, $scheme_prefix, $scheme_prefix_len) != 0) {
            return false;
        }

        $host = isset($params['host']) ? $params['host'] : $this->getSiteHost();

        if (empty($host)) {
            return false;
        }

        $origin_host = parse_url($origin, PHP_URL_HOST);

        if (empty($origin_host)) {
            return false;
        }

        if (strcasecmp($origin_host, $host) == 0) {
            return true;
        }

        // A subdomain ends with the site host AND has a dot right before it — without the dot,
        // evilexample.com would pass as a subdomain of example.com. The byte check runs first
        // because it rejects most lookalikes without comparing the whole host.
        $host_len = strlen($host);
        $dot_pos = strlen($origin_host) - $host_len - 1;

        if ($dot_pos < 1 || $origin_host[$dot_pos] != '.') {
            return false;
        }

        $is_subdomain = substr_compare($origin_host, $host, -$host_len, $host_len, true) == 0;

        return $is_subdomain;
    }

    /**
     * Sends secure CORS headers for cross-origin requests
     *
     * Vary: Origin goes out for a refused origin too: the answer depends on the Origin either
     * way, and without it a cache hands one origin's answer to another. Anything else the
     * response varies on joins that same Vary value through app.request.cors.headers.
     *
     * @see https://developer.mozilla.org/en/HTTP_access_control
     * @see https://fetch.spec.whatwg.org/#http-cors-protocol
     */
    public function sendCORS()
    {
        if (headers_sent()) {
            return;
        }

        $ctx = [];
        $headers = [];

        // Allow from specific origin
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            $headers = [
                'Vary' => 'Origin',
                'Access-Control-Allow-Headers' => 'X-Requested-With, Content-Type, Authorization',
                'Access-Control-Max-Age' => '86400', // cache for 1 day
            ];

            $http_origin = $_SERVER['HTTP_ORIGIN'];
            $http_origin = strip_tags($http_origin);
            $http_origin = Dj_App_String_Util::trim($http_origin);
            $http_origin = Dj_App_Hooks::applyFilter('app.request.cors.origin', $http_origin);
            $host = $this->getSiteHost();

            $ctx['host'] = $host;
            $ctx['http_origin'] = $http_origin;

            $origin_params = [];
            $origin_params['origin'] = $http_origin;
            $origin_params['host'] = $host;

            $allow_origin = $this->isOriginAllowed($origin_params);
            $allow_origin = Dj_App_Hooks::applyFilter('app.request.cors.allow_origin', $allow_origin, $ctx);

            if ($allow_origin) {
                $headers['Access-Control-Allow-Origin'] = $http_origin;
                $headers['Access-Control-Allow-Credentials'] = 'true';
            }
        }

        $is_options_request = $this->isOptions();

        // Access-Control headers are received during OPTIONS requests
        if ($is_options_request) {
            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'])) {
                $allow_methods = ['GET', 'POST', 'OPTIONS', 'HEAD'];
                $allow_methods = Dj_App_Hooks::applyFilter('app.request.cors.allow_methods', $allow_methods, $ctx);
                $ctx['allow_methods'] = $allow_methods;
                $allow_methods_csv = join(', ', $allow_methods);
                $headers['Access-Control-Allow-Methods'] = $allow_methods_csv;
            }

            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])) {
                $allow_headers = Dj_App_Hooks::applyFilter('app.request.cors.allow_headers', $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'], $ctx );
                $headers['Access-Control-Allow-Headers'] = $allow_headers;
            }
        }

        // Allow plugins to modify headers
        $headers = Dj_App_Hooks::applyFilter('app.request.cors.headers', $headers);

        // Send headers
        foreach ($headers as $name => $value) {
            header("$name: $value");
        }

        // Exit for OPTIONS requests, no need to render the whole page. the browser just tests things.
        if ($is_options_request) {
            Dj_App::exit();
        }
    }

    /**
     * Dj_App_Request::addQueryParam();
     * @param string|array $key
     * @param string $val
     * @param string $url
     * @return string
     */
    public static function addQueryParam($key, $val, $url = '') {
        $keys = [];

        if (is_array($key)) { // the user just passed the array with key/value pairs
            if (empty($url) && !empty($val)) {
                $url = $val;
            }
            $keys = $key;
        } elseif (is_scalar($key)) {
            $keys = [ $key => $val ];
        } else {
            return '';
        }

        if (empty($url)) {
            $req_obj = static::getInstance();
            $url = $req_obj->getRequestUrl();
        }

        $url = strip_tags( $url );
        $url = trim( $url );
        $url = urldecode( $url );

        // Remove any existing keys from the url
        foreach ($keys as $query_key => $query_val) {
            if (strpos($url, $query_key) === false) {
                continue;
            }

            $url = preg_replace('#([?&])' . preg_quote($query_key, '#') . '=[^&]*#si', '${1}', $url);
            $url = trim($url, '?&');
        }

        $sep = strpos($url, '?') === false ? '?' : '&';
        $url .= $sep . http_build_query( $keys );

        // if there are fields with empty values e.g. ?debug we'll remove the = sign
        $url = str_replace('=&', '&', $url);
        $url = trim($url, '=?&');

        // in some weird cases we end up with ?& so let's remove the &
        if (strpos($url, '?&') !== false) {
            $url = str_replace('?&', '?', $url);
        }

        return $url;
    }

    /**
     * Alias of addQueryParam() with the same signatures — reads consistently in
     * instance-call style next to the object's other methods.
     * $req_obj->addUrlParam('page', 2, $url);
     * $req_obj->addUrlParam([ 'page' => 2, 'sort' => 'asc', ], $url);
     * @param string|array $key
     * @param string $val
     * @param string $url
     * @return string
     */
    public function addUrlParam($key, $val = '', $url = '')
    {
        $new_url = static::addQueryParam($key, $val, $url);

        return $new_url;
    }

    /**
     * Dj_App_Request::removeQueryParam();
     * @param string|array $key
     * @param string $url
     * @return string
     */
    public static function removeQueryParam($key, $url = '') {
        $keys = (array) $key;

        if (empty($url)) {
            $req_obj = static::getInstance();
            $url = $req_obj->getRequestUrl();
        }

        $url = strip_tags( $url );
        $url = trim( $url );
        $url = urldecode( $url );

        // Remove any existing keys from the url
        foreach ($keys as $query_key) {
            if (strpos($url, $query_key) === false) {
                continue;
            }

            $url = preg_replace('#([?&])' . preg_quote($query_key, '#') . '(=[^&]*|[^&]*)#si', '${1}', $url);
            $url = trim($url, '?&');
        }

        return $url;
    }

    /**
     * @var array
     */
    private $headers = [];
    
    /**
     * @var array
     */
    private $default_headers = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-XSS-Protection' => '1; mode=block',
        'Content-Type' => 'text/html; charset=UTF-8',
    ];

    /**
     * @return string
     */
    public function getRequestProtocol() {
        if (!empty($_SERVER['SERVER_PROTOCOL'])) {
            return $_SERVER['SERVER_PROTOCOL'];
        }

        return 'HTTP/1.1';
    }

    /**
     * Whether the current request is over HTTPS. Checks the HTTPS server var and the
     * X-Forwarded-Proto header set by reverse proxies / load balancers.
     * @return bool
     */
    public function isHttps()
    {
        $https = empty($_SERVER['HTTPS']) ? '' : $_SERVER['HTTPS'];

        if (!empty($https) && strcasecmp($https, 'off') != 0) {
            return true;
        }

        $forwarded = empty($_SERVER['HTTP_X_FORWARDED_PROTO']) ? '' : $_SERVER['HTTP_X_FORWARDED_PROTO'];

        if (strcasecmp($forwarded, 'https') == 0) {
            return true;
        }

        return false;
    }

    /**
     * Serves 404 and exits
     * @param void
     * @return void
     */
    public function servePageNotFound() {
        $this->setResponseCode(404);
        $this->setContent("404 Not Found");
        $this->outputContent();

        Dj_App::exit();
    }

    /**
     * @param string $str
     * @return string
     */
    public function encode($str) {
        $str = Dj_App_HTML::encodeEntities($str);
        return $str;
    }

    /**
     * @param string $str
     * @return string
     */
    public function decode($str) {
        $str = Dj_App_HTML::decodeEntities($str);
        return $str;
    }

    /**
     * Checks if current request is OPTIONS
     * Uses early returns for efficiency
     * Common in CORS preflight requests
     * 
     * @return bool True if OPTIONS request
     */
    public function isOptions()
    {
        if (empty($_SERVER['REQUEST_METHOD'])) {
            return false;
        }

        $req_method = $_SERVER['REQUEST_METHOD'];

        $is_options = strcasecmp($req_method, 'options') == 0;

        return $is_options;
    }

    /**
     * Gets the site URL from options or server name
     * Includes protocol and port, removes www
     * 
     * @return string Clean site URL
     */
    public function getSiteUrl()
    {
        static $site_url = null;

        if (!is_null($site_url)) {
            return $site_url;
        }

        $site_url = Dj_App_Hooks::applyFilter('app.core.site.site_url', '', []);

        if (!empty($site_url)) {
            return $site_url;
        }

        $options_obj = Dj_App_Options::getInstance();
        $site_url = $options_obj->get('site.site_url');
        $site_url = Dj_App_Hooks::applyFilter('app.core.options.site_url', $site_url, []);

        if (!empty($site_url)) {
            return $site_url;
        }

        // Otherwise, build URL from hostname + protocol + port
        $hostname = '';
        $hostname_header = '';
        $host_headers = [
            'HTTP_HOST',              // Standard HTTP host header (most reliable)
            'HTTP_X_FORWARDED_HOST',  // Proxy forwarded hostname (may include internal ports)
            'SERVER_NAME',            // Server hostname (fallback)
        ];

        foreach ($host_headers as $header) {
            if (empty($_SERVER[$header])) {
                continue;
            }

            // A host name or an IPv6 address in brackets, with or without a port. The visitor sends
            // the value and it ends up in the page's links, so a quote or a slash is refused.
            // Matches: example.com, app_dev:8443, [::1]:8080    Doesn't: x"onclick="y, example.com/x
            if (!preg_match('#^(?:[\w\-\.]+|\[[a-f\d:\.]+\])(?::\d+)?$#Di', $_SERVER[$header])) {
                continue;
            }

            $hostname = $_SERVER[$header];
            $hostname_header = $header;
            break;
        }

        if (empty($hostname)) {
            return '';
        }

        // Convert hostname to lowercase
        $hostname = strtolower($hostname);

        // Remove www prefix if present
        $www_pos = strpos($hostname, 'www.');

        if ($www_pos === 0) {
            $hostname = substr($hostname, 4);
        }

        // Detect HTTPS - check proxy headers first
        $is_https = false;
        
        $https_checks = [
            ['header' => 'HTTP_X_FORWARDED_PROTO', 'value' => 'https'],
            ['header' => 'HTTP_X_FORWARDED_SSL', 'value' => 'on'],
            ['header' => 'HTTP_X_ARR_SSL', 'value' => null], // Azure - just needs to exist
            ['header' => 'HTTP_X_FORWARDED_PORT', 'value' => '443'],
            ['header' => 'HTTPS', 'value' => 'on'],
            ['header' => 'SERVER_PORT', 'value' => '443'],
        ];
        
        foreach ($https_checks as $check) {
            if (empty($_SERVER[$check['header']])) {
                continue;
            }
            
            if (is_null($check['value'])) { // Header just needs to exist
                $is_https = true;
                break;
            }

            if (strcasecmp($_SERVER[$check['header']], $check['value']) == 0) {
                $is_https = true;
                break;
            }
        }
        
        // Special case for Cloudflare CF_VISITOR JSON
        if (!$is_https && !empty($_SERVER['HTTP_CF_VISITOR'])) {
            $cf_visitor = json_decode($_SERVER['HTTP_CF_VISITOR'], true);
            
            if (!empty($cf_visitor['scheme']) && $cf_visitor['scheme'] === 'https') {
                $is_https = true;
            }
        }

        // Add protocol
        $protocol = $is_https ? 'https://' : 'http://';

        // Port detection - use colon in host headers as hint
        $port = '';
        $detected_port = '';
        
        // Check if HTTP_HOST or HTTP_X_FORWARDED_HOST contains port (colon as hint)
        $host_with_port_headers = ['HTTP_HOST', 'HTTP_X_FORWARDED_HOST'];
        
        foreach ($host_with_port_headers as $header) {
            if (empty($_SERVER[$header])) {
                continue;
            }
            
            // Skip if host doesn't contain colon (no port)
            if (strpos($_SERVER[$header], ':') === false) {
                continue;
            }
            
            $host_parts = explode(':', $_SERVER[$header]);

            // Any visitor can send the other header too, so it may add a port to the site's host but
            // never name another host
            if (($header != $hostname_header) && (strcasecmp($host_parts[0], $_SERVER[$hostname_header]) != 0)) {
                continue;
            }

            if (count($host_parts) === 2 && is_numeric($host_parts[1])) {
                $hostname = $host_parts[0]; // Clean hostname without port
                $detected_port = $host_parts[1];
                break;
            }
        }

        // The logic here is that we want to have an array of the current server ports
        // so we can determine if the forwarded port is one of them. if yes, don't append to host.
        // if it's a docker set up
        // host:443 -> docker forwards to reverse proxy on 8443 -> backend 8443
        $server_ports = [ 80, 443, ];

        if (!empty(getenv('SERVER_PORT'))) {
            $server_ports[] = getenv('SERVER_PORT');
        }

        if (!empty($_SERVER['SERVER_PORT'])) {
            $server_ports[] = $_SERVER['SERVER_PORT'];
        }

        $server_ports = Dj_App_String_Util::trim($server_ports);
        $server_ports = array_map('intval', $server_ports);
        $server_ports = array_unique($server_ports);
        $server_ports = array_filter($server_ports); // rm empty

        // server may be behind a proxy but the user wants the port appended.
        $site_port = $options_obj->get('site.site_port');

        if (!empty($site_port)) {
            $detected_port = $site_port;
        }

        // If no colon found in host headers, check explicit port headers as fallback
        if (empty($detected_port)) {
            $port_headers = ['HTTP_X_FORWARDED_PORT',];
            
            foreach ($port_headers as $header) {
                if (empty($_SERVER[$header])) {
                    continue;
                }
                
                $detected_port = $_SERVER[$header];
                break;
            }
        }

        $detected_port = (int) $detected_port;

        // append port to hostname if non-standard
        if ($detected_port > 0 && !in_array($detected_port, $server_ports)) {
            $port = ':' . $detected_port;
        }

        $site_url = $protocol . $hostname . $port;

        // the site url should contain the web path too
        $req_obj = Dj_App_Request::getInstance();
        $web_path_ctx = [ 'context' => 'site_url', ];
        $web_path = $req_obj->getWebPath($web_path_ctx);

        if (strlen($web_path)) {
            $site_url .= $web_path;
        }

        return $site_url;
    }

    /**
     * Adds a header to the collection (skips if already exists)
     * 
     * @param string $name Header name
     * @param string $value Header value
     * @return void
     */
    public function addHeader($name, $value)
    {
        if (empty($name)) {
            return;
        }

        $name = trim($name);
        $value = trim($value);
        
        // Check if header already exists (case insensitive)
        foreach ($this->headers as $header_name => $header_value) {
            if (strcasecmp($header_name, $name) == 0) {
                return; // Skip if already exists
            }
        }
        
        $this->headers[$name] = $value;
    }

    /**
     * Removes a header from the collection (case insensitive)
     * 
     * @param string $name Header name to remove
     * @return void
     */
    public function removeHeader($name)
    {
        if (empty($name)) {
            return;
        }

        $name = trim($name);
        
        // Find header with case insensitive search
        foreach ($this->headers as $header_name => $header_value) {
            if (strcasecmp($header_name, $name) == 0) {
                unset($this->headers[$header_name]);
                break;
            }
        }
    }

    /**
     * Alias for removeHeader
     * 
     * @param string $name Header name to delete
     * @return void
     */
    public function deleteHeader($name)
    {
        $this->removeHeader($name);
    }

    /**
     * Clears all custom headers from the collection
     * 
     * @return void
     */
    public function clearHeaders()
    {
        $this->headers = [];
    }

    /**
     * Sets/replaces a header in the collection (case insensitive)
     * 
     * @param string $name Header name
     * @param string $value Header value
     * @return void
     */
    public function setHeader($name, $value)
    {
        if (empty($name)) {
            return;
        }

        $name = trim($name);
        $value = trim($value);
        
        // Find existing header with case insensitive search
        $existing_key = null;

        foreach ($this->headers as $header_name => $header_value) {
            if (strcasecmp($header_name, $name) == 0) {
                $existing_key = $header_name;
                break;
            }
        }
        
        // Remove existing header if found
        if (!is_null($existing_key)) {
            unset($this->headers[$existing_key]);
        }

        // Add the new header
        $this->headers[$name] = $value;
    }

    /**
     * Alias for setHeader
     * 
     * @param string $name Header name
     * @param string $value Header value
     * @return void
     */
    public function replaceHeader($name, $value)
    {
        $this->setHeader($name, $value);
    }

    /**
     * Gets all headers with filter support
     * 
     * @return array Array of headers
     */
    public function getHeaders()
    {
        // Start with default headers
        $headers = $this->getDefaultHeaders();

        // Merge with custom headers (custom headers take precedence)
        $headers = array_merge($headers, $this->headers);
        $headers = Dj_App_Hooks::applyFilter('app.request.headers', $headers);
        
        return $headers;
    }

    private $content = '';
    private $content_output = false;
    private $response_status_code = 200;

    /**
     * Sets the HTTP response code
     * 
     * @param int $code HTTP response code
     * @return void
     */
    public function setResponseCode($code)
    {
        $code = intval($code);

        if ($code > 0 && $code !== 200) {
            $this->response_status_code = $code;
        }
    }

    /**
     * Gets the HTTP response code
     * 
     * @return int HTTP response code (defaults to 200)
     */
    public function getResponseCode()
    {
        $status_code = $this->response_status_code;
        return $status_code;
    }

    /**
     * Whether the copy the browser already holds is still current, so a 304 with no body is enough.
     * A tag the browser sent decides alone, and the date is read only when there is none: two
     * versions saved within one second share a date, never a tag. Only a GET or a HEAD is answered
     * with a 304.
     *
     * $req_obj->isClientCopyCurrent([ 'etag' => '"5f3a"', 'last_modified' => filemtime($file), ]);
     * @param array $params etag (the ETag header's value, quotes included), last_modified (a unix
     *                      time); what the answer does not have is left out
     * @return bool
     */
    public function isClientCopyCurrent($params = [])
    {
        // Array lookups alone settle a first visit, the most common one: it sends neither header
        if (!empty($_SERVER['HTTP_IF_NONE_MATCH'])) {
            if (empty($params['etag'])) {
                return false;
            }
        } elseif (empty($_SERVER['HTTP_IF_MODIFIED_SINCE']) || empty($params['last_modified'])) {
            return false;
        }

        if (!$this->isGet() && !$this->isHead()) {
            return false;
        }

        if (empty($_SERVER['HTTP_IF_NONE_MATCH'])) {
            $client_time = Dj_App_Util::strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']);
            $is_current = !empty($client_time) && $params['last_modified'] <= $client_time;

            return $is_current;
        }

        // A web server that compresses the answer changes its tag on the way out, "5f3a" into
        // "5f3a-gzip" (Apache) or W/"5f3a" (nginx), and the browser sends back what it got
        $server_marks = [ 'W/"', '-gzip"', '-br"', ];
        $etag = str_replace($server_marks, '"', $params['etag']);
        $client_etags = str_replace($server_marks, '"', $_SERVER['HTTP_IF_NONE_MATCH']);
        $client_etags = explode(',', $client_etags);
        $client_etags = Dj_App_String_Util::trim($client_etags);

        // * stands for any version
        $is_current = in_array($etag, $client_etags) || in_array('*', $client_etags);

        return $is_current;
    }

    private $response_res_obj = null;

    /**
     * How the request went, one Result per request, a success until something marks it otherwise.
     * A failure the response code does not carry, such as a refused sign-in shown as a page or a
     * JSON answer with status false, is marked here; json() copies its Result's status in. The
     * shutdown phase hands it to the app/shutdown listeners, which may add their own fields.
     * Dj_App_Request::getInstance()->getResult();
     * @return Dj_App_Result
     */
    public function getResult()
    {
        if (is_null($this->response_res_obj)) {
            $this->response_res_obj = new Dj_App_Result();
            $this->response_res_obj->status(true);
        }

        $response_res_obj = $this->response_res_obj;

        return $response_res_obj;
    }

    /**
     * Outputs all headers to the browser
     *
     * @return void
     */
    public function outputHeaders()
    {
        if (headers_sent()) {
            return;
        }

        $response_code = $this->getResponseCode();

        if ($response_code > 0) {
            http_response_code($response_code);
        }

        $headers = $this->getHeaders();
        $replace_headers = true;

        foreach ($headers as $name => $value) {
            header("$name: $value", $replace_headers);
        }

        $this->clearHeaders(); // just in case
        $this->sendCORS();
    }

    /**
     * Sets content to be output later
     *
     * @param string $content Content to set
     * @return void
     */
    public function setContent($content = '')
    {
        $this->content = $content;
    }

    /**
     * Gets stored content
     *
     * @return string Content
     */
    public function getContent()
    {
        $content = empty($this->content) ? '' : $this->content;
        return $content;
    }

    /**
     * Clears stored content
     *
     * @return void
     */
    public function clearContent()
    {
        $this->content = '';
    }

    /**
     * Resets the one-shot output guard so a test can render output again.
     * @return void
     */
    public function resetContentOutput()
    {
        $this->content_output = false;
    }

    /**
     * Outputs headers and then content, once per request: a later call prints nothing.
     * Ensures headers are sent before content regardless of when plugins set them
     *
     * @param string $content Content to output (uses stored content if not provided)
     * @return void
     */
    public function outputContent($content = '')
    {
        if ($this->content_output) {
            return;
        }

        $this->content_output = true;

        Dj_App_Hooks::doAction('app.page.output_http_headers');

        if (empty($content)) {
            $content = $this->getContent();
        }

        echo $content;
    }

    /**
     * Gets the site host from site URL. Removes protocol, port and trailing slashes.
     * @return string Clean site host
     */
    public function getSiteHost($site_url = '')
    {
        static $site_host = null;

        if (!is_null($site_host)) {
            return $site_host;
        }

        $site_url = empty($site_url) ? $this->getSiteUrl() : $site_url;

        if (empty($site_url)) {
            return '';
        }

        $site_host = parse_url($site_url, PHP_URL_HOST);

        if (empty($site_host)) {
            return '';
        }

        return $site_host;
    }

    /**
     * @return array
     */
    public function getDefaultHeaders()
    {
        return $this->default_headers;
    }

    /**
     * @param array $default_headers
     */
    public function setDefaultHeaders($default_headers)
    {
        $this->default_headers = $default_headers;
    }

}

/**
 * Exception class for Request-related errors
 */
class Dj_App_Request_Exception extends Dj_App_Exception {}
