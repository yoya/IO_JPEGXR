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
// killed after $timeout seconds (status -1)
function runPHP($args, $stdin = '', $timeout = 60) {
    global $root;
    $cmd = array(PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'error_reporting='.E_ALL,
                 '-d', 'include_path='.get_include_path());
    $cmd = implode(' ', array_map('escapeshellarg', array_merge($cmd, $args)));
    $proc = proc_open($cmd, array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes, $root);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = $stderr = '';
    $start = microtime(true);
    while (true) {
        $stdout .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);
        $procStatus = proc_get_status($proc);
        if (! $procStatus['running']) {
            $stdout .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);
            $status = $procStatus['exitcode'];
            break;
        }
        if (microtime(true) - $start > $timeout) {
            proc_terminate($proc, 9);
            $stderr .= "timeout";
            $status = -1;
            break;
        }
        usleep(10000);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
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

/*
 * synthetic test data (tests/data, made by tests/data/make.php)
 */
require_once 'IO/JPEGXR.php';

function checkThrows($name, $pattern, $func) {
    try {
        $func();
        check($name, "exception matching $pattern", 'no exception');
    } catch (Exception $e) {
        check($name, 1, preg_match($pattern, $e->getMessage()));
    }
}

function parseJXR($data) {
    $jxr = new IO_JPEGXR();
    $jxr->parse($data);
    return $jxr;
}

// [type, count, data] of every tag (no offsets)
function tagList($jxr) {
    $list = array();
    foreach ($jxr->IFDs['0th']->tagTable as $tagNo => $tag) {
        $list[$tagNo] = in_array($tagNo, array(0xBCC0, 0xBCC2), true) ? 'offset' : array($tag->type, $tag->count, $tag->data);
    }
    return $list;
}

function dumpJXR($jxr, $opts) {
    ob_start();
    try {
        $jxr->dump($opts);
        $err = null;
    } catch (Throwable $e) {
        $err = get_class($e).': '.$e->getMessage();
    }
    return array(ob_get_clean(), $err);
}

$dataDir = dirname(__FILE__).'/data';
require_once $dataDir.'/make.php';
$madeFiles = makeFiles();
foreach ($madeFiles as $name => $bytes) {
    check("data $name is made by make.php", md5($bytes), md5_file("$dataDir/$name"));
}
$names = array_keys($madeFiles);
sort($names);
check("data files", $names, array_values(array_diff(array_map('basename', glob("$dataDir/*")), array('make.php'))));

// parse: header, tags and image data (T.832 Annex A)
$guid24bppBGR = "\x24\xC3\xDD\x6F\x03\x4E\xFE\x4B\xB1\x85\x3D\x77\x76\x8D\xC9\x0C";
$rgbTags = array(0xBC01 => array(1, 16, array_values(unpack('C*', $guid24bppBGR))),
                 0xBC02 => array(4, 1, array(0)),
                 0xBC80 => array(4, 1, array(640)),
                 0xBC81 => array(4, 1, array(480)),
                 0xBC82 => array(11, 1, array(96.0)),
                 0xBC83 => array(11, 1, array(72.5)),
                 0xBCC0 => 'offset',
                 0xBCC1 => array(4, 1, array(33)));
foreach (array('rgb.jxr', 'rgb-values-first.jxr') as $file) {
    $data = file_get_contents("$dataDir/$file");
    $jxr = parseJXR($data);
    check("$file header", array(2, 0x01BC, array('0th')), array($jxr->byteOrder, $jxr->tiffVersion, array_keys($jxr->IFDs)));
    check("$file tags", $rgbTags, tagList($jxr));
    $t = $jxr->IFDs['0th']->tagTable;
    check("$file image data", bitstream(33, 1), substr($data, $t[0xBCC0]->data[0], $t[0xBCC1]->data[0]));
    check("$file image data starts WMPHOTO", "WMPHOTO\0", substr($data, $t[0xBCC0]->data[0], 8));
    check("$file tiffData", md5($data), md5($jxr->tiffData));
}
$jxr = parseJXR(file_get_contents("$dataDir/rgb.jxr"));
check("rgb.jxr layout", array(8, 2 + 12 * 8, 8 + 2 + 12 * 8 + 4, 16),
      array($jxr->IFDs['0th']->baseOffset, $jxr->IFDs['0th']->baseSize, $jxr->IFDs['0th']->extendOffset, $jxr->IFDs['0th']->extendSize));
