IO_Matroska
===========

English version: [README.en.md](README.en.md)

Matroska (mkv) と WebM を解釈・編集する為の PHP ライブラリです。IO_Bit が必要です。
EBML の要素木を読み込み、ダンプ、要素の値の書き換えや削除をして、ファイルを作り直せます。
作り直すときは SeekHead・Cues・Cluster の位置と CRC-32 を新しい配置に合わせて直します。
トラック情報の要約、ブロックのレーシング (Xiph, EBML, 固定長) の解釈、VP8/VP9/AV1 トラックの IVF への取り出しもできます。
利用に制限はかけません。コピーも改変もご自由にどうぞ。MIT ライセンスにしました。

# License

MIT License

# Install

```
% composer require yoya/io_matroska
```

64 ビットの PHP が必要です。

# Usage

以下の例では `test/` にあるファイルを使っています。

- matroskainfo.php (要約。トラックごとのコーデック・解像度・サンプリング周波数・ブロック数、チャプター、添付ファイル、タグ)

```
% php vendor/yoya/io_matroska/sample/matroskainfo.php vp8-opus.webm
DocType: webm
DocTypeVersion: 4
Title: IO_Matroska test
MuxingApp: Lavf63.1.102
WritingApp: Lavf63.1.102
TimestampScale: 1000000
Duration: 1.008
Clusters: 1
Cues: 1
Track 1:
    TrackUID: 10285891947387113060
    TrackType: video
    CodecID: V_VP8
    Language: und
    FlagDefault: 0
    DefaultDuration: 100000000
    PixelWidth: 64
    PixelHeight: 48
    FlagInterlaced: 2
    Blocks: 10
    Frames: 10
    Bytes: 3636
Track 2:
(omit)
```

- matroskadump.php (要素木のダンプ。`-h` でバイナリ要素の 16 進ダンプ、`-v` で全要素の位置とサイズ)

```
% php vendor/yoya/io_matroska/sample/matroskadump.php -f vp8-opus.webm
EBML(0x1A45DFA3) offset:0 size:31
    EBMLVersion(0x4286): 1
    EBMLReadVersion(0x42F7): 1
    EBMLMaxIDLength(0x42F2): 4
    EBMLMaxSizeLength(0x42F3): 8
    DocType(0x4282): webm
    DocTypeVersion(0x4287): 4
    DocTypeReadVersion(0x4285): 2
Segment(0x18538067) offset:36 size:6842
    SeekHead(0x114D9B74) offset:48 size:58
        Seek(0x4DBB) offset:53 size:11
            SeekID(0x53AB): 0x1549A966 (Info)
(omit)
        SimpleBlock(0xA3): track:2 timecode:0 keyframe frame:69
        SimpleBlock(0xA3): track:1 timecode:0 keyframe frame:1109
(omit)
```

- matroskaedit.php (値の書き換え `-s` と要素の削除 `-d`。書き換える要素が無ければ作る)

```
% php vendor/yoya/io_matroska/sample/matroskaedit.php -f vp9-flac.mkv -s Segment/Info/Title=Sample -d Segment/Tags > out.mkv
```

- matroskaextract.php (トラックの取り出し `-t`。VP8, VP9, AV1 は IVF にする。添付ファイルの取り出し `-a`)

```
% php vendor/yoya/io_matroska/sample/matroskaextract.php -f vp8-opus.webm -t 1 > out.ivf
% php vendor/yoya/io_matroska/sample/matroskaextract.php -f vp9-flac.mkv -a note.txt
attached text
```

- matroskarebuild.php (parse して build。編集しなければ元と同じバイト列になる)

```
% php vendor/yoya/io_matroska/sample/matroskarebuild.php vp8-opus.webm > out.webm
```

- PHP から使う例 (タイトルの書き換えとトラックの一覧)

```php
<?php
require 'vendor/autoload.php';

$mkv = new IO_Matroska();
$mkv->parse(file_get_contents('vp9-flac.mkv'));
$mkv->find('Segment/Info')->setChildValue('Title', 'New Title');
foreach ($mkv->findAll('Segment/Tracks/TrackEntry') as $entry) {
    echo $entry->getValue('TrackNumber').': '.$entry->getValue('CodecID').PHP_EOL;
}
$mkv->remove('Segment/Attachments');
file_put_contents('out.mkv', $mkv->build());
```

