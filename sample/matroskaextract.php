<?php
/*
  Matroska (mkv, webm) extract tool
  (c) 2017/07/24- yoya@awm.jp
*/

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Matroska.php';
}

$options = getopt("f:t:a:");

function usage() {
    fprintf(STDERR, "Usage: php matroskaextract.php -f <matroska_file> (-t <track_number> | -a <attachment_name>) > <output_file>\n");
    fprintf(STDERR, "    -t: VP8, VP9 and AV1 tracks are written in IVF. other tracks are frames simply concatenated\n");
    fprintf(STDERR, "    -a: attached file\n");
    fprintf(STDERR, "ex) php matroskaextract.php -f in.webm -t 1 > out.ivf\n");
}

if ((isset($options['f']) === false) || (is_readable($options['f']) === false) ||
    ((! isset($options['t'])) && (! isset($options['a'])))) {
    usage();
    exit(1);
}

$matroska = new IO_Matroska();
$matroska->parse(file_get_contents($options['f']));

if (isset($options['a'])) {
    foreach ($matroska->findAll('Segment/Attachments/AttachedFile') as $file) {
        if ($file->getValue('FileName') === $options['a']) {
            echo $file->getValue('FileData');
            exit(0);
        }
    }
    fprintf(STDERR, "Error: attachment {$options['a']} not found\n");
    exit(1);
}

$trackNumber = (int) $options['t'];
$entry = null;
foreach ($matroska->findAll('Segment/Tracks/TrackEntry') as $e) {
    if ($e->getValue('TrackNumber') === $trackNumber) {
        $entry = $e;
    }
}
if (is_null($entry)) {
    fprintf(STDERR, "Error: track $trackNumber not found\n");
    exit(1);
}
if ($entry->find('ContentEncodings') !== null) {
    fprintf(STDERR, "Error: track $trackNumber has ContentEncodings (compressed or encrypted)\n");
    exit(1);
}

$ivfFourCC = array('V_VP8' => 'VP80', 'V_VP9' => 'VP90', 'V_AV1' => 'AV01');
$codecID = $entry->getValue('CodecID');
$blocks = $matroska->getBlocks($trackNumber);

if (! isset($ivfFourCC[$codecID])) {
    foreach ($blocks as $b) {
        foreach ($matroska->getFrames($b['Element']) as $frame) {
            echo $frame;
        }
    }
    exit(0);
}

// IVF (timebase: 1/1000 sec)
$scale = $matroska->getValue('Segment/Info/TimestampScale', 1000000);
$frames = '';
$count = 0;
foreach ($blocks as $b) {
    $pts = (int) round(($b['Cluster'] + $b['Element']->block['Timecode']) * $scale / 1000000);
    foreach ($matroska->getFrames($b['Element']) as $frame) {
        if ($codecID === 'V_AV1') {
            $frame = "\x12\x00".$frame;  // Temporal Delimiter OBU
        }
        $frames .= pack('V', strlen($frame)).pack('P', $pts).$frame;
        $count++;
    }
}
echo 'DKIF'.pack('vv', 0, 32).$ivfFourCC[$codecID];
echo pack('vv', $entry->getValue('Video/PixelWidth', 0), $entry->getValue('Video/PixelHeight', 0));
echo pack('VVVV', 1000, 1, $count, 0);
echo $frames;

exit(0);
