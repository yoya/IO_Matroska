<?php
/*
 * regression tests (no dependency)
 * usage: php tests/run.php
 *   IO_Bit is loaded from vendor/ (composer install) or include_path.
 */

$root = dirname(dirname(__FILE__));
if (is_readable($root.'/vendor/autoload.php')) {
    require_once $root.'/vendor/autoload.php';
}
set_include_path($root.PATH_SEPARATOR.get_include_path());
require_once 'IO/Matroska.php';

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

// element: id (int), data (string or null for unknown size)
function elem($id, $data, $unknown = false) {
    return IO_Matroska_Bit::encodeElementID($id).
        IO_Matroska_Bit::encodeElementSize($unknown ? null : strlen($data)).$data;
}
function ebmlHeader($docType = 'webm') {
    return elem(0x1A45DFA3, elem(0x4286, "\x01").elem(0x4282, $docType));
}

/*
 * VINT
 */
$bit = new IO_Matroska_Bit();
$bit->input("\x81\x40\x02\x1F\xFF\xFF\xFF\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF");
check('vint 1 byte', array(1, 1, false), $bit->getVINT());
check('vint 2 bytes', array(2, 2, false), $bit->getVINT());
check('vint 4 bytes all ones', array(0x0FFFFFFF, 4, true), $bit->getVINT());
check('vint 8 bytes all ones', array((1 << 56) - 1, 8, true), $bit->getVINT());
$bit->input("\x1A\x45\xDF\xA3\xEC");
check('element id 4 bytes', array(0x1A45DFA3, 4), $bit->getElementID());
check('element id 1 byte', array(0xEC, 1), $bit->getElementID());
$bit->input("\x00");
try {
    $bit->getVINT();
    check('vint first byte 0 throws', true, false);
} catch (IO_Matroska_Exception $e) {
    check('vint first byte 0 throws', true, true);
}
check('size 0', "\x80", IO_Matroska_Bit::encodeElementSize(0));
check('size 126', "\xFE", IO_Matroska_Bit::encodeElementSize(126));
check('size 127 (all ones reserved)', "\x40\x7F", IO_Matroska_Bit::encodeElementSize(127));
check('size with preferred length', "\x01\x00\x00\x00\x00\x00\x00\x05", IO_Matroska_Bit::encodeElementSize(5, 8));
check('size too large for preferred length', "\x40\x80", IO_Matroska_Bit::encodeElementSize(128, 1));
check('unknown size 1 byte', "\xFF", IO_Matroska_Bit::encodeElementSize(null));
check('unknown size 8 bytes', "\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF", IO_Matroska_Bit::encodeElementSize(null, 8));

/*
 * numbers
 */
check('uint over PHP_INT_MAX', '18446744073709551615', IO_Matroska_Bit::decodeUnsigned(str_repeat("\xFF", 8)));
check('uint over PHP_INT_MAX encode', str_repeat("\xFF", 8), IO_Matroska_Bit::encodeUnsigned('18446744073709551615'));
check('uint 0 encode', "\0", IO_Matroska_Bit::encodeUnsigned(0));
check('uint 0 bytes', 0, IO_Matroska_Bit::decodeUnsigned(''));
check('int -1', -1, IO_Matroska_Bit::decodeSigned("\xFF"));
check('int -1 encode', "\xFF", IO_Matroska_Bit::encodeSigned(-1));
check('int 128 encode', "\x00\x80", IO_Matroska_Bit::encodeSigned(128));
check('int -129 encode', "\xFF\x7F", IO_Matroska_Bit::encodeSigned(-129));
check('float 4 bytes', 1.5, IO_Matroska_Bit::decodeFloat(pack('G', 1.5)));
check('date', '2001-01-01T00:00:01.5Z', IO_Matroska::dateString(1500000000));

/*
 * block lacing
 */
$header = "\x81\x00\x0A";  // track 1, timecode 10
$b = IO_Matroska::parseBlock($header."\x80".'abc');
check('no lacing', array(1, 10, 1, 0, array(3)),
      array($b['TrackNumber'], $b['Timecode'], $b['Keyframe'], $b['Lacing'], $b['FrameSizes']));
$b = IO_Matroska::parseBlock($header."\x02\x02\xFF\x01\x02".str_repeat('a', 256 + 2 + 3));
check('Xiph lacing', array(256, 2, 3), $b['FrameSizes']);
$b = IO_Matroska::parseBlock($header."\x04\x02".str_repeat('a', 9));
check('fixed lacing', array(3, 3, 3), $b['FrameSizes']);
// EBML lacing: 4 frames 5, 3 (-2), 6 (+3), and the rest 2
$b = IO_Matroska::parseBlock($header."\x06\x03\x85\xBD\xC2".str_repeat('a', 16));
check('EBML lacing', array(5, 3, 6, 2), $b['FrameSizes']);
$m = new IO_Matroska();
$elem = new IO_Matroska_Element('SimpleBlock', $header."\x04\x01".'abcdef');
check('getFrames', array('abc', 'def'), $m->getFrames($elem));

/*
 * unknown size: Cluster ends at the next Cluster
 */
