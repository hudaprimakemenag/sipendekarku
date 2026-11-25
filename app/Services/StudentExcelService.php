<?php

namespace App\Services;

use App\Models\ClassStudent;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use ZipArchive;

class StudentExcelService
{
    /**
     * Generate an Excel (.xlsx) template file as raw binary string.
     */
    public function generateTemplate(?School $school = null): string
    {
        $headers = ['Nama Siswa', 'NISN', 'Nama Kelas', 'Password'];

        // Sample classes from school or defaults
        $classes = $school ? SchoolClass::where('school_id', $school->id)->pluck('name')->toArray() : [];
        $sampleClass1 = $classes[0] ?? '5A';
        $sampleClass2 = $classes[1] ?? '5B';

        $dataRows = [
            ['Ahmad Fauzi', '202605001', $sampleClass1, 'password'],
            ['Naila Azzahra', '202605002', $sampleClass1, 'password'],
            ['Rafa Alfarizi', '202605003', $sampleClass2, 'password'],
        ];

        return $this->createXlsxBuffer($headers, $dataRows, 'Template Import Siswa');
    }

    /**
     * Parse an uploaded spreadsheet (.xlsx, .xls, .csv).
     *
     * @return array<int, array{name: string, student_number: string, email: string, class_name: string, password: string, line: int}>
     */
    public function parseFile(string $filePath, string $extension): array
    {
        $extension = strtolower($extension);

        if ($extension === 'xlsx' || $extension === 'xls') {
            $parsed = $this->parseXlsx($filePath);
            if ($parsed !== false) {
                return $parsed;
            }
        }

        // Fallback or explicit CSV parsing
        return $this->parseCsv($filePath);
    }

    /**
     * Import parsed student rows into database.
     *
     * @param  array<int, array{name: string, student_number: string, email: string, class_name: string, password: string, line: int}>  $rows
     * @return array{total: int, imported: int, updated: int, errors: array<int, string>}
     */
    public function importStudents(array $rows, School $school, ?int $defaultClassId = null): array
    {
        $importedCount = 0;
        $updatedCount = 0;
        $errors = [];

        $studentRole = Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);
        $activeSemester = $school->activeAcademicYear?->activeSemester;

        // Cache classes for the school: [ '5a' => id, ... ]
        $classesMap = SchoolClass::where('school_id', $school->id)
            ->get()
            ->keyBy(fn ($c) => strtolower(trim($c->name)));

        DB::beginTransaction();

