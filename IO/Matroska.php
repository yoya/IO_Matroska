<?php

/*
  IO_Matroska class - v1.0.0
  (c) 2017/07/24- yoya@awm.jp
  ref) RFC 8794 (EBML), RFC 9559 (Matroska)
       https://www.webmproject.org/docs/container/
 */

require_once dirname(__FILE__).'/Matroska/Bit.php';
require_once dirname(__FILE__).'/Matroska/Element.php';

class IO_Matroska {
    var $_matroskadata = null;
    var $elements = null;      // top level elements (EBML, Segment)
    var $warnings = array();
    const SIGNATURE = "\x1A\x45\xDF\xA3";  // EBML element ID
    const DATE_EPOCH = 978307200;  // 2001-01-01T00:00:00Z
    static $trackTypeName = array(
        1 => 'video', 2 => 'audio', 3 => 'complex', 0x10 => 'logo',
        0x11 => 'subtitle', 0x12 => 'buttons', 0x20 => 'control', 0x21 => 'metadata');
    static $lacingName = array(0 => 'no', 1 => 'Xiph', 2 => 'fixed', 3 => 'EBML');

    /*
     * parse
     */
    function parse($matroskadata) {
        $this->_matroskadata = $matroskadata;
        $this->warnings = array();
        if (substr($matroskadata, 0, 4) !== self::SIGNATURE) {
            throw new IO_Matroska_Exception("Not Matroska FILE (no EBML header)");
        }
        $bit = new IO_Matroska_Bit();
        $bit->input($matroskadata);
        $this->elements = $this->parseChildren($bit, strlen($matroskadata), '', false);
    }
    function parseChildren($bit, $end, $parentName, $unknownSize) {
        $children = array();
        while (true) {
            list($offset, $dummy) = $bit->getOffset();
            if ($offset >= $end) {
                break;
            }
            try {
                if ($unknownSize) {
                    // unknown size element ends at an element that can not be its child.
                    list($id, $idLength) = $bit->getElementID();
                    $bit->setOffset($offset, 0);
                    if (! IO_Matroska_Schema::isChildOf($id, $parentName)) {
                        break;
                    }
                }
                $children[] = $this->parseElement($bit, $end);
            } catch (Exception $e) {  // IO_Matroska_Exception, IO_Bit_Exception
                $where = ($parentName === '') ? 'top level' : $parentName;
                $this->warnings[] = "stop parsing $where at offset:$offset (".$e->getMessage().")";
                $bit->setOffset($end, 0);
                break;
            }
        }
        return $children;
    }
    function parseElement($bit, $end) {
        list($offset, $dummy) = $bit->getOffset();
        list($id, $idLength) = $bit->getElementID();
        list($size, $sizeLength) = $bit->getElementSize();
        list($dataOffset, $dummy) = $bit->getOffset();
        $elem = new IO_Matroska_Element($id);
        $elem->offset = $offset;
        $elem->dataOffset = $dataOffset;
        $elem->sizeLength = $sizeLength;
        if (is_null($size)) {
            if (! $elem->isMaster()) {
                throw new IO_Matroska_Exception("unknown size for non-master element {$elem->name}(".$elem->idString().")");
            }
            $elem->unknownSize = true;
            $dataEnd = $end;
        } else {
            $dataEnd = $dataOffset + $size;
            if ($dataEnd > $end) {
                $this->warnings[] = "{$elem->name} at offset:$offset truncated (size:$size > ".($end - $dataOffset).")";
                $elem->truncated = true;
                $dataEnd = $end;
            }
        }
        if ($elem->isMaster()) {
            $elem->children = $this->parseChildren($bit, $dataEnd, $elem->name, $elem->unknownSize);
            if ($elem->unknownSize) {
                list($dataEnd, $dummy) = $bit->getOffset();
            }
            if ($elem->name === 'Segment') {
                $elem->_origChildOffsets = array();
                foreach ($elem->children as $child) {
                    $elem->_origChildOffsets[] = $child->offset - $dataOffset;
                }
            }
        } else {
            $data = $bit->getData($dataEnd - $dataOffset);
            try {
                $elem->value = $elem->decodeData($data);
            } catch (IO_Matroska_Exception $e) {
                // keep it as binary
                $this->warnings[] = "{$elem->name} at offset:$offset ".$e->getMessage();
                $elem->type = 'binary';
                $elem->value = $data;
            }
            if ($elem->type !== 'binary') {
                $elem->_data = $data;
            }
            switch ($elem->name) {
            case 'SeekPosition':
            case 'CueClusterPosition':
            case 'Position':
                $elem->_origValue = $elem->value;
                break;
            case 'SimpleBlock':
            case 'Block':
                try {
                    $elem->block = self::parseBlock($data);
                } catch (Exception $e) {
                    $this->warnings[] = "{$elem->name} at offset:$offset broken (".$e->getMessage().")";
                }
                break;
            }
        }
        $elem->dataSize = $dataEnd - $dataOffset;
        $bit->setOffset($dataEnd, 0);
        return $elem;
    }
    /*
     * SimpleBlock / Block header and lacing
     *   ref) RFC 9559 10. Block Structure, 10.3 Block Lacing
     */
    static function parseBlock($data) {
        $bit = new IO_Matroska_Bit();
        $bit->input($data);
        list($trackNumber, $dummy1, $dummy2) = $bit->getVINT();
        $timecode = $bit->getSI16BE();
        $flags = $bit->getUI8();
        $block = array(
            'TrackNumber' => $trackNumber,
            'Timecode' => $timecode,
            'Keyframe' => ($flags >> 7) & 1,     // SimpleBlock only
            'Invisible' => ($flags >> 3) & 1,
            'Lacing' => ($flags >> 1) & 3,
            'Discardable' => $flags & 1,         // SimpleBlock only
        );
        $sizes = array();
        if ($block['Lacing'] === 0) {
            list($headerSize, $dummy) = $bit->getOffset();
            $sizes[] = strlen($data) - $headerSize;
        } else {
            $count = $bit->getUI8() + 1;
            switch ($block['Lacing']) {
            case 1: // Xiph
                for ($i = 0; $i < $count - 1; $i++) {
                    $size = 0;
                    do {
                        $b = $bit->getUI8();
                        $size += $b;
                    } while ($b === 255);
                    $sizes[] = $size;
                }
                break;
            case 3: // EBML
                list($size, $len, $dummy) = $bit->getVINT();
                $sizes[] = $size;
                for ($i = 1; $i < $count - 1; $i++) {
                    list($v, $len, $dummy) = $bit->getVINT();
                    $size += $v - ((1 << (7 * $len - 1)) - 1);  // signed difference
                    $sizes[] = $size;
                }
                break;
            }
            list($headerSize, $dummy) = $bit->getOffset();
            $remain = strlen($data) - $headerSize;
            if ($block['Lacing'] === 2) { // fixed-size
                if ($remain % $count) {
                    throw new IO_Matroska_Exception("fixed-size lacing: $remain bytes for $count frames");
                }
                $sizes = array_fill(0, $count, intdiv($remain, $count));
            } else {
                $last = $remain - array_sum($sizes);
                if (($last < 0) || (min($sizes) < 0)) {
                    throw new IO_Matroska_Exception("lacing frame sizes exceed the block");
                }
                $sizes[] = $last;
            }
        }
        $block['HeaderSize'] = $headerSize;
        $block['FrameSizes'] = $sizes;
        return $block;
    }