$block = elem(0xA3, $header."\x80".'xy');
$cluster = elem(0x1F43B675, elem(0xE7, "\x00").$block, true);
$data = ebmlHeader().elem(0x18538067, $cluster.$cluster, true);
$m = new IO_Matroska();
$m->parse($data);
check('unknown size clusters', 2, count($m->findAll('Segment/Cluster')));
check('unknown size cluster blocks', 1, count($m->find('Segment/Cluster')->children) - 1);
check('unknown size segment', true, $m->find('Segment')->unknownSize);
check('unknown size rebuild', $data, $m->build());

/*
 * truncated
 */
$m = new IO_Matroska();
$m->parse(substr($data, 0, -2));
check('truncated warning', 1, count($m->warnings) > 0 ? 1 : 0);
check('truncated block', true, $m->findAll('Segment/Cluster/SimpleBlock')[1]->truncated);

/*
 * build: value change, CRC-32 and SeekPosition fixup
 */
$info = elem(0x1549A966, elem(0xBF, "\0\0\0\0").elem(0x2AD7B1, "\x0F\x42\x40").elem(0x7BA9, "old"));
$tracks = elem(0x1654AE6B, elem(0xAE, elem(0xD7, "\x01")));
$seekHead = elem(0x114D9B74, elem(0x4DBB, elem(0x53AB, "\x16\x54\xAE\x6B").elem(0x53AC, "\x00")));
$seekLen = strlen($seekHead);
$seekHead = elem(0x114D9B74, elem(0x4DBB, elem(0x53AB, "\x16\x54\xAE\x6B").elem(0x53AC, chr($seekLen + strlen($info)))));
$data = ebmlHeader('matroska').elem(0x18538067, $seekHead.$info.$tracks);
$m = new IO_Matroska();
$m->parse($data);
check('no warnings', array(), $m->warnings);
$m->find('Segment/Info/Title')->value = str_repeat('n', 200);
$m2 = new IO_Matroska();
$m2->parse($m->build());
$seg = $m2->find('Segment');
$pos = $seg->getValue('SeekHead/Seek/SeekPosition');
check('seek fixup', $seg->find('Tracks')->offset - $seg->dataOffset, $pos);
$infoElem = $seg->find('Info');
$crcData = substr($m2->_matroskadata, $infoElem->children[1]->offset,
                  $infoElem->dataOffset + $infoElem->dataSize - $infoElem->children[1]->offset);
check('crc recalculated', pack('V', crc32($crcData)), $infoElem->getValue('CRC-32'));
check('title changed', str_repeat('n', 200), $m2->getValue('Segment/Info/Title'));
$m->remove('Segment/Tracks');
$m2->parse($m->build());
check('seek to removed element is removed', 0, count($m2->findAll('Segment/SeekHead/Seek')));
$m->find('Segment/Info')->setChildValue('WritingApp', 'tests');
$m2->parse($m->build());
check('created element', 'tests', $m2->getValue('Segment/Info/WritingApp'));

/*
 * test files: parse -> build is byte exact
 */
foreach (glob($root.'/test/*.{mkv,webm}', GLOB_BRACE) as $file) {
    $data = file_get_contents($file);
    $m = new IO_Matroska();
    $m->parse($data);
    check(basename($file).' warnings', array(), $m->warnings);
    check(basename($file).' rebuild', true, $m->build() === $data);
}

/*
 * synthetic test data (tests/data/make.php): values from RFC 8794 / RFC 9559 / the generator
 */
$datadir = $root.'/tests/data';
$phpErrors = array();
set_error_handler(function ($errno, $errstr) use (&$phpErrors) { $phpErrors[] = $errstr; return true; });

