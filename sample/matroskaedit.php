<?php
/*
  Matroska (mkv, webm) edit tool
  (c) 2017/07/24- yoya@awm.jp
*/

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Matroska.php';
}

$options = getopt("f:s:d:");

function usage() {
    fprintf(STDERR, "Usage: php matroskaedit.php -f <matroska_file> [-s <path>=<value>]... [-d <path>]... > <output_file>\n");
    fprintf(STDERR, "    -s: set the value of the element (created if missing). binary value is given as 0x<hex>\n");
    fprintf(STDERR, "    -d: delete the elements\n");
    fprintf(STDERR, "ex) php matroskaedit.php -f in.mkv -s Segment/Info/Title=Sample -d Segment/Tags > out.mkv\n");
}

if ((isset($options['f']) === false) || (is_readable($options['f']) === false)) {
    usage();
    exit(1);
}

$matroska = new IO_Matroska();
$matroska->parse(file_get_contents($options['f']));

foreach ((array) (isset($options['d']) ? $options['d'] : array()) as $path) {
    if ($matroska->remove($path) === 0) {
        fprintf(STDERR, "Error: $path not found\n");
        exit(1);
    }
}

foreach ((array) (isset($options['s']) ? $options['s'] : array()) as $arg) {
    $pos = strpos($arg, '=');
    if ($pos === false) {
        usage();
        exit(1);
    }
    $path = substr($arg, 0, $pos);
    $value = substr($arg, $pos + 1);
    $names = explode('/', $path);
    $name = array_pop($names);
    $parent = $matroska->find(implode('/', $names));
    if (is_null($parent) || (! $parent->isMaster())) {
        fprintf(STDERR, "Error: parent element of $path not found\n");
        exit(1);
    }
    $elem = $parent->find($name);
    if (is_null($elem)) {
        $elem = $parent->appendChild(new IO_Matroska_Element($name));
    }
    switch ($elem->type) {
    case 'master':
        fprintf(STDERR, "Error: $path is a master element\n");
        exit(1);
    case 'uint':
        $elem->value = ($value === (string)(int) $value) ? (int) $value : $value;
        break;
    case 'int':
    case 'date':
        $elem->value = (int) $value;
        break;
    case 'float':
        $elem->value = (float) $value;
        break;
    case 'binary':
        $elem->value = (substr($value, 0, 2) === '0x') ? hex2bin(substr($value, 2)) : $value;
        break;
    default:
        $elem->value = $value;
        break;
    }
}

echo $matroska->build();

exit(0);
