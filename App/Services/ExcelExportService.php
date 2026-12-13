<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use XMLWriter;
use ZipArchive;

class ExcelExportService
{
    public function download(array $headers, iterable $rows, string $filename): BinaryFileResponse
    {
        $sheet = tempnam(sys_get_temp_dir(), 'tickme-sheet-');
        $file = tempnam(sys_get_temp_dir(), 'tickme-xlsx-');

        try {
            $writer = new XMLWriter;
            $writer->openUri($sheet);
            $writer->startDocument('1.0', 'UTF-8');
            $writer->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $writer->startElement('sheetData');
            $this->row($writer, $headers);
            foreach ($rows as $row) {
                $this->row($writer, $row);
            }
            $writer->endDocument();
            $writer->flush();
            unset($writer);

            $zip = new ZipArchive;
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to open Excel workbook.');
            }
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', $this->relationship('officeDocument', 'xl/workbook.xml'));
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relationship('worksheet', 'worksheets/sheet1.xml'));
            $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
            if (! $zip->close()) {
                throw new \RuntimeException('Unable to save Excel workbook.');
            }
        } catch (\Throwable $exception) {
            unlink($file);
            throw $exception;
        } finally {
            unset($writer);
            unlink($sheet);
        }

        clearstatcache(true, $file);

        return response()->download($file, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private function row(XMLWriter $writer, array $values): void
    {
        $writer->startElement('row');
        foreach ($values as $value) {
            $writer->startElement('c');
            $writer->writeAttribute('t', 'inlineStr');
            $writer->startElement('is');
            $writer->startElement('t');
            $writer->writeAttribute('xml:space', 'preserve');
            $writer->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '');
            $writer->endElement();
            $writer->endElement();
            $writer->endElement();
        }
        $writer->endElement();
    }

    private function relationship(string $type, string $target): string
    {
        return '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'.$type.'" Target="'.$target.'"/></Relationships>';
    }
}