// run php in a child process
function runPHP($args, $cwd = null) {
    global $root;
    $cmd = array(PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'error_reporting='.E_ALL,
                 '-d', 'include_path='.get_include_path());
    $cmd = implode(' ', array_map('escapeshellarg', array_merge($cmd, $args)));
    $proc = proc_open($cmd, array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes, is_null($cwd) ? $root : $cwd);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($proc);
    return array($status, $stdout, $stderr);
}
function parseFile($name) {
    global $datadir;
    $m = new IO_Matroska();
    $m->parse(file_get_contents("$datadir/$name"));
    return $m;
}
function blockSummary($elem) {
    $b = $elem->block;
    return array($b['TrackNumber'], $b['Timecode'], $b['Keyframe'], $b['Invisible'], $b['Lacing'], $b['Discardable'], $b['FrameSizes']);
}
// every SeekPosition / CueClusterPosition / Cluster Position points at its element
function checkPositions($label, $m) {
    $seg = $m->find('Segment');
    $byOffset = array();
    foreach ($seg->children as $child) {
        $byOffset[$child->offset - $seg->dataOffset] = $child;
    }
    $seeks = array();
    foreach ($seg->findAll('SeekHead/Seek') as $seek) {
        $pos = $seek->getValue('SeekPosition');
        $seeks[] = isset($byOffset[$pos]) ? (IO_Matroska_Bit::encodeElementID($byOffset[$pos]->id) === $seek->getValue('SeekID')) : false;
    }
    check("$label: SeekPosition targets", array_fill(0, count($seeks), true), $seeks);
    $cues = array();
    foreach ($seg->findAll('Cues/CuePoint/CueTrackPositions/CueClusterPosition') as $pos) {
        $cues[] = isset($byOffset[$pos->value]) && ($byOffset[$pos->value]->name === 'Cluster');
    }
    check("$label: CueClusterPosition targets", array_fill(0, count($cues), true), $cues);
    $clusters = array();
    foreach ($seg->findAll('Cluster') as $cluster) {
        $p = $cluster->getValue('Position');
        if (! is_null($p)) {
            $clusters[] = ($p === $cluster->offset - $seg->dataOffset);
        }
    }
    check("$label: Cluster Position", array_fill(0, count($clusters), true), $clusters);
    // CRC-32 (IEEE, little endian) of the following children data
    $crcs = array();
    foreach (array_merge($seg->findAll('Info'), $seg->findAll('Cluster')) as $parent) {
        if (count($parent->children) && ($parent->children[0]->name === 'CRC-32')) {
            $next = $parent->children[1]->offset;
            $crcs[] = pack('V', crc32(substr($m->_matroskadata, $next, $parent->dataOffset + $parent->dataSize - $next))) === $parent->children[0]->value;
        }
    }
    check("$label: CRC-32", array_fill(0, count($crcs), true), $crcs);
    return array(count($seeks), count($cues), count($clusters), count($crcs));
}

// full.mkv
$full = file_get_contents("$datadir/full.mkv");
$m = parseFile('full.mkv');
check('full: warnings', array(), $m->warnings);
check('full: top level', array('EBML', 'Segment'), array_map(function ($e) { return $e->name; }, $m->elements));
check('full: EBML header', array(1, 1, 4, 8, 'matroska', 4, 2),
      array($m->getValue('EBML/EBMLVersion'), $m->getValue('EBML/EBMLReadVersion'), $m->getValue('EBML/EBMLMaxIDLength'),
            $m->getValue('EBML/EBMLMaxSizeLength'), $m->getValue('EBML/DocType'), $m->getValue('EBML/DocTypeVersion'), $m->getValue('EBML/DocTypeReadVersion')));
$seg = $m->find('Segment');
check('full: Segment size field', array(8, strlen($full) - $seg->dataOffset, false), array($seg->sizeLength, $seg->dataSize, $seg->unknownSize));
check('full: Segment children', array('SeekHead', 'Void', 'Info', 'Tracks', 'Chapters', 'Cluster', 'Cluster', 'Cues', 'Attachments', 'Tags', 'Unknown'),
      array_map(function ($e) { return $e->name; }, $seg->children));
check('full: positions checked', array(6, 2, 2, 2), checkPositions('full', $m));
check('full: SeekIDs', array('Info', 'Tracks', 'Chapters', 'Cues', 'Attachments', 'Tags'),
      array_map(function ($s) { $d = IO_Matroska_Schema::getByID(hexdec(bin2hex($s->getValue('SeekID')))); return $d['name']; }, $seg->findAll('SeekHead/Seek')));
check('full: Void', str_repeat("\0", 8), $seg->getValue('Void'));
check('full: Info', array(str_repeat("\x5A", 16), 1000000, 2000.0, 86400250000000, 'Test Title', 'make.php', 'make.php writer'),
      array($seg->getValue('Info/SegmentUUID'), $seg->getValue('Info/TimestampScale'), $seg->getValue('Info/Duration'), $seg->getValue('Info/DateUTC'),
            $seg->getValue('Info/Title'), $seg->getValue('Info/MuxingApp'), $seg->getValue('Info/WritingApp')));
check('full: Info types', array('binary', 'uint', 'float', 'date', 'utf8'),
      array_map(function ($n) use ($seg) { return $seg->find("Info/$n")->type; }, array('SegmentUUID', 'TimestampScale', 'Duration', 'DateUTC', 'Title')));
check('full: Title data with zero padding', 12, $seg->find('Info/Title')->dataSize);
check('full: DateUTC string', '2001-01-02T00:00:00.25Z', IO_Matroska::dateString($seg->getValue('Info/DateUTC')));
$entries = $seg->findAll('Tracks/TrackEntry');
check('full: TrackUID over PHP_INT_MAX', array('18446744073709551615', 2, 3), array_map(function ($e) { return $e->getValue('TrackUID'); }, $entries));
check('full: track 2 audio', array(48000.0, 2, 16, 6500000, 80000000, 'ja', 'Audio', 19),
      array($entries[1]->getValue('Audio/SamplingFrequency'), $entries[1]->getValue('Audio/Channels'), $entries[1]->getValue('Audio/BitDepth'),
            $entries[1]->getValue('CodecDelay'), $entries[1]->getValue('SeekPreRoll'), $entries[1]->getValue('LanguageBCP47'),
            $entries[1]->getValue('Name'), strlen($entries[1]->getValue('CodecPrivate'))));
