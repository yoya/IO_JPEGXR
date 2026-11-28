<?php
/*
 * generates the synthetic test data in this directory
 * (JPEG XR container, ITU-T T.832 Annex A: "II" 0xBC 0x01, IFD of TIFF form)
 * usage: php tests/data/make.php
 *   every run writes the same bytes. No library code is used.
 *   tests/run.php includes this file and compares makeFiles() with the files.
 *
 * the image bitstream is a dummy: "WMPHOTO\0" and filler bytes.
 */

$dir = dirname(__FILE__);

// PixelFormat GUIDs 6FDDC324-4E03-4BFE-B185-3D77768DC9xx (as bytes, Data1-3 little endian)
function pixelFormat($last) {
    return pack('VvvC*', 0x6FDDC324, 0x4E03, 0x4BFE, 0xB1, 0x85, 0x3D, 0x77, 0x76, 0x8D, 0xC9, $last);
}

function bitstream($size, $seed) {
    $out = "WMPHOTO\0";
    for ($i = strlen($out) ; $i < $size ; $i++) {
        $out .= chr(($seed + $i * 13) & 0xff);
    }
    return $out;
}

/*
 * $tags: [[tag, type, value bytes or ['data', bytes]], ...] in tag order (count from the bytes)
 * $valuesFirst: false: IFD at 8, then its out-of-line values, then the image data
 *               true: out-of-line values at 8, then the IFD, then the image data
 * values and data are word aligned
 */
function makeJXR($tags, $valuesFirst) {
    $unit = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 7 => 1, 11 => 4, 12 => 8];
    $ifdSize = 2 + 12 * count($tags) + 4;
    $align = function ($n) { return $n + $n % 2; };
    $offset = $valuesFirst ? 8 : 8 + $ifdSize;
    $valueOffsets = [];
    foreach ($tags as $k => $tag) {
        if (is_string($tag[2]) && strlen($tag[2]) > 4) {
            $offset = $align($offset);
            $valueOffsets[$k] = $offset;
            $offset += strlen($tag[2]);
        }
    }
    $offset = $align($offset);
    $ifdOffset = $valuesFirst ? $offset : 8;
    if ($valuesFirst) {
        $offset += $ifdSize;
    }
    $dataOffsets = [];
    foreach ($tags as $k => $tag) {
        if (is_array($tag[2])) {
            $offset = $align($offset);
            $dataOffsets[$k] = $offset;
            $offset += strlen($tag[2][1]);
        }
    }
    $ifd = pack('v', count($tags));
    $values = '';
    foreach ($tags as $k => $tag) {
        list($tagNo, $type, $bytes) = $tag;
        if (is_array($bytes)) {
            $bytes = pack('V', $dataOffsets[$k]);
        }
        $ifd .= pack('vvV', $tagNo, $type, strlen($bytes) / $unit[$type]);
        if (isset($valueOffsets[$k])) {
            $ifd .= pack('V', $valueOffsets[$k]);
            $values .= str_repeat("\0", $valueOffsets[$k] - ($valuesFirst ? 8 : 8 + $ifdSize) - strlen($values)).$bytes;
        } else {
            $ifd .= str_pad($bytes, 4, "\0");
        }
    }
    $ifd .= pack('V', 0);
    $out = "II".pack('v', 0x01BC).pack('V', $ifdOffset);
    $out .= $valuesFirst ? $values : $ifd.$values;
    $out = str_pad($out, $ifdOffset + ($valuesFirst ? 0 : $ifdSize + strlen($values)), "\0");
    if ($valuesFirst) {
        $out .= $ifd;
    }
    foreach ($tags as $k => $tag) {
        if (is_array($tag[2])) {
            $out = str_pad($out, $dataOffsets[$k], "\0").$tag[2][1];
        }
    }
    if (strlen($out) !== $offset) {
        throw new Exception("layout error");
    }
    return $out;
}

function makeFiles() {
    $image = bitstream(33, 1); // odd size
    $rgb = [[0xBC01, 1, pixelFormat(0x0C)],       // PixelFormat: 24bppBGR
            [0xBC02, 4, pack('V', 0)],            // Transformation: none
            [0xBC80, 4, pack('V', 640)],          // ImageWidth
            [0xBC81, 4, pack('V', 480)],          // ImageHeight
            [0xBC82, 11, pack('g', 96.0)],        // WidthResolution
            [0xBC83, 11, pack('g', 72.5)],        // HeightResolution
            [0xBCC0, 4, ['data', $image]],        // ImageOffset
            [0xBCC1, 4, pack('V', strlen($image))]]; // ImageByteCount
    $files = [];
    $files['rgb.jxr'] = makeJXR($rgb, false);
    // values before the IFD, as encoders write
    $files['rgb-values-first.jxr'] = makeJXR($rgb, true);
    // with an alpha plane, ICC profile and XMP metadata
    $alpha = bitstream(20, 2);
    $files['alpha.jxr'] = makeJXR([
        [0x02BC, 1, "<x:xmpmeta/>"],                // XMP (BYTE)
        [0x8773, 7, "dummy icc profile"],           // ICC profile (UNDEFINED, 17)
        [0xBC01, 1, pixelFormat(0x0F)],             // PixelFormat: 32bppBGRA
        [0xBC80, 4, pack('V', 1)],
        [0xBC81, 4, pack('V', 2)],
        [0xBCC0, 4, ['data', bitstream(40, 3)]],
        [0xBCC1, 4, pack('V', 40)],
        [0xBCC2, 4, ['data', $alpha]],              // AlphaOffset
        [0xBCC3, 4, pack('V', strlen($alpha))],     // AlphaByteCount
        [0xBCC4, 1, "\1"],                          // ImageBandPresence
        [0xBCC5, 1, "\0"]], false);                 // AlphaBandPresence
    // truncated in the IFD entries
    $files['truncated.jxr'] = substr($files['rgb.jxr'], 0, 8 + 2 + 12 * 2 + 7);
    return $files;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    foreach (makeFiles() as $name => $data) {
        file_put_contents("$dir/$name", $data);
    }
}
