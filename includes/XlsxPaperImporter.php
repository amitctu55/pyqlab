<?php
declare(strict_types=1);

/**
 * Bilingual XLSX / CSV Paper Importer with Embedded Image Extraction for PYQLAB.
 * Supports all 26 columns of the UPSC_2011_CSAT / pyqlab_v2 spreadsheet schema.
 * Uses PhpSpreadsheet if installed, otherwise falls back to pure-PHP ZIP + SimpleXML.
 */

class XlsxPaperImporter
{
    public const EXPECTED_COLUMNS = [
        'question_no', 'paper_year', 'sub_exam', 'subject', 'question_type',
        'has_passage', 'passage_id', 'passage_en', 'passage_hi',
        'has_image', 'image_description_or_ref', 'embedded_image',
        'question_en', 'question_hi',
        'option_a_en', 'option_a_hi', 'option_b_en', 'option_b_hi',
        'option_c_en', 'option_c_hi', 'option_d_en', 'option_d_hi',
        'correct_answer', 'explanation_en', 'explanation_hi', 'notes',
    ];

    /**
     * Read all ZIP entries from an .xlsx file (ZipArchive if available, else pure-PHP PKZIP reader).
     *
     * @return array<string, string> Map of relative ZIP path => raw binary contents
     */
    public static function extractZipEntries(string $filePath): array
    {
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) !== true) {
                throw new RuntimeException('Unable to open XLSX archive.');
            }
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $data = $zip->getFromIndex($i);
                if ($data !== false) {
                    $entries[$name] = $data;
                }
            }
            $zip->close();
            return $entries;
        }

        // Pure-PHP PKZIP reader using Central Directory (handles Data Descriptor bit 3)
        $blob = @file_get_contents($filePath);
        if ($blob === false || strlen($blob) < 22) {
            throw new RuntimeException('Unable to read XLSX file.');
        }

        $eocdPos = strrpos($blob, "PK\x05\x06");
        if ($eocdPos === false) {
            throw new RuntimeException('Invalid XLSX (ZIP EOCD signature not found).');
        }
        $eocd = unpack('vdisk/vcdDisk/vcdEntries/vtotalEntries/VcdSize/VcdOffset', substr($blob, $eocdPos + 4, 16));
        $cdOffset = (int) $eocd['cdOffset'];
        $totalEntries = (int) $eocd['totalEntries'];

        $entries = [];
        $pos = $cdOffset;
        for ($i = 0; $i < $totalEntries; $i++) {
            if (substr($blob, $pos, 4) !== "PK\x01\x02") {
                break;
            }
            $hdr = unpack(
                'vverMade/vverNeed/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
                substr($blob, $pos + 4, 42)
            );
            $name = substr($blob, $pos + 46, (int) $hdr['nameLen']);
            $pos += 46 + (int) $hdr['nameLen'] + (int) $hdr['extraLen'] + (int) $hdr['commentLen'];

            $lOff = (int) $hdr['localOffset'];
            if (substr($blob, $lOff, 4) !== "PK\x03\x04") {
                continue;
            }
            $lh = unpack('vver/vflags/vmethod/vmtime/vmdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen', substr($blob, $lOff + 4, 26));
            $dataStart = $lOff + 30 + (int) $lh['nameLen'] + (int) $lh['extraLen'];
            $compData = substr($blob, $dataStart, (int) $hdr['compSize']);

            $method = (int) $hdr['method'];
            if ($method === 0) {
                $entries[$name] = $compData;
            } elseif ($method === 8 && function_exists('gzinflate')) {
                $raw = @gzinflate($compData);
                if ($raw !== false) {
                    $entries[$name] = $raw;
                }
            }
        }
        return $entries;
    }

    /**
     * Convert Excel column letters (e.g., "A", "Z", "AA") to 0-based index.
     */
    private static function colLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - 64);
        }
        return $idx - 1;
    }

    /**
     * Parse XLSX or CSV into normalized 26-column rows + extract embedded images to /uploads/questions/{year}/.
     *
     * @return array{rows: array<int, array<string, mixed>>, warnings: array<int, string>, extracted_images: int}
     */
    public static function parseSpreadsheet(
        string $filePath,
        string $ext,
        int $paperYear,
        bool $saveImages = true,
        string $baseDir = ''
    ): array {
        $ext = strtolower($ext);
        if ($baseDir === '') {
            $baseDir = dirname(__DIR__);
        }

        if ($ext === 'csv') {
            return self::parseCsvFile($filePath);
        }
        if ($ext !== 'xlsx') {
            throw new RuntimeException('Unsupported file format. Upload .xlsx or .csv.');
        }

        if (class_exists('\\PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            return self::parseWithPhpSpreadsheet($filePath, $paperYear, $saveImages, $baseDir);
        }

        return self::parseXlsxPurePhp($filePath, $paperYear, $saveImages, $baseDir);
    }

    private static function parseCsvFile(string $filePath): array
    {
        $fh = @fopen($filePath, 'rb');
        if (!$fh) {
            throw new RuntimeException('Unable to read uploaded CSV file.');
        }
        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }
        $header = fgetcsv($fh);
        if (!is_array($header)) {
            fclose($fh);
            throw new RuntimeException('Empty CSV file.');
        }
        $colMap = [];
        foreach ($header as $i => $h) {
            $colMap[strtolower(trim((string) $h))] = $i;
        }
        $rawRows = [];
        $rowNum = 1;
        while (($line = fgetcsv($fh)) !== false) {
            $rowNum++;
            $assoc = ['_row_num' => $rowNum];
            foreach ($colMap as $colName => $idx) {
                if ($colName !== '') {
                    $assoc[$colName] = isset($line[$idx]) ? trim((string) $line[$idx]) : '';
                }
            }
            foreach (self::EXPECTED_COLUMNS as $col) {
                if (!array_key_exists($col, $assoc)) {
                    $assoc[$col] = '';
                }
            }
            if ($assoc['question_en'] === '' && $assoc['question_hi'] === '' && $assoc['question_no'] === '') {
                continue;
            }
            $rawRows[] = $assoc;
        }
        fclose($fh);
        return self::normalizeParsedRows($rawRows, []);
    }

    private static function parseWithPhpSpreadsheet(string $filePath, int $paperYear, bool $saveImages, string $baseDir): array
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestDataRow();
        $highestColIdx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        $header = [];
        for ($c = 1; $c <= $highestColIdx; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $header[$c] = strtolower(trim((string) $sheet->getCell($colLetter . '1')->getValue()));
        }

        // Extract embedded images mapped by 1-based row number
        $imagesByRow = [];
        $extractedCount = 0;
        if ($saveImages) {
            $destDir = $baseDir . '/uploads/questions/' . $paperYear;
            if (!is_dir($destDir)) {
                @mkdir($destDir, 0755, true);
            }
            foreach ($sheet->getDrawingCollection() as $drawing) {
                $coords = $drawing->getCoordinates();
                if (!preg_match('/^([A-Z]+)(\d+)$/i', $coords, $m)) {
                    continue;
                }
                $rNum = (int) $m[2];
                $imgBytes = null;
                $imgExt = 'png';
                if ($drawing instanceof \PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing) {
                    ob_start();
                    call_user_func($drawing->getRenderingFunction(), $drawing->getImageResource());
                    $imgBytes = ob_get_clean();
                    $mime = $drawing->getMimeType();
                    $imgExt = match ($mime) {
                        'image/jpeg' => 'jpg',
                        'image/webp' => 'webp',
                        default => 'png',
                    };
                } elseif (method_exists($drawing, 'getPath')) {
                    $srcPath = $drawing->getPath();
                    $imgBytes = @file_get_contents($srcPath);
                    $imgExt = strtolower((string) pathinfo($srcPath, PATHINFO_EXTENSION)) ?: 'png';
                }
                if ($imgBytes) {
                    $fname = 'q_row' . $rNum . '_' . substr(md5($coords . strlen($imgBytes)), 0, 8) . '.' . $imgExt;
                    if (@file_put_contents($destDir . '/' . $fname, $imgBytes) !== false) {
                        $imagesByRow[$rNum] = 'uploads/questions/' . $paperYear . '/' . $fname;
                        $extractedCount++;
                    }
                }
            }
        }

        $rawRows = [];
        for ($r = 2; $r <= $highestRow; $r++) {
            $assoc = ['_row_num' => $r];
            foreach ($header as $c => $colName) {
                if ($colName === '') {
                    continue;
                }
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                $assoc[$colName] = trim((string) $sheet->getCell($colLetter . $r)->getFormattedValue());
            }
            if (($assoc['question_en'] ?? '') === '' && ($assoc['question_hi'] ?? '') === '' && ($assoc['question_no'] ?? '') === '') {
                continue;
            }
            if (isset($imagesByRow[$r])) {
                $assoc['_extracted_image_path'] = $imagesByRow[$r];
            }
            $rawRows[] = $assoc;
        }

        $res = self::normalizeParsedRows($rawRows, $imagesByRow);
        $res['extracted_images'] = $extractedCount;
        return $res;
    }

    private static function parseXlsxPurePhp(string $filePath, int $paperYear, bool $saveImages, string $baseDir): array
    {
        $entries = self::extractZipEntries($filePath);
        if (empty($entries['xl/workbook.xml'])) {
            throw new RuntimeException('Invalid XLSX: missing xl/workbook.xml.');
        }

        // 1. Shared Strings
        $sharedStrings = [];
        if (!empty($entries['xl/sharedStrings.xml'])) {
            $ssXml = @simplexml_load_string($entries['xl/sharedStrings.xml']);
            if ($ssXml) {
                foreach ($ssXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $buf = '';
                        foreach ($si->r as $run) {
                            $buf .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $buf;
                    }
                }
            }
        }

        // 2. First Sheet Path
        $sheetPath = 'xl/worksheets/sheet1.xml';
        if (!isset($entries[$sheetPath])) {
            foreach (array_keys($entries) as $k) {
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $k)) {
                    $sheetPath = $k;
                    break;
                }
            }
        }
        if (empty($entries[$sheetPath])) {
            throw new RuntimeException('No worksheet XML found inside XLSX.');
        }

        // 3. Extract Embedded Images from xl/drawings/drawing*.xml
        $imagesByRow = [];
        $extractedCount = 0;
        $drawingRels = [];
        foreach ($entries as $name => $content) {
            if (preg_match('#^xl/drawings/_rels/(drawing\d+\.xml)\.rels$#', $name, $m)) {
                $relXml = @simplexml_load_string($content);
                if ($relXml) {
                    foreach ($relXml->Relationship as $rel) {
                        $id = (string) ($rel['Id'] ?? '');
                        $target = (string) ($rel['Target'] ?? '');
                        $resolved = ltrim(str_replace('../', 'xl/', $target), '/');
                        if (!str_starts_with($resolved, 'xl/')) {
                            $resolved = 'xl/drawings/' . $resolved;
                        }
                        $drawingRels[$m[1]][$id] = $resolved;
                    }
                }
            }
        }

        foreach ($entries as $name => $content) {
            if (!preg_match('#^xl/drawings/(drawing\d+\.xml)$#', $name, $m)) {
                continue;
            }
            $dFile = $m[1];
            $dXml = @simplexml_load_string($content);
            if (!$dXml) {
                continue;
            }
            $ns = $dXml->getNamespaces(true);
            $xdrNs = $ns['xdr'] ?? 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing';
            $aNs = $ns['a'] ?? 'http://schemas.openxmlformats.org/drawingml/2006/main';
            $rNs = $ns['r'] ?? 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

            $anchors = [];
            foreach ($dXml->children($xdrNs) as $childName => $anchor) {
                if (in_array($childName, ['twoCellAnchor', 'oneCellAnchor'], true)) {
                    $anchors[] = $anchor;
                }
            }
            foreach ($anchors as $anchor) {
                $from = $anchor->from ?? null;
                if (!$from) {
                    continue;
                }
                $rowZero = (int) ($from->row ?? -1);
                if ($rowZero < 0) {
                    continue;
                }
                $row1 = $rowZero + 1;

                // Locate <a:blip r:embed="rIdX"/>
                $blipEmbed = '';
                $pic = $anchor->pic ?? null;
                if ($pic && isset($pic->blipFill)) {
                    $blip = $pic->blipFill->children($aNs)->blip ?? null;
                    if ($blip) {
                        $attrs = $blip->attributes($rNs);
                        $blipEmbed = (string) ($attrs['embed'] ?? '');
                    }
                }
                if ($blipEmbed === '' || empty($drawingRels[$dFile][$blipEmbed])) {
                    continue;
                }
                $mediaPath = $drawingRels[$dFile][$blipEmbed];
                if (empty($entries[$mediaPath])) {
                    continue;
                }

                if ($saveImages) {
                    $destDir = $baseDir . '/uploads/questions/' . $paperYear;
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0755, true);
                    }
                    $imgExt = strtolower((string) pathinfo($mediaPath, PATHINFO_EXTENSION)) ?: 'png';
                    $fname = 'q_row' . $row1 . '_' . substr(md5($mediaPath . $row1), 0, 8) . '.' . $imgExt;
                    if (@file_put_contents($destDir . '/' . $fname, $entries[$mediaPath]) !== false) {
                        $imagesByRow[$row1] = 'uploads/questions/' . $paperYear . '/' . $fname;
                        $extractedCount++;
                    }
                } else {
                    $imagesByRow[$row1] = basename($mediaPath);
                    $extractedCount++;
                }
            }
        }

        // 4. Parse Worksheet Rows
        $sXml = @simplexml_load_string($entries[$sheetPath]);
        if (!$sXml || !isset($sXml->sheetData)) {
            throw new RuntimeException('Unable to parse worksheet XML data.');
        }

        $header = [];
        $rawRows = [];
        foreach ($sXml->sheetData->row as $rowNode) {
            $rNum = (int) ($rowNode['r'] ?? 0);
            $cells = [];
            foreach ($rowNode->c as $cNode) {
                $ref = (string) ($cNode['r'] ?? '');
                if (!preg_match('/^([A-Z]+)\d+$/i', $ref, $cm)) {
                    continue;
                }
                $colIdx = self::colLettersToIndex($cm[1]);
                $type = (string) ($cNode['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $sIdx = (int) ($cNode->v ?? -1);
                    $val = $sharedStrings[$sIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cNode->is->t ?? '');
                } else {
                    $val = (string) ($cNode->v ?? '');
                }
                $cells[$colIdx] = trim($val);
            }

            if ($rNum === 1) {
                foreach ($cells as $idx => $hName) {
                    $header[$idx] = strtolower(trim($hName));
                }
                continue;
            }

            $assoc = ['_row_num' => $rNum];
            foreach ($header as $idx => $colName) {
                if ($colName !== '') {
                    $assoc[$colName] = $cells[$idx] ?? '';
                }
            }
            if (($assoc['question_en'] ?? '') === '' && ($assoc['question_hi'] ?? '') === '' && ($assoc['question_no'] ?? '') === '') {
                continue;
            }
            if (isset($imagesByRow[$rNum])) {
                $assoc['_extracted_image_path'] = $imagesByRow[$rNum];
            }
            $rawRows[] = $assoc;
        }

        $res = self::normalizeParsedRows($rawRows, $imagesByRow);
        $res['extracted_images'] = $extractedCount;
        return $res;
    }

    private static function normalizeParsedRows(array $rawRows, array $imagesByRow): array
    {
        $rows = [];
        $warnings = [];
        $passageCache = [];

        foreach ($rawRows as $r) {
            $rowNum = (int) ($r['_row_num'] ?? 0);
            $qNo = trim((string) ($r['question_no'] ?? ''));
            $hasPassage = strtoupper(trim((string) ($r['has_passage'] ?? 'NO'))) === 'YES';
            $passageId = trim((string) ($r['passage_id'] ?? ''));
            $passageEn = trim((string) ($r['passage_en'] ?? ''));
            $passageHi = trim((string) ($r['passage_hi'] ?? ''));

            if ($hasPassage && $passageId !== '') {
                if ($passageEn !== '' || $passageHi !== '') {
                    $passageCache[$passageId] = ['en' => $passageEn, 'hi' => $passageHi];
                } elseif (isset($passageCache[$passageId])) {
                    $passageEn = $passageCache[$passageId]['en'];
                    $passageHi = $passageCache[$passageId]['hi'];
                }
            }

            $hasImage = strtoupper(trim((string) ($r['has_image'] ?? 'NO'))) === 'YES';
            $imgDesc = trim((string) ($r['image_description_or_ref'] ?? ''));
            $extractedImg = trim((string) ($r['_extracted_image_path'] ?? ($imagesByRow[$rowNum] ?? '')));
            $embCol = trim((string) ($r['embedded_image'] ?? ''));
            $imagePath = $extractedImg !== '' ? $extractedImg : (preg_match('#^(uploads/|https?://)#i', $embCol) ? $embCol : '');

            if ($hasImage && $imagePath === '') {
                $warnings[] = "Row {$rowNum} (Q{$qNo}): has_image=YES but no embedded image was found in the sheet.";
            }

            $rawAns = strtoupper(trim((string) (($r['correct_answer'] ?? '') !== '' ? $r['correct_answer'] : ($r['correct_option'] ?? ''))));
            $correctOpt = 'A';
            $notes = trim((string) ($r['notes'] ?? ''));
            if (preg_match('/^([A-D])\b/', $rawAns, $am)) {
                $correctOpt = $am[1];
                if (strlen($rawAns) > 1) {
                    $notes = trim(($notes !== '' ? $notes . ' | ' : '') . "Official multi-key: {$rawAns}");
                }
            } elseif ($rawAns !== '') {
                $warnings[] = "Row {$rowNum} (Q{$qNo}): Invalid correct_answer '{$rawAns}', defaulted to A.";
            }

            $qEn = trim((string) ($r['question_en'] ?? ''));
            $qHi = trim((string) ($r['question_hi'] ?? ''));
            if ($qEn === '' && $qHi === '') {
                $warnings[] = "Row {$rowNum} (Q{$qNo}): Missing both question_en and question_hi.";
            }

            $qImageCol = trim((string) (($r['question_image_en'] ?? '') !== '' ? $r['question_image_en'] : ($r['question_image'] ?? '')));
            $finalQImage = $qImageCol !== '' ? $qImageCol : $imagePath;
            $optAImg = trim((string) ($r['option_a_image'] ?? $r['opt_a_image'] ?? ''));
            $optBImg = trim((string) ($r['option_b_image'] ?? $r['opt_b_image'] ?? ''));
            $optCImg = trim((string) ($r['option_c_image'] ?? $r['opt_c_image'] ?? ''));
            $optDImg = trim((string) ($r['option_d_image'] ?? $r['opt_d_image'] ?? ''));
            $rawHasImgOpts = strtolower(trim((string) ($r['has_image_options'] ?? '')));
            $hasImageOptions = in_array($rawHasImgOpts, ['1', 'true', 'yes'], true)
                || ($optAImg !== '' || $optBImg !== '' || $optCImg !== '' || $optDImg !== '');

            if (preg_match('/exact\s+formula\/diagram\s+in\s+attached\s+pdf|\battached\s+pdf\b|\bsee\s+attached\s+pdf\b/i', $qEn)) {
                $warnings[] = "Row {$rowNum} (Q{$qNo}): Placeholder text detected (\"attached PDF\"). Replace with full question text/image before publishing.";
            }
            $bareOptCount = 0;
            foreach (['A' => 'option_a_en', 'B' => 'option_b_en', 'C' => 'option_c_en', 'D' => 'option_d_en'] as $ok => $colKey) {
                $ov = strtolower(trim((string) ($r[$colKey] ?? '')));
                $lk = strtolower($ok);
                if ($ov === "({$lk})" || $ov === $lk || $ov === "{$lk}.") {
                    $bareOptCount++;
                }
            }
            if ($bareOptCount >= 2 && !$hasImageOptions) {
                $warnings[] = "Row {$rowNum} (Q{$qNo}): Bare (a)/(b)/(c)/(d) options detected without option text or option images.";
            }

            $rows[] = [
                'row_num' => $rowNum,
                'question_no' => $qNo !== '' ? $qNo : (string) (count($rows) + 1),
                'paper_year' => (int) ($r['paper_year'] ?? 0),
                'sub_exam' => trim((string) ($r['sub_exam'] ?? '')),
                'subject' => trim((string) ($r['subject'] ?? 'General')) ?: 'General',
                'question_type' => trim((string) ($r['question_type'] ?? 'MCQ')) ?: 'MCQ',
                'has_passage' => $hasPassage ? 'YES' : 'NO',
                'passage_id' => $passageId,
                'passage_en' => $passageEn,
                'passage_hi' => $passageHi,
                'has_image' => ($hasImage || $finalQImage !== '') ? 'YES' : 'NO',
                'image_alt' => $imgDesc,
                'image_path' => $finalQImage,
                'question_image' => $finalQImage,
                'option_a_image' => $optAImg,
                'option_b_image' => $optBImg,
                'option_c_image' => $optCImg,
                'option_d_image' => $optDImg,
                'has_image_options' => $hasImageOptions ? 1 : 0,
                'question_en' => $qEn,
                'question_hi' => $qHi,
                'option_a_en' => trim((string) (($r['option_a_en'] ?? '') !== '' ? $r['option_a_en'] : ($r['opt_a_en'] ?? ''))),
                'option_a_hi' => trim((string) (($r['option_a_hi'] ?? '') !== '' ? $r['option_a_hi'] : ($r['opt_a_hi'] ?? ''))),
                'option_b_en' => trim((string) (($r['option_b_en'] ?? '') !== '' ? $r['option_b_en'] : ($r['opt_b_en'] ?? ''))),
                'option_b_hi' => trim((string) (($r['option_b_hi'] ?? '') !== '' ? $r['option_b_hi'] : ($r['opt_b_hi'] ?? ''))),
                'option_c_en' => trim((string) (($r['option_c_en'] ?? '') !== '' ? $r['option_c_en'] : ($r['opt_c_en'] ?? ''))),
                'option_c_hi' => trim((string) (($r['option_c_hi'] ?? '') !== '' ? $r['option_c_hi'] : ($r['opt_c_hi'] ?? ''))),
                'option_d_en' => trim((string) (($r['option_d_en'] ?? '') !== '' ? $r['option_d_en'] : ($r['opt_d_en'] ?? ''))),
                'option_d_hi' => trim((string) (($r['option_d_hi'] ?? '') !== '' ? $r['option_d_hi'] : ($r['opt_d_hi'] ?? ''))),
                'correct_answer' => $correctOpt,
                'explanation_en' => trim((string) ($r['explanation_en'] ?? '')),
                'explanation_hi' => trim((string) ($r['explanation_hi'] ?? '')),
                'notes' => $notes,
            ];
        }

        return ['rows' => $rows, 'warnings' => $warnings, 'extracted_images' => count($imagesByRow)];
    }

    /**
     * Insert or update parsed rows into pyq_questions inside a safe PDO transaction.
     *
     * @return array{inserted: int, updated: int, total: int}
     */
    public static function importRowsToPaper(
        PDO $pdo,
        int $ywpId,
        array $rows,
        string $mode = 'replace',
        float $posMarks = 2.00,
        float $negMarks = 0.83
    ): array {
        $pStmt = $pdo->prepare('SELECT id, exam_category_id, sub_exam_id, paper_year, paper_title FROM year_wise_papers WHERE id = ? LIMIT 1');
        $pStmt->execute([$ywpId]);
        $paper = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$paper) {
            throw new RuntimeException('Selected Year-Wise Paper not found.');
        }

        $examCatId = (int) $paper['exam_category_id'];
        $subExamId = (int) $paper['sub_exam_id'];

        $pdo->beginTransaction();
        try {
            $inserted = 0;
            $updated = 0;

            if ($mode === 'replace') {
                $pdo->prepare('DELETE FROM pyq_questions WHERE paper_id = ?')->execute([$ywpId]);
            }

            $pqCols = [];
            try {
                foreach ($pdo->query('SHOW COLUMNS FROM pyq_questions')->fetchAll(PDO::FETCH_COLUMN) as $colName) {
                    $pqCols[(string) $colName] = true;
                }
            } catch (Throwable) {}
            $hasOptImgCols = isset($pqCols['question_image'], $pqCols['option_a_image'], $pqCols['option_b_image'], $pqCols['option_c_image'], $pqCols['option_d_image'], $pqCols['has_image_options']);

            $chkStmt = $pdo->prepare('SELECT id FROM pyq_questions WHERE paper_id = ? AND question_number = ? LIMIT 1');
            $updStmt = $hasOptImgCols
                ? $pdo->prepare(
                    'UPDATE pyq_questions
                     SET exam_category_id = ?, sub_exam_id = ?, subject_name = ?, question_type = ?,
                         passage_id = ?, passage_en = ?, passage_hi = ?, has_image = ?, image_path = ?, image_alt = ?,
                         question_image = ?, option_a_image = ?, option_b_image = ?, option_c_image = ?, option_d_image = ?, has_image_options = ?,
                         question_en = ?, question_hi = ?, options_json = ?, correct_option = ?,
                         explanation_en = ?, explanation_hi = ?, marks = ?, negative_marks = ?, notes = ?, status = "published"
                     WHERE id = ?'
                )
                : $pdo->prepare(
                    'UPDATE pyq_questions
                     SET exam_category_id = ?, sub_exam_id = ?, subject_name = ?, question_type = ?,
                         passage_id = ?, passage_en = ?, passage_hi = ?, has_image = ?, image_path = ?, image_alt = ?,
                         question_en = ?, question_hi = ?, options_json = ?, correct_option = ?,
                         explanation_en = ?, explanation_hi = ?, marks = ?, negative_marks = ?, notes = ?, status = "published"
                     WHERE id = ?'
                );
            $insStmt = $hasOptImgCols
                ? $pdo->prepare(
                    'INSERT INTO pyq_questions
                        (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                         passage_id, passage_en, passage_hi, has_image, image_path, image_alt,
                         question_image, option_a_image, option_b_image, option_c_image, option_d_image, has_image_options,
                         question_en, question_hi, options_json, correct_option,
                         explanation_en, explanation_hi, marks, negative_marks, notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "published")'
                )
                : $pdo->prepare(
                    'INSERT INTO pyq_questions
                        (exam_category_id, sub_exam_id, paper_id, question_number, subject_name, question_type,
                         passage_id, passage_en, passage_hi, has_image, image_path, image_alt,
                         question_en, question_hi, options_json, correct_option,
                         explanation_en, explanation_hi, marks, negative_marks, notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "published")'
                );

            foreach ($rows as $r) {
                $optionsJson = json_encode([
                    'en' => [
                        'A' => (string) ($r['option_a_en'] ?? ''),
                        'B' => (string) ($r['option_b_en'] ?? ''),
                        'C' => (string) ($r['option_c_en'] ?? ''),
                        'D' => (string) ($r['option_d_en'] ?? ''),
                    ],
                    'hi' => [
                        'A' => (string) ($r['option_a_hi'] ?? ''),
                        'B' => (string) ($r['option_b_hi'] ?? ''),
                        'C' => (string) ($r['option_c_hi'] ?? ''),
                        'D' => (string) ($r['option_d_hi'] ?? ''),
                    ],
                ], JSON_UNESCAPED_UNICODE);

                $qNo = mb_substr(trim((string) $r['question_no']), 0, 20);
                $subj = mb_substr(trim((string) ($r['subject'] ?? 'General')), 0, 100);
                $qType = mb_substr(trim((string) ($r['question_type'] ?? 'MCQ')), 0, 60);
                $pId = trim((string) ($r['passage_id'] ?? '')) !== '' ? mb_substr(trim((string) $r['passage_id']), 0, 40) : null;
                $pEn = trim((string) ($r['passage_en'] ?? '')) !== '' ? (string) $r['passage_en'] : null;
                $pHi = trim((string) ($r['passage_hi'] ?? '')) !== '' ? (string) $r['passage_hi'] : null;
                $imgPath = trim((string) ($r['image_path'] ?? '')) !== '' ? mb_substr(trim((string) $r['image_path']), 0, 500) : null;
                $imgAlt = trim((string) ($r['image_alt'] ?? '')) !== '' ? mb_substr(trim((string) $r['image_alt']), 0, 500) : null;
                $notes = trim((string) ($r['notes'] ?? '')) !== '' ? (string) $r['notes'] : null;

                $optAImg = trim((string) ($r['option_a_image'] ?? '')) !== '' ? mb_substr(trim((string) ($r['option_a_image'] ?? '')), 0, 500) : null;
                $optBImg = trim((string) ($r['option_b_image'] ?? '')) !== '' ? mb_substr(trim((string) ($r['option_b_image'] ?? '')), 0, 500) : null;
                $optCImg = trim((string) ($r['option_c_image'] ?? '')) !== '' ? mb_substr(trim((string) ($r['option_c_image'] ?? '')), 0, 500) : null;
                $optDImg = trim((string) ($r['option_d_image'] ?? '')) !== '' ? mb_substr(trim((string) ($r['option_d_image'] ?? '')), 0, 500) : null;
                $hasImgOpts = !empty($r['has_image_options']) ? 1 : 0;
                $imgPath = trim((string) ($r['question_image'] ?? $r['image_path'] ?? '')) !== '' ? mb_substr(trim((string) ($r['question_image'] ?? $r['image_path'] ?? '')), 0, 500) : $imgPath;
                $hasImgFlag = (($r['has_image'] ?? 'NO') === 'YES' || $imgPath !== null) ? 1 : 0;
                $existingId = 0;
                if ($mode !== 'replace') {
                    $chkStmt->execute([$ywpId, $qNo]);
                    $existingId = (int) ($chkStmt->fetchColumn() ?: 0);
                }

                if ($existingId > 0) {
                    if ($hasOptImgCols) {
                        $updStmt->execute([
                            $examCatId, $subExamId, $subj, $qType,
                            $pId, $pEn, $pHi, $hasImgFlag, $imgPath, $imgAlt,
                            $imgPath, $optAImg, $optBImg, $optCImg, $optDImg, $hasImgOpts,
                            (string) ($r['question_en'] ?? ''), (string) ($r['question_hi'] ?? ''),
                            $optionsJson, (string) ($r['correct_answer'] ?? 'A'),
                            (string) ($r['explanation_en'] ?? ''), (string) ($r['explanation_hi'] ?? ''),
                            $posMarks, abs($negMarks), $notes, $existingId,
                        ]);
                    } else {
                        $updStmt->execute([
                            $examCatId, $subExamId, $subj, $qType,
                            $pId, $pEn, $pHi, $hasImgFlag, $imgPath, $imgAlt,
                            (string) ($r['question_en'] ?? ''), (string) ($r['question_hi'] ?? ''),
                            $optionsJson, (string) ($r['correct_answer'] ?? 'A'),
                            (string) ($r['explanation_en'] ?? ''), (string) ($r['explanation_hi'] ?? ''),
                            $posMarks, abs($negMarks), $notes, $existingId,
                        ]);
                    }
                    $updated++;
                } else {
                    if ($hasOptImgCols) {
                        $insStmt->execute([
                            $examCatId, $subExamId, $ywpId, $qNo, $subj, $qType,
                            $pId, $pEn, $pHi, $hasImgFlag, $imgPath, $imgAlt,
                            $imgPath, $optAImg, $optBImg, $optCImg, $optDImg, $hasImgOpts,
                            (string) ($r['question_en'] ?? ''), (string) ($r['question_hi'] ?? ''),
                            $optionsJson, (string) ($r['correct_answer'] ?? 'A'),
                            (string) ($r['explanation_en'] ?? ''), (string) ($r['explanation_hi'] ?? ''),
                            $posMarks, abs($negMarks), $notes,
                        ]);
                    } else {
                        $insStmt->execute([
                            $examCatId, $subExamId, $ywpId, $qNo, $subj, $qType,
                            $pId, $pEn, $pHi, $hasImgFlag, $imgPath, $imgAlt,
                            (string) ($r['question_en'] ?? ''), (string) ($r['question_hi'] ?? ''),
                            $optionsJson, (string) ($r['correct_answer'] ?? 'A'),
                            (string) ($r['explanation_en'] ?? ''), (string) ($r['explanation_hi'] ?? ''),
                            $posMarks, abs($negMarks), $notes,
                        ]);
                    }
                    $inserted++;
                }
            }

            // Update paper total marks & negative marks
            $totalQ = (int) $pdo->query("SELECT COUNT(*) FROM pyq_questions WHERE paper_id = {$ywpId}")->fetchColumn();
            $totalMarks = round($totalQ * $posMarks, 2);
            $pdo->prepare('UPDATE year_wise_papers SET total_marks = ?, negative_marks = ?, status = "published", is_live = 1 WHERE id = ?')
                ->execute([$totalMarks, abs($negMarks), $ywpId]);

            $pdo->commit();
            return ['inserted' => $inserted, 'updated' => $updated, 'total' => $totalQ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
