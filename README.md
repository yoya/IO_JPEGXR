IO_JPEGXR
=======

English version: [README.en.md](README.en.md)

JPEG XR (拡張子 .jxr / .wdp) の TIFF ベースのコンテナ構造 (IFD とタグ) を扱う PHP ライブラリです。
`IO_JPEGXR` は IO_TIFF の `IO_TIFF` をそのまま継承したクラスで、解釈とダンプは IO_TIFF が行います。画像データ (符号化されたビットストリーム) の中身は解釈しません。
IO_Bit と IO_TIFF が必要です。
利用に制限はかけません。コピーも改変もご自由にどうぞ。MIT ライセンスにしました。
自分の環境だと動かないとか、機能が欲しいとかいった要望があれば連絡下さい。

# License

MIT License

# Install

```
% composer require yoya/io_jpegxr
```

まだリリースしておらず、Packagist にも登録していないので、それまでは git clone して使います。
JPEG XR を読むには、JPEG XR のバージョン番号 (0x01BC) を受け付ける IO_TIFF が要ります (「既知の制限」を参照)。

サンプルは、Composer で入れたプロジェクトのトップで動かして下さい (カレントディレクトリの `vendor/autoload.php` を読みます)。

# Usage

- jpegxrdump.php (IFD とタグのダンプ。`-h` で 16 進ダンプ付き)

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

  - 0xBC01 が PixelFormat (GUID)、0xBC80 / 0xBC81 が幅 / 高さ、0xBCC0 / 0xBCC1 が画像データのオフセット / バイト数です。タグ名は出ません。
  - 読めないデータのときは、メッセージを STDERR に出して終了コード 1 で終わります。

- PHP から使う例

```php
<?php
require 'vendor/autoload.php';

$jxr = new IO_JPEGXR();
$jxr->parse(file_get_contents('input.jxr'));
printf("version:0x%04X IFDs:%s\n", $jxr->tiffVersion, implode(',', array_keys($jxr->IFDs)));
$jxr->dump();
```

`parse` の結果 (`byteOrder`, `tiffVersion`, `IFDs`) や `dump` のオプションは IO_TIFF の README を見て下さい。

# 設計概要

| クラス | 役割 |
|---|---|
| `IO_JPEGXR` | `IO_TIFF` を継承しただけのクラス (追加のメソッドは無い) |
| `IO_TIFF` (別パッケージ) | ヘッダ (バイト順、バージョン番号) と IFD・タグの parse / dump |
| `IO_Bit` (別パッケージ) | バイト・ビット単位の読み込み |

- JPEG XR のファイルは TIFF と同じ形で、ヘッダの `II` の後のバージョン番号が 0x002A でなく 0x01BC です。
- 処理はすべて IO_TIFF のものなので、`IO_JPEGXR` でも TIFF・Exif・JPEG (APP1 の Exif) を読めます。

# 既知の制限

- 公開済みの IO_TIFF (1.1.1 まで) はバージョン番号 0x01BC を受け付けず、JPEG XR の `parse` は `Unknown TIFF version:0x1bc` の Exception で止まります。0x01BC を受け付ける IO_TIFF が要ります。
- JPEG XR のタグ (0xBC01 など) の名前や値の意味は解釈しません。
- 画像データ (ビットストリーム) は解釈しません。
- jpegxrdump.php の `-D` と `-S` は受け付けますが、何もしません。

# Test

```
% php -d include_path=.:../IO_Bit:../IO_TIFF tests/run.php
```

IO_TIFF と IO_Bit は `vendor/` (composer install した場合) か include_path から読みます。

# Reference

- https://www.itu.int/rec/T-REC-T.832
- http://pwiki.awm.jp/~yoya/?JPEG_XR
- https://github.com/yoya/IO_TIFF

## IO_Bit の利用箇所

`IO_JPEGXR` は `IO_TIFF` を継承します。バイナリの読み取りは親クラスが担当します。手動配置では `IO_TIFF` とこの README で案内する `IO_Bit` を PHP の `include_path` から読み込めるようにします。
Composer を使わずに実行する場合は、各ライブラリを置いたディレクトリを PHP の `include_path` に含めてください。

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)
