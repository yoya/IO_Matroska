<?php
/*
  IO_Matroska_Schema class
  (c) 2017/07/24- yoya@awm.jp
  ref) RFC 8794 (EBML), RFC 9559 (Matroska)
       https://www.webmproject.org/docs/container/
*/

class IO_Matroska_Schema {
    /*
     * name => array(id, type, parents)
     *   type: master, uint, int, float, string, utf8, date, binary
     *   parents: parent element names. '' is the top level, '*' is anywhere.
     */
    static $elements = array(
        // EBML header
        'EBML' => array(0x1A45DFA3, 'master', ''),
        'EBMLVersion' => array(0x4286, 'uint', 'EBML'),
        'EBMLReadVersion' => array(0x42F7, 'uint', 'EBML'),
        'EBMLMaxIDLength' => array(0x42F2, 'uint', 'EBML'),
        'EBMLMaxSizeLength' => array(0x42F3, 'uint', 'EBML'),
        'DocType' => array(0x4282, 'string', 'EBML'),
        'DocTypeVersion' => array(0x4287, 'uint', 'EBML'),
        'DocTypeReadVersion' => array(0x4285, 'uint', 'EBML'),
        'DocTypeExtension' => array(0x4281, 'master', 'EBML'),
        'DocTypeExtensionName' => array(0x4283, 'string', 'DocTypeExtension'),
        'DocTypeExtensionVersion' => array(0x4284, 'uint', 'DocTypeExtension'),
        // global
        'Void' => array(0xEC, 'binary', '*'),
        'CRC-32' => array(0xBF, 'binary', '*'),
        // Segment
        'Segment' => array(0x18538067, 'master', ''),
        // SeekHead
        'SeekHead' => array(0x114D9B74, 'master', 'Segment'),
        'Seek' => array(0x4DBB, 'master', 'SeekHead'),
        'SeekID' => array(0x53AB, 'binary', 'Seek'),
        'SeekPosition' => array(0x53AC, 'uint', 'Seek'),
        // Info
        'Info' => array(0x1549A966, 'master', 'Segment'),
        'SegmentUUID' => array(0x73A4, 'binary', 'Info'),
        'SegmentFilename' => array(0x7384, 'utf8', 'Info'),
        'PrevUUID' => array(0x3CB923, 'binary', 'Info'),
        'PrevFilename' => array(0x3C83AB, 'utf8', 'Info'),
        'NextUUID' => array(0x3EB923, 'binary', 'Info'),
        'NextFilename' => array(0x3E83BB, 'utf8', 'Info'),
        'SegmentFamily' => array(0x4444, 'binary', 'Info'),
        'ChapterTranslate' => array(0x6924, 'master', 'Info'),
        'ChapterTranslateID' => array(0x69A5, 'binary', 'ChapterTranslate'),
        'ChapterTranslateCodec' => array(0x69BF, 'uint', 'ChapterTranslate'),
        'ChapterTranslateEditionUID' => array(0x69FC, 'uint', 'ChapterTranslate'),
        'TimestampScale' => array(0x2AD7B1, 'uint', 'Info'),
        'Duration' => array(0x4489, 'float', 'Info'),
        'DateUTC' => array(0x4461, 'date', 'Info'),
        'Title' => array(0x7BA9, 'utf8', 'Info'),
        'MuxingApp' => array(0x4D80, 'utf8', 'Info'),
        'WritingApp' => array(0x5741, 'utf8', 'Info'),
        // Cluster
        'Cluster' => array(0x1F43B675, 'master', 'Segment'),
        'Timestamp' => array(0xE7, 'uint', 'Cluster'),
        'SilentTracks' => array(0x5854, 'master', 'Cluster'),
        'SilentTrackNumber' => array(0x58D7, 'uint', 'SilentTracks'),
        'Position' => array(0xA7, 'uint', 'Cluster'),
        'PrevSize' => array(0xAB, 'uint', 'Cluster'),
        'SimpleBlock' => array(0xA3, 'binary', 'Cluster'),
        'BlockGroup' => array(0xA0, 'master', 'Cluster'),
        'Block' => array(0xA1, 'binary', 'BlockGroup'),
        'BlockVirtual' => array(0xA2, 'binary', 'BlockGroup'),
        'BlockAdditions' => array(0x75A1, 'master', 'BlockGroup'),
        'BlockMore' => array(0xA6, 'master', 'BlockAdditions'),
        'BlockAdditional' => array(0xA5, 'binary', 'BlockMore'),
        'BlockAddID' => array(0xEE, 'uint', 'BlockMore'),
        'BlockDuration' => array(0x9B, 'uint', 'BlockGroup'),
        'ReferencePriority' => array(0xFA, 'uint', 'BlockGroup'),
        'ReferenceBlock' => array(0xFB, 'int', 'BlockGroup'),
        'ReferenceVirtual' => array(0xFD, 'int', 'BlockGroup'),
        'CodecState' => array(0xA4, 'binary', 'BlockGroup'),
        'DiscardPadding' => array(0x75A2, 'int', 'BlockGroup'),
        'Slices' => array(0x8E, 'master', 'BlockGroup'),
        'TimeSlice' => array(0xE8, 'master', 'Slices'),
        'LaceNumber' => array(0xCC, 'uint', 'TimeSlice'),
        'EncryptedBlock' => array(0xAF, 'binary', 'Cluster'),
        // Tracks
        'Tracks' => array(0x1654AE6B, 'master', 'Segment'),
        'TrackEntry' => array(0xAE, 'master', 'Tracks'),
        'TrackNumber' => array(0xD7, 'uint', 'TrackEntry'),
        'TrackUID' => array(0x73C5, 'uint', 'TrackEntry'),
        'TrackType' => array(0x83, 'uint', 'TrackEntry'),
        'FlagEnabled' => array(0xB9, 'uint', 'TrackEntry'),
        'FlagDefault' => array(0x88, 'uint', 'TrackEntry'),
        'FlagForced' => array(0x55AA, 'uint', 'TrackEntry'),
        'FlagHearingImpaired' => array(0x55AB, 'uint', 'TrackEntry'),
        'FlagVisualImpaired' => array(0x55AC, 'uint', 'TrackEntry'),
        'FlagTextDescriptions' => array(0x55AD, 'uint', 'TrackEntry'),
        'FlagOriginal' => array(0x55AE, 'uint', 'TrackEntry'),
        'FlagCommentary' => array(0x55AF, 'uint', 'TrackEntry'),
        'FlagLacing' => array(0x9C, 'uint', 'TrackEntry'),
        'MinCache' => array(0x6DE7, 'uint', 'TrackEntry'),
        'MaxCache' => array(0x6DF8, 'uint', 'TrackEntry'),
        'DefaultDuration' => array(0x23E383, 'uint', 'TrackEntry'),
        'DefaultDecodedFieldDuration' => array(0x234E7A, 'uint', 'TrackEntry'),
        'TrackTimestampScale' => array(0x23314F, 'float', 'TrackEntry'),
        'TrackOffset' => array(0x537F, 'int', 'TrackEntry'),
        'MaxBlockAdditionID' => array(0x55EE, 'uint', 'TrackEntry'),
        'BlockAdditionMapping' => array(0x41E4, 'master', 'TrackEntry'),
        'BlockAddIDValue' => array(0x41F0, 'uint', 'BlockAdditionMapping'),
        'BlockAddIDName' => array(0x41A4, 'string', 'BlockAdditionMapping'),
        'BlockAddIDType' => array(0x41E7, 'uint', 'BlockAdditionMapping'),
        'BlockAddIDExtraData' => array(0x41ED, 'binary', 'BlockAdditionMapping'),
        'Name' => array(0x536E, 'utf8', 'TrackEntry'),
        'Language' => array(0x22B59C, 'string', 'TrackEntry'),
        'LanguageBCP47' => array(0x22B59D, 'string', 'TrackEntry'),
        'CodecID' => array(0x86, 'string', 'TrackEntry'),
        'CodecPrivate' => array(0x63A2, 'binary', 'TrackEntry'),
        'CodecName' => array(0x258688, 'utf8', 'TrackEntry'),
        'AttachmentLink' => array(0x7446, 'uint', 'TrackEntry'),
        'CodecSettings' => array(0x3A9697, 'utf8', 'TrackEntry'),
        'CodecInfoURL' => array(0x3B4040, 'string', 'TrackEntry'),
        'CodecDownloadURL' => array(0x26B240, 'string', 'TrackEntry'),
        'CodecDecodeAll' => array(0xAA, 'uint', 'TrackEntry'),
        'TrackOverlay' => array(0x6FAB, 'uint', 'TrackEntry'),
        'CodecDelay' => array(0x56AA, 'uint', 'TrackEntry'),
        'SeekPreRoll' => array(0x56BB, 'uint', 'TrackEntry'),
        'TrackTranslate' => array(0x6624, 'master', 'TrackEntry'),
        'TrackTranslateTrackID' => array(0x66A5, 'binary', 'TrackTranslate'),
        'TrackTranslateCodec' => array(0x66BF, 'uint', 'TrackTranslate'),
        'TrackTranslateEditionUID' => array(0x66FC, 'uint', 'TrackTranslate'),
        // Video
        'Video' => array(0xE0, 'master', 'TrackEntry'),
        'FlagInterlaced' => array(0x9A, 'uint', 'Video'),
        'FieldOrder' => array(0x9D, 'uint', 'Video'),
        'StereoMode' => array(0x53B8, 'uint', 'Video'),
        'AlphaMode' => array(0x53C0, 'uint', 'Video'),
        'OldStereoMode' => array(0x53B9, 'uint', 'Video'),
        'PixelWidth' => array(0xB0, 'uint', 'Video'),
        'PixelHeight' => array(0xBA, 'uint', 'Video'),
        'PixelCropBottom' => array(0x54AA, 'uint', 'Video'),
        'PixelCropTop' => array(0x54BB, 'uint', 'Video'),
        'PixelCropLeft' => array(0x54CC, 'uint', 'Video'),
        'PixelCropRight' => array(0x54DD, 'uint', 'Video'),
        'DisplayWidth' => array(0x54B0, 'uint', 'Video'),
        'DisplayHeight' => array(0x54BA, 'uint', 'Video'),
        'DisplayUnit' => array(0x54B2, 'uint', 'Video'),
        'AspectRatioType' => array(0x54B3, 'uint', 'Video'),
        'UncompressedFourCC' => array(0x2EB524, 'binary', 'Video'),
        'GammaValue' => array(0x2FB523, 'float', 'Video'),
        'FrameRate' => array(0x2383E3, 'float', 'Video'),
        'Colour' => array(0x55B0, 'master', 'Video'),
        'MatrixCoefficients' => array(0x55B1, 'uint', 'Colour'),
        'BitsPerChannel' => array(0x55B2, 'uint', 'Colour'),
        'ChromaSubsamplingHorz' => array(0x55B3, 'uint', 'Colour'),
        'ChromaSubsamplingVert' => array(0x55B4, 'uint', 'Colour'),
        'CbSubsamplingHorz' => array(0x55B5, 'uint', 'Colour'),
        'CbSubsamplingVert' => array(0x55B6, 'uint', 'Colour'),
        'ChromaSitingHorz' => array(0x55B7, 'uint', 'Colour'),
        'ChromaSitingVert' => array(0x55B8, 'uint', 'Colour'),
        'Range' => array(0x55B9, 'uint', 'Colour'),
        'TransferCharacteristics' => array(0x55BA, 'uint', 'Colour'),
        'Primaries' => array(0x55BB, 'uint', 'Colour'),
        'MaxCLL' => array(0x55BC, 'uint', 'Colour'),
        'MaxFALL' => array(0x55BD, 'uint', 'Colour'),
        'MasteringMetadata' => array(0x55D0, 'master', 'Colour'),
        'PrimaryRChromaticityX' => array(0x55D1, 'float', 'MasteringMetadata'),
        'PrimaryRChromaticityY' => array(0x55D2, 'float', 'MasteringMetadata'),
        'PrimaryGChromaticityX' => array(0x55D3, 'float', 'MasteringMetadata'),
        'PrimaryGChromaticityY' => array(0x55D4, 'float', 'MasteringMetadata'),
        'PrimaryBChromaticityX' => array(0x55D5, 'float', 'MasteringMetadata'),
        'PrimaryBChromaticityY' => array(0x55D6, 'float', 'MasteringMetadata'),
        'WhitePointChromaticityX' => array(0x55D7, 'float', 'MasteringMetadata'),
        'WhitePointChromaticityY' => array(0x55D8, 'float', 'MasteringMetadata'),
        'LuminanceMax' => array(0x55D9, 'float', 'MasteringMetadata'),
        'LuminanceMin' => array(0x55DA, 'float', 'MasteringMetadata'),
        'Projection' => array(0x7670, 'master', 'Video'),
        'ProjectionType' => array(0x7671, 'uint', 'Projection'),
        'ProjectionPrivate' => array(0x7672, 'binary', 'Projection'),
        'ProjectionPoseYaw' => array(0x7673, 'float', 'Projection'),
        'ProjectionPosePitch' => array(0x7674, 'float', 'Projection'),
        'ProjectionPoseRoll' => array(0x7675, 'float', 'Projection'),
        // Audio
        'Audio' => array(0xE1, 'master', 'TrackEntry'),
        'SamplingFrequency' => array(0xB5, 'float', 'Audio'),
        'OutputSamplingFrequency' => array(0x78B5, 'float', 'Audio'),
        'Channels' => array(0x9F, 'uint', 'Audio'),
        'ChannelPositions' => array(0x7D7B, 'binary', 'Audio'),
        'BitDepth' => array(0x6264, 'uint', 'Audio'),
        'Emphasis' => array(0x52F1, 'uint', 'Audio'),
        // TrackOperation
        'TrackOperation' => array(0xE2, 'master', 'TrackEntry'),
        'TrackCombinePlanes' => array(0xE3, 'master', 'TrackOperation'),
        'TrackPlane' => array(0xE4, 'master', 'TrackCombinePlanes'),
        'TrackPlaneUID' => array(0xE5, 'uint', 'TrackPlane'),
        'TrackPlaneType' => array(0xE6, 'uint', 'TrackPlane'),
        'TrackJoinBlocks' => array(0xE9, 'master', 'TrackOperation'),
        'TrackJoinUID' => array(0xED, 'uint', 'TrackJoinBlocks'),
        // ContentEncodings
        'ContentEncodings' => array(0x6D80, 'master', 'TrackEntry'),
        'ContentEncoding' => array(0x6240, 'master', 'ContentEncodings'),
        'ContentEncodingOrder' => array(0x5031, 'uint', 'ContentEncoding'),
        'ContentEncodingScope' => array(0x5032, 'uint', 'ContentEncoding'),
        'ContentEncodingType' => array(0x5033, 'uint', 'ContentEncoding'),
        'ContentCompression' => array(0x5034, 'master', 'ContentEncoding'),
        'ContentCompAlgo' => array(0x4254, 'uint', 'ContentCompression'),
        'ContentCompSettings' => array(0x4255, 'binary', 'ContentCompression'),
        'ContentEncryption' => array(0x5035, 'master', 'ContentEncoding'),
        'ContentEncAlgo' => array(0x47E1, 'uint', 'ContentEncryption'),
        'ContentEncKeyID' => array(0x47E2, 'binary', 'ContentEncryption'),
        'ContentEncAESSettings' => array(0x47E7, 'master', 'ContentEncryption'),
        'AESSettingsCipherMode' => array(0x47E8, 'uint', 'ContentEncAESSettings'),
        'ContentSignature' => array(0x47E3, 'binary', 'ContentEncryption'),
        'ContentSigKeyID' => array(0x47E4, 'binary', 'ContentEncryption'),
        'ContentSigAlgo' => array(0x47E5, 'uint', 'ContentEncryption'),
        'ContentSigHashAlgo' => array(0x47E6, 'uint', 'ContentEncryption'),
        // Cues
        'Cues' => array(0x1C53BB6B, 'master', 'Segment'),
        'CuePoint' => array(0xBB, 'master', 'Cues'),
        'CueTime' => array(0xB3, 'uint', 'CuePoint'),
        'CueTrackPositions' => array(0xB7, 'master', 'CuePoint'),
        'CueTrack' => array(0xF7, 'uint', 'CueTrackPositions'),
        'CueClusterPosition' => array(0xF1, 'uint', 'CueTrackPositions'),
        'CueRelativePosition' => array(0xF0, 'uint', 'CueTrackPositions'),
        'CueDuration' => array(0xB2, 'uint', 'CueTrackPositions'),
        'CueBlockNumber' => array(0x5378, 'uint', 'CueTrackPositions'),
        'CueCodecState' => array(0xEA, 'uint', 'CueTrackPositions'),
        'CueReference' => array(0xDB, 'master', 'CueTrackPositions'),
        'CueRefTime' => array(0x96, 'uint', 'CueReference'),
        'CueRefCluster' => array(0x97, 'uint', 'CueReference'),
        'CueRefNumber' => array(0x535F, 'uint', 'CueReference'),
        'CueRefCodecState' => array(0xEB, 'uint', 'CueReference'),
        // Attachments
        'Attachments' => array(0x1941A469, 'master', 'Segment'),
        'AttachedFile' => array(0x61A7, 'master', 'Attachments'),
        'FileDescription' => array(0x467E, 'utf8', 'AttachedFile'),
        'FileName' => array(0x466E, 'utf8', 'AttachedFile'),
        'FileMediaType' => array(0x4660, 'string', 'AttachedFile'),
        'FileData' => array(0x465C, 'binary', 'AttachedFile'),
        'FileUID' => array(0x46AE, 'uint', 'AttachedFile'),
        'FileReferral' => array(0x4675, 'binary', 'AttachedFile'),
        'FileUsedStartTime' => array(0x4661, 'uint', 'AttachedFile'),
        'FileUsedEndTime' => array(0x4662, 'uint', 'AttachedFile'),
        // Chapters
        'Chapters' => array(0x1043A770, 'master', 'Segment'),
        'EditionEntry' => array(0x45B9, 'master', 'Chapters'),
        'EditionUID' => array(0x45BC, 'uint', 'EditionEntry'),
        'EditionFlagHidden' => array(0x45BD, 'uint', 'EditionEntry'),
        'EditionFlagDefault' => array(0x45DB, 'uint', 'EditionEntry'),
        'EditionFlagOrdered' => array(0x45DD, 'uint', 'EditionEntry'),
        'EditionDisplay' => array(0x4520, 'master', 'EditionEntry'),
        'EditionString' => array(0x4521, 'utf8', 'EditionDisplay'),
        'EditionLanguageIETF' => array(0x45E4, 'string', 'EditionDisplay'),
        'ChapterAtom' => array(0xB6, 'master', array('EditionEntry', 'ChapterAtom')),
        'ChapterUID' => array(0x73C4, 'uint', 'ChapterAtom'),
        'ChapterStringUID' => array(0x5654, 'utf8', 'ChapterAtom'),
        'ChapterTimeStart' => array(0x91, 'uint', 'ChapterAtom'),
        'ChapterTimeEnd' => array(0x92, 'uint', 'ChapterAtom'),
        'ChapterFlagHidden' => array(0x98, 'uint', 'ChapterAtom'),
        'ChapterFlagEnabled' => array(0x4598, 'uint', 'ChapterAtom'),
        'ChapterSegmentUUID' => array(0x6E67, 'binary', 'ChapterAtom'),
        'ChapterSkipType' => array(0x4588, 'uint', 'ChapterAtom'),
        'ChapterSegmentEditionUID' => array(0x6EBC, 'uint', 'ChapterAtom'),
        'ChapterPhysicalEquiv' => array(0x63C3, 'uint', 'ChapterAtom'),
        'ChapterTrack' => array(0x8F, 'master', 'ChapterAtom'),
        'ChapterTrackUID' => array(0x89, 'uint', 'ChapterTrack'),
        'ChapterDisplay' => array(0x80, 'master', 'ChapterAtom'),
        'ChapString' => array(0x85, 'utf8', 'ChapterDisplay'),
        'ChapLanguage' => array(0x437C, 'string', 'ChapterDisplay'),
        'ChapLanguageBCP47' => array(0x437D, 'string', 'ChapterDisplay'),
        'ChapCountry' => array(0x437E, 'string', 'ChapterDisplay'),
        'ChapProcess' => array(0x6944, 'master', 'ChapterAtom'),
        'ChapProcessCodecID' => array(0x6955, 'uint', 'ChapProcess'),
        'ChapProcessPrivate' => array(0x450D, 'binary', 'ChapProcess'),
        'ChapProcessCommand' => array(0x6911, 'master', 'ChapProcess'),
        'ChapProcessTime' => array(0x6922, 'uint', 'ChapProcessCommand'),
        'ChapProcessData' => array(0x6933, 'binary', 'ChapProcessCommand'),
        // Tags
        'Tags' => array(0x1254C367, 'master', 'Segment'),
        'Tag' => array(0x7373, 'master', 'Tags'),
        'Targets' => array(0x63C0, 'master', 'Tag'),
        'TargetTypeValue' => array(0x68CA, 'uint', 'Targets'),
        'TargetType' => array(0x63CA, 'string', 'Targets'),
        'TagTrackUID' => array(0x63C5, 'uint', 'Targets'),
        'TagEditionUID' => array(0x63C9, 'uint', 'Targets'),
        'TagChapterUID' => array(0x63C4, 'uint', 'Targets'),
        'TagAttachmentUID' => array(0x63C6, 'uint', 'Targets'),
        'SimpleTag' => array(0x67C8, 'master', array('Tag', 'SimpleTag')),
        'TagName' => array(0x45A3, 'utf8', 'SimpleTag'),
        'TagLanguage' => array(0x447A, 'string', 'SimpleTag'),
        'TagLanguageBCP47' => array(0x447B, 'string', 'SimpleTag'),
        'TagDefault' => array(0x4484, 'uint', 'SimpleTag'),
        'TagDefaultBogus' => array(0x44B4, 'uint', 'SimpleTag'),
        'TagString' => array(0x4487, 'utf8', 'SimpleTag'),
        'TagBinary' => array(0x4485, 'binary', 'SimpleTag'),
    );
    static $idTable = null;

    /*
     * return array('name' => , 'type' => , 'parents' => array()) or null
     */
    static function getByID($id) {
        if (is_null(self::$idTable)) {
            self::$idTable = array();
            foreach (self::$elements as $name => $def) {
                self::$idTable[$def[0]] = $name;
            }
        }
        if (! isset(self::$idTable[$id])) {
            return null;
        }
        return self::getByName(self::$idTable[$id]);
    }
    static function getByName($name) {
        if (! isset(self::$elements[$name])) {
            return null;
        }
        $def = self::$elements[$name];
        return array('id' => $def[0], 'name' => $name, 'type' => $def[1],
                     'parents' => (array) $def[2]);
    }
    /*
     * whether the element ($id) can be a child of $parentName.
     * unknown element IDs are accepted.
     */
    static function isChildOf($id, $parentName) {
        $def = self::getByID($id);
        if (is_null($def)) {
            return true;
        }
        if ($def['parents'] === array('*')) {
            return true;
        }
        return in_array($parentName, $def['parents'], true);
    }
}
