<?php
/**
 * Minimal spreadsheet reader/writer for the schedule import.
 * Handles .xlsx (zip + XML, via PharData) and .csv without any extra library.
 */

function si_xml_text($node) {
    $text = '';
    foreach ($node->xpath('.//*[local-name()="t"]') as $t) {
        $text .= (string)$t;
    }
    if ($text === '') {
        $text = (string)$node->t;
    }
    return trim($text);
}

function si_col_index($letters) {
    $n = 0;
    foreach (str_split(strtoupper($letters)) as $ch) {
        $n = $n * 26 + (ord($ch) - 64);
    }
    return $n - 1;
}

function si_first_sheet_path($zip) {
    $default = 'xl/worksheets/sheet1.xml';
    if (!isset($zip['xl/workbook.xml'], $zip['xl/_rels/workbook.xml.rels'])) {
        return $default;
    }
    $wb = simplexml_load_string($zip['xl/workbook.xml']->getContent());
    $relsNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $rid = (string)$wb->sheets->sheet[0]->attributes($relsNs)->id;
    $rels = simplexml_load_string($zip['xl/_rels/workbook.xml.rels']->getContent());
    foreach ($rels->Relationship as $rel) {
        if ((string)$rel['Id'] === $rid) {
            $target = ltrim((string)$rel['Target'], '/');
            return strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
        }
    }
    return $default;
}

function si_xlsx_rows($path) {
    if (filesize($path) > 2 * 1024 * 1024) {
        throw new RuntimeException('The file is too large. Keep it under 2 MB.');
    }
    $tmp = tempnam(sys_get_temp_dir(), 'si') . '.zip';
    copy($path, $tmp);
    try {
        $zip = new PharData($tmp);
        $shared = [];
        if (isset($zip['xl/sharedStrings.xml'])) {
            $sx = simplexml_load_string($zip['xl/sharedStrings.xml']->getContent());
            foreach ($sx->si as $si) {
                $shared[] = si_xml_text($si);
            }
        }
        $sheetPath = si_first_sheet_path($zip);
        if (!isset($zip[$sheetPath])) {
            throw new RuntimeException('That file does not look like an Excel workbook.');
        }
        $sheetXml = $zip[$sheetPath]->getContent();
        if (strlen($sheetXml) > 5 * 1024 * 1024) {
            throw new RuntimeException('The worksheet is too large.');
        }
        $sheet = simplexml_load_string($sheetXml);
    } finally {
        @unlink($tmp);
    }

    $rows = [];
    foreach ($sheet->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $letters = preg_replace('/\d+/', '', $ref);
            $col = $letters === '' ? count($cells) : si_col_index($letters);
            $type = (string)$c['t'];
            if ($type === 'inlineStr') {
                $val = si_xml_text($c->is);
            } elseif ($type === 's') {
                $val = $shared[(int)$c->v] ?? '';
            } else {
                $val = trim((string)$c->v);
            }
            $cells[$col] = $val;
        }
        if ($cells) {
            $max = max(array_keys($cells));
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rows[] = $line;
        }
    }
    return $rows;
}

function si_csv_rows($path) {
    $fh = fopen($path, 'r');
    if (!$fh) {
        throw new RuntimeException('Could not read the uploaded file.');
    }
    $rows = [];
    while (($line = fgetcsv($fh)) !== false) {
        if ($line === [null]) {
            continue;
        }
        $rows[] = array_map(function ($v) {
            $v = (string)$v;
            return mb_check_encoding($v, 'UTF-8') ? trim($v) : trim(mb_convert_encoding($v, 'UTF-8', 'Windows-1252'));
        }, $line);
    }
    fclose($fh);
    if ($rows && isset($rows[0][0])) {
        $rows[0][0] = preg_replace('/^\x{FEFF}/u', '', $rows[0][0]);
    }
    return $rows;
}

function si_day($value) {
    $v = strtolower(trim($value));
    if (ctype_digit($v)) {
        return ((int)$v >= 1 && (int)$v <= 7) ? (int)$v : 0;
    }
    $map = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];
    return $map[substr($v, 0, 3)] ?? 0;
}

function si_time($value) {
    $v = trim($value);
    if ($v === '') {
        return '';
    }
    if (is_numeric($v)) {
        // Excel stores times as a fraction of a day.
        $mins = (int)round(((float)$v - floor((float)$v)) * 1440);
        return sprintf('%02d:%02d', intdiv($mins, 60) % 24, $mins % 60);
    }
    if (preg_match('/^(\d{1,2}):(\d{2})/', $v, $m)) {
        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    $ts = strtotime($v);
    return $ts ? date('H:i', $ts) : '';
}

/**
 * Read an uploaded schedule file into rows keyed by the template columns.
 * @return array<int, array<string, string>> rows with keys professor, course, room, day, start, end, program, year, section
 */
function schedule_import_rows($path, $filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') {
        $raw = si_xlsx_rows($path);
    } elseif ($ext === 'csv' || $ext === 'txt') {
        $raw = si_csv_rows($path);
    } elseif ($ext === 'xls') {
        throw new RuntimeException('Please save the file as .xlsx or .csv, then import again.');
    } else {
        throw new RuntimeException('Upload an .xlsx or .csv file.');
    }

    $raw = array_values(array_filter($raw, fn($r) => implode('', $r) !== ''));
    if (!$raw) {
        throw new RuntimeException('The file is empty.');
    }

    $header = array_map(fn($h) => strtolower(trim(preg_replace('/\s+/', ' ', $h))), array_shift($raw));
    $need = ['professor', 'course', 'room', 'day', 'start', 'end', 'program', 'year', 'section'];
    $index = [];
    foreach ($need as $key) {
        $pos = array_search($key, $header, true);
        if ($pos === false) {
            throw new RuntimeException('Missing column: ' . ucfirst($key) . '. Use the downloadable template.');
        }
        $index[$key] = $pos;
    }

    $rows = [];
    foreach ($raw as $i => $line) {
        if (count($rows) >= 500) {
            throw new RuntimeException('Too many rows. Import 500 classes or fewer at a time.');
        }
        $row = ['_row' => $i + 2];
        foreach ($index as $key => $pos) {
            $row[$key] = trim((string)($line[$pos] ?? ''));
        }
        $rows[] = $row;
    }
    return $rows;
}

function si_esc($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Build a clean .xlsx file (header + rows) and return its bytes. */
function schedule_template_xlsx(array $headers, array $rows) {
    $letters = function ($i) {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    };

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach (array_merge([$headers], $rows) as $r => $line) {
        $sheet .= '<row r="' . ($r + 1) . '">';
        foreach (array_values($line) as $c => $value) {
            $sheet .= '<c r="' . $letters($c) . ($r + 1) . '" t="inlineStr"><is><t>'
                . si_esc($value) . '</t></is></c>';
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Schedules" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet,
    ];

    return si_zip($files);
}

/** Write a plain stored-method .zip (Excel rejects PharData's container). */
function si_zip(array $files) {
    $local = '';
    $central = '';
    $offset = 0;
    $dosDate = ((date('Y') - 1980) << 9) | (date('n') << 5) | date('j');
    $dosTime = (date('G') << 11) | (date('i') << 5) | intdiv((int)date('s'), 2);

    foreach ($files as $name => $data) {
        $crc = crc32($data);
        $size = strlen($data);
        $nameLen = strlen($name);

        $header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, $nameLen, 0);
        $local .= $header . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate,
            $crc, $size, $size, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($header) + $nameLen + $size;
    }

    $count = count($files);
    return $local . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0);
}
