<?php
/**
 * Classe Gerance_CAMT053_Parser.
 *
 * Parser CAMT 053 (ISO 20022) pour relevés bancaires suisses.
 * Lit le XML, extrait les écritures (entries), filtre les crédits (virements reçus),
 * et extrait la référence QRR de chaque virement quand elle est présente.
 *
 * Standard : ISO 20022 camt.053.001.04 (et compat .02 .06 .08)
 * Implémentation guide : SIX "Swiss Implementation Guidelines camt.053"
 *
 * Le namespace officiel est de la forme :
 *   urn:iso:std:iso:20022:tech:xsd:camt.053.001.0X
 *
 * Champs extraits par écriture :
 *   - date_valeur (ValDt/Dt) ou date d'écriture (BookgDt/Dt)
 *   - montant (Amt)
 *   - devise (Amt @Ccy)
 *   - sens (CdtDbtInd : CRDT = crédit, DBIT = débit)
 *   - référence QRR (RmtInf/Strd/CdtrRefInf/Ref) si présente
 *   - référence non structurée (RmtInf/Ustrd) sinon
 *   - nom du débiteur (RltdPties/Dbtr/Nm)
 *   - IBAN débiteur (DbtrAcct/Id/IBAN)
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_CAMT053_Parser {

    /**
     * Parse un fichier XML CAMT 053.
     *
     * @param string $xml_content Contenu XML brut
     * @return array {
     *   meta: { iban_compte, devise_compte, periode_debut, periode_fin, nb_entries },
     *   entries: array<{
     *     date_valeur: string YYYY-MM-DD,
     *     date_booking: string YYYY-MM-DD,
     *     montant: float,
     *     devise: string,
     *     sens: string ('CRDT' ou 'DBIT'),
     *     reference_qrr: string|null,
     *     reference_ustrd: string|null,
     *     debiteur_nom: string|null,
     *     debiteur_iban: string|null,
     *     additional_info: string|null,
     *   }>,
     *   errors: array<string>,
     * }
     */
    public static function parse( $xml_content ) {
        $errors = array();
        $meta = array(
            'iban_compte'    => null,
            'devise_compte'  => null,
            'periode_debut'  => null,
            'periode_fin'    => null,
            'nb_entries'     => 0,
        );
        $entries = array();

        // Charger XML en désactivant warnings
        $prev_use_internal = libxml_use_internal_errors( true );
        try {
            $xml = simplexml_load_string( $xml_content );
            if ( $xml === false ) {
                foreach ( libxml_get_errors() as $err ) {
                    $errors[] = 'XML invalide : ' . trim( $err->message );
                }
                libxml_clear_errors();
                return array( 'meta' => $meta, 'entries' => array(), 'errors' => $errors );
            }
            libxml_clear_errors();

            // Récupérer le namespace du document (souvent urn:iso:std:iso:20022:tech:xsd:camt.053.001.0X)
            $namespaces = $xml->getNamespaces( true );
            $ns = '';
            foreach ( $namespaces as $prefix => $uri ) {
                if ( strpos( $uri, 'camt.053' ) !== false ) {
                    $ns = $uri;
                    break;
                }
            }
            // Fallback : prendre le 1er namespace par défaut
            if ( ! $ns && isset( $namespaces[''] ) ) {
                $ns = $namespaces[''];
            }
            // Note : SimpleXMLElement::xpath() exige que le namespace soit enregistré
            // sur l'élément racine ET sur chaque sous-élément avant xpath().
            // On utilise donc une closure helper.
            $register_and_xpath = function( $element, $path ) use ( $ns ) {
                if ( $ns ) {
                    $element->registerXPathNamespace( 'c', $ns );
                }
                return $element->xpath( $path ) ?: array();
            };
            $xpath_prefix = $ns ? 'c:' : '';

            // Naviguer : Document -> BkToCstmrStmt -> Stmt -> Ntry[]
            $statements = $register_and_xpath( $xml, "//{$xpath_prefix}Stmt" );
            if ( empty( $statements ) ) {
                $errors[] = 'Aucun relevé (<Stmt>) trouvé dans le fichier CAMT 053.';
                return array( 'meta' => $meta, 'entries' => array(), 'errors' => $errors );
            }

            // Méta du 1er Stmt
            $stmt = $statements[0];
            // IBAN du compte
            $iban_nodes = $register_and_xpath( $stmt, ".//{$xpath_prefix}Acct/{$xpath_prefix}Id/{$xpath_prefix}IBAN" );
            if ( ! empty( $iban_nodes ) ) {
                $meta['iban_compte'] = (string) $iban_nodes[0];
            }
            $ccy_nodes = $register_and_xpath( $stmt, ".//{$xpath_prefix}Acct/{$xpath_prefix}Ccy" );
            if ( ! empty( $ccy_nodes ) ) {
                $meta['devise_compte'] = (string) $ccy_nodes[0];
            }
            $from_nodes = $register_and_xpath( $stmt, ".//{$xpath_prefix}FrToDt/{$xpath_prefix}FrDtTm" );
            $to_nodes = $register_and_xpath( $stmt, ".//{$xpath_prefix}FrToDt/{$xpath_prefix}ToDtTm" );
            if ( ! empty( $from_nodes ) ) $meta['periode_debut'] = substr( (string) $from_nodes[0], 0, 10 );
            if ( ! empty( $to_nodes ) )   $meta['periode_fin']   = substr( (string) $to_nodes[0], 0, 10 );

            // Écritures (Ntry)
            $ntry_nodes = $register_and_xpath( $stmt, ".//{$xpath_prefix}Ntry" );
            foreach ( $ntry_nodes as $ntry ) {
                $entries[] = self::parse_entry( $ntry, $xpath_prefix, $ns );
            }

            $meta['nb_entries'] = count( $entries );
        } catch ( Exception $e ) {
            $errors[] = 'Exception : ' . $e->getMessage();
        }
        libxml_use_internal_errors( $prev_use_internal );

        return array( 'meta' => $meta, 'entries' => $entries, 'errors' => $errors );
    }

    /**
     * Parse une entrée <Ntry> et ses sous-éléments <NtryDtls><TxDtls>.
     */
    private static function parse_entry( $ntry, $px, $ns = '' ) {
        // Enregistrer le namespace sur cet élément aussi
        if ( $ns ) $ntry->registerXPathNamespace( 'c', $ns );

        $row = array(
            'date_valeur'      => null,
            'date_booking'     => null,
            'montant'          => 0,
            'devise'           => null,
            'sens'             => null,
            'reference_qrr'    => null,
            'reference_ustrd'  => null,
            'debiteur_nom'     => null,
            'debiteur_iban'    => null,
            'additional_info'  => null,
        );

        $xpath = function( $path ) use ( $ntry, $ns ) {
            return $ntry->xpath( $path ) ?: array();
        };

        // Date de valeur (Val Dt) et d'écriture (Bookg Dt)
        $val_nodes = $xpath( "./{$px}ValDt/{$px}Dt" );
        if ( ! empty( $val_nodes ) ) $row['date_valeur'] = (string) $val_nodes[0];
        $bk_nodes = $xpath( "./{$px}BookgDt/{$px}Dt" );
        if ( ! empty( $bk_nodes ) )  $row['date_booking'] = (string) $bk_nodes[0];

        // Montant et devise
        $amt_nodes = $xpath( "./{$px}Amt" );
        if ( ! empty( $amt_nodes ) ) {
            $row['montant'] = (float) (string) $amt_nodes[0];
            $attrs = $amt_nodes[0]->attributes();
            if ( isset( $attrs['Ccy'] ) ) $row['devise'] = (string) $attrs['Ccy'];
        }

        // Sens : CRDT ou DBIT
        $cdt_nodes = $xpath( "./{$px}CdtDbtInd" );
        if ( ! empty( $cdt_nodes ) ) $row['sens'] = (string) $cdt_nodes[0];

        // Détails transaction (NtryDtls/TxDtls)
        $txdtls = $xpath( ".//{$px}NtryDtls/{$px}TxDtls" );
        if ( ! empty( $txdtls ) ) {
            $tx = $txdtls[0];
            if ( $ns ) $tx->registerXPathNamespace( 'c', $ns );

            // Référence structurée QRR
            $qrr_nodes = $tx->xpath( ".//{$px}RmtInf/{$px}Strd/{$px}CdtrRefInf/{$px}Ref" );
            if ( ! empty( $qrr_nodes ) ) {
                $row['reference_qrr'] = preg_replace( '/\s+/', '', (string) $qrr_nodes[0] );
            }

            // Référence non structurée (libre)
            $ustrd_nodes = $tx->xpath( ".//{$px}RmtInf/{$px}Ustrd" );
            if ( ! empty( $ustrd_nodes ) ) {
                $msgs = array();
                foreach ( $ustrd_nodes as $u ) $msgs[] = (string) $u;
                $row['reference_ustrd'] = implode( ' | ', $msgs );
            }

            // Débiteur (RltdPties/Dbtr)
            $dbtr_nm = $tx->xpath( ".//{$px}RltdPties/{$px}Dbtr/{$px}Nm" );
            if ( ! empty( $dbtr_nm ) ) $row['debiteur_nom'] = (string) $dbtr_nm[0];
            // Variante : Dbtr/Pty/Nm (CAMT v8+)
            if ( ! $row['debiteur_nom'] ) {
                $dbtr_nm2 = $tx->xpath( ".//{$px}RltdPties/{$px}Dbtr/{$px}Pty/{$px}Nm" );
                if ( ! empty( $dbtr_nm2 ) ) $row['debiteur_nom'] = (string) $dbtr_nm2[0];
            }

            // IBAN débiteur
            $dbtr_iban = $tx->xpath( ".//{$px}RltdPties/{$px}DbtrAcct/{$px}Id/{$px}IBAN" );
            if ( ! empty( $dbtr_iban ) ) $row['debiteur_iban'] = (string) $dbtr_iban[0];

            // Infos additionnelles
            $addl = $tx->xpath( ".//{$px}AddtlTxInf" );
            if ( ! empty( $addl ) ) $row['additional_info'] = (string) $addl[0];
        }

        // Fallback dates
        if ( ! $row['date_valeur'] && $row['date_booking'] ) $row['date_valeur'] = $row['date_booking'];
        if ( ! $row['date_booking'] && $row['date_valeur'] ) $row['date_booking'] = $row['date_valeur'];

        return $row;
    }

    /**
     * Pour chaque entry de type CRDT, essaie de matcher la référence QRR avec
     * un bail connu en construisant la référence QRR théorique pour chaque
     * bail × mois et en comparant.
     *
     * @param array $entries Sortie de parse()['entries']
     * @return array Chaque entry enrichie d'un champ 'match' contenant :
     *   - bail_id (int|null)
     *   - bail_label (string)
     *   - mois_concerne (string YYYY-MM)
     *   - regul_decompte_id (int|null) si match via préfixe régul
     *   - confiance ('haute', 'moyenne', 'basse', 'aucune')
     *   - encaissement_existant_id (int|null) si déjà importé
     *   - decompte_propose (array { loyer, acompte, autres }) ventilation suggérée
     */
    public static function match_entries( $entries ) {
        // Charger tous les baux pour matcher
        global $wpdb;
        $tba = Gerance_DB::table( 'baux' );
        $tb  = Gerance_DB::table( 'biens' );
        $tp  = Gerance_DB::table( 'personnes' );
        $sql = "SELECT ba.*,
                       b.designation AS bien_designation, b.n_interne AS bien_n_interne,
                       p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $tba ba
                  LEFT JOIN $tb b ON b.id = ba.bien_id
                  LEFT JOIN $tp p ON p.id = ba.personne_id
                 WHERE " . Gerance_Tenant::cond( 'ba' );
        $baux = $wpdb->get_results( $sql, ARRAY_A );

        $te = Gerance_DB::table( 'encaissements' );

        $out = array();
        foreach ( $entries as $entry ) {
            $match = array(
                'bail_id'                  => null,
                'bail_label'               => null,
                'mois_concerne'            => null,
                'regul_decompte_id'        => null,
                'confiance'                => 'aucune',
                'encaissement_existant_id' => null,
                'decompte_propose'         => array( 'loyer' => 0, 'acompte' => 0, 'autres' => 0 ),
                'raison'                   => null,
            );

            // Ignorer les débits
            if ( $entry['sens'] !== 'CRDT' ) {
                $match['raison'] = 'Débit ignoré';
                $entry['match'] = $match;
                $out[] = $entry;
                continue;
            }

            // Vérifier si encaissement existe déjà
            if ( ! empty( $entry['reference_qrr'] ) ) {
                $existing = $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM $te WHERE reference_bancaire = %s" . Gerance_Tenant::clause() . " LIMIT 1",
                    $entry['reference_qrr']
                ) );
                if ( $existing ) {
                    $match['encaissement_existant_id'] = (int) $existing;
                    $match['raison'] = 'Déjà importé';
                    $entry['match'] = $match;
                    $out[] = $entry;
                    continue;
                }
            }

            // Match par référence QRR
            if ( ! empty( $entry['reference_qrr'] ) ) {
                $matched = self::find_bail_for_qrr( $entry['reference_qrr'], $baux );
                if ( $matched ) {
                    $match['bail_id']           = (int) $matched['bail']['id'];
                    $match['bail_label']        = self::bail_label( $matched['bail'] );
                    $match['mois_concerne']     = $matched['mois'];
                    $match['regul_decompte_id'] = $matched['decompte_id'];
                    $match['confiance']         = 'haute';
                    $match['raison']            = 'Match QRR exact';
                    // Proposer ventilation : si régul, tout en montant_autres (régul)
                    // sinon loyer + acompte selon le bail
                    if ( $match['regul_decompte_id'] ) {
                        $match['decompte_propose']['autres']  = (float) $entry['montant'];
                    } else {
                        $bail = $matched['bail'];
                        $loyer = (float) $bail['loyer_mensuel_net'];
                        $acompte = (float) $bail['acompte_mensuel_charges'];
                        $total = $loyer + $acompte;
                        $recu = (float) $entry['montant'];
                        if ( abs( $recu - $total ) < 0.5 ) {
                            // Match exact loyer + acompte
                            $match['decompte_propose']['loyer']   = $loyer;
                            $match['decompte_propose']['acompte'] = $acompte;
                        } elseif ( abs( $recu - $loyer ) < 0.5 ) {
                            // Loyer seul
                            $match['decompte_propose']['loyer']   = $recu;
                        } else {
                            // Montant inattendu : tout en loyer par défaut
                            $match['decompte_propose']['loyer']   = $recu;
                            $match['confiance']                   = 'moyenne';
                            $match['raison']                      .= ' (montant ≠ attendu)';
                        }
                    }
                    $entry['match'] = $match;
                    $out[] = $entry;
                    continue;
                }
            }

            // Match par nom débiteur (fallback)
            if ( ! empty( $entry['debiteur_nom'] ) ) {
                $matched = self::find_bail_by_name( $entry['debiteur_nom'], $baux );
                if ( $matched ) {
                    $match['bail_id']    = (int) $matched['id'];
                    $match['bail_label'] = self::bail_label( $matched );
                    $match['confiance']  = 'basse';
                    $match['raison']     = 'Match nom débiteur (référence QRR absente)';
                    // Ventilation par défaut sur loyer
                    $loyer = (float) $matched['loyer_mensuel_net'];
                    $acompte = (float) $matched['acompte_mensuel_charges'];
                    $total = $loyer + $acompte;
                    $recu = (float) $entry['montant'];
                    if ( abs( $recu - $total ) < 0.5 ) {
                        $match['decompte_propose']['loyer']   = $loyer;
                        $match['decompte_propose']['acompte'] = $acompte;
                    } else {
                        $match['decompte_propose']['loyer']   = $recu;
                    }
                    $entry['match'] = $match;
                    $out[] = $entry;
                    continue;
                }
            }

            $match['raison'] = 'Aucune correspondance trouvée';
            $entry['match'] = $match;
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * Essaie de retrouver le bail correspondant à une référence QRR.
     *
     * Format des QRR émises par gerance (cf. Gerance_QR_Bill::build_qrr_reference) :
     *   - Loyer normal : (bail_id × 10⁰ comme prefixe < 10000) + YYYYMM + bail_id + seq + check
     *     → en réalité notre code : YYYYMM(6) + bail_id(8) + sequence(12) + check(1)
     *   - Loyer + régularisation : (20000 + decompte_id) + YYYYMM + bail_id + check
     *     → ici : (20000+decompte_id)(?) + YYYYMM(6) + bail_id(8) + sequence(12) + check(1)
     *
     * NOTE : la fonction build_qrr_reference crée :
     *   mois(6) + bail_id_padded(8) + seq_padded(12) + check(1) = 27 chars
     * Pour les régulations, le 1er paramètre devient (20000 + decompte_id)
     * MAIS il occupe la place du "bail_id" dans la signature.
     *
     * Stratégie de match :
     * 1. Extraire mois (positions 0-5) = YYYYMM
     * 2. Extraire bail_id_padded (positions 6-13)
     * 3. Si bail_id_padded < 10000 → loyer normal
     * 4. Si bail_id_padded >= 20000 → régularisation (decompte_id = bail_id_padded - 20000)
     *    et le vrai bail_id est dans 'sequence' (positions 14-25)
     */
    private static function find_bail_for_qrr( $qrr, $baux ) {
        $qrr = preg_replace( '/\s+/', '', $qrr );
        if ( strlen( $qrr ) !== 27 ) return null;

        $mois_part   = substr( $qrr, 0, 6 );   // YYYYMM
        $field2_part = (int) substr( $qrr, 6, 8 );  // bail_id OU 20000+decompte_id
        $field3_part = (int) substr( $qrr, 14, 12 ); // sequence OU bail_id

        if ( ! preg_match( '/^\d{4}(0[1-9]|1[0-2])$/', $mois_part ) ) return null;
        $mois_yyyy_mm = substr( $mois_part, 0, 4 ) . '-' . substr( $mois_part, 4, 2 );

        // Identifier le bail
        $bail_id     = null;
        $decompte_id = null;
        if ( $field2_part >= 20000 && $field2_part < 30000 ) {
            // Régularisation
            $decompte_id = $field2_part - 20000;
            $bail_id     = $field3_part;
        } elseif ( $field2_part >= 10000 && $field2_part < 20000 ) {
            // Décompte standalone (avec QR bill, cf. render_decompte_bail_html)
            $decompte_id = $field2_part - 10000;
            $bail_id     = $field3_part;
        } else {
            // Loyer normal : bail_id direct
            $bail_id = $field2_part;
        }

        if ( ! $bail_id ) return null;

        // Trouver le bail dans la liste
        foreach ( $baux as $b ) {
            if ( (int) $b['id'] === (int) $bail_id ) {
                return array( 'bail' => $b, 'mois' => $mois_yyyy_mm, 'decompte_id' => $decompte_id );
            }
        }
        return null;
    }

    /**
     * Recherche fallback : tente de matcher le nom du débiteur avec les baux connus.
     * Compare le nom du débiteur (e-banking) avec nom/prénom du locataire (insensible casse).
     */
    private static function find_bail_by_name( $nom_debiteur, $baux ) {
        $nom_debiteur = mb_strtolower( trim( $nom_debiteur ) );
        if ( strlen( $nom_debiteur ) < 3 ) return null;

        foreach ( $baux as $b ) {
            if ( $b['statut'] !== 'actif' ) continue;
            $nom_bail = mb_strtolower( trim( ( $b['personne_prenom'] ?? '' ) . ' ' . ( $b['personne_nom'] ?? '' ) ) );
            $nom_bail_alt = mb_strtolower( trim( ( $b['personne_nom'] ?? '' ) . ' ' . ( $b['personne_prenom'] ?? '' ) ) );
            $nom_court = mb_strtolower( trim( $b['personne_nom'] ?? '' ) );

            if ( $nom_bail && strlen( $nom_bail ) >= 3 ) {
                if ( strpos( $nom_debiteur, $nom_bail ) !== false || strpos( $nom_bail, $nom_debiteur ) !== false ) {
                    return $b;
                }
                if ( strpos( $nom_debiteur, $nom_bail_alt ) !== false ) return $b;
            }
            if ( $nom_court && strlen( $nom_court ) >= 4 && strpos( $nom_debiteur, $nom_court ) !== false ) {
                return $b;
            }
        }
        return null;
    }

    /**
     * Helper : label d'un bail pour affichage.
     */
    private static function bail_label( $bail ) {
        $nom = trim( ( $bail['personne_prenom'] ?? '' ) . ' ' . ( $bail['personne_nom'] ?? '' ) );
        $bien = $bail['bien_designation'] ?? '';
        return trim( $nom . ( $bien ? ' — ' . $bien : '' ) );
    }
}
