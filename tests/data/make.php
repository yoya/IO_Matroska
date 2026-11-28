<?php
/*
 * generate the synthetic test data in this directory (EBML / Matroska / WebM,
 * built from RFC 8794 and RFC 9559 with pack(), not with the library)
 * usage: php tests/data/make.php
 *   every run writes the same bytes.
 */

$dir = dirname(__FILE__);

// Element ID (VINT_MARKER included): big endian bytes
function id($id) {
    $b = '';
    do {
        $b = chr($id & 0xFF).$b;
        $id >>= 8;
    } while ($id > 0);
    return $b;
}
// Element Data Size, $len bytes (shortest when null). all ones is unknown size.
function size($n, $len = null) {
    if (is_null($len)) {
        for ($len = 1; $n >= (1 << (7 * $len)) - 1; $len++);
    }
    $v = $n | (1 << (7 * $len));
    $b = '';
    for ($i = 0; $i < $len; $i++) {
        $b = chr($v & 0xFF).$b;
        $v >>= 8;
    }
    return $b;
}
function unknownSize($len) {
    return chr(0xFF >> ($len - 1)).str_repeat("\xFF", $len - 1);
}
function e($id, $data, $len = null) {
    return id($id).size(strlen($data), $len).$data;
}
function eu($id, $data, $len = 1) { // unknown size
    return id($id).unknownSize($len).$data;
}
// unsigned integer, shortest (at least 1 byte) or $len bytes
function u($v, $len = null) {
    $b = ltrim(pack('J', $v), "\0");
    if ($b === '') {
        $b = "\0";
    }
    return is_null($len) ? $b : str_pad($b, $len, "\0", STR_PAD_LEFT);
}
function crc($data) { // CRC-32 element (IEEE, little endian) as the first child
    return e(0xBF, pack('V', crc32($data))).$data;
}
// SimpleBlock / Block body: track number VINT, timecode int16, flags, [lacing]
function block($track, $timecode, $flags, $rest) {
    return size($track).pack('n', $timecode & 0xFFFF).chr($flags).$rest;
}

$files = array();

/*
 * full.mkv: every top level element, CRC-32, Void, SeekHead, Cues, chapters,
 * attachments, tags, an unknown element, three tracks and every lacing.
 */
$ebml = e(0x1A45DFA3, e(0x4286, u(1)).e(0x42F7, u(1)).e(0x42F2, u(4)).e(0x42F3, u(8))
                      .e(0x4282, 'matroska').e(0x4287, u(4)).e(0x4285, u(2)));
$info = e(0x1549A966, crc(e(0x73A4, str_repeat("\x5A", 16))      // SegmentUUID
                          .e(0x2AD7B1, u(1000000))               // TimestampScale
                          .e(0x4489, pack('G', 2000.0))          // Duration (4 byte float)
                          .e(0x4461, pack('J', 86400250000000))  // DateUTC: 2001-01-02T00:00:00.25Z
                          .e(0x7BA9, "Test Title\0\0")           // Title (zero padded)
                          .e(0x4D80, 'make.php')                 // MuxingApp
                          .e(0x5741, 'make.php writer')));       // WritingApp
$video = e(0xAE, e(0xD7, u(1)).e(0x73C5, str_repeat("\xFF", 8))   // TrackUID over PHP_INT_MAX
                .e(0x83, u(1)).e(0x9C, u(0)).e(0x22B59C, 'und').e(0x86, 'V_VP9')
                .e(0x23E383, u(40000000))
                .e(0xE0, e(0xB0, u(64)).e(0xBA, u(48)).e(0x54B0, u(128)).e(0x54BA, u(96))));
$audio = e(0xAE, e(0xD7, u(2)).e(0x73C5, u(2)).e(0x83, u(2)).e(0x536E, 'Audio')
                .e(0x22B59D, 'ja').e(0x86, 'A_OPUS').e(0x63A2, 'OpusHead'."\x01\x02\x38\x01\x80\xBB\x00\x00\x00\x00\x00")
                .e(0x56AA, u(6500000)).e(0x56BB, u(80000000))
                .e(0xE1, e(0xB5, pack('E', 48000.0)).e(0x9F, u(2)).e(0x6264, u(16))));
$subtitle = e(0xAE, e(0xD7, u(3)).e(0x73C5, u(3)).e(0x83, u(0x11)).e(0x88, u(0)).e(0x86, 'S_TEXT/UTF8')
                   .e(0x6D80, e(0x6240, e(0x5034, e(0x4254, u(3)).e(0x4255, 'ab')))));  // header stripping
