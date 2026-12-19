<?php
/**
 * Waits for the start file, then appends numbered lines to a file, one write per line, so several
 * copies of this script all write at the same moment. Exit 0 when every write reported success.
 *
 * append_lines.php <bootstrap_file> <go_file> <target_file> <line_count>
 */
require $argv[1];

$go_file = $argv[2];
$target_file = $argv[3];
$line_count = (int) $argv[4];
$write_params = [ 'flags' => FILE_APPEND, ];
$pid = getmypid();
$exit_code = 0;

while (!is_file($go_file)) {
    usleep(200);
    clearstatcache(true, $go_file);
}

for ($line_num = 1; $line_num <= $line_count; $line_num++) {
    $write_res_obj = Dj_App_File_Util::write($target_file, "ред $pid $line_num\n", $write_params);

    if ($write_res_obj->isError()) {
        $exit_code = 1;
    }
}

exit($exit_code);