        try {
            foreach ($rows as $row) {
                $line = $row['line'];
                $name = trim($row['name']);
                $studentNumber = trim($row['student_number']);
                $email = trim($row['email']);
                $className = trim($row['class_name']);
                $password = trim($row['password']);

                if ($name === '') {
                    $errors[] = "Baris {$line}: Nama siswa tidak boleh kosong.";

                    continue;
                }

                if ($studentNumber === '') {
                    $errors[] = "Baris {$line}: NISN wajib diisi karena digunakan untuk login siswa.";

                    continue;
                }

                $cleanNisn = preg_replace('/[^a-zA-Z0-9]/', '', $studentNumber);
                $generatedEmail = $cleanNisn.'@siswa.id';

                // Check existing user primarily by school_id and student_number
                $existingUser = User::where('school_id', $school->id)
                    ->where('student_number', $studentNumber)
                    ->first();

                if (! $existingUser && $email !== '') {
                    $existingUser = User::where('email', $email)->first();
                }

                $passToUse = $password !== '' ? $password : 'password';

                if ($existingUser) {
                    // If user belongs to another school and email conflicts
                    if ($existingUser->school_id !== $school->id) {
                        $errors[] = "Baris {$line}: NISN {$studentNumber} sudah digunakan di sekolah lain.";

                        continue;
                    }

                    $updateData = [
                        'name' => $name,
                        'student_number' => $studentNumber,
                    ];

                    if ($password !== '') {
                        $updateData['password'] = Hash::make($password);
                    }

                    $existingUser->update($updateData);
                    $existingUser->syncRoles([$studentRole]);
                    $user = $existingUser;
                    $updatedCount++;
                } else {
                    if (User::where('email', $generatedEmail)->exists()) {
                        $generatedEmail = $cleanNisn.'_'.$school->id.'@siswa.id';
                    }

                    $finalEmail = $email !== '' ? $email : $generatedEmail;

                    $user = User::create([
                        'school_id' => $school->id,
                        'name' => $name,
                        'email' => $finalEmail,
                        'student_number' => $studentNumber,
                        'password' => Hash::make($passToUse),
                        'is_active' => true,
                    ]);
                    $user->syncRoles([$studentRole]);
                    $importedCount++;
                }

                // Determine target class
                $targetClassId = null;
                if ($className !== '') {
                    $normalizedClass = strtolower($className);
                    if (isset($classesMap[$normalizedClass])) {
                        $targetClassId = $classesMap[$normalizedClass]->id;
                    } else {
                        // Create class if not existing? Better to check default or create
                        $newClass = SchoolClass::create([
                            'school_id' => $school->id,
                            'academic_year_id' => $school->activeAcademicYear?->id,
                            'name' => $className,
                            'grade_level' => preg_replace('/[^0-9]/', '', $className) ?: 1,
                            'is_active' => true,
                        ]);
                        $classesMap[$normalizedClass] = $newClass;
                        $targetClassId = $newClass->id;
                    }
                } elseif ($defaultClassId) {
                    $targetClassId = $defaultClassId;
                }

                // Assign class for active semester
                if ($targetClassId && $activeSemester) {
                    ClassStudent::updateOrCreate(
                        [
                            'student_id' => $user->id,
                            'semester_id' => $activeSemester->id,
                        ],
                        [
                            'class_id' => $targetClassId,
                            'assigned_at' => now(),
                            'left_at' => null,
                        ]
                    );
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $errors[] = 'Terjadi kesalahan sistem saat menyimpan data: '.$e->getMessage();
        }

        return [
            'total' => count($rows),
            'imported' => $importedCount,
            'updated' => $updatedCount,
            'errors' => $errors,
        ];
    }

    /**
     * Parse raw OpenXML XLSX file into normalized row array.
     *
     * @return array<int, array{name: string, student_number: string, email: string, class_name: string, password: string, line: int}>|false
     */
    protected function parseXlsx(string $filePath): array|false
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return false;
        }

