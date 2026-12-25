<?php

// Loads the core from the dir given as the first argument and prints the site's address for one
// request, whose headers come in as env vars. The address is worked out once per process, so each
// request needs a process of its own.
$djebel_dir = $argv[1];

require $djebel_dir . '/index.php';

// The CLI puts this script's own location here, which would become part of the address
$_SERVER['SCRIPT_NAME'] = '/index.php';

$req_obj = Dj_App_Request::getInstance();
$site_url = $req_obj->getSiteUrl();

echo $site_url;
