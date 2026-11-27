<?php
/*
 * regression tests (no dependency)
 * usage: php tests/run.php
 *   IO_TIFF and IO_Bit are loaded from vendor/ (composer install) or include_path.
 */

$root = dirname(dirname(__FILE__));
if (is_readable($root.'/vendor/autoload.php')) {
    require_once $root.'/vendor/autoload.php';
}
set_include_path($root.PATH_SEPARATOR.get_include_path());

$failed = 0;
$passed = 0;

function check($name, $expect, $actual) {
    global $failed, $passed;
    if ($expect === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL: $name".PHP_EOL;
    echo "  expect: ".var_export($expect, true).PHP_EOL;
    echo "  actual: ".var_export($actual, true).PHP_EOL;
}

// run php in a child process (for warnings, exit status and STDOUT/STDERR)
function runPHP($args, $stdin = '') {
    global $root;
    $cmd = array(PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'error_reporting='.E_ALL,
                 '-d', 'include_path='.get_include_path());
    $cmd = implode(' ', array_map('escapeshellarg', array_merge($cmd, $args)));
    $proc = proc_open($cmd, array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes, $root);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($proc);
    return array($status, $stdout, $stderr);
}

// run sample/jpegxrdump.php on $data
function jpegxrdump($data, $args = array()) {
    global $root;
    $file = tempnam(sys_get_temp_dir(), 'iojpegxr');
    file_put_contents($file, $data);
    $ret = runPHP(array_merge(array($root.'/sample/jpegxrdump.php', '-f', $file), $args));
    unlink($file);
    return $ret;
}

// synthetic JPEG XR (little endian, version 0x01BC): one IFD, ImageWidth(0xBC80) LONG 16
$jxr = "II".pack('v', 0x01BC).pack('V', 8).
     pack('v', 1).pack('vvVV', 0xBC80, 4, 1, 16).pack('V', 0);

/*
 * jpegxrdump.php: parse error exits with a message, not an uncaught exception
 *   (the valid case needs an IO_TIFF that accepts the JPEG XR version 0x01BC)
 */
list($status, $stdout, $stderr) = jpegxrdump($jxr);
check('jpegxrdump: exit status', 0, $status);
check('jpegxrdump: version', true, strpos($stdout, "TIFFVersion:0x01BC") !== false);
check('jpegxrdump: tag', true, strpos($stdout, "0xBC80: Type:LONG Count:1 Data: [0]16") !== false);

list($status, $stdout, $stderr) = jpegxrdump('XXXXXXXX');
check('jpegxrdump broken: exit status', 1, $status);
check('jpegxrdump broken: message', "Unknown head 6 byte: XXXXXX\n", $stderr);

/*
 * jpegxrdump.php: usage names the script (it said jpegdump.php)
 */
list($status, $stdout, $stderr) = runPHP(array($root.'/sample/jpegxrdump.php'));
check('jpegxrdump no args: exit status', 1, $status);
check('jpegxrdump no args: usage', "Usage: php jpegxrdump.php [-h] [-D] [-S] -f <jpegxrfile>\n", $stdout);

echo "passed: $passed, failed: $failed".PHP_EOL;
exit($failed ? 1 : 0);