$tracks = e(0x1654AE6B, $video.$audio.$subtitle);
$chapters = e(0x1043A770, e(0x45B9, e(0x45BC, u(7))
                          .e(0xB6, e(0x73C4, u(1)).e(0x91, u(0)).e(0x80, e(0x85, 'Intro').e(0x437C, 'eng')))
                          .e(0xB6, e(0x73C4, u(2)).e(0x91, u(1500000000)).e(0x80, e(0x85, 'Main'))
                                   .e(0xB6, e(0x73C4, u(3)).e(0x91, u(1600000000)).e(0x80, e(0x85, 'Nested'))))));
// cluster 1: CRC-32, Position, every lacing type, BlockGroup
function cluster1($pos) {
    $xiph = block(2, 0, 0x80 | 0x02, "\x02"."\xFF\x05"."\x02".str_repeat('a', 260).'bb'.'ccc');  // 260, 2, 3
    $ebmlLace = block(2, 20, 0x80 | 0x06, "\x03"."\x85\xBD\xC2".'11111'.'222'.'333333'.'44');     // 5, 3, 6, 2
    $fixed = block(2, 40, 0x80 | 0x04 | 0x01, "\x02".'xyzXYZ123');                                // 3 x 3, discardable
    return e(0x1F43B675, crc(e(0xE7, u(0))
                             .e(0xA7, u($pos, 4))
                             .e(0xA3, block(1, 0, 0x80, 'KEYFRAME1'))
                             .e(0xA3, $xiph)
                             .e(0xA0, e(0xA1, block(1, 40, 0x00, 'FRAME2'))
                                      .e(0x9B, u(40))
                                      .e(0xFB, "\xD8"))           // ReferenceBlock -40
                             .e(0xA3, $ebmlLace)
                             .e(0xA3, $fixed)
                             .e(0xA3, block(3, 0, 0x80 | 0x08, 'sub'))));  // invisible
}
// cluster 2: 2 byte Timestamp, PrevSize, negative timecode
function cluster2($pos, $prevSize) {
    return e(0x1F43B675, e(0xE7, u(1000))
                         .e(0xA7, u($pos, 4))
                         .e(0xAB, u($prevSize, 4))
                         .e(0xA3, block(1, -5, 0x00, 'FRAME3'))
                         .e(0xA3, block(1, 40, 0x80, 'KEYFRAME4')));
}
function cues($c1, $c2) {
    return e(0x1C53BB6B, e(0xBB, e(0xB3, u(0)).e(0xB7, e(0xF7, u(1)).e(0xF1, u($c1, 4)).e(0xF0, u(15))))
                         .e(0xBB, e(0xB3, u(1040)).e(0xB7, e(0xF7, u(1)).e(0xF1, u($c2, 4)))));
}
$attachments = e(0x1941A469, e(0x61A7, e(0x467E, 'a text file').e(0x466E, 'cover.txt')
                                      .e(0x4660, 'text/plain').e(0x465C, "hello attachment\n").e(0x46AE, u(12345))));
$tags = e(0x1254C367, e(0x7373, e(0x63C0, e(0x68CA, u(50)))
                                .e(0x67C8, e(0x45A3, 'TITLE').e(0x4487, 'Tagged')
                                           .e(0x67C8, e(0x45A3, 'SORT_WITH').e(0x4487, 'tagged'))))
                      .e(0x7373, e(0x63C0, e(0x68CA, u(30)).e(0x63C5, u(2)))
                                .e(0x67C8, e(0x45A3, 'ENCODER').e(0x447A, 'und').e(0x4487, 'make.php'))));
$unknown = e(0x6A6A, 'xyz');
$void = e(0xEC, str_repeat("\0", 8));
function seekHead($pos) {
    $ids = array(0x1549A966, 0x1654AE6B, 0x1043A770, 0x1C53BB6B, 0x1941A469, 0x1254C367);
    $seeks = '';
    foreach ($ids as $i => $id) {
        $seeks .= e(0x4DBB, e(0x53AB, id($id)).e(0x53AC, u($pos[$i], 4)));
    }
    return e(0x114D9B74, $seeks);
}
// layout: positions are relative to the Segment data, fixed width numbers
$o = array();
$o['seekhead'] = 0;
$o['void'] = strlen(seekHead(array_fill(0, 6, 0)));
$o['info'] = $o['void'] + strlen($void);
$o['tracks'] = $o['info'] + strlen($info);
$o['chapters'] = $o['tracks'] + strlen($tracks);
$o['cluster1'] = $o['chapters'] + strlen($chapters);
$c1 = cluster1($o['cluster1']);
$o['cluster2'] = $o['cluster1'] + strlen($c1);
$c2 = cluster2($o['cluster2'], strlen($c1));
$o['cues'] = $o['cluster2'] + strlen($c2);
$cues = cues($o['cluster1'], $o['cluster2']);
$o['attachments'] = $o['cues'] + strlen($cues);
$o['tags'] = $o['attachments'] + strlen($attachments);
$o['unknown'] = $o['tags'] + strlen($tags);
$seek = seekHead(array($o['info'], $o['tracks'], $o['chapters'], $o['cues'], $o['attachments'], $o['tags']));
$segment = $seek.$void.$info.$tracks.$chapters.$c1.$c2.$cues.$attachments.$tags.$unknown;
$files['full.mkv'] = $ebml.e(0x18538067, $segment, 8);   // 8 byte size like muxers write

