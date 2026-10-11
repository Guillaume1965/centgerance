<?php
/**
 * Validations métier du plugin gerance.
 *
 * Centralise les règles de validation des entités du référentiel.
 * Chaque méthode retourne un tableau ['champ' => 'message'] (vide si OK).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Validator {

    /**
     * Valide un immeuble.
     */
    public static function immeuble( $data ) {
        $errors = array();

        if ( empty( $data['nom'] ) ) {
            $errors['nom'] = 'Le nom de l\'immeuble est obligatoire.';
        } elseif ( strlen( $data['nom'] ) > 255 ) {
            $errors['nom'] = 'Le nom est trop long (max 255 caractères).';
        }

        if ( ! empty( $data['valeur_ecap'] ) && (float) $data['valeur_ecap'] < 0 ) {
            $errors['valeur_ecap'] = 'La valeur ECAP ne peut pas être négative.';
        }

        if ( ! empty( $data['surface_totale_m2'] ) && (float) $data['surface_totale_m2'] < 0 ) {
            $errors['surface_totale_m2'] = 'La surface ne peut pas être négative.';
        }

        if ( isset( $data['exercice_mois_debut'] ) ) {
            $m = (int) $data['exercice_mois_debut'];
            if ( $m < 1 || $m > 12 ) {
                $errors['exercice_mois_debut'] = 'Le mois de début d\'exercice doit être compris entre 1 et 12.';
            }
        }
        if ( isset( $data['exercice_jour_debut'] ) ) {
            $j = (int) $data['exercice_jour_debut'];
            if ( $j < 1 || $j > 31 ) {
                $errors['exercice_jour_debut'] = 'Le jour de début d\'exercice doit être compris entre 1 et 31.';
            }
        }
        if ( isset( $data['frais_gestion_taux'] ) && $data['frais_gestion_taux'] !== '' ) {
            $t = (float) $data['frais_gestion_taux'];
            if ( $t < 0 || $t > 100 ) {
                $errors['frais_gestion_taux'] = 'Le taux de frais de gestion doit être compris entre 0 et 100 %.';
            }
        }

        return $errors;
    }

    /**
     * Valide un bien.
     */
    public static function bien( $data ) {
        $errors = array();

        if ( empty( $data['immeuble_id'] ) ) {
            $errors['immeuble_id'] = 'L\'immeuble de rattachement est obligatoire.';
        }

        if ( empty( $data['designation'] ) ) {
            $errors['designation'] = 'La désignation est obligatoire.';
        }

        $types_valides = array( 'logement', 'commercial', 'cave', 'parking', 'galetas', 'autre' );
        if ( ! empty( $data['type'] ) && ! in_array( $data['type'], $types_valides, true ) ) {
            $errors['type'] = 'Type invalide.';
        }

        if ( isset( $data['surface_m2'] ) && $data['surface_m2'] !== null && (float) $data['surface_m2'] < 0 ) {
            $errors['surface_m2'] = 'La surface ne peut pas être négative.';
        }

        if ( isset( $data['nb_pieces'] ) && $data['nb_pieces'] !== null && (float) $data['nb_pieces'] < 0 ) {
            $errors['nb_pieces'] = 'Le nombre de pièces ne peut pas être négatif.';
        }

        return $errors;
    }

    /**
     * Valide une personne.
     */
    public static function personne( $data ) {
        $errors = array();

        if ( empty( $data['nom'] ) ) {
            $errors['nom'] = 'Le nom est obligatoire.';
        }

        if ( ! empty( $data['email'] ) && ! is_email( $data['email'] ) ) {
            $errors['email'] = 'Adresse email invalide.';
        }

        $roles_valides = array( 'locataire', 'ancien_locataire', 'proprietaire', 'contact', 'autre' );
        if ( ! empty( $data['role'] ) && ! in_array( $data['role'], $roles_valides, true ) ) {
            $errors['role'] = 'Rôle invalide.';
        }

        return $errors;
    }

    /**
     * Valide un fournisseur.
     */
    public static function fournisseur( $data ) {
        $errors = array();

        if ( empty( $data['raison_sociale'] ) ) {
            $errors['raison_sociale'] = 'La raison sociale est obligatoire.';
        }

        if ( ! empty( $data['email'] ) && ! is_email( $data['email'] ) ) {
            $errors['email'] = 'Adresse email invalide.';
        }

        if ( ! empty( $data['iban'] ) ) {
            $iban_clean = strtoupper( preg_replace( '/\s+/', '', $data['iban'] ) );
            if ( ! preg_match( '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban_clean ) ) {
                $errors['iban'] = 'Format IBAN invalide.';
            }
        }

        return $errors;
    }

    /**
     * Valide une clé de répartition (en-tête).
     */
    public static function cle_repartition( $data ) {
        $errors = array();

        if ( empty( $data['immeuble_id'] ) ) {
            $errors['immeuble_id'] = 'L\'immeuble de rattachement est obligatoire.';
        }

        if ( empty( $data['nom'] ) ) {
            $errors['nom'] = 'Le nom de la clé est obligatoire.';
        }

        return $errors;
    }

    public static function poste_charge( $data ) {
        $errors = array();

        if ( empty( $data['immeuble_id'] ) ) {
            $errors['immeuble_id'] = 'L\'immeuble de rattachement est obligatoire.';
        }

        if ( empty( $data['nom'] ) ) {
            $errors['nom'] = 'Le nom du poste de charge est obligatoire.';
        }

        return $errors;
    }

    /**
     * Vérifie qu'une matrice de répartition somme à 100 % (à 0,01 % près).
     *
     * @param array $lignes Tableau ['bien_id' => pourcentage]
     * @return array ['ok' => bool, 'somme' => float, 'message' => string]
     */
    public static function somme_100( $lignes ) {
        $somme = 0.0;
        foreach ( $lignes as $pct ) {
            $somme += (float) $pct;
        }
        $somme = round( $somme, 4 );
        if ( abs( $somme - 100.0 ) < 0.01 ) {
            return array( 'ok' => true, 'somme' => $somme, 'message' => '' );
        }
        $delta = $somme - 100.0;
        $sens = $delta > 0 ? 'excédent' : 'manque';
        return array(
            'ok'      => false,
            'somme'   => $somme,
            'message' => sprintf(
                'La somme des pourcentages est de %s %% (%s de %s %%).',
                number_format( $somme, 4, '.', "'" ),
                $sens,
                number_format( abs( $delta ), 4, '.', "'" )
            ),
        );
    }

    /**
     * Normalise un IBAN (majuscules, sans espaces).
     */
    public static function normalize_iban( $iban ) {
        if ( empty( $iban ) ) return '';
        return strtoupper( preg_replace( '/\s+/', '', $iban ) );
    }

    /**
     * Validation d'un bail.
     *
     * @param array $data Données POST normalisées
     * @return array Erreurs ['champ' => 'message']
     */
    public static function bail( $data ) {
        $errors = array();
        if ( empty( $data['bien_id'] ) ) {
            $errors['bien_id'] = 'Sélectionnez le bien concerné.';
        }
        if ( empty( $data['personne_id'] ) ) {
            $errors['personne_id'] = 'Sélectionnez le locataire.';
        }
        if ( empty( $data['date_entree'] ) ) {
            $errors['date_entree'] = 'La date d\'entrée est obligatoire.';
        }
        if ( ! empty( $data['date_entree'] ) && ! empty( $data['date_sortie'] ) ) {
            if ( $data['date_sortie'] < $data['date_entree'] ) {
                $errors['date_sortie'] = 'La date de sortie doit être postérieure à la date d\'entrée.';
            }
        }
        if ( isset( $data['loyer_mensuel_net'] ) && $data['loyer_mensuel_net'] !== null && $data['loyer_mensuel_net'] !== '' ) {
            if ( (float) $data['loyer_mensuel_net'] < 0 ) {
                $errors['loyer_mensuel_net'] = 'Le loyer ne peut pas être négatif.';
            }
        }
        if ( isset( $data['acompte_mensuel_charges'] ) && $data['acompte_mensuel_charges'] !== null && $data['acompte_mensuel_charges'] !== '' ) {
            if ( (float) $data['acompte_mensuel_charges'] < 0 ) {
                $errors['acompte_mensuel_charges'] = 'L\'acompte ne peut pas être négatif.';
            }
        }
        // Un solde de provision reporté non nul doit porter une date d'effet,
        // sinon il ne serait jamais appliqué à un décompte.
        $srp = isset( $data['solde_report_provision'] ) ? (float) $data['solde_report_provision'] : 0.0;
        if ( abs( $srp ) > 0.001 && empty( $data['solde_report_date'] ) ) {
            $errors['solde_report_date'] = 'Indiquez la date d\'effet du solde de provision reporté (sinon il ne sera appliqué à aucun décompte).';
        }
        if ( isset( $data['garantie_montant'] ) && $data['garantie_montant'] !== null && $data['garantie_montant'] !== '' ) {
            if ( (float) $data['garantie_montant'] < 0 ) {
                $errors['garantie_montant'] = 'Le montant de la garantie ne peut pas être négatif.';
            }
        }
        $statuts = array( 'actif', 'resilie', 'archive' );
        if ( ! empty( $data['statut'] ) && ! in_array( $data['statut'], $statuts, true ) ) {
            $errors['statut'] = 'Statut invalide.';
        }
        if ( ! empty( $data['statut'] ) && $data['statut'] === 'resilie' && empty( $data['date_sortie'] ) ) {
            $errors['date_sortie'] = 'Une date de sortie est requise pour un bail résilié.';
        }
        return $errors;
    }

    /**
     * Validation d'une facture fournisseur.
     */
    public static function facture( $data ) {
        $errors = array();
        if ( empty( $data['fournisseur_id'] ) ) {
            $errors['fournisseur_id'] = 'Sélectionnez un fournisseur.';
        }
        if ( empty( $data['date_facture'] ) ) {
            $errors['date_facture'] = 'La date de facture est obligatoire.';
        }
        if ( ! isset( $data['montant_ttc'] ) || $data['montant_ttc'] === null || $data['montant_ttc'] === '' ) {
            $errors['montant_ttc'] = 'Le montant TTC est obligatoire.';
        } elseif ( (float) $data['montant_ttc'] <= 0 ) {
            $errors['montant_ttc'] = 'Le montant TTC doit être positif.';
        }
        if ( isset( $data['montant_ht'] ) && $data['montant_ht'] !== null && $data['montant_ht'] !== '' ) {
            if ( (float) $data['montant_ht'] < 0 ) {
                $errors['montant_ht'] = 'Le montant HT ne peut pas être négatif.';
            }
            if ( (float) $data['montant_ht'] > (float) ( $data['montant_ttc'] ?? 0 ) ) {
                $errors['montant_ht'] = 'Le montant HT ne peut pas dépasser le TTC.';
            }
        }
        if ( isset( $data['tva_taux'] ) && $data['tva_taux'] !== null && $data['tva_taux'] !== '' ) {
            $tva = (float) $data['tva_taux'];
            if ( $tva < 0 || $tva > 100 ) {
                $errors['tva_taux'] = 'Le taux TVA doit être entre 0 et 100 %.';
            }
        }
        if ( ! empty( $data['date_facture'] ) && ! empty( $data['date_echeance'] ) ) {
            if ( $data['date_echeance'] < $data['date_facture'] ) {
                $errors['date_echeance'] = 'L\'échéance ne peut pas être antérieure à la date de facture.';
            }
        }
        $statuts = array( 'en_attente', 'payee', 'partielle', 'contestee', 'annulee' );
        if ( ! empty( $data['statut'] ) && ! in_array( $data['statut'], $statuts, true ) ) {
            $errors['statut'] = 'Statut invalide.';
        }
        if ( ! empty( $data['statut'] ) && $data['statut'] === 'payee' && empty( $data['date_paiement'] ) ) {
            $errors['date_paiement'] = 'Une date de paiement est requise pour le statut « payée ».';
        }
        return $errors;
    }

    /**
     * Validation d'une ligne d'imputation isolée.
     */
    public static function imputation_ligne( $imp ) {
        $errors = array();
        if ( empty( $imp['libelle'] ) ) {
            $errors['libelle'] = 'Libellé requis.';
        }
        $pct = isset( $imp['pourcentage'] ) ? (float) $imp['pourcentage'] : 0;
        if ( $pct <= 0 || $pct > 100 ) {
            $errors['pourcentage'] = 'Pourcentage requis entre 0 (exclu) et 100 (inclus).';
        }
        // Période de couverture (charge de flux) : les deux bornes vont ensemble.
        $pd = ! empty( $imp['periode_debut'] ) ? $imp['periode_debut'] : '';
        $pf = ! empty( $imp['periode_fin'] )   ? $imp['periode_fin']   : '';
        if ( ( $pd && ! $pf ) || ( $pf && ! $pd ) ) {
            $errors['periode'] = 'Période de couverture : renseignez les deux bornes, ou aucune (charge ponctuelle).';
        } elseif ( $pd && $pf && $pf < $pd ) {
            $errors['periode'] = 'La fin de la période de couverture doit être postérieure ou égale au début.';
        }
        return $errors;
    }

    /**
     * Validation d'un décompte annuel.
     */
    public static function decompte( $data ) {
        $errors = array();
        if ( empty( $data['immeuble_id'] ) ) {
            $errors['immeuble_id'] = 'Sélectionnez l\'immeuble concerné.';
        }
        if ( empty( $data['date_debut'] ) ) {
            $errors['date_debut'] = 'La date de début est obligatoire.';
        }
        if ( empty( $data['date_fin'] ) ) {
            $errors['date_fin'] = 'La date de fin est obligatoire.';
        }
        if ( ! empty( $data['date_debut'] ) && ! empty( $data['date_fin'] ) ) {
            if ( $data['date_fin'] <= $data['date_debut'] ) {
                $errors['date_fin'] = 'La date de fin doit être postérieure à la date de début.';
            }
        }
        $statuts = array( 'brouillon', 'definitif', 'envoye' );
        if ( ! empty( $data['statut'] ) && ! in_array( $data['statut'], $statuts, true ) ) {
            $errors['statut'] = 'Statut invalide.';
        }
        return $errors;
    }

    /**
     * Validation d'un encaissement.
     */
    /**
     * Validation d'une écriture de gestion (mouvement libre).
     */
    public static function mouvement( $data ) {
        $errors = array();
        if ( empty( $data['date_ecriture'] ) ) {
            $errors['date_ecriture'] = 'La date d\'écriture est obligatoire.';
        }
        $types = array_keys( Gerance_DB::types_mouvement() );
        if ( empty( $data['type'] ) || ! in_array( $data['type'], $types, true ) ) {
            $errors['type'] = 'Type de mouvement invalide.';
        }
        if ( ! isset( $data['libelle'] ) || trim( (string) $data['libelle'] ) === '' ) {
            $errors['libelle'] = 'Un libellé est requis.';
        }
        if ( (float) ( $data['montant'] ?? 0 ) <= 0 ) {
            $errors['montant'] = 'Le montant doit être supérieur à zéro.';
        }
        $statuts = array( 'valide', 'a_verifier', 'annule' );
        if ( ! empty( $data['statut'] ) && ! in_array( $data['statut'], $statuts, true ) ) {
            $errors['statut'] = 'Statut invalide.';
        }
        return $errors;
    }

    public static function encaissement( $data ) {
        $errors = array();
        if ( empty( $data['bail_id'] ) ) {
            $errors['bail_id'] = 'Sélectionnez le bail concerné.';
        }
        if ( empty( $data['date_ecriture'] ) ) {
            $errors['date_ecriture'] = 'La date d\'écriture est obligatoire.';
        }
        if ( ! empty( $data['mois_concerne'] ) ) {
            if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $data['mois_concerne'] ) ) {
                $errors['mois_concerne'] = 'Format attendu : AAAA-MM (ex. 2026-07).';
            }
        }
        // Loyer et acompte ne peuvent pas être négatifs. En revanche « autres »
        // accepte une valeur négative : c'est le support des écritures libres
        // sortantes (remboursement au locataire : trop-perçu de charges, etc.).
        foreach ( array( 'montant_loyer', 'montant_acompte' ) as $champ ) {
            if ( isset( $data[ $champ ] ) && $data[ $champ ] !== null && $data[ $champ ] !== '' ) {
                if ( (float) $data[ $champ ] < 0 ) {
                    $errors[ $champ ] = 'Le montant ne peut pas être négatif.';
                }
            }
        }
        $total = (float) ( $data['montant_loyer'] ?? 0 )
               + (float) ( $data['montant_acompte'] ?? 0 )
               + (float) ( $data['montant_autres'] ?? 0 );
        // Le total net doit être non nul (un encaissement entrant est positif,
        // un remboursement pur est négatif).
        if ( abs( $total ) < 0.005 ) {
            $errors['montant_loyer'] = 'Le total de l\'écriture ne peut pas être nul.';
        }
        $modes = array( 'virement', 'chq', 'cash', 'lsv', 'compensation', 'reprise', 'autre' );
        if ( ! empty( $data['mode'] ) && ! in_array( $data['mode'], $modes, true ) ) {
            $errors['mode'] = 'Mode invalide.';
        }
        $statuts = array( 'valide', 'a_verifier', 'annule' );
        if ( ! empty( $data['statut'] ) && ! in_array( $data['statut'], $statuts, true ) ) {
            $errors['statut'] = 'Statut invalide.';
        }
        return $errors;
    }
}
