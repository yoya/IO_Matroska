<?php
/*
  Matroska (mkv, webm) summary tool
  (c) 2017/07/24- yoya@awm.jp
*/

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Matroska.php';
}

if ($argc < 2) {
    fprintf(STDERR, "Usage: php matroskainfo.php <matroska_file>\n");
    exit(1);
}

$matroska = new IO_Matroska();
$matroska->parse(file_get_contents($argv[1]));
$info = $matroska->getInfo();

function line($name, $value) {
    if (is_float($value)) {
        $value = round($value, 6);
    }
    echo "$name: $value".PHP_EOL;
}

foreach (array('DocType', 'DocTypeVersion', 'Title', 'MuxingApp', 'WritingApp',
               'DateUTC', 'TimestampScale', 'Duration', 'Clusters', 'Cues') as $name) {
    if (isset($info[$name])) {
        line($name, $info[$name]);
    }
}
foreach ($info['Tracks'] as $track) {
    echo "Track {$track['TrackNumber']}:".PHP_EOL;
    foreach ($track as $name => $value) {
        if ($name !== 'TrackNumber') {
            line("    $name", $value);
        }
    }
}
if (isset($info['Chapters'])) {
    echo "Chapters:".PHP_EOL;
    foreach ($info['Chapters'] as $chapter) {
        printf("    %.3f %s".PHP_EOL, $chapter['Start'], $chapter['String']);
    }
}
if (isset($info['Attachments'])) {
    echo "Attachments:".PHP_EOL;
    foreach ($info['Attachments'] as $file) {
        echo "    {$file['FileName']} ({$file['FileMediaType']}, {$file['Size']} bytes)".PHP_EOL;
    }
}
if (isset($info['Tags'])) {
    echo "Tags:".PHP_EOL;
    foreach ($info['Tags'] as $tag) {
        echo "    [{$tag['Target']}] {$tag['TagName']}: {$tag['TagString']}".PHP_EOL;
    }
}
foreach ($matroska->warnings as $warning) {
    echo "Warning: $warning".PHP_EOL;
}

exit(0);