/*
 * live.webm: unknown size Segment (8 bytes) and Clusters (1 byte); a Cluster
 * ends at the next Cluster, at Cues; Void and an unknown element stay inside.
 */
$ebml = e(0x1A45DFA3, e(0x4286, u(1)).e(0x42F7, u(1)).e(0x42F2, u(4)).e(0x42F3, u(8))
                      .e(0x4282, 'webm').e(0x4287, u(2)).e(0x4285, u(2)));
$info = e(0x1549A966, e(0x2AD7B1, u(1000000)).e(0x4D80, 'live').e(0x5741, 'live'));
$tracks = e(0x1654AE6B, e(0xAE, e(0xD7, u(1)).e(0x73C5, u(11)).e(0x83, u(1)).e(0x86, 'V_VP8')
                                .e(0xE0, e(0xB0, u(32)).e(0xBA, u(16))))
                       .e(0xAE, e(0xD7, u(2)).e(0x73C5, u(12)).e(0x83, u(2)).e(0x86, 'A_VORBIS')
                                .e(0xE1, e(0xB5, pack('G', 8000.0)))));
$lc1 = eu(0x1F43B675, e(0xE7, u(0))
                      .e(0xA3, block(1, 0, 0x80, 'V0'))
                      .e(0xEC, '')
                      .e(0xA0, e(0xA1, block(2, 0, 0x00, 'A0')).e(0x9B, u(20)))
                      .e(0xA3, block(2, 20, 0x80 | 0x06, "\x01"."\x82".'A1A2')));  // EBML lacing 2, 2
$lc2 = eu(0x1F43B675, e(0xE7, u(100))
                      .e(0xA3, block(1, 0, 0x00, 'V1'))
                      .e(0x6A6A, 'unk')
                      .e(0xA3, block(1, 33, 0x08, 'V2')));
$lo1 = strlen($info) + strlen($tracks);
$lo2 = $lo1 + strlen($lc1);
$lcues = e(0x1C53BB6B, e(0xBB, e(0xB3, u(0)).e(0xB7, e(0xF7, u(1)).e(0xF1, u($lo1, 4))))
                      .e(0xBB, e(0xB3, u(100)).e(0xB7, e(0xF7, u(1)).e(0xF1, u($lo2, 4)))));
$files['live.webm'] = $ebml.eu(0x18538067, $info.$tracks.$lc1.$lc2.$lcues, 8);

/*
 * broken inputs
 */
$full = $files['full.mkv'];
$files['truncated.mkv'] = substr($full, 0, strpos($full, "\x1F\x43\xB6\x75", strpos($full, "\x1F\x43\xB6\x75") + 4) + 30);  // inside Cluster 2
$files['not_ebml.mkv'] = "\x1B".substr($full, 1, 63);
$hdr = e(0x1A45DFA3, e(0x4286, u(1)).e(0x4282, 'matroska'));
$files['bad_values.mkv'] = $hdr.e(0x18538067,
      e(0x1549A966, e(0x2AD7B1, u(1000000)).e(0x4489, "\x01\x02\x03"))         // Duration: 3 byte float
    . e(0x1F43B675, e(0xE7, u(0))
                    .e(0xA3, block(1, 0, 0x80 | 0x04, "\x02".'0123456789'))     // fixed lacing: 10 bytes / 3
                    .e(0xA3, block(1, 0, 0x80 | 0x02, "\x01"."\x20".'abc'))     // Xiph: 32 > 3 bytes
                    .e(0xA3, block(1, 0, 0x80, '')))                             // ok (empty frame)
    . e(0x1254C367, e(0x7373, e(0x67C8, e(0x45A3, '')))).                       // empty TagName
      "\x08\x01\x02\x03\x04\x80");                                              // 5 byte Element ID
$files['bad_id.mkv'] = $hdr.e(0x18538067, e(0x1549A966, e(0x2AD7B1, u(1000000)))."\x00\x00\x00\x00");
$files['unknown_size_leaf.mkv'] = $hdr.e(0x18538067, e(0x1549A966, eu(0x7BA9, 'title')));

foreach ($files as $name => $data) {
    file_put_contents("$dir/$name", $data);
}
