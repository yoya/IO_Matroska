<?php
/*
  IO_Matroska_Bit class
  (c) 2017/07/24- yoya@awm.jp
  ref) RFC 8794 (EBML) 4. Variable-Size Integer
*/

if (is_readable('vendor/autoload.php')) {
    require_once 'vendor/autoload.php';
} else {
    require_once 'IO/Bit.php';
}
require_once dirname(__FILE__).'/Exception.php';

class IO_Matroska_Bit extends IO_Bit {
    /*
     * Variable-Size Integer (VINT)
     * return array(value, length, isAllOnes)
     *   value: VINT_DATA (VINT_MARKER removed)
     */
    function getVINT() {
        list($offset, $dummy) = $this->getOffset();
        $first = $this->getUI8();
        if ($first === 0) {
            throw new IO_Matroska_Exception("VINT first byte is 0 at offset:$offset");
        }
        $length = 1;
        $mark = 0x80;
        while (($first & $mark) === 0) {
            $length++;
            $mark >>= 1;
        }
        $value = $first & ($mark - 1);
        $allOnes = ($value === ($mark - 1));
        for ($i = 1; $i < $length; $i++) {
            $b = $this->getUI8();
            $value = ($value << 8) | $b;
            if ($b !== 0xFF) {
                $allOnes = false;
            }
        }
        return array($value, $length, $allOnes);
    }
    /*
     * Element ID (VINT_MARKER included)
     * return array(id, length)
     */
    function getElementID() {
        list($offset, $dummy) = $this->getOffset();
        list($value, $length, $allOnes) = $this->getVINT();
        if ($length > 4) {
            throw new IO_Matroska_Exception("Element ID too long ($length bytes) at offset:$offset");
        }
        return array($value | (1 << (7 * $length)), $length);
    }
    /*
     * Element Data Size
     * return array(size, length)  size === null means unknown size
     */
    function getElementSize() {
        list($value, $length, $allOnes) = $this->getVINT();
        if ($allOnes) {
            return array(null, $length);
        }
        return array($value, $length);
    }
    function putElementID($id) {
        return $this->putData(self::encodeElementID($id));
    }
    function putElementSize($size, $length = null) {
        return $this->putData(self::encodeElementSize($size, $length));
    }
    static function encodeElementID($id) {
        $data = '';
        do {
            $data = chr($id & 0xFF).$data;
            $id >>= 8;
        } while ($id > 0);
        return $data;
    }
    /*
     * $size === null: unknown size (all VINT_DATA bits set)
     * $length: preferred length, used when the size fits in it.
     */
    static function encodeElementSize($size, $length = null) {
        if (is_null($size)) {
            $length = is_null($length) ? 1 : $length;
            return chr(0xFF >> ($length - 1)).str_repeat("\xFF", $length - 1);
        }
        if ($size < 0) {
            throw new IO_Matroska_Exception("negative element size:$size");
        }
        if ($size >= (1 << 56) - 1) {
            throw new IO_Matroska_Exception("element size too large:$size");
        }
        $minLength = 1;
        // all ones is reserved for unknown size
        while ($size >= (1 << (7 * $minLength)) - 1) {
            $minLength++;
        }
        if (is_null($length) || ($length < $minLength) || ($length > 8)) {
            $length = $minLength;
        }
        $value = $size | (1 << (7 * $length));
        $data = '';
        for ($i = 0; $i < $length; $i++) {
            $data = chr($value & 0xFF).$data;
            $value >>= 8;
        }
        return $data;
    }
    /*
     * element data decoder/encoder
     */
    static function decodeUnsigned($data) {
        $len = strlen($data);
        if ($len === 0) {
            return 0;
        }
        if ($len > 8) {
            throw new IO_Matroska_Exception("unsigned integer too long ($len bytes)");
        }
        $ret = unpack('J', str_pad($data, 8, "\0", STR_PAD_LEFT));
        $value = $ret[1];
        if ($value < 0) {  // over PHP_INT_MAX (ex. TrackUID)
            return sprintf('%u', $value);
        }
        return $value;
    }
    static function decodeSigned($data) {
        $len = strlen($data);
        if ($len === 0) {
            return 0;
        }
        if ($len > 8) {
            throw new IO_Matroska_Exception("signed integer too long ($len bytes)");
        }
        $pad = (ord($data[0]) & 0x80) ? "\xFF" : "\0";
        $ret = unpack('J', str_pad($data, 8, $pad, STR_PAD_LEFT));
        return $ret[1];
    }
    static function decodeFloat($data) {
        switch (strlen($data)) {
        case 0:
            return 0.0;
        case 4:
            $ret = unpack('G', $data);
            return $ret[1];
        case 8:
            $ret = unpack('E', $data);
            return $ret[1];
        }
        throw new IO_Matroska_Exception("float length must be 0, 4 or 8 (".strlen($data).")");
    }
    /*
     * $value: int, or decimal string (for values over PHP_INT_MAX)
     */
    static function encodeUnsigned($value) {
        if (is_string($value)) {
            if (! ctype_digit($value)) {
                throw new IO_Matroska_Exception("not an unsigned integer:$value");
            }
            $value = ltrim($value, '0');
            $data = '';
            while ($value !== '') { // decimal string division by 256
                $rem = 0;
                $quot = '';
                foreach (str_split($value) as $c) {
                    $rem = $rem * 10 + (int) $c;
                    $quot .= (string) intdiv($rem, 256);
                    $rem %= 256;
                }
                $data = chr($rem).$data;
                $value = ltrim($quot, '0');
            }
            if (strlen($data) > 8) {
                throw new IO_Matroska_Exception("unsigned integer too large");
            }
            return ($data === '') ? "\0" : $data;
        }
        if ($value < 0) {
            throw new IO_Matroska_Exception("negative value for unsigned integer:$value");
        }
        $data = ltrim(pack('J', $value), "\0");
        return ($data === '') ? "\0" : $data;
    }
    static function encodeSigned($value) {
        $data = pack('J', $value);
        // remove redundant sign extension bytes
        while (strlen($data) > 1) {
            $b0 = ord($data[0]);
            $b1 = ord($data[1]);
            if ((($b0 === 0x00) && (($b1 & 0x80) === 0)) ||
                (($b0 === 0xFF) && (($b1 & 0x80) !== 0))) {
                $data = substr($data, 1);
            } else {
                break;
            }
        }
        return $data;
    }
    static function encodeFloat($value, $length = 8) {
        if ($length === 4) {
            return pack('G', $value);
        }
        return pack('E', $value);
    }
}
