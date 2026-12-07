<?php

namespace App\Support;

use App\Models\Preplist;
use App\Models\PreplistItem;
use App\Models\Supplier;
use Illuminate\Support\Collection;
use ZipArchive;

/**
 * Builds a real .xlsx "Request for Quotation" workbook for one supplier by
 * filling in the project's RFQ template (resources/templates/RFQ-Template.xlsx).
 *
 * The template carries the company branding, logo, fonts, fills, and column
 * widths, so we reuse it as the base document and only replace the worksheet's
 * row data. Quantities are deliberately excluded: suppliers receive the item
 * list, the unit, the required minimum shelf-life at delivery, and quote a
 * firm unit price. Quoted prices stay internal once the supplier returns
 * the form.
 */
class RfqQuotationWorkbook
{
    /**
     * @param  Collection<int, PreplistItem>  $items
     */
    public static function build(Preplist $preplist, Supplier $supplier, Collection $items): string
    {
        $sheet = self::sheetXml($preplist, $supplier, $items);

        $files = [];
        $templatePath = resource_path('templates/RFQ-Template.xlsx');

        if (! file_exists($templatePath)) {
            throw new \RuntimeException('The RFQ template is missing. Expected resources/templates/RFQ-Template.xlsx.');
        }

        $template = new ZipArchive;

        if ($template->open($templatePath) !== true) {
            throw new \RuntimeException('Unable to open the RFQ template.');
        }

        for ($index = 0; $index < $template->numFiles; $index++) {
            $name = $template->getNameIndex($index);

            if ($name === 'xl/worksheets/sheet1.xml') {
                continue;
            }

            $contents = $template->getFromIndex($index);

            if ($contents !== false) {
                $files[$name] = $contents;
            }
        }

        $template->close();

        $files['xl/worksheets/sheet1.xml'] = $sheet;

        return self::zip($files);
    }

