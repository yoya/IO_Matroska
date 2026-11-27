IO_Matroska
===========

Japanese version: [README.md](README.md)

A PHP library for interpreting and editing Matroska (mkv) and WebM files. It requires IO_Bit.
It reads the EBML element tree, dumps it, changes or deletes element values, and builds the file again.
When building, it updates the SeekHead, Cues and Cluster positions and the CRC-32 elements to the new layout.
It also summarizes the tracks, interprets block lacing (Xiph, EBML, fixed-size), and extracts VP8/VP9/AV1 tracks to IVF.
Not limited in use, free to copy and modify under the MIT license.

# License

MIT License

# Install

```
% composer require yoya/io_matroska
```

64-bit PHP is required.

# Usage

The examples below use the files in `test/`.

- matroskainfo.php (summary: codec, resolution, sampling frequency and block count of each track, chapters, attachments, tags)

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

- matroskadump.php (dump of the element tree. `-h` adds a hex dump of binary elements, `-v` shows the offset and size of every element)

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

- matroskaedit.php (set values with `-s` and delete elements with `-d`. A missing element is created)

```
% php vendor/yoya/io_matroska/sample/matroskaedit.php -f vp9-flac.mkv -s Segment/Info/Title=Sample -d Segment/Tags > out.mkv
```

- matroskaextract.php (extract a track with `-t`; VP8, VP9 and AV1 are written in IVF. Extract an attached file with `-a`)

```
% php vendor/yoya/io_matroska/sample/matroskaextract.php -f vp8-opus.webm -t 1 > out.ivf
% php vendor/yoya/io_matroska/sample/matroskaextract.php -f vp9-flac.mkv -a note.txt
attached text
```

- matroskarebuild.php (parse and build. Without edits, the output is byte-identical to the input)

```
% php vendor/yoya/io_matroska/sample/matroskarebuild.php vp8-opus.webm > out.webm
```

- Usage from PHP (change the title and list the tracks)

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

# Design

| Class | Role |
|---|---|
| `IO_Matroska` | The whole file. parse / build / dump of the element tree (`elements`), search by path, summary (`getInfo()`), blocks and frames |
| `IO_Matroska_Element` | One element. It has the ID, name and type, and a value (`value`) or child elements (`children`) |
| `IO_Matroska_Schema` | Element definitions (ID, name, type, parent) of RFC 8794 (EBML) and RFC 9559 (Matroska) |
| `IO_Matroska_Bit` | IO_Bit plus EBML variable-size integers (VINT), element IDs, data sizes and number encoding |
| `IO_Bit` (separate package) | Byte and bit level reading and writing |

- Elements can be searched with `find()` / `findAll()` by path (names joined with `/`, such as `Segment/Info/Title`).
- Values are PHP values by type: uint is int (a decimal string over PHP_INT_MAX), float is float, date is an int of nanoseconds since 2001-01-01, string/utf8 is a string without trailing NULs, and binary is a byte string. Elements not in the definitions are kept as `Unknown` binary.
- An element of unknown size ends where an element that can not be its child appears (Segment and Cluster of live WebM). build also writes it with unknown size.
- A truncated file is read as far as possible, and recorded in `warnings`.
- build writes the original bytes of elements whose value is unchanged, and keeps the original length of the data size (VINT bytes) when it fits. Then:
  - It updates SeekPosition in SeekHead, CueClusterPosition in Cues and Position in Cluster to the new layout (`fixup`, enabled by default). A Seek pointing to a deleted element is removed.
  - It recalculates the CRC-32 of master elements that begin with a CRC-32 (`crc`, enabled by default).
- The header of SimpleBlock / Block (track number, timecode, flags, lacing) is interpreted into `block`. `getFrames()` returns the frames with the lacing resolved.

# Known limitations

- The whole file is read into memory.
- CueRelativePosition, CueBlockNumber and PrevSize are not updated when the contents (blocks) of a Cluster change.
- `block` is for display. To change a block, rewrite `value` (the byte string).
- ContentEncodings (header stripping, compression, encryption) are not decoded. `matroskaextract.php` does not extract such tracks.
- Tracks that `matroskaextract.php` does not write in IVF (audio and others) are the frames simply concatenated (Opus or Vorbis can not be played as is).
- Element IDs up to 4 bytes and data sizes up to 8 bytes are read (the defaults of EBMLMaxIDLength and EBMLMaxSizeLength).

# Test

```
% php -d include_path=.:../IO_Bit tests/run.php
```

IO_Bit is loaded from `vendor/` (after composer install) or include_path.
It also checks that the files in `test/` are byte-identical after parse → build.

# Reference

- RFC 8794 Extensible Binary Meta Language
  - https://www.rfc-editor.org/rfc/rfc8794
- RFC 9559 Matroska Media Container Format Specification
  - https://www.rfc-editor.org/rfc/rfc9559
- WebM Container Guidelines
  - https://www.webmproject.org/docs/container/

## How IO_Bit is used

`IO_Matroska_Bit` extends `IO_Bit` and reads VINTs byte by byte with `getUI8()`.
The timecode of a block is read with `getSI16BE()`.

[IO_Bit Wiki](https://github.com/yoya/IO_Bit/wiki)
