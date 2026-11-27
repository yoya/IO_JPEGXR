IO_JPEGXR
=======

JPEG XR の TIFF ベースのコンテナ構造を扱う PHP ライブラリです。

# Usage

```
% php sample/jpegxrdump.php -f input.jxr

## IO_Bit の利用箇所

`IO_JPEGXR` は `IO_TIFF` を継承します。バイナリの読み取りは親クラスが担当します。手動配置では `IO_TIFF` とこの README で案内する `IO_Bit` を PHP の `include_path` から読み込めるようにします。
Composer を使わずに実行する場合は、各ライブラリを置いたディレクトリを PHP の `include_path` に含めてください。

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)