    /**
     * The RFQ sheet's column layout: `[letter, header, style]` triples.
     *
     * For a preplist without any boxed items the "Unit" and "Box Size"
     * columns are dropped — the requirement is stated in the item's basic
     * unit, and the supplier reports packaging through the supplier-side
     * columns ("Supplier's Box Size or Packaging" then "Supplier's Unit").
     *
     * @param  bool  $hasBoxSize
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private static function layout(bool $hasBoxSize): array
    {
        $layout = [
            ['A', 'No.', 2],
            ['B', 'Item Description', 2],
        ];

        if ($hasBoxSize) {
            $layout[] = ['C', 'Unit', 2];
            $layout[] = ['D', 'Box Size', 2];
        }

        $layout[] = [$hasBoxSize ? 'E' : 'C', 'Min. Shelf Life at Delivery', 2];
        $layout[] = [$hasBoxSize ? 'F' : 'D', 'Brand', 2];
        $layout[] = [$hasBoxSize ? 'G' : 'E', 'Unit Price (PHP)', 2];
        $layout[] = [$hasBoxSize ? 'H' : 'F', 'Expiry', 2];
        $layout[] = [$hasBoxSize ? 'I' : 'G', "Supplier's Box Size or Packaging", 2];
        $layout[] = [$hasBoxSize ? 'J' : 'H', "Supplier's Unit", 2];
        $layout[] = [$hasBoxSize ? 'K' : 'I', 'Suppliers Remarks', 2];

        return $layout;
    }

    /**
     * @param  Collection<int, PreplistItem>  $items
     */
    private static function sheetXml(Preplist $preplist, Supplier $supplier, Collection $items): string
    {
        $rows = [];
        $rowNumber = 1;

        $hasBoxSize = $items->contains(fn (PreplistItem $item) => $item->boxSize() !== null || $item->hasMixedBoxSizes());
        $layout = self::layout($hasBoxSize);
        $lastColumn = $layout[count($layout) - 1][0];

        $rows[] = self::row($rowNumber++, [
            self::cell('A1', 14, null),
            self::cell('B1', 14, null),
            self::cell('C1', 14, null),
            self::cell('D1', 14, null),
            self::cell('E1', 14, null),
            self::cell('F1', 14, null),
            self::cell('G1', 14, null),
            self::cell('H1', 14, null),
            self::cell('I1', 14, null),
            self::cell('J1', 14, null),
        ], 71.25);

        $rows[] = self::row($rowNumber++, [
            self::cell('A2', 14, '0042 F. Toledo St. Dao, Tagbilaran City, Bohol'),
            self::cell('B2', 14, null),
            self::cell('C2', 14, null),
            self::cell('D2', 14, null),
            self::cell('E2', 14, null),
            self::cell('F2', 14, null),
            self::cell('G2', 14, null),
            self::cell('H2', 14, null),
            self::cell('I2', 14, null),
            self::cell('J2', 14, null),
        ], 15);

        $rows[] = self::row($rowNumber++, [
            self::cell('A3', 14, 'Telephone No: (038) 502-2781 ; Mobile Nos. 09204295864;'),
            self::cell('B3', 14, null),
            self::cell('C3', 14, null),
            self::cell('D3', 14, null),
            self::cell('E3', 14, null),
            self::cell('F3', 14, null),
            self::cell('G3', 14, null),
            self::cell('H3', 14, null),
            self::cell('I3', 14, null),
            self::cell('J3', 14, null),
        ], 13.5);

        $rows[] = self::row($rowNumber++, [
            self::cell('A4', 14, 'Email Address: plpharma_ph@yahoo.com'),
            self::cell('B4', 14, null),
            self::cell('C4', 14, null),
            self::cell('D4', 14, null),
            self::cell('E4', 14, null),
            self::cell('F4', 14, null),
            self::cell('G4', 14, null),
            self::cell('H4', 14, null),
            self::cell('I4', 14, null),
            self::cell('J4', 14, null),
        ], 13.5);

        $rows[] = self::row($rowNumber++, [
            self::cell('A5', 14, null),
            self::cell('B5', 14, null),
            self::cell('C5', 14, null),
            self::cell('D5', 14, null),
            self::cell('E5', 14, null),
            self::cell('F5', 14, null),
            self::cell('G5', 14, null),
            self::cell('H5', 14, null),
            self::cell('I5', 14, null),
            self::cell('J5', 14, null),
        ], 28.5);

        $rows[] = self::row($rowNumber++, [
            self::cell('A6', 15, 'REQUEST FOR QUOTATION'),
            self::cell('B6', 15, null),
            self::cell('C6', 15, null),
            self::cell('D6', 15, null),
            self::cell('E6', 15, null),
            self::cell('F6', 15, null),
            self::cell('G6', 15, null),
            self::cell('H6', 15, null),
            self::cell('I6', 15, null),
            self::cell('J6', 15, null),
        ], 21);

        $rows[] = self::row($rowNumber++, [
            self::cell('A7', 16, 'SUPPLIER QUOTATION'),
            self::cell('B7', 16, null),
            self::cell('C7', 16, null),
            self::cell('D7', 16, null),
            self::cell('E7', 16, null),
            self::cell('F7', 16, null),
            self::cell('G7', 16, null),
            self::cell('H7', 16, null),
            self::cell('I7', 16, null),
            self::cell('J7', 16, null),
        ], 16.5);

        $rows[] = self::customFormatRow($rowNumber++, [
            self::cell('A8', 6, null),
            self::cell('B8', 6, null),
            self::cell('C8', 6, null),
            self::cell('D8', 6, null),
            self::cell('E8', 6, null),
            self::cell('F8', 6, null),
            self::cell('G8', 6, null),
            self::cell('H8', 6, null),
            self::cell('I8', 6, null),
            self::cell('J8', 6, null),
        ], 21);

        $rows[] = self::blankRow($rowNumber++, 10.5);

        $rows[] = self::row($rowNumber++, [
            self::cell('A10', 10, null),
            self::cell('B10', 9, null),
            self::cell('C10', 7, null),
            self::cell('D10', 7, null),
            self::cell('E10', 7, null),
            self::cell('F10', 7, null),
            self::cell('G10', 7, null),
            self::cell('H10', 7, null),
            self::cell('I10', 7, null),
            self::cell('J10', 7, null),
        ], 26.25);

        $rows[] = self::row($rowNumber++, [
            self::cell('A11', 10, 'Date'),
            self::cell('B11', 9, now()->format('F j, Y')),
            self::cell('C11', 5, null),
            self::cell('D11', 5, null),
            self::cell('E11', 5, null),
            self::cell('F11', 5, null),
            self::cell('G11', 5, null),
            self::cell('H11', 5, null),
            self::cell('I11', 5, null),
            self::cell('J11', 5, null),
        ], 22.5);

        $rows[] = self::row($rowNumber++, [
            self::cell('A12', 10, 'Supplier'),
            self::cell('B12', 9, $supplier->name),
            self::cell('C12', 5, null),
            self::cell('D12', 5, null),
            self::cell('E12', 5, null),
            self::cell('F12', 5, null),
            self::cell('G12', 5, null),
            self::cell('H12', 5, null),
            self::cell('I12', 5, null),
            self::cell('J12', 5, null),
        ], 23.25);

        $rows[] = self::customFormatRow($rowNumber++, [
            self::cell('A13', 1, 'Contact person'),
            self::cell('B13', 9, $supplier->contact_person ?: null),
        ], 23.25);

        $rows[] = self::customFormatRow($rowNumber++, [
            self::cell('A14', 1, null),
            self::cell('B14', 8, null),
        ], 11.25);

        $rows[] = self::row($rowNumber++, [
            self::cell('A15', 12, 'Please quote your best firm unit price per unit for the items below. The "Supplier\'s Box Size or Packaging" column states our required packaging (e.g., Box of 100) when the item is boxed. If your packaging is different, write your units-per-box in that column; leave it blank to accept ours.'),
            self::cell('B15', 13, null),
            self::cell('C15', 13, null),
            self::cell('D15', 13, null),
            self::cell('E15', 13, null),
            self::cell('F15', 13, null),
            self::cell('G15', 13, null),
            self::cell('H15', 13, null),
            self::cell('I15', 13, null),
            self::cell('J15', 13, null),
        ], 42);

        $rows[] = self::blankRow($rowNumber++, 3.95);

        $headerRow = $rowNumber++;

        $headerCells = [];
        foreach ($layout as [$letter, $header, $style]) {
            $headerCells[] = self::cell($letter.$headerRow, $style, $header);
        }
        $rows[] = self::row($headerRow, $headerCells, 32);

        foreach ($items->values() as $index => $preplistItem) {
            $itemRow = $headerRow + $index + 1;
            $itemName = $preplistItem->item?->name ?? 'Item';
            $unit = $preplistItem->displayUnit();
            $itemBoxSize = $preplistItem->boxSize();
            $packageRequirement = $itemBoxSize ? 'Box of '.$itemBoxSize.'s' : '';

            if ($preplistItem->hasMixedBoxSizes()) {
                $packageRequirement = 'Mixed packs ('.implode(' / ', $preplistItem->boxSizes()).') — total '
                    .number_format($preplistItem->remainingPieces()).' pcs';
            }
            $shelfLife = (int) $preplistItem->min_shelf_life_months;
            $requirement = $shelfLife > 0 ? '≥ '.$shelfLife.' months' : 'Non-perishable';

            $itemCells = [];
            foreach ($layout as [$letter, $header, $style]) {
                $value = match ($header) {
                    'No.' => (string) ($index + 1),
                    'Item Description' => $itemName,
                    'Unit' => $unit !== '' ? $unit : null,
                    'Box Size' => $packageRequirement !== '' ? $packageRequirement : null,
                    'Min. Shelf Life at Delivery' => $requirement,
                    default => null,
                };

                // Item rows carry style 3 on the description cell and 4 on
                // the rest, matching the historical layout.
                $itemCells[] = self::cell(
                    $letter.$itemRow,
                    $header === 'Item Description' ? 3 : 4,
                    $value
                );
            }

            $rows[] = self::row($itemRow, $itemCells, 18);
        }

        $blankRow = $headerRow + $items->count() + 1;
        $rows[] = self::blankRow($blankRow, 17.25);

        $noteRow = $blankRow + 1;
        $noteRowCells = [];
        foreach ($layout as [$letter, $header, $style]) {
            $noteRowCells[] = self::cell($letter.$noteRow, $style, null);
        }
        $noteRowCells[0] = self::cell('A'.$noteRow, 11, 'IMPORTANT: Please use and send this exact Excel file. Do not copy this data into a new workbook or modify the file structure, as doing so will break the system upload formatting.');
        $rows[] = self::row($noteRow, $noteRowCells, 27.95);

        $merges = [
            'A1:'.$lastColumn.'1',
            'A2:'.$lastColumn.'2',
            'A3:'.$lastColumn.'3',
            'A4:'.$lastColumn.'4',
            'A5:'.$lastColumn.'5',
            'A6:'.$lastColumn.'6',
            'A7:'.$lastColumn.'7',
            'A15:'.$lastColumn.'15',
            'A'.$noteRow.':'.$lastColumn.$noteRow,
        ];

        $mergeCells = '<mergeCells count="'.count($merges).'">';
        foreach ($merges as $merge) {
            $mergeCells .= '<mergeCell ref="'.$merge.'"/>';
        }
        $mergeCells .= '</mergeCells>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" mc:Ignorable="x14ac" xmlns:x14ac="http://schemas.microsoft.com/office/spreadsheetml/2009/9/ac">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<dimension ref="A1:'.$lastColumn.$noteRow.'"/>'
            .'<sheetViews><sheetView tabSelected="1" view="pageLayout" zoomScaleNormal="100" workbookViewId="0"><selection activeCell="A6" sqref="A6:H6"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15" x14ac:dyDescent="0.25"/>'
            .'<cols>'
            .'<col min="1" max="1" width="15.28515625" customWidth="1"/>'
            .'<col min="2" max="2" width="55" customWidth="1"/>'
            .'<col min="3" max="3" width="14" customWidth="1"/>'
            .'<col min="4" max="4" width="14" customWidth="1"/>'
            .'<col min="5" max="6" width="24" customWidth="1"/>'
            .'<col min="7" max="7" width="22" customWidth="1"/>'
            .'<col min="8" max="8" width="17" customWidth="1"/>'
            .'<col min="9" max="9" width="17" customWidth="1"/>'
            .'<col min="10" max="10" width="16" customWidth="1"/>'
            .'</cols>'
            .'<sheetData>'.implode('', $rows).'</sheetData>'
            .$mergeCells
            .'<pageMargins left="0.16" right="0.16" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            .'<pageSetup scale="71" orientation="landscape" r:id="rId1"/>'
            .'<drawing r:id="rId2"/>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, string>  $cells
     */
    private static function row(int $number, array $cells, float $height): string
    {
        return '<row r="'.$number.'" spans="1:10" ht="'.self::number($height).'" customHeight="1" x14ac:dyDescent="0.25">'
            .implode('', $cells)
            .'</row>';
    }

    /**
     * @param  array<int, string>  $cells
     */
    private static function customFormatRow(int $number, array $cells, float $height): string
    {
        return '<row r="'.$number.'" spans="1:10" s="5" customFormat="1" ht="'.self::number($height).'" customHeight="1" x14ac:dyDescent="0.25">'
            .implode('', $cells)
            .'</row>';
    }

    private static function blankRow(int $number, float $height): string
    {
        return '<row r="'.$number.'" spans="1:10" ht="'.self::number($height).'" customHeight="1" x14ac:dyDescent="0.25"/>';
    }

    private static function cell(string $reference, int $style, ?string $value): string
    {
        if ($value === null) {
            return '<c r="'.$reference.'" s="'.$style.'"/>';
        }

        return '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($value).'</t></is></c>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.2f', $value), '0'), '.');
    }

    /**
     * @param  array<string, string>  $files
     */
    private static function zip(array $files): string
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'xlsx_');

        if ($temporaryPath === false) {
            throw new \RuntimeException('Unable to create a temporary file for the Excel export.');
        }

        $zip = new ZipArchive;

        if ($zip->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create the Excel export.');
        }

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        $contents = file_get_contents($temporaryPath);
        unlink($temporaryPath);

        if ($contents === false) {
            throw new \RuntimeException('Unable to read the Excel export.');
        }

        return $contents;
    }
}