$jxr = parseJXR(file_get_contents("$dataDir/rgb-values-first.jxr"));
check("rgb-values-first.jxr layout", array(24, 8, 16),
      array($jxr->IFDs['0th']->baseOffset, $jxr->IFDs['0th']->extendOffset, $jxr->IFDs['0th']->extendSize));

$data = file_get_contents("$dataDir/alpha.jxr");
$jxr = parseJXR($data);
$t = $jxr->IFDs['0th']->tagTable;
check("alpha.jxr tags", array(0x02BC => array(1, 12, array_values(unpack('C*', "<x:xmpmeta/>"))),
                              0x8773 => array(7, 17, "dummy icc profile"),
                              0xBC01 => array(1, 16, array_values(unpack('C*', substr($guid24bppBGR, 0, 15)."\x0F"))),
                              0xBC80 => array(4, 1, array(1)),
                              0xBC81 => array(4, 1, array(2)),
                              0xBCC0 => 'offset',
                              0xBCC1 => array(4, 1, array(40)),
                              0xBCC2 => 'offset',
                              0xBCC3 => array(4, 1, array(20)),
                              0xBCC4 => array(1, 1, array(1)),
                              0xBCC5 => array(1, 1, array(0))), tagList($jxr));
check("alpha.jxr image and alpha data", array(bitstream(40, 3), bitstream(20, 2)),
      array(substr($data, $t[0xBCC0]->data[0], 40), substr($data, $t[0xBCC2]->data[0], 20)));

// build(): the same bytes for the files in build()'s layout,
// values-first is written as rgb.jxr (IFD first, then values and image data)
foreach (array('rgb.jxr', 'alpha.jxr') as $file) {
    $data = file_get_contents("$dataDir/$file");
    check("$file build identical", md5($data), md5(parseJXR($data)->build()));
}
check("rgb-values-first.jxr build", md5_file("$dataDir/rgb.jxr"),
      md5(parseJXR(file_get_contents("$dataDir/rgb-values-first.jxr"))->build()));

// edit
$jxr = parseJXR(file_get_contents("$dataDir/alpha.jxr"));
$jxr->IFDs['0th']->tagTable[0xBC80]->data = array(1024);
unset($jxr->IFDs['0th']->tagTable[0x8773]);
$jxr->IFDs['0th']->tagTable[0x02BC]->data = array_values(unpack('C*', "<xmp/>"));
$out = $jxr->build();
$jxr2 = parseJXR($out);
$t = $jxr2->IFDs['0th']->tagTable;
check("edit", array(0x01BC, array(1024), false, array(1, 6), bitstream(40, 3), bitstream(20, 2)),
      array($jxr2->tiffVersion, $t[0xBC80]->data, isset($t[0x8773]), array($t[0x02BC]->type, $t[0x02BC]->count),
            substr($out, $t[0xBCC0]->data[0], 40), substr($out, $t[0xBCC2]->data[0], 20)));

// dump(): no warnings / notices
$warnings = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$warnings) {
    $warnings []= "$errstr ($errfile:$errline)";
    return true;
});
$dumps = array();
foreach (array('rgb.jxr', 'rgb-values-first.jxr', 'alpha.jxr') as $file) {
    foreach (array(array(), array('name' => true), array('hexdump' => true)) as $opts) {
        list($out, $err) = dumpJXR(parseJXR(file_get_contents("$dataDir/$file")), $opts);
        $dumps[$file][json_encode($opts)] = $out;
        check("$file dump ".json_encode($opts), array(null, 0, 1),
              array($err, strpos($out, "ByteOrder:II(LittleEndian)\nTIFFVersion:0x01BC\n"), substr_count($out, "\nIFD:0th\n")));
    }
}
restore_error_handler();
check("dump no warnings", array(), $warnings);
foreach (array("0xBC01: Type:BYTE Count:16 Offset:110 Data: [0]36 [1]195 [2]221 [3]111 [4]3 [5]78 [6]254 [7]75 [8]177 [9]133 [10]61 [11]119 [12]118 [13]141 [14]201 [15]12\n",
               "0xBC80: Type:LONG Count:1 Data: [0]640\n",
               "0xBC82: Type:FLOAT Count:1 Data: [0]96\n",
               "0xBC83: Type:FLOAT Count:1 Data: [0]72.5\n",
               "0xBCC1: Type:LONG Count:1 Data: [0]33\n") as $line) {
    check("rgb.jxr dump has ".json_encode($line), 1, substr_count($dumps['rgb.jxr']['[]'], $line));
}
check("alpha.jxr dump", array(1, 1), array(substr_count($dumps['alpha.jxr']['[]'], "0x8773: Type:UNDEFINED Count:17 Offset:158 Data:dummy icc profile\n"),
                                         substr_count($dumps['alpha.jxr']['[]'], "0xBCC3: Type:LONG Count:1 Data: [0]20\n")));
