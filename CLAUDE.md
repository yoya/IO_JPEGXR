# IO_JPEGXR

JPEG XR の TIFF ベースのコンテナ構造 (IFD とタグ) を読む PHP ライブラリ (IO_TIFF を継承、IO_Bit にも依存)。本体は [IO/JPEGXR.php](IO/JPEGXR.php) だが中身は空で、処理はすべて IO_TIFF にある。サンプルは [sample/jpegxrdump.php](sample/jpegxrdump.php)。

# 互換性

`../IO_*` の中に IO_JPEGXR を使うライブラリは無い (composer.json と require を grep して確認)。利用者は sample/ と外部の人。
一方、IO_JPEGXR の挙動はほぼ IO_TIFF で決まる。不具合の多くは IO_TIFF 側で直すことになるので、その場合は IO_TIFF の CLAUDE.md に従う。

- JPEG XR を読むには、ヘッダのバージョン番号 0x01BC を受け付ける IO_TIFF が要る。IO_TIFF は 1.2.0 から受け付ける (1.1.1 までは受け付けない)。
- 既存の挙動を変える修正は、依存側 (`../IO_*`) と sample/ での使われ方を grep で確かめてから行う。
- 明らかなバグ修正以外で挙動が変わるもの (サンプルの出力形式、オプション、エラー時の動きなど) は、メジャーバージョンを上げて扱う。

# テスト

`php -d include_path=.:../IO_Bit:../IO_TIFF tests/run.php` で回帰テストを実行する (IO_TIFF と IO_Bit は vendor/ か include_path から読む。失敗すると終了コード 1)。
テストの入力は tests/run.php の中で作る。リポジトリ直下にある追跡していない画像などは持ち主のものなので、テストにもコミットにも使わない。
バグを直したら、ここにテストを足す。

# リリース作業

バージョン番号は指示されたものを使う。進め方は過去のリリースの形に倣い、迷う点や手順に無い気づきがあれば報告する。

1. 変更の把握
   - 手元が公開済みの状態と揃っていて、リリースに含めない変更が混じっていないことを確かめる。
   - 前回のタグから何が変わったかを、コミットの本文まで読んで把握する。
2. 動作の確認
   - `tests/run.php` が通ることを確かめる。挙動を変えた箇所があれば、sample/ のツールで壊れないことも確かめる。
   - composer.json の `yoya/io_tiff` の制約で選ばれる IO_TIFF が、JPEG XR (0x01BC) を受け付けることを確かめる。
3. README の更新
   - README.md と README.en.md が、今回の変更を含めた現状を表しているか見直し、必要なら直す。両者の内容は揃える。
   - 直す必要が無ければ、そう判断したことを報告する。
   - 直したものは、バージョン番号の変更とは別のコミットにする。
4. バージョン番号の更新
   - [IO/JPEGXR.php](IO/JPEGXR.php) 冒頭の `IO_JPEGXR class -- vX.Y` を新しい番号にし、それだけのコミットにする。
   - メッセージは `vX.Y => vA.B` の形にする (桁数は新しい番号に合わせる)。
5. タグ
   - まだタグは無い。`1.0.0` のように v なし、3 桁でタグを打ち、ブランチと一緒に公開する。最初のリリースの番号は指示に従う。
6. GitHub リリース
   - これまで GitHub リリースは作っていない。作るよう指示されたら、タイトルは変更の要約にし、利用者が読んで分かる言葉で書く。
7. Wiki
   - Wiki は別リポジトリ (`git@github.com:yoya/IO_JPEGXR.wiki.git`)。
   - 今回の変更で古くなった記述が無いか見て、あれば直す。README と食い違わないようにする。
8. 反映の確認
   - Packagist (`yoya/io_jpegxr`) に新しい版が反映されていることを確かめる (まだ Packagist に登録していない。リリースを作ったなら、最新版として見えていることも)。

## 依存の順序

- Packagist には io_bit → io_tiff → io_jpegxr の順に出す。io_jpegxr は、0x01BC を受け付ける io_tiff が Packagist に出てから出す。
- 今は `"yoya/io_bit": "^4.0"`, `"yoya/io_tiff": "^1.2"`。io_tiff のメジャーバージョンが上がったら、制約がそれを許すように直す。

公開する文書 (コミットメッセージ、リリースノート、README、Wiki) には、`./tmp/` 由来のファイル名や中身を入れない。