check('full: track 3 content encoding', array(3, 'ab'),
      array($entries[2]->getValue('ContentEncodings/ContentEncoding/ContentCompression/ContentCompAlgo'),
            $entries[2]->getValue('ContentEncodings/ContentEncoding/ContentCompression/ContentCompSettings')));
check('full: nested ChapterAtom', array('Intro', 'Main', 'Nested'),
      array_map(function ($a) { return $a->getValue('ChapterDisplay/ChapString'); },
                array_merge($seg->findAll('Chapters/EditionEntry/ChapterAtom'), $seg->findAll('Chapters/EditionEntry/ChapterAtom/ChapterAtom'))));
check('full: nested SimpleTag', 'tagged', $seg->getValue('Tags/Tag/SimpleTag/SimpleTag/TagString'));
check('full: unknown element', array(0x6A6A, 'binary', 'xyz'), array($seg->children[10]->id, $seg->children[10]->type, $seg->children[10]->value));
$clusters = $seg->findAll('Cluster');
check('full: Cluster Timestamp', array(0, 1000), array($clusters[0]->getValue('Timestamp'), $clusters[1]->getValue('Timestamp')));
check('full: PrevSize is the size of cluster 1', $clusters[1]->offset - $clusters[0]->offset, $clusters[1]->getValue('PrevSize'));
check('full: cluster 1 blocks', array(array(1, 0, 1, 0, 0, 0, array(9)),
                                      array(2, 0, 1, 0, 1, 0, array(260, 2, 3)),
                                      array(2, 20, 1, 0, 3, 0, array(5, 3, 6, 2)),
                                      array(2, 40, 1, 0, 2, 1, array(3, 3, 3)),
                                      array(3, 0, 1, 1, 0, 0, array(3))),
      array_map('blockSummary', $clusters[0]->findAll('SimpleBlock')));
$group = $clusters[0]->find('BlockGroup');
check('full: BlockGroup', array(array(1, 40, 0, 0, 0, 0, array(6)), 40, -40),
      array(blockSummary($group->find('Block')), $group->getValue('BlockDuration'), $group->getValue('ReferenceBlock')));
check('full: cluster 2 negative timecode', array(array(1, -5, 0, 0, 0, 0, array(6)), array(1, 40, 1, 0, 0, 0, array(9))),
      array_map('blockSummary', $clusters[1]->findAll('SimpleBlock')));
$sb = $clusters[0]->findAll('SimpleBlock');
check('full: Xiph frames', array(str_repeat('a', 260), 'bb', 'ccc'), $m->getFrames($sb[1]));
check('full: EBML lacing frames', array('11111', '222', '333333', '44'), $m->getFrames($sb[2]));
check('full: fixed lacing frames', array('xyz', 'XYZ', '123'), $m->getFrames($sb[3]));
$blocks = $m->getBlocks();
check('full: getBlocks', array(array(0, 'KEYFRAME1', false), array(0, 'aaaaaaaaa', false), array(0, 'FRAME2', true), array(0, '11111', false),
                               array(0, 'xyz', false), array(0, 'sub', false), array(1000, 'FRAME3', false), array(1000, 'KEYFRAME4', false)),
      array_map(function ($b) use ($m) { $f = $m->getFrames($b['Element']); return array($b['Cluster'], substr($f[0], 0, 9), ! is_null($b['BlockGroup'])); }, $blocks));
check('full: getBlocks(1)', 4, count($m->getBlocks(1)));
check('full: CueRelativePosition points at the first SimpleBlock', $sb[0]->offset - $clusters[0]->dataOffset,
      $seg->getValue('Cues/CuePoint/CueTrackPositions/CueRelativePosition'));
check('full: getInfo', array(
    'DocType' => 'matroska', 'DocTypeVersion' => 4, 'Title' => 'Test Title', 'MuxingApp' => 'make.php', 'WritingApp' => 'make.php writer',
    'Duration' => 2.0, 'DateUTC' => '2001-01-02T00:00:00.25Z', 'TimestampScale' => 1000000,
    'Tracks' => array(
        array('TrackNumber' => 1, 'TrackUID' => '18446744073709551615', 'TrackType' => 'video', 'CodecID' => 'V_VP9', 'Language' => 'und',
              'FlagDefault' => 1, 'DefaultDuration' => 40000000, 'PixelWidth' => 64, 'PixelHeight' => 48, 'DisplayWidth' => 128, 'DisplayHeight' => 96,
              'Blocks' => 4, 'Frames' => 4, 'Bytes' => 9 + 6 + 6 + 9),
        array('TrackNumber' => 2, 'TrackUID' => 2, 'TrackType' => 'audio', 'CodecID' => 'A_OPUS', 'Language' => 'ja', 'FlagDefault' => 1,
              'Name' => 'Audio', 'CodecDelay' => 6500000, 'SamplingFrequency' => 48000.0, 'Channels' => 2, 'BitDepth' => 16,
              'Blocks' => 3, 'Frames' => 3 + 4 + 3, 'Bytes' => 265 + 16 + 9),
        array('TrackNumber' => 3, 'TrackUID' => 3, 'TrackType' => 'subtitle', 'CodecID' => 'S_TEXT/UTF8', 'Language' => 'eng', 'FlagDefault' => 0,
              'Blocks' => 1, 'Frames' => 1, 'Bytes' => 3)),
    'Clusters' => 2, 'Cues' => 2,
    'Chapters' => array(array('Start' => 0.0, 'String' => 'Intro'), array('Start' => 1.5, 'String' => 'Main')),
    'Attachments' => array(array('FileName' => 'cover.txt', 'FileMediaType' => 'text/plain', 'Size' => 17)),
    'Tags' => array(array('Target' => 50, 'TagName' => 'TITLE', 'TagString' => 'Tagged'),
                    array('Target' => '30 track:2', 'TagName' => 'ENCODER', 'TagString' => 'make.php'))), $m->getInfo());
