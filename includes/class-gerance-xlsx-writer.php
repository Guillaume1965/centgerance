<?php
/**
 * Classe Gerance_XLSX_Writer.
 *
 * Mini-writer Excel .xlsx pur PHP, sans dépendance externe.
 * Génère un fichier Excel 2007+ valide à partir d'un tableau de feuilles.
 *
 * Format .xlsx = archive ZIP contenant des fichiers XML (OOXML / ECMA-376).
 * Implémentation minimale couvrant nos besoins : feuilles avec en-têtes,
 * cellules texte/nombre/date, formatage des montants en CHF, largeurs de colonnes.
 *
 * Usage :
 *   $writer = new Gerance_XLSX_Writer();
 *   $writer->add_sheet('Compte exploitation', $rows);  // $rows[0] = headers, [1..] = data
 *   $writer->save_to_file('/tmp/export.xlsx');
 *   // ou : $writer->stream_download('export.xlsx');
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_XLSX_Writer {

    private $sheets = array();
    private $strings = array();
    private $string_index = array();

    /**
     * Ajoute une feuille.
     *
     * @param string $name   Nom de la feuille (max 31 chars, certains caractères interdits)
     * @param array  $rows   Tableau de lignes. Chaque ligne est un array de cellules.
     *                       Cellules peuvent être :
     *                         - string : texte
     *                         - int/float : nombre
     *                         - array{ value, type }  type ∈ 'text', 'number', 'money', 'date', 'percent', 'header'
     * @param array  $widths Largeurs de colonnes (en caractères). Optionnel.
     */
    public function add_sheet( $name, $rows, $widths = array() ) {
        // Sanitize name (Excel limite)
        $name = preg_replace( '/[\\\\\/\?\*\[\]:]/', '', $name );
        $name = mb_substr( $name, 0, 31 );
        $this->sheets[] = array(
            'name'   => $name,
            'rows'   => $rows,
            'widths' => $widths,
        );
    }

    /**
     * Sauvegarde le fichier .xlsx sur disque.
     */
    public function save_to_file( $filepath ) {
        $zip = new ZipArchive();
        if ( file_exists( $filepath ) ) @unlink( $filepath );
        if ( $zip->open( $filepath, ZipArchive::CREATE ) !== true ) {
            return false;
        }
        $this->build_zip( $zip );
        $zip->close();
        return true;
    }

    /**
     * Stream le fichier en download (headers + output).
     */
    public function stream_download( $filename = 'export.xlsx' ) {
        $tmp = tempnam( sys_get_temp_dir(), 'xlsx_' );
        if ( ! $this->save_to_file( $tmp ) ) {
            return false;
        }
        while ( ob_get_level() > 0 ) { ob_end_clean(); }
        header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . filesize( $tmp ) );
        readfile( $tmp );
        @unlink( $tmp );
        exit;
    }

    /**
     * Index une chaîne dans la table des chaînes partagées (sharedStrings).
     */
    private function intern_string( $s ) {
        if ( isset( $this->string_index[ $s ] ) ) {
            return $this->string_index[ $s ];
        }
        $idx = count( $this->strings );
        $this->strings[] = $s;
        $this->string_index[ $s ] = $idx;
        return $idx;
    }

    /**
     * Convertit un index de colonne (0-indexed) en lettre Excel : A, B, ..., Z, AA, ...
     */
    private function col_letter( $idx ) {
        $letter = '';
        $idx++;
        while ( $idx > 0 ) {
            $rem = ( $idx - 1 ) % 26;
            $letter = chr( 65 + $rem ) . $letter;
            $idx = (int) ( ( $idx - 1 ) / 26 );
        }
        return $letter;
    }

    /**
     * Construit l'archive ZIP.
     */
    private function build_zip( $zip ) {
        // [Content_Types].xml
        $zip->addFromString( '[Content_Types].xml', $this->xml_content_types() );

        // _rels/.rels
        $zip->addFromString( '_rels/.rels', $this->xml_root_rels() );

        // xl/workbook.xml
        $zip->addFromString( 'xl/workbook.xml', $this->xml_workbook() );

        // xl/_rels/workbook.xml.rels
        $zip->addFromString( 'xl/_rels/workbook.xml.rels', $this->xml_workbook_rels() );

        // xl/styles.xml
        $zip->addFromString( 'xl/styles.xml', $this->xml_styles() );

        // Feuilles + collecte des strings
        foreach ( $this->sheets as $i => $sheet ) {
            $zip->addFromString( 'xl/worksheets/sheet' . ( $i + 1 ) . '.xml', $this->xml_sheet( $sheet ) );
        }

        // sharedStrings.xml (après que tous les sheets aient été convertis pour remplir $this->strings)
        $zip->addFromString( 'xl/sharedStrings.xml', $this->xml_shared_strings() );
    }

    private function xml_content_types() {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
             . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
             . '<Default Extension="xml" ContentType="application/xml"/>'
             . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
             . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
             . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>';
        foreach ( $this->sheets as $i => $sheet ) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . ( $i + 1 ) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $xml .= '</Types>';
        return $xml;
    }

    private function xml_root_rels() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
             . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
             . '</Relationships>';
    }

    private function xml_workbook() {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
             . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
             . '<sheets>';
        foreach ( $this->sheets as $i => $sheet ) {
            $xml .= '<sheet name="' . htmlspecialchars( $sheet['name'], ENT_QUOTES, 'UTF-8' ) .
                    '" sheetId="' . ( $i + 1 ) . '" r:id="rId' . ( $i + 1 ) . '"/>';
        }
        $xml .= '</sheets></workbook>';
        return $xml;
    }

    private function xml_workbook_rels() {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ( $this->sheets as $i => $sheet ) {
            $xml .= '<Relationship Id="rId' . ( $i + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ( $i + 1 ) . '.xml"/>';
        }
        $next = count( $this->sheets ) + 1;
        $xml .= '<Relationship Id="rId' . $next . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $xml .= '<Relationship Id="rId' . ( $next + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';
        $xml .= '</Relationships>';
        return $xml;
    }

    /**
     * Styles : numFmts + cellXfs.
     * Format styles utilisés (indices) :
     *   0 = default
     *   1 = header (bold, fond gris, alignement centre)
     *   2 = money (CHF, 2 décimales)
     *   3 = date (dd.mm.yyyy)
     *   4 = number (entier ou 2 décimales)
     *   5 = percent (1 décimale)
     */
    private function xml_styles() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . '<numFmts count="3">'
             . '<numFmt numFmtId="164" formatCode="#,##0.00\\ &quot;CHF&quot;"/>'
             . '<numFmt numFmtId="165" formatCode="dd/mm/yyyy"/>'
             . '<numFmt numFmtId="166" formatCode="0.0%"/>'
             . '</numFmts>'
             . '<fonts count="2">'
             . '<font><sz val="11"/><name val="Calibri"/></font>'
             . '<font><sz val="11"/><name val="Calibri"/><b/><color rgb="FFFFFFFF"/></font>'
             . '</fonts>'
             . '<fills count="3">'
             . '<fill><patternFill patternType="none"/></fill>'
             . '<fill><patternFill patternType="gray125"/></fill>'
             . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/><bgColor indexed="64"/></patternFill></fill>'
             . '</fills>'
             . '<borders count="2">'
             . '<border><left/><right/><top/><bottom/><diagonal/></border>'
             . '<border><left style="thin"><color rgb="FFCCCCCC"/></left><right style="thin"><color rgb="FFCCCCCC"/></right><top style="thin"><color rgb="FFCCCCCC"/></top><bottom style="thin"><color rgb="FFCCCCCC"/></bottom></border>'
             . '</borders>'
             . '<cellXfs count="6">'
             . '<xf fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                              // 0 default
             . '<xf fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 1 header
             . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' // 2 money
             . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' // 3 date
             . '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' // 4 number
             . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' // 5 percent
             . '</cellXfs>'
             . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
             . '</styleSheet>';
    }

    private function xml_sheet( $sheet ) {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        // Largeurs de colonnes
        if ( ! empty( $sheet['widths'] ) ) {
            $xml .= '<cols>';
            foreach ( $sheet['widths'] as $i => $w ) {
                $xml .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . (float) $w . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach ( $sheet['rows'] as $row_idx => $row ) {
            $row_num = $row_idx + 1;
            $xml .= '<row r="' . $row_num . '">';
            foreach ( $row as $col_idx => $cell ) {
                $col_letter = $this->col_letter( $col_idx );
                $ref = $col_letter . $row_num;

                // Normaliser la cellule
                $value = $cell;
                $type = 'auto';
                if ( is_array( $cell ) && isset( $cell['value'] ) ) {
                    $value = $cell['value'];
                    $type = $cell['type'] ?? 'auto';
                }

                // Cellule vide
                if ( $value === null || $value === '' ) {
                    $xml .= '<c r="' . $ref . '"/>';
                    continue;
                }

                // Détection auto type
                if ( $type === 'auto' ) {
                    if ( is_int( $value ) || ( is_float( $value ) ) ) {
                        $type = 'number';
                    } else {
                        $type = 'text';
                    }
                }

                $style_id = 0;
                $is_number = false;
                $cell_value = '';

                switch ( $type ) {
                    case 'header':
                        $style_id = 1;
                        $str_id = $this->intern_string( (string) $value );
                        $xml .= '<c r="' . $ref . '" s="' . $style_id . '" t="s"><v>' . $str_id . '</v></c>';
                        break;
                    case 'money':
                        $style_id = 2;
                        $xml .= '<c r="' . $ref . '" s="' . $style_id . '"><v>' . (float) $value . '</v></c>';
                        break;
                    case 'date':
                        $style_id = 3;
                        // Convertir date YYYY-MM-DD en serial Excel (jours depuis 1900-01-01, avec bug 1900 leap)
                        $serial = $this->date_to_excel_serial( (string) $value );
                        if ( $serial === null ) {
                            $str_id = $this->intern_string( (string) $value );
                            $xml .= '<c r="' . $ref . '" t="s"><v>' . $str_id . '</v></c>';
                        } else {
                            $xml .= '<c r="' . $ref . '" s="' . $style_id . '"><v>' . $serial . '</v></c>';
                        }
                        break;
                    case 'number':
                        $style_id = 4;
                        $xml .= '<c r="' . $ref . '" s="' . $style_id . '"><v>' . (float) $value . '</v></c>';
                        break;
                    case 'percent':
                        $style_id = 5;
                        $xml .= '<c r="' . $ref . '" s="' . $style_id . '"><v>' . ( (float) $value / 100 ) . '</v></c>';
                        break;
                    case 'text':
                    default:
                        $str_id = $this->intern_string( (string) $value );
                        $xml .= '<c r="' . $ref . '" t="s"><v>' . $str_id . '</v></c>';
                        break;
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        // Auto-filter sur la 1ère ligne si > 1 ligne
        if ( count( $sheet['rows'] ) > 1 ) {
            $last_col = $this->col_letter( max( 0, count( $sheet['rows'][0] ) - 1 ) );
            $xml .= '<autoFilter ref="A1:' . $last_col . count( $sheet['rows'] ) . '"/>';
        }

        $xml .= '</worksheet>';
        return $xml;
    }

    private function xml_shared_strings() {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
             . 'count="' . count( $this->strings ) . '" uniqueCount="' . count( $this->strings ) . '">';
        foreach ( $this->strings as $s ) {
            $xml .= '<si><t xml:space="preserve">' . htmlspecialchars( $s, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '</t></si>';
        }
        $xml .= '</sst>';
        return $xml;
    }

    /**
     * Convertit date YYYY-MM-DD en serial Excel (1 = 1900-01-01).
     * Tient compte du bug Excel 1900 (1900-02-29 fictif).
     */
    private function date_to_excel_serial( $date_str ) {
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $date_str, $m ) ) return null;
        $year = (int) $m[1]; $month = (int) $m[2]; $day = (int) $m[3];
        if ( $year < 1900 ) return null;
        $unix = mktime( 12, 0, 0, $month, $day, $year );
        if ( $unix === false ) return null;
        // Excel : 1900-01-01 = serial 1 (mais bug : 1900-02-29 considéré valide)
        // → serial = (jours depuis 1899-12-30)
        $epoch_unix = mktime( 12, 0, 0, 12, 30, 1899 );
        return (int) round( ( $unix - $epoch_unix ) / 86400 );
    }
}