        // Shared strings
        $sharedStrings = [];
        $sharedXmlContent = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlContent !== false) {
            $sharedXml = @simplexml_load_string($sharedXmlContent);
            if ($sharedXml !== false && isset($sharedXml->si)) {
                foreach ($sharedXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // Sheet 1
        $sheetXmlContent = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXmlContent === false) {
            $zip->close();

            return false;
        }

        $sheetXml = @simplexml_load_string($sheetXmlContent);
        if ($sheetXml === false || ! isset($sheetXml->sheetData->row)) {
            $zip->close();

            return false;
        }

        $rawRows = [];
        foreach ($sheetXml->sheetData->row as $row) {
            $rowNum = (int) $row['r'];
            $cols = [];

            foreach ($row->c as $c) {
                $attr = $c->attributes();
                $type = isset($attr['t']) ? (string) $attr['t'] : 'n';
                $cellRef = (string) $attr['r'];

                preg_match('/([A-Z]+)(\d+)/', $cellRef, $matches);
                $colLetters = $matches[1] ?? 'A';

                $colIndex = 0;
                for ($i = 0; $i < strlen($colLetters); $i++) {
                    $colIndex = $colIndex * 26 + (ord($colLetters[$i]) - ord('A') + 1);
                }
                $colIndex -= 1;

                $val = '';
                if ($type === 'inlineStr' && isset($c->is->t)) {
                    $val = (string) $c->is->t;
                } elseif ($type === 's') {
                    $idx = (int) $c->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif (isset($c->v)) {
                    $val = (string) $c->v;
                }

                $cols[$colIndex] = trim($val);
            }

            if (! empty($cols)) {
                $maxKey = max(array_keys($cols));
                $filled = [];
                for ($i = 0; $i <= $maxKey; $i++) {
                    $filled[$i] = $cols[$i] ?? '';
                }
                $rawRows[$rowNum] = $filled;
            }
        }

        $zip->close();

        return $this->mapRawRowsToStudentData($rawRows);
    }

    /**
     * Parse CSV file into normalized row array.
     *
     * @return array<int, array{name: string, student_number: string, email: string, class_name: string, password: string, line: int}>
     */
    protected function parseCsv(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if (! $handle) {
            return [];
        }

        // Detect delimiter: comma, semicolon, tab
        $firstLine = fgets($handle);
        rewind($handle);

        $delimiter = ',';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        }

        // Skip UTF-8 BOM if present
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rawRows = [];
        $rowNum = 1;
        while (($data = fgetcsv($handle, 4096, $delimiter)) !== false) {
            if (! empty(array_filter($data, fn ($v) => trim($v) !== ''))) {
                $rawRows[$rowNum] = array_map('trim', $data);
            }
            $rowNum++;
        }

        fclose($handle);

        return $this->mapRawRowsToStudentData($rawRows);
    }

    /**
     * Map raw 2D array of spreadsheet rows into student data attributes.
     *
     * @param  array<int, array<int, string>>  $rawRows
     * @return array<int, array{name: string, student_number: string, email: string, class_name: string, password: string, line: int}>
     */
    protected function mapRawRowsToStudentData(array $rawRows): array
    {
        if (empty($rawRows)) {
            return [];
        }

        $firstRowKey = array_key_first($rawRows);
        $headerRow = $rawRows[$firstRowKey];
        unset($rawRows[$firstRowKey]);

        // Detect header columns by alias
        $colMap = [
            'name' => null,
            'student_number' => null,
            'email' => null,
            'class_name' => null,
            'password' => null,
        ];

        foreach ($headerRow as $idx => $headerText) {
            $clean = strtolower(trim($headerText));
            if (in_array($clean, ['nama', 'nama siswa', 'nama lengkap', 'student name', 'name'], true)) {
                $colMap['name'] = $idx;
            } elseif (in_array($clean, ['nisn', 'nis', 'no induk', 'nomor induk', 'student_number', 'student number'], true)) {
                $colMap['student_number'] = $idx;
            } elseif (in_array($clean, ['email', 'surel', 'e-mail', 'email login', 'alamat email'], true)) {
                $colMap['email'] = $idx;
            } elseif (in_array($clean, ['kelas', 'nama kelas', 'rombel', 'class', 'class name'], true)) {
                $colMap['class_name'] = $idx;
            } elseif (in_array($clean, ['password', 'kata sandi', 'pass'], true)) {
                $colMap['password'] = $idx;
            }
        }

        // Fallback default index positions if headers weren't named with known aliases
        if ($colMap['name'] === null) {
            $colMap['name'] = 0;
            $colMap['student_number'] = 1;
            if (count($headerRow) >= 5) {
                $colMap['email'] = 2;
                $colMap['class_name'] = 3;
                $colMap['password'] = 4;
            } else {
                $colMap['class_name'] = 2;
                $colMap['password'] = 3;
            }
        }

        $results = [];
        foreach ($rawRows as $lineNum => $cells) {
            $name = $colMap['name'] !== null && isset($cells[$colMap['name']]) ? $cells[$colMap['name']] : '';
            $studentNumber = $colMap['student_number'] !== null && isset($cells[$colMap['student_number']]) ? $cells[$colMap['student_number']] : '';
            $email = $colMap['email'] !== null && isset($cells[$colMap['email']]) ? $cells[$colMap['email']] : '';
            $className = $colMap['class_name'] !== null && isset($cells[$colMap['class_name']]) ? $cells[$colMap['class_name']] : '';
            $password = $colMap['password'] !== null && isset($cells[$colMap['password']]) ? $cells[$colMap['password']] : '';

            // Skip completely empty rows
            if ($name === '' && $studentNumber === '' && $email === '') {
                continue;
            }

            $results[] = [
                'name' => $name,
                'student_number' => $studentNumber,
                'email' => $email,
                'class_name' => $className,
                'password' => $password,
                'line' => (int) $lineNum,
            ];
        }

        return $results;
    }

    /**
     * Create raw binary XLSX string with styling and column widths.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $dataRows
     */
    protected function createXlsxBuffer(array $headers, array $dataRows, string $sheetTitle = 'Data Siswa'): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive;
        $zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

        $safeSheetTitle = htmlspecialchars($sheetTitle, ENT_XML1, 'UTF-8');
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheets>
        <sheet name="'.$safeSheetTitle.'" sheetId="1" r:id="rId1"/>
    </sheets>
</workbook>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <fonts count="2">
        <font><sz val="11"/><name val="Calibri"/></font>
        <font><b/><sz val="11"/><color rgb="FF047857"/><name val="Calibri"/></font>
    </fonts>
    <fills count="3">
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>
    </fills>
    <borders count="2">
        <border><left/><right/><top/><bottom/><diagonal/></border>
        <border>
            <left style="thin"><color rgb="FFCBD5E1"/></left>
            <right style="thin"><color rgb="FFCBD5E1"/></right>
            <top style="thin"><color rgb="FFCBD5E1"/></top>
            <bottom style="thin"><color rgb="FFCBD5E1"/></bottom>
            <diagonal/>
        </border>
    </borders>
    <cellStyleXfs count="1">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
    </cellStyleXfs>
    <cellXfs count="3">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>
        <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>
        <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>
    </cellXfs>
</styleSheet>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'."\n";
        $sheetXml .= '  <cols>'."\n";
        $colNum = 1;
        foreach ($headers as $h) {
            $width = max(strlen($h) + 6, 20);
            $sheetXml .= "    <col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>\n";
            $colNum++;
        }
        $sheetXml .= '  </cols>'."\n";
        $sheetXml .= '  <sheetData>'."\n";

        // Row 1: Headers
        $sheetXml .= '    <row r="1" ht="26" customHeight="1">'."\n";
        foreach ($headers as $cIdx => $headerVal) {
            $cellRef = chr(65 + $cIdx).'1';
            $escaped = htmlspecialchars($headerVal, ENT_XML1, 'UTF-8');
            $sheetXml .= "      <c r=\"{$cellRef}\" t=\"inlineStr\" s=\"1\"><is><t>{$escaped}</t></is></c>\n";
        }
        $sheetXml .= "    </row>\n";

        // Data rows
        $rowNum = 2;
        foreach ($dataRows as $row) {
            $sheetXml .= "    <row r=\"{$rowNum}\" ht=".'"20" customHeight="1">'."\n";
            foreach ($row as $cIdx => $cellVal) {
                $colLetter = chr(65 + $cIdx);
                $cellRef = $colLetter.$rowNum;
                $escaped = htmlspecialchars((string) $cellVal, ENT_XML1, 'UTF-8');
                $sheetXml .= "      <c r=\"{$cellRef}\" t=\"inlineStr\" s=\"2\"><is><t>{$escaped}</t></is></c>\n";
            }
            $sheetXml .= "    </row>\n";
            $rowNum++;
        }

        $sheetXml .= '  </sheetData>'."\n";
        $sheetXml .= '</worksheet>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = file_get_contents($tempFile);
        @unlink($tempFile);

        return $content ?: '';
    }
}
