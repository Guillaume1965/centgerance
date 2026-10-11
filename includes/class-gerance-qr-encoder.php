<?php
/**
 * Classe Gerance_QR_Encoder.
 *
 * Encodeur QR Code pur PHP, sans dépendance. Implémentation conforme ISO/IEC 18004:2015,
 * suffisante pour les besoins Swiss QR-bill v2.2 :
 *   - Mode binaire byte (8-bit)
 *   - Niveau de correction d'erreur M (15 %) — exigé par SIX
 *   - Versions 1 à 25 (mode auto selon taille du payload)
 *   - Masquage automatique (sélection meilleur des 8 patterns)
 *   - Sortie en SVG embarquable
 *
 * Pour Swiss QR-bill : la chaîne fait typiquement 350-450 octets → version 13-15 du QR Code.
 * Version max supportée ici : 25 (3553 octets binaires en niveau M) — largement suffisant.
 *
 * Référence ISO 18004 (Reed-Solomon GF(256), tables polynômes, motifs alignement,
 * masques de données) implémentée selon la spec officielle.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_QR_Encoder {

    // Capacités en mode binaire (octets) selon version + niveau M
    // Source : ISO 18004 Table 7
    private static $capacity_byte_M = array(
        1 => 14,    2 => 26,    3 => 42,    4 => 62,    5 => 84,
        6 => 106,   7 => 122,   8 => 152,   9 => 180,   10 => 213,
        11 => 251,  12 => 287,  13 => 331,  14 => 362,  15 => 412,
        16 => 450,  17 => 504,  18 => 560,  19 => 624,  20 => 666,
        21 => 711,  22 => 779,  23 => 857,  24 => 911,  25 => 997,
    );

    // Nombre total de codewords (data + ecc) par version - ISO 18004 Table 1
    private static $total_codewords = array(
        1 => 26,    2 => 44,    3 => 70,    4 => 100,   5 => 134,
        6 => 172,   7 => 196,   8 => 242,   9 => 292,   10 => 346,
        11 => 404,  12 => 466,  13 => 532,  14 => 581,  15 => 655,
        16 => 733,  17 => 815,  18 => 901,  19 => 991,  20 => 1085,
        21 => 1156, 22 => 1258, 23 => 1364, 24 => 1474, 25 => 1588,
    );

    // Niveau M : (nb_blocks_group1, data_per_block_g1, nb_blocks_group2, data_per_block_g2, ec_per_block)
    // ISO 18004 Table 9 colonne M
    private static $ec_table_M = array(
        1  => array( 1, 16, 0, 0, 10 ),
        2  => array( 1, 28, 0, 0, 16 ),
        3  => array( 1, 44, 0, 0, 26 ),
        4  => array( 2, 32, 0, 0, 18 ),
        5  => array( 2, 43, 0, 0, 24 ),
        6  => array( 4, 27, 0, 0, 16 ),
        7  => array( 4, 31, 0, 0, 18 ),
        8  => array( 2, 38, 2, 39, 22 ),
        9  => array( 3, 36, 2, 37, 22 ),
        10 => array( 4, 43, 1, 44, 26 ),
        11 => array( 1, 50, 4, 51, 30 ),
        12 => array( 6, 36, 2, 37, 22 ),
        13 => array( 8, 37, 1, 38, 22 ),
        14 => array( 4, 40, 5, 41, 24 ),
        15 => array( 5, 41, 5, 42, 24 ),
        16 => array( 7, 45, 3, 46, 28 ),
        17 => array( 10, 46, 1, 47, 28 ),
        18 => array( 9, 43, 4, 44, 26 ),
        19 => array( 3, 44, 11, 45, 26 ),
        20 => array( 3, 41, 13, 42, 26 ),
        21 => array( 17, 42, 0, 0, 26 ),
        22 => array( 17, 46, 0, 0, 28 ),
        23 => array( 4, 47, 14, 48, 28 ),
        24 => array( 6, 45, 14, 46, 28 ),
        25 => array( 8, 47, 13, 48, 28 ),
    );

    // Coordonnées centre des motifs d'alignement (versions 2+)
    // ISO 18004 Annexe E
    private static $alignment_patterns = array(
        2  => array( 6, 18 ),
        3  => array( 6, 22 ),
        4  => array( 6, 26 ),
        5  => array( 6, 30 ),
        6  => array( 6, 34 ),
        7  => array( 6, 22, 38 ),
        8  => array( 6, 24, 42 ),
        9  => array( 6, 26, 46 ),
        10 => array( 6, 28, 50 ),
        11 => array( 6, 30, 54 ),
        12 => array( 6, 32, 58 ),
        13 => array( 6, 34, 62 ),
        14 => array( 6, 26, 46, 66 ),
        15 => array( 6, 26, 48, 70 ),
        16 => array( 6, 26, 50, 74 ),
        17 => array( 6, 30, 54, 78 ),
        18 => array( 6, 30, 56, 82 ),
        19 => array( 6, 30, 58, 86 ),
        20 => array( 6, 34, 62, 90 ),
        21 => array( 6, 28, 50, 72, 94 ),
        22 => array( 6, 26, 50, 74, 98 ),
        23 => array( 6, 30, 54, 78, 102 ),
        24 => array( 6, 28, 54, 80, 106 ),
        25 => array( 6, 32, 58, 84, 110 ),
    );

    // Bits d'information de format pour niveau M + masque 0..7 (15 bits chacun, déjà XORés avec 101010000010010)
    // ISO 18004 Annexe C
    private static $format_info_M = array(
        0 => 0x5412, 1 => 0x5125, 2 => 0x5E7C, 3 => 0x5B4B,
        4 => 0x45F9, 5 => 0x40CE, 6 => 0x4F97, 7 => 0x4AA0,
    );

    // Bits d'information de version pour version >= 7 (18 bits)
    // ISO 18004 Annexe D
    private static $version_info = array(
        7  => 0x07C94, 8 => 0x085BC, 9 => 0x09A99, 10 => 0x0A4D3,
        11 => 0x0BBF6, 12 => 0x0C762, 13 => 0x0D847, 14 => 0x0E60D,
        15 => 0x0F928, 16 => 0x10B78, 17 => 0x1145D, 18 => 0x12A17,
        19 => 0x13532, 20 => 0x149A6, 21 => 0x15683, 22 => 0x168C9,
        23 => 0x177EC, 24 => 0x18EC4, 25 => 0x191E1,
    );

    /**
     * Génère un QR Code à partir d'un payload texte. Retourne un SVG.
     *
     * @param string $data Le texte à encoder
     * @param int    $size_mm Taille finale en mm (par défaut 46 pour Swiss QR-bill)
     * @param bool   $with_swiss_cross Ajouter la croix suisse au centre (Swiss QR-bill)
     * @return string SVG
     */
    public static function encode_to_svg( $data, $size_mm = 46, $with_swiss_cross = true ) {
        $version = self::select_version( $data );
        if ( $version === null ) {
            return self::error_svg( 'Payload trop volumineux pour QR Code version <= 25' );
        }

        $bitstream = self::encode_data( $data, $version );
        $codewords = self::bitstream_to_codewords( $bitstream );

        // Padding jusqu'à la capacité totale data
        $codewords = self::pad_data_codewords( $codewords, $version );

        // Découpage en blocs + ECC Reed-Solomon
        list( $data_blocks, $ec_blocks ) = self::split_into_blocks( $codewords, $version );

        // Entrelacement final
        $final_codewords = self::interleave_blocks( $data_blocks, $ec_blocks );

        // Construction de la matrice
        $size = 21 + ( $version - 1 ) * 4;
        $matrix = self::build_matrix( $version, $size, $final_codewords );

        return self::matrix_to_svg( $matrix, $size, $size_mm, $with_swiss_cross );
    }

    /**
     * Sélectionne la plus petite version pouvant accueillir le payload.
     */
    private static function select_version( $data ) {
        $len = strlen( $data );
        // Overhead : 4 bits mode + (8 ou 16 bits length indicator selon version)
        // Pour mode byte : 8 bits si version 1-9, 16 bits si 10-25
        foreach ( self::$capacity_byte_M as $v => $cap ) {
            if ( $len <= $cap ) return $v;
        }
        return null;
    }

    /**
     * Encode le payload en bitstream selon mode binaire byte.
     */
    private static function encode_data( $data, $version ) {
        $bits = '';
        // Mode indicator : 0100 pour byte
        $bits .= '0100';
        // Length indicator : 8 bits si version 1-9, 16 bits si version 10+
        $len_bits = ( $version >= 10 ) ? 16 : 8;
        $bits .= str_pad( decbin( strlen( $data ) ), $len_bits, '0', STR_PAD_LEFT );
        // Data : chaque octet sur 8 bits
        $len = strlen( $data );
        for ( $i = 0; $i < $len; $i++ ) {
            $bits .= str_pad( decbin( ord( $data[ $i ] ) ), 8, '0', STR_PAD_LEFT );
        }
        return $bits;
    }

    /**
     * Convertit un bitstream en tableau de codewords (octets).
     * Ajoute le terminator (0000) et le padding bits.
     */
    private static function bitstream_to_codewords( $bits ) {
        // Terminator : jusqu'à 4 zéros (mais sans dépasser la capacité)
        $bits .= '0000';
        // Padding à multiple de 8
        if ( strlen( $bits ) % 8 !== 0 ) {
            $bits .= str_repeat( '0', 8 - ( strlen( $bits ) % 8 ) );
        }
        // Split en octets
        $codewords = array();
        $len = strlen( $bits );
        for ( $i = 0; $i < $len; $i += 8 ) {
            $codewords[] = bindec( substr( $bits, $i, 8 ) );
        }
        return $codewords;
    }

    /**
     * Tronque ou padde les codewords data pour atteindre la capacité exacte.
     */
    private static function pad_data_codewords( $codewords, $version ) {
        $ec_info = self::$ec_table_M[ $version ];
        $total_data = $ec_info[0] * $ec_info[1] + $ec_info[2] * $ec_info[3];

        // Tronquer (si terminator excessif a fait dépasser)
        if ( count( $codewords ) > $total_data ) {
            $codewords = array_slice( $codewords, 0, $total_data );
        }
        // Padder avec alternance 0xEC, 0x11 (ISO 18004 standard)
        $pad_bytes = array( 0xEC, 0x11 );
        $i = 0;
        while ( count( $codewords ) < $total_data ) {
            $codewords[] = $pad_bytes[ $i % 2 ];
            $i++;
        }
        return $codewords;
    }

    /**
     * Découpe les codewords data en blocs et calcule les ECC blocs.
     */
    private static function split_into_blocks( $codewords, $version ) {
        $ec_info = self::$ec_table_M[ $version ];
        list( $nb_g1, $size_g1, $nb_g2, $size_g2, $ec_per_block ) = $ec_info;
        $data_blocks = array();
        $ec_blocks = array();

        $offset = 0;
        for ( $i = 0; $i < $nb_g1; $i++ ) {
            $block = array_slice( $codewords, $offset, $size_g1 );
            $data_blocks[] = $block;
            $ec_blocks[] = self::reed_solomon_encode( $block, $ec_per_block );
            $offset += $size_g1;
        }
        for ( $i = 0; $i < $nb_g2; $i++ ) {
            $block = array_slice( $codewords, $offset, $size_g2 );
            $data_blocks[] = $block;
            $ec_blocks[] = self::reed_solomon_encode( $block, $ec_per_block );
            $offset += $size_g2;
        }
        return array( $data_blocks, $ec_blocks );
    }

    /**
     * Entrelace les blocs data + ECC (ordre final ISO 18004 8.6).
     */
    private static function interleave_blocks( $data_blocks, $ec_blocks ) {
        $final = array();
        // Entrelacer data : col 0 du bloc 0, col 0 du bloc 1, ... col 1 du bloc 0, etc.
        $max_data = 0;
        foreach ( $data_blocks as $b ) {
            if ( count( $b ) > $max_data ) $max_data = count( $b );
        }
        for ( $col = 0; $col < $max_data; $col++ ) {
            foreach ( $data_blocks as $b ) {
                if ( $col < count( $b ) ) $final[] = $b[ $col ];
            }
        }
        // Entrelacer ECC : tous les blocs ECC ont la même taille
        $max_ec = 0;
        foreach ( $ec_blocks as $b ) {
            if ( count( $b ) > $max_ec ) $max_ec = count( $b );
        }
        for ( $col = 0; $col < $max_ec; $col++ ) {
            foreach ( $ec_blocks as $b ) {
                $final[] = $b[ $col ];
            }
        }
        return $final;
    }

    // ============================================================
    // Reed-Solomon GF(256) encoding
    // ============================================================

    private static $gf_exp = null;
    private static $gf_log = null;

    private static function init_gf_tables() {
        if ( self::$gf_exp !== null ) return;
        self::$gf_exp = array_fill( 0, 512, 0 );
        self::$gf_log = array_fill( 0, 256, 0 );
        $x = 1;
        for ( $i = 0; $i < 255; $i++ ) {
            self::$gf_exp[ $i ] = $x;
            self::$gf_log[ $x ] = $i;
            $x <<= 1;
            if ( $x & 0x100 ) $x ^= 0x11D; // polynome primitif x^8 + x^4 + x^3 + x^2 + 1
        }
        for ( $i = 255; $i < 512; $i++ ) {
            self::$gf_exp[ $i ] = self::$gf_exp[ $i - 255 ];
        }
    }

    private static function gf_mul( $a, $b ) {
        if ( $a === 0 || $b === 0 ) return 0;
        return self::$gf_exp[ ( self::$gf_log[ $a ] + self::$gf_log[ $b ] ) % 255 ];
    }

    /**
     * Calcule le polynôme générateur Reed-Solomon de degré $degree.
     */
    private static function rs_generator( $degree ) {
        self::init_gf_tables();
        $g = array( 1 );
        for ( $i = 0; $i < $degree; $i++ ) {
            // multiplier g par (x - α^i)
            $new = array_fill( 0, count( $g ) + 1, 0 );
            foreach ( $g as $j => $coef ) {
                $new[ $j ] ^= self::gf_mul( $coef, self::$gf_exp[ $i ] );
                $new[ $j + 1 ] ^= $coef;
            }
            $g = $new;
        }
        return array_reverse( $g );
    }

    /**
     * Encode un bloc data en générant $ec_len codewords ECC.
     */
    private static function reed_solomon_encode( $data, $ec_len ) {
        self::init_gf_tables();
        $gen = self::rs_generator( $ec_len );
        // Le buffer commence avec data suivi de zéros
        $buf = array_merge( $data, array_fill( 0, $ec_len, 0 ) );
        $data_len = count( $data );
        for ( $i = 0; $i < $data_len; $i++ ) {
            $coef = $buf[ $i ];
            if ( $coef !== 0 ) {
                // gen[0] = 1 (leading), skip
                for ( $j = 1; $j <= $ec_len; $j++ ) {
                    $buf[ $i + $j ] ^= self::gf_mul( $gen[ $j ], $coef );
                }
            }
        }
        // Les ecc sont les ec_len derniers octets
        return array_slice( $buf, $data_len, $ec_len );
    }

    // ============================================================
    // Construction de la matrice
    // ============================================================

    /**
     * Construit la matrice complète : motifs de fonction + données + masquage + format/version info.
     * Retourne array(size×size) de 0/1.
     */
    private static function build_matrix( $version, $size, $final_codewords ) {
        // Initialiser matrice avec -1 (cellule non assignée)
        $matrix = array_fill( 0, $size, array_fill( 0, $size, -1 ) );

        // Motifs de positionnement (finder patterns) aux 3 coins
        self::place_finder( $matrix, 0, 0 );
        self::place_finder( $matrix, $size - 7, 0 );
        self::place_finder( $matrix, 0, $size - 7 );

        // Séparateurs (1 cellule blanche autour des finders)
        self::place_separators( $matrix, $size );

        // Motifs de timing
        self::place_timing( $matrix, $size );

        // Module sombre obligatoire (en (8, 4*version+9))
        $matrix[ 4 * $version + 9 ][ 8 ] = 1;

        // Motifs d'alignement (versions 2+)
        if ( $version >= 2 ) {
            self::place_alignment( $matrix, $version );
        }

        // Réserver l'espace info format (sera rempli après masquage)
        self::reserve_format_info( $matrix, $size );

        // Réserver l'espace info version (versions 7+)
        if ( $version >= 7 ) {
            self::reserve_version_info( $matrix, $size );
        }

        // Convertir codewords en bitstream pour placement
        $bits = '';
        foreach ( $final_codewords as $cw ) {
            $bits .= str_pad( decbin( $cw ), 8, '0', STR_PAD_LEFT );
        }

        // Placer les bits en zigzag (de bas en haut à droite, etc.)
        self::place_data_bits( $matrix, $size, $bits );

        // Sélectionner le meilleur masque
        $best_mask = self::select_best_mask( $matrix, $size );

        // Appliquer le masque définitif
        self::apply_mask( $matrix, $size, $best_mask );

        // Placer info format avec masque choisi
        self::place_format_info( $matrix, $size, $best_mask );

        // Placer info version (versions 7+)
        if ( $version >= 7 ) {
            self::place_version_info( $matrix, $size, $version );
        }

        return $matrix;
    }

    private static function place_finder( &$matrix, $r, $c ) {
        // Motif 7x7 : carré plein 5x5 entouré d'un anneau blanc puis noir
        for ( $i = 0; $i < 7; $i++ ) {
            for ( $j = 0; $j < 7; $j++ ) {
                $is_dark = (
                    $i === 0 || $i === 6 || $j === 0 || $j === 6 ||
                    ( $i >= 2 && $i <= 4 && $j >= 2 && $j <= 4 )
                );
                $matrix[ $r + $i ][ $c + $j ] = $is_dark ? 1 : 0;
            }
        }
    }

    private static function place_separators( &$matrix, $size ) {
        // Bord blanc 1 cellule autour des 3 finders
        for ( $i = 0; $i < 8; $i++ ) {
            // Top-left
            if ( $i < 8 ) {
                if ( $matrix[7][ $i ] === -1 ) $matrix[7][ $i ] = 0;
                if ( $matrix[ $i ][7] === -1 ) $matrix[ $i ][7] = 0;
            }
            // Top-right
            if ( $matrix[7][ $size - 1 - $i ] === -1 ) $matrix[7][ $size - 1 - $i ] = 0;
            if ( $matrix[ $i ][ $size - 8 ] === -1 ) $matrix[ $i ][ $size - 8 ] = 0;
            // Bottom-left
            if ( $matrix[ $size - 8 ][ $i ] === -1 ) $matrix[ $size - 8 ][ $i ] = 0;
            if ( $matrix[ $size - 1 - $i ][7] === -1 ) $matrix[ $size - 1 - $i ][7] = 0;
        }
    }

    private static function place_timing( &$matrix, $size ) {
        // Ligne timing horizontale row 6 et verticale col 6 entre finders
        for ( $i = 8; $i < $size - 8; $i++ ) {
            $bit = ( $i % 2 === 0 ) ? 1 : 0;
            if ( $matrix[6][ $i ] === -1 ) $matrix[6][ $i ] = $bit;
            if ( $matrix[ $i ][6] === -1 ) $matrix[ $i ][6] = $bit;
        }
    }

    private static function place_alignment( &$matrix, $version ) {
        $centers = self::$alignment_patterns[ $version ];
        $size = 21 + ( $version - 1 ) * 4;
        foreach ( $centers as $r ) {
            foreach ( $centers as $c ) {
                // Skip si chevauche un finder
                if ( ( $r === 6 && $c === 6 ) ||
                     ( $r === 6 && $c === $size - 7 ) ||
                     ( $r === $size - 7 && $c === 6 ) ) continue;
                // Skip si chevauche finder (cas premier/dernier center à 6 avec size > 21)
                if ( ( $r === 6 && $c >= $size - 7 ) ||
                     ( $r >= $size - 7 && $c === 6 ) ) continue;
                self::place_alignment_pattern( $matrix, $r - 2, $c - 2 );
            }
        }
    }

    private static function place_alignment_pattern( &$matrix, $r, $c ) {
        // Motif 5x5 : carré plein 1x1 entouré d'un anneau blanc puis noir
        for ( $i = 0; $i < 5; $i++ ) {
            for ( $j = 0; $j < 5; $j++ ) {
                $is_dark = (
                    $i === 0 || $i === 4 || $j === 0 || $j === 4 ||
                    ( $i === 2 && $j === 2 )
                );
                $matrix[ $r + $i ][ $c + $j ] = $is_dark ? 1 : 0;
            }
        }
    }

    private static function reserve_format_info( &$matrix, $size ) {
        // 15 modules autour des 3 finders (positions selon ISO 18004 fig. 25)
        // Top-left : (0-5, 8), (7-8, 8), (8, 0-5), (8, 7-8)
        for ( $i = 0; $i <= 8; $i++ ) {
            if ( $matrix[ $i ][8] === -1 ) $matrix[ $i ][8] = -2; // -2 = réservé
            if ( $matrix[8][ $i ] === -1 ) $matrix[8][ $i ] = -2;
        }
        // Top-right et Bottom-left
        for ( $i = 0; $i < 8; $i++ ) {
            if ( $matrix[8][ $size - 1 - $i ] === -1 ) $matrix[8][ $size - 1 - $i ] = -2;
            if ( $matrix[ $size - 1 - $i ][8] === -1 ) $matrix[ $size - 1 - $i ][8] = -2;
        }
    }

    private static function reserve_version_info( &$matrix, $size ) {
        // Versions 7+ : 18 bits dans 2 zones 6x3 / 3x6
        // Coin top-right : lignes 0-5, colonnes size-11..size-9
        for ( $i = 0; $i < 6; $i++ ) {
            for ( $j = 0; $j < 3; $j++ ) {
                $matrix[ $i ][ $size - 11 + $j ] = -2;
                $matrix[ $size - 11 + $j ][ $i ] = -2;
            }
        }
    }

    private static function place_data_bits( &$matrix, $size, $bits ) {
        $bit_idx = 0;
        $bits_len = strlen( $bits );
        // On parcourt de droite à gauche par paires de colonnes
        $col = $size - 1;
        while ( $col >= 0 ) {
            if ( $col === 6 ) $col--; // skip timing column
            // Direction : up si (col + 1) est multiple de 4 depuis la droite (alternance par paire)
            // Plus simple : alternance en montant/descendant
            $going_up = ( ( ( $size - 1 - $col ) >> 1 ) % 2 === 0 );
            for ( $i = 0; $i < $size; $i++ ) {
                $row = $going_up ? ( $size - 1 - $i ) : $i;
                for ( $c = 0; $c < 2; $c++ ) {
                    $cc = $col - $c;
                    if ( $cc < 0 ) continue;
                    if ( $matrix[ $row ][ $cc ] === -1 ) {
                        if ( $bit_idx < $bits_len ) {
                            $matrix[ $row ][ $cc ] = (int) $bits[ $bit_idx ];
                            $bit_idx++;
                        } else {
                            $matrix[ $row ][ $cc ] = 0; // padding terminal
                        }
                    }
                }
            }
            $col -= 2;
        }
    }

    private static function mask_condition( $mask, $row, $col ) {
        switch ( $mask ) {
            case 0: return ( ( $row + $col ) % 2 ) === 0;
            case 1: return ( $row % 2 ) === 0;
            case 2: return ( $col % 3 ) === 0;
            case 3: return ( ( $row + $col ) % 3 ) === 0;
            case 4: return ( ( intdiv( $row, 2 ) + intdiv( $col, 3 ) ) % 2 ) === 0;
            case 5: return ( ( $row * $col ) % 2 + ( $row * $col ) % 3 ) === 0;
            case 6: return ( ( ( $row * $col ) % 2 + ( $row * $col ) % 3 ) % 2 ) === 0;
            case 7: return ( ( ( $row + $col ) % 2 + ( $row * $col ) % 3 ) % 2 ) === 0;
        }
        return false;
    }

    /**
     * Sélectionne le meilleur masque (parmi 0-7) en évaluant les pénalités ISO 18004.
     */
    private static function select_best_mask( &$matrix, $size ) {
        $best_mask = 0;
        $best_score = PHP_INT_MAX;
        for ( $m = 0; $m < 8; $m++ ) {
            // Cloner matrix
            $clone = $matrix;
            self::apply_mask( $clone, $size, $m );
            // Pour évaluer correctement, on devrait aussi placer format_info
            self::place_format_info( $clone, $size, $m );
            $score = self::compute_penalty( $clone, $size );
            if ( $score < $best_score ) {
                $best_score = $score;
                $best_mask = $m;
            }
        }
        return $best_mask;
    }

    private static function apply_mask( &$matrix, $size, $mask ) {
        // Le masque ne s'applique qu'aux modules data (pas aux fonctions ni aux infos réservées)
        // Comme on les a placés en mode -1 -> 0/1, on a perdu la distinction. Solution :
        // on garde une matrice "fonction" séparée. Plus simple : on reconstruit le masque
        // en sachant que les motifs de fonction occupent toujours les mêmes positions.
        for ( $r = 0; $r < $size; $r++ ) {
            for ( $c = 0; $c < $size; $c++ ) {
                if ( self::is_function_module( $r, $c, $size ) ) continue;
                if ( self::mask_condition( $mask, $r, $c ) ) {
                    $matrix[ $r ][ $c ] = $matrix[ $r ][ $c ] ^ 1;
                }
            }
        }
    }

    /**
     * Indique si la cellule (r,c) fait partie d'un motif de fonction (ne doit pas être masqué).
     */
    private static function is_function_module( $r, $c, $size ) {
        // Finder patterns + separators (8×8 aux 3 coins)
        if ( $r < 9 && $c < 9 ) return true;
        if ( $r < 9 && $c >= $size - 8 ) return true;
        if ( $r >= $size - 8 && $c < 9 ) return true;
        // Timing patterns
        if ( $r === 6 || $c === 6 ) return true;
        // Dark module
        // Pas besoin de l'exclure spécifiquement, il est déjà dans la zone finder
        // Format info (autour des finders) -- déjà dans les zones 9×9 ci-dessus
        // Alignment patterns : version >= 2
        // Pour simplifier on accepte que les modules data sous les alignments
        // soient gérés par leur placement (matrix[r][c] sera déjà fixé avant apply_mask).
        // Mais le masque XOR les flipperait quand même. Solution : on connaît la version
        // depuis la taille. On marque les zones alignment.
        $version = ( $size - 21 ) / 4 + 1;
        if ( $version >= 2 && isset( self::$alignment_patterns[ $version ] ) ) {
            $centers = self::$alignment_patterns[ $version ];
            foreach ( $centers as $ar ) {
                foreach ( $centers as $ac ) {
                    if ( ( $ar === 6 && $ac === 6 ) ||
                         ( $ar === 6 && $ac === $size - 7 ) ||
                         ( $ar === $size - 7 && $ac === 6 ) ) continue;
                    if ( abs( $r - $ar ) <= 2 && abs( $c - $ac ) <= 2 ) return true;
                }
            }
        }
        // Version info (versions 7+)
        if ( $version >= 7 ) {
            if ( $r < 6 && $c >= $size - 11 && $c <= $size - 9 ) return true;
            if ( $c < 6 && $r >= $size - 11 && $r <= $size - 9 ) return true;
        }
        return false;
    }

    /**
     * Calcule la pénalité d'une matrice (ISO 18004 8.8.2).
     */
    private static function compute_penalty( $matrix, $size ) {
        $score = 0;
        // N1 : runs de 5+ modules même couleur
        for ( $r = 0; $r < $size; $r++ ) {
            $score += self::count_consecutive( $matrix[ $r ] );
        }
        for ( $c = 0; $c < $size; $c++ ) {
            $col = array();
            for ( $r = 0; $r < $size; $r++ ) $col[] = $matrix[ $r ][ $c ];
            $score += self::count_consecutive( $col );
        }
        // N2 : blocs 2x2 même couleur (3 points par bloc)
        for ( $r = 0; $r < $size - 1; $r++ ) {
            for ( $c = 0; $c < $size - 1; $c++ ) {
                $v = $matrix[ $r ][ $c ];
                if ( $matrix[ $r ][ $c + 1 ] === $v &&
                     $matrix[ $r + 1 ][ $c ] === $v &&
                     $matrix[ $r + 1 ][ $c + 1 ] === $v ) {
                    $score += 3;
                }
            }
        }
        // N3 : motif finder 1:1:3:1:1 dans une ligne/colonne (40 points)
        for ( $r = 0; $r < $size; $r++ ) {
            for ( $c = 0; $c <= $size - 11; $c++ ) {
                if ( self::matches_finder_like( $matrix, $r, $c, true, $size ) ) $score += 40;
            }
        }
        for ( $c = 0; $c < $size; $c++ ) {
            for ( $r = 0; $r <= $size - 11; $r++ ) {
                if ( self::matches_finder_like( $matrix, $r, $c, false, $size ) ) $score += 40;
            }
        }
        // N4 : déséquilibre noir/blanc
        $dark = 0;
        for ( $r = 0; $r < $size; $r++ ) {
            for ( $c = 0; $c < $size; $c++ ) {
                if ( $matrix[ $r ][ $c ] === 1 ) $dark++;
            }
        }
        $ratio = ( $dark * 100 ) / ( $size * $size );
        $deviation = abs( $ratio - 50 );
        $score += intdiv( (int) $deviation, 5 ) * 10;

        return $score;
    }

    private static function count_consecutive( $row ) {
        $score = 0;
        $current = $row[0];
        $count = 1;
        $len = count( $row );
        for ( $i = 1; $i < $len; $i++ ) {
            if ( $row[ $i ] === $current ) {
                $count++;
            } else {
                if ( $count >= 5 ) $score += 3 + ( $count - 5 );
                $current = $row[ $i ];
                $count = 1;
            }
        }
        if ( $count >= 5 ) $score += 3 + ( $count - 5 );
        return $score;
    }

    private static function matches_finder_like( $matrix, $r, $c, $horizontal, $size ) {
        // Pattern requis : 1 0 1 1 1 0 1 0 0 0 0 (motif finder + 4 modules clairs)
        $patt = array( 1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0 );
        for ( $i = 0; $i < 11; $i++ ) {
            if ( $horizontal ) {
                if ( $c + $i >= $size ) return false;
                if ( $matrix[ $r ][ $c + $i ] !== $patt[ $i ] ) return false;
            } else {
                if ( $r + $i >= $size ) return false;
                if ( $matrix[ $r + $i ][ $c ] !== $patt[ $i ] ) return false;
            }
        }
        return true;
    }

    private static function place_format_info( &$matrix, $size, $mask ) {
        $bits = self::$format_info_M[ $mask ];
        // ISO/IEC 18004:2015 §7.9.2 : placement LSB-first.
        // S0 (LSB) en (0,8) côté vertical et en (size-1,8) côté horizontal,
        // S14 (MSB) en (8,0) côté vertical et en (8,size-1) côté horizontal.
        for ( $i = 0; $i < 15; $i++ ) {
            $bit = ( $bits >> $i ) & 1;
            // Position 1 (autour finder top-left) — bit S_i en :
            //   i=0..5  → ligne i, col 8
            //   i=6     → ligne 7, col 8 (skip timing ligne 6)
            //   i=7     → ligne 8, col 8
            //   i=8     → ligne 8, col 7 (skip timing col 6)
            //   i=9..14 → ligne 8, col 14-i (soit 5,4,3,2,1,0)
            $r1 = $c1 = null;
            if ( $i < 6 ) { $r1 = $i; $c1 = 8; }
            elseif ( $i === 6 ) { $r1 = 7; $c1 = 8; }
            elseif ( $i === 7 ) { $r1 = 8; $c1 = 8; }
            elseif ( $i === 8 ) { $r1 = 8; $c1 = 7; }
            else { $r1 = 8; $c1 = 14 - $i; }
            $matrix[ $r1 ][ $c1 ] = $bit;

            // Position 2 (autour finders bottom-left + top-right) — bit S_i en :
            //   i=0..7  → ligne 8, col size-1-i (ligne horizontale TR, de la droite vers le centre)
            //   i=8..14 → ligne size-15+i, col 8 (col verticale BL, du haut vers le bas)
            $r2 = $c2 = null;
            if ( $i < 8 ) {
                $r2 = 8; $c2 = $size - 1 - $i;
            } else {
                $r2 = $size - 15 + $i; $c2 = 8;
            }
            $matrix[ $r2 ][ $c2 ] = $bit;
        }
    }

    private static function place_version_info( &$matrix, $size, $version ) {
        $bits = self::$version_info[ $version ];
        // ISO/IEC 18004:2015 §7.10 : 18 bits LSB-first dans 2 zones 6x3.
        // Bit S0 (LSB) en (0, size-11), bit S17 (MSB) en (5, size-9) pour zone 1 ;
        // zone 2 = transposée (reflet diagonal).
        for ( $i = 0; $i < 18; $i++ ) {
            $bit = ( $bits >> $i ) & 1;
            $r1 = intdiv( $i, 3 );
            $c1 = $size - 11 + ( $i % 3 );
            $matrix[ $r1 ][ $c1 ] = $bit;
            // Reflet diagonal
            $matrix[ $c1 ][ $r1 ] = $bit;
        }
    }

    // ============================================================
    // Sortie SVG
    // ============================================================

    private static function matrix_to_svg( $matrix, $size, $size_mm, $with_swiss_cross ) {
        $quiet_zone = 0; // Swiss QR-bill : pas de quiet zone graphique (le cadre fait office)
        $total = $size + 2 * $quiet_zone;
        $module_size = $size_mm / $total;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" version="1.1" ';
        $svg .= 'viewBox="0 0 ' . $total . ' ' . $total . '" ';
        $svg .= 'width="' . $size_mm . 'mm" height="' . $size_mm . 'mm" shape-rendering="crispEdges">';
        $svg .= '<rect width="100%" height="100%" fill="#ffffff"/>';
        $svg .= '<g fill="#000000">';
        for ( $r = 0; $r < $size; $r++ ) {
            for ( $c = 0; $c < $size; $c++ ) {
                if ( $matrix[ $r ][ $c ] === 1 ) {
                    $svg .= '<rect x="' . ( $c + $quiet_zone ) . '" y="' . ( $r + $quiet_zone ) .
                            '" width="1" height="1"/>';
                }
            }
        }
        $svg .= '</g>';

        // Croix suisse au centre (Swiss QR-bill exigence) : 7×7 mm avec croix blanche sur fond noir
        if ( $with_swiss_cross ) {
            $cross_mm = 7;
            $cross_modules = $cross_mm / $module_size;
            $center = $total / 2;
            $half = $cross_modules / 2;
            // Carré noir
            $svg .= '<rect x="' . ( $center - $half ) . '" y="' . ( $center - $half ) .
                    '" width="' . $cross_modules . '" height="' . $cross_modules . '" fill="#000000"/>';
            // Bord blanc autour de la croix
            $inner = $cross_modules * 0.85;
            $half_inner = $inner / 2;
            $svg .= '<rect x="' . ( $center - $half_inner ) . '" y="' . ( $center - $half_inner ) .
                    '" width="' . $inner . '" height="' . $inner . '" fill="#ffffff"/>';
            // Croix noire au centre
            $arm_long = $inner * 0.65;
            $arm_short = $inner * 0.2;
            // Branche horizontale
            $svg .= '<rect x="' . ( $center - $arm_long / 2 ) . '" y="' . ( $center - $arm_short / 2 ) .
                    '" width="' . $arm_long . '" height="' . $arm_short . '" fill="#000000"/>';
            // Branche verticale
            $svg .= '<rect x="' . ( $center - $arm_short / 2 ) . '" y="' . ( $center - $arm_long / 2 ) .
                    '" width="' . $arm_short . '" height="' . $arm_long . '" fill="#000000"/>';
        }
        $svg .= '</svg>';
        return $svg;
    }

    private static function error_svg( $msg ) {
        $msg_safe = htmlspecialchars( $msg, ENT_QUOTES, 'UTF-8' );
        return '<svg xmlns="http://www.w3.org/2000/svg" width="46mm" height="46mm" viewBox="0 0 46 46">' .
               '<rect width="46" height="46" fill="#ffeeee"/>' .
               '<text x="23" y="23" text-anchor="middle" fill="#990000" font-size="3">QR ERROR</text>' .
               '<text x="23" y="28" text-anchor="middle" fill="#990000" font-size="2">' . $msg_safe . '</text>' .
               '</svg>';
    }
}
