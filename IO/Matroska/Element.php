<?php
/*
  IO_Matroska_Element class
  (c) 2017/07/24- yoya@awm.jp
*/

require_once dirname(__FILE__).'/Bit.php';
require_once dirname(__FILE__).'/Schema.php';

class IO_Matroska_Element {
    var $id;
    var $name;
    var $type;          // master, uint, int, float, string, utf8, date, binary
    var $value = null;     // leaf element value
    var $children = null;  // master element children (array of IO_Matroska_Element)
    var $block = null;     // SimpleBlock/Block header (see IO_Matroska::parseBlock)
    // parsed position (null for created elements)
    var $offset = null;     // element start offset in the parsed data
    var $dataOffset = null; // element data start offset
    var $sizeLength = null; // length of the element data size field
    var $dataSize = null;   // element data size actually read
    var $unknownSize = false;
    var $truncated = false;
    var $_data = null;      // original leaf data (for byte exact rebuild)
    var $_origValue = null; // original value of SeekPosition, CueClusterPosition, Position
    var $_origChildOffsets = null; // Segment: children offsets relative to its data
    var $_newOffset = null;     // set by IO_Matroska::build
    var $_newDataOffset = null; // set by IO_Matroska::build

    /*
     * $nameOrID: element name (ex. 'Title') or element ID (ex. 0x7BA9)
     */
    function __construct($nameOrID, $value = null) {
        if (is_int($nameOrID)) {
            $def = IO_Matroska_Schema::getByID($nameOrID);
            if (is_null($def)) {
                $def = array('id' => $nameOrID, 'name' => 'Unknown', 'type' => 'binary');
            }
        } else {
            $def = IO_Matroska_Schema::getByName($nameOrID);
            if (is_null($def)) {
                throw new IO_Matroska_Exception("unknown element name:$nameOrID");
            }
        }
        $this->id = $def['id'];
        $this->name = $def['name'];
        $this->type = $def['type'];
        if ($this->type === 'master') {
            $this->children = array();
        } else {
            $this->value = $value;
        }
    }
    function isMaster() {
        return $this->type === 'master';
    }
    function idString() {
        return sprintf('0x%X', $this->id);
    }

    /*
     * tree access
     *   $path: child names separated with '/' (ex. 'Info/Title')
     */
    function findAll($path) {
        $names = explode('/', $path);
        $name = array_shift($names);
        $rest = implode('/', $names);
        $found = array();
        if (! $this->isMaster()) {
            return $found;
        }
        foreach ($this->children as $child) {
            if ($child->name !== $name) {
                continue;
            }
            if ($rest === '') {
                $found[] = $child;
            } else {
                $found = array_merge($found, $child->findAll($rest));
            }
        }
        return $found;
    }
    function find($path) {
        $found = $this->findAll($path);
        return count($found) ? $found[0] : null;
    }
    function getValue($path, $default = null) {
        $elem = $this->find($path);
        return is_null($elem) ? $default : $elem->value;
    }
    function appendChild($elem) {
        $this->children[] = $elem;
        return $elem;
    }
    function removeChild($elem) {
        foreach ($this->children as $idx => $child) {
            if ($child === $elem) {
                array_splice($this->children, $idx, 1);
                return true;
            }
        }
        return false;
    }
    /*
     * set the value of the child leaf element, creating it if missing.
     */
    function setChildValue($name, $value) {
        $child = $this->find($name);
        if (is_null($child)) {
            $child = $this->appendChild(new IO_Matroska_Element($name));
        }
        $child->value = $value;
        return $child;
    }

    /*
     * leaf data
     */
    function decodeData($data) {
        switch ($this->type) {
        case 'uint':
            return IO_Matroska_Bit::decodeUnsigned($data);
        case 'int':
        case 'date':
            return IO_Matroska_Bit::decodeSigned($data);
        case 'float':
            return IO_Matroska_Bit::decodeFloat($data);
        case 'string':
        case 'utf8':
            $pos = strpos($data, "\0");  // trailing zero padding
            return ($pos === false) ? $data : substr($data, 0, $pos);
        }
        return $data; // binary
    }
    function encodeData() {
        if (($this->type !== 'binary') && (! is_null($this->_data))) {
            if ($this->decodeData($this->_data) === $this->value) {
                return $this->_data;  // unchanged
            }
        }
        switch ($this->type) {
        case 'uint':
            return IO_Matroska_Bit::encodeUnsigned($this->value);
        case 'int':
            return IO_Matroska_Bit::encodeSigned($this->value);
        case 'date':
            return pack('J', $this->value);
        case 'float':
            $len = is_null($this->_data) ? 8 : strlen($this->_data);
            return IO_Matroska_Bit::encodeFloat((float) $this->value, ($len === 4) ? 4 : 8);
        }
        return (string) $this->value;
    }
}
