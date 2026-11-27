<?php
/*
  Matroska (mkv, webm) rebuild tool (parse and build)
  (c) 2017/07/24- yoya@awm.jp
*/

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Matroska.php';
}

if ($argc < 2) {
    fprintf(STDERR, "Usage: php matroskarebuild.php <matroska_file> > <output_file>\n");
    exit(1);
}

$matroska = new IO_Matroska();
$matroska->parse(file_get_contents($argv[1]));
foreach ($matroska->warnings as $warning) {
    fprintf(STDERR, "Warning: $warning\n");
}
echo $matroska->build();

exit(0);