check('full: build', true, $m->build() === $full);
check('full: build without fixup / crc', array(true, true), array($m->build(array('fixup' => false)) === $full, $m->build(array('crc' => false)) === $full));
ob_start();
$m->dump();
$dump = ob_get_clean();
ob_start();
$m->dump(array('hexdump' => true, 'verbose' => true));
$dumpv = ob_get_clean();
check('full: dump lines', array(true, true, true, true, true, true, true), array(
    strpos($dump, "Segment(0x18538067) offset:40 size:".(strlen($full) - 52).PHP_EOL) !== false,
    strpos($dump, "            SeekID(0x53AB): 0x1C53BB6B (Cues)".PHP_EOL) !== false,
    strpos($dump, "        DateUTC(0x4461): 86400250000000 (2001-01-02T00:00:00.25Z)".PHP_EOL) !== false,
    strpos($dump, "        Duration(0x4489): 2000.0".PHP_EOL) !== false,
    strpos($dump, "        SimpleBlock(0xA3): track:2 timecode:40 keyframe discardable lacing:fixed frames:3,3,3".PHP_EOL) !== false,
    strpos($dump, "        SimpleBlock(0xA3): track:3 timecode:0 keyframe invisible frame:3".PHP_EOL) !== false,
    strpos($dump, "    Unknown(0x6A6A): (3 bytes) 78 79 7a".PHP_EOL) !== false));
check('full: dump verbose', true, strpos($dumpv, "    Void(0xEC): (8 bytes) 00 00 00 00 00 00 00 00 (offset:159 size:8)".PHP_EOL) !== false);
check('full: dump hexdump longer', true, strlen($dumpv) > strlen($dump));
check('full: no PHP warnings', array(), $phpErrors);

// edit: longer Title moves everything after Info; positions and CRC-32 follow
$m = parseFile('full.mkv');
$m->find('Segment/Info/Title')->value = str_repeat('T', 300);
$m->find('Segment/Info/Duration')->value = 3000.5;
$m->find('Segment/Tracks/TrackEntry/TrackUID')->value = '18446744073709551614';
$m->find('Segment/Info')->setChildValue('DateUTC', -1500000000);
$m2 = new IO_Matroska();
$m2->parse($m->build());
check('edit title: warnings', array(), $m2->warnings);
check('edit title: positions checked', array(6, 2, 2, 2), checkPositions('edit title', $m2));
check('edit title: values', array(str_repeat('T', 300), 3000.5, 4, '18446744073709551614', '2000-12-31T23:59:58.5Z'),
      array($m2->getValue('Segment/Info/Title'), $m2->getValue('Segment/Info/Duration'), $m2->find('Segment/Info/Duration')->dataSize,
            $m2->getValue('Segment/Tracks/TrackEntry/TrackUID'), IO_Matroska::dateString($m2->getValue('Segment/Info/DateUTC'))));
check('edit title: Segment size field keeps 8 bytes', 8, $m2->find('Segment')->sizeLength);
check('edit title: blocks unchanged', array_map(function ($b) use ($m) { return $m->getFrames($b['Element']); }, $m->getBlocks()),
      array_map(function ($b) use ($m2) { return $m2->getFrames($b['Element']); }, $m2->getBlocks()));