    /*
     * tree access
     *   $path: element names separated with '/' (ex. 'Segment/Info/Title')
     */
    function findAll($path) {
        $root = new IO_Matroska_Element('EBML'); // dummy master
        $root->children = $this->elements;
        return $root->findAll($path);
    }
    function find($path) {
        $found = $this->findAll($path);
        return count($found) ? $found[0] : null;
    }
    function getValue($path, $default = null) {
        $elem = $this->find($path);
        return is_null($elem) ? $default : $elem->value;
    }
    /*
     * remove elements matching $path. return the number of removed elements.
     */
    function remove($path) {
        $names = explode('/', $path);
        $name = array_pop($names);
        if (count($names) === 0) {
            $count = count($this->elements);
            $this->elements = array_values(array_filter($this->elements, function($e) use ($name) {
                return $e->name !== $name;
            }));
            return $count - count($this->elements);
        }
        $count = 0;
        foreach ($this->findAll(implode('/', $names)) as $parent) {
            foreach ($parent->findAll($name) as $elem) {
                $parent->removeChild($elem);
                $count++;
            }
        }
        return $count;
    }
    /*
     * frames in a SimpleBlock/Block element (lacing resolved)
     */
    function getFrames($elem) {
        $block = $elem->block;
        if (is_null($block)) {
            $block = self::parseBlock($elem->value);
        }
        $frames = array();
        $offset = $block['HeaderSize'];
        foreach ($block['FrameSizes'] as $size) {
            $frames[] = substr($elem->value, $offset, $size);
            $offset += $size;
        }
        return $frames;
    }
    /*
     * all SimpleBlock/Block elements, in file order.
     * return array of array('Cluster' => Timestamp, 'Element' => element, 'BlockGroup' => element or null)
     */
    function getBlocks($trackNumber = null) {
        $blocks = array();
        foreach ($this->findAll('Segment/Cluster') as $cluster) {
            $clusterTimestamp = $cluster->getValue('Timestamp', 0);
            foreach ($cluster->children as $child) {
                $group = null;
                if ($child->name === 'BlockGroup') {
                    $group = $child;
                    $child = $group->find('Block');
                    if (is_null($child)) {
                        continue;
                    }
                } elseif ($child->name !== 'SimpleBlock') {
                    continue;
                }
                if (is_null($child->block)) {
                    continue;
                }
                if ((! is_null($trackNumber)) && ($child->block['TrackNumber'] !== $trackNumber)) {
                    continue;
                }
                $blocks[] = array('Cluster' => $clusterTimestamp, 'Element' => $child, 'BlockGroup' => $group);
            }
        }
        return $blocks;
    }
    /*
     * summary of the file
     */
    function getInfo() {
        $info = array(
            'DocType' => $this->getValue('EBML/DocType', 'matroska'),
            'DocTypeVersion' => $this->getValue('EBML/DocTypeVersion', 1),
        );
        $segInfo = $this->find('Segment/Info');
        $scale = 1000000;
        if (! is_null($segInfo)) {
            $scale = $segInfo->getValue('TimestampScale', 1000000);
            foreach (array('Title', 'MuxingApp', 'WritingApp') as $name) {
                $v = $segInfo->getValue($name);
                if (! is_null($v)) {
                    $info[$name] = $v;
                }
            }
            $duration = $segInfo->getValue('Duration');
            if (! is_null($duration)) {
                $info['Duration'] = $duration * $scale / 1e9; // seconds
            }
            $date = $segInfo->getValue('DateUTC');
            if (! is_null($date)) {
                $info['DateUTC'] = self::dateString($date);
            }
        }
        $info['TimestampScale'] = $scale;
        $tracks = array();
        foreach ($this->findAll('Segment/Tracks/TrackEntry') as $entry) {
            $type = $entry->getValue('TrackType', 0);
            $track = array(
                'TrackNumber' => $entry->getValue('TrackNumber'),
                'TrackUID' => $entry->getValue('TrackUID'),
                'TrackType' => isset(self::$trackTypeName[$type]) ? self::$trackTypeName[$type] : $type,
                'CodecID' => $entry->getValue('CodecID'),
                'Language' => $entry->getValue('LanguageBCP47', $entry->getValue('Language', 'eng')),
                'FlagDefault' => $entry->getValue('FlagDefault', 1),
            );
            foreach (array('Name', 'CodecName', 'DefaultDuration', 'CodecDelay') as $name) {
                $v = $entry->getValue($name);
                if (! is_null($v)) {
                    $track[$name] = $v;
                }
            }
            $video = $entry->find('Video');
            if (! is_null($video)) {
                $track['PixelWidth'] = $video->getValue('PixelWidth');
                $track['PixelHeight'] = $video->getValue('PixelHeight');
                foreach (array('DisplayWidth', 'DisplayHeight', 'FlagInterlaced', 'StereoMode', 'AlphaMode') as $name) {
                    $v = $video->getValue($name);
                    if (! is_null($v)) {
                        $track[$name] = $v;
                    }
                }
            }
            $audio = $entry->find('Audio');
            if (! is_null($audio)) {
                $track['SamplingFrequency'] = $audio->getValue('SamplingFrequency', 8000.0);
                $track['Channels'] = $audio->getValue('Channels', 1);
                $v = $audio->getValue('BitDepth');
                if (! is_null($v)) {
                    $track['BitDepth'] = $v;
                }
            }
            $track['Blocks'] = 0;
            $track['Frames'] = 0;
            $track['Bytes'] = 0;
            $tracks[$track['TrackNumber']] = $track;
        }
        foreach ($this->getBlocks() as $b) {
            $block = $b['Element']->block;
            $n = $block['TrackNumber'];
            if (isset($tracks[$n])) {
                $tracks[$n]['Blocks']++;
                $tracks[$n]['Frames'] += count($block['FrameSizes']);
                $tracks[$n]['Bytes'] += array_sum($block['FrameSizes']);
            }
        }
        $info['Tracks'] = array_values($tracks);
        $info['Clusters'] = count($this->findAll('Segment/Cluster'));
        $info['Cues'] = count($this->findAll('Segment/Cues/CuePoint'));
        $chapters = array();
        foreach ($this->findAll('Segment/Chapters/EditionEntry/ChapterAtom') as $atom) {
            $chapters[] = array(
                'Start' => $atom->getValue('ChapterTimeStart', 0) / 1e9,
                'String' => $atom->getValue('ChapterDisplay/ChapString'),
            );
        }
        if (count($chapters)) {
            $info['Chapters'] = $chapters;
        }
        $attachments = array();
        foreach ($this->findAll('Segment/Attachments/AttachedFile') as $file) {
            $attachments[] = array(
                'FileName' => $file->getValue('FileName'),
                'FileMediaType' => $file->getValue('FileMediaType'),
                'Size' => strlen($file->getValue('FileData', '')),
            );
        }
        if (count($attachments)) {
            $info['Attachments'] = $attachments;
        }
        $tags = array();
        foreach ($this->findAll('Segment/Tags/Tag') as $tag) {
            $target = $tag->getValue('Targets/TargetTypeValue', 50);
            $uid = $tag->getValue('Targets/TagTrackUID');
            if (! is_null($uid)) {
                $target .= " track:$uid";
            }
            foreach ($tag->findAll('SimpleTag') as $simple) {
                $tags[] = array('Target' => $target,
                                'TagName' => $simple->getValue('TagName'),
                                'TagString' => $simple->getValue('TagString'));
            }
        }
        if (count($tags)) {
            $info['Tags'] = $tags;
        }
        return $info;
    }
    static function dateString($date) {
        $sec = intdiv($date, 1000000000);
        $nsec = $date % 1000000000;
        if ($nsec < 0) {
            $sec--;
            $nsec += 1000000000;
        }
        $str = gmdate('Y-m-d\TH:i:s', self::DATE_EPOCH + $sec);
        if ($nsec) {
            $str .= rtrim(sprintf('.%09d', $nsec), '0');
        }
        return $str.'Z';
    }

