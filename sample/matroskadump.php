<?php
/*
  Matroska (mkv, webm) dump tool
  (c) 2017/07/24- yoya@awm.jp
*/

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Matroska.php';
}

$options = getopt("f:hv");

if ((isset($options['f']) === false) || (is_readable($options['f']) === false)) {
    fprintf(STDERR, "Usage: php matroskadump.php -f <matroska_file> [-h] [-v]\n");
    fprintf(STDERR, "    -h: hexdump binary elements, -v: show offset and size of all elements\n");
    fprintf(STDERR, "ex) php matroskadump.php -f test.webm\n");
    exit(1);
}

$matroskadata = file_get_contents($options['f']);

$matroska = new IO_Matroska();
$matroska->parse($matroskadata);

$opts = array();
if (isset($options['h'])) {
    $opts['hexdump'] = true;
}
if (isset($options['v'])) {
    $opts['verbose'] = true;
}
$matroska->dump($opts);

exit(0);