// without fixup / crc the old values stay (build with fixup updates the elements, so parse again)
$m = parseFile('full.mkv');
$m->find('Segment/Info/Title')->value = str_repeat('T', 300);
$m3 = new IO_Matroska();
$m3->parse($m->build(array('fixup' => false, 'crc' => false)));
check('edit title without fixup: SeekPosition unchanged', parseFile('full.mkv')->getValue('Segment/SeekHead/Seek/SeekPosition'), $m3->getValue('Segment/SeekHead/Seek/SeekPosition'));
check('edit title without crc: CRC-32 unchanged', parseFile('full.mkv')->getValue('Segment/Info/CRC-32'), $m3->getValue('Segment/Info/CRC-32'));
// remove: the Seek to a removed element goes, the others follow the new layout
$m = parseFile('full.mkv');
check('remove Attachments', 1, $m->remove('Segment/Attachments'));
check('remove BlockGroup', 1, $m->remove('Segment/Cluster/BlockGroup'));
check('remove nothing', 0, $m->remove('Segment/Cluster/EncryptedBlock'));
$m2->parse($m->build());
check('remove: warnings', array(), $m2->warnings);
check('remove: positions checked', array(5, 2, 2, 2), checkPositions('remove', $m2));
check('remove: no Attachments seek', false, in_array("\x19\x41\xA4\x69", array_map(function ($s) { return $s->getValue('SeekID'); }, $m2->findAll('Segment/SeekHead/Seek')), true));
check('remove: blocks', 7, count($m2->getBlocks()));
// created elements
$m = parseFile('full.mkv');
$tag = $m->find('Segment/Tags')->appendChild(new IO_Matroska_Element('Tag'));
$simple = $tag->appendChild(new IO_Matroska_Element('SimpleTag'));
$simple->setChildValue('TagName', 'COMMENT');
$simple->setChildValue('TagString', 'added');
$m2->parse($m->build());
check('create: warnings', array(), $m2->warnings);
check('create: tag', array('Target' => 50, 'TagName' => 'COMMENT', 'TagString' => 'added'), $m2->getInfo()['Tags'][2]);
check('create: positions checked', array(6, 2, 2, 2), checkPositions('create', $m2));

// live.webm: unknown size Segment and Clusters
$live = file_get_contents("$datadir/live.webm");
$m = parseFile('live.webm');
check('live: warnings', array(), $m->warnings);
$seg = $m->find('Segment');
check('live: Segment unknown size (8 bytes)', array(true, 8, strlen($live) - $seg->dataOffset), array($seg->unknownSize, $seg->sizeLength, $seg->dataSize));
check('live: Segment children', array('Info', 'Tracks', 'Cluster', 'Cluster', 'Cues'), array_map(function ($e) { return $e->name; }, $seg->children));
$clusters = $seg->findAll('Cluster');
check('live: Clusters unknown size (1 byte)', array(true, 1, true, 1), array($clusters[0]->unknownSize, $clusters[0]->sizeLength, $clusters[1]->unknownSize, $clusters[1]->sizeLength));
check('live: cluster 1 ends at cluster 2', $clusters[1]->offset, $clusters[0]->dataOffset + $clusters[0]->dataSize);
check('live: cluster 2 ends at Cues', $seg->children[4]->offset, $clusters[1]->dataOffset + $clusters[1]->dataSize);
check('live: cluster 1 children (Void inside)', array('Timestamp', 'SimpleBlock', 'Void', 'BlockGroup', 'SimpleBlock'), array_map(function ($e) { return $e->name; }, $clusters[0]->children));
check('live: cluster 2 children (unknown element inside)', array('Timestamp', 'SimpleBlock', 'Unknown', 'SimpleBlock'), array_map(function ($e) { return $e->name; }, $clusters[1]->children));
check('live: positions checked', array(0, 2, 0, 0), checkPositions('live', $m));
check('live: blocks', array(array(0, array('V0')), array(0, array('A0')), array(0, array('A1', 'A2')), array(100, array('V1')), array(100, array('V2'))),
      array_map(function ($b) use ($m) { return array($b['Cluster'], $m->getFrames($b['Element'])); }, $m->getBlocks()));
check('live: invisible', 1, $clusters[1]->children[3]->block['Invisible']);
$info = $m->getInfo();
check('live: info', array('webm', 2, 2, 2, array(3, 3, 6), array(2, 3, 6), 8000.0, 1),
      array($info['DocType'], $info['DocTypeVersion'], $info['Clusters'], $info['Cues'],
            array($info['Tracks'][0]['Blocks'], $info['Tracks'][0]['Frames'], $info['Tracks'][0]['Bytes']),
            array($info['Tracks'][1]['Blocks'], $info['Tracks'][1]['Frames'], $info['Tracks'][1]['Bytes']),
            $info['Tracks'][1]['SamplingFrequency'], $info['Tracks'][1]['Channels']));
check('live: build', true, $m->build() === $live);
ob_start();
$m->dump();
$dump = ob_get_clean();
check('live: dump unknown size', true, strpos($dump, "Segment(0x18538067) offset:36 size:unknown(".(strlen($live) - 48).")".PHP_EOL) !== false
                                    && strpos($dump, "    Cluster(0x1F43B675) offset:136 size:unknown(38)".PHP_EOL) !== false);
$m->find('Segment/Info')->setChildValue('MuxingApp', str_repeat('m', 150));
$m2->parse($m->build());
check('live edit: warnings', array(), $m2->warnings);
check('live edit: still unknown size', array(true, true, true), array($m2->find('Segment')->unknownSize, $m2->findAll('Segment/Cluster')[0]->unknownSize, $m2->findAll('Segment/Cluster')[1]->unknownSize));
check('live edit: positions checked', array(0, 2, 0, 0), checkPositions('live edit', $m2));
check('live: no PHP warnings', array(), $phpErrors);

// broken input: warnings, never an exception after the EBML signature
$m = parseFile('truncated.mkv');
check('truncated: warnings', array('Segment at offset:40 truncated (size:'.(strlen($full) - 52).' > '.(filesize("$datadir/truncated.mkv") - 52).')',
                                   'Cluster at offset:929 truncated (size:43 > 25)',
                                   'SimpleBlock at offset:950 truncated (size:10 > 7)'), $m->warnings);