check("hexdump of the image data", 1, preg_match('/\(useless scape\)\n(.*\n)*0x00000070 .* 57 4d +.*WM\n/', $dumps['rgb.jxr']['{"hexdump":true}']));

// sample/jpegxrdump.php
foreach (array('rgb.jxr', 'rgb-values-first.jxr', 'alpha.jxr') as $file) {
    foreach (array(array(), array('-h'), array('-D', '-S')) as $args) {
        list($status, $stdout, $stderr) = runPHP(array_merge(array($root.'/sample/jpegxrdump.php', '-f', "$dataDir/$file"), $args));
        $expect = $dumps[$file][$args === array('-h') ? '{"hexdump":true}' : '[]'];
        check("jpegxrdump $file ".implode(' ', $args), array(0, '', $expect), array($status, $stderr, $stdout));
    }
}
list($status, $stdout, $stderr) = runPHP(array($root.'/sample/jpegxrdump.php', '-f', "$dataDir/truncated.jxr"));
check("jpegxrdump truncated.jxr", array(1, ''), array($status, $stdout));
check("jpegxrdump truncated.jxr message", 1, preg_match('/^getData: 41 < 110 \+ 16\n$/', $stderr));

// broken input
checkThrows("truncated.jxr", '/^getData: 41 < 110 \+ 16$/', function () use ($dataDir) {
    parseJXR(file_get_contents("$dataDir/truncated.jxr"));
});
$data = file_get_contents("$dataDir/rgb.jxr");
checkThrows("version 0x01BD", '/^Unknown TIFF version:0x1bd$/', function () use ($data) { parseJXR(substr_replace($data, "\xBD", 2, 1)); });
checkThrows("empty", '/^Unknown head 6 byte/', function () { parseJXR(''); });
checkThrows("IFD offset beyond the end", '/./', function () use ($data) { parseJXR(substr_replace($data, pack('V', 1000), 4, 4)); });
check("image data beyond the end: build", 'build: 0xBCC0 in IFD:0th refers beyond the end of data (offset:126 length:33)',
      call_user_func(function () use ($data) {
          try {
              parseJXR(substr($data, 0, -1))->build();
          } catch (Exception $e) {
              return $e->getMessage();
          }
          return null;
      }));

// every truncation of the files: an exception or a result, no warnings, no hang
$code = <<<'CODE'
require_once 'IO/JPEGXR.php';
set_error_handler(function ($no, $str, $file, $line) { fwrite(STDERR, "WARNING: $str ($file:$line)\n"); return true; });
$data = file_get_contents($argv[1]);
$lastThrow = -1;
for ($len = 0 ; $len < strlen($data) ; $len++) {
    $jxr = new IO_JPEGXR();
    try {
        $jxr->parse(substr($data, 0, $len));
    } catch (Exception $e) {
        $lastThrow = $len;
        continue;
    }
    ob_start();
    $jxr->dump(array('hexdump' => true));
    ob_end_clean();
    try {
        $jxr->build();
    } catch (Exception $e) {
    }
}
echo "lastThrow:$lastThrow\n";
CODE;
foreach (array('rgb.jxr', 'rgb-values-first.jxr', 'alpha.jxr') as $file) {
    list($status, $stdout, $stderr) = runPHP(array('-r', $code, "$dataDir/$file"));
    check("$file truncations", array(0, '', 0), array($status, $stderr, substr_count($stdout, "WARNING")));
    // the IFD and its values are needed
    $jxr = parseJXR(file_get_contents("$dataDir/$file"));
    $ifd = $jxr->IFDs['0th'];
    $end = max($ifd->baseOffset + $ifd->baseSize + 4, $ifd->extendOffset + $ifd->extendSize);
    check("$file truncations before the end of the IFD throw", true,
          preg_match('/lastThrow:(-?\d+)/', $stdout, $m) && ($end - 1 <= (int) $m[1]));
}

echo "passed: $passed, failed: $failed".PHP_EOL;
exit($failed ? 1 : 0);
