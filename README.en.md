IO_JPEGXR
=======

A PHP library for the TIFF-based container structure (IFDs and tags) of JPEG XR (extension .jxr / .wdp).
`IO_JPEGXR` is a plain subclass of `IO_TIFF` from IO_TIFF; IO_TIFF does the parsing and dumping. The image data (the coded bitstream) is not interpreted.
It requires IO_Bit and IO_TIFF.
Not limited in use, free to copy and modify by MIT license.
Please contact me if it doesn't work in your environment or you want new features.

# License

MIT License

# Install

```
% composer require yoya/io_jpegxr
```

It has not been released or registered on Packagist yet. Until then, use it from a git clone.
Reading JPEG XR needs an IO_TIFF that accepts the JPEG XR version number (0x01BC) (see "Known limitations").

Run the sample at the top of the project where you installed it with Composer (it loads `vendor/autoload.php` in the current directory).

# Usage

- jpegxrdump.php (dump of IFDs and tags. `-h` with a hex dump)

```
% php vendor/yoya/io_jpegxr/sample/jpegxrdump.php -f input.jxr
ByteOrder:II(LittleEndian)
TIFFVersion:0x01BC
IFD:0th
    BaseOffset:24 BaseSize:62
    ExtendOffset:8 ExtendSize:16
    TagTable:(count=5)
        0xBC01: Type:BYTE Count:16 Offset:8 Data: [0]36 [1]195 [2]221 [3]111 [4]3 [5]78 [6]254 [7]75 [8]177 [9]133 [10]61 [11]119 [12]118 [13]141 [14]201 [15]12
        0xBC80: Type:LONG Count:1 Data: [0]640
        0xBC81: Type:LONG Count:1 Data: [0]480
        0xBCC0: Type:LONG Count:1 Data: [0]90
        0xBCC1: Type:LONG Count:1 Data: [0]4
```

  - 0xBC01 is PixelFormat (a GUID), 0xBC80 / 0xBC81 are width / height, 0xBCC0 / 0xBCC1 are the offset / byte count of the image data. Tag names are not printed.
  - For data it cannot read, it prints the message to STDERR and exits with status 1.

- Use from PHP

```php
<?php
require 'vendor/autoload.php';

$jxr = new IO_JPEGXR();
$jxr->parse(file_get_contents('input.jxr'));
printf("version:0x%04X IFDs:%s\n", $jxr->tiffVersion, implode(',', array_keys($jxr->IFDs)));
$jxr->dump();
```

For the result of `parse` (`byteOrder`, `tiffVersion`, `IFDs`) and the options of `dump`, see the IO_TIFF README.

# Design

| Class | Role |
|---|---|
| `IO_JPEGXR` | Plain subclass of `IO_TIFF` (no added methods) |
| `IO_TIFF` (separate package) | Header (byte order, version number) and IFD / tag parse / dump |
| `IO_Bit` (separate package) | Byte / bit level reading |

- A JPEG XR file has the same form as TIFF; the version number after `II` in the header is 0x01BC instead of 0x002A.
- All processing is IO_TIFF's, so `IO_JPEGXR` also reads TIFF, Exif and JPEG (Exif in APP1).

# Known limitations

- Released IO_TIFF (up to 1.1.1) does not accept the version number 0x01BC, and `parse` of JPEG XR stops with the Exception `Unknown TIFF version:0x1bc`. An IO_TIFF that accepts 0x01BC is needed.
- The names and meanings of JPEG XR tags (0xBC01, ...) are not interpreted.
- The image data (bitstream) is not interpreted.
- jpegxrdump.php accepts `-D` and `-S`, but they do nothing.

# Test

```
% php -d include_path=.:../IO_Bit:../IO_TIFF tests/run.php
```

IO_TIFF and IO_Bit are loaded from `vendor/` (after composer install) or include_path.

# Reference

- https://www.itu.int/rec/T-REC-T.832
- http://pwiki.awm.jp/~yoya/?JPEG_XR
- https://github.com/yoya/IO_TIFF

## Where IO_Bit is used

`IO_JPEGXR` extends `IO_TIFF`; the parent class does the binary reading. Without Composer, put the directories of IO_TIFF and IO_Bit on PHP's `include_path`.

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)