check('truncated: flags', array(true, false, true, true),
      array($m->find('Segment')->truncated, $m->findAll('Segment/Cluster')[0]->truncated, $m->findAll('Segment/Cluster')[1]->truncated,
            $m->findAll('Segment/Cluster')[1]->find('SimpleBlock')->truncated));
check('truncated: cluster 2 children', array('Timestamp', 'Position', 'PrevSize', 'SimpleBlock'), array_map(function ($e) { return $e->name; }, $m->findAll('Segment/Cluster')[1]->children));
$m = parseFile('bad_values.mkv');
check('bad_values: warnings', array('Duration at offset:37 float length must be 0, 4 or 8 (3)',
                                    'SimpleBlock at offset:51 broken (fixed-size lacing: 10 bytes for 3 frames)',
                                    'SimpleBlock at offset:68 broken (lacing frame sizes exceed the block)',
                                    'stop parsing Segment at offset:99 (Element ID too long (5 bytes) at offset:99)'), $m->warnings);
check('bad_values: Duration kept as binary', array('binary', "\x01\x02\x03"), array($m->find('Segment/Info/Duration')->type, $m->getValue('Segment/Info/Duration')));
check('bad_values: broken blocks have no block header', array(true, true, false), array_map(function ($e) { return is_null($e->block); }, $m->findAll('Segment/Cluster/SimpleBlock')));
check('bad_values: getBlocks skips broken blocks', array(array('')), array_map(function ($b) use ($m) { return $m->getFrames($b['Element']); }, $m->getBlocks()));
check('bad_values: empty TagName', '', $m->getValue('Segment/Tags/Tag/SimpleTag/TagName'));
$m = parseFile('bad_id.mkv');
check('bad_id: warnings', array('stop parsing Segment at offset:37 (VINT first byte is 0 at offset:37)'), $m->warnings);
check('bad_id: Info kept', 1000000, $m->getValue('Segment/Info/TimestampScale'));
$m = parseFile('unknown_size_leaf.mkv');
check('unknown_size_leaf: warnings', array('stop parsing Info at offset:30 (unknown size for non-master element Title(0x7BA9))'), $m->warnings);
try {
    parseFile('not_ebml.mkv');
    $e = null;
} catch (Exception $e) {
}
check('not_ebml: exception', array('IO_Matroska_Exception', 'Not Matroska FILE (no EBML header)'), array(get_class($e), $e->getMessage()));
check('broken: no PHP warnings', array(), $phpErrors);
restore_error_handler();
// every prefix of full.mkv and live.webm: parse and dump without an exception or a PHP warning
// (not getInfo: a cut Duration is kept as binary and getInfo fails on it)
list($status, $stdout, $stderr) = runPHP(array('-r', '
require "IO/Matroska.php";
$warnings = 0;
set_error_handler(function () use (&$warnings) { $warnings++; return true; });
$r = array();
foreach (array_slice($argv, 1) as $file) {
    $data = file_get_contents($file);
    $thrown = 0;
    for ($n = 4; $n < strlen($data); $n++) {
        $m = new IO_Matroska();
        ob_start();
        try {
            $m->parse(substr($data, 0, $n));
            $m->dump();
        } catch (Exception $e) {
            $thrown++;
        }
        ob_end_clean();
    }
    $r[] = $thrown;
}
echo implode(",", $r).",$warnings";', "$datadir/full.mkv", "$datadir/live.webm"));
check('prefixes: exceptions, PHP warnings', '0,0,0', $stdout);
check('prefixes: stderr', '', $stderr);

/*
 * sample tools on the test data
 */
foreach (array('full.mkv', 'live.webm') as $name) {
    foreach (array(array(), array('-h', '-v')) as $opt) {
        list($status, $stdout, $stderr) = runPHP(array_merge(array('sample/matroskadump.php', '-f', "$datadir/$name"), $opt));
        check("matroskadump $name ".implode(' ', $opt).": exit status", 0, $status);
        check("matroskadump $name ".implode(' ', $opt).": stderr", '', $stderr);
        check("matroskadump $name ".implode(' ', $opt).": output", 0, strpos($stdout, "EBML(0x1A45DFA3) offset:0"));
    }
    list($status, $stdout, $stderr) = runPHP(array('sample/matroskainfo.php', "$datadir/$name"));
    check("matroskainfo $name: exit status", 0, $status);
    check("matroskainfo $name: stderr", '', $stderr);
    list($status, $stdout, $stderr) = runPHP(array('sample/matroskarebuild.php', "$datadir/$name"));
    check("matroskarebuild $name", array(0, '', true), array($status, $stderr, $stdout === file_get_contents("$datadir/$name")));
}
list($status, $stdout, $stderr) = runPHP(array('sample/matroskainfo.php', "$datadir/full.mkv"));
check('matroskainfo full: lines', array(true, true, true, true, true), array(
    strpos($stdout, "Duration: 2".PHP_EOL) !== false,
    strpos($stdout, "Track 2:".PHP_EOL."    TrackUID: 2".PHP_EOL."    TrackType: audio".PHP_EOL) !== false,
    strpos($stdout, "Chapters:".PHP_EOL."    0.000 Intro".PHP_EOL."    1.500 Main".PHP_EOL) !== false,
    strpos($stdout, "Attachments:".PHP_EOL."    cover.txt (text/plain, 17 bytes)".PHP_EOL) !== false,
    strpos($stdout, "    [30 track:2] ENCODER: make.php".PHP_EOL) !== false));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskainfo.php', "$datadir/truncated.mkv"));
check('matroskainfo truncated: warnings in output', array(0, 3), array($status, substr_count($stdout, "Warning: ")));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskarebuild.php', "$datadir/bad_values.mkv"));
check('matroskarebuild bad_values: warnings on stderr', array(0, 4), array($status, substr_count($stderr, "Warning: ")));
// matroskaedit
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaedit.php', '-f', "$datadir/full.mkv", '-s', 'Segment/Info/Title=Edited title',
                                               '-s', 'Segment/Info/SegmentFilename=a.mkv', '-s', 'Segment/Info/SegmentUUID=0x00112233445566778899aabbccddeeff',
                                               '-s', 'Segment/Tracks/TrackEntry/Video/PixelWidth=640', '-d', 'Segment/Tags'));