    /*
     * dump
     *   opts: hexdump => dump binary data in hex
     *         verbose => show offset and size of leaf elements
     */
    function dump($opts = array()) {
        foreach ($this->elements as $elem) {
            $this->dumpElement($elem, 0, $opts);
        }
        foreach ($this->warnings as $warning) {
            echo "Warning: $warning".PHP_EOL;
        }
    }
    function dumpElement($elem, $depth, $opts) {
        $indent = str_repeat('    ', $depth);
        $label = $indent.$elem->name.'('.$elem->idString().')';
        if ($elem->isMaster()) {
            echo $label;
            if (! is_null($elem->offset)) {
                echo " offset:{$elem->offset} size:";
                echo $elem->unknownSize ? "unknown({$elem->dataSize})" : $elem->dataSize;
            }
            echo $elem->truncated ? " (truncated)" : "";
            echo PHP_EOL;
            foreach ($elem->children as $child) {
                $this->dumpElement($child, $depth + 1, $opts);
            }
            return;
        }
        echo "$label: ".$this->valueString($elem);
        if ((! empty($opts['verbose'])) && (! is_null($elem->offset))) {
            echo " (offset:{$elem->offset} size:{$elem->dataSize})";
        }
        echo $elem->truncated ? " (truncated)" : "";
        echo PHP_EOL;
        if ((! empty($opts['hexdump'])) && ($elem->type === 'binary') && (! is_null($elem->offset))) {
            $bit = new IO_Matroska_Bit();
            $bit->input($this->_matroskadata);
            $bit->hexdump($elem->dataOffset, $elem->dataSize);
        }
    }
    function valueString($elem) {
        $value = $elem->value;
        switch ($elem->type) {
        case 'float':
            return var_export($value, true);
        case 'date':
            return "$value (".self::dateString($value).")";
        case 'string':
        case 'utf8':
            return $value;
        case 'binary':
            break;
        default:
            return (string) $value;
        }
        if (($elem->name === 'SeekID') && (strlen($value) <= 4) && (strlen($value) > 0)) {
            $id = hexdec(bin2hex($value));
            $def = IO_Matroska_Schema::getByID($id);
            return sprintf('0x%X', $id).(is_null($def) ? '' : " ({$def['name']})");
        }
        if (! is_null($elem->block)) {
            $b = $elem->block;
            $str = "track:{$b['TrackNumber']} timecode:{$b['Timecode']}";
            if ($elem->name === 'SimpleBlock') {
                $str .= $b['Keyframe'] ? " keyframe" : "";
                $str .= $b['Discardable'] ? " discardable" : "";
            }
            $str .= $b['Invisible'] ? " invisible" : "";
            if ($b['Lacing']) {
                $str .= " lacing:".self::$lacingName[$b['Lacing']];
                $str .= " frames:".implode(',', $b['FrameSizes']);
            } else {
                $str .= " frame:".$b['FrameSizes'][0];
            }
            return $str;
        }
        $len = strlen($value);
        $str = "($len bytes)";
        if ($len > 0) {
            $str .= " ".implode(' ', str_split(bin2hex(substr($value, 0, 16)), 2));
            $str .= ($len > 16) ? " ..." : "";
        }
        return $str;
    }

