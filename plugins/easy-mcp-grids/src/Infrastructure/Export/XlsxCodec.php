<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure\Export;

use EasyMCP\Grids\Domain\CellNormalizer;
use EasyMCP\Grids\Domain\Exception\GridException;
use EasyMCP\Grids\Domain\Service\SpreadsheetCodecInterface;

final class XlsxCodec implements SpreadsheetCodecInterface {

	public function encode( array $sheet ): string {
		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new GridException( 'ZipArchive is required for Excel export.', 'xlsx_unavailable' );
		}
		$columns = isset( $sheet['columns'] ) && is_array( $sheet['columns'] ) ? $sheet['columns'] : [];
		$rows    = isset( $sheet['rows'] ) && is_array( $sheet['rows'] ) ? $sheet['rows'] : [];
		$name    = isset( $sheet['grid']['name'] ) ? (string) $sheet['grid']['name'] : 'Grid';
		$pack    = $this->style_pack( $columns, $rows );
		$tmp     = wp_tempnam( 'emg.xlsx' );
		if ( ! is_string( $tmp ) || $tmp === '' ) {
			throw new GridException( 'Could not create Excel temp file.', 'xlsx_failed' );
		}
		$zip = new \ZipArchive();
		if ( $zip->open( $tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) !== true ) {
			throw new GridException( 'Could not write Excel file.', 'xlsx_failed' );
		}
		$zip->addFromString( '[Content_Types].xml', $this->content_types() );
		$zip->addFromString( '_rels/.rels', $this->root_rels() );
		$zip->addFromString( 'xl/workbook.xml', $this->workbook_xml( $name ) );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $this->workbook_rels() );
		$zip->addFromString( 'xl/styles.xml', $this->styles_xml( $pack ) );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $this->sheet_xml( $columns, $rows, $pack['map'] ) );
		$zip->close();
		$bytes = file_get_contents( $tmp );
		wp_delete_file( $tmp );
		if ( ! is_string( $bytes ) || $bytes === '' ) {
			throw new GridException( 'Could not read Excel file.', 'xlsx_failed' );
		}
		return $bytes;
	}

	public function decode( string $bytes, string $filename ): array {
		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new GridException( 'ZipArchive is required for Excel import.', 'xlsx_unavailable' );
		}
		$tmp = wp_tempnam( 'emg-in.xlsx' );
		if ( ! is_string( $tmp ) || $tmp === '' ) {
			throw new GridException( 'Could not create Excel temp file.', 'xlsx_failed' );
		}
		file_put_contents( $tmp, $bytes );
		$zip = new \ZipArchive();
		if ( $zip->open( $tmp ) !== true ) {
			wp_delete_file( $tmp );
			throw new GridException( 'Invalid Excel file.', 'xlsx_invalid' );
		}
		$shared = $this->parse_shared( (string) $zip->getFromName( 'xl/sharedStrings.xml' ) );
		$style  = $this->parse_styles( (string) $zip->getFromName( 'xl/styles.xml' ) );
		$sheet  = (string) $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		if ( $sheet === '' ) {
			$sheet = $this->first_sheet( $zip );
		}
		$zip->close();
		wp_delete_file( $tmp );
		$matrix = $this->parse_sheet( $sheet, $shared, $style );
		$base   = preg_replace( '/\.[^.]+$/', '', basename( $filename ) );
		$name   = is_string( $base ) && $base !== '' ? $base : 'Imported Excel';
		return SheetBuilder::from_matrix( $matrix, $name );
	}

	/**
	 * @param array<int, array<string, mixed>> $columns
	 * @param array<int, array<string, mixed>> $rows
	 * @return array{fonts:array<int,array{color:string,bold:bool}>,fills:array<int,string>,xfs:array<int,array{font:int,fill:int}>,map:array<string,int>}
	 */
	private function style_pack( array $columns, array $rows ): array {
		$fonts = [ [ 'color' => '', 'bold' => false ] ];
		$fills = [ '', '' ];
		$xfs   = [ [ 'font' => 0, 'fill' => 0 ] ];
		$map   = [ '|' => 0 ];
		$font_map = [ '|' => 0 ];
		$fill_map = [ '' => 0 ];
		foreach ( $rows as $row ) {
			$cells = isset( $row['cells'] ) && is_array( $row['cells'] ) ? $row['cells'] : [];
			foreach ( $columns as $col ) {
				$key  = isset( $col['key'] ) ? (string) $col['key'] : '';
				$cell = isset( $cells[ $key ] ) ? CellNormalizer::cell( $cells[ $key ] ) : CellNormalizer::cell( [] );
				$sig  = $cell['color'] . '|' . ( $cell['bold'] ? '1' : '0' ) . '|' . $cell['bg'];
				if ( isset( $map[ $sig ] ) ) {
					continue;
				}
				$fk = $cell['color'] . '|' . ( $cell['bold'] ? '1' : '0' );
				if ( ! isset( $font_map[ $fk ] ) ) {
					$font_map[ $fk ] = count( $fonts );
					$fonts[]         = [ 'color' => $cell['color'], 'bold' => $cell['bold'] ];
				}
				$fill_id = 0;
				if ( $cell['bg'] !== '' ) {
					if ( ! isset( $fill_map[ $cell['bg'] ] ) ) {
						$fill_map[ $cell['bg'] ] = count( $fills );
						$fills[]                 = $cell['bg'];
					}
					$fill_id = $fill_map[ $cell['bg'] ];
				}
				$map[ $sig ] = count( $xfs );
				$xfs[]       = [
					'font' => $font_map[ $fk ],
					'fill' => $fill_id,
				];
			}
		}
		return [
			'fonts' => $fonts,
			'fills' => $fills,
			'xfs'   => $xfs,
			'map'   => $map,
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $columns
	 * @param array<int, array<string, mixed>> $rows
	 * @param array<string, int>               $map
	 */
	private function sheet_xml( array $columns, array $rows, array $map ): string {
		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
		$xml .= '<row r="1">';
		foreach ( $columns as $i => $col ) {
			$ref   = $this->col_letter( (int) $i ) . '1';
			$title = isset( $col['title'] ) ? (string) $col['title'] : '';
			$xml  .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $this->xml( $title ) . '</t></is></c>';
		}
		$xml .= '</row>';
		$r = 2;
		foreach ( $rows as $row ) {
			$cells = isset( $row['cells'] ) && is_array( $row['cells'] ) ? $row['cells'] : [];
			$xml  .= '<row r="' . $r . '">';
			foreach ( $columns as $i => $col ) {
				$key  = isset( $col['key'] ) ? (string) $col['key'] : '';
				$cell = isset( $cells[ $key ] ) ? CellNormalizer::cell( $cells[ $key ] ) : CellNormalizer::cell( [] );
				$sig  = $cell['color'] . '|' . ( $cell['bold'] ? '1' : '0' ) . '|' . $cell['bg'];
				$sid  = isset( $map[ $sig ] ) ? (int) $map[ $sig ] : 0;
				$ref  = $this->col_letter( (int) $i ) . $r;
				$xml .= '<c r="' . $ref . '" t="inlineStr" s="' . $sid . '"><is><t xml:space="preserve">' . $this->xml( $cell['v'] ) . '</t></is></c>';
			}
			$xml .= '</row>';
			$r++;
		}
		$xml .= '</sheetData></worksheet>';
		return $xml;
	}

	/**
	 * @param array{fonts:array<int,array{color:string,bold:bool}>,fills:array<int,string>,xfs:array<int,array{font:int,fill:int}>} $pack
	 */
	private function styles_xml( array $pack ): string {
		$fonts_xml = '';
		foreach ( $pack['fonts'] as $font ) {
			$color      = $font['color'] !== '' ? '<color rgb="FF' . strtoupper( ltrim( $font['color'], '#' ) ) . '"/>' : '<color theme="1"/>';
			$bold       = $font['bold'] ? '<b/>' : '';
			$fonts_xml .= '<font><sz val="11"/>' . $color . '<name val="Calibri"/>' . $bold . '</font>';
		}
		$fills_xml = '';
		foreach ( $pack['fills'] as $i => $fill ) {
			if ( $i === 0 ) {
				$fills_xml .= '<fill><patternFill patternType="none"/></fill>';
				continue;
			}
			if ( $i === 1 && $fill === '' ) {
				$fills_xml .= '<fill><patternFill patternType="gray125"/></fill>';
				continue;
			}
			$rgb        = 'FF' . strtoupper( ltrim( $fill, '#' ) );
			$fills_xml .= '<fill><patternFill patternType="solid"><fgColor rgb="' . $rgb . '"/><bgColor indexed="64"/></patternFill></fill>';
		}
		$xf_xml = '';
		foreach ( $pack['xfs'] as $xf ) {
			$xf_xml .= '<xf numFmtId="0" fontId="' . (int) $xf['font'] . '" fillId="' . (int) $xf['fill'] . '" borderId="0" xfId="0" applyFont="1" applyFill="1"/>';
		}
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="' . count( $pack['fonts'] ) . '">' . $fonts_xml . '</fonts>'
			. '<fills count="' . count( $pack['fills'] ) . '">' . $fills_xml . '</fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="' . count( $pack['xfs'] ) . '">' . $xf_xml . '</cellXfs>'
			. '</styleSheet>';
	}

	private function content_types(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '</Types>';
	}

	private function root_rels(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';
	}

	private function workbook_xml( string $name ): string {
		$safe = $this->xml( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 31 ) : substr( $name, 0, 31 ) );
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . $safe . '" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>';
	}

	private function workbook_rels(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>';
	}

	/**
	 * @return string[]
	 */
	private function parse_shared( string $xml ): array {
		if ( $xml === '' ) {
			return [];
		}
		$node = @simplexml_load_string( $xml );
		if ( ! $node ) {
			return [];
		}
		$out = [];
		foreach ( $node->si as $si ) {
			$text = '';
			if ( isset( $si->t ) ) {
				$text = (string) $si->t;
			} elseif ( isset( $si->r ) ) {
				foreach ( $si->r as $run ) {
					$text .= (string) $run->t;
				}
			}
			$out[] = $text;
		}
		return $out;
	}

	/**
	 * @return array{fonts:array<int,array{color:string,bold:bool}>,fills:array<int,string>,xfs:array<int,array{font:int,fill:int}>}
	 */
	private function parse_styles( string $xml ): array {
		$empty = [
			'fonts' => [ [ 'color' => '', 'bold' => false ] ],
			'fills' => [ '', '' ],
			'xfs'   => [ [ 'font' => 0, 'fill' => 0 ] ],
		];
		if ( $xml === '' ) {
			return $empty;
		}
		$node = @simplexml_load_string( $xml );
		if ( ! $node ) {
			return $empty;
		}
		$fonts = [];
		if ( isset( $node->fonts->font ) ) {
			foreach ( $node->fonts->font as $font ) {
				$color = '';
				if ( isset( $font->color['rgb'] ) ) {
					$color = CellNormalizer::color( (string) $font->color['rgb'] );
				}
				$fonts[] = [
					'color' => $color,
					'bold'  => isset( $font->b ),
				];
			}
		}
		$fills = [];
		if ( isset( $node->fills->fill ) ) {
			foreach ( $node->fills->fill as $fill ) {
				$rgb = '';
				if ( isset( $fill->patternFill->fgColor['rgb'] ) ) {
					$rgb = CellNormalizer::color( (string) $fill->patternFill->fgColor['rgb'] );
				}
				$fills[] = $rgb;
			}
		}
		$xfs = [];
		if ( isset( $node->cellXfs->xf ) ) {
			foreach ( $node->cellXfs->xf as $xf ) {
				$xfs[] = [
					'font' => isset( $xf['fontId'] ) ? (int) $xf['fontId'] : 0,
					'fill' => isset( $xf['fillId'] ) ? (int) $xf['fillId'] : 0,
				];
			}
		}
		return [
			'fonts' => $fonts === [] ? $empty['fonts'] : $fonts,
			'fills' => $fills === [] ? $empty['fills'] : $fills,
			'xfs'   => $xfs === [] ? $empty['xfs'] : $xfs,
		];
	}

	/**
	 * @param string[] $shared
	 * @param array{fonts:array<int,array{color:string,bold:bool}>,fills:array<int,string>,xfs:array<int,array{font:int,fill:int}>} $style
	 * @return array<int, array<int, array<string, mixed>|string>>
	 */
	private function parse_sheet( string $xml, array $shared, array $style ): array {
		if ( $xml === '' ) {
			throw new GridException( 'Excel worksheet is empty.', 'xlsx_invalid' );
		}
		$node = @simplexml_load_string( $xml );
		if ( ! $node ) {
			throw new GridException( 'Could not parse Excel worksheet.', 'xlsx_invalid' );
		}
		$matrix = [];
		$rows   = $this->xml_rows( $node );
		if ( $rows === [] ) {
			return $matrix;
		}
		foreach ( $rows as $row ) {
			$line = [];
			$cells = $this->xml_children( $row, 'c' );
			if ( $cells ) {
				foreach ( $cells as $c ) {
					$ref = isset( $c['r'] ) ? (string) $c['r'] : '';
					$col = $this->col_index( $ref );
					if ( $col < 0 ) {
						continue;
					}
					$type  = isset( $c['t'] ) ? (string) $c['t'] : '';
					$sid   = isset( $c['s'] ) ? (int) $c['s'] : 0;
					$value = $this->cell_value( $c, $type, $shared );
					$cell  = [ 'v' => $value ];
					if ( isset( $style['xfs'][ $sid ] ) ) {
						$xf = $style['xfs'][ $sid ];
						if ( isset( $style['fills'][ $xf['fill'] ] ) && $style['fills'][ $xf['fill'] ] !== '' ) {
							$cell['bg'] = $style['fills'][ $xf['fill'] ];
						}
						if ( isset( $style['fonts'][ $xf['font'] ] ) ) {
							$font = $style['fonts'][ $xf['font'] ];
							if ( $font['color'] !== '' ) {
								$cell['color'] = $font['color'];
							}
							$cell['bold'] = $font['bold'];
						}
					}
					$line[ $col ] = $cell;
				}
			}
			if ( $line === [] ) {
				$matrix[] = [];
				continue;
			}
			$max  = max( array_keys( $line ) );
			$flat = [];
			for ( $i = 0; $i <= $max; $i++ ) {
				$flat[ $i ] = isset( $line[ $i ] ) ? $line[ $i ] : '';
			}
			$matrix[] = $flat;
		}
		return $matrix;
	}

	/**
	 * @param \SimpleXMLElement $c
	 * @param string[]          $shared
	 */
	private function cell_value( $c, string $type, array $shared ): string {
		if ( $type === 's' ) {
			$v   = $this->xml_children( $c, 'v' );
			$idx = $v ? (int) (string) $v : 0;
			return isset( $shared[ $idx ] ) ? (string) $shared[ $idx ] : '';
		}
		if ( $type === 'inlineStr' ) {
			$is = $this->xml_children( $c, 'is' );
			if ( $is && isset( $is->t ) ) {
				return (string) $is->t;
			}
			$text = '';
			if ( $is && isset( $is->r ) ) {
				foreach ( $is->r as $run ) {
					$text .= (string) $run->t;
				}
			}
			return $text;
		}
		if ( $type === 'b' ) {
			$v = $this->xml_children( $c, 'v' );
			return ( (string) $v ) === '1' ? '1' : '0';
		}
		$v = $this->xml_children( $c, 'v' );
		return $v ? (string) $v : '';
	}

	/**
	 * @return \SimpleXMLElement|null
	 */
	private function xml_children( \SimpleXMLElement $node, string $name ) {
		if ( isset( $node->{$name} ) ) {
			return $node->{$name};
		}
		$ns  = $node->getNamespaces( true );
		$uri = isset( $ns[''] ) ? $ns[''] : 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$ch  = $node->children( $uri );
		return isset( $ch->{$name} ) ? $ch->{$name} : null;
	}

	/**
	 * @return \SimpleXMLElement[]
	 */
	private function xml_rows( \SimpleXMLElement $node ): array {
		if ( isset( $node->sheetData->row ) ) {
			$out = [];
			foreach ( $node->sheetData->row as $row ) {
				$out[] = $row;
			}
			return $out;
		}
		$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$node->registerXPathNamespace( 'm', $ns );
		$found = $node->xpath( '//m:sheetData/m:row' );
		return is_array( $found ) ? $found : [];
	}

	private function first_sheet( \ZipArchive $zip ): string {
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex( $i );
			if ( is_string( $name ) && strpos( $name, 'xl/worksheets/' ) === 0 && substr( $name, -4 ) === '.xml' ) {
				return (string) $zip->getFromIndex( $i );
			}
		}
		return '';
	}

	private function col_letter( int $index ): string {
		$n = $index + 1;
		$s = '';
		while ( $n > 0 ) {
			$m = ( $n - 1 ) % 26;
			$s = chr( 65 + $m ) . $s;
			$n = intdiv( $n - 1, 26 );
		}
		return $s;
	}

	private function col_index( string $ref ): int {
		if ( ! preg_match( '/^([A-Z]+)/i', $ref, $m ) ) {
			return -1;
		}
		$letters = strtoupper( $m[1] );
		$n       = 0;
		$len     = strlen( $letters );
		for ( $i = 0; $i < $len; $i++ ) {
			$n = $n * 26 + ( ord( $letters[ $i ] ) - 64 );
		}
		return $n - 1;
	}

	private function xml( string $value ): string {
		return htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