```
% php title.php
1: V_VP9
2: A_FLAC
```

# 設計概要

| クラス | 役割 |
|---|---|
| `IO_Matroska` | ファイル全体。要素木 (`elements`) の parse / build / dump、パスでの検索、要約 (`getInfo()`)、ブロックとフレームの取り出し |
| `IO_Matroska_Element` | 要素 1 個。ID・名前・型と、値 (`value`) または子要素 (`children`) を持つ |
| `IO_Matroska_Schema` | 要素の定義表 (ID, 名前, 型, 親)。RFC 8794 (EBML) と RFC 9559 (Matroska) の要素 |
| `IO_Matroska_Bit` | IO_Bit に EBML の可変長整数 (VINT)・要素 ID・データサイズと、数値の符号化を足したもの |
| `IO_Bit` (別パッケージ) | バイト・ビット単位の読み書き |

- 要素はパス (`Segment/Info/Title` のように名前を `/` でつないだもの) で `find()` / `findAll()` できます。
- 値は型ごとに PHP の値にします。uint は int (PHP_INT_MAX を超えるものは 10 進の文字列)、float は float、date は 2001-01-01 からのナノ秒の int、string/utf8 は末尾の NUL を除いた文字列、binary はバイト列です。定義表に無い要素は `Unknown` の binary として残します。
- サイズ不明 (unknown size) の要素は、その要素の子になれない要素が現れたところで終わったものとして読みます (ライブ配信の WebM の Segment や Cluster)。build でもサイズ不明のまま書きます。
- 途中で切れたファイルは、読めたところまでを木にし、`warnings` に記録します。
- build は、値を変えていない要素は元のバイト列をそのまま書き、データサイズの長さ (VINT のバイト数) も収まる限り元に合わせます。その上で、
  - SeekHead の SeekPosition、Cues の CueClusterPosition、Cluster の Position を、新しい配置に合わせて直します (`fixup`、既定で有効)。削除した要素を指す Seek は消します。
  - 先頭に CRC-32 を持つマスター要素は、CRC-32 を計算し直します (`crc`、既定で有効)。
- SimpleBlock / Block はヘッダ (トラック番号・タイムコード・フラグ・レーシング) を `block` に解釈します。`getFrames()` でレーシングをほどいたフレームを取り出せます。

# 既知の制限

- ファイル全体をメモリに読み込みます。
- Cluster の中身 (ブロック) を変えたときの CueRelativePosition, CueBlockNumber, PrevSize は直しません。
- `block` は表示用です。ブロックを変えるときは `value` (バイト列) を書き換えます。
- ContentEncodings (ヘッダ除去・圧縮・暗号化) は解きません。`matroskaextract.php` はそのトラックを取り出しません。
- `matroskaextract.php` で IVF にしないトラック (音声など) は、フレームをつなげただけのデータになります (Opus や Vorbis はそのままでは再生できません)。
- 要素 ID は 4 バイトまで、データサイズは 8 バイトまで読みます (EBMLMaxIDLength, EBMLMaxSizeLength の既定値)。

# Test

```
% php -d include_path=.:../IO_Bit tests/run.php
```

IO_Bit は `vendor/` (composer install した場合) か include_path から読みます。
`test/` のファイルが parse → build で元と同じになることも確かめます。

# Reference

- RFC 8794 Extensible Binary Meta Language
  - https://www.rfc-editor.org/rfc/rfc8794
- RFC 9559 Matroska Media Container Format Specification
  - https://www.rfc-editor.org/rfc/rfc9559
- WebM Container Guidelines
  - https://www.webmproject.org/docs/container/

## IO_Bit の利用箇所

`IO_Matroska_Bit` は `IO_Bit` を継承し、VINT を `getUI8()` で 1 バイトずつ読みます。
ブロックのタイムコードは `getSI16BE()` で読みます。

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)
