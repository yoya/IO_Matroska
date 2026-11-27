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

echo "passed: $passed, failed: $failed".PHP_EOL;
exit($failed ? 1 : 0);