check('matroskaedit: exit status', array(0, ''), array($status, $stderr));
$m = new IO_Matroska();
$m->parse($stdout);
check('matroskaedit: warnings', array(), $m->warnings);
check('matroskaedit: values', array('Edited title', 'a.mkv', hex2bin('00112233445566778899aabbccddeeff'), 640, null),
      array($m->getValue('Segment/Info/Title'), $m->getValue('Segment/Info/SegmentFilename'), $m->getValue('Segment/Info/SegmentUUID'),
            $m->getValue('Segment/Tracks/TrackEntry/Video/PixelWidth'), $m->find('Segment/Tags')));
check('matroskaedit: positions checked', array(5, 2, 2, 2), checkPositions('matroskaedit', $m));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaedit.php', '-f', "$datadir/full.mkv", '-d', 'Segment/Nothing'));
check('matroskaedit: delete not found', array(1, "Error: Segment/Nothing not found\n"), array($status, $stderr));
// matroskaextract: IVF for VP9 (pts: Cluster Timestamp + block timecode, timebase 1/1000)
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaextract.php', '-f', "$datadir/full.mkv", '-t', '1'));
check('matroskaextract -t 1: exit status', array(0, ''), array($status, $stderr));
$h = unpack('a4sig/vversion/vhsize/a4fourcc/vwidth/vheight/Vrate/Vscale/Vframes', $stdout);
check('matroskaextract -t 1: IVF header', array('DKIF', 0, 32, 'VP90', 64, 48, 1000, 1, 4),
      array($h['sig'], $h['version'], $h['hsize'], $h['fourcc'], $h['width'], $h['height'], $h['rate'], $h['scale'], $h['frames']));
$frames = array();
for ($o = 32; $o < strlen($stdout); $o += 12 + $len) {
    $fh = unpack('Vlen/Ppts', substr($stdout, $o, 12));
    $len = $fh['len'];
    $frames[] = array($fh['pts'], substr($stdout, $o + 12, $len));
}
check('matroskaextract -t 1: IVF frames', array(array(0, 'KEYFRAME1'), array(40, 'FRAME2'), array(995, 'FRAME3'), array(1040, 'KEYFRAME4')), $frames);
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaextract.php', '-f', "$datadir/full.mkv", '-t', '2'));
check('matroskaextract -t 2: frames concatenated', array(0, '', str_repeat('a', 260).'bb'.'ccc'.'11111'.'222'.'333333'.'44'.'xyzXYZ123'), array($status, $stderr, $stdout));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaextract.php', '-f', "$datadir/full.mkv", '-t', '3'));
check('matroskaextract -t 3: ContentEncodings', array(1, "Error: track 3 has ContentEncodings (compressed or encrypted)\n"), array($status, $stderr));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaextract.php', '-f', "$datadir/full.mkv", '-a', 'cover.txt'));
check('matroskaextract -a', array(0, '', "hello attachment\n"), array($status, $stderr, $stdout));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaextract.php', '-f', "$datadir/full.mkv", '-a', 'none.txt'));
check('matroskaextract -a not found', array(1, "Error: attachment none.txt not found\n"), array($status, $stderr));
list($status, $stdout, $stderr) = runPHP(array('sample/matroskaextract.php', '-f', "$datadir/live.webm", '-t', '1'));
$h = unpack('a4sig/vversion/vhsize/a4fourcc/vwidth/vheight/Vrate/Vscale/Vframes', $stdout);
check('matroskaextract live -t 1: IVF header', array(0, '', 'VP80', 32, 16, 3), array($status, $stderr, $h['fourcc'], $h['width'], $h['height'], $h['frames']));

echo "passed: $passed, failed: $failed".PHP_EOL;
exit($failed ? 1 : 0);