    /*
     * build
     *   opts: fixup => update SeekPosition, CueClusterPosition and Cluster
     *                  Position to the new layout (default: true)
     *         crc   => recalculate CRC-32 elements (default: true)
     */
    function build($opts = array()) {
        $fixup = isset($opts['fixup']) ? $opts['fixup'] : true;
        $crc = isset($opts['crc']) ? $opts['crc'] : true;
        for ($i = 0; $i < 16; $i++) {
            $data = $this->buildElements($this->elements, 0, $crc);
            if ((! $fixup) || (! $this->fixupPositions())) {
                return $data;
            }
        }
        throw new IO_Matroska_Exception("element positions do not converge");
    }
    function buildElements($elements, $offset, $crc) {
        $data = '';
        foreach ($elements as $elem) {
            $data .= $this->buildElement($elem, $offset + strlen($data), $crc);
        }
        return $data;
    }
    function buildElement($elem, $offset, $crc) {
        $id = IO_Matroska_Bit::encodeElementID($elem->id);
        $elem->_newOffset = $offset;
        if (! $elem->isMaster()) {
            $data = $elem->encodeData();
            $size = IO_Matroska_Bit::encodeElementSize(strlen($data), $elem->sizeLength);
            $elem->_newDataOffset = $offset + strlen($id) + strlen($size);
            return $id.$size.$data;
        }
        $sizeLength = is_null($elem->sizeLength) ? 1 : $elem->sizeLength;
        $headerLength = strlen($id) + $sizeLength;
        do {
            $elem->_newDataOffset = $offset + $headerLength;
            $children = array();
            $childOffset = $elem->_newDataOffset;
            foreach ($elem->children as $child) {
                $childData = $this->buildElement($child, $childOffset, $crc);
                $children[] = $childData;
                $childOffset += strlen($childData);
            }
            if ($crc && count($children) && ($elem->children[0]->name === 'CRC-32')) {
                $crcElem = $elem->children[0];
                $crcElem->value = pack('V', crc32(implode('', array_slice($children, 1))));
                $children[0] = $this->buildElement($crcElem, $elem->_newDataOffset, $crc);
            }
            $data = implode('', $children);
            $size = IO_Matroska_Bit::encodeElementSize($elem->unknownSize ? null : strlen($data), $elem->sizeLength);
            $retry = (strlen($id) + strlen($size) !== $headerLength);
            $headerLength = strlen($id) + strlen($size);
        } while ($retry);
        return $id.$size.$data;
    }
    /*
     * update the positions to the built layout. return true if changed.
     */
    function fixupPositions() {
        $changed = false;
        foreach ($this->elements as $segment) {
            if (($segment->name !== 'Segment') || is_null($segment->_origChildOffsets)) {
                continue;
            }
            $map = array();
            foreach ($segment->children as $child) {
                if (! is_null($child->offset)) {
                    $map[$child->offset - $segment->dataOffset] = $child;
                }
            }
            $newPosition = function($target) use ($segment) {
                return $target->_newOffset - $segment->_newDataOffset;
            };
            foreach ($segment->findAll('SeekHead') as $seekHead) {
                foreach ($seekHead->findAll('Seek') as $seek) {
                    $pos = $seek->find('SeekPosition');
                    if (is_null($pos) || is_null($pos->_origValue)) {
                        continue;
                    }
                    if (isset($map[$pos->_origValue])) {
                        $value = $newPosition($map[$pos->_origValue]);
                        if ($pos->value !== $value) {
                            $pos->value = $value;
                            $changed = true;
                        }
                    } elseif (in_array($pos->_origValue, $segment->_origChildOffsets, true)) {
                        $seekHead->removeChild($seek);  // the target is removed
                        $changed = true;
                    }
                }
            }
            foreach ($segment->findAll('Cues/CuePoint/CueTrackPositions/CueClusterPosition') as $pos) {
                if ((! is_null($pos->_origValue)) && isset($map[$pos->_origValue])) {
                    $value = $newPosition($map[$pos->_origValue]);
                    if ($pos->value !== $value) {
                        $pos->value = $value;
                        $changed = true;
                    }
                }
            }
            foreach ($segment->findAll('Cluster') as $cluster) {
                $pos = $cluster->find('Position');
                if ((! is_null($pos)) && (! is_null($pos->_origValue))) {
                    $value = $newPosition($cluster);
                    if ($pos->value !== $value) {
                        $pos->value = $value;
                        $changed = true;
                    }
                }
            }
        }
        return $changed;
    }
}
